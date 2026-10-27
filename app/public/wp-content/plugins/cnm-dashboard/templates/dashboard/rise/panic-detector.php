<?php
/**
 * Component: RISE -> Panic Trigger Detector™ (v6.4 Final Production Architecture)
 *
 * Core Purpose:
 * "Exactly what situations trigger panic for this student, and what should they do when those situations occur?"
 * Diagnoses when, where, and under what conditions panic is triggered.
 *
 * @var object $dto DashboardDTO
 */

$studentName = esc_html($dto->userName ?? 'Student');
$firstName   = explode(' ', $studentName)[0];
$studentId   = (int)($dto->studentId ?? get_current_user_id() ?: 1);

global $wpdb;
$table = $wpdb->prefix . 'cnm_panic_trigger_detector';

// Ensure DB table and column schema exist & auto-migrate missing fields
if (class_exists('\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController')) {
    $table = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::ensurePanicDetectorTableSchema($wpdb);
} elseif (class_exists('\CNM\Dashboard\Controllers\DashboardController')) {
    $table = \CNM\Dashboard\Controllers\DashboardController::ensurePanicDetectorTableSchema($wpdb);
} else {
    if (!function_exists('dbDelta')) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    }
    $charset_collate = $wpdb->get_charset_collate();
    $sqlCreate = "CREATE TABLE {$table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        student_id bigint(20) NOT NULL,
        panic_score int(11) NOT NULL DEFAULT 72,
        control_score int(11) NOT NULL DEFAULT 64,
        primary_trigger varchar(100) NOT NULL DEFAULT 'Exam Pressure',
        secondary_trigger varchar(100) DEFAULT NULL,
        trigger_frequency varchar(50) NOT NULL DEFAULT 'Frequent',
        trigger_categories text,
        top_situations text,
        vulnerable_moments text,
        hidden_thoughts text,
        reset_protocol text,
        trigger_progression text,
        ai_insight text,
        custom_panic_note text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_student_created (student_id, created_at)
    ) {$charset_collate};";
    dbDelta($sqlCreate);
    $existingColumns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
    if (is_array($existingColumns) && !in_array('trigger_progression', $existingColumns, true)) {
        $wpdb->query("ALTER TABLE {$table} ADD COLUMN trigger_progression text AFTER reset_protocol");
    }
}

// Fetch historical snapshots (reverse chronological)
$history = $wpdb->get_results(
    $wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC", $studentId),
    ARRAY_A
) ?: [];

$requestedId = isset($_GET['panic_id']) ? (int)$_GET['panic_id'] : (isset($_GET['assessment_id']) ? (int)$_GET['assessment_id'] : 0);
$selectedRow = null;
if ($requestedId > 0 && !empty($history)) {
    foreach ($history as $hRow) {
        if ((int)($hRow['id'] ?? 0) === $requestedId) {
            $selectedRow = $hRow;
            break;
        }
    }
}
$latest = $selectedRow ?: (!empty($history) ? $history[0] : null);
$hasCompletedAssessment = !empty($latest);
$savedAnswers = !empty($latest['assessment_answers']) ? json_decode($latest['assessment_answers'], true) : [];

// Build normalized Panic Fingerprint Single Source of Truth
$fp = [
    'panic_score'        => 72,
    'control_score'      => 64,
    'primary_trigger'    => 'Exam Pressure',
    'secondary_trigger'  => 'Time Pressure',
    'trigger_frequency'  => 'Frequent',
    'panic_level'        => 'High Panic Risk',
    'panic_color'        => '#F97316',
    'trigger_categories' => [
        ['name' => 'Exam Pressure', 'pct' => 33, 'score' => 75],
        ['name' => 'Time Pressure', 'pct' => 29, 'score' => 68],
        ['name' => 'Self Doubt', 'pct' => 22, 'score' => 52],
        ['name' => 'Memory Panic', 'pct' => 16, 'score' => 40],
    ],
    'top_situations'     => [
        ['title' => 'Encountering 2 consecutive difficult questions', 'sub' => 'Triggers sudden urge to rush and heart rate spike.', 'impact' => 'red', 'frequency' => 'Frequency: 7/10 Mocks'],
        ['title' => 'Last 30 minutes countdown timer during mock tests', 'sub' => 'Causes calculation errors due to panic-driven rushing.', 'impact' => 'gold', 'frequency' => 'Frequency: 6/10 Mocks'],
        ['title' => 'Calculating physics/math numerical options not matching', 'sub' => 'Creates self-doubt and repetitive re-solving loops.', 'impact' => 'gold', 'frequency' => 'Frequency: 5/10 Mocks'],
        ['title' => 'Noticing peers turning exam pages rapidly', 'sub' => 'Creates social anxiety and comparison pressure.', 'impact' => 'purple', 'frequency' => 'Frequency: 4/10 Mocks'],
    ],
    'vulnerable_moments' => [
        '🚨 During Mock Test Starts (First 5 Mins) (72% Probability)',
        '⚠️ Final 30 Mins Countdown Timer (68% Probability)',
        '⚡ Stuck on Complex Numerical Calculation (65% Probability)'
    ],
    'hidden_thoughts'    => [
        ['thought' => '"I\'ll forget everything under exam pressure."', 'evidence' => 'Questions 4, 12, 14'],
        ['thought' => '"Everyone else knows more and is solving faster."', 'evidence' => 'Questions 15, 16, 17'],
        ['thought' => '"One mistake will ruin my rank cutoffs completely."', 'evidence' => 'Questions 8, 9, 11'],
    ],
    'reset_protocol'     => [
        ['step_num' => 1, 'title' => 'Pause & Put Pen Down (30 Seconds)', 'desc' => 'Immediately stop reading or solving. Put your pen down on the desk for 30 seconds to break the automatic panic loop.', 'icon' => '⏸️', 'status' => 'Pending'],
        ['step_num' => 2, 'title' => '4-4-4 Box Breathing Reset', 'desc' => 'Inhale slowly for 4 seconds, hold for 4 seconds, exhale for 4 seconds. Repeat 3 times to deactivate sympathetic nervous system arousal.', 'icon' => '🫁', 'status' => 'Pending'],
        ['step_num' => 3, 'title' => '90-Second Strict Question Skip', 'desc' => 'If a question has blocked you for over 90 seconds, mark it for review and skip immediately without lingering or regret.', 'icon' => '⏩', 'status' => 'Pending'],
        ['step_num' => 4, 'title' => 'Grounding Action on Rough Paper', 'desc' => 'Write one anchor sentence on your rough work sheet: "Focus strictly on the current step — one question at a time."', 'icon' => '📝', 'status' => 'Pending'],
        ['step_num' => 5, 'title' => 'Resume Practice at Controlled Pace', 'desc' => 'Select an easier, high-confidence question next to rebuild mental momentum and restore problem-solving flow.', 'icon' => '🎯', 'status' => 'Pending'],
    ],
    'ai_insight'         => "Your primary panic vector is exam pressure under high-stakes timed conditions. Execute your 5-step Panic Reset protocol immediately upon detecting adrenaline spikes during test starts.",
    'custom_panic_note'  => '',
    'history_count'      => count($history),
];

