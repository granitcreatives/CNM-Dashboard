<div class="cnm-card cnm-progress-ring-card">
    <?php echo cnm_view('components/card-header', [
        'title' => $title, 
        'badge' => $badge ?? null
    ]); ?>
    
    <div style="display: flex; justify-content: center; align-items: center; margin: 24px 0; position: relative;">
        <svg width="120" height="120" viewBox="0 0 120 120" style="transform: rotate(-90deg);">
            <!-- Background track -->
            <circle cx="60" cy="60" r="52" fill="none" stroke="var(--border-color)" stroke-width="8"></circle>
            <!-- Gold Progress Track -->
            <?php 
                $percentage = is_numeric($value) ? min(100, max(0, (int) $value)) : 0;
                $radius = 52;
                $circumference = 2 * M_PI * $radius;
                $offset = $circumference - ($percentage / 100) * $circumference;
            ?>
            <circle cx="60" cy="60" r="52" fill="none" stroke="var(--primary-gold)" stroke-width="8" 
                    stroke-dasharray="<?php echo esc_attr($circumference); ?>" 
                    stroke-dashoffset="<?php echo esc_attr($offset); ?>" 
                    stroke-linecap="round"></circle>
        </svg>
        <div style="position: absolute; font-size: <?php echo empty($displayText) ? '22px' : '11px'; ?>; font-weight: 700; color: var(--text-primary); font-family: inherit; text-align: center; max-width: 90px; line-height: 1.2;">
            <?php echo esc_html($displayText ?? ($value . '%')); ?>
        </div>
    </div>
    
    <?php if (isset($footer_text)): ?>
        <p class="cnm-text-body" style="font-size: 13px; text-align: center; color: var(--text-secondary);"><?php echo esc_html($footer_text); ?></p>
    <?php endif; ?>
</div>
