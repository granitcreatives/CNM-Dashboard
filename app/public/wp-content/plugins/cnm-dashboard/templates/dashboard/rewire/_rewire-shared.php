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
    color: #e2e8f0;
    opacity: 1 !important;
}

/* Operator & Progress Radar Shared Design System */
.cnm-operator-v1-layout {
    width: 100%;
    max-width: 1200px;
    margin: 0 auto;
    padding: 24px;
    color: #FFFFFF;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    opacity: 1 !important;
}
.cnm-op-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #1A1A1A;
    flex-wrap: wrap;
    gap: 16px;
}
.cnm-op-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.2px;
    color: #D6AF36;
    text-transform: uppercase;
}
.cnm-op-title {
    font-size: 28px;
    font-weight: 800;
    margin: 4px 0 6px 0;
    color: #FFFFFF;
}
.cnm-op-subtitle {
    font-size: 14px;
    color: #A1A1AA;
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
    background: #101010;
    border: 1px solid #1A1A1A;
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 12px;
    color: #A1A1AA;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.cnm-op-meta-pill strong, .cnm-op-pill-val {
    color: #FFFFFF;
    font-weight: 600;
}
.cnm-op-pill-gold {
    border-color: rgba(214, 175, 54, 0.4);
    background: rgba(214, 175, 54, 0.08);
}
.cnm-op-pill-gold .cnm-op-pill-val {
    color: #D6AF36;
}
.cnm-op-card {
    background: #101010;
    border: 1px solid #1A1A1A;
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
    color: #FFFFFF;
    margin: 0;
}
.cnm-op-badge-subtle {
    font-size: 12px;
    color: #71717A;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.06);
    padding: 4px 10px;
    border-radius: 6px;
}
.cnm-op-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
}
.cnm-op-stat-box {
    background: #0A0A0A;
    border: 1px solid #1A1A1A;
    border-radius: 12px;
    padding: 16px;
}
.cnm-op-stat-label {
    font-size: 12px;
    color: #71717A;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: block;
    margin-bottom: 6px;
}
.cnm-op-stat-value {
    font-size: 26px;
    font-weight: 800;
    color: #FFFFFF;
    margin-bottom: 4px;
}
.cnm-op-stat-unit {
    font-size: 16px;
    font-weight: 600;
    color: #D6AF36;
    margin-left: 2px;
}
.cnm-op-stat-subtext {
    font-size: 11px;
    color: #71717A;
    margin-top: 4px;
}
.cnm-radar-period-switch {
    display: inline-flex;
    background: #0A0A0A;
    border: 1px solid #1A1A1A;
    border-radius: 8px;
    padding: 3px;
    gap: 2px;
}
.cnm-radar-period-btn {
    background: transparent;
    border: none;
    color: #71717A;
    font-size: 12px;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 6px;
    cursor: pointer;
    transition: all 0.2s;
}
.cnm-radar-period-btn.active {
    background: #1A1A1A;
    color: #D6AF36;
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
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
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
    color: #ffffff;
    margin: 0;
    line-height: 1.2;
}

.cnm-page-subtitle {
    font-size: 14px;
    color: #94a3b8;
    margin: 0;
}

.cnm-header-badge {
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    padding: 6px 14px;
    border-radius: 99px;
    font-size: 12px;
    font-weight: 700;
    color: #cbd5e1;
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
    background: rgba(15, 23, 42, 0.6);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 16px;
    padding: 24px;
    backdrop-filter: blur(12px);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
    margin-bottom: 24px;
}

.cnm-card-section-title {
    font-size: 11px;
    font-weight: 800;
    color: #64748b;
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
    color: #cbd5e1;
}

.cnm-select-field, .cnm-text-input, .cnm-textarea-field {
    width: 100%;
    padding: 12px 16px;
    background: rgba(15, 23, 42, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 10px;
    color: #ffffff;
    font-size: 14px;
    font-family: inherit;
    transition: all 0.2s ease;
    box-sizing: border-box;
}

.cnm-select-field:focus, .cnm-text-input:focus, .cnm-textarea-field:focus {
    outline: none;
    border-color: #38bdf8;
    box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.15);
}

.cnm-select-field option {
    background: #0f172a;
    color: #ffffff;
}

/* Sidebar Panel */
.cnm-sidebar-stack {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.cnm-sidebar-card {
    background: rgba(15, 23, 42, 0.6);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 14px;
    padding: 20px;
}

.cnm-stats-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
}

.cnm-stat-box {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.05);
    padding: 12px;
    border-radius: 10px;
    text-align: center;
}

.cnm-stat-number {
    font-size: 20px;
    font-weight: 800;
    color: #ffffff;
}

.cnm-stat-label {
    font-size: 11px;
    color: #94a3b8;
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
    color: #64748b;
    text-transform: uppercase;
    text-align: left;
    padding: 8px 16px;
}

.cnm-history-table td {
    background: rgba(255, 255, 255, 0.02);
    border-top: 1px solid rgba(255, 255, 255, 0.05);
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    padding: 14px 16px;
    font-size: 13px;
}

.cnm-history-table tr td:first-child {
    border-top-left-radius: 10px;
    border-bottom-left-radius: 10px;
    border-left: 1px solid rgba(255, 255, 255, 0.05);
}

.cnm-history-table tr td:last-child {
    border-top-right-radius: 10px;
    border-bottom-right-radius: 10px;
    border-right: 1px solid rgba(255, 255, 255, 0.05);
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
    box-shadow: 0 8px 20px rgba(0,0,0,0.3);
}

.cnm-btn-primary-action:active {
    transform: translateY(0);
}
</style>
