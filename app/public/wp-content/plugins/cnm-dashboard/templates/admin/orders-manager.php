<?php
/**
 * Admin Commerce Orders, Refunds, Coupons, Instalments & GSTR Management Template
 *
 * Route: /admin/orders
 */

$orders = is_array($orders ?? null) ? $orders : [];
$pagination = is_array($pagination ?? null) ? $pagination : ['page' => 1, 'per_page' => 50, 'total' => count($orders), 'total_pages' => 1];
$activeOffers = is_array($activeOffers ?? null) ? $activeOffers : \CNM\Dashboard\Commerce\OfferCatalog::getActiveOffers();
$indianStates = is_array($indianStates ?? null) ? $indianStates : array_keys(\CNM\Dashboard\Commerce\GstInvoiceService::INDIAN_STATES);
$supplierState = (string) ($supplierState ?? \CNM\Dashboard\Commerce\GstInvoiceService::getSupplierState());
$restNonce = $restNonce ?? wp_create_nonce('wp_rest');
$adminOrderUrl = $adminOrderUrl ?? rest_url('cnm-dashboard/v1/commerce/admin/orders');

$stats = is_array($orderStats ?? null) ? $orderStats : [];
$totalOrders = (int) ($stats['total_orders'] ?? count($orders));
$admittedCount = (int) ($stats['admitted_count'] ?? 0);
$pendingCount = (int) ($stats['pending_count'] ?? 0);
$failedCount = (int) ($stats['failed_count'] ?? 0);
$capturedRevenuePaise = (int) ($stats['captured_revenue_paise'] ?? 0);
$admittedPct = $totalOrders > 0 ? (int) round(($admittedCount / $totalOrders) * 100) : 0;

