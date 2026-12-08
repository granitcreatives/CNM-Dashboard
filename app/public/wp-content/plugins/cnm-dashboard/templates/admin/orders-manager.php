<?php
/**
 * Admin Commerce Orders & Admission Management Template
 *
 * Route: /admin/orders
 * Provides administrative oversight, order detail audit, CSV export, and retry capabilities.
 *
 * @var array  $orders        Enriched list of orders from wp_cnm_orders.
 * @var array  $orderStats    True database summary stats from getAdminOrderSummaryStats().
 * @var string $restNonce     WordPress REST API nonce.
 * @var string $adminOrderUrl REST URL for admin orders.
 */

$orders = is_array($orders ?? null) ? $orders : [];
$activeOffers = is_array($activeOffers ?? null) ? $activeOffers : \CNM\Dashboard\Commerce\OfferCatalog::getActiveOffers();
$indianStates = is_array($indianStates ?? null) ? $indianStates : array_keys(\CNM\Dashboard\Commerce\GstInvoiceService::INDIAN_STATES);
$supplierState = (string) ($supplierState ?? \CNM\Dashboard\Commerce\GstInvoiceService::getSupplierState());
$restNonce = $restNonce ?? wp_create_nonce('wp_rest');
$adminOrderUrl = $adminOrderUrl ?? rest_url('cnm-dashboard/v1/commerce/admin/orders');
$cnmAdminPluginFile = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$cnmAdminTokensVer = is_file(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') : '1.0.0';
$cnmAdminUiVer = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') : '1.0.0';

$formatOrderStatus = static function (string $raw): string {
    $norm = strtolower(trim($raw));
    return match ($norm) {
        'captured'          => 'Captured',
        'admitted'          => 'Admitted',
        'awaiting_checkout' => 'Awaiting Checkout',
        'pending'           => 'Pending',
        'failed'            => 'Failed',
        'completed'         => 'Completed',
        'requeued'          => 'Requeued',
        'processing'        => 'Processing',
        'refunded'          => 'Refunded',
        ''                  => 'Pending',
        default             => ucwords(str_replace('_', ' ', $norm)),
    };
};

$isTestOrderFallback = static function (array $o): bool {
    if (array_key_exists('is_test_order', $o)) {
        return !empty($o['is_test_order']);
    }
    $email = strtolower(trim((string) ($o['student_email'] ?? '')));
    $ordNum = strtoupper(trim((string) ($o['order_number'] ?? '')));
    $offer = strtoupper(trim((string) ($o['offer_code'] ?? '')));
    if (preg_match('/(test|smoke|qa|disposable|example\.com|cnm\.test)/i', $email)) {
        return true;
    }
    if (preg_match('/^(ORD-TEST|SMOKE|QA|RF4B)/i', $ordNum) || preg_match('/^(TEST|SMOKE|QA|RF4B)/i', $offer)) {
        return true;
    }
    return false;
};

// Fallback stats if controller didn't pass $orderStats
$fbTotal = count($orders);
$fbAdmitted = 0;
$fbPending = 0;
$fbFailed = 0;
$fbCaptured = 0;
$fbRevenuePaise = 0;
$testOrdersCount = 0;
$realOrdersCount = 0;
$programOptions = [];
$ordersMap = [];

foreach ($orders as $idx => $o) {
    $isTest = $isTestOrderFallback($o);
    $orders[$idx]['_is_test'] = $isTest;
    if ($isTest) {
        $testOrdersCount++;
    } else {
        $realOrdersCount++;
    }

    $adm = strtolower((string) ($o['admission_status'] ?? 'pending'));
    $pay = strtolower((string) ($o['payment_status'] ?? 'pending'));
    if ($adm === 'admitted') {
        $fbAdmitted++;
    } elseif ($adm === 'failed') {
        $fbFailed++;
    } else {
        $fbPending++;
    }
    if ($pay === 'captured') {
        $fbCaptured++;
        $fbRevenuePaise += (int) ($o['amount'] ?? 0);
    }

    $pCode = strtolower(trim((string) ($o['product_code'] ?? '')));
    if ($pCode !== '') {
        $programOptions[$pCode] = strtoupper($pCode);
    }

    $oid = (string) ($o['id'] ?? '');
    if ($oid !== '') {
        $ordersMap[$oid] = $o;
    }
}
ksort($programOptions);

$stats = is_array($orderStats ?? null) ? $orderStats : [];
$totalOrders = isset($stats['total_orders']) ? (int) $stats['total_orders'] : $fbTotal;
$admittedCount = isset($stats['admitted_count']) ? (int) $stats['admitted_count'] : $fbAdmitted;
$pendingCount = isset($stats['pending_count']) ? (int) $stats['pending_count'] : $fbPending;
$failedCount = isset($stats['failed_count']) ? (int) $stats['failed_count'] : $fbFailed;
$capturedRevenuePaise = isset($stats['captured_revenue_paise']) ? (int) $stats['captured_revenue_paise'] : $fbRevenuePaise;
$admittedPct = $totalOrders > 0 ? (int) round(($admittedCount / $totalOrders) * 100) : 0;
$defaultHideTest = ($realOrdersCount > 0 && $testOrdersCount > 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM Admin — Order &amp; Admission Management</title>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $cnmAdminPluginFile) . '?ver=' . rawurlencode($cnmAdminTokensVer)); ?>">
    <style>
        :root {
            --bg-dark: #070E1B;
            --bg-card: #111A2B;
            --bg-card-alt: #0B1322;
            --border: #23354E;
            --gold: #F2B84B;
            --text-light: #F4F7FC;
            --text-muted: #94A3B8;
            --success: #34D399;
            --warning: #FBBF24;
            --info: #38BDF8;
            --danger: #F87171;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-dark);
            color: var(--text-light);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
        }
        .cnm-orders-shell {
            max-width: 1320px;
            margin: 0 auto;
            padding: 26px 24px 56px;
        }
        .tabular { font-variant-numeric: tabular-nums; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 16px;
            flex-wrap: wrap;
            gap: 16px;
        }
        .header-eyebrow {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 12.5px;
            margin-bottom: 6px;
            flex-wrap: wrap;
        }
        .header-eyebrow a { color: var(--text-muted); text-decoration: none; }
        .header-eyebrow a:hover { color: #fff; }
        h1 { font-size: 25px; font-weight: 800; color: #fff; margin: 0 0 4px 0; letter-spacing: -0.01em; }
        .header-sub { font-size: 13.5px; color: var(--text-muted); }
        .header-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }

        /* 4-Card Full-Width KPI Strip */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        .kpi-card {
            background: linear-gradient(145deg, #111A2B 0%, #0B1322 100%);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 15px 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            cursor: pointer;
            text-align: left;
            color: inherit;
            font-family: inherit;
            transition: border-color 0.16s ease, transform 0.16s ease;
        }
        .kpi-card:hover { border-color: rgba(242, 184, 75, 0.5); transform: translateY(-1px); }
        .kpi-card.is-clear { border-color: rgba(52, 211, 153, 0.30); }
        .kpi-eyebrow { font-size: 10.5px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #9FB0C7; }
        .kpi-val { font-size: 24px; font-weight: 800; color: #F4F7FC; line-height: 1.15; font-variant-numeric: tabular-nums; }
        .kpi-val.is-gold { color: var(--gold); }
        .kpi-val.is-emerald { color: var(--success); }
        .kpi-val.is-amber { color: var(--warning); }
        .kpi-val.is-danger { color: var(--danger); }
        .kpi-sub { font-size: 12px; color: var(--text-muted); font-variant-numeric: tabular-nums; }

        /* Sticky Command Toolbar */
        .orders-toolbar {
            position: sticky;
            top: 8px;
            z-index: 40;
            background: rgba(11, 19, 34, 0.94);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid #2B3B52;
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.32);
        }
        .toolbar-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            flex: 1 1 auto;
        }
        .search-wrap {
            position: relative;
            flex: 1 1 220px;
            min-width: 190px;
        }
        .search-icon {
            position: absolute;
            left: 11px;
            top: 50%;
            transform: translateY(-50%);
            color: #8A99AD;
            pointer-events: none;
            display: inline-flex;
        }
        .orders-search-input {
            width: 100%;
            background: var(--bg-dark);
            border: 1px solid #2B3B52;
            color: #fff;
            border-radius: 8px;
            padding: 7px 12px 7px 34px;
            font-size: 13px;
            min-height: 36px;
        }
        .orders-search-input:focus { outline: none; border-color: var(--gold); }
        .orders-select {
            background: var(--bg-dark);
            border: 1px solid #2B3B52;
            color: #F4F7FC;
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12.5px;
            min-height: 36px;
            cursor: pointer;
        }
        .orders-select:focus { outline: none; border-color: var(--gold); }
        .toggle-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 11px;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid #2B3B52;
            color: #CBD5E1;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            user-select: none;
            min-height: 36px;
        }
        .toggle-pill input { accent-color: var(--gold); cursor: pointer; }

        .btn {
            background: rgba(255, 255, 255, 0.04);
            color: #CBD5E1;
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 8px 14px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.16s ease;
            white-space: nowrap;
        }
        .btn:hover { background: rgba(255, 255, 255, 0.10); color: #fff; border-color: rgba(255, 255, 255, 0.24); }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-gold { background: var(--gold); color: #070E1B; border: none; font-weight: 700; }
        .btn-gold:hover { background: #F5C76B; color: #070E1B; }
        .btn-sm {
            padding: 4px 8px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .btn-view {
            background: rgba(255, 255, 255, 0.04);
            color: #CBD5E1;
            border: 1px solid rgba(255, 255, 255, 0.11);
        }
        .btn-view:hover { background: rgba(255, 255, 255, 0.10); color: #fff; border-color: rgba(255, 255, 255, 0.24); }
        .btn-retry {
            background: rgba(242, 184, 75, 0.14);
            color: var(--gold);
            border: 1px solid rgba(242, 184, 75, 0.36);
            font-weight: 700;
            margin-left: 4px;
        }
        .btn-retry:hover { background: rgba(242, 184, 75, 0.24); color: #FEF3C7; }
        .btn-retry-worker {
            background: rgba(56, 189, 248, 0.14);
            color: #7DD3FC;
            border: 1px solid rgba(56, 189, 248, 0.36);
            font-weight: 700;
            margin-left: 4px;
        }
        .btn-retry-worker:hover { background: rgba(56, 189, 248, 0.24); color: #E0F2FE; }

        /* Table */
        .orders-table-wrapper {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow-x: auto;
        }
        table { width: 100%; border-collapse: collapse; text-align: left; font-size: 12px; }
        th {
            background: rgba(7, 14, 27, 0.7);
            padding: 10px 10px;
            color: #9FB0C7;
            font-weight: 700;
            font-size: 10.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        td {
            padding: 10px 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            color: #CBD5E1;
            vertical-align: middle;
            font-size: 12px;
        }
        .col-order-num {
            font-weight: 700;
            color: #F4F7FC;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 11.5px;
            white-space: nowrap;
        }
        .col-student-cell {
            max-width: 195px;
        }
        .col-student-name {
            font-weight: 700;
            color: #F4F7FC;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .col-student-meta {
            font-size: 11px;
            color: var(--text-muted);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .col-amount, .col-created, .col-actions {
            white-space: nowrap;
        }
        tr:hover td { background: rgba(255, 255, 255, 0.02); }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 7px;
            border-radius: 5px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.02em;
            white-space: nowrap;
        }
        .badge-admitted, .badge-completed, .badge-captured {
            background: rgba(52, 211, 153, 0.14);
            color: var(--success);
            border: 1px solid rgba(52, 211, 153, 0.30);
        }
        .badge-pending, .badge-awaiting_checkout, .badge-requeued, .badge-processing {
            background: rgba(251, 191, 36, 0.14);
            color: var(--warning);
            border: 1px solid rgba(251, 191, 36, 0.30);
        }
        .badge-failed {
            background: rgba(248, 113, 113, 0.14);
            color: var(--danger);
            border: 1px solid rgba(248, 113, 113, 0.32);
        }
        .badge-test {
            background: rgba(148, 163, 184, 0.14);
            color: #9FB0C7;
            border: 1px solid rgba(148, 163, 184, 0.28);
            font-size: 10px;
            text-transform: uppercase;
            margin-left: 5px;
        }

        .pagination-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 14px;
            padding: 12px 16px;
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 12.5px;
            color: var(--text-muted);
        }

        /* Modals & Toast */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(4, 9, 18, 0.8);
            backdrop-filter: blur(4px);
            z-index: 10000;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .modal-card {
            background: #111A2B;
            border: 1px solid #2B3B52;
            border-radius: 12px;
            max-width: 680px;
            width: 100%;
            padding: 24px;
            position: relative;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.6);
        }
        .modal-close {
            position: absolute;
            top: 14px;
            right: 18px;
            background: none;
            border: none;
            color: var(--text-muted);
            font-size: 22px;
            cursor: pointer;
        }
        .modal-close:hover { color: #fff; }
        .order-toast {
            position: fixed;
            right: 20px;
            bottom: 20px;
            max-width: min(420px, calc(100vw - 24px));
            padding: 12px 16px;
            border-radius: 10px;
            background: #111A2B;
            border: 1px solid var(--success);
            color: #ECFDF5;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.5);
            z-index: 12000;
            display: none;
        }
        .order-toast.is-error { border-color: var(--danger); color: #FEE2E2; }

        @media (max-width: 1024px) {
            .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .cnm-orders-shell { padding: 16px 12px 48px; }
            .kpi-grid { grid-template-columns: minmax(0, 1fr); }
            .orders-toolbar { position: static; }
            .orders-select { width: 100%; }
        }
    </style>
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
                    <span style="color: #475569;">|</span>
                    <span style="color: var(--gold); font-weight: 700;">Commerce &amp; Admissions Ledger</span>
                </div>
                <!-- Order & Admission Management -->
                <h1>Order &amp; Admission Management</h1>
                <p class="header-sub">Audit verified payments, inspect student admissions, and retry failed entitlement workers.</p>
            </div>
            <div class="header-actions">
                <button type="button" id="cnmBtnOpenOfflineAdmit" class="btn btn-gold" onclick="openOfflineAdmitModal()">+ Record Offline Admission</button>
                <button type="button" class="btn" onclick="window.location.reload()">↻ Refresh</button>
                <button type="button" id="cnmBtnExportOrdersCsv" class="btn" onclick="exportFilteredOrdersCsv()">Export CSV</button>
            </div>
        </div>

        <!-- Full-Width 4-Card KPI Strip -->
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
                <span class="kpi-val <?php echo $pendingCount > 0 ? 'is-amber' : 'is-emerald'; ?>"><?php echo (int) $pendingCount; ?></span>
                <span class="kpi-sub">Awaiting checkout or capture</span>
            </button>
            <button type="button" class="kpi-card <?php echo $failedCount === 0 ? 'is-clear' : ''; ?>" onclick="applyKpiFilter('failed')">
                <span class="kpi-eyebrow">Admission Exceptions</span>
                <span class="kpi-val <?php echo $failedCount > 0 ? 'is-danger' : 'is-emerald'; ?>">
                    <?php echo $failedCount === 0 ? '✓ 0' : (int) $failedCount; ?>
                </span>
                <span class="kpi-sub"><?php echo $failedCount === 0 ? 'No failed admissions' : 'Needs retry or audit'; ?></span>
            </button>
        </section>

        <!-- Sticky Command Toolbar -->
        <div class="orders-toolbar">
            <div class="toolbar-group">
                <div class="search-wrap">
                    <span class="search-icon" aria-hidden="true">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </span>
                    <input type="search" id="ordersSearchInput" class="orders-search-input" placeholder="Search order #, student name, email, #ID..." aria-label="Search orders">
                </div>
                <select id="ordersProgramFilter" class="orders-select" aria-label="Filter by program">
                    <option value="all">All Programs</option>
                    <?php foreach ($programOptions as $pKey => $pLabel): ?>
                        <option value="<?php echo esc_attr($pKey); ?>"><?php echo esc_html($pLabel); ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="ordersPaymentFilter" class="orders-select" aria-label="Filter by payment status">
                    <option value="all">All Payments</option>
                    <option value="captured">Captured</option>
                    <option value="pending">Pending</option>
                    <option value="refunded">Refunded</option>
                    <option value="disputed">Disputed</option>
                    <option value="failed">Failed</option>
                </select>
                <select id="ordersAdmissionFilter" class="orders-select" aria-label="Filter by admission status">
                    <option value="all">All Admissions</option>
                    <option value="admitted">Admitted</option>
                    <option value="pending">Pending / Awaiting Checkout</option>
                    <option value="revoked">Revoked</option>
                    <option value="failed">Failed</option>
                </select>
                <label class="toggle-pill" title="Hide disposable/smoke-test orders">
                    <input type="checkbox" id="ordersHideTestToggle" <?php echo $defaultHideTest ? 'checked' : ''; ?>>
                    <span>Hide Test Orders (<?php echo (int) $testOrdersCount; ?>)</span>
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
                        <th title="Worker / Post-Processing">Worker</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="ordersTableBody">
                    <?php if (empty($orders)): ?>
                        <tr id="ordersEmptyStaticRow">
                            <td colspan="9" style="text-align: center; padding: 32px; color: var(--text-muted);">
                                No orders registered yet. Orders created via checkout will appear here.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order):
                            $oid = (int) ($order['id'] ?? 0);
                            $meta = !empty($order['metadata_json']) ? json_decode((string) $order['metadata_json'], true) : [];
                            $postProcessing = is_array($meta['post_processing'] ?? null) ? $meta['post_processing'] : [];
                            $postStatus = strtolower((string) ($postProcessing['status'] ?? 'pending'));
                            $postError = $postProcessing['error'] ?? null;
                            $payStatus = strtolower((string) ($order['payment_status'] ?? 'pending'));
                            $admStatus = strtolower((string) ($order['admission_status'] ?? 'pending'));
                            $isTestRow = !empty($order['_is_test']);
                            $hasException = ($admStatus === 'failed' || $postStatus === 'failed' || ($payStatus === 'captured' && $admStatus !== 'admitted'));
                            $studentName = trim((string) ($order['student_name'] ?? ''));
                            $studentEmail = trim((string) ($order['student_email'] ?? ''));
                            $searchTokens = strtolower(implode(' ', [
                                (string) ($order['order_number'] ?? ''),
                                'student #' . ($order['student_id'] ?? ''),
                                $studentName,
                                $studentEmail,
                                (string) ($order['product_code'] ?? ''),
                                (string) ($order['offer_code'] ?? ''),
                                (string) ($order['gateway_order_id'] ?? ''),
                                (string) ($order['gateway_payment_id'] ?? ''),
                            ]));
                        ?>
                            <tr id="order-row-<?php echo esc_attr((string) $oid); ?>"
                                class="cnm-order-row"
                                data-order-id="<?php echo esc_attr((string) $oid); ?>"
                                data-product="<?php echo esc_attr(strtolower((string) ($order['product_code'] ?? ''))); ?>"
                                data-payment="<?php echo esc_attr($payStatus); ?>"
                                data-admission="<?php echo esc_attr($admStatus); ?>"
                                data-is-test="<?php echo $isTestRow ? '1' : '0'; ?>"
                                data-has-exception="<?php echo $hasException ? '1' : '0'; ?>"
                                data-search="<?php echo esc_attr($searchTokens); ?>">
                                <td class="col-order-num tabular">
                                    <?php echo esc_html((string) ($order['order_number'] ?? '')); ?>
                                    <?php if ($isTestRow): ?>
                                        <span class="badge badge-test">Test</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-student-cell">
                                    <?php if ($studentName !== ''): ?>
                                        <div class="col-student-name" title="<?php echo esc_attr($studentName); ?>"><?php echo esc_html($studentName); ?></div>
                                    <?php endif; ?>
                                    <div class="col-student-meta tabular" title="<?php echo esc_attr('Student #' . ($order['student_id'] ?? '') . ($studentEmail !== '' ? ' · ' . $studentEmail : '')); ?>">
                                        Student #<?php echo esc_html((string) ($order['student_id'] ?? '')); ?><?php echo $studentEmail !== '' ? (' &middot; ' . esc_html($studentEmail)) : ''; ?>
                                    </div>
                                </td>
                                <td>
                                    <span style="font-weight: 700; color: var(--gold);"><?php echo esc_html(strtoupper((string) ($order['product_code'] ?? ''))); ?></span>
                                    <div style="color: var(--text-muted); font-size: 11px;"><?php echo esc_html((string) ($order['offer_code'] ?? '')); ?></div>
                                </td>
                                <td class="col-amount tabular" style="font-weight: 600; color: #F4F7FC;">₹<?php echo esc_html(number_format(((int) ($order['amount'] ?? 0)) / 100, 2)); ?></td>
                                <td>
                                    <span class="badge badge-<?php echo esc_attr($payStatus === 'captured' ? 'captured' : ($payStatus === 'failed' ? 'failed' : 'pending')); ?>">
                                        <?php echo esc_html($formatOrderStatus($payStatus)); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo esc_attr($admStatus); ?>">
                                        <?php echo esc_html($formatOrderStatus($admStatus)); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo esc_attr($postStatus); ?>" title="<?php echo esc_attr((string) ($postError ?: '')); ?>">
                                        <?php echo esc_html($formatOrderStatus($postStatus)); ?>
                                    </span>
                                    <?php if ($postError): ?>
                                        <div style="font-size: 10.5px; color: #FCA5A5; max-width: 115px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; margin-top: 2px;" title="<?php echo esc_attr((string) $postError); ?>">
                                            <?php echo esc_html((string) $postError); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="col-created tabular" style="font-size: 11.5px; color: var(--text-muted);"><?php echo esc_html((string) ($order['created_at'] ?? '')); ?></td>
                                <td class="col-actions">
                                    <div style="display: inline-flex; align-items: center; gap: 4px; flex-wrap: nowrap;">
                                        <button type="button" class="btn-sm btn-view" aria-label="<?php echo esc_attr('Inspect order #' . ($order['order_number'] ?? $oid)); ?>" onclick="viewOrderDetailById(<?php echo (int) $oid; ?>)">
                                            Details
                                        </button>
                                        <?php if (in_array($payStatus, ['captured', 'refunded', 'disputed'], true)): ?>
                                            <a href="<?php echo esc_url(home_url('/checkout/invoice/' . rawurlencode((string) ($order['order_number'] ?? '')))); ?>" target="_blank" rel="noopener noreferrer" class="btn-sm btn-view" style="text-decoration: none;">
                                                GST Invoice
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($payStatus === 'captured' && $admStatus === 'admitted'): ?>
                                            <button type="button" class="btn-sm btn-retry" style="border-color: rgba(248,113,113,0.45); color: #FCA5A5;" onclick="refundAndRevokeOrder(<?php echo (int) $oid; ?>)">
                                                Refund &amp; Revoke
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($admStatus === 'failed' || ($payStatus === 'captured' && $admStatus !== 'admitted')): ?>
                                            <button type="button" class="btn-sm btn-retry" onclick="retryOrder(<?php echo (int) $oid; ?>)">
                                                Retry Admission
                                            </button>
                                        <?php elseif ($admStatus === 'admitted' && $postStatus === 'failed'): ?>
                                            <button type="button" class="btn-sm btn-retry btn-retry-worker" onclick="retryPostProcessing(<?php echo (int) $oid; ?>)">
                                                Retry Worker
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="ordersNoMatchRow" style="display: none;">
                            <td colspan="9" style="text-align: center; padding: 28px; color: var(--text-muted);">
                                No orders match your active filters.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Bar -->
        <div id="ordersPaginationBar" class="pagination-bar" style="display: none;">
            <span id="ordersPaginationSummary" class="tabular" aria-live="polite"></span>
            <div style="display: flex; align-items: center; gap: 8px;">
                <button type="button" class="btn btn-sm btn-view" id="ordersPrevBtn" onclick="changeOrdersPage(-1)">&larr; Prev</button>
                <span id="ordersPageIndicator" class="tabular" style="font-weight: 700; color: #F4F7FC;">Page 1 of 1</span>
                <button type="button" class="btn btn-sm btn-view" id="ordersNextBtn" onclick="changeOrdersPage(1)">Next &rarr;</button>
            </div>
        </div>
    </div>

    <!-- Detail Modal -->
    <div id="order-modal" class="modal" role="dialog" aria-modal="true" aria-labelledby="orderModalTitle">
        <div class="modal-card">
            <button type="button" class="modal-close" aria-label="Close audit modal" onclick="closeModal()">&times;</button>
            <h3 id="orderModalTitle" style="margin-bottom: 16px; font-size: 18px; color: #fff;">Order Audit Details</h3>
            <div id="modal-content" style="font-size: 13px; line-height: 1.6; max-height: 440px; overflow-y: auto;"></div>
            <div style="margin-top: 20px; display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn-sm btn-view" onclick="closeModal()">Close</button>
                <button type="button" id="modal-retry-btn" class="btn-sm btn-retry" style="display: none;">Retry Admission</button>
            </div>
        </div>
    </div>

    <!-- Accessible Confirmation Modal -->
    <div id="cnmOrderConfirmModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="cnmOrderConfirmTitle" aria-describedby="cnmOrderConfirmMsg">
        <div class="modal-card" style="max-width: 440px;">
            <h3 id="cnmOrderConfirmTitle" style="margin: 0 0 8px 0; font-size: 17px; color: #F4F7FC;">Confirm Action</h3>
            <p id="cnmOrderConfirmMsg" style="margin: 0 0 18px 0; font-size: 13.5px; color: #BBC7D8; line-height: 1.5;"></p>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" id="cnmOrderConfirmCancel" class="btn btn-sm btn-view">Cancel</button>
                <button type="button" id="cnmOrderConfirmOk" class="btn btn-sm btn-gold">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Record Offline Admission Modal (Verified UPI / NEFT / Cash + GST Tax Invoice) -->
    <div id="cnmOfflineAdmitModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="cnmOfflineModalTitle">
        <div class="modal-card" style="max-width: 520px;">
            <button type="button" class="modal-close" aria-label="Close offline admission modal" onclick="closeOfflineAdmitModal()">&times;</button>
            <h3 id="cnmOfflineModalTitle" style="margin: 0 0 6px; font-size: 18px; color: #F4F7FC;">Record Verified Offline Admission</h3>
            <p style="margin: 0 0 16px; font-size: 13px; color: #94A3B8;">Grant finite 365-day access and generate a sequential GST Tax Invoice (SAC 999293) for verified manual UPI, NEFT, or cash settlement.</p>
            <form id="cnmOfflineAdmitForm" onsubmit="return submitOfflineAdmission(event);" style="display: flex; flex-direction: column; gap: 12px;">
                <div>
                    <label for="off-student-email" style="display: block; font-size: 12px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px;">Student Email (or Numeric User ID)</label>
                    <input type="text" id="off-student-email" required placeholder="student@domain.com or 123" style="width: 100%; min-height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card-alt); color: #F4F7FC;">
                </div>
                <div>
                    <label for="off-offer-code" style="display: block; font-size: 12px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px;">Program Offer</label>
                    <select id="off-offer-code" required style="width: 100%; min-height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card-alt); color: #F4F7FC;">
                        <?php foreach ($activeOffers as $ao): ?>
                            <option value="<?php echo esc_attr((string) $ao['offer_code']); ?>">
                                <?php echo esc_html((string) $ao['title'] . ' — ₹' . number_format(((int) $ao['amount']) / 100, 2)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label for="off-payment-mode" style="display: block; font-size: 12px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px;">Payment Mode</label>
                        <select id="off-payment-mode" style="width: 100%; min-height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card-alt); color: #F4F7FC;">
                            <option value="upi">UPI</option>
                            <option value="neft">NEFT / RTGS</option>
                            <option value="imps">IMPS</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="cash">Cash Receipt</option>
                        </select>
                    </div>
                    <div>
                        <label for="off-payment-ref" style="display: block; font-size: 12px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px;">UTR / Receipt Reference</label>
                        <input type="text" id="off-payment-ref" required placeholder="e.g. UTR429918273" style="width: 100%; min-height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card-alt); color: #F4F7FC;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                    <div>
                        <label for="off-buyer-state" style="display: block; font-size: 12px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px;">Buyer State (GST)</label>
                        <select id="off-buyer-state" style="width: 100%; min-height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card-alt); color: #F4F7FC;">
                            <?php foreach ($indianStates as $st): ?>
                                <option value="<?php echo esc_attr($st); ?>" <?php echo strcasecmp($st, $supplierState) === 0 ? 'selected' : ''; ?>><?php echo esc_html($st); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="off-buyer-gstin" style="display: block; font-size: 12px; font-weight: 700; color: #CBD5E1; margin-bottom: 4px;">Buyer GSTIN (Optional)</label>
                        <input type="text" id="off-buyer-gstin" maxlength="15" placeholder="27AABCU9603R1ZM" style="width: 100%; min-height: 40px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border); background: var(--bg-card-alt); color: #F4F7FC; text-transform: uppercase;">
                    </div>
                </div>
                <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px;">
                    <button type="button" class="btn btn-sm btn-view" onclick="closeOfflineAdmitModal()">Cancel</button>
                    <button type="submit" id="cnmBtnSubmitOfflineAdmit" class="btn btn-sm btn-gold">Verify &amp; Issue GST Invoice</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Non-Blocking Status Toast -->
    <div id="cnmOrderToast" class="order-toast" role="status" aria-live="polite"></div>

    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-ui-primitives.js', $cnmAdminPluginFile) . '?ver=' . rawurlencode($cnmAdminUiVer)); ?>"></script>
    <script>
        const adminOrderUrl = <?php echo wp_json_encode($adminOrderUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const restNonce = <?php echo wp_json_encode($restNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.CNM_ORDERS_MAP = <?php echo wp_json_encode($ordersMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        let ordersPage = 1;
        const ORDERS_PAGE_SIZE = 25;
        let pendingOrderConfirmFn = null;
        let orderToastTimer = null;

        function escapeHtml(val) {
            if (val === null || val === undefined) return '';
            return String(val)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function showOrderToast(msg, isError) {
            if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                window.CNMUI.toast(msg, isError ? 'error' : 'success');
                return;
            }
            const el = document.getElementById('cnmOrderToast');
            if (!el) return;
            el.textContent = msg;
            el.classList.toggle('is-error', !!isError);
            el.style.display = 'block';
            if (orderToastTimer) clearTimeout(orderToastTimer);
            orderToastTimer = setTimeout(() => { el.style.display = 'none'; }, 3800);
        }

        function openOfflineAdmitModal() {
            const modal = document.getElementById('cnmOfflineAdmitModal');
            if (modal) {
                modal.style.display = 'flex';
                const inp = document.getElementById('off-student-email');
                if (inp) inp.focus();
            }
        }

        function closeOfflineAdmitModal() {
            const modal = document.getElementById('cnmOfflineAdmitModal');
            if (modal) modal.style.display = 'none';
        }

        async function submitOfflineAdmission(ev) {
            ev.preventDefault();
            const rawStudent = (document.getElementById('off-student-email')?.value || '').trim();
            const offerCode = document.getElementById('off-offer-code')?.value || '';
            const paymentMode = document.getElementById('off-payment-mode')?.value || 'upi';
            const paymentRef = (document.getElementById('off-payment-ref')?.value || '').trim();
            const buyerState = document.getElementById('off-buyer-state')?.value || '';
            const buyerGstin = (document.getElementById('off-buyer-gstin')?.value || '').trim().toUpperCase();
            const btn = document.getElementById('cnmBtnSubmitOfflineAdmit');

            const payload = {
                offer_code: offerCode,
                payment_mode: paymentMode,
                payment_reference: paymentRef,
                buyer_state: buyerState,
                buyer_gstin: buyerGstin
            };
            if (/^\d+$/.test(rawStudent)) {
                payload.student_id = parseInt(rawStudent, 10);
            } else {
                payload.student_email = rawStudent;
            }

            if (btn) btn.disabled = true;
            try {
                const res = await fetch(`${adminOrderUrl}/offline-admit`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    closeOfflineAdmitModal();
                    showOrderToast(`Offline admission verified (${data.order_number}${data.invoice_number ? ' · Invoice ' + data.invoice_number : ''}). Reloading...`, false);
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    showOrderToast(data.error || 'Could not record offline admission.', true);
                }
            } catch (err) {
                showOrderToast('Network error: ' + err.message, true);
            } finally {
                if (btn) btn.disabled = false;
            }
            return false;
        }

        async function refundAndRevokeOrder(orderId) {
            let reason = 'Admin-initiated refund';
            if (!window.__auto_confirm && window.CNMUI && typeof window.CNMUI.prompt === 'function') {
                const entered = await window.CNMUI.prompt(
                    `Enter audit reason for refunding Order #${orderId}, revoking student entitlement, and issuing a GST Credit Note:`,
                    { title: 'Refund & Revoke Entitlement', placeholder: 'e.g. Student requested 7-day refund', defaultValue: 'Requested within 7-day refund policy', confirmText: 'Refund & Revoke', cancelText: 'Cancel' }
                );
                if (entered === null) return;
                if (entered.trim()) reason = entered.trim();
            } else if (!window.__auto_confirm && window.CNMUI && typeof window.CNMUI.confirm === 'function') {
                const ok = await window.CNMUI.confirm(
                    `Refund Order #${orderId}, revoke entitlements immediately, and issue a GST Credit Note?`,
                    { title: 'Confirm Refund & Revoke', tone: 'danger', confirmText: 'Refund & Revoke', cancelText: 'Cancel' }
                );
                if (!ok) return;
            }

            try {
                const res = await fetch(`${adminOrderUrl}/${encodeURIComponent(orderId)}/refund`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify({ reason: reason })
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    showOrderToast(`Order refunded & access revoked${data.credit_note_number ? ' (Credit Note ' + data.credit_note_number + ')' : ''}. Reloading...`, false);
                    setTimeout(() => window.location.reload(), 800);
                } else {
                    showOrderToast('Refund failed: ' + (data.error || 'Unknown error'), true);
                }
            } catch (err) {
                showOrderToast('Refund request failed: ' + err.message, true);
            }
        }

        function openOrderConfirm(title, message, okLabel, onConfirm) {
            if (window.__auto_confirm) {
                if (typeof onConfirm === 'function') onConfirm();
                return;
            }
            const modal = document.getElementById('cnmOrderConfirmModal');
            if (!modal) {
                if (typeof onConfirm === 'function') onConfirm();
                return;
            }
            document.getElementById('cnmOrderConfirmTitle').textContent = title || 'Confirm Action';
            document.getElementById('cnmOrderConfirmMsg').textContent = message || '';
            document.getElementById('cnmOrderConfirmOk').textContent = okLabel || 'Confirm';
            pendingOrderConfirmFn = onConfirm;
            modal.style.display = 'flex';
            document.getElementById('cnmOrderConfirmCancel').focus();
        }

        function closeOrderConfirm() {
            const modal = document.getElementById('cnmOrderConfirmModal');
            if (modal) modal.style.display = 'none';
            pendingOrderConfirmFn = null;
        }

        function getFilteredOrderRows() {
            const rows = Array.from(document.querySelectorAll('.cnm-order-row'));
            const q = (document.getElementById('ordersSearchInput')?.value || '').trim().toLowerCase();
            const prog = document.getElementById('ordersProgramFilter')?.value || 'all';
            const pay = document.getElementById('ordersPaymentFilter')?.value || 'all';
            const adm = document.getElementById('ordersAdmissionFilter')?.value || 'all';
            const hideTest = !!(document.getElementById('ordersHideTestToggle')?.checked) && !q;

            return rows.filter(r => {
                const isTest = r.getAttribute('data-is-test') === '1';
                const hasEx = r.getAttribute('data-has-exception') === '1';
                if (hideTest && isTest && !hasEx) return false;
                if (prog !== 'all' && r.getAttribute('data-product') !== prog) return false;
                if (pay !== 'all' && r.getAttribute('data-payment') !== pay) return false;
                if (adm !== 'all') {
                    const rAdm = r.getAttribute('data-admission') || '';
                    if (adm === 'pending') {
                        if (rAdm === 'admitted' || rAdm === 'failed') return false;
                    } else if (rAdm !== adm) {
                        return false;
                    }
                }
                if (q && (r.getAttribute('data-search') || '').indexOf(q) === -1) return false;
                return true;
            });
        }

        function renderOrdersPage() {
            const allRows = Array.from(document.querySelectorAll('.cnm-order-row'));
            const noMatchRow = document.getElementById('ordersNoMatchRow');
            const pagBar = document.getElementById('ordersPaginationBar');
            const pagSummary = document.getElementById('ordersPaginationSummary');
            const pagInd = document.getElementById('ordersPageIndicator');
            const prevBtn = document.getElementById('ordersPrevBtn');
            const nextBtn = document.getElementById('ordersNextBtn');

            if (allRows.length === 0) {
                if (pagBar) pagBar.style.display = 'none';
                return;
            }

            const matched = getFilteredOrderRows();
            const totalMatched = matched.length;
            const totalPages = Math.max(1, Math.ceil(totalMatched / ORDERS_PAGE_SIZE));
            if (ordersPage > totalPages) ordersPage = totalPages;

            const startIdx = (ordersPage - 1) * ORDERS_PAGE_SIZE;
            const visibleSet = new Set(matched.slice(startIdx, startIdx + ORDERS_PAGE_SIZE));

            allRows.forEach(r => {
                r.style.display = visibleSet.has(r) ? '' : 'none';
            });

            if (noMatchRow) {
                noMatchRow.style.display = totalMatched === 0 ? '' : 'none';
            }

            if (pagBar) {
                if (totalMatched === 0) {
                    pagBar.style.display = 'none';
                } else {
                    pagBar.style.display = 'flex';
                    const showFrom = startIdx + 1;
                    const showTo = Math.min(totalMatched, startIdx + ORDERS_PAGE_SIZE);
                    if (pagSummary) pagSummary.textContent = `Showing ${showFrom}–${showTo} of ${totalMatched} orders`;
                    if (pagInd) pagInd.textContent = `Page ${ordersPage} of ${totalPages}`;
                    if (prevBtn) prevBtn.disabled = (ordersPage <= 1);
                    if (nextBtn) nextBtn.disabled = (ordersPage >= totalPages);
                }
            }
        }

        function changeOrdersPage(delta) {
            ordersPage = Math.max(1, ordersPage + delta);
            renderOrdersPage();
        }

        function applyKpiFilter(mode) {
            const admSel = document.getElementById('ordersAdmissionFilter');
            const paySel = document.getElementById('ordersPaymentFilter');
            const progSel = document.getElementById('ordersProgramFilter');
            const searchEl = document.getElementById('ordersSearchInput');
            if (mode === 'all') {
                if (admSel) admSel.value = 'all';
                if (paySel) paySel.value = 'all';
                if (progSel) progSel.value = 'all';
                if (searchEl) searchEl.value = '';
            } else if (admSel) {
                admSel.value = mode;
            }
            ordersPage = 1;
            renderOrdersPage();
        }

        function csvSafeCell(val) {
            let s = String(val === null || val === undefined ? '' : val);
            if (/^[=+\-@\t\r]/.test(s)) s = "'" + s;
            return '"' + s.replace(/"/g, '""') + '"';
        }

        function exportFilteredOrdersCsv() {
            const matched = getFilteredOrderRows();
            if (!matched.length) {
                showOrderToast('No filtered orders to export.', true);
                return;
            }
            const headers = ['Order Number', 'Student ID', 'Student Name', 'Student Email', 'Program', 'Offer', 'Amount (INR)', 'Payment Status', 'Admission Status', 'Created (UTC)'];
            const lines = [headers.map(csvSafeCell).join(',')];
            matched.forEach(r => {
                const oid = r.getAttribute('data-order-id');
                const o = (window.CNM_ORDERS_MAP && window.CNM_ORDERS_MAP[oid]) ? window.CNM_ORDERS_MAP[oid] : null;
                if (!o) return;
                lines.push([
                    o.order_number || '',
                    o.student_id || '',
                    o.student_name || '',
                    o.student_email || '',
                    (o.product_code || '').toUpperCase(),
                    o.offer_code || '',
                    ((parseInt(o.amount || 0, 10) / 100).toFixed(2)),
                    o.payment_status || '',
                    o.admission_status || '',
                    o.created_at || ''
                ].map(csvSafeCell).join(','));
            });
            const blob = new Blob([lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'cnm-orders-export.csv';
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            showOrderToast(`Exported ${matched.length} order(s) to CSV.`, false);
        }

        function viewOrderDetailById(orderId) {
            const order = window.CNM_ORDERS_MAP ? window.CNM_ORDERS_MAP[String(orderId)] : null;
            if (!order) {
                showOrderToast('Order details not found in snapshot.', true);
                return;
            }
            viewOrderDetail(order);
        }

        function viewOrderDetail(order) {
            const content = document.getElementById('modal-content');
            let metaHtml = '';
            try {
                const meta = JSON.parse(order.metadata_json || '{}');
                metaHtml = '<pre style="background: rgba(0,0,0,0.35); padding: 10px; border-radius: 6px; overflow-x: auto; margin-top: 8px; font-size: 11px; color: #CBD5E1;">' + escapeHtml(JSON.stringify(meta, null, 2)) + '</pre>';
            } catch (e) {
                metaHtml = '<p style="color: var(--text-muted);">None</p>';
            }

            const studentLabel = order.student_name
                ? `${escapeHtml(order.student_name)} (#${escapeHtml(order.student_id)})${order.student_email ? ' · ' + escapeHtml(order.student_email) : ''}`
                : `Student #${escapeHtml(order.student_id)}`;

            content.innerHTML = `
                <div style="display: grid; grid-template-columns: 150px 1fr; gap: 8px; margin-bottom: 12px;">
                    <strong style="color: var(--text-muted);">Order Number:</strong> <span class="tabular">${escapeHtml(order.order_number)}</span>
                    <strong style="color: var(--text-muted);">Student:</strong> <span>${studentLabel}</span>
                    <strong style="color: var(--text-muted);">Program / Offer:</strong> <span>${escapeHtml((order.product_code || '').toUpperCase())} (${escapeHtml(order.offer_code || '')})</span>
                    <strong style="color: var(--text-muted);">Authoritative Amount:</strong> <span class="tabular">₹${escapeHtml(((parseInt(order.amount || 0, 10)) / 100).toFixed(2))} ${escapeHtml(order.currency || 'INR')}</span>
                    <strong style="color: var(--text-muted);">Gateway Order ID:</strong> <span class="tabular">${escapeHtml(order.gateway_order_id || '—')}</span>
                    <strong style="color: var(--text-muted);">Gateway Payment ID:</strong> <span class="tabular">${escapeHtml(order.gateway_payment_id || '—')}</span>
                    <strong style="color: var(--text-muted);">Payment Status:</strong> <span>${escapeHtml(order.payment_status)}</span>
                    <strong style="color: var(--text-muted);">Admission Status:</strong> <span>${escapeHtml(order.admission_status)}</span>
                    <strong style="color: var(--text-muted);">Admission Error:</strong> <span style="color: #FCA5A5;">${escapeHtml(order.admission_error || 'None')}</span>
                </div>
                <strong style="color: var(--text-muted);">Offer Snapshot Metadata:</strong>
                ${metaHtml}
            `;

            const retryBtn = document.getElementById('modal-retry-btn');
            if (order.admission_status === 'failed' || (order.payment_status === 'captured' && order.admission_status !== 'admitted')) {
                retryBtn.style.display = 'inline-flex';
                retryBtn.onclick = () => retryOrder(order.id);
            } else {
                retryBtn.style.display = 'none';
            }

            document.getElementById('order-modal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('order-modal').style.display = 'none';
        }

        function retryOrder(orderId) {
            openOrderConfirm(
                'Retry Admission Processing?',
                `Retry admission processing and entitlement grant for order #${orderId}?`,
                'Retry Admission',
                async () => {
                    try {
                        const res = await fetch(`${adminOrderUrl}/${encodeURIComponent(orderId)}/retry-admission`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': restNonce
                            }
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            showOrderToast('Admission retry succeeded! Reloading...', false);
                            setTimeout(() => window.location.reload(), 600);
                        } else {
                            showOrderToast('Admission retry failed: ' + (data.error || 'Unknown error'), true);
                        }
                    } catch (err) {
                        showOrderToast('Request failed: ' + err.message, true);
                    }
                }
            );
        }

        function retryPostProcessing(orderId) {
            openOrderConfirm(
                'Retry Post-Processing Worker?',
                `Retry the post-processing admission worker for order #${orderId}?`,
                'Retry Worker',
                async () => {
                    try {
                        const res = await fetch(`${adminOrderUrl}/${encodeURIComponent(orderId)}/retry-post-processing`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': restNonce
                            }
                        });
                        const data = await res.json();
                        if (res.ok && data.success) {
                            showOrderToast('Post-processing retry scheduled (' + (data.worker_status || 'requeued') + '). Reloading...', false);
                            setTimeout(() => window.location.reload(), 600);
                        } else {
                            showOrderToast('Post-processing retry failed: ' + (data.error || 'Unknown error'), true);
                        }
                    } catch (err) {
                        showOrderToast('Request failed: ' + err.message, true);
                    }
                }
            );
        }

        document.addEventListener('DOMContentLoaded', () => {
            ['ordersSearchInput', 'ordersProgramFilter', 'ordersPaymentFilter', 'ordersAdmissionFilter', 'ordersHideTestToggle'].forEach(id => {
                const el = document.getElementById(id);
                if (!el) return;
                const ev = (el.tagName === 'INPUT' && el.type === 'search') ? 'input' : 'change';
                el.addEventListener(ev, () => { ordersPage = 1; renderOrdersPage(); });
            });

            const cCancel = document.getElementById('cnmOrderConfirmCancel');
            const cOk = document.getElementById('cnmOrderConfirmOk');
            const cModal = document.getElementById('cnmOrderConfirmModal');
            if (cCancel) cCancel.addEventListener('click', closeOrderConfirm);
            if (cOk) {
                cOk.addEventListener('click', () => {
                    const fn = pendingOrderConfirmFn;
                    closeOrderConfirm();
                    if (typeof fn === 'function') fn();
                });
            }
            if (cModal) cModal.addEventListener('click', (e) => { if (e.target === cModal) closeOrderConfirm(); });
            const oModal = document.getElementById('order-modal');
            if (oModal) oModal.addEventListener('click', (e) => { if (e.target === oModal) closeModal(); });

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    if (cModal && cModal.style.display === 'flex') closeOrderConfirm();
                    if (oModal && oModal.style.display === 'flex') closeModal();
                }
            });

            renderOrdersPage();
        });
    </script>
</body>
</html>
