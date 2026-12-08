/**
 * CNM Admin OS v2 — Immutable Audit Trail Viewer (/admin/audit)
 */
(function () {
    'use strict';

    var root = document.getElementById('cnmAuditRoot');
    if (!root) {
        return;
    }

    var restUrl = root.getAttribute('data-rest-url') || '/wp-json/cnm-dashboard/v1/ops/audit';
    var exportUrl = root.getAttribute('data-export-url') || '/wp-json/cnm-dashboard/v1/ops/audit/export';
    var restNonce = root.getAttribute('data-rest-nonce') || '';

    var form = document.getElementById('cnmAuditFilterForm');
    var tbody = document.getElementById('cnmAuditTableBody');
    var totalEl = document.getElementById('cnmAuditTotalCount');
    var pageInfoEl = document.getElementById('cnmAuditPageInfo');
    var prevBtn = document.getElementById('cnmAuditPrevBtn');
    var nextBtn = document.getElementById('cnmAuditNextBtn');
    var exportBtn = document.getElementById('cnmAuditExportCsvBtn');

    var modal = document.getElementById('cnmAuditDetailModal');
    var modalTitle = document.getElementById('cnmAuditDetailTitle');
    var modalMeta = document.getElementById('cnmAuditDetailMeta');
    var modalPre = document.getElementById('cnmAuditDetailJson');
    var modalCloseBtn = document.getElementById('cnmAuditDetailClose');

    var currentOffset = 0;
    var pageLimit = 30;
    var currentTotal = parseInt(root.getAttribute('data-initial-total') || '0', 10) || 0;

    function buildQueryParams(includePaging) {
        var qs = new URLSearchParams();
        if (form) {
            var fields = ['q', 'category', 'action', 'date_from', 'date_to'];
            fields.forEach(function (name) {
                var el = form.elements[name];
                if (el && String(el.value || '').trim() !== '') {
                    qs.set(name, String(el.value).trim());
                }
            });
        }
        if (includePaging) {
            qs.set('limit', String(pageLimit));
            qs.set('offset', String(currentOffset));
        }
        return qs;
    }

    function openDetailModal(item) {
        if (!modal || !modalPre) {
            return;
        }
        if (modalTitle) {
            modalTitle.textContent = 'Audit Event #' + String(item.audit_id || '') + ' — ' + String(item.action || '');
        }
        if (modalMeta) {
            modalMeta.textContent =
                'Actor: ' + String(item.actor_name || ('User #' + String(item.actor_id || 0))) +
                ' (' + String(item.actor_role || 'staff') + ') | Target: ' +
                String(item.target_type || '-') + ' #' + String(item.target_id || 0) +
                ' | UTC: ' + String(item.created_at || '');
        }
        var detailsObj = item.details || {};
        if (typeof item.details_json === 'string' && Object.keys(detailsObj).length === 0) {
            try {
                detailsObj = JSON.parse(item.details_json);
            } catch (e) {
                detailsObj = { raw: item.details_json };
            }
        }
        modalPre.textContent = JSON.stringify(detailsObj, null, 2);
        modal.removeAttribute('hidden');
        if (modalCloseBtn) {
            modalCloseBtn.focus();
        }
    }

    function closeDetailModal() {
        if (modal) {
            modal.setAttribute('hidden', 'hidden');
        }
    }

    function makeCell(text, className) {
        var td = document.createElement('td');
        if (className) {
            td.className = className;
        }
        td.textContent = text;
        return td;
    }

    function renderRows(items, total) {
        currentTotal = total;
        if (totalEl) {
            totalEl.textContent = String(total);
        }
        if (pageInfoEl) {
            var start = total === 0 ? 0 : currentOffset + 1;
            var end = Math.min(total, currentOffset + items.length);
            pageInfoEl.textContent = 'Showing ' + String(start) + '–' + String(end) + ' of ' + String(total);
        }
        if (prevBtn) {
            prevBtn.disabled = currentOffset <= 0;
        }
        if (nextBtn) {
            nextBtn.disabled = currentOffset + items.length >= total;
        }

        if (!tbody) {
            return;
        }
        while (tbody.firstChild) {
            tbody.removeChild(tbody.firstChild);
        }

        if (!items || items.length === 0) {
            var emptyTr = document.createElement('tr');
            var emptyTd = document.createElement('td');
            emptyTd.colSpan = 7;
            emptyTd.className = 'cnm-gov-empty';
            emptyTd.textContent = 'No audit events match the active filters.';
            emptyTr.appendChild(emptyTd);
            tbody.appendChild(emptyTr);
            return;
        }

        items.forEach(function (row) {
            var tr = document.createElement('tr');

            tr.appendChild(makeCell('#' + String(row.audit_id || ''), 'cnm-gov-mono'));
            tr.appendChild(makeCell(String(row.created_at || ''), 'cnm-gov-mono'));

            var actorText = (row.actor_name ? row.actor_name + ' ' : '') + '(#' + String(row.actor_id || 0) + ' · ' + String(row.actor_role || 'system') + ')';
            tr.appendChild(makeCell(actorText));

            var catTd = document.createElement('td');
            var catSpan = document.createElement('span');
            catSpan.className = 'cnm-gov-pill cnm-gov-pill--info';
            catSpan.textContent = String(row.category || 'general');
            catTd.appendChild(catSpan);
            tr.appendChild(catTd);

            tr.appendChild(makeCell(String(row.action || ''), 'cnm-gov-mono'));

            var summaryTd = document.createElement('td');
            summaryTd.textContent = String(row.summary || '') + (row.target_type ? ' [' + String(row.target_type) + ' #' + String(row.target_id || 0) + ']' : '');
            tr.appendChild(summaryTd);

            var actionTd = document.createElement('td');
            var inspectBtn = document.createElement('button');
            inspectBtn.type = 'button';
            inspectBtn.className = 'cnm-gov-btn cnm-gov-btn--sm';
            inspectBtn.textContent = 'Inspect';
            inspectBtn.addEventListener('click', function () {
                openDetailModal(row);
            });
            actionTd.appendChild(inspectBtn);
            tr.appendChild(actionTd);

            tbody.appendChild(tr);
        });
    }

    function fetchAuditRows() {
        var qs = buildQueryParams(true);
        var sep = restUrl.indexOf('?') === -1 ? '?' : '&';
        fetch(restUrl + sep + qs.toString(), {
            headers: {
                'X-WP-Nonce': restNonce
            }
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (data) {
                if (data && data.success) {
                    renderRows(data.items || [], Number(data.total || 0));
                }
            })
            .catch(function () {
                if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                    window.CNMUI.toast('Failed to fetch audit records.', 'error');
                }
            });
    }

    // Bind initial server-rendered Inspect buttons
    document.querySelectorAll('.cnm-audit-inspect-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var raw = btn.getAttribute('data-audit-row') || '{}';
            try {
                openDetailModal(JSON.parse(raw));
            } catch (e) {
                openDetailModal({ audit_id: 0, action: 'unknown', details: {} });
            }
        });
    });

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            currentOffset = 0;
            fetchAuditRows();
        });
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', function () {
            if (currentOffset > 0) {
                currentOffset = Math.max(0, currentOffset - pageLimit);
                fetchAuditRows();
            }
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function () {
            if (currentOffset + pageLimit < currentTotal) {
                currentOffset += pageLimit;
                fetchAuditRows();
            }
        });
    }

    if (exportBtn) {
        exportBtn.addEventListener('click', function () {
            var qs = buildQueryParams(false);
            var sep = exportUrl.indexOf('?') === -1 ? '?' : '&';
            window.location.href = exportUrl + sep + qs.toString() + '&_wpnonce=' + encodeURIComponent(restNonce);
        });
    }

    if (modalCloseBtn) {
        modalCloseBtn.addEventListener('click', closeDetailModal);
    }

    if (modal) {
        modal.addEventListener('click', function (e) {
            if (e.target === modal) {
                closeDetailModal();
            }
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal && !modal.hasAttribute('hidden')) {
            closeDetailModal();
        }
    });
})();
