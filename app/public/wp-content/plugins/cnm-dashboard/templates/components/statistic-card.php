<div class="cnm-card cnm-stat-card">
    <?php echo cnm_view('components/card-header', [
        'title' => $title, 
        'badge' => $badge ?? null, 
        'badge_color' => $badge_color ?? null
    ]); ?>
    
    <div class="cnm-stat-body" style="display: flex; align-items: baseline; gap: 8px; margin: 12px 0;">
        <span class="cnm-title-dashboard" style="font-size: 38px; line-height: 1;"><?php echo esc_html($value); ?></span>
        <?php if (isset($unit)): ?>
            <span class="cnm-text-body" style="color: var(--text-muted);"><?php echo esc_html($unit); ?></span>
        <?php endif; ?>
    </div>
    
    <?php if (isset($footer_text)): ?>
        <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary);"><?php echo esc_html($footer_text); ?></p>
    <?php endif; ?>
    
    <?php if (isset($actions)): ?>
        <?php echo cnm_view('components/card-footer', ['content' => $actions]); ?>
    <?php endif; ?>
</div>
