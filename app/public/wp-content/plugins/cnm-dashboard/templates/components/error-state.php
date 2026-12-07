<div class="cnm-card cnm-error-state" role="alert" aria-live="assertive" style="border-color: var(--color-danger); display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 40px; min-height: 220px; width: 100%;">
    <div style="margin-bottom: 12px; color: var(--color-danger);" aria-hidden="true">
        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="8" x2="12" y2="12"></line>
            <line x1="12" y1="16" x2="12.01" y2="16"></line>
        </svg>
    </div>
    <span class="cnm-title-section" style="color: var(--color-danger); margin-bottom: 8px;"><?php echo esc_html($title ?? 'Could not load your study data'); ?></span>
    <p class="cnm-text-body" style="font-size: 14px; margin-bottom: 20px; color: var(--text-secondary); max-width: 360px;"><?php echo esc_html($description ?? 'We had trouble refreshing this section. Please check your internet connection and try again — your saved progress is safe.'); ?></p>
    <?php echo cnm_view('components/cta-button', [
        'label' => $action_label ?? 'Try Again',
        'variant' => 'secondary',
        'onclick' => $action_onclick ?? 'window.location.reload();'
    ]); ?>
</div>
