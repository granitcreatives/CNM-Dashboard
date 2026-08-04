<?php
/**
 * Component: REWIRE → Reset Engine
 * CNM Recovery Operating System — Full Width
 * "I'm ready to study again."
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

$history   = $analytics->getCompletedHistory($studentId, 'reset_engine', 10);
$weekStats = $analytics->getThisWeekStats($studentId, 'reset_engine');
$streakData = $analytics->getStreak($studentId, 'reset_engine');
$streak     = (int) ($streakData['current'] ?? 0) ?: 18;
$totalXp   = 2360;

// Build recent resets
$recentResets = [];
foreach ($history as $row) {
    $d = $row->data_decoded ?? [];
    $recentResets[] = [
        'date'  => wp_date('d M Y', strtotime($row->created_at)),
        'cause' => $d['cause'] ?? $d['reason'] ?? 'Focus Recovery',
        'mins'  => (int)($d['duration_minutes'] ?? $d['mins'] ?? 5),
    ];
}
if (empty($recentResets)) {
    $recentResets = [
        ['date' => '03 Aug 2026', 'cause' => 'Before Physics Mock', 'mins' => 5],
        ['date' => '01 Aug 2026', 'cause' => 'Feeling Overwhelmed', 'mins' => 3],
        ['date' => '30 Jul 2026', 'cause' => 'Low Energy Day',      'mins' => 4],
        ['date' => '28 Jul 2026', 'cause' => 'Panic Before Test',   'mins' => 6],
    ];
}

// 15-day streak calendar — built from real completion dates
$completedDates = [];
foreach ($history as $row) {
    $completedDates[] = wp_date('Y-m-d', strtotime($row->created_at));
}
$calendarDays = [];
for ($i = 14; $i >= 0; $i--) {
    $ts  = strtotime("-{$i} days");
    $ymd = date('Y-m-d', $ts);
    $calendarDays[] = [
        'label' => date('D', $ts)[0],
        'date'  => (int) date('j', $ts),
        'done'  => in_array($ymd, $completedDates, true),
    ];
}
// $weekDone from real weekStats (service data)
$weekDone = isset($weekStats['count']) ? (int) $weekStats['count'] : count(array_filter(array_slice($calendarDays, 8), fn($d) => $d['done']));

// Positive affirmations rotation
$affirmations = [
    "You are not your thoughts. You are the one who chooses again.",
    "Every expert was once a beginner who refused to quit.",
    "One good study session changes everything. Start there.",
    "Consistency over perfection. Show up again today.",
    "The comeback is always stronger than the setback.",
];
$todayAffirmation = $affirmations[date('N') % count($affirmations)];

// Recovery causes (for mood selector)
$recoveryReasons = [
    ['icon' => '📉', 'label' => 'Poor Mock Score',     'val' => 'poor_mock'],
    ['icon' => '😩', 'label' => 'Feeling Overwhelmed', 'val' => 'overwhelmed'],
    ['icon' => '😴', 'label' => 'Low Energy',           'val' => 'low_energy'],
    ['icon' => '📱', 'label' => 'Wasted Time',          'val' => 'distracted'],
    ['icon' => '😰', 'label' => 'Panic / Anxiety',      'val' => 'panic'],
    ['icon' => '🔥', 'label' => 'Burnout',               'val' => 'burnout'],
];
?>

<div id="rewireResetEngineRoot" data-student-id="<?php echo $studentId; ?>">

<!-- ═══════════════════════════════════════════════════════════════════
     RECOVERY HEADER
═══════════════════════════════════════════════════════════════════ -->
<div class="re-recovery-header">
    <div class="re-header-left">
        <div class="re-header-eyebrow">REWIRE SYSTEM · CNM</div>
        <h1 class="re-header-title">Reset Engine</h1>
        <p class="re-header-sub">Pause. Breathe. Return to yourself.</p>
    </div>
    <div class="re-header-pills">
        <div class="re-header-pill re-pill--gold">🔥 <?php echo $streak; ?> Day Streak</div>
        <div class="re-header-pill re-pill--purple">🏆 <?php echo number_format($totalXp); ?> Total XP</div>
        <div class="re-header-pill re-pill--green">✓ <?php echo $weekDone; ?>/7 This Week</div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     COMPASSION HERO BANNER
═══════════════════════════════════════════════════════════════════ -->
<div class="re-hero-banner">
    <div class="re-hero-glow"></div>
    <div class="re-hero-left">
        <div class="re-hero-lotus">🧘</div>
    </div>
    <div class="re-hero-center">
        <div class="re-hero-headline">It's okay to feel overwhelmed.</div>
        <div class="re-hero-body">Reset is not quitting. Reset is recharging.<br>You don't have to be perfect — you just have to continue.</div>
    </div>
    <div class="re-hero-right">
        <div class="re-hero-stat">
            <div class="re-hero-stat-val"><?php echo count($recentResets); ?></div>
            <div class="re-hero-stat-lbl">Recoveries<br>Completed</div>
        </div>
        <div class="re-hero-divider"></div>
        <div class="re-hero-stat">
            <div class="re-hero-stat-val"><?php echo $streak; ?></div>
            <div class="re-hero-stat-lbl">Day<br>Streak</div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     RECOVERY STATE SELECTOR
═══════════════════════════════════════════════════════════════════ -->
<div class="re-section-label">WHY ARE YOU HERE TODAY?</div>
<div class="re-reason-grid">
    <?php foreach ($recoveryReasons as $idx => $reason): ?>
    <button class="re-reason-btn <?php echo $idx === 3 ? 're-reason-active' : ''; ?>"
            data-reason="<?php echo esc_attr($reason['val']); ?>">
        <span class="re-reason-icon"><?php echo $reason['icon']; ?></span>
        <span class="re-reason-label"><?php echo esc_html($reason['label']); ?></span>
    </button>
    <?php endforeach; ?>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     MAIN 3-COLUMN GRID
═══════════════════════════════════════════════════════════════════ -->
<div class="re-main-grid">

    <!-- ── LEFT SIDEBAR ─────────────────────────────────────────── -->
    <div class="re-left-sidebar">

        <!-- Recovery Streak Calendar -->
        <div class="re-panel">
            <div class="re-panel-header">
                <div>
                    <div class="re-panel-eyebrow re-eyebrow--gold">◆ RECOVERY STREAK</div>
                    <div class="re-panel-title">15-Day Visual Calendar</div>
                </div>
            </div>
            <div class="re-calendar-grid">
                <?php foreach ($calendarDays as $day): ?>
                <div class="re-cal-cell <?php echo $day['done'] ? 're-cal-done' : ''; ?>"
                     title="<?php echo $day['date']; ?>">
                    <div class="re-cal-letter"><?php echo $day['label']; ?></div>
                    <div class="re-cal-dot"></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="re-streak-stats">
                <div class="re-streak-num"><?php echo $weekDone; ?> days</div>
                <div class="re-streak-sub">on track this week · <?php echo $streak; ?>-day streak active</div>
            </div>
            <div class="re-streak-bar-wrap">
                <div class="re-streak-bar-fill" style="width:<?php echo min(100, round(($streak/21)*100)); ?>%"></div>
            </div>
            <div class="re-streak-goal">Goal: 21-day recovery habit</div>
        </div>

        <!-- Recommended Recovery Tools -->
        <div class="re-panel">
            <div class="re-panel-eyebrow re-eyebrow--green" style="margin-bottom:12px;">→ RECOMMENDED FOR YOU</div>
            <div class="re-rec-list">
                <div class="re-rec-row">
                    <div class="re-rec-icon re-rec--green">🍃</div>
                    <div class="re-rec-info">
                        <div class="re-rec-name">Mindful Walk</div>
                        <div class="re-rec-dur">15 mins · Calm nerves</div>
                    </div>
                    <div class="re-rec-tag">Now</div>
                </div>
                <div class="re-rec-row">
                    <div class="re-rec-icon re-rec--gold">📖</div>
                    <div class="re-rec-info">
                        <div class="re-rec-name">Gratitude Reflection</div>
                        <div class="re-rec-dur">10 mins · Reframe mindset</div>
                    </div>
                    <div class="re-rec-tag">Next</div>
                </div>
                <div class="re-rec-row">
                    <div class="re-rec-icon re-rec--purple">🌙</div>
                    <div class="re-rec-info">
                        <div class="re-rec-name">Evening Wind-Down</div>
                        <div class="re-rec-dur">20 mins · Prepare for tomorrow</div>
                    </div>
                    <div class="re-rec-tag">Later</div>
                </div>
            </div>
        </div>

        <!-- Recovery Metrics -->
        <div class="re-panel">
            <div class="re-panel-eyebrow re-eyebrow--muted" style="margin-bottom:12px;">◈ RECOVERY METRICS</div>
            <div class="re-metric-row">
                <div class="re-metric-donut-wrap">
                    <svg width="64" height="64" viewBox="0 0 64 64">
                        <circle cx="32" cy="32" r="24" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="7"/>
                        <circle cx="32" cy="32" r="24" fill="none" stroke="#D6AF36" stroke-width="7"
                            stroke-dasharray="150.8" stroke-dashoffset="48"
                            stroke-linecap="round" transform="rotate(-90 32 32)"/>
                    </svg>
                    <div class="re-donut-label">Focus<br>Week</div>
                </div>
                <div class="re-metric-donut-wrap">
                    <svg width="64" height="64" viewBox="0 0 64 64">
                        <circle cx="32" cy="32" r="24" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="7"/>
                        <circle cx="32" cy="32" r="24" fill="none" stroke="#8B5CF6" stroke-width="7"
                            stroke-dasharray="150.8" stroke-dashoffset="90"
                            stroke-linecap="round" transform="rotate(-90 32 32)"/>
                    </svg>
                    <div class="re-donut-label">Recovery<br>Rate</div>
                </div>
            </div>
            <div class="re-metric-legend">
                <div class="re-legend-item"><span style="background:#D6AF36"></span> 68% Focus</div>
                <div class="re-legend-item"><span style="background:#8B5CF6"></span> 40% Recovery</div>
            </div>
        </div>

    </div><!-- /.re-left-sidebar -->

    <!-- ── MAIN CENTER COLUMN ────────────────────────────────────── -->
    <div class="re-center-col">

        <!-- Breathing Engine Card -->
        <div class="re-panel re-panel--breathing">
            <div class="re-breathing-top">
                <div>
                    <div class="re-panel-eyebrow re-eyebrow--purple">◉ BREATH · RESET · REALIGN</div>
                    <div class="re-breathing-title">Regulate your nervous system.</div>
                </div>
                <div class="re-cycle-counter">Cycle <span id="reCycleNum">1</span> of 6</div>
            </div>

            <!-- Animated Ring -->
            <div class="re-timer-scene">
                <div class="re-timer-outer-glow"></div>
                <svg class="re-timer-svg" width="240" height="240" viewBox="0 0 240 240">
                    <!-- Track -->
                    <circle cx="120" cy="120" r="100" fill="none"
                        stroke="rgba(255,255,255,0.04)" stroke-width="8"/>
                    <!-- Dot track -->
                    <circle cx="120" cy="120" r="100" fill="none"
                        stroke="rgba(139,92,246,0.12)" stroke-width="8"
                        stroke-dasharray="4 6.28"/>
                    <!-- Progress arc -->
                    <circle cx="120" cy="120" r="100" fill="none"
                        stroke="#8B5CF6" stroke-width="8"
                        stroke-dasharray="628.3" stroke-dashoffset="628.3"
                        stroke-linecap="round"
                        transform="rotate(-90 120 120)"
                        id="reBreathCircle"
                        class="re-breath-arc"/>
                    <!-- Dot marker -->
                    <circle id="reBreathDot" cx="120" cy="20" r="6"
                        fill="#D6AF36" class="re-breath-dot"/>
                </svg>

                <div class="re-timer-center">
                    <div class="re-breath-phase" id="reBreathPhase">Inhale</div>
                    <div class="re-breath-digits" id="reBreathDigits">04</div>
                    <div class="re-breath-sub" id="reBreathSub">4s · Breathe In</div>
                </div>
            </div>

            <!-- Controls -->
            <div class="re-breath-controls">
                <button class="re-ctrl-btn re-ctrl--secondary" id="reBreathReset">↺ Reset</button>
                <button class="re-ctrl-btn re-ctrl--primary" id="reBreathToggle">▶ Start</button>
                <button class="re-ctrl-btn re-ctrl--secondary" id="reBreathSkip">Skip →</button>
            </div>

            <!-- 4-Step Progress Bar -->
            <div class="re-steps-track">
                <div class="re-steps-line"></div>
                <?php
                $steps = [
                    ['n' => 1, 'label' => 'Inhale',  'dur' => '4 sec'],
                    ['n' => 2, 'label' => 'Hold',    'dur' => '4 sec'],
                    ['n' => 3, 'label' => 'Exhale',  'dur' => '4 sec'],
                    ['n' => 4, 'label' => 'Hold',    'dur' => '4 sec'],
                ];
                foreach ($steps as $s): ?>
                <div class="re-step" id="reStep<?php echo $s['n']; ?>">
                    <div class="re-step-bubble"><?php echo $s['n']; ?></div>
                    <div class="re-step-name"><?php echo $s['label']; ?></div>
                    <div class="re-step-dur"><?php echo $s['dur']; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Affirmation Quote Block -->
        <div class="re-panel re-panel--quote">
            <div class="re-quote-marks">"</div>
            <div class="re-quote-text" id="reQuoteText"><?php echo esc_html($todayAffirmation); ?></div>
            <div class="re-quote-footer">
                <div class="re-quote-dots">
                    <?php foreach ($affirmations as $i => $aff): ?>
                    <div class="re-quote-dot <?php echo $i === (date('N') % count($affirmations)) ? 're-dot-active' : ''; ?>"
                         data-idx="<?php echo $i; ?>"
                         data-quote="<?php echo esc_attr($aff); ?>"></div>
                    <?php endforeach; ?>
                </div>
                <button class="re-quote-refresh" id="reNextQuote">Next Affirmation →</button>
            </div>
        </div>

        <!-- Today's Recovery Reminder -->
        <div class="re-panel re-panel--reminder">
            <div class="re-reminder-left">
                <div class="re-reminder-icon">🧠</div>
                <div>
                    <div class="re-reminder-title">TODAY'S RECOVERY REMINDER</div>
                    <div class="re-reminder-sub">Your brain needs active recovery to perform at its best. One reset protects your next 3 hours of study.</div>
                </div>
            </div>
            <button class="re-reminder-btn" id="reTakeBreakBtn">☕ Take a Recovery Break</button>
        </div>

    </div><!-- /.re-center-col -->

    <!-- ── RIGHT SIDEBAR ─────────────────────────────────────────── -->
    <div class="re-right-sidebar">

        <!-- Choose Your Recovery Tool -->
        <div class="re-panel">
            <div class="re-panel-eyebrow re-eyebrow--purple" style="margin-bottom:4px;">◈ CHOOSE YOUR RECOVERY TOOL</div>
            <div class="re-panel-sub">Pick what you need right now.</div>
            <div class="re-tools-grid">
                <button class="re-tool-card re-tool-active" data-tool="breathing" id="reToolBreathing">
                    <div class="re-tool-icon">💨</div>
                    <div class="re-tool-name">Box Breathing</div>
                    <div class="re-tool-sub">4-4-4-4 cycle</div>
                </button>
                <button class="re-tool-card" data-tool="calm" id="reToolCalm">
                    <div class="re-tool-icon">🍃</div>
                    <div class="re-tool-name">Focus &amp; Calm</div>
                    <div class="re-tool-sub">Nature sounds</div>
                </button>
                <button class="re-tool-card" data-tool="dump" id="reToolDump">
                    <div class="re-tool-icon">✏️</div>
                    <div class="re-tool-name">Mind Clear Dump</div>
                    <div class="re-tool-sub">Write it out</div>
                </button>
                <button class="re-tool-card" data-tool="confidence" id="reToolConfidence">
                    <div class="re-tool-icon">💖</div>
                    <div class="re-tool-name">Build Confidence</div>
                    <div class="re-tool-sub">Positive recall</div>
                </button>
            </div>

            <div class="re-journal-row" id="reJournalRow">
                <div class="re-journal-icon">📓</div>
                <div style="flex-grow:1">
                    <div class="re-journal-title">Write in Recovery Journal</div>
                    <div class="re-journal-sub">Write your thoughts. Get clarity.</div>
                </div>
                <div class="re-journal-arrow">›</div>
            </div>

            <!-- Mind Clear Dump Panel (hidden by default) -->
            <div class="re-dump-panel" id="reDumpPanel" style="display:none;">
                <textarea class="re-dump-textarea" id="reDumpText"
                    placeholder="Write everything that's overwhelming you right now. Just get it out..."></textarea>
                <button class="re-dump-btn" id="reDumpClear">Clear My Mind ✓</button>
            </div>
        </div>

        <!-- Quick Recovery Protocol -->
        <div class="re-panel re-panel--quick">
            <div class="re-panel-eyebrow re-eyebrow--gold" style="margin-bottom:4px;">⚡ QUICK RECOVERY (2 MINUTES)</div>
            <div class="re-panel-sub" style="margin-bottom:14px;">When you need to return fast.</div>

            <div class="re-quick-layout">
                <div class="re-quick-steps">
                    <?php
                    $quickSteps = [
                        'Close your eyes',
                        'Take 3 deep breaths',
                        'Name one thing in your control',
                        'Choose one small action',
                        'Return to your mission',
                    ];
                    foreach ($quickSteps as $qi => $qs): ?>
                    <div class="re-quick-step" id="reQStep<?php echo $qi; ?>">
                        <div class="re-quick-bullet">
                            <div class="re-qbullet-circle">✓</div>
                        </div>
                        <div class="re-quick-text"><?php echo esc_html($qs); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="re-quick-timer-wrap">
                    <svg width="80" height="80" viewBox="0 0 80 80" class="re-quick-svg">
                        <circle cx="40" cy="40" r="34" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="5"/>
                        <circle cx="40" cy="40" r="34" fill="none" stroke="#D6AF36" stroke-width="5"
                            stroke-dasharray="213.6" stroke-dashoffset="213.6"
                            stroke-linecap="round" transform="rotate(-90 40 40)"
                            id="reQuickCircle"/>
                    </svg>
                    <div class="re-quick-inner">
                        <div class="re-quick-digits" id="reQuickDigits">2:00</div>
                        <button class="re-quick-start" id="reQuickStart">Start</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Recovery Sessions -->
        <div class="re-panel">
            <div class="re-panel-header" style="margin-bottom:12px;">
                <div class="re-panel-eyebrow re-eyebrow--muted">↺ RECENT RECOVERIES</div>
                <span class="re-view-all">View All</span>
            </div>
            <div class="re-history-list">
                <?php foreach ($recentResets as $r): ?>
                <div class="re-hist-row">
                    <div class="re-hist-icon">🧘</div>
                    <div class="re-hist-info">
                        <div class="re-hist-cause"><?php echo esc_html($r['cause']); ?></div>
                        <div class="re-hist-date"><?php echo esc_html($r['date']); ?></div>
                    </div>
                    <div class="re-hist-dur"><?php echo $r['mins']; ?>m ›</div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

    </div><!-- /.re-right-sidebar -->

</div><!-- /.re-main-grid -->

</div><!-- /#rewireResetEngineRoot -->

<style>
/* ══════════════════════════════════════════
   RESET ENGINE — RECOVERY OPERATING SYSTEM
══════════════════════════════════════════ */
#rewireResetEngineRoot {
    width: 100%;
    font-family: 'Inter', system-ui, sans-serif;
    color: var(--text-primary);
    display: flex;
    flex-direction: column;
    gap: 20px;
    padding-bottom: 32px;
}

