<?php
/**
 * Component: RISE -> Exam Readiness Meter
 *
 * Premium readiness command center.
 * Answers: "If my exam were tomorrow, how ready am I?"
 *
 * Preserves 100% pixel-perfect approved UI layout.
 * Calculation Engine & Refined Weakness UI Improvements:
 * 1. Day Streak removed from header bar.
 * 2. Syllabus Completion % calculated strictly from completed unique chapters vs total master taxonomy chapters.
 * 3. Average Accuracy % calculated from weighted questions solved and correct answers.
 * 4. Recall Sessions = Total valid Brain Dumps (reflection length >= 10 chars).
 * 5. Readiness Score weighted model (25% Accuracy, 20% Syllabus, 15% Mock, 15% Revision, 10% Recall, 10% BD Quality, 5% Weakness Coverage).
 * 6. Subject-Wise Readiness calculated independently per subject ("No Data Yet" if unlogged).
 * 7. Refined TOP WEAKNESSES card with Chapter Name, Subject Badge, Current Accuracy, Target 85%, Gap Remaining, and subtle Priority color coding (Red High, Orange Needs Attention, Yellow Moderate). Max 3 items sorted ascending.
 *
 * @var object $dto DashboardDTO
 */

$studentId   = (int)($dto->studentId ?? 0);
$studentName = esc_html($dto->userName ?? 'Student');
$firstName   = explode(' ', $studentName)[0];
$targetExam  = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE Main';
$isNeet      = ($targetExam === 'NEET');

// Master Chapter Taxonomy
$chaptersMaster = [
    'Physics' => [
        'Class 11' => ['Units & Measurements', 'Kinematics', 'Laws of Motion', 'Work, Energy & Power', 'Rotational Motion', 'Gravitation', 'Properties of Matter', 'Thermodynamics', 'Oscillations', 'Waves'],
        'Class 12' => ['Electrostatics', 'Current Electricity', 'Moving Charges & Magnetism', 'Magnetism & Matter', 'Electromagnetic Induction', 'Alternating Current', 'Electromagnetic Waves', 'Ray Optics', 'Wave Optics', 'Dual Nature of Matter', 'Atoms', 'Nuclei', 'Semiconductors']
    ],
    'Chemistry' => [
        'Class 11' => ['Some Basic Concepts', 'Structure of Atom', 'Classification of Elements', 'Chemical Bonding', 'States of Matter', 'Thermodynamics', 'Equilibrium', 'Redox Reactions', 'Organic Chemistry Basics', 'Hydrocarbons'],
        'Class 12' => ['Solid State', 'Solutions', 'Electrochemistry', 'Chemical Kinetics', 'Surface Chemistry', 'Isolation of Elements', 'p-Block Elements', 'd & f Block Elements', 'Coordination Compounds', 'Haloalkanes', 'Alcohols & Ethers', 'Aldehydes & Ketones', 'Amines', 'Biomolecules']
    ],
    'Mathematics' => [
        'Class 11' => ['Sets & Functions', 'Trigonometric Functions', 'Complex Numbers', 'Linear Inequalities', 'Permutations & Combinations', 'Binomial Theorem', 'Sequences & Series', 'Straight Lines', 'Conic Sections', '3D Geometry', 'Limits & Derivatives', 'Statistics', 'Probability'],
        'Class 12' => ['Relations & Functions', 'Inverse Trig Functions', 'Matrices', 'Determinants', 'Continuity & Differentiability', 'Applications of Derivatives', 'Integrals', 'Applications of Integrals', 'Differential Equations', 'Vector Algebra', '3D Geometry', 'Linear Programming', 'Probability']
    ]
];

// Target exam subjects
$subjects = $isNeet ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];

// Count total available chapters for this student's exam stream
$totalAvailableChapters = 0;
foreach ($chaptersMaster as $sName => $classes) {
    if (!$isNeet && $sName === 'Biology') continue;
    if ($isNeet && $sName === 'Mathematics') continue;
    foreach ($classes as $clsName => $chList) {
        $totalAvailableChapters += count($chList);
    }
}
if ($totalAvailableChapters === 0) $totalAvailableChapters = 75;

// Fetch persisted exam readiness records from database
global $wpdb;
$tableReadiness = $wpdb->prefix . 'cnm_exam_readiness';
$charset_collate = $wpdb->get_charset_collate();

