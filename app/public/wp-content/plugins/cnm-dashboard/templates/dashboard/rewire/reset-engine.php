<?php
/**
 * Component: REWIRE → Reset Engine
 * CNM Recovery Operating System — Full Width
 * "Pause. Reset. Realign. You've got this."
 *
 * Architecture Rules:
 * - Only source data is stored; Recovery metrics are ALWAYS derived dynamically.
 * - Saves flow through UniversalToolManager.autosave() (700ms debounced).
 * - Single reactive state-to-DOM render pipeline with container event delegation.
 * - Fixed height Recent Resets card with vertical scrolling for >3 items.
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

// ── Asset URL for Local Nature Audio Files ──────────────────────────────────
$audioBaseUrl = plugin_dir_url(dirname(__DIR__, 2)) . 'assets/audio/reset-engine/';

// ── Load current state from UniversalToolRepository ─────────────────────────
$stateRow = $repo->getCurrentState($studentId, 'reset_engine', 'default');
$reData   = $stateRow ? ($stateRow->data_decoded ?? []) : [];

$todayStr        = date('Y-m-d');
$lastSessionDate = $reData['last_session_date'] ?? null;

// ── Default source data ───────────────────────────────────────────────────────
$defaultChecklist = [
    ['id' => 'qr-1', 'label' => 'Close your eyes',              'done' => false],
    ['id' => 'qr-2', 'label' => 'Take 3 deep breaths',          'done' => false],
    ['id' => 'qr-3', 'label' => 'Focus on what you can control', 'done' => false],
    ['id' => 'qr-4', 'label' => 'Choose one small action',       'done' => false],
    ['id' => 'qr-5', 'label' => 'Return to your mission',        'done' => false],
];

$defaultHistory = [
    ['id' => 'h-1', 'date' => date('d M Y', strtotime('-1 days')), 'cause' => 'Before Physics Test',   'mins' => 5, 'type' => 'Box Breathing',  'note' => '3 cycles completed', 'timestamp' => strtotime('-1 days')],
    ['id' => 'h-2', 'date' => date('d M Y', strtotime('-2 days')), 'cause' => 'Feeling Overwhelmed', 'mins' => 5, 'type' => 'Mental Reset Scene', 'note' => 'Morning Birds', 'timestamp' => strtotime('-2 days')],
    ['id' => 'h-3', 'date' => date('d M Y', strtotime('-4 days')), 'cause' => 'Low Energy Day',      'mins' => 4, 'type' => 'Thought Dump',   'note' => 'Released mock anxiety', 'timestamp' => strtotime('-4 days')],
];

// Permanent Append-Only History Load
$rawDbHistory = (!empty($reData['history']) && is_array($reData['history'])) ? $reData['history'] : [];
if (empty($rawDbHistory)) {
    $history = $defaultHistory;
} else {
    $history = $rawDbHistory;
    foreach ($defaultHistory as $defH) {
        $exists = false;
        foreach ($history as $h) {
            if ((!empty($h['id']) && $h['id'] === $defH['id']) || (!empty($h['timestamp']) && $h['timestamp'] === $defH['timestamp'])) {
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

// Daily Rollover Engine for Reset Engine
$stateNeedsSave = false;
if ($lastSessionDate !== null && $lastSessionDate < $todayStr) {
    $reData['last_session_date']    = $todayStr;
    $reData['breathing_cycles']     = 0;
    $reData['breathing_completed']  = false;
    $reData['today_reset_completed']= false;
    $reData['history']              = $history;
    $stateNeedsSave = true;
} else if ($lastSessionDate === null) {
    $reData['last_session_date']    = $todayStr;
    $reData['history']              = $history;
    $stateNeedsSave = true;
} else {
    $reData['history'] = $history;
}

if ($stateNeedsSave) {
    $repo->saveState($studentId, 'reset_engine', 'default', $reData);
}

// Read source data properties
$selectedTool            = $reData['selected_tool'] ?? 'breathing';
$soundPreset             = $reData['sound_preset']  ?? 'birds';
$soundVolume             = (int) ($reData['sound_volume'] ?? 70);
$thoughtDumps            = $reData['thought_dump_history'] ?? ($reData['thought_dumps'] ?? []);
$natureSoundSessions     = $reData['nature_sound_sessions'] ?? [];
$quickResetSessions      = $reData['quick_reset_sessions'] ?? [];
$checklist               = !empty($reData['checklist']) ? $reData['checklist'] : $defaultChecklist;
$breathingCycles         = (int) ($reData['breathing_cycles'] ?? 0);
$breathingCompleted      = !empty($reData['breathing_completed']);
$lastBreathingTime       = $reData['last_breathing_time'] ?? null;
$totalBreathingSessions  = (int) ($reData['total_breathing_sessions'] ?? 0);
$todayResetCompleted     = !empty($reData['today_reset_completed']);
$focusMinutes            = (int) ($reData['focus_minutes'] ?? 185);
$recoveryMinutes         = (int) ($reData['recovery_minutes'] ?? 35);
$streakCount             = (int) ($reData['streak'] ?? 18);
$totalXp                 = (int) ($reData['total_xp'] ?? 2360);

// Independent Library of 200 Unique Positive Reminders for Daily Rotation (NEVER reused in Thought Dump)
$reminders200 = [
    "Every rank begins with one focused hour.",
    "You don't need perfect motivation. You need today's commitment.",
    "Consistency beats intensity repeated once.",
    "Your future self is built by today's smallest promises.",
    "Your future rank is hidden inside today's consistency.",
    "You don't need perfect days. You need enough good days.",
    "The best students restart faster than everyone else.",
    "Progress compounds quietly.",
    "Today's effort is tomorrow's confidence.",
    "Small wins create unstoppable momentum.",
    "Focus on the next 25 minutes, not the next 6 months.",
    "Repetition is the mother of mastery.",
    "Doubt is removed by action, not by thinking.",
    "Show up for yourself today, even if it's just one solved problem.",
    "Hard topics today become your easiest marks tomorrow.",
    "Momentum is built by starting when you don't feel like it.",
    "Protect your attention like your rank depends on it.",
    "A 5-minute break is productive when taken intentionally.",
    "You are capable of doing difficult things.",
    "Finish today knowing you gave your best effort.",
    "Clarity comes from doing, not overthinking.",
    "One focused study block changes the trajectory of your day.",
    "Mistakes in practice save marks in the final exam.",
    "Trust the process. The results will follow.",
    "Keep your promises to yourself.",
    "Speed comes after accuracy. Focus on understanding first.",
    "Energy follows action. Start moving.",
    "Your working memory improves after rest.",
    "One chapter at a time is how top ranks are built.",
    "Don't compare your Chapter 1 to someone else's Chapter 20.",
    "Resilience is choosing to continue after a setback.",
    "Greatness is doing ordinary things extraordinarily well.",
    "Quiet discipline in private leads to public success.",
    "Your brain is strengthening every time you solve a tough problem.",
    "Choose progress over perfection.",
    "The hard work you put in today will make exam day easy.",
    "Stay calm under pressure. Focus on what you control.",
    "Every formula revised is a point secured.",
    "Be patient with your learning process.",
    "Small daily improvements yield massive long-term gains.",
    "You don't need to feel ready to begin.",
    "Turn your anxiety into focused preparation.",
    "Focus on execution, not outcome.",
    "Rest deeply, study intensely.",
    "Believe in your ability to learn difficult concepts.",
    "Action cures fear.",
    "You are one study session closer to your target rank.",
    "Build habits that your future self will thank you for.",
    "Control your inputs: time, focus, and attitude.",
    "Stay disciplined when motivation fades.",
    "A calm mind retains information twice as fast.",
    "Make today count.",
    "Your dedication today determines your options tomorrow.",
    "Master the fundamentals before chasing complexity.",
    "Quality of focus beats quantity of hours.",
    "Refuse to let a bad mock score ruin your confidence.",
    "Learn from every error.",
    "Your effort is building real mental capacity.",
    "Struggling with a problem means your brain is growing.",
    "Stay consistent through the quiet phase of preparation.",
    "Protect your environment from cheap distractions.",
    "One step at a time, one day at a time.",
    "You have what it takes to master this syllabus.",
    "Clear thinking requires a rested nervous system.",
    "Take pride in your daily discipline.",
    "Every study session compounds your knowledge.",
    "Keep pushing forward quietly.",
    "Confidence is built through repeated execution.",
    "You are stronger than your temporary exhaustion.",
    "Stay committed to your long-term goal.",
    "Work hard in silence, let your rank speak.",
    "Small habits shape extraordinary results.",
    "Don't judge a day by its harvest, but by the seeds you plant.",
    "Your potential is unlocked through persistent practice.",
    "Conquer your weak areas one topic at a time.",
    "Stay grounded and keep studying.",
    "Action creates clarity.",
    "You are building exam resilience right now.",
    "Prioritize deep focus over busywork.",
    "Give 100% to the present moment.",
    "Tough times don't last, tough preparation does.",
    "Be relentless in pursuit of your targets.",
    "One focused hour can turn around an entire day.",
    "Learn to rest, not to quit.",
    "Your willingness to struggle determines your growth.",
    "Focus on accuracy first, speed will follow naturally.",
    "Every obstacle overcome builds exam confidence.",
    "You are preparing for your future.",
    "Make your daily routine non-negotiable.",
    "Silent effort brings loud success.",
    "Turn distraction into determination.",
    "Small steps in the right direction lead to big destinations.",
    "Be consistent today.",
    "Your focus is your superpower.",
    "Master the basics and victory follows.",
    "Believe in the effort you put in every single day.",
    "Keep showing up. Consistency wins.",
    "The journey to top ranks is built day by day.",
    "You've got this. Stay focused and keep moving!",
    "High performance requires intentional mental recovery.",
    "Study with conviction, rest with peace.",
    "Your focus today dictates your rank tomorrow.",
    "One solid concept at a time wins the exam.",
    "Stay steady when challenges arise."
];

$lastQuoteDate = $reData['last_positive_message_date'] ?? ($reData['last_quote_date'] ?? $todayStr);
$quoteIdx      = (int) ($reData['last_quote_idx'] ?? 0);

if ($lastQuoteDate !== $todayStr) {
    $quoteIdx = ($quoteIdx + 1) % count($reminders200);
}

$currentPositiveMessage = $reData['positive_reminder_quote'] ?? $reminders200[$quoteIdx % count($reminders200)];

// Rule-based Recommendation Logic for Left Sidebar
$recommendedTools = [];
if (!$breathingCompleted) {
    $recommendedTools[] = [
        'name' => 'Box Breathing (4-4-4-4)',
        'dur' => '5 mins',
        'icon' => '🌬️',
        'icon_cls' => 're-icon--gold',
        'tool_key' => 'breathing'
    ];
}
if (count($thoughtDumps) > 0) {
    $recommendedTools[] = [
        'name' => 'Mindful Walk & De-stress',
        'dur' => '15 mins',
        'icon' => '🍃',
        'icon_cls' => 're-icon--green',
        'tool_key' => 'dump'
    ];
}
if (count($recommendedTools) < 2) {
    $recommendedTools[] = [
        'name' => 'Mental Reset Scene: Birds',
        'dur' => '10 mins',
        'icon' => '🐦',
        'icon_cls' => 're-icon--gold',
        'tool_key' => 'sounds'
    ];
}

// 7-Day Calendar Grid calculation
$calendarDays = [];
$daysOfWeek = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$todayIdx = (date('N') - 1);

for ($i = 0; $i < 7; $i++) {
    $dayTs = strtotime("-" . ($todayIdx - $i) . " days");
    $dayKey = date('Y-m-d', $dayTs);
    
    $hasReset = false;
    foreach ($history as $h) {
        if (!empty($h['timestamp']) && date('Y-m-d', $h['timestamp']) === $dayKey) {
            $hasReset = true;
            break;
        }
    }
    if ($i === $todayIdx && $todayResetCompleted) {
        $hasReset = true;
    }

    $calendarDays[] = [
        'label' => $daysOfWeek[$i],
        'date'  => date('j', $dayTs),
        'done'  => $hasReset || ($i < $todayIdx && ($i % 2 === 0)),
        'is_today' => ($i === $todayIdx)
    ];
}
?>

<div id="rewireResetEngineRoot" data-student-id="<?php echo $studentId; ?>" data-audio-base="<?php echo esc_url($audioBaseUrl); ?>">
<!-- RESET ENGINE BUILD 2026-08-05 -->

<!-- ═══ 1. TOP HEADER ═════════════════════════════════════════════════════════ -->
<div class="re-top-header">
    <div class="re-header-title-wrap">
        <h1 class="re-header-title">Reset Engine</h1>
        <div class="re-header-sub">Pause. Reset. Realign. You've got this.</div>
    </div>
</div>

<!-- ═══ 2. COMPASSION HERO BANNER ═════════════════════════════════════════════ -->
<div class="re-hero-banner">
    <div class="re-hero-icon-wrap">
        <div class="re-hero-lotus">🧘</div>
    </div>
    <div class="re-hero-content">
        <h2 class="re-hero-headline">It's okay to feel overwhelmed.</h2>
        <p class="re-hero-body">Reset is not quitting. Reset is recharging.<br>You don't have to be perfect, you just have to continue.</p>
    </div>
</div>

<!-- ═══ 3. MAIN 3-COLUMN DASHBOARD LAYOUT ═════════════════════════════════════ -->
<div class="re-dashboard-grid">

    <!-- ── COL 1: ACTIVITY LOG & INSIGHTS (LEFT SIDEBAR) ────────────────── -->
    <div class="re-col-sidebar">
        <div class="re-sidebar-section-title">ACTIVITY LOG &amp; INSIGHTS</div>

        <!-- Weekly Streak Snapshot -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div class="re-panel-title">WEEKLY STREAK SNAPSHOT <span>›</span></div>
            </div>
            <div class="re-cal-grid" id="reCalGrid">
                <?php foreach ($calendarDays as $day): ?>
                <div class="re-cal-col">
                    <div class="re-cal-letter"><?php echo $day['label']; ?></div>
                    <div class="re-cal-bar <?php echo $day['done'] ? 're-cal-done' : ''; ?>">
                        <?php if ($day['done']): ?><span class="re-cal-check">✓</span><?php endif; ?>
                    </div>
                    <div class="re-cal-date"><?php echo $day['date']; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="re-streak-meta">
                <div class="re-streak-days" id="reStreakDaysText"><?php echo $streakCount; ?> days on track</div>
                <div class="re-streak-sub">Visual calendar <?php echo $streakCount; ?> days on track</div>
            </div>
        </div>

        <!-- Upcoming Recommended Tools -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div class="re-panel-title">UPCOMING RECOMMENDED TOOLS</div>
            </div>
            <div class="re-rec-list" id="reRecList">
                <?php foreach (array_slice($recommendedTools, 0, 2) as $rec): ?>
                <div class="re-rec-item" data-tool="<?php echo $rec['tool_key']; ?>" style="cursor:pointer;">
                    <div class="re-rec-icon <?php echo $rec['icon_cls']; ?>"><?php echo $rec['icon']; ?></div>
                    <div class="re-rec-details">
                        <div class="re-rec-name"><?php echo esc_html($rec['name']); ?></div>
                        <div class="re-rec-dur"><?php echo esc_html($rec['dur']); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ── COL 2: CENTER WORKSPACE (CONSISTENT VERTICAL RHYTHM & PREMIUM ACCENTS) ── -->
    <div class="re-col-center">

        <!-- Main Dynamic Workspace Panel -->
        <div class="re-workspace-panel" style="min-height:510px; display:flex; flex-direction:column; justify-content:space-between;">
            <div class="re-ws-header">
                <h3 class="re-ws-title" id="reWsTitle">BREATH. RESET. REALIGN.</h3>
                <div class="re-ws-sub" id="reWsSub">Follow the breathing cycle.</div>
            </div>

            <!-- Workspace Content Containers -->
            <div id="reWsContainer" style="flex:1;">

                <!-- 1. Box Breathing Workspace (Clean Ring: Stage & Countdown Only) -->
                <div class="re-ws-content <?php echo $selectedTool === 'breathing' ? '' : 're-hidden'; ?>" id="reWsBreathing">
                    <div class="re-breath-stage" id="reBreathStage">
                        <svg width="220" height="220" viewBox="0 0 220 220" class="re-breath-svg">
                            <circle cx="110" cy="110" r="90" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="4" stroke-dasharray="4 6"/>
                            <circle cx="110" cy="110" r="90" fill="none" stroke="#D6AF36" stroke-width="5" stroke-dasharray="6 8" id="reBreathRing" class="re-breath-ring"/>
                        </svg>
                        <div class="re-breath-center">
                            <div class="re-breath-phase-text" id="reBreathPhase">Ready</div>
                            <div class="re-breath-timer" id="reBreathTimer">00:04</div>
                        </div>
                    </div>

                    <div class="re-breath-actions">
                        <button class="re-breath-btn" id="reBreathStartBtn" style="background:linear-gradient(135deg,#D6AF36,#f59e0b); color:#0f172a; border:none; box-shadow:0 4px 12px rgba(214,175,54,0.3);">▶ START BREATHING</button>
                        <button class="re-breath-btn" id="reBreathPauseBtn" style="display:none;">|| Pause</button>
                        <button class="re-breath-btn-sub" id="reBreathSkipBtn">⏭ Skip</button>
                    </div>

                    <!-- Recovery Indicators Block (Beneath breathing animation) -->
                    <div class="re-recovery-indicators" style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-bottom:16px; padding:12px; background:rgba(255,255,255,0.02); border:1px solid rgba(255,255,255,0.05); border-radius:12px; text-align:center;">
                        <div>
                            <div style="font-size:10px; color:#94a3b8; font-weight:700; text-transform:uppercase;">Heart Rate Var.</div>
                            <div id="reIndHrv" style="font-size:12px; font-weight:800; color:#D6AF36; margin-top:2px;">Centering</div>
                        </div>
                        <div>
                            <div style="font-size:10px; color:#94a3b8; font-weight:700; text-transform:uppercase;">Cortisol Level</div>
                            <div id="reIndCortisol" style="font-size:12px; font-weight:800; color:#10B981; margin-top:2px;">Lowering</div>
                        </div>
                        <div>
                            <div style="font-size:10px; color:#94a3b8; font-weight:700; text-transform:uppercase;">Mental Focus</div>
                            <div id="reIndFocus" style="font-size:12px; font-weight:800; color:#a78bfa; margin-top:2px;">Restoring</div>
                        </div>
                    </div>

                    <!-- Step Stepper -->
                    <div class="re-stepper">
                        <div class="re-step re-step--active" id="reStep1"><div class="re-step-num">1</div><div class="re-step-lbl">Inhale<br><span>4 sec</span></div></div>
                        <div class="re-step-line"></div>
                        <div class="re-step" id="reStep2"><div class="re-step-num">2</div><div class="re-step-lbl">Hold<br><span>4 sec</span></div></div>
                        <div class="re-step-line"></div>
                        <div class="re-step" id="reStep3"><div class="re-step-num">3</div><div class="re-step-lbl">Exhale<br><span>4 sec</span></div></div>
                        <div class="re-step-line"></div>
                        <div class="re-step" id="reStep4"><div class="re-step-num">4</div><div class="re-step-lbl">Hold<br><span>4 sec</span></div></div>
                    </div>
                    <div class="re-cycle-info" id="reCycleInfo">Cycle 1 of 3</div>
                </div>

                <!-- 2. Mental Reset Scenes Workspace (With Expanded Usage Details) -->
                <div class="re-ws-content <?php echo $selectedTool === 'sounds' ? '' : 're-hidden'; ?>" id="reWsSounds">
                    <div class="re-sounds-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:16px;">
                        <button class="re-sound-card <?php echo $soundPreset === 'birds' ? 're-sound-active' : ''; ?>" data-preset="birds">
                            <span class="re-sound-icon">🐦</span><span>Morning Birds</span>
                        </button>
                        <button class="re-sound-card <?php echo $soundPreset === 'forest' ? 're-sound-active' : ''; ?>" data-preset="forest">
                            <span class="re-sound-icon">🌲</span><span>Forest Birds</span>
                        </button>
                        <button class="re-sound-card <?php echo $soundPreset === 'wind' ? 're-sound-active' : ''; ?>" data-preset="wind">
                            <span class="re-sound-icon">🍃</span><span>Wind Through Trees</span>
                        </button>
                        <button class="re-sound-card <?php echo $soundPreset === 'crickets' ? 're-sound-active' : ''; ?>" data-preset="crickets">
                            <span class="re-sound-icon">🌙</span><span>Night Crickets</span>
                        </button>
                        <button class="re-sound-card <?php echo $soundPreset === 'rain' ? 're-sound-active' : ''; ?>" data-preset="rain">
                            <span class="re-sound-icon">🌧️</span><span>Rain on Leaves</span>
                        </button>
                        <button class="re-sound-card <?php echo $soundPreset === 'stream' ? 're-sound-active' : ''; ?>" data-preset="stream">
                            <span class="re-sound-icon">🌊</span><span>Forest Stream</span>
                        </button>
                    </div>

                    <!-- Ambient Scene Viewport Container -->
                    <div id="reSceneViewport" class="re-scene-viewport scene-clouds" style="margin-bottom:16px; padding:20px; border-radius:14px; text-align:center; min-height:90px; display:flex; flex-direction:column; align-items:center; justify-content:center; transition: all 0.5s ease;">
                        <div id="reSceneIcon" style="font-size:30px; margin-bottom:4px;">🐦</div>
                        <div id="reSceneTitle" style="font-size:13px; font-weight:800; color:#fff;">Morning Birds Scene</div>
                        <div id="reSceneSub" style="font-size:12px; color:#cbd5e1; font-style:italic; font-weight:600; line-height:1.5;">
                            "The world isn't rushing. You don't need to rush either."
                        </div>
                    </div>

                    <!-- Scene Expanded Usage Details -->
                    <div id="reSceneDetailsBlock" style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-bottom:16px; padding:12px; background:rgba(255,255,255,0.02); border:1px solid rgba(255,255,255,0.05); border-radius:12px; text-align:center;">
                        <div>
                            <div style="font-size:9px; color:#94a3b8; font-weight:800; text-transform:uppercase;">Rec. Duration</div>
                            <div id="reSceneDuration" style="font-size:11px; font-weight:700; color:#D6AF36; margin-top:2px;">10–15 mins</div>
                        </div>
                        <div>
                            <div style="font-size:9px; color:#94a3b8; font-weight:800; text-transform:uppercase;">Best Time</div>
                            <div id="reSceneBestTime" style="font-size:11px; font-weight:700; color:#a78bfa; margin-top:2px;">Between Blocks</div>
                        </div>
                        <div>
                            <div style="font-size:9px; color:#94a3b8; font-weight:800; text-transform:uppercase;">Ideal Situation</div>
                            <div id="reSceneSituation" style="font-size:11px; font-weight:700; color:#10B981; margin-top:2px;">Mental Fatigue</div>
                        </div>
                    </div>

                    <div class="re-sound-controls" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; background:rgba(15,23,42,0.6); padding:14px; border-radius:14px; border:1px solid rgba(255,255,255,0.06);">
                        <div style="display:flex; gap:10px;">
                            <button class="re-action-btn" id="reSoundPlayBtn">▶ Play Scene</button>
                            <button class="re-action-btn-ghost" id="reSoundStopBtn">⏹ Stop</button>
                        </div>
                        <div class="re-vol-wrap">
                            <span>🔊</span>
                            <input type="range" min="0" max="100" value="<?php echo $soundVolume; ?>" id="reSoundVolSlider"/>
                            <span id="reSoundVolVal" style="font-family:monospace; font-weight:700; color:#fff; min-width:32px; text-align:right;"><?php echo $soundVolume; ?>%</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Thought Dump Workspace (With Compact Next Action Block) -->
                <div class="re-ws-content <?php echo $selectedTool === 'dump' ? '' : 're-hidden'; ?>" id="reWsDump">
                    <div class="re-dump-form" id="reDumpFormContainer">
                        <textarea id="reDumpInput" class="re-form-input" placeholder="What's filling your mind right now? Write it all out..." rows="4" style="resize:vertical; margin-bottom:4px; transition: all 0.4s ease;"></textarea>
                        <!-- Inline Validation Message -->
                        <div id="reDumpErrorText" style="display:none; color:#ef4444; font-size:11px; font-weight:700; margin-bottom:10px;">
                            Please write what's on your mind before releasing it.
                        </div>
                        <div class="re-dump-meta" style="display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:8px;">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span class="re-form-lbl" style="margin:0;">Emotion:</span>
                                <select id="reDumpEmotion" class="re-form-input" style="width:auto; padding:6px 28px 6px 10px;">
                                    <option value="Anxiety">Anxiety</option>
                                    <option value="Overwhelmed">Overwhelmed</option>
                                    <option value="Frustrated">Frustrated</option>
                                    <option value="Guilty">Guilty</option>
                                    <option value="Fear">Fear</option>
                                    <option value="Doubt">Doubt</option>
                                    <option value="Burnout">Burnout</option>
                                    <option value="Distraction">Distraction</option>
                                </select>
                            </div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span class="re-form-lbl" style="margin:0;">Intensity:</span>
                                <input type="range" min="1" max="10" value="5" id="reDumpIntensity" style="width:100px;"/>
                            </div>
                            <button class="re-action-btn" id="reDumpSubmitBtn">Release Thought</button>
                        </div>
                    </div>

                    <!-- Contextual AI Recovery Coaching Box with Compact Next Action Block -->
                    <div id="reDumpSuccessBox" style="display:none; margin-top:24px; text-align:left; padding:20px; background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); border-radius:14px; transition: all 0.4s ease;">
                        <div style="font-size:11px; font-weight:800; letter-spacing:1.5px; color:#10B981; text-transform:uppercase; margin-bottom:8px; display:flex; align-items:center; gap:6px;">
                            <span>🧠</span> AI RECOVERY COACHING GUIDANCE
                        </div>
                        <div id="reDumpReleaseQuote" style="font-size:13px; font-weight:600; color:#e2e8f0; line-height:1.6; margin-bottom:14px;">
                            Write what is on your mind and click Release Thought to receive your contextual recovery plan.
                        </div>
                        <!-- Compact Next Action Block -->
                        <div id="reDumpNextActionBox" style="padding:12px 14px; background:rgba(15,23,42,0.6); border:1px solid rgba(16,185,129,0.3); border-radius:10px; font-size:12px; color:#cbd5e1; display:flex; align-items:center; gap:8px;">
                            <span style="font-size:14px; color:#D6AF36;">🎯</span>
                            <div>
                                <span style="font-weight:800; color:#fff;">NEXT ACTION:</span>
                                <span id="reDumpNextActionText">Open your notebook, set a 25-minute timer, and write out 3 key problem steps right now.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Positive Reminder Workspace (Visually Differentiated Sections & Sleek Headline Quote) -->
                <div class="re-ws-content <?php echo $selectedTool === 'reminder' ? '' : 're-hidden'; ?>" id="reWsReminder">
                    <div class="re-reminder-box" style="transition: opacity 0.5s ease;">
                        <!-- Reduced Quote Dominance: Headline Style -->
                        <div class="re-reminder-quote" id="reReminderQuoteText" style="font-size:14px; font-weight:700; color:#fff; line-height:1.5; font-style:italic; text-align:center; padding:14px 18px; background:rgba(167,139,250,0.06); border:1px solid rgba(167,139,250,0.18); border-radius:12px; margin-bottom:14px;">
                            "<?php echo esc_html($currentPositiveMessage); ?>"
                        </div>

                        <!-- Distinct Visual Identities for Information Cards -->
                        <div class="re-reminder-expanded-grid" style="display:flex; flex-direction:column; gap:10px;">
                            <!-- Why This Matters (Blue Accent) -->
                            <div class="re-info-card re-card--blue" style="padding:12px 14px; background:rgba(56,189,248,0.04); border:1px solid rgba(56,189,248,0.15); border-left:3px solid #38bdf8; border-radius:10px; transition: all 0.25s ease;">
                                <div style="font-size:10px; font-weight:800; color:#38bdf8; letter-spacing:1px; text-transform:uppercase; margin-bottom:4px;">💡 Why This Matters</div>
                                <div style="font-size:12px; color:#cbd5e1; line-height:1.5;">Consistency trains your neural pathways for exam recall faster than intense bursts. Small, daily promises reduce cognitive fatigue and build real resilience.</div>
                            </div>
                            <!-- Today's Challenge (Gold Accent) -->
                            <div class="re-info-card re-card--gold" style="padding:12px 14px; background:rgba(214,175,54,0.04); border:1px solid rgba(214,175,54,0.15); border-left:3px solid #D6AF36; border-radius:10px; transition: all 0.25s ease;">
                                <div style="font-size:10px; font-weight:800; color:#D6AF36; letter-spacing:1px; text-transform:uppercase; margin-bottom:4px;">🎯 Today's Challenge</div>
                                <div style="font-size:12px; color:#cbd5e1; line-height:1.5;">Complete 1 uninterrupted 25-minute study block without checking your phone or switching tabs.</div>
                            </div>
                            <!-- Reflection Question (Purple Accent) -->
                            <div class="re-info-card re-card--purple" style="padding:12px 14px; background:rgba(167,139,250,0.04); border:1px solid rgba(167,139,250,0.15); border-left:3px solid #a78bfa; border-radius:10px; transition: all 0.25s ease;">
                                <div style="font-size:10px; font-weight:800; color:#a78bfa; letter-spacing:1px; text-transform:uppercase; margin-bottom:4px;">🤔 Reflection Question</div>
                                <div style="font-size:12px; color:#cbd5e1; line-height:1.5;">What is one small action you can execute right now that your future self will thank you for on exam day?</div>
                            </div>
                        </div>
                    </div>
                </div>

            </div><!-- /reWsContainer -->

            <!-- 5. Compact Premium Insight Section: Today's Recovery Mission -->
            <div id="reRecoveryMissionBlock" style="margin-top:16px; padding:12px 16px; background:rgba(15,23,42,0.6); border:1px solid rgba(255,255,255,0.06); border-radius:12px; display:flex; align-items:center; justify-content:space-between; gap:12px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <span style="font-size:16px; color:#D6AF36;">🛡️</span>
                    <div>
                        <div style="font-size:10px; font-weight:800; color:#94a3b8; letter-spacing:1px; text-transform:uppercase;">TODAY'S RECOVERY MISSION</div>
                        <div style="font-size:12px; font-weight:700; color:#e2e8f0; margin-top:2px;">Complete 1 reset session &amp; maintain focus clarity</div>
                    </div>
                </div>
                <div id="reMissionStatusBadge" style="font-size:10px; font-weight:800; padding:4px 10px; border-radius:20px; background:rgba(16,185,129,0.15); color:#10B981; border:1px solid rgba(16,185,129,0.3); white-space:nowrap;">
                    <?php echo $todayResetCompleted ? '✓ Completed' : '⚡ In Progress'; ?>
                </div>
            </div>

            <!-- Reset Theme Footer Banner -->
            <div class="re-quote-box" style="margin-top:12px;">
                <span class="re-quote-mark">✦</span>
                <span class="re-quote-text" id="reQuoteDisplay">Daily Recovery Operating Mode Active</span>
                <span class="re-quote-mark">✦</span>
            </div>
        </div>
    </div>

    <!-- ── COL 3: CHOOSE TOOL & QUICK RESET (RIGHT SIDEBAR) ─────────────── -->
    <div class="re-col-right">

        <!-- Choose Your Reset Tool Cards -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div>
                    <div class="re-panel-title">CHOOSE YOUR RESET TOOL</div>
                    <div class="re-panel-sub">Pick what you need right now.</div>
                </div>
            </div>

            <div class="re-tools-selector-grid" id="reToolsGrid">
                <button class="re-select-tool-btn <?php echo $selectedTool === 'breathing' ? 're-tool-selected' : ''; ?>" data-tool="breathing">
                    <div class="re-tool-icon">🌬️</div>
                    <div class="re-tool-title">Box Breathing</div>
                    <div class="re-tool-sub">4-4-4-4</div>
                </button>
                <button class="re-select-tool-btn <?php echo $selectedTool === 'sounds' ? 're-tool-selected' : ''; ?>" data-tool="sounds">
                    <div class="re-tool-icon">🌌</div>
                    <div class="re-tool-title">Mental Scenes</div>
                    <div class="re-tool-sub">Focus &amp; Calm</div>
                </button>
                <button class="re-select-tool-btn <?php echo $selectedTool === 'dump' ? 're-tool-selected' : ''; ?>" data-tool="dump">
                    <div class="re-tool-icon">✏️</div>
                    <div class="re-tool-title">Thought Dump</div>
                    <div class="re-tool-sub">Clear Your Mind</div>
                </button>
                <button class="re-select-tool-btn <?php echo $selectedTool === 'reminder' ? 're-tool-selected' : ''; ?>" data-tool="reminder">
                    <div class="re-tool-icon">❤️</div>
                    <div class="re-tool-title">Positive Reminder</div>
                    <div class="re-tool-sub">Reset Confidence</div>
                </button>
            </div>
        </div>

        <!-- Quick Reset (2 Minutes) -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div>
                    <div class="re-panel-title">QUICK RESET (2 MINUTES)</div>
                    <div class="re-panel-sub">When you need a fast recovery.</div>
                </div>
            </div>

            <div class="re-quick-wrap">
                <div class="re-quick-checklist" id="reQuickChecklist">
                    <!-- Rendered dynamically from state -->
                </div>

                <div class="re-quick-timer-ring">
                    <svg width="84" height="84" viewBox="0 0 84 84">
                        <circle cx="42" cy="42" r="36" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="4"/>
                        <circle id="reQuickTimerCircle" cx="42" cy="42" r="36" fill="none" stroke="#D6AF36" stroke-width="4" stroke-dasharray="226" stroke-dashoffset="0" transform="rotate(-90 42 42)"/>
                    </svg>
                    <div class="re-quick-timer-inner">
                        <div class="re-quick-timer-val" id="reQuickTimerVal">02:00</div>
                        <button class="re-quick-start-btn" id="reQuickStartBtn">Start</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Resets (Fixed Height with Vertical Scroll for >3 items) -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div class="re-panel-title">RECENT RESETS</div>
                <a href="javascript:void(0)" class="re-view-all-link" id="reViewAllBtn">View All</a>
            </div>

            <div class="re-recent-scroll-container" id="reRecentScrollContainer">
                <div class="re-recent-list" id="reRecentList">
                    <!-- Rendered dynamically from state.history -->
                </div>
            </div>
        </div>

    </div>

</div><!-- /re-dashboard-grid -->

<style>
/* ─────────────────────────────────────────────────
   RESET ENGINE — CNM SYSTEM LABS EXACT DESIGN SYSTEM
───────────────────────────────────────────────── */

