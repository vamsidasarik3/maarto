/**
 * Maarto Voice-Only Assistant — Persistent Real-Time Gemini Live WebSocket Adapter
 *
 * Key Reliability Fixes:
 *  - Creates & resumes BOTH AudioContexts synchronously inside the user click gesture
 *    BEFORE any async token fetch (prevents suspended AudioContext = 0 audio frames!).
 *  - Launches getUserMedia() in parallel with ephemeral token minting.
 *  - Keeps MediaStreamAudioSourceNode referenced on `this.mediaSource` (prevents GC).
 *  - Explicit 11-state machine (IDLE, INITIALIZING, REQUESTING_MICROPHONE, REQUESTING_TOKEN,
 *    CONNECTING, WAITING_FOR_SETUP, LISTENING, SPEECH_DETECTED, PROCESSING, SPEAKING, ERROR)
 *    with logged transition reasons.
 *  - Separate, accurate performance.now() durations for token, mic, WS open, setup handshake,
 *    first audio frame sent, and first Gemini response.
 *  - Full live counters: frames captured/sent, WS msgs sent/recv, track state, sampleRate,
 *    AudioContext state, close code & reason. Zero secret exposure.
 */
(function (window) {
    'use strict';

    const INPUT_SAMPLE_RATE = 16000;
    const OUTPUT_SAMPLE_RATE = 24000;
    const VAD_RMS_THRESHOLD = 0.02;
    const CHUNK_SAMPLES = 1024; // ~64 ms @ 16 kHz

    const WORKLET_CODE = `
        class MaartoPcmCaptureProcessor extends AudioWorkletProcessor {
            constructor() {
                super();
                this.buf = new Float32Array(${CHUNK_SAMPLES});
                this.offset = 0;
            }
            process(inputs) {
                const input = inputs[0];
                if (!input || !input[0]) return true;
                const data = input[0];
                for (let i = 0; i < data.length; i++) {
                    this.buf[this.offset++] = data[i];
                    if (this.offset >= this.buf.length) {
                        this.port.postMessage(this.buf.slice(0));
                        this.offset = 0;
                    }
                }
                return true;
            }
        }
        registerProcessor('maarto-pcm-capture', MaartoPcmCaptureProcessor);
    `;

    function fmtClock() {
        const d = new Date();
        return [d.getHours(), d.getMinutes(), d.getSeconds()].map((n) => String(n).padStart(2, '0')).join(':')
            + '.' + String(d.getMilliseconds()).padStart(3, '0');
    }

    function floatTo16BitPcmBase64(float32Array, sourceRate) {
        let samples = float32Array;
        if (sourceRate && sourceRate !== INPUT_SAMPLE_RATE) {
            const ratio = sourceRate / INPUT_SAMPLE_RATE;
            const outLen = Math.max(1, Math.floor(float32Array.length / ratio));
            samples = new Float32Array(outLen);
            for (let i = 0; i < outLen; i++) {
                const idx = Math.floor(i * ratio);
                samples[i] = float32Array[Math.min(idx, float32Array.length - 1)];
            }
        }

        const buffer = new ArrayBuffer(samples.length * 2);
        const view = new DataView(buffer);
        let sumSq = 0;
        for (let i = 0; i < samples.length; i++) {
            const s = Math.max(-1, Math.min(1, samples[i]));
            sumSq += s * s;
            view.setInt16(i * 2, s < 0 ? s * 0x8000 : s * 0x7fff, true);
        }

        const bytes = new Uint8Array(buffer);
        let binary = '';
        for (let i = 0; i < bytes.byteLength; i++) {
            binary += String.fromCharCode(bytes[i]);
        }

        return {
            base64: window.btoa(binary),
            rms: Math.sqrt(sumSq / Math.max(1, samples.length)),
        };
    }

    function base64PcmToFloat32(base64) {
        const binary = window.atob(base64);
        const len = binary.length;
        const bytes = new Uint8Array(len);
        for (let i = 0; i < len; i++) {
            bytes[i] = binary.charCodeAt(i);
        }
        const view = new DataView(bytes.buffer);
        const sampleCount = Math.floor(len / 2);
        const float32 = new Float32Array(sampleCount);
        let sumSq = 0;
        for (let i = 0; i < sampleCount; i++) {
            const val = view.getInt16(i * 2, true) / 0x8000;
            float32[i] = val;
            sumSq += val * val;
        }
        return {
            float32,
            rms: Math.sqrt(sumSq / Math.max(1, sampleCount)),
        };
    }

    class LiveTransportAdapter {
        constructor(options = {}) {
            this.csrfToken = options.csrfToken || '';
            this.sessionUrl = options.sessionUrl;
            this.toolUrl = options.toolUrl;
            this.stateUrl = options.stateUrl;
            this.endUrlTemplate = options.endUrlTemplate;

            this.onStateChange = options.onStateChange || (() => {});
            this.onMicLevel = options.onMicLevel || (() => {});
            this.onVoiceLevel = options.onVoiceLevel || (() => {});
            this.onToolAction = options.onToolAction || (() => {});
            this.onAudioSource = options.onAudioSource || (() => {});
            this.onFallback = options.onFallback || (() => {});
            this.onError = options.onError || (() => {});
            this.onTurnFinished = options.onTurnFinished || (() => {});
            this.onTranscript = options.onTranscript || (() => {});
            this.onDebug = options.onDebug || (() => {});

            this.ws = null;
            this.liveSessionUuid = null;
            this.conversationUuid = null;
            this.language = 'auto';
            this.pageContext = {};

            // Explicit 11-state machine
            this.machineState = 'IDLE';
            this.connectSeq = 0;
            this.activeConnectId = 0;

            this.isConnected = false;
            this.isSetupComplete = false;
            this.isConnecting = false;
            this.isManualStop = false;
            this.turnActive = false;
            this.awaitingReply = false;
            this.isAiSpeaking = false;
            this.muted = false;
            this.silenceTimer = null;
            this.silenceDisconnectSec = 180;
            this.lastActivityAt = 0;

            // Persistent audio graph (references held on instance to prevent GC!)
            this.captureCtx = null;
            this.playbackCtx = null;
            this.mediaStream = null;
            this.mediaSource = null;
            this.workletNode = null;
            this.scriptNode = null;
            this.workletUrl = null;
            this.scheduledSources = [];
            this.nextPlayTime = 0;

            // Real diagnostic counters & separate timers
            this.framesCaptured = 0;
            this.framesSent = 0;
            this.wsMsgsSent = 0;
            this.wsMsgsRecv = 0;
            this.lastFrameClock = '—';
            this.lastMsgClock = '—';
            this.lastDiagEmitAt = 0;
            this.setupCompleteAt = null;
            this.firstFrameSentLogged = false;
            this.firstReplyLogged = false;
            this.lastSpeechActivityAt = null;
            this.speechLoggedThisTurn = false;
            this.modelAudioReceived = false;
            this.userTranscriptBuffer = '';
            this.assistantTranscriptBuffer = '';
            this.pendingResumptionHandle = null;
            this.turnCompletedFromServer = false;
            this.turnTimings = {};
        }

        static isSupported() {
            const host = window.location.hostname;
            const secure = window.isSecureContext || host === 'localhost' || host === '127.0.0.1';
            return Boolean(
                secure &&
                window.WebSocket &&
                (window.AudioContext || window.webkitAudioContext) &&
                navigator.mediaDevices &&
                navigator.mediaDevices.getUserMedia
            );
        }

        isReady() {
            const track = this.mediaStream && this.mediaStream.getAudioTracks ? this.mediaStream.getAudioTracks()[0] : null;
            return Boolean(
                this.isConnected
                && this.isSetupComplete
                && track
                && track.readyState === 'live'
                && this.ws
                && this.ws.readyState === window.WebSocket.OPEN
            );
        }

        transition(machineState, charState, reason = '') {
            this.machineState = machineState;
            this.onDebug('state_transition', { machineState, charState, reason });
            if (charState) {
                this.onStateChange(charState);
            }
        }

        /**
         * Unlock / create AudioContexts SYNCHRONOUSLY inside the user's click gesture
         * so browsers never leave them suspended after awaiting token fetch.
         */
        unlockAudioContextsSync() {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            if (!this.captureCtx || this.captureCtx.state === 'closed') {
                try {
                    this.captureCtx = new AudioCtx({ sampleRate: INPUT_SAMPLE_RATE });
                } catch (_) {
                    this.captureCtx = new AudioCtx();
                }
            }
            if (this.captureCtx.state === 'suspended') {
                this.captureCtx.resume().catch(() => {});
            }
            if (!this.playbackCtx || this.playbackCtx.state === 'closed') {
                try {
                    this.playbackCtx = new AudioCtx({ sampleRate: OUTPUT_SAMPLE_RATE });
                } catch (_) {
                    this.playbackCtx = new AudioCtx();
                }
            }
            if (this.playbackCtx.state === 'suspended') {
                this.playbackCtx.resume().catch(() => {});
            }
            this.emitMicDiagnostics();
        }

        playStartBeep() {
            try {
                const ctx = this.playbackCtx || this.captureCtx;
                if (!ctx) return;
                if (ctx.state === 'suspended') ctx.resume().catch(() => {});
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(660, ctx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.08);
                gain.gain.setValueAtTime(0.001, ctx.currentTime);
                gain.gain.linearRampToValueAtTime(0.08, ctx.currentTime + 0.015);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.12);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(ctx.currentTime);
                osc.stop(ctx.currentTime + 0.13);
            } catch (_) {}
        }

        emitMicDiagnostics() {
            const track = this.mediaStream && this.mediaStream.getAudioTracks ? this.mediaStream.getAudioTracks()[0] : null;
            this.onDebug('mic_diag', {
                perm: this.mediaStream ? 'GRANTED' : (this.isConnecting ? 'REQUESTED' : '—'),
                track: track ? `${track.readyState}${track.muted ? ' (muted)' : ''}` : 'NONE',
                sampleRate: this.captureCtx ? this.captureCtx.sampleRate : '—',
                audioCtxState: this.captureCtx ? this.captureCtx.state : '—',
                framesCap: this.framesCaptured,
                framesSent: this.framesSent,
                lastFrame: this.lastFrameClock,
                rec: this.isReady() ? 'LIVE WS (gemini-3.8-live)' : this.machineState,
            });
        }

        emitWsDiagnostics(extra = {}) {
            const stateNames = ['CONNECTING', 'OPEN', 'CLOSING', 'CLOSED'];
            const wsState = this.ws ? (stateNames[this.ws.readyState] || 'UNKNOWN') : 'CLOSED';
            this.onDebug('ws_diag', Object.assign({
                state: wsState,
                sent: this.wsMsgsSent,
                recv: this.wsMsgsRecv,
                lastMsg: this.lastMsgClock,
            }, extra));
        }

        async startOrBeginTurn({ conversationUuid, language, pageContext }) {
            this.conversationUuid = conversationUuid || this.conversationUuid;
            this.language = language || this.language || 'auto';
            this.pageContext = pageContext || this.pageContext || {};

            // Unlock AudioContexts immediately inside user gesture!
            this.unlockAudioContextsSync();

            if (this.isReady()) {
                await this.beginTurn('Existing Live session reused (no reconnect)');
                return true;
            }
            if (this.isConnecting) {
                this.onDebug('note', { msg: 'Initialization already running — ignoring duplicate click.' });
                return true;
            }

            const myId = ++this.connectSeq;
            this.activeConnectId = myId;
            this.isConnecting = true;
            this.isManualStop = false;
            this.framesCaptured = 0;
            this.framesSent = 0;
            this.wsMsgsSent = 0;
            this.wsMsgsRecv = 0;
            this.firstFrameSentLogged = false;
            this.emitWsDiagnostics({ setupSent: false, setupOk: false, close: '—' });

            this.transition('INITIALIZING', 'connecting', 'User activated character — starting Live session');

            // Launch microphone request AND ephemeral token mint IN PARALLEL right inside click gesture!
            const tMicStart = performance.now();
            this.onDebug('mic_requested', {});
            const micPromise = this.initMicrophone()
                .then((ok) => {
                    const micMs = Math.round(performance.now() - tMicStart);
                    this.onDebug('ws_diag', { micMs });
                    return ok;
                });

            const tTokenStart = performance.now();
            this.onDebug('live_token_request', { startTime: true });
            const tokenPromise = fetch(this.sessionUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    conversation_uuid: this.conversationUuid,
                    resume_session_uuid: this.liveSessionUuid || undefined,
                    language: this.language,
                    page_context: this.pageContext,
                }),
            })
                .then(async (res) => {
                    const data = await res.json().catch(() => ({}));
                    const tokenMs = Math.round(performance.now() - tTokenStart);
                    return { ok: res.ok && data.ok, status: res.status, data, tokenMs };
                })
                .catch((err) => ({
                    ok: false,
                    status: 0,
                    data: { message: 'Network error reaching Live session endpoint.' },
                    tokenMs: Math.round(performance.now() - tTokenStart),
                    err,
                }));

            this.transition('REQUESTING_TOKEN', 'connecting', 'Requesting ephemeral token & microphone in parallel');

            const [micOk, tok] = await Promise.all([micPromise, tokenPromise]);
            if (myId !== this.activeConnectId) {
                return false;
            }

            this.onDebug('ws_diag', { tokenMs: tok.tokenMs });
            this.onDebug('live_token_response', {
                httpStatus: tok.status,
                ok: tok.ok,
                model: tok.data && tok.data.model,
                tokenMs: tok.tokenMs,
                error: !tok.ok ? ((tok.data && tok.data.message) || `HTTP ${tok.status}`) : '',
            });

            if (!micOk) {
                this.isConnecting = false;
                this.transition('ERROR', 'error', 'Microphone activation failed');
                return false;
            }

            if (!tok.ok) {
                this.isConnecting = false;
                const msg = (tok.data && tok.data.message) || 'Live session token failed.';
                this.transition('ERROR', 'error', `Token request failed (HTTP ${tok.status})`);
                if (!tok.data || tok.data.fallback_to_pipeline !== false) {
                    this.onFallback(msg);
                } else {
                    this.onError(msg);
                }
                return false;
            }

            this.conversationUuid = tok.data.conversation_uuid || this.conversationUuid;
            this.liveSessionUuid = tok.data.live_session_uuid;
            this.silenceDisconnectSec = Math.max(90, tok.data.silence_disconnect_seconds || 180);

            this.openWebSocket(myId, tok.data.ws_url, tok.data.access_token, tok.data.setup || {});
            return true;
        }

        async initMicrophone() {
            const existingTrack = this.mediaStream && this.mediaStream.getAudioTracks ? this.mediaStream.getAudioTracks()[0] : null;
            if (existingTrack && existingTrack.readyState === 'live' && (this.workletNode || this.scriptNode)) {
                this.emitMicDiagnostics();
                return true;
            }

            if (!this.mediaStream || !existingTrack || existingTrack.readyState !== 'live') {
                try {
                    this.mediaStream = await navigator.mediaDevices.getUserMedia({
                        audio: {
                            echoCancellation: true,
                            noiseSuppression: true,
                            autoGainControl: true,
                            channelCount: 1,
                        },
                    });
                    const track = this.mediaStream.getAudioTracks()[0];
                    if (!track || track.readyState === 'ended') {
                        throw Object.assign(new Error('Audio track ended immediately'), { name: 'NotFoundError' });
                    }
                    track.onended = () => {
                        this.emitMicDiagnostics();
                        this.onDebug('note', { msg: 'Microphone track ended unexpectedly.', level: 'warn' });
                    };
                    track.onmute = () => this.emitMicDiagnostics();
                    track.onunmute = () => this.emitMicDiagnostics();
                    this.onDebug('mic_granted', {});
                } catch (err) {
                    const name = (err && err.name) || 'NotAllowedError';
                    this.onDebug('mic_denied', { error: name });
                    this.onError('Microphone permission denied or unavailable (' + name + ').');
                    return false;
                }
            }

            // Ensure captureCtx is live & running
            if (!this.captureCtx || this.captureCtx.state === 'closed') {
                this.unlockAudioContextsSync();
            }
            if (this.captureCtx.state === 'suspended') {
                await this.captureCtx.resume().catch(() => {});
            }

            // Build capture audio graph ONCE and keep `this.mediaSource` referenced to prevent GC!
            if (!this.mediaSource) {
                this.mediaSource = this.captureCtx.createMediaStreamSource(this.mediaStream);
            }
            const handleFrame = (floatData) => this.handleMicFrame(floatData);

            if (!this.workletNode && !this.scriptNode) {
                if (this.captureCtx.audioWorklet) {
                    try {
                        const blob = new Blob([WORKLET_CODE], { type: 'application/javascript' });
                        this.workletUrl = URL.createObjectURL(blob);
                        await this.captureCtx.audioWorklet.addModule(this.workletUrl);
                        this.workletNode = new AudioWorkletNode(this.captureCtx, 'maarto-pcm-capture');
                        this.workletNode.port.onmessage = (e) => handleFrame(e.data);
                        this.mediaSource.connect(this.workletNode);
                        this.onDebug('note', { msg: `AudioWorklet capture graph active (${this.captureCtx.sampleRate} Hz, ${this.captureCtx.state}).`, level: 'ok' });
                        this.emitMicDiagnostics();
                        return true;
                    } catch (err) {
                        this.onDebug('note', { msg: `AudioWorklet unavailable (${err && err.message}) — using ScriptProcessor fallback.`, level: 'warn' });
                    }
                }

                this.scriptNode = this.captureCtx.createScriptProcessor(CHUNK_SAMPLES, 1, 1);
                this.scriptNode.onaudioprocess = (e) => handleFrame(e.inputBuffer.getChannelData(0));
                this.mediaSource.connect(this.scriptNode);
                // Zero-gain sink keeps ScriptProcessor running without echoing mic into speakers
                this.zeroGain = this.captureCtx.createGain();
                this.zeroGain.gain.value = 0;
                this.scriptNode.connect(this.zeroGain);
                this.zeroGain.connect(this.captureCtx.destination);
                this.onDebug('note', { msg: `ScriptProcessor capture graph active (${this.captureCtx.sampleRate} Hz, ${this.captureCtx.state}).`, level: 'ok' });
            }

            this.emitMicDiagnostics();
            return true;
        }

        openWebSocket(myId, wsUrl, accessToken, setupConfig) {
            this.transition('CONNECTING', 'connecting', 'Opening direct Gemini Live WebSocket');
            const tWsStart = performance.now();
            const sep = wsUrl.includes('?') ? '&' : '?';
            const ws = new window.WebSocket(wsUrl + sep + 'access_token=' + encodeURIComponent(accessToken));
            this.ws = ws;
            this.emitWsDiagnostics({ state: 'CONNECTING' });

            let tSetupStart = null;

            ws.onopen = () => {
                if (myId !== this.activeConnectId) {
                    ws.close();
                    return;
                }
                this.isConnected = true;
                const wsMs = Math.round(performance.now() - tWsStart);
                this.transition('WAITING_FOR_SETUP', 'connecting', `WebSocket open in ${wsMs} ms — sending setup`);
                tSetupStart = performance.now();
                this._tSetupStart = tSetupStart;
                const setupPayload = JSON.stringify({ setup: setupConfig });
                ws.send(setupPayload);
                this.wsMsgsSent++;
                this.emitWsDiagnostics({ state: 'OPEN', setupSent: true, wsMs });
            };

            ws.onmessage = async (event) => {
                if (myId !== this.activeConnectId) return;
                this.wsMsgsRecv++;
                this.lastMsgClock = fmtClock();
                let raw = event.data;
                if (raw instanceof Blob) {
                    raw = await raw.text();
                }
                let msg;
                try { msg = JSON.parse(raw); } catch (_) { return; }
                this.handleServerMessage(msg);
            };

            ws.onerror = () => {
                this.onDebug('note', { msg: 'WebSocket transport error event fired.', level: 'error' });
            };

            ws.onclose = (evt) => {
                const code = evt ? evt.code : '—';
                const reason = (evt && evt.reason) || '';
                const wasSetup = this.isSetupComplete;
                this.isConnected = false;
                this.isSetupComplete = false;
                this.isConnecting = false;
                this.turnActive = false;
                this.awaitingReply = false;
                this.stopPlayback();
                this.emitWsDiagnostics({ state: 'CLOSED', close: `${code}${reason ? ' (' + reason + ')' : ''}` });

                if (this.isManualStop) {
                    this.onDebug('note', { msg: `WebSocket closed cleanly (code ${code}).` });
                    this.cleanupAll('closed');
                    return;
                }

                this.onDebug('note', { msg: `WebSocket closed unexpectedly: code=${code} reason="${reason}"`, level: 'error' });
                if (!wasSetup) {
                    this.cleanupAll('failed');
                    this.onFallback(`Live WebSocket failed (code ${code}${reason ? ': ' + reason : ''}).`);
                } else {
                    this.cleanupAll('closed');
                    this.transition('IDLE', 'idle', 'WebSocket disconnected — tap to reconnect');
                    this.onTurnFinished();
                }
            };
        }

        async beginTurn(reason = 'New command turn started') {
            this.interruptPlayback();
            if (this.captureCtx && this.captureCtx.state === 'suspended') {
                await this.captureCtx.resume().catch(() => {});
            }
            if (this.playbackCtx && this.playbackCtx.state === 'suspended') {
                await this.playbackCtx.resume().catch(() => {});
            }

            this.userTranscriptBuffer = '';
            this.assistantTranscriptBuffer = '';
            this.lastSpeechActivityAt = null;
            this.speechLoggedThisTurn = false;
            this.firstFrameSentLogged = false;
            this.firstReplyLogged = false;
            this.modelAudioReceived = false;
            this.turnCompletedFromServer = false;
            this.turnTimings = {
                turn_started_at: performance.now(),
                speech_end_to_tool_call_ms: null,
                speech_end_to_first_audio_ms: null,
                speech_end_to_page_open_ms: null,
            };
            this.turnActive = true;
            this.awaitingReply = false;
            this.lastActivityAt = Date.now();
            this.onMicLevel(0);
            this.onVoiceLevel(0);
            this.playStartBeep();
            this.onDebug('note', { msg: `Audio input transmission started (captureCtx=${this.captureCtx ? this.captureCtx.state : 'none'}).`, level: 'ok' });
            this.emitMicDiagnostics();
            this.transition('LISTENING', 'listening', reason);
        }

        interruptAndIdle(reason = 'User tap interrupted active turn — stopping playback & returning to IDLE') {
            this.interruptPlayback();
            this.turnActive = false;
            this.awaitingReply = false;
            this.turnCompletedFromServer = false;
            this.onMicLevel(0);
            this.onVoiceLevel(0);
            this.onDebug('note', { msg: 'Audio input transmission stopped.', level: 'warn' });
            if (this.isConnecting) {
                this.activeConnectId = ++this.connectSeq;
                this.isConnecting = false;
                this.isManualStop = true;
                this.cleanupAll('closed');
            }
            this.emitMicDiagnostics();
            this.transition('IDLE', 'idle', reason);
        }

        interruptPlayback() {
            this.scheduledSources.forEach((src) => {
                try { src.onended = null; src.stop(); src.disconnect(); } catch (_) {}
            });
            this.scheduledSources = [];
            this.isAiSpeaking = false;
            this.onVoiceLevel(0);
            if (this.playbackCtx) {
                this.nextPlayTime = this.playbackCtx.currentTime;
            }
        }

        handleMicFrame(floatData) {
            this.framesCaptured++;
            this.lastFrameClock = fmtClock();

            const { base64, rms } = floatTo16BitPcmBase64(
                floatData,
                this.captureCtx ? this.captureCtx.sampleRate : INPUT_SAMPLE_RATE
            );

            // Always show real mic level while listening so the user sees sound is detected
            const now = performance.now();
            const shouldEmitDiag = (now - this.lastDiagEmitAt) >= 150;
            if (this.turnActive || shouldEmitDiag) {
                this.onMicLevel(rms);
            }

            if (this.isReady() && this.turnActive && !this.muted) {
                if (rms >= VAD_RMS_THRESHOLD) {
                    this.lastSpeechActivityAt = now;
                    this.lastActivityAt = Date.now();
                    if (!this.speechLoggedThisTurn) {
                        this.speechLoggedThisTurn = true;
                        this.transition('SPEECH_DETECTED', 'listening', `Real mic speech detected (rms=${rms.toFixed(3)})`);
                    }
                    this.onDebug('speech_detected', { rms });
                }

                this.ws.send(JSON.stringify({
                    realtimeInput: {
                        audio: {
                            mimeType: 'audio/pcm;rate=16000',
                            data: base64,
                        },
                    },
                }));
                this.framesSent++;
                this.wsMsgsSent++;

                if (!this.firstFrameSentLogged && this.setupCompleteAt !== null) {
                    this.firstFrameSentLogged = true;
                    const firstFrameMs = Math.round(now - this.setupCompleteAt);
                    this.onDebug('ws_diag', { firstFrameMs });
                    this.onDebug('note', { msg: `First audio frame sent (${floatData.length} samples @ ${this.captureCtx.sampleRate} Hz -> 16 kHz PCM, +${firstFrameMs} ms).`, level: 'ok' });
                }
            }

            if (shouldEmitDiag) {
                this.lastDiagEmitAt = now;
                this.emitMicDiagnostics();
                this.emitWsDiagnostics();
            }
        }

        handleServerMessage(msg) {
            if (msg.setupComplete) {
                this.isConnecting = false;
                this.isSetupComplete = true;
                this.setupCompleteAt = performance.now();
                const setupMs = this._tSetupStart ? Math.round(this.setupCompleteAt - this._tSetupStart) : null;
                this.emitWsDiagnostics({ setupOk: true, setupMs });
                this.onDebug('live_connected', { setupMs });
                this.startIdleKeepalive();
                this.postState({ status: 'active' });
                this.beginTurn('Microphone & Gemini Live setup complete — ready to listen');
                return;
            }

            if (msg.sessionResumptionUpdate && msg.sessionResumptionUpdate.newHandle) {
                this.pendingResumptionHandle = msg.sessionResumptionUpdate.newHandle;
                this.postState({ resumption_handle: this.pendingResumptionHandle });
                return;
            }

            if (msg.goAway) {
                this.onDebug('note', { msg: 'Gemini Live sent goAway — session will refresh on next turn.', level: 'warn' });
                return;
            }

            if (msg.toolCall && Array.isArray(msg.toolCall.functionCalls)) {
                this.handleToolCalls(msg.toolCall.functionCalls);
                return;
            }

            const sc = msg.serverContent;
            if (!sc) return;

            if (sc.interrupted) {
                this.onDebug('note', { msg: 'Gemini reported interruption — clearing audio queue.', level: 'warn' });
                this.interruptPlayback();
                this.assistantTranscriptBuffer = '';
                if (this.turnActive) {
                    this.transition('LISTENING', 'listening', 'Interrupted — listening again');
                }
                return;
            }

            if (sc.inputTranscription && sc.inputTranscription.text) {
                this.userTranscriptBuffer += sc.inputTranscription.text;
                const heard = this.userTranscriptBuffer.trim();
                console.log('[MaartoLive] heard:', heard);
                this.onTranscript({ role: 'user', text: heard, lang: this.language });
                this.onDebug('partial_transcript', { text: heard, lang: this.language });
            }

            if (sc.outputTranscription && sc.outputTranscription.text) {
                if (!this.firstReplyLogged && this.lastSpeechActivityAt !== null) {
                    this.firstReplyLogged = true;
                    const firstReplyMs = Math.round(performance.now() - this.lastSpeechActivityAt);
                    this.onDebug('ws_diag', { firstReplyMs });
                }
                this.assistantTranscriptBuffer += sc.outputTranscription.text;
                const reply = this.assistantTranscriptBuffer.trim();
                this.onTranscript({ role: 'assistant', text: reply, lang: this.language });
                this.onDebug('ai_text_delta', { text: reply });
            }

            if (sc.modelTurn && Array.isArray(sc.modelTurn.parts)) {
                if (this.turnActive) {
                    this.turnActive = false;
                    this.awaitingReply = true;
                    this.onMicLevel(0);
                    this.transition('PROCESSING', 'thinking', 'Model started responding — stopped mic gate for this turn');
                }
                sc.modelTurn.parts.forEach((part) => {
                    if (part.inlineData && part.inlineData.data && String(part.inlineData.mimeType || '').includes('pcm')) {
                        if (!this.modelAudioReceived) {
                            this.modelAudioReceived = true;
                            this.onDebug('note', { msg: `Model audio chunk received (${part.inlineData.mimeType}).`, level: 'ok' });
                        }
                        if (this.turnTimings.speech_end_to_first_audio_ms === null && this.lastSpeechActivityAt !== null) {
                            this.turnTimings.speech_end_to_first_audio_ms = Math.round(performance.now() - this.lastSpeechActivityAt);
                            if (!this.firstReplyLogged) {
                                this.firstReplyLogged = true;
                                this.onDebug('ws_diag', { firstReplyMs: this.turnTimings.speech_end_to_first_audio_ms });
                            }
                        }
                        this.enqueueAudioChunk(part.inlineData.data);
                    }
                });
            }

            if (sc.turnComplete) {
                this.turnActive = false;
                this.awaitingReply = false;
                this.turnCompletedFromServer = true;
                this.onMicLevel(0);
                this.emitWsDiagnostics();
                this.emitMicDiagnostics();

                this.onDebug('live_turn_complete', {
                    heard: this.userTranscriptBuffer.trim(),
                    reply: this.assistantTranscriptBuffer.trim(),
                    timings: Object.assign({}, this.turnTimings),
                });

                if (this.userTranscriptBuffer.trim() || this.assistantTranscriptBuffer.trim()) {
                    console.log('[MaartoLive] turn complete', {
                        heard: this.userTranscriptBuffer.trim(),
                        timings: Object.assign({}, this.turnTimings),
                    });
                    this.postState({
                        user_transcript: this.userTranscriptBuffer.trim() || undefined,
                        assistant_transcript: this.assistantTranscriptBuffer.trim() || undefined,
                        language: this.language,
                    });
                }

                this.userTranscriptBuffer = '';
                this.assistantTranscriptBuffer = '';

                if (this.scheduledSources.length === 0 && !this.isAiSpeaking) {
                    this.onVoiceLevel(0);
                    this.transition('IDLE', 'idle', 'Turn completed — ready for next click');
                    this.onTurnFinished();
                }
            }
        }

        async handleToolCalls(calls) {
            if (this.lastSpeechActivityAt !== null && this.turnTimings.speech_end_to_tool_call_ms === null) {
                this.turnTimings.speech_end_to_tool_call_ms = Math.round(performance.now() - this.lastSpeechActivityAt);
            }
            this.turnActive = false;
            this.awaitingReply = true;
            this.onMicLevel(0);
            this.transition('PROCESSING', 'thinking', 'Executing requested tool call');

            const responses = [];
            for (const call of calls) {
                if (!call || !call.name) continue;
                try {
                    const res = await fetch(this.toolUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({
                            live_session_uuid: this.liveSessionUuid,
                            tool_name: call.name,
                            args: call.args || {},
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    const actions = Array.isArray(data.actions) ? data.actions : [];
                    this.onDebug('live_tool_result', {
                        tool: call.name,
                        args: call.args || {},
                        httpStatus: res.status,
                        actions: actions.length,
                    });

                    if (actions.length > 0) {
                        const navAction = actions.find((a) => a && a.auto && (a.type === 'open_page' || a.type === 'go_back'));
                        if (navAction) {
                            this.onToolAction(navAction, () => {
                                if (this.lastSpeechActivityAt !== null) {
                                    this.turnTimings.speech_end_to_page_open_ms = Math.round(performance.now() - this.lastSpeechActivityAt);
                                }
                                this.onDebug('note', { msg: `Page opened immediately: ${navAction.url}`, level: 'ok' });
                                console.log('[MaartoLive] page opened', {
                                    url: navAction.url,
                                    timings: Object.assign({}, this.turnTimings),
                                });
                            });
                        }
                    }

                    responses.push({
                        id: call.id,
                        name: call.name,
                        response: { result: data.result || { error: 'Lookup unavailable.' } },
                    });
                } catch (err) {
                    this.onDebug('note', { msg: `Tool call failed: ${err && err.message}`, level: 'error' });
                    responses.push({
                        id: call.id,
                        name: call.name,
                        response: { result: { error: 'Tool execution failed.' } },
                    });
                }
            }

            if (this.ws && this.ws.readyState === window.WebSocket.OPEN) {
                this.ws.send(JSON.stringify({ toolResponse: { functionResponses: responses } }));
                this.wsMsgsSent++;
                this.emitWsDiagnostics();
            }
        }

        enqueueAudioChunk(base64) {
            if (this.muted || !this.playbackCtx) return;

            if (this.playbackCtx.state === 'suspended') {
                this.playbackCtx.resume().catch((err) => {
                    this.onDebug('note', { msg: `Playback AudioContext suspended: ${err && err.message}`, level: 'error' });
                });
            }

            const { float32, rms } = base64PcmToFloat32(base64);
            let buffer;
            try {
                buffer = this.playbackCtx.createBuffer(1, float32.length, OUTPUT_SAMPLE_RATE);
                buffer.copyToChannel(float32, 0);
            } catch (err) {
                this.onDebug('note', { msg: `PCM decode error: ${err && err.message}`, level: 'error' });
                return;
            }

            const src = this.playbackCtx.createBufferSource();
            src.buffer = buffer;
            src.connect(this.playbackCtx.destination);
            this.onAudioSource(this.playbackCtx, src);
            this.onVoiceLevel(rms);

            const startAt = Math.max(this.playbackCtx.currentTime + 0.015, this.nextPlayTime);
            this.nextPlayTime = startAt + buffer.duration;
            this.scheduledSources.push(src);

            if (!this.isAiSpeaking) {
                this.isAiSpeaking = true;
                this.transition('SPEAKING', 'speaking', 'Playing Gemini Live PCM audio');
                this.onDebug('audio_play_start', { source: 'gemini_live_pcm', firstAudioMs: this.turnTimings.speech_end_to_first_audio_ms });
            }

            src.onended = () => {
                this.scheduledSources = this.scheduledSources.filter((s) => s !== src);
                if (this.scheduledSources.length === 0) {
                    this.isAiSpeaking = false;
                    this.onVoiceLevel(0);
                    this.onDebug('audio_play_end', { source: 'gemini_live_pcm' });
                    if (this.turnCompletedFromServer && !this.turnActive) {
                        this.transition('IDLE', 'idle', 'Audio playback finished — ready for next command');
                        this.onTurnFinished();
                    }
                }
            };

            src.start(startAt);
        }

        startIdleKeepalive() {
            clearInterval(this.silenceTimer);
            this.silenceTimer = setInterval(() => {
                if (!this.isReady() || this.turnActive || this.isAiSpeaking) return;
                if ((Date.now() - this.lastActivityAt) / 1000 >= this.silenceDisconnectSec) {
                    this.onDebug('note', { msg: 'Closing idle Live session after timeout.' });
                    this.stop();
                }
            }, 5000);
        }

        stop() {
            this.isManualStop = true;
            this.cleanupAll('closed');
        }

        stopPlayback() {
            this.interruptPlayback();
        }

        cleanupAll(serverStatus = 'closed') {
            clearInterval(this.silenceTimer);
            this.silenceTimer = null;
            this.turnActive = false;
            this.awaitingReply = false;
            this.isConnecting = false;
            this.interruptPlayback();

            if (this.ws) {
                try { this.ws.onclose = null; this.ws.close(); } catch (_) {}
                this.ws = null;
            }
            if (this.workletNode) {
                try { this.workletNode.disconnect(); } catch (_) {}
                this.workletNode = null;
            }
            if (this.scriptNode) {
                try { this.scriptNode.disconnect(); } catch (_) {}
                this.scriptNode = null;
            }
            if (this.zeroGain) {
                try { this.zeroGain.disconnect(); } catch (_) {}
                this.zeroGain = null;
            }
            if (this.mediaSource) {
                try { this.mediaSource.disconnect(); } catch (_) {}
                this.mediaSource = null;
            }
            if (this.workletUrl) {
                URL.revokeObjectURL(this.workletUrl);
                this.workletUrl = null;
            }
            if (this.mediaStream) {
                this.mediaStream.getTracks().forEach((t) => t.stop());
                this.mediaStream = null;
            }
            if (this.captureCtx) {
                try { this.captureCtx.close(); } catch (_) {}
                this.captureCtx = null;
            }
            if (this.playbackCtx) {
                try { this.playbackCtx.close(); } catch (_) {}
                this.playbackCtx = null;
            }

            this.isConnected = false;
            this.isSetupComplete = false;
            this.onMicLevel(0);
            this.onVoiceLevel(0);

            if (this.liveSessionUuid) {
                if (serverStatus === 'closed') {
                    this.endServerSession();
                } else {
                    this.postState({ status: serverStatus });
                }
                this.liveSessionUuid = null;
            }
        }

        postState(payload) {
            if (!this.liveSessionUuid || !this.stateUrl) return;
            try {
                fetch(this.stateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(Object.assign({ live_session_uuid: this.liveSessionUuid }, payload)),
                }).catch(() => {});
            } catch (_) {}
        }

        endServerSession() {
            if (!this.liveSessionUuid || !this.endUrlTemplate) return;
            const url = this.endUrlTemplate.replace('__UUID__', encodeURIComponent(this.liveSessionUuid));
            try {
                fetch(url, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        Accept: 'application/json',
                    },
                    credentials: 'same-origin',
                    keepalive: true,
                }).catch(() => {});
            } catch (_) {}
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.LiveTransportAdapter = LiveTransportAdapter;
})(window);
