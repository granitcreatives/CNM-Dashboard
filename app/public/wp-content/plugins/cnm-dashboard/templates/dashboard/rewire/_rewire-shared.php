<?php
/**
 * Shared Desktop Styling and Component Framework for REWIRE Module.
 */
$userTargetExam = 'JEE';
if (isset($dto->studentId)) {
    $metaExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
    if ($metaExam) {
        $userTargetExam = strtoupper($metaExam);
}
}

$subjectsList = ($userTargetExam === 'NEET') 
    ? ['Physics', 'Chemistry', 'Biology'] 
    : ['Physics', 'Chemistry', 'Mathematics'];
?>
<script>
if (typeof wpApiSettings === 'undefined') {
    window.wpApiSettings = {
        root: '<?php echo esc_url_raw(rest_url()); ?>',
        nonce: '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>',
        student_id: <?php echo (int) ($dto->studentId ?? get_current_user_id()); ?>
    };
} else {
    window.wpApiSettings.root = '<?php echo esc_url_raw(rest_url()); ?>';
    window.wpApiSettings.nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
    window.wpApiSettings.student_id = <?php echo (int) ($dto->studentId ?? get_current_user_id()); ?>;
}
</script>

<style>
/* CNM REWIRE Desktop SaaS Design System */
.cnm-desktop-layout {
    width: 100%;
    max-width: 1440px;
    margin: 0 auto;
    padding: 24px;
    font-family: Inter, system-ui, -apple-system, sans-serif;
    color: var(--cnm-ink-secondary);
    opacity: 1 !important;
}

/* Operator & Progress Radar Shared Design System */
.cnm-operator-v1-layout {
    width: 100%;
    max-width: 1200px;
    margin: 0 auto;
    padding: 24px;
    color: var(--cnm-ink-primary);
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    opacity: 1 !important;
}
.cnm-op-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--cnm-surface-border-subtle);
    flex-wrap: wrap;
    gap: 16px;
}
.cnm-op-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.2px;
    color: var(--cnm-gold-text);
    text-transform: uppercase;
}
.cnm-op-title {
    font-size: 28px;
    font-weight: 800;
    margin: 4px 0 6px 0;
    color: var(--cnm-ink-primary);
}
.cnm-op-subtitle {
    font-size: 14px;
    color: var(--cnm-ink-muted);
    margin: 0;
    max-width: 650px;
    line-height: 1.5;
}
.cnm-op-header-badges {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
}
.cnm-op-meta-pill {
    background: var(--cnm-surface-card);
    border: 1px solid var(--cnm-surface-border-subtle);
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 12px;
    color: var(--cnm-ink-muted);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.cnm-op-meta-pill strong, .cnm-op-pill-val {
    color: var(--cnm-ink-primary);
    font-weight: 600;
}
.cnm-op-pill-gold {
    border-color: var(--cnm-gold-border);
    background: var(--cnm-gold-bg-tint);
}
.cnm-op-pill-gold .cnm-op-pill-val {
    color: var(--cnm-gold-text);
}
.cnm-op-card {
    background: var(--cnm-surface-card);
    border: 1px solid var(--cnm-surface-border-subtle);
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 24px;
}
.cnm-op-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
    flex-wrap: wrap;
    gap: 12px;
}
.cnm-op-card-title-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
}
.cnm-op-icon-tag {
    font-size: 20px;
}
.cnm-op-card-title {
    font-size: 18px;
    font-weight: 700;
    color: var(--cnm-ink-primary);
    margin: 0;
}
.cnm-op-badge-subtle {
    font-size: 12px;
    color: var(--cnm-ink-muted);
    background: var(--cnm-surface-subtle);
    border: 1px solid var(--cnm-surface-border-subtle);
    padding: 4px 10px;
    border-radius: 6px;
}
.cnm-op-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
}
.cnm-op-stat-box {
    background: var(--cnm-surface-inset);
    border: 1px solid var(--cnm-surface-border-subtle);
    border-radius: 12px;
    padding: 16px;
}
.cnm-op-stat-label {
    font-size: 12px;
    color: var(--cnm-ink-muted);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: block;
    margin-bottom: 6px;
}
.cnm-op-stat-value {
    font-size: 26px;
    font-weight: 800;
    color: var(--cnm-ink-primary);
    margin-bottom: 4px;
}
.cnm-op-stat-unit {
    font-size: 16px;
    font-weight: 600;
    color: var(--cnm-gold-text);
    margin-left: 2px;
}
.cnm-op-stat-subtext {
    font-size: 11px;
    color: var(--cnm-ink-muted);
    margin-top: 4px;
}
.cnm-radar-period-switch {
    display: inline-flex;
    background: var(--cnm-surface-inset);
    border: 1px solid var(--cnm-surface-border-subtle);
    border-radius: 8px;
    padding: 3px;
    gap: 2px;
}
.cnm-radar-period-btn {
    background: transparent;
    border: none;
    color: var(--cnm-ink-muted);
    font-size: 12px;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.2s;
}
.cnm-radar-period-btn.active {
    background: var(--cnm-surface-elevated);
    color: var(--cnm-gold-text);
    font-weight: 700;
}
.cnm-radar-trend-badge {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 4px;
    margin-top: 4px;
}

