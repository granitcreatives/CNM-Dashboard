/**
 * Student "Who Can See My Data" Panel Controller (Settings -> Privacy)
 * Manages single-use parent share code generation, pending approval/rejection, and link revocation.
 */
(function (root, doc) {
    'use strict';

    function postJson(url, nonce, payload) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce || ''
            },
            body: JSON.stringify(payload || {})
        }).then(function (r) {
            return r.json().then(function (d) { return { ok: r.ok, data: d }; });
        });
    }

    function showMsg(msg, tone) {
        var el = doc.getElementById('cnmWhoSeeFeedback');
        if (el) {
            el.textContent = String(msg || '');
            el.hidden = false;
            el.setAttribute('data-tone', tone || 'info');
        }
        if (root.CNMUI && typeof root.CNMUI.toast === 'function') {
            root.CNMUI.toast(String(msg || ''), tone || 'info');
        }
    }

    doc.addEventListener('DOMContentLoaded', function () {
        var panel = doc.getElementById('who-can-see-my-data');
        if (!panel) return;

        var nonce = panel.getAttribute('data-nonce') || ((root.wpApiSettings && root.wpApiSettings.nonce) || '');
        var genUrl = panel.getAttribute('data-gen-url') || '';
        var baseUrl = panel.getAttribute('data-base-url') || '';
        var codeEl = doc.getElementById('cnmWhoSeeShareCode');

        var genBtn = doc.getElementById('cnmWhoSeeGenCodeBtn');
        if (genBtn && genUrl) {
            genBtn.addEventListener('click', function () {
                genBtn.disabled = true;
                postJson(genUrl, nonce, {}).then(function (res) {
                    genBtn.disabled = false;
                    if (res.ok && res.data && res.data.success) {
                        if (codeEl) codeEl.textContent = res.data.share_code || '';
                        showMsg(res.data.message || 'Single-use code generated.', 'success');
                    } else {
                        showMsg((res.data && res.data.message) || 'Could not generate code.', 'error');
                    }
                }).catch(function () {
                    genBtn.disabled = false;
                    showMsg('Network error generating code.', 'error');
                });
            });
        }

        panel.addEventListener('click', function (e) {
            var target = e.target;
            if (!target || !target.getAttribute) return;

            var approveId = target.getAttribute('data-approve-link-id');
            if (approveId && baseUrl) {
                target.disabled = true;
                postJson(baseUrl + '/' + encodeURIComponent(approveId) + '/approve', nonce, {}).then(function (res) {
                    if (res.ok && res.data && res.data.success) {
                        showMsg(res.data.message || 'Parent link approved.', 'success');
                        root.setTimeout(function () { root.location.reload(); }, 500);
                    } else {
                        target.disabled = false;
                        showMsg((res.data && res.data.message) || 'Approval failed.', 'error');
                    }
                });
                return;
            }

            var rejectId = target.getAttribute('data-reject-link-id');
            if (rejectId && baseUrl) {
                target.disabled = true;
                postJson(baseUrl + '/' + encodeURIComponent(rejectId) + '/reject', nonce, {}).then(function (res) {
                    if (res.ok && res.data && res.data.success) {
                        showMsg(res.data.message || 'Request declined.', 'success');
                        root.setTimeout(function () { root.location.reload(); }, 500);
                    } else {
                        target.disabled = false;
                        showMsg((res.data && res.data.message) || 'Decline failed.', 'error');
                    }
                });
                return;
            }

            var revokeParentId = target.getAttribute('data-revoke-parent-id');
            if (revokeParentId && baseUrl) {
                var proceed = (root.CNMUI && typeof root.CNMUI.confirm === 'function')
                    ? root.CNMUI.confirm('Revoke this parent’s read-only access to your academic overview?', {
                        title: 'Revoke Parent Access',
                        confirmText: 'Revoke Access',
                        cancelText: 'Cancel',
                        tone: 'danger'
                    })
                    : Promise.resolve(true);

                Promise.resolve(proceed).then(function (ok) {
                    if (!ok) return;
                    target.disabled = true;
                    postJson(baseUrl + '/' + encodeURIComponent(revokeParentId) + '/revoke', nonce, { reason: 'Revoked by student' }).then(function (res) {
                        if (res.ok && res.data && res.data.success) {
                            showMsg(res.data.message || 'Parent access revoked.', 'success');
                            root.setTimeout(function () { root.location.reload(); }, 500);
                        } else {
                            target.disabled = false;
                            showMsg((res.data && res.data.message) || 'Revocation failed.', 'error');
                        }
                    });
                });
            }
        });
    });
})(window, document);
