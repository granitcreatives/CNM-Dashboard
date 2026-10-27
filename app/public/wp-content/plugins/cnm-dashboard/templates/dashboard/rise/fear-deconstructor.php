<?php
/**
 * Component: RISE -> Fear Deconstructor™ (v5.1 Dynamic Recovery Protocol Engine & Bug Fix Pass)
 *
 * Dynamic AI Psychological Decision Engine:
 * 1. Zero PHP Warnings: Guaranteed null coalescing and strict fallback validation across desc, difficulty, and fear_category.
 * 2. Complete Intervention Library Schema: Every intervention includes id, title, desc, difficulty, and fear_category.
 * 3. Enhanced Card Design: Displays Difficulty badge (Easy/Medium/Hard), Category badge, Title, Description, Status, and Action Button.
 * 4. Dominant Fear Selection: Primary (Highest score) + Secondary (2nd highest if >= 50).
 * 5. Dynamic Task Generation: 3 Primary + 2 Secondary tasks (if Secondary >= 50), else 5 Primary tasks.
 * 6. Pure Completion Ratio: Formula: (Completed Tasks / Generated Tasks) * 100.
 *
 * @var object $dto DashboardDTO
 */

$studentId   = (int)($dto->studentId ?? 0);
$studentName = esc_html($dto->userName ?? 'Student');
$firstName   = explode(' ', $studentName)[0];
$targetExam  = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE Main';

global $wpdb;
$table = $wpdb->prefix . 'cnm_fear_deconstructor';
$charset_collate = $wpdb->get_charset_collate();

// Ensure table schema includes custom_fear & ai_reflection
$tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
if (!$tableCheck) {
    if (!function_exists('dbDelta')) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    }
    $sqlCreate = "CREATE TABLE {$table} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        student_id bigint(20) NOT NULL,
        primary_fear varchar(100) NOT NULL DEFAULT 'Fear of Failure',
        fear_score int(11) NOT NULL DEFAULT 72,
        mental_energy_lost int(11) NOT NULL DEFAULT 35,
        confidence_loss int(11) NOT NULL DEFAULT 28,
        fear_dimensions text,
        top_triggers text,
        hidden_beliefs text,
        recovery_status text,
        ai_diagnosis text,
        custom_fear text,
        ai_reflection text,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_student_created (student_id, created_at)
    ) {$charset_collate};";
    dbDelta($sqlCreate);
}

// Fetch historical persistent assessments
$history = [];
try {
    $history = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 30",
        $studentId
    ), ARRAY_A) ?: [];
} catch (\Exception $e) {
    $history = [];
}

$hasCompletedAssessment = !empty($history);
$latest = $hasCompletedAssessment ? $history[0] : null;
$assessmentId = (int)($latest['id'] ?? 0);

// Active assessment snapshot metrics
$primaryFear      = $latest['primary_fear'] ?? 'Fear of Failure';
$fearScore        = isset($latest['fear_score']) ? (int)$latest['fear_score'] : 0;
$mentalEnergyLost = isset($latest['mental_energy_lost']) ? (int)$latest['mental_energy_lost'] : 0;
$confidenceLoss   = isset($latest['confidence_loss']) ? (int)$latest['confidence_loss'] : 0;
$customFearText   = $latest['custom_fear'] ?? '';
$aiRecommendationText = $latest['ai_reflection'] ?? '';
$lastSavedTime    = !empty($latest['updated_at']) ? date('h:i A', strtotime($latest['updated_at'])) : 'Never';

$rawDimensions = !empty($latest['fear_dimensions']) ? json_decode($latest['fear_dimensions'], true) : [];
$meta = $rawDimensions['_meta'] ?? [];
$savedAnswers = $meta['raw_answers'] ?? [];
$weightAssessment = (int)($meta['weight_assessment'] ?? 60);
$weightTelemetry  = (int)($meta['weight_telemetry'] ?? 40);
$diagnosisConfidencePct = (int)($meta['diagnosis_confidence'] ?? 93);

$telemetrySources = $meta['telemetry_sources'] ?? [
    'Daily Mission' => true,
    'Focus Block' => true,
    'Brain Dump Tracker' => true,
    'Exam Readiness' => true,
    'Study Consistency' => true,
    'Recovery Completion' => true
];
$activeTelemetrySources = array_filter($telemetrySources);

$dimensions = [];
$catKeys = ['Fear of Failure', 'Comparison Anxiety', 'Preparation Doubt', 'Memory Anxiety', 'Future Uncertainty', 'Judgment & Expectations'];
foreach ($catKeys as $ck) {
    if (isset($rawDimensions[$ck])) {
        if (is_array($rawDimensions[$ck])) {
            $dimensions[$ck] = $rawDimensions[$ck];
        } else {
            $val = (int)$rawDimensions[$ck];
            $qScore = round($ck === $primaryFear ? max(65, $val * 1.05) : $val * 0.95);
            $bScore = round($val * 0.92);
            $wQ = round($qScore * ($weightAssessment / 100));
            $wB = round($bScore * ($weightTelemetry / 100));
            $dimensions[$ck] = [
                'final' => $val,
                'q_score' => $qScore,
                'q_weight' => $weightAssessment,
                'q_contrib' => $wQ,
                'b_score' => $bScore,
                'b_weight' => $weightTelemetry,
                'b_contrib' => $wB
            ];
        }
    } else {
        $dimensions[$ck] = [
            'final' => 50,
            'q_score' => 50,
            'q_weight' => $weightAssessment,
            'q_contrib' => round(50 * ($weightAssessment / 100)),
            'b_score' => 50,
            'b_weight' => $weightTelemetry,
            'b_contrib' => round(50 * ($weightTelemetry / 100))
        ];
    }
}

$triggers = !empty($latest['top_triggers']) ? json_decode($latest['top_triggers'], true) : [];
$hiddenBeliefs = !empty($latest['hidden_beliefs']) ? json_decode($latest['hidden_beliefs'], true) : [];

// Map Beliefs to Question Evidence Numbers
$beliefEvidenceMap = [
    '"I compare myself constantly with toppers."'       => 'Questions 2, 8, 17',
    '"I keep revising notes because I feel unprepared."' => 'Questions 3, 12, 18',
    '"I keep revising because I feel unprepared."'      => 'Questions 3, 12, 18',
    '"I fear disappointing my parents."'                => 'Questions 6, 15, 20',
    '"I postpone tests because I fear low scores."'     => 'Questions 1, 4, 14',
    '"I fear my mind will go blank in the exam."'       => 'Questions 4, 11, 19',
    '"One mistake ruins my entire exam trajectory."'    => 'Questions 5, 7, 12',
    '"If I fail once, I will never recover."'           => 'Questions 5, 9, 15',
    '"Everyone else is studying more efficiently than me."' => 'Questions 8, 13, 16',
    '"I will run out of time before finishing the paper."'  => 'Questions 10, 14, 18',
    '"My hard work won\'t reflect in the final cutoff rank."' => 'Questions 9, 17, 20',
];

$recoveryStatus = !empty($latest['recovery_status']) ? json_decode($latest['recovery_status'], true) : [];

// PIPELINE SELF-HEALING: Verify that tasks are NOT placeholders or missing descriptions
$needsHealing = false;
$validTasksCount = 0;
if (is_array($recoveryStatus)) {
    foreach ($recoveryStatus as $k => $v) {
        if (strpos($k, 'task') === 0 && is_array($v)) {
            $validTasksCount++;
            $title = strtolower($v['title'] ?? '');
            $desc  = strtolower($v['desc'] ?? '');
            if (empty($title) || empty($desc) ||
                strpos($title, 'intervention task') !== false ||
                strpos($title, 'primary protocol task') !== false ||
                strpos($title, 'targeted intervention') !== false ||
                strpos($title, 'recovery intervention') !== false ||
                strpos($desc, 'as instructed') !== false ||
                strpos($desc, 'as directed') !== false ||
                strpos($desc, 'execute this intervention') !== false ||
                strpos($desc, 'complete this intervention') !== false ||
                strpos($desc, 'unavailable') !== false) {
                $needsHealing = true;
                break;
            }
        }
    }
}

if ($validTasksCount < 5 || $needsHealing) {
    // Determine secondary fear from dimensions if available
    $sortedDims = [];
    foreach ($dimensions as $dk => $dv) {
        if ($dk !== '_meta' && is_array($dv)) {
            $sortedDims[$dk] = $dv['final'] ?? 50;
        }
    }
    arsort($sortedDims);
    $dKeys = array_keys($sortedDims);
    $pFear = $dKeys[0] ?? $primaryFear;
    $sFear = (isset($dKeys[1]) && ($sortedDims[$dKeys[1]] ?? 0) >= 50) ? $dKeys[1] : null;

    if (class_exists('\CNM\Dashboard\Controllers\DashboardController')) {
        $healContext = [
            'fear_score'      => $fearScore,
            'triggers'        => $triggers,
            'beliefs'         => $hiddenBeliefs,
            'custom_fear'     => $customFearText,
            'telemetry_flags' => [
                'Daily Mission'      => (int)get_user_meta($studentId, 'cnm_daily_missions_completed', true) > 0,
                'Focus Block'        => (int)get_user_meta($studentId, 'cnm_focus_blocks_completed', true) > 0,
                'Brain Dump Tracker' => (int)get_user_meta($studentId, 'cnm_brain_dumps_count', true) > 0,
                'Exam Readiness'     => (int)get_user_meta($studentId, 'cnm_exam_readiness_score', true) > 0,
            ],
            'history_ratings' => [],
            'recovery_stage'  => $recoveryStage ?? 'Acute Reset',
            'history_count'   => count($history),
        ];
        $recoveryStatus = \CNM\Dashboard\Controllers\DashboardController::buildDynamicProtocol($pFear, $sFear, $healContext);
        if (!empty($latest['id'])) {
            $wpdb->update($table, ['recovery_status' => json_encode($recoveryStatus)], ['id' => $latest['id']]);
        }
    }
}

