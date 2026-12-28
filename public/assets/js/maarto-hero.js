/**
 * Maarto Homepage Hero — Video Controls + Animated Statistics Counter
 * Clean, lightweight vanilla JS (zero extra libraries).
 * Respects prefers-reduced-motion & admin autoplay settings.
 */
(function (window, document) {
    'use strict';

    function prefersReducedMotion() {
        return Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function formatTime(sec) {
        if (!Number.isFinite(sec) || sec < 0) return '0:00';
        const total = Math.floor(sec);
        const mins = Math.floor(total / 60);
        const rem = total % 60;
        return mins + ':' + (rem < 10 ? '0' : '') + rem;
    }

    function initHeroVideo() {
        const video = document.getElementById('mhvHeroVideo');
        if (!video) return;

        const card = video.closest('.mhv-video-card');
        const centerPlayBtn = document.getElementById('mhvCenterPlay');
        const playBtn = document.getElementById('mhvPlayToggle');
        const muteBtn = document.getElementById('mhvMuteToggle');
        const fullBtn = document.getElementById('mhvFullscreenToggle');
        const timeEl = document.getElementById('mhvTimeLabel');
        const seekEl = document.getElementById('mhvSeekBar');

        const wantAutoplay = video.dataset.autoplay !== '0';
        const wantMuted = video.dataset.muted !== '0';
        video.muted = wantMuted;
        video.playsInline = true;

        function setPlayIcons(isPlaying) {
            if (card) card.classList.toggle('is-paused', !isPlaying);
            if (playBtn) {
                playBtn.setAttribute('aria-label', isPlaying ? 'Pause video' : 'Play video');
                playBtn.setAttribute('title', isPlaying ? 'Pause' : 'Play');
                playBtn.innerHTML = isPlaying
                    ? '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>'
                    : '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 4l15 8-15 8V4z"/></svg>';
            }
        }

        function setMuteIcon() {
            if (!muteBtn) return;
            const muted = video.muted || video.volume === 0;
            muteBtn.setAttribute('aria-label', muted ? 'Unmute video' : 'Mute video');
            muteBtn.setAttribute('title', muted ? 'Unmute' : 'Mute');
            muteBtn.innerHTML = muted
                ? '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11 5L6 9H2v6h4l5 4V5zm9.59 4.59L19.17 8.17 16.59 10.76 14 8.17l-1.41 1.41L15.17 12l-2.58 2.59L14 16l2.59-2.59L19.17 16l1.42-1.41L18 12l2.59-2.41z"/></svg>'
                : '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M11 5L6 9H2v6h4l5 4V5zm4.54 3.46a5 5 0 0 1 0 7.07l-1.41-1.41a3 3 0 0 0 0-4.24l1.41-1.42zm2.83-2.83a9 9 0 0 1 0 12.73l-1.41-1.41a7 7 0 0 0 0-9.9l1.41-1.42z"/></svg>';
        }

        function updateProgress() {
            const cur = video.currentTime || 0;
            const dur = video.duration || 0;
            if (timeEl) {
                timeEl.textContent = formatTime(cur) + ' / ' + formatTime(dur);
            }
            if (seekEl) {
                const pct = dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0;
                seekEl.value = pct.toFixed(2);
                seekEl.style.setProperty('--mhv-progress', pct.toFixed(2) + '%');
            }
        }

        function togglePlay() {
            if (video.paused || video.ended) {
                video.play().catch(() => setPlayIcons(false));
            } else {
                video.pause();
            }
        }

        setPlayIcons(false);
        setMuteIcon();
        updateProgress();

        if (!prefersReducedMotion() && wantAutoplay) {
            const p = video.play();
            if (p && typeof p.then === 'function') {
                p.then(() => setPlayIcons(true)).catch(() => setPlayIcons(false));
            }
        }

        video.addEventListener('loadedmetadata', updateProgress);
        video.addEventListener('durationchange', updateProgress);
        video.addEventListener('timeupdate', updateProgress);
        video.addEventListener('play', () => setPlayIcons(true));
        video.addEventListener('pause', () => setPlayIcons(false));
        video.addEventListener('ended', () => {
            if (!video.loop) setPlayIcons(false);
            updateProgress();
        });
        video.addEventListener('volumechange', setMuteIcon);
        video.addEventListener('click', togglePlay);

        if (centerPlayBtn) centerPlayBtn.addEventListener('click', togglePlay);
        if (playBtn) playBtn.addEventListener('click', togglePlay);

        if (muteBtn) {
            muteBtn.addEventListener('click', () => {
                video.muted = !video.muted;
                setMuteIcon();
                if (!video.muted && video.paused) {
                    video.play().catch(() => {});
                }
            });
        }

        if (seekEl) {
            seekEl.addEventListener('input', () => {
                const dur = video.duration || 0;
                const pct = parseFloat(seekEl.value) || 0;
                seekEl.style.setProperty('--mhv-progress', pct + '%');
                if (dur > 0) {
                    video.currentTime = (pct / 100) * dur;
                }
            });
        }

        if (fullBtn && card) {
            fullBtn.addEventListener('click', () => {
                if (document.fullscreenElement) {
                    document.exitFullscreen?.();
                } else if (card.requestFullscreen) {
                    card.requestFullscreen().catch(() => {});
                } else if (video.webkitEnterFullscreen) {
                    video.webkitEnterFullscreen();
                }
            });
        }
    }

    function initStatsCounters() {
        const strip = document.getElementById('mhvStatsStrip');
        if (!strip) return;

        const counters = Array.from(strip.querySelectorAll('[data-stat-counter]'));
        if (!counters.length) return;

        const setFinal = (el) => {
            el.textContent = el.dataset.display || ((el.dataset.prefix || '') + el.dataset.target + (el.dataset.suffix || ''));
        };

        if (prefersReducedMotion() || typeof window.IntersectionObserver === 'undefined') {
            counters.forEach(setFinal);
            return;
        }

        let animated = false;
        const duration = 1700; // ~1.7s smooth ease-out

        function runAnimation() {
            if (animated) return;
            animated = true;
            const start = performance.now();

            function easeOutCubic(t) {
                return 1 - Math.pow(1 - t, 3);
            }

            function tick(now) {
                const progress = Math.min(1, (now - start) / duration);
                const eased = easeOutCubic(progress);

                counters.forEach((el) => {
                    const target = parseFloat(el.dataset.target || '0');
                    const prefix = el.dataset.prefix || '';
                    const suffix = el.dataset.suffix || '';
                    const isDecimal = !Number.isInteger(target);

                    if (progress >= 1) {
                        setFinal(el);
                    } else {
                        const val = target * eased;
                        const formatted = isDecimal
                            ? val.toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 })
                            : Math.round(val).toLocaleString();
                        el.textContent = prefix + formatted + suffix;
                    }
                });

                if (progress < 1) {
                    requestAnimationFrame(tick);
                }
            }

            requestAnimationFrame(tick);
        }

        const observer = new window.IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    runAnimation();
                    observer.disconnect();
                }
            },
            { threshold: 0.2 }
        );

        observer.observe(strip);
    }

    function boot() {
        initHeroVideo();
        initStatsCounters();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
