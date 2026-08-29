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

// Load persisted planner state from UniversalToolRepository
$repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$savedState = $repo->getCurrentState($studentId, 'power_planner', 'default');
$savedData = ($savedState && isset($savedState->data_decoded)) ? $savedState->data_decoded : [];

$schemaVersion = $savedData['schemaVersion'] ?? 1;
$allPlannerMap = $savedData['planner'] ?? [];

// Load Rank Snapshot grades for Weak Node Recovery Rule
$rankState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
$rankData = ($rankState && isset($rankState->data_decoded)) ? $rankState->data_decoded : [];
$rankSnapshotGrades = $rankData['grades'] ?? (get_user_meta($studentId, 'cnm_chapter_grades_data', true)['grades'] ?? []);

// Load AI Weekly Focus Recommendations from ChapterPriorityEngine
$allPrioritiesForCheck = \CNM\Dashboard\Services\ChapterPriorityEngine::calculateAllPriorities($studentId, $targetExam, 'all', $rankSnapshotGrades);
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
     data-class="<?php echo esc_attr($currentClass); ?>">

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
    const rankSnapshotGrades = <?php echo json_encode($rankSnapshotGrades); ?> || {};
    const masterChapters = <?php echo json_encode($chaptersMaster); ?>;
    const timeBlocks = <?php echo json_encode($timeBlocks); ?>;

    const toolManager = typeof UniversalToolManager !== 'undefined' 
        ? new UniversalToolManager('power_planner', 'default') 
        : null;

    let selectedDate = new Date();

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
        const now = new Date();
        return d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth() && d.getDate() === now.getDate();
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

        // 2. Subject Distribution (% Duration)
        const subjWrap = document.getElementById('subjectDistributionWrap');
        if (subjWrap) {
            let html = '';
            activeSubjs.forEach(subj => {
                const sMins = subjMinsMap[subj];
                const sHrs = (sMins / 60).toFixed(1);
                const pct = (totalPlannedMins > 0) ? Math.round((sMins / totalPlannedMins) * 100) : 0;
                let tagClass = 'tag-physics';
                if (subj === 'Chemistry') tagClass = 'tag-chemistry';
                if (subj === 'Mathematics' || subj === 'Biology') tagClass = 'tag-math';

                html += `
                    <div class="cnm-subject-focus-item ${tagClass}">
                        <span>${subj} (${pct}%)</span>
                        <strong>${sHrs} hrs</strong>
                    </div>
                `;
            });
            subjWrap.innerHTML = html;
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
            if (insights.length === 0) {
                listEl.innerHTML = 'Allocate focus blocks based on subject weakness gravity rather than fixed clock times.';
            } else {
                let html = '';
                insights.forEach(item => {
                    html += `
                        <div style="font-size: 11.5px; color: var(--text-primary); margin-bottom: 4px;">
                            <strong>${item.icon} ${item.title}:</strong> ${item.msg}
                        </div>
                    `;
                });
                listEl.innerHTML = html;
            }
        }
    }

    function renderPlannerTable() {
        const dateStr = formatIsoDate(selectedDate);
        const displayDate = formatDisplayDate(selectedDate);

        const dateTitleEl = document.getElementById('selectedDateTitle');
        const todayBadgeEl = document.getElementById('selectedTodayBadge');
        if (dateTitleEl) dateTitleEl.textContent = displayDate;
        if (todayBadgeEl) todayBadgeEl.style.display = isToday(selectedDate) ? 'inline-block' : 'none';

        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const selectedDayName = days[selectedDate.getDay()];

        // Highlight header column
        document.querySelectorAll('.day-col-header').forEach(th => {
            const dayAttr = th.getAttribute('data-day');
            const isSel = (dayAttr === selectedDayName);
            if (isSel) th.classList.add('today-col');
            else th.classList.remove('today-col');

            const badge = th.querySelector('.col-badge');
            if (badge) badge.style.display = (isSel && isToday(selectedDate)) ? 'inline-block' : 'none';
        });

        // Loop over each day of the week containing selectedDate
        const currD = new Date(selectedDate);
        const dayOfWeek = (currD.getDay() + 6) % 7;
        const mondayD = new Date(currD);
        mondayD.setDate(currD.getDate() - dayOfWeek);

        for (let i = 0; i < 7; i++) {
            const checkD = new Date(mondayD);
            checkD.setDate(mondayD.getDate() + i);
            const dStr = formatIsoDate(checkD);
            const dName = days[checkD.getDay()];
            const isSel = (dName === selectedDayName);

            const dBlocks = (allPlannerMap[dStr] && allPlannerMap[dStr].blocks) ? allPlannerMap[dStr].blocks : [];

            Object.keys(timeBlocks).forEach(slotKey => {
                const cellEl = document.getElementById(`cell_${dName}_${slotKey}`);
                const tdEl = cellEl ? cellEl.closest('td') : null;
                if (tdEl) {
                    if (isSel) tdEl.classList.add('today-cell');
                    else tdEl.classList.remove('today-cell');
                }

                if (cellEl) {
                    const slotBlocks = dBlocks.filter(b => b.slot === slotKey);
                    if (slotBlocks.length === 0) {
                        cellEl.innerHTML = '<span class="empty-cell-text">No Tasks Planned</span>';
                    } else {
                        let html = '';
                        slotBlocks.forEach(blk => {
                            const isComp = (blk.status === 'Completed');
                            const isInProg = (blk.status === 'In Progress');
                            let tagClass = 'tag-physics';
                            if (blk.subject === 'Chemistry') tagClass = 'tag-chemistry';
                            if (blk.subject === 'Mathematics' || blk.subject === 'Biology') tagClass = 'tag-math';

                            const checkSymbol = isComp ? '✓' : (isInProg ? '⚡' : '○');
                            const checkColor = isComp ? '#10b981' : (isInProg ? '#60a5fa' : 'rgba(255,255,255,0.4)');

                            html += `
                                <div class="cnm-task-card ${tagClass} ${isComp ? 'is-completed-card' : ''}" data-block-id="${blk.id}" data-date="${dStr}">
                                    <div class="cnm-task-header">
                                        <span class="cnm-task-tag">${blk.subject}</span>
                                        <span class="cnm-task-status-pill" data-block-id="${blk.id}" style="color: ${checkColor};">${checkSymbol}</span>
                                    </div>
                                    <div class="cnm-task-title">${blk.chapter || blk.subject}</div>
                                    <div class="cnm-task-meta">
                                        <span>${blk.task_type || 'Study'}</span>
                                        <span>${blk.duration || 60}m</span>
                                    </div>
                                </div>
                            `;
                        });
                        cellEl.innerHTML = html;
                    }
                }
            });
        }

        // Attach event listeners for Card Clicks & Status Toggle
        document.querySelectorAll('.cnm-task-card').forEach(card => {
            card.addEventListener('click', (e) => {
                const statusPill = e.target.closest('.cnm-task-status-pill');
                const bId = card.getAttribute('data-block-id');
                const bDate = card.getAttribute('data-date');

                if (statusPill) {
                    e.stopPropagation();
                    toggleBlockStatus(bId, bDate);
                } else {
                    openEditModal(bId, bDate);
                }
            });
        });

        calculatePlannerAnalytics(dateStr);
        generatePlannerIntelligence(dateStr);
    }

    function savePlannerState() {
        if (Array.isArray(allPlannerMap)) allPlannerMap = {};

        const payloadData = {
            schemaVersion: 1,
            planner: allPlannerMap,
            updated_at: new Date().toISOString()
        };

        if (toolManager) toolManager.autosave(payloadData, 0);

        fetch('/wp-json/cnm-dashboard/v1/tools/state', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : ''
            },
            body: JSON.stringify({
                tool_type: 'power_planner',
                tool_key: 'default',
                data: payloadData,
                status: 'active',
                progress: 0
            })
        }).then(() => {
            return fetch('/wp-json/cnm-dashboard/v2/refocus/priority', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : ''
                },
                body: JSON.stringify({})
            });
        }).then(res => res ? res.json() : null)
        .then(res => {
            if (res && res.success) {
                window.cnmLatestRecommendations = res.recommendations;
                window.cnmHasBcCandidates = res.has_bc_candidates;
                if (typeof window.renderCnmAiRecommendations === 'function') {
                    window.renderCnmAiRecommendations(res.recommendations, res.has_bc_candidates);
                }
            }
        }).catch(err => console.log('[Power Planner Sync Error]', err));

        window.dispatchEvent(new CustomEvent('cnm:planner-updated', { detail: payloadData }));
    }

    window.addEventListener('cnm:planner-updated', (e) => {
        if (e.detail && e.detail.planner) {
            allPlannerMap = e.detail.planner;
            if (Array.isArray(allPlannerMap)) allPlannerMap = {};
            renderPlannerTable();
        }
    });

    function toggleBlockStatus(blockId, dateStr) {
        if (!allPlannerMap[dateStr]) return;

        const blocks = allPlannerMap[dateStr].blocks || [];
        const idx = blocks.findIndex(b => b.id === blockId);
        if (idx !== -1) {
            const currentStatus = blocks[idx].status || 'Not Started';
            if (currentStatus === 'Not Started') blocks[idx].status = 'In Progress';
            else if (currentStatus === 'In Progress') blocks[idx].status = 'Completed';
            else blocks[idx].status = 'Not Started';

            renderPlannerTable();
            savePlannerState();
        }
    }

    // Navigation Events
    const prevDayBtn = document.getElementById('prevDayBtn');
    const nextDayBtn = document.getElementById('nextDayBtn');

    if (prevDayBtn) {
        prevDayBtn.addEventListener('click', () => {
            selectedDate.setDate(selectedDate.getDate() - 1);
            renderPlannerTable();
        });
    }

    if (nextDayBtn) {
        nextDayBtn.addEventListener('click', () => {
            selectedDate.setDate(selectedDate.getDate() + 1);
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

    function openModalForCreate() {
        if (modalTitle) modalTitle.textContent = '⚡ Add Focus Task';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'none';
        if (blockForm) blockForm.reset();
        document.getElementById('editingBlockId').value = '';
        if (addBlockModal) addBlockModal.style.display = 'flex';
        populateChapterDropdown();
    }

    function openEditModal(blockId, dateStr) {
        const blocks = (allPlannerMap[dateStr] && allPlannerMap[dateStr].blocks) ? allPlannerMap[dateStr].blocks : [];
        const block = blocks.find(b => b.id === blockId);
        if (!block) return;

        if (modalTitle) modalTitle.textContent = '✏️ Edit Focus Task';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'inline-block';

        document.getElementById('editingBlockId').value = block.id;
        document.getElementById('blockDay').value = block.day || 'Monday';
        document.getElementById('blockSlot').value = block.slot || 'Morning';
        document.getElementById('blockSubject').value = block.subject || 'Physics';

        populateChapterDropdown();
        document.getElementById('blockChapter').value = block.chapter || '';
        document.getElementById('blockTaskType').value = block.task_type || 'Theory';
        document.getElementById('blockDuration').value = block.duration || 60;
        document.getElementById('blockPriority').value = block.priority || 'Medium';
        document.getElementById('blockStatus').value = block.status || 'Not Started';
        document.getElementById('blockNotes').value = block.notes || '';

        if (addBlockModal) addBlockModal.style.display = 'flex';
    }

    function closeModal() {
        if (addBlockModal) addBlockModal.style.display = 'none';
        if (blockForm) blockForm.reset();
        document.getElementById('editingBlockId').value = '';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'none';
    }

    if (openAddBtn) openAddBtn.addEventListener('click', openModalForCreate);
    if (closeAddBtn) closeAddBtn.addEventListener('click', closeModal);
    if (cancelAddBtn) cancelAddBtn.addEventListener('click', closeModal);

    if (deleteBlockBtn) {
        deleteBlockBtn.addEventListener('click', () => {
            const editingId = document.getElementById('editingBlockId').value;
            if (!editingId) return;

            const dateStr = formatIsoDate(selectedDate);
            if (allPlannerMap[dateStr]) {
                allPlannerMap[dateStr].blocks = (allPlannerMap[dateStr].blocks || []).filter(b => b.id !== editingId);
            }

            closeModal();
            renderPlannerTable();
            savePlannerState();
        });
    }

    if (blockForm) {
        blockForm.addEventListener('submit', (e) => {
            e.preventDefault();

            const editingId = document.getElementById('editingBlockId').value;
            const dayName = document.getElementById('blockDay').value;
            const slot = document.getElementById('blockSlot').value;
            const subject = document.getElementById('blockSubject').value;
            const chapter = document.getElementById('blockChapter').value || subject + ' Study';
            const task_type = document.getElementById('blockTaskType').value;
            const duration = parseInt(document.getElementById('blockDuration').value, 10);
            const priority = document.getElementById('blockPriority').value;
            const status = document.getElementById('blockStatus').value;
            const notes = document.getElementById('blockNotes').value;

            const dateStr = formatIsoDate(selectedDate);
            if (!allPlannerMap[dateStr]) allPlannerMap[dateStr] = { blocks: [] };

            if (editingId) {
                const idx = (allPlannerMap[dateStr].blocks || []).findIndex(b => b.id === editingId);
                if (idx !== -1) {
                    allPlannerMap[dateStr].blocks[idx] = { id: editingId, day: dayName, slot, subject, chapter, task_type, duration, priority, status, notes };
                }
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
                    notes
                };
                allPlannerMap[dateStr].blocks.push(newBlock);
            }

            closeModal();
            renderPlannerTable();
            savePlannerState();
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

                openModalForCreate();

                if (subj) {
                    const subjSelect = document.getElementById('blockSubject');
                    if (subjSelect) {
                        subjSelect.value = subj;
                        populateChapterDropdown();
                    }
                }

                if (chapName) {
                    const chapSelect = document.getElementById('blockChapter');
                    if (chapSelect) {
                        let found = false;
                        for (let i = 0; i < chapSelect.options.length; i++) {
                            if (chapSelect.options[i].value === chapName || chapSelect.options[i].text.includes(chapName)) {
                                chapSelect.selectedIndex = i;
                                found = true;
                                break;
                            }
                        }
                        if (!found && chapSelect.options.length > 0) {
                            const opt = document.createElement('option');
                            opt.value = chapName;
                            opt.text = chapName;
                            opt.selected = true;
                            chapSelect.appendChild(opt);
                        }
                    }
                }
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

            openModalForCreate();

            if (subj) {
                const subjSelect = document.getElementById('blockSubject');
                if (subjSelect) {
                    subjSelect.value = subj;
                    populateChapterDropdown();
                }
            }

            if (chapName) {
                const chapSelect = document.getElementById('blockChapter');
                if (chapSelect) {
                    // Match option value by text or exact name
                    let found = false;
                    for (let i = 0; i < chapSelect.options.length; i++) {
                        if (chapSelect.options[i].value === chapName || chapSelect.options[i].text.includes(chapName)) {
                            chapSelect.selectedIndex = i;
                            found = true;
                            break;
                        }
                    }
                    if (!found && chapSelect.options.length > 0) {
                        const opt = document.createElement('option');
                        opt.value = chapName;
                        opt.text = chapName;
                        opt.selected = true;
                        chapSelect.appendChild(opt);
                    }
                }
            }
        });
    });

    // Initial Render & cached recommendations check
    if (window.cnmLatestRecommendations && Array.isArray(window.cnmLatestRecommendations)) {
        window.renderCnmAiRecommendations(window.cnmLatestRecommendations);
    }
    populateChapterDropdown();
    renderPlannerTable();
});
</script>