$ordersMap = [];
foreach ($orders as $o) {
    if (!empty($o['id'])) {
        $ordersMap[(string) $o['id']] = $o;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM Admin — Order, Refund, Coupon &amp; GST Management</title>
    <?php
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/admin-orders.css', 'cnm-admin-orders');
    ?>
</head>
<body>
<?php
$activeTab = 'orders';
include __DIR__ . '/nav-header.php';
?>
    <div class="cnm-orders-shell container">
        <div class="header">
            <div>
                <div class="header-eyebrow">
                    <a href="<?php echo esc_url(site_url('/admin')); ?>">&larr; Admin Portal</a>
                    <span>|</span>
                    <span>Commerce, Refunds, Instalments &amp; GST Ledger</span>
                </div>
                <h1>Order & Admission Management</h1>
                <p class="header-sub">Audit verified payments, process full/partial refunds with GST credit notes, manage coupons &amp; instalments.</p>
            </div>
            <div class="header-actions">
                <button type="button" id="cnmBtnOpenOfflineAdmit" class="btn btn-gold" onclick="openOfflineAdmitModal()">+ Record Offline Admission</button>
                <button type="button" class="btn" onclick="window.location.reload()">Refresh</button>
            </div>
        </div>

        <section class="kpi-grid" aria-label="Order & Admission Summary">
            <button type="button" class="kpi-card" onclick="applyKpiFilter('all')">
                <span class="kpi-eyebrow">Total Orders</span>
                <span class="kpi-val is-gold"><?php echo (int) $totalOrders; ?></span>
                <span class="kpi-sub">₹<?php echo esc_html(number_format($capturedRevenuePaise / 100, 2)); ?> verified captured</span>
            </button>
            <button type="button" class="kpi-card" onclick="applyKpiFilter('admitted')">
                <span class="kpi-eyebrow">Verified Admitted</span>
                <span class="kpi-val is-emerald"><?php echo (int) $admittedCount; ?></span>
                <span class="kpi-sub"><?php echo (int) $admittedPct; ?>% of orders admitted</span>
            </button>
            <button type="button" class="kpi-card" onclick="applyKpiFilter('pending')">
                <span class="kpi-eyebrow">Pending / Incomplete</span>
                <span class="kpi-val is-amber"><?php echo (int) $pendingCount; ?></span>
                <span class="kpi-sub">Awaiting checkout or capture</span>
            </button>
            <button type="button" class="kpi-card" onclick="applyKpiFilter('failed')">
                <span class="kpi-eyebrow">Admission Exceptions</span>
                <span class="kpi-val <?php echo $failedCount > 0 ? 'is-danger' : 'is-emerald'; ?>"><?php echo (int) $failedCount; ?></span>
                <span class="kpi-sub"><?php echo $failedCount === 0 ? 'No failed admissions' : 'Needs retry or audit'; ?></span>
            </button>
        </section>

        <nav class="cnm-commerce-subtabs" aria-label="Commerce Sections">
            <button type="button" class="cnm-commerce-subtab is-active" data-subtab="orders">Orders Ledger (<?php echo (int) $pagination['total']; ?>)</button>
            <button type="button" class="cnm-commerce-subtab" data-subtab="coupons">Coupons &amp; Discounts</button>
            <button type="button" class="cnm-commerce-subtab" data-subtab="instalments">Fee Instalments</button>
            <button type="button" class="cnm-commerce-subtab" data-subtab="gstr">GSTR Tax Report</button>
        </nav>

        <section class="cnm-commerce-pane" data-pane="orders">
            <div class="orders-toolbar">
                <div class="toolbar-group">
                    <div class="search-wrap">
                        <span class="search-icon" aria-hidden="true">&#128269;</span>
                        <input type="search" id="ordersSearchInput" class="orders-search-input" placeholder="Search order #, student name, email, #ID..." aria-label="Search orders">
                    </div>
                    <select id="ordersProgramFilter" class="orders-select" aria-label="Filter by program">
                        <option value="all">All Programs</option>
                        <option value="reconnect">RECONNECT</option>
                        <option value="reinforce">REINFORCE</option>
                        <option value="refocus">REFOCUS</option>
                        <option value="rewire">REWIRE</option>
                        <option value="rise">RISE</option>
                        <option value="full_cnm">FULL_CNM</option>
                    </select>
                    <select id="ordersPaymentFilter" class="orders-select" aria-label="Filter by payment status">
                        <option value="all">All Payments</option>
                        <option value="captured">Captured</option>
                        <option value="partially_refunded">Partially Refunded</option>
                        <option value="pending">Pending</option>
                        <option value="refunded">Refunded</option>
                        <option value="disputed">Disputed</option>
                        <option value="failed">Failed</option>
                    </select>
                    <select id="ordersAdmissionFilter" class="orders-select" aria-label="Filter by admission status">
                        <option value="all">All Admissions</option>
                        <option value="admitted">Admitted</option>
                        <option value="pending">Pending</option>
                        <option value="revoked">Revoked</option>
                        <option value="failed">Failed</option>
                    </select>
                    <label class="toggle-pill">
                        <input type="checkbox" id="ordersHideTestToggle">
                        <span>Hide Test Orders</span>
                    </label>
                </div>
            </div>

            <div class="orders-table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Student</th>
                            <th>Product / Offer</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Admission</th>
                            <th>Worker / Post-Processing</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ordersTableBody">
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="9">No orders registered yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($orders as $order):
                                $oid = (int) ($order['id'] ?? 0);
                                $payStatus = strtolower((string) ($order['payment_status'] ?? 'pending'));
                                $admStatus = strtolower((string) ($order['admission_status'] ?? 'pending'));
                                $workerStatus = strtolower((string) ($order['worker_status'] ?? 'logged'));
                            ?>
                                <tr id="order-row-<?php echo esc_attr((string) $oid); ?>" class="cnm-order-row" data-order-id="<?php echo esc_attr((string) $oid); ?>">
                                    <td class="tabular"><?php echo esc_html((string) ($order['order_number'] ?? '')); ?></td>
                                    <td>
                                        <div><strong><?php echo esc_html((string) ($order['student_name'] ?? ('Student #' . ($order['student_id'] ?? '')))); ?></strong></div>
                                        <div class="col-student-meta">#<?php echo esc_html((string) ($order['student_id'] ?? '')); ?></div>
                                    </td>
                                    <td><strong><?php echo esc_html(strtoupper((string) ($order['product_code'] ?? ''))); ?></strong></td>
                                    <td class="tabular">₹<?php echo esc_html(number_format(((int) ($order['amount'] ?? 0)) / 100, 2)); ?></td>
                                    <td><span class="badge badge-<?php echo esc_attr($payStatus); ?>"><?php echo esc_html($payStatus); ?></span></td>
                                    <td><span class="badge badge-<?php echo esc_attr($admStatus); ?>"><?php echo esc_html($admStatus); ?></span></td>
                                    <td><span class="badge badge-<?php echo esc_attr($workerStatus); ?>"><?php echo esc_html($workerStatus); ?></span></td>
                                    <td class="tabular"><?php echo esc_html((string) ($order['created_at'] ?? '')); ?></td>
                                    <td>
                                        <div class="toolbar-group">
                                            <button type="button" class="btn-sm btn-view" aria-label="<?php echo esc_attr('Details for order #' . ($order['order_number'] ?? $oid)); ?>" onclick="viewOrderDetailById(<?php echo (int) $oid; ?>)">Details</button>
                                            <?php if ($admStatus === 'admitted' && !in_array($workerStatus, ['completed', 'logged'], true)): ?>
                                                <button type="button" class="btn-sm btn-retry" onclick="retryPostProcessing(<?php echo (int) $oid; ?>)">Retry Worker</button>
                                            <?php endif; ?>
                                            <?php if (in_array($payStatus, ['captured', 'partially_refunded', 'refunded', 'disputed'], true)): ?>
                                                <a href="<?php echo esc_url(home_url('/checkout/invoice/' . rawurlencode((string) ($order['order_number'] ?? '')))); ?>" target="_blank" rel="noopener noreferrer" class="btn-sm btn-view">GST Invoice</a>
                                            <?php endif; ?>
                                            <?php if (in_array($payStatus, ['captured', 'partially_refunded'], true) && $admStatus !== 'revoked'): ?>
                                                <button type="button" class="btn-sm btn-retry" onclick="openRefundModal(<?php echo (int) $oid; ?>)">Refund</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div id="ordersPaginationBar" class="pagination-bar">
                <span id="ordersPaginationSummary" class="tabular" aria-live="polite">
                    Total orders: <?php echo (int) $pagination['total']; ?> (SQL paginated, 50/page)
                </span>
                <div class="toolbar-group">
                    <button type="button" class="btn btn-sm btn-view" id="ordersPrevBtn" onclick="changeOrdersPage(-1)">&larr; Prev</button>
                    <span id="ordersPageIndicator" class="tabular">Page <?php echo (int) $pagination['page']; ?> of <?php echo (int) $pagination['total_pages']; ?></span>
                    <button type="button" class="btn btn-sm btn-view" id="ordersNextBtn" onclick="changeOrdersPage(1)">Next &rarr;</button>
                </div>
            </div>
        </section>

        <?php include __DIR__ . '/partials/orders-commerce-panels.php'; ?>
    </div>

    <!-- Detail Modal -->
    <div id="order-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="orderModalTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" aria-label="Close audit modal" onclick="closeModal()">&times;</button>
            <h3 id="orderModalTitle">Order Audit Details</h3>
            <div id="modal-content"></div>
        </div>
    </div>

    <!-- Offline Admission Modal -->
    <div id="cnmOfflineAdmitModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="cnmOfflineModalTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" aria-label="Close offline admission modal" onclick="closeOfflineAdmitModal()">&times;</button>
            <h3 id="cnmOfflineModalTitle">Record Verified Offline Admission</h3>
            <form id="cnmOfflineAdmitForm" onsubmit="return submitOfflineAdmission(event);" class="cnm-form-grid">
                <input type="text" id="off-student-email" class="cnm-orders-input" required placeholder="Student Email or ID" aria-label="Student Email or ID">
                <select id="off-offer-code" class="orders-select" required aria-label="Program Offer">
                    <?php foreach ($activeOffers as $ao): ?>
                        <option value="<?php echo esc_attr((string) $ao['offer_code']); ?>"><?php echo esc_html((string) $ao['title']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="off-payment-mode" class="orders-select" aria-label="Payment Mode">
                    <option value="upi">UPI</option>
                    <option value="neft">NEFT / RTGS</option>
                    <option value="imps">IMPS</option>
                    <option value="cash">Cash</option>
                </select>
                <input type="text" id="off-payment-ref" class="cnm-orders-input" required placeholder="UTR / Receipt Reference" aria-label="UTR Reference">
                <select id="off-buyer-state" class="orders-select" aria-label="Buyer State">
                    <?php foreach ($indianStates as $st): ?>
                        <option value="<?php echo esc_attr($st); ?>" <?php echo strcasecmp($st, $supplierState) === 0 ? 'selected' : ''; ?>><?php echo esc_html($st); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" id="off-buyer-gstin" class="cnm-orders-input" maxlength="15" placeholder="Buyer GSTIN (Optional)" aria-label="Buyer GSTIN">
                <button type="submit" id="cnmBtnSubmitOfflineAdmit" class="btn btn-gold">Verify &amp; Issue GST Invoice</button>
            </form>
        </div>
    </div>

    <div id="cnmOrderToast" class="order-toast" role="status" aria-live="polite"></div>

    <div id="cnm-orders-bootstrap"
         hidden
         data-admin-order-url="<?php echo esc_attr($adminOrderUrl); ?>"
         data-nonce="<?php echo esc_attr($restNonce); ?>"
         data-retry-post-processing="retryPostProcessing"
         data-page="<?php echo (int) $pagination['page']; ?>"
         data-total-pages="<?php echo (int) $pagination['total_pages']; ?>"
         data-orders-map="<?php echo esc_attr(wp_json_encode($ordersMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"></div>

    <?php
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
    cnm_enqueue_print_script('js/admin-orders.js', 'cnm-admin-orders');
    ?>
</body>
</html>
