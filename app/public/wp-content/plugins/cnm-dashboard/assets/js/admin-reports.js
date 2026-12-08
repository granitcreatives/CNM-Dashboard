(function () {
    'use strict';

    var boot = document.getElementById('cnm-reports-bootstrap');
    var nonce = boot ? (boot.getAttribute('data-nonce') || '') : '';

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

    async function refreshSchedules() {
        var tbody = document.getElementById('reportSchedulesBody');
        if (!tbody) return;
        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/reports/schedules', { headers: { 'X-WP-Nonce': nonce } });
        var d = await res.json();
        var list = (d && d.schedules) ? d.schedules : [];
        tbody.innerHTML = list.length ? list.map(function (sc) {
            return '<tr><td><strong>' + esc(sc.title) + '</strong></td><td>' + esc(sc.report_type) + '</td><td>' + esc(sc.cadence) + '</td>'
                + '<td class="tabular">' + esc(sc.next_run_at || '') + '</td><td class="tabular">' + esc(sc.last_run_at || 'Never') + '</td>'
                + '<td><button type="button" class="btn-sm btn-view" onclick="runReportSchedule(' + sc.id + ')">Run Staged</button> '
                + '<button type="button" class="btn-sm btn-retry" onclick="deleteReportSchedule(' + sc.id + ')">Delete</button></td></tr>';
        }).join('') : '<tr><td colspan="6">No scheduled digests configured yet.</td></tr>';
    }

    window.runReportSchedule = async function (id) {
        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/reports/schedules/' + id + '/run', {
            method: 'POST', headers: headers(), body: '{}'
        });
        var d = await res.json();
        toast(d.success ? 'Staged digest run completed.' : (d.error || 'Run failed'), !d.success);
        refreshSchedules();
    };

    window.deleteReportSchedule = async function (id) {
        await fetch('/wp-json/cnm-dashboard/v1/admin/reports/schedules/' + id, {
            method: 'DELETE', headers: { 'X-WP-Nonce': nonce }
        });
        refreshSchedules();
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.cnm-export-btn').forEach(function (btn) {
            btn.addEventListener('click', async function () {
                var type = btn.getAttribute('data-export-type');
                if (!type) return;
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/reports/export?type=' + encodeURIComponent(type) + '&format=csv', {
                    headers: { 'X-WP-Nonce': nonce }
                });
                var d = await res.json();
                if (!d || !d.success || !d.csv) {
                    toast((d && d.error) || 'Export failed', true);
                    return;
                }
                var blob = new Blob([d.csv], { type: 'text/csv;charset=utf-8;' });
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = d.filename || ('cnm-' + type + '.csv');
                document.body.appendChild(a);
                a.click();
                a.remove();
                toast('Exported ' + (d.count || 0) + ' rows (' + type + ').', false);
            });
        });

        var form = document.getElementById('reportScheduleForm');
        if (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/reports/schedules', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        title: document.getElementById('schedTitle').value,
                        report_type: document.getElementById('schedType').value,
                        cadence: document.getElementById('schedCadence').value,
                        recipient_emails: document.getElementById('schedEmails').value
                    })
                });
                var d = await res.json();
                toast(d.success ? 'Schedule saved.' : (d.error || 'Save failed'), !d.success);
                if (d.success) refreshSchedules();
            });
        }
    });
})();
