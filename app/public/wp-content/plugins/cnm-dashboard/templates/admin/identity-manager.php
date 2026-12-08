<?php
/**
 * Admin CRM Identity Integration & Workbook Import Manager
 *
 * Route: /admin/identities
 * Decomposed into partials under `templates/admin/partials/` with externalized
 * `assets/css/admin-modules.css` and `assets/js/admin-modules.js`.
 *
 * @var string  $title
 * @var WP_User $current_user
 * @var string  $rest_nonce
 */

if (!defined('ABSPATH')) {
    exit;
}

$restNonce         = $rest_nonce ?? wp_create_nonce('wp_rest');
$overviewStats     = is_array($overviewStats ?? null) ? $overviewStats : [];
$staffMentors      = is_array($staffMentors ?? null) ? $staffMentors : [];
$ovIdentitiesTotal = (int) ($overviewStats['identities_total'] ?? 0);
$ovStudents        = (int) ($overviewStats['identities_students'] ?? 0);
$ovParents         = (int) ($overviewStats['identities_parents'] ?? 0);
$ovLeads           = (int) ($overviewStats['identities_leads'] ?? 0);
$ovBatchesTotal    = (int) ($overviewStats['batches_total'] ?? 0);
$ovBatchesCommitted = (int) ($overviewStats['batches_committed'] ?? 0);
$ovBatchesPreview  = (int) ($overviewStats['batches_preview'] ?? 0);
$ovQueuePending    = (int) ($overviewStats['queue_pending_count'] ?? 0);
$ovQueueUnassigned = (int) ($overviewStats['queue_unassigned_count'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'CRM Identity Integration - CNM Staff'); ?></title>
    <?php
    if (function_exists('cnm_enqueue_print_style')) {
        cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
        cnm_enqueue_print_style('css/admin-modules.css', 'cnm-admin-modules');
    }
    ?>
</head>
<body>
<?php
$activeTab = 'identities';
include __DIR__ . '/nav-header.php';
?>
<div class="cnm-identities-shell container cnm-identities-page">
    <div class="header">
        <div class="header-left">
            <div class="header-eyebrow">
                <a href="<?php echo esc_url(home_url('/admin')); ?>">&larr; Admin Portal</a>
                <span class="cnm-u-color-muted">|</span>
                <span class="cnm-u-text-gold cnm-u-font-bold">CRM &amp; Admissions Pipeline &middot; Schema 8.8.0</span>
            </div>
            <h1 class="header-title">Unified CRM Identity &amp; Workbook Import</h1>
            <p class="header-sub">Search unified student/parent records, reconcile workbook imports, and clear staff onboarding queues.</p>
        </div>
        <div class="header-actions">
            <button type="button" class="btn btn-ghost" onclick="switchTab('queue')">Staff Queue</button>
            <button type="button" class="btn btn-gold" onclick="switchTab('import')">+ Import Workbook</button>
        </div>
    </div>

    <!-- 4-Card Executive KPI Strip -->
    <section class="kpi-strip" aria-label="CRM Identity & Queue Summary">
        <button type="button" class="kpi-card" onclick="switchTab('lookup')">
            <span class="kpi-eyebrow">Total Identities</span>
            <span class="kpi-val is-gold"><?php echo (int) $ovIdentitiesTotal; ?></span>
            <span class="kpi-sub"><?php echo (int) $ovStudents; ?> students &middot; <?php echo (int) $ovParents; ?> parents &middot; <?php echo (int) $ovLeads; ?> leads</span>
        </button>
        <button type="button" class="kpi-card" onclick="switchTab('batches')">
            <span class="kpi-eyebrow">Import Batches</span>
            <span class="kpi-val"><?php echo (int) $ovBatchesTotal; ?></span>
            <span class="kpi-sub"><?php echo (int) $ovBatchesCommitted; ?> committed &middot; <?php echo (int) $ovBatchesPreview; ?> preview</span>
        </button>
        <button type="button" class="kpi-card" onclick="switchTab('queue')">
            <span class="kpi-eyebrow">Pending Queue Tasks</span>
            <span class="kpi-val <?php echo $ovQueuePending > 0 ? 'is-amber' : 'is-emerald'; ?>"><?php echo (int) $ovQueuePending; ?></span>
            <span class="kpi-sub">Actionable staff follow-ups</span>
        </button>
        <button type="button" class="kpi-card" onclick="switchTab('queue')">
            <span class="kpi-eyebrow">Unassigned Tasks</span>
            <span class="kpi-val <?php echo $ovQueueUnassigned > 0 ? 'is-amber' : 'is-emerald'; ?>"><?php echo (int) $ovQueueUnassigned; ?></span>
            <span class="kpi-sub">Needs mentor / staff owner</span>
        </button>
    </section>

    <!-- Navigation Tabs -->
    <div class="nav-tabs">
        <button type="button" class="tab-btn active" id="tabBtnLookup" onclick="switchTab('lookup')">Identity Lookup &amp; Search</button>
        <button type="button" class="tab-btn" id="tabBtnImport" onclick="switchTab('import')">CRM Workbook Import &amp; Preview</button>
        <button type="button" class="tab-btn" id="tabBtnBatches" onclick="switchTab('batches')">Import Batches History</button>
        <button type="button" class="tab-btn" id="tabBtnQueue" onclick="switchTab('queue')">Staff Action Queue</button>
    </div>

    <!-- Notification Bar -->
    <div id="adminNotification" class="alert cnm-u-hidden" role="status" aria-live="polite"></div>

    <?php
    include __DIR__ . '/partials/identity-lookup-and-import.php';
    include __DIR__ . '/partials/identity-batches-and-queue.php';
    include __DIR__ . '/partials/identity-detail-modals.php';
    ?>
</div>

<div id="cnm-identities-bootstrap" hidden data-nonce="<?php echo esc_attr($restNonce); ?>"></div>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/admin-modules.js', 'cnm-admin-modules');
}
?>
</body>
</html>
