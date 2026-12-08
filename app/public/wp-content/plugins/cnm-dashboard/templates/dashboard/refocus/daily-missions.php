<?php
/**
 * Component: REFOCUS -> Daily Missions Execution Workspace
 * 
 * Production Clean Execution Workspace:
 * - Single Source of Truth: Universal Tool State 'power_planner', key 'default' (planner[YYYY-MM-DD])
 * - Clean Action Buttons: Removed arrow '›' and disabled card hover lift. Button reads 'START MISSION' / 'IN PROGRESS' / 'COMPLETED'.
 * - Dynamic Daily Checklist: Interactive checkboxes saved into planner[todayDateStr].checklist (zero page reload).
 * - Removed "— CNM System Labs" from Motivation Card.
 * - Proper 20px gap spacing between layout containers.
 * - Live in-place JS re-render for zero page refreshes.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */

$studentId = $dto->studentId ?? get_current_user_id();
$repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
$dmPlanSvc = class_exists(\CNM\Dashboard\App\Services\Refocus\PlanJourneyService::class)
    ? new \CNM\Dashboard\App\Services\Refocus\PlanJourneyService($repo)
    : null;
$todayStr = $dmPlanSvc
    ? $dmPlanSvc->resolveStudentNow((int) $studentId)->format('Y-m-d')
    : (function_exists('current_time') ? current_time('Y-m-d') : date('Y-m-d'));
$tomorrowStr = date('Y-m-d', strtotime($todayStr . ' +1 day'));

// 1. Fetch Universal Power Planner State from Repository (Single Source of Truth)
$plannerState = $repo->getCurrentState($studentId, 'power_planner', 'default');
$plannerData = ($plannerState && isset($plannerState->data_decoded)) ? $plannerState->data_decoded : [];

$allPlannerMap = $plannerData['planner'] ?? [];
$todayDateObj = $allPlannerMap[$todayStr] ?? [];
$todayBlocks = $todayDateObj['blocks'] ?? [];
$todayChecklistState = $todayDateObj['checklist'] ?? [];
$tomorrowBlocks = $allPlannerMap[$tomorrowStr]['blocks'] ?? [];

// 2. Load Daily Motivation Engine (200 Categorized Quotes)
$motivationJsonFile = dirname(__DIR__, 2) . '/assets/data/daily-motivation.json';
$motivationList = [];
if (file_exists($motivationJsonFile)) {
    $motivationList = json_decode(file_get_contents($motivationJsonFile), true) ?: [];
}
$daysSinceEpoch = (int) floor(time() / 86400);
$quoteCount = count($motivationList) ?: 1;
$quoteIndex = $daysSinceEpoch % $quoteCount;
$currentMotivation = $motivationList[$quoteIndex] ?? [
    'quote' => "Small daily efforts today become tomorrow's rank. Stay disciplined. Progress compounds.",
    'category' => "Execution"
];

// 3. Dynamic Calculation Engine for Today's Plan
$todayMissions = [];
$completedCount = 0;
$todayPlannedMins = 0;
$todayCompletedMins = 0;

$hasRevisionCompleted = false;
$hasTestCompleted = false;
$hasNotesCompleted = false;

// Per-Subject Data Aggregator
$subjectAggregator = [];
$seenDailyMissionIds = [];

