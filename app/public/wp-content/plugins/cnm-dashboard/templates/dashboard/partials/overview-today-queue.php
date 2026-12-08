<?php
/**
 * Partial: Today Screen Canonical Task Queue + Below-the-Fold Secondary Widgets
 */
if (!defined('ABSPATH')) {
    return;
}

$completedTasks = count(array_filter($dto->todayPlannedTasks ?? [], fn($t) => !empty($t['done'])));
$totalTasks = count($dto->todayPlannedTasks ?? []);
$hasPlannedSessions = !empty($dto->weeklyPlannedSessions) && $dto->weeklyPlannedSessions > 0;
if ($hasPlannedSessions) {
    $weeklyCompleted = (int) $dto->weeklyCompletedSessions;
    $weeklyPlanned   = (int) $dto->weeklyPlannedSessions;
    $weeklyPercent   = min(100, round(($weeklyCompleted / $weeklyPlanned) * 100, 1));
} else {
    $weeklyCompleted = (int) ($dto->weeklyPracticeDays ?? 0);
    $weeklyPlanned   = 7;
    $weeklyPercent   = min(100, round(($weeklyCompleted / 7) * 100, 1));
}
$weeklyDeclaredHours = !empty($dto->weeklyDeclaredHours) ? (float) $dto->weeklyDeclaredHours : round(($weeklyPlanned * 45) / 60, 1);
$weeklyScheduledHours = isset($dto->weeklyScheduledHours) ? (float) $dto->weeklyScheduledHours : 0.0;

$todayIsoForHm = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
$hmByDate = [];
foreach ($heatmap84d as $hmEntry) {
    $dKey = (string) ($hmEntry['date'] ?? '');
    if ($dKey !== '') {
        $hmByDate[$dKey] = $hmEntry;
    }
}
$tzIst = new \DateTimeZone(function_exists('wp_timezone_string') && wp_timezone_string() ? wp_timezone_string() : 'Asia/Kolkata');
$todayDtHm = new \DateTimeImmutable($todayIsoForHm, $tzIst);
$dowIso = (int) $todayDtHm->format('N');
$mondayThisWeek = $todayDtHm->modify('-' . ($dowIso - 1) . ' days');
$gridStartMonday = $mondayThisWeek->modify('-21 days');
$heatmap28d = [];
$litHeatmapDays28d = 0;
for ($gIdx = 0; $gIdx < 28; $gIdx++) {
    $cellDt = $gridStartMonday->modify("+{$gIdx} days");
    $cellIso = $cellDt->format('Y-m-d');
    $isFutureCell = ($cellIso > $todayIsoForHm);
    if (!$isFutureCell && isset($hmByDate[$cellIso])) {
        $cellData = $hmByDate[$cellIso];
        $cellData['is_future'] = false;
    } else {
        $cellData = ['date' => $cellIso, 'focus_minutes' => 0, 'problems_solved' => 0, 'tasks_completed' => 0, 'intensity_level' => 0, 'is_future' => $isFutureCell];
    }
    if (!$isFutureCell && (int) ($cellData['intensity_level'] ?? 0) > 0) {
        $litHeatmapDays28d++;
    }
    $heatmap28d[] = $cellData;
}
$activeDays28d = $litHeatmapDays28d;
$weeklySubjectMix = is_array($pulseSnapshot['weekly_subject_mix'] ?? null) ? $pulseSnapshot['weekly_subject_mix'] : [];
$weeklySubjectTotalMins = (int) ($pulseSnapshot['weekly_subject_total_minutes'] ?? 0);

$tbReadinessTone = strtolower((string) ($tacticalBriefing['readiness_tone'] ?? ''));
if ($tbReadinessTone === '') {
    $tbReadinessTone = ($isCalibrating || $readinessPct <= 0 || stripos($tbTrendLabel, 'calibrat') !== false || stripos($tbTrendLabel, '0%') !== false)
        ? 'neutral' : ($readinessPct >= 60 ? 'positive' : 'amber');
}
if ($tbReadinessTone === 'neutral') {
    $tbTrendLabel = 'Getting Started';
}
$tbTrendClass = $tbReadinessTone === 'neutral' ? 'cnm-tb-pill--neutral' : ($tbReadinessTone === 'amber' ? 'cnm-tb-pill--amber' : 'cnm-tb-pill--trend');

