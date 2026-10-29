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
$currentViewerId = (int) get_current_user_id();
$isParentViewer = ($currentViewerId > 0 && $currentViewerId !== $studentId && !user_can($currentViewerId, 'manage_options'));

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
$revisionDiff     = $blueprintData['revision_diff'] ?? null;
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

$refocusHomeUrl   = site_url('/dashboard/refocus');
$rankSnapshotUrl  = site_url('/dashboard/refocus/rank-snapshot');
$weeklyPlannerUrl = site_url('/dashboard?refocus_tab=week#plan');
$todayWorkUrl     = site_url('/dashboard#today');
$weeklyNavLabel   = '3. Weekly Planner';
$todayNavLabel    = "Today’s Work";
if ($isParentViewer && $studentId > 0) {
    $refocusHomeUrl   = add_query_arg('student_id', $studentId, $refocusHomeUrl);
    $rankSnapshotUrl  = add_query_arg('student_id', $studentId, $rankSnapshotUrl);
    $weeklyPlannerUrl = add_query_arg('student_id', $studentId, site_url('/parent'));
    $todayWorkUrl     = add_query_arg('student_id', $studentId, site_url('/parent'));
    $weeklyNavLabel   = '3. Parent Plan View';
    $todayNavLabel    = 'Parent Portal';
}
?>