if (class_exists('\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController') && $hasCompletedAssessment) {
    $fp = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::computePanicFingerprint($latest, $history);
} elseif (class_exists('\CNM\Dashboard\Controllers\DashboardController') && $hasCompletedAssessment) {
    $fp = \CNM\Dashboard\Controllers\DashboardController::computePanicFingerprint($latest, $history);
}

$panicScore        = $fp['panic_score'];
$controlScore      = $fp['control_score'];
$primaryTrigger    = $fp['primary_trigger'];
$secondaryTrigger  = $fp['secondary_trigger'];
$triggerFrequency  = $fp['trigger_frequency'];
$panicLevel        = $fp['panic_level'];
$panicColor        = $fp['panic_color'];
$triggerCategories = $fp['trigger_categories'];
$topSituations     = $fp['top_situations'];
$vulnerableMoments = $fp['vulnerable_moments'];
$hiddenThoughts    = $fp['hidden_thoughts'];
$resetProtocol     = $fp['reset_protocol'];
$triggerProgression= $fp['trigger_progression'] ?? [];
$aiInsight         = $fp['ai_insight'];
$customPanicNote   = $fp['custom_panic_note'];

// Calculate reset protocol completion %
$totalProtocolSteps = count($resetProtocol);
$doneProtocolSteps  = 0;
foreach ($resetProtocol as $sp) {
    if (($sp['status'] ?? '') === 'Completed') $doneProtocolSteps++;
}
$resetCompletionPct = $totalProtocolSteps > 0 ? (int)round(($doneProtocolSteps / $totalProtocolSteps) * 100) : 0;

// 20 Targeted Assessment Questions
$questions20 = [
    1  => "I feel a surge of panic during the first 5 minutes of looking at an exam paper.",
    2  => "The last 30 minutes countdown timer causes me to rush and commit silly calculation errors.",
    3  => "Seeing a long, complex multi-step numerical question immediately triggers anxiety.",
    4  => "I freeze up mentally when I encounter two difficult questions in a row.",
    5  => "I constantly check the clock during mock tests instead of focusing on problem solving.",
    6  => "I panic when I feel I am solving slower than my target time per question.",
    7  => "Time-limited section changes trigger a fear of leaving high-weight questions unattempted.",
    8  => "Receiving a lower mock test score than expected causes immediate panic and self-doubt.",
    9  => "I worry about negative score penalties when deciding between two close options.",
    10 => "I panic if my calculated answer does not match any of the four given choices.",
    11 => "Checking my mock test answer key after the exam triggers intense score anxiety.",
    12 => "My mind goes completely blank on core formulas during high-stress exam moments.",
    13 => "I doubt my calculated answers and re-solve questions multiple times, wasting time.",
    14 => "I experience sudden memory blackout on topics I thoroughly revised yesterday.",
    15 => "Noticing other students turning exam pages rapidly increases my comparison panic.",
    16 => "Strict invigilator announcements or exam hall noise disrupt my concentration.",
    17 => "Parental expectations and fear of low rank cutoffs trigger pre-exam nervousness.",
    18 => "Once panic hits during a test, I find it difficult to regain focus for the rest of the paper.",
    19 => "I postpone taking scheduled mock tests because I dread feeling panic.",
    20 => "I lack a structured 30-second technique to calm my physiological stress during an exam."
];
?>

