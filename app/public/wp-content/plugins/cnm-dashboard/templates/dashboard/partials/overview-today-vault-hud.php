<?php
/**
 * Partial: Today Secondary Drawers — Unlock Vault & Trajectory HUD
 */
if (!defined('ABSPATH')) {
    return;
}

$hasErrorDnaSignal = array_key_exists('has_error_dna', $pulseSnapshot)
    ? (!empty($pulseSnapshot['has_error_dna']) && $dnaTotalCount > 0)
    : ($dnaTotalCount > 0);
?>
<?php if ($recoverableMarks > 0 || $hasErrorDnaSignal): ?>
<section class="cnm-rh-card cnm-unlock-vault-card" id="cnmUnlockVaultCard">
    <div class="cnm-unlock-vault-header">
        <div>
            <div class="cnm-rh-card-eyebrow cnm-s-c-green cnm-u-mb-1">MARKS YOU CAN RECOVER</div>
            <h3 class="cnm-rh-card-title-sm cnm-u-m-0">Recoverable Marks &amp; Mistake Patterns</h3>
        </div>
        <span class="cnm-unlock-marks-badge" id="cnmUnlockableMarksBadge">+<?php echo (int) $recoverableMarks; ?> Marks Recoverable</span>
    </div>
    <?php if ($hasErrorDnaSignal): ?>
        <div class="cnm-error-dna-mini-strip" aria-label="Mistake Pattern Breakdown">
            <?php if ($dnaConceptGap > 0): ?><span class="cnm-dna-mini-pill cnm-dna-mini-pill--concept"><span>Concept Gap:</span> <strong><?php echo (int) $dnaConceptGap; ?></strong></span><?php endif; ?>
            <?php if ($dnaFormulaSlip > 0): ?><span class="cnm-dna-mini-pill cnm-dna-mini-pill--formula"><span>Formula Slip:</span> <strong><?php echo (int) $dnaFormulaSlip; ?></strong></span><?php endif; ?>
            <?php if ($dnaCalcTrap > 0): ?><span class="cnm-dna-mini-pill cnm-dna-mini-pill--calc"><span>Calc Trap:</span> <strong><?php echo (int) $dnaCalcTrap; ?></strong></span><?php endif; ?>
            <?php if ($dnaTimePanic > 0): ?><span class="cnm-dna-mini-pill cnm-dna-mini-pill--panic"><span>Time Panic:</span> <strong><?php echo (int) $dnaTimePanic; ?></strong></span><?php endif; ?>
        </div>
        <div class="cnm-s-mt-14px"><a href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>" class="cnm-rh-btn cnm-rh-btn-outline-gold cnm-u-minh-44">Fix Top Mistake &rarr;</a></div>
    <?php else:
        $recBreakdown = is_array($pulseSnapshot['unlockable_marks_breakdown'] ?? null) ? $pulseSnapshot['unlockable_marks_breakdown'] : [];
        $autopsyMarks = (int) ($tacticalBriefing['recoverable_autopsy_marks'] ?? $recBreakdown['autopsy_marks'] ?? 0);
        $pendingReassess = (int) ($tacticalBriefing['recoverable_pending_reassessments'] ?? $recBreakdown['pending_reassessments'] ?? 0);
        $dueRevCnt = count($dto->dueReviewItems ?? []);
        $recSourceLabel = trim((string) ($tacticalBriefing['recoverable_source_label'] ?? $pulseSnapshot['recoverable_source_label'] ?? ''));
        if ($pendingReassess > 0 && $autopsyMarks === 0) {
            if ($recSourceLabel === '') { $recSourceLabel = $pendingReassess . ' unredeemed practice reassessment' . ($pendingReassess > 1 ? 's' : '') . ' (+' . (int) $recoverableMarks . ' marks).'; }
            $recCtaUrl = site_url('/dashboard/reinforce/reassessments'); $recCtaLabel = 'Review Reassessment →';
        } elseif ($autopsyMarks === 0 && $pendingReassess === 0 && $dueRevCnt > 0) {
            $recSourceLabel = 'Protect +' . (int) $recoverableMarks . ' marks from ' . $dueRevCnt . ' due spaced review' . ($dueRevCnt > 1 ? 's' : '') . '.';
            $recCtaUrl = '#revision'; $recCtaLabel = 'Clear Due Review →';
        } else {
            if ($recSourceLabel === '') { $recSourceLabel = 'Classify your recent errors in Mock Autopsy to unlock Error DNA patterns.'; }
            $recCtaUrl = site_url('/dashboard/rise/autopsy'); $recCtaLabel = 'Tag in Mock Autopsy →';
        }
        if ($isParentObserver && $recCtaUrl !== '#revision') { $recCtaUrl = add_query_arg('student_id', $targetStudentId, $recCtaUrl); }
    ?>
        <p class="cnm-rh-card-sub cnm-s-m-10px-0-14px cnm-s-fs-13px"><?php echo esc_html($recSourceLabel); ?></p>
        <a href="<?php echo esc_url($recCtaUrl); ?>" class="cnm-rh-btn cnm-rh-btn-outline-gold cnm-u-minh-44"><?php echo esc_html($recCtaLabel); ?></a>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php