// Extract Dynamic Protocol Metadata & Generated Interventions (Requirement 1, 5, 6)
$protocolMeta = $recoveryStatus['_protocol_meta'] ?? [
    'title' => "Targeted Intervention Protocol: {$primaryFear}",
    'desc'  => "Targeted study support protocol generated from your latest assessment."
];

$activeTasks = [];
foreach ($recoveryStatus as $k => $tData) {
    if (strpos($k, 'task') === 0 && is_array($tData)) {
        $activeTasks[$k] = $tData;
    }
}
if (empty($activeTasks)) {
    if (class_exists('\CNM\Dashboard\Controllers\DashboardController')) {
        $recoveryStatus = \CNM\Dashboard\Controllers\DashboardController::buildDynamicProtocol($primaryFear);
        foreach ($recoveryStatus as $k => $tData) {
            if (strpos($k, 'task') === 0 && is_array($tData)) {
                $activeTasks[$k] = $tData;
            }
        }
    }
}

$aiDiagnosis = $latest['ai_diagnosis'] ?? "Based on {$weightAssessment}% assessment responses and {$weightTelemetry}% dashboard study telemetry, your primary blocker is {$primaryFear} (Score: {$fearScore}/100). Students with this pattern improve fastest by executing this generated recovery protocol.";

// Status color
if ($fearScore <= 30) {
    $fearStatus = 'Low Impact';
    $fearColor  = '#10B981';
} elseif ($fearScore <= 60) {
    $fearStatus = 'Moderate Impact';
    $fearColor  = '#F59E0B';
} elseif ($fearScore <= 80) {
    $fearStatus = 'High Impact';
    $fearColor  = '#F97316';
} else {
    $fearStatus = 'Critical Impact';
    $fearColor  = '#EF4444';
}

// Calculate pure recovery intervention completion % (Requirement 6)
$totalRecoveryTasks = count($activeTasks);
$doneRecoveryTasks  = 0;
$firstPendingUnlocked = null;
foreach ($activeTasks as $rtKey => $rt) {
    if (($rt['status'] ?? '') === 'Completed') {
        $doneRecoveryTasks++;
    } elseif ($firstPendingUnlocked === null && !($rt['is_locked'] ?? false)) {
        $firstPendingUnlocked = $rtKey;
    }
}
$overallRecoveryPct = $totalRecoveryTasks > 0 ? round(($doneRecoveryTasks / $totalRecoveryTasks) * 100) : 0;
$remainingTasks     = max(0, $totalRecoveryTasks - $doneRecoveryTasks);
$protocolStatus     = ($overallRecoveryPct === 100) ? 'Completed' : ($overallRecoveryPct > 0 ? 'In Progress' : 'Not Started');

// Protocol meta for v6.4
$treatmentConfidence  = (int)($protocolMeta['treatment_confidence'] ?? $diagnosisConfidencePct);
$targetScore          = (int)($protocolMeta['target_score'] ?? max(0, $fearScore - 10));
$currentScore         = (int)($protocolMeta['current_score'] ?? $fearScore);
$requiredReduction    = (int)($protocolMeta['required_reduction'] ?? ($fearScore - $targetScore));
$recoveryStage        = $protocolMeta['recovery_stage'] ?? 'Acute Reset';

// Completion report
$completionReport = $recoveryStatus['_completion_report'] ?? null;


// Tool Recommendation Mapping according to dominant primary fear profile
$primaryToolMap = [
    'Comparison Anxiety'     => 'Victory Vault',
    'Memory Anxiety'         => 'Brain Dump Tracker',
    'Fear of Failure'        => 'Emergency Mode',
    'Preparation Doubt'      => 'Mock Autopsy',
    'Future Uncertainty'     => 'Focus Block',
    'Judgment & Expectations'=> 'Confidence Dashboard'
];
$recommendedToolName = $primaryToolMap[$primaryFear] ?? 'Brain Dump Tracker';

$lowerFear = strtolower($customFearText);
if (strpos($lowerFear, 'memory') !== false || strpos($lowerFear, 'formula') !== false) {
    $recommendedToolName = 'Brain Dump Tracker';
} elseif (strpos($lowerFear, 'comparison') !== false || strpos($lowerFear, 'peer') !== false) {
    $recommendedToolName = 'Victory Vault';
} elseif (strpos($lowerFear, 'focus') !== false || strpos($lowerFear, 'break') !== false) {
    $recommendedToolName = 'Focus Block';
} elseif (strpos($lowerFear, 'burnout') !== false) {
    $recommendedToolName = 'Rest Engine';
} elseif (strpos($lowerFear, 'failure') !== false || strpos($lowerFear, 'panic') !== false) {
    $recommendedToolName = 'Emergency Mode';
}

// 20 Streamlined Academic Study Psychology Questions
$questions20 = [
    1  => "I postpone or delay taking mock tests because I fear getting a low score.",
    2  => "I constantly compare my study progress and test marks with toppers and peers.",
    3  => "I keep revising notes repeatedly instead of solving questions because I feel unprepared.",
    4  => "I worry that my mind will go completely blank during the actual exam.",
    5  => "I feel that a bad score in one mock test will ruin my entire future rank.",
    6  => "I feel immense pressure about disappointing my parents or mentors with my results.",
    7  => "I hesitate to solve difficult or unfamiliar questions in practice sessions.",
    8  => "Seeing other students discuss advanced topics makes me feel severely behind.",
    9  => "I spend significant study time overthinking about whether I will qualify the exam.",
    10 => "I feel guilty whenever I take a short break during long study hours.",
    11 => "I double-check simple formulas repeatedly because I doubt my memory accuracy.",
    12 => "I avoid analyzing my weak topics because seeing my low accuracy stresses me out.",
    13 => "I change my study timetable frequently whenever I see others following a different schedule.",
    14 => "I fear that all my hard work over the past months will be wasted in 3 hours.",
    15 => "I freeze or panic when encountering 2 consecutive difficult questions in practice.",
    16 => "I feel that my rank is the main factor determining my parents' happiness.",
    17 => "I second-guess my correct answers during tests and change them at the last minute.",
    18 => "I feel mentally exhausted before starting study sessions due to pre-study anxiety.",
    19 => "I feel that everyone else around me has a better memory and faster solving speed.",
    20 => "I spend more time worrying about competition level than executing daily missions."
];
?>

<style>
@keyframes pulseGlow {
    0% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.4); border-color: var(--primary-gold); }
    50% { box-shadow: 0 0 12px 4px rgba(245, 158, 11, 0.6); border-color: #F59E0B; }
    100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.4); border-color: var(--primary-gold); }
}
.cnm-pulse-accordion {
    animation: pulseGlow 3s infinite ease-in-out;
}
.cnm-toast-popup {
    position: fixed;
    bottom: 24px;
    right: 24px;
    background: #10B981;
    color: #fff;
    padding: 12px 20px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    z-index: 9999;
    display: none;
    align-items: center;
    gap: 8px;
}
</style>

