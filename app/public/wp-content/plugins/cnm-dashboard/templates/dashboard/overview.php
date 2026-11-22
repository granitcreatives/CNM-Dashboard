<?php
/**
 * CNM Student OS - Student Dashboard Overview View Layout
 * Mapped to DashboardDTO View Model.
 */
?>
<div class="cnm-app-wrapper">
<?php
$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$targetStudentId = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
$showRise = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : false;
$showRewire = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : false;
$showRefocus = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : false;

$switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
if (current_user_can('manage_options') && $switchedStudentId):
?>
<div style="background: rgba(255, 193, 7, 0.15); border-bottom: 1px solid var(--primary-gold); padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; width: 100%; position: absolute; top:0; left:0; right:0; z-index: 9999; backdrop-filter: blur(10px);">
    <p style="margin:0; color: var(--primary-gold); font-size:12px; font-weight:700; font-family: monospace;">👁 ADMIN VIEWING: <?php echo esc_html($dto->userName); ?>'S STUDENT PROFILE</p>
    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin:0;">
        <input type="hidden" name="student_id" value="0">
        <button type="submit" class="cnm-btn" style="height:26px; padding: 0 12px; font-size:10px; background: var(--primary-gold); color: #000; border: none; font-weight:700; border-radius: 4px; cursor: pointer;">Exit Switched View</button>
    </form>