// Self-healing table check: ensure table exists automatically
$tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableReadiness));
if (!$tableCheck) {
    if (!function_exists('dbDelta')) {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    }
    $sqlCreate = "CREATE TABLE {$tableReadiness} (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        student_id bigint(20) NOT NULL,
        subject varchar(100) NOT NULL,
        chapter varchar(150) DEFAULT '',
        syllabus_completion int(11) DEFAULT 50,
        confidence int(11) DEFAULT 5,
        questions_solved int(11) DEFAULT 0,
        accuracy int(11) DEFAULT 50,
        revision_count int(11) DEFAULT 0,
        mock_attempted varchar(10) DEFAULT 'No',
        mock_score int(11) DEFAULT 0,
        time_management int(11) DEFAULT 5,
        concept_clarity int(11) DEFAULT 5,
        stress_level int(11) DEFAULT 3,
        weak_topic text DEFAULT '',
        readiness_score int(11) DEFAULT 50,
        created_at datetime DEFAULT CURRENT_TIMESTAMP,
        updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY idx_student_subj (student_id, subject)
    ) {$charset_collate};";
    dbDelta($sqlCreate);
}

$rawReadiness = [];
try {
    $rawReadiness = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tableReadiness} WHERE student_id = %d ORDER BY created_at DESC LIMIT 50",
        $studentId
    ), ARRAY_A) ?: [];
} catch (\Exception $e) {
    $rawReadiness = [];
}

// Fetch student's Brain Dumps for recall sessions and quality calculation
$tableBrainDumps = $wpdb->prefix . 'cnm_brain_dumps';
$rawBrainDumps = [];
try {
    $rawBrainDumps = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tableBrainDumps} WHERE student_id = %d ORDER BY logged_at DESC LIMIT 50",
        $studentId
    ), ARRAY_A) ?: [];
} catch (\Exception $e) {
    $rawBrainDumps = [];
}

$readinessCount = count($rawReadiness);
$brainDumpCount = count($rawBrainDumps);

// ════════════════════════════════════════════════════════════════
// REFINED CALCULATION ENGINE
// ════════════════════════════════════════════════════════════════

// 1. Recall Sessions Calculation (Task 4): Total valid brain dumps (reflection >= 10 chars)
$validRecallSessionsCount = 0;
$bdQualitySum = 0;
foreach ($rawBrainDumps as $bd) {
    $refText = trim($bd['reflection_text'] ?? $bd['reflection'] ?? '');
    if (strlen($refText) >= 10) {
        $validRecallSessionsCount++;
    }
    $bdQualitySum += (int)($bd['recall_score'] ?? 60);
}
$avgBrainDumpQuality = $brainDumpCount > 0 ? round($bdQualitySum / $brainDumpCount) : 0;

// 2. Syllabus Completion Calculation (Task 2): Unique completed chapters / Total available
$completedChaptersArray = [];
foreach ($rawReadiness as $r) {
    if (!empty($r['chapter']) && $r['chapter'] !== 'General') {
        $completedChaptersArray[] = ($r['subject'] ?? 'Physics') . '::' . $r['chapter'];
    }
}
foreach ($rawBrainDumps as $bd) {
    if (!empty($bd['chapter']) && $bd['chapter'] !== 'General') {
        $completedChaptersArray[] = ($bd['subject'] ?? 'Physics') . '::' . $bd['chapter'];
    }
}
$uniqueCompletedCount = count(array_unique($completedChaptersArray));
$syllabusCompletionPct = min(100, round(($uniqueCompletedCount / $totalAvailableChapters) * 100));

// 3. Average Accuracy Calculation (Task 3): Weighted accuracy by questions solved
$totalQuestionsAttempted = 0;
$weightedAccuracySum     = 0;
$totalAccuracySum        = 0;
$totalRevisions          = 0;
$totalClarity            = 0;
$mocksLoggedCount        = 0;
$mockScoreSum            = 0;
$subjectSubmissions      = [];
$allWeaknessCandidates   = [];
$recommendationsList     = [];
$studentStrengths        = [];

foreach ($subjects as $s) {
    $subjectSubmissions[$s] = [];
}

