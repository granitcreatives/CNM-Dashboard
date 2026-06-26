<div class="cnm-card-header">
    <span class="cnm-title-section"><?php echo esc_html($title); ?></span>
    <?php if (isset($badge)): ?>
        <span class="cnm-label-small" style="<?php echo isset($badge_color) ? 'color: ' . esc_attr($badge_color) . ';' : ''; ?>"><?php echo esc_html($badge); ?></span>
    <?php endif; ?>
</div>
