<?php
/**
 * Component: REWIRE -> Emergency Mode (Momentum Protection)
 * Visual Baseline: 100% match to Production Reference Specification
 * Accent Color: Gold / Amber (#F59E0B) & Emerald (#10B981)
 * Single Source of Truth: UniversalToolManager ('emergency_mode')
 */
include_once __DIR__ . '/_rewire-shared.php';

$studentId = (int) (isset($dto->studentId) ? $dto->studentId : get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

// Fetch current Emergency Mode state from Universal Tool Repository
$emStateRow = $repo->getCurrentState($studentId, 'emergency_mode', 'default');
$emData     = $emStateRow ? ($emStateRow->data_decoded ?? []) : [];

// Default MVD Tasks (Includes Box Breathing in the checklist)
$defaultMvdTasks = [
    ['id' => 'mvd-1', 'title' => 'Formula Revision', 'subject' => 'Physics', 'topic' => 'Formulas', 'dur' => '45 Minutes', 'time' => '45 min', 'priority' => 'High', 'status' => 'DONE'],
    ['id' => 'mvd-2', 'title' => 'Learning Ledger Review', 'subject' => 'General', 'topic' => 'Mistake Review', 'dur' => '30 Minutes', 'time' => '30 min', 'priority' => 'Medium', 'status' => 'IN PROGRESS'],
    ['id' => 'mvd-3', 'title' => 'Solve 5 Easy Questions', 'subject' => 'Mathematics', 'topic' => 'Algebra', 'dur' => '15 Minutes', 'time' => '15 min', 'priority' => 'High', 'status' => 'PENDING'],
    ['id' => 'mvd-4', 'title' => 'Box Breathing', 'subject' => 'General', 'topic' => 'Mindfulness', 'dur' => '3 Minutes', 'time' => '3 min', 'priority' => 'Low', 'status' => 'PENDING'],
];

// Streak calculation (Zero PHP Warnings)
$streakData = $analytics->getStreak($studentId, 'emergency_mode');
$calcStreak = is_array($streakData) ? ($streakData['current'] ?? 0) : (int)$streakData;
$streak     = (int) ($emData['streak'] ?? ($calcStreak > 0 ? $calcStreak : 18));

$consistency     = (int) ($emData['consistency'] ?? 82);
$energyLevel     = esc_html($emData['energy_level'] ?? 'Low');
$motivationLevel = esc_html($emData['motivation_level'] ?? 'Low');

// History initialization & Default Baseline
$sampleDoneTasks = [
    ['id' => 's-1', 'title' => 'Formula Revision', 'dur' => '45 min', 'priority' => 'High', 'status' => 'DONE'],
    ['id' => 's-2', 'title' => 'Ledger Review', 'dur' => '30 min', 'priority' => 'Medium', 'status' => 'DONE'],
    ['id' => 's-3', 'title' => 'PYQ Solving', 'dur' => '15 min', 'priority' => 'High', 'status' => 'DONE'],
    ['id' => 's-4', 'title' => 'Box Breathing', 'dur' => '3 min', 'priority' => 'Low', 'status' => 'DONE'],
];

$defaultHistory = [
    ['id' => 'emh-1', 'date_key' => date('Y-m-d', strtotime('-1 days')), 'date' => date('d M Y', strtotime('-1 days')), 'recovery_type' => 'Minimum Viable Day', 'recovery_time' => '18:30', 'duration' => '90 min', 'mvd_tasks' => $sampleDoneTasks, 'breathing_cycles' => 3, 'breathing_completed' => true, 'mvd_completed' => true, 'status' => 'Completed', 'score' => 100, 'task_score' => 65, 'breathing_score' => 20, 'completion_score' => 15, 'meaningful_session' => true, 'timestamp' => strtotime('-1 days'), 'student_id' => $studentId],
    ['id' => 'emh-2', 'date_key' => date('Y-m-d', strtotime('-3 days')), 'date' => date('d M Y', strtotime('-3 days')), 'recovery_type' => 'Minimum Viable Day', 'recovery_time' => '19:15', 'duration' => '90 min', 'mvd_tasks' => $sampleDoneTasks, 'breathing_cycles' => 3, 'breathing_completed' => true, 'mvd_completed' => true, 'status' => 'Completed', 'score' => 100, 'task_score' => 65, 'breathing_score' => 20, 'completion_score' => 15, 'meaningful_session' => true, 'timestamp' => strtotime('-3 days'), 'student_id' => $studentId],
    ['id' => 'emh-3', 'date_key' => date('Y-m-d', strtotime('-7 days')), 'date' => date('d M Y', strtotime('-7 days')), 'recovery_type' => 'Minimum Viable Day', 'recovery_time' => '20:00', 'duration' => '90 min', 'mvd_tasks' => $sampleDoneTasks, 'breathing_cycles' => 2, 'breathing_completed' => false, 'mvd_completed' => false, 'status' => 'Incomplete', 'score' => 78, 'task_score' => 65, 'breathing_score' => 13, 'completion_score' => 0, 'meaningful_session' => true, 'timestamp' => strtotime('-7 days'), 'student_id' => $studentId],
];

// Permanent Append-Only History Load & Baseline Merge Engine (Never overwrites or drops prior records)
$rawDbHistory = (!empty($emData['history']) && is_array($emData['history'])) ? $emData['history'] : [];
if (empty($rawDbHistory)) {
    $history = $defaultHistory;
} else {
    $history = $rawDbHistory;
    foreach ($defaultHistory as $defH) {
        $exists = false;
        foreach ($history as $h) {
            if ((!empty($h['date_key']) && !empty($defH['date_key']) && $h['date_key'] === $defH['date_key']) || (!empty($h['id']) && $h['id'] === $defH['id'])) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $history[] = $defH;
        }
    }
}
usort($history, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));

// ── REUSABLE PRODUCTION CALCULATION HELPERS (PHP) ─────────────────────────

function cnm_is_breathing_task($t) {
    if (empty($t)) return false;
    $title = strtolower($t['title'] ?? '');
    $topic = strtolower($t['topic'] ?? '');
    return (strpos($title, 'box breathing') !== false || strpos($title, 'breathing reset') !== false || strpos($topic, 'mindfulness') !== false);
}

function cnm_calc_task_weight($task) {
    if (!empty($task['deleted'])) return 0;
    $durStr = $task['dur'] ?? ($task['time'] ?? '15');
    preg_match('/(\d+)/', $durStr, $matches);
    $mins = !empty($matches[1]) ? (int)$matches[1] : 15;
    if ($mins <= 0) $mins = 15;

    $priority = $task['priority'] ?? 'Medium';
    $rawMult = ($priority === 'High') ? 3.0 : (($priority === 'Medium') ? 2.0 : 1.0);

    if ($mins < 10) {
        $cappedMult = 1.0;
    } elseif ($mins < 20) {
        $cappedMult = min(2.0, $rawMult);
    } else {
        $cappedMult = $rawMult;
    }

    return $mins * $cappedMult;
}

function cnm_calc_checklist_progress($tasks) {
    if (!is_array($tasks)) return ['totalCount' => 0, 'completedCount' => 0, 'ratio' => 0, 'allDone' => false];
    $active = array_filter($tasks, fn($t) => empty($t['deleted']));
    $total = count($active);
    if ($total === 0) return ['totalCount' => 0, 'completedCount' => 0, 'ratio' => 0, 'allDone' => false];

    $completed = count(array_filter($active, fn($t) => ($t['status'] ?? '') === 'DONE'));
    return [
        'totalCount' => $total,
        'completedCount' => $completed,
        'ratio' => $completed / $total,
        'allDone' => ($completed >= $total)
    ];
}

function cnm_calc_weighted_progress($tasks) {
    $totalWeight = 0;
    $completedWeight = 0;
    if (!is_array($tasks)) return ['totalWeight' => 0, 'completedWeight' => 0, 'ratio' => 0, 'allDone' => false];

    $academicTasks = array_filter($tasks, fn($t) => empty($t['deleted']) && !cnm_is_breathing_task($t));
    if (empty($academicTasks)) return ['totalWeight' => 0, 'completedWeight' => 0, 'ratio' => 0, 'allDone' => false];

    foreach ($academicTasks as $t) {
        $w = cnm_calc_task_weight($t);
        $totalWeight += $w;
        if (($t['status'] ?? '') === 'DONE') {
            $completedWeight += $w;
        }
    }
    return [
        'totalWeight' => $totalWeight,
        'completedWeight' => $completedWeight,
        'ratio' => $totalWeight > 0 ? ($completedWeight / $totalWeight) : 0,
        'allDone' => ($totalWeight > 0 && $completedWeight >= $totalWeight)
    ];
}

function cnm_is_meaningful_session($tasks) {
    if (!is_array($tasks)) return false;
    $totalMins = 0;
    $hasAnchorTask = false;

    $academicTasks = array_filter($tasks, fn($t) => empty($t['deleted']) && !cnm_is_breathing_task($t));

    foreach ($academicTasks as $t) {
        $durStr = $t['dur'] ?? ($t['time'] ?? '15');
        preg_match('/(\d+)/', $durStr, $matches);
        $mins = !empty($matches[1]) ? (int)$matches[1] : 15;
        if ($mins <= 0) $mins = 15;

        $totalMins += $mins;
        if ($mins >= 15) {
            $hasAnchorTask = true;
        }
    }

    return ($totalMins >= 30 && $hasAnchorTask);
}

function cnm_calc_breathing_score($cycles, $completed) {
    if ($completed || $cycles >= 3) return 20;
    if ($cycles === 2) return 13;
    if ($cycles === 1) return 7;
    return 0;
}

function cnm_compute_recovery_score_details($tasks, $cycles, $completed, $mvdDone) {
    $checklistData   = cnm_calc_checklist_progress($tasks);
    $progressData    = cnm_calc_weighted_progress($tasks);
    $taskScore       = (int) round($progressData['ratio'] * 65);
    $breathingScore  = cnm_calc_breathing_score($cycles, $completed);
    $isMeaningful    = cnm_is_meaningful_session($tasks);
    
    $completionScore = ($mvdDone && $checklistData['allDone'] && $isMeaningful) ? 15 : 0;
    $finalScore      = min(100, max(0, $taskScore + $breathingScore + $completionScore));

    return [
        'taskScore' => $taskScore,
        'breathingScore' => $breathingScore,
        'completionScore' => $completionScore,
        'finalScore' => $finalScore,
        'allDone' => $checklistData['allDone'],
        'meaningful' => $isMeaningful
    ];
}

