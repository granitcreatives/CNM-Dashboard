<?php
/**
 * Component: REFOCUS -> 90-Day Exam Blueprint V1
 * Theme: Black / Gold Premium Dashboard (#D6AF36)
 *
 * Authoritative, Capacity-Bounded 90-Day Strategic Roadmap for JEE/NEET.
 * Converts verified student evidence and declared availability into a capacity-bounded
 * roadmap, actionable weekly tasks, and an honest weekly review.
 */

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$blueprintService = cnm_app(\CNM\Dashboard\Services\BlueprintReadModelService::class);
$blueprintData = $blueprintService ? $blueprintService->buildBlueprint($studentId) : [];

$meta             = $blueprintData['meta'] ?? [];
$assumptions      = $blueprintData['assumptions'] ?? [];
$evidenceInputs   = $blueprintData['evidence_inputs'] ?? [];
$horizon          = $blueprintData['horizon'] ?? [];
$phases           = $horizon['phases'] ?? [];
$capacitySummary  = $blueprintData['capacity_summary'] ?? [];
$dailyCapacity    = $capacitySummary['daily_ledger'] ?? [];
$proposedTasks    = $blueprintData['proposed_tasks_next_7_days'] ?? [];
$weeklyMilestones = $blueprintData['weekly_milestones'] ?? [];
$publishedInfo    = $blueprintData['published_info'] ?? [];
$progress         = $blueprintData['progress'] ?? [];
$calPos           = $progress['calendar_position'] ?? [];
$taskComp         = $progress['task_completion'] ?? [];
$recStudy         = $progress['recorded_study'] ?? [];
$assessmentEv     = $progress['assessment_evidence'] ?? [];
$weeklyReview     = $blueprintData['weekly_review'] ?? [];
$evidenceLedger   = $blueprintData['evidence_ledger'] ?? [];
$hasStaleSources  = !empty($meta['has_unavailable_sources']);

$targetExam       = $assumptions['target_exam'] ?? 'JEE';
$examMaxScore     = ($targetExam === 'NEET') ? 720 : 300;
?>

