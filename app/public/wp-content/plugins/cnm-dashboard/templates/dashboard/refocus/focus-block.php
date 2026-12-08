<?php
/**
 * Component: REFOCUS → Focus Block Launcher™ (Hardened REST API & Dynamic Site URL Resolution)
 *
 * "Deep work. Zero distractions. Maximum output."
 *
 * @var object $dto DashboardDTO
 */

$studentId   = $dto->studentId ?? get_current_user_id() ?: 1;
$studentName = esc_html($dto->userName ?? 'Arjun Sharma');
$targetExam  = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE Main 2025';
$restNonce      = wp_create_nonce('wp_rest');
$siteUrl        = site_url();
$cnmRestBaseUrl = esc_url_raw(rest_url('cnm-dashboard/v1/'));

global $wpdb;
// Suppress errors during table initialization so no database warnings leak onto student page
$oldSuppress = false;
if (method_exists($wpdb, 'suppress_errors')) {
    $oldSuppress = $wpdb->suppress_errors(true);
}

$tableSessions = \CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
$tableActive   = $wpdb->prefix . 'cnm_focus_sessions_active';
$tableMissions = $wpdb->prefix . 'cnm_daily_missions';

// Fetch active session from DB safely
$dbActiveSession = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
    $studentId
), ARRAY_A);

// Fetch today's mission from DB safely
$todayMission = $wpdb->get_row($wpdb->prepare(
    "SELECT * FROM {$tableMissions} WHERE student_id = %d AND status != 'completed' ORDER BY priority DESC, id ASC LIMIT 1",
    $studentId
), ARRAY_A);

// Read-only lookup of canonical `power_planner` tasks for seamless REFOCUS Home -> Focus Block task handoff
$canonicalFocusTasksMap = [];
$linkedCanonicalTask = null;
$requestedFocusTaskId = isset($_GET['focus_task_id']) ? sanitize_text_field(wp_unslash((string) $_GET['focus_task_id'])) : '';
$requestedFocusSource = isset($_GET['focus_source']) ? sanitize_text_field(wp_unslash((string) $_GET['focus_source'])) : '';
$requestedReturnTo = isset($_GET['return_to']) ? sanitize_text_field(wp_unslash((string) $_GET['return_to'])) : '';
$requestedReturnDate = (isset($_GET['return_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['return_date']))
    ? sanitize_text_field(wp_unslash((string) $_GET['return_date']))
    : '';
$requestedLinkedActivity = isset($_GET['linked_activity']) ? sanitize_text_field(wp_unslash((string) $_GET['linked_activity'])) : '';
$requestedLinkedActivityUrl = isset($_GET['linked_activity_url']) ? esc_url_raw(wp_unslash((string) $_GET['linked_activity_url'])) : '';
$requestedSuggestedDuration = (isset($_GET['suggested_duration']) && is_numeric($_GET['suggested_duration']))
    ? max(15, min(300, (int) $_GET['suggested_duration']))
    : 0;

$focusToolRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class) : null;
if (!$focusToolRepo && class_exists(\CNM\Dashboard\Database\UniversalToolRepository::class)) {
    $focusToolRepo = new \CNM\Dashboard\Database\UniversalToolRepository();
}
if ($focusToolRepo) {
    $rawFocusPlanner = $focusToolRepo->getCurrentState((int) $studentId, 'power_planner', 'default');
    $decodedFocusPlanner = ($rawFocusPlanner && isset($rawFocusPlanner->data_decoded) && is_array($rawFocusPlanner->data_decoded))
        ? $rawFocusPlanner->data_decoded
        : [];
    $focusPlannerDates = is_array($decodedFocusPlanner['planner'] ?? null) ? $decodedFocusPlanner['planner'] : [];
    foreach ($focusPlannerDates as $fpDate => $fpDayObj) {
        $fpBlocks = is_array($fpDayObj['blocks'] ?? null) ? $fpDayObj['blocks'] : [];
        foreach ($fpBlocks as $fpIdx => $fpBlk) {
            if (!is_array($fpBlk)) {
                continue;
            }
            $fpStatus = strtolower(trim((string) ($fpBlk['status'] ?? '')));
            if ($fpStatus === 'cancelled') {
                continue;
            }
            $fpId = !empty($fpBlk['id']) ? (string) $fpBlk['id'] : ('legacy_' . $fpDate . '_' . $fpIdx);
            $fpTitle = trim((string) ($fpBlk['title'] ?? ($fpBlk['chapter'] ?? 'Study mission')));
            $fpSubject = trim((string) ($fpBlk['subject'] ?? 'General'));
            $fpSource = trim((string) ($fpBlk['source'] ?? 'planner'));
            $fpHasDur = empty($fpBlk['is_untimed']) && isset($fpBlk['duration']) && $fpBlk['duration'] !== '' && is_numeric($fpBlk['duration']) && (int) $fpBlk['duration'] > 0;
            $fpDur = $fpHasDur ? (int) $fpBlk['duration'] : null;
            $fpCrit = trim((string) ($fpBlk['completion_criterion'] ?? ''));
            $fpCleanNotes = isset($fpBlk['notes']) ? trim((string) preg_replace('/\s*\[Blueprint:\s*[^\]]+\]\s*/', ' ', (string) $fpBlk['notes'])) : '';
            $fpObjective = trim((string) ($fpBlk['objective'] ?? ''));
            if ($fpObjective === '' && (!empty($fpBlk['origin']) || !empty($fpBlk['blueprint_task_id'])) && $fpCleanNotes !== '') {
                $fpObjective = $fpCleanNotes;
            }

            $canonicalFocusTasksMap[$fpId] = [
                'id'                   => $fpId,
                'title'                => $fpTitle !== '' ? $fpTitle : 'Study mission',
                'subject'              => $fpSubject !== '' ? $fpSubject : 'General',
                'source'               => $fpSource !== '' ? $fpSource : 'planner',
                'task_type'            => trim((string) ($fpBlk['task_type'] ?? 'Study')),
                'duration'             => $fpDur,
                'objective'            => $fpObjective,
                'completion_criterion' => $fpCrit,
                'scheduled_date'       => (string) $fpDate,
            ];
        }
    }
    $focusUnscheduledBlocks = is_array($decodedFocusPlanner['unscheduled'] ?? null) ? $decodedFocusPlanner['unscheduled'] : [];
    foreach ($focusUnscheduledBlocks as $fuIdx => $fuBlk) {
        if (!is_array($fuBlk) || strtolower(trim((string) ($fuBlk['status'] ?? ''))) === 'cancelled') {
            continue;
        }
        $fuId = !empty($fuBlk['id']) ? (string) $fuBlk['id'] : ('unsched_' . $fuIdx);
        if (isset($canonicalFocusTasksMap[$fuId])) {
            continue;
        }
        $fuTitle = trim((string) ($fuBlk['title'] ?? ($fuBlk['chapter'] ?? 'Study mission')));
        $fuSubject = trim((string) ($fuBlk['subject'] ?? 'General'));
        $fuHasDur = empty($fuBlk['is_untimed']) && isset($fuBlk['duration']) && $fuBlk['duration'] !== '' && is_numeric($fuBlk['duration']) && (int) $fuBlk['duration'] > 0;
        $canonicalFocusTasksMap[$fuId] = [
            'id'                   => $fuId,
            'title'                => $fuTitle !== '' ? $fuTitle : 'Study mission',
            'subject'              => $fuSubject !== '' ? $fuSubject : 'General',
            'source'               => trim((string) ($fuBlk['source'] ?? 'planner')) ?: 'planner',
            'task_type'            => trim((string) ($fuBlk['task_type'] ?? 'Study')),
            'duration'             => $fuHasDur ? (int) $fuBlk['duration'] : null,
            'objective'            => trim((string) ($fuBlk['objective'] ?? '')),
            'completion_criterion' => trim((string) ($fuBlk['completion_criterion'] ?? '')),
            'scheduled_date'       => '',
        ];
    }
    if ($requestedFocusTaskId !== '' && isset($canonicalFocusTasksMap[$requestedFocusTaskId])) {
        $linkedCanonicalTask = $canonicalFocusTasksMap[$requestedFocusTaskId];
    }
}

// Fetch history from DB safely
$dbHistory = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$tableSessions} WHERE student_id = %d ORDER BY session_id DESC LIMIT 10",
    $studentId
), ARRAY_A) ?: [];

// Compute Today & Weekly Summary safely via FocusSessionRepository
$focusRepo    = new \CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository();
$todaySummary = $focusRepo->getTodayExecutionSummary($studentId);
$weekSummary  = $focusRepo->getWeeklyExecutionSummary($studentId);

$todayCompletedCount = $todaySummary['completed_blocks'];
$todayFocusSecs      = $todaySummary['total_seconds'];
$todayFocusMins      = $todaySummary['focused_minutes'];

$weekBlocksCount     = $weekSummary['completed_blocks'];
$weekFocusSecs       = $weekSummary['total_seconds'];
$weekFocusHours      = $weekSummary['focused_hours'];

if (method_exists($wpdb, 'suppress_errors')) {
    $wpdb->suppress_errors($oldSuppress);
}

