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

// Default MVD Tasks (All start PENDING until the student completes them)
$defaultMvdTasks = [
    ['id' => 'mvd-1', 'title' => 'Formula Revision', 'subject' => 'Physics', 'topic' => 'Formulas', 'dur' => '45 Minutes', 'time' => '45 min', 'priority' => 'High', 'status' => 'PENDING'],
    ['id' => 'mvd-2', 'title' => 'Learning Ledger Review', 'subject' => 'General', 'topic' => 'Mistake Review', 'dur' => '30 Minutes', 'time' => '30 min', 'priority' => 'Medium', 'status' => 'PENDING'],
    ['id' => 'mvd-3', 'title' => 'Solve 5 Easy Questions', 'subject' => 'Mathematics', 'topic' => 'Algebra', 'dur' => '15 Minutes', 'time' => '15 min', 'priority' => 'High', 'status' => 'PENDING'],
    ['id' => 'mvd-4', 'title' => 'Box Breathing', 'subject' => 'General', 'topic' => 'Mindfulness', 'dur' => '3 Minutes', 'time' => '3 min', 'priority' => 'Low', 'status' => 'PENDING'],
];

// Streak calculation (Zero PHP Warnings, zero fabricated fallback)
$streakData = $analytics->getStreak($studentId, 'emergency_mode');
$calcStreak = is_array($streakData) ? (int) ($streakData['current'] ?? 0) : (int) $streakData;
$streak     = (int) ($emData['streak'] ?? $calcStreak);

$consistency     = (int) ($emData['consistency'] ?? 0);
$energyLevel     = (string) ($emData['energy_level'] ?? 'Low');
$motivationLevel = (string) ($emData['motivation_level'] ?? 'Low');

// Read-only history load from persisted records only (zero fabricated baseline entries)
$history = (!empty($emData['history']) && is_array($emData['history'])) ? $emData['history'] : [];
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

    // Reset ONLY today's session data in memory (never persist on GET)
    $emData['last_session_date']   = $todayStr;
    $emData['mvd_tasks']           = $defaultMvdTasks;
    $emData['breathing_cycles']     = 0;
    $emData['breathing_completed']  = false;
    $emData['mvd_completed']        = false;
    $emData['history']              = $history;
} else if ($lastSessionDate === null) {
    // Initial display defaults in memory (persist only on explicit POST/REST actions)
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
} else {
    // Keep derived history in memory for display only (no GET-time DB write)
    $emData['history'] = $history;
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
    $helperMsgHtml = '<div class="cnm-u-text-10 cnm-u-text-success cnm-u-mb-1 cnm-u-font-bold cnm-u-leading-14">Recovery Complete.<br>Your Minimum Viable Day has been successfully completed and today\'s momentum is protected.</div>';
} elseif ($scoreDetails['taskScore'] === 65 && $scoreDetails['breathingScore'] === 20 && $scoreDetails['completionScore'] === 0) {
    $helperMsgHtml = '<div class="cnm-u-text-10 cnm-u-text-warning cnm-u-mb-1 cnm-u-font-bold cnm-u-leading-14">Excellent work.<br>Click \'Complete MVD\' to protect today\'s momentum and unlock the final +15 Recovery Points.</div>';
} elseif ($scoreDetails['taskScore'] === 65 && $scoreDetails['breathingScore'] < 20 && $scoreDetails['completionScore'] === 0) {
    $helperMsgHtml = '<div class="cnm-u-text-10 cnm-u-text-info cnm-u-mb-1 cnm-u-font-bold cnm-u-leading-14">You\'ve completed today\'s study tasks.<br>Complete Box Breathing (+20) and then Complete MVD (+15) to fully recover.</div>';
} else {
    if ($breathingCompleted) {
        $helperMsgHtml = '<div class="cnm-u-text-10 cnm-u-color-muted cnm-u-mb-1 cnm-u-font-bold cnm-u-leading-14">Breathing reset complete (+20). Complete your study tasks (+65) to progress.</div>';
    } else {
        $helperMsgHtml = '<div class="cnm-u-text-10 cnm-u-color-muted cnm-u-mb-1 cnm-u-font-bold cnm-u-leading-14">Complete your study tasks (+65) and Box Breathing (+20) to build momentum.</div>';
    }
}

$subBreakdownHtml = $helperMsgHtml . sprintf(
    '<div class="cnm-u-text-10 cnm-u-color-secondary cnm-u-leading-14">' .
    '<div class="cnm-u-flex cnm-u-justify-between"><span>Tasks</span><span>+%d / 65</span></div>' .
    '<div class="cnm-u-flex cnm-u-justify-between"><span>Breathing</span><span>+%d / 20</span></div>' .
    '<div class="cnm-u-flex cnm-u-justify-between"><span>Session Closure</span><span>+%d / 15</span></div>' .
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
    $rawName = ($user && $user->exists()) ? ($user->display_name ?: $user->user_login) : 'Student';
}
$studentName = (string) $rawName;
?>

