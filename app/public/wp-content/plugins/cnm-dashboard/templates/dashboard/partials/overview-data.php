<?php
/**
 * Partial: Overview Dashboard Data Hydration (Read-only telemetry, primary Next Action, and 28d/14d series)
 */
if (!defined('ABSPATH')) {
    return;
}

$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$targetStudentId = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
$showRise = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : false;
$showRewire = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : false;
$showRefocus = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : false;
$switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;

$pulseSnapshot = [];
$pulseInstance = null;
try {
    $pulseClass = '\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService';
    if (class_exists($pulseClass)) {
        $pulseInstance = function_exists('cnm_app') ? cnm_app($pulseClass) : new $pulseClass();
        if ($pulseInstance && method_exists($pulseInstance, 'getPulseSnapshot')) {
            $pulseSnapshot = (array) $pulseInstance->getPulseSnapshot($targetStudentId);
        } elseif (method_exists($pulseClass, 'getPulseSnapshot')) {
            $pulseSnapshot = (array) $pulseClass::getPulseSnapshot($targetStudentId);
        }
    }
} catch (\Throwable $e) {
    $pulseSnapshot = [];
}

$rawDreamMeta = is_array($pulseSnapshot['dream_target'] ?? null)
    ? $pulseSnapshot['dream_target']
    : (function_exists('get_user_meta') ? get_user_meta($targetStudentId, 'cnm_dream_target', true) : []);
if (!is_array($rawDreamMeta)) {
    $rawDreamMeta = [];
}
$savedMetaExam = function_exists('get_user_meta') ? (string) get_user_meta($targetStudentId, 'cnm_target_exam', true) : '';
$rawExamTypeStr = !empty($rawDreamMeta['exam_type'])
    ? strtoupper(trim((string) $rawDreamMeta['exam_type']))
    : ($savedMetaExam !== ''
        ? strtoupper(trim($savedMetaExam))
        : (!empty($dto->targetExam) ? strtoupper(trim((string) $dto->targetExam)) : 'JEE ADVANCED'));
$targetExamYear = !empty($rawDreamMeta['target_year']) ? (int) $rawDreamMeta['target_year'] : 2027;
if (preg_match('/^(.*?)\s*(20\d{2})$/', $rawExamTypeStr, $examYearMatch)) {
    $rawExamTypeStr = trim($examYearMatch[1]);
    if (empty($rawDreamMeta['target_year'])) {
        $targetExamYear = (int) $examYearMatch[2];
    }
}
if ($rawExamTypeStr === 'JEE') {
    $rawExamTypeStr = 'JEE ADVANCED';
} elseif ($rawExamTypeStr === 'NEET') {
    $rawExamTypeStr = 'NEET UG';
}
$isNeet = (stripos($rawExamTypeStr, 'NEET') !== false)
    || (stripos((string) ($rawDreamMeta['exam_label'] ?? ''), 'NEET') !== false)
    || ($rawExamTypeStr === '' && stripos((string) ($dto->targetExam ?? ''), 'NEET') !== false);
$cleanExamType = in_array($rawExamTypeStr, ['JEE ADVANCED', 'JEE MAIN', 'NEET UG'], true)
    ? $rawExamTypeStr
    : ($isNeet ? 'NEET UG' : 'JEE ADVANCED');
$targetExamLabel = !empty($rawDreamMeta['exam_label'])
    ? strtoupper(trim((string) $rawDreamMeta['exam_label']))
    : ($cleanExamType . ' ' . $targetExamYear);

$currentUserRoles = (array) (wp_get_current_user()->roles ?? []);
$isParentObserver = !empty($dto->isParentView)
    || !empty($dto->isReadOnly)
    || ($authz && method_exists($authz, 'isParentRole') && $authz->isParentRole(get_current_user_id()))
    || (isset($_GET['student_id']) && !current_user_can('manage_options'))
    || in_array('parent', $currentUserRoles, true)
    || in_array('cnm_parent', $currentUserRoles, true);

