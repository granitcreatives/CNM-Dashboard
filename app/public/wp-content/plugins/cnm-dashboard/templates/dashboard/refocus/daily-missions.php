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
$todayStr = date('Y-m-d');
$tomorrowStr = date('Y-m-d', strtotime('+1 day'));

// 1. Fetch Universal Power Planner State from Repository (Single Source of Truth)
$repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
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

foreach ($todayBlocks as $block) {
    $dur = (int) ($block['duration'] ?? 60);
    $todayPlannedMins += $dur;
    $status = $block['status'] ?? 'Not Started';
    $isDone = ($status === 'Completed');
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
        'id'          => $block['id'],
        'subject'     => $subj,
        'chapter'     => $block['chapter'] ?? ($subj . ' Focus'),
        'task_type'   => $block['task_type'] ?? 'Theory',
        'duration'    => $dur,
        'priority'    => $block['priority'] ?? 'Medium',
        'slot'        => $block['slot'] ?? 'Morning',
        'status'      => $status,
        'notes'       => $block['notes'] ?? ''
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
?>

<div class="cnm-missions-wrapper" id="refocusMissionsWrapper"
     data-student-id="<?php echo esc_attr($studentId); ?>"
     data-today-date="<?php echo esc_attr($todayStr); ?>">

    <!-- 1. Page Header -->
    <div class="cnm-missions-header-bar">
        <div style="display: flex; align-items: center; gap: 14px;">
            <div class="cnm-missions-icon-badge">🎯</div>
            <div>
                <h2 class="cnm-missions-main-title">Daily Missions</h2>
                <p class="cnm-missions-sub-title">Today's Execution Center — Complete today's study plan. One mission at a time.</p>
            </div>
        </div>
    </div>

    <!-- 2. Today's Mission Progress Card -->
    <div class="cnm-card cnm-glass-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; flex-wrap: wrap; gap: 12px;">
            <div>
                <h3 style="font-size: 16px; font-weight: 900; color: #ffffff; margin: 0 0 2px 0;">Today's Mission Progress</h3>
                <span style="font-size: 13px; color: var(--text-secondary);" id="progressCompletedText">
                    Completed: <strong style="color: var(--primary-gold);"><?php echo $completedCount; ?> / <?php echo max(1, $totalMissions); ?> Missions</strong>
                    <?php if ($remainingMissions > 0): ?>
                        • <span style="color: #f59e0b; font-weight: 700;"><?php echo $remainingMissions; ?> Remaining</span>
                    <?php else: ?>
                        • <span style="color: #10b981; font-weight: 700;">All Missions Complete! 🎉</span>
                    <?php endif; ?>
                </span>
            </div>
            <span style="font-size: 26px; font-weight: 900; color: var(--primary-gold);" id="progressPctText"><?php echo $missionsCompletionPct; ?>%</span>
        </div>
        <div style="height: 8px; background: rgba(255,255,255,0.06); border-radius: 4px; overflow: hidden;">
            <div id="progressBarFill" style="width: <?php echo $missionsCompletionPct; ?>%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%); transition: width 0.3s ease;"></div>
        </div>
    </div>

    <!-- Main Workspace Grid (Left 75% / Right 320px Sidebar with 20px Gap) -->
    <div class="cnm-missions-main-grid">

        <!-- LEFT COLUMN: MISSIONS QUEUE, CHECKLIST & TOMORROW'S MISSIONS -->
        <div style="display: flex; flex-direction: column; gap: 20px; min-width: 0;">
            
            <!-- 3. Today's Missions Main Section -->
            <div class="cnm-card cnm-glass-card" style="padding: 22px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-bottom: 16px;">
                    <h3 class="cnm-title-section" style="font-size: 13.5px;">📋 TODAY'S MISSIONS QUEUE</h3>
                    <span class="cnm-label-small cnm-badge-gold" id="queueBadgeText"><?php echo $completedCount; ?> / <?php echo $totalMissions; ?> Finished</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 12px;" id="missionsListContainer">
                    <?php if ($totalMissions === 0): ?>
                    <div style="padding: 40px 20px; text-align: center; color: var(--text-muted); background: rgba(0,0,0,0.2); border-radius: 12px; border: 1px dashed rgba(255,255,255,0.1);">
                        <p style="margin: 0; font-size: 14px; font-weight: 800; color: var(--text-secondary);">No Study Missions Scheduled for Today</p>
                        <p style="margin: 6px 0 14px 0; font-size: 12px;">Add study blocks in the Weekly Power Planner to populate today's mission queue.</p>
                        <a href="<?php echo esc_url(site_url('/dashboard#refocus-planner')); ?>" class="cnm-btn-theme-gold" style="display: inline-block; padding: 8px 18px; font-size: 12px; text-decoration: none; border-radius: 6px;">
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
                        <div class="cnm-mission-card <?php echo $isDone ? 'completed' : ''; ?>" style="border-left: 4px solid <?php echo $subjColor; ?>; background: rgba(255,255,255,0.02); border-radius: 10px; padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.06); border-right: 1px solid rgba(255,255,255,0.06); border-bottom: 1px solid rgba(255,255,255,0.06);" data-mission-id="<?php echo esc_attr($m['id']); ?>">
                            
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: flex-start; gap: 12px; flex: 1; min-width: 220px;">
                                    <div style="width: 32px; height: 32px; border-radius: 8px; background: <?php echo $subjColor; ?>20; color: <?php echo $subjColor; ?>; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 900; flex-shrink: 0; margin-top: 2px;">
                                        #<?php echo $idx + 1; ?>
                                    </div>
                                    <div>
                                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;">
                                            <span class="cnm-badge-gold" style="font-size: 10px; padding: 2px 7px;"><?php echo esc_html($m['subject']); ?></span>
                                            <span style="font-size: 11px; font-weight: 700; color: <?php echo $subjColor; ?>;"><?php echo esc_html($m['task_type']); ?></span>
                                            <span style="font-size: 9.5px; font-weight: 800; color: <?php echo $prioColor; ?>; background: <?php echo $prioColor; ?>15; padding: 2px 6px; border-radius: 4px;"><?php echo esc_html($m['priority']); ?> Priority</span>
                                        </div>
                                        <h4 style="font-size: 15px; font-weight: 800; color: var(--text-primary); margin: 0 0 4px 0; <?php echo $isDone ? 'text-decoration: line-through; opacity: 0.6;' : ''; ?>">
                                            <?php echo esc_html($m['chapter']); ?>
                                        </h4>
                                        <div style="display: flex; gap: 14px; font-size: 11.5px; color: var(--text-secondary); flex-wrap: wrap;">
                                            <span>⏱️ Duration: <strong><?php echo $m['duration']; ?> mins</strong></span>
                                            <span>Status: <strong style="color: <?php echo $isDone ? '#10b981' : ($isInProg ? '#60a5fa' : '#f59e0b'); ?>;"><?php echo esc_html($m['status']); ?></strong></span>
                                        </div>
                                        <?php if (!empty($m['notes'])): ?>
                                        <div style="font-size: 11px; color: var(--text-muted); font-style: italic; margin-top: 4px; background: rgba(0,0,0,0.25); padding: 4px 8px; border-radius: 4px; border-left: 2px solid var(--border-color);">
                                            📝 <?php echo esc_html($m['notes']); ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Single Clean Colored Button (No Arrow, Static Flat Hover) -->
                                <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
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
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-bottom: 12px;">
                    <h3 class="cnm-title-section" style="font-size: 13.5px;">⏩ TOMORROW'S UPCOMING MISSIONS</h3>
                    <span class="cnm-label-small" style="color: #06B6D4;">Next Schedule</span>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px;" id="tomorrowMissionsWrap">
                    <?php if (empty($tomorrowBlocks)): ?>
                    <div style="grid-column: 1 / -1; font-size: 12.5px; color: var(--text-muted); padding: 14px; text-align: center; background: rgba(0,0,0,0.2); border-radius: 8px;">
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
                        <div style="background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 12px 14px; border-left: 4px solid <?php echo $tColor; ?>;">
                            <div style="display: flex; justify-content: space-between; font-size: 11px; margin-bottom: 3px;">
                                <strong style="color: <?php echo $tColor; ?>;"><?php echo esc_html($tSubj); ?></strong>
                                <span style="color: var(--text-muted);"><?php echo esc_html($tSlot); ?></span>
                            </div>
                            <div style="font-size: 13px; font-weight: 800; color: #ffffff; line-height: 1.2;">
                                <?php echo esc_html($tChap); ?>
                            </div>
                            <div style="font-size: 11px; color: var(--text-secondary); margin-top: 4px;">
                                ⏱️ <?php echo $tDur; ?> mins
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR: TODAY'S STUDY HOURS, SUBJECT WISE PLAN, DAILY MOTIVATION -->
        <div class="cnm-missions-sidebar" style="display: flex; flex-direction: column; gap: 20px;">
            
            <!-- 1. TODAY'S STUDY HOURS (100% DYNAMIC) -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-bottom: 14px;">
                    <h3 class="cnm-title-section" style="font-size: 13px;">⏱️ TODAY'S STUDY HOURS</h3>
                    <span class="cnm-label-small cnm-badge-purple">Calculated</span>
                </div>

                <div style="display: flex; flex-direction: column; align-items: center; margin-bottom: 14px;">
                    <div style="position: relative; width: 84px; height: 84px; display: flex; align-items: center; justify-content: center;">
                        <svg width="84" height="84" viewBox="0 0 84 84">
                            <circle stroke="rgba(255,255,255,0.06)" stroke-width="6" fill="none" r="34" cx="42" cy="42"/>
                            <circle id="hrsGaugeCircle" stroke="var(--primary-gold)" stroke-width="6" fill="none" r="34" cx="42" cy="42" 
                                    stroke-dasharray="213" 
                                    stroke-dashoffset="<?php echo 213 - (213 * $hoursCompletionPct / 100); ?>" 
                                    stroke-linecap="round" 
                                    style="transform: rotate(-90deg); transform-origin: center; transition: stroke-dashoffset 0.4s ease;"/>
                        </svg>
                        <div style="position: absolute; text-align: center;">
                            <span style="font-size: 16px; font-weight: 900; color: var(--primary-gold); display: block; line-height: 1;" id="hrsGaugePctText"><?php echo $hoursCompletionPct; ?>%</span>
                            <span style="font-size: 8.5px; color: var(--text-muted); text-transform: uppercase;">Executed</span>
                        </div>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 8px; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; padding: 12px; font-size: 12px;">
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Planned Hours:</span>
                        <strong style="color: #ffffff;" id="hrsPlannedText"><?php echo $todayPlannedHrs; ?>h</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Completed Hours:</span>
                        <strong style="color: #10b981;" id="hrsCompletedText"><?php echo $todayCompletedHrs; ?>h</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Remaining Hours:</span>
                        <strong style="color: #f59e0b;" id="hrsRemainingText"><?php echo $todayRemainingHrs; ?>h</strong>
                    </div>
                </div>
            </div>

            <!-- 2. SUBJECT WISE PLAN (100% DYNAMIC PER-SUBJECT BREAKDOWN) -->
            <div class="cnm-card cnm-glass-card" style="padding: 20px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 8px; margin-bottom: 12px;">
                    <h3 class="cnm-title-section" style="font-size: 13px;">📚 SUBJECT WISE PLAN</h3>
                    <span class="cnm-label-small" style="color: #60A5FA;">Today</span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 10px;" id="subjectBreakdownWrap">
                    <?php if (empty($subjectAggregator)): ?>
                    <div style="font-size: 12px; color: var(--text-muted); text-align: center; padding: 10px;">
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
                            <div style="display: flex; justify-content: space-between; font-size: 11.5px; margin-bottom: 4px;">
                                <span style="font-weight: 700; color: #ffffff;"><?php echo esc_html($subjName); ?></span>
                                <span style="color: var(--text-secondary);"><?php echo $sCompHrs; ?>h / <strong><?php echo $sPlannedHrs; ?>h</strong> (<strong style="color: <?php echo $colorHex; ?>;"><?php echo $sPct; ?>%</strong>)</span>
                            </div>
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: <?php echo $sPct; ?>%; height: 100%; background: <?php echo $colorHex; ?>; transition: width 0.3s ease;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 3. DAILY MOTIVATION GLASS CARD (MOVED DIRECTLY BELOW SUBJECT WISE PLAN - REMOVED AUTHOR LINE) -->
            <div class="cnm-card cnm-glass-card" style="padding: 18px; border-left: 4px solid var(--primary-gold);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                    <h3 class="cnm-title-section" style="color: var(--primary-gold); margin: 0; font-size: 12.5px;">💡 DAILY MOTIVATION</h3>
                    <span class="cnm-label-small cnm-badge-gold" style="text-transform: uppercase; font-size: 9px;">
                        <?php echo esc_html($currentMotivation['category'] ?? 'Execution'); ?>
                    </span>
                </div>
                <div style="font-size: 12.5px; color: var(--text-primary); line-height: 1.5; font-style: italic; margin-top: 4px;">
                    “<?php echo esc_html($currentMotivation['quote']); ?>”
                </div>
            </div>
        </div>
    </div>

    <!-- 6. NEXT STEP FOOTER (STUDENT OS GUIDED FLOW) -->
    <div class="cnm-missions-next-step-footer" style="margin-top: 20px; display: flex; align-items: center; gap: 16px; flex-wrap: wrap; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 12px; padding: 16px 22px;">
        <span style="font-size: 13px; color: var(--text-muted); flex: 1;">After tracking today's progress, view your achievement timeline:</span>
        <a href="#" class="cnm-nav-link" data-target="refocus-win-vault" style="display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 700; color: var(--primary-gold); text-decoration: none; padding: 8px 16px; border: 1px solid rgba(245,158,11,0.35); border-radius: 8px;">
            <span>→</span> Open Win Vault
        </a>
    </div>

</div>

<style>
.cnm-missions-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.cnm-missions-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 14px;
    padding: 18px 24px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
    margin-bottom: 20px;
}