foreach ($rawReadiness as $r) {
    $subj  = $r['subject'] ?? 'Physics';
    $chap  = !empty($r['chapter']) ? $r['chapter'] : 'General';
    $qCount= (int)($r['questions_solved'] ?? 0);
    $accVal= (int)($r['accuracy'] ?? 0);
    $revVal= (int)($r['revision_count'] ?? 0);

    if (isset($subjectSubmissions[$subj])) {
        $subjectSubmissions[$subj][] = $r;
    }

    if ($qCount > 0) {
        $totalQuestionsAttempted += $qCount;
        $weightedAccuracySum     += ($qCount * $accVal);
    }
    $totalAccuracySum += $accVal;
    $totalRevisions   += $revVal;
    $totalClarity     += (int)($r['concept_clarity'] ?? 0);

    if (($r['mock_attempted'] ?? 'No') === 'Yes') {
        $mocksLoggedCount++;
        $mockScoreSum += (int)($r['mock_score'] ?? 0);
    }

    // Dynamic Weaknesses (Task 7 & 8)
    $weakNote = trim($r['weak_topic'] ?? '');
    $targetAcc = 85;
    $accNum = $accVal > 0 ? $accVal : 50;
    $gapNum = max(0, $targetAcc - $accNum);

    if ($accNum < 60) {
        $prio = 'HIGH';
        $prioBg = 'rgba(239, 68, 68, 0.15)';
        $prioBorder = 'rgba(239, 68, 68, 0.4)';
        $prioColor = '#EF4444';
        $accColor = '#EF4444';
    } elseif ($accNum < 72) {
        $prio = 'NEEDS ATTENTION';
        $prioBg = 'rgba(245, 158, 11, 0.15)';
        $prioBorder = 'rgba(245, 158, 11, 0.4)';
        $prioColor = '#F59E0B';
        $accColor = '#F59E0B';
    } else {
        $prio = 'MODERATE';
        $prioBg = 'rgba(234, 179, 8, 0.15)';
        $prioBorder = 'rgba(234, 179, 8, 0.4)';
        $prioColor = '#EAB308';
        $accColor = '#EAB308';
    }

    $chapName = !empty($weakNote) ? $weakNote : ($chap !== 'General' ? $chap : "{$subj} Practice");

    $allWeaknessCandidates[] = [
        'chapter'      => $chapName,
        'subject'      => $subj,
        'accuracy'     => "{$accNum}%",
        'accuracy_val' => $accNum,
        'target'       => '85%',
        'gap'          => "{$gapNum}%",
        'priority'     => $prio,
        'prio_bg'      => $prioBg,
        'prio_border'  => $prioBorder,
        'prio_color'   => $prioColor,
        'acc_color'    => $accColor
    ];
}

// Compute final Average Accuracy
if ($totalQuestionsAttempted > 0) {
    $avgAccuracyPct = round($weightedAccuracySum / $totalQuestionsAttempted);
    $avgAccDisplay  = "{$avgAccuracyPct}%";
} elseif ($readinessCount > 0) {
    $avgAccuracyPct = round($totalAccuracySum / $readinessCount);
    $avgAccDisplay  = "{$avgAccuracyPct}%";
} else {
    $avgAccuracyPct = 0;
    $avgAccDisplay  = "No Data Yet";
}

// Sort Weaknesses Ascending (Lowest accuracy first) & limit to top 3 (Task 7 & 8)
usort($allWeaknessCandidates, fn($a, $b) => $a['accuracy_val'] <=> $b['accuracy_val']);
$weakTopicsList = array_slice($allWeaknessCandidates, 0, 3);

// 4. Subject-Wise Readiness (Task 6)
$subjectScores = [];
foreach ($subjects as $s) {
    $subs = $subjectSubmissions[$s];
    $sCount = count($subs);
    $sBrainDumps = array_filter($rawBrainDumps, fn($bd) => ($bd['subject'] ?? '') === $s);
    $sBdCount = count($sBrainDumps);
    $sBdQual = $sBdCount > 0 ? round(array_sum(array_column($sBrainDumps, 'recall_score')) / $sBdCount) : 40;

    if ($sCount > 0 || $sBdCount > 0) {
        $sAcc   = $sCount > 0 ? (array_sum(array_column($subs, 'accuracy')) / $sCount) : 50;
        $sClar  = $sCount > 0 ? ((array_sum(array_column($subs, 'concept_clarity')) / $sCount) * 10) : 50;
        $sRev   = $sCount > 0 ? min(100, (array_sum(array_column($subs, 'revision_count')) / $sCount) * 25) : 0;
        $sSyl   = $sCount > 0 ? min(100, round(($sCount / max(1, count($chaptersMaster[$s]['Class 11'] ?? []) + count($chaptersMaster[$s]['Class 12'] ?? []))) * 100)) : 30;
        $sMock  = 0;
        $sMocksArr = array_filter($subs, fn($x) => ($x['mock_attempted'] ?? '') === 'Yes');
        if (count($sMocksArr) > 0) {
            $sMock = array_sum(array_column($sMocksArr, 'mock_score')) / count($sMocksArr);
        }

        $sScore = round(($sAcc * 0.30) + ($sSyl * 0.20) + ($sRev * 0.15) + ($sClar * 0.15) + ($sMock * 0.10) + ($sBdQual * 0.10));
        $subjectScores[$s] = min(100, max(10, $sScore));
    } else {
        $subjectScores[$s] = null; // Displays "No Data Yet"
    }
}

