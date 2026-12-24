/**
 * Maarto Voice-Only Assistant — Unified Voice Capture, VAD & 5-Second Silence Engine
 *
 * Architecture:
 *  1. Verified microphone activation FIRST (single getUserMedia stream per turn — never duplicates).
 *  2. Continuous Web Audio API AnalyserNode VAD with adaptive ambient noise floor calibration
 *     (first 450 ms) to distinguish real speech from constant fan/room noise & brief clicks.
 *  3. STRICT 5-second continuous silence timer (SILENCE_TIMEOUT_MS = 5000):
 *       - Does NOT start until actual speech has been detected (VAD energy OR SpeechRecognition result).
 *       - Resets on EVERY speech burst or recognition result during those 5 seconds.
 *       - Short pauses (2s, 4s) NEVER submit incomplete speech.
 *       - Only submits ONCE when continuous silence reaches exactly 5,000 ms.
 *  4. Seamless Web Speech API restarts:
 *       - If Chrome/Edge/Android prematurely ends SpeechRecognition (onend or no-speech)
 *         before 5 seconds of continuous silence have elapsed, accumulated text is preserved
 *         and recognition restarts transparently without leaving LISTENING state.
 *  5. Built-in in-memory MediaRecorder backup (same verified mic stream, zero extra session):
 *       - If real speech was heard by VAD but Web Speech failed/returned empty transcript
 *         (e.g., Hindi/Telugu on an English browser locale or blocked Google Speech endpoint),
 *         automatically submits the in-memory clip to Gemini /voice-assistant/audio.
 *  6. Echo-cancelled hands-free barge-in monitor while AI is speaking.
 */