$dreamCollege = !empty($rawDreamMeta['dream_college'])
    ? strtoupper((string) $rawDreamMeta['dream_college'])
    : ($isNeet ? 'AIIMS NEW DELHI (MBBS)' : 'IIT BOMBAY (CSE)');
$targetAirGoal = !empty($rawDreamMeta['target_air'])
    ? max(1, (int) $rawDreamMeta['target_air'])
    : ($isNeet ? 250 : 500);

$rawVibeMode = (string) ($pulseSnapshot['vibe_mode'] ?? (function_exists('get_user_meta') ? get_user_meta($targetStudentId, 'cnm_daily_vibe_mode', true) : 'flow'));
$activeVibeMode = in_array($rawVibeMode, ['beast', 'flow', 'mvd'], true) ? $rawVibeMode : 'flow';

$xpBoost = is_array($pulseSnapshot['xp_boost'] ?? null) ? $pulseSnapshot['xp_boost'] : [];
$streakDays = isset($xpBoost['streak_days']) ? (int) $xpBoost['streak_days'] : (int) ($dto->streakCount ?? 0);
$totalXpVal = isset($xpBoost['total_xp']) ? (int) $xpBoost['total_xp'] : (int) ($dto->totalXp > 0 ? $dto->totalXp : 0);
$currentLevel = isset($xpBoost['current_level'])
    ? max(1, (int) $xpBoost['current_level'])
    : (isset($xpBoost['level']) ? max(1, (int) $xpBoost['level']) : max(1, (int) floor(max(300, $totalXpVal) / 300)));

$solvingVel = is_array($pulseSnapshot['solving_velocity'] ?? null) ? $pulseSnapshot['solving_velocity'] : [];
$avgSecPerQ = isset($solvingVel['avg_seconds_per_q'])
    ? (int) round((float) $solvingVel['avg_seconds_per_q'])
    : (isset($solvingVel['avg_seconds']) ? (int) $solvingVel['avg_seconds'] : (isset($solvingVel['avg_time_seconds']) ? (int) $solvingVel['avg_time_seconds'] : 0));
$accuracyPct = isset($solvingVel['accuracy_pct'])
    ? (int) round((float) $solvingVel['accuracy_pct'])
    : (isset($solvingVel['independent_accuracy_pct']) ? (int) $solvingVel['independent_accuracy_pct'] : 0);
$hasTimingData = array_key_exists('has_timing_data', $solvingVel) ? (bool) $solvingVel['has_timing_data'] : ($avgSecPerQ > 0);
$isVelCalibrating = array_key_exists('is_calibrating', $solvingVel) ? (bool) $solvingVel['is_calibrating'] : !$hasTimingData;

$testsCompleted = isset($pulseSnapshot['tests_completed']) ? (int) $pulseSnapshot['tests_completed'] : (int) ($dto->testsCount ?? 0);
$activeDaysCount = isset($pulseSnapshot['active_days']) ? (int) $pulseSnapshot['active_days'] : (int) ($dto->activeStudyDays ?? ($dto->weeklyPracticeDays ?? 0));
$isCalibrating = array_key_exists('is_calibrating', $pulseSnapshot)
    ? (bool) $pulseSnapshot['is_calibrating']
    : ($testsCompleted === 0 && $activeDaysCount < 3);
$calibrationMessage = !empty($pulseSnapshot['calibration_message'])
    ? (string) $pulseSnapshot['calibration_message']
    : 'Calibrating — complete 1 mock or 3 study days to unlock trajectory';
$readinessPct = (int) ($dto->readinessScore > 0 ? $dto->readinessScore : ($accuracyPct > 0 ? $accuracyPct : 0));