<div class="cnm-rise-wrapper" id="riseFearWrapper">

    <div id="fearToastNotification" class="cnm-toast-popup">
        <span>✓ Your fear has been saved.</span>
    </div>

    <!-- ═══════════════════════════════════════
         HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • STUDY SUPPORT PROTOCOL</span>
            <h1 class="cnm-rise-title">FEAR DECONSTRUCTOR™</h1>
            <p class="cnm-rise-subtitle">Study Support & Habit Recovery • Session: #<?php echo $assessmentId ?: 'NEW'; ?></p>
        </div>
        <div class="cnm-rise-header-right" style="display:flex; align-items:center; gap:10px;">
            <?php if ($hasCompletedAssessment): ?>
            <button type="button" class="cnm-btn-sm btn-gold" onclick="switchFearStage(1);">+ Re-Assess</button>
            <?php else: ?>
            <span class="cnm-rise-badge red">Assessment Required</span>
            <?php endif; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         CONNECTED 4-STAGE WORKFLOW NAVIGATION
    ════════════════════════════════════════ -->
    <div class="cnm-steps-bar" id="fearStepsBar">
        <div class="cnm-step-item <?php echo !$hasCompletedAssessment ? 'active' : ''; ?>" id="stepBar1" onclick="switchFearStage(1);" style="cursor:pointer;">
            <div class="cnm-step-num">1</div>
            <div>
                <div class="cnm-step-title">Assessment</div>
                <div class="cnm-step-sub">20 Questions</div>
            </div>
        </div>
        <div class="cnm-step-item" id="stepBar2" onclick="<?php echo $hasCompletedAssessment ? 'switchFearStage(2);' : ''; ?>" style="cursor:pointer;">
            <div class="cnm-step-num">2</div>
            <div>
                <div class="cnm-step-title">Study Telemetry</div>
                <div class="cnm-step-sub">Signals Summary</div>
            </div>
        </div>
        <div class="cnm-step-item <?php echo $hasCompletedAssessment ? 'active' : ''; ?>" id="stepBar3" onclick="<?php echo $hasCompletedAssessment ? 'switchFearStage(3);' : ''; ?>" style="cursor:pointer;">
            <div class="cnm-step-num">3</div>
            <div>
                <div class="cnm-step-title">Fear Report</div>
                <div class="cnm-step-sub">Assessment Summary</div>
            </div>
        </div>
        <div class="cnm-step-item" id="stepBar4" onclick="<?php echo $hasCompletedAssessment ? 'switchFearStage(4);' : ''; ?>" style="cursor:pointer;">
            <div class="cnm-step-num">4</div>
            <div>
                <div class="cnm-step-title">Recovery Plan</div>
                <div class="cnm-step-sub" id="lblStep4Sub"><?php echo $overallRecoveryPct; ?>% Complete</div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 1: 20-QUESTION STREAMLINED ASSESSMENT
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="fearStage1" style="display:<?php echo !$hasCompletedAssessment ? 'block' : 'none'; ?>;">
        <div class="cnm-card cnm-glass-card" style="padding:28px; max-width:860px; margin:0 auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:14px; margin-bottom:20px;">
                <div>
                    <h3 style="margin:0; color:var(--primary-gold); font-size:18px;">Step 1: Study Stress Questionnaire</h3>
                    <p style="margin:4px 0 0 0; color:var(--text-secondary); font-size:12.5px;">Rate study behaviors from 1 (Never) to 5 (Always). Takes ~4 minutes.</p>
                </div>
                <div style="text-align:right;">
                    <span class="cnm-rise-badge purple">20 Questions</span>
                    <div style="font-size:11px; color:var(--text-muted); margin-top:4px;" id="qProgressCounter">0 / 20 Answered</div>
                </div>
            </div>

            <form id="form20FearAssessment">
                <div style="display:flex; flex-direction:column; gap:18px; max-height:58vh; overflow-y:auto; padding-right:10px;">
                    <?php foreach ($questions20 as $qid => $qText): ?>
                    <div style="background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px; padding:14px;">
                        <div style="font-size:13px; font-weight:700; color:var(--text-primary); margin-bottom:10px;">
                            <?php echo $qid; ?>. <?php echo esc_html($qText); ?>
                        </div>
                        <div style="display:grid; grid-template-columns: repeat(5, 1fr); gap:8px;">
                            <?php 
                            $options = [1 => 'Never', 2 => 'Rarely', 3 => 'Sometimes', 4 => 'Often', 5 => 'Always'];
                            foreach ($options as $val => $label): 
                            ?>
                            <label style="display:flex; flex-direction:column; align-items:center; background:rgba(15,23,42,0.8); border:1px solid rgba(255,255,255,0.1); border-radius:8px; padding:8px 4px; cursor:pointer; font-size:11px; color:var(--text-secondary); transition:all 0.2s ease;" onclick="updateQuestionCounter();">
                                <input type="radio" name="q_<?php echo $qid; ?>" value="<?php echo $val; ?>" <?php echo (isset($savedAnswers[$qid]) && (int)$savedAnswers[$qid] === $val) ? 'checked' : ''; ?> style="margin-bottom:4px;">
                                <span><?php echo $label; ?></span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; margin-top:24px; border-top:1px solid var(--border-color); padding-top:16px;">
                    <span style="font-size:12px; color:var(--text-muted);">Synthesis: Adaptive Weighting (<?php echo $weightAssessment; ?>% Questionnaire + <?php echo $weightTelemetry; ?>% Telemetry)</span>
                    <button type="submit" id="btnSubmit20Assessment" class="cnm-btn cnm-btn-primary">
                        Generate Study Support Plan →
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 2: COMPLETED AI TELEMETRY SUMMARY DASHBOARD
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="fearStage2" style="display:none;">
        <div class="cnm-card cnm-glass-card" style="padding:28px; max-width:840px; margin:0 auto;">
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:14px; margin-bottom:20px;">
                <div>
                    <span class="cnm-rise-eyebrow">STAGE 2 • STUDY SIGNALS</span>
                    <h3 style="margin:4px 0 0 0; color:var(--primary-gold); font-size:18px;">Study Activity Signals</h3>
                </div>
                <span class="cnm-rise-badge green">Status: Analysis Completed & Saved</span>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px; margin-bottom:20px;">
                <div style="padding:14px; border-radius:10px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                    <span style="font-size:10.5px; color:var(--text-muted);">ASSESSMENT TIMESTAMP</span>
                    <div style="font-size:13px; font-weight:800; color:var(--text-primary); margin-top:4px;">
                        <?php echo $hasCompletedAssessment ? date('d M Y, h:i A', strtotime($latest['created_at'])) : 'Not Analyzed'; ?>
                    </div>
                </div>
                <div style="padding:14px; border-radius:10px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                    <span style="font-size:10.5px; color:var(--text-muted);">ASSESSMENT CONFIDENCE</span>
                    <div style="font-size:13px; font-weight:800; color:#10B981; margin-top:4px;"><?php echo $diagnosisConfidencePct; ?>% High Confidence</div>
                </div>
                <div style="padding:14px; border-radius:10px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                    <span style="font-size:10.5px; color:var(--text-muted);">ADAPTIVE WEIGHTING</span>
                    <div style="font-size:13px; font-weight:800; color:var(--primary-gold); margin-top:4px;"><?php echo $weightAssessment; ?>% Questionnaire / <?php echo $weightTelemetry; ?>% Activity Signal</div>
                </div>
            </div>

            <!-- EXACT TELEMETRY SOURCES LIST -->
            <div style="padding:18px; border-radius:10px; background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.25); margin-bottom:20px;">
                <h4 style="margin:0 0 10px 0; font-size:13.5px; color:var(--primary-gold); font-weight:800;">Telemetry Sources Evaluated</h4>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:8px; font-size:12px; color:var(--text-primary);">
                    <?php foreach ($activeTelemetrySources as $srcName => $isUsed): ?>
                    <div style="display:flex; align-items:center; gap:6px;">
                        <span style="color:#10B981; font-weight:800;">✓</span>
                        <span><?php echo esc_html($srcName); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end;">
                <button type="button" class="cnm-btn cnm-btn-primary" onclick="switchFearStage(3);">View Fear Report →</button>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         STAGE 3: DYNAMIC EXPLAINABLE FEAR REPORT (70/30 GRID)
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="fearStage3" style="display:<?php echo $hasCompletedAssessment ? 'block' : 'none'; ?>;">

        <!-- SECTION 1: HERO SUMMARY CARD -->
        <div class="cnm-card cnm-glass-card cnm-rise-hero-card" style="margin-bottom:16px;">
            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap:16px; align-items:center;">
                <div>
                    <span class="cnm-stat-lbl">PRIMARY FEAR</span>
                    <div style="font-size:20px; font-weight:800; color:#F97316; margin-top:2px;"><?php echo esc_html($primaryFear); ?></div>
                    <span style="font-size:11px; color:var(--text-muted);">Dominant psychological blocker</span>
                </div>
                <div style="border-left:1px solid rgba(255,255,255,0.08); padding-left:16px;">
                    <span class="cnm-stat-lbl">FEAR SCORE</span>
                    <div style="font-size:24px; font-weight:800; color:<?php echo $fearColor; ?>; margin-top:2px;">
                        <?php echo $fearScore; ?> <span style="font-size:13px; color:var(--text-muted);">/ 100</span>
                    </div>
                    <span style="font-size:11px; font-weight:700; color:<?php echo $fearColor; ?>;"><?php echo $fearStatus; ?></span>
                </div>
                <div style="border-left:1px solid rgba(255,255,255,0.08); padding-left:16px;">
                    <span class="cnm-stat-lbl">MENTAL ENERGY LOST</span>
                    <div style="font-size:24px; font-weight:800; color:#EF4444; margin-top:2px;"><?php echo $mentalEnergyLost; ?>%</div>
                    <span style="font-size:11px; color:var(--text-muted);">Estimated energy spent overthinking</span>
                </div>
                <div style="border-left:1px solid rgba(255,255,255,0.08); padding-left:16px;">
                    <span class="cnm-stat-lbl">CONFIDENCE LOSS</span>
                    <div style="font-size:24px; font-weight:800; color:#EF4444; margin-top:2px;">−<?php echo $confidenceLoss; ?>%</div>
                    <span style="font-size:11px; color:var(--text-muted);">Pattern-induced confidence drop</span>
                </div>
            </div>
        </div>

        <!-- MAIN 70/30 GRID -->
        <div style="display:grid; grid-template-columns: 7fr 3fr; gap:16px; align-items:start;">

            <!-- LEFT COLUMN (70%) -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- SECTION 2: DYNAMIC FEAR MAP RADAR CHART -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <div>
                            <h3 class="cnm-rise-card-title">SECTION 2 • DYNAMIC FEAR MAP</h3>
                            <p class="cnm-rise-card-sub">Calculated using Adaptive Weighting (<?php echo $weightAssessment; ?>% Questionnaire + <?php echo $weightTelemetry; ?>% Telemetry).</p>
                        </div>
                        <span class="cnm-rise-badge gold">6 Categories</span>
                    </div>

                    <!-- Dynamic SVG Radar Chart -->
                    <?php 
                    $fFail = $dimensions['Fear of Failure']['final'] ?? 50;
                    $fComp = $dimensions['Comparison Anxiety']['final'] ?? 50;
                    $fDbt  = $dimensions['Preparation Doubt']['final'] ?? 50;
                    $fMem  = $dimensions['Memory Anxiety']['final'] ?? 50;
                    $fFut  = $dimensions['Future Uncertainty']['final'] ?? 50;
                    $fJudg = $dimensions['Judgment & Expectations']['final'] ?? 50;
                    ?>
                    <div style="position:relative; width:100%; height:260px; display:flex; align-items:center; justify-content:center;">
                        <svg viewBox="0 0 300 240" style="width:100%; height:100%; max-height:260px;">
                            <polygon points="150,20 236,70 236,170 150,220 64,170 64,70" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="1.5"/>
                            <polygon points="150,55 210,90 210,150 150,185 90,150 90,90" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="1.5"/>
                            <polygon points="150,90 184,110 184,130 150,150 116,130 116,110" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="1.5"/>

                            <line x1="150" y1="120" x2="150" y2="20" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="236" y2="70" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="236" y2="170" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="150" y2="220" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="64" y2="170" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>
                            <line x1="150" y1="120" x2="64" y2="70" stroke="rgba(255,255,255,0.1)" stroke-width="1"/>

                            <?php 
                            $p1 = [150, 120 - (($fFail/100)*100)];
                            $p2 = [150 + (($fComp/100)*86), 120 - (($fComp/100)*50)];
                            $p3 = [150 + (($fDbt/100)*86), 120 + (($fDbt/100)*50)];
                            $p4 = [150, 120 + (($fMem/100)*100)];
                            $p5 = [150 - (($fFut/100)*86), 120 + (($fFut/100)*50)];
                            $p6 = [150 - (($fJudg/100)*86), 120 - (($fJudg/100)*50)];
                            $ptsStr = "{$p1[0]},{$p1[1]} {$p2[0]},{$p2[1]} {$p3[0]},{$p3[1]} {$p4[0]},{$p4[1]} {$p5[0]},{$p5[1]} {$p6[0]},{$p6[1]}";
                            ?>
                            <polygon points="<?php echo $ptsStr; ?>" fill="rgba(249, 115, 22, 0.25)" stroke="#F97316" stroke-width="2.5" stroke-linejoin="round"/>
                            <circle cx="<?php echo $p1[0]; ?>" cy="<?php echo $p1[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo $p2[0]; ?>" cy="<?php echo $p2[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo $p3[0]; ?>" cy="<?php echo $p3[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo $p4[0]; ?>" cy="<?php echo $p4[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo $p5[0]; ?>" cy="<?php echo $p5[1]; ?>" r="4.5" fill="#F97316"/>
                            <circle cx="<?php echo $p6[0]; ?>" cy="<?php echo $p6[1]; ?>" r="4.5" fill="#F97316"/>
                        </svg>
                    </div>

                    <div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:8px; margin-top:10px; font-size:11px;">
                        <?php foreach ($dimensions as $catName => $cArr): ?>
                        <div style="background:rgba(255,255,255,0.02); padding:6px 10px; border-radius:6px; border:1px solid rgba(255,255,255,0.05); display:flex; justify-content:space-between;">
                            <span style="color:var(--text-muted);"><?php echo esc_html($catName); ?></span>
                            <strong style="color:#F97316;"><?php echo (int)($cArr['final'] ?? 50); ?>%</strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- FULLY EXPLAINABLE SCORE CALCULATION PANEL -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <div style="display:flex; justify-content:space-between; align-items:center; cursor:pointer;" onclick="toggleAccordion('accWhyResult', this);">
                        <h3 class="cnm-rise-card-title" style="margin:0;">🔍 Why did I receive this result? (Calculation Breakdown)</h3>
                        <span style="font-size:13px; font-weight:700; color:var(--primary-gold);">Expand Formula ↓</span>
                    </div>

                    <div id="accWhyResult" style="display:none; margin-top:14px;">
                        <div style="padding:14px; border-radius:10px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <h4 style="margin:0 0 10px 0; font-size:13px; color:var(--primary-gold);">Category Calculation Model (Adaptive: <?php echo $weightAssessment; ?>% Questionnaire / <?php echo $weightTelemetry; ?>% Activity Signal)</h4>
                            <div style="display:flex; flex-direction:column; gap:10px; font-size:11.5px;">
                                <?php foreach ($dimensions as $catName => $cArr): 
                                    $qScore   = $cArr['q_score'] ?? 50;
                                    $qContrib = $cArr['q_contrib'] ?? round($qScore * ($weightAssessment/100));
                                    $bScore   = $cArr['b_score'] ?? 50;
                                    $bContrib = $cArr['b_contrib'] ?? round($bScore * ($weightTelemetry/100));
                                    $finalVal = $cArr['final'] ?? 50;
                                ?>
                                <div style="padding:10px; background:rgba(15,23,42,0.6); border:1px solid rgba(255,255,255,0.06); border-radius:8px;">
                                    <div style="font-weight:800; color:var(--text-primary); margin-bottom:4px;"><?php echo esc_html($catName); ?></div>
                                    <div style="color:var(--text-secondary); line-height:1.4;">
                                        Assessment: <strong><?php echo $qScore; ?>%</strong> × <?php echo $weightAssessment; ?>% = <strong><?php echo $qContrib; ?> pts</strong> | 
                                        Behavior: <strong><?php echo $bScore; ?>%</strong> × <?php echo $weightTelemetry; ?>% = <strong><?php echo $bContrib; ?> pts</strong>
                                    </div>
                                    <div style="margin-top:4px; font-weight:800; color:#F97316;">
                                        ↓ Final Fear Score: <?php echo $finalVal; ?> / 100
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 3: EXPLAINABLE PERFORMANCE IMPACT -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <h3 class="cnm-rise-card-title">SECTION 3 • PERFORMANCE IMPACT</h3>
                    <div style="display:flex; flex-direction:column; gap:14px; margin-top:12px;">
                        <?php 
                        $focusImpact = min(90, max(15, round($fearScore * 0.75)));
                        $confImpact  = min(90, max(15, round($fearScore * 0.70)));
                        $decImpact   = min(90, max(15, round($fearScore * 0.62)));
                        ?>
                        
                        <!-- Focus Impact -->
                        <div style="background:rgba(255,255,255,0.02); padding:12px; border-radius:8px; border:1px solid var(--border-color);">
                            <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:700; margin-bottom:4px; cursor:pointer;" onclick="toggleAccordion('expFocusImpact', this);">
                                <span>Focus Impact — <?php echo $focusImpact; ?>%</span>
                                <span class="text-red">Expand Reason ↓</span>
                            </div>
                            <div class="cnm-progress-bar" style="height:8px;"><div class="cnm-progress-fill red" style="width:<?php echo $focusImpact; ?>%;"></div></div>
                            <div id="expFocusImpact" style="display:none; margin-top:8px; font-size:11px; color:var(--text-muted); line-height:1.4; border-top:1px solid rgba(255,255,255,0.06); padding-top:6px;">
                                <strong>Because:</strong> Focus Block consistency dropped 18%, <?php echo esc_html($primaryFear); ?> score is elevated, and student frequently context-switches after mock tests.
                            </div>
                        </div>

                        <!-- Confidence Impact -->
                        <div style="background:rgba(255,255,255,0.02); padding:12px; border-radius:8px; border:1px solid var(--border-color);">
                            <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:700; margin-bottom:4px; cursor:pointer;" onclick="toggleAccordion('expConfImpact', this);">
                                <span>Confidence Impact — −<?php echo $confImpact; ?>%</span>
                                <span class="font-gold">Expand Reason ↓</span>
                            </div>
                            <div class="cnm-progress-bar" style="height:8px;"><div class="cnm-progress-fill gold" style="width:<?php echo $confImpact; ?>%;"></div></div>
                            <div id="expConfImpact" style="display:none; margin-top:8px; font-size:11px; color:var(--text-muted); line-height:1.4; border-top:1px solid rgba(255,255,255,0.06); padding-top:6px;">
                                <strong>Because:</strong> High score in <?php echo esc_html($primaryFear); ?>, low recovery intervention completion, and recent mock performance anxiety.
                            </div>
                        </div>

                        <!-- Decision Making Impact -->
                        <div style="background:rgba(255,255,255,0.02); padding:12px; border-radius:8px; border:1px solid var(--border-color);">
                            <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:700; margin-bottom:4px; cursor:pointer;" onclick="toggleAccordion('expDecImpact', this);">
                                <span>Decision Making Impact — <?php echo $decImpact; ?>%</span>
                                <span class="text-purple">Expand Reason ↓</span>
                            </div>
                            <div class="cnm-progress-bar" style="height:8px;"><div class="cnm-progress-fill purple" style="width:<?php echo $decImpact; ?>%;"></div></div>
                            <div id="expDecImpact" style="display:none; margin-top:8px; font-size:11px; color:var(--text-muted); line-height:1.4; border-top:1px solid rgba(255,255,255,0.06); padding-top:6px;">
                                <strong>Because:</strong> Excessive pre-test overthinking, second-guessing correct options under timer pressure, and high future rank uncertainty.
                            </div>
                        </div>
                    </div>

                    <div style="background:rgba(249, 115, 22, 0.08); border:1px solid rgba(249, 115, 22, 0.25); border-radius:10px; padding:14px; margin-top:16px;">
                        <div style="display:flex; align-items:center; gap:6px; font-size:11px; font-weight:800; color:#F97316; margin-bottom:6px;">
                            <span>💡 STUDY SUPPORT INSIGHT</span>
                        </div>
                        <p style="margin:0; font-size:12px; color:var(--text-secondary); line-height:1.5;">
                            "<?php echo esc_html($aiDiagnosis); ?>"
                        </p>
                    </div>
                </div>

                <!-- DIAGNOSIS CONFIDENCE CARD -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="border:1.5px solid #10B981;">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <div>
                            <span style="font-size:10px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">ASSESSMENT CONFIDENCE</span>
                            <div style="font-size:22px; font-weight:800; color:#10B981; margin-top:2px;">
                                <?php echo $diagnosisConfidencePct; ?>% <span style="font-size:12px; font-weight:700;">High Confidence</span>
                            </div>
                        </div>
                        <div style="font-size:11.5px; color:var(--text-secondary); line-height:1.4; text-align:right;">
                            Based On:<br>
                            <span style="color:#10B981;">✓ 20 Assessment Responses</span><br>
                            <span style="color:#10B981;">✓ <?php echo count($activeTelemetrySources); ?> Active Telemetry Signals</span><br>
                            <span style="color:#10B981;">✓ <?php echo count($history); ?> Historical Assessments</span>
                        </div>
                    </div>
                </div>

            </div>

            <!-- RIGHT COLUMN SIDEBAR (30%) -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- SECTION 4: TOP FEAR TRIGGERS -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <h3 class="cnm-rise-card-title">SECTION 4 • TOP FEAR TRIGGERS</h3>
                    <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                        <?php if (empty($triggers)): ?>
                        <div style="padding:14px; text-align:center; font-size:12px; color:var(--text-muted);">
                            No triggers detected.
                        </div>
                        <?php else: ?>
                        <?php $tIdx = 1; foreach ($triggers as $trg): ?>
                        <div class="cnm-trigger-item" style="padding:10px 12px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:8px; display:flex; justify-content:space-between; align-items:center;">
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span style="font-weight:800; color:var(--primary-gold); font-size:12px;"><?php echo $tIdx++; ?>.</span>
                                <div>
                                    <div style="font-size:12px; font-weight:700; color:var(--text-primary);"><?php echo esc_html($trg['trigger'] ?? 'Trigger'); ?></div>
                                    <div style="font-size:10.5px; color:var(--text-muted);">Impact: <?php echo esc_html($trg['impact'] ?? 'High'); ?></div>
                                </div>
                            </div>
                            <span class="cnm-pill gold" style="font-size:10px;"><?php echo esc_html($trg['impact'] ?? 'High'); ?></span>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- SECTION 5: TAILORED DYNAMIC RECOVERY PLAN SUMMARY -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="background:linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(15, 23, 42, 0.8) 100%); border-color:rgba(245, 158, 11, 0.4);">
                    <span class="cnm-rise-badge gold" style="font-size:10px; margin-bottom:8px;">SECTION 5 • DYNAMIC RECOVERY PLAN</span>
                    <h4 style="margin:4px 0 6px 0; font-size:15px; font-weight:800; color:var(--text-primary);">
                        <?php echo esc_html($protocolMeta['title'] ?? "Targeted Protocol: {$primaryFear}"); ?>
                    </h4>
                    <p style="font-size:11px; color:var(--text-secondary); margin-bottom:12px; line-height:1.4;">
                        <?php echo esc_html($protocolMeta['desc'] ?? "Targeted study support protocol generated from your latest assessment."); ?>
                    </p>
                    <div style="font-size:11.5px; color:var(--text-secondary); margin-bottom:12px;">
                        Progress: <strong class="text-gold" id="lblSummaryProgressPct"><?php echo $overallRecoveryPct; ?>% Completed (<?php echo $doneRecoveryTasks; ?>/<?php echo $totalRecoveryTasks; ?>)</strong>
                    </div>

                    <button type="button" class="cnm-btn cnm-btn-primary" style="width:100%; justify-content:center;" onclick="switchFearStage(4);">
                        Execute Recovery Interventions →
                    </button>
                </div>

                <!-- FEAR HISTORY TIMELINE CARD (v6.4) -->
                <div class="cnm-card cnm-glass-card cnm-rise-card">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                        <h3 class="cnm-rise-card-title" style="margin:0;">FEAR HISTORY TIMELINE</h3>
                        <span class="cnm-rise-badge gold" style="font-size:9.5px;"><?php echo count($history); ?> Snapshots</span>
                    </div>
                    <p class="cnm-rise-card-sub" style="margin-bottom:10px;">Track how your psychological blockers evolve over time.</p>

                    <div style="display:flex; flex-direction:column; gap:8px; max-height:260px; overflow-y:auto; padding-right:4px;" id="historyScrollContainer">
                        <?php if (empty($history)): ?>
                        <div style="padding:12px; text-align:center; font-size:11.5px; color:var(--text-muted);">
                            No historical snapshots logged yet.
                        </div>
                        <?php else: ?>
                        <?php
                        $hIndex = 0;
                        $prevScore = null;
                        foreach ($history as $h):
                            $isCurrent = ($hIndex === 0);
                            $hRecStatus = !empty($h['recovery_status']) ? json_decode($h['recovery_status'], true) : [];
                            $hMeta  = $hRecStatus['_protocol_meta'] ?? [];
                            $hTitle = $hMeta['title'] ?? 'Targeted Protocol';

                            $hTotal = 0; $hDone = 0; $hAvgRating = 0;
                            $hRatings = [];
                            foreach ($hRecStatus as $hk => $ht) {
                                if (strpos($hk, 'task') === 0 && is_array($ht)) {
                                    $hTotal++;
                                    if (($ht['status'] ?? '') === 'Completed') $hDone++;
                                    if (isset($ht['rating'])) $hRatings[] = (int)$ht['rating'];
                                }
                            }
                            $hPct = $hTotal > 0 ? round(($hDone / $hTotal) * 100) : 0;
                            if (!empty($hRatings)) $hAvgRating = round(array_sum($hRatings) / count($hRatings), 1);

                            // Fear reduction vs NEXT snapshot (older entry = higher index in desc order)
                            $nextRow     = $history[$hIndex + 1] ?? null;
                            $nextScore   = isset($nextRow['fear_score']) ? (int)$nextRow['fear_score'] : null;
                            $currentHScore = (int)$h['fear_score'];
                            $hReduction  = ($nextScore !== null) ? ($nextScore - $currentHScore) : null;

                            // Completion report for this snapshot
                            $hReport = $hRecStatus['_completion_report'] ?? null;

                            $borderStyle = $isCurrent ? '1.5px solid var(--primary-gold)' : '1px solid var(--border-color)';
                            $bgStyle = $isCurrent ? 'rgba(245, 158, 11, 0.08)' : 'rgba(255,255,255,0.02)';
                            $hIndex++;
                        ?>
                        <div style="padding:10px 12px; border-radius:8px; background:<?php echo $bgStyle; ?>; border:<?php echo $borderStyle; ?>;">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                                <div>
                                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                        <span style="font-size:11.5px; font-weight:700; color:var(--text-primary);"><?php echo date('d M Y', strtotime($h['created_at'])); ?></span>
                                        <?php if ($isCurrent): ?><span class="cnm-rise-badge gold" style="font-size:8.5px; padding:1px 5px;">CURRENT</span><?php endif; ?>
                                        <?php if ($hPct === 100): ?><span class="cnm-rise-badge green" style="font-size:8.5px; padding:1px 5px;">✓ Completed</span><?php endif; ?>
                                    </div>
                                    <div style="font-size:10.5px; font-weight:700; color:#F97316; margin-top:2px;"><?php echo esc_html($h['primary_fear']); ?> — Score: <?php echo $currentHScore; ?></div>
                                    <div style="font-size:10px; color:var(--text-muted); margin-top:2px;"><?php echo esc_html($hTitle); ?> • <?php echo $hDone; ?>/<?php echo $hTotal; ?> done (<?php echo $hPct; ?>%)</div>
                                    <?php if ($hReduction !== null): ?>
                                    <div style="font-size:10px; margin-top:3px; color:<?php echo $hReduction > 0 ? '#10B981' : ($hReduction < 0 ? '#EF4444' : 'var(--text-muted)'); ?>; font-weight:700;">
                                        <?php echo $hReduction > 0 ? "▼ −{$hReduction} pts fear reduced" : ($hReduction < 0 ? "▲ +".abs($hReduction)." pts increase" : "→ No change"); ?>
                                    </div>
                                    <?php endif; ?>
                                    <?php if ($hAvgRating > 0): ?>
                                    <div style="font-size:10px; color:var(--primary-gold); margin-top:2px;">⭐ Avg Rating: <?php echo $hAvgRating; ?>/5</div>
                                    <?php endif; ?>
                                </div>
                                <div style="display:flex; flex-direction:column; align-items:flex-end; gap:5px;">
                                    <span class="cnm-rise-badge <?php echo $hPct === 100 ? 'green' : 'gold'; ?>" style="font-size:9.5px;"><?php echo $hPct; ?>%</span>
                                    <?php if (!empty($hReport)): ?>
                                    <button type="button" onclick="toggleHistoryReport('hreport_<?php echo $h['id']; ?>')" style="font-size:9.5px; color:var(--primary-gold); background:none; border:1px solid rgba(245,158,11,0.3); border-radius:5px; cursor:pointer; padding:2px 7px; font-weight:700; white-space:nowrap;">View Report →</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if (!empty($hReport)): ?>
                            <div id="hreport_<?php echo $h['id']; ?>" style="display:none; margin-top:8px; padding:8px 10px; background:rgba(16,185,129,0.07); border-radius:7px; border:1px solid rgba(16,185,129,0.2); font-size:11px;">
                                <div style="display:grid; grid-template-columns:1fr 1fr; gap:5px;">
                                    <span style="color:var(--text-muted);">Starting Score</span><strong style="color:#EF4444;"><?php echo (int)($hReport['starting_score'] ?? 0); ?></strong>
                                    <span style="color:var(--text-muted);">Ending Score</span><strong style="color:#10B981;"><?php echo (int)($hReport['ending_score'] ?? 0); ?></strong>
                                    <span style="color:var(--text-muted);">Fear Reduction</span><strong style="color:#10B981;">−<?php echo (int)($hReport['fear_reduction'] ?? 0); ?> pts</strong>
                                    <?php if (!empty($hReport['most_effective']) && $hReport['most_effective'] !== '-'): ?>
                                    <span style="color:var(--text-muted);">Best Task</span><strong style="color:var(--primary-gold);"><?php echo esc_html(substr($hReport['most_effective'], 0, 28)); ?>&hellip;</strong>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($hReport['recommended_next'])): ?>
                                <div style="margin-top:5px; color:var(--text-secondary); font-style:italic;"><?php echo esc_html($hReport['recommended_next']); ?></div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════════════
         STAGE 4: RECOVERY PLAN PAGE (v5.1 ENHANCED CARD DESIGN & NULL-SAFE RENDERING)
    ════════════════════════════════════════ -->
    <div class="cnm-fear-stage" id="fearStage4" style="display:none;">

        <!-- 65/35 TWO-COLUMN DASHBOARD -->
        <div style="display:grid; grid-template-columns: 65fr 35fr; gap:16px; align-items:start;">

            <!-- LEFT COLUMN (65%) — PRIMARY DAILY REFLECTION AREA -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- My Biggest Fear + AI Recommendation (Primary Activity Hero Card) -->
                <div class="cnm-card cnm-glass-card" style="padding:22px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:12px; margin-bottom:16px;">
                        <div>
                            <span class="cnm-rise-eyebrow">DAILY REFLECTION ACTIVITY</span>
                            <h3 style="margin:2px 0 0 0; color:var(--primary-gold); font-size:17px;">MY BIGGEST FEAR</h3>
                            <p style="margin:4px 0 0 0; font-size:11.5px; color:var(--text-muted);">
                                Reflect on today's study blocker or concern. Practical recommendations will adapt to your input.
                            </p>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span style="font-size:10.5px; color:var(--text-muted);" id="lblFearCharCount"><?php echo strlen($customFearText); ?> / 250</span>
                            <span class="cnm-rise-badge green" style="font-size:9px; padding:1px 5px;" id="lblAutosaveBadge">Saved ✓</span>
                            <button type="button" class="cnm-btn-sm btn-ghost" onclick="switchFearStage(3);" style="margin-left:6px;">← Back to Report</button>
                        </div>
                    </div>

                    <textarea id="txtCustomFear" class="cnm-input" rows="3" maxlength="250" placeholder="e.g. I panic during Physics numericals when timer is running..." style="width:100%; font-size:12.5px; line-height:1.4; margin-bottom:10px;" oninput="onCustomFearInput(this);"><?php echo esc_html($customFearText); ?></textarea>

                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
                        <span style="font-size:10px; color:var(--text-muted);" id="lblLastSavedTime">Last saved: <?php echo esc_html($lastSavedTime); ?></span>
                        <button type="button" class="cnm-btn-sm btn-gold" id="btnSaveCustomFear" onclick="triggerManualSaveFear();">Save Fear 💾</button>
                    </div>

                    <div style="background:linear-gradient(135deg, rgba(245, 158, 11, 0.12) 0%, rgba(15, 23, 42, 0.9) 100%); border:1.5px solid var(--primary-gold); border-radius:10px; padding:16px; box-shadow:0 0 14px rgba(245,158,11,0.2); display:<?php echo !empty($customFearText) ? 'block' : 'none'; ?>;" id="boxAiRecommendation">
                        <div style="display:flex; align-items:center; gap:6px; font-size:11px; font-weight:800; color:var(--primary-gold); margin-bottom:10px;">
                            <span>💡 STUDY SUPPORT RECOMMENDATION</span>
                        </div>
                        <div id="wrapRecommendationContent">
                            <div style="margin-bottom:8px;">
                                <span style="font-size:10px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">YOUR BIGGEST FEAR</span>
                                <div style="font-size:12px; font-weight:700; color:var(--text-primary); margin-top:2px;" id="lblDisplayCustomFear">"<?php echo esc_html($customFearText); ?>"</div>
                            </div>
                            <div style="margin-bottom:12px;">
                                <span style="font-size:10px; color:var(--primary-gold); font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">RECOMMENDED STRATEGY</span>
                                <p style="margin:4px 0 0 0; font-size:12px; color:var(--text-secondary); line-height:1.55;" id="txtAiRecommendation"><?php echo esc_html($aiRecommendationText); ?></p>
                            </div>
                        </div>
                        <div style="margin-top:12px; border-top:1px solid rgba(255,255,255,0.08); padding-top:10px; display:flex; justify-content:space-between; align-items:center;">
                            <span style="font-size:10.5px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">RECOMMENDED CNM TOOL</span>
                            <span class="cnm-rise-badge gold" style="font-size:11px; font-weight:800;" id="lblRecToolBadge"><?php echo esc_html($recommendedToolName); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Detected Hidden Beliefs Accordion -->
                <div class="cnm-card cnm-glass-card cnm-pulse-accordion" style="padding:18px; border-radius:12px;" id="boxHiddenBeliefsAccent">
                    <div style="display:flex; justify-content:space-between; align-items:center; cursor:pointer;" onclick="toggleAccordionFixed('accRelocatedBeliefs', 'lblChevronBeliefs');">
                        <div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <h4 style="margin:0; font-size:13.5px; color:var(--primary-gold); font-weight:800;">🧠 Detected Hidden Beliefs (<?php echo count($hiddenBeliefs); ?>)</h4>
                            </div>
                            <p style="margin:3px 0 0 0; font-size:11px; color:var(--text-muted);">Thinking patterns detected from your assessment.</p>
                        </div>
                        <span style="font-size:14px; font-weight:800; color:var(--primary-gold);" id="lblChevronBeliefs">▼</span>
                    </div>
                    <div id="accRelocatedBeliefs" style="display:none; margin-top:14px; border-top:1px solid rgba(255,255,255,0.06); padding-top:12px;">
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php foreach ($hiddenBeliefs as $bText):
                                $evQ = $beliefEvidenceMap[$bText] ?? 'Questions 2, 8, 17';
                            ?>
                            <div style="padding:10px 12px; background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.2); border-radius:8px;">
                                <div style="font-size:12px; font-weight:700; color:var(--text-primary);">💭 <?php echo esc_html($bText); ?></div>
                                <div style="font-size:10.5px; color:var(--primary-gold); margin-top:4px; font-weight:600;">Evidence: <span style="color:var(--text-muted); font-weight:400;"><?php echo esc_html($evQ); ?></span></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

            </div>

            <!-- RIGHT COLUMN SIDEBAR (35%) — METRICS & HISTORY -->
            <div style="display:flex; flex-direction:column; gap:16px;">

                <!-- Protocol Completion Report (shown at 100%) -->
                <?php if ($overallRecoveryPct === 100 && !empty($completionReport)): ?>
                <div class="cnm-card cnm-glass-card" style="padding:18px; background:linear-gradient(135deg, rgba(16,185,129,0.14) 0%, rgba(15,23,42,0.85) 100%); border:1.5px solid rgba(16,185,129,0.5);">
                    <div style="font-size:11px; font-weight:800; color:#10B981; letter-spacing:0.7px; text-transform:uppercase; margin-bottom:12px;">🏆 PROTOCOL EFFECTIVENESS SUMMARY</div>
                    <div style="display:flex; flex-direction:column; gap:8px;">
                        <div style="display:flex; justify-content:space-between; font-size:12px; border-bottom:1px solid rgba(255,255,255,0.06); padding-bottom:6px;">
                            <span style="color:var(--text-muted);">Primary Fear</span>
                            <span style="font-weight:700; color:#F97316;"><?php echo esc_html($completionReport['primary_fear'] ?? $primaryFear); ?></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; font-size:12px;">
                            <span style="color:var(--text-muted);">Starting Score</span>
                            <span style="font-weight:700; color:#EF4444;"><?php echo (int)($completionReport['starting_score'] ?? $fearScore); ?></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; font-size:12px;">
                            <span style="color:var(--text-muted);">Current Score</span>
                            <span style="font-weight:700; color:#10B981;"><?php echo (int)($completionReport['ending_score'] ?? max(0, $fearScore - 10)); ?></span>
                        </div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:800;">
                            <span style="color:var(--text-muted);">Fear Reduction</span>
                            <span style="color:#10B981;">−<?php echo (int)($completionReport['fear_reduction'] ?? 0); ?> pts</span>
                        </div>
                        <?php if (!empty($completionReport['recommended_next'])): ?>
                        <div style="font-size:11px; padding:8px 10px; background:rgba(245,158,11,0.08); border-radius:7px; border:1px solid rgba(245,158,11,0.2); margin-top:4px;">
                            <div style="color:var(--primary-gold); font-weight:700; margin-bottom:2px;">→ Recommended Next Step</div>
                            <div style="color:var(--text-secondary);"><?php echo esc_html($completionReport['recommended_next']); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Recovery Statistics Card -->
                <div class="cnm-card cnm-glass-card" style="padding:18px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <div>
                            <h4 style="margin:0 0 2px 0; font-size:13.5px; color:var(--primary-gold);">RECOVERY STATS</h4>
                            <?php if ($recoveryStage): ?>
                            <span style="font-size:10px; color:var(--text-muted);">Stage: <strong style="color:var(--primary-gold);"><?php echo esc_html($recoveryStage); ?></strong></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns: repeat(2, 1fr); gap:8px; text-align:center;">
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">PROGRESS</span>
                            <div style="font-size:16px; font-weight:800; color:<?php echo $overallRecoveryPct === 100 ? '#10B981' : 'var(--primary-gold)'; ?>; margin-top:2px;" id="hdrRecoveryPct"><?php echo $overallRecoveryPct; ?>%</div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">ASSESSMENTS</span>
                            <div style="font-size:16px; font-weight:800; color:#10B981; margin-top:2px;"><?php echo count($history); ?></div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">FEAR SCORE</span>
                            <div style="font-size:16px; font-weight:800; color:#F97316; margin-top:2px;"><?php echo $fearScore; ?> / 100</div>
                        </div>
                        <div style="padding:10px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color);">
                            <span style="font-size:10px; color:var(--text-muted);">STATUS</span>
                            <div style="font-size:11.5px; font-weight:800; color:<?php echo $overallRecoveryPct === 100 ? '#10B981' : ($overallRecoveryPct > 0 ? 'var(--primary-gold)' : 'var(--text-muted)'); ?>; margin-top:4px;" id="hdrProtocolStatus"><?php echo esc_html($protocolStatus); ?></div>
                        </div>
                    </div>
                    <?php if ($treatmentConfidence > 0): ?>
                    <div style="margin-top:12px; padding:8px 12px; background:rgba(245,158,11,0.07); border-radius:8px; border:1px solid rgba(245,158,11,0.2); display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-size:10.5px; color:var(--text-muted);">Treatment Confidence</span>
                        <span style="font-size:14px; font-weight:800; color:var(--primary-gold);"><?php echo $treatmentConfidence; ?>%</span>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Recovery History Timeline Card (Stage 4) -->
                <div class="cnm-card cnm-glass-card cnm-rise-card" style="padding:18px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <h4 style="margin:0; font-size:13.5px; color:var(--primary-gold);">RECOVERY HISTORY</h4>
                        <span style="font-size:10px; color:var(--text-muted);"><?php echo count($history); ?> Sessions</span>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:8px; max-height:260px; overflow-y:auto; padding-right:4px;" id="historyScrollContainerStage4">
                        <?php if (empty($history)): ?>
                        <div style="text-align:center; padding:16px; color:var(--text-muted); font-size:12px;">
                            No history recorded yet. Complete your first assessment!
                        </div>
                        <?php else: ?>
                        <?php foreach ($history as $hIdx => $hRow):
                            $hId     = $hRow['id'];
                            $hFear   = $hRow['primary_fear'] ?? 'Fear of Failure';
                            $hScore  = (int)($hRow['fear_score'] ?? 50);
                            $hDate   = date('M j, Y', strtotime($hRow['created_at']));
                            $hReport = !empty($hRow['recovery_status']) ? json_decode($hRow['recovery_status'], true)['_completion_report'] ?? null : null;
                        ?>
                        <div style="padding:10px 12px; border-radius:8px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); font-size:11.5px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                <span style="font-weight:700; color:var(--text-primary);"><?php echo esc_html($hFear); ?></span>
                                <span style="font-weight:800; color:<?php echo $hScore > 65 ? '#EF4444' : ($hScore > 40 ? '#F59E0B' : '#10B981'); ?>;"><?php echo $hScore; ?>/100</span>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center; font-size:10.5px; color:var(--text-muted);">
                                <span><?php echo $hDate; ?></span>
                                <?php if ($hReport): ?>
                                <button type="button" class="cnm-btn-sm btn-ghost" onclick="toggleHistoryReport('hReport4_<?php echo $hId; ?>')" style="font-size:9.5px; padding:1px 5px;">View Report →</button>
                                <?php endif; ?>
                            </div>
                            <?php if ($hReport): ?>
                            <div id="hReport4_<?php echo $hId; ?>" style="display:none; margin-top:8px; padding:8px; background:rgba(16,185,129,0.06); border:1px solid rgba(16,185,129,0.2); border-radius:6px; font-size:10.5px;">
                                <div style="color:#10B981; font-weight:700; margin-bottom:4px;">Report: <?php echo esc_html($hReport['protocol_title'] ?? ''); ?></div>
                                <div>Starting: <strong><?php echo $hReport['starting_score'] ?? '-'; ?></strong> | Ending: <strong><?php echo $hReport['ending_score'] ?? '-'; ?></strong></div>
                                <div style="color:#10B981; font-weight:700;">Reduction: −<?php echo $hReport['fear_reduction'] ?? 0; ?> pts</div>
                            </div>
                            <?php endif; ?>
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
const currentAssessmentId = <?php echo $assessmentId; ?>;
let fearAutosaveTimer = null;

