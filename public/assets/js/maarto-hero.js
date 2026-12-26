/**
 * Maarto Homepage Hero — Orchestrated Flagship Video + Focus/Defocus Gallery
 *
 * Motion Choreography (GSAP):
 *  - Single clean page-load reveal: frosted bezel lifts smoothly, video & gallery
 *    unveil cleanly with zero permanent blur or clipping, then temporary styles clear.
 *  - Synced gallery progress bars (scaleX 0 -> 1) matching admin interval_ms.
 *  - Pause/Play video & gallery controls (WCAG 2.2.2 compliant) + Prev/Next arrows.
 *  - Subtle fine-pointer desktop bezel perspective tilt (gsap.quickTo, zero touch tilt).
 *  - Gentle ScrollTrigger departure parallax when scrolling past the hero.
 *  - Strict prefers-reduced-motion & visibilitychange pause/resume compliance.
 */
(function (window, document) {
    'use strict';

    function prefersReducedMotion() {
        return Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function initHeroEntrance(shell, videoCard, galleryCard) {
        if (!shell || prefersReducedMotion() || typeof window.gsap === 'undefined') {
            return;
        }
        const g = window.gsap;
        const tl = g.timeline({
            defaults: { ease: 'power3.out', overwrite: 'auto' },
            onComplete: () => {
                // Clean up temporary GPU/clip properties once settled
                if (videoCard) g.set(videoCard, { clearProps: 'clipPath,transform' });
                if (galleryCard) g.set(galleryCard, { clearProps: 'clipPath,filter,transform' });
            },
        });

        tl.fromTo(
            shell,
            { y: 18, scale: 0.985, opacity: 0.01 },
            { y: 0, scale: 1, opacity: 1, duration: 0.72 }
        );

        if (videoCard) {
            tl.fromTo(
                videoCard,
                { clipPath: 'inset(0% 0% 6% 0% round 20px 8px 8px 20px)' },
                { clipPath: 'inset(0% 0% 0% 0% round 20px 8px 8px 20px)', duration: 0.68 },
                0.08
            );
        }

        if (galleryCard) {
            tl.fromTo(
                galleryCard,
                { opacity: 0.6, scale: 1.03, filter: 'blur(6px)' },
                { opacity: 1, scale: 1, filter: 'blur(0px)', duration: 0.75 },
                0.16
            );
        }
    }

    function initSubtlePointerTilt(shell) {
        const isFine = Boolean(window.matchMedia && window.matchMedia('(pointer: fine)').matches);
        if (!shell || !isFine || prefersReducedMotion() || typeof window.gsap === 'undefined') {
            return;
        }
        const g = window.gsap;
        const rotX = g.quickTo(shell, 'rotationX', { duration: 0.55, ease: 'power3.out' });
        const rotY = g.quickTo(shell, 'rotationY', { duration: 0.55, ease: 'power3.out' });

        shell.addEventListener('pointermove', (e) => {
            const rect = shell.getBoundingClientRect();
            const nx = (e.clientX - (rect.left + rect.width / 2)) / (rect.width / 2);
            const ny = (e.clientY - (rect.top + rect.height / 2)) / (rect.height / 2);
            rotY(nx * 1.15);
            rotX(-ny * 0.95);
        }, { passive: true });

        shell.addEventListener('pointerleave', () => {
            rotX(0);
            rotY(0);
        });
    }

    function initHeroScrollParallax(shell) {
        if (!shell || prefersReducedMotion() || typeof window.gsap === 'undefined' || typeof window.ScrollTrigger === 'undefined') {
            return;
        }
        const hero = shell.closest('.mhv-hero-section');
        if (!hero) return;
        window.gsap.to(shell, {
            y: 28,
            ease: 'none',
            scrollTrigger: {
                trigger: hero,
                start: 'top top',
                end: 'bottom top',
                scrub: 0.65,
            },
        });
    }

    function initHeroVideo() {
        const video = document.getElementById('mhvHeroVideo');
        const videoCard = video ? video.closest('.mhv-video-card') : null;
        const muteBtn = document.getElementById('mhvMuteToggle');
        const playBtn = document.getElementById('mhvPlayToggle');
        if (!video) return;

        const wantAutoplay = video.dataset.autoplay !== '0';
        const wantMuted = video.dataset.muted !== '0';
        video.muted = wantMuted;
        video.playsInline = true;

        const syncPlayUi = (isPlaying) => {
            if (videoCard) videoCard.classList.toggle('is-paused', !isPlaying);
            if (playBtn) {
                const icon = playBtn.querySelector('i');
                if (icon) icon.className = isPlaying ? 'fa-solid fa-pause' : 'fa-solid fa-play';
                playBtn.setAttribute('aria-label', isPlaying ? 'Pause video' : 'Play video');
                playBtn.setAttribute('title', isPlaying ? 'Pause' : 'Play');
            }
        };

        if (!prefersReducedMotion() && wantAutoplay) {
            const p = video.play();
            if (p && typeof p.then === 'function') {
                p.then(() => syncPlayUi(true)).catch(() => syncPlayUi(false));
            }
        } else {
            syncPlayUi(false);
        }

        video.addEventListener('play', () => syncPlayUi(true));
        video.addEventListener('pause', () => syncPlayUi(false));

        if (playBtn) {
            playBtn.addEventListener('click', () => {
                if (video.paused) {
                    video.play().catch(() => {});
                } else {
                    video.pause();
                }
            });
        }

        if (muteBtn) {
            muteBtn.addEventListener('click', () => {
                video.muted = !video.muted;
                const icon = muteBtn.querySelector('i');
                if (icon) icon.className = video.muted ? 'fa-solid fa-volume-xmark' : 'fa-solid fa-volume-high';
                muteBtn.setAttribute('aria-label', video.muted ? 'Unmute video' : 'Mute video');
                muteBtn.setAttribute('title', video.muted ? 'Unmute' : 'Mute');
                if (!video.muted && video.paused) {
                    video.play().catch(() => {});
                }
            });
        }
    }

    function initHeroGallery() {
        const gallery = document.getElementById('mhvGallery');
        if (!gallery) return;

        const slides = Array.from(gallery.querySelectorAll('.mhv-slide'));
        const dots = Array.from(gallery.querySelectorAll('.mhv-gallery-dot'));
        const prevBtn = gallery.querySelector('[data-mhv-prev]');
        const nextBtn = gallery.querySelector('[data-mhv-next]');
        if (slides.length <= 1) return;

        const slideDurationMs = Math.max(2000, parseInt(gallery.dataset.intervalMs || '4600', 10));
        const transitionSec = Math.max(0.3, Math.min(2.5, parseInt(gallery.dataset.transitionMs || '1050', 10) / 1000));
        const style = String(gallery.dataset.style || 'focus_blur');

        const reduced = prefersReducedMotion();
        const hasGsap = typeof window.gsap !== 'undefined';

        let currentIndex = 0;
        let hovered = false;
        let hidden = Boolean(document.hidden);
        let activeZoomTween = null;
        let activeProgressTween = null;
        let fallbackTimer = null;

        function animateProgress(index) {
            dots.forEach((dot, i) => {
                const fill = dot.querySelector('.mhv-gallery-dot-fill');
                const active = i === index;
                dot.classList.toggle('is-active', active);
                dot.classList.toggle('is-complete', i < index);
                dot.setAttribute('aria-current', active ? 'true' : 'false');
                if (fill && hasGsap) {
                    window.gsap.killTweensOf(fill);
                    window.gsap.set(fill, { scaleX: i < index ? 1 : 0 });
                }
            });

            if (activeProgressTween) {
                try { activeProgressTween.kill(); } catch (_) {}
                activeProgressTween = null;
            }
            clearTimeout(fallbackTimer);

            if (reduced || hovered || hidden) return;

            const activeFill = dots[index] ? dots[index].querySelector('.mhv-gallery-dot-fill') : null;
            if (activeFill && hasGsap) {
                activeProgressTween = window.gsap.fromTo(
                    activeFill,
                    { scaleX: 0 },
                    {
                        scaleX: 1,
                        duration: slideDurationMs / 1000,
                        ease: 'none',
                        onComplete: () => goToSlide(currentIndex + 1),
                    }
                );
            } else {
                fallbackTimer = setTimeout(() => goToSlide(currentIndex + 1), slideDurationMs);
            }
        }

        function startAmbientZoom(slideEl) {
            if (reduced || !hasGsap) return;
            const img = slideEl.querySelector('.mhv-slide-img');
            if (!img) return;
            if (activeZoomTween) {
                try { activeZoomTween.kill(); } catch (_) {}
            }
            activeZoomTween = window.gsap.fromTo(
                img,
                { scale: 1.0, y: 0 },
                { scale: 1.075, y: -8, duration: slideDurationMs / 1000 + 0.8, ease: 'none', overwrite: 'auto' }
            );
        }

        function goToSlide(nextIndex) {
            const target = (nextIndex + slides.length) % slides.length;
            if (target === currentIndex) {
                animateProgress(currentIndex);
                return;
            }

            const prevSlide = slides[currentIndex];
            const nextSlide = slides[target];
            currentIndex = target;

            if (reduced || !hasGsap) {
                prevSlide.classList.remove('is-active');
                nextSlide.classList.add('is-active');
                animateProgress(currentIndex);
                return;
            }

            const g = window.gsap;
            prevSlide.style.zIndex = '1';
            nextSlide.style.zIndex = '2';
            nextSlide.style.visibility = 'visible';
            nextSlide.classList.add('is-active');

            if (style === 'slide_fade') {
                g.fromTo(nextSlide, { opacity: 0, x: 34, scale: 1, filter: 'none' }, { opacity: 1, x: 0, duration: transitionSec, ease: 'power2.out', overwrite: 'auto' });
                g.to(prevSlide, {
                    opacity: 0,
                    x: -26,
                    duration: transitionSec * 0.9,
                    ease: 'power2.inOut',
                    overwrite: 'auto',
                    onComplete: () => { prevSlide.classList.remove('is-active'); prevSlide.style.visibility = 'hidden'; prevSlide.style.transform = ''; },
                });
            } else if (style === 'fade_zoom') {
                g.fromTo(nextSlide, { opacity: 0, scale: 1.08, x: 0, filter: 'none' }, { opacity: 1, scale: 1, duration: transitionSec, ease: 'power2.out', overwrite: 'auto' });
                g.to(prevSlide, {
                    opacity: 0,
                    scale: 0.96,
                    duration: transitionSec * 0.9,
                    ease: 'power2.inOut',
                    overwrite: 'auto',
                    onComplete: () => { prevSlide.classList.remove('is-active'); prevSlide.style.visibility = 'hidden'; },
                });
            } else {
                // Default: smooth focus / defocus blur
                g.fromTo(nextSlide, { opacity: 0, scale: 1.06, x: 0, filter: 'blur(9px)' }, { opacity: 1, scale: 1, filter: 'blur(0px)', duration: transitionSec, ease: 'power2.out', overwrite: 'auto' });
                g.to(prevSlide, {
                    opacity: 0,
                    scale: 1.09,
                    filter: 'blur(8px)',
                    duration: transitionSec * 0.92,
                    ease: 'power2.inOut',
                    overwrite: 'auto',
                    onComplete: () => { prevSlide.classList.remove('is-active'); prevSlide.style.visibility = 'hidden'; },
                });
            }

            startAmbientZoom(nextSlide);
            animateProgress(currentIndex);
        }

        slides.forEach((s, i) => {
            if (i === 0) {
                s.classList.add('is-active');
                s.style.opacity = '1';
                s.style.visibility = 'visible';
                s.style.filter = 'blur(0px)';
            } else {
                s.classList.remove('is-active');
                s.style.opacity = '0';
                s.style.visibility = 'hidden';
            }
        });
        startAmbientZoom(slides[0]);
        animateProgress(0);

        dots.forEach((dot, i) => {
            dot.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                goToSlide(i);
            });
        });

        if (prevBtn) {
            prevBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                goToSlide(currentIndex - 1);
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                goToSlide(currentIndex + 1);
            });
        }

        gallery.addEventListener('mouseenter', () => {
            hovered = true;
            if (activeProgressTween) activeProgressTween.pause();
            if (activeZoomTween) activeZoomTween.pause();
            clearTimeout(fallbackTimer);
        });
        gallery.addEventListener('mouseleave', () => {
            hovered = false;
            if (activeProgressTween) activeProgressTween.resume();
            else animateProgress(currentIndex);
            if (activeZoomTween) activeZoomTween.resume();
        });

        document.addEventListener('visibilitychange', () => {
            hidden = Boolean(document.hidden);
            if (hidden) {
                if (activeProgressTween) activeProgressTween.pause();
                if (activeZoomTween) activeZoomTween.pause();
                clearTimeout(fallbackTimer);
            } else {
                if (activeProgressTween) activeProgressTween.resume();
                else animateProgress(currentIndex);
                if (activeZoomTween) activeZoomTween.resume();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const shell = document.getElementById('mhvShell');
        const videoCard = document.querySelector('.mhv-video-card');
        const galleryCard = document.getElementById('mhvGallery');

        initHeroEntrance(shell, videoCard, galleryCard);
        initSubtlePointerTilt(shell);
        initHeroScrollParallax(shell);
        initHeroVideo();
        initHeroGallery();
    });
})(window, document);
