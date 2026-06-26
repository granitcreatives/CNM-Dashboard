<div class="cnm-card cnm-error-state" style="border-color: var(--color-danger); display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 40px; min-height: 220px; width: 100%;">
    <div style="font-size: 36px; margin-bottom: 12px; color: var(--color-danger);">
        ⚠️
    </div>
    <span class="cnm-title-section" style="color: var(--color-danger); margin-bottom: 8px;"><?php echo esc_html($title ?? 'Data Sync Failure'); ?></span>
    <p class="cnm-text-body" style="font-size: 14px; margin-bottom: 20px; color: var(--text-secondary); max-width: 320px;"><?php echo esc_html($description ?? 'Unable to connect to the orchestrator service. Please check your connection.'); ?></p>
    <?php echo cnm_view('components/cta-button', [
        'label' => $action_label ?? 'Retry Connection',
        'variant' => 'secondary',
        'onclick' => $action_onclick ?? 'window.location.reload();'
    ]); ?>
</div>