foreach ($todayBlocks as $bIdx => $block) {
    if (!is_array($block)) {
        continue;
    }
    $statusRaw = trim((string) ($block['status'] ?? 'Not Started'));
    if (strtolower($statusRaw) === 'cancelled') {
        continue;
    }
    $mId = !empty($block['id']) ? (string) $block['id'] : ('legacy_' . $todayStr . '_' . $bIdx);
    if (isset($seenDailyMissionIds[$mId])) {
        continue;
    }
    $seenDailyMissionIds[$mId] = true;

    $hasExplicitDur = empty($block['is_untimed'])
        && isset($block['duration'])
        && $block['duration'] !== ''
        && is_numeric($block['duration'])
        && (int) $block['duration'] > 0;
    $dur = $hasExplicitDur ? (int) $block['duration'] : 0;
    $todayPlannedMins += $dur;
    $status = $statusRaw !== '' ? $statusRaw : 'Not Started';
    $isDone = (in_array(strtolower($status), ['completed', 'done', 'complete'], true) || !empty($block['is_completed']));
    $subj = $block['subject'] ?? 'General';
    $ttLower = strtolower($block['task_type'] ?? '');

    if (!isset($subjectAggregator[$subj])) {
        $subjectAggregator[$subj] = ['planned_mins' => 0, 'completed_mins' => 0];
    }
    $subjectAggregator[$subj]['planned_mins'] += $dur;

    if ($isDone) {
        $completedCount++;
        $todayCompletedMins += $dur;
        $subjectAggregator[$subj]['completed_mins'] += $dur;

        if (strpos($ttLower, 'revision') !== false) $hasRevisionCompleted = true;
        if (strpos($ttLower, 'mock') !== false || strpos($ttLower, 'test') !== false || strpos($ttLower, 'pyq') !== false) $hasTestCompleted = true;
        if (!empty($block['notes'])) $hasNotesCompleted = true;
    }

    $todayMissions[] = [
        'id'           => $mId,
        'subject'      => $subj,
        'chapter'      => !empty($block['title']) ? $block['title'] : ($block['chapter'] ?? ($subj . ' Focus')),
        'task_type'    => $block['task_type'] ?? 'Theory',
        'duration'     => $dur,
        'has_duration' => $hasExplicitDur,
        'priority'     => $block['priority'] ?? 'Medium',
        'slot'         => $block['slot'] ?? 'Morning',
        'status'       => $status,
        'notes'        => $block['notes'] ?? '',
        'review_item_uid' => $block['review_item_uid'] ?? null,
        'autopsy_entry_uid' => $block['autopsy_entry_uid'] ?? null,
        'is_autopsy_task'   => !empty($block['is_autopsy_task']) || !empty($block['autopsy_entry_uid'])
    ];
}

$totalMissions = count($todayMissions);
$remainingMissions = max(0, $totalMissions - $completedCount);
$allMissionsCompleted = ($totalMissions > 0 && $completedCount === $totalMissions);

// Checkbox initial state
$chkMissionsVal = isset($todayChecklistState['missions']) ? (bool) $todayChecklistState['missions'] : $allMissionsCompleted;
$chkRevisionVal = isset($todayChecklistState['revision']) ? (bool) $todayChecklistState['revision'] : $hasRevisionCompleted;
$chkTestVal     = isset($todayChecklistState['test'])     ? (bool) $todayChecklistState['test']     : $hasTestCompleted;
$chkNotesVal    = isset($todayChecklistState['notes'])    ? (bool) $todayChecklistState['notes']    : $hasNotesCompleted;

// Study Hours Calculations
$todayPlannedHrs = round($todayPlannedMins / 60, 1);
$todayCompletedHrs = round($todayCompletedMins / 60, 1);
$todayRemainingHrs = round(max(0, $todayPlannedMins - $todayCompletedMins) / 60, 1);
$hoursCompletionPct = ($todayPlannedMins > 0) ? (int) round(($todayCompletedMins / $todayPlannedMins) * 100) : 0;
$missionsCompletionPct = ($totalMissions > 0) ? (int) round(($completedCount / $totalMissions) * 100) : 0;
cnm_enqueue_print_style('css/refocus-widgets.css', 'cnm-refocus-widgets');
?>