$mvdHeading = ($totalTasks === 1 && $completedTasks === 1)
    ? 'Anchor move complete — streak protected for today.'
    : (($totalTasks <= 1) ? 'Low energy day? Complete this 1 anchor move (15–25 min) — zero guilt.' : 'Low energy day? Protect the streak with this 1 move — zero guilt.');
$mvdDetail = ($totalTasks === 1 && $completedTasks === 1)
    ? 'Rest guilt-free or add a short bonus sprint if energy returns.'
    : (($totalTasks <= 1) ? 'Finish this single priority move to protect today’s consistency.' : 'Secondary tasks are safely dimmed below so you can focus 100% on your single anchor win (15–25 min).');
?>

<!-- 1. Today's Canonical Execution Checklist -->
<section class="cnm-rh-card" id="cnmStrategicQueueCard">
    <div class="section-head cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2 cnm-mb-3">
        <div>
            <div class="cnm-rh-card-eyebrow"><?php echo esc_html(cnm_t('DAILY CHECKLIST')); ?></div>
            <h2 class="cnm-rh-card-title-sm cnm-u-m-0"><?php echo esc_html(cnm_t('Today’s Plan')); ?></h2>
        </div>
        <div class="cnm-u-iflex cnm-u-items-center cnm-gap-2">
            <span class="tag cnm-fs-xs cnm-u-font-bold cnm-pad-badge cnm-radius-pill cnm-bg-gold-soft cnm-u-text-gold cnm-border-gold">
                <span id="taskCompletedCount"><?php echo (int) $completedTasks; ?></span> / <span id="taskTotalCount"><?php echo (int) $totalTasks; ?></span> <?php echo esc_html(cnm_t('done')); ?>
            </span>
            <?php if (!$isParentObserver): ?>
                <button type="button" class="btn text cnm-fs-md cnm-text-gold cnm-bg-transparent cnm-border-none cnm-u-cursor-pointer cnm-u-font-semi cnm-u-minh-44" data-action="adjust"><?php echo esc_html(cnm_t('Adjust today')); ?> &#8599;</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="cnm-vibe-mvd-banner cnm-u-hidden" id="cnmVibeMvdBanner" <?php echo $activeVibeMode === 'mvd' ? '' : 'hidden'; ?>>
        <span class="cnm-vibe-mvd-icon" aria-hidden="true">🛡️</span>
        <div class="cnm-vibe-mvd-copy"><strong><?php echo esc_html($mvdHeading); ?></strong><span><?php echo esc_html($mvdDetail); ?></span></div>
    </div>

    <div class="cnm-task-list cnm-rh-task-list" id="todayTaskList">
        <?php if (!empty($dto->todayPlannedTasks)): ?>
            <?php foreach ($dto->todayPlannedTasks as $t): ?>
                <div class="task cnm-rh-task-item" data-task-wrapper="<?php echo esc_attr($t['id']); ?>">
                    <button type="button" class="check <?php echo !empty($t['done']) ? 'done' : ''; ?>" data-task-id="<?php echo esc_attr($t['id']); ?>" data-task-source="<?php echo esc_attr($t['source'] ?? 'planner'); ?>" <?php if (!empty($t['item_uid'])): ?>data-item-uid="<?php echo esc_attr($t['item_uid']); ?>"<?php endif; ?> <?php if (isset($t['slot'])): ?>data-slot="<?php echo esc_attr($t['slot']); ?>"<?php endif; ?> <?php if ($isParentObserver): ?>disabled aria-disabled="true"<?php endif; ?> aria-label="<?php echo !empty($t['done']) ? 'Reopen' : 'Complete'; ?> <?php echo esc_attr($t['title']); ?>">
                        <?php echo !empty($t['done']) ? '&#10003;' : ''; ?>
                    </button>
                    <div class="detail cnm-min-w-0 cnm-flex-1">
                        <?php $taskHref = !empty($t['source_url']) ? $t['source_url'] : ($t['route'] ?? 'today'); $isExternalUrl = str_starts_with($taskHref, '/') || str_starts_with($taskHref, 'http'); ?>
                        <a href="<?php echo $isExternalUrl ? esc_url($taskHref) : ('#' . esc_attr($taskHref)); ?>" class="cnm-today-task-link cnm-text-gold cnm-u-font-semi cnm-no-underline"><?php echo esc_html($t['title']); ?></a>
                        <?php if (!empty($t['sub'])): ?><small class="cnm-u-block cnm-text-gold cnm-mt-1"><?php echo esc_html($t['sub']); ?></small><?php endif; ?>
                        <?php if (!empty($t['completion_criterion'])): ?><div class="mini cnm-fs-xs cnm-text-gold cnm-mt-1"><strong>Done means:</strong> <?php echo esc_html($t['completion_criterion']); ?></div><?php endif; ?>
                        <?php if (!$isParentObserver && !empty($t['done']) && !empty($t['completion_note'])): ?><div class="mini cnm-fs-xs cnm-text-gold cnm-mt-1">&#10003; <strong>Self-reported:</strong> <?php echo esc_html($t['completion_note']); ?></div><?php endif; ?>
                    </div>
                    <span class="task-time"><?php echo esc_html($t['time'] ?? '25 min'); ?></span>
                    <a class="btn text" href="<?php echo $isExternalUrl ? esc_url($taskHref) : ('#' . esc_attr($taskHref)); ?>" aria-label="Open <?php echo esc_attr($t['title']); ?>">&#8599;</a>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty cnm-p-6 cnm-u-text-center cnm-bg-inset cnm-border-dashed cnm-radius-ctrl">
                <p class="mini cnm-text-gold cnm-mb-2">No tasks scheduled for today.</p>
                <?php if (!$isParentObserver): ?>
                    <button type="button" class="btn text cnm-fs-md cnm-text-gold cnm-u-minh-44" data-action="adjust">Adjust today or add from Weekly Planner &rarr;</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="cnm-vibe-beast-bonus cnm-u-hidden" id="cnmVibeBeastBonusCard" <?php echo $activeVibeMode === 'beast' ? '' : 'hidden'; ?>>
        <div class="cnm-vibe-beast-info"><span class="cnm-vibe-beast-tag">⚡ BEAST MODE · TIMED STRETCH</span><strong>10-Minute Timed Speed Sprint</strong><span>Build steady exam pacing on high-yield practice questions.</span></div>
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rh-btn cnm-rh-btn-primary">Launch Speed Sprint &rarr;</a>
    </div>

    <div class="section-note cnm-u-mt-3 cnm-fs-sm cnm-text-gold cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2" id="todayTaskSummary" aria-live="polite">
        <span><?php echo (int) $completedTasks; ?> of <?php echo (int) $totalTasks; ?> tasks completed</span><span></span>
    </div>
