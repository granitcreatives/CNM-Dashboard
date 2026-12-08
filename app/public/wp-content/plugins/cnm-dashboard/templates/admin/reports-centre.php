<?php
/**
 * Admin Reporting, Formula-Safe CSV Exports, Cohort Analytics & Scheduled Digests (A08)
 *
 * Route: /admin/reports
 */

if (!defined('ABSPATH')) {
    exit;
}

$cohortAnalytics = is_array($cohortAnalytics ?? null) ? $cohortAnalytics : [];
$schedules = is_array($schedules ?? null) ? $schedules : [];
$restNonce = (string) ($restNonce ?? wp_create_nonce('wp_rest'));
$focus7d = is_array($cohortAnalytics['focus_7d'] ?? null) ? $cohortAnalytics['focus_7d'] : ['active_learners' => 0, 'total_minutes' => 0];
$doubtsStats = is_array($cohortAnalytics['doubts_resolution'] ?? null) ? $cohortAnalytics['doubts_resolution'] : ['total' => 0, 'answered_or_resolved' => 0];
$rev30dPaise = (int) ($cohortAnalytics['revenue_30d_paise'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'Reports, Exports & Cohort Analytics - CNM Admin'); ?></title>
    <?php
    cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
    cnm_enqueue_print_style('css/admin-orders.css', 'cnm-admin-orders');
    ?>
</head>
<body>
<?php
$activeTab = 'reports';
include __DIR__ . '/nav-header.php';
?>
<main class="cnm-orders-shell container">
    <div class="header">
        <div>
            <div class="header-eyebrow">
                <a href="<?php echo esc_url(site_url('/admin')); ?>">&larr; Admin Portal</a>
                <span>|</span>
                <span>A08 Reporting, CSV Exports &amp; Cohort Analytics</span>
            </div>
            <h1>Reports &amp; Scheduled Exports</h1>
            <p class="header-sub">Download formula-injection-safe CSV exports, inspect live cohort analytics, and configure weekly digest schedules.</p>
        </div>
    </div>

    <section class="kpi-grid" aria-label="Live Cohort Analytics">
        <div class="kpi-card">
            <span class="kpi-eyebrow">7d Active Learners</span>
            <span class="kpi-val is-gold"><?php echo (int) ($focus7d['active_learners'] ?? 0); ?></span>
            <span class="kpi-sub"><?php echo (int) ($focus7d['total_minutes'] ?? 0); ?> focus mins logged</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-eyebrow">Doubt Resolution</span>
            <span class="kpi-val is-emerald"><?php echo (int) ($doubtsStats['answered_or_resolved'] ?? 0); ?> / <?php echo (int) ($doubtsStats['total'] ?? 0); ?></span>
            <span class="kpi-sub">Answered or resolved</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-eyebrow">30d Captured Revenue</span>
            <span class="kpi-val is-gold">₹<?php echo esc_html(number_format($rev30dPaise / 100, 2)); ?></span>
            <span class="kpi-sub">Live wp_cnm_orders aggregate</span>
        </div>
        <div class="kpi-card">
            <span class="kpi-eyebrow">Active Batches</span>
            <span class="kpi-val"><?php echo count($cohortAnalytics['batches'] ?? []); ?></span>
            <span class="kpi-sub"><?php echo esc_html((string) ($cohortAnalytics['min_cohort_notice'] ?? '')); ?></span>
        </div>
    </section>

    <section class="cnm-panel-card" aria-label="Server-Side CSV Exports">
        <h2>Server-Side CSV Exports (Formula-Injection Protected)</h2>
        <div class="toolbar-group">
            <button type="button" class="btn btn-gold cnm-export-btn" data-export-type="students">Export Students CSV</button>
            <button type="button" class="btn btn-gold cnm-export-btn" data-export-type="attendance_focus">Export Attendance &amp; Focus CSV</button>
            <button type="button" class="btn btn-gold cnm-export-btn" data-export-type="test_performance">Export Test Performance CSV</button>
            <button type="button" class="btn btn-gold cnm-export-btn" data-export-type="doubts">Export Doubts SLA CSV</button>
            <button type="button" class="btn btn-gold cnm-export-btn" data-export-type="revenue">Export Revenue &amp; Orders CSV</button>
        </div>
    </section>

    <section class="cnm-panel-card" aria-label="Cohort Breakdown">
        <h2>Cohort Breakdown by Product &amp; Batch</h2>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>Batch / Cohort</th><th>Program</th><th>Target Exam</th><th>Enrolled / Capacity</th><th>Status</th></tr></thead>
                <tbody>
                    <?php if (empty($cohortAnalytics['batches'])): ?>
                        <tr><td colspan="5">No batches configured yet. Create batches in <a href="<?php echo esc_url(site_url('/admin/batches')); ?>">Batches &amp; Timetables</a>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($cohortAnalytics['batches'] as $b): ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) $b['batch_code']); ?></strong> &middot; <?php echo esc_html((string) $b['title']); ?></td>
                                <td><?php echo esc_html(strtoupper((string) $b['program_slug'])); ?></td>
                                <td><?php echo esc_html((string) $b['target_exam']); ?></td>
                                <td class="tabular"><?php echo (int) ($b['enrolled_count'] ?? 0); ?> / <?php echo (int) ($b['capacity'] ?? 0); ?></td>
                                <td><span class="badge badge-captured"><?php echo esc_html((string) $b['status']); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="cnm-panel-card" aria-label="Scheduled Weekly Digest and Report Config">
        <h2>Scheduled Weekly Digest &amp; Report Config</h2>
        <form id="reportScheduleForm" class="cnm-form-grid">
            <input type="text" id="schedTitle" class="cnm-orders-input" required placeholder="Report Title (e.g. Weekly Ops Digest)">
            <select id="schedType" class="orders-select" aria-label="Report Type">
                <option value="weekly_digest">Weekly Ops Digest</option>
                <option value="students">Students Roster</option>
                <option value="attendance_focus">Attendance &amp; Focus</option>
                <option value="test_performance">Test Performance</option>
                <option value="doubts">Doubts SLA</option>
                <option value="revenue">Revenue &amp; Orders</option>
            </select>
            <select id="schedCadence" class="orders-select" aria-label="Cadence">
                <option value="weekly">Weekly</option>
                <option value="daily">Daily</option>
                <option value="monthly">Monthly</option>
            </select>
            <input type="text" id="schedEmails" class="cnm-orders-input" placeholder="Recipient emails (comma separated)" aria-label="Recipient Emails">
            <button type="submit" class="btn btn-gold">Save Schedule</button>
        </form>
        <div class="orders-table-wrapper">
            <table>
                <thead><tr><th>Title</th><th>Type</th><th>Cadence</th><th>Next Run</th><th>Last Run</th><th>Actions</th></tr></thead>
                <tbody id="reportSchedulesBody">
                    <?php if (empty($schedules)): ?>
                        <tr><td colspan="6">No scheduled digests configured yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($schedules as $sc): ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) ($sc['title'] ?? '')); ?></strong></td>
                                <td><?php echo esc_html((string) ($sc['report_type'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($sc['cadence'] ?? '')); ?></td>
                                <td class="tabular"><?php echo esc_html((string) ($sc['next_run_at'] ?? '')); ?></td>
                                <td class="tabular"><?php echo esc_html((string) ($sc['last_run_at'] ?? 'Never')); ?></td>
                                <td>
                                    <button type="button" class="btn-sm btn-view" onclick="runReportSchedule(<?php echo (int) $sc['id']; ?>)">Run Staged</button>
                                    <button type="button" class="btn-sm btn-retry" onclick="deleteReportSchedule(<?php echo (int) $sc['id']; ?>)">Delete</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<div id="cnm-reports-bootstrap" hidden data-nonce="<?php echo esc_attr($restNonce); ?>"></div>
<?php
cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
cnm_enqueue_print_script('js/admin-reports.js', 'cnm-admin-reports');
?>
</body>
</html>