// 5. Overall Readiness Score (Task 5)
// Weightings: 25% Accuracy, 20% Syllabus, 15% Mock, 15% Revision, 10% Recall, 10% BD Quality, 5% Weakness Coverage
if ($readinessCount > 0 || $brainDumpCount > 0) {
    $accW   = ($avgAccuracyPct > 0 ? $avgAccuracyPct : 50) * 0.25;
    $sylW   = $syllabusCompletionPct * 0.20;
    $mockW  = ($mocksLoggedCount > 0 ? ($mockScoreSum / $mocksLoggedCount) : 0) * 0.15;
    $revW   = min(100, ($totalRevisions / max(1, $readinessCount)) * 25) * 0.15;
    $recW   = min(100, $validRecallSessionsCount * 10) * 0.10;
    $bdQW   = ($brainDumpCount > 0 ? $avgBrainDumpQuality : 40) * 0.10;
    $weakW  = min(100, count($weakTopicsList) * 25) * 0.05;

    $overallReadiness = round($accW + $sylW + $mockW + $revW + $recW + $bdQW + $weakW);
    $readiness = min(100, max(10, $overallReadiness));
    $readinessDisplay = (string)$readiness;

    if ($readiness >= 90) {
        $statusText  = 'Exam Ready';
        $statusColor = '#10B981';
    } elseif ($readiness >= 75) {
        $statusText  = 'Strong Progress';
        $statusColor = '#F59E0B';
    } elseif ($readiness >= 60) {
        $statusText  = 'Needs Improvement';
        $statusColor = '#EF4444';
    } else {
        $statusText  = 'High Priority';
        $statusColor = '#9CA3AF';
    }
    $statusDesc = "Refined readiness score calculated from practice accuracy, syllabus completion, mock test performance, revisions, recall sessions, and offload quality.";

    // Strengths Achievements
    $bestSubj = '';
    $bestSubjAcc = 0;
    foreach ($subjectScores as $sName => $sScore) {
        if ($sScore !== null && $sScore > $bestSubjAcc) {
            $bestSubjAcc = $sScore;
            $bestSubj = $sName;
        }
    }
    if ($bestSubj && $bestSubjAcc >= 60) {
        $studentStrengths[] = "✓ Highest Subject Readiness: {$bestSubj} ({$bestSubjAcc}%)";
    }
    if ($validRecallSessionsCount > 0) {
        $studentStrengths[] = "✓ Active Recall Sessions: {$validRecallSessionsCount} Logged";
    }
    if ($brainDumpCount > 0) {
        $studentStrengths[] = "✓ Cognitive Offload Habit: {$brainDumpCount} Brain Dumps";
    }
    if ($totalRevisions > 0) {
        $studentStrengths[] = "✓ Revision Index: {$totalRevisions} Revisions Completed";
    }

    // Dynamic Recommendations
    if ($mocksLoggedCount === 0) {
        $recommendationsList[] = [
            'icon'  => '🎯',
            'title' => 'Take Your First Full-Length Mock Test',
            'sub'   => 'WHY: Mock tests contribute 15% weight to your overall readiness score.',
            'btn'   => 'Log Mock →'
        ];
    }
    if ($validRecallSessionsCount < 3) {
        $recommendationsList[] = [
            'icon'  => '⚡',
            'title' => 'Increase Valid Recall Sessions',
            'sub'   => 'WHY: Recall sessions contribute 10% weight to readiness by strengthening memory consolidation.',
            'btn'   => 'Offload →'
        ];
    }
    if ($avgAccuracyPct < 75) {
        $recommendationsList[] = [
            'icon'  => '⚠️',
            'title' => 'Targeted Accuracy Practice Blocks',
            'sub'   => "WHY: Your average accuracy is currently {$avgAccDisplay}. Raising accuracy above 75% unlocks 25% readiness weight.",
            'btn'   => 'Practice →'
        ];
    }

    // AI Mentor Coaching
    $positives = [];
    $negatives = [];
    if ($syllabusCompletionPct >= 50) $positives[] = "+ Syllabus completion at {$syllabusCompletionPct}%";
    if ($avgAccuracyPct >= 70) $positives[] = "+ Practice accuracy operating at {$avgAccuracyPct}%";
    if ($validRecallSessionsCount >= 3) $positives[] = "+ Valid recall sessions active ({$validRecallSessionsCount} logged)";

    if ($mocksLoggedCount === 0) $negatives[] = "− No mock test history logged";
    if ($totalRevisions < 3) $negatives[] = "− Low revision index";
    if ($avgAccuracyPct < 75) $negatives[] = "− Accuracy below target benchmark";

    $fastestFocus = $mocksLoggedCount === 0 ? "Log 1 full-length mock test" : "Review weak chapters and attempt 25 targeted accuracy questions";
    $potentialGain = min(12, max(4, round((100 - $readiness) * 0.25)));

    $aiMentorText = "Current Readiness: {$readiness}%\n\nWhy:\n" . 
                    implode("\n", array_merge($positives, $negatives)) . 
                    "\n\nFastest Improvement: {$fastestFocus}.\nEstimated Readiness Gain: +{$potentialGain} points";

} else {
    // Zero Data Empty State
    $readiness        = null;
    $readinessDisplay = '--';
    $statusText       = 'Waiting for data';
    $statusColor      = '#9CA3AF';
    $statusDesc       = 'Complete your first preparation log to generate your readiness score.';

    $syllabusCompletionPct = 0;
    $avgAccDisplay = 'No Data Yet';
    $validRecallSessionsCount = 0;
    $mocksLoggedCount = 0;

    foreach ($subjects as $s) {
        $subjectScores[$s] = null;
    }

    $aiMentorText = "Your AI mentor is waiting for enough preparation history. Log your first readiness update to begin personalized coaching.";
}
?>

