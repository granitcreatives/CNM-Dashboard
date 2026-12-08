<?php
/**
 * Admin Broadcast & Comms Centre Template (A07 — Staged Adapters Only)
 *
 * Route: /admin/comms
 */

if (!defined('ABSPATH')) {
    exit;
}

$templates = is_array($templates ?? null) ? $templates : [];
$campaigns = is_array($campaigns ?? null) ? $campaigns : [];
$logs = is_array($logs ?? null) ? $logs : [];
$logCounts = is_array($logCounts ?? null) ? $logCounts : ['staged' => 0, 'sent' => 0, 'failed' => 0, 'skipped_opt_out' => 0];
$outboxEvents = is_array($outboxEvents ?? null) ? $outboxEvents : [];
$batches = is_array($batches ?? null) ? $batches : [];
$restNonce = (string) ($restNonce ?? wp_create_nonce('wp_rest'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'Broadcast & Comms Centre - CNM Admin'); ?></title>
    <?php
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/admin-orders.css', 'cnm-admin-orders');
    ?>
</head>
<body>
<?php
$activeTab = 'comms';
include __DIR__ . '/nav-header.php';
?>
<main class="cnm-orders-shell container">
    <div class="header">
        <div>
            <div class="header-eyebrow">
                <a href="<?php echo esc_url(site_url('/admin')); ?>">&larr; Admin Portal</a>
                <span>|</span>
                <span>A07 Broadcast &amp; Comms Centre (Staged Adapter Mode)</span>
            </div>
            <h1>Broadcast &amp; Comms Centre</h1>
            <p class="header-sub">Compose WhatsApp, Email, and SMS broadcasts with audience segmentation, opt-out enforcement, scheduling, and delivery logs. Live external sends are disabled (staged adapters only).</p>
        </div>
        <div class="header-actions">
            <button type="button" id="commsRunScheduledBtn" class="btn">Run Scheduled Queue</button>
            <button type="button" id="commsRefreshLogsBtn" class="btn btn-gold">Refresh Logs</button>
        </div>
    </div>

    <section class="kpi-grid" aria-label="Delivery Telemetry">
        <div class="kpi-card">
            <span class="kpi-eyebrow">Staged Deliveries</span>
            <span class="kpi-val is-gold" id="commsStatStaged"><?php echo (int) ($logCounts['staged'] ?? 0); ?></span>
            <span class="kpi-sub">Safe dry-run / staged adapter</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-eyebrow">Live Sent</span>
            <span class="kpi-val is-emerald"><?php echo (int) ($logCounts['sent'] ?? 0); ?></span>
            <span class="kpi-sub">Awaiting live SMTP/WhatsApp keys</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-eyebrow">Opt-Outs Enforced</span>
            <span class="kpi-val is-amber" id="commsStatOptOut"><?php echo (int) ($logCounts['skipped_opt_out'] ?? 0); ?></span>
            <span class="kpi-sub">Skipped automatically</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-eyebrow">Failures</span>
            <span class="kpi-val is-danger" id="commsStatFailed"><?php echo (int) ($logCounts['failed'] ?? 0); ?></span>
            <span class="kpi-sub">Retryable via log viewer</span>
        </div>
    </section>

    <section class="cnm-panel-card" aria-label="Compose Staged Broadcast">
        <h2>Compose &amp; Preview Broadcast Campaign</h2>
        <form id="commsCampaignForm">
            <div class="cnm-form-grid">
                <div>
                    <label for="commsTemplateSelect">Reusable Template</label>
                    <select id="commsTemplateSelect" class="orders-select">
                        <option value="">-- Custom Broadcast --</option>
                        <?php foreach ($templates as $tpl): ?>
                            <option value="<?php echo esc_attr((string) $tpl['code']); ?>"
                                    data-channel="<?php echo esc_attr((string) $tpl['channel']); ?>"
                                    data-subject="<?php echo esc_attr((string) $tpl['subject']); ?>"
                                    data-body="<?php echo esc_attr((string) $tpl['body']); ?>">
                                <?php echo esc_html((string) $tpl['title'] . ' (' . strtoupper((string) $tpl['channel']) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="commsTitle">Campaign Title *</label>
                    <input type="text" id="commsTitle" class="cnm-orders-input" required placeholder="e.g. Sunday CBT Mock Reminder">
                </div>
                <div>
                    <label for="commsChannel">Channel (Staged Only) *</label>
                    <select id="commsChannel" class="orders-select">
                        <option value="whatsapp">WhatsApp (Staged Adapter)</option>
                        <option value="email">Email (Staged Adapter)</option>
                        <option value="sms">SMS (Staged Adapter)</option>
                    </select>
                </div>
                <div>
                    <label for="commsSegment">Audience Segment *</label>
                    <select id="commsSegment" class="orders-select">
                        <option value="all_students">All Students</option>
                        <option value="active_paid">Active Paid Students</option>
                        <option value="at_risk_7d">Inactive / At-Risk (7+ days)</option>
                        <option value="parents">Linked Parents</option>
                        <option value="program">By Program</option>
                        <option value="batch">By Cohort Batch</option>
                    </select>
                </div>
                <div>
                    <label for="commsBatchId">Batch (if Batch segment)</label>
                    <select id="commsBatchId" class="orders-select">
                        <option value="">-- Select Batch --</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?php echo (int) ($b['id'] ?? 0); ?>"><?php echo esc_html((string) ($b['batch_code'] . ' — ' . $b['title'])); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="commsScheduledAt">Schedule Time (Optional)</label>
                    <input type="datetime-local" id="commsScheduledAt" class="cnm-orders-input">
                </div>
            </div>
            <div class="cnm-form-grid">
                <div>
                    <label for="commsSubject">Subject / Header</label>
                    <input type="text" id="commsSubject" class="cnm-orders-input" placeholder="Message subject line...">
                </div>
                <div>
                    <label for="commsBody">Message Body (supports {{student_name}}, {{program}}, {{exam_target}}) *</label>
                    <textarea id="commsBody" class="cnm-orders-input" rows="3" required placeholder="Hi {{student_name}}, ..."></textarea>
                </div>
            </div>
            <div class="toolbar-group">
                <button type="button" id="commsPreviewBtn" class="btn">Preview Audience &amp; Render</button>
                <button type="submit" id="commsStageSendBtn" class="btn btn-gold">Stage / Schedule Broadcast</button>
            </div>
        </form>
        <div id="commsPreviewResult" class="pagination-bar">Click "Preview Audience &amp; Render" to inspect eligible recipients and opt-outs.</div>
    </section>

    <section class="cnm-panel-card" aria-label="Recent Broadcast Campaigns">
        <h2>Recent Broadcast Campaigns</h2>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>ID</th><th>Title</th><th>Channel</th><th>Segment</th><th>Status</th><th>Target / Staged / Opt-Out</th><th>Created</th></tr></thead>
                <tbody id="commsCampaignsBody">
                    <?php if (empty($campaigns)): ?>
                        <tr><td colspan="7">No broadcast campaigns staged yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($campaigns as $camp): ?>
                            <tr>
                                <td class="tabular">#<?php echo (int) ($camp['id'] ?? 0); ?></td>
                                <td><strong><?php echo esc_html((string) ($camp['title'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html(strtoupper((string) ($camp['channel'] ?? ''))); ?></td>
                                <td><?php echo esc_html((string) ($camp['segment_key'] ?? '')); ?></td>
                                <td><span class="badge badge-captured"><?php echo esc_html((string) ($camp['status'] ?? '')); ?></span></td>
                                <td class="tabular"><?php echo (int) ($camp['target_count'] ?? 0); ?> / <?php echo (int) ($camp['staged_count'] ?? 0); ?> / <?php echo (int) ($camp['opted_out_count'] ?? 0); ?></td>
                                <td class="tabular"><?php echo esc_html((string) ($camp['created_at'] ?? '')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="cnm-panel-card" aria-label="Delivery and Outbox Log Viewer">
        <h2>Delivery &amp; Failure Log Viewer (<code>wp_cnm_notification_logs</code> &amp; Outbox)</h2>
        <div class="toolbar-group">
            <select id="commsLogChannelFilter" class="orders-select" aria-label="Filter logs by channel">
                <option value="">All Channels</option>
                <option value="whatsapp">WhatsApp</option>
                <option value="email">Email</option>
                <option value="sms">SMS</option>
                <option value="in_app">In-App</option>
            </select>
            <select id="commsLogStatusFilter" class="orders-select" aria-label="Filter logs by status">
                <option value="">All Statuses</option>
                <option value="staged">Staged</option>
                <option value="skipped_opt_out">Skipped (Opt-Out)</option>
                <option value="failed">Failed</option>
                <option value="sent">Sent</option>
            </select>
        </div>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>ID</th><th>User</th><th>Channel</th><th>Provider</th><th>Target</th><th>Status</th><th>Time</th><th>Action</th></tr></thead>
                <tbody id="commsLogsBody">
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="8">No notification logs recorded yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $lg): ?>
                            <tr>
                                <td class="tabular">#<?php echo (int) ($lg['id'] ?? 0); ?></td>
                                <td class="tabular">#<?php echo (int) ($lg['user_id'] ?? 0); ?></td>
                                <td><?php echo esc_html((string) ($lg['channel'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($lg['provider'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($lg['recipient_target'] ?? '')); ?></td>
                                <td><span class="badge <?php echo ($lg['status'] ?? '') === 'failed' ? 'badge-failed' : 'badge-captured'; ?>"><?php echo esc_html((string) ($lg['status'] ?? '')); ?></span></td>
                                <td class="tabular"><?php echo esc_html((string) ($lg['created_at'] ?? '')); ?></td>
                                <td><?php if (($lg['status'] ?? '') === 'failed'): ?><button type="button" class="btn-sm btn-retry" onclick="retryCommsLog(<?php echo (int) $lg['id']; ?>)">Retry Staged</button><?php endif; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<div id="cnm-comms-bootstrap" hidden data-nonce="<?php echo esc_attr($restNonce); ?>"></div>
<?php
cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
cnm_enqueue_print_script('js/admin-comms.js', 'cnm-admin-comms');
?>
</body>
</html>
