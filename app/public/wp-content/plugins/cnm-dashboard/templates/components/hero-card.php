<div class="cnm-card cnm-hero-card" style="grid-column: span 2; width: 100%;">
    <h2 class="cnm-title-page" style="margin-bottom: 8px;"><?php echo esc_html($greeting); ?></h2>
    <p class="cnm-text-body" style="margin-bottom: 20px;">Next Mission: <strong style="color: var(--primary-gold);"><?php echo esc_html($nextMissionTitle); ?></strong></p>
    <div style="display: flex; gap: 12px; width: 100%;">
        <?php if ($hasActiveSession): ?>
            <?php echo cnm_view('components/cta-button', ['label' => 'Resume Focus Session', 'variant' => 'primary']); ?>
        <?php else: ?>
            <?php echo cnm_view('components/cta-button', ['label' => 'Start Next Mission', 'variant' => 'primary']); ?>
        <?php endif; ?>
        <?php echo cnm_view('components/cta-button', ['label' => 'View Planner', 'variant' => 'secondary']); ?>
    </div>
</div>
