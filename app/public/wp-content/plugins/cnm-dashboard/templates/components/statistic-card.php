<div class="cnm-card cnm-stat-card">
    <?php echo cnm_view('components/card-header', [
        'title' => $title, 
        'badge' => $badge ?? null, 
        'badge_color' => $badge_color ?? null
    ]); ?>
    
    <div class="cnm-stat-body cnm-u-flex cnm-s-ai-baseline cnm-u-gap-2 cnm-s-m-12px-0">
        <span class="cnm-title-dashboard cnm-s-fs-38px cnm-s-lh-1"><?php echo esc_html($value); ?></span>
        <?php if (isset($unit)): ?>
            <span class="cnm-text-body cnm-s-c-text-muted"><?php echo esc_html($unit); ?></span>
        <?php endif; ?>
    </div>
    
    <?php if (isset($footer_text)): ?>
        <p class="cnm-text-body cnm-s-fs-13px cnm-s-c-text-secondary"><?php echo esc_html($footer_text); ?></p>
    <?php endif; ?>
    
    <?php if (isset($actions)): ?>
        <?php echo cnm_view('components/card-footer', ['content' => $actions]); ?>
    <?php endif; ?>
</div>