<div class="cnm-rise-wrapper" id="risePanicWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • EXAM STRESS SUPPORT</span>
            <h1 class="cnm-rise-title">PANIC TRIGGER DETECTOR™</h1>
            <p class="cnm-rise-subtitle">Discover when, where, and under what conditions panic is triggered — and execute immediate coping protocols.</p>
        </div>
        <div class="cnm-rise-header-right" style="display:flex; align-items:center; gap:10px;">
            <?php if ($hasCompletedAssessment): ?>
            <span class="cnm-rise-badge" style="background:rgba(255,255,255,0.05); color:<?php echo $panicColor; ?>; border:1px solid <?php echo $panicColor; ?>; font-weight:800;">Score: <?php echo $panicScore; ?>/100</span>
            <button type="button" class="cnm-btn-sm btn-gold" onclick="switchPanicStage(1);">+ Re-Assess</button>
            <?php else: ?>
            <span class="cnm-rise-badge red">Assessment Required</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. CONNECTED 4-STAGE WORKFLOW NAVIGATION
    ════════════════════════════════════════ -->
    <div class="cnm-steps-bar" id="panicStepsBar">
        <div class="cnm-step-item <?php echo !$hasCompletedAssessment ? 'active' : ''; ?>" id="panicStepBar1" onclick="switchPanicStage(1);" style="cursor:pointer;">
            <div class="cnm-step-num">1</div>
            <div>
                <div class="cnm-step-title">Assessment</div>
                <div class="cnm-step-sub">20 Questions</div>
            </div>
        </div>
        <div class="cnm-step-item" id="panicStepBar2" onclick="<?php echo $hasCompletedAssessment ? 'switchPanicStage(2);' : ''; ?>" style="cursor:pointer;">
            <div class="cnm-step-num">2</div>
            <div>
                <div class="cnm-step-title">Study Telemetry</div>
                <div class="cnm-step-sub">Signals Summary</div>
            </div>
        </div>
        <div class="cnm-step-item <?php echo $hasCompletedAssessment ? 'active' : ''; ?>" id="panicStepBar3" onclick="<?php echo $hasCompletedAssessment ? 'switchPanicStage(3);' : ''; ?>" style="cursor:pointer;">
            <div class="cnm-step-num">3</div>
            <div>
                <div class="cnm-step-title">Trigger Report</div>
                <div class="cnm-step-sub">Stress Pattern Summary</div>
            </div>
        </div>
        <div class="cnm-step-item" id="panicStepBar4" onclick="<?php echo $hasCompletedAssessment ? 'switchPanicStage(4);' : ''; ?>" style="cursor:pointer;">
            <div class="cnm-step-num">4</div>
            <div>
                <div class="cnm-step-title">Panic Reset Plan</div>
                <div class="cnm-step-sub" id="lblPanicStep4Sub"><?php echo $resetCompletionPct; ?>% Complete</div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 1: 20-QUESTION STREAMLINED ASSESSMENT
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="panicStage1" style="display:<?php echo !$hasCompletedAssessment ? 'block' : 'none'; ?>;">
        <div class="cnm-card cnm-glass-card" style="padding:28px; max-width:860px; margin:0 auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:14px; margin-bottom:20px;">
                <div>
                    <h3 style="margin:0; color:var(--primary-gold); font-size:18px;">Step 1: Exam Stress Assessment</h3>
                    <p style="margin:4px 0 0 0; color:var(--text-secondary); font-size:12.5px;">Rate how frequently each situation triggers stress from 1 (Never) to 5 (Always). Takes ~3 minutes.</p>
                </div>
                <div style="text-align:right;">
                    <span class="cnm-rise-badge purple">20 Questions</span>
                    <div style="font-size:11px; color:var(--text-muted); margin-top:4px;" id="panicQProgressCounter">0 / 20 Answered</div>
                </div>
            </div>

            <form id="form20PanicAssessment">
                <div style="display:flex; flex-direction:column; gap:18px; max-height:58vh; overflow-y:auto; padding-right:10px;">
                    <?php foreach ($questions20 as $qid => $qText): ?>
                    <div style="background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px; padding:14px;">
                        <div style="font-size:13px; font-weight:700; color:var(--text-primary); margin-bottom:10px;">
                            <span style="color:var(--primary-gold); font-weight:800; margin-right:6px;">Q<?php echo $qid; ?>.</span><?php echo esc_html($qText); ?>
                        </div>
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                            <span style="font-size:11px; color:var(--text-muted);">1 = Never</span>
                            <div style="display:flex; gap:14px;">
                                <?php for ($val = 1; $val <= 5; $val++): ?>
                                <label style="display:flex; align-items:center; gap:4px; font-size:12px; cursor:pointer; color:var(--text-secondary);">
                                    <?php $isPanicChecked = (isset($savedAnswers[$qid]) && (int)$savedAnswers[$qid] === $val); ?><input type="radio" name="panic_q<?php echo $qid; ?>" value="<?php echo $val; ?>" <?php echo $isPanicChecked ? 'checked' : ''; ?> required onchange="updatePanicQuestionCounter();" style="accent-color:var(--primary-gold);">
                                    <?php echo $val; ?>
                                </label>
                                <?php endfor; ?>
                            </div>
                            <span style="font-size:11px; color:var(--text-muted);">5 = Always</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div style="margin-top:22px; border-top:1px solid var(--border-color); padding-top:16px; display:flex; justify-content:space-between; align-items:center;">
                    <span style="font-size:11.5px; color:var(--text-muted);">All 20 answers are evaluated by the Panic Decision Engine.</span>
                    <button type="submit" class="cnm-btn-sm btn-gold" style="padding:10px 24px; font-weight:800;" id="btnSubmitPanicAssessment">
                        Generate Study Support Summary →
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 2: STUDY TELEMETRY SIGNALS SUMMARY
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="panicStage2" style="display:none;">
        <div class="cnm-card cnm-glass-card" style="padding:28px; max-width:860px; margin:0 auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:14px; margin-bottom:20px;">
                <div>
                    <span class="cnm-rise-eyebrow">STEP 2 OF 4 • TELEMETRY AUDIT</span>
                    <h3 style="margin:2px 0 0 0; color:var(--primary-gold); font-size:18px;">Active Study Telemetry Signals</h3>
                    <p style="margin:4px 0 0 0; color:var(--text-secondary); font-size:12.5px;">CNM Telemetry engine continuously cross-references study logs with test scores.</p>
                </div>
                <button type="button" class="cnm-btn-sm btn-gold" onclick="switchPanicStage(3);">Continue to Trigger Report →</button>
            </div>

            <div style="display:grid; grid-template-columns: repeat(2, 1fr); gap:14px; margin-bottom:20px;">
                <div style="padding:14px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px;">
                    <div style="font-size:11px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">Daily Missions Completion</div>
                    <div style="font-size:18px; font-weight:800; color:var(--text-primary); margin:4px 0;">Active Signals</div>
                    <div style="font-size:11px; color:var(--text-muted);">Tracks study consistency vs panic spikes.</div>
                </div>
                <div style="padding:14px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px;">
                    <div style="font-size:11px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">Exam Readiness Meter</div>
                    <div style="font-size:18px; font-weight:800; color:var(--text-primary); margin:4px 0;">Calibrated</div>
                    <div style="font-size:11px; color:var(--text-muted);">Measures exam confidence vs score anxiety.</div>
                </div>
                <div style="padding:14px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px;">
                    <div style="font-size:11px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">Focus Sessions Log</div>
                    <div style="font-size:18px; font-weight:800; color:var(--text-primary); margin:4px 0;">Monitored</div>
                    <div style="font-size:11px; color:var(--text-muted);">Detects session interruptions and rush urgency.</div>
                </div>
                <div style="padding:14px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px;">
                    <div style="font-size:11px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">Brain Dump Tracker</div>
                    <div style="font-size:18px; font-weight:800; color:var(--text-primary); margin:4px 0;">Synced</div>
                    <div style="font-size:11px; color:var(--text-muted);">Offloads pre-test cognitive fatigue.</div>
                </div>
            </div>

            <div style="text-align:right;">
                <button type="button" class="cnm-btn-sm btn-gold" onclick="switchPanicStage(3);" style="padding:10px 24px; font-weight:800;">
                    View Trigger Report →
                </button>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 3: MAIN TRIGGER REPORT
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="panicStage3" style="display:<?php echo $hasCompletedAssessment ? 'block' : 'none'; ?>;">

        <!-- HERO SUMMARY CARDS (4 Cards) -->
        <div class="cnm-rise-hero-stats" style="margin-bottom:20px;">
            <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
                <div class="cnm-stat-icon">🚨</div>
                <div class="cnm-stat-info">
                    <span class="cnm-stat-lbl">PANIC RESPONSE INDEX (PRI)</span>
                    <div class="cnm-stat-val" style="color:<?php echo $panicColor; ?>;"><?php echo $panicScore; ?> / 100</div>
                    <span class="cnm-stat-sub" style="color:<?php echo $panicColor; ?>;"><?php echo esc_html($panicLevel); ?></span>
                </div>
            </div>

            <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
                <div class="cnm-stat-icon">⏱️</div>
                <div class="cnm-stat-info">
                    <span class="cnm-stat-lbl">PRIMARY TRIGGER</span>
                    <div class="cnm-stat-val font-gold" style="font-size:17px;"><?php echo esc_html($primaryTrigger); ?></div>
                    <span class="cnm-stat-sub text-gold">Top Panic Vector</span>
                </div>
            </div>

            <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
                <div class="cnm-stat-icon">📊</div>
                <div class="cnm-stat-info">
                    <span class="cnm-stat-lbl">TRIGGER FREQUENCY</span>
                    <div class="cnm-stat-val text-purple" style="font-size:17px;"><?php echo esc_html($triggerFrequency); ?></div>
                    <span class="cnm-stat-sub text-purple">Exam Stress Vector</span>
                </div>
            </div>

            <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
                <div class="cnm-stat-icon">🛡️</div>
                <div class="cnm-stat-info">
                    <span class="cnm-stat-lbl">CONTROL SCORE</span>
                    <div class="cnm-stat-val text-emerald"><?php echo $controlScore; ?>%</div>
                    <span class="cnm-stat-sub text-green">Stress Resilience</span>
                </div>
            </div>
        </div>

        <!-- MAIN 65/35 GRID -->
        <div style="display:grid; grid-template-columns: 65fr 35fr; gap:16px; align-items:start;">

            <!-- LEFT COLUMN (65%) -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- 1. TOP IDENTIFIED PANIC TRIGGERS -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:22px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:12px; margin-bottom:16px;">
                        <div>
                            <span class="cnm-rise-eyebrow">EXAM STRESS SUMMARY</span>
                            <h3 style="margin:2px 0 0 0; color:var(--primary-gold); font-size:17px;">TOP IDENTIFIED PANIC TRIGGERS</h3>
                            <p style="margin:4px 0 0 0; font-size:11.5px; color:var(--text-muted);">
                                Ranked exam scenarios that trigger physiological and mental panic responses.
                            </p>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-gold" onclick="switchPanicStage(4);">Panic Reset Plan →</button>
                    </div>

                    <div style="display:flex; flex-direction:column; gap:12px;">
                        <?php foreach ($topSituations as $idx => $sit):
                            $num = $idx + 1;
                            $impClass = $sit['impact'] ?? 'gold';
                            $impColor = $impClass === 'red' ? '#EF4444' : ($impClass === 'purple' ? '#8B5CF6' : '#F59E0B');
                        ?>
                        <div style="padding:14px; border-radius:10px; background:rgba(255,255,255,0.03); border:1px solid var(--border-color); display:flex; align-items:center; gap:12px;">
                            <span style="font-size:16px; font-weight:800; color:<?php echo $impColor; ?>; min-width:24px; text-align:center;"><?php echo $num; ?></span>
                            <div style="flex:1;">
                                <div style="font-size:13.5px; font-weight:700; color:var(--text-primary);"><?php echo esc_html($sit['title']); ?></div>
                                <div style="font-size:11.5px; color:var(--text-muted); margin-top:2px;"><?php echo esc_html($sit['sub']); ?></div>
                            </div>
                            <span class="cnm-rise-badge" style="font-size:10px; padding:3px 8px; background:rgba(255,255,255,0.05); color:<?php echo $impColor; ?>; border:1px solid <?php echo $impColor; ?>40;">
                                <?php echo esc_html($sit['frequency']); ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 2. TRIGGER PROGRESSION SEQUENCE MODEL CARD -->
                <?php if (!empty($triggerProgression)): ?>
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:20px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:10px; margin-bottom:14px;">
                        <h4 style="margin:0; font-size:14px; color:var(--primary-gold); font-weight:800;">⚡ TRIGGER PROGRESSION SEQUENCE MODEL</h4>
                        <span class="cnm-rise-badge purple" style="font-size:9px;">Behavioral Mapping</span>
                    </div>
                    <div style="display:grid; grid-template-columns: repeat(2, 1fr); gap:10px; font-size:12px;">
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">1. Trigger Situation</span>
                            <div style="font-weight:700; color:var(--text-primary); margin-top:2px;"><?php echo esc_html($triggerProgression['trigger'] ?? 'Exam Timer'); ?></div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">2. Immediate Thought</span>
                            <div style="font-weight:700; color:var(--text-primary); margin-top:2px;">"<?php echo esc_html($triggerProgression['thought'] ?? ''); ?>"</div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">3. Emotional State</span>
                            <div style="font-weight:700; color:#EF4444; margin-top:2px;"><?php echo esc_html($triggerProgression['emotion'] ?? ''); ?></div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--primary-gold); font-weight:800; text-transform:uppercase;">4. Disrupted Behaviour</span>
                            <div style="font-weight:700; color:#F59E0B; margin-top:2px;"><?php echo esc_html($triggerProgression['behaviour'] ?? ''); ?></div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); grid-column: span 2;">
                            <span style="font-size:10px; color:#10B981; font-weight:800; text-transform:uppercase;">5. Target Recovery Action & Outcome</span>
                            <div style="font-weight:700; color:var(--text-primary); margin-top:2px;"><?php echo esc_html($triggerProgression['action'] ?? ''); ?> → <span style="color:#10B981;"><?php echo esc_html($triggerProgression['outcome'] ?? ''); ?></span></div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- 3. PERFORMANCE BREAKDOWN CARD -->
                <div class="cnm-card cnm-glass-card cnm-pulse-accordion" style="padding:18px; border-radius:12px;" id="boxHiddenThoughtsAccent">
                    <div style="display:flex; justify-content:space-between; align-items:center; cursor:pointer;" onclick="toggleAccordionFixed('accPanicThoughts', 'lblChevronThoughts');">
                        <div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <h4 style="margin:0; font-size:14px; color:var(--primary-gold); font-weight:800;">⚡ Performance Breakdown (<?php echo count($hiddenThoughts); ?>)</h4>
                            </div>
                            <p style="margin:3px 0 0 0; font-size:11px; color:var(--text-muted);">Exam triggers, immediate reactions, and performance reset actions.</p>
                        </div>
                        <span style="font-size:14px; font-weight:800; color:var(--primary-gold);" id="lblChevronThoughts">▼</span>
                    </div>
                    <div id="accPanicThoughts" style="display:none; margin-top:14px; border-top:1px solid rgba(255,255,255,0.06); padding-top:12px;">
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php foreach ($hiddenThoughts as $ht):
                                $tText = is_array($ht) ? ($ht['thought'] ?? '') : (string)$ht;
                                $evQ   = is_array($ht) ? ($ht['evidence'] ?? 'Questions 4, 12, 14') : 'Questions 4, 12, 14';
                                $conf  = is_array($ht) ? ($ht['confidence'] ?? '') : '';
                                $reas  = is_array($ht) ? ($ht['reasoning'] ?? '') : '';
                            ?>
                            <div style="padding:10px 12px; background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.2); border-radius:8px;">
                                <div style="display:flex; justify-content:space-between; align-items:center;">
                                    <div style="font-size:12px; font-weight:700; color:var(--text-primary);">⚡ <?php echo esc_html($tText); ?></div>
                                    <?php if ($conf): ?>
                                    <span class="cnm-rise-badge gold" style="font-size:9.5px; padding:2px 6px;"><?php echo esc_html($conf); ?> Confidence</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:10.5px; color:var(--primary-gold); margin-top:4px; font-weight:600;">Evidence: <span style="color:var(--text-muted); font-weight:400;"><?php echo esc_html($evQ); ?></span></div>
                                <?php if ($reas): ?>
                                <div style="font-size:10.5px; color:var(--text-secondary); margin-top:4px; font-style:italic;"><?php echo esc_html($reas); ?></div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- 4. PERSONALIZED AI PERFORMANCE COACH CARD -->
                <div class="cnm-card cnm-glass-card cnm-rise-ai-mentor" style="padding:20px; background:linear-gradient(135deg, rgba(245,158,11,0.12) 0%, rgba(15,23,42,0.9) 100%); border:1.5px solid var(--primary-gold);">
                    <div style="display:flex; align-items:center; gap:8px; margin-bottom:10px;">
                        <span class="cnm-rise-badge gold" style="font-weight:800;">💡 EXAM PERFORMANCE COACH INSIGHT</span>
                    </div>
                    <h4 style="margin:0 0 8px 0; font-size:15px; color:var(--primary-gold);">Recommended Execution Recovery Strategy</h4>
                    <p style="margin:0 0 14px 0; font-size:12.5px; color:var(--text-secondary); line-height:1.55;">
                        "<?php echo esc_html($aiInsight); ?>"
                    </p>
                    <button type="button" class="cnm-btn-sm btn-gold" onclick="switchPanicStage(4);" style="width:100%; padding:10px; font-weight:800;">
                        Execute Panic Reset Plan →
                    </button>
                </div>

            </div>

            <!-- RIGHT COLUMN (35%) -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- 1. TRIGGER CATEGORIES DISTRIBUTION -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:18px;">
                    <h4 style="margin:0 0 12px 0; font-size:13.5px; color:var(--primary-gold);">TRIGGER CATEGORIES</h4>
                    <div style="display:flex; flex-direction:column; gap:12px;">
                        <?php foreach ($triggerCategories as $cat):
                            $cName = $cat['name'] ?? 'Time Pressure';
                            $cPct  = (int)($cat['pct'] ?? 25);
                            $cBarColor = $cPct > 30 ? 'red' : ($cPct > 20 ? 'gold' : 'purple');
                        ?>
                        <div>
                            <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                                <span style="color:var(--text-secondary);"><?php echo esc_html($cName); ?></span>
                                <span style="font-weight:700; color:var(--primary-gold);"><?php echo $cPct; ?>%</span>
                            </div>
                            <div class="cnm-progress-bar" style="height:7px;">
                                <div class="cnm-progress-fill <?php echo $cBarColor; ?>" style="width:<?php echo $cPct; ?>%;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 2. MOST VULNERABLE MOMENTS -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:18px;">
                    <h4 style="margin:0 0 12px 0; font-size:13.5px; color:var(--primary-gold);">MOST VULNERABLE MOMENTS</h4>
                    <div style="display:flex; flex-direction:column; gap:10px;">
                        <?php foreach ($vulnerableMoments as $mText): ?>
                        <div style="padding:10px 12px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); font-size:11.5px; font-weight:700; color:var(--text-primary);">
                            <?php echo esc_html($mText); ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 3. PANIC HISTORY TIMELINE CARD -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:18px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <h4 style="margin:0; font-size:13.5px; color:var(--primary-gold);">PANIC HISTORY</h4>
                        <span style="font-size:10px; color:var(--text-muted);"><?php echo count($history); ?> Sessions</span>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:8px; max-height:240px; overflow-y:auto; padding-right:4px;">
                        <?php if (empty($history)): ?>
                        <div style="text-align:center; padding:16px; color:var(--text-muted); font-size:12px;">
                            No panic snapshots recorded yet.
                        </div>
                        <?php else: ?>
                        <?php foreach ($history as $hRow):
                            $hScore = (int)($hRow['panic_score'] ?? 72);
                            $hTrig  = $hRow['primary_trigger'] ?? 'Exam Pressure';
                            $hDate  = date('M j, Y', strtotime($hRow['created_at']));
                        ?>
                        <div style="padding:10px 12px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); font-size:11.5px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                <span style="font-weight:700; color:var(--text-primary);"><?php echo esc_html($hTrig); ?></span>
                                <span style="font-weight:800; color:<?php echo $hScore > 75 ? '#EF4444' : ($hScore > 50 ? '#F59E0B' : '#10B981'); ?>;"><?php echo $hScore; ?>/100</span>
                            </div>
                            <div style="font-size:10.5px; color:var(--text-muted);"><?php echo $hDate; ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 4: PANIC RESET PLAN
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="panicStage4" style="display:none;">

        <!-- 65/35 WORKFLOW GRID -->
        <div style="display:grid; grid-template-columns: 65fr 35fr; gap:16px; align-items:start;">

            <!-- LEFT COLUMN (65%) — CONCISE PANIC RESET PROTOCOL -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- ACTIONABLE RESET PROTOCOL CARD -->
                <div class="cnm-card cnm-glass-card" style="padding:22px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:12px; margin-bottom:16px;">
                        <div>
                            <span class="cnm-rise-eyebrow">STRESS RECOVERY ACTION</span>
                            <h3 style="margin:2px 0 0 0; color:var(--primary-gold); font-size:17px;">CONCISE PANIC RESET PROTOCOL</h3>
                            <p style="margin:4px 0 0 0; font-size:11.5px; color:var(--text-muted);">
                                Execute these 5 immediate physical and psychological steps whenever exam stress spikes.
                            </p>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost" onclick="switchPanicStage(3);">← Back to Report</button>
                    </div>

                    <!-- Progress Bar -->
                    <div style="margin-bottom:16px;">
                        <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:700; margin-bottom:6px;">
                            <span>Reset Protocol Execution</span>
                            <span style="color:#10B981;" id="lblResetProgressPct"><?php echo $resetCompletionPct; ?>% Complete</span>
                        </div>
                        <div class="cnm-progress-bar" style="height:10px;">
                            <div class="cnm-progress-fill green" id="barResetProgress" style="width:<?php echo $resetCompletionPct; ?>%;"></div>
                        </div>
                    </div>

                    <!-- 3-5 Actionable Protocol Steps -->
                    <div style="display:flex; flex-direction:column; gap:12px;">
                        <?php foreach ($resetProtocol as $sp):
                            $sNum   = (int)($sp['step_num'] ?? 1);
                            $sTitle = $sp['title'] ?? '';
                            $sDesc  = $sp['desc'] ?? '';
                            $sIcon  = $sp['icon'] ?? '⏸️';
                            $sDone  = (($sp['status'] ?? '') === 'Completed');
                        ?>
                        <div style="padding:16px; border-radius:12px; background:<?php echo $sDone ? 'rgba(16,185,129,0.08)' : 'rgba(255,255,255,0.03)'; ?>; border:1px solid <?php echo $sDone ? 'rgba(16,185,129,0.3)' : 'var(--border-color)'; ?>; display:flex; align-items:flex-start; gap:14px;" id="cardPanicStep_<?php echo $sNum; ?>">
                            <span style="font-size:22px; line-height:1; min-width:28px; text-align:center;"><?php echo $sIcon; ?></span>
                            <div style="flex:1;">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                    <h4 style="margin:0; font-size:14px; font-weight:700; color:var(--text-primary);">Step <?php echo $sNum; ?>: <?php echo esc_html($sTitle); ?></h4>
                                    <span class="cnm-rise-badge <?php echo $sDone ? 'green' : 'gold'; ?>" style="font-size:9.5px;" id="badgePanicStep_<?php echo $sNum; ?>">
                                        <?php echo $sDone ? 'Completed ✓' : 'Pending'; ?>
                                    </span>
                                </div>
                                <p style="margin:0 0 10px 0; font-size:12px; color:var(--text-muted); line-height:1.45;"><?php echo esc_html($sDesc); ?></p>
                                <button type="button" class="cnm-btn-sm <?php echo $sDone ? 'btn-ghost' : 'btn-gold'; ?>" onclick="togglePanicStepCompletion(<?php echo $sNum; ?>);" id="btnPanicStep_<?php echo $sNum; ?>">
                                    <?php echo $sDone ? 'Undo ↩' : 'Mark Complete ✓'; ?>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                </div>

                <!-- GROUNDING NOTE & DAILY REFLECTION -->
                <div class="cnm-card cnm-glass-card" style="padding:20px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <h4 style="margin:0; font-size:14px; color:var(--primary-gold);">GROUNDING ACTION & REFLECTION NOTE</h4>
                        <span class="cnm-rise-badge green" style="font-size:9px; padding:1px 5px;" id="lblPanicNoteBadge">Saved ✓</span>
                    </div>
                    <p style="margin:0 0 10px 0; font-size:11.5px; color:var(--text-muted);">
                        Write your personal anchor sentence or observation after executing your panic reset protocol.
                    </p>
                    <textarea id="txtCustomPanicNote" class="cnm-input" rows="3" maxlength="250" placeholder="e.g. Taking 3 box breaths before physics numericals kept my mind calm during the timer..." style="width:100%; font-size:12.5px; line-height:1.4; margin-bottom:10px;"><?php echo esc_html($customPanicNote); ?></textarea>
                    <div style="text-align:right;">
                        <button type="button" class="cnm-btn-sm btn-gold" onclick="savePanicNoteText();">Save Reflection Note 💾</button>
                    </div>
                </div>

            </div>

            <!-- RIGHT COLUMN (35%) — METRICS & HISTORY -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- PANIC CONTROL STATS -->
                <div class="cnm-card cnm-glass-card" style="padding:18px;">
                    <h4 style="margin:0 0 12px 0; font-size:13.5px; color:var(--primary-gold);">PANIC CONTROL STATS</h4>
                    <div style="display:grid; grid-template-columns: repeat(2, 1fr); gap:8px; text-align:center;">
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">PANIC SCORE</span>
                            <div style="font-size:16px; font-weight:800; color:<?php echo $panicColor; ?>; margin-top:2px;"><?php echo $panicScore; ?>/100</div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">CONTROL SCORE</span>
                            <div style="font-size:16px; font-weight:800; color:#10B981; margin-top:2px;"><?php echo $controlScore; ?>%</div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">FREQUENCY</span>
                            <div style="font-size:11.5px; font-weight:800; color:#F97316; margin-top:4px;"><?php echo esc_html($triggerFrequency); ?></div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">TRIGGER</span>
                            <div style="font-size:11px; font-weight:800; color:var(--primary-gold); margin-top:4px;"><?php echo esc_html($primaryTrigger); ?></div>
                        </div>
                    </div>
                </div>

                <!-- PANIC HISTORY TIMELINE CARD (Stage 4) -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:18px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <h4 style="margin:0; font-size:13.5px; color:var(--primary-gold);">PANIC HISTORY</h4>
                        <span style="font-size:10px; color:var(--text-muted);"><?php echo count($history); ?> Sessions</span>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:8px; max-height:260px; overflow-y:auto; padding-right:4px;">
                        <?php if (empty($history)): ?>
                        <div style="text-align:center; padding:16px; color:var(--text-muted); font-size:12px;">
                            No panic snapshots recorded yet.
                        </div>
                        <?php else: ?>
                        <?php foreach ($history as $hRow):
                            $hScore = (int)($hRow['panic_score'] ?? 72);
                            $hTrig  = $hRow['primary_trigger'] ?? 'Exam Pressure';
                            $hDate  = date('M j, Y', strtotime($hRow['created_at']));
                        ?>
                        <div style="padding:10px 12px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); font-size:11.5px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                <span style="font-weight:700; color:var(--text-primary);"><?php echo esc_html($hTrig); ?></span>
                                <span style="font-weight:800; color:<?php echo $hScore > 75 ? '#EF4444' : ($hScore > 50 ? '#F59E0B' : '#10B981'); ?>;"><?php echo $hScore; ?>/100</span>
                            </div>
                            <div style="font-size:10.5px; color:var(--text-muted);"><?php echo $hDate; ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>
    </div>

