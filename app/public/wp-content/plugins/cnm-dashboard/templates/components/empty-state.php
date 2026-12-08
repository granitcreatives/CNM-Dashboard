<div class="cnm-card cnm-empty-state cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-u-text-center cnm-s-p-40px cnm-s-minh-250px cnm-u-w-full">
    <div class="cnm-empty-icon cnm-s-fs-36px cnm-u-mb-3 cnm-s-c-text-muted">
        <?php echo isset($icon) ? $icon : '📦'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <span class="cnm-title-section cnm-u-mb-2"><?php echo esc_html($title); ?></span>
    <p class="cnm-text-body cnm-s-fs-14px cnm-u-mb-5 cnm-s-c-text-secondary cnm-s-maxw-320px"><?php echo esc_html($description); ?></p>
    <?php if (isset($action_label)): ?>
        <?php echo cnm_view('components/cta-button', [
            'label' => $action_label, 
            'variant' => $action_variant ?? 'primary', 
            'onclick' => $action_onclick ?? ''
        ]); ?>
    <?php endif; ?>
</div>
