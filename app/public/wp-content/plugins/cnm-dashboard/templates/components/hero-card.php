<div class="cnm-card cnm-hero-card cnm-s-gc-span-2 cnm-u-w-full">
    <h2 class="cnm-title-page cnm-u-mb-2"><?php echo esc_html($greeting); ?></h2>
    <p class="cnm-text-body cnm-u-mb-5">Next Mission: <strong class="cnm-s-c-primary-gold"><?php echo esc_html($nextMissionTitle); ?></strong></p>
    <div class="cnm-u-flex cnm-u-gap-3 cnm-u-w-full">
        <?php if ($hasActiveSession): ?>
            <?php echo cnm_view('components/cta-button', ['label' => 'Resume Focus Session', 'variant' => 'primary']); ?>
        <?php else: ?>
            <?php echo cnm_view('components/cta-button', ['label' => 'Start Next Mission', 'variant' => 'primary']); ?>
        <?php endif; ?>
        <?php echo cnm_view('components/cta-button', ['label' => 'View Planner', 'variant' => 'secondary']); ?>
    </div>
</div>
