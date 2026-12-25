/**
 * Maarto 3D Mascot — Centralized 15-State Expressive Animation Controller
 *
 * Implements all 15 canonical assistant states strictly decoupled from AI/API code:
 *   idle | greeting | listening | thinking | processing | speaking | explaining |
 *   waiting | success | confused | surprised | empathetic | error | goodbye | sleeping
 *
 * Visual & Technical Features:
 *   - Smooth crossfades across 6 studio-rendered poses of the exact Maarto 3D mascot
 *     (idle, listening, thinking, processing, speaking, success) — zero pedestal flash.
 *   - Per-pose pixel-locked SVG facial overlay (viewBox 377x560):
 *       * Natural randomized blinking (with occasional double-blink)
 *       * Smooth fine-pointer mouse tracking (glints + subtle head tilt)
 *       * State-driven eye direction & brow/cheek expression arcs
 *       * Real-time Web Audio API AnalyserNode RMS lip-sync + speechSynthesis boundary pulse
 *         driving closed / half / open / round-o / smile mouth shapes (stops immediately on end)
 *       * Synced 3-antenna illumination sparks (orange, green, dual orange+green)
 *   - Continuous gentle breathing, micro head tilts, subtle body shifts, floating particles.
 *   - Inactivity drift into `sleeping` after 90s idle; wakes instantly on pointer/tap.
 *   - Pauses rAF/timers automatically on document.hidden or minimize; full dispose() cleanup.
 */