</div>

<script>
function switchPanicStage(stageNum) {
    for (let i = 1; i <= 4; i++) {
        const stageEl = document.getElementById('panicStage' + i);
        const barEl   = document.getElementById('panicStepBar' + i);
        if (stageEl) stageEl.style.display = (i === stageNum) ? 'block' : 'none';
        if (barEl) {
            if (i === stageNum) barEl.classList.add('active');
            else barEl.classList.remove('active');
        }
    }
}

function updatePanicQuestionCounter() {
    const form = document.getElementById('form20PanicAssessment');
    if (!form) return;
    const answered = new Set();
    const inputs = form.querySelectorAll('input[type="radio"]:checked');
    inputs.forEach(inp => answered.add(inp.name));
    const count = answered.size;
    const counter = document.getElementById('panicQProgressCounter');
    if (counter) counter.textContent = count + ' / 20 Answered';
}

function toggleAccordionFixed(accId, chevronId) {
    const acc = document.getElementById(accId);
    const chev = document.getElementById(chevronId);
    if (!acc) return;
    if (acc.style.display === 'none' || !acc.style.display) {
        acc.style.display = 'block';
        if (chev) chev.textContent = '▲';
    } else {
        acc.style.display = 'none';
        if (chev) chev.textContent = '▼';
    }
}