$rankSampleCount = max(0, (int) $testsCompleted);
$rankConfidenceLabel = $rankSampleCount >= 5 ? 'Moderate Confidence' : ($rankSampleCount >= 2 ? 'Low-Moderate Confidence' : 'Low Confidence');
if ($isCalibrating || $rankSampleCount <= 0) {
    $velocityPace = $streakDays > 0 ? 'Building baseline' : 'Not started';
    $projectedRank = $calibrationMessage;
    $consistencyIndex = $activeDaysCount > 0 ? min(100, (int) round(($activeDaysCount / 7) * 100)) : 0;
} else {
    $velocityPace = $streakDays >= 7 ? 'Strong Pace' : 'Steady Pace';
    $predBand = trim((string) ($dto->predictedRankBand ?? ''));
    $predConf = trim((string) ($dto->predictedRankConfidence ?? $rankConfidenceLabel));
    $projectedRank = $predBand !== ''
        ? sprintf('%s (%s · Estimate · based on %d %s)', $predBand, $predConf, $rankSampleCount, $rankSampleCount === 1 ? 'mock' : 'mocks')
        : sprintf('Estimate calibrating (%s · based on %d %s)', $rankConfidenceLabel, $rankSampleCount, $rankSampleCount === 1 ? 'mock' : 'mocks');
    $consistencyIndex = min(100, max(0, (int) round(($activeDaysCount / 7) * 100)));
}

$unlockBlock = $pulseSnapshot['unlockable_marks'] ?? [];
$recoverableMarks = is_array($unlockBlock)
    ? (int) ($unlockBlock['recoverable_marks'] ?? $unlockBlock['total_marks'] ?? $unlockBlock['marks'] ?? 0)
    : (int) $unlockBlock;
$errorDna = is_array($unlockBlock['error_dna'] ?? null)
    ? $unlockBlock['error_dna']
    : (is_array($pulseSnapshot['error_dna'] ?? null) ? $pulseSnapshot['error_dna'] : []);
$dnaConceptGap = (int) ($errorDna['concept_gap'] ?? 0);
$dnaFormulaSlip = (int) ($errorDna['formula_slip'] ?? 0);
$dnaCalcTrap = (int) ($errorDna['calc_trap'] ?? 0);
$dnaTimePanic = (int) ($errorDna['time_panic'] ?? 0);
$dnaTotalCount = $dnaConceptGap + $dnaFormulaSlip + $dnaCalcTrap + $dnaTimePanic;
if ($recoverableMarks <= 0 && ($dnaTotalCount > 0 || count($dto->dueReviewItems ?? []) > 0)) {
    $recoverableMarks = ($dnaTotalCount * 4) + (count($dto->dueReviewItems ?? []) * 4);
}

$smartMove = is_array($pulseSnapshot['smart_next_move'] ?? null) ? $pulseSnapshot['smart_next_move'] : [];
$defaultNextUrl = !empty($dto->savedLessonProgress)
    ? site_url('/dashboard/courses/lesson/' . (int) $dto->savedLessonProgress['lesson_id'])
    : site_url('/dashboard/refocus/daily-missions');
$smartMoveProgram = (string) ($smartMove['program'] ?? (!empty($dto->dueReviewItems) ? 'REINFORCE' : 'RECONNECT'));
$smartMoveTitle = (string) ($smartMove['title'] ?? (!empty($dto->dueReviewItems)
    ? ('Clear Due Recall: ' . ($dto->dueReviewItems[0]['concept_title'] ?? 'Active Concept'))
    : (!empty($dto->savedLessonProgress['lesson_title']) ? ('Resume: ' . $dto->savedLessonProgress['lesson_title']) : 'Start Today’s Study Mission')));
$smartMoveReason = (string) ($smartMove['reason'] ?? 'Complete this focused study step and record your outcome honestly.');
$smartMoveMins = (int) ($smartMove['est_minutes'] ?? 25);
$smartMoveRoi = (string) ($smartMove['roi_marks_label'] ?? ($recoverableMarks > 0 ? ('+' . min(16, max(4, $recoverableMarks)) . ' Marks ROI') : '0 Marks Gap Logged'));
$smartMoveUrl = (string) ($smartMove['url'] ?? $defaultNextUrl);

