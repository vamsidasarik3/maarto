/**
 * Maarto 3D Mascot State Animator (GSAP + Lightweight CSS)
 *
 * Strictly driven by real AI assistant states:
 *   idle | welcome | listening | thinking | speaking | error
 *
 * Performance & safety:
 *   - Uses GSAP already bundled globally by Maarto (zero extra dependencies).
 *   - Kills/pauses all tweens immediately when the assistant panel is closed/minimized.
 *   - Respects prefers-reduced-motion.
 */
(function (window) {
    'use strict';

    const VALID_STATES = ['idle', 'welcome', 'listening', 'thinking', 'speaking', 'error'];

    class MascotAnimator {
        constructor(options = {}) {
            this.stageEl = options.stageEl || null;
            this.figureEl = options.figureEl || null;
            this.panelEl = options.panelEl || null;
            this.launcherEl = options.launcherEl || null;

            this.state = 'idle';
            this.active = false;
            this.timeline = null;
            this.reducedMotion = Boolean(
                window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
            );
            this.hasGsap = typeof window.gsap !== 'undefined';
        }

        setActive(isOpen) {
            this.active = Boolean(isOpen);
            if (!this.active) {
                this.stopTweens();
                return;
            }
            this.applyStateAnimation(this.state);
        }

        setState(rawState) {
            let next = String(rawState || 'idle').toLowerCase();
            if (next === 'happy') next = 'welcome';
            if (next === 'sad' || next === 'disconnected') next = 'error';
            if (next === 'connecting') next = 'thinking';
            if (!VALID_STATES.includes(next)) next = 'idle';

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
        }

        stopTweens() {
            if (this.timeline) {
                try { this.timeline.kill(); } catch (_) {}
                this.timeline = null;
            }
            if (this.hasGsap && this.figureEl) {
                window.gsap.killTweensOf(this.figureEl);
                window.gsap.set(this.figureEl, { clearProps: 'transform' });
            }
        }

        applyStateAnimation(state) {
            this.stopTweens();
            if (!this.hasGsap || !this.figureEl || this.reducedMotion) {
                return;
            }
            const g = window.gsap;

            switch (state) {
                case 'welcome':
                    // Playful waving bounce on open
                    this.timeline = g.timeline()
                        .fromTo(this.figureEl, { scale: 0.9, y: 8 }, { scale: 1.04, y: -4, duration: 0.34, ease: 'back.out(2)' })
                        .to(this.figureEl, { rotation: -4, duration: 0.16, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 4, duration: 0.18, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: -2, duration: 0.16, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 0, scale: 1, y: 0, duration: 0.25, ease: 'power2.out' })
                        .to(this.figureEl, { y: -5, duration: 1.9, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'listening':
                    // Lean slightly forward attentively while mic captures audio
                    this.timeline = g.timeline()
                        .to(this.figureEl, { scale: 1.06, y: -2, rotation: -2, duration: 0.28, ease: 'power2.out' })
                        .to(this.figureEl, { y: -5, scale: 1.08, duration: 0.9, repeat: -1, yoyo: true, ease: 'sine.inOut' });
                    break;

                case 'thinking':
                    // Gentle head-tilt sway while Gemini processes
                    this.timeline = g.timeline({ repeat: -1, yoyo: true })
                        .to(this.figureEl, { rotation: -4.5, y: -3, duration: 0.65, ease: 'sine.inOut' })
                        .to(this.figureEl, { rotation: 4.5, y: -1, duration: 0.7, ease: 'sine.inOut' });
                    break;

                case 'speaking':
                    // Subtle rhythmic talking bounce synchronized with active audio output
                    this.timeline = g.timeline({ repeat: -1, yoyo: true })
                        .to(this.figureEl, { scaleY: 1.045, scaleX: 0.98, y: -4, rotation: 1.5, duration: 0.24, ease: 'sine.inOut' })
                        .to(this.figureEl, { scaleY: 0.985, scaleX: 1.015, y: 0, rotation: -1.5, duration: 0.26, ease: 'sine.inOut' });
                    break;

                case 'error':
                    // Gentle concerned shake then settle
                    this.timeline = g.timeline()
                        .to(this.figureEl, { x: -5, rotation: -4, duration: 0.08 })
                        .to(this.figureEl, { x: 5, rotation: 4, duration: 0.09 })
                        .to(this.figureEl, { x: -3, rotation: -2, duration: 0.09 })
                        .to(this.figureEl, { x: 0, rotation: 0, y: 2, duration: 0.22, ease: 'power2.out' });
                    break;

                case 'idle':
                default:
                    // Calm breathing / gentle floating idle motion
                    this.timeline = g.to(this.figureEl, {
                        y: -5,
                        scaleY: 1.018,
                        duration: 2.1,
                        repeat: -1,
                        yoyo: true,
                        ease: 'sine.inOut',
                    });
                    break;
            }
        }

        animatePanelOpen(panelEl, launcherEl) {
            if (!this.hasGsap || this.reducedMotion || !panelEl) return;
            window.gsap.killTweensOf(panelEl);
            window.gsap.fromTo(
                panelEl,
                { opacity: 0, scale: 0.88, y: 20 },
                { opacity: 1, scale: 1, y: 0, duration: 0.3, ease: 'back.out(1.4)', clearProps: 'transform,opacity' }
            );
            if (launcherEl) {
                window.gsap.set(launcherEl, { clearProps: 'transform,opacity' });
            }
        }

        animatePanelClose(panelEl, onDone) {
            if (!this.hasGsap || this.reducedMotion || !panelEl) {
                if (typeof onDone === 'function') onDone();
                return;
            }
            window.gsap.killTweensOf(panelEl);
            window.gsap.to(panelEl, {
                opacity: 0,
                scale: 0.9,
                y: 16,
                duration: 0.2,
                ease: 'power2.in',
                onComplete: () => {
                    window.gsap.set(panelEl, { clearProps: 'transform,opacity' });
                    if (typeof onDone === 'function') onDone();
                },
            });
        }

        dispose() {
            this.active = false;
            this.stopTweens();
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.MascotAnimator = MascotAnimator;
})(window);