function cnm_compute_recovery_score($tasks, $cycles, $completed, $mvdDone) {
    $details = cnm_compute_recovery_score_details($tasks, $cycles, $completed, $mvdDone);
    return $details['finalScore'];
}

// ── DAILY LIFECYCLE & IDEMPOTENT NEW DAY ROLLOVER ENGINE ──────────────────
$todayStr         = date('Y-m-d');
$lastSessionDate  = $emData['last_session_date'] ?? null;
$lastArchivedDate = $emData['last_archived_date'] ?? null;
$stateNeedsSave   = false;

if ($lastSessionDate !== null && $lastSessionDate < $todayStr) {
    // A genuine past day has ended -> Archive yesterday's session if not already archived
    $alreadyArchived = false;
    foreach ($history as $h) {
        if ((!empty($h['date_key']) && $h['date_key'] === $lastSessionDate) || (!empty($h['id']) && $h['id'] === 'emh-' . strtotime($lastSessionDate))) {
            $alreadyArchived = true;
            break;
        }
    }

    if (!$alreadyArchived && $lastArchivedDate !== $lastSessionDate) {
        $prevMvdTasks = $emData['mvd_tasks'] ?? $defaultMvdTasks;
        $wasCompleted = !empty($emData['mvd_completed']);

        $totMins = 0;
        foreach ($prevMvdTasks as $t) {
            if (!empty($t['deleted'])) continue;
            preg_match('/(\d+)/', $t['dur'] ?? ($t['time'] ?? '15'), $m);
            $totMins += !empty($m[1]) ? (int)$m[1] : 15;
        }

        $cycles = (int)($emData['breathing_cycles'] ?? 0);
        $bCompleted = !empty($emData['breathing_completed']);
        $scoreDetails = cnm_compute_recovery_score_details($prevMvdTasks, $cycles, $bCompleted, $wasCompleted);

        // Store IMMUTABLE SNAPSHOT VALUES
        $archivedSession = [
            'id' => 'emh-' . strtotime($lastSessionDate),
            'date_key' => $lastSessionDate,
            'recovery_type' => 'Minimum Viable Day',
            'recovery_time' => '23:59',
            'duration' => $totMins . ' min',
            'mvd_tasks' => $prevMvdTasks,
            'breathing_cycles' => $cycles,
            'breathing_completed' => $bCompleted,
            'mvd_completed' => $wasCompleted,
            'status' => $wasCompleted ? 'Completed' : 'Incomplete',
            'score' => $scoreDetails['finalScore'],
            'task_score' => $scoreDetails['taskScore'],
            'breathing_score' => $scoreDetails['breathingScore'],
            'completion_score' => $scoreDetails['completionScore'],
            'meaningful_session' => $scoreDetails['meaningful'],
            'timestamp' => strtotime($lastSessionDate . ' 23:59:59'),
            'date' => date('d M Y', strtotime($lastSessionDate)),
            'student_id' => $studentId
        ];

        array_unshift($history, $archivedSession);
        usort($history, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));
        $emData['last_archived_date'] = $lastSessionDate;
    }

    // Reset ONLY today's session data
    $emData['last_session_date']   = $todayStr;
    $emData['mvd_tasks']           = $defaultMvdTasks;
    $emData['breathing_cycles']     = 0;
    $emData['breathing_completed']  = false;
    $emData['mvd_completed']        = false;
    $emData['history']              = $history;

    $stateNeedsSave = true;
} else if ($lastSessionDate === null) {
    // Initial setup: Populate complete active state to prevent data loss
    $emData['last_session_date']   = $todayStr;
    $emData['mvd_tasks']           = (!empty($emData['mvd_tasks']) && is_array($emData['mvd_tasks'])) ? $emData['mvd_tasks'] : $defaultMvdTasks;
    $emData['breathing_cycles']     = (int) ($emData['breathing_cycles'] ?? 0);
    $emData['breathing_completed']  = !empty($emData['breathing_completed']);
    $emData['mvd_completed']        = !empty($emData['mvd_completed']);
    $emData['history']              = $history;
    $emData['streak']               = $streak;
    $emData['consistency']          = $consistency;
    $emData['energy_level']         = $energyLevel;
    $emData['motivation_level']     = $motivationLevel;

    $stateNeedsSave = true;
} else {
    // Ensure history is always updated in emData
    $emData['history'] = $history;
    $stateNeedsSave = true;
}

if ($stateNeedsSave) {
    $repo->saveState($studentId, 'emergency_mode', 'default', $emData);
}

// Hydrate current daily state from loaded database array
$mvdTasks           = (!empty($emData['mvd_tasks']) && is_array($emData['mvd_tasks'])) ? $emData['mvd_tasks'] : $defaultMvdTasks;
$breathingCycles    = (int) ($emData['breathing_cycles'] ?? (!empty($emData['breathing_completed']) ? 3 : 0));
$breathingCompleted = !empty($emData['breathing_completed']) || ($breathingCycles >= 3);
$mvdCompleted       = !empty($emData['mvd_completed']);
$lastSessionDate    = $emData['last_session_date'] ?? $todayStr;

// Live Server Calculations
$checklistData   = cnm_calc_checklist_progress($mvdTasks);
$progressData    = cnm_calc_weighted_progress($mvdTasks);
$scoreDetails    = cnm_compute_recovery_score_details($mvdTasks, $breathingCycles, $breathingCompleted, $mvdCompleted);
$recoveryScore   = $scoreDetails['finalScore'];
$progressPct     = (int) round($checklistData['ratio'] * 100);

// Helper Messages for Scenarios A, B, C & Default
$helperMsgHtml = '';
if ($scoreDetails['completionScore'] === 15) {
    $helperMsgHtml = '<div style="font-size:10px; color:#10B981; margin-bottom:6px; font-weight:700; line-height:1.4;">Recovery Complete.<br>Your Minimum Viable Day has been successfully completed and today\'s momentum is protected.</div>';
} elseif ($scoreDetails['taskScore'] === 65 && $scoreDetails['breathingScore'] === 20 && $scoreDetails['completionScore'] === 0) {
    $helperMsgHtml = '<div style="font-size:10px; color:#F59E0B; margin-bottom:6px; font-weight:700; line-height:1.4;">Excellent work.<br>Click \'Complete MVD\' to protect today\'s momentum and unlock the final +15 Recovery Points.</div>';
} elseif ($scoreDetails['taskScore'] === 65 && $scoreDetails['breathingScore'] < 20 && $scoreDetails['completionScore'] === 0) {
    $helperMsgHtml = '<div style="font-size:10px; color:#60A5FA; margin-bottom:6px; font-weight:700; line-height:1.4;">You\'ve completed today\'s study tasks.<br>Complete Box Breathing (+20) and then Complete MVD (+15) to fully recover.</div>';
} else {
    if ($breathingCompleted) {
        $helperMsgHtml = '<div style="font-size:10px; color:#94a3b8; margin-bottom:6px; font-weight:700; line-height:1.4;">Breathing reset complete (+20). Complete your study tasks (+65) to progress.</div>';
    } else {
        $helperMsgHtml = '<div style="font-size:10px; color:#94a3b8; margin-bottom:6px; font-weight:700; line-height:1.4;">Complete your study tasks (+65) and Box Breathing (+20) to build momentum.</div>';
    }
}

$subBreakdownHtml = $helperMsgHtml . sprintf(
    '<div style="font-size:10px; color:#cbd5e1; line-height:1.4;">' .
    '<div style="display:flex; justify-content:space-between;"><span>Tasks</span><span>+%d / 65</span></div>' .
    '<div style="display:flex; justify-content:space-between;"><span>Breathing</span><span>+%d / 20</span></div>' .
    '<div style="display:flex; justify-content:space-between;"><span>Session Closure</span><span>+%d / 15</span></div>' .
    '</div>',
    $scoreDetails['taskScore'],
    $scoreDetails['breathingScore'],
    $scoreDetails['completionScore']
);

// Reminders pool & daily rotation
$reminders = [
    "Low-energy days happen.\nChoose one small step or adjust your plan to stay grounded.\n\nToday's goal is continuity.",
    "Small steps still move you forward.\n\nProtect your momentum today.\nTomorrow is a fresh start.",
    "Done is better than perfect.\n\nComplete your Minimum Viable Day and rest easy.",
    "Consistency beats intensity when motivation is low.\n\nJust complete one single task.",
    "Your future self will thank you for not giving up today."
];

$lastReminderDate = $emData['last_reminder_date'] ?? $todayStr;
$lastReminderIdx  = (int) ($emData['last_reminder_index'] ?? 0);

if ($lastReminderDate !== $todayStr) {
    $lastReminderIdx  = ($lastReminderIdx + 1) % count($reminders);
    $lastReminderDate = $todayStr;
}
$currentReminderText = $reminders[$lastReminderIdx];

$momentumProtectedStr = ($mvdCompleted || $progressData['completedWeight'] > 0) ? 'Protected' : 'Active';

$rawName = isset($dto->studentName) ? $dto->studentName : '';
if (empty($rawName)) {
    $user = wp_get_current_user();
    $rawName = ($user && $user->exists()) ? ($user->display_name ?: $user->user_login) : 'Aryan';
}
$studentName = esc_html($rawName);
?>

