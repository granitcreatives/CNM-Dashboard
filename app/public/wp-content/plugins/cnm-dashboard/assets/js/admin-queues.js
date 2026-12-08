/**
 * CNM Admin OS v2 — Outbox, Cron & Ops Alert Monitor (/admin/queues)
 */
(function () {
    'use strict';

    var root = document.getElementById('cnmQueuesRoot');
    if (!root) {
        return;
    }

    var restBase = (root.getAttribute('data-rest-url') || '/wp-json/cnm-dashboard/v1/ops/queues').replace(/\/+$/, '');
    var restNonce = root.getAttribute('data-rest-nonce') || '';

    var statusBanner = document.getElementById('cnmQueuesStatusBanner');
    var btnRefresh = document.getElementById('cnmQueuesRefreshBtn');
    var btnRunWorker = document.getElementById('cnmQueuesRunWorkerBtn');
    var btnReplayAll = document.getElementById('cnmQueuesReplayAllBtn');
    var btnReleaseLeases = document.getElementById('cnmQueuesReleaseLeasesBtn');

    function notify(msg, isError) {
        if (statusBanner) {
            statusBanner.textContent = msg;
            statusBanner.removeAttribute('hidden');
        }
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, isError ? 'error' : 'success');
        }
    }

    function postQueueAction(path, payload, triggerBtn) {
        if (triggerBtn) {
            triggerBtn.disabled = true;
        }
        fetch(restBase + path, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            },
            body: JSON.stringify(payload || {})
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (data) {
                if (!data || data.success === false) {
                    notify((data && data.message) || 'Queue operation failed.', true);
                    return;
                }
                notify(data.message || 'Queue operation completed.', false);
                window.setTimeout(function () {
                    window.location.reload();
                }, 600);
            })
            .catch(function () {
                notify('Network error while executing queue operation.', true);
            })
            .finally(function () {
                if (triggerBtn) {
                    triggerBtn.disabled = false;
                }
            });
    }

    if (btnRefresh) {
        btnRefresh.addEventListener('click', function () {
            window.location.reload();
        });
    }

    if (btnRunWorker) {
        btnRunWorker.addEventListener('click', function () {
            postQueueAction('/run-worker', { batch_size: 25 }, btnRunWorker);
        });
    }

    if (btnReplayAll) {
        btnReplayAll.addEventListener('click', function () {
            postQueueAction('/replay', { limit: 25 }, btnReplayAll);
        });
    }

    if (btnReleaseLeases) {
        btnReleaseLeases.addEventListener('click', function () {
            postQueueAction('/release-leases', {}, btnReleaseLeases);
        });
    }

    document.querySelectorAll('.cnm-queue-replay-one').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = parseInt(btn.getAttribute('data-event-id') || '0', 10) || 0;
            if (id > 0) {
                postQueueAction('/replay', { event_id: id }, btn);
            }
        });
    });
})();
