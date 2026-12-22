/**
 * Maarto Global Motion Engine — Section-Specific GSAP ScrollTrigger Architecture
 *
 * Distinct motion language per section (zero repetitive fade-ups):
 *  - Global Ribbon:       Scrubbed green-to-orange scroll progress bar
 *  - Hero:                Staggered nav, SVG stroke draw, split-text mask, layered parallax & float
 *  - Categories:          Bottom curtain-wipe stage mask + pop-up cutout & expanding pastel halo
 *  - Offers:              Alternating horizontal X-axis ribbon slides
 *  - Popular Services:    Scrubbed mint background wash + horizontal shutter photo mask + inner parallax + quickTo tilt
 *  - Events:              Scrubbed warm festive wash + fan-out spatial aperture + vertical photo parallax
 *  - Products:            Diagonal retail shelf slide with perspective settle + top-down photo wipe
 *  - How Booking Works:   Scrubbed journey progress line + milestone activation rings + background arc drift
 *  - Customer Reviews:    Horizontal deck-fan spread + sequential star ignition + interactive carousel
 *  - Final CTA:           Iris inset expand + scrubbed converging ambient orbs
 *
 * Full prefers-reduced-motion, responsive breakpoints & cleanup via gsap.matchMedia().
 */
(function () {
    if (window.__maartoMotionInit) {
        return;
    }
    window.__maartoMotionInit = true;

    const prefersReduced = Boolean(
        window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches
    );
    const hasGsap = typeof gsap !== 'undefined';
    const hasScrollTrigger = typeof ScrollTrigger !== 'undefined';
    if (hasGsap && hasScrollTrigger) {
        gsap.registerPlugin(ScrollTrigger);
    }

    /**
     * Accessible word-mask splitter preserving full screen-reader text via aria-label.
     */
    function splitHeadlineWords(el) {
        if (!el || el.dataset.mtSplitDone === '1') {
            return { words: el ? el.querySelectorAll('.mt-split-word') : [], revert: function () {} };
        }
        const originalText = (el.textContent || '').replace(/\s+/g, ' ').trim();
        if (!originalText) {
            return { words: [], revert: function () {} };
        }
        const originalAria = el.getAttribute('aria-label');
        el.dataset.mtSplitDone = '1';
        el.setAttribute('aria-label', originalText);

        const frag = document.createDocumentFragment();
        originalText.split(' ').forEach(function (word, idx, arr) {
            const mask = document.createElement('span');
            mask.className = 'mt-split-mask';
            mask.setAttribute('aria-hidden', 'true');
            const inner = document.createElement('span');
            inner.className = 'mt-split-word';
            inner.textContent = word;
            mask.appendChild(inner);
            frag.appendChild(mask);
            if (idx < arr.length - 1) {
                frag.appendChild(document.createTextNode(' '));
            }
        });

        el.textContent = '';
        el.appendChild(frag);

        return {
            words: el.querySelectorAll('.mt-split-word'),
            revert: function () {
                el.textContent = originalText;
                delete el.dataset.mtSplitDone;
                if (originalAria === null) {
                    el.removeAttribute('aria-label');
                } else {
                    el.setAttribute('aria-label', originalAria);
                }
            },
        };
    }

    /**
     * Global top scroll progress indicator tied directly to document scroll.
     */
    function initScrollProgress() {
        const bar = document.querySelector('.gsap-scroll-progress');
        if (!bar || !hasGsap || !hasScrollTrigger) {
            return null;
        }
        return gsap.fromTo(
            bar,
            { scaleX: 0 },
            {
                scaleX: 1,
                ease: 'none',
                scrollTrigger: {
                    trigger: document.body,
                    start: 'top top',
                    end: 'bottom bottom',
                    scrub: 0.15,
                },
            }
        );
    }

    /**
     * Restrained, axis-clean section heading reveal (works identically for left & centered headers).
     */
    function animateSectionHeadings() {
        if (!hasGsap || !hasScrollTrigger) {
            return [];
        }
        return gsap.utils.toArray('.gsap-section-head').map(function (head) {
            const eyebrow = head.querySelector('.maarto-section-eyebrow');
            const title = head.querySelector('.maarto-section-title');
            const sub = head.querySelector('.maarto-section-subtitle');
            const action = head.querySelector('a, .maarto-carousel-controls');

            const tl = gsap.timeline({
                scrollTrigger: { trigger: head, start: 'top 88%', once: true },
                defaults: { ease: 'power3.out' },
            });

            if (eyebrow) {
                tl.from(
                    eyebrow,
                    { clipPath: 'inset(0 100% 0 0)', autoAlpha: 0, duration: 0.44, clearProps: 'clipPath,opacity,visibility' },
                    0
                );
            }
            if (title) {
                tl.from(
                    title,
                    { y: 14, autoAlpha: 0, duration: 0.52, clearProps: 'transform,opacity,visibility' },
                    0.06
                );
            }
            if (sub) {
                tl.from(
                    sub,
                    { y: 10, autoAlpha: 0, duration: 0.48, clearProps: 'transform,opacity,visibility' },
                    0.12
                );
            }
            if (action) {
                tl.from(
                    action,
                    { autoAlpha: 0, duration: 0.42, clearProps: 'opacity,visibility' },
                    0.16
                );
            }
            return tl;
        });
    }

    /**
     * Coordinated hero entrance + layered ambient float + scrubbed parallax departure.
     */
    function animateHero(isDesktop, isTablet) {
        const hero = document.querySelector('.gsap-hero');
        if (!hero) {
            return function () {};
        }
        const cleanups = [];
        const nav = document.querySelector('.maarto-navbar');
        const navItems = nav
            ? nav.querySelectorAll('.maarto-brand-link, .maarto-nav-link, .maarto-header-search-form, .maarto-nav-location, .maarto-nav-btn-outline, .btn-maarto-primary')
            : [];
        const title = hero.querySelector('.gsap-hero-title');
        const subtitle = hero.querySelector('.gsap-hero-subtitle');
        const ctas = hero.querySelectorAll('.gsap-hero-cta');
        const media = hero.querySelector('.gsap-hero-media');
        const mediaImg = hero.querySelector('.gsap-hero-img');
        const backdrop = hero.querySelector('.gsap-hero-backdrop');
        const chips = hero.querySelectorAll('.gsap-hero-chip');
        const scrollCue = hero.querySelector('.gsap-hero-scroll');
        const parallaxStage = hero.querySelector('.gsap-hero-parallax');
        const svgPaths = hero.querySelectorAll('.gsap-svg-path');
        const svgDots = hero.querySelectorAll('.gsap-svg-dot');
        const blobs = hero.querySelectorAll('.gsap-hero-blob');

        const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });

        // Calm unified header bar entrance (avoids scattered jitter across 10+ top-bar links)
        if (nav) {
            tl.from(nav, { y: -10, autoAlpha: 0, duration: 0.45, clearProps: 'transform,opacity,visibility' }, 0);
        }

        if (svgPaths.length) {
            svgPaths.forEach(function (path) {
                try {
                    const len = path.getTotalLength();
                    gsap.set(path, { strokeDasharray: len, strokeDashoffset: len });
                    tl.to(path, { strokeDashoffset: 0, duration: 1.15, ease: 'power2.out' }, 0.08);
                } catch (err) {
                    // Safe fallback
                }
            });
        }
        if (svgDots.length) {
            tl.from(svgDots, { scale: 0, autoAlpha: 0, duration: 0.5, stagger: 0.08, ease: 'back.out(1.25)' }, 0.4);
        }

        if (title) {
            const split = splitHeadlineWords(title);
            cleanups.push(split.revert);
            if (split.words.length) {
                tl.from(
                    split.words,
                    { yPercent: 108, duration: 0.72, stagger: 0.045, ease: 'power3.out', clearProps: 'transform' },
                    0.04
                );
            }
        }

        if (subtitle) {
            tl.from(subtitle, { y: 14, autoAlpha: 0, duration: 0.58, clearProps: 'transform,opacity,visibility' }, 0.22);
        }
        if (ctas.length) {
            tl.from(ctas, { y: 12, autoAlpha: 0, duration: 0.56, stagger: 0.08, clearProps: 'transform,opacity,visibility' }, 0.32);
        }
        if (scrollCue) {
            tl.from(scrollCue, { autoAlpha: 0, duration: 0.5, clearProps: 'opacity,visibility' }, 0.65);
        }

        const floatTweens = [];
        if (backdrop) {
            tl.from(
                backdrop,
                { x: isDesktop ? -22 : 0, scale: 0.95, autoAlpha: 0, duration: 0.82, clearProps: 'opacity,visibility' },
                0.12
            );
        }

        if (media) {
            tl.from(
                media,
                {
                    x: isDesktop ? 42 : 0,
                    y: isDesktop ? 28 : 24,
                    scale: 0.94,
                    autoAlpha: 0,
                    duration: 0.9,
                    onComplete: function () {
                        gsap.set(media, { clearProps: 'opacity,visibility' });
                        if (isDesktop) {
                            floatTweens.push(
                                gsap.to(media, { y: -6, duration: 4.2, ease: 'sine.inOut', repeat: -1, yoyo: true })
                            );
                        }
                    },
                },
                0.12
            );
        }

        if (mediaImg) {
            tl.from(mediaImg, { scale: 1.09, duration: 1.05, clearProps: 'transform' }, 0.12);
        }

        // Keep floating chips grounded after entrance (no competing opposing bobbing loops)
        if (chips.length) {
            tl.from(
                chips,
                {
                    y: 16,
                    scale: 0.92,
                    autoAlpha: 0,
                    duration: 0.56,
                    stagger: 0.1,
                    ease: 'power3.out',
                    clearProps: 'transform,opacity,visibility',
                },
                0.52
            );
        }

        // Multi-speed hero scroll departure parallax (blobs keep pure CSS drift — zero transform conflict!)
        const scrollTweens = [];
        if (hasScrollTrigger && (isDesktop || isTablet)) {
            const factor = isDesktop ? 1 : 0.45;
            if (parallaxStage) {
                scrollTweens.push(
                    gsap.to(parallaxStage, {
                        y: -44 * factor,
                        ease: 'none',
                        scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: 0.7 },
                    })
                );
            }
            if (backdrop) {
                scrollTweens.push(
                    gsap.to(backdrop, {
                        y: 24 * factor,
                        ease: 'none',
                        scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: 0.7 },
                    })
                );
            }
        }

        return function () {
            cleanups.forEach(function (fn) { fn(); });
        };
    }

    /**
     * Section 2 — Categories: Curtain-wipe stage reveal + pop-up cutout + expanding pastel halo.
     */
    function animateCategories(isDesktop) {
        const grid = document.querySelector('.maarto-cat-grid');
        if (!grid || !hasGsap || !hasScrollTrigger) {
            return null;
        }
        const items = gsap.utils.toArray('.gsap-cat-item');
        const stages = grid.querySelectorAll('.maarto-cat-stage');
        const circles = grid.querySelectorAll('.maarto-cat-circle');
        const cutouts = grid.querySelectorAll('.maarto-cat-cutout');
        const labels = grid.querySelectorAll('.maarto-cat-label');

        const tl = gsap.timeline({
            scrollTrigger: { trigger: grid, start: 'top 84%', once: true },
        });

        tl.from(
            items,
            {
                autoAlpha: 0,
                duration: 0.45,
                stagger: { each: 0.065, from: isDesktop ? 'center' : 'start' },
                ease: 'power2.out',
                clearProps: 'opacity,visibility',
            },
            0
        );
        if (stages.length) {
            tl.from(
                stages,
                {
                    clipPath: 'inset(100% 0% 0% 0% round 14px)',
                    duration: 0.68,
                    stagger: { each: 0.065, from: isDesktop ? 'center' : 'start' },
                    ease: 'power3.inOut',
                    clearProps: 'clipPath',
                },
                0.02
            );
        }
        if (circles.length) {
            tl.from(
                circles,
                {
                    scale: 0.35,
                    duration: 0.62,
                    stagger: { each: 0.065, from: isDesktop ? 'center' : 'start' },
                    ease: 'back.out(1.6)',
                    clearProps: 'transform',
                },
                0.14
            );
        }
        if (cutouts.length) {
            tl.from(
                cutouts,
                {
                    y: 34,
                    scale: 0.9,
                    duration: 0.72,
                    stagger: { each: 0.065, from: isDesktop ? 'center' : 'start' },
                    ease: 'back.out(1.35)',
                    clearProps: 'transform',
                },
                0.2
            );
        }
        if (labels.length) {
            tl.from(
                labels,
                {
                    x: -10,
                    autoAlpha: 0,
                    duration: 0.45,
                    stagger: { each: 0.055, from: isDesktop ? 'center' : 'start' },
                    ease: 'power2.out',
                    clearProps: 'transform,opacity,visibility',
                },
                0.28
            );
        }
        return tl;
    }

    /**
     * Section 3 — Offers: Alternating horizontal X-axis ribbon slide.
     */
    function animateOffers(isDesktop) {
        const items = gsap.utils.toArray('.gsap-offer-item');
        if (!items.length || !hasGsap || !hasScrollTrigger) {
            return null;
        }
        const offset = isDesktop ? 38 : 20;
        return gsap.from(items, {
            x: function (i) { return i % 2 === 0 ? -offset : offset; },
            skewX: function (i) { return isDesktop ? (i % 2 === 0 ? -3 : 3) : 0; },
            autoAlpha: 0,
            duration: 0.72,
            stagger: 0.12,
            ease: 'power3.out',
            clearProps: 'transform,opacity,visibility',
            scrollTrigger: { trigger: '#offers', start: 'top 86%', once: true },
        });
    }

    /**
     * Section 4 — Popular Services: Scrubbed mint wash + horizontal shutter mask + photo parallax.
     */
    function animateServices(isDesktop, isTablet) {
        const section = document.querySelector('#popular-services');
        if (!section || !hasGsap || !hasScrollTrigger) {
            return [];
        }
        const anims = [];

        const wash = section.querySelector('.gsap-bg-wash');
        if (wash && (isDesktop || isTablet)) {
            anims.push(
                gsap.to(wash, {
                    opacity: 1,
                    ease: 'none',
                    scrollTrigger: { trigger: section, start: 'top 85%', end: 'top 25%', scrub: 0.5 },
                })
            );
        }

        const cards = gsap.utils.toArray('.gsap-svc-item');
        if (cards.length) {
            ScrollTrigger.batch(cards, {
                start: 'top 86%',
                once: true,
                interval: 0.1,
                onEnter: function (batch) {
                    const tl = gsap.timeline({ defaults: { ease: 'power3.out' } });
                    tl.fromTo(
                        batch,
                        { autoAlpha: 0 },
                        { autoAlpha: 1, duration: 0.45, stagger: 0.1, clearProps: 'opacity,visibility' },
                        0
                    );
                    const wraps = batch.map(function (c) { return c.querySelector('.maarto-svc-media-wrap'); }).filter(Boolean);
                    if (wraps.length) {
                        tl.fromTo(
                            wraps,
                            { clipPath: 'inset(0% 100% 0% 0% round 18px)' },
                            {
                                clipPath: 'inset(0% 0% 0% 0% round 18px)',
                                duration: 0.78,
                                stagger: 0.1,
                                ease: 'power3.inOut',
                                clearProps: 'clipPath',
                            },
                            0
                        );
                    }
                    const bodies = batch.map(function (c) { return c.querySelector('.p-3'); }).filter(Boolean);
                    if (bodies.length) {
                        tl.fromTo(
                            bodies,
                            { x: -16, autoAlpha: 0 },
                            { x: 0, autoAlpha: 1, duration: 0.5, stagger: 0.1, clearProps: 'transform,opacity,visibility' },
                            0.28
                        );
                    }
                },
            });
        }

        if (isDesktop || isTablet) {
            const dist = isDesktop ? 26 : 14;
            gsap.utils.toArray('#popular-services .gsap-img-parallax').forEach(function (img) {
                anims.push(
                    gsap.fromTo(
                        img,
                        { y: -dist / 2, scale: 1.12 },
                        {
                            y: dist / 2,
                            scale: 1.12,
                            ease: 'none',
                            scrollTrigger: { trigger: img.parentElement || img, start: 'top bottom', end: 'bottom top', scrub: 0.6 },
                        }
                    )
                );
            });
        }

        return anims;
    }

    /**
     * Section 5 — Events: Scrubbed warm wash + fan-out spatial aperture + photo parallax.
     */
    function animateEvents(isDesktop, isTablet) {
        const section = document.querySelector('#events');
        if (!section || !hasGsap || !hasScrollTrigger) {
            return [];
        }
        const anims = [];

        const wash = section.querySelector('.gsap-bg-wash');
        if (wash && (isDesktop || isTablet)) {
            anims.push(
                gsap.to(wash, {
                    opacity: 1,
                    ease: 'none',
                    scrollTrigger: { trigger: section, start: 'top 85%', end: 'top 25%', scrub: 0.5 },
                })
            );
        }

        const panels = gsap.utils.toArray('.gsap-ev-item');
        if (panels.length) {
            const tl = gsap.timeline({
                scrollTrigger: { trigger: section.querySelector('.maarto-evs') || section, start: 'top 82%', once: true },
            });

            panels.forEach(function (panel, idx) {
                const startX = isDesktop ? (idx === 0 ? -42 : idx === 2 ? 42 : 0) : 0;
                const startRot = isDesktop ? (idx === 0 ? -2 : idx === 2 ? 2 : 0) : 0;
                const startClip = idx === 1
                    ? 'inset(12% 8% 12% 8% round 26px)'
                    : 'inset(8% 0% 8% 0% round 26px)';

                tl.from(
                    panel,
                    {
                        x: startX,
                        rotation: startRot,
                        scale: idx === 1 ? 0.92 : 0.96,
                        clipPath: startClip,
                        autoAlpha: 0,
                        duration: 0.85,
                        ease: 'power3.out',
                        clearProps: 'transform,clipPath,opacity,visibility',
                    },
                    idx * 0.1
                );

                const overlay = panel.querySelector('.maarto-ev-overlay');
                if (overlay) {
                    tl.from(
                        overlay,
                        { y: 18, autoAlpha: 0, duration: 0.55, ease: 'power2.out', clearProps: 'transform,opacity,visibility' },
                        0.32 + idx * 0.1
                    );
                }
            });
            anims.push(tl);

            if (isDesktop || isTablet) {
                panels.forEach(function (panel) {
                    const img = panel.querySelector('img');
                    if (img) {
                        anims.push(
                            gsap.fromTo(
                                img,
                                { yPercent: -5 },
                                {
                                    yPercent: 5,
                                    ease: 'none',
                                    scrollTrigger: { trigger: panel, start: 'top bottom', end: 'bottom top', scrub: 0.7 },
                                }
                            )
                        );
                    }
                });
            }
        }

        return anims;
    }

    /**
     * Section 6 — Products: Diagonal retail shelf slide with subtle perspective settle + top-down photo wipe.
     */
    function animateProducts(isDesktop) {
        const items = gsap.utils.toArray('.gsap-prod-item');
        if (!items.length || !hasGsap || !hasScrollTrigger) {
            return [];
        }
        const tl = gsap.timeline({
            scrollTrigger: { trigger: '#products', start: 'top 82%', once: true },
        });

        tl.from(
            items,
            {
                x: isDesktop ? 34 : 0,
                y: 22,
                rotationY: isDesktop ? -10 : 0,
                transformPerspective: 850,
                autoAlpha: 0,
                duration: 0.68,
                stagger: 0.085,
                ease: 'power2.out',
                clearProps: 'transform,opacity,visibility',
            },
            0
        );

        const mediaWraps = gsap.utils.toArray('#products .maarto-card-media-wrap');
        if (mediaWraps.length) {
            tl.from(
                mediaWraps,
                {
                    clipPath: 'inset(0% 0% 100% 0% round 12px)',
                    duration: 0.62,
                    stagger: 0.085,
                    ease: 'power3.inOut',
                    clearProps: 'clipPath',
                },
                0.08
            );
        }
        return [tl];
    }

    /**
     * Section 7 — How Booking Works: User-controlled scrubbed journey line + milestone rings + background arc.
     */
    function animateBookingSteps(isDesktop) {
        const section = document.querySelector('#how-it-works');
        const wrapper = document.querySelector('.maarto-steps-gsap');
        if (!section || !wrapper || !hasGsap || !hasScrollTrigger) {
            return [];
        }
        const anims = [];
        const cards = wrapper.querySelectorAll('.gsap-step-card');
        const badges = wrapper.querySelectorAll('.gsap-step-badge');
        const line = wrapper.querySelector('.gsap-steps-line');
        const arc = section.querySelector('.gsap-journey-arc');

        // Background decorative arc drift
        if (arc && isDesktop) {
            anims.push(
                gsap.fromTo(
                    arc,
                    { x: -24 },
                    {
                        x: 24,
                        ease: 'none',
                        scrollTrigger: { trigger: section, start: 'top bottom', end: 'bottom top', scrub: 0.8 },
                    }
                )
            );
        }

        if (isDesktop && line) {
            // Scrubbed journey track tied directly to visitor scroll
            const tl = gsap.timeline({
                scrollTrigger: {
                    trigger: wrapper,
                    start: 'top 78%',
                    end: 'center 42%',
                    scrub: 0.65,
                    onUpdate: function (self) {
                        const p = self.progress;
                        cards.forEach(function (card, idx) {
                            const threshold = idx === 0 ? 0.02 : idx === 1 ? 0.45 : 0.88;
                            card.classList.toggle('maarto-step-card-active', p >= threshold);
                        });
                    },
                },
            });

            gsap.set(line, { scaleX: 0, transformOrigin: 'left center' });
            tl.to(line, { scaleX: 1, ease: 'none', duration: 1 }, 0);
            badges.forEach(function (badge, idx) {
                tl.from(
                    badge,
                    { scale: 0.72, duration: 0.28, ease: 'back.out(1.6)' },
                    idx * 0.36
                );
            });
            anims.push(tl);
        } else {
            // Crisp sequential mobile/tablet vertical step reveal
            const tl = gsap.timeline({
                scrollTrigger: { trigger: wrapper, start: 'top 84%', once: true },
            });
            cards.forEach(function (card, idx) {
                tl.from(
                    card,
                    { x: idx % 2 === 0 ? -24 : 24, autoAlpha: 0, duration: 0.55, ease: 'power3.out', clearProps: 'transform,opacity,visibility' },
                    idx * 0.16
                );
            });
            anims.push(tl);
        }

        return anims;
    }

    /**
     * Section 8 — Reviews: Deck-fan spread + sequential star ignition.
     */
    function animateReviews(isDesktop) {
        const section = document.querySelector('#reviews');
        if (!section || !hasGsap || !hasScrollTrigger) {
            return [];
        }
        const slides = gsap.utils.toArray('#reviews .maarto-rev-slide');
        if (!slides.length) {
            return [];
        }
        const tl = gsap.timeline({
            scrollTrigger: { trigger: section, start: 'top 84%', once: true },
        });

        tl.from(
            slides,
            {
                x: isDesktop ? function (i) { return (i - 1) * -36; } : 0,
                scale: 0.93,
                autoAlpha: 0,
                duration: 0.72,
                stagger: 0.08,
                ease: 'power3.out',
                clearProps: 'transform,opacity,visibility',
            },
            0
        );

        const stars = section.querySelectorAll('.gsap-stars i');
        if (stars.length) {
            tl.from(
                stars,
                { scale: 0.5, autoAlpha: 0, duration: 0.28, stagger: 0.02, ease: 'back.out(1.25)', clearProps: 'transform,opacity,visibility' },
                0.24
            );
        }
        return [tl];
    }

    /**
     * Section 9 — Final CTA: Iris inset expand + scrubbed converging glow orbs.
     */
    function animateFinalCta(isDesktop, isTablet) {
        const band = document.querySelector('.gsap-cta-band');
        if (!band || !hasGsap || !hasScrollTrigger) {
            return [];
        }
        const anims = [];

        anims.push(
            gsap.from(band, {
                clipPath: 'inset(6% 4% 6% 4% round 30px)',
                scale: 0.96,
                autoAlpha: 0,
                duration: 0.85,
                ease: 'power3.out',
                clearProps: 'clipPath,transform,opacity,visibility',
                scrollTrigger: { trigger: band, start: 'top 86%', once: true },
            })
        );

        if (isDesktop || isTablet) {
            const orb1 = band.querySelector('.maarto-cta-orb--one');
            const orb2 = band.querySelector('.maarto-cta-orb--two');
            if (orb1) {
                anims.push(
                    gsap.fromTo(
                        orb1,
                        { x: 40, y: -24 },
                        {
                            x: -24,
                            y: 20,
                            ease: 'none',
                            scrollTrigger: { trigger: band, start: 'top bottom', end: 'bottom top', scrub: 0.8 },
                        }
                    )
                );
            }
            if (orb2) {
                anims.push(
                    gsap.fromTo(
                        orb2,
                        { x: -40, y: 24 },
                        {
                            x: 24,
                            y: -18,
                            ease: 'none',
                            scrollTrigger: { trigger: band, start: 'top bottom', end: 'bottom top', scrub: 0.8 },
                        }
                    )
                );
            }
        }
        return anims;
    }

    /**
     * Interactive customer reviews carousel with smart auto-hide when all slides fit.
     */
    function initReviewCarousel() {
        const viewport = document.querySelector('[data-rev-viewport]');
        const track = document.querySelector('[data-rev-track]');
        if (!viewport || !track) {
            return function () {};
        }
        const slides = track.querySelectorAll('.maarto-rev-slide');
        if (slides.length <= 1) {
            return function () {};
        }

        const controls = document.querySelectorAll('[data-rev-dir]');
        const controlsWrap = document.querySelector('.maarto-carousel-controls');
        const toggleBtn = document.querySelector('[data-rev-toggle]');
        let pausedByUser = prefersReduced;
        let pausedByHover = false;
        let timerId = null;

        const syncControlsVisibility = function () {
            if (!controlsWrap) {
                return;
            }
            const canScroll = viewport.scrollWidth - viewport.clientWidth > 4;
            controlsWrap.classList.toggle('d-none', !canScroll);
            controlsWrap.classList.toggle('d-flex', canScroll);
            controlsWrap.setAttribute('aria-hidden', canScroll ? 'false' : 'true');
        };
        syncControlsVisibility();
        window.addEventListener('resize', syncControlsVisibility, { passive: true });

        const stepWidth = function () {
            const first = slides[0];
            const style = getComputedStyle(track);
            const gap = parseFloat(style.columnGap || style.gap || '20') || 20;
            return first ? first.getBoundingClientRect().width + gap : 340;
        };

        const slideBy = function (dir) {
            const maxScroll = Math.max(0, viewport.scrollWidth - viewport.clientWidth);
            if (maxScroll <= 4) {
                return;
            }
            const next = viewport.scrollLeft + dir * stepWidth();
            if (next >= maxScroll - 8 && dir > 0) {
                viewport.scrollTo({ left: 0, behavior: 'smooth' });
            } else if (next < 0 && dir < 0) {
                viewport.scrollTo({ left: maxScroll, behavior: 'smooth' });
            } else {
                viewport.scrollTo({ left: next, behavior: 'smooth' });
            }
        };

        const updateToggleUi = function () {
            if (!toggleBtn) {
                return;
            }
            toggleBtn.setAttribute('aria-pressed', pausedByUser ? 'true' : 'false');
            toggleBtn.setAttribute('aria-label', pausedByUser ? 'Resume auto-scroll' : 'Pause auto-scroll');
            toggleBtn.innerHTML = pausedByUser ? '<i class="fa-solid fa-play"></i>' : '<i class="fa-solid fa-pause"></i>';
        };

        const startAuto = function () {
            if (timerId || pausedByUser || prefersReduced) {
                return;
            }
            timerId = window.setInterval(function () {
                if (!pausedByHover && !pausedByUser) {
                    slideBy(1);
                }
            }, 4800);
        };
        const stopAuto = function () {
            if (timerId) {
                window.clearInterval(timerId);
                timerId = null;
            }
        };

        const dirHandlers = [];
        controls.forEach(function (btn) {
            const handler = function () { slideBy(parseInt(btn.getAttribute('data-rev-dir') || '1', 10)); };
            btn.addEventListener('click', handler);
            dirHandlers.push([btn, handler]);
        });

        const onToggle = function () {
            pausedByUser = !pausedByUser;
            updateToggleUi();
            if (pausedByUser) { stopAuto(); } else { startAuto(); }
        };
        if (toggleBtn) {
            toggleBtn.addEventListener('click', onToggle);
            updateToggleUi();
        }

        const onEnter = function () { pausedByHover = true; };
        const onLeave = function () { pausedByHover = false; };
        viewport.addEventListener('mouseenter', onEnter);
        viewport.addEventListener('mouseleave', onLeave);
        viewport.addEventListener('focusin', onEnter);
        viewport.addEventListener('focusout', onLeave);

        startAuto();

        return function () {
            stopAuto();
            window.removeEventListener('resize', syncControlsVisibility);
            dirHandlers.forEach(function (pair) { pair[0].removeEventListener('click', pair[1]); });
            if (toggleBtn) { toggleBtn.removeEventListener('click', onToggle); }
            viewport.removeEventListener('mouseenter', onEnter);
            viewport.removeEventListener('mouseleave', onLeave);
            viewport.removeEventListener('focusin', onEnter);
            viewport.removeEventListener('focusout', onLeave);
        };
    }

    /**
     * Desktop-only subtle 3D tilt, elevation & cursor-tracked radial spotlight glow
     * across all homepage cards using gsap.quickTo() (zero layout thrash).
     */
    function initInteractiveCards() {
        const fineHover =
            window.matchMedia &&
            window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        if (prefersReduced || !hasGsap || !fineHover) {
            return function () {};
        }

        const configs = [
            { selector: '.maarto-cat-card', maxRot: 3.6, liftY: -5, perspective: 950 },
            { selector: '.maarto-svc-card', maxRot: 4.0, liftY: -6, perspective: 900 },
            { selector: '.maarto-prod-card', maxRot: 3.5, liftY: -5, perspective: 900 },
            { selector: '.maarto-offer-card', maxRot: 2.5, liftY: -4, perspective: 950 },
            { selector: '.maarto-rev-card', maxRot: 0, liftY: -4, perspective: 0 },
        ];

        const handlers = [];
        const markedEls = [];

        configs.forEach(function (cfg) {
            document.querySelectorAll(cfg.selector).forEach(function (card) {
                card.classList.add('mt-tilt-on');
                markedEls.push(card);

                const liftTo = gsap.quickTo(card, 'y', { duration: 0.34, ease: 'power3.out' });
                const rotXTo = cfg.maxRot > 0
                    ? gsap.quickTo(card, 'rotationX', { duration: 0.36, ease: 'power3.out' })
                    : null;
                const rotYTo = cfg.maxRot > 0
                    ? gsap.quickTo(card, 'rotationY', { duration: 0.36, ease: 'power3.out' })
                    : null;

                const onMove = function (e) {
                    const r = card.getBoundingClientRect();
                    if (!r.width || !r.height) {
                        return;
                    }
                    if (cfg.perspective > 0 && !card.dataset.mtPersp) {
                        card.dataset.mtPersp = '1';
                        gsap.set(card, { transformPerspective: cfg.perspective });
                    }
                    const x = e.clientX - r.left;
                    const y = e.clientY - r.top;
                    card.style.setProperty('--x', x + 'px');
                    card.style.setProperty('--y', y + 'px');
                    liftTo(cfg.liftY);
                    if (rotXTo && rotYTo) {
                        rotXTo((0.5 - y / r.height) * cfg.maxRot * 2);
                        rotYTo((x / r.width - 0.5) * cfg.maxRot * 2);
                    }
                };

                const onLeave = function () {
                    liftTo(0);
                    if (rotXTo && rotYTo) {
                        rotXTo(0);
                        rotYTo(0);
                    }
                };

                card.addEventListener('pointermove', onMove);
                card.addEventListener('pointerleave', onLeave);
                handlers.push([card, onMove, onLeave]);
            });
        });

        // Subtle spotlight follow on expanding Events panels (flex transition stays pure CSS)
        document.querySelectorAll('.maarto-ev').forEach(function (panel) {
            const onMove = function (e) {
                const r = panel.getBoundingClientRect();
                panel.style.setProperty('--x', (e.clientX - r.left) + 'px');
                panel.style.setProperty('--y', (e.clientY - r.top) + 'px');
            };
            panel.addEventListener('pointermove', onMove);
            handlers.push([panel, onMove, null]);
        });

        return function () {
            handlers.forEach(function (h) {
                h[0].removeEventListener('pointermove', h[1]);
                if (h[2]) {
                    h[0].removeEventListener('pointerleave', h[2]);
                }
            });
            markedEls.forEach(function (el) {
                el.classList.remove('mt-tilt-on');
                delete el.dataset.mtPersp;
                gsap.set(el, { clearProps: 'transform' });
            });
        };
    }

    /**
     * Subtle magnetic pull + tactile press bounce on primary & card CTAs (desktop pointer only).
     */
    function initMagneticButtons() {
        const fineHover =
            window.matchMedia &&
            window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        if (prefersReduced || !hasGsap || !fineHover) {
            return function () {};
        }

        const groups = [
            { selector: '.maarto-hero .btn-pill, .maarto-cta-band .btn-pill', strengthX: 7, strengthY: 5 },
            { selector: '.maarto-svc-card .btn-pill-sm, .maarto-prod-card .btn-pill-sm, .maarto-offer-card .btn-pill-sm', strengthX: 4.5, strengthY: 3 },
        ];

        const handlers = [];
        const markedEls = [];

        groups.forEach(function (g) {
            document.querySelectorAll(g.selector).forEach(function (btn) {
                btn.classList.add('mt-mag-on');
                markedEls.push(btn);

                const xTo = gsap.quickTo(btn, 'x', { duration: 0.28, ease: 'power3.out' });
                const yTo = gsap.quickTo(btn, 'y', { duration: 0.28, ease: 'power3.out' });

                const onMove = function (e) {
                    const r = btn.getBoundingClientRect();
                    if (!r.width || !r.height) {
                        return;
                    }
                    const dx = (e.clientX - (r.left + r.width / 2)) / (r.width / 2);
                    const dy = (e.clientY - (r.top + r.height / 2)) / (r.height / 2);
                    xTo(Math.max(-1, Math.min(1, dx)) * g.strengthX);
                    yTo(Math.max(-1, Math.min(1, dy)) * g.strengthY);
                };

                const onLeave = function () {
                    xTo(0);
                    yTo(0);
                };

                const onDown = function () {
                    gsap.to(btn, { scale: 0.96, duration: 0.09, ease: 'power2.out', overwrite: 'auto' });
                };

                const onUp = function () {
                    gsap.to(btn, { scale: 1, duration: 0.28, ease: 'back.out(2)', overwrite: 'auto' });
                };

                btn.addEventListener('pointermove', onMove);
                btn.addEventListener('pointerleave', onLeave);
                btn.addEventListener('pointerdown', onDown);
                btn.addEventListener('pointerup', onUp);
                handlers.push([btn, onMove, onLeave, onDown, onUp]);
            });
        });

        return function () {
            handlers.forEach(function (h) {
                h[0].removeEventListener('pointermove', h[1]);
                h[0].removeEventListener('pointerleave', h[2]);
                h[0].removeEventListener('pointerdown', h[3]);
                h[0].removeEventListener('pointerup', h[4]);
            });
            markedEls.forEach(function (el) {
                el.classList.remove('mt-mag-on');
                gsap.set(el, { clearProps: 'transform' });
            });
        };
    }

    window.MaartoMotion = {
        splitHeadlineWords: splitHeadlineWords,
        animateHero: animateHero,
        animateCategories: animateCategories,
        animateOffers: animateOffers,
        animateServices: animateServices,
        animateEvents: animateEvents,
        animateProducts: animateProducts,
        animateBookingSteps: animateBookingSteps,
        animateReviews: animateReviews,
        animateFinalCta: animateFinalCta,
        initReviewCarousel: initReviewCarousel,
        initInteractiveCards: initInteractiveCards,
        initMagneticButtons: initMagneticButtons,
    };

    const cleanupCarousel = initReviewCarousel();

    if (!prefersReduced && hasGsap) {
        const mm = gsap.matchMedia();
        mm.add(
            {
                isDesktop: '(min-width: 992px)',
                isTablet: '(min-width: 768px) and (max-width: 991.98px)',
                isMobile: '(max-width: 767.98px)',
                noMotionPref: '(prefers-reduced-motion: no-preference)',
            },
            function (context) {
                if (!context.conditions.noMotionPref) {
                    return;
                }
                const { isDesktop, isTablet } = context.conditions;

                const heroCleanup = animateHero(isDesktop, isTablet);
                const cardsCleanup = isDesktop ? initInteractiveCards() : function () {};
                const magneticCleanup = isDesktop ? initMagneticButtons() : function () {};

                const allAnims = [];
                const pushAll = function (item) {
                    if (!item) { return; }
                    if (Array.isArray(item)) {
                        item.forEach(function (x) { if (x) { allAnims.push(x); } });
                    } else {
                        allAnims.push(item);
                    }
                };

                pushAll(initScrollProgress());
                pushAll(animateSectionHeadings());
                pushAll(animateCategories(isDesktop));
                pushAll(animateOffers(isDesktop));
                pushAll(animateServices(isDesktop, isTablet));
                pushAll(animateEvents(isDesktop, isTablet));
                pushAll(animateProducts(isDesktop));
                pushAll(animateBookingSteps(isDesktop));
                pushAll(animateReviews(isDesktop));
                pushAll(animateFinalCta(isDesktop, isTablet));

                // gsap.matchMedia() automatically reverts all GSAP tweens, timelines & ScrollTriggers;
                // only return cleanup callbacks for DOM mutations and native event listeners.
                return function () {
                    heroCleanup();
                    cardsCleanup();
                    magneticCleanup();
                };
            }
        );

        window.addEventListener('load', function () {
            if (hasScrollTrigger) {
                ScrollTrigger.refresh();
            }
        }, { once: true });
    }

    // Legacy IntersectionObserver fallback for secondary/inner Blade pages
    const legacySelector = [
        '.fade-up', '.fade-down', '.fade-left', '.fade-right', '.fade-in',
        '.scale-reveal', '.image-reveal', '.clip-reveal', '.clip-reveal-media',
        '.section-reveal', '.stagger-children', '.mt-rv', '.maarto-steps',
    ].join(',');
    const revealEls = Array.prototype.slice.call(document.querySelectorAll(legacySelector));
    const markVisible = function (el) { el.classList.add('is-visible', 'mt-in'); };
    const revealInViewport = function () {
        const thresholdY = (window.innerHeight || document.documentElement.clientHeight) + 100;
        revealEls.forEach(function (el) {
            if (el.classList.contains('is-visible')) { return; }
            const rect = el.getBoundingClientRect();
            if (rect.top <= thresholdY && rect.bottom >= -100) { markVisible(el); }
        });
    };

    if (!prefersReduced && revealEls.length > 0 && 'IntersectionObserver' in window) {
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
        revealEls.forEach(function (el) { io.observe(el); });
        revealInViewport();
        window.addEventListener('scroll', revealInViewport, { passive: true });
        window.addEventListener('resize', revealInViewport, { passive: true });
        setTimeout(function () { revealEls.forEach(markVisible); }, 1600);
    }

    // Blur-up decode handler
    document.querySelectorAll('img.maarto-blur-load').forEach(function (img) {
        if (img.complete) {
            img.classList.add('is-loaded');
        } else {
            img.addEventListener('load', function () { img.classList.add('is-loaded'); }, { once: true });
        }
    });

    // Subtle Form Submit Loading Feedback (resets cleanly on back/pageshow)
    const onFormSubmit = function (e) {
        const form = e.target;
        if (!form || form.method.toLowerCase() === 'get' || form.dataset.noLoading === '1') { return; }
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
        cleanupCarousel();
        document.removeEventListener('submit', onFormSubmit);
        window.removeEventListener('pageshow', onPageShow);
    });
})();