@keyframes cnmFadeIn {
    from { opacity: 0; transform: translateY(6px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Header */
.cnm-desktop-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--cnm-surface-border-subtle);
}

.cnm-header-left {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.cnm-eyebrow-tag {
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}

.cnm-page-title {
    font-size: 28px;
    font-weight: 800;
    color: var(--cnm-ink-primary);
    margin: 0;
    line-height: 1.2;
}

.cnm-page-subtitle {
    font-size: 14px;
    color: var(--cnm-ink-muted);
    margin: 0;
}

.cnm-header-badge {
    background: var(--cnm-surface-subtle);
    border: 1px solid var(--cnm-surface-border);
    padding: 6px 14px;
    border-radius: 99px;
    font-size: 12px;
    font-weight: 700;
    color: var(--cnm-ink-secondary);
}

/* Desktop Grid (70% Left Workspace / 30% Right Sidebar) */
.cnm-desktop-grid {
    display: grid;
    grid-template-columns: minmax(0, 68fr) minmax(0, 32fr);
    gap: 24px;
    align-items: start;
}

@media (max-width: 1024px) {
    .cnm-desktop-grid {
        grid-template-columns: 1fr;
    }
}

/* Workspace Card */
.cnm-workspace-card {
    background: var(--cnm-surface-card);
    border: 1px solid var(--cnm-surface-border-subtle);
    border-radius: 16px;
    padding: 24px;
    backdrop-filter: blur(12px);
    box-shadow: var(--cnm-shadow-card);
    margin-bottom: 24px;
}

.cnm-card-section-title {
    font-size: 11px;
    font-weight: 800;
    color: var(--cnm-ink-muted);
    letter-spacing: 1.2px;
    text-transform: uppercase;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Form Controls */
.cnm-form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 18px;
}

.cnm-form-label {
    font-size: 13px;
    font-weight: 600;
    color: var(--cnm-ink-secondary);
}

.cnm-select-field, .cnm-text-input, .cnm-textarea-field {
    width: 100%;
    padding: 12px 16px;
    background: var(--cnm-surface-input);
    border: 1px solid var(--cnm-surface-border);
    border-radius: 10px;
    color: var(--cnm-ink-primary);
    font-size: 14px;
    font-family: inherit;
    transition: all 0.2s ease;
    box-sizing: border-box;
}

.cnm-select-field:focus, .cnm-text-input:focus, .cnm-textarea-field:focus {
    outline: none;
    border-color: var(--cnm-status-info);
    box-shadow: var(--cnm-focus-ring);
}

.cnm-select-field option {
    background: var(--cnm-surface-card);
    color: var(--cnm-ink-primary);
}

/* Sidebar Panel */
.cnm-sidebar-stack {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.cnm-sidebar-card {
    background: var(--cnm-surface-card);
    border: 1px solid var(--cnm-surface-border-subtle);
    border-radius: 14px;
    padding: 20px;
}

.cnm-stats-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.cnm-stat-box {
    background: var(--cnm-surface-inset);
    border: 1px solid var(--cnm-surface-border-subtle);
    padding: 12px;
    border-radius: 10px;
    text-align: center;
}

.cnm-stat-number {
    font-size: 20px;
    font-weight: 800;
    color: var(--cnm-ink-primary);
}

.cnm-stat-label {
    font-size: 11px;
    color: var(--cnm-ink-muted);
    margin-top: 4px;
    text-transform: uppercase;
    font-weight: 600;
}

/* Bottom History Section */
.cnm-bottom-history-section {
    grid-column: span 2;
    margin-top: 24px;
}

@media (max-width: 1024px) {
    .cnm-bottom-history-section {
        grid-column: span 1;
    }
}

.cnm-history-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0 8px;
}

.cnm-history-table th {
    font-size: 11px;
    font-weight: 700;
    color: var(--cnm-ink-muted);
    text-transform: uppercase;
    text-align: left;
    padding: 8px 16px;
}

.cnm-history-table td {
    background: var(--cnm-surface-inset);
    border-top: 1px solid var(--cnm-surface-border-subtle);
    border-bottom: 1px solid var(--cnm-surface-border-subtle);
    padding: 14px 16px;
    font-size: 13px;
}

.cnm-history-table tr td:first-child {
    border-top-left-radius: 10px;
    border-bottom-left-radius: 10px;
    border-left: 1px solid var(--cnm-surface-border-subtle);
}

.cnm-history-table tr td:last-child {
    border-top-right-radius: 10px;
    border-bottom-right-radius: 10px;
    border-right: 1px solid var(--cnm-surface-border-subtle);
}

/* Primary Button */
.cnm-btn-primary-action {
    width: 100%;
    padding: 14px 24px;
    border-radius: 10px;
    border: none;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.cnm-btn-primary-action:hover {
    transform: translateY(-1px);
    box-shadow: var(--cnm-shadow-card);
}

.cnm-btn-primary-action:active {
    transform: translateY(0);
}
</style>
