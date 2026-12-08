<div class="cnm-card cnm-stat-card">
    <?php echo cnm_view('components/card-header', [
        'title' => $title, 
        'badge' => $badge ?? null, 
        'badge_color' => $badge_color ?? null
    ]); ?>
    
    <div class="cnm-stat-body cnm-u-flex cnm-u-x7f398f cnm-u-gap-2 cnm-u-xa79f08">
        <span class="cnm-title-dashboard cnm-u-x1c3abd cnm-u-x6b9c27"><?php echo esc_html($value); ?></span>
        <?php if (isset($unit)): ?>
            <span class="cnm-text-body cnm-u-xbf4b67"><?php echo esc_html($unit); ?></span>
        <?php endif; ?>
    </div>
    
    <?php if (isset($footer_text)): ?>
        <p class="cnm-text-body cnm-u-xeefff2 cnm-u-x0f6b1e"><?php echo esc_html($footer_text); ?></p>
    <?php endif; ?>
    
    <?php if (isset($actions)): ?>
        <?php echo cnm_view('components/card-footer', ['content' => $actions]); ?>
    <?php endif; ?>
</div>