<div class="cnm-blueprint-wrapper" id="refocusBlueprintWrapper">

    <!-- 1. Header Bar -->
    <div class="cnm-blueprint-header-bar">
        <div class="cnm-blueprint-title-block">
            <span class="cnm-op-eyebrow">REFOCUS • CAPACITY-BOUNDED ROADMAP</span>
            <div style="display: flex; align-items: center; gap: 12px; margin-top: 4px;">
                <div class="cnm-blueprint-icon-badge">📐</div>
                <div>
                    <h1 class="cnm-blueprint-main-title">90-Day Blueprint</h1>
                    <p class="cnm-blueprint-sub-title">
                        Strategic execution roadmap for <?php echo esc_html($targetExam); ?>: capacity-bounded weekly tasks, milestone tracking, and weekly reviews.
                    </p>
                </div>
            </div>
        </div>

        <div class="cnm-blueprint-header-stats">
            <!-- Execution Day Chip -->
            <div class="cnm-blueprint-chip" id="cnmBpExecutionDayChip">
                <span class="cnm-blueprint-chip-label">Execution Day</span>
                <span class="cnm-blueprint-chip-val" id="cnmBpExecutionDayVal" style="color: #D6AF36;">
                    <?php echo esc_html($calPos['display'] ?? 'Day 1 / 90'); ?>
                </span>
                <span style="font-size: 10px; color: #9CA3AF;" id="cnmBpTodayDateLabel">
                    <?php echo esc_html($meta['today_date'] ?? date('Y-m-d')); ?>
                </span>
            </div>

            <!-- Published Tasks Progress Chip -->
            <div class="cnm-blueprint-chip" id="cnmBpTaskProgressChip">
                <span class="cnm-blueprint-chip-label">Published Tasks</span>
                <span class="cnm-blueprint-chip-val" id="cnmBpTaskProgressVal" style="color: #10B981;">
                    <?php echo esc_html($taskComp['display_label'] ?? 'No tasks published yet'); ?>
                </span>
                <span style="font-size: 10px; color: #9CA3AF;">Power Planner sync</span>
            </div>

            <!-- Plan Horizon Chip -->
            <div class="cnm-blueprint-chip" id="cnmBpHorizonChip">
                <span class="cnm-blueprint-chip-label">Horizon</span>
                <span class="cnm-blueprint-chip-val" id="cnmBpHorizonVal" style="color: #A78BFA;">
                    <?php echo (int)($horizon['total_days'] ?? 90); ?> Days
                </span>
                <span style="font-size: 10px; color: #9CA3AF;" id="cnmBpHorizonDates">
                    <?php echo esc_html($horizon['start_date'] ?? ''); ?> to <?php echo esc_html($horizon['end_date'] ?? ''); ?>
                </span>
            </div>

            <!-- Stale Badge -->
            <div class="cnm-op-meta-pill cnm-op-pill-stale" id="cnmBpStaleBadge" style="<?php echo $hasStaleSources ? 'display: inline-flex;' : 'display: none;'; ?> border-color: rgba(239, 68, 68, 0.5); background: rgba(239, 68, 68, 0.12); color: #f87171;">
                <span class="cnm-op-pill-label" style="color: #f87171;">⚠️</span>
                <span class="cnm-op-pill-val" style="color: #fca5a5; font-weight: 600;">Data Stale (Source Unavailable)</span>
            </div>

            <!-- Edit Assumptions CTA -->
            <button type="button" class="cnm-btn-secondary" id="cnmBpOpenAssumptionsBtn" style="padding: 8px 14px; font-size: 12.5px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                ⚙️ Edit Assumptions
            </button>

            <!-- Primary Publish CTA -->
            <button type="button" class="cnm-btn-primary" id="cnmBpHeaderPublishBtn" style="padding: 8px 16px; font-size: 13px; border-radius: 8px; font-weight: 700; background: #D6AF36; color: #000; border: none; cursor: pointer;">
                ⚡ Add Next 7 Days to Planner
            </button>
        </div>
    </div>

    <!-- Shortened Horizon Alert Banner (If exam precedes 90 days) -->
    <?php if (!empty($horizon['is_shortened'])): ?>
    <div class="cnm-bp-alert-banner" id="cnmBpShortenedAlert">
        <span style="font-size: 18px;">⏳</span>
        <div>
            <strong>Shortened Planning Horizon:</strong>
            <?php echo esc_html($horizon['shortened_reason']); ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- 2. Main 2-Column Layout (Left: Assumptions & Evidence | Right: Workspace & Roadmap) -->
    <div class="cnm-blueprint-main-layout">

        <!-- LEFT SIDE: Planning Assumptions & Evidence Panel -->
        <div class="cnm-blueprint-input-panel">
            <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: column; gap: 14px; padding: 18px;">
                <div class="cnm-card-header" style="border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 10px; display: flex; justify-content: space-between; align-items: center;">
                    <h3 class="cnm-title-section" style="font-size: 14px; margin: 0; font-weight: 700;">📋 Planning Assumptions</h3>
                    <span class="cnm-label-small cnm-badge-gold" style="font-size: 10px; padding: 2px 6px;">Verified Evidence</span>
                </div>

                <!-- Parameter 1: Exam Domain & Class -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Target Exam Domain</span>
                    <div class="cnm-param-val" id="cnmBpParamExamVal" style="font-size: 16px; color: #D6AF36;">
                        <?php echo esc_html($targetExam); ?> Aspirant Track
                    </div>
                    <span class="cnm-param-sub" id="cnmBpParamClassSub">
                        <?php echo esc_html($assumptions['class_level'] ?? 'Class 12'); ?> • Source: <?php echo esc_html($evidenceInputs['target_exam']['source'] ?? 'Profile'); ?>
                    </span>
                </div>

                <!-- Parameter 2: Target Score Goal -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Target Score Goal</span>
                    <div class="cnm-param-val" id="cnmBpParamTargetScoreVal" style="font-size: 16px; color: #10B981;">
                        <?php echo esc_html($assumptions['target_score_label'] ?? "{$assumptions['target_score']} / {$examMaxScore} (Student Goal)"); ?>
                    </div>
                    <span class="cnm-param-sub">Student declared target; not a guaranteed prediction.</span>
                </div>

                <!-- Parameter 3: Start Date & Exam Date -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Start Date & Scheduled Exam</span>
                    <div style="font-size: 13.5px; font-weight: 700; color: #FFF; margin-top: 2px;" id="cnmBpParamDatesVal">
                        Start: <?php echo esc_html($assumptions['start_date'] ?? date('Y-m-d')); ?>
                    </div>
                    <span class="cnm-param-sub" id="cnmBpParamExamDateSub">
                        <?php if (!empty($assumptions['exam_date'])): ?>
                            Exam: <?php echo esc_html($assumptions['exam_date']); ?> (Source: <?php echo esc_html($evidenceInputs['exam_date']['source'] ?? 'Goal'); ?>)
                        <?php else: ?>
                            Exam Date: Not specified (Default 90-day window applied)
                        <?php endif; ?>
                    </span>
                </div>

                <!-- Parameter 4: Declared Availability & Buffer -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Declared Availability & Buffer</span>
                    <div class="cnm-param-val" id="cnmBpParamAvailVal" style="font-size: 15px; color: #A78BFA;">
                        <?php echo esc_html($capacitySummary['declared_available_hours'] ?? 0); ?> hrs / week
                    </div>
                    <span class="cnm-param-sub" id="cnmBpParamBufferSub">
                        Buffer: <?php echo (float)($assumptions['buffer_pct'] ?? 15); ?>% (<?php echo esc_html($capacitySummary['buffer_hours'] ?? 0); ?>h unscheduled margin)
                    </span>
                </div>

                <!-- Parameter 5: Dated Assessment Baseline -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Dated Assessment Baseline</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamBaselineVal">
                        <?php if (!empty($evidenceInputs['latest_assessment']['has_test'])): ?>
                            <?php echo esc_html($evidenceInputs['latest_assessment']['test']['score_percentage']); ?>% • <?php echo esc_html($evidenceInputs['latest_assessment']['test']['test_name']); ?>
                        <?php else: ?>
                            <span style="color: #9CA3AF;">Sparse baseline (Diagnostic tasks included)</span>
                        <?php endif; ?>
                    </div>
                    <span class="cnm-param-sub" id="cnmBpParamBaselineSub">
                        Source: <?php echo esc_html($evidenceInputs['latest_assessment']['source'] ?? 'No assessments'); ?>
                    </span>
                </div>

                <!-- Parameter 6: Chapter Preparation Records -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Chapter Preparation (<?php echo esc_html($evidenceInputs['chapter_grades']['origin_label'] ?? 'Student-Reported'); ?>)</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamChaptersVal">
                        <?php
                        $counts = $evidenceInputs['chapter_grades']['counts'] ?? ['A'=>0,'B'=>0,'C'=>0,'N/A'=>0];
                        echo "A: {$counts['A']} | B: {$counts['B']} | C: {$counts['C']} | Unassessed: {$counts['N/A']}";
                        ?>
                    </div>
                    <span class="cnm-param-sub">
                        Origin: <?php echo esc_html($evidenceInputs['chapter_grades']['origin_label'] ?? 'Student-Reported'); ?>. Grade A reflects reported familiarity, not proven mastery.
                    </span>
                </div>

                <!-- Parameter 7: Existing Commitments in Planner -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Existing Planner Commitments</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamCommitmentsVal">
                        <?php echo (int)($capacitySummary['existing_commitments_hours'] ?? 0); ?>h (<?php echo (int)($evidenceInputs['planner_commitments']['existing_blocks_next_7_days'] ?? 0); ?> manual tasks)
                    </div>
                    <span class="cnm-param-sub">
                        Deducted from available study hours to prevent overloading.
                    </span>
                </div>

                <!-- Parameter 8: Observed Study History -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Observed Study History (7d)</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamObservedStudyVal">
                        <?php echo (float)($evidenceInputs['recorded_study']['timer_hours_last_7_days'] ?? 0); ?>h timer study logged
                    </div>
                    <span class="cnm-param-sub">
                        Telemetry evidence, not a hard upper limit on capacity.
                    </span>
                </div>

                <!-- Edit Button in Sidebar Panel -->
                <button type="button" class="cnm-btn-secondary" id="cnmBpSidebarEditBtn" style="width: 100%; padding: 10px; font-size: 13px; font-weight: 600; cursor: pointer; border-radius: 8px;">
                    ✏️ Edit Assumptions & Availability
                </button>

                <!-- Expandable Evidence Sources Drawer -->
                <details class="cnm-bp-details-drawer">
                    <summary class="cnm-bp-details-summary">
                        <span>🔍 Evidence Sources & Citation Status</span>
                        <span class="cnm-op-drawer-arrow">▼</span>
                    </summary>
                    <div class="cnm-bp-details-body">
                        <ul style="margin: 0; padding-left: 16px; font-size: 11.5px; color: #9CA3AF; line-height: 1.6;">
                            <?php foreach (($meta['source_status'] ?? []) as $srcKey => $sInfo): ?>
                                <li>
                                    <strong><?php echo esc_html($srcKey); ?>:</strong>
                                    <span style="color: <?php echo ($sInfo['status'] === 'available') ? '#10B981' : '#EF4444'; ?>;">
                                        <?php echo esc_html($sInfo['status']); ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <p style="margin: 8px 0 0 0; font-size: 11px; color: #6B7280;">
                            Syllabus mastery is never inferred from hours, XP, or task clicks. Target scores represent student goals.
                        </p>
                    </div>
                </details>
            </div>
        </div>

        <!-- RIGHT SIDE: Workspace & Execution Engine -->
        <div class="cnm-blueprint-workspace">

            <!-- 1. Top Metric Strip (4 Stat Cards) -->
            <div class="cnm-blueprint-grid-3col" style="margin-bottom: 20px;">
                <!-- Card 1: Active Phase -->
                <div class="cnm-card cnm-glass-card" style="padding: 16px;" id="cnmBpCardPhase">
                    <span class="cnm-label-small">Active Execution Phase</span>
                    <div style="font-size: 15.5px; font-weight: 800; color: #D6AF36; margin-top: 4px;" id="cnmBpActivePhaseTitle">
                        Phase 1: Foundation & Recovery
                    </div>
                    <span style="font-size: 11px; color: #9CA3AF;" id="cnmBpActivePhaseDates">
                        <?php echo esc_html($phases[0]['start_date'] ?? ''); ?> to <?php echo esc_html($phases[0]['end_date'] ?? ''); ?>
                    </span>
                </div>

                <!-- Card 2: 7-Day Net Capacity -->
                <div class="cnm-card cnm-glass-card" style="padding: 16px;" id="cnmBpCardCapacity">
                    <span class="cnm-label-small">7-Day Net Capacity</span>
                    <div style="font-size: 20px; font-weight: 800; color: #10B981; margin-top: 2px;" id="cnmBpNetCapacityVal">
                        <?php echo esc_html($capacitySummary['net_capacity_hours'] ?? 0); ?> hrs
                    </div>
                    <span style="font-size: 11px; color: #9CA3AF;" id="cnmBpCapacitySub">
                        Declared <?php echo esc_html($capacitySummary['declared_available_hours'] ?? 0); ?>h − <?php echo (float)($assumptions['buffer_pct'] ?? 15); ?>% buffer − commitments
                    </span>
                </div>

                <!-- Card 3: Proposed Workload -->
                <div class="cnm-card cnm-glass-card" style="padding: 16px;" id="cnmBpCardWorkload">
                    <span class="cnm-label-small">Proposed 7-Day Workload</span>
                    <div style="font-size: 20px; font-weight: 800; color: #A78BFA; margin-top: 2px;" id="cnmBpProposedWorkloadVal">
                        <?php echo round(($capacitySummary['proposed_workload_minutes'] ?? 0) / 60, 1); ?> hrs
                    </div>
                    <div style="margin-top: 4px;">
                        <?php if (!empty($capacitySummary['is_over_capacity'])): ?>
                            <span class="cnm-bp-badge-overcapacity" id="cnmBpCapacityStatusBadge">⚠️ Over Capacity by <?php echo round(($capacitySummary['capacity_shortfall_minutes'] ?? 0)/60, 1); ?>h</span>
                        <?php else: ?>
                            <span class="cnm-bp-badge-ok" id="cnmBpCapacityStatusBadge">✓ Within Study Capacity</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Card 4: Published Task Execution -->
                <div class="cnm-card cnm-glass-card" style="padding: 16px;" id="cnmBpCardExecution">
                    <span class="cnm-label-small">Published Task Execution</span>
                    <div style="font-size: 18px; font-weight: 800; color: #FFF; margin-top: 2px;" id="cnmBpPublishedExecVal">
                        <?php echo esc_html($taskComp['display_label'] ?? 'No tasks published yet'); ?>
                    </div>
                    <span style="font-size: 11px; color: #9CA3AF;">
                        Measured from Power Planner task completions.
                    </span>
                </div>
            </div>

            <!-- Untimed commitments warning banner if present -->
            <?php if (!empty($capacitySummary['untimed_warning'])): ?>
            <div class="cnm-bp-warning-box" id="cnmBpUntimedWarning">
                <span>⚠️</span>
                <span><?php echo esc_html($capacitySummary['untimed_warning']); ?></span>
            </div>
            <?php endif; ?>

            <!-- 2. 3-Phase Execution Roadmap Cards -->
            <div class="cnm-card cnm-glass-card" style="margin-bottom: 20px;">
                <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 16px;">🛣️</span>
                        <h3 class="cnm-title-section" style="margin: 0; font-size: 15px; font-weight: 700;">3-Phase Execution Horizon</h3>
                    </div>
                    <span class="cnm-label-small cnm-badge-gold">Planning Heuristic</span>
                </div>

                <div class="cnm-blueprint-roadmap-grid" id="cnmBpPhasesGrid" style="margin-top: 14px;">
                    <?php foreach ($phases as $ph): ?>
                    <div class="cnm-phase-card">
                        <div class="cnm-phase-header">
                            <span class="cnm-phase-tag">Phase <?php echo $ph['phase_num']; ?> (<?php echo $ph['days_count']; ?> Days)</span>
                            <span class="cnm-phase-badge status-inprogress">Active Track</span>
                        </div>
                        <h4 class="cnm-phase-title" style="color: #D6AF36;"><?php echo esc_html($ph['name']); ?></h4>
                        <div style="font-size: 11.5px; color: #E5E7EB; font-weight: 600;">
                            📅 <?php echo esc_html($ph['start_date']); ?> to <?php echo esc_html($ph['end_date']); ?>
                        </div>
                        <p class="cnm-phase-desc"><?php echo esc_html($ph['description']); ?></p>
                        <div class="cnm-phase-circle-wrap">
                            <div class="cnm-phase-circle">
                                <span><?php echo ($ph['phase_num'] === 1) ? $calPos['percent'] . '%' : '0%'; ?></span>
                            </div>
                            <span style="font-size: 11px; color: #9CA3AF;">Calendar Progress</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="margin-top: 10px; font-size: 11px; color: #6B7280; font-style: italic;">
                    * Phase allocation is a strategic planning heuristic, not a guaranteed prediction of improvement.
                </div>
            </div>

            <!-- 3. Next 7 Days Actionable Task Proposals Section -->
            <div class="cnm-card cnm-glass-card" style="margin-bottom: 20px;" id="cnmBpProposedTasksSection">
                <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 18px;">📋</span>
                            <h3 class="cnm-title-section" style="margin: 0; font-size: 15px; font-weight: 700;">Next 7 Days Task Proposals</h3>
                        </div>
                        <p style="margin: 2px 0 0 0; font-size: 12px; color: #9CA3AF;">
                            Capacity-bounded daily study blocks ready to be added into your Power Planner & Daily Missions.
                        </p>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" class="cnm-btn-secondary" id="cnmBpSaveDraftBtn" style="padding: 7px 12px; font-size: 12px; border-radius: 6px; cursor: pointer;">
                            💾 Save Draft
                        </button>
                        <button type="button" class="cnm-btn-secondary" id="cnmBpRecalculateDraftBtn" style="padding: 7px 12px; font-size: 12px; border-radius: 6px; cursor: pointer;">
                            🔄 Recalculate Draft
                        </button>
                        <button type="button" class="cnm-btn-primary" id="cnmBpPublishToPlannerBtn" style="padding: 8px 16px; font-size: 13px; font-weight: 700; background: #D6AF36; color: #000; border: none; border-radius: 6px; cursor: pointer;">
                            ⚡ Add Next 7 Days to Planner
                        </button>
                    </div>
                </div>

                <!-- Over-Capacity Shortfall Banner -->
                <div id="cnmBpOverCapacityAlert" style="<?php echo !empty($capacitySummary['is_over_capacity']) ? 'display: block;' : 'display: none;'; ?> margin-top: 14px; padding: 12px 16px; background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.4); border-radius: 8px;">
                    <div style="display: flex; align-items: center; gap: 8px; color: #F87171; font-weight: 700; font-size: 13px;">
                        <span>⚠️</span>
                        <span>Capacity Shortfall: Proposed workload exceeds net study capacity by <span id="cnmBpShortfallMinText"><?php echo (int)($capacitySummary['capacity_shortfall_minutes'] ?? 0); ?></span> minutes.</span>
                    </div>
                    <p style="margin: 4px 0 0 0; font-size: 11.5px; color: #FCA5A5;">
                        To fit these tasks, adjust daily availability, decrease your buffer percentage, or reduce individual task duration estimates below.
                    </p>
                </div>

                <!-- Proposed Tasks Table / Day Cards Container -->
                <div class="cnm-bp-tasks-container" id="cnmBpTasksContainer" style="margin-top: 16px; display: flex; flex-direction: column; gap: 14px;">
                    <?php if (empty($proposedTasks)): ?>
                        <div class="cnm-radar-empty-state-card">
                            <span class="cnm-radar-empty-icon">📅</span>
                            <p class="cnm-radar-empty-title">No proposed tasks generated for the current window.</p>
                            <p class="cnm-radar-empty-subtitle">Click "Recalculate Draft" to evaluate your availability and generate fresh capacity-bounded tasks.</p>
                        </div>
                    <?php else: ?>
                        <?php
                        // Group proposed tasks by planned_date
                        $tasksByDate = [];
                        foreach ($proposedTasks as $pt) {
                            $dt = $pt['planned_date'] ?? 'unscheduled';
                            if (!isset($tasksByDate[$dt])) $tasksByDate[$dt] = [];
                            $tasksByDate[$dt][] = $pt;
                        }

                        foreach ($dailyCapacity as $dc):
                            $dt = $dc['date'];
                            $dayTasks = $tasksByDate[$dt] ?? [];
                            $dayAllocatedMin = 0;
                            foreach ($dayTasks as $t) { $dayAllocatedMin += (int)($t['estimated_minutes'] ?? 60); }
                            $dayOver = ($dayAllocatedMin > $dc['net_capacity_minutes']);
                        ?>
                        <div class="cnm-bp-day-block <?php echo $dayOver ? 'is-day-overcapacity' : ''; ?>" data-date="<?php echo esc_attr($dt); ?>">
                            <div class="cnm-bp-day-header">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span class="cnm-bp-day-title"><?php echo esc_html($dc['day_name']); ?>, <?php echo esc_html($dt); ?></span>
                                    <span class="cnm-bp-day-cap-badge <?php echo $dayOver ? 'badge-danger' : 'badge-neutral'; ?>">
                                        Net Capacity: <?php echo esc_html($dc['net_capacity_hours']); ?>h
                                    </span>
                                </div>
                                <div style="font-size: 11.5px; color: <?php echo $dayOver ? '#EF4444' : '#9CA3AF'; ?>; font-weight: 600;">
                                    Allocated: <?php echo round($dayAllocatedMin / 60, 1); ?>h / <?php echo esc_html($dc['net_capacity_hours']); ?>h
                                    <?php if ($dayOver): ?> (Over by <?php echo ($dayAllocatedMin - $dc['net_capacity_minutes']); ?>m)<?php endif; ?>
                                </div>
                            </div>

                            <div class="cnm-bp-day-task-list">
                                <?php if (empty($dayTasks)): ?>
                                    <div style="font-size: 12px; color: #6B7280; padding: 10px; font-style: italic;">
                                        No tasks scheduled for this day (Capacity available: <?php echo esc_html($dc['net_capacity_hours']); ?>h).
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($dayTasks as $task): ?>
                                    <div class="cnm-bp-task-row" data-task-id="<?php echo esc_attr($task['task_id']); ?>">
                                        <div class="cnm-bp-task-col-subject">
                                            <span class="cnm-bp-subj-badge badge-<?php echo strtolower($task['subject']); ?>">
                                                <?php echo esc_html($task['subject']); ?>
                                            </span>
                                            <span class="cnm-bp-type-badge">
                                                <?php echo esc_html($task['task_type']); ?>
                                            </span>
                                            <span class="cnm-bp-slot-badge">
                                                <?php echo esc_html($task['slot']); ?>
                                            </span>
                                        </div>

                                        <div class="cnm-bp-task-col-info">
                                            <div class="cnm-bp-task-chapter">
                                                <?php echo esc_html($task['chapter']); ?>
                                            </div>
                                            <div class="cnm-bp-task-objective">
                                                🎯 <?php echo esc_html($task['objective']); ?>
                                            </div>
                                            <div class="cnm-bp-task-criterion">
                                                ✓ Criterion: <?php echo esc_html($task['completion_criterion']); ?>
                                            </div>
                                            <div class="cnm-bp-task-reason">
                                                💡 <?php echo esc_html($task['priority_reason']); ?>
                                            </div>
                                        </div>

                                        <div class="cnm-bp-task-col-actions" style="display: flex; gap: 8px; align-items: center;">
                                            <div class="cnm-bp-date-control" style="display: flex; align-items: center; gap: 4px;">
                                                <input type="date" class="cnm-bp-date-input" value="<?php echo esc_attr($task['planned_date'] ?? $dt); ?>" data-task-id="<?php echo esc_attr($task['task_id']); ?>" style="padding: 4px 6px; background: #141414; border: 1px solid #2B2B2B; border-radius: 4px; color: #FFF; font-size: 11.5px;" />
                                            </div>
                                            <div class="cnm-bp-duration-control" style="display: flex; align-items: center; gap: 4px;">
                                                <input type="number" class="cnm-bp-duration-input" min="15" max="240" step="15" value="<?php echo (int)($task['estimated_minutes'] ?? 60); ?>" data-task-id="<?php echo esc_attr($task['task_id']); ?>" />
                                                <span style="font-size: 11px; color: #9CA3AF;">min</span>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Unscheduled Tasks Box (if any) -->
                <?php if (!empty($capacitySummary['unscheduled_tasks'])): ?>
                <div class="cnm-bp-unscheduled-box" style="margin-top: 14px; padding: 12px; background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.15); border-radius: 8px;">
                    <div style="font-size: 12.5px; font-weight: 700; color: #F59E0B; margin-bottom: 6px;">
                        📌 Unscheduled Priority Topics (Postponed due to 7-day capacity bounds):
                    </div>
                    <ul style="margin: 0; padding-left: 18px; font-size: 11.5px; color: #9CA3AF;">
                        <?php foreach ($capacitySummary['unscheduled_tasks'] as $uTask): ?>
                            <li>
                                <strong><?php echo esc_html($uTask['subject']); ?>:</strong> <?php echo esc_html($uTask['chapter']); ?> (<?php echo esc_html($uTask['task_type']); ?>) — <?php echo esc_html($uTask['reason_unscheduled']); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
            </div>

            <!-- 4. 13-Week Strategic Milestone Roadmap (All Days Rendered) -->
            <div class="cnm-card cnm-glass-card" style="margin-bottom: 20px;">
                <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 18px;">🗺️</span>
                            <h3 class="cnm-title-section" style="margin: 0; font-size: 15px; font-weight: 700;">13-Week Milestone Roadmap</h3>
                        </div>
                        <p style="margin: 2px 0 0 0; font-size: 12px; color: #9CA3AF;">
                            All 90 calendar days rendered: 12 complete 7-day weeks (84 days) plus final 6-day sprint (Days 85–90).
                        </p>
                    </div>
                    <span class="cnm-label-small cnm-badge-gold">Curriculum Sequence</span>
                </div>

                <div class="cnm-bp-milestones-grid" id="cnmBpMilestonesGrid" style="margin-top: 14px; display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px;">
                    <?php foreach ($weeklyMilestones as $m): ?>
                    <div class="cnm-bp-milestone-card <?php echo ($m['week_number'] === 1) ? 'is-active-week' : ''; ?>">
                        <div class="cnm-bp-milestone-header">
                            <span class="cnm-bp-week-tag">Week <?php echo $m['week_number']; ?> (<?php echo $m['days_count']; ?> days)</span>
                            <span class="cnm-bp-phase-tag phase-<?php echo $m['phase_num']; ?>">Phase <?php echo $m['phase_num']; ?></span>
                        </div>
                        <div class="cnm-bp-milestone-dates">
                            📅 <?php echo esc_html($m['start_date']); ?> to <?php echo esc_html($m['end_date']); ?>
                        </div>
                        <div class="cnm-bp-milestone-title">
                            <?php echo esc_html($m['milestone_title']); ?>
                        </div>
                        <div class="cnm-bp-milestone-outcome">
                            🎯 <?php echo esc_html($m['outcome']); ?>
                        </div>
                        <div class="cnm-bp-milestone-footer">
                            <span>Target: <?php echo esc_html($m['target_hours']); ?>h</span>
                            <span style="color: <?php echo ($m['status'] === 'active') ? '#D6AF36' : '#6B7280'; ?>; font-weight: 600;">
                                <?php echo ($m['status'] === 'active') ? '● In Progress' : 'Milestone Draft'; ?>
                            </span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 5. Honest Weekly Review Section -->
            <div class="cnm-card cnm-glass-card" style="margin-bottom: 20px;">
                <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span style="font-size: 18px;">⚖️</span>
                        <h3 class="cnm-title-section" style="margin: 0; font-size: 15px; font-weight: 700;">Weekly Execution Review</h3>
                    </div>
                    <span class="cnm-label-small cnm-badge-gold">Honest Accounting</span>
                </div>

                <div style="margin-top: 14px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px;">
                    <div class="cnm-op-stat-box">
                        <span class="cnm-op-stat-label">Planned Weekly Hours</span>
                        <div class="cnm-op-stat-value" id="cnmBpReviewPlannedHrs">
                            <?php echo esc_html($weeklyReview['planned_weekly_hours'] ?? 0); ?><span class="cnm-op-stat-unit">h</span>
                        </div>
                        <span class="cnm-op-stat-subtext">Declared study capacity</span>
                    </div>

                    <div class="cnm-op-stat-box">
                        <span class="cnm-op-stat-label">Recorded Focus Time</span>
                        <div class="cnm-op-stat-value" id="cnmBpReviewRecordedHrs" style="color: #D6AF36;">
                            <?php echo esc_html($weeklyReview['recorded_weekly_hours'] ?? 0); ?><span class="cnm-op-stat-unit">h</span>
                        </div>
                        <span class="cnm-op-stat-subtext">Verified timer study</span>
                    </div>

                    <div class="cnm-op-stat-box">
                        <span class="cnm-op-stat-label">Execution Fidelity</span>
                        <div class="cnm-op-stat-value" id="cnmBpReviewFidelity">
                            <?php echo esc_html($weeklyReview['execution_ratio'] ?? 0); ?><span class="cnm-op-stat-unit">%</span>
                        </div>
                        <span class="cnm-op-stat-subtext">Recorded / Planned ratio</span>
                    </div>

                    <div class="cnm-op-stat-box">
                        <span class="cnm-op-stat-label">Published Tasks</span>
                        <div class="cnm-op-stat-value" id="cnmBpReviewTasks">
                            <?php echo (int)($weeklyReview['published_tasks_count'] ?? 0); ?>
                        </div>
                        <span class="cnm-op-stat-subtext">Active in Planner</span>
                    </div>
                </div>

                <div class="cnm-bp-policy-box" style="margin-top: 14px; padding: 12px 14px; background: rgba(255,255,255,0.02); border-left: 3px solid #D6AF36; border-radius: 4px;">
                    <div style="font-size: 12px; color: #E5E7EB; font-weight: 600;">
                        💡 Weekly Review Principle:
                    </div>
                    <p style="margin: 4px 0 0 0; font-size: 11.5px; color: #9CA3AF; line-height: 1.5;">
                        <?php echo esc_html($weeklyReview['policy_note']); ?>
                        If you fall behind schedule, adjust next week's scope rather than inflating workload beyond your verified daily capacity.
                    </p>
                </div>
            </div>

            <!-- 6. Expandable Assumptions & Evidence Ledger Drawer -->
            <details class="cnm-op-card cnm-op-drawer" id="cnmBpEvidenceLedger">
                <summary class="cnm-op-drawer-summary">
                    <div class="cnm-op-drawer-summary-left">
                        <span class="cnm-op-icon-tag">📜</span>
                        <div>
                            <span class="cnm-op-drawer-title">Authoritative Planning Ledger & Evidence Rules</span>
                            <span class="cnm-op-drawer-desc">Complete audit of underlying inputs, data boundaries, and capacity formulas.</span>
                        </div>
                    </div>
                    <span class="cnm-op-drawer-arrow">▼</span>
                </summary>

                <div class="cnm-op-drawer-content" style="padding-top: 16px;">
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                        <div>
                            <h4 class="cnm-op-drawer-subtitle">Source Citations & Dates</h4>
                            <ul class="cnm-op-drawer-list">
                                <?php foreach (($evidenceLedger['source_citations'] ?? []) as $cite): ?>
                                    <li><strong><?php echo esc_html($cite['name']); ?>:</strong> <?php echo esc_html($cite['source']); ?> (<?php echo esc_html($cite['status']); ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <div>
                            <h4 class="cnm-op-drawer-subtitle">Planning Integrity Guarantees</h4>
                            <ul class="cnm-op-drawer-list">
                                <?php foreach (($evidenceLedger['integrity_guarantees'] ?? []) as $g): ?>
                                    <li><?php echo esc_html($g); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </details>

        </div>
    </div>

    <!-- 3. Edit Assumptions Modal -->
    <div class="cnm-modal-backdrop" id="cnmBpAssumptionsModal" style="display: none;">
        <div class="cnm-modal-card" style="max-width: 640px; max-height: 90vh; overflow-y: auto;">
            <div class="cnm-modal-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #222; padding-bottom: 12px;">
                <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #FFF;">⚙️ Edit Planning Assumptions & Availability</h3>
                <button type="button" class="cnm-modal-close-btn" id="cnmBpCloseModalBtn" style="background: none; border: none; font-size: 20px; color: #9CA3AF; cursor: pointer;">✕</button>
            </div>

            <div class="cnm-modal-body" style="padding: 18px 0; display: flex; flex-direction: column; gap: 16px;">
                <!-- Start Date & Exam Date -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div>
                        <label class="cnm-form-label">Plan Start Date (YYYY-MM-DD)</label>
                        <input type="date" class="cnm-form-input" id="cnmBpInputStartDate" value="<?php echo esc_attr($assumptions['start_date'] ?? date('Y-m-d')); ?>" />
                    </div>
                    <div>
                        <label class="cnm-form-label">Scheduled Exam Date (Optional)</label>
                        <input type="date" class="cnm-form-input" id="cnmBpInputExamDate" value="<?php echo esc_attr($assumptions['exam_date'] ?? ''); ?>" />
                        <span style="font-size: 10.5px; color: #9CA3AF;">Leave blank for default 90-day horizon.</span>
                    </div>
                </div>

                <!-- Target Exam & Score -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div>
                        <label class="cnm-form-label">Target Exam Domain</label>
                        <select class="cnm-form-input" id="cnmBpInputExam">
                            <option value="JEE" <?php echo ($targetExam === 'JEE') ? 'selected' : ''; ?>>JEE Main (Physics, Chemistry, Math)</option>
                            <option value="NEET" <?php echo ($targetExam === 'NEET') ? 'selected' : ''; ?>>NEET (Physics, Chemistry, Biology)</option>
                        </select>
                    </div>
                    <div>
                        <label class="cnm-form-label">Target Score Goal (Max <?php echo $examMaxScore; ?>)</label>
                        <input type="number" class="cnm-form-input" id="cnmBpInputTargetScore" min="1" max="<?php echo $examMaxScore; ?>" value="<?php echo (int)($assumptions['target_score'] ?? 650); ?>" />
                        <span style="font-size: 10.5px; color: #9CA3AF;">Saved as student goal; not a guaranteed outcome.</span>
                    </div>
                </div>

                <!-- Buffer Percentage -->
                <div>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <label class="cnm-form-label">Unscheduled Catch-Up Buffer</label>
                        <span style="font-size: 12px; font-weight: 700; color: #D6AF36;" id="cnmBpBufferPctDisplay"><?php echo (float)($assumptions['buffer_pct'] ?? 15); ?>%</span>
                    </div>
                    <input type="range" class="cnm-form-range" id="cnmBpInputBufferPct" min="0" max="50" step="5" value="<?php echo (float)($assumptions['buffer_pct'] ?? 15); ?>" style="width: 100%; margin-top: 6px;" />
                    <span style="font-size: 11px; color: #9CA3AF;">Reserved for rest, unexpected delays, and revision catch-up.</span>
                </div>

                <!-- Day-specific Availability (Hours/Day) -->
                <div>
                    <label class="cnm-form-label">Weekly Availability (Declared Hours per Day)</label>
                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-top: 6px;">
                        <?php foreach (['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as $dName): ?>
                        <div>
                            <span style="font-size: 11px; color: #9CA3AF;"><?php echo substr($dName, 0, 3); ?></span>
                            <input type="number" step="0.5" min="0" max="16" class="cnm-form-input cnm-bp-day-avail-input" data-day="<?php echo esc_attr($dName); ?>" value="<?php echo (float)($assumptions['weekly_availability_hours'][$dName] ?? 4.5); ?>" />
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Unavailable Dates -->
                <div>
                    <label class="cnm-form-label">Unavailable Dates (Optional, comma-separated YYYY-MM-DD)</label>
                    <input type="text" class="cnm-form-input" id="cnmBpInputUnavailableDates" value="<?php echo esc_attr(implode(', ', $assumptions['unavailable_dates'] ?? [])); ?>" placeholder="e.g. 2026-10-18, 2026-10-22" />
                    <span style="font-size: 10.5px; color: #9CA3AF;">Dates when study is paused; daily capacity is 0h and no tasks are scheduled.</span>
                </div>

                <!-- Error feedback in modal -->
                <div id="cnmBpModalError" style="display: none; padding: 10px; background: rgba(239, 68, 68, 0.15); border: 1px solid #EF4444; border-radius: 6px; color: #FCA5A5; font-size: 12px;"></div>
            </div>

            <div class="cnm-modal-footer" style="display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #222; padding-top: 14px;">
                <button type="button" class="cnm-btn-secondary" id="cnmBpModalCancelBtn" style="padding: 8px 14px; font-size: 13px; border-radius: 6px; cursor: pointer;">Cancel</button>
                <button type="button" class="cnm-btn-primary" id="cnmBpModalSaveRecalcBtn" style="padding: 8px 18px; font-size: 13px; font-weight: 700; background: #D6AF36; color: #000; border: none; border-radius: 6px; cursor: pointer;">Save & Recalculate Blueprint</button>
            </div>
        </div>
    </div>

    <!-- Toast Notification Indicator -->
    <div id="cnmBpToast" class="cnm-bp-toast" style="display: none;"></div>

</div>

<!-- CSS Styling matching Black/Gold CNM Standard -->
<style>
.cnm-blueprint-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
    color: #FFF;
    overflow-x: hidden;
}

.cnm-blueprint-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 14px;
    padding: 20px 24px;
    margin-bottom: 20px;
}

.cnm-blueprint-icon-badge {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    background: rgba(214, 175, 54, 0.12);
    border: 1px solid rgba(214, 175, 54, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.cnm-blueprint-main-title {
    font-size: 22px;
    font-weight: 800;
    color: #FFF;
    margin: 0;
    letter-spacing: -0.3px;
}

.cnm-blueprint-sub-title {
    font-size: 12.5px;
    color: #9CA3AF;
    margin: 2px 0 0 0;
}

.cnm-blueprint-header-stats {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
}

.cnm-blueprint-chip {
    background: #121212;
    border: 1px solid #222;
    padding: 8px 12px;
    border-radius: 8px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 105px;
    text-align: center;
}

.cnm-blueprint-chip-label {
    font-size: 9.5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #6B7280;
    font-weight: 700;
}

.cnm-blueprint-chip-val {
    font-size: 13.5px;
    font-weight: 800;
}

.cnm-bp-alert-banner {
    display: flex;
    align-items: center;
    gap: 12px;
    background: rgba(214, 175, 54, 0.08);
    border: 1px solid rgba(214, 175, 54, 0.3);
    border-radius: 10px;
    padding: 12px 18px;
    margin-bottom: 20px;
    font-size: 12.5px;
    color: #F3F4F6;
}

/* 2-Column Main Layout */
.cnm-blueprint-main-layout {
    display: grid;
    grid-template-columns: 290px 1fr;
    gap: 20px;
    align-items: start;
}

.cnm-param-box {
    padding: 10px 12px;
    background: #0D0D0D;
    border: 1px solid #1A1A1A;
    border-radius: 8px;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.cnm-param-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #6B7280;
    font-weight: 700;
}

.cnm-param-val {
    font-size: 15px;
    font-weight: 800;
}

.cnm-param-sub {
    font-size: 11px;
    color: #9CA3AF;
    line-height: 1.35;
}

.cnm-bp-details-drawer {
    border-top: 1px solid #1A1A1A;
    padding-top: 10px;
}

.cnm-bp-details-summary {
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    color: #9CA3AF;
    display: flex;
    justify-content: space-between;
    align-items: center;
    list-style: none;
}

.cnm-bp-details-summary::-webkit-details-marker {
    display: none;
}

.cnm-bp-details-body {
    padding-top: 10px;
}

/* Workspace Grids */
.cnm-blueprint-grid-3col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 14px;
}

.cnm-blueprint-roadmap-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 14px;
}

.cnm-phase-card {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 12px;
    padding: 16px 18px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.cnm-phase-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-phase-tag {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #6B7280;
}

.cnm-phase-badge {
    font-size: 9.5px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
    text-transform: uppercase;
    background: rgba(214, 175, 54, 0.15);
    color: #D6AF36;
}

.cnm-phase-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
}

.cnm-phase-desc {
    margin: 0;
    font-size: 11.5px;
    color: #9CA3AF;
    line-height: 1.4;
}

.cnm-phase-circle-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 4px;
}