$tacticalBriefing = [];
try {
    if (isset($pulseInstance) && is_object($pulseInstance) && method_exists($pulseInstance, 'getTacticalBriefing')) {
        $tacticalBriefing = (array) $pulseInstance->getTacticalBriefing($targetStudentId);
    }
} catch (\Throwable $e) {
    $tacticalBriefing = [];
}
$tbAllowedPrograms = ['REINFORCE', 'RECONNECT', 'REFOCUS', 'REWIRE', 'RISE'];
$tbDueCount = count($dto->dueReviewItems ?? []);
$tbOverdueLabel = !empty($pulseSnapshot['overdue_review_label'])
    ? (string) $pulseSnapshot['overdue_review_label']
    : (!empty($tacticalBriefing['overdue_review_label']) ? (string) $tacticalBriefing['overdue_review_label'] : 'Due Recall');
$tbFallbackMoves = [
    [
        'rank' => 1,
        'program' => $tbDueCount > 0 ? 'REFOCUS' : strtoupper($smartMoveProgram),
        'title' => $tbDueCount > 0 ? ('Clear ' . $tbDueCount . ' due recall item' . ($tbDueCount === 1 ? '' : 's')) : $smartMoveTitle,
        'reason' => $tbDueCount > 0 ? 'Reviewing before you forget keeps marks you already earned.' : $smartMoveReason,
        'est_minutes' => $tbDueCount > 0 ? min(30, max(10, $tbDueCount * 4)) : $smartMoveMins,
        'roi_badge' => $tbDueCount > 0 ? $tbOverdueLabel : $smartMoveRoi,
        'url' => $tbDueCount > 0 ? site_url('/dashboard/refocus/daily-missions') : $smartMoveUrl,
    ],
    [
        'rank' => 2,
        'program' => 'REFOCUS',
        'title' => 'Lock one 25-minute focus sprint',
        'reason' => 'One protected block on your top mission keeps today moving.',
        'est_minutes' => 25,
        'roi_badge' => 'Focus Sprint',
        'url' => site_url('/dashboard/refocus/focus-blocks?preset=25'),
    ],
    [
        'rank' => 3,
        'program' => 'REWIRE',
        'title' => 'Set your Minimum Viable Day',
        'reason' => 'Choose your floor for today so a low-energy day still counts.',
        'est_minutes' => 5,
        'roi_badge' => 'Consistency',
        'url' => site_url('/dashboard/rewire'),
    ],
];
$tbMoves = [];
foreach ((array) ($tacticalBriefing['three_moves'] ?? []) as $tbMove) {
    if (!is_array($tbMove) || trim((string) ($tbMove['title'] ?? '')) === '') {
        continue;
    }
    $tbProgram = strtoupper((string) ($tbMove['program'] ?? 'REFOCUS'));
    $tbMoves[] = [
        'rank' => (int) ($tbMove['rank'] ?? (count($tbMoves) + 1)),
        'program' => in_array($tbProgram, $tbAllowedPrograms, true) ? $tbProgram : 'REFOCUS',
        'title' => (string) $tbMove['title'],
        'reason' => (string) ($tbMove['reason'] ?? ''),
        'est_minutes' => max(0, (int) ($tbMove['est_minutes'] ?? 0)),
        'roi_badge' => (string) ($tbMove['roi_badge'] ?? ''),
        'url' => (string) ($tbMove['url'] ?? site_url('/dashboard/refocus/daily-missions')),
    ];
    if (count($tbMoves) >= 3) {
        break;
    }
}
foreach ($tbFallbackMoves as $tbFb) {
    if (count($tbMoves) >= 3) {
        break;
    }
    $tbFb['rank'] = count($tbMoves) + 1;
    $tbMoves[] = $tbFb;
}
usort($tbMoves, static fn($a, $b) => $a['rank'] <=> $b['rank']);
$tbHeadline = trim((string) ($tacticalBriefing['headline'] ?? '')) !== '' ? (string) $tacticalBriefing['headline'] : 'Priority Tasks';
$tbSubheadline = trim((string) ($tacticalBriefing['subheadline'] ?? '')) !== '' ? (string) $tacticalBriefing['subheadline'] : 'Your highest-impact moves, ranked. Finish #1 first; everything after is a bonus.';
$tbSubheadline = str_replace('<=', '≤', $tbSubheadline);
$tbTrendLabel = trim((string) ($tacticalBriefing['readiness_trend_label'] ?? '')) !== ''
    ? (string) $tacticalBriefing['readiness_trend_label']
    : ($readinessPct > 0 ? ('Readiness ' . (int) $readinessPct . '%') : 'Getting Started');
