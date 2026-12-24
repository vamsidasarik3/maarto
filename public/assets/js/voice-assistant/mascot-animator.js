/**
 * Maarto 3D Mascot State Animator (GSAP + Lightweight CSS)
 *
 * Strictly driven by real AI assistant states:
 *   idle | starting | welcome | listening | thinking | speaking | error
 *
 * Smooth blending:
 *   - Never snaps transforms back to 0 between state changes.
 *   - Tweens smoothly from current pose to target pose using GSAP overwrite.
 *   - Layers subtle natural blinking & audio-amplitude speaking modulation.
 *   - Stops all tweens when minimized or when prefers-reduced-motion is enabled.
 */
(function (window) {
    'use strict';

    const VALID_STATES = ['idle', 'starting', 'welcome', 'listening', 'thinking', 'speaking', 'error'];

    class MascotAnimator {
        constructor(options = {}) {
            this.stageEl = options.stageEl || null;
            this.figureEl = options.figureEl || null;
            this.panelEl = options.panelEl || null;
            this.launcherEl = options.launcherEl || null;

            this.state = 'idle';
            this.active = false;
            this.timeline = null;
            this.blinkTimer = null;
            this.reducedMotion = Boolean(
                window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
            );
            this.hasGsap = typeof window.gsap !== 'undefined';
        }

        setActive(isOpen) {
            this.active = Boolean(isOpen);
            if (!this.active) {
                this.stopTweens();
                this.stopBlinkLoop();
                return;
            }
            this.applyStateAnimation(this.state);
            this.startBlinkLoop();
        }

        setState(rawState) {
            let next = String(rawState || 'idle').toLowerCase();
            if (next === 'happy') next = 'welcome';
            if (next === 'sad' || next === 'disconnected') next = 'error';
            if (next === 'connecting') next = 'starting';
            if (!VALID_STATES.includes(next)) next = 'idle';

            if (next === this.state && this.timeline) {
                return;
            }

            this.state = next;
            if (this.stageEl) this.stageEl.setAttribute('data-state', next);
            if (this.panelEl) this.panelEl.setAttribute('data-state', next);
            if (this.launcherEl) this.launcherEl.setAttribute('data-state', next);

            if (this.active) {
                this.applyStateAnimation(next);
            }
        }

        setMicLevel(rms) {
            if (!this.stageEl) return;
            const lvl = Math.min(1, Math.max(0, (Number(rms) || 0) * 9));
            this.stageEl.style.setProperty('--mv-mic-level', lvl.toFixed(3));
        }

        setVoiceLevel(rms) {
            if (!this.stageEl) return;
            const lvl = Math.min(1, Math.max(0, (Number(rms) || 0) * 9));
            this.stageEl.style.setProperty('--mv-voice-level', lvl.toFixed(3));
            // Subtle real-time speech bounce layered smoothly when speaking
            if (this.active && this.state === 'speaking' && this.hasGsap && this.figureEl && !this.reducedMotion) {
                const lift = -2 - (lvl * 4.5);
                const sy = 1 + (lvl * 0.045);
                window.gsap.to(this.figureEl, {
                    y: lift,
                    scaleY: sy,
                    duration: 0.09,
                    overwrite: 'auto',
                    ease: 'sine.out',
                });
            }
        }

        startBlinkLoop() {
            this.stopBlinkLoop();
            if (this.reducedMotion || !this.stageEl) return;
            const scheduleBlink = () => {
                const waitMs = 2800 + Math.floor(Math.random() * 2600);
                this.blinkTimer = setTimeout(() => {
                    if (this.active && this.stageEl && (this.state === 'idle' || this.state === 'listening')) {
                        this.stageEl.classList.add('is-blinking');
                        setTimeout(() => {
                            if (this.stageEl) this.stageEl.classList.remove('is-blinking');
                        }, 160);
                    }
                    if (this.active) scheduleBlink();
                }, waitMs);
            };
            scheduleBlink();
        }

        stopBlinkLoop() {
            if (this.blinkTimer) {
                clearTimeout(this.blinkTimer);
                this.blinkTimer = null;
            }
            if (this.stageEl) {
                this.stageEl.classList.remove('is-blinking');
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
            if (!this.hasGsap || !this.figureEl || this.reducedMotion) {
                return;
            }
            const g = window.gsap;

            switch (state) {
                case 'starting':
                case 'welcome':
                    // Quick friendly acknowledgement nod/wave blending smoothly into position
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, scale: 1.06, scaleX: 1.06, scaleY: 1.06, y: -7, rotation: -3, duration: 0.2, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: 3.5, duration: 0.16, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 0, scale: 1.02, scaleX: 1.02, scaleY: 1.02, y: -3, duration: 0.22, ease: 'power2.out' })
                        .to(this.figureEl, { y: -6, duration: 1.6, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'listening':
                    // Attentive forward lean + subtle head-nod breathing while mic is active
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, scale: 1.06, scaleX: 1.06, scaleY: 1.06, y: -3, rotation: -2.2, duration: 0.32, ease: 'power2.out' })
                        .to(this.figureEl, { y: -6, rotation: 1.2, duration: 1.05, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'thinking':
                    // Thoughtful head-tilt & gentle body sway while AI processes
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, scale: 1.01, scaleX: 1.01, scaleY: 1.01, y: -3, rotation: -5, duration: 0.35, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: 4.5, y: -5, duration: 0.8, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'speaking':
                    // Lively speaking head/body gestures synchronized with voice playback
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, scale: 1.03, scaleX: 1.02, scaleY: 1.04, y: -4, rotation: 1.8, duration: 0.22, ease: 'power2.out' })
                        .to(this.figureEl, { rotation: -1.8, scaleX: 0.99, scaleY: 1.01, y: -1, duration: 0.28, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'error':
                    // Gentle concerned head-shake then smooth return
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: -4, rotation: -3.5, scale: 0.99, scaleX: 0.99, scaleY: 0.99, y: 0, duration: 0.09 })
                        .to(this.figureEl, { x: 4, rotation: 3.5, duration: 0.1 })
                        .to(this.figureEl, { x: -2, rotation: -2, duration: 0.09 })
                        .to(this.figureEl, { x: 0, rotation: 0, scale: 1, scaleX: 1, scaleY: 1, y: 0, duration: 0.25, ease: 'power2.out' });
                    break;

                case 'idle':
                default:
                    // Smooth blend back to calm breathing & gentle head sway
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: 0, y: 0, scale: 1, scaleX: 1, scaleY: 1, rotation: 0, duration: 0.35, ease: 'power2.out' })
                        .to(this.figureEl, {
                            y: -5,
                            scaleY: 1.018,
                            rotation: 1.2,
                            duration: 2.1,
                            repeat: -1,
                            yoyo: true,
                            ease: 'sine.inOut',
                        });
                    break;
            }
        }

        dispose() {
            this.active = false;
            this.stopBlinkLoop();
            this.stopTweens();
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.MascotAnimator = MascotAnimator;
})(window);
