/**
 * Maarto AI — TEMPORARY Voice Debugging Panel (Standalone & Removable)
 *
 * Enabled ONLY when AI_ASSISTANT_DEBUG=true in .env.
 * When AI_ASSISTANT_DEBUG=false, this script is not loaded and zero DOM is created.
 *
 * Never displays API keys, ephemeral auth tokens, or stored audio blobs.
 * To remove later: delete this file, set AI_ASSISTANT_DEBUG=false, and drop the @if block.
 */
(function (window, document) {
    'use strict';

    const MAX_LOGS = 120;

    function fmtTime(date = new Date()) {
        const hh = String(date.getHours()).padStart(2, '0');
        const mm = String(date.getMinutes()).padStart(2, '0');
        const ss = String(date.getSeconds()).padStart(2, '0');
        const ms = String(date.getMilliseconds()).padStart(3, '0');
        return `${hh}:${mm}:${ss}.${ms}`;
    }

    function sanitize(val) {
        if (val === null || val === undefined) return '';
        let s = typeof val === 'string' ? val : String(val);
        // Strictly redact any Google API keys, ephemeral tokens, or bearer strings
        s = s.replace(/AIza[0-9A-Za-z_\-]{20,}/g, '[REDACTED_KEY]');
        s = s.replace(/auth_tokens\/[0-9A-Za-z_\-]+/g, 'auth_tokens/[REDACTED]');
        s = s.replace(/access_token=[^&\s"']+/gi, 'access_token=[REDACTED]');
        s = s.replace(/Bearer\s+[0-9A-Za-z._\-]+/gi, 'Bearer [REDACTED]');
        return s;
    }

    class VoiceDebugPanel {
        constructor(options = {}) {
            this.enabled = Boolean(options.enabled);
            this.silenceThresholdMs = Number(options.silenceThresholdMs || 650);
            this.modeLabel = options.modeLabel || 'INITIALIZING';
            this.logs = [];
            this.panel = null;
            this.refs = {};
            this.minimized = false;

            // Live silence tracking
            this.lastSpeechAt = null;
            this.lastSpeechClock = '—';
            this.silenceTimerRunning = false;
            this.commandSubmitted = false;
            this.speechDetected = false;
            this.silenceInterval = null;

            // AI timing tracking
            this.aiStartTime = null;
            this.aiStartClock = '—';
            this.aiStageFlags = {};

            if (this.enabled) {
                this.mount();
                this.startSilenceTicker();
                this.log('Debug mode enabled (AI_ASSISTANT_DEBUG=true).', 'info');
            }
        }

        mount() {
            if (document.getElementById('mvDebugPanel')) return;

            const style = document.createElement('style');
            style.id = 'mvDebugPanelStyle';
            style.textContent = `
                #mvDebugPanel {
                    position: fixed;
                    right: 224px;
                    bottom: 16px;
                    width: 410px;
                    max-width: calc(100vw - 24px);
                    max-height: 78vh;
                    display: flex;
                    flex-direction: column;
                    background: rgba(14, 20, 17, 0.95);
                    color: #e6f4ea;
                    border: 1px solid rgba(34, 197, 94, 0.4);
                    border-radius: 14px;
                    font: 12px/1.38 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
                    box-shadow: 0 18px 42px rgba(0, 0, 0, 0.42);
                    z-index: 1044;
                    overflow: hidden;
                    backdrop-filter: blur(8px);
                }
                #mvDebugPanel.is-minimized { max-height: 40px; width: 250px; }
                #mvDebugPanel.is-minimized .mvd-body { display: none; }
                .mvd-head {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    padding: 8px 11px;
                    background: rgba(14, 160, 25, 0.2);
                    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
                }
                .mvd-title { font-weight: 700; font-size: 11.5px; color: #86efac; letter-spacing: 0.02em; }
                .mvd-mode { font-size: 10px; padding: 2px 6px; border-radius: 99px; background: rgba(254, 118, 14, 0.25); color: #fdba74; }
                .mvd-actions { display: flex; gap: 4px; }
                .mvd-btn {
                    border: 1px solid rgba(255,255,255,0.2);
                    background: rgba(255,255,255,0.08);
                    color: #f3f4f6;
                    font: inherit;
                    font-size: 10px;
                    padding: 2px 7px;
                    border-radius: 6px;
                    cursor: pointer;
                }
                .mvd-btn:hover { background: rgba(255,255,255,0.18); }
                .mvd-body { overflow-y: auto; padding: 8px 10px; display: flex; flex-direction: column; gap: 7px; }
                .mvd-sec {
                    background: rgba(255, 255, 255, 0.045);
                    border: 1px solid rgba(255, 255, 255, 0.08);
                    border-radius: 8px;
                    padding: 6px 8px;
                }
                .mvd-label {
                    font-size: 9.5px;
                    font-weight: 700;
                    letter-spacing: 0.06em;
                    color: #9ca3af;
                    text-transform: uppercase;
                    margin-bottom: 3px;
                    display: flex;
                    justify-content: space-between;
                }
                .mvd-status-pill {
                    display: inline-block;
                    padding: 2px 8px;
                    border-radius: 6px;
                    font-weight: 700;
                    font-size: 11px;
                    background: rgba(34, 197, 94, 0.2);
                    color: #86efac;
                }
                .mvd-status-pill.is-error { background: rgba(239, 68, 68, 0.24); color: #fca5a5; }
                .mvd-status-pill.is-warn { background: rgba(245, 158, 11, 0.24); color: #fcd34d; }
                .mvd-status-pill.is-info { background: rgba(56, 189, 248, 0.22); color: #7dd3fc; }
                .mvd-val { color: #f9fafb; word-break: break-word; white-space: pre-wrap; }
                .mvd-dim { color: #9ca3af; }
                .mvd-err { color: #fca5a5; font-weight: 600; }
                .mvd-ok { color: #86efac; }
                .mvd-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 8px; font-size: 11px; }
                .mvd-bar-wrap { height: 5px; background: rgba(255,255,255,0.1); border-radius: 99px; overflow: hidden; margin-top: 3px; }
                .mvd-bar { height: 100%; width: 0%; background: linear-gradient(90deg, #22c55e, #facc15, #ef4444); transition: width 0.06s linear; }
                .mvd-logs { max-height: 165px; overflow-y: auto; font-size: 10.5px; line-height: 1.42; }
                .mvd-log-line { border-bottom: 1px dashed rgba(255,255,255,0.06); padding: 1px 0; }
                .mvd-log-line.is-error { color: #fca5a5; }
                .mvd-log-line.is-warn { color: #fcd34d; }
                .mvd-log-line.is-ok { color: #86efac; }
                @media (max-width: 680px) {
                    #mvDebugPanel { right: 10px; left: 10px; bottom: 152px; width: auto; max-height: 52vh; }
                }
            `;
            document.head.appendChild(style);

            const panel = document.createElement('aside');
            panel.id = 'mvDebugPanel';
            panel.setAttribute('aria-label', 'Voice Assistant Temporary Debug Panel');

            panel.innerHTML = `
                <div class="mvd-head">
                    <div>
                        <span class="mvd-title">MAARTO VOICE DEBUG</span>
                        <span class="mvd-mode" data-r="mode">${sanitize(this.modeLabel)}</span>
                    </div>
                    <div class="mvd-actions">
                        <button type="button" class="mvd-btn" data-act="copy">Copy</button>
                        <button type="button" class="mvd-btn" data-act="clear">Clear Logs</button>
                        <button type="button" class="mvd-btn" data-act="toggle">—</button>
                    </div>
                </div>
                <div class="mvd-body">
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>A. Current Status</span><span data-r="clock">${fmtTime()}</span></div>
                        <span class="mvd-status-pill" data-r="status">INITIALIZING</span>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>B. Microphone & Audio Input</span><span data-r="lang">Lang: auto</span></div>
                        <div class="mvd-grid">
                            <div>Perm: <strong data-r="micState">—</strong></div>
                            <div>Track: <strong data-r="trackState">—</strong></div>
                            <div>Rate: <strong data-r="sampleRate">—</strong></div>
                            <div>AudioCtx: <strong data-r="audioCtxState">—</strong></div>
                            <div>Captured: <strong data-r="framesCap">0</strong></div>
                            <div>Sent: <strong data-r="framesSent">0</strong></div>
                            <div>Speech: <strong data-r="speechFlag">NO</strong></div>
                            <div>Level: <strong data-r="micRms">0.000</strong></div>
                        </div>
                        <div class="mvd-dim" style="font-size:10px;margin-top:2px">Last frame: <strong data-r="lastFrame">—</strong> | Rec: <strong data-r="recState">—</strong></div>
                        <div class="mvd-bar-wrap"><div class="mvd-bar" data-r="micBar"></div></div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>WS. WebSocket & Live Handshake</span><span data-r="wsState">CLOSED</span></div>
                        <div class="mvd-grid">
                            <div>Setup sent: <strong data-r="setupSent">NO</strong></div>
                            <div>Setup OK: <strong data-r="setupOk">NO</strong></div>
                            <div>Msgs sent: <strong data-r="wsSent">0</strong></div>
                            <div>Msgs recv: <strong data-r="wsRecv">0</strong></div>
                            <div>Token: <strong data-r="tToken">—</strong></div>
                            <div>Mic init: <strong data-r="tMic">—</strong></div>
                            <div>WS open: <strong data-r="tWs">—</strong></div>
                            <div>Setup: <strong data-r="tSetup">—</strong></div>
                            <div>1st frame: <strong data-r="tFrame">—</strong></div>
                            <div>1st reply: <strong data-r="tReply">—</strong></div>
                        </div>
                        <div class="mvd-dim" style="font-size:10px;margin-top:2px">Last msg: <strong data-r="wsLast">—</strong> | Close: <strong data-r="wsClose">—</strong></div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>C. Recognized Speech Text</span></div>
                        <div class="mvd-dim" style="font-size:10px">Partial:</div>
                        <div class="mvd-val" data-r="partial">—</div>
                        <div class="mvd-dim" style="font-size:10px;margin-top:3px">Final:</div>
                        <div class="mvd-val mvd-ok" data-r="final">No speech detected</div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>D. Silence Detection</span><span data-r="silThresh">Threshold: ${(this.silenceThresholdMs / 1000).toFixed(2)}s</span></div>
                        <div class="mvd-grid">
                            <div>Last speech: <strong data-r="lastSpeech">—</strong></div>
                            <div>Silence: <strong data-r="silDur">0.00s</strong></div>
                            <div>Timer: <strong data-r="silTimer">NO</strong></div>
                            <div>Submitted: <strong data-r="silSub">NO</strong></div>
                        </div>
                        <div class="mvd-dim" data-r="silStatus" style="margin-top:2px;font-size:10.5px">Waiting for speech…</div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>E. AI Processing Status</span><span data-r="aiHttp">HTTP: —</span></div>
                        <div class="mvd-grid">
                            <div>Stage: <strong data-r="aiStage">Idle</strong></div>
                            <div>Started: <strong data-r="aiStart">—</strong></div>
                            <div>TTFT/Resp: <strong data-r="aiResp">—</strong></div>
                            <div>Total: <strong data-r="aiTotal">—</strong></div>
                        </div>
                        <div class="mvd-err" data-r="aiErr" style="font-size:10.5px;margin-top:2px"></div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>F. AI Response Text (Debug Only)</span></div>
                        <div class="mvd-val" data-r="aiText">—</div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>G. Voice Output Status</span><span data-r="ttsSrc">Source: —</span></div>
                        <div class="mvd-grid">
                            <div>Stage: <strong data-r="ttsStage">Idle</strong></div>
                            <div>Duration: <strong data-r="ttsDur">—</strong></div>
                            <div>Decoded: <strong data-r="ttsDec">—</strong></div>
                            <div>Playing: <strong data-r="ttsPlay">NO</strong></div>
                        </div>
                        <div class="mvd-err" data-r="ttsErr" style="font-size:10.5px;margin-top:2px"></div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>H. System Error Messages</span></div>
                        <div class="mvd-err" data-r="errBox" style="font-size:10.5px">None</div>
                    </div>
                    <div class="mvd-sec">
                        <div class="mvd-label"><span>Real-Time System Logs</span><span data-r="logCount">0</span></div>
                        <div class="mvd-logs" data-r="logs"></div>
                    </div>
                </div>
            `;

            document.body.appendChild(panel);
            this.panel = panel;
            panel.querySelectorAll('[data-r]').forEach((el) => {
                this.refs[el.getAttribute('data-r')] = el;
            });

            panel.querySelector('[data-act="clear"]').addEventListener('click', () => this.clearLogs());
            panel.querySelector('[data-act="copy"]').addEventListener('click', () => this.copyLogs());
            panel.querySelector('[data-act="toggle"]').addEventListener('click', (e) => {
                this.minimized = !this.minimized;
                panel.classList.toggle('is-minimized', this.minimized);
                e.currentTarget.textContent = this.minimized ? '+' : '—';
            });
        }

        set(refName, text) {
            if (!this.enabled || !this.refs[refName]) return;
            this.refs[refName].textContent = sanitize(text);
        }

        setMode(label) {
            this.modeLabel = label;
            this.set('mode', label);
        }

        setSilenceThreshold(ms) {
            this.silenceThresholdMs = Number(ms || 650);
            this.set('silThresh', `Threshold: ${(this.silenceThresholdMs / 1000).toFixed(2)}s`);
        }

        setStatus(statusText, kind = '') {
            if (!this.enabled) return;
            const el = this.refs.status;
            if (el) {
                el.textContent = sanitize(statusText);
                el.className = 'mvd-status-pill' + (kind ? ` is-${kind}` : '');
            }
            this.set('clock', fmtTime());
        }

        setError(stage, message) {
            const cleanMsg = sanitize(message);
            const full = stage ? `[${stage}] ${cleanMsg}` : cleanMsg;
            this.set('errBox', full || 'None');
            if (cleanMsg) {
                this.setStatus('ERROR', 'error');
                this.log(full, 'error');
            }
        }

        clearError() {
            this.set('errBox', 'None');
        }

        setMicDiagnostics(info = {}) {
            if (!this.enabled) return;
            if (info.perm !== undefined) this.set('micState', info.perm);
            if (info.track !== undefined) this.set('trackState', info.track);
            if (info.sampleRate !== undefined) this.set('sampleRate', info.sampleRate + ' Hz');
            if (info.audioCtxState !== undefined) this.set('audioCtxState', info.audioCtxState);
            if (info.framesCap !== undefined) this.set('framesCap', String(info.framesCap));
            if (info.framesSent !== undefined) this.set('framesSent', String(info.framesSent));
            if (info.lastFrame !== undefined) this.set('lastFrame', info.lastFrame);
            if (info.rec !== undefined) this.set('recState', info.rec);
        }

        setWsDiagnostics(info = {}) {
            if (!this.enabled) return;
            if (info.state !== undefined) this.set('wsState', info.state);
            if (info.setupSent !== undefined) this.set('setupSent', info.setupSent ? 'YES' : 'NO');
            if (info.setupOk !== undefined) this.set('setupOk', info.setupOk ? 'YES' : 'NO');
            if (info.sent !== undefined) this.set('wsSent', String(info.sent));
            if (info.recv !== undefined) this.set('wsRecv', String(info.recv));
            if (info.lastMsg !== undefined) this.set('wsLast', info.lastMsg);
            if (info.close !== undefined) this.set('wsClose', info.close);
            if (info.tokenMs !== undefined) this.set('tToken', `${info.tokenMs} ms`);
            if (info.micMs !== undefined) this.set('tMic', `${info.micMs} ms`);
            if (info.wsMs !== undefined) this.set('tWs', `${info.wsMs} ms`);
            if (info.setupMs !== undefined) this.set('tSetup', `${info.setupMs} ms`);
            if (info.firstFrameMs !== undefined) this.set('tFrame', `${info.firstFrameMs} ms`);
            if (info.firstReplyMs !== undefined) this.set('tReply', `${info.firstReplyMs} ms`);
        }

        setMicLevel(rms) {
            if (!this.enabled) return;
            const val = Number(rms || 0);
            this.set('micRms', val.toFixed(3));
            if (this.refs.micBar) {
                this.refs.micBar.style.width = `${Math.min(100, Math.round(val * 450))}%`;
            }
        }

        markSpeech(active = true) {
            if (!this.enabled) return;
            this.speechDetected = Boolean(active);
            this.set('speechFlag', active ? 'YES' : 'NO');
            if (active) {
                this.lastSpeechAt = performance.now();
                this.lastSpeechClock = fmtTime();
                this.silenceTimerRunning = true;
                this.commandSubmitted = false;
                this.set('lastSpeech', this.lastSpeechClock);
                this.set('silTimer', 'YES');
                this.set('silSub', 'NO');
                this.set('silStatus', 'Waiting for customer to finish speaking…');
            }
        }

        resetTurnSilence() {
            this.speechDetected = false;
            this.lastSpeechAt = null;
            this.silenceTimerRunning = false;
            this.commandSubmitted = false;
            this.set('speechFlag', 'NO');
            this.set('silDur', '0.00s');
            this.set('silTimer', 'NO');
            this.set('silSub', 'NO');
            this.set('silStatus', 'Waiting for speech…');
        }

        markSilenceSubmitted() {
            this.silenceTimerRunning = false;
            this.commandSubmitted = true;
            this.set('silTimer', 'NO');
            this.set('silSub', 'YES');
            this.set('silStatus', 'Silence threshold reached. Submitting command.');
            this.log(`Silence threshold (${(this.silenceThresholdMs / 1000).toFixed(2)}s) reached. Submitting command.`, 'ok');
        }

        startSilenceTicker() {
            clearInterval(this.silenceInterval);
            this.silenceInterval = setInterval(() => {
                if (!this.enabled || !this.silenceTimerRunning || this.lastSpeechAt === null) return;
                const sec = (performance.now() - this.lastSpeechAt) / 1000;
                this.set('silDur', `${sec.toFixed(2)}s`);
            }, 100);
        }

        setAiStage(stage, extra = {}) {
            if (!this.enabled) return;
            this.set('aiStage', stage);
            if (extra.startTime) {
                this.aiStartTime = performance.now();
                this.aiStartClock = fmtTime();
                this.set('aiStart', this.aiStartClock);
                this.set('aiResp', '—');
                this.set('aiTotal', '—');
                this.set('aiHttp', 'HTTP: …');
                this.set('aiErr', '');
            }
            if (extra.httpStatus !== undefined) {
                this.set('aiHttp', `HTTP: ${extra.httpStatus}`);
            }
            if (extra.respMs !== undefined && extra.respMs !== null) {
                this.set('aiResp', `${extra.respMs} ms`);
            }
            if (extra.totalMs !== undefined && extra.totalMs !== null) {
                this.set('aiTotal', `${extra.totalMs} ms`);
            }
            if (extra.error !== undefined) {
                this.set('aiErr', sanitize(extra.error));
            }
            if (extra.text !== undefined) {
                this.set('aiText', sanitize(extra.text) || '—');
            }
        }

        setTtsStage(stage, extra = {}) {
            if (!this.enabled) return;
            this.set('ttsStage', stage);
            if (extra.source !== undefined) this.set('ttsSrc', `Source: ${extra.source}`);
            if (extra.decoded !== undefined) this.set('ttsDec', extra.decoded);
            if (extra.playing !== undefined) this.set('ttsPlay', extra.playing ? 'YES' : 'NO');
            if (extra.duration !== undefined) this.set('ttsDur', extra.duration);
            if (extra.error !== undefined) this.set('ttsErr', sanitize(extra.error));
        }

        log(message, level = 'info') {
            if (!this.enabled) return;
            const entry = { t: fmtTime(), level, msg: sanitize(message) };
            this.logs.push(entry);
            if (this.logs.length > MAX_LOGS) {
                this.logs.shift();
            }

            const box = this.refs.logs;
            if (!box) return;
            const line = document.createElement('div');
            line.className = `mvd-log-line is-${level}`;
            line.textContent = `${entry.t} - ${entry.msg}`;
            box.appendChild(line);
            while (box.children.length > MAX_LOGS) {
                box.removeChild(box.firstChild);
            }
            box.scrollTop = box.scrollHeight;
            this.set('logCount', String(this.logs.length));
        }

        clearLogs() {
            this.logs = [];
            if (this.refs.logs) this.refs.logs.textContent = '';
            this.set('logCount', '0');
            this.clearError();
        }

        copyLogs() {
            const text = this.logs.map((l) => `${l.t} [${l.level.toUpperCase()}] ${l.msg}`).join('\n');
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(text).catch(() => {});
            }
        }

        dispose() {
            clearInterval(this.silenceInterval);
            this.silenceInterval = null;
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.VoiceDebugPanel = VoiceDebugPanel;
})(window, document);
