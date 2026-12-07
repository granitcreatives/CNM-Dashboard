/**
 * CNM Student Dashboard — 7-Day Free Trial Activation, Bottleneck Matcher,
 * Parent Summary Clipboard & Soft-Lock Read-Only Guard
 *
 * Security & UX Guarantees:
 * - Strictly textContent + setAttribute + DOM APIs (zero raw HTML injection).
 * - Wires [data-cnm-start-trial] buttons to POST /wp-json/cnm-dashboard/v1/student/trial/start.
 * - Wires [data-cnm-bn-tab] Bottleneck Matcher tabs with WAI-ARIA ArrowLeft/ArrowRight roving focus.
 * - Wires #cnmBtnCopyParentPitch 1-click Parent Summary clipboard copy (English / Hindi aware).
 * - Enforces soft-lock read-only UI state when #cnmTrialExpiredReadonlyBanner or [data-cnm-trial-readonly="1"] is present.
 */
(function (root, doc) {
    'use strict';

    if (root.__cnmStudentTrialBooted) {
        return;
    }
    root.__cnmStudentTrialBooted = true;

    function getRestUrl() {
        if (root.wpApiSettings && root.wpApiSettings.root) {
            return String(root.wpApiSettings.root).replace(/\/+$/, '') + '/cnm-dashboard/v1/student/trial/start';
        }
        return '/wp-json/cnm-dashboard/v1/student/trial/start';
    }

    function getNonce() {
        if (root.CNM_STUDENT_PREFS && root.CNM_STUDENT_PREFS.nonce) {
            return String(root.CNM_STUDENT_PREFS.nonce);
        }
        if (root.wpApiSettings && root.wpApiSettings.nonce) {
            return String(root.wpApiSettings.nonce);
        }
        return '';
    }

    function tr(str) {
        return (root.CNM_I18N && typeof root.CNM_I18N.t === 'function') ? root.CNM_I18N.t(str) : str;
    }

    function setInlineStatus(btn, msg, tone) {
        var box = doc.getElementById('cnmTrialActionStatus');
        if (!box && btn && btn.parentElement) {
            box = doc.createElement('div');
            box.id = 'cnmTrialActionStatus';
            box.className = 'cnm-trial-status-msg';
            box.setAttribute('role', 'status');
            box.setAttribute('aria-live', 'polite');
            btn.parentElement.appendChild(box);
        }
        if (box) {
            box.textContent = tr(msg);
            box.setAttribute('data-tone', tone || 'success');
            box.hidden = false;
        }
    }

    function applyReadOnlySoftLock() {
        var roBanner = doc.getElementById('cnmTrialExpiredReadonlyBanner');
        var roRoot = doc.querySelector('[data-cnm-trial-readonly="1"]');
        if (!roBanner && !roRoot) return;

        var scope = doc.querySelector('main, .cnm-main-content, #cnm-dashboard-root') || doc.body;
        if (!scope) return;

        var writeSelectors = [
            'button[type="submit"]',
            'input[type="submit"]',
            '[data-action="save"]',
            '[data-action="submit"]',
            '#btn-save-mvd',
            '#cnmRsSaveAllBtn'
        ].join(',');

        var controls = scope.querySelectorAll(writeSelectors);
        for (var i = 0; i < controls.length; i++) {
            var el = controls[i];
            if (el.closest('#cnmTrialExpiredReadonlyBanner') || el.hasAttribute('data-cnm-start-trial')) {
                continue;
            }
            el.disabled = true;
            el.setAttribute('aria-disabled', 'true');
            el.setAttribute('title', tr('Your 7-day trial has ended. Upgrade to Pro to continue saving changes.'));
        }
    }

    function activateBottleneckTab(targetKey, focusTab) {
        var tabs = doc.querySelectorAll('[data-cnm-bn-tab]');
        var panels = doc.querySelectorAll('[data-cnm-bn-panel]');
        if (!tabs.length || !panels.length) return;

        for (var i = 0; i < tabs.length; i++) {
            var t = tabs[i];
            var isMatch = (t.getAttribute('data-cnm-bn-tab') === targetKey);
            t.classList.toggle('is-active', isMatch);
            t.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            t.setAttribute('tabindex', isMatch ? '0' : '-1');
            if (isMatch && focusTab) {
                t.focus();
            }
        }

        for (var j = 0; j < panels.length; j++) {
            var p = panels[j];
            p.hidden = (p.getAttribute('data-cnm-bn-panel') !== targetKey);
        }

        var planCards = doc.querySelectorAll('[data-cnm-plan-card]');
        for (var k = 0; k < planCards.length; k++) {
            var c = planCards[k];
            c.classList.toggle('is-recommended', c.getAttribute('data-cnm-plan-card') === targetKey);
        }
    }

    function copyTextSafe(text) {
        if (root.navigator && root.navigator.clipboard && typeof root.navigator.clipboard.writeText === 'function') {
            return root.navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            try {
                var ta = doc.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                doc.body.appendChild(ta);
                ta.select();
                doc.execCommand('copy');
                doc.body.removeChild(ta);
                resolve();
            } catch (err) {
                reject(err);
            }
        });
    }

    function boot() {
        doc.addEventListener('click', function (e) {
            if (!e.target || typeof e.target.closest !== 'function') return;

            // 1. Bottleneck Matcher tab click
            var bnTab = e.target.closest('[data-cnm-bn-tab]');
            if (bnTab) {
                e.preventDefault();
                var key = bnTab.getAttribute('data-cnm-bn-tab') || 'all-5r';
                activateBottleneckTab(key, false);
                return;
            }

            // 2. Copy Summary for Parents button
            var copyBtn = e.target.closest('#cnmBtnCopyParentPitch');
            if (copyBtn) {
                e.preventDefault();
                var curLang = (doc.documentElement && doc.documentElement.getAttribute('data-cnm-lang')) || 'en';
                var payload = (curLang === 'hi'
                    ? copyBtn.getAttribute('data-parent-hi')
                    : copyBtn.getAttribute('data-parent-en')) || copyBtn.getAttribute('data-parent-en') || '';
                var statusEl = doc.getElementById('cnmParentCopyStatus');
                copyTextSafe(payload).then(function () {
                    if (statusEl) {
                        statusEl.textContent = tr('Academic summary copied — ready to paste in WhatsApp or email for your parents.');
                        statusEl.setAttribute('data-tone', 'success');
                        statusEl.hidden = false;
                    }
                }).catch(function () {
                    if (statusEl) {
                        statusEl.textContent = tr('Could not copy automatically. Please try again.');
                        statusEl.setAttribute('data-tone', 'error');
                        statusEl.hidden = false;
                    }
                });
                return;
            }

            // 3. 1-Click Start 7-Day Free Trial
            var btn = e.target.closest('[data-cnm-start-trial]');
            if (!btn || btn.disabled) return;
            e.preventDefault();

            var sourceSurface = btn.getAttribute('data-cnm-start-trial') || 'upgrade_hub';
            var redirectTo = btn.getAttribute('data-cnm-trial-redirect') || '';
            var origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = tr('Activating 7-Day Free Trial…');

            root.fetch(getRestUrl(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': getNonce()
                },
                body: JSON.stringify({ source_surface: sourceSurface })
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    if (!res.ok) {
                        throw new Error((data && (data.message || data.error)) || 'Could not start free trial.');
                    }
                    return data;
                });
            }).then(function () {
                setInlineStatus(btn, '7-day free trial activated. Opening your workspace…', 'success');
                setTimeout(function () {
                    if (redirectTo) {
                        root.location.assign(redirectTo);
                    } else {
                        root.location.assign(root.location.href);
                    }
                }, 450);
            }).catch(function (err) {
                btn.disabled = false;
                btn.textContent = origText;
                setInlineStatus(btn, err.message || 'Could not start free trial.', 'error');
            });
        });

        // Keyboard roving focus on Bottleneck Matcher tabs
        doc.addEventListener('keydown', function (e) {
            var bnTab = e.target && typeof e.target.closest === 'function'
                ? e.target.closest('[data-cnm-bn-tab]')
                : null;
            if (!bnTab) return;
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft' && e.key !== 'Home' && e.key !== 'End') {
                return;
            }
            var tabs = Array.prototype.slice.call(doc.querySelectorAll('[data-cnm-bn-tab]'));
            var idx = tabs.indexOf(bnTab);
            if (idx < 0) return;
            e.preventDefault();
            var nextIdx = idx;
            if (e.key === 'ArrowRight') nextIdx = (idx + 1) % tabs.length;
            else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + tabs.length) % tabs.length;
            else if (e.key === 'Home') nextIdx = 0;
            else if (e.key === 'End') nextIdx = tabs.length - 1;
            var nextKey = tabs[nextIdx].getAttribute('data-cnm-bn-tab') || 'all-5r';
            activateBottleneckTab(nextKey, true);
        });

        applyReadOnlySoftLock();
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
