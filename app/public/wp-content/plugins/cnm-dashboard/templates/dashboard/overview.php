<?php
/**
 * CNM Exam Prep - Student Dashboard Overview View Layout
 * Mapped to DashboardDTO View Model.
 */
?>
<div class="cnm-app-wrapper">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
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
                <button type="button" class="cnm-header-search-btn" id="cnmOpenCommandPalette" title="Search" aria-label="Search" style="display: inline-flex; align-items: center; gap: 8px; padding: 6px 14px; min-height: 44px; background: rgba(17, 26, 43, 0.85); border: 1px solid #23354E; border-radius: 8px; color: #8E9EB5; font-size: 13px; font-weight: 500; cursor: pointer; transition: all 0.15s ease;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <span>Search topics or tools...</span>
                </button>
                <?php if (!empty($switchedStudentId)): ?>
                    <span class="sample" style="color: var(--gold);">ADMIN PREVIEW &middot; <?php echo esc_html($dto->userName); ?></span>
                <?php else: ?>
                    <span class="sample cnm-header-target-tag" style="display: inline-flex; align-items: center; padding: 4px 10px; background: rgba(242, 184, 75, 0.12); border: 1px solid rgba(242, 184, 75, 0.3); border-radius: 6px; color: #F2B84B; font-size: 11px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase;">
                        <?php echo esc_html($targetExamLabel); ?>
                    </span>
                <?php endif; ?>
                <?php if (function_exists('cnm_render_mode_switcher_html')) { echo cnm_render_mode_switcher_html((int) ($targetStudentId ?? 0), 'header'); } ?>
                <?php if (function_exists('cnm_render_trial_header_pill_html')) { echo cnm_render_trial_header_pill_html((int) ($targetStudentId ?? 0)); } ?>
                <?php $cnmOverviewUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($targetStudentId ?? 0)) : 'en'; if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmOverviewUiLang, 'header'); } ?>
                <div class="cnm-header-dropdown" id="cnmHeaderProgramsDropdown">
                    <button type="button" class="cnm-header-programs-btn" id="cnmHeaderProgramsBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderProgramsMenu" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; min-height: 44px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 13px; font-weight: 600; cursor: pointer;">
                        <span>Programs</span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="cnm-header-dropdown-menu" id="cnmHeaderProgramsMenu" role="menu" hidden>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>"><span>Learn</span><span class="cnm-header-dropdown-item-sub">RECONNECT</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>"><span>Practice</span><span class="cnm-header-dropdown-item-sub">REINFORCE</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>"><span>Strategy</span><span class="cnm-header-dropdown-item-sub">REFOCUS</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>"><span>Mindset</span><span class="cnm-header-dropdown-item-sub">REWIRE</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>"><span>Exam Testing</span><span class="cnm-header-dropdown-item-sub">RISE</span></a>
                        <div class="cnm-header-dropdown-divider" role="separator"></div>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard#programs')); ?>"><span>All My Programs</span><span aria-hidden="true">&rarr;</span></a>
                    </div>
                </div>
                <div class="cnm-header-dropdown" id="cnmHeaderAccountDropdown">
                    <button type="button" class="cnm-header-account-btn" id="cnmHeaderAccountBtn" aria-haspopup="true" aria-expanded="false" aria-controls="cnmHeaderAccountMenu" aria-label="Profile" title="Profile" style="display: inline-flex; align-items: center; gap: 7px; padding: 5px 12px; min-height: 44px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #F4F7FC; font-size: 13px; font-weight: 600; cursor: pointer; flex-shrink: 0;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <span class="cnm-header-account-label">Profile</span>
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="cnm-header-dropdown-menu" id="cnmHeaderAccountMenu" role="menu" hidden>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile')); ?>"><span>My Profile &amp; Account</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>"><span>My 5R Programs &amp; Receipts</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/profile?tab=overview#cnmAccountOnboardingCard')); ?>"><span>6-Step Onboarding Progress</span></a>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(site_url('/dashboard/settings')); ?>"><span>Settings &amp; Preferences</span></a>
                        <div class="cnm-header-dropdown-divider" role="separator"></div>
                        <a class="cnm-header-dropdown-item" role="menuitem" href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>"><span>Sign Out</span></a>
                    </div>
                </div>
                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-header-signout-btn" aria-label="Sign Out" title="Sign Out" style="display: inline-flex; align-items: center; gap: 5px; padding: 6px 12px; min-height: 44px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 12px; font-weight: 600; text-decoration: none; flex-shrink: 0;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    <span>Sign Out</span>
                </a>
            </div>
        </header>

        <!-- Dynamic Content Body -->
        <main id="main-content" class="cnm-main-content" tabindex="-1">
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
            $smartMoveRoi = (string) ($smartMove['roi_marks_label'] ?? ($recoverableMarks > 0 ? ('+' . min(16, max(4, $recoverableMarks)) . ' Marks ROI') : '0 Marks Gap Logged'));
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
                : 'Priority Tasks';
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
                $ovCallsign = function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($targetStudentId) : 'Quantum_Scholar';
                $ovCleanFirst = trim((string) explode(' ', trim((string) preg_replace('/\([^)]*\)/', '', (string) ($dto->userName ?? 'Student'))))[0]) ?: 'Student';
                $ovXpInLevel = max(0, (int) ($xpBoost['xp_in_level'] ?? ($totalXpVal % 300)));
                $ovXpToNext = max(250, (int) ($xpBoost['xp_needed_for_level'] ?? (250 + max(0, $currentLevel - 1) * 50)));
                $ovXpPct = min(100, max(4, (int) round(($ovXpInLevel / max(1, $ovXpToNext)) * 100)));
                $ovStrokeDash = 163.36;
                $ovStrokeOffset = round($ovStrokeDash * (1 - ($ovXpPct / 100)), 2);
                $ovMultiplier = ($streakDays >= 30) ? '1.5x' : (($streakDays >= 14) ? '1.4x' : (($streakDays >= 7) ? '1.25x' : (($streakDays >= 3) ? '1.15x' : '1.0x')));
                $ovSubjectPower = is_array($pulseSnapshot['subject_power'] ?? null) ? $pulseSnapshot['subject_power'] : [
                    ['name' => 'Physics', 'ovr' => (int) $readinessPct],
                    ['name' => 'Chemistry', 'ovr' => (int) $readinessPct],
                    ['name' => $isNeet ? 'Biology' : 'Mathematics', 'ovr' => (int) $readinessPct],
                ];
                $ovLeagueSummary = is_array($pulseSnapshot['league_summary'] ?? null) ? $pulseSnapshot['league_summary'] : [];
                $ovLeagueLabel = (string) ($ovLeagueSummary['league_label'] ?? 'Bronze League');
                $ovLeagueRank = (int) ($ovLeagueSummary['rank'] ?? 0);
                $ovCohortUnlocked = !empty($ovLeagueSummary['cohort_unlocked']);
                $ovCohortActive = (int) ($ovLeagueSummary['active_cohort_size'] ?? 0);
                $ovCohortMin = (int) ($ovLeagueSummary['min_cohort_size'] ?? 30);
                $ovRankMomentum = (int) ($pulseSnapshot['xp_momentum_score'] ?? 0);

                // Visual Telemetry Hydration (strictly read-only on GET, safe fallback if engine method not loaded yet)
                $ovVisualTelemetry = [];
                $ovFallbackMomentum = [];
                try {
                    $ovXpEngineClass = '\\CNM\\Dashboard\\Services\\Gamification\\UnifiedXPEngine';
                    if (class_exists($ovXpEngineClass)) {
                        global $wpdb;
                        $ovXpEngine = new $ovXpEngineClass($wpdb);
                        if (method_exists($ovXpEngine, 'getVisualTelemetry')) {
                            $ovVisualTelemetry = (array) $ovXpEngine->getVisualTelemetry($targetStudentId, $isNeet);
                        } elseif (method_exists($ovXpEngine, 'computeBalancedMomentum')) {
                            $ovFallbackMomentum = (array) $ovXpEngine->computeBalancedMomentum($targetStudentId);
                        }
                    }
                } catch (\Throwable $e) {
                    $ovVisualTelemetry = [];
                }

                if (!empty($ovVisualTelemetry['subject_power']) && is_array($ovVisualTelemetry['subject_power'])) {
                    $ovSubjectPower = $ovVisualTelemetry['subject_power'];
                }

                // 14-Day XP Velocity (area-sparkline)
                $ovDailyXp14d = [];
                if (!empty($ovVisualTelemetry['daily_xp_14d']) && is_array($ovVisualTelemetry['daily_xp_14d'])) {
                    foreach ($ovVisualTelemetry['daily_xp_14d'] as $pt) {
                        if (!is_array($pt)) {
                            continue;
                        }
                        $ovDailyXp14d[] = [
                            'label' => (string) ($pt['label'] ?? ($pt['date'] ?? '')),
                            'value' => max(0, (int) ($pt['value'] ?? 0)),
                        ];
                    }
                }
                if (count($ovDailyXp14d) < 7) {
                    $ovDailyXp14d = [];
                    for ($dIdx = 13; $dIdx >= 0; $dIdx--) {
                        $ts = strtotime("-{$dIdx} days");
                        $ovDailyXp14d[] = [
                            'label' => function_exists('wp_date') ? wp_date('M j', $ts) : gmdate('M j', $ts),
                            'value' => 0,
                        ];
                    }
                }
                $ovTotal14dXp = isset($ovVisualTelemetry['total_14d_xp'])
                    ? max(0, (int) $ovVisualTelemetry['total_14d_xp'])
                    : array_sum(array_column($ovDailyXp14d, 'value'));
                $ovSparklinePayload = [
                    'points' => $ovDailyXp14d,
                    'unit'   => 'XP',
                    'accent' => 'gold',
                ];

                // 4-Pillar Study Balance Radar (spider-radar)
                $ovPillarRadarAxes = [];
                if (!empty($ovVisualTelemetry['pillar_radar']) && is_array($ovVisualTelemetry['pillar_radar'])) {
                    foreach ($ovVisualTelemetry['pillar_radar'] as $ax) {
                        if (!is_array($ax)) {
                            continue;
                        }
                        $ovPillarRadarAxes[] = [
                            'label'  => (string) ($ax['label'] ?? 'Pillar'),
                            'value'  => max(0, min(100, (int) ($ax['value'] ?? 0))),
                            'target' => max(10, min(100, (int) ($ax['target'] ?? 85))),
                        ];
                    }
                }
                if (count($ovPillarRadarAxes) < 4) {
                    $fbPillars = is_array($ovFallbackMomentum['pillars'] ?? null) ? $ovFallbackMomentum['pillars'] : [];
                    $ovPillarRadarAxes = [
                        ['label' => 'Learn',        'value' => max(0, min(100, (int) ($fbPillars['learn']['fill_pct'] ?? 0))),      'target' => 85],
                        ['label' => 'Practice',     'value' => max(0, min(100, (int) ($fbPillars['practice']['fill_pct'] ?? 0))),   'target' => 85],
                        ['label' => 'Focus & Plan', 'value' => max(0, min(100, (int) ($fbPillars['focus_plan']['fill_pct'] ?? 0))), 'target' => 85],
                        ['label' => 'Bugs & Mocks', 'value' => max(0, min(100, (int) ($fbPillars['bugs_mocks']['fill_pct'] ?? 0))), 'target' => 85],
                    ];
                }
                $ovRadarPayload = [
                    'axes'   => $ovPillarRadarAxes,
                    'accent' => 'cyan',
                ];

                // Rank Momentum Speedometer (radial-gauge)
                $ovMomentumGaugeVal = isset($ovVisualTelemetry['xp_momentum_score'])
                    ? max(0, min(100, (int) $ovVisualTelemetry['xp_momentum_score']))
                    : (isset($ovFallbackMomentum['xp_momentum_score'])
                        ? max(0, min(100, (int) $ovFallbackMomentum['xp_momentum_score']))
                        : max(0, min(100, $ovRankMomentum)));
                $ovMomentumSublabel = $ovMomentumGaugeVal >= 75
                    ? 'Peak Pace'
                    : ($ovMomentumGaugeVal >= 45 ? 'Strong Pace' : ($ovMomentumGaugeVal >= 15 ? 'Building Pace' : 'Warming Up'));
                $ovGaugePayload = [
                    'value'    => $ovMomentumGaugeVal,
                    'max'      => 100,
                    'label'    => 'Momentum',
                    'sublabel' => $ovMomentumSublabel,
                    'unit'     => '%',
                    'accent'   => 'gold',
                ];

                // 8-Week Consistency Flame Matrix (heatmap-grid: 56 days)
                $ovHeatmap56Days = [];
                if (!empty($ovVisualTelemetry['heatmap_56d']) && is_array($ovVisualTelemetry['heatmap_56d'])) {
                    foreach ($ovVisualTelemetry['heatmap_56d'] as $hd) {
                        if (!is_array($hd)) {
                            continue;
                        }
                        $ovHeatmap56Days[] = [
                            'date'  => (string) ($hd['date'] ?? ''),
                            'level' => max(0, min(4, (int) ($hd['level'] ?? 0))),
                            'xp'    => max(0, (int) ($hd['xp'] ?? 0)),
                            'mins'  => max(0, (int) ($hd['mins'] ?? 0)),
                        ];
                    }
                }
                if (count($ovHeatmap56Days) < 56) {
                    $ovHeatmap56Days = [];
                    foreach (array_slice($heatmap84d, -56) as $hd) {
                        $ovHeatmap56Days[] = [
                            'date'  => (string) ($hd['date'] ?? ''),
                            'level' => max(0, min(4, (int) ($hd['intensity_level'] ?? 0))),
                            'xp'    => max(0, (int) ($hd['xp'] ?? 0)),
                            'mins'  => max(0, (int) ($hd['focus_minutes'] ?? 0)),
                        ];
                    }
                }
                $ovActiveDays56 = 0;
                foreach ($ovHeatmap56Days as $hd) {
                    if (((int) ($hd['level'] ?? 0)) > 0 || ((int) ($hd['xp'] ?? 0)) > 0 || ((int) ($hd['mins'] ?? 0)) > 0) {
                        $ovActiveDays56++;
                    }
                }
                $ovHeatmapPayload = [
                    'days' => $ovHeatmap56Days,
                ];
                ?>
                <!-- VERSION 1: SIMPLE MODE CLEAN STUDY DESK HEADER -->
                <section class="cnm-simple-only" id="cnmSimpleStudyDeskHero" aria-label="Simple Study Desk">
                    <div class="cnm-simple-desk-banner">
                        <div>
                            <div class="cnm-simple-desk-banner__title">Calm Study Desk</div>
                            <p class="cnm-simple-desk-banner__sub" data-cnm-lex="today.subtitle">Your calm, straightforward study plan for today.</p>
                        </div>
                        <a href="<?php echo esc_url($smartMoveUrl); ?>" class="cnm-btn cnm-btn-primary" style="min-height: 44px; display: inline-flex; align-items: center; padding: 0 18px; border-radius: 10px; font-weight: 700; text-decoration: none;">Start Studying &rarr;</a>
                    </div>
                    <div class="cnm-simple-desk-quickrow" aria-label="Everyday study shortcuts">
                        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-simple-desk-tile">
                            <span class="cnm-simple-desk-tile__icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg></span>
                            <span><span class="cnm-simple-desk-tile__title">Learn</span><span class="cnm-simple-desk-tile__meta">Chapters &amp; video lessons</span></span>
                        </a>
                        <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-simple-desk-tile">
                            <span class="cnm-simple-desk-tile__icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span>
                            <span><span class="cnm-simple-desk-tile__title">Practice</span><span class="cnm-simple-desk-tile__meta">Solve topic questions</span></span>
                        </a>
                        <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs?tab=ledger')); ?>" class="cnm-simple-desk-tile">
                            <span class="cnm-simple-desk-tile__icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></span>
                            <span><span class="cnm-simple-desk-tile__title">Mistake Log</span><span class="cnm-simple-desk-tile__meta">Note &amp; revise wrong answers</span></span>
                        </a>
                        <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-simple-desk-tile">
                            <span class="cnm-simple-desk-tile__icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></span>
                            <span><span class="cnm-simple-desk-tile__title">Study Timer</span><span class="cnm-simple-desk-tile__meta">Focused 25m / 50m sessions</span></span>
                        </a>
                    </div>
                </section>

                <!-- VERSION 2: GAMIFIED RANK ARENA COCKPIT HUD -->
                <section class="cnm-gamified-only" id="cnmGamifiedCockpitHud" aria-label="Gamified Rank Arena HUD">
                    <div class="cnm-gamified-hud-strip">
                        <div class="cnm-hud-operator">
                            <div class="cnm-hud-level-ring" aria-label="<?php echo esc_attr('Operator Level ' . $currentLevel); ?>">
                                <svg viewBox="0 0 60 60" aria-hidden="true">
                                    <circle cx="30" cy="30" r="26" fill="none" stroke="rgba(148,163,184,0.22)" stroke-width="5"/>
                                    <circle cx="30" cy="30" r="26" fill="none" stroke="#F2B84B" stroke-width="5" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr((string) $ovStrokeDash); ?>" stroke-dashoffset="<?php echo esc_attr((string) $ovStrokeOffset); ?>"/>
                                </svg>
                                <div class="cnm-hud-level-ring__num">
                                    <span id="cnmHudLevelVal"><?php echo (int) $currentLevel; ?></span>
                                    <span class="cnm-hud-level-ring__lbl">LVL</span>
                                </div>
                            </div>
                            <div class="cnm-hud-operator__meta">
                                <div class="cnm-hud-operator__eyebrow">RANK ARENA · <?php echo esc_html($ovMultiplier); ?> STREAK MULTIPLIER</div>
                                <div class="cnm-hud-operator__name"><?php echo esc_html($ovCallsign); ?></div>
                                <div class="cnm-hud-xp-track" role="progressbar" aria-valuenow="<?php echo (int) $ovXpPct; ?>" aria-valuemin="0" aria-valuemax="100">
                                    <div class="cnm-hud-xp-fill" id="cnmHudXpBarFill" style="width: <?php echo (int) $ovXpPct; ?>%;"></div>
                                </div>
                                <div class="cnm-hud-xp-caption">
                                    <span id="cnmHudTotalXp"><?php echo esc_html(number_format($totalXpVal)); ?> Total XP</span>
                                    <span><?php echo esc_html($ovXpInLevel . ' / ' . $ovXpToNext . ' XP to LVL ' . ($currentLevel + 1)); ?></span>
                                </div>
                            </div>
                        </div>

                        <a href="<?php echo esc_url(site_url('/dashboard/arena')); ?>" class="cnm-hud-stat-card">
                            <span class="cnm-hud-stat-card__label">Weekly Cohort League</span>
                            <?php if ($ovCohortUnlocked): ?>
                                <span class="cnm-hud-stat-card__val"><?php echo $ovLeagueRank > 0 ? ('#' . $ovLeagueRank . ' · ' . esc_html($ovLeagueLabel)) : esc_html($ovLeagueLabel); ?></span>
                                <span class="cnm-hud-stat-card__sub">Open Arena &amp; Rival Board &rarr;</span>
                            <?php else: ?>
                                <span class="cnm-hud-stat-card__val"><?php echo esc_html($ovLeagueLabel); ?></span>
                                <span class="cnm-hud-stat-card__sub"><?php echo esc_html(sprintf('Unlocks at %d active students (%d/%d)', $ovCohortMin, $ovCohortActive, $ovCohortMin)); ?></span>
                            <?php endif; ?>
                        </a>

                        <a href="<?php echo esc_url(site_url('/dashboard/refocus/rank-snapshot')); ?>" class="cnm-hud-stat-card">
                            <span class="cnm-hud-stat-card__label">XP Rank Momentum &amp; Marks</span>
                            <span class="cnm-hud-stat-card__val"><?php echo (int) $ovMomentumGaugeVal; ?>/100 Momentum</span>
                            <span class="cnm-hud-stat-card__sub"><?php echo $recoverableMarks > 0 ? ('+' . (int) $recoverableMarks . ' Reclaimable Marks') : ('Streak: ' . (int) $streakDays . 'd Active'); ?></span>
                        </a>
                    </div>

                    <div class="cnm-subject-power-grid" aria-label="Subject Power Ratings">
                        <?php
                        $ovSubjectAccents = ['cyan', 'violet', 'emerald'];
                        foreach (array_values($ovSubjectPower) as $spIdx => $sp):
                            $spName = (string) ($sp['name'] ?? 'Subject');
                            $spOvr = max(0, min(100, (int) ($sp['ovr'] ?? 50)));
                            $spFocusMins = max(0, (int) ($sp['focus_minutes'] ?? 0));
                            $spAccent = $ovSubjectAccents[$spIdx % count($ovSubjectAccents)];
                            $spBarPayload = [
                                'value'    => $spOvr,
                                'max'      => 100,
                                'segments' => 12,
                                'label'    => $spFocusMins > 0 ? ($spFocusMins . 'm Focus (30d)') : 'Energy Charge',
                                'unit'     => 'OVR',
                                'accent'   => $spAccent,
                            ];
                        ?>
                            <div class="cnm-subject-power-card">
                                <div class="cnm-subject-power-card__top">
                                    <span class="cnm-subject-power-card__name"><?php echo esc_html($spName); ?> Power</span>
                                    <span class="cnm-subject-power-card__ovr"><?php echo (int) $spOvr; ?> <small style="font-size:10px;opacity:0.75;">OVR</small></span>
                                </div>
                                <div class="cnm-gchart-mount"
                                     data-cnm-chart="segmented-xp-bar"
                                     data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($spBarPayload)); ?>"
                                     aria-label="<?php echo esc_attr($spName . ' Power ' . $spOvr . ' out of 100 OVR'); ?>">
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Gamified Analytics Deck (Strictly Gamified Mode Only) -->
                    <div class="cnm-gchart-grid cnm-gamified-only" id="cnmGamifiedOverviewCharts" aria-label="Gamified Analytics Deck">
                        <div class="cnm-gchart-card cnm-gamified-only">
                            <div class="cnm-gchart-head">
                                <span class="cnm-gchart-eyebrow">14-DAY XP VELOCITY</span>
                                <span class="cnm-gchart-badge">+<?php echo esc_html(number_format($ovTotal14dXp)); ?> XP</span>
                            </div>
                            <div class="cnm-gchart-mount"
                                 data-cnm-chart="area-sparkline"
                                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovSparklinePayload)); ?>"
                                 aria-label="14-Day XP Velocity Chart">
                            </div>
                        </div>

                        <div class="cnm-gchart-card cnm-gamified-only">
                            <div class="cnm-gchart-head">
                                <span class="cnm-gchart-eyebrow">4-PILLAR STUDY BALANCE</span>
                                <span class="cnm-gchart-badge">Target 85%</span>
                            </div>
                            <div class="cnm-gchart-mount"
                                 data-cnm-chart="spider-radar"
                                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovRadarPayload)); ?>"
                                 aria-label="4-Pillar Study Balance Radar">
                            </div>
                        </div>

                        <div class="cnm-gchart-card cnm-gamified-only">
                            <div class="cnm-gchart-head">
                                <span class="cnm-gchart-eyebrow">RANK MOMENTUM SPEEDOMETER</span>
                                <span class="cnm-gchart-badge"><?php echo (int) $ovMomentumGaugeVal; ?>/100</span>
                            </div>
                            <div class="cnm-gchart-mount"
                                 data-cnm-chart="radial-gauge"
                                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovGaugePayload)); ?>"
                                 aria-label="Rank Momentum Speedometer Gauge">
                            </div>
                        </div>

                        <div class="cnm-gchart-card cnm-gamified-only">
                            <div class="cnm-gchart-head">
                                <span class="cnm-gchart-eyebrow">8-WEEK CONSISTENCY MATRIX</span>
                                <span class="cnm-gchart-badge"><?php echo (int) $ovActiveDays56; ?> / 56 Active Days</span>
                            </div>
                            <div class="cnm-gchart-mount"
                                 data-cnm-chart="heatmap-grid"
                                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($ovHeatmapPayload)); ?>"
                                 aria-label="8-Week Consistency Flame Matrix">
                            </div>
                        </div>
                    </div>
                </section>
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
                    $tbTrendLabel = 'Getting Started';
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
                <?php
                $cleanGreetingName = trim((string) ($greetingName ?? ''));
                $isGenericGreeting = ($cleanGreetingName === '' || stripos($cleanGreetingName, 'Demo') === 0 || strcasecmp($cleanGreetingName, 'Student') === 0);
                $todayHeadingText  = $isGenericGreeting ? "Today's Study Plan" : ('Hello, ' . $cleanGreetingName . '.');
                $todayPlannedCount = count((array) ($dto->todayPlannedTasks ?? []));
                $todayDueRevCount  = count((array) ($dto->dueReviewItems ?? []));
                $todaySubText      = ($todayPlannedCount > 0 || $todayDueRevCount > 0)
                    ? ($todayPlannedCount . ' planned ' . ($todayPlannedCount === 1 ? 'task' : 'tasks') . ' · ' . $todayDueRevCount . ' due for revision')
                    : 'Pick a topic or schedule a study block below.';
                ?>
                <div class="title-row cnm-today-title-row">
                    <div>
                        <div class="eyebrow"><?php echo $isFirstUse ? 'GETTING STARTED' : "TODAY'S PLAN"; ?></div>
                        <h1><?php echo esc_html($todayHeadingText); ?></h1>
                        <p><?php echo esc_html($todaySubText); ?></p>
                    </div>
                    <div class="cnm-today-header-controls">
                        <?php if (!$isParentObserver): ?>
                            <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-review')); ?>" id="cnmWeeklyReviewNudgePill" class="cnm-weekly-nudge-pill">Weekly Review &rarr;</a>
                        <?php endif; ?>
                        <div class="date" style="text-align: right;">
                            <?php echo esc_html($dto->configuredDateFormatted); ?>
                        </div>
                        <!-- Compact Inline Daily Study Pace Segmented Pill -->
                        <div class="cnm-vibe-inline-bar" id="cnmVibeModeBar" role="region" aria-label="Daily Study Pace">
                            <span class="sr" id="cnmActiveVibeBadge">
                                <?php echo $activeVibeMode === 'beast' ? 'High Focus' : ($activeVibeMode === 'mvd' ? 'Light Day' : 'Balanced'); ?>
                            </span>
                            <div class="cnm-vibe-pills-group" role="radiogroup" aria-label="Select Today's Study Pace">
                                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'beast' ? 'is-active' : ''; ?>" id="cnmVibeBeast" data-vibe-mode="beast" role="radio" aria-checked="<?php echo $activeVibeMode === 'beast' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span>High Focus</span>
                                </button>
                                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'flow' ? 'is-active' : ''; ?>" id="cnmVibeFlow" data-vibe-mode="flow" role="radio" aria-checked="<?php echo $activeVibeMode === 'flow' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span>Balanced</span>
                                </button>
                                <button type="button" class="cnm-vibe-pill <?php echo $activeVibeMode === 'mvd' ? 'is-active' : ''; ?>" id="cnmVibeMvd" data-vibe-mode="mvd" role="radio" aria-checked="<?php echo $activeVibeMode === 'mvd' ? 'true' : 'false'; ?>" <?php echo $isParentObserver ? 'disabled aria-disabled="true"' : ''; ?>>
                                    <span>Light Day</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if (!$isParentObserver && (int) ($streakDays ?? 0) === 0 && (int) ($activeDays28d ?? 0) > 0): ?>
                <section class="cnm-fresh-slate-banner" id="cnmFreshSlateBanner" aria-label="Welcome back">
                    <div class="cnm-fresh-slate-copy">
                        <span class="cnm-fresh-slate-eyebrow">WELCOME BACK</span>
                        <p class="cnm-fresh-slate-text">Start today with a short 15-minute light study block.</p>
                    </div>
                    <button type="button" class="btn primary" id="cnmFreshSlateMvdBtn" style="min-height: 44px; white-space: nowrap;">Start 15-Min Light Plan &rarr;</button>
                </section>
                <?php endif; ?>

                <?php
                $todayTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status((int) ($targetStudentId ?? 0)) : [];
                $todayTrialState = (string) ($todayTrial['state'] ?? '');
                if (!$isParentObserver && in_array($todayTrialState, ['eligible', 'active', 'expired'], true)): ?>
                <div class="cnm-today-trial-strip" id="cnmTodayTrialStrip" role="status">
                    <span>
                        <?php if ($todayTrialState === 'eligible'): ?>
                            Try starter tools across all 5 programs free for 7 days — no payment required today.
                        <?php elseif ($todayTrialState === 'active'): ?>
                            7-Day Free Trial active · <?php echo (int) ($todayTrial['days_remaining'] ?? 0); ?> days remaining.
                        <?php else: ?>
                            Your 7-day trial has ended — your saved progress is safe. Upgrade to Pro to keep editing.
                        <?php endif; ?>
                    </span>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <?php if ($todayTrialState === 'eligible'): ?>
                            <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="today_banner">Start 7-Day Free Trial</button><a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare Plans</a>
                        <?php else: ?>
                            <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-primary">Upgrade to Pro &rarr;</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Priority Tasks Hero Card -->
                <section class="cnm-tactical-briefing" id="cnmTacticalBriefingCard" aria-labelledby="cnmTbHeadline">
                    <div class="cnm-tb-head">
                        <div class="cnm-tb-head-copy">
                            <span class="cnm-tb-eyebrow">UP NEXT</span>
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
                                        <div class="cnm-tb-mvd-optional-hint">Optional</div>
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
                                <span></span>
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
                                    <div class="cnm-velocity-air" <?php echo ($isCalibrating || $rankSampleCount <= 0) ? 'style="font-size: 13.5px; font-weight: 600; color: #BBC7D8; line-height: 1.4;"' : ''; ?>>
                                        <?php if (!$isCalibrating && $rankSampleCount > 0 && stripos($projectedRank, 'AIR') === false && stripos($projectedRank, 'Estimate') === false): ?>AIR <?php endif; ?><strong id="cnmHudProjectedAir" data-calibrating="<?php echo ($isCalibrating || $rankSampleCount <= 0) ? '1' : '0'; ?>"><?php echo esc_html($projectedRank); ?></strong>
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
                                    <a class="cnm-mini-heatmap-link" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>" style="text-decoration:none;">Progress &amp; Wins &rarr;</a>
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
                                <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--cnm-refocus-border, #2B3B52); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                                    <span style="font-size: 13px; color: var(--cnm-refocus-text-secondary, #BBC7D8);">Doubts: <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" style="color: #93C5FD; text-decoration: underline;">Concept Doubts</a> &middot; <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>" style="color: #6EE7B7; text-decoration: underline;">Execution Doubts</a></span>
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

                <!-- Getting Started & Activation Checklist (Progressive Disclosure Drawer) -->
                <div class="cnm-progressive-drawer" id="cnmOnboardingChecklistDrawer" style="margin-top: 20px;">
                    <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmOnboardingChecklistDrawerBody" style="min-height: 44px;">
                        <span class="cnm-progressive-drawer__label">Getting Started Checklist &amp; Diagnostic Baseline</span>
                        <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#x25BE;</span>
                    </button>
                    <div class="cnm-progressive-drawer__body" id="cnmOnboardingChecklistDrawerBody">
                        <?php echo cnm_view('dashboard/onboarding-checklist-card', ['dto' => $dto]); ?>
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
                                <?php if (!$isParentObserver): ?>
                                <div class="cnm-batch-cap-bar" id="cnmRevBatchCapBar">
                                    <span>Calm revision pace: take 1 concept at a time — untouched items wait safely.</span>
                                    <button type="button" class="btn" id="cnmRevBatchCapToggle" aria-expanded="false" style="min-height: 44px; white-space: nowrap;">Focus on Top 5 Today (Calm Mode)</button>
                                </div>
                                <?php endif; ?>
                                <div class="cnm-due-queue-list is-batch-capped" style="display: flex; flex-direction: column; gap: 10px;" id="remainingQueueItemsInnerWrap">
                                    <?php foreach ($remainingItems as $rem): ?>
                                        <div class="task cnm-due-queue-item" data-item-uid="<?php echo esc_attr($rem['item_uid']); ?>" data-due-date="<?php echo esc_attr($rem['next_review_date']); ?>" style="padding: 12px 14px; background: var(--bg); border: 1px solid var(--line); border-radius: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                                            <div style="display: flex; gap: 10px; align-items: center; min-width: 0;">
                                                <span class="tag"><?php echo esc_html(strtoupper($rem['subject'])); ?></span>
                                                <div class="detail" style="min-width: 0;">
                                                    <strong><?php echo esc_html($rem['concept_title']); ?></strong>
                                                    <small style="display: block; color: var(--text-muted); font-size: 11px; margin-top: 2px;">
                                                        Ready to refresh (<?php echo esc_html($rem['next_review_date']); ?>) · <?php echo esc_html($rem['recall_prompt'] ?? 'Concept review'); ?>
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
                        <?php $isNeetDream = stripos((string) $cleanExamType, 'NEET') !== false; ?>
                        <div class="cnm-target-presets-row" aria-label="Quick Dream Target Presets">
                            <?php if ($isNeetDream): ?>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="AIIMS NEW DELHI (MBBS)" data-dream-air="50">AIIMS Delhi · MBBS</button>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="CMC VELLORE (MBBS)" data-dream-air="200">CMC Vellore · MBBS</button>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="JIPMER PUDUCHERRY (MBBS)" data-dream-air="300">JIPMER · MBBS</button>
                            <?php else: ?>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="IIT BOMBAY (CSE)" data-dream-air="60">IIT Bombay · CSE</button>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="IIT DELHI (MnC)" data-dream-air="300">IIT Delhi · MnC</button>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="IIT MADRAS (AI & DS)" data-dream-air="450">IIT Madras · AI</button>
                                <button type="button" class="cnm-target-preset-chip" data-dream-preset="1" data-dream-college="NIT TRICHY (CSE)" data-dream-air="1200">NIT Trichy · CSE</button>
                            <?php endif; ?>
                        </div>
                        <form id="cnmDreamTargetForm" class="cnm-target-customizer-form">
                            <input type="hidden" id="cnmTargetYearInput" name="target_year" value="<?php echo (int) $targetExamYear; ?>">
                            <input type="hidden" id="cnmTargetExamInput" name="exam_type" value="<?php echo esc_attr($cleanExamType); ?>">
                            <div class="cnm-target-field">
                                <label>Target Exam Track (Admission Verified)</label>
                                <div class="cnm-set-admission-item" style="padding: 9px 12px; flex-direction: row; align-items: center; justify-content: space-between;">
                                    <strong><?php echo esc_html($cleanExamType . ' ' . (int) $targetExamYear); ?></strong>
                                    <span class="cnm-set-lock-badge">🔒 Locked</span>
                                </div>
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
                        $visibleAccessibleCourses = array_values(array_filter(
                            $dto->accessibleCourses,
                            static fn($c): bool => !\CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow((array) $c)
                        ));
                        $titleCounts = array_count_values(array_map(fn($c) => trim(is_array($c) ? ($c['title'] ?? '') : ($c->title ?? '')), $visibleAccessibleCourses));
                        foreach (array_slice($visibleAccessibleCourses, 0, 6) as $crs): 
                            $crsId = is_array($crs) ? (int)($crs['id'] ?? 0) : (int)($crs->id ?? 0);
                            $rawTitle = trim((string) (is_array($crs) ? ($crs['title'] ?? 'Course') : ($crs->title ?? 'Course')));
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

            <!-- Hoisted Study Flex Card Modal (preserved for any flex-card triggers) -->
            <div class="cnm-flex-card-modal" id="cnmFlexCardModal" role="dialog" aria-modal="true" aria-labelledby="cnmFlexCardModalTitle" aria-hidden="true" hidden>
                <div class="cnm-flex-card-dialog">
                    <div class="cnm-flex-card-head">
                        <div>
                            <span class="cnm-rh-card-eyebrow" style="color: #F2B84B; margin-bottom: 2px;">SHAREABLE OPERATOR TELEMETRY &middot; ZERO PRIVATE NOTES</span>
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

            <!-- 7. SUPPORT & STUDY GUIDE HUB -->
            <div class="cnm-content-page" id="page-support">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">SUPPORT &amp; STUDY GUIDE</div>
                        <h1>How to Use Your 5R Study Tools</h1>
                        <p>Which program to use at each stage of study, plus quick tools when you hit a block.</p>
                    </div>
                </div>

                <!-- 2 In-Page Studio Tabs -->
                <div class="cnm-support-hub-tabs" id="cnmSupportHubTabs" role="tablist" aria-label="Support sections">
                    <button type="button"
                            id="supportTabBtnTutorial"
                            class="cnm-support-tab-btn is-active"
                            data-support-tab="tutorial"
                            role="tab"
                            aria-selected="true"
                            aria-controls="supportPaneTutorial"
                            style="min-height: 44px;">
                        <span>5R Study Sequence</span>
                    </button>
                    <button type="button"
                            id="supportTabBtnRelief"
                            class="cnm-support-tab-btn"
                            data-support-tab="relief"
                            role="tab"
                            aria-selected="false"
                            aria-controls="supportPaneRelief"
                            style="min-height: 44px;">
                        <span>Study Reset Tools</span>
                    </button>
                </div>

                <!-- PANE 1: 5R STUDY SEQUENCE -->
                <div id="supportPaneTutorial" role="tabpanel" aria-labelledby="supportTabBtnTutorial">
                    <section id="cnm5rSequenceTutorial" aria-labelledby="cnm5rSequenceHeading" style="margin-bottom: 28px;">
                        <div class="section-head" style="margin-bottom: 14px;">
                            <div>
                                <div class="eyebrow" style="color: #F2B84B; font-weight: 800;">5R STUDY SEQUENCE</div>
                                <h2 id="cnm5rSequenceHeading" style="margin: 4px 0 0; font-size: 20px; font-weight: 800; color: #F4F7FC;">Which Program to Use &amp; In What Order</h2>
                            </div>
                        </div>

                        <div class="cnm-5r-tutorial-grid">
                            <article class="cnm-5r-step-card">
                                <div class="cnm-5r-step-head"><div><span class="cnm-5r-step-badge">STEP 01 &middot; PLAN (REFOCUS)</span><h3 class="cnm-5r-step-title">Set Your Starting Point &amp; Weekly Schedule</h3></div></div>
                                <p class="cnm-5r-step-meta"><strong>When to use:</strong> Start of your week, first visit, or when planning what to study next.</p>
                                <div class="cnm-5r-tool-chain" aria-label="Step 1 tool sequence"><span class="cnm-5r-tool-pill">1. Rank Snapshot</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">2. 90-Day Blueprint</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">3. Weekly Planner</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">4. Daily Missions</span></div>
                                <div class="cnm-5r-step-foot"><p class="cnm-5r-step-why">Sets priorities by chapter strength and available hours.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Step 1: Open REFOCUS Strategy &rarr;</a></div>
                            </article>
                            <article class="cnm-5r-step-card">
                                <div class="cnm-5r-step-head"><div><span class="cnm-5r-step-badge">STEP 02 &middot; UNDERSTAND (RECONNECT)</span><h3 class="cnm-5r-step-title">Study the Concept Before Solving</h3></div></div>
                                <p class="cnm-5r-step-meta"><strong>When to use:</strong> Before attempting problems on a new chapter or any unclear topic.</p>
                                <div class="cnm-5r-tool-chain" aria-label="Step 2 tool sequence"><span class="cnm-5r-tool-pill">1. Concept Lecture</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">2. Visuals &amp; Formula Library</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">3. Concept Check</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">4. Concept Doubts</span></div>
                                <div class="cnm-5r-step-foot"><p class="cnm-5r-step-why">Builds conceptual clarity before timed practice.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Step 2: Open RECONNECT Concepts &rarr;</a></div>
                            </article>
                            <article class="cnm-5r-step-card">
                                <div class="cnm-5r-step-head"><div><span class="cnm-5r-step-badge">STEP 03 &middot; APPLY (REINFORCE)</span><h3 class="cnm-5r-step-title">Practice Problems &amp; Review Mistakes</h3></div></div>
                                <p class="cnm-5r-step-meta"><strong>When to use:</strong> After completing a RECONNECT concept check, or for daily problem practice.</p>
                                <div class="cnm-5r-tool-chain" aria-label="Step 3 tool sequence"><span class="cnm-5r-tool-pill">1. Practice Sets</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">2. Timed Drills</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">3. Execution Doubts</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">4. Reassessments</span></div>
                                <div class="cnm-5r-step-foot"><p class="cnm-5r-step-why">Builds independent solving accuracy and speed.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Step 3: Open REINFORCE Practice &rarr;</a></div>
                            </article>
                            <article class="cnm-5r-step-card">
                                <div class="cnm-5r-step-head"><div><span class="cnm-5r-step-badge">STEP 04 &middot; STABILIZE (Focus Blocks + REWIRE)</span><h3 class="cnm-5r-step-title">Stay Consistent on Tough Days</h3></div></div>
                                <p class="cnm-5r-step-meta"><strong>When to use:</strong> During daily focus blocks, or when energy is low.</p>
                                <div class="cnm-5r-tool-chain" aria-label="Step 4 tool sequence"><span class="cnm-5r-tool-pill">1. Focus Block Timer</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">2. Light-Day Plan</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">3. 1-Min Reset Tool</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">4. Study Logs</span></div>
                                <div class="cnm-5r-step-foot"><p class="cnm-5r-step-why">Keeps daily study habits sustainable.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Step 4: Open REWIRE Mindset &rarr;</a></div>
                            </article>
                            <article class="cnm-5r-step-card">
                                <div class="cnm-5r-step-head"><div><span class="cnm-5r-step-badge">STEP 05 &middot; REHEARSE (RISE)</span><h3 class="cnm-5r-step-title">Take Timed Rehearsals &amp; Review Errors</h3></div></div>
                                <p class="cnm-5r-step-meta"><strong>When to use:</strong> Weekly sectional rehearsal or full mock test day.</p>
                                <div class="cnm-5r-tool-chain" aria-label="Step 5 tool sequence"><span class="cnm-5r-tool-pill">1. Exam-Day Plan</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">2. Timed Rehearsal</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">3. Analytics</span><span class="cnm-5r-tool-arrow" aria-hidden="true">&rarr;</span><span class="cnm-5r-tool-pill">4. Mock Autopsy</span></div>
                                <div class="cnm-5r-step-foot"><p class="cnm-5r-step-why">Feeds mock errors directly into next week's plan and revision queue.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Step 5: Open RISE Exam Cockpit &rarr;</a></div>
                            </article>
                        </div>
                    </section>

                    <section id="cnmSupportToolDecisionMatrix" aria-labelledby="cnmDecisionMatrixHeading">
                        <div class="section-head" style="margin-bottom: 14px;">
                            <div>
                                <div class="eyebrow" style="color: #F2B84B; font-weight: 800;">QUICK FINDER</div>
                                <h2 id="cnmDecisionMatrixHeading" style="margin: 4px 0 0; font-size: 19px; font-weight: 800; color: #F4F7FC;">Where to Go for Common Situations</h2>
                            </div>
                        </div>
                        <div class="cnm-decision-matrix-grid">
                            <div class="cnm-decision-row">
                                <div class="cnm-decision-situation">&ldquo;I need to decide what to study today&rdquo;</div>
                                <div class="cnm-decision-tool">REFOCUS Daily Missions</div>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Open Daily Missions &rarr;</a>
                            </div>
                            <div class="cnm-decision-row">
                                <div class="cnm-decision-situation">&ldquo;A concept, derivation, or lecture step is unclear&rdquo;</div>
                                <div class="cnm-decision-tool">RECONNECT Concept Doubts</div>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Open Concept Doubts &rarr;</a>
                            </div>
                            <div class="cnm-decision-row">
                                <div class="cnm-decision-situation">&ldquo;I am stuck on a practice problem or calculation step&rdquo;</div>
                                <div class="cnm-decision-tool">REINFORCE Execution Doubts</div>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Open Execution Doubts &rarr;</a>
                            </div>
                            <div class="cnm-decision-row">
                                <div class="cnm-decision-situation">&ldquo;I feel exhausted or stuck getting started&rdquo;</div>
                                <div class="cnm-decision-tool">REWIRE Light-Day Plan &amp; Reset Tool</div>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Open REWIRE &rarr;</a>
                            </div>
                            <div class="cnm-decision-row">
                                <div class="cnm-decision-situation">&ldquo;I lost marks to avoidable slips in a mock test&rdquo;</div>
                                <div class="cnm-decision-tool">RISE Mock Autopsy &amp; Exam Plan</div>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" style="min-height: 44px; display: inline-flex; align-items: center;">Open RISE Autopsy &rarr;</a>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- PANE 2: STUDY RESET TOOLS -->
                <div id="supportPaneRelief" role="tabpanel" aria-labelledby="supportTabBtnRelief" style="display:none;">
                    <div class="support-grid">
                        <div class="card support-card">
                            <div class="support-number">01 &middot; REWIRE</div>
                            <h2>Getting started feels difficult</h2>
                            <p>When energy is low, switch to a lighter minimum daily plan.</p>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                                <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Light-Day Plan &rarr;</a>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>">Reset Tool &nearr;</a>
                                <button type="button" class="btn text" data-action="adjust">Make today lighter</button>
                            </div>
                        </div>
                        <div class="card support-card">
                            <div class="support-number">02 &middot; REWIRE</div>
                            <h2>Something keeps getting in the way</h2>
                            <p>Log recurring study friction or set a practical study contract.</p>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                                <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>">Study Contracts &rarr;</a>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>">Reflective Logs &nearr;</a>
                                <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Mindset Home &nearr;</a>
                            </div>
                        </div>
                        <div class="card support-card">
                            <div class="support-number">03 &middot; REFOCUS &amp; REWIRE</div>
                            <h2>Need a short reset before studying</h2>
                            <p>Run a 1-minute breathing reset or launch a focused study timer.</p>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                                <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>">Reset Tool &rarr;</a>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>">Focus Blocks &nearr;</a>
                                <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>">Progress &amp; Wins &nearr;</a>
                            </div>
                        </div>
                        <div class="card support-card">
                            <div class="support-number">04 &middot; RISE</div>
                            <h2>Exam pacing &amp; mock review</h2>
                            <p>Practice timed rehearsals, review score analytics, and classify mistakes.</p>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px;">
                                <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>">Exam Plan &rarr;</a>
                                <a class="btn" href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>">Rehearsal Autopsy &nearr;</a>
                                <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>">Exam Analytics &nearr;</a>
                            </div>
                        </div>
                    </div>

                    <div class="notice" style="margin-top: 24px;">
                        Personal reflections are private to the student and are not shown in parent views.
                    </div>
                </div>
            </div>

            <script>
            (function() {
                'use strict';
                var tabBtns = Array.prototype.slice.call(document.querySelectorAll('#cnmSupportHubTabs .cnm-support-tab-btn'));
                var panes = {
                    tutorial: document.getElementById('supportPaneTutorial'),
                    relief: document.getElementById('supportPaneRelief')
                };
                window.cnmSwitchSupportTab = function(tabKey) {
                    var key = (tabKey === 'relief') ? 'relief' : 'tutorial';
                    tabBtns.forEach(function(btn) {
                        var isMatch = btn.getAttribute('data-support-tab') === key;
                        btn.classList.toggle('is-active', isMatch);
                        btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
                    });
                    Object.keys(panes).forEach(function(k) {
                        if (panes[k]) { panes[k].style.display = (k === key) ? 'block' : 'none'; }
                    });
                    var bc = document.getElementById('breadcrumb');
                    if (bc) { bc.textContent = 'Workspace / Support'; }
                };
                tabBtns.forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        window.cnmSwitchSupportTab(btn.getAttribute('data-support-tab') || 'tutorial');
                    });
                });
            })();
            </script>

            <!-- 9. PROGRAMS SCREEN (5 Canonical Programs — Interlocking OS Hub) -->
            <div class="cnm-content-page" id="page-programs">
                <div class="cnm-programs-os-hero">
                    <div>
                        <div class="eyebrow" style="color: #F2B84B; font-weight: 800;">YOUR 5 STUDY PROGRAMS</div>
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
                        <small>Focus &amp; Mindset</small>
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
                                    <a class="cnm-upg-btn-primary" href="<?php echo esc_url(site_url('/dashboard/upgrade/reconnect')); ?>" style="padding: 8px 14px; font-size: 12.5px;">Explore RECONNECT Pro &rarr;</a> <span class="tag gold">Restricted</span>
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
                                    <a class="cnm-upg-btn-primary" href="<?php echo esc_url(site_url('/dashboard/upgrade/reinforce')); ?>" style="padding: 8px 14px; font-size: 12.5px;">Explore REINFORCE Pro &rarr;</a> <span class="tag gold">Restricted</span>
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
                                    <a class="cnm-upg-btn-primary" href="<?php echo esc_url(site_url('/dashboard/upgrade/refocus')); ?>" style="padding: 8px 14px; font-size: 12.5px;">Explore REFOCUS Pro &rarr;</a> <span class="tag gold">Restricted</span>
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
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Structured time blocks, subject-mix balance strip, and burnout guard.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>90-Day Blueprint</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">3-phase strategic horizon bar and weekly capacity feasibility gauge.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Daily Missions &amp; Zen Focus Blocks</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Timed focus sessions and distraction-free study blocks (<a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" style="color:#F2B84B;">Focus Timer &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Mock Autopsy &amp; Victory Vault</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>">Open &nearr;</a>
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
                                    <span class="cnm-os-telemetry-pill">🛡️ Private to Student · Focus &amp; Mindset</span>
                                </div>
                                <strong class="cnm-os-program-title">REWIRE — Mindset &amp; Study Consistency</strong>
                                <p class="cnm-os-program-desc">Deconstruct study friction, reframe inner-critic traps, keep momentum on low-energy days with a Light Day plan, and run 60-second bio-resets.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                    <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Launch REWIRE Studio &rarr;</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <a class="cnm-upg-btn-primary" href="<?php echo esc_url(site_url('/dashboard/upgrade/rewire')); ?>" style="padding: 8px 14px; font-size: 12.5px;">Explore REWIRE Pro &rarr;</a> <span class="tag gold">Restricted</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="cnm-os-module-grid">
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Light Day Plan &amp; Study Script</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Mental Battery check-in, student-chosen MVD floor, and Self-Definition Statement (<a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" style="color:#C084FC;">Quick MVD &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Inner Critic, Ledger &amp; Win Logs</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">1-tap cognitive trap reframing, mistake root-cause ledger, and daily win evidence (<a href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>" style="color:#C084FC;">Win Vault &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Circle of Control &amp; Study Bugs</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Separate execution from external noise, squash repeatable study bugs (<a href="<?php echo esc_url(site_url('/dashboard/rewire/logs?tab=ledger')); ?>" style="color:#C084FC;">Bug Tracker &rarr;</a>), and share opt-in mentor snapshots.</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>3-Protocol Bio-Reset Engine</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Box 4-4-4-4, Double-Inhale Sigh, and 5-4-3-2-1 Grounding pacer (<a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" style="color:#C084FC;">Quick Reset &rarr;</a>).</span>
                            </div>
                        </div>
                    </div>

                    <!-- 05. RISE -->
                    <div class="card program-card cnm-os-program-card cnm-os-program-card--rise">
                        <div class="cnm-os-program-head">
                            <div>
                                <div class="cnm-os-program-badges">
                                    <span class="cnm-os-code-pill cnm-os-code-pill--rise">05 · RISE</span>
                                    <span class="cnm-os-telemetry-pill">🎯 <?php echo esc_html($targetExamLabel); ?> · <?php echo esc_html($rankSampleCount > 0 ? ('Estimate: ' . $projectedRank) : 'Awaiting first mock'); ?> · <?php echo (int) $testsCompleted; ?> Tests</span>
                                </div>
                                <strong class="cnm-os-program-title">RISE — Pro CBT Exam Cockpit, 3-Round Strategy &amp; Rank-Jump Simulator</strong>
                                <p class="cnm-os-program-desc">Rehearse under authentic NTA/JEE/NEET CBT conditions, allocate 180-minute 3-round paper tactics, and convert lost marks via 4-quadrant pace-vs-accuracy analytics.</p>
                            </div>
                            <div class="cnm-os-program-cta-wrap">
                                <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                    <a class="cnm-rh-btn cnm-rh-btn-primary" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>">Launch RISE Cockpit &rarr;</a>
                                    <span class="tag">Active</span>
                                <?php else: ?>
                                    <a class="cnm-upg-btn-primary" href="<?php echo esc_url(site_url('/dashboard/upgrade/rise')); ?>" style="padding: 8px 14px; font-size: 12.5px;">Explore RISE Pro &rarr;</a> <span class="tag gold">Restricted</span>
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
                                <span class="mini">Server-timed sectional &amp; full-length CBT rehearsals with keyboard shortcuts (<a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" style="color:#FB7185;">Readiness Meter &rarr;</a>).</span>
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
                                <span class="mini">Round-by-round paper allocator, pre-exam box breathing, and pocket anchor card (<a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" style="color:#FB7185;">RISE Card &rarr;</a>).</span>
                            </div>
                            <div class="cnm-os-module-tile">
                                <div class="cnm-os-module-top">
                                    <strong>Rehearsal Autopsy &amp; Calmness Tools</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>">Open &nearr;</a>
                                    <?php else: ?><span class="mini">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini">Root-cause mark recovery plus <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" style="color:#FB7185;">Calm &amp; Exam Plan</a> &amp; <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" style="color:#FB7185;">Bio-Reset</a>.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="section-note" style="margin-top: 16px;">
                    <?php echo (int)($dto->entitledCount ?? 5); ?> of 5 canonical programs active for this student account.
                </div>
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

            <!-- Settings Page (Operator Hub & Preferences) -->
            <div class="cnm-content-page" id="page-settings" style="display:none;">
                <?php echo cnm_view('components/settings-hub', ['dto' => $dto, 'studentId' => (int) ($targetStudentId ?? 0)]); ?>
            </div>
            <script>
            /* Early capture-phase SPA sub-pane router & retired legacy hash-to-SSR fallback map */
            (function() {
                var rawInitHash = String(window.location.hash || '').trim();
                window.__cnmInitialSettingsHash = rawInitHash;

                var ROUTE_MAP = {
                    'dashboard': { pageId: 'page-today', hash: '#today', bc: 'Workspace / Today' },
                    'today': { pageId: 'page-today', hash: '#today', bc: 'Workspace / Today' },
                    'learn': { pageId: 'page-learn', hash: '#learn', bc: 'Workspace / Learn' },
                    'practice': { pageId: 'page-practice', hash: '#practice', bc: 'Workspace / Practice & tests' },
                    'practice-tests': { pageId: 'page-practice', hash: '#practice', bc: 'Workspace / Practice & tests' },
                    'plan': { pageId: 'page-plan', hash: '#plan', bc: 'Workspace / Plan & revise' },
                    'plan-revise': { pageId: 'page-plan', hash: '#plan', bc: 'Workspace / Plan & revise' },
                    'support': { pageId: 'page-support', hash: '#support', bc: 'Workspace / Support', supportTab: 'tutorial' },
                    'tutorial': { pageId: 'page-support', hash: '#support', bc: 'Workspace / Support', supportTab: 'tutorial' },
                    'programs': { pageId: 'page-programs', hash: '#programs', bc: 'Workspace / My programs' },
                    'my-programs': { pageId: 'page-programs', hash: '#programs', bc: 'Workspace / My programs' },
                    'revision': { pageId: 'page-revision', hash: '#revision', bc: 'Workspace / Plan & revise' },
                    'review-queue': { pageId: 'page-revision', hash: '#revision', bc: 'Workspace / Plan & revise' },
                    'add-test': { pageId: 'page-add-test', hash: '#add-test', bc: 'Workspace / Practice & tests / Log Test Result', interceptAppJs: true },
                    'test-history': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History', interceptAppJs: true },
                    'test-analysis': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History', interceptAppJs: true },
                    'study-planner': { pageId: 'page-study-planner', hash: '#study-planner', bc: 'Workspace / Plan & revise / Study Planner', interceptAppJs: true },
                    'profile-settings': { pageId: 'page-settings', hash: '#profile-settings', bc: 'Workspace / Profile Settings', interceptAppJs: true },
                    'settings': { pageId: 'page-settings', hash: '#settings', bc: 'Workspace / Profile Settings', interceptAppJs: true }
                };

                // Canonical SSR redirects for retired legacy #page-* hashes (preserves old bookmarks & links)
                var LEGACY_HASH_REDIRECTS = {
                    // Core standalone routes
                    'courses': '<?php echo esc_url(site_url("/dashboard/courses")); ?>',
                    'reconnect': '<?php echo esc_url(site_url("/dashboard/courses")); ?>',
                    'reinforce': '<?php echo esc_url(site_url("/dashboard/reinforce")); ?>',
                    'doubts': '<?php echo esc_url(site_url("/dashboard/courses/doubts")); ?>',
                    'my-doubts': '<?php echo esc_url(site_url("/dashboard/courses/doubts")); ?>',
                    'live-sessions': '<?php echo esc_url(site_url("/dashboard/live-sessions")); ?>',
                    'sessions': '<?php echo esc_url(site_url("/dashboard/live-sessions")); ?>',
                    'profile': '<?php echo esc_url(site_url("/dashboard/profile")); ?>',
                    'account': '<?php echo esc_url(site_url("/dashboard/profile")); ?>',
                    'parent-dashboard': '<?php echo esc_url(site_url("/parent")); ?>',
                    // REFOCUS retired legacy hashes
                    'refocus': '<?php echo esc_url(site_url("/dashboard/refocus")); ?>',
                    'refocus-overview': '<?php echo esc_url(site_url("/dashboard/refocus")); ?>',
                    'refocus-home': '<?php echo esc_url(site_url("/dashboard/refocus")); ?>',
                    'rank-snapshot': '<?php echo esc_url(site_url("/dashboard/refocus/rank-snapshot")); ?>',
                    'snapshot': '<?php echo esc_url(site_url("/dashboard/refocus/rank-snapshot")); ?>',
                    'refocus-rank-snapshot': '<?php echo esc_url(site_url("/dashboard/refocus/rank-snapshot")); ?>',
                    'blueprint': '<?php echo esc_url(site_url("/dashboard/refocus/blueprint")); ?>',
                    '90-day-blueprint': '<?php echo esc_url(site_url("/dashboard/refocus/blueprint")); ?>',
                    'refocus-blueprint': '<?php echo esc_url(site_url("/dashboard/refocus/blueprint")); ?>',
                    'power-planner': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>',
                    'planner': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>',
                    'refocus-planner': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>',
                    'refocus-power-planner': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>',
                    'weekly-planner': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>',
                    'refocus-weekly-planner': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>',
                    'daily-missions': '<?php echo esc_url(site_url("/dashboard/refocus/daily-missions")); ?>',
                    'missions': '<?php echo esc_url(site_url("/dashboard/refocus/daily-missions")); ?>',
                    'refocus-missions': '<?php echo esc_url(site_url("/dashboard/refocus/daily-missions")); ?>',
                    'refocus-daily-missions': '<?php echo esc_url(site_url("/dashboard/refocus/daily-missions")); ?>',
                    'focus': '<?php echo esc_url(site_url("/dashboard/refocus/focus-blocks")); ?>',
                    'focus-block': '<?php echo esc_url(site_url("/dashboard/refocus/focus-blocks")); ?>',
                    'focus-blocks': '<?php echo esc_url(site_url("/dashboard/refocus/focus-blocks")); ?>',
                    'refocus-focus-blocks': '<?php echo esc_url(site_url("/dashboard/refocus/focus-blocks")); ?>',
                    'autopsy': '<?php echo esc_url(site_url("/dashboard/refocus/mock-autopsy")); ?>',
                    'mock-autopsy': '<?php echo esc_url(site_url("/dashboard/refocus/mock-autopsy")); ?>',
                    'refocus-autopsy': '<?php echo esc_url(site_url("/dashboard/refocus/mock-autopsy")); ?>',
                    'weekly-review': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-review")); ?>',
                    'refocus-weekly-review': '<?php echo esc_url(site_url("/dashboard/refocus/weekly-review")); ?>',
                    'strategy-sessions': '<?php echo esc_url(site_url("/dashboard/refocus/strategy-sessions")); ?>',
                    'refocus-strategy-sessions': '<?php echo esc_url(site_url("/dashboard/refocus/strategy-sessions")); ?>',
                    'progress': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'progress-wins': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'refocus-win': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'refocus-win-vault': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'win-vault': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'victory-vault': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'rewire-win': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'rewire-win-vault': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'refocus-streak': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'streak': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'streak-engine': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'refocus-confidence': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'confidence': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'confidence-dashboard': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'refocus-xp': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'rank-xp': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'xp': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'journey': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'ledger': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    'refocus-ledger': '<?php echo esc_url(site_url("/dashboard/refocus/progress-wins")); ?>',
                    // REWIRE retired legacy hashes
                    'rewire': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'mission-launch': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'mission': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'identity': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'identity-audit': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'rewire-identity': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'rewire-identity-audit': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'operator': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'operator-profile': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'rewire-operator': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'radar': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'progress-radar': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'rewire-radar': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'emergency': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'emergency-mode': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'rewire-emergency': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'rewire-emergency-mode': '<?php echo esc_url(site_url("/dashboard/rewire")); ?>',
                    'bugs': '<?php echo esc_url(site_url("/dashboard/rewire/logs")); ?>',
                    'bug-tracker': '<?php echo esc_url(site_url("/dashboard/rewire/logs")); ?>',
                    'rewire-bugs': '<?php echo esc_url(site_url("/dashboard/rewire/logs")); ?>',
                    'rewire-bug-tracker': '<?php echo esc_url(site_url("/dashboard/rewire/logs")); ?>',
                    'rewire-logs': '<?php echo esc_url(site_url("/dashboard/rewire/logs")); ?>',
                    'power-zone': '<?php echo esc_url(site_url("/dashboard/rewire/contracts")); ?>',
                    'rewire-power': '<?php echo esc_url(site_url("/dashboard/rewire/contracts")); ?>',
                    'rewire-power-zone': '<?php echo esc_url(site_url("/dashboard/rewire/contracts")); ?>',
                    'rewire-contracts': '<?php echo esc_url(site_url("/dashboard/rewire/contracts")); ?>',
                    'reset': '<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>',
                    'reset-engine': '<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>',
                    'rewire-reset': '<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>',
                    'rewire-reset-engine': '<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>',
                    // RISE retired legacy hashes
                    'rise': '<?php echo esc_url(site_url("/dashboard/rise")); ?>',
                    'rise-dashboard': '<?php echo esc_url(site_url("/dashboard/rise")); ?>',
                    'rise-prep': '<?php echo esc_url(site_url("/dashboard/rise")); ?>',
                    'exam-readiness': '<?php echo esc_url(site_url("/dashboard/rise/analytics")); ?>',
                    'readiness-index': '<?php echo esc_url(site_url("/dashboard/rise/analytics")); ?>',
                    'readiness': '<?php echo esc_url(site_url("/dashboard/rise/analytics")); ?>',
                    'rise-score': '<?php echo esc_url(site_url("/dashboard/rise/analytics")); ?>',
                    'weakness-radar': '<?php echo esc_url(site_url("/dashboard/rise/analytics")); ?>',
                    'weakness': '<?php echo esc_url(site_url("/dashboard/rise/analytics")); ?>',
                    'rise-autopsy': '<?php echo esc_url(site_url("/dashboard/rise/autopsy")); ?>',
                    'rise-card': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'card-generator': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'brain-dump': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'fear-deconstructor': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'fear': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'rise-fear': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'panic-detector': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'panic-trigger-detector': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'panic': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>',
                    'rise-panic': '<?php echo esc_url(site_url("/dashboard/rise/exam-plan")); ?>'
                };

                function normalizeKey(val) {
                    return String(val || '').trim().replace(/^.*#/, '').toLowerCase().replace(/[\s_]+/g, '-');
                }

                function resolveLegacyRedirect(key) {
                    var target = LEGACY_HASH_REDIRECTS[key];
                    if (!target) return '';
                    var qs = window.location.search || '';
                    if (qs && target.indexOf('?') === -1) {
                        return target + qs;
                    }
                    return target;
                }

                // Immediately forward retired legacy hashes to canonical SSR routes via replace()
                var initKey = normalizeKey(rawInitHash);
                var initRedirect = resolveLegacyRedirect(initKey);
                if (initRedirect) {
                    window.location.replace(initRedirect);
                    return;
                }

                // If initial hash is a route blocked by app.js ALLOWED_ROUTES, shield it before app.js DOMContentLoaded runs
                if (ROUTE_MAP[initKey] && ROUTE_MAP[initKey].interceptAppJs && window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', window.location.pathname + window.location.search);
                }

                function activateSpaPane(routeVal) {
                    var key = normalizeKey(routeVal);
                    var legacyRedirect = resolveLegacyRedirect(key);
                    if (legacyRedirect) {
                        window.location.replace(legacyRedirect);
                        return true;
                    }
                    var cfg = ROUTE_MAP[key];
                    if (cfg && cfg.redirectUrl) { window.location.replace(cfg.redirectUrl); return true; }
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
                    if (pageId === 'page-support') {
                        var desiredTab = (cfg && cfg.supportTab) ? cfg.supportTab : (window.__cnmRequestedSupportTab || 'tutorial');
                        if (key === 'support' && window.__cnmRequestedSupportTab === 'doubts') {
                            desiredTab = 'doubts';
                        }
                        if (typeof window.cnmSwitchSupportTab === 'function') {
                            window.cnmSwitchSupportTab(desiredTab);
                        }
                        if (bc) {
                            bc.textContent = 'Workspace / Support';
                        }
                    } else if (bc) {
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
                    var legacyUrl = resolveLegacyRedirect(k);
                    if (legacyUrl) {
                        e.stopImmediatePropagation();
                        window.location.replace(legacyUrl);
                        return;
                    }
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
                    if (!k) return;
                    var legacyUrl = resolveLegacyRedirect(k);
                    if (legacyUrl) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        window.location.replace(legacyUrl);
                        return;
                    }
                    if (ROUTE_MAP[k] && ROUTE_MAP[k].interceptAppJs) {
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
                function notifyOverview(message, type) {
                    var text = String(message || '');
                    var tone = type || 'info';
                    if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                        window.CNMUI.toast(text, tone);
                        return;
                    }
                    var fallbackToast = document.getElementById('toast');
                    if (fallbackToast) {
                        fallbackToast.textContent = text;
                        fallbackToast.classList.add('show');
                        setTimeout(function() { fallbackToast.classList.remove('show'); }, 4000);
                    }
                }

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
                    .catch(err => notifyOverview(err && err.message ? err.message : 'Failed to mark mission as completed.', 'error'));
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
                            notifyOverview('Display name cannot be empty.', 'warning');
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
                            notifyOverview('Settings updated successfully!', 'success');
                            setTimeout(function() { window.location.reload(); }, 700);
                        })
                        .catch(err => {
                            notifyOverview('Failed to save settings: ' + (err && err.message ? err.message : 'Please retry.'), 'error');
                        });
                    });
                }

            });
            </script>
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
            <span>CNM EXAM PREP</span>
            <span>JEE &amp; NEET Preparation</span>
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

            var freshSlateBtn = document.getElementById('cnmFreshSlateMvdBtn');
            if (freshSlateBtn) {
                freshSlateBtn.addEventListener('click', function() {
                    var mvdPill = document.getElementById('cnmVibeMvd');
                    if (mvdPill && !mvdPill.disabled) { mvdPill.click(); }
                    var tb = document.getElementById('cnmTacticalBriefingCard');
                    if (tb && typeof tb.scrollIntoView === 'function') { tb.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                });
            }

            var revCapBtn = document.getElementById('cnmRevBatchCapToggle');
            var revWrap = document.getElementById('remainingQueueItemsInnerWrap');
            if (revCapBtn && revWrap) {
                revCapBtn.addEventListener('click', function() {
                    var isCapped = revWrap.classList.toggle('is-batch-capped');
                    revCapBtn.setAttribute('aria-expanded', isCapped ? 'false' : 'true');
                    revCapBtn.textContent = isCapped ? 'Show All Due Items' : 'Focus on Top 5 Today (Calm Mode)';
                });
                revCapBtn.textContent = revWrap.classList.contains('is-batch-capped') ? 'Show All Due Items' : 'Focus on Top 5 Today (Calm Mode)';
            }

            // Header Dropdowns (mutually exclusive Programs + Profile menus with outside click & Escape)
            (function() {
                var dropdownConfigs = [
                    { wrapId: 'cnmHeaderProgramsDropdown', btnId: 'cnmHeaderProgramsBtn', menuId: 'cnmHeaderProgramsMenu' },
                    { wrapId: 'cnmHeaderAccountDropdown', btnId: 'cnmHeaderAccountBtn', menuId: 'cnmHeaderAccountMenu' }
                ];
                var items = [];
                dropdownConfigs.forEach(function(cfg) {
                    var wrap = document.getElementById(cfg.wrapId);
                    var btn = document.getElementById(cfg.btnId);
                    var menu = document.getElementById(cfg.menuId);
                    if (wrap && btn && menu) {
                        items.push({ wrap: wrap, btn: btn, menu: menu });
                    }
                });
                if (!items.length) return;
                function closeAll(exceptItem) {
                    items.forEach(function(item) {
                        if (exceptItem && item === exceptItem) return;
                        item.menu.hidden = true;
                        item.btn.setAttribute('aria-expanded', 'false');
                    });
                }
                items.forEach(function(item) {
                    item.btn.addEventListener('click', function(e) {
                        e.stopPropagation();
                        var willOpen = item.menu.hidden;
                        closeAll(item);
                        item.menu.hidden = !willOpen;
                        item.btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    });
                    item.menu.addEventListener('click', function(e) {
                        if (e.target && e.target.closest && e.target.closest('a')) { closeAll(); }
                    });
                });
                document.addEventListener('click', function(e) {
                    var insideAny = items.some(function(item) { return item.wrap.contains(e.target); });
                    if (!insideAny) { closeAll(); }
                });
                document.addEventListener('keydown', function(e) {
                    if (e.key !== 'Escape') return;
                    var openItem = items.find(function(item) { return !item.menu.hidden; });
                    if (openItem) {
                        closeAll();
                        openItem.btn.focus();
                    }
                });
            })();

            // Earned Micro-Celebration Hooks (Today task check & Revision recall)
            document.addEventListener('click', function(e) {
                var chk = e.target && e.target.closest ? e.target.closest('button.check[data-task-id]') : null;
                if (chk && !chk.classList.contains('done') && typeof window.cnmCelebrateWin === 'function') {
                    setTimeout(function() {
                        if (chk.classList.contains('done')) {
                            window.cnmCelebrateWin({ title: 'Task Completed \u2713', subtext: 'Saved to your study plan.', tone: 'emerald' });
                        }
                    }, 450);
                }
                var revBtn = e.target && e.target.closest ? e.target.closest('[data-action="rate-review"], .cnm-rev-rate-btn') : null;
                if (revBtn && typeof window.cnmCelebrateWin === 'function') {
                    window.cnmCelebrateWin({ title: 'Review Saved \u2713', subtext: 'Next review date updated.', tone: 'gold' });
                }
            });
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

<script>
(function() {
    "use strict";
    if (window.__cnmOverviewPrefsConsumerWired) return;
    window.__cnmOverviewPrefsConsumerWired = true;
    function applyOverviewPrefs(prefs) {
        if (!prefs || typeof prefs !== "object") return;
        var r = prefs.study_rhythm || {};
        var n = prefs.notifications || {};
        var mins = parseInt(r.default_focus_minutes, 10);
        if (mins === 25 || mins === 50 || mins === 90) {
            var focusLinks = document.querySelectorAll("a[href*=\"/dashboard/refocus/focus-blocks\"]");
            for (var i = 0; i < focusLinks.length; i++) {
                var href = focusLinks[i].getAttribute("href") || "";
                if (href.indexOf("suggested_duration=") !== -1) {
                    focusLinks[i].setAttribute("href", href.replace(/suggested_duration=\d+/, "suggested_duration=" + mins));
                }
            }
        }
        if (n.inapp_weekly_review === false) {
            document.querySelectorAll("a[href*=\"/dashboard/refocus/weekly-review\"]").forEach(function(el) { el.style.display = "none"; });
        }
        if (n.inapp_due_recall === false) {
            document.querySelectorAll(".cnm-due-recall-badge, #cnmDueRecallBadge").forEach(function(el) { el.style.display = "none"; });
        }
        var cap = typeof r.batch_cap === "number" ? r.batch_cap : null;
        if (cap === 3 || cap === 5) {
            var revItems = document.querySelectorAll("#page-revision .task, #page-revision .cnm-rh-task-item");
            for (var j = 0; j < revItems.length; j++) {
                revItems[j].style.display = j < cap ? "" : "none";
            }
        }
    }
    document.addEventListener("DOMContentLoaded", function() {
        var payload = window.CNM_STUDENT_PREFS || {};
        if (payload.prefs) applyOverviewPrefs(payload.prefs);
    });
    window.addEventListener("cnm:prefs-changed", function(e) {
        if (e && e.detail) applyOverviewPrefs(e.detail);
    });
})();
</script>