/**
 * CNM Parent Portal v2 — Modular Frontend Controller
 * Zero inline scripts, zero native alert/confirm/prompt dialogs (uses CNMUI).
 */
(function (root, doc) {
    'use strict';

    function getCfg() {
        return (root.CNM_PARENT_CONFIG && typeof root.CNM_PARENT_CONFIG === 'object')
            ? root.CNM_PARENT_CONFIG
            : {};
    }

    function notify(msg, tone) {
        if (root.CNMUI && typeof root.CNMUI.toast === 'function') {
            root.CNMUI.toast(String(msg || ''), tone || 'info');
        }
    }

    function postJson(url, nonce, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce || ''
            },
            body: JSON.stringify(payload || {})
        }).then(function (r) {
            return r.json().then(function (d) {
                return { ok: r.ok, status: r.status, data: d };
            });
        });
    }

    doc.addEventListener('DOMContentLoaded', function () {
        var cfg = getCfg();
        var nonce = cfg.nonce || '';
        var parentBaseUrl = cfg.parentBaseUrl || '/parent';

        // 1. Multi-child switcher
        var childSelect = doc.getElementById('cnmParentChildSwitcher');
        if (childSelect) {
            childSelect.addEventListener('change', function () {
                var nextId = parseInt(childSelect.value, 10);
                if (nextId > 0) {
                    root.location.href = parentBaseUrl + '?child_id=' + encodeURIComponent(String(nextId));
                }
            });
        }

        // 2. Daylight Light Mode toggle (session-only; never mutates student usermeta)
        var themeBtn = doc.getElementById('cnmParentThemeToggle');
        var themeLabel = doc.getElementById('cnmParentThemeLabel');
        function applyParentTheme(theme) {
            var isLight = (theme === 'light');
            doc.documentElement.setAttribute('data-cnm-theme', isLight ? 'light' : 'dark');
            if (themeBtn) themeBtn.setAttribute('aria-pressed', isLight ? 'true' : 'false');
            if (themeLabel) themeLabel.textContent = isLight ? 'Dark Mode' : 'Daylight Mode';
            try { root.sessionStorage.setItem('cnm_parent_theme', isLight ? 'light' : 'dark'); } catch (e) {}
        }
        try {
            var savedTheme = root.sessionStorage.getItem('cnm_parent_theme');
            if (savedTheme === 'light' || savedTheme === 'dark') {
                applyParentTheme(savedTheme);
            }
        } catch (e) {}
        if (themeBtn) {
            themeBtn.addEventListener('click', function () {
                var current = doc.documentElement.getAttribute('data-cnm-theme');
                applyParentTheme(current === 'light' ? 'dark' : 'light');
            });
        }

        // 3. Parent's own UI language preference (independent of child setting)
        if (cfg.parentLang === 'hi') {
            try { root.sessionStorage.setItem('cnm_ui_lang_preview', 'hi'); } catch (e) {}
        }
        var langButtons = doc.querySelectorAll('[data-cnm-lang-btn]');
        langButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var nextLang = btn.getAttribute('data-cnm-lang-btn') === 'hi' ? 'hi' : 'en';
                if (!cfg.langUrl) return;
                postJson(cfg.langUrl, nonce, { lang: nextLang }).then(function (res) {
                    if (res.ok && res.data && res.data.success) {
                        try { root.sessionStorage.setItem('cnm_ui_lang_preview', nextLang); } catch (e) {}
                    }
                }).catch(function () {});
            });
        });

        // 4. Print Weekly Digest
        var printBtn = doc.getElementById('cnmBtnPrintParentDigest');
        if (printBtn) {
            printBtn.addEventListener('click', function () {
                root.print();
            });
        }

        // 5. Sidebar & Mobile Bottom Nav section switching
        function switchSection(target) {
            if (!target) return;
            var allLinks = doc.querySelectorAll('.cnm-sidebar-nav .cnm-nav-link[data-target], .cnm-parent-bottom-btn[data-target]');
            allLinks.forEach(function (el) {
                var active = el.getAttribute('data-target') === target;
                el.classList.toggle('active', active);
                el.classList.toggle('is-active', active);
                if (el.hasAttribute('aria-current')) {
                    el.setAttribute('aria-current', active ? 'page' : 'false');
                }
            });
            doc.querySelectorAll('.cnm-content-page').forEach(function (pane) {
                var show = (pane.id === 'page-' + target);
                pane.classList.toggle('is-hidden', !show);
                pane.classList.toggle('active', show);
                pane.hidden = !show;
            });
            var mainEl = doc.getElementById('main-content');
            if (mainEl && typeof mainEl.scrollIntoView === 'function') {
                mainEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        doc.querySelectorAll('.cnm-sidebar-nav .cnm-nav-link[data-target], .cnm-parent-bottom-btn[data-target]').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                var target = btn.getAttribute('data-target');
                if (!target) return;
                e.preventDefault();
                switchSection(target);
            });
        });

        // 6. Accessible Link Child Modal + 2-Step Onboarding Form
        var linkModal = doc.getElementById('cnmLinkChildModal');
        var openLinkBtn = doc.getElementById('cnmBtnOpenLinkChildModal');
        var closeLinkBtn = doc.getElementById('cnmBtnCloseLinkChildModal');
        var cancelLinkBtn = doc.getElementById('cnmBtnCancelLinkChild');
        var codeInput = doc.getElementById('cnmParentShareCodeInput');
        var releaseTrap = null;

        function openLinkModal() {
            if (!linkModal) return;
            var errEl = doc.getElementById('cnmLinkChildError');
            if (errEl) { errEl.classList.remove('is-visible'); errEl.textContent = ''; }
            linkModal.classList.add('is-open');
            if (root.CNMUI && typeof root.CNMUI.trapFocus === 'function') {
                releaseTrap = root.CNMUI.trapFocus(linkModal);
            }
            if (codeInput) codeInput.focus();
        }
        function closeLinkModal() {
            if (!linkModal) return;
            linkModal.classList.remove('is-open');
            if (typeof releaseTrap === 'function') { releaseTrap(); releaseTrap = null; }
            if (openLinkBtn) openLinkBtn.focus();
        }
        if (openLinkBtn) openLinkBtn.addEventListener('click', openLinkModal);
        if (closeLinkBtn) closeLinkBtn.addEventListener('click', closeLinkModal);
        if (cancelLinkBtn) cancelLinkBtn.addEventListener('click', closeLinkModal);
        if (linkModal) {
            linkModal.addEventListener('click', function (e) {
                if (e.target === linkModal) closeLinkModal();
            });
        }
        doc.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && linkModal && linkModal.classList.contains('is-open')) {
                closeLinkModal();
            }
        });

        function bindLinkForm(formId, errId, btnId) {
            var form = doc.getElementById(formId);
            if (!form) return;
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var codeField = form.querySelector('[name="parent_share_code"]');
                var relField = form.querySelector('[name="relationship_type"]');
                var errEl = doc.getElementById(errId);
                var submitBtn = doc.getElementById(btnId);
                var code = codeField ? codeField.value.trim() : '';
                if (!code) return;
                if (errEl) { errEl.classList.remove('is-visible'); errEl.textContent = ''; }
                if (submitBtn) { submitBtn.disabled = true; }

                postJson(cfg.linkRequestUrl || cfg.linkEndpoint, nonce, {
                    parent_share_code: code,
                    relationship_type: relField ? relField.value : 'Parent',
                    two_step: true
                }).then(function (res) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (res.ok && res.data && res.data.success) {
                        notify(res.data.message || 'Share code submitted!', 'success');
                        if (linkModal && linkModal.classList.contains('is-open')) closeLinkModal();
                        if (res.data.redirect_url) {
                            root.setTimeout(function () { root.location.href = res.data.redirect_url; }, 450);
                        } else {
                            root.setTimeout(function () { root.location.reload(); }, 600);
                        }
                    } else {
                        var msg = (res.data && (res.data.message || res.data.error)) || 'Could not verify share code.';
                        if (errEl) { errEl.textContent = msg; errEl.classList.add('is-visible'); }
                        notify(msg, 'error');
                    }
                }).catch(function () {
                    if (submitBtn) submitBtn.disabled = false;
                    if (errEl) { errEl.textContent = 'Network error verifying share code.'; errEl.classList.add('is-visible'); }
                });
            });
        }
        bindLinkForm('cnmLinkChildForm', 'cnmLinkChildError', 'cnmBtnSubmitLinkChild');
        bindLinkForm('cnmOnboardLinkForm', 'cnmOnboardLinkError', 'cnmBtnOnboardLinkSubmit');

        // 7. Unlink / Revoke Active Child
        var unlinkBtn = doc.getElementById('cnmBtnUnlinkActiveChild');
        if (unlinkBtn) {
            unlinkBtn.addEventListener('click', function () {
                var sid = parseInt(unlinkBtn.getAttribute('data-student-id') || '0', 10);
                if (!sid || !cfg.unlinkUrl) return;
                var proceed = (root.CNMUI && typeof root.CNMUI.confirm === 'function')
                    ? root.CNMUI.confirm('Revoke your Parent Portal link to this student? You will need a new single-use share code to reconnect.', {
                        title: 'Unlink Student Account',
                        confirmText: 'Revoke Link',
                        cancelText: 'Keep Link',
                        tone: 'danger'
                    })
                    : Promise.resolve(true);

                Promise.resolve(proceed).then(function (ok) {
                    if (!ok) return;
                    postJson(cfg.unlinkUrl, nonce, { student_id: sid }).then(function (res) {
                        if (res.ok && res.data && res.data.success) {
                            notify(res.data.message || 'Link revoked.', 'success');
                            root.setTimeout(function () { root.location.href = parentBaseUrl; }, 500);
                        } else {
                            notify((res.data && res.data.message) || 'Could not revoke link.', 'error');
                        }
                    });
                });
            });
        }

        // 8. Request Mentor Callback
        var cbForm = doc.getElementById('cnmParentCallbackForm');
        if (cbForm) {
            cbForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var submitBtn = doc.getElementById('cnmBtnRequestCallback');
                if (submitBtn) submitBtn.disabled = true;
                postJson(cfg.callbackUrl, nonce, {
                    student_id: cfg.activeChildId,
                    reason: (doc.getElementById('cnmCallbackReason') || {}).value || '',
                    preferred_slot: (doc.getElementById('cnmCallbackSlot') || {}).value || '',
                    notes: (doc.getElementById('cnmCallbackNotes') || {}).value || ''
                }).then(function (res) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (res.ok && res.data && res.data.success) {
                        notify(res.data.message || 'Urgent mentor callback queued!', 'success');
                        cbForm.reset();
                        root.setTimeout(function () { root.location.reload(); }, 650);
                    } else {
                        notify((res.data && res.data.message) || 'Could not queue callback.', 'error');
                    }
                }).catch(function () {
                    if (submitBtn) submitBtn.disabled = false;
                    notify('Network error submitting callback request.', 'error');
                });
            });
        }

        // 9. Book PTM / Mentor Meeting
        var ptmForm = doc.getElementById('cnmParentPtmForm');
        if (ptmForm) {
            ptmForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var submitBtn = doc.getElementById('cnmBtnBookPtm');
                if (submitBtn) submitBtn.disabled = true;
                postJson(cfg.ptmUrl, nonce, {
                    student_id: cfg.activeChildId,
                    preferred_date: (doc.getElementById('cnmPtmDate') || {}).value || '',
                    slot_label: (doc.getElementById('cnmPtmSlot') || {}).value || '',
                    topic: (doc.getElementById('cnmPtmTopic') || {}).value || ''
                }).then(function (res) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (res.ok && res.data && res.data.success) {
                        notify(res.data.message || 'PTM meeting requested!', 'success');
                        root.setTimeout(function () { root.location.reload(); }, 650);
                    } else {
                        notify((res.data && res.data.message) || 'Could not book PTM.', 'error');
                    }
                }).catch(function () {
                    if (submitBtn) submitBtn.disabled = false;
                    notify('Network error booking PTM.', 'error');
                });
            });
        }

        // 10. Save Notification Preferences & Run Digest Preview
        var prefsForm = doc.getElementById('cnmParentNotifPrefsForm');
        if (prefsForm) {
            prefsForm.addEventListener('submit', function (e) {
                e.preventDefault();
                postJson(cfg.notifPrefsUrl, nonce, {
                    weekly_digest_email: Boolean((doc.getElementById('cnmPrefDigestEmail') || {}).checked),
                    weekly_digest_whatsapp: Boolean((doc.getElementById('cnmPrefDigestWa') || {}).checked),
                    test_result_alerts: Boolean((doc.getElementById('cnmPrefTestAlerts') || {}).checked),
                    inactivity_alerts: Boolean((doc.getElementById('cnmPrefInactAlerts') || {}).checked)
                }).then(function (res) {
                    if (res.ok && res.data && res.data.success) {
                        notify('Notification preferences saved.', 'success');
                    } else {
                        notify('Could not save preferences.', 'error');
                    }
                });
            });
        }

        var digestBtn = doc.getElementById('cnmBtnSendDigestNow');
        if (digestBtn) {
            digestBtn.addEventListener('click', function () {
                digestBtn.disabled = true;
                postJson(cfg.digestRunUrl, nonce, { student_id: cfg.activeChildId }).then(function (res) {
                    digestBtn.disabled = false;
                    if (res.ok && res.data && res.data.success) {
                        notify('Weekly digest snapshot generated and logged.', 'success');
                        root.setTimeout(function () { root.location.reload(); }, 650);
                    } else {
                        notify('Could not generate digest.', 'error');
                    }
                }).catch(function () {
                    digestBtn.disabled = false;
                });
            });
        }
    });
})(window, document);
