/**
 * Maarto Voice-Only 3D Virtual Assistant Orchestrator
 *
 * PERMANENT VOICE-ONLY ARCHITECTURE:
 *  - ZERO text input fields, ZERO chat bubbles, ZERO message lists, ZERO displayed transcripts.
 *  - Voice is the ONLY user input method. Voice playback is the ONLY assistant response method.
 *  - 3D Maarto mascot image is decoupled via config/voice_assistant.php so future character swaps
 *    never alter interaction logic or restore any chat interface.
 *  - Supports English (en-IN), Hindi (hi-IN), Telugu (te-IN), Tamil (ta-IN) + Auto Detection
 *    plus spoken voice commands to switch language mid-conversation.
 *  - Automatically stops listening while speaking to prevent audio feedback loops.
 */
(function (window, document) {
    'use strict';

    if (window.__maartoVoiceInit) {
        return;
    }
    window.__maartoVoiceInit = true;

    const STORAGE_KEY_UUID = 'maarto_va_conversation_uuid';
    const STORAGE_KEY_LANG = 'maarto_va_language';
    const STORAGE_KEY_DETECTED_LANG = 'maarto_va_detected_lang';
    const STORAGE_KEY_MINIMIZED = 'maarto_va_minimized';
    const STORAGE_KEY_PREV_ROUTE = 'maarto_va_prev_route';
    const STORAGE_KEY_CURRENT_ROUTE = 'maarto_va_current_route';
    const STORAGE_KEY_PENDING_CONFIRM = 'maarto_va_pending_confirm';

    const STATUS_LABELS = {
        idle: 'Tap to Speak',
        greeting: 'Hi! Tap to Speak',
        listening: 'Listening...',
        thinking: 'Thinking...',
        processing: 'Working...',
        speaking: 'Speaking...',
        explaining: 'Speaking...',
        waiting: 'Tap to Speak',
        success: 'Done!',
        confused: 'Try again',
        surprised: 'Tap to Speak',
        empathetic: 'Here to help',
        error: 'Tap to Speak',
        goodbye: 'See you!',
        sleeping: 'Tap to Wake',
        // Back-compat aliases
        starting: 'Hi! Tap to Speak',
        welcome: 'Hi! Tap to Speak',
        connecting: 'Working...',
    };

    const LANG_CONFIRM_SPOKEN = {
        auto: { text: 'Automatic language detection enabled.', lang: 'en-IN' },
        'en-IN': { text: 'Switched to English. How can I help you?', lang: 'en-IN' },
        'hi-IN': { text: 'हिंदी में बदल दिया गया है। मैं आपकी क्या मदद कर सकता हूँ?', lang: 'hi-IN' },
        'te-IN': { text: 'తెలుగులోకి మార్చబడింది. నేను మీకు ఎలా సహాయం చేయగలను?', lang: 'te-IN' },
        'ta-IN': { text: 'தமிழுக்கு மாற்றப்பட்டது. நான் உங்களுக்கு எப்படி உதவலாம்?', lang: 'ta-IN' },
    };

    class VoiceOnly3DAssistant {
        constructor(root) {
            this.root = root;
            this.csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

            this.stageEl = document.getElementById('mvVoiceStage');
            this.figureEl = document.getElementById('mvMascotFigure');
            this.canvasEl = document.getElementById('mvMascotCanvas');
            this.characterBtn = document.getElementById('mvCharacterBtn');
            this.minimizeBtn = document.getElementById('mvMinimizeBtn');
            this.launcherBtn = document.getElementById('mvLauncherBtn');
            this.statusPill = document.getElementById('mvStatusPill');
            this.statusTextEl = document.getElementById('mvStatusText');

            this.config = {
                messageUrl: root.dataset.messageUrl,
                streamUrl: root.dataset.streamUrl || '',
                audioUrl: root.dataset.audioUrl,
                ttsUrl: root.dataset.ttsUrl || '',
                ttsEngine: root.dataset.ttsEngine || 'hybrid',
                confirmUrl: root.dataset.confirmUrl || '',
                clientEventUrl: root.dataset.clientEventUrl,
                liveSessionUrl: root.dataset.liveSessionUrl || '',
                liveToolUrl: root.dataset.liveToolUrl || '',
                liveStateUrl: root.dataset.liveStateUrl || '',
                liveEndUrlTemplate: root.dataset.liveEndUrlTemplate || '',
                liveEnabled: root.dataset.liveEnabled === '1',
                silenceTimeoutMs: parseInt(root.dataset.silenceMs || '1200', 10),
                liveSilenceMs: parseInt(root.dataset.liveSilenceMs || '650', 10),
                initialNoSpeechMs: parseInt(root.dataset.initialNoSpeechMs || '10000', 10),
                debugMode: root.dataset.debugMode === '1',
                city: root.dataset.city || 'Hyderabad',
                pagePath: root.dataset.pagePath || '/',
                audioFallback: root.dataset.audioFallback === '1',
                maxChars: parseInt(root.dataset.maxChars || '800', 10),
                authenticated: root.dataset.authenticated === '1',
                verified: root.dataset.verified === '1',
            };

            this.conversationUuid = this.readSession(STORAGE_KEY_UUID) || null;
            this.language = this.readPref(STORAGE_KEY_LANG) || root.dataset.defaultLang || 'auto';
            this.lastDetectedLang = this.readPref(STORAGE_KEY_DETECTED_LANG) || null;
            this.pendingConfirmation = this.loadPendingConfirmation();

            this.state = 'idle';
            this.isBusy = false;
            this.activeTurnId = 0;
            this.abortController = null;
            this.pendingNavigation = null;
            this.navFallbackTimer = null;
            this.errorResetTimer = null;
            this.reactionTimer = null;
            this.minimizeDelayTimer = null;
            this.pendingReaction = null;
            this.lastSubmittedSig = '';
            this.lastSubmittedAt = 0;

            const currentFull = window.location.pathname + window.location.search;
            const lastSeen = this.readSession(STORAGE_KEY_CURRENT_ROUTE);
            if (lastSeen && lastSeen !== currentFull) {
                this.writeSession(STORAGE_KEY_PREV_ROUTE, lastSeen);
            }
            this.writeSession(STORAGE_KEY_CURRENT_ROUTE, currentFull);

            this.initAdapters();
            this.syncLanguageUi();
            this.bindEvents();

            const minimized = this.readSession(STORAGE_KEY_MINIMIZED) === '1';
            this.setMinimized(minimized);
            this.setState('idle');
        }

        initAdapters() {
            this.actions = new window.MaartoVoice.ActionDispatcher();
            this.animator = window.MaartoVoice.MascotAnimator
                ? new window.MaartoVoice.MascotAnimator({
                    stageEl: this.stageEl,
                    figureEl: this.figureEl,
                    canvasEl: this.canvasEl,
                    launcherEl: this.launcherBtn,
                })
                : null;

            this.debug = (this.config.debugMode && window.MaartoVoice.VoiceDebugPanel)
                ? new window.MaartoVoice.VoiceDebugPanel({
                    enabled: true,
                    silenceThresholdMs: this.config.liveEnabled ? this.config.liveSilenceMs : this.config.silenceTimeoutMs,
                    modeLabel: this.config.liveEnabled ? 'LIVE WS' : 'SSE',
                })
                : null;
            const dbg = (ev, data) => this.handleDebugEvent(ev, data);

            this.tts = new window.MaartoVoice.TtsAdapter({
                serverTtsUrl: this.config.ttsUrl,
                engine: this.config.ttsEngine,
                csrfToken: this.csrfToken,
                onDebug: dbg,
                onAudioNode: (audioCtx, sourceNode) => {
                    if (this.animator) {
                        this.animator.setLifecycle('playback', 'playing');
                        this.animator.attachAudioAnalyser(audioCtx, sourceNode);
                    }
                },
                onAudioRelease: () => {
                    if (this.animator) {
                        this.animator.detachAudioAnalyser();
                    }
                },
                onBoundary: (char) => {
                    if (this.animator) {
                        this.animator.pulseSpeechBoundary(char);
                    }
                },
                onStart: () => {
                    // Stop listening while speaking to prevent audio feedback loops
                    if (this.stt && this.stt.isListening) {
                        this.stt.abort();
                    }
                    if (this.animator) {
                        this.animator.setLifecycle('tts', 'playing');
                        this.animator.setLifecycle('playback', 'playing');
                    }
                    const talkState = this.pendingNavigation ? 'explaining' : 'speaking';
                    this.setState(talkState);
                },
                onEnd: () => {
                    if (this.animator) {
                        this.animator.detachAudioAnalyser();
                        this.animator.setLifecycle('tts', 'idle');
                        this.animator.setLifecycle('playback', 'idle');
                    }
                    if (this.pendingNavigation) {
                        this.flashReactionState('success', 700, () => {
                            this.executePendingNavigation();
                        });
                        return;
                    }
                    if (!this.isBusy && !(this.stt && this.stt.isListening)) {
                        const reaction = this.pendingReaction;
                        this.pendingReaction = null;
                        if (reaction) {
                            this.flashReactionState(reaction, 1800);
                        } else {
                            this.setState('idle');
                        }
                    }
                },
                onFallback: (msg) => {
                    console.warn('[MaartoVoice TTS]', msg);
                    this.reportClientEvent('tts_fallback', 'TTS_FALLBACK');
                },
                onError: (msg) => {
                    console.warn('[MaartoVoice TTS ERROR]', msg);
                    if (this.animator) {
                        this.animator.detachAudioAnalyser();
                        this.animator.setLifecycle('tts', 'error');
                        this.animator.setLifecycle('playback', 'idle');
                    }
                    this.reportClientEvent('tts_fallback', 'TTS_PLAYBACK_ERROR');
                    if (this.pendingNavigation) {
                        this.executePendingNavigation();
                    } else {
                        this.flashErrorState(1800);
                    }
                },
            });

            this.stt = new window.MaartoVoice.SttAdapter({
                silenceTimeoutMs: this.config.silenceTimeoutMs,
                initialNoSpeechMs: this.config.initialNoSpeechMs,
                onDebug: dbg,
                onStart: () => {
                    if (this.animator) {
                        this.animator.setLifecycle('stt', 'listening');
                    }
                    if (this.debug) {
                        this.debug.set('micState', 'ACTIVE');
                        this.debug.setStatus('LISTENING', 'ok');
                    }
                    this.setState('listening');
                },
                onInterim: (liveText) => {
                    if (this.animator) {
                        this.animator.setLifecycle('stt', 'speech_detected');
                    }
                    if (this.debug) {
                        this.debug.set('partial', liveText);
                        this.debug.markSpeech(true);
                    }
                },
                onFinal: (transcript, detectedLang) => {
                    if (this.animator) {
                        this.animator.setLifecycle('stt', 'inactive');
                    }
                    if (this.debug) {
                        this.debug.set('final', transcript);
                        this.debug.log(`Final (${detectedLang || 'auto'}): "${transcript}"`, 'ok');
                    }
                    if (!String(transcript || '').trim()) {
                        this.flashReactionState('confused', 1800);
                        return;
                    }
                    if (detectedLang) {
                        this.rememberLanguage(detectedLang);
                    }
                    this.setState('thinking');
                    this.sendVoiceCommand(transcript, detectedLang);
                },
                onAudioClip: (blob) => {
                    if (this.animator) {
                        this.animator.setLifecycle('stt', 'inactive');
                    }
                    this.uploadAudioClip(blob);
                },
                onError: (err) => {
                    console.warn('[MaartoVoice STT]', err.code, err.message);
                    this.reportClientEvent('stt_failed', err.code || 'STT_ERROR');
                    const code = String((err && err.code) || '').toLowerCase();
                    if (this.animator) {
                        this.animator.setLifecycle('stt', code.includes('not-allowed') ? 'denied' : 'error');
                    }
                    if (code.includes('no-speech')) {
                        this.flashReactionState('confused', 1800);
                    } else if (code.includes('not-allowed') || code.includes('denied')) {
                        this.flashReactionState('empathetic', 2200);
                    } else {
                        this.flashErrorState(2000);
                    }
                },
                onEnd: () => {
                    if (this.animator) {
                        this.animator.setLifecycle('stt', 'inactive');
                    }
                    if (!this.isBusy && !this.tts.isSpeaking && this.state === 'listening') {
                        this.setState('waiting');
                        this.flashReactionState('waiting', 1400);
                    }
                },
            });

            if (this.lastDetectedLang) {
                this.stt.setDetectedLanguage(this.lastDetectedLang);
            }

            this.useLiveMode = Boolean(
                this.config.liveEnabled
                && this.config.liveSessionUrl
                && window.MaartoVoice.LiveTransportAdapter
                && window.MaartoVoice.LiveTransportAdapter.isSupported()
            );

            this.live = this.useLiveMode
                ? new window.MaartoVoice.LiveTransportAdapter({
                    csrfToken: this.csrfToken,
                    sessionUrl: this.config.liveSessionUrl,
                    toolUrl: this.config.liveToolUrl,
                    stateUrl: this.config.liveStateUrl,
                    endUrlTemplate: this.config.liveEndUrlTemplate,
                    onDebug: dbg,
                    onStateChange: (next) => this.setState(next),
                    onMicLevel: (rms) => {
                        if (this.animator) this.animator.setMicLevel(rms);
                        if (this.debug) this.debug.setMicLevel(rms);
                    },
                    onVoiceLevel: (rms) => {
                        if (this.animator) this.animator.setVoiceLevel(rms);
                    },
                    onAudioSource: (audioCtx, sourceNode) => {
                        if (this.animator && typeof this.animator.attachAudioAnalyser === 'function') {
                            this.animator.setLifecycle('playback', 'playing');
                            this.animator.attachAudioAnalyser(audioCtx, sourceNode);
                        }
                    },
                    onToolAction: (navAction, onOpened) => {
                        this.setState('explaining');
                        this.actions.execute(navAction, {
                            softNav: true,
                            prevRoute: this.readSession(STORAGE_KEY_PREV_ROUTE),
                            onComplete: onOpened,
                        });
                    },
                    onFallback: (msg) => {
                        this.useLiveMode = false;
                        if (this.debug) {
                            this.debug.setMode('SSE FALLBACK');
                            this.debug.setError('Live Connection', msg);
                        }
                        this.reportClientEvent('live_reconnect', 'LIVE_FALLBACK_SSE');
                        this.stt.start(this.language, this.config.audioFallback);
                    },
                    onError: (msg) => {
                        console.warn('[MaartoLive]', msg);
                        this.flashErrorState(2000);
                    },
                    onTurnFinished: () => {
                        this.flashReactionState('success', 1500);
                    },
                })
                : null;
        }

        bindEvents() {
            const tapHandler = () => {
                this.tts.unlock();
                this.toggleVoiceInteraction();
            };

            if (this.characterBtn) this.characterBtn.addEventListener('click', tapHandler);

            if (this.minimizeBtn) {
                this.minimizeBtn.addEventListener('click', () => {
                    this.stopAll(true);
                    this.setState('goodbye');
                    clearTimeout(this.minimizeDelayTimer);
                    this.minimizeDelayTimer = setTimeout(() => {
                        this.setMinimized(true);
                    }, 680);
                });
            }

            if (this.launcherBtn) {
                this.launcherBtn.addEventListener('click', () => {
                    clearTimeout(this.minimizeDelayTimer);
                    this.tts.unlock();
                    this.setMinimized(false);
                    this.flashReactionState('greeting', 1550);
                });
            }

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && (this.isBusy || this.tts.isSpeaking || (this.stt && this.stt.isListening))) {
                    this.stopAll();
                }
            });

            const cleanup = () => {
                clearTimeout(this.navFallbackTimer);
                clearTimeout(this.errorResetTimer);
                clearTimeout(this.reactionTimer);
                clearTimeout(this.minimizeDelayTimer);
                if (this.abortController) this.abortController.abort();
                if (this.live) this.live.stop();
                if (this.stt) this.stt.abort();
                if (this.tts) this.tts.dispose();
                if (this.animator) this.animator.dispose();
                if (this.debug) this.debug.dispose();
            };
            window.addEventListener('beforeunload', cleanup);
            window.addEventListener('pagehide', (e) => {
                if (!e.persisted) cleanup();
            });
        }

        setMinimized(minimized) {
            this.writeSession(STORAGE_KEY_MINIMIZED, minimized ? '1' : '0');
            if (this.stageEl) this.stageEl.hidden = minimized;
            if (this.launcherBtn) {
                this.launcherBtn.hidden = !minimized;
                this.launcherBtn.setAttribute('aria-expanded', minimized ? 'false' : 'true');
            }
            if (this.animator) {
                this.animator.setActive(!minimized);
            }
        }

        toggleVoiceInteraction() {
            clearTimeout(this.errorResetTimer);
            clearTimeout(this.reactionTimer);
            clearTimeout(this.minimizeDelayTimer);
            this.pendingReaction = null;

            if (this.useLiveMode && this.live) {
                if (this.live.isAiSpeaking || this.live.awaitingReply || this.live.turnActive || this.live.isConnecting) {
                    this.live.interruptAndIdle('User tapped to stop active turn');
                    this.setState('idle');
                    return;
                }
                this.setState('processing');
                this.live.startOrBeginTurn({
                    conversationUuid: this.conversationUuid,
                    language: this.language,
                    pageContext: {
                        path: this.root.dataset.pagePath || this.config.pagePath,
                        city: this.config.city,
                    },
                });
                return;
            }

            if (this.tts.isSpeaking || this.isBusy || (this.stt && (this.stt.isListening || this.stt.isStarting))) {
                this.stopAll();
                return;
            }

            this.setState('greeting');
            this.stt.start(this.language, this.config.audioFallback);
        }

        stopAll(silent = false) {
            clearTimeout(this.navFallbackTimer);
            clearTimeout(this.errorResetTimer);
            clearTimeout(this.reactionTimer);
            this.pendingNavigation = null;
            this.pendingReaction = null;
            this.activeTurnId++;
            if (this.abortController) {
                this.abortController.abort();
                this.abortController = null;
            }
            this.isBusy = false;
            if (this.live) this.live.interruptAndIdle('Stopped');
            if (this.stt) this.stt.abort();
            if (this.tts) this.tts.stop(true);
            if (this.animator) {
                this.animator.detachAudioAnalyser();
                this.animator.setLifecycle('stt', 'inactive');
                this.animator.setLifecycle('ai', 'idle');
                this.animator.setLifecycle('tts', 'idle');
                this.animator.setLifecycle('playback', 'idle');
            }
            if (!silent) {
                this.setState('idle');
            }
        }

        setState(nextState) {
            const raw = String(nextState || 'idle').toLowerCase();
            const normalized = STATUS_LABELS[raw] ? raw : 'idle';
            this.state = normalized;

            if (this.stageEl) this.stageEl.setAttribute('data-state', normalized);
            if (this.characterBtn) {
                this.characterBtn.setAttribute('data-state', normalized);
                this.characterBtn.setAttribute('aria-pressed', normalized === 'listening' ? 'true' : 'false');
            }
            if (this.launcherBtn) this.launcherBtn.setAttribute('data-state', normalized);
            if (this.statusPill) this.statusPill.setAttribute('data-state', normalized);
            if (this.statusTextEl) this.statusTextEl.textContent = STATUS_LABELS[normalized] || 'Tap to Speak';

            if (this.animator) {
                this.animator.setState(normalized);
            }
        }

        flashReactionState(reactionState, durationMs = 1600, onDone = null) {
            clearTimeout(this.errorResetTimer);
            clearTimeout(this.reactionTimer);
            this.setState(reactionState);
            this.reactionTimer = setTimeout(() => {
                if (typeof onDone === 'function') {
                    onDone();
                    return;
                }
                if (!this.isBusy && !this.tts.isSpeaking && !(this.stt && this.stt.isListening)) {
                    this.setState('idle');
                }
            }, durationMs);
        }

        flashErrorState(durationMs = 2000) {
            this.flashReactionState('error', durationMs);
        }

        syncLanguageUi() {
            const valid = ['auto', 'en-IN', 'hi-IN', 'te-IN', 'ta-IN'];
            if (!valid.includes(this.language)) this.language = 'auto';
        }

        rememberLanguage(bcp47) {
            if (bcp47 === 'en-IN' || bcp47 === 'hi-IN' || bcp47 === 'te-IN' || bcp47 === 'ta-IN') {
                this.lastDetectedLang = bcp47;
                this.writePref(STORAGE_KEY_DETECTED_LANG, bcp47);
                if (this.stt) this.stt.setDetectedLanguage(bcp47);
            }
        }

        setLanguagePreference(nextLang, speakConfirmation = false) {
            const allowed = ['auto', 'en-IN', 'hi-IN', 'te-IN', 'ta-IN'];
            const normalized = allowed.includes(nextLang) ? nextLang : 'auto';
            const changed = normalized !== this.language;
            this.language = normalized;
            this.writePref(STORAGE_KEY_LANG, normalized);

            if (normalized !== 'auto') {
                this.rememberLanguage(normalized);
            } else {
                this.lastDetectedLang = null;
                this.writePref(STORAGE_KEY_DETECTED_LANG, '');
            }

            if (this.stt && typeof this.stt.updateLanguage === 'function') {
                this.stt.updateLanguage(normalized);
            }
            if (changed && this.live && (this.live.isConnected || this.live.isConnecting)) {
                this.live.stop();
            }

            this.syncLanguageUi();
            if (speakConfirmation && LANG_CONFIRM_SPOKEN[normalized]) {
                const c = LANG_CONFIRM_SPOKEN[normalized];
                this.tts.speak(c.text, c.lang, { force: true });
            }
        }

        detectLanguageSwitchCommand(rawText) {
            const t = String(rawText || '').trim().toLowerCase();
            if (/(switch to|speak in|talk in|use)\s+tamil|தமிழில் பேசு|தமிழ் மாற்று|tamil\s+(lo|mein)/i.test(t)) return 'ta-IN';
            if (/(switch to|speak in|talk in|use)\s+telugu|తెలుగులో మాట్లాడు|తెలుగు మార్చు|telugu\s+(lo|mein)/i.test(t)) return 'te-IN';
            if (/(switch to|speak in|talk in|use)\s+hindi|हिंदी में बात करो|हिंदी में बोलो|hindi\s+(mein|lo)/i.test(t)) return 'hi-IN';
            if (/(switch to|speak in|talk in|use)\s+english|english\s+(mein|lo|la)/i.test(t)) return 'en-IN';
            if (/(auto detect|automatic language)/i.test(t)) return 'auto';
            return null;
        }

        async uploadAudioClip(blob) {
            const turnId = ++this.activeTurnId;
            this.isBusy = true;
            this.setState('thinking');

            const form = new FormData();
            form.append('audio', blob, 'clip.webm');
            form.append('language', this.language);

            try {
                const res = await fetch(this.config.audioUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    credentials: 'same-origin',
                    body: form,
                });
                if (turnId !== this.activeTurnId) return;
                this.isBusy = false;
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok || !data.transcript) {
                    this.flashErrorState(2000);
                    this.tts.speak(this.localizedPhrase('generic_error', this.lastDetectedLang || 'en-IN'), this.lastDetectedLang || 'en-IN');
                    return;
                }
                const detected = data.detected_language || this.lastDetectedLang || 'en-IN';
                this.rememberLanguage(detected);
                await this.sendVoiceCommand(data.transcript, detected);
            } catch (_) {
                if (turnId !== this.activeTurnId) return;
                this.isBusy = false;
                this.flashErrorState(2000);
                this.tts.speak(this.localizedPhrase('network_error', this.lastDetectedLang || 'en-IN'), this.lastDetectedLang || 'en-IN');
            }
        }

        async sendVoiceCommand(rawText, detectedLang = null) {
            const text = String(rawText || '').trim().slice(0, this.config.maxChars);
            if (!text) return;

            const sig = text.toLowerCase().replace(/\s+/g, ' ');
            const now = Date.now();
            if (sig === this.lastSubmittedSig && (now - this.lastSubmittedAt) < 1800) return;
            this.lastSubmittedSig = sig;
            this.lastSubmittedAt = now;

            if (this.abortController) {
                this.abortController.abort();
                this.abortController = null;
            }
            this.tts.stop(true);

            const effectiveSpeakLang = detectedLang || (this.language !== 'auto' ? this.language : (this.lastDetectedLang || 'en-IN'));

            // 1. Voice-based stop command
            if (this.actions.detectStopIntent(text)) {
                this.stopAll();
                return;
            }

            // 2. Voice-based language switch command
            const targetLang = this.detectLanguageSwitchCommand(text);
            if (targetLang) {
                this.setLanguagePreference(targetLang, true);
                return;
            }

            // 3. Voice confirmation for pending consequential actions
            if (this.pendingConfirmation && this.config.confirmUrl) {
                const decision = this.actions.detectVoiceConfirmation(text);
                if (decision) {
                    await this.submitPendingConfirmation(decision, effectiveSpeakLang);
                    return;
                }
                this.clearPendingConfirmation();
            }

            // 4. Instant local navigation command (< 1 ms, zero Gemini round-trip)
            const localNav = this.actions.detectLocalIntent(text);
            if (localNav) {
                if (localNav.protected && !this.config.authenticated) {
                    this.tts.speak(this.localizedPhrase('login_required', effectiveSpeakLang, localNav.label), effectiveSpeakLang);
                    return;
                }
                if (localNav.protected && !this.config.verified) {
                    this.tts.speak(this.localizedPhrase('verify_required', effectiveSpeakLang, localNav.label), effectiveSpeakLang);
                    return;
                }
                const navMsg = localNav.destination === 'back'
                    ? this.localizedPhrase('going_back', effectiveSpeakLang)
                    : this.localizedPhrase('opening', effectiveSpeakLang, localNav.label);
                const navAction = localNav.destination === 'back'
                    ? { type: 'go_back', label: 'Go back', auto: true }
                    : { type: 'open_page', destination: localNav.destination, url: localNav.url, label: 'Open ' + localNav.label, auto: true };

                this.queueNavigationAfterSpeech(navAction, navMsg, effectiveSpeakLang);
                return;
            }

            // 5. Internal Gemini backend request -> speak reply automatically (NEVER render text chat)
            const isHelpQuery = /\b(help|support|issue|problem|refund|cancel|assist|contact|complaint)\b|मदद|సహాయం|உதவி/i.test(text);
            const turnId = ++this.activeTurnId;
            this.isBusy = true;
            this.pendingReaction = isHelpQuery ? 'empathetic' : 'success';
            if (this.animator) {
                this.animator.setLifecycle('ai', 'processing');
            }
            this.setState('processing');

            const controller = new AbortController();
            this.abortController = controller;
            const timeoutId = setTimeout(() => controller.abort(), 35000);

            try {
                const res = await fetch(this.config.messageUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                    body: JSON.stringify({
                        message: text,
                        conversation_uuid: this.conversationUuid,
                        language: this.language,
                        page_context: {
                            path: this.root.dataset.pagePath || this.config.pagePath,
                            city: this.config.city,
                        },
                    }),
                });
                clearTimeout(timeoutId);
                if (turnId !== this.activeTurnId) return;
                this.abortController = null;
                this.isBusy = false;

                const data = await res.json().catch(() => ({}));
                if (data.conversation_uuid) {
                    this.conversationUuid = data.conversation_uuid;
                    this.writeSession(STORAGE_KEY_UUID, data.conversation_uuid);
                }

                const speakLang = data.speak_lang || effectiveSpeakLang;
                this.rememberLanguage(speakLang);

                if (!res.ok || !data.ok) {
                    this.pendingReaction = null;
                    if (this.animator) this.animator.setLifecycle('ai', 'error');
                    this.flashErrorState(2000);
                    this.tts.speak(data.message || this.localizedPhrase('generic_error', speakLang), speakLang);
                    return;
                }

                if (this.animator) this.animator.setLifecycle('ai', 'done');

                if (data.pending_confirmation && data.pending_confirmation.action_token) {
                    this.savePendingConfirmation(data.pending_confirmation);
                    this.pendingReaction = 'waiting';
                }

                const reply = data.reply_text || '';
                const autoAction = Array.isArray(data.actions)
                    ? data.actions.find((a) => a && a.auto === true && (a.type === 'open_page' || a.type === 'go_back' || a.type === 'fill_search'))
                    : null;

                if (autoAction) {
                    this.pendingReaction = 'success';
                    this.queueNavigationAfterSpeech(autoAction, reply, speakLang);
                } else {
                    if (/not found|couldn't find|no (matching|products|services)|sorry|unclear/i.test(reply)) {
                        this.pendingReaction = 'confused';
                    }
                    this.tts.speak(reply, speakLang);
                }
            } catch (err) {
                clearTimeout(timeoutId);
                if (turnId !== this.activeTurnId) return;
                this.abortController = null;
                this.isBusy = false;
                this.pendingReaction = null;
                if (this.animator) this.animator.setLifecycle('ai', 'error');
                this.flashErrorState(2000);
                const key = (err && err.name === 'AbortError') ? 'generic_error' : 'network_error';
                this.tts.speak(this.localizedPhrase(key, effectiveSpeakLang), effectiveSpeakLang);
            }
        }

        queueNavigationAfterSpeech(action, spokenMessage, speakLang) {
            this.pendingNavigation = action;
            this.tts.speak(spokenMessage, speakLang);
            clearTimeout(this.navFallbackTimer);
            this.navFallbackTimer = setTimeout(() => {
                if (this.pendingNavigation) {
                    this.executePendingNavigation();
                }
            }, 18000);
        }

        executePendingNavigation() {
            const action = this.pendingNavigation;
            this.pendingNavigation = null;
            clearTimeout(this.navFallbackTimer);
            if (!action) return;
            this.actions.execute(action, {
                softNav: true,
                prevRoute: this.readSession(STORAGE_KEY_PREV_ROUTE),
                onComplete: (info) => {
                    if (info && info.url && this.root) {
                        this.root.dataset.pagePath = info.url.split('?')[0] || '/';
                    }
                },
            });
        }

        async submitPendingConfirmation(decision, speakLang) {
            const pending = this.pendingConfirmation;
            this.clearPendingConfirmation();
            if (!pending || !pending.action_token || !this.config.confirmUrl) return;
            this.isBusy = true;
            this.setState('thinking');
            try {
                const res = await fetch(this.config.confirmUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    credentials: 'same-origin',
                    body: JSON.stringify({ action_token: pending.action_token, decision }),
                });
                this.isBusy = false;
                const data = await res.json().catch(() => ({}));
                const spoken = data.message || (decision === 'approve' ? 'Done.' : 'Cancelled.');
                if (res.ok && data.ok && decision === 'approve' && pending.tool_name === 'add_to_cart') {
                    this.queueNavigationAfterSpeech(
                        { type: 'open_page', destination: 'cart', url: '/cart', label: 'Cart', auto: true },
                        spoken,
                        speakLang
                    );
                    return;
                }
                this.tts.speak(spoken, speakLang);
            } catch (_) {
                this.isBusy = false;
                this.flashErrorState(2000);
                this.tts.speak(this.localizedPhrase('network_error', speakLang), speakLang);
            }
        }

        localizedPhrase(key, lang, target = '') {
            if (lang === 'hi-IN') {
                return ({
                    opening: `${target} खोल रहा हूँ।`,
                    going_back: 'पिछले पेज पर जा रहा हूँ।',
                    login_required: `${target} देखने के लिए कृपया पहले साइन इन करें।`,
                    verify_required: `${target} देखने के लिए कृपया अपना खाता सत्यापित करें।`,
                    generic_error: 'माफ़ कीजिए, अभी जवाब नहीं मिल सका। कृपया फिर से बोलें।',
                    network_error: 'कनेक्ट नहीं हो सका। कृपया अपना इंटरनेट जांचें।',
                })[key] || 'माफ़ कीजिए, अभी जवाब नहीं मिल सका।';
            }
            if (lang === 'te-IN') {
                return ({
                    opening: `${target} తెరుస్తున్నాను.`,
                    going_back: 'మునుపటి పేజీకి వెళ్తున్నాను.',
                    login_required: `${target} తెరవడానికి దయచేసి ముందుగా సైన్ ఇన్ చేయండి.`,
                    verify_required: `${target} తెరవడానికి దయచేసి మీ ఖాతాను ధృవీకరించండి.`,
                    generic_error: 'క్షమించండి, ప్రస్తుతం సమాధానం ఇవ్వలేకపోయాను. దయచేసి మళ్లీ మాట్లాడండి.',
                    network_error: 'కనెక్ట్ కాలేకపోయాను. దయచేసి మీ ఇంటర్నెట్ తనిఖీ చేయండి.',
                })[key] || 'క్షమించండి, ప్రస్తుతం సమాధానం ఇవ్వలేకపోయాను.';
            }
            if (lang === 'ta-IN') {
                return ({
                    opening: `${target} இப்போது திறக்கிறேன்.`,
                    going_back: 'முந்தைய பக்கத்திற்கு செல்கிறேன்.',
                    login_required: `${target} திறக்க தயவுசெய்து முதலில் உள்நுழையவும்.`,
                    verify_required: `${target} திறக்க தயவுசெய்து உங்கள் கணக்கைச் சரிபார்க்கவும்.`,
                    generic_error: 'மன்னிக்கவும், இப்போது பதிலளிக்க முடியவில்லை. தயவுசெய்து மீண்டும் பேசவும்.',
                    network_error: 'இணைக்க முடியவில்லை. உங்கள் இணைய இணைப்பைச் சரிபார்க்கவும்.',
                })[key] || 'மன்னிக்கவும், இப்போது பதிலளிக்க முடியவில்லை.';
            }
            return ({
                opening: `Opening ${target} now.`,
                going_back: 'Going back now.',
                login_required: `Please sign in first to open ${target}.`,
                verify_required: `Please verify your account first to open ${target}.`,
                generic_error: 'Sorry, I could not hear or respond clearly. Please try again.',
                network_error: 'Unable to connect. Please check your internet connection.',
            })[key] || 'Sorry, please try again.';
        }

        handleDebugEvent(event, data = {}) {
            if (!this.debug) return;
            if (event === 'partial_transcript') this.debug.set('partial', data.text || '');
            if (event === 'ai_text_delta') this.debug.set('aiText', data.text || '');
            if (event === 'state_transition') this.debug.setStatus(data.machineState || '', 'info');
            if (event === 'live_token_request') this.debug.setStatus('REQUESTING TOKEN', 'info');
            if (event === 'mic_diag') this.debug.setMicDiag(data);
            if (event === 'ws_diag') this.debug.setWsDiag(data);
        }

        savePendingConfirmation(pending) {
            this.pendingConfirmation = pending;
            this.writeSession(STORAGE_KEY_PENDING_CONFIRM, JSON.stringify(pending));
        }

        loadPendingConfirmation() {
            const raw = this.readSession(STORAGE_KEY_PENDING_CONFIRM);
            if (!raw) return null;
            try {
                const parsed = JSON.parse(raw);
                if (!parsed || !parsed.action_token) return null;
                if (parsed.expires_at && new Date(parsed.expires_at).getTime() <= Date.now()) {
                    this.clearPendingConfirmation();
                    return null;
                }
                return parsed;
            } catch (_) {
                return null;
            }
        }

        clearPendingConfirmation() {
            this.pendingConfirmation = null;
            this.writeSession(STORAGE_KEY_PENDING_CONFIRM, '');
        }

        reportClientEvent(event, errorCode) {
            if (!this.config.clientEventUrl) return;
            try {
                fetch(this.config.clientEventUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrfToken },
                    credentials: 'same-origin',
                    body: JSON.stringify({ event, error_code: String(errorCode || '') }),
                }).catch(() => {});
            } catch (_) {}
        }

        readPref(key) {
            try { return window.localStorage.getItem(key); } catch (_) { return null; }
        }

        writePref(key, value) {
            try { window.localStorage.setItem(key, value); } catch (_) {}
        }

        readSession(key) {
            try { return window.sessionStorage.getItem(key); } catch (_) { return null; }
        }

        writeSession(key, value) {
            try { window.sessionStorage.setItem(key, value); } catch (_) {}
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.getElementById('maartoVoiceRoot');
        if (root) {
            window.maartoVoiceAssistant = new VoiceOnly3DAssistant(root);
        }
    });
})(window, document);
