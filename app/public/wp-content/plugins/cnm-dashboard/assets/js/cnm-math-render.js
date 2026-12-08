/**
 * CNM Offline-Safe Lazy KaTeX Auto-Renderer
 * Renders LaTeX equations across CNM views (Student Shell, REINFORCE, RISE, REFOCUS)
 * while deferring KaTeX CSS/JS downloads until math delimiters or explicit targets require them.
 */
(function () {
    'use strict';

    const defaultOptions = {
        delimiters: [
            { left: '$$', right: '$$', display: true },
            { left: '$', right: '$', display: false },
            { left: '\\(', right: '\\)', display: false },
            { left: '\\[', right: '\\]', display: true }
        ],
        throwOnError: false,
        ignoredTags: ['script', 'noscript', 'style', 'textarea', 'pre', 'option'],
        ignoredClasses: ['no-math', 'katex-ignore']
    };

    const MATH_PATTERN = /\$\$|\\[()\[\]]|\$[^$\s\n][^$\n]{0,160}\$/;
    const pendingTargets = [];
    let loadPromise = null;

    const IGNORED_TAGS = {
        SCRIPT: true,
        STYLE: true,
        NOSCRIPT: true,
        TEXTAREA: true,
        PRE: true,
        CODE: true,
        TEMPLATE: true
    };

    function isIgnoredElement(el) {
        let cur = el;
        while (cur && cur.nodeType === 1) {
            if (IGNORED_TAGS[cur.tagName]) {
                return true;
            }
            if (cur.classList && (cur.classList.contains('no-math') || cur.classList.contains('katex-ignore'))) {
                return true;
            }
            cur = cur.parentElement;
        }
        return false;
    }

    function hasMathDelimiters(root) {
        if (!root) {
            return false;
        }
        if (typeof root.querySelector === 'function' && root.querySelector('.math, .cnm-math, [data-cnm-math]')) {
            return true;
        }
        if (typeof document.createTreeWalker !== 'function') {
            return MATH_PATTERN.test(root.textContent || '');
        }
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
        let node = walker.nextNode();
        while (node) {
            if (node.nodeValue && node.nodeValue.length >= 2 && !isIgnoredElement(node.parentElement)) {
                if (MATH_PATTERN.test(node.nodeValue)) {
                    return true;
                }
            }
            node = walker.nextNode();
        }
        return false;
    }

    function injectStylesheetOnce(href) {
        if (!href || document.querySelector('link[data-cnm-katex-css="1"]')) {
            return;
        }
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        link.setAttribute('data-cnm-katex-css', '1');
        document.head.appendChild(link);
    }

    function loadScriptOnce(src, attrName) {
        return new Promise(function (resolve, reject) {
            if (!src) {
                resolve();
                return;
            }
            const existing = document.querySelector('script[' + attrName + '="1"]');
            if (existing) {
                if (existing.dataset.loaded === '1') {
                    resolve();
                } else {
                    existing.addEventListener('load', resolve, { once: true });
                    existing.addEventListener('error', reject, { once: true });
                }
                return;
            }
            const s = document.createElement('script');
            s.src = src;
            s.async = false;
            s.setAttribute(attrName, '1');
            s.addEventListener('load', function () {
                s.dataset.loaded = '1';
                resolve();
            }, { once: true });
            s.addEventListener('error', reject, { once: true });
            document.head.appendChild(s);
        });
    }

    function ensureKatexLoaded() {
        if (typeof window.renderMathInElement === 'function') {
            return Promise.resolve();
        }
        if (loadPromise) {
            return loadPromise;
        }
        const cfg = window.CNM_MATH_CONFIG || {};
        if (!cfg.katexUrl || !cfg.autoRenderUrl) {
            return Promise.resolve();
        }
        injectStylesheetOnce(cfg.cssUrl);
        loadPromise = loadScriptOnce(cfg.katexUrl, 'data-cnm-katex-js')
            .then(function () {
                return loadScriptOnce(cfg.autoRenderUrl, 'data-cnm-katex-autorender');
            })
            .catch(function (err) {
                loadPromise = null;
                console.warn('[CNM Math] Lazy KaTeX load failed:', err);
            });
        return loadPromise;
    }

    function runRender(el) {
        if (!el || typeof window.renderMathInElement !== 'function') {
            return;
        }
        try {
            window.renderMathInElement(el, defaultOptions);
        } catch (e) {
            console.warn('[CNM Math] KaTeX render error:', e);
        }
    }

    function flushPending() {
        while (pendingTargets.length > 0) {
            const targetEl = pendingTargets.shift();
            runRender(targetEl);
        }
    }

    function renderMath(target) {
        const el = target || document.body;
        if (!el) {
            return;
        }
        if (typeof window.renderMathInElement === 'function') {
            runRender(el);
            return;
        }
        if (!hasMathDelimiters(el)) {
            return;
        }
        if (pendingTargets.indexOf(el) === -1) {
            pendingTargets.push(el);
        }
        ensureKatexLoaded().then(flushPending);
    }

    window.cnmRenderMath = renderMath;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            renderMath(document.body);
        });
    } else {
        renderMath(document.body);
    }
})();