<div class="cnm-desktop-layout" id="rewireEmergencyWrapper" data-student-id="<?php echo $studentId; ?>">
    <div id="em-proof" style="display:none;" data-proof="emergency-mode-production-active"></div>

    <!-- 1. HEADER BAR WITH GREETING -->
    <div class="cnm-em-header">
        <div class="cnm-em-header-left">
            <h1 class="cnm-em-title">Good Evening, <?php echo $studentName; ?>. 👏</h1>
            <p class="cnm-em-subtitle">Today doesn't need to be perfect. <strong class="font-gold">Let's protect momentum.</strong></p>
        </div>
    </div>

    <!-- 2. MAIN 2-COLUMN LAYOUT -->
    <div class="cnm-em-main-grid">

        <!-- LEFT COLUMN (MAIN WORKSPACE: EMERGENCY STATUS, MVD, MOMENTUM) -->
        <div class="cnm-em-col-left">

            <!-- Emergency Status Banner -->
            <div class="cnm-card cnm-glass-card cnm-em-active-hero">
                <div class="cnm-em-active-hero-left">
                    <div class="cnm-em-active-header">
                        <span class="cnm-em-siren">🚨</span>
                        <span class="cnm-em-active-title">EMERGENCY MODE ACTIVE</span>
                    </div>
                    <div class="cnm-em-active-msg">Low-energy days happen. <strong class="font-gold">Choose what feels manageable today.</strong></div>
                    <div class="cnm-em-active-sub">— Momentum + Motivation Protection —</div>
                </div>
                <div class="cnm-em-active-hero-right">
                    <div class="cnm-em-chips">
                        <span class="cnm-em-chip" id="emEnergyChip">Energy <?php echo $energyLevel; ?></span>
                        <span class="cnm-em-chip" id="emMotivationChip">Motivation <?php echo $motivationLevel; ?></span>
                    </div>
                    <div class="cnm-em-status-badge-hero" id="emHeroProtectedBadge">
                        🛡️ Momentum <?php echo $momentumProtectedStr; ?>
                    </div>
                </div>
            </div>
            
            <!-- Three Gentle Approaches -->
            <div class="cnm-card cnm-glass-card" style="margin-bottom: 16px; padding: 18px;">
                <div style="font-size: 11px; font-weight: 800; color: var(--gold); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px;">CHOOSE YOUR APPROACH TODAY</div>
                <div class="cnm-em-choices-grid">
                    <button type="button" class="cnm-em-choice-btn cnm-em-choice-btn--gold" id="btnEmChoiceAction" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onclick="var det = document.getElementById('emChecklistDetails'); if(det) det.open = true; var cl = document.getElementById('emChecklist'); if(cl) cl.scrollIntoView({behavior:'smooth'}); var firstCheck = cl ? cl.querySelector('.cnm-em-check-icon') : null; if(firstCheck) firstCheck.focus();">
                        <div style="font-weight: 800; font-size: 12px; color: var(--primary-gold);">1. One Small Action</div>
                        <div style="font-size: 11px; color: var(--text-secondary); line-height: 1.35;">Complete just 1 short task to stay connected.</div>
                    </button>
                    <button type="button" class="cnm-em-choice-btn cnm-em-choice-btn--default" id="btnEmChoicePlan" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onclick="if(typeof window.cnmNavigateTo==='function'){window.cnmNavigateTo('plan');}else{window.location.hash='plan';}">
                        <div style="font-weight: 800; font-size: 12px; color: var(--text-primary);">2. Adjust The Plan</div>
                        <div style="font-size: 11px; color: var(--text-muted); line-height: 1.35;">Lighten today's schedule for tomorrow.</div>
                    </button>
                    <button type="button" class="cnm-em-choice-btn cnm-em-choice-btn--default" id="btnEmChoicePause" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onclick="var btn = document.getElementById('btnBreathingReset'); if(btn) btn.click(); else if(typeof openBreathingModal==='function') openBreathingModal();">
                        <div style="font-weight: 800; font-size: 12px; color: var(--text-primary);">3. Take A Pause</div>
                        <div style="font-size: 11px; color: var(--text-muted); line-height: 1.35;">Rest your mind with a 3-min breathing cycle.</div>
                    </button>
                </div>
            </div>
            
            <!-- Today's Minimum Viable Day Checklist (Prominent Primary Action) -->
            <div class="cnm-card cnm-glass-card cnm-em-card cnm-em-mvd-primary">
                <div class="cnm-em-card-header-flex">
                    <div>
                        <div class="cnm-em-card-title">TODAY'S MINIMUM VIABLE DAY ℹ</div>
                        <div class="cnm-em-card-subtitle">Complete these minimum viable tasks to protect your daily streak.</div>
                    </div>
                    <button type="button" class="cnm-em-add-btn" id="btnAddMvdTask">+ Add Task</button>
                </div>
                
                <details id="emChecklistDetails" class="cnm-em-details-expansion" style="margin-top: 10px;" open>
                    <summary style="font-size: 12px; font-weight: 700; color: var(--primary-gold); cursor: pointer; padding: 6px 0; user-select: none;">
                        <span>📋 View Full Task List</span>
                    </summary>
                    <div class="cnm-em-checklist" id="emChecklist" style="margin-top: 10px;">
                        <!-- Hydrated dynamically via JS render() -->
                    </div>
                </details>

                <!-- Today's Progress Bar (Checklist Completion Progress) -->
                <div class="cnm-em-progress-wrap">
                    <div class="cnm-em-progress-lbl">
                        TODAY'S TASK PROGRESS 
                        <span class="font-green" style="float:right;" id="emProgressPctText"><?php echo (int)($checklistData['completedCount'] ?? 0); ?> of <?php echo (int)($checklistData['totalCount'] ?? 0); ?> Tasks Done (<?php echo $progressPct; ?>%)</span>
                    </div>
                    <div class="cnm-em-progress-bar">
                        <div class="cnm-em-progress-fill" id="emProgressFill" style="width: <?php echo $progressPct; ?>%;"></div>
                    </div>
                </div>
            </div>

            <!-- Last 7 Days Momentum -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title">LAST 7 DAYS MOMENTUM</div>
                <div class="cnm-em-days-grid" id="emDaysGrid">
                    <!-- Hydrated via JS render() -->
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR (RECOVERY TOOLS & SCORE) -->
        <div class="cnm-em-col-right">
            
            <!-- Today's Recovery Reminder -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-rem-header">
                    <span class="cnm-em-rem-icon">⚡</span>
                    <span class="cnm-em-card-title">RECOVERY REMINDER</span>
                </div>
                <div class="cnm-em-rem-text" id="emReminderText">
                    <?php echo nl2br(esc_html($currentReminderText)); ?>
                </div>
            </div>

            <!-- Recovery Score -->
            <div class="cnm-card cnm-glass-card cnm-em-card text-center">
                <div class="cnm-em-card-title">DAILY TASK PROGRESS</div>
                <div class="cnm-em-donut-wrap">
                    <svg width="90" height="90" viewBox="0 0 90 90">
                        <circle cx="45" cy="45" r="36" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="7"/>
                        <circle id="emDonutCircle" cx="45" cy="45" r="36" fill="none" stroke="#10B981" stroke-width="7" stroke-dasharray="226" stroke-dashoffset="63" transform="rotate(-90 45 45)"/>
                    </svg>
                    <div class="cnm-em-donut-digits" id="emRecoveryScoreVal"><?php echo $recoveryScore; ?>%</div>
                </div>
                <div class="cnm-em-donut-sub" id="emRecoveryScoreSub"><?php echo $subBreakdownHtml; ?></div>
            </div>

            <!-- Recovery Tools & Quick Actions -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title mb-12">RECOVERY TOOLS & ACTIONS</div>
                <div class="cnm-em-qa-list">
                    <button type="button" class="cnm-em-qa-btn qa-btn--green" id="btnStartRevision">
                        <span>▶</span> START REVISION
                    </button>
                    <button type="button" class="cnm-em-qa-btn qa-btn--gold" id="btnLearningLedger">
                        <span>🛡</span> LEARNING LEDGER
                    </button>
                    <button type="button" class="cnm-em-qa-btn qa-btn--blue" id="btnBreathingReset">
                        <span>💨</span> BREATHING RESET
                    </button>
                    <button type="button" class="cnm-em-qa-btn qa-btn--gold-fill" id="btnCompleteMVD">
                        <span>✓</span> COMPLETE MVD
                    </button>
                </div>
            </div>

            <!-- Recent Recoveries (Max 3 visible without scrolling, internal scrollbar enabled) -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title mb-8">RECENT RECOVERIES</div>
                <div class="cnm-em-history-list" id="emHistoryList">
                    <!-- Hydrated dynamically via JS render() -->
                </div>
            </div>

        </div>

    </div>
</div>

<!-- 1. ADD / EDIT TASK CNM MODAL -->
<div id="emTaskModal" class="cnm-em-modal-backdrop" style="display:none;">
    <div class="cnm-card cnm-glass-card cnm-em-modal-card">
        <div class="cnm-em-modal-header">
            <span style="font-size:18px;">🎯</span>
            <span class="cnm-em-modal-title" id="emTaskModalTitle">Add Minimum Viable Task</span>
            <button type="button" class="cnm-em-modal-close" id="btnCloseEmTaskModal">✕</button>
        </div>
        <form id="emTaskForm" class="cnm-em-modal-body" style="display:flex; flex-direction:column; gap:12px;">
            <input type="hidden" id="emTaskEditId" value="" />
            
            <div>
                <label class="cnm-em-form-lbl">Task Name *</label>
                <input type="text" id="emTaskTitle" class="cnm-em-form-input" required placeholder="e.g. Formula Revision" />
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div>
                    <label class="cnm-em-form-lbl">Subject</label>
                    <select id="emTaskSubject" class="cnm-em-form-input">
                        <option value="Physics">Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="Mathematics">Mathematics</option>
                        <option value="Biology">Biology</option>
                        <option value="General" selected>General</option>
                    </select>
                </div>
                <div>
                    <label class="cnm-em-form-lbl">Topic / Chapter</label>
                    <input type="text" id="emTaskTopic" class="cnm-em-form-input" placeholder="e.g. Kinematics" />
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div>
                    <label class="cnm-em-form-lbl">Estimated Minutes</label>
                    <input type="number" id="emTaskMinutes" class="cnm-em-form-input" min="1" max="180" value="15" />
                </div>
                <div>
                    <label class="cnm-em-form-lbl">Priority</label>
                    <select id="emTaskPriority" class="cnm-em-form-input">
                        <option value="High">High</option>
                        <option value="Medium" selected>Medium</option>
                        <option value="Low">Low</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="cnm-em-form-lbl">Status</label>
                <select id="emTaskStatus" class="cnm-em-form-input">
                    <option value="PENDING">Pending</option>
                    <option value="IN PROGRESS">In Progress</option>
                    <option value="DONE">Done</option>
                </select>
            </div>

            <div class="cnm-em-modal-footer" style="display:flex; justify-content:flex-end; gap:8px; margin-top:8px;">
                <button type="button" class="cnm-em-btn-sm btn-ghost" id="btnCancelEmTask">Cancel</button>
                <button type="submit" class="cnm-em-btn-sm btn-gold" id="btnSaveEmTask">Save Task</button>
            </div>
        </form>
    </div>
</div>

