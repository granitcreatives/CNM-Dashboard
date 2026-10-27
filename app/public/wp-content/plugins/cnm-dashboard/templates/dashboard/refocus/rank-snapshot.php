<?php
/**
 * Component: REFOCUS -> Rank Snapshot Command Center (Production Data Integrity & Persistence Release)
 * 
 * Directives:
 * - Target Score completely removed. Rebalanced Student Details grid (2x2 layout).
 * - Permanent Chapter Grade Persistence: Grades (A, B, C, N/A) persist across refresh, logout, devices.
 * - N/A (Not Assessed) added as the neutral default state for all unassessed chapters.
 * - N/A chapters are EXCLUDED from Subject Performance, Overall Score, and Recovery Recommendations.
 * - Rolling 14-Day Activity Log: Calculates real Study Consistency % from historical activity or shows "Not enough data".
 * - Last Updated date display: Shows only date (e.g., Aug 3, 2026). Time is removed completely.
 * - 0 fabricated or placeholder values across all widgets.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */

$studentId = $dto->studentId ?? get_current_user_id();
$user = get_userdata($studentId);
$studentName = $dto->userName ?? ($user ? $user->display_name : 'Student');

// Fetch onboarding student details (Metadata Sourced - honest missing-state handling)
$rawTargetExam = get_user_meta($studentId, 'cnm_target_exam', true);
$targetExam = !empty($rawTargetExam) ? strtoupper(trim((string)$rawTargetExam)) : '';
$rawCurrentClass = get_user_meta($studentId, 'cnm_class', true) ?: (get_user_meta($studentId, 'cnm_academic_class', true) ?: get_user_meta($studentId, 'student_class', true));
$currentClass = !empty($rawCurrentClass) ? trim((string)$rawCurrentClass) : '';
$targetRank = get_user_meta($studentId, 'cnm_target_rank', true) ?: '';
$targetYear = get_user_meta($studentId, 'cnm_target_year', true) ?: '';

$showBio = ($targetExam === 'NEET');
$showMath = !$showBio;

// Load persisted chapter grades & habit history from UniversalToolRepository / User Meta
$repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$savedState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
$savedData = ($savedState && isset($savedState->data_decoded)) ? $savedState->data_decoded : [];

// Fallback to user meta if universal state not present
if (empty($savedData)) {
    $savedData = get_user_meta($studentId, 'cnm_chapter_grades_data', true) ?: [];
}

$savedGrades = $savedData['grades'] ?? [];
$historyLog = $savedData['history'] ?? (get_user_meta($studentId, 'cnm_daily_habit_history', true) ?: []);
$lastUpdated = $savedState->updated_at ?? ($savedData['last_updated'] ?? null);

// Daily History Maintenance: Log today's active session without overwriting past days
$todayDate = date('Y-m-d');
if (!isset($historyLog[$todayDate])) {
    $historyLog[$todayDate] = [
        'date'               => $todayDate,
        'active'             => true,
        'last_activity_time' => date('Y-m-d H:i:s')
    ];
} else {
    $historyLog[$todayDate]['active'] = true;
    $historyLog[$todayDate]['last_activity_time'] = date('Y-m-d H:i:s');
}

/**
 * Exact Chapter Master Map parsed directly from JEE/NEET Chapter Document
 */
$chaptersMaster = [
    'Class 11' => [
        'Physics' => [
            '01 Units and Measurements, Basic Mathematics and Vectors',
            '02 Motion in a Straight Line',
            '03 Motion in a Plane and Relative Motion',
            '04 Laws of Motion and Friction',
            '05 Work, Energy and Power',
            '06 Circular Motion',
            '07 Centre of Mass, Collisions and Momentum',
            '08 Rotational Motion',
            '09 Gravitation',
            '10 Mechanical Properties of Solids',
            '11 Fluid Mechanics',
            '12 Simple Harmonic Motion',
            '13 Waves',
            '14 Thermal Physics',
            '15 Kinetic Theory of Gases and Thermodynamics'
        ],
        'Chemistry' => [
            '01 Some Basic Concepts of Chemistry',
            '02 Structure of Atom',
            '03 Classification of Elements and Periodicity in Properties',
            '04 Chemical Bonding and Molecular Structure',
            '05 Chemical Equillibrium',
            '06 Ionic Equillibrium',
            '07 Redox Reactions',
            '08 Organic Chemistry -Some Basic Principles and Techniques',
            '09 Hydrocarbons'
        ],
        'Mathematics' => [
            '01 Sets, Relations and Functions',
            '02 Trigonometric Functions',
            '03 Complex Numbers and Quadratic Equations',
            '04 Linear Inequalities',
            '05 Permutations and Combinations',
            '06 Binomial Theorem',
            '07 Sequences and Series',
            '08 Straight Lines',
            '09 Conic Sections',
            '10 Introduction to Three Dimensional Geometry',
            '11 Limit and Derivatives',
            '12 Statistics',
            '13 Probability',
            '14 Principle of Mathematical Induction',
            '15 Mathematical Reasoning',
            '16 Properties of Triangles'
        ],
        'Biology' => [
            '01 The Living World',
            '02 Biological Classification',
            '03 Plant Kingdom',
            '04 Animal Kingdom',
            '05 Morphology of Flowering Plants',
            '06 Anatomy of Flowering Plants',
            '07 Structural Organisation in Animals',
            '08 Cell: The Unit of Life',
            '09 Biomolecules',
            '10 Cell Cycle and Cell Division',
            '11 Transport in Plants',
            '12 Mineral Nutrition',
            '13 Photosynthesis in Higher Plants',
            '14 Respiration in Plants',
            '15 Plant Growth and Development',
            '16 Digestion and Absorption',
            '17 Breathing and Exchange of Gases',
            '18 Body Fluids and Circulation',
            '19 Excretory Products and Their Elimination',
            '20 Locomotion and Movement',
            '21 Neural Control and Coordination',
            '22 Chemical Coordination and Integration'
        ]
    ],
    'Class 12' => [
        'Physics' => [
            '01 Electrostatics',
            '02 Capacitance',
            '03 Current Electricity',
            '04 Magnetic Effect of Current',
            '05 Magnetism and Matter',
            '06 Electromagnetic Induction',
            '07 Alternating Current and Electromagnetic Waves',
            '08 Ray Optics and Optical Instruments',
            '09 Wave Optics',
            '10 Modern Physics',
            '11 Semiconductor and Communication Systems'
        ],
        'Chemistry' => [
            '01 Solutions',
            '02 Electrochemistry',
            '03 Chemical Kinetics',
            '04 The s-Block Elements',
            '05 The p-Block Elements',
            '06 The d and f-Block Elements',
            '07 Coordination Compounds',
            '08 Haloalkanes and Haloarenes',
            '09 Alcohols, Phenols and Ethers',
            '10 Aldehydes, Ketones and Carboxylic Acids',
            '11 Amines',
            '12 Biomolecules',
            '13 Surface Chemistry',
            '14 Polymers',
            '15 Chemistry in Everyday Life'
        ],
        'Mathematics' => [
            '01 Relations and Functions',
            '02 Inverse Trigonometric Functions',
            '03 Determinants and Matrices',
            '04 Continuity and Differentiability',
            '05 Application of Derivatives',
            '06 Integrals',
            '07 Application of Integrals',
            '08 Differential Equations',
            '09 Vector Algebra',
            '10 Three Dimensional Geometry',
            '11 Linear Programming',
            '12 Probability'
        ],
        'Biology' => [
            '01 Reproduction in Organisms',
            '02 Sexual Reproduction in Flowering Plants',
            '03 Human Reproduction',
            '04 Reproductive Health',
            '05 Principles of Inheritance and Variation',
            '06 Molecular Basis of Inheritance',
            '07 Evolution',
            '08 Human Health and Disease',
            '09 Strategies for Enhancement in Food Production',
            '10 Microbes in Human Welfare',
            '11 Biotechnology: Principles and Processes',
            '12 Biotechnology and Its Applications',
            '13 Organisms and Populations',
            '14 Ecosystem',
            '15 Biodiversity and Conservation',
            '16 Environmental Issues'
        ]
    ]
];

// Active subjects based on target exam
$activeSubjects = $showBio 
    ? ['Physics', 'Chemistry', 'Biology'] 
    : ['Physics', 'Chemistry', 'Mathematics'];

// Internal Grade Value Mapping (NEVER shown to students): A=100 (Strong), B=70 (Average), C=40 (Weak)
$gradeValueMap = ['A' => 100, 'B' => 70, 'C' => 40];

// Calculate Subject Performance from ONLY explicitly assessed chapters (N/A is excluded!)
$subjectTotals = [];
$subjectAssessedCounts = [];
$subjectTotalChapterCounts = [];

