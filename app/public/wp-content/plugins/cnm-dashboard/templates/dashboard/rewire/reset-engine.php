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
include_once __DIR__ . '/_rewire-shared.php';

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

// Read-only history load: Pure GET view rendering without side effects.
// Real session logs are persisted only upon user completion via POST /tools/state.
$history = (!empty($reData['history']) && is_array($reData['history'])) ? $reData['history'] : [];
usort($history, fn($a, $b) => ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0));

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
$focusMinutes            = (int) ($reData['focus_minutes'] ?? 0);
$recoveryMinutes         = (int) ($reData['recovery_minutes'] ?? 0);
$streakCount             = (int) ($reData['streak'] ?? 0);
$totalXp                 = (int) ($reData['total_xp'] ?? 0);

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
        'done'  => $hasReset,
        'is_today' => ($i === $todayIdx)
    ];
}
?>

<div id="rewireResetEngineRoot" data-student-id="<?php echo (int) $studentId; ?>" data-audio-base="<?php echo esc_url($audioBaseUrl); ?>">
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
                    <div class="re-cal-letter"><?php echo esc_html((string) $day['label']); ?></div>
                    <div class="re-cal-bar <?php echo $day['done'] ? 're-cal-done' : ''; ?>">
                        <?php if ($day['done']): ?><span class="re-cal-check">✓</span><?php endif; ?>
                    </div>
                    <div class="re-cal-date"><?php echo esc_html((string) $day['date']); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="re-streak-meta">
                <div class="re-streak-days" id="reStreakDaysText"><?php echo (int) $streakCount; ?> days on track</div>
                <div class="re-streak-sub">Visual calendar <?php echo (int) $streakCount; ?> days on track</div>
            </div>
        </div>

        <!-- Upcoming Recommended Tools -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div class="re-panel-title">UPCOMING RECOMMENDED TOOLS</div>
            </div>
            <div class="re-rec-list" id="reRecList">
                <?php foreach (array_slice($recommendedTools, 0, 2) as $rec): ?>
                <div class="re-rec-item cnm-u-cursor-pointer" data-tool="<?php echo esc_attr((string) $rec['tool_key']); ?>">
                    <div class="re-rec-icon <?php echo esc_attr((string) $rec['icon_cls']); ?>"><?php echo esc_html((string) $rec['icon']); ?></div>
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
        <div class="re-workspace-panel cnm-min-h-panel cnm-u-flex cnm-u-flex-col cnm-u-justify-between">
            <div class="re-ws-header">
                <h3 class="re-ws-title" id="reWsTitle">BREATH. RESET. REALIGN.</h3>
                <div class="re-ws-sub" id="reWsSub">Follow the breathing cycle.</div>
            </div>

            <!-- Workspace Content Containers -->
            <div id="reWsContainer" class="cnm-flex-1">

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
                        <button class="re-breath-btn cnm-bg-gold-soft cnm-u-color-primary cnm-border-none cnm-shadow-md" id="reBreathStartBtn">▶ START BREATHING</button>
                        <button class="re-breath-btn cnm-u-hidden" id="reBreathPauseBtn">|| Pause</button>
                        <button class="re-breath-btn-sub" id="reBreathSkipBtn">⏭ Skip</button>
                    </div>

                    <!-- Activity Status Block (Beneath breathing animation) -->
                    <div class="re-recovery-indicators cnm-u-grid cnm-grid-3 cnm-gap-2 cnm-u-mb-4 cnm-p-3 cnm-bg-subtle cnm-border cnm-radius-md cnm-u-text-center">
                        <div>
                            <div class="cnm-u-text-10 cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Selected Exercise</div>
                            <div id="reActExercise" class="cnm-fs-sm cnm-fw-extrabold cnm-u-text-gold cnm-mt-1">Box Breathing</div>
                        </div>
                        <div>
                            <div class="cnm-u-text-10 cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Phase &amp; Timer</div>
                            <div id="reActPhaseTimer" class="cnm-fs-sm cnm-fw-extrabold cnm-u-color-emerald cnm-mt-1">Ready (4s)</div>
                        </div>
                        <div>
                            <div class="cnm-u-text-10 cnm-u-color-muted cnm-u-font-bold cnm-uppercase">Session Status</div>
                            <div id="reActStatus" class="cnm-fs-sm cnm-fw-extrabold cnm-text-purple cnm-mt-1">Ready</div>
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
                    <div class="re-sounds-grid cnm-u-grid cnm-grid-2 cnm-gap-2 cnm-u-mb-4">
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
                    <div id="reSceneViewport" class="re-scene-viewport scene-clouds cnm-u-mb-4 cnm-p-5 cnm-radius-lg cnm-u-text-center cnm-min-h-input cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-transition">
                        <div id="reSceneIcon" class="cnm-fs-4xl cnm-u-mb-1">🐦</div>
                        <div id="reSceneTitle" class="cnm-fs-md cnm-fw-extrabold cnm-text-white">Morning Birds Scene</div>
                        <div id="reSceneSub" class="cnm-fs-sm cnm-u-color-secondary cnm-italic cnm-u-font-semi cnm-leading-normal">
                            "The world isn't rushing. You don't need to rush either."
                        </div>
                    </div>

                    <!-- Scene Expanded Usage Details -->
                    <div id="reSceneDetailsBlock" class="cnm-u-grid cnm-grid-3 cnm-gap-2 cnm-u-mb-4 cnm-p-3 cnm-bg-subtle cnm-border cnm-radius-md cnm-u-text-center">
                        <div>
                            <div class="cnm-fs-2xs cnm-u-color-muted cnm-fw-extrabold cnm-uppercase">Rec. Duration</div>
                            <div id="reSceneDuration" class="cnm-fs-xs cnm-u-font-bold cnm-u-text-gold cnm-mt-1">10–15 mins</div>
                        </div>
                        <div>
                            <div class="cnm-fs-2xs cnm-u-color-muted cnm-fw-extrabold cnm-uppercase">Best Time</div>
                            <div id="reSceneBestTime" class="cnm-fs-xs cnm-u-font-bold cnm-text-purple cnm-mt-1">Between Blocks</div>
                        </div>
                        <div>
                            <div class="cnm-fs-2xs cnm-u-color-muted cnm-fw-extrabold cnm-uppercase">Ideal Situation</div>
                            <div id="reSceneSituation" class="cnm-fs-xs cnm-u-font-bold cnm-u-color-emerald cnm-mt-1">Mental Fatigue</div>
                        </div>
                    </div>

                    <div class="re-sound-controls cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-u-flex-wrap cnm-bg-inset cnm-p-3 cnm-radius-lg cnm-border">
                        <div class="cnm-u-flex cnm-gap-2">
                            <button class="re-action-btn" id="reSoundPlayBtn">▶ Play Scene</button>
                            <button class="re-action-btn-ghost" id="reSoundStopBtn">⏹ Stop</button>
                        </div>
                        <div class="re-vol-wrap">
                            <span>🔊</span>
                            <input type="range" min="0" max="100" value="<?php echo (int) $soundVolume; ?>" id="reSoundVolSlider"/>
                            <span id="reSoundVolVal" class="cnm-font-mono cnm-u-font-bold cnm-text-white cnm-min-w-touch cnm-u-text-right"><?php echo (int) $soundVolume; ?>%</span>
                        </div>
                    </div>
                </div>

                <!-- 3. Thought Dump Workspace (With Compact Next Action Block) -->
                <div class="re-ws-content <?php echo $selectedTool === 'dump' ? '' : 're-hidden'; ?>" id="reWsDump">
                    <div class="re-dump-form" id="reDumpFormContainer">
                        <textarea id="reDumpInput" class="re-form-input cnm-resize-y cnm-u-mb-1 cnm-transition" placeholder="What's filling your mind right now? Write it all out..." rows="4"></textarea>
                        <!-- Inline Validation Message -->
                        <div id="reDumpErrorText" class="cnm-u-hidden cnm-text-error cnm-fs-xs cnm-u-font-bold cnm-mb-2">
                            Please write what's on your mind before releasing it.
                        </div>
                        <div class="re-dump-meta cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-u-flex-wrap cnm-u-mt-2">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="re-form-lbl cnm-u-m-0">Emotion:</span>
                                <select id="reDumpEmotion" class="re-form-input cnm-w-auto cnm-pad-btn-lg">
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
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="re-form-lbl cnm-u-m-0">Intensity:</span>
                                <input type="range" min="1" max="10" value="5" id="reDumpIntensity" class="cnm-w-sm" />
                            </div>
                            <button class="re-action-btn" id="reDumpSubmitBtn">Release Thought</button>
                        </div>
                    </div>

                    <!-- Contextual AI Recovery Coaching Box with Compact Next Action Block -->
                    <div id="reDumpSuccessBox" class="cnm-u-hidden cnm-u-mt-6 cnm-text-left cnm-p-5 cnm-bg-success-soft cnm-border-success cnm-radius-lg cnm-transition">
                        <div class="cnm-fs-xs cnm-fw-extrabold cnm-tracking-widest cnm-u-color-emerald cnm-uppercase cnm-u-mb-2 cnm-u-flex cnm-u-items-center cnm-gap-2">
                            <span>🧠</span> AI RECOVERY COACHING GUIDANCE
                        </div>
                        <div id="reDumpReleaseQuote" class="cnm-fs-md cnm-u-font-semi cnm-text-bright cnm-leading-relaxed cnm-mb-3">
                            Write what is on your mind and click Release Thought to receive your contextual recovery plan.
                        </div>
                        <!-- Compact Next Action Block -->
                        <div id="reDumpNextActionBox" class="cnm-pad-card-sm cnm-bg-inset cnm-border-success cnm-radius-md cnm-fs-sm cnm-u-color-secondary cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                            <span class="cnm-fs-base cnm-u-text-gold">🎯</span>
                            <div>
                                <span class="cnm-fw-extrabold cnm-text-white">NEXT ACTION:</span>
                                <span id="reDumpNextActionText">Open your notebook, set a 25-minute timer, and write out 3 key problem steps right now.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Positive Reminder Workspace (Visually Differentiated Sections & Sleek Headline Quote) -->
                <div class="re-ws-content <?php echo $selectedTool === 'reminder' ? '' : 're-hidden'; ?>" id="reWsReminder">
                    <div class="re-reminder-box cnm-transition-opacity">
                        <!-- Reduced Quote Dominance: Headline Style -->
                        <div class="re-reminder-quote cnm-fs-base cnm-u-font-bold cnm-text-white cnm-leading-normal cnm-italic cnm-u-text-center cnm-pad-card-sm cnm-bg-purple-soft cnm-border-purple cnm-radius-md cnm-mb-3" id="reReminderQuoteText">
                            "<?php echo esc_html($currentPositiveMessage); ?>"
                        </div>

                        <!-- Distinct Visual Identities for Information Cards -->
                        <div class="re-reminder-expanded-grid cnm-u-flex cnm-u-flex-col cnm-gap-2">
                            <!-- Why This Matters (Blue Accent) -->
                            <div class="re-info-card re-card--blue cnm-pad-card-sm cnm-bg-info-tint cnm-border-info cnm-border-l-info cnm-radius-md cnm-transition">
                                <div class="cnm-u-text-10 cnm-fw-extrabold cnm-u-text-info cnm-tracking-wider cnm-uppercase cnm-u-mb-1">💡 Why This Matters</div>
                                <div class="cnm-fs-sm cnm-u-color-secondary cnm-leading-normal">Consistency trains your neural pathways for exam recall faster than intense bursts. Small, daily promises reduce cognitive fatigue and build real resilience.</div>
                            </div>
                            <!-- Today's Challenge (Gold Accent) -->
                            <div class="re-info-card re-card--gold cnm-pad-card-sm cnm-bg-gold-tint cnm-border cnm-border-l-gold cnm-radius-md cnm-transition">
                                <div class="cnm-u-text-10 cnm-fw-extrabold cnm-u-text-gold cnm-tracking-wider cnm-uppercase cnm-u-mb-1">🎯 Today's Challenge</div>
                                <div class="cnm-fs-sm cnm-u-color-secondary cnm-leading-normal">Complete 1 uninterrupted 25-minute study block without checking your phone or switching tabs.</div>
                            </div>
                            <!-- Reflection Question (Purple Accent) -->
                            <div class="re-info-card re-card--purple cnm-pad-card-sm cnm-bg-purple-soft cnm-border-purple cnm-border-l-purple cnm-radius-md cnm-transition">
                                <div class="cnm-u-text-10 cnm-fw-extrabold cnm-text-purple cnm-tracking-wider cnm-uppercase cnm-u-mb-1">🤔 Reflection Question</div>
                                <div class="cnm-fs-sm cnm-u-color-secondary cnm-leading-normal">What is one small action you can execute right now that your future self will thank you for on exam day?</div>
                            </div>
                        </div>
                    </div>
                </div>

            </div><!-- /reWsContainer -->

            <!-- 5. Compact Premium Insight Section: Today's Recovery Mission -->
            <div id="reRecoveryMissionBlock" class="cnm-u-mt-4 cnm-pad-card-sm cnm-bg-inset cnm-border cnm-radius-md cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
                <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
                    <span class="cnm-fs-lg cnm-u-text-gold">🛡️</span>
                    <div>
                        <div class="cnm-u-text-10 cnm-fw-extrabold cnm-u-color-muted cnm-tracking-wider cnm-uppercase">TODAY'S RECOVERY MISSION</div>
                        <div class="cnm-fs-sm cnm-u-font-bold cnm-text-bright cnm-mt-1">Complete 1 reset session &amp; maintain focus clarity</div>
                    </div>
                </div>
                <div id="reMissionStatusBadge" class="cnm-u-text-10 cnm-fw-extrabold cnm-pad-chip cnm-radius-xl cnm-bg-success-soft cnm-u-color-emerald cnm-border-success cnm-nowrap">
                    <?php echo $todayResetCompleted ? '✓ Completed' : '⚡ In Progress'; ?>
                </div>
            </div>

            <!-- Reset Theme Footer Banner -->
            <div class="re-quote-box cnm-u-mt-3">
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

