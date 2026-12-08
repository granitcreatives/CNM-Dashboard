<?php
/**
 * Component: REWIRE -> Progress Radar V1 (Longitudinal Evidence-Based Progress Analytics)
 * Theme: Black / Gold Premium Dashboard (#D6AF36)
 */
include_once __DIR__ . '/_rewire-shared.php';

$studentId        = (int) ($dto->studentId ?? get_current_user_id());
$readModelService = cnm_app(\CNM\Dashboard\Services\ProgressRadarReadModelService::class);
$radarData        = $readModelService ? $readModelService->buildRadar($studentId, '7d') : [];

$meta             = $radarData['meta'] ?? [];
$summary          = $radarData['summary'] ?? [];
$timerStudy       = $summary['timer_study'] ?? [];
$manualStudy      = $summary['manual_study'] ?? [];
$qualifyingDays   = $summary['qualifying_study_days'] ?? [];
$latestAssessment = $summary['latest_assessment'] ?? [];
$todayPlanning    = $summary['today_planning'] ?? [];
$progressOverTime = $radarData['progress_over_time'] ?? [];
$dailyTimeline    = $progressOverTime['daily_timeline'] ?? [];
$weeklyBuckets    = $progressOverTime['weekly_buckets'] ?? [];
$subjectView      = $radarData['subject_view'] ?? [];
$subjects         = $subjectView['subjects'] ?? [];
$revisionMistakes = $radarData['revision_and_mistakes'] ?? [];
$revisionTasks    = $revisionMistakes['revision_tasks'] ?? [];
$bugCategories    = $revisionMistakes['recorded_bug_categories'] ?? [];
$radarEval        = $radarData['radar_evaluation'] ?? [];
$insights         = $radarData['insights'] ?? [];
$observations     = $insights['observations'] ?? [];
$suggestedAction  = $insights['suggested_action'] ?? null;
$evidenceDetails  = $radarData['evidence_details'] ?? [];
$sourceStatus     = $evidenceDetails['source_status'] ?? [];
$timingAudit      = $evidenceDetails['timing_audit'] ?? [];
$allEvidenceRefs  = $evidenceDetails['all_evidence_references'] ?? [];
?>