.cnm-missions-icon-badge {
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

.cnm-missions-main-title {
    font-size: 20px;
    font-weight: 900;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-missions-sub-title {
    font-size: 12.5px;
    color: var(--text-secondary);
    margin: 2px 0 0 0;
}

.cnm-missions-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 320px;
    gap: 20px;
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

@media (max-width: 1100px) {
    .cnm-missions-main-grid {
        grid-template-columns: 1fr;
    }
}

/* Static Flat Card Styling — No Lift Hover */
.cnm-mission-card {
    transition: background 0.2s ease, border-color 0.2s ease;
}

.cnm-mission-card:hover {
    transform: none !important;
    box-shadow: none !important;
}

.cnm-btn.cnm-mission-toggle-btn:hover {
    transform: none !important;
    opacity: 0.95;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const wrapper = document.getElementById('refocusMissionsWrapper');
    if (!wrapper) return;

    const studentId = wrapper.getAttribute('data-student-id');
    const todayDateStr = wrapper.getAttribute('data-today-date');

    const toolManager = typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('power_planner', 'default') : null;
    let allPlannerMap = <?php echo json_encode($allPlannerMap); ?>;
    if (!allPlannerMap || Array.isArray(allPlannerMap)) {
        allPlannerMap = {};
    }

    // Restore locally cached checklist ticks if present
    try {
        const localChecklist = JSON.parse(localStorage.getItem('cnm_daily_checklist_' + todayDateStr) || '{}');
        if (localChecklist && Object.keys(localChecklist).length > 0) {
            if (!allPlannerMap[todayDateStr]) allPlannerMap[todayDateStr] = { blocks: [] };
            if (!allPlannerMap[todayDateStr].checklist) allPlannerMap[todayDateStr].checklist = {};
            Object.assign(allPlannerMap[todayDateStr].checklist, localChecklist);
        }
    } catch(e) {}

    function savePlannerState() {
        if (Array.isArray(allPlannerMap)) allPlannerMap = {};

        // Persist checklist ticks synchronously in localStorage
        if (allPlannerMap[todayDateStr] && allPlannerMap[todayDateStr].checklist) {
            try {
                localStorage.setItem('cnm_daily_checklist_' + todayDateStr, JSON.stringify(allPlannerMap[todayDateStr].checklist));
            } catch(e) {}
        }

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
        }).catch(err => console.log('[Daily Missions Sync Error]', err));

        window.dispatchEvent(new CustomEvent('cnm:planner-updated', { detail: payloadData }));
    }

    // Dynamic In-Place UI Re-rendering (Zero Page Refresh)
    function renderDailyMissionsUI() {
        const dateObj = allPlannerMap[todayDateStr] || { blocks: [] };
        const blocks = dateObj.blocks || [];
        const checklistState = dateObj.checklist || {};

        let completedCount = 0;
        let todayPlannedMins = 0;
        let todayCompletedMins = 0;
        let hasRevision = false;
        let hasTest = false;
        let hasNotes = false;

        const subjectAggregator = {};

        blocks.forEach(b => {
            const dur = parseInt(b.duration || 60, 10);
            todayPlannedMins += dur;
            const isDone = (b.status === 'Completed');
            const ttLower = (b.task_type || '').toLowerCase();
            const subj = b.subject || 'General';

            if (!subjectAggregator[subj]) {
                subjectAggregator[subj] = { planned_mins: 0, completed_mins: 0 };
            }
            subjectAggregator[subj].planned_mins += dur;

            if (isDone) {
                completedCount++;
                todayCompletedMins += dur;
                subjectAggregator[subj].completed_mins += dur;

                if (ttLower.includes('revision')) hasRevision = true;
                if (ttLower.includes('mock') || ttLower.includes('test') || ttLower.includes('pyq')) hasTest = true;
                if (b.notes && b.notes.trim()) hasNotes = true;
            }
        });

        const totalMissions = blocks.length;
        const remainingMissions = Math.max(0, totalMissions - completedCount);
        const missionsPct = (totalMissions > 0) ? Math.round((completedCount / totalMissions) * 100) : 0;
        const hoursPct = (todayPlannedMins > 0) ? Math.round((todayCompletedMins / todayPlannedMins) * 100) : 0;

        // Update Progress Card UI
        const compTextEl = document.getElementById('progressCompletedText');
        const compPctEl = document.getElementById('progressPctText');
        const compBarEl = document.getElementById('progressBarFill');
        const queueBadge = document.getElementById('queueBadgeText');

        if (compTextEl) compTextEl.innerHTML = `Completed: <strong style="color: var(--primary-gold);">${completedCount} / ${Math.max(1, totalMissions)} Missions</strong> ${remainingMissions > 0 ? `• <span style="color: #f59e0b; font-weight: 700;">${remainingMissions} Remaining</span>` : '• <span style="color: #10b981; font-weight: 700;">All Complete! 🎉</span>'}`;
        if (compPctEl) compPctEl.textContent = missionsPct + '%';
        if (compBarEl) compBarEl.style.width = missionsPct + '%';
        if (queueBadge) queueBadge.textContent = `${completedCount} / ${totalMissions} Finished`;

        // Update Missions Queue Container
        const queueContainer = document.getElementById('missionsListContainer');
        if (queueContainer) {
            if (totalMissions === 0) {
                queueContainer.innerHTML = `
                    <div style="padding: 40px 20px; text-align: center; color: var(--text-muted); background: rgba(0,0,0,0.2); border-radius: 12px; border: 1px dashed rgba(255,255,255,0.1);">
                        <p style="margin: 0; font-size: 14px; font-weight: 800; color: var(--text-secondary);">No Study Missions Scheduled for Today</p>
                        <p style="margin: 6px 0 14px 0; font-size: 12px;">Add study blocks in the Weekly Power Planner to populate today's mission queue.</p>
                        <a href="/dashboard#refocus-planner" class="cnm-btn-theme-gold" style="display: inline-block; padding: 8px 18px; font-size: 12px; text-decoration: none; border-radius: 6px;">+ Open Power Planner</a>
                    </div>
                `;
            } else {
                let html = '';
                blocks.forEach((m, idx) => {
                    const isDone = (m.status === 'Completed');
                    const isInProg = (m.status === 'In Progress');
                    let subjColor = '#3B82F6';
                    if (m.subject === 'Chemistry') subjColor = '#10B981';
                    if (m.subject === 'Mathematics' || m.subject === 'Biology') subjColor = '#8B5CF6';

                    const prioColor = (m.priority === 'High') ? '#EF4444' : ((m.priority === 'Medium') ? '#F59E0B' : '#06B6D4');

                    html += `
                        <div class="cnm-mission-card ${isDone ? 'completed' : ''}" style="border-left: 4px solid ${subjColor}; background: rgba(255,255,255,0.02); border-radius: 10px; padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.06); border-right: 1px solid rgba(255,255,255,0.06); border-bottom: 1px solid rgba(255,255,255,0.06);" data-mission-id="${m.id}">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: flex-start; gap: 12px; flex: 1; min-width: 220px;">
                                    <div style="width: 32px; height: 32px; border-radius: 8px; background: ${subjColor}20; color: ${subjColor}; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 900; flex-shrink: 0; margin-top: 2px;">
                                        #${idx + 1}
                                    </div>
                                    <div>
                                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;">
                                            <span class="cnm-badge-gold" style="font-size: 10px; padding: 2px 7px;">${m.subject}</span>
                                            <span style="font-size: 11px; font-weight: 700; color: ${subjColor};">${m.task_type || 'Theory'}</span>
                                            <span style="font-size: 9.5px; font-weight: 800; color: ${prioColor}; background: ${prioColor}15; padding: 2px 6px; border-radius: 4px;">${m.priority || 'Medium'} Priority</span>
                                        </div>
                                        <h4 style="font-size: 15px; font-weight: 800; color: var(--text-primary); margin: 0 0 4px 0; ${isDone ? 'text-decoration: line-through; opacity: 0.6;' : ''}">
                                            ${m.chapter || m.subject}
                                        </h4>
                                        <div style="display: flex; gap: 14px; font-size: 11.5px; color: var(--text-secondary); flex-wrap: wrap;">
                                            <span>⏱️ Duration: <strong>${m.duration || 60} mins</strong></span>
                                            <span>Status: <strong style="color: ${isDone ? '#10b981' : (isInProg ? '#60a5fa' : '#f59e0b')};">${m.status || 'Not Started'}</strong></span>
                                        </div>
                                        ${m.notes ? `<div style="font-size: 11px; color: var(--text-muted); font-style: italic; margin-top: 4px; background: rgba(0,0,0,0.25); padding: 4px 8px; border-radius: 4px; border-left: 2px solid var(--border-color);">📝 ${m.notes}</div>` : ''}
                                    </div>
                                </div>

                                <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                                    <button type="button" class="cnm-btn cnm-mission-toggle-btn" data-mission-id="${m.id}" style="background: ${isDone ? 'rgba(16, 185, 129, 0.2)' : (isInProg ? 'rgba(59, 130, 246, 0.25)' : subjColor)}; color: ${isDone ? '#34D399' : '#ffffff'}; border: 1px solid ${isDone ? 'rgba(16, 185, 129, 0.4)' : 'rgba(255,255,255,0.15)'}; font-weight: 800; padding: 8px 20px; font-size: 12px; border-radius: 8px; cursor: pointer;">
                                        ${isDone ? 'COMPLETED' : (isInProg ? 'IN PROGRESS' : 'START MISSION')}
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                });
                queueContainer.innerHTML = html;

                // Re-bind click listeners for dynamically rendered buttons!
                queueContainer.querySelectorAll('.cnm-mission-toggle-btn').forEach(btn => {
                    btn.addEventListener('click', (e) => {
                        e.preventDefault();
                        const missionId = btn.getAttribute('data-mission-id');
                        const mIdx = blocks.findIndex(b => b.id === missionId);
                        if (mIdx !== -1) {
                            const currentStatus = blocks[mIdx].status || 'Not Started';
                            if (currentStatus === 'Not Started') blocks[mIdx].status = 'In Progress';
                            else if (currentStatus === 'In Progress') blocks[mIdx].status = 'Completed';
                            else blocks[mIdx].status = 'Not Started';

                            renderDailyMissionsUI();
                            savePlannerState();
                        }
                    });
                });
            }
        }

        // Update Interactive Checkboxes
        const chkMissions = document.getElementById('chkMissions');
        const chkRevision = document.getElementById('chkRevision');
        const chkTest = document.getElementById('chkTest');
        const chkNotes = document.getElementById('chkNotes');

        if (chkMissions) chkMissions.checked = (checklistState.missions !== undefined) ? checklistState.missions : (totalMissions > 0 && completedCount === totalMissions);
        if (chkRevision) chkRevision.checked = (checklistState.revision !== undefined) ? checklistState.revision : hasRevision;
        if (chkTest) chkTest.checked = (checklistState.test !== undefined) ? checklistState.test : hasTest;
        if (chkNotes) chkNotes.checked = (checklistState.notes !== undefined) ? checklistState.notes : hasNotes;

        // Update Hours Gauge UI
        const hrsCircle = document.getElementById('hrsGaugeCircle');
        const hrsPctText = document.getElementById('hrsGaugePctText');
        const hrsPlanned = document.getElementById('hrsPlannedText');
        const hrsComp = document.getElementById('hrsCompletedText');
        const hrsRem = document.getElementById('hrsRemainingText');

        if (hrsCircle) hrsCircle.setAttribute('stroke-dashoffset', 213 - (213 * hoursPct / 100));
        if (hrsPctText) hrsPctText.textContent = hoursPct + '%';
        if (hrsPlanned) hrsPlanned.textContent = (todayPlannedMins / 60).toFixed(1) + 'h';
        if (hrsComp) hrsComp.textContent = (todayCompletedMins / 60).toFixed(1) + 'h';
        if (hrsRem) hrsRem.textContent = (Math.max(0, todayPlannedMins - todayCompletedMins) / 60).toFixed(1) + 'h';

        // Update Subject Wise Breakdown UI
        const subjWrap = document.getElementById('subjectBreakdownWrap');
        if (subjWrap) {
            let subjHtml = '';
            const subjs = Object.keys(subjectAggregator);
            if (subjs.length === 0) {
                subjHtml = '<div style="font-size: 12px; color: var(--text-muted); text-align: center; padding: 10px;">No subjects planned for today.</div>';
            } else {
                subjs.forEach(sName => {
                    const sData = subjectAggregator[sName];
                    const sPlannedHrs = (sData.planned_mins / 60).toFixed(1);
                    const sCompHrs = (sData.completed_mins / 60).toFixed(1);
                    const sPct = (sData.planned_mins > 0) ? Math.min(100, Math.round((sData.completed_mins / sData.planned_mins) * 100)) : 0;
                    let colorHex = '#3B82F6';
                    if (sName === 'Chemistry') colorHex = '#10B981';
                    if (sName === 'Mathematics' || sName === 'Biology') colorHex = '#8B5CF6';

                    subjHtml += `
                        <div>
                            <div style="display: flex; justify-content: space-between; font-size: 11.5px; margin-bottom: 4px;">
                                <span style="font-weight: 700; color: #ffffff;">${sName}</span>
                                <span style="color: var(--text-secondary);">${sCompHrs}h / <strong>${sPlannedHrs}h</strong> (<strong style="color: ${colorHex};">${sPct}%</strong>)</span>
                            </div>
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: ${sPct}%; height: 100%; background: ${colorHex}; transition: width 0.3s ease;"></div>
                            </div>
                        </div>
                    `;
                });
            }
            subjWrap.innerHTML = subjHtml;
        }
    }

    // Bind Interactive Checkboxes Save Handlers
    wrapper.querySelectorAll('.cnm-chk-input').forEach(chk => {
        chk.addEventListener('change', () => {
            const key = chk.getAttribute('data-key');
            if (!allPlannerMap[todayDateStr]) allPlannerMap[todayDateStr] = { blocks: [] };
            if (!allPlannerMap[todayDateStr].checklist) allPlannerMap[todayDateStr].checklist = {};

            allPlannerMap[todayDateStr].checklist[key] = chk.checked;
            savePlannerState();
        });
    });

    // Listen to live updates from Weekly Power Planner or other tabs
    window.addEventListener('cnm:planner-updated', (e) => {
        if (e.detail && e.detail.planner) {
            allPlannerMap = e.detail.planner;
            if (Array.isArray(allPlannerMap)) allPlannerMap = {};
            renderDailyMissionsUI();
        }
    });

    // Initial Dynamic UI Render
    renderDailyMissionsUI();
});
</script>
