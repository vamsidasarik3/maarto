/**
 * Maarto Voice-Only 3D AI Character Orchestrator
 *
 * Complete voice-only continuous conversation loop:
 *  Customer taps character -> mic opens -> end-of-speech detects complete sentence ->
 *  AI processes (Gemini) -> real audible speech plays (hybrid browser + Gemini WAV) ->
 *  3D character lip-syncs via live Web Audio AnalyserNode -> playback completes ->
 *  microphone automatically resumes listening (no re-tap required).
 *
 * Supports interruption (barge-in) via EITHER tapping the character OR speaking over
 * the assistant during playback. Zero text input, zero visible transcripts, zero text UI.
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
    const STORAGE_KEY_SESSION_ACTIVE = 'maarto_va_session_active';
    const STORAGE_KEY_PREV_ROUTE = 'maarto_va_prev_route';
    const STORAGE_KEY_CURRENT_ROUTE = 'maarto_va_current_route';
    const STORAGE_KEY_PENDING_CONFIRM = 'maarto_va_pending_confirm';

    class VoiceOnlyOrchestrator {
        constructor(root) {
            this.root = root;
            this.characterBtn = document.getElementById('mvCharacterBtn');
            this.canvasWrap = document.getElementById('mvCanvasWrap');
            this.csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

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
                avatar3dEnabled: root.dataset['3dEnabled'] === '1',
                vrmUrl: root.dataset.vrmUrl || '',
                threeCdn: root.dataset.threeCdn || 'https://cdn.jsdelivr.net/npm',
                threeVersion: root.dataset.threeVersion || '0.186.0',
                threeVrmVersion: root.dataset.threeVrmVersion || '3.6.1',
                city: root.dataset.city || 'Hyderabad',
                pagePath: root.dataset.pagePath || '/',
                audioFallback: root.dataset.audioFallback === '1',
                maxChars: parseInt(root.dataset.maxChars || '800', 10),
                authenticated: root.dataset.authenticated === '1',
                verified: root.dataset.verified === '1',
            };

            this.conversationUuid = this.readStorage(STORAGE_KEY_UUID) || null;
            this.language = this.readStorage(STORAGE_KEY_LANG) || root.dataset.defaultLang || 'auto';
            this.lastDetectedLang = this.readStorage(STORAGE_KEY_DETECTED_LANG) || null;
            this.pendingConfirmation = this.loadPendingConfirmation();

            this.state = 'idle';
            this.sessionActive = false;
            this.isBusy = false;
            this.activeTurnId = 0;
            this.consecutiveSilentTurns = 0;
            this.abortController = null;
            this.pendingNavigation = null;

            // Duplicate utterance suppression across rapid STT/network callbacks
            this.lastSubmittedSig = '';
            this.lastSubmittedAt = 0;

            this.rearmTimer = null;
            this.navFallbackTimer = null;
            this.errorResetTimer = null;
            this.moodResetTimer = null;
            this.pendingMood = 'neutral';

            // Track previous route for contextual "go back"
            const currentFull = window.location.pathname + window.location.search;
            const lastSeen = this.readStorage(STORAGE_KEY_CURRENT_ROUTE);
            if (lastSeen && lastSeen !== currentFull) {
                this.writeStorage(STORAGE_KEY_PREV_ROUTE, lastSeen);
            }
            this.writeStorage(STORAGE_KEY_CURRENT_ROUTE, currentFull);

            this.initAdapters();
            this.bindEvents();

            // Render the 3D character immediately on load (no chatbot panel or launcher)
            if (this.character3d) {
                this.character3d.ensureLoaded();
            } else {
                this.renderMinimalSvgFallback();
            }

            // Preserve voice continuity across page navigation when mic permission is already granted
            this.maybeResumeAfterNavigation();
        }

        initAdapters() {
            this.actions = new window.MaartoVoice.ActionDispatcher();
            this.debug = (this.config.debugMode && window.MaartoVoice.VoiceDebugPanel)
                ? new window.MaartoVoice.VoiceDebugPanel({
                    enabled: true,
                    silenceThresholdMs: this.config.liveEnabled ? this.config.liveSilenceMs : this.config.silenceTimeoutMs,
                    modeLabel: this.config.liveEnabled ? 'LIVE WS' : 'SSE',
                })
                : null;
            const dbg = (event, data) => this.handleDebugEvent(event, data);

            this.character3d = (this.config.avatar3dEnabled && window.MaartoVoice.Character3DController && this.canvasWrap)
                ? new window.MaartoVoice.Character3DController({
                    stageEl: this.characterBtn,
                    canvasWrap: this.canvasWrap,
                    vrmUrl: this.config.vrmUrl,
                    cdnBase: this.config.threeCdn,
                    threeVersion: this.config.threeVersion,
                    threeVrmVersion: this.config.threeVrmVersion,
                    defaultVisible: true,
                    onStatusChange: (status) => {
                        if (status === 'fallback') {
                            this.renderMinimalSvgFallback();
                            this.reportClientEvent('webgl_fallback', 'WEBGL_FALLBACK');
                        }
                    },
                })
                : null;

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
                    onStateChange: (nextState) => {
                        this.setState(nextState);
                    },
                    onMicLevel: (rms) => {
                        if (this.debug) this.debug.setMicLevel(rms);
                        if (this.character3d && typeof this.character3d.setMicLevel === 'function') {
                            this.character3d.setMicLevel(rms);
                        }
                    },
                    onVoiceLevel: (rms) => {
                        if (this.character3d && typeof this.character3d.setVoiceLevel === 'function') {
                            this.character3d.setVoiceLevel(rms);
                        }
                    },
                    onAudioSource: (audioCtx, srcNode) => {
                        if (this.character3d) {
                            this.character3d.attachAudioAnalyser(audioCtx, srcNode);
                        }
                    },
                    onToolAction: (navAction, onOpened) => {
                        // Execute navigation immediately using zero-reload Blade DOM swap (keeps Live WS open!)
                        this.actions.execute(navAction, {
                            softNav: true,
                            prevRoute: this.readStorage(STORAGE_KEY_PREV_ROUTE),
                            onComplete: onOpened,
                        });
                    },
                    onFallback: (msg) => {
                        console.warn('[MaartoLive] Falling back to SSE pipeline:', msg);
                        if (this.debug) {
                            this.debug.setMode('SSE FALLBACK');
                            this.debug.setSilenceThreshold(this.config.silenceTimeoutMs);
                            this.debug.setError('Live Connection', msg);
                        }
                        this.useLiveMode = false;
                        this.reportClientEvent('live_reconnect', 'LIVE_FALLBACK_SSE');
                        // Immediately continue user's click via SSE pipeline fallback
                        this.stt.start(this.language, this.config.audioFallback);
                    },
                    onError: (msg) => {
                        console.warn('[MaartoLive] Error:', msg);
                        if (this.debug) this.debug.setError('Live Error', msg);
                        this.flashErrorState(1600);
                        this.tts.speak('Sorry, I could not hear you. Please try again.', 'en-IN');
                    },
                    onTurnFinished: () => {
                        if (this.character3d) {
                            this.character3d.detachAudioAnalyser();
                        }
                        // One click = one turn: rest calmly in idle while keeping Live WS open!
                        this.setState('idle');
                    },
                })
                : null;

            this.tts = new window.MaartoVoice.TtsAdapter({
                serverTtsUrl: this.config.ttsUrl,
                engine: this.config.ttsEngine,
                csrfToken: this.csrfToken,
                onDebug: dbg,
                onAudioNode: (audioCtx, sourceNode) => {
                    if (this.character3d) {
                        this.character3d.attachAudioAnalyser(audioCtx, sourceNode);
                    }
                },
                onAudioRelease: () => {
                    if (this.character3d) {
                        this.character3d.detachAudioAnalyser();
                    }
                },
                onStart: () => {
                    this.setState('speaking');
                    // Enable hands-free voice barge-in while speaking in an active continuous session
                    if (this.sessionActive && this.stt && !this.pendingNavigation) {
                        this.stt.startBargeInMonitor(() => this.interruptAndListen());
                    }
                },
                onBoundary: (ch) => {
                    if (this.character3d) {
                        this.character3d.pulseSpeechBoundary(ch);
                    }
                },
                onEnd: (completedNormally) => {
                    if (this.stt) {
                        this.stt.stopBargeInMonitor();
                    }
                    if (this.pendingNavigation) {
                        this.executePendingNavigation();
                        return;
                    }
                    if (this.isBusy || (this.stt && this.stt.isListening)) {
                        return;
                    }
                    if (this.sessionActive && completedNormally !== false) {
                        if (this.pendingMood === 'happy' || this.pendingMood === 'sad') {
                            const moodToShow = this.pendingMood;
                            this.pendingMood = 'neutral';
                            this.showMoodThenResume(moodToShow, 2000, true);
                        } else {
                            this.setState('idle');
                            this.scheduleNextListen(280);
                        }
                    } else if (this.sessionActive) {
                        this.setState('idle');
                        this.scheduleNextListen(450);
                    } else if (this.pendingMood === 'happy' || this.pendingMood === 'sad') {
                        const moodToShow = this.pendingMood;
                        this.pendingMood = 'neutral';
                        this.showMoodThenResume(moodToShow, 2400, false);
                    } else {
                        this.setState('idle');
                    }
                },
                onFallback: (msg) => {
                    console.warn('[MaartoVoice TTS]', msg);
                    this.reportClientEvent('tts_fallback', 'TTS_FALLBACK');
                },
                onError: (msg) => {
                    console.warn('[MaartoVoice TTS ERROR]', msg);
                    this.reportClientEvent('tts_fallback', 'TTS_PLAYBACK_ERROR');
                    this.flashErrorState(1200);
                },
            });

            this.stt = new window.MaartoVoice.SttAdapter({
                silenceTimeoutMs: this.config.silenceTimeoutMs,
                initialNoSpeechMs: this.config.initialNoSpeechMs,
                onDebug: dbg,
                onStart: () => {
                    if (this.debug) {
                        this.debug.set('micState', 'ACTIVE');
                        this.debug.set('recState', this.stt.mode || 'ACTIVE');
                        this.debug.setStatus('LISTENING', 'ok');
                        this.debug.log('Microphone active — listening.');
                    }
                    this.setState('listening');
                },
                onInterim: (liveText) => {
                    if (this.debug) {
                        this.debug.set('partial', liveText);
                        this.debug.markSpeech(true);
                    }
                    if (this.state !== 'listening') {
                        this.setState('listening');
                    }
                },
                onFinal: (transcript, detectedLang) => {
                    if (this.debug) {
                        this.debug.set('final', transcript);
                        this.debug.set('lang', 'Lang: ' + (detectedLang || 'auto'));
                        this.debug.setStatus('PROCESSING SPEECH', 'info');
                        this.debug.log(`Final transcript (${detectedLang || 'auto'}): "${transcript}"`, 'ok');
                    }
                    this.consecutiveSilentTurns = 0;
                    if (detectedLang) {
                        this.rememberLanguage(detectedLang);
                    }
                    this.sendUtterance(transcript, detectedLang);
                },
                onAudioClip: (blob) => {
                    this.consecutiveSilentTurns = 0;
                    this.uploadAudioClip(blob);
                },
                onError: (err) => {
                    console.warn('[MaartoVoice STT]', err.code, err.message);

                    if (err.code === 'no-speech' && this.sessionActive) {
                        this.consecutiveSilentTurns++;
                        // Stay calm for 1 silent cycle, then rest cleanly back to idle (don't hold mic open forever)
                        if (this.consecutiveSilentTurns < 2) {
                            this.setState('idle');
                            this.scheduleNextListen(350);
                        } else {
                            this.consecutiveSilentTurns = 0;
                            this.sessionActive = false;
                            this.writeStorage(STORAGE_KEY_SESSION_ACTIVE, '0');
                            this.setState('idle');
                        }
                        return;
                    }

                    this.reportClientEvent('stt_failed', err.code || 'STT_ERROR');
                    this.consecutiveSilentTurns = 0;
                    this.sessionActive = false;
                    this.writeStorage(STORAGE_KEY_SESSION_ACTIVE, '0');
                    this.flashErrorState();
                },
                onEnd: () => {
                    // Only return to idle when NOT actively processing/speaking
                    if (!this.isBusy && !this.tts.isSpeaking && !this.stt.isListening && this.state === 'listening') {
                        this.setState('idle');
                    }
                },
            });

            if (this.lastDetectedLang) {
                this.stt.setDetectedLanguage(this.lastDetectedLang);
            }
        }

        bindEvents() {
            if (!this.characterBtn) return;

            this.characterBtn.addEventListener('click', () => {
                this.tts.unlock();
                this.handleCharacterTap();
            });

            document.addEventListener('keydown', (e) => {
                const liveActive = Boolean(this.live && (this.live.turnActive || this.live.isAiSpeaking || this.live.isConnecting || this.live.awaitingReply));
                if (e.key === 'Escape' && (liveActive || this.sessionActive || this.stt.isListening || this.tts.isSpeaking || this.isBusy)) {
                    this.stopSession();
                }
            });

            const cleanup = () => {
                this.clearTimers();
                if (this.abortController) {
                    this.abortController.abort();
                    this.abortController = null;
                }
                if (this.live) {
                    this.live.stop();
                }
                if (this.stt) {
                    this.stt.stopBargeInMonitor();
                    this.stt.abort();
                }
                if (this.tts) {
                    this.tts.dispose();
                }
                if (this.character3d) {
                    this.character3d.dispose();
                }
                if (this.debug) {
                    this.debug.dispose();
                }
            };
            window.addEventListener('beforeunload', cleanup);
            window.addEventListener('pagehide', (e) => {
                if (!e.persisted) {
                    cleanup();
                }
            });
        }

        handleCharacterTap() {
            this.clearTimers();
            if (this.debug) {
                this.debug.clearError();
                this.debug.resetTurnSilence();
                this.debug.log('Character activated by user tap.');
            }

            // Primary: Persistent Gemini 3.8 Live WebSocket (ONE CLICK = ONE TURN)
            if (this.useLiveMode && this.live) {
                if (this.live.isAiSpeaking || this.live.awaitingReply || this.live.turnActive || this.live.isConnecting) {
                    const reason = this.live.isConnecting
                        ? 'User tap cancelled pending Live connection'
                        : (this.live.isAiSpeaking ? 'User tap interrupted speaking audio' : 'User tap stopped active turn');
                    if (this.debug) this.debug.log(reason, 'warn');
                    this.live.interruptAndIdle(reason);
                    return;
                }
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

            // Fallback SSE Pipeline: Tap barge-in while speaking: stop audio immediately and listen for new command
            if (this.tts.isSpeaking) {
                this.interruptAndListen();
                return;
            }

            // Tap while listening or waiting inside an active session stops everything cleanly
            if (this.stt.isListening || this.stt.isStarting) {
                this.stopSession();
                return;
            }

            // Tap while thinking cancels the stale turn and lets the user speak fresh
            if (this.isBusy) {
                this.interruptAndListen();
                return;
            }

            // Start continuous hands-free voice conversation (stays idle until real mic verification succeeds)
            this.consecutiveSilentTurns = 0;
            this.sessionActive = true;
            this.writeStorage(STORAGE_KEY_SESSION_ACTIVE, '1');
            this.stt.start(this.language, this.config.audioFallback);
        }

        interruptAndListen() {
            this.clearTimers();
            this.pendingNavigation = null;
            this.activeTurnId++;
            if (this.abortController) {
                this.abortController.abort();
                this.abortController = null;
            }
            this.isBusy = false;
            if (this.stt.isListening) {
                this.stt.abort();
            }
            this.stt.stopBargeInMonitor();
            this.tts.stop(true);
            this.consecutiveSilentTurns = 0;
            this.sessionActive = true;
            this.writeStorage(STORAGE_KEY_SESSION_ACTIVE, '1');
            this.stt.start(this.language, this.config.audioFallback);
        }

        stopSession() {
            this.clearTimers();
            this.pendingNavigation = null;
            this.activeTurnId++;
            this.consecutiveSilentTurns = 0;
            this.sessionActive = false;
            this.writeStorage(STORAGE_KEY_SESSION_ACTIVE, '0');
            if (this.abortController) {
                this.abortController.abort();
                this.abortController = null;
            }
            if (this.live) {
                this.live.interruptAndIdle();
            }
            this.stt.abort();
            this.tts.stop(true);
            this.isBusy = false;
            this.setState('idle');
        }

        scheduleNextListen(delayMs = 280) {
            clearTimeout(this.rearmTimer);
            this.rearmTimer = setTimeout(() => {
                if (!this.sessionActive || this.isBusy || this.tts.isSpeaking || this.stt.isListening || this.stt.isStarting || this.pendingNavigation) {
                    return;
                }
                this.stt.start(this.language, this.config.audioFallback);
            }, delayMs);
        }

        rememberLanguage(bcp47) {
            if (bcp47 === 'en-IN' || bcp47 === 'hi-IN' || bcp47 === 'te-IN') {
                this.lastDetectedLang = bcp47;
                this.writeStorage(STORAGE_KEY_DETECTED_LANG, bcp47);
                if (this.stt) {
                    this.stt.setDetectedLanguage(bcp47);
                }
            }
        }

        setState(nextState) {
            this.state = nextState;
            if (this.characterBtn) {
                this.characterBtn.setAttribute('data-state', nextState);
                this.characterBtn.setAttribute(
                    'aria-pressed',
                    (nextState === 'listening' || nextState === 'speaking' || nextState === 'thinking') ? 'true' : 'false'
                );
            }
            if (this.character3d) {
                this.character3d.setState(nextState);
            }
        }

        flashErrorState(durationMs = 1500) {
            this.setState('error');
            clearTimeout(this.errorResetTimer);
            this.errorResetTimer = setTimeout(() => {
                if (!this.isBusy && !this.stt.isListening && !this.tts.isSpeaking) {
                    this.setState('idle');
                }
            }, durationMs);
        }

        async uploadAudioClip(blob) {
            const turnId = ++this.activeTurnId;
            this.isBusy = true;
            this.setState('thinking');

            const form = new FormData();
            form.append('audio', blob, 'clip.webm');
            form.append('language', this.language);

            try {
                const controller = new AbortController();
                this.abortController = controller;
                const timer = setTimeout(() => controller.abort(), 30000);
                const res = await fetch(this.config.audioUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, Accept: 'application/json' },
                    body: form,
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                clearTimeout(timer);

                if (turnId !== this.activeTurnId) return;
                this.abortController = null;
                this.isBusy = false;

                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok || !data.transcript) {
                    this.flashErrorState();
                    this.tts.speak('Sorry, I could not hear that clearly. Please try again.', this.lastDetectedLang || 'en-IN');
                    return;
                }

                const detected = data.detected_language || this.lastDetectedLang || 'en-IN';
                this.rememberLanguage(detected);
                await this.sendUtterance(data.transcript, detected);
            } catch (err) {
                if (turnId !== this.activeTurnId) return;
                this.abortController = null;
                this.isBusy = false;
                if (err && err.name === 'AbortError') return;
                this.flashErrorState();
                this.tts.speak('Unable to process audio right now. Please try again.', this.lastDetectedLang || 'en-IN');
            }
        }

        async sendUtterance(rawText, detectedLang = null) {
            const text = String(rawText || '').trim().slice(0, this.config.maxChars);
            if (!text) return;

            // Deduplicate identical requests within 2.2s
            const sig = text.toLowerCase().replace(/\s+/g, ' ');
            const now = Date.now();
            if (sig === this.lastSubmittedSig && (now - this.lastSubmittedAt) < 2200) {
                return;
            }
            this.lastSubmittedSig = sig;
            this.lastSubmittedAt = now;

            // Cancel any previous in-flight turn so only the latest command wins
            if (this.abortController) {
                this.abortController.abort();
                this.abortController = null;
            }
            this.tts.stop(true);
            this.stt.stopBargeInMonitor();

            const effectiveSpeakLang = detectedLang || (this.language !== 'auto' ? this.language : (this.lastDetectedLang || 'en-IN'));

            // 0. Spoken stop command lets the customer end the continuous session hands-free
            if (typeof this.actions.detectStopIntent === 'function' && this.actions.detectStopIntent(text)) {
                this.stopSession();
                return;
            }

            // 1. Voice-only confirmation for a pending consequential action draft (e.g. Add to Cart / Booking / Support)
            if (this.pendingConfirmation && this.config.confirmUrl) {
                const decision = this.actions.detectVoiceConfirmation(text);
                if (decision) {
                    await this.submitPendingConfirmation(decision, effectiveSpeakLang);
                    return;
                }
                // User moved on to a new command -> clear stale draft locally
                this.clearPendingConfirmation();
            }

            // 2. Fast local deterministic navigation & direct filtered search (< 1 ms, zero Gemini round-trip)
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

            const turnId = ++this.activeTurnId;
            const turnStartedAt = performance.now();
            this.isBusy = true;
            this.setState('thinking');

            const controller = new AbortController();
            this.abortController = controller;
            const timeoutId = setTimeout(() => controller.abort(), 35000);

            // Primary fast path: real-time SSE sentence streaming -> audio begins on sentence #1!
            if (this.config.streamUrl && window.ReadableStream && window.TextDecoder) {
                try {
                    const streamOk = await this.runStreamingTurn(text, turnId, turnStartedAt, effectiveSpeakLang, controller);
                    clearTimeout(timeoutId);
                    if (streamOk) {
                        return;
                    }
                } catch (err) {
                    if (turnId !== this.activeTurnId || (err && err.name === 'AbortError')) {
                        clearTimeout(timeoutId);
                        this.isBusy = false;
                        this.abortController = null;
                        this.setState('idle');
                        return;
                    }
                    // Fall through cleanly to non-streaming /voice-assistant/message fallback
                }
            }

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
                            path: this.config.pagePath,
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
                    this.writeStorage(STORAGE_KEY_UUID, data.conversation_uuid);
                }

                const speakLang = data.speak_lang || effectiveSpeakLang;
                this.rememberLanguage(speakLang);

                if (!res.ok || !data.ok) {
                    const errMsg = data.message || this.localizedPhrase('generic_error', speakLang);
                    this.pendingMood = 'neutral';
                    this.flashErrorState();
                    this.tts.speak(errMsg, speakLang);
                    return;
                }

                // Apply honest backend mood ('happy' when found/greeted, 'sad' when nothing found!)
                const mood = (data.mood === 'happy' || data.mood === 'sad') ? data.mood : 'neutral';
                this.pendingMood = mood;
                if (this.character3d && typeof this.character3d.setMood === 'function') {
                    this.character3d.setMood(mood);
                }

                const reply = data.reply_text || '';
                if (data.pending_confirmation && data.pending_confirmation.action_token) {
                    this.savePendingConfirmation(data.pending_confirmation);
                }
                const autoAction = Array.isArray(data.actions)
                    ? data.actions.find((a) => a && a.auto === true && (a.type === 'open_page' || a.type === 'go_back' || a.type === 'fill_search'))
                    : null;

                if (autoAction) {
                    this.queueNavigationAfterSpeech(autoAction, reply, speakLang);
                } else {
                    this.tts.speak(reply, speakLang);
                }
            } catch (err) {
                clearTimeout(timeoutId);
                if (turnId !== this.activeTurnId) return;
                this.abortController = null;
                this.isBusy = false;
                if (err && err.name === 'AbortError') {
                    this.setState('idle');
                    return;
                }
                this.flashErrorState();
                this.tts.speak(this.localizedPhrase('network_error', effectiveSpeakLang), effectiveSpeakLang);
            }
        }

        async runStreamingTurn(text, turnId, turnStartedAt, effectiveSpeakLang, controller) {
            if (this.debug) {
                this.debug.setStatus('SENDING REQUEST TO AI', 'info');
                this.debug.setAiStage('Stream initiated', { startTime: true, text: '' });
                this.debug.log(`Sending SSE stream request: "${text}"`);
            }
            const res = await fetch(this.config.streamUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'text/event-stream',
                    'X-CSRF-TOKEN': this.csrfToken,
                },
                credentials: 'same-origin',
                signal: controller.signal,
                body: JSON.stringify({
                    message: text,
                    conversation_uuid: this.conversationUuid,
                    language: this.language,
                    page_context: {
                        path: this.config.pagePath,
                        city: this.config.city,
                    },
                }),
            });

            if (!res.ok || !res.body) {
                if (this.debug) {
                    this.debug.setAiStage('Stream failed', { httpStatus: res.status, error: `HTTP ${res.status}` });
                }
                return false;
            }
            if (this.debug) {
                this.debug.setStatus('WAITING FOR AI RESPONSE', 'info');
                this.debug.setAiStage('Streaming response', { httpStatus: res.status });
            }

            const reader = res.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let queuedCount = 0;
            let firstSentenceAt = null;
            let donePayload = null;

            this.tts.beginStreamQueue();

            while (true) {
                const { value, done } = await reader.read();
                if (turnId !== this.activeTurnId) {
                    try { await reader.cancel(); } catch (_) {}
                    return true;
                }
                if (done) break;
                buffer += decoder.decode(value, { stream: true });

                let sepIdx;
                while ((sepIdx = buffer.indexOf('\n\n')) !== -1) {
                    const rawEvent = buffer.slice(0, sepIdx);
                    buffer = buffer.slice(sepIdx + 2);
                    const lines = rawEvent.split('\n');
                    let eventName = 'message';
                    let dataLine = '';
                    for (const line of lines) {
                        if (line.startsWith('event:')) eventName = line.slice(6).trim();
                        else if (line.startsWith('data:')) dataLine += line.slice(5).trim();
                    }
                    if (!dataLine) continue;
                    let payload = null;
                    try { payload = JSON.parse(dataLine); } catch (_) { continue; }

                    if (eventName === 'meta' && payload.conversation_uuid) {
                        this.conversationUuid = payload.conversation_uuid;
                        this.writeStorage(STORAGE_KEY_UUID, payload.conversation_uuid);
                    } else if (eventName === 'sentence' && payload.text) {
                        if (firstSentenceAt === null) {
                            firstSentenceAt = Math.round(performance.now() - turnStartedAt);
                        }
                        const sLang = payload.speak_lang || effectiveSpeakLang;
                        this.rememberLanguage(sLang);
                        queuedCount++;
                        this.tts.enqueueSentence(payload.text, sLang);
                    } else if (eventName === 'done') {
                        donePayload = payload;
                    }
                }
            }

            this.abortController = null;
            this.isBusy = false;

            if (!donePayload) {
                this.tts.stop(true);
                return false;
            }

            if (donePayload.conversation_uuid) {
                this.conversationUuid = donePayload.conversation_uuid;
                this.writeStorage(STORAGE_KEY_UUID, donePayload.conversation_uuid);
            }

            const speakLang = donePayload.speak_lang || effectiveSpeakLang;
            this.rememberLanguage(speakLang);

            if (!donePayload.ok) {
                if (this.debug) {
                    this.debug.setError('AI Response', donePayload.message || 'AI error');
                }
                this.tts.stop(true);
                this.pendingMood = 'neutral';
                this.flashErrorState();
                this.tts.speak(donePayload.message || this.localizedPhrase('generic_error', speakLang), speakLang);
                return true;
            }

            const mood = (donePayload.mood === 'happy' || donePayload.mood === 'sad') ? donePayload.mood : 'neutral';
            this.pendingMood = mood;
            if (this.character3d && typeof this.character3d.setMood === 'function') {
                this.character3d.setMood(mood);
            }

            if (donePayload.pending_confirmation && donePayload.pending_confirmation.action_token) {
                this.savePendingConfirmation(donePayload.pending_confirmation);
            }

            const autoAction = Array.isArray(donePayload.actions)
                ? donePayload.actions.find((a) => a && a.auto === true && (a.type === 'open_page' || a.type === 'go_back' || a.type === 'fill_search'))
                : null;
            if (autoAction) {
                this.pendingNavigation = autoAction;
                clearTimeout(this.navFallbackTimer);
                this.navFallbackTimer = setTimeout(() => {
                    if (this.pendingNavigation) {
                        this.executePendingNavigation();
                    }
                }, 22000);
            }

            if (queuedCount === 0 && donePayload.reply_text) {
                this.tts.enqueueSentence(donePayload.reply_text, speakLang);
            }
            this.tts.finishStreamQueue();

            this.lastTimings = {
                first_sentence_ms: firstSentenceAt,
                total_stream_ms: Math.round(performance.now() - turnStartedAt),
                backend: donePayload.meta && donePayload.meta.timings ? donePayload.meta.timings : null,
            };
            if (this.debug) {
                this.debug.setStatus('AI RESPONSE RECEIVED', 'ok');
                this.debug.setAiStage('Completed', {
                    respMs: firstSentenceAt,
                    totalMs: this.lastTimings.total_stream_ms,
                    text: donePayload.reply_text || '',
                });
                this.debug.log(`AI stream completed (first=${firstSentenceAt}ms, total=${this.lastTimings.total_stream_ms}ms).`, 'ok');
            }

            return true;
        }

        localizedPhrase(key, lang, target = '') {
            if (lang === 'hi-IN') {
                const hi = {
                    opening: `${target} खोल रहा हूँ।`,
                    going_back: 'पिछले पेज पर जा रहा हूँ।',
                    login_required: `${target} देखने के लिए कृपया पहले साइन इन करें।`,
                    verify_required: `${target} देखने के लिए कृपया अपना खाता सत्यापित करें।`,
                    generic_error: 'माफ़ कीजिए, अभी जवाब नहीं मिल सका। कृपया फिर से बोलें।',
                    network_error: 'कनेक्ट नहीं हो सका। कृपया अपना इंटरनेट जांचें।',
                };
                return hi[key] || hi.generic_error;
            }
            if (lang === 'te-IN') {
                const te = {
                    opening: `${target} తెరుస్తున్నాను.`,
                    going_back: 'మునుపటి పేజీకి వెళ్తున్నాను.',
                    login_required: `${target} తెరవడానికి దయచేసి ముందుగా సైన్ ఇన్ చేయండి.`,
                    verify_required: `${target} తెరవడానికి దయచేసి మీ ఖాతాను ధృవీకరించండి.`,
                    generic_error: 'క్షమించండి, ప్రస్తుతం సమాధానం ఇవ్వలేకపోయాను. దయచేసి మళ్లీ మాట్లాడండి.',
                    network_error: 'కనెక్ట్ కాలేకపోయాను. దయచేసి మీ ఇంటర్నెట్ తనిఖీ చేయండి.',
                };
                return te[key] || te.generic_error;
            }
            const en = {
                opening: `Opening ${target} now.`,
                going_back: 'Going back now.',
                login_required: `Please sign in first to open ${target}.`,
                verify_required: `Please verify your account first to open ${target}.`,
                generic_error: 'Sorry, I could not respond right now.',
                network_error: 'Unable to connect. Please check your internet connection.',
            };
            return en[key] || en.generic_error;
        }

        queueNavigationAfterSpeech(action, spokenMessage, speakLang) {
            this.pendingNavigation = action;
            this.tts.speak(spokenMessage, speakLang);
            // Generous fallback so browser-to-Gemini TTS fallback audio isn't cut off mid-flight
            clearTimeout(this.navFallbackTimer);
            const fallbackWait = 22000;
            this.navFallbackTimer = setTimeout(() => {
                if (this.pendingNavigation) {
                    this.executePendingNavigation();
                }
            }, fallbackWait);
        }

        executePendingNavigation() {
            const action = this.pendingNavigation;
            this.pendingNavigation = null;
            clearTimeout(this.navFallbackTimer);
            if (!action) return;
            this.actions.execute(action, {
                softNav: true,
                prevRoute: this.readStorage(STORAGE_KEY_PREV_ROUTE),
                beforeNavigate: () => {
                    this.writeStorage(STORAGE_KEY_SESSION_ACTIVE, this.sessionActive ? '1' : '0');
                },
            });
        }

        renderMinimalSvgFallback() {
            if (!this.canvasWrap) return;
            const ns = 'http://www.w3.org/2000/svg';
            const wrap = document.createElement('span');
            wrap.className = 'mv-fallback-orb';
            const svg = document.createElementNS(ns, 'svg');
            svg.setAttribute('viewBox', '0 0 120 120');
            svg.setAttribute('aria-hidden', 'true');

            const body = document.createElementNS(ns, 'circle');
            body.setAttribute('cx', '60'); body.setAttribute('cy', '60'); body.setAttribute('r', '44');
            body.setAttribute('fill', '#0EA019');
            svg.appendChild(body);

            const visor = document.createElementNS(ns, 'ellipse');
            visor.setAttribute('cx', '60'); visor.setAttribute('cy', '62'); visor.setAttribute('rx', '32'); visor.setAttribute('ry', '24');
            visor.setAttribute('fill', '#FFFDF9');
            svg.appendChild(visor);

            const eyeL = document.createElementNS(ns, 'circle');
            eyeL.setAttribute('cx', '48'); eyeL.setAttribute('cy', '57'); eyeL.setAttribute('r', '5');
            eyeL.setAttribute('fill', '#1E2420');
            svg.appendChild(eyeL);

            const eyeR = document.createElementNS(ns, 'circle');
            eyeR.setAttribute('cx', '72'); eyeR.setAttribute('cy', '57'); eyeR.setAttribute('r', '5');
            eyeR.setAttribute('fill', '#1E2420');
            svg.appendChild(eyeR);

            const mouth = document.createElementNS(ns, 'path');
            mouth.setAttribute('d', 'M48 70 Q60 79 72 70');
            mouth.setAttribute('fill', 'none'); mouth.setAttribute('stroke', '#FE760E');
            mouth.setAttribute('stroke-width', '4'); mouth.setAttribute('stroke-linecap', 'round');
            svg.appendChild(mouth);

            wrap.appendChild(svg);
            this.canvasWrap.textContent = '';
            this.canvasWrap.appendChild(wrap);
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
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        action_token: pending.action_token,
                        decision,
                    }),
                });
                this.isBusy = false;
                const data = await res.json().catch(() => ({}));
                const spoken = data.message || (decision === 'approve' ? 'Done.' : 'Cancelled.');
                if (!res.ok || !data.ok) {
                    this.pendingMood = 'neutral';
                    this.flashErrorState();
                } else {
                    this.pendingMood = decision === 'approve' ? 'happy' : 'neutral';
                    if (this.character3d && typeof this.character3d.setMood === 'function') {
                        this.character3d.setMood(this.pendingMood);
                    }
                }
                // If user confirmed adding an item to cart, navigate cleanly to Cart so they see the result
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
                this.flashErrorState();
                this.tts.speak(this.localizedPhrase('network_error', speakLang), speakLang);
            }
        }

        savePendingConfirmation(pending) {
            this.pendingConfirmation = pending;
            try {
                this.writeStorage(STORAGE_KEY_PENDING_CONFIRM, JSON.stringify(pending));
            } catch (_) {}
        }

        loadPendingConfirmation() {
            const raw = this.readStorage(STORAGE_KEY_PENDING_CONFIRM);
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
            try {
                window.sessionStorage.removeItem(STORAGE_KEY_PENDING_CONFIRM);
            } catch (_) {}
        }

        maybeResumeAfterNavigation() {
            if (this.readStorage(STORAGE_KEY_SESSION_ACTIVE) !== '1') return;
            if (!this.stt || !this.stt.isSecureForMic()) return;
            if (!navigator.permissions || typeof navigator.permissions.query !== 'function') return;

            navigator.permissions.query({ name: 'microphone' }).then((status) => {
                if (status.state === 'granted' && !this.sessionActive && !this.isBusy && !this.tts.isSpeaking) {
                    this.sessionActive = true;
                    this.scheduleNextListen(700);
                }
            }).catch(() => {});
        }

        showMoodThenResume(mood, durationMs = 2200, resumeListening = false) {
            this.setState(mood);
            clearTimeout(this.moodResetTimer);
            this.moodResetTimer = setTimeout(() => {
                if (this.isBusy || this.stt.isListening || this.tts.isSpeaking) return;
                if (this.character3d && typeof this.character3d.setMood === 'function') {
                    this.character3d.setMood('neutral');
                }
                if (resumeListening && this.sessionActive) {
                    this.scheduleNextListen(120);
                } else {
                    this.setState('idle');
                }
            }, durationMs);
        }

        handleDebugEvent(event, data = {}) {
            const d = this.debug;
            if (!d) return;
            switch (event) {
                case 'mic_requested':
                    d.set('micState', 'REQUESTED');
                    d.setStatus('MICROPHONE REQUESTED', 'info');
                    d.log('Microphone permission requested.');
                    break;
                case 'mic_granted':
                    d.set('micState', 'GRANTED');
                    d.setStatus('MICROPHONE GRANTED', 'ok');
                    d.log('Microphone permission granted.', 'ok');
                    break;
                case 'mic_denied':
                    d.set('micState', 'DENIED');
                    d.setError('Microphone', 'Permission denied or unavailable: ' + (data.error || 'denied'));
                    break;
                case 'mic_level':
                    d.setMicLevel(data.rms);
                    break;
                case 'speech_detected':
                    d.markSpeech(true);
                    break;
                case 'silence_reached':
                    d.markSilenceSubmitted();
                    d.setStatus('SILENCE DETECTED', 'warn');
                    break;
                case 'live_token_request':
                    d.setStatus('INITIALIZING', 'info');
                    d.setAiStage('Minting Live token', { startTime: true });
                    d.log('Requesting Gemini Live ephemeral token.');
                    break;
                case 'live_token_response':
                    d.setAiStage(data.ok ? 'Token minted' : 'Token failed', {
                        httpStatus: data.httpStatus,
                        error: data.error || '',
                    });
                    d.log(`Live token HTTP ${data.httpStatus} (${data.model || 'n/a'}, ${data.tokenMs ?? '—'} ms).`, data.ok ? 'ok' : 'error');
                    break;
                case 'mic_diag':
                    d.setMicDiagnostics(data);
                    break;
                case 'ws_diag':
                    d.setWsDiagnostics(data);
                    break;
                case 'state_transition':
                    d.setStatus(data.machineState || 'IDLE', data.machineState === 'ERROR' ? 'error' : (data.machineState === 'LISTENING' || data.machineState === 'SPEAKING' ? 'ok' : 'info'));
                    if (data.reason) {
                        d.log(`[${data.machineState}] ${data.reason}`, data.machineState === 'ERROR' ? 'error' : 'info');
                    }
                    break;
                case 'note':
                    if (data.msg) d.log(data.msg, data.level || 'info');
                    break;
                case 'live_connected':
                    d.set('micState', 'ACTIVE');
                    d.set('recState', 'LIVE WS (gemini-3.8-live)');
                    d.setStatus('LISTENING', 'ok');
                    d.log(`Gemini Live setup complete (handshake ${data.setupMs ?? '—'} ms).`, 'ok');
                    break;
                case 'partial_transcript':
                    d.set('partial', data.text || '—');
                    d.set('lang', 'Lang: ' + (data.lang || 'auto'));
                    d.markSpeech(true);
                    break;
                case 'ai_text_delta':
                    d.setAiStage('Receiving AI response', { text: data.text || '—' });
                    break;
                case 'live_tool_result':
                    d.log(`Tool "${data.tool}" HTTP ${data.httpStatus} (actions=${data.actions}).`, 'ok');
                    d.setAiStage(`Tool: ${data.tool}`, { httpStatus: data.httpStatus });
                    break;
                case 'live_turn_complete':
                    if (data.heard) d.set('final', data.heard);
                    else d.set('final', 'No speech detected');
                    if (data.reply) d.set('aiText', data.reply);
                    d.setAiStage('Completed', {
                        respMs: data.timings ? data.timings.speech_end_to_first_audio_ms : null,
                        totalMs: data.timings ? data.timings.speech_end_to_tool_call_ms : null,
                    });
                    d.log('Turn completed.', 'ok');
                    break;
                case 'tts_request':
                    d.setStatus('GENERATING AUDIO', 'info');
                    d.setTtsStage('Request initiated', { source: data.source, playing: false, error: '' });
                    d.log(`TTS request initiated (${data.source}, ${data.lang}).`);
                    break;
                case 'tts_response':
                    d.setTtsStage(`HTTP ${data.httpStatus}`, { source: data.source });
                    break;
                case 'tts_decoded':
                    d.setTtsStage('Decoded OK', { decoded: 'YES', duration: `${data.durationSec}s` });
                    d.log(`TTS audio decoded (${data.durationSec}s).`, 'ok');
                    break;
                case 'audio_play_start':
                    d.setStatus('SPEAKING', 'ok');
                    d.setTtsStage('Audio playing', { source: data.source, playing: true, duration: data.durationSec ? `${data.durationSec}s` : 'stream', error: '' });
                    d.log(`Audio playback started (${data.source}).`, 'ok');
                    break;
                case 'audio_play_end':
                    d.setStatus('RESPONSE COMPLETED', 'ok');
                    d.setTtsStage('Completed', { playing: false });
                    d.log(`Audio playback completed (${data.source}).`, 'ok');
                    break;
                default:
                    break;
            }
        }

        clearTimers() {
            clearTimeout(this.rearmTimer);
            clearTimeout(this.navFallbackTimer);
            clearTimeout(this.errorResetTimer);
            clearTimeout(this.moodResetTimer);
        }

        reportClientEvent(event, errorCode) {
            if (!this.config.clientEventUrl) return;
            try {
                fetch(this.config.clientEventUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({ event, error_code: String(errorCode || '') }),
                }).catch(() => {});
            } catch (_) {}
        }

        readStorage(key) {
            try { return window.sessionStorage.getItem(key); } catch (_) { return null; }
        }

        writeStorage(key, value) {
            try { window.sessionStorage.setItem(key, value); } catch (_) {}
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const root = document.getElementById('maartoVoiceRoot');
        if (root) {
            window.maartoVoiceAssistant = new VoiceOnlyOrchestrator(root);
        }
    });
})(window, document);