<div class="cnm-rise-wrapper" id="riseReadinessWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR (Day Streak removed completely)
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • EXAM DIAGNOSTICS</span>
            <h1 class="cnm-rise-title">Exam Readiness Meter</h1>
            <p class="cnm-rise-subtitle">Know where you stand. Focus where it matters. Single-score exam confidence telemetry.</p>
        </div>
        <div class="cnm-rise-header-right">
            <button type="button" class="cnm-btn cnm-btn-primary" onclick="toggleReadinessModal(true);">
                + Update Preparation
            </button>
            <span class="cnm-rise-badge gold">Target: <?php echo esc_html($targetExam); ?></span>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. HERO READINESS SCORE CENTERPIECE
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-hero-card">
        <div class="cnm-rise-hero-gauge">
            <div class="cnm-gauge-circle" style="border-color: <?php echo $statusColor; ?>;">
                <span class="cnm-gauge-num" style="color: <?php echo $statusColor; ?>;"><?php echo $readinessDisplay; ?></span>
                <span class="cnm-gauge-den"><?php echo $readinessCount > 0 ? '/ 100' : ''; ?></span>
            </div>
            <div class="cnm-gauge-meta">
                <div class="cnm-gauge-status" style="color: <?php echo $statusColor; ?>;"><?php echo $statusText; ?></div>
                <p class="cnm-gauge-desc"><?php echo $statusDesc; ?></p>
                <span class="<?php echo $readinessCount > 0 ? 'text-green' : 'text-muted'; ?> font-bold" style="font-size:12px;">
                    <?php echo $readinessCount > 0 ? "Target Benchmark: 80% | Remaining Gap: " . max(0, 80 - $readiness) . "%" : "No preparation logs recorded yet"; ?>
                </span>
            </div>
        </div>

        <!-- 4 Key Drivers Bar -->
        <div class="cnm-rise-hero-drivers">
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Mock Tests Logged</span>
                <div class="cnm-driver-val"><?php echo $readinessCount > 0 ? "{$mocksLoggedCount} / 20" : "No Data Yet"; ?></div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill gold" style="width:<?php echo $readinessCount > 0 ? min(100, round(($mocksLoggedCount / 20) * 100)) : 0; ?>%;"></div></div>
            </div>
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Syllabus Completion</span>
                <div class="cnm-driver-val"><?php echo ($readinessCount > 0 || $uniqueCompletedCount > 0) ? "{$syllabusCompletionPct}%" : "No Data Yet"; ?></div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill green" style="width:<?php echo ($readinessCount > 0 || $uniqueCompletedCount > 0) ? $syllabusCompletionPct : 0; ?>%;"></div></div>
            </div>
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Average Accuracy</span>
                <div class="cnm-driver-val"><?php echo $avgAccDisplay; ?></div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill purple" style="width:<?php echo $avgAccuracyPct; ?>%;"></div></div>
            </div>
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Recall Sessions</span>
                <div class="cnm-driver-val"><?php echo ($readinessCount > 0 || $validRecallSessionsCount > 0) ? "{$validRecallSessionsCount} / 30" : "No Data Yet"; ?></div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill emerald" style="width:<?php echo min(100, round(($validRecallSessionsCount / 30) * 100)); ?>%;"></div></div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid">

        <!-- LEFT WORKSPACE COLUMN (70%) -->
        <div class="cnm-rise-col-left">

            <!-- 1. SUBJECT-WISE READINESS BREAKDOWN -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">SUBJECT-WISE READINESS</h3>
                        <p class="cnm-rise-card-sub">Independent readiness score across practice, syllabus, revisions, and offloads.</p>
                    </div>
                    <span class="cnm-rise-badge purple">Target: 80%</span>
                </div>

                <div class="cnm-rise-bars-grid" style="display:flex; flex-direction:column; gap:16px; margin-top:16px;">
                    <?php foreach ($subjectScores as $sub => $score): 
                        $isLogged = ($score !== null);
                        $barColor = $isLogged ? ($score >= 80 ? 'var(--primary-emerald)' : ($score >= 65 ? 'var(--primary-gold)' : 'var(--color-danger)')) : 'var(--text-muted)';
                    ?>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:13px; font-weight:700; margin-bottom:6px;">
                            <span><?php echo esc_html($sub); ?></span>
                            <span style="color:<?php echo $barColor; ?>;"><?php echo $isLogged ? $score . '%' : 'No Data Yet'; ?></span>
                        </div>
                        <div class="cnm-progress-bar" style="height:10px;">
                            <div class="cnm-progress-fill" style="width:<?php echo $isLogged ? $score : 0; ?>%; background:<?php echo $barColor; ?>;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 2. PERSONALIZED ACTION RECOMMENDATIONS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">PERSONALIZED ACTION RECOMMENDATIONS</h3>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <?php if (empty($recommendationsList)): ?>
                    <div style="padding:24px; text-align:center; color:var(--text-muted); font-size:13px; background:rgba(255,255,255,0.02); border-radius:8px; border:1px dashed var(--border-color);">
                        No recommendations available yet. Complete preparation updates and mock tests to receive personalized guidance.
                    </div>
                    <?php else: ?>
                    <?php foreach ($recommendationsList as $rec): ?>
                    <div class="cnm-rise-rec-item">
                        <span class="cnm-rec-icon"><?php echo $rec['icon']; ?></span>
                        <div style="flex:1;">
                            <div class="cnm-rec-title"><?php echo esc_html($rec['title']); ?></div>
                            <div class="cnm-rec-sub" style="color:var(--text-secondary); font-size:11.5px; margin-top:2px;"><?php echo esc_html($rec['sub']); ?></div>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost" onclick="toggleReadinessModal(true);"><?php echo esc_html($rec['btn']); ?></button>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 3. READINESS CHECKLIST -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <h3 class="cnm-rise-card-title">READINESS CHECKLIST</h3>
                    <button type="button" class="cnm-btn-sm btn-gold" onclick="alert('Downloading readiness report PDF...');">Download Readiness Report</button>
                </div>
                <div class="cnm-checklist-list" style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <?php if ($readinessCount === 0 && $brainDumpCount === 0): ?>
                    <div style="padding:24px; text-align:center; color:var(--text-muted); font-size:13px; background:rgba(255,255,255,0.02); border-radius:8px; border:1px dashed var(--border-color);">
                        Checklist will populate automatically as you record your preparation.
                    </div>
                    <?php else: ?>
                    <div class="cnm-check-item <?php echo $syllabusCompletionPct >= 80 ? 'done' : 'pending'; ?>">
                        <span><?php echo $syllabusCompletionPct >= 80 ? '✓' : '⏳'; ?> Syllabus Coverage</span>
                        <span class="font-bold"><?php echo $syllabusCompletionPct; ?>%</span>
                    </div>
                    <div class="cnm-check-item <?php echo $mocksLoggedCount > 0 ? 'done' : 'pending'; ?>">
                        <span><?php echo $mocksLoggedCount > 0 ? '✓' : '⏳'; ?> Mock Tests Logged</span>
                        <span class="font-bold"><?php echo $mocksLoggedCount; ?> / 20</span>
                    </div>
                    <div class="cnm-check-item <?php echo $totalRevisions > 0 ? 'done' : 'pending'; ?>">
                        <span><?php echo $totalRevisions > 0 ? '✓' : '⏳'; ?> Revision Index</span>
                        <span class="font-bold"><?php echo min(100, round(($totalRevisions / max(1, $readinessCount)) * 25)); ?>%</span>
                    </div>
                    <div class="cnm-check-item <?php echo $validRecallSessionsCount > 0 ? 'done' : 'pending'; ?>">
                        <span><?php echo $validRecallSessionsCount > 0 ? '✓' : '⏳'; ?> Valid Recall Sessions</span>
                        <span class="font-bold"><?php echo $validRecallSessionsCount; ?> Logged</span>
                    </div>
                    <div class="cnm-check-item <?php echo !empty($weakTopicsList) ? 'done' : 'pending'; ?>">
                        <span><?php echo !empty($weakTopicsList) ? '✓' : '⏳'; ?> Weak Topic Review</span>
                        <span class="text-gold"><?php echo !empty($weakTopicsList) ? count($weakTopicsList) . ' Logged' : 'In Progress'; ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR COLUMN (30%) -->
        <div class="cnm-rise-col-right">

            <!-- 1. REFINED TOP WEAKNESSES CARD (Task 7 & 8) -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">TOP WEAKNESSES</h3>
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <?php if (empty($weakTopicsList)): ?>
                    <div style="padding:20px; text-align:center; color:var(--text-muted); font-size:12.5px; background:rgba(255,255,255,0.02); border-radius:8px; border:1px dashed var(--border-color);">
                        No weaknesses detected yet. Weak areas will appear automatically after preparation logs.
                    </div>
                    <?php else: ?>
                    <?php foreach ($weakTopicsList as $item): ?>
                    <div style="padding:12px; border-radius:8px; background:rgba(255,255,255,0.03); border:1px solid var(--border-color); display:flex; flex-direction:column; gap:8px;">
                        <div style="display:flex; justify-content:space-between; align-items:center;">
                            <div style="display:flex; align-items:center; gap:6px; font-weight:700; font-size:13px; color:var(--text-primary);">
                                <span>⚠️</span>
                                <span><?php echo esc_html($item['chapter']); ?></span>
                            </div>
                            <span style="font-size:10px; font-weight:800; padding:2px 8px; border-radius:4px; text-transform:uppercase; background:<?php echo $item['prio_bg']; ?>; border:1px solid <?php echo $item['prio_border']; ?>; color:<?php echo $item['prio_color']; ?>;">
                                <?php echo esc_html($item['priority']); ?>
                            </span>
                        </div>

                        <div style="display:flex; justify-content:space-between; align-items:center; font-size:11px;">
                            <span class="cnm-rise-badge" style="font-size:10px; padding:2px 6px; background:rgba(255,255,255,0.06); border:1px solid var(--border-color); color:var(--text-secondary);"><?php echo esc_html($item['subject']); ?></span>
                            <span style="color:var(--text-muted);">Target: <strong style="color:var(--text-primary);">85%</strong></span>
                        </div>

                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; font-size:11.5px; padding-top:4px; border-top:1px dashed rgba(255,255,255,0.08);">
                            <div><span style="color:var(--text-muted);">Current:</span> <strong style="color:<?php echo $item['acc_color']; ?>;"><?php echo esc_html($item['accuracy']); ?></strong></div>
                            <div style="text-align:right;"><span style="color:var(--text-muted);">Gap:</span> <strong style="color:var(--primary-gold);"><?php echo esc_html($item['gap']); ?></strong></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 2. TOP STRENGTHS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">TOP STRENGTHS</h3>
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <?php if (empty($studentStrengths)): ?>
                    <div style="padding:20px; text-align:center; color:var(--text-muted); font-size:12.5px; background:rgba(255,255,255,0.02); border-radius:8px; border:1px dashed var(--border-color);">
                        Strengths will appear after preparation history has been recorded.
                    </div>
                    <?php else: ?>
                    <?php foreach ($studentStrengths as $st): ?>
                    <div class="cnm-strength-item">
                        <span class="text-green"><?php echo esc_html($st); ?></span>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 3. AI READINESS MENTOR HIGHLIGHT CARD -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor">
                <div class="cnm-ai-mentor-badge">
                    <span>🤖 AI READINESS MENTOR</span>
                </div>
                <h4 class="cnm-ai-title">Actionable Preparation Coaching</h4>
                <p class="cnm-ai-text" style="white-space:pre-line; line-height:1.5; font-size:12px;">
                    <?php echo esc_html($aiMentorText); ?>
                </p>
                <div style="display:flex; gap:10px; margin-top:14px;">
                    <button type="button" class="cnm-btn cnm-btn-primary" style="flex:1;" onclick="toggleReadinessModal(true);">+ Log Update</button>
                    <button type="button" class="cnm-btn cnm-btn-secondary" style="flex:1;" onclick="toggleReadinessModal(true);">Take Mock</button>
                </div>
            </div>

        </div>

    </div>