(function (window, document) {
    'use strict';

    const CANONICAL_STATES = [
        'idle', 'greeting', 'listening', 'thinking', 'processing',
        'speaking', 'explaining', 'waiting', 'success', 'confused',
        'surprised', 'empathetic', 'error', 'goodbye', 'sleeping',
    ];

    const STATE_ALIASES = {
        welcome: 'greeting',
        starting: 'greeting',
        connecting: 'processing',
        happy: 'success',
        excited: 'success',
        laughing: 'success',
        confident: 'success',
        curious: 'confused',
        sad: 'empathetic',
        reassuring: 'empathetic',
        watching: 'idle',
        disconnected: 'error',
    };

    // Maps all 15 states onto the 6 clean transparent studio poses (377x560)
    const STATE_TO_POSE = {
        idle: 'idle',
        greeting: 'success',
        listening: 'listening',
        thinking: 'thinking',
        processing: 'processing',
        speaking: 'speaking',
        explaining: 'speaking',
        waiting: 'listening',
        success: 'success',
        confused: 'thinking',
        surprised: 'idle',
        empathetic: 'idle',
        error: 'idle',
        goodbye: 'success',
        sleeping: 'idle',
    };

    // Measured pixel coordinates per pose inside viewBox="0 0 377 560"
    const POSE_RIG = {
        idle: {
            l: { cx: 129, cy: 165, rx: 28, ry: 28 },
            r: { cx: 209, cy: 162, rx: 28.5, ry: 28.5 },
            mouth: { cx: 174, cy: 215, dx: -11, dy: 1 },
            ant: [[89, 51], [169, 20], [248, 51]],
            blush: [[104, 204], [236, 198]],
        },
        listening: {
            l: { cx: 128, cy: 169, rx: 28, ry: 29 },
            r: { cx: 210, cy: 165, rx: 29, ry: 29 },
            mouth: { cx: 174, cy: 215, dx: -11, dy: 1 },
            ant: [[89, 54], [162, 23], [243, 52]],
            blush: [[103, 206], [236, 201]],
        },
        thinking: {
            l: { cx: 130, cy: 166, rx: 28, ry: 29 },
            r: { cx: 212, cy: 162, rx: 29, ry: 29 },
            mouth: { cx: 178, cy: 213, dx: -7, dy: -1 },
            ant: [[93, 51], [170, 22], [248, 51]],
            blush: [[106, 204], [239, 199]],
        },
        processing: {
            l: { cx: 131, cy: 174, rx: 28, ry: 29 },
            r: { cx: 214, cy: 170, rx: 29, ry: 29 },
            mouth: { cx: 176, cy: 219, dx: -9, dy: 5 },
            ant: [[94, 57], [175, 24], [254, 57]],
            blush: [[107, 211], [241, 206]],
        },
        speaking: {
            l: { cx: 140, cy: 168, rx: 28.5, ry: 29 },
            r: { cx: 221, cy: 164, rx: 29, ry: 29.5 },
            mouth: { cx: 185, cy: 216, dx: 0, dy: 0 },
            ant: [[98, 54], [177, 23], [258, 53]],
            blush: [[116, 208], [248, 202]],
        },
        success: {
            l: { cx: 126, cy: 171, rx: 28.5, ry: 29 },
            r: { cx: 209, cy: 166, rx: 29, ry: 29 },
            mouth: { cx: 174, cy: 217, dx: -11, dy: 3 },
            ant: [[91, 56], [169, 25], [247, 55]],
            blush: [[102, 208], [236, 202]],
        },
    };

    const MOUTH_IDS = {
        closed: 'mvMouthClosed',
        half: 'mvMouthHalf',
        open: 'mvMouthOpen',
        'round-o': 'mvMouthRoundO',
        smile: 'mvMouthSmile',
    };

    const STATE_EYE_DIR = {
        idle: [0, 0],
        greeting: [0, -1.5],
        listening: [0, 0.5],
        thinking: [5.5, -5.5],
        processing: [0, -1.5],
        speaking: [0, 0],
        explaining: [1.5, -1],
        waiting: [-4, 0],
        success: [0, -1.5],
        confused: [-5, -3],
        surprised: [0, -3],
        empathetic: [0, 3],
        error: [-2, 3.5],
        goodbye: [1, -1],
        sleeping: [0, 5],
    };

    class MascotAnimator {
        constructor(options = {}) {
            this.stageEl = options.stageEl || null;
            this.figureEl = options.figureEl || null;
            this.canvasEl = options.canvasEl || document.getElementById('mvMascotCanvas');
            this.launcherEl = options.launcherEl || null;

            this.poseEls = {};
            if (this.canvasEl) {
                this.canvasEl.querySelectorAll('.mv-mascot-img--pose').forEach((img) => {
                    const p = img.getAttribute('data-pose');
                    if (p) this.poseEls[p] = img;
                });
            }

            // SVG overlay references
            this.svgEls = {
                clipL: document.getElementById('mvClipEllipseL'),
                clipR: document.getElementById('mvClipEllipseR'),
                glintL: document.getElementById('mvGlintL'),
                glintR: document.getElementById('mvGlintR'),
                lidL: document.getElementById('mvLidL'),
                lidR: document.getElementById('mvLidR'),
                happyL: document.getElementById('mvHappyArcL'),
                happyR: document.getElementById('mvHappyArcR'),
                browL: document.getElementById('mvBrowL'),
                browR: document.getElementById('mvBrowR'),
                brows: document.getElementById('mvBrows'),
                blushL: document.getElementById('mvBlushL'),
                blushR: document.getElementById('mvBlushR'),
                blush: document.getElementById('mvCheekBlush'),
                antL: document.getElementById('mvAntSparkL'),
                antM: document.getElementById('mvAntSparkM'),
                antR: document.getElementById('mvAntSparkR'),
                mouthRig: document.getElementById('mvMouthRig'),
                mouthPatch: document.getElementById('mvMouthPatch'),
                mouths: {
                    closed: document.getElementById(MOUTH_IDS.closed),
                    half: document.getElementById(MOUTH_IDS.half),
                    open: document.getElementById(MOUTH_IDS.open),
                    'round-o': document.getElementById(MOUTH_IDS['round-o']),
                    smile: document.getElementById(MOUTH_IDS.smile),
                },
            };

            // Independent lifecycle slots
            this.lifecycle = {
                stt: 'inactive',
                ai: 'idle',
                tts: 'idle',
                playback: 'idle',
            };

            this.state = 'idle';
            this.pose = 'idle';
            this.active = false;
            this.disposed = false;
            this.pageHidden = Boolean(document.hidden);
            this.reducedMotion = Boolean(
                window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
            );
            this.isFinePointer = Boolean(
                window.matchMedia && window.matchMedia('(pointer: fine)').matches
            );
            this.hasGsap = typeof window.gsap !== 'undefined';

            // Timers & animation frame
            this.timeline = null;
            this.blinkTimer = null;
            this.sleepTimer = null;
            this.idleShiftTimer = null;
            this.mouthPulseTimer = null;
            this.rafId = null;

            // Smooth tracking & lip-sync interpolation state
            this.targetLookX = 0;
            this.targetLookY = 0;
            this.currLookX = 0;
            this.currLookY = 0;
            this.pointerActive = false;
            this.pointerTiltX = 0;
            this.pointerTiltY = 0;

            // Real Web Audio API analyser
            this.audioAnalyser = null;
            this.audioData = null;
            this.analyserActive = false;
            this.mouthShape = 'closed';
            this.lastVoiceLevel = 0;
            this.smoothedVoice = 0;
            this.boundaryShapeFlip = 0;
            this.lidRestingHeight = 0;
            this.lidHeight = 0;
            this.isBlinking = false;

            this.bindGlobalListeners();
            this.applyPoseRig('idle');
            this.updateExpressionOverlay('idle');
            this.setMouthRigActive(false);
        }

        normalizeState(raw) {
            const s = String(raw || 'idle').trim().toLowerCase();
            if (CANONICAL_STATES.includes(s)) return s;
            if (STATE_ALIASES[s]) return STATE_ALIASES[s];
            return 'idle';
        }

        setLifecycle(part, status) {
            if (Object.prototype.hasOwnProperty.call(this.lifecycle, part)) {
                this.lifecycle[part] = String(status || 'idle');
            }
        }

        getLifecycle() {
            return Object.assign({}, this.lifecycle);
        }

        setActive(isOpen) {
            this.active = Boolean(isOpen);
            if (!this.active || this.pageHidden) {
                this.pauseLoops();
                return;
            }
            this.resumeLoops();
        }

        pauseLoops() {
            this.stopTweens();
            this.stopBlinkLoop();
            this.stopIdleShiftLoop();
            this.clearSleepTimer();
            this.stopRaf();
        }

        resumeLoops() {
            if (!this.active || this.pageHidden || this.disposed) return;
            this.applyStateAnimation(this.state);
            this.startBlinkLoop();
            this.startIdleShiftLoop();
            this.startRaf();
            if (this.state === 'idle') {
                this.scheduleSleep();
            }
        }

        bindGlobalListeners() {
            this._onVisibility = () => {
                this.pageHidden = Boolean(document.hidden);
                if (this.pageHidden) {
                    this.pauseLoops();
                } else if (this.active) {
                    this.resumeLoops();
                }
            };
            document.addEventListener('visibilitychange', this._onVisibility);

            if (this.isFinePointer) {
                this._onPointerMove = (e) => {
                    if (!this.active || this.pageHidden || !this.stageEl) return;
                    const rect = this.stageEl.getBoundingClientRect();
                    const cx = rect.left + rect.width * 0.5;
                    const cy = rect.top + rect.height * 0.42;
                    const nx = Math.max(-1, Math.min(1, (e.clientX - cx) / 320));
                    const ny = Math.max(-1, Math.min(1, (e.clientY - cy) / 280));
                    this.pointerActive = true;
                    this.pointerTiltX = nx;
                    this.pointerTiltY = ny;

                    // Wake gently from sleeping if cursor hovers close to mascot
                    if (this.state === 'sleeping' && Math.hypot(e.clientX - cx, e.clientY - cy) < 180) {
                        this.setState('idle');
                    }
                };
                this._onPointerLeave = () => {
                    this.pointerActive = false;
                    this.pointerTiltX = 0;
                    this.pointerTiltY = 0;
                };
                document.addEventListener('pointermove', this._onPointerMove, { passive: true });
                document.documentElement.addEventListener('mouseleave', this._onPointerLeave);
            }
        }

        setState(rawState) {
            const next = this.normalizeState(rawState);
            const changed = next !== this.state;

            this.state = next;
            if (this.stageEl) this.stageEl.setAttribute('data-state', next);
            if (this.launcherEl) this.launcherEl.setAttribute('data-state', next);

            // Switch underlying studio pose smoothly with CSS opacity crossfade
            const nextPose = STATE_TO_POSE[next] || 'idle';
            if (nextPose !== this.pose) {
                this.pose = nextPose;
                if (this.stageEl) this.stageEl.setAttribute('data-pose', nextPose);
                Object.keys(this.poseEls).forEach((key) => {
                    this.poseEls[key].classList.toggle('is-active', key === nextPose);
                });
                this.applyPoseRig(nextPose);
            }

            // Update SVG facial expression layers & eye target
            this.updateExpressionOverlay(next);

            // Activate real lip-sync mouth rig ONLY while actually speaking/explaining
            const isTalkingState = next === 'speaking' || next === 'explaining';
            if (!isTalkingState) {
                this.smoothedVoice = 0;
                this.lastVoiceLevel = 0;
                clearTimeout(this.mouthPulseTimer);
                this.setMouthShape('closed');
                this.setMouthRigActive(false);
            }

            // Manage inactivity sleep timer
            if (next === 'idle' && this.active) {
                this.scheduleSleep();
            } else {
                this.clearSleepTimer();
            }

            if (this.active && !this.pageHidden && (changed || !this.timeline)) {
                this.applyStateAnimation(next);
            }
        }

        applyPoseRig(poseName) {
            const rig = POSE_RIG[poseName] || POSE_RIG.idle;
            const s = this.svgEls;

            if (s.clipL) {
                s.clipL.setAttribute('cx', rig.l.cx);
                s.clipL.setAttribute('cy', rig.l.cy);
                s.clipL.setAttribute('rx', rig.l.rx);
                s.clipL.setAttribute('ry', rig.l.ry);
            }
            if (s.clipR) {
                s.clipR.setAttribute('cx', rig.r.cx);
                s.clipR.setAttribute('cy', rig.r.cy);
                s.clipR.setAttribute('rx', rig.r.rx);
                s.clipR.setAttribute('ry', rig.r.ry);
            }
            if (s.lidL) {
                s.lidL.setAttribute('x', rig.l.cx - rig.l.rx - 5);
                s.lidL.setAttribute('y', rig.l.cy - rig.l.ry - 5);
                s.lidL.setAttribute('width', (rig.l.rx + 5) * 2);
            }
            if (s.lidR) {
                s.lidR.setAttribute('x', rig.r.cx - rig.r.rx - 5);
                s.lidR.setAttribute('y', rig.r.cy - rig.r.ry - 5);
                s.lidR.setAttribute('width', (rig.r.rx + 5) * 2);
            }
            if (s.happyL) {
                s.happyL.setAttribute('d', `M${rig.l.cx - 18} ${rig.l.cy + 4} Q${rig.l.cx} ${rig.l.cy - 13} ${rig.l.cx + 18} ${rig.l.cy + 4}`);
            }
            if (s.happyR) {
                s.happyR.setAttribute('d', `M${rig.r.cx - 18} ${rig.r.cy + 4} Q${rig.r.cx} ${rig.r.cy - 13} ${rig.r.cx + 18} ${rig.r.cy + 4}`);
            }
            if (s.antL) {
                s.antL.setAttribute('cx', rig.ant[0][0]);
                s.antL.setAttribute('cy', rig.ant[0][1]);
            }
            if (s.antM) {
                s.antM.setAttribute('cx', rig.ant[1][0]);
                s.antM.setAttribute('cy', rig.ant[1][1]);
            }
            if (s.antR) {
                s.antR.setAttribute('cx', rig.ant[2][0]);
                s.antR.setAttribute('cy', rig.ant[2][1]);
            }
            if (s.blushL) {
                s.blushL.setAttribute('cx', rig.blush[0][0]);
                s.blushL.setAttribute('cy', rig.blush[0][1]);
            }
            if (s.blushR) {
                s.blushR.setAttribute('cx', rig.blush[1][0]);
                s.blushR.setAttribute('cy', rig.blush[1][1]);
            }
            if (s.mouthRig) {
                s.mouthRig.setAttribute('transform', `translate(${rig.mouth.dx} ${rig.mouth.dy})`);
            }
            // Align brow arcs right above sunglasses frame
            if (s.browL && s.browR) {
                s.browL.dataset.cx = String(rig.l.cx);
                s.browL.dataset.cy = String(rig.l.cy - rig.l.ry - 16);
                s.browR.dataset.cx = String(rig.r.cx);
                s.browR.dataset.cy = String(rig.r.cy - rig.r.ry - 16);
            }
        }

        updateExpressionOverlay(state) {
            const s = this.svgEls;
            const rig = POSE_RIG[this.pose] || POSE_RIG.idle;
            const lx = rig.l.cx;
            const ly = rig.l.cy - rig.l.ry - 15;
            const rx = rig.r.cx;
            const ry = rig.r.cy - rig.r.ry - 15;

            // Default: clean original Maarto look
            let browOpacity = 0;
            let browColor = '#FB7F2D';
            let lPath = `M${lx - 18} ${ly} Q${lx} ${ly - 7} ${lx + 18} ${ly}`;
            let rPath = `M${rx - 18} ${ry} Q${rx} ${ry - 7} ${rx + 18} ${ry}`;
            let blushOpacity = 0;
            let happyOpacity = 0;
            let antColor = 'url(#mvAntGlowOrange)';
            let antMColor = 'url(#mvAntGlowOrange)';
            this.lidRestingHeight = 0;

            switch (state) {
                case 'greeting':
                    blushOpacity = 0.72;
                    happyOpacity = 0.45;
                    break;
                case 'listening':
                    antColor = 'url(#mvAntGlowGreen)';
                    antMColor = 'url(#mvAntGlowGreen)';
                    break;
                case 'thinking':
                    browOpacity = 0.85;
                    lPath = `M${lx - 17} ${ly + 3} Q${lx} ${ly - 2} ${lx + 17} ${ly + 2}`;
                    rPath = `M${rx - 17} ${ry - 4} Q${rx} ${ry - 13} ${rx + 17} ${ry - 5}`;
                    break;
                case 'processing':
                    antColor = 'url(#mvAntGlowGreen)';
                    antMColor = 'url(#mvAntGlowOrange)';
                    break;
                case 'speaking':
                    blushOpacity = 0.25;
                    break;
                case 'explaining':
                    browOpacity = 0.65;
                    lPath = `M${lx - 17} ${ly - 2} Q${lx} ${ly - 9} ${lx + 17} ${ly - 2}`;
                    rPath = `M${rx - 17} ${ry - 2} Q${rx} ${ry - 9} ${rx + 17} ${ry - 2}`;
                    antMColor = 'url(#mvAntGlowGreen)';
                    break;
                case 'waiting':
                    antColor = 'url(#mvAntGlowGreen)';
                    antMColor = 'url(#mvAntGlowGreen)';
                    this.lidRestingHeight = 8;
                    break;
                case 'success':
                    blushOpacity = 0.9;
                    happyOpacity = 0.85;
                    break;
                case 'confused':
                    browOpacity = 0.92;
                    lPath = `M${lx - 17} ${ly - 6} Q${lx} ${ly - 15} ${lx + 17} ${ly - 3}`;
                    rPath = `M${rx - 17} ${ry + 3} Q${rx} ${ry + 1} ${rx + 17} ${ry - 2}`;
                    break;
                case 'surprised':
                    browOpacity = 0.92;
                    lPath = `M${lx - 17} ${ly - 8} Q${lx} ${ly - 19} ${lx + 17} ${ly - 8}`;
                    rPath = `M${rx - 17} ${ry - 8} Q${rx} ${ry - 19} ${rx + 17} ${ry - 8}`;
                    blushOpacity = 0.35;
                    break;
                case 'empathetic':
                    browOpacity = 0.85;
                    browColor = '#E56A1B';
                    lPath = `M${lx - 17} ${ly + 3} Q${lx} ${ly - 1} ${lx + 17} ${ly - 7}`;
                    rPath = `M${rx - 17} ${ry - 7} Q${rx} ${ry - 1} ${rx + 17} ${ry + 3}`;
                    blushOpacity = 0.4;
                    this.lidRestingHeight = 9;
                    break;
                case 'error':
                    browOpacity = 0.9;
                    browColor = '#DC2626';
                    lPath = `M${lx - 17} ${ly + 4} Q${lx} ${ly} ${lx + 17} ${ly - 8}`;
                    rPath = `M${rx - 17} ${ry - 8} Q${rx} ${ry} ${rx + 17} ${ry + 4}`;
                    this.lidRestingHeight = 7;
                    break;
                case 'goodbye':
                    blushOpacity = 0.8;
                    happyOpacity = 0.72;
                    break;
                case 'sleeping':
                    this.lidRestingHeight = 52;
                    break;
                case 'idle':
                default:
                    break;
            }

            if (s.brows) s.brows.style.opacity = String(browOpacity);
            if (s.browL) {
                s.browL.setAttribute('d', lPath);
                s.browL.setAttribute('stroke', browColor);
            }
            if (s.browR) {
                s.browR.setAttribute('d', rPath);
                s.browR.setAttribute('stroke', browColor);
            }
            if (s.blush) s.blush.style.opacity = String(blushOpacity);
            if (s.happyL) s.happyL.style.opacity = String(happyOpacity);
            if (s.happyR) s.happyR.style.opacity = String(happyOpacity);
            if (s.antL) s.antL.setAttribute('fill', antColor);
            if (s.antM) s.antM.setAttribute('fill', antMColor);
            if (s.antR) s.antR.setAttribute('fill', antColor);

            const dir = STATE_EYE_DIR[state] || [0, 0];
            this.targetLookX = dir[0];
            this.targetLookY = dir[1];
            this.applyLidHeight(this.lidRestingHeight);
        }

        applyLidHeight(h) {
            this.lidHeight = Math.max(0, Math.min(68, Number(h) || 0));
            if (this.svgEls.lidL) this.svgEls.lidL.setAttribute('height', this.lidHeight.toFixed(1));
            if (this.svgEls.lidR) this.svgEls.lidR.setAttribute('height', this.lidHeight.toFixed(1));
        }

        setMouthRigActive(isOn) {
            if (!this.svgEls.mouthRig) return;
            this.svgEls.mouthRig.style.opacity = isOn ? '1' : '0';
        }

        setMouthShape(shape) {
            const target = MOUTH_IDS[shape] ? shape : 'closed';
            if (target === this.mouthShape) return;
            this.mouthShape = target;
            Object.keys(this.svgEls.mouths).forEach((key) => {
                const el = this.svgEls.mouths[key];
                if (el) el.setAttribute('opacity', key === target ? '1' : '0');
            });
        }

        /**
         * Connect a real Web Audio API source node for live RMS amplitude lip-sync.
         */
        attachAudioAnalyser(audioCtx, sourceNode) {
            this.detachAudioAnalyser();
            if (!audioCtx || !sourceNode || typeof audioCtx.createAnalyser !== 'function') {
                return;
            }
            try {
                const analyser = audioCtx.createAnalyser();
                analyser.fftSize = 256;
                analyser.smoothingTimeConstant = 0.55;
                sourceNode.connect(analyser);
                this.audioAnalyser = analyser;
                this.audioData = new Uint8Array(analyser.fftSize);
                this.analyserActive = true;
                this.setMouthRigActive(true);
            } catch (_) {
                this.audioAnalyser = null;
                this.analyserActive = false;
            }
        }

        detachAudioAnalyser() {
            if (this.audioAnalyser) {
                try { this.audioAnalyser.disconnect(); } catch (_) {}
                this.audioAnalyser = null;
            }
            this.audioData = null;
            this.analyserActive = false;
            this.smoothedVoice = 0;
            this.lastVoiceLevel = 0;
            this.setMouthShape('closed');
            if (this.state !== 'speaking' && this.state !== 'explaining') {
                this.setMouthRigActive(false);
            }
            if (this.stageEl) {
                this.stageEl.style.setProperty('--mv-voice-level', '0');
            }
        }

        setMicLevel(rms) {
            if (!this.stageEl) return;
            const lvl = Math.min(1, Math.max(0, (Number(rms) || 0) * 9));
            this.stageEl.style.setProperty('--mv-mic-level', lvl.toFixed(3));
        }

        /**
         * Real-time audio amplitude driver (used by Gemini Live PCM stream & tests).
         */
        setVoiceLevel(rms) {
            const raw = Math.max(0, Number(rms) || 0);
            const lvl = Math.min(1, raw * 8.5);
            this.lastVoiceLevel = lvl;
            this.smoothedVoice = this.smoothedVoice * 0.45 + lvl * 0.55;
            if (this.stageEl) {
                this.stageEl.style.setProperty('--mv-voice-level', this.smoothedVoice.toFixed(3));
            }
            if (this.state === 'speaking' || this.state === 'explaining') {
                this.setMouthRigActive(true);
                this.applyAmplitudeMouth(this.smoothedVoice);
            }
        }

        applyAmplitudeMouth(lvl) {
            if (lvl < 0.06) {
                this.setMouthShape('closed');
            } else if (lvl < 0.22) {
                this.setMouthShape('half');
            } else if (lvl < 0.46) {
                this.setMouthShape('round-o');
            } else {
                this.setMouthShape('open');
            }
        }

        /**
         * Fallback mouth sync for browser SpeechSynthesis (which exposes no AudioNode).
         * Strictly event-driven from real speech `onboundary` character callbacks — never random flapping.
         */
        pulseSpeechBoundary(char = '') {
            if (this.analyserActive) return;
            if (this.state !== 'speaking' && this.state !== 'explaining') return;

            this.setMouthRigActive(true);
            const c = String(char || '').toLowerCase();
            let shape = 'half';
            if (/[ouఓఒఉఊऔओ]/.test(c)) {
                shape = 'round-o';
            } else if (/[aఆఅआा]/.test(c)) {
                shape = 'open';
            } else if (/[eiఇఈఏएेी]/.test(c)) {
                shape = 'smile';
            } else {
                this.boundaryShapeFlip = (this.boundaryShapeFlip + 1) % 3;
                shape = ['half', 'open', 'half'][this.boundaryShapeFlip];
            }

            this.setMouthShape(shape);
            if (this.stageEl) {
                this.stageEl.style.setProperty('--mv-voice-level', shape === 'open' ? '0.68' : '0.42');
            }

            clearTimeout(this.mouthPulseTimer);
            this.mouthPulseTimer = setTimeout(() => {
                this.setMouthShape('closed');
                if (this.stageEl) this.stageEl.style.setProperty('--mv-voice-level', '0');
            }, 140);
        }

        startRaf() {
            if (this.rafId || this.disposed || this.pageHidden || !this.active) return;
            const tick = () => {
                if (this.disposed || this.pageHidden || !this.active) {
                    this.rafId = null;
                    return;
                }

                // 1. Live Web Audio API RMS sampling for true zero-latency lip-sync
                if (this.analyserActive && this.audioAnalyser && this.audioData) {
                    this.audioAnalyser.getByteTimeDomainData(this.audioData);
                    let sumSq = 0;
                    for (let i = 0; i < this.audioData.length; i++) {
                        const v = (this.audioData[i] - 128) / 128;
                        sumSq += v * v;
                    }
                    const rms = Math.sqrt(sumSq / this.audioData.length);
                    this.setVoiceLevel(rms);
                }

                // 2. Smooth eye-glint & directional gaze tracking (state dir + desktop cursor)
                const gxTarget = this.pointerActive && this.state !== 'sleeping'
                    ? (this.targetLookX * 0.45 + this.pointerTiltX * 7.5)
                    : this.targetLookX;
                const gyTarget = this.pointerActive && this.state !== 'sleeping'
                    ? (this.targetLookY * 0.45 + this.pointerTiltY * 5.2)
                    : this.targetLookY;

                this.currLookX += (gxTarget - this.currLookX) * 0.14;
                this.currLookY += (gyTarget - this.currLookY) * 0.14;

                const tStr = `translate(${this.currLookX.toFixed(2)} ${this.currLookY.toFixed(2)})`;
                if (this.svgEls.glintL) this.svgEls.glintL.setAttribute('transform', tStr);
                if (this.svgEls.glintR) this.svgEls.glintR.setAttribute('transform', tStr);

                // Subtle head/body mouse lean (desktop fine pointer only, idle/listening/waiting)
                if (this.isFinePointer && this.canvasEl && !this.reducedMotion) {
                    const allowLean = this.state === 'idle' || this.state === 'listening' || this.state === 'waiting';
                    const rot = allowLean ? (this.pointerTiltX * 2.8) : 0;
                    const tx = allowLean ? (this.pointerTiltX * 3.5) : 0;
                    const ty = allowLean ? (this.pointerTiltY * 2.0) : 0;
                    this.canvasEl.style.transform = `translate3d(${tx.toFixed(2)}px, ${ty.toFixed(2)}px, 0) rotate(${rot.toFixed(2)}deg)`;
                }

                this.rafId = window.requestAnimationFrame(tick);
            };
            this.rafId = window.requestAnimationFrame(tick);
        }

        stopRaf() {
            if (this.rafId) {
                window.cancelAnimationFrame(this.rafId);
                this.rafId = null;
            }
        }

        startBlinkLoop() {
            this.stopBlinkLoop();
            if (this.reducedMotion || this.disposed) return;

            const performBlink = (onDone) => {
                if (!this.active || this.pageHidden || this.state === 'sleeping') {
                    if (onDone) onDone();
                    return;
                }
                this.isBlinking = true;
                if (this.stageEl) this.stageEl.classList.add('is-blinking');
                const openH = this.lidRestingHeight;
                this.applyLidHeight(62);
                setTimeout(() => {
                    this.applyLidHeight(openH);
                    if (this.stageEl) this.stageEl.classList.remove('is-blinking');
                    this.isBlinking = false;
                    if (onDone) onDone();
                }, 135);
            };

            const scheduleNext = () => {
                const waitMs = 2400 + Math.floor(Math.random() * 3400);
                this.blinkTimer = setTimeout(() => {
                    performBlink(() => {
                        // Occasional natural double-blink (20% chance)
                        if (Math.random() < 0.2 && this.active && !this.pageHidden) {
                            setTimeout(() => {
                                performBlink(() => {
                                    if (this.active) scheduleNext();
                                });
                            }, 110);
                        } else if (this.active) {
                            scheduleNext();
                        }
                    });
                }, waitMs);
            };
            scheduleNext();
        }

        stopBlinkLoop() {
            if (this.blinkTimer) {
                clearTimeout(this.blinkTimer);
                this.blinkTimer = null;
            }
            this.isBlinking = false;
            if (this.stageEl) this.stageEl.classList.remove('is-blinking');
        }

        startIdleShiftLoop() {
            this.stopIdleShiftLoop();
            if (this.reducedMotion || !this.hasGsap || this.disposed) return;

            const schedule = () => {
                const waitMs = 5500 + Math.floor(Math.random() * 5000);
                this.idleShiftTimer = setTimeout(() => {
                    if (this.active && !this.pageHidden && this.state === 'idle' && this.canvasEl) {
                        const nudgeX = (Math.random() - 0.5) * 4.5;
                        const nudgeRot = (Math.random() - 0.5) * 2.2;
                        window.gsap.timeline()
                            .to(this.figureEl, { x: nudgeX, rotation: nudgeRot, duration: 0.75, ease: 'sine.inOut', overwrite: 'auto' })
                            .to(this.figureEl, { x: 0, rotation: 0, duration: 0.9, ease: 'sine.inOut' });
                    }
                    if (this.active) schedule();
                }, waitMs);
            };
            schedule();
        }

        stopIdleShiftLoop() {
            if (this.idleShiftTimer) {
                clearTimeout(this.idleShiftTimer);
                this.idleShiftTimer = null;
            }
        }

        scheduleSleep() {
            this.clearSleepTimer();
            this.sleepTimer = setTimeout(() => {
                if (this.active && !this.pageHidden && this.state === 'idle') {
                    this.setState('sleeping');
                }
            }, 90000);
        }

        clearSleepTimer() {
            if (this.sleepTimer) {
                clearTimeout(this.sleepTimer);
                this.sleepTimer = null;
            }
        }

        stopTweens() {
            if (this.timeline) {
                try { this.timeline.kill(); } catch (_) {}
                this.timeline = null;
            }
            if (this.hasGsap && this.figureEl) {
                window.gsap.killTweensOf(this.figureEl);
            }
        }

        applyStateAnimation(state) {
            this.stopTweens();
            if (!this.hasGsap || !this.figureEl || this.reducedMotion) return;
            const g = window.gsap;

            switch (state) {
                case 'greeting':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -12, scaleX: 1.06, scaleY: 1.06, rotation: -3.5, duration: 0.24, ease: 'back.out(1.7)' })
                        .to(this.figureEl, { rotation: 3.5, y: -9, duration: 0.19, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: -2, y: -6, duration: 0.18, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 0, y: -3, scaleX: 1.02, scaleY: 1.02, duration: 0.24, ease: 'power2.out' })
                        .to(this.figureEl, { y: -7, duration: 1.8, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'listening':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -4, scaleX: 1.05, scaleY: 1.05, rotation: -3.2, duration: 0.34, ease: 'power2.out' })
                        .to(this.figureEl, { y: -8, rotation: -1.4, duration: 1.15, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'thinking':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -4, scaleX: 1.01, scaleY: 1.01, rotation: -4.2, duration: 0.38, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: 3.6, y: -7, duration: 1.15, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'processing':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -5, scaleX: 1.02, scaleY: 1.03, rotation: 0, duration: 0.28, ease: 'power2.out' })
                        .to(this.figureEl, { y: -10, scaleY: 1.045, duration: 0.65, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'speaking':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -4, scaleX: 1.02, scaleY: 1.035, rotation: 1.8, duration: 0.22, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: -1.8, y: -1, scaleX: 0.995, scaleY: 1.015, duration: 0.34, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'explaining':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 2, y: -5, scaleX: 1.03, scaleY: 1.03, rotation: 2.8, duration: 0.28, ease: 'power2.out' })
                        .to(this.figureEl, { x: -2, rotation: -2.6, y: -2, duration: 0.55, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'waiting':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -2, scaleX: 1.01, scaleY: 1.01, rotation: 1.8, duration: 0.36, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: -1.8, y: -5, duration: 1.8, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'success':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -16, scaleX: 1.07, scaleY: 1.09, rotation: -2, duration: 0.22, ease: 'back.out(2)' })
                        .to(this.figureEl, { y: -4, scaleX: 1.04, scaleY: 1.01, rotation: 2.5, duration: 0.18, ease: 'power2.in' })
                        .to(this.figureEl, { y: -10, scaleX: 1.03, scaleY: 1.05, rotation: 0, duration: 0.22, ease: 'back.out(1.6)' })
                        .to(this.figureEl, { y: -6, duration: 1.3, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'confused':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: -2, y: -2, scaleX: 1.0, scaleY: 1.0, rotation: -8.5, duration: 0.32, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: -5.5, y: -5, duration: 1.1, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'surprised':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -14, scaleX: 1.07, scaleY: 1.09, rotation: 0, duration: 0.16, ease: 'power3.out' })
                        .to(this.figureEl, { y: -4, scaleX: 1.02, scaleY: 1.02, duration: 0.28, ease: 'elastic.out(1, 0.5)' });
                    break;

                case 'empathetic':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: 1, scaleX: 0.99, scaleY: 0.985, rotation: -3.8, duration: 0.42, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: -1.8, y: -2, duration: 1.9, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'error':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: -4.5, rotation: -3.5, scaleX: 0.985, scaleY: 0.985, y: 1, duration: 0.08 })
                        .to(this.figureEl, { x: 4.5, rotation: 3.5, duration: 0.09 })
                        .to(this.figureEl, { x: -2.5, rotation: -2, duration: 0.08 })
                        .to(this.figureEl, { x: 0, rotation: 0, scaleX: 1, scaleY: 1, y: 0, duration: 0.28, ease: 'power2.out' });
                    break;

                case 'goodbye':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: -8, scaleX: 1.04, scaleY: 1.04, rotation: 5, duration: 0.18, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: -5, duration: 0.18, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 4, duration: 0.16, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 0, y: 0, scaleX: 0.94, scaleY: 0.94, duration: 0.24, ease: 'power2.in' });
                    break;

                case 'sleeping':
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: 3, scaleX: 0.985, scaleY: 0.975, rotation: -2.5, duration: 0.85, ease: 'power2.out' })
                        .to(this.figureEl, { y: 0, scaleY: 0.992, rotation: -1.5, duration: 3.1, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'idle':
                default:
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: 0, scaleX: 1, scaleY: 1, rotation: 0, duration: 0.36, ease: 'power2.out' })
                        .to(this.figureEl, {
                            y: -5.5,
                            scaleY: 1.018,
                            rotation: 1.15,
                            duration: 2.25,
                            repeat: -1,
                            yoyo: true,
                            ease: 'sine.inOut',
                        });
                    break;
            }
        }

        dispose() {
            this.disposed = true;
            this.active = false;
            this.detachAudioAnalyser();
            clearTimeout(this.mouthPulseTimer);
            this.pauseLoops();
            if (this._onVisibility) {
                document.removeEventListener('visibilitychange', this._onVisibility);
            }
            if (this._onPointerMove) {
                document.removeEventListener('pointermove', this._onPointerMove);
            }
            if (this._onPointerLeave) {
                document.documentElement.removeEventListener('mouseleave', this._onPointerLeave);
            }
        }
    }

    MascotAnimator.STATES = CANONICAL_STATES.slice();

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.MascotAnimator = MascotAnimator;
})(window, document);
