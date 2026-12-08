<?php
/**
 * Admin Doubt Resolution & Discussion Manager Template (A05 SLA & Escalation)
 *
 * Route: /admin/doubts
 *
 * @var string $title
 * @var WP_User $current_user
 */

$restNonce = wp_create_nonce('wp_rest');
$tutors = get_users(['role__in' => ['administrator', 'tutor', 'cnm_tutor', 'mentor']]);
$tutorList = array_values(array_map(static fn($t): array => [
    'id'   => (int) $t->ID,
    'name' => (string) $t->display_name,
], $tutors));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'Doubt Resolution Inbox - CNM Staff'); ?></title>
    <?php if (function_exists('cnm_enqueue_print_style')) {
        cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
        cnm_enqueue_print_style('css/admin-os-shell.css', 'cnm-admin-os-shell');
        cnm_enqueue_print_style('css/admin-modules.css', 'cnm-admin-modules');
    } ?>
</head>
<body>
<?php
$activeTab = 'doubts';
include __DIR__ . '/nav-header.php';
?>
<div class="container cnm-doubts-page">
    <div class="header">
        <div class="header-left">
            <h1 class="header-title">Academic Doubt Resolution &amp; SLA Inbox</h1>
        </div>
        <div class="header-actions">
            <button type="button" id="btn-routing-rules" class="btn">Auto-Routing Rules</button>
            <button type="button" id="btn-run-sla-escalation" class="btn">Run Auto-Escalation</button>
            <a href="<?php echo esc_url(site_url('/admin/courses')); ?>" class="btn">Curriculum Manager</a>
            <button type="button" id="btn-refresh" class="btn btn-gold">Refresh</button>
        </div>
    </div>

    <div id="status-banner" class="banner" role="status" aria-live="polite"></div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Inbox</div>
            <div id="stat-total" class="stat-value">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Open</div>
            <div id="stat-open" class="stat-value">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Answered</div>
            <div id="stat-answered" class="stat-value">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Resolved</div>
            <div id="stat-resolved" class="stat-value">0</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Reopened</div>
            <div id="stat-reopened" class="stat-value">0</div>
        </div>
        <button type="button" class="stat-card is-clickable" data-ageing-filter="lt_4h">
            <div class="stat-label">Ageing &lt;4h</div>
            <div id="stat-age-lt4h" class="stat-value">0</div>
        </button>
        <button type="button" class="stat-card is-clickable" data-ageing-filter="lt_24h">
            <div class="stat-label">Ageing &lt;24h</div>
            <div id="stat-age-lt24h" class="stat-value">0</div>
        </button>
        <button type="button" class="stat-card is-clickable" data-ageing-filter="overdue_24h">
            <div class="stat-label">&gt;24h Overdue</div>
            <div id="stat-age-overdue24h" class="stat-value">0</div>
        </button>
        <button type="button" class="stat-card is-clickable" id="btn-filter-sla-breached">
            <div class="stat-label">SLA Breached</div>
            <div id="stat-sla-breached" class="stat-value">0</div>
        </button>
    </div>

    <div class="controls-card">
        <div class="tab-group" id="status-tabs">
            <button type="button" class="tab-btn active" data-status="">All Doubts</button>
            <button type="button" class="tab-btn" data-status="open">Open</button>
            <button type="button" class="tab-btn" data-status="answered">Answered</button>
            <button type="button" class="tab-btn" data-status="resolved">Resolved</button>
            <button type="button" class="tab-btn" data-status="reopened">Reopened</button>
        </div>
        <div class="filter-inputs">
            <input type="search" id="filter-search" class="search-input" placeholder="Search doubts, students, topics..." aria-label="Search doubts">
            <select id="filter-priority" aria-label="Filter by Priority" class="select-input">
                <option value="">All Priorities</option>
                <option value="urgent">Urgent (4h SLA)</option>
                <option value="high">High (8h SLA)</option>
                <option value="normal">Normal (24h SLA)</option>
                <option value="low">Low (48h SLA)</option>
            </select>
            <select id="filter-tutor" aria-label="Filter by Tutor" class="select-input">
                <option value="">All Tutors</option>
                <?php foreach ($tutors as $tut): ?>
                    <option value="<?php echo esc_attr($tut->ID); ?>"><?php echo esc_html($tut->display_name); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div id="doubts-list" class="doubts-container">
        <div class="empty-state">
            <h4>Loading doubt inquiries...</h4>
            <p>Connecting to LMS database</p>
        </div>
    </div>
</div>

<!-- Routing Rules Modal -->
<div id="routing-rules-modal" class="sla-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="routing-modal-title">
    <div class="sla-modal-card">
        <div class="sla-modal-head">
            <h2 id="routing-modal-title">Subject Auto-Routing &amp; SLA Rules</h2>
            <button type="button" id="btn-close-routing-modal" class="btn btn-sm" aria-label="Close Routing Rules">Close</button>
        </div>
        <form id="routing-rule-form" class="filter-inputs">
            <input type="text" id="rule-subject" class="search-input" placeholder="Subject (e.g. Physics)" required>
            <select id="rule-default-tutor" class="select-input" aria-label="Default Tutor">
                <option value="">Default Tutor</option>
                <?php foreach ($tutors as $tut): ?>
                    <option value="<?php echo esc_attr($tut->ID); ?>"><?php echo esc_html($tut->display_name); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="rule-esc-tutor" class="select-input" aria-label="Escalation Tutor">
                <option value="">Escalation Tutor</option>
                <?php foreach ($tutors as $tut): ?>
                    <option value="<?php echo esc_attr($tut->ID); ?>"><?php echo esc_html($tut->display_name); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="number" id="rule-sla-hours" class="search-input" value="24" min="1" max="168" aria-label="SLA Hours">
            <button type="submit" class="btn btn-gold btn-sm">Save Rule</button>
        </form>
        <div id="routing-rules-list" class="doubts-container"></div>
    </div>
</div>

<!-- Assignment Audit Modal -->
<div id="audit-trail-modal" class="sla-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="audit-modal-title">
    <div class="sla-modal-card">
        <div class="sla-modal-head">
            <h2 id="audit-modal-title">Doubt Assignment &amp; Escalation Audit</h2>
            <button type="button" id="btn-close-audit-modal" class="btn btn-sm" aria-label="Close Audit Modal">Close</button>
        </div>
        <div id="audit-trail-body" class="doubts-container"></div>
    </div>
</div>

<div id="cnm-doubts-bootstrap"
     hidden
     data-nonce="<?php echo esc_attr($restNonce); ?>"
     data-current-user="<?php echo (int) get_current_user_id(); ?>"
     data-tutors="<?php echo esc_attr(wp_json_encode($tutorList, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"></div>

<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/admin-doubts.js', 'cnm-admin-doubts');
}
?>
</body>
</html>
