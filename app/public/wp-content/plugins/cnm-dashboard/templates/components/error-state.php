<div class="cnm-card cnm-error-state cnm-u-x8efa8d cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-u-text-center cnm-u-x73fc9c cnm-u-x522800 cnm-u-w-full" role="alert" aria-live="assertive">
    <div aria-hidden="true" class="cnm-u-mb-3 cnm-u-x1f6293">
        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="8" x2="12" y2="12"></line>
            <line x1="12" y1="16" x2="12.01" y2="16"></line>
        </svg>
    </div>
    <span class="cnm-title-section cnm-u-x1f6293 cnm-u-mb-2"><?php echo esc_html($title ?? 'Could not load your study data'); ?></span>
    <p class="cnm-text-body cnm-u-xdf6710 cnm-u-mb-5 cnm-u-x0f6b1e cnm-u-x5f9af0"><?php echo esc_html($description ?? 'We had trouble refreshing this section. Please check your internet connection and try again — your saved progress is safe.'); ?></p>
    <?php echo cnm_view('components/cta-button', [
        'label' => $action_label ?? 'Try Again',
        'variant' => 'secondary',
        'onclick' => $action_onclick ?? 'window.location.reload();'
    ]); ?>
</div>
