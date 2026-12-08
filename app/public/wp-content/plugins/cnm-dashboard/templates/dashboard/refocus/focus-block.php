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

<div class="cnm-focus-wrapper" id="focusBlockLauncherWrapper" style="width:100%; max-width:1360px; margin:0 auto; padding:10px 24px 40px 24px; box-sizing:border-box; color:#FFFFFF; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">

    <!-- ═══════════════════════════════════════
         1. CLEAN HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-focus-header" style="display:flex; justify-space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:24px; border-bottom:1px solid rgba(255,255,255,0.08); padding-bottom:18px;">
        <div>
            <div style="display:flex; align-items:center; gap:14px; margin-bottom:6px; flex-wrap:wrap;">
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
                    <a href="<?php echo esc_url($dmBackUrl); ?>" id="cnm-focus-back-daily-missions-link" style="color:#F59E0B; text-decoration:none; font-size:13px; font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                        ← Back to Daily Missions
                    </a>
                <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'weekly_planner'): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" id="cnm-focus-back-weekly-planner-link" style="color:#F59E0B; text-decoration:none; font-size:13px; font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                        ← Back to Weekly Planner
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" id="cnm-focus-back-refocus-link" style="color:#F59E0B; text-decoration:none; font-size:13px; font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                    ← Back to REFOCUS Overview
                </a>
            </div>
            <h1 style="font-size:28px; font-weight:800; color:#FFFFFF; margin:0; letter-spacing:0.5px; line-height:1.2;">
                FOCUS BLOCK LAUNCHER™
            </h1>
            <p style="color:rgba(255,255,255,0.7); font-size:14px; margin:4px 0 0 0;">
                Deep work. Zero distractions. Maximum output.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <div style="background:rgba(15,23,42,0.85); border:1px solid rgba(245,158,11,0.3); padding:8px 16px; border-radius:10px; display:flex; align-items:center; gap:14px; box-shadow:0 4px 12px rgba(0,0,0,0.3);">
                <div>
                    <span style="color:rgba(255,255,255,0.5); display:block; font-size:10px; font-weight:700; text-transform:uppercase;">Student</span>
                    <strong style="color:#FFF; font-size:13px;"><?php echo esc_html((string) $studentName); ?></strong>
                </div>
                <div style="border-left:1px solid rgba(255,255,255,0.15); padding-left:14px;">
                    <span style="color:rgba(255,255,255,0.5); display:block; font-size:10px; font-weight:700; text-transform:uppercase;">Target Exam</span>
                    <strong style="color:#F59E0B; font-size:13px;"><?php echo esc_html($targetExam); ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- ACTIVE SESSION RECOVERY BANNER (Hidden unless active session exists) -->
    <div id="focusActiveRecoveryBanner" style="display:<?php echo $dbActiveSession ? 'flex' : 'none'; ?>; background:rgba(245,158,11,0.12); border:1.5px solid #F59E0B; color:#FDE68A; padding:16px 20px; border-radius:12px; margin-bottom:24px; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:14px; box-shadow:0 8px 24px rgba(245,158,11,0.15);">
        <div style="display:flex; align-items:center; gap:12px;">
            <span style="font-size:24px;">⚡</span>
            <div>
                <strong style="font-size:15px; color:#FFF; display:block;">Active Focus Block Found</strong>
                <div style="font-size:12.5px; color:rgba(255,255,255,0.85); margin-top:2px;" id="focusActiveRecoveryText">
                    You have an active session in progress. Server timestamp tracking preserves your exact countdown state.
                </div>
            </div>
        </div>
        <div style="display:flex; gap:10px;">
            <button type="button" id="btnBannerResume" style="background:#F59E0B; color:#0F172A; border:none; padding:10px 18px; border-radius:8px; font-weight:800; font-size:13px; cursor:pointer; box-shadow:0 4px 12px rgba(245,158,11,0.3);" onclick="resumeActiveFocusSession();">
                ▶ Resume Session
            </button>
            <button type="button" id="btnBannerEnd" style="background:rgba(255,255,255,0.1); color:#FFF; border:1px solid rgba(255,255,255,0.25); padding:10px 16px; border-radius:8px; font-size:13px; font-weight:600; cursor:pointer;" onclick="abandonActiveFocusSession();">
                ⏹️ End Session
            </button>
        </div>
    </div>

    <!-- SUCCESS / NOTIFICATION TOAST BANNER -->
    <div id="focusNotificationBanner" style="display:none; background:rgba(16,185,129,0.15); border:1px solid #10B981; color:#A7F3D0; padding:12px 18px; border-radius:10px; margin-bottom:20px; font-size:13px; justify-content:space-between; align-items:center;">
        <span id="focusNotificationMessage">✓ Action successful.</span>
        <button type="button" style="background:none; border:none; color:#A7F3D0; font-size:18px; cursor:pointer; padding:0 4px;" onclick="document.getElementById('focusNotificationBanner').style.display='none';">✕</button>
    </div>

    <!-- ═══════════════════════════════════════
         2. DURATION SELECTOR + TODAY'S MISSION (TOP GRID)
    ════════════════════════════════════════ -->
    <div id="focusTopConfigGrid" style="display:grid; grid-template-columns: 1fr 1fr; gap:24px; margin-bottom:28px; transition:opacity 0.3s;">

        <!-- DURATION SELECTOR CARD -->
        <div class="cnm-card cnm-glass-card" style="padding:24px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:14px; display:flex; flex-direction:column; justify-content:space-between; box-shadow:0 8px 24px rgba(0,0,0,0.4);">
            <div>
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
                    <h3 style="font-size:15px; font-weight:800; color:#F59E0B; margin:0; letter-spacing:0.5px; text-transform:uppercase;">
                        FOCUS BLOCK DURATION
                    </h3>
                    <span style="font-size:11px; padding:3px 9px; border-radius:6px; background:rgba(245,158,11,0.15); border:1px solid rgba(245,158,11,0.4); color:#F59E0B; font-weight:700;">
                        Recommended: <?php echo (int) $recDuration; ?> mins
                    </span>
                </div>
                <p style="font-size:12px; color:rgba(255,255,255,0.65); margin:0 0 16px 0; line-height:1.4;">
                    Select your focus execution block. <?php echo esc_html((string) $recReason); ?>
                </p>

                <!-- DURATION BUTTONS GRID -->
                <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:10px; margin-bottom:16px;" id="focusDurationButtonsGrid">
                    <button type="button" class="cnm-duration-btn" id="btnDuration60" data-mins="60" style="background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px 8px; border-radius:8px; cursor:pointer; text-align:center; transition:all 0.2s;">
                        <div style="font-size:16px; font-weight:900;">60m</div>
                        <div style="font-size:10px; color:rgba(255,255,255,0.6); margin-top:2px;">Standard</div>
                    </button>

                    <button type="button" class="cnm-duration-btn active" id="btnDuration90" data-mins="90" style="background:rgba(245,158,11,0.15); border:1.5px solid #F59E0B; color:#F59E0B; padding:12px 8px; border-radius:8px; cursor:pointer; text-align:center; transition:all 0.2s; box-shadow:0 0 12px rgba(245,158,11,0.2);">
                        <div style="font-size:16px; font-weight:900;">90m</div>
                        <div style="font-size:10px; color:#F59E0B; margin-top:2px; font-weight:700;">Deep Work</div>
                    </button>

                    <button type="button" class="cnm-duration-btn" id="btnDuration120" data-mins="120" style="background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px 8px; border-radius:8px; cursor:pointer; text-align:center; transition:all 0.2s;">
                        <div style="font-size:16px; font-weight:900;">120m</div>
                        <div style="font-size:10px; color:rgba(255,255,255,0.6); margin-top:2px;">Power</div>
                    </button>

                    <button type="button" class="cnm-duration-btn" id="btnDurationCustom" data-mins="custom" style="background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px 8px; border-radius:8px; cursor:pointer; text-align:center; transition:all 0.2s;">
                        <div style="font-size:16px; font-weight:900;">Custom</div>
                        <div style="font-size:10px; color:rgba(255,255,255,0.6); margin-top:2px;" id="lblCustomDurationValue">15–300m</div>
                    </button>
                </div>
            </div>

            <div style="font-size:11.5px; color:rgba(255,255,255,0.55); text-align:right; border-top:1px solid rgba(255,255,255,0.08); padding-top:10px;">
                Selected: <strong id="lblSelectedDurationText" style="color:#FFF;">90 Minutes Deep Work Session</strong>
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
        <div class="cnm-card cnm-glass-card" id="focusLinkedMissionCard" data-canonical-task-id="<?php echo esc_attr($linkedCanonicalTask['id'] ?? ''); ?>" data-canonical-objective="<?php echo esc_attr($linkedCanonicalTask['objective'] ?? ''); ?>" data-canonical-source="<?php echo esc_attr($linkedCanonicalTask['source'] ?? $requestedFocusSource); ?>" data-suggested-duration="<?php echo (int) $effectiveSuggestedDuration; ?>" data-linked-activity="<?php echo esc_attr($requestedLinkedActivity); ?>" style="padding:24px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:14px; display:flex; flex-direction:column; justify-content:space-between; box-shadow:0 8px 24px rgba(0,0,0,0.4);">
            <div>
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                    <h3 style="font-size:15px; font-weight:800; color:#F59E0B; margin:0; letter-spacing:0.5px; text-transform:uppercase;">
                        TODAY'S FOCUS MISSION
                    </h3>
                    <span id="focusMissionSourceBadge" style="font-size:10.5px; padding:3px 9px; border-radius:6px; background:rgba(16,185,129,0.15); border:1px solid rgba(16,185,129,0.35); color:#10B981; font-weight:700;">
                        <?php echo $linkedCanonicalTask ? 'REFOCUS Mission Linked' : ($todayMission ? 'Daily Mission Linked' : 'Manual Objective'); ?>
                    </span>
                </div>

                <?php if ($linkedCanonicalTask): ?>
                    <div id="focusCanonicalMissionBox" style="background:rgba(0,0,0,0.4); border:1px solid rgba(245,158,11,0.35); border-radius:8px; padding:14px; margin-bottom:12px;">
                        <div id="focusCanonicalMissionMeta" style="font-size:11px; font-weight:700; color:#F59E0B; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:4px;">
                            <?php echo esc_html($linkedCanonicalTask['subject']); ?> &middot; <?php echo esc_html($linkedCanonicalTask['task_type']); ?>
                            <?php if (!empty($linkedCanonicalTask['duration'])): ?>
                                &middot; <?php echo (int) $linkedCanonicalTask['duration']; ?>m planned
                            <?php endif; ?>
                        </div>
                        <div id="focusCanonicalMissionTitle" style="font-size:14.5px; font-weight:800; color:#FFF; margin-bottom:6px; line-height:1.35;">
                            <?php echo esc_html($linkedCanonicalTask['title']); ?>
                        </div>
                        <?php if (!empty($linkedCanonicalTask['objective'])): ?>
                            <div id="focusCanonicalMissionObjective" style="font-size:12.5px; color:rgba(255,255,255,0.88); line-height:1.4; margin-bottom:4px;">
                                <strong style="color:#FDE68A;">Objective:</strong> <?php echo esc_html($linkedCanonicalTask['objective']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($linkedCanonicalTask['completion_criterion'])): ?>
                            <div id="focusCanonicalMissionCriterion" style="font-size:12px; color:rgba(255,255,255,0.75); line-height:1.4;">
                                <strong style="color:#FDE68A;">Done means:</strong> <?php echo esc_html($linkedCanonicalTask['completion_criterion']); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($requestedLinkedActivity !== ''): ?>
                            <div id="focusCanonicalMissionActivity" style="font-size:12px; color:#93C5FD; line-height:1.4; margin-top:6px;">
                                <strong style="color:#BFDBFE;">Linked activity:</strong>
                                <?php if ($requestedLinkedActivityUrl !== ''): ?>
                                    <a href="<?php echo esc_url($requestedLinkedActivityUrl); ?>" style="color:#93C5FD; text-decoration:underline;"><?php echo esc_html($requestedLinkedActivity); ?></a>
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
                    <div style="background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.1); border-radius:8px; padding:14px; margin-bottom:12px;">
                        <div style="font-size:14px; font-weight:800; color:#FFF; margin-bottom:4px;">
                            <?php echo esc_html($todayMission['subject'] ?? 'Chemistry'); ?> — <?php echo esc_html($todayMission['title'] ?? 'Chemical Bonding Practice'); ?>
                        </div>
                        <div style="font-size:12px; color:rgba(255,255,255,0.7); line-height:1.4;">
                            <?php echo esc_html($todayMission['notes'] ?? 'Master key concepts and build problem-solving speed.'); ?>
                        </div>
                    </div>
                    <input type="hidden" id="focusObjectiveInput" value="<?php echo esc_attr(($todayMission['subject'] ?? 'Study') . ' — ' . ($todayMission['title'] ?? 'Focus Session')); ?>">
                <?php else: ?>
                    <div style="margin-bottom:12px;">
                        <label for="focusObjectiveInput" style="font-size:11.5px; font-weight:700; color:rgba(255,255,255,0.85); display:block; margin-bottom:6px;">WHAT WILL YOU WORK ON?</label>
                        <input type="text" id="focusObjectiveInput" value="Chemical Bonding — 20 Questions Practice" placeholder="Enter your study objective for this block..." style="width:100%; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.2); color:#FFF; padding:11px 14px; border-radius:8px; font-size:13px; box-sizing:border-box; outline:none;">
                    </div>
                <?php endif; ?>
            </div>

            <div style="display:flex; justify-content:space-between; align-items:center; font-size:11.5px; color:rgba(255,255,255,0.7); border-top:1px solid rgba(255,255,255,0.08); padding-top:10px;">
                <span><?php echo $linkedCanonicalTask ? 'Outcome confirmation stays in your planner after timer completes.' : 'Priority: <strong style="color:#F59E0B;">Priority 1</strong>'; ?></span>
                <span>Expected Reward: <strong style="color:#10B981;" id="lblExpectedXpReward">+50 XP</strong></span>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         3. HERO RADIAL TIMER & FOCUS AREA (CENTER HERO)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" id="focusHeroTimerCard" style="padding:40px 24px; background:radial-gradient(circle at center, #1E293B 0%, #0F172A 100%); border:1.5px solid rgba(245,158,11,0.35); border-radius:18px; margin-bottom:32px; text-align:center; box-shadow:0 16px 48px rgba(0,0,0,0.6); position:relative;">
        
        <div id="focusSessionStateTitle" style="font-size:13px; font-weight:800; color:#F59E0B; letter-spacing:2.5px; text-transform:uppercase; margin-bottom:16px;">
            GET READY TO FOCUS
        </div>

        <!-- RADIAL TIMER SVG CONTAINER -->
        <div style="position:relative; width:280px; height:280px; margin:0 auto 24px auto;">
            <svg width="280" height="280" viewBox="0 0 280 280" style="transform:rotate(-90deg);">
                <!-- Background Circle -->
                <circle cx="140" cy="140" r="115" stroke="rgba(255,255,255,0.08)" stroke-width="14" fill="none" />
                <!-- Animated Progress Arc (Radius=115, Circumference = 2 * PI * 115 = 722.56) -->
                <circle id="focusTimerProgressArc" cx="140" cy="140" r="115" stroke="#F59E0B" stroke-width="14" stroke-linecap="round" fill="none" stroke-dasharray="722.56" stroke-dashoffset="722.56" style="transition: stroke-dashoffset 0.5s linear, stroke 0.3s;" />
            </svg>

            <!-- CENTER TIMER TEXT -->
            <div style="position:absolute; top:0; left:0; width:100%; height:100%; display:flex; flex-direction:column; align-items:center; justify-content:center;">
                <div id="focusTimerDisplay" style="font-size:56px; font-weight:900; color:#FFFFFF; letter-spacing:1px; font-variant-numeric:tabular-nums; line-height:1;">
                    90:00
                </div>
                <div id="focusTimerSubLabel" style="font-size:12.5px; color:rgba(255,255,255,0.7); margin-top:8px; font-weight:600;">
                    Deep Work Session
                </div>
            </div>
        </div>

        <p id="focusQuoteText" style="font-size:13.5px; color:rgba(255,255,255,0.75); margin:0 0 28px 0; font-style:italic;">
            "No breaks. No notifications. Just progress."
        </p>

        <!-- ═══════════════════════════════════════
             4. PRE-BLOCK CHECKLIST & PRIMARY CONTROLS
        ════════════════════════════════════════ -->
        <div id="focusPreblockCheckSection" style="max-width:560px; margin:0 auto 24px auto; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.12); border-radius:12px; padding:20px; text-align:left;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                <div style="font-size:12px; font-weight:800; color:#F59E0B; letter-spacing:1px; text-transform:uppercase;">
                    PRE-BLOCK READINESS CHECK
                </div>
                <span id="lblReadinessProgressCount" style="font-size:11px; font-weight:700; color:#94A3B8; background:rgba(255,255,255,0.06); padding:2px 8px; border-radius:4px;">
                    0 / 5 Required Checks
                </span>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; font-size:12.5px; color:rgba(255,255,255,0.9);">
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <input type="checkbox" class="focus-check-item" data-readiness-check="phone" style="accent-color:#F59E0B; width:16px; height:16px;"> Phone away
                </label>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <input type="checkbox" class="focus-check-item" data-readiness-check="notebook" style="accent-color:#F59E0B; width:16px; height:16px;"> Notebook & pen ready
                </label>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <input type="checkbox" class="focus-check-item" data-readiness-check="quietPlace" style="accent-color:#F59E0B; width:16px; height:16px;"> Quiet environment
                </label>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer;">
                    <input type="checkbox" class="focus-check-item" data-readiness-check="water" style="accent-color:#F59E0B; width:16px; height:16px;"> Water nearby
                </label>
                <label style="display:flex; align-items:center; gap:10px; cursor:pointer; grid-column:1/-1;">
                    <input type="checkbox" class="focus-check-item" data-readiness-check="objectiveCheck" style="accent-color:#F59E0B; width:16px; height:16px;"> Clear objective established
                </label>
            </div>
        </div>

        <!-- MAIN ACTION BUTTONS -->
        <div id="focusControlsContainer" style="max-width:500px; margin:0 auto; display:flex; flex-direction:column; gap:12px;">
            <!-- IDLE STATE BUTTON (Disabled initially until 5/5 readiness checks selected) -->
            <button type="button" id="btnStartFocusBlock" disabled style="width:100%; background:#334155; color:#94A3B8; border:none; padding:16px; border-radius:10px; font-weight:800; font-size:16px; cursor:not-allowed; opacity:0.5; box-shadow:none; transition:all 0.2s;">
                I'M READY → START BLOCK
            </button>

            <!-- ACTIVE / RUNNING CONTROLS (Hidden by default) -->
            <div id="focusActiveControls" style="display:none; gap:12px;">
                <button type="button" id="btnPauseFocusBlock" style="flex:1; background:rgba(245,158,11,0.2); border:1.5px solid #F59E0B; color:#F59E0B; padding:14px; border-radius:10px; font-weight:800; font-size:14px; cursor:pointer;">
                    ⏸️ PAUSE
                </button>
                <button type="button" id="btnLogDistraction" style="flex:1; background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.25); color:#FFF; padding:14px; border-radius:10px; font-weight:700; font-size:14px; cursor:pointer;">
                    ⚡ LOG DISTRACTION
                </button>
                <button type="button" id="btnEndFocusBlock" style="flex:1; background:rgba(239,68,68,0.2); border:1.5px solid #EF4444; color:#FCA5A5; padding:14px; border-radius:10px; font-weight:800; font-size:14px; cursor:pointer;">
                    ⏹️ END BLOCK
                </button>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         5. TODAY + WEEKLY EXECUTION SUMMARY
    ════════════════════════════════════════ -->
    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:24px; margin-bottom:32px;">
        <div class="cnm-card cnm-glass-card" style="padding:22px 24px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.1); border-radius:14px; display:flex; justify-content:space-between; align-items:center; box-shadow:0 4px 16px rgba(0,0,0,0.3);">
            <div>
                <span style="font-size:10.5px; font-weight:800; color:#F59E0B; letter-spacing:1px; display:block; margin-bottom:4px; text-transform:uppercase;">TODAY'S EXECUTION</span>
                <div style="font-size:24px; font-weight:900; color:#FFF;">
                    <span id="todayBlocksVal"><?php echo (int) $todayCompletedCount; ?></span> <span id="todayBlocksLabel"><?php echo $todayCompletedCount === 1 ? 'Block' : 'Blocks'; ?></span> <span style="font-size:14px; font-weight:600; color:rgba(255,255,255,0.65);">/ <span id="todayMinsVal"><?php echo (int) $todayFocusMins; ?></span> min focused</span>
                </div>
            </div>
            <div style="width:44px; height:44px; border-radius:10px; background:rgba(245,158,11,0.15); border:1px solid #F59E0B; color:#F59E0B; font-size:20px; display:flex; align-items:center; justify-content:center;">
                🎯
            </div>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding:22px 24px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.1); border-radius:14px; display:flex; justify-content:space-between; align-items:center; box-shadow:0 4px 16px rgba(0,0,0,0.3);">
            <div>
                <span style="font-size:10.5px; font-weight:800; color:#10B981; letter-spacing:1px; display:block; margin-bottom:4px; text-transform:uppercase;">THIS WEEK'S EXECUTION</span>
                <div style="font-size:24px; font-weight:900; color:#FFF;">
                    <span id="weekBlocksVal"><?php echo (int) $weekBlocksCount; ?></span> <span id="weekBlocksLabel"><?php echo $weekBlocksCount === 1 ? 'Block' : 'Blocks'; ?></span> <span style="font-size:14px; font-weight:600; color:rgba(255,255,255,0.65);">/ <span id="weekHoursVal"><?php echo (float) $weekFocusHours; ?></span> hrs focused</span>
                </div>
            </div>
            <div style="width:44px; height:44px; border-radius:10px; background:rgba(16,185,129,0.15); border:1px solid #10B981; color:#10B981; font-size:20px; display:flex; align-items:center; justify-content:center;">
                ⚡
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         6. YOUR FOCUS BLOCK HISTORY
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:14px; margin-bottom:40px; box-shadow:0 8px 24px rgba(0,0,0,0.4);">
        <div style="border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:14px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center;">
            <div>
                <h3 style="font-size:18px; font-weight:800; color:#F59E0B; margin:0 0 4px 0; letter-spacing:0.5px;">YOUR FOCUS BLOCK HISTORY</h3>
                <p style="font-size:13px; color:rgba(255,255,255,0.7); margin:0;">
                    Permanent database history of completed and recorded focus sessions.
                </p>
            </div>
            <span id="focusHistoryCountBadge" style="font-size:11px; padding:4px 12px; border-radius:12px; background:rgba(245,158,11,0.15); border:1px solid rgba(245,158,11,0.4); color:#F59E0B; font-weight:700;">
                <?php echo count($dbHistory); ?> Recorded Sessions
            </span>
        </div>

        <div id="focusHistoryContainer" style="max-height:320px; overflow-y:auto; overflow-x:hidden; padding-right:6px;">
            <div id="focusHistoryGrid" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap:16px;">
                <?php if (empty($dbHistory)): ?>
                    <div style="grid-column:1/-1; text-align:center; padding:32px; color:rgba(255,255,255,0.5); font-size:13.5px;">
                        🎯 No focus sessions completed yet. Select your duration above and start your first block!
                    </div>
                <?php else: ?>
                    <?php foreach ($dbHistory as $item): 
                        $status     = $item['completion_status'] ?? 'completed';
                        $statusBadge = $status === 'completed' ? '<span style="color:#10B981; font-weight:700;">Completed ✓</span>' : '<span style="color:#F59E0B; font-weight:700;">Abandoned / Partial</span>';
                        $dateStr    = !empty($item['completed_at']) ? substr($item['completed_at'], 0, 10) : 'Recent';
                        $actualMins = round(($item['duration_seconds'] ?? 0) / 60);
                        $plannedMins = round(($item['planned_duration_seconds'] ?? 5400) / 60);
                        $obj        = esc_html($item['objective'] ?? 'Focus Session');
                    ?>
                        <div style="background:linear-gradient(145deg, rgba(15,23,42,0.95), rgba(30,41,59,0.95)); border:1px solid rgba(245,158,11,0.3); border-radius:10px; padding:16px 18px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; border-bottom:1px solid rgba(255,255,255,0.08); padding-bottom:8px;">
                                <span style="font-size:12px; font-weight:800; color:#F59E0B;"><?php echo (int) $plannedMins; ?> MIN BLOCK</span>
                                <span style="font-size:11px; color:rgba(255,255,255,0.5);"><?php echo esc_html((string) $dateStr); ?></span>
                            </div>
                            <div style="font-size:13.5px; font-weight:700; color:#FFF; margin-bottom:8px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo esc_html((string) $obj); ?></div>
                            <div style="font-size:11.5px; color:rgba(255,255,255,0.85); display:flex; justify-content:space-between;">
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
<div id="focusCustomDurationModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:99999; justify-content:center; align-items:center;">
    <div style="background:#0F172A; border:1.5px solid #F59E0B; border-radius:14px; padding:24px; max-width:400px; width:90%; color:#FFF; box-shadow:0 16px 48px rgba(0,0,0,0.8);">
        <h3 style="margin:0 0 8px 0; font-size:16px; color:#F59E0B;">⏱️ Set Custom Duration</h3>
        <p style="font-size:12px; color:rgba(255,255,255,0.7); margin-bottom:16px;">
            Specify your custom focus block length (15 to 300 minutes).
        </p>
        <div style="margin-bottom:18px;">
            <label for="focusCustomMinsInput" style="font-size:12px; font-weight:700; display:block; margin-bottom:6px;">Duration (Minutes)</label>
            <input type="number" id="focusCustomMinsInput" min="15" max="300" value="45" style="width:100%; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.25); color:#FFF; padding:10px 14px; border-radius:8px; font-size:14px; box-sizing:border-box; outline:none;">
        </div>
        <div style="display:flex; justify-content:flex-end; gap:10px;">
            <button type="button" id="btnCancelCustomDuration" style="background:rgba(255,255,255,0.1); color:#FFF; border:none; padding:8px 16px; border-radius:6px; cursor:pointer;">Cancel</button>
            <button type="button" id="btnApplyCustomDuration" style="background:#F59E0B; color:#0F172A; border:none; padding:8px 16px; border-radius:6px; font-weight:800; cursor:pointer;">Apply Duration</button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════
     8. DISTRACTION LOG MODAL