$tbTotalMinutes = array_sum(array_map(static fn($m) => (int) $m['est_minutes'], $tbMoves));

// Resolve ONE unambiguous Primary Next Action CTA above the fold (canonical incomplete mission first)
$primaryMission = null;
foreach ((array) ($dto->todayPlannedTasks ?? []) as $candTask) {
    if (empty($candTask['done']) && !empty($candTask['title'])) {
        $primaryMission = $candTask;
        break;
    }
}
if ($primaryMission !== null) {
    $pmHref = !empty($primaryMission['source_url'])
        ? (string) $primaryMission['source_url']
        : site_url('/dashboard/refocus/daily-missions');
    if (strpos($pmHref, '#') === 0 || preg_match('#/dashboard\##i', $pmHref)) {
        $pmHref = site_url('/dashboard/refocus/daily-missions');
    }
    $primaryNextAction = [
        'eyebrow'    => 'NEXT CANONICAL MISSION',
        'title'      => (string) $primaryMission['title'],
        'program'    => strtoupper((string) ($primaryMission['program'] ?? 'REFOCUS')),
        'duration'   => (string) ($primaryMission['time'] ?? '25 min'),
        'done_means' => !empty($primaryMission['completion_criterion'])
            ? (string) $primaryMission['completion_criterion']
            : 'Complete the planned activity and confirm your honest outcome in Daily Missions.',
        'cta_label'  => !empty($dto->hasActiveSession) ? 'Resume Mission' : 'Start Next Mission',
        'cta_url'    => $pmHref,
    ];
} elseif (!empty($dto->savedLessonProgress)) {
    $slpHero = $dto->savedLessonProgress;
    $primaryNextAction = [
        'eyebrow'    => 'RESUME LEARNING',
        'title'      => (string) ($slpHero['lesson_title'] ?? 'Continue Lesson'),
        'program'    => 'RECONNECT',
        'duration'   => 'Concept Lesson',
        'done_means' => 'Watch the lesson to 90% coverage and complete the concept checkpoint.',
        'cta_label'  => 'Resume Lesson',
        'cta_url'    => site_url('/dashboard/courses/lesson/' . (int) ($slpHero['lesson_id'] ?? 0)),
    ];
} else {
    $topMove = $tbMoves[0] ?? [];
    $topUrl = (string) ($topMove['url'] ?? site_url('/dashboard/refocus/daily-missions'));
    if (strpos($topUrl, '#') === 0) {
        $topUrl = site_url('/dashboard/refocus/daily-missions');
    }
    $primaryNextAction = [
        'eyebrow'    => 'NEXT ACTION',
        'title'      => (string) ($topMove['title'] ?? $smartMoveTitle),
        'program'    => (string) ($topMove['program'] ?? 'REFOCUS'),
        'duration'   => ((int) ($topMove['est_minutes'] ?? $smartMoveMins)) . ' min',
        'done_means' => (string) ($topMove['reason'] ?? $smartMoveReason),
        'cta_label'  => 'Start Next Action',
        'cta_url'    => $topUrl,
    ];
}

$heatmap84d = is_array($pulseSnapshot['heatmap_84d'] ?? null) ? $pulseSnapshot['heatmap_84d'] : [];
if (count($heatmap84d) < 28) {
    $heatmap84d = [];
    for ($dIdx = 83; $dIdx >= 0; $dIdx--) {
        $dayStr = function_exists('wp_date') ? wp_date('Y-m-d', strtotime("-{$dIdx} days")) : gmdate('Y-m-d', strtotime("-{$dIdx} days"));
        $heatmap84d[] = [
            'date' => $dayStr,
            'focus_minutes' => 0,
            'problems_solved' => 0,
            'tasks_completed' => 0,
            'intensity_level' => 0,
        ];
    }
}
$heatmap28d = array_slice($heatmap84d, -28);
