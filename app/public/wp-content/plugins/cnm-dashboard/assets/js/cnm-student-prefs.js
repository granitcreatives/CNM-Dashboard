/**
 * CNM Student Dashboard — Live Preferences Sync Bus & 6-Tab Settings Hub Controller
 *
 * Security & UX Guarantees:
 * - Zero raw HTML string injection (strictly textContent + setAttribute + DOM APIs).
 * - Strictly inline status banners with zero blocking browser dialogs or full-page reloads.
 * - Instant DOM & localStorage sync + CustomEvent('cnm:prefs-changed') + debounced REST POST.
 * - Observer / read-only isolation: preview appearance in sessionStorage only, zero server writes.
 */
(function (root, doc) {
    'use strict';

    if (root.__cnmStudentPrefsBooted) {
        return;
    }
    root.__cnmStudentPrefsBooted = true;

    var SESSION_THEME_KEY = 'cnm_theme_preview';
    var saveTimer = null;
    var statusHideTimer = null;

    function getPayload() {
        return (root.CNM_STUDENT_PREFS && typeof root.CNM_STUDENT_PREFS === 'object')
            ? root.CNM_STUDENT_PREFS
            : {};
    }

    function getPrefs() {
        var payload = getPayload();
        if (!payload.prefs || typeof payload.prefs !== 'object') {
            payload.prefs = { appearance: {}, study_rhythm: {}, tools: {}, notifications: {} };
        }
        payload.prefs.appearance = payload.prefs.appearance || {};
        payload.prefs.study_rhythm = payload.prefs.study_rhythm || {};
        payload.prefs.tools = payload.prefs.tools || {};
        payload.prefs.notifications = payload.prefs.notifications || {};
        return payload.prefs;
    }

    function isReadOnly() {
        var p = getPayload();
        var hub = doc.getElementById('cnmSettingsHub');
        return Boolean(p.isReadOnly || (hub && hub.getAttribute('data-read-only') === '1'));
    }

    function safeSetLocal(k, v) {
        try { root.localStorage.setItem(k, String(v)); } catch (e) { /* ignore */ }
    }

    function safeSetSession(k, v) {
        try { root.sessionStorage.setItem(k, String(v)); } catch (e) { /* ignore */ }
    }

    function safeGetSession(k) {
        try { return root.sessionStorage.getItem(k); } catch (e) { return null; }
    }

    function applyPrefsToDom(prefs) {
        var app = prefs.appearance || {};
        var tools = prefs.tools || {};
        var html = doc.documentElement;
        if (html) {
            if (app.theme === 'light' || app.theme === 'dark') {
                html.setAttribute('data-cnm-theme', app.theme);
            }
            if (app.font_scale) {
                html.setAttribute('data-cnm-font-scale', String(app.font_scale));
            }
            if (app.density) {
                html.setAttribute('data-cnm-density', String(app.density));
            }
            html.setAttribute('data-cnm-motion', app.reduced_motion ? 'reduced' : 'full');
            if (app.dashboard_mode === 'simple' || app.dashboard_mode === 'gamified') {
                html.setAttribute('data-cnm-mode', app.dashboard_mode);
            }
        }

        // Sidebar default collapsed/expanded
        var sidebar = doc.getElementById('cnmSidebar');
        if (sidebar && (app.sidebar_default === 'collapsed' || app.sidebar_default === 'expanded')) {
            sidebar.classList.toggle('is-collapsed', app.sidebar_default === 'collapsed');
        }

        // Mirror legacy localStorage keys for 5R tools
        if (!isReadOnly()) {
            if (typeof tools.playback_speed === 'number' && tools.playback_speed > 0) {
                safeSetLocal('cnm_reconnect_playback_speed', tools.playback_speed);
            }
            if (typeof tools.sound_chimes === 'boolean') {
                safeSetLocal('cnm_dopamine_sound_fx', tools.sound_chimes ? '1' : '0');
                safeSetLocal('cnm_rw_bio_chime', tools.sound_chimes ? '1' : '0');
            }
            var uid = getPayload().studentId || 0;
            if (uid && app.font_scale) {
                var px = app.font_scale === 'xl' ? '18' : (app.font_scale === 'lg' ? '16' : '15');
                safeSetLocal('cnm-hb-fontsize:' + uid, px);
            }
        }

        // Dispatch live sync event for all mounted 5R consumers
        try {
            root.dispatchEvent(new CustomEvent('cnm:prefs-changed', { detail: prefs }));
        } catch (e) { /* ignore */ }
    }

    function showStatus(text, state) {
        var el = doc.getElementById('cnmSettingsSaveStatus');
        if (!el) return;
        var label = (root.CNM_I18N && typeof root.CNM_I18N.t === 'function') ? root.CNM_I18N.t(text) : text;
        el.textContent = label;
        el.setAttribute('data-state', state || 'saved');
        el.hidden = false;
        if (statusHideTimer) clearTimeout(statusHideTimer);
        if (state !== 'saving') {
            statusHideTimer = setTimeout(function () { el.hidden = true; }, 3200);
        }
    }

    function showInlineFeedback(id, msg, tone) {
        var el = doc.getElementById(id);
        if (!el) return;
        var label = (root.CNM_I18N && typeof root.CNM_I18N.t === 'function') ? root.CNM_I18N.t(msg) : msg;
        el.textContent = label;
        el.setAttribute('data-tone', tone || 'success');
        el.hidden = false;
    }

    function restPost(suffix, bodyObj) {
        var payload = getPayload();
        var base = String(payload.restBase || '/wp-json/cnm-dashboard/v1/student/settings').replace(/\/+$/, '');
        var url = suffix ? (base + '/' + suffix.replace(/^\/+/, '')) : base;
        var nonce = String(payload.nonce || (root.wpApiSettings && root.wpApiSettings.nonce) || '');
        return root.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(bodyObj || {})
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) {
                    var errMsg = (data && (data.message || data.error)) || 'Could not save changes.';
                    throw new Error(errMsg);
                }
                return data;
            });
        });
    }

    function schedulePersist(patch) {
        if (isReadOnly()) {
            if (patch && patch.appearance && patch.appearance.theme) {
                safeSetSession(SESSION_THEME_KEY, patch.appearance.theme);
            }
            showStatus('Preview updated', 'saved');
            return;
        }
        showStatus('Saving…', 'saving');
        if (saveTimer) clearTimeout(saveTimer);
        saveTimer = setTimeout(function () {
            restPost('', patch).then(function (data) {
                if (data && data.prefs) {
                    getPayload().prefs = data.prefs;
                    applyPrefsToDom(data.prefs);
                }
                showStatus('✓ Saved', 'saved');
            }).catch(function (err) {
                showStatus(err.message || 'Save failed', 'error');
            });
        }, 180);
    }

    function updateWeeklyTotal() {
        var inputs = doc.querySelectorAll('[data-week-day]');
        var sum = 0;
        for (var i = 0; i < inputs.length; i++) {
            var v = parseFloat(inputs[i].value);
            if (!isNaN(v) && v >= 0) sum += v;
        }
        var badge = doc.getElementById('cnmSetWeeklyTotalBadge');
        if (badge) {
            badge.textContent = sum.toFixed(1) + 'h / week';
        }
    }

    function wireSettingsHub() {
        var hub = doc.getElementById('cnmSettingsHub');
        if (!hub) return;

        // 1. 6-Tab switching
        var tabs = hub.querySelectorAll('[data-set-tab]');
        var panes = hub.querySelectorAll('[data-set-pane]');
        function activateTab(tabKey) {
            for (var i = 0; i < tabs.length; i++) {
                var active = tabs[i].getAttribute('data-set-tab') === tabKey;
                tabs[i].classList.toggle('is-active', active);
                tabs[i].setAttribute('aria-selected', active ? 'true' : 'false');
            }
            for (var j = 0; j < panes.length; j++) {
                panes[j].hidden = panes[j].getAttribute('data-set-pane') !== tabKey;
            }
        }
        hub.addEventListener('click', function (e) {
            var tabBtn = e.target && e.target.closest ? e.target.closest('[data-set-tab]') : null;
            if (tabBtn) {
                e.preventDefault();
                activateTab(tabBtn.getAttribute('data-set-tab'));
                return;
            }

            // Dream preset chips
            var presetBtn = e.target && e.target.closest ? e.target.closest('[data-set-dream-preset]') : null;
            if (presetBtn && !isReadOnly()) {
                var dreamInput = doc.getElementById('cnmSetDreamCollege');
                if (dreamInput) {
                    dreamInput.value = presetBtn.getAttribute('data-set-dream-preset') || '';
                }
                return;
            }

            // Segmented preference buttons
            var segBtn = e.target && e.target.closest ? e.target.closest('[data-pref-group][data-pref-key]') : null;
            if (segBtn) {
                var grp = segBtn.getAttribute('data-pref-group');
                var key = segBtn.getAttribute('data-pref-key');
                var rawVal = segBtn.getAttribute('data-pref-val');
                if (isReadOnly() && grp !== 'appearance') return;

                var val = rawVal;
                if (key === 'default_focus_minutes' || key === 'batch_cap') {
                    val = parseInt(rawVal, 10);
                } else if (key === 'playback_speed') {
                    val = parseFloat(rawVal);
                }

                // Sync sibling buttons
                var parentSeg = segBtn.parentElement;
                if (parentSeg) {
                    var siblings = parentSeg.querySelectorAll('[data-pref-key="' + key + '"]');
                    for (var s = 0; s < siblings.length; s++) {
                        var isAct = siblings[s] === segBtn;
                        siblings[s].classList.toggle('is-active', isAct);
                        siblings[s].setAttribute('aria-pressed', isAct ? 'true' : 'false');
                    }
                }

                var prefs = getPrefs();
                prefs[grp] = prefs[grp] || {};
                prefs[grp][key] = val;
                applyPrefsToDom(prefs);

                var patch = {};
                patch[grp] = {};
                patch[grp][key] = val;
                schedulePersist(patch);
                return;
            }

            // Boolean button (#cnmSettingsSoundFxToggle)
            var boolBtn = e.target && e.target.closest ? e.target.closest('[data-pref-bool-btn]') : null;
            if (boolBtn && !isReadOnly()) {
                var path = String(boolBtn.getAttribute('data-pref-bool-btn') || '').split('.');
                if (path.length === 2) {
                    var curPressed = boolBtn.getAttribute('aria-pressed') === 'true';
                    var nextVal = !curPressed;
                    boolBtn.setAttribute('aria-pressed', nextVal ? 'true' : 'false');
                    boolBtn.textContent = nextVal ? '🔊 Sound FX: ON' : '🔇 Sound FX: OFF';
                    var pr = getPrefs();
                    pr[path[0]] = pr[path[0]] || {};
                    pr[path[0]][path[1]] = nextVal;
                    applyPrefsToDom(pr);
                    var pObj = {};
                    pObj[path[0]] = {};
                    pObj[path[0]][path[1]] = nextVal;
                    schedulePersist(pObj);
                }
                return;
            }

            // Mentor share revoke
            var revokeBtn = e.target && e.target.closest ? e.target.closest('[data-revoke-share]') : null;
            if (revokeBtn && !isReadOnly()) {
                var shareId = revokeBtn.getAttribute('data-revoke-share');
                revokeBtn.disabled = true;
                restPost('mentor-share/revoke', { share_id: shareId }).then(function () {
                    var row = revokeBtn.closest('.cnm-set-share-row');
                    if (row && row.parentNode) row.parentNode.removeChild(row);
                    showStatus('✓ Share revoked', 'saved');
                }).catch(function (err) {
                    revokeBtn.disabled = false;
                    showStatus(err.message || 'Revoke failed', 'error');
                });
                return;
            }
        });

        // 2. Toggle switches, selects, and volume range
        hub.addEventListener('change', function (e) {
            var target = e.target;
            if (!target) return;

            if (target.hasAttribute('data-pref-toggle')) {
                var tPath = String(target.getAttribute('data-pref-toggle')).split('.');
                if (tPath.length === 2 && !isReadOnly()) {
                    var checked = Boolean(target.checked);
                    var prefs = getPrefs();
                    prefs[tPath[0]] = prefs[tPath[0]] || {};
                    prefs[tPath[0]][tPath[1]] = checked;
                    applyPrefsToDom(prefs);
                    var patch = {};
                    patch[tPath[0]] = {};
                    patch[tPath[0]][tPath[1]] = checked;
                    schedulePersist(patch);
                }
            } else if (target.hasAttribute('data-pref-select')) {
                var sPath = String(target.getAttribute('data-pref-select')).split('.');
                if (sPath.length === 2 && !isReadOnly()) {
                    var sVal = target.value;
                    var sPrefs = getPrefs();
                    sPrefs[sPath[0]] = sPrefs[sPath[0]] || {};
                    sPrefs[sPath[0]][sPath[1]] = sVal;
                    applyPrefsToDom(sPrefs);
                    var sPatch = {};
                    sPatch[sPath[0]] = {};
                    sPatch[sPath[0]][sPath[1]] = sVal;
                    schedulePersist(sPatch);
                }
            } else if (target.hasAttribute('data-pref-range')) {
                var rPath = String(target.getAttribute('data-pref-range')).split('.');
                if (rPath.length === 2 && !isReadOnly()) {
                    var rVal = parseInt(target.value, 10) || 0;
                    var readout = doc.getElementById('cnmSetVolumeReadout');
                    if (readout) readout.textContent = String(rVal);
                    var rPrefs = getPrefs();
                    rPrefs[rPath[0]] = rPrefs[rPath[0]] || {};
                    rPrefs[rPath[0]][rPath[1]] = rVal;
                    applyPrefsToDom(rPrefs);
                    var rPatch = {};
                    rPatch[rPath[0]] = {};
                    rPatch[rPath[0]][rPath[1]] = rVal;
                    schedulePersist(rPatch);
                }
            }
        });

        hub.addEventListener('input', function (e) {
            if (e.target && e.target.hasAttribute('data-week-day')) {
                updateWeeklyTotal();
            } else if (e.target && e.target.id === 'cnmSetFocusVolume') {
                var readout = doc.getElementById('cnmSetVolumeReadout');
                if (readout) readout.textContent = String(e.target.value);
            }
        });

        // 3. Explicit Save buttons: Profile & Goal
        var saveProfileBtn = doc.getElementById('cnmSetSaveProfileBtn');
        if (saveProfileBtn && !isReadOnly()) {
            saveProfileBtn.addEventListener('click', function () {
                var nameEl = doc.getElementById('settings_display_name');
                var dreamEl = doc.getElementById('cnmSetDreamCollege');
                var airEl = doc.getElementById('cnmSetTargetAir');
                var tzEl = doc.getElementById('cnmSetTimezone');
                var displayName = nameEl ? nameEl.value.trim() : '';
                var body = {
                    display_name: displayName,
                    dream_college: dreamEl ? dreamEl.value.trim() : '',
                    target_air: airEl ? (parseInt(airEl.value, 10) || 500) : 500,
                    timezone: tzEl ? tzEl.value : 'Asia/Kolkata'
                };
                showStatus('Saving…', 'saving');
                restPost('', body).then(function () {
                    if (displayName) {
                        var nameNodes = doc.querySelectorAll('.profile-name');
                        for (var n = 0; n < nameNodes.length; n++) {
                            nameNodes[n].textContent = displayName;
                        }
                    }
                    showStatus('✓ Saved', 'saved');
                }).catch(function (err) {
                    showStatus(err.message || 'Save failed', 'error');
                });
            });
        }

        // 4. Explicit Save button: Weekly Capacity & Light-Day Floor
        var saveCapBtn = doc.getElementById('cnmSetSaveCapacityBtn');
        if (saveCapBtn && !isReadOnly()) {
            saveCapBtn.addEventListener('click', function () {
                var days = {};
                var dayInputs = hub.querySelectorAll('[data-week-day]');
                for (var i = 0; i < dayInputs.length; i++) {
                    var k = dayInputs[i].getAttribute('data-week-day');
                    days[k] = parseFloat(dayInputs[i].value) || 0;
                }
                var mvdEl = doc.getElementById('cnmSetMvdHours');
                var mvdHours = mvdEl ? (parseFloat(mvdEl.value) || 2.0) : 2.0;
                showStatus('Saving…', 'saving');
                restPost('', {
                    weekly_availability: days,
                    mvd_hours: mvdHours
                }).then(function () {
                    showStatus('✓ Saved', 'saved');
                }).catch(function (err) {
                    showStatus(err.message || 'Save failed', 'error');
                });
            });
        }

        // 5. Security actions: Change Password, Revoke Other Sessions, Reset Defaults
        var passBtn = doc.getElementById('cnmSetChangePassBtn');
        if (passBtn && !isReadOnly()) {
            passBtn.addEventListener('click', function () {
                var cur = doc.getElementById('cnmSetCurPass');
                var nw = doc.getElementById('cnmSetNewPass');
                var cf = doc.getElementById('cnmSetConfirmPass');
                var curV = cur ? cur.value : '';
                var newV = nw ? nw.value : '';
                var cfV = cf ? cf.value : '';
                if (newV.length < 8) {
                    showInlineFeedback('cnmSetPassFeedback', 'New password must be at least 8 characters.', 'error');
                    return;
                }
                if (newV !== cfV) {
                    showInlineFeedback('cnmSetPassFeedback', 'New passwords do not match.', 'error');
                    return;
                }
                passBtn.disabled = true;
                restPost('password', { current_password: curV, new_password: newV }).then(function () {
                    if (cur) cur.value = '';
                    if (nw) nw.value = '';
                    if (cf) cf.value = '';
                    showInlineFeedback('cnmSetPassFeedback', 'Password updated securely.', 'success');
                }).catch(function (err) {
                    showInlineFeedback('cnmSetPassFeedback', err.message || 'Could not update password.', 'error');
                }).finally(function () {
                    passBtn.disabled = false;
                });
            });
        }

        var revokeSessionsBtn = doc.getElementById('cnmSetRevokeSessionsBtn');
        if (revokeSessionsBtn && !isReadOnly()) {
            revokeSessionsBtn.addEventListener('click', function () {
                revokeSessionsBtn.disabled = true;
                restPost('sessions/revoke-others', {}).then(function () {
                    var cnt = doc.getElementById('cnmSetSessionCount');
                    if (cnt) cnt.textContent = '1';
                    showInlineFeedback('cnmSetSecurityFeedback', 'Signed out all other devices.', 'success');
                }).catch(function (err) {
                    showInlineFeedback('cnmSetSecurityFeedback', err.message || 'Could not revoke sessions.', 'error');
                }).finally(function () {
                    revokeSessionsBtn.disabled = false;
                });
            });
        }

        var resetBtn = doc.getElementById('cnmSetResetPrefsBtn');
        if (resetBtn && !isReadOnly()) {
            resetBtn.addEventListener('click', function () {
                resetBtn.disabled = true;
                restPost('reset', {}).then(function (data) {
                    if (data && data.prefs) {
                        getPayload().prefs = data.prefs;
                        applyPrefsToDom(data.prefs);
                    }
                    showInlineFeedback('cnmSetSecurityFeedback', 'Preferences reset to defaults.', 'success');
                    showStatus('✓ Reset to defaults', 'saved');
                }).catch(function (err) {
                    showInlineFeedback('cnmSetSecurityFeedback', err.message || 'Could not reset preferences.', 'error');
                }).finally(function () {
                    resetBtn.disabled = false;
                });
            });
        }
    }

    function boot() {
        var prefs = getPrefs();
        if (isReadOnly()) {
            var previewTheme = safeGetSession(SESSION_THEME_KEY);
            if (previewTheme === 'light' || previewTheme === 'dark') {
                prefs.appearance.theme = previewTheme;
            }
        }
        applyPrefsToDom(prefs);
        wireSettingsHub();
    }

    root.CNM_PREFS_BUS = {
        get: getPrefs,
        apply: function () { applyPrefsToDom(getPrefs()); }
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window, document);
