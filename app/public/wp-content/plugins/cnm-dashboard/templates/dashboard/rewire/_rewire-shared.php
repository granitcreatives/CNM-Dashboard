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
    animation: cnmFadeIn 0.3s ease-in-out;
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