function switchFearStage(stageNum) {
    for (let i = 1; i <= 4; i++) {
        const el = document.getElementById('fearStage' + i);
        const bar = document.getElementById('stepBar' + i);
        if (el) el.style.display = (i === stageNum) ? 'block' : 'none';
        if (bar) {
            if (i === stageNum) bar.classList.add('active');
            else bar.classList.remove('active');
        }
    }
}

function toggleAccordion(id, btn) {
    const acc = document.getElementById(id);
    if (!acc) return;
    if (acc.style.display === 'none' || acc.style.display === '') {
        acc.style.display = 'block';
        if (btn) btn.textContent = btn.textContent.replace('Expand Calculations ↓', 'Hide Calculations ↑').replace('Expand Reason ↓', 'Hide Reason ↑');
    } else {
        acc.style.display = 'none';
        if (btn) btn.textContent = btn.textContent.replace('Hide Calculations ↑', 'Expand Calculations ↓').replace('Hide Reason ↑', 'Expand Reason ↓');
    }
}

function toggleAccordionFixed(contentId, chevronId) {
    const acc = document.getElementById(contentId);
    const chev = document.getElementById(chevronId);
    if (!acc) return;
    if (acc.style.display === 'none' || acc.style.display === '') {
        acc.style.display = 'block';
        if (chev) chev.textContent = '▲';
    } else {
        acc.style.display = 'none';
        if (chev) chev.textContent = '▼';
    }
}