$calDaysLogged = min(3, max(0, (int) $activeDays28d));
$calProgressPct = (int) round(($calDaysLogged / 3) * 100);
$barWidthPct = $isCalibrating ? $calProgressPct : (int) $consistencyIndex;
?>
<section class="cnm-rh-card cnm-velocity-hud">
    <div class="cnm-velocity-header">
        <div class="cnm-velocity-goal">
            <span aria-hidden="true" class="cnm-u-ib cnm-s-w-6px cnm-s-h-6px cnm-s-rad-50pct cnm-s-bg-gold cnm-u-shrink-0"></span>
            <span>TARGET: <strong id="cnmHudTargetExam"><?php echo esc_html($targetExamLabel); ?></strong> &middot; DREAM: <strong id="cnmHudDreamCollege"><?php echo esc_html($dreamCollege); ?></strong></span>
            <?php if (!$isParentObserver): ?>
                <button type="button" class="cnm-customize-target-trigger" id="cnmCustomizeTargetBtn" aria-haspopup="dialog" aria-controls="cnmDreamTargetModal">Customize Target</button>
            <?php endif; ?>
        </div>
        <div class="cnm-velocity-badge">
            <span><?php echo ($isCalibrating && (int) $totalXpVal === 0) ? 'Starter' : ((int) $totalXpVal . ' XP'); ?></span>
            <span>&middot;</span><span>LVL <?php echo (int) $currentLevel; ?></span>
            <span>&middot;</span><span id="cnmHudTargetAirBadge">Goal: AIR &le; <?php echo (int) $targetAirGoal; ?></span>
        </div>
    </div>
    <div class="cnm-velocity-projection">
        <div>
            <div class="cnm-s-fs-11px cnm-u-font-bold cnm-s-ls-0p06em cnm-s-tt-uppercase cnm-s-c-ink-soft cnm-s-mb-2px">Trajectory Status</div>
            <div class="cnm-velocity-air">
                <?php if (!$isCalibrating && $rankSampleCount > 0 && stripos($projectedRank, 'AIR') === false && stripos($projectedRank, 'Estimate') === false): ?>AIR <?php endif; ?><strong id="cnmHudProjectedAir" data-calibrating="<?php echo ($isCalibrating || $rankSampleCount <= 0) ? '1' : '0'; ?>"><?php echo esc_html($projectedRank); ?></strong>
            </div>
        </div>
        <div class="cnm-velocity-index">
            <span><strong><?php echo esc_html($velocityPace); ?></strong></span>
            <?php if ($isCalibrating): ?>
                <span>&bull;</span><span><?php echo (int) $calDaysLogged; ?> / 3 study days logged</span>
            <?php else: ?>
                <span>&bull;</span><span>Consistency: <strong><?php echo (int) $consistencyIndex; ?>/100</strong></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="cnm-velocity-bar">
        <div class="cnm-velocity-bar-fill<?php echo $isCalibrating ? ' is-calibrating' : ''; ?>" style="width: <?php echo esc_attr((string) $barWidthPct); ?>%;"></div>
    </div>
</section>