.cnm-phase-circle {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    border: 2px solid #D6AF36;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 800;
    color: #FFF;
    background: rgba(214, 175, 54, 0.1);
}

/* Proposed Tasks Day Cards */
.cnm-bp-day-block {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    overflow: hidden;
}

.cnm-bp-day-block.is-day-overcapacity {
    border-color: rgba(239, 68, 68, 0.5);
}

.cnm-bp-day-header {
    padding: 10px 14px;
    background: #0F0F0F;
    border-bottom: 1px solid #1A1A1A;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.cnm-bp-day-title {
    font-size: 13px;
    font-weight: 700;
    color: #FFF;
}

.cnm-bp-day-cap-badge {
    font-size: 10.5px;
    padding: 2px 6px;
    border-radius: 4px;
    font-weight: 600;
}

.badge-neutral {
    background: #1F1F1F;
    color: #9CA3AF;
}

.badge-danger {
    background: rgba(239, 68, 68, 0.18);
    color: #F87171;
}

.cnm-bp-day-task-list {
    display: flex;
    flex-direction: column;
}

.cnm-bp-task-row {
    padding: 12px 14px;
    border-bottom: 1px solid #141414;
    display: grid;
    grid-template-columns: 140px 1fr 100px;
    align-items: center;
    gap: 12px;
}