════════════════════════════════════════ -->
<div id="focusDistractionModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.8); z-index:99999; justify-content:center; align-items:center;">
    <div style="background:#0F172A; border:1.5px solid rgba(255,255,255,0.25); border-radius:14px; padding:24px; max-width:420px; width:90%; color:#FFF; box-shadow:0 16px 48px rgba(0,0,0,0.8);">
        <h3 style="margin:0 0 8px 0; font-size:16px; color:#F59E0B;">⚡ Log Distraction</h3>
        <p style="font-size:12px; color:rgba(255,255,255,0.7); margin-bottom:16px;">Quickly record what interrupted your focus.</p>
        
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:18px;">
            <button type="button" class="btn-distraction-cat" data-cat="Phone / Notifications" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px; border-radius:8px; font-size:12.5px; cursor:pointer; font-weight:600;">📱 Phone</button>
            <button type="button" class="btn-distraction-cat" data-cat="Mind Wandering" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px; border-radius:8px; font-size:12.5px; cursor:pointer; font-weight:600;">🧠 Mind Wandering</button>
            <button type="button" class="btn-distraction-cat" data-cat="Break / Fatigue" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px; border-radius:8px; font-size:12.5px; cursor:pointer; font-weight:600;">☕ Break</button>
            <button type="button" class="btn-distraction-cat" data-cat="Environment / Noise" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15); color:#FFF; padding:12px; border-radius:8px; font-size:12.5px; cursor:pointer; font-weight:600;">🔊 Environment</button>
        </div>

        <div style="display:flex; justify-content:flex-end;">
            <button type="button" id="btnCloseDistractionModal" style="background:rgba(255,255,255,0.1); color:#FFF; border:none; padding:8px 16px; border-radius:6px; cursor:pointer;">Close</button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════
     9. SESSION COMPLETION MODAL