<div class="cnm-missions-wrapper" id="refocusMissionsWrapper"
     data-student-id="<?php echo esc_attr($studentId); ?>"
     data-today-date="<?php echo esc_attr($todayStr); ?>">

    <!-- 1. Page Header -->
    <div class="cnm-missions-header-bar cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
        <div class="cnm-u-flex cnm-u-items-center cnm-gap-3">
            <div class="cnm-missions-icon-badge">🎯</div>
            <div>
                <h2 class="cnm-missions-main-title">Daily Missions</h2>
                <p class="cnm-missions-sub-title">Today's Execution Center — Complete today's study plan. One mission at a time.</p>
            </div>
        </div>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" id="cnmDmBackToWeeklyPlannerLink" class="cnm-btn cnm-bg-gold-soft cnm-u-text-gold cnm-border-gold cnm-fs-sm cnm-u-font-bold cnm-pad-btn-sm cnm-radius-ctrl cnm-no-underline">
            &larr; Weekly Planner
        </a>
    </div>

    <!-- 2. Today's Mission Progress Card -->
    <div class="cnm-card cnm-glass-card cnm-pad-card cnm-u-mb-5">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2 cnm-u-flex-wrap cnm-u-gap-3">
            <div>
                <h3 class="cnm-fs-lg cnm-fw-black cnm-text-white cnm-mb-1">Today's Mission Progress</h3>
                <span id="progressCompletedText" class="cnm-fs-md cnm-text-secondary">
                    <?php if ($totalMissions === 0): ?>
                        Completed: <strong class="cnm-text-gold">0 / 0 Missions</strong> • <span class="cnm-text-muted cnm-u-font-bold">No missions planned</span>
                    <?php else: ?>
                        Completed: <strong class="cnm-text-gold"><?php echo (int) $completedCount; ?> / <?php echo (int) $totalMissions; ?> Missions</strong>
                        <?php if ($remainingMissions > 0): ?>
                            • <span class="cnm-text-gold cnm-u-font-bold"><?php echo (int) $remainingMissions; ?> Remaining</span>
                        <?php else: ?>
                            • <span class="cnm-u-color-emerald cnm-u-font-bold">All Missions Complete! 🎉</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </span>
            </div>
            <span id="progressPctText" class="cnm-fs-3xl cnm-fw-black cnm-text-gold"><?php echo (int) $missionsCompletionPct; ?>%</span>
        </div>
        <div class="cnm-h-bar cnm-bg-subtle cnm-radius-xs cnm-overflow-hidden">
            <div id="progressBarFill" style="width: <?php echo (int) $missionsCompletionPct; ?>%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%); transition: width 0.3s ease;"></div>
        </div>
    </div>

    <!-- Main Workspace Grid (Left 75% / Right 320px Sidebar with 20px Gap) -->
    <div class="cnm-missions-main-grid">

        <!-- LEFT COLUMN: MISSIONS QUEUE, CHECKLIST & TOMORROW'S MISSIONS -->
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5 cnm-min-w-0">
            
            <!-- 3. Today's Missions Main Section -->
            <div class="cnm-card cnm-glass-card cnm-p-5">
                <div class="cnm-card-header cnm-border-b cnm-pb-2 cnm-u-mb-4">
                    <h3 class="cnm-title-section cnm-fs-md">📋 TODAY'S MISSIONS QUEUE</h3>
                    <span class="cnm-label-small cnm-badge-gold" id="queueBadgeText"><?php echo (int) $completedCount; ?> / <?php echo (int) $totalMissions; ?> Finished</span>
                </div>

                <div id="missionsListContainer" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                    <?php if ($totalMissions === 0): ?>
                    <div class="cnm-pad-card-lg cnm-u-text-center cnm-text-muted cnm-bg-inset cnm-radius-md cnm-border-dashed">
                        <p class="cnm-u-m-0 cnm-fs-base cnm-fw-extrabold cnm-text-secondary">No Study Missions Scheduled for Today</p>
                        <p class="cnm-mt-2 cnm-mb-3 cnm-fs-sm">Add study blocks in the Weekly Power Planner to populate today's mission queue.</p>
                        <a href="<?php echo esc_url(site_url('/dashboard#refocus-planner')); ?>" class="cnm-btn-theme-gold cnm-u-ib cnm-pad-btn cnm-fs-sm cnm-no-underline cnm-radius-sm">
                            + Open Power Planner
                        </a>
                    </div>
                    <?php else: ?>
                        <?php foreach ($todayMissions as $idx => $m): 
                            $isDone = ($m['status'] === 'Completed');
                            $isInProg = ($m['status'] === 'In Progress');

                            $subjColor = '#3B82F6';
                            if ($m['subject'] === 'Chemistry') $subjColor = '#10B981';
                            if ($m['subject'] === 'Mathematics' || $m['subject'] === 'Biology') $subjColor = '#8B5CF6';

                            $prioColor = ($m['priority'] === 'High') ? '#EF4444' : (($m['priority'] === 'Medium') ? '#F59E0B' : '#06B6D4');
                        ?>
                        <div class="cnm-mission-card <?php echo $isDone ? 'completed' : ''; ?>" style="border-left: 4px solid <?php echo esc_attr($subjColor); ?>; background: rgba(255,255,255,0.02); border-radius: 10px; padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.06); border-right: 1px solid rgba(255,255,255,0.06); border-bottom: 1px solid rgba(255,255,255,0.06);" data-mission-id="<?php echo esc_attr($m['id']); ?>">
                            
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-4 cnm-u-flex-wrap">
                                <div class="cnm-u-flex cnm-u-items-start cnm-u-gap-3 cnm-flex-1 cnm-min-w-md">
                                    <div style="width: 32px; height: 32px; border-radius: 8px; background: <?php echo esc_attr($subjColor); ?>20; color: <?php echo esc_attr($subjColor); ?>; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 900; flex-shrink: 0; margin-top: 2px;">
                                        #<?php echo $idx + 1; ?>
                                    </div>
                                    <div>
                                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-mb-1 cnm-u-flex-wrap">
                                            <span class="cnm-badge-gold cnm-u-text-10 cnm-pad-badge"><?php echo esc_html($m['subject']); ?></span>
                                            <span style="font-size: 11px; font-weight: 700; color: <?php echo esc_attr($subjColor); ?>;"><?php echo esc_html($m['task_type']); ?></span>
                                            <span style="font-size: 9.5px; font-weight: 800; color: <?php echo esc_attr($prioColor); ?>; background: <?php echo esc_attr($prioColor); ?>15; padding: 2px 6px; border-radius: 4px;"><?php echo esc_html($m['priority']); ?> Priority</span>
                                            <?php if (!empty($m['review_item_uid'])): ?>
                                                <span class="cnm-badge-gold cnm-u-text-10 cnm-pad-badge cnm-bg-gold-soft cnm-text-gold-strong cnm-border-gold" title="Linked to Review Queue concept">🔁 Review</span>
                                            <?php endif; ?>
                                            <?php if (!empty($m['is_autopsy_task'])): ?>
                                                <span class="cnm-badge-purple cnm-u-text-10 cnm-pad-badge cnm-bg-purple-soft cnm-text-purple cnm-border-purple" title="Targeted corrective task linked to Mock Autopsy mistake">🔍 Autopsy Task</span>
                                            <?php endif; ?>
                                        </div>
                                        <h4 style="font-size: 15px; font-weight: 800; color: var(--text-primary); margin: 0 0 4px 0; <?php echo $isDone ? 'text-decoration: line-through; opacity: 0.6;' : ''; ?>">
                                            <?php echo esc_html($m['chapter']); ?>
                                        </h4>
                                        <div class="cnm-u-flex cnm-gap-3 cnm-fs-xs cnm-text-secondary cnm-u-flex-wrap">
                                            <span>⏱️ Duration: <strong><?php echo !empty($m['has_duration']) ? ((int) $m['duration'] . ' mins') : 'Duration not set'; ?></strong></span>
                                            <span>Status: <strong style="color: <?php echo $isDone ? '#10b981' : ($isInProg ? '#60a5fa' : '#f59e0b'); ?>;"><?php echo ($isDone && !empty($m['is_autopsy_task'])) ? 'Corrective task completed' : esc_html($m['status']); ?></strong></span>
                                        </div>
                                        <?php if (!empty($m['notes'])): ?>
                                        <div class="cnm-fs-xs cnm-text-muted cnm-italic cnm-u-mt-1 cnm-bg-inset cnm-pad-chip cnm-radius-xs cnm-border-l">
                                            📝 <?php echo esc_html($m['notes']); ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Single Clean Colored Button (No Arrow, Static Flat Hover) -->
                                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-shrink-0">
                                    <?php if (!empty($m['review_item_uid']) && $isDone): ?>
                                        <a href="<?php echo esc_url(home_url('/dashboard/refocus/weekly-planner/')); ?>?review_item_uid=<?php echo urlencode($m['review_item_uid']); ?>" class="cnm-btn cnm-bg-gold-soft cnm-text-gold cnm-border-gold cnm-fs-xs cnm-u-font-bold cnm-pad-btn-sm cnm-radius-ctrl cnm-no-underline cnm-u-flex cnm-u-items-center cnm-u-gap-1" title="Completing this task does not automatically count as recall. Record your recall outcome in Review Queue.">
                                            <span>⚡</span> Record Recall
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url(add_query_arg(['focus_task_id' => $m['id'], 'focus_source' => 'daily_missions', 'return_to' => 'weekly_planner'], site_url('/dashboard')) . '#focus-block'); ?>"
                                       class="cnm-btn cnm-mission-focus-handoff-link cnm-bg-subtle cnm-text-gold-strong cnm-border-gold cnm-fs-xs cnm-u-font-bold cnm-pad-btn-sm cnm-radius-ctrl cnm-no-underline cnm-u-iflex cnm-u-items-center cnm-u-gap-1"
                                       data-focus-handoff-id="<?php echo esc_attr($m['id']); ?>"
                                      >
                                        Focus Block &rarr;
                                    </a>
                                    <button type="button" class="cnm-btn cnm-mission-toggle-btn" data-mission-id="<?php echo esc_attr($m['id']); ?>" style="background: <?php echo $isDone ? 'rgba(16, 185, 129, 0.2)' : ( $isInProg ? 'rgba(59, 130, 246, 0.25)' : $subjColor ); ?>; color: <?php echo $isDone ? '#34D399' : '#ffffff'; ?>; border: 1px solid <?php echo $isDone ? 'rgba(16, 185, 129, 0.4)' : 'rgba(255,255,255,0.15)'; ?>; font-weight: 800; padding: 8px 20px; font-size: 12px; border-radius: 8px; cursor: pointer;">
                                        <?php echo $isDone ? 'COMPLETED' : ($isInProg ? 'IN PROGRESS' : 'START MISSION'); ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>



            <!-- 5. TOMORROW'S MISSIONS BOX (MOVED DIRECTLY BELOW DYNAMIC DAILY CHECKLIST) -->
            <div class="cnm-card cnm-glass-card cnm-p-5">
                <div class="cnm-card-header cnm-border-b cnm-pb-2 cnm-u-mb-3">
                    <h3 class="cnm-title-section cnm-fs-md">⏩ TOMORROW'S UPCOMING MISSIONS</h3>
                    <span class="cnm-label-small cnm-u-text-info">Next Schedule</span>
                </div>

                <div id="tomorrowMissionsWrap" class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-3">
                    <?php if (empty($tomorrowBlocks)): ?>
                    <div class="cnm-col-span-full cnm-fs-sm cnm-text-muted cnm-p-3 cnm-u-text-center cnm-bg-inset cnm-radius-ctrl">
                        No study plan has been created for tomorrow yet.
                    </div>
                    <?php else: ?>
                        <?php foreach (array_slice($tomorrowBlocks, 0, 4) as $tb): 
                            $tSubj = $tb['subject'] ?? 'General';
                            $tChap = $tb['chapter'] ?? $tSubj;
                            $tDur = (int) ($tb['duration'] ?? 60);
                            $tSlot = $tb['slot'] ?? 'Morning';

                            $tColor = '#3B82F6';
                            if ($tSubj === 'Chemistry') $tColor = '#10B981';
                            if ($tSubj === 'Mathematics' || $tSubj === 'Biology') $tColor = '#8B5CF6';
                        ?>
                        <div style="background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 12px 14px; border-left: 4px solid <?php echo esc_attr($tColor); ?>;">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-fs-xs cnm-mb-1">
                                <strong style="color: <?php echo esc_attr($tColor); ?>;"><?php echo esc_html($tSubj); ?></strong>
                                <span class="cnm-text-muted"><?php echo esc_html($tSlot); ?></span>
                            </div>
                            <div class="cnm-fs-md cnm-fw-extrabold cnm-text-white cnm-leading-tight">
                                <?php echo esc_html($tChap); ?>
                            </div>
                            <div class="cnm-fs-xs cnm-text-secondary cnm-u-mt-1">
                                ⏱️ <?php echo (int) $tDur; ?> mins
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR: TODAY'S STUDY HOURS, SUBJECT WISE PLAN, DAILY MOTIVATION -->
        <div class="cnm-missions-sidebar cnm-u-flex cnm-u-flex-col cnm-u-gap-5">
            
            <!-- 1. TODAY'S STUDY HOURS (100% DYNAMIC) -->
            <div class="cnm-card cnm-glass-card cnm-p-5">
                <div class="cnm-card-header cnm-border-b cnm-pb-2 cnm-mb-3">
                    <h3 class="cnm-title-section cnm-fs-md">⏱️ TODAY'S STUDY HOURS</h3>
                    <span class="cnm-label-small cnm-badge-purple">Calculated</span>
                </div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-mb-3">
                    <div class="cnm-relative cnm-w-avatar-lg cnm-h-avatar-lg cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                        <svg width="84" height="84" viewBox="0 0 84 84">
                            <circle stroke="rgba(255,255,255,0.06)" stroke-width="6" fill="none" r="34" cx="42" cy="42"/>
                            <circle id="hrsGaugeCircle" stroke="var(--primary-gold)" stroke-width="6" fill="none" r="34" cx="42" cy="42" 
                                    stroke-dasharray="213" 
                                    stroke-dashoffset="<?php echo 213 - (213 * $hoursCompletionPct / 100); ?>" 
                                    stroke-linecap="round" class="cnm-u-rot-neg90 cnm-origin-center cnm-transition" />
                        </svg>
                        <div class="cnm-absolute cnm-u-text-center">
                            <span id="hrsGaugePctText" class="cnm-fs-lg cnm-fw-black cnm-text-gold cnm-u-block cnm-leading-none"><?php echo (int) $hoursCompletionPct; ?>%</span>
                            <span class="cnm-fs-2xs cnm-text-muted cnm-uppercase">Executed</span>
                        </div>
                    </div>
                </div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3 cnm-fs-sm">
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-text-secondary">Planned Hours:</span>
                        <strong id="hrsPlannedText" class="cnm-text-white"><?php echo (float) $todayPlannedHrs; ?>h</strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-text-secondary">Completed Hours:</span>
                        <strong id="hrsCompletedText" class="cnm-u-color-emerald"><?php echo (float) $todayCompletedHrs; ?>h</strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-text-secondary">Remaining Hours:</span>
                        <strong id="hrsRemainingText" class="cnm-text-gold"><?php echo (float) $todayRemainingHrs; ?>h</strong>
                    </div>
                </div>
            </div>

            <!-- 2. SUBJECT WISE PLAN (100% DYNAMIC PER-SUBJECT BREAKDOWN) -->
            <div class="cnm-card cnm-glass-card cnm-p-5">
                <div class="cnm-card-header cnm-border-b cnm-pb-2 cnm-u-mb-3">
                    <h3 class="cnm-title-section cnm-fs-md">📚 SUBJECT WISE PLAN</h3>
                    <span class="cnm-label-small cnm-text-blue">Today</span>
                </div>

                <div id="subjectBreakdownWrap" class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                    <?php if (empty($subjectAggregator)): ?>
                    <div class="cnm-fs-sm cnm-text-muted cnm-u-text-center cnm-p-2">
                        No subjects planned for today.
                    </div>
                    <?php else: ?>
                        <?php foreach ($subjectAggregator as $subjName => $sData): 
                            $sPlannedHrs = round($sData['planned_mins'] / 60, 1);
                            $sCompHrs = round($sData['completed_mins'] / 60, 1);
                            $sPct = ($sData['planned_mins'] > 0) ? min(100, (int) round(($sData['completed_mins'] / $sData['planned_mins']) * 100)) : 0;

                            $colorHex = '#3B82F6';
                            if ($subjName === 'Chemistry') $colorHex = '#10B981';
                            if ($subjName === 'Mathematics' || $subjName === 'Biology') $colorHex = '#8B5CF6';
                        ?>
                        <div>
                            <div class="cnm-u-flex cnm-u-justify-between cnm-fs-xs cnm-u-mb-1">
                                <span class="cnm-u-font-bold cnm-text-white"><?php echo esc_html($subjName); ?></span>
                                <span class="cnm-text-secondary"><?php echo (float) $sCompHrs; ?>h / <strong><?php echo (float) $sPlannedHrs; ?>h</strong> (<strong style="color: <?php echo esc_attr($colorHex); ?>;"><?php echo (int) $sPct; ?>%</strong>)</span>
                            </div>
                            <div class="cnm-h-bar-sm cnm-bg-subtle cnm-radius-xs cnm-overflow-hidden">
                                <div style="width: <?php echo (int) $sPct; ?>%; height: 100%; background: <?php echo esc_attr($colorHex); ?>; transition: width 0.3s ease;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 3. DAILY MOTIVATION GLASS CARD (MOVED DIRECTLY BELOW SUBJECT WISE PLAN - REMOVED AUTHOR LINE) -->
            <div class="cnm-card cnm-glass-card cnm-p-4 cnm-border-l-gold">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                    <h3 class="cnm-title-section cnm-text-gold cnm-u-m-0 cnm-fs-sm">💡 DAILY MOTIVATION</h3>
                    <span class="cnm-label-small cnm-badge-gold cnm-uppercase cnm-fs-2xs">
                        <?php echo esc_html($currentMotivation['category'] ?? 'Execution'); ?>
                    </span>
                </div>
                <div class="cnm-fs-sm cnm-text-primary cnm-leading-normal cnm-italic cnm-u-mt-1">
                    “<?php echo esc_html($currentMotivation['quote']); ?>”
                </div>
            </div>
        </div>
    </div>

    <!-- 6. NEXT STEP FOOTER (STUDENT OS GUIDED FLOW) -->
    <div class="cnm-missions-next-step-footer cnm-u-mt-5 cnm-u-flex cnm-u-items-center cnm-u-gap-4 cnm-u-flex-wrap cnm-bg-subtle cnm-border cnm-radius-md cnm-pad-card">
        <span class="cnm-fs-md cnm-text-muted cnm-flex-1">After tracking today's progress, view your achievement timeline:</span>
        <a href="#" class="cnm-nav-link cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-fs-base cnm-u-font-bold cnm-text-gold cnm-no-underline cnm-pad-btn cnm-border-warning cnm-radius-ctrl" data-target="refocus-win-vault">
            <span>→</span> Open Win Vault
        </a>
    </div>

</div>


<script type="application/json" id="cnmDmWidgetBootData"><?php echo wp_json_encode([
    'allPlannerMap'    => $allPlannerMap ?? [],
    'revision'         => (int) ($plannerData['revision'] ?? 0),
    'restNonce'        => wp_create_nonce('wp_rest'),
    'weeklyPlannerUrl' => home_url('/dashboard/refocus/weekly-planner/'),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/refocus-widgets.js', 'cnm-refocus-widgets', [], true); ?>