.cnm-bp-task-row:last-child {
    border-bottom: none;
}

.cnm-bp-task-col-subject {
    display: flex;
    flex-direction: column;
    gap: 4px;
    align-items: flex-start;
}

.cnm-bp-subj-badge {
    font-size: 10px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
    text-transform: uppercase;
}

.badge-physics { background: rgba(59, 130, 246, 0.15); color: #60A5FA; }
.badge-chemistry { background: rgba(236, 72, 153, 0.15); color: #F472B6; }
.badge-mathematics { background: rgba(16, 185, 129, 0.15); color: #34D399; }
.badge-biology { background: rgba(16, 185, 129, 0.15); color: #34D399; }
.badge-general { background: rgba(107, 114, 128, 0.15); color: #9CA3AF; }

.cnm-bp-type-badge {
    font-size: 9.5px;
    font-weight: 600;
    color: #D6AF36;
}

.cnm-bp-slot-badge {
    font-size: 9.5px;
    color: #6B7280;
}

.cnm-bp-task-col-info {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.cnm-bp-task-chapter {
    font-size: 13px;
    font-weight: 700;
    color: #FFF;
}

.cnm-bp-task-objective {
    font-size: 11.5px;
    color: #D1D5DB;
}

.cnm-bp-task-criterion {
    font-size: 11px;
    color: #9CA3AF;
}

.cnm-bp-task-reason {
    font-size: 10.5px;
    color: #6B7280;
}

.cnm-bp-task-col-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
}

.cnm-bp-duration-control {
    display: flex;
    align-items: center;
    gap: 4px;
}

.cnm-bp-duration-input {
    width: 54px;
    padding: 4px 6px;
    background: #141414;
    border: 1px solid #2B2B2B;
    border-radius: 4px;
    color: #FFF;
    font-size: 12px;
    text-align: center;
}

/* Milestones Grid */
.cnm-bp-milestone-card {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.cnm-bp-milestone-card.is-active-week {
    border-color: rgba(214, 175, 54, 0.4);
    background: rgba(214, 175, 54, 0.03);
}

.cnm-bp-milestone-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-bp-week-tag {
    font-size: 11px;
    font-weight: 700;
    color: #FFF;
}

.cnm-bp-phase-tag {
    font-size: 9.5px;
    font-weight: 700;
    padding: 1px 5px;
    border-radius: 3px;
    text-transform: uppercase;
}

.phase-1 { background: rgba(59, 130, 246, 0.15); color: #60A5FA; }
.phase-2 { background: rgba(16, 185, 129, 0.15); color: #34D399; }
.phase-3 { background: rgba(214, 175, 54, 0.15); color: #D6AF36; }

.cnm-bp-milestone-dates {
    font-size: 11px;
    color: #9CA3AF;
}

.cnm-bp-milestone-title {
    font-size: 12.5px;
    font-weight: 700;
    color: #E5E7EB;
    line-height: 1.35;
}

.cnm-bp-milestone-outcome {
    font-size: 11px;
    color: #9CA3AF;
    line-height: 1.35;
}

.cnm-bp-milestone-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-top: 1px solid #141414;
    padding-top: 8px;
    font-size: 11px;
    color: #6B7280;
}

/* Badges & Modals */
.cnm-bp-badge-ok {
    font-size: 11px;
    color: #10B981;
    font-weight: 700;
}

.cnm-bp-badge-overcapacity {
    font-size: 11px;
    color: #EF4444;
    font-weight: 700;
}

.cnm-bp-warning-box {
    display: flex;
    align-items: center;
    gap: 8px;
    background: rgba(245, 158, 11, 0.08);
    border: 1px solid rgba(245, 158, 11, 0.3);
    border-radius: 8px;
    padding: 10px 14px;
    margin-bottom: 16px;
    font-size: 12px;
    color: #FCD34D;
}

.cnm-modal-backdrop {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, 0.85);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.cnm-modal-card {
    background: #0D0D0D;
    border: 1px solid #2B2B2B;
    border-radius: 12px;
    padding: 22px;
    width: 100%;
}

.cnm-form-label {
    display: block;
    font-size: 11.5px;
    font-weight: 600;
    color: #9CA3AF;
    margin-bottom: 4px;
}

.cnm-form-input {
    width: 100%;
    padding: 8px 10px;
    background: #141414;
    border: 1px solid #2B2B2B;
    border-radius: 6px;
    color: #FFF;
    font-size: 13px;
    box-sizing: border-box;
}

.cnm-bp-toast {
    position: fixed;
    bottom: 24px;
    right: 24px;
    background: #10B981;
    color: #000;
    font-weight: 700;
    padding: 12px 20px;
    border-radius: 8px;
    box-shadow: 0 4px 20px rgba(0,0,0,0.5);
    z-index: 10000;
    font-size: 13px;
}

@media (max-width: 992px) {
    .cnm-blueprint-main-layout {
        grid-template-columns: 1fr;
    }
    .cnm-bp-task-row {
        grid-template-columns: 1fr;
        gap: 8px;
    }
}
</style>

<!-- Client-side Interactive Lifecycle & Refresh Scripts -->
<script>
(function() {
    const studentId = <?php echo (int) $studentId; ?>;
    const restNonce = (typeof wpApiSettings !== 'undefined' && wpApiSettings.nonce) ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
    let cachedBlueprintData = <?php echo json_encode($blueprintData); ?>;
    let isRefreshing = false;
    let refreshQueued = false;

    // Toast helper
    function showToast(message, isError = false) {
        const toast = document.getElementById('cnmBpToast');
        if (!toast) return;
        toast.textContent = message;
        toast.style.background = isError ? '#EF4444' : '#10B981';
        toast.style.color = isError ? '#FFF' : '#000';
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 4000);
    }

    // Authoritative Read Model Refresh
    window.refreshBlueprintReadModel = async function() {
        if (isRefreshing) {
            refreshQueued = true;
            return;
        }
        isRefreshing = true;

        try {
            const resp = await fetch('/wp-json/cnm-dashboard/v1/blueprint/state?student_id=' + studentId, {
                method: 'GET',
                headers: { 'X-WP-Nonce': restNonce }
            });
            if (!resp.ok) throw new Error('Failed to fetch blueprint state');
            const data = await resp.json();
            if (data.success && data.blueprint) {
                cachedBlueprintData = data.blueprint;
                renderBlueprint(cachedBlueprintData);
            }
        } catch (err) {
            console.error('[Blueprint Refresh Error]', err);
            const staleBadge = document.getElementById('cnmBpStaleBadge');
            if (staleBadge) staleBadge.style.display = 'inline-flex';
        } finally {
            isRefreshing = false;
            if (refreshQueued) {
                refreshQueued = false;
                window.refreshBlueprintReadModel();
            }
        }
    };

    // Render Blueprint DOM updates
    function renderBlueprint(bp) {
        if (!bp) return;

        // Meta & Header
        const cal = bp.progress?.calendar_position;
        const comp = bp.progress?.task_completion;
        const horiz = bp.horizon;
        const cap = bp.capacity_summary;

        const dayVal = document.getElementById('cnmBpExecutionDayVal');
        if (dayVal && cal) dayVal.textContent = cal.display || 'Day 1 / 90';

        const taskProgVal = document.getElementById('cnmBpTaskProgressVal');
        if (taskProgVal && comp) taskProgVal.textContent = comp.display_label || 'No tasks published yet';

        const horizVal = document.getElementById('cnmBpHorizonVal');
        if (horizVal && horiz) horizVal.textContent = (horiz.total_days || 90) + ' Days';

        const horizDates = document.getElementById('cnmBpHorizonDates');
        if (horizDates && horiz) horizDates.textContent = (horiz.start_date || '') + ' to ' + (horiz.end_date || '');

        // Capacity
        const netCapVal = document.getElementById('cnmBpNetCapacityVal');
        if (netCapVal && cap) netCapVal.textContent = (cap.net_capacity_hours || 0) + ' hrs';

        const proposedVal = document.getElementById('cnmBpProposedWorkloadVal');
        if (proposedVal && cap) proposedVal.textContent = (Math.round((cap.proposed_workload_minutes || 0) / 6) / 10) + ' hrs';

        const statusBadge = document.getElementById('cnmBpCapacityStatusBadge');
        const alertBox = document.getElementById('cnmBpOverCapacityAlert');
        if (cap && cap.is_over_capacity) {
            if (statusBadge) {
                statusBadge.className = 'cnm-bp-badge-overcapacity';
                statusBadge.textContent = `⚠️ Over Capacity by ${(Math.round(cap.capacity_shortfall_minutes / 6) / 10)}h`;
            }
            if (alertBox) {
                alertBox.style.display = 'block';
                const sfText = document.getElementById('cnmBpShortfallMinText');
                if (sfText) sfText.textContent = cap.capacity_shortfall_minutes;
            }
        } else {
            if (statusBadge) {
                statusBadge.className = 'cnm-bp-badge-ok';
                statusBadge.textContent = '✓ Within Study Capacity';
            }
            if (alertBox) alertBox.style.display = 'none';
        }

        const pubExec = document.getElementById('cnmBpPublishedExecVal');
        if (pubExec && comp) pubExec.textContent = comp.display_label || 'No tasks published yet';
    }

    // Publish Next 7 Days to Planner
    async function publishNext7Days() {
        const btn = document.getElementById('cnmBpPublishToPlannerBtn');
        const headerBtn = document.getElementById('cnmBpHeaderPublishBtn');
        [btn, headerBtn].forEach(b => { if (b) { b.disabled = true; b.textContent = 'Publishing...'; } });

        // Collect proposed tasks from DOM (respecting any inline date and duration edits)
        const taskRows = document.querySelectorAll('.cnm-bp-task-row');
        const tasks = (cachedBlueprintData.proposed_tasks_next_7_days || []).map(t => {
            const row = document.querySelector(`.cnm-bp-task-row[data-task-id="${t.task_id}"]`);
            if (row) {
                const durInput = row.querySelector('.cnm-bp-duration-input');
                if (durInput) t.estimated_minutes = parseInt(durInput.value, 10) || 60;
                const dateInput = row.querySelector('.cnm-bp-date-input');
                if (dateInput && dateInput.value) t.planned_date = dateInput.value;
            }
            return t;
        });

        try {
            const baseRev = cachedBlueprintData?.evidence_inputs?.planner_commitments?.revision || 0;
            const resp = await fetch('/wp-json/cnm-dashboard/v1/blueprint/publish', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({ 
                    student_id: studentId, 
                    tasks: tasks,
                    base_revision: baseRev 
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                if (data.conflict) {
                    showToast(data.message || data.error, true);
                    if (window.refreshBlueprintReadModel) window.refreshBlueprintReadModel();
                    return;
                }
                throw new Error(data.error || data.message || 'Failed to publish to planner');
            }

            showToast(`Success! ${data.published_count} task(s) added to Power Planner & Daily Missions.`);

            // Trigger global planner updated event for SPA synchronization
            window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                detail: { planner: data.planner || null }
            }));

            // Refresh blueprint
            window.refreshBlueprintReadModel();

        } catch (err) {
            console.error('[Blueprint Publish Error]', err);
            showToast(err.message || 'Error publishing to planner', true);
        } finally {
            [btn, headerBtn].forEach(b => {
                if (b) {
                    b.disabled = false;
                    b.textContent = '⚡ Add Next 7 Days to Planner';
                }
            });
        }
    }

    // Save Blueprint Draft (persisting edited dates & durations)
    async function saveBlueprintDraft() {
        const btn = document.getElementById('cnmBpSaveDraftBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

        const tasks = (cachedBlueprintData.proposed_tasks_next_7_days || []).map(t => {
            const row = document.querySelector(`.cnm-bp-task-row[data-task-id="${t.task_id}"]`);
            if (row) {
                const durInput = row.querySelector('.cnm-bp-duration-input');
                if (durInput) t.estimated_minutes = parseInt(durInput.value, 10) || 60;
                const dateInput = row.querySelector('.cnm-bp-date-input');
                if (dateInput && dateInput.value) t.planned_date = dateInput.value;
            }
            return t;
        });

        try {
            const resp = await fetch('/wp-json/cnm-dashboard/v1/blueprint/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({
                    student_id: studentId,
                    data: {
                        blueprint_id: cachedBlueprintData.meta?.blueprint_id || ('bp_' + studentId),
                        version: cachedBlueprintData.meta?.version || 1,
                        status: 'draft',
                        assumptions: cachedBlueprintData.assumptions || {},
                        proposed_tasks_next_7_days: tasks,
                        published_info: cachedBlueprintData.published_info || {}
                    }
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error(data.error || 'Failed to save blueprint draft');
            }
            cachedBlueprintData.proposed_tasks_next_7_days = tasks;
            showToast('Blueprint draft saved successfully.');
        } catch (err) {
            console.error('[Blueprint Save Error]', err);
            showToast(err.message || 'Error saving draft', true);
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '💾 Save Draft'; }
        }
    }

    // Modal Assumptions Handlers
    const modal = document.getElementById('cnmBpAssumptionsModal');
    const openBtn = document.getElementById('cnmBpOpenAssumptionsBtn');
    const sidebarEditBtn = document.getElementById('cnmBpSidebarEditBtn');
    const closeBtn = document.getElementById('cnmBpCloseModalBtn');
    const cancelBtn = document.getElementById('cnmBpModalCancelBtn');
    const saveRecalcBtn = document.getElementById('cnmBpModalSaveRecalcBtn');
    const bufferRange = document.getElementById('cnmBpInputBufferPct');
    const bufferDisplay = document.getElementById('cnmBpBufferPctDisplay');

    function openModal() { if (modal) modal.style.display = 'flex'; }
    function closeModal() { if (modal) modal.style.display = 'none'; }

    if (openBtn) openBtn.addEventListener('click', openModal);
    if (sidebarEditBtn) sidebarEditBtn.addEventListener('click', openModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

    if (bufferRange && bufferDisplay) {
        bufferRange.addEventListener('input', function() {
            bufferDisplay.textContent = this.value + '%';
        });
    }

    // Save & Recalculate Blueprint
    if (saveRecalcBtn) {
        saveRecalcBtn.addEventListener('click', async function() {
            saveRecalcBtn.disabled = true;
            saveRecalcBtn.textContent = 'Recalculating...';
            const modalErr = document.getElementById('cnmBpModalError');
            if (modalErr) modalErr.style.display = 'none';

            const startDate = document.getElementById('cnmBpInputStartDate')?.value || '';
            const examDate = document.getElementById('cnmBpInputExamDate')?.value || '';
            const exam = document.getElementById('cnmBpInputExam')?.value || 'JEE';
            const targetScore = parseInt(document.getElementById('cnmBpInputTargetScore')?.value, 10) || 650;
            const bufferPct = parseFloat(bufferRange?.value || 15);

            // Day availability inputs
            const availHours = {};
            document.querySelectorAll('.cnm-bp-day-avail-input').forEach(inp => {
                const day = inp.getAttribute('data-day');
                if (day) availHours[day] = parseFloat(inp.value) || 0;
            });

            // Unavailable dates
            const unavailStr = document.getElementById('cnmBpInputUnavailableDates')?.value || '';
            const unavailDates = unavailStr.split(',').map(s => s.trim()).filter(s => /^\d{4}-\d{2}-\d{2}$/.test(s));

            // Client-side date check
            if (examDate && startDate && examDate <= startDate) {
                if (modalErr) {
                    modalErr.textContent = 'Exam date must be after plan start date.';
                    modalErr.style.display = 'block';
                }
                saveRecalcBtn.disabled = false;
                saveRecalcBtn.textContent = 'Save & Recalculate Blueprint';
                return;
            }

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/blueprint/draft', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify({
                        student_id: studentId,
                        start_date: startDate,
                        exam_date: examDate || null,
                        target_exam: exam,
                        target_score: targetScore,
                        buffer_pct: bufferPct,
                        weekly_availability_hours: availHours,
                        unavailable_dates: unavailDates
                    })
                });
                const data = await resp.json();
                if (!resp.ok || !data.success) {
                    throw new Error(data.error || 'Failed to recalculate blueprint');
                }

                closeModal();
                showToast('Blueprint recalculated into a new reviewable draft.');
                window.location.reload(); // Clean re-render of full horizon and task rows

            } catch (err) {
                if (modalErr) {
                    modalErr.textContent = err.message || 'Error recalculating';
                    modalErr.style.display = 'block';
                }
            } finally {
                saveRecalcBtn.disabled = false;
                saveRecalcBtn.textContent = 'Save & Recalculate Blueprint';
            }
        });
    }

    // Attach publish & save buttons
    const publishBtn = document.getElementById('cnmBpPublishToPlannerBtn');
    if (publishBtn) publishBtn.addEventListener('click', publishNext7Days);

    const headerPublishBtn = document.getElementById('cnmBpHeaderPublishBtn');
    if (headerPublishBtn) headerPublishBtn.addEventListener('click', publishNext7Days);

    const saveDraftBtn = document.getElementById('cnmBpSaveDraftBtn');
    if (saveDraftBtn) saveDraftBtn.addEventListener('click', saveBlueprintDraft);

    const recalcDraftBtn = document.getElementById('cnmBpRecalculateDraftBtn');
    if (recalcDraftBtn) recalcDraftBtn.addEventListener('click', openModal);

    // Dynamic duration input edits live-update day allocation and capacity warning
    document.addEventListener('input', function(e) {
        if (e.target && e.target.classList.contains('cnm-bp-duration-input')) {
            const dayBlock = e.target.closest('.cnm-bp-day-block');
            if (dayBlock) {
                let daySum = 0;
                dayBlock.querySelectorAll('.cnm-bp-duration-input').forEach(inp => {
                    daySum += parseInt(inp.value, 10) || 0;
                });
                // Find day net capacity from cached data
                const dateKey = dayBlock.getAttribute('data-date');
                const dayMeta = cachedBlueprintData.capacity_summary?.daily_ledger?.find(d => d.date === dateKey);
                const netCap = dayMeta ? dayMeta.net_capacity_minutes : 240;
                if (daySum > netCap) {
                    dayBlock.classList.add('is-day-overcapacity');
                } else {
                    dayBlock.classList.remove('is-day-overcapacity');
                }
            }
        }
    });

    // Navigation and SPA page switch event listeners
    window.addEventListener('cnm:page:changed', function(e) {
        const targetId = e?.detail?.targetId || '';
        if (targetId === 'refocus-blueprint' || targetId === 'blueprint') {
            window.refreshBlueprintReadModel();
        }
    });

    window.addEventListener('cnm:planner-updated', function() {
        if (window.location.hash === '#refocus-blueprint') {
            window.refreshBlueprintReadModel();
        }
    });

    window.addEventListener('cnm:focus-block-completed', function() {
        if (window.location.hash === '#refocus-blueprint') {
            window.refreshBlueprintReadModel();
        }
    });

})();
</script>