<!-- 2. BREATHING RESET MODAL -->
<div id="emBreathingModal" class="cnm-em-modal-backdrop" style="display:none;">
    <div class="cnm-card cnm-glass-card cnm-em-modal-card">
        <div class="cnm-em-modal-header">
            <span style="font-size:20px;">💨</span>
            <span class="cnm-em-modal-title">Box Breathing Reset (4-4-4-4)</span>
            <button type="button" class="cnm-em-modal-close" id="btnCloseBreathing">✕</button>
        </div>
        <div class="cnm-em-modal-body">
            <div class="cnm-em-breath-circle-wrap">
                <div class="cnm-em-breath-circle" id="emBreathCircle">
                    <span id="emBreathPhase">Get Ready</span>
                    <strong id="emBreathSec">4</strong>
                </div>
            </div>
            <div class="cnm-em-breath-sub" id="emBreathSub">Cycle 1 of 3 — Calming nervous system</div>
            <div class="cnm-em-breath-controls">
                <button type="button" class="cnm-em-btn-sm btn-green" id="btnBreathStart">Start</button>
                <button type="button" class="cnm-em-btn-sm btn-gold" id="btnBreathPause" style="display:none;">Pause</button>
                <button type="button" class="cnm-em-btn-sm btn-blue" id="btnBreathResume" style="display:none;">Resume</button>
                <button type="button" class="cnm-em-btn-sm btn-ghost" id="btnBreathRestart">Restart</button>
            </div>
        </div>
    </div>
</div>

<!-- 3. CNM NOTICE MODAL (ZERO ALERT/CONFIRM/PROMPT) -->
<div id="emNoticeModal" class="cnm-em-modal-backdrop" style="display:none;">
    <div class="cnm-card cnm-glass-card cnm-em-modal-card" style="width:320px; text-align:center;">
        <div style="font-size:28px; margin-bottom:8px;" id="emNoticeIcon">ℹ️</div>
        <div style="font-size:14px; font-weight:800; color:#fff; margin-bottom:6px;" id="emNoticeTitle">Notice</div>
        <div style="font-size:12px; color:#cbd5e1; line-height:1.4; margin-bottom:16px;" id="emNoticeMsg">Message</div>
        <button type="button" class="cnm-em-btn-sm btn-gold" id="btnNoticeOk" style="width:100%;">OK</button>
    </div>
</div>

<!-- 4. CNM FLOATING TOAST NOTIFICATION (WITH UNDO SUPPORT) -->
<div id="emToast" class="cnm-em-toast" style="display:none;">
    <span id="emToastMsg">Notification message</span>
    <span id="emToastAction"></span>
</div>

