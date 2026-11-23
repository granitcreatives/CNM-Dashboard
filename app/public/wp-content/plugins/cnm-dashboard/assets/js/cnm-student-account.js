/**
 * CNM Student Dashboard — 4-Tab Profile & Account Hub Controller
 *
 * Security & UX Guarantees:
 * - Zero raw HTML string injection (strictly textContent + setAttribute + DOM APIs).
 * - Keyboard-accessible tablist (ArrowLeft / ArrowRight roving focus + ?tab= URL sync).
 * - Inline status feedback with zero blocking browser dialogs.
 */
(function (root, doc) {
    'use strict';

    if (root.__cnmStudentAccountBooted) {
        return;
    }
    root.__cnmStudentAccountBooted = true;

    function getRestRoot() {
        if (root.wpApiSettings && root.wpApiSettings.root) {
            return String(root.wpApiSettings.root).replace(/\/+$/, '') + '/cnm-dashboard/v1';
        }
        return '/wp-json/cnm-dashboard/v1';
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

    function restPost(path, bodyObj) {
        var url = getRestRoot() + '/' + String(path).replace(/^\/+/, '');
        return root.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getNonce()
            },
            body: JSON.stringify(bodyObj || {})
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) {
                    throw new Error((data && (data.message || data.error)) || 'Request failed.');
                }
                return data;
            });
        });
    }

    function showStatus(elId, msg, tone) {
        var el = doc.getElementById(elId);
        if (!el) return;
        var label = (root.CNM_I18N && typeof root.CNM_I18N.t === 'function') ? root.CNM_I18N.t(msg) : msg;
        el.textContent = label;
        el.setAttribute('data-tone', tone || 'success');
        el.hidden = false;
    }

    function copyText(text, btnEl, doneLabel) {
        if (!text) return;
        var orig = btnEl ? btnEl.textContent : '';
        function markCopied() {
            if (!btnEl) return;
            var lbl = (root.CNM_I18N && typeof root.CNM_I18N.t === 'function') ? root.CNM_I18N.t(doneLabel || 'Copied') : (doneLabel || 'Copied');
            btnEl.textContent = lbl;
            setTimeout(function () { btnEl.textContent = orig; }, 1800);
        }
        if (root.navigator && root.navigator.clipboard && root.navigator.clipboard.writeText) {
            root.navigator.clipboard.writeText(text).then(markCopied).catch(function () {});
        }
    }

    function wireAccountHub() {
        var hub = doc.getElementById('cnmProfileAccountHub');
        if (!hub) return;
        var isReadOnly = hub.getAttribute('data-read-only') === '1';

        // 1. Accessible 4-tab switching + URL ?tab= sync + ArrowLeft/ArrowRight roving focus
        var tabs = Array.prototype.slice.call(hub.querySelectorAll('[data-acc-tab]'));
        var panes = Array.prototype.slice.call(hub.querySelectorAll('[data-acc-pane]'));

        function activateTab(tabKey, pushUrl) {
            var valid = tabs.some(function (t) { return t.getAttribute('data-acc-tab') === tabKey; });
            var key = valid ? tabKey : 'overview';
            tabs.forEach(function (t) {
                var active = t.getAttribute('data-acc-tab') === key;
                t.classList.toggle('is-active', active);
                t.setAttribute('aria-selected', active ? 'true' : 'false');
                t.setAttribute('tabindex', active ? '0' : '-1');
            });
            panes.forEach(function (p) {
                p.hidden = p.getAttribute('data-acc-pane') !== key;
            });
            if (pushUrl && root.history && root.history.replaceState) {
                try {
                    var u = new URL(root.location.href);
                    u.searchParams.set('tab', key);
                    root.history.replaceState(null, '', u.toString());
                } catch (e) { /* ignore */ }
            }
        }

        // Initial tab from ?tab=
        try {
            var initTab = new URLSearchParams(root.location.search).get('tab');
            if (initTab) activateTab(initTab, false);
        } catch (e) { /* ignore */ }

        tabs.forEach(function (tab, idx) {
            tab.addEventListener('click', function () {
                activateTab(tab.getAttribute('data-acc-tab'), true);
            });
            tab.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                    e.preventDefault();
                    var nextIdx = e.key === 'ArrowRight'
                        ? (idx + 1) % tabs.length
                        : (idx - 1 + tabs.length) % tabs.length;
                    tabs[nextIdx].focus();
                    activateTab(tabs[nextIdx].getAttribute('data-acc-tab'), true);
                }
            });
        });

        // 2. Avatar accent swatch picker
        var activeAccent = hub.getAttribute('data-avatar-theme') || 'gold';
        var avatarPreview = doc.getElementById('cnmAccAvatarPreview');
        var swatches = Array.prototype.slice.call(hub.querySelectorAll('[data-avatar-swatch]'));
        swatches.forEach(function (sw) {
            sw.addEventListener('click', function () {
                if (isReadOnly) return;
                activeAccent = sw.getAttribute('data-avatar-swatch') || 'gold';
                swatches.forEach(function (s) {
                    var act = s === sw;
                    s.classList.toggle('is-active', act);
                    s.setAttribute('aria-pressed', act ? 'true' : 'false');
                });
                if (avatarPreview) avatarPreview.setAttribute('data-accent', activeAccent);
            });
        });

        // 3. Copyable Roll ID & Parent Share Code
        var rollBtn = doc.getElementById('cnmAccCopyRollBtn');
        if (rollBtn) {
            rollBtn.addEventListener('click', function () {
                copyText(rollBtn.getAttribute('data-copy-val') || '', rollBtn, 'Copied');
            });
        }

        var copyCodeBtn = doc.getElementById('cnmAccCopyShareCodeBtn');
        if (copyCodeBtn) {
            copyCodeBtn.addEventListener('click', function () {
                var codeEl = doc.getElementById('cnmAccShareCodeText');
                var rawCode = codeEl ? (codeEl.getAttribute('data-share-code') || codeEl.textContent.trim()) : '';
                copyText(rawCode, copyCodeBtn, 'Copied');
            });
        }

        // 4. Save Profile Identity Form -> POST /student/account/profile
        var saveBtn = doc.getElementById('cnmAccSaveProfileBtn');
        if (saveBtn && !isReadOnly) {
            saveBtn.addEventListener('click', function () {
                var body = {
                    display_name: (doc.getElementById('cnmAccDisplayName') || {}).value || '',
                    nickname: (doc.getElementById('cnmAccNickname') || {}).value || '',
                    avatar_theme: activeAccent,
                    bio_motto: (doc.getElementById('cnmAccBioMotto') || {}).value || '',
                    mobile: (doc.getElementById('cnmAccMobile') || {}).value || '',
                    city_state: (doc.getElementById('cnmAccCityState') || {}).value || '',
                    dream_college: (doc.getElementById('cnmAccDreamCollege') || {}).value || '',
                    target_air: parseInt((doc.getElementById('cnmAccTargetAir') || {}).value || '500', 10) || 500
                };
                saveBtn.disabled = true;
                restPost('student/account/profile', body).then(function () {
                    var cleanName = String(body.display_name || '').trim();
                    if (cleanName) {
                        doc.querySelectorAll('.profile-name, #cnmAccHeroName').forEach(function (n) {
                            n.textContent = cleanName;
                        });
                    }
                    showStatus('cnmAccProfileFeedback', 'Profile updated.', 'success');
                }).catch(function (err) {
                    showStatus('cnmAccProfileFeedback', err.message || 'Could not save profile.', 'error');
                }).finally(function () {
                    saveBtn.disabled = false;
                });
            });
        }

        // 5. Regenerate Parent Observer Share Code -> POST /student/account/share-code/regenerate
        var regenBtn = doc.getElementById('cnmAccRegenShareCodeBtn');
        if (regenBtn && !isReadOnly) {
            regenBtn.addEventListener('click', function () {
                regenBtn.disabled = true;
                restPost('student/account/share-code/regenerate', {}).then(function (data) {
                    var codeEl = doc.getElementById('cnmAccShareCodeText');
                    if (codeEl && data && data.share_code) {
                        var asciiCode = String(data.share_code);
                        codeEl.setAttribute('data-no-i18n', '1');
                        codeEl.setAttribute('data-share-code', asciiCode);
                        codeEl.textContent = asciiCode;
                    }
                    showStatus('cnmAccShareFeedback', 'New parent share code generated.', 'success');
                }).catch(function (err) {
                    showStatus('cnmAccShareFeedback', err.message || 'Could not regenerate code.', 'error');
                }).finally(function () {
                    regenBtn.disabled = false;
                });
            });
        }

        // 6. Security tab: Sign Out Other Devices & Change Password
        var revokeBtn = doc.getElementById('cnmAccRevokeSessionsBtn');
        if (revokeBtn && !isReadOnly) {
            revokeBtn.addEventListener('click', function () {
                revokeBtn.disabled = true;
                restPost('student/settings/sessions/revoke-others', {}).then(function () {
                    var cnt = doc.getElementById('cnmAccSessionCount');
                    if (cnt) cnt.textContent = '1';
                    showStatus('cnmAccSecFeedback', 'Signed out all other devices.', 'success');
                }).catch(function (err) {
                    showStatus('cnmAccSecFeedback', err.message || 'Could not sign out other devices.', 'error');
                }).finally(function () {
                    revokeBtn.disabled = false;
                });
            });
        }

        var passBtn = doc.getElementById('cnmAccChangePassBtn');
        if (passBtn && !isReadOnly) {
            passBtn.addEventListener('click', function () {
                var cur = doc.getElementById('cnmAccCurPass');
                var nw = doc.getElementById('cnmAccNewPass');
                var cf = doc.getElementById('cnmAccConfirmPass');
                var p1 = nw ? nw.value : '';
                var p2 = cf ? cf.value : '';
                if (p1.length < 8) {
                    showStatus('cnmAccPassFeedback', 'New password must be at least 8 characters.', 'error');
                    return;
                }
                if (p1 !== p2) {
                    showStatus('cnmAccPassFeedback', 'New passwords do not match.', 'error');
                    return;
                }
                passBtn.disabled = true;
                restPost('student/settings/password', {
                    current_password: cur ? cur.value : '',
                    new_password: p1
                }).then(function () {
                    if (cur) cur.value = '';
                    if (nw) nw.value = '';
                    if (cf) cf.value = '';
                    showStatus('cnmAccPassFeedback', 'Password updated securely.', 'success');
                }).catch(function (err) {
                    showStatus('cnmAccPassFeedback', err.message || 'Could not update password.', 'error');
                }).finally(function () {
                    passBtn.disabled = false;
                });
            });
        }
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', wireAccountHub);
    } else {
        wireAccountHub();
    }
})(window, document);
