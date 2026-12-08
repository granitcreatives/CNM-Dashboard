<?php
/**
 * Partial: REFOCUS 90-Day Blueprint Mobile Flow
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- ========================================================= -->
<!-- MOBILE PRIORITISED FLOW (< 860px, Verified at 390px)      -->
<!-- Priority: Current Phase -> Milestone -> Plan this week    -->
<!-- ========================================================= -->
<div class="cnm-bp-mobile-view" id="cnmBpMobileRoot">

    <!-- Compact Goal & Dates Summary -->
    <div class="cnm-bp-mob-goal-summary">
        <div class="cnm-bp-mob-goal-top">
            <span><?php echo esc_html($goalShortMob); ?></span>
        </div>
        <button type="button"
                class="cnm-bp-link-action"
                data-bp-action="toggle-mobile-goal"
                aria-expanded="false">
            View goal &amp; dates &rarr;
        </button>
        <div class="cnm-bp-mob-goal-expanded" id="cnmBpMobileGoalDetails" hidden>
            <p class="cnm-u-m-0 cnm-text-primary cnm-u-font-semi"><?php echo esc_html($goalStatement); ?></p>
            <div>
                <?php echo esc_html($dateRangeLabel . ' · ' . $examPrepLabel); ?>
                <?php if (!empty($examDateLabel)): ?>
                    &middot; <strong><?php echo esc_html((string) $examDateLabel); ?></strong>
                <?php endif; ?>
            </div>
            <?php if ($isShortened): ?>
                <div class="cnm-text-gold-strong cnm-u-font-semi">Shortened <?php echo esc_html((string) $totalDays); ?>-day plan before exam.</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Review Date & Plan Status -->
    <p class="cnm-bp-mob-review-line"><?php echo esc_html($reviewSummaryLine); ?></p>
    <div>
        <?php echo $renderStatusPill($canEdit); ?>
        <p class="cnm-bp-status-explain cnm-u-mt-2"><?php echo esc_html($statusExplanation); ?></p>
    </div>

    <!-- 1. CURRENT PHASE -->
    <section class="cnm-bp-mob-phase-card" aria-label="Current phase">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2">
            <div class="cnm-bp-eyebrow cnm-u-m-0 cnm-text-muted">CURRENT PHASE</div>
            <?php if ($canEdit): ?>
                <button type="button"
                        class="cnm-bp-link-action cnm-u-minh-44 cnm-p-0"
                       
                        data-bp-action="open-phase-modal"
                        data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>">
                    Edit phase
                </button>
            <?php endif; ?>
        </div>
        <div class="cnm-bp-mob-phase-inner">
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-3">
                <span class="cnm-bp-phase-num cnm-bp-phase-num--gold"><?php echo esc_html((string) ($activePhase['badge_num'] ?? '01')); ?></span>
                <div>
                    <h2 class="cnm-u-m-0 cnm-fs-xl cnm-u-font-bold cnm-text-primary">
                        <?php echo esc_html((string) ($activePhase['title'] ?? '')); ?>
                    </h2>
                    <div class="cnm-fs-md cnm-text-muted cnm-mt-1">
                        <?php echo esc_html((string) ($activePhase['date_range_short'] ?? '') . ' · ' . (string) ($activePhase['days_label'] ?? '')); ?>
                    </div>
                </div>
            </div>
            <p class="cnm-mt-2 cnm-fs-base cnm-text-primary cnm-leading-snug">
                <?php echo esc_html((string) ($activePhase['summary'] ?? '')); ?>
            </p>
        </div>
    </section>

    <!-- 2. NEXT MILESTONE (Criterion Stacked Above Status Pill at 390px) -->
    <section class="cnm-bp-card cnm-p-4" aria-label="Next milestone">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-u-mb-2">
            <div class="cnm-bp-eyebrow cnm-u-m-0 cnm-text-muted">NEXT MILESTONE</div>
            <?php if ($canEdit): ?>
                <button type="button"
                        class="cnm-bp-link-action cnm-u-minh-44 cnm-p-0"
                       
                        data-bp-action="open-phase-modal"
                        data-phase-num="<?php echo esc_attr((string) $activePhaseNum); ?>"
                        data-focus-section="milestone">
                    Edit
                </button>
            <?php endif; ?>
        </div>

        <div class="cnm-u-flex cnm-u-items-start cnm-gap-3 cnm-u-mb-3">
            <svg class="cnm-bp-ms-target-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/>
            </svg>
            <div>
                <h2 class="cnm-mb-1 cnm-fs-xl cnm-u-font-bold cnm-text-primary cnm-leading-snug">
                    <?php echo esc_html((string) ($activeMs['title'] ?? '')); ?>
                </h2>
                <div class="cnm-bp-ms-date">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/>
                    </svg>
                    <span><?php echo esc_html((string) ($activeMs['target_date_label'] ?? '')); ?></span>
                </div>
            </div>
        </div>

        <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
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
                <div class="cnm-bp-mob-crit-card" data-mobile-criterion-card="1">
                    <div class="cnm-bp-mob-crit-top">
                        <?php echo $renderCriterionIcon((string) ($crit['icon_kind'] ?? 'circle_empty')); ?>
                        <div>
                            <div class="cnm-bp-crit-text"><?php echo esc_html((string) ($crit['text'] ?? '')); ?></div>
                            <div class="cnm-bp-crit-source"><?php echo esc_html((string) ($crit['evidence_source_label'] ?? '')); ?></div>
                        </div>
                    </div>
                    <div class="cnm-bp-mob-crit-status-wrap">
                        <span class="<?php echo esc_attr($pillCls); ?>">
                            <?php echo esc_html((string) ($crit['status_label'] ?? 'Not attempted')); ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 3. Primary Plan This Week Action -->
    <div>
        <?php if ($canEdit): ?>
            <button type="button"
                    class="cnm-bp-btn cnm-bp-btn--gold cnm-bp-btn--full"
                    id="cnmBpMobilePlanWeekBtn"
                    data-bp-action="open-plan-week-modal">
                <span>Plan this week</span>
                <span aria-hidden="true">&rarr;</span>
            </button>
            <p class="cnm-mt-2 cnm-u-text-center cnm-fs-md cnm-text-muted">
                Review suggested work before scheduling.
            </p>
        <?php else: ?>
            <a class="cnm-bp-btn cnm-bp-btn--full" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                View Weekly Planner &rarr;
            </a>
        <?php endif; ?>
    </div>

    <!-- 4. Collapsed Supporting Detail Accordions -->
    <details class="cnm-bp-mob-acc">
        <summary>
            <span class="cnm-bp-mob-acc-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>
                <span><?php echo esc_html($roadmapMobileLabel); ?></span>
            </span>
            <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
        </summary>
        <div class="cnm-bp-mob-acc-body">
            <?php foreach ($phasePlans as $ph): ?>
                <?php $pNum = (int) ($ph['phase_num'] ?? 1); ?>
                <div class="cnm-bp-mob-prio-card">
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2">
                        <strong><?php echo esc_html((string) ($ph['badge_num'] ?? '') . ' · ' . (string) ($ph['title'] ?? '')); ?></strong>
                        <span class="cnm-fs-sm cnm-text-muted"><?php echo esc_html((string) ($ph['days_label'] ?? '')); ?></span>
                    </div>
                    <div class="cnm-fs-md cnm-text-muted"><?php echo esc_html((string) ($ph['date_range_short'] ?? '')); ?></div>
                    <p class="cnm-my-1 cnm-fs-md cnm-text-primary"><?php echo esc_html((string) ($ph['summary'] ?? '')); ?></p>
                    <div class="cnm-u-flex cnm-u-gap-3">
                        <button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="select-phase" data-phase-num="<?php echo esc_attr((string) $pNum); ?>">View phase &rarr;</button>
                        <?php if ($canEdit && (int) ($ph['days_count'] ?? 0) > 0): ?>
                            <button type="button" class="cnm-bp-link-action" data-bp-action="open-phase-modal" data-phase-num="<?php echo esc_attr((string) $pNum); ?>">Edit</button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </details>

    <details class="cnm-bp-mob-acc">
        <summary>
            <span class="cnm-bp-mob-acc-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>
                <span>This phase&rsquo;s priorities &middot; <?php echo esc_html((string) count($activePrios)); ?> <?php echo count($activePrios) === 1 ? 'topic' : 'topics'; ?></span>
            </span>
            <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
        </summary>
        <div class="cnm-bp-mob-acc-body">
            <?php foreach ($activePrios as $prio): ?>
                <?php
                $sKey = (string) ($prio['subject_key'] ?? 'general');
                $linkObj = is_array($prio['learning_link'] ?? null) ? $prio['learning_link'] : [];
                $rNote = !empty($prio['rating_note']) ? ' (' . (string) $prio['rating_note'] . ')' : '';
                ?>
                <div class="cnm-bp-mob-prio-card">
                    <div class="cnm-bp-subj--<?php echo esc_attr($sKey); ?> cnm-fs-sm cnm-u-font-bold">
                        <span class="cnm-bp-subj-label"><?php echo esc_html((string) ($prio['subject'] ?? '')); ?></span>
                    </div>
                    <strong class="cnm-fs-body cnm-text-primary"><?php echo esc_html((string) ($prio['display_topic'] ?? ($prio['chapter'] ?? ''))); ?></strong>
                    <div class="cnm-fs-md cnm-text-muted">
                        <?php echo esc_html((string) ($prio['recommended_work'] ?? '') . ' · Your rating: ' . (string) ($prio['rating'] ?? 'Unrated') . $rNote); ?>
                    </div>
                    <div class="cnm-fs-md cnm-text-muted"><?php echo esc_html((string) ($prio['reason'] ?? '')); ?></div>
                    <?php if (!empty($linkObj['available']) && !empty($linkObj['url'])): ?>
                        <a class="cnm-bp-lesson-link" href="<?php echo esc_url((string) $linkObj['url']); ?>"><?php echo esc_html((string) ($linkObj['label'] ?? 'Open lesson →')); ?></a>
                    <?php elseif (!empty($linkObj['gap_label'])): ?>
                        <span class="cnm-bp-lesson-gap"><?php echo esc_html((string) $linkObj['gap_label']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </details>

    <details class="cnm-bp-mob-acc">
        <summary>
            <span class="cnm-bp-mob-acc-left">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <span>Weekly commitment &middot; <?php echo esc_html($mobCapLabel); ?></span>
            </span>
            <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
        </summary>
        <div class="cnm-bp-mob-acc-body cnm-pt-3">
            <p class="cnm-u-m-0 cnm-fs-base cnm-text-primary"><?php echo esc_html($bufferLine); ?></p>
            <div class="cnm-bp-meter-track" role="img" aria-label="<?php echo esc_attr($graphicMeasureLabel); ?>">
                <div class="cnm-bp-meter-fill<?php echo $isOverloaded ? ' cnm-bp-meter-fill--over' : ''; ?>" style="width: <?php echo esc_attr((string) $committedBarPct); ?>%;"></div>
                <div class="cnm-bp-meter-buffer" style="width: <?php echo esc_attr((string) $bufferBarPct); ?>%;"></div>
            </div>
            <p class="cnm-bp-meter-caption cnm-u-m-0"><?php echo esc_html($graphicMeasureLabel); ?></p>
            <div class="cnm-bp-recorded-box cnm-u-m-0">
                <div class="cnm-bp-recorded-eyebrow">Recorded execution (separate from planned capacity)</div>
                <p class="cnm-bp-recorded-text"><?php echo esc_html($completedSummaryLine); ?></p>
            </div>
            <a class="cnm-bp-link-action" href="<?php echo esc_url($weeklyPlannerUrl); ?>">Review commitments &rarr;</a>
        </div>
    </details>

    <?php if ($mentorVisible): ?>
        <details class="cnm-bp-mob-acc">
            <summary>
                <span class="cnm-bp-mob-acc-left">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span>Mentor guidance</span>
                </span>
                <span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span>
            </summary>
            <div class="cnm-bp-mob-acc-body cnm-pt-3">
                <span class="cnm-bp-mentor-badge cnm-self-start"><?php echo esc_html($mentorBadge); ?></span>
                <p class="cnm-bp-mentor-text cnm-u-m-0"><?php echo esc_html($mentorBody); ?></p>
                <?php if (!empty($mentorActionLabel) && !empty($mentorActionUrl)): ?>
                    <a class="cnm-bp-link-action" href="<?php echo esc_url((string) $mentorActionUrl); ?>"><?php echo esc_html((string) $mentorActionLabel); ?></a>
                <?php endif; ?>
            </div>
        </details>
    <?php endif; ?>

    <!-- 5. Mobile Bottom Adjust Blueprint Button -->
    <?php if ($canEdit): ?>
        <button type="button" class="cnm-bp-btn cnm-bp-btn--full" id="cnmBpMobileAdjustBtn" data-bp-action="open-adjust-modal">
            <span>Adjust blueprint</span>
        </button>
    <?php elseif ($isParentView): ?>
        <div class="cnm-bp-readonly-badge cnm-u-justify-center">Parent read-only view</div>
    <?php endif; ?>
</div>