════════════════════════════════════════ -->
<div id="focusCompletionModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.85); z-index:99999; justify-content:center; align-items:center;">
    <div style="background:#0F172A; border:1.5px solid #10B981; border-radius:16px; padding:28px; max-width:480px; width:90%; color:#FFF; box-shadow:0 16px 48px rgba(0,0,0,0.9);">
        <h3 style="margin:0 0 6px 0; font-size:18px; color:#10B981;">🎉 FOCUS BLOCK COMPLETE ✓</h3>
        <p style="font-size:13px; color:rgba(255,255,255,0.75); margin-bottom:18px;" id="lblCompletionModalSummary">
            Great job! You completed your focus block.
        </p>

        <div style="margin-bottom:14px;">
            <label for="focusCompletionLevelSelect" style="font-size:12px; font-weight:700; display:block; margin-bottom:6px;">How much did you accomplish?</label>
            <select id="focusCompletionLevelSelect" style="width:100%; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.2); color:#FFF; padding:10px; border-radius:8px; font-size:13px; outline:none;">
                <option value="fully" selected>Fully completed objective</option>
                <option value="mostly">Mostly completed (75%+)</option>
                <option value="partially">Partially completed (50%+)</option>
                <option value="not_much">Not much / Interrupted</option>
            </select>
        </div>

        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px;">
            <div>
                <label for="focusQuestionsAttInput" style="font-size:11.5px; font-weight:700; display:block; margin-bottom:4px;">Questions Attempted</label>
                <input type="number" id="focusQuestionsAttInput" value="20" style="width:100%; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.2); color:#FFF; padding:9px; border-radius:6px; font-size:13px; outline:none;">
            </div>
            <div>
                <label for="focusQuestionsSolvInput" style="font-size:11.5px; font-weight:700; display:block; margin-bottom:4px;">Questions Solved</label>
                <input type="number" id="focusQuestionsSolvInput" value="18" style="width:100%; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.2); color:#FFF; padding:9px; border-radius:6px; font-size:13px; outline:none;">
            </div>
        </div>

        <div style="margin-bottom:22px;">
            <label for="focusCompletionNotesInput" style="font-size:11.5px; font-weight:700; display:block; margin-bottom:4px;">Short Note / Accomplishment</label>
            <textarea id="focusCompletionNotesInput" style="width:100%; height:54px; background:rgba(0,0,0,0.5); border:1px solid rgba(255,255,255,0.2); color:#FFF; padding:9px; border-radius:6px; font-size:12.5px; resize:none; outline:none;" placeholder="Mastered key formulas for Chemical Bonding..."></textarea>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center;">
            <span style="font-size:13.5px; font-weight:800; color:#10B981;" id="lblEarnedXpBadge">+50 XP Earned</span>
            <button type="button" id="btnSaveCompletionModal" style="background:#10B981; color:#0F172A; border:none; padding:11px 22px; border-radius:8px; font-weight:800; font-size:14px; cursor:pointer; box-shadow:0 4px 16px rgba(16,185,129,0.3);">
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
            gridEl.innerHTML = '<div style="grid-column:1/-1; text-align:center; padding:32px; color:rgba(255,255,255,0.5); font-size:13.5px;">🎯 No focus sessions completed yet. Select your duration above and start your first block!</div>';
            return;
        }

        let html = '';
        items.forEach(item => {
            const status = item.completion_status || 'completed';
            const statusBadge = status === 'completed' 
                ? '<span style="color:#10B981; font-weight:700;">Completed ✓</span>' 
                : '<span style="color:#F59E0B; font-weight:700;">Abandoned / Partial</span>';
            const dateStr = item.completed_at ? item.completed_at.substring(0, 10) : 'Recent';
            const actualMins = Math.round((parseInt(item.duration_seconds, 10) || 0) / 60);
            const rawObj = item.objective || 'Focus Block Session';
            const obj = String(rawObj).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

            html += `
                <div style="background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.08); border-radius:10px; padding:16px; display:flex; flex-direction:column; justify-content:space-between;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:10px;">
                        <div>
                            <div style="font-weight:700; font-size:14.5px; color:#FFF; margin-bottom:2px;">${obj}</div>
                            <div style="font-size:12px; color:rgba(255,255,255,0.5);">${dateStr}</div>
                        </div>
                        <div style="font-size:12px; padding:2px 8px; border-radius:6px; background:rgba(255,255,255,0.06);">
                            ${statusBadge}
                        </div>
                    </div>
                    <div style="display:flex; justify-content:space-between; align-items:center; border-top:1px solid rgba(255,255,255,0.06); padding-top:10px; font-size:12.5px; color:rgba(255,255,255,0.7);">
                        <span>⏱️ <strong>${actualMins} mins</strong> focused</span>
                        <span style="color:#F59E0B; font-weight:700;">+${item.xp_earned || 0} XP</span>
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