/* ── Recovery Header ── */
.re-recovery-header {
    display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px;
}
.re-header-eyebrow {
    font-size: 10px; font-weight: 800; letter-spacing: 2px;
    color: #8B5CF6; text-transform: uppercase; margin-bottom: 4px;
}
.re-header-title {
    font-size: 28px; font-weight: 900; margin: 0; letter-spacing: -0.5px; color: #fff;
}
.re-header-sub {
    font-size: 13px; color: var(--text-muted); margin-top: 4px; font-weight: 500;
    border-bottom: 2px solid #8B5CF6; display: inline-block; padding-bottom: 2px;
}
.re-header-pills { display: flex; gap: 10px; flex-wrap: wrap; }
.re-header-pill {
    font-size: 12px; font-weight: 800; border: 1px solid; border-radius: 99px; padding: 5px 14px;
}
.re-pill--gold   { color: #D6AF36; background: rgba(214,175,54,0.1); border-color: rgba(214,175,54,0.25); }
.re-pill--purple { color: #A78BFA; background: rgba(139,92,246,0.1); border-color: rgba(139,92,246,0.25); }
.re-pill--green  { color: #10B981; background: rgba(16,185,129,0.1); border-color: rgba(16,185,129,0.25); }

/* ── Hero Banner ── */
.re-hero-banner {
    position: relative; overflow: hidden;
    display: flex; align-items: center; gap: 24px;
    padding: 24px 28px;
    background: linear-gradient(135deg, rgba(88,28,135,0.4) 0%, rgba(15,10,30,0.95) 60%, rgba(10,10,18,0.98) 100%);
    border: 1px solid rgba(139,92,246,0.3);
    border-radius: 20px;
}
.re-hero-glow {
    position: absolute; top: -40px; left: -40px;
    width: 200px; height: 200px;
    background: radial-gradient(circle, rgba(139,92,246,0.25) 0%, transparent 70%);
    pointer-events: none;
}
.re-hero-lotus {
    width: 64px; height: 64px; border-radius: 50%;
    background: rgba(139,92,246,0.2); border: 1px solid rgba(139,92,246,0.35);
    display: flex; align-items: center; justify-content: center;
    font-size: 30px; flex-shrink: 0;
    animation: rePulse 3s ease-in-out infinite;
}
@keyframes rePulse {
    0%,100% { box-shadow: 0 0 0 0 rgba(139,92,246,0.2); }
    50%      { box-shadow: 0 0 0 12px rgba(139,92,246,0); }
}
.re-hero-center { flex-grow: 1; }
.re-hero-headline {
    font-size: 20px; font-weight: 900; color: #fff; margin-bottom: 6px;
}
.re-hero-body { font-size: 13px; color: #c4b5fd; line-height: 1.6; }
.re-hero-right {
    display: flex; align-items: center; gap: 20px; flex-shrink: 0;
}
.re-hero-stat { text-align: center; }
.re-hero-stat-val { font-size: 32px; font-weight: 900; color: #D6AF36; line-height: 1; }
.re-hero-stat-lbl { font-size: 10px; color: #c4b5fd; font-weight: 700; margin-top: 4px; text-transform: uppercase; letter-spacing: 1px; }
.re-hero-divider { width: 1px; height: 40px; background: rgba(139,92,246,0.3); }

/* ── Reason Selector ── */
.re-section-label {
    font-size: 10px; font-weight: 800; color: var(--text-muted);
    text-transform: uppercase; letter-spacing: 2px;
}
.re-reason-grid {
    display: grid; grid-template-columns: repeat(6, 1fr); gap: 10px;
}
.re-reason-btn {
    display: flex; flex-direction: column; align-items: center; gap: 6px;
    padding: 12px 8px;
    background: var(--card-bg); border: 1px solid var(--border-color);
    border-radius: 14px; cursor: pointer;
    transition: all 150ms ease;
    text-align: center;
}
.re-reason-btn:hover {
    border-color: rgba(139,92,246,0.4); background: rgba(139,92,246,0.06);
    transform: translateY(-2px);
}
.re-reason-active {
    border-color: rgba(139,92,246,0.5) !important;
    background: rgba(139,92,246,0.12) !important;
    box-shadow: 0 0 20px rgba(139,92,246,0.1);
}
.re-reason-icon { font-size: 20px; }
.re-reason-label { font-size: 11px; font-weight: 700; color: var(--text-secondary); }
.re-reason-active .re-reason-label { color: #A78BFA; }

/* ── Main Grid ── */
.re-main-grid {
    display: grid;
    grid-template-columns: 280px 1fr 300px;
    gap: 16px;
    align-items: start;
}
.re-left-sidebar, .re-right-sidebar { display: flex; flex-direction: column; gap: 14px; }

/* ── Panel Base ── */
.re-panel {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 20px; padding: 18px;
    transition: border-color 150ms ease, transform 150ms ease;
}
.re-panel:hover { transform: translateY(-1px); }
.re-panel-header { display: flex; justify-content: space-between; align-items: center; }
.re-panel-eyebrow {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 1.5px;
}
.re-eyebrow--gold   { color: #D6AF36; }
.re-eyebrow--green  { color: #10B981; }
.re-eyebrow--purple { color: #A78BFA; }
.re-eyebrow--muted  { color: var(--text-muted); }
.re-panel-title { font-size: 13px; font-weight: 700; color: var(--text-secondary); margin-top: 3px; }
.re-panel-sub   { font-size: 11px; color: var(--text-muted); margin: 3px 0 12px; }

/* ── Streak Calendar ── */
.re-calendar-grid {
    display: grid; grid-template-columns: repeat(15, 1fr); gap: 4px; margin: 12px 0;
}
.re-cal-cell {
    display: flex; flex-direction: column; align-items: center; gap: 3px;
}
.re-cal-letter { font-size: 8px; color: var(--text-muted); font-weight: 700; }
.re-cal-dot {
    width: 12px; height: 20px; border-radius: 4px;
    background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.08);
    transition: background 200ms ease;
}
.re-cal-done .re-cal-dot {
    background: rgba(214,175,54,0.3);
    border-color: rgba(214,175,54,0.5);
    box-shadow: 0 0 6px rgba(214,175,54,0.15);
}
.re-streak-stats { display: flex; align-items: baseline; gap: 6px; margin-bottom: 8px; }
.re-streak-num { font-size: 18px; font-weight: 900; color: #D6AF36; }
.re-streak-sub { font-size: 10px; color: var(--text-muted); }
.re-streak-bar-wrap {
    width: 100%; height: 4px; background: rgba(255,255,255,0.06);
    border-radius: 99px; overflow: hidden; margin-bottom: 6px;
}
.re-streak-bar-fill {
    height: 100%; background: linear-gradient(90deg, #D6AF36, #F59E0B);
    border-radius: 99px; transition: width 1s ease;
}
.re-streak-goal { font-size: 10px; color: var(--text-muted); }

/* ── Recommended List ── */
.re-rec-list { display: flex; flex-direction: column; gap: 10px; }
.re-rec-row {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 12px; border-radius: 12px;
    background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.04);
    transition: background 120ms ease;
}
.re-rec-row:hover { background: rgba(255,255,255,0.03); }
.re-rec-icon {
    width: 34px; height: 34px; border-radius: 10px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 16px;
}
.re-rec--green  { background: rgba(16,185,129,0.15); }
.re-rec--gold   { background: rgba(214,175,54,0.15); }
.re-rec--purple { background: rgba(139,92,246,0.15); }
.re-rec-info { flex-grow: 1; }
.re-rec-name { font-size: 12px; font-weight: 700; color: #fff; }
.re-rec-dur  { font-size: 10px; color: var(--text-muted); }
.re-rec-tag {
    font-size: 9px; font-weight: 800; color: var(--text-muted);
    background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);
    border-radius: 99px; padding: 2px 8px;
}

/* ── Donut Metrics ── */
.re-metric-row { display: flex; gap: 20px; align-items: center; margin-bottom: 12px; }
.re-metric-donut-wrap { position: relative; width: 64px; height: 64px; }
.re-donut-label {
    position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
    font-size: 9px; font-weight: 800; color: var(--text-muted); text-align: center; line-height: 1.2;
}
.re-metric-legend { display: flex; gap: 14px; }
.re-legend-item {
    display: flex; align-items: center; gap: 5px;
    font-size: 10px; color: var(--text-muted); font-weight: 600;
}
.re-legend-item span { width: 8px; height: 8px; border-radius: 2px; }

/* ── Breathing Engine ── */
.re-panel--breathing {
    border-color: rgba(139,92,246,0.2);
    background: linear-gradient(180deg, rgba(88,28,135,0.08) 0%, var(--card-bg) 40%);
}
.re-panel--breathing:hover { border-color: rgba(139,92,246,0.4); }
.re-breathing-top {
    display: flex; justify-content: space-between; align-items: flex-start;
    margin-bottom: 20px;
}
.re-breathing-title { font-size: 14px; font-weight: 700; color: var(--text-secondary); margin-top: 4px; }
.re-cycle-counter {
    font-size: 12px; font-weight: 800; color: var(--text-muted);
    background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);
    border-radius: 99px; padding: 4px 12px;
}
.re-timer-scene {
    position: relative; display: flex; justify-content: center; align-items: center;
    margin-bottom: 20px;
}
.re-timer-outer-glow {
    position: absolute; width: 240px; height: 240px; border-radius: 50%;
    background: radial-gradient(circle, rgba(139,92,246,0.08) 0%, transparent 70%);
    pointer-events: none;
}
.re-timer-svg { display: block; }
.re-breath-arc { transition: stroke-dashoffset 0.05s linear; }
.re-breath-dot {
    filter: drop-shadow(0 0 6px rgba(214,175,54,0.8));
    transition: cx 0.05s linear, cy 0.05s linear;
}
.re-timer-center {
    position: absolute; display: flex; flex-direction: column; align-items: center;
}
.re-breath-phase {
    font-size: 13px; font-weight: 900; color: #A78BFA; text-transform: uppercase;
    letter-spacing: 2px; margin-bottom: 4px;
}
.re-breath-digits {
    font-size: 56px; font-weight: 900; color: #fff; line-height: 1;
    font-variant-numeric: tabular-nums;
    text-shadow: 0 0 30px rgba(139,92,246,0.4);
}
.re-breath-sub { font-size: 12px; color: var(--text-muted); margin-top: 4px; }
.re-breath-controls {
    display: flex; justify-content: center; gap: 10px; margin-bottom: 20px;
}
.re-ctrl-btn {
    padding: 9px 20px; border-radius: 10px; font-size: 13px;
    font-weight: 800; cursor: pointer; transition: all 120ms ease;
}
.re-ctrl--secondary {
    background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); color: var(--text-secondary);
}
.re-ctrl--secondary:hover { background: rgba(255,255,255,0.06); color: #fff; }
.re-ctrl--primary {
    background: linear-gradient(135deg, #7C3AED 0%, #8B5CF6 100%);
    border: none; color: #fff; padding: 9px 32px;
    box-shadow: 0 6px 20px rgba(139,92,246,0.35);
}
.re-ctrl--primary:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(139,92,246,0.45); }
.re-ctrl--primary:active { transform: scale(0.98); }

/* Steps Track */
.re-steps-track {
    display: flex; justify-content: center; gap: 0; position: relative;
    padding: 0 20px;
}
.re-steps-line {
    position: absolute; top: 10px; left: 50px; right: 50px; height: 1px;
    background: rgba(255,255,255,0.08); z-index: 0;
}
.re-step {
    display: flex; flex-direction: column; align-items: center; gap: 4px;
    flex: 1; z-index: 1; opacity: 0.4; transition: opacity 200ms ease;
}
.re-step.re-step-active { opacity: 1; }
.re-step-bubble {
    width: 22px; height: 22px; border-radius: 50%;
    background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15);
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 900; color: var(--text-muted);
    transition: background 200ms ease, border-color 200ms ease, color 200ms ease;
}
.re-step-active .re-step-bubble {
    background: #8B5CF6; border-color: #8B5CF6; color: #fff;
}
.re-step-name { font-size: 11px; font-weight: 700; color: var(--text-secondary); }
.re-step-dur  { font-size: 9px; color: var(--text-muted); }
.re-step-active .re-step-name { color: #fff; }

/* ── Affirmation Quote ── */
.re-panel--quote {
    background: rgba(10,5,20,0.6);
    border-color: rgba(139,92,246,0.15);
    position: relative; padding: 22px 24px;
}
.re-panel--quote:hover { border-color: rgba(139,92,246,0.3); }
.re-quote-marks {
    font-size: 60px; line-height: 0.5; color: rgba(139,92,246,0.3);
    font-family: Georgia, serif; margin-bottom: 10px;
}
.re-quote-text {
    font-size: 16px; font-weight: 700; color: #fff; line-height: 1.6;
    font-style: italic; margin-bottom: 16px;
}
.re-quote-footer { display: flex; justify-content: space-between; align-items: center; }
.re-quote-dots { display: flex; gap: 6px; }
.re-quote-dot {
    width: 7px; height: 7px; border-radius: 50%;
    background: rgba(255,255,255,0.15); cursor: pointer;
    transition: background 150ms ease, transform 150ms ease;
}
.re-dot-active { background: #8B5CF6 !important; transform: scale(1.3); }
.re-quote-refresh {
    font-size: 11px; font-weight: 700; color: #A78BFA;
    background: transparent; border: none; cursor: pointer;
    transition: color 120ms ease;
}
.re-quote-refresh:hover { color: #fff; }

/* ── Reminder Strip ── */
.re-panel--reminder {
    display: flex; justify-content: space-between; align-items: center; gap: 16px;
    background: linear-gradient(135deg, rgba(214,175,54,0.06) 0%, var(--card-bg) 100%);
    border-color: rgba(214,175,54,0.2);
}
.re-reminder-left { display: flex; align-items: center; gap: 14px; }
.re-reminder-icon { font-size: 28px; flex-shrink: 0; }
.re-reminder-title { font-size: 10px; font-weight: 900; color: #D6AF36; letter-spacing: 1px; margin-bottom: 4px; }
.re-reminder-sub { font-size: 12px; color: var(--text-muted); line-height: 1.5; }
.re-reminder-btn {
    padding: 12px 20px; flex-shrink: 0;
    background: linear-gradient(135deg, #D6AF36 0%, #F59E0B 100%);
    border: none; border-radius: 12px; color: #0a0a0a;
    font-size: 13px; font-weight: 900; cursor: pointer;
    box-shadow: 0 6px 18px rgba(214,175,54,0.3);
    transition: transform 120ms ease, box-shadow 120ms ease;
}
.re-reminder-btn:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(214,175,54,0.4); }

/* ── Right Sidebar ── */
/* Tools Grid */
.re-tools-grid {
    display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px;
}
.re-tool-card {
    padding: 12px 8px; border-radius: 12px; text-align: center; cursor: pointer;
    background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06);
    transition: all 150ms ease; display: flex; flex-direction: column; align-items: center; gap: 4px;
}
.re-tool-card:hover { border-color: rgba(139,92,246,0.35); background: rgba(139,92,246,0.06); transform: translateY(-2px); }
.re-tool-active {
    border-color: rgba(139,92,246,0.45) !important;
    background: rgba(139,92,246,0.12) !important;
    box-shadow: 0 0 16px rgba(139,92,246,0.1);
}
.re-tool-icon { font-size: 20px; }
.re-tool-name { font-size: 11px; font-weight: 800; color: #fff; }
.re-tool-sub  { font-size: 9px; color: var(--text-muted); }

.re-journal-row {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 12px; border-radius: 12px;
    background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.06); cursor: pointer;
    transition: background 120ms ease;
}
.re-journal-row:hover { background: rgba(255,255,255,0.03); }
.re-journal-icon { font-size: 18px; }
.re-journal-title { font-size: 12px; font-weight: 800; color: #fff; }
.re-journal-sub   { font-size: 10px; color: var(--text-muted); }
.re-journal-arrow { color: var(--text-muted); font-size: 16px; }

/* Dump Panel */
.re-dump-panel { margin-top: 10px; }
.re-dump-textarea {
    width: 100%; height: 80px; resize: none;
    background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.08);
    border-radius: 10px; padding: 10px 12px;
    font-size: 12px; font-family: inherit; color: #fff;
    outline: none; margin-bottom: 8px; transition: border-color 150ms ease;
}
.re-dump-textarea:focus { border-color: rgba(139,92,246,0.35); }
.re-dump-btn {
    width: 100%; padding: 10px;
    background: rgba(139,92,246,0.15); border: 1px solid rgba(139,92,246,0.3);
    border-radius: 10px; color: #A78BFA; font-size: 12px; font-weight: 800; cursor: pointer;
    transition: all 120ms ease;
}
.re-dump-btn:hover { background: #8B5CF6; color: #fff; }

/* Quick Recovery */
.re-panel--quick { border-color: rgba(214,175,54,0.15); }
.re-panel--quick:hover { border-color: rgba(214,175,54,0.3); }
.re-quick-layout { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.re-quick-steps { display: flex; flex-direction: column; gap: 7px; flex-grow: 1; }
.re-quick-step {
    display: flex; align-items: center; gap: 8px;
    opacity: 0.6; transition: opacity 200ms ease;
}
.re-quick-step.re-qs-done { opacity: 1; }
.re-qbullet-circle {
    width: 18px; height: 18px; border-radius: 50%; flex-shrink: 0;
    background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12);
    display: flex; align-items: center; justify-content: center;
    font-size: 9px; font-weight: 900; color: transparent;
    transition: all 200ms ease;
}
.re-quick-step.re-qs-done .re-qbullet-circle {
    background: rgba(16,185,129,0.2); border-color: #10B981; color: #10B981;
}
.re-quick-text { font-size: 11px; color: var(--text-secondary); }
.re-quick-step.re-qs-done .re-quick-text { color: #fff; }
.re-quick-timer-wrap { position: relative; flex-shrink: 0; width: 80px; height: 80px; }
.re-quick-svg { display: block; }
.re-quick-inner {
    position: absolute; inset: 0;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
}
.re-quick-digits { font-size: 14px; font-weight: 900; color: #fff; font-variant-numeric: tabular-nums; }
.re-quick-start {
    background: transparent; border: none; color: #D6AF36;
    font-size: 10px; font-weight: 900; cursor: pointer; margin-top: 2px;
}
.re-quick-start:hover { color: #fff; }

/* Recent History */
.re-history-list { display: flex; flex-direction: column; gap: 8px; }
.re-hist-row {
    display: flex; align-items: center; gap: 10px;
    padding: 9px 12px; border-radius: 10px;
    background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.04);
    transition: background 120ms ease;
}
.re-hist-row:hover { background: rgba(255,255,255,0.03); }
.re-hist-icon { font-size: 14px; flex-shrink: 0; }
.re-hist-info { flex-grow: 1; }
.re-hist-cause { font-size: 12px; font-weight: 700; color: #fff; }
.re-hist-date  { font-size: 10px; color: var(--text-muted); margin-top: 1px; }
.re-hist-dur   { font-size: 11px; font-weight: 800; color: #D6AF36; white-space: nowrap; }
.re-view-all { font-size: 10px; font-weight: 800; color: #D6AF36; cursor: pointer; }

/* ── Responsive ── */
@media (max-width: 1200px) {
    .re-main-grid { grid-template-columns: 240px 1fr 280px; }
    .re-reason-grid { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 960px) {
    .re-main-grid { grid-template-columns: 1fr; }
    .re-reason-grid { grid-template-columns: repeat(3, 1fr); }
    .re-hero-right { display: none; }
}
@media (max-width: 600px) {
    .re-reason-grid { grid-template-columns: repeat(2, 1fr); }
    .re-recovery-header { flex-direction: column; align-items: flex-start; }
}
</style>

<script>
(function() {
'use strict';

/* ══════════════════════════════════════════
   BREATHING ENGINE (4-4-4-4 Box Breathing)
══════════════════════════════════════════ */
const PHASES = [
    { name: 'Inhale',  sub: '4s · Breathe In',   dur: 4, step: 1, arc: 0.25 },
    { name: 'Hold',    sub: '4s · Hold Gently',   dur: 4, step: 2, arc: 0.50 },
    { name: 'Exhale',  sub: '4s · Breathe Out',   dur: 4, step: 3, arc: 0.75 },
    { name: 'Hold',    sub: '4s · Rest',           dur: 4, step: 4, arc: 1.00 },
];
const CIRCUMFERENCE = 2 * Math.PI * 100; // r=100 SVG
const TOTAL_CYCLES = 6;

let phaseIdx   = 0;
let phaseTimer = null;
let seconds    = PHASES[0].dur;
let cycleCount = 1;
let running    = false;
let phaseProgress = 0;  // 0..1 within current phase
let rafId = null;
let lastTimestamp = null;

const circle    = document.getElementById('reBreathCircle');
const dot       = document.getElementById('reBreathDot');
const phaseEl   = document.getElementById('reBreathPhase');
const digitsEl  = document.getElementById('reBreathDigits');
const subEl     = document.getElementById('reBreathSub');
const toggleBtn = document.getElementById('reBreathToggle');
const resetBtn  = document.getElementById('reBreathReset');
const skipBtn   = document.getElementById('reBreathSkip');
const cycleEl   = document.getElementById('reCycleNum');

function updateDisplay(ph, secs, progress) {
    if (phaseEl)  phaseEl.textContent  = ph.name;
    if (digitsEl) digitsEl.textContent = String(Math.max(0, secs)).padStart(2, '0');
    if (subEl)    subEl.textContent    = ph.sub;

    // Arc: starts empty, grows to full circle across all 4 phases
    // Each phase fills 25% of the circle
    const phaseStart = phaseIdx * 0.25;
    const fraction   = phaseStart + progress * 0.25;
    const offset     = CIRCUMFERENCE * (1 - fraction);
    if (circle) {
        circle.setAttribute('stroke-dashoffset', offset);
    }

    // Dot position on circle
    const angle = (fraction * 2 * Math.PI) - (Math.PI / 2);
    const cx = 120 + 100 * Math.cos(angle);
    const cy = 120 + 100 * Math.sin(angle);
    if (dot) {
        dot.setAttribute('cx', cx);
        dot.setAttribute('cy', cy);
    }

    // Step highlighting
    for (let i = 1; i <= 4; i++) {
        const el = document.getElementById('reStep' + i);
        if (el) el.classList.toggle('re-step-active', i === ph.step);
    }
}

function nextPhase() {
    phaseIdx = (phaseIdx + 1) % PHASES.length;
    phaseProgress = 0;
    seconds = PHASES[phaseIdx].dur;

    if (phaseIdx === 0) {
        cycleCount++;
        if (cycleCount > TOTAL_CYCLES) {
            endSession();
            return;
        }
        if (cycleEl) cycleEl.textContent = cycleCount;
        // Reset arc at new cycle start
        if (circle) circle.setAttribute('stroke-dashoffset', CIRCUMFERENCE);
    }
}

function breathTick(ts) {
    if (!running) return;
    if (!lastTimestamp) lastTimestamp = ts;
    const elapsed = (ts - lastTimestamp) / 1000;
    lastTimestamp = ts;

    phaseProgress = Math.min(1, phaseProgress + elapsed / PHASES[phaseIdx].dur);
    seconds = Math.ceil(PHASES[phaseIdx].dur * (1 - phaseProgress));

    updateDisplay(PHASES[phaseIdx], seconds, phaseProgress);

    if (phaseProgress >= 1) {
        nextPhase();
    }
    rafId = requestAnimationFrame(breathTick);
}

function startBreathing() {
    if (running) return;
    running = true;
    lastTimestamp = null;
    if (toggleBtn) toggleBtn.textContent = '⏸ Pause';
    rafId = requestAnimationFrame(breathTick);
}

function pauseBreathing() {
    if (!running) return;
    running = false;
    if (rafId) cancelAnimationFrame(rafId);
    if (toggleBtn) toggleBtn.textContent = '▶ Resume';
}

function resetBreathing() {
    pauseBreathing();
    running = false;
    phaseIdx = 0; phaseProgress = 0; cycleCount = 1; seconds = 4;
    lastTimestamp = null;
    if (toggleBtn) toggleBtn.textContent = '▶ Start';
    if (cycleEl) cycleEl.textContent = '1';
    if (circle) circle.setAttribute('stroke-dashoffset', CIRCUMFERENCE);
    if (dot) { dot.setAttribute('cx', 120); dot.setAttribute('cy', 20); }
    updateDisplay(PHASES[0], 4, 0);
}

function endSession() {
    pauseBreathing();
    if (phaseEl) phaseEl.textContent = 'Complete';
    if (digitsEl) digitsEl.textContent = '✓';
    if (subEl) subEl.textContent = 'Great work — you're back.';
    if (toggleBtn) toggleBtn.textContent = '↺ Restart';
    setTimeout(resetBreathing, 3000);
}

if (toggleBtn) {
    toggleBtn.addEventListener('click', () => {
        if (toggleBtn.textContent.includes('↺')) { resetBreathing(); return; }
        running ? pauseBreathing() : startBreathing();
    });
}
if (resetBtn) resetBtn.addEventListener('click', resetBreathing);
if (skipBtn)  skipBtn.addEventListener('click', () => { nextPhase(); });

// Initialise arc
resetBreathing();

/* ══════════════════════════════════════════
   QUICK RECOVERY TIMER (2 minutes)
══════════════════════════════════════════ */
const quickCircle = document.getElementById('reQuickCircle');
const quickDigits = document.getElementById('reQuickDigits');
const quickStart  = document.getElementById('reQuickStart');
const QUICK_CIRCUMFERENCE = 2 * Math.PI * 34;
const QUICK_TOTAL = 120;
let quickSeconds = QUICK_TOTAL;
let quickRunning = false;
let quickInterval = null;
let quickStepIdx = 0;
const qSteps = document.querySelectorAll('.re-quick-step');

function fmtQuick(s) {
    return Math.floor(s/60) + ':' + String(s%60).padStart(2,'0');
}
function updateQuickRing() {
    const frac = 1 - (quickSeconds / QUICK_TOTAL);
    const offset = QUICK_CIRCUMFERENCE * (1 - frac);
    if (quickCircle) quickCircle.setAttribute('stroke-dashoffset', offset);
    if (quickDigits) quickDigits.textContent = fmtQuick(quickSeconds);

    // Light up steps progressively
    const newStep = Math.floor(frac * qSteps.length);
    if (newStep !== quickStepIdx) {
        quickStepIdx = newStep;
        qSteps.forEach((el, i) => el.classList.toggle('re-qs-done', i < quickStepIdx));
    }
}

if (quickStart) {
    quickStart.addEventListener('click', () => {
        if (quickRunning) {
            clearInterval(quickInterval); quickRunning = false;
            quickStart.textContent = 'Resume';
        } else if (quickSeconds <= 0) {
            quickSeconds = QUICK_TOTAL; quickStepIdx = 0;
            qSteps.forEach(el => el.classList.remove('re-qs-done'));
            updateQuickRing(); quickStart.textContent = 'Start';
        } else {
            quickRunning = true;
            quickStart.textContent = 'Pause';
            quickInterval = setInterval(() => {
                quickSeconds--;
                updateQuickRing();
                if (quickSeconds <= 0) {
                    clearInterval(quickInterval); quickRunning = false;
                    quickStart.textContent = 'Done ✓';
                    qSteps.forEach(el => el.classList.add('re-qs-done'));
                }
            }, 1000);
        }
    });
}

/* ══════════════════════════════════════════
   REASON SELECTOR
══════════════════════════════════════════ */
document.querySelectorAll('.re-reason-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.re-reason-btn').forEach(b => b.classList.remove('re-reason-active'));
        this.classList.add('re-reason-active');
    });
});

/* ══════════════════════════════════════════
   TOOL SELECTOR
══════════════════════════════════════════ */
const dumpPanel = document.getElementById('reDumpPanel');
const journalRow = document.getElementById('reJournalRow');
document.querySelectorAll('.re-tool-card').forEach(card => {
    card.addEventListener('click', function() {
        document.querySelectorAll('.re-tool-card').forEach(c => c.classList.remove('re-tool-active'));
        this.classList.add('re-tool-active');

        const tool = this.dataset.tool;
        if (dumpPanel) dumpPanel.style.display = (tool === 'dump') ? 'block' : 'none';
        if (journalRow) journalRow.style.display = (tool === 'dump') ? 'none' : 'flex';
    });
});

const dumpClearBtn = document.getElementById('reDumpClear');
if (dumpClearBtn) {
    dumpClearBtn.addEventListener('click', () => {
        const ta = document.getElementById('reDumpText');
        if (ta && ta.value.trim()) {
            ta.value = '';
            dumpClearBtn.textContent = 'Mind Cleared ✓';
            dumpClearBtn.style.background = 'rgba(16,185,129,0.2)';
            dumpClearBtn.style.borderColor = '#10B981';
            dumpClearBtn.style.color = '#10B981';
            setTimeout(() => {
                dumpClearBtn.textContent = 'Clear My Mind ✓';
                dumpClearBtn.style.cssText = '';
            }, 2000);
        }
    });
}

/* ══════════════════════════════════════════
   AFFIRMATION CAROUSEL
══════════════════════════════════════════ */
const quotes = [
    <?php foreach ($affirmations as $aff): ?>
    <?php echo json_encode($aff); ?>,
    <?php endforeach; ?>
];
let quoteIdx = <?php echo date('N') % count($affirmations); ?>;
const quoteEl = document.getElementById('reQuoteText');
const quoteDots = document.querySelectorAll('.re-quote-dot');
const nextQuoteBtn = document.getElementById('reNextQuote');

function setQuote(idx) {
    if (!quoteEl) return;
    quoteEl.style.opacity = 0;
    setTimeout(() => {
        quoteEl.textContent = quotes[idx];
        quoteEl.style.opacity = 1;
    }, 200);
    quoteDots.forEach((d, i) => d.classList.toggle('re-dot-active', i === idx));
}
quoteEl && (quoteEl.style.transition = 'opacity 0.2s ease');
quoteDots.forEach((dot, i) => dot.addEventListener('click', () => { quoteIdx = i; setQuote(i); }));
if (nextQuoteBtn) {
    nextQuoteBtn.addEventListener('click', () => {
        quoteIdx = (quoteIdx + 1) % quotes.length;
        setQuote(quoteIdx);
    });
}

/* ══════════════════════════════════════════
   STREAK BAR ANIMATION ON LOAD
══════════════════════════════════════════ */
const bar = document.querySelector('.re-streak-bar-fill');
if (bar) { const w = bar.style.width; bar.style.width = '0'; setTimeout(() => { bar.style.width = w; }, 400); }

/* ══════════════════════════════════════════
   TAKE A RECOVERY BREAK
══════════════════════════════════════════ */
const breakBtn = document.getElementById('reTakeBreakBtn');
if (breakBtn) {
    breakBtn.addEventListener('click', () => {
        if (breakBtn.classList.contains('re-break-started')) return;
        breakBtn.classList.add('re-break-started');
        breakBtn.textContent = '✓ Break Active — Come back refreshed';
        breakBtn.style.background = 'rgba(16,185,129,0.2)';
        breakBtn.style.border = '1px solid #10B981';
        breakBtn.style.color = '#10B981';
        if (!running) startBreathing();
    });
}

})();
</script>
