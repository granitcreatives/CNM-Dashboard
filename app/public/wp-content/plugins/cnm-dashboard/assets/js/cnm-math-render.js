/**
 * CNM Offline-Safe KaTeX Auto-Renderer
 * Renders LaTeX equations across all CNM views (Student Shell, REINFORCE, RISE, REFOCUS).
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

    function renderMath(target) {
        if (typeof window.renderMathInElement !== 'function') {
            return;
        }
        const el = target || document.body;
        if (!el) return;
        try {
            window.renderMathInElement(el, defaultOptions);
        } catch (e) {
            console.warn('[CNM Math] KaTeX render error:', e);
        }
    }

    window.cnmRenderMath = renderMath;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            renderMath();
        });
    } else {
        renderMath();
    }
})();