</div>
<style>
/* Add top spacing when admin switcher is visible to prevent layout overlapping */
.cnm-sidebar, .cnm-main-content {
    margin-top: 47px !important;
}
</style>
<?php endif; ?>
    <!-- Sidebar -->
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'dashboard']); ?>

    <!-- Workspace Panel -->
    <?php
    // Compute canonical Pulse Snapshot & Exam Stream ONCE before <header> for 100% parity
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
    ?>
    <div class="cnm-workspace">
        <!-- Top Navbar -->
        <header class="cnm-header-bar" style="height: 56px; min-height: 56px; border-bottom: 1px solid #23354E; background: rgba(7, 14, 27, 0.85); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); display: flex; align-items: center; justify-content: space-between; padding: 0 24px; position: sticky; top: 0; z-index: 100;">
            <div class="cnm-header-left" style="display: flex; align-items: center; gap: 14px; min-width: 0;">
                <button id="menu" class="hamburger" aria-label="Toggle navigation" style="min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; background: transparent; border: none; color: #BBC7D8; font-size: 20px; cursor: pointer;">☰</button>
                <span id="breadcrumb" style="font-size: 13.5px; font-weight: 600; color: #BBC7D8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">Workspace / Today</span>
            </div>
            <div class="header-right cnm-header-right" style="display: flex; align-items: center; gap: 12px; flex-shrink: 0;">
                <button type="button" class="cnm-header-search-btn" id="cnmOpenCommandPalette" aria-label="Open Command Palette (Ctrl+K)" style="display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; min-height: 44px; background: rgba(17, 26, 43, 0.85); border: 1px solid #23354E; border-radius: 8px; color: #8E9EB5; font-size: 13px; font-weight: 500; cursor: pointer; transition: all 0.15s ease;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <span>Search or jump to...</span>
                    <kbd class="cnm-kbd" style="display: inline-flex; align-items: center; padding: 1px 6px; background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.15); border-radius: 4px; font-family: monospace; font-size: 10.5px; color: #BBC7D8;">⌘K</kbd>
                </button>
                <?php if (!empty($switchedStudentId)): ?>
                    <span class="sample" style="color: var(--gold);">ADMIN PREVIEW · <?php echo esc_html($dto->userName); ?></span>
                <?php else: ?>
                    <span class="sample cnm-header-target-tag" style="display: inline-flex; align-items: center; padding: 4px 10px; background: rgba(242, 184, 75, 0.12); border: 1px solid rgba(242, 184, 75, 0.3); border-radius: 6px; color: #F2B84B; font-size: 11px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase;">
                        <?php echo esc_html($targetExamLabel); ?>
                    </span>
                <?php endif; ?>
                <a href="<?php echo esc_url(site_url('/dashboard#programs')); ?>" class="cnm-header-programs-btn" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; min-height: 44px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 13px; font-weight: 600; text-decoration: none;">
                    Programs <span class="cnm-header-chevron" aria-hidden="true" style="font-size: 11px;">⌵</span>
                </a>
                <a href="#profile-settings" class="cnm-header-account-btn" aria-label="Account Settings" title="<?php echo esc_attr($dto->userName); ?>" style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; min-height: 44px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #F4F7FC; font-size: 12.5px; font-weight: 700; text-decoration: none; flex-shrink: 0;">
                    <span class="cnm-header-avatar" style="width: 24px; height: 24px; border-radius: 50%; background: rgba(242, 184, 75, 0.2); color: #F2B84B; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 800;"><?php echo esc_html(strtoupper(substr(trim($dto->userName ?? 'Student'), 0, 2)) ?: 'ST'); ?></span>
                    <span class="cnm-header-chevron" aria-hidden="true" style="font-size: 11px; color: #BBC7D8;">⌵</span>
                </a>
                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-header-signout-btn" aria-label="Sign Out" title="Sign Out" style="display: inline-flex; align-items: center; gap: 5px; padding: 6px 12px; min-height: 44px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 12px; font-weight: 600; text-decoration: none; flex-shrink: 0;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    <span>Sign Out</span>
                </a>
            </div>
        </header>

        <!-- Dynamic Content Body -->
        <main class="cnm-main-content">
            <!-- ==========================================
                 PHASE 1: APPROVED PROTOTYPE STUDENT VIEWS
                 ========================================== -->

            <!-- 1. TODAY SCREEN -->
            <?php
            $currentUserRoles = (array) (wp_get_current_user()->roles ?? []);
            $isParentObserver = !empty($dto->isParentView)
                || !empty($dto->isReadOnly)
                || ($authz && method_exists($authz, 'isParentRole') && $authz->isParentRole(get_current_user_id()))
                || (isset($_GET['student_id']) && !current_user_can('manage_options'))
                || in_array('parent', $currentUserRoles, true)
                || in_array('cnm_parent', $currentUserRoles, true);

            // Dream College & Target AIR (reusing canonical $pulseSnapshot, $rawDreamMeta, $isNeet, $cleanExamType, $targetExamLabel computed above)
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

            $testsCompleted = isset($pulseSnapshot['tests_completed'])
                ? (int) $pulseSnapshot['tests_completed']
                : (int) ($dto->testsCount ?? 0);
            $activeDaysCount = isset($pulseSnapshot['active_days'])
                ? (int) $pulseSnapshot['active_days']
                : (int) ($dto->activeStudyDays ?? ($dto->weeklyPracticeDays ?? 0));
            $isCalibrating = array_key_exists('is_calibrating', $pulseSnapshot)
                ? (bool) $pulseSnapshot['is_calibrating']
                : ($testsCompleted === 0 && $activeDaysCount < 3);
            $calibrationMessage = !empty($pulseSnapshot['calibration_message'])
                ? (string) $pulseSnapshot['calibration_message']
                : 'Calibrating — complete 1 mock or 3 study days to unlock trajectory';
            $readinessPct = (int) ($dto->readinessScore > 0 ? $dto->readinessScore : ($accuracyPct > 0 ? $accuracyPct : 0));

            if ($isCalibrating) {
                $velocityPace = 'Building baseline';
                $projectedRank = $calibrationMessage;
                $consistencyIndex = 0;
            } elseif ($streakDays >= 7 || $testsCompleted >= 3) {
                $velocityPace = 'Strong Pace';
                $projectedRank = !empty($rawDreamMeta['projected_air_label']) ? (string) $rawDreamMeta['projected_air_label'] : (max(1, (int) round($targetAirGoal * 0.6)) . ' - ' . max(50, (int) round($targetAirGoal * 1.2)));
                $consistencyIndex = min(99, 85 + $streakDays);
            } elseif ($streakDays >= 3 || $testsCompleted >= 1) {
                $velocityPace = 'Steady Pace';
                $projectedRank = !empty($rawDreamMeta['projected_air_label']) ? (string) $rawDreamMeta['projected_air_label'] : (max(1, (int) round($targetAirGoal * 0.8)) . ' - ' . max(100, (int) round($targetAirGoal * 1.6)));
                $consistencyIndex = min(95, 74 + ($streakDays * 3));
            } else {
                $velocityPace = 'Steady Pace';
                $projectedRank = !empty($rawDreamMeta['projected_air_label']) ? (string) $rawDreamMeta['projected_air_label'] : ('Target ≤ ' . $targetAirGoal);
                $consistencyIndex = max(35, min(85, 45 + ($streakDays * 8) + ($testsCompleted * 10)));
            }

            // Unlockable Marks & Error DNA extraction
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

            // Smart Next Move extraction
            $smartMove = is_array($pulseSnapshot['smart_next_move'] ?? null) ? $pulseSnapshot['smart_next_move'] : [];
            $defaultNextUrl = !empty($dto->savedLessonProgress)
                ? ('/dashboard/courses/lesson/' . (int) $dto->savedLessonProgress['lesson_id'])
                : (!empty($dto->dueReviewItems) ? '#revision' : site_url('/dashboard/refocus/daily-missions'));
            $smartMoveProgram = (string) ($smartMove['program'] ?? (!empty($dto->dueReviewItems) ? 'REINFORCE' : 'RECONNECT'));
            $smartMoveTitle = (string) ($smartMove['title'] ?? (!empty($dto->dueReviewItems)
                ? ('Clear Due Recall: ' . ($dto->dueReviewItems[0]['concept_title'] ?? 'Active Concept'))
                : (!empty($dto->savedLessonProgress['lesson_title']) ? ('Resume: ' . $dto->savedLessonProgress['lesson_title']) : 'Complete Today’s Anchor Study Block')));
            $smartMoveReason = (string) ($smartMove['reason'] ?? 'Highest mark-recovery ROI based on your recent checkpoint & review history.');
            $smartMoveMins = (int) ($smartMove['est_minutes'] ?? 20);
            $smartMoveRoi = (string) ($smartMove['roi_marks_label'] ?? ($recoverableMarks > 0 ? ('+' . min(16, max(4, $recoverableMarks)) . ' Marks ROI') : '+4 to +8 Marks ROI'));
            $smartMoveUrl = (string) ($smartMove['url'] ?? $defaultNextUrl);

            // Wave 2: Daily Tactical Coach Briefing (StudentPulseService::getTacticalBriefing with safe SSR fallback)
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
                    'reason' => $tbDueCount > 0 ? 'Reviewing before you forget is the quickest way to keep marks you already earned.' : $smartMoveReason,
                    'est_minutes' => $tbDueCount > 0 ? min(30, max(10, $tbDueCount * 4)) : $smartMoveMins,
                    'roi_badge' => $tbDueCount > 0 ? $tbOverdueLabel : $smartMoveRoi,
                    'url' => $tbDueCount > 0 ? '#revision' : $smartMoveUrl,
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
                    'url' => (string) preg_replace('#^(?:https?://[^/]+)?/dashboard(\#[a-z0-9_-]+)$#i', '$1', (string) ($tbMove['url'] ?? site_url('/dashboard'))),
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
            $tbHeadline = trim((string) ($tacticalBriefing['headline'] ?? '')) !== ''
                ? (string) $tacticalBriefing['headline']
                : '3 Moves to Win Today';
            $tbSubheadline = trim((string) ($tacticalBriefing['subheadline'] ?? '')) !== ''
                ? (string) $tacticalBriefing['subheadline']
                : 'Your highest-impact moves, ranked. Finish #1 first; everything after is a bonus.';
            $tbTrendLabel = trim((string) ($tacticalBriefing['readiness_trend_label'] ?? '')) !== ''
                ? (string) $tacticalBriefing['readiness_trend_label']
                : ($readinessPct > 0 ? ('Readiness ' . (int) $readinessPct . '%') : 'Readiness calibrating');
            $tbForgettingDue = isset($tacticalBriefing['forgetting_curve_due'])
                ? max(0, (int) $tacticalBriefing['forgetting_curve_due'])
                : $tbDueCount;
            $tbTotalMinutes = array_sum(array_map(static fn($m) => (int) $m['est_minutes'], $tbMoves));

            // 84-Day Heatmap array — honest empty calendar cells when no real activity exists (zero synthetic data)
            $heatmap84d = is_array($pulseSnapshot['heatmap_84d'] ?? null) ? $pulseSnapshot['heatmap_84d'] : [];
            if (count($heatmap84d) < 28) {
                $heatmap84d = [];
                for ($dIdx = 83; $dIdx >= 0; $dIdx--) {
                    $dayStr = function_exists('wp_date') ? wp_date('Y-m-d', strtotime("-{$dIdx} days")) : gmdate('Y-m-d', strtotime("-{$dIdx} days"));
                    $heatmap84d[] = [
                        'date'              => $dayStr,
                        'focus_minutes'     => 0,
                        'problems_solved'   => 0,
                        'tasks_completed'   => 0,
                        'intensity_level'   => 0,
                    ];
                }
            }
            $heatmap28d = array_slice($heatmap84d, -28);
            ?>
            <div class="cnm-content-page active" id="page-today" data-active-vibe="<?php echo esc_attr($activeVibeMode); ?>" data-calibrating="<?php echo $isCalibrating ? '1' : '0'; ?>">
                <?php
                $isFirstUse = (
                    empty($dto->dueReviewItems) &&
                    empty($dto->recentReviewedItem) &&
                    empty($dto->savedLessonProgress) &&
                    ($dto->testsCount === 0) &&
                    (($dto->todayMissionsAssigned ?? 0) === 0 && empty($dto->todayPlannedTasks))
                );

                $dueReview = !empty($dto->dueReviewItems) ? $dto->dueReviewItems[0] : null;
                $recentReview = $dto->recentReviewedItem ?? null;
                $isDueReviewDone = ($dueReview && !empty($dueReview['latest_recall_result'])) || !empty($recentReview);
                $completedTasks = count(array_filter($dto->todayPlannedTasks ?? [], fn($t) => !empty($t['done'])));
                $totalTasks = count($dto->todayPlannedTasks ?? []);

                $hasPlannedSessions = !empty($dto->weeklyPlannedSessions) && $dto->weeklyPlannedSessions > 0;
                if ($hasPlannedSessions) {
                    $weeklyCompleted = (int)$dto->weeklyCompletedSessions;
                    $weeklyPlanned   = (int)$dto->weeklyPlannedSessions;
                    $weeklyPercent   = min(100, round(($weeklyCompleted / $weeklyPlanned) * 100, 1));
                } else {
                    $weeklyCompleted = (int)($dto->weeklyPracticeDays ?? 0);
                    $weeklyPlanned   = 7;
                    $weeklyPercent   = min(100, round(($weeklyCompleted / 7) * 100, 1));
                }

                // Hours capacity calculation (strictly timer-recorded focus hours; never fabricate hours from planner tasks)
                $weeklyDeclaredHours = !empty($dto->weeklyDeclaredHours) ? (float) $dto->weeklyDeclaredHours : round(($weeklyPlanned * 45) / 60, 1);
                $weeklyScheduledHours = isset($dto->weeklyScheduledHours) ? (float) $dto->weeklyScheduledHours : 0.0;
                $hoursPercent = ($weeklyDeclaredHours > 0) ? min(100, round(($weeklyScheduledHours / $weeklyDeclaredHours) * 100, 1)) : $weeklyPercent;

                // Academic Doubt Summary
                $overviewDoubtSummary = ['total_submitted_count' => 0, 'resolved_count' => 0];
                try {
                    $dbtRepo = cnm_app(\CNM\Dashboard\Database\DoubtRepository::class);
                    if ($dbtRepo) {
                        $overviewDoubtSummary = $dbtRepo->getParentSafeSummaryForStudent($targetStudentId);
                    }
                } catch (\Throwable $e) {}
                ?>
                <?php
                $tbReadinessTone = strtolower((string) ($tacticalBriefing['readiness_tone'] ?? ''));
                if ($tbReadinessTone === '') {
                    $tbReadinessTone = ($isCalibrating || $readinessPct <= 0 || stripos($tbTrendLabel, 'calibrat') !== false || stripos($tbTrendLabel, '0%') !== false)
                        ? 'neutral'
                        : ($readinessPct >= 60 ? 'positive' : 'amber');
                }
                if ($tbReadinessTone === 'neutral') {
                    $tbTrendLabel = 'Calibrating Baseline';
                }
                $tbTrendClass = $tbReadinessTone === 'neutral'
                    ? 'cnm-tb-pill--neutral'
                    : ($tbReadinessTone === 'amber' ? 'cnm-tb-pill--amber' : 'cnm-tb-pill--trend');

                // Build a true 4-week Mon–Sun calendar grid (28 cells aligned strictly to M T W T F S S)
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
                $dowIso = (int) $todayDtHm->format('N'); // 1=Mon .. 7=Sun
                $mondayThisWeek = $todayDtHm->modify('-' . ($dowIso - 1) . ' days');
                $gridStartMonday = $mondayThisWeek->modify('-21 days'); // 4 full Mon–Sun weeks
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
                        $cellData = [
                            'date'            => $cellIso,
                            'focus_minutes'   => 0,
                            'problems_solved' => 0,
                            'tasks_completed' => 0,
                            'intensity_level' => 0,
                            'is_future'       => $isFutureCell,
                        ];
                    }
                    if (!$isFutureCell && (int) ($cellData['intensity_level'] ?? 0) > 0) {
                        $litHeatmapDays28d++;
                    }
                    $heatmap28d[] = $cellData;
                }
                $activeDays28d = $litHeatmapDays28d;

                // Weekly subject mix from StudentPulseService (real minutes only, zero fabrication)
                $weeklySubjectMix = is_array($pulseSnapshot['weekly_subject_mix'] ?? null) ? $pulseSnapshot['weekly_subject_mix'] : [];
                $weeklySubjectTotalMins = (int) ($pulseSnapshot['weekly_subject_total_minutes'] ?? 0);
                // Clean greeting display name (strip parenthetical QA/fixture suffixes)
                $greetingName = trim((string) preg_replace('/\s*\((?:All\s+\d+\s+Programs|Demo|QA|Test)[^)]*\)\s*/i', ' ', (string) ($dto->userName ?? 'Student')));
                if ($greetingName === '') {
                    $greetingName = (string) ($dto->userName ?? 'Student');
                }
                $tbSubheadline = str_replace('<=', '≤', $tbSubheadline);
                ?>
                <div class="title-row cnm-today-title-row">
                    <div>
                        <div class="eyebrow"><?php echo $isFirstUse ? 'YOUR FIRST STEP' : 'MAKE ROOM FOR WHAT MATTERS'; ?></div>
                        <h1><?php echo $isFirstUse ? ('Welcome to CNM, ' . esc_html($greetingName) . '.') : ('A clear next step, ' . esc_html($greetingName) . '.'); ?></h1>
                        <p><?php echo $isFirstUse ? 'You don’t need a perfect plan to begin. Start with one foundational concept.' : 'A little revision, one new concept. That’s enough to move forward.'; ?></p>
                    </div>
                    <div class="cnm-today-header-controls">
                        <button type="button" id="cnmFocusViewToggle" class="cnm-focus-mode-toggle" aria-pressed="true">🎯 Focus View: ON (1 Next Step)</button>
                        <div class="date" style="text-align: right;">
                            <?php echo esc_html($dto->configuredDateFormatted); ?><br>
                            <span class="tag"><?php echo $isCalibrating ? 'Baseline Phase' : 'Active Prep'; ?> &middot; Your pace</span>
                        </div>
                        <!-- Compact Inline Daily Energy Mode Segmented Pill -->
                        <div class="cnm-vibe-inline-bar" id="cnmVibeModeBar" role="region" aria-label="Daily Energy Mode">
                            <span class="sr" id="cnmActiveVibeBadge">
                                <?php echo $activeVibeMode === 'beast' ? '⚡ Beast Mode · High-Focus Sprint' : ($activeVibeMode === 'mvd' ? '🛡️ Zero-Guilt MVD · 1 Anchor Move' : '🌊 Flow State · Balanced Pace'); ?>
                            </span>
                            <div class="cnm-vibe-pills-group" role="radiogroup" aria-label="Select Today's Study Energy">
                                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'beast' ? 'is-active' : ''; ?>" id="cnmVibeBeast" data-vibe-mode="beast" role="radio" aria-checked="<?php echo $activeVibeMode === 'beast' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span aria-hidden="true">⚡</span>
                                    <span>Beast</span>
                                </button>
                                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'flow' ? 'is-active' : ''; ?>" id="cnmVibeFlow" data-vibe-mode="flow" role="radio" aria-checked="<?php echo $activeVibeMode === 'flow' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span aria-hidden="true">🌊</span>
                                    <span>Flow</span>
                                </button>
                                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'mvd' ? 'is-active' : ''; ?>" id="cnmVibeMvd" data-vibe-mode="mvd" role="radio" aria-checked="<?php echo $activeVibeMode === 'mvd' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span aria-hidden="true">🛡️</span>
                                    <span>MVD</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Asymmetric 55% / 45% Hero Card: Your #1 Move Right Now -->
                <section class="cnm-tactical-briefing" id="cnmTacticalBriefingCard" aria-labelledby="cnmTbHeadline">
                    <div class="cnm-tb-head">
                        <div class="cnm-tb-head-copy">
                            <span class="cnm-tb-eyebrow">YOUR #1 MOVE RIGHT NOW</span>
                            <h2 class="cnm-tb-headline" id="cnmTbHeadline"><?php echo esc_html($tbHeadline); ?></h2>
                            <p class="cnm-tb-subheadline" id="cnmTbSubheadline"><?php echo esc_html($tbSubheadline); ?></p>
                        </div>
                        <div class="cnm-tb-meta">
                            <span class="cnm-tb-pill <?php echo esc_attr($tbTrendClass); ?>" id="cnmTbTrend"><?php echo $tbReadinessTone === 'neutral' ? esc_html($tbTrendLabel) : ('📈 ' . esc_html($tbTrendLabel)); ?></span>
                            <span class="cnm-tb-pill" id="cnmTbTotalMins">⏱ ~<?php echo (int) $tbTotalMinutes; ?> min total</span>
                        </div>
                    </div>
                    <ol class="cnm-tb-moves" id="cnmTbMoves">
                        <?php foreach ($tbMoves as $tbIdx => $tbMove): ?>
                            <li class="cnm-tb-move cnm-tb-move--<?php echo esc_attr(strtolower($tbMove['program'])); ?><?php echo $tbIdx === 0 ? ' is-primary' : ''; ?>" data-rank="<?php echo (int) $tbMove['rank']; ?>">
                                <span class="cnm-tb-rank" aria-hidden="true"><?php echo (int) ($tbIdx + 1); ?></span>
                                <div class="cnm-tb-move-body">
                                    <?php if ($tbIdx === 1): ?>
                                        <div class="cnm-tb-mvd-optional-hint">Optional if energy returns</div>
                                    <?php endif; ?>
                                    <div class="cnm-tb-move-tags">
                                        <span class="cnm-tb-program"><?php echo esc_html($tbMove['program']); ?></span>
                                        <?php if ($tbMove['est_minutes'] > 0): ?>
                                            <span class="cnm-tb-mins">⏱ <?php echo (int) $tbMove['est_minutes']; ?> min</span>
                                        <?php endif; ?>
                                        <?php if ($tbMove['roi_badge'] !== ''): ?>
                                            <span class="cnm-tb-roi"><?php echo esc_html($tbMove['roi_badge']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="cnm-tb-move-title"><?php echo esc_html($tbMove['title']); ?></h3>
                                    <?php if ($tbMove['reason'] !== ''): ?>
                                        <p class="cnm-tb-move-reason"><?php echo esc_html($tbMove['reason']); ?></p>
                                    <?php endif; ?>
                                    <?php if ($tbIdx === 0):
                                        $tbPrimaryLogical = trim((string) ($tbMove['reason'] !== '' ? $tbMove['reason'] : 'Highest mark-recovery priority in your study plan today.') . (!empty($tbMove['roi_badge']) ? (' · ' . $tbMove['roi_badge']) : ''));
                                        $tbPrimaryMins = max(10, (int) ($tbMove['est_minutes'] ?? 20));
                                        $tbPrimaryEmotional = '~' . $tbPrimaryMins . ' min · Complete #1 first and today already counts as a win — zero guilt.';
                                    ?>
                                        <div class="cnm-next-step-why-grid" aria-label="Why this is your #1 move">
                                            <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                                <span class="cnm-next-step-why-kicker">Logical Why</span>
                                                <p class="cnm-next-step-why-text"><?php echo esc_html($tbPrimaryLogical); ?></p>
                                            </div>
                                            <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                                <span class="cnm-next-step-why-kicker">Emotional Why</span>
                                                <p class="cnm-next-step-why-text"><?php echo esc_html($tbPrimaryEmotional); ?></p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <a class="cnm-tb-launch" href="<?php echo esc_url($tbMove['url']); ?>" aria-label="<?php echo esc_attr('Start move ' . ($tbIdx + 1) . ': ' . $tbMove['title']); ?>">
                                    <?php echo $tbIdx === 0 ? 'Start #1 &rarr;' : 'Go &rarr;'; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php if (count($tbMoves) > 1):
                        $bonusMovesCount = count($tbMoves) - 1;
                    ?>
                        <button type="button"
                                class="cnm-tb-bonus-toggle"
                                id="cnmTbBonusMovesToggle"
                                aria-expanded="false"
                                aria-controls="cnmTbMoves"
                                data-bonus-count="<?php echo (int) $bonusMovesCount; ?>">
                            After #1: Show <?php echo (int) $bonusMovesCount; ?> optional bonus move<?php echo $bonusMovesCount === 1 ? '' : 's'; ?> &#9662;
                        </button>
                    <?php endif; ?>
                </section>

                <!-- Balanced 60% / 40% Two-Column Body (Symmetrical 6-Card Architecture) -->
                <div class="cnm-rh-grid cnm-rh-grid--balanced">
                    <!-- Left Column (60%): Today's Plan + Marks You Can Recover -->
                    <div class="cnm-rh-col">
                        <!-- 1. Today's Plan -->
                        <section class="cnm-rh-card" id="cnmStrategicQueueCard">
                            <div class="section-head" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;">
                                <div>
                                    <div class="cnm-rh-card-eyebrow">DAILY CHECKLIST</div>
                                    <h2 class="cnm-rh-card-title-sm" style="margin: 0;">Today’s Plan</h2>
                                </div>
                                <div style="display: inline-flex; align-items: center; gap: 10px;">
                                    <span class="tag" style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: rgba(242, 184, 75, 0.12); color: #F2B84B; border: 1px solid rgba(242, 184, 75, 0.28);">
                                        <span id="taskCompletedCount"><?php echo (int)$completedTasks; ?></span> / <span id="taskTotalCount"><?php echo (int)$totalTasks; ?></span> done
                                    </span>
                                    <?php if (!$isParentObserver): ?>
                                        <button type="button" class="btn text" data-action="adjust" style="font-size: 13px; color: var(--cnm-refocus-gold, #F2B84B); background: transparent; border: none; cursor: pointer; font-weight: 600; min-height: 44px;">Adjust today &#8599;</button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Supportive Smart Zero-Guilt MVD Banner -->
                            <?php
                            $mvdHeading = ($totalTasks === 1 && $completedTasks === 1)
                                ? 'Anchor move complete — streak protected for today.'
                                : (($totalTasks <= 1)
                                    ? 'Low energy day? Complete this 1 anchor move (15–25 min) — zero guilt.'
                                    : 'Low energy day? Protect the streak with this 1 move — zero guilt.');
                            $mvdDetail = ($totalTasks === 1 && $completedTasks === 1)
                                ? 'Rest guilt-free or add a short bonus sprint if energy returns.'
                                : (($totalTasks <= 1)
                                    ? 'Finish this single priority move to protect today’s consistency.'
                                    : 'Secondary tasks are safely dimmed below so you can focus 100% on your single anchor win (15–25 min).');
                            ?>
                            <div class="cnm-vibe-mvd-banner" id="cnmVibeMvdBanner" <?php echo $activeVibeMode === 'mvd' ? '' : 'hidden style="display:none;"'; ?>>
                                <span class="cnm-vibe-mvd-icon" aria-hidden="true">🛡️</span>
                                <div class="cnm-vibe-mvd-copy">
                                    <strong><?php echo esc_html($mvdHeading); ?></strong>
                                    <span><?php echo esc_html($mvdDetail); ?></span>
                                </div>
                            </div>

                            <div class="cnm-task-list cnm-rh-task-list" id="todayTaskList">
                                <?php if (!empty($dto->todayPlannedTasks)): ?>
                                    <?php foreach ($dto->todayPlannedTasks as $idx => $t): ?>
                                        <div class="task cnm-rh-task-item" data-task-wrapper="<?php echo esc_attr($t['id']); ?>">
                                            <button type="button" 
                                                    class="check <?php echo !empty($t['done']) ? 'done' : ''; ?>" 
                                                    data-task-id="<?php echo esc_attr($t['id']); ?>" 
                                                    data-task-source="<?php echo esc_attr($t['source'] ?? 'planner'); ?>"
                                                    <?php if (!empty($t['item_uid'])): ?>data-item-uid="<?php echo esc_attr($t['item_uid']); ?>"<?php endif; ?>
                                                    <?php if (isset($t['slot'])): ?>data-slot="<?php echo esc_attr($t['slot']); ?>"<?php endif; ?>
                                                    <?php if ($isParentObserver): ?>disabled aria-disabled="true"<?php endif; ?>
                                                    aria-label="<?php echo !empty($t['done']) ? 'Reopen' : 'Complete'; ?> <?php echo esc_attr($t['title']); ?>">
                                                <?php echo !empty($t['done']) ? '&#10003;' : ''; ?>
                                            </button>
                                            <div class="detail" style="min-width: 0; flex: 1;">
                                                <?php 
                                                    $taskHref = !empty($t['source_url']) ? $t['source_url'] : ($t['route'] ?? 'today');
                                                    $isExternalUrl = str_starts_with($taskHref, '/') || str_starts_with($taskHref, 'http');
                                                ?>
                                                <a href="<?php echo $isExternalUrl ? esc_url($taskHref) : ('#' . esc_attr($taskHref)); ?>" class="cnm-today-task-link" style="color: var(--cnm-refocus-text-primary, #F4F7FC); font-weight: 600; text-decoration: none;">
                                                    <?php echo esc_html($t['title']); ?>
                                                </a>
                                                <?php if (!empty($t['sub'])): ?>
                                                    <small style="display: block; color: var(--cnm-refocus-text-secondary, #BBC7D8); margin-top: 2px;"><?php echo esc_html($t['sub']); ?></small>
                                                <?php endif; ?>
                                                <?php if (!empty($t['completion_criterion'])): ?>
                                                    <div class="mini" style="font-size: 11px; color: var(--cnm-refocus-gold, #F2B84B); margin-top: 3px;">
                                                        <strong>Done means:</strong> <?php echo esc_html($t['completion_criterion']); ?>
                                                    </div>
                                                <?php endif; ?>
                                                <?php if (!$isParentObserver && !empty($t['done']) && !empty($t['completion_note'])): ?>
                                                    <div class="mini" style="font-size: 11px; color: var(--cnm-refocus-success, #4ADE80); margin-top: 3px;">
                                                        &#10003; <strong>Self-reported:</strong> <?php echo esc_html($t['completion_note']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <span class="task-time"><?php echo esc_html($t['time'] ?? '25 min'); ?></span>
                                            <a class="btn text" href="<?php echo $isExternalUrl ? esc_url($taskHref) : ('#' . esc_attr($taskHref)); ?>" aria-label="Open <?php echo esc_attr($t['title']); ?>">&#8599;</a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="empty" style="padding: 24px; text-align: center; background: rgba(7, 14, 27, 0.5); border: 1px dashed var(--cnm-refocus-border, #2B3B52); border-radius: 8px;">
                                        <p class="mini" style="color: var(--cnm-refocus-text-secondary, #BBC7D8); margin: 0 0 10px;">No tasks scheduled for today.</p>
                                        <?php if (!$isParentObserver): ?>
                                            <button type="button" class="btn text" data-action="adjust" style="font-size: 13px; color: var(--cnm-refocus-gold, #F2B84B); min-height: 44px;">Adjust today or add from Weekly Planner &rarr;</button>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Beast Mode Bonus Stretch Drill CTA (Visible when Vibe Mode = beast) -->
                            <div class="cnm-vibe-beast-bonus" id="cnmVibeBeastBonusCard" <?php echo $activeVibeMode === 'beast' ? '' : 'hidden style="display:none;"'; ?>>
                                <div class="cnm-vibe-beast-info">
                                    <span class="cnm-vibe-beast-tag">⚡ BEAST MODE · TIMED STRETCH</span>
                                    <strong>10-Minute Timed Speed Sprint</strong>
                                    <span>Build steady exam pacing on high-yield practice questions.</span>
                                </div>
                                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rh-btn cnm-rh-btn-primary">
                                    Launch Speed Sprint &rarr;
                                </a>
                            </div>

                            <div class="section-note" id="todayTaskSummary" aria-live="polite" style="margin-top: 12px; font-size: 12px; color: var(--cnm-refocus-text-secondary, #BBC7D8); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                                <span><?php echo (int)$completedTasks; ?> of <?php echo (int)$totalTasks; ?> tasks completed</span>
                                <span>Plans can change. Your progress stays.</span>
                            </div>
                        </section>

                        <!-- Left Column Progressive Drawer: Recoverable Marks Vault + Target Trajectory -->
                        <div class="cnm-progressive-drawer" id="cnmTodayVaultTrajectoryDrawer" data-drawer-id="today-vault-trajectory">
                            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmTodayVaultTrajectoryDrawerBody">
                                <span class="cnm-progressive-drawer__label">Recoverable Marks Vault &amp; Target Trajectory</span>
                                <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
                            </button>
                            <div class="cnm-progressive-drawer__body" id="cnmTodayVaultTrajectoryDrawerBody">
                        <?php
                        $hasErrorDnaSignal = array_key_exists('has_error_dna', $pulseSnapshot)
                            ? (!empty($pulseSnapshot['has_error_dna']) && $dnaTotalCount > 0)
                            : ($dnaTotalCount > 0);
                        ?>
                        <?php if ($recoverableMarks > 0 || $hasErrorDnaSignal): ?>
                        <!-- 2. Marks You Can Recover (Actionable — never hollow) -->
                        <section class="cnm-rh-card cnm-unlock-vault-card" id="cnmUnlockVaultCard">
                            <div class="cnm-unlock-vault-header">
                                <div>
                                    <div class="cnm-rh-card-eyebrow" style="color: #4ADE80; margin-bottom: 4px;">MARKS YOU CAN RECOVER</div>
                                    <h3 class="cnm-rh-card-title-sm" style="margin: 0;">Recoverable Marks &amp; Mistake Patterns</h3>
                                </div>
                                <span class="cnm-unlock-marks-badge" id="cnmUnlockableMarksBadge">
                                    +<?php echo (int) $recoverableMarks; ?> Marks Recoverable
                                </span>
                            </div>

                            <?php if ($hasErrorDnaSignal): ?>
                                <div class="cnm-error-dna-mini-strip" aria-label="Mistake Pattern Breakdown">
                                    <?php if ($dnaConceptGap > 0): ?>
                                        <span class="cnm-dna-mini-pill cnm-dna-mini-pill--concept">
                                            <span>🧠 Concept Gap:</span> <strong><?php echo (int) $dnaConceptGap; ?></strong>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($dnaFormulaSlip > 0): ?>
                                        <span class="cnm-dna-mini-pill cnm-dna-mini-pill--formula">
                                            <span>📐 Formula Slip:</span> <strong><?php echo (int) $dnaFormulaSlip; ?></strong>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($dnaCalcTrap > 0): ?>
                                        <span class="cnm-dna-mini-pill cnm-dna-mini-pill--calc">
                                            <span>🔢 Calc Trap:</span> <strong><?php echo (int) $dnaCalcTrap; ?></strong>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($dnaTimePanic > 0): ?>
                                        <span class="cnm-dna-mini-pill cnm-dna-mini-pill--panic">
                                            <span>⏱️ Time Panic:</span> <strong><?php echo (int) $dnaTimePanic; ?></strong>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div style="margin-top: 14px;">
                                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>" class="cnm-rh-btn cnm-rh-btn-outline-gold" style="min-height: 44px;">
                                        Fix Top Mistake &rarr;
                                    </a>
                                </div>
                            <?php else: ?>
                                <?php
                                $recBreakdown = is_array($pulseSnapshot['unlockable_marks_breakdown'] ?? null)
                                    ? $pulseSnapshot['unlockable_marks_breakdown']
                                    : [];
                                $autopsyMarks = (int) ($tacticalBriefing['recoverable_autopsy_marks'] ?? $recBreakdown['autopsy_marks'] ?? 0);
                                $pendingReassess = (int) ($tacticalBriefing['recoverable_pending_reassessments'] ?? $recBreakdown['pending_reassessments'] ?? 0);
                                $dueRevCnt = count($dto->dueReviewItems ?? []);
                                $recSourceLabel = trim((string) ($tacticalBriefing['recoverable_source_label'] ?? $pulseSnapshot['recoverable_source_label'] ?? ''));

                                if ($pendingReassess > 0 && $autopsyMarks === 0) {
                                    if ($recSourceLabel === '') {
                                        $recSourceLabel = $pendingReassess . ' unredeemed practice reassessment' . ($pendingReassess > 1 ? 's' : '') . ' (+' . (int) $recoverableMarks . ' marks) — or tag mock slips in Autopsy to unlock Error DNA.';
                                    }
                                    $recCtaUrl = site_url('/dashboard/reinforce/reassessments');
                                    $recCtaLabel = 'Review Reassessment →';
                                } elseif ($autopsyMarks === 0 && $pendingReassess === 0 && $dueRevCnt > 0) {
                                    $recSourceLabel = 'Protect +' . (int) $recoverableMarks . ' marks from ' . $dueRevCnt . ' due spaced review' . ($dueRevCnt > 1 ? 's' : '') . ' — clear retention or log a mock slip in Autopsy.';
                                    $recCtaUrl = '#revision';
                                    $recCtaLabel = 'Clear Due Review →';
                                } else {
                                    if ($recSourceLabel === '') {
                                        $recSourceLabel = 'Classify your recent errors in Mock Autopsy to unlock Error DNA patterns.';
                                    }
                                    $recCtaUrl = site_url('/dashboard/rise/autopsy');
                                    $recCtaLabel = 'Tag in Mock Autopsy →';
                                }

                                if ($isParentObserver && $recCtaUrl !== '#revision') {
                                    $recCtaUrl = add_query_arg('student_id', $targetStudentId, $recCtaUrl);
                                }
                                ?>
                                <p class="cnm-rh-card-sub" style="margin: 10px 0 14px; font-size: 13px;">
                                    <?php echo esc_html($recSourceLabel); ?>
                                </p>
                                <a href="<?php echo esc_url($recCtaUrl); ?>" class="cnm-rh-btn cnm-rh-btn-outline-gold" style="min-height: 44px;">
                                    <?php echo esc_html($recCtaLabel); ?>
                                </a>
                            <?php endif; ?>
                        </section>
                        <?php endif; ?>

                        <!-- 3. Compact Dream Target & Trajectory Card (60% Left Column for crisp single-row header & column symmetry) -->
                        <?php
                        $calDaysLogged = min(3, max(0, (int) $activeDays28d));
                        $calProgressPct = (int) round(($calDaysLogged / 3) * 100);
                        $barWidthPct = $isCalibrating ? $calProgressPct : (int) $consistencyIndex;
                        ?>
                        <section class="cnm-rh-card cnm-velocity-hud">
                            <div class="cnm-velocity-header">
                                <div class="cnm-velocity-goal">
                                    <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #F2B84B; flex-shrink: 0;" aria-hidden="true"></span>
                                    <span>TARGET: <strong id="cnmHudTargetExam"><?php echo esc_html($targetExamLabel); ?></strong> &middot; DREAM: <strong id="cnmHudDreamCollege"><?php echo esc_html($dreamCollege); ?></strong></span>
                                    <?php if (!$isParentObserver): ?>
                                        <button type="button" class="cnm-customize-target-trigger" id="cnmCustomizeTargetBtn" aria-haspopup="dialog" aria-controls="cnmDreamTargetModal">
                                            🎯 Customize Target
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <div class="cnm-velocity-badge">
                                    <?php if ($isCalibrating && (int) $totalXpVal === 0): ?>
                                        <span>Starter</span>
                                    <?php else: ?>
                                        <span>⚡ <?php echo (int) $totalXpVal; ?> XP</span>
                                    <?php endif; ?>
                                    <span>&middot;</span>
                                    <span>LVL <?php echo (int) $currentLevel; ?></span>
                                    <span>&middot;</span>
                                    <span id="cnmHudTargetAirBadge">Goal: AIR &le; <?php echo (int) $targetAirGoal; ?></span>
                                </div>
                            </div>

                            <div class="cnm-velocity-projection">
                                <div>
                                    <div style="font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #BBC7D8; margin-bottom: 2px;">Trajectory Status</div>
                                    <div class="cnm-velocity-air" <?php echo $isCalibrating ? 'style="font-size: 13.5px; font-weight: 600; color: #BBC7D8; line-height: 1.4;"' : ''; ?>>
                                        <?php if (!$isCalibrating): ?>AIR <?php endif; ?><strong id="cnmHudProjectedAir" data-calibrating="<?php echo $isCalibrating ? '1' : '0'; ?>"><?php echo esc_html($projectedRank); ?></strong>
                                    </div>
                                </div>
                                <div class="cnm-velocity-index">
                                    <span><strong><?php echo esc_html($velocityPace); ?></strong></span>
                                    <?php if ($isCalibrating): ?>
                                        <span>&bull;</span>
                                        <span><?php echo (int) $calDaysLogged; ?> / 3 study days logged</span>
                                    <?php else: ?>
                                        <span>&bull;</span>
                                        <span>Consistency: <strong><?php echo (int)$consistencyIndex; ?>/100</strong></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="cnm-velocity-bar">
                                <div class="cnm-velocity-bar-fill<?php echo $isCalibrating ? ' is-calibrating' : ''; ?>" style="width: <?php echo esc_attr((string) $barWidthPct); ?>%;"></div>
                            </div>
                        </section>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column (40%): Focus Sprint + Unified Consistency & Rhythm -->
                    <div class="cnm-rh-col">
                        <!-- 1. Focus Block Launcher (Interactive Radio Preset Selector + Single Dynamic CTA) -->
                        <section class="cnm-rh-card">
                            <div class="cnm-rh-card-eyebrow">DEEP FOCUS</div>
                            <h3 class="cnm-rh-card-title-sm">Focus Sprint</h3>
                            <?php
                            $fbBaseUrl = $isParentObserver
                                ? add_query_arg('student_id', $targetStudentId, site_url('/dashboard/refocus/focus-blocks'))
                                : site_url('/dashboard/refocus/focus-blocks');
                            ?>
                            <?php if (!empty($dto->hasActiveSession)): ?>
                                <div style="background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 8px; padding: 12px 14px; margin-top: 12px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                                    <div>
                                        <span style="color: #4ADE80; font-size: 13px; font-weight: 700; display: block;">⚡ Active Focus Session in Progress</span>
                                        <span style="color: #BBC7D8; font-size: 12px;">Timer running in REFOCUS Cockpit</span>
                                    </div>
                                    <a href="<?php echo esc_url($fbBaseUrl); ?>" class="cnm-rh-btn cnm-rh-btn-primary" style="min-height: 44px; padding: 6px 14px; font-size: 13px;">Resume &rarr;</a>
                                </div>
                            <?php else: ?>
                                <p class="cnm-rh-card-sub" style="margin-top: 6px; margin-bottom: 0; font-size: 13px;">
                                    Choose a structured timebox for uninterrupted deliberate practice.
                                </p>
                                <div class="cnm-rh-focus-presets" role="radiogroup" aria-label="Select Focus Sprint Duration">
                                    <button type="button" class="cnm-rh-focus-preset-btn" role="radio" aria-checked="false" data-focus-preset="25" style="min-height: 44px;">
                                        <span class="cnm-rh-focus-preset-mins">25m</span>
                                        <span class="cnm-rh-focus-preset-label">Sprint</span>
                                    </button>
                                    <button type="button" class="cnm-rh-focus-preset-btn is-selected" role="radio" aria-checked="true" data-focus-preset="50" style="min-height: 44px;">
                                        <span class="cnm-rh-focus-preset-mins">50m</span>
                                        <span class="cnm-rh-focus-preset-label">Standard</span>
                                    </button>
                                    <button type="button" class="cnm-rh-focus-preset-btn" role="radio" aria-checked="false" data-focus-preset="90" style="min-height: 44px;">
                                        <span class="cnm-rh-focus-preset-mins">90m</span>
                                        <span class="cnm-rh-focus-preset-label">Deep Dive</span>
                                    </button>
                                </div>
                                <?php
                                $focusContextTopic = '';
                                foreach ((array) ($dto->todayPlannedTasks ?? []) as $tCand) {
                                    if (empty($tCand['done']) && !empty($tCand['title'])) {
                                        $focusContextTopic = (string) $tCand['title'];
                                        break;
                                    }
                                }
                                if ($focusContextTopic === '' && !empty($tbMoves[0]['title'])) {
                                    $focusContextTopic = (string) $tbMoves[0]['title'];
                                }
                                $focusContextTopic = trim((string) preg_replace('/^(?:Spaced Recall|Weakest-Link Sprint|Revisit Bookmark):\s*/i', '', $focusContextTopic));
                                if (strlen($focusContextTopic) > 80) {
                                    $focusContextTopic = rtrim(substr($focusContextTopic, 0, 80));
                                }
                                $fbLaunchHref = add_query_arg('preset', '50', $fbBaseUrl);
                                if (!$isParentObserver && $focusContextTopic !== '') {
                                    $fbLaunchHref = add_query_arg('topic', $focusContextTopic, $fbLaunchHref);
                                }
                                ?>
                                <a href="<?php echo esc_url($fbLaunchHref); ?>"
                                   id="cnmLaunchFocusBlockBtn"
                                   aria-live="polite"
                                   data-base-url="<?php echo esc_url($fbBaseUrl); ?>"
                                   <?php if (!$isParentObserver && $focusContextTopic !== ''): ?>data-focus-topic="<?php echo esc_attr($focusContextTopic); ?>"<?php endif; ?>
                                   class="cnm-rh-btn cnm-rh-btn-outline-gold cnm-rh-btn-full"
                                   style="width: 100%; min-height: 44px;">
                                    Launch 50m Focus Block &rarr;
                                </a>
                            <?php endif; ?>
                        </section>

                        <!-- 2. Unified Consistency & Rhythm Card (4-Metric Strip + True 4x7 Mon-Sun Heatmap + Weekly Capacity & Subject Balance) -->
                        <?php
                        $dueReviewCount = count($dto->dueReviewItems ?? []);
                        $hmRangeStartRaw = !empty($heatmap28d[0]['date']) ? (string) $heatmap28d[0]['date'] : $todayIsoForHm;
                        $hmRangeEndRaw = !empty($heatmap28d[count($heatmap28d) - 1]['date']) ? (string) $heatmap28d[count($heatmap28d) - 1]['date'] : $todayIsoForHm;
                        $hmRangeStart = function_exists('wp_date') && strtotime($hmRangeStartRaw) !== false ? wp_date('j M', strtotime($hmRangeStartRaw)) : $hmRangeStartRaw;
                        $hmRangeEnd = function_exists('wp_date') && strtotime($hmRangeEndRaw) !== false ? wp_date('j M', strtotime($hmRangeEndRaw)) : $hmRangeEndRaw;
                        $loggedTimerLabel = ($weeklyScheduledHours < 1.0)
                            ? ((int) round($weeklyScheduledHours * 60) . 'm logged')
                            : (rtrim(rtrim(number_format((float) $weeklyScheduledHours, 1), '0'), '.') . 'h logged');
                        $targetTimerLabel = ($weeklyDeclaredHours < 1.0)
                            ? ((int) round($weeklyDeclaredHours * 60) . 'm/wk')
                            : (rtrim(rtrim(number_format((float) $weeklyDeclaredHours, 1), '0'), '.') . 'h/wk');
                        ?>
                        <!-- Right Column Progressive Drawer: Consistency & Rhythm -->
                        <div class="cnm-progressive-drawer" id="cnmTodayConsistencyDrawer" data-drawer-id="today-consistency">
                            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmTodayConsistencyDrawerBody">
                                <span class="cnm-progressive-drawer__label">28-Day Consistency &amp; Rhythm Heatmap</span>
                                <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
                            </button>
                            <div class="cnm-progressive-drawer__body" id="cnmTodayConsistencyDrawerBody">
                        <section class="cnm-rh-card">
                            <div class="cnm-rh-card-eyebrow">28-DAY MOMENTUM</div>
                            <h3 class="cnm-rh-card-title-sm">Consistency &amp; Rhythm</h3>
                            <div class="cnm-rh-momentum-grid">
                                <div class="cnm-rh-momentum-stat">
                                    <span class="cnm-rh-stat-num<?php echo ((int) $streakDays >= 1) ? ' cnm-rh-stat-num--gold' : ''; ?>"><?php echo (int) $streakDays; ?></span>
                                    <span class="cnm-rh-stat-label"><?php echo ((int) $streakDays === 1) ? 'Streak Day' : 'Streak Days'; ?></span>
                                </div>
                                <div class="cnm-rh-momentum-stat">
                                    <span class="cnm-rh-stat-num"><?php echo (int)($testsCompleted); ?></span>
                                    <span class="cnm-rh-stat-label"><?php echo ((int) $testsCompleted === 1) ? 'Mock' : 'Mocks'; ?></span>
                                </div>
                                <div class="cnm-rh-momentum-stat">
                                    <span class="cnm-rh-stat-num"><?php echo (int) $activeDays28d; ?></span>
                                    <span class="cnm-rh-stat-label"><?php echo ((int) $activeDays28d === 1) ? 'Active Day (28d)' : 'Active Days (28d)'; ?></span>
                                </div>
                                <div class="cnm-rh-momentum-stat">
                                    <span class="cnm-rh-stat-num"><?php echo (int) $dueReviewCount; ?></span>
                                    <span class="cnm-rh-stat-label"><?php echo ($dueReviewCount === 1) ? 'Due Review' : 'Due Reviews'; ?></span>
                                </div>
                            </div>

                            <!-- True 4 x 7 Mon-Sun Calendar Heatmap -->
                            <div class="cnm-mini-heatmap-box" id="cnmTodayMiniHeatmap">
                                <div class="cnm-mini-heatmap-head">
                                    <span>Last 28 Days (<?php echo esc_html($hmRangeStart . ' – ' . $hmRangeEnd); ?>)</span>
                                    <button type="button" class="cnm-mini-heatmap-link" onclick="window.cnmNavigateTo('progress')">84-Day Radar &rarr;</button>
                                </div>
                                <div class="cnm-mini-heatmap-weekdays" aria-hidden="true">
                                    <span>M</span><span>T</span><span>W</span><span>T</span><span>F</span><span>S</span><span>S</span>
                                </div>
                                <div class="cnm-mini-heatmap-grid" role="group" aria-label="28-Day Study Consistency Calendar">
                                    <?php foreach ($heatmap28d as $hmDay):
                                        $hmDate = (string) ($hmDay['date'] ?? '');
                                        $hmFocus = (int) ($hmDay['focus_minutes'] ?? 0);
                                        $hmProbs = (int) ($hmDay['problems_solved'] ?? 0);
                                        $hmTasks = (int) ($hmDay['tasks_completed'] ?? 0);
                                        $hmLevel = max(0, min(4, (int) ($hmDay['intensity_level'] ?? 0)));
                                        $hmIsToday = ($hmDate === $todayIsoForHm);
                                        $hmIsFuture = !empty($hmDay['is_future']);
                                        $hmTip = $hmIsFuture
                                            ? sprintf('%s · Upcoming', $hmDate)
                                            : sprintf('%s · %dm Focus · %d Problems · %d Tasks', $hmDate, $hmFocus, $hmProbs, $hmTasks);
                                    ?>
                                        <button type="button"
                                                class="cnm-heatmap-cell cnm-heatmap-cell--lvl-<?php echo $hmLevel; ?><?php echo $hmIsToday ? ' cnm-heatmap-cell--today' : ''; ?><?php echo $hmIsFuture ? ' cnm-heatmap-cell--future' : ''; ?>"
                                                data-date="<?php echo esc_attr($hmDate); ?>"
                                                data-focus-mins="<?php echo $hmFocus; ?>"
                                                data-problems="<?php echo $hmProbs; ?>"
                                                data-tasks="<?php echo $hmTasks; ?>"
                                                data-intensity="<?php echo $hmLevel; ?>"
                                                <?php if ($hmIsFuture): ?>disabled<?php endif; ?>
                                                title="<?php echo esc_attr($hmTip); ?>"
                                                aria-label="<?php echo esc_attr($hmTip); ?>"></button>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cnm-mini-heatmap-legend" aria-hidden="true">
                                    <span class="cnm-hm-legend-scale">
                                        <span>Less</span>
                                        <span class="cnm-hm-swatch cnm-heatmap-cell--lvl-0" aria-hidden="true"></span>
                                        <span class="cnm-hm-swatch cnm-heatmap-cell--lvl-1" aria-hidden="true"></span>
                                        <span class="cnm-hm-swatch cnm-heatmap-cell--lvl-2" aria-hidden="true"></span>
                                        <span class="cnm-hm-swatch cnm-heatmap-cell--lvl-3" aria-hidden="true"></span>
                                        <span class="cnm-hm-swatch cnm-heatmap-cell--lvl-4" aria-hidden="true"></span>
                                        <span>More</span>
                                    </span>
                                    <span class="cnm-hm-legend-today">
                                        <span class="cnm-hm-swatch cnm-heatmap-cell--today" aria-hidden="true"></span>
                                        <span>Today</span>
                                    </span>
                                </div>
                                <div class="cnm-heatmap-readout-mini" id="cnmTodayHeatmapReadout" aria-live="polite">Tap or hover any day to see your study log.</div>
                            </div>

                            <!-- Weekly Hours & Honest Subject Balance -->
                            <div style="margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--cnm-refocus-border, #2B3B52);">
                                <div class="cnm-rh-progress-bar">
                                    <div class="cnm-rh-progress-fill" style="width: <?php echo esc_attr($weeklyPercent); ?>%;"></div>
                                </div>
                                <div class="cnm-rh-progress-labels">
                                    <span><?php echo (int) $weeklyCompleted; ?> / <?php echo (int) $weeklyPlanned; ?> sessions (<?php echo (int) round($weeklyPercent); ?>%)</span>
                                    <span>Focus timer: <?php echo esc_html($loggedTimerLabel . ' · Target ' . $targetTimerLabel); ?></span>
                                </div>
                                <p class="cnm-rh-card-sub" style="margin-top: 8px; margin-bottom: 0; font-size: 12.5px;">
                                    <?php echo (int) $weeklyCompleted; ?> of <?php echo (int) $weeklyPlanned; ?> planned sessions completed across <?php echo (int) max((int)($dto->weeklyPracticeDays ?? 0), ($weeklyCompleted > 0 ? 1 : 0)); ?> practice day<?php echo max((int)($dto->weeklyPracticeDays ?? 0), ($weeklyCompleted > 0 ? 1 : 0)) === 1 ? '' : 's'; ?> this week.
                                </p>

                                <?php if ($weeklySubjectTotalMins > 0 && !empty($weeklySubjectMix)): ?>
                                    <div class="cnm-subject-mix-list" aria-label="Weekly Subject Balance">
                                        <?php
                                        $subjColors = ['Physics' => '#38BDF8', 'Chemistry' => '#4ADE80', 'Biology' => '#F2B84B', 'Mathematics' => '#F2B84B'];
                                        foreach ($weeklySubjectMix as $smRow):
                                            $smName = (string) ($smRow['subject'] ?? '');
                                            $smMins = (int) ($smRow['minutes'] ?? 0);
                                            $smPct = max(0, min(100, (int) ($smRow['pct'] ?? 0)));
                                            $smColor = $subjColors[$smName] ?? '#F2B84B';
                                            $isThirdSlot = in_array($smName, ['Biology', 'Mathematics'], true);
                                        ?>
                                            <div class="cnm-subject-mix-row">
                                                <div class="cnm-subject-mix-meta">
                                                    <span><?php if ($isThirdSlot): ?><span id="cnmStudyRhythmThirdSubject"><?php echo esc_html($smName); ?></span><?php else: ?><?php echo esc_html($smName); ?><?php endif; ?></span>
                                                    <span><?php echo $smMins; ?>m (<?php echo $smPct; ?>%)</span>
                                                </div>
                                                <div class="cnm-subject-mix-track">
                                                    <div class="cnm-subject-mix-fill" style="width: <?php echo $smPct; ?>%; background: <?php echo esc_attr($smColor); ?>;"></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="cnm-rh-card-sub" style="margin-top: 10px; margin-bottom: 0; font-size: 12px; color: #8E9EB5;">
                                        Log a focus session to see subject balance (Physics · Chemistry · <span id="cnmStudyRhythmThirdSubject"><?php echo $isNeet ? 'Biology' : 'Mathematics'; ?></span>).
                                    </p>
                                <?php endif; ?>
                            </div>
                            <?php if (($overviewDoubtSummary['total_submitted_count'] ?? 0) > 0): ?>
                                <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--cnm-refocus-border, #2B3B52); display: flex; justify-content: space-between; align-items: center;">
                                    <span style="font-size: 13px; color: var(--cnm-refocus-text-secondary, #BBC7D8);">Academic Doubts</span>
                                    <span class="tag gold" style="font-size: 11px; padding: 2px 8px;"><?php echo (int)($overviewDoubtSummary['resolved_count'] ?? 0); ?> of <?php echo (int)($overviewDoubtSummary['total_submitted_count'] ?? 0); ?> Resolved</span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($dto->nextLiveSession)): 
                                $sess = $dto->nextLiveSession;
                                $monthShort = !empty($sess['presentation_month']) ? strtoupper($sess['presentation_month']) : strtoupper(date('M', strtotime($sess['start_time_utc'] ?? 'now')));
                                $dayNum = !empty($sess['presentation_day']) ? $sess['presentation_day'] : date('j', strtotime($sess['start_time_utc'] ?? 'now'));
                                $formattedTime = !empty($sess['presentation_formatted_time']) ? $sess['presentation_formatted_time'] : ($sess['formatted_session_time'] ?? date('l, g:i A', strtotime($sess['start_time_utc'] ?? 'now')));
                            ?>
                                <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--cnm-refocus-border, #2B3B52);">
                                    <div class="cnm-rh-card-eyebrow" style="margin-bottom: 6px;">Next Live Session</div>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <div style="background: rgba(7, 14, 27, 0.6); border: 1px solid var(--cnm-refocus-border, #2B3B52); border-radius: 8px; padding: 6px 10px; text-align: center; min-width: 44px;">
                                            <small style="display: block; font-size: 10px; color: var(--cnm-refocus-gold, #F2B84B); font-weight: 700;"><?php echo esc_html($monthShort); ?></small>
                                            <strong style="font-size: 16px; color: var(--cnm-refocus-text-primary, #F4F7FC);"><?php echo esc_html($dayNum); ?></strong>
                                        </div>
                                        <div style="flex: 1; min-width: 0;">
                                            <strong style="display: block; font-size: 13px; color: var(--cnm-refocus-text-primary, #F4F7FC); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?php echo esc_html($sess['title']); ?></strong>
                                            <small style="color: var(--cnm-refocus-text-secondary, #BBC7D8); font-size: 12px;"><?php echo esc_html($formattedTime); ?> &middot; <?php echo esc_html($sess['tutor_name'] ?? 'Faculty'); ?></small>
                                        </div>
                                    </div>
                                    <a class="btn text" href="/dashboard/live-sessions" style="margin-top: 8px; font-size: 12px; display: inline-flex; align-items: center; gap: 4px;">View session &rarr;</a>
                                </div>
                            <?php endif; ?>
                        </section>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. REVISION SCREEN (Mistake-Linked Recall Journey) -->
            <div class="cnm-content-page" id="page-revision">
                <?php
                $revItem = null;
                if (!empty($dto->dueReviewItems)) {
                    foreach ($dto->dueReviewItems as $di) {
                        if (empty($di['latest_recall_result'])) {
                            $revItem = $di;
                            break;
                        }
                    }
                    if (!$revItem) {
                        $revItem = $dto->dueReviewItems[0];
                    }
                }
                if (!$revItem && !empty($dto->recentReviewedItem)) {
                    $revItem = [
                        'item_uid'             => $dto->recentReviewedItem['item_uid'],
                        'concept_title'        => $dto->recentReviewedItem['concept_title'],
                        'subject'              => $dto->recentReviewedItem['subject'],
                        'recall_prompt'        => 'Static friction limits and applied forces.',
                        'short_note'           => 'Static friction adjusts to oppose slipping, up to its maximum μₛN.',
                        'latest_recall_result' => $dto->recentReviewedItem['recall_result'],
                        'next_review_date'     => $dto->recentReviewedItem['scheduled_next_date']
                    ];
                }
                $isAlreadyReviewed = $revItem && !empty($revItem['latest_recall_result']);
                ?>
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REFOCUS / REVISION · SPACED ACTIVE RECALL DECK</div>
                        <h1>Bring it back to mind.</h1>
                        <p>Retrieve before revealing. Rate your recall honestly to lock the optimal spaced interval.</p>
                    </div>
                    <div class="date">
                        <?php echo esc_html($dto->configuredDateFormatted); ?><br>
                        <span class="tag">Active Recall</span>
                    </div>
                </div>

                <!-- Wave 3: Tactile Active-Recall Deck HUD & Keyboard Shortcuts Strip -->
                <div class="cnm-revision-deck-hud" id="cnmRevisionDeckHud" role="region" aria-label="Tactile Active Recall Deck Controls">
                    <div class="cnm-rev-hud-left">
                        <span class="cnm-rev-hud-pill cnm-rev-hud-pill--due">
                            🧠 <strong><?php echo count($dto->dueReviewItems ?? []); ?></strong> Due in Recall Deck
                        </span>
                        <span class="cnm-rev-hud-pill">
                            ⏱ Schedule: <strong>1d &rarr; 3d &rarr; 7d &rarr; 14d &rarr; 30d</strong>
                        </span>
                    </div>
                    <div class="cnm-rev-hud-shortcuts" aria-label="Keyboard Recall Shortcuts">
                        <span class="cnm-rev-key-chip"><kbd>Space</kbd> Reveal</span>
                        <span class="cnm-rev-key-chip"><kbd>1</kbd> Recalled (+7d+)</span>
                        <span class="cnm-rev-key-chip"><kbd>2</kbd> Partly (+3d)</span>
                        <span class="cnm-rev-key-chip"><kbd>3</kbd> Needed Note (+1d)</span>
                    </div>
                </div>

                <?php if ($revItem): ?>
                    <script>
                        window.cnmInitialDueReviewItems = <?php echo json_encode(array_values($dto->dueReviewItems ?? [])); ?>;
                    </script>
                    <div class="grid cnm-revision-deck-grid">
                        <div class="card cnm-tactile-flashcard" id="revisionCard" data-item-uid="<?php echo esc_attr($revItem['item_uid']); ?>" data-due-date="<?php echo esc_attr($revItem['next_review_date']); ?>">
                            <?php
                            $revTagTodayIso = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
                            $revTagNextRaw = trim((string) ($revItem['next_review_date'] ?? ''));
                            $revTagPrefix = 'DUE TODAY';
                            if ($revTagNextRaw !== '' && strtotime($revTagNextRaw) !== false && substr($revTagNextRaw, 0, 10) < $revTagTodayIso) {
                                $revTagPrefix = 'DUE NOW (OVERDUE SINCE ' . strtoupper(wp_date('j M', strtotime($revTagNextRaw))) . ')';
                            }
                            ?>
                            <div class="cnm-flashcard-top-bar">
                                <span class="tag gold" id="revisionSubjectTag"><?php echo esc_html($revTagPrefix . ' · ' . strtoupper($revItem['subject'])); ?></span>
                                <span class="cnm-flashcard-mode-badge">⚡ Active Retrieval Prompt</span>
                            </div>
                            <h2 id="revisionConceptTitle" style="margin-top: 18px;"><?php echo esc_html($revItem['concept_title']); ?></h2>
                            <p id="revisionPrompt" class="cnm-flashcard-prompt" style="margin: 14px 0 22px; font-size: 15px; color: var(--text);">
                                Before looking at the explanation: <?php echo esc_html($revItem['recall_prompt']); ?>
                            </p>

                            <div id="revisionRevealContainer">
                                <?php if ($isAlreadyReviewed): ?>
                                    <div class="feedback">
                                        <?php
                                        $revTodayIso = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d');
                                        $rawRevNext = trim((string) ($revItem['next_review_date'] ?? ''));
                                        if ($rawRevNext !== '' && strtotime($rawRevNext) !== false) {
                                            $rawRevIso = substr($rawRevNext, 0, 10);
                                            if ($rawRevIso < $revTodayIso) {
                                                $readableNextDate = 'Due now (overdue since ' . wp_date('j M', strtotime($rawRevNext)) . ')';
                                            } else {
                                                $readableNextDate = wp_date('j F', strtotime($rawRevNext));
                                            }
                                        } else {
                                            $readableNextDate = 'in spaced interval';
                                        }
                                        ?>
                                        Review recorded as self-reported recall. Next review: <strong><?php echo esc_html($readableNextDate); ?></strong>.
                                    </div>
                                    <a class="btn primary" href="#today" style="margin-top: 14px;">Back to your day →</a>
                                <?php else: ?>
                                    <button type="button" class="btn primary cnm-reveal-card-btn" id="btnRevealExplanation" data-action="reveal">
                                        <span>Reveal explanation</span>
                                        <kbd class="cnm-recall-key-hint" aria-hidden="true">Space</kbd>
                                    </button>
                                    <div id="revealedExplanation" style="display: none; margin-top: 20px;">
                                        <div class="feedback" id="revisionShortNote">
                                            <?php echo esc_html($revItem['short_note'] ?: 'Static friction adjusts to oppose slipping, up to its maximum μₛN. If the force needed for equilibrium is smaller, friction is smaller too.'); ?>
                                        </div>
                                        <p class="mini" style="margin-top: 16px;">How did your recall go? This is your own assessment.</p>
                                        <div class="cnm-recall-actions">
                                            <button type="button" class="btn primary cnm-recall-rate-btn cnm-recall-rate-btn--strong" data-action="record-recall" data-result="recalled_independently" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>">
                                                <span class="cnm-recall-btn-label">I recalled it</span>
                                                <span class="cnm-recall-interval-pill">+7d+</span>
                                                <kbd class="cnm-recall-key-hint" aria-hidden="true">1</kbd>
                                            </button>
                                            <button type="button" class="btn cnm-recall-rate-btn cnm-recall-rate-btn--partial" data-action="record-recall" data-result="partly_recalled" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>">
                                                <span class="cnm-recall-btn-label">Partly recalled</span>
                                                <span class="cnm-recall-interval-pill">+3d</span>
                                                <kbd class="cnm-recall-key-hint" aria-hidden="true">2</kbd>
                                            </button>
                                            <button type="button" class="btn cnm-recall-rate-btn cnm-recall-rate-btn--again" data-action="record-recall" data-result="could_not_recall" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>">
                                                <span class="cnm-recall-btn-label">Needed the explanation</span>
                                                <span class="cnm-recall-interval-pill">+1d</span>
                                                <kbd class="cnm-recall-key-hint" aria-hidden="true">3</kbd>
                                            </button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="card">
                            <h3>Why this is here</h3>
                            <p class="mini">
                                Created from practice question review. Scheduled using transparent spaced repetition intervals [1, 3, 7, 14, 30] calendar days.
                            </p>
                            <?php if (!empty($revItem['chapter_link'])): ?>
                                <a class="btn text" href="<?php echo esc_url($revItem['chapter_link']); ?>" target="_blank" rel="noopener">See original lesson / question ↗</a>
                            <?php endif; ?>
                            <details style="margin-top: 20px;">
                                <summary>About this review</summary>
                                Recall ratings are self-reported. They guide review scheduling and are not a verified mastery score.
                            </details>
                        </div>
                    </div>

                    <!-- Remaining Review Queue List -->
                    <div class="card" id="remainingReviewQueueCard" style="margin-top: 24px;">
                        <div class="section-head" style="margin-bottom: 12px;">
                            <h3>Remaining Review Queue</h3>
                            <?php 
                            $remainingItems = array_values(array_filter($dto->dueReviewItems ?? [], fn($it) => $it['item_uid'] !== ($revItem['item_uid'] ?? '')));
                            ?>
                            <span class="tag gold" id="remainingQueueBadge"><?php echo count($remainingItems); ?> remaining</span>
                        </div>
                        <div id="remainingQueueItemsList">
                            <?php if (!empty($remainingItems)): ?>
                                <div style="display: flex; flex-direction: column; gap: 10px;" id="remainingQueueItemsInnerWrap">
                                    <?php foreach ($remainingItems as $rem): ?>
                                        <div class="task cnm-due-queue-item" data-item-uid="<?php echo esc_attr($rem['item_uid']); ?>" data-due-date="<?php echo esc_attr($rem['next_review_date']); ?>" style="padding: 12px 14px; background: var(--bg); border: 1px solid var(--line); border-radius: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                                            <div style="display: flex; gap: 10px; align-items: center; min-width: 0;">
                                                <span class="tag"><?php echo esc_html(strtoupper($rem['subject'])); ?></span>
                                                <div class="detail" style="min-width: 0;">
                                                    <strong><?php echo esc_html($rem['concept_title']); ?></strong>
                                                    <small style="display: block; color: var(--text-muted); font-size: 11px; margin-top: 2px;">
                                                        Due: <?php echo esc_html($rem['next_review_date']); ?> · <?php echo esc_html($rem['recall_prompt'] ?? 'Concept review'); ?>
                                                    </small>
                                                </div>
                                            </div>
                                            <button type="button" class="btn primary cnm-btn-load-review" data-action="load-review" data-uid="<?php echo esc_attr($rem['item_uid']); ?>" style="font-size: 12px; padding: 6px 12px; white-space: nowrap;">Review now →</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="mini" id="noRemainingQueueNotice" style="margin: 0; color: var(--muted);">No other review items due today. You are all caught up!</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card empty">
                        <div class="eyebrow">REVISION QUEUE</div>
                        <h2>No items due for review right now.</h2>
                        <p>When you complete practice sets or identify questions to revisit, they will appear here automatically.</p>
                        <a class="btn primary" href="#today">Back to Today →</a>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!$isParentObserver): ?>
                <!-- Interactive Dream Rank & College Customizer Popover/Modal (Hoisted outside #page-today for global profile access) -->
                <div class="cnm-target-customizer-popover" id="cnmDreamTargetModal" role="dialog" aria-modal="true" aria-labelledby="cnmDreamTargetModalTitle" aria-hidden="true" hidden>
                    <div class="cnm-target-customizer-box">
                        <div class="cnm-target-customizer-head">
                            <div>
                                <span class="cnm-rh-card-eyebrow" style="margin-bottom: 2px; color: #F2B84B;">PERSONALIZE YOUR NORTH STAR</span>
                                <h3 id="cnmDreamTargetModalTitle" style="margin: 0; font-size: 16px; font-weight: 800; color: #F4F7FC;">Dream College &amp; Target Rank Customizer</h3>
                            </div>
                            <button type="button" class="cnm-target-close-btn" id="cnmCloseDreamTargetModal" aria-label="Close Target Customizer">&times;</button>
                        </div>
                        <div class="cnm-target-presets-row" aria-label="Quick Dream Target Presets">
                            <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-exam="JEE ADVANCED" data-dream-year="2027" data-dream-college="IIT BOMBAY (CSE)" data-dream-air="60">IIT Bombay · CSE</button>
                            <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-exam="JEE ADVANCED" data-dream-year="2027" data-dream-college="IIT DELHI (MnC)" data-dream-air="300">IIT Delhi · MnC</button>
                            <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-exam="JEE ADVANCED" data-dream-year="2027" data-dream-college="IIT MADRAS (AI & DS)" data-dream-air="450">IIT Madras · AI</button>
                            <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-exam="NEET UG" data-dream-year="2027" data-dream-college="AIIMS NEW DELHI (MBBS)" data-dream-air="50">AIIMS Delhi · MBBS</button>
                            <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-exam="JEE MAIN" data-dream-year="2027" data-dream-college="NIT TRICHY (CSE)" data-dream-air="1200">NIT Trichy · CSE</button>
                        </div>
                        <form id="cnmDreamTargetForm" class="cnm-target-customizer-form">
                            <input type="hidden" id="cnmTargetYearInput" name="target_year" value="<?php echo (int) $targetExamYear; ?>">
                            <div class="cnm-target-field">
                                <label for="cnmTargetExamInput">Target Exam Track</label>
                                <select id="cnmTargetExamInput" name="exam_type">
                                    <option value="JEE ADVANCED" <?php selected($cleanExamType, 'JEE ADVANCED'); ?>>JEE ADVANCED <?php echo (int) $targetExamYear; ?></option>
                                    <option value="JEE MAIN" <?php selected($cleanExamType, 'JEE MAIN'); ?>>JEE MAIN <?php echo (int) $targetExamYear; ?></option>
                                    <option value="NEET UG" <?php selected($cleanExamType, 'NEET UG'); ?>>NEET UG <?php echo (int) $targetExamYear; ?></option>
                                </select>
                            </div>
                            <div class="cnm-target-field">
                                <label for="cnmDreamCollegeInput">Dream College &amp; Program</label>
                                <input type="text" id="cnmDreamCollegeInput" name="dream_college" maxlength="80" value="<?php echo esc_attr($dreamCollege); ?>" placeholder="e.g. IIT BOMBAY (CSE)" required>
                            </div>
                            <div class="cnm-target-field">
                                <label for="cnmTargetAirInput">Target All-India Rank (AIR)</label>
                                <input type="number" id="cnmTargetAirInput" name="target_air" min="1" max="50000" value="<?php echo (int) $targetAirGoal; ?>" required>
                            </div>
                            <div class="cnm-target-actions">
                                <button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmCancelDreamTargetBtn">Cancel</button>
                                <button type="submit" class="cnm-rh-btn cnm-rh-btn-primary" id="cnmSaveDreamTargetBtn">Save North Star &rarr;</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- 3. LEARN SCREEN (RECONNECT Hub) -->
            <div class="cnm-content-page" id="page-learn">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">RECONNECT</div>
                        <h1>Understand the idea.</h1>
                        <p>Pick up where you left off, or explore a chapter.</p>
                    </div>
                    <div class="date" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>">📐 Formula Library &nearr;</a>
                        <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>">🔁 Revisit Queue &nearr;</a>
                        <a class="btn primary" href="/dashboard/courses">Browse full catalogue →</a>
                    </div>
                </div>

                <div class="cnm-subpane-telemetry-strip" id="cnmLearnQuickStrip" role="region" aria-label="RECONNECT Concept Learning Telemetry">
                    <div class="cnm-subpane-stat-pill">
                        <span class="cnm-subpane-stat-kicker">ENROLLED COURSES</span>
                        <strong><?php echo count($dto->accessibleCourses ?? []); ?> Active Tracks</strong>
                    </div>
                    <div class="cnm-subpane-stat-pill">
                        <span class="cnm-subpane-stat-kicker">SYLLABUS PROGRESS</span>
                        <strong><?php echo count($dto->courseProgress ?? []); ?> Topics Logged</strong>
                    </div>
                    <div class="cnm-subpane-stat-pill">
                        <span class="cnm-subpane-stat-kicker">NEXT LESSON</span>
                        <strong><?php echo !empty($dto->savedLessonProgress['lesson_title']) ? esc_html($dto->savedLessonProgress['lesson_title']) : 'Ready to Launch'; ?></strong>
                    </div>
                </div>

                <?php if (!empty($dto->savedLessonProgress)): 
                    $slp = $dto->savedLessonProgress;
                    $lPct = min(100, max(0, (float)($slp['progress_percent'] ?? 0)));
                ?>
                    <section class="card hero" style="margin-bottom: 24px;">
                        <div class="eyebrow">CONTINUE LEARNING</div>
                        <h2><?php echo esc_html($slp['lesson_title'] ?? 'Resume Lesson'); ?></h2>
                        <p><?php echo esc_html($slp['course_title'] ?? 'Course'); ?> · Lesson <?php echo (int)($slp['lesson_index'] ?? 1); ?> of <?php echo (int)($slp['total_lessons'] ?? 1); ?> · <?php echo round($lPct); ?>% completed</p>
                        <div class="bar" style="max-width: 400px; margin: 12px 0;"><i style="width: <?php echo esc_attr($lPct); ?>%"></i></div>
                        <div class="cnm-next-step-why-grid" aria-label="Why continue this lesson">
                            <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                <span class="cnm-next-step-why-kicker">Logical Why</span>
                                <p class="cnm-next-step-why-text">Already <?php echo (int) round($lPct); ?>% through this concept — finishing locks in understanding before practice.</p>
                            </div>
                            <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                <span class="cnm-next-step-why-kicker">Emotional Why</span>
                                <p class="cnm-next-step-why-text">Pick up right where you paused — one calm visual explanation at your own pace.</p>
                            </div>
                        </div>
                        <a class="btn primary" href="/dashboard/courses/lesson/<?php echo (int)$slp['lesson_id']; ?>">Resume lesson →</a>
                    </section>
                <?php elseif (!empty($dto->startingLesson)): 
                    $stl = $dto->startingLesson;
                ?>
                    <section class="card hero" style="margin-bottom: 24px;">
                        <div class="eyebrow">START LEARNING</div>
                        <h2><?php echo esc_html($stl['lesson_title'] ?? 'First Lesson'); ?></h2>
                        <p><?php echo esc_html($stl['course_title'] ?? 'Course'); ?> · Lesson <?php echo (int)($stl['lesson_index'] ?? 1); ?> of <?php echo (int)($stl['total_lessons'] ?? 1); ?></p>
                        <p class="mini" style="margin: 8px 0 12px 0;">Begin your curriculum with your first entitled lesson.</p>
                        <div class="cnm-next-step-why-grid" aria-label="Why start this lesson">
                            <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                <span class="cnm-next-step-why-kicker">Logical Why</span>
                                <p class="cnm-next-step-why-text">Builds foundational conceptual clarity before moving into timed problem sets.</p>
                            </div>
                            <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                <span class="cnm-next-step-why-kicker">Emotional Why</span>
                                <p class="cnm-next-step-why-text">One short introductory lesson — zero test pressure while you get into rhythm.</p>
                            </div>
                        </div>
                        <a class="btn primary" href="/dashboard/courses/lesson/<?php echo (int)$stl['lesson_id']; ?>">Start lesson →</a>
                    </section>
                <?php endif; ?>

                <div class="title-row" style="margin-top: 16px; margin-bottom: 12px;">
                    <div>
                        <h2 style="font-size: 16px; font-weight: 700; margin: 0;">Enrolled Courses</h2>
                        <p class="mini" style="margin: 2px 0 0 0;">Browse modules and explore course outlines.</p>
                    </div>
                </div>

                <div class="courses">
                    <?php if (!empty($dto->accessibleCourses)): ?>
                        <?php 
                        $titleCounts = array_count_values(array_map(fn($c) => trim(is_array($c) ? ($c['title'] ?? '') : ($c->title ?? '')), $dto->accessibleCourses));
                        foreach (array_slice($dto->accessibleCourses, 0, 6) as $crs): 
                            $crsId = is_array($crs) ? (int)($crs['id'] ?? 0) : (int)($crs->id ?? 0);
                            $rawTitle = trim(is_array($crs) ? ($crs['title'] ?? 'Course') : ($crs->title ?? 'Course'));
                            $hasCollision = ($titleCounts[$rawTitle] ?? 0) > 1;
                            $crsTitle = $hasCollision ? "{$rawTitle} (#{$crsId})" : $rawTitle;
                            $prodCode = is_array($crs) ? ($crs['product_code'] ?? 'RECONNECT') : ($crs->product_code ?? 'RECONNECT');
                            $prodName = strtoupper($prodCode);
                            $subjName = is_array($crs) ? ($crs['subject_name'] ?? null) : ($crs->subject_name ?? null);
                            $subj = !empty($subjName) ? $subjName : $prodName;
                            $clsLvl = is_array($crs) ? ($crs['class_level'] ?? null) : ($crs->class_level ?? null);
                            $subText = !empty($clsLvl) ? "{$subj} · Class {$clsLvl}" : $subj;
                            $slug = is_array($crs) ? ($crs['slug'] ?? '') : ($crs->slug ?? '');
                            if ($hasCollision && !empty($slug)) {
                                $subText .= " · " . esc_html($slug);
                            }
                            $rawProg = is_array($crs) ? ($crs['progress_percent'] ?? 0) : ($crs->progress_percent ?? 0);
                            $prog = isset($rawProg) ? min(100, max(0, (float)$rawProg)) : 0;
                            $initials = mb_substr($rawTitle, 0, 3);
                        ?>
                            <article class="card course">
                                <div class="course-art"><?php echo esc_html($initials); ?></div>
                                <small><?php echo esc_html($subText); ?></small>
                                <h3><?php echo esc_html($crsTitle); ?></h3>
                                <p class="mini"><?php echo $prog > 0 ? esc_html(round($prog) . '% completed') : 'Ready when you are'; ?></p>
                                <div class="bar"><i style="width: <?php echo esc_attr($prog); ?>%"></i></div>
                                <a class="btn <?php echo $prog > 0 ? 'primary' : ''; ?>" href="/dashboard/courses/<?php echo esc_attr($crsId); ?>">
                                    <?php echo $prog > 0 ? 'Continue course →' : 'Explore outline →'; ?>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="card empty" style="grid-column: 1 / -1; padding: 32px; text-align: center;">
                            <div class="eyebrow" style="margin-bottom: 8px;">COURSE CATALOGUE</div>
                            <h3>No courses are currently assigned or published for your enrolled programs.</h3>
                            <p class="mini" style="max-width: 500px; margin: 8px auto 20px auto;">When courses are published in RECONNECT, they will appear here with your real lesson progress.</p>
                            <a class="btn primary" href="/dashboard/courses">Browse full catalogue →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4. PRACTICE & TESTS SCREEN (REINFORCE Hub) -->
            <div class="cnm-content-page" id="page-practice">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REINFORCE</div>
                        <h1>Practise. Notice. Improve.</h1>
                        <p>Your results are useful when they lead to a better next attempt.</p>
                    </div>
                    <div class="date" style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
                        <a class="btn" id="cnmBtnPracticeHistoryTop" href="#test-history" data-target="test-history">📊 Test History</a>
                        <a class="btn primary" id="cnmBtnPracticeAddTest" href="#add-test" data-target="add-test">+ Log test result</a>
                    </div>
                </div>

                <div class="tabs">
                    <button type="button" class="active" onclick="window.cnmNavigateTo('practice')">Overview</button>
                    <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" style="color: var(--teal, #14B8A6); font-weight: 600;">REINFORCE Practice Hub &nearr;</a>
                    <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" style="color: var(--teal, #14B8A6); font-weight: 600;">Topic Map &nearr;</a>
                    <button type="button" id="cnmBtnPracticeTestAnalysis" data-target="test-history" onclick="window.cnmNavigateTo('test-analysis')">Test Analysis</button>
                    <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" style="color: #FB7185; font-weight: 600;">4-Quadrant Analytics &nearr;</a>
                    <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" style="color: var(--primary-gold, #F2B84B); font-weight: 600;">RISE Rehearsals &nearr;</a>
                    <a class="btn text" id="cnmBtnPracticeTestHistory" href="#test-history" data-target="test-history" style="margin-left: auto;">Test History ↗</a>
                </div>

                <div class="grid">
                    <section class="card hero">
                        <div class="eyebrow">REINFORCE · DELIBERATE PRACTICE</div>
                        <h2>Independent problem solving &amp; mastery.</h2>
                        <p><?php echo (int)$dto->testsCount; ?> tests recorded · Animated walkthroughs, graded practice sets, and mistake reassessments.</p>
                        <div class="cnm-next-step-why-grid" aria-label="Why deliberate practice is next">
                            <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                                <span class="cnm-next-step-why-kicker">Logical Why</span>
                                <p class="cnm-next-step-why-text">Active recall and independent problem solving convert passive notes into exam-day speed and accuracy.</p>
                            </div>
                            <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                                <span class="cnm-next-step-why-kicker">Emotional Why</span>
                                <p class="cnm-next-step-why-text">Short, low-pressure sets — every mistake simply reveals your next clear fix without penalty.</p>
                            </div>
                        </div>
                        <div style="display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">Open REINFORCE Practice →</a>
                            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>">Explore Topic Map ↗</a>
                            <a class="btn" href="#add-test" data-target="add-test">+ Log Offline Test</a>
                        </div>
                        <div class="orbit"></div>
                    </section>
                    <section class="card">
                        <div class="eyebrow">QUESTION LAB &amp; PRACTICE SETS</div>
                        <h2 style="margin-top: 14px;">Curated Problem Sets</h2>
                        <p class="mini">Targeted practice across Physics, Chemistry, and <?php echo $isNeet ? 'Biology' : 'Mathematics'; ?> with step-by-step method walkthroughs.</p>
                        <div style="display: flex; gap: 8px; margin-top: 14px; flex-wrap: wrap;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">Start Practice Set →</a>
                            <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>">Speed Drills ↗</a>
                        </div>
                    </section>
                    <section class="card">
                        <div class="eyebrow">RISE · EXAM REHEARSALS</div>
                        <h2 style="margin-top: 14px;">Timed Testing &amp; Execution</h2>
                        <p class="mini">Full-length timed exam rehearsals, tactical execution plans, and error classification autopsies.</p>
                        <div style="display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>">Enter RISE Hub →</a>
                            <a class="btn text" href="#test-history" data-target="test-history">View Score History →</a>
                        </div>
                    </section>
                </div>
            </div>

            <!-- 5. PLAN & REVISE SCREEN (Connected REFOCUS Planning Journey) -->
            <div class="cnm-content-page" id="page-plan">
                <?php echo cnm_view('dashboard/refocus/connected-plan', ['dto' => $dto]); ?>
            </div>

            <!-- 6. PROGRESS SCREEN -->
            <div class="cnm-content-page" id="page-progress">
                <?php
                $totalFocusMins84d = 0;
                foreach ($heatmap84d as $hmItem) {
                    $totalFocusMins84d += (int) ($hmItem['focus_minutes'] ?? 0);
                }
                if ($totalFocusMins84d <= 0 && (int) ($dto->activeStudyDays ?? 0) > 0) {
                    $totalFocusMins84d = (int) $dto->activeStudyDays * 45;
                }
                $flexFirstName = explode(' ', trim((string) ($dto->userName ?? 'Operator')))[0] ?: 'Operator';
                ?>
                <div class="title-row" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px;">
                    <div>
                        <div class="eyebrow">YOUR LEARNING, IN CONTEXT</div>
                        <h1>Progress you can understand.</h1>
                        <p>A weekly view of what happened—and where to go next.</p>
                    </div>
                    <button type="button"
                            class="cnm-rh-btn cnm-rh-btn-primary cnm-share-flex-trigger"
                            id="cnmShareFlexCardBtn"
                            aria-haspopup="dialog"
                            aria-controls="cnmFlexCardModal"
                            data-student-name="<?php echo esc_attr($flexFirstName); ?>"
                            data-target-exam="<?php echo esc_attr($targetExamLabel); ?>"
                            data-dream-college="<?php echo esc_attr($dreamCollege); ?>"
                            data-target-air="<?php echo (int) $targetAirGoal; ?>"
                            data-streak="<?php echo (int) $streakDays; ?>"
                            data-level="<?php echo (int) $currentLevel; ?>"
                            data-xp="<?php echo (int) $totalXpVal; ?>"
                            data-focus-mins="<?php echo (int) $totalFocusMins84d; ?>"
                            data-active-days="<?php echo (int) ($dto->activeStudyDays ?? 0); ?>"
                            data-consistency="<?php echo (int) $consistencyIndex; ?>">
                        📸 Export Study Flex Card
                    </button>
                </div>

                <!-- Wave 3: Shareable Gen-Z Operator Study Flex Card Modal (1080x1350 HTML5 Canvas) -->
                <div class="cnm-flex-card-modal" id="cnmFlexCardModal" role="dialog" aria-modal="true" aria-labelledby="cnmFlexCardModalTitle" aria-hidden="true" hidden>
                    <div class="cnm-flex-card-dialog">
                        <div class="cnm-flex-card-head">
                            <div>
                                <span class="cnm-rh-card-eyebrow" style="color: #F2B84B; margin-bottom: 2px;">SHAREABLE OPERATOR TELEMETRY · ZERO PRIVATE NOTES</span>
                                <h3 id="cnmFlexCardModalTitle" style="margin: 0; font-size: 17px; font-weight: 800; color: #F4F7FC;">Operator Study Flex Card (1080&times;1350 Story PNG)</h3>
                            </div>
                            <button type="button" class="cnm-target-close-btn" id="cnmCloseFlexCardModal" aria-label="Close Study Flex Card Modal">&times;</button>
                        </div>
                        <div class="cnm-flex-canvas-stage">
                            <canvas id="cnmFlexCanvas" width="1080" height="1350" class="cnm-flex-canvas" aria-label="Operator Study Flex Card Preview"></canvas>
                        </div>
                        <div class="cnm-flex-card-footer">
                            <span class="cnm-flex-copy-status" id="cnmFlexCopyStatus" role="status" aria-live="polite">Ready to export crisp 1080&times;1350 PNG or copy telemetry summary.</span>
                            <div class="cnm-flex-card-actions">
                                <button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmCopyFlexSummaryBtn">📋 Copy Summary</button>
                                <button type="button" class="cnm-rh-btn cnm-rh-btn-primary" id="cnmDownloadFlexPngBtn">⬇ Download PNG</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tabs">
                    <button type="button" class="active" onclick="window.cnmNavigateTo('progress')">Overview</button>
                    <button type="button" onclick="window.cnmNavigateTo('journey')">Learning Ledger</button>
                    <button type="button" onclick="window.cnmNavigateTo('progress-radar')">Progress Radar</button>
                    <button type="button" onclick="window.cnmNavigateTo('weakness-radar')">Weakness Radar</button>
                    <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" style="color: var(--primary-gold, #F2B84B); font-weight: 600;">RISE Analytics &nearr;</a>
                    <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>" style="color: var(--teal, #14B8A6); font-weight: 600;">Victory Vault &amp; Wins &nearr;</a>
                </div>

                <div class="stats">
                    <div class="card">
                        <div class="mini">Active study days</div>
                        <div class="metric"><?php echo (int)$dto->activeStudyDays; ?></div>
                        <div class="mini">Recorded study activity</div>
                    </div>
                    <div class="card">
                        <div class="mini">Tests completed</div>
                        <div class="metric"><?php echo (int)$dto->testsCount; ?></div>
                        <div class="mini">Verified attempts</div>
                    </div>
                    <div class="card">
                        <div class="mini">Revision items</div>
                        <div class="metric"><?php echo count($dto->dueReviewItems); ?></div>
                        <div class="mini">Due in review queue</div>
                    </div>
                </div>

                <!-- ============================================================= -->
                <!-- 5-DIMENSION STUDENT READINESS & GROWTH ENGINE                 -->
                <!-- ============================================================= -->
                <div class="cnm-readiness-radar-section" style="margin-top: 28px;">
                    <div class="cnm-readiness-header" style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 14px; flex-wrap: wrap; gap: 12px;">
                        <div>
                            <span class="eyebrow" style="color: var(--primary-gold, #F2B84B); font-weight: 700;">HOLISTIC STUDENT READINESS RADAR</span>
                            <h2 style="font-size: 20px; font-weight: 800; color: #F4F7FC; margin: 4px 0 0 0;">Five Dimensions of Exam Mastery</h2>
                            <p style="font-size: 13.5px; color: #8E9EB5; margin: 4px 0 0 0;">Continuous diagnostic telemetry across concepts, practice, planning, mindset, and exam pacing.</p>
                        </div>
                        <div class="cnm-readiness-badge-pill" style="display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; background: rgba(242, 184, 75, 0.1); border: 1px solid rgba(242, 184, 75, 0.3); border-radius: 20px;">
                            <span style="width: 8px; height: 8px; border-radius: 50%; background: #F2B84B; box-shadow: 0 0 8px #F2B84B;"></span>
                            <span style="font-size: 12px; font-weight: 700; color: #F2B84B; text-transform: uppercase; letter-spacing: 0.05em;">Telemetry Active</span>
                        </div>
                    </div>

                    <div class="cnm-next-step-why-grid" aria-label="Why review your readiness dimensions" style="margin-bottom: 18px;">
                        <div class="cnm-next-step-why-item cnm-next-step-why-item--logical">
                            <span class="cnm-next-step-why-kicker">Logical Why</span>
                            <p class="cnm-next-step-why-text">Pinpointing your lowest-scoring dimension directs your next 30 minutes to the highest mark-recovery leverage.</p>
                        </div>
                        <div class="cnm-next-step-why-item cnm-next-step-why-item--emotional">
                            <span class="cnm-next-step-why-kicker">Emotional Why</span>
                            <p class="cnm-next-step-why-text">Progress is measured honestly against your own baseline — steady weekly habits beat cramming every time.</p>
                        </div>
                    </div>

                    <div class="cnm-readiness-radar" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
                        <!-- Dimension 1: RECONNECT -->
                        <div class="cnm-dimension-card" style="background: #111A2B; border: 1px solid #23354E; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.2s ease;">
                            <div>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span class="cnm-dimension-pill" style="display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; background: rgba(59, 130, 246, 0.15); color: #60A5FA; border: 1px solid rgba(59, 130, 246, 0.3);">
                                        01 · RECONNECT
                                    </span>
                                    <span style="font-size: 12px; color: #8E9EB5; font-weight: 600;">Syllabus Mastery</span>
                                </div>
                                <h3 style="font-size: 16px; font-weight: 700; color: #F4F7FC; margin: 0 0 6px 0;">Concepts &amp; Chapter Core</h3>
                                <p style="font-size: 13px; color: #8E9EB5; line-height: 1.45; margin: 0 0 14px 0;">
                                    High-retention concept lectures, anchored moment notes, and active recall checkpoints.
                                </p>
                                <div class="cnm-dimension-meter" style="margin-bottom: 12px;">
                                    <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 5px;">
                                        <span style="color: #BBC7D8;">Active Course Syllabus</span>
                                        <strong style="color: #60A5FA;"><?php echo count($dto->courseProgress ?? []); ?> Topics Covered</strong>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: rgba(255, 255, 255, 0.08); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo min(100, max(20, count($dto->courseProgress ?? []) * 20)); ?>%; height: 100%; background: #3B82F6; border-radius: 3px;"></div>
                                    </div>
                                </div>
                            </div>
                            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255, 255, 255, 0.06);">
                                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn text" style="color: #60A5FA; font-size: 12.5px; font-weight: 600; padding: 0; text-decoration: none;">
                                    Resume Chapter Lesson &rarr;
                                </a>
                            </div>
                        </div>

                        <!-- Dimension 2: REINFORCE -->
                        <div class="cnm-dimension-card" style="background: #111A2B; border: 1px solid #23354E; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.2s ease;">
                            <div>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span class="cnm-dimension-pill" style="display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; background: rgba(16, 185, 129, 0.15); color: #34D399; border: 1px solid rgba(16, 185, 129, 0.3);">
                                        02 · REINFORCE
                                    </span>
                                    <span style="font-size: 12px; color: #8E9EB5; font-weight: 600;">Problem Dexterity</span>
                                </div>
                                <h3 style="font-size: 16px; font-weight: 700; color: #F4F7FC; margin: 0 0 6px 0;">Problem Solving &amp; Drills</h3>
                                <p style="font-size: 13px; color: #8E9EB5; line-height: 1.45; margin: 0 0 14px 0;">
                                    Adaptive difficulty ladders, calculation discipline, and spaced topic reassessments.
                                </p>
                                <div class="cnm-dimension-meter" style="margin-bottom: 12px;">
                                    <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 5px;">
                                        <span style="color: #BBC7D8;">Verified Problem Attempts</span>
                                        <strong style="color: #34D399;"><?php echo (int)$dto->testsCount; ?> Drills Verified</strong>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: rgba(255, 255, 255, 0.08); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo min(100, max(25, (int)$dto->testsCount * 15)); ?>%; height: 100%; background: #10B981; border-radius: 3px;"></div>
                                    </div>
                                </div>
                            </div>
                            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255, 255, 255, 0.06);">
                                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" class="btn text" style="color: #34D399; font-size: 12.5px; font-weight: 600; padding: 0; text-decoration: none;">
                                    Explore Problem Topic Map &rarr;
                                </a>
                            </div>
                        </div>

                        <!-- Dimension 3: REFOCUS -->
                        <div class="cnm-dimension-card" style="background: #111A2B; border: 1px solid #23354E; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.2s ease;">
                            <div>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span class="cnm-dimension-pill" style="display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; background: rgba(242, 184, 75, 0.15); color: #F2B84B; border: 1px solid rgba(242, 184, 75, 0.3);">
                                        03 · REFOCUS
                                    </span>
                                    <span style="font-size: 12px; color: #8E9EB5; font-weight: 600;">Execution Rhythm</span>
                                </div>
                                <h3 style="font-size: 16px; font-weight: 700; color: #F4F7FC; margin: 0 0 6px 0;">Strategy &amp; Focus Blocks</h3>
                                <p style="font-size: 13px; color: #8E9EB5; line-height: 1.45; margin: 0 0 14px 0;">
                                    Prioritized daily missions, weekly capacity tracking, and distraction-free deep work.
                                </p>
                                <div class="cnm-dimension-meter" style="margin-bottom: 12px;">
                                    <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 5px;">
                                        <span style="color: #BBC7D8;">Weekly Plan Execution</span>
                                        <strong style="color: #F2B84B;"><?php echo (int)$weeklyPercent; ?>% Completed</strong>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: rgba(255, 255, 255, 0.08); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo max(15, (int)$weeklyPercent); ?>%; height: 100%; background: #F2B84B; border-radius: 3px;"></div>
                                    </div>
                                </div>
                            </div>
                            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255, 255, 255, 0.06);">
                                <a href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>" class="btn text" style="color: #F2B84B; font-size: 12.5px; font-weight: 600; padding: 0; text-decoration: none;">
                                    Open Daily Focus Strategy &rarr;
                                </a>
                            </div>
                        </div>

                        <!-- Dimension 4: REWIRE -->
                        <div class="cnm-dimension-card" style="background: #111A2B; border: 1px solid #23354E; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.2s ease;">
                            <div>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span class="cnm-dimension-pill" style="display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; background: rgba(139, 92, 246, 0.15); color: #A78BFA; border: 1px solid rgba(139, 92, 246, 0.3);">
                                        04 · REWIRE
                                    </span>
                                    <span style="font-size: 12px; color: #8E9EB5; font-weight: 600;">Mindset Stamina</span>
                                </div>
                                <h3 style="font-size: 16px; font-weight: 700; color: #F4F7FC; margin: 0 0 6px 0;">Habit Floor &amp; Resilience</h3>
                                <p style="font-size: 13px; color: #8E9EB5; line-height: 1.45; margin: 0 0 14px 0;">
                                    Minimum Viable Day (MVD) baseline floor, friction contract bug audits, and somatic resets.
                                </p>
                                <div class="cnm-dimension-meter" style="margin-bottom: 12px;">
                                    <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 5px;">
                                        <span style="color: #BBC7D8;">Consistency Habit Floor</span>
                                        <strong style="color: #A78BFA;"><?php echo (int)($dto->streakCount ?? 0); ?> Days Active Streak</strong>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: rgba(255, 255, 255, 0.08); border-radius: 3px; overflow: hidden;">
                                        <div style="width: <?php echo min(100, max(20, (int)($dto->streakCount ?? 0) * 14)); ?>%; height: 100%; background: #8B5CF6; border-radius: 3px;"></div>
                                    </div>
                                </div>
                            </div>
                            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255, 255, 255, 0.06);">
                                <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="btn text" style="color: #A78BFA; font-size: 12.5px; font-weight: 600; padding: 0; text-decoration: none;">
                                    Manage Mindset Baseline &rarr;
                                </a>
                            </div>
                        </div>

                        <!-- Dimension 5: RISE -->
                        <div class="cnm-dimension-card" style="background: #111A2B; border: 1px solid #23354E; border-radius: 12px; padding: 20px; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.2s ease;">
                            <div>
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px;">
                                    <span class="cnm-dimension-pill" style="display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; background: rgba(236, 72, 153, 0.15); color: #F472B6; border: 1px solid rgba(236, 72, 153, 0.3);">
                                        05 · RISE
                                    </span>
                                    <span style="font-size: 12px; color: #8E9EB5; font-weight: 600;">Exam Temperament</span>
                                </div>
                                <h3 style="font-size: 16px; font-weight: 700; color: #F4F7FC; margin: 0 0 6px 0;">Timed Rehearsal &amp; Pacing</h3>
                                <p style="font-size: 13px; color: #8E9EB5; line-height: 1.45; margin: 0 0 14px 0;">
                                    Server-timed sectional and mock rehearsals, strict 90s skip thresholds, and error autopsies.
                                </p>
                                <div class="cnm-dimension-meter" style="margin-bottom: 12px;">
                                    <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 5px;">
                                        <span style="color: #BBC7D8;">Exam Readiness Evidence</span>
                                        <strong style="color: #F472B6;"><?php echo (int)($dto->readinessScore ?? 80); ?>% Benchmark</strong>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: rgba(255, 255, 255, 0.08); border-radius: 3px; overflow: hidden;">
                                        <div style="width: 80%; height: 100%; background: #EC4899; border-radius: 3px;"></div>
                                    </div>
                                </div>
                            </div>
                            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid rgba(255, 255, 255, 0.06);">
                                <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="btn text" style="color: #F472B6; font-size: 12.5px; font-weight: 600; padding: 0; text-decoration: none;">
                                    Review Tactical Exam Plan &rarr;
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ============================================================= -->
                <!-- 84-DAY NEON CONSISTENCY HEATMAP & ERROR DNA RADAR             -->
                <!-- ============================================================= -->
                <div class="cnm-progressive-drawer" id="cnmProgressHeatmapDrawer" data-drawer-id="progress-heatmap-radar" style="margin-top: 24px;">
                    <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmProgressHeatmapDrawerBody">
                        <span class="cnm-progressive-drawer__label">Explore 84-Day Consistency Heatmap &amp; Error DNA Radar</span>
                        <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
                    </button>
                    <div class="cnm-progressive-drawer__body" id="cnmProgressHeatmapDrawerBody">
                <div class="cnm-heatmap-radar-grid" id="cnmProgressHeatmapSection" style="margin-top: 8px;">
                    <!-- Left Panel: 84-Day Neon Consistency Heatmap -->
                    <section class="cnm-rh-card cnm-heatmap-card">
                        <div class="cnm-heatmap-card-head">
                            <div>
                                <div class="cnm-rh-card-eyebrow" style="color: #4ADE80; margin-bottom: 4px;">LONGITUDINAL MOMENTUM TELEMETRY</div>
                                <h2 class="cnm-rh-card-title-sm" style="margin: 0;">84-Day Neon Consistency Heatmap</h2>
                                <p class="cnm-rh-card-sub" style="margin: 4px 0 0; font-size: 12.5px;">Daily focus minutes, problem attempts, and completed strategic missions across 12 weeks.</p>
                            </div>
                            <div class="cnm-heatmap-legend" aria-label="Intensity Legend">
                                <span>Less</span>
                                <span class="cnm-heatmap-cell cnm-heatmap-cell--lvl-0" aria-hidden="true"></span>
                                <span class="cnm-heatmap-cell cnm-heatmap-cell--lvl-1" aria-hidden="true"></span>
                                <span class="cnm-heatmap-cell cnm-heatmap-cell--lvl-2" aria-hidden="true"></span>
                                <span class="cnm-heatmap-cell cnm-heatmap-cell--lvl-3" aria-hidden="true"></span>
                                <span class="cnm-heatmap-cell cnm-heatmap-cell--lvl-4" aria-hidden="true"></span>
                                <span>More</span>
                            </div>
                        </div>

                        <div class="cnm-heatmap-84-grid" id="cnmHeatmap84Grid" role="group" aria-label="84-Day Study Activity Heatmap">
                            <?php foreach ($heatmap84d as $hmDay):
                                $hmDate = (string) ($hmDay['date'] ?? '');
                                $hmFocus = (int) ($hmDay['focus_minutes'] ?? 0);
                                $hmProbs = (int) ($hmDay['problems_solved'] ?? 0);
                                $hmTasks = (int) ($hmDay['tasks_completed'] ?? 0);
                                $hmLevel = max(0, min(4, (int) ($hmDay['intensity_level'] ?? 0)));
                                $hmTip = sprintf('%s · %dm Focus · %d Problems · %d Tasks', $hmDate, $hmFocus, $hmProbs, $hmTasks);
                            ?>
                                <button type="button"
                                        class="cnm-heatmap-cell cnm-heatmap-cell--lvl-<?php echo $hmLevel; ?>"
                                        data-date="<?php echo esc_attr($hmDate); ?>"
                                        data-focus-mins="<?php echo $hmFocus; ?>"
                                        data-problems="<?php echo $hmProbs; ?>"
                                        data-tasks="<?php echo $hmTasks; ?>"
                                        data-intensity="<?php echo $hmLevel; ?>"
                                        title="<?php echo esc_attr($hmTip); ?>"
                                        aria-label="<?php echo esc_attr($hmTip); ?>"></button>
                            <?php endforeach; ?>
                        </div>

                        <div class="cnm-heatmap-readout-bar" id="cnmHeatmapTooltipReadout" role="status" aria-live="polite">
                            Hover or tap any day cell above to inspect daily focus minutes, solved problems, and completed tasks.
                        </div>
                    </section>

                    <!-- Right Panel: Error DNA Breakdown Radar -->
                    <section class="cnm-rh-card cnm-error-dna-card" id="cnmErrorDnaRadar">
                        <?php
                        $dnaSafeDenom = max(1, $dnaTotalCount);
                        $pctConcept = $dnaTotalCount > 0 ? round(($dnaConceptGap / $dnaSafeDenom) * 100) : 25;
                        $pctFormula = $dnaTotalCount > 0 ? round(($dnaFormulaSlip / $dnaSafeDenom) * 100) : 25;
                        $pctCalc    = $dnaTotalCount > 0 ? round(($dnaCalcTrap / $dnaSafeDenom) * 100) : 25;
                        $pctPanic   = $dnaTotalCount > 0 ? round(($dnaTimePanic / $dnaSafeDenom) * 100) : 25;
                        ?>
                        <div>
                            <div class="cnm-rh-card-eyebrow" style="color: #F2B84B; margin-bottom: 4px;">ROOT-CAUSE DIAGNOSTIC</div>
                            <h2 class="cnm-rh-card-title-sm" style="margin: 0;">Error DNA Breakdown Radar</h2>
                            <p class="cnm-rh-card-sub" style="margin: 4px 0 14px; font-size: 12.5px;">
                                <?php echo $dnaTotalCount > 0 ? ('Aggregated from ' . (int) $dnaTotalCount . ' tagged mistakes & mock autopsies.') : 'Tag mistakes in REINFORCE or Mock Autopsy to populate your personal Error DNA.'; ?>
                            </p>

                            <div class="cnm-dna-bars-stack">
                                <!-- Concept Gap -->
                                <div class="cnm-dna-bar-row">
                                    <div class="cnm-dna-bar-meta">
                                        <span>🧠 Concept Gap</span>
                                        <strong><?php echo (int) $dnaConceptGap; ?> tags (<?php echo (int) $pctConcept; ?>%)</strong>
                                    </div>
                                    <div class="cnm-dna-bar-track">
                                        <div class="cnm-dna-bar-fill cnm-dna-bar-fill--concept" style="width: <?php echo max(8, (int) $pctConcept); ?>%;"></div>
                                    </div>
                                </div>

                                <!-- Formula Slip -->
                                <div class="cnm-dna-bar-row">
                                    <div class="cnm-dna-bar-meta">
                                        <span>📐 Formula Slip</span>
                                        <strong><?php echo (int) $dnaFormulaSlip; ?> tags (<?php echo (int) $pctFormula; ?>%)</strong>
                                    </div>
                                    <div class="cnm-dna-bar-track">
                                        <div class="cnm-dna-bar-fill cnm-dna-bar-fill--formula" style="width: <?php echo max(8, (int) $pctFormula); ?>%;"></div>
                                    </div>
                                </div>

                                <!-- Calc Trap -->
                                <div class="cnm-dna-bar-row">
                                    <div class="cnm-dna-bar-meta">
                                        <span>🔢 Calculation Trap</span>
                                        <strong><?php echo (int) $dnaCalcTrap; ?> tags (<?php echo (int) $pctCalc; ?>%)</strong>
                                    </div>
                                    <div class="cnm-dna-bar-track">
                                        <div class="cnm-dna-bar-fill cnm-dna-bar-fill--calc" style="width: <?php echo max(8, (int) $pctCalc); ?>%;"></div>
                                    </div>
                                </div>

                                <!-- Time Panic -->
                                <div class="cnm-dna-bar-row">
                                    <div class="cnm-dna-bar-meta">
                                        <span>⏱️ Time Panic</span>
                                        <strong><?php echo (int) $dnaTimePanic; ?> tags (<?php echo (int) $pctPanic; ?>%)</strong>
                                    </div>
                                    <div class="cnm-dna-bar-track">
                                        <div class="cnm-dna-bar-fill cnm-dna-bar-fill--panic" style="width: <?php echo max(8, (int) $pctPanic); ?>%;"></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="cnm-dna-actions-row">
                            <a href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>" class="cnm-rh-btn cnm-rh-btn-secondary" style="font-size: 12.5px; padding: 8px 14px;">Formula Library &rarr;</a>
                            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rh-btn cnm-rh-btn-primary" style="font-size: 12.5px; padding: 8px 14px;">Speed Drills &rarr;</a>
                        </div>
                    </section>
                </div>
                    </div>
                </div>
            </div>

            <!-- 7. SUPPORT SCREEN (REWIRE + RISE Hub) -->
            <div class="cnm-content-page" id="page-support">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REWIRE + RISE</div>
                        <h1>What would help right now?</h1>
                        <p>Choose what you need. These tools are optional, and private reflection stays private.</p>
                    </div>
                </div>

                <div class="support-grid">
                    <div class="card support-card">
                        <div class="support-number">01 · REWIRE</div>
                        <h2>Getting started feels difficult</h2>
                        <p>When starting feels heavy or energy is low, activate your flexible floor hours without guilt.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Minimum Viable Day (MVD) &rarr;</a>
                            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>">Emergency Reset &nearr;</a>
                            <button type="button" class="btn text" data-action="adjust">Make today lighter</button>
                        </div>
                    </div>
                    <div class="card support-card">
                        <div class="support-number">02 · REWIRE</div>
                        <h2>Something keeps getting in the way</h2>
                        <p>Identify recurring study friction, limiting beliefs, or contract barriers.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>">Bug Tracker &amp; Contracts &rarr;</a>
                            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>">Mindset Logs &nearr;</a>
                            <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Inner Study Script &nearr;</a>
                        </div>
                    </div>
                    <div class="card support-card">
                        <div class="support-number">03 · REFOCUS &amp; REWIRE</div>
                        <h2>I need a moment to reset &amp; refocus</h2>
                        <p>Take a 3-minute somatic reset, log a breakthrough win, or enter deep work.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>">Somatic Reset Engine &rarr;</a>
                            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>">Deep Work Focus Blocks &nearr;</a>
                            <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>">Victory Vault &nearr;</a>
                        </div>
                    </div>
                    <div class="card support-card">
                        <div class="support-number">04 · RISE</div>
                        <h2>Managing exam pressure &amp; strategy</h2>
                        <p>Execute timed rehearsals, manage test anxiety, and review performance debriefs.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>">Tactical Exam Protocol &rarr;</a>
                            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>">Rehearsal Autopsy &nearr;</a>
                            <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>">Exam Analytics &nearr;</a>
                        </div>
                    </div>
                </div>

                <div class="notice" style="margin-top: 24px;">
                    Your personal reflections aren’t included in the parent academic view. You decide whether to share a specific concern with your mentor.
                </div>
            </div>

            <!-- 8. DOUBTS SCREEN -->
            <div class="cnm-content-page" id="page-doubts">
                <?php
                $doubtSubmittedCount = (int) ($overviewDoubtSummary['total_submitted_count'] ?? 0);
                $doubtResolvedCount  = (int) ($overviewDoubtSummary['resolved_count'] ?? 0);
                $doubtPendingCount   = max(0, $doubtSubmittedCount - $doubtResolvedCount);
                ?>
                <div class="title-row">
                    <div>
                        <div class="eyebrow">YOUR QUESTIONS MATTER</div>
                        <h1>Clarity starts with a question.</h1>
                        <p>Faculty answers with full academic context from your active courses.</p>
                    </div>
                    <div class="cnm-title-action">
                        <button type="button" class="btn primary" id="btnOpenAskDoubt" data-action="ask">+ Ask a question</button>
                    </div>
                </div>

                <!-- Wave 4: Live Doubts Telemetry & Contextual Question Bridge -->
                <div class="cnm-doubts-telemetry-strip" id="cnmDoubtsTelemetryStrip" role="region" aria-label="Academic Doubt Resolution Telemetry">
                    <div class="cnm-doubt-stat-card">
                        <span class="cnm-doubt-stat-kicker">SUBMITTED DOUBTS</span>
                        <strong class="cnm-doubt-stat-val" id="cnmDoubtsSubmittedCount"><?php echo $doubtSubmittedCount; ?></strong>
                        <small>Total contextual questions logged</small>
                    </div>
                    <div class="cnm-doubt-stat-card cnm-doubt-stat-card--resolved">
                        <span class="cnm-doubt-stat-kicker">RESOLVED BY FACULTY</span>
                        <strong class="cnm-doubt-stat-val" id="cnmDoubtsResolvedCount"><?php echo $doubtResolvedCount; ?></strong>
                        <small>Verified concept explanations</small>
                    </div>
                    <div class="cnm-doubt-stat-card cnm-doubt-stat-card--pending">
                        <span class="cnm-doubt-stat-kicker">AWAITING RESPONSE</span>
                        <strong class="cnm-doubt-stat-val" id="cnmDoubtsPendingCount"><?php echo $doubtPendingCount; ?></strong>
                        <small>In faculty resolution queue</small>
                    </div>
                    <div class="cnm-doubt-context-actions">
                        <span class="cnm-doubt-stat-kicker">ASK WITH FULL CONTEXT</span>
                        <div class="cnm-doubt-context-btns">
                            <a class="cnm-rh-btn cnm-rh-btn-secondary" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>">📚 Ask in Lesson &rarr;</a>
                            <a class="cnm-rh-btn cnm-rh-btn-secondary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">⚡ Ask in Problem &rarr;</a>
                        </div>
                    </div>
                </div>

                <div class="card" id="myDoubtsCard">
                    <div class="section-head">
                        <h2>Your doubts</h2>
                        <span class="tag gold" id="doubtsHeaderBadge">Academic Support</span>
                    </div>
                    <div id="doubtsListContainer">
                        <div class="empty" style="padding: 40px 20px; text-align: center;">
                            <div class="eyebrow">A CLEAR START</div>
                            <h2>No open questions.</h2>
                            <p>When something is unclear, ask from the lesson or question you’re working on so faculty has full context.</p>
                            <button type="button" class="btn primary" data-action="ask" style="margin-top: 10px;">+ Ask a question now</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 9. PROGRAMS SCREEN (5 Canonical Programs — Interlocking OS Hub) -->
            <div class="cnm-content-page" id="page-programs">
                <div class="cnm-programs-os-hero">
                    <div>
                        <div class="eyebrow" style="color: #F2B84B; font-weight: 800;">FIVE INTERLOCKING PROGRAMS · ONE CLOSED-LOOP STUDENT OS</div>
                        <h1 style="margin: 6px 0 8px; color: #F4F7FC;">Your CNM 5-Program Operating System</h1>
                        <p style="margin: 0; color: #BBC7D8; max-width: 720px;">Every concept learned, problem solved, focus block executed, mindset pattern rewired, and mock rehearsed feeds a single connected intelligence spine.</p>
                    </div>
                    <div class="cnm-programs-os-status-pill">
                        <span class="cnm-programs-os-dot" aria-hidden="true"></span>
                        <span><strong><?php echo (int) ($dto->entitledCount ?? 5); ?> / 5</strong> Programs Active</span>
                    </div>
                </div>

                <!-- Closed-Loop Pipeline Strip -->
                <div class="cnm-programs-pipeline-strip" id="cnmProgramsPipelineStrip" role="region" aria-label="CNM 5-Program Closed Loop Pipeline">
                    <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-pipeline-node cnm-pipeline-node--reconnect">
                        <span class="cnm-pipeline-step">01 · RECONNECT</span>
                        <strong>Concept Clarity</strong>
                        <small><?php echo count($dto->courseProgress ?? []); ?> Topics Active</small>
                    </a>
                    <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-pipeline-node cnm-pipeline-node--reinforce">
                        <span class="cnm-pipeline-step">02 · REINFORCE</span>
                        <strong>Speed &amp; Recall</strong>
                        <small><?php echo !$isVelCalibrating && $avgSecPerQ > 0 ? ((int) $avgSecPerQ . 's/Q · ' . (int) $accuracyPct . '% Acc') : (count($dto->dueReviewItems ?? []) . ' Recall Due'); ?></small>
                    </a>
                    <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" class="cnm-pipeline-node cnm-pipeline-node--refocus">
                        <span class="cnm-pipeline-step">03 · REFOCUS</span>
                        <strong>Daily Execution</strong>
                        <small>Vibe: <?php echo esc_html(strtoupper($activeVibeMode)); ?> · <?php echo (int) $streakDays; ?>d Streak</small>
                    </a>
                    <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
                    <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-pipeline-node cnm-pipeline-node--rewire">
                        <span class="cnm-pipeline-step">04 · REWIRE</span>
                        <strong>Mental Armor</strong>
                        <small>MVD Floor &amp; Bio-Reset</small>
                    </a>
                    <span class="cnm-pipeline-arrow" aria-hidden="true">&rarr;</span>
                    <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-pipeline-node cnm-pipeline-node--rise">
                        <span class="cnm-pipeline-step">05 · RISE</span>
                        <strong>Exam Temperament</strong>
                        <small>Goal: AIR &le; <?php echo (int) $targetAirGoal; ?></small>
                    </a>
                </div>

                <!-- 5-Program Interlocking OS Matrix -->
                <div class="cnm-programs-os-matrix" id="cnmProgramsOsMatrix">
                    <!-- 01. RECONNECT -->
                    <div class="card program-card cnm-os-program-card cnm-os-program-card--reconnect">
                        <div class="cnm-os-program-head">
                            <div>
                                <div class="cnm-os-program-badges">
                                    <span class="cnm-os-code-pill cnm-os-code-pill--reconnect">01 · RECONNECT</span>
                                    <span class="cnm-os-telemetry-pill">📚 <?php echo count($dto->courseProgress ?? []); ?> Syllabus Topics · <?php echo !empty($dto->savedLessonProgress) ? 'Lesson in Progress' : 'Ready to Launch'; ?></span>
                                </div>
                                <strong class="cnm-os-program-title">RECONNECT — Concept Clarity &amp; Interactive Lectures</strong>
                                <p class="cnm-os-program-desc">Understand concepts deeply through structured syllabus lectures, interactive mid-lesson checkpoints, anchored moment notes, and formula occlusion decks.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['reconnect'])): ?>
                                    <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>">Launch RECONNECT &rarr;</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <span class="tag gold">Restricted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="cnm-os-module-grid">
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Theory Lectures &amp; Pro Player</strong>
                                    <?php if (!empty($dto->entitledPrograms['reconnect'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Syllabus-aligned video lessons with 1x–2x Pro HUD, Cinema Focus, and Spaced Recall capture.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Formula &amp; Concept Library</strong>
                                    <?php if (!empty($dto->entitledPrograms['reconnect'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">High-yield formula charts with interactive Active-Recall Occlusion blur-to-reveal mode.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Revisit Queue &amp; Anchored Notes</strong>
                                    <?php if (!empty($dto->entitledPrograms['reconnect'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Timestamped lecture moments and flagged checkpoints ready for rapid concept revision.</span>
                            </div>
                        </div>
                    </div>

                    <!-- 02. REINFORCE -->
                    <div class="card program-card cnm-os-program-card cnm-os-program-card--reinforce">
                        <div class="cnm-os-program-head">
                            <div>
                                <div class="cnm-os-program-badges">
                                    <span class="cnm-os-code-pill cnm-os-code-pill--reinforce">02 · REINFORCE</span>
                                    <span class="cnm-os-telemetry-pill">⚡ <?php echo !$isVelCalibrating && $avgSecPerQ > 0 ? ('Velocity: ' . (int) $avgSecPerQ . 's/Q · ' . (int) $accuracyPct . '% Acc') : ('Benchmark: ' . ($isNeet ? '48s/Q' : '90s/Q')); ?> · <?php echo count($dto->dueReviewItems ?? []); ?> Due Recall</span>
                                </div>
                                <strong class="cnm-os-program-title">REINFORCE — Adaptive Problem Speed-Lab &amp; Redemption Arena</strong>
                                <p class="cnm-os-program-desc">Practise independently with per-question pace gauges, 1-tap Error DNA tagging, rough-work scratchpad canvas, and spaced mistake reassessments.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['reinforce'])): ?>
                                    <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">Launch REINFORCE &rarr;</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <span class="tag gold">Restricted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="cnm-os-module-grid">
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Practice &amp; Topic Mastery Map</strong>
                                    <?php if (!empty($dto->entitledPrograms['reinforce'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Chapter-by-chapter independent problem sets, pace gauges, and mastery heatmaps.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Timed Speed-Lab Drills</strong>
                                    <?php if (!empty($dto->entitledPrograms['reinforce'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">High-velocity problem blitzes with Error DNA tagging and accuracy diagnostics.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Spaced-Recall Redemption Arena</strong>
                                    <?php if (!empty($dto->entitledPrograms['reinforce'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Redeem past mistakes independently on a forgetting-curve schedule (<a href="#revision" style="color:#4ADE80;">Quick Deck &rarr;</a>).</span>
                            </div>
                        </div>
                    </div>

                    <!-- 03. REFOCUS -->
                    <div class="card program-card cnm-os-program-card cnm-os-program-card--refocus">
                        <div class="cnm-os-program-head">
                            <div>
                                <div class="cnm-os-program-badges">
                                    <span class="cnm-os-code-pill cnm-os-code-pill--refocus">03 · REFOCUS</span>
                                    <span class="cnm-os-telemetry-pill">🔥 <?php echo (int) $streakDays; ?>d Streak · LVL <?php echo (int) $currentLevel; ?> · Vibe: <?php echo esc_html(strtoupper($activeVibeMode)); ?></span>
                                </div>
                                <strong class="cnm-os-program-title">REFOCUS — Execution Command Deck, Zen Focus &amp; 90-Day Blueprint</strong>
                                <p class="cnm-os-program-desc">Translate syllabus goals into daily missions, sustainable weekly blocks, ambient Zen focus sprints, and high-ROI mock autopsies.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                    <a class="btn primary" id="cnm-btn-open-refocus-overview" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" style="font-size: 12.5px; padding: 9px 16px;">Open REFOCUS Overview ↗</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <span class="tag gold">Restricted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="cnm-os-module-grid">
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Overview &amp; Rank Snapshot</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Your next mission, priority reason, weekly capacity, and A/B/C syllabus confidence.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Weekly Power Planner</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#power-planner">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Structured time blocks, subject-mix balance strip, and burnout guard.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>90-Day Blueprint</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#blueprint">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">3-phase strategic horizon bar and weekly capacity feasibility gauge.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Daily Missions &amp; Zen Focus Blocks</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#daily-missions">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Single-Domino focus mode and WebAudio ambient deep-work sprints (<a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" style="color:#F2B84B;">Focus Timer &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Mock Autopsy &amp; Victory Vault</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#autopsy">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Systematic post-mock error conversion funnel and evidence-backed milestone badges.</span>
                            </div>
                        </div>
                    </div>

                    <!-- 04. REWIRE -->
                    <div class="card program-card cnm-os-program-card cnm-os-program-card--rewire">
                        <div class="cnm-os-program-head">
                            <div>
                                <div class="cnm-os-program-badges">
                                    <span class="cnm-os-code-pill cnm-os-code-pill--rewire">04 · REWIRE</span>
                                    <span class="cnm-os-telemetry-pill">🛡️ Private to Student · MVD Floor &amp; Bio-Reset Studio</span>
                                </div>
                                <strong class="cnm-os-program-title">REWIRE — Mental Armor Studio, MVD Floor &amp; Bio-Reset Engine</strong>
                                <p class="cnm-os-program-desc">Deconstruct study friction, reframe inner-critic traps, protect low-energy days with a student-chosen Minimum Viable Day (MVD), and run 60-second bio-resets.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                    <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Launch REWIRE Studio &rarr;</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <span class="tag gold">Restricted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="cnm-os-module-grid">
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>MVD &amp; Inner Study Script</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Mental Battery check-in, student-chosen MVD floor, and Self-Definition Statement (<a href="#emergency-mode" style="color:#C084FC;">Quick MVD &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Inner Critic, Ledger &amp; Win Logs</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">1-tap cognitive trap reframing, mistake root-cause ledger, and daily win evidence (<a href="#win-vault" style="color:#C084FC;">Win Vault &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Circle of Control &amp; Study Bugs</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Separate execution from external noise, squash repeatable study bugs (<a href="#bug-tracker" style="color:#C084FC;">Bug Tracker &rarr;</a>), and share opt-in mentor snapshots.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>3-Protocol Bio-Reset Engine</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Box 4-4-4-4, Double-Inhale Sigh, and 5-4-3-2-1 Grounding pacer (<a href="#reset-engine" style="color:#C084FC;">Quick Reset &rarr;</a>).</span>
                            </div>
                        </div>
                    </div>

                    <!-- 05. RISE -->
                    <div class="card program-card cnm-os-program-card cnm-os-program-card--rise">
                        <div class="cnm-os-program-head">
                            <div>
                                <div class="cnm-os-program-badges">
                                    <span class="cnm-os-code-pill cnm-os-code-pill--rise">05 · RISE</span>
                                    <span class="cnm-os-telemetry-pill">🎯 <?php echo esc_html($targetExamLabel); ?> · Projected AIR <?php echo esc_html($projectedRank); ?> · <?php echo (int) $testsCompleted; ?> Tests</span>
                                </div>
                                <strong class="cnm-os-program-title">RISE — Pro CBT Exam Cockpit, 3-Round Strategy &amp; Rank-Jump Simulator</strong>
                                <p class="cnm-os-program-desc">Rehearse under authentic NTA/JEE/NEET CBT conditions, allocate 180-minute 3-round paper tactics, and convert lost marks via 4-quadrant pace-vs-accuracy analytics.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                    <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>">Launch RISE Cockpit &rarr;</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <span class="tag gold">Restricted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="cnm-os-module-grid">
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Timed Rehearsal &amp; What-If Simulator</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Server-timed sectional &amp; full-length CBT rehearsals with keyboard shortcuts (<a href="#exam-readiness" style="color:#FB7185;">Readiness Meter &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>4-Quadrant Pace vs Accuracy Matrix</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Visual SVG diagnostic across Mastery Zone, Deep Grind, Rush Traps, and Priority Leaks.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>180-Min 3-Round Exam Plan &amp; RISE Card</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Round-by-round paper allocator, pre-exam box breathing, and pocket anchor card (<a href="#rise-card" style="color:#FB7185;">RISE Card &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Rehearsal Autopsy &amp; Calmness Tools</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Root-cause mark recovery plus <a href="#brain-dump" style="color:#FB7185;">Brain Dump</a>, <a href="#fear-deconstructor" style="color:#FB7185;">Fear Deconstructor</a>, &amp; <a href="#panic-detector" style="color:#FB7185;">Panic Detector</a>.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="section-note" style="margin-top: 16px;">
                    <?php echo (int)($dto->entitledCount ?? 5); ?> of 5 canonical programs active for this student account.
                </div>
            </div>

            <h1 class="cnm-title-dashboard" id="pageTitle">Dashboard</h1>

            <!-- Dashboard Page View -->
            <div class="cnm-content-page" id="page-dashboard">
                <div class="cnm-cards-grid">
                    
                    <!-- Section A. Command Center Header & Core Snapshot -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 4px; flex-wrap: wrap;">
                                    <h2 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome back, <?php echo esc_html($dto->userName); ?></h2>
                                    <?php
                                    $sysStatus = $dto->system_status ?? 'DATA COLLECTION';
                                    $statusStyle = 'background: rgba(148, 163, 184, 0.1); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.3);';
                                    if ($sysStatus === 'ON TRACK') {
                                        $statusStyle = 'background: rgba(52, 211, 153, 0.15); color: #34d399; border: 1px solid rgba(52, 211, 153, 0.4);';
                                    } elseif ($sysStatus === 'ATTENTION REQUIRED') {
                                        $statusStyle = 'background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.4);';
                                    } elseif ($sysStatus === 'RECOVERY REQUIRED') {
                                        $statusStyle = 'background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.4);';
                                    }
                                    ?>
                                    <span style="padding: 4px 10px; border-radius: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; <?php echo $statusStyle; ?>">
                                        ● SYSTEM STATUS: <?php echo esc_html($sysStatus); ?>
                                    </span>
                                </div>
                                <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: 4px;"><?php echo esc_html($dto->userRoleLabel); ?></span>
                            </div>
                        </div>

                        <!-- Core Performance Snapshot -->
                        <div style="margin-top: 16px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; width: 100%;">
                            <!-- Exam Readiness -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Exam Readiness</span>
                                <?php
                                    global $wpdb;
                                    $realTestsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $dto->studentId));
                                    if ($realTestsCount === 0) {
                                        $realTestsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_exam_readiness WHERE student_id = %d", $dto->studentId));
                                    }
                                    $isReadinessUnlocked = !empty($dto->readiness_unlocked) || !empty($dto->isReadinessCalculated) || $realTestsCount >= 3;
                                    $scoreVal = (int)($dto->readiness_score ?? ($dto->readinessScore ?? 0));
                                ?>
                                <?php if ($isReadinessUnlocked && $scoreVal > 0): ?>
                                    <span class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; margin: 0;"><?php echo $scoreVal; ?>%</span>
                                    <span style="font-size: 11px; color: var(--primary-emerald); font-weight: 600;"><?php echo esc_html($dto->readiness_tier ?? 'Target Track'); ?> (<?php echo $realTestsCount; ?> Test<?php echo $realTestsCount > 1 ? 's' : ''; ?> Logged)</span>
                                <?php elseif ($realTestsCount > 0): ?>
                                    <span style="font-size: 18px; font-weight: 700; color: var(--primary-gold); margin: 4px 0;">Baseline Established</span>
                                    <span style="font-size: 11px; color: var(--text-muted);"><?php echo $realTestsCount; ?> Test<?php echo $realTestsCount > 1 ? 's' : ''; ?> Logged • Complete <?php echo max(1, 3 - $realTestsCount); ?> more test<?php echo (3 - $realTestsCount) > 1 ? 's' : ''; ?> to unlock score</span>
                                <?php else: ?>
                                    <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 4px 0;">Collecting Data</span>
                                    <span style="font-size: 11px; color: var(--text-muted);">Log your first test result to establish your baseline</span>
                                <?php endif; ?>
                            </div>

                            <!-- Rank / Trajectory -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Rank Snapshot</span>
                                <?php if (!empty($dto->predicted_rank_unlocked) && !empty($dto->current_band)): ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 4px 0;"><?php echo esc_html($dto->current_band); ?></span>
                                <span style="font-size: 11px; color: var(--primary-gold); font-weight: 600;"><?php echo esc_html($dto->predicted_rank_trajectory); ?></span>
                                <?php else: ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 6px 0;">Prediction Locked</span>
                                <span style="font-size: 11px; color: var(--text-muted);">Complete diagnostic sessions</span>
                                <?php endif; ?>
                            </div>

                            <!-- Execution Rate -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Execution Rate</span>
                                <?php
                                $execRate = (int) ($dto->consistencyRate ?? 0);
                                $hasExecution = ($execRate > 0 || (int)$dto->focusCount > 0 || (int)$dto->missionsCount > 0);
                                if ($hasExecution):
                                    $rateVal = $execRate > 0 ? $execRate : min(100, (int)((($dto->focusCount ?? 0) * 25) + (($dto->missionsCount ?? 0) * 15)));
                                ?>
                                <span class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; margin: 0;"><?php echo $rateVal; ?>%</span>
                                <span style="font-size: 11px; color: var(--primary-emerald); font-weight: 600;"><?php echo (int)$dto->focusCount; ?> Focus Sessions | <?php echo (int)$dto->missionsCount; ?> Missions</span>
                                <?php else: ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 6px 0;">Execution Data Collecting</span>
                                <span style="font-size: 11px; color: var(--text-muted);"><?php echo (int)($dto->missions_count ?? 0); ?> Missions logged</span>
                                <?php endif; ?>
                            </div>

                            <!-- Consecutive Streak -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Study Streak</span>
                                <span class="cnm-stat-number" style="font-size: 28px; margin: 0; color: var(--primary-gold);"><?php echo (int)($dto->streakCount); ?> Days</span>
                                <span style="font-size: 11px; color: var(--text-muted);">Consecutive Active Study Days</span>
                            </div>
                        </div>

                        <!-- CNM Mentor / Next Best Action -->
                        <div id="dashboardMentorCard" style="margin-top: 16px; padding: 16px; border: 1px solid rgba(212, 175, 55, 0.4); background: linear-gradient(135deg, rgba(212, 175, 55, 0.05) 0%, rgba(139, 92, 246, 0.05) 100%); border-radius: var(--card-radius);">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
                                <div style="flex: 1; min-width: 280px;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                                        <span style="font-size: 16px;">💡</span>
                                        <span class="cnm-label-small" style="color: var(--primary-gold); font-weight: 700; font-size: 11px; letter-spacing: 0.5px;">CNM MENTOR — YOUR NEXT BEST ACTION</span>
                                    </div>
                                    <h3 id="mentorActionTitle" style="margin: 0 0 4px 0; font-size: 18px; font-weight: 700; color: var(--text-primary);"><?php echo esc_html($dto->next_best_action['action_title'] ?? 'Complete System Setup'); ?></h3>
                                    <p id="mentorActionReason" style="margin: 0 0 10px 0; font-size: 13px; color: var(--text-secondary); line-height: 1.4;"><?php echo esc_html($dto->next_best_action['reason'] ?? 'Initial telemetry is being gathered to calibrate your study plan.'); ?></p>
                                    <div style="display: flex; align-items: center; gap: 8px; font-size: 11px; color: var(--text-muted);">
                                        <span id="mentorActionSignal" style="padding: 2px 8px; background: rgba(255,255,255,0.05); border-radius: 4px; border: 1px solid rgba(255,255,255,0.1);">Signal: <?php echo esc_html($dto->next_best_action['supporting_signal'] ?? 'Telemetry Active'); ?></span>
                                        <?php if (!empty($dto->next_best_action['evidence_tool'])): ?>
                                        <span id="mentorActionTool" style="padding: 2px 8px; background: rgba(139, 92, 246, 0.15); color: #a78bfa; border-radius: 4px; border: 1px solid rgba(139, 92, 246, 0.3); text-transform: uppercase; font-weight: 700;">Tool: <?php echo esc_html($dto->next_best_action['evidence_tool']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; align-self: center;">
                                    <a id="mentorActionLink" href="<?php echo esc_url($dto->next_best_action['action_url'] ?? '#'); ?>" class="cnm-btn-theme-gold" style="display: inline-block; padding: 8px 16px; font-size: 12px; text-decoration: none; border-radius: 6px; font-weight: 700; white-space: nowrap;"><?php echo esc_html($dto->next_best_action['action_label'] ?? 'Take Action'); ?></a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section A2. Student Onboarding & Activation Checklist -->
                    <?php echo cnm_view('dashboard/onboarding-checklist-card', ['dto' => $dto]); ?>

                    <!-- Section A3. Upcoming Live Sessions & Masterclasses Widget -->
                    <div id="dashboardLiveSessionsWidget" class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; border: 1px solid rgba(59, 130, 246, 0.3); background: linear-gradient(135deg, rgba(30, 58, 138, 0.1) 0%, rgba(15, 23, 42, 0.4) 100%);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span style="font-size: 18px;">📡</span>
                                <h3 class="cnm-title-section" style="margin: 0; font-size: 15px; color: #60a5fa;">Upcoming Live Sessions & Webinars</h3>
                            </div>
                            <a href="<?php echo esc_url(site_url('/dashboard/live-sessions')); ?>" style="font-size: 12px; color: var(--primary-gold, #f59e0b); text-decoration: none; font-weight: 700;">
                                View All Sessions →
                            </a>
                        </div>
                        <div id="overviewLiveSessionSummary" style="font-size: 12px; color: #94a3b8;">
                            Check upcoming cohort webinars, live doubt workshops, and interactive mentoring check-ins.
                        </div>
                    </div>

                    <?php if ($showRise): ?>
                    <!-- Section B. Predicted Rank Card -->
                    <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
                        <?php if (!$dto->predictedRankUnlocked): ?>
                        <!-- Lock Overlay -->
                        <div style="position: absolute; inset: 0; background: rgba(10, 10, 15, 0.9); backdrop-filter: blur(4px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; z-index: 10;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); margin-bottom: 12px; font-size: 16px;">
                                🔒
                            </div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text-primary);">Keep building data to unlock your predicted rank</h4>
                            <p style="margin: 6px 0 16px 0; font-size: 12px; color: var(--text-secondary); max-width: 240px; line-height: 1.4;">Complete 7 tests, 10 focus sessions, and 14 active study days first.</p>
                            <div style="width: 100%; max-width: 220px; display: flex; flex-direction: column; gap: 6px; text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->testsCount >= 7 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->testsCount >= 7 ? '✓' : '○'; ?> 7 Test Attempts</span>
                                    <span><?php echo esc_html($dto->testsCount); ?>/7</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->focusCount >= 10 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->focusCount >= 10 ? '✓' : '○'; ?> 10 Focus Sessions</span>
                                    <span><?php echo esc_html($dto->focusCount); ?>/10</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->activeStudyDays >= 14 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->activeStudyDays >= 14 ? '✓' : '○'; ?> 14 Active Study Days</span>
                                    <span><?php echo esc_html($dto->activeStudyDays); ?>/14</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Predicted Rank</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <span class="cnm-label-small">Current Band</span>
                                <p class="cnm-text-body cnm-gold-purple-gradient" style="font-size: 18px; font-weight: 700; margin-top: 4px;"><?php echo esc_html($dto->currentBand); ?></p>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <div>
                                    <span class="cnm-label-small">Confidence</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-top: 2px;"><?php echo esc_html($dto->predictedRankConfidence); ?></p>
                                </div>
                                <div style="text-align: right;">
                                    <span class="cnm-label-small">Trajectory</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-top: 2px;"><?php echo esc_html($dto->predictedRankTrajectory); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section C. Potential Rank Card -->
                    <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
                        <?php if (!$dto->potentialRankUnlocked): ?>
                        <!-- Lock Overlay -->
                        <div style="position: absolute; inset: 0; background: rgba(10, 10, 15, 0.9); backdrop-filter: blur(4px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; z-index: 10;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); margin-bottom: 12px; font-size: 16px;">
                                🔒
                            </div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text-primary);">A little more data is needed</h4>
                            <p style="margin: 6px 0 16px 0; font-size: 12px; color: var(--text-secondary); max-width: 240px; line-height: 1.4;">Complete 10 tests, 20 focus sessions, and 21 active study days to unlock.</p>
                            <div style="width: 100%; max-width: 220px; display: flex; flex-direction: column; gap: 6px; text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->testsCount >= 10 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->testsCount >= 10 ? '✓' : '○'; ?> 10 Test Attempts</span>
                                    <span><?php echo esc_html($dto->testsCount); ?>/10</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->focusCount >= 20 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->focusCount >= 20 ? '✓' : '○'; ?> 20 Focus Sessions</span>
                                    <span><?php echo esc_html($dto->focusCount); ?>/20</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->activeStudyDays >= 21 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->activeStudyDays >= 21 ? '✓' : '○'; ?> 21 Active Study Days</span>
                                    <span><?php echo esc_html($dto->activeStudyDays); ?>/21</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Potential Rank</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <span class="cnm-label-small">Potential Band</span>
                                <p class="cnm-text-body" style="font-size: 18px; font-weight: 700; color: var(--primary-emerald); margin-top: 4px;"><?php echo esc_html($dto->potentialBand); ?></p>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <div>
                                    <span class="cnm-label-small">Potential Upgrade</span>
                                    <p class="cnm-text-body" style="font-weight: 700; color: var(--primary-gold); margin-top: 2px;"><?php echo esc_html($dto->potentialUpgrade); ?></p>
                                </div>
                            </div>
                            <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <span class="cnm-label-small">Biggest Unlock Factor</span>
                                <p class="cnm-text-body" style="margin-top: 4px; font-size: 13px; font-style: italic; line-height: 1.5; color: var(--text-secondary);"><?php echo esc_html($dto->biggestUnlockFactor); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Study Streak Card -->
                    <div class="cnm-card cnm-glass-card" style="border: 1px solid rgba(212, 175, 55, 0.2); background: linear-gradient(145deg, rgba(212, 175, 55, 0.05), transparent);">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Study Streak</h3>
                            <span class="cnm-label-small cnm-badge-gold"><?php echo esc_html($dto->freezeCardsLeft); ?> Freezes Left</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 24px; padding: 8px 0;">
                            <div style="font-size: 48px; font-weight: 800; font-family: 'Outfit'; color: var(--primary-gold);"><?php echo esc_html($dto->streakCount); ?></div>
                            <div>
                                <p class="cnm-text-body" style="font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">Days in a row</p>
                                <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0;">Keep studying every day to protect your streak.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Brain Dump Preview Card -->
                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Brain Dump</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <div>
                                <span class="cnm-label-small">Last Reflection</span>
                                <?php 
                                    $latestDump = !empty($dto->recentBrainDumps) ? $dto->recentBrainDumps[0] : null;
                                    $latestDumpText = $latestDump ? esc_html($latestDump['reflection_text']) : 'No reflection written yet.';
                                    $latestDumpStress = $latestDump ? esc_html($latestDump['stress_level']) : 'N/A';
                                ?>
                                <p class="cnm-text-body" style="font-size: 14px; margin-top: 4px; line-height: 1.5; color: var(--text-secondary);">"<?php echo $latestDumpText; ?>"</p>
                            </div>
                            <div style="border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px; display: flex; justify-content: space-between;">
                                <div>
                                    <span class="cnm-label-small">Stress level</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--primary-purple); margin-top: 2px;"><?php echo $latestDumpStress; ?></p>
                                </div>
                                <div style="text-align: right;">
                                    <span class="cnm-label-small">Mental Health</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: <?php echo $latestDump ? (($latestDumpStress === 'High') ? 'var(--color-danger)' : 'var(--primary-emerald)') : 'var(--text-muted)'; ?>; margin-top: 2px;"><?php echo $latestDump ? (($latestDumpStress === 'High') ? 'Stressed' : 'Healthy') : 'N/A'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section D. Today's Actions / Daily Missions -->
                    <div id="dashboardTodaysActionsCard" class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <?php
                            $realMissions = $dto->dailyMissions ?? [];
                            $hasRealMissions = !empty($realMissions);
                            $completedCount = 0;
                            $inProgressCount = 0;
                            $pendingCount = 0;

                            if ($hasRealMissions) {
                                foreach ($realMissions as $m) {
                                    $st = strtolower($m['mission_status'] ?? '');
                                    $isDone = !empty($m['is_completed']) || $st === 'completed';
                                    if ($isDone) {
                                        $completedCount++;
                                    } elseif ($st === 'in progress' || $st === 'started') {
                                        $inProgressCount++;
                                    } else {
                                        $pendingCount++;
                                    }
                                }
                            }
                        ?>
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                            <div>
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Today's Actions</h3>
                                <p id="todaysActionsSummaryText" style="font-size: 11px; color: var(--text-muted); margin: 2px 0 0 0; <?php echo $hasRealMissions ? '' : 'display:none;'; ?>">
                                    <?php echo sprintf("%d Mission(s) Today • %d Completed • %d In Progress • %d Pending", count($realMissions), $completedCount, $inProgressCount, $pendingCount); ?>
                                </p>
                            </div>
                            <span id="todaysActionsBadge" class="cnm-label-small cnm-badge-gold" style="padding: 4px 10px; border-radius: var(--button-radius);">
                                <?php echo $hasRealMissions ? sprintf("%d Today's Missions", count($realMissions)) : "No Mission Planned"; ?>
                            </span>
                        </div>

                        <div id="todaysActionsList" style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px; width: 100%;">
                            <?php if ($hasRealMissions): ?>
                                <?php foreach ($realMissions as $mission): ?>
                                    <?php
                                        $mStatus = $mission['mission_status'] ?? 'Pending';
                                        $mStatusLower = strtolower($mStatus);
                                        $isCompleted = !empty($mission['is_completed']) || $mStatusLower === 'completed';
                                        $isInProgress = !$isCompleted && ($mStatusLower === 'in progress' || $mStatusLower === 'started');

                                        $icon = $isCompleted ? '✓' : ($isInProgress ? '→' : '○');
                                        $statusLabel = $isCompleted ? 'COMPLETED' : ($isInProgress ? 'IN PROGRESS' : 'PENDING');
                                        $statusBg = $isCompleted ? 'rgba(16, 185, 129, 0.1)' : ($isInProgress ? 'rgba(212, 175, 55, 0.15)' : 'rgba(255, 255, 255, 0.04)');
                                        $statusColor = $isCompleted ? 'var(--primary-emerald)' : ($isInProgress ? 'var(--primary-gold)' : 'var(--text-muted)');
                                        $borderAccent = $isCompleted ? 'rgba(16, 185, 129, 0.25)' : ($isInProgress ? 'rgba(212, 175, 55, 0.25)' : 'var(--border-color)');
                                        $subjName = $mission['subject'] ?? ($mission['mission_category'] ?? 'General');
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; background: rgba(255,255,255,0.015); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div style="display: flex; align-items: center; gap: 14px;">
                                            <span style="font-size: 16px; font-weight: 800; color: <?php echo $statusColor; ?>; width: 20px; text-align: center;"><?php echo $icon; ?></span>
                                            <div>
                                                <p class="cnm-text-body" style="font-weight: 700; font-size: 14.5px; margin: 0; <?php echo $isCompleted ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);'; ?>"><?php echo esc_html($mission['mission_title'] ?? $mission['title'] ?? 'Planned Study Mission'); ?></p>
                                                <p class="cnm-label-small" style="font-size: 11px; margin-top: 3px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html($subjName); ?><?php echo !empty($mission['description']) ? ' · ' . esc_html($mission['description']) : ''; ?></p>
                                            </div>
                                        </div>
                                        <div style="text-align: right;">
                                            <span class="cnm-label-small" style="color: <?php echo $statusColor; ?>; font-weight: 800; background: <?php echo $statusBg; ?>; padding: 5px 14px; border-radius: 99px; display: inline-block; font-size: 11px;"><?php echo $statusLabel; ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="padding: 28px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.01);">
                                    <div style="font-size: 24px; margin-bottom: 8px;">📌</div>
                                    <p class="cnm-text-body" style="color: var(--text-primary); font-weight: 700; font-size: 15px; margin-bottom: 6px;">No mission has been planned for today yet.</p>
                                    <p class="cnm-label-small" style="max-width: 500px; margin: 0 auto 12px auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;">Open Weekly Power Planner and add today's mission. Once you save it, your selected mission will appear here automatically.</p>
                                    <span class="cnm-label-small" style="color: var(--text-muted); font-weight: 700; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 4px 14px; border-radius: 99px; display: inline-block;">STATUS: WAITING FOR TODAY'S MISSION</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section E. Weakness Radar Map -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weakness Radar</h3>
                            <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: var(--button-radius); background: rgba(139, 92, 246, 0.15); border: 1px solid rgba(139, 92, 246, 0.3); color: var(--primary-purple);">FEATURE COMING SOON</span>
                        </div>
                        <div style="padding: 32px; text-align: center; border: 1px dashed rgba(139, 92, 246, 0.3); border-radius: var(--card-radius); background: rgba(139, 92, 246, 0.02); margin-top: 8px;">
                            <div style="font-size: 28px; margin-bottom: 8px;">📡</div>
                            <p class="cnm-text-body" style="color: var(--primary-purple); font-weight: 700; font-size: 15px; margin-bottom: 6px; letter-spacing: 0.5px;">FEATURE COMING SOON</p>
                            <p class="cnm-label-small" style="max-width: 480px; margin: 0 auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;">The Weakness Radar will identify recurring subject and chapter-level weakness patterns from your diagnostic activity.</p>
                            <div style="margin-top: 14px;">
                                <span class="cnm-label-small" style="background: rgba(255, 255, 255, 0.05); border: 1px solid var(--border-color); padding: 4px 12px; border-radius: 99px; color: var(--text-muted);">COMING SOON</span>
                            </div>
                        </div>
                    </div>



                    <!-- Section G. System Command Progress (REFOCUS + REWIRE + RISE) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Cross-Module System Telemetry</h3>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-top: 16px;">
                            
                            <!-- REFOCUS Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(212, 175, 55, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">🎯</span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-gold); letter-spacing: 0.5px; text-transform: uppercase;">REFOCUS EXECUTION</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Rank Trajectory:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo esc_html($dto->predictedRankTrajectory ?? 'Stable'); ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Focus Sessions:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->focusCount ?? 0); ?> Completed</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Daily Missions:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->missionsCount ?? 0); ?> Logged</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: var(--text-secondary);">Win Vault Total:</span>
                                        <span style="font-weight: 700; color: var(--primary-gold);"><?php echo (int)($dto->totalWinsCount ?? 0); ?> Wins (<?php echo (int)($dto->totalXpSum ?? 0); ?> XP)</span>
                                    </div>
                                </div>
                            </div>

                            <!-- REWIRE Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(139, 92, 246, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">🧠</span>
                                    <span style="font-weight: 700; font-size: 13px; color: #a78bfa; letter-spacing: 0.5px; text-transform: uppercase;">REWIRE DIAGNOSTICS</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Cognitive Bugs:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->cognitiveBugsCount === null) {
                                                echo ($dto->availability['cognitive_bugs'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->cognitiveBugsCount . ' Logged';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Power Zone:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->focusCount ?? 0); ?> Sessions</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Recovery Status:</span>
                                        <span style="font-weight: 700; color: var(--primary-emerald);"><?php echo esc_html($dto->systemHealthStatus ?? 'STABLE'); ?></span>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 2px;">
                                        <span style="color: var(--text-secondary); font-size: 11px;">Identity Audit:</span>
                                        <span style="font-size: 11px; font-style: italic; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php echo esc_html($dto->identityStatement ?? 'Initial Assessment Pending'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- RISE Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(52, 211, 153, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">⚡</span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-emerald); letter-spacing: 0.5px; text-transform: uppercase;">RISE PERFORMANCE</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Exam Readiness:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->readinessScore === null) {
                                                echo ($dto->availability['readiness_score'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->readinessScore . '% (' . esc_html($dto->readiness_tier ?? 'Building') . ')';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Panic Score:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->panicScore === null) {
                                                echo ($dto->availability['panic_score'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->panicScore . '/100';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Active Fears:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->fearCount === null) {
                                                echo ($dto->availability['fear_count'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->fearCount . ' Deconstructed';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: var(--text-secondary);">Brain Dump Stress:</span>
                                        <span style="font-weight: 700; color: var(--primary-purple);"><?php echo esc_html($dto->stressLevel ?? 'Medium'); ?></span>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!$showRise): ?>
                    <!-- Welcome Box for REWIRE/REFOCUS only students -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; padding: 40px 28px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 16px; min-height: 250px;">
                        <span style="font-size: 48px;">🚀</span>
                        <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome to CNM Student OS</h3>
                        <p class="cnm-text-body" style="color: var(--text-secondary); max-width: 500px; line-height: 1.6; margin: 0; font-size: 14px;">
                            Your learning profile is initialized. Use the sidebar to access your provisioned modules:
                            <?php 
                            $prods = [];
                            if ($showRewire) $prods[] = '<strong style="color: var(--primary-gold);">REWIRE</strong>';
                            if ($showRefocus) $prods[] = '<strong style="color: var(--primary-purple);">REFOCUS</strong>';
                            echo implode(' and ', $prods);
                            ?>.
                        </p>
                    </div>
                    <?php endif; ?>


                    <!-- Academic Progress & Course Lectures Card -->
                    <div class="cnm-card cnm-course-progress-card" id="cnm-student-course-progress-card" style="grid-column: span 2; width: 100%; background: var(--card-bg, #161c24); border: 1px solid var(--border-color, rgba(255,255,255,0.08)); border-radius: var(--card-radius, 10px); padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                              <span style="font-size: 18px;">🎆</span>
                             <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #fff;">Academic Progress & Course Lectures</h3>
                        </div>
                        <span id="cnm-student-completed-lectures-badge" style="font-size: 12px; color: var(--primary-gold, #D6AF36); font-weight: 600;">
                            <?php echo (int)(($dto->courseProgress['completed_lectures_count'] ?? 0)); ?> Lectures Completed
                        </span>
                    </div>
                    <?php 
                    $rcL = $dto->courseProgress['recent_lesson'] ?? null;
                    if ($rcL): 
                    ?>
                    <div style="background: var(--sidebar-bg, #0f141a); border: 1px solid var(--border-color, rgba(255,255,255,0.08)); border-radius: 6px; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div>
                           <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Recent Lesson</div>
                            <div id="cnm-student-recent-lesson-title" style="color: #fff; font-weight: 600; font-size: 13.5px;"><?php echo esc_html($rcL['title'] ??  'Lesson'); ?></div>
                            <div style="color: #64748b; font-size: 12px;"><?php echo esc_html($rcL['course_title'] ?? 'Course'); ?></div>
                        </div>
                        <a id="cnm-btn-resume-recent-lesson" href="<?php echo esc_url($rcL['player_url'] ?? site_url('/dashboard/courses/lesson/' . ($rcL['id'] ?? ''))); ?>" style="background: var(--primary-gold, #D6AF36); color: #000; text-decoration: none; padding: 7px 16px; border-radius: 4px; font-size: 12.5px; font-weight: 700;">
                            Resume &rarr;
                        </a>
                    </div>
                    <?php else: ?>
                    <div style="color: #94a3b8; font-size: 13px;">No recent lesson in progress. Explore syllabus to begin.</div>
                   <?php endif; ?>
                    </div>


                  <!-- Journey Timeline Widget -->
                  <div style="grid-column: span 2; width: 100%;">
                        <?php echo cnm_view('dashboard/journey-widget', ['dto' => $dto]); ?>
                    </div>



                </div>
            </div>

            <!-- REFOCUS -> Learning Ledger Page View (Version 2) -->
            <div class="cnm-content-page" id="page-journey" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>
            <!-- Alias container for hash compatibility -->
            <div class="cnm-content-page" id="page-refocus-ledger" style="display:none;"></div>

            <!-- REFOCUS Tools Containers -->
            <div class="cnm-content-page" id="page-refocus-rank-snapshot" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-snapshot', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-blueprint" style="display:none;">
                <?php if ($showRefocus): ?>
                    <?php echo cnm_view('dashboard/refocus/blueprint', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="card" style="padding: 28px; text-align: center;">
                        <div class="eyebrow">REFOCUS · STRATEGIC ROADMAP</div>
                        <h2 style="margin: 8px 0 10px;">90-Day Blueprint requires REFOCUS access</h2>
                        <p style="color: var(--muted); margin: 0;">Active REFOCUS enrollment is required to build and publish your 90-Day Blueprint.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-power-planner" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/power-planner', ['dto' => $dto]); ?>
            </div>

            <!-- Daily Missions page container -->
            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/daily-missions', ['dto' => $dto]); ?>
            </div>

            <!-- Route alias container for #refocus-missions -->
            <div class="cnm-content-page" id="page-refocus-missions" style="display:none;">
                <!-- Alias container for #refocus-missions route -->
            </div>

            <!-- REFOCUS Focus Block Launcher Container -->
            <div class="cnm-content-page" id="page-refocus" style="display:none;">
                <!-- Alias container for #refocus route -->
            </div>

            <div class="cnm-content-page" id="page-focus-block" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/focus-block', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-autopsy" style="display:none;">
                <?php if ($showRefocus): ?>
                    <?php echo cnm_view('dashboard/refocus/mock-autopsy', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="card" style="padding: 28px; text-align: center;">
                        <div class="eyebrow">REFOCUS · TEST ANALYSIS</div>
                        <h2 style="margin: 8px 0 10px;">Mock Autopsy requires REFOCUS access</h2>
                        <p style="color: var(--muted); margin: 0;">Active REFOCUS enrollment is required to run structured Mock Autopsy analysis on your test attempts.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-streak" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/streak-engine', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-confidence" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/confidence-dashboard', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-xp" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-xp', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-win-vault" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/win-vault', ['dto' => $dto]); ?>
            </div>


            <!-- RISE Score Page -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Progress Overview
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/exam-readiness', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Exam Readiness requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This capability is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}">Back to Progress</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Brain Dump Page -->
            <div class="cnm-content-page" id="page-brain-dump" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/brain-dump', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Brain Dump requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This cognitive offload tool is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Fear Deconstructor Page -->
            <div class="cnm-content-page" id="page-rise-fear" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/fear-deconstructor', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Fear Deconstructor requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This protocol tool is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Panic Trigger Detector Page -->
            <div class="cnm-content-page" id="page-rise-panic" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/panic-detector', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Panic Trigger Detector requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This diagnostic tool is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>


            <!-- Weakness Radar Page -->
            <div class="cnm-content-page" id="page-weakness-radar" style="display:none;">
                <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <a href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                        &larr; Back to Progress Overview
                    </a>
                    <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                        My Programs &nearr;
                    </a>
                </div>
                <div class="cnm-cards-grid">
                    
                    <!-- Radar Polygon graph visualization -->
                    <?php if ($dto->testsCount === 0) : ?>
                        <!-- State 1: No Tests -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; text-align: center; padding: 48px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed var(--border-color); border-radius: 16px;">
                            <span style="font-size: 40px; margin-bottom: 16px; display: block;">🎯</span>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Weakness Radar</h3>
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 16px; justify-content: center;">
                                <span style="font-size: 11px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.25); color: var(--primary-gold); padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Status: Collecting Data</span>
                            </div>
                            <p class="cnm-text-body" style="font-size: 15px; color: var(--text-secondary); max-w-md; line-height: 1.6; margin: 0; text-align: center;">
                                Take your first test to generate your personalized weakness map.
                            </p>
                        </div>
                    <?php elseif (empty($dto->activeWeaknesses)) : ?>
                        <!-- State 2: Tests Logged but No Weaknesses -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; text-align: center; padding: 48px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed var(--border-color); border-radius: 16px;">
                            <span style="font-size: 40px; margin-bottom: 16px; display: block;">🌟</span>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Weakness Radar</h3>
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 16px; justify-content: center;">
                                <span style="font-size: 11px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.25); color: var(--primary-emerald); padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">No Active Knowledge Gaps Detected</span>
                            </div>
                            <p class="cnm-text-body" style="font-size: 15px; color: var(--text-secondary); max-w-md; line-height: 1.6; margin: 0; text-align: center;">
                                Great job! Your subject nodes are optimal. Keep taking mock tests to monitor performance.
                            </p>
                        </div>
                    <?php else : ?>
                        <!-- State 3: Weaknesses Exist -->
                        <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; grid-column: span 2; width: 100%; gap: 32px;">
                            <div style="flex: 1;">
                                <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Academic Gap Sweep</h3>
                                <p class="cnm-text-body" style="font-size: 15px; line-height: 1.6;">The Weakness Radar sweeps performance ratios across syllabus nodes. Critical categories highlight gravity values that require immediate focus sessions.</p>
                                <div style="margin-top: 16px; display: flex; gap: 12px;">
                                <?php
                                $criticalGapCount = count(array_filter($dto->activeWeaknesses, fn($w) => in_array($w['severity'] ?? '', ['Critical', 'High'])));
                                ?>
                                <span class="cnm-trend-indicator cnm-trend-down" style="color: var(--color-danger); background-color: rgba(255,77,79,0.1);"><?php echo $criticalGapCount; ?> Critical Gap<?php echo $criticalGapCount !== 1 ? 's' : ''; ?></span>
                                <span class="cnm-trend-indicator cnm-badge-purple">Remediation Active</span>
                                </div>
                            </div>
                            <div style="width: 160px; height: 160px; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.01); border-radius: 50%; border: 1px solid var(--border-color); position: relative;">
                                <svg viewBox="0 0 100 100" style="width: 120px; height: 120px; transform: rotate(18deg);">
                                    <polygon points="50,10 90,38 75,85 25,85 10,38" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                                    <polygon points="50,20 82,42 70,80 30,80 18,42" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                                    <polygon points="50,10 70,80 25,85 18,42 50,30" fill="rgba(139, 92, 246, 0.2)" stroke="var(--primary-purple)" stroke-width="2" />
                                </svg>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- active weaknesses nodes list -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Academic Remediation Queue</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                        <p class="cnm-text-body" style="color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                        <p class="cnm-text-body" style="color: var(--primary-emerald); font-weight: 600; margin-bottom: 4px;">Radar Sweep Clean</p>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $weakness): ?>
                                    <?php
                                        $severity = $weakness['severity'] ?? 'Medium';
                                        $color = 'var(--text-muted)';
                                        $borderAccent = 'var(--border-color)';
                                        if ($severity === 'Critical' || $severity === 'High') {
                                            $color = 'var(--color-danger)';
                                            $borderAccent = 'rgba(255, 77, 79, 0.15)';
                                        } elseif ($severity === 'Medium') {
                                            $color = 'var(--color-warning)';
                                            $borderAccent = 'rgba(245, 158, 11, 0.15)';
                                        }
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 18px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div>
                                            <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-bottom: 0;"><?php echo esc_html($weakness['sub_topic_name'] ?? ''); ?></p>
                                            <p class="cnm-label-small" style="font-size: 11px; margin-top: 4px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html(($weakness['subject_name'] ?? '') . ' > ' . ($weakness['topic_name'] ?? '')); ?></p>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 24px;">
                                            <div style="text-align: right;">
                                                <span class="cnm-label-small">Node Gravity</span>
                                                <p style="font-size: 13px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($weakness['gravity'] ?? 0); ?> / 10</p>
                                            </div>
                                            <div style="text-align: right; min-width: 80px;">
                                                <span class="cnm-label-small">Gaps Severity</span>
                                                <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($severity); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Improvement Recommendations (dynamically generated from active weaknesses) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Improvement Recommendations</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--primary-emerald); font-weight: 600;">No active gaps to remediate. Keep your streak going.</p>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $index => $w): ?>
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005); display: flex; flex-direction: column; gap: 6px;">
                                        <span class="cnm-label-small" style="color: var(--primary-gold);">Remediation Step <?php echo $index + 1; ?></span>
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-primary); line-height: 1.5; font-weight: 600;">Resolve <?php echo esc_html($w['subject_name'] ?? ''); ?> &rsaquo; <?php echo esc_html($w['sub_topic_name'] ?? ''); ?> diagnostic node gaps</p>
                                        <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0; color: var(--text-secondary); margin-top: 2px;">Severity: <?php echo esc_html($w['severity'] ?? 'Medium'); ?> &mdash; Node Gravity: <?php echo esc_html($w['gravity'] ?? 0); ?>/10. Completing focused practice sessions on this sub-topic will help unlock your potential rank upgrade.</p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- REWIRE Page: Mission Launch Command Center -->
            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/mission-launch', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Mission Launch requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This daily execution command center is part of the REWIRE cognitive and psychological conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Win Vault -->
            <div class="cnm-content-page" id="page-win-vault" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/win-vault', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Victory Vault requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This evidence repository is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>


            <!-- REWIRE Page: Identity Audit™ -->
            <div class="cnm-content-page" id="page-identity-audit" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/identity-audit', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Identity Audit requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This self-concept diagnostic tool is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Bug Tracker Software Issue Engine -->
            <div class="cnm-content-page" id="page-rewire-bugs" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/bug-tracker', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Bug Tracker requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This behavioral barrier diagnostic system is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Power Zone Mental OS -->
            <div class="cnm-content-page" id="page-rewire-power-zone" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/power-zone', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Power Zone requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This state-regulation mental OS is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Reset Engine Mental Recovery Room -->
            <div class="cnm-content-page" id="page-rewire-reset" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/reset-engine', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Reset Engine requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This mental recovery room and somatic reset tool is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Operator Profile Identity Dashboard -->
            <div class="cnm-content-page" id="page-rewire-operator" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/operator-profile', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Operator Profile requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This self-regulation profile and readiness telemetry dashboard is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Progress Radar Growth Intelligence -->
            <div class="cnm-content-page" id="page-rewire-radar" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Progress Overview
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/progress-radar', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Progress Radar requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This effort distribution and focus telemetry system is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}">Back to Progress</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Emergency Mode Momentum Protection System -->
            <div class="cnm-content-page" id="page-rewire-emergency" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/emergency-mode', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Emergency Mode requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This momentum protection protocol is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>


            <!-- RISE Page -->
            <div class="cnm-content-page" id="page-rise" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to My Programs
                        </a>
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            Support &nearr;
                        </a>
                    </div>
                <?php
                global $wpdb;
                $table_rise = $wpdb->prefix . 'cnm_rise_logs';
                $today_date = date('Y-m-d');
                $has_completed_rise_today = false;
                $today_rise_entry = null;

                try {
                    $today_rise_entry = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM {$table_rise} WHERE student_id = %d AND logged_date = %s LIMIT 1",
                        $dto->studentId,
                        $today_date
                    ));
                    if ($today_rise_entry) {
                        $has_completed_rise_today = true;
                    }
                } catch (\Exception $e) {
                    error_log("Failed to query RISE completion: " . $e->getMessage());
                }
                ?>

                <div class="cnm-cards-grid" style="grid-template-columns: repeat(3, 1fr); gap: 24px; width: 100%;">
                    
                    <!-- Section A. Progress Summary Card (span 2) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; display: flex; flex-direction: column; gap: 16px; justify-content: center; width: 100%;">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <div>
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px;">RISE Habit Compliance</h3>
                                <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">Track your daily routines and check off habits to build momentum.</p>
                            </div>
                            <div style="font-size: 32px; filter: drop-shadow(0 0 10px rgba(212,175,55,0.4));">🔥</div>
                        </div>

                        <!-- Progress Summary -->
                        <div style="margin-top: 8px; width: 100%;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span class="cnm-label-small" style="color: var(--text-primary);">Routines Completed</span>
                                <span id="rise-routines-ratio" class="cnm-label-small" style="color: var(--primary-gold); font-weight: 700;">
                                    <?php
                                    $completedCount = 0;
                                    if ($has_completed_rise_today && $today_rise_entry) {
                                        if ($today_rise_entry->morning_routine_completed) $completedCount++;
                                        if ($today_rise_entry->study_routine_completed) $completedCount++;
                                        if ($today_rise_entry->evening_routine_completed) $completedCount++;
                                    }
                                    echo $completedCount;
                                    ?> / 3 Routines Done
                                </span>
                            </div>
                            <div class="cnm-progress-bar" style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden; width: 100%;">
                                <div id="rise-progress-fill" class="cnm-progress-fill" style="width: <?php echo ($completedCount / 3) * 100; ?>%; background: var(--primary-gold); height: 100%; transition: width 0.3s ease;"></div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 16px; margin-top: 8px;">
                            <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->consistencyRate); ?>% Weekly Compliance</span>
                            <?php if ($dto->streakCount > 0): ?>
                                <span class="cnm-trend-indicator cnm-badge-gold">Streak Active</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section C. Streak Metrics Card (span 1) -->
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 12px; width: 100%;">
                        <span class="cnm-label-small">Current Consecutive Streak</span>
                        <div class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 40px; font-weight: 800; line-height: 1; margin: 4px 0;">
                            <?php echo esc_html($dto->streakCount); ?> Days
                        </div>
                        <p class="cnm-text-body" style="font-size: 11px; margin: 0; color: var(--text-secondary); line-height: 1.4;">
                            <?php echo $dto->freezeCardsLeft; ?> Streak Freezes left. Logs protect streaks from resets.
                        </p>
                    </div>

                    <!-- Daily Tracker Forms -->
                    <div style="grid-column: span 3; width: 100%;">
                        
                        <?php if ($has_completed_rise_today && $today_rise_entry): ?>
                            <!-- Completion State -->
                            <div class="cnm-card cnm-glass-card" style="padding: 40px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 20px; width: 100%;">
                                <div style="width: 70px; height: 70px; border-radius: 50%; background: rgba(16, 185, 129, 0.1); border: 2px solid var(--primary-emerald); display: flex; align-items: center; justify-content: center; box-shadow: 0 0 20px rgba(16, 185, 129, 0.2);">
                                    <svg viewBox="0 0 24 24" style="width: 36px; height: 36px; fill: var(--primary-emerald);">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 20px; font-weight: 800;">RISE Tracker Logged</h3>
                                    <p class="cnm-text-body" style="font-size: 14px; margin-top: 8px; color: var(--text-secondary);">Your daily preparation metrics for <?php echo esc_html($today_date); ?> have been saved.</p>
                                </div>

                                <div style="display: flex; gap: 16px; margin-top: 8px;">
                                    <button id="btn-toggle-rise-review" class="cnm-btn cnm-btn-secondary" style="font-size: 13px; height: 40px;">Review Checklist Log</button>
                                    <button id="btn-edit-rise" class="cnm-btn cnm-btn-primary" style="font-size: 13px; height: 40px;">Update Tracker</button>
                                </div>

                                <!-- Review Log Details -->
                                <div id="rise-log-review" style="display: none; width: 100%; border-top: 1px solid var(--border-color); padding-top: 24px; margin-top: 12px; text-align: left; flex-direction: column; gap: 20px;">
                                    <!-- Routines Checks -->
                                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; width: 100%;">
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Morning Routine</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->morning_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->morning_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Study Habits</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->study_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->study_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Evening Reflection</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->evening_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->evening_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Sliders Summary -->
                                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; width: 100%; border: 1px solid var(--border-color); padding: 20px; border-radius: var(--input-radius); background: rgba(0,0,0,0.15);">
                                        <div style="text-align: center;">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Confidence</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->confidence_score; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Readiness</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->self_reported_readiness; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Study Rating</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->study_performance_rating; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Manual Focus</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo number_format((float) $today_rise_entry->focus_hours_manual, 1); ?>h</p>
                                        </div>
                                    </div>

                                    <div>
                                        <span class="cnm-label-small">Preparation State</span>
                                        <p class="cnm-text-body" style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-top: 4px;"><?php echo esc_html($today_rise_entry->exam_state); ?></p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Form Wrapper -->
                        <div id="rise-form-card" class="cnm-card cnm-glass-card" style="padding: 28px; display: <?php echo $has_completed_rise_today ? 'none' : 'flex'; ?>; flex-direction: column; gap: 24px; width: 100%;">
                            <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 16px; width: 100%;">
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px; font-weight: 700;">RISE Daily Preparation Check-in</h3>
                                <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">Log checklist updates and state ratings for today's routines.</p>
                            </div>

                            <form id="rise-tracker-form" style="display: flex; flex-direction: column; gap: 24px; width: 100%;">
                                <!-- Checklist Sections (Grid) -->
                                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; width: 100%;">
                                    <!-- Morning Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Morning Routine</span>
                                            <input type="checkbox" id="morning_routine_completed" name="morning_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->morning_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Review daily study plan & tasks</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Organize study desk & clear clutter</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete morning mindfulness/breathing</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Study Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Study Habits</span>
                                            <input type="checkbox" id="study_routine_completed" name="study_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->study_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete at least 1 focus/Pomodoro block</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Block phone notifications & distractors</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Log academic practice quiz questions</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Evening Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Evening Reflection</span>
                                            <input type="checkbox" id="evening_routine_completed" name="evening_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->evening_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete daily REWIRE framing check-in</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Plan tomorrow's study syllabus schedule</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Clear study area and power down setup</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- State Ratings Form Controls -->
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; width: 100%;">
                                    
                                    <!-- Left Column: Sliders -->
                                    <div style="display: flex; flex-direction: column; gap: 20px; width: 100%;">
                                        <!-- Confidence Score -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="confidence_score" class="cnm-label-small" style="color: var(--text-primary);">Confidence Rating (1 - 10)</label>
                                                <span id="confidence_score_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->confidence_score : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="confidence_score" name="confidence_score" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->confidence_score : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>

                                        <!-- Self Reported Readiness -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="self_reported_readiness" class="cnm-label-small" style="color: var(--text-primary);">Readiness Rating (1 - 10)</label>
                                                <span id="self_reported_readiness_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->self_reported_readiness : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="self_reported_readiness" name="self_reported_readiness" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->self_reported_readiness : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>

                                        <!-- Study Performance Rating -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="study_performance_rating" class="cnm-label-small" style="color: var(--text-primary);">Study Performance Rating (1 - 10)</label>
                                                <span id="study_performance_rating_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->study_performance_rating : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="study_performance_rating" name="study_performance_rating" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->study_performance_rating : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>
                                    </div>

                                    <!-- Right Column: Focus Hours & Exam State -->
                                    <div style="display: flex; flex-direction: column; gap: 20px; width: 100%;">
                                        <!-- Focus Hours -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <label for="focus_hours_manual" class="cnm-label-small" style="color: var(--text-primary);">Manual Focus Session (Hours)</label>
                                            <input type="number" id="focus_hours_manual" name="focus_hours_manual" min="0" max="24" step="0.1" value="<?php echo $has_completed_rise_today ? number_format((float)$today_rise_entry->focus_hours_manual, 1) : '1.0'; ?>" class="cnm-input" style="background: rgba(0,0,0,0.2);" required>
                                        </div>

                                        <!-- Exam State -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <label for="exam_state" class="cnm-label-small" style="color: var(--text-primary);">Current Exam State / Status</label>
                                            <select id="exam_state" name="exam_state" class="cnm-input" style="background: rgba(0,0,0,0.2);" required>
                                                <?php
                                                $activeState = $has_completed_rise_today ? $today_rise_entry->exam_state : 'On Track';
                                                $states = ['Optimal', 'On Track', 'Needs Review', 'Struggling'];
                                                foreach ($states as $state) {
                                                    $selected = ($activeState === $state) ? 'selected' : '';
                                                    echo "<option value='{$state}' {$selected}>{$state}</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" id="rise-submit-btn" class="cnm-btn cnm-btn-primary" style="margin-top: 8px; width: 100%; font-size: 14px; font-weight: 700; height: 48px;">
                                    Save Daily Prep Tracker
                                </button>
                            </form>
                        </div>
                    </div>

                <!-- RISE Prep Log History Archive -->
                <div class="cnm-card cnm-glass-card" style="margin-top: 24px; width: 100%;">
                    <div class="cnm-card-header">
                        <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Routines History Logs Archive</h3>
                    </div>
                    <div id="rise-history-container" style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;"></div>
                    <div id="rise-history-pagination" style="display: none; padding-top: 12px; margin-top: 12px; border-top: 1px solid var(--border-color);"></div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', () => {
                // Range display bindings
                const formSliders = [
                    { input: 'confidence_score', display: 'confidence_score_val' },
                    { input: 'self_reported_readiness', display: 'self_reported_readiness_val' },
                    { input: 'study_performance_rating', display: 'study_performance_rating_val' }
                ];

                formSliders.forEach(s => {
                    const inp = document.getElementById(s.input);
                    const disp = document.getElementById(s.display);
                    if (inp && disp) {
                        inp.addEventListener('input', () => {
                            disp.textContent = inp.value;
                        });
                    }
                });

                // Toggles for reviews & edits
                const btnReview = document.getElementById('btn-toggle-rise-review');
                const reviewBox = document.getElementById('rise-log-review');
                const btnEdit = document.getElementById('btn-edit-rise');
                const formCard = document.getElementById('rise-form-card');

                if (btnReview && reviewBox) {
                    btnReview.addEventListener('click', () => {
                        if (reviewBox.style.display === 'none') {
                            reviewBox.style.display = 'flex';
                            btnReview.textContent = 'Hide Review';
                        } else {
                            reviewBox.style.display = 'none';
                            btnReview.textContent = 'Review Checklist Log';
                        }
                    });
                }

                if (btnEdit && formCard) {
                    btnEdit.addEventListener('click', () => {
                        formCard.style.display = 'flex';
                        btnEdit.style.display = 'none';
                    });
                }

                // Form Submit Handler
                const form = document.getElementById('rise-tracker-form');
                const submitBtn = document.getElementById('rise-submit-btn');

                if (form) {
                    form.addEventListener('submit', (e) => {
                        e.preventDefault();

                        const payload = {
                            confidence_score: parseInt(document.getElementById('confidence_score').value),
                            self_reported_readiness: parseInt(document.getElementById('self_reported_readiness').value),
                            exam_state: document.getElementById('exam_state').value,
                            study_performance_rating: parseInt(document.getElementById('study_performance_rating').value),
                            focus_hours_manual: parseFloat(document.getElementById('focus_hours_manual').value),
                            morning_routine_completed: document.getElementById('morning_routine_completed').checked ? 1 : 0,
                            study_routine_completed: document.getElementById('study_routine_completed').checked ? 1 : 0,
                            evening_routine_completed: document.getElementById('evening_routine_completed').checked ? 1 : 0,
                            student_id: <?php echo $dto->studentId; ?>,
                            logged_date: '<?php echo $today_date; ?>'
                        };

                        if (isNaN(payload.focus_hours_manual) || payload.focus_hours_manual < 0) {
                            alert('Please enter a valid amount of focus hours (0 or greater).');
                            return;
                        }

                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Synchronizing...';

                        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(res => res.json().then(data => {
                            if (!res.ok) throw new Error(data.error || 'Failed to submit RISE log.');
                            return data;
                        }))
                        .then(data => {
                            alert('RISE daily preparation tracker saved successfully!');
                            window.location.reload();
                        })
                        .catch(err => {
                            alert('Sync failure: ' + err.message);
                            submitBtn.disabled = false;
                            submitBtn.textContent = 'Save Daily Prep Tracker';
                        });
                    });
                }
            });
            </script>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Daily Preparation Tracker requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This daily routine tracking protocol is part of the RISE exam-readiness curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- RISE Card Page -->
            <div class="cnm-content-page" id="page-rise-card" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                            <a href="#practice" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('practice');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                                &larr; Back to Practice &amp; Tests
                            </a>
                            <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px;">
                                Support &rarr;
                            </a>
                        </div>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/card-generator', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">RISE Card Generator requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This personal pocket exam-day operating system is part of the RISE curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#practice" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('practice');return false;}">Back to Practice</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Study Planner Page -->
            <div class="cnm-content-page" id="page-study-planner" style="display:none;">
                <?php echo cnm_view('study-planner/index', [
                    'dto' => $dto,
                    'subjects' => $subjects ?? [],
                    'topics' => $topics ?? [],
                    'sub_topics' => $sub_topics ?? []
                ]); ?>
            </div>

            <!-- Log Test Result Page -->
            <div class="cnm-content-page" id="page-add-test" style="display:none;">
                <?php echo cnm_view('test-management/add-test', [
                    'dto' => $dto,
                    'student_id' => $dto->studentId,
                    'subjects' => $subjects ?? [],
                    'topics' => $topics ?? [],
                    'sub_topics' => $sub_topics ?? [],
                    'is_embedded' => true
                ]); ?>
            </div>

            <!-- Test History Page -->
            <div class="cnm-content-page" id="page-test-history" style="display:none;">
                <?php
                    $testRepo = cnm_app(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class);
                    $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
                    $historyList = $testService ? $testService->getStudentHistory($dto->studentId) : ($testRepo ? $testRepo->getHistory($dto->studentId) : []);
                    $testSummary = $testService ? $testService->getStudentSummary($dto->studentId) : (object)[
                        'totalTestsTaken' => 0,
                        'averagePercentage' => 0,
                        'highestScore' => 0,
                        'latestTestDate' => 'N/A'
                    ];
                    echo cnm_view('test-management/history', [
                        'dto' => $dto,
                        'history' => $historyList,
                        'summary' => $testSummary,
                        'is_embedded' => true
                    ]);
                ?>
            </div>

            <!-- Parent Dashboard Page -->
            <div class="cnm-content-page" id="page-parent-dashboard" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Readiness Summary -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 4px;">Parent Sponsor Workspace</h3>
                            <span class="cnm-label-small cnm-badge-gold">Sponsor View</span>
                        </div>
                        <p class="cnm-text-body">Currently monitoring: <strong><?php echo esc_html($dto->userName); ?></strong>
                        <?php
                        $parentTargetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($parentTargetExam): ?> (Syllabus domain: <?php echo esc_html($parentTargetExam); ?>)<?php endif; ?></p>
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 16px;">
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Readiness Score</span>
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-top: 4px; margin-bottom: 0; font-size: <?php echo $dto->readinessUnlocked ? '28px' : '13px'; ?>; line-height: 1.2;"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></p>
                            </div>
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Daily Checklist</span>
                                <?php
                                $completedCountParent = 0;
                                foreach ($dto->dailyMissions as $m) {
                                    if (!empty($m['is_completed'])) {
                                        $completedCountParent++;
                                    }
                                }
                                $totalMissionsParent = count($dto->dailyMissions);
                                ?>
                                <p class="cnm-stat-number" style="margin-top: 4px; margin-bottom: 0; color: var(--primary-gold);"><?php echo $completedCountParent; ?>/<?php echo $totalMissionsParent; ?> Done</p>
                            </div>
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Active Gaps</span>
                                <p class="cnm-stat-number" style="margin-top: 4px; margin-bottom: 0; color: var(--color-danger);"><?php echo count($dto->activeWeaknesses); ?> Nodes</p>
                            </div>
                        </div>
                    </div>

                    <!-- Progress trend -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Diagnostics Trajectory</h4>
                        <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-top: 8px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Current Predicted Band:</span>
                            <span class="cnm-label-small cnm-badge-purple" style="text-transform: none; letter-spacing:0; font-size:12px; font-weight:700;"><?php echo esc_html($dto->currentBand); ?></span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding-top: 12px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Upgrade trajectory:</span>
                            <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->predictedRankTrajectory); ?></span>
                        </div>
                    </div>

                    <!-- Weakness Summary -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Active Diagnostics Gaps</h4>
                        <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 8px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <p class="cnm-text-body" style="font-size:13px; color: var(--text-muted);">No diagnostics completed yet.</p>
                                <?php else: ?>
                                    <p class="cnm-text-body" style="font-size:13px; color: var(--primary-emerald);">All subject nodes optimal.</p>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $w): ?>
                                    <div style="display:flex; justify-content: space-between; font-size: 13px;">
                                        <span class="cnm-text-body" style="font-size:13px; color: var(--text-primary); font-weight: 600;"><?php echo esc_html($w['sub_topic_name']); ?></span>
                                        <span class="cnm-label-small" style="color: var(--color-danger); text-transform:none; letter-spacing:0; font-weight:700;">Gravity: <?php echo esc_html($w['gravity']); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Settings Page (Operator Hub & Preferences) -->
            <div class="cnm-content-page" id="page-settings" style="display:none;">
                <?php
                $meta_email_digests = get_user_meta($dto->studentId, 'cnm_settings_email_digests', true);
                $meta_sponsor_alerts = get_user_meta($dto->studentId, 'cnm_settings_sponsor_alerts', true);
                $meta_radar_alerts = get_user_meta($dto->studentId, 'cnm_settings_radar_alerts', true);
                $meta_mission_pings = get_user_meta($dto->studentId, 'cnm_settings_mission_pings', true);

                $checked_email_digests = ($meta_email_digests !== '') ? (int)$meta_email_digests : 1;
                $checked_sponsor_alerts = ($meta_sponsor_alerts !== '') ? (int)$meta_sponsor_alerts : 1;
                $checked_radar_alerts = ($meta_radar_alerts !== '') ? (int)$meta_radar_alerts : 1;
                $checked_mission_pings = ($meta_mission_pings !== '') ? (int)$meta_mission_pings : 0;

                $examTargetDateLabel = $isNeet ? 'NEET UG · May Target Window' : 'JEE Main / Adv · Jan–May Target Window';
                ?>
                <div class="cnm-operator-settings-hero">
                    <div>
                        <div class="eyebrow" style="color:#F2B84B; font-weight:800;">OPERATOR PROFILE &amp; WORKSPACE PREFERENCES</div>
                        <h1 style="margin:6px 0 6px; color:#F4F7FC;">Operator Settings Hub</h1>
                        <p style="margin:0; color:#BBC7D8;">Configure your student identity, North-Star exam target, RECONNECT playback speed, Dopamine HUD audio feedback, and notification cadence.</p>
                    </div>
                    <div class="cnm-operator-countdown-badge" id="cnmSettingsExamCountdown">
                        <span class="cnm-operator-countdown-kicker">NORTH-STAR EXAM WINDOW</span>
                        <strong><?php echo esc_html($targetExamLabel); ?> · <?php echo esc_html($dreamCollege); ?></strong>
                        <small><?php echo esc_html($examTargetDateLabel); ?> · Target AIR &le; <?php echo (int) $targetAirGoal; ?></small>
                    </div>
                </div>

                <!-- Operator Experience Panel (Synced with Dopamine HUD & RECONNECT LocalStorage) -->
                <div class="cnm-operator-prefs-panel" id="cnmOperatorPrefsPanel" role="region" aria-label="Operator Workspace Experience Preferences">
                    <div class="cnm-operator-pref-card">
                        <div>
                            <span class="cnm-operator-pref-kicker">🎯 DREAM TARGET &amp; NORTH STAR</span>
                            <strong><?php echo esc_html($dreamCollege); ?> · AIR &le; <?php echo (int) $targetAirGoal; ?></strong>
                            <p>Customize your dream institute, target AIR threshold, or study vibe mode.</p>
                        </div>
                        <button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmSettingsOpenDreamTargetBtn">Customize Target &rarr;</button>
                    </div>

                    <div class="cnm-operator-pref-card">
                        <div>
                            <span class="cnm-operator-pref-kicker">🔊 DOPAMINE SOUND FX</span>
                            <strong>WebAudio Tactile Chimes</strong>
                            <p>Play crisp synthesized chord chimes on mission completion, XP gain, and recall streaks.</p>
                        </div>
                        <button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmSettingsSoundFxToggle" aria-pressed="true">🔊 Sound FX: ON</button>
                    </div>

                    <div class="cnm-operator-pref-card">
                        <div>
                            <span class="cnm-operator-pref-kicker">⚡ DEFAULT LECTURE PLAYBACK SPEED</span>
                            <strong>RECONNECT Video Player Speed</strong>
                            <p>Automatically applied when opening syllabus lectures in RECONNECT.</p>
                        </div>
                        <div class="cnm-operator-speed-pills" id="cnmSettingsPlaybackSpeedBar" role="group" aria-label="Default Lecture Playback Speed">
                            <button type="button" class="cnm-operator-speed-pill" data-playback-speed="1">1x</button>
                            <button type="button" class="cnm-operator-speed-pill" data-playback-speed="1.25">1.25x</button>
                            <button type="button" class="cnm-operator-speed-pill" data-playback-speed="1.5">1.5x</button>
                            <button type="button" class="cnm-operator-speed-pill" data-playback-speed="1.75">1.75x</button>
                            <button type="button" class="cnm-operator-speed-pill" data-playback-speed="2">2x</button>
                        </div>
                    </div>
                </div>

                <form id="cnm-settings-form" style="width: 100%;">
                    <div class="cnm-cards-grid cnm-settings-cards-grid">
                        
                        <!-- Profile section -->
                        <div class="cnm-card cnm-glass-card cnm-settings-span-2" style="width: 100%;">
                            <div class="cnm-card-header">
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Student Profile Settings</h3>
                            </div>
                            <div class="cnm-settings-two-col" style="width: 100%;">
                                <div>
                                    <span class="cnm-label-small">Full Name</span>
                                    <input id="settings_display_name" class="cnm-input" type="text" value="<?php echo esc_attr($dto->userName); ?>" style="margin-top: 6px;" required>
                                </div>
                                <div>
                                    <span class="cnm-label-small">Target Exam Syllabus</span>
                                    <input class="cnm-input" type="text" readonly value="<?php echo esc_attr(get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: $targetExamLabel); ?>" style="margin-top: 6px; background: rgba(0,0,0,0.1); cursor:not-allowed;">
                                </div>
                            </div>
                        </div>

                        <!-- Preferences Section -->
                        <div class="cnm-card cnm-glass-card">
                            <h4 class="cnm-title-section cnm-text-gradient">Daily digest updates</h4>
                            <label class="cnm-settings-toggle-row" for="settings_email_digests">
                                <span class="cnm-text-body" style="font-size: 14px;">Email progress digests</span>
                                <input id="settings_email_digests" type="checkbox" <?php checked($checked_email_digests, 1); ?> style="accent-color: var(--primary-gold); width: 18px; height: 18px;">
                            </label>
                            <label class="cnm-settings-toggle-row cnm-settings-toggle-row--bordered" for="settings_sponsor_alerts">
                                <span class="cnm-text-body" style="font-size: 14px;">Sponsor updates alerts</span>
                                <input id="settings_sponsor_alerts" type="checkbox" <?php checked($checked_sponsor_alerts, 1); ?> style="accent-color: var(--primary-gold); width: 18px; height: 18px;">
                            </label>
                        </div>

                        <!-- Notification settings -->
                        <div class="cnm-card cnm-glass-card">
                            <h4 class="cnm-title-section cnm-text-gradient">Notification Toggles</h4>
                            <label class="cnm-settings-toggle-row" for="settings_radar_alerts">
                                <span class="cnm-text-body" style="font-size: 14px;">Weakness radar sweeps alerts</span>
                                <input id="settings_radar_alerts" type="checkbox" <?php checked($checked_radar_alerts, 1); ?> style="accent-color: var(--primary-gold); width: 18px; height: 18px;">
                            </label>
                            <label class="cnm-settings-toggle-row cnm-settings-toggle-row--bordered" for="settings_mission_pings">
                                <span class="cnm-text-body" style="font-size: 14px;">Missions reminder pings</span>
                                <input id="settings_mission_pings" type="checkbox" <?php checked($checked_mission_pings, 1); ?> style="accent-color: var(--primary-gold); width: 18px; height: 18px;">
                            </label>
                        </div>

                        <!-- Save Action Button -->
                        <div class="cnm-settings-span-2" style="display: flex; justify-content: flex-end; width: 100%; margin-top: 12px;">
                            <button type="submit" class="cnm-btn cnm-btn-primary" style="padding: 10px 24px; font-size: 14px; font-weight: 600;">Save Changes</button>
                        </div>
                    </div>
                </form>
            </div>
            <script>
            /* Early capture-phase SPA sub-pane router (#profile-settings, #settings, #add-test, #test-history, #learn, #practice, #support, #doubts) */
            (function() {
                var rawInitHash = String(window.location.hash || '').trim();
                window.__cnmInitialSettingsHash = rawInitHash;

                var ROUTE_MAP = {
                    'today': { pageId: 'page-today', hash: '#today', bc: 'Workspace / Today' },
                    'learn': { pageId: 'page-learn', hash: '#learn', bc: 'Workspace / Learn' },
                    'practice': { pageId: 'page-practice', hash: '#practice', bc: 'Workspace / Practice & tests' },
                    'plan': { pageId: 'page-plan', hash: '#plan', bc: 'Workspace / Plan & revise' },
                    'progress': { pageId: 'page-progress', hash: '#progress', bc: 'Workspace / Progress' },
                    'support': { pageId: 'page-support', hash: '#support', bc: 'Workspace / Support' },
                    'doubts': { pageId: 'page-doubts', hash: '#doubts', bc: 'Workspace / My doubts' },
                    'programs': { pageId: 'page-programs', hash: '#programs', bc: 'Workspace / My programs' },
                    'revision': { pageId: 'page-revision', hash: '#revision', bc: 'Workspace / Plan & revise' },
                    'add-test': { pageId: 'page-add-test', hash: '#add-test', bc: 'Workspace / Practice & tests / Log Test Result', interceptAppJs: true },
                    'test-history': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History', interceptAppJs: true },
                    'test-analysis': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History', interceptAppJs: true },
                    'study-planner': { pageId: 'page-study-planner', hash: '#study-planner', bc: 'Workspace / Plan & revise / Study Planner', interceptAppJs: true },
                    'profile-settings': { pageId: 'page-settings', hash: '#profile-settings', bc: 'Workspace / Operator Settings', interceptAppJs: true },
                    'settings': { pageId: 'page-settings', hash: '#settings', bc: 'Workspace / Operator Settings', interceptAppJs: true }
                };

                function normalizeKey(val) {
                    return String(val || '').trim().replace(/^.*#/, '').toLowerCase();
                }

                // If initial hash is a route blocked by app.js ALLOWED_ROUTES, shield it before app.js DOMContentLoaded runs
                var initKey = normalizeKey(rawInitHash);
                if (ROUTE_MAP[initKey] && ROUTE_MAP[initKey].interceptAppJs && window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', window.location.pathname + window.location.search);
                }

                function activateSpaPane(routeVal) {
                    var key = normalizeKey(routeVal);
                    var cfg = ROUTE_MAP[key];
                    var pageId = cfg ? cfg.pageId : ('page-' + key);
                    var targetPage = document.getElementById(pageId);
                    if (!targetPage) return false;

                    document.querySelectorAll('.cnm-content-page').forEach(function(el) {
                        if (el.id === pageId) {
                            el.classList.add('active');
                            el.style.display = 'block';
                        } else {
                            el.classList.remove('active');
                            el.style.display = 'none';
                        }
                    });

                    var devPlaceholder = document.getElementById('cnm-dev-placeholder');
                    if (devPlaceholder) devPlaceholder.style.display = 'none';

                    var bc = document.getElementById('breadcrumb');
                    if (bc) {
                        bc.textContent = cfg ? cfg.bc : ('Workspace / ' + key.replace(/-/g, ' '));
                    }

                    var targetHash = cfg ? cfg.hash : ('#' + key);
                    if (window.location.hash !== targetHash && window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', targetHash);
                    }
                    window.scrollTo({ top: 0, behavior: 'instant' });
                    return true;
                }

                window.cnmActivateSpaPane = activateSpaPane;
                window.cnmNavigateTo = activateSpaPane;
                window.cnmActivateOperatorSettings = function(h) {
                    return activateSpaPane(h || '#profile-settings');
                };

                if (initKey && ROUTE_MAP[initKey]) {
                    document.addEventListener('DOMContentLoaded', function() {
                        setTimeout(function() { activateSpaPane(initKey); }, 0);
                        setTimeout(function() { activateSpaPane(initKey); }, 60);
                    });
                }

                window.addEventListener('hashchange', function(e) {
                    var k = normalizeKey(window.location.hash);
                    if (ROUTE_MAP[k] && ROUTE_MAP[k].interceptAppJs) {
                        e.stopImmediatePropagation();
                        activateSpaPane(k);
                    } else if (ROUTE_MAP[k]) {
                        setTimeout(function() { activateSpaPane(k); }, 0);
                    }
                }, true);

                document.addEventListener('click', function(e) {
                    var link = e.target && e.target.closest ? e.target.closest('a[href*="#"], [data-target]') : null;
                    if (!link) return;
                    var href = link.getAttribute('href') || '';
                    var dt = link.getAttribute('data-target') || '';
                    var k = '';
                    if (href.indexOf('#') !== -1) {
                        var pathPart = href.split('#')[0];
                        if (!pathPart || pathPart === window.location.pathname || pathPart.slice(-10) === '/dashboard') {
                            k = normalizeKey(href);
                        }
                    } else if (dt) {
                        k = normalizeKey(dt);
                    }
                    if (k && ROUTE_MAP[k] && ROUTE_MAP[k].interceptAppJs) {
                        if (document.getElementById(ROUTE_MAP[k].pageId)) {
                            e.preventDefault();
                            e.stopImmediatePropagation();
                            activateSpaPane(k);
                        }
                    }
                }, true);
            })();
            </script>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                window.cnmCompleteMission = function(missionSlot, missionTitle) {
                    fetch('/wp-json/cnm-dashboard/v1/dashboard/mission/complete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            mission_slot: missionSlot,
                            mission_title: missionTitle,
                            student_id: <?php echo $dto->studentId; ?>
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to mark mission as completed.');
                        return res.json();
                    })
                    .then(() => {
                        window.location.reload();
                    })
                    .catch(err => alert(err.message));
                };

                // Settings Form Submission
                const settingsForm = document.getElementById('cnm-settings-form');
                if (settingsForm) {
                    settingsForm.addEventListener('submit', function(e) {
                        e.preventDefault();

                        const displayName = document.getElementById('settings_display_name').value.trim();
                        const emailDigests = document.getElementById('settings_email_digests').checked ? 1 : 0;
                        const sponsorAlerts = document.getElementById('settings_sponsor_alerts').checked ? 1 : 0;
                        const radarAlerts = document.getElementById('settings_radar_alerts').checked ? 1 : 0;
                        const missionPings = document.getElementById('settings_mission_pings').checked ? 1 : 0;

                        if (!displayName) {
                            alert('Display name cannot be empty.');
                            return;
                        }

                        const payload = {
                            display_name: displayName,
                            cnm_settings_email_digests: emailDigests,
                            cnm_settings_sponsor_alerts: sponsorAlerts,
                            cnm_settings_radar_alerts: radarAlerts,
                            cnm_settings_mission_pings: missionPings,
                            student_id: <?php echo $dto->studentId; ?>
                        };

                        fetch('/wp-json/cnm-dashboard/v1/dashboard/settings', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(res => res.json().then(data => {
                            if (!res.ok) throw new Error(data.error || 'Server error occurred.');
                            return data;
                        }))
                        .then(data => {
                            alert('Settings updated successfully!');
                            window.location.reload();
                        })
                        .catch(err => {
                            alert('Failed to save settings: ' + err.message);
                        });
                    });
                }

                // Escape JS quotes helper
                function escapeJsOverview(str) {
                    return str ? str.replace(/'/g, "\\'").replace(/\n/g, "\\n").replace(/\r/g, "") : '';
                }

                // 1. Brain Dump History Loader
                window.cnmBrainDumpPageChange = function(page) {
                    loadBrainDumpHistory(page);
                };

                window.loadBrainDumpHistory = function(page = 1) {
                    const container = document.getElementById('braindump-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading reflection logs...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/braindump/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No reflection logs logged yet.</p>
                                </div>
                            `;
                            document.getElementById('braindump-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(dump => {
                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-purple);">${dump.logged_at}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-gold); margin-left: 12px;">Stress: ${dump.stress_level}</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="openEditBrainDump(${dump.dump_id}, '${escapeJsOverview(dump.reflection_text)}', '${dump.stress_level}')" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 13px;" title="Edit">✏️</button>
                                            <button onclick="deleteBrainDump(${dump.dump_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <p class="cnm-text-body" style="font-size: 14px; line-height: 1.5; color: var(--text-primary); margin: 0;">"${dump.reflection_text || ''}"</p>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('braindump-history-pagination', pag.current_page, pag.total_pages, 'cnmBrainDumpPageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.openEditBrainDump = function(id, text, stress) {
                    document.getElementById('edit-dump-id').value = id;
                    document.getElementById('edit-dump-text').value = text;
                    document.getElementById('edit-dump-stress').value = stress;
                    document.getElementById('editBrainDumpModal').style.display = 'flex';
                };

                window.closeEditBrainDumpModal = function() {
                    document.getElementById('editBrainDumpModal').style.display = 'none';
                };

                window.submitEditBrainDump = function() {
                    const id = document.getElementById('edit-dump-id').value;
                    const text = document.getElementById('edit-dump-text').value;
                    const stress = document.getElementById('edit-dump-stress').value;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/edit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            dump_id: id,
                            content: text,
                            stress_level: stress
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to update brain dump.');
                        return res.json();
                    })
                    .then(() => {
                        closeEditBrainDumpModal();
                        loadBrainDumpHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                window.deleteBrainDump = function(id) {
                    if (!confirm('Are you sure you want to delete this brain dump log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ dump_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete brain dump log.');
                        return res.json();
                    })
                    .then(() => {
                        loadBrainDumpHistory(1);
                    })
                    .catch(err => alert(err.message));
                };


                // 2. REWIRE History Loader
                window.cnmRewirePageChange = function(page) {
                    loadRewireHistory(page);
                };

                window.loadRewireHistory = function(page = 1) {
                    const container = document.getElementById('rewire-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading workouts...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/rewire/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No REWIRE workouts logged yet.</p>
                                </div>
                            `;
                            document.getElementById('rewire-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(row => {
                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">${row.logged_at}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-purple); margin-left: 12px;">Category: ${row.challenge_category}</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="openEditRewire(${row.log_id}, '${escapeJsOverview(row.challenge_category)}', '${escapeJsOverview(row.challenge_text)}', '${escapeJsOverview(row.fixed_thought)}', '${escapeJsOverview(row.growth_reframe)}', '${escapeJsOverview(row.action_plan)}')" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 13px;" title="Edit">✏️</button>
                                            <button onclick="deleteRewire(${row.log_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 4px; font-size: 13px;">
                                        <p style="margin: 0; color: var(--text-primary);"><strong>Challenge:</strong> "${row.challenge_text || ''}"</p>
                                        <p style="margin: 0; color: var(--primary-emerald);"><strong>Growth Reframe:</strong> "${row.growth_reframe || ''}"</p>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('rewire-history-pagination', pag.current_page, pag.total_pages, 'cnmRewirePageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.openEditRewire = function(id, category, challenge, fixed, growth, action) {
                    document.getElementById('edit-rewire-id').value = id;
                    document.getElementById('edit-rewire-category').value = category;
                    document.getElementById('edit-rewire-challenge').value = challenge;
                    document.getElementById('edit-rewire-fixed').value = fixed;
                    document.getElementById('edit-rewire-growth').value = growth;
                    document.getElementById('edit-rewire-action').value = action;
                    document.getElementById('editRewireModal').style.display = 'flex';
                };

                window.closeEditRewireModal = function() {
                    document.getElementById('editRewireModal').style.display = 'none';
                };

                window.submitEditRewire = function() {
                    const id = document.getElementById('edit-rewire-id').value;
                    const category = document.getElementById('edit-rewire-category').value;
                    const challenge = document.getElementById('edit-rewire-challenge').value;
                    const fixed = document.getElementById('edit-rewire-fixed').value;
                    const growth = document.getElementById('edit-rewire-growth').value;
                    const action = document.getElementById('edit-rewire-action').value;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rewire/edit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            log_id: id,
                            challenge_category: category,
                            challenge_text: challenge,
                            fixed_thought: fixed,
                            growth_reframe: growth,
                            action_plan: action
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to update Rewire log.');
                        return res.json();
                    })
                    .then(() => {
                        closeEditRewireModal();
                        loadRewireHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                window.deleteRewire = function(id) {
                    if (!confirm('Are you sure you want to delete this REWIRE log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rewire/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ log_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete rewire log.');
                        return res.json();
                    })
                    .then(() => {
                        loadRewireHistory(1);
                    })
                    .catch(err => alert(err.message));
                };


                // 3. RISE History Loader
                window.cnmRisePageChange = function(page) {
                    loadRiseHistory(page);
                };

                window.loadRiseHistory = function(page = 1) {
                    const container = document.getElementById('rise-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading prep logs...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/rise/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No RISE logs logged yet.</p>
                                </div>
                            `;
                            document.getElementById('rise-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(row => {
                            const morning = parseInt(row.morning_routine_completed) ? '✅ Done' : '❌ Missed';
                            const study = parseInt(row.study_routine_completed) ? '✅ Done' : '❌ Missed';
                            const evening = parseInt(row.evening_routine_completed) ? '✅ Done' : '❌ Missed';

                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">${row.logged_date}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-purple); margin-left: 12px;">Confidence: ${row.confidence_score}/10</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="deleteRise(${row.log_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; font-size: 12.5px; color: var(--text-secondary); margin-top: 4px;">
                                        <div>🌅 Morning: ${morning}</div>
                                        <div>📚 Study: ${study}</div>
                                        <div>🌃 Evening: ${evening}</div>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('rise-history-pagination', pag.current_page, pag.total_pages, 'cnmRisePageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.deleteRise = function(id) {
                    if (!confirm('Are you sure you want to delete this RISE log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rise/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ log_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete RISE log.');
                        return res.json();
                    })
                    .then(() => {
                        loadRiseHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                // Trigger Initial dynamic history renders on load
                loadBrainDumpHistory(1);
                loadRewireHistory(1);
                loadRiseHistory(1);

                // Helper to authoritatively update CNM Mentor Card DOM elements
                function updateCnmMentorCard(rec) {
                    if (!rec) return;
                    var mentorTitle = document.getElementById('mentorActionTitle');
                    var mentorReason = document.getElementById('mentorActionReason');
                    var mentorSignal = document.getElementById('mentorActionSignal');
                    var mentorTool = document.getElementById('mentorActionTool');
                    var mentorLink = document.getElementById('mentorActionLink');

                    if (mentorTitle && rec.action_title) mentorTitle.textContent = rec.action_title;
                    if (mentorReason && rec.reason) mentorReason.textContent = rec.reason;
                    if (mentorSignal && rec.supporting_signal) mentorSignal.textContent = 'Signal: ' + rec.supporting_signal;
                    if (mentorTool) {
                        if (rec.evidence_tool) {
                            mentorTool.textContent = 'Tool: ' + rec.evidence_tool;
                            mentorTool.style.display = 'inline-block';
                        } else {
                            mentorTool.style.display = 'none';
                        }
                    }
                    if (mentorLink) {
                        if (rec.action_url) mentorLink.href = rec.action_url;
                        if (rec.action_label) mentorLink.textContent = rec.action_label;
                    }
                }

                function getCnmKolkataDate() {
                    try {
                        var kolkataStr = new Intl.DateTimeFormat('en-CA', {
                            timeZone: 'Asia/Kolkata',
                            year: 'numeric',
                            month: '2-digit',
                            day: '2-digit'
                        }).format(new Date());
                        return kolkataStr;
                    } catch(e) {
                        var now = new Date();
                        var y = now.getFullYear();
                        var m = String(now.getMonth() + 1).padStart(2, '0');
                        var d = String(now.getDate()).padStart(2, '0');
                        return y + '-' + m + '-' + d;
                    }
                }

                var lastPlannerMap = null;

                function renderTodaysActionsFromPlanner(planner) {
                    if (!planner) return;
                    var todayStr = getCnmKolkataDate();
                    var todayData = planner[todayStr] || { blocks: [] };
                    var blocks = Array.isArray(todayData.blocks) ? todayData.blocks : [];

                    var summaryText = document.getElementById('todaysActionsSummaryText');
                    var badge = document.getElementById('todaysActionsBadge');
                    var list = document.getElementById('todaysActionsList');

                    var completed = 0;
                    var inProgress = 0;
                    var pending = 0;
                    blocks.forEach(function(b) {
                        var isDone = (b.status === 'Completed' || !!b.is_completed);
                        var isInProg = (!isDone && (b.status === 'In Progress' || b.status === 'Started'));
                        if (isDone) completed++;
                        else if (isInProg) inProgress++;
                        else pending++;
                    });

                    if (summaryText) {
                        if (blocks.length > 0) {
                            summaryText.style.display = 'block';
                            summaryText.textContent = blocks.length + " Mission(s) Today • " + completed + " Completed • " + inProgress + " In Progress • " + pending + " Pending";
                        } else {
                            summaryText.style.display = 'none';
                        }
                    }
                    if (badge) {
                        badge.textContent = blocks.length > 0 ? (blocks.length + " Today's Missions") : "No Mission Planned";
                    }
                    if (list) {
                        list.textContent = '';
                        if (blocks.length === 0) {
                            var emptyBox = document.createElement('div');
                            emptyBox.style.cssText = 'padding: 28px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.01);';

                            var emptyIcon = document.createElement('div');
                            emptyIcon.style.cssText = 'font-size: 24px; margin-bottom: 8px;';
                            emptyIcon.textContent = '📌';
                            emptyBox.appendChild(emptyIcon);

                            var emptyHeading = document.createElement('p');
                            emptyHeading.className = 'cnm-text-body';
                            emptyHeading.style.cssText = 'color: var(--text-primary); font-weight: 700; font-size: 15px; margin-bottom: 6px;';
                            emptyHeading.textContent = "No mission has been planned for today yet.";
                            emptyBox.appendChild(emptyHeading);

                            var emptyDesc = document.createElement('p');
                            emptyDesc.className = 'cnm-label-small';
                            emptyDesc.style.cssText = 'max-width: 500px; margin: 0 auto 12px auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;';
                            emptyDesc.textContent = "Open Weekly Power Planner and add today's mission. Once you save it, your selected mission will appear here automatically.";
                            emptyBox.appendChild(emptyDesc);

                            var emptyBadge = document.createElement('span');
                            emptyBadge.className = 'cnm-label-small';
                            emptyBadge.style.cssText = 'color: var(--text-muted); font-weight: 700; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 4px 14px; border-radius: 99px; display: inline-block;';
                            emptyBadge.textContent = "STATUS: WAITING FOR TODAY'S MISSION";
                            emptyBox.appendChild(emptyBadge);

                            list.appendChild(emptyBox);
                        } else {
                            blocks.forEach(function(b) {
                                var isDone = (b.status === 'Completed' || !!b.is_completed);
                                var isInProg = (!isDone && (b.status === 'In Progress' || b.status === 'Started'));
                                var icon = isDone ? '✓' : (isInProg ? '→' : '○');
                                var statusLabel = isDone ? 'COMPLETED' : (isInProg ? 'IN PROGRESS' : 'PENDING');
                                var statusBg = isDone ? 'rgba(16, 185, 129, 0.1)' : (isInProg ? 'rgba(212, 175, 55, 0.15)' : 'rgba(255, 255, 255, 0.04)');
                                var statusColor = isDone ? 'var(--primary-emerald)' : (isInProg ? 'var(--primary-gold)' : 'var(--text-muted)');
                                var borderAccent = isDone ? 'rgba(16, 185, 129, 0.25)' : (isInProg ? 'rgba(212, 175, 55, 0.25)' : 'var(--border-color)');
                                var subjName = b.subject || b.task_type || 'General';
                                var title = b.chapter || b.title || 'Planned Study Mission';
                                var desc = b.notes ? (' · ' + b.notes) : (b.duration ? (' · ' + b.duration + 'm') : '');

                                var itemCard = document.createElement('div');
                                itemCard.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; background: rgba(255,255,255,0.015); border: 1px solid ' + borderAccent + '; border-radius: var(--input-radius); width: 100%;';

                                var leftCol = document.createElement('div');
                                leftCol.style.cssText = 'display: flex; align-items: center; gap: 14px;';

                                var iconSpan = document.createElement('span');
                                iconSpan.style.cssText = 'font-size: 16px; font-weight: 800; color: ' + statusColor + '; width: 20px; text-align: center;';
                                iconSpan.textContent = icon;
                                leftCol.appendChild(iconSpan);

                                var textBlock = document.createElement('div');

                                var titleP = document.createElement('p');
                                titleP.className = 'cnm-text-body';
                                titleP.style.cssText = 'font-weight: 700; font-size: 14.5px; margin: 0; ' + (isDone ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);');
                                titleP.textContent = title;
                                textBlock.appendChild(titleP);

                                var descP = document.createElement('p');
                                descP.className = 'cnm-label-small';
                                descP.style.cssText = 'font-size: 11px; margin-top: 3px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);';
                                descP.textContent = subjName + desc;
                                textBlock.appendChild(descP);

                                leftCol.appendChild(textBlock);
                                itemCard.appendChild(leftCol);

                                var rightCol = document.createElement('div');
                                rightCol.style.cssText = 'text-align: right;';

                                var statusSpan = document.createElement('span');
                                statusSpan.className = 'cnm-label-small';
                                statusSpan.style.cssText = 'color: ' + statusColor + '; font-weight: 800; background: ' + statusBg + '; padding: 5px 14px; border-radius: 99px; display: inline-block; font-size: 11px;';
                                statusSpan.textContent = statusLabel;
                                rightCol.appendChild(statusSpan);

                                itemCard.appendChild(rightCol);
                                list.appendChild(itemCard);
                            });
                        }
                    }
                }

                function refreshMentorCard() {
                    fetch('/wp-json/cnm-dashboard/v1/dashboard/recommendation', {
                        headers: {
                            'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(function(res) { return res.ok ? res.json() : null; })
                    .then(function(data) {
                        if (data && data.success && data.next_best_action) {
                            updateCnmMentorCard(data.next_best_action);
                        }
                    })
                    .catch(function(err) {
                        console.warn('[Mentor Refresh Error]', err);
                    });
                }

                // Dynamically sync Section D (Today's Actions) & CNM Mentor Card when planner updates
                window.addEventListener('cnm:planner-updated', function(e) {
                    var planner = (e.detail && e.detail.planner) ? e.detail.planner : null;
                    if (planner) {
                        lastPlannerMap = planner;
                        renderTodaysActionsFromPlanner(planner);
                    }

                    // Authoritative Mentor Card refresh: use payload recommendation or fetch authoritative endpoint
                    if (e.detail && e.detail.next_best_action) {
                        updateCnmMentorCard(e.detail.next_best_action);
                    } else {
                        refreshMentorCard();
                    }
                });

                // Listen to SPA tab changes to ensure fresh UI when Dashboard tab is activated
                window.addEventListener('cnm:page:changed', function(e) {
                    if (e.detail && e.detail.targetId === 'dashboard') {
                        if (lastPlannerMap) {
                            renderTodaysActionsFromPlanner(lastPlannerMap);
                        }
                    }
                });
            });
            </script>
                    <!-- Edit Brain Dump Modal -->
                    <div id="editBrainDumpModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 480px; padding: 24px; box-sizing: border-box; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit Reflection Log</h3>
                            <input type="hidden" id="edit-dump-id">
                            
                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Stress Level</label>
                                <select id="edit-dump-stress" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; border-radius: var(--input-radius);">
                                    <option value="Low">Low Stress</option>
                                    <option value="Medium">Medium Stress</option>
                                    <option value="High">High Stress</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Reflection Text</label>
                                <textarea id="edit-dump-text" rows="4" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 10px; font-size: 13px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditBrainDumpModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditBrainDump()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
                            </div>
                        </div>
                    </div>

                    <!-- Edit Rewire Modal -->
                    <div id="editRewireModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 540px; padding: 24px; box-sizing: border-box; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px; overflow-y: auto; max-height: 90vh;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit REWIRE Workout</h3>
                            <input type="hidden" id="edit-rewire-id">
                            
                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Challenge Category</label>
                                <select id="edit-rewire-category" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; border-radius: var(--input-radius);">
                                    <option value="Academics">Academics & Subject Gaps</option>
                                    <option value="Time Management">Time Management & Procrastination</option>
                                    <option value="Motivation">Motivation & Burnout</option>
                                    <option value="Exam Prep">Exam Preparation & Mock Tests</option>
                                    <option value="Focus Sessions">Distractions during Focus Sessions</option>
                                    <option value="Other">Other Obstacle</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Challenge Description</label>
                                <textarea id="edit-rewire-challenge" rows="2" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Fixed Mindset Thought</label>
                                <textarea id="edit-rewire-fixed" rows="2" style="width: 100%; background: rgba(255, 77, 79, 0.03); border: 1px solid rgba(255, 77, 79, 0.2); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Growth Mindset Reframe</label>
                                <textarea id="edit-rewire-growth" rows="2" style="width: 100%; background: rgba(16, 185, 129, 0.03); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Direct Action Step</label>
                                <textarea id="edit-rewire-action" rows="2" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditRewireModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditRewire()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </main>
            
        <?php
$courseRepoInst = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\CourseRepository::class) : null;
$accCourses = ($courseRepoInst && !empty($dto->studentId)) ? $courseRepoInst->getAccessibleCourses((int)$dto->studentId) : [];
$coursesWithLessonsData = [];
if ($courseRepoInst && !empty($accCourses)) {
    foreach ($accCourses as $ac) {
        $outline = $courseRepoInst->getCourseForStudent((int)$ac['id'], (int)$dto->studentId);
        $lesList = [];
        if (!empty($outline['sections'])) {
            foreach ($outline['sections'] as $sec) {
                if (!empty($sec['lessons'])) {
                    foreach ($sec['lessons'] as $les) {
                        $lesList[] = ['id' => (int)$les['id'], 'title' => $les['title']];
                    }
                }
            }
        }
        if (!empty($outline['unsectioned_lessons'])) {
            foreach ($outline['unsectioned_lessons'] as $les) {
                $lesList[] = ['id' => (int)$les['id'], 'title' => $les['title']];
            }
        }
        if (!empty($lesList)) {
            $coursesWithLessonsData[] = [
                'id' => (int)$ac['id'],
                'title' => $ac['title'],
                'lessons' => $lesList,
            ];
        }
    }
}
?>
<script>
window.cnmCoursesWithLessons = <?php echo json_encode($coursesWithLessonsData); ?>;
</script>

        <!-- Reusable Modal Dialog -->
        <dialog id="dialog"></dialog>

        <!-- Live Feedback Toast Notification -->
        <div id="toast" role="status" aria-live="polite"></div>

        <!-- Student Workspace Footer -->
        <footer class="cnm-student-footer">
            <span>CNM SYSTEM LABS</span>
            <span>A little clearer. A step forward.</span>
            <span>Student OS · Connected Active Workspace</span>
        </footer>
</div>
        </div>

        <!-- Mobile Bottom Navigation Bar (Gen-Z Thumb Zone) -->
        <nav class="cnm-mobile-bottom-nav" aria-label="Mobile Navigation">
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-mob-nav-item active" id="cnmMobNavToday" aria-label="Today">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Today</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-mob-nav-item" id="cnmMobNavConcepts" aria-label="Concepts">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Concepts</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-mob-nav-item" id="cnmMobNavPractice" aria-label="Practice">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Practice</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-mob-nav-item" id="cnmMobNavDeepWork" aria-label="Deep Work">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Deep Work</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-mob-nav-item" id="cnmMobNavMindset" aria-label="Mindset">
                <span class="cnm-mob-nav-icon">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a8 8 0 0 0-8 8c0 3.31 2.02 6.16 4.9 7.37L9 22h6l.1-4.63C17.98 16.16 20 13.31 20 10a8 8 0 0 0-8-8z"/><line x1="9" y1="18" x2="15" y2="18"/></svg>
                </span>
                <span class="cnm-mob-nav-label">Mindset</span>
            </a>
        </nav>
        <script>
        (function() {
            function syncMobBottomNav() {
                var hash = window.location.hash;
                var todayBtn = document.getElementById('cnmMobNavToday');
                var conceptsBtn = document.getElementById('cnmMobNavConcepts');
                var practiceBtn = document.getElementById('cnmMobNavPractice');
                var deepWorkBtn = document.getElementById('cnmMobNavDeepWork');
                var mindsetBtn = document.getElementById('cnmMobNavMindset');
                if (!todayBtn) return;
                [todayBtn, conceptsBtn, practiceBtn, deepWorkBtn, mindsetBtn].forEach(function(el) {
                    if (el) el.classList.remove('active');
                });
                if (hash === '#courses' && conceptsBtn) {
                    conceptsBtn.classList.add('active');
                } else if (hash === '#practice' && practiceBtn) {
                    practiceBtn.classList.add('active');
                } else if ((hash === '#refocus' || hash === '#focus-blocks') && deepWorkBtn) {
                    deepWorkBtn.classList.add('active');
                } else if ((hash === '#rewire' || hash === '#support') && mindsetBtn) {
                    mindsetBtn.classList.add('active');
                } else if (todayBtn) {
                    todayBtn.classList.add('active');
                }
            }
            window.addEventListener('hashchange', syncMobBottomNav);
            document.addEventListener('DOMContentLoaded', syncMobBottomNav);
            syncMobBottomNav();
        })();
        </script>

        <script>
        (function() {
            'use strict';

            function setDrawerOpen(drawer, open) {
                if (!drawer) return;
                drawer.classList.toggle('is-open', !!open);
                var btn = drawer.querySelector('.cnm-progressive-drawer__toggle');
                if (btn) {
                    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                    var caret = btn.querySelector('.cnm-progressive-drawer__caret');
                    if (caret) {
                        caret.textContent = open ? 'Collapse \u25B4' : 'Expand \u25BE';
                    }
                }
            }

            function setBonusMovesOpen(open) {
                var list = document.getElementById('cnmTbMoves');
                var btn = document.getElementById('cnmTbBonusMovesToggle');
                if (!list || !btn) return;
                list.classList.toggle('is-all-moves-open', !!open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                var count = parseInt(btn.getAttribute('data-bonus-count') || '2', 10);
                var plural = count === 1 ? '' : 's';
                btn.textContent = open
                    ? ('Hide ' + count + ' optional bonus move' + plural + ' \u25B4')
                    : ('After #1: Show ' + count + ' optional bonus move' + plural + ' \u25BE');
            }

            document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var drawer = btn.closest('.cnm-progressive-drawer');
                    if (!drawer) return;
                    setDrawerOpen(drawer, !drawer.classList.contains('is-open'));
                });
            });

            var bonusBtn = document.getElementById('cnmTbBonusMovesToggle');
            if (bonusBtn) {
                bonusBtn.addEventListener('click', function() {
                    var list = document.getElementById('cnmTbMoves');
                    var isOpen = list ? list.classList.contains('is-all-moves-open') : false;
                    setBonusMovesOpen(!isOpen);
                });
            }

            var focusBtn = document.getElementById('cnmFocusViewToggle');
            if (focusBtn) {
                focusBtn.addEventListener('click', function() {
                    var allDrawers = Array.prototype.slice.call(document.querySelectorAll('.cnm-progressive-drawer'));
                    var list = document.getElementById('cnmTbMoves');
                    var bonusClosed = list ? !list.classList.contains('is-all-moves-open') : false;
                    var anyClosed = bonusClosed || allDrawers.some(function(d) { return !d.classList.contains('is-open'); });
                    allDrawers.forEach(function(d) { setDrawerOpen(d, anyClosed); });
                    setBonusMovesOpen(anyClosed);
                    focusBtn.classList.toggle('is-expanded', anyClosed);
                    focusBtn.setAttribute('aria-pressed', anyClosed ? 'false' : 'true');
                    focusBtn.textContent = anyClosed ? '\uD83D\uDCC2 All Tools Expanded' : '\uD83C\uDFAF Focus View: ON (1 Next Step)';
                });
            }

            // Preserve Move #1 .cnm-next-step-why-grid across async dopamine-hud.js re-hydrations of #cnmTbMoves
            var tbMovesList = document.getElementById('cnmTbMoves');
            var tbObserverActive = false;

            function buildWhyItem(variant, kickerText, bodyText) {
                var item = document.createElement('div');
                item.className = 'cnm-next-step-why-item cnm-next-step-why-item--' + variant;
                var kicker = document.createElement('span');
                kicker.className = 'cnm-next-step-why-kicker';
                kicker.textContent = kickerText;
                var p = document.createElement('p');
                p.className = 'cnm-next-step-why-text';
                p.textContent = bodyText;
                item.appendChild(kicker);
                item.appendChild(p);
                return item;
            }

            function ensurePrimaryMoveWhyGrid() {
                if (!tbMovesList || tbObserverActive) return;
                var primaryLi = tbMovesList.querySelector('li.cnm-tb-move.is-primary') || tbMovesList.querySelector('li.cnm-tb-move');
                if (!primaryLi) return;
                if (!primaryLi.classList.contains('is-primary')) {
                    primaryLi.classList.add('is-primary');
                }
                var body = primaryLi.querySelector('.cnm-tb-move-body');
                if (!body || body.querySelector('.cnm-next-step-why-grid')) return;

                tbObserverActive = true;
                try {
                    var reasonEl = body.querySelector('.cnm-tb-move-reason');
                    var roiEl = body.querySelector('.cnm-tb-roi');
                    var minsEl = body.querySelector('.cnm-tb-mins');
                    var reasonText = reasonEl ? reasonEl.textContent.trim() : '';
                    var roiText = roiEl ? roiEl.textContent.trim() : '';
                    var minsMatch = minsEl ? minsEl.textContent.match(/\d+/) : null;
                    var minsNum = minsMatch ? Math.max(10, parseInt(minsMatch[0], 10)) : 20;

                    var logicalText = (reasonText || 'Highest mark-recovery priority in your study plan today.') + (roiText ? (' \u00B7 ' + roiText) : '');
                    var emotionalText = '~' + minsNum + ' min \u00B7 Complete #1 first and today already counts as a win \u2014 zero guilt.';

                    var grid = document.createElement('div');
                    grid.className = 'cnm-next-step-why-grid';
                    grid.setAttribute('aria-label', 'Why this is your #1 move');
                    grid.appendChild(buildWhyItem('logical', 'Logical Why', logicalText));
                    grid.appendChild(buildWhyItem('emotional', 'Emotional Why', emotionalText));
                    body.appendChild(grid);

                    if (bonusBtn) {
                        var totalMoves = tbMovesList.querySelectorAll('li.cnm-tb-move').length;
                        var bonusCount = Math.max(0, totalMoves - 1);
                        bonusBtn.setAttribute('data-bonus-count', String(bonusCount));
                        bonusBtn.style.display = bonusCount > 0 ? '' : 'none';
                        if (bonusCount > 0) {
                            var isOpen = tbMovesList.classList.contains('is-all-moves-open');
                            var plural = bonusCount === 1 ? '' : 's';
                            bonusBtn.textContent = isOpen
                                ? ('Hide ' + bonusCount + ' optional bonus move' + plural + ' \u25B4')
                                : ('After #1: Show ' + bonusCount + ' optional bonus move' + plural + ' \u25BE');
                        }
                    }
                } finally {
                    tbObserverActive = false;
                }
            }

            if (tbMovesList && typeof MutationObserver === 'function') {
                var tbObserver = new MutationObserver(function() {
                    ensurePrimaryMoveWhyGrid();
                });
                tbObserver.observe(tbMovesList, { childList: true, subtree: false });
                ensurePrimaryMoveWhyGrid();
            }
        })();
        </script>

<!-- Universal Command Palette Component -->
<?php echo cnm_view('components/command-palette', ['dto' => $dto]); ?>

<!-- Beta Student Feedback Modal -->
<?php echo cnm_view('components/feedback-modal', ['dto' => $dto]); ?>

<?php
$dopamineHudJsDisk = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'assets/js/dopamine-hud.js')
    : (dirname(__DIR__, 2) . '/assets/js/dopamine-hud.js');
$dopamineHudJsVer = is_file($dopamineHudJsDisk) ? (string) filemtime($dopamineHudJsDisk) : '1.0.0';
$dopamineHudPluginFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$dopamineHudJsUrl = add_query_arg('ver', $dopamineHudJsVer, plugins_url('assets/js/dopamine-hud.js', $dopamineHudPluginFile));
?>
<script>
window.CNM_PULSE_CONFIG = <?php echo wp_json_encode([
    'restBase'        => esc_url_raw(rest_url('cnm-dashboard/v1')),
    'nonce'           => wp_create_nonce('wp_rest'),
    'isReadOnly'      => (bool) ($isParentObserver ?? false),
    'targetStudentId' => (int) ($targetStudentId ?? 0),
    'currentUserId'   => (int) get_current_user_id(),
]); ?>;
</script>
<script src="<?php echo esc_url($dopamineHudJsUrl); ?>" defer></script>
