(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var restNonce = (window.cnm_rest && window.cnm_rest.nonce) ? window.cnm_rest.nonce : '';
        var modal = document.getElementById('cnm-revision-workflow-modal');
        var alertEl = document.getElementById('cnm-wf-alert');
        var lessonIdInput = document.getElementById('cnm-wf-lesson-id');
        var stateBadge = document.getElementById('cnm-wf-state-badge');
        var scheduledInput = document.getElementById('cnm-wf-scheduled-at');
        var summaryInput = document.getElementById('cnm-wf-summary');
        var revListEl = document.getElementById('cnm-wf-revisions-list');
        var closeBtn = document.getElementById('cnm-btn-close-wf-modal');
        var submitReviewBtn = document.getElementById('cnm-btn-wf-submit-review');
        var approvePublishBtn = document.getElementById('cnm-btn-wf-approve-publish');
        var publishDueBtn = document.getElementById('cnm-btn-publish-due-scheduled');

        function headers() {
            return { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce };
        }

        function esc(val) {
            return String(val === null || val === undefined ? '' : val)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function showAlert(msg, isError) {
            if (!alertEl) return;
            alertEl.textContent = msg;
            alertEl.className = 'cnm-cur-alert ' + (isError ? 'is-error' : 'is-success');
            alertEl.classList.remove('cnm-u-hidden');
        }

        function setStateBadge(state) {
            if (!stateBadge) return;
            var s = String(state || 'draft').toLowerCase();
            stateBadge.textContent = s.toUpperCase();
            stateBadge.className = 'cnm-status-toggle-btn ' + (s === 'published' ? 'is-published' : 'is-draft');
        }

        function loadRevisions(lessonId) {
            if (!revListEl || !lessonId) return;
            revListEl.textContent = 'Loading revision snapshots...';
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/revisions/lesson/' + encodeURIComponent(lessonId), {
                headers: { 'X-WP-Nonce': restNonce }
            }).then(function (r) { return r.json(); }).then(function (data) {
                var revs = (data && Array.isArray(data.revisions)) ? data.revisions : [];
                if (!revs.length) {
                    revListEl.textContent = 'No snapshots captured yet. Submit for review or save content to capture v1.';
                    return;
                }
                revListEl.innerHTML = revs.map(function (rev) {
                    return '<div class="cnm-wf-rev-row">'
                        + '<div><strong>v' + esc(rev.version_number) + '</strong> &middot; '
                        + '<span class="cnm-badge-stream">' + esc(String(rev.workflow_state || 'draft').toUpperCase()) + '</span> '
                        + '<span>' + esc(rev.change_summary || '') + '</span>'
                        + '<div class="cnm-pr-metric-note">' + esc(rev.created_at || '') + '</div></div>'
                        + '<button type="button" class="cnm-adm-btn-ghost cnm-wf-rollback-btn" data-revision-id="' + esc(rev.id) + '">Rollback</button>'
                        + '</div>';
                }).join('');
            }).catch(function () {
                revListEl.textContent = 'Unable to load revisions.';
            });
        }

        document.addEventListener('click', function (e) {
            var wfBtn = e.target.closest('.cnm-btn-lesson-workflow');
            if (wfBtn && modal) {
                var lid = wfBtn.getAttribute('data-lesson-id') || '';
                var title = wfBtn.getAttribute('data-lesson-title') || '';
                var state = wfBtn.getAttribute('data-workflow-state') || 'draft';
                var sched = wfBtn.getAttribute('data-scheduled-at') || '';
                if (lessonIdInput) lessonIdInput.value = lid;
                if (alertEl) alertEl.classList.add('cnm-u-hidden');
                var sub = document.getElementById('cnm-wf-lesson-subtitle');
                if (sub) sub.textContent = 'Lesson #' + lid + ': ' + title;
                setStateBadge(state);
                if (scheduledInput) scheduledInput.value = sched ? sched.replace(' ', 'T').slice(0, 16) : '';
                modal.classList.remove('cnm-u-hidden');
                modal.style.display = 'flex';
                loadRevisions(lid);
                return;
            }

            var rbBtn = e.target.closest('.cnm-wf-rollback-btn');
            if (rbBtn) {
                var revId = rbBtn.getAttribute('data-revision-id');
                if (!revId) return;
                rbBtn.disabled = true;
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/revisions/' + encodeURIComponent(revId) + '/rollback', {
                    method: 'POST',
                    headers: headers(),
                    body: '{}'
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.success) {
                        showAlert('Rolled back to v' + d.restored_ver + '.', false);
                        if (lessonIdInput && lessonIdInput.value) loadRevisions(lessonIdInput.value);
                    } else {
                        showAlert((d && d.error) || 'Rollback failed.', true);
                    }
                }).catch(function () {
                    showAlert('Rollback request failed.', true);
                }).finally(function () { rbBtn.disabled = false; });
            }
        });

        if (closeBtn && modal) {
            closeBtn.addEventListener('click', function () {
                modal.classList.add('cnm-u-hidden');
                modal.style.display = 'none';
            });
        }

        if (submitReviewBtn) {
            submitReviewBtn.addEventListener('click', function () {
                var lid = lessonIdInput ? lessonIdInput.value : '';
                if (!lid) return;
                submitReviewBtn.disabled = true;
                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + encodeURIComponent(lid) + '/submit-review', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({ summary: summaryInput ? summaryInput.value : '' })
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.success) {
                        setStateBadge('review');
                        showAlert('Lesson submitted for editorial review (snapshot captured).', false);
                        loadRevisions(lid);
                    } else {
                        showAlert((d && d.error) || 'Failed to submit for review.', true);
                    }
                }).finally(function () { submitReviewBtn.disabled = false; });
            });
        }

        if (approvePublishBtn) {
            approvePublishBtn.addEventListener('click', function () {
                var lid = lessonIdInput ? lessonIdInput.value : '';
                if (!lid) return;
                var sched = scheduledInput && scheduledInput.value ? scheduledInput.value.replace('T', ' ') + ':00' : null;
                approvePublishBtn.disabled = true;
                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + encodeURIComponent(lid) + '/approve-publish', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        scheduled_publish_at: sched,
                        summary: summaryInput ? summaryInput.value : ''
                    })
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.success) {
                        setStateBadge(d.workflow_state || 'published');
                        showAlert(sched ? ('Approved & scheduled for ' + sched) : 'Lesson approved & published.', false);
                        loadRevisions(lid);
                    } else {
                        var msg = (d && Array.isArray(d.validation_errors)) ? d.validation_errors.join(' ') : ((d && d.error) || 'Approval failed.');
                        showAlert(msg, true);
                    }
                }).finally(function () { approvePublishBtn.disabled = false; });
            });
        }

        if (publishDueBtn) {
            publishDueBtn.addEventListener('click', function () {
                publishDueBtn.disabled = true;
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/publish-scheduled', {
                    method: 'POST',
                    headers: headers(),
                    body: '{}'
                }).then(function (r) { return r.json(); }).then(function (d) {
                    var cnt = (d && Array.isArray(d.published_ids)) ? d.published_ids.length : 0;
                    if (window.CNMUI && window.CNMUI.toast) {
                        window.CNMUI.toast('Scheduled publish check: ' + cnt + ' lesson(s) published.', 'success');
                    }
                }).finally(function () { publishDueBtn.disabled = false; });
            });
        }
    });
})();
