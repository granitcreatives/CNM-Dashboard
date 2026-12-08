<?php
/**
 * Partial: REFOCUS Overview Priority, Weekly Capacity & Mentor Supporting Cards
 */
if (!defined('ABSPATH')) {
    return;
}
?>
    <?php if ($priorityExp !== null): ?>
        <!-- B. PRIORITY EXPLANATION ("Why this comes first", concise summary + accessible disclosure) -->
        <?php
        $supportingFirst = !empty($priorityExp['supporting_lines'][0])
            ? (string) $priorityExp['supporting_lines'][0]
            : null;
        $hasDisagreement = !empty($priorityExp['disagreement_notice']);
        $priorityDisclosure = is_array($priorityExp['disclosure'] ?? null)
            ? $priorityExp['disclosure']
            : null;
        ?>
        <section class="cnm-rh-card" id="cnmRhPriorityCard" aria-labelledby="cnmRhPriorityTitle">
            <div class="cnm-rh-priority-head">
                <div class="cnm-rh-priority-title-group">
                    <span class="cnm-rh-bulb" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 18h6"/><path d="M10 22h4"/>
                            <path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/>
                        </svg>
                    </span>
                    <h2 class="cnm-rh-card-title-sm" id="cnmRhPriorityTitle"><?php echo esc_html((string) $priorityExp['heading']); ?></h2>
                </div>
                <?php if (!empty($priorityExp['tag'])): ?>
                    <span class="cnm-rh-pill"><?php echo esc_html((string) $priorityExp['tag']); ?></span>
                <?php endif; ?>
            </div>

            <?php if (!empty($priorityExp['headline'])): ?>
                <p class="cnm-rh-priority-headline" id="cnmRhPriorityHeadline"><?php echo esc_html((string) $priorityExp['headline']); ?></p>
            <?php endif; ?>

            <?php if ($supportingFirst !== null): ?>
                <p class="cnm-rh-priority-line<?php echo ($hasDisagreement && str_contains($supportingFirst, 'test evidence')) ? ' cnm-rh-priority-line--attention' : ''; ?>"
                   id="cnmRhPrioritySupport">
                    <?php echo esc_html($supportingFirst); ?>
                </p>
            <?php endif; ?>

            <?php if ($priorityDisclosure !== null && !empty($priorityDisclosure['items'])): ?>
                <details class="cnm-rh-disclosure" id="cnmRhWeightageDisclosure">
                    <summary>
                        <span class="cnm-rh-disclosure-chevron" aria-hidden="true">&#9656;</span>
                        <span><?php echo esc_html((string) ($priorityDisclosure['summary_label'] ?? 'Source & planning model details')); ?></span>
                    </summary>
                    <div class="cnm-rh-disclosure-panel">
                        <ul class="cnm-rh-disclosure-list">
                            <?php foreach ($priorityDisclosure['items'] as $dItem):
                                $dTone = (string) ($dItem['tone'] ?? 'neutral');
                                $dText = (string) ($dItem['text'] ?? '');
                                if ($dText === '') {
                                    continue;
                                }
                            ?>
                                <li<?php echo $dTone === 'attention' ? ' class="cnm-rh-disclosure-item--attention" id="cnmRhRatingDisagreement"' : ''; ?>>
                                    <?php if ($dTone === 'attention'): ?>
                                        <strong aria-hidden="true">&#9888; </strong>
                                    <?php endif; ?>
                                    <?php echo esc_html($dText); ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </details>
            <?php endif; ?>
        </section>
    <?php endif; ?>

</div>

