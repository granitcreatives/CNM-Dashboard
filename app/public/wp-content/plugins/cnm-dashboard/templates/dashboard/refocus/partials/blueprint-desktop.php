<?php
/**
 * Partial: REFOCUS 90-Day Blueprint Desktop Workspace
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- ========================================================= -->
<!-- DESKTOP WORKSPACE (>= 860px)                              -->
<!-- ========================================================= -->
<div class="cnm-bp-desktop-view" id="cnmBpDesktopRoot">

    <!-- Goal & Horizon + Plan Status Card -->
    <section class="cnm-bp-card cnm-bp-goal-card" id="cnmBpDesktopGoalCard" aria-label="Blueprint goal and plan status">
        <div>
            <div class="cnm-bp-eyebrow">YOUR GOAL</div>
            <p class="cnm-bp-goal-text"><?php echo esc_html($goalStatement); ?></p>
            <?php if ($isConcluded): ?>
                <div class="cnm-bp-horizon-callout">
                    <span>Concluded <?php echo esc_html((string) $totalDays); ?>-day window &middot; Elapsed dates never mark work complete automatically.</span>
                </div>
            <?php elseif ($isShortened): ?>
                <div class="cnm-bp-horizon-callout">
                    <span>Shortened <?php echo esc_html((string) $totalDays); ?>-day plan before target exam (fewer than 90 days remain).</span>
                </div>
            <?php endif; ?>
        </div>

        <div class="cnm-bp-goal-meta">
            <div class="cnm-bp-dates-line">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                </svg>
                <span>
                    <?php echo esc_html($dateRangeLabel . ' · ' . $examPrepLabel); ?>
                    <?php if (!empty($examDateLabel)): ?>
                        &middot; <strong><?php echo esc_html((string) $examDateLabel); ?></strong>
                    <?php endif; ?>
                </span>
            </div>

            <?php echo $renderStatusPill($canEdit); ?>

            <p class="cnm-bp-status-explain"><?php echo esc_html($statusExplanation); ?></p>

            <?php if ($canEdit && count($statusActions) > 1): ?>
                <div class="cnm-bp-status-subactions">
                    <?php foreach ($statusActions as $act): ?>
                        <?php if (($act['kind'] ?? '') === 'link' && !empty($act['url'])): ?>
                            <a class="cnm-bp-link-action" href="<?php echo esc_url((string) $act['url']); ?>"><?php echo esc_html((string) $act['label']); ?></a>
                        <?php elseif (($act['kind'] ?? '') === 'modal'): ?>
                            <button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="open-adjust-modal"><?php echo esc_html((string) $act['label']); ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Review Date Line -->
    <div class="cnm-bp-review-line" id="cnmBpDesktopReviewLine">
        <?php echo esc_html($reviewSummaryLine); ?>
    </div>

    <!-- 2-Column Main Grid -->
    <div class="cnm-bp-desktop-grid">

        <!-- Left Column: Three Phases -> Current Priorities -> Next Milestone -->
        <div class="cnm-bp-col-left">

            <!-- 1. Three Phases Roadmap -->
            <section class="cnm-bp-card" id="cnmBpDesktopRoadmapCard" aria-labelledby="cnmBpRoadmapHeading">
                <div class="cnm-bp-section-head">
                    <h2 class="cnm-bp-section-title" id="cnmBpRoadmapHeading"><?php echo esc_html($roadmapHeading); ?></h2>
                    <span class="cnm-bp-section-note"><?php echo esc_html($roadmapNote); ?></span>
                </div>

                <div class="cnm-bp-phases-row">
                    <?php foreach ($phasePlans as $idx => $ph): ?>
                        <?php
                        $pNum = (int) ($ph['phase_num'] ?? ($idx + 1));
                        $isSel = ($pNum === $activePhaseNum);
                        $pDaysCount = (int) ($ph['days_count'] ?? 0);
                        ?>
                        <?php if ($idx > 0): ?>
                            <div class="cnm-bp-phase-arrow" aria-hidden="true">&rarr;</div>
                        <?php endif; ?>
                        <article class="cnm-bp-phase-card<?php echo $isSel ? ' is-selected' : ''; ?>"
                                 data-phase-card="<?php echo esc_attr((string) $pNum); ?>">
                            <div>
                                <div class="cnm-bp-phase-top">
                                    <span class="cnm-bp-phase-num"><?php echo esc_html((string) ($ph['badge_num'] ?? ('0' . $pNum))); ?></span>
                                    <div>
                                        <h3 class="cnm-bp-phase-title"><?php echo esc_html((string) ($ph['title'] ?? '')); ?></h3>
                                        <div class="cnm-bp-phase-days">
                                            <?php if ($pDaysCount > 0): ?>
                                                <div><?php echo esc_html((string) ($ph['days_label'] ?? '')); ?></div>
                                                <div><?php echo esc_html((string) ($ph['date_range_short'] ?? '')); ?></div>
                                            <?php else: ?>
                                                <div>Not needed in <?php echo esc_html((string) $totalDays); ?>-day window</div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <p class="cnm-bp-phase-summary"><?php echo esc_html((string) ($ph['summary'] ?? '')); ?></p>
                            </div>
                            <div class="cnm-bp-phase-actions">
                                <button type="button"
                                        class="cnm-bp-link-action cnm-bp-link-action--gold"
                                        data-bp-action="select-phase"
                                        data-phase-num="<?php echo esc_attr((string) $pNum); ?>"
                                        aria-pressed="<?php echo $isSel ? 'true' : 'false'; ?>">
                                    View phase &rarr;
                                </button>
                                <?php if ($canEdit && $pDaysCount > 0): ?>
                                    <button type="button"
                                            class="cnm-bp-link-action"
                                            data-bp-action="open-phase-modal"
                                            data-phase-num="<?php echo esc_attr((string) $pNum); ?>">
                                        Edit
                                    </button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- 2. Current Phase Priorities -->
            <section class="cnm-bp-card" id="cnmBpDesktopPrioritiesCard" aria-labelledby="cnmBpPrioritiesHeading">
                <div class="cnm-bp-section-head">
                    <h2 class="cnm-bp-section-title" id="cnmBpPrioritiesHeading">This phase&rsquo;s priorities</h2>
                    <?php if ($canEdit): ?>
                        <button type="button"
                                class="cnm-bp-link-action"
                                data-bp-action="open-phase-modal"
                                data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>">
                            Edit priorities &rarr;
                        </button>
                    <?php else: ?>
                        <span class="cnm-bp-section-note">Phase <?php echo esc_html((string) ($activePhase['badge_num'] ?? '01')); ?> &middot; <?php echo esc_html((string) ($activePhase['days_label'] ?? '')); ?></span>
                    <?php endif; ?>
                </div>

                <div class="cnm-bp-prio-list">
                    <?php foreach ($activePrios as $prio): ?>
                        <?php
                        $sKey = (string) ($prio['subject_key'] ?? 'general');
                        $rCode = (string) ($prio['rating'] ?? 'Unrated');
                        $rClass = match ($rCode) {
                            'C' => 'cnm-bp-rating-val--c',
                            'B' => 'cnm-bp-rating-val--b',
                            'A' => 'cnm-bp-rating-val--a',
                            'N/A' => 'cnm-bp-rating-val--na',
                            default => 'cnm-bp-rating-val--unrated',
                        };
                        $rNote = !empty($prio['rating_note']) ? ' (' . (string) $prio['rating_note'] . ')' : '';
                        $linkObj = is_array($prio['learning_link'] ?? null) ? $prio['learning_link'] : [];
                        ?>
                        <div class="cnm-bp-prio-row">
                            <div class="cnm-bp-prio-subj-col cnm-bp-subj--<?php echo esc_attr($sKey); ?>">
                                <span class="cnm-bp-subj-tile"><?php echo $renderSubjectIcon($sKey); ?></span>
                                <span class="cnm-bp-subj-label"><?php echo esc_html((string) ($prio['subject'] ?? 'Physics')); ?></span>
                            </div>
                            <div class="cnm-bp-prio-main">
                                <h3 class="cnm-bp-prio-topic"><?php echo esc_html((string) ($prio['display_topic'] ?? ($prio['chapter'] ?? ''))); ?></h3>
                                <div class="cnm-bp-prio-work">
                                    <?php echo esc_html((string) ($prio['recommended_work'] ?? '')); ?>
                                    &middot; Your rating:
                                    <span class="cnm-bp-rating-val <?php echo esc_attr($rClass); ?>">
                                        <?php echo esc_html($rCode . $rNote); ?>
                                    </span>
                                </div>
                                <div class="cnm-bp-prio-link-row">
                                    <?php if (!empty($linkObj['available']) && !empty($linkObj['url'])): ?>
                                        <a class="cnm-bp-lesson-link" href="<?php echo esc_url((string) $linkObj['url']); ?>">
                                            <?php echo esc_html((string) ($linkObj['label'] ?? 'Open lesson →')); ?>
                                        </a>
                                    <?php elseif (!empty($linkObj['gap_label'])): ?>
                                        <span class="cnm-bp-lesson-gap"><?php echo esc_html((string) $linkObj['gap_label']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="cnm-bp-prio-reason">
                                <?php echo esc_html((string) ($prio['reason'] ?? '')); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <p class="cnm-bp-assumption-footnote">
                    Exam weightage percentages (model v2025.1) are internal planning assumptions, not verified historical exam analysis. Missing prerequisite or teaching schedule information remains unknown.
                </p>
            </section>

            <!-- 3. Next Milestone -->
            <section class="cnm-bp-card" id="cnmBpDesktopMilestoneCard" aria-labelledby="cnmBpMilestoneHeading">
                <div class="cnm-bp-ms-head">
                    <div class="cnm-bp-ms-head-left">
                        <svg class="cnm-bp-ms-target-icon" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>
                        </svg>
                        <div>
                            <div class="cnm-bp-ms-eyebrow">Next milestone</div>
                            <h2 class="cnm-bp-ms-title" id="cnmBpMilestoneHeading"><?php echo esc_html((string) ($activeMs['title'] ?? '')); ?></h2>
                            <div class="cnm-bp-ms-date">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                                </svg>
                                <span><?php echo esc_html((string) ($activeMs['target_date_label'] ?? '')); ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
                        <span class="cnm-bp-ms-note">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                            <span>Criteria distinguish self-report vs independent reassessment.</span>
                        </span>
                        <?php if ($canEdit): ?>
                            <button type="button"
                                    class="cnm-bp-link-action"
                                    data-bp-action="open-phase-modal"
                                    data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>"
                                    data-focus-section="milestone">
                                Edit milestone &rarr;
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cnm-bp-crit-list">
                    <?php foreach ($activeCriteria as $crit): ?>
                        <?php
                        $sKey = (string) ($crit['status_key'] ?? 'not_attempted');
                        $pillCls = 'cnm-bp-crit-pill';
                        if ($sKey === 'independent_verified') {
                            $pillCls .= ' cnm-bp-crit-pill--verified';
                        } elseif ($sKey === 'self_reported_complete') {
                            $pillCls .= ' cnm-bp-crit-pill--self';
                        } elseif ($sKey === 'assisted_practice') {
                            $pillCls .= ' cnm-bp-crit-pill--assisted';
                        }
                        ?>
                        <div class="cnm-bp-crit-row" data-criterion-status="<?php echo esc_attr($sKey); ?>">
                            <div class="cnm-bp-crit-left">
                                <?php echo $renderCriterionIcon((string) ($crit['icon_kind'] ?? 'circle_empty')); ?>
                                <div>
                                    <div class="cnm-bp-crit-text"><?php echo esc_html((string) ($crit['text'] ?? '')); ?></div>
                                    <div class="cnm-bp-crit-source"><?php echo esc_html((string) ($crit['evidence_source_label'] ?? '')); ?></div>
                                </div>
                            </div>
                            <span class="<?php echo esc_attr($pillCls); ?>">
                                <?php echo esc_html((string) ($crit['status_label'] ?? 'Not attempted')); ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

        </div>

        <!-- Right Column: Weekly Commitment -> Mentor Guidance -> Independent Planning Action -->
        <div class="cnm-bp-col-right">

            <!-- 1. Capacity ("Your weekly commitment") -->
            <section class="cnm-bp-card" id="cnmBpDesktopCapacityCard" aria-labelledby="cnmBpCapacityHeading">
                <h2 class="cnm-bp-section-title" id="cnmBpCapacityHeading"><?php echo esc_html((string) ($capacityCard['heading'] ?? 'Your weekly commitment')); ?></h2>

                <div class="cnm-bp-cap-numbers">
                    <span class="cnm-bp-cap-committed"><?php echo esc_html($committedLabel); ?></span>
                    <span>committed /</span>
                    <span class="cnm-bp-cap-available"><?php echo esc_html($availableLabel); ?></span>
                    <?php if ($hasExplicitAvail): ?>
                        <span>available</span>
                    <?php endif; ?>
                </div>

                <p class="cnm-bp-cap-buffer<?php echo $isOverloaded ? ' cnm-bp-cap-buffer--over' : ''; ?>">
                    <?php echo esc_html($bufferLine); ?>
                </p>

                <div class="cnm-bp-meter-track"
                     role="img"
                     aria-label="<?php echo esc_attr($graphicMeasureLabel); ?>">
                    <div class="cnm-bp-meter-fill<?php echo $isOverloaded ? ' cnm-bp-meter-fill--over' : ''; ?>"
                         data-committed-bar-pct="<?php echo esc_attr((string) $committedBarPct); ?>"
                         style="width: <?php echo esc_attr((string) $committedBarPct); ?>%;"></div>
                    <div class="cnm-bp-meter-buffer"
                         style="width: <?php echo esc_attr((string) $bufferBarPct); ?>%;"></div>
                </div>
                <p class="cnm-bp-meter-caption"><?php echo esc_html($graphicMeasureLabel); ?></p>

                <div class="cnm-bp-recorded-box">
                    <div class="cnm-bp-recorded-eyebrow">Recorded execution (separate from planned capacity)</div>
                    <p class="cnm-bp-recorded-text"><?php echo esc_html($completedSummaryLine); ?></p>
                </div>

                <div class="cnm-bp-cap-source">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                    <span><?php echo esc_html($capSourceLine); ?></span>
                </div>

                <div class="cnm-u-flex cnm-u-items-center cnm-u-flex-wrap cnm-gap-3">
                    <a class="cnm-bp-link-action" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                        Review commitments &rarr;
                    </a>
                    <?php if ($canEdit): ?>
                        <button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="open-adjust-modal">
                            <?php echo $hasExplicitAvail ? 'Edit hours' : 'Set weekly hours &rarr;'; ?>
                        </button>
                    <?php endif; ?>
                </div>
            </section>

            <!-- 2. Supporting Mentor Guidance (Stripped for Parent Viewers) -->
            <?php if ($mentorVisible): ?>
                <section class="cnm-bp-card" id="cnmBpDesktopMentorCard" aria-labelledby="cnmBpMentorHeading">
                    <h2 class="cnm-bp-section-title" id="cnmBpMentorHeading"><?php echo esc_html((string) ($mentorGuidance['heading'] ?? 'Mentor guidance')); ?></h2>
                    <div class="cnm-bp-mentor-layout">
                        <?php if ($mentorAssigned): ?>
                            <span class="cnm-bp-mentor-avatar" aria-hidden="true"><?php echo esc_html($mentorInitials); ?></span>
                        <?php else: ?>
                            <span class="cnm-bp-mentor-avatar cnm-bp-mentor-avatar--unassigned" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </span>
                        <?php endif; ?>
                        <div>
                            <span class="cnm-bp-mentor-badge"><?php echo esc_html($mentorBadge); ?></span>
                            <p class="cnm-bp-mentor-text"><?php echo esc_html($mentorBody); ?></p>
                            <?php if (!empty($mentorActionLabel) && !empty($mentorActionUrl)): ?>
                                <a class="cnm-bp-link-action" href="<?php echo esc_url((string) $mentorActionUrl); ?>">
                                    <?php echo esc_html((string) $mentorActionLabel); ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- 3. Independent Planning Action Area (Available With or Without Mentor) -->
            <section class="cnm-bp-card" id="cnmBpDesktopPlanningCard" aria-labelledby="cnmBpPlanningHeading">
                <h2 class="cnm-bp-plan-cta-title" id="cnmBpPlanningHeading">Turn your roadmap into this week&rsquo;s plan</h2>
                <?php if ($canEdit): ?>
                    <button type="button"
                            class="cnm-bp-btn cnm-bp-btn--gold cnm-bp-btn--full"
                            id="cnmBpDesktopPlanWeekBtn"
                            data-bp-action="open-plan-week-modal">
                        <span>Plan this week</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                    <p class="cnm-bp-plan-cta-note">Review suggested work before scheduling.</p>
                <?php else: ?>
                    <a class="cnm-bp-btn cnm-bp-btn--full" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                        <span>View Weekly Planner</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <p class="cnm-bp-plan-cta-note">Parent view is read-only.</p>
                <?php endif; ?>
                <?php if ($canEdit): ?>
                    <a class="cnm-bp-link-action" href="<?php echo esc_url($weeklyReviewUrl); ?>">
                        View previous reviews &rarr;
                    </a>
                <?php endif; ?>
            </section>

        </div>
    </div>
</div>
