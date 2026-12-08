<?php
/**
 * Partial: REFOCUS Mock Autopsy Marks Accounting & Observations
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- 6. MARKS ACCOUNTING & REVIEWED SCORE BREAKDOWN -->
<div class="cnm-autopsy-card">
    <div class="cnm-autopsy-card-header">
        <div>
            <h3 class="cnm-autopsy-section-title">
                <span>🧮</span> Reviewed Score Breakdown (Marks Accounting)
            </h3>
            <span class="cnm-fs-xs cnm-u-color-muted">
                Exact arithmetic from reviewed questions — not guaranteed recoverable marks.
            </span>
        </div>
        <div class="cnm-fs-xs cnm-u-color-secondary cnm-bg-subtle cnm-pad-chip cnm-radius-sm cnm-border">
            Rule: <strong>+4 / -1 Question = 5 Marks Difference</strong> (4 Unearned + 1 Penalty)
        </div>
    </div>

    <!-- 3 Score Metric Tiles -->
    <div class="cnm-u-grid cnm-grid-auto-md cnm-gap-3 cnm-u-mb-5">
        <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3">
            <span class="cnm-autopsy-chip-lbl">Difference from full credit</span>
            <div id="cnmTotalDiffVal" class="cnm-fs-3xl cnm-fw-black cnm-u-text-gold cnm-u-mt-1">
                <?php echo esc_html((string) $marks['total_marks_difference']); ?> <span class="cnm-fs-md cnm-u-color-muted">Marks</span>
            </div>
            <div id="cnmTotalDiffSub" class="cnm-fs-xs cnm-u-color-muted cnm-mt-1">
                <?php echo esc_html((string) $marks['total_unearned_marks']); ?> unearned + <?php echo esc_html((string) $marks['total_penalty_marks']); ?> penalty across <?php echo (int) $marks['entries_with_marking']; ?> marked questions
            </div>
        </div>

        <div class="cnm-bg-inset cnm-border-warning cnm-radius-ctrl cnm-p-3">
            <span class="cnm-autopsy-chip-lbl">Unearned Marks (Positive Credit Lost)</span>
            <div id="cnmUnearnedVal" class="cnm-fs-3xl cnm-fw-black cnm-text-gold cnm-u-mt-1">
                <?php echo esc_html((string) $marks['total_unearned_marks']); ?> <span class="cnm-fs-md cnm-u-color-muted">Marks</span>
            </div>
            <div class="cnm-fs-xs cnm-u-color-muted cnm-mt-1">
                Full credit not earned: max(0, max_marks - awarded_marks)
            </div>
        </div>

        <div class="cnm-bg-inset cnm-border-error cnm-radius-ctrl cnm-p-3">
            <span class="cnm-autopsy-chip-lbl">Negative Marking Penalty</span>
            <div id="cnmPenaltyVal" class="cnm-fs-3xl cnm-fw-black cnm-text-error cnm-u-mt-1">
                <?php echo esc_html((string) $marks['total_penalty_marks']); ?> <span class="cnm-fs-md cnm-u-color-muted">Marks</span>
            </div>
            <div class="cnm-fs-xs cnm-u-color-muted cnm-mt-1">
                Deducted from earned score: max(0, -awarded_marks)
            </div>
        </div>
    </div>

    <?php if ($marks['entries_without_marking'] > 0): ?>
    <div class="cnm-fs-xs cnm-u-color-muted cnm-italic cnm-mb-3 cnm-bg-subtle cnm-pad-btn-sm cnm-radius-sm">
        ℹ️ Note: <?php echo (int) $marks['entries_without_marking']; ?> question<?php echo $marks['entries_without_marking'] > 1 ? 's were' : ' was'; ?> reviewed without marking data and excluded from marks arithmetic. No figures are fabricated.
    </div>
    <?php endif; ?>

    <!-- Two Column Layout: Primary Cause Distribution & Subject Breakdown -->
    <div class="cnm-u-grid cnm-grid-auto-xl cnm-u-gap-5">
        <!-- Primary Cause Breakdown -->
        <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-4">
            <h4 class="cnm-fs-sm cnm-fw-extrabold cnm-text-white cnm-mb-3 cnm-uppercase">
                Primary Cause Distribution (1 Cause Per Question)
            </h4>
            <div id="cnmCauseDistributionWrap" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                <?php 
                $hasAnyCauseData = false;
                foreach ($marks['cause_breakdown'] as $cName => $cInfo): 
                    if ($cInfo['count'] === 0) continue;
                    $hasAnyCauseData = true;
                    $cDiff = $cInfo['marks_difference'];
                    $cUnearned = $cInfo['marks_unearned'];
                    $cPenalty = $cInfo['marks_penalty'];
                ?>
                <div class="cnm-border-b cnm-pb-2">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-mb-1">
                        <strong class="cnm-text-gold-strong"><?php echo esc_html($cName); ?></strong>
                        <span><?php echo (int) $cInfo['count']; ?> Qs • <strong class="cnm-u-text-gold"><?php echo esc_html((string) $cDiff); ?>m diff</strong></span>
                    </div>
                    <div class="cnm-fs-xs cnm-u-color-muted cnm-u-flex cnm-u-justify-between">
                        <span>Unearned: <?php echo esc_html((string) $cUnearned); ?>m</span>
                        <span>Penalty: <?php echo esc_html((string) $cPenalty); ?>m</span>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (!$hasAnyCauseData): ?>
                <div class="cnm-fs-sm cnm-u-color-muted cnm-u-text-center cnm-p-3">
                    No question causes recorded yet.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Subject Concentration Breakdown -->
        <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-4">
            <h4 class="cnm-fs-sm cnm-fw-extrabold cnm-text-white cnm-mb-3 cnm-uppercase">
                Subject Leakage Breakdown
            </h4>
            <div id="cnmSubjectBreakdownWrap" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                <?php 
                $hasAnySubjectData = false;
                foreach ($marks['subject_breakdown'] as $sName => $sInfo): 
                    $hasAnySubjectData = true;
                ?>
                <div class="cnm-border-b cnm-pb-2">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-fs-sm cnm-mb-1">
                        <strong class="cnm-text-blue"><?php echo esc_html($sName); ?></strong>
                        <span><?php echo (int) $sInfo['mistakes_count']; ?> Mistakes • <strong class="cnm-u-text-gold"><?php echo esc_html((string) $sInfo['marks_difference']); ?>m diff</strong></span>
                    </div>
                    <div class="cnm-fs-xs cnm-u-color-muted cnm-u-flex cnm-u-justify-between">
                        <span>Top cause: <em class="cnm-text-gold-strong"><?php echo esc_html($sInfo['top_cause']); ?></em></span>
                        <span>Unearned: <?php echo esc_html((string) $sInfo['marks_unearned']); ?>m • Penalty: <?php echo esc_html((string) $sInfo['marks_penalty']); ?>m</span>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (!$hasAnySubjectData): ?>
                <div class="cnm-fs-sm cnm-u-color-muted cnm-u-text-center cnm-p-3">
                    No subject mistake entries recorded yet.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- 7. EVIDENCE-BASED OBSERVATIONS & SUGGESTED ACTION PLAN -->
<div class="cnm-autopsy-card">
    <div class="cnm-autopsy-card-header">
        <div>
            <h3 class="cnm-autopsy-section-title">
                <span>💡</span> Evidence-Based Observations & Action Plan
            </h3>
            <span class="cnm-fs-xs cnm-u-color-muted">
                Deterministic observations based strictly on reviewed question evidence.
            </span>
        </div>
        <div class="cnm-fs-xs cnm-u-color-muted">
            Product Rule: <strong>Min. 3 reviewed mistakes with causes</strong>
        </div>
    </div>

    <div id="cnmObservationsContainer">
        <?php if ($observations['is_sample_sparse']): ?>
        <!-- Sparse Sample State -->
        <div class="cnm-bg-subtle cnm-border-dashed cnm-radius-ctrl cnm-pad-card cnm-u-text-center cnm-u-color-muted">
            <div class="cnm-fs-2xl cnm-mb-2">⚖️</div>
            <strong class="cnm-u-text-warning cnm-fs-md cnm-u-block cnm-u-mb-1">Minimum Sample Size Not Reached</strong>
            <p class="cnm-fs-sm cnm-u-m-0 cnm-max-w-sm cnm-mx-auto cnm-leading-normal">
                <?php echo esc_html($observations['sparse_message']); ?>
                Recording at least 3 reviewed mistakes with causes provides sufficient evidence to display descriptive student-reported patterns.
            </p>
        </div>
        <?php else: ?>
        <!-- Observations List -->
        <div class="cnm-u-grid cnm-grid-auto-lg cnm-gap-3 cnm-u-mb-5">
            <?php foreach ($observations['items'] as $obs): ?>
            <div class="cnm-bg-inset cnm-border cnm-border-l-gold cnm-radius-ctrl cnm-pad-card-sm">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <span class="cnm-fs-xs cnm-fw-extrabold cnm-uppercase cnm-u-text-gold cnm-tracking-wider">
                        <?php echo esc_html($obs['category']); ?>
                    </span>
                    <span class="cnm-fs-xs cnm-u-color-muted">Scope: <?php echo esc_html($obs['scope']); ?></span>
                </div>
                <div class="cnm-fs-md cnm-fw-extrabold cnm-text-white cnm-leading-snug cnm-mb-2">
                    <?php echo esc_html($obs['title']); ?>
                </div>
                <div class="cnm-fs-sm cnm-u-color-secondary cnm-u-leading-14">
                    <?php echo esc_html($obs['detail']); ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Suggested Corrective Action -->
    <?php if (!empty($suggested)): 
        $sAction = $suggested[0];
    ?>
    <div id="cnmSuggestedActionBox" class="cnm-u-mt-4 cnm-bg-success-soft cnm-border-success cnm-radius-ctrl cnm-pad-card-sm">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
            <div>
                <div class="cnm-fs-xs cnm-fw-extrabold cnm-uppercase cnm-u-text-success cnm-mb-1">
                    🎯 Recommended Corrective Plan for: <?php echo esc_html($sAction['primary_cause']); ?>
                </div>
                <div class="cnm-fs-base cnm-fw-extrabold cnm-text-white">
                    <?php echo esc_html($sAction['title']); ?>
                </div>
                <div class="cnm-fs-sm cnm-u-color-muted cnm-u-mt-1">
                    ⏱️ Duration: <strong><?php echo (int) $sAction['duration']; ?> mins</strong> • Slot: <strong><?php echo esc_html((string) $sAction['slot']); ?></strong> • Criterion: <?php echo esc_html($sAction['criterion']); ?>
                </div>
            </div>
            <div>
                <button type="button" class="cnm-autopsy-btn-gold" id="cnmBtnApplySuggestedAction"
                        data-cause="<?php echo esc_attr($sAction['primary_cause']); ?>"
                        data-title="<?php echo esc_attr($sAction['title']); ?>"
                        data-duration="<?php echo esc_attr($sAction['duration']); ?>"
                        data-slot="<?php echo esc_attr($sAction['slot']); ?>"
                        data-criterion="<?php echo esc_attr($sAction['criterion']); ?>">
                    ⚡ Schedule in Power Planner
                </button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