<!-- RIGHT COLUMN: Weekly Summary + Guidance -->
<div class="cnm-rh-col cnm-rh-col-right">

    <?php if ($weeklySummary !== null): ?>
        <!-- C. WEEKLY CAPACITY & TODAY'S MISSION SUMMARY -->
        <section class="cnm-rh-card" id="cnmRhWeeklyCard" aria-labelledby="cnmRhWeeklyTitle">
            <h2 class="cnm-rh-card-title-sm" id="cnmRhWeeklyTitle"><?php echo esc_html((string) $weeklySummary['heading']); ?></h2>

            <?php if (($weeklySummary['mode'] ?? '') === 'no_plan'): ?>
                <div class="cnm-rh-no-plan-box">
                    <div class="cnm-rh-no-plan-row">
                        <div class="cnm-rh-no-plan-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                            </svg>
                        </div>
                        <p class="cnm-rh-no-plan-headline" id="cnmRhNoPlanText"><?php echo esc_html((string) $weeklySummary['status_headline']); ?></p>
                    </div>
                    <p class="cnm-rh-week-subcopy"><?php echo esc_html((string) $weeklySummary['status_subcopy']); ?></p>
                </div>
            <?php else: ?>
                <div class="cnm-rh-week-bar-label" id="cnmRhTimeAllocatedLabel"><?php echo esc_html((string) $weeklySummary['bar_label']); ?></div>
                <p class="cnm-rh-week-hours">
                    <strong><?php echo esc_html((string) $weeklySummary['planned_label']); ?></strong>
                    <span> / <?php echo esc_html((string) $weeklySummary['available_label']); ?></span>
                </p>

                <div class="cnm-rh-track"
                     role="img"
                     aria-label="<?php echo esc_attr((string) $weeklySummary['bar_label'] . ': ' . (string) $weeklySummary['planned_label'] . ' of ' . (string) $weeklySummary['available_label']); ?>">
                    <div class="cnm-rh-track-fill" style="width: <?php echo esc_attr((string) ($weeklySummary['within_capacity_bar_pct'] ?? 0)); ?>%;"></div>
                    <?php if (!empty($weeklySummary['is_overloaded']) && (float) ($weeklySummary['overflow_bar_pct'] ?? 0) > 0): ?>
                        <div class="cnm-rh-track-overflow"
                             id="cnmRhOverloadBarSegment"
                             style="width: <?php echo esc_attr((string) $weeklySummary['overflow_bar_pct']); ?>%;"></div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($weeklySummary['is_overloaded']) && !empty($weeklySummary['excess_label'])): ?>
                    <div class="cnm-rh-overload-badge" id="cnmRhOverloadBadge">
                        <span aria-hidden="true">&#9888;</span>
                        <span><?php echo esc_html((string) $weeklySummary['excess_label']); ?></span>
                    </div>
                <?php endif; ?>

                <p class="cnm-rh-week-subcopy"><?php echo esc_html((string) $weeklySummary['status_subcopy']); ?></p>

                <?php if (!empty($weeklySummary['missing_duration_note'])): ?>
                    <p class="cnm-rh-partial-note" id="cnmRhMissingDurationNote">
                        <?php echo esc_html((string) $weeklySummary['missing_duration_note']); ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($weeklySummary['today_line'])): ?>
                    <div class="cnm-rh-today-summary" id="cnmRhTodaySummaryLine">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                        </svg>
                        <span><?php echo esc_html((string) $weeklySummary['today_line']); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!$isParentView): ?>
                    <div class="cnm-rh-actions">
                        <?php if (!empty($weeklySummary['primary_link'])): ?>
                            <a class="cnm-rh-btn cnm-rh-btn-outline-gold"
                               id="cnmRhOpenWeeklyPlannerBtn"
                               href="<?php echo esc_url((string) $weeklySummary['primary_link']['url']); ?>">
                                <span><?php echo esc_html((string) $weeklySummary['primary_link']['label']); ?></span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        <?php endif; ?>

                        <?php if (!empty($weeklySummary['availability_action'])): ?>
                            <a class="cnm-rh-btn cnm-rh-btn-secondary cnm-rh-btn-full"
                               id="cnmRhSetAvailabilityBtn"
                               href="<?php echo esc_url((string) $weeklySummary['availability_action']['url']); ?>">
                                <span><?php echo esc_html((string) $weeklySummary['availability_action']['label']); ?></span>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($guidance !== null): ?>
        <!-- D. GUIDANCE CARD (Immediately below Weekly Summary on mobile; compact unavailable state, zero fake play controls) -->
        <?php
        $guidanceKind = (string) ($guidance['kind'] ?? 'strategy_unavailable');
        $isGuidanceUnavailable = in_array($guidanceKind, ['strategy_unavailable', 'unavailable'], true);
        $hasPlayableMedia = !empty($guidance['has_playable_media']);
        ?>
        <section class="cnm-rh-card"
                 id="cnmRhGuidanceCard"
                 data-guidance-kind="<?php echo esc_attr($guidanceKind); ?>"
                 data-has-playable-media="<?php echo $hasPlayableMedia ? '1' : '0'; ?>"
                 aria-labelledby="cnmRhGuidanceTitle">
            <?php if (!empty($guidance['eyebrow'])): ?>
                <div class="cnm-rh-card-eyebrow" id="cnmRhGuidanceEyebrow"><?php echo esc_html((string) $guidance['eyebrow']); ?></div>
            <?php endif; ?>

            <?php if (!$isGuidanceUnavailable && !empty($guidance['has_media']) && !empty($guidance['thumbnail_url'])): ?>
                <div class="cnm-rh-guidance-visual" aria-hidden="true">
                    <img src="<?php echo esc_url((string) $guidance['thumbnail_url']); ?>" alt="">
                </div>
            <?php endif; ?>

            <div class="cnm-rh-guidance-header">
                <span class="cnm-rh-guidance-icon<?php echo $isGuidanceUnavailable ? ' cnm-rh-guidance-icon--unavailable' : ''; ?>" aria-hidden="true">
                    <?php if ($isGuidanceUnavailable): ?>
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/><path d="M12 8h.01"/><path d="M11 12h1v4h1"/>
                        </svg>
                    <?php elseif ($guidanceKind === 'mentor_feedback' || $guidanceKind === 'mentor_available'): ?>
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                        </svg>
                    <?php elseif ($guidanceKind === 'live_strategy_session'): ?>
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                        </svg>
                    <?php elseif ($hasPlayableMedia): ?>
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="6 4 20 12 6 20 6 4"/>
                        </svg>
                    <?php else: ?>
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
                        </svg>
                    <?php endif; ?>
                </span>

                <div class="cnm-rh-guidance-body">
                    <h2 class="cnm-rh-card-title-sm" id="cnmRhGuidanceTitle"><?php echo esc_html((string) $guidance['title']); ?></h2>
                    <?php if (!empty($guidance['meta_line'])): ?>
                        <p class="cnm-rh-guidance-meta" id="cnmRhGuidanceMeta"><?php echo esc_html((string) $guidance['meta_line']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($guidance['description'])): ?>
                        <p class="cnm-rh-guidance-desc" id="cnmRhGuidanceDesc"><?php echo esc_html((string) $guidance['description']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($guidance['action'])): ?>
                        <a class="cnm-rh-gold-link"
                           id="cnmRhGuidanceLink"
                           href="<?php echo esc_url((string) $guidance['action']['url']); ?>">
                            <span><?php echo esc_html((string) $guidance['action']['label']); ?></span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>