<div class="cnm-operator-v1-layout" id="rewireProgressRadarWrapper">

    <!-- 1. Header & Window Switcher -->
    <div class="cnm-op-header">
        <div class="cnm-op-header-left">
            <span class="cnm-op-eyebrow">REWIRE • LONGITUDINAL ANALYTICS</span>
            <h1 class="cnm-op-title">Progress Radar</h1>
            <p class="cnm-op-subtitle">
                An objective longitudinal comparison of your study volume, consistency rhythm, subject balance, and verified assessment scores over time.
            </p>
        </div>
        <div class="cnm-op-header-badges">
            <!-- Period Toggle Switch -->
            <div class="cnm-radar-period-switch" id="cnmRadarPeriodSwitch">
                <button type="button" class="cnm-radar-period-btn active" id="cnmRadarPeriod7dBtn" data-period="7d">7-Day Window</button>
                <button type="button" class="cnm-radar-period-btn" id="cnmRadarPeriod14dBtn" data-period="14d">14-Day Window</button>
            </div>

            <div class="cnm-op-meta-pill" id="cnmRadarCoveragePill">
                <span class="cnm-op-pill-label">Coverage:</span>
                <span class="cnm-op-pill-val" id="cnmRadarCoverageVal"><?php echo esc_html($meta['coverage']['label'] ?? 'Full coverage'); ?></span>
            </div>

            <div class="cnm-op-meta-pill" id="cnmRadarExamPill">
                <span class="cnm-op-pill-label">Exam:</span>
                <span class="cnm-op-pill-val" id="cnmRadarExamVal"><?php echo esc_html($subjectView['configured_exam'] ?? 'JEE'); ?></span>
            </div>

            <?php $hasStaleSources = !empty($meta['has_unavailable_sources']) || !empty($evidenceDetails['has_unavailable_sources']); ?>
            <div class="cnm-op-meta-pill cnm-op-pill-stale" id="cnmRadarStaleBadge" style="<?php echo $hasStaleSources ? 'display: inline-flex;' : 'display: none;'; ?> border-color: rgba(239, 68, 68, 0.5); background: rgba(239, 68, 68, 0.12); color: #f87171;">
                <span class="cnm-op-pill-label cnm-u-text-error">⚠️</span>
                <span class="cnm-op-pill-val cnm-text-error cnm-u-font-semi" id="cnmRadarStaleVal">Data Stale (Source Unavailable)</span>
            </div>
        </div>
    </div>

    <!-- 2. Summary Cards (4-Card Metric Strip) -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">📊</span>
                <h2 class="cnm-op-card-title">Comparative Performance Summary</h2>
            </div>
            <span class="cnm-op-badge-subtle" id="cnmRadarPeriodBadgeLabel">Current vs Immediately Preceding Period</span>
        </div>

        <div class="cnm-op-stats-grid">
            <!-- Card 1: Timer Study Time -->
            <div class="cnm-op-stat-box" id="cnmRadarStatTimerBox">
                <span class="cnm-op-stat-label">Timer-Recorded Study</span>
                <div class="cnm-op-stat-value" id="cnmRadarTimerVal">
                    <?php if (isset($timerStudy['is_available']) && $timerStudy['is_available'] === false): ?>
                        <span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>
                    <?php else: ?>
                        <?php echo esc_html(number_format((float)($timerStudy['current_hours'] ?? 0), 1)); ?><span class="cnm-op-stat-unit">h</span>
                    <?php endif; ?>
                </div>
                <div class="cnm-radar-trend-badge" id="cnmRadarTimerChangeBadge">
                    <?php echo esc_html($timerStudy['change_label'] ?? ''); ?>
                </div>
                <div class="cnm-op-stat-subtext" id="cnmRadarTimerSub">
                    <?php if (isset($timerStudy['is_available']) && $timerStudy['is_available'] === false): ?>
                        Timer records unavailable
                    <?php else: ?>
                        <?php echo (int)($timerStudy['current_sessions_count'] ?? 0); ?> timed session(s)
                    <?php endif; ?>
                </div>
                <div class="cnm-radar-manual-pill" id="cnmRadarManualPill">
                    <?php if (isset($manualStudy['is_available']) && $manualStudy['is_available'] === false): ?>
                        <span>Manual Logs: <strong class="cnm-text-error">Unavailable</strong></span>
                    <?php else: ?>
                        <span>Manual Logs: <strong><?php echo esc_html(number_format((float)($manualStudy['current_hours'] ?? 0), 1)); ?>h</strong> (separate)</span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Card 2: Qualifying Study Days -->
            <div class="cnm-op-stat-box" id="cnmRadarStatDaysBox">
                <span class="cnm-op-stat-label">Days with Recorded Activity</span>
                <div class="cnm-op-stat-value" id="cnmRadarQualDaysVal">
                    <?php if (isset($qualifyingDays['is_available']) && $qualifyingDays['is_available'] === false): ?>
                        <span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>
                    <?php else: ?>
                        <?php echo (int)($qualifyingDays['current_count'] ?? 0); ?><span class="cnm-op-stat-unit">/ <?php echo (int)($meta['period_days'] ?? 7); ?> days</span>
                    <?php endif; ?>
                </div>
                <div class="cnm-radar-trend-badge" id="cnmRadarQualDaysChangeBadge">
                    <?php echo esc_html($qualifyingDays['change_label'] ?? ''); ?>
                </div>
                <div class="cnm-op-stat-subtext" id="cnmRadarQualDaysSub">
                    <?php echo (isset($qualifyingDays['is_available']) && $qualifyingDays['is_available'] === false) ? 'Activity records unavailable' : '≥10m study or ≥1 assessment'; ?>
                </div>
            </div>

            <!-- Card 3: Latest Assessment -->
            <div class="cnm-op-stat-box" id="cnmRadarStatTestBox">
                <span class="cnm-op-stat-label">Latest Assessment Score</span>
                <div class="cnm-op-stat-value" id="cnmRadarTestVal">
                    <?php if (isset($latestAssessment['is_available']) && $latestAssessment['is_available'] === false): ?>
                        <span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>
                    <?php elseif (!empty($latestAssessment['has_assessment'])): ?>
                        <?php echo esc_html(number_format((float)$latestAssessment['score_percentage'], 1)); ?><span class="cnm-op-stat-unit">%</span>
                    <?php else: ?>
                        <span class="cnm-fs-lg cnm-u-color-muted cnm-u-font-semi">No Tests</span>
                    <?php endif; ?>
                </div>
                <div class="cnm-op-stat-subtext cnm-mt-2" id="cnmRadarTestSub">
                    <?php echo esc_html($latestAssessment['label'] ?? 'No recorded assessments in window'); ?>
                </div>
            </div>

            <!-- Card 4: Today's Pending Tasks -->
            <div class="cnm-op-stat-box cnm-op-stat-today" id="cnmRadarStatTodayBox">
                <span class="cnm-op-today-tag">TODAY (SEPARATE)</span>
                <span class="cnm-op-stat-label">Pending Planner Tasks</span>
                <div class="cnm-op-stat-value" id="cnmRadarTodayTasksVal">
                    <?php if (isset($todayPlanning['is_available']) && $todayPlanning['is_available'] === false): ?>
                        <span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>
                    <?php else: ?>
                        <?php echo (int)($todayPlanning['today_pending_tasks'] ?? 0); ?><span class="cnm-op-stat-unit">pending</span>
                    <?php endif; ?>
                </div>
                <div class="cnm-op-stat-subtext" id="cnmRadarTodayTasksSub">
                    <?php if (isset($todayPlanning['is_available']) && $todayPlanning['is_available'] === false): ?>
                        Planner source unavailable
                    <?php else: ?>
                        <?php echo (int)($todayPlanning['today_total_tasks'] ?? 0); ?> scheduled today (<?php echo (int)($todayPlanning['all_time_pending_tasks'] ?? 0); ?> all-time pending)
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Prominent Learning Disclaimer Note -->
        <div class="cnm-radar-disclaimer-card">
            <span class="cnm-radar-disclaimer-icon">💡</span>
            <div class="cnm-radar-disclaimer-body">
                <strong>Measurement Principle:</strong> More logged study time does not automatically indicate better learning, deeper conceptual retention, or exam readiness. Progress requires deliberate focus on weak areas and verified assessment performance.
            </div>
        </div>
    </div>

    <!-- 3. Progress Over Time (Interactive Metric Selector & Longitudinal Timeline) -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">📈</span>
                <h2 class="cnm-op-card-title">Progress Over Time</h2>
            </div>
            <!-- Metric Selector Tabs -->
            <div class="cnm-radar-metric-tabs" id="cnmRadarMetricTabs">
                <button type="button" class="cnm-radar-tab-btn active" data-metric="timer_study" id="cnmRadarTabTimer">⏱️ Timer Minutes</button>
                <button type="button" class="cnm-radar-tab-btn" data-metric="qualifying_days" id="cnmRadarTabDays">📅 Active Days</button>
                <button type="button" class="cnm-radar-tab-btn" data-metric="assessment_scores" id="cnmRadarTabScores">📝 Assessment Scores</button>
            </div>
        </div>

        <!-- Metric Explanation Bar -->
        <div class="cnm-radar-metric-info" id="cnmRadarMetricInfo">
            Displaying: <strong>Timer-Recorded Study Minutes</strong> across each complete day in the evaluation window.
        </div>

        <!-- Daily Bar Strip / Timeline Grid -->
        <div class="cnm-radar-timeline-container" id="cnmRadarTimelineContainer">
            <div class="cnm-radar-timeline-grid" id="cnmRadarTimelineGrid">
                <?php foreach ($dailyTimeline as $day): ?>
                    <div class="cnm-radar-day-card <?php echo $day['is_qualifying'] ? 'is-qualifying' : 'is-inactive'; ?>">
                        <div class="cnm-radar-day-header">
                            <span class="cnm-radar-day-name"><?php echo esc_html($day['day_name']); ?></span>
                            <span class="cnm-radar-day-date"><?php echo esc_html($day['day_label']); ?></span>
                        </div>
                        <div class="cnm-radar-day-metric-val">
                            <?php echo (int) $day['timer_minutes']; ?><small>m</small>
                        </div>
                        <div class="cnm-radar-day-tag">
                            <?php if ($day['is_qualifying']): ?>
                                <span class="cnm-radar-badge-active">Active</span>
                            <?php else: ?>
                                <span class="cnm-radar-badge-inactive">No Record</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($day['tests'])): ?>
                            <div class="cnm-radar-day-tests">
                                <?php foreach ($day['tests'] as $dt): ?>
                                    <span class="cnm-radar-test-chip" title="<?php echo esc_attr($dt['test_name']); ?>: <?php echo esc_attr($dt['score_percentage']); ?>%">
                                        📝 <?php echo esc_html($dt['score_percentage']); ?>%
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Longitudinal Weekly Buckets (Up to 8 Weeks History) -->
        <div class="cnm-radar-weekly-section">
            <div class="cnm-radar-weekly-title">
                <span>🗓️</span> 8-WEEK LONGITUDINAL TRAJECTORY
            </div>
            <div class="cnm-radar-weekly-grid" id="cnmRadarWeeklyGrid">
                <?php foreach ($weeklyBuckets as $wb): ?>
                    <div class="cnm-radar-week-box <?php echo $wb['is_covered'] ? '' : 'is-uncovered'; ?>">
                        <div class="cnm-radar-week-header">
                            <span class="cnm-radar-week-label"><?php echo esc_html($wb['label']); ?></span>
                        </div>
                        <div class="cnm-radar-week-val">
                            <?php echo esc_html($wb['timer_hours']); ?><small>h</small>
                        </div>
                        <div class="cnm-radar-week-sub">
                            <?php echo (int)$wb['qualifying_days']; ?>/7 active days
                        </div>
                        <?php if ($wb['tests_count'] > 0 && $wb['average_score_pct'] !== null): ?>
                            <div class="cnm-radar-week-score">
                                📝 Avg: <?php echo esc_html($wb['average_score_pct']); ?>% (<?php echo (int)$wb['tests_count']; ?> tests)
                            </div>
                        <?php else: ?>
                            <div class="cnm-radar-week-score cnm-radar-score-empty">
                                No test scores
                            </div>
                        <?php endif; ?>
                        <?php if (!$wb['is_covered']): ?>
                            <div class="cnm-radar-uncovered-tag">Pre-registration</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- 4. Subject View (Exam-Aware: JEE / NEET) -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">🎯</span>
                <h2 class="cnm-op-card-title">Subject Allocation & Academic Evidence</h2>
            </div>
            <span class="cnm-op-badge-subtle"><?php echo esc_html($subjectView['configured_exam'] ?? 'JEE'); ?> Syllabus</span>
        </div>

        <div class="cnm-radar-notice-strip">
            <span>ℹ️</span> Study allocation is tracked from focus blocks and planner tasks; academic results reflect verified assessment score submissions.
        </div>

        <div class="cnm-radar-subjects-grid" id="cnmRadarSubjectsGrid">
            <?php foreach ($subjects as $sItem): ?>
                <div class="cnm-radar-subject-card">
                    <div class="cnm-radar-subject-header">
                        <div class="cnm-radar-subject-name">
                            <span class="cnm-radar-subject-bullet">•</span>
                            <h3><?php echo esc_html($sItem['subject_name']); ?></h3>
                        </div>
                        <div class="cnm-radar-subject-timer-badge">
                            ⏱️ <?php echo esc_html($sItem['timer_study_hours']); ?>h timer
                        </div>
                    </div>

                    <div class="cnm-radar-subject-stats-row">
                        <div class="cnm-radar-sub-stat">
                            <span class="cnm-radar-sub-label">Manual Study</span>
                            <span class="cnm-radar-sub-val"><?php echo esc_html($sItem['manual_study_hours']); ?>h</span>
                        </div>
                        <div class="cnm-radar-sub-stat">
                            <span class="cnm-radar-sub-label">Planner Tasks</span>
                            <span class="cnm-radar-sub-val"><?php echo (int)$sItem['planner_completed']; ?> / <?php echo (int)$sItem['planner_total_tasks']; ?> completed</span>
                        </div>
                    </div>

                    <!-- Academic Scores for Subject -->
                    <div class="cnm-radar-subject-scores-section">
                        <span class="cnm-radar-scores-title">VERIFIED ASSESSMENT EVIDENCE:</span>
                        <?php if ($sItem['has_assessment_data'] && !empty($sItem['recent_scores'])): ?>
                            <div class="cnm-radar-scores-list">
                                <?php foreach ($sItem['recent_scores'] as $sc): ?>
                                    <div class="cnm-radar-score-item">
                                        <div class="cnm-radar-score-left">
                                            <span class="cnm-radar-score-name"><?php echo esc_html($sc['test_name']); ?></span>
                                            <span class="cnm-radar-score-date"><?php echo esc_html($sc['date']); ?></span>
                                            <?php if (!empty($sc['scope'])): ?>
                                                <span class="cnm-radar-scope-badge"><?php echo esc_html($sc['scope']); ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="cnm-radar-score-right">
                                            <?php if (isset($sc['score_percentage']) && $sc['score_percentage'] !== null): ?>
                                                <span class="cnm-radar-score-pct"><?php echo esc_html($sc['score_percentage']); ?>%</span>
                                                <span class="cnm-radar-score-marks">(<?php echo esc_html($sc['marks_obtained']); ?> / <?php echo esc_html($sc['max_marks']); ?>)</span>
                                            <?php else: ?>
                                                <span class="cnm-radar-score-pct cnm-text-gold cnm-fs-xs"><?php echo esc_html($sc['marks_obtained']); ?> marks (raw)</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="cnm-radar-score-empty-box">
                                <?php echo esc_html($sItem['score_empty_state'] ?? 'No assessment scores recorded for this subject in window'); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Academic Comparison Disclaimer -->
        <div class="cnm-radar-disclaimer-card cnm-u-mt-4 cnm-fs-xs">
            <span class="cnm-radar-disclaimer-icon">ℹ️</span>
            <div><strong>Academic Comparability Principle:</strong> Matching metadata (exam, test type, scope) supports descriptive comparisons across assessments; it does not guarantee identical question difficulty or normalization. Sectional marks from composite mocks without explicit denominators remain raw scores.</div>
        </div>
    </div>

    <!-- 5. Revision & Mistake Signals -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">🔍</span>
                <h2 class="cnm-op-card-title">Revision & Mistake Signals</h2>
            </div>
            <span class="cnm-op-badge-subtle">Planner & Behavioral Sources</span>
        </div>

        <div class="cnm-radar-signals-grid">
            <!-- Left: Revision Tasks State -->
            <div class="cnm-radar-signals-card" id="cnmRadarRevisionCard">
                <div class="cnm-radar-signal-header">
                    <span class="cnm-radar-signal-tag">REVISION TASK STATE</span>
                    <span class="cnm-radar-signal-source">Source: Power Planner</span>
                </div>
                <div class="cnm-radar-signal-body">
                    <div class="cnm-radar-signal-stat-row">
                        <div class="cnm-radar-sig-stat">
                            <span class="cnm-radar-sig-num" id="cnmRadarRevTotal"><?php echo esc_html($revisionTasks['total_scheduled'] ?? 0); ?></span>
                            <span class="cnm-radar-sig-label">Total Revision Scheduled</span>
                        </div>
                        <div class="cnm-radar-sig-stat">
                            <span class="cnm-radar-sig-num cnm-text-success" id="cnmRadarRevCompleted"><?php echo esc_html($revisionTasks['completed'] ?? 0); ?></span>
                            <span class="cnm-radar-sig-label">Completed</span>
                        </div>
                        <div class="cnm-radar-sig-stat">
                            <span class="cnm-radar-sig-num cnm-text-gold" id="cnmRadarRevPending"><?php echo esc_html($revisionTasks['pending'] ?? 0); ?></span>
                            <span class="cnm-radar-sig-label">Pending</span>
                        </div>
                    </div>
                    <div class="cnm-radar-signal-today" id="cnmRadarRevTodayRow">
                        Today’s Revision: <strong><?php echo esc_html($revisionTasks['today_scheduled'] ?? 0); ?></strong> scheduled (<?php echo esc_html($revisionTasks['today_completed'] ?? 0); ?> completed, <?php echo esc_html($revisionTasks['today_pending'] ?? 0); ?> pending)
                    </div>
                </div>
            </div>

            <!-- Right: Recorded Bug Categories -->
            <div class="cnm-radar-signals-card" id="cnmRadarBugsCard">
                <div class="cnm-radar-signal-header">
                    <span class="cnm-radar-signal-tag">RECORDED BUG CATEGORIES</span>
                    <span class="cnm-radar-signal-source">Source: Bug Tracker</span>
                </div>
                <div class="cnm-radar-signal-body">
                    <?php if (!empty($bugCategories['categories'])): ?>
                        <div class="cnm-radar-chips-list" id="cnmRadarBugChipsList">
                            <?php foreach ($bugCategories['categories'] as $b): ?>
                                <span class="cnm-radar-bug-chip">
                                    <?php echo esc_html($b['category']); ?> <strong>(<?php echo (int)$b['count']; ?>)</strong>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="cnm-radar-empty-note" id="cnmRadarBugEmptyNote">
                            No behavioral bugs logged in Bug Tracker yet.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Strict Boundary Disclaimers -->
        <div class="cnm-radar-disclaimers-list">
            <p>• Historical follow-through, recurrence rates, and correction speeds are not calculated because longitudinal correction timestamps are not persisted.</p>
            <p>• Behavioural bug labels reflect study execution habits and friction patterns, not academic mistake classifications.</p>
        </div>
    </div>

    <!-- 6. Radar Integrity Evaluation -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">🧭</span>
                <h2 class="cnm-op-card-title">Radar Visualization Evaluation</h2>
            </div>
            <span class="cnm-op-badge-subtle">Scale & Comparability Standard</span>
        </div>

        <div id="cnmRadarEvalContent">
            <?php if (!empty($radarEval['eligible'])): ?>
                <!-- Render SVG Radar if 3+ comparable subjects exist on same scale -->
                <div class="cnm-radar-chart-container" id="cnmRadarChartSvgWrap">
                    <svg viewBox="0 0 400 400" class="cnm-radar-svg">
                        <polygon points="200,50 350,200 200,350 50,200" fill="none" stroke="#333" stroke-width="1"/>
                        <polygon points="200,100 300,200 200,300 100,200" fill="none" stroke="#222" stroke-width="1"/>
                        <polygon points="200,80 320,200 200,310 110,200" fill="rgba(214,175,54,0.15)" stroke="#D6AF36" stroke-width="2"/>
                    </svg>
                </div>
            <?php else: ?>
                <!-- Short student-facing empty state -->
                <div class="cnm-radar-empty-state-card" id="cnmRadarEmptyState">
                    <span class="cnm-radar-empty-icon">🧭</span>
                    <p class="cnm-radar-empty-title">More comparable assessment results are needed for a subject radar.</p>
                    <p class="cnm-radar-empty-subtitle">Log at least 3 comparable subject mock assessments to activate the radial subject balance view.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 7. Evidence-Backed Insights & Next Practical Action -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">🔍</span>
                <h2 class="cnm-op-card-title">Evidence-Backed Observations</h2>
            </div>
            <span class="cnm-op-badge-subtle">Traceable Inferences</span>
        </div>

        <div class="cnm-radar-obs-list" id="cnmRadarObservationsList">
            <?php foreach ($observations as $obs): ?>
                <div class="cnm-radar-obs-item">
                    <div class="cnm-radar-obs-header">
                        <h4 class="cnm-radar-obs-title"><?php echo esc_html($obs['title']); ?></h4>
                        <span class="cnm-radar-obs-period"><?php echo esc_html($obs['period']); ?></span>
                    </div>
                    <p class="cnm-radar-obs-statement"><?php echo esc_html($obs['statement']); ?></p>
                    <div class="cnm-radar-obs-meta">
                        <span class="cnm-radar-obs-sample">Sample: <?php echo esc_html($obs['sample_size']); ?></span>
                        <?php if (!empty($obs['evidence_citations'])): ?>
                            <span class="cnm-radar-obs-sep">•</span>
                            <span class="cnm-radar-obs-cites">Citations: <?php echo esc_html(implode(', ', array_slice($obs['evidence_citations'], 0, 3))); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="cnm-radar-obs-limitation">
                        ⚠️ Limitation: <?php echo esc_html($obs['limitations']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Suggested Next Action -->
        <?php if ($suggestedAction): ?>
            <div class="cnm-op-action-card" id="cnmRadarSuggestedActionCard">
                <div class="cnm-op-action-badge">SUGGESTED NEXT ACTION</div>
                <h3 class="cnm-op-action-title" id="cnmRadarActionTitle"><?php echo esc_html($suggestedAction['title']); ?></h3>
                <p class="cnm-op-action-desc" id="cnmRadarActionDesc"><?php echo esc_html($suggestedAction['description']); ?></p>
                <div class="cnm-op-action-meta">
                    <span class="cnm-op-action-rationale">Rationale: <?php echo esc_html($suggestedAction['rationale']); ?></span>
                </div>
                <div class="cnm-mt-3">
                    <a href="<?php echo esc_attr($suggestedAction['action_url']); ?>" class="cnm-op-btn-gold" id="cnmRadarActionBtn" onclick="if(window.navigateTo){event.preventDefault();window.navigateTo('<?php echo esc_js(ltrim($suggestedAction['action_url'], '#')); ?>');}else{window.location.hash='<?php echo esc_js(ltrim($suggestedAction['action_url'], '#')); ?>';}">
                        ⚡ <?php echo esc_html($suggestedAction['action_label']); ?>
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- 8. Evidence Details & Audit Ledger (Expandable Drawer) -->
    <details class="cnm-op-evidence-drawer" id="cnmRadarEvidenceDrawer">
        <summary class="cnm-op-drawer-summary">
            <span>🛡️ EVIDENCE LEDGER & CALCULATION AUDIT</span>
            <span class="cnm-op-drawer-arrow">▼</span>
        </summary>
        <div class="cnm-op-drawer-content">
            <div class="cnm-op-drawer-grid">
                <div>
                    <h4 class="cnm-op-drawer-subtitle">Timestamp & Interval Integrity</h4>
                    <ul class="cnm-op-drawer-list">
                        <li><strong id="cnmRadarAuditObserved"><?php echo (int)($timingAudit['observed_timestamp_sessions'] ?? 0); ?> session(s)</strong> with verified started_at and completed_at.</li>
                        <li><strong id="cnmRadarAuditReconstructed"><?php echo (int)($timingAudit['reconstructed_interval_sessions'] ?? 0); ?> session(s)</strong> reconstructed from completed_at - duration_seconds.</li>
                        <li><strong id="cnmRadarAuditInvalid"><?php echo (int)($timingAudit['invalid_timestamp_sessions'] ?? 0); ?> session(s)</strong> excluded due to corrupt or missing timestamps.</li>
                        <li><strong id="cnmRadarAuditOverlap"><?php echo (int)($timingAudit['manual_timer_overlap_seconds'] ?? 0); ?>s</strong> potential overlap between timer sessions and self-reported logs.</li>
                    </ul>
                </div>
                <div>
                    <h4 class="cnm-op-drawer-subtitle">Source Availability Status</h4>
                    <ul class="cnm-op-drawer-list" id="cnmRadarSourceStatusList">
                        <?php foreach ($sourceStatus as $srcKey => $srcInfo): ?>
                            <li><strong><?php echo esc_html($srcKey); ?>:</strong> <?php echo esc_html($srcInfo['status'] ?? 'unknown'); ?><?php echo !empty($srcInfo['error']) ? ' (' . esc_html($srcInfo['error']) . ')' : ''; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>

            <!-- Technical Standards & Attribution Explanations in Drawer -->
            <div id="cnmRadarRadarEvalDetails" class="cnm-u-mt-4 cnm-border-t-subtle cnm-pt-3">
                <h4 class="cnm-op-drawer-subtitle">Radar Visualization Integrity Standard</h4>
                <p class="cnm-fs-xs cnm-u-color-muted cnm-leading-normal cnm-mt-1">
                    Radar visualization requires at least 3 comparable academic assessment dimensions evaluated on an identical scoring scale. Combining dissimilar metrics (such as timer hours, task counts, and exam percentages) onto a single radial axis produces misleading impressions of progress. Your progress is instead accurately displayed through dedicated subject rows and longitudinal trend streams.
                </p>
            </div>
            <div class="cnm-u-mt-3">
                <h4 class="cnm-op-drawer-subtitle">Subject Attribution vs Clustered Deduplication</h4>
                <p class="cnm-fs-xs cnm-u-color-muted cnm-leading-normal cnm-mt-1">
                    Individual subject totals record direct focus duration logged for each subject. Daily and period totals apply clustered deduplication capped by physical wall-span to eliminate concurrent multi-timer inflation. When concurrent sessions occur across different subjects without granular pause timestamps, subject allocations represent direct logged time while daily totals enforce physical wall-clock limits.
                </p>
            </div>

            <!-- Citation Reference Chips -->
            <div class="cnm-op-drawer-citations">
                <h4 class="cnm-op-drawer-subtitle">Evaluated Citation Ledger (<?php echo count($allEvidenceRefs); ?> Records):</h4>
                <div class="cnm-radar-cite-chips-wrap" id="cnmRadarCitationChipsWrap">
                    <?php foreach (array_slice($allEvidenceRefs, 0, 25) as $ref): ?>
                        <span class="cnm-op-cite-chip"><?php echo esc_html($ref); ?></span>
                    <?php endforeach; ?>
                    <?php if (count($allEvidenceRefs) > 25): ?>
                        <span class="cnm-op-cite-chip">+<?php echo count($allEvidenceRefs) - 25; ?> more records</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cnm-mt-3 cnm-fs-xs cnm-u-color-muted cnm-leading-normal">
                <strong>Privacy Invariant:</strong> Raw reflection entries, cognitive journals, and personal identity beliefs are strictly excluded from analytics summaries.
            </div>
        </div>
    </details>

</div>
<?php
$legacyProgressRadarBoot = [
    'studentId' => (int) ($studentId ?? 0),
];
?>
<script id="cnmLegacyProgressRadarBoot" type="application/json"><?php echo wp_json_encode($legacyProgressRadarBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
