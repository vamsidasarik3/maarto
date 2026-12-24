/**
 * Maarto Voice-Only Assistant — Dual-Layer Text-to-Speech Adapter
 *
 * Guarantees audible speech output across English, Hindi & Telugu:
 *  - Engine 'hybrid' (default):
 *      • English (en-IN): Instant browser speechSynthesis (<150ms), with automatic
 *        fallback to Gemini neural WAV TTS if browser playback errors or stalls.
 *      • Hindi (hi-IN) & Telugu (te-IN), or when OS lacks a matching voice:
 *        Gemini neural WAV TTS (/voice-assistant/tts) decoded via Web Audio API
 *        with real AnalyserNode lip-sync, falling back to browser TTS on error.
 *  - Engine 'gemini': Always tries Gemini neural WAV TTS first.
 *  - Engine 'browser': Browser speechSynthesis only.
 *  - Shared AudioContext unlocked inside the first tap gesture for autoplay safety.
 *  - Monotonic playId guarantees zero overlapping audio and clean barge-in cancels.
 */
(function (window) {
    'use strict';

    function sanitizeSpeechText(text) {
        return String(text || '')
            .replace(/https?:\/\/\S+/gi, '')
            .replace(/[*_`#>~]+/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    class TtsAdapter {
        constructor(options = {}) {
            this.synth = window.speechSynthesis || null;
            this.supportsBrowserTts = Boolean(this.synth && typeof window.SpeechSynthesisUtterance !== 'undefined');
            this.AudioCtxCtor = window.AudioContext || window.webkitAudioContext || null;

            this.serverTtsUrl = options.serverTtsUrl || '';
            this.engine = options.engine || 'hybrid'; // 'hybrid' | 'gemini' | 'browser'
            this.csrfToken = options.csrfToken || '';

            this.muted = false;
            this.isSpeaking = false;
            this.unlocked = false;
            this.playSeq = 0;

            // Web Audio handles (for Gemini neural WAV playback + real lip-sync)
            this.audioCtx = null;
            this.activeSource = null;
            this.activeAbort = null;
            this.audioBufferCache = new Map(); // Bounded LRU-style cache (max 16 short phrases <= 80 chars)

            // Browser speechSynthesis handles
            this.currentUtterance = null;
            this.pendingSpeakTimer = null;
            this.startSafetyTimer = null;
            this.keepAliveTimer = null;
            this.voices = [];

            // Duplicate playback guard
            this.lastSignature = null;
            this.lastSpokenAt = 0;

            // Sequential streaming sentence queue (prevents overlap while speaking sentence #1 immediately)
            this.queue = [];
            this.queueActive = false;
            this.queueClosed = true;
            this.queueCompletedAll = true;

            this.onStart = options.onStart || (() => {});
            this.onFirstAudio = options.onFirstAudio || (() => {});
            this.onEnd = options.onEnd || (() => {});
            this.onBoundary = options.onBoundary || (() => {});
            this.onAudioNode = options.onAudioNode || (() => {});
            this.onAudioRelease = options.onAudioRelease || (() => {});
            this.onFallback = options.onFallback || (() => {});
            this.onError = options.onError || (() => {});
            this.onDebug = options.onDebug || (() => {});

            if (this.supportsBrowserTts) {
                this.loadVoices();
                if (typeof this.synth.onvoiceschanged !== 'undefined') {
                    this.synth.onvoiceschanged = () => this.loadVoices();
                }
            }
        }

        loadVoices() {
            if (!this.supportsBrowserTts) return;
            try {
                this.voices = this.synth.getVoices() || [];
            } catch (_) {
                this.voices = [];
            }
        }

        ensureAudioContext() {
            if (!this.AudioCtxCtor) return null;
            if (!this.audioCtx) {
                try {
                    this.audioCtx = new this.AudioCtxCtor();
                } catch (_) {
                    return null;
                }
            }
            if (this.audioCtx.state === 'suspended') {
                this.audioCtx.resume().catch(() => {});
            }
            return this.audioCtx;
        }

        /**
         * Call inside a direct user gesture (tapping the 3D character) so both
         * Web Audio API and speechSynthesis satisfy browser autoplay policies.
         */
        unlock() {
            this.ensureAudioContext();
            if (!this.supportsBrowserTts || this.unlocked) return;
            try {
                this.loadVoices();
                if (this.synth.paused) this.synth.resume();
                const silent = new window.SpeechSynthesisUtterance(' ');
                silent.volume = 0;
                silent.rate = 2;
                this.synth.speak(silent);
                this.unlocked = true;
            } catch (_) {}
        }

        setMuted(muted) {
            this.muted = Boolean(muted);
            if (this.muted) {
                this.stop();
            }
        }

        pickVoice(bcp47) {
            if (!this.voices.length) {
                this.loadVoices();
            }
            const target = String(bcp47 || 'en-IN').toLowerCase();
            const prefix = target.split('-')[0];

            const exact = this.voices.filter((v) => v.lang.toLowerCase() === target);
            if (exact.length) {
                return exact.find((v) => /natural|google|microsoft|neural/i.test(v.name)) || exact[0];
            }

            const family = this.voices.filter((v) => v.lang.toLowerCase().startsWith(prefix));
            if (family.length) {
                return family.find((v) => /india|google|natural/i.test(v.name)) || family[0];
            }

            return null;
        }

        /**
         * Queue a streamed sentence so audio starts on sentence #1 while later sentences generate.
         * Never overlaps; preserves exact sentence order.
         */
        beginStreamQueue() {
            this.stop(true);
            this.queue = [];
            this.queueActive = true;
            this.queueClosed = false;
            this.queueCompletedAll = true;
        }

        enqueueSentence(text, bcp47 = 'en-IN') {
            const cleanText = sanitizeSpeechText(text);
            if (!cleanText || this.muted) return;
            if (!this.queueActive) {
                this.queue = [];
                this.queueActive = true;
                this.queueClosed = false;
                this.queueCompletedAll = true;
            }
            this.queue.push({ text: cleanText, bcp47 });
            if (!this.isSpeaking && !this.activeAbort && !this.activeSource && !this.currentUtterance) {
                this.playNextQueued();
            }
        }

        finishStreamQueue() {
            this.queueClosed = true;
            if (this.queueActive && this.queue.length === 0 && !this.isSpeaking && !this.activeAbort && !this.activeSource && !this.currentUtterance) {
                this.queueActive = false;
                this.onEnd(this.queueCompletedAll);
            }
        }

        playNextQueued() {
            if (!this.queueActive) return;
            if (this.queue.length === 0) {
                if (this.queueClosed) {
                    this.queueActive = false;
                    this.onEnd(this.queueCompletedAll);
                }
                return;
            }
            const next = this.queue.shift();
            this.speakSingle(next.text, next.bcp47, true);
        }

        speak(text, bcp47 = 'en-IN', options = {}) {
            const cleanText = sanitizeSpeechText(text);
            if (!cleanText) {
                this.onEnd(false);
                return;
            }

            // Prevent accidentally speaking the exact same reply twice within 1.5s
            const signature = bcp47 + '|' + cleanText;
            if (!options.force && signature === this.lastSignature && (Date.now() - this.lastSpokenAt) < 1500) {
                return;
            }
            this.lastSignature = signature;
            this.lastSpokenAt = Date.now();

            this.queue = [];
            this.queueActive = false;
            this.queueClosed = true;
            this.speakSingle(cleanText, bcp47, false);
        }

        speakSingle(cleanText, bcp47, fromQueue) {
            const wasActive = Boolean(this.isSpeaking || this.activeSource || this.activeAbort || (this.synth && (this.synth.speaking || this.synth.pending)));
            if (!fromQueue) {
                this.stop(true);
            }

            if (this.muted) {
                if (fromQueue) {
                    this.playNextQueued();
                } else {
                    this.onEnd(false);
                }
                return;
            }

            const myPlayId = ++this.playSeq;
            const voice = this.pickVoice(bcp47);
            const canUseServer = Boolean(this.serverTtsUrl && this.AudioCtxCtor);

            // Smart low-latency hybrid routing:
            // Prefer instant local browser voice (<150ms) whenever the OS actually has one (EN, HI, or TE).
            // Fall back to Gemini neural WAV TTS when no local voice is installed or when engine==='gemini'.
            const preferServer = (this.engine === 'gemini' && canUseServer)
                || (this.engine === 'hybrid' && canUseServer && !voice);

            const startPlayback = () => {
                if (myPlayId !== this.playSeq) return;
                if (preferServer) {
                    this.playServerTts(myPlayId, cleanText, bcp47, true);
                } else {
                    this.playBrowserTts(myPlayId, cleanText, bcp47, voice, canUseServer && this.engine !== 'browser');
                }
            };

            if (!fromQueue && wasActive && this.supportsBrowserTts) {
                this.pendingSpeakTimer = setTimeout(startPlayback, 40);
            } else {
                startPlayback();
            }
        }

        notifySegmentFinished(completedOk) {
            if (!completedOk) {
                this.queueCompletedAll = false;
            }
            if (this.queueActive) {
                this.playNextQueued();
            } else {
                this.onEnd(completedOk);
            }
        }

        async playServerTts(myPlayId, cleanText, bcp47, allowBrowserFallback) {
            const cacheKey = cleanText.length <= 80 ? (bcp47 + '|' + cleanText) : null;
            const cachedBuffer = cacheKey ? this.audioBufferCache.get(cacheKey) : null;

            const startBuffer = async (audioBuffer) => {
                if (myPlayId !== this.playSeq) return;
                const audioCtx = this.ensureAudioContext();
                if (!audioCtx) throw new Error('Web Audio API unavailable');
                if (audioCtx.state === 'suspended') {
                    await audioCtx.resume().catch(() => {});
                }
                const source = audioCtx.createBufferSource();
                source.buffer = audioBuffer;
                source.connect(audioCtx.destination);
                this.activeSource = source;
                this.onAudioNode(audioCtx, source);

                let ended = false;
                const finish = (errored) => {
                    if (ended) return;
                    ended = true;
                    if (this.activeSource === source) this.activeSource = null;
                    this.onAudioRelease();
                    if (myPlayId === this.playSeq) {
                        this.isSpeaking = false;
                        if (errored) this.onError('Audio playback failed.');
                        this.notifySegmentFinished(!errored);
                    }
                };
                source.onended = () => finish(false);

                this.isSpeaking = true;
                this.onFirstAudio(cachedBuffer ? 'gemini_cache' : 'gemini');
                this.onStart(cachedBuffer ? 'gemini_cache' : 'gemini');
                this.onDebug('audio_play_start', { source: cachedBuffer ? 'gemini_cache' : 'gemini_wav', durationSec: Number(audioBuffer.duration.toFixed(2)) });
                source.start(0);
            };

            if (cachedBuffer) {
                try {
                    await startBuffer(cachedBuffer);
                    return;
                } catch (_) {
                    this.audioBufferCache.delete(cacheKey);
                }
            }

            const controller = new AbortController();
            this.activeAbort = controller;
            const timeoutId = setTimeout(() => controller.abort(), 28000);
            this.onDebug('tts_request', { source: 'gemini_wav', lang: bcp47 });

            try {
                const res = await fetch(this.serverTtsUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'audio/wav, application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                    body: JSON.stringify({
                        text: cleanText.slice(0, 600),
                        language: bcp47,
                    }),
                });
                clearTimeout(timeoutId);

                if (myPlayId !== this.playSeq) return;
                this.activeAbort = null;
                this.onDebug('tts_response', { httpStatus: res.status, source: 'gemini_wav' });

                if (!res.ok) {
                    throw new Error('Server TTS HTTP ' + res.status);
                }

                const arrayBuffer = await res.arrayBuffer();
                if (myPlayId !== this.playSeq) return;

                const audioCtx = this.ensureAudioContext();
                if (!audioCtx) {
                    throw new Error('Web Audio API unavailable');
                }
                const audioBuffer = await audioCtx.decodeAudioData(arrayBuffer.slice(0));
                this.onDebug('tts_decoded', { durationSec: Number(audioBuffer.duration.toFixed(2)) });
                if (cacheKey) {
                    if (this.audioBufferCache.size >= 16) {
                        const oldestKey = this.audioBufferCache.keys().next().value;
                        this.audioBufferCache.delete(oldestKey);
                    }
                    this.audioBufferCache.set(cacheKey, audioBuffer);
                }
                await startBuffer(audioBuffer);
            } catch (err) {
                clearTimeout(timeoutId);
                if (this.activeAbort === controller) {
                    this.activeAbort = null;
                }
                if (myPlayId !== this.playSeq || (err && err.name === 'AbortError')) {
                    return;
                }

                this.onFallback('Gemini TTS unavailable — falling back to browser voice.');
                if (allowBrowserFallback && this.supportsBrowserTts) {
                    const voice = this.pickVoice(bcp47);
                    this.playBrowserTts(myPlayId, cleanText, bcp47, voice, false);
                } else {
                    this.isSpeaking = false;
                    this.onError('Speech audio could not be generated.');
                    this.notifySegmentFinished(false);
                }
            }
        }

        playBrowserTts(myPlayId, cleanText, bcp47, voice, allowServerFallback) {
            if (!this.supportsBrowserTts) {
                if (allowServerFallback && this.serverTtsUrl && this.AudioCtxCtor) {
                    this.playServerTts(myPlayId, cleanText, bcp47, false);
                } else {
                    this.onError('Speech playback is not supported in this browser.');
                    this.notifySegmentFinished(false);
                }
                return;
            }

            if (!voice && (bcp47 === 'hi-IN' || bcp47 === 'te-IN' || bcp47 === 'ta-IN')) {
                if (allowServerFallback && this.serverTtsUrl && this.AudioCtxCtor) {
                    this.playServerTts(myPlayId, cleanText, bcp47, false);
                } else {
                    const langName = bcp47 === 'ta-IN' ? 'Tamil' : (bcp47 === 'te-IN' ? 'Telugu' : 'Hindi');
                    this.onFallback('No ' + langName + ' voice installed on this device.');
                    this.onError('Missing local voice for ' + bcp47);
                    this.notifySegmentFinished(false);
                }
                return;
            }

            try {
                if (this.synth.paused) {
                    this.synth.resume();
                }

                const utterance = new window.SpeechSynthesisUtterance(cleanText);
                utterance.lang = bcp47;
                if (voice) {
                    utterance.voice = voice;
                }
                utterance.rate = 1.02;
                utterance.pitch = 1.0;

                let firedStart = false;

                utterance.onstart = () => {
                    if (myPlayId !== this.playSeq || this.currentUtterance !== utterance) return;
                    firedStart = true;
                    clearTimeout(this.startSafetyTimer);
                    this.isSpeaking = true;
                    this.startKeepAlive();
                    this.onFirstAudio('browser');
                    this.onStart('browser');
                    this.onDebug('audio_play_start', { source: 'browser_tts', lang: bcp47 });
                };

                utterance.onboundary = (event) => {
                    if (myPlayId !== this.playSeq || this.currentUtterance !== utterance) return;
                    if (event && typeof event.charIndex === 'number') {
                        this.onBoundary(cleanText.charAt(event.charIndex));
                    }
                };

                utterance.onend = () => {
                    if (myPlayId === this.playSeq && this.currentUtterance === utterance) {
                        clearTimeout(this.startSafetyTimer);
                        this.clearKeepAlive();
                        this.currentUtterance = null;
                        this.isSpeaking = false;
                        this.notifySegmentFinished(true);
                    }
                };

                utterance.onerror = (event) => {
                    if (myPlayId !== this.playSeq || this.currentUtterance !== utterance) return;
                    clearTimeout(this.startSafetyTimer);
                    this.clearKeepAlive();
                    this.currentUtterance = null;
                    this.isSpeaking = false;

                    if (event && (event.error === 'interrupted' || event.error === 'canceled')) {
                        return;
                    }

                    if (allowServerFallback && this.serverTtsUrl && this.AudioCtxCtor) {
                        this.onFallback('Browser TTS failed — falling back to Gemini audio.');
                        this.playServerTts(myPlayId, cleanText, bcp47, false);
                    } else {
                        this.onError('Voice playback failed.');
                        this.notifySegmentFinished(false);
                    }
                };

                this.currentUtterance = utterance;
                this.synth.speak(utterance);

                // Safety net: if browser speechSynthesis silently stalls without starting, escalate to Gemini TTS
                clearTimeout(this.startSafetyTimer);
                this.startSafetyTimer = setTimeout(() => {
                    if (myPlayId === this.playSeq && this.currentUtterance === utterance && !firedStart && !this.synth.speaking) {
                        this.clearKeepAlive();
                        this.currentUtterance = null;
                        this.isSpeaking = false;
                        try { this.synth.cancel(); } catch (_) {}

                        if (allowServerFallback && this.serverTtsUrl && this.AudioCtxCtor) {
                            this.onFallback('Browser TTS stalled — falling back to Gemini audio.');
                            this.playServerTts(myPlayId, cleanText, bcp47, false);
                        } else {
                            this.onError('Voice playback timed out.');
                            this.notifySegmentFinished(false);
                        }
                    }
                }, 2200);
            } catch (_) {
                clearTimeout(this.startSafetyTimer);
                this.clearKeepAlive();
                this.currentUtterance = null;
                this.isSpeaking = false;
                if (allowServerFallback && this.serverTtsUrl && this.AudioCtxCtor) {
                    this.playServerTts(myPlayId, cleanText, bcp47, false);
                } else {
                    this.onError('Voice playback unavailable.');
                    this.notifySegmentFinished(false);
                }
            }
        }

        startKeepAlive() {
            this.clearKeepAlive();
            this.keepAliveTimer = setInterval(() => {
                if (!this.supportsBrowserTts || !this.synth.speaking) {
                    this.clearKeepAlive();
                    return;
                }
                try {
                    this.synth.pause();
                    this.synth.resume();
                } catch (_) {}
            }, 10000);
        }

        clearKeepAlive() {
            if (this.keepAliveTimer) {
                clearInterval(this.keepAliveTimer);
                this.keepAliveTimer = null;
            }
        }

        stop(silent = false) {
            this.playSeq++;
            clearTimeout(this.pendingSpeakTimer);
            this.pendingSpeakTimer = null;
            clearTimeout(this.startSafetyTimer);
            this.startSafetyTimer = null;
            this.clearKeepAlive();

            const hadActive = Boolean(this.isSpeaking || this.activeSource || this.activeAbort || this.currentUtterance);

            if (this.activeAbort) {
                try { this.activeAbort.abort(); } catch (_) {}
                this.activeAbort = null;
            }

            if (this.activeSource) {
                try {
                    this.activeSource.onended = null;
                    this.activeSource.stop();
                    this.activeSource.disconnect();
                } catch (_) {}
                this.activeSource = null;
                this.onAudioRelease();
            }

            this.queue = [];
            this.queueActive = false;
            this.queueClosed = true;
            this.currentUtterance = null;
            this.isSpeaking = false;

            if (this.supportsBrowserTts) {
                try { this.synth.cancel(); } catch (_) {}
            }

            if (!silent && hadActive) {
                this.onEnd(false);
            }
        }

        dispose() {
            this.stop(true);
            this.audioBufferCache.clear();
            if (this.supportsBrowserTts) {
                this.synth.onvoiceschanged = null;
            }
            if (this.audioCtx) {
                try { this.audioCtx.close(); } catch (_) {}
                this.audioCtx = null;
            }
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.TtsAdapter = TtsAdapter;
})(window);
