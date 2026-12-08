/**
 * CNM Admin Modules — Consolidated Client Runtime for Admin Consoles
 *
 * Modules (each self-guards on its bootstrap element):
 * 1. Admin OS pre-paint theme & rail bootstrap (#cnm-admin-os-boot)
 * 2. Beta Operations (#cnm-beta-bootstrap)
 * 3. Live Sessions Console (#cnm-live-sessions-bootstrap)
 * 4. 28-Check Production Launch Preflight (#cnm-preflight-boot)
 * 5. Mentorship Loop & Cohort Oversight (#cnm-mentoring-boot)
 * 6. CRM Identity & Workbook Import Manager (#cnm-identities-bootstrap)
 * 7. RECONNECT 7-Tab Authoring Pipeline (#cnm-authoring-bootstrap)
 */
(function () {
    'use strict';

    /* ----------------------------------------------------------------------
       1. Admin OS Pre-Paint Theme & Rail Init (must execute synchronously)
       ---------------------------------------------------------------------- */
    if (document.getElementById('cnm-admin-os-boot')) {
        var docEl = document.documentElement;
        docEl.classList.add('has-cnm-admin-os');
        try {
            var savedTheme = localStorage.getItem('cnm_admin_os_theme');
            docEl.setAttribute('data-cnm-admin-theme', (savedTheme === 'light' || savedTheme === 'dark') ? savedTheme : 'dark');
            if (localStorage.getItem('cnm_admin_os_rail') === 'collapsed') {
                docEl.setAttribute('data-cnm-rail-collapsed', '1');
            } else {
                docEl.removeAttribute('data-cnm-rail-collapsed');
            }
        } catch (e) {
            docEl.setAttribute('data-cnm-admin-theme', 'dark');
        }
    }

    function onDomReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function escHtml(str) {
        if (str === null || str === undefined) {
            return '';
        }
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function readJsonScript(id) {
        var el = document.getElementById(id);
        if (!el) {
            return null;
        }
        try {
            return JSON.parse(el.textContent || 'null');
        } catch (e) {
            return null;
        }
    }

    /* ----------------------------------------------------------------------
       2. Beta Operations Console
       ---------------------------------------------------------------------- */
    function initBetaOperations() {
        var bootEl = document.getElementById('cnm-beta-bootstrap');
        if (!bootEl) {
            return;
        }
        var nonce = bootEl.getAttribute('data-nonce') || '';
        var apiBase = bootEl.getAttribute('data-api-base') || '';

        function loadBetaStats() {
            fetch(apiBase + '/admin/beta-stats', { headers: { 'X-WP-Nonce': nonce } })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success || !res.summary) {
                        return;
                    }
                    var s = res.summary;
                    var elTotal = document.getElementById('statTotalStudents');
                    var elFb = document.getElementById('statTotalFeedback');
                    var elErr = document.getElementById('statTotalErrors');
                    if (elTotal) elTotal.textContent = s.total_students || '0';
                    if (elFb) elFb.textContent = s.total_feedback || '0';
                    if (elErr) elErr.textContent = s.total_errors || '0';

                    var fbList = document.getElementById('cnmFeedbackList');
                    if (fbList) {
                        fbList.innerHTML = '';
                        if (s.recent_feedback && s.recent_feedback.length > 0) {
                            s.recent_feedback.forEach(function (fb) {
                                var item = document.createElement('div');
                                item.className = 'cnm-beta-feed-item';
                                item.innerHTML =
                                    '<div class="cnm-u-flex cnm-u-justify-between cnm-u-font-bold cnm-text-primary cnm-u-mb-1">' +
                                        '<span>' + escHtml(fb.display_name || ('Student #' + fb.student_id)) + '</span>' +
                                        '<span class="cnm-text-gold cnm-u-text-10">' + escHtml(fb.feedback_type) + '</span>' +
                                    '</div>' +
                                    '<div class="cnm-text-secondary cnm-u-mb-1">' + escHtml(fb.comment) + '</div>' +
                                    '<div class="cnm-text-muted cnm-u-text-10">Page: ' + escHtml(fb.page_context) + ' · ' + escHtml(fb.created_at) + '</div>';
                                fbList.appendChild(item);
                            });
                        } else {
                            fbList.innerHTML = '<div class="cnm-text-body cnm-text-muted">No student feedback submissions yet.</div>';
                        }
                    }

                    var errList = document.getElementById('cnmErrorList');
                    if (errList) {
                        errList.innerHTML = '';
                        if (s.recent_errors && s.recent_errors.length > 0) {
                            s.recent_errors.forEach(function (err) {
                                var item = document.createElement('div');
                                item.className = 'cnm-beta-feed-item cnm-beta-feed-item--error';
                                item.innerHTML =
                                    '<div class="cnm-u-flex cnm-u-justify-between cnm-u-font-bold cnm-text-error cnm-u-mb-1">' +
                                        '<span>' + escHtml(err.error_type) + '</span>' +
                                        '<span class="cnm-text-muted cnm-u-text-10">' + escHtml(err.created_at) + '</span>' +
                                    '</div>' +
                                    '<div class="cnm-text-secondary">' + escHtml(err.message) + '</div>';
                                errList.appendChild(item);
                            });
                        } else {
                            errList.innerHTML = '<div class="cnm-text-body cnm-text-muted">Zero system errors logged. Platform is stable.</div>';
                        }
                    }
                })
                .catch(function () {});
        }

        var reportBtn = document.getElementById('cnmGenerateReportBtn');
        if (reportBtn) {
            reportBtn.addEventListener('click', function () {
                fetch(apiBase + '/admin/generate-report', { headers: { 'X-WP-Nonce': nonce } })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res.report && window.CNMUI && typeof window.CNMUI.alert === 'function') {
                            var summary = 'Title: ' + res.report.title +
                                '\nStudents Onboarded: ' + res.report.cohort_count +
                                '\nFeedback Count: ' + res.report.feedback_submissions +
                                '\nErrors Logged: ' + res.report.system_errors_logged;
                            window.CNMUI.alert(summary, { title: 'Beta Review Report Generated', tone: 'success', okText: 'Close' });
                        }
                    })
                    .catch(function () {});
            });
        }

        loadBetaStats();
    }

    /* ----------------------------------------------------------------------
       3. Live Sessions & Webinars Console
       ---------------------------------------------------------------------- */
    function initLiveSessions() {
        var bootEl = document.getElementById('cnm-live-sessions-bootstrap');
        if (!bootEl) {
            return;
        }
        var restNonce = bootEl.getAttribute('data-nonce') || '';
        var activeSessions = [];
        var currentRosterSessionId = 0;

        function showAlert(msg, isError) {
            var el = document.getElementById('adminLiveAlert');
            if (!el) return;
            el.classList.remove('cnm-u-hidden', 'cnm-live-alert--error');
            el.classList.add('cnm-live-alert');
            if (isError) {
                el.classList.add('cnm-live-alert--error');
            }
            el.style.display = 'block';
            el.textContent = msg;
            setTimeout(function () { el.style.display = 'none'; }, 4000);
        }

        function toggleCreateForm() {
            var el = document.getElementById('createSessionCard');
            if (el) {
                el.style.display = el.style.display === 'none' ? 'block' : 'none';
            }
        }

        function renderSessionsTable(sessions) {
            var tbody = document.getElementById('sessionsTableBody');
            if (!tbody) return;
            if (!sessions || sessions.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="cnm-p-6 cnm-u-text-center cnm-u-color-muted">No live sessions found.</td></tr>';
                return;
            }
            var html = '';
            sessions.forEach(function (s) {
                var statusCls = s.status === 'scheduled' ? 'is-scheduled' : ((s.status === 'live' || s.status === 'completed') ? 'is-active' : 'is-cancelled');
                var capText = s.capacity > 0 ? (s.registered_count + ' / ' + s.capacity) : (s.registered_count + ' (Unlimited)');
                if (s.is_full) capText += ' <span class="cnm-text-error cnm-fs-xs cnm-u-font-bold">[FULL]</span>';
                html += '<tr class="cnm-border-b">' +
                    '<td class="cnm-pad-card-sm cnm-u-font-bold cnm-u-color-primary">' + escHtml(s.title) + '<div class="cnm-fs-xs cnm-u-color-muted cnm-fw-normal">ID #' + s.id + ' • ' + escHtml(s.meeting_provider) + '</div></td>' +
                    '<td class="cnm-pad-card-sm"><span class="cnm-bg-elevated cnm-pad-badge cnm-radius-xs cnm-fs-xs cnm-u-font-semi">' + escHtml(String(s.program_slug || '').toUpperCase()) + '</span>' + (s.batch_id ? '<div class="cnm-fs-xs cnm-u-color-muted cnm-mt-1">' + escHtml(s.batch_id) + '</div>' : '') + '</td>' +
                    '<td class="cnm-pad-card-sm cnm-fs-sm">' + escHtml(s.tutor_name) + '</td>' +
                    '<td class="cnm-pad-card-sm cnm-fs-sm">' + escHtml(s.formatted_session_time) + '<div class="cnm-fs-xs cnm-u-color-muted">(' + escHtml(s.timezone) + ')</div></td>' +
                    '<td class="cnm-pad-card-sm cnm-fs-sm cnm-u-font-semi">' + capText + '</td>' +
                    '<td class="cnm-pad-card-sm"><span class="cnm-live-badge ' + statusCls + '">' + escHtml(String(s.status || '').toUpperCase()) + '</span></td>' +
                    '<td class="cnm-pad-card-sm cnm-u-text-right cnm-nowrap">' +
                        '<button type="button" id="btnOpenRoster_' + s.id + '" onclick="openRosterModal(' + s.id + ')" class="button button-small cnm-mr-1">Roster</button>' +
                        '<button type="button" id="btnEditSession_' + s.id + '" onclick="openEditModal(' + s.id + ')" class="button button-small cnm-mr-1">Edit</button>' +
                        '<button type="button" id="btnPublishRecording_' + s.id + '" onclick="openRecordingModal(' + s.id + ')" class="button button-small cnm-mr-1">Rec</button>' +
                        (s.status !== 'cancelled' ? '<button type="button" id="btnCancelSession_' + s.id + '" onclick="openCancelModal(' + s.id + ')" class="button button-small button-link-delete cnm-text-error">Cancel</button>' : '') +
                    '</td>' +
                '</tr>';
            });
            tbody.innerHTML = html;
        }

        async function loadSessions() {
            var progEl = document.getElementById('filterProgram');
            var program = progEl ? progEl.value : '';
            var url = '/wp-json/cnm-dashboard/v1/live-sessions/admin';
            if (program) url += '?program_slug=' + encodeURIComponent(program);

            try {
                var res = await fetch(url, { headers: { 'X-WP-Nonce': restNonce } });
                var data = await res.json();
                activeSessions = data.sessions || [];
                renderSessionsTable(activeSessions);
            } catch (e) {
                var tbody = document.getElementById('sessionsTableBody');
                if (tbody) tbody.innerHTML = '<tr><td colspan="7" class="cnm-p-4 cnm-text-error">Failed to load sessions.</td></tr>';
            }
        }

        async function handleCreateSession(e) {
            e.preventDefault();
            var btn = document.getElementById('btnSubmitCreateSession');
            btn.disabled = true;
            btn.textContent = 'Scheduling...';

            var payload = {
                title: document.getElementById('cs_title').value,
                program_slug: document.getElementById('cs_program').value,
                batch_id: document.getElementById('cs_batch').value.trim() || null,
                tutor_id: parseInt(document.getElementById('cs_tutor').value, 10),
                meeting_provider: document.getElementById('cs_provider').value,
                capacity: parseInt(document.getElementById('cs_capacity').value, 10) || 0,
                meeting_link: document.getElementById('cs_link').value,
                meeting_id: document.getElementById('cs_meeting_id').value.trim() || null,
                meeting_passcode: document.getElementById('cs_passcode').value.trim() || null,
                start_time: document.getElementById('cs_start_time').value,
                end_time: document.getElementById('cs_end_time').value,
                timezone: document.getElementById('cs_timezone').value,
                description: document.getElementById('cs_description').value.trim() || null
            };

            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify(payload)
                });
                var data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Failed to create session.');

                showAlert('Session scheduled successfully!', false);
                document.getElementById('createSessionForm').reset();
                toggleCreateForm();
                loadSessions();
            } catch (err) {
                showAlert(err.message, true);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Schedule Session';
            }
        }

        function renderRoster(registrations) {
            var tbody = document.getElementById('rosterTableBody');
            if (!tbody) return;
            if (!registrations || registrations.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="cnm-p-5 cnm-u-text-center cnm-u-color-muted">No registered students yet.</td></tr>';
                return;
            }
            var html = '';
            registrations.forEach(function (r) {
                var isAtt = (r.attended === 1 || r.attended === '1' || r.attended === true);
                html += '<tr class="cnm-border-b">' +
                    '<td class="cnm-p-2 cnm-u-font-bold">' + escHtml(r.display_name) + ' <span class="cnm-fs-xs cnm-u-color-muted cnm-fw-normal">(#' + r.student_id + ')</span></td>' +
                    '<td class="cnm-p-2 cnm-fs-sm">' + escHtml(r.user_email) + (r.phone_number ? '<br>' + escHtml(r.phone_number) : '') + '</td>' +
                    '<td class="cnm-p-2 cnm-fs-xs cnm-u-color-muted">' + escHtml(String(r.registered_at || '').substr(0, 16)) + '</td>' +
                    '<td class="cnm-p-2 cnm-u-text-center">' +
                        '<input type="checkbox" id="att_check_' + r.student_id + '" ' + (isAtt ? 'checked' : '') + ' class="cnm-transition-transform cnm-u-cursor-pointer">' +
                    '</td>' +
                    '<td class="cnm-p-2"><input type="number" id="att_dur_' + r.student_id + '" value="' + (r.duration_minutes || '') + '" placeholder="min" class="cnm-w-avatar-lg cnm-p-1 cnm-fs-sm cnm-border cnm-radius-xs"></td>' +
                    '<td class="cnm-p-2"><input type="text" id="att_notes_' + r.student_id + '" value="" placeholder="Notes" class="cnm-w-sm cnm-p-1 cnm-fs-sm cnm-border cnm-radius-xs"></td>' +
                    '<td class="cnm-p-2 cnm-u-text-right">' +
                        '<button type="button" id="btnMarkAtt_' + r.student_id + '" onclick="saveAttendanceRow(' + r.student_id + ')" class="button button-small cnm-u-font-semi">Save</button>' +
                    '</td>' +
                '</tr>';
            });
            tbody.innerHTML = html;
        }

        async function openRosterModal(sessionId) {
            currentRosterSessionId = sessionId;
            document.getElementById('rosterModal').style.display = 'flex';
            document.getElementById('rosterTableBody').innerHTML = '<tr><td colspan="7" class="cnm-p-4 cnm-u-text-center">Loading roster...</td></tr>';
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + sessionId, {
                    headers: { 'X-WP-Nonce': restNonce }
                });
                var session = await res.json();
                document.getElementById('rosterModalTitle').textContent = 'Roster: ' + session.title;
                renderRoster(session.registrations || []);
            } catch (e) {
                document.getElementById('rosterTableBody').innerHTML = '<tr><td colspan="7" class="cnm-p-4 cnm-text-error">Failed to load roster.</td></tr>';
            }
        }

        async function saveAttendanceRow(studentId) {
            var checkEl = document.getElementById('att_check_' + studentId);
            var durEl = document.getElementById('att_dur_' + studentId);
            var notesEl = document.getElementById('att_notes_' + studentId);
            var btn = document.getElementById('btnMarkAtt_' + studentId);
            btn.disabled = true;
            btn.textContent = 'Saving...';

            var payload = {
                student_id: studentId,
                attended: checkEl.checked ? 1 : 0,
                duration_minutes: parseInt(durEl.value, 10) || 0,
                notes: notesEl.value.trim() || null
            };
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + currentRosterSessionId + '/attendance', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify(payload)
                });
                var data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Failed to save attendance.');
                btn.textContent = 'Saved';
                setTimeout(function () { btn.disabled = false; btn.textContent = 'Save'; }, 1500);
            } catch (e) {
                if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to save attendance.', 'error');
                else showAlert(e.message || 'Failed to save attendance.', true);
                btn.disabled = false;
                btn.textContent = 'Save';
            }
        }

        function closeRosterModal() { document.getElementById('rosterModal').style.display = 'none'; }

        function openEditModal(sessionId) {
            var s = activeSessions.find(function (x) { return x.id === sessionId; });
            if (!s) return;
            document.getElementById('edit_session_id').value = s.id;
            document.getElementById('edit_title').value = s.title;
            document.getElementById('edit_link').value = s.meeting_link;
            document.getElementById('edit_capacity').value = s.capacity;
            document.getElementById('edit_start_time').value = s.start_time_wall ? s.start_time_wall.substr(0, 16) : (s.start_time_utc ? s.start_time_utc.substr(0, 16) : '');
            document.getElementById('edit_end_time').value = s.end_time_wall ? s.end_time_wall.substr(0, 16) : (s.end_time_utc ? s.end_time_utc.substr(0, 16) : '');
            document.getElementById('editModal').style.display = 'flex';
        }

        function closeEditModal() { document.getElementById('editModal').style.display = 'none'; }

        async function submitEditSession() {
            var id = document.getElementById('edit_session_id').value;
            var btn = document.getElementById('btnSaveEditSession');
            btn.disabled = true;
            btn.textContent = 'Saving...';
            var payload = {
                title: document.getElementById('edit_title').value,
                meeting_link: document.getElementById('edit_link').value,
                capacity: parseInt(document.getElementById('edit_capacity').value, 10) || 0,
                start_time: document.getElementById('edit_start_time').value,
                end_time: document.getElementById('edit_end_time').value
            };
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + id, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify(payload)
                });
                var data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Failed to update session.');
                showAlert('Session updated and rescheduled successfully.', false);
                closeEditModal();
                loadSessions();
            } catch (e) {
                if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to update session.', 'error');
                else showAlert(e.message || 'Failed to update session.', true);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Save Changes';
            }
        }

        function openCancelModal(sessionId) {
            document.getElementById('cancel_session_id').value = sessionId;
            document.getElementById('cancel_reason').value = '';
            document.getElementById('cancelModal').style.display = 'flex';
        }

        function closeCancelModal() { document.getElementById('cancelModal').style.display = 'none'; }

        async function submitCancelSession() {
            var id = document.getElementById('cancel_session_id').value;
            var reason = document.getElementById('cancel_reason').value.trim();
            if (!reason) {
                if (window.CNMUI) window.CNMUI.toast('Cancellation reason is required.', 'warning');
                else showAlert('Cancellation reason is required.', true);
                return;
            }
            var btn = document.getElementById('btnConfirmCancelSession');
            btn.disabled = true;
            btn.textContent = 'Cancelling...';
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + id + '/cancel', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify({ reason: reason })
                });
                var data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Failed to cancel session.');
                showAlert('Session cancelled and notifications queued.', false);
                closeCancelModal();
                loadSessions();
            } catch (e) {
                if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to cancel session.', 'error');
                else showAlert(e.message || 'Failed to cancel session.', true);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Confirm Cancellation';
            }
        }

        function openRecordingModal(sessionId) {
            var s = activeSessions.find(function (x) { return x.id === sessionId; });
            if (!s) return;
            document.getElementById('rec_session_id').value = s.id;
            document.getElementById('rec_url').value = s.recording_url || '';
            document.getElementById('rec_passcode').value = s.recording_passcode || '';
            document.getElementById('rec_resources').value = s.resources ? JSON.stringify(s.resources) : '';
            document.getElementById('recordingModal').style.display = 'flex';
        }

        function closeRecordingModal() { document.getElementById('recordingModal').style.display = 'none'; }

        async function submitRecording() {
            var id = document.getElementById('rec_session_id').value;
            var btn = document.getElementById('btnSaveRecording');
            btn.disabled = true;
            var resources = null;
            var resRaw = document.getElementById('rec_resources').value.trim();
            if (resRaw) {
                try {
                    resources = JSON.parse(resRaw);
                } catch (_) {
                    resources = [{ title: 'Learning Resource', url: resRaw, type: 'link' }];
                }
            }
            var payload = {
                recording_url: document.getElementById('rec_url').value.trim() || null,
                recording_passcode: document.getElementById('rec_passcode').value.trim() || null,
                resources: resources
            };
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/live-sessions/admin/' + id + '/recording', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify(payload)
                });
                var data = await res.json();
                if (!res.ok) throw new Error(data.error || 'Failed to update recording.');
                showAlert('Recording & resources published successfully.', false);
                closeRecordingModal();
                loadSessions();
            } catch (e) {
                if (window.CNMUI) window.CNMUI.toast(e.message || 'Failed to update recording.', 'error');
                else showAlert(e.message || 'Failed to update recording.', true);
            } finally {
                btn.disabled = false;
            }
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (document.getElementById('rosterModal') && document.getElementById('rosterModal').style.display !== 'none') closeRosterModal();
            if (document.getElementById('editModal') && document.getElementById('editModal').style.display !== 'none') closeEditModal();
            if (document.getElementById('cancelModal') && document.getElementById('cancelModal').style.display !== 'none') closeCancelModal();
            if (document.getElementById('recordingModal') && document.getElementById('recordingModal').style.display !== 'none') closeRecordingModal();
        });

        window.toggleCreateForm = toggleCreateForm;
        window.loadSessions = loadSessions;
        window.handleCreateSession = handleCreateSession;
        window.openRosterModal = openRosterModal;
        window.closeRosterModal = closeRosterModal;
        window.saveAttendanceRow = saveAttendanceRow;
        window.openEditModal = openEditModal;
        window.closeEditModal = closeEditModal;
        window.submitEditSession = submitEditSession;
        window.openCancelModal = openCancelModal;
        window.closeCancelModal = closeCancelModal;
        window.submitCancelSession = submitCancelSession;
        window.openRecordingModal = openRecordingModal;
        window.closeRecordingModal = closeRecordingModal;
        window.submitRecording = submitRecording;

        loadSessions();
    }

    /* ----------------------------------------------------------------------
       4. 28-Check Production Launch Preflight Console
       ---------------------------------------------------------------------- */
    function initPreflightConsole() {
        var boot = readJsonScript('cnm-preflight-boot');
        if (!boot || !document.getElementById('cnmPreflightConsole')) {
            return;
        }
        var restUrl = boot.restUrl || '/wp-json/cnm-dashboard/v1/ops/preflight';
        var restNonce = boot.nonce || (window.wpApiSettings && window.wpApiSettings.nonce) || '';
        var activeFilter = 'all';

        var GROUP_META = {
            database:    { title: 'Database & Schema Parity', subtitle: 'MySQL connectivity & TableInstaller schema sync' },
            commerce:    { title: 'Commerce & Razorpay', subtitle: 'Live/test gateway mode, API credentials & webhook HMAC' },
            legal_gst:   { title: 'Indian 18% GST & Legal', subtitle: 'Supplier state, 15-char GSTIN & registered entity name' },
            media:       { title: 'Media CDN & Signed HLS', subtitle: 'Cloudflare Stream / Bunny Stream / S3 HLS signing' },
            messaging:   { title: 'WhatsApp & Mobile OTP', subtitle: 'Transactional notifications & OTP delivery adapters' },
            auth_crypto: { title: 'Auth & AES-256-GCM Crypto', subtitle: 'Dedicated 32-byte encryption key & Google OAuth PKCE' },
            operations:  { title: 'Operational Queues', subtitle: 'Failed transactional outbox & order reconciliation queue' },
            runtime:     { title: 'Runtime, Hardening & TLS', subtitle: 'Required PHP extensions, debug flags, OS cron & HTTPS' }
        };

        var CONFIG_SNIPPETS = {
            commerce_gateway_mode: "// Commerce gateway mode (\"live\" in production, \"test\" in staging)\ndefine('CNM_COMMERCE_GATEWAY_MODE', 'live');",
            commerce_key_id: "// Razorpay live Key ID\ndefine('CNM_COMMERCE_KEY_ID', 'rzp_live_REPLACE_WITH_KEY_ID');",
            commerce_key_secret: "// Razorpay live Key Secret\ndefine('CNM_COMMERCE_KEY_SECRET', 'REPLACE_WITH_RAZORPAY_KEY_SECRET');",
            commerce_webhook_secret: "// Razorpay Webhook HMAC Secret\ndefine('CNM_COMMERCE_WEBHOOK_SECRET', 'REPLACE_WITH_RAZORPAY_WEBHOOK_SECRET');",
            gst_supplier_state: "// Registered Indian GST supplier state (CGST/SGST vs IGST)\ndefine('CNM_SUPPLIER_STATE', 'Maharashtra');",
            gst_supplier_gstin: "// 15-character registered Indian GSTIN\ndefine('CNM_SUPPLIER_GSTIN', 'REPLACE_WITH_15_CHAR_GSTIN');",
            gst_supplier_legal_name: "// Registered legal entity name for GST tax invoices\ndefine('CNM_SUPPLIER_LEGAL_NAME', 'REPLACE_WITH_REGISTERED_LEGAL_NAME');",
            media_provider: "// Cloud HLS streaming provider (\"cloudflare_stream\", \"bunny_stream\", or \"s3_hls\")\ndefine('CNM_MEDIA_PROVIDER', 'cloudflare_stream');",
            media_provider_credentials: "// Cloud HLS signing credentials (Cloudflare Stream example)\ndefine('CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN', 'customer-REPLACE_ME.cloudflarestream.com');\ndefine('CNM_CLOUDFLARE_SIGNING_KEY_ID', 'REPLACE_WITH_CF_SIGNING_KEY_ID');\ndefine('CNM_CLOUDFLARE_SIGNING_KEY', 'REPLACE_WITH_CF_SIGNING_PRIVATE_KEY');",
            whatsapp_provider: "// WhatsApp provider (\"meta_cloud\", \"interakt\", or \"wati\")\ndefine('CNM_WHATSAPP_PROVIDER', 'meta_cloud');",
            whatsapp_api_key: "// WhatsApp Business API token\ndefine('CNM_WHATSAPP_API_KEY', 'REPLACE_WITH_WHATSAPP_API_KEY');",
            whatsapp_phone_id: "// WhatsApp sender Phone Number ID\ndefine('CNM_WHATSAPP_PHONE_ID', 'REPLACE_WITH_WHATSAPP_PHONE_ID');",
            otp_provider: "// Mobile OTP SMS provider (\"msg91\", \"twilio\", or \"whatsapp\")\ndefine('CNM_OTP_PROVIDER', 'msg91');",
            otp_api_key: "// Mobile OTP API key\ndefine('CNM_OTP_API_KEY', 'REPLACE_WITH_OTP_API_KEY');",
            crypto_encryption_key: "// Dedicated 32+ byte AES-256-GCM key (`openssl rand -base64 32`)\ndefine('CNM_ENCRYPTION_KEY', 'REPLACE_WITH_32_BYTE_RANDOM_KEY');",
            oauth_google_client_id: "// Google OAuth 2.0 Client ID\ndefine('CNM_GOOGLE_OAUTH_CLIENT_ID', 'REPLACE_WITH_GOOGLE_CLIENT_ID.apps.googleusercontent.com');",
            oauth_google_client_secret: "// Google OAuth 2.0 Client Secret\ndefine('CNM_GOOGLE_OAUTH_CLIENT_SECRET', 'REPLACE_WITH_GOOGLE_CLIENT_SECRET');",
            wp_debug_display: "// Disable frontend PHP warning disclosure\ndefine('WP_DEBUG_DISPLAY', false);",
            wp_disable_cron: "// Offload WP-Cron to Linux OS crontab / systemd\ndefine('DISABLE_WP_CRON', true);"
        };

        function notify(msg, tone) {
            if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                window.CNMUI.toast(msg, { tone: tone || 'info' });
            }
        }

        function buildMissingSnippet(scorecard) {
            var checks = (scorecard && Array.isArray(scorecard.checks)) ? scorecard.checks : [];
            var blocks = [];
            for (var i = 0; i < checks.length; i++) {
                var c = checks[i];
                if (c && !c.passed && CONFIG_SNIPPETS[c.id]) {
                    blocks.push(CONFIG_SNIPPETS[c.id]);
                }
            }
            if (blocks.length === 0) {
                return "// All wp-config.php production constants are configured and passing.\n";
            }
            return "/* CNM Student Dashboard — Missing wp-config.php Constants (Placeholders Only) */\n"
                + "/* Paste above: That's all, stop editing! Happy publishing. */\n\n"
                + blocks.join("\n\n") + "\n";
        }

        function applyFilter() {
            var rows = document.querySelectorAll('#cnmPfGroupsGrid .cnm-pf-check-row');
            for (var i = 0; i < rows.length; i++) {
                var r = rows[i];
                var passed = r.getAttribute('data-pf-passed') === '1';
                var sev = r.getAttribute('data-pf-severity') || '';
                var show = true;
                if (activeFilter === 'failed') show = !passed;
                else if (activeFilter === 'critical') show = !passed && sev === 'critical';
                else if (activeFilter === 'passed') show = passed;
                r.style.display = show ? '' : 'none';
            }
        }

        function renderScorecard(data) {
            var summary = data.summary || {};
            var total = Number(summary.total || 0);
            var passed = Number(summary.passed || 0);
            var failedCrit = Number(summary.failed_critical || 0);
            var failedWarn = Number(summary.failed_warning || 0);
            var scorePct = Number(summary.score_percent || 0).toFixed(1);

            var pill = document.getElementById('cnmPreflightStatusPill');
            if (pill) {
                var st = String(data.status || 'degraded');
                var tone = st === 'ready' ? 'green' : (st === 'local_dev_incomplete' ? 'amber' : 'red');
                var label = st === 'ready' ? 'PRODUCTION READY' : (st === 'local_dev_incomplete' ? 'LOCAL DEV INCOMPLETE' : 'DEGRADED');
                pill.className = 'cnm-pf-pill cnm-pf-pill--' + tone;
                pill.textContent = label;
            }

            var setText = function (id, val) {
                var el = document.getElementById(id);
                if (el) el.textContent = String(val);
            };
            setText('cnmPfKpiScore', scorePct + '%');
            setText('cnmPfKpiPassed', passed + ' / ' + total + ' checks passed');
            setText('cnmPfKpiCritical', failedCrit);
            setText('cnmPfKpiWarning', failedWarn);
            setText('cnmPfKpiEnv', String(data.environment || 'local').toUpperCase());
            setText('cnmPfKpiSchema', 'Schema ' + (data.schema_current || 'unknown') + ' / ' + (data.schema_target || 'unknown'));
            setText('cnmPfCountAll', total);
            setText('cnmPfCountFailed', total - passed);
            setText('cnmPfCountCrit', failedCrit);
            setText('cnmPfCountPass', passed);
            setText('cnmPfLastChecked', 'Last checked: ' + (data.checked_at || new Date().toISOString()));

            var snippetEl = document.getElementById('cnmMissingWpConfigPre');
            if (snippetEl) snippetEl.textContent = buildMissingSnippet(data);

            var grid = document.getElementById('cnmPfGroupsGrid');
            if (!grid) return;
            while (grid.firstChild) grid.removeChild(grid.firstChild);

            var byGroup = {};
            var order = Object.keys(GROUP_META);
            for (var oi = 0; oi < order.length; oi++) byGroup[order[oi]] = [];
            var checks = Array.isArray(data.checks) ? data.checks : [];
            for (var ci = 0; ci < checks.length; ci++) {
                var chk = checks[ci];
                var gk = chk.group || 'runtime';
                if (!byGroup[gk]) {
                    byGroup[gk] = [];
                    order.push(gk);
                }
                byGroup[gk].push(chk);
            }

            for (var gi = 0; gi < order.length; gi++) {
                var gKey = order[gi];
                var gItems = byGroup[gKey] || [];
                var gPassed = 0;
                var gCritFail = 0;
                for (var k = 0; k < gItems.length; k++) {
                    if (gItems[k].passed) gPassed++;
                    else if (gItems[k].severity === 'critical') gCritFail++;
                }
                var gTone = (gItems.length > 0 && gPassed === gItems.length) ? 'green' : (gCritFail > 0 ? 'red' : 'amber');
                var meta = GROUP_META[gKey] || { title: gKey, subtitle: '' };

                var card = document.createElement('article');
                card.className = 'cnm-pf-group-card cnm-pf-group-card--' + gTone;
                card.setAttribute('data-pf-group', gKey);

                var head = document.createElement('div');
                head.className = 'cnm-pf-group-head';
                var headLeft = document.createElement('div');
                var h2 = document.createElement('h2');
                h2.className = 'cnm-pf-group-title';
                h2.textContent = meta.title;
                var sub = document.createElement('p');
                sub.className = 'cnm-pf-group-sub';
                sub.textContent = meta.subtitle;
                headLeft.appendChild(h2);
                headLeft.appendChild(sub);

                var gPill = document.createElement('span');
                gPill.className = 'cnm-pf-pill cnm-pf-pill--' + gTone;
                gPill.textContent = gPassed + '/' + gItems.length + ' PASS';
                head.appendChild(headLeft);
                head.appendChild(gPill);
                card.appendChild(head);

                var ul = document.createElement('ul');
                ul.className = 'cnm-pf-check-list';
                for (var ji = 0; ji < gItems.length; ji++) {
                    var item = gItems[ji];
                    var cPassed = Boolean(item.passed);
                    var cSev = String(item.severity || 'warning');
                    var cStatus = String(item.status || (cPassed ? 'ok' : 'fail')).toUpperCase();
                    var cTone = cPassed ? 'green' : (cSev === 'critical' ? 'red' : 'amber');

                    var li = document.createElement('li');
                    li.className = 'cnm-pf-check-row';
                    li.setAttribute('data-pf-passed', cPassed ? '1' : '0');
                    li.setAttribute('data-pf-severity', cSev);

                    var top = document.createElement('div');
                    top.className = 'cnm-pf-check-top';
                    var nameSpan = document.createElement('span');
                    nameSpan.className = 'cnm-pf-check-name';
                    nameSpan.textContent = item.label || item.id || '';
                    var badges = document.createElement('span');
                    badges.className = 'cnm-pf-check-badges';
                    var badge = document.createElement('span');
                    badge.className = 'cnm-pf-pill cnm-pf-pill--' + cTone;
                    badge.textContent = cStatus;
                    badges.appendChild(badge);
                    top.appendChild(nameSpan);
                    top.appendChild(badges);
                    li.appendChild(top);

                    var detailP = document.createElement('p');
                    detailP.className = 'cnm-pf-check-detail';
                    detailP.textContent = item.detail || '';
                    li.appendChild(detailP);

                    if (!cPassed && item.action) {
                        var actionP = document.createElement('p');
                        actionP.className = 'cnm-pf-check-action';
                        var strong = document.createElement('strong');
                        strong.textContent = 'Remediation: ';
                        actionP.appendChild(strong);
                        actionP.appendChild(document.createTextNode(String(item.action)));
                        li.appendChild(actionP);
                    }
                    ul.appendChild(li);
                }
                card.appendChild(ul);
                grid.appendChild(card);
            }
            applyFilter();
        }

        function fallbackCopy(text, label) {
            try {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.setAttribute('readonly', 'readonly');
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                notify(label + ' copied to clipboard.', 'success');
            } catch (e) {
                notify('Unable to copy automatically — select the snippet manually.', 'warning');
            }
        }

        function copyTextFromElement(elId, label) {
            var el = document.getElementById(elId);
            if (!el) return;
            var text = el.textContent || '';
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(text).then(function () {
                    notify(label + ' copied to clipboard.', 'success');
                }).catch(function () {
                    fallbackCopy(text, label);
                });
            } else {
                fallbackCopy(text, label);
            }
        }

        var filterBtns = document.querySelectorAll('.cnm-pf-filter-btn');
        for (var fi = 0; fi < filterBtns.length; fi++) {
            filterBtns[fi].addEventListener('click', function () {
                activeFilter = this.getAttribute('data-pf-filter') || 'all';
                for (var j = 0; j < filterBtns.length; j++) {
                    filterBtns[j].setAttribute('aria-pressed', filterBtns[j] === this ? 'true' : 'false');
                }
                applyFilter();
            });
        }

        var refreshBtn = document.getElementById('cnmPreflightRefreshBtn');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', function () {
                refreshBtn.disabled = true;
                fetch(restUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: restNonce ? { 'X-WP-Nonce': restNonce } : {}
                })
                    .then(function (res) {
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        return res.json();
                    })
                    .then(function (data) {
                        if (data && Array.isArray(data.checks)) {
                            renderScorecard(data);
                            notify('Preflight scorecard refreshed (' + data.checks.length + ' checks).', 'success');
                        } else {
                            notify('Unexpected preflight response format.', 'warning');
                        }
                    })
                    .catch(function (err) {
                        notify('Preflight refresh failed: ' + (err && err.message ? err.message : 'network error'), 'error');
                    })
                    .finally(function () {
                        refreshBtn.disabled = false;
                    });
            });
        }

        var copyWpBtn = document.getElementById('cnmCopyWpConfigBtn');
        if (copyWpBtn) copyWpBtn.addEventListener('click', function () { copyTextFromElement('cnmMissingWpConfigPre', 'Missing wp-config.php constants snippet'); });
        var copyCliBtn = document.getElementById('cnmCopyCliStrictBtn');
        if (copyCliBtn) copyCliBtn.addEventListener('click', function () { copyTextFromElement('cnmCliStrictPre', 'WP-CLI strict preflight command'); });
        var copyCronBtn = document.getElementById('cnmCopyCrontabBtn');
        if (copyCronBtn) copyCronBtn.addEventListener('click', function () { copyTextFromElement('cnmCrontabPre', 'Linux crontab snippet'); });
    }

    /* ----------------------------------------------------------------------
       5. Mentorship Loop & Cohort Oversight Workspace
       ---------------------------------------------------------------------- */
    function initMentoringWorkspace() {
        var boot = readJsonScript('cnm-mentoring-boot');
        if (!boot || !document.getElementById('cnm-mentoring-workspace')) {
            return;
        }
        window.CNM_MENTORING_BOOT = boot;

        var nonce = boot.nonce || '';
        var mentorId = boot.mentorId || 0;
        var isAdmin = Boolean(boot.isAdmin);
        var activeScope = boot.defaultScope || 'assigned';
        var students = Array.isArray(boot.initialStudents) ? boot.initialStudents : [];
        var rosterFilter = 'all';
        var rosterSearch = '';
        var selectedStudentId = 0;
        var selectedWeekKey = '';
        var currentDetail = null;

        var PENDING_KEY_PREFIX = 'cnm_mentor_staff_pending:' + mentorId + ':';
        var pendingMem = {};

        function getPendingFeedback(shareId) {
            var k = String(shareId);
            if (pendingMem[k]) return pendingMem[k];
            try {
                var raw = sessionStorage.getItem(PENDING_KEY_PREFIX + k);
                if (raw) {
                    var parsed = JSON.parse(raw);
                    if (parsed && parsed.actionId && parsed.payload) {
                        pendingMem[k] = parsed;
                        return parsed;
                    }
                }
            } catch (e) {}
            return null;
        }

        function ensurePendingFeedback(shareId, payload) {
            var existing = getPendingFeedback(shareId);
            if (existing) return existing;
            var entry = {
                actionId: 'mfb_' + mentorId + '_' + shareId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
                payload: JSON.parse(JSON.stringify(payload))
            };
            pendingMem[String(shareId)] = entry;
            try { sessionStorage.setItem(PENDING_KEY_PREFIX + String(shareId), JSON.stringify(entry)); } catch (e) {}
            return entry;
        }

        function clearPendingFeedback(shareId) {
            var k = String(shareId);
            delete pendingMem[k];
            try { sessionStorage.removeItem(PENDING_KEY_PREFIX + k); } catch (e) {}
        }

        function el(tag, attrs, text) {
            var node = document.createElement(tag);
            if (attrs) {
                Object.keys(attrs).forEach(function (k) {
                    if (k === 'className') node.className = attrs[k];
                    else if (k === 'style') node.style.cssText = attrs[k];
                    else node.setAttribute(k, attrs[k]);
                });
            }
            if (text !== undefined && text !== null) node.textContent = String(text);
            return node;
        }

        function showGlobalBanner(msg, isError) {
            var b = document.getElementById('mentor-global-banner');
            if (!b) return;
            if (!msg) { b.className = 'status-banner'; b.style.display = 'none'; b.textContent = ''; return; }
            b.className = 'status-banner ' + (isError ? 'error' : 'success');
            b.textContent = msg;
            b.style.display = 'block';
        }

        function showFormError(msg, isSuccess) {
            var b = document.getElementById('mentor-fb-error');
            if (!b) return;
            if (!msg) { b.className = 'status-banner'; b.style.display = 'none'; b.textContent = ''; return; }
            b.className = 'status-banner ' + (isSuccess ? 'success' : 'error');
            b.textContent = msg;
            b.style.display = 'block';
        }

        function getFilteredStudents() {
            var q = rosterSearch.trim().toLowerCase();
            return students.filter(function (st) {
                if (rosterFilter === 'needs_feedback' && !st.needs_feedback) return false;
                if (rosterFilter === 'shared' && !st.has_shared_review) return false;
                if (rosterFilter === 'awaiting' && st.has_shared_review) return false;
                if (q !== '') {
                    var hay = [st.display_name || '', st.email || '', st.mentor_name || '', st.target_exam || '', String(st.student_id || '')].join(' ').toLowerCase();
                    if (hay.indexOf(q) === -1) return false;
                }
                return true;
            });
        }

        function renderStudentsList() {
            var host = document.getElementById('mentor-students-list');
            var countEl = document.getElementById('assigned-students-count');
            var filtered = getFilteredStudents();
            if (countEl) countEl.textContent = String(filtered.length);
            if (!host) return;
            host.textContent = '';

            if (!filtered.length) {
                var emptyText = students.length
                    ? 'No scholars match the active search or filter.'
                    : (activeScope === 'cohort' ? 'No mentor-assigned scholars in the cohort yet.' : 'No scholars are currently assigned to your mentor profile.');
                host.appendChild(el('div', {
                    style: 'padding:18px 12px; text-align:center; color:var(--cnm-os-text-muted); font-size:13px; background:var(--cnm-os-surface-subtle); border-radius:9px; border:1px dashed var(--cnm-os-border);'
                }, emptyText));
                return;
            }

            filtered.forEach(function (st) {
                var btn = el('button', {
                    type: 'button',
                    className: 'student-item' + (st.student_id === selectedStudentId ? ' active' : ''),
                    'data-student-id': String(st.student_id)
                });
                btn.appendChild(el('div', { className: 'student-name' }, st.display_name || ('Scholar #' + st.student_id)));
                var metaParts = [];
                if (st.target_exam) metaParts.push(st.target_exam);
                if (st.academic_class) metaParts.push('Class ' + st.academic_class);
                if (activeScope === 'cohort' && st.mentor_name) metaParts.push('Mentor: ' + st.mentor_name);
                metaParts.push(st.email || '');
                btn.appendChild(el('div', { className: 'student-meta' }, metaParts.filter(Boolean).join(' \u00b7 ')));

                var badges = el('div', { style: 'display:flex; gap:6px; flex-wrap:wrap;' });
                if (st.has_shared_review) {
                    if (st.needs_feedback) {
                        badges.appendChild(el('span', { className: 'badge badge-amber' }, 'Shared ' + st.latest_shared_week_key + ' \u00b7 Needs Feedback'));
                    } else {
                        badges.appendChild(el('span', { className: 'badge badge-green' }, 'Shared ' + st.latest_shared_week_key + ' \u00b7 Reviewed'));
                    }
                } else {
                    badges.appendChild(el('span', { className: 'badge badge-muted' }, 'No Shared Review Yet'));
                }
                if (st.open_doubts_count > 0) {
                    badges.appendChild(el('span', { className: 'badge badge-gold' }, st.open_doubts_count + ' Open Doubt' + (st.open_doubts_count === 1 ? '' : 's')));
                }
                btn.appendChild(badges);
                btn.addEventListener('click', function () { loadStudentDetail(st.student_id, ''); });
                host.appendChild(btn);
            });
        }

        function updateScopeUi() {
            var cBtn = document.getElementById('cnm-scope-cohort-btn');
            var aBtn = document.getElementById('cnm-scope-assigned-btn');
            var hTitle = document.getElementById('cnm-roster-heading');
            var hSub = document.getElementById('cnm-roster-subcopy');
            if (cBtn) {
                cBtn.classList.toggle('is-active', activeScope === 'cohort');
                cBtn.setAttribute('aria-pressed', activeScope === 'cohort' ? 'true' : 'false');
            }
            if (aBtn) {
                aBtn.classList.toggle('is-active', activeScope === 'assigned');
                aBtn.setAttribute('aria-pressed', activeScope === 'assigned' ? 'true' : 'false');
            }
            if (hTitle) hTitle.textContent = activeScope === 'cohort' ? 'Cohort Mentorships' : 'Assigned Scholars';
            if (hSub) {
                hSub.textContent = activeScope === 'cohort'
                    ? 'All mentor-assigned scholars across the lab. Private unshared review drafts remain hidden.'
                    : 'Only scholars explicitly assigned to your mentor profile appear here. Private unshared review drafts remain hidden.';
            }
        }

        function renderSharedReview(detail) {
            var heading = document.getElementById('shared-review-heading');
            var badge = document.getElementById('shared-review-badge');
            var body = document.getElementById('shared-review-body');
            body.textContent = '';

            var sr = detail.shared_review;
            heading.textContent = 'Weekly Review \u00b7 ' + (detail.active_week_key || '');

            if (!sr) {
                badge.className = 'badge badge-muted';
                badge.textContent = 'No Shared Review';
                body.appendChild(el('div', {
                    id: 'mentor-no-shared-review-notice',
                    style: 'background:var(--cnm-os-surface-subtle); border:1px dashed var(--cnm-os-border); border-radius:9px; padding:18px; color:var(--cnm-os-text-muted); font-size:13.5px;'
                }, 'This scholar has not deliberately shared a weekly review for ' + (detail.active_week_key || 'this week') + ' yet. Private student drafts remain private in the student workspace.'));
                return;
            }

            badge.className = 'badge badge-green';
            badge.textContent = 'Shared Snapshot \u00b7 Version #' + sr.share_version + ' (' + sr.shared_at + ')';

            var snap = sr.snapshot || {};
            body.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted); margin-bottom:10px;' },
                'Immutable snapshot shared deliberately by the student. Later private draft edits do not alter this shared review unless the student explicitly shares a new version.'));

            var grid = el('div', { className: 'reflection-grid' });
            var boxes = [
                ['What Worked Well', 'shared-review-what-worked', snap.what_worked || '\u2014'],
                ['What Got in the Way', 'shared-review-obstacles', snap.what_got_in_way || '\u2014'],
                ['Planned Adjustments', 'shared-review-adjustments', Array.isArray(snap.adjustments) && snap.adjustments.length ? ('\u2022 ' + snap.adjustments.join('\n\u2022 ')) : '\u2014'],
                ['Question for Mentor', 'shared-review-question', snap.mentor_question || '\u2014']
            ];
            boxes.forEach(function (bx) {
                var box = el('div', { className: 'reflection-box' });
                box.appendChild(el('div', { className: 'reflection-label' }, bx[0]));
                box.appendChild(el('div', { className: 'reflection-text', id: bx[1] }, bx[2]));
                grid.appendChild(box);
            });
            body.appendChild(grid);

            var pFlags = sr.privacy_flags || {};
            var flagRow = el('div', { style: 'display:flex; gap:8px; flex-wrap:wrap; margin-top:12px;' });
            flagRow.appendChild(el('span', { className: 'badge ' + (pFlags.include_reflections !== false ? 'badge-green' : 'badge-muted') },
                pFlags.include_reflections !== false ? 'Personal Reflections Opted In' : 'Personal Reflections Kept Private'));
            flagRow.appendChild(el('span', { className: 'badge ' + (pFlags.include_distraction_notes ? 'badge-amber' : 'badge-muted') },
                pFlags.include_distraction_notes ? 'Distraction Notes Included' : 'Distraction Notes Excluded'));
            flagRow.appendChild(el('span', { className: 'badge badge-gold', id: 'shared-review-discussion-status' },
                'Discussion: ' + (sr.discussion_status === 'discussion_closed' ? 'Closed' : (sr.discussion_status === 'feedback_available' ? 'Feedback Available' : 'Awaiting Feedback'))));
            body.appendChild(flagRow);

            var subAct = detail.subsequent_activity || null;
            if (subAct) {
                var subBox = el('div', {
                    id: 'mentor-subsequent-activity-box',
                    style: 'margin-top:12px; background:var(--cnm-os-surface-subtle); border:1px solid var(--cnm-os-border); border-left:3px solid var(--cnm-os-accent); border-radius:9px; padding:12px 14px; font-size:12.5px;'
                });
                subBox.appendChild(el('strong', { style: 'display:block; color:var(--cnm-os-accent); margin-bottom:4px;' },
                    'Submitted Snapshot vs Subsequent Activity (Since ' + (subAct.since_shared_at || sr.shared_at) + ')'));
                subBox.appendChild(el('div', { style: 'color:var(--cnm-os-text);' },
                    (subAct.note || 'Subsequent activity is distinguished from the submitted review snapshot.') +
                    ' \u2014 New tasks completed since share: ' + (subAct.new_completed_tasks_count || 0) +
                    ' \u00b7 New practice attempts: ' + (subAct.new_practice_attempts_count || 0) +
                    ' \u00b7 New focus sessions: ' + (subAct.new_focus_sessions_count || 0) + ' (' + (subAct.new_focus_minutes || 0) + 'm).'));
                body.appendChild(subBox);
            }

            var thread = Array.isArray(sr.discussion_thread) ? sr.discussion_thread : [];
            var discWrap = el('div', {
                id: 'mentor-discussion-thread-box',
                style: 'margin-top:12px; background:var(--cnm-os-surface-subtle); border:1px solid var(--cnm-os-border); border-radius:9px; padding:12px 14px;'
            });
            discWrap.appendChild(el('div', { className: 'reflection-label' }, 'Contextual Review Discussion Thread'));
            var threadList = el('div', { id: 'mentor-thread-messages-list' });
            if (thread.length) {
                thread.forEach(function (msg) {
                    var item = el('div', { style: 'font-size:12.5px; padding:6px 0; border-bottom:1px solid var(--cnm-os-border);' });
                    item.appendChild(el('strong', { style: 'color:var(--cnm-os-accent);' }, (msg.author_name || msg.author_role || 'Participant') + ' (' + (msg.created_at || '') + '): '));
                    item.appendChild(el('span', null, msg.message || ''));
                    threadList.appendChild(item);
                });
            } else {
                threadList.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted);' }, 'No follow-up discussion messages yet.'));
            }
            discWrap.appendChild(threadList);

            if (!detail.is_oversight_readonly) {
                var replyBox = el('div', { style: 'margin-top:12px; display:flex; gap:8px; flex-wrap:wrap;' });
                var replyInput = el('input', { type: 'text', id: 'mentor-disc-reply-input', className: 'field-input', placeholder: 'Write follow-up guidance for student...', style: 'flex:1; min-width:200px;' });
                var replyBtn = el('button', { type: 'button', id: 'mentor-disc-reply-btn', className: 'btn btn-gold' }, 'Reply to Student');
                var replyStatus = el('div', { id: 'mentor-disc-reply-status', role: 'alert', 'aria-live': 'polite', style: 'margin-top:8px; font-size:12.5px; display:none;' });
                var discActionStorageKey = 'cnm_mentor_disc_aid_' + String(sr.share_id || '0');
                replyInput.addEventListener('input', function () {
                    try { window.sessionStorage.removeItem(discActionStorageKey); } catch (e) {}
                    replyStatus.style.display = 'none';
                });
                replyBtn.addEventListener('click', function () {
                    var txt = replyInput.value.trim();
                    if (!txt) {
                        replyStatus.style.display = 'block';
                        replyStatus.style.color = 'var(--cnm-status-warning)';
                        replyStatus.textContent = 'Please enter a message before sending.';
                        return;
                    }
                    var actionId = '';
                    try {
                        var saved = JSON.parse(window.sessionStorage.getItem(discActionStorageKey) || 'null');
                        if (saved && saved.txt === txt && saved.aid) actionId = saved.aid;
                    } catch (e) {}
                    if (!actionId) {
                        actionId = 'disc_' + String(sr.share_id || '0') + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                        try { window.sessionStorage.setItem(discActionStorageKey, JSON.stringify({ txt: txt, aid: actionId })); } catch (e) {}
                    }
                    replyBtn.disabled = true;
                    replyStatus.style.display = 'none';
                    fetch('/wp-json/cnm-dashboard/v1/mentoring/mentor/reviews/' + encodeURIComponent(sr.share_id) + '/discussion', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                        body: JSON.stringify({ message: txt, action_id: actionId })
                    }).then(function (r) {
                        return r.json().catch(function () { return {}; }).then(function (data) { return { ok: r.ok, status: r.status, data: data }; });
                    }).then(function (res) {
                        replyBtn.disabled = false;
                        var payload = res.data || {};
                        if (res.ok && payload.status !== 'error' && payload.success !== false) {
                            try { window.sessionStorage.removeItem(discActionStorageKey); } catch (e) {}
                            replyInput.value = '';
                            var newItem = el('div', { style: 'font-size:12.5px; padding:6px 0; border-bottom:1px solid var(--cnm-os-border);' });
                            newItem.appendChild(el('strong', { style: 'color:var(--cnm-os-accent);' }, 'You (Mentor, Just now): '));
                            newItem.appendChild(el('span', null, txt));
                            threadList.appendChild(newItem);
                            replyStatus.style.display = 'block';
                            replyStatus.style.color = 'var(--cnm-emerald-text)';
                            replyStatus.textContent = 'Reply sent to student.';
                        } else {
                            replyStatus.style.display = 'block';
                            replyStatus.style.color = 'var(--cnm-error-text)';
                            replyStatus.textContent = 'Could not post reply: ' + (payload.message || payload.error || ('HTTP ' + res.status));
                        }
                    }).catch(function () {
                        replyBtn.disabled = false;
                        replyStatus.style.display = 'block';
                        replyStatus.style.color = 'var(--cnm-error-text)';
                        replyStatus.textContent = 'Network error posting reply. Click Reply again to retry safely.';
                    });
                });
                replyBox.appendChild(replyInput);
                replyBox.appendChild(replyBtn);
                discWrap.appendChild(replyBox);
                discWrap.appendChild(replyStatus);
            }
            body.appendChild(discWrap);
        }

        function renderRewireShares(studentId) {
            var badge = document.getElementById('mentor-rewire-badge');
            var host = document.getElementById('mentor-rewire-shares-body');
            if (!host || !studentId) return;
            host.textContent = 'Loading shared REWIRE contracts...';
            fetch('/wp-json/cnm-dashboard/v1/rewire/mentor-shares?student_id=' + encodeURIComponent(studentId), {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce }
            })
                .then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, data: data }; }); })
                .then(function (resp) {
                    host.textContent = '';
                    var res = resp.data || {};
                    var shares = (resp.ok && res && res.data && Array.isArray(res.data.shares))
                        ? res.data.shares
                        : ((resp.ok && res && Array.isArray(res.data)) ? res.data : []);
                    if (!shares.length) {
                        if (badge) { badge.className = 'badge badge-muted'; badge.textContent = 'No Shares'; }
                        host.appendChild(el('div', {
                            style: 'background:var(--cnm-os-surface-subtle); border:1px dashed var(--cnm-os-border); border-radius:9px; padding:16px; color:var(--cnm-os-text-muted); font-size:13px;'
                        }, 'This scholar has not shared any REWIRE study contracts or mental armor snapshots yet.'));
                        return;
                    }
                    if (badge) { badge.className = 'badge badge-green'; badge.textContent = shares.length + ' Shared Snapshot' + (shares.length > 1 ? 's' : ''); }
                    shares.forEach(function (sh) {
                        var card = el('div', { style: 'background:var(--cnm-os-surface-subtle); border:1px solid var(--cnm-os-border); border-radius:9px; padding:14px; margin-bottom:12px;' });
                        var topRow = el('div', { style: 'display:flex; justify-content:space-between; align-items:baseline; gap:8px; flex-wrap:wrap; margin-bottom:8px;' });
                        topRow.appendChild(el('strong', { style: 'color:var(--cnm-os-accent); font-size:13.5px;' }, 'Snapshot v' + (sh.share_version || sh.version || 1) + ' \u00b7 ' + (sh.shared_at || sh.created_at || 'Recently')));
                        topRow.appendChild(el('span', { className: 'badge ' + (sh.status === 'revoked' ? 'badge-muted' : 'badge-green') }, sh.status === 'revoked' ? 'Revoked' : 'Active Share'));
                        card.appendChild(topRow);
                        if (sh.student_note) {
                            var noteBox = el('div', { style: 'font-size:12.5px; margin-bottom:8px;' });
                            noteBox.appendChild(el('strong', null, 'Student note: '));
                            noteBox.appendChild(el('span', null, String(sh.student_note)));
                            card.appendChild(noteBox);
                        }
                        var snap = sh.snapshot || {};
                        var snapSections = (snap && typeof snap.sections === 'object' && snap.sections) ? snap.sections : snap;
                        var cocSection = snapSections.circle_of_control || null;
                        if (cocSection) {
                            var coc = el('div', { style: 'font-size:12.5px; margin-bottom:6px;' });
                            coc.appendChild(el('strong', null, 'Circle of Control: '));
                            if (Array.isArray(cocSection.worries) && cocSection.worries.length) {
                                var grouped = { control: [], influence: [], outside: [] };
                                cocSection.worries.forEach(function (w) {
                                    var b = (w && w.bucket && grouped[w.bucket]) ? w.bucket : 'control';
                                    var label = (w && (w.text || w.worry || w.title)) ? String(w.text || w.worry || w.title) : '';
                                    if (label) grouped[b].push(label);
                                });
                                var parts = [];
                                if (grouped.control.length) parts.push('In control: ' + grouped.control.join(', '));
                                if (grouped.influence.length) parts.push('Influence: ' + grouped.influence.join(', '));
                                if (grouped.outside.length) parts.push('Outside: ' + grouped.outside.join(', '));
                                coc.appendChild(el('span', null, parts.length ? parts.join(' | ') : 'None listed'));
                            } else if (Array.isArray(cocSection.in_my_control)) {
                                coc.appendChild(el('span', null, cocSection.in_my_control.join(', ') || 'None listed'));
                            } else {
                                coc.appendChild(el('span', { style: 'color:var(--cnm-os-text-muted);' }, 'None listed'));
                            }
                            card.appendChild(coc);
                        }
                        var studyBugs = Array.isArray(snapSections.study_bugs) ? snapSections.study_bugs : (Array.isArray(snap.study_bugs) ? snap.study_bugs : []);
                        if (studyBugs.length) {
                            var bugs = el('div', { style: 'font-size:12.5px; margin-top:6px;' });
                            bugs.appendChild(el('strong', null, 'Tracked Study Bugs (' + studyBugs.length + '): '));
                            var bugList = studyBugs.map(function (b) { return (b.title || b.pattern || 'Pattern') + ' [' + (b.status || 'open') + ']'; }).join(' \u00b7 ');
                            bugs.appendChild(el('span', { style: 'color:var(--cnm-os-text-muted);' }, bugList));
                            card.appendChild(bugs);
                        }
                        host.appendChild(card);
                    });
                })
                .catch(function () {
                    if (badge) { badge.className = 'badge badge-muted'; badge.textContent = 'Unavailable'; }
                    host.textContent = 'Could not load REWIRE snapshots.';
                });
        }

        function renderSeparatedEvidence(ev) {
            var indHost = document.getElementById('evidence-independent-body');
            indHost.textContent = '';
            var ind = ev.independent_practice || {};
            var indMetrics = el('div', { className: 'metric-row' });
            var m1 = el('div', { className: 'metric-box' });
            m1.appendChild(el('div', { className: 'metric-label' }, 'Independently Solved'));
            m1.appendChild(el('div', { className: 'metric-val', id: 'metric-ind-solved', style: 'color:var(--cnm-emerald-text);' }, ind.independently_solved_questions || 0));
            indMetrics.appendChild(m1);
            var m2 = el('div', { className: 'metric-box' });
            m2.appendChild(el('div', { className: 'metric-label' }, 'Reassessments Passed'));
            m2.appendChild(el('div', { className: 'metric-val', id: 'metric-reassess-passed' },
                (ind.reassessments_passed_independently || 0) + ' / ' + ((ind.reassessments_passed_independently || 0) + (ind.reassessments_pending_or_scheduled || 0))));
            indMetrics.appendChild(m2);
            indHost.appendChild(indMetrics);

            var attempts = Array.isArray(ind.recent_practice_attempts) ? ind.recent_practice_attempts : [];
            if (attempts.length) {
                var attList = el('div', { style: 'margin-top:8px; display:flex; flex-direction:column; gap:6px;' });
                attempts.slice(0, 4).forEach(function (a) {
                    attList.appendChild(el('div', { style: 'font-size:12px; background:var(--cnm-os-surface-subtle); padding:8px; border-radius:7px; border:1px solid var(--cnm-os-border);' },
                        a.lesson_title + ' (Attempt #' + a.attempt_number + '): ' + a.independently_solved + '/' + a.total_questions + ' solved independently'));
                });
                indHost.appendChild(attList);
            } else {
                indHost.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted); margin-top:6px;' }, 'No completed practice attempts recorded yet.'));
            }

            var asstHost = document.getElementById('evidence-assisted-body');
            asstHost.textContent = '';
            var asst = ev.assisted_activity || {};
            var asstMetrics = el('div', { className: 'metric-row' });
            var am1 = el('div', { className: 'metric-box' });
            am1.appendChild(el('div', { className: 'metric-label' }, 'Hint-Assisted Questions'));
            am1.appendChild(el('div', { className: 'metric-val', id: 'metric-hint-assisted', style: 'color:var(--cnm-status-warning);' }, asst.hint_assisted_questions || 0));
            asstMetrics.appendChild(am1);
            var am2 = el('div', { className: 'metric-box' });
            am2.appendChild(el('div', { className: 'metric-label' }, 'Solution Viewed'));
            am2.appendChild(el('div', { className: 'metric-val', id: 'metric-solution-viewed', style: 'color:var(--cnm-status-warning);' }, asst.solution_viewed_questions || 0));
            asstMetrics.appendChild(am2);
            asstHost.appendChild(asstMetrics);
            asstHost.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted); margin-top:8px;' },
                'Skipped independent attempt before reveal: ' + (asst.bypassed_attempt_events || 0) + ' time(s).'));

            var srHost = document.getElementById('evidence-self-reported-body');
            srHost.textContent = '';
            var srExec = ev.self_reported_execution || {};
            var srMetrics = el('div', { className: 'metric-row' });
            var sm1 = el('div', { className: 'metric-box' });
            sm1.appendChild(el('div', { className: 'metric-label' }, 'Completed (Self-Reported)'));
            sm1.appendChild(el('div', { className: 'metric-val', id: 'metric-self-reported-done', style: 'color:var(--cnm-status-info);' },
                (srExec.self_reported_completed_tasks || 0) + ' / ' + (srExec.scheduled_tasks || 0)));
            srMetrics.appendChild(sm1);
            var sm2 = el('div', { className: 'metric-box' });
            sm2.appendChild(el('div', { className: 'metric-label' }, 'Planned Time (' + (srExec.week_key || '') + ')'));
            sm2.appendChild(el('div', { className: 'metric-val' }, (srExec.recorded_hours || 0) + 'h'));
            srMetrics.appendChild(sm2);
            srHost.appendChild(srMetrics);

            var srTasks = Array.isArray(srExec.tasks) ? srExec.tasks : [];
            if (srTasks.length) {
                var tList = el('div', { style: 'margin-top:8px; display:flex; flex-direction:column; gap:6px;' });
                srTasks.slice(0, 5).forEach(function (t) {
                    var prefix = t.is_completed ? '\u2713 [Self-reported Done] ' : '\u25cb [Planned] ';
                    tList.appendChild(el('div', { style: 'font-size:12px; background:var(--cnm-os-surface-subtle); padding:8px; border-radius:7px; border:1px solid var(--cnm-os-border);' },
                        prefix + t.title + ' (' + t.subject + ', ' + t.duration_minutes + 'm) \u2014 Done means: ' + (t.completion_criterion || '\u2014')));
                });
                srHost.appendChild(tList);
            } else {
                srHost.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted); margin-top:6px;' }, 'No planner tasks scheduled for this week.'));
            }
        }

        function renderContextualDoubts(doubtsBlock) {
            var host = document.getElementById('mentor-doubts-body');
            host.textContent = '';
            var items = Array.isArray(doubtsBlock.items) ? doubtsBlock.items : [];
            if (!items.length) {
                host.appendChild(el('div', { style: 'font-size:13px; color:var(--cnm-os-text-muted);' },
                    'No contextual lecture or practice-question doubts submitted by this scholar yet.'));
                return;
            }
            var list = el('div', { style: 'display:flex; flex-direction:column; gap:8px;' });
            items.forEach(function (d) {
                var row = el('div', {
                    className: 'mentor-doubt-row',
                    'data-doubt-id': String(d.id),
                    style: 'display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; background:var(--cnm-os-surface-subtle); border:1px solid var(--cnm-os-border); border-radius:9px; padding:10px 14px;'
                });
                var left = el('div');
                left.appendChild(el('strong', { style: 'font-size:13.5px; display:block;' }, d.title));
                left.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted); margin-top:2px;' },
                    d.lesson_title + ' \u00b7 ' + d.reference_label + ' \u00b7 Status: ' + d.status + ' (' + d.replies_count + ' replies)'));
                row.appendChild(left);
                row.appendChild(el('a', { href: d.doubt_desk_url || '/admin/doubts', className: 'btn mentor-open-doubt-link' }, 'Open in Doubt Triage \u2192'));
                list.appendChild(row);
            });
            host.appendChild(list);
        }

        function setFeedbackFormLocked(locked, payload) {
            var ids = ['mentor-fb-text', 'mentor-action-title', 'mentor-action-subject', 'mentor-action-type', 'mentor-action-duration', 'mentor-action-date', 'mentor-action-criterion'];
            if (payload) {
                document.getElementById('mentor-fb-text').value = payload.feedback_text || '';
                var sa = payload.suggested_action || {};
                document.getElementById('mentor-action-title').value = sa.title || '';
                document.getElementById('mentor-action-subject').value = sa.subject || 'Physics';
                document.getElementById('mentor-action-type').value = sa.task_type || 'Practice';
                document.getElementById('mentor-action-duration').value = String(sa.duration_minutes || 35);
                document.getElementById('mentor-action-date').value = sa.target_date || boot.today;
                document.getElementById('mentor-action-criterion').value = sa.completion_criterion || '';
            }
            ids.forEach(function (id) {
                var node = document.getElementById(id);
                if (!node) return;
                if (node.tagName.toLowerCase() === 'select') node.disabled = !!locked;
                else node.readOnly = !!locked;
            });
            var discardBtn = document.getElementById('btn-discard-pending-feedback');
            if (discardBtn) discardBtn.style.display = locked ? 'inline-flex' : 'none';
        }

        function renderFeedbackSection(detail) {
            var listHost = document.getElementById('mentor-existing-feedback-list');
            var gate = document.getElementById('mentor-feedback-unshared-gate');
            var oversightGate = document.getElementById('mentor-feedback-oversight-gate');
            var form = document.getElementById('mentor-feedback-form');
            var btnSubmit = document.getElementById('btn-submit-mentor-feedback');
            listHost.textContent = '';
            showFormError('', false);

            var history = Array.isArray(detail.feedback_history) ? detail.feedback_history : [];
            if (history.length) {
                var wrap = el('div', { style: 'display:flex; flex-direction:column; gap:10px;' });
                history.forEach(function (fb) {
                    var card = el('div', {
                        className: 'mentor-sent-feedback-card',
                        'data-feedback-id': String(fb.id),
                        style: 'background:var(--cnm-os-surface-subtle); border:1px solid var(--cnm-os-border); border-radius:9px; padding:12px 14px;'
                    });
                    var head = el('div', { style: 'display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px; flex-wrap:wrap;' });
                    head.appendChild(el('strong', { style: 'font-size:13px; color:var(--cnm-os-accent);' }, 'Sent by ' + (fb.mentor_name || 'Mentor') + ' \u00b7 ' + fb.created_at));
                    head.appendChild(el('span', { className: 'badge ' + (fb.is_added_to_plan ? 'badge-green' : 'badge-muted') },
                        fb.is_added_to_plan ? ('\u2713 Added to Student Planner (' + (fb.scheduled_task ? fb.scheduled_task.scheduled_date : '') + ')') : 'Awaiting Student Add-to-Plan'));
                    card.appendChild(head);
                    card.appendChild(el('div', { style: 'font-size:13px; white-space:pre-wrap; margin-bottom:8px;' }, fb.feedback_text));
                    var sa = fb.suggested_action || {};
                    card.appendChild(el('div', { style: 'font-size:12px; color:var(--cnm-os-text-muted); border-top:1px solid var(--cnm-os-border); padding-top:6px;' },
                        'Suggested Action: ' + sa.title + ' (' + sa.subject + ', ' + sa.duration_minutes + 'm) \u2014 Done means: ' + sa.completion_criterion));
                    wrap.appendChild(card);
                });
                listHost.appendChild(wrap);
            }

            if (detail.is_oversight_readonly) {
                gate.style.display = 'none';
                form.style.display = 'none';
                if (oversightGate) {
                    var mName = (detail.assigned_mentor && detail.assigned_mentor.mentor_name) ? detail.assigned_mentor.mentor_name : 'the assigned mentor';
                    oversightGate.textContent = 'Read-only Founder Oversight: strategy feedback and discussion replies for this scholar are owned by ' + mName + '.';
                    oversightGate.style.display = 'block';
                }
                return;
            }
            if (oversightGate) oversightGate.style.display = 'none';

            if (!detail.shared_review) {
                gate.style.display = 'block';
                form.style.display = 'none';
                return;
            }

            gate.style.display = 'none';
            form.style.display = 'block';
            var shareId = detail.shared_review.id;
            document.getElementById('mentor-fb-share-id').value = String(shareId);

            var pending = getPendingFeedback(shareId);
            if (pending) {
                setFeedbackFormLocked(true, pending.payload);
                btnSubmit.textContent = '\u21bb Retry Sending Feedback';
                showFormError('Unresolved feedback submission preserved. Click "Retry Sending Feedback" to resend your exact original feedback and suggested action without duplicates.', false);
            } else {
                setFeedbackFormLocked(false, null);
                btnSubmit.textContent = 'Send Feedback & Suggested Action';
            }
        }

        function renderStudentWorkspace(detail) {
            document.getElementById('mentor-empty-selection').style.display = 'none';
            document.getElementById('mentor-active-workspace').style.display = 'flex';

            var st = detail.student || {};
            document.getElementById('detail-student-name').textContent = st.display_name || ('Scholar #' + st.student_id);
            var metaBits = [detail.is_oversight_readonly ? 'COHORT OVERSIGHT (READ-ONLY)' : 'ASSIGNED SCHOLAR'];
            if (detail.assigned_mentor && detail.assigned_mentor.mentor_name) metaBits.push('MENTOR: ' + detail.assigned_mentor.mentor_name);
            if (st.target_exam) metaBits.push(st.target_exam);
            if (st.academic_class) metaBits.push('CLASS ' + st.academic_class);
            document.getElementById('detail-student-meta').textContent = metaBits.join(' \u00b7 ');

            var dossierLink = document.getElementById('detail-360-dossier-link');
            if (dossierLink && boot.adminBaseUrl) {
                dossierLink.href = boot.adminBaseUrl + '?inspect_student=' + encodeURIComponent(String(st.student_id || ''));
            }

            var weekSel = document.getElementById('mentor-week-select');
            weekSel.textContent = '';
            var weeks = Array.isArray(detail.shared_weeks) ? detail.shared_weeks.slice() : [];
            if (!weeks.some(function (w) { return w.week_key === detail.active_week_key; }) && detail.active_week_key) {
                weeks.unshift({ week_key: detail.active_week_key, share_version: 0 });
            }
            weeks.forEach(function (w) {
                var label = w.week_key + (w.share_version > 0 ? (' (Shared v' + w.share_version + ')') : ' (No share yet)');
                var opt = el('option', { value: w.week_key }, label);
                if (w.week_key === detail.active_week_key) opt.selected = true;
                weekSel.appendChild(opt);
            });

            renderSharedReview(detail);
            renderSeparatedEvidence(detail.learning_evidence || {});
            renderContextualDoubts((detail.learning_evidence || {}).contextual_doubts || {});
            renderRewireShares(detail.student ? detail.student.student_id : selectedStudentId);
            renderFeedbackSection(detail);
        }

        function loadStudentDetail(studentId, weekKey, retryCount) {
            var attempt = retryCount || 0;
            selectedStudentId = studentId;
            renderStudentsList();
            showGlobalBanner('', false);
            var qs = [];
            if (weekKey) qs.push('week_key=' + encodeURIComponent(weekKey));
            if (isAdmin && activeScope === 'cohort') qs.push('scope=cohort');
            var url = '/wp-json/cnm-dashboard/v1/mentoring/mentor/students/' + studentId + (qs.length ? ('?' + qs.join('&')) : '');

            fetch(url, { headers: { 'X-WP-Nonce': nonce } })
                .then(function (res) { return res.json().then(function (d) { return { ok: res.ok, status: res.status, data: d }; }); })
                .then(function (r) {
                    if (!r.ok || !r.data || !r.data.success) {
                        showGlobalBanner((r.data && r.data.message) || 'Access denied or failed to load scholar workspace.', true);
                        return;
                    }
                    currentDetail = r.data;
                    selectedWeekKey = currentDetail.active_week_key || '';
                    renderStudentWorkspace(currentDetail);
                })
                .catch(function () {
                    if (attempt < 2) {
                        setTimeout(function () { loadStudentDetail(studentId, weekKey, attempt + 1); }, 250);
                        return;
                    }
                    showGlobalBanner('Network error loading scholar workspace.', true);
                });
        }

        function fetchAssignedStudents(preserveSelection) {
            var url = '/wp-json/cnm-dashboard/v1/mentoring/mentor/students';
            if (isAdmin && activeScope === 'cohort') url += '?scope=cohort';
            return fetch(url, { headers: { 'X-WP-Nonce': nonce } })
                .then(function (res) { return res.json().then(function (d) { return { ok: res.ok, status: res.status, data: d }; }); })
                .then(function (r) {
                    if (!r.ok || !r.data || !r.data.success) {
                        showGlobalBanner((r.data && r.data.message) || 'Could not load assigned scholars.', true);
                        return;
                    }
                    students = r.data.students || [];
                    renderStudentsList();
                    if (preserveSelection && selectedStudentId && students.some(function (s) { return s.student_id === selectedStudentId; })) {
                        loadStudentDetail(selectedStudentId, selectedWeekKey);
                    } else if (students.length > 0) {
                        loadStudentDetail(students[0].student_id, '');
                    } else {
                        selectedStudentId = 0;
                        currentDetail = null;
                        document.getElementById('mentor-active-workspace').style.display = 'none';
                        document.getElementById('mentor-empty-selection').style.display = 'flex';
                    }
                })
                .catch(function () {
                    showGlobalBanner('Network error loading mentor roster.', true);
                });
        }

        function collectFeedbackPayload() {
            var clarInput = document.getElementById('mentor-fb-clarification');
            return {
                feedback_text: document.getElementById('mentor-fb-text').value.trim(),
                clarification_question: clarInput ? clarInput.value.trim() : '',
                suggested_action: {
                    title: document.getElementById('mentor-action-title').value.trim(),
                    subject: document.getElementById('mentor-action-subject').value,
                    task_type: document.getElementById('mentor-action-type').value,
                    duration_minutes: parseInt(document.getElementById('mentor-action-duration').value, 10) || 35,
                    target_date: document.getElementById('mentor-action-date').value || boot.today,
                    completion_criterion: document.getElementById('mentor-action-criterion').value.trim()
                }
            };
        }

        var searchEl = document.getElementById('cnm-mentor-search');
        if (searchEl) {
            searchEl.addEventListener('input', function (e) {
                rosterSearch = e.target.value || '';
                renderStudentsList();
            });
        }

        document.querySelectorAll('[data-roster-filter]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                rosterFilter = btn.getAttribute('data-roster-filter') || 'all';
                document.querySelectorAll('[data-roster-filter]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                renderStudentsList();
            });
        });

        var scopeCohortBtn = document.getElementById('cnm-scope-cohort-btn');
        var scopeAssignedBtn = document.getElementById('cnm-scope-assigned-btn');
        if (scopeCohortBtn) {
            scopeCohortBtn.addEventListener('click', function () {
                if (activeScope === 'cohort') return;
                activeScope = 'cohort';
                selectedStudentId = 0;
                updateScopeUi();
                fetchAssignedStudents(false);
            });
        }
        if (scopeAssignedBtn) {
            scopeAssignedBtn.addEventListener('click', function () {
                if (activeScope === 'assigned') return;
                activeScope = 'assigned';
                selectedStudentId = 0;
                updateScopeUi();
                fetchAssignedStudents(false);
            });
        }

        var weekSelEl = document.getElementById('mentor-week-select');
        if (weekSelEl) {
            weekSelEl.addEventListener('change', function (e) {
                if (selectedStudentId) loadStudentDetail(selectedStudentId, e.target.value);
            });
        }
        var refreshBtn = document.getElementById('btn-refresh-mentoring');
        if (refreshBtn) refreshBtn.addEventListener('click', function () { fetchAssignedStudents(true); });

        var discardBtn = document.getElementById('btn-discard-pending-feedback');
        if (discardBtn) {
            discardBtn.addEventListener('click', function () {
                var shareId = parseInt(document.getElementById('mentor-fb-share-id').value, 10) || 0;
                if (shareId) clearPendingFeedback(shareId);
                setFeedbackFormLocked(false, null);
                document.getElementById('btn-submit-mentor-feedback').textContent = 'Send Feedback & Suggested Action';
                showFormError('', false);
            });
        }

        var submitBtn = document.getElementById('btn-submit-mentor-feedback');
        if (submitBtn) {
            submitBtn.addEventListener('click', function () {
                if (submitBtn.disabled) return;
                var shareId = parseInt(document.getElementById('mentor-fb-share-id').value, 10) || 0;
                if (!shareId) return;

                var existing = getPendingFeedback(shareId);
                var basePayload = existing ? existing.payload : collectFeedbackPayload();
                var pending = ensurePendingFeedback(shareId, basePayload);
                var locked = pending.payload;

                setFeedbackFormLocked(true, locked);
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving Feedback...';
                showFormError('', false);

                fetch('/wp-json/cnm-dashboard/v1/mentoring/mentor/reviews/' + shareId + '/feedback', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    body: JSON.stringify({
                        action_id: pending.actionId,
                        feedback_text: locked.feedback_text,
                        clarification_question: locked.clarification_question || '',
                        suggested_action: locked.suggested_action
                    })
                })
                    .then(function (res) { return res.json().then(function (d) { return { ok: res.ok, status: res.status, data: d }; }); })
                    .then(function (r) {
                        submitBtn.disabled = false;
                        var d = r.data || {};
                        if (r.ok && d.success && d.feedback) {
                            clearPendingFeedback(shareId);
                            if (currentDetail) {
                                var existingHist = Array.isArray(currentDetail.feedback_history) ? currentDetail.feedback_history.slice() : [];
                                var filteredHist = existingHist.filter(function (item) { return Number(item.id) !== Number(d.feedback.id); });
                                currentDetail.feedback_history = [d.feedback].concat(filteredHist);
                                renderFeedbackSection(currentDetail);
                            }
                            setFeedbackFormLocked(false, {
                                feedback_text: '',
                                suggested_action: { title: '', subject: 'Physics', task_type: 'Practice', duration_minutes: 35, target_date: boot.today, completion_criterion: '' }
                            });
                            submitBtn.textContent = 'Send Feedback & Suggested Action';
                            showFormError('\u2713 Feedback and suggested next action saved for student.', true);
                            fetchAssignedStudents(true);
                            return;
                        }
                        if (r.status >= 400 && r.status < 500) {
                            clearPendingFeedback(shareId);
                            setFeedbackFormLocked(false, null);
                            submitBtn.textContent = 'Send Feedback & Suggested Action';
                            showFormError(d.message || d.error || 'Could not save feedback.', false);
                        } else {
                            submitBtn.textContent = '\u21bb Retry Sending Feedback';
                            showFormError((d.message || 'Server error while saving feedback.') + ' Original feedback is locked for safe retry.', false);
                        }
                    })
                    .catch(function () {
                        submitBtn.disabled = false;
                        submitBtn.textContent = '\u21bb Retry Sending Feedback';
                        showFormError('Network error: feedback confirmation was not received. Click "Retry Sending Feedback" to resend without duplicates.', false);
                    });
            });
        }

        updateScopeUi();
        renderStudentsList();
        if (students.length > 0) loadStudentDetail(students[0].student_id, '');
    }

    /* ----------------------------------------------------------------------
       6. CRM Identity Integration & Workbook Import Manager
       ---------------------------------------------------------------------- */
    function initIdentityManager() {
        var bootEl = document.getElementById('cnm-identities-bootstrap');
        if (!bootEl) {
            return;
        }
        var REST_NONCE = bootEl.getAttribute('data-nonce') || '';
        var currentBatchId = 0;
        var currentBatchData = null;
        var pendingConfirmCallback = null;
        var cachedBatches = [];
        var currentDetailIdentityId = null;
        var queueTasksCache = [];
        var queueTotalCount = 0;
        var queuePage = 1;
        var QUEUE_PAGE_SIZE = 25;
        var selectedQueueTaskIds = new Set();

        function showNotification(msg, type) {
            var t = type || 'info';
            var el = document.getElementById('adminNotification');
            if (el) {
                el.className = 'alert alert-' + t;
                el.textContent = msg;
                el.style.display = 'block';
            }
        }

        function clearNotification() {
            var el = document.getElementById('adminNotification');
            if (el) {
                el.textContent = '';
                el.style.display = 'none';
            }
        }

        function switchTab(tabId) {
            document.querySelectorAll('.tab-btn').forEach(function (btn) { btn.classList.remove('active'); });
            document.querySelectorAll('.tab-content').forEach(function (c) { c.classList.remove('active'); });
            var btn = document.getElementById('tabBtn' + tabId.charAt(0).toUpperCase() + tabId.slice(1));
            if (btn) btn.classList.add('active');
            var content = document.getElementById('tab-' + tabId);
            if (content) content.classList.add('active');
            if (tabId === 'batches') loadBatches();
            if (tabId === 'queue') loadStaffQueue();
        }

        async function searchIdentities() {
            var q = document.getElementById('lookupQuery').value.trim();
            var type = document.getElementById('lookupType').value;
            var status = document.getElementById('lookupStatus').value;
            var params = new URLSearchParams();
            if (q) params.set('q', q);
            if (type) params.set('identity_type', type);
            if (status) params.set('status', status);

            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities?' + params.toString(), {
                    headers: { 'X-WP-Nonce': REST_NONCE }
                });
                var data = await res.json();
                var tbody = document.getElementById('identitiesTbody');
                tbody.innerHTML = '';

                if (!data.identities || data.identities.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="10" class="cnm-u-text-center cnm-text-muted">No matching identities found.</td></tr>';
                    document.getElementById('identitiesCount').textContent = '0';
                    return;
                }
                document.getElementById('identitiesCount').textContent = data.count;
                data.identities.forEach(function (id) {
                    var tr = document.createElement('tr');
                    var relSummary = '-';
                    if (id.relationships && id.relationships.length > 0) {
                        relSummary = id.relationships.map(function (r) {
                            var name = r.parent_name || r.student_name || 'Relative';
                            var uid = r.parent_unified_id || r.student_unified_id || '';
                            return escHtml(name) + ' (' + escHtml(uid) + ')';
                        }).join(', ');
                    }
                    var wpDisplay = id.wp_user_id ? '<span class="badge badge-info tabular">#' + escHtml(id.wp_user_id) + '</span>' : '<span class="cnm-text-muted">-</span>';
                    var typeCls = id.identity_type === 'student' ? 'info' : (id.identity_type === 'parent' ? 'success' : 'muted');
                    var statusCls = (id.status === 'active' || id.status === 'enrolled') ? 'success' : 'muted';
                    tr.innerHTML =
                        '<td><strong class="tabular">' + escHtml(id.unified_id) + '</strong></td>' +
                        '<td><span class="badge badge-' + typeCls + '">' + escHtml(id.identity_type) + '</span></td>' +
                        '<td><strong>' + escHtml(id.display_name || '-') + '</strong></td>' +
                        '<td class="tabular">' + escHtml(id.phone || '-') + '</td>' +
                        '<td>' + escHtml(id.email || '-') + '</td>' +
                        '<td>' + wpDisplay + '</td>' +
                        '<td class="cnm-fs-sm cnm-u-color-secondary">' + relSummary + '</td>' +
                        '<td class="tabular">' + escHtml(id.lead_id || '-') + '</td>' +
                        '<td><span class="badge badge-' + statusCls + '">' + escHtml(id.status) + '</span></td>' +
                        '<td><button class="btn btn-sm btn-gold-outline btn-identity-profile" onclick="openIdentityDetail(' + (parseInt(id.id, 10) || 0) + ')">Profile</button></td>';
                    tbody.appendChild(tr);
                });
            } catch (e) {
                showNotification('Search error: ' + e.message, 'danger');
            }
        }

        function renderPreview(preview) {
            currentBatchId = preview.batch_id;
            currentBatchData = preview;
            document.getElementById('previewContainer').style.display = 'block';
            document.getElementById('statTotalRows').textContent = preview.summary.total_rows;
            document.getElementById('statNewLeads').textContent = preview.summary.new_leads;
            document.getElementById('statMatches').textContent = preview.summary.confirmed_matches;
            document.getElementById('statDuplicates').textContent = preview.summary.duplicates;
            document.getElementById('statConflicts').textContent = preview.summary.conflicts;
            document.getElementById('statIgnored').textContent = preview.summary.ignored_total;
            document.getElementById('batchInfo').textContent = 'Batch UID: ' + preview.batch_uid + ' | File: ' + preview.filename;

            var conflictsSection = document.getElementById('conflictsSection');
            var conflictsList = document.getElementById('conflictsList');
            conflictsList.innerHTML = '';

            var conflictItems = preview.items.filter(function (i) { return i.match_classification === 'conflict' || i.parent_match_classification === 'conflict'; });
            if (conflictItems.length > 0) {
                conflictsSection.style.display = 'block';
                conflictItems.forEach(function (item) {
                    var div = document.createElement('div');
                    div.className = 'conflict-box';
                    div.id = 'conflict-item-' + item.id;
                    var candidatesHtml = '';
                    if (item.candidates && item.candidates.length > 0) {
                        candidatesHtml = '<div class="cnm-mt-2 cnm-fs-sm cnm-text-muted"><strong>Student Database Match(es):</strong> ' +
                            item.candidates.map(function (c) { return escHtml(c.display_name) + ' (Unified ID: ' + escHtml(c.unified_id || '-') + ', WP User #' + escHtml(c.wp_user_id || 'none') + ', Phone: ' + escHtml(c.phone || '-') + ')'; }).join('; ') + '</div>';
                    }
                    var parentCandidatesHtml = '';
                    if (item.parent_candidates && item.parent_candidates.length > 0) {
                        parentCandidatesHtml = '<div class="cnm-mt-2 cnm-fs-sm cnm-text-muted"><strong>Parent Database Match(es):</strong> ' +
                            item.parent_candidates.map(function (c) { return escHtml(c.display_name) + ' (Unified ID: ' + escHtml(c.unified_id || '-') + ', ID: #' + escHtml(c.id) + ', Phone: ' + escHtml(c.phone || '-') + ')'; }).join('; ') + '</div>';
                    }
                    var itemIdNum = parseInt(item.id, 10) || 0;
                    var parentSectionHtml = '';
                    if (item.parent_match_classification === 'conflict') {
                        var firstParentId = (item.parent_candidates && item.parent_candidates[0] && item.parent_candidates[0].id) ? item.parent_candidates[0].id : '';
                        parentSectionHtml =
                            '<div class="cnm-u-mt-3 cnm-pt-2 cnm-border-t-dashed">' +
                                '<div class="cnm-u-font-semi cnm-u-text-warning cnm-fs-md">Parent Conflict: ' + escHtml(item.parent_name || 'Unnamed Parent') + ' (' + escHtml(item.parent_phone || '-') + ')</div>' +
                                '<div class="cnm-fs-sm cnm-u-color-secondary cnm-mt-1">' + escHtml(item.parent_conflict_reason || 'Parent conflict detected') + '</div>' +
                                parentCandidatesHtml +
                                '<div class="resolution-options cnm-u-mt-2">' +
                                    '<label class="resolution-option"><input type="radio" name="parent_res_' + itemIdNum + '" value="create_new" checked> Create Distinct New Parent</label>' +
                                    '<label class="resolution-option"><input type="radio" name="parent_res_' + itemIdNum + '" value="link_existing"> Link to Existing Parent</label>' +
                                    '<label class="resolution-option"><input type="radio" name="parent_res_' + itemIdNum + '" value="no_parent"> Do Not Link Parent</label>' +
                                    '<input type="number" id="target_parent_' + itemIdNum + '" class="input-text cnm-w-sm cnm-pad-chip cnm-fs-sm" placeholder="Target Parent ID" value="' + escHtml(firstParentId) + '">' +
                                    '<select id="rel_type_' + itemIdNum + '" class="select-input cnm-w-sm cnm-pad-chip cnm-fs-sm"><option value="parent">Parent</option><option value="father">Father</option><option value="mother">Mother</option><option value="guardian">Guardian</option></select>' +
                                '</div>' +
                            '</div>';
                    }
                    var firstCandWp = (item.candidates && item.candidates[0] && item.candidates[0].wp_user_id) ? item.candidates[0].wp_user_id : '';
                    div.innerHTML =
                        '<div class="conflict-title">Row #' + escHtml(item.row_index) + ': Student ' + escHtml(item.student_name || 'Unnamed Lead') + ' (Phone: ' + escHtml(item.student_phone || '-') + ')</div>' +
                        '<div class="cnm-fs-md cnm-text-white">Reason: ' + escHtml(item.conflict_reason || (item.parent_conflict_reason ? 'Parent conflict' : 'Ambiguous match')) + '</div>' +
                        candidatesHtml +
                        '<div class="resolution-options">' +
                            '<label class="resolution-option"><input type="radio" name="res_' + itemIdNum + '" value="create_new" ' + ((item.match_classification === 'new_lead' || item.match_classification === 'conflict') ? 'checked' : '') + '> Create Distinct New Lead</label>' +
                            '<label class="resolution-option"><input type="radio" name="res_' + itemIdNum + '" value="link_existing"> Link to Existing Student</label>' +
                            '<label class="resolution-option"><input type="radio" name="res_' + itemIdNum + '" value="ignore"> Skip / Ignore Row</label>' +
                            '<input type="number" id="target_user_' + itemIdNum + '" class="input-text cnm-w-sm cnm-pad-chip cnm-fs-sm" placeholder="Target WP User ID" value="' + escHtml(firstCandWp) + '">' +
                        '</div>' +
                        parentSectionHtml +
                        '<div class="cnm-mt-2"><button class="btn btn-sm btn-gold btn-gold-outline" onclick="resolveItem(' + itemIdNum + ')">Save Resolution</button>' +
                        '<span id="res_status_' + itemIdNum + '" class="cnm-fs-sm cnm-text-success cnm-u-hidden cnm-ml-2">Saved</span></div>';
                    conflictsList.appendChild(div);
                });
            } else {
                conflictsSection.style.display = 'none';
            }

            var tbody = document.getElementById('previewTbody');
            tbody.innerHTML = '';
            preview.items.forEach(function (item) {
                var tr = document.createElement('tr');
                var badgeClass = 'badge-muted';
                if (item.match_classification === 'new_lead') badgeClass = 'badge-success';
                if (item.match_classification === 'confirmed_match') badgeClass = 'badge-info';
                if (item.match_classification === 'conflict') badgeClass = 'badge-warning';
                var pBadgeClass = 'badge-muted';
                if (item.parent_match_classification === 'new_parent') pBadgeClass = 'badge-success';
                if (item.parent_match_classification === 'confirmed_match') pBadgeClass = 'badge-info';
                if (item.parent_match_classification === 'conflict') pBadgeClass = 'badge-warning';
                tr.innerHTML =
                    '<td class="tabular">#' + escHtml(item.row_index) + '</td>' +
                    '<td><span class="badge ' + badgeClass + '">' + escHtml(item.match_classification) + '</span></td>' +
                    '<td class="tabular">' + escHtml(item.external_lead_id || '-') + '</td>' +
                    '<td><strong>' + escHtml(item.student_name || '-') + '</strong></td>' +
                    '<td class="tabular">' + escHtml(item.student_phone || '-') + '</td>' +
                    '<td>' + escHtml(item.parent_name || '-') + '</td>' +
                    '<td class="tabular">' + escHtml(item.parent_phone || '-') + '</td>' +
                    '<td><span class="badge ' + pBadgeClass + '">' + escHtml(item.parent_match_classification || 'none') + '</span></td>' +
                    '<td class="cnm-fs-sm cnm-text-muted">' + escHtml(item.conflict_reason || item.parent_conflict_reason || (item.resolution_status !== 'none' ? item.resolution_status : 'Ready')) + '</td>';
                tbody.appendChild(tr);
            });
        }

        async function generatePreview() {
            var fileInput = document.getElementById('workbookFile');
            if (!fileInput.files || fileInput.files.length === 0) {
                showNotification('Please select a .xlsx or .csv workbook file to upload.', 'warning');
                return;
            }
            var formData = new FormData();
            formData.append('file', fileInput.files[0]);
            var btn = document.getElementById('btnPreview');
            btn.disabled = true;
            btn.textContent = 'Uploading & Generating Preview...';
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/preview', {
                    method: 'POST',
                    headers: { 'X-WP-Nonce': REST_NONCE },
                    body: formData
                });
                var data = await res.json();
                btn.disabled = false;
                btn.textContent = 'Generate Import Preview';
                if (!data.success) {
                    showNotification('Preview failed: ' + (data.error || 'Unknown error'), 'danger');
                    return;
                }
                showNotification('Preview generated successfully! Total rows: ' + ((data.preview.summary && data.preview.summary.total_rows) || 0), 'success');
                renderPreview(data.preview);
            } catch (e) {
                btn.disabled = false;
                btn.textContent = 'Generate Import Preview';
                showNotification('Error: ' + e.message, 'danger');
            }
        }

        async function resolveItem(itemId) {
            var resRadio = document.querySelector('input[name="res_' + itemId + '"]:checked');
            var selected = resRadio ? resRadio.value : 'create_new';
            var targetUserIdInput = document.getElementById('target_user_' + itemId);
            var targetUserId = targetUserIdInput ? targetUserIdInput.value : '';
            var parentRadio = document.querySelector('input[name="parent_res_' + itemId + '"]:checked');
            var parentAction = parentRadio ? parentRadio.value : null;
            var parentTargetInput = document.getElementById('target_parent_' + itemId);
            var parentTargetId = parentTargetInput ? parentTargetInput.value : null;
            var relTypeSelect = document.getElementById('rel_type_' + itemId);
            var relType = relTypeSelect ? relTypeSelect.value : 'parent';

            var payload = {
                batch_id: currentBatchId,
                item_id: itemId,
                action: selected,
                target_user_id: targetUserId ? parseInt(targetUserId, 10) : null,
                notes: 'Resolved via admin console'
            };
            if (parentAction) {
                payload.parent_action = parentAction;
                payload.parent_target_identity_id = parentTargetId ? parseInt(parentTargetId, 10) : null;
                payload.parent_relationship_type = relType;
                payload.parent_notes = 'Resolved via admin console';
            }
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/resolve', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify(payload)
                });
                var data = await res.json();
                if (data.success) {
                    var statusSpan = document.getElementById('res_status_' + itemId);
                    statusSpan.style.display = 'inline';
                    statusSpan.textContent = 'Saved (' + selected + (parentAction ? ', parent: ' + parentAction : '') + ')';
                    showNotification('Conflict item #' + itemId + ' resolved.', 'success');
                } else {
                    showNotification('Failed to resolve: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Resolution error: ' + e.message, 'danger');
            }
        }

        function openIdentityConfirm(title, message, okLabel, onConfirm) {
            if (window.__auto_confirm) {
                if (typeof onConfirm === 'function') onConfirm();
                return;
            }
            var modal = document.getElementById('cnmConfirmCommitModal');
            if (!modal) {
                if (typeof onConfirm === 'function') onConfirm();
                return;
            }
            document.getElementById('cnmConfirmCommitTitle').textContent = title || 'Confirm Action';
            document.getElementById('cnmConfirmCommitMsg').textContent = message || '';
            document.getElementById('cnmConfirmCommitOk').textContent = okLabel || 'Confirm';
            pendingConfirmCallback = onConfirm;
            modal.style.display = 'flex';
            document.getElementById('cnmConfirmCommitCancel').focus();
        }
        function closeIdentityConfirm() {
            var modal = document.getElementById('cnmConfirmCommitModal');
            if (modal) modal.style.display = 'none';
            pendingConfirmCallback = null;
        }

        async function executeCommitImport() {
            var btn = document.getElementById('btnCommit');
            btn.disabled = true;
            btn.textContent = 'Committing Import...';
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/commit', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ batch_id: currentBatchId })
                });
                var data = await res.json();
                btn.disabled = false;
                btn.textContent = 'Commit Import (Execute)';
                if (!data.success) {
                    showNotification('Import failed: ' + (data.error || 'Unknown error'), 'danger');
                    return;
                }
                showNotification('Import completed successfully! Total imported: ' + data.result.imported_count + '.', 'success');
                switchTab('batches');
            } catch (e) {
                btn.disabled = false;
                btn.textContent = 'Commit Import (Execute)';
                showNotification('Commit error: ' + e.message, 'danger');
            }
        }

        async function commitImport() {
            if (!currentBatchId) {
                showNotification('No active import preview.', 'warning');
                return;
            }
            openIdentityConfirm(
                'Commit Workbook Import?',
                'Execute this CRM import batch? Verified gateway payments and student entitlements will NOT be modified.',
                'Execute Import',
                executeCommitImport
            );
        }

        function isTestBatchRow(b) {
            var fn = String((b && b.filename) || '').toLowerCase();
            return fn.indexOf('browser_crm_test') !== -1 || /^test[_-]/.test(fn) || fn.indexOf('fixture') !== -1;
        }

        function renderBatchesTable() {
            var tbody = document.getElementById('batchesTbody');
            var toggle = document.getElementById('batchesHideTestToggle');
            var countBadge = document.getElementById('batchesCountBadge');
            if (!tbody) return;
            var hideTests = !!(toggle && toggle.checked);
            var visible = hideTests ? cachedBatches.filter(function (b) { return !isTestBatchRow(b); }) : cachedBatches;
            if (countBadge) countBadge.textContent = String(visible.length);
            tbody.innerHTML = '';
            if (visible.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="cnm-u-text-center cnm-text-muted">No matching import batches found.</td></tr>';
                return;
            }
            visible.forEach(function (b) {
                var tr = document.createElement('tr');
                var isCommitted = b.status === 'committed';
                var conflictsNum = parseInt(b.conflicts_count || 0, 10);
                var conflictBadge = conflictsNum > 0
                    ? '<span class="badge badge-warning tabular">' + conflictsNum + ' conflict' + (conflictsNum === 1 ? '' : 's') + '</span>'
                    : '<span class="badge badge-success tabular">\u2713 0</span>';
                var actionLabel = isCommitted ? 'Inspect' : 'Resume Preview';
                tr.innerHTML =
                    '<td><div class="cnm-u-font-bold cnm-u-color-primary">' + escHtml(b.filename || 'Workbook') + '</div><span class="uid-pill">' + escHtml(b.batch_uid) + '</span></td>' +
                    '<td><span class="badge ' + (isCommitted ? 'badge-success' : 'badge-warning') + '">' + escHtml(b.status) + '</span></td>' +
                    '<td class="tabular">' + escHtml(b.total_rows) + '</td>' +
                    '<td class="tabular">' + escHtml(b.imported_count) + '</td>' +
                    '<td>' + conflictBadge + '</td>' +
                    '<td class="tabular cnm-fs-sm cnm-text-muted">' + escHtml(b.created_at) + '</td>' +
                    '<td><button class="btn btn-sm btn-ghost" onclick="viewBatch(' + (parseInt(b.id, 10) || 0) + ')">' + actionLabel + '</button></td>';
                tbody.appendChild(tr);
            });
        }

        async function loadBatches() {
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/batches', {
                    headers: { 'X-WP-Nonce': REST_NONCE }
                });
                var data = await res.json();
                cachedBatches = data.batches || [];
                var testCount = cachedBatches.filter(isTestBatchRow).length;
                var realCount = cachedBatches.length - testCount;
                var toggle = document.getElementById('batchesHideTestToggle');
                var lbl = document.getElementById('batchesHideTestLabel');
                if (lbl) lbl.textContent = 'Hide Test Batches (' + testCount + ')';
                if (toggle && !toggle.dataset.userTouched) toggle.checked = (realCount > 0 && testCount > 0);
                renderBatchesTable();
            } catch (e) {}
        }

        async function viewBatch(batchId) {
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/batches/' + batchId, {
                    headers: { 'X-WP-Nonce': REST_NONCE }
                });
                var data = await res.json();
                if (data.batch) {
                    document.querySelectorAll('.tab-btn')[1].click();
                    renderPreview({
                        batch_id: data.batch.id,
                        batch_uid: data.batch.batch_uid,
                        filename: data.batch.filename,
                        summary: {
                            total_rows: data.batch.total_rows,
                            new_leads: data.batch.new_leads_count,
                            confirmed_matches: data.batch.confirmed_matches_count,
                            duplicates: data.batch.duplicates_count,
                            conflicts: data.batch.conflicts_count,
                            ignored_total: data.batch.ignored_count
                        },
                        items: data.batch.items
                    });
                }
            } catch (e) {
                if (window.CNMUI) window.CNMUI.toast('Failed to load batch: ' + (e.message || 'Unknown error'), 'error');
                else showNotification('Failed to load batch: ' + (e.message || 'Unknown error'), 'danger');
            }
        }

        async function openIdentityDetail(identityId) {
            try {
                currentDetailIdentityId = identityId;
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/' + identityId, {
                    headers: { 'X-WP-Nonce': REST_NONCE }
                });
                var text = await res.text();
                var data;
                try { data = JSON.parse(text); } catch (parseErr) {
                    showNotification('Failed to load identity (HTTP ' + res.status + '): ' + text.slice(0, 100), 'danger');
                    return;
                }
                if (!data.success || !data.identity) {
                    showNotification('Failed to load identity: ' + (data.error || 'Unknown error'), 'danger');
                    return;
                }
                var id = data.identity;
                currentDetailIdentityId = id.id;
                document.getElementById('modalStudentName').textContent = id.display_name || 'Student Profile';
                document.getElementById('modalUnifiedId').textContent = id.unified_id;
                document.getElementById('modalTypeBadge').textContent = id.identity_type.toUpperCase();
                document.getElementById('modalTypeBadge').className = 'badge badge-' + (id.identity_type === 'student' ? 'info' : (id.identity_type === 'parent' ? 'success' : 'muted'));
                document.getElementById('modalStatusBadge').textContent = (id.status || 'lead').toUpperCase();
                document.getElementById('modalStatusBadge').className = 'badge badge-' + ((id.status === 'enrolled' || id.status === 'active') ? 'success' : 'muted');
                document.getElementById('modalWpBadge').textContent = id.wp_user_id ? ('WP User #' + id.wp_user_id) : 'No WP Account';
                document.getElementById('modalEmail').textContent = id.email || '-';
                document.getElementById('modalPhone').textContent = id.phone || '-';
                document.getElementById('modalLeadId').textContent = id.lead_id || '-';
                document.getElementById('modalSource').textContent = id.source || '-';
                document.getElementById('modalCrmStatus').textContent = (data.crm_status || id.status || '-').toUpperCase();
                document.getElementById('modalParents').textContent = (data.parent_relationships && data.parent_relationships.length > 0)
                    ? data.parent_relationships.map(function (p) { return (p.parent_name || 'Parent') + ' (' + p.parent_unified_id + ') [' + p.relationship_type + ']'; }).join(', ')
                    : 'None linked';

                var opCard = document.getElementById('modalOpActionsCard');
                var opContent = document.getElementById('modalOpActionsContent');
                opContent.innerHTML = '';
                var opActions = data.operational_actions || [];
                if (opActions.length > 0) {
                    opCard.style.display = 'block';
                    opActions.forEach(function (act) {
                        var div = document.createElement('div');
                        div.style.cssText = 'background:var(--cnm-os-surface-subtle);padding:12px;border-radius:6px;margin-bottom:8px;border:1px solid var(--cnm-os-border);';
                        var actionHtml = '<div class="cnm-fs-md cnm-fw-bold cnm-u-mb-1">' + escHtml(act.type) + ' (Status: <span class="op-status-val">' + escHtml(act.status) + '</span>)</div>';
                        actionHtml += '<div class="cnm-fs-sm cnm-text-muted cnm-u-mb-2">' + escHtml(act.reason || '') + '</div>';
                        var safeIdentityId = parseInt(id.id, 10) || 0;
                        if (act.type === 'ambiguous_lead_match' && act.status === 'pending_resolution') {
                            actionHtml += '<div class="cnm-u-mb-2 cnm-fs-sm"><strong>Candidate Leads:</strong> ';
                            if (act.candidates && act.candidates.length > 0) {
                                actionHtml += act.candidates.map(function (c) { return escHtml(c.display_name) + ' (' + escHtml(c.unified_id) + ', Lead: ' + escHtml(c.lead_id || '-') + ')'; }).join('; ');
                            }
                            actionHtml += '</div>';
                            var safeActId = escHtml(String(act.id || '')).replace(/'/g, '&#039;');
                            actionHtml += '<div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap"><button class="btn btn-sm btn-ghost btn-resolve-separate" onclick="resolveAmbiguousAction(' + safeIdentityId + ', \'' + safeActId + '\', \'confirm_separate\')">Confirm as Separate Identity</button>';
                            if (act.candidates && act.candidates.length > 0) {
                                var candId = parseInt(act.candidates[0].id, 10) || 0;
                                actionHtml += '<button class="btn btn-sm btn-gold-outline btn-resolve-lead" onclick="resolveAmbiguousAction(' + safeIdentityId + ', \'' + safeActId + '\', \'link_to_lead\', ' + candId + ')">Link to Lead (' + escHtml(act.candidates[0].unified_id) + ')</button>';
                            }
                            actionHtml += '</div>';
                        } else if (act.task_id) {
                            var safeTaskId = parseInt(act.task_id, 10) || 0;
                            actionHtml += '<div class="cnm-fs-xs cnm-text-gold cnm-mb-2">Due: ' + (act.due_date ? escHtml(act.due_date) : 'No deadline (Pending prerequisite)') + '</div>';
                            if (act.task_type === 'mentor_assignment') {
                                actionHtml += '<div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-mt-2"><input type="number" id="inputMentorId_' + safeTaskId + '" list="cnmStaffMentorList" placeholder="Mentor User ID" class="cnm-pad-chip cnm-radius-xs cnm-bg-inset cnm-border cnm-text-white cnm-w-sm cnm-fs-sm"><button class="btn btn-sm btn-gold-outline btn-assign-mentor" onclick="assignMentorAction(' + safeIdentityId + ', ' + safeTaskId + ')">Assign Mentor</button></div>';
                            } else {
                                actionHtml += '<button class="btn btn-sm btn-ghost btn-complete-task" onclick="completeStaffTaskAction(' + safeIdentityId + ', ' + safeTaskId + ')">Mark Task Completed</button>';
                            }
                        } else if (act.job_id) {
                            var safeJobId = parseInt(act.job_id, 10) || 0;
                            actionHtml += '<div class="cnm-fs-xs cnm-text-error cnm-mb-2">Error: ' + escHtml(act.last_error || 'Execution failed') + ' (Attempts: ' + escHtml(act.attempts) + ')</div>';
                            if (act.status === 'failed' || act.status === 'retryable') {
                                actionHtml += '<button class="btn btn-sm btn-gold-outline btn-retry-crm" onclick="retryCrmSyncAction(' + safeJobId + ')">Retry CRM Sync</button>';
                            } else if (act.status === 'pending') {
                                actionHtml += '<span class="badge badge-info op-job-pending cnm-fs-xs">Pending Worker Pickup</span>';
                            }
                        }
                        div.innerHTML = actionHtml;
                        opContent.appendChild(div);
                    });
                } else {
                    opCard.style.display = 'none';
                }

                var obGrid = document.getElementById('modalOnboardingGrid');
                obGrid.innerHTML = '';
                var chk = data.onboarding_checklist;
                var ob = data.onboarding_status;
                if (chk && chk.milestones) {
                    var chkHtml = '';
                    var mList = [
                        { k: 'access_granted', label: '1. Access Granted' },
                        { k: 'first_login', label: '2. First Login' },
                        { k: 'onboarding_submitted', label: '3. Onboarding Submitted' },
                        { k: 'diagnostic_completed', label: '4. Diagnostic Completed' },
                        { k: 'mentor_assigned', label: '5. Mentor Assigned' },
                        { k: 'first_mission_completed', label: '6. First Mission' }
                    ];
                    mList.forEach(function (m) {
                        var item = chk.milestones[m.k] || {};
                        var isDone = !!item.completed;
                        var note = isDone ? (item.completed_at ? ('Done: ' + item.completed_at.slice(0, 10)) : 'Verified') : (item.missing_note || 'Pending');
                        chkHtml +=
                            '<div style="background:var(--cnm-os-surface-subtle); padding:10px; border-radius:6px; text-align:center; border:1px solid ' + (isDone ? 'var(--cnm-status-success-border)' : 'var(--cnm-os-border)') + ';">' +
                                '<div class="cnm-fs-xs cnm-text-muted">' + escHtml(m.label) + '</div>' +
                                '<div style="font-weight:bold; margin:4px 0; color:' + (isDone ? 'var(--success)' : 'var(--gold)') + ';">' + (isDone ? '\u2713 Completed' : 'Pending') + '</div>' +
                                '<div title="' + escHtml(note) + '" class="cnm-u-text-10 cnm-text-muted cnm-overflow-hidden cnm-ellipsis cnm-nowrap">' + escHtml(note) + '</div>' +
                            '</div>';
                    });
                    var read = chk.academic_readiness || {};
                    var scoreStr = (typeof read.score === 'number') ? (read.score.toFixed(2) + '%') : '0.00%';
                    chkHtml +=
                        '<div class="cnm-col-span-full cnm-bg-inset cnm-pad-btn-sm cnm-radius-sm cnm-fs-xs cnm-u-flex cnm-u-justify-between cnm-u-items-center">' +
                            '<span><strong>Academic Readiness:</strong> ' + escHtml(scoreStr) + ' (' + escHtml(read.state || 'Collecting Data') + ') - <em>' + escHtml(read.risk_summary || 'Insufficient evidence') + '</em></span>' +
                            '<span class="badge ' + (read.is_unlocked ? 'badge-success' : 'badge-muted') + ' cnm-u-text-10">' + (read.is_unlocked ? 'Unlocked' : 'Locked / Baseline') + '</span>' +
                        '</div>';
                    obGrid.innerHTML = chkHtml;
                } else if (ob) {
                    obGrid.innerHTML =
                        '<div class="cnm-bg-subtle cnm-p-2 cnm-radius-sm cnm-u-text-center"><div class="cnm-fs-xs cnm-text-muted">Wizard</div><div style="font-weight:bold; color:' + (ob.completed ? 'var(--success)' : 'var(--gold)') + ';">' + (ob.completed ? 'Completed' : 'Incomplete') + '</div></div>' +
                        '<div class="cnm-bg-subtle cnm-p-2 cnm-radius-sm cnm-u-text-center"><div class="cnm-fs-xs cnm-text-muted">Target Exam</div><div class="cnm-fw-bold">' + escHtml(ob.target_exam || 'N/A') + '</div></div>' +
                        '<div class="cnm-bg-subtle cnm-p-2 cnm-radius-sm cnm-u-text-center"><div class="cnm-fs-xs cnm-text-muted">Tool States</div><div class="cnm-fw-bold cnm-text-gold">' + escHtml(ob.tool_states || 0) + '</div></div>' +
                        '<div class="cnm-bg-subtle cnm-p-2 cnm-radius-sm cnm-u-text-center"><div class="cnm-fs-xs cnm-text-muted">Test Scores</div><div class="cnm-fw-bold">' + escHtml(ob.test_scores || 0) + '</div></div>' +
                        '<div class="cnm-bg-subtle cnm-p-2 cnm-radius-sm cnm-u-text-center"><div class="cnm-fs-xs cnm-text-muted">Readiness</div><div class="cnm-fw-bold cnm-fs-sm">' + escHtml(ob.readiness_state || 'Not Started') + '</div></div>';
                } else {
                    obGrid.innerHTML = '<div class="cnm-text-muted cnm-fs-sm">No student account linked yet.</div>';
                }

                var ordersTbody = document.getElementById('modalOrdersTbody');
                ordersTbody.innerHTML = '';
                var orders = data.orders || [];
                if (orders.length > 0) {
                    orders.forEach(function (o) {
                        var tr = document.createElement('tr');
                        tr.innerHTML =
                            '<td><strong class="tabular">' + escHtml(o.order_number) + '</strong></td>' +
                            '<td><span class="badge badge-info">' + escHtml(o.product_code || o.offer_code) + '</span></td>' +
                            '<td class="tabular">' + escHtml(((o.amount || 0) / 100).toFixed(2)) + ' ' + escHtml(o.currency) + '</td>' +
                            '<td><span class="badge badge-' + (o.payment_status === 'captured' ? 'success' : 'muted') + '">' + escHtml(o.payment_status) + '</span></td>' +
                            '<td><span class="badge badge-' + (o.admission_status === 'admitted' ? 'success' : 'danger') + '">' + escHtml(o.admission_status) + '</span></td>' +
                            '<td class="tabular cnm-text-muted cnm-fs-xs">' + escHtml(o.created_at) + '</td>';
                        ordersTbody.appendChild(tr);
                    });
                } else {
                    ordersTbody.innerHTML = '<tr><td colspan="6" class="cnm-u-text-center cnm-text-muted">No commerce orders recorded.</td></tr>';
                }

                var entTbody = document.getElementById('modalEntitlementsTbody');
                entTbody.innerHTML = '';
                var ents = data.entitlements || [];
                if (ents.length > 0) {
                    ents.forEach(function (e) {
                        var tr = document.createElement('tr');
                        tr.innerHTML =
                            '<td><strong>' + escHtml(e.product_code ? e.product_code.toUpperCase() : '-') + '</strong></td>' +
                            '<td>' + escHtml(e.source || 'order_purchase') + '</td>' +
                            '<td class="cnm-font-mono">' + escHtml(e.reference_id || '-') + '</td>' +
                            '<td class="tabular cnm-fs-xs cnm-text-muted">' + escHtml(e.starts_at || 'Immediate') + '</td>' +
                            '<td class="tabular cnm-fs-xs cnm-text-muted">' + escHtml(e.expires_at || (e.is_unlimited ? 'Unlimited' : '-')) + '</td>' +
                            '<td><span class="badge badge-' + (e.status === 'active' ? 'success' : 'muted') + '">' + escHtml(e.status) + '</span></td>';
                        entTbody.appendChild(tr);
                    });
                } else {
                    entTbody.innerHTML = '<tr><td colspan="6" class="cnm-u-text-center cnm-text-muted">No active or historical entitlements.</td></tr>';
                }

                document.getElementById('identityDetailModal').style.display = 'block';
            } catch (e) {
                showNotification('Error opening identity profile: ' + e.message, 'danger');
            }
        }

        function closeIdentityDetail() {
            document.getElementById('identityDetailModal').style.display = 'none';
        }

        async function resolveAmbiguousAction(identityId, actionId, decision, targetLeadId) {
            openIdentityConfirm(
                'Resolve Ambiguous Identity?',
                'Are you sure you want to resolve this action with decision: ' + decision + '?',
                'Confirm Resolution',
                async function () {
                    try {
                        var payload = { action_id: actionId, resolution: decision, target_lead_id: targetLeadId || null, notes: 'Resolved via identity manager admin profile' };
                        var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/' + encodeURIComponent(identityId) + '/resolve-ambiguous-lead', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                            body: JSON.stringify(payload)
                        });
                        var data = await res.json();
                        if (data.success) {
                            showNotification('Ambiguous lead resolved successfully!', 'success');
                            openIdentityDetail(identityId);
                            searchIdentities();
                        } else {
                            showNotification('Resolution failed: ' + (data.error || 'Unknown error'), 'danger');
                        }
                    } catch (e) {
                        showNotification('Error: ' + e.message, 'danger');
                    }
                }
            );
        }

        async function retryCrmSyncAction(jobId) {
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/crm/retry-sync', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ job_id: jobId })
                });
                var data = await res.json();
                if (data.success) {
                    showNotification('CRM sync job safely retried!', 'success');
                    if (currentDetailIdentityId) openIdentityDetail(currentDetailIdentityId);
                } else {
                    showNotification('Retry failed: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Error retrying CRM sync: ' + e.message, 'danger');
            }
        }

        async function assignMentorAction(identityId, taskId) {
            try {
                var input = document.getElementById('inputMentorId_' + taskId);
                var mentorId = input ? parseInt(input.value, 10) : 0;
                if (!mentorId || isNaN(mentorId)) {
                    showNotification('Please enter a valid numeric Mentor User ID.', 'danger');
                    return;
                }
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/' + identityId + '/assign-mentor', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ mentor_id: mentorId, task_id: taskId })
                });
                var data = await res.json();
                if (data.success) {
                    showNotification('Mentor assigned successfully!', 'success');
                    openIdentityDetail(identityId);
                } else {
                    showNotification('Assignment failed: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Error assigning mentor: ' + e.message, 'danger');
            }
        }

        async function completeStaffTaskAction(identityId, taskId) {
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/' + taskId + '/complete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ notes: 'Manually marked completed by staff' })
                });
                var data = await res.json();
                if (data.success) {
                    showNotification('Staff task completed!', 'success');
                    openIdentityDetail(identityId);
                } else {
                    showNotification('Task completion failed: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Error completing task: ' + e.message, 'danger');
            }
        }

        function formatTaskTypeLabel(rawType) {
            var map = {
                mentor_assignment: { label: 'Mentor Assignment', cls: 'badge-gold' },
                onboarding_followup: { label: 'Onboarding Follow-up', cls: 'badge-info' },
                diagnostic_review: { label: 'Diagnostic Review', cls: 'badge-warning' },
                first_mission_review: { label: 'First Mission Review', cls: 'badge-success' }
            };
            if (map[rawType]) return map[rawType];
            var clean = String(rawType || 'Staff Task').replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
            return { label: clean, cls: 'badge-muted' };
        }

        function updateQueueBulkBar() {
            var bar = document.getElementById('queueBulkBar');
            var countEl = document.getElementById('queueBulkCount');
            var n = selectedQueueTaskIds.size;
            if (bar) bar.style.display = n > 0 ? 'flex' : 'none';
            if (countEl) countEl.textContent = n + (n === 1 ? ' task selected' : ' tasks selected');
        }

        function toggleQueueTaskSelect(taskId, checked) {
            var idStr = String(taskId);
            if (checked) selectedQueueTaskIds.add(idStr);
            else selectedQueueTaskIds.delete(idStr);
            updateQueueBulkBar();
        }

        function toggleSelectAllQueue(checked) {
            document.querySelectorAll('.queue-row-checkbox').forEach(function (cb) {
                cb.checked = checked;
                var tid = cb.getAttribute('data-task-id');
                if (tid) {
                    if (checked) selectedQueueTaskIds.add(String(tid));
                    else selectedQueueTaskIds.delete(String(tid));
                }
            });
            updateQueueBulkBar();
        }

        function clearQueueSelection() {
            selectedQueueTaskIds.clear();
            var selAll = document.getElementById('queueSelectAll');
            if (selAll) selAll.checked = false;
            document.querySelectorAll('.queue-row-checkbox').forEach(function (cb) { cb.checked = false; });
            updateQueueBulkBar();
        }

        async function bulkAssignSelectedTasks() {
            var mentorSel = document.getElementById('queueBulkMentorSelect');
            var ownerId = mentorSel ? parseInt(mentorSel.value, 10) : 0;
            if (!ownerId || isNaN(ownerId)) {
                showNotification('Please select a staff/mentor owner for bulk assignment.', 'warning');
                return;
            }
            var ids = Array.from(selectedQueueTaskIds);
            if (!ids.length) return;
            var btn = document.getElementById('queueBulkAssignBtn');
            if (btn) { btn.disabled = true; btn.textContent = 'Assigning...'; }
            var okCount = 0;
            for (var i = 0; i < ids.length; i++) {
                try {
                    var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/' + encodeURIComponent(ids[i]) + '/assign-owner', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                        body: JSON.stringify({ owner_id: ownerId })
                    });
                    var d = await res.json();
                    if (d.success) okCount++;
                } catch (err) {}
            }
            if (btn) { btn.disabled = false; btn.textContent = 'Assign Selected'; }
            clearQueueSelection();
            showNotification('Assigned ' + okCount + ' of ' + ids.length + ' selected task(s) to owner #' + ownerId + '.', okCount > 0 ? 'success' : 'danger');
            loadStaffQueue();
        }

        function renderStaffQueuePage() {
            var tbody = document.getElementById('staffQueueTbody');
            var searchEl = document.getElementById('queueSearchInput');
            var totalBadge = document.getElementById('queueTotalBadge');
            var pagBar = document.getElementById('queuePaginationBar');
            var pagSummary = document.getElementById('queuePaginationSummary');
            var pagInd = document.getElementById('queuePageIndicator');
            var prevBtn = document.getElementById('queuePrevBtn');
            var nextBtn = document.getElementById('queueNextBtn');
            if (!tbody) return;

            var q = searchEl ? searchEl.value.trim().toLowerCase() : '';
            var filtered = !q ? queueTasksCache : queueTasksCache.filter(function (t) {
                var hay = ['#' + t.id, 'student #' + t.student_id, t.student_name || '', t.student_email || '', t.student_unified_id || '', t.owner_name || '', t.task_type || ''].join(' ').toLowerCase();
                return hay.indexOf(q) !== -1;
            });

            var totalVisible = filtered.length;
            var totalPages = Math.max(1, Math.ceil(totalVisible / QUEUE_PAGE_SIZE));
            if (queuePage > totalPages) queuePage = totalPages;
            var startIdx = (queuePage - 1) * QUEUE_PAGE_SIZE;
            var pageItems = filtered.slice(startIdx, startIdx + QUEUE_PAGE_SIZE);

            if (totalBadge) totalBadge.textContent = String(q ? totalVisible : Math.max(queueTotalCount, totalVisible));
            if (pageItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="cnm-u-text-center cnm-text-muted">No staff tasks found matching criteria.</td></tr>';
                if (pagBar) pagBar.style.display = 'none';
                return;
            }

            tbody.innerHTML = pageItems.map(function (t) {
                var taskId = parseInt(t.id, 10) || 0;
                var studentId = parseInt(t.student_id, 10) || 0;
                var isCompleted = t.status === 'completed';
                var statusBadge = isCompleted ? '<span class="badge badge-success">Completed</span>' : '<span class="badge badge-warning">Pending</span>';
                var dueDateHtml = t.due_date ? '<span class="tabular">' + escHtml(String(t.due_date).replace('T', ' ').slice(0, 16)) + '</span>' : '<span class="cnm-text-muted">No due date</span>';
                var ownerDisplay = t.owner_id
                    ? '<span class="cnm-fs-sm cnm-text-bright">' + escHtml(t.owner_name ? (t.owner_name + ' (#' + t.owner_id + ')') : ('#' + t.owner_id)) + '</span>'
                    : '<span class="cnm-text-muted cnm-fs-sm">Unassigned</span>';
                var taskPill = formatTaskTypeLabel(t.task_type);
                var studentDisplayName = t.student_name ? '<div class="cnm-u-font-bold cnm-u-color-primary">' + escHtml(t.student_name) + '</div>' : '';
                var studentEmail = t.student_email ? (' &middot; ' + escHtml(t.student_email)) : '';
                var isChecked = selectedQueueTaskIds.has(String(taskId)) ? 'checked' : '';
                return '<tr>' +
                    '<td>' + (!isCompleted ? '<input type="checkbox" class="queue-row-checkbox" data-task-id="' + taskId + '" ' + isChecked + ' aria-label="Select task #' + taskId + '" onchange="toggleQueueTaskSelect(' + taskId + ', this.checked)">' : '') + '</td>' +
                    '<td><strong class="tabular">#' + taskId + '</strong></td>' +
                    '<td>' + studentDisplayName + '<div class="tabular cnm-fs-sm cnm-text-muted">Student #' + studentId + studentEmail + '</div></td>' +
                    '<td><span class="badge ' + taskPill.cls + '">' + escHtml(taskPill.label) + '</span></td>' +
                    '<td>' + dueDateHtml + '</td>' +
                    '<td>' + statusBadge + '</td>' +
                    '<td><div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">' + ownerDisplay + (!isCompleted ? '<div class="cnm-u-iflex cnm-u-gap-1 cnm-u-items-center"><input type="number" id="inputOwner_' + taskId + '" list="cnmStaffMentorList" placeholder="UID" class="cnm-w-avatar-lg cnm-pad-badge cnm-fs-xs cnm-bg-card cnm-border cnm-text-white cnm-radius-xs"><button class="btn btn-sm btn-ghost cnm-pad-badge cnm-fs-xs" onclick="assignTaskOwnerAction(' + taskId + ')">Set</button></div>' : '') + '</div></td>' +
                    '<td><div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">' +
                        (!isCompleted && t.task_type === 'mentor_assignment' ? '<button class="btn btn-sm btn-gold-outline cnm-pad-chip cnm-fs-xs" onclick="openIdentityDetailByStudentId(' + studentId + ')">Assign Mentor</button>' : '') +
                        (!isCompleted && t.task_type !== 'mentor_assignment' ? '<button class="btn btn-sm btn-ghost cnm-pad-chip cnm-fs-xs" onclick="completeTaskDirectAction(' + taskId + ')">Mark Done</button>' : '') +
                        '<button class="btn btn-sm btn-ghost cnm-pad-chip cnm-fs-xs" onclick="openIdentityDetailByStudentId(' + studentId + ')">View Profile</button>' +
                    '</div></td>' +
                '</tr>';
            }).join('');

            if (pagBar) {
                pagBar.style.display = 'flex';
                var showFrom = startIdx + 1;
                var showTo = Math.min(totalVisible, startIdx + pageItems.length);
                var totalLabel = q ? totalVisible : Math.max(queueTotalCount, totalVisible);
                if (pagSummary) pagSummary.textContent = 'Showing ' + showFrom + '–' + showTo + ' of ' + totalLabel + ' tasks';
                if (pagInd) pagInd.textContent = 'Page ' + queuePage + ' of ' + totalPages;
                if (prevBtn) prevBtn.disabled = (queuePage <= 1);
                if (nextBtn) nextBtn.disabled = (queuePage >= totalPages);
            }
        }

        function changeQueuePage(delta) {
            queuePage = Math.max(1, queuePage + delta);
            renderStaffQueuePage();
        }

        async function loadStaffQueue() {
            var tbody = document.getElementById('staffQueueTbody');
            if (!tbody) return;
            tbody.innerHTML = '<tr><td colspan="8" class="cnm-u-text-center cnm-text-muted">Loading staff tasks...</td></tr>';
            var typeFilter = document.getElementById('queueTaskTypeFilter') ? document.getElementById('queueTaskTypeFilter').value : '';
            var statusFilter = document.getElementById('queueStatusFilter') ? document.getElementById('queueStatusFilter').value : '';
            var params = new URLSearchParams();
            if (typeFilter) params.append('task_type', typeFilter);
            if (statusFilter) params.append('status', statusFilter);
            params.append('limit', '200');
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks?' + params.toString(), {
                    headers: { 'X-WP-Nonce': REST_NONCE }
                });
                var data = await res.json();
                queueTasksCache = (data.tasks || []).slice().sort(function (a, b) { return (parseInt(b.id, 10) || 0) - (parseInt(a.id, 10) || 0); });
                queueTotalCount = typeof data.total_count === 'number' ? data.total_count : queueTasksCache.length;
                renderStaffQueuePage();
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="8" class="cnm-u-text-center cnm-text-error">Error loading staff queue: ' + escHtml(e.message) + '</td></tr>';
            }
        }

        async function assignTaskOwnerAction(taskId) {
            var input = document.getElementById('inputOwner_' + taskId);
            var ownerId = input ? parseInt(input.value, 10) : 0;
            if (!ownerId || isNaN(ownerId)) {
                showNotification('Please enter a valid numeric Owner User ID.', 'danger');
                return;
            }
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/' + taskId + '/assign-owner', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ owner_id: ownerId })
                });
                var data = await res.json();
                if (data.success) {
                    showNotification('Task #' + taskId + ' assigned to staff owner #' + ownerId + '.', 'success');
                    loadStaffQueue();
                } else {
                    showNotification('Owner assignment failed: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Error assigning task owner: ' + e.message, 'danger');
            }
        }

        async function completeTaskDirectAction(taskId) {
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/' + taskId + '/complete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ notes: 'Manually completed from staff queue' })
                });
                var data = await res.json();
                if (data.success) {
                    showNotification('Task #' + taskId + ' marked completed.', 'success');
                    loadStaffQueue();
                } else {
                    showNotification('Task completion failed: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Error completing task: ' + e.message, 'danger');
            }
        }

        async function openIdentityDetailByStudentId(studentId) {
            try {
                var res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities?student_id=' + studentId + '&limit=1', {
                    headers: { 'X-WP-Nonce': REST_NONCE }
                });
                var data = await res.json();
                if (data.identities && data.identities.length > 0) openIdentityDetail(data.identities[0].id);
                else showNotification('No CNM identity found for student #' + studentId, 'danger');
            } catch (e) {
                showNotification('Error finding identity: ' + e.message, 'danger');
            }
        }

        window.showNotification = showNotification;
        window.clearNotification = clearNotification;
        window.switchTab = switchTab;
        window.searchIdentities = searchIdentities;
        window.generatePreview = generatePreview;
        window.resolveItem = resolveItem;
        window.commitImport = commitImport;
        window.loadBatches = loadBatches;
        window.renderBatchesTable = renderBatchesTable;
        window.viewBatch = viewBatch;
        window.openIdentityDetail = openIdentityDetail;
        window.closeIdentityDetail = closeIdentityDetail;
        window.resolveAmbiguousAction = resolveAmbiguousAction;
        window.retryCrmSyncAction = retryCrmSyncAction;
        window.assignMentorAction = assignMentorAction;
        window.completeStaffTaskAction = completeStaffTaskAction;
        window.toggleQueueTaskSelect = toggleQueueTaskSelect;
        window.toggleSelectAllQueue = toggleSelectAllQueue;
        window.clearQueueSelection = clearQueueSelection;
        window.bulkAssignSelectedTasks = bulkAssignSelectedTasks;
        window.changeQueuePage = changeQueuePage;
        window.loadStaffQueue = loadStaffQueue;
        window.renderStaffQueuePage = renderStaffQueuePage;
        window.assignTaskOwnerAction = assignTaskOwnerAction;
        window.completeTaskDirectAction = completeTaskDirectAction;
        window.openIdentityDetailByStudentId = openIdentityDetailByStudentId;
        window.resetQueuePageAndLoad = function () { queuePage = 1; loadStaffQueue(); };

        var cCancel = document.getElementById('cnmConfirmCommitCancel');
        var cOk = document.getElementById('cnmConfirmCommitOk');
        var cModal = document.getElementById('cnmConfirmCommitModal');
        if (cCancel) cCancel.addEventListener('click', closeIdentityConfirm);
        if (cOk) {
            cOk.addEventListener('click', function () {
                var cb = pendingConfirmCallback;
                closeIdentityConfirm();
                if (typeof cb === 'function') cb();
            });
        }
        if (cModal) cModal.addEventListener('click', function (e) { if (e.target === cModal) closeIdentityConfirm(); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                if (cModal && cModal.style.display === 'flex') closeIdentityConfirm();
                var dModal = document.getElementById('identityDetailModal');
                if (dModal && dModal.style.display === 'block') closeIdentityDetail();
            }
        });
        var hideTestToggle = document.getElementById('batchesHideTestToggle');
        if (hideTestToggle) hideTestToggle.addEventListener('change', function () { hideTestToggle.dataset.userTouched = '1'; });
        searchIdentities();
    }

    /* ----------------------------------------------------------------------
       7. RECONNECT 7-Tab Authoring Pipeline
       ---------------------------------------------------------------------- */
    function initAuthoringPipeline() {
        var bootEl = document.getElementById('cnm-authoring-bootstrap');
        if (!bootEl) {
            return;
        }
        window.wpApiSettings = window.wpApiSettings || {};
        window.wpApiSettings.root = bootEl.getAttribute('data-rest-root') || window.wpApiSettings.root || '/wp-json/';
        window.wpApiSettings.nonce = bootEl.getAttribute('data-rest-nonce') || window.wpApiSettings.nonce || '';
        window.currentLessonId = parseInt(bootEl.getAttribute('data-current-lesson-id') || '0', 10) || 0;

        var root = window.wpApiSettings.root + 'cnm-dashboard/v1/admin/reconnect-authoring';
        var headers = { 'Content-Type': 'application/json', 'X-WP-Nonce': window.wpApiSettings.nonce };

        function formatDuration(sec) {
            var s = Math.max(0, parseInt(sec, 10) || 0);
            return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
        }
        function updateDurationReadout() {
            var el = document.getElementById('inputDuration');
            var out = document.getElementById('durationFormattedReadout');
            if (el && out) out.textContent = formatDuration(el.value);
        }

        var currentDraftActionId = 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
        function rotateActionId() { currentDraftActionId = 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9); }

        var currentLessonData = null;
        var formulaCardsList = [];
        var visualsList = [];
        var handbookSectionsList = [];
        var checkpointQuestionsList = [];
        var activeTabBeforePreview = 'core';

        var tabBtns = Array.prototype.slice.call(document.querySelectorAll('.cnm-auth-tab-btn'));
        function switchTab(tabName, focusFieldId) {
            document.querySelectorAll('.cnm-auth-tab-btn').forEach(function (b) {
                var isMatch = b.dataset.tab === tabName;
                b.classList.toggle('active', isMatch);
                b.setAttribute('aria-selected', isMatch ? 'true' : 'false');
            });
            document.querySelectorAll('.cnm-auth-tab-pane').forEach(function (p) { p.style.display = 'none'; });
            var targetPane = document.getElementById('tabPane-' + tabName);
            if (targetPane) targetPane.style.display = 'block';
            if (tabName === 'preview') renderLivePreview();
            if (focusFieldId) {
                setTimeout(function () {
                    var f = document.getElementById(focusFieldId);
                    if (f && typeof f.focus === 'function') f.focus();
                }, 60);
            }
        }

        tabBtns.forEach(function (btn, idx) {
            btn.addEventListener('click', function () {
                var targetTab = this.dataset.tab;
                if (targetTab !== 'preview') activeTabBeforePreview = targetTab;
                switchTab(targetTab);
            });
            btn.addEventListener('keydown', function (e) {
                var nextIdx = -1;
                if (e.key === 'ArrowRight') nextIdx = (idx + 1) % tabBtns.length;
                else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + tabBtns.length) % tabBtns.length;
                else if (e.key === 'Home') nextIdx = 0;
                else if (e.key === 'End') nextIdx = tabBtns.length - 1;
                if (nextIdx !== -1) {
                    e.preventDefault();
                    tabBtns[nextIdx].focus();
                    tabBtns[nextIdx].click();
                }
            });
        });

        document.querySelectorAll('.cnm-auth-jump-tab-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = this.getAttribute('data-jump-tab');
                if (target) switchTab(target);
            });
        });

        document.querySelectorAll('#validationGatesContainer .cnm-auth-gate-item[data-target-tab]').forEach(function (gateEl) {
            var triggerJump = function () {
                var tab = gateEl.getAttribute('data-target-tab');
                var focusId = gateEl.getAttribute('data-focus-id');
                if (tab) switchTab(tab, focusId);
            };
            gateEl.addEventListener('click', triggerJump);
            gateEl.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    triggerJump();
                }
            });
        });

        var btnTogglePreview = document.getElementById('btnTogglePreview');
        if (btnTogglePreview) {
            btnTogglePreview.addEventListener('click', function () {
                var isPreviewActive = document.querySelector('.cnm-auth-tab-btn[data-tab="preview"]').classList.contains('active');
                switchTab(isPreviewActive ? (activeTabBeforePreview || 'core') : 'preview');
            });
        }

        function showNotice(text, isError) {
            var bar = document.getElementById('authoringNotice');
            if (!bar) return;
            bar.textContent = text;
            bar.style.display = 'block';
            bar.classList.remove('cnm-auth-notice--error', 'cnm-auth-notice--success');
            bar.classList.add(isError ? 'cnm-auth-notice--error' : 'cnm-auth-notice--success');
            setTimeout(function () { bar.style.display = 'none'; }, 4500);
        }

        var btnAutoSlug = document.getElementById('btnAutoGenerateSlug');
        if (btnAutoSlug) {
            btnAutoSlug.addEventListener('click', function () {
                var t = (document.getElementById('inputLessonTitle').value || '').trim();
                if (!t) return;
                var sInput = document.getElementById('inputLessonSlug');
                sInput.value = t.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
                sInput.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        var btnQuickVideo = document.getElementById('btnQuickFillSampleVideo');
        if (btnQuickVideo) {
            btnQuickVideo.addEventListener('click', function () {
                var v = document.getElementById('inputVideoUrl');
                v.value = 'sample_lecture.mp4';
                v.dispatchEvent(new Event('input', { bubbles: true }));
                var d = document.getElementById('inputDuration');
                if (!d.value || parseInt(d.value, 10) <= 0) {
                    d.value = '720';
                    d.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
        }

        var btnQuickCaptions = document.getElementById('btnQuickFillSampleCaptions');
        if (btnQuickCaptions) {
            btnQuickCaptions.addEventListener('click', function () {
                var c = document.getElementById('inputCaptionsUrl');
                c.value = 'sample_captions.vtt';
                c.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }

        document.querySelectorAll('.cnm-duration-preset').forEach(function (chip) {
            chip.addEventListener('click', function () {
                var d = document.getElementById('inputDuration');
                d.value = this.getAttribute('data-seconds') || '720';
                d.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });

        var durInput = document.getElementById('inputDuration');
        if (durInput) durInput.addEventListener('input', updateDurationReadout);

        var btnFillPeeStarter = document.getElementById('btnFillPeeStarter');
        if (btnFillPeeStarter) {
            btnFillPeeStarter.addEventListener('click', function () {
                var p1 = document.getElementById('inputPeePrompt');
                var p2 = document.getElementById('inputPeeExpected');
                var p3 = document.getElementById('inputPeeExplanation');
                if (p1 && !p1.value.trim()) p1.value = 'If the applied net torque doubles while rotational inertia I remains constant, how does angular acceleration alpha change?';
                if (p2 && !p2.value.trim()) p2.value = 'Angular acceleration alpha doubles linearly in the direction of the net torque vector.';
                if (p3 && !p3.value.trim()) p3.value = 'By Newtons rotational second law tau_net = I * alpha, for a rigid body with fixed mass distribution I, alpha is directly proportional to tau_net.';
                saveDirtyDraft();
                updateTabBadges();
                showNotice('Starter PEE template populated. Click Save PEE Specification to persist.');
            });
        }

        var treeSearchInput = document.getElementById('treeSearchInput');
        var toggleShowTreeFixtures = document.getElementById('toggleShowTreeFixtures');
        function applyTreeFilters() {
            var q = (treeSearchInput ? treeSearchInput.value : '').trim().toLowerCase();
            var showFixtures = toggleShowTreeFixtures ? toggleShowTreeFixtures.checked : false;
            var visibleCourses = 0;

            document.querySelectorAll('#curriculumTreeContainer .cnm-auth-tree-course').forEach(function (courseEl) {
                var isFix = courseEl.getAttribute('data-is-fixture') === '1';
                var hasActiveLesson = !!courseEl.querySelector('.cnm-auth-tree-lesson-item[data-lesson-id="' + window.currentLessonId + '"]');
                if (isFix && !showFixtures && !hasActiveLesson && q === '') {
                    courseEl.classList.add('is-hidden-fixture');
                    return;
                }
                courseEl.classList.remove('is-hidden-fixture');
                if (q === '') {
                    courseEl.classList.remove('is-search-hidden');
                    courseEl.querySelectorAll('.cnm-auth-tree-section, .cnm-auth-tree-lesson-item').forEach(function (el) { el.classList.remove('is-search-hidden'); });
                    visibleCourses++;
                    return;
                }
                var ctEl = courseEl.querySelector('.cnm-auth-tree-course-title');
                var courseTitle = (ctEl ? ctEl.textContent : '').toLowerCase();
                var courseMatches = courseTitle.indexOf(q) !== -1;
                courseEl.querySelectorAll('.cnm-auth-tree-section').forEach(function (secEl) {
                    var stEl = secEl.querySelector('.cnm-auth-tree-section-title');
                    var secTitle = (stEl ? stEl.textContent : '').toLowerCase();
                    var secMatches = courseMatches || secTitle.indexOf(q) !== -1;
                    var anyLessonMatches = false;
                    secEl.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(function (lesEl) {
                        var lesText = (lesEl.textContent || '').toLowerCase();
                        var lesId = lesEl.getAttribute('data-lesson-id') || '';
                        var match = secMatches || lesText.indexOf(q) !== -1 || ('#' + lesId) === q || lesId === q;
                        lesEl.classList.toggle('is-search-hidden', !match);
                        if (match) anyLessonMatches = true;
                    });
                    secEl.classList.toggle('is-search-hidden', !secMatches && !anyLessonMatches);
                    if (secMatches || anyLessonMatches) courseMatches = true;
                });
                courseEl.classList.toggle('is-search-hidden', !courseMatches);
                if (courseMatches) visibleCourses++;
            });

            var secSelect = document.getElementById('newLessonSectionSelect');
            if (secSelect) {
                secSelect.querySelectorAll('optgroup').forEach(function (og) {
                    var isFixOg = og.getAttribute('data-is-fixture') === '1';
                    og.disabled = (isFixOg && !showFixtures);
                    og.style.display = (isFixOg && !showFixtures) ? 'none' : '';
                });
            }
            var summaryEl = document.getElementById('treeVisibleSummary');
            if (summaryEl) summaryEl.textContent = visibleCourses + ((showFixtures || q !== '') ? ' matching courses' : ' real courses');
        }
        if (treeSearchInput) treeSearchInput.addEventListener('input', applyTreeFilters);
        if (toggleShowTreeFixtures) toggleShowTreeFixtures.addEventListener('change', applyTreeFilters);
        applyTreeFilters();

        function updateTabBadges() {
            var hasSub = !!(document.getElementById('selectSubTopic') && document.getElementById('selectSubTopic').value);
            var hasPrac = !!(document.getElementById('selectLinkedPractice') && document.getElementById('selectLinkedPractice').value);
            var bCore = document.getElementById('tabBadge-core');
            if (bCore) {
                var cCount = (hasSub ? 1 : 0) + (hasPrac ? 1 : 0);
                bCore.textContent = cCount + '/2';
                bCore.className = 'cnm-auth-tab-badge ' + (cCount === 2 ? 'is-ok' : 'is-warn');
            }
            var durEl = document.getElementById('inputDuration');
            var hasVid = !!(document.getElementById('inputVideoUrl') && document.getElementById('inputVideoUrl').value.trim()) && (parseInt(durEl ? durEl.value : '0', 10) > 0);
            var hasCap = !!(document.getElementById('inputCaptionsUrl') && document.getElementById('inputCaptionsUrl').value.trim());
            var bVid = document.getElementById('tabBadge-video');
            if (bVid) {
                var vCount = (hasVid ? 1 : 0) + (hasCap ? 1 : 0);
                bVid.textContent = vCount + '/2';
                bVid.className = 'cnm-auth-tab-badge ' + (vCount === 2 ? 'is-ok' : 'is-warn');
            }
            var bVis = document.getElementById('tabBadge-visuals');
            if (bVis) {
                var vfTotal = visualsList.length + formulaCardsList.length;
                bVis.textContent = String(vfTotal);
                bVis.className = 'cnm-auth-tab-badge ' + (vfTotal > 0 ? 'is-ok' : 'is-warn');
            }
            var bHb = document.getElementById('tabBadge-handbook');
            if (bHb) {
                bHb.textContent = String(handbookSectionsList.length);
                bHb.className = 'cnm-auth-tab-badge ' + (handbookSectionsList.length > 0 ? 'is-ok' : '');
            }
            var bPee = document.getElementById('tabBadge-pee');
            if (bPee) {
                var hasPee = !!(document.getElementById('inputPeePrompt') && document.getElementById('inputPeePrompt').value.trim());
                bPee.textContent = hasPee ? 'Set' : 'Opt';
                bPee.className = 'cnm-auth-tab-badge ' + (hasPee ? 'is-ok' : '');
            }
            var bChk = document.getElementById('tabBadge-checkpoint');
            if (bChk) {
                bChk.textContent = checkpointQuestionsList.length + ' Q';
                bChk.className = 'cnm-auth-tab-badge ' + (checkpointQuestionsList.length > 0 ? 'is-ok' : 'is-warn');
            }
        }

        function getStorageKey() { return 'cnm_reconnect_draft_' + window.currentLessonId; }

        function saveDirtyDraft() {
            if (!window.currentLessonId) return;
            rotateActionId();
            updateTabBadges();
            try {
                var draft = {
                    lessonId: window.currentLessonId,
                    savedAt: new Date().toLocaleTimeString(),
                    timestamp: Date.now(),
                    pendingActionId: currentDraftActionId,
                    title: document.getElementById('inputLessonTitle') ? document.getElementById('inputLessonTitle').value : '',
                    slug: document.getElementById('inputLessonSlug') ? document.getElementById('inputLessonSlug').value : '',
                    content: document.getElementById('inputLessonContent') ? document.getElementById('inputLessonContent').value : '',
                    sub_topic_id: document.getElementById('selectSubTopic') ? document.getElementById('selectSubTopic').value : '',
                    linked_practice_lesson_id: document.getElementById('selectLinkedPractice') ? document.getElementById('selectLinkedPractice').value : '',
                    video_url: document.getElementById('inputVideoUrl') ? document.getElementById('inputVideoUrl').value : '',
                    duration: document.getElementById('inputDuration') ? document.getElementById('inputDuration').value : '',
                    captions_url: document.getElementById('inputCaptionsUrl') ? document.getElementById('inputCaptionsUrl').value : '',
                    pee_prompt: document.getElementById('inputPeePrompt') ? document.getElementById('inputPeePrompt').value : '',
                    pee_expected: document.getElementById('inputPeeExpected') ? document.getElementById('inputPeeExpected').value : '',
                    pee_explanation: document.getElementById('inputPeeExplanation') ? document.getElementById('inputPeeExplanation').value : '',
                    formula_cards: formulaCardsList,
                    visuals: visualsList,
                    handbook_title: document.getElementById('inputHandbookTitle') ? document.getElementById('inputHandbookTitle').value : '',
                    handbook_sections: handbookSectionsList,
                    checkpoint_questions: checkpointQuestionsList,
                    allow_bookmarks: document.getElementById('inputAllowBookmarks') ? !!document.getElementById('inputAllowBookmarks').checked : true,
                    allow_doubts: document.getElementById('inputAllowDoubts') ? !!document.getElementById('inputAllowDoubts').checked : true,
                    chapter_sequence: document.getElementById('inputChapterSequence') ? (parseInt(document.getElementById('inputChapterSequence').value, 10) || 1) : 1
                };
                localStorage.setItem(getStorageKey(), JSON.stringify(draft));
            } catch (e) {}
        }

        function clearDirtyDraft() {
            if (!window.currentLessonId) return;
            try {
                localStorage.removeItem(getStorageKey());
                rotateActionId();
                var banner = document.getElementById('dirtyDraftRecoveryBanner');
                if (banner) banner.style.display = 'none';
            } catch (e) {}
        }

        function checkDirtyDraftRecovery() {
            if (!window.currentLessonId) return;
            try {
                var raw = localStorage.getItem(getStorageKey());
                if (!raw) return;
                var draft = JSON.parse(raw);
                if (draft && draft.lessonId === window.currentLessonId) {
                    var banner = document.getElementById('dirtyDraftRecoveryBanner');
                    var ts = document.getElementById('draftSavedTimestamp');
                    if (banner && ts) {
                        ts.textContent = draft.savedAt || 'earlier';
                        banner.style.display = 'flex';
                    }
                    if (draft.pendingActionId) currentDraftActionId = draft.pendingActionId;
                }
            } catch (e) {}
        }

        ['inputLessonTitle', 'inputLessonSlug', 'inputLessonContent', 'selectSubTopic', 'selectLinkedPractice',
         'inputAllowBookmarks', 'inputAllowDoubts', 'inputChapterSequence',
         'inputVideoUrl', 'inputDuration', 'inputCaptionsUrl', 'inputHandbookTitle',
         'inputPeePrompt', 'inputPeeExpected', 'inputPeeExplanation'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) {
                el.addEventListener('input', saveDirtyDraft);
                el.addEventListener('change', saveDirtyDraft);
            }
        });

        var btnRestoreDraft = document.getElementById('btnRestoreDraft');
        if (btnRestoreDraft) {
            btnRestoreDraft.addEventListener('click', function () {
                try {
                    var raw = localStorage.getItem(getStorageKey());
                    if (!raw) return;
                    var d = JSON.parse(raw);
                    if (d.title !== undefined) document.getElementById('inputLessonTitle').value = d.title;
                    if (d.slug !== undefined) document.getElementById('inputLessonSlug').value = d.slug;
                    if (d.content !== undefined) document.getElementById('inputLessonContent').value = d.content;
                    if (d.sub_topic_id !== undefined) document.getElementById('selectSubTopic').value = d.sub_topic_id;
                    if (d.linked_practice_lesson_id !== undefined) document.getElementById('selectLinkedPractice').value = d.linked_practice_lesson_id;
                    if (d.allow_bookmarks !== undefined && document.getElementById('inputAllowBookmarks')) document.getElementById('inputAllowBookmarks').checked = !!d.allow_bookmarks;
                    if (d.allow_doubts !== undefined && document.getElementById('inputAllowDoubts')) document.getElementById('inputAllowDoubts').checked = !!d.allow_doubts;
                    if (d.chapter_sequence !== undefined && document.getElementById('inputChapterSequence')) document.getElementById('inputChapterSequence').value = d.chapter_sequence;
                    if (d.video_url !== undefined) document.getElementById('inputVideoUrl').value = d.video_url;
                    if (d.duration !== undefined) document.getElementById('inputDuration').value = d.duration;
                    if (d.captions_url !== undefined) document.getElementById('inputCaptionsUrl').value = d.captions_url;
                    if (d.pee_prompt !== undefined) document.getElementById('inputPeePrompt').value = d.pee_prompt;
                    if (d.pee_expected !== undefined) document.getElementById('inputPeeExpected').value = d.pee_expected;
                    if (d.pee_explanation !== undefined) document.getElementById('inputPeeExplanation').value = d.pee_explanation;
                    if (d.handbook_title !== undefined && document.getElementById('inputHandbookTitle')) document.getElementById('inputHandbookTitle').value = d.handbook_title;
                    if (Array.isArray(d.formula_cards)) { formulaCardsList = d.formula_cards; renderFormulaCards(); }
                    if (Array.isArray(d.visuals)) { visualsList = d.visuals; renderVisualsList(); }
                    if (Array.isArray(d.handbook_sections)) { handbookSectionsList = d.handbook_sections; renderHandbookSections(); }
                    if (Array.isArray(d.checkpoint_questions)) { checkpointQuestionsList = d.checkpoint_questions; renderCheckpointQuestions(); }
                    updateDurationReadout();
                    updateTabBadges();
                    document.getElementById('dirtyDraftRecoveryBanner').style.display = 'none';
                    showNotice('Local draft restored into form controls.');
                } catch (e) {
                    showNotice('Failed to restore local draft', true);
                }
            });
        }

        var btnDiscardDraft = document.getElementById('btnDiscardDraft');
        if (btnDiscardDraft) {
            btnDiscardDraft.addEventListener('click', function () {
                clearDirtyDraft();
                if (currentLessonData) populateLessonFields(currentLessonData);
                showNotice('Local draft discarded.');
            });
        }

        var btnNewLessonModal = document.getElementById('btnNewLessonModal');
        var newLessonPanel = document.getElementById('newLessonPanel');
        var btnCancelNewLesson = document.getElementById('btnCancelNewLesson');
        var btnSubmitNewLesson = document.getElementById('btnSubmitNewLesson');
        if (btnNewLessonModal && newLessonPanel) btnNewLessonModal.addEventListener('click', function () { newLessonPanel.style.display = newLessonPanel.style.display === 'none' ? 'block' : 'none'; });
        if (btnCancelNewLesson && newLessonPanel) btnCancelNewLesson.addEventListener('click', function () { newLessonPanel.style.display = 'none'; });
        if (btnSubmitNewLesson) {
            btnSubmitNewLesson.addEventListener('click', async function () {
                var sectionId = document.getElementById('newLessonSectionSelect').value;
                var title = document.getElementById('newLessonTitleInput').value.trim();
                if (!sectionId || !title) { showNotice('Section and title are required.', true); return; }
                try {
                    var actionId = currentDraftActionId;
                    var res = await fetch(root + '/lessons', {
                        method: 'POST',
                        headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                        body: JSON.stringify({ action_id: actionId, section_id: parseInt(sectionId, 10), title: title })
                    });
                    var data = await res.json();
                    if (data.success && data.lesson_id) {
                        newLessonPanel.style.display = 'none';
                        document.getElementById('newLessonTitleInput').value = '';
                        rotateActionId();
                        showNotice('Lesson created! Loading...');
                        window.location.hash = '#lesson-' + data.lesson_id;
                        window.currentLessonId = data.lesson_id;
                        await reloadTree();
                        loadLesson(data.lesson_id);
                    } else {
                        showNotice(data.error || 'Failed to create lesson', true);
                    }
                } catch (e) {
                    showNotice('Network error creating lesson', true);
                }
            });
        }

        function attachTreeListeners() {
            document.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(function (link) {
                link.addEventListener('click', function (e) {
                    e.preventDefault();
                    var lessonId = parseInt(this.dataset.lessonId, 10);
                    if (lessonId > 0 && lessonId !== window.currentLessonId) {
                        document.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(function (el) { el.classList.remove('active'); });
                        this.classList.add('active');
                        window.currentLessonId = lessonId;
                        window.location.hash = '#lesson-' + lessonId;
                        loadLesson(lessonId);
                    }
                });
            });

            document.querySelectorAll('.cnm-auth-upload-chapter-btn').forEach(function (btn) {
                btn.addEventListener('click', async function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var sectionId = parseInt(this.getAttribute('data-section-id'), 10) || 0;
                    var sectionOrder = parseInt(this.getAttribute('data-section-order'), 10) || 1;
                    var sectionTitle = (this.getAttribute('data-section-title') || 'Chapter Lesson').trim();
                    var primaryLessonId = parseInt(this.getAttribute('data-primary-lesson-id'), 10) || 0;
                    var seqInput = document.getElementById('inputChapterSequence');
                    if (seqInput) seqInput.value = String(sectionOrder);

                    if (primaryLessonId > 0) {
                        var targetLink = document.querySelector('.cnm-auth-tree-lesson-item[data-lesson-id="' + primaryLessonId + '"]');
                        document.querySelectorAll('.cnm-auth-tree-lesson-item').forEach(function (el) { el.classList.remove('active'); });
                        if (targetLink) targetLink.classList.add('active');
                        window.currentLessonId = primaryLessonId;
                        window.location.hash = '#lesson-' + primaryLessonId;
                        await loadLesson(primaryLessonId);
                        showNotice('Selected chapter ' + String(sectionOrder).padStart(2, '0') + ' (' + sectionTitle + ') for direct content upload.');
                        return;
                    }
                    if (sectionId <= 0) return;
                    var origText = this.textContent;
                    this.disabled = true;
                    this.textContent = 'Opening...';
                    try {
                        var actionId = 'act_chap_slot_' + sectionId + '_' + Date.now();
                        var res = await fetch(root + '/lessons', {
                            method: 'POST',
                            headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                            body: JSON.stringify({ action_id: actionId, section_id: sectionId, title: sectionTitle, sort_order: 1 })
                        });
                        var data = await res.json();
                        this.disabled = false;
                        this.textContent = origText;
                        if (data.success && data.lesson_id) {
                            rotateActionId();
                            window.currentLessonId = data.lesson_id;
                            window.location.hash = '#lesson-' + data.lesson_id;
                            await reloadTree();
                            await loadLesson(data.lesson_id);
                            showNotice('Initialized chapter ' + String(sectionOrder).padStart(2, '0') + ' (' + sectionTitle + ') slot.');
                        } else {
                            showNotice(data.error || 'Could not initialize chapter slot', true);
                        }
                    } catch (err) {
                        this.disabled = false;
                        this.textContent = origText;
                        showNotice('Network error initializing chapter slot', true);
                    }
                });
            });
        }
        attachTreeListeners();

        function renderCurriculumTree(tree) {
            var container = document.getElementById('curriculumTreeContainer');
            if (!container) return;
            if (!tree.length) {
                container.innerHTML = '<p class="cnm-u-color-muted cnm-fs-md">No RECONNECT courses authored yet.</p>';
                return;
            }
            container.innerHTML = tree.map(function (c) {
                var isFix = !!c.is_fixture_like;
                return '<div class="cnm-auth-tree-course ' + (isFix ? 'is-fixture-course' : 'is-real-course') + '" data-course-id="' + c.id + '" data-is-fixture="' + (isFix ? '1' : '0') + '">' +
                    '<div class="cnm-auth-tree-course-title">' + escHtml(c.title) + '</div>' +
                    (c.sections || []).map(function (s, sIdx) {
                        var rawOrder = (s.sort_order && parseInt(s.sort_order, 10) > 0) ? parseInt(s.sort_order, 10) : (sIdx + 1);
                        var seqBadge = String(rawOrder).padStart(2, '0');
                        var rawTitle = String(s.title || 'Chapter');
                        var cleanTitle = rawTitle.replace(/^\s*\d+[\s.\-:]+/, '') || rawTitle;
                        var firstLessonId = (s.lessons && s.lessons.length > 0 && s.lessons[0].id) ? s.lessons[0].id : 0;
                        return '<div class="cnm-auth-tree-section" data-section-id="' + s.id + '" data-section-order="' + rawOrder + '" data-section-title="' + escHtml(cleanTitle) + '" data-primary-lesson-id="' + firstLessonId + '">' +
                            '<div class="cnm-auth-tree-section-header">' +
                                '<div class="cnm-auth-tree-section-title"><span class="cnm-auth-chapter-seq-badge">' + escHtml(seqBadge) + '</span><span class="cnm-auth-chapter-title-text">' + escHtml(cleanTitle) + '</span></div>' +
                                '<button type="button" class="cnm-auth-upload-chapter-btn" data-section-id="' + s.id + '" data-section-order="' + rawOrder + '" data-section-title="' + escHtml(cleanTitle) + '" data-primary-lesson-id="' + firstLessonId + '" aria-label="Upload content to chapter ' + escHtml(seqBadge + ' ' + cleanTitle) + '">Upload to Chapter</button>' +
                            '</div>' +
                            (s.lessons || []).map(function (l) {
                                var gp = l.gates_passed !== undefined ? l.gates_passed : 0;
                                var gt = l.gates_total !== undefined ? l.gates_total : 6;
                                return '<a href="#lesson-' + l.id + '" class="cnm-auth-tree-lesson-item ' + (l.id === window.currentLessonId ? 'active' : '') + '" data-lesson-id="' + l.id + '" data-section-id="' + s.id + '" data-section-order="' + rawOrder + '" data-course-title="' + escHtml(c.title) + '" data-section-title="' + escHtml(s.title) + '">' +
                                    '<span class="cnm-auth-lesson-name">' + escHtml(l.title) + '</span>' +
                                    '<span class="cnm-auth-tree-lesson-badges"><span class="cnm-auth-tree-gates-mini ' + (gp === gt ? 'is-ready' : '') + '">' + gp + '/' + gt + '</span>' +
                                    '<span class="cnm-authoring-badge ' + (l.status === 'published' ? 'badge-published' : 'badge-draft') + ' cnm-u-text-10 cnm-pad-badge">' + escHtml(String(l.status || 'draft').toUpperCase()) + '</span></span></a>';
                            }).join('') +
                        '</div>';
                    }).join('') +
                '</div>';
            }).join('');
            attachTreeListeners();
            applyTreeFilters();
        }

        async function reloadTree() {
            try {
                var res = await fetch(root + '/lessons', { headers: headers });
                var data = await res.json();
                if (data.success && Array.isArray(data.tree)) renderCurriculumTree(data.tree);
            } catch (e) {}
        }

        async function loadPracticeCandidates(subTopicId) {
            var url = subTopicId ? (root + '/practice-candidates?sub_topic_id=' + subTopicId) : (root + '/practice-candidates');
            try {
                var res = await fetch(url, { headers: headers });
                var data = await res.json();
                var sel = document.getElementById('selectLinkedPractice');
                sel.innerHTML = '<option value="">-- None (Required for Publishing) --</option>';
                if (data.success && Array.isArray(data.candidates)) {
                    data.candidates.forEach(function (c) {
                        var opt = document.createElement('option');
                        opt.value = c.id;
                        opt.textContent = c.title + ' (' + (c.course_title || 'REINFORCE') + ') [' + c.status + ']';
                        if (currentLessonData && currentLessonData.linked_practice_lesson_id == c.id) opt.selected = true;
                        sel.appendChild(opt);
                    });
                }
            } catch (e) {}
        }

        function updateValidationUI(val) {
            if (!val || !val.gates) return;
            var gates = val.gates;
            var updateGate = function (descId, gate, tabLabel) {
                var desc = document.getElementById(descId);
                if (!desc) return;
                var row = desc.closest('.cnm-auth-gate-item');
                var icon = row ? row.querySelector('.cnm-auth-gate-icon') : desc.parentElement.previousElementSibling;
                var jump = row ? row.querySelector('.cnm-auth-gate-jump') : null;
                var passed = !!(gate && gate.passed);
                if (row) row.classList.toggle('is-passed', passed);
                if (icon) {
                    icon.className = 'cnm-auth-gate-icon ' + (passed ? 'passed' : 'failed');
                    icon.innerHTML = passed ? '&#10004;' : '&#10006;';
                }
                if (jump) jump.innerHTML = passed ? '&#10003; Ready' : ('Fix in ' + tabLabel + ' &rarr;');
                desc.textContent = gate ? gate.detail : 'Gate pending';
            };
            if (gates.video) updateGate('gateDescVideo', gates.video, 'Tab 2');
            if (gates.captions_outline) updateGate('gateDescCaptions', gates.captions_outline, 'Tab 2');
            if (gates.concept_support) updateGate('gateDescVisuals', gates.concept_support, 'Tab 3');
            if (gates.checkpoint) updateGate('gateDescCheckpoint', gates.checkpoint, 'Tab 6');
            if (gates.subtopic) updateGate('gateDescSubtopic', gates.subtopic, 'Tab 1');
            if (gates.linked_practice) updateGate('gateDescPractice', gates.linked_practice, 'Tab 1');

            var passedCount = Object.values(gates).filter(function (g) { return g.passed; }).length;
            document.getElementById('gatePassCountBadge').textContent = passedCount + '/6';
            var ctxPill = document.getElementById('ctxGatesSummaryPill');
            if (ctxPill) {
                ctxPill.textContent = 'Gates: ' + passedCount + '/6 Ready';
                ctxPill.classList.toggle('is-ready', passedCount === 6);
            }
            var activeTreeLink = document.querySelector('.cnm-auth-tree-lesson-item[data-lesson-id="' + window.currentLessonId + '"] .cnm-auth-tree-gates-mini');
            if (activeTreeLink) {
                activeTreeLink.textContent = passedCount + '/6';
                activeTreeLink.classList.toggle('is-ready', passedCount === 6);
            }
            var errBox = document.getElementById('validationErrorsList');
            if (val.errors && val.errors.length > 0) {
                errBox.innerHTML = val.errors.map(function (e) { return '<div>&bull; ' + escHtml(e) + '</div>'; }).join('');
                errBox.style.display = 'block';
            } else {
                errBox.style.display = 'none';
            }
        }

        function renderFormulaCards() {
            var container = document.getElementById('formulasListContainer');
            if (!formulaCardsList.length) {
                container.innerHTML = '<p class="cnm-u-color-muted cnm-fs-md">No formula cards defined yet.</p>';
                return;
            }
            container.innerHTML = formulaCardsList.map(function (fc, i) {
                return '<div class="cnm-auth-item-card" data-idx="' + i + '">' +
                    '<div class="cnm-auth-item-card-header"><input type="text" class="cnm-auth-input fc-title-input cnm-u-minh-44 cnm-w-2-3 cnm-fs-md cnm-u-font-semi" data-idx="' + i + '" value="' + escHtml(fc.title || ('Formula ' + (i + 1))) + '" aria-label="Formula Title">' +
                    '<span class="cnm-fs-xs cnm-u-color-muted">ID: ' + escHtml(fc.id || ('fc_' + (i + 1))) + '</span>' +
                    '<button type="button" class="cnm-btn-secondary btn-del-fc cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" data-idx="' + i + '">Remove</button></div>' +
                    '<div class="cnm-auth-grid-2col cnm-u-mb-2"><div class="cnm-auth-form-group cnm-u-mb-1"><label class="cnm-auth-label cnm-fs-xs">Formula LaTeX / Equation *</label><input type="text" class="cnm-auth-input fc-formula-input cnm-font-mono cnm-u-text-gold cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(fc.formula || '') + '"></div>' +
                    '<div class="cnm-auth-form-group cnm-u-mb-1"><label class="cnm-auth-label cnm-fs-xs">SI Units / Dimensions</label><input type="text" class="cnm-auth-input fc-units-input cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(fc.units || '') + '" placeholder="e.g. m or N·m"></div></div>' +
                    '<div class="cnm-auth-grid-2col"><div class="cnm-auth-form-group cnm-mb-2"><label class="cnm-auth-label cnm-fs-xs">Validity Conditions * (Required for Gate 3)</label><input type="text" class="cnm-auth-input fc-cond-input cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(fc.conditions || '') + '" placeholder="e.g. Uniform g, flat ground"></div>' +
                    '<div class="cnm-auth-form-group cnm-mb-2"><label class="cnm-auth-label cnm-fs-xs">Caveats / Don\'t Use When</label><input type="text" class="cnm-auth-input fc-caveat-input cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(fc.caveats || '') + '" placeholder="e.g. Non-zero air drag"></div></div>' +
                '</div>';
            }).join('');
            [['.fc-title-input', 'title'], ['.fc-formula-input', 'formula'], ['.fc-units-input', 'units'], ['.fc-cond-input', 'conditions'], ['.fc-caveat-input', 'caveats']].forEach(function (pair) {
                container.querySelectorAll(pair[0]).forEach(function (inp) {
                    inp.addEventListener('input', function () { formulaCardsList[parseInt(this.dataset.idx, 10)][pair[1]] = this.value; saveDirtyDraft(); });
                });
            });
            container.querySelectorAll('.btn-del-fc').forEach(function (btn) {
                btn.addEventListener('click', function () { formulaCardsList.splice(parseInt(this.dataset.idx, 10), 1); renderFormulaCards(); saveDirtyDraft(); });
            });
        }

        function renderVisualsList() {
            var container = document.getElementById('visualsListContainer');
            if (!visualsList.length) {
                container.innerHTML = '<p class="cnm-u-color-muted cnm-fs-md">No concept visuals attached yet.</p>';
                return;
            }
            container.innerHTML = visualsList.map(function (v, i) {
                return '<div class="cnm-auth-item-card" data-idx="' + i + '">' +
                    '<div class="cnm-auth-item-card-header"><input type="text" class="cnm-auth-input vis-title-input cnm-u-minh-44 cnm-w-2-3 cnm-fs-md cnm-u-font-semi" data-idx="' + i + '" value="' + escHtml(v.title || 'Concept Visual') + '" aria-label="Visual Title">' +
                    '<span class="cnm-fs-xs cnm-u-color-muted">ID: ' + escHtml(v.id) + '</span>' +
                    '<button type="button" class="cnm-btn-secondary btn-del-vis cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" data-id="' + escHtml(v.id) + '">Delete</button></div>' +
                    '<div class="cnm-auth-form-group cnm-u-mb-2"><label class="cnm-auth-label cnm-fs-xs">Image / SVG URL</label><input type="text" class="cnm-auth-input vis-url-input cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(v.url || '') + '"></div>' +
                    '<div class="cnm-auth-form-group cnm-u-mb-1"><label class="cnm-auth-label cnm-fs-xs">Caption / Concept Breakdown</label><input type="text" class="cnm-auth-input vis-caption-input cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(v.caption || '') + '"></div></div>';
            }).join('');
            [['.vis-title-input', 'title'], ['.vis-url-input', 'url'], ['.vis-caption-input', 'caption']].forEach(function (pair) {
                container.querySelectorAll(pair[0]).forEach(function (inp) {
                    inp.addEventListener('input', function () { visualsList[parseInt(this.dataset.idx, 10)][pair[1]] = this.value; saveDirtyDraft(); });
                });
            });
            container.querySelectorAll('.btn-del-vis').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    var actionId = currentDraftActionId;
                    var res = await fetch(root + '/lessons/' + window.currentLessonId + '/visuals/' + encodeURIComponent(this.dataset.id), {
                        method: 'DELETE',
                        headers: Object.assign({}, headers, { 'X-Action-ID': actionId })
                    });
                    if (res.ok) { clearDirtyDraft(); showNotice('Visual deleted'); loadLesson(window.currentLessonId); }
                });
            });
        }

        function renderHandbookSections() {
            var container = document.getElementById('handbookSectionsContainer');
            if (!container) return;
            if (!handbookSectionsList.length) {
                container.innerHTML = '<p class="cnm-u-color-muted cnm-fs-md">No handbook sections authored yet.</p>';
                return;
            }
            container.innerHTML = handbookSectionsList.map(function (sec, i) {
                return '<div class="cnm-auth-item-card" data-idx="' + i + '">' +
                    '<div class="cnm-auth-item-card-header"><input type="text" class="cnm-auth-input hb-title-input cnm-u-minh-44 cnm-w-2-3 cnm-fs-md cnm-u-font-semi" data-idx="' + i + '" value="' + escHtml(sec.title || ('Section ' + (i + 1))) + '" aria-label="Handbook Section Title">' +
                    '<span class="cnm-fs-xs cnm-u-color-muted">ID: ' + escHtml(sec.id || ('hsec_' + (i + 1))) + '</span>' +
                    '<button type="button" class="cnm-btn-secondary btn-del-hb cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" data-idx="' + i + '">Remove</button></div>' +
                    '<div class="cnm-auth-form-group cnm-u-mb-1"><label class="cnm-auth-label cnm-fs-xs">Section Content</label><textarea class="cnm-auth-textarea hb-content-input cnm-min-h-input" data-idx="' + i + '">' + escHtml(sec.content || '') + '</textarea></div></div>';
            }).join('');
            container.querySelectorAll('.hb-title-input').forEach(function (inp) {
                inp.addEventListener('input', function () { handbookSectionsList[parseInt(this.dataset.idx, 10)].title = this.value; saveDirtyDraft(); });
            });
            container.querySelectorAll('.hb-content-input').forEach(function (inp) {
                inp.addEventListener('input', function () { handbookSectionsList[parseInt(this.dataset.idx, 10)].content = this.value; saveDirtyDraft(); });
            });
            container.querySelectorAll('.btn-del-hb').forEach(function (btn) {
                btn.addEventListener('click', function () { handbookSectionsList.splice(parseInt(this.dataset.idx, 10), 1); renderHandbookSections(); saveDirtyDraft(); });
            });
        }

        function renderCheckpointQuestions() {
            var container = document.getElementById('checkpointQuestionsContainer');
            if (!checkpointQuestionsList.length) {
                container.innerHTML = '<p class="cnm-u-color-muted cnm-fs-md">No concept check questions authored yet.</p>';
                return;
            }
            container.innerHTML = checkpointQuestionsList.map(function (q, i) {
                var choices = (Array.isArray(q.choices) && q.choices.length > 0) ? q.choices : [{ id: 'c1', text: '0 m/s' }, { id: 'c2', text: 'Initial speed v' }, { id: 'c3', text: 'g m/s' }];
                q.choices = choices;
                var corrId = q.correct_choice_id || choices[0].id || 'c1';
                return '<div class="cnm-auth-item-card" data-idx="' + i + '">' +
                    '<div class="cnm-auth-item-card-header"><input type="text" class="cnm-auth-input chk-prompt-input cnm-u-minh-44 cnm-w-2-3 cnm-fs-md cnm-u-font-semi" data-idx="' + i + '" value="' + escHtml(q.question_text || ('Question ' + (i + 1))) + '" aria-label="Question Prompt">' +
                    '<span class="cnm-fs-xs cnm-u-color-muted">ID: ' + escHtml(String(q.id || 'new')) + '</span>' +
                    '<button type="button" class="cnm-btn-secondary btn-del-chk cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" data-idx="' + i + '">Remove</button></div>' +
                    '<div class="cnm-auth-mcq-choices-grid">' + choices.map(function (ch, cIdx) {
                        return '<div class="cnm-auth-mcq-choice-row"><span class="cnm-auth-mcq-choice-tag">' + escHtml(ch.id || ('c' + (cIdx + 1))) + '</span><input type="text" class="cnm-auth-input chk-choice-text-input cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-sm" data-qidx="' + i + '" data-cidx="' + cIdx + '" value="' + escHtml(ch.text || '') + '" aria-label="Choice ' + escHtml(ch.id) + '"></div>';
                    }).join('') + '</div>' +
                    '<div class="cnm-auth-grid-2col cnm-u-mt-2"><div class="cnm-auth-form-group cnm-mb-2"><label class="cnm-auth-label cnm-fs-xs">Correct Choice *</label><select class="cnm-auth-select chk-correct-select cnm-u-minh-44" data-idx="' + i + '" aria-label="Correct Choice">' +
                    choices.map(function (ch) { return '<option value="' + escHtml(ch.id) + '" ' + (ch.id === corrId ? 'selected' : '') + '>' + escHtml(ch.id) + ' &mdash; ' + escHtml(ch.text || '') + '</option>'; }).join('') +
                    '</select></div><div class="cnm-auth-form-group cnm-mb-2"><label class="cnm-auth-label cnm-fs-xs">First-Principles Explanation *</label><input type="text" class="cnm-auth-input chk-expl-input cnm-u-minh-44" data-idx="' + i + '" value="' + escHtml(q.explanation || '') + '"></div></div></div>';
            }).join('');
            container.querySelectorAll('.chk-prompt-input').forEach(function (inp) { inp.addEventListener('input', function () { checkpointQuestionsList[parseInt(this.dataset.idx, 10)].question_text = this.value; saveDirtyDraft(); }); });
            container.querySelectorAll('.chk-choice-text-input').forEach(function (inp) {
                inp.addEventListener('input', function () {
                    var qi = parseInt(this.getAttribute('data-qidx'), 10);
                    var ci = parseInt(this.getAttribute('data-cidx'), 10);
                    if (checkpointQuestionsList[qi] && checkpointQuestionsList[qi].choices[ci]) {
                        checkpointQuestionsList[qi].choices[ci].text = this.value;
                        saveDirtyDraft();
                    }
                });
            });
            container.querySelectorAll('.chk-correct-select').forEach(function (sel) { sel.addEventListener('change', function () { checkpointQuestionsList[parseInt(this.dataset.idx, 10)].correct_choice_id = this.value; saveDirtyDraft(); }); });
            container.querySelectorAll('.chk-expl-input').forEach(function (inp) { inp.addEventListener('input', function () { checkpointQuestionsList[parseInt(this.dataset.idx, 10)].explanation = this.value; saveDirtyDraft(); }); });
            container.querySelectorAll('.btn-del-chk').forEach(function (btn) { btn.addEventListener('click', function () { checkpointQuestionsList.splice(parseInt(this.dataset.idx, 10), 1); renderCheckpointQuestions(); saveDirtyDraft(); }); });
        }

        function populateLessonFields(l) {
            document.getElementById('inputLessonTitle').value = l.title || '';
            document.getElementById('inputLessonSlug').value = l.slug || '';
            document.getElementById('inputLessonContent').value = l.content || '';
            document.getElementById('selectSubTopic').value = l.sub_topic_id || '';
            document.getElementById('inputVideoUrl').value = l.video_url || '';
            document.getElementById('inputDuration').value = l.video_duration_seconds || '';
            document.getElementById('inputCaptionsUrl').value = l.captions_url || '';
            updateDurationReadout();

            var bmToggle = document.getElementById('inputAllowBookmarks');
            if (bmToggle) bmToggle.checked = (l.allow_bookmarks !== undefined) ? Boolean(l.allow_bookmarks) : true;
            var dbtToggle = document.getElementById('inputAllowDoubts');
            if (dbtToggle) dbtToggle.checked = (l.allow_doubts !== undefined) ? Boolean(l.allow_doubts) : true;
            var seqInput = document.getElementById('inputChapterSequence');
            if (seqInput) {
                var activeTreeEl = document.querySelector('.cnm-auth-tree-lesson-item[data-lesson-id="' + (l.id || window.currentLessonId) + '"]');
                var treeSecOrder = activeTreeEl ? parseInt(activeTreeEl.getAttribute('data-section-order'), 10) : 0;
                var resolvedOrder = (l.section_sort_order && parseInt(l.section_sort_order, 10) > 0)
                    ? parseInt(l.section_sort_order, 10)
                    : (treeSecOrder > 0 ? treeSecOrder : (parseInt(l.sort_order, 10) || 1));
                seqInput.value = String(Math.max(1, resolvedOrder));
            }

            var ctxId = document.getElementById('ctxLessonIdBadge');
            var ctxCourse = document.getElementById('ctxCourseTitle');
            var ctxSec = document.getElementById('ctxSectionTitle');
            var ctxTitle = document.getElementById('ctxLessonTitle');
            if (ctxId) ctxId.textContent = '#' + (l.id || window.currentLessonId);
            if (ctxCourse) ctxCourse.textContent = l.course_title || 'RECONNECT Course';
            if (ctxSec) ctxSec.textContent = l.section_title || 'Chapter';
            if (ctxTitle) ctxTitle.textContent = l.title || 'Untitled Lesson';

            var badge = document.getElementById('lessonStatusBadge');
            var isPub = (l.status === 'published');
            badge.textContent = (l.status || 'draft').toUpperCase();
            badge.className = 'cnm-authoring-badge ' + (isPub ? 'badge-published' : 'badge-draft');
            var unpubBtn = document.getElementById('btnUnpublishLesson');
            if (unpubBtn) unpubBtn.style.display = isPub ? 'inline-flex' : 'none';

            var pee = l.pee_spec || {};
            document.getElementById('inputPeePrompt').value = pee.prompt || '';
            document.getElementById('inputPeeExpected').value = pee.expected_observations || '';
            document.getElementById('inputPeeExplanation').value = pee.conceptual_explanation || '';

            formulaCardsList = Array.isArray(l.formula_cards) ? l.formula_cards : [];
            renderFormulaCards();
            visualsList = Array.isArray(l.visuals) ? l.visuals : [];
            renderVisualsList();
            var hb = l.handbook || {};
            if (document.getElementById('inputHandbookTitle')) document.getElementById('inputHandbookTitle').value = hb.title || 'Concept Handbook';
            handbookSectionsList = Array.isArray(hb.sections) ? hb.sections : (Array.isArray(hb) ? hb : []);
            renderHandbookSections();
            checkpointQuestionsList = (l.checkpoint && Array.isArray(l.checkpoint.questions)) ? l.checkpoint.questions : [];
            renderCheckpointQuestions();
            updateTabBadges();
        }

        async function loadLesson(lessonId) {
            if (!lessonId) return;
            try {
                var res = await fetch(root + '/lessons/' + lessonId, { headers: headers });
                var data = await res.json();
                if (!data.success || !data.lesson) { showNotice('Failed to load lesson', true); return; }
                currentLessonData = data.lesson;
                window.currentLessonId = lessonId;
                populateLessonFields(currentLessonData);
                updateValidationUI(currentLessonData.validation);
                await loadPracticeCandidates(currentLessonData.sub_topic_id);
                updateTabBadges();
                checkDirtyDraftRecovery();
            } catch (err) {
                showNotice('Error connecting to authoring API', true);
            }
        }
        window.loadLesson = loadLesson;

        async function renderLivePreview() {
            var mode = document.getElementById('selectPreviewMode').value;
            var container = document.getElementById('previewSimulatorContainer');
            container.innerHTML = '<div class="cnm-u-text-center cnm-p-8 cnm-u-color-muted">Loading student view simulation...</div>';
            try {
                var res = await fetch(root + '/preview-data/' + window.currentLessonId + '?simulate=' + mode, { headers: headers });
                var data = await res.json();
                if (!data.success || !data.preview) {
                    container.innerHTML = '<div class="cnm-u-text-error">Failed to load preview payload.</div>';
                    return;
                }
                var p = data.preview;
                if (!p.has_access) {
                    container.innerHTML = '<div class="cnm-preview-banner-lock"><h3>' + escHtml(p.cta_title) + '</h3><p>' + escHtml(p.cta_description) + '</p><button type="button" class="cnm-btn-gold cnm-mt-3">Enroll / Unlock Course</button></div>';
                } else {
                    container.innerHTML =
                        '<div class="cnm-u-mb-5"><h2 class="cnm-fs-xl cnm-mb-2 cnm-u-color-primary">' + escHtml(p.title) + '</h2><div class="cnm-fs-sm cnm-u-text-gold">' + escHtml(p.course_title || 'RECONNECT') + ' &bull; ' + escHtml(p.duration || 0) + 's duration &bull; Status: ' + escHtml(p.status || 'draft') + '</div></div>' +
                        '<div class="cnm-bg-card cnm-radius-md cnm-h-chart cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-color-muted cnm-u-mb-5">[ Video Stream Player Simulator: ' + escHtml(p.video_url || 'No video loaded') + ' ]</div>' +
                        '<div class="cnm-auth-grid-2col"><div class="cnm-bg-subtle cnm-p-3 cnm-radius-ctrl"><h4 class="cnm-mb-2 cnm-u-text-gold">Predict-Explore-Explain</h4><div class="cnm-fs-sm cnm-u-color-secondary">' + (p.pee_spec ? escHtml(p.pee_spec.prompt || 'No prompt defined') : 'None') + '</div></div>' +
                        '<div class="cnm-bg-subtle cnm-p-3 cnm-radius-ctrl"><h4 class="cnm-mb-2 cnm-u-text-gold">Concept Check</h4><div class="cnm-fs-sm cnm-u-color-secondary">' + ((p.checkpoint && p.checkpoint.questions) ? (p.checkpoint.questions.length + ' questions ready') : '0 questions') + '</div></div></div>';
                }
            } catch (e) {
                container.innerHTML = '<div class="cnm-u-text-error">Simulation error</div>';
            }
        }

        document.getElementById('btnAddFormulaBtn').addEventListener('click', function () {
            formulaCardsList.push({
                id: 'fc_' + (formulaCardsList.length + 1),
                title: 'New Trajectory Formula',
                formula: 'R = (u^2 * sin(2*theta)) / g',
                conditions: 'Uniform gravity field, flat ground, zero air drag',
                validity_bounds: '0 <= theta <= 90 deg',
                caveats: 'Not valid on inclined planes or with aerodynamic resistance',
                units: 'm'
            });
            renderFormulaCards();
            saveDirtyDraft();
        });
        document.getElementById('btnSaveFormulas').addEventListener('click', async function () {
            var actionId = currentDraftActionId;
            var res = await fetch(root + '/lessons/' + window.currentLessonId + '/formula-cards', {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify({ action_id: actionId, formula_cards: formulaCardsList })
            });
            var data = await res.json();
            if (data.success) { clearDirtyDraft(); showNotice('Formula cards saved with validity conditions'); loadLesson(window.currentLessonId); }
            else showNotice(data.error || 'Failed to save formula cards', true);
        });
        document.getElementById('btnAddVisualBtn').addEventListener('click', function () {
            visualsList.push({
                id: 'vis_' + (visualsList.length + 1),
                title: 'New Concept Visual',
                caption: 'Visual demonstration of concept breakdown.',
                alt_text: 'Concept Diagram',
                url: 'https://cdn.example.com/visuals/concept-' + (visualsList.length + 1) + '.svg',
                labels: ['Component 1', 'Component 2']
            });
            renderVisualsList();
            saveDirtyDraft();
        });
        document.getElementById('btnSaveVisuals').addEventListener('click', async function () {
            var allOk = true;
            for (var idx = 0; idx < visualsList.length; idx++) {
                var v = visualsList[idx];
                var itemActionId = currentDraftActionId + '_' + (v.id || idx);
                var res = await fetch(root + '/lessons/' + window.currentLessonId + '/visuals', {
                    method: 'POST',
                    headers: Object.assign({}, headers, { 'X-Action-ID': itemActionId }),
                    body: JSON.stringify(Object.assign({ action_id: itemActionId }, v))
                });
                if (!res.ok) allOk = false;
            }
            if (allOk) { clearDirtyDraft(); showNotice('Visuals saved'); loadLesson(window.currentLessonId); }
            else { rotateActionId(); showNotice('Some visuals could not be saved', true); }
        });

        var btnAddHb = document.getElementById('btnAddHandbookSecBtn');
        if (btnAddHb) {
            btnAddHb.addEventListener('click', function () {
                handbookSectionsList.push({ id: 'hsec_' + (handbookSectionsList.length + 1), title: 'Handbook Section ' + (handbookSectionsList.length + 1), content: 'Detailed conceptual summary and derivation notes.' });
                renderHandbookSections();
                saveDirtyDraft();
            });
        }
        var btnSaveHb = document.getElementById('btnSaveHandbook');
        if (btnSaveHb) {
            btnSaveHb.addEventListener('click', async function () {
                var actionId = currentDraftActionId;
                var hbTitle = document.getElementById('inputHandbookTitle') ? document.getElementById('inputHandbookTitle').value : 'Concept Handbook';
                var res = await fetch(root + '/lessons/' + window.currentLessonId + '/handbook', {
                    method: 'POST',
                    headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                    body: JSON.stringify({ action_id: actionId, title: hbTitle, sections: handbookSectionsList })
                });
                var data = await res.json();
                if (data.success) { clearDirtyDraft(); showNotice('Concept handbook sections saved'); loadLesson(window.currentLessonId); }
                else showNotice(data.error || 'Failed to save handbook', true);
            });
        }

        document.getElementById('btnAddQuestionBtn').addEventListener('click', function () {
            checkpointQuestionsList.push({
                question_text: 'At the apex of projectile motion, what is the vertical velocity component?',
                explanation: 'At maximum altitude, instantaneous vertical velocity vy reverses direction and is strictly zero.',
                hint: 'Consider the vertical velocity component vy(t) = v*sin(theta) - g*t.',
                choices: [{ id: 'c1', text: '0 m/s' }, { id: 'c2', text: 'Initial speed v' }, { id: 'c3', text: 'g m/s' }],
                correct_choice_id: 'c1',
                sort_order: checkpointQuestionsList.length + 1
            });
            renderCheckpointQuestions();
            saveDirtyDraft();
        });
        document.getElementById('btnSaveCheckpoint').addEventListener('click', async function () {
            var actionId = currentDraftActionId;
            var res = await fetch(root + '/lessons/' + window.currentLessonId + '/checkpoint', {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify({ action_id: actionId, title: 'Concept Check', type: 'lesson_quiz', pass_percentage: 80, questions: checkpointQuestionsList })
            });
            var data = await res.json();
            if (data.success) { clearDirtyDraft(); showNotice('Concept check saved'); loadLesson(window.currentLessonId); }
            else showNotice(data.error || 'Failed to save checkpoint', true);
        });

        document.getElementById('selectPreviewMode').addEventListener('change', renderLivePreview);

        document.getElementById('formLessonCore').addEventListener('submit', async function (e) {
            e.preventDefault();
            var actionId = currentDraftActionId;
            var allowBm = document.getElementById('inputAllowBookmarks') ? !!document.getElementById('inputAllowBookmarks').checked : true;
            var allowDbt = document.getElementById('inputAllowDoubts') ? !!document.getElementById('inputAllowDoubts').checked : true;
            var chapSeq = document.getElementById('inputChapterSequence') ? (parseInt(document.getElementById('inputChapterSequence').value, 10) || 1) : 1;
            var body = {
                action_id: actionId,
                title: document.getElementById('inputLessonTitle').value,
                slug: document.getElementById('inputLessonSlug').value,
                content: document.getElementById('inputLessonContent').value,
                sub_topic_id: document.getElementById('selectSubTopic').value || null,
                linked_practice_lesson_id: document.getElementById('selectLinkedPractice').value || null,
                allow_bookmarks: allowBm,
                allow_doubts: allowDbt,
                sort_order: chapSeq
            };
            var res = await fetch(root + '/lessons/' + window.currentLessonId, {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            var data = await res.json();
            if (data.success) {
                if (currentLessonData && currentLessonData.section_id) {
                    try {
                        await fetch(window.wpApiSettings.root + 'cnm-dashboard/v1/courses/admin/sections/' + currentLessonData.section_id + '/quick-content', {
                            method: 'POST',
                            headers: headers,
                            body: JSON.stringify({ allow_bookmarks: allowBm, allow_doubts: allowDbt, sort_order: chapSeq })
                        });
                    } catch (secErr) {}
                }
                clearDirtyDraft();
                showNotice('Lesson core details & Udemy chapter engagement options saved');
                loadLesson(window.currentLessonId);
            } else {
                showNotice(data.error || 'Failed to save', true);
            }
        });

        document.getElementById('formLessonMedia').addEventListener('submit', async function (e) {
            e.preventDefault();
            var actionId = currentDraftActionId;
            var body = {
                action_id: actionId,
                video_url: document.getElementById('inputVideoUrl').value,
                duration: parseInt(document.getElementById('inputDuration').value, 10) || 0,
                captions_url: document.getElementById('inputCaptionsUrl').value
            };
            var res = await fetch(root + '/lessons/' + window.currentLessonId + '/media', {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            var data = await res.json();
            if (data.success) {
                if (body.captions_url) {
                    await fetch(root + '/lessons/' + window.currentLessonId + '/captions', {
                        method: 'POST',
                        headers: Object.assign({}, headers, { 'X-Action-ID': actionId + '_captions' }),
                        body: JSON.stringify({ action_id: actionId + '_captions', captions_url: body.captions_url })
                    });
                }
                clearDirtyDraft();
                showNotice('Video settings saved');
                loadLesson(window.currentLessonId);
            } else {
                rotateActionId();
                showNotice(data.error || 'Failed to save media', true);
            }
        });

        document.getElementById('formPeeSpec').addEventListener('submit', async function (e) {
            e.preventDefault();
            var actionId = currentDraftActionId;
            var body = {
                action_id: actionId,
                prompt: document.getElementById('inputPeePrompt').value,
                expected_observations: document.getElementById('inputPeeExpected').value,
                conceptual_explanation: document.getElementById('inputPeeExplanation').value
            };
            var res = await fetch(root + '/lessons/' + window.currentLessonId + '/pee-spec', {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify(body)
            });
            var data = await res.json();
            if (data.success) { clearDirtyDraft(); showNotice('PEE specification saved'); loadLesson(window.currentLessonId); }
            else showNotice(data.error || 'Failed to save PEE', true);
        });

        async function triggerPublishLesson() {
            var actionId = currentDraftActionId;
            var res = await fetch(root + '/lessons/' + window.currentLessonId + '/publish', {
                method: 'POST',
                headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                body: JSON.stringify({ action_id: actionId })
            });
            var data = await res.json();
            if (data.success) {
                clearDirtyDraft();
                showNotice('Lesson successfully published!');
                loadLesson(window.currentLessonId);
            } else {
                var msg = data.errors ? data.errors.join(' | ') : data.message;
                showNotice('Publish Gate Blocked (422 Unprocessable Entity): ' + msg, true);
            }
        }
        document.getElementById('btnPublishLesson').addEventListener('click', triggerPublishLesson);
        var btnPublishFromPreview = document.getElementById('btnPublishFromPreview');
        if (btnPublishFromPreview) btnPublishFromPreview.addEventListener('click', triggerPublishLesson);

        var btnUnpublishLesson = document.getElementById('btnUnpublishLesson');
        if (btnUnpublishLesson) {
            btnUnpublishLesson.addEventListener('click', async function () {
                var actionId = currentDraftActionId;
                var res = await fetch(root + '/lessons/' + window.currentLessonId + '/unpublish', {
                    method: 'POST',
                    headers: Object.assign({}, headers, { 'X-Action-ID': actionId }),
                    body: JSON.stringify({ action_id: actionId })
                });
                var data = await res.json();
                if (data.success) { clearDirtyDraft(); showNotice('Lesson reverted to draft.'); loadLesson(window.currentLessonId); }
                else showNotice(data.error || 'Failed to revert lesson to draft', true);
            });
        }

        if (window.currentLessonId > 0) loadLesson(window.currentLessonId);
    }

    onDomReady(function () {
        initBetaOperations();
        initLiveSessions();
        initPreflightConsole();
        initMentoringWorkspace();
        initIdentityManager();
        initAuthoringPipeline();
    });
})();