</div>

<!-- PREPARATION UPDATE MODAL -->
<div id="readinessModal" class="cnm-modal-overlay" style="display:none; position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.8); z-index:9999; align-items:center; justify-content:center;">
    <div class="cnm-card cnm-glass-card" style="width:520px; max-width:92%; max-height:90vh; overflow-y:auto; padding:24px; position:relative;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:12px; margin-bottom:16px;">
            <h3 style="margin:0; font-size:16px; font-weight:800; color:var(--primary-gold);">Update Preparation Telemetry</h3>
            <button type="button" class="cnm-btn-icon" onclick="toggleReadinessModal(false);">✕</button>
        </div>

        <form id="formReadinessUpdate">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Subject</label>
                    <select id="prepSubject" class="cnm-input" onchange="updatePrepFormChapters();">
                        <option value="Physics" selected>Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="<?php echo $isNeet ? 'Biology' : 'Mathematics'; ?>"><?php echo $isNeet ? 'Biology' : 'Mathematics'; ?></option>
                    </select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Chapter</label>
                    <select id="prepChapter" class="cnm-input">
                        <!-- Populated dynamically -->
                    </select>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px;">
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Syllabus Completion (%)</label>
                    <input type="number" id="prepSyllabus" class="cnm-input" min="0" max="100" value="75">
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Confidence (1 - 10)</label>
                    <input type="number" id="prepConfidence" class="cnm-input" min="1" max="10" value="7">
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px;">
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Questions Solved</label>
                    <input type="number" id="prepSolved" class="cnm-input" min="0" value="150">
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Accuracy (%)</label>
                    <input type="number" id="prepAccuracy" class="cnm-input" min="0" max="100" value="78">
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px;">
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Revision Count</label>
                    <input type="number" id="prepRevisions" class="cnm-input" min="0" value="2">
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Mock Attempted?</label>
                    <select id="prepMockAttempted" class="cnm-input" onchange="document.getElementById('prepMockScoreGroup').style.display = this.value==='Yes'?'block':'none';">
                        <option value="No" selected>No</option>
                        <option value="Yes">Yes</option>
                    </select>
                </div>
            </div>

            <div id="prepMockScoreGroup" class="cnm-form-group" style="display:none; margin-top:12px;">
                <label class="cnm-form-label">Mock Score (%)</label>
                <input type="number" id="prepMockScore" class="cnm-input" min="0" max="100" value="82">
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:12px;">
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Concept Clarity (1 - 10)</label>
                    <input type="number" id="prepClarity" class="cnm-input" min="1" max="10" value="8">
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Time Management (1 - 10)</label>
                    <input type="number" id="prepTimeMgmt" class="cnm-input" min="1" max="10" value="7">
                </div>
            </div>

            <div class="cnm-form-group" style="margin-top:12px;">
                <label class="cnm-form-label">Weak Topic Description</label>
                <input type="text" id="prepWeakTopic" class="cnm-input" placeholder="e.g. Rotational motion torque calculations">
            </div>

            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:20px;">
                <button type="button" class="cnm-btn cnm-btn-secondary" onclick="toggleReadinessModal(false);">Cancel</button>
                <button type="submit" id="btnSavePrep" class="cnm-btn cnm-btn-primary">Save Readiness Telemetry</button>
            </div>
        </form>
    </div>
