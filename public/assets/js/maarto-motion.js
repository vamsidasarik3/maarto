/**
 * Maarto Global Motion Engine
 * - Single reusable IntersectionObserver for all global reveal classes
 * - Gentle hero entrance timeline (leaves existing hero content/styles intact)
 * - Form submit loading indicator with safe pageshow cleanup
 * - Full prefers-reduced-motion compliance
 */
(function () {
    if (window.__maartoMotionInit) {
        return;
    }
    window.__maartoMotionInit = true;

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 1. Optional GSAP Hero Entrance (only when GSAP is present and reduced-motion is off)
    if (!prefersReduced && typeof gsap !== 'undefined') {
        if (typeof ScrollTrigger !== 'undefined') {
            gsap.registerPlugin(ScrollTrigger);
        }

        const mm = gsap.matchMedia();
        mm.add('(prefers-reduced-motion: no-preference)', function () {
            const hero = document.querySelector('.gsap-hero');
            if (!hero) {
                return;
            }

            const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });
            const title = hero.querySelector('.gsap-hero-title');
            const subtitle = hero.querySelector('.gsap-hero-subtitle');
            const ctas = hero.querySelector('.gsap-hero-cta');

            if (title) {
                tl.from(title, { y: 24, opacity: 0, duration: 1.1, clearProps: 'transform,opacity' });
            }
            if (subtitle) {
                tl.from(subtitle, { y: 16, opacity: 0, duration: 0.9, clearProps: 'transform,opacity' }, '-=0.55');
            }
            if (ctas) {
                tl.from(ctas, { y: 14, opacity: 0, duration: 0.8, clearProps: 'transform,opacity' }, '-=0.45');
            }

            return function () {
                tl.kill();
            };
        });
    }

    // 2. Single Reusable IntersectionObserver for Global Scroll Animations
    const selector = [
        '.fade-up',
        '.fade-down',
        '.fade-left',
        '.fade-right',
        '.fade-in',
        '.scale-reveal',
        '.image-reveal',
        '.clip-reveal',
        '.clip-reveal-media',
        '.section-reveal',
        '.stagger-children',
        '.mt-rv',
        '.maarto-steps',
    ].join(',');

    const revealEls = Array.prototype.slice.call(document.querySelectorAll(selector));

    const markVisible = function (el) {
        el.classList.add('is-visible', 'mt-in');
    };

    const revealInViewport = function () {
        const thresholdY = (window.innerHeight || document.documentElement.clientHeight) + 100;
        revealEls.forEach(function (el) {
            if (el.classList.contains('is-visible')) {
                return;
            }
            const rect = el.getBoundingClientRect();
            if (rect.top <= thresholdY && rect.bottom >= -100) {
                markVisible(el);
            }
        });
    };

    if (!prefersReduced && revealEls.length > 0 && 'IntersectionObserver' in window) {
        // Assign stagger indices to .stagger-children direct children
        document.querySelectorAll('.stagger-children').forEach(function (group) {
            Array.prototype.forEach.call(group.children, function (child, idx) {
                if (!child.style.getPropertyValue('--mt-i')) {
                    child.style.setProperty('--mt-i', String(Math.min(idx, 10)));
                }
            });
        });

        document.documentElement.classList.add('mt-motion-ready');

        const io = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting || entry.boundingClientRect.top <= window.innerHeight + 100) {
                    markVisible(entry.target);
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.01, rootMargin: '120px 0px 120px 0px' });

        revealEls.forEach(function (el) {
            io.observe(el);
        });

        // Synchronous viewport pass + passive scroll fallback + safety sweep
        revealInViewport();
        window.addEventListener('scroll', revealInViewport, { passive: true });
        window.addEventListener('resize', revealInViewport, { passive: true });
        setTimeout(function () {
            revealEls.forEach(markVisible);
        }, 1600);
    }

    // 3. Blur-up decode handler & Desktop-only 3D Service Card Tilt + Cursor Glow
    document.querySelectorAll('img.maarto-blur-load').forEach(function (img) {
        if (img.complete) {
            img.classList.add('is-loaded');
        } else {
            img.addEventListener('load', function () {
                img.classList.add('is-loaded');
            }, { once: true });
        }
    });

    const disableTilt = prefersReduced || (window.matchMedia && window.matchMedia('(hover: none)').matches);
    if (!disableTilt) {
        document.querySelectorAll('.maarto-svc-card').forEach(function (card) {
            card.addEventListener('pointermove', function (e) {
                const r = card.getBoundingClientRect();
                const x = e.clientX - r.left;
                const y = e.clientY - r.top;
                card.style.setProperty('--x', x + 'px');
                card.style.setProperty('--y', y + 'px');
                card.style.transform = 'perspective(900px) translateY(-6px) rotateX(' + ((0.5 - y / r.height) * 5) + 'deg) rotateY(' + ((x / r.width - 0.5) * 5) + 'deg)';
            });
            card.addEventListener('pointerleave', function () {
                card.style.transform = '';
            });
        });
    }

    // 4. Subtle Form Submit Loading Feedback (resets cleanly on browser back/pageshow)
    const onFormSubmit = function (e) {
        const form = e.target;
        if (!form || form.method.toLowerCase() === 'get' || form.dataset.noLoading === '1') {
            return;
        }
        const btn = form.querySelector('button[type="submit"]:not([data-no-loading])');
        if (btn && !btn.classList.contains('is-loading')) {
            btn.classList.add('is-loading');
            btn.setAttribute('aria-busy', 'true');
        }
    };

    const onPageShow = function () {
        document.querySelectorAll('.is-loading[aria-busy="true"]').forEach(function (btn) {
            btn.classList.remove('is-loading');
            btn.removeAttribute('aria-busy');
        });
    };

    document.addEventListener('submit', onFormSubmit);
    window.addEventListener('pageshow', onPageShow);
    window.addEventListener('beforeunload', function () {
        document.removeEventListener('submit', onFormSubmit);
        window.removeEventListener('pageshow', onPageShow);
    });
})();