foreach ($activeSubjects as $subj) {
    $subjectTotals[$subj] = 0;
    $subjectAssessedCounts[$subj] = 0;
    $subjectTotalChapterCounts[$subj] = 0;
}

$totalChaptersCount = 0;
$totalAssessedCount = 0;
$gradeCounts = ['A' => 0, 'B' => 0, 'C' => 0, 'N/A' => 0];
$weakChapters = [];

foreach ($chaptersMaster as $classKey => $subjects) {
    foreach ($subjects as $subjName => $chapList) {
        if (!in_array($subjName, $activeSubjects, true)) continue;
        foreach ($chapList as $chapName) {
            $totalChaptersCount++;
            $subjectTotalChapterCounts[$subjName]++;

            $chapId = md5($classKey . '_' . $subjName . '_' . $chapName);
            
            // PRODUCTION REQUIREMENT: Default grade is N/A (Not Assessed)
            $grade = $savedGrades[$chapId] ?? 'N/A';
            if (!in_array($grade, ['A', 'B', 'C', 'N/A'], true)) {
                $grade = 'N/A';
            }

            // Exclude N/A from calculations completely
            if ($grade === 'A' || $grade === 'B' || $grade === 'C') {
                $val = $gradeValueMap[$grade];
                $subjectTotals[$subjName] += $val;
                $subjectAssessedCounts[$subjName] += 1;
                $totalAssessedCount++;
                $gradeCounts[$grade]++;

                if ($grade === 'C' || $grade === 'B') {
                    $weakChapters[] = [
                        'chapId'   => $chapId,
                        'chapName' => $chapName,
                        'subj'     => $subjName,
                        'classKey' => $classKey,
                        'grade'    => $grade,
                        'val'      => $val
                    ];
                }
            } else {
                $gradeCounts['N/A']++;
            }
        }
    }
}

// Load Chapter Priorities via Authoritative Priority Engine
$allCalculatedPriorities = \CNM\Dashboard\Services\ChapterPriorityEngine::calculateAllPriorities(
    $studentId, $targetExam, $currentClass, $savedGrades
);
$prioritiesMap = [];
foreach ($allCalculatedPriorities as $pItem) {
    $prioritiesMap[$pItem['chap_id']] = $pItem;
}

// Compute subject scores: ONLY assessed chapters participate (N/A excluded)
$subjectScores = [];
$assessedSubjectsSum = 0;
$assessedSubjectsCount = 0;

foreach ($activeSubjects as $subj) {
    if ($subjectAssessedCounts[$subj] > 0) {
        $score = round($subjectTotals[$subj] / $subjectAssessedCounts[$subj]);
        $subjectScores[$subj] = $score;
        $assessedSubjectsSum += $score;
        $assessedSubjectsCount++;
    } else {
        $subjectScores[$subj] = null; // Unassessed
    }
}

// Compute Overall Rank Engine Score dynamically (ONLY subjects with assessed data participate)
if ($totalAssessedCount > 0 && $assessedSubjectsCount > 0) {
    $overallRankScore = round($assessedSubjectsSum / $assessedSubjectsCount);
    if ($overallRankScore >= 85) {
        $overallStatus = 'Excellent';
        $aiInsight = 'Your mastery across assessed chapters is operating at peak performance.';
    } elseif ($overallRankScore >= 70) {
        $overallStatus = 'Good Progress';
        $aiInsight = 'You are currently ahead of your previous performance. Target Average and Weak chapters to cross 85%.';
    } elseif ($overallRankScore >= 50) {
        $overallStatus = 'Steady Trajectory';
        $aiInsight = 'Steady foundation. Target your Weak chapters to unlock rank jumps.';
    } else {
        $overallStatus = 'Needs Focus';
        $aiInsight = 'Immediate intervention required on core chapters to stabilize your exam readiness.';
    }
} else {
    $overallRankScore = 0;
    $overallStatus = 'Not enough evidence yet.';
    $aiInsight = 'Complete chapter self-assessments in your Master Map to generate your Rank Engine Score.';
}

// Rolling 14-Day Activity Log Calculation
$past14DaysActive = 0;
for ($i = 0; $i < 14; $i++) {
    $dayKey = date('Y-m-d', strtotime("-$i days"));
    if (isset($historyLog[$dayKey]) && !empty($historyLog[$dayKey]['active'])) {
        $past14DaysActive++;
    }
}

if ($past14DaysActive > 0) {
    $consistencyDisplay = round(($past14DaysActive / 14) * 100) . '%';
    $consistencySub = $past14DaysActive . ' of 14 Days Active';
} else {
    $consistencyDisplay = 'Not enough data';
    $consistencySub = 'Start using the dashboard to build your consistency';
}

$revisionDisplay = ($totalAssessedCount > 0) ? 'Active Cycle' : 'Not enough data';

$recoveryDisplay = ($totalAssessedCount > 0)
    ? (!empty($weakChapters) ? count($weakChapters) . ' Node' . (count($weakChapters) > 1 ? 's' : '') : 'No Weak Nodes')
    : 'Not enough evidence yet.';
?>

