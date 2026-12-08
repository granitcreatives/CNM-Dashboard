/**
 * CNM Student Dashboard — Dual-Mode Experience Engine (Simple Study Desk <-> Gamified Rank Arena)
 *
 * Responsibilities:
 * - Instant 1-click live mode toggle (`html[data-cnm-mode="simple|gamified"]`).
 * - Stage-1 semantic lexicon substitution on `[data-cnm-lex]` nodes using safe DOM APIs (textContent / setAttribute only).
 * - Seamless Stage-2 coordination with `cnm-i18n.js` so EN <-> Hindi stays 100% lossless in both modes.
 * - Cross-tab synchronization via BroadcastChannel (`cnm_mode_sync`) + localStorage fallback.
 * - Free-tier interactive Gamified Preview banner with 1-click 7-Day Free Trial CTA (Decision D1 Option A).
 * - Strict observer/parent isolation (never persists to server when `isReadOnly === true`).
 */
(function (root, doc) {
    'use strict';

    if (root.__cnmModeLexiconLoaded) {
        return;
    }
    root.__cnmModeLexiconLoaded = true;

    if (root.location && /^\/(?:admin|parent)(?:\/|$|\?)/i.test(String(root.location.pathname || ''))) {
        return;
    }

    var PREVIEW_STORAGE_KEY = 'cnm_gamified_preview_session';
    var CHANNEL_NAME = 'cnm_mode_sync';
    var channel = null;

    try {
        if (typeof root.BroadcastChannel === 'function') {
            channel = new root.BroadcastChannel(CHANNEL_NAME);
        }
    } catch (e) {
        channel = null;
    }

    function getConfig() {
        return (root.CNM_EXPERIENCE_CONFIG && typeof root.CNM_EXPERIENCE_CONFIG === 'object')
            ? root.CNM_EXPERIENCE_CONFIG
            : {};
    }

    function getPrefsPayload() {
        return (root.CNM_STUDENT_PREFS && typeof root.CNM_STUDENT_PREFS === 'object')
            ? root.CNM_STUDENT_PREFS
            : {};
    }

    function normalizeMode(val) {
        return String(val || '').toLowerCase() === 'gamified' ? 'gamified' : 'simple';
    }

    function getCurrentMode() {
        var html = doc.documentElement;
        if (html && html.getAttribute('data-cnm-mode')) {
            return normalizeMode(html.getAttribute('data-cnm-mode'));
        }
        return normalizeMode(getConfig().mode || 'simple');
    }

    function isReadOnly() {
        return Boolean(getConfig().isReadOnly || getPrefsPayload().isReadOnly);
    }

    function canUseGamified() {
        return Boolean(getConfig().canUseGamified);
    }

    function safeSessionGet(key) {
        try { return root.sessionStorage.getItem(key); } catch (e) { return null; }
    }

    function safeSessionSet(key, val) {
        try { root.sessionStorage.setItem(key, String(val)); } catch (e) { /* ignore */ }
    }

    function safeSessionRemove(key) {
        try { root.sessionStorage.removeItem(key); } catch (e) { /* ignore */ }
    }

    /**
     * Resolve lexicon entry text for key & mode.
     */
    function getLexText(key, mode) {
        var cfg = getConfig();
        var map = cfg.lexicon || {};
        var entry = map[key];
        if (!entry || typeof entry !== 'object') {
            return null;
        }
        return entry[mode] || entry.simple || null;
    }

    /**
     * Apply Stage-1 lexicon strings to every `[data-cnm-lex]` element cleanly.
     * Resets cached `__cnmOrigEn` on text nodes so `cnm-i18n.js` re-translates the active mode in Hindi cleanly.
     */
    function applyLexicon(mode) {
        var norm = normalizeMode(mode);
        var nodes = doc.querySelectorAll('[data-cnm-lex]');
        for (var i = 0; i < nodes.length; i++) {
            var el = nodes[i];
            var key = el.getAttribute('data-cnm-lex');
            if (!key) continue;
            var label = getLexText(key, norm);
            if (label === null) continue;

            var targetAttr = el.getAttribute('data-cnm-lex-attr');
            if (targetAttr) {
                el.setAttribute(targetAttr, label);
                if (el.__cnmOrigAttrs) {
                    el.__cnmOrigAttrs[targetAttr] = label;
                }
            } else {
                // Update direct text cleanly without destroying child icon SVGs if a dedicated text span is absent
                if (el.children && el.children.length === 0) {
                    el.textContent = label;
                    if (el.firstChild && el.firstChild.nodeType === 3) {
                        el.firstChild.__cnmOrigEn = label;
                    }
                } else {
                    var updated = false;
                    for (var c = 0; c < el.childNodes.length; c++) {
                        var child = el.childNodes[c];
                        if (child.nodeType === 3 && child.nodeValue && child.nodeValue.trim() !== '') {
                            child.nodeValue = label;
                            child.__cnmOrigEn = label;
                            updated = true;
                            break;
                        }
                    }
                    if (!updated) {
                        el.textContent = label;
                    }
                }
            }

            if (el.hasAttribute('data-cnm-lex-title')) {
                var titleKey = el.getAttribute('data-cnm-lex-title') || key;
                var titleText = getLexText(titleKey, norm) || label;
                el.setAttribute('title', titleText);
                el.setAttribute('data-tooltip', titleText);
                if (el.__cnmOrigAttrs) {
                    el.__cnmOrigAttrs.title = titleText;
                    el.__cnmOrigAttrs['data-tooltip'] = titleText;
                }
            }
        }

        // Also update `[data-cnm-lex-placeholder]`
        var phNodes = doc.querySelectorAll('[data-cnm-lex-placeholder]');
        for (var p = 0; p < phNodes.length; p++) {
            var phEl = phNodes[p];
            var phKey = phEl.getAttribute('data-cnm-lex-placeholder');
            var phVal = getLexText(phKey, norm);
            if (phVal !== null) {
                phEl.setAttribute('placeholder', phVal);
                if (phEl.__cnmOrigAttrs) {
                    phEl.__cnmOrigAttrs.placeholder = phVal;
                }
            }
        }

        // Trigger Stage-2 Hindi re-translation if currently in Hindi
        if (root.CNM_I18N && typeof root.CNM_I18N.getLang === 'function' && root.CNM_I18N.getLang() === 'hi') {
            if (typeof root.CNM_I18N.apply === 'function') {
                root.CNM_I18N.apply('hi');
            } else if (typeof root.CNM_I18N.reapply === 'function') {
                root.CNM_I18N.reapply();
            }
        }
    }

    /**
     * Sync all mode switcher pills & Settings radio controls on the page.
     */
    function syncSwitcherUi(mode, isPreview) {
        var norm = normalizeMode(mode);
        var btns = doc.querySelectorAll('[data-cnm-mode-btn]');
        for (var i = 0; i < btns.length; i++) {
            var btn = btns[i];
            var val = normalizeMode(btn.getAttribute('data-cnm-mode-btn'));
            var active = (val === norm);
            btn.classList.toggle('is-active', active);
            if (btn.getAttribute('role') === 'radio') {
                btn.setAttribute('aria-checked', active ? 'true' : 'false');
                btn.removeAttribute('aria-pressed');
            } else {
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            }
        }

        var radios = doc.querySelectorAll('input[name="cnm_dashboard_mode"], input[name="dashboard_mode"]');
        for (var r = 0; r < radios.length; r++) {
            radios[r].checked = (normalizeMode(radios[r].value) === norm);
        }

        var previewBanner = doc.getElementById('cnmGamifiedPreviewBanner');
        if (previewBanner) {
            previewBanner.hidden = !(norm === 'gamified' && isPreview);
        }
    }

    /**
     * Ensure free-tier preview banner exists if a non-entitled user clicks Gamified Preview.
     */
    function ensurePreviewBanner() {
        if (doc.getElementById('cnmGamifiedPreviewBanner')) {
            return;
        }
        var cfg = getConfig();
        var main = doc.querySelector('.cnm-main-content') || doc.getElementById('cnm-dashboard-root') || doc.body;
        if (!main) return;

        var banner = doc.createElement('div');
        banner.id = 'cnmGamifiedPreviewBanner';
        banner.className = 'cnm-gamified-preview-banner';
        banner.setAttribute('role', 'status');
        banner.hidden = true;

        var textWrap = doc.createElement('div');
        textWrap.className = 'cnm-gamified-preview-banner__copy';

        var title = doc.createElement('strong');
        title.textContent = 'Live Preview: Gamified Rank Arena';
        var sub = doc.createElement('span');
        sub.textContent = 'Start your 7-Day Free Trial to save Gamified Mode permanently, join Weekly Leagues, and unlock Full Adaptive Study Music.';
        textWrap.appendChild(title);
        textWrap.appendChild(sub);

        var actions = doc.createElement('div');
        actions.className = 'cnm-gamified-preview-banner__actions';

        var trialLink = doc.createElement('a');
        trialLink.href = String(cfg.upgradeUrl || '/dashboard/upgrade?source=gamified_mode');
        trialLink.className = 'cnm-gamified-preview-banner__cta';
        trialLink.textContent = 'Start 7-Day Free Trial';

        var backBtn = doc.createElement('button');
        backBtn.type = 'button';
        backBtn.className = 'cnm-gamified-preview-banner__back';
        backBtn.textContent = 'Return to Simple Mode';
        backBtn.addEventListener('click', function () {
            setMode('simple', { persist: false, broadcast: true });
        });

        actions.appendChild(trialLink);
        actions.appendChild(backBtn);
        banner.appendChild(textWrap);
        banner.appendChild(actions);

        if (main.firstChild) {
            main.insertBefore(banner, main.firstChild);
        } else {
            main.appendChild(banner);
        }
    }

    /**
     * Persist dashboard_mode cleanly to wp_usermeta via StudentSettings REST endpoint.
     */
    function persistModeToServer(mode) {
        if (isReadOnly() || !canUseGamified()) {
            return Promise.resolve({ persisted: false });
        }
        var payload = getPrefsPayload();
        var url = String(payload.restBase || '/wp-json/cnm-dashboard/v1/student/settings');
        var nonce = String(payload.nonce || (root.wpApiSettings && root.wpApiSettings.nonce) || '');
        if (!nonce) {
            return Promise.resolve({ persisted: false });
        }
        return root.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify({
                appearance: {
                    dashboard_mode: mode
                }
            })
        }).then(function (res) {
            return res.json().catch(function () { return {}; });
        }).catch(function () {
            return { persisted: false };
        });
    }

    /**
     * Announce mode switch to assistive technology.
     */
    function announceMode(mode) {
        var live = doc.getElementById('cnmModeAnnouncer');
        if (!live) {
            live = doc.createElement('div');
            live.id = 'cnmModeAnnouncer';
            live.setAttribute('role', 'status');
            live.setAttribute('aria-live', 'polite');
            live.style.cssText = 'position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;';
            doc.body && doc.body.appendChild(live);
        }
        live.textContent = mode === 'gamified'
            ? 'Switched to Gamified Rank Arena mode.'
            : 'Switched to Simple Study Desk mode.';
    }

    /**
     * Set active dashboard mode across DOM, lexicon, audio engine, and server.
     */
    function setMode(targetMode, opts) {
        opts = opts || {};
        var norm = normalizeMode(targetMode);
        var entitled = canUseGamified();
        var isPreview = (norm === 'gamified' && !entitled);

        if (isPreview) {
            ensurePreviewBanner();
            safeSessionSet(PREVIEW_STORAGE_KEY, '1');
        } else {
            safeSessionRemove(PREVIEW_STORAGE_KEY);
        }

        var html = doc.documentElement;
        if (html) {
            html.setAttribute('data-cnm-mode', norm);
            html.setAttribute('data-cnm-mode-preview', isPreview ? '1' : '0');
        }

        var cfg = getConfig();
        cfg.mode = norm;

        var prefsPayload = getPrefsPayload();
        if (prefsPayload.prefs && prefsPayload.prefs.appearance) {
            prefsPayload.prefs.appearance.dashboard_mode = norm;
        }

        applyLexicon(norm);
        syncSwitcherUi(norm, isPreview);

        if (opts.silent !== true) {
            announceMode(norm);
            try {
                root.dispatchEvent(new CustomEvent('cnm:sfx', { detail: { cue: 'ui_switch_mode' } }));
            } catch (e) { /* ignore */ }
        }

        try {
            root.dispatchEvent(new CustomEvent('cnm:mode-changed', {
                detail: { mode: norm, isPreview: isPreview, canUseGamified: entitled }
            }));
        } catch (e) { /* ignore */ }

        if (opts.broadcast !== false && channel && !isPreview) {
            try {
                channel.postMessage({ type: 'mode', mode: norm });
            } catch (e) { /* ignore */ }
        }

        if (opts.persist !== false && !isPreview && !isReadOnly()) {
            persistModeToServer(norm);
        }
    }

    function bindEvents() {
        doc.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest ? e.target.closest('[data-cnm-mode-btn]') : null;
            if (!btn) return;
            e.preventDefault();
            var nextMode = btn.getAttribute('data-cnm-mode-btn');
            setMode(nextMode, { persist: true, broadcast: true });
        });

        // Listen for cross-tab mode switches
        if (channel) {
            channel.onmessage = function (ev) {
                if (ev && ev.data && ev.data.type === 'mode') {
                    setMode(ev.data.mode, { persist: false, broadcast: false, silent: true });
                }
            };
        }

        // Listen for Settings Hub preference updates
        root.addEventListener('cnm:prefs-changed', function (ev) {
            var prefs = ev && ev.detail ? ev.detail : null;
            if (prefs && prefs.appearance && prefs.appearance.dashboard_mode) {
                var incoming = normalizeMode(prefs.appearance.dashboard_mode);
                if (incoming !== getCurrentMode()) {
                    setMode(incoming, { persist: false, broadcast: true, silent: true });
                }
            }
        });
    }

    function boot() {
        var initialMode = getCurrentMode();
        var isPreview = false;

        if (!canUseGamified() && safeSessionGet(PREVIEW_STORAGE_KEY) === '1') {
            initialMode = 'gamified';
            isPreview = true;
            ensurePreviewBanner();
            if (doc.documentElement) {
                doc.documentElement.setAttribute('data-cnm-mode', 'gamified');
                doc.documentElement.setAttribute('data-cnm-mode-preview', '1');
            }
        }

        applyLexicon(initialMode);
        syncSwitcherUi(initialMode, isPreview);
        bindEvents();
    }

    root.CNM_EXPERIENCE = {
        getMode: getCurrentMode,
        setMode: setMode,
        canUseGamified: canUseGamified,
        t: function (key, fallback) {
            var val = getLexText(key, getCurrentMode());
            return val !== null ? val : (fallback || key);
        },
        reapply: function () {
            applyLexicon(getCurrentMode());
        }
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