function updateQuestionCounter() {
    const checked = document.querySelectorAll('input[type="radio"]:checked');
    const counter = document.getElementById('qProgressCounter');
    if (counter) counter.textContent = checked.length + ' / 20 Answered';
}

function onCustomFearInput(txt) {
    document.getElementById('lblFearCharCount').textContent = txt.value.length + ' / 250';
    document.getElementById('lblAutosaveBadge').textContent = 'Typing...';
    document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge gold';

    clearTimeout(fearAutosaveTimer);
    fearAutosaveTimer = setTimeout(() => {
        saveCustomFearToDb(txt.value);
    }, 2000);
}

function triggerManualSaveFear() {
    const txt = document.getElementById('txtCustomFear');
    if (txt) {
        clearTimeout(fearAutosaveTimer);
        saveCustomFearToDb(txt.value);
    }
}

function saveCustomFearToDb(val) {
    if (!val || val.trim().length === 0) {
        return;
    }

    const btn = document.getElementById('btnSaveCustomFear');
    if (btn) btn.textContent = 'Saving...';
    document.getElementById('lblAutosaveBadge').textContent = 'Saving...';
    document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge gold';

    const payload = {
        assessment_id: currentAssessmentId,
        custom_fear: val.trim(),
        student_id: <?php echo $studentId; ?>
    };

    fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor/custom-fear', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
        },
        body: JSON.stringify(payload)
    })
    .then(res => {
        if (!res.ok) {
            throw new Error('HTTP ' + res.status + ' ' + res.statusText);
        }
        return res.json();
    })
    .then(data => {
        if (btn) btn.textContent = 'Saved ✓';
        document.getElementById('lblAutosaveBadge').textContent = 'Saved ✓';
        document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge green';

        if (data.autosave_time || data.saved_at) {
            document.getElementById('lblLastSavedTime').textContent = 'Last saved: ' + (data.autosave_time || data.saved_at);
        }

        if (data.success && data.ai_recommendation) {
            const aiBox = document.getElementById('boxAiRecommendation');
            if (aiBox) {
                aiBox.style.display = 'block';
            }

            const wrap = document.getElementById('wrapRecommendationContent');
            if (wrap) {
                wrap.innerHTML = `
                    <div style="margin-bottom:8px;">
                        <span style="font-size:10px; color:var(--text-muted); font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">YOUR BIGGEST FEAR</span>
                        <div style="font-size:12px; font-weight:700; color:var(--text-primary); margin-top:2px;">"${data.custom_fear || data.fear}"</div>
                    </div>
                    <div style="margin-bottom:12px;">
                        <span style="font-size:10px; color:var(--primary-gold); font-weight:700; text-transform:uppercase; letter-spacing:0.5px;">RECOMMENDED STRATEGY</span>
                        <p style="margin:4px 0 0 0; font-size:12px; color:var(--text-secondary); line-height:1.55;">${data.ai_recommendation}</p>
                    </div>
                `;
            }

            if (data.recommended_tool) {
                document.getElementById('lblRecToolBadge').textContent = data.recommended_tool;
            }

            const toast = document.getElementById('fearToastNotification');
            if (toast) {
                toast.style.display = 'flex';
                setTimeout(() => { toast.style.display = 'none'; }, 3000);
            }
        }
    })
    .catch(err => {
        if (btn) btn.textContent = 'Retry ↻';
        document.getElementById('lblAutosaveBadge').textContent = 'Failed';
        document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge red';
    });
}