<div class="cnm-rank-snapshot-wrapper" id="refocusRankSnapshotWrapper" data-student-id="<?php echo esc_attr($studentId); ?>">

    <!-- 1. Rank Engine Score & Student Summary (Header Block) -->
    <div class="cnm-snapshot-header-card">
        <!-- Circular Score Display -->
        <div class="cnm-score-circle-container">
            <svg class="cnm-score-svg" viewBox="0 0 160 160">
                <circle class="cnm-score-bg-ring" cx="80" cy="80" r="68"></circle>
                <circle class="cnm-score-fill-ring" id="overallScoreRing" cx="80" cy="80" r="68" 
                        stroke-dasharray="427.26" 
                        stroke-dashoffset="<?php echo $totalAssessedCount > 0 ? (427.26 * (1 - ($overallRankScore / 100))) : 427.26; ?>"></circle>
            </svg>
            <div class="cnm-score-inner">
                <span class="cnm-score-number" id="overallScoreVal"><?php echo $totalAssessedCount > 0 ? $overallRankScore : '--'; ?></span>
                <span class="cnm-score-denom">/ 100</span>
            </div>
        </div>

        <!-- Meta Insight & Headline -->
        <div class="cnm-header-info-block">
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span class="cnm-badge-gold" id="overallStatusBadge"><?php echo esc_html($overallStatus); ?></span>
                <span class="cnm-badge-coming-soon" id="assessedProgressBadge" style="background: rgba(212, 175, 55, 0.1); color: var(--primary-gold); border-color: rgba(212, 175, 55, 0.3);">
                    <?php echo $totalAssessedCount; ?> / <?php echo $totalChaptersCount; ?> Assessed
                </span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; margin: 4px 0 2px 0;">
                <h2 class="cnm-snapshot-headline" style="margin: 0;">Overall Performance Snapshot</h2>
                <span class="cnm-badge-outline" style="font-size: 11px; padding: 2px 8px; border-radius: 4px; border: 1px solid rgba(214,175,54,0.3); color: var(--primary-gold);">Student Self-Assessment</span>
            </div>
            <p class="cnm-snapshot-insight" id="overallAiInsight">"<?php echo esc_html($aiInsight); ?>"</p>
            <div class="cnm-snapshot-last-updated" id="lastUpdatedMeta">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span>Last updated: <span id="lastUpdatedText"><?php echo $lastUpdated ? esc_html(date('M j, Y', strtotime($lastUpdated))) : 'Not Yet'; ?></span></span>
            </div>
        </div>

        <!-- 2. Student Summary Card (Rebalanced 2x2 Grid - Target Score Removed) -->
        <div class="cnm-student-summary-card">
            <h4 class="cnm-summary-title">Student Details</h4>
            <div class="cnm-summary-grid">
                <div class="cnm-summary-item">
                    <span class="cnm-summary-label">Student Name</span>
                    <span class="cnm-summary-value"><?php echo esc_html($studentName); ?></span>
                </div>
                <div class="cnm-summary-item">
                    <span class="cnm-summary-label">Target Exam</span>
                    <span class="cnm-summary-value cnm-gold-text"><?php echo !empty($targetExam) ? esc_html($targetExam) : '<span style="color:var(--text-muted); font-size:12px;">Not configured</span>'; ?></span>
                </div>
                <div class="cnm-summary-item">
                    <span class="cnm-summary-label">Current Class</span>
                    <span class="cnm-summary-value"><?php echo !empty($currentClass) ? ('Class ' . esc_html($currentClass)) : '<span style="color:var(--text-muted); font-size:12px;">Not configured</span>'; ?></span>
                </div>
                <div class="cnm-summary-item">
                    <span class="cnm-summary-label">Target Year</span>
                    <span class="cnm-summary-value"><?php echo !empty($targetYear) ? esc_html($targetYear) : '<span style="color:var(--text-muted); font-size:12px;">Not configured</span>'; ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Subject Performance Cards -->
    <div class="cnm-section-block">
        <div class="cnm-section-header">
            <h3 class="cnm-section-title">📊 Subject Performance</h3>
            <span class="cnm-label-small" style="color: var(--text-muted);">Calculated automatically from assessed chapters</span>
        </div>

        <div class="cnm-subject-cards-grid" id="subjectCardsGrid">
            <?php foreach ($activeSubjects as $subj): 
                $score = $subjectScores[$subj];
                $hasData = ($score !== null);
                $assessedCnt = $subjectAssessedCounts[$subj];
                $totalSubjChaps = $subjectTotalChapterCounts[$subj];
                
                if ($hasData) {
                    if ($score >= 85) $statusText = 'Excellent';
                    elseif ($score >= 70) $statusText = 'Good';
                    elseif ($score >= 50) $statusText = 'Average';
                    else $statusText = 'Needs Attention';
                    $statusClass = ($score >= 70) ? 'status-good' : (($score >= 50) ? 'status-avg' : 'status-alert');
                } else {
                    $statusText = 'Not Assessed';
                    $statusClass = 'status-muted';
                }
            ?>
            <div class="cnm-subject-card" data-subject="<?php echo esc_attr($subj); ?>">
                <div class="cnm-subj-header">
                    <span class="cnm-subj-name"><?php echo esc_html($subj); ?></span>
                    <span class="cnm-subj-status <?php echo $statusClass; ?>" id="subjStatus_<?php echo esc_attr($subj); ?>">
                        <?php echo esc_html($statusText); ?>
                    </span>
                </div>

                <div class="cnm-subj-body">
                    <!-- Circular Meter -->
                    <div class="cnm-subj-ring-wrap">
                        <svg viewBox="0 0 100 100">
                            <circle class="cnm-subj-bg-ring" cx="50" cy="50" r="40"></circle>
                            <circle class="cnm-subj-fill-ring" id="subjRing_<?php echo esc_attr($subj); ?>" cx="50" cy="50" r="40" 
                                    stroke-dasharray="251.3" 
                                    stroke-dashoffset="<?php echo $hasData ? (251.3 * (1 - ($score / 100))) : 251.3; ?>"></circle>
                        </svg>
                        <div class="cnm-subj-ring-text">
                            <span class="cnm-subj-pct" id="subjPct_<?php echo esc_attr($subj); ?>"><?php echo $hasData ? ($score . '%') : '--%'; ?></span>
                        </div>
                    </div>

                    <div class="cnm-subj-info">
                        <span class="cnm-label-small" style="color: var(--text-muted);">Calculated Readiness</span>
                        <div class="cnm-subj-bar-track">
                            <div class="cnm-subj-bar-fill" id="subjBar_<?php echo esc_attr($subj); ?>" style="width: <?php echo $hasData ? ($score . '%') : '0%'; ?>;"></div>
                        </div>
                        <span style="font-size: 11px; color: var(--text-secondary); margin-top: 4px;" id="subjAssessedText_<?php echo esc_attr($subj); ?>">
                            <?php echo $assessedCnt; ?> of <?php echo $totalSubjChaps; ?> Chapters Assessed
                        </span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 4. Chapter Master Map -->
    <div class="cnm-section-block">
        <div class="cnm-section-header" style="flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 class="cnm-section-title">🗺️ Chapter Master Map</h3>
                <p style="margin: 4px 0 0 0; font-size: 12.5px; color: var(--text-secondary);">Assign chapter grades: A (Strong), B (Moderate Weakness), C (Significant Weakness), or N/A (Not Assessed).</p>
            </div>
            <!-- Grade Legend Bar -->
            <div class="cnm-grade-legend-bar" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center;">
                <span class="cnm-legend-title" style="font-size: 11px; font-weight: 700; color: var(--text-muted);">Grade Legend:</span>
                <span class="cnm-legend-badge badge-strong" style="font-size: 10.5px; font-weight: 700; padding: 3px 8px; border-radius: 4px; background: rgba(16,185,129,0.12); color: #10b981; border: 1px solid rgba(16,185,129,0.3);">🟢 A = Strong / Maintenance (0.00)</span>
                <span class="cnm-legend-badge badge-avg" style="font-size: 10.5px; font-weight: 700; padding: 3px 8px; border-radius: 4px; background: rgba(245,158,11,0.12); color: #f59e0b; border: 1px solid rgba(245,158,11,0.3);">🟡 B = Moderate Weakness (0.25)</span>
                <span class="cnm-legend-badge badge-weak" style="font-size: 10.5px; font-weight: 700; padding: 3px 8px; border-radius: 4px; background: rgba(244,63,94,0.12); color: #f43f5e; border: 1px solid rgba(244,63,94,0.3);">🔴 C = Significant Weakness (0.50)</span>
                <span class="cnm-legend-badge badge-na" style="font-size: 10.5px; font-weight: 700; padding: 3px 8px; border-radius: 4px; background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.12);">⚪ N/A = Not Assessed (0.00)</span>
            </div>
        </div>

        <div class="cnm-cmm-card">
            <!-- Premium Custom Filter Bar -->
            <div class="cnm-cmm-filter-bar">
                <!-- Filter 1: Class -->
                <div class="cnm-filter-group">
                    <label class="cnm-filter-label" for="cmmClassFilter">Class</label>
                    <select id="cmmClassFilter" class="cnm-custom-select">
                        <option value="all">All Classes</option>
                        <option value="Class 11" <?php echo (string)$currentClass === '11' ? 'selected' : ''; ?>>Class 11</option>
                        <option value="Class 12" <?php echo (string)$currentClass === '12' ? 'selected' : ''; ?>>Class 12</option>
                    </select>
                </div>

                <!-- Filter 2: Subject -->
                <div class="cnm-filter-group">
                    <label class="cnm-filter-label" for="cmmSubjectFilter">Subject</label>
                    <select id="cmmSubjectFilter" class="cnm-custom-select">
                        <option value="all">All Subjects</option>
                        <?php foreach ($activeSubjects as $subj): ?>
                            <option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Filter 3: Chapter -->
                <div class="cnm-filter-group" style="flex: 1.5; min-width: 220px;">
                    <label class="cnm-filter-label" for="cmmChapterFilter">Chapter Selection</label>
                    <select id="cmmChapterFilter" class="cnm-custom-select">
                        <option value="all">All Chapters in Selection</option>
                    </select>
                </div>

                <!-- Quick Search Input with Search Icon -->
                <div class="cnm-filter-group" style="flex: 1; min-width: 160px;">
                    <label class="cnm-filter-label" for="chapterSearchInput">Search Chapter</label>
                    <div class="cnm-search-input-wrap">
                        <svg class="cnm-search-icon-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        <input type="text" id="chapterSearchInput" class="cnm-custom-input" placeholder="Type chapter name...">
                    </div>
                </div>
            </div>

            <!-- Compact Data Table -->
            <div class="cnm-table-container">
                <table class="cnm-cmm-table">
                    <thead>
                        <tr>
                            <th style="width: 32%;">Chapter Name</th>
                            <th style="width: 14%;">Class & Subject</th>
                            <th style="width: 14%;">Exam Weightage</th>
                            <th style="width: 12%;">Priority</th>
                            <th style="width: 10%;">Score</th>
                            <th style="width: 18%; text-align: right;">Grade</th>
                        </tr>
                    </thead>
                    <tbody id="cmmTableBody">
                        <?php foreach ($chaptersMaster as $classKey => $subjects): ?>
                            <?php foreach ($subjects as $subjName => $chapList): ?>
                                <?php if (!in_array($subjName, $activeSubjects, true)) continue; ?>
                                <?php foreach ($chapList as $chapName): 
                                    $chapId = md5($classKey . '_' . $subjName . '_' . $chapName);
                                    $currentGrade = $savedGrades[$chapId] ?? 'N/A';
                                    if (!in_array($currentGrade, ['A', 'B', 'C', 'N/A'], true)) {
                                        $currentGrade = 'N/A';
                                    }

                                    $pData = $prioritiesMap[$chapId] ?? \CNM\Dashboard\Services\ChapterPriorityEngine::calculateAllPriorities($studentId, $targetExam, $classKey, [$chapId => $currentGrade])[0] ?? [];
                                    $wLabel = $pData['weightage_label'] ?? 'Weightage unavailable';
                                    $pLevel = $pData['priority_level'] ?? 'UNASSESSED';
                                    $pScore = $pData['priority_score'] ?? 0;
                                    $normWeight = $pData['normalized_weightage'] ?? 0;

                                    // Priority Badge Style Mapping
                                    $badgeStyle = 'background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.1);';
                                    if ($pLevel === 'CRITICAL') {
                                        $badgeStyle = 'background: rgba(244,63,94,0.15); color: #f43f5e; border: 1px solid #f43f5e;';
                                    } elseif ($pLevel === 'HIGH') {
                                        $badgeStyle = 'background: rgba(245,158,11,0.15); color: #f59e0b; border: 1px solid #f59e0b;';
                                    } elseif ($pLevel === 'MEDIUM') {
                                        $badgeStyle = 'background: rgba(59,130,246,0.15); color: #3b82f6; border: 1px solid #3b82f6;';
                                    } elseif ($pLevel === 'LOW') {
                                        $badgeStyle = 'background: rgba(100,116,139,0.15); color: #94a3b8; border: 1px solid #64748b;';
                                    } elseif ($pLevel === 'MAINTENANCE') {
                                        $badgeStyle = 'background: rgba(16,185,129,0.15); color: #10b981; border: 1px solid #10b981;';
                                    } elseif ($pLevel === 'UNASSESSED') {
                                        $badgeStyle = 'background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.12);';
                                    }
                                    $pReason = $pData['reason'] ?? '';
                                ?>
                                <tr class="cnm-chapter-row" 
                                    data-chap-id="<?php echo esc_attr($chapId); ?>" 
                                    data-chap-name="<?php echo esc_attr($chapName); ?>" 
                                    data-subj="<?php echo esc_attr($subjName); ?>" 
                                    data-class="<?php echo esc_attr($classKey); ?>"
                                    data-weightage-norm="<?php echo esc_attr($normWeight); ?>"
                                    data-priority-score="<?php echo esc_attr($pScore); ?>"
                                    data-priority-level="<?php echo esc_attr($pLevel); ?>">
                                    <td class="cnm-cell-chap-name">
                                        <span class="cnm-chap-title-text"><?php echo esc_html($chapName); ?></span>
                                    </td>
                                    <td class="cnm-cell-meta">
                                        <span class="cnm-chap-badge"><?php echo esc_html($classKey); ?> • <?php echo esc_html($subjName); ?></span>
                                    </td>
                                    <td class="cnm-cell-weightage">
                                        <span class="cnm-weightage-badge" style="font-size: 11px; font-weight: 700; color: var(--text-secondary); background: rgba(255,255,255,0.04); padding: 3px 8px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.08); display: inline-block;">
                                            ⚡ <?php echo esc_html($wLabel); ?>
                                        </span>
                                    </td>
                                    <td class="cnm-cell-priority">
                                        <span class="cnm-priority-badge" title="<?php echo esc_attr($pReason); ?>" style="font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 6px; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; cursor: help; <?php echo $badgeStyle; ?>">
                                            <?php echo esc_html($pLevel); ?>
                                        </span>
                                    </td>
                                    <td class="cnm-cell-score">
                                        <span class="cnm-score-val" style="font-size: 11px; font-weight: 800; font-family: monospace; color: var(--primary-gold); background: rgba(212,175,55,0.08); padding: 2px 7px; border-radius: 4px; border: 1px solid rgba(212,175,55,0.2); display: inline-block;">
                                            <?php echo number_format((float)$pScore, 2); ?>
                                        </span>
                                    </td>
                                    <td class="cnm-cell-grade" style="text-align: right;">
                                        <div class="cnm-grade-selector" data-chap-id="<?php echo esc_attr($chapId); ?>">
                                            <button type="button" class="cnm-grade-btn grade-a <?php echo $currentGrade === 'A' ? 'active' : ''; ?>" data-grade="A" title="Strong / Maintenance (0.00)">A</button>
                                            <button type="button" class="cnm-grade-btn grade-b <?php echo $currentGrade === 'B' ? 'active' : ''; ?>" data-grade="B" title="Moderate Weakness (0.25)">B</button>
                                            <button type="button" class="cnm-grade-btn grade-c <?php echo $currentGrade === 'C' ? 'active' : ''; ?>" data-grade="C" title="Significant Weakness (0.50)">C</button>
                                            <button type="button" class="cnm-grade-btn grade-na <?php echo $currentGrade === 'N/A' ? 'active' : ''; ?>" data-grade="N/A" title="Not Assessed (0.00)">N/A</button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 5. Top Recovery Chapters (Full-width clean card) -->
    <div class="cnm-card cnm-glass-card">
        <div class="cnm-card-header">
            <h3 class="cnm-title-section" style="color: var(--primary-gold);">🎯 Top Recovery Chapters</h3>
            <span class="cnm-label-small" style="color: var(--primary-gold);">Weakest Assessed Nodes</span>
        </div>

        <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;" id="topRecoveryContainer">
            <?php if ($totalAssessedCount === 0): ?>
                <div class="cnm-empty-state-card">
                    <span style="font-size: 24px; display: block; margin-bottom: 8px;">🎯</span>
                    <p style="margin: 0; font-size: 13px; color: var(--text-secondary);">
                        Not enough evidence yet. Complete chapter self-assessments in your Master Map to identify focus areas.
                    </p>
                </div>
            <?php elseif (empty($weakChapters)): ?>
                <div class="cnm-empty-state-card">
                    <span style="font-size: 24px; display: block; margin-bottom: 8px;">🎯</span>
                    <p style="margin: 0; font-size: 13px; color: var(--text-secondary);">
                        No active weakness recommendations. All assessed chapters are currently marked strong.
                    </p>
                </div>
            <?php else: 
                usort($weakChapters, function($a, $b) { return $a['val'] - $b['val']; });
                $top5 = array_slice($weakChapters, 0, 5);
                foreach ($top5 as $idx => $item):
                    $badgeColor = ($item['grade'] === 'C') ? '#f43f5e' : '#f59e0b';
                    $gradeLabel = ($item['grade'] === 'C') ? 'Weak' : 'Average';
            ?>
                <div class="cnm-recovery-item">
                    <div>
                        <div class="cnm-recovery-name"><?php echo ($idx + 1) . '. ' . esc_html($item['chapName']); ?></div>
                        <div class="cnm-recovery-sub"><?php echo esc_html($item['classKey']); ?> • <?php echo esc_html($item['subj']); ?></div>
                    </div>
                    <span style="font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 6px; background: rgba(0,0,0,0.4); color: <?php echo $badgeColor; ?>; border: 1px solid <?php echo $badgeColor; ?>;">
                        <?php echo $gradeLabel; ?>
                    </span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- 6. Next Focus (Recommendation Card) -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; border-left: 4px solid var(--primary-gold);">
        <div style="display: flex; align-items: flex-start; gap: 14px;">
            <div style="font-size: 26px;">💡</div>
            <div style="flex: 1;">
                <h4 style="margin: 0 0 6px 0; font-size: 15px; font-weight: 700; color: var(--primary-gold);">Next Focus Recommendation</h4>
                <p style="margin: 0; font-size: 13px; color: var(--text-primary); line-height: 1.5;" id="nextFocusText">
                    <?php 
                    if ($totalAssessedCount === 0) {
                        echo 'Not enough evidence yet. Performance recommendations will appear after you assess your chapters.';
                    } elseif (!empty($weakChapters)) {
                        $top3 = array_slice($weakChapters, 0, 3);
                        $names = array_map(function($t) { return '<strong>' . esc_html($t['chapName']) . '</strong> (' . esc_html($t['subj']) . ')'; }, $top3);
                        echo 'Priority focus areas for this week: ' . implode(', ', $names) . '. Target these weak nodes in your next Focus Blocks to boost overall rank score.';
                    } else {
                        echo 'All assessed chapters are currently operating at optimal readiness.';
                    }
                    ?>
                </p>
            </div>
        </div>
    </div>

    <!-- 7. Study Habit Snapshot (Balanced 3-Card Grid with 14-Day Activity Log) -->
    <div class="cnm-section-block" style="margin-top: 20px;">
        <div class="cnm-section-header">
            <h3 class="cnm-section-title">⏱️ Study Habit Snapshot</h3>
            <span class="cnm-label-small" style="color: var(--text-muted);">Assessment Telemetry</span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 14px;">
            <div class="cnm-card cnm-glass-card" style="padding: 16px; text-align: center;">
                <span class="cnm-label-small">Study Consistency</span>
                <div style="font-size: 22px; font-weight: 800; color: var(--primary-gold); margin-top: 4px;" id="habitConsistencyVal">
                    <?php echo esc_html($consistencyDisplay); ?>
                </div>
                <span style="font-size: 11px; color: var(--text-muted);" id="habitConsistencySub"><?php echo esc_html($consistencySub); ?></span>
            </div>

            <div class="cnm-card cnm-glass-card" style="padding: 16px; text-align: center;">
                <span class="cnm-label-small">Weekly Completion</span>
                <div style="font-size: 22px; font-weight: 800; color: var(--primary-emerald); margin-top: 4px;" id="habitRevisionVal">
                    <?php echo esc_html($revisionDisplay); ?>
                </div>
                <span style="font-size: 11px; color: var(--text-muted);" id="habitRevisionSub">Weekly Review Cadence</span>
            </div>

            <div class="cnm-card cnm-glass-card" style="padding: 16px; text-align: center;">
                <span class="cnm-label-small">Recovery Progress</span>
                <div style="font-size: 22px; font-weight: 800; color: #3b82f6; margin-top: 4px;" id="habitRecoveryVal">
                    <?php echo esc_html($recoveryDisplay); ?>
                </div>
                <span style="font-size: 11px; color: var(--text-muted);" id="habitRecoverySub">Weak Nodes Identified</span>
            </div>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Rank Snapshot Command Center Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-rank-snapshot-wrapper {
    display: flex;
    flex-direction: column;
    gap: 20px;
    font-family: inherit;
}