<div class="cnm-desktop-layout" id="rewireEmergencyWrapper" data-student-id="<?php echo (int) $studentId; ?>">
    <div id="em-proof" data-proof="emergency-mode-production-active" class="cnm-u-hidden"></div>

    <!-- 1. HEADER BAR WITH GREETING -->
    <div class="cnm-em-header">
        <div class="cnm-em-header-left">
            <h1 class="cnm-em-title">Good Evening, <?php echo esc_html($studentName); ?>. 👏</h1>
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
                        <span class="cnm-em-chip" id="emEnergyChip">Energy <?php echo esc_html($energyLevel); ?></span>
                        <span class="cnm-em-chip" id="emMotivationChip">Motivation <?php echo esc_html($motivationLevel); ?></span>
                    </div>
                    <div class="cnm-em-status-badge-hero" id="emHeroProtectedBadge">
                        🛡️ Momentum <?php echo esc_html($momentumProtectedStr); ?>
                    </div>
                </div>
            </div>
            
            <!-- Three Gentle Approaches -->
            <div class="cnm-card cnm-glass-card cnm-u-mb-4 cnm-p-4">
                <div class="cnm-fs-xs cnm-fw-extrabold cnm-text-gold cnm-uppercase cnm-tracking-wide cnm-u-mb-3">CHOOSE YOUR APPROACH TODAY</div>
                <div class="cnm-em-choices-grid">
                    <button type="button" class="cnm-em-choice-btn cnm-em-choice-btn--gold" id="btnEmChoiceAction" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onclick="var det = document.getElementById('emChecklistDetails'); if(det) det.open = true; var cl = document.getElementById('emChecklist'); if(cl) cl.scrollIntoView({behavior:'smooth'}); var firstCheck = cl ? cl.querySelector('.cnm-em-check-icon') : null; if(firstCheck) firstCheck.focus();">
                        <div class="cnm-fw-extrabold cnm-fs-sm cnm-text-gold">1. One Small Action</div>
                        <div class="cnm-fs-xs cnm-text-secondary cnm-leading-snug">Complete just 1 short task to stay connected.</div>
                    </button>
                    <button type="button" class="cnm-em-choice-btn cnm-em-choice-btn--default" id="btnEmChoicePlan" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onclick="if(typeof window.cnmNavigateTo==='function'){window.cnmNavigateTo('plan');}else{window.location.hash='plan';}">
                        <div class="cnm-fw-extrabold cnm-fs-sm cnm-text-primary">2. Adjust The Plan</div>
                        <div class="cnm-fs-xs cnm-text-muted cnm-leading-snug">Lighten today's schedule for tomorrow.</div>
                    </button>
                    <button type="button" class="cnm-em-choice-btn cnm-em-choice-btn--default" id="btnEmChoicePause" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}" onclick="var btn = document.getElementById('btnBreathingReset'); if(btn) btn.click(); else if(typeof openBreathingModal==='function') openBreathingModal();">
                        <div class="cnm-fw-extrabold cnm-fs-sm cnm-text-primary">3. Take A Pause</div>
                        <div class="cnm-fs-xs cnm-text-muted cnm-leading-snug">Rest your mind with a 3-min breathing cycle.</div>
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
                
                <details id="emChecklistDetails" class="cnm-em-details-expansion cnm-mt-2" open>
                    <summary class="cnm-fs-sm cnm-u-font-bold cnm-text-gold cnm-u-cursor-pointer cnm-py-2 cnm-select-none">
                        <span>📋 View Full Task List</span>
                    </summary>
                    <div class="cnm-em-checklist cnm-mt-2" id="emChecklist">
                        <!-- Hydrated dynamically via JS render() -->
                    </div>
                </details>

                <!-- Today's Progress Bar (Checklist Completion Progress) -->
                <div class="cnm-em-progress-wrap">
                    <div class="cnm-em-progress-lbl">
                        TODAY'S TASK PROGRESS 
                        <span class="font-green cnm-float-right" id="emProgressPctText"><?php echo (int)($checklistData['completedCount'] ?? 0); ?> of <?php echo (int)($checklistData['totalCount'] ?? 0); ?> Tasks Done (<?php echo (int) $progressPct; ?>%)</span>
                    </div>
                    <div class="cnm-em-progress-bar">
                        <div class="cnm-em-progress-fill" id="emProgressFill" style="width: <?php echo (int) $progressPct; ?>%;"></div>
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
                        <circle id="emDonutCircle" cx="45" cy="45" r="36" fill="none" stroke="#10B981" stroke-width="7" stroke-dasharray="226" stroke-dashoffset="<?php echo 226 - (int) round((226 * max(0, min(100, $recoveryScore))) / 100); ?>" transform="rotate(-90 45 45)"/>
                    </svg>
                    <div class="cnm-em-donut-digits" id="emRecoveryScoreVal"><?php echo (int) $recoveryScore; ?>%</div>
                </div>
                <div class="cnm-em-donut-sub" id="emRecoveryScoreSub"><?php echo $subBreakdownHtml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static HTML with integer printf args ?></div>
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
<div id="emTaskModal" class="cnm-em-modal-backdrop cnm-u-hidden">
    <div class="cnm-card cnm-glass-card cnm-em-modal-card">
        <div class="cnm-em-modal-header">
            <span class="cnm-fs-xl">🎯</span>
            <span class="cnm-em-modal-title" id="emTaskModalTitle">Add Minimum Viable Task</span>
            <button type="button" class="cnm-em-modal-close" id="btnCloseEmTaskModal">✕</button>
        </div>
        <form id="emTaskForm" class="cnm-em-modal-body cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <input type="hidden" id="emTaskEditId" value="" />
            
            <div>
                <label class="cnm-em-form-lbl">Task Name *</label>
                <input type="text" id="emTaskTitle" class="cnm-em-form-input" required placeholder="e.g. Formula Revision" />
            </div>

            <div class="cnm-u-grid cnm-grid-2 cnm-gap-2">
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

            <div class="cnm-u-grid cnm-grid-2 cnm-gap-2">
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

            <div class="cnm-em-modal-footer cnm-u-flex cnm-u-justify-end cnm-u-gap-2 cnm-u-mt-2">
                <button type="button" class="cnm-em-btn-sm btn-ghost" id="btnCancelEmTask">Cancel</button>
                <button type="submit" class="cnm-em-btn-sm btn-gold" id="btnSaveEmTask">Save Task</button>
            </div>
        </form>
    </div>
