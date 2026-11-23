/**
 * CNM Student Dashboard — Safe Zero-Reload Bilingual Runtime (EN <-> Conversational Hinglish)
 *
 * Security & Correctness Guarantees:
 * - Strictly text-node TreeWalker + nodeValue + setAttribute (zero raw HTML string injection).
 * - Skips /admin/* routes unconditionally.
 * - Preserves all SVG icons, DOM structure, event listeners, math blocks, and user/authored content.
 * - Lossless EN -> HI -> EN switching via cached original English text (__cnmOrigEn / __cnmOrigAttrs).
 * - Guarded MutationObserver (isApplying flag + requestAnimationFrame batching + diff-only writes) — never loops.
 * - Observer / parent / admin-preview isolation: uses sessionStorage only and never writes persistent cookie or usermeta.
 */
(function (root, doc) {
    'use strict';

    // Never run on /admin/* console routes
    if (root.location && /^\/admin(?:\/|$|\?)/i.test(String(root.location.pathname || ''))) {
        return;
    }

    // Idempotency guard so multi-shell includes never double-initialize
    if (root.__cnmI18nLoaded) {
        return;
    }
    root.__cnmI18nLoaded = true;

    var STORAGE_KEY = 'cnm_ui_lang';
    var OBSERVER_SESSION_KEY = 'cnm_ui_lang_preview';
    var COOKIE_NAME = 'cnm_ui_lang';
    var ATTRS = ['placeholder', 'title', 'aria-label'];
    var SKIP_SELECTOR = [
        'script', 'style', 'noscript', 'textarea', 'code', 'pre', 'svg', 'kbd',
        '.katex', '.MathJax', '[data-no-i18n]', '.cnm-lang-toggle',
        '.cnm-header-avatar', '.avatar', '.monogram',
        '#cnmCockpitClock', '.profile-name', '.mentor-name'
    ].join(',');

    var isApplying = false;
    var rafPending = false;
    var currentLang = 'en';
    var exactLowerMap = null;

    function getConfig() {
        return root.CNM_LANG_CONFIG && typeof root.CNM_LANG_CONFIG === 'object'
            ? root.CNM_LANG_CONFIG
            : {};
    }

    function isReadOnly() {
        return Boolean(getConfig().isReadOnly);
    }

    function normalizeLang(val) {
        return String(val || '').toLowerCase() === 'hi' ? 'hi' : 'en';
    }

    function safeGetStorage(storage, key) {
        try { return storage.getItem(key); } catch (e) { return null; }
    }

    function safeSetStorage(storage, key, val) {
        try { storage.setItem(key, val); } catch (e) { /* ignore */ }
    }

    function getCookie(name) {
        try {
            var m = doc.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
            return m ? decodeURIComponent(m[1]) : null;
        } catch (e) {
            return null;
        }
    }

    function setCookie(name, val) {
        try {
            doc.cookie = name + '=' + encodeURIComponent(val) + '; SameSite=Lax; path=/; max-age=31536000';
        } catch (e) { /* ignore */ }
    }

    function normalizeQuotes(str) {
        return String(str)
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"');
    }

    function buildLowerMap() {
        if (exactLowerMap !== null) return exactLowerMap;
        exactLowerMap = Object.create(null);
        var dict = root.CNM_HINGLISH_DICT;
        if (dict && dict.exact) {
            var keys = Object.keys(dict.exact);
            for (var i = 0; i < keys.length; i++) {
                var k = keys[i];
                var norm = normalizeQuotes(k).replace(/\s+/g, ' ').trim();
                exactLowerMap[norm.toLowerCase()] = dict.exact[k];
            }
        }
        return exactLowerMap;
    }

    function translatePhrase(raw) {
        if (typeof raw !== 'string') return raw;
        var dict = root.CNM_HINGLISH_DICT;
        if (!dict) return raw;

        var leading = raw.match(/^\s*/)[0];
        var trailing = raw.match(/\s*$/)[0];
        var trimmed = raw.trim();
        if (!trimmed) return raw;

        // Normalize internal whitespace for lookup
        var compact = trimmed.replace(/\s+/g, ' ');
        var normQuotes = normalizeQuotes(compact);

        // 1. Direct exact lookup
        if (dict.exact && Object.prototype.hasOwnProperty.call(dict.exact, compact)) {
            return leading + dict.exact[compact] + trailing;
        }
        if (dict.exact && Object.prototype.hasOwnProperty.call(dict.exact, normQuotes)) {
            return leading + dict.exact[normQuotes] + trailing;
        }

        // 2. Case-insensitive + quote-normalized exact lookup
        var lowerMap = buildLowerMap();
        var lowerKey = normQuotes.toLowerCase();
        if (Object.prototype.hasOwnProperty.call(lowerMap, lowerKey)) {
            return leading + lowerMap[lowerKey] + trailing;
        }

        // 3. Pattern lookup for dynamic counters / greetings
        if (Array.isArray(dict.patterns)) {
            for (var i = 0; i < dict.patterns.length; i++) {
                var pat = dict.patterns[i];
                if (pat && pat.re && typeof pat.hi === 'function') {
                    var match = normQuotes.match(pat.re);
                    if (match) {
                        var replaced = pat.hi.apply(null, match);
                        if (typeof replaced === 'string' && replaced !== '') {
                            return leading + replaced + trailing;
                        }
                    }
                }
            }
        }

        return raw;
    }

    function shouldSkipElement(el) {
        if (!el || el.nodeType !== 1) return true;
        if (typeof el.closest === 'function' && el.closest(SKIP_SELECTOR)) {
            return true;
        }
        return false;
    }

    function applyToSubtree(rootEl, lang) {
        if (!rootEl) return;
        var target = normalizeLang(lang);

        // 1. Walk text nodes
        var walker = doc.createTreeWalker(rootEl, NodeFilter.SHOW_TEXT, null, false);
        var node;
        while ((node = walker.nextNode())) {
            var parent = node.parentElement;
            if (!parent || shouldSkipElement(parent)) continue;

            var val = node.nodeValue;
            if (!val || !val.trim()) continue;

            if (typeof node.__cnmOrigEn !== 'string') {
                node.__cnmOrigEn = val;
            } else if (target === 'hi' && val !== node.__cnmOrigEn && node.__cnmLastHi !== val) {
                // Dynamic JS updated the English text node after our last pass — refresh cached original
                node.__cnmOrigEn = val;
            }

            var nextVal = target === 'hi' ? translatePhrase(node.__cnmOrigEn) : node.__cnmOrigEn;
            if (target === 'hi') {
                node.__cnmLastHi = nextVal;
            }
            if (node.nodeValue !== nextVal) {
                node.nodeValue = nextVal;
            }
        }

        // 2. Translate accessible attributes (placeholder, title, aria-label)
        var attrEls = rootEl.querySelectorAll
            ? rootEl.querySelectorAll('[placeholder],[title],[aria-label]')
            : [];
        for (var i = 0; i < attrEls.length; i++) {
            var el = attrEls[i];
            if (shouldSkipElement(el)) continue;

            if (!el.__cnmOrigAttrs) {
                el.__cnmOrigAttrs = {};
            }
            if (!el.__cnmLastHiAttrs) {
                el.__cnmLastHiAttrs = {};
            }

            for (var a = 0; a < ATTRS.length; a++) {
                var attr = ATTRS[a];
                if (!el.hasAttribute(attr)) continue;
                var cur = el.getAttribute(attr);
                if (!cur || !cur.trim()) continue;

                if (typeof el.__cnmOrigAttrs[attr] !== 'string') {
                    el.__cnmOrigAttrs[attr] = cur;
                } else if (target === 'hi' && cur !== el.__cnmOrigAttrs[attr] && el.__cnmLastHiAttrs[attr] !== cur) {
                    el.__cnmOrigAttrs[attr] = cur;
                }

                var nextAttr = target === 'hi'
                    ? translatePhrase(el.__cnmOrigAttrs[attr])
                    : el.__cnmOrigAttrs[attr];
                if (target === 'hi') {
                    el.__cnmLastHiAttrs[attr] = nextAttr;
                }
                if (cur !== nextAttr) {
                    el.setAttribute(attr, nextAttr);
                }
            }
        }
    }

    function syncToggleButtons(lang) {
        var btns = doc.querySelectorAll('[data-cnm-lang-btn]');
        for (var i = 0; i < btns.length; i++) {
            var btn = btns[i];
            var btnLang = normalizeLang(btn.getAttribute('data-cnm-lang-btn'));
            var active = btnLang === lang;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        }
    }

    function applyLanguage(lang) {
        var target = normalizeLang(lang);
        currentLang = target;

        isApplying = true;
        try {
            var htmlEl = doc.documentElement;
            if (htmlEl) {
                if (htmlEl.getAttribute('lang') !== target) {
                    htmlEl.setAttribute('lang', target);
                }
                if (htmlEl.getAttribute('data-cnm-lang') !== target) {
                    htmlEl.setAttribute('data-cnm-lang', target);
                }
            }
            syncToggleButtons(target);
            if (doc.body) {
                applyToSubtree(doc.body, target);
            }
        } finally {
            isApplying = false;
        }
    }

    function persistLanguage(lang) {
        var target = normalizeLang(lang);
        var cfg = getConfig();

        if (isReadOnly()) {
            safeSetStorage(root.sessionStorage, OBSERVER_SESSION_KEY, target);
            return;
        }

        setCookie(COOKIE_NAME, target);
        safeSetStorage(root.localStorage, STORAGE_KEY, target);

        if (cfg.restUrl && cfg.nonce && typeof root.fetch === 'function') {
            try {
                root.fetch(cfg.restUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': String(cfg.nonce)
                    },
                    body: JSON.stringify({ lang: target })
                }).catch(function () { /* non-blocking preference sync */ });
            } catch (e) { /* ignore */ }
        }
    }

    function setLanguage(lang, opts) {
        var target = normalizeLang(lang);
        var shouldPersist = !opts || opts.persist !== false;
        applyLanguage(target);
        if (shouldPersist) {
            persistLanguage(target);
        }
    }

    function resolveInitialLang() {
        var cfg = getConfig();
        if (isReadOnly()) {
            var preview = safeGetStorage(root.sessionStorage, OBSERVER_SESSION_KEY);
            return normalizeLang(preview || 'en');
        }
        if (cfg.lang === 'hi' || cfg.lang === 'en') {
            return cfg.lang;
        }
        var htmlAttr = doc.documentElement ? doc.documentElement.getAttribute('data-cnm-lang') : null;
        if (htmlAttr === 'hi' || htmlAttr === 'en') {
            return htmlAttr;
        }
        var cookieVal = getCookie(COOKIE_NAME);
        if (cookieVal === 'hi' || cookieVal === 'en') {
            return cookieVal;
        }
        var stored = safeGetStorage(root.localStorage, STORAGE_KEY);
        if (stored === 'hi' || stored === 'en') {
            return stored;
        }
        return 'en';
    }

    function scheduleReapply() {
        if (currentLang !== 'hi' || isApplying || rafPending) return;
        rafPending = true;
        var schedule = typeof root.requestAnimationFrame === 'function'
            ? root.requestAnimationFrame
            : function (fn) { return setTimeout(fn, 16); };
        schedule(function () {
            rafPending = false;
            if (currentLang === 'hi' && !isApplying && doc.body) {
                isApplying = true;
                try {
                    applyToSubtree(doc.body, 'hi');
                    syncToggleButtons('hi');
                } finally {
                    isApplying = false;
                }
            }
        });
    }

    function boot() {
        // Click delegation for all EN | हिं toggle buttons (header, sidebar, settings card)
        doc.addEventListener('click', function (e) {
            var btn = e.target && typeof e.target.closest === 'function'
                ? e.target.closest('[data-cnm-lang-btn]')
                : null;
            if (!btn) return;
            e.preventDefault();
            var nextLang = normalizeLang(btn.getAttribute('data-cnm-lang-btn'));
            setLanguage(nextLang, { persist: true });
        });

        // Initial apply
        var initial = resolveInitialLang();
        applyLanguage(initial);

        // Guarded MutationObserver for SPA / AJAX-hydrated views
        if (typeof root.MutationObserver === 'function' && doc.body) {
            var observer = new root.MutationObserver(function () {
                if (isApplying || currentLang !== 'hi') return;
                scheduleReapply();
            });
            observer.observe(doc.body, {
                childList: true,
                subtree: true
            });
        }
    }

    // Public safe API
    root.CNM_I18N = {
        getLang: function () { return currentLang; },
        setLang: function (lang, opts) { setLanguage(lang, opts); },
        apply: function () { applyLanguage(currentLang); }
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
