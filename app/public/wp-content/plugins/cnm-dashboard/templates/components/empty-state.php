<div class="cnm-card cnm-empty-state cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-u-text-center cnm-p-10 cnm-min-h-panel cnm-u-w-full">
    <div class="cnm-empty-icon cnm-fs-hero cnm-u-mb-3 cnm-text-muted">
        <?php echo isset($icon) ? $icon : '📦'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <span class="cnm-title-section cnm-u-mb-2"><?php echo esc_html($title); ?></span>
    <p class="cnm-text-body cnm-fs-base cnm-u-mb-5 cnm-text-secondary cnm-max-w-xs"><?php echo esc_html($description); ?></p>
    <?php if (isset($action_label)): ?>
        <?php echo cnm_view('components/cta-button', [
            'label' => $action_label, 
            'variant' => $action_variant ?? 'primary', 
            'onclick' => $action_onclick ?? ''
        ]); ?>
    <?php endif; ?>
</div>