</div>

<script>
const masterChaptersReadiness = <?php echo json_encode($chaptersMaster); ?>;

function toggleReadinessModal(show) {
    const modal = document.getElementById('readinessModal');
    if (modal) modal.style.display = show ? 'flex' : 'none';
    if (show) updatePrepFormChapters();
}

function updatePrepFormChapters() {
    const subj = document.getElementById('prepSubject').value;
    const chapSelect = document.getElementById('prepChapter');
    if (!chapSelect) return;
    chapSelect.innerHTML = '';
    const key = (subj === 'Biology') ? 'Physics' : subj;
    if (masterChaptersReadiness[key]) {
        Object.keys(masterChaptersReadiness[key]).forEach(clsKey => {
            const group = document.createElement('optgroup');
            group.label = clsKey;
            masterChaptersReadiness[key][clsKey].forEach(chap => {
                const opt = document.createElement('option');
                opt.value = chap;
                opt.textContent = chap;
                group.appendChild(opt);
            });
            chapSelect.appendChild(group);
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    updatePrepFormChapters();

    const prepForm = document.getElementById('formReadinessUpdate');
    if (prepForm) {
        prepForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = document.getElementById('btnSavePrep');
            btn.disabled = true;
            btn.textContent = 'Saving...';

            const payload = {
                subject: document.getElementById('prepSubject').value,
                chapter: document.getElementById('prepChapter').value,
                syllabus_completion: parseInt(document.getElementById('prepSyllabus').value) || 50,
                confidence: parseInt(document.getElementById('prepConfidence').value) || 5,
                questions_solved: parseInt(document.getElementById('prepSolved').value) || 0,
                accuracy: parseInt(document.getElementById('prepAccuracy').value) || 78,
                revision_count: parseInt(document.getElementById('prepRevisions').value) || 0,
                mock_attempted: document.getElementById('prepMockAttempted').value,
                mock_score: parseInt(document.getElementById('prepMockScore').value) || 0,
                concept_clarity: parseInt(document.getElementById('prepClarity').value) || 5,
                time_management: parseInt(document.getElementById('prepTimeMgmt').value) || 5,
                weak_topic: document.getElementById('prepWeakTopic').value,
                student_id: <?php echo $studentId; ?>
            };

            fetch('/wp-json/cnm-dashboard/v1/dashboard/readiness', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error saving readiness: ' + (data.error || 'Failed'));
                    btn.disabled = false;
                    btn.textContent = 'Save Readiness Telemetry';
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
                btn.disabled = false;
                btn.textContent = 'Save Readiness Telemetry';
            });
        });
    }
});
</script>