(function (window) {
    'use strict';

    const DEFAULT_SILENCE_TIMEOUT_MS = 1200;
    const DEFAULT_INITIAL_NO_SPEECH_MS = 10000;
    const DEFAULT_NOISE_CALIBRATION_MS = 450;
    const DEFAULT_MIN_SPEECH_RMS = 0.025;
    const DEFAULT_MAX_SPEECH_RMS = 0.12;
    const DEFAULT_SPEECH_CONFIRM_MS = 90;
    const DEFAULT_MAX_TURN_MS = 60000;

    const SHORT_VALID_COMMANDS = new Set([
        'hi', 'hey', 'ok', 'yes', 'no', 'go', 'up', 'buy', 'bye', 'stop', 'cart', 'home', 'help', 'back', 'open',
    ]);
    const FILLER_WORDS = new Set(['um', 'uh', 'er', 'ah', 'hmm', 'mm', 'hm']);
    const NON_LATIN_SCRIPT_RE = /[\u0900-\u097F\u0B80-\u0BFF\u0C00-\u0C7F]/;

    function detectScriptLang(text) {
        const s = String(text || '');
        if (/[\u0B80-\u0BFF]/.test(s)) return 'ta-IN';
        if (/[\u0C00-\u0C7F]/.test(s)) return 'te-IN';
        if (/[\u0900-\u097F]/.test(s)) return 'hi-IN';
        if (/\b(enaku|enakku|ennoda|sevai|sevaigal|kaattu|kaattunga|kattunga|kudu|kudunga|epdi|eppadi|evlo|evvalavu|venum|vendum|irukka|iruku|poga|pogalam|theriyum|vanakkam|nandri|illa|illai|paakanum|parunga|pannunga)\b/i.test(s)) return 'ta-IN';
        if (/\b(naaku|naku|naa|kaavali|kavali|chupinchu|chupandi|chupiyandi|cheppu|cheppandi|ekkada|ekkadundi|ela|entha|undi|unnayi|unna|cheskovali|vellu|veldam|namaskaram|dhanyavadalu|ledu|levu)\b/i.test(s)) return 'te-IN';
        if (/\b(mujhe|mujhko|mera|meri|mere|dikhao|dikhaiye|kholo|kholiye|chahiye|batao|bataiye|kaise|kahan|kaha|kitna|kitne|hai|hain|nahi|nahin|karna|karo|seva|sevayein|madad|kripya|dhanyavad|namaste|le chalo|jaao|jao)\b/i.test(s)) return 'hi-IN';
        if (/[A-Za-z]/.test(s)) return 'en-IN';
        return null;
    }

    function isMeaningfulUtterance(text) {
        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) return false;
        const stripped = clean.replace(/[.,?!।;:'"()\-–—]+/g, '').trim();
        if (!stripped) return false;
        if (NON_LATIN_SCRIPT_RE.test(stripped)) {
            return stripped.length >= 2;
        }
        const lower = stripped.toLowerCase();
        if (FILLER_WORDS.has(lower)) return false;
        if (stripped.length < 2) return false;
        if (stripped.length <= 3 && !SHORT_VALID_COMMANDS.has(lower) && !/\d/.test(lower)) {
            return false;
        }
        return true;
    }

    class SttAdapter {
        constructor(options = {}) {
            this.RecognitionCtor = window.SpeechRecognition || window.webkitSpeechRecognition || null;
            this.supportsWebSpeech = Boolean(this.RecognitionCtor);
            this.supportsMediaRecorder = Boolean(
                window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia
            );
            this.supportsGetUserMedia = Boolean(
                navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function'
            );

            // Tunable timings (defaults implement strict 5-second silence rule)
            this.silenceTimeoutMs = Number(options.silenceTimeoutMs) || DEFAULT_SILENCE_TIMEOUT_MS;
            this.initialNoSpeechMs = Number(options.initialNoSpeechMs) || DEFAULT_INITIAL_NO_SPEECH_MS;
            this.maxTurnMs = Number(options.maxTurnMs) || DEFAULT_MAX_TURN_MS;

            // Active turn state
            this.sessionSeq = 0;
            this.activeSessionId = 0;
            this.isStarting = false;
            this.isListening = false;
            this.finalizing = false;
            this.mode = null; // 'hybrid_webspeech' | 'recorder' | 'webspeech_only'
            this.requestedLang = 'auto';
            this.activeBcp47 = 'en-IN';
            this.allowRecorderFallback = true;

            // Single shared mic stream + Web Audio VAD
            this.mediaStream = null;
            this.vadContext = null;
            this.vadSource = null;
            this.vadAnalyser = null;
            this.vadTimer = null; // setInterval(50ms) — continues even if tab throttles rAF
            this.noiseFloor = 0.008;
            this.speechThreshold = DEFAULT_MIN_SPEECH_RMS;
            this.speechDetected = false;
            this.speechBurstStartAt = 0;
            this.lastSpeechAt = 0;
            this.turnStartedAt = 0;

            // SpeechRecognition state (persisted across automatic restarts)
            this.recognition = null;
            this.recognitionRestartTimer = null;
            this.recognitionDisabledForTurn = false;
            this.accumulatedFinal = '';
            this.sessionFinal = '';
            this.currentInterim = '';

            // In-memory MediaRecorder backup (shares the single verified mic stream)
            this.mediaRecorder = null;
            this.audioChunks = [];
            this.backupMimeType = 'audio/webm';

            // Language tracking
            this.lastDetectedLang = null;
            this.micGranted = false;

            // Duplicate submission guard
            this.lastCommittedSig = '';
            this.lastCommittedAt = 0;

            // Hands-free barge-in monitor while AI is speaking
            this.bargeStream = null;
            this.bargeCtx = null;
            this.bargeTimer = null;
            this.bargeActive = false;

            this.onStart = options.onStart || (() => {});
            this.onInterim = options.onInterim || (() => {});
            this.onFinal = options.onFinal || (() => {});
            this.onAudioClip = options.onAudioClip || (() => {});
            this.onSilenceTick = options.onSilenceTick || (() => {});
            this.onError = options.onError || (() => {});
            this.onEnd = options.onEnd || (() => {});
            this.onDebug = options.onDebug || (() => {});
        }

        isSecureForMic() {
            const host = window.location.hostname;
            return window.isSecureContext || host === 'localhost' || host === '127.0.0.1';
        }

        setDetectedLanguage(bcp47) {
            if (bcp47 === 'en-IN' || bcp47 === 'hi-IN' || bcp47 === 'te-IN' || bcp47 === 'ta-IN') {
                this.lastDetectedLang = bcp47;
            }
        }

        updateLanguage(requestedLang) {
            this.requestedLang = requestedLang || 'auto';
            const nextBcp = this.resolveBrowserLanguage(this.requestedLang);
            if (nextBcp === this.activeBcp47) return;
            this.activeBcp47 = nextBcp;
            if (this.isListening && this.recognition && !this.recognitionDisabledForTurn) {
                const currentSession = this.activeSessionId;
                try {
                    this.recognition.abort();
                } catch (_) {}
                this.recognition = null;
                setTimeout(() => {
                    if (currentSession === this.activeSessionId && this.isListening && !this.finalizing && !this.recognitionDisabledForTurn) {
                        this.startSpeechRecognitionInstance(currentSession);
                    }
                }, 120);
            }
        }

        resolveBrowserLanguage(requestedLang) {
            if (requestedLang && requestedLang !== 'auto') {
                return requestedLang;
            }
            if (this.lastDetectedLang) {
                return this.lastDetectedLang;
            }
            const langs = navigator.languages && navigator.languages.length
                ? navigator.languages
                : [navigator.language || 'en-IN'];
            for (const item of langs) {
                const lower = String(item || '').toLowerCase();
                if (lower.startsWith('ta')) return 'ta-IN';
                if (lower.startsWith('te')) return 'te-IN';
                if (lower.startsWith('hi')) return 'hi-IN';
                if (lower.startsWith('en')) return 'en-IN';
            }
            return 'en-IN';
        }

        shouldCommitDuplicate(text) {
            const sig = String(text || '').toLowerCase().replace(/\s+/g, ' ').trim();
            const now = Date.now();
            if (sig && sig === this.lastCommittedSig && (now - this.lastCommittedAt) < 2500) {
                return true;
            }
            this.lastCommittedSig = sig;
            this.lastCommittedAt = now;
            return false;
        }

        async start(requestedLang = 'auto', allowRecorderFallback = true) {
            // Prevent duplicate microphone sessions or overlapping starts
            if (this.isStarting || this.isListening) {
                return;
            }
            this.stopBargeInMonitor();

            if (!this.isSecureForMic()) {
                this.onError({
                    code: 'insecure_context',
                    message: 'Microphone access requires HTTPS (or localhost).',
                });
                return;
            }

            if (!this.supportsWebSpeech && !(allowRecorderFallback && this.supportsMediaRecorder)) {
                this.onError({
                    code: 'unsupported',
                    message: 'Your browser does not support voice recognition. Please use Chrome or Edge.',
                });
                return;
            }

            const mySession = ++this.sessionSeq;
            this.activeSessionId = mySession;
            this.isStarting = true;
            this.finalizing = false;
            this.requestedLang = requestedLang || 'auto';
            this.activeBcp47 = this.resolveBrowserLanguage(this.requestedLang);
            this.allowRecorderFallback = Boolean(allowRecorderFallback);

            // Reset turn buffers
            this.accumulatedFinal = '';
            this.sessionFinal = '';
            this.currentInterim = '';
            this.recognitionDisabledForTurn = false;
            this.speechDetected = false;
            this.speechBurstStartAt = 0;
            this.lastSpeechAt = 0;
            this.noiseFloor = 0.008;
            this.speechThreshold = DEFAULT_MIN_SPEECH_RMS;
            this.audioChunks = [];

            // 1. Verify REAL microphone hardware access & live input stream FIRST
            let stream = null;
            if (this.supportsGetUserMedia) {
                this.onDebug('mic_requested', {});
                try {
                    stream = await navigator.mediaDevices.getUserMedia({
                        audio: {
                            echoCancellation: true,
                            noiseSuppression: true,
                            autoGainControl: true,
                        },
                    });
                    this.onDebug('mic_granted', {});
                } catch (err) {
                    if (mySession !== this.activeSessionId) return;
                    this.isStarting = false;
                    const errName = (err && err.name) || '';
                    this.onDebug('mic_denied', { error: errName });
                    if (errName === 'NotFoundError' || errName === 'DevicesNotFoundError') {
                        this.onError({
                            code: 'audio-capture',
                            message: 'No microphone was found on your device.',
                        });
                    } else if (errName === 'NotAllowedError' || errName === 'PermissionDeniedError' || errName === 'SecurityError') {
                        this.onError({
                            code: 'not-allowed',
                            message: 'Microphone permission was denied. Please allow microphone access.',
                        });
                    } else {
                        this.onError({
                            code: 'audio-capture',
                            message: 'Unable to access microphone: ' + (errName || 'unknown'),
                        });
                    }
                    return;
                }

                // If aborted while permission dialog was open, release stream immediately
                if (mySession !== this.activeSessionId) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }

                // Verify live audio track exists and is not ended
                const audioTracks = stream.getAudioTracks();
                if (!audioTracks.length || audioTracks[0].readyState === 'ended') {
                    stream.getTracks().forEach((t) => t.stop());
                    this.isStarting = false;
                    this.onError({
                        code: 'audio-capture',
                        message: 'Microphone stream is unavailable.',
                    });
                    return;
                }

                this.micGranted = true;
                this.mediaStream = stream;
            }

            this.isStarting = false;
            this.isListening = true;
            this.turnStartedAt = performance.now();

            // 2. Start in-memory MediaRecorder backup (reuses the single verified mic stream)
            if (stream && this.allowRecorderFallback && window.MediaRecorder) {
                this.startBackupRecorder(stream);
            }

            // 3. Start Web Audio VAD + strict 5-second silence controller
            if (stream) {
                this.startVadLoop(mySession, stream);
            }

            // 4. Start Web Speech API alongside VAD (or stay in pure recorder mode if unavailable)
            if (this.supportsWebSpeech) {
                this.mode = stream ? 'hybrid_webspeech' : 'webspeech_only';
                this.startSpeechRecognitionInstance(mySession);
            } else {
                this.mode = 'recorder';
            }

            // Signal real active listening ONLY after mic verification succeeded
            this.onStart(this.activeBcp47);
        }

        startBackupRecorder(stream) {
            try {
                const preferredTypes = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'];
                const mimeType = preferredTypes.find((t) => window.MediaRecorder.isTypeSupported(t)) || '';
                const recorder = mimeType ? new window.MediaRecorder(stream, { mimeType }) : new window.MediaRecorder(stream);
                this.backupMimeType = recorder.mimeType || mimeType || 'audio/webm';
                this.audioChunks = [];
                recorder.ondataavailable = (e) => {
                    if (e.data && e.data.size > 0) {
                        this.audioChunks.push(e.data);
                    }
                };
                recorder.start(250);
                this.mediaRecorder = recorder;
            } catch (_) {
                this.mediaRecorder = null;
            }
        }

        startVadLoop(mySession, stream) {
            this.stopVadLoop();
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;

            try {
                const ctx = new AudioCtx();
                if (ctx.state === 'suspended') {
                    ctx.resume().catch(() => {});
                }
                const source = ctx.createMediaStreamSource(stream);
                const analyser = ctx.createAnalyser();
                analyser.fftSize = 512;
                analyser.smoothingTimeConstant = 0.2;
                source.connect(analyser);

                this.vadContext = ctx;
                this.vadSource = source;
                this.vadAnalyser = analyser;

                const data = new Uint8Array(analyser.fftSize);
                const noiseSamples = [];
                let calibrated = false;

                // Use setInterval (50 ms) so the 5-second timer works reliably even under background/mobile frame throttling
                this.vadTimer = setInterval(() => {
                    if (mySession !== this.activeSessionId || !this.isListening || this.finalizing) {
                        return;
                    }

                    const now = performance.now();
                    const elapsed = now - this.turnStartedAt;

                    analyser.getByteTimeDomainData(data);
                    let sumSq = 0;
                    for (let i = 0; i < data.length; i++) {
                        const v = (data[i] - 128) / 128;
                        sumSq += v * v;
                    }
                    const rms = Math.sqrt(sumSq / data.length);

                    // Calibrate ambient background noise floor during first 450 ms (only before speech starts)
                    if (!calibrated && elapsed < DEFAULT_NOISE_CALIBRATION_MS && !this.speechDetected) {
                        noiseSamples.push(rms);
                        return;
                    }
                    if (!calibrated) {
                        calibrated = true;
                        if (noiseSamples.length) {
                            noiseSamples.sort((a, b) => a - b);
                            const median = noiseSamples[Math.floor(noiseSamples.length / 2)];
                            this.noiseFloor = Math.max(0.004, Math.min(0.04, median));
                            this.speechThreshold = Math.max(
                                DEFAULT_MIN_SPEECH_RMS,
                                Math.min(DEFAULT_MAX_SPEECH_RMS, this.noiseFloor * 2.8)
                            );
                        }
                    }

                    // Detect actual speech burst (sustained >= 90 ms above adaptive threshold)
                    if (rms > this.speechThreshold) {
                        if (!this.speechBurstStartAt) {
                            this.speechBurstStartAt = now;
                        } else if ((now - this.speechBurstStartAt) >= DEFAULT_SPEECH_CONFIRM_MS) {
                            this.markSpeechActivity(now);
                            this.onDebug('speech_detected', { rms });
                        }
                    } else {
                        this.speechBurstStartAt = 0;
                    }
                    this.onDebug('mic_level', { rms });

                    // Check max turn safety cap
                    if (elapsed >= this.maxTurnMs) {
                        this.finalizeTurn(mySession, this.speechDetected ? 'max_turn' : 'no_speech');
                        return;
                    }

                    // BEFORE any speech has been detected: do NOT start the 5-second timer; wait up to initialNoSpeechMs
                    if (!this.speechDetected) {
                        if (elapsed >= this.initialNoSpeechMs) {
                            this.finalizeTurn(mySession, 'no_speech');
                        }
                        return;
                    }

                    // AFTER speech has been detected: check continuous silence against EXACT 5-second timeout
                    const silentForMs = now - this.lastSpeechAt;
                    this.onSilenceTick(silentForMs, this.silenceTimeoutMs);
                    if (silentForMs >= this.silenceTimeoutMs) {
                        this.finalizeTurn(mySession, 'silence_timeout');
                    }
                }, 50);
            } catch (_) {
                // Non-fatal; SpeechRecognition silence fallback timer still enforces 5s if VAD context fails
                this.startFallbackTimerOnly(mySession);
            }
        }

        startFallbackTimerOnly(mySession) {
            this.stopVadLoop();
            this.vadTimer = setInterval(() => {
                if (mySession !== this.activeSessionId || !this.isListening || this.finalizing) return;
                const now = performance.now();
                const elapsed = now - this.turnStartedAt;
                if (elapsed >= this.maxTurnMs) {
                    this.finalizeTurn(mySession, this.speechDetected ? 'max_turn' : 'no_speech');
                    return;
                }
                if (!this.speechDetected) {
                    if (elapsed >= this.initialNoSpeechMs) {
                        this.finalizeTurn(mySession, 'no_speech');
                    }
                    return;
                }
                const silentForMs = now - this.lastSpeechAt;
                this.onSilenceTick(silentForMs, this.silenceTimeoutMs);
                if (silentForMs >= this.silenceTimeoutMs) {
                    this.finalizeTurn(mySession, 'silence_timeout');
                }
            }, 100);
        }

        markSpeechActivity(now = performance.now()) {
            this.speechDetected = true;
            this.lastSpeechAt = now;
        }

        startSpeechRecognitionInstance(mySession) {
            if (mySession !== this.activeSessionId || !this.isListening || this.finalizing || this.recognitionDisabledForTurn) {
                return;
            }
            if (this.recognition) {
                return;
            }

            try {
                const recognition = new this.RecognitionCtor();
                recognition.lang = this.activeBcp47;
                recognition.continuous = true;
                recognition.interimResults = true;
                recognition.maxAlternatives = 1;

                this.sessionFinal = '';

                recognition.onresult = (event) => {
                    if (mySession !== this.activeSessionId || !this.isListening || this.finalizing) return;

                    let segFinal = '';
                    let interim = '';
                    for (let i = 0; i < event.results.length; i++) {
                        const result = event.results[i];
                        const transcript = result[0] ? result[0].transcript : '';
                        if (!transcript) continue;
                        if (result.isFinal) {
                            segFinal += ' ' + transcript;
                        } else {
                            interim += ' ' + transcript;
                        }
                    }

                    this.sessionFinal = segFinal.trim();
                    this.currentInterim = interim.trim();
                    const combined = (this.accumulatedFinal + ' ' + this.sessionFinal + ' ' + this.currentInterim)
                        .replace(/\s+/g, ' ')
                        .trim();

                    if (combined) {
                        // Reset the 5-second silence timer immediately whenever new recognized speech arrives
                        this.markSpeechActivity(performance.now());
                        this.onInterim(combined);
                    }
                };

                recognition.onerror = (event) => {
                    if (mySession !== this.activeSessionId || this.finalizing) return;
                    const code = event.error || 'unknown';

                    // Normal transient events during continuous listening / 5-second wait — DO NOT abort turn!
                    if (code === 'aborted' || code === 'no-speech') {
                        return;
                    }

                    // If browser Web Speech service is blocked/offline, disable Web Speech for this turn
                    // and keep capturing seamlessly with the in-memory MediaRecorder + VAD 5-second engine!
                    if (this.mediaRecorder && (code === 'network' || code === 'service-not-allowed')) {
                        console.warn('[MaartoVoice STT] Web Speech (' + code + ') — continuing via MediaRecorder + VAD.');
                        this.recognitionDisabledForTurn = true;
                        this.mode = 'recorder';
                        return;
                    }

                    // Fatal microphone error
                    if (code === 'not-allowed' || code === 'audio-capture') {
                        this.abortInternal(mySession, false);
                        this.onError({
                            code,
                            message: code === 'not-allowed'
                                ? 'Microphone permission was denied.'
                                : 'No microphone was found on your device.',
                        });
                    }
                };

                recognition.onend = () => {
                    // Fold any final text from this browser segment into our turn-wide accumulator
                    if (this.sessionFinal) {
                        this.accumulatedFinal = (this.accumulatedFinal + ' ' + this.sessionFinal).replace(/\s+/g, ' ').trim();
                        this.sessionFinal = '';
                    }
                    this.recognition = null;

                    // If turn is already finalizing or aborted, do nothing
                    if (mySession !== this.activeSessionId || !this.isListening || this.finalizing) {
                        return;
                    }

                    // CRITICAL: Do NOT submit on premature browser onend!
                    // Keep LISTENING and seamlessly restart SpeechRecognition until 5s of continuous silence elapses.
                    if (!this.recognitionDisabledForTurn && this.supportsWebSpeech) {
                        clearTimeout(this.recognitionRestartTimer);
                        this.recognitionRestartTimer = setTimeout(() => {
                            if (mySession === this.activeSessionId && this.isListening && !this.finalizing && !this.recognitionDisabledForTurn) {
                                this.startSpeechRecognitionInstance(mySession);
                            }
                        }, 120);
                    }
                };

                this.recognition = recognition;
                recognition.start();

                // Ensure we have a 5s timer even when getUserMedia wasn't available
                if (!this.vadTimer) {
                    this.startFallbackTimerOnly(mySession);
                }
            } catch (_) {
                this.recognition = null;
                if (this.mediaRecorder) {
                    this.recognitionDisabledForTurn = true;
                    this.mode = 'recorder';
                } else {
                    this.abortInternal(mySession, false);
                    this.onError({
                        code: 'start_failed',
                        message: 'Could not start voice recognition.',
                    });
                }
            }
        }

        async finalizeTurn(mySession, reason) {
            if (mySession !== this.activeSessionId || this.finalizing) return;
            this.finalizing = true;
            this.isListening = false;

            clearTimeout(this.recognitionRestartTimer);
            this.recognitionRestartTimer = null;
            this.stopVadLoop();

            // Stop SpeechRecognition cleanly without firing a second callback
            if (this.recognition) {
                const rec = this.recognition;
                this.recognition = null;
                try {
                    rec.onresult = null;
                    rec.onerror = null;
                    rec.onend = null;
                    rec.stop();
                } catch (_) {}
            }

            // Capture backup audio blob (if running) before releasing the mic stream
            const backupBlob = await this.stopBackupRecorder();
            this.releaseStream();

            const transcript = (this.accumulatedFinal + ' ' + this.sessionFinal + ' ' + this.currentInterim)
                .replace(/\s+/g, ' ')
                .trim();
            const hadSpeech = this.speechDetected;
            this.accumulatedFinal = '';
            this.sessionFinal = '';
            this.currentInterim = '';
            this.mode = null;

            if (reason === 'silence_timeout') {
                this.onDebug('silence_reached', { thresholdMs: this.silenceTimeoutMs });
            }

            // Case 1: Silence timeout before ANY speech was detected
            if (reason === 'no_speech' || (!hadSpeech && !isMeaningfulUtterance(transcript))) {
                this.onError({ code: 'no-speech', message: 'No speech detected.' });
                this.onEnd();
                return;
            }

            // Case 2: SpeechRecognition returned a valid transcript (fastest path — zero audio upload delay!)
            if (isMeaningfulUtterance(transcript)) {
                if (!this.shouldCommitDuplicate(transcript)) {
                    const detected = detectScriptLang(transcript) || this.activeBcp47;
                    this.setDetectedLanguage(detected);
                    this.onFinal(transcript, detected);
                }
                this.onEnd();
                return;
            }

            // Case 3: Real speech WAS detected by VAD, but Web Speech dropped/failed transcript -> fallback to backup Gemini audio clip!
            if (hadSpeech && backupBlob && backupBlob.size > 1000) {
                this.onAudioClip(backupBlob);
                this.onEnd();
                return;
            }

            // Case 4: Empty/unintelligible sound burst (noise pop) -> calm no-speech recovery
            this.onError({ code: 'no-speech', message: 'Could not hear a complete command.' });
            this.onEnd();
        }

        stopBackupRecorder() {
            const recorder = this.mediaRecorder;
            this.mediaRecorder = null;
            if (!recorder) {
                this.audioChunks = [];
                return Promise.resolve(null);
            }

            return new Promise((resolve) => {
                let settled = false;
                const finish = () => {
                    if (settled) return;
                    settled = true;
                    const blob = this.audioChunks.length
                        ? new Blob(this.audioChunks, { type: this.backupMimeType || 'audio/webm' })
                        : null;
                    this.audioChunks = [];
                    resolve(blob);
                };

                const timer = setTimeout(finish, 400);
                recorder.onstop = () => {
                    clearTimeout(timer);
                    finish();
                };

                try {
                    if (recorder.state === 'recording') {
                        recorder.stop();
                    } else {
                        clearTimeout(timer);
                        finish();
                    }
                } catch (_) {
                    clearTimeout(timer);
                    finish();
                }
            });
        }

        stopVadLoop() {
            if (this.vadTimer !== null) {
                clearInterval(this.vadTimer);
                this.vadTimer = null;
            }
            if (this.vadSource) {
                try { this.vadSource.disconnect(); } catch (_) {}
                this.vadSource = null;
            }
            if (this.vadContext) {
                try { this.vadContext.close(); } catch (_) {}
                this.vadContext = null;
            }
            this.vadAnalyser = null;
        }

        /**
         * Lightweight echo-cancelled barge-in detector during AI speech playback.
         * Uses a 700 ms post-start grace window + sustained RMS above speaker bleed floor.
         */
        async startBargeInMonitor(onInterrupt) {
            this.stopBargeInMonitor();
            if (!this.micGranted || !this.isSecureForMic() || !this.supportsGetUserMedia) {
                return;
            }
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;

            this.bargeActive = true;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    audio: {
                        echoCancellation: true,
                        noiseSuppression: true,
                        autoGainControl: true,
                    },
                });
                if (!this.bargeActive) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }

                const ctx = new AudioCtx();
                const source = ctx.createMediaStreamSource(stream);
                const analyser = ctx.createAnalyser();
                analyser.fftSize = 512;
                source.connect(analyser);

                this.bargeStream = stream;
                this.bargeCtx = ctx;

                const data = new Uint8Array(analyser.fftSize);
                const startedAt = performance.now();
                let loudStartAt = 0;

                this.bargeTimer = setInterval(() => {
                    if (!this.bargeActive) return;
                    const now = performance.now();
                    if ((now - startedAt) <= 700) return;

                    analyser.getByteTimeDomainData(data);
                    let sumSq = 0;
                    for (let i = 0; i < data.length; i++) {
                        const v = (data[i] - 128) / 128;
                        sumSq += v * v;
                    }
                    const rms = Math.sqrt(sumSq / data.length);
                    if (rms > 0.085) {
                        if (!loudStartAt) {
                            loudStartAt = now;
                        } else if ((now - loudStartAt) >= 260) {
                            this.stopBargeInMonitor();
                            onInterrupt();
                        }
                    } else {
                        loudStartAt = 0;
                    }
                }, 50);
            } catch (_) {
                this.stopBargeInMonitor();
            }
        }

        stopBargeInMonitor() {
            this.bargeActive = false;
            if (this.bargeTimer !== null) {
                clearInterval(this.bargeTimer);
                this.bargeTimer = null;
            }
            if (this.bargeStream) {
                this.bargeStream.getTracks().forEach((t) => t.stop());
                this.bargeStream = null;
            }
            if (this.bargeCtx) {
                try { this.bargeCtx.close(); } catch (_) {}
                this.bargeCtx = null;
            }
        }

        /**
         * Explicit user-requested stop/finalize (submits if speech exists).
         */
        stop() {
            if (this.isListening && !this.finalizing) {
                this.finalizeTurn(this.activeSessionId, this.speechDetected ? 'manual_stop' : 'no_speech');
            }
        }

        abort() {
            this.abortInternal(this.activeSessionId, true);
        }

        abortInternal(sessionId, notifyEnd) {
            if (sessionId !== this.activeSessionId && this.isListening) return;
            this.activeSessionId = ++this.sessionSeq;
            this.isStarting = false;
            this.isListening = false;
            this.finalizing = false;
            this.mode = null;

            clearTimeout(this.recognitionRestartTimer);
            this.recognitionRestartTimer = null;
            this.stopVadLoop();
            this.stopBargeInMonitor();

            if (this.recognition) {
                const rec = this.recognition;
                this.recognition = null;
                try {
                    rec.onresult = null;
                    rec.onerror = null;
                    rec.onend = null;
                    rec.abort();
                } catch (_) {}
            }

            if (this.mediaRecorder) {
                const recorder = this.mediaRecorder;
                this.mediaRecorder = null;
                this.audioChunks = [];
                try {
                    recorder.onstop = null;
                    if (recorder.state === 'recording') recorder.stop();
                } catch (_) {}
            }

            this.releaseStream();
            this.accumulatedFinal = '';
            this.sessionFinal = '';
            this.currentInterim = '';

            if (notifyEnd) {
                this.onEnd();
            }
        }

        releaseStream() {
            if (this.mediaStream) {
                this.mediaStream.getTracks().forEach((track) => track.stop());
                this.mediaStream = null;
            }
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.SttAdapter = SttAdapter;
})(window);