function togglePanicStepCompletion(stepNum) {
    const btn = document.getElementById('btnPanicStep_' + stepNum);
    const badge = document.getElementById('badgePanicStep_' + stepNum);
    const card = document.getElementById('cardPanicStep_' + stepNum);
    if (!btn) return;

    const isDone = btn.textContent.includes('Undo');
    const newStatus = isDone ? 'Pending' : 'Completed';

    if (isDone) {
        btn.textContent = 'Mark Complete ✓';
        btn.className = 'cnm-btn-sm btn-gold';
        if (badge) { badge.textContent = 'Pending'; badge.className = 'cnm-rise-badge gold'; }
        if (card) { card.style.background = 'rgba(255,255,255,0.03)'; card.style.borderColor = 'var(--border-color)'; }
    } else {
        btn.textContent = 'Undo ↩';
        btn.className = 'cnm-btn-sm btn-ghost';
        if (badge) { badge.textContent = 'Completed ✓'; badge.className = 'cnm-rise-badge green'; }
        if (card) { card.style.background = 'rgba(16,185,129,0.08)'; card.style.borderColor = 'rgba(16,185,129,0.3)'; }
    }

    // Recalculate progress bar
    let completedCount = 0;
    for (let i = 1; i <= 5; i++) {
        const b = document.getElementById('btnPanicStep_' + i);
        if (b && b.textContent.includes('Undo')) completedCount++;
    }
    const pct = Math.round((completedCount / 5) * 100);
    const bar = document.getElementById('barResetProgress');
    const lbl = document.getElementById('lblResetProgressPct');
    const sub = document.getElementById('lblPanicStep4Sub');
    if (bar) bar.style.width = pct + '%';
    if (lbl) lbl.textContent = pct + '% Complete';
    if (sub) sub.textContent = pct + '% Complete';

    fetch('/wp-json/cnm-dashboard/v1/dashboard/panic-detector/step', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>' },
        body: JSON.stringify({ student_id: <?php echo $studentId; ?>, step_num: stepNum, status: newStatus })
    }).catch(function(err) {
        console.error('[Panic Detector Step Save Error]', { error: err.message || String(err), step: stepNum, timestamp: new Date().toISOString() });
    });
}

