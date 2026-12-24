/**
 * Maarto Voice-Only Assistant — Intelligent Navigation & Action Dispatcher
 *
 * Features:
 *  - Strict allowlist of approved Maarto destinations verified against routes/web.php.
 *  - Per-destination relative path prefix validation (mirrors ActionPayloadValidator.php).
 *  - Fast deterministic EN / HI / TE local intent detection (< 1 ms):
 *      • Direct pages: Home, Products, Services, Events, Cart, Orders, Bookings, Support, Go Back
 *      • Filtered service commands: e.g. "Show me AC repair services" -> /browse?type=services&q=AC%20repair
 *      • Informational / constrained queries (price, under 20000, available, etc.) go to Gemini,
 *        which queries the live DB AND emits a structured filtered open_page action.
 *  - Voice-only transaction confirmation matcher (EN / HI / TE Yes/No).
 *  - Never executes arbitrary URLs, protocol-relative URLs, or AI-generated JavaScript.
 */
(function (window) {
    'use strict';

    const APPROVED_ROUTES = Object.freeze({
        home: '/',
        products: '/browse?type=products',
        services: '/browse?type=services',
        events: '/events',
        cart: '/cart',
        orders: '/my-orders',
        bookings: '/my-bookings',
        wallet: '/my-wallet',
        support: '/support',
    });

    const DESTINATION_PATTERNS = Object.freeze({
        home: /^\/(\?.*)?$/,
        products: /^\/browse(\?.*)?$/,
        services: /^\/browse(\?.*)?$/,
        events: /^\/events(\/[a-zA-Z0-9\-_]+)?(\?.*)?$/,
        cart: /^\/cart(\?.*)?$/,
        orders: /^\/my-orders(\/[a-zA-Z0-9\-_]+)?(\?.*)?$/,
        bookings: /^\/my-bookings(\/[a-zA-Z0-9\-_]+)?(\?.*)?$/,
        wallet: /^\/my-wallet(\?.*)?$/,
        support: /^\/support(\?.*)?$/,
        result_item: /^\/(products|services|categories|events|my-orders|my-bookings)(\/[a-zA-Z0-9\-_]+)?(\?.*)?$|^\/my-events$/,
    });

    const PROTECTED_DESTINATIONS = Object.freeze(['orders', 'bookings', 'wallet', 'support']);

    const LABELS = Object.freeze({
        home: 'Home',
        products: 'Products',
        services: 'Services',
        events: 'Events',
        cart: 'Cart',
        orders: 'Orders',
        bookings: 'Bookings',
        wallet: 'Wallet',
        support: 'Customer Support',
        back: 'previous page',
    });

    const NAV_VERB_RE = /\b(go to|go back to|take me to|take me|open|show me|show|find|navigate to|redirect me to|redirect to|visit|browse|view|open my|go back|kaattu|kaattunga|kattunga|kholo|dikhao|chupinchu|vellu|poga)\b|ले चलो|खोलो|दिखाओ|जाओ|తీసుకెళ్లు|తెరువు|చూపించు|వెళ్లు|காட்டு|காட்டுங்கள்|திற|திறக்க|செல்லவும்|போ|அழைத்துச் செல்/i;
    const INFO_QUESTION_RE = /\b(what|which|how|why|when|where is my order|tell me about|difference between|price|cost|under|below|above|between|cheapest|best|top|available|details|refund policy|cancel|in stock|epdi|evlo|entha|kitna|kaise)\b|\?/i;

    const DEST_PATTERNS = [
        { dest: 'back', re: /^(go back|back|previous page|पिछला पेज|पीछे जाओ|వెనక్కి వెళ్లు|பின்னால் போ|பின்புறம் செல்|முந்தைய பக்கம்)[.!]*$/i },
        { dest: 'home', re: /\b(home|home page|homepage|main page|start page)\b|होम|హోమ్|ஹோம்|முகப்பு/i },
        { dest: 'services', re: /\b(services page|all services|home services|services|sevai|sevaigal)\b|सर्विस|सर्विसेज|सेवाएं|సేవలు|సర్వీసులు|சேவைகள்|சேவை|சர்வீஸ்/i },
        { dest: 'products', re: /\b(products page|all products|available products|shop|products|porul)\b|प्रोडक्ट|प्रोडक्ट्स|उत्पाद|ప్రొడక్ట్స్|ఉత్పత్తులు|தயாரிப்புகள்|பொருட்கள்/i },
        { dest: 'events', re: /\b(events page|all events|events|nigazhvugal)\b|इवेंट|इवेंट्स|ఈవెంట్|ఈవెంట్లు|நிகழ்வுகள்|நிகழ்வு|ஈவென்ட்/i },
        { dest: 'cart', re: /\b(my cart|shopping cart|cart page|cart|basket)\b|कार्ट|కార్ట్|கார்ட்|கூடை/i },
        { dest: 'orders', re: /\b(my orders|orders page|orders)\b|ऑर्डर|ఆర్డర్లు|ఆర్డర్|ஆர்டர்கள்|ஆர்டர்/i },
        { dest: 'bookings', re: /\b(my bookings|bookings page|bookings)\b|बुकिंग|బుకింగ్|బుకింగ్‌లు|புக்கிங்|முன்பதிவு|முன்பதிவுகள்/i },
        { dest: 'wallet', re: /\b(my wallet|wallet page|wallet|balance)\b|वॉलेट|వాలెట్|வாலெட்/i },
        { dest: 'support', re: /\b(customer support|support page|help center|help & support|support|udhavi)\b|सपोर्ट|मदद|సపోర్ట్|సహాయం|உதவி|ஆதரவு|சப்போர்ட்/i },
    ];

    const HELP_PHRASE_RE = /^(i need help|need help|help me|customer support|contact support|मदद चाहिए|मुझे मदद चाहिए|నాకు సహాయం కావాలి|సహాయం కావాలి|எனக்கு உதவி வேண்டும்|உதவி வேண்டும்|enaku udhavi venum)[.!]*$/i;

    // Direct filtered service search: e.g. "Show me AC repair services", "Find electrician services"
    const FILTERED_SERVICE_RE = /^(?:show me|show|find me|find|open|browse|search for|search)\s+(?:all\s+|some\s+|available\s+)?(.+?)\s+(?:services?|service)$/i;
    // Direct filtered product search: e.g. "Show washing machines", "Find water purifiers"
    const FILTERED_PRODUCT_RE = /^(?:show me|show|find me|find|browse|search for|search)\s+(?:all\s+|some\s+|available\s+)?([a-zA-Z0-9][a-zA-Z0-9\s\-]{1,36})$/i;

    const GENERIC_NON_QUERY = /^(?:home|services|products|events|cart|my cart|orders|my orders|bookings|my bookings|support|customer support|help|back|page|me|it|this|that|the second one|the first one|second one|first one|third one|available products|available services|all products|all services|home services|all events)$/i;

    class ActionDispatcher {
        getApprovedRoutes() {
            return Object.assign({}, APPROVED_ROUTES);
        }

        isProtected(destination) {
            return PROTECTED_DESTINATIONS.includes(destination);
        }

        getLabel(destination) {
            return LABELS[destination] || destination;
        }

        /**
         * Detect spoken stop / exit commands (EN / HI / TE) so users can stop listening hands-free.
         */
        detectStopIntent(rawText) {
            const text = String(rawText || '').replace(/[.,?!।]+/g, '').trim().toLowerCase();
            if (!text || text.length > 36) return false;
            return /^(stop|stop listening|be quiet|quiet|shut up|pause|exit|close|bye|goodbye|good bye|thank you bye|thanks bye|बंद करो|रुको|रुक जाओ|चुप|बाय|अलविदा|ఆపు|ఆపేయ్|చాలు|బై|గుడ్ బై|நிறுத்து|போதும்|பை|நன்றி பை|niruthu|podhum)$/i.test(text);
        }

        /**
         * Detect clear voice confirmation or cancellation during a pending transaction draft.
         * Returns 'approve' | 'cancel' | null.
         */
        detectVoiceConfirmation(rawText) {
            const text = String(rawText || '').replace(/[.,?!।]+/g, '').trim().toLowerCase();
            if (!text || text.length > 40) return null;

            if (/^(yes|yes please|yeah|yep|sure|confirm|confirm it|go ahead|proceed|ok|okay|do it|add it|haan|han|ji|ji haan|हाँ|हां|जी|जी हाँ|कन्फर्म|कर दो|అవును|సరే|చేయండి|కన్ఫర్మ్|ஆம்|ஆமாம்|சரி|செய்யுங்கள்|உறுதி|aama|aamam|sari)$/i.test(text)) {
                return 'approve';
            }
            if (/^(no|no thanks|cancel|cancel it|stop|don't|do not|never mind|nahi|nahin|mat karo|नहीं|मत करो|रद्द|వద్దు|రద్దు|చేయవద్దు|இல்லை|வேண்டாம்|ரத்து|செய்ய வேண்டாம்|illa|venda|vendam)$/i.test(text)) {
                return 'cancel';
            }
            return null;
        }

        /**
         * Detect clear, unambiguous navigation or direct filtered search commands in < 1 ms.
         * Constrained/price/question queries return null so Gemini handles live DB reasoning first.
         */
        detectLocalIntent(rawText) {
            const text = String(rawText || '').replace(/[.!]+$/g, '').trim();
            if (!text || text.length > 96) return null;

            // 1. Direct "go back"
            if (/^(go back|back|previous page|पीछे जाओ|వెనక్కి వెళ్లు|பின்னால் போ|முந்தைய பக்கம்)$/i.test(text)) {
                return { destination: 'back', label: LABELS.back, url: null, protected: false };
            }

            // 2. Direct "I need help" / support phrases (EN / HI / TE)
            if (HELP_PHRASE_RE.test(text)) {
                return {
                    destination: 'support',
                    label: LABELS.support,
                    url: APPROVED_ROUTES.support,
                    protected: this.isProtected('support'),
                };
            }

            // 3. Skip informational / price-constrained questions (route to Gemini so DB values are spoken!)
            const explicitRedirect = /\b(redirect me|take me to|go to|open)\b|\bshow me (all |available )?(products|services|events|cart|orders|bookings|support)\b/i.test(text);
            if (!explicitRedirect && INFO_QUESTION_RE.test(text)) {
                return null;
            }

            // 4. Filtered service search: "Show me AC repair services" -> /browse?type=services&q=AC%20repair
            const svcMatch = text.match(FILTERED_SERVICE_RE);
            if (svcMatch) {
                const q = svcMatch[1].trim();
                if (q && !/^(all|home|available|maarto|the)$/i.test(q) && !INFO_QUESTION_RE.test(q)) {
                    return {
                        destination: 'services',
                        label: `${q} services`,
                        url: '/browse?type=services&q=' + encodeURIComponent(q),
                        query: q,
                        protected: false,
                    };
                }
            }

            // 5. Standard approved page navigation (EN / HI / TE)
            if (NAV_VERB_RE.test(text)) {
                for (const item of DEST_PATTERNS) {
                    if (item.re.test(text)) {
                        const url = item.dest === 'back' ? null : APPROVED_ROUTES[item.dest];
                        return {
                            destination: item.dest,
                            label: LABELS[item.dest] || item.dest,
                            url,
                            protected: this.isProtected(item.dest),
                        };
                    }
                }
            }

            // 6. Direct product browsing without price/question constraints: e.g. "Show washing machines"
            const prodMatch = text.match(FILTERED_PRODUCT_RE);
            if (prodMatch && !INFO_QUESTION_RE.test(text)) {
                const q = prodMatch[1].trim();
                if (q && !GENERIC_NON_QUERY.test(q) && !/\b(order|booking|event|service|cart|support|help|second|first|third)\b/i.test(q)) {
                    return {
                        destination: 'products',
                        label: q,
                        url: '/browse?type=products&q=' + encodeURIComponent(q),
                        query: q,
                        protected: false,
                    };
                }
            }

            return null;
        }

        isSafeRelativeUrl(url) {
            if (typeof url !== 'string') return false;
            const trimmed = url.trim();
            return trimmed.startsWith('/') && !trimmed.startsWith('//') && !/[\r\n\0]/.test(trimmed);
        }

        resolveDestination(destination, candidateUrl = null) {
            if (!Object.prototype.hasOwnProperty.call(DESTINATION_PATTERNS, destination)) {
                return null;
            }

            if (candidateUrl) {
                const trimmed = String(candidateUrl).trim();
                if (this.isSafeRelativeUrl(trimmed) && DESTINATION_PATTERNS[destination].test(trimmed)) {
                    return trimmed;
                }
                return null;
            }

            if (Object.prototype.hasOwnProperty.call(APPROVED_ROUTES, destination)) {
                return APPROVED_ROUTES[destination];
            }

            return null;
        }

        /**
         * Same-origin Blade DOM-swap navigation that keeps the persistent 3D character
         * AND open Gemini Live WebSocket alive without a full page reload.
         * Falls back gracefully to standard navigation if swap isn't possible.
         */
        async softNavigate(targetUrl, options = {}) {
            const onComplete = typeof options.onComplete === 'function' ? options.onComplete : () => {};
            if (!this.isSafeRelativeUrl(targetUrl)) {
                return false;
            }
            const t0 = performance.now();
            try {
                const res = await fetch(targetUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { Accept: 'text/html', 'X-Requested-With': 'MaartoSoftNav' },
                });
                if (!res.ok) {
                    window.location.assign(targetUrl);
                    return true;
                }
                const html = await res.text();
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextMain = doc.querySelector('main');
                const curMain = document.querySelector('main');
                if (!nextMain || !curMain) {
                    window.location.assign(targetUrl);
                    return true;
                }

                // Sync body classes first (controls body.is-homepage styling)
                document.body.className = doc.body.className;

                // Swap top-level header/hero chrome before <main> while keeping #maartoVoiceRoot untouched.
                // This removes the Home-only .maarto-hero-wrap / .maarto-scroll-progress when navigating
                // to Services/Categories/etc., and restores it when navigating back to Home.
                const isChromeNode = (el) => {
                    if (!el || el.nodeType !== 1) return false;
                    const tag = el.tagName.toLowerCase();
                    if (tag === 'script' || tag === 'style' || tag === 'link') return false;
                    if (el.id === 'maartoVoiceRoot') return false;
                    return true;
                };

                const collectNodesBeforeMain = (bodyEl, mainEl) => {
                    const list = [];
                    let node = bodyEl.firstElementChild;
                    while (node && node !== mainEl) {
                        if (isChromeNode(node)) {
                            list.push(node);
                        }
                        node = node.nextElementSibling;
                    }
                    return list;
                };

                const oldChrome = collectNodesBeforeMain(document.body, curMain);
                const newChrome = collectNodesBeforeMain(doc.body, nextMain);

                // Replace <main> content
                curMain.replaceWith(nextMain);

                // Remove old header/hero siblings before <main>, then insert target page's header/hero siblings
                oldChrome.forEach((el) => el.remove());
                newChrome.forEach((el) => {
                    nextMain.parentNode.insertBefore(document.importNode(el, true), nextMain);
                });

                if (doc.title) {
                    document.title = doc.title;
                }

                // Clear any stale hero elements if target page is not the homepage
                if (!document.body.classList.contains('is-homepage')) {
                    document.querySelectorAll('.maarto-hero-wrap, .maarto-scroll-progress').forEach((el) => el.remove());
                }

                const finalUrl = res.redirected ? (new URL(res.url).pathname + new URL(res.url).search) : targetUrl;
                if (window.location.pathname + window.location.search !== finalUrl) {
                    window.history.pushState({ maartoSoftNav: true }, '', finalUrl);
                }
                window.scrollTo({ top: 0, behavior: 'auto' });

                // Update voice root page path without touching the live WebSocket or 3D canvas
                const root = document.getElementById('maartoVoiceRoot');
                if (root) {
                    root.dataset.pagePath = finalUrl.split('?')[0] || '/';
                }

                // Re-execute any inline page scripts inside the swapped <main>
                nextMain.querySelectorAll('script').forEach((oldScript) => {
                    const s = document.createElement('script');
                    if (oldScript.src) {
                        s.src = oldScript.src;
                    } else {
                        s.textContent = oldScript.textContent;
                    }
                    oldScript.replaceWith(s);
                });

                onComplete({ url: finalUrl, swapMs: Math.round(performance.now() - t0) });
                return true;
            } catch (_) {
                window.location.assign(targetUrl);
                return true;
            }
        }

        execute(action, options = {}) {
            if (!action || typeof action !== 'object') {
                return { ok: false, status: 'invalid_action', message: 'Invalid navigation request.' };
            }

            const beforeNavigate = typeof options.beforeNavigate === 'function' ? options.beforeNavigate : () => {};
            const preferSoftNav = Boolean(options.softNav);
            const onComplete = typeof options.onComplete === 'function' ? options.onComplete : () => {};

            if (action.type === 'open_page') {
                const targetUrl = this.resolveDestination(action.destination, action.url);
                if (!targetUrl) {
                    return { ok: false, status: 'disallowed_destination', message: 'That destination is not allowed.' };
                }
                if (targetUrl === window.location.pathname + window.location.search) {
                    onComplete({ url: targetUrl, swapMs: 0, alreadyHere: true });
                    return { ok: true, status: 'already_here', message: 'You are already on this page.' };
                }
                beforeNavigate(targetUrl);
                if (preferSoftNav) {
                    this.softNavigate(targetUrl, { onComplete });
                    return { ok: true, status: 'soft_navigating', url: targetUrl };
                }
                window.location.assign(targetUrl);
                return { ok: true, status: 'navigating', url: targetUrl };
            }

            if (action.type === 'go_back') {
                beforeNavigate('back');
                const sameOriginReferrer = document.referrer && document.referrer.startsWith(window.location.origin);
                if (sameOriginReferrer && window.history.length > 1) {
                    window.history.back();
                    return { ok: true, status: 'navigating_back' };
                }
                const prevRoute = options.prevRoute;
                if (this.isSafeRelativeUrl(prevRoute) && prevRoute !== window.location.pathname + window.location.search) {
                    window.location.assign(prevRoute);
                    return { ok: true, status: 'navigating_prev', url: prevRoute };
                }
                window.location.assign(APPROVED_ROUTES.home);
                return { ok: true, status: 'fallback_home', url: APPROVED_ROUTES.home };
            }

            if (action.type === 'navigate' && this.isSafeRelativeUrl(action.url)) {
                beforeNavigate(action.url);
                window.location.assign(action.url);
                return { ok: true, status: 'navigating', url: action.url };
            }

            if (action.type === 'fill_search') {
                const query = String(action.query || '').trim();
                if (!query) {
                    return { ok: false, status: 'empty_query', message: 'Search query was empty.' };
                }
                const targetUrl = '/search?q=' + encodeURIComponent(query);
                if (this.isSafeRelativeUrl(targetUrl)) {
                    beforeNavigate(targetUrl);
                    window.location.assign(targetUrl);
                    return { ok: true, status: 'searching', url: targetUrl };
                }
            }

            return { ok: false, status: 'unsupported_action', message: 'Unsupported navigation action.' };
        }
    }

    window.MaartoVoice = window.MaartoVoice || {};
    window.MaartoVoice.ActionDispatcher = ActionDispatcher;
    window.MaartoVoice.APPROVED_ROUTES = APPROVED_ROUTES;
})(window);
