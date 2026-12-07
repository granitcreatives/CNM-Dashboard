/**
 * CNM Earned Micro-Celebration Engine (Phase B — Waves 3 & 4)
 * Strictly safe DOM construction (createElement + createElementNS + textContent, zero innerHTML).
 * Triggered ONLY on confirmed real student actions — zero fake XP or auto-completion.
 */
(function () {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var activeTimer = null;

    function buildCheckIcon() {
        var svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('width', '20');
        svg.setAttribute('height', '20');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2.4');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');

        var circle = document.createElementNS(SVG_NS, 'circle');
        circle.setAttribute('cx', '12');
        circle.setAttribute('cy', '12');
        circle.setAttribute('r', '10');
        svg.appendChild(circle);

        var path = document.createElementNS(SVG_NS, 'path');
        path.setAttribute('d', 'M8.5 12.5l2.5 2.5 4.8-5.2');
        svg.appendChild(path);

        return svg;
    }

    window.cnmCelebrateWin = function (opts) {
        if (!document.body) { return; }
        if (document.documentElement && (document.documentElement.getAttribute('data-cnm-motion') === 'reduced' || document.documentElement.getAttribute('data-cnm-mode') === 'simple')) {
            return;
        }
        try {
            window.dispatchEvent(new CustomEvent('cnm:sfx', { detail: { cue: (opts && opts.sfx) || 'quest_clear' } }));
        } catch (e) { /* ignore */ }
        var cfg = (opts && typeof opts === 'object') ? opts : {};
        var title = String(cfg.title || 'Win Logged \u2713');
        var subtext = String(cfg.subtext || 'Real progress recorded.');
        var badge = cfg.badge ? String(cfg.badge) : '';
        var tone = cfg.tone === 'gold' ? 'gold' : 'emerald';

        var existing = document.getElementById('cnmMicroRewardToast');
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }
        if (activeTimer) {
            clearTimeout(activeTimer);
            activeTimer = null;
        }

        var toast = document.createElement('div');
        toast.id = 'cnmMicroRewardToast';
        toast.className = 'cnm-micro-reward-toast cnm-micro-reward-toast--' + tone;
        toast.setAttribute('role', 'status');
        toast.setAttribute('aria-live', 'polite');

        var iconWrap = document.createElement('span');
        iconWrap.className = 'cnm-micro-reward-icon';
        iconWrap.setAttribute('aria-hidden', 'true');
        iconWrap.appendChild(buildCheckIcon());
        toast.appendChild(iconWrap);

        var body = document.createElement('div');
        body.className = 'cnm-micro-reward-body';

        var titleRow = document.createElement('div');
        titleRow.className = 'cnm-micro-reward-title-row';

        var strong = document.createElement('strong');
        strong.className = 'cnm-micro-reward-title';
        strong.textContent = title;
        titleRow.appendChild(strong);

        if (badge) {
            var badgeEl = document.createElement('span');
            badgeEl.className = 'cnm-micro-reward-badge';
            badgeEl.textContent = badge;
            titleRow.appendChild(badgeEl);
        }
        body.appendChild(titleRow);

        if (subtext) {
            var p = document.createElement('p');
            p.className = 'cnm-micro-reward-subtext';
            p.textContent = subtext;
            body.appendChild(p);
        }

        toast.appendChild(body);
        document.body.appendChild(toast);

        activeTimer = setTimeout(function () {
            toast.classList.add('is-leaving');
            setTimeout(function () {
                if (toast.parentNode) { toast.parentNode.removeChild(toast); }
            }, 260);
        }, 4200);
    };
})();
