<div class="cnm-card cnm-empty-state" style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 40px; min-height: 250px; width: 100%;">
    <div class="cnm-empty-icon" style="font-size: 36px; margin-bottom: 12px; color: var(--text-muted);">
        <?php echo isset($icon) ? $icon : '📦'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <span class="cnm-title-section" style="margin-bottom: 8px;"><?php echo esc_html($title); ?></span>
    <p class="cnm-text-body" style="font-size: 14px; margin-bottom: 20px; color: var(--text-secondary); max-width: 320px;"><?php echo esc_html($description); ?></p>
    <?php if (isset($action_label)): ?>
        <?php echo cnm_view('components/cta-button', [
            'label' => $action_label, 
            'variant' => $action_variant ?? 'primary', 
            'onclick' => $action_onclick ?? ''
        ]); ?>
    <?php endif; ?>
</div>
