<?php
/**
 * Partial: REFOCUS Overview Momentum Strip & Execution Velocity Drawer
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<?php if ($momentum !== null): ?>
    <!-- E. MOMENTUM STRIP (Consistency & Recent Win) -->
    <section class="cnm-rh-momentum" id="cnmRhMomentumStrip" aria-label="Consistency and recent wins">
        <div class="cnm-rh-momentum-items">
            <?php if (!empty($momentum['has_evidence'])): ?>
                <?php if (!empty($momentum['streak_label'])): ?>
                    <div class="cnm-rh-momentum-item" id="cnmRhStreakText">
                        <span class="cnm-rh-momentum-icon cnm-text-gold" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                            </svg>
                        </span>
                        <span class="cnm-rh-momentum-body">
                            <span><?php echo esc_html((string) $momentum['streak_label']); ?></span>
                        </span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($momentum['streak_label']) && !empty($momentum['recent_win'])): ?>
                    <span class="cnm-rh-momentum-divider" aria-hidden="true"></span>
                <?php endif; ?>

                <?php if (!empty($momentum['recent_win']) && is_array($momentum['recent_win'])): ?>
                    <div class="cnm-rh-momentum-item" id="cnmRhRecentWinText">
                        <span class="cnm-rh-momentum-icon cnm-text-success" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>
                            </svg>
                        </span>
                        <span class="cnm-rh-momentum-body">
                            <span>Recent win: <?php echo esc_html((string) $momentum['recent_win']['title']); ?></span>
                            <?php if (!empty($momentum['recent_win']['evidence_label'])): ?>
                                <span class="cnm-rh-provenance-tag"><?php echo esc_html((string) $momentum['recent_win']['evidence_label']); ?></span>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="cnm-rh-momentum-item" id="cnmRhMomentumEmptyText">
                    <span class="cnm-rh-momentum-icon cnm-text-gold" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>
                        </svg>
                    </span>
                    <span class="cnm-rh-momentum-body">
                        <span><?php echo esc_html((string) ($momentum['empty_copy'] ?? 'Your wins and consistency will appear as you begin.')); ?></span>
                    </span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($momentum['wins_link'])): ?>
            <a class="cnm-rh-gold-link cnm-mt-0"
               id="cnmRhViewWinsLink"
              
               href="<?php echo esc_url((string) $momentum['wins_link']['url']); ?>">
                <span><?php echo esc_html((string) $momentum['wins_link']['label']); ?></span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        <?php endif; ?>
    </section>
<?php endif; ?>

<!-- Progressively Disclosed Execution Velocity & Quick Launch Tools -->
<div class="cnm-progressive-drawer" id="cnmRhQuickToolsDrawer" data-drawer-id="refocus-quick-tools">
    <button type="button"
            class="cnm-progressive-drawer__toggle cnm-u-minh-44 cnm-fs-base"
            aria-expanded="false"
            aria-controls="cnmRhQuickToolsDrawerBody"
           >
        <span class="cnm-progressive-drawer__label">More REFOCUS Execution Tools (25m Sprint, Daily Missions, Weekly Planner, Mock Autopsy)</span>
        <span class="cnm-progressive-drawer__caret cnm-fs-base" aria-hidden="true">Expand &#9662;</span>
    </button>
    <div class="cnm-progressive-drawer__body" id="cnmRhQuickToolsDrawerBody">
        <section class="cnm-rh-velocity-strip" id="cnmRhVelocityStrip" aria-label="Execution velocity and quick launch">
            <div class="cnm-rh-vel-meta">
                <div class="cnm-rh-vel-eyebrow">Execution Velocity &amp; Energy Alignment</div>
                <div class="cnm-rh-vel-stats">
                    <span class="cnm-rh-vel-headline" id="cnmRhVelocityHeadline"><?php echo esc_html($velHeadline); ?></span>
                    <span class="cnm-rh-vel-pill"><?php echo esc_html($velTodayBadge); ?></span>
                    <?php if ($velStreakBadge !== ''): ?>
                        <span class="cnm-rh-vel-pill cnm-rh-vel-pill--gold"><?php echo esc_html($velStreakBadge); ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="cnm-rh-vel-actions">
                <a class="cnm-rh-vel-btn cnm-rh-vel-btn--primary" id="cnmRhCmdFocusBtn" href="<?php echo esc_url($cmdFocusUrl); ?>">
                    <?php echo $isParentView ? 'View Focus Blocks' : '&#9889; Launch 25m Sprint'; ?>
                </a>
                <a class="cnm-rh-vel-btn" id="cnmRhCmdMissionsBtn" href="<?php echo esc_url($cmdMissionsUrl); ?>">Daily Missions</a>
                <a class="cnm-rh-vel-btn" id="cnmRhCmdPlannerBtn" href="<?php echo esc_url($cmdPlannerUrl); ?>">Weekly Planner</a>
                <a class="cnm-rh-vel-btn" id="cnmRhCmdAutopsyBtn" href="<?php echo esc_url($cmdAutopsyUrl); ?>">Mock Autopsy</a>
            </div>
        </section>
    </div>
</div>
