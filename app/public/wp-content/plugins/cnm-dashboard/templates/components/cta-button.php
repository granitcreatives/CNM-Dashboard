<button class="cnm-btn <?php echo (isset($variant) && $variant === 'secondary') ? 'cnm-btn-secondary' : 'cnm-btn-primary'; ?>" 
        <?php echo isset($id) ? 'id="' . esc_attr($id) . '"' : ''; ?>
        <?php echo isset($onclick) ? 'onclick="' . esc_attr($onclick) . '"' : ''; ?>
        <?php echo (isset($disabled) && $disabled) ? 'disabled' : ''; ?>>
    <?php if (isset($icon)): ?>
        <span class="cnm-btn-icon"><?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
    <?php endif; ?>
    <span><?php echo esc_html($label); ?></span>
</button>