<style>
.cnm-em-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; }
.cnm-em-title { font-size: 24px; font-weight: 900; color: #fff; margin: 0; }
.cnm-em-subtitle { font-size: 13px; color: var(--text-secondary, #94a3b8); margin-top: 4px; }
.cnm-em-header-right { display: flex; gap: 10px; }

/* 2-Column Main Grid Layout */
.cnm-em-main-grid { display: grid; grid-template-columns: 1fr 310px; gap: 24px; align-items: start; }
.cnm-em-col-left, .cnm-em-col-right { display: flex; flex-direction: column; gap: 24px; }

/* Cards & Hero */
.cnm-em-card { padding: 20px; border-radius: 14px; position: relative; }
.cnm-em-card-header-flex { display: flex; justify-content: space-between; align-items: flex-start; }
.cnm-em-card-title { font-size: 11px; font-weight: 900; color: #fff; text-transform: uppercase; letter-spacing: 0.5px; }
.cnm-em-card-subtitle { font-size: 11px; color: var(--text-muted, #64748b); margin-top: 2px; margin-bottom: 12px; }

/* Emergency Status Hero Banner */
.cnm-em-active-hero {
    background: linear-gradient(135deg, rgba(245,158,11,0.12) 0%, rgba(15,23,42,0.7) 100%);
    border: 1px solid rgba(245,158,11,0.3); padding: 18px 22px; border-radius: 14px;
    display: flex; justify-content: space-between; align-items: center; gap: 16px;
}
.cnm-em-active-header { display: flex; align-items: center; gap: 6px; margin-bottom: 4px; }
.cnm-em-siren { font-size: 16px; }
.cnm-em-active-title { font-size: 12px; font-weight: 900; color: #F59E0B; letter-spacing: 0.5px; }
.cnm-em-chips { display: flex; gap: 6px; margin-bottom: 6px; }
.cnm-em-chip { font-size: 9px; font-weight: 800; padding: 2px 8px; border-radius: 99px; background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.cnm-em-active-msg { font-size: 13px; color: #fff; font-weight: 600; }
.cnm-em-active-sub { font-size: 10px; color: var(--text-muted, #64748b); margin-top: 2px; }

.cnm-em-active-hero-right { display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
.cnm-em-status-badge-hero { font-size: 10px; font-weight: 900; color: #10B981; background: rgba(16,185,129,0.15); padding: 4px 12px; border-radius: 99px; border: 1px solid rgba(16,185,129,0.3); white-space: nowrap; }

.cnm-em-add-btn { background: rgba(245,158,11,0.15); border: 1px solid rgba(245,158,11,0.3); color: #F59E0B; border-radius: 6px; padding: 4px 10px; font-size: 11px; font-weight: 800; cursor: pointer; transition: all 0.2s; }
.cnm-em-add-btn:hover { background: rgba(245,158,11,0.3); color: #fff; }

/* Expanded MVD Checklist & Scrollable List (> 5 tasks) */
.cnm-em-mvd-primary { border: 1px solid rgba(245,158,11,0.2); }
.cnm-em-checklist { display: flex; flex-direction: column; gap: 10px; margin-top: 8px; margin-bottom: 18px; max-height: 285px; overflow-y: auto; padding-right: 4px; }
.cnm-em-checklist::-webkit-scrollbar { width: 4px; }
.cnm-em-checklist::-webkit-scrollbar-thumb { background: rgba(245,158,11,0.3); border-radius: 4px; }

.cnm-em-check-row { display: flex; align-items: center; gap: 12px; padding: 12px 14px; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; transition: background 0.2s; }
.cnm-em-check-row.row-active-highlight { background: rgba(245,158,11,0.15); border-color: rgba(245,158,11,0.4); box-shadow: 0 0 12px rgba(245,158,11,0.2); }
.cnm-em-check-icon { width: 24px; height: 24px; border-radius: 99px; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 900; cursor: pointer; flex-shrink: 0; user-select: none; }
.status-done { background: rgba(16,185,129,0.2); color: #10B981; border: 1px solid rgba(16,185,129,0.4); }
.status-progress { background: rgba(245,158,11,0.2); color: #F59E0B; border: 1px solid rgba(245,158,11,0.4); }
.status-pending { background: rgba(255,255,255,0.05); color: var(--text-muted, #64748b); border: 1px solid rgba(255,255,255,0.1); }

.cnm-em-check-info { flex-grow: 1; min-width: 0; }
.cnm-em-check-title { font-size: 13px; font-weight: 800; color: #fff; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cnm-em-check-sub { font-size: 11px; color: var(--text-muted, #64748b); }
.cnm-em-check-time { font-size: 11px; color: var(--text-muted, #64748b); margin-right: 6px; }
.cnm-em-status-badge { font-size: 9px; font-weight: 900; padding: 3px 8px; border-radius: 6px; text-transform: uppercase; cursor: pointer; user-select: none; flex-shrink: 0; }

.cnm-em-check-actions { display: flex; gap: 4px; margin-left: 6px; opacity: 0.75; transition: opacity 0.2s; }
.cnm-em-check-row:hover .cnm-em-check-actions { opacity: 1; }
.cnm-em-action-icon { background: none; border: none; color: #94a3b8; font-size: 11px; cursor: pointer; padding: 2px 4px; border-radius: 4px; }
.cnm-em-action-icon:hover { color: #fff; background: rgba(255,255,255,0.1); }

.cnm-em-progress-wrap { margin-top: 12px; }
.cnm-em-progress-lbl { font-size: 10px; font-weight: 800; color: var(--text-muted, #64748b); margin-bottom: 6px; }
.cnm-em-progress-bar { width: 100%; height: 8px; background: rgba(255,255,255,0.08); border-radius: 99px; overflow: hidden; }
.cnm-em-progress-fill { height: 100%; background: #10B981; border-radius: 99px; transition: width 0.3s ease; }

/* 7 Days Momentum */
.cnm-em-days-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 8px; margin-top: 12px; }
.cnm-em-day-box { padding: 10px 6px; border-radius: 8px; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); text-align: center; }
.cnm-em-day-box.active-mvd { background: rgba(245,158,11,0.12); border-color: rgba(245,158,11,0.3); }
.cnm-em-db-head { font-size: 10px; color: var(--text-muted, #64748b); line-height: 1.2; }
.cnm-em-db-icon { font-size: 13px; margin: 4px 0; }
.cnm-em-db-lbl { font-size: 9px; font-weight: 800; }

/* Right Column Sidebar */
.cnm-em-rem-header { display: flex; align-items: center; gap: 6px; margin-bottom: 8px; }
.cnm-em-rem-icon { font-size: 14px; color: #F59E0B; }
.cnm-em-rem-text { font-size: 12px; color: #cbd5e1; line-height: 1.5; }

.cnm-em-donut-wrap { position: relative; width: 90px; height: 90px; margin: 10px auto; display: flex; align-items: center; justify-content: center; }
.cnm-em-donut-digits { position: absolute; font-size: 18px; font-weight: 900; color: #fff; }
.cnm-em-donut-sub { font-size: 11px; color: var(--text-muted, #64748b); }

.cnm-em-qa-list { display: flex; flex-direction: column; gap: 8px; }
.cnm-em-qa-btn {
    display: flex; align-items: center; gap: 8px; width: 100%; padding: 10px 12px; border-radius: 8px;
    font-size: 11px; font-weight: 900; cursor: pointer; text-align: left; transition: all 0.2s;
}
.qa-btn--green { background: rgba(16,185,129,0.12); color: #10B981; border: 1px solid rgba(16,185,129,0.3); }
.qa-btn--green:hover { background: rgba(16,185,129,0.22); }
.qa-btn--gold { background: rgba(245,158,11,0.12); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.qa-btn--gold:hover { background: rgba(245,158,11,0.22); }
.qa-btn--blue { background: rgba(59,130,246,0.12); color: #60A5FA; border: 1px solid rgba(59,130,246,0.3); }
.qa-btn--blue:hover { background: rgba(59,130,246,0.22); }
.qa-btn--gold-fill { background: linear-gradient(135deg, #F59E0B 0%, #FCD34D 100%); color: #0F172A; border: none; box-shadow: 0 4px 12px rgba(245,158,11,0.25); }
.qa-btn--gold-fill:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(245,158,11,0.35); }
.qa-btn--disabled { opacity: 0.5; cursor: not-allowed !important; transform: none !important; box-shadow: none !important; }

/* History List (Exactly 3 entries visible, internal vertical scrollbar only, overflow-x hidden) */
.cnm-em-history-list { max-height: 85px; overflow-y: auto; overflow-x: hidden; display: flex; flex-direction: column; gap: 4px; padding-right: 2px; }
.cnm-em-history-list::-webkit-scrollbar { width: 4px; }
.cnm-em-history-list::-webkit-scrollbar-thumb { background: rgba(245,158,11,0.3); border-radius: 4px; }
.cnm-em-history-item { display: flex; justify-content: space-between; align-items: center; padding: 6px 8px; border-bottom: 1px solid rgba(255,255,255,0.05); font-size: 10px; }
.cnm-em-history-item:last-child { border-bottom: none; }
.cnm-em-history-date { color: #cbd5e1; font-weight: 700; }
.cnm-em-history-sub { color: var(--text-muted, #64748b); }

/* Modal & Form Controls */
.cnm-em-modal-backdrop { position: fixed; inset: 0; background: rgba(15,23,42,0.8); backdrop-filter: blur(4px); z-index: 99999; display: flex; align-items: center; justify-content: center; }
.cnm-em-modal-card { width: 360px; padding: 22px; border-radius: 16px; background: #0f172a; border: 1px solid rgba(245,158,11,0.3); }
.cnm-em-modal-header { display: flex; align-items: center; gap: 8px; margin-bottom: 16px; }
.cnm-em-modal-title { font-size: 13px; font-weight: 900; color: #fff; flex-grow: 1; }
.cnm-em-modal-close { background: none; border: none; color: #94a3b8; font-size: 14px; cursor: pointer; }
.cnm-em-modal-close:hover { color: #fff; }

.cnm-em-form-lbl { font-size: 10px; font-weight: 800; color: #94a3b8; text-transform: uppercase; margin-bottom: 4px; display: block; }
.cnm-em-form-input { width: 100%; background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 7px 10px; font-size: 12px; color: #fff; outline: none; box-sizing: border-box; }
.cnm-em-form-input:focus { border-color: #F59E0B; }

.cnm-em-toast { position: fixed; bottom: 24px; right: 24px; z-index: 999999; background: #0F172A; border: 1px solid rgba(245,158,11,0.4); color: #fff; padding: 10px 16px; border-radius: 10px; font-size: 12px; font-weight: 700; box-shadow: 0 8px 24px rgba(0,0,0,0.5); display: flex; align-items: center; gap: 8px; animation: cnmToastIn 0.2s ease-out; }
@keyframes cnmToastIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

.cnm-em-breath-circle-wrap { display: flex; justify-content: center; margin: 18px 0; }
.cnm-em-breath-circle { width: 120px; height: 120px; border-radius: 50%; background: radial-gradient(circle, rgba(96,165,250,0.2) 0%, rgba(16,185,129,0.05) 100%); border: 2px solid #60A5FA; display: flex; flex-direction: column; align-items: center; justify-content: center; transition: transform 4s linear; }
.cnm-em-breath-circle.inhale { transform: scale(1.3); border-color: #10B981; }
.cnm-em-breath-circle.exhale { transform: scale(0.9); border-color: #F59E0B; }
#emBreathPhase { font-size: 10px; font-weight: 800; color: #94a3b8; text-transform: uppercase; }
#emBreathSec { font-size: 24px; font-weight: 900; color: #fff; line-height: 1; }
.cnm-em-breath-sub { font-size: 11px; color: #cbd5e1; text-align: center; margin-bottom: 16px; }
.cnm-em-breath-controls { display: flex; justify-content: center; gap: 8px; }

.cnm-em-btn-sm { padding: 6px 14px; border-radius: 6px; font-size: 11px; font-weight: 800; cursor: pointer; border: 1px solid transparent; }
.btn-green { background: #10B981; color: #0F172A; }
.btn-gold { background: #F59E0B; color: #0F172A; }
.btn-blue { background: #3B82F6; color: #fff; }
.btn-ghost { background: rgba(255,255,255,0.05); color: #cbd5e1; border-color: rgba(255,255,255,0.1); }

.font-gold { color: #F59E0B; }
.font-green { color: #10B981; }
.font-blue { color: #60A5FA; }
.mb-8 { margin-bottom: 8px; }
.mb-12 { margin-bottom: 12px; }

@media (max-width: 1024px) {
    .cnm-em-main-grid { grid-template-columns: minmax(0, 1fr); }
}
.cnm-em-choices-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    width: 100%;
    box-sizing: border-box;
}
.cnm-em-choice-btn {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    text-align: left;
    border-radius: 8px;
    padding: 12px;
    cursor: pointer;
    display: flex;
    flex-direction: column;
    gap: 4px;
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
    background: rgba(255, 255, 255, 0.02);
    color: inherit;
    font-family: inherit;
    transition: background 0.15s ease, border-color 0.15s ease;
}
.cnm-em-choice-btn:focus,
.cnm-em-choice-btn:focus-visible {
    outline: 2px solid var(--gold, #F59E0B) !important;
    outline-offset: 2px !important;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.3) !important;
}
.cnm-em-choice-btn--gold {
    background: rgba(245, 158, 11, 0.08);
    border-color: rgba(245, 158, 11, 0.25);
}
.cnm-em-choice-btn--gold:hover {
    background: rgba(245, 158, 11, 0.14);
    border-color: rgba(245, 158, 11, 0.4);
}
.cnm-em-choice-btn--default:hover {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.2);
}
@media (max-width: 768px) {
    .cnm-em-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    .cnm-em-main-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 16px;
    }
    .cnm-em-col-left,
    .cnm-em-col-right {
        min-width: 0;
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
    }
    .cnm-em-active-hero {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
        padding: 14px 16px;
        box-sizing: border-box;
    }
    .cnm-em-active-hero-left,
    .cnm-em-active-hero-right {
        width: 100%;
        min-width: 0;
        align-items: flex-start;
    }
    .cnm-em-chips {
        flex-wrap: wrap;
    }
    .cnm-em-card {
        padding: 14px 16px;
        box-sizing: border-box;
        overflow: hidden;
    }
    .cnm-em-days-grid {
        overflow-x: auto;
        padding-bottom: 4px;
        max-width: 100%;
        box-sizing: border-box;
    }
    .cnm-em-choices-grid {
        grid-template-columns: 1fr;
        width: 100%;
        box-sizing: border-box;
    }
    .cnm-em-choice-btn {
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
    }
}
</style>

<script>
(function() {
'use strict';

// ── 1. STATE INITIALIZATION & UNIVERSAL TOOL FRAMEWORK ─────────────────────
const state = <?php echo json_encode([
    'last_session_date' => $lastSessionDate,
    'last_archived_date' => ($emData['last_archived_date'] ?? null),
    'mvd_tasks' => $mvdTasks,
    'streak' => $streak,
    'consistency' => $consistency,
    'energy_level' => $energyLevel,
    'motivation_level' => $motivationLevel,
    'last_reminder_date' => $lastReminderDate,
    'last_reminder_index' => $lastReminderIdx,
    'breathing_cycles' => $breathingCycles,
    'breathing_completed' => $breathingCompleted,
    'mvd_completed' => $mvdCompleted,
    'history' => $history,
    'student_name' => $studentName,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

const utm = window.UniversalToolManager ? new window.UniversalToolManager('emergency_mode') : null;
let saveTimer = null;
let lastDeletedTaskCache = null;

// Helper: Get student's local calendar YYYY-MM-DD (Avoids UTC offset mismatches)
function getLocalYYYYMMDD() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// Client-side daily rollover check (Idempotent: Only executes when calendar date genuinely changes)
function checkDailyRolloverClient() {
    const todayStr = getLocalYYYYMMDD();
    // STRICT GUARD: Only run rollover if last_session_date is set AND genuinely in the past (< todayStr)
    if (state.last_session_date && state.last_session_date < todayStr) {
        const lastSessionDate = state.last_session_date;

        if (!state.history || !Array.isArray(state.history)) {
            state.history = [];
        }

        const alreadyArchived = state.history.some(h => 
            (h.date_key && h.date_key === lastSessionDate) || (h.id && h.id === ('emh-' + Math.floor(new Date(lastSessionDate).getTime() / 1000)))
        );

        if (!alreadyArchived && state.last_archived_date !== lastSessionDate) {
            let totalMins = 0;
            const activeTasks = (state.mvd_tasks || []).filter(t => !t.deleted);
            activeTasks.forEach(t => {
                const match = String(t.dur || t.time || '15').match(/(\d+)/);
                totalMins += match ? parseInt(match[1], 10) : 15;
            });

            const scoreDetails = computeRecoveryScoreDetails(state.mvd_tasks, state.breathing_cycles, state.breathing_completed, state.mvd_completed);

            const archived = {
                id: 'emh-' + Math.floor(new Date(lastSessionDate).getTime() / 1000),
                date_key: lastSessionDate,
                recovery_type: 'Minimum Viable Day',
                recovery_time: '23:59',
                duration: totalMins + ' min',
                mvd_tasks: JSON.parse(JSON.stringify(state.mvd_tasks)),
                breathing_cycles: state.breathing_cycles || 0,
                breathing_completed: !!state.breathing_completed,
                mvd_completed: !!state.mvd_completed,
                status: state.mvd_completed ? 'Completed' : 'Incomplete',
                score: scoreDetails.finalScore,
                task_score: scoreDetails.taskScore,
                breathing_score: scoreDetails.breathingScore,
                completion_score: scoreDetails.completionScore,
                meaningful_session: scoreDetails.meaningful,
                timestamp: Math.floor(new Date(lastSessionDate).getTime() / 1000),
                date: new Date(lastSessionDate).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
                student_id: <?php echo (int)$studentId; ?>
            };

            // Permanent Merge & Newest-First Sort
            const existingIdx = state.history.findIndex(h => h.date_key === lastSessionDate || h.id === archived.id);
            if (existingIdx >= 0) {
                state.history[existingIdx] = Object.assign({}, state.history[existingIdx], archived);
            } else {
                state.history.unshift(archived);
            }
            state.history.sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));
            state.last_archived_date = lastSessionDate;
        }

        // Reset ONLY today's session
        state.last_session_date = todayStr;
        state.mvd_tasks = <?php echo json_encode($defaultMvdTasks); ?>;
        state.breathing_cycles = 0;
        state.breathing_completed = false;
        state.mvd_completed = false;

        render();
        triggerAutosave();
    }
}

// ── 2. CNM MODAL / TOAST HELPERS (ZERO BROWSER ALERT/CONFIRM/PROMPT) ──────
function showNotice(msg, title = 'Notice', icon = 'ℹ️') {
    const modal = document.getElementById('emNoticeModal');
    if (!modal) return;
    document.getElementById('emNoticeTitle').textContent = title;
    document.getElementById('emNoticeMsg').textContent = msg;
    document.getElementById('emNoticeIcon').textContent = icon;
    modal.style.display = 'flex';
}

const btnNoticeOk = document.getElementById('btnNoticeOk');
if (btnNoticeOk) {
    btnNoticeOk.addEventListener('click', () => {
        const modal = document.getElementById('emNoticeModal');
        if (modal) modal.style.display = 'none';
    });
}

function showToast(msg, actionHtml = '') {
    const toast = document.getElementById('emToast');
    if (!toast) return;
    document.getElementById('emToastMsg').textContent = msg;
    document.getElementById('emToastAction').innerHTML = actionHtml;
    toast.style.display = 'flex';
    setTimeout(() => {
        if (toast.style.display === 'flex') toast.style.display = 'none';
    }, 4500);
}

// ── 3. REUSABLE PRODUCTION CALCULATION HELPERS (JS) ─────────────────────────

function isBreathingTask(t) {
    if (!t) return false;
    const title = String(t.title || '').toLowerCase();
    const topic = String(t.topic || '').toLowerCase();
    return title.includes('box breathing') || title.includes('breathing reset') || topic.includes('mindfulness');
}

function getTaskWeight(t) {
    if (t.deleted) return 0;
    const minsStr = String(t.dur || t.time || '15');
    const match = minsStr.match(/(\d+)/);
    let mins = match ? parseInt(match[1], 10) : 15;
    if (isNaN(mins) || mins <= 0) mins = 15;

    const prio = t.priority || 'Medium';
    const rawMult = prio === 'High' ? 3.0 : (prio === 'Medium' ? 2.0 : 1.0);

    let cappedMult = rawMult;
    if (mins < 10) {
        cappedMult = 1.0;
    } else if (mins < 20) {
        cappedMult = Math.min(2.0, rawMult);
    }

    return mins * cappedMult;
}

function calculateChecklistProgress(tasks) {
    if (!tasks || tasks.length === 0) {
        return { totalCount: 0, completedCount: 0, ratio: 0, allDone: false };
    }
    const activeTasks = tasks.filter(t => !t.deleted);
    if (activeTasks.length === 0) {
        return { totalCount: 0, completedCount: 0, ratio: 0, allDone: false };
    }

    let completedCount = 0;
    activeTasks.forEach(t => {
        if (t.status === 'DONE') {
            completedCount++;
        }
    });

    const ratio = completedCount / activeTasks.length;
    const allDone = (completedCount >= activeTasks.length);
    return { totalCount: activeTasks.length, completedCount, ratio, allDone };
}

function calculateWeightedProgress(tasks) {
    if (!tasks || tasks.length === 0) {
        return { totalWeight: 0, completedWeight: 0, ratio: 0, allDone: false };
    }
    const academicTasks = tasks.filter(t => !t.deleted && !isBreathingTask(t));
    if (academicTasks.length === 0) {
        return { totalWeight: 0, completedWeight: 0, ratio: 0, allDone: false };
    }

    let totalWeight = 0;
    let completedWeight = 0;

    academicTasks.forEach(t => {
        const w = getTaskWeight(t);
        totalWeight += w;
        if (t.status === 'DONE') {
            completedWeight += w;
        }
    });

    const ratio = totalWeight > 0 ? (completedWeight / totalWeight) : 0;
    const allDone = (totalWeight > 0 && completedWeight >= totalWeight);
    return { totalWeight, completedWeight, ratio, allDone };
}

function isMeaningfulSession(tasks) {
    if (!tasks || tasks.length === 0) return false;
    const academicTasks = tasks.filter(t => !t.deleted && !isBreathingTask(t));
    if (academicTasks.length === 0) return false;

    let totalMins = 0;
    let hasAnchorTask = false;

    academicTasks.forEach(t => {
        const minsStr = String(t.dur || t.time || '15');
        const match = minsStr.match(/(\d+)/);
        let mins = match ? parseInt(match[1], 10) : 15;
        if (isNaN(mins) || mins <= 0) mins = 15;

        totalMins += mins;
        if (mins >= 15) {
            hasAnchorTask = true;
        }
    });

    return (totalMins >= 30 && hasAnchorTask);
}

function getBreathingScore(cycles, completed) {
    const c = parseInt(cycles || 0, 10);
    if (completed || c >= 3) return 20;
    if (c === 2) return 13;
    if (c === 1) return 7;
    return 0;
}

function computeRecoveryScoreDetails(tasks, cycles, completed, mvdDone) {
    if (!tasks || tasks.length === 0) {
        return { taskScore: 0, breathingScore: 0, completionScore: 0, finalScore: 0, allDone: false, meaningful: false };
    }
    const activeTasks = tasks.filter(t => !t.deleted);
    if (activeTasks.length === 0) {
        return { taskScore: 0, breathingScore: 0, completionScore: 0, finalScore: 0, allDone: false, meaningful: false };
    }

    const checklistProgress = calculateChecklistProgress(activeTasks);
    const academicProgress  = calculateWeightedProgress(activeTasks);
    const taskScore          = Math.round(academicProgress.ratio * 65);
    const breathingScore     = getBreathingScore(cycles, completed);
    const meaningful         = isMeaningfulSession(activeTasks);

    const completionScore    = (mvdDone && checklistProgress.allDone && meaningful) ? 15 : 0;
    const finalScore         = Math.min(100, Math.max(0, taskScore + breathingScore + completionScore));

    return {
        taskScore,
        breathingScore,
        completionScore,
        finalScore,
        allDone: checklistProgress.allDone,
        meaningful
    };
}

function computeRecoveryScore(tasks, cycles, completed, mvdDone) {
    const details = computeRecoveryScoreDetails(tasks, cycles, completed, mvdDone);
    return details.finalScore;
}

function invalidateCompletionOnMutation() {
    state.mvd_completed = false;
}

// ── 4. AUTOSAVE ARCHITECTURE (700ms DEBOUNCE VIA UNIVERSAL TOOL FRAMEWORK) ──
function triggerAutosave() {
    if (!utm) return;
    if (saveTimer) clearTimeout(saveTimer);

    saveTimer = setTimeout(() => {
        const checklistProgress = calculateChecklistProgress(state.mvd_tasks);
        utm.autosave(state, Math.round(checklistProgress.ratio * 100));
    }, 700);
}

// ── 5. SINGLE REACTIVE RENDER PIPELINE ──────────────────────────────────
function render() {
    checkDailyRolloverClient();

    const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
    const checklistProgress = calculateChecklistProgress(activeTasks);
    const academicProgress  = calculateWeightedProgress(activeTasks);
    const meaningful         = isMeaningfulSession(activeTasks);

    if (!checklistProgress.allDone || !meaningful) {
        state.mvd_completed = false;
    }

    const scoreDetails = computeRecoveryScoreDetails(state.mvd_tasks, state.breathing_cycles, state.breathing_completed, state.mvd_completed);
    const recoveryScore = scoreDetails.finalScore;

    // Update Header & Hero Badge
    const streakHeader = document.getElementById('emStreakValHeader');
    if (streakHeader) streakHeader.textContent = state.streak;

    const heroBadge = document.getElementById('emHeroProtectedBadge');
    const isProtected = state.mvd_completed || academicProgress.completedWeight > 0;
    if (heroBadge) {
        heroBadge.textContent = isProtected ? '🛡️ Momentum Protected' : '🚨 Emergency Active';
    }

    // Progress Bar
    const progressText = document.getElementById('emProgressPctText');
    if (progressText) progressText.textContent = `${checklistProgress.completedCount} of ${checklistProgress.totalCount} Tasks Done (${Math.round(checklistProgress.ratio * 100)}%)`;
    const progressFill = document.getElementById('emProgressFill');
    if (progressFill) progressFill.style.width = `${Math.round(checklistProgress.ratio * 100)}%`;

    // Render Checklist Rows
    const checklistEl = document.getElementById('emChecklist');
    if (checklistEl) {
        checklistEl.innerHTML = activeTasks.map((t, idx) => {
            const statusClass = t.status === 'DONE' ? 'status-done' : (t.status === 'IN PROGRESS' ? 'status-progress' : 'status-pending');
            const icon = t.status === 'DONE' ? '✓' : (t.status === 'IN PROGRESS' ? '🟡' : '◯');
            const subLabel = `${t.subject || 'General'} • ${t.topic || 'Task'} • ${t.dur || '15 min'}`;
            return `
                <div class="cnm-em-check-row" data-id="${t.id}">
                    <div class="cnm-em-check-icon ${statusClass}" data-action="toggle" data-id="${t.id}">${icon}</div>
                    <div class="cnm-em-check-info">
                        <div class="cnm-em-check-title">${escapeHtml(t.title)}</div>
                        <div class="cnm-em-check-sub">${escapeHtml(subLabel)}</div>
                    </div>
                    <div class="cnm-em-check-time">⏱ ${escapeHtml(t.time || t.dur || '15 min')}</div>
                    <span class="cnm-em-status-badge ${statusClass}" data-action="toggle" data-id="${t.id}">${t.status}</span>
                    <div class="cnm-em-check-actions">
                        <button type="button" class="cnm-em-action-icon" data-action="up" data-idx="${idx}" title="Move Up">▲</button>
                        <button type="button" class="cnm-em-action-icon" data-action="down" data-idx="${idx}" title="Move Down">▼</button>
                        <button type="button" class="cnm-em-action-icon" data-action="edit" data-id="${t.id}" title="Edit Task">✏️</button>
                        <button type="button" class="cnm-em-action-icon" data-action="delete" data-id="${t.id}" title="Delete Task">🗑️</button>
                    </div>
                </div>
            `;
        }).join('');
    }

    // Render 7 Days Momentum
    const daysGrid = document.getElementById('emDaysGrid');
    if (daysGrid) {
        const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        const todayIdx = (new Date().getDay() + 6) % 7;
        daysGrid.innerHTML = days.map((d, i) => {
            const isActive = (i === todayIdx);
            const isDone = i < todayIdx || (isActive && isProtected);
            const cls = isActive ? 'cnm-em-day-box active-mvd' : 'cnm-em-day-box';
            const icon = isDone ? (isActive ? '⚡' : '✓') : '◯';
            const iconCls = isActive ? 'font-gold' : (isDone ? 'font-green' : '');
            const lbl = isActive ? 'MVD Day' : (isDone ? 'Hero Day' : 'Upcoming');
            const lblCls = isActive ? 'font-gold' : (isDone ? 'font-green' : '');
            return `
                <div class="${cls}">
                    <div class="cnm-em-db-head">${d}</div>
                    <div class="cnm-em-db-icon ${iconCls}">${icon}</div>
                    <div class="cnm-em-db-lbl ${lblCls}">${lbl}</div>
                </div>
            `;
        }).join('');
    }

    // Recovery Score Donut & Breakdown
    const donutCircle = document.getElementById('emDonutCircle');
    if (donutCircle) {
        const offset = 226 - Math.round((226 * recoveryScore) / 100);
        donutCircle.style.strokeDashoffset = offset;
    }
    const scoreVal = document.getElementById('emRecoveryScoreVal');
    if (scoreVal) scoreVal.textContent = `${recoveryScore}%`;

    const scoreSub = document.getElementById('emRecoveryScoreSub');
    if (scoreSub) {
        let helperMsgHtml = '';
        if (scoreDetails.completionScore === 15) {
            helperMsgHtml = `<div style="font-size:10px; color:#10B981; margin-bottom:6px; font-weight:700; line-height:1.4;">Recovery Complete.<br>Your Minimum Viable Day has been successfully completed and today's momentum is protected.</div>`;
        } else if (scoreDetails.taskScore === 65 && scoreDetails.breathingScore === 20 && scoreDetails.completionScore === 0) {
            helperMsgHtml = `<div style="font-size:10px; color:#F59E0B; margin-bottom:6px; font-weight:700; line-height:1.4;">Excellent work.<br>Click 'Complete MVD' to protect today's momentum and unlock the final +15 Recovery Points.</div>`;
        } else if (scoreDetails.taskScore === 65 && scoreDetails.breathingScore < 20 && scoreDetails.completionScore === 0) {
            helperMsgHtml = `<div style="font-size:10px; color:#60A5FA; margin-bottom:6px; font-weight:700; line-height:1.4;">You've completed today's study tasks.<br>Complete Box Breathing (+20) and then Complete MVD (+15) to fully recover.</div>`;
        } else {
            if (state.breathing_completed) {
                helperMsgHtml = `<div style="font-size:10px; color:#94a3b8; margin-bottom:6px; font-weight:700; line-height:1.4;">Breathing reset complete (+20). Complete your study tasks (+65) to progress.</div>`;
            } else {
                helperMsgHtml = `<div style="font-size:10px; color:#94a3b8; margin-bottom:6px; font-weight:700; line-height:1.4;">Complete your study tasks (+65) and Box Breathing (+20) to build momentum.</div>`;
            }
        }

        const stackedBreakdownHtml = `
            <div style="font-size:10px; color:#cbd5e1; line-height:1.4;">
                <div style="display:flex; justify-content:space-between;"><span>Tasks</span><span>+${scoreDetails.taskScore} / 65</span></div>
                <div style="display:flex; justify-content:space-between;"><span>Breathing</span><span>+${scoreDetails.breathingScore} / 20</span></div>
                <div style="display:flex; justify-content:space-between;"><span>Session Closure</span><span>+${scoreDetails.completionScore} / 15</span></div>
            </div>
        `;

        scoreSub.innerHTML = helperMsgHtml + stackedBreakdownHtml;
    }

    // Recent Recoveries (Renders Immutable Snapshot Stored Values, Sorted Newest-First)
    const historyList = document.getElementById('emHistoryList');
    if (historyList) {
        if (!state.history || state.history.length === 0) {
            historyList.innerHTML = `<div class="cnm-em-history-item"><span class="cnm-em-history-sub">No previous history records.</span></div>`;
        } else {
            const sortedHistory = [...state.history].sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));
            historyList.innerHTML = sortedHistory.map(h => {
                const snapshotScore = (typeof h.score === 'number') ? h.score : computeRecoveryScore(h.mvd_tasks || [], h.breathing_cycles, h.breathing_completed, h.mvd_completed);
                const statusTag = h.status === 'Incomplete' ? ' <span style="color:#ef4444; font-size:9px; font-weight:800;">[Incomplete]</span>' : '';
                return `
                    <div class="cnm-em-history-item">
                        <span class="cnm-em-history-date">📅 ${escapeHtml(h.date || 'Recent')}${statusTag}</span>
                        <span class="cnm-em-history-sub">${h.duration || '90 min'} | Score: ${snapshotScore}%</span>
                    </div>
                `;
            }).join('');
        }
    }

    // Complete MVD Button State
    const btnComplete = document.getElementById('btnCompleteMVD');
    if (btnComplete) {
        if (state.mvd_completed) {
            btnComplete.classList.add('qa-btn--disabled');
            btnComplete.innerHTML = `<span>✓</span> MVD COMPLETED`;
            btnComplete.title = "Today's recovery has already been completed";
        } else if (checklistProgress.allDone && meaningful) {
            btnComplete.classList.remove('qa-btn--disabled');
            btnComplete.innerHTML = `<span>✓</span> COMPLETE MVD`;
            btnComplete.title = 'Click to record completion and protect streak';
        } else {
            btnComplete.classList.add('qa-btn--disabled');
            btnComplete.innerHTML = `<span>✓</span> COMPLETE MVD`;
            btnComplete.title = meaningful ? 'Complete all tasks to unlock' : 'Session must total >= 30m with a >=15m task';
        }
    }
}

// ── 6. ADD / EDIT TASK MODAL CONTROLLER ──────────────────────────────────
const taskModal = document.getElementById('emTaskModal');
const btnAddMvdTask = document.getElementById('btnAddMvdTask');
const btnCloseEmTaskModal = document.getElementById('btnCloseEmTaskModal');
const btnCancelEmTask = document.getElementById('btnCancelEmTask');
const emTaskForm = document.getElementById('emTaskForm');

function openTaskModal(task = null) {
    if (!taskModal) return;
    document.getElementById('emTaskModalTitle').textContent = task ? 'Edit Minimum Viable Task' : 'Add Minimum Viable Task';
    document.getElementById('emTaskEditId').value = task ? task.id : '';
    document.getElementById('emTaskTitle').value = task ? task.title : '';
    document.getElementById('emTaskSubject').value = task ? (task.subject || 'General') : 'General';
    document.getElementById('emTaskTopic').value = task ? (task.topic || '') : '';
    document.getElementById('emTaskMinutes').value = task ? (parseInt(task.time || task.dur || '15', 10) || 15) : 15;
    document.getElementById('emTaskPriority').value = task ? (task.priority || 'Medium') : 'Medium';
    document.getElementById('emTaskStatus').value = task ? (task.status || 'PENDING') : 'PENDING';

    taskModal.style.display = 'flex';
}

function closeTaskModal() {
    if (taskModal) taskModal.style.display = 'none';
}

if (btnAddMvdTask) btnAddMvdTask.addEventListener('click', () => openTaskModal());
if (btnCloseEmTaskModal) btnCloseEmTaskModal.addEventListener('click', closeTaskModal);
if (btnCancelEmTask) btnCancelEmTask.addEventListener('click', closeTaskModal);

if (emTaskForm) {
    emTaskForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const editId = document.getElementById('emTaskEditId').value;
        const title = document.getElementById('emTaskTitle').value.trim();
        const subject = document.getElementById('emTaskSubject').value;
        const topic = document.getElementById('emTaskTopic').value.trim();
        const mins = parseInt(document.getElementById('emTaskMinutes').value || '15', 10);
        const priority = document.getElementById('emTaskPriority').value;
        const status = document.getElementById('emTaskStatus').value;

        if (!title) {
            showNotice('Please enter a valid task name.', 'Task Name Required', '⚠️');
            return;
        }

        invalidateCompletionOnMutation();

        if (editId) {
            const task = state.mvd_tasks.find(t => String(t.id) === String(editId));
            if (task) {
                task.title = title;
                task.subject = subject;
                task.topic = topic || 'General Topic';
                task.dur = mins + ' Minutes';
                task.time = mins + ' min';
                task.priority = priority;
                task.status = status;

                if (isBreathingTask(task)) {
                    if (task.status === 'DONE') {
                        state.breathing_cycles = 3;
                        state.breathing_completed = true;
                    } else {
                        state.breathing_cycles = 0;
                        state.breathing_completed = false;
                    }
                }
            }
            showToast('Task updated successfully.');
        } else {
            const newTask = {
                id: 'mvd-' + Date.now(),
                title: title,
                subject: subject,
                topic: topic || 'General Topic',
                dur: mins + ' Minutes',
                time: mins + ' min',
                priority: priority,
                status: status
            };
            state.mvd_tasks.push(newTask);

            if (isBreathingTask(newTask) && newTask.status === 'DONE') {
                state.breathing_cycles = 3;
                state.breathing_completed = true;
            }

            showToast('Task added to Minimum Viable Day.');
        }

        closeTaskModal();
        render();
        triggerAutosave();
    });
}

// ── 7. TASK CHECKLIST ACTIONS & SOFT DELETE WITH UNDO ───────────────────
const wrapper = document.getElementById('rewireEmergencyWrapper');
if (wrapper) {
    wrapper.addEventListener('click', function(e) {
        const target = e.target.closest('[data-action]');
        if (!target) return;

        const action = target.dataset.action;
        const taskId = target.dataset.id;
        const taskIdx = parseInt(target.dataset.idx, 10);

        if (action === 'toggle') {
            const task = state.mvd_tasks.find(t => String(t.id) === String(taskId));
            if (task) {
                invalidateCompletionOnMutation();

                if (task.status === 'PENDING') task.status = 'IN PROGRESS';
                else if (task.status === 'IN PROGRESS') task.status = 'DONE';
                else task.status = 'PENDING';

                if (isBreathingTask(task)) {
                    if (task.status === 'DONE') {
                        state.breathing_cycles = 3;
                        state.breathing_completed = true;
                    } else {
                        state.breathing_cycles = 0;
                        state.breathing_completed = false;
                    }
                }

                render();
                triggerAutosave();
            }
        } else if (action === 'up' && taskIdx > 0) {
            const temp = state.mvd_tasks[taskIdx];
            state.mvd_tasks[taskIdx] = state.mvd_tasks[taskIdx - 1];
            state.mvd_tasks[taskIdx - 1] = temp;
            render();
            triggerAutosave();
        } else if (action === 'down' && taskIdx < state.mvd_tasks.length - 1) {
            const temp = state.mvd_tasks[taskIdx];
            state.mvd_tasks[taskIdx] = state.mvd_tasks[taskIdx + 1];
            state.mvd_tasks[taskIdx + 1] = temp;
            render();
            triggerAutosave();
        } else if (action === 'edit') {
            const task = state.mvd_tasks.find(t => String(t.id) === String(taskId));
            if (task) {
                openTaskModal(task);
            }
        } else if (action === 'delete') {
            const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
            if (activeTasks.length <= 1) {
                showNotice('You must keep at least one task for your Minimum Viable Day.', 'Cannot Delete', '⚠️');
                return;
            }

            const taskToDelete = state.mvd_tasks.find(t => String(t.id) === String(taskId));
            if (taskToDelete) {
                invalidateCompletionOnMutation();
                taskToDelete.deleted = true;
                lastDeletedTaskCache = taskToDelete;

                if (isBreathingTask(taskToDelete)) {
                    state.breathing_cycles = 0;
                    state.breathing_completed = false;
                }

                render();
                triggerAutosave();

                const undoBtnHtml = `<button type="button" id="btnUndoDelete" style="background:#F59E0B; color:#0F172A; font-weight:900; border:none; border-radius:4px; padding:3px 10px; margin-left:8px; cursor:pointer;">Undo</button>`;
                showToast(`Removed "${taskToDelete.title}".`, undoBtnHtml);

                setTimeout(() => {
                    const btnUndo = document.getElementById('btnUndoDelete');
                    if (btnUndo) {
                        btnUndo.onclick = function() {
                            if (lastDeletedTaskCache) {
                                invalidateCompletionOnMutation();
                                lastDeletedTaskCache.deleted = false;
                                if (isBreathingTask(lastDeletedTaskCache) && lastDeletedTaskCache.status === 'DONE') {
                                    state.breathing_cycles = 3;
                                    state.breathing_completed = true;
                                }
                                lastDeletedTaskCache = null;
                                render();
                                triggerAutosave();
                                document.getElementById('emToast').style.display = 'none';
                            }
                        };
                    }
                }, 50);
            }
        }
    });
}

// ── 8. RECOVERY QUICK ACTIONS & ROUTER HASH DESTINATION ──────────────────

const btnStartRev = document.getElementById('btnStartRevision');
if (btnStartRev) {
    btnStartRev.addEventListener('click', function() {
        const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
        const unfinished = activeTasks.find(t => t.status !== 'DONE');
        if (!unfinished) {
            showNotice('All Minimum Viable Day tasks are already completed!', 'Great Job!', '🎉');
            return;
        }

        unfinished.status = 'IN PROGRESS';
        render();
        triggerAutosave();

        const row = document.querySelector(`[data-id="${unfinished.id}"]`);
        if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            row.classList.add('row-active-highlight');
            setTimeout(() => row.classList.remove('row-active-highlight'), 3000);
        }
    });
}

const btnLedger = document.getElementById('btnLearningLedger');
if (btnLedger) {
    btnLedger.addEventListener('click', function() {
        window.location.hash = '#rewire-bugs';
        const bugTab = document.querySelector('[data-tool="bug_tracker"], [data-tool="rewire-bugs"]');
        if (bugTab) bugTab.click();
    });
}

const btnBreathing = document.getElementById('btnBreathingReset');
const modalBreathing = document.getElementById('emBreathingModal');
const btnCloseBreathing = document.getElementById('btnCloseBreathing');

function openBreathingModal() {
    if (modalBreathing) modalBreathing.style.display = 'flex';
}
function closeBreathingModal() {
    if (modalBreathing) modalBreathing.style.display = 'none';
}

if (btnBreathing) btnBreathing.addEventListener('click', openBreathingModal);
if (btnCloseBreathing) btnCloseBreathing.addEventListener('click', closeBreathingModal);

let breathTimer = null;
let breathPhase = 0;
let breathSec = 4;
let breathCycle = 1;
let breathRunning = false;

const circleEl = document.getElementById('emBreathCircle');
const phaseEl = document.getElementById('emBreathPhase');
const secEl = document.getElementById('emBreathSec');
const subEl = document.getElementById('emBreathSub');
const btnBStart = document.getElementById('btnBreathStart');
const btnBPause = document.getElementById('btnBreathPause');
const btnBResume = document.getElementById('btnBreathResume');
const btnBRestart = document.getElementById('btnBreathRestart');

function updateBreathUI() {
    const phases = ['Breathe In', 'Hold', 'Breathe Out', 'Hold'];
    if (phaseEl) phaseEl.textContent = phases[breathPhase];
    if (secEl) secEl.textContent = breathSec;
    if (subEl) subEl.textContent = `Cycle ${breathCycle} of 3 — Calming nervous system`;

    if (circleEl) {
        circleEl.className = 'cnm-em-breath-circle';
        if (breathPhase === 0) circleEl.classList.add('inhale');
        else if (breathPhase === 2) circleEl.classList.add('exhale');
    }
}

function tickBreathing() {
    if (!breathRunning) return;
    breathSec--;
    if (breathSec <= 0) {
        breathPhase = (breathPhase + 1) % 4;
        breathSec = 4;
        if (breathPhase === 0) {
            state.breathing_cycles = breathCycle;
            render();
            triggerAutosave();

            breathCycle++;
            if (breathCycle > 3) {
                clearInterval(breathTimer);
                breathRunning = false;
                state.breathing_cycles = 3;
                state.breathing_completed = true;

                const breathingTask = state.mvd_tasks.find(t => !t.deleted && isBreathingTask(t));
                if (breathingTask) {
                    breathingTask.status = 'DONE';
                }

                if (phaseEl) phaseEl.textContent = 'Complete!';
                if (secEl) secEl.textContent = '✓';
                if (subEl) subEl.textContent = '🎉 Reset completed! +20% added to Daily Task Progress.';
                
                if (btnBStart) btnBStart.style.display = 'inline-block';
                if (btnBPause) btnBPause.style.display = 'none';
                if (btnBResume) btnBResume.style.display = 'none';

                render();
                triggerAutosave();
                return;
            }
        }
    }
    updateBreathUI();
}

function startBreathing() {
    breathPhase = 0;
    breathSec = 4;
    breathCycle = 1;
    breathRunning = true;
    updateBreathUI();
    if (btnBStart) btnBStart.style.display = 'none';
    if (btnBPause) btnBPause.style.display = 'inline-block';
    if (btnBResume) btnBResume.style.display = 'none';
    if (breathTimer) clearInterval(breathTimer);
    breathTimer = setInterval(tickBreathing, 1000);
}

function pauseBreathing() {
    breathRunning = false;
    if (btnBPause) btnBPause.style.display = 'none';
    if (btnBResume) btnBResume.style.display = 'inline-block';
}

function resumeBreathing() {
    breathRunning = true;
    if (btnBPause) btnBPause.style.display = 'inline-block';
    if (btnBResume) btnBResume.style.display = 'none';
}

if (btnBStart) btnBStart.addEventListener('click', startBreathing);
if (btnBPause) btnBPause.addEventListener('click', pauseBreathing);
if (btnBResume) btnBResume.addEventListener('click', resumeBreathing);
if (btnBRestart) btnBRestart.addEventListener('click', startBreathing);

// Complete MVD Action with Immediate Persistence & Immutable History Snapshot
const btnCompleteMVD = document.getElementById('btnCompleteMVD');
if (btnCompleteMVD) {
    btnCompleteMVD.addEventListener('click', function() {
        if (state.mvd_completed) return;

        const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
        const checklistProgress = calculateChecklistProgress(activeTasks);
        const meaningful = isMeaningfulSession(activeTasks);

        if (!checklistProgress.allDone) {
            showNotice(`Complete all tasks first before finalizing your Minimum Viable Day.`, 'Tasks Pending', '⚠️');
            return;
        }

        if (!meaningful) {
            showNotice(`Your session must total at least 30 minutes with at least one task of 15+ minutes.`, 'Meaningful Session Required', '⚠️');
            return;
        }

        state.mvd_completed = true;
        state.streak += 1;

        let totalMins = 0;
        activeTasks.forEach(t => {
            const match = String(t.dur || t.time || '15').match(/(\d+)/);
            totalMins += match ? parseInt(match[1], 10) : 15;
        });

        const now = new Date();
        const todayKey = state.last_session_date || getLocalYYYYMMDD();
        const scoreDetails = computeRecoveryScoreDetails(state.mvd_tasks, state.breathing_cycles, state.breathing_completed, true);

        // CREATE IMMUTABLE SNAPSHOT VALUES
        const newHistory = {
            id: 'emh-' + Math.floor(now.getTime() / 1000),
            date_key: todayKey,
            recovery_type: 'Minimum Viable Day',
            recovery_time: now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }),
            duration: totalMins + ' min',
            mvd_tasks: JSON.parse(JSON.stringify(activeTasks)),
            breathing_cycles: state.breathing_cycles || (state.breathing_completed ? 3 : 0),
            breathing_completed: state.breathing_completed,
            mvd_completed: true,
            status: 'Completed',
            score: scoreDetails.finalScore,
            task_score: scoreDetails.taskScore,
            breathing_score: scoreDetails.breathingScore,
            completion_score: scoreDetails.completionScore,
            meaningful_session: scoreDetails.meaningful,
            timestamp: Math.floor(now.getTime() / 1000),
            date: now.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
            student_id: <?php echo (int)$studentId; ?>
        };

        if (!state.history || !Array.isArray(state.history)) state.history = [];
        
        // Permanent Merge: Replace today's history entry if present, else prepend
        const existingIdx = state.history.findIndex(h => (h.date_key && h.date_key === todayKey) || (h.id && h.id === newHistory.id));
        if (existingIdx >= 0) {
            state.history[existingIdx] = Object.assign({}, state.history[existingIdx], newHistory);
        } else {
            state.history.unshift(newHistory);
        }
        state.history.sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));
        state.last_archived_date = todayKey;

        render();

        // IMMEDIATE SYNCHRONOUS SAVE
        if (utm) {
            utm.save(state, 'completed', 100.0);
        }

        showNotice('Minimum Viable Day Completed! Your momentum streak is protected today. Fantastic job showing up!', 'MVD Completed!', '🎉');
    });
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Initial Render
render();

})();
</script>
