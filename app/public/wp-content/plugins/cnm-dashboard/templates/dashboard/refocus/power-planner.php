<?php
/**
 * Component: REFOCUS -> Weekly Power Planner Visual Execution Dashboard
 * 
 * Premium visual execution dashboard for weekly focus block allocation matching 2nd reference screenshot.
 * Features:
 * - Table layout: fixed width distribution (100% fit, zero horizontal scrollbar)
 * - Navigation: Sleek Pill Buttons matching Date Box typography
 * - Time Blocks: ☀️ Morning (6 AM-9 AM), 🌤️ Late Morning (9 AM-12 PM), ☀️ Afternoon (12 PM-3 PM), 🌇 Evening (6 PM-8 PM), 🌙 Night (7 PM-10 PM)
 * - Removed Upcoming Mock Test card to decongest right sidebar
 * - Table Bottom Progress Bar & Status Indicators (✓ Completed, ○ Pending, ⚡ In Progress)
 * - Bottom Coaching Tip & Quote strip: "A good plan today is a great rank tomorrow. — CNM System Labs"
 * 
 * Variables:
 * - $dto: DashboardDTO
 */

$studentId = $dto->studentId ?? get_current_user_id();
$user = get_userdata($studentId);
$studentName = $dto->userName ?? ($user ? $user->display_name : 'Student');

$targetExam = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE';
$targetExam = strtoupper(trim($targetExam));
$currentClass = get_user_meta($studentId, 'cnm_class', true) ?: '12';

$showBio = ($targetExam === 'NEET');
$activeSubjects = $showBio 
    ? ['Physics', 'Chemistry', 'Biology'] 
    : ['Physics', 'Chemistry', 'Mathematics'];

// Asia/Kolkata consistent timezone for Review Queue
$kolkataTz = new \DateTimeZone('Asia/Kolkata');
$nowKolkata = new \DateTimeImmutable('now', $kolkataTz);
$todayDateKolkata = $nowKolkata->format('Y-m-d');
$defaultReviewDate = $nowKolkata->modify('+1 day')->format('Y-m-d');

// Load persisted planner state from UniversalToolRepository
$repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$savedState = $repo->getCurrentState($studentId, 'power_planner', 'default');
$savedData = ($savedState && isset($savedState->data_decoded)) ? $savedState->data_decoded : [];

$schemaVersion = $savedData['schemaVersion'] ?? 1;
$allPlannerMap = $savedData['planner'] ?? [];

// Load Rank Snapshot grades (unified subtopic & chapter assessment profiles) for Weak Node Recovery Rule
$rankState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
$rankData = ($rankState && isset($rankState->data_decoded) && is_array($rankState->data_decoded)) ? $rankState->data_decoded : [];
if (empty($rankData)) {
    $metaRankData = get_user_meta($studentId, 'cnm_chapter_grades_data', true);
    if (is_array($metaRankData)) {
        $rankData = $metaRankData;
    }
}
$rankProfiles = \CNM\Dashboard\Services\ChapterPriorityEngine::extractChapterAssessmentProfiles($rankData, (int) $studentId);
$rankSnapshotGrades = [];
foreach ($rankProfiles as $chapKey => $prof) {
    if (!empty($prof['effective_grade'])) {
        $rankSnapshotGrades[(string) $chapKey] = (string) $prof['effective_grade'];
    }
}

// Load Weekly Focus Recommendations from ChapterPriorityEngine using unified profiles
$allPrioritiesForCheck = \CNM\Dashboard\Services\ChapterPriorityEngine::calculateAllPriorities($studentId, $targetExam, 'all', $rankSnapshotGrades, $rankProfiles);
$hasBcCandidates = !empty(array_filter($allPrioritiesForCheck, function($item) {
    return in_array($item['grade'], ['B', 'C'], true) && !empty($item['weightage_available']) && ($item['priority_score'] ?? 0) > 0;
}));

$aiRecommendations = \CNM\Dashboard\Services\ChapterPriorityEngine::getWeeklyRecommendations(
    $studentId, $targetExam, 'all', 3
);

$daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$timeBlocks  = [
    'Morning'      => ['time' => '6 AM – 9 AM',   'icon' => '☀️'],
    'Late Morning' => ['time' => '9 AM – 12 PM',  'icon' => '🌤️'],
    'Afternoon'    => ['time' => '12 PM – 3 PM',  'icon' => '☀️'],
    'Evening'      => ['time' => '6 PM – 8 PM',   'icon' => '🌇'],
    'Night'        => ['time' => '7 PM – 10 PM',  'icon' => '🌙']
];

/**
 * Master Chapter Dataset for Dynamic Dropdown
 */
$chaptersMaster = [
    'Physics' => [
        'Class 11' => ['01 Units & Measurements', '02 Motion in a Straight Line', '03 Motion in a Plane', '04 Laws of Motion', '05 Work Energy Power', '06 Rotational Motion', '07 Gravitation', '08 Thermodynamics', '09 SHM & Waves'],
        'Class 12' => ['01 Electrostatics', '02 Current Electricity', '03 Magnetism', '04 EMI & AC', '05 Ray Optics', '06 Wave Optics', '07 Modern Physics', '08 Semiconductors']
    ],
    'Chemistry' => [
        'Class 11' => ['01 Basic Concepts', '02 Structure of Atom', '03 Periodic Classification', '04 Chemical Bonding', '05 Thermodynamics', '06 Equilibrium', '07 Hydrocarbons'],
        'Class 12' => ['01 Solutions', '02 Electrochemistry', '03 Chemical Kinetics', '04 d & f Block Elements', '05 Coordination Compounds', '06 Organic Chemistry', '07 Biomolecules']
    ],
    'Mathematics' => [
        'Class 11' => ['01 Sets & Functions', '02 Trigonometry', '03 Complex Numbers', '04 Permutations & Combinations', '05 Sequences & Series', '06 Straight Lines', '07 Conic Sections', '08 Limits & Derivatives'],
        'Class 12' => ['01 Matrices & Determinants', '02 Continuity & Differentiability', '03 Application of Derivatives', '04 Integrals', '05 Differential Equations', '06 Vectors & 3D', '07 Probability']
    ],
    'Biology' => [
        'Class 11' => ['01 Living World', '02 Biological Classification', '03 Plant Kingdom', '04 Animal Kingdom', '05 Cell Biology', '06 Plant Physiology', '07 Human Physiology'],
        'Class 12' => ['01 Reproduction', '02 Genetics & Evolution', '03 Biotechnology', '04 Biology in Human Welfare', '05 Ecology']
    ]
];

$approvedTaskTypes = ['Theory', 'Problem Solving', 'Revision', 'PYQs', 'Mock Test', 'Mock Analysis', 'Concept Review'];
?>