</div>

<!-- 2. BREATHING RESET MODAL -->
<div id="emBreathingModal" class="cnm-em-modal-backdrop cnm-u-hidden">
    <div class="cnm-card cnm-glass-card cnm-em-modal-card">
        <div class="cnm-em-modal-header">
            <span class="cnm-fs-2xl">💨</span>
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
                <button type="button" class="cnm-em-btn-sm btn-gold cnm-u-hidden" id="btnBreathPause">Pause</button>
                <button type="button" class="cnm-em-btn-sm btn-blue cnm-u-hidden" id="btnBreathResume">Resume</button>
                <button type="button" class="cnm-em-btn-sm btn-ghost" id="btnBreathRestart">Restart</button>
            </div>
        </div>
    </div>
</div>

<!-- 3. CNM NOTICE MODAL (ZERO ALERT/CONFIRM/PROMPT) -->
<div id="emNoticeModal" class="cnm-em-modal-backdrop cnm-u-hidden">
    <div class="cnm-card cnm-glass-card cnm-em-modal-card cnm-w-lg cnm-u-text-center">
        <div id="emNoticeIcon" class="cnm-fs-4xl cnm-u-mb-2">ℹ️</div>
        <div id="emNoticeTitle" class="cnm-fs-base cnm-fw-extrabold cnm-text-white cnm-mb-2">Notice</div>
        <div id="emNoticeMsg" class="cnm-fs-sm cnm-u-color-secondary cnm-u-leading-14 cnm-u-mb-4">Message</div>
        <button type="button" class="cnm-em-btn-sm btn-gold cnm-u-w-full" id="btnNoticeOk">OK</button>
    </div>
</div>

<!-- 4. CNM FLOATING TOAST NOTIFICATION (WITH UNDO SUPPORT) -->
<div id="emToast" class="cnm-em-toast cnm-u-hidden">
    <span id="emToastMsg">Notification message</span>
    <span id="emToastAction"></span>
</div>
<?php
$legacyEmergencyBoot = [
    'studentId' => (int) ($studentId ?? 0),
    'defaultMvdTasks' => $defaultMvdTasks ?? [],
    'state' => [
        'last_session_date' => $lastSessionDate ?? '',
        'last_archived_date' => ($emData['last_archived_date'] ?? null),
        'mvd_tasks' => $mvdTasks ?? [],
        'streak' => $streak ?? 0,
        'consistency' => $consistency ?? [],
        'energy_level' => $energyLevel ?? 3,
        'motivation_level' => $motivationLevel ?? 3,
        'last_reminder_date' => $lastReminderDate ?? '',
        'last_reminder_index' => $lastReminderIdx ?? 0,
        'breathing_cycles' => $breathingCycles ?? 0,
        'breathing_completed' => $breathingCompleted ?? false,
        'mvd_completed' => $mvdCompleted ?? false,
        'history' => $history ?? [],
        'student_name' => $studentName ?? '',
    ],
];
?>
<script id="cnmLegacyEmergencyBoot" type="application/json"><?php echo wp_json_encode($legacyEmergencyBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
