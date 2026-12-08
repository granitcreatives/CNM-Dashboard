<div class="cnm-card cnm-empty-state cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-u-text-center cnm-u-x73fc9c cnm-u-x705e0a cnm-u-w-full">
    <div class="cnm-empty-icon cnm-u-x2db830 cnm-u-mb-3 cnm-u-xbf4b67">
        <?php echo isset($icon) ? $icon : '📦'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <span class="cnm-title-section cnm-u-mb-2"><?php echo esc_html($title); ?></span>
    <p class="cnm-text-body cnm-u-xdf6710 cnm-u-mb-5 cnm-u-x0f6b1e cnm-u-x751149"><?php echo esc_html($description); ?></p>
    <?php if (isset($action_label)): ?>
        <?php echo cnm_view('components/cta-button', [
            'label' => $action_label, 
            'variant' => $action_variant ?? 'primary', 
            'onclick' => $action_onclick ?? ''
        ]); ?>
    <?php endif; ?>
</div>