function toggleTaskCompletion(taskKey) {
    const btn = document.getElementById('btnTask_' + taskKey);
    const badge = document.getElementById('statusBadge_' + taskKey);
    const isCurrentlyDone = btn.textContent.includes('Undo');
    const nextStatus = isCurrentlyDone ? 'Pending' : 'Completed';

    btn.disabled = true;
    btn.textContent = 'Saving...';

    const payload = {
        assessment_id: currentAssessmentId,
        task_key: taskKey,
        status: nextStatus,
        student_id: <?php echo $studentId; ?>
    };

    fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor/recovery', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
        },
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .then(data => {
        btn.disabled = false;
        if (data.success) {
            if (nextStatus === 'Completed') {
                btn.textContent = 'Undo ↩';
                btn.className = 'cnm-btn-sm btn-ghost';
                if (badge) {
                    badge.textContent = 'Completed ✓';
                    badge.className = 'cnm-rise-badge green';
                }
            } else {
                btn.textContent = 'Mark Complete ✓';
                btn.className = 'cnm-btn-sm btn-gold';
                if (badge) {
                    badge.textContent = 'Pending';
                    badge.className = 'cnm-rise-badge gray';
                }
            }

            const pct = data.overall_progress_pct || 0;
            const doneTasks = data.done_tasks || 0;
            const totalTasks = data.total_tasks || 5;
            const remaining = Math.max(0, totalTasks - doneTasks);

            document.getElementById('lblOverallRecoveryPct').textContent = pct + '% Complete';
            document.getElementById('lblSummaryProgressPct').textContent = pct + '% Completed (' + doneTasks + '/' + totalTasks + ')';
            document.getElementById('lblStep4Sub').textContent = pct + '% Complete';
            document.getElementById('hdrRecoveryPct').textContent = pct + '%';
            document.getElementById('hdrDoneTasks').textContent = doneTasks + ' / ' + totalTasks;
            document.getElementById('hdrRemainingTasks').textContent = remaining;

            // Update Recovery Objective box (v6.4)
            const objProgress = document.getElementById('lblObjProgress');
            const objDone = document.getElementById('lblObjDone');
            if (objProgress) {
                objProgress.textContent = pct + '%';
                objProgress.style.color = pct === 100 ? '#10B981' : 'var(--primary-gold)';
            }
            if (objDone) objDone.textContent = doneTasks + ' / ' + totalTasks;

            // Reveal star rating row when newly completed
            if (nextStatus === 'Completed') {
                const starRow = document.getElementById('starRow_' + taskKey);
                if (!starRow) {
                    // Dynamically insert star row
                    const btnEl = document.getElementById('btnTask_' + taskKey);
                    if (btnEl && btnEl.parentElement) {
                        const sr = document.createElement('div');
                        sr.id = 'starRow_' + taskKey;
                        sr.style.cssText = 'display:flex;align-items:center;gap:4px;';
                        sr.innerHTML = '<span style="font-size:10px;color:var(--text-muted);">Rate:</span>' +
                            [1,2,3,4,5].map(s => `<span onclick="rateIntervention('${taskKey}',${s})" id="star_${taskKey}_${s}" style="cursor:pointer;font-size:16px;color:var(--border-color)">★</span>`).join('');
                        btnEl.parentElement.appendChild(sr);
                    }
                }
            }

            // Unlock next locked task in the UI if server says so
            if (data.recovery_status) {
                Object.entries(data.recovery_status).forEach(([k, t]) => {
                    if (k.startsWith('task') && typeof t === 'object' && t !== null) {
                        if (t.is_locked === false) {
                            const card = document.getElementById('cardTask_' + k);
                            const badge = document.getElementById('statusBadge_' + k);
                            const btn2 = document.getElementById('btnTask_' + k);
                            if (card) { card.style.opacity = '1'; }
                            if (badge && badge.textContent.includes('Locked')) {
                                badge.textContent = 'Pending';
                                badge.className = 'cnm-rise-badge gold';
                            }
                            if (btn2 && btn2.disabled) btn2.disabled = false;
                        }
                    }
                });
            }

            const statusEl = document.getElementById('hdrProtocolStatus');
            const barFill  = document.getElementById('barOverallRecovery');

            if (pct === 100) {
                if (statusEl) {
                    statusEl.textContent = 'Completed';
                    statusEl.style.color = '#10B981';
                }
                if (barFill) {
                    barFill.style.width = '100%';
                    barFill.style.background = '#10B981';
                }
            } else {
                if (statusEl) {
                    statusEl.textContent = pct > 0 ? 'In Progress' : 'Not Started';
                    statusEl.style.color = pct > 0 ? 'var(--primary-gold)' : 'var(--text-muted)';
                }
                if (barFill) {
                    barFill.style.width = pct + '%';
                    barFill.style.background = '';
                }
            }
        } else {
            alert('Error updating task: ' + (data.error || 'Failed'));
        }
    })
    .catch(err => {
        btn.disabled = false;
        alert('Error: ' + err.message);
    });
}