// Recommendation logic
$completedCount = count(array_filter($dbHistory, fn($s) => ($s['completion_status'] ?? '') === 'completed'));
$recDuration    = 60;
$recReason      = "Standard starting block.";

if ($completedCount >= 3) {
    $recDuration = 60;
    $recReason   = "Based on your recent completed focus blocks.";
}
?>

<div class="cnm-focus-wrapper cnm-u-w-full cnm-u-xeb2509 cnm-u-xce8ec9 cnm-u-xf1f5d1 cnm-u-x9da40e cnm-u-xbbd2b8 cnm-u-x5e6d40" id="focusBlockLauncherWrapper">

    <!-- ═══════════════════════════════════════
         1. CLEAN HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-focus-header cnm-u-flex cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-4 cnm-u-mb-6 cnm-u-xad0718 cnm-u-x486736">
        <div>
            <div class="cnm-u-flex cnm-u-items-center cnm-u-x1e4e71 cnm-u-x4feedf cnm-u-flex-wrap">
                <?php if ($requestedReturnTo === 'daily_missions'):
                    $dmBackArgs = [];
                    if ($requestedReturnDate !== '') {
                        $dmBackArgs['date'] = $requestedReturnDate;
                    }
                    if ($requestedFocusTaskId !== '') {
                        $dmBackArgs['highlight_task'] = $requestedFocusTaskId;
                    }
                    $dmBackUrl = add_query_arg($dmBackArgs, site_url('/dashboard/refocus/daily-missions'));
                ?>
                    <a href="<?php echo esc_url($dmBackUrl); ?>" id="cnm-focus-back-daily-missions-link" class="cnm-u-xce8662 cnm-u-xbc605c cnm-u-xeefff2 cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-gap-1">
                        ← Back to Daily Missions
                    </a>
                <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'weekly_planner'): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" id="cnm-focus-back-weekly-planner-link" class="cnm-u-xce8662 cnm-u-xbc605c cnm-u-xeefff2 cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-gap-1">
                        ← Back to Weekly Planner
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" id="cnm-focus-back-refocus-link" class="cnm-u-xce8662 cnm-u-xbc605c cnm-u-xeefff2 cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-gap-1">
                    ← Back to REFOCUS Overview
                </a>
            </div>
            <h1 class="cnm-u-x264028 cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-m-0 cnm-u-x5db9ed cnm-u-x973ba1">
                FOCUS BLOCK LAUNCHER™
            </h1>
            <p class="cnm-u-xe055ae cnm-u-xdf6710 cnm-u-xbd940d">
                Deep work. Zero distractions. Maximum output.
            </p>
        </div>

        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap">
            <div class="cnm-u-xe67cfd cnm-u-x675301 cnm-u-x398bc3 cnm-u-x420aab cnm-u-flex cnm-u-items-center cnm-u-x1e4e71 cnm-u-x333cfb">
                <div>
                    <span class="cnm-u-x175d91 cnm-u-block cnm-u-xcdc34a cnm-u-font-bold cnm-u-x4342a5">Student</span>
                    <strong class="cnm-u-xbbd2b8 cnm-u-xeefff2"><?php echo esc_html((string) $studentName); ?></strong>
                </div>
                <div class="cnm-u-x73c4ce cnm-u-x6da8d3">
                    <span class="cnm-u-x175d91 cnm-u-block cnm-u-xcdc34a cnm-u-font-bold cnm-u-x4342a5">Target Exam</span>
                    <strong class="cnm-u-xce8662 cnm-u-xeefff2"><?php echo esc_html($targetExam); ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- ACTIVE SESSION RECOVERY BANNER (Hidden unless active session exists) -->
    <div id="focusActiveRecoveryBanner" style="display:<?php echo $dbActiveSession ? 'flex' : 'none'; ?>; background:rgba(245,158,11,0.12); border:1.5px solid #F59E0B; color:#FDE68A; padding:16px 20px; border-radius:12px; margin-bottom:24px; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; box-shadow:0 8px 24px rgba(245,158,11,0.15);">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            <span class="cnm-u-x7f0901">⚡</span>
            <div>
                <strong class="cnm-u-xf11276 cnm-u-xbbd2b8 cnm-u-block">Active Focus Block Found</strong>
                <div id="focusActiveRecoveryText" class="cnm-u-xad2a2a cnm-u-x1fd7aa cnm-u-xaeb83f">
                    You have an active session in progress. Server timestamp tracking preserves your exact countdown state.
                </div>
            </div>
        </div>
        <div class="cnm-u-flex cnm-u-xa6798b">
            <button type="button" id="btnBannerResume" onclick="resumeActiveFocusSession();" class="cnm-u-x3e057c cnm-u-x0f094d cnm-u-x067d8a cnm-u-x3c4a19 cnm-u-x76ed9a cnm-u-x6b1af0 cnm-u-xeefff2 cnm-u-x8410c9 cnm-u-x0fa97b">
                ▶ Resume Session
            </button>
            <button type="button" id="btnBannerEnd" onclick="abandonActiveFocusSession();" class="cnm-u-x78a854 cnm-u-xbbd2b8 cnm-u-xf01b52 cnm-u-x237f7c cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-font-semi cnm-u-x8410c9">
                ⏹️ End Session
            </button>
        </div>
    </div>

    <!-- SUCCESS / NOTIFICATION TOAST BANNER -->
    <div id="focusNotificationBanner" class="cnm-u-hidden cnm-u-x83b80b cnm-u-x5bfcc6 cnm-u-xf2aefd cnm-u-x98ff73 cnm-u-x420aab cnm-u-mb-5 cnm-u-xeefff2 cnm-u-justify-between cnm-u-items-center">
        <span id="focusNotificationMessage">✓ Action successful.</span>
        <button type="button" onclick="document.getElementById('focusNotificationBanner').style.display='none';" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-xf2aefd cnm-u-x35868d cnm-u-x8410c9 cnm-u-xd54ea9">✕</button>
    </div>

    <!-- ═══════════════════════════════════════
         2. DURATION SELECTOR + TODAY'S MISSION (TOP GRID)
    ════════════════════════════════════════ -->
    <div id="focusTopConfigGrid" class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-6 cnm-u-x3e43f6 cnm-u-xc92fbb">

        <!-- DURATION SELECTOR CARD -->
        <div class="cnm-card cnm-glass-card cnm-u-x0acd09 cnm-u-xe67cfd cnm-u-x701142 cnm-u-x41655f cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-u-xf6527f">
            <div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x390758">
                    <h3 class="cnm-u-xf11276 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-m-0 cnm-u-x5db9ed cnm-u-x4342a5">
                        FOCUS BLOCK DURATION
                    </h3>
                    <span class="cnm-u-xe9e0e4 cnm-u-x4c72ce cnm-u-xb08f71 cnm-u-x09272e cnm-u-x965037 cnm-u-xce8662 cnm-u-font-bold">
                        Recommended: <?php echo (int) $recDuration; ?> mins
                    </span>
                </div>
                <p class="cnm-u-x7a4594 cnm-u-x78ff66 cnm-u-x41f4e7 cnm-u-x0c84f6">
                    Select your focus execution block. <?php echo esc_html((string) $recReason); ?>
                </p>

                <!-- DURATION BUTTONS GRID -->
                <div id="focusDurationButtonsGrid" class="cnm-u-grid cnm-u-x30f3d6 cnm-u-xa6798b cnm-u-mb-4">
                    <button type="button" class="cnm-duration-btn cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x9a3174 cnm-u-x76ed9a cnm-u-x8410c9 cnm-u-text-center cnm-u-x5625f5" id="btnDuration60" data-mins="60">
                        <div class="cnm-u-xb87efa cnm-u-x1b959d">60m</div>
                        <div class="cnm-u-xcdc34a cnm-u-xd8f0f0 cnm-u-xaeb83f">Standard</div>
                    </button>

                    <button type="button" class="cnm-duration-btn active cnm-u-x09272e cnm-u-xf28461 cnm-u-xce8662 cnm-u-x9a3174 cnm-u-x76ed9a cnm-u-x8410c9 cnm-u-text-center cnm-u-x5625f5 cnm-u-xab6f1e" id="btnDuration90" data-mins="90">
                        <div class="cnm-u-xb87efa cnm-u-x1b959d">90m</div>
                        <div class="cnm-u-xcdc34a cnm-u-xce8662 cnm-u-xaeb83f cnm-u-font-bold">Deep Work</div>
                    </button>

                    <button type="button" class="cnm-duration-btn cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x9a3174 cnm-u-x76ed9a cnm-u-x8410c9 cnm-u-text-center cnm-u-x5625f5" id="btnDuration120" data-mins="120">
                        <div class="cnm-u-xb87efa cnm-u-x1b959d">120m</div>
                        <div class="cnm-u-xcdc34a cnm-u-xd8f0f0 cnm-u-xaeb83f">Power</div>
                    </button>

                    <button type="button" class="cnm-duration-btn cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-x9a3174 cnm-u-x76ed9a cnm-u-x8410c9 cnm-u-text-center cnm-u-x5625f5" id="btnDurationCustom" data-mins="custom">
                        <div class="cnm-u-xb87efa cnm-u-x1b959d">Custom</div>
                        <div id="lblCustomDurationValue" class="cnm-u-xcdc34a cnm-u-xd8f0f0 cnm-u-xaeb83f">15–300m</div>
                    </button>
                </div>
            </div>

            <div class="cnm-u-x556be5 cnm-u-xbe478d cnm-u-text-right cnm-u-x87dc2b cnm-u-x885f72">
                Selected: <strong id="lblSelectedDurationText" class="cnm-u-xbbd2b8">90 Minutes Deep Work Session</strong>
            </div>
        </div>

        <?php
        $effectiveSuggestedDuration = $requestedSuggestedDuration > 0
            ? $requestedSuggestedDuration
            : ($linkedCanonicalTask && !empty($linkedCanonicalTask['duration'])
                ? max(15, min(300, (int) $linkedCanonicalTask['duration']))
                : 0);
        ?>
        <!-- TODAY'S FOCUS MISSION CARD -->
        <div class="cnm-card cnm-glass-card cnm-u-x0acd09 cnm-u-xe67cfd cnm-u-x701142 cnm-u-x41655f cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-u-xf6527f" id="focusLinkedMissionCard" data-canonical-task-id="<?php echo esc_attr($linkedCanonicalTask['id'] ?? ''); ?>" data-canonical-objective="<?php echo esc_attr($linkedCanonicalTask['objective'] ?? ''); ?>" data-canonical-source="<?php echo esc_attr($linkedCanonicalTask['source'] ?? $requestedFocusSource); ?>" data-suggested-duration="<?php echo (int) $effectiveSuggestedDuration; ?>" data-linked-activity="<?php echo esc_attr($requestedLinkedActivity); ?>">
            <div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                    <h3 class="cnm-u-xf11276 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-m-0 cnm-u-x5db9ed cnm-u-x4342a5">
                        TODAY'S FOCUS MISSION
                    </h3>
                    <span id="focusMissionSourceBadge" class="cnm-u-x05998e cnm-u-x4c72ce cnm-u-xb08f71 cnm-u-x83b80b cnm-u-x3e8255 cnm-u-x1b1142 cnm-u-font-bold">
                        <?php echo $linkedCanonicalTask ? 'REFOCUS Mission Linked' : ($todayMission ? 'Daily Mission Linked' : 'Manual Objective'); ?>
                    </span>
                </div>

                <?php if ($linkedCanonicalTask): ?>
                    <div id="focusCanonicalMissionBox" class="cnm-u-x87bbc0 cnm-u-x6453fd cnm-u-x76ed9a cnm-u-xbb27b9 cnm-u-mb-3">
                        <div id="focusCanonicalMissionMeta" class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-xce8662 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-mb-1">
                            <?php echo esc_html($linkedCanonicalTask['subject']); ?> &middot; <?php echo esc_html($linkedCanonicalTask['task_type']); ?>
                            <?php if (!empty($linkedCanonicalTask['duration'])): ?>
                                &middot; <?php echo (int) $linkedCanonicalTask['duration']; ?>m planned
                            <?php endif; ?>
                        </div>
                        <div id="focusCanonicalMissionTitle" class="cnm-u-x22baad cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-x4feedf cnm-u-xc86ad6">
                            <?php echo esc_html($linkedCanonicalTask['title']); ?>
                        </div>
                        <?php if (!empty($linkedCanonicalTask['objective'])): ?>
                            <div id="focusCanonicalMissionObjective" class="cnm-u-xad2a2a cnm-u-xb364d7 cnm-u-x0c84f6 cnm-u-mb-1">
                                <strong class="cnm-u-x8d8b4c">Objective:</strong> <?php echo esc_html($linkedCanonicalTask['objective']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($linkedCanonicalTask['completion_criterion'])): ?>
                            <div id="focusCanonicalMissionCriterion" class="cnm-u-x7a4594 cnm-u-xcb8d41 cnm-u-x0c84f6">
                                <strong class="cnm-u-x8d8b4c">Done means:</strong> <?php echo esc_html($linkedCanonicalTask['completion_criterion']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($requestedLinkedActivity !== ''): ?>
                            <div id="focusCanonicalMissionActivity" class="cnm-u-x7a4594 cnm-u-xee0034 cnm-u-x0c84f6 cnm-u-x082f6e">
                                <strong class="cnm-u-xee0034">Linked activity:</strong>
                                <?php if ($requestedLinkedActivityUrl !== ''): ?>
                                    <a href="<?php echo esc_url($requestedLinkedActivityUrl); ?>" class="cnm-u-xee0034 cnm-u-x744734"><?php echo esc_html($requestedLinkedActivity); ?></a>
                                <?php else: ?>
                                    <?php echo esc_html($requestedLinkedActivity); ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php
                    $focusCombinedObjective = $linkedCanonicalTask['subject'] . ' — ' . $linkedCanonicalTask['title'];
                    if (!empty($linkedCanonicalTask['objective'])) {
                        $focusCombinedObjective .= ' · ' . $linkedCanonicalTask['objective'];
                    }
                    ?>
                    <input type="hidden" id="focusObjectiveInput" value="<?php echo esc_attr($focusCombinedObjective); ?>">
                <?php elseif ($todayMission): ?>
                    <div class="cnm-u-x87bbc0 cnm-u-x82d3c8 cnm-u-x76ed9a cnm-u-xbb27b9 cnm-u-mb-3">
                        <div class="cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-mb-1">
                            <?php echo esc_html($todayMission['subject'] ?? 'Chemistry'); ?> — <?php echo esc_html($todayMission['title'] ?? 'Chemical Bonding Practice'); ?>
                        </div>
                        <div class="cnm-u-x7a4594 cnm-u-xe055ae cnm-u-x0c84f6">
                            <?php echo esc_html($todayMission['notes'] ?? 'Master key concepts and build problem-solving speed.'); ?>
                        </div>
                    </div>
                    <input type="hidden" id="focusObjectiveInput" value="<?php echo esc_attr(($todayMission['subject'] ?? 'Study') . ' — ' . ($todayMission['title'] ?? 'Focus Session')); ?>">
                <?php else: ?>
                    <div class="cnm-u-mb-3">
                        <label for="focusObjectiveInput" class="cnm-u-x556be5 cnm-u-font-bold cnm-u-x1fd7aa cnm-u-block cnm-u-x4feedf">WHAT WILL YOU WORK ON?</label>
                        <input type="text" id="focusObjectiveInput" value="Chemical Bonding — 20 Questions Practice" placeholder="Enter your study objective for this block..." class="cnm-u-w-full cnm-u-xb2255a cnm-u-x20f19d cnm-u-xbbd2b8 cnm-u-x8070b4 cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x9da40e cnm-u-x7d5edc">
                    </div>
                <?php endif; ?>
            </div>

            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x556be5 cnm-u-xe055ae cnm-u-x87dc2b cnm-u-x885f72">
                <span><?php echo $linkedCanonicalTask ? 'Outcome confirmation stays in your planner after timer completes.' : 'Priority: <strong style="color:#F59E0B;">Priority 1</strong>'; ?></span>
                <span>Expected Reward: <strong id="lblExpectedXpReward" class="cnm-u-x1b1142">+50 XP</strong></span>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         3. HERO RADIAL TIMER & FOCUS AREA (CENTER HERO)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-u-xeff7c2 cnm-u-x704c69 cnm-u-x0cab54 cnm-u-xdc21f9 cnm-u-x7316ba cnm-u-text-center cnm-u-x8c7a92 cnm-u-x50666a" id="focusHeroTimerCard">
        
        <div id="focusSessionStateTitle" class="cnm-u-xeefff2 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-xbcadaa cnm-u-x4342a5 cnm-u-mb-4">
            GET READY TO FOCUS
        </div>

        <!-- RADIAL TIMER SVG CONTAINER -->
        <div class="cnm-u-x50666a cnm-u-xe26cbf cnm-u-xdd2113 cnm-u-x7cbb9c">
            <svg width="280" height="280" viewBox="0 0 280 280" class="cnm-u-x6e5e6d">
                <!-- Background Circle -->
                <circle cx="140" cy="140" r="115" stroke="rgba(255,255,255,0.08)" stroke-width="14" fill="none" />
                <!-- Animated Progress Arc (Radius=115, Circumference = 2 * PI * 115 = 722.56) -->
                <circle id="focusTimerProgressArc" cx="140" cy="140" r="115" stroke="#F59E0B" stroke-width="14" stroke-linecap="round" fill="none" stroke-dasharray="722.56" stroke-dashoffset="722.56" class="cnm-u-x58f489" />
            </svg>

            <!-- CENTER TIMER TEXT -->
            <div class="cnm-u-x9eb582 cnm-u-x6ff034 cnm-u-x818d7f cnm-u-w-full cnm-u-x5e11b4 cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center">
                <div id="focusTimerDisplay" class="cnm-u-x67c575 cnm-u-x1b959d cnm-u-xbbd2b8 cnm-u-x2ecb57 cnm-u-tabular cnm-u-x6b9c27">
                    90:00
                </div>
                <div id="focusTimerSubLabel" class="cnm-u-xad2a2a cnm-u-xe055ae cnm-u-mt-2 cnm-u-font-semi">
                    Deep Work Session
                </div>
            </div>
        </div>

        <p id="focusQuoteText" class="cnm-u-x309466 cnm-u-xcb8d41 cnm-u-x3d2751 cnm-u-xb99638">
            "No breaks. No notifications. Just progress."
        </p>

        <!-- ═══════════════════════════════════════
             4. PRE-BLOCK CHECKLIST & PRIMARY CONTROLS
        ════════════════════════════════════════ -->
        <div id="focusPreblockCheckSection" class="cnm-u-xeb1967 cnm-u-x7cbb9c cnm-u-x3327a4 cnm-u-x701142 cnm-u-xf9fa07 cnm-u-xf8d354 cnm-u-x26cef2">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                <div class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x2ecb57 cnm-u-x4342a5">
                    PRE-BLOCK READINESS CHECK
                </div>
                <span id="lblReadinessProgressCount" class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-x648508 cnm-u-x99cb54 cnm-u-xebf01a cnm-u-x903ce3">
                    0 / 5 Required Checks
                </span>
            </div>
            <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-3 cnm-u-xad2a2a cnm-u-x4dc0d7">
                <label class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8410c9">
                    <input type="checkbox" class="focus-check-item cnm-u-xcaa783 cnm-u-x1bde8b cnm-u-x32aeee" data-readiness-check="phone"> Phone away
                </label>
                <label class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8410c9">
                    <input type="checkbox" class="focus-check-item cnm-u-xcaa783 cnm-u-x1bde8b cnm-u-x32aeee" data-readiness-check="notebook"> Notebook & pen ready
                </label>
                <label class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8410c9">
                    <input type="checkbox" class="focus-check-item cnm-u-xcaa783 cnm-u-x1bde8b cnm-u-x32aeee" data-readiness-check="quietPlace"> Quiet environment
                </label>
                <label class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8410c9">
                    <input type="checkbox" class="focus-check-item cnm-u-xcaa783 cnm-u-x1bde8b cnm-u-x32aeee" data-readiness-check="water"> Water nearby
                </label>
                <label class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-x8410c9 cnm-u-x90e9d2">
                    <input type="checkbox" class="focus-check-item cnm-u-xcaa783 cnm-u-x1bde8b cnm-u-x32aeee" data-readiness-check="objectiveCheck"> Clear objective established
                </label>
            </div>
        </div>

        <!-- MAIN ACTION BUTTONS -->
        <div id="focusControlsContainer" class="cnm-u-x72fca9 cnm-u-xce8ec9 cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <!-- IDLE STATE BUTTON (Disabled initially until 5/5 readiness checks selected) -->
            <button type="button" id="btnStartFocusBlock" disabled class="cnm-u-w-full cnm-u-xa6369a cnm-u-x648508 cnm-u-x067d8a cnm-u-x872b66 cnm-u-x420aab cnm-u-x6b1af0 cnm-u-xb87efa cnm-u-xeba8ef cnm-u-xdb9ab8 cnm-u-x791d01 cnm-u-x5625f5">
                I'M READY → START BLOCK
            </button>

            <!-- ACTIVE / RUNNING CONTROLS (Hidden by default) -->
            <div id="focusActiveControls" class="cnm-u-hidden cnm-u-gap-3">
                <button type="button" id="btnPauseFocusBlock" class="cnm-u-xee3d55 cnm-u-x5d4f1f cnm-u-xf28461 cnm-u-xce8662 cnm-u-xbb27b9 cnm-u-x420aab cnm-u-x6b1af0 cnm-u-xdf6710 cnm-u-x8410c9">
                    ⏸️ PAUSE
                </button>
                <button type="button" id="btnLogDistraction" class="cnm-u-xee3d55 cnm-u-x0881c5 cnm-u-xf01b52 cnm-u-xbbd2b8 cnm-u-xbb27b9 cnm-u-x420aab cnm-u-font-bold cnm-u-xdf6710 cnm-u-x8410c9">
                    ⚡ LOG DISTRACTION
                </button>
                <button type="button" id="btnEndFocusBlock" class="cnm-u-xee3d55 cnm-u-xfb0a5b cnm-u-x1c8f91 cnm-u-x8b328e cnm-u-xbb27b9 cnm-u-x420aab cnm-u-x6b1af0 cnm-u-xdf6710 cnm-u-x8410c9">
                    ⏹️ END BLOCK
                </button>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         5. TODAY + WEEKLY EXECUTION SUMMARY
    ════════════════════════════════════════ -->
    <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-6 cnm-u-x7316ba">
        <div class="cnm-card cnm-glass-card cnm-u-xf4a962 cnm-u-xe67cfd cnm-u-x82d3c8 cnm-u-x41655f cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x2f6205">
            <div>
                <span class="cnm-u-x05998e cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x2ecb57 cnm-u-block cnm-u-mb-1 cnm-u-x4342a5">TODAY'S EXECUTION</span>
                <div class="cnm-u-x7f0901 cnm-u-x1b959d cnm-u-xbbd2b8">
                    <span id="todayBlocksVal"><?php echo (int) $todayCompletedCount; ?></span> <span id="todayBlocksLabel"><?php echo $todayCompletedCount === 1 ? 'Block' : 'Blocks'; ?></span> <span class="cnm-u-xdf6710 cnm-u-font-semi cnm-u-x78ff66">/ <span id="todayMinsVal"><?php echo (int) $todayFocusMins; ?></span> min focused</span>
                </div>
            </div>
            <div class="cnm-u-x2935c9 cnm-u-x317192 cnm-u-x420aab cnm-u-x09272e cnm-u-x5c5439 cnm-u-xce8662 cnm-u-x4ef9d2 cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                🎯
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-u-xf4a962 cnm-u-xe67cfd cnm-u-x82d3c8 cnm-u-x41655f cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x2f6205">
            <div>
                <span class="cnm-u-x05998e cnm-u-x6b1af0 cnm-u-x1b1142 cnm-u-x2ecb57 cnm-u-block cnm-u-mb-1 cnm-u-x4342a5">THIS WEEK'S EXECUTION</span>
                <div class="cnm-u-x7f0901 cnm-u-x1b959d cnm-u-xbbd2b8">
                    <span id="weekBlocksVal"><?php echo (int) $weekBlocksCount; ?></span> <span id="weekBlocksLabel"><?php echo $weekBlocksCount === 1 ? 'Block' : 'Blocks'; ?></span> <span class="cnm-u-xdf6710 cnm-u-font-semi cnm-u-x78ff66">/ <span id="weekHoursVal"><?php echo (float) $weekFocusHours; ?></span> hrs focused</span>
                </div>
            </div>
            <div class="cnm-u-x2935c9 cnm-u-x317192 cnm-u-x420aab cnm-u-x83b80b cnm-u-x5bfcc6 cnm-u-x1b1142 cnm-u-x4ef9d2 cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                ⚡
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         6. YOUR FOCUS BLOCK HISTORY
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x701142 cnm-u-x41655f cnm-u-xbf952b cnm-u-xf6527f">
        <div class="cnm-u-xa497bb cnm-u-x3ac866 cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center">
            <div>
                <h3 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-xa238d6 cnm-u-x5db9ed">YOUR FOCUS BLOCK HISTORY</h3>
                <p class="cnm-u-xeefff2 cnm-u-xe055ae cnm-u-m-0">
                    Permanent database history of completed and recorded focus sessions.
                </p>
            </div>
            <span id="focusHistoryCountBadge" class="cnm-u-xe9e0e4 cnm-u-x2be79f cnm-u-xf9fa07 cnm-u-x09272e cnm-u-x965037 cnm-u-xce8662 cnm-u-font-bold">
                <?php echo count($dbHistory); ?> Recorded Sessions
            </span>
        </div>

        <div id="focusHistoryContainer" class="cnm-u-x2dd138 cnm-u-xdb6e0e cnm-u-xb41964 cnm-u-x9d37a2">
            <div id="focusHistoryGrid" class="cnm-u-grid cnm-u-x2c0dfe cnm-u-gap-4">
                <?php if (empty($dbHistory)): ?>
                    <div class="cnm-u-x90e9d2 cnm-u-text-center cnm-u-xcee304 cnm-u-x175d91 cnm-u-x309466">
                        🎯 No focus sessions completed yet. Select your duration above and start your first block!
                    </div>
                <?php else: ?>
                    <?php foreach ($dbHistory as $item): 
                        $status     = $item['completion_status'] ?? 'completed';
                        $statusBadge = $status === 'completed' ? '<span class="cnm-u-text-success cnm-u-font-bold">Completed ✓</span>' : '<span class="cnm-u-text-warning cnm-u-font-bold">Abandoned / Partial</span>';
                        $dateStr    = !empty($item['completed_at']) ? substr($item['completed_at'], 0, 10) : 'Recent';
                        $actualMins = round(($item['duration_seconds'] ?? 0) / 60);
                        $plannedMins = round(($item['planned_duration_seconds'] ?? 5400) / 60);
                        $obj        = esc_html($item['objective'] ?? 'Focus Session');
                    ?>
                        <div class="cnm-u-x4750e4 cnm-u-x675301 cnm-u-x420aab cnm-u-x72286c">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-u-xad0718 cnm-u-xa2525a">
                                <span class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-xce8662"><?php echo (int) $plannedMins; ?> MIN BLOCK</span>
                                <span class="cnm-u-xe9e0e4 cnm-u-x175d91"><?php echo esc_html((string) $dateStr); ?></span>
                            </div>
                            <div class="cnm-u-x309466 cnm-u-font-bold cnm-u-xbbd2b8 cnm-u-mb-2 cnm-u-x93c6e1 cnm-u-x9e7cc8 cnm-u-x9f3798"><?php echo esc_html((string) $obj); ?></div>
                            <div class="cnm-u-x556be5 cnm-u-x1fd7aa cnm-u-flex cnm-u-justify-between">
                                <span>Status: <?php echo esc_html((string) $statusBadge); ?></span>
                                <span>Focused: <strong><?php echo (int) $actualMins; ?> mins</strong></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════
     7. CUSTOM DURATION MODAL
════════════════════════════════════════ -->
<div id="focusCustomDurationModal" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-x6ff034 cnm-u-x818d7f cnm-u-w-full cnm-u-x5e11b4 cnm-u-x7e211f cnm-u-x865a05 cnm-u-justify-center cnm-u-items-center">
    <div class="cnm-u-xb3d20e cnm-u-xf28461 cnm-u-x41655f cnm-u-x0acd09 cnm-u-x2c8110 cnm-u-x950cc1 cnm-u-xbbd2b8 cnm-u-xf84e79">
        <h3 class="cnm-u-xee3d77 cnm-u-xb87efa cnm-u-xce8662">⏱️ Set Custom Duration</h3>
        <p class="cnm-u-x7a4594 cnm-u-xe055ae cnm-u-mb-4">
            Specify your custom focus block length (15 to 300 minutes).
        </p>
        <div class="cnm-u-xeb7e85">
            <label for="focusCustomMinsInput" class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-block cnm-u-x4feedf">Duration (Minutes)</label>
            <input type="number" id="focusCustomMinsInput" min="15" max="300" value="45" class="cnm-u-w-full cnm-u-xb2255a cnm-u-xf01b52 cnm-u-xbbd2b8 cnm-u-x8ebf6e cnm-u-x76ed9a cnm-u-xdf6710 cnm-u-x9da40e cnm-u-x7d5edc">
        </div>
        <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
            <button type="button" id="btnCancelCustomDuration" class="cnm-u-x78a854 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-x8410c9">Cancel</button>
            <button type="button" id="btnApplyCustomDuration" class="cnm-u-x3e057c cnm-u-x0f094d cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-x6b1af0 cnm-u-x8410c9">Apply Duration</button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════
     8. DISTRACTION LOG MODAL
════════════════════════════════════════ -->
<div id="focusDistractionModal" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-x6ff034 cnm-u-x818d7f cnm-u-w-full cnm-u-x5e11b4 cnm-u-x7e211f cnm-u-x865a05 cnm-u-justify-center cnm-u-items-center">
    <div class="cnm-u-xb3d20e cnm-u-x3ea82d cnm-u-x41655f cnm-u-x0acd09 cnm-u-xaf383d cnm-u-x950cc1 cnm-u-xbbd2b8 cnm-u-xf84e79">
        <h3 class="cnm-u-xee3d77 cnm-u-xb87efa cnm-u-xce8662">⚡ Log Distraction</h3>
        <p class="cnm-u-x7a4594 cnm-u-xe055ae cnm-u-mb-4">Quickly record what interrupted your focus.</p>
        
        <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-xa6798b cnm-u-xeb7e85">
            <button type="button" class="btn-distraction-cat cnm-u-x0881c5 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-x8410c9 cnm-u-font-semi" data-cat="Phone / Notifications">📱 Phone</button>
            <button type="button" class="btn-distraction-cat cnm-u-x0881c5 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-x8410c9 cnm-u-font-semi" data-cat="Mind Wandering">🧠 Mind Wandering</button>
            <button type="button" class="btn-distraction-cat cnm-u-x0881c5 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-x8410c9 cnm-u-font-semi" data-cat="Break / Fatigue">☕ Break</button>
            <button type="button" class="btn-distraction-cat cnm-u-x0881c5 cnm-u-x50a0db cnm-u-xbbd2b8 cnm-u-xe850a7 cnm-u-x76ed9a cnm-u-xad2a2a cnm-u-x8410c9 cnm-u-font-semi" data-cat="Environment / Noise">🔊 Environment</button>
        </div>

        <div class="cnm-u-flex cnm-u-justify-end">
            <button type="button" id="btnCloseDistractionModal" class="cnm-u-x78a854 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-x398bc3 cnm-u-xb08f71 cnm-u-x8410c9">Close</button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════
     9. SESSION COMPLETION MODAL
════════════════════════════════════════ -->
<div id="focusCompletionModal" class="cnm-u-hidden cnm-u-x8c08ae cnm-u-x6ff034 cnm-u-x818d7f cnm-u-w-full cnm-u-x5e11b4 cnm-u-xeabbde cnm-u-x865a05 cnm-u-justify-center cnm-u-items-center">
    <div class="cnm-u-xb3d20e cnm-u-xc04368 cnm-u-x96e646 cnm-u-x263cc9 cnm-u-xd34b0d cnm-u-x950cc1 cnm-u-xbbd2b8 cnm-u-x4380b2">
        <h3 class="cnm-u-x98fa46 cnm-u-x35868d cnm-u-x1b1142">🎉 FOCUS BLOCK COMPLETE ✓</h3>
        <p id="lblCompletionModalSummary" class="cnm-u-xeefff2 cnm-u-xcb8d41 cnm-u-xeb7e85">
            Great job! You completed your focus block.
        </p>

        <div class="cnm-u-x390758">
            <label for="focusCompletionLevelSelect" class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-block cnm-u-x4feedf">How much did you accomplish?</label>
            <select id="focusCompletionLevelSelect" class="cnm-u-w-full cnm-u-xb2255a cnm-u-x20f19d cnm-u-xbbd2b8 cnm-u-x801160 cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x7d5edc">
                <option value="fully" selected>Fully completed objective</option>
                <option value="mostly">Mostly completed (75%+)</option>
                <option value="partially">Partially completed (50%+)</option>
                <option value="not_much">Not much / Interrupted</option>
            </select>
        </div>

        <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-3 cnm-u-x390758">
            <div>
                <label for="focusQuestionsAttInput" class="cnm-u-x556be5 cnm-u-font-bold cnm-u-block cnm-u-mb-1">Questions Attempted</label>
                <input type="number" id="focusQuestionsAttInput" value="20" class="cnm-u-w-full cnm-u-xb2255a cnm-u-x20f19d cnm-u-xbbd2b8 cnm-u-xa3dd7f cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x7d5edc">
            </div>
            <div>
                <label for="focusQuestionsSolvInput" class="cnm-u-x556be5 cnm-u-font-bold cnm-u-block cnm-u-mb-1">Questions Solved</label>
                <input type="number" id="focusQuestionsSolvInput" value="18" class="cnm-u-w-full cnm-u-xb2255a cnm-u-x20f19d cnm-u-xbbd2b8 cnm-u-xa3dd7f cnm-u-xb08f71 cnm-u-xeefff2 cnm-u-x7d5edc">
            </div>
        </div>

        <div class="cnm-u-x5bcf6a">
            <label for="focusCompletionNotesInput" class="cnm-u-x556be5 cnm-u-font-bold cnm-u-block cnm-u-mb-1">Short Note / Accomplishment</label>
            <textarea id="focusCompletionNotesInput" placeholder="Mastered key formulas for Chemical Bonding..." class="cnm-u-w-full cnm-u-xe94b03 cnm-u-xb2255a cnm-u-x20f19d cnm-u-xbbd2b8 cnm-u-xa3dd7f cnm-u-xb08f71 cnm-u-xad2a2a cnm-u-xe83667 cnm-u-x7d5edc"></textarea>
        </div>

        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center">
            <span id="lblEarnedXpBadge" class="cnm-u-x309466 cnm-u-x6b1af0 cnm-u-x1b1142">+50 XP Earned</span>
            <button type="button" id="btnSaveCompletionModal" class="cnm-u-x5213f5 cnm-u-x0f094d cnm-u-x067d8a cnm-u-x58faa1 cnm-u-x76ed9a cnm-u-x6b1af0 cnm-u-xdf6710 cnm-u-x8410c9 cnm-u-xc17042">
                🚀 SAVE SESSION
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    // ═══════════════════════════════════════
    // HARDENED FRONTEND ENGINE (DYNAMIC REST URL & EVENT DELEGATED)
    // ═══════════════════════════════════════
    const restNonce      = <?php echo wp_json_encode((string) $restNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const siteUrl        = '<?php echo esc_js($siteUrl); ?>';
    const cnmRestBaseUrl = '<?php echo esc_js($cnmRestBaseUrl); ?>';
    
    const readinessState = {
        phone: false,
        notebook: false,
        quietPlace: false,
        water: false,
        objectiveCheck: false
    };

    let selectedDurationSeconds = 5400; // 90 mins default (5400s)
    let selectedDurationMins = 90;
    let timerInterval = null;
    let sessionState = 'idle'; // 'idle', 'active', 'paused'
    let remainingSeconds = 5400;
    let plannedSeconds = 5400;

    function getFetchNonce() {
        if (restNonce) return restNonce;
        if (window.cnmApiSettings && window.cnmApiSettings.nonce) return window.cnmApiSettings.nonce;
        if (window.wpApiSettings && window.wpApiSettings.nonce) return window.wpApiSettings.nonce;
        return '';
    }

    function getRestUrl(path) {
        const cleanPath = path.replace(/^\//, '').replace(/^cnm-dashboard\/v1\//, '').replace(/^wp-json\/cnm-dashboard\/v1\//, '');
        if (cnmRestBaseUrl) {
            return cnmRestBaseUrl.replace(/\/$/, '') + '/' + cleanPath;
        }
        if (window.cnmApiSettings && window.cnmApiSettings.root) {
            return window.cnmApiSettings.root.replace(/\/$/, '') + '/cnm-dashboard/v1/' + cleanPath;
        }
        if (window.wpApiSettings && window.wpApiSettings.root) {
            return window.wpApiSettings.root.replace(/\/$/, '') + '/cnm-dashboard/v1/' + cleanPath;
        }
        if (siteUrl) {
            return siteUrl.replace(/\/$/, '') + '/wp-json/cnm-dashboard/v1/' + cleanPath;
        }
        return '/wp-json/cnm-dashboard/v1/' + cleanPath;
    }

    function formatTime(seconds) {
        const mins = Math.floor(seconds / 60);
        const secs = seconds % 60;
        return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
    }

    // ═══════════════════════════════════════
    // 1. REAL DOM CHECKBOX READINESS CALCULATION
    // ═══════════════════════════════════════
    window.updateReadinessState = function() {
        const checkboxes = document.querySelectorAll('.focus-check-item, [data-readiness-check]');
        let checkedCount = 0;
        let totalCount = checkboxes.length || 5;

        checkboxes.forEach(cb => {
            if (cb.checked) checkedCount++;
        });

        const countBadges = document.querySelectorAll('#lblReadinessProgressCount');
        countBadges.forEach(badge => {
            badge.textContent = checkedCount + ' / ' + totalCount + ' Required Checks';
            if (checkedCount === totalCount && totalCount > 0) {
                badge.style.color = '#10B981';
                badge.style.background = 'rgba(16,185,129,0.15)';
            } else {
                badge.style.color = '#94A3B8';
                badge.style.background = 'rgba(255,255,255,0.06)';
            }
        });

        const allReady = (checkedCount === totalCount && totalCount > 0);

        const startBtns = document.querySelectorAll('#btnStartFocusBlock');
        startBtns.forEach(btn => {
            if (sessionState === 'idle') {
                if (allReady) {
                    btn.disabled = false;
                    btn.removeAttribute('disabled');
                    btn.style.opacity = '1';
                    btn.style.cursor = 'pointer';
                    btn.style.background = 'linear-gradient(135deg, #F59E0B 0%, #D97706 100%)';
                    btn.style.color = '#0F172A';
                    btn.style.boxShadow = '0 8px 24px rgba(245,158,11,0.4)';
                } else {
                    btn.disabled = true;
                    btn.setAttribute('disabled', 'disabled');
                    btn.style.opacity = '0.5';
                    btn.style.cursor = 'not-allowed';
                    btn.style.background = '#334155';
                    btn.style.color = '#94A3B8';
                    btn.style.boxShadow = 'none';
                }
            }
        });
    };

    // ═══════════════════════════════════════
    // 2. SINGLE SOURCE OF TRUTH TIMER & RING PREVIEW SYNC
    // ═══════════════════════════════════════
    window.updateTimerPreview = function() {
        const displayEls = document.querySelectorAll('#focusTimerDisplay');
        const arcEls     = document.querySelectorAll('#focusTimerProgressArc');

        displayEls.forEach(el => {
            el.textContent = formatTime(remainingSeconds);
        });

        arcEls.forEach(arc => {
            if (plannedSeconds > 0) {
                const circumference = 722.56;
                let progress = 0;

                if (sessionState === 'active' || sessionState === 'paused') {
                    const elapsed = Math.max(0, plannedSeconds - remainingSeconds);
                    progress = Math.max(0, Math.min(1, elapsed / plannedSeconds));
                }

                const offset = circumference * (1 - progress);
                arc.style.strokeDashoffset = offset;
                
                if (sessionState === 'paused') {
                    arc.style.stroke = '#EF4444';
                } else if (sessionState === 'active') {
                    arc.style.stroke = '#10B981';
                } else {
                    arc.style.stroke = '#F59E0B';
                }
            }
        });
    };

    // ═══════════════════════════════════════
    // 3. DURATION SELECTOR INTERACTION
    // ═══════════════════════════════════════
    window.selectFocusDuration = function(mins) {
        if (sessionState !== 'idle') return;

        document.querySelectorAll('.cnm-duration-btn').forEach(btn => {
            btn.classList.remove('active');
            btn.style.background = 'rgba(0,0,0,0.4)';
            btn.style.border = '1px solid rgba(255,255,255,0.15)';
            btn.style.color = '#FFF';
            btn.style.boxShadow = 'none';
        });

        const activeBtns = document.querySelectorAll('#btnDuration' + mins);
        activeBtns.forEach(btn => {
            btn.classList.add('active');
            btn.style.background = 'rgba(245,158,11,0.15)';
            btn.style.border = '1.5px solid #F59E0B';
            btn.style.color = '#F59E0B';
            btn.style.boxShadow = '0 0 12px rgba(245,158,11,0.2)';
        });

        selectedDurationMins = mins;
        selectedDurationSeconds = mins * 60;
        plannedSeconds = selectedDurationSeconds;
        remainingSeconds = selectedDurationSeconds;
        
        document.querySelectorAll('#lblSelectedDurationText').forEach(lbl => {
            lbl.textContent = mins + ' Minutes Session';
        });

        document.querySelectorAll('#lblExpectedXpReward').forEach(xpBadge => {
            xpBadge.textContent = '+' + Math.round(mins * 0.55) + ' XP';
        });

        window.updateTimerPreview();
    };

    window.openCustomDurationModal = function() {
        if (sessionState !== 'idle') return;
        document.querySelectorAll('#focusCustomDurationModal').forEach(m => m.style.display = 'flex');
    };

    window.closeCustomDurationModal = function() {
        document.querySelectorAll('#focusCustomDurationModal').forEach(m => m.style.display = 'none');
    };

    window.applyCustomDuration = function() {
        const inputEl = document.querySelector('#focusCustomMinsInput');
        const val = inputEl ? parseInt(inputEl.value, 10) : 45;
        const mins = Math.max(15, Math.min(300, val || 45));

        document.querySelectorAll('.cnm-duration-btn').forEach(btn => {
            btn.classList.remove('active');
            btn.style.background = 'rgba(0,0,0,0.4)';
            btn.style.border = '1px solid rgba(255,255,255,0.15)';
            btn.style.color = '#FFF';
        });

        document.querySelectorAll('#btnDurationCustom').forEach(btnCustom => {
            btnCustom.classList.add('active');
            btnCustom.style.background = 'rgba(245,158,11,0.15)';
            btnCustom.style.border = '1.5px solid #F59E0B';
            btnCustom.style.color = '#F59E0B';
        });

        document.querySelectorAll('#lblCustomDurationValue').forEach(lblVal => {
            lblVal.textContent = mins + 'm';
        });

        selectedDurationMins = mins;
        selectedDurationSeconds = mins * 60;
        plannedSeconds = selectedDurationSeconds;
        remainingSeconds = selectedDurationSeconds;

        document.querySelectorAll('#lblSelectedDurationText').forEach(lbl => {
            lbl.textContent = mins + ' Minutes Custom Session';
        });

        document.querySelectorAll('#lblExpectedXpReward').forEach(xpBadge => {
            xpBadge.textContent = '+' + Math.round(mins * 0.55) + ' XP';
        });

        window.closeCustomDurationModal();
        window.updateTimerPreview();
    };

    // ═══════════════════════════════════════
    // 4. SESSION CONTROLS & REST API WORKFLOW
    // ═══════════════════════════════════════
    window.startFocusBlockSession = function() {
        const checkboxes = document.querySelectorAll('.focus-check-item, [data-readiness-check]');
        let checkedCount = 0;
        checkboxes.forEach(cb => { if (cb.checked) checkedCount++; });

        if (checkedCount < (checkboxes.length || 5)) {
            if (window.CNMUI) window.CNMUI.toast('Please complete all 5 readiness checklist items before starting.', 'warning');
            return;
        }

        const startBtns = document.querySelectorAll('#btnStartFocusBlock');
        startBtns.forEach(btn => {
            btn.disabled = true;
            btn.textContent = 'Starting Block...';
        });

        const objInput = document.querySelector('#focusObjectiveInput');
        const objective = objInput ? objInput.value : 'Focus Block Session';
        const linkedMissionCard = document.querySelector('#focusLinkedMissionCard');
        const canonicalTaskId = linkedMissionCard ? (linkedMissionCard.getAttribute('data-canonical-task-id') || '') : '';

        const payload = {
            planned_duration_seconds: selectedDurationSeconds,
            planned_duration_minutes: selectedDurationMins,
            objective: objective
        };
        if (canonicalTaskId) {
            payload.mission_id = canonicalTaskId;
        }

        const targetUrl = getRestUrl('refocus/session/start');
        console.log('[CNM Focus] Sending Start Session Request:', targetUrl, payload);

        fetch(targetUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify(payload)
        })
        .then(async response => {
            const rawText = await response.text();

            let data = null;
            try {
                data = JSON.parse(rawText);
            } catch (jsonErr) {
                console.error('[CNM Focus] Non-JSON start response:', response.status);
                startBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = "I'M READY → START BLOCK";
                });
                if (window.CNMUI) window.CNMUI.toast('Could not save focus block. Please retry.', 'error');
                return;
            }

            if (response.ok && data && data.success) {
                try {
                    sessionState = 'active';
                    const session = data.session || data.active_session || {};
                    plannedSeconds = session.planned_duration_seconds ? parseInt(session.planned_duration_seconds, 10) : selectedDurationSeconds;
                    remainingSeconds = (data.remaining_seconds !== undefined) ? parseInt(data.remaining_seconds, 10) : plannedSeconds;
                    
                    document.querySelectorAll('#btnStartFocusBlock').forEach(b => b.style.display = 'none');
                    document.querySelectorAll('#focusActiveControls').forEach(c => c.style.display = 'flex');
                    document.querySelectorAll('#focusPreblockCheckSection').forEach(s => s.style.display = 'none');
                    document.querySelectorAll('#focusTopConfigGrid').forEach(g => g.style.opacity = '0.4');

                    document.querySelectorAll('.cnm-duration-btn').forEach(b => {
                        b.style.pointerEvents = 'none';
                        b.style.opacity = '0.5';
                    });
                    
                    document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
                        titleEl.textContent = 'DEEP WORK SESSION IN PROGRESS';
                        titleEl.style.color = '#10B981';
                    });

                    startLocalTimer();
                    window.updateTimerPreview();
                } catch (uiErr) {
                    console.error('[CNM Focus] UI Transition Error:', uiErr);
                }
            } else {
                startBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = "I'M READY → START BLOCK";
                });
                const msg = (data && data.error) || (data && data.message) || 'Your focus block could not be started. Please try again.';
                if (window.CNMUI) window.CNMUI.toast(msg, 'error');
            }
        })
        .catch(err => {
            startBtns.forEach(btn => {
                btn.disabled = false;
                btn.textContent = "I'M READY → START BLOCK";
            });
            console.error('[CNM Focus] Start Session Fetch Exception:', err);
            if (window.CNMUI) window.CNMUI.toast('Could not start focus block. Please check your connection and try again.', 'error');
        });
    };

    function startLocalTimer() {
        clearInterval(timerInterval);
        timerInterval = setInterval(function() {
            if (sessionState === 'active') {
                if (remainingSeconds > 0) {
                    remainingSeconds--;
                    window.updateTimerPreview();
                } else {
                    clearInterval(timerInterval);
                    openCompletionModal();
                }
            }
        }, 1000);
    }

    window.togglePauseFocusBlock = function() {
        const nextAction = sessionState === 'active' ? 'pause' : 'resume';

        fetch(getRestUrl('refocus/session/pause'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify({ action: nextAction })
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success) {
                if (nextAction === 'pause') {
                    sessionState = 'paused';
                    document.querySelectorAll('#btnPauseFocusBlock').forEach(b => b.textContent = '▶️ RESUME');
                    document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
                        titleEl.textContent = 'SESSION PAUSED';
                        titleEl.style.color = '#EF4444';
                    });
                } else {
                    sessionState = 'active';
                    document.querySelectorAll('#btnPauseFocusBlock').forEach(b => b.textContent = '⏸️ PAUSE');
                    document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
                        titleEl.textContent = 'DEEP WORK SESSION IN PROGRESS';
                        titleEl.style.color = '#10B981';
                    });
                }
                if (data.remaining_seconds !== undefined) remainingSeconds = data.remaining_seconds;
                window.updateTimerPreview();
            }
        });
    };

    window.openDistractionModal = function() {
        document.querySelectorAll('#focusDistractionModal').forEach(m => m.style.display = 'flex');
    };

    window.closeDistractionModal = function() {
        document.querySelectorAll('#focusDistractionModal').forEach(m => m.style.display = 'none');
    };

    window.submitDistractionCategory = function(cat) {
        fetch(getRestUrl('refocus/session/distraction'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify({ category: cat })
        })
        .then(res => res.json())
        .then(() => {
            window.closeDistractionModal();
            document.querySelectorAll('#focusNotificationMessage').forEach(msg => msg.textContent = '⚡ Distraction logged: ' + cat);
            document.querySelectorAll('#focusNotificationBanner').forEach(banner => banner.style.display = 'flex');
        });
    };

    function openCompletionModal() {
        const actualMins = Math.round((plannedSeconds - remainingSeconds) / 60);
        const xp = Math.round(actualMins * 0.55);
        
        document.querySelectorAll('#lblCompletionModalSummary').forEach(el => el.textContent = 'Completed ' + actualMins + ' minutes of deep focus!');
        document.querySelectorAll('#lblEarnedXpBadge').forEach(el => el.textContent = '+' + xp + ' XP Earned');
        document.querySelectorAll('#focusCompletionModal').forEach(m => m.style.display = 'flex');
    }

    window.endFocusBlockEarly = async function() {
        const confirmed = window.CNMUI
            ? await window.CNMUI.confirm('End this focus block session early? Recorded focus time will be preserved.', {
                title: 'End Focus Block Early',
                confirmText: 'End Session',
                cancelText: 'Keep Focusing'
            })
            : false;
        if (confirmed) {
            openCompletionModal();
        }
    };

    window.submitSessionCompletionModal = function() {
        const saveBtns = document.querySelectorAll('#btnSaveCompletionModal');
        saveBtns.forEach(btn => {
            btn.disabled = true;
            btn.textContent = 'Saving...';
        });

        const levelSelect = document.querySelector('#focusCompletionLevelSelect');
        const level       = levelSelect ? levelSelect.value : 'fully';
        const attInput    = document.querySelector('#focusQuestionsAttInput');
        const att         = attInput ? (parseInt(attInput.value, 10) || 0) : 0;
        const solvInput   = document.querySelector('#focusQuestionsSolvInput');
        const solv        = solvInput ? (parseInt(solvInput.value, 10) || 0) : 0;
        const notesInput  = document.querySelector('#focusCompletionNotesInput');
        const notes       = notesInput ? notesInput.value : '';

        fetch(getRestUrl('refocus/session/complete'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify({
                planned_duration_seconds: plannedSeconds,
                duration_seconds: plannedSeconds - remainingSeconds,
                completion_level: level,
                completion_status: 'completed',
                questions_attempted: att,
                questions_solved: solv,
                notes: notes
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success) {
                document.querySelectorAll('#focusCompletionModal').forEach(m => m.style.display = 'none');
                saveBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = '🚀 SAVE SESSION';
                });
                if (data.today_execution && data.weekly_execution) {
                    window.updateExecutionSummaryUI(data.today_execution, data.weekly_execution);
                }
                window.refreshExecutionAndHistoryUI();
                window.resetTimerToIdleState();
                window.dispatchEvent(new CustomEvent('cnm:focus-block-completed', { detail: data }));
            } else {
                saveBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = '🚀 SAVE SESSION';
                });
                if (window.CNMUI) window.CNMUI.toast((data && data.error) || 'Could not save session. Please try again.', 'error');
            }
        });
    };

    window.resetTimerToIdleState = function() {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        sessionState = 'idle';
        document.querySelectorAll('#focusActiveControls').forEach(c => c.style.display = 'none');
        document.querySelectorAll('#btnStartFocusBlock').forEach(b => b.style.display = 'inline-block');
        document.querySelectorAll('#focusPreblockCheckSection').forEach(s => s.style.display = 'block');
        document.querySelectorAll('#focusTopConfigGrid').forEach(g => g.style.opacity = '1');

        document.querySelectorAll('.cnm-duration-btn').forEach(b => {
            b.style.pointerEvents = 'auto';
            b.style.opacity = '1';
        });

        document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
            titleEl.textContent = 'READY TO LAUNCH FOCUS BLOCK';
            titleEl.style.color = '#F59E0B';
        });

        remainingSeconds = plannedSeconds;
        if (typeof window.updateTimerPreview === 'function') {
            window.updateTimerPreview();
        }
    };

    window.updateExecutionSummaryUI = function(todayExec, weekExec) {
        if (todayExec) {
            const tBlocks = parseInt(todayExec.completed_blocks, 10) || 0;
            const tMins   = todayExec.focused_minutes !== undefined ? todayExec.focused_minutes : 0;
            document.querySelectorAll('#todayBlocksVal').forEach(el => el.textContent = tBlocks);
            document.querySelectorAll('#todayBlocksLabel').forEach(el => el.textContent = tBlocks === 1 ? 'Block' : 'Blocks');
            document.querySelectorAll('#todayMinsVal').forEach(el => el.textContent = tMins);
        }
        if (weekExec) {
            const wBlocks = parseInt(weekExec.completed_blocks, 10) || 0;
            const wHours  = weekExec.focused_hours !== undefined ? weekExec.focused_hours : 0;
            document.querySelectorAll('#weekBlocksVal').forEach(el => el.textContent = wBlocks);
            document.querySelectorAll('#weekBlocksLabel').forEach(el => el.textContent = wBlocks === 1 ? 'Block' : 'Blocks');
            document.querySelectorAll('#weekHoursVal').forEach(el => el.textContent = wHours);
        }
    };

    window.refreshExecutionAndHistoryUI = function() {
        fetch(getRestUrl('refocus/history'), {
            headers: { 'X-WP-Nonce': getFetchNonce() },
            credentials: 'same-origin'
        })
        .then(res => res.json())
        .then(data => {
            if (!data || !data.success) return;
            if (data.today_execution && data.weekly_execution) {
                window.updateExecutionSummaryUI(data.today_execution, data.weekly_execution);
            }
            if (Array.isArray(data.history)) {
                window.renderHistoryGrid(data.history);
            }
        })
        .catch(err => console.error('Error refreshing history UI:', err));
    };

    window.renderHistoryGrid = function(items) {
        const badgeEl = document.querySelector('#focusHistoryCountBadge');
        if (badgeEl) {
            badgeEl.textContent = items.length + ' Recorded Sessions';
        }
        const gridEl = document.querySelector('#focusHistoryGrid');
        if (!gridEl) return;

        if (!items || items.length === 0) {
            gridEl.innerHTML = '<div class="cnm-u-x90e9d2 cnm-u-text-center cnm-u-xcee304 cnm-u-x175d91 cnm-u-x309466">🎯 No focus sessions completed yet. Select your duration above and start your first block!</div>';
            return;
        }

        let html = '';
        items.forEach(item => {
            const status = item.completion_status || 'completed';
            const statusBadge = status === 'completed' 
                ? '<span class="cnm-u-x1b1142 cnm-u-font-bold">Completed ✓</span>' 
                : '<span class="cnm-u-xce8662 cnm-u-font-bold">Abandoned / Partial</span>';
            const dateStr = item.completed_at ? item.completed_at.substring(0, 10) : 'Recent';
            const actualMins = Math.round((parseInt(item.duration_seconds, 10) || 0) / 60);
            const rawObj = item.objective || 'Focus Block Session';
            const obj = String(rawObj).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

            html += `
                <div class="cnm-u-xa38688 cnm-u-x2acde7 cnm-u-x420aab cnm-u-x872b66 cnm-u-flex cnm-u-flex-col cnm-u-justify-between">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-x2d98ad">
                        <div>
                            <div class="cnm-u-font-bold cnm-u-x22baad cnm-u-xbbd2b8 cnm-u-xcdbb71">${obj}</div>
                            <div class="cnm-u-x7a4594 cnm-u-x175d91">${dateStr}</div>
                        </div>
                        <div class="cnm-u-x7a4594 cnm-u-xebf01a cnm-u-xb08f71 cnm-u-x99cb54">
                            ${statusBadge}
                        </div>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-x794732 cnm-u-x885f72 cnm-u-xad2a2a cnm-u-xe055ae">
                        <span>⏱️ <strong>${actualMins} mins</strong> focused</span>
                        <span class="cnm-u-xce8662 cnm-u-font-bold">+${item.xp_earned || 0} XP</span>
                    </div>
                </div>
            `;
        });
        gridEl.innerHTML = html;
    };

    window.resumeActiveFocusSession = function() {
        sessionState = 'active';
        document.querySelectorAll('#focusActiveRecoveryBanner').forEach(b => b.style.display = 'none');
        document.querySelectorAll('#btnStartFocusBlock').forEach(b => b.style.display = 'none');
        document.querySelectorAll('#focusActiveControls').forEach(c => c.style.display = 'flex');
        document.querySelectorAll('#focusPreblockCheckSection').forEach(s => s.style.display = 'none');
        document.querySelectorAll('#focusTopConfigGrid').forEach(g => g.style.opacity = '0.4');

        document.querySelectorAll('.cnm-duration-btn').forEach(b => {
            b.style.pointerEvents = 'none';
            b.style.opacity = '0.5';
        });
        
        document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
            titleEl.textContent = 'DEEP WORK SESSION IN PROGRESS';
            titleEl.style.color = '#10B981';
        });
        startLocalTimer();
    };

    window.abandonActiveFocusSession = function() {
        fetch(getRestUrl('refocus/session/abandon'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            }
        })
        .then(() => window.location.reload());
    };

    // ═══════════════════════════════════════
    // 5. GLOBAL EVENT DELEGATION LISTENER
    // ═══════════════════════════════════════
    document.addEventListener('change', function(e) {
        if (e.target && (e.target.classList.contains('focus-check-item') || e.target.hasAttribute('data-readiness-check'))) {
            window.updateReadinessState();
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target && e.target.id === 'focusObjectiveInput') {
            window.updateReadinessState();
        }
    });

    document.addEventListener('click', function(e) {
        const durationBtn = e.target.closest('.cnm-duration-btn');
        if (durationBtn) {
            const mins = durationBtn.getAttribute('data-mins');
            if (mins === 'custom') {
                window.openCustomDurationModal();
            } else if (mins) {
                window.selectFocusDuration(parseInt(mins, 10));
            }
            return;
        }

        if (e.target && e.target.id === 'btnStartFocusBlock') {
            window.startFocusBlockSession();
            return;
        }

        if (e.target && e.target.id === 'btnPauseFocusBlock') {
            window.togglePauseFocusBlock();
            return;
        }

        if (e.target && e.target.id === 'btnLogDistraction') {
            window.openDistractionModal();
            return;
        }

        if (e.target && e.target.id === 'btnEndFocusBlock') {
            window.endFocusBlockEarly();
            return;
        }

        const distCatBtn = e.target.closest('.btn-distraction-cat');
        if (distCatBtn) {
            const cat = distCatBtn.getAttribute('data-cat');
            if (cat) window.submitDistractionCategory(cat);
            return;
        }

        if (e.target && e.target.id === 'btnCancelCustomDuration') {
            window.closeCustomDurationModal();
            return;
        }
        if (e.target && e.target.id === 'btnApplyCustomDuration') {
            window.applyCustomDuration();
            return;
        }
        if (e.target && e.target.id === 'btnCloseDistractionModal') {
            window.closeDistractionModal();
            return;
        }
        if (e.target && e.target.id === 'btnSaveCompletionModal') {
            window.submitSessionCompletionModal();
            return;
        }
    });

    // Initial check for active session recovery
    fetch(getRestUrl('refocus/session/active'), {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': getFetchNonce() }
    })
    .then(res => res.json())
    .then(data => {
        if (data && data.found) {
            const active = data.active_session;
            sessionState = active.session_state;
            remainingSeconds = data.remaining_seconds || 0;
            plannedSeconds = active.planned_duration_seconds || 5400;
            selectedDurationMins = Math.round(plannedSeconds / 60);
            selectedDurationSeconds = plannedSeconds;

            document.querySelectorAll('#focusActiveRecoveryBanner').forEach(b => b.style.display = 'flex');

            document.querySelectorAll('.cnm-duration-btn').forEach(b => {
                b.style.pointerEvents = 'none';
                b.style.opacity = '0.5';
            });
            
            if (sessionState === 'paused') {
                document.querySelectorAll('#btnPauseFocusBlock').forEach(b => b.textContent = '▶️ RESUME');
            }
            window.updateTimerPreview();
        }
    })
    .catch(err => {
        console.error('Active session check error:', err);
    });

    // Pre-select suggested duration from Daily Missions / Weekly Planner handoff when idle (never auto-starting timer)
    const initSuggestedMins = <?php echo (int) ($effectiveSuggestedDuration ?? 0); ?>;
    if (sessionState === 'idle' && initSuggestedMins >= 15 && initSuggestedMins <= 300) {
        if ([60, 90, 120].includes(initSuggestedMins)) {
            window.selectFocusDuration(initSuggestedMins);
        } else {
            document.querySelectorAll('#focusCustomMinsInput').forEach(inp => { inp.value = String(initSuggestedMins); });
            window.applyCustomDuration();
        }
    }

    window.updateReadinessState();
    window.updateTimerPreview();
})();
</script>