</section>

<!-- Below-the-Fold Secondary Widgets (Collapsed / Secondary Links to keep Today focused) -->
<section class="cnm-today-secondary-section" id="cnmTodaySecondaryWidgets" aria-label="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('More study tools') : 'More study tools'; ?>">
    <h2 class="cnm-today-secondary-heading"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Secondary Tools & Insights') : 'Secondary Tools & Insights'; ?></h2>

    <?php if (!$isParentObserver && (int) ($streakDays ?? 0) === 0 && (int) ($activeDays28d ?? 0) > 0): ?>
        <section class="cnm-fresh-slate-banner" id="cnmFreshSlateBanner" aria-label="Welcome back">
            <div class="cnm-fresh-slate-copy"><span class="cnm-fresh-slate-eyebrow">WELCOME BACK</span><p class="cnm-fresh-slate-text">Start today with a short 15-minute light study block.</p></div>
            <button type="button" class="btn primary cnm-u-minh-44 cnm-nowrap" id="cnmFreshSlateMvdBtn">Start 15-Min Light Plan &rarr;</button>
        </section>
    <?php endif; ?>

    <?php
    $todayTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status((int) ($targetStudentId ?? 0)) : [];
    $todayTrialState = (string) ($todayTrial['state'] ?? '');
    if (!$isParentObserver && in_array($todayTrialState, ['eligible', 'active', 'expired'], true)): ?>
        <div class="cnm-today-trial-strip" id="cnmTodayTrialStrip" role="status">
            <span>
                <?php if ($todayTrialState === 'eligible'): ?>Try starter tools across all 5 programs free for 7 days — no payment required today.
                <?php elseif ($todayTrialState === 'active'): ?>7-Day Free Trial active · <?php echo (int) ($todayTrial['days_remaining'] ?? 0); ?> days remaining.
                <?php else: ?>Your 7-day trial has ended — your saved progress is safe. Upgrade to Pro to keep editing.<?php endif; ?>
            </span>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                <?php if ($todayTrialState === 'eligible'): ?>
                    <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="today_banner">Start 7-Day Free Trial</button><a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare Plans</a>
                <?php else: ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-primary">Upgrade to Pro &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="cnm-rh-grid cnm-rh-grid--balanced">
        <div class="cnm-rh-col">
            <section class="cnm-tactical-briefing" id="cnmTacticalBriefingCard" aria-labelledby="cnmTbHeadline">
                <div class="cnm-tb-head">
                    <div class="cnm-tb-head-copy"><span class="cnm-tb-eyebrow"><?php echo esc_html(cnm_t('NEXT MOVES')); ?></span><h3 class="cnm-tb-headline" id="cnmTbHeadline"><?php echo esc_html($tbHeadline); ?></h3><p class="cnm-tb-subheadline" id="cnmTbSubheadline"><?php echo esc_html($tbSubheadline); ?></p></div>
                    <div class="cnm-tb-meta"><span class="cnm-tb-pill <?php echo esc_attr($tbTrendClass); ?>" id="cnmTbTrend"><?php echo esc_html($tbTrendLabel); ?></span><span class="cnm-tb-pill" id="cnmTbTotalMins">~<?php echo (int) $tbTotalMinutes; ?> min</span></div>
                </div>
                <ol class="cnm-tb-moves" id="cnmTbMoves">
                    <?php foreach ($tbMoves as $tbIdx => $tbMove): ?>
                        <li class="cnm-tb-move cnm-tb-move--<?php echo esc_attr(strtolower($tbMove['program'])); ?><?php echo $tbIdx === 0 ? ' is-primary' : ''; ?>" data-rank="<?php echo (int) $tbMove['rank']; ?>">
                            <span class="cnm-tb-rank" aria-hidden="true"><?php echo (int) ($tbIdx + 1); ?></span>
                            <div class="cnm-tb-move-body">
                                <?php if ($tbIdx === 1): ?><div class="cnm-tb-mvd-optional-hint"><?php echo esc_html(cnm_t('Optional')); ?></div><?php endif; ?>
                                <div class="cnm-tb-move-tags"><span class="cnm-tb-program"><?php echo esc_html($tbMove['program']); ?></span><?php if ($tbMove['est_minutes'] > 0): ?><span class="cnm-tb-mins"><?php echo (int) $tbMove['est_minutes']; ?> min</span><?php endif; ?><?php if ($tbMove['roi_badge'] !== ''): ?><span class="cnm-tb-roi"><?php echo esc_html($tbMove['roi_badge']); ?></span><?php endif; ?></div>
                                <h4 class="cnm-tb-move-title"><?php echo esc_html($tbMove['title']); ?></h4>
                                <?php if ($tbMove['reason'] !== ''): ?><p class="cnm-tb-move-reason"><?php echo esc_html($tbMove['reason']); ?></p><?php endif; ?>
                            </div>
                            <a class="cnm-tb-launch" href="<?php echo esc_url($tbMove['url']); ?>" aria-label="<?php echo esc_attr(($tbIdx === 0 ? cnm_t('Start #1') : cnm_t('Go')) . ' — move ' . ($tbIdx + 1) . ': ' . $tbMove['title']); ?>"><?php echo $tbIdx === 0 ? (esc_html(cnm_t('Start #1')) . ' &rarr;') : (esc_html(cnm_t('Go')) . ' &rarr;'); ?></a>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if (count($tbMoves) > 1): $bonusMovesCount = count($tbMoves) - 1; ?>
                    <button type="button" class="cnm-tb-bonus-toggle" id="cnmTbBonusMovesToggle" aria-expanded="false" aria-controls="cnmTbMoves" data-bonus-count="<?php echo (int) $bonusMovesCount; ?>"><?php echo esc_html(cnm_t('After #1: Show {n} optional bonus moves', null, ['n' => $bonusMovesCount])); ?> &#9662;</button>
                <?php endif; ?>
            </section>

            <div class="cnm-progressive-drawer" id="cnmTodayVaultTrajectoryDrawer" data-drawer-id="today-vault-trajectory">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmTodayVaultTrajectoryDrawerBody">
                    <span class="cnm-progressive-drawer__label"><?php echo esc_html(cnm_t('Recoverable Marks Vault & Target Trajectory')); ?></span>
                    <span class="cnm-progressive-drawer__caret" aria-hidden="true"><?php echo esc_html(cnm_t('Expand')); ?> &#9662;</span>
                </button>
                <div class="cnm-progressive-drawer__body" id="cnmTodayVaultTrajectoryDrawerBody">
                    <?php require __DIR__ . '/overview-today-vault-hud.php'; ?>
                </div>
            </div>
        </div>

        <div class="cnm-rh-col">
            <section class="cnm-rh-card">
                <div class="cnm-rh-card-eyebrow"><?php echo esc_html(cnm_t('DEEP FOCUS')); ?></div>
                <h3 class="cnm-rh-card-title-sm"><?php echo esc_html(cnm_t('Focus Sprint')); ?></h3>
                <?php $fbBaseUrl = $isParentObserver ? add_query_arg('student_id', $targetStudentId, site_url('/dashboard/refocus/focus-blocks')) : site_url('/dashboard/refocus/focus-blocks'); ?>
                <?php if (!empty($dto->hasActiveSession)): ?>
                    <div class="cnm-bg-success-soft cnm-border-success cnm-radius-ctrl cnm-pad-card-sm cnm-u-mt-3 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-gap-2">
                        <div><span class="cnm-text-success cnm-fs-md cnm-u-font-bold cnm-u-block"><?php echo esc_html(cnm_t('Active Focus Session in Progress')); ?></span><span class="cnm-text-secondary cnm-fs-sm"><?php echo esc_html(cnm_t('Timer running in REFOCUS Cockpit')); ?></span></div>
                        <a href="<?php echo esc_url($fbBaseUrl); ?>" class="cnm-rh-btn cnm-rh-btn-primary cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md"><?php echo esc_html(cnm_t('Resume')); ?> &rarr;</a>
                    </div>
                <?php else: ?>
                    <p class="cnm-rh-card-sub cnm-mt-2 cnm-u-mb-0 cnm-fs-md"><?php echo esc_html(cnm_t('Choose a structured timebox for uninterrupted deliberate practice.')); ?></p>
                    <div class="cnm-rh-focus-presets" role="radiogroup" aria-label="<?php echo esc_attr(cnm_t('Select Focus Sprint Duration')); ?>">
                        <button type="button" class="cnm-rh-focus-preset-btn cnm-u-minh-44" role="radio" aria-checked="false" data-focus-preset="25"><span class="cnm-rh-focus-preset-mins">25m</span><span class="cnm-rh-focus-preset-label"><?php echo esc_html(cnm_t('Sprint')); ?></span></button>
                        <button type="button" class="cnm-rh-focus-preset-btn is-selected cnm-u-minh-44" role="radio" aria-checked="true" data-focus-preset="50"><span class="cnm-rh-focus-preset-mins">50m</span><span class="cnm-rh-focus-preset-label"><?php echo esc_html(cnm_t('Standard')); ?></span></button>
                        <button type="button" class="cnm-rh-focus-preset-btn cnm-u-minh-44" role="radio" aria-checked="false" data-focus-preset="90"><span class="cnm-rh-focus-preset-mins">90m</span><span class="cnm-rh-focus-preset-label"><?php echo esc_html(cnm_t('Deep Dive')); ?></span></button>
                    </div>
                    <?php
                    $focusContextTopic = trim((string) preg_replace('/^(?:Spaced Recall|Weakest-Link Sprint|Revisit Bookmark):\s*/i', '', (string) ($primaryNextAction['title'] ?? '')));
                    $fbLaunchHref = add_query_arg('preset', '50', $fbBaseUrl);
                    if (!$isParentObserver && $focusContextTopic !== '') { $fbLaunchHref = add_query_arg('topic', substr($focusContextTopic, 0, 80), $fbLaunchHref); }
                    ?>
                    <a href="<?php echo esc_url($fbLaunchHref); ?>" id="cnmLaunchFocusBlockBtn" aria-live="polite" data-base-url="<?php echo esc_url($fbBaseUrl); ?>" class="cnm-rh-btn cnm-rh-btn-outline-gold cnm-rh-btn-full cnm-u-w-full cnm-u-minh-44"><?php echo esc_html(cnm_t('Launch 50m Focus Block')); ?> &rarr;</a>
                <?php endif; ?>
            </section>

            <div class="cnm-progressive-drawer" id="cnmTodayConsistencyDrawer" data-drawer-id="today-consistency">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmTodayConsistencyDrawerBody">
                    <span class="cnm-progressive-drawer__label"><?php echo esc_html(cnm_t('28-Day Consistency & Rhythm Heatmap')); ?></span>
                    <span class="cnm-progressive-drawer__caret" aria-hidden="true"><?php echo esc_html(cnm_t('Expand')); ?> &#9662;</span>
                </button>
                <div class="cnm-progressive-drawer__body" id="cnmTodayConsistencyDrawerBody">
                    <?php require __DIR__ . '/overview-today-consistency.php'; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="cnm-simple-desk-quickrow" aria-label="<?php echo esc_attr(cnm_t('Study shortcuts')); ?>">
        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-simple-desk-tile"><span class="cnm-simple-desk-tile__title"><?php echo esc_html(cnm_t('Learn')); ?></span><span class="cnm-simple-desk-tile__meta"><?php echo esc_html(cnm_t('Chapters & lessons')); ?></span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-simple-desk-tile"><span class="cnm-simple-desk-tile__title"><?php echo esc_html(cnm_t('Practice')); ?></span><span class="cnm-simple-desk-tile__meta"><?php echo esc_html(cnm_t('Solve topic sets')); ?></span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs?tab=ledger')); ?>" class="cnm-simple-desk-tile"><span class="cnm-simple-desk-tile__title"><?php echo esc_html(cnm_t('Mistake Log')); ?></span><span class="cnm-simple-desk-tile__meta"><?php echo esc_html(cnm_t('Review wrong answers')); ?></span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" class="cnm-simple-desk-tile"><span class="cnm-simple-desk-tile__title"><?php echo esc_html(cnm_t('Study Guide & Doubts')); ?></span><span class="cnm-simple-desk-tile__meta"><?php echo esc_html(cnm_t('5R guide & mentor help')); ?></span></a>
    </div>
</section>