<div class="cnm-blueprint-wrapper" id="refocusBlueprintWrapper" data-is-parent-viewer="<?php echo $isParentViewer ? '1' : '0'; ?>">

    <!-- Connected REFOCUS Planning Journey Navigation -->
    <nav class="cnm-bp-journey-nav" id="cnmBpJourneyNav" aria-label="REFOCUS Assess &amp; Plan Journey">
        <div class="cnm-bp-journey-links">
            <a href="<?php echo esc_url($refocusHomeUrl); ?>" class="cnm-bp-journey-link" id="cnmBpNavRefocusHome">
                &larr; REFOCUS Overview
            </a>
            <span class="cnm-bp-journey-sep">/</span>
            <a href="<?php echo esc_url($rankSnapshotUrl); ?>" class="cnm-bp-journey-link" id="cnmBpNavRankSnapshot">
                1. Rank Snapshot
            </a>
            <span class="cnm-bp-journey-sep">&rarr;</span>
            <span class="cnm-bp-journey-pill-active" aria-current="page">
                2. 90-Day Blueprint
            </span>
            <span class="cnm-bp-journey-sep">&rarr;</span>
            <a href="<?php echo esc_url($weeklyPlannerUrl); ?>" class="cnm-bp-journey-link" id="cnmBpNavWeeklyPlanner" data-bp-downstream-nav="week">
                <?php echo esc_html($weeklyNavLabel); ?> &rarr;
            </a>
        </div>
        <div class="cnm-bp-journey-right">
            <?php if ($isParentViewer): ?>
                <span class="cnm-bp-readonly-pill" id="cnmBpParentReadOnlyBadge">Read-Only Parent View</span>
            <?php endif; ?>
            <a href="<?php echo esc_url($todayWorkUrl); ?>" class="cnm-bp-journey-link cnm-bp-journey-link-gold" id="cnmBpNavTodayWork" data-bp-downstream-nav="today">
                <?php echo esc_html($todayNavLabel); ?> &nearr;
            </a>
        </div>
    </nav>

    <!-- 1. Header Bar -->
    <div class="cnm-blueprint-header-bar">
        <div class="cnm-blueprint-title-block">
            <span class="cnm-op-eyebrow">REFOCUS • CAPACITY-BOUNDED ROADMAP</span>
            <div style="display: flex; align-items: center; gap: 12px; margin-top: 4px;">
                <div class="cnm-blueprint-icon-badge">📐</div>
                <div>
                    <h1 class="cnm-blueprint-main-title">90-Day Blueprint</h1>
                    <p class="cnm-blueprint-sub-title" id="cnmBpMainSubtitle">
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
                <span style="font-size: 10px; color: #9CA3AF;">Weekly Planner sync</span>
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

            <!-- Stale Badge + Retry -->
            <div class="cnm-op-meta-pill cnm-op-pill-stale" id="cnmBpStaleBadge" style="<?php echo $hasStaleSources ? 'display: inline-flex;' : 'display: none;'; ?> align-items: center; gap: 8px; border-color: rgba(239, 68, 68, 0.5); background: rgba(239, 68, 68, 0.12); color: #f87171;">
                <span class="cnm-op-pill-label" style="color: #f87171;">⚠️</span>
                <span class="cnm-op-pill-val" style="color: #fca5a5; font-weight: 600;">Source Unavailable</span>
                <button type="button" id="cnmBpRetryRefreshBtn" onclick="window.refreshBlueprintReadModel && window.refreshBlueprintReadModel()" style="background: rgba(239, 68, 68, 0.25); color: #fff; border: 1px solid rgba(239, 68, 68, 0.5); border-radius: 5px; padding: 2px 8px; font-size: 11px; font-weight: 700; cursor: pointer;">
                    Retry
                </button>
            </div>

            <?php if (!$isParentViewer): ?>
            <!-- Edit Assumptions CTA -->
            <button type="button" class="cnm-btn-secondary" id="cnmBpOpenAssumptionsBtn" style="padding: 8px 14px; font-size: 12.5px; border-radius: 8px; font-weight: 600; cursor: pointer;">
                ⚙️ Edit Assumptions
            </button>

            <!-- Primary Publish CTA -->
            <button type="button" class="cnm-btn-primary" id="cnmBpHeaderPublishBtn" style="padding: 8px 16px; font-size: 13px; border-radius: 8px; font-weight: 700; background: #D6AF36; color: #000; border: none; cursor: pointer;">
                ⚡ Add Next 7 Days to Planner
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Shortened Horizon Alert Banner (If exam precedes 90 days) -->
    <div class="cnm-bp-alert-banner" id="cnmBpShortenedAlert" style="<?php echo !empty($horizon['is_shortened']) ? 'display: flex;' : 'display: none;'; ?>">
        <span style="font-size: 18px;">⏳</span>
        <div>
            <strong>Shortened Planning Horizon:</strong>
            <span id="cnmBpShortenedReasonText"><?php echo esc_html($horizon['shortened_reason'] ?? ''); ?></span>
        </div>
    </div>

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
                        Buffer: <?php echo (float)($assumptions['buffer_pct'] ?? 15); ?>% (<?php echo esc_html($capacitySummary['buffer_hours'] ?? 0); ?>h margin) • Source: <?php echo esc_html($assumptions['availability_source'] ?? 'Default Planning Assumption'); ?>
                    </span>
                </div>

                <!-- Parameter 5: Dated Assessment Baseline -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Dated Assessment Baseline</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamBaselineVal">
                        <?php if (!empty($evidenceInputs['latest_assessment']['source_unavailable'])): ?>
                            <span style="color: #FCA5A5;">Source temporarily unavailable</span>
                        <?php elseif (!empty($evidenceInputs['latest_assessment']['has_test'])): ?>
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
                    <span class="cnm-param-label" id="cnmBpParamChaptersLabel">Chapter Preparation (<?php echo esc_html($evidenceInputs['chapter_grades']['origin_label'] ?? 'Student-Reported'); ?>)</span>
                    <div style="font-size: 12.5px; font-weight: 700; color: #E5E7EB; margin-top: 2px; line-height: 1.45;" id="cnmBpParamChaptersVal">
                        <?php if (!empty($evidenceInputs['chapter_grades']['source_unavailable'])): ?>
                            <span style="color: #FCA5A5;">Rank Snapshot source temporarily unavailable</span>
                        <?php else: ?>
                            <?php
                            $counts = $evidenceInputs['chapter_grades']['counts'] ?? ['A' => 0, 'B' => 0, 'C' => 0, 'N/A' => 0];
                            $unassessedCount = (int) ($evidenceInputs['chapter_grades']['unassessed_count'] ?? 0);
                            $displaySummary = $evidenceInputs['chapter_grades']['display_summary']
                                ?? "A: {$counts['A']} | B: {$counts['B']} | C: {$counts['C']} | N/A (Not started): {$counts['N/A']} | Unrated: {$unassessedCount}";
                            echo esc_html($displaySummary);
                            ?>
                        <?php endif; ?>
                    </div>
                    <span class="cnm-param-sub" id="cnmBpParamChaptersOriginSub">
                        Origin: <?php echo esc_html($evidenceInputs['chapter_grades']['origin_label'] ?? 'Student-Reported'); ?>. Grade A reflects reported familiarity, not proven mastery; explicit N/A means not started yet.
                    </span>
                    <a href="<?php echo esc_url($rankSnapshotUrl); ?>" id="cnmBpOpenRankSnapshotLink" style="color: #D6AF36; font-size: 11px; font-weight: 700; text-decoration: none; margin-top: 3px; display: inline-block;">
                        <?php echo $isParentViewer ? 'View Topic Ratings in Rank Snapshot &rarr;' : 'Update Topic Ratings in Rank Snapshot &rarr;'; ?>
                    </a>
                </div>

                <!-- Parameter 7: Existing Commitments in Planner -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Existing Planner Commitments</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamCommitmentsVal">
                        <?php if (!empty($evidenceInputs['planner_commitments']['source_unavailable'])): ?>
                            <span style="color: #FCA5A5;">Planner source temporarily unavailable</span>
                        <?php else: ?>
                            <?php echo esc_html($capacitySummary['existing_commitments_hours'] ?? 0); ?>h (<?php echo (int)($evidenceInputs['planner_commitments']['existing_blocks_next_7_days'] ?? 0); ?> manual tasks)
                        <?php endif; ?>
                    </div>
                    <span class="cnm-param-sub">
                        Deducted from available study hours to prevent overloading.
                    </span>
                </div>

                <!-- Parameter 8: Observed Study History -->
                <div class="cnm-param-box">
                    <span class="cnm-param-label">Observed Study History (7d)</span>
                    <div style="font-size: 13px; font-weight: 700; color: #E5E7EB; margin-top: 2px;" id="cnmBpParamObservedStudyVal">
                        <?php if (!empty($evidenceInputs['recorded_study']['source_unavailable'])): ?>
                            <span style="color: #FCA5A5;">Focus telemetry temporarily unavailable</span>
                        <?php else: ?>
                            <?php echo (float)($evidenceInputs['recorded_study']['timer_hours_last_7_days'] ?? 0); ?>h timer study logged
                        <?php endif; ?>
                    </div>
                    <span class="cnm-param-sub">
                        Telemetry evidence, not a hard upper limit on capacity.
                    </span>
                </div>

                <?php if (!$isParentViewer): ?>
                <!-- Edit Button in Sidebar Panel -->
                <button type="button" class="cnm-btn-secondary" id="cnmBpSidebarEditBtn" style="width: 100%; padding: 10px; font-size: 13px; font-weight: 600; cursor: pointer; border-radius: 8px;">
                    ✏️ Edit Assumptions & Availability
                </button>
                <?php endif; ?>

                <!-- Expandable Evidence Sources Drawer -->
                <details class="cnm-bp-details-drawer">
                    <summary class="cnm-bp-details-summary">
                        <span>🔍 Evidence Sources & Citation Status</span>
                        <span class="cnm-op-drawer-arrow">▼</span>
                    </summary>
                    <div class="cnm-bp-details-body">
                        <ul id="cnmBpSourceStatusList" style="margin: 0; padding-left: 16px; font-size: 11.5px; color: #9CA3AF; line-height: 1.6;">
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
            <div class="cnm-bp-warning-box" id="cnmBpUntimedWarning" style="<?php echo !empty($capacitySummary['untimed_warning']) ? 'display: flex;' : 'display: none;'; ?>">
                <span>⚠️</span>
                <span id="cnmBpUntimedWarningText"><?php echo esc_html($capacitySummary['untimed_warning'] ?? ''); ?></span>
            </div>

            <!-- Post-Publish Connected Handoff Banner -->
            <?php
            $hasPublishedTasks = !empty($taskComp['has_published_tasks']);
            $pubCount = (int) ($taskComp['published_tasks_count'] ?? 0);
            $pubThrough = $publishedInfo['published_through_date'] ?? null;
            ?>
            <div class="cnm-bp-handoff-banner" id="cnmBpPublishHandoffBanner" style="<?php echo $hasPublishedTasks ? 'display: flex;' : 'display: none;'; ?>">
                <div class="cnm-bp-handoff-copy">
                    <span class="cnm-bp-handoff-badge">✓ Connected to Weekly Planner</span>
                    <div class="cnm-bp-handoff-summary" id="cnmBpPublishHandoffSummary">
                        <?php
                        echo esc_html($pubCount . ' Blueprint task(s) synced into your canonical Weekly Planner' . ($pubThrough ? " (through {$pubThrough})" : '') . '.');
                        ?>
                    </div>
                </div>
                <div class="cnm-bp-handoff-actions">
                    <a href="<?php echo esc_url($weeklyPlannerUrl); ?>" class="cnm-bp-handoff-btn cnm-bp-handoff-btn-primary" id="cnmBpHandoffWeeklyPlannerLink" data-bp-downstream-nav="week">
                        Open Weekly Planner &rarr;
                    </a>
                    <a href="<?php echo esc_url($todayWorkUrl); ?>" class="cnm-bp-handoff-btn" id="cnmBpHandoffTodayLink" data-bp-downstream-nav="today">
                        Open Today&rsquo;s Work &rarr;
                    </a>
                    <a href="<?php echo esc_url($refocusHomeUrl); ?>" class="cnm-bp-handoff-btn" id="cnmBpHandoffOverviewLink">
                        REFOCUS Overview
                    </a>
                </div>
            </div>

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
                            Capacity-bounded daily study blocks ready to be added into your Weekly Planner &amp; Today&rsquo;s Work.
                        </p>
                    </div>
                    <?php if (!$isParentViewer): ?>
                    <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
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
                    <?php endif; ?>
                </div>

                <!-- Recalculation Revision Diff Banner -->
                <?php
                $hasRevisionDiff = is_array($revisionDiff);
                $diffAddCount  = $hasRevisionDiff ? count($revisionDiff['additions'] ?? []) : 0;
                $diffRemCount  = $hasRevisionDiff ? count($revisionDiff['removals'] ?? []) : 0;
                $diffMoveCount = $hasRevisionDiff ? count($revisionDiff['moves'] ?? []) : 0;
                $diffPastTasks = $hasRevisionDiff ? ($revisionDiff['uncompleted_past_tasks'] ?? []) : [];
                $diffPresComp  = $hasRevisionDiff ? (int) ($revisionDiff['preserved_completed_count'] ?? 0) : 0;
                $diffPresMan   = $hasRevisionDiff ? (int) ($revisionDiff['preserved_manual_count'] ?? 0) : 0;
                ?>
                <div class="cnm-bp-revision-diff-banner" id="cnmBpRevisionDiffBanner" style="<?php echo $hasRevisionDiff ? 'display: block;' : 'display: none;'; ?>">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <strong style="color: #D6AF36; font-size: 12.5px;" id="cnmBpRevisionDiffHeading">
                            🔄 Recalculated Draft v<?php echo (int) ($meta['version'] ?? 1); ?> — Review Changes Before Publishing
                        </strong>
                        <span style="font-size: 11px; color: #9CA3AF;" id="cnmBpRevisionDiffPreserved">
                            ✓ <?php echo $diffPresComp; ?> completed preserved &middot; 🔒 <?php echo $diffPresMan; ?> manual commitments preserved
                        </span>
                    </div>
                    <div style="margin-top: 6px; font-size: 12px; color: #E5E7EB;" id="cnmBpRevisionDiffCounts">
                        +<?php echo $diffAddCount; ?> added &middot; &minus;<?php echo $diffRemCount; ?> removed &middot; &#8644; <?php echo $diffMoveCount; ?> rescheduled/adjusted
                    </div>
                    <div id="cnmBpRevisionDiffPastNotice" style="<?php echo !empty($diffPastTasks) ? 'display: block;' : 'display: none;'; ?> margin-top: 6px; font-size: 11.5px; color: #FCD34D;">
                        ⚠️ <?php echo count($diffPastTasks); ?> unfinished past task(s) kept visible honestly in history &mdash; never silently rolled forward to inflate this week&rsquo;s capacity.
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
                                                <input type="date" class="cnm-bp-date-input" value="<?php echo esc_attr($task['planned_date'] ?? $dt); ?>" data-task-id="<?php echo esc_attr($task['task_id']); ?>" <?php echo $isParentViewer ? 'disabled' : ''; ?> style="padding: 4px 6px; background: #141414; border: 1px solid #2B2B2B; border-radius: 4px; color: #FFF; font-size: 11.5px;" />
                                            </div>
                                            <div class="cnm-bp-duration-control" style="display: flex; align-items: center; gap: 4px;">
                                                <input type="number" class="cnm-bp-duration-input" min="15" max="240" step="15" value="<?php echo (int)($task['estimated_minutes'] ?? 60); ?>" data-task-id="<?php echo esc_attr($task['task_id']); ?>" <?php echo $isParentViewer ? 'disabled' : ''; ?> />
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
                <div class="cnm-bp-unscheduled-box" id="cnmBpUnscheduledBox" style="<?php echo !empty($capacitySummary['unscheduled_tasks']) ? 'display: block;' : 'display: none;'; ?> margin-top: 14px; padding: 12px; background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.15); border-radius: 8px;">
                    <div style="font-size: 12.5px; font-weight: 700; color: #F59E0B; margin-bottom: 6px;">
                        📌 Unscheduled Priority Topics (Postponed due to 7-day capacity bounds):
                    </div>
                    <ul id="cnmBpUnscheduledList" style="margin: 0; padding-left: 18px; font-size: 11.5px; color: #9CA3AF;">
                        <?php foreach (($capacitySummary['unscheduled_tasks'] ?? []) as $uTask): ?>
                            <li>
                                <strong><?php echo esc_html($uTask['subject']); ?>:</strong> <?php echo esc_html($uTask['chapter']); ?> (<?php echo esc_html($uTask['task_type']); ?>) — <?php echo esc_html($uTask['reason_unscheduled']); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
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
                            <ul class="cnm-op-drawer-list" id="cnmBpLedgerCitationsList">
                                <?php foreach (($evidenceLedger['source_citations'] ?? []) as $cite): ?>
                                    <li><strong><?php echo esc_html($cite['name']); ?>:</strong> <?php echo esc_html($cite['source']); ?> (<?php echo esc_html($cite['status']); ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <div>
                            <h4 class="cnm-op-drawer-subtitle">Planning Integrity Guarantees</h4>
                            <ul class="cnm-op-drawer-list" id="cnmBpLedgerGuaranteesList">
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

.cnm-bp-journey-nav {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    padding: 10px 16px;
    margin-bottom: 14px;
    font-size: 12px;
}

.cnm-bp-journey-links,
.cnm-bp-journey-right {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.cnm-bp-journey-link {
    color: #9CA3AF;
    text-decoration: none;
    font-weight: 600;
    padding: 4px 8px;
    border-radius: 6px;
    transition: color 0.15s ease, background 0.15s ease;
}

.cnm-bp-journey-link:hover {
    color: #FFF;
    background: rgba(255, 255, 255, 0.05);
}

.cnm-bp-journey-link-gold {
    color: #D6AF36;
}

.cnm-bp-journey-sep {
    color: #4B5563;
    font-size: 11px;
}

.cnm-bp-journey-pill-active {
    background: rgba(214, 175, 54, 0.14);
    border: 1px solid rgba(214, 175, 54, 0.35);
    color: #D6AF36;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 6px;
}

.cnm-bp-readonly-pill {
    background: rgba(214, 175, 54, 0.12);
    border: 1px solid rgba(214, 175, 54, 0.35);
    color: #FCD34D;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
}

.cnm-bp-handoff-banner {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    background: rgba(16, 185, 129, 0.08);
    border: 1px solid rgba(16, 185, 129, 0.32);
    border-radius: 10px;
    padding: 12px 16px;
    margin-bottom: 18px;
}

.cnm-bp-handoff-copy {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.cnm-bp-handoff-badge {
    font-size: 10.5px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #34D399;
}

.cnm-bp-handoff-summary {
    font-size: 12.5px;
    color: #E5E7EB;
    font-weight: 600;
}

.cnm-bp-handoff-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.cnm-bp-handoff-btn {
    display: inline-flex;
    align-items: center;
    text-decoration: none;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    background: #141414;
    border: 1px solid #2B2B2B;
    color: #E5E7EB;
}

.cnm-bp-handoff-btn:hover {
    border-color: #D6AF36;
    color: #FFF;
}

.cnm-bp-handoff-btn-primary {
    background: #D6AF36;
    border-color: #D6AF36;
    color: #000;
}

.cnm-bp-handoff-btn-primary:hover {
    color: #000;
    opacity: 0.92;
}

.cnm-bp-revision-diff-banner {
    margin-top: 14px;
    padding: 12px 14px;
    background: rgba(214, 175, 54, 0.08);
    border: 1px solid rgba(214, 175, 54, 0.35);
    border-radius: 8px;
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
    const isParentViewer = <?php echo $isParentViewer ? 'true' : 'false'; ?>;
    const restNonce = (typeof wpApiSettings !== 'undefined' && wpApiSettings.nonce) ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
    let cachedBlueprintData = <?php echo json_encode($blueprintData); ?>;
    let isRefreshing = false;
    let refreshQueued = false;
    let plannerMutatedSinceLoad = false;

    function escHtml(val) {
        const str = String(val === null || val === undefined ? '' : val);
        return str
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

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
                renderBlueprint(cachedBlueprintData, data.blueprint.revision_diff || null);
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

    // Complete In-Place Blueprint DOM Re-Render (no full-page reload required)
    function renderBlueprint(bp, explicitRevisionDiff) {
        if (!bp) return;

        const meta = bp.meta || {};
        const assump = bp.assumptions || {};
        const ev = bp.evidence_inputs || {};
        const cal = bp.progress?.calendar_position;
        const comp = bp.progress?.task_completion;
        const horiz = bp.horizon || {};
        const cap = bp.capacity_summary || {};
        const pubInfo = bp.published_info || {};
        const revDiff = (explicitRevisionDiff !== undefined) ? explicitRevisionDiff : (bp.revision_diff || null);
        const wkRev = bp.weekly_review || {};
        const ledger = bp.evidence_ledger || {};

        // 1. Header & Stale Badge
        const subTitle = document.getElementById('cnmBpMainSubtitle');
        if (subTitle && assump.target_exam) {
            subTitle.textContent = `Strategic execution roadmap for ${assump.target_exam}: capacity-bounded weekly tasks, milestone tracking, and weekly reviews.`;
        }

        const dayVal = document.getElementById('cnmBpExecutionDayVal');
        if (dayVal && cal) dayVal.textContent = cal.display || 'Day 1 / 90';

        const todayLbl = document.getElementById('cnmBpTodayDateLabel');
        if (todayLbl && meta.today_date) todayLbl.textContent = meta.today_date;

        const taskProgVal = document.getElementById('cnmBpTaskProgressVal');
        if (taskProgVal && comp) taskProgVal.textContent = comp.display_label || 'No tasks published yet';

        const horizVal = document.getElementById('cnmBpHorizonVal');
        if (horizVal) horizVal.textContent = (horiz.total_days || 90) + ' Days';

        const horizDates = document.getElementById('cnmBpHorizonDates');
        if (horizDates) horizDates.textContent = (horiz.start_date || '') + ' to ' + (horiz.end_date || '');

        const staleBadge = document.getElementById('cnmBpStaleBadge');
        if (staleBadge) {
            staleBadge.style.display = meta.has_unavailable_sources ? 'inline-flex' : 'none';
        }

        const shortenedAlert = document.getElementById('cnmBpShortenedAlert');
        const shortenedReason = document.getElementById('cnmBpShortenedReasonText');
        if (shortenedAlert) {
            shortenedAlert.style.display = horiz.is_shortened ? 'flex' : 'none';
        }
        if (shortenedReason) {
            shortenedReason.textContent = horiz.shortened_reason || '';
        }

        // 2. Left Sidebar Planning Assumptions & Evidence
        const examVal = document.getElementById('cnmBpParamExamVal');
        if (examVal) examVal.textContent = (assump.target_exam || 'JEE') + ' Aspirant Track';

        const classSub = document.getElementById('cnmBpParamClassSub');
        if (classSub) classSub.textContent = `${assump.class_level || 'Class 12'} • Source: ${ev.target_exam?.source || 'Profile'}`;

        const scoreVal = document.getElementById('cnmBpParamTargetScoreVal');
        if (scoreVal) scoreVal.textContent = assump.target_score_label || `${assump.target_score || 210} / ${assump.max_score || 300} (Student Goal)`;

        const datesVal = document.getElementById('cnmBpParamDatesVal');
        if (datesVal) datesVal.textContent = 'Start: ' + (assump.start_date || '');

        const examDateSub = document.getElementById('cnmBpParamExamDateSub');
        if (examDateSub) {
            examDateSub.textContent = assump.exam_date
                ? `Exam: ${assump.exam_date} (Source: ${ev.exam_date?.source || 'Goal'})`
                : 'Exam Date: Not specified (Default 90-day window applied)';
        }

        const availVal = document.getElementById('cnmBpParamAvailVal');
        if (availVal) availVal.textContent = (cap.declared_available_hours ?? 0) + ' hrs / week';

        const bufSub = document.getElementById('cnmBpParamBufferSub');
        if (bufSub) {
            bufSub.textContent = `Buffer: ${assump.buffer_pct ?? 15}% (${cap.buffer_hours ?? 0}h margin) • Source: ${assump.availability_source || 'Default Planning Assumption'}`;
        }

        const baseVal = document.getElementById('cnmBpParamBaselineVal');
        if (baseVal) {
            if (ev.latest_assessment?.source_unavailable) {
                baseVal.innerHTML = '<span style="color: #FCA5A5;">Source temporarily unavailable</span>';
            } else if (ev.latest_assessment?.has_test && ev.latest_assessment?.test) {
                baseVal.textContent = `${ev.latest_assessment.test.score_percentage}% • ${ev.latest_assessment.test.test_name}`;
            } else {
                baseVal.innerHTML = '<span style="color: #9CA3AF;">Sparse baseline (Diagnostic tasks included)</span>';
            }
        }
        const baseSub = document.getElementById('cnmBpParamBaselineSub');
        if (baseSub) baseSub.textContent = 'Source: ' + (ev.latest_assessment?.source || 'No assessments');

        const chapLbl = document.getElementById('cnmBpParamChaptersLabel');
        if (chapLbl) chapLbl.textContent = `Chapter Preparation (${ev.chapter_grades?.origin_label || 'Student-Reported'})`;

        const chapVal = document.getElementById('cnmBpParamChaptersVal');
        if (chapVal) {
            if (ev.chapter_grades?.source_unavailable) {
                chapVal.innerHTML = '<span style="color: #FCA5A5;">Rank Snapshot source temporarily unavailable</span>';
            } else {
                const counts = ev.chapter_grades?.counts || { A: 0, B: 0, C: 0, 'N/A': 0 };
                const unrated = ev.chapter_grades?.unassessed_count ?? 0;
                chapVal.textContent = ev.chapter_grades?.display_summary
                    || `A: ${counts.A || 0} | B: ${counts.B || 0} | C: ${counts.C || 0} | N/A (Not started): ${counts['N/A'] || 0} | Unrated: ${unrated}`;
            }
        }

        const commitVal = document.getElementById('cnmBpParamCommitmentsVal');
        if (commitVal) {
            if (ev.planner_commitments?.source_unavailable) {
                commitVal.innerHTML = '<span style="color: #FCA5A5;">Planner source temporarily unavailable</span>';
            } else {
                commitVal.textContent = `${cap.existing_commitments_hours ?? 0}h (${ev.planner_commitments?.existing_blocks_next_7_days ?? 0} manual tasks)`;
            }
        }

        const obsVal = document.getElementById('cnmBpParamObservedStudyVal');
        if (obsVal) {
            if (ev.recorded_study?.source_unavailable) {
                obsVal.innerHTML = '<span style="color: #FCA5A5;">Focus telemetry temporarily unavailable</span>';
            } else {
                obsVal.textContent = `${ev.recorded_study?.timer_hours_last_7_days ?? 0}h timer study logged`;
            }
        }

        const srcStatusList = document.getElementById('cnmBpSourceStatusList');
        if (srcStatusList && meta.source_status) {
            srcStatusList.innerHTML = Object.keys(meta.source_status).map(k => {
                const st = meta.source_status[k]?.status || 'unknown';
                const col = st === 'available' ? '#10B981' : '#EF4444';
                return `<li><strong>${escHtml(k)}:</strong> <span style="color: ${col};">${escHtml(st)}</span></li>`;
            }).join('');
        }

        // 3. Top Stat Strip & Capacity Alerts
        const phases = horiz.phases || [];
        if (phases.length > 0) {
            const pTitle = document.getElementById('cnmBpActivePhaseTitle');
            const pDates = document.getElementById('cnmBpActivePhaseDates');
            if (pTitle) pTitle.textContent = `Phase ${phases[0].phase_num}: ${phases[0].name}`;
            if (pDates) pDates.textContent = `${phases[0].start_date || ''} to ${phases[0].end_date || ''}`;
        }

        const netCapVal = document.getElementById('cnmBpNetCapacityVal');
        if (netCapVal) netCapVal.textContent = (cap.net_capacity_hours ?? 0) + ' hrs';

        const capSub = document.getElementById('cnmBpCapacitySub');
        if (capSub) {
            capSub.textContent = `Declared ${cap.declared_available_hours ?? 0}h − ${assump.buffer_pct ?? 15}% buffer − commitments`;
        }

        const proposedVal = document.getElementById('cnmBpProposedWorkloadVal');
        if (proposedVal) proposedVal.textContent = (Math.round((cap.proposed_workload_minutes || 0) / 6) / 10) + ' hrs';

        const statusBadge = document.getElementById('cnmBpCapacityStatusBadge');
        const alertBox = document.getElementById('cnmBpOverCapacityAlert');
        if (cap.is_over_capacity) {
            if (statusBadge) {
                statusBadge.className = 'cnm-bp-badge-overcapacity';
                statusBadge.textContent = `⚠️ Over Capacity by ${(Math.round((cap.capacity_shortfall_minutes || 0) / 6) / 10)}h`;
            }
            if (alertBox) {
                alertBox.style.display = 'block';
                const sfText = document.getElementById('cnmBpShortfallMinText');
                if (sfText) sfText.textContent = cap.capacity_shortfall_minutes || 0;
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

        const untimedBox = document.getElementById('cnmBpUntimedWarning');
        const untimedTxt = document.getElementById('cnmBpUntimedWarningText');
        if (untimedBox) untimedBox.style.display = cap.untimed_warning ? 'flex' : 'none';
        if (untimedTxt) untimedTxt.textContent = cap.untimed_warning || '';

        // 4. Post-Publish Connected Handoff Banner
        const handoffBanner = document.getElementById('cnmBpPublishHandoffBanner');
        const handoffSummary = document.getElementById('cnmBpPublishHandoffSummary');
        if (handoffBanner) {
            const hasPub = Boolean(comp && comp.has_published_tasks);
            handoffBanner.style.display = hasPub ? 'flex' : 'none';
            if (hasPub && handoffSummary) {
                const cnt = comp.published_tasks_count || 0;
                const through = pubInfo.published_through_date ? ` (through ${pubInfo.published_through_date})` : '';
                handoffSummary.textContent = `${cnt} Blueprint task(s) synced into your canonical Weekly Planner${through}.`;
            }
        }

        // 5. 3-Phase Roadmap Cards
        const phasesGrid = document.getElementById('cnmBpPhasesGrid');
        if (phasesGrid && Array.isArray(phases)) {
            const calPct = cal?.percent ?? 0;
            phasesGrid.innerHTML = phases.map(ph => `
                <div class="cnm-phase-card">
                    <div class="cnm-phase-header">
                        <span class="cnm-phase-tag">Phase ${escHtml(ph.phase_num)} (${escHtml(ph.days_count)} Days)</span>
                        <span class="cnm-phase-badge status-inprogress">Active Track</span>
                    </div>
                    <h4 class="cnm-phase-title" style="color: #D6AF36;">${escHtml(ph.name)}</h4>
                    <div style="font-size: 11.5px; color: #E5E7EB; font-weight: 600;">
                        📅 ${escHtml(ph.start_date)} to ${escHtml(ph.end_date)}
                    </div>
                    <p class="cnm-phase-desc">${escHtml(ph.description)}</p>
                    <div class="cnm-phase-circle-wrap">
                        <div class="cnm-phase-circle">
                            <span>${ph.phase_num === 1 ? escHtml(calPct) + '%' : '0%'}</span>
                        </div>
                        <span style="font-size: 11px; color: #9CA3AF;">Calendar Progress</span>
                    </div>
                </div>
            `).join('');
        }

        // 6. Recalculation Revision Diff Banner
        const diffBanner = document.getElementById('cnmBpRevisionDiffBanner');
        if (diffBanner) {
            if (revDiff && typeof revDiff === 'object') {
                diffBanner.style.display = 'block';
                const heading = document.getElementById('cnmBpRevisionDiffHeading');
                const pres = document.getElementById('cnmBpRevisionDiffPreserved');
                const countsEl = document.getElementById('cnmBpRevisionDiffCounts');
                const pastEl = document.getElementById('cnmBpRevisionDiffPastNotice');
                if (heading) {
                    heading.textContent = `🔄 Recalculated Draft v${meta.version || 1} — Review Changes Before Publishing`;
                }
                if (pres) {
                    pres.textContent = `✓ ${revDiff.preserved_completed_count || 0} completed preserved · 🔒 ${revDiff.preserved_manual_count || 0} manual commitments preserved`;
                }
                if (countsEl) {
                    const addLen = Array.isArray(revDiff.additions) ? revDiff.additions.length : 0;
                    const remLen = Array.isArray(revDiff.removals) ? revDiff.removals.length : 0;
                    const movLen = Array.isArray(revDiff.moves) ? revDiff.moves.length : 0;
                    countsEl.textContent = `+${addLen} added · −${remLen} removed · ⇄ ${movLen} rescheduled/adjusted`;
                }
                if (pastEl) {
                    const pastLen = Array.isArray(revDiff.uncompleted_past_tasks) ? revDiff.uncompleted_past_tasks.length : 0;
                    pastEl.style.display = pastLen > 0 ? 'block' : 'none';
                    if (pastLen > 0) {
                        pastEl.textContent = `⚠️ ${pastLen} unfinished past task(s) kept visible honestly in history — never silently rolled forward to inflate this week's capacity.`;
                    }
                }
            } else {
                diffBanner.style.display = 'none';
            }
        }

        // 7. Proposed Next 7 Days Tasks Container & Unscheduled Box
        const tasksContainer = document.getElementById('cnmBpTasksContainer');
        const proposedTasks = Array.isArray(bp.proposed_tasks_next_7_days) ? bp.proposed_tasks_next_7_days : [];
        const dailyLedger = Array.isArray(cap.daily_ledger) ? cap.daily_ledger : [];
        if (tasksContainer) {
            if (proposedTasks.length === 0) {
                tasksContainer.innerHTML = `
                    <div class="cnm-radar-empty-state-card">
                        <span class="cnm-radar-empty-icon">📅</span>
                        <p class="cnm-radar-empty-title">No proposed tasks generated for the current window.</p>
                        <p class="cnm-radar-empty-subtitle">Click "Recalculate Draft" to evaluate your availability and generate fresh capacity-bounded tasks.</p>
                    </div>
                `;
            } else {
                const tasksByDate = {};
                proposedTasks.forEach(pt => {
                    const dt = pt.planned_date || 'unscheduled';
                    if (!tasksByDate[dt]) tasksByDate[dt] = [];
                    tasksByDate[dt].push(pt);
                });
                const disabledAttr = isParentViewer ? 'disabled' : '';
                tasksContainer.innerHTML = dailyLedger.map(dc => {
                    const dt = dc.date;
                    const dayTasks = tasksByDate[dt] || [];
                    const dayAllocatedMin = dayTasks.reduce((acc, t) => acc + (parseInt(t.estimated_minutes, 10) || 60), 0);
                    const dayOver = dayAllocatedMin > (dc.net_capacity_minutes || 0);
                    const allocHrs = Math.round(dayAllocatedMin / 6) / 10;
                    const overSuffix = dayOver ? ` (Over by ${dayAllocatedMin - (dc.net_capacity_minutes || 0)}m)` : '';

                    const rowsHtml = dayTasks.length === 0
                        ? `<div style="font-size: 12px; color: #6B7280; padding: 10px; font-style: italic;">No tasks scheduled for this day (Capacity available: ${escHtml(dc.net_capacity_hours)}h).</div>`
                        : dayTasks.map(task => {
                            const subjClass = String(task.subject || 'general').toLowerCase().replace(/[^a-z0-9_-]/g, '');
                            return `
                                <div class="cnm-bp-task-row" data-task-id="${escHtml(task.task_id)}">
                                    <div class="cnm-bp-task-col-subject">
                                        <span class="cnm-bp-subj-badge badge-${subjClass}">${escHtml(task.subject)}</span>
                                        <span class="cnm-bp-type-badge">${escHtml(task.task_type)}</span>
                                        <span class="cnm-bp-slot-badge">${escHtml(task.slot)}</span>
                                    </div>
                                    <div class="cnm-bp-task-col-info">
                                        <div class="cnm-bp-task-chapter">${escHtml(task.chapter)}</div>
                                        <div class="cnm-bp-task-objective">🎯 ${escHtml(task.objective)}</div>
                                        <div class="cnm-bp-task-criterion">✓ Criterion: ${escHtml(task.completion_criterion)}</div>
                                        <div class="cnm-bp-task-reason">💡 ${escHtml(task.priority_reason)}</div>
                                    </div>
                                    <div class="cnm-bp-task-col-actions" style="display: flex; gap: 8px; align-items: center;">
                                        <div class="cnm-bp-date-control" style="display: flex; align-items: center; gap: 4px;">
                                            <input type="date" class="cnm-bp-date-input" value="${escHtml(task.planned_date || dt)}" data-task-id="${escHtml(task.task_id)}" ${disabledAttr} style="padding: 4px 6px; background: #141414; border: 1px solid #2B2B2B; border-radius: 4px; color: #FFF; font-size: 11.5px;" />
                                        </div>
                                        <div class="cnm-bp-duration-control" style="display: flex; align-items: center; gap: 4px;">
                                            <input type="number" class="cnm-bp-duration-input" min="15" max="240" step="15" value="${parseInt(task.estimated_minutes, 10) || 60}" data-task-id="${escHtml(task.task_id)}" ${disabledAttr} />
                                            <span style="font-size: 11px; color: #9CA3AF;">min</span>
                                        </div>
                                    </div>
                                </div>
                            `;
                        }).join('');

                    return `
                        <div class="cnm-bp-day-block ${dayOver ? 'is-day-overcapacity' : ''}" data-date="${escHtml(dt)}">
                            <div class="cnm-bp-day-header">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span class="cnm-bp-day-title">${escHtml(dc.day_name)}, ${escHtml(dt)}</span>
                                    <span class="cnm-bp-day-cap-badge ${dayOver ? 'badge-danger' : 'badge-neutral'}">
                                        Net Capacity: ${escHtml(dc.net_capacity_hours)}h
                                    </span>
                                </div>
                                <div style="font-size: 11.5px; color: ${dayOver ? '#EF4444' : '#9CA3AF'}; font-weight: 600;">
                                    Allocated: ${allocHrs}h / ${escHtml(dc.net_capacity_hours)}h${escHtml(overSuffix)}
                                </div>
                            </div>
                            <div class="cnm-bp-day-task-list">${rowsHtml}</div>
                        </div>
                    `;
                }).join('');
            }
        }

        const unschBox = document.getElementById('cnmBpUnscheduledBox');
        const unschList = document.getElementById('cnmBpUnscheduledList');
        const unscheduled = Array.isArray(cap.unscheduled_tasks) ? cap.unscheduled_tasks : [];
        if (unschBox) {
            unschBox.style.display = unscheduled.length > 0 ? 'block' : 'none';
        }
        if (unschList) {
            unschList.innerHTML = unscheduled.map(u =>
                `<li><strong>${escHtml(u.subject)}:</strong> ${escHtml(u.chapter)} (${escHtml(u.task_type)}) — ${escHtml(u.reason_unscheduled)}</li>`
            ).join('');
        }

        // 8. 13-Week Milestones Grid
        const milestonesGrid = document.getElementById('cnmBpMilestonesGrid');
        if (milestonesGrid && Array.isArray(bp.weekly_milestones)) {
            milestonesGrid.innerHTML = bp.weekly_milestones.map(m => `
                <div class="cnm-bp-milestone-card ${m.week_number === 1 ? 'is-active-week' : ''}">
                    <div class="cnm-bp-milestone-header">
                        <span class="cnm-bp-week-tag">Week ${escHtml(m.week_number)} (${escHtml(m.days_count)} days)</span>
                        <span class="cnm-bp-phase-tag phase-${escHtml(m.phase_num)}">Phase ${escHtml(m.phase_num)}</span>
                    </div>
                    <div class="cnm-bp-milestone-dates">📅 ${escHtml(m.start_date)} to ${escHtml(m.end_date)}</div>
                    <div class="cnm-bp-milestone-title">${escHtml(m.milestone_title)}</div>
                    <div class="cnm-bp-milestone-outcome">🎯 ${escHtml(m.outcome)}</div>
                    <div class="cnm-bp-milestone-footer">
                        <span>Target: ${escHtml(m.target_hours)}h</span>
                        <span style="color: ${m.status === 'active' ? '#D6AF36' : '#6B7280'}; font-weight: 600;">
                            ${m.status === 'active' ? '● In Progress' : 'Milestone Draft'}
                        </span>
                    </div>
                </div>
            `).join('');
        }

        // 9. Weekly Execution Review
        const revPlanned = document.getElementById('cnmBpReviewPlannedHrs');
        if (revPlanned) revPlanned.innerHTML = `${escHtml(wkRev.planned_weekly_hours ?? 0)}<span class="cnm-op-stat-unit">h</span>`;

        const revRecorded = document.getElementById('cnmBpReviewRecordedHrs');
        if (revRecorded) revRecorded.innerHTML = `${escHtml(wkRev.recorded_weekly_hours ?? 0)}<span class="cnm-op-stat-unit">h</span>`;

        const revFid = document.getElementById('cnmBpReviewFidelity');
        if (revFid) revFid.innerHTML = `${escHtml(wkRev.execution_ratio ?? 0)}<span class="cnm-op-stat-unit">%</span>`;

        const revTasks = document.getElementById('cnmBpReviewTasks');
        if (revTasks) revTasks.textContent = String(wkRev.published_tasks_count ?? 0);

        // 10. Evidence Ledger Citations
        const citeList = document.getElementById('cnmBpLedgerCitationsList');
        if (citeList && Array.isArray(ledger.source_citations)) {
            citeList.innerHTML = ledger.source_citations.map(c =>
                `<li><strong>${escHtml(c.name)}:</strong> ${escHtml(c.source)} (${escHtml(c.status)})</li>`
            ).join('');
        }

        // 11. Sync Modal Inputs with Latest Assumptions
        const inStart = document.getElementById('cnmBpInputStartDate');
        if (inStart && assump.start_date) inStart.value = assump.start_date;
        const inExamDate = document.getElementById('cnmBpInputExamDate');
        if (inExamDate) inExamDate.value = assump.exam_date || '';
        const inExam = document.getElementById('cnmBpInputExam');
        if (inExam && assump.target_exam) inExam.value = assump.target_exam;
        const inScore = document.getElementById('cnmBpInputTargetScore');
        if (inScore && assump.target_score) {
            inScore.max = String(assump.max_score || (assump.target_exam === 'NEET' ? 720 : 300));
            inScore.value = String(assump.target_score);
        }
        if (assump.weekly_availability_hours && typeof assump.weekly_availability_hours === 'object') {
            document.querySelectorAll('.cnm-bp-day-avail-input').forEach(inp => {
                const day = inp.getAttribute('data-day');
                if (day && assump.weekly_availability_hours[day] !== undefined) {
                    inp.value = String(assump.weekly_availability_hours[day]);
                }
            });
        }
    }

    // Publish Next 7 Days to Planner
    async function publishNext7Days() {
        if (isParentViewer) return;
        const btn = document.getElementById('cnmBpPublishToPlannerBtn');
        const headerBtn = document.getElementById('cnmBpHeaderPublishBtn');
        [btn, headerBtn].forEach(b => { if (b) { b.disabled = true; b.textContent = 'Publishing...'; } });

        // Collect proposed tasks from DOM (respecting any inline date and duration edits)
        const tasks = (cachedBlueprintData.proposed_tasks_next_7_days || []).map(t => {
            const copy = Object.assign({}, t);
            const row = document.querySelector(`.cnm-bp-task-row[data-task-id="${t.task_id}"]`);
            if (row) {
                const durInput = row.querySelector('.cnm-bp-duration-input');
                if (durInput) copy.estimated_minutes = parseInt(durInput.value, 10) || 60;
                const dateInput = row.querySelector('.cnm-bp-date-input');
                if (dateInput && dateInput.value) copy.planned_date = dateInput.value;
            }
            return copy;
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

            plannerMutatedSinceLoad = true;
            showToast(`Success! ${data.published_count} task(s) synced to Weekly Planner & Today's Work.`);

            // Trigger global planner updated event for SPA synchronization
            window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                detail: { planner: data.planner || null }
            }));

            if (data.blueprint) {
                cachedBlueprintData = data.blueprint;
                renderBlueprint(cachedBlueprintData, data.blueprint.revision_diff || null);
            } else {
                window.refreshBlueprintReadModel();
            }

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
        if (isParentViewer) return;
        const btn = document.getElementById('cnmBpSaveDraftBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }

        const tasks = (cachedBlueprintData.proposed_tasks_next_7_days || []).map(t => {
            const copy = Object.assign({}, t);
            const row = document.querySelector(`.cnm-bp-task-row[data-task-id="${t.task_id}"]`);
            if (row) {
                const durInput = row.querySelector('.cnm-bp-duration-input');
                if (durInput) copy.estimated_minutes = parseInt(durInput.value, 10) || 60;
                const dateInput = row.querySelector('.cnm-bp-date-input');
                if (dateInput && dateInput.value) copy.planned_date = dateInput.value;
            }
            return copy;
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
                        published_info: cachedBlueprintData.published_info || {},
                        revision_diff: cachedBlueprintData.revision_diff || null
                    }
                })
            });
            const data = await resp.json();
            if (!resp.ok || !data.success) {
                throw new Error(data.error || 'Failed to save blueprint draft');
            }
            if (data.blueprint) {
                cachedBlueprintData = data.blueprint;
                renderBlueprint(cachedBlueprintData, data.blueprint.revision_diff || null);
            } else {
                cachedBlueprintData.proposed_tasks_next_7_days = tasks;
            }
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
    const examSelect = document.getElementById('cnmBpInputExam');
    const scoreInput = document.getElementById('cnmBpInputTargetScore');

    function openModal() { if (!isParentViewer && modal) modal.style.display = 'flex'; }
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

    if (examSelect && scoreInput) {
        examSelect.addEventListener('change', function() {
            const maxVal = (this.value === 'NEET') ? 720 : 300;
            scoreInput.max = String(maxVal);
            if ((parseInt(scoreInput.value, 10) || 0) > maxVal) {
                scoreInput.value = String(this.value === 'NEET' ? 650 : 210);
            }
        });
    }

    // Save & Recalculate Blueprint (In-Place Update Without Page Reload)
    if (saveRecalcBtn) {
        saveRecalcBtn.addEventListener('click', async function() {
            if (isParentViewer) return;
            saveRecalcBtn.disabled = true;
            saveRecalcBtn.textContent = 'Recalculating...';
            const modalErr = document.getElementById('cnmBpModalError');
            if (modalErr) modalErr.style.display = 'none';

            const startDate = document.getElementById('cnmBpInputStartDate')?.value || '';
            const examDate = document.getElementById('cnmBpInputExamDate')?.value || '';
            const exam = document.getElementById('cnmBpInputExam')?.value || 'JEE';
            const targetScore = parseInt(document.getElementById('cnmBpInputTargetScore')?.value, 10) || (exam === 'NEET' ? 650 : 210);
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
                if (data.blueprint) {
                    cachedBlueprintData = data.blueprint;
                    renderBlueprint(cachedBlueprintData, data.revision_diff || data.blueprint.revision_diff || null);
                } else {
                    await window.refreshBlueprintReadModel();
                }
                showToast('Blueprint recalculated into a new reviewable draft.');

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

    // Downstream navigation links (Weekly Planner & Today's Work):
    // Ensure server-rendered sibling views refresh cleanly if Blueprint just published new tasks
    document.querySelectorAll('#refocusBlueprintWrapper [data-bp-downstream-nav]').forEach(link => {
        link.addEventListener('click', function(e) {
            const kind = this.getAttribute('data-bp-downstream-nav');
            const href = this.getAttribute('href') || '';
            if (kind === 'week') {
                try { sessionStorage.setItem('cnm_refocus_restore_subtab', 'week'); } catch (ex) {}
            }
            if (plannerMutatedSinceLoad && href) {
                e.preventDefault();
                try {
                    const targetUrl = new URL(href, window.location.origin);
                    const sameDoc = (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search);
                    window.location.href = targetUrl.toString();
                    if (sameDoc) {
                        window.location.reload();
                    }
                } catch (ex) {
                    window.location.href = href;
                }
            }
        });
    });

    // Dynamic duration input edits live-update day allocation and capacity warning
    document.addEventListener('input', function(e) {
        if (e.target && e.target.classList.contains('cnm-bp-duration-input')) {
            const dayBlock = e.target.closest('.cnm-bp-day-block');
            if (dayBlock) {
                let daySum = 0;
                dayBlock.querySelectorAll('.cnm-bp-duration-input').forEach(inp => {
                    daySum += parseInt(inp.value, 10) || 0;
                });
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
        } else if (plannerMutatedSinceLoad && (targetId === 'plan' || targetId === 'today')) {
            window.location.reload();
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