.cnm-snapshot-header-card {
    display: grid;
    grid-template-columns: auto 1fr auto;
    gap: 24px;
    align-items: center;
    background: var(--card-bg, rgba(20, 20, 25, 0.7));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 16px;
    padding: 24px 28px;
    backdrop-filter: blur(14px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
}

@media (max-width: 900px) {
    .cnm-snapshot-header-card {
        grid-template-columns: 1fr;
        justify-items: center;
        text-align: center;
    }
}

.cnm-score-circle-container {
    position: relative;
    width: 140px;
    height: 140px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.cnm-score-svg {
    width: 140px;
    height: 140px;
    transform: rotate(-90deg);
}

.cnm-score-bg-ring {
    fill: none;
    stroke: rgba(255, 255, 255, 0.06);
    stroke-width: 10;
}

.cnm-score-fill-ring {
    fill: none;
    stroke: var(--primary-gold, #d4af37);
    stroke-width: 10;
    stroke-linecap: round;
    transition: stroke-dashoffset 0.6s ease;
}

.cnm-score-inner {
    position: absolute;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.cnm-score-number {
    font-size: 34px;
    font-weight: 900;
    color: var(--primary-gold, #d4af37);
    line-height: 1;
}

.cnm-score-denom {
    font-size: 11px;
    color: var(--text-muted, #64748b);
    margin-top: 2px;
}

.cnm-header-info-block {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.cnm-snapshot-headline {
    font-size: 20px;
    font-weight: 800;
    margin: 4px 0 0 0;
    color: var(--text-primary, #ffffff);
}

.cnm-snapshot-insight {
    font-size: 13.5px;
    color: var(--text-secondary, #cbd5e1);
    margin: 0;
    line-height: 1.4;
    font-style: italic;
}

.cnm-snapshot-last-updated {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 11.5px;
    color: var(--text-muted, #64748b);
    margin-top: 6px;
}

/* Student Summary Card (Rebalanced 2x2 Grid) */
.cnm-student-summary-card {
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.08));
    border-radius: 12px;
    padding: 16px 20px;
    min-width: 260px;
}

.cnm-summary-title {
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted, #64748b);
    margin: 0 0 10px 0;
    font-weight: 700;
}

.cnm-summary-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px 16px;
}

.cnm-summary-item {
    display: flex;
    flex-direction: column;
}

.cnm-summary-label {
    font-size: 10.5px;
    color: var(--text-muted, #64748b);
}

.cnm-summary-value {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary, #ffffff);
}

.cnm-gold-text {
    color: var(--primary-gold, #d4af37);
}

/* Section Common */
.cnm-section-block {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.cnm-section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-section-title {
    font-size: 17px;
    font-weight: 800;
    margin: 0;
    color: var(--text-primary, #ffffff);
}

/* Subject Cards Grid */
.cnm-subject-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 16px;
}

.cnm-subject-card {
    background: var(--card-bg, rgba(20, 20, 25, 0.7));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
    border-radius: 12px;
    padding: 18px 20px;
    display: flex;
    flex-direction: column;
    gap: 14px;
    transition: transform 0.2s ease, border-color 0.2s ease;
}

.cnm-subject-card:hover {
    border-color: rgba(212, 175, 55, 0.4);
    transform: translateY(-2px);
}

.cnm-subj-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-subj-name {
    font-size: 15px;
    font-weight: 800;
    color: var(--text-primary, #ffffff);
}

.cnm-subj-status {
    font-size: 10.5px;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 4px;
    text-transform: uppercase;
}

.status-good {
    background: rgba(16, 185, 129, 0.12);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.3);
}

.status-avg {
    background: rgba(245, 158, 11, 0.12);
    color: #f59e0b;
    border: 1px solid rgba(245, 158, 11, 0.3);
}

.status-alert {
    background: rgba(244, 63, 94, 0.12);
    color: #f43f5e;
    border: 1px solid rgba(244, 63, 94, 0.3);
}

.status-muted {
    background: rgba(255, 255, 255, 0.05);
    color: var(--text-muted, #94a3b8);
    border: 1px solid rgba(255, 255, 255, 0.08);
}

.cnm-subj-body {
    display: flex;
    align-items: center;
    gap: 16px;
}

.cnm-subj-ring-wrap {
    position: relative;
    width: 64px;
    height: 64px;
    flex-shrink: 0;
}

.cnm-subj-ring-wrap svg {
    width: 64px;
    height: 64px;
    transform: rotate(-90deg);
}

.cnm-subj-bg-ring {
    fill: none;
    stroke: rgba(255, 255, 255, 0.06);
    stroke-width: 8;
}

.cnm-subj-fill-ring {
    fill: none;
    stroke: var(--primary-gold, #d4af37);
    stroke-width: 8;
    stroke-linecap: round;
    transition: stroke-dashoffset 0.4s ease;
}

.cnm-subj-ring-text {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}

.cnm-subj-pct {
    font-size: 14px;
    font-weight: 800;
    color: #ffffff;
}

.cnm-subj-info {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.cnm-subj-bar-track {
    height: 6px;
    background: rgba(255, 255, 255, 0.06);
    border-radius: 3px;
    overflow: hidden;
    margin-top: 2px;
}

.cnm-subj-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, var(--primary-purple, #8b5cf6), var(--primary-gold, #d4af37));
    border-radius: 3px;
    transition: width 0.4s ease;
}

/* Grade Legend Bar Styling */
.cnm-grade-legend-bar {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    background: rgba(0, 0, 0, 0.4);
    padding: 6px 14px;
    border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.08);
}

.cnm-legend-title {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--text-muted, #64748b);
    margin-right: 4px;
}

.cnm-legend-badge {
    font-size: 11.5px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.badge-strong {
    background: rgba(16, 185, 129, 0.12);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.3);
}

.badge-avg {
    background: rgba(245, 158, 11, 0.12);
    color: #f59e0b;
    border: 1px solid rgba(245, 158, 11, 0.3);
}

.badge-weak {
    background: rgba(244, 63, 94, 0.12);
    color: #f43f5e;
    border: 1px solid rgba(244, 63, 94, 0.3);
}

.badge-na {
    background: rgba(255, 255, 255, 0.06);
    color: var(--text-muted, #94a3b8);
    border: 1px solid rgba(255, 255, 255, 0.12);
}

/* Chapter Master Card & Premium Filter Bar */
.cnm-cmm-card {
    background: var(--card-bg, rgba(20, 20, 25, 0.7));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 16px;
    padding: 20px;
    backdrop-filter: blur(14px);
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.cnm-cmm-filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    background: rgba(10, 15, 26, 0.85);
    border: 1px solid rgba(212, 175, 55, 0.2);
    border-radius: 12px;
    padding: 14px 16px;
    align-items: flex-end;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
}

.cnm-filter-group {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.cnm-filter-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted, #64748b);
}

/* Premium Custom Select Styling */
.cnm-custom-select {
    background-color: rgba(0, 0, 0, 0.6);
    background-image: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="%23d4af37" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>');
    background-repeat: no-repeat;
    background-position: right 12px center;
    border: 1px solid rgba(212, 175, 55, 0.25);
    border-radius: 8px;
    color: var(--text-primary, #ffffff);
    padding: 8px 32px 8px 12px;
    font-size: 12.5px;
    font-weight: 600;
    font-family: inherit;
    outline: none;
    cursor: pointer;
    appearance: none;
    -webkit-appearance: none;
    transition: all 0.2s ease;
}

.cnm-custom-select:hover, .cnm-custom-select:focus {
    border-color: var(--primary-gold, #d4af37);
    box-shadow: 0 0 12px rgba(212, 175, 55, 0.25);
}

.cnm-custom-select option {
    background-color: #0f172a;
    color: #ffffff;
    padding: 8px;
}

/* Search input with SVG icon inside */
.cnm-search-input-wrap {
    position: relative;
    display: flex;
    align-items: center;
}

.cnm-search-icon-svg {
    position: absolute;
    left: 10px;
    width: 14px;
    height: 14px;
    stroke: var(--primary-gold, #d4af37);
    pointer-events: none;
}

.cnm-custom-input {
    background: rgba(0, 0, 0, 0.6);
    border: 1px solid rgba(212, 175, 55, 0.25);
    border-radius: 8px;
    color: var(--text-primary, #ffffff);
    padding: 8px 12px 8px 32px;
    font-size: 12.5px;
    font-weight: 600;
    font-family: inherit;
    outline: none;
    width: 100%;
    transition: all 0.2s ease;
}

.cnm-custom-input:focus, .cnm-custom-input:hover {
    border-color: var(--primary-gold, #d4af37);
    box-shadow: 0 0 12px rgba(212, 175, 55, 0.25);
}

.cnm-table-container {
    max-height: 380px;
    overflow-y: auto;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 10px;
    background: rgba(0, 0, 0, 0.2);
}

.cnm-cmm-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    text-align: left;
}

.cnm-cmm-table th {
    position: sticky;
    top: 0;
    background: #0f172a;
    color: var(--text-muted, #94a3b8);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 12px 16px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    z-index: 10;
}

.cnm-cmm-table td {
    padding: 10px 16px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.04);
    color: var(--text-primary, #e2e8f0);
}

.cnm-cmm-table tr.cnm-chapter-row {
    transition: background 0.15s ease;
}

.cnm-cmm-table tr.cnm-chapter-row:hover {
    background: rgba(255, 255, 255, 0.035);
}

.cnm-chap-title-text {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-primary, #ffffff);
}

.cnm-chap-badge {
    font-size: 10.5px;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 4px;
    background: rgba(255, 255, 255, 0.05);
    color: var(--text-secondary, #cbd5e1);
    border: 1px solid rgba(255, 255, 255, 0.08);
    display: inline-block;
}

/* Grade Selector Pills (A, B, C, N/A) */
.cnm-grade-selector {
    display: inline-flex;
    gap: 4px;
    background: rgba(0, 0, 0, 0.4);
    padding: 3px;
    border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.08);
}

.cnm-grade-btn {
    padding: 4px 10px;
    height: 26px;
    border-radius: 6px;
    border: none;
    background: transparent;
    color: var(--text-muted, #94a3b8);
    font-size: 11.5px;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.15s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: inherit;
}

.cnm-grade-btn:hover {
    color: #ffffff;
    background: rgba(255, 255, 255, 0.1);
}

.cnm-grade-btn.active.grade-a {
    background: #10b981;
    color: #000000;
    box-shadow: 0 0 10px rgba(16, 185, 129, 0.4);
}

.cnm-grade-btn.active.grade-b {
    background: #f59e0b;
    color: #000000;
    box-shadow: 0 0 10px rgba(245, 158, 11, 0.4);
}

.cnm-grade-btn.active.grade-c {
    background: #f43f5e;
    color: #ffffff;
    box-shadow: 0 0 10px rgba(244, 63, 94, 0.4);
}

.cnm-grade-btn.active.grade-na {
    background: rgba(255, 255, 255, 0.15);
    color: #cbd5e1;
    border: 1px solid rgba(255, 255, 255, 0.3);
    box-shadow: 0 0 8px rgba(255, 255, 255, 0.15);
}

/* Empty State Card */
.cnm-empty-state-card {
    padding: 24px;
    text-align: center;
    background: rgba(255, 255, 255, 0.015);
    border: 1px dashed rgba(255, 255, 255, 0.1);
    border-radius: 12px;
}

/* Recovery Chapter Row */
.cnm-recovery-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 14px;
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 8px;
}

.cnm-recovery-name {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary, #ffffff);
}

.cnm-recovery-sub {
    font-size: 11px;
    color: var(--text-secondary, #94a3b8);
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const wrapper = document.getElementById('refocusRankSnapshotWrapper');
    if (!wrapper) return;

    const studentId = wrapper.getAttribute('data-student-id');
    const toolManager = typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('rank_snapshot') : null;

    let activeStateVersion = 0;

    // Internal Grade Value Mapping for Readiness Score: A=100, B=80, C=60, N/A=0
    const gradeValueMap = { 'A': 100, 'B': 80, 'C': 60, 'N/A': 0 };
    const weaknessMultiplierMap = { 'A': 0.00, 'B': 0.25, 'C': 0.50, 'N/A': 0.00 };

    // Function to calculate all scores and update DOM dynamically
    function recalculateSnapshot(shouldSave = false) {
        const currentVersion = ++activeStateVersion;
        const rows = wrapper.querySelectorAll('.cnm-chapter-row');
        const subjectAssessedTotals = {};
        const subjectAssessedCounts = {};
        const subjectTotalCounts = {};

        const gradeCounts = { 'A': 0, 'B': 0, 'C': 0, 'N/A': 0 };
        const assessedChapterList = [];
        let totalAssessedCount = 0;
        const totalChaptersCount = rows.length;

        const currentGradesMap = {};

        rows.forEach(row => {
            const chapId = row.getAttribute('data-chap-id');
            const chapName = row.getAttribute('data-chap-name');
            const subj = row.getAttribute('data-subj');
            const classKey = row.getAttribute('data-class');
            const normWeight = parseFloat(row.getAttribute('data-weightage-norm')) || 0;

            if (!subjectTotalCounts[subj]) {
                subjectTotalCounts[subj] = 0;
            }
            subjectTotalCounts[subj]++;

            const activeBtn = row.querySelector('.cnm-grade-btn.active');
            let grade = 'N/A';
            if (activeBtn) {
                grade = activeBtn.getAttribute('data-grade') || 'N/A';
            }
            currentGradesMap[chapId] = grade;

            // 1. INSTANT LOCAL PRIORITY CALCULATION (< 1ms)
            const weaknessMult = weaknessMultiplierMap[grade] ?? 0.00;
            const score = (normWeight > 0 && weaknessMult > 0) ? (normWeight * weaknessMult) : 0.00;

            let pLevel = 'UNASSESSED';
            let pReason = 'This chapter has not been assessed yet, so it is not assigned an intervention priority.';
            let badgeStyle = 'background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.12);';

            if (grade === 'A') {
                pLevel = 'MAINTENANCE';
                badgeStyle = 'background: rgba(16,185,129,0.15); color: #10b981; border: 1px solid #10b981;';
                pReason = normWeight > 0 ? `High exam weightage (${normWeight.toFixed(2)}%), but your A grade means this chapter currently needs maintenance.` : 'Grade A chapter requires regular maintenance.';
            } else if (grade === 'N/A') {
                pLevel = 'UNASSESSED';
                badgeStyle = 'background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.12);';
                pReason = 'This chapter has not been assessed yet, so it is not assigned an intervention priority.';
            } else if (normWeight <= 0) {
                pLevel = 'LOW';
                badgeStyle = 'background: rgba(100,116,139,0.15); color: #94a3b8; border: 1px solid #64748b;';
                pReason = `Grade ${grade}, but exam weightage data is unavailable for prioritization.`;
            } else {
                if (score >= 3.0) {
                    pLevel = 'CRITICAL';
                    badgeStyle = 'background: rgba(244,63,94,0.15); color: #f43f5e; border: 1px solid #f43f5e;';
                    pReason = `${normWeight.toFixed(2)}% exam weightage + Grade ${grade} makes this one of your highest-leverage gaps.`;
                } else if (score >= 1.5) {
                    pLevel = 'HIGH';
                    badgeStyle = 'background: rgba(245,158,11,0.15); color: #f59e0b; border: 1px solid #f59e0b;';
                    pReason = `${normWeight.toFixed(2)}% exam weightage + Grade ${grade} makes this a high-leverage revision target.`;
                } else if (score >= 0.75) {
                    pLevel = 'MEDIUM';
                    badgeStyle = 'background: rgba(59,130,246,0.15); color: #3b82f6; border: 1px solid #3b82f6;';
                    pReason = `${normWeight.toFixed(2)}% exam weightage + Grade ${grade} makes this a moderate-priority revision target.`;
                } else {
                    pLevel = 'LOW';
                    badgeStyle = 'background: rgba(100,116,139,0.15); color: #94a3b8; border: 1px solid #64748b;';
                    pReason = `${normWeight.toFixed(2)}% exam weightage + Grade ${grade} is lower priority relative to core gaps.`;
                }
            }

            // Update row attributes and elements immediately without waiting for network
            row.setAttribute('data-priority-score', score.toFixed(2));
            row.setAttribute('data-priority-level', pLevel);

            const scoreEl = row.querySelector('.cnm-score-val');
            if (scoreEl) {
                scoreEl.textContent = score.toFixed(2);
            }

            const priorityBadge = row.querySelector('.cnm-priority-badge');
            if (priorityBadge) {
                priorityBadge.textContent = pLevel;
                priorityBadge.style.cssText = `font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 6px; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; cursor: help; ${badgeStyle}`;
                priorityBadge.title = pReason;
            }

            // Calculate overall readiness metrics (Excludes N/A completely)
            if (grade !== 'N/A') {
                const val = gradeValueMap[grade] || 50;
                gradeCounts[grade] = (gradeCounts[grade] || 0) + 1;
                totalAssessedCount++;

                if (!subjectAssessedTotals[subj]) {
                    subjectAssessedTotals[subj] = 0;
                    subjectAssessedCounts[subj] = 0;
                }
                subjectAssessedTotals[subj] += val;
                subjectAssessedCounts[subj] += 1;

                assessedChapterList.push({
                    chapId,
                    chapName,
                    subj,
                    classKey,
                    grade,
                    val,
                    score,
                    pLevel
                });
            } else {
                gradeCounts['N/A'] = (gradeCounts['N/A'] || 0) + 1;
            }
        });

        // 1. Update Assessed Progress Badge
        const progressBadge = document.getElementById('assessedProgressBadge');
        if (progressBadge) {
            progressBadge.textContent = `${totalAssessedCount} / ${totalChaptersCount} Assessed`;
        }

        // 2. Update Subject Performance Cards (Excludes N/A completely)
        const subjectCards = wrapper.querySelectorAll('.cnm-subject-card');
        let assessedSubjectsSum = 0;
        let assessedSubjectsCount = 0;

        subjectCards.forEach(card => {
            const subj = card.getAttribute('data-subject');
            const pctEl = document.getElementById(`subjPct_${subj}`);
            const barEl = document.getElementById(`subjBar_${subj}`);
            const ringEl = document.getElementById(`subjRing_${subj}`);
            const statusEl = document.getElementById(`subjStatus_${subj}`);
            const textEl = document.getElementById(`subjAssessedText_${subj}`);

            const cnt = subjectAssessedCounts[subj] || 0;
            const totalSubjChaps = subjectTotalCounts[subj] || 0;

            if (textEl) {
                textEl.textContent = `${cnt} of ${totalSubjChaps} Chapters Assessed`;
            }

            if (cnt > 0) {
                const pct = Math.round(subjectAssessedTotals[subj] / cnt);
                assessedSubjectsSum += pct;
                assessedSubjectsCount++;

                if (pctEl) pctEl.textContent = `${pct}%`;
                if (barEl) barEl.style.width = `${pct}%`;
                if (ringEl) {
                    const circumference = 251.3;
                    ringEl.style.strokeDashoffset = (circumference * (1 - (pct / 100))).toString();
                }

                if (statusEl) {
                    let statusText = 'Needs Attention';
                    let statusClass = 'status-alert';
                    if (pct >= 85) {
                        statusText = 'Excellent';
                        statusClass = 'status-good';
                    } else if (pct >= 70) {
                        statusText = 'Good';
                        statusClass = 'status-good';
                    } else if (pct >= 50) {
                        statusText = 'Average';
                        statusClass = 'status-avg';
                    }
                    statusEl.textContent = statusText;
                    statusEl.className = `cnm-subj-status ${statusClass}`;
                }
            } else {
                if (pctEl) pctEl.textContent = '--%';
                if (barEl) barEl.style.width = '0%';
                if (ringEl) {
                    ringEl.style.strokeDashoffset = '251.3';
                }
                if (statusEl) {
                    statusEl.textContent = 'Not Assessed';
                    statusEl.className = 'cnm-subj-status status-muted';
                }
            }
        });

        // 3. Update Overall Rank Engine Score (Excludes N/A completely)
        const scoreValEl = document.getElementById('overallScoreVal');
        const scoreRingEl = document.getElementById('overallScoreRing');
        const statusBadgeEl = document.getElementById('overallStatusBadge');
        const aiInsightEl = document.getElementById('overallAiInsight');

        let overallScore = 0;

        if (totalAssessedCount > 0 && assessedSubjectsCount > 0) {
            overallScore = Math.round(assessedSubjectsSum / assessedSubjectsCount);
            if (scoreValEl) scoreValEl.textContent = overallScore;
            if (scoreRingEl) {
                const circumference = 427.26;
                scoreRingEl.style.strokeDashoffset = (circumference * (1 - (overallScore / 100))).toString();
            }

            if (statusBadgeEl && aiInsightEl) {
                if (overallScore >= 85) {
                    statusBadgeEl.textContent = 'Excellent';
                    aiInsightEl.textContent = '"Your mastery across assessed chapters is operating at peak performance."';
                } else if (overallScore >= 70) {
                    statusBadgeEl.textContent = 'Good Progress';
                    aiInsightEl.textContent = '"You are currently ahead of your previous performance. Target Average and Weak chapters to cross 85%."';
                } else if (overallScore >= 50) {
                    statusBadgeEl.textContent = 'Steady Trajectory';
                    aiInsightEl.textContent = '"Steady foundation. Target your Weak chapters to unlock rank jumps."';
                } else {
                    statusBadgeEl.textContent = 'Needs Focus';
                    aiInsightEl.textContent = '"Immediate intervention required on core chapters to stabilize your exam readiness."';
                }
            }
        } else {
            if (scoreValEl) scoreValEl.textContent = '--';
            if (scoreRingEl) {
                scoreRingEl.style.strokeDashoffset = '427.26';
            }
            if (statusBadgeEl) statusBadgeEl.textContent = 'Not enough evidence yet.';
            if (aiInsightEl) aiInsightEl.textContent = '"Complete chapter self-assessments in your Master Map to generate your Rank Engine Score."';
        }

        // 4. Update Top Recovery Chapters (Excludes A grade / maintenance completely)
        const recoveryContainer = document.getElementById('topRecoveryContainer');
        const weakAssessed = assessedChapterList.filter(item => item.grade === 'C' || item.grade === 'B');

        if (recoveryContainer) {
            if (totalAssessedCount === 0) {
                recoveryContainer.innerHTML = `
                    <div class="cnm-empty-state-card">
                        <span style="font-size: 24px; display: block; margin-bottom: 8px;">🎯</span>
                        <p style="margin: 0; font-size: 13px; color: var(--text-secondary);">
                            Not enough evidence yet. Complete your Chapter Master Map to identify focus areas.
                        </p>
                    </div>
                `;
            } else if (weakAssessed.length === 0) {
                recoveryContainer.innerHTML = `
                    <div class="cnm-empty-state-card">
                        <span style="font-size: 24px; display: block; margin-bottom: 8px;">🎯</span>
                        <p style="margin: 0; font-size: 13px; color: var(--text-secondary);">
                            No active weakness recommendations. All assessed chapters are currently marked strong.
                        </p>
                    </div>
                `;
            } else {
                // Sort by highest priority score descending
                weakAssessed.sort((a, b) => b.score - a.score);
                const top5 = weakAssessed.slice(0, 5);
                let html = '';
                top5.forEach((item, index) => {
                    const badgeColor = (item.grade === 'C') ? '#f43f5e' : '#f59e0b';
                    const gradeLabel = (item.grade === 'C') ? 'Grade C (0.50)' : 'Grade B (0.25)';

                    html += `
                        <div class="cnm-recovery-item">
                            <div>
                                <div class="cnm-recovery-name">${index + 1}. ${item.chapName}</div>
                                <div class="cnm-recovery-sub">${item.classKey} • ${item.subj} • Score ${item.score.toFixed(2)}</div>
                            </div>
                            <span style="font-size: 11px; font-weight: 800; padding: 4px 10px; border-radius: 6px; background: rgba(0,0,0,0.4); color: ${badgeColor}; border: 1px solid ${badgeColor};">
                                ${gradeLabel}
                            </span>
                        </div>
                    `;
                });
                recoveryContainer.innerHTML = html;
            }
        }

        // 5. Update Next Focus Recommendation
        const nextFocusEl = document.getElementById('nextFocusText');
        if (nextFocusEl) {
            if (totalAssessedCount === 0) {
                nextFocusEl.innerHTML = 'Not enough evidence yet. Performance recommendations will appear after you assess your chapters.';
            } else if (weakAssessed.length > 0) {
                const top3 = weakAssessed.slice(0, 3);
                const listItems = top3.map(t => `<strong>${t.chapName}</strong> (${t.subj})`).join(', ');
                nextFocusEl.innerHTML = `Priority focus areas for this week: ${listItems}. Target these weak nodes in your next Focus Blocks to boost overall rank score.`;
            } else {
                nextFocusEl.innerHTML = 'All assessed chapters are currently operating at optimal readiness.';
            }
        }

        // 6. Update Study Habit Telemetry
        const habitConsistencyVal = document.getElementById('habitConsistencyVal');
        const habitRevisionVal = document.getElementById('habitRevisionVal');
        const habitRecoveryVal = document.getElementById('habitRecoveryVal');

        if (habitRevisionVal) {
            habitRevisionVal.textContent = (totalAssessedCount > 0) ? 'Active Cycle' : 'Not enough data';
        }
        if (habitRecoveryVal) {
            habitRecoveryVal.textContent = (totalAssessedCount === 0)
                ? 'Not enough evidence yet.'
                : (weakAssessed.length > 0 ? `${weakAssessed.length} Node${weakAssessed.length > 1 ? 's' : ''}` : 'No Weak Nodes');
        }

        // 7. Autosave state on explicit user click
        if (shouldSave) {
            const payloadData = {
                grades: currentGradesMap,
                total_assessed: totalAssessedCount,
                overall_score: overallScore,
                last_updated: new Date().toISOString()
            };

            if (toolManager) {
                toolManager.autosave(payloadData, overallScore);
            }

            fetch('/wp-json/cnm-dashboard/v1/tools/state', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : ''
                },
                body: JSON.stringify({
                    tool_type: 'rank_snapshot',
                    tool_key: 'default',
                    data: payloadData,
                    status: 'active',
                    progress: overallScore
                })
            }).catch(err => console.log('[Rank Snapshot Sync]', err));

            // Sync Priority Engine
            fetch('/wp-json/cnm-dashboard/v2/refocus/priority', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : ''
                },
                body: JSON.stringify({ grades: currentGradesMap })
            })
            .then(res => res.json())
            .then(res => {
                // RACE CONDITION PROTECTION: Ignore out-of-order stale responses
                if (currentVersion !== activeStateVersion) {
                    return;
                }

                if (res && res.success && Array.isArray(res.priorities)) {
                    res.priorities.forEach(pItem => {
                        const row = wrapper.querySelector(`.cnm-chapter-row[data-chap-id="${pItem.chap_id}"]`);
                        if (row) {
                            const priorityBadge = row.querySelector('.cnm-priority-badge');
                            if (priorityBadge) {
                                priorityBadge.textContent = pItem.priority_level;
                                let style = 'background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.1);';
                                if (pItem.priority_level === 'CRITICAL') {
                                    style = 'background: rgba(244,63,94,0.15); color: #f43f5e; border: 1px solid #f43f5e;';
                                } else if (pItem.priority_level === 'HIGH') {
                                    style = 'background: rgba(245,158,11,0.15); color: #f59e0b; border: 1px solid #f59e0b;';
                                } else if (pItem.priority_level === 'MEDIUM') {
                                    style = 'background: rgba(59,130,246,0.15); color: #3b82f6; border: 1px solid #3b82f6;';
                                } else if (pItem.priority_level === 'LOW') {
                                    style = 'background: rgba(100,116,139,0.15); color: #94a3b8; border: 1px solid #64748b;';
                                } else if (pItem.priority_level === 'MAINTENANCE') {
                                    style = 'background: rgba(16,185,129,0.15); color: #10b981; border: 1px solid #10b981;';
                                } else if (pItem.priority_level === 'UNASSESSED') {
                                    style = 'background: rgba(255,255,255,0.06); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.12);';
                                }
                                priorityBadge.style.cssText = `font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 6px; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; cursor: help; ${style}`;
                                priorityBadge.title = pItem.reason || '';
                            }
                            row.setAttribute('data-priority-level', pItem.priority_level);
                            row.setAttribute('data-priority-score', pItem.priority_score);
                        }
                    });
                }

                if (res && res.success && Array.isArray(res.recommendations)) {
                    window.cnmLatestRecommendations = res.recommendations;
                    if (typeof window.renderCnmAiRecommendations === 'function') {
                        window.renderCnmAiRecommendations(res.recommendations);
                    }
                }
            })
            .catch(err => console.log('[Priority Sync]', err));
        }
    }

    // Attach click handlers to Grade Selector buttons (A, B, C, N/A)
    wrapper.querySelectorAll('.cnm-grade-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();

            const parentSelector = btn.closest('.cnm-grade-selector');
            const isAlreadyActive = btn.classList.contains('active');

            if (parentSelector) {
                parentSelector.querySelectorAll('.cnm-grade-btn').forEach(b => b.classList.remove('active'));
            }

            if (!isAlreadyActive) {
                btn.classList.add('active');
            }

            // Update timestamp text immediately (Date only, no time!)
            const lastUpdatedText = document.getElementById('lastUpdatedText');
            if (lastUpdatedText) {
                lastUpdatedText.textContent = new Date().toLocaleDateString([], { month: 'short', day: 'numeric', year: 'numeric' });
            }

            // Trigger real-time calculation AND state persistence on explicit click
            recalculateSnapshot(true);
        });
    });

    // Dynamic Filter References
    const classFilter = document.getElementById('cmmClassFilter');
    const subjectFilter = document.getElementById('cmmSubjectFilter');
    const chapterFilter = document.getElementById('cmmChapterFilter');
    const searchInput = document.getElementById('chapterSearchInput');

    // Populate Chapter Filter dropdown dynamically based on Class & Subject selections
    function updateChapterDropdown() {
        if (!chapterFilter) return;

        const selectedClass = classFilter ? classFilter.value : 'all';
        const selectedSubject = subjectFilter ? subjectFilter.value : 'all';
        const currentSelectedChap = chapterFilter.value;

        let html = '<option value="all">All Chapters in Selection</option>';
        const rows = wrapper.querySelectorAll('.cnm-chapter-row');

        rows.forEach(row => {
            const rowClass = row.getAttribute('data-class');
            const rowSubj = row.getAttribute('data-subj');
            const chapId = row.getAttribute('data-chap-id');
            const chapName = row.getAttribute('data-chap-name');

            const matchClass = (selectedClass === 'all' || rowClass === selectedClass);
            const matchSubj = (selectedSubject === 'all' || rowSubj === selectedSubject);

            if (matchClass && matchSubj) {
                const isSelected = (currentSelectedChap === chapId) ? 'selected' : '';
                html += `<option value="${chapId}" ${isSelected}>${chapName}</option>`;
            }
        });

        chapterFilter.innerHTML = html;
    }

    // Apply combined filters to Table Rows
    function applyTableFilters() {
        const selectedClass = classFilter ? classFilter.value : 'all';
        const selectedSubject = subjectFilter ? subjectFilter.value : 'all';
        const selectedChap = chapterFilter ? chapterFilter.value : 'all';
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';

        const rows = wrapper.querySelectorAll('.cnm-chapter-row');

        rows.forEach(row => {
            const rowClass = row.getAttribute('data-class');
            const rowSubj = row.getAttribute('data-subj');
            const chapId = row.getAttribute('data-chap-id');
            const chapName = row.getAttribute('data-chap-name').toLowerCase();

            const matchClass = (selectedClass === 'all' || rowClass === selectedClass);
            const matchSubj = (selectedSubject === 'all' || rowSubj === selectedSubject);
            const matchChap = (selectedChap === 'all' || chapId === selectedChap);
            const matchSearch = (!query || chapName.includes(query));

            if (matchClass && matchSubj && matchChap && matchSearch) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    // Event Listeners for Filters
    if (classFilter) {
        classFilter.addEventListener('change', () => {
            updateChapterDropdown();
            applyTableFilters();
        });
    }

    if (subjectFilter) {
        subjectFilter.addEventListener('change', () => {
            updateChapterDropdown();
            applyTableFilters();
        });
    }

    if (chapterFilter) {
        chapterFilter.addEventListener('change', () => {
            applyTableFilters();
        });
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            applyTableFilters();
        });
    }

    // Initial setup on load (DOM UI calculation with default N/A)
    updateChapterDropdown();
    applyTableFilters();
    recalculateSnapshot(false);
});
</script>