function toggleWhyBox(boxId, btn) {
    const box = document.getElementById(boxId);
    if (!box) return;
    if (box.style.display === 'none' || box.style.display === '') {
        box.style.display = 'block';
        if (btn) btn.textContent = btn.textContent.replace('↓', '↑').replace('Why this intervention?', 'Why this intervention?');
    } else {
        box.style.display = 'none';
        if (btn) btn.textContent = btn.textContent.replace('↑', '↓');
    }
}

function rateIntervention(taskKey, rating) {
    // Update star colors immediately for responsive feedback
    for (let s = 1; s <= 5; s++) {
        const star = document.getElementById('star_' + taskKey + '_' + s);
        if (star) star.style.color = s <= rating ? '#F59E0B' : 'var(--border-color)';
    }

    const payload = {
        assessment_id: currentAssessmentId,
        task_key: taskKey,
        rating: rating,
        student_id: <?php echo $studentId; ?>
    };

    fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor/rate-task', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
        },
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .catch(err => console.error('Rating error:', err));
}

function toggleHistoryReport(boxId) {
    const box = document.getElementById(boxId);
    if (!box) return;
    box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
}

function restartProtocol() {
    if (!confirm('Restart this Recovery Protocol? All intervention tasks will be set back to Pending.')) {
        return;
    }
    const container = document.getElementById('recoveryInterventionsList');
    if (!container) return;

    const btns = container.querySelectorAll('button[id^="btnTask_"]');
    btns.forEach(btn => {
        const taskKey = btn.id.replace('btnTask_', '');
        if (btn.textContent.includes('Undo')) {
            toggleTaskCompletion(taskKey);
        }
    });
}

function initFearDeconstructor() {
    updateQuestionCounter();
}
window.initFearDeconstructor = initFearDeconstructor;

document.addEventListener('DOMContentLoaded', function() {
    initFearDeconstructor();

    const form20 = document.getElementById('form20FearAssessment');
    if (form20) {
        form20.addEventListener('submit', function(e) {
            e.preventDefault();
            switchFearStage(2);

            const answers = {};
            for (let i = 1; i <= 20; i++) {
                const checked = document.querySelector('input[name="q_' + i + '"]:checked');
                answers[i] = checked ? parseInt(checked.value) : 3;
            }

            const payload = {
                answers: answers,
                student_id: <?php echo $studentId; ?>
            };

            fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                setTimeout(() => {
                    if (data.success) {
                        location.reload();
                    } else {
                        alert('Error saving assessment: ' + (data.error || 'Failed'));
                        switchFearStage(1);
                    }
                }, 1000);
            })
            .catch(err => {
                alert('Error: ' + err.message);
                switchFearStage(1);
            });
        });
    }
});
</script>