</div><!-- #rewireResetEngineRoot -->
<?php
$legacyResetEngineBoot = [
    'state' => [
        'entry_uuid'                 => $reData['entry_uuid'] ?? null,
        'last_session_date'          => $todayStr ?? '',
        'selected_tool'              => $selectedTool ?? '',
        'sound_preset'               => $soundPreset ?? '',
        'sound_volume'               => $soundVolume ?? 50,
        'thought_dump_history'       => $thoughtDumps ?? [],
        'positive_reminder_quote'    => $currentPositiveMessage ?? '',
        'nature_sound_sessions'      => $natureSoundSessions ?? 0,
        'quick_reset_sessions'       => $quickResetSessions ?? 0,
        'history'                    => $history ?? [],
        'checklist'                  => $checklist ?? [],
        'breathing_cycles'           => $breathingCycles ?? 0,
        'breathing_completed'        => $breathingCompleted ?? false,
        'last_breathing_time'        => $lastBreathingTime ?? null,
        'total_breathing_sessions'   => $totalBreathingSessions ?? 0,
        'today_reset_completed'      => $todayResetCompleted ?? false,
        'focus_minutes'              => $focusMinutes ?? 0,
        'recovery_minutes'           => $recoveryMinutes ?? 0,
        'last_positive_message_date' => $lastQuoteDate ?? '',
        'last_quote_idx'             => $quoteIdx ?? 0,
        'streak'                     => $streakCount ?? 0,
        'total_xp'                   => $totalXp ?? 0,
    ],
];
?>
<script id="cnmLegacyResetEngineBoot" type="application/json"><?php echo wp_json_encode($legacyResetEngineBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