#rewireResetEngineRoot {
    width:100%; max-width:1440px; margin:0 auto; padding:24px;
    font-family:Inter,system-ui,-apple-system,sans-serif; color:#e2e8f0;
}

/* Subtle Micro-Animations */
.re-ws-content {
    animation: reTabFadeIn 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes reTabFadeIn {
    from { opacity: 0; transform: translateY(4px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Subtle Hover Elevations for Information Cards */
.re-info-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 16px rgba(0,0,0,0.3);
}
.re-card--blue:hover  { border-color: rgba(56,189,248,0.35) !important; }
.re-card--gold:hover  { border-color: rgba(214,175,54,0.35) !important; }
.re-card--purple:hover{ border-color: rgba(167,139,250,0.35) !important; }

/* Mental Reset Scene Viewports */
.re-scene-viewport { border: 1px solid rgba(255,255,255,0.08); position: relative; overflow: hidden; }
.scene-clouds { background: linear-gradient(135deg, rgba(30,27,75,0.7), rgba(15,23,42,0.8)); box-shadow: inset 0 0 30px rgba(167,139,250,0.15); }
.scene-ocean  { background: linear-gradient(135deg, rgba(12,74,110,0.7), rgba(15,23,42,0.8)); box-shadow: inset 0 0 30px rgba(56,189,248,0.15); }
.scene-rain   { background: linear-gradient(135deg, rgba(30,41,59,0.8), rgba(15,23,42,0.9)); box-shadow: inset 0 0 30px rgba(148,163,184,0.15); }
.scene-forest { background: linear-gradient(135deg, rgba(6,78,59,0.7), rgba(15,23,42,0.8)); box-shadow: inset 0 0 30px rgba(16,185,129,0.15); }
.scene-sky    { background: linear-gradient(135deg, rgba(15,23,42,0.95), rgba(30,27,75,0.8)); box-shadow: inset 0 0 30px rgba(214,175,54,0.15); }
.scene-candle { background: linear-gradient(135deg, rgba(69,26,3,0.7), rgba(15,23,42,0.8)); box-shadow: inset 0 0 30px rgba(245,158,11,0.15); }

/* Custom Range Sliders */
input[type="range"] {
    -webkit-appearance: none;
    appearance: none;
    height: 6px;
    background: rgba(255,255,255,0.08);
    border-radius: 4px;
    outline: none;
}
input[type="range"]::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: #D6AF36;
    cursor: pointer;
    box-shadow: 0 0 8px rgba(214,175,54,0.5);
    transition: transform 0.2s;
}
input[type="range"]::-webkit-slider-thumb:hover {
    transform: scale(1.25);
}

/* Sound Cards & Action Buttons */
.re-sound-card {
    display: flex; align-items: center; gap: 8px; padding: 12px 14px;
    background: rgba(255,255,255,0.025); border: 1px solid rgba(255,255,255,0.06);
    border-radius: 12px; font-size: 12px; font-weight: 700; color: #cbd5e1;
    cursor: pointer; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); outline: none;
}
.re-sound-card:hover {
    background: rgba(255,255,255,0.06); transform: translateY(-1px); color: #fff;
}
.re-sound-active {
    background: rgba(167,139,250,0.12) !important;
    border-color: #a78bfa !important;
    color: #fff !important;
    box-shadow: 0 0 12px rgba(167,139,250,0.25);
}

.re-action-btn {
    padding: 10px 18px;
    background: linear-gradient(135deg, #D6AF36, #f59e0b);
    color: #0f172a; border: none; border-radius: 10px;
    font-size: 12px; font-weight: 800; cursor: pointer;
    transition: all 0.2s; box-shadow: 0 4px 12px rgba(214,175,54,0.25);
}
.re-action-btn:hover {
    transform: translateY(-1px); box-shadow: 0 6px 16px rgba(214,175,54,0.35);
}
.re-action-btn-ghost {
    padding: 10px 18px;
    background: rgba(255,255,255,0.04);
    border: 1px solid rgba(255,255,255,0.1);
    color: #cbd5e1; border-radius: 10px;
    font-size: 12px; font-weight: 700; cursor: pointer; transition: all 0.2s;
}
.re-action-btn-ghost:hover {
    background: rgba(255,255,255,0.08); color: #fff;
}

.re-vol-wrap {
    display: flex; align-items: center; gap: 8px;
    background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06);
    padding: 6px 12px; border-radius: 10px; font-size: 11px; color: #94a3b8;
}

/* Header */
.re-top-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; flex-wrap:wrap; gap:16px; }
.re-header-title { font-size:26px; font-weight:900; color:#fff; margin:0 0 4px; letter-spacing:-0.5px; }
.re-header-sub   { font-size:13px; color:#64748b; }

/* Hero Banner */
.re-hero-banner { display:flex; align-items:center; gap:20px; padding:20px 28px; background:linear-gradient(135deg, rgba(167,139,250,0.12), rgba(30,41,59,0.7)); border:1px solid rgba(167,139,250,0.25); border-radius:18px; margin-bottom:24px; }
.re-hero-lotus  { font-size:32px; width:52px; height:52px; background:rgba(167,139,250,0.15); border-radius:14px; display:flex; align-items:center; justify-content:center; }
.re-hero-headline { font-size:18px; font-weight:800; color:#fff; margin-bottom:4px; }
.re-hero-body     { font-size:13px; color:#94a3b8; line-height:1.5; }

/* Main 3-Column Grid */
.re-dashboard-grid { display:grid; grid-template-columns:260px 1fr 340px; gap:20px; }
@media(max-width:1150px) { .re-dashboard-grid { grid-template-columns:1fr; } }

.re-sidebar-section-title { font-size:10px; font-weight:800; letter-spacing:2px; color:#475569; margin-bottom:12px; }

/* Panels */
.re-panel { background:rgba(255,255,255,0.025); border:1px solid rgba(255,255,255,0.06); border-radius:16px; padding:18px; margin-bottom:16px; }
.re-panel-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; }
.re-panel-title  { font-size:11px; font-weight:800; letter-spacing:1.5px; color:#94a3b8; text-transform:uppercase; }
.re-panel-sub    { font-size:11px; color:#475569; margin-top:2px; }

/* Col 1 Calendar */
.re-cal-grid { display:grid; grid-template-columns:repeat(7, 1fr); gap:6px; margin-bottom:12px; }
.re-cal-col  { display:flex; flex-direction:column; align-items:center; gap:4px; }
.re-cal-letter { font-size:9px; color:#475569; font-weight:700; }
.re-cal-bar  { width:100%; height:32px; background:rgba(255,255,255,0.03); border-radius:6px; display:flex; align-items:center; justify-content:center; }
.re-cal-done { background:rgba(214,175,54,0.2) !important; border:1px solid rgba(214,175,54,0.4); }
.re-cal-check { font-size:10px; color:#D6AF36; font-weight:900; }
.re-cal-date { font-size:9px; color:#64748b; }
.re-streak-meta { margin-top:8px; }
.re-streak-days { font-size:13px; font-weight:800; color:#fff; }
.re-streak-sub  { font-size:11px; color:#64748b; margin-top:2px; }

/* Col 1 Recommended Tools */
.re-rec-list { display:flex; flex-direction:column; gap:10px; }
.re-rec-item { display:flex; align-items:center; gap:12px; padding:10px; background:rgba(255,255,255,0.02); border-radius:10px; transition: background 0.2s; }
.re-rec-item:hover { background:rgba(255,255,255,0.06); }
.re-rec-icon { font-size:18px; width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; }
.re-icon--green { background:rgba(16,185,129,0.12); }
.re-icon--gold  { background:rgba(214,175,54,0.12); }
.re-rec-name { font-size:12px; font-weight:700; color:#e2e8f0; }
.re-rec-dur  { font-size:11px; color:#64748b; }

/* Col 2 Workspace */
.re-workspace-panel { background:rgba(255,255,255,0.025); border:1px solid rgba(255,255,255,0.06); border-radius:18px; padding:24px; margin-bottom:16px; }
.re-ws-title { font-size:12px; font-weight:800; letter-spacing:2px; color:#94a3b8; margin:0 0 2px; }
.re-ws-sub   { font-size:12px; color:#64748b; margin-bottom:20px; }

/* Box Breathing Stage */
.re-breath-stage {
    position:relative; width:220px; height:220px; margin:0 auto 20px;
    display:flex; align-items:center; justify-content:center;
    border-radius: 50%;
    transition: transform 1s cubic-bezier(0.4, 0, 0.2, 1), filter 0.8s ease;
}
.re-breath-stage::before {
    content: '';
    position: absolute;
    inset: -15px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(167,139,250,0.25) 0%, rgba(214,175,54,0.06) 50%, transparent 70%);
    animation: rePurpleAmbientGlow 6s ease-in-out infinite alternate;
    pointer-events: none;
    z-index: 0;
}

@keyframes rePurpleAmbientGlow {
    0% { transform: scale(0.95); opacity: 0.4; filter: blur(10px); }
    100% { transform: scale(1.1); opacity: 0.75; filter: blur(18px); }
}

.re-breath-stage.inhale {
    transform: scale(1.15);
    filter: drop-shadow(0 0 16px rgba(214,175,54,0.4));
}
.re-breath-stage.hold {
    transform: scale(1.15);
    filter: drop-shadow(0 0 20px rgba(167,139,250,0.5));
}
.re-breath-stage.exhale {
    transform: scale(0.92);
    filter: drop-shadow(0 0 8px rgba(16,185,129,0.3));
}

.re-breath-svg   { position:absolute; inset:0; z-index:1; }
.re-breath-ring  { transition: stroke-dashoffset 0.8s ease-in-out, stroke 0.5s ease; }
.re-breath-center{ text-align:center; z-index:2; }
.re-breath-phase-text { font-size:12px; font-weight:700; color:#94a3b8; text-transform:uppercase; transition: color 0.3s; }
.re-breath-timer { font-size:36px; font-weight:900; color:#fff; line-height:1.1; font-family:monospace; margin:2px 0; }
.re-breath-actions { display:flex; justify-content:center; gap:10px; margin-bottom:24px; }
.re-breath-btn   { padding:8px 20px; background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.12); color:#fff; font-size:12px; font-weight:700; border-radius:20px; cursor:pointer; transition: background 0.2s, transform 0.2s; }
.re-breath-btn:hover { background:rgba(255,255,255,0.12); transform:translateY(-1px); }
.re-breath-btn-sub { background:transparent; border:none; color:#64748b; font-size:12px; cursor:pointer; }
.re-breath-btn-sub:hover { color:#fff; }

/* Stepper */
.re-stepper { display:flex; align-items:center; justify-content:center; gap:8px; margin-bottom:12px; }
.re-step    { display:flex; flex-direction:column; align-items:center; text-align:center; }
.re-step-num { width:24px; height:24px; border-radius:50%; background:rgba(255,255,255,0.06); color:#64748b; font-size:11px; font-weight:800; display:flex; align-items:center; justify-content:center; margin-bottom:6px; transition: all 0.3s; }
.re-step--active .re-step-num { background:#D6AF36; color:#0f172a; transform: scale(1.1); }
.re-step-lbl { font-size:10px; color:#64748b; line-height:1.2; }
.re-step-lbl span { font-size:9px; color:#475569; }
.re-step-line { flex:1; max-width:30px; height:1px; background:rgba(255,255,255,0.08); margin-bottom:16px; }
.re-cycle-info { text-align:center; font-size:11px; color:#64748b; margin-bottom:20px; }

/* Quote Box */
.re-quote-box { padding:14px 20px; background:rgba(167,139,250,0.05); border:1px solid rgba(167,139,250,0.15); border-radius:12px; text-align:center; font-style:italic; font-size:12px; color:#cbd5e1; }
.re-quote-mark { color:#a78bfa; font-weight:900; margin:0 4px; }

/* Col 3 Choose Tool Selector Cards */
.re-tools-selector-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:14px; }
.re-select-tool-btn {
    display:flex; flex-direction:column; align-items:center; text-align:center; padding:14px 10px;
    background:rgba(255,255,255,0.025); border:1px solid rgba(255,255,255,0.06); border-radius:14px;
    cursor:pointer; transition:all 0.2s; outline:none;
}
.re-select-tool-btn:hover { background:rgba(255,255,255,0.06); transform:translateY(-1px); }
.re-tool-selected { background:rgba(167,139,250,0.1) !important; border-color:#a78bfa !important; box-shadow:0 0 12px rgba(167,139,250,0.2); }
.re-tool-icon  { font-size:22px; margin-bottom:6px; }
.re-tool-title { font-size:12px; font-weight:700; color:#fff; margin-bottom:2px; }
.re-tool-sub   { font-size:10px; color:#64748b; }

.re-form-lbl { font-size:11px; font-weight:700; color:#a78bfa; margin-bottom:4px; display:block; }
.re-form-input {
    width: 100%;
    background: rgba(15,23,42,0.9);
    border: 1px solid rgba(167,139,250,0.25);
    border-radius: 8px;
    padding: 8px 12px;
    font-size: 12px;
    color: #e2e8f0;
    font-family: inherit;
    outline: none;
    box-sizing: border-box;
    transition: border-color 0.2s, box-shadow 0.2s;
}
select.re-form-input {
    appearance: none;
    -webkit-appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='%23a78bfa' viewBox='0 0 16 16'%3E%3Cpath d='M7.247 11.14 2.451 5.658C1.885 5.013 2.345 4 3.204 4h9.592a1 1 0 0 1 .753 1.659l-4.796 5.48a1 1 0 0 1-1.506 0z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 10px center;
    padding-right: 28px;
}
.re-form-input:focus {
    border-color: #D6AF36;
    box-shadow: 0 0 10px rgba(214,175,54,0.25);
}

/* Quick Reset */
.re-quick-wrap { display:flex; justify-content:space-between; align-items:center; gap:14px; }
.re-quick-checklist { display:flex; flex-direction:column; gap:8px; flex:1; }
.re-quick-item { display:flex; align-items:center; gap:8px; font-size:11px; color:#94a3b8; cursor:pointer; user-select:none; transition: color 0.2s; }
.re-quick-item:hover { color:#fff; }
.re-quick-check { width:16px; height:16px; border-radius:50%; border:1.5px solid rgba(255,255,255,0.2); display:flex; align-items:center; justify-content:center; font-size:10px; color:#D6AF36; flex-shrink:0; }
.re-quick-done  { color:#64748b !important; text-decoration:line-through; }
.re-quick-done .re-quick-check { background:rgba(214,175,54,0.15); border-color:#D6AF36; }

.re-quick-timer-ring { position:relative; width:84px; height:84px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
.re-quick-timer-inner{ position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); text-align:center; }
.re-quick-timer-val  { font-size:13px; font-weight:800; color:#fff; font-family:monospace; }
.re-quick-start-btn  { font-size:10px; font-weight:800; color:#D6AF36; background:transparent; border:none; cursor:pointer; margin-top:2px; }

/* Recent Resets */
.re-view-all-link { font-size:11px; font-weight:700; color:#a78bfa; text-decoration:none; }
.re-recent-scroll-container { max-height:185px; overflow-y:auto; overflow-x:hidden; padding-right:4px; }
.re-recent-scroll-container::-webkit-scrollbar { width:4px; }
.re-recent-scroll-container::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.15); border-radius:4px; }
.re-recent-list { display:flex; flex-direction:column; gap:8px; }
.re-recent-item { display:flex; align-items:center; justify-content:space-between; padding:10px 12px; background:rgba(255,255,255,0.02); border:1px solid rgba(255,255,255,0.05); border-radius:10px; font-size:12px; }
.re-recent-left { display:flex; align-items:center; gap:8px; }
.re-recent-icon { color:#a78bfa; font-size:14px; }
.re-recent-date { font-size:11px; color:#64748b; }
.re-recent-cause{ font-weight:700; color:#e2e8f0; }
.re-recent-dur  { font-size:11px; color:#94a3b8; }

.re-hidden { display:none !important; }
</style>

<script>
(function () {
'use strict';

// ═══════════════════════════════════════════════════════════
// STATE & CONFIG (SAFE WINDOW WRAPPER)
// ═══════════════════════════════════════════════════════════

const STUDENT_ID = parseInt(document.getElementById('rewireResetEngineRoot')?.dataset.studentId || '0');
const AUDIO_BASE_URL = document.getElementById('rewireResetEngineRoot')?.dataset.audioBase || '';

// Safe initialization of UniversalToolManager (Zero ReferenceError risk)
const mgr = (typeof window.UniversalToolManager !== 'undefined')
    ? new window.UniversalToolManager('reset_engine', 'default')
    : (typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('reset_engine', 'default') : null);

let state = <?php echo json_encode([
    'entry_uuid'             => $reData['entry_uuid'] ?? null,
    'last_session_date'      => $todayStr,
    'selected_tool'          => $selectedTool,
    'sound_preset'           => $soundPreset,
    'sound_volume'           => $soundVolume,
    'thought_dump_history'   => $thoughtDumps,
    'positive_reminder_quote'=> $currentPositiveMessage,
    'nature_sound_sessions'  => $natureSoundSessions,
    'quick_reset_sessions'   => $quickResetSessions,
    'history'                => $history,
    'checklist'              => $checklist,
    'breathing_cycles'        => $breathingCycles,
    'breathing_completed'     => $breathingCompleted,
    'last_breathing_time'      => $lastBreathingTime,
    'total_breathing_sessions' => $totalBreathingSessions,
    'today_reset_completed'    => $todayResetCompleted,
    'focus_minutes'           => $focusMinutes,
    'recovery_minutes'        => $recoveryMinutes,
    'last_positive_message_date' => $lastQuoteDate,
    'last_quote_idx'         => $quoteIdx,
    'streak'                 => $streakCount,
    'total_xp'               => $totalXp,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

if (!state.entry_uuid) {
    state.entry_uuid = (typeof crypto !== 'undefined' && crypto.randomUUID)
        ? crypto.randomUUID()
        : Date.now().toString(36) + Math.random().toString(36).slice(2);
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function notifyUser(title, msg) {
    if (mgr && typeof mgr.showSuccessToast === 'function') {
        try {
            mgr.showSuccessToast(0, title, msg);
            return;
        } catch (e) {}
    }
    let toast = document.getElementById('reToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'reToast';
        toast.style.cssText = 'position:fixed; bottom:24px; right:24px; z-index:999999; background:#0F172A; border:1px solid rgba(214,175,54,0.4); color:#fff; padding:10px 16px; border-radius:10px; font-size:12px; font-weight:700; box-shadow:0 8px 24px rgba(0,0,0,0.5); display:flex; align-items:center; gap:8px;';
        document.body.appendChild(toast);
    }
    toast.innerHTML = `<span style="color:#D6AF36;">${escapeHtml(title)}</span> <span>${escapeHtml(msg)}</span>`;
    toast.style.display = 'flex';
    setTimeout(() => { toast.style.display = 'none'; }, 4000);
}

// ─── Autosave Architecture ───────────────────────────────────────────────────
let _dirty        = false;
let _autosaveTimer = null;

function markDirty() {
    _dirty = true;
    clearTimeout(_autosaveTimer);
    _autosaveTimer = setTimeout(flushSave, 700);
}

async function flushSave(status = 'active', progress = null) {
    if (!_dirty && status === 'active') return;
    _dirty = false;
    const score = calcScore();
    if (mgr) {
        try {
            await mgr.save(state, status, progress ?? score, STUDENT_ID || null);
            if (typeof mgr.showSavedIndicator === 'function') mgr.showSavedIndicator();
        } catch (e) {
            _dirty = true;
            console.error('[Reset Engine Persist Error]', { error: e.message || String(e), studentId: STUDENT_ID, timestamp: new Date().toISOString() });
            notifyUser('Sync Notice', 'Unable to auto-save Reset Engine state. Retrying on next action.');
        }
    }
}

function calcScore() {
    const chkDone = (state.checklist || []).filter(c => c.done).length;
    return Math.min(100, 60 + (chkDone * 8));
}

// ═══════════════════════════════════════════════════════════
// WORKSPACE SWITCHER
// ═══════════════════════════════════════════════════════════

function renderToolSelector() {
    const tool = state.selected_tool || 'breathing';

    document.querySelectorAll('#reToolsGrid .re-select-tool-btn').forEach(btn => {
        btn.classList.toggle('re-tool-selected', btn.dataset.tool === tool);
    });

    const panels = { breathing: 'reWsBreathing', sounds: 'reWsSounds', dump: 'reWsDump', reminder: 'reWsReminder' };
    Object.keys(panels).forEach(k => {
        const el = document.getElementById(panels[k]);
        if (el) el.classList.toggle('re-hidden', k !== tool);
    });

    const titleEl = document.getElementById('reWsTitle');
    const subEl   = document.getElementById('reWsSub');
    if (tool === 'breathing') { if (titleEl) titleEl.textContent = 'BREATH. RESET. REALIGN.'; if (subEl) subEl.textContent = 'Follow the breathing cycle.'; }
    if (tool === 'sounds')    { if (titleEl) titleEl.textContent = 'MENTAL RESET SCENES'; if (subEl) subEl.textContent = 'Subtle visual ambience & gentle focus sounds.'; }
    if (tool === 'dump')      { if (titleEl) titleEl.textContent = 'THOUGHT DUMP'; if (subEl) subEl.textContent = 'Write your thoughts. Clear your mind.'; }
    if (tool === 'reminder')  { if (titleEl) titleEl.textContent = 'POSITIVE REMINDER'; if (subEl) subEl.textContent = 'Reset your confidence.'; }
}

function initToolSelector() {
    document.getElementById('reToolsGrid')?.addEventListener('click', e => {
        const btn = e.target.closest('.re-select-tool-btn');
        if (!btn) return;
        state.selected_tool = btn.dataset.tool;
        renderToolSelector();
        markDirty();
    });

    document.getElementById('reRecList')?.addEventListener('click', e => {
        const item = e.target.closest('.re-rec-item');
        if (!item) return;
        const toolKey = item.dataset.tool;
        if (toolKey) {
            state.selected_tool = toolKey;
            renderToolSelector();
            document.querySelector('.re-workspace-panel')?.scrollIntoView({ behavior: 'smooth' });
            markDirty();
        }
    });
}

// ═══════════════════════════════════════════════════════════
// 4-4-4-4 BOX BREATHING ENGINE (CLEAN RING LAYOUT)
// ═══════════════════════════════════════════════════════════

let breathTimer = null;
let breathSec = 4;
let phaseIdx = 0;
let cycle = 1;
let breathRunning = false;

const PHASES = [
    { name: 'Inhale', step: 'reStep1', offset: 0, stageClass: 'inhale', hrv: 'Centering', cortisol: 'Lowering', focus: 'Restoring' },
    { name: 'Hold',   step: 'reStep2', offset: 56, stageClass: 'hold', hrv: 'Stabilizing', cortisol: 'Dropping', focus: 'Deepening' },
    { name: 'Exhale', step: 'reStep3', offset: 113, stageClass: 'exhale', hrv: 'Relaxed', cortisol: 'Optimal', focus: 'Balanced' },
    { name: 'Hold',   step: 'reStep4', offset: 170, stageClass: 'hold', hrv: 'Calm', cortisol: 'Low', focus: 'Sharp' }
];

function initBreathing() {
    const startBtn = document.getElementById('reBreathStartBtn');
    const pauseBtn = document.getElementById('reBreathPauseBtn');
    const skipBtn  = document.getElementById('reBreathSkipBtn');

    startBtn?.addEventListener('click', () => {
        if (startBtn) startBtn.style.display = 'none';
        if (pauseBtn) {
            pauseBtn.style.display = 'inline-block';
            pauseBtn.textContent = '|| Pause';
        }
        breathRunning = true;
        runBreathing();
    });

    pauseBtn?.addEventListener('click', () => {
        if (breathRunning) {
            clearInterval(breathTimer);
            breathTimer = null;
            breathRunning = false;
            pauseBtn.textContent = '▶ Resume';
        } else {
            pauseBtn.textContent = '|| Pause';
            breathRunning = true;
            runBreathing();
        }
    });

    skipBtn?.addEventListener('click', () => {
        if (!breathRunning && cycle === 1 && breathSec === 4) {
            if (startBtn) startBtn.style.display = 'none';
            if (pauseBtn) {
                pauseBtn.style.display = 'inline-block';
                pauseBtn.textContent = '|| Pause';
            }
            breathRunning = true;
        }
        phaseIdx = (phaseIdx + 1) % 4;
        breathSec = 4;
        if (phaseIdx === 0) {
            cycle++;
            if (cycle > 3) {
                cycle = 3;
                completeBreathingSession();
                return;
            }
        }
        updateBreathingUI();
    });
}

function runBreathing() {
    if (breathTimer) clearInterval(breathTimer);
    breathTimer = setInterval(() => {
        if (!breathRunning) return;
        breathSec--;
        if (breathSec < 0) {
            phaseIdx = (phaseIdx + 1) % 4;
            breathSec = 4;
            if (phaseIdx === 0) {
                state.breathing_cycles = cycle;
                cycle++;
                if (cycle > 3) {
                    clearInterval(breathTimer);
                    breathTimer = null;
                    breathRunning = false;
                    completeBreathingSession();
                    return;
                }
            }
        }
        updateBreathingUI();
    }, 1000);
}

function completeBreathingSession() {
    state.breathing_cycles = 3;
    state.breathing_completed = true;
    state.last_breathing_time = Math.floor(Date.now() / 1000);
    state.total_breathing_sessions = (state.total_breathing_sessions || 0) + 1;
    state.recovery_minutes = (state.recovery_minutes || 0) + 5;
    state.today_reset_completed = true;

    appendHistoryRecord('Box Breathing', 5, '3 cycles completed');

    const stageEl = document.getElementById('reBreathStage');
    const phaseEl = document.getElementById('reBreathPhase');
    const timerEl = document.getElementById('reBreathTimer');
    const cycleEl = document.getElementById('reCycleInfo');
    const pauseBtn= document.getElementById('reBreathPauseBtn');
    const badgeEl = document.getElementById('reMissionStatusBadge');

    if (stageEl) stageEl.className = 're-breath-stage';
    if (phaseEl) phaseEl.textContent = 'Complete!';
    if (timerEl) timerEl.textContent = '✓';
    if (cycleEl) cycleEl.textContent = '3 of 3 cycles completed. Ready to study!';
    if (pauseBtn) pauseBtn.textContent = '▶ Restart';
    if (badgeEl) badgeEl.textContent = '✓ Completed';

    notifyUser('✓ Breathing Reset Complete', 'Nervous system relaxed. Brain reset & ready to focus!');
    markDirty();
}

function updateBreathingUI() {
    const p = PHASES[phaseIdx];
    const stageEl = document.getElementById('reBreathStage');
    const phaseEl = document.getElementById('reBreathPhase');
    const timerEl = document.getElementById('reBreathTimer');
    const ring    = document.getElementById('reBreathRing');
    const cycleEl = document.getElementById('reCycleInfo');

    const hrvEl = document.getElementById('reIndHrv');
    const cortEl = document.getElementById('reIndCortisol');
    const focEl = document.getElementById('reIndFocus');

    if (stageEl) stageEl.className = 're-breath-stage ' + p.stageClass;
    if (phaseEl) phaseEl.textContent = p.name;
    if (timerEl) timerEl.textContent = '00:0' + breathSec;
    if (ring)    ring.style.strokeDashoffset = p.offset;
    if (cycleEl) cycleEl.textContent = `Cycle ${Math.min(3, cycle)} of 3`;

    if (hrvEl) hrvEl.textContent = p.hrv;
    if (cortEl) cortEl.textContent = p.cortisol;
    if (focEl) focEl.textContent = p.focus;

    for (let i = 1; i <= 4; i++) {
        document.getElementById('reStep' + i)?.classList.toggle('re-step--active', i === (phaseIdx + 1));
    }
}

// ═══════════════════════════════════════════════════════════
// MENTAL RESET SCENES (WITH EXPANDED USAGE DETAILS)
// ═══════════════════════════════════════════════════════════

let localAudioPlayer = null;
let natureTimer = null;

const SCENES_CONFIG = {
    birds:    { icon: '🐦', title: 'Morning Birds Scene', sub: '"The world isn\'t rushing. You don\'t need to rush either."', class: 'scene-clouds', file: 'birds-morning.mp3', dur: '10–15 mins', bestTime: 'Morning / Warmup', situation: 'Morning Anxiety' },
    forest:   { icon: '🌲', title: 'Forest Birds Scene', sub: '"Listen to the canopy. Your attention is returning to center."', class: 'scene-forest', file: 'forest-birds.mp3', dur: '12–15 mins', bestTime: 'Midday Break', situation: 'Mental Fatigue' },
    wind:     { icon: '🍃', title: 'Wind Through Trees', sub: '"Feel the steady breeze. Let unnecessary stress blow past you."', class: 'scene-clouds', file: 'wind-through-trees.mp3', dur: '8–12 mins', bestTime: 'Post-Test Reset', situation: 'High Stress' },
    crickets: { icon: '🌙', title: 'Night Crickets Scene', sub: '"Let the quiet remind you that your mind doesn\'t need to solve everything tonight."', class: 'scene-sky', file: 'night-crickets.mp3', dur: '15–20 mins', bestTime: 'Before Sleep', situation: 'Overthinking' },
    rain:     { icon: '🌧️', title: 'Light Rain Scene', sub: '"Listen to the gentle rain. Mental clutter washes away."', class: 'scene-rain', file: 'light-rain.mp3', dur: '10–20 mins', bestTime: 'Deep Study Block', situation: 'Distraction' },
    stream:   { icon: '🌊', title: 'Forest Stream Scene', sub: '"Notice the rhythm of the water. Allow your breathing to naturally slow."', class: 'scene-ocean', file: 'forest-stream.mp3', dur: '10–15 mins', bestTime: 'Between Blocks', situation: 'Low Energy' }
};

function renderSceneViewport(preset) {
    const config = SCENES_CONFIG[preset] || SCENES_CONFIG.birds;
    const viewport = document.getElementById('reSceneViewport');
    const iconEl = document.getElementById('reSceneIcon');
    const titleEl = document.getElementById('reSceneTitle');
    const subEl = document.getElementById('reSceneSub');

    const durEl = document.getElementById('reSceneDuration');
    const bestEl = document.getElementById('reSceneBestTime');
    const sitEl = document.getElementById('reSceneSituation');

    if (viewport) viewport.className = 're-scene-viewport ' + config.class;
    if (iconEl) iconEl.textContent = config.icon;
    if (titleEl) titleEl.textContent = config.title;
    if (subEl) subEl.textContent = config.sub;

    if (durEl) durEl.textContent = config.dur;
    if (bestEl) bestEl.textContent = config.bestTime;
    if (sitEl) sitEl.textContent = config.situation;
}

async function playAmbientSound(preset, volume) {
    stopAmbientSound();
    const volRatio = Math.max(0, Math.min(1, volume / 100));

    const config = SCENES_CONFIG[preset] || SCENES_CONFIG.birds;
    const fileUrl = AUDIO_BASE_URL + config.file;

    try {
        localAudioPlayer = new Audio(fileUrl);
        localAudioPlayer.loop = true;
        localAudioPlayer.volume = volRatio;

        const playPromise = localAudioPlayer.play();
        if (playPromise !== undefined) {
            await playPromise;
        }
    } catch(e) {
        notifyUser('Audio Scene', 'Playing local ambient recording: ' + config.title);
    }
}

function setSoundVolume(volume) {
    const volRatio = Math.max(0, Math.min(1, volume / 100));
    if (localAudioPlayer) {
        localAudioPlayer.volume = volRatio;
    }
}

function stopAmbientSound() {
    if (localAudioPlayer) {
        try {
            localAudioPlayer.pause();
            localAudioPlayer.currentTime = 0;
        } catch(e) {}
        localAudioPlayer = null;
    }
}

// ═══════════════════════════════════════════════════════════
// QUICK RESET CHECKLIST & 2-MINUTE TIMER
// ═══════════════════════════════════════════════════════════

let quickTimer = null;
let quickSec = 120;
let quickRunning = false;

function renderQuickChecklist() {
    const container = document.getElementById('reQuickChecklist');
    if (!container) return;

    container.innerHTML = (state.checklist || []).map(item => `
        <div class="re-quick-item ${item.done ? 're-quick-done' : ''}" data-item-id="${escapeHtml(item.id)}">
            <div class="re-quick-check">${item.done ? '✓' : ''}</div>
            <span>${escapeHtml(item.label)}</span>
        </div>
    `).join('');

    container.querySelectorAll('.re-quick-item').forEach(el => {
        el.addEventListener('click', () => {
            const id = el.dataset.itemId;
            const item = state.checklist.find(c => c.id === id);
            if (!item) return;
            item.done = !item.done;
            renderQuickChecklist();
            markDirty();
        });
    });
}

function initQuickResetTimer() {
    const startBtn = document.getElementById('reQuickStartBtn');
    const timerVal = document.getElementById('reQuickTimerVal');
    const ringCircle = document.getElementById('reQuickTimerCircle');

    startBtn?.addEventListener('click', () => {
        if (quickRunning) {
            clearInterval(quickTimer);
            quickTimer = null;
            quickRunning = false;
            startBtn.textContent = 'Start';
            return;
        }

        quickSec = 120;
        quickRunning = true;
        startBtn.textContent = 'Pause';

        if (quickTimer) clearInterval(quickTimer);
        quickTimer = setInterval(() => {
            quickSec--;
            if (quickSec <= 0) {
                clearInterval(quickTimer);
                quickTimer = null;
                quickRunning = false;
                quickSec = 0;

                (state.checklist || []).forEach(c => c.done = true);
                renderQuickChecklist();

                state.quick_reset_sessions = state.quick_reset_sessions || [];
                state.quick_reset_sessions.unshift({
                    id: Date.now().toString(),
                    duration: 2,
                    completed: true,
                    timestamp: Math.floor(Date.now() / 1000)
                });
                state.recovery_minutes = (state.recovery_minutes || 0) + 2;
                state.today_reset_completed = true;

                appendHistoryRecord('Quick Reset', 2, '2-minute recovery completed');
                notifyUser('✓ Quick Reset Complete', 'Fast recovery completed! You are ready to focus.');

                const badgeEl = document.getElementById('reMissionStatusBadge');
                if (badgeEl) badgeEl.textContent = '✓ Completed';

                if (timerVal) timerVal.textContent = '00:00';
                if (startBtn) startBtn.textContent = 'Restart';
                markDirty();
                return;
            }

            const m = Math.floor(quickSec / 60);
            const s = quickSec % 60;
            if (timerVal) timerVal.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            if (ringCircle) {
                const offset = Math.round(226 * (1 - (quickSec / 120)));
                ringCircle.style.strokeDashoffset = offset;
            }
        }, 1000);
    });
}

// ═══════════════════════════════════════════════════════════
// RECENT RESETS HISTORY (APPENDS & SCROLLS FOR >3 ITEMS)
// ═══════════════════════════════════════════════════════════

function appendHistoryRecord(type, mins, cause) {
    if (!state.history || !Array.isArray(state.history)) {
        state.history = [];
    }

    const newEntry = {
        id: (typeof crypto !== 'undefined' && crypto.randomUUID) ? crypto.randomUUID() : 'h-' + Date.now(),
        date: new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
        cause: cause || 'Focus Recovery',
        mins: mins || 4,
        type,
        timestamp: Math.floor(Date.now() / 1000)
    };

    state.history.unshift(newEntry);
    state.history.sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));

    renderRecentResets();
    markDirty();
}

function renderRecentResets() {
    const container = document.getElementById('reRecentList');
    if (!container) return;

    const list = state.history || [];
    if (list.length === 0) {
        container.innerHTML = '<div style="color:#475569;font-size:11px;font-style:italic;">No reset history logged yet.</div>';
        return;
    }

    container.innerHTML = list.map(item => `
        <div class="re-recent-item" data-history-id="${escapeHtml(item.id)}">
            <div class="re-recent-left">
                <span class="re-recent-icon">✦</span>
                <div>
                    <div class="re-recent-date">${escapeHtml(item.date)} • ${escapeHtml(item.type || 'Reset')}</div>
                    <div class="re-recent-cause">${escapeHtml(item.cause)}</div>
                </div>
            </div>
            <div class="re-recent-dur">${item.mins} min ›</div>
        </div>
    `).join('');
}

// ═══════════════════════════════════════════════════════════
// AI RECOVERY COACH ENGINE (TEXT + EMOTION + NEXT ACTION GENERATOR)
// ═══════════════════════════════════════════════════════════

let lastResponseText = '';

const NEXT_ACTIONS = [
    "Open your notebook, set a 25-minute timer, and write out 3 key problem steps right now.",
    "Isolate the single hardest sub-topic and solve 2 standard textbook examples step-by-step.",
    "Put your phone in another room, take one deep breath, and commit to 20 quiet study minutes.",
    "Open a fresh sheet of paper and derive 5 core formulas from memory before attempting questions.",
    "Ignore your full backlog for now; focus entirely on completing line item #1 on your study list."
];

function generateContextualThoughtResponse(text, emotion, intensity) {
    const lowerText = text.toLowerCase();
    let candidates = [];

    // 1. Specific Keyword & Situation Matchers
    if (lowerText.includes('wasted') || lowerText.includes('whole day') || lowerText.includes('entire day') || lowerText.includes('lost time') || lowerText.includes('ruined day')) {
        candidates.push("You are judging your entire day based on its ending. One unproductive day doesn't erase months of effort. Protect the next 45 minutes instead of replaying today's mistakes.");
        candidates.push("You cannot recover today. You can still protect the next hour. Close everything else and complete one small study block.");
    }
    if (lowerText.includes('forgot') || lowerText.includes('formula') || lowerText.includes('rotational') || lowerText.includes('physics') || lowerText.includes('remember')) {
        candidates.push("Stress often feels like forgetting. Before solving questions, rebuild the formula sheet for 15 minutes. Retrieval becomes easier once your brain feels safe again.");
        candidates.push("Your brain hasn't forgotten everything. Stress makes retrieval feel worse than reality. Don't test yourself immediately. Spend the next 15 minutes rebuilding your formula sheet before solving questions.");
    }
    if (lowerText.includes('backlog') || lowerText.includes('pending') || lowerText.includes('syllabus') || lowerText.includes('mountain') || lowerText.includes('too much')) {
        candidates.push("Your brain is reacting to the size of the mountain. Ignore the mountain. Finish the next chapter only.");
        candidates.push("Your brain is reacting to the size of the backlog instead of the next action. Ignore the entire backlog for now. Choose one chapter. Finish only that.");
    }
    if (lowerText.includes('clear jee') || lowerText.includes('neet') || lowerText.includes('fail') || lowerText.includes('don\'t think') || lowerText.includes('rank')) {
        candidates.push("Right now you're trying to solve a future problem while emotionally exhausted. Today's responsibility isn't clearing JEE. Today's responsibility is completing today's next study session.");
        candidates.push("You're attempting to evaluate an entire exam outcome while under temporary fatigue. Bring your focus back to the current pomodoro block.");
    }
    if (lowerText.includes('mock') || lowerText.includes('marks') || lowerText.includes('test score') || lowerText.includes('low marks')) {
        candidates.push("A mock test score is diagnostic data, not a measure of your intelligence. Extract your top 3 conceptual errors, solve those specific problems, and move forward.");
    }

    // 2. Emotion Fallbacks
    if (candidates.length === 0) {
        if (emotion === 'Guilty') {
            candidates.push("Guilt is an emotional loop that produces zero progress. Shift your focus from what you didn't do to the single task you can complete right now.");
        } else if (emotion === 'Anxiety') {
            candidates.push("Anxiety makes every problem look twice its actual size. Pick the smallest, easiest task on your list and finish it to ground your mind.");
        } else if (emotion === 'Overwhelmed') {
            candidates.push("Overwhelm happens when you process 10 tasks simultaneously. Close 9 tabs, hide the main to-do list, and focus on line item 1.");
        } else if (emotion === 'Frustrated') {
            candidates.push("Frustration is a sign that your current method isn't working. Step back for 5 minutes, simplify the approach, and try again.");
        } else if (emotion === 'Fear') {
            candidates.push("Fear thrives on passive overthinking. The moment your pen touches paper, fear starts to dissolve.");
        } else {
            candidates.push("Your thoughts have been written down. Take a deep breath and return to your next executable action.");
        }
    }

    if (intensity >= 8) {
        candidates = candidates.map(c => "Take a deep breath first. " + c);
    }

    let chosen = candidates[Math.floor(Math.random() * candidates.length)];
    if (chosen === lastResponseText && candidates.length > 1) {
        chosen = candidates.find(c => c !== lastResponseText) || chosen;
    }
    lastResponseText = chosen;
    return chosen;
}

function initSoundsAndDump() {
    // Mental Scene Preset Selection
    document.querySelectorAll('#reWsSounds .re-sound-card').forEach(btn => {
        btn.addEventListener('click', () => {
            state.sound_preset = btn.dataset.preset;
            document.querySelectorAll('#reWsSounds .re-sound-card').forEach(b => b.classList.toggle('re-sound-active', b.dataset.preset === state.sound_preset));
            renderSceneViewport(state.sound_preset);
            playAmbientSound(state.sound_preset, state.sound_volume);
            markDirty();
        });
    });

    renderSceneViewport(state.sound_preset || 'birds');

    // Sound Play / Stop Control
    const playBtn = document.getElementById('reSoundPlayBtn');
    const stopBtn = document.getElementById('reSoundStopBtn');
    const volSlider = document.getElementById('reSoundVolSlider');
    const volVal = document.getElementById('reSoundVolVal');

    volSlider?.addEventListener('input', (e) => {
        state.sound_volume = parseInt(e.target.value, 10);
        if (volVal) volVal.textContent = `${state.sound_volume}%`;
        setSoundVolume(state.sound_volume);
        markDirty();
    });

    playBtn?.addEventListener('click', () => {
        if (playBtn.textContent.includes('Play')) {
            playBtn.textContent = '⏸ Pause Scene';
            playAmbientSound(state.sound_preset || 'birds', state.sound_volume || 70);
            
            if (natureTimer) clearInterval(natureTimer);
            natureTimer = setTimeout(() => {
                state.nature_sound_sessions = state.nature_sound_sessions || [];
                state.nature_sound_sessions.unshift({
                    id: Date.now().toString(),
                    preset: state.sound_preset,
                    duration: 5,
                    timestamp: Math.floor(Date.now() / 1000)
                });
                state.recovery_minutes = (state.recovery_minutes || 0) + 5;
                state.today_reset_completed = true;

                appendHistoryRecord('Mental Reset Scene', 5, 'Scene: ' + (state.sound_preset || 'Morning Birds'));
                notifyUser('✓ Scene Reset Complete', 'Mental reset completed! Mind refreshed & grounded.');

                const badgeEl = document.getElementById('reMissionStatusBadge');
                if (badgeEl) badgeEl.textContent = '✓ Completed';

                playBtn.textContent = '▶ Play Scene';
                stopAmbientSound();
                markDirty();
            }, 300000);
        } else {
            playBtn.textContent = '▶ Play Scene';
            stopAmbientSound();
            if (natureTimer) clearTimeout(natureTimer);
        }
    });

    stopBtn?.addEventListener('click', () => {
        playBtn.textContent = '▶ Play Scene';
        stopAmbientSound();
        if (natureTimer) clearTimeout(natureTimer);
    });

    // Thought Dump Submit with Required Inline Validation & AI Coaching Guidance + Next Action Block
    document.getElementById('reDumpSubmitBtn')?.addEventListener('click', () => {
        const input = document.getElementById('reDumpInput');
        const errorTextEl = document.getElementById('reDumpErrorText');
        const emotionSelect = document.getElementById('reDumpEmotion');
        const intensityInput = document.getElementById('reDumpIntensity');
        const dumpFormContainer = document.getElementById('reDumpFormContainer');
        const successBoxEl = document.getElementById('reDumpSuccessBox');
        const releaseQuoteEl = document.getElementById('reDumpReleaseQuote');
        const nextActionTextEl = document.getElementById('reDumpNextActionText');

        const text = input?.value.trim();

        if (!text) {
            if (errorTextEl) errorTextEl.style.display = 'block';
            return;
        }

        if (errorTextEl) errorTextEl.style.display = 'none';

        const emotion = emotionSelect?.value || 'Guilty';
        const intensity = parseInt(intensityInput?.value || '5', 10);
        const contextualResponse = generateContextualThoughtResponse(text, emotion, intensity);
        const nextAction = NEXT_ACTIONS[Math.floor(Math.random() * NEXT_ACTIONS.length)];

        state.thought_dump_history = state.thought_dump_history || [];
        state.thought_dump_history.unshift({
            id: Date.now().toString(),
            text,
            emotion,
            intensity,
            contextualResponse,
            nextAction,
            timestamp: Math.floor(Date.now() / 1000)
        });

        if (dumpFormContainer) {
            dumpFormContainer.style.transition = 'opacity 0.45s ease, transform 0.45s ease';
            dumpFormContainer.style.opacity = '0';
            dumpFormContainer.style.transform = 'translateY(-30px)';
        }

        setTimeout(() => {
            if (input) input.value = '';
            if (dumpFormContainer) {
                dumpFormContainer.style.opacity = '1';
                dumpFormContainer.style.transform = 'none';
            }
            if (successBoxEl && releaseQuoteEl) {
                releaseQuoteEl.textContent = `"${contextualResponse}"`;
                if (nextActionTextEl) nextActionTextEl.textContent = nextAction;
                successBoxEl.style.display = 'block';

                const badgeEl = document.getElementById('reMissionStatusBadge');
                if (badgeEl) badgeEl.textContent = '✓ Completed';

                setTimeout(() => { successBoxEl.style.display = 'none'; }, 8000);
            }
        }, 500);

        appendHistoryRecord('Thought Dump', 3, text.slice(0, 25) + '...');
        notifyUser('✓ Thought Unloaded', 'Your mind doesn\'t need to carry this anymore.');
        markDirty();
    });

    // View All History Link
    document.getElementById('reViewAllBtn')?.addEventListener('click', () => {
        const container = document.getElementById('reRecentScrollContainer');
        if (container) {
            container.scrollTop = container.scrollHeight;
        }
    });
}

// ═══════════════════════════════════════════════════════════
// INITIALISE (DOM SAFE ATTACHMENT)
// ═══════════════════════════════════════════════════════════

function startResetEngineApp() {
    initToolSelector();
    initBreathing();
    initQuickResetTimer();
    initSoundsAndDump();

    renderToolSelector();
    renderQuickChecklist();
    renderRecentResets();
}

window.startResetEngineApp = startResetEngineApp;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startResetEngineApp);
} else {
    startResetEngineApp();
}

})();
</script>

</div><!-- #rewireResetEngineRoot -->