function savePanicNoteText() {
    const txt = document.getElementById('txtCustomPanicNote');
    const badge = document.getElementById('lblPanicNoteBadge');
    if (!txt) return;

    if (badge) badge.textContent = 'Saving...';
    fetch('/wp-json/cnm-dashboard/v1/dashboard/panic-detector/note', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>' },
        body: JSON.stringify({ student_id: <?php echo $studentId; ?>, note: txt.value })
    }).then(res => res.json()).then(data => {
        if (badge) badge.textContent = 'Saved ✓';
    }).catch(function(err) {
        console.error('[Panic Detector Note Save Error]', { error: err.message || String(err), timestamp: new Date().toISOString() });
        if (badge) {
            badge.textContent = 'Save Failed';
            badge.style.background = '#EF4444';
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    updatePanicQuestionCounter();
    const form = document.getElementById('form20PanicAssessment');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(form);
            const answers = {};
            for (let i = 1; i <= 20; i++) {
                answers[i] = parseInt(formData.get('panic_q' + i) || '3', 10);
            }

            const btn = document.getElementById('btnSubmitPanicAssessment');
            if (btn) { btn.disabled = true; btn.textContent = 'Analyzing Panic Triggers...'; }

            fetch('/wp-json/cnm-dashboard/v1/dashboard/panic-detector', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>' },
                body: JSON.stringify({ student_id: <?php echo $studentId; ?>, answers: answers })
            })
            .then(async res => {
                const text = await res.text();
                let data;
                try {
                    data = JSON.parse(text);
                } catch (parseErr) {
                    alert('Submission Error: Server returned non-JSON response. Check browser console.');
                    if (btn) { btn.disabled = false; btn.textContent = 'Generate Study Support Summary →'; }
                    return;
                }

                if (res.ok && data.success) {
                    window.location.reload();
                } else {
                    alert('Submission Error: ' + (data.error || data.message || 'Unknown server error occurred.'));
                    if (btn) { btn.disabled = false; btn.textContent = 'Generate Study Support Summary →'; }
                }
            })
            .catch(err => {
                alert('Submission Error: ' + (err.message || 'Network communication error.'));
                if (btn) { btn.disabled = false; btn.textContent = 'Generate Study Support Summary →'; }
            });
        });
    }
});
</script>
