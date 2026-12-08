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
    } ?>
    <style>
        :root {
            --bg-dark: var(--cnm-os-bg);
            --bg-card: var(--cnm-os-surface);
            --bg-card-alt: var(--cnm-os-surface-subtle);
            --border: var(--cnm-os-border-strong);
            --gold: var(--cnm-gold-text);
            --text-light: var(--cnm-ink-primary);
            --text-muted: var(--cnm-ink-muted);
            --success: var(--cnm-emerald-text);
            --warning: var(--cnm-gold-text);
            --info: var(--cnm-status-info);
            --danger: var(--cnm-error-text);
            --purple: var(--cnm-purple-text);
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { background-color: var(--bg-dark); color: var(--text-light); font-family: var(--cnm-font-sans); padding: 24px 20px; }
        .container { max-width: 1320px; margin: 0 auto; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 1px solid var(--border); flex-wrap: wrap; gap: 16px; }
        .header-left { display: flex; align-items: center; gap: 16px; }
        .header-title { font-size: 22px; font-weight: 700; color: var(--text-light); }
        .header-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .btn { background: var(--bg-card-alt); color: var(--text-light); border: 1px solid var(--border); padding: 8px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; min-height: 44px; }
        .btn:hover { background: var(--cnm-surface-hover); }
        .btn-gold { background: var(--cnm-gold); color: var(--cnm-gold-ink); border: none; font-weight: 700; }
        .btn-gold:hover { background: var(--cnm-gold-hover); }
        .btn-sm { padding: 5px 10px; font-size: 12px; min-height: 36px; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 18px; }
        .stat-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 8px; padding: 14px 16px; text-align: left; }
        .stat-card.is-clickable { cursor: pointer; }
        .stat-card.is-clickable:hover, .stat-card.is-active { border-color: var(--cnm-gold-border); }
        .stat-label { font-size: 11px; color: var(--text-muted); text-transform: uppercase; font-weight: 700; margin-bottom: 4px; }
        .stat-value { font-size: 24px; font-weight: 700; color: var(--text-light); font-variant-numeric: tabular-nums; }
        .controls-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; }
        .tab-group, .filter-inputs { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .tab-btn { background: transparent; border: 1px solid var(--border); color: var(--text-muted); padding: 6px 12px; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer; min-height: 44px; }
        .tab-btn.active { background: var(--cnm-gold); color: var(--cnm-gold-ink); border-color: var(--cnm-gold); }
        .search-input, .select-input { background: var(--cnm-surface-input); border: 1px solid var(--border); color: var(--text-light); padding: 8px 12px; border-radius: 6px; font-size: 13px; min-height: 44px; }
        .doubts-container { display: flex; flex-direction: column; gap: 16px; }
        .doubt-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 8px; padding: 18px; }
        .doubt-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px; gap: 12px; flex-wrap: wrap; }
        .doubt-title { font-size: 16px; font-weight: 700; color: var(--text-light); margin-bottom: 4px; }
        .doubt-meta { font-size: 12.5px; color: var(--text-muted); display: flex; gap: 12px; flex-wrap: wrap; align-items: center; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .badge-open { background: var(--cnm-gold-bg-soft); color: var(--cnm-gold-text); border: 1px solid var(--cnm-gold-border); }
        .badge-answered { background: var(--cnm-status-info-bg); color: var(--cnm-status-info-text); border: 1px solid var(--cnm-status-info-border); }
        .badge-resolved { background: var(--cnm-status-success-bg); color: var(--cnm-emerald-text); border: 1px solid var(--cnm-status-success-border); }
        .badge-reopened { background: var(--cnm-purple-bg); color: var(--cnm-purple-text); border: 1px solid var(--cnm-purple-border); }
        .badge-breach { background: var(--cnm-status-error-bg); color: var(--cnm-error-text); border: 1px solid var(--cnm-status-error-border); }
        .badge-ref { background: var(--bg-card-alt); color: var(--cnm-ink-secondary); border: 1px solid var(--border); }
        .doubt-content { background: var(--bg-card-alt); border-radius: 6px; padding: 12px 16px; margin-bottom: 14px; font-size: 13.5px; line-height: 1.5; color: var(--cnm-ink-secondary); }
        .replies-thread { margin-top: 14px; border-top: 1px solid var(--border); padding-top: 14px; display: flex; flex-direction: column; gap: 10px; }
        .reply-item { padding: 10px 14px; border-radius: 6px; font-size: 13px; line-height: 1.4; }
        .reply-tutor { background: var(--cnm-status-info-bg); border-left: 3px solid var(--cnm-status-info); }
        .reply-student { background: var(--bg-card-alt); border-left: 3px solid var(--border); }
        .reply-meta { font-size: 11.5px; color: var(--text-muted); margin-bottom: 4px; display: flex; justify-content: space-between; }
        .reply-form { margin-top: 14px; display: flex; flex-direction: column; gap: 10px; }
        .reply-textarea { width: 100%; background: var(--cnm-surface-input); border: 1px solid var(--border); color: var(--text-light); padding: 10px 12px; border-radius: 6px; font-size: 13px; resize: vertical; min-height: 70px; }
        .empty-state { text-align: center; padding: 48px 20px; background: var(--bg-card); border: 1px solid var(--border); border-radius: 8px; color: var(--text-muted); }
        .banner { padding: 12px 16px; border-radius: 6px; font-size: 13px; margin-bottom: 16px; display: none; }
        .banner-success { background: var(--cnm-status-success-bg); border: 1px solid var(--cnm-status-success-border); color: var(--cnm-emerald-text); }
        .banner-error { background: var(--cnm-status-error-bg); border: 1px solid var(--cnm-status-error-border); color: var(--cnm-error-text); }
        .sla-modal-backdrop { position: fixed; inset: 0; background: var(--cnm-backdrop-modal); display: none; align-items: center; justify-content: center; z-index: 9999; padding: 16px; }
        .sla-modal-card { background: var(--bg-card); border: 1px solid var(--border); border-radius: 10px; padding: 20px; width: min(680px, 100%); max-height: 85vh; overflow-y: auto; }
        .sla-modal-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    </style>
</head>
<body>
<?php
$activeTab = 'doubts';
include __DIR__ . '/nav-header.php';
?>
<div class="container">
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
