(function () {
    'use strict';

    var boot = document.getElementById('cnm-comms-bootstrap');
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

    async function refreshLogs() {
        var ch = (document.getElementById('commsLogChannelFilter') || {}).value || '';
        var st = (document.getElementById('commsLogStatusFilter') || {}).value || '';
        var qs = new URLSearchParams({ limit: '50' });
        if (ch) qs.set('channel', ch);
        if (st) qs.set('status', st);

        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/comms/logs?' + qs.toString(), { headers: { 'X-WP-Nonce': nonce } });
        var d = await res.json();
        if (!d || !d.success) return;

        var c = d.counts || {};
        var elS = document.getElementById('commsStatStaged');
        var elO = document.getElementById('commsStatOptOut');
        var elF = document.getElementById('commsStatFailed');
        if (elS) elS.textContent = String(c.staged || 0);
        if (elO) elO.textContent = String(c.skipped_opt_out || 0);
        if (elF) elF.textContent = String(c.failed || 0);

        var tbody = document.getElementById('commsLogsBody');
        if (!tbody) return;
        var logs = d.logs || [];
        tbody.innerHTML = logs.length ? logs.map(function (lg) {
            return '<tr>'
                + '<td class="tabular">#' + esc(lg.id) + '</td>'
                + '<td class="tabular">#' + esc(lg.user_id) + '</td>'
                + '<td>' + esc(lg.channel) + '</td>'
                + '<td>' + esc(lg.provider) + '</td>'
                + '<td>' + esc(lg.recipient_target) + '</td>'
                + '<td><span class="badge ' + (lg.status === 'failed' ? 'badge-failed' : 'badge-captured') + '">' + esc(lg.status) + '</span></td>'
                + '<td class="tabular">' + esc(lg.created_at) + '</td>'
                + '<td>' + (lg.status === 'failed' ? '<button type="button" class="btn-sm btn-retry" onclick="retryCommsLog(' + lg.id + ')">Retry Staged</button>' : '') + '</td>'
                + '</tr>';
        }).join('') : '<tr><td colspan="8">No notification logs match this filter.</td></tr>';
    }

    async function refreshCampaigns() {
        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/comms/campaigns', { headers: { 'X-WP-Nonce': nonce } });
        var d = await res.json();
        var tbody = document.getElementById('commsCampaignsBody');
        if (!tbody || !d || !d.success) return;
        var rows = d.campaigns || [];
        tbody.innerHTML = rows.length ? rows.map(function (c) {
            return '<tr><td class="tabular">#' + esc(c.id) + '</td><td><strong>' + esc(c.title) + '</strong></td>'
                + '<td>' + esc(String(c.channel || '').toUpperCase()) + '</td><td>' + esc(c.segment_key) + '</td>'
                + '<td><span class="badge badge-captured">' + esc(c.status) + '</span></td>'
                + '<td class="tabular">' + esc(c.target_count) + ' / ' + esc(c.staged_count) + ' / ' + esc(c.opted_out_count) + '</td>'
                + '<td class="tabular">' + esc(c.created_at) + '</td></tr>';
        }).join('') : '<tr><td colspan="7">No broadcast campaigns staged yet.</td></tr>';
    }

    window.retryCommsLog = async function (id) {
        var res = await fetch('/wp-json/cnm-dashboard/v1/admin/comms/logs/' + id + '/retry', {
            method: 'POST', headers: headers(), body: '{}'
        });
        var d = await res.json();
        toast(d.success ? 'Log re-staged cleanly.' : 'Retry failed.', !d.success);
        refreshLogs();
    };

    document.addEventListener('DOMContentLoaded', function () {
        var tplSel = document.getElementById('commsTemplateSelect');
        if (tplSel) {
            tplSel.addEventListener('change', function () {
                var opt = tplSel.options[tplSel.selectedIndex];
                if (!opt || !opt.value) return;
                document.getElementById('commsChannel').value = opt.getAttribute('data-channel') || 'whatsapp';
                document.getElementById('commsSubject').value = opt.getAttribute('data-subject') || '';
                document.getElementById('commsBody').value = opt.getAttribute('data-body') || '';
                if (!document.getElementById('commsTitle').value) {
                    document.getElementById('commsTitle').value = opt.textContent.trim();
                }
            });
        }

        var prevBtn = document.getElementById('commsPreviewBtn');
        if (prevBtn) {
            prevBtn.addEventListener('click', async function () {
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/comms/preview', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        segment_key: document.getElementById('commsSegment').value,
                        channel: document.getElementById('commsChannel').value,
                        batch_id: document.getElementById('commsBatchId').value || null,
                        body_template: document.getElementById('commsBody').value
                    })
                });
                var d = await res.json();
                var box = document.getElementById('commsPreviewResult');
                if (box && d && d.success) {
                    box.textContent = 'Segment: ' + d.segment_key + ' | Total: ' + d.total
                        + ' | Eligible: ' + d.eligible + ' | Opted Out: ' + d.opted_out
                        + ' | Sample: "' + (d.sample_preview || '') + '"';
                }
            });
        }

        var form = document.getElementById('commsCampaignForm');
        if (form) {
            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                var sched = document.getElementById('commsScheduledAt').value;
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/comms/send', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        title: document.getElementById('commsTitle').value,
                        channel: document.getElementById('commsChannel').value,
                        template_code: document.getElementById('commsTemplateSelect').value || 'CUSTOM_BROADCAST',
                        subject: document.getElementById('commsSubject').value,
                        body_template: document.getElementById('commsBody').value,
                        segment_key: document.getElementById('commsSegment').value,
                        segment_filters: { batch_id: document.getElementById('commsBatchId').value || null },
                        scheduled_at: sched ? sched.replace('T', ' ') + ':00' : null,
                        dispatch_now: !sched
                    })
                });
                var d = await res.json();
                if (d && d.success) {
                    toast(sched ? 'Broadcast scheduled in staged queue.' : 'Broadcast dispatched via staged adapter.', false);
                    refreshCampaigns();
                    refreshLogs();
                } else {
                    toast((d && d.error) || 'Dispatch failed.', true);
                }
            });
        }

        var runSchedBtn = document.getElementById('commsRunScheduledBtn');
        if (runSchedBtn) {
            runSchedBtn.addEventListener('click', async function () {
                var res = await fetch('/wp-json/cnm-dashboard/v1/admin/comms/run-scheduled', { method: 'POST', headers: headers(), body: '{}' });
                var d = await res.json();
                toast('Ran scheduled queue: ' + ((d && d.ran) || 0) + ' campaign(s).', false);
                refreshCampaigns();
                refreshLogs();
            });
        }

        var refBtn = document.getElementById('commsRefreshLogsBtn');
        if (refBtn) refBtn.addEventListener('click', refreshLogs);
        var chSel = document.getElementById('commsLogChannelFilter');
        var stSel = document.getElementById('commsLogStatusFilter');
        if (chSel) chSel.addEventListener('change', refreshLogs);
        if (stSel) stSel.addEventListener('change', refreshLogs);
    });
})();
