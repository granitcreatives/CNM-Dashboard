<?php
/**
 * Admin Commerce Orders & Admission Management Template
 *
 * Route: /admin/orders
 * Provides administrative oversight, order detail audit, and retry capabilities for admissions.
 *
 * @var array  $orders        List of orders from wp_cnm_orders.
 * @var string $restNonce     WordPress REST API nonce.
 * @var string $adminOrderUrl REST URL for admin orders.
 */

$totalOrders = count($orders);
$admittedCount = 0;
$pendingCount = 0;
$failedCount = 0;

foreach ($orders as $o) {
    if ($o['admission_status'] === 'admitted') $admittedCount++;
    elseif ($o['admission_status'] === 'failed') $failedCount++;
    else $pendingCount++;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM LMS — Commercial Orders & Admission Management</title>
    <style>
        :root {
            --bg-dark: #0b1120;
            --bg-card: #1e293b;
            --border: rgba(255, 255, 255, 0.1);
            --gold: #D6AF36;
            --text-light: #f1f5f9;
            --text-muted: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-dark);
            color: var(--text-light);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 24px 20px;
        }
        .container { max-width: 1320px; margin: 0 auto; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 24px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 16px;
            flex-wrap: wrap;
            gap: 16px;
        }
        .breadcrumbs { font-size: 13px; color: var(--text-muted); margin-bottom: 6px; }
        .breadcrumbs a { color: var(--text-muted); text-decoration: none; }
        .breadcrumbs a:hover { color: #fff; }
        h1 { font-size: 24px; font-weight: 800; color: #fff; }
        .stats-bar { display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap; }
        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 12px 18px;
            min-width: 140px;
        }
        .stat-label { font-size: 11px; text-transform: uppercase; color: var(--text-muted); }
        .stat-val { font-size: 22px; font-weight: 800; color: #fff; margin-top: 2px; }
        
        .orders-table-wrapper {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            overflow-x: auto;
        }
        table { width: 100%; border-collapse: collapse; text-align: left; font-size: 13px; }
        th { background: rgba(0,0,0,0.3); padding: 12px 16px; color: var(--text-muted); font-weight: 600; border-bottom: 1px solid var(--border); }
        td { padding: 12px 16px; border-bottom: 1px solid rgba(255,255,255,0.05); color: #cbd5e1; }
        tr:hover td { background: rgba(255,255,255,0.02); }
        
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-admitted { background: rgba(16,185,129,0.15); color: var(--success); border: 1px solid rgba(16,185,129,0.3); }
        .badge-pending { background: rgba(245,158,11,0.15); color: var(--warning); border: 1px solid rgba(245,158,11,0.3); }
        .badge-failed { background: rgba(239,68,68,0.15); color: var(--danger); border: 1px solid rgba(239,68,68,0.3); }
        .badge-captured { background: rgba(16,185,129,0.1); color: #6ee7b7; }
        
        .btn-sm {
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            text-decoration: none;
            display: inline-block;
        }
        .btn-view { background: rgba(255,255,255,0.08); color: #e2e8f0; }
        .btn-view:hover { background: rgba(255,255,255,0.15); }
        .btn-retry { background: var(--gold); color: #000; margin-left: 6px; }
        .btn-retry:hover { opacity: 0.9; }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0; left: 0; width: 100%; height: 100%;
            background: rgba(0,0,0,0.7);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        .modal-card {
            background: #1e293b;
            border: 1px solid var(--border);
            border-radius: 10px;
            max-width: 650px;
            width: 90%;
            padding: 24px;
            position: relative;
        }
        .modal-close {
            position: absolute;
            top: 14px; right: 18px;
            background: none; border: none;
            color: var(--text-muted);
            font-size: 20px; cursor: pointer;
        }
    </style>
</head>
<body>
<?php
$activeTab = 'orders';
include __DIR__ . '/nav-header.php';
?>
    <div class="container">
        <div class="header">
            <div>
                <div class="breadcrumbs">
                    <a href="<?php echo esc_url(site_url('/admin')); ?>">&larr; Admin Portal</a>
                    <span>/</span>
                    <span style="color: var(--gold);">Commerce & Orders</span>
                </div>
                <h1>Order & Admission Management</h1>
            </div>
            <div>
                <a href="<?php echo esc_url(site_url('/admin/courses')); ?>" class="btn-sm btn-view" style="padding: 9px 15px;">
                    Curriculum Manager &rarr;
                </a>
            </div>
        </div>

        <div class="stats-bar">
            <div class="stat-card">
                <div class="stat-label">Total Orders</div>
                <div class="stat-val"><?php echo esc_html($totalOrders); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Verified Admitted</div>
                <div class="stat-val" style="color: var(--success);"><?php echo esc_html($admittedCount); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Pending / Incomplete</div>
                <div class="stat-val" style="color: var(--warning);"><?php echo esc_html($pendingCount); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Admission Exceptions</div>
                <div class="stat-val" style="color: var(--danger);"><?php echo esc_html($failedCount); ?></div>
            </div>
        </div>

        <div class="orders-table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Order Number</th>
                        <th>Student ID</th>
                        <th>Product / Offer</th>
                        <th>Amount</th>
                        <th>Payment Status</th>
                        <th>Admission Status</th>
                        <th>Worker / Post-Processing</th>
                        <th>Created (UTC)</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 32px; color: var(--text-muted);">
                                No orders registered yet. Orders created via checkout will appear here.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order): ?>
                            <tr id="order-row-<?php echo esc_attr($order['id']); ?>">
                                <td style="font-weight: 600; color: #fff;">
                                    <?php echo esc_html($order['order_number']); ?>
                                </td>
                                <td>Student #<?php echo esc_html($order['student_id']); ?></td>
                                <td>
                                    <span style="font-weight: 600; color: var(--gold);"><?php echo esc_html(strtoupper($order['product_code'])); ?></span>
                                    <span style="color: var(--text-muted); font-size: 11px;">(<?php echo esc_html($order['offer_code']); ?>)</span>
                                </td>
                                <td>₹<?php echo esc_html(number_format($order['amount'] / 100, 2)); ?></td>
                                <td>
                                    <span class="badge <?php echo $order['payment_status'] === 'captured' ? 'badge-captured' : 'badge-pending'; ?>">
                                        <?php echo esc_html($order['payment_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-<?php echo esc_attr($order['admission_status']); ?>">
                                        <?php echo esc_html($order['admission_status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php
                                        $meta = !empty($order['metadata_json']) ? json_decode((string)$order['metadata_json'], true) : [];
                                        $postProcessing = $meta['post_processing'] ?? [];
                                        $postStatus = $postProcessing['status'] ?? 'pending';
                                        $postError = $postProcessing['error'] ?? null;
                                    ?>
                                    <span class="badge badge-<?php echo esc_attr($postStatus); ?>" title="<?php echo esc_attr($postError ?: ''); ?>">
                                        <?php echo esc_html($postStatus); ?>
                                    </span>
                                    <?php if ($postError): ?>
                                        <div style="font-size: 10px; color: #fca5a5; max-width: 140px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <?php echo esc_html($postError); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size: 12px; color: var(--text-muted);"><?php echo esc_html($order['created_at']); ?></td>
                                <td>
                                    <button type="button" class="btn-sm btn-view" onclick='viewOrderDetail(<?php echo json_encode($order); ?>)'>
                                        Audit Details
                                    </button>
                                    <?php if ($order['admission_status'] === 'failed' || ($order['payment_status'] === 'captured' && $order['admission_status'] !== 'admitted')): ?>
                                        <button type="button" class="btn-sm btn-retry" onclick="retryOrder(<?php echo (int)$order['id']; ?>)">
                                            Retry Admission
                                        </button>
                                    <?php elseif ($order['admission_status'] === 'admitted' && $postStatus === 'failed'): ?>
                                        <button type="button" class="btn-sm btn-retry" style="background: #38bdf8; color: #000;" onclick="retryPostProcessing(<?php echo (int)$order['id']; ?>)">
                                            Retry Worker
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Detail Modal -->
    <div id="order-modal" class="modal">
        <div class="modal-card">
            <button class="modal-close" onclick="closeModal()">&times;</button>
            <h3 style="margin-bottom: 16px; font-size: 18px; color: #fff;">Order Audit Details</h3>
            <div id="modal-content" style="font-size: 13px; line-height: 1.6; max-height: 400px; overflow-y: auto;"></div>
            <div style="margin-top: 20px; display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" class="btn-sm btn-view" onclick="closeModal()">Close</button>
                <button type="button" id="modal-retry-btn" class="btn-sm btn-retry" style="display: none;">Retry Admission</button>
            </div>
        </div>
    </div>

    <script>
        const adminOrderUrl = <?php echo json_encode($adminOrderUrl); ?>;
        const restNonce = <?php echo json_encode($restNonce); ?>;

        function viewOrderDetail(order) {
            const content = document.getElementById('modal-content');
            let metaHtml = '';
            try {
                const meta = JSON.parse(order.metadata_json || '{}');
                metaHtml = '<pre style="background: rgba(0,0,0,0.3); padding: 10px; border-radius: 6px; overflow-x: auto; margin-top: 8px; font-size: 11px;">' + JSON.stringify(meta, null, 2) + '</pre>';
            } catch(e) {
                metaHtml = '<p style="color: var(--text-muted);">None</p>';
            }

            content.innerHTML = `
                <div style="display: grid; grid-template-columns: 140px 1fr; gap: 8px; margin-bottom: 12px;">
                    <strong style="color: var(--text-muted);">Order Number:</strong> <span>${order.order_number}</span>
                    <strong style="color: var(--text-muted);">Student ID:</strong> <span>${order.student_id}</span>
                    <strong style="color: var(--text-muted);">Program / Offer:</strong> <span>${order.product_code.toUpperCase()} (${order.offer_code})</span>
                    <strong style="color: var(--text-muted);">Authoritative Amount:</strong> <span>₹${(order.amount / 100).toFixed(2)} ${order.currency}</span>
                    <strong style="color: var(--text-muted);">Gateway Order ID:</strong> <span>${order.gateway_order_id || '—'}</span>
                    <strong style="color: var(--text-muted);">Gateway Payment ID:</strong> <span>${order.gateway_payment_id || '—'}</span>
                    <strong style="color: var(--text-muted);">Payment Status:</strong> <span>${order.payment_status}</span>
                    <strong style="color: var(--text-muted);">Admission Status:</strong> <span>${order.admission_status}</span>
                    <strong style="color: var(--text-muted);">Admission Error:</strong> <span style="color: #fca5a5;">${order.admission_error || 'None'}</span>
                </div>
                <strong style="color: var(--text-muted);">Offer Snapshot Metadata:</strong>
                ${metaHtml}
            `;

            const retryBtn = document.getElementById('modal-retry-btn');
            if (order.admission_status === 'failed' || (order.payment_status === 'captured' && order.admission_status !== 'admitted')) {
                retryBtn.style.display = 'inline-block';
                retryBtn.onclick = () => retryOrder(order.id);
            } else {
                retryBtn.style.display = 'none';
            }

            document.getElementById('order-modal').style.display = 'flex';
        }

        function closeModal() {
            document.getElementById('order-modal').style.display = 'none';
        }

        async function retryOrder(orderId) {
            if (!confirm(`Are you sure you want to retry admission processing for order #${orderId}?`)) return;

            try {
                const res = await fetch(`${adminOrderUrl}/${orderId}/retry-admission`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    }
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    alert('Admission retry succeeded! Access granted and outbox queued.');
                    window.location.reload();
                } else {
                    alert('Admission retry failed: ' + (data.error || 'Unknown error'));
                }
            } catch (err) {
                alert('Request failed: ' + err.message);
            }
        }

        async function retryPostProcessing(orderId) {
            if (!confirm(`Are you sure you want to retry post-processing worker for order #${orderId}?`)) return;

            try {
                const res = await fetch(`${adminOrderUrl}/${orderId}/retry-post-processing`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    }
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    alert('Post-processing retry scheduled successfully! Worker status: ' + (data.worker_status || 'requeued'));
                    window.location.reload();
                } else {
                    alert('Post-processing retry failed: ' + (data.error || 'Unknown error'));
                }
            } catch (err) {
                alert('Request failed: ' + err.message);
            }
        }
    </script>
</body>
</html>
