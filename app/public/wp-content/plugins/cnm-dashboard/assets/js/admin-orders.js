(function () {
    'use strict';

    var boot = document.getElementById('cnm-orders-bootstrap');
    var adminOrderUrl = boot ? (boot.getAttribute('data-admin-order-url') || '/wp-json/cnm-dashboard/v1/commerce/admin/orders') : '/wp-json/cnm-dashboard/v1/commerce/admin/orders';
    var restNonce = boot ? (boot.getAttribute('data-nonce') || '') : '';
    var currentPage = boot ? (parseInt(boot.getAttribute('data-page') || '1', 10) || 1) : 1;
    var totalPages = boot ? (parseInt(boot.getAttribute('data-total-pages') || '1', 10) || 1) : 1;
    var ordersMap = {};
    try {
        ordersMap = boot ? JSON.parse(boot.getAttribute('data-orders-map') || '{}') : {};
    } catch (e) {
        ordersMap = {};
    }
    window.CNM_ORDERS_MAP = ordersMap;

    function esc(val) {
        if (val === null || val === undefined) return '';
        return String(val)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function showOrderToast(msg, isError) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, isError ? 'error' : 'success');
            return;
        }
        var el = document.getElementById('cnmOrderToast');
        if (!el) return;
        el.textContent = msg;
        el.style.display = 'block';
        setTimeout(function () { el.style.display = 'none'; }, 3800);
    }

    function headers() {
        return { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce };
    }

    // Server-side SQL pagination & filtering
    async function loadOrdersPage(pageNum) {
        currentPage = Math.max(1, pageNum || 1);
        var q = (document.getElementById('ordersSearchInput') || {}).value || '';
        var prog = (document.getElementById('ordersProgramFilter') || {}).value || 'all';
        var pay = (document.getElementById('ordersPaymentFilter') || {}).value || 'all';
        var adm = (document.getElementById('ordersAdmissionFilter') || {}).value || 'all';
        var hideTest = !!((document.getElementById('ordersHideTestToggle') || {}).checked) && !q.trim();

        var qs = new URLSearchParams({
            page: String(currentPage),
            per_page: '50',
            product_code: prog,
            payment_status: pay,
            admission_status: adm,
            search: q.trim(),
            hide_test: hideTest ? '1' : '0'
        });

        try {
            var res = await fetch(adminOrderUrl + '?' + qs.toString(), { headers: { 'X-WP-Nonce': restNonce } });
            var data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load orders');
            renderOrdersRows(data.orders || [], data.total || 0, data.page || 1, data.total_pages || 1);
        } catch (err) {
            showOrderToast(err.message || 'Could not refresh orders.', true);
        }
    }

    function renderOrdersRows(orders, total, page, tPages) {
        totalPages = Math.max(1, tPages);
        currentPage = page;
        var tbody = document.getElementById('ordersTableBody');
        var pagBar = document.getElementById('ordersPaginationBar');
        var pagSummary = document.getElementById('ordersPaginationSummary');
        var pagInd = document.getElementById('ordersPageIndicator');
        var prevBtn = document.getElementById('ordersPrevBtn');
        var nextBtn = document.getElementById('ordersNextBtn');

        window.CNM_ORDERS_MAP = {};
        orders.forEach(function (o) { window.CNM_ORDERS_MAP[String(o.id)] = o; });

        if (!tbody) return;
        if (!orders.length) {
            tbody.innerHTML = '<tr><td colspan="9">No orders match your active filters.</td></tr>';
        } else {
            tbody.innerHTML = orders.map(function (o) {
                var oid = parseInt(o.id, 10) || 0;
                var payStatus = String(o.payment_status || 'pending').toLowerCase();
                var admStatus = String(o.admission_status || 'pending').toLowerCase();
                var canRefund = (payStatus === 'captured' || payStatus === 'partially_refunded') && admStatus !== 'revoked';
                var invoiceLink = (['captured', 'partially_refunded', 'refunded', 'disputed'].indexOf(payStatus) !== -1)
                    ? '<a href="/checkout/invoice/' + encodeURIComponent(o.order_number || '') + '" target="_blank" rel="noopener noreferrer" class="btn-sm btn-view">GST Invoice</a>'
                    : '';
                var refundBtn = canRefund
                    ? '<button type="button" class="btn-sm btn-retry" onclick="openRefundModal(' + oid + ')">Refund</button>'
                    : '';
                var retryBtn = (admStatus === 'failed' || (payStatus === 'captured' && admStatus !== 'admitted'))
                    ? '<button type="button" class="btn-sm btn-retry" onclick="retryOrder(' + oid + ')">Retry Admission</button>'
                    : '';

                return '<tr id="order-row-' + oid + '" class="cnm-order-row" data-order-id="' + oid + '">'
                    + '<td class="col-order-num tabular">' + esc(o.order_number) + (o.is_test_order ? ' <span class="badge badge-test">Test</span>' : '') + '</td>'
                    + '<td><div><strong>' + esc(o.student_name || ('Student #' + o.student_id)) + '</strong></div><div class="col-student-meta">#' + esc(o.student_id) + (o.student_email ? ' &middot; ' + esc(o.student_email) : '') + '</div></td>'
                    + '<td><strong>' + esc(String(o.product_code || '').toUpperCase()) + '</strong><div class="col-student-meta">' + esc(o.offer_code || '') + '</div></td>'
                    + '<td class="tabular"><strong>&#8377;' + esc(((parseInt(o.amount || 0, 10)) / 100).toFixed(2)) + '</strong></td>'
                    + '<td><span class="badge badge-' + esc(payStatus) + '">' + esc(payStatus) + '</span></td>'
                    + '<td><span class="badge badge-' + esc(admStatus) + '">' + esc(admStatus) + '</span></td>'
                    + '<td><span class="badge badge-completed">logged</span></td>'
                    + '<td class="tabular">' + esc(o.created_at || '') + '</td>'
                    + '<td><div class="toolbar-group">'
                    + '<button type="button" class="btn-sm btn-view" aria-label="Details for order #' + esc(o.order_number || oid) + '" onclick="viewOrderDetailById(' + oid + ')">Details</button>'
                    + invoiceLink + refundBtn + retryBtn
                    + '</div></td></tr>';
            }).join('');
        }

        if (pagBar) {
            pagBar.style.display = 'flex';
            if (pagSummary) pagSummary.textContent = 'Total matching orders: ' + total + ' (SQL paginated, 50/page)';
            if (pagInd) pagInd.textContent = 'Page ' + currentPage + ' of ' + totalPages;
            if (prevBtn) prevBtn.disabled = currentPage <= 1;
            if (nextBtn) nextBtn.disabled = currentPage >= totalPages;
        }
    }

    window.changeOrdersPage = function (delta) {
        var next = Math.max(1, Math.min(totalPages, currentPage + delta));
        if (next !== currentPage) loadOrdersPage(next);
    };

    window.applyKpiFilter = function (mode) {
        var admSel = document.getElementById('ordersAdmissionFilter');
        if (mode === 'all') {
            if (admSel) admSel.value = 'all';
            var paySel = document.getElementById('ordersPaymentFilter');
            if (paySel) paySel.value = 'all';
        } else if (admSel) {
            admSel.value = mode;
        }
        loadOrdersPage(1);
    };

    // Full & Partial Refund Modal
    window.openRefundModal = function (orderId) {
        var o = window.CNM_ORDERS_MAP[String(orderId)];
        var modal = document.getElementById('cnmRefundModal');
        if (!o || !modal) return;
        var meta = {};
        try { meta = JSON.parse(o.metadata_json || '{}'); } catch (e) {}
        var totalPaise = parseInt(o.amount || 0, 10);
        var alreadyPaise = parseInt(meta.total_refunded_paise || 0, 10);
        var remainingPaise = Math.max(0, totalPaise - alreadyPaise);

        document.getElementById('refund-order-id').value = String(orderId);
        document.getElementById('refund-order-summary').textContent =
            'Order ' + o.order_number + ' · Total ₹' + (totalPaise / 100).toFixed(2)
            + ' · Refundable ₹' + (remainingPaise / 100).toFixed(2);
        document.getElementById('refund-mode').value = 'full';
        document.getElementById('refund-amount-inr').value = (remainingPaise / 100).toFixed(2);
        document.getElementById('refund-amount-inr').setAttribute('data-max-paise', String(remainingPaise));
        document.getElementById('refund-reason').value = 'Admin-initiated refund';
        modal.style.display = 'flex';
    };

    window.refundAndRevokeOrder = function (orderId) {
        window.openRefundModal(orderId);
    };

    window.closeRefundModal = function () {
        var modal = document.getElementById('cnmRefundModal');
        if (modal) modal.style.display = 'none';
    };

    async function submitRefundForm(ev) {
        ev.preventDefault();
        var orderId = document.getElementById('refund-order-id').value;
        var mode = document.getElementById('refund-mode').value;
        var maxPaise = parseInt(document.getElementById('refund-amount-inr').getAttribute('data-max-paise') || '0', 10);
        var amountPaise = mode === 'full'
            ? maxPaise
            : Math.round(parseFloat(document.getElementById('refund-amount-inr').value || '0') * 100);
        var reason = (document.getElementById('refund-reason').value || '').trim() || 'Admin-initiated refund';

        if (!amountPaise || amountPaise <= 0 || amountPaise > maxPaise) {
            showOrderToast('Enter a valid refund amount up to ₹' + (maxPaise / 100).toFixed(2), true);
            return false;
        }

        try {
            var res = await fetch(adminOrderUrl + '/' + encodeURIComponent(orderId) + '/refund', {
                method: 'POST',
                headers: headers(),
                body: JSON.stringify({ amount_paise: amountPaise, reason: reason })
            });
            var data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.error || 'Refund failed');
            window.closeRefundModal();
            showOrderToast(
                (data.is_partial_refund ? 'Partial refund processed (access retained)' : 'Full refund processed & access revoked')
                + (data.credit_note_number ? ' · Credit Note ' + data.credit_note_number : ''),
                false
            );
            loadOrdersPage(currentPage);
        } catch (err) {
            showOrderToast(err.message || 'Refund failed', true);
        }
        return false;
    }

    // Offline Admission, Order Details & Retries
    window.openOfflineAdmitModal = function () {
        var m = document.getElementById('cnmOfflineAdmitModal');
        if (m) m.style.display = 'flex';
    };
    window.closeOfflineAdmitModal = function () {
        var m = document.getElementById('cnmOfflineAdmitModal');
        if (m) m.style.display = 'none';
    };
    window.submitOfflineAdmission = async function (ev) {
        ev.preventDefault();
        var rawStudent = (document.getElementById('off-student-email').value || '').trim();
        var payload = {
            offer_code: document.getElementById('off-offer-code').value,
            payment_mode: document.getElementById('off-payment-mode').value,
            payment_reference: document.getElementById('off-payment-ref').value.trim(),
            buyer_state: document.getElementById('off-buyer-state').value,
            buyer_gstin: document.getElementById('off-buyer-gstin').value.trim().toUpperCase()
        };
        if (/^\d+$/.test(rawStudent)) payload.student_id = parseInt(rawStudent, 10);
        else payload.student_email = rawStudent;

        var res = await fetch(adminOrderUrl + '/offline-admit', { method: 'POST', headers: headers(), body: JSON.stringify(payload) });
        var data = await res.json();
        if (res.ok && data.success) {
            window.closeOfflineAdmitModal();
            showOrderToast('Offline admission recorded (' + data.order_number + ').', false);
            loadOrdersPage(1);
        } else {
            showOrderToast(data.error || 'Could not record offline admission.', true);
        }
        return false;
    };

    window.viewOrderDetailById = function (orderId) {
        var o = window.CNM_ORDERS_MAP[String(orderId)];
        if (!o) return;
        var content = document.getElementById('modal-content');
        content.innerHTML = '<pre>' + esc(JSON.stringify(o, null, 2)) + '</pre>';
        document.getElementById('order-modal').style.display = 'flex';
    };
    window.closeModal = function () {
        var m = document.getElementById('order-modal');
        if (m) m.style.display = 'none';
    };
    window.retryOrder = async function (orderId) {
        var res = await fetch(adminOrderUrl + '/' + orderId + '/retry-admission', { method: 'POST', headers: headers() });
        var d = await res.json();
        showOrderToast(d.success ? 'Admission retry succeeded.' : (d.error || 'Retry failed'), !d.success);
        loadOrdersPage(currentPage);
    };
    window.retryPostProcessing = async function (orderId) {
        var res = await fetch(adminOrderUrl + '/' + orderId + '/retry-post-processing', { method: 'POST', headers: headers() });
        var d = await res.json();
        showOrderToast(d.success ? 'Post-processing requeued.' : (d.error || 'Retry failed'), !d.success);
    };

    window.exportFilteredOrdersCsv = function () {
        window.open('/wp-json/cnm-dashboard/v1/commerce/admin/gst-report?format=json', '_blank');
    };

    // Coupons CRUD
    async function loadCoupons() {
        var tbody = document.getElementById('couponsTableBody');
        if (!tbody) return;
        var res = await fetch('/wp-json/cnm-dashboard/v1/commerce/admin/coupons', { headers: { 'X-WP-Nonce': restNonce } });
        var d = await res.json();
        var list = (d && d.coupons) ? d.coupons : [];
        tbody.innerHTML = list.length ? list.map(function (c) {
            return '<tr><td><strong>' + esc(c.code) + '</strong></td><td>' + esc(c.title) + '</td>'
                + '<td>' + esc(c.discount_type === 'percent' ? (c.discount_value + '%') : ('₹' + (c.discount_value / 100).toFixed(2))) + '</td>'
                + '<td>' + esc(c.redeemed_count || 0) + (c.max_redemptions ? (' / ' + esc(c.max_redemptions)) : '') + '</td>'
                + '<td><span class="badge ' + (Number(c.is_active) ? 'badge-admitted' : 'badge-failed') + '">' + (Number(c.is_active) ? 'Active' : 'Disabled') + '</span></td>'
                + '<td><button type="button" class="btn-sm btn-view" onclick="toggleCoupon(' + c.id + ',' + (Number(c.is_active) ? '0' : '1') + ')">' + (Number(c.is_active) ? 'Disable' : 'Enable') + '</button></td></tr>';
        }).join('') : '<tr><td colspan="6">No coupons created yet.</td></tr>';
    }

    window.toggleCoupon = async function (id, active) {
        await fetch('/wp-json/cnm-dashboard/v1/commerce/admin/coupons/' + id + '/toggle', {
            method: 'POST', headers: headers(), body: JSON.stringify({ is_active: !!active })
        });
        loadCoupons();
    };

    // Fee Instalments
    async function loadInstalments() {
        var tbody = document.getElementById('instalmentsTableBody');
        if (!tbody) return;
        var res = await fetch('/wp-json/cnm-dashboard/v1/commerce/admin/instalments', { headers: { 'X-WP-Nonce': restNonce } });
        var d = await res.json();
        var list = (d && d.instalments) ? d.instalments : [];
        tbody.innerHTML = list.length ? list.map(function (ins) {
            var st = ins.is_overdue && ins.status === 'pending' ? 'overdue' : ins.status;
            return '<tr><td>' + esc(ins.student_name || ('#' + ins.student_id)) + '</td>'
                + '<td>' + esc(ins.plan_title) + ' (' + esc(ins.instalment_no) + '/' + esc(ins.total_instalments) + ')</td>'
                + '<td class="tabular">₹' + esc((parseInt(ins.amount_paise || 0, 10) / 100).toFixed(2)) + '</td>'
                + '<td class="tabular">' + esc(ins.due_date) + '</td>'
                + '<td><span class="badge badge-' + esc(st) + '">' + esc(st) + '</span></td>'
                + '<td>' + (ins.status !== 'paid' ? '<button type="button" class="btn-sm btn-retry" onclick="markInstalmentPaid(' + ins.id + ')">Mark Paid</button>' : esc(ins.payment_reference || 'Paid')) + '</td></tr>';
        }).join('') : '<tr><td colspan="6">No fee instalments scheduled yet.</td></tr>';
    }

    window.markInstalmentPaid = async function (id) {
        await fetch('/wp-json/cnm-dashboard/v1/commerce/admin/instalments/' + id + '/mark-paid', {
            method: 'POST', headers: headers(), body: JSON.stringify({ payment_reference: 'ADM-' + Date.now() })
        });
        showOrderToast('Instalment marked paid.', false);
        loadInstalments();
    };

    // GSTR Report
    async function loadGstrReport(downloadCsv) {
        var from = (document.getElementById('gstrFromDate') || {}).value || '';
        var to = (document.getElementById('gstrToDate') || {}).value || '';
        var url = '/wp-json/cnm-dashboard/v1/commerce/admin/gst-report?format=' + (downloadCsv ? 'csv' : 'json')
            + (from ? '&from=' + encodeURIComponent(from) : '')
            + (to ? '&to=' + encodeURIComponent(to) : '');
        var res = await fetch(url, { headers: { 'X-WP-Nonce': restNonce } });
        var d = await res.json();
        if (!d || !d.success) return;

        if (downloadCsv && d.csv) {
            var blob = new Blob([d.csv], { type: 'text/csv;charset=utf-8;' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = d.filename || 'cnm-gstr-report.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
            showOrderToast('Downloaded GSTR CSV report.', false);
            return;
        }

        var box = document.getElementById('gstrPreviewBox');
        if (box && d.summary) {
            var s = d.summary;
            box.textContent = 'Invoices: ' + s.invoice_count
                + ' | Credit Notes: ' + s.credit_note_count
                + ' | Net Taxable: ₹' + (s.net_taxable_paise / 100).toFixed(2)
                + ' | CGST: ₹' + (s.net_cgst_paise / 100).toFixed(2)
                + ' | SGST: ₹' + (s.net_sgst_paise / 100).toFixed(2)
                + ' | IGST: ₹' + (s.net_igst_paise / 100).toFixed(2);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        // Subtabs
        document.querySelectorAll('.cnm-commerce-subtab').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-subtab');
                document.querySelectorAll('.cnm-commerce-subtab').forEach(function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
                document.querySelectorAll('.cnm-commerce-pane').forEach(function (p) {
                    p.classList.toggle('cnm-u-hidden', p.getAttribute('data-pane') !== target);
                });
                if (target === 'coupons') loadCoupons();
                if (target === 'instalments') loadInstalments();
                if (target === 'gstr') loadGstrReport(false);
            });
        });

        var timer;
        ['ordersSearchInput', 'ordersProgramFilter', 'ordersPaymentFilter', 'ordersAdmissionFilter', 'ordersHideTestToggle'].forEach(function (id) {
            var el = document.getElementById(id);
            if (!el) return;
            var ev = el.type === 'search' ? 'input' : 'change';
            el.addEventListener(ev, function () {
                clearTimeout(timer);
                timer = setTimeout(function () { loadOrdersPage(1); }, 250);
            });
        });

        var refForm = document.getElementById('cnmRefundForm');
        if (refForm) refForm.addEventListener('submit', submitRefundForm);

        var cForm = document.getElementById('cnmCouponForm');
        if (cForm) {
            cForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                var res = await fetch('/wp-json/cnm-dashboard/v1/commerce/admin/coupons', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        code: document.getElementById('coupon-code').value,
                        title: document.getElementById('coupon-title').value,
                        discount_type: document.getElementById('coupon-type').value,
                        discount_value: parseInt(document.getElementById('coupon-value').value || '0', 10),
                        max_redemptions: document.getElementById('coupon-max-redemptions').value || null
                    })
                });
                var d = await res.json();
                showOrderToast(d.success ? 'Coupon saved.' : (d.error || 'Save failed'), !d.success);
                if (d.success) loadCoupons();
            });
        }

        var iForm = document.getElementById('cnmInstalmentForm');
        if (iForm) {
            iForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                var res = await fetch('/wp-json/cnm-dashboard/v1/commerce/admin/instalments', {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({
                        student_id: parseInt(document.getElementById('inst-student-id').value || '0', 10),
                        plan_title: document.getElementById('inst-plan-title').value,
                        total_instalments: parseInt(document.getElementById('inst-count').value || '3', 10),
                        amount_paise: Math.round(parseFloat(document.getElementById('inst-amount-inr').value || '0') * 100),
                        first_due_date: document.getElementById('inst-due-date').value
                    })
                });
                var d = await res.json();
                showOrderToast(d.success ? 'Instalment plan created.' : (d.error || 'Create failed'), !d.success);
                if (d.success) loadInstalments();
            });
        }

        var btnGstrCsv = document.getElementById('btnGstrDownloadCsv');
        var btnGstrRefresh = document.getElementById('btnGstrRefresh');
        if (btnGstrCsv) btnGstrCsv.addEventListener('click', function () { loadGstrReport(true); });
        if (btnGstrRefresh) btnGstrRefresh.addEventListener('click', function () { loadGstrReport(false); });
    });
})();