<div class="cnm-planner-wrapper" id="refocusPlannerWrapper"
     data-student-id="<?php echo esc_attr($studentId); ?>"
     data-exam-type="<?php echo esc_attr($targetExam); ?>"
     data-class="<?php echo esc_attr($currentClass); ?>"
     data-today-date="<?php echo esc_attr($todayDateKolkata); ?>"
     data-today-kolkata="<?php echo esc_attr($todayDateKolkata); ?>"
     data-default-review-date="<?php echo esc_attr($defaultReviewDate); ?>">

    <!-- Return to Plan & REFOCUS Navigation -->
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid var(--line); flex-wrap: wrap; gap: 8px;">
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <a class="btn text" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" style="font-weight: 600; display: inline-flex; align-items: center; gap: 6px; font-size: 13px;">← REFOCUS Overview</a>
            <a class="btn text" href="#plan" style="font-weight: 600; display: inline-flex; align-items: center; gap: 6px; font-size: 13px;">← Weekly Planner Hub</a>
            <a class="btn text" href="#refocus-blueprint" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('refocus-blueprint');return false;}" style="font-weight: 600; display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--gold);">90-Day Blueprint ↗</a>
        </div>
        <span class="tag gold">REFOCUS · POWER PLANNER</span>
    </div>

    <!-- 1. Hero Header Bar -->
    <div class="cnm-planner-header-bar">
        <div class="cnm-planner-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-planner-icon-badge">⚡</div>
                <div>
                    <h2 class="cnm-planner-main-title">WEEKLY POWER PLANNER</h2>
                    <p class="cnm-planner-sub-title">Plan your week. Execute with focus. Win your rank.</p>
                </div>
            </div>
        </div>

        <!-- Date Header Navigation with Inner Arrow Icons inside Date Box -->
        <div class="cnm-planner-header-nav" style="display: flex; align-items: center; gap: 8px;">
            <div class="cnm-date-display-box" style="display: flex; align-items: center; gap: 10px; background: rgba(0,0,0,0.5); border: 1px solid rgba(255,255,255,0.15); border-radius: 10px; padding: 5px 10px;">
                <button type="button" class="cnm-date-arrow-btn" id="prevDayBtn" title="Previous Day" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.1); color: var(--primary-gold); cursor: pointer; font-size: 16px; font-weight: 800; display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s ease;">
                    ‹
                </button>
                
                <span id="selectedDateTitle" style="font-size: 13.5px; font-weight: 800; color: var(--primary-gold);">Monday, 3 Aug 2026</span>
                <span class="today-badge" id="selectedTodayBadge" style="display: none; background: var(--primary-gold); color: #000; font-size: 9.5px; font-weight: 900; padding: 2px 7px; border-radius: 4px; text-transform: uppercase;">TODAY</span>
                
                <button type="button" class="cnm-date-arrow-btn" id="nextDayBtn" title="Next Day" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.1); color: var(--primary-gold); cursor: pointer; font-size: 16px; font-weight: 800; display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 6px; transition: all 0.2s ease;">
                    ›
                </button>
            </div>
        </div>
    </div>

    <!-- 2. Top Controls Bar & Legend -->
    <div class="cnm-planner-controls-bar">
        <div style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap;">
            <!-- Subject Color Legend -->
            <div class="cnm-planner-legend">
                <span class="cnm-legend-item tag-physics">Physics</span>
                <span class="cnm-legend-item tag-chemistry"><?php echo $showBio ? 'Biology' : 'Chemistry'; ?></span>
                <span class="cnm-legend-item tag-math"><?php echo $showBio ? 'Chemistry' : 'Mathematics'; ?></span>
                <span class="cnm-legend-item tag-tests">Tests</span>
                <span class="cnm-legend-item tag-mocks">Mocks</span>
                <span class="cnm-legend-item tag-planning">Planning</span>
                <span class="cnm-legend-item tag-revision">Revision</span>
            </div>
        </div>

        <button type="button" class="cnm-btn-theme-gold" id="openAddBlockModalBtn" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000000; font-weight: 900; border: none; border-radius: 8px; padding: 9px 22px; font-size: 13px; cursor: pointer; box-shadow: 0 4px 14px rgba(212, 175, 55, 0.35); transition: all 0.2s ease;">+ Add Task</button>
    </div>

    <!-- 2b. ACTIVE RECALL REVIEW QUEUE (COLLAPSIBLE) -->
    <div class="cnm-review-queue-section cnm-card cnm-glass-card" id="cnmReviewQueueSection" style="margin-bottom: 20px; padding: 16px 20px; border: 1px solid rgba(212, 175, 55, 0.25); background: linear-gradient(180deg, rgba(20, 20, 20, 0.75) 0%, rgba(12, 12, 12, 0.9) 100%); border-radius: 12px; box-shadow: 0 8px 24px rgba(0,0,0,0.45);">
        <!-- Header Strip -->
        <div class="cnm-rq-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; cursor: pointer;" id="cnmRqToggleHeader">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div style="width: 34px; height: 34px; border-radius: 8px; background: rgba(212, 175, 55, 0.15); border: 1px solid rgba(212, 175, 55, 0.35); display: flex; align-items: center; justify-content: center; font-size: 17px; color: var(--primary-gold);">
                    ⚡
                </div>
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h3 style="margin: 0; font-size: 14px; font-weight: 900; letter-spacing: 0.6px; color: #ffffff; text-transform: uppercase;">
                            Active Recall Review Queue
                        </h3>
                        <div style="display: flex; gap: 6px; align-items: center;" id="cnmRqBadgesRow">
                            <span class="cnm-rq-badge cnm-rq-badge-overdue" id="rqBadgeOverdue" style="display: none; background: rgba(239, 68, 68, 0.2); color: #FCA5A5; border: 1px solid rgba(239, 68, 68, 0.4); font-size: 10.5px; font-weight: 800; padding: 2px 8px; border-radius: 12px;">Overdue: <strong id="rqCountOverdue">0</strong></span>
                            <span class="cnm-rq-badge cnm-rq-badge-today" id="rqBadgeToday" style="display: none; background: rgba(212, 175, 55, 0.2); color: #FDE047; border: 1px solid rgba(212, 175, 55, 0.4); font-size: 10.5px; font-weight: 800; padding: 2px 8px; border-radius: 12px;">Due Today: <strong id="rqCountToday">0</strong></span>
                            <span class="cnm-rq-badge cnm-rq-badge-upcoming" id="rqBadgeUpcoming" style="background: rgba(59, 130, 246, 0.15); color: #93C5FD; border: 1px solid rgba(59, 130, 246, 0.3); font-size: 10.5px; font-weight: 800; padding: 2px 8px; border-radius: 12px;">Upcoming (7d): <strong id="rqCountUpcoming">0</strong></span>
                        </div>
                    </div>
                    <p style="margin: 3px 0 0 0; font-size: 11.5px; color: var(--text-muted);">
                        Spaced retrieval with transparent interval defaults (1, 3, 7, 14, 30 days). Student-reported recall outcomes.
                    </p>
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 10px;" onclick="event.stopPropagation();">
                <button type="button" class="cnm-btn-theme-gold" id="openAddReviewItemBtn" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000; font-weight: 900; border: none; border-radius: 7px; padding: 7px 16px; font-size: 12px; cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 12px rgba(212,175,55,0.3); transition: all 0.2s ease;">
                    <span>+</span> Add Review Item
                </button>
                <button type="button" class="cnm-rq-toggle-btn" id="cnmRqToggleBtn" title="Toggle Review Queue" style="background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); color: var(--primary-gold); width: 30px; height: 30px; border-radius: 6px; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 15px; transition: transform 0.2s ease;">
                    ▾
                </button>
            </div>
        </div>

        <!-- Collapsible Body Content -->
        <div class="cnm-rq-body" id="cnmRqBody" style="margin-top: 14px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 14px;">
            <!-- Filter Tabs -->
            <div style="display: flex; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; align-items: center;">
                <button type="button" class="cnm-rq-tab-btn active" data-tab="all" style="background: rgba(212, 175, 55, 0.2); color: var(--primary-gold); border: 1px solid rgba(212, 175, 55, 0.4); padding: 5px 12px; font-size: 11.5px; font-weight: 800; border-radius: 6px; cursor: pointer;">
                    All (Due & Upcoming)
                </button>
                <button type="button" class="cnm-rq-tab-btn" data-tab="overdue" style="background: rgba(255,255,255,0.05); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.1); padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 6px; cursor: pointer;">
                    Overdue (<span id="rqTabCountOverdue">0</span>)
                </button>
                <button type="button" class="cnm-rq-tab-btn" data-tab="today" style="background: rgba(255,255,255,0.05); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.1); padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 6px; cursor: pointer;">
                    Due Today (<span id="rqTabCountToday">0</span>)
                </button>
                <button type="button" class="cnm-rq-tab-btn" data-tab="upcoming" style="background: rgba(255,255,255,0.05); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.1); padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 6px; cursor: pointer;">
                    Upcoming 7 Days (<span id="rqTabCountUpcoming">0</span>)
                </button>
                <button type="button" class="cnm-rq-tab-btn" data-tab="archived" style="background: rgba(255,255,255,0.05); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.1); padding: 5px 12px; font-size: 11.5px; font-weight: 700; border-radius: 6px; cursor: pointer; margin-left: auto;">
                    📦 Archived (<span id="rqCountArchived">0</span>)
                </button>
            </div>

            <!-- Items List Container -->
            <div id="cnmRqItemsContainer" style="display: flex; flex-direction: column; gap: 10px;">
                <div style="text-align: center; padding: 20px 0; color: var(--text-muted); font-size: 12px;">
                    Loading review queue... ⏳
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Main Workspace Grid Layout -->
    <div class="cnm-planner-grid-layout">

        <!-- MAIN PLANNER CONTAINER (DE-CONGESTED 7-COLUMN TABLE) -->
        <div class="cnm-planner-grid-container">
            <div class="cnm-card cnm-glass-card" style="padding: 16px; box-shadow: 0 12px 32px rgba(0,0,0,0.4);">
                
                <table class="cnm-planner-table">
                    <thead>
                        <tr>
                            <th style="width: 110px;">Time Block</th>
                            <?php foreach ($daysOfWeek as $day): ?>
                            <th class="day-col-header" data-day="<?php echo esc_attr($day); ?>">
                                <div style="font-size: 12px; font-weight: 800; letter-spacing: 0.5px;"><?php echo strtoupper(substr($day, 0, 3)); ?></div>
                                <div style="font-size: 10px; opacity: 0.7; font-weight: 600; text-transform: none; margin-top: 2px;"><?php echo $day; ?></div>
                                <span class="today-badge col-badge" style="display: none; margin-top: 2px;">TODAY</span>
                            </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($timeBlocks as $blockName => $bMeta): ?>
                        <tr>
                            <td class="time-block-label">
                                <div style="font-size: 16px; margin-bottom: 2px;"><?php echo $bMeta['icon']; ?></div>
                                <strong><?php echo esc_html($blockName); ?></strong>
                                <span><?php echo esc_html($bMeta['time']); ?></span>
                            </td>
                            <?php foreach ($daysOfWeek as $day): ?>
                            <td class="planner-cell day-cell" data-day="<?php echo esc_attr($day); ?>" data-slot="<?php echo esc_attr($blockName); ?>">
                                <div class="cell-blocks-wrap" id="cell_<?php echo esc_attr($day . '_' . $blockName); ?>">
                                    <!-- Dynamic Study Cards Rendered Here -->
                                </div>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Bottom Table Execution Progress Strip (Matching 2nd Reference Screenshot) -->
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 16px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.08); flex-wrap: wrap; gap: 12px;">
                    <div style="display: flex; align-items: center; gap: 12px; flex: 1; max-width: 400px;">
                        <span style="font-size: 12px; font-weight: 700; color: var(--text-secondary); white-space: nowrap;">Progress this Week</span>
                        <div style="flex: 1; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; overflow: hidden;">
                            <div id="tableBottomProgressFill" style="width: 0%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%); transition: width 0.3s ease;"></div>
                        </div>
                        <span style="font-size: 12px; font-weight: 800; color: var(--primary-gold);" id="tableBottomProgressText">0%</span>
                    </div>

                    <div style="display: flex; align-items: center; gap: 16px; font-size: 11.5px; color: var(--text-secondary);">
                        <span style="display: flex; align-items: center; gap: 4px;"><span style="color: #10b981; font-weight: 800;">✓</span> Completed</span>
                        <span style="display: flex; align-items: center; gap: 4px;"><span style="color: #f59e0b; font-weight: 800;">○</span> Pending</span>
                        <span style="display: flex; align-items: center; gap: 4px;"><span style="color: #60a5fa; font-weight: 800;">⚡</span> In Progress</span>
                    </div>
                </div>

            </div>
        </div>

        <!-- RIGHT SIDEBAR (CLEAN, NO UNNECESSARY DATA) -->
        <div class="cnm-planner-sidebar">
            
            <!-- AI RECOMMENDED FOCUS Card (Weightage-Aware Chapter Priority Engine) -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-gold);">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                    <div>
                        <h3 class="cnm-title-section" style="font-size: 13px; color: var(--primary-gold);">🤖 AI RECOMMENDED FOCUS</h3>
                        <span style="font-size: 10px; color: var(--text-muted); display: block; margin-top: 2px;">Rank Snapshot + Exam Weightage</span>
                    </div>
                    <span class="cnm-label-small cnm-badge-gold">Rank Engine</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px;" id="aiRecContainer">
                    <?php if (empty($aiRecommendations)): ?>
                        <div style="font-size: 12px; color: var(--text-secondary); text-align: center; padding: 14px 10px; background: rgba(0,0,0,0.25); border-radius: 8px; border: 1px dashed rgba(255,255,255,0.1);">
                            <?php if (!empty($hasBcCandidates)): ?>
                                🎯 All current high-priority chapters have been allocated to this week's planner.
                            <?php else: ?>
                                🎯 You're currently in maintenance mode. No high-priority B/C chapters require immediate planner allocation.
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <?php foreach ($aiRecommendations as $rIdx => $rec): 
                            $rBadgeColor = '#f43f5e';
                            if ($rec['priority_level'] === 'HIGH') $rBadgeColor = '#f59e0b';
                            if ($rec['priority_level'] === 'MEDIUM') $rBadgeColor = '#3b82f6';
                            if ($rec['priority_level'] === 'LOW') $rBadgeColor = '#64748b';
                            if ($rec['priority_level'] === 'MAINTENANCE') $rBadgeColor = '#10b981';
                            $pScore = $rec['priority_score'] ?? 0;
                        ?>
                            <div class="cnm-rec-item" style="background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 12px; display: flex; flex-direction: column; gap: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                                    <div>
                                        <div style="font-size: 12.5px; font-weight: 800; color: #ffffff; line-height: 1.3;">
                                            <?php echo ($rIdx + 1) . '. ' . esc_html($rec['chapter']); ?>
                                        </div>
                                        <div style="font-size: 11px; color: var(--text-secondary); margin-top: 2px;">
                                            <?php echo esc_html($rec['subject']); ?> • <?php echo esc_html($rec['class_level']); ?> • Grade <?php echo esc_html($rec['grade']); ?> • <?php echo esc_html($rec['weightage_label']); ?> • Score <?php echo number_format((float)$pScore, 2); ?>
                                        </div>
                                    </div>
                                    <span style="font-size: 9.5px; font-weight: 800; padding: 2px 7px; border-radius: 4px; background: rgba(0,0,0,0.4); color: <?php echo $rBadgeColor; ?>; border: 1px solid <?php echo $rBadgeColor; ?>; white-space: nowrap;">
                                        <?php echo esc_html($rec['priority_level']); ?>
                                    </span>
                                </div>

                                <div style="font-size: 11px; color: #d1d5db; line-height: 1.4; font-style: italic; background: rgba(255,255,255,0.03); padding: 6px 8px; border-radius: 6px; border-left: 2px solid <?php echo $rBadgeColor; ?>;">
                                    "<?php echo esc_html($rec['reason']); ?>"
                                </div>

                                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 2px;">
                                    <span style="font-size: 10.5px; color: var(--text-muted);">
                                        Rec: <?php echo (int)$rec['recommended_blocks']; ?> Focus Block<?php echo $rec['recommended_blocks'] > 1 ? 's' : ''; ?>
                                    </span>
                                    <button type="button" class="cnm-btn-schedule-block" 
                                            data-chap-name="<?php echo esc_attr($rec['chapter']); ?>"
                                            data-subject="<?php echo esc_attr($rec['subject']); ?>"
                                            data-class="<?php echo esc_attr($rec['class_level']); ?>"
                                            style="background: rgba(212,175,55,0.15); border: 1px solid var(--primary-gold); color: var(--primary-gold); font-size: 10.5px; font-weight: 700; padding: 4px 10px; border-radius: 6px; cursor: pointer; transition: all 0.2s ease;">
                                        + Schedule Block
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Week Summary Execution Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                    <h3 class="cnm-title-section" style="font-size: 13px;">📋 WEEK SUMMARY</h3>
                    <span class="cnm-label-small cnm-badge-gold">Execution</span>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 14px;">
                    <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 20px; font-weight: 900; color: #ffffff; display: block;" id="sidebarTotalTasks">0</span>
                        <span style="font-size: 10.5px; color: var(--text-muted);">Total Tasks</span>
                    </div>
                    <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 20px; font-weight: 900; color: #10b981; display: block;" id="sidebarCompTasks">0</span>
                        <span style="font-size: 10.5px; color: var(--text-muted);">Completed</span>
                    </div>
                    <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 20px; font-weight: 900; color: #60a5fa; display: block;" id="sidebarProgTasks">0</span>
                        <span style="font-size: 10.5px; color: var(--text-muted);">In Progress</span>
                    </div>
                    <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 10px; text-align: center;">
                        <span style="font-size: 20px; font-weight: 900; color: #f59e0b; display: block;" id="sidebarPendTasks">0</span>
                        <span style="font-size: 10.5px; color: var(--text-muted);">Pending</span>
                    </div>
                </div>

                <div style="margin-top: 14px;">
                    <div style="display: flex; justify-content: space-between; font-size: 11.5px; font-weight: 700; margin-bottom: 6px;">
                        <span>Completion Rate</span>
                        <span style="color: var(--primary-gold);" id="sidebarCompRateText">0%</span>
                    </div>
                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div id="sidebarCompRateBar" style="width: 0%; height: 100%; background: #10b981; transition: width 0.3s ease;"></div>
                    </div>
                </div>
            </div>

            <!-- Focus Subjects Distribution Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px;">
                    <h3 class="cnm-title-section" style="font-size: 13px;">🎯 FOCUS SUBJECTS</h3>
                    <span class="cnm-label-small cnm-badge-purple"><?php echo esc_html($targetExam); ?></span>
                </div>
                <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 12px;" id="subjectDistributionWrap">
                    <!-- Dynamic Subject Focus Items Rendered Here -->
                </div>
            </div>

            <!-- AI Weekly Strategy / Planner Intelligence Card -->
            <div class="cnm-card cnm-glass-card" style="padding: 16px; border-left: 4px solid var(--primary-purple);">
                <div style="font-size: 11px; font-weight: 800; color: #A78BFA; text-transform: uppercase; margin-bottom: 4px;">🤖 AI Weekly Strategy</div>
                <div style="font-size: 12px; color: var(--text-primary); line-height: 1.4;" id="plannerIntelligenceList">
                    Maintain balanced focus distribution across Physics, Chemistry, and Math throughout this week.
                </div>
            </div>

        </div>

    </div>

    <!-- 4. Bottom Coaching Tip Strip (Matching 2nd Reference Screenshot) -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 18px; padding: 16px 22px; border-left: 4px solid var(--primary-gold);">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div style="font-size: 22px;">💡</div>
                <div>
                    <h4 style="margin: 0 0 2px 0; font-size: 13.5px; font-weight: 800; color: var(--primary-gold);">Planner Tip</h4>
                    <p style="margin: 0; font-size: 12.5px; color: var(--text-secondary);">
                        Plan your week on Sunday. Follow the plan with discipline. Review & improve every week.
                    </p>
                </div>
            </div>

            <div style="font-size: 12px; font-style: italic; color: rgba(255,255,255,0.7); text-align: right;">
                “A good plan today is a great rank tomorrow.” — <strong style="color: var(--primary-gold); font-style: normal;">CNM System Labs</strong>
            </div>
        </div>
    </div>

    <!-- 4b. NEXT STEP FOOTER (STUDENT OS GUIDED FLOW) -->
    <div class="cnm-planner-next-step-footer" style="margin-top: 18px; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px 22px;">
        <span style="font-size: 13px; color: var(--text-muted); flex: 1;">Ready to execute? Start your deep work session:</span>
        <a href="#" class="cnm-nav-link" data-target="refocus-focus-block" style="display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 700; color: var(--primary-gold); text-decoration: none; padding: 8px 16px; border: 1px solid rgba(245,158,11,0.35); border-radius: 8px;">
            <span>→</span> Start Focus Block
        </a>
    </div>

    <!-- 5. ADD / EDIT TASK MODAL DIALOG -->
    <div class="cnm-modal-backdrop" id="addBlockModal" style="display: none;">
        <div class="cnm-modal-dialog">
            <div class="cnm-modal-header">
                <h3 class="cnm-modal-title" id="modalTitle">⚡ Add Focus Task</h3>
                <button type="button" class="cnm-modal-close-btn" id="closeBlockModalBtn">&times;</button>
            </div>
            
            <form id="studyBlockForm">
                <input type="hidden" id="editingBlockId" value="">
                <input type="hidden" id="editingBlockDate" value="">
                
                <div class="cnm-form-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <!-- Day -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockDay">Day</label>
                        <select id="blockDay" class="cnm-select" required>
                            <?php foreach ($daysOfWeek as $day): ?>
                                <option value="<?php echo esc_attr($day); ?>"><?php echo esc_html($day); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Time Slot -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockSlot">Time Slot</label>
                        <select id="blockSlot" class="cnm-select" required>
                            <?php foreach ($timeBlocks as $bName => $bMeta): ?>
                                <option value="<?php echo esc_attr($bName); ?>"><?php echo esc_html($bName); ?> (<?php echo esc_html($bMeta['time']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Subject (Strict Onboarding Filtering) -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockSubject">Subject</label>
                        <select id="blockSubject" class="cnm-select" required>
                            <?php foreach ($activeSubjects as $subj): ?>
                                <option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Chapter (Dynamic Dropdown) -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockChapter">Chapter</label>
                        <select id="blockChapter" class="cnm-select" required>
                            <option value="">Select Chapter...</option>
                        </select>
                    </div>

                    <!-- Task Type (Approved List) -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockTaskType">Task Type</label>
                        <select id="blockTaskType" class="cnm-select" required>
                            <?php foreach ($approvedTaskTypes as $tt): ?>
                                <option value="<?php echo esc_attr($tt); ?>"><?php echo esc_html($tt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Duration (mins) -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockDuration">Duration (Mins)</label>
                        <select id="blockDuration" class="cnm-select" required>
                            <option value="30">30 mins</option>
                            <option value="45">45 mins</option>
                            <option value="60" selected>60 mins (1 hr)</option>
                            <option value="90">90 mins (1.5 hrs)</option>
                            <option value="120">120 mins (2 hrs)</option>
                            <option value="180">180 mins (3 hrs)</option>
                        </select>
                    </div>

                    <!-- Priority -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockPriority">Priority</label>
                        <select id="blockPriority" class="cnm-select">
                            <option value="High">High</option>
                            <option value="Medium" selected>Medium</option>
                            <option value="Low">Low</option>
                        </select>
                    </div>

                    <!-- Status -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="blockStatus">Status</label>
                        <select id="blockStatus" class="cnm-select">
                            <option value="Not Started" selected>Not Started</option>
                            <option value="In Progress">In Progress</option>
                            <option value="Completed">Completed</option>
                        </select>
                    </div>
                </div>

                <!-- Notes -->
                <div class="cnm-form-group" style="margin-top: 14px;">
                    <label class="cnm-form-label" for="blockNotes">Notes / Objectives</label>
                    <textarea id="blockNotes" class="cnm-select" style="width: 100%; height: 70px; padding: 10px;" rows="2" placeholder="e.g. Focus on solving 25 PYQ questions..."></textarea>
                </div>

                <div class="cnm-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
                    <button type="button" class="cnm-btn-modal-delete" id="deleteBlockBtn" style="display: none; margin-right: auto; background: rgba(239, 68, 68, 0.15); color: #F87171; border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px; padding: 9px 18px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Delete Task</button>
                    <button type="button" class="cnm-btn-modal-cancel" id="cancelBlockModalBtn" style="background: rgba(255,255,255,0.06); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 9px 20px; font-size: 12.5px; font-weight: 700; cursor: pointer; transition: all 0.2s ease;">Cancel</button>
                    <button type="submit" class="cnm-btn-modal-save" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000000; font-weight: 900; border: none; border-radius: 8px; padding: 9px 24px; font-size: 13px; cursor: pointer; box-shadow: 0 4px 14px rgba(212, 175, 55, 0.35); transition: all 0.2s ease;">Save Task</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 6. MOVE TASK ACCESSIBLE MODAL DIALOG (TOUCH & KEYBOARD) -->
    <div class="cnm-modal-backdrop" id="moveTaskModal" style="display: none;">
        <div class="cnm-modal-dialog" style="max-width: 440px;">
            <div class="cnm-modal-header">
                <h3 class="cnm-modal-title" style="display: flex; align-items: center; gap: 8px;">
                    <span style="color: var(--primary-gold);">⇄</span> Move Focus Task
                </h3>
                <button type="button" class="cnm-modal-close-btn" id="closeMoveTaskModalBtn">&times;</button>
            </div>
            <div style="padding: 20px 24px;">
                <p id="moveTaskChapterName" style="margin: 0 0 16px 0; font-size: 13.5px; font-weight: 800; color: var(--primary-gold); line-height: 1.3;"></p>
                <input type="hidden" id="moveTaskId" value="">
                <input type="hidden" id="moveTaskFromDate" value="">

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="moveTaskDestinationDay">Destination Day</label>
                        <select id="moveTaskDestinationDay" class="cnm-select" style="width: 100%;">
                        </select>
                    </div>

                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="moveTaskDestinationSlot">Destination Time Slot</label>
                        <select id="moveTaskDestinationSlot" class="cnm-select" style="width: 100%;">
                            <option value="Morning">Morning (6 AM – 9 AM)</option>
                            <option value="Late Morning">Late Morning (9 AM – 12 PM)</option>
                            <option value="Afternoon">Afternoon (12 PM – 3 PM)</option>
                            <option value="Evening">Evening (6 PM – 8 PM)</option>
                            <option value="Night">Night (7 PM – 10 PM)</option>
                        </select>
                    </div>

                    <div class="cnm-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 10px;">
                        <button type="button" class="cnm-btn-modal-cancel" id="cancelMoveTaskModalBtn" style="background: rgba(255,255,255,0.06); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 8px 18px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Cancel</button>
                        <button type="button" class="cnm-btn-modal-save" id="confirmMoveTaskBtn" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000; font-weight: 900; border: none; border-radius: 8px; padding: 8px 22px; font-size: 12.5px; cursor: pointer;">Confirm Move</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 7. REVIEW ITEM MODAL (ADD / EDIT) -->
    <div class="cnm-modal-backdrop" id="reviewItemModal" style="display: none;">
        <div class="cnm-modal-dialog" style="max-width: 540px;">
            <div class="cnm-modal-header">
                <h3 class="cnm-modal-title" id="reviewItemModalTitle">⚡ Add Review Item</h3>
                <button type="button" class="cnm-modal-close-btn" id="closeReviewItemModalBtn">&times;</button>
            </div>

            <form id="reviewItemForm" style="padding: 20px 24px;">
                <input type="hidden" id="rqEditItemUid" value="">
                <input type="hidden" id="rqEditVersion" value="">

                <div id="rqItemConflictAlert" style="display: none; background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); border-radius: 8px; padding: 12px 14px; margin-bottom: 14px; font-size: 12px; color: #FCA5A5;">
                    <div style="display: flex; align-items: center; justify-content: space-between;">
                        <strong id="rqConflictMsg">Conflict: This item was modified by another update.</strong>
                        <button type="button" id="rqDismissConflictBtn" style="background: none; border: none; color: #fff; cursor: pointer; font-size: 14px;">✕</button>
                    </div>
                    <div style="margin-top: 4px; font-size: 11px; opacity: 0.9;">Your unsaved changes below are preserved. Click "Save Review Item" to overwrite with current version.</div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <!-- Concept / Topic Title -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="rqConceptTitle">Concept / Topic Title <span style="color: var(--primary-gold);">*</span></label>
                        <input type="text" id="rqConceptTitle" class="cnm-select" style="width: 100%; padding: 9px 12px;" placeholder="e.g. Bernoulli Principle & Continuity Equation" required>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <!-- Subject -->
                        <div class="cnm-form-group">
                            <label class="cnm-form-label" for="rqSubject">Subject</label>
                            <select id="rqSubject" class="cnm-select" style="width: 100%;" required>
                                <?php foreach ($activeSubjects as $subj): ?>
                                    <option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Next Review Date (Default tomorrow in Asia/Kolkata) -->
                        <div class="cnm-form-group">
                            <label class="cnm-form-label" for="rqNextReviewDate">Next Review Date (Asia/Kolkata)</label>
                            <input type="date" id="rqNextReviewDate" class="cnm-select" style="width: 100%; padding: 8px 10px;" value="<?php echo esc_attr($defaultReviewDate ?? date('Y-m-d', strtotime('+1 day'))); ?>" required>
                        </div>
                    </div>

                    <!-- Optional Chapter / Topic Link -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="rqChapterLink">Chapter / Curriculum Link (Optional)</label>
                        <input type="text" id="rqChapterLink" class="cnm-select" style="width: 100%; padding: 9px 12px;" placeholder="e.g. 05 Work Energy Power (or custom topic)">
                    </div>

                    <!-- Optional Recall Prompt -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="rqRecallPrompt">Active Recall Prompt / Question (Optional)</label>
                        <textarea id="rqRecallPrompt" class="cnm-select" style="width: 100%; height: 60px; padding: 8px 10px;" rows="2" placeholder="e.g. State the assumptions and formula for Bernoulli equation..."></textarea>
                    </div>

                    <!-- Optional Short Note / Explanation -->
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="rqShortNote">Saved Note / Answer (Hidden during initial recall attempt)</label>
                        <textarea id="rqShortNote" class="cnm-select" style="width: 100%; height: 75px; padding: 8px 10px;" rows="3" placeholder="e.g. P + 1/2 rho v^2 + rho g h = const. Flow must be laminar, incompressible, non-viscous..."></textarea>
                    </div>
                </div>

                <div class="cnm-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px;">
                    <button type="button" class="cnm-btn-modal-cancel" id="cancelReviewItemModalBtn" style="background: rgba(255,255,255,0.06); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 9px 18px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Cancel</button>
                    <button type="submit" class="cnm-btn-modal-save" id="saveReviewItemSubmitBtn" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000; font-weight: 900; border: none; border-radius: 8px; padding: 9px 24px; font-size: 13px; cursor: pointer; box-shadow: 0 4px 14px rgba(212, 175, 55, 0.35);">Save Review Item</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 8. ACTIVE RECALL REVIEW MODAL -->
    <div class="cnm-modal-backdrop" id="reviewRecallModal" style="display: none;">
        <div class="cnm-modal-dialog" style="max-width: 580px;">
            <div class="cnm-modal-header">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="font-size: 20px; color: var(--primary-gold);">🧠</span>
                    <div>
                        <h3 class="cnm-modal-title" style="margin: 0; font-size: 15px;">Active Recall Review</h3>
                        <span id="recallItemMetaSubtitle" style="font-size: 11.5px; color: var(--text-muted);">Concept Review</span>
                    </div>
                </div>
                <button type="button" class="cnm-modal-close-btn" id="closeReviewRecallModalBtn">&times;</button>
            </div>

            <div style="padding: 20px 24px; display: flex; flex-direction: column; gap: 16px;">
                <input type="hidden" id="recallModalItemUid" value="">
                <input type="hidden" id="recallModalCurrentIndex" value="0">
                <input type="hidden" id="recallModalSelectedResult" value="">

                <!-- Concept Header Block -->
                <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-radius: 10px; padding: 14px 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 6px;">
                        <h4 id="recallModalConceptTitle" style="margin: 0; font-size: 15px; font-weight: 900; color: #ffffff;">Concept Title</h4>
                        <span id="recallModalSubjectTag" class="cnm-task-tag" style="flex-shrink: 0;">Physics</span>
                    </div>
                    <div style="display: flex; gap: 12px; font-size: 11.5px; color: var(--text-secondary); flex-wrap: wrap;">
                        <span id="recallModalIntervalText">Current Interval: <strong>1 day (Default)</strong></span>
                        <span id="recallModalNextDueText">Next Due: <strong>Tomorrow</strong></span>
                    </div>
                </div>

                <!-- Step 1: Recall Prompt -->
                <div style="background: rgba(212,175,55,0.06); border: 1px solid rgba(212,175,55,0.25); border-radius: 10px; padding: 14px 16px;">
                    <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: var(--primary-gold);">1. Recall Prompt</span>
                    <p id="recallModalPromptText" style="margin: 8px 0 0 0; font-size: 13.5px; color: #E5E7EB; line-height: 1.45; font-weight: 600;">
                        Prompt text...
                    </p>
                    <p style="margin: 8px 0 0 0; font-size: 11.5px; color: var(--text-muted); font-style: italic;">
                        Attempt to recall the principle, formula, or steps from memory before revealing the note below.
                    </p>
                </div>

                <!-- Reveal Saved Note Button -->
                <div id="rqRevealNoteTriggerWrap" style="text-align: center;">
                    <button type="button" id="rqRevealNoteBtn" style="background: rgba(255,255,255,0.08); color: #ffffff; border: 1px solid rgba(255,255,255,0.2); border-radius: 8px; padding: 10px 24px; font-size: 12.5px; font-weight: 800; cursor: pointer; transition: all 0.2s ease;">
                        👁️ Reveal Saved Note / Answer
                    </button>
                </div>

                <!-- Step 2: Saved Note (Hidden by default until revealed) -->
                <div id="rqRevealedNoteSection" style="display: none; flex-direction: column; gap: 14px;">
                    <div style="background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.15); border-radius: 10px; padding: 14px 16px;">
                        <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #34D399;">2. Saved Explanation / Key Notes</span>
                        <p id="recallModalSavedNoteText" style="margin: 8px 0 0 0; font-size: 13px; color: #E5E7EB; line-height: 1.5; white-space: pre-wrap;">
                            Saved note text...
                        </p>
                    </div>

                    <!-- Step 3: Record Recall Result -->
                    <div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                            <span style="font-size: 12px; font-weight: 800; text-transform: uppercase; color: #ffffff;">3. Record Recall Result (Student-Reported)</span>
                        </div>

                        <!-- 3 Choice Cards -->
                        <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px;" id="rqRecallOutcomeChoices">
                            <button type="button" class="cnm-recall-choice-btn" data-outcome="could_not_recall" style="background: rgba(239, 68, 68, 0.1); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: 8px; padding: 10px 8px; cursor: pointer; text-align: center; transition: all 0.2s ease;">
                                <div style="font-size: 18px; margin-bottom: 3px;">❌</div>
                                <div style="font-size: 11.5px; font-weight: 800; color: #FCA5A5;">Could Not Recall</div>
                                <div style="font-size: 10px; color: var(--text-muted); margin-top: 2px;">Reset to 1d (Index 0)</div>
                            </button>

                            <button type="button" class="cnm-recall-choice-btn" data-outcome="partly_recalled" style="background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 8px; padding: 10px 8px; cursor: pointer; text-align: center; transition: all 0.2s ease;">
                                <div style="font-size: 18px; margin-bottom: 3px;">⚠️</div>
                                <div style="font-size: 11.5px; font-weight: 800; color: #FDE047;">Partly Recalled</div>
                                <div style="font-size: 10px; color: var(--text-muted); margin-top: 2px;">Retain current interval</div>
                            </button>

                            <button type="button" class="cnm-recall-choice-btn" data-outcome="recalled_independently" style="background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.3); border-radius: 8px; padding: 10px 8px; cursor: pointer; text-align: center; transition: all 0.2s ease;">
                                <div style="font-size: 18px; margin-bottom: 3px;">✅</div>
                                <div style="font-size: 11.5px; font-weight: 800; color: #34D399;">Recalled Independently</div>
                                <div style="font-size: 10px; color: var(--text-muted); margin-top: 2px;">Advance 1 step (cap 30d)</div>
                            </button>
                        </div>
                    </div>

                    <!-- Step 4: Proposed Next Date & Student Override -->
                    <div id="rqSchedulePreviewSection" style="display: none; background: rgba(0,0,0,0.3); border: 1px solid rgba(212,175,55,0.25); border-radius: 8px; padding: 12px 14px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <span style="font-size: 11px; font-weight: 700; color: var(--text-muted); text-transform: uppercase;">Proposed Next Date</span>
                                <div id="rqProposedDateLabel" style="font-size: 13.5px; font-weight: 800; color: var(--primary-gold);">2026-10-20 (3 days)</div>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <label for="rqCustomNextDateInput" style="font-size: 11px; color: var(--text-secondary);">Override Date:</label>
                                <input type="date" id="rqCustomNextDateInput" class="cnm-select" style="padding: 4px 8px; font-size: 11.5px; border-radius: 6px;">
                            </div>
                        </div>
                        <p style="margin: 6px 0 0 0; font-size: 10.5px; color: var(--text-muted); line-height: 1.35;">
                            Default intervals (1, 3, 7, 14, 30 calendar days) are editable scheduling defaults, not scientifically optimized predictions.
                        </p>
                    </div>
                </div>

                <div class="cnm-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 4px;">
                    <button type="button" class="cnm-btn-modal-cancel" id="cancelReviewRecallModalBtn" style="background: rgba(255,255,255,0.06); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 9px 18px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Close</button>
                    <button type="button" class="cnm-btn-modal-save" id="submitRecallOutcomeBtn" disabled style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000; font-weight: 900; border: none; border-radius: 8px; padding: 9px 24px; font-size: 13px; cursor: not-allowed; opacity: 0.5;">Submit Review</button>
                </div>
            </div>
        </div>
    </div>

    <!-- 9. SCHEDULE REVISION TASK MODAL -->
    <div class="cnm-modal-backdrop" id="scheduleRevisionTaskModal" style="display: none;">
        <div class="cnm-modal-dialog" style="max-width: 480px;">
            <div class="cnm-modal-header">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span style="font-size: 18px; color: var(--primary-gold);">📅</span>
                    <h3 class="cnm-modal-title" style="margin: 0; font-size: 15px;">Schedule Revision Task</h3>
                </div>
                <button type="button" class="cnm-modal-close-btn" id="closeSchedTaskModalBtn">&times;</button>
            </div>

            <form id="scheduleRevisionTaskForm" style="padding: 20px 24px; display: flex; flex-direction: column; gap: 14px;">
                <input type="hidden" id="schedTaskItemUid" value="">

                <div id="schedTaskDuplicateAlert" style="display: none; background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.4); border-radius: 8px; padding: 10px 12px; font-size: 12px; color: #FDE047;">
                    <span id="schedTaskDuplicateMsg">A revision task for this concept is already scheduled on this date.</span>
                </div>

                <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.1); border-radius: 8px; padding: 12px 14px;">
                    <div id="schedTaskConceptTitle" style="font-size: 14px; font-weight: 800; color: #ffffff;">Concept Title</div>
                    <div id="schedTaskSubject" style="font-size: 11.5px; color: var(--primary-gold); margin-top: 2px;">Subject</div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="schedTaskDateInput">Date <span style="color: var(--primary-gold);">*</span></label>
                        <input type="date" id="schedTaskDateInput" class="cnm-select" style="width: 100%; padding: 8px 10px;" required>
                    </div>

                    <div class="cnm-form-group">
                        <label class="cnm-form-label" for="schedTaskSlotSelect">Time Slot <span style="color: var(--primary-gold);">*</span></label>
                        <select id="schedTaskSlotSelect" class="cnm-select" style="width: 100%;" required>
                            <?php foreach ($timeBlocks as $bName => $bMeta): ?>
                                <option value="<?php echo esc_attr($bName); ?>"><?php echo esc_html($bName); ?> (<?php echo esc_html($bMeta['time']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="schedTaskDurationSelect">Estimated Duration</label>
                    <select id="schedTaskDurationSelect" class="cnm-select" style="width: 100%;">
                        <option value="30">30 mins</option>
                        <option value="45" selected>45 mins</option>
                        <option value="60">60 mins (1 hr)</option>
                        <option value="90">90 mins (1.5 hrs)</option>
                    </select>
                </div>

                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="schedTaskNotesInput">Task Notes / Objective</label>
                    <textarea id="schedTaskNotesInput" class="cnm-select" style="width: 100%; height: 55px; padding: 8px 10px;" rows="2"></textarea>
                </div>

                <div class="cnm-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 6px;">
                    <button type="button" class="cnm-btn-modal-cancel" id="cancelSchedTaskModalBtn" style="background: rgba(255,255,255,0.06); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 9px 18px; font-size: 12.5px; font-weight: 700; cursor: pointer;">Cancel</button>
                    <button type="submit" class="cnm-btn-modal-save" id="submitSchedTaskBtn" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000; font-weight: 900; border: none; border-radius: 8px; padding: 9px 24px; font-size: 13px; cursor: pointer; box-shadow: 0 4px 14px rgba(212, 175, 55, 0.35);">Add to Planner</button>
                </div>
            </form>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Weekly Power Planner SaaS Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-planner-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.cnm-planner-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 14px;
    padding: 18px 24px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
    margin-bottom: 16px;
}

.cnm-planner-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.cnm-planner-main-title {
    font-size: 20px;
    font-weight: 900;
    color: var(--text-primary);
    margin: 0;
    letter-spacing: 0.5px;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-planner-sub-title {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 2px 0 0 0;
}

.cnm-date-nav-btn {
    display: flex;
    align-items: center;
    gap: 6px;
    background: #f1f3f5;
    color: #111827;
    border: 1px solid rgba(255, 255, 255, 0.2);
    border-radius: 20px;
    padding: 7px 16px;
    font-size: 12.5px;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
}

.cnm-date-nav-btn:hover {
    background: #ffffff;
    transform: translateY(-1px);
}

.cnm-planner-controls-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 16px;
    flex-wrap: wrap;
}

.cnm-planner-legend {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.cnm-legend-item {
    font-size: 11px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 6px;
}

.tag-physics { background: rgba(59, 130, 246, 0.15); color: #60A5FA; border: 1px solid rgba(59, 130, 246, 0.3); }
.tag-chemistry { background: rgba(16, 185, 129, 0.15); color: #34D399; border: 1px solid rgba(16, 185, 129, 0.3); }
.tag-math { background: rgba(139, 92, 246, 0.15); color: #A78BFA; border: 1px solid rgba(139, 92, 246, 0.3); }
.tag-tests { background: rgba(245, 158, 11, 0.15); color: #FBBF24; border: 1px solid rgba(245, 158, 11, 0.3); }
.tag-mocks { background: rgba(239, 68, 68, 0.15); color: #F87171; border: 1px solid rgba(239, 68, 68, 0.3); }
.tag-planning { background: rgba(6, 182, 212, 0.15); color: #22D3EE; border: 1px solid rgba(6, 182, 212, 0.3); }
.tag-revision { background: rgba(30, 58, 138, 0.3); color: #93C5FD; border: 1px solid rgba(59, 130, 246, 0.4); }

.cnm-planner-grid-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 300px;
    gap: 16px;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.cnm-planner-grid-container {
    min-width: 0;
    width: 100%;
    box-sizing: border-box;
}

@media (max-width: 1100px) {
    .cnm-planner-grid-layout {
        grid-template-columns: 1fr;
    }
}

.cnm-planner-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 6px;
    table-layout: fixed;
}

.cnm-planner-table th {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 10px 4px;
    text-align: center;
    color: var(--text-primary);
}

.cnm-planner-table th.today-col {
    background: rgba(245, 158, 11, 0.1);
    border-color: rgba(245, 158, 11, 0.4);
}

.today-badge {
    display: inline-block;
    font-size: 8.5px;
    font-weight: 900;
    padding: 2px 5px;
    border-radius: 3px;
    background: var(--primary-gold);
    color: #000;
    margin-top: 2px;
    text-transform: uppercase;
}

.time-block-label {
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 10px 4px;
    text-align: center;
    vertical-align: middle;
}

.time-block-label strong {
    display: block;
    font-size: 11.5px;
    color: var(--primary-gold);
}

.time-block-label span {
    font-size: 9.5px;
    color: var(--text-muted);
}

.planner-cell {
    background: rgba(0, 0, 0, 0.25);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 8px;
    height: 95px;
    vertical-align: top;
    padding: 6px;
    transition: all 0.2s ease;
}

.planner-cell.today-cell {
    background: rgba(245, 158, 11, 0.03);
    border-color: rgba(245, 158, 11, 0.2);
}

.planner-cell:hover {
    border-color: rgba(255, 255, 255, 0.25);
}

.empty-cell-text {
    display: block;
    font-size: 9.5px;
    color: rgba(255, 255, 255, 0.2);
    text-align: center;
    margin-top: 30px;
}

.cnm-task-card {
    border-radius: 7px;
    padding: 6px 8px;
    display: flex;
    flex-direction: column;
    gap: 3px;
    cursor: pointer;
    box-shadow: 0 4px 10px rgba(0,0,0,0.3);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    margin-bottom: 4px;
    position: relative;
}

.cnm-task-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 14px rgba(0,0,0,0.5);
}

.cnm-task-card.is-completed-card {
    border-color: rgba(16, 185, 129, 0.5) !important;
    background: rgba(16, 185, 129, 0.18) !important;
}

.planner-cell.cnm-drop-target-active {
    border: 1px dashed rgba(212, 175, 55, 0.45) !important;
    background: rgba(212, 175, 55, 0.04) !important;
}

.planner-cell.drag-hover {
    background: rgba(212, 175, 55, 0.18) !important;
    border: 2px solid var(--primary-gold) !important;
    box-shadow: inset 0 0 14px rgba(212, 175, 55, 0.3) !important;
}

.cnm-task-card.is-dragging {
    opacity: 0.45;
    transform: scale(0.96);
    border: 2px dashed var(--primary-gold) !important;
    box-shadow: 0 8px 24px rgba(212, 175, 55, 0.3);
}

.cnm-drag-handle {
    cursor: grab;
    color: var(--text-muted);
    font-size: 13px;
    padding: 0 3px;
    margin-right: 3px;
    display: inline-flex;
    align-items: center;
    opacity: 0.65;
    user-select: none;
    transition: opacity 0.2s, color 0.2s;
}

.cnm-drag-handle:hover,
.cnm-drag-handle:active {
    opacity: 1;
    color: var(--primary-gold);
}

.cnm-task-move-btn {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 4px;
    color: var(--text-secondary);
    font-size: 10px;
    font-weight: 700;
    padding: 2px 5px;
    cursor: pointer;
    line-height: 1;
    margin-left: auto;
    margin-right: 5px;
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 2px;
}

.cnm-task-move-btn:hover,
.cnm-task-move-btn:focus {
    background: rgba(212, 175, 55, 0.2);
    color: var(--primary-gold);
    border-color: var(--primary-gold);
}

.cnm-task-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-task-tag {
    font-size: 9px;
    font-weight: 800;
    text-transform: uppercase;
}

.cnm-task-status-pill {
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    user-select: none;
}

.cnm-task-title {
    font-size: 11px;
    font-weight: 800;
    color: #ffffff;
    line-height: 1.2;
    word-break: break-word;
}

.cnm-task-meta {
    display: flex;
    justify-content: space-between;
    font-size: 9.5px;
    color: rgba(255,255,255,0.7);
}

.cnm-planner-sidebar {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.cnm-subject-focus-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 12px;
    border-radius: 6px;
    font-size: 11.5px;
    font-weight: 700;
}

/* Modal Dialog & Form Controls */
.cnm-modal-backdrop {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(0, 0, 0, 0.8);
    backdrop-filter: blur(12px);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
}

.cnm-modal-dialog {
    background: rgba(18, 20, 26, 0.96) !important;
    border: 1px solid rgba(255, 255, 255, 0.14) !important;
    border-radius: 16px !important;
    width: 520px !important;
    max-width: 92vw !important;
    padding: 24px !important;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.85) !important;
    backdrop-filter: blur(16px) !important;
}

.cnm-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    padding-bottom: 12px;
}

.cnm-modal-title {
    font-size: 16px !important;
    font-weight: 900 !important;
    color: #FFFFFF !important;
    margin: 0 !important;
    display: flex;
    align-items: center;
    gap: 8px;
}

.cnm-modal-close-btn {
    background: rgba(255, 255, 255, 0.06) !important;
    border: 1px solid rgba(255, 255, 255, 0.1) !important;
    color: #9CA3AF !important;
    width: 28px !important;
    height: 28px !important;
    border-radius: 6px !important;
    font-size: 16px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    cursor: pointer !important;
    transition: all 0.2s ease !important;
}

.cnm-modal-close-btn:hover {
    background: rgba(255, 255, 255, 0.15) !important;
    color: #FFFFFF !important;
}

.cnm-form-label {
    display: block !important;
    font-size: 10.5px !important;
    font-weight: 800 !important;
    color: #9CA3AF !important;
    margin-bottom: 5px !important;
    text-transform: uppercase !important;
    letter-spacing: 0.5px !important;
}

.cnm-modal-dialog select.cnm-select,
.cnm-modal-dialog textarea.cnm-select {
    width: 100% !important;
    background-color: rgba(255, 255, 255, 0.05) !important;
    color: #FFFFFF !important;
    border: 1px solid rgba(255, 255, 255, 0.14) !important;
    border-radius: 8px !important;
    padding: 9px 12px !important;
    font-size: 13px !important;
    font-weight: 600 !important;
    font-family: inherit !important;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.2) inset !important;
    transition: border-color 0.2s ease, box-shadow 0.2s ease !important;
    appearance: none !important;
    -webkit-appearance: none !important;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23D4AF37' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E") !important;
    background-repeat: no-repeat !important;
    background-position: right 12px center !important;
    padding-right: 32px !important;
    box-sizing: border-box !important;
}

.cnm-modal-dialog textarea.cnm-select {
    background-image: none !important;
    padding-right: 12px !important;
    resize: vertical !important;
}

.cnm-modal-dialog select.cnm-select:focus,
.cnm-modal-dialog textarea.cnm-select:focus {
    border-color: var(--primary-gold, #D4AF37) !important;
    outline: none !important;
    box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.2) !important;
}

/* Dark Styling for Dropdown Options List */
.cnm-modal-dialog select.cnm-select option {
    background-color: #1A1D24 !important;
    color: #FFFFFF !important;
    padding: 10px !important;
}

/* ═══════════════════════════════════════════════════════════════════════════
   Review Queue Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */
.cnm-review-queue-section {
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.cnm-rq-item-card {
    background: rgba(18, 18, 18, 0.65);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 9px;
    padding: 12px 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;
}
.cnm-rq-item-card:hover {
    border-color: rgba(212, 175, 55, 0.35);
    background: rgba(26, 26, 26, 0.75);
    box-shadow: 0 4px 16px rgba(0,0,0,0.3);
}
.cnm-rq-item-card.is-overdue {
    border-left: 3px solid #EF4444;
}
.cnm-rq-item-card.is-today {
    border-left: 3px solid #D4AF37;
}
.cnm-rq-item-card.is-upcoming {
    border-left: 3px solid #3B82F6;
}
.cnm-recall-choice-btn.is-selected {
    outline: 2px solid var(--primary-gold);
    background: rgba(212, 175, 55, 0.2) !important;
}
.cnm-task-review-badge {
    background: rgba(212, 175, 55, 0.18);
    color: var(--primary-gold);
    font-size: 9px;
    font-weight: 800;
    padding: 1px 5px;
    border-radius: 4px;
    border: 1px solid rgba(212, 175, 55, 0.35);
    text-transform: uppercase;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const wrapper = document.getElementById('refocusPlannerWrapper');
    if (!wrapper) return;

    const studentId = wrapper.getAttribute('data-student-id');
    const examType = wrapper.getAttribute('data-exam-type');
    const currentClass = wrapper.getAttribute('data-class');

    let allPlannerMap = <?php echo json_encode($allPlannerMap); ?>;
    if (!allPlannerMap || Array.isArray(allPlannerMap)) {
        allPlannerMap = {};
    }
    let currentPlannerRevision = <?php echo (int)($savedData['revision'] ?? 0); ?>;
    const rankSnapshotGrades = <?php echo json_encode($rankSnapshotGrades); ?> || {};
    const masterChapters = <?php echo json_encode($chaptersMaster); ?>;
    const timeBlocks = <?php echo json_encode($timeBlocks); ?>;

    let isMovingTask = false;
    let isCardDragging = false;

    const toolManager = typeof UniversalToolManager !== 'undefined' 
        ? new UniversalToolManager('power_planner', 'default', studentId) 
        : null;

    function showSavingIndicator() {
        let indicator = document.getElementById('cnm-saved-toast');
        if (!indicator) {
            indicator = document.createElement('div');
            indicator.id = 'cnm-saved-toast';
            indicator.style.position = 'fixed';
            indicator.style.top = '20px';
            indicator.style.right = '20px';
            indicator.style.background = 'rgba(212, 175, 55, 0.9)';
            indicator.style.color = '#000';
            indicator.style.padding = '8px 16px';
            indicator.style.borderRadius = '4px';
            indicator.style.fontSize = '12px';
            indicator.style.fontWeight = '700';
            indicator.style.zIndex = '99999';
            indicator.style.transition = 'opacity 0.3s ease';
            indicator.style.fontFamily = 'sans-serif';
            indicator.style.pointerEvents = 'none';
            document.body.appendChild(indicator);
        }
        indicator.textContent = 'Saving... ⏳';
        indicator.style.background = 'rgba(212, 175, 55, 0.9)';
        indicator.style.color = '#000';
        indicator.style.opacity = '1';
    }

    function getCnmKolkataNow() {
        if (typeof window.cnmKolkataNowOverride === 'function') {
            return window.cnmKolkataNowOverride();
        }
        if (window.cnmKolkataNowOverride) {
            return window.cnmKolkataNowOverride;
        }
        const now = new Date();
        const formatter = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Kolkata',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false
        });
        const parts = formatter.formatToParts(now);
        const p = {};
        parts.forEach(pt => p[pt.type] = pt.value);
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const kDate = new Date(`${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}:${p.second}Z`);
        const dayOfWeek = days[kDate.getUTCDay()];
        return {
            year: parseInt(p.year, 10),
            month: parseInt(p.month, 10),
            day: parseInt(p.day, 10),
            hour: parseInt(p.hour, 10),
            minute: parseInt(p.minute, 10),
            second: parseInt(p.second, 10),
            isoDate: `${p.year}-${p.month}-${p.day}`,
            dayName: dayOfWeek
        };
    }

    function getCurrentTimeSlot(kolkataHour, kolkataMinute) {
        const timeVal = kolkataHour + (kolkataMinute / 60);
        if (timeVal >= 6 && timeVal < 9) {
            return 'Morning'; // 6 AM - 9 AM
        } else if (timeVal >= 9 && timeVal < 12) {
            return 'Late Morning'; // 9 AM - 12 PM
        } else if (timeVal >= 12 && timeVal < 15) {
            return 'Afternoon'; // 12 PM - 3 PM
        } else if (timeVal >= 15 && timeVal < 18) {
            // Gap between Afternoon and Evening: default to upcoming Evening study slot
            return 'Evening';
        } else if (timeVal >= 18 && timeVal < 19) {
            return 'Evening'; // 6 PM - 7 PM
        } else if (timeVal >= 19 && timeVal < 22) {
            return 'Night'; // 7 PM - 10 PM
        } else {
            // Late night gap (10 PM - 6 AM): default to first upcoming study slot Morning
            return 'Morning';
        }
    }

    function parseIsoDate(isoStr) {
        if (!isoStr || typeof isoStr !== 'string') return new Date();
        const parts = isoStr.split('-');
        if (parts.length < 3) return new Date();
        return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10), 12, 0, 0);
    }

    // Keep browsing date separate from actual today's date
    let browsingDate = parseIsoDate(getCnmKolkataNow().isoDate);

    function formatIsoDate(d) {
        const yr = d.getFullYear();
        const mo = String(d.getMonth() + 1).padStart(2, '0');
        const dy = String(d.getDate()).padStart(2, '0');
        return `${yr}-${mo}-${dy}`;
    }

    function formatDisplayDate(d) {
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return `${days[d.getDay()]}, ${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}`;
    }

    function isToday(d) {
        return formatIsoDate(d) === getCnmKolkataNow().isoDate;
    }

    function populateChapterDropdown() {
        const subjSelect = document.getElementById('blockSubject');
        const chapSelect = document.getElementById('blockChapter');
        if (!subjSelect || !chapSelect) return;

        const selectedSubj = subjSelect.value;
        let html = '<option value="">Select Chapter...</option>';

        if (masterChapters[selectedSubj]) {
            const classKey = 'Class ' + currentClass;
            const chapters = masterChapters[selectedSubj][classKey] || masterChapters[selectedSubj]['Class 12'] || [];
            chapters.forEach(ch => {
                html += `<option value="${ch}">${ch}</option>`;
            });
        }
        chapSelect.innerHTML = html;
    }

    const blockSubjectEl = document.getElementById('blockSubject');
    if (blockSubjectEl) blockSubjectEl.addEventListener('change', populateChapterDropdown);

    function calculatePlannerAnalytics(dateStr) {
        const dateObj = allPlannerMap[dateStr] || { blocks: [] };
        const blocks = dateObj.blocks || [];

        let totalPlannedMins = 0;
        let totalCompletedMins = 0;
        let totalProgMins = 0;

        const activeSubjs = (examType === 'NEET') ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];
        const subjMinsMap = {};
        activeSubjs.forEach(s => subjMinsMap[s] = 0);

        let totalCount = blocks.length;
        let compCount = 0;
        let progCount = 0;
        let pendCount = 0;

        blocks.forEach(b => {
            const dur = parseInt(b.duration || 60, 10);
            totalPlannedMins += dur;

            if (b.status === 'Completed') {
                totalCompletedMins += dur;
                compCount++;
            } else if (b.status === 'In Progress') {
                totalProgMins += dur;
                progCount++;
            } else {
                pendCount++;
            }

            if (subjMinsMap[b.subject] !== undefined) subjMinsMap[b.subject] += dur;
        });

        // 1. Sidebar Stats
        const hoursPlannedVal = document.getElementById('hoursPlannedVal');
        const hoursCompletedVal = document.getElementById('hoursCompletedVal');
        const sidebarTotalTasks = document.getElementById('sidebarTotalTasks');
        const sidebarCompTasks = document.getElementById('sidebarCompTasks');
        const sidebarProgTasks = document.getElementById('sidebarProgTasks');
        const sidebarPendTasks = document.getElementById('sidebarPendTasks');
        const sidebarCompRateText = document.getElementById('sidebarCompRateText');
        const sidebarCompRateBar = document.getElementById('sidebarCompRateBar');
        const tableBottomProgressFill = document.getElementById('tableBottomProgressFill');
        const tableBottomProgressText = document.getElementById('tableBottomProgressText');

        const compPct = (totalPlannedMins > 0) ? Math.round((totalCompletedMins / totalPlannedMins) * 100) : 0;
        
        if (hoursPlannedVal) hoursPlannedVal.textContent = (totalPlannedMins / 60).toFixed(1) + 'h';
        if (hoursCompletedVal) hoursCompletedVal.textContent = (totalCompletedMins / 60).toFixed(1) + 'h';
        if (sidebarTotalTasks) sidebarTotalTasks.textContent = totalCount;
        if (sidebarCompTasks) sidebarCompTasks.textContent = compCount;
        if (sidebarProgTasks) sidebarProgTasks.textContent = progCount;
        if (sidebarPendTasks) sidebarPendTasks.textContent = pendCount;
        if (sidebarCompRateText) sidebarCompRateText.textContent = compPct + '%';
        if (sidebarCompRateBar) sidebarCompRateBar.style.width = compPct + '%';
        if (tableBottomProgressFill) tableBottomProgressFill.style.width = compPct + '%';
        if (tableBottomProgressText) tableBottomProgressText.textContent = compPct + '%';

        // 2. Subject Distribution (% Duration - Safe DOM creation)
        const subjWrap = document.getElementById('subjectDistributionWrap');
        if (subjWrap) {
            subjWrap.textContent = '';
            activeSubjs.forEach(subj => {
                const sMins = subjMinsMap[subj];
                const sHrs = (sMins / 60).toFixed(1);
                const pct = (totalPlannedMins > 0) ? Math.round((sMins / totalPlannedMins) * 100) : 0;
                let tagClass = 'tag-physics';
                if (subj === 'Chemistry') tagClass = 'tag-chemistry';
                if (subj === 'Mathematics' || subj === 'Biology') tagClass = 'tag-math';

                const item = document.createElement('div');
                item.className = 'cnm-subject-focus-item ' + tagClass;

                const labelSpan = document.createElement('span');
                labelSpan.textContent = `${subj} (${pct}%)`;
                item.appendChild(labelSpan);

                const hrsStrong = document.createElement('strong');
                hrsStrong.textContent = `${sHrs} hrs`;
                item.appendChild(hrsStrong);

                subjWrap.appendChild(item);
            });
        }

        // 3. Weekly Goal Progress (Mon-Sun)
        const currD = new Date(dateStr + 'T00:00:00');
        const dayOfWeek = (currD.getDay() + 6) % 7;
        const mondayD = new Date(currD);
        mondayD.setDate(currD.getDate() - dayOfWeek);

        let monSunPlannedMins = 0;
        let monSunCompletedMins = 0;

        for (let i = 0; i < 7; i++) {
            const checkD = new Date(mondayD);
            checkD.setDate(mondayD.getDate() + i);
            const dKey = formatIsoDate(checkD);
            const dBlocks = (allPlannerMap[dKey] && allPlannerMap[dKey].blocks) ? allPlannerMap[dKey].blocks : [];
            dBlocks.forEach(b => {
                const dur = parseInt(b.duration || 60, 10);
                monSunPlannedMins += dur;
                if (b.status === 'Completed') monSunCompletedMins += dur;
            });
        }

        const weeklyGoalWrap = document.getElementById('weeklyGoalProgressWrap');
        if (weeklyGoalWrap) {
            if (monSunPlannedMins === 0) {
                weeklyGoalWrap.innerHTML = '<div style="font-size: 12px; color: var(--text-muted);">No study blocks scheduled for this week yet.</div>';
            } else {
                const weeklyPct = Math.round((monSunCompletedMins / monSunPlannedMins) * 100);
                const compHrs = (monSunCompletedMins / 60).toFixed(1);
                const remHrs = (Math.max(0, monSunPlannedMins - monSunCompletedMins) / 60).toFixed(1);

                weeklyGoalWrap.innerHTML = `
                    <div style="display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 8px;">
                        <div>
                            <span style="font-size: 24px; font-weight: 900; color: var(--primary-gold);">${weeklyPct}%</span>
                            <span style="font-size: 10.5px; color: var(--text-muted); display: block;">Weekly Goal Execution</span>
                        </div>
                        <div style="text-align: right; font-size: 11px; color: var(--text-secondary);">
                            <div>Completed: <strong style="color: #10b981;">${compHrs}h</strong></div>
                            <div>Remaining: <strong style="color: #f59e0b;">${remHrs}h</strong></div>
                        </div>
                    </div>
                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div style="width: ${weeklyPct}%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%);"></div>
                    </div>
                `;
            }
        }
    }

    function generatePlannerIntelligence(dateStr) {
        const dateObj = allPlannerMap[dateStr] || { blocks: [] };
        const blocks = dateObj.blocks || [];
        const insights = [];

        const totalMins = blocks.reduce((acc, b) => acc + parseInt(b.duration || 60, 10), 0);
        const activeSubjs = (examType === 'NEET') ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];

        if (totalMins > 120 && !blocks.some(b => (b.task_type || '').includes('Revision'))) {
            insights.push({ icon: '💡', title: 'Revision Alert', msg: 'No revision block scheduled today. Memory decays rapidly without active recall passes.' });
        }

        activeSubjs.forEach(s => {
            const sMins = blocks.filter(b => b.subject === s).reduce((acc, b) => acc + parseInt(b.duration || 60, 10), 0);
            if (totalMins > 0 && (sMins / totalMins) > 0.70) {
                insights.push({ icon: '⚠️', title: 'Subject Imbalance', msg: `${s} accounts for ${Math.round((sMins / totalMins) * 100)}% of today's plan. Allocate time to other subjects tomorrow.` });
            }
        });

        if (totalMins > 360 && !blocks.some(b => (b.task_type || '').includes('Mock'))) {
            insights.push({ icon: '📝', title: 'Mock Practice Suggestion', msg: 'You have >6h planned today. Consider adding a timed Mock Test or PYQ sprint.' });
        }

        const listEl = document.getElementById('plannerIntelligenceList');
        if (listEl) {
            listEl.textContent = '';
            if (insights.length === 0) {
                listEl.textContent = 'Allocate focus blocks based on subject weakness gravity rather than fixed clock times.';
            } else {
                insights.forEach(item => {
                    const row = document.createElement('div');
                    row.style.cssText = 'font-size: 11.5px; color: var(--text-primary); margin-bottom: 4px;';

                    const st = document.createElement('strong');
                    st.textContent = `${item.icon} ${item.title}: `;
                    row.appendChild(st);

                    const msgSpan = document.createElement('span');
                    msgSpan.textContent = item.msg;
                    row.appendChild(msgSpan);

                    listEl.appendChild(row);
                });
            }
        }
    }

    function renderPlannerTable() {
        const kNow = getCnmKolkataNow();
        const browsingDateStr = formatIsoDate(browsingDate);
        const displayDate = formatDisplayDate(browsingDate);
        const isViewingToday = (browsingDateStr === kNow.isoDate);

        const dateTitleEl = document.getElementById('selectedDateTitle');
        const todayBadgeEl = document.getElementById('selectedTodayBadge');
        if (dateTitleEl) dateTitleEl.textContent = displayDate;
        if (todayBadgeEl) todayBadgeEl.style.display = isViewingToday ? 'inline-block' : 'none';

        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const browsingDayName = days[browsingDate.getDay()];

        // Loop over each day of the week containing browsingDate
        const currD = new Date(browsingDate);
        const dayOfWeek = (currD.getDay() + 6) % 7;
        const mondayD = new Date(currD);
        mondayD.setDate(currD.getDate() - dayOfWeek);
        const sundayD = new Date(mondayD);
        sundayD.setDate(mondayD.getDate() + 6);

        const currentWeekMondayStr = formatIsoDate(mondayD);
        const currentWeekSundayStr = formatIsoDate(sundayD);
        const isCurrentWeek = (kNow.isoDate >= currentWeekMondayStr && kNow.isoDate <= currentWeekSundayStr);

        // Highlight header column
        document.querySelectorAll('.day-col-header').forEach(th => {
            const dayAttr = th.getAttribute('data-day');
            const isBrowsingCol = (dayAttr === browsingDayName);
            if (isBrowsingCol) th.classList.add('today-col');
            else th.classList.remove('today-col');

            const badge = th.querySelector('.col-badge');
            if (badge) badge.style.display = (isCurrentWeek && dayAttr === kNow.dayName) ? 'inline-block' : 'none';
        });

        for (let i = 0; i < 7; i++) {
            const checkD = new Date(mondayD);
            checkD.setDate(mondayD.getDate() + i);
            const dStr = formatIsoDate(checkD);
            const dName = days[checkD.getDay()];
            const isBrowsingCol = (dName === browsingDayName);

            const dBlocks = (allPlannerMap[dStr] && allPlannerMap[dStr].blocks) ? allPlannerMap[dStr].blocks : [];

            Object.keys(timeBlocks).forEach(slotKey => {
                const cellEl = document.getElementById(`cell_${dName}_${slotKey}`);
                const tdEl = cellEl ? cellEl.closest('td') : null;
                if (tdEl) {
                    if (isBrowsingCol) tdEl.classList.add('today-cell');
                    else tdEl.classList.remove('today-cell');

                    tdEl.style.cursor = 'pointer';
                    tdEl.setAttribute('data-day', dName);
                    tdEl.setAttribute('data-slot', slotKey);
                    tdEl.setAttribute('data-date', dStr);

                    // Cell click handler: defaults to that specific cell's date and slot
                    tdEl.onclick = function(e) {
                        if (e.target.closest('.cnm-task-card')) {
                            return;
                        }
                        openModalForCreate({
                            day: dName,
                            slot: slotKey,
                            dateStr: dStr
                        });
                    };

                    // Drag and Drop destination cell event handlers
                    tdEl.ondragover = function(e) {
                        e.preventDefault();
                        if (e.dataTransfer) {
                            e.dataTransfer.dropEffect = 'move';
                        }
                    };

                    tdEl.ondragenter = function(e) {
                        e.preventDefault();
                        tdEl.classList.add('drag-hover');
                    };

                    tdEl.ondragleave = function(e) {
                        if (!tdEl.contains(e.relatedTarget)) {
                            tdEl.classList.remove('drag-hover');
                        }
                    };

                    tdEl.ondrop = function(e) {
                        e.preventDefault();
                        tdEl.classList.remove('drag-hover');
                        document.querySelectorAll('.planner-cell').forEach(c => c.classList.remove('cnm-drop-target-active', 'drag-hover'));

                        let dragData = null;
                        try {
                            const raw = e.dataTransfer ? e.dataTransfer.getData('text/plain') : null;
                            if (raw) dragData = JSON.parse(raw);
                        } catch (err) {}

                        if (!dragData && window._cnmActiveDragBlock) {
                            dragData = window._cnmActiveDragBlock;
                        }

                        if (!dragData || !dragData.blockId) return;

                        const targetDateStr = tdEl.getAttribute('data-date');
                        const targetDay = tdEl.getAttribute('data-day');
                        const targetSlot = tdEl.getAttribute('data-slot');

                        moveTask(dragData.blockId, dragData.fromDate, targetDateStr, targetDay, targetSlot);
                    };
                }

                if (cellEl) {
                    const slotBlocks = dBlocks.filter(b => b.slot === slotKey);
                    cellEl.textContent = '';
                    if (slotBlocks.length === 0) {
                        const emptySpan = document.createElement('span');
                        emptySpan.className = 'empty-cell-text';
                        emptySpan.textContent = 'No Tasks Planned';
                        cellEl.appendChild(emptySpan);
                    } else {
                        slotBlocks.forEach(blk => {
                            const isComp = (blk.status === 'Completed' || !!blk.is_completed);
                            const isInProg = (!isComp && (blk.status === 'In Progress' || blk.status === 'Started'));
                            let tagClass = 'tag-physics';
                            if (blk.subject === 'Chemistry') tagClass = 'tag-chemistry';
                            if (blk.subject === 'Mathematics' || blk.subject === 'Biology') tagClass = 'tag-math';

                            const checkSymbol = isComp ? '✓' : (isInProg ? '⚡' : '○');
                            const checkColor = isComp ? '#10b981' : (isInProg ? '#60a5fa' : 'rgba(255,255,255,0.4)');

                            const card = document.createElement('div');
                            card.className = `cnm-task-card ${tagClass} ${isComp ? 'is-completed-card' : ''}`;
                            card.setAttribute('data-block-id', blk.id);
                            card.setAttribute('data-date', dStr);
                            card.draggable = true;

                            const cardHeader = document.createElement('div');
                            cardHeader.className = 'cnm-task-header';

                            // Drag Handle
                            const dragHandle = document.createElement('span');
                            dragHandle.className = 'cnm-drag-handle';
                            dragHandle.title = 'Drag to move task';
                            dragHandle.setAttribute('aria-hidden', 'true');
                            dragHandle.textContent = '⠿';
                            cardHeader.appendChild(dragHandle);

                            const tagSpan = document.createElement('span');
                            tagSpan.className = 'cnm-task-tag';
                            tagSpan.textContent = blk.subject || '';
                            cardHeader.appendChild(tagSpan);

                            // Accessible Move Task button for keyboard / touch
                            const moveBtn = document.createElement('button');
                            moveBtn.type = 'button';
                            moveBtn.className = 'cnm-task-move-btn';
                            moveBtn.title = 'Move task to another day or slot';
                            moveBtn.setAttribute('aria-label', `Move ${blk.chapter || blk.subject}`);
                            moveBtn.innerHTML = '⇄ Move';
                            cardHeader.appendChild(moveBtn);

                            const statusPill = document.createElement('span');
                            statusPill.className = 'cnm-task-status-pill';
                            statusPill.setAttribute('data-block-id', blk.id);
                            statusPill.style.color = checkColor;
                            statusPill.textContent = checkSymbol;
                            cardHeader.appendChild(statusPill);

                            if (blk.review_item_uid) {
                                const revBadge = document.createElement('span');
                                revBadge.className = 'cnm-task-review-badge';
                                revBadge.textContent = '🔁 Review';
                                revBadge.title = 'Linked to Review Queue concept';
                                cardHeader.appendChild(revBadge);
                            }

                            if (blk.is_autopsy_task || blk.autopsy_entry_uid) {
                                const autBadge = document.createElement('span');
                                autBadge.className = 'cnm-task-autopsy-badge';
                                autBadge.style.cssText = 'font-size: 9px; font-weight: 800; background: rgba(168,85,247,0.2); color: #C084FC; border: 1px solid rgba(168,85,247,0.4); padding: 1px 5px; border-radius: 4px;';
                                autBadge.textContent = '🔍 Autopsy';
                                autBadge.title = 'Mock Autopsy corrective task: completing records Corrective task completed (not mistake resolved)';
                                cardHeader.appendChild(autBadge);
                            }

                            card.appendChild(cardHeader);

                            const titleDiv = document.createElement('div');
                            titleDiv.className = 'cnm-task-title';
                            titleDiv.textContent = blk.chapter || blk.subject || '';
                            card.appendChild(titleDiv);

                            const metaDiv = document.createElement('div');
                            metaDiv.className = 'cnm-task-meta';

                            const typeSpan = document.createElement('span');
                            typeSpan.textContent = blk.task_type || 'Study';
                            metaDiv.appendChild(typeSpan);

                            const durSpan = document.createElement('span');
                            durSpan.textContent = (blk.duration || 60) + 'm';
                            metaDiv.appendChild(durSpan);

                            card.appendChild(metaDiv);

                            if ((blk.is_autopsy_task || blk.autopsy_entry_uid) && (blk.is_completed || blk.status === 'Completed')) {
                                const compLabel = document.createElement('div');
                                compLabel.style.cssText = 'font-size: 9.5px; font-weight: 700; color: #10B981; margin-top: 4px; display: flex; align-items: center; gap: 3px;';
                                compLabel.innerHTML = '<span>✓</span> Corrective task completed';
                                compLabel.title = 'Completing this task records Corrective task completed, not mistake resolved';
                                card.appendChild(compLabel);
                            }

                            if (blk.review_item_uid && (blk.is_completed || blk.status === 'Completed')) {
                                const recallActionBtn = document.createElement('button');
                                recallActionBtn.type = 'button';
                                recallActionBtn.className = 'cnm-btn-record-recall';
                                recallActionBtn.style.cssText = 'background: rgba(16,185,129,0.15); color: #34D399; border: 1px solid rgba(16,185,129,0.35); font-size: 9.5px; font-weight: 800; padding: 3px 6px; border-radius: 4px; cursor: pointer; margin-top: 4px; width: 100%; text-align: center;';
                                recallActionBtn.textContent = '⚡ Record Recall Result';
                                recallActionBtn.addEventListener('click', (ev) => {
                                    ev.stopPropagation();
                                    openReviewRecallModalByUid(blk.review_item_uid);
                                });
                                card.appendChild(recallActionBtn);
                            }

                            // Card Drag Event Listeners
                            card.addEventListener('dragstart', (e) => {
                                isCardDragging = true;
                                window._cnmActiveDragBlock = {
                                    blockId: blk.id,
                                    fromDate: dStr,
                                    fromSlot: slotKey
                                };
                                try {
                                    if (e.dataTransfer) {
                                        e.dataTransfer.setData('text/plain', JSON.stringify(window._cnmActiveDragBlock));
                                        e.dataTransfer.effectAllowed = 'move';
                                    }
                                } catch (err) {}

                                card.classList.add('is-dragging');
                                document.querySelectorAll('.planner-cell').forEach(c => c.classList.add('cnm-drop-target-active'));
                            });

                            card.addEventListener('dragend', () => {
                                card.classList.remove('is-dragging');
                                document.querySelectorAll('.planner-cell').forEach(c => c.classList.remove('cnm-drop-target-active', 'drag-hover'));
                                window._cnmActiveDragBlock = null;
                                setTimeout(() => {
                                    isCardDragging = false;
                                }, 100);
                            });

                            // Click interactions
                            card.addEventListener('click', (e) => {
                                if (isCardDragging) {
                                    e.stopPropagation();
                                    return;
                                }

                                const clickedMove = e.target.closest('.cnm-task-move-btn');
                                if (clickedMove) {
                                    e.stopPropagation();
                                    openMoveTaskModal(blk.id, dStr, blk.chapter || blk.subject);
                                    return;
                                }

                                const pill = e.target.closest('.cnm-task-status-pill');
                                const bId = card.getAttribute('data-block-id');
                                const bDate = card.getAttribute('data-date');

                                if (pill) {
                                    e.stopPropagation();
                                    toggleBlockStatus(bId, bDate);
                                } else {
                                    openEditModal(bId, bDate);
                                }
                            });

                            cellEl.appendChild(card);
                        });
                    }
                }
            });
        }

        calculatePlannerAnalytics(browsingDateStr);
        generatePlannerIntelligence(browsingDateStr);
    }

    function showConflictBanner(conflictData) {
        let banner = document.getElementById('cnm-planner-conflict-banner');
        if (!banner) {
            banner = document.createElement('div');
            banner.id = 'cnm-planner-conflict-banner';
            banner.style.cssText = 'position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:99999;background:#b91c1c;color:#fff;padding:12px 20px;border-radius:8px;box-shadow:0 10px 25px rgba(0,0,0,0.5);font-size:14px;font-family:inherit;display:flex;align-items:center;gap:14px;';
            document.body.appendChild(banner);
        }
        banner.innerHTML = `<span>⚠️ <strong>Plan conflict detected:</strong> A newer plan was published. Unsaved edits preserved in local recovery.</span>
            <button onclick="location.reload()" style="background:#fff;color:#b91c1c;border:none;padding:5px 12px;border-radius:4px;cursor:pointer;font-weight:bold;font-size:12px;">Reload Plan</button>
            <button onclick="this.parentElement.remove()" style="background:transparent;color:#fff;border:none;cursor:pointer;font-size:16px;">✕</button>`;
    }

    function savePlannerState(previousPlannerMap) {
        if (Array.isArray(allPlannerMap)) allPlannerMap = {};

        showSavingIndicator();

        const payloadData = {
            schemaVersion: 1,
            planner: allPlannerMap,
            revision: currentPlannerRevision,
            expected_revision: currentPlannerRevision,
            updated_at: new Date().toISOString()
        };

        const nonce = (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';

        return fetch('/wp-json/cnm-dashboard/v1/tools/state', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify({
                tool_type: 'power_planner',
                tool_key: 'default',
                student_id: studentId,
                data: payloadData,
                expected_revision: currentPlannerRevision,
                status: 'active',
                progress: 0
            })
        })
        .then(res => {
            if (res.status === 409) {
                return res.json().then(conflictData => {
                    try {
                        localStorage.setItem('cnm_planner_conflict_recovery_' + studentId, JSON.stringify({
                            saved_at: new Date().toISOString(),
                            expected_revision: currentPlannerRevision,
                            server_revision: conflictData.current_revision,
                            planner: allPlannerMap
                        }));
                    } catch(e) {}
                    showConflictBanner(conflictData);
                    const conflictErr = new Error(conflictData.message || conflictData.error || 'Conflict: A newer plan version exists.');
                    conflictErr.isConflict = true;
                    conflictErr.conflictData = conflictData;
                    throw conflictErr;
                });
            }
            if (!res.ok) {
                return res.json().then(errData => {
                    throw new Error(errData.message || errData.error || ('Server returned HTTP ' + res.status));
                }).catch(e => {
                    if (e.isConflict) throw e;
                    throw new Error('Save failed (HTTP ' + res.status + ')');
                });
            }
            return res.json();
        })
        .then(saveRes => {
            if (saveRes && typeof saveRes.revision !== 'undefined') {
                currentPlannerRevision = saveRes.revision;
            }
            if (saveRes && saveRes.data && saveRes.data.planner) {
                allPlannerMap = saveRes.data.planner;
            }

            // Confirmed successful persistence:
            if (toolManager && typeof toolManager.showSavedIndicator === 'function') {
                toolManager.showSavedIndicator();
            } else {
                let indicator = document.getElementById('cnm-saved-toast');
                if (indicator) {
                    indicator.textContent = 'Saved ✓';
                    indicator.style.background = 'rgba(16, 185, 129, 0.9)';
                    indicator.style.color = '#fff';
                    setTimeout(() => { indicator.style.opacity = '0'; }, 1200);
                }
            }
            const banner = document.getElementById('cnm-restored-banner');
            if (banner) banner.remove();

            window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                detail: {
                    planner: allPlannerMap,
                    revision: currentPlannerRevision,
                    next_best_action: (saveRes && saveRes.next_best_action) ? saveRes.next_best_action : null
                }
            }));

            fetch('/wp-json/cnm-dashboard/v2/refocus/priority', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce
                },
                body: JSON.stringify({})
            }).then(r => r.ok ? r.json() : null).then(res => {
                if (res && res.success) {
                    window.cnmLatestRecommendations = res.recommendations;
                    window.cnmHasBcCandidates = res.has_bc_candidates;
                    if (typeof window.renderCnmAiRecommendations === 'function') {
                        window.renderCnmAiRecommendations(res.recommendations, res.has_bc_candidates);
                    }
                }
            }).catch(err => console.warn('[Power Planner Priority Sync]', err));

            return { success: true, saveRes: saveRes };
        })
        .catch(err => {
            console.error('[Power Planner Sync Error]', err);
            const indicator = document.getElementById('cnm-saved-toast');
            if (indicator) indicator.style.opacity = '0';

            if (err.isConflict) {
                return { success: false, conflict: true, error: err };
            }

            const isNetworkError = (err.message && (
                err.message.includes('Failed to fetch') ||
                err.message.includes('NetworkError') ||
                err.message.includes('net::ERR_')
            ));

            if (isNetworkError) {
                if (toolManager) {
                    toolManager._enqueueOffline('/state', 'POST', {
                        tool_type: 'power_planner',
                        tool_key: 'default',
                        student_id: studentId,
                        data: payloadData,
                        expected_revision: currentPlannerRevision,
                        status: 'active',
                        progress: 0
                    });
                    toolManager.showRestoredBanner('Offline Mode: Server unreachable. Unsynced changes saved locally and will sync when connection returns.');
                }
                window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                    detail: {
                        planner: allPlannerMap,
                        revision: currentPlannerRevision,
                        next_best_action: null
                    }
                }));
                return { success: false, error: err, isNetworkError: true };
            } else {
                if (previousPlannerMap) {
                    allPlannerMap = previousPlannerMap;
                    renderPlannerTable();
                }
                alert('Failed to save study task: ' + err.message);
                return { success: false, error: err, isNetworkError: false };
            }
        });
    }

    async function moveTask(blockId, fromDateStr, toDateStr, toDay, toSlot) {
        if (isMovingTask) {
            console.warn('[moveTask] A move request is already in progress');
            return;
        }

        // 1. Dropping into the original cell is a no-op
        if (fromDateStr === toDateStr) {
            const currentBlocks = (allPlannerMap[fromDateStr] && allPlannerMap[fromDateStr].blocks) ? allPlannerMap[fromDateStr].blocks : [];
            const existingBlock = currentBlocks.find(b => b.id === blockId);
            if (existingBlock && existingBlock.slot === toSlot) {
                return;
            }
        }

        // 2. Find existing task
        const fromBlocks = (allPlannerMap[fromDateStr] && allPlannerMap[fromDateStr].blocks) ? allPlannerMap[fromDateStr].blocks : [];
        const blockIndex = fromBlocks.findIndex(b => b.id === blockId);
        if (blockIndex === -1) {
            console.error('[moveTask] Task not found:', blockId, fromDateStr);
            return;
        }

        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const resolvedDay = toDay || days[parseIsoDate(toDateStr).getDay()];

        // Move the existing task; never copy or regenerate its ID.
        // Preserve subject, chapter, task type, duration, priority, completion status, notes and any additional stored fields.
        const taskToMove = { ...fromBlocks[blockIndex] };
        taskToMove.day = resolvedDay;
        taskToMove.slot = toSlot;

        // Save previous snapshot for rollback on failure
        const prev = JSON.parse(JSON.stringify(allPlannerMap));

        // Mutate in-memory store
        fromBlocks.splice(blockIndex, 1);

        if (!allPlannerMap[toDateStr]) {
            allPlannerMap[toDateStr] = { blocks: [] };
        }
        if (!Array.isArray(allPlannerMap[toDateStr].blocks)) {
            allPlannerMap[toDateStr].blocks = [];
        }
        allPlannerMap[toDateStr].blocks.push(taskToMove);

        // Optimistic UI update
        renderPlannerTable();

        // Persist via existing authenticated save path
        isMovingTask = true;
        showSavingIndicator();

        try {
            const result = await savePlannerState(prev);
            if (result && result.success === false && !result.isNetworkError) {
                console.warn('[moveTask] Save failed and was rolled back');
            }
        } catch (err) {
            console.error('[moveTask] Unexpected exception:', err);
            allPlannerMap = prev;
            renderPlannerTable();
            alert('Failed to save study task: ' + (err.message || 'Unknown error'));
        } finally {
            isMovingTask = false;
        }
    }

    function openMoveTaskModal(blockId, fromDateStr, chapterName) {
        const modal = document.getElementById('moveTaskModal');
        if (!modal) return;

        const idInput = document.getElementById('moveTaskId');
        const fromDateInput = document.getElementById('moveTaskFromDate');
        const titleEl = document.getElementById('moveTaskChapterName');
        const daySelect = document.getElementById('moveTaskDestinationDay');
        const slotSelect = document.getElementById('moveTaskDestinationSlot');

        if (idInput) idInput.value = blockId;
        if (fromDateInput) fromDateInput.value = fromDateStr;
        if (titleEl) titleEl.textContent = chapterName || 'Focus Task';

        // Find current block to pre-select current slot
        const blocks = (allPlannerMap[fromDateStr] && allPlannerMap[fromDateStr].blocks) ? allPlannerMap[fromDateStr].blocks : [];
        const blk = blocks.find(b => b.id === blockId);
        const currentSlot = blk ? blk.slot : 'Morning';

        // Populate destination days for currently displayed week
        if (daySelect) {
            daySelect.textContent = '';
            const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            const currD = new Date(browsingDate);
            const dayOfWeek = (currD.getDay() + 6) % 7;
            const mondayD = new Date(currD);
            mondayD.setDate(currD.getDate() - dayOfWeek);

            for (let i = 0; i < 7; i++) {
                const checkD = new Date(mondayD);
                checkD.setDate(mondayD.getDate() + i);
                const dStr = formatIsoDate(checkD);
                const dDayName = days[checkD.getDay()];
                const dDisplay = formatDisplayDate(checkD);

                const opt = document.createElement('option');
                opt.value = dDayName;
                opt.setAttribute('data-date', dStr);
                opt.textContent = `${dDisplay}${dStr === fromDateStr ? ' (Current)' : ''}`;
                if (dStr === fromDateStr) {
                    opt.selected = true;
                }
                daySelect.appendChild(opt);
            }
        }

        if (slotSelect && currentSlot) {
            slotSelect.value = currentSlot;
        }

        modal.style.display = 'flex';
    }

    function closeMoveTaskModal() {
        const modal = document.getElementById('moveTaskModal');
        if (modal) modal.style.display = 'none';
    }

    const closeMoveBtn = document.getElementById('closeMoveTaskModalBtn');
    const cancelMoveBtn = document.getElementById('cancelMoveTaskModalBtn');
    const confirmMoveBtn = document.getElementById('confirmMoveTaskBtn');
    const moveModalBackdrop = document.getElementById('moveTaskModal');

    if (closeMoveBtn) closeMoveBtn.addEventListener('click', closeMoveTaskModal);
    if (cancelMoveBtn) cancelMoveBtn.addEventListener('click', closeMoveTaskModal);
    if (moveModalBackdrop) {
        moveModalBackdrop.addEventListener('click', (e) => {
            if (e.target === moveModalBackdrop) {
                closeMoveTaskModal();
            }
        });
    }

    if (confirmMoveBtn) {
        confirmMoveBtn.addEventListener('click', () => {
            const blockId = document.getElementById('moveTaskId').value;
            const fromDateStr = document.getElementById('moveTaskFromDate').value;
            const daySelect = document.getElementById('moveTaskDestinationDay');
            const slotSelect = document.getElementById('moveTaskDestinationSlot');

            if (!blockId || !fromDateStr || !daySelect || !slotSelect) {
                closeMoveTaskModal();
                return;
            }

            const selectedOpt = daySelect.options[daySelect.selectedIndex];
            const toDateStr = selectedOpt ? selectedOpt.getAttribute('data-date') : fromDateStr;
            const toDay = daySelect.value;
            const toSlot = slotSelect.value;

            closeMoveTaskModal();
            moveTask(blockId, fromDateStr, toDateStr, toDay, toSlot);
        });
    }

    window.addEventListener('cnm:planner-updated', (e) => {
        if (e.detail && e.detail.planner) {
            allPlannerMap = e.detail.planner;
            if (Array.isArray(allPlannerMap)) allPlannerMap = {};
            if (typeof e.detail.revision !== 'undefined') {
                currentPlannerRevision = e.detail.revision;
            }
            renderPlannerTable();
        }
    });

    window.addEventListener('cnm:page:changed', (e) => {
        if (e.detail && (e.detail.targetId === 'refocus-power-planner' || e.detail.targetId === 'power-planner')) {
            // Fresh view check: ensure browsingDate aligns with today if first opening or date rolled over
            renderPlannerTable();
        }
    });

    // Check periodically for midnight date roll-over (Asia/Kolkata)
    setInterval(() => {
        const todayIso = getCnmKolkataNow().isoDate;
        const currentTitleDate = document.getElementById('selectedDateTitle');
        if (isToday(browsingDate)) {
            renderPlannerTable();
        }
    }, 60000);

    function toggleBlockStatus(blockId, dateStr) {
        if (!allPlannerMap[dateStr]) return;

        const blocks = allPlannerMap[dateStr].blocks || [];
        const idx = blocks.findIndex(b => b.id === blockId);
        if (idx !== -1) {
            const prev = JSON.parse(JSON.stringify(allPlannerMap));
            const currentStatus = blocks[idx].status || 'Not Started';
            if (currentStatus === 'Not Started') {
                blocks[idx].status = 'In Progress';
                blocks[idx].is_completed = false;
            } else if (currentStatus === 'In Progress') {
                blocks[idx].status = 'Completed';
                blocks[idx].is_completed = true;
            } else {
                blocks[idx].status = 'Not Started';
                blocks[idx].is_completed = false;
            }

            renderPlannerTable();
            savePlannerState(prev);
        }
    }

    // Navigation Events (Moves viewed week/day, does NOT mutate actual today)
    const prevDayBtn = document.getElementById('prevDayBtn');
    const nextDayBtn = document.getElementById('nextDayBtn');

    if (prevDayBtn) {
        prevDayBtn.addEventListener('click', () => {
            browsingDate.setDate(browsingDate.getDate() - 1);
            renderPlannerTable();
        });
    }

    if (nextDayBtn) {
        nextDayBtn.addEventListener('click', () => {
            browsingDate.setDate(browsingDate.getDate() + 1);
            renderPlannerTable();
        });
    }

    // Modal Controls
    const addBlockModal = document.getElementById('addBlockModal');
    const openAddBtn = document.getElementById('openAddBlockModalBtn');
    const closeAddBtn = document.getElementById('closeBlockModalBtn');
    const cancelAddBtn = document.getElementById('cancelBlockModalBtn');
    const deleteBlockBtn = document.getElementById('deleteBlockBtn');
    const blockForm = document.getElementById('studyBlockForm');
    const modalTitle = document.getElementById('modalTitle');

    function openModalForCreate(defaults = null) {
        if (modalTitle) modalTitle.textContent = '⚡ Add Focus Task';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'none';
        if (blockForm) blockForm.reset();
        document.getElementById('editingBlockId').value = '';

        const kNow = getCnmKolkataNow();
        let targetDay = (defaults && defaults.day) ? defaults.day : kNow.dayName;
        let targetSlot = (defaults && defaults.slot) ? defaults.slot : getCurrentTimeSlot(kNow.hour, kNow.minute);
        let targetDateStr = (defaults && defaults.dateStr) ? defaults.dateStr : kNow.isoDate;

        if (!defaults && kNow.hour >= 22 && targetSlot === 'Morning') {
            const tomorrowD = parseIsoDate(kNow.isoDate);
            tomorrowD.setDate(tomorrowD.getDate() + 1);
            targetDateStr = formatIsoDate(tomorrowD);
            const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            targetDay = days[tomorrowD.getDay()];
        }

        document.getElementById('editingBlockDate').value = targetDateStr;
        document.getElementById('blockDay').value = targetDay;
        document.getElementById('blockSlot').value = targetSlot;

        if (defaults && defaults.chapter) {
            if (defaults.subject) document.getElementById('blockSubject').value = defaults.subject;
            populateChapterDropdown();
            document.getElementById('blockChapter').value = defaults.chapter;
        } else {
            populateChapterDropdown();
        }

        if (addBlockModal) addBlockModal.style.display = 'flex';
    }

    function openEditModal(blockId, dateStr) {
        const blocks = (allPlannerMap[dateStr] && allPlannerMap[dateStr].blocks) ? allPlannerMap[dateStr].blocks : [];
        const block = blocks.find(b => b.id === blockId);
        if (!block) return;

        if (modalTitle) modalTitle.textContent = '✏️ Edit Focus Task';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'inline-block';

        document.getElementById('editingBlockId').value = block.id;
        document.getElementById('editingBlockDate').value = dateStr;
        document.getElementById('blockDay').value = block.day || 'Monday';
        document.getElementById('blockSlot').value = block.slot || 'Morning';
        document.getElementById('blockSubject').value = block.subject || 'Physics';

        populateChapterDropdown();
        if (block.chapter) {
            const chapSelect = document.getElementById('blockChapter');
            let found = false;
            for (let opt of chapSelect.options) {
                if (opt.value === block.chapter || opt.textContent === block.chapter) {
                    chapSelect.value = opt.value;
                    found = true;
                    break;
                }
            }
            if (!found) {
                for (let opt of chapSelect.options) {
                    if (opt.value && (opt.value.includes(block.chapter) || block.chapter.includes(opt.value))) {
                        chapSelect.value = opt.value;
                        found = true;
                        break;
                    }
                }
            }
            if (!found) {
                const customOpt = document.createElement('option');
                customOpt.value = block.chapter;
                customOpt.textContent = block.chapter;
                customOpt.selected = true;
                chapSelect.appendChild(customOpt);
            }
        } else {
            document.getElementById('blockChapter').value = '';
        }
        document.getElementById('blockTaskType').value = block.task_type || 'Theory';
        document.getElementById('blockDuration').value = block.duration || 60;
        document.getElementById('blockPriority').value = block.priority || 'Medium';
        document.getElementById('blockStatus').value = block.status || (block.is_completed ? 'Completed' : 'Not Started');
        document.getElementById('blockNotes').value = block.notes || '';

        if (addBlockModal) addBlockModal.style.display = 'flex';
    }

    function closeModal() {
        if (addBlockModal) addBlockModal.style.display = 'none';
        if (blockForm) blockForm.reset();
        document.getElementById('editingBlockId').value = '';
        document.getElementById('editingBlockDate').value = '';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'none';
    }

    if (openAddBtn) openAddBtn.addEventListener('click', () => openModalForCreate());
    if (closeAddBtn) closeAddBtn.addEventListener('click', closeModal);
    if (cancelAddBtn) cancelAddBtn.addEventListener('click', closeModal);

    if (deleteBlockBtn) {
        deleteBlockBtn.addEventListener('click', () => {
            const editingId = document.getElementById('editingBlockId').value;
            if (!editingId) return;

            const prev = JSON.parse(JSON.stringify(allPlannerMap));
            Object.keys(allPlannerMap).forEach(dKey => {
                if (allPlannerMap[dKey] && Array.isArray(allPlannerMap[dKey].blocks)) {
                    allPlannerMap[dKey].blocks = allPlannerMap[dKey].blocks.filter(b => b.id !== editingId);
                }
            });

            closeModal();
            renderPlannerTable();
            savePlannerState(prev);
        });
    }

    if (blockForm) {
        blockForm.addEventListener('submit', (e) => {
            e.preventDefault();

            const editingId = document.getElementById('editingBlockId').value;
            const dayName = document.getElementById('blockDay').value;
            const slot = document.getElementById('blockSlot').value;
            const subject = document.getElementById('blockSubject').value;
            const chapter = document.getElementById('blockChapter').value || (subject + ' Study');
            const task_type = document.getElementById('blockTaskType').value;
            const duration = parseInt(document.getElementById('blockDuration').value, 10);
            const priority = document.getElementById('blockPriority').value;
            const status = document.getElementById('blockStatus').value;
            const notes = document.getElementById('blockNotes').value;

            const dayNamesMap = { 'Monday': 0, 'Tuesday': 1, 'Wednesday': 2, 'Thursday': 3, 'Friday': 4, 'Saturday': 5, 'Sunday': 6 };
            const refDateStr = document.getElementById('editingBlockDate').value || formatIsoDate(browsingDate);
            const refD = parseIsoDate(refDateStr);
            const refDayOfWeek = (refD.getDay() + 6) % 7;
            const mondayD = new Date(refD);
            mondayD.setDate(refD.getDate() - refDayOfWeek);

            const targetDayOffset = dayNamesMap[dayName] !== undefined ? dayNamesMap[dayName] : refDayOfWeek;
            const targetD = new Date(mondayD);
            targetD.setDate(mondayD.getDate() + targetDayOffset);
            const dateStr = formatIsoDate(targetD);

            const isCompleted = (status === 'Completed');
            const prev = JSON.parse(JSON.stringify(allPlannerMap));

            if (!allPlannerMap[dateStr]) allPlannerMap[dateStr] = { blocks: [] };

            if (editingId) {
                // If editing and day might have changed, remove from old dates first
                Object.keys(allPlannerMap).forEach(dKey => {
                    if (allPlannerMap[dKey] && Array.isArray(allPlannerMap[dKey].blocks)) {
                        allPlannerMap[dKey].blocks = allPlannerMap[dKey].blocks.filter(b => b.id !== editingId);
                    }
                });
                const updatedBlock = {
                    id: editingId,
                    day: dayName,
                    slot,
                    subject,
                    chapter,
                    task_type,
                    duration,
                    priority,
                    status,
                    is_completed: isCompleted,
                    notes
                };
                allPlannerMap[dateStr].blocks.push(updatedBlock);
            } else {
                const newBlock = {
                    id: 'blk_' + Date.now(),
                    day: dayName,
                    slot,
                    subject,
                    chapter,
                    task_type,
                    duration,
                    priority,
                    status,
                    is_completed: isCompleted,
                    notes
                };
                allPlannerMap[dateStr].blocks.push(newBlock);
            }

            closeModal();
            renderPlannerTable();
            savePlannerState(prev);
        });
    }

    function escapeHtmlStr(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Dynamic AI Recommendations Renderer
    window.renderCnmAiRecommendations = function(recs, hasBcCandidates) {
        const container = document.getElementById('aiRecContainer');
        if (!container) return;

        const isBc = (typeof hasBcCandidates !== 'undefined') ? hasBcCandidates : (window.cnmHasBcCandidates || false);

        if (!Array.isArray(recs) || recs.length === 0) {
            const emptyMsg = isBc
                ? "🎯 All current high-priority chapters have been allocated to this week's planner."
                : "🎯 You're currently in maintenance mode. No high-priority B/C chapters require immediate planner allocation.";
            container.innerHTML = `
                <div style="font-size: 12px; color: var(--text-secondary); text-align: center; padding: 14px 10px; background: rgba(0,0,0,0.25); border-radius: 8px; border: 1px dashed rgba(255,255,255,0.1);">
                    ${emptyMsg}
                </div>
            `;
            return;
        }

        let html = '';
        recs.forEach((rec, rIdx) => {
            let rBadgeColor = '#f43f5e';
            if (rec.priority_level === 'HIGH') rBadgeColor = '#f59e0b';
            if (rec.priority_level === 'MEDIUM') rBadgeColor = '#3b82f6';
            if (rec.priority_level === 'LOW') rBadgeColor = '#64748b';
            if (rec.priority_level === 'MAINTENANCE') rBadgeColor = '#10b981';

            const pScore = parseFloat(rec.priority_score) || 0;
            const numBlocks = parseInt(rec.recommended_blocks) || 1;
            const blockLabel = numBlocks > 1 ? 'Focus Blocks' : 'Focus Block';

            html += `
                <div class="cnm-rec-item" style="background: rgba(0,0,0,0.35); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 12px; display: flex; flex-direction: column; gap: 6px;">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px;">
                        <div>
                            <div style="font-size: 12.5px; font-weight: 800; color: #ffffff; line-height: 1.3;">
                                ${rIdx + 1}. ${escapeHtmlStr(rec.chapter)}
                            </div>
                            <div style="font-size: 11px; color: var(--text-secondary); margin-top: 2px;">
                                ${escapeHtmlStr(rec.subject)} • ${escapeHtmlStr(rec.class_level)} • Grade ${escapeHtmlStr(rec.grade)} • ${escapeHtmlStr(rec.weightage_label)} • Score ${pScore.toFixed(2)}
                            </div>
                        </div>
                        <span style="font-size: 9.5px; font-weight: 800; padding: 2px 7px; border-radius: 4px; background: rgba(0,0,0,0.4); color: ${rBadgeColor}; border: 1px solid ${rBadgeColor}; white-space: nowrap;">
                            ${escapeHtmlStr(rec.priority_level)}
                        </span>
                    </div>

                    <div style="font-size: 11px; color: #d1d5db; line-height: 1.4; font-style: italic; background: rgba(255,255,255,0.03); padding: 6px 8px; border-radius: 6px; border-left: 2px solid ${rBadgeColor};">
                        "${escapeHtmlStr(rec.reason)}"
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 2px;">
                        <span style="font-size: 10.5px; color: var(--text-muted);">
                            Rec: ${numBlocks} ${blockLabel}
                        </span>
                        <button type="button" class="cnm-btn-schedule-block" 
                                data-chap-name="${escapeHtmlStr(rec.chapter)}"
                                data-subject="${escapeHtmlStr(rec.subject)}"
                                data-class="${escapeHtmlStr(rec.class_level)}"
                                style="background: rgba(212,175,55,0.15); border: 1px solid var(--primary-gold); color: var(--primary-gold); font-size: 10.5px; font-weight: 700; padding: 4px 10px; border-radius: 6px; cursor: pointer; transition: all 0.2s ease;">
                            + Schedule Block
                        </button>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;

        // Re-attach handlers for + Schedule Block buttons
        container.querySelectorAll('.cnm-btn-schedule-block').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();

                const chapName = btn.getAttribute('data-chap-name');
                const subj = btn.getAttribute('data-subject');

                openModalForCreate({
                    subject: subj,
                    chapter: chapName
                });
            });
        });
    };

    // Attach handlers for AI Recommended Focus "+ Schedule Block" buttons
    wrapper.querySelectorAll('.cnm-btn-schedule-block').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();

            const chapName = btn.getAttribute('data-chap-name');
            const subj = btn.getAttribute('data-subject');

            openModalForCreate({
                subject: subj,
                chapter: chapName
            });
        });
    });

    // =========================================================================
    // REVIEW QUEUE JAVASCRIPT CONTROLLER (ACTIVE RECALL & SPACING)
    // =========================================================================
    const rqRestNonce = (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
    const RQ_INTERVALS = [1, 3, 7, 14, 30];
    let rqState = {
        items: [],
        overdue: [],
        today: [],
        upcoming: [],
        future: [],
        archived: [],
        counts: { overdue: 0, today: 0, upcoming: 0, total_active: 0, archived: 0 }
    };
    let rqActiveTab = 'all';

    // 1. Collapse / Expand toggle
    const rqToggleBtn = document.getElementById('cnmRqToggleBtn');
    const rqToggleHeader = document.getElementById('cnmRqToggleHeader');
    const rqBody = document.getElementById('cnmRqBody');

    if (rqToggleHeader && rqBody && rqToggleBtn) {
        rqToggleHeader.addEventListener('click', (e) => {
            if (e.target.closest('button') && e.target.closest('button').id !== 'cnmRqToggleBtn') {
                return;
            }
            const isCollapsed = rqBody.style.display === 'none';
            rqBody.style.display = isCollapsed ? 'block' : 'none';
            rqToggleBtn.textContent = isCollapsed ? '▾' : '▸';
        });
    }

    // 2. Tab Filter Switching
    const rqTabBtns = wrapper.querySelectorAll('.cnm-rq-tab-btn');
    rqTabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            rqTabBtns.forEach(b => {
                b.classList.remove('active');
                b.style.background = 'rgba(255,255,255,0.05)';
                b.style.color = b.getAttribute('data-tab') === 'archived' ? 'var(--text-muted)' : '#E5E7EB';
                b.style.borderColor = 'rgba(255,255,255,0.1)';
                b.style.fontWeight = '700';
            });
            btn.classList.add('active');
            btn.style.background = 'rgba(212, 175, 55, 0.2)';
            btn.style.color = 'var(--primary-gold)';
            btn.style.borderColor = 'rgba(212, 175, 55, 0.4)';
            btn.style.fontWeight = '800';

            rqActiveTab = btn.getAttribute('data-tab');
            renderReviewQueue();
        });
    });

    // 3. Fetch Items from REST API
    async function fetchReviewQueue() {
        try {
            const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/items', {
                headers: {
                    'X-WP-Nonce': rqRestNonce,
                    'Accept': 'application/json'
                }
            });
            if (!resp.ok) {
                console.warn('[ReviewQueue] Error loading items:', resp.status);
                return;
            }
            const res = await resp.json();
            if (res && res.success) {
                const data = res.data || res;
                rqState = data;
                if (!rqState.items || !Array.isArray(rqState.items)) {
                    rqState.items = [
                        ...(rqState.overdue || []),
                        ...(rqState.today || []),
                        ...(rqState.upcoming || []),
                        ...(rqState.future || []),
                        ...(rqState.archived || [])
                    ];
                }
                updateReviewQueueBadges();
                renderReviewQueue();

                // Check URL parameter for auto-opening review recall
                const urlParams = new URLSearchParams(window.location.search);
                const reviewItemUid = urlParams.get('review_item_uid');
                if (reviewItemUid) {
                    window.openReviewRecallModalByUid(reviewItemUid);
                }
            }
        } catch (err) {
            console.error('[ReviewQueue] Fetch error:', err);
        }
    }
    window.cnmFetchReviewQueue = fetchReviewQueue;

    // 4. Update Header Badges & Tab Counters
    function updateReviewQueueBadges() {
        const counts = rqState.counts || { overdue: 0, today: 0, upcoming: 0, total_active: 0, archived: 0 };
        
        const bOverdue = document.getElementById('rqBadgeOverdue');
        const cOverdue = document.getElementById('rqCountOverdue');
        const tOverdue = document.getElementById('rqTabCountOverdue');
        if (cOverdue) cOverdue.textContent = counts.overdue;
        if (tOverdue) tOverdue.textContent = counts.overdue;
        if (bOverdue) bOverdue.style.display = counts.overdue > 0 ? 'inline-block' : 'none';

        const bToday = document.getElementById('rqBadgeToday');
        const cToday = document.getElementById('rqCountToday');
        const tToday = document.getElementById('rqTabCountToday');
        if (cToday) cToday.textContent = counts.today;
        if (tToday) tToday.textContent = counts.today;
        if (bToday) bToday.style.display = counts.today > 0 ? 'inline-block' : 'none';

        const cUpcoming = document.getElementById('rqCountUpcoming');
        const tUpcoming = document.getElementById('rqTabCountUpcoming');
        if (cUpcoming) cUpcoming.textContent = counts.upcoming;
        if (tUpcoming) tUpcoming.textContent = counts.upcoming;

        const cArchived = document.getElementById('rqCountArchived');
        if (cArchived) cArchived.textContent = counts.archived;
    }

    // 5. Render Items List
    function renderReviewQueue() {
        const container = document.getElementById('cnmRqItemsContainer');
        if (!container) return;

        let filtered = [];
        if (rqActiveTab === 'all') {
            filtered = (rqState.items || []).filter(it => !it.is_archived);
        } else if (rqActiveTab === 'overdue') {
            filtered = (rqState.items || []).filter(it => it.is_overdue && !it.is_archived);
        } else if (rqActiveTab === 'today') {
            filtered = (rqState.items || []).filter(it => it.is_today && !it.is_archived);
        } else if (rqActiveTab === 'upcoming') {
            filtered = (rqState.items || []).filter(it => it.is_upcoming_7d && !it.is_archived);
        } else if (rqActiveTab === 'archived') {
            filtered = (rqState.items || []).filter(it => !!it.is_archived);
        }

        if (filtered.length === 0) {
            let emptyMsg = 'No review items in this view. Click "+ Add Review Item" to start tracking spaced retrieval.';
            if (rqActiveTab === 'overdue') emptyMsg = '🎉 No overdue concepts! All scheduled reviews are up to date.';
            if (rqActiveTab === 'today') emptyMsg = '☕ No concepts due for review today. Great pacing!';
            if (rqActiveTab === 'upcoming') emptyMsg = 'No reviews scheduled in the next 7 days.';
            if (rqActiveTab === 'archived') emptyMsg = 'No archived concepts. Active concepts can be archived when fully mastered.';

            container.innerHTML = `
                <div style="text-align: center; padding: 28px 16px; background: rgba(0,0,0,0.2); border-radius: 8px; border: 1px dashed rgba(255,255,255,0.1); color: var(--text-muted); font-size: 12.5px;">
                    ${emptyMsg}
                </div>
            `;
            return;
        }

        let html = '';
        filtered.forEach(it => {
            let subjColor = '#3B82F6';
            if (it.subject === 'Chemistry') subjColor = '#10B981';
            if (it.subject === 'Mathematics' || it.subject === 'Biology') subjColor = '#8B5CF6';

            // Recall Result formatting (Student-reported)
            const recallOutcome = it.latest_recall_result || it.last_recall_result;
            let recallBadgeHtml = '<span style="font-size: 11px; color: var(--text-muted);">⚪ Not yet reviewed</span>';
            if (recallOutcome === 'recalled_independently') {
                recallBadgeHtml = '<span style="font-size: 10.5px; font-weight: 800; color: #34D399; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); padding: 2px 7px; border-radius: 4px;">✅ Recalled Independently</span>';
            } else if (recallOutcome === 'partly_recalled') {
                recallBadgeHtml = '<span style="font-size: 10.5px; font-weight: 800; color: #FDE047; background: rgba(245,158,11,0.15); border: 1px solid rgba(245,158,11,0.3); padding: 2px 7px; border-radius: 4px;">⚠️ Partly Recalled</span>';
            } else if (recallOutcome === 'could_not_recall') {
                recallBadgeHtml = '<span style="font-size: 10.5px; font-weight: 800; color: #FCA5A5; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); padding: 2px 7px; border-radius: 4px;">❌ Could Not Recall</span>';
            }

            // Relative date badge
            let dateBadge = '';
            if (it.is_archived) {
                dateBadge = '<span style="font-size: 10.5px; color: var(--text-muted); background: rgba(255,255,255,0.06); padding: 2px 7px; border-radius: 4px;">Archived</span>';
            } else if (it.is_overdue) {
                dateBadge = `<span style="font-size: 10.5px; font-weight: 800; color: #FCA5A5; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.35); padding: 2px 7px; border-radius: 4px;">⚠️ Overdue (${escapeHtmlStr(it.relative_label)})</span>`;
            } else if (it.is_today) {
                dateBadge = '<span style="font-size: 10.5px; font-weight: 800; color: #FDE047; background: rgba(212,175,55,0.15); border: 1px solid rgba(212,175,55,0.4); padding: 2px 7px; border-radius: 4px;">⚡ Due Today</span>';
            } else {
                dateBadge = `<span style="font-size: 10.5px; font-weight: 700; color: #93C5FD; background: rgba(59,130,246,0.12); padding: 2px 7px; border-radius: 4px;">📅 ${escapeHtmlStr(it.relative_label)}</span>`;
            }

            const promptSnippet = it.recall_prompt ? `<div style="font-size: 11.5px; color: #d1d5db; font-style: italic; margin-top: 5px; line-height: 1.35; background: rgba(255,255,255,0.02); padding: 5px 8px; border-radius: 4px; border-left: 2px solid ${subjColor};">Prompt: "${escapeHtmlStr(it.recall_prompt)}"</div>` : '';
            const chapterTag = it.chapter_link ? `<span class="cnm-badge-gold" style="font-size: 10px; padding: 2px 6px;">${escapeHtmlStr(it.chapter_link)}</span>` : '';

            html += `
                <div class="cnm-card cnm-glass-card" style="padding: 12px 16px; border-left: 4px solid ${subjColor}; background: rgba(255,255,255,0.02); border-radius: 8px; display: flex; flex-direction: column; gap: 8px;" data-item-uid="${escapeHtmlStr(it.item_uid)}">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                        <div style="flex: 1; min-width: 240px;">
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;">
                                <span style="font-size: 10px; font-weight: 800; color: ${subjColor}; background: ${subjColor}20; padding: 2px 7px; border-radius: 4px;">${escapeHtmlStr(it.subject)}</span>
                                ${chapterTag}
                                <span style="font-size: 10.5px; color: var(--text-muted);">Interval: <strong>${it.interval_days}d</strong> (Step ${it.interval_index + 1}/5)</span>
                                ${dateBadge}
                            </div>
                            <h4 style="margin: 0; font-size: 14.5px; font-weight: 800; color: #ffffff; line-height: 1.3;">
                                ${escapeHtmlStr(it.concept_title)}
                            </h4>
                            ${promptSnippet}
                            <div style="display: flex; align-items: center; gap: 10px; margin-top: 6px; flex-wrap: wrap;">
                                <span style="font-size: 11px; color: var(--text-secondary);">Last Recall:</span>
                                ${recallBadgeHtml}
                                <span style="font-size: 10px; color: var(--text-muted);">(Student-reported)</span>
                                <span style="font-size: 11px; color: var(--text-secondary); margin-left: 6px;">Next: <strong>${escapeHtmlStr(it.next_review_date)}</strong></span>
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap; flex-shrink: 0;">
                            ${!it.is_archived ? `
                                <button type="button" class="cnm-btn-theme-gold cnm-rq-action-review" data-uid="${escapeHtmlStr(it.item_uid)}" style="background: linear-gradient(135deg, #D4AF37 0%, #B8860B 100%); color: #000; font-weight: 900; border: none; border-radius: 6px; padding: 6px 14px; font-size: 11.5px; cursor: pointer; display: flex; align-items: center; gap: 5px;">
                                    <span>⚡</span> Review
                                </button>
                                <button type="button" class="cnm-rq-action-sched" data-uid="${escapeHtmlStr(it.item_uid)}" style="background: rgba(255,255,255,0.06); color: #E5E7EB; border: 1px solid rgba(255,255,255,0.15); border-radius: 6px; padding: 6px 10px; font-size: 11px; font-weight: 700; cursor: pointer;">
                                    📅 Schedule Task
                                </button>
                            ` : ''}
                            <button type="button" class="cnm-rq-action-edit" data-uid="${escapeHtmlStr(it.item_uid)}" style="background: rgba(255,255,255,0.04); color: #9CA3AF; border: 1px solid rgba(255,255,255,0.1); border-radius: 6px; padding: 6px 9px; font-size: 11px; cursor: pointer;" title="Edit Review Item">
                                ✏️
                            </button>
                            <button type="button" class="cnm-rq-action-archive" data-uid="${escapeHtmlStr(it.item_uid)}" data-archived="${it.is_archived ? '1' : '0'}" style="background: rgba(255,255,255,0.04); color: #9CA3AF; border: 1px solid rgba(255,255,255,0.1); border-radius: 6px; padding: 6px 9px; font-size: 11px; cursor: pointer;" title="${it.is_archived ? 'Unarchive Item' : 'Archive Item'}">
                                ${it.is_archived ? '↩️' : '📦'}
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;

        // Attach event handlers to card action buttons
        container.querySelectorAll('.cnm-rq-action-review').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                window.openReviewRecallModalByUid(uid);
            });
        });

        container.querySelectorAll('.cnm-rq-action-sched').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                const item = (rqState.items || []).find(it => it.item_uid === uid);
                if (item) window.openScheduleRevisionTaskModal(item);
            });
        });

        container.querySelectorAll('.cnm-rq-action-edit').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                const item = (rqState.items || []).find(it => it.item_uid === uid);
                if (item) openReviewItemModal(item);
            });
        });

        container.querySelectorAll('.cnm-rq-action-archive').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                const isArchived = btn.getAttribute('data-archived') === '1';
                archiveReviewItem(uid, !isArchived);
            });
        });
    }

    // 6. Add / Edit Review Item Modal Handler
    const reviewItemModal = document.getElementById('reviewItemModal');
    const reviewItemForm = document.getElementById('reviewItemForm');
    const openAddReviewItemBtn = document.getElementById('openAddReviewItemBtn');
    const closeReviewItemModalBtn = document.getElementById('closeReviewItemModalBtn');
    const cancelReviewItemModalBtn = document.getElementById('cancelReviewItemModalBtn');
    const rqConflictDismissBtn = document.getElementById('rqDismissConflictBtn');

    function openReviewItemModal(item) {
        if (!reviewItemModal) return;
        const alertBox = document.getElementById('rqItemConflictAlert');
        if (alertBox) alertBox.style.display = 'none';

        const defaultDate = wrapper.getAttribute('data-default-review-date') || '<?php echo esc_js($defaultReviewDate); ?>';

        if (item) {
            document.getElementById('reviewItemModalTitle').textContent = '✏️ Edit Review Item';
            document.getElementById('rqEditItemUid').value = item.item_uid;
            document.getElementById('rqEditVersion').value = item.version;
            document.getElementById('rqConceptTitle').value = item.concept_title;
            document.getElementById('rqSubject').value = item.subject;
            document.getElementById('rqNextReviewDate').value = item.next_review_date || defaultDate;
            document.getElementById('rqChapterLink').value = item.chapter_link || '';
            document.getElementById('rqRecallPrompt').value = item.recall_prompt || '';
            document.getElementById('rqShortNote').value = item.short_note || '';
        } else {
            document.getElementById('reviewItemModalTitle').textContent = '⚡ Add Review Item';
            document.getElementById('rqEditItemUid').value = '';
            document.getElementById('rqEditVersion').value = '';
            document.getElementById('rqConceptTitle').value = '';
            document.getElementById('rqSubject').value = 'Physics';
            document.getElementById('rqNextReviewDate').value = defaultDate;
            document.getElementById('rqChapterLink').value = '';
            document.getElementById('rqRecallPrompt').value = '';
            document.getElementById('rqShortNote').value = '';
        }
        reviewItemModal.style.display = 'flex';
    }

    if (openAddReviewItemBtn) {
        openAddReviewItemBtn.addEventListener('click', () => openReviewItemModal(null));
    }
    if (closeReviewItemModalBtn) {
        closeReviewItemModalBtn.addEventListener('click', () => { reviewItemModal.style.display = 'none'; });
    }
    if (cancelReviewItemModalBtn) {
        cancelReviewItemModalBtn.addEventListener('click', () => { reviewItemModal.style.display = 'none'; });
    }
    if (rqConflictDismissBtn) {
        rqConflictDismissBtn.addEventListener('click', () => {
            const alertBox = document.getElementById('rqItemConflictAlert');
            if (alertBox) alertBox.style.display = 'none';
        });
    }

    if (reviewItemForm) {
        reviewItemForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('saveReviewItemSubmitBtn');
            const alertBox = document.getElementById('rqItemConflictAlert');
            if (alertBox) alertBox.style.display = 'none';

            const payload = {
                item_uid: document.getElementById('rqEditItemUid').value.trim() || undefined,
                expected_version: document.getElementById('rqEditVersion').value ? parseInt(document.getElementById('rqEditVersion').value, 10) : undefined,
                concept_title: document.getElementById('rqConceptTitle').value.trim(),
                subject: document.getElementById('rqSubject').value,
                next_review_date: document.getElementById('rqNextReviewDate').value,
                chapter_link: document.getElementById('rqChapterLink').value.trim() || null,
                recall_prompt: document.getElementById('rqRecallPrompt').value.trim() || null,
                short_note: document.getElementById('rqShortNote').value.trim() || null
            };

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving... ⏳';
            }

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/items', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rqRestNonce,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const res = await resp.json();

                if (resp.status === 409) {
                    // Optimistic Concurrency Conflict: preserve user's form inputs and provide recovery!
                    if (alertBox) {
                        document.getElementById('rqConflictMsg').textContent = res.error || 'Conflict: This item was modified by another update.';
                        alertBox.style.display = 'block';
                    }
                    if (res.server_item && res.server_item.version) {
                        document.getElementById('rqEditVersion').value = res.server_item.version;
                    }
                    return;
                }

                if (!resp.ok || !res.success) {
                    alert('Error saving review item: ' + (res.error || 'Unknown error'));
                    return;
                }

                // Success
                reviewItemModal.style.display = 'none';
                fetchReviewQueue();
            } catch (err) {
                alert('Network error while saving review item: ' + err.message);
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Save Review Item';
                }
            }
        });
    }

    // 7. Active Recall Review Flow Modal
    const recallModal = document.getElementById('reviewRecallModal');
    const closeRecallModalBtn = document.getElementById('closeReviewRecallModalBtn');
    const cancelRecallModalBtn = document.getElementById('cancelReviewRecallModalBtn');
    const rqRevealNoteBtn = document.getElementById('rqRevealNoteBtn');
    const rqRevealTriggerWrap = document.getElementById('rqRevealNoteTriggerWrap');
    const rqRevealedNoteSection = document.getElementById('rqRevealedNoteSection');
    const rqSchedulePreviewSection = document.getElementById('rqSchedulePreviewSection');
    const rqProposedDateLabel = document.getElementById('rqProposedDateLabel');
    const rqCustomNextDateInput = document.getElementById('rqCustomNextDateInput');
    const submitRecallOutcomeBtn = document.getElementById('submitRecallOutcomeBtn');
    const recallModalItemUid = document.getElementById('recallModalItemUid');
    const recallModalCurrentIndex = document.getElementById('recallModalCurrentIndex');
    const recallModalSelectedResult = document.getElementById('recallModalSelectedResult');

    window.openReviewRecallModal = function(item) {
        if (!recallModal || !item) return;

        recallModalItemUid.value = item.item_uid;
        recallModalCurrentIndex.value = item.interval_index !== undefined ? item.interval_index : 0;
        recallModalSelectedResult.value = '';

        document.getElementById('recallModalConceptTitle').textContent = item.concept_title;
        const subjTag = document.getElementById('recallModalSubjectTag');
        if (subjTag) {
            subjTag.textContent = item.subject;
            let subjColor = '#3B82F6';
            if (item.subject === 'Chemistry') subjColor = '#10B981';
            if (item.subject === 'Mathematics' || item.subject === 'Biology') subjColor = '#8B5CF6';
            subjTag.style.background = subjColor + '20';
            subjTag.style.color = subjColor;
            subjTag.style.border = '1px solid ' + subjColor + '40';
        }

        document.getElementById('recallModalIntervalText').innerHTML = `Current Interval: <strong>${item.interval_days || 1} day${(item.interval_days || 1) > 1 ? 's' : ''} (Step ${(item.interval_index || 0) + 1}/5)</strong>`;
        document.getElementById('recallModalNextDueText').innerHTML = `Next Due: <strong>${escapeHtmlStr(item.next_review_date || 'Today')}</strong>`;

        const promptText = item.recall_prompt && item.recall_prompt.trim() 
            ? item.recall_prompt 
            : `Attempt to recall all definitions, key formulas, assumptions, and principles of "${item.concept_title}" from memory.`;
        document.getElementById('recallModalPromptText').textContent = promptText;

        const noteText = item.short_note && item.short_note.trim() 
            ? item.short_note 
            : 'No saved note recorded for this concept.';
        document.getElementById('recallModalSavedNoteText').textContent = noteText;

        // Reset 4-step recall flow state
        if (rqRevealTriggerWrap) rqRevealTriggerWrap.style.display = 'block';
        if (rqRevealedNoteSection) rqRevealedNoteSection.style.display = 'none';
        if (rqSchedulePreviewSection) rqSchedulePreviewSection.style.display = 'none';

        // Reset choice buttons styling
        recallModal.querySelectorAll('.cnm-recall-choice-btn').forEach(b => {
            b.style.boxShadow = 'none';
            b.style.transform = 'none';
            const outcome = b.getAttribute('data-outcome');
            if (outcome === 'could_not_recall') b.style.borderColor = 'rgba(239, 68, 68, 0.3)';
            if (outcome === 'partly_recalled') b.style.borderColor = 'rgba(245, 158, 11, 0.3)';
            if (outcome === 'recalled_independently') b.style.borderColor = 'rgba(16, 185, 129, 0.3)';
        });

        if (submitRecallOutcomeBtn) {
            submitRecallOutcomeBtn.disabled = true;
            submitRecallOutcomeBtn.style.opacity = '0.5';
            submitRecallOutcomeBtn.style.cursor = 'not-allowed';
            submitRecallOutcomeBtn.textContent = 'Submit Review';
        }

        recallModal.style.display = 'flex';
    };

    window.openReviewRecallModalByUid = function(uid) {
        const item = (rqState.items || []).find(it => it.item_uid === uid);
        if (item) {
            window.openReviewRecallModal(item);
        } else {
            fetchReviewQueue().then(() => {
                const lateItem = (rqState.items || []).find(it => it.item_uid === uid);
                if (lateItem) window.openReviewRecallModal(lateItem);
            });
        }
    };

    if (closeRecallModalBtn) {
        closeRecallModalBtn.addEventListener('click', () => { recallModal.style.display = 'none'; });
    }
    if (cancelRecallModalBtn) {
        cancelRecallModalBtn.addEventListener('click', () => { recallModal.style.display = 'none'; });
    }

    if (rqRevealNoteBtn) {
        rqRevealNoteBtn.addEventListener('click', () => {
            if (rqRevealTriggerWrap) rqRevealTriggerWrap.style.display = 'none';
            if (rqRevealedNoteSection) rqRevealedNoteSection.style.display = 'flex';
        });
    }

    // Step 3 Choice Selection & Transparent Interval Preview
    recallModal.querySelectorAll('.cnm-recall-choice-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const outcome = btn.getAttribute('data-outcome');
            recallModalSelectedResult.value = outcome;

            // Highlight chosen button
            recallModal.querySelectorAll('.cnm-recall-choice-btn').forEach(b => {
                b.style.boxShadow = 'none';
                b.style.transform = 'none';
                const o = b.getAttribute('data-outcome');
                if (o === 'could_not_recall') b.style.borderColor = 'rgba(239, 68, 68, 0.3)';
                if (o === 'partly_recalled') b.style.borderColor = 'rgba(245, 158, 11, 0.3)';
                if (o === 'recalled_independently') b.style.borderColor = 'rgba(16, 185, 129, 0.3)';
            });
            btn.style.boxShadow = '0 0 12px rgba(212, 175, 55, 0.4)';
            btn.style.borderColor = 'var(--primary-gold)';
            btn.style.transform = 'scale(1.02)';

            // Compute next interval according to transparent scheduling defaults
            const currIdx = parseInt(recallModalCurrentIndex.value, 10) || 0;
            let newIdx = 0;
            if (outcome === 'could_not_recall') {
                newIdx = 0; // reset to 1d
            } else if (outcome === 'partly_recalled') {
                newIdx = currIdx; // retain current interval
            } else if (outcome === 'recalled_independently') {
                newIdx = Math.min(currIdx + 1, RQ_INTERVALS.length - 1); // advance 1 index, capped at 30d
            }

            const intervalDays = RQ_INTERVALS[newIdx];

            // Local Asia/Kolkata date computation
            const todayStr = wrapper.getAttribute('data-today-date') || new Date().toISOString().split('T')[0];
            const parts = todayStr.split('-').map(Number);
            const nextDateObj = new Date(parts[0], parts[1] - 1, parts[2] + intervalDays);
            const yyyy = nextDateObj.getFullYear();
            const mm = String(nextDateObj.getMonth() + 1).padStart(2, '0');
            const dd = String(nextDateObj.getDate()).padStart(2, '0');
            const proposedDate = `${yyyy}-${mm}-${dd}`;

            if (rqProposedDateLabel) {
                rqProposedDateLabel.textContent = `${proposedDate} (+${intervalDays} day${intervalDays > 1 ? 's' : ''} • Step ${newIdx + 1}/5)`;
            }
            if (rqCustomNextDateInput) {
                rqCustomNextDateInput.value = proposedDate;
            }
            if (rqSchedulePreviewSection) {
                rqSchedulePreviewSection.style.display = 'block';
            }

            if (submitRecallOutcomeBtn) {
                submitRecallOutcomeBtn.disabled = false;
                submitRecallOutcomeBtn.style.opacity = '1';
                submitRecallOutcomeBtn.style.cursor = 'pointer';
            }
        });
    });

    if (submitRecallOutcomeBtn) {
        submitRecallOutcomeBtn.addEventListener('click', async () => {
            const itemUid = recallModalItemUid.value;
            const outcome = recallModalSelectedResult.value;
            const customNextDate = rqCustomNextDateInput.value;

            if (!itemUid || !outcome) {
                alert('Please select a recall outcome before submitting.');
                return;
            }

            // Client-generated unique submission ID for idempotency protection
            const submissionId = 'sub_' + itemUid + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);

            submitRecallOutcomeBtn.disabled = true;
            submitRecallOutcomeBtn.textContent = 'Submitting... ⏳';

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rqRestNonce,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        item_uid: itemUid,
                        submission_id: submissionId,
                        recall_result: outcome,
                        custom_next_date: customNextDate
                    })
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    alert('Error submitting review: ' + (res.error || 'Unknown error'));
                    submitRecallOutcomeBtn.disabled = false;
                    submitRecallOutcomeBtn.textContent = 'Submit Review';
                    return;
                }

                recallModal.style.display = 'none';
                fetchReviewQueue();
            } catch (err) {
                alert('Network error while recording review: ' + err.message);
                submitRecallOutcomeBtn.disabled = false;
                submitRecallOutcomeBtn.textContent = 'Submit Review';
            }
        });
    }

    // 8. Schedule Revision Task Modal Handler
    const schedTaskModal = document.getElementById('scheduleRevisionTaskModal');
    const schedTaskForm = document.getElementById('scheduleRevisionTaskForm');
    const closeSchedTaskModalBtn = document.getElementById('closeSchedTaskModalBtn');
    const cancelSchedTaskModalBtn = document.getElementById('cancelSchedTaskModalBtn');

    window.openScheduleRevisionTaskModal = function(item) {
        if (!schedTaskModal || !item) return;

        const alertBox = document.getElementById('schedTaskDuplicateAlert');
        if (alertBox) alertBox.style.display = 'none';

        document.getElementById('schedTaskItemUid').value = item.item_uid;
        document.getElementById('schedTaskConceptTitle').textContent = item.concept_title;
        document.getElementById('schedTaskSubject').textContent = item.subject + (item.chapter_link ? ' • ' + item.chapter_link : '');

        const todayStr = wrapper.getAttribute('data-today-date') || new Date().toISOString().split('T')[0];
        const taskDate = (item.next_review_date && item.next_review_date >= todayStr) ? item.next_review_date : todayStr;
        document.getElementById('schedTaskDateInput').value = taskDate;
        document.getElementById('schedTaskDurationSelect').value = '45';
        document.getElementById('schedTaskNotesInput').value = 'Active Recall Revision: ' + item.concept_title;

        schedTaskModal.style.display = 'flex';
    };

    if (closeSchedTaskModalBtn) {
        closeSchedTaskModalBtn.addEventListener('click', () => { schedTaskModal.style.display = 'none'; });
    }
    if (cancelSchedTaskModalBtn) {
        cancelSchedTaskModalBtn.addEventListener('click', () => { schedTaskModal.style.display = 'none'; });
    }

    if (schedTaskForm) {
        schedTaskForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('submitSchedTaskBtn');
            const alertBox = document.getElementById('schedTaskDuplicateAlert');
            if (alertBox) alertBox.style.display = 'none';

            const payload = {
                item_uid: document.getElementById('schedTaskItemUid').value,
                date: document.getElementById('schedTaskDateInput').value,
                slot: document.getElementById('schedTaskSlotSelect').value,
                duration: parseInt(document.getElementById('schedTaskDurationSelect').value, 10),
                notes: document.getElementById('schedTaskNotesInput').value.trim()
            };

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Adding to Planner... ⏳';
            }

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/schedule-task', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rqRestNonce,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const res = await resp.json();

                if (resp.status === 409) {
                    if (alertBox) {
                        document.getElementById('schedTaskDuplicateMsg').textContent = res.error || 'A revision task for this concept is already scheduled on this date.';
                        alertBox.style.display = 'block';
                    }
                    return;
                }

                if (!resp.ok || !res.success) {
                    alert('Error scheduling task: ' + (res.error || 'Unknown error'));
                    return;
                }

                // Success: update planner table with new state
                schedTaskModal.style.display = 'none';
                if (res.data && res.data.planner_state) {
                    plannerState = res.data.planner_state;
                    renderPlannerTable();
                }
            } catch (err) {
                alert('Network error while scheduling revision task: ' + err.message);
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Add to Planner';
                }
            }
        });
    }

    // 9. Archive / Unarchive Handler
    async function archiveReviewItem(itemUid, shouldArchive) {
        try {
            const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/archive', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': rqRestNonce,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    item_uid: itemUid,
                    is_archived: shouldArchive ? 1 : 0
                })
            });
            const res = await resp.json();
            if (!resp.ok || !res.success) {
                alert('Error updating archive status: ' + (res.error || 'Unknown error'));
                return;
            }
            fetchReviewQueue();
        } catch (err) {
            alert('Network error while archiving item: ' + err.message);
        }
    }

    // Load Review Queue on initialization
    fetchReviewQueue();

    // Initial Render & cached recommendations check
    if (window.cnmLatestRecommendations && Array.isArray(window.cnmLatestRecommendations)) {
        window.renderCnmAiRecommendations(window.cnmLatestRecommendations);
    }
    populateChapterDropdown();
    renderPlannerTable();
});
</script>
