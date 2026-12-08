(function () {
    'use strict';

    var boot = document.getElementById('cnm-batches-bootstrap');
    var nonce = boot ? (boot.getAttribute('data-nonce') || '') : '';
    var DAYS = { 1: 'Mon', 2: 'Tue', 3: 'Wed', 4: 'Thu', 5: 'Fri', 6: 'Sat', 7: 'Sun' };

    function headers() {
        return { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce };
    }

    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function toast(msg, err) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, err ? 'error' : 'success');
        }
    }

    async function refreshBatches() {
        var tbody = document.getElementById('batchesTableBody');
        if (!tbody) return;
        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/batches/list', { headers: { 'X-WP-Nonce': nonce } });
        var d = await res.json();
        var list = (d && d.batches) ? d.batches : [];
        tbody.innerHTML = list.length ? list.map(function (b) {
            return '<tr><td><strong>' + esc(b.batch_code) + '</strong></td><td>' + esc(b.title) + '</td>'
                + '<td>' + esc(String(b.program_slug || '').toUpperCase()) + ' · ' + esc(b.target_exam) + '</td>'
                + '<td>' + esc(b.lead_faculty_name || 'Unassigned') + '</td>'
                + '<td class="tabular">' + esc(b.enrolled_count || 0) + ' / ' + esc(b.capacity || 0) + '</td>'
                + '<td class="tabular">' + esc(b.slot_count || 0) + '</td>'
                + '<td><button type="button" class="btn-sm btn-gold" onclick="openBatchWorkspace(' + b.id + ',\'' + esc(b.title) + '\')">Manage Roster &amp; Slots</button></td></tr>';
        }).join('') : '<tr><td colspan="7">No batches created yet.</td></tr>';
    }

    window.openBatchWorkspace = async function (batchId, title) {
        var panel = document.getElementById('batchDetailPanel');
        if (!panel) return;
        panel.classList.remove('cnm-u-hidden');
        document.getElementById('activeBatchId').value = String(batchId);
        document.getElementById('batchDetailTitle').textContent = 'Batch Workspace: ' + (title || ('#' + batchId));

        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/batches/' + batchId, { headers: { 'X-WP-Nonce': nonce } });
        var d = await res.json();
        var enrBody = document.getElementById('batchEnrollmentsBody');
        var slotsBody = document.getElementById('batchSlotsBody');

        var enr = (d && d.enrollments) ? d.enrollments : [];
        enrBody.innerHTML = enr.length ? enr.map(function (e) {
            return '<tr><td>' + esc(e.display_name || ('Student #' + e.student_id)) + '</td><td>' + esc(e.user_email || '') + '</td><td class="tabular">' + esc(e.enrolled_at) + '</td></tr>';
        }).join('') : '<tr><td colspan="3">No students enrolled yet.</td></tr>';

        var slots = (d && d.timetable) ? d.timetable : [];
        slotsBody.innerHTML = slots.length ? slots.map(function (s) {
            return '<tr><td>' + esc(DAYS[s.day_of_week] || s.day_of_week) + '</td><td class="tabular">' + esc(s.start_time + '–' + s.end_time) + '</td>'
                + '<td>' + esc(s.subject_name) + '</td><td>' + esc(s.faculty_name || 'TBA') + '</td>'
                + '<td><button type="button" class="btn-sm btn-retry" onclick="deleteBatchSlot(' + s.id + ')">Remove</button></td></tr>';
        }).join('') : '<tr><td colspan="5">No timetable slots configured yet.</td></tr>';
    };

    window.deleteBatchSlot = async function (slotId) {
        await fetch('/wp-json/cnm-dashboard/v1/admin/batches/timetable/' + slotId, {
            method: 'DELETE', headers: { 'X-WP-Nonce': nonce }
        });
        var bid = document.getElementById('activeBatchId').value;
        if (bid) window.openBatchWorkspace(bid);
        refreshBatches();
    };

    document.addEventListener('DOMContentLoaded', function () {
        var bForm = document.getElementById('batchSaveForm');
        if (bForm) {
            bForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/batches', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        batch_code: document.getElementById('batchCode').value,
                        title: document.getElementById('batchTitle').value,
                        program_slug: document.getElementById('batchProgram').value,
                        target_exam: document.getElementById('batchExam').value,
                        lead_faculty_id: document.getElementById('batchFaculty').value || null,
                        capacity: parseInt(document.getElementById('batchCapacity').value || '100', 10)
                    })
                });
                var d = await res.json();
                toast(d.success ? 'Batch saved.' : (d.error || 'Save failed'), !d.success);
                if (d.success) refreshBatches();
            });
        }

        var eForm = document.getElementById('batchEnrollForm');
        if (eForm) {
            eForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                var bid = document.getElementById('activeBatchId').value;
                var sid = document.getElementById('enrollStudentId').value;
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/batches/' + bid + '/enroll', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({ student_id: parseInt(sid || '0', 10) })
                });
                var d = await res.json();
                toast(d.success ? 'Student enrolled in batch.' : (d.error || 'Enroll failed'), !d.success);
                if (d.success) { window.openBatchWorkspace(bid); refreshBatches(); }
            });
        }

        var sForm = document.getElementById('batchSlotForm');
        if (sForm) {
            sForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                var bid = document.getElementById('activeBatchId').value;
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/batches/' + bid + '/timetable', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        day_of_week: parseInt(document.getElementById('slotDay').value || '1', 10),
                        start_time: document.getElementById('slotStart').value,
                        end_time: document.getElementById('slotEnd').value,
                        subject_name: document.getElementById('slotSubject').value,
                        faculty_id: document.getElementById('slotFaculty').value || null
                    })
                });
                var d = await res.json();
                toast(d.success ? 'Timetable slot added.' : (d.error || 'Slot failed'), !d.success);
                if (d.success) { window.openBatchWorkspace(bid); refreshBatches(); }
            });
        }
    });
})();
