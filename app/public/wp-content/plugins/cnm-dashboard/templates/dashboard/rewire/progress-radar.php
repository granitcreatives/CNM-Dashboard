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
                <span class="cnm-op-pill-label" style="color: #f87171;">⚠️</span>
                <span class="cnm-op-pill-val" id="cnmRadarStaleVal" style="color: #fca5a5; font-weight: 600;">Data Stale (Source Unavailable)</span>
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
                        <span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>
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
                        <span>Manual Logs: <strong style="color: #EF4444;">Unavailable</strong></span>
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
                        <span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>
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
                        <span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>
                    <?php elseif (!empty($latestAssessment['has_assessment'])): ?>
                        <?php echo esc_html(number_format((float)$latestAssessment['score_percentage'], 1)); ?><span class="cnm-op-stat-unit">%</span>
                    <?php else: ?>
                        <span style="font-size: 16px; color: #6B7280; font-weight: 600;">No Tests</span>
                    <?php endif; ?>
                </div>
                <div class="cnm-op-stat-subtext" id="cnmRadarTestSub" style="margin-top: 6px;">
                    <?php echo esc_html($latestAssessment['label'] ?? 'No recorded assessments in window'); ?>
                </div>
            </div>

            <!-- Card 4: Today's Pending Tasks -->
            <div class="cnm-op-stat-box cnm-op-stat-today" id="cnmRadarStatTodayBox">
                <span class="cnm-op-today-tag">TODAY (SEPARATE)</span>
                <span class="cnm-op-stat-label">Pending Planner Tasks</span>
                <div class="cnm-op-stat-value" id="cnmRadarTodayTasksVal">
                    <?php if (isset($todayPlanning['is_available']) && $todayPlanning['is_available'] === false): ?>
                        <span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>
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
                                                <span class="cnm-radar-score-pct" style="color: #F59E0B; font-size: 11px;"><?php echo esc_html($sc['marks_obtained']); ?> marks (raw)</span>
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
        <div class="cnm-radar-disclaimer-card" style="margin-top: 16px; font-size: 11.5px;">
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
                            <span class="cnm-radar-sig-num" style="color: #22C55E;" id="cnmRadarRevCompleted"><?php echo esc_html($revisionTasks['completed'] ?? 0); ?></span>
                            <span class="cnm-radar-sig-label">Completed</span>
                        </div>
                        <div class="cnm-radar-sig-stat">
                            <span class="cnm-radar-sig-num" style="color: #F59E0B;" id="cnmRadarRevPending"><?php echo esc_html($revisionTasks['pending'] ?? 0); ?></span>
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
                <div style="margin-top: 14px;">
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
            <div id="cnmRadarRadarEvalDetails" style="margin-top: 16px; border-top: 1px solid #1A1A1A; padding-top: 14px;">
                <h4 class="cnm-op-drawer-subtitle">Radar Visualization Integrity Standard</h4>
                <p style="font-size: 11.5px; color: #9CA3AF; line-height: 1.5; margin: 4px 0 0 0;">
                    Radar visualization requires at least 3 comparable academic assessment dimensions evaluated on an identical scoring scale. Combining dissimilar metrics (such as timer hours, task counts, and exam percentages) onto a single radial axis produces misleading impressions of progress. Your progress is instead accurately displayed through dedicated subject rows and longitudinal trend streams.
                </p>
            </div>
            <div style="margin-top: 12px;">
                <h4 class="cnm-op-drawer-subtitle">Subject Attribution vs Clustered Deduplication</h4>
                <p style="font-size: 11.5px; color: #9CA3AF; line-height: 1.5; margin: 4px 0 0 0;">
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

            <div style="margin-top: 14px; font-size: 11px; color: #6B7280; line-height: 1.5;">
                <strong>Privacy Invariant:</strong> Raw reflection entries, cognitive journals, and personal identity beliefs are strictly excluded from analytics summaries.
            </div>
        </div>
    </details>

</div>

<style>
/* Progress Radar V1 Styles - Black & Gold Theme */
.cnm-radar-period-switch {
    display: inline-flex;
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 8px;
    padding: 2px;
    gap: 2px;
}
.cnm-radar-period-btn {
    background: transparent;
    border: none;
    color: #A1A1AA;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}
.cnm-radar-period-btn.active {
    background: #D6AF36;
    color: #000000;
}
.cnm-radar-trend-badge {
    font-size: 11px;
    font-weight: 700;
    color: #D6AF36;
    margin-bottom: 4px;
}
.cnm-radar-manual-pill {
    margin-top: 8px;
    padding-top: 6px;
    border-top: 1px solid #1A1A1A;
    font-size: 11px;
    color: #A1A1AA;
}
.cnm-radar-disclaimer-card {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    background: rgba(214, 175, 54, 0.05);
    border: 1px solid rgba(214, 175, 54, 0.2);
    border-radius: 10px;
    padding: 12px 16px;
    margin-top: 16px;
    font-size: 12.5px;
    color: #D6AF36;
    line-height: 1.5;
}
.cnm-radar-disclaimer-icon {
    font-size: 16px;
}
.cnm-radar-metric-tabs {
    display: flex;
    gap: 6px;
}
.cnm-radar-tab-btn {
    background: #090909;
    border: 1px solid #1A1A1A;
    color: #A1A1AA;
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}
.cnm-radar-tab-btn.active {
    background: rgba(214, 175, 54, 0.15);
    border-color: #D6AF36;
    color: #D6AF36;
}
.cnm-radar-metric-info {
    font-size: 12.5px;
    color: #A1A1AA;
    margin: 12px 0 16px 0;
    padding: 8px 12px;
    background: rgba(255, 255, 255, 0.02);
    border-radius: 8px;
}
.cnm-radar-timeline-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(90px, 1fr));
    gap: 8px;
    margin-bottom: 24px;
}
.cnm-radar-day-card {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    padding: 12px 8px;
    text-align: center;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 100px;
}
.cnm-radar-day-card.is-qualifying {
    border-color: rgba(214, 175, 54, 0.35);
    background: radial-gradient(circle at top, rgba(214, 175, 54, 0.06), #090909);
}
.cnm-radar-day-name {
    font-size: 11px;
    font-weight: 700;
    color: #A1A1AA;
    display: block;
}
.cnm-radar-day-date {
    font-size: 9px;
    color: #6B7280;
    display: block;
    margin-bottom: 6px;
}
.cnm-radar-day-metric-val {
    font-size: 18px;
    font-weight: 800;
    color: #FFFFFF;
    margin-bottom: 6px;
}
.cnm-radar-day-metric-val small {
    font-size: 11px;
    font-weight: 500;
    color: #A1A1AA;
    margin-left: 2px;
}
.cnm-radar-badge-active {
    font-size: 9px;
    font-weight: 700;
    color: #22C55E;
    background: rgba(34, 197, 94, 0.1);
    padding: 2px 6px;
    border-radius: 4px;
}
.cnm-radar-badge-inactive {
    font-size: 9px;
    color: #6B7280;
}
.cnm-radar-day-tests {
    margin-top: 6px;
}
.cnm-radar-test-chip {
    font-size: 9.5px;
    font-weight: 700;
    color: #D6AF36;
    background: rgba(214, 175, 54, 0.12);
    border: 1px solid rgba(214, 175, 54, 0.3);
    border-radius: 4px;
    padding: 2px 4px;
    display: inline-block;
    cursor: default;
}
.cnm-radar-weekly-section {
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid #1A1A1A;
}
.cnm-radar-weekly-title {
    font-size: 11px;
    font-weight: 800;
    color: #D6AF36;
    letter-spacing: 0.8px;
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.cnm-radar-weekly-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
    gap: 8px;
}
.cnm-radar-week-box {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 8px;
    padding: 10px 8px;
    text-align: center;
}
.cnm-radar-week-box.is-uncovered {
    opacity: 0.4;
}
.cnm-radar-week-label {
    font-size: 10px;
    font-weight: 700;
    color: #A1A1AA;
}
.cnm-radar-week-val {
    font-size: 16px;
    font-weight: 800;
    color: #FFFFFF;
    margin: 4px 0;
}
.cnm-radar-week-sub {
    font-size: 9.5px;
    color: #6B7280;
}
.cnm-radar-week-score {
    font-size: 9.5px;
    color: #D6AF36;
    font-weight: 600;
    margin-top: 4px;
}
.cnm-radar-score-empty {
    color: #4B5563;
}
.cnm-radar-uncovered-tag {
    font-size: 8.5px;
    color: #9CA3AF;
    font-style: italic;
    margin-top: 2px;
}
.cnm-radar-notice-strip {
    font-size: 12px;
    color: #A1A1AA;
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid #1A1A1A;
    padding: 8px 12px;
    border-radius: 8px;
    margin-bottom: 16px;
}
.cnm-radar-subjects-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
}
.cnm-radar-subject-card {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 12px;
    padding: 16px;
    display: flex;
    flex-direction: column;
}
.cnm-radar-subject-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
    border-bottom: 1px solid #1A1A1A;
    padding-bottom: 10px;
}
.cnm-radar-subject-name {
    display: flex;
    align-items: center;
    gap: 6px;
}
.cnm-radar-subject-name h3 {
    margin: 0;
    font-size: 16px;
    font-weight: 800;
    color: #FFFFFF;
}
.cnm-radar-subject-bullet {
    color: #D6AF36;
    font-size: 18px;
}
.cnm-radar-subject-timer-badge {
    font-size: 11px;
    font-weight: 700;
    color: #D6AF36;
    background: rgba(214, 175, 54, 0.1);
    padding: 3px 8px;
    border-radius: 6px;
}
.cnm-radar-subject-stats-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.cnm-radar-sub-stat {
    display: flex;
    flex-direction: column;
}
.cnm-radar-sub-label {
    font-size: 10px;
    color: #6B7280;
    text-transform: uppercase;
}
.cnm-radar-sub-val {
    font-size: 12.5px;
    font-weight: 700;
    color: #FFFFFF;
}
.cnm-radar-subject-scores-section {
    margin-top: auto;
    border-top: 1px solid #1A1A1A;
    padding-top: 10px;
}
.cnm-radar-scores-title {
    font-size: 10px;
    font-weight: 700;
    color: #A1A1AA;
    letter-spacing: 0.5px;
    display: block;
    margin-bottom: 8px;
}
.cnm-radar-score-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid #1A1A1A;
    border-radius: 6px;
    padding: 6px 10px;
    margin-bottom: 6px;
    font-size: 12px;
}
.cnm-radar-score-name {
    font-weight: 600;
    color: #FFFFFF;
    display: block;
}
.cnm-radar-score-date {
    font-size: 10px;
    color: #6B7280;
}
.cnm-radar-score-pct {
    font-weight: 800;
    color: #D6AF36;
    margin-right: 4px;
}
.cnm-radar-score-marks {
    font-size: 10px;
    color: #A1A1AA;
}
.cnm-radar-score-empty-box {
    font-size: 12px;
    color: #6B7280;
    font-style: italic;
    padding: 8px 0;
}
.cnm-radar-signals-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
}
@media (max-width: 768px) {
    .cnm-radar-signals-grid {
        grid-template-columns: 1fr;
    }
}
.cnm-radar-signals-card {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    padding: 16px;
}
.cnm-radar-signal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
    border-bottom: 1px solid #1A1A1A;
    padding-bottom: 8px;
}
.cnm-radar-signal-tag {
    font-size: 11px;
    font-weight: 800;
    color: #D6AF36;
    letter-spacing: 0.5px;
}
.cnm-radar-signal-source {
    font-size: 10px;
    color: #6B7280;
}
.cnm-radar-signal-stat-row {
    display: flex;
    justify-content: space-around;
    text-align: center;
    margin-bottom: 12px;
}
.cnm-radar-sig-stat {
    display: flex;
    flex-direction: column;
}
.cnm-radar-sig-num {
    font-size: 20px;
    font-weight: 800;
    color: #FFFFFF;
}
.cnm-radar-sig-label {
    font-size: 10px;
    color: #A1A1AA;
}
.cnm-radar-signal-today {
    font-size: 12px;
    color: #D6AF36;
    border-top: 1px solid #1A1A1A;
    padding-top: 8px;
}
.cnm-radar-chips-list {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.cnm-radar-bug-chip {
    font-size: 11.5px;
    font-weight: 600;
    color: #F87171;
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid rgba(239, 68, 68, 0.25);
    padding: 4px 10px;
    border-radius: 6px;
}
.cnm-radar-empty-note {
    font-size: 12px;
    color: #6B7280;
    font-style: italic;
    padding: 8px 0;
}
.cnm-radar-disclaimers-list {
    margin-top: 14px;
    font-size: 11px;
    color: #6B7280;
    line-height: 1.5;
}
.cnm-radar-disclaimers-list p {
    margin: 4px 0;
}
.cnm-radar-integrity-notice {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-left: 3px solid #D6AF36;
    border-radius: 10px;
    padding: 16px 20px;
}
.cnm-radar-integrity-badge {
    font-size: 11px;
    font-weight: 800;
    color: #D6AF36;
    letter-spacing: 0.8px;
    margin-bottom: 6px;
}
.cnm-radar-integrity-text {
    font-size: 13px;
    color: #A1A1AA;
    line-height: 1.6;
    margin: 0;
}
.cnm-radar-obs-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
    margin-bottom: 16px;
}
.cnm-radar-obs-item {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    padding: 14px 16px;
}
.cnm-radar-obs-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
}
.cnm-radar-obs-title {
    margin: 0;
    font-size: 14px;
    font-weight: 700;
    color: #FFFFFF;
}
.cnm-radar-obs-period {
    font-size: 11px;
    color: #6B7280;
}
.cnm-radar-obs-statement {
    font-size: 13px;
    color: #E4E4E7;
    margin: 0 0 8px 0;
    line-height: 1.5;
}
.cnm-radar-obs-meta {
    font-size: 11px;
    color: #A1A1AA;
    display: flex;
    gap: 6px;
    align-items: center;
    flex-wrap: wrap;
    margin-bottom: 6px;
}
.cnm-radar-obs-limitation {
    font-size: 11px;
    color: #F59E0B;
}
.cnm-radar-cite-chips-wrap {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
}
.cnm-radar-empty-state-card {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 12px;
    padding: 24px 20px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}
.cnm-radar-empty-icon {
    font-size: 24px;
    margin-bottom: 2px;
}
.cnm-radar-empty-title {
    font-size: 14px;
    font-weight: 700;
    color: #F3F4F6;
    margin: 0;
}
.cnm-radar-empty-subtitle {
    font-size: 12px;
    color: #9CA3AF;
    margin: 0;
    line-height: 1.4;
}
.cnm-radar-scope-badge {
    font-size: 9px;
    color: #A1A1AA;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid #27272A;
    border-radius: 4px;
    padding: 1px 5px;
    margin-left: 6px;
    display: inline-block;
}
</style>

<script>
(function() {
    let isRefreshing = false;
    let refreshQueued = false;
    let activePeriod = '7d';
    let activeMetric = 'timer_study';
    let cachedRadarData = null;

    window.refreshProgressRadarReadModel = async function(targetPeriod) {
        if (targetPeriod) {
            activePeriod = targetPeriod;
        }

        if (isRefreshing) {
            refreshQueued = true;
            return;
        }
        isRefreshing = true;

        const wrapper = document.getElementById('rewireProgressRadarWrapper');
        const staleBadge = document.getElementById('cnmRadarStaleBadge');
        if (!wrapper) { isRefreshing = false; return; }

        try {
            do {
                refreshQueued = false;

                const studentId = <?php echo (int) $studentId; ?>;
                const nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
                const url = '/wp-json/cnm-dashboard/v1/progress/radar?student_id=' + studentId + '&period=' + encodeURIComponent(activePeriod);
                const res = await fetch(url, {
                    headers: { 'X-WP-Nonce': nonce }
                });

                if (!res.ok) {
                    console.warn('[ProgressRadar] Backend refresh returned HTTP', res.status);
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                const json = await res.json();
                if (!json || !json.success || !json.radar) {
                    console.warn('[ProgressRadar] Invalid radar response payload');
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                if (staleBadge) staleBadge.style.display = 'none';

                const radar = json.radar;
                renderRadarPayload(radar);

            } while (refreshQueued);

        } catch (err) {
            console.error('[ProgressRadar] Refresh error:', err);
            if (staleBadge) staleBadge.style.display = 'inline-flex';
        } finally {
            isRefreshing = false;
        }
    };

    function renderRadarPayload(radar) {
        cachedRadarData = radar;
        const meta = radar.meta || {};
        const summary = radar.summary || {};
        const timerStudy = summary.timer_study || {};
        const manualStudy = summary.manual_study || {};
        const qualDays = summary.qualifying_study_days || {};
        const latestTest = summary.latest_assessment || {};
        const todayPlan = summary.today_planning || {};
        const pot = radar.progress_over_time || {};
        const subjView = radar.subject_view || {};
        const revMistakes = radar.revision_and_mistakes || {};
        const radarEval = radar.radar_evaluation || {};
        const insights = radar.insights || {};
        const evDetails = radar.evidence_details || {};

        // 1. Header Badges
        const covVal = document.getElementById('cnmRadarCoverageVal');
        if (covVal && meta.coverage) covVal.textContent = meta.coverage.label || '';

        const examVal = document.getElementById('cnmRadarExamVal');
        if (examVal && subjView.configured_exam) examVal.textContent = subjView.configured_exam;

        const staleBadge = document.getElementById('cnmRadarStaleBadge');
        const staleVal = document.getElementById('cnmRadarStaleVal');
        if (staleBadge) {
            if (meta.has_unavailable_sources || (evDetails && evDetails.has_unavailable_sources)) {
                staleBadge.style.display = 'inline-flex';
                if (staleVal) staleVal.textContent = 'Data Stale (Source Unavailable)';
            } else {
                staleBadge.style.display = 'none';
            }
        }

        // Sync period switcher buttons
        const btn7d = document.getElementById('cnmRadarPeriod7dBtn');
        const btn14d = document.getElementById('cnmRadarPeriod14dBtn');
        if (btn7d && btn14d) {
            if (meta.period_type === '14d') {
                btn14d.classList.add('active');
                btn7d.classList.remove('active');
            } else {
                btn7d.classList.add('active');
                btn14d.classList.remove('active');
            }
        }

        // 2. Summary Cards
        const timerVal = document.getElementById('cnmRadarTimerVal');
        if (timerVal) {
            timerVal.innerHTML = '';
            if (timerStudy.is_available === false || timerStudy.current_hours === 'Unavailable') {
                timerVal.innerHTML = '<span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>';
            } else {
                timerVal.appendChild(document.createTextNode(Number(timerStudy.current_hours || 0).toFixed(1)));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = 'h';
                timerVal.appendChild(unit);
            }
        }
        const timerBadge = document.getElementById('cnmRadarTimerChangeBadge');
        if (timerBadge && timerStudy.change_label) timerBadge.textContent = timerStudy.change_label;

        const timerSub = document.getElementById('cnmRadarTimerSub');
        if (timerSub) {
            if (timerStudy.is_available === false) {
                timerSub.textContent = 'Timer records unavailable';
            } else {
                timerSub.textContent = (timerStudy.current_sessions_count || 0) + ' timed session(s)';
            }
        }

        const manualPill = document.getElementById('cnmRadarManualPill');
        if (manualPill) {
            manualPill.innerHTML = '';
            if (manualStudy.is_available === false || manualStudy.current_hours === 'Unavailable') {
                manualPill.innerHTML = '<span>Manual Logs: <strong style="color: #EF4444;">Unavailable</strong></span>';
            } else {
                const span = document.createElement('span');
                span.appendChild(document.createTextNode('Manual Logs: '));
                const b = document.createElement('strong');
                b.textContent = Number(manualStudy.current_hours || 0).toFixed(1) + 'h';
                span.appendChild(b);
                span.appendChild(document.createTextNode(' (separate)'));
                manualPill.appendChild(span);
            }
        }

        const qualVal = document.getElementById('cnmRadarQualDaysVal');
        if (qualVal) {
            qualVal.innerHTML = '';
            if (qualDays.is_available === false || qualDays.current_count === 'Unavailable') {
                qualVal.innerHTML = '<span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>';
            } else {
                qualVal.appendChild(document.createTextNode(qualDays.current_count || 0));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = '/ ' + (meta.period_days || 7) + ' days';
                qualVal.appendChild(unit);
            }
        }
        const qualBadge = document.getElementById('cnmRadarQualDaysChangeBadge');
        if (qualBadge && qualDays.change_label) qualBadge.textContent = qualDays.change_label;

        const qualSub = document.getElementById('cnmRadarQualDaysSub');
        if (qualSub) {
            qualSub.textContent = (qualDays.is_available === false) ? 'Activity records unavailable' : '≥10m study or ≥1 assessment';
        }

        const testVal = document.getElementById('cnmRadarTestVal');
        const testSub = document.getElementById('cnmRadarTestSub');
        if (testVal && testSub) {
            if (latestTest.is_available === false || latestTest.score_percentage === 'Unavailable') {
                testVal.innerHTML = '<span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>';
                testSub.textContent = 'Assessment source unavailable';
            } else if (latestTest.has_assessment) {
                testVal.innerHTML = '';
                testVal.appendChild(document.createTextNode(Number(latestTest.score_percentage || 0).toFixed(1)));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = '%';
                testVal.appendChild(unit);
                testSub.textContent = latestTest.label || '';
            } else {
                testVal.innerHTML = '<span style="font-size: 16px; color: #6B7280; font-weight: 600;">No Tests</span>';
                testSub.textContent = 'No recorded assessments in window';
            }
        }

        const todayTasksVal = document.getElementById('cnmRadarTodayTasksVal');
        const todayTasksSub = document.getElementById('cnmRadarTodayTasksSub');
        if (todayTasksVal) {
            todayTasksVal.innerHTML = '';
            if (todayPlan.is_available === false || todayPlan.today_pending_tasks === 'Unavailable') {
                todayTasksVal.innerHTML = '<span style="font-size: 20px; color: #EF4444; font-weight: 700;">Unavailable</span>';
            } else {
                todayTasksVal.appendChild(document.createTextNode(todayPlan.today_pending_tasks || 0));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = 'pending';
                todayTasksVal.appendChild(unit);
            }
        }
        if (todayTasksSub) {
            if (todayPlan.is_available === false) {
                todayTasksSub.textContent = 'Planner source unavailable';
            } else {
                todayTasksSub.textContent = `${todayPlan.today_total_tasks || 0} scheduled today (${todayPlan.all_time_pending_tasks || 0} all-time pending)`;
            }
        }

        // 3. Progress Over Time Timeline & Weekly Buckets
        renderProgressTimeline(pot.daily_timeline || [], activeMetric);
        renderWeeklyBuckets(pot.weekly_buckets || []);

        // 4. Subject View
        renderSubjects(subjView.subjects || []);

        // 5. Revision & Mistake Signals
        const rev = revMistakes.revision_tasks || {};
        const bugs = revMistakes.recorded_bug_categories || {};

        const revTot = document.getElementById('cnmRadarRevTotal');
        const revComp = document.getElementById('cnmRadarRevCompleted');
        const revPend = document.getElementById('cnmRadarRevPending');
        const revToday = document.getElementById('cnmRadarRevTodayRow');
        if (revTot) revTot.textContent = rev.total_scheduled || 0;
        if (revComp) revComp.textContent = rev.completed || 0;
        if (revPend) revPend.textContent = rev.pending || 0;
        if (revToday) {
            revToday.innerHTML = `Today’s Revision: <strong>${rev.today_scheduled || 0}</strong> scheduled (${rev.today_completed || 0} completed, ${rev.today_pending || 0} pending)`;
        }

        const bugsWrap = document.getElementById('cnmRadarBugsCard');
        if (bugsWrap) {
            const body = bugsWrap.querySelector('.cnm-radar-signal-body');
            if (body) {
                body.innerHTML = '';
                if (bugs.categories && bugs.categories.length > 0) {
                    const chipsWrap = document.createElement('div');
                    chipsWrap.className = 'cnm-radar-chips-list';
                    bugs.categories.forEach(b => {
                        const chip = document.createElement('span');
                        chip.className = 'cnm-radar-bug-chip';
                        chip.appendChild(document.createTextNode(b.category + ' '));
                        const strong = document.createElement('strong');
                        strong.textContent = `(${b.count})`;
                        chip.appendChild(strong);
                        chipsWrap.appendChild(chip);
                    });
                    body.appendChild(chipsWrap);
                } else {
                    const empty = document.createElement('div');
                    empty.className = 'cnm-radar-empty-note';
                    empty.textContent = 'No behavioral bugs logged in Bug Tracker yet.';
                    body.appendChild(empty);
                }
            }
        }

        // 6. Radar Evaluation
        const evalContent = document.getElementById('cnmRadarEvalContent');
        if (evalContent) {
            evalContent.innerHTML = '';
            if (radarEval.eligible && radarEval.radar_data) {
                // Render SVG radar chart
                const wrap = document.createElement('div');
                wrap.className = 'cnm-radar-chart-container';
                wrap.innerHTML = `<svg viewBox="0 0 400 400" class="cnm-radar-svg">
                    <polygon points="200,50 350,200 200,350 50,200" fill="none" stroke="#333" stroke-width="1"/>
                    <polygon points="200,100 300,200 200,300 100,200" fill="none" stroke="#222" stroke-width="1"/>
                    <polygon points="200,80 320,200 200,310 110,200" fill="rgba(214,175,54,0.15)" stroke="#D6AF36" stroke-width="2"/>
                </svg>`;
                evalContent.appendChild(wrap);
            } else {
                const emptyCard = document.createElement('div');
                emptyCard.className = 'cnm-radar-empty-state-card';
                emptyCard.id = 'cnmRadarEmptyState';
                emptyCard.innerHTML = `
                    <span class="cnm-radar-empty-icon">🧭</span>
                    <p class="cnm-radar-empty-title">More comparable assessment results are needed for a subject radar.</p>
                    <p class="cnm-radar-empty-subtitle">Log at least 3 comparable subject mock assessments to activate the radial subject balance view.</p>
                `;
                evalContent.appendChild(emptyCard);
            }
        }

        // 7. Observations & Suggested Action
        const obsListEl = document.getElementById('cnmRadarObservationsList');
        if (obsListEl && Array.isArray(insights.observations)) {
            obsListEl.innerHTML = '';
            insights.observations.forEach(o => {
                const item = document.createElement('div');
                item.className = 'cnm-radar-obs-item';

                const header = document.createElement('div');
                header.className = 'cnm-radar-obs-header';
                const title = document.createElement('h4');
                title.className = 'cnm-radar-obs-title';
                title.textContent = o.title || '';
                const periodSpan = document.createElement('span');
                periodSpan.className = 'cnm-radar-obs-period';
                periodSpan.textContent = o.period || '';
                header.appendChild(title);
                header.appendChild(periodSpan);
                item.appendChild(header);

                const stmt = document.createElement('p');
                stmt.className = 'cnm-radar-obs-statement';
                stmt.textContent = o.statement || '';
                item.appendChild(stmt);

                const meta = document.createElement('div');
                meta.className = 'cnm-radar-obs-meta';
                const sample = document.createElement('span');
                sample.className = 'cnm-radar-obs-sample';
                sample.textContent = 'Sample: ' + (o.sample_size || '');
                meta.appendChild(sample);

                if (Array.isArray(o.evidence_citations) && o.evidence_citations.length > 0) {
                    const sep = document.createElement('span');
                    sep.className = 'cnm-radar-obs-sep';
                    sep.textContent = '•';
                    meta.appendChild(sep);

                    const cites = document.createElement('span');
                    cites.className = 'cnm-radar-obs-cites';
                    cites.textContent = 'Citations: ' + o.evidence_citations.slice(0, 3).join(', ');
                    meta.appendChild(cites);
                }
                item.appendChild(meta);

                const lim = document.createElement('div');
                lim.className = 'cnm-radar-obs-limitation';
                lim.textContent = '⚠️ Limitation: ' + (o.limitations || '');
                item.appendChild(lim);

                obsListEl.appendChild(item);
            });
        }

        // Suggested Action
        const action = insights.suggested_action;
        const actionTitle = document.getElementById('cnmRadarActionTitle');
        const actionDesc = document.getElementById('cnmRadarActionDesc');
        const actionBtn = document.getElementById('cnmRadarActionBtn');
        if (action && actionTitle && actionDesc && actionBtn) {
            actionTitle.textContent = action.title || '';
            actionDesc.textContent = action.description || '';
            actionBtn.textContent = '⚡ ' + (action.action_label || 'View Action');
            actionBtn.setAttribute('href', action.action_url || '#');
            actionBtn.onclick = function(e) {
                if (window.navigateTo) {
                    e.preventDefault();
                    window.navigateTo((action.action_url || '').replace(/^#/, ''));
                } else {
                    window.location.hash = (action.action_url || '').replace(/^#/, '');
                }
            };
        }

        // 8. Evidence Details
        const timing = evDetails.timing_audit || {};
        const obsEl = document.getElementById('cnmRadarAuditObserved');
        const reconEl = document.getElementById('cnmRadarAuditReconstructed');
        const invEl = document.getElementById('cnmRadarAuditInvalid');
        const ovlEl = document.getElementById('cnmRadarAuditOverlap');
        if (obsEl) obsEl.textContent = `${timing.observed_timestamp_sessions || 0} session(s)`;
        if (reconEl) reconEl.textContent = `${timing.reconstructed_interval_sessions || 0} session(s)`;
        if (invEl) invEl.textContent = `${timing.invalid_timestamp_sessions || 0} session(s)`;
        if (ovlEl) ovlEl.textContent = `${timing.manual_timer_overlap_seconds || 0}s`;

        const citesWrap = document.getElementById('cnmRadarCitationChipsWrap');
        if (citesWrap && Array.isArray(evDetails.all_evidence_references)) {
            citesWrap.innerHTML = '';
            const refs = evDetails.all_evidence_references;
            refs.slice(0, 25).forEach(r => {
                const chip = document.createElement('span');
                chip.className = 'cnm-op-cite-chip';
                chip.textContent = r;
                citesWrap.appendChild(chip);
            });
            if (refs.length > 25) {
                const moreChip = document.createElement('span');
                moreChip.className = 'cnm-op-cite-chip';
                moreChip.textContent = `+${refs.length - 25} more records`;
                citesWrap.appendChild(moreChip);
            }
        }
    }

    function renderProgressTimeline(timeline, metricKey) {
        const grid = document.getElementById('cnmRadarTimelineGrid');
        if (!grid) return;
        grid.innerHTML = '';

        timeline.forEach(d => {
            const card = document.createElement('div');
            card.className = 'cnm-radar-day-card ' + (d.is_qualifying ? 'is-qualifying' : 'is-inactive');

            const header = document.createElement('div');
            header.className = 'cnm-radar-day-header';
            const dayName = document.createElement('span');
            dayName.className = 'cnm-radar-day-name';
            dayName.textContent = d.day_name || '';
            const dayDate = document.createElement('span');
            dayDate.className = 'cnm-radar-day-date';
            dayDate.textContent = d.day_label || '';
            header.appendChild(dayName);
            header.appendChild(dayDate);
            card.appendChild(header);

            const metricVal = document.createElement('div');
            metricVal.className = 'cnm-radar-day-metric-val';

            if (metricKey === 'timer_study') {
                metricVal.appendChild(document.createTextNode(d.timer_minutes || 0));
                const sm = document.createElement('small');
                sm.textContent = 'm';
                metricVal.appendChild(sm);
            } else if (metricKey === 'qualifying_days') {
                if (d.is_qualifying) {
                    metricVal.textContent = '1';
                    const sm = document.createElement('small');
                    sm.textContent = ' active day';
                    metricVal.appendChild(sm);
                } else {
                    metricVal.innerHTML = '<span style="font-size:12px; color:#6B7280; font-weight:600;">No activity recorded</span>';
                }
            } else if (metricKey === 'assessment_scores') {
                if (d.tests && d.tests.length > 0) {
                    metricVal.textContent = d.tests[0].score_percentage + '%';
                } else {
                    metricVal.innerHTML = '<span style="font-size:12px; color:#6B7280;">No tests</span>';
                }
            }
            card.appendChild(metricVal);

            const tagDiv = document.createElement('div');
            tagDiv.className = 'cnm-radar-day-tag';
            if (d.is_qualifying) {
                tagDiv.innerHTML = '<span class="cnm-radar-badge-active">Active</span>';
            } else {
                tagDiv.innerHTML = '<span class="cnm-radar-badge-inactive">No Record</span>';
            }
            card.appendChild(tagDiv);

            if (d.tests && d.tests.length > 0) {
                const testsDiv = document.createElement('div');
                testsDiv.className = 'cnm-radar-day-tests';
                d.tests.forEach(t => {
                    const chip = document.createElement('span');
                    chip.className = 'cnm-radar-test-chip';
                    chip.title = `${t.test_name}: ${t.score_percentage}%`;
                    chip.textContent = `📝 ${t.score_percentage}%`;
                    testsDiv.appendChild(chip);
                });
                card.appendChild(testsDiv);
            }

            grid.appendChild(card);
        });
    }

    function renderWeeklyBuckets(buckets) {
        const grid = document.getElementById('cnmRadarWeeklyGrid');
        if (!grid) return;
        grid.innerHTML = '';

        buckets.forEach(wb => {
            const box = document.createElement('div');
            box.className = 'cnm-radar-week-box ' + (wb.is_covered ? '' : 'is-uncovered');

            const header = document.createElement('div');
            header.className = 'cnm-radar-week-header';
            const label = document.createElement('span');
            label.className = 'cnm-radar-week-label';
            label.textContent = wb.label || '';
            header.appendChild(label);
            box.appendChild(header);

            const val = document.createElement('div');
            val.className = 'cnm-radar-week-val';
            val.appendChild(document.createTextNode(wb.timer_hours || 0));
            const sm = document.createElement('small');
            sm.textContent = 'h';
            val.appendChild(sm);
            box.appendChild(val);

            const sub = document.createElement('div');
            sub.className = 'cnm-radar-week-sub';
            sub.textContent = `${wb.qualifying_days || 0}/7 active days`;
            box.appendChild(sub);

            const score = document.createElement('div');
            if (wb.tests_count > 0 && wb.average_score_pct !== null) {
                score.className = 'cnm-radar-week-score';
                score.textContent = `📝 Avg: ${wb.average_score_pct}% (${wb.tests_count} tests)`;
            } else {
                score.className = 'cnm-radar-week-score cnm-radar-score-empty';
                score.textContent = 'No test scores';
            }
            box.appendChild(score);

            if (!wb.is_covered) {
                const unc = document.createElement('div');
                unc.className = 'cnm-radar-uncovered-tag';
                unc.textContent = 'Pre-registration';
                box.appendChild(unc);
            }

            grid.appendChild(box);
        });
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function renderSubjects(subjects) {
        const grid = document.getElementById('cnmRadarSubjectsGrid');
        if (!grid) return;
        grid.innerHTML = '';

        subjects.forEach(s => {
            const card = document.createElement('div');
            card.className = 'cnm-radar-subject-card';

            const header = document.createElement('div');
            header.className = 'cnm-radar-subject-header';
            const nameWrap = document.createElement('div');
            nameWrap.className = 'cnm-radar-subject-name';
            nameWrap.innerHTML = `<span class="cnm-radar-subject-bullet">•</span><h3>${escapeHtml(s.subject_name || '')}</h3>`;
            const badge = document.createElement('div');
            badge.className = 'cnm-radar-subject-timer-badge';
            badge.textContent = `⏱️ ${s.timer_study_hours || 0}h timer`;
            header.appendChild(nameWrap);
            header.appendChild(badge);
            card.appendChild(header);

            const statsRow = document.createElement('div');
            statsRow.className = 'cnm-radar-subject-stats-row';
            statsRow.innerHTML = `
                <div class="cnm-radar-sub-stat">
                    <span class="cnm-radar-sub-label">Manual Study</span>
                    <span class="cnm-radar-sub-val">${escapeHtml(s.manual_study_hours || 0)}h</span>
                </div>
                <div class="cnm-radar-sub-stat">
                    <span class="cnm-radar-sub-label">Planner Tasks</span>
                    <span class="cnm-radar-sub-val">${escapeHtml(s.planner_completed || 0)} / ${escapeHtml(s.planner_total_tasks || 0)} completed</span>
                </div>
            `;
            card.appendChild(statsRow);

            const scoreSec = document.createElement('div');
            scoreSec.className = 'cnm-radar-subject-scores-section';
            scoreSec.innerHTML = '<span class="cnm-radar-scores-title">VERIFIED ASSESSMENT EVIDENCE:</span>';

            if (s.has_assessment_data && s.recent_scores && s.recent_scores.length > 0) {
                const list = document.createElement('div');
                list.className = 'cnm-radar-scores-list';
                s.recent_scores.forEach(sc => {
                    const item = document.createElement('div');
                    item.className = 'cnm-radar-score-item';
                    const scopeBadge = sc.scope ? `<span class="cnm-radar-scope-badge">${escapeHtml(sc.scope)}</span>` : '';
                    if (sc.score_percentage !== null) {
                        item.innerHTML = `
                            <div class="cnm-radar-score-left">
                                <span class="cnm-radar-score-name">${escapeHtml(sc.test_name || '')}</span>
                                <span class="cnm-radar-score-date">${escapeHtml(sc.date || '')}</span>
                                ${scopeBadge}
                            </div>
                            <div class="cnm-radar-score-right">
                                <span class="cnm-radar-score-pct">${escapeHtml(sc.score_percentage)}%</span>
                                <span class="cnm-radar-score-marks">(${escapeHtml(sc.marks_obtained || 0)} / ${escapeHtml(sc.max_marks || 100)})</span>
                            </div>
                        `;
                    } else {
                        item.innerHTML = `
                            <div class="cnm-radar-score-left">
                                <span class="cnm-radar-score-name">${escapeHtml(sc.test_name || '')}</span>
                                <span class="cnm-radar-score-date">${escapeHtml(sc.date || '')}</span>
                                ${scopeBadge}
                            </div>
                            <div class="cnm-radar-score-right">
                                <span class="cnm-radar-score-pct" style="color: #F59E0B; font-size: 11px;">${escapeHtml(sc.marks_obtained || 0)} marks (raw)</span>
                            </div>
                        `;
                    }
                    list.appendChild(item);
                });
                scoreSec.appendChild(list);
            } else {
                const empty = document.createElement('div');
                empty.className = 'cnm-radar-score-empty-box';
                empty.textContent = s.score_empty_state || 'No assessment scores recorded for this subject in window';
                scoreSec.appendChild(empty);
            }
            card.appendChild(scoreSec);

            grid.appendChild(card);
        });
    }

    // Period switcher buttons
    const btn7d = document.getElementById('cnmRadarPeriod7dBtn');
    const btn14d = document.getElementById('cnmRadarPeriod14dBtn');
    if (btn7d) {
        btn7d.addEventListener('click', function() {
            window.refreshProgressRadarReadModel('7d');
        });
    }
    if (btn14d) {
        btn14d.addEventListener('click', function() {
            window.refreshProgressRadarReadModel('14d');
        });
    }

    // Metric tabs switcher
    const tabTimer = document.getElementById('cnmRadarTabTimer');
    const tabDays = document.getElementById('cnmRadarTabDays');
    const tabScores = document.getElementById('cnmRadarTabScores');
    const metricInfo = document.getElementById('cnmRadarMetricInfo');

    function setActiveMetricTab(key) {
        activeMetric = key;
        [tabTimer, tabDays, tabScores].forEach(t => { if (t) t.classList.remove('active'); });

        if (key === 'timer_study') {
            if (tabTimer) tabTimer.classList.add('active');
            if (metricInfo) metricInfo.innerHTML = 'Displaying: <strong>Timer-Recorded Study Minutes</strong> across each complete day in the evaluation window.';
        } else if (key === 'qualifying_days') {
            if (tabDays) tabDays.classList.add('active');
            if (metricInfo) metricInfo.innerHTML = 'Displaying: <strong>Days with Recorded Activity</strong> (qualifying days marked Active).';
        } else if (key === 'assessment_scores') {
            if (tabScores) tabScores.classList.add('active');
            if (metricInfo) metricInfo.innerHTML = 'Displaying: <strong>Assessment Score History</strong> for tests completed on each day.';
        }

        // Re-render current timeline with newly selected metric
        if (cachedRadarData && cachedRadarData.progress_over_time) {
            renderProgressTimeline(cachedRadarData.progress_over_time.daily_timeline || [], activeMetric);
        } else {
            window.refreshProgressRadarReadModel(activePeriod);
        }
    }

    if (tabTimer) tabTimer.addEventListener('click', () => setActiveMetricTab('timer_study'));
    if (tabDays) tabDays.addEventListener('click', () => setActiveMetricTab('qualifying_days'));
    if (tabScores) tabScores.addEventListener('click', () => setActiveMetricTab('assessment_scores'));

    // Navigation and refresh event listeners
    window.addEventListener('cnm:page:changed', function(e) {
        const targetId = (e && e.detail && e.detail.targetId) ? e.detail.targetId : '';
        if (targetId === 'rewire-radar' || targetId === 'progress-radar' || targetId === 'radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    window.addEventListener('cnm:planner-updated', function() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    window.addEventListener('cnm:focus-block-completed', function() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    window.addEventListener('cnm:identity-audit-saved', function() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    function checkAndRefreshRadarRoute() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar' || window.location.hash === '#radar') {
            window.refreshProgressRadarReadModel();
        }
    }
    window.addEventListener('hashchange', checkAndRefreshRadarRoute);
    window.addEventListener('popstate', checkAndRefreshRadarRoute);

    // Watch for display change on #page-rewire-radar via MutationObserver
    const pageContainer = document.getElementById('page-rewire-radar');
    if (pageContainer && window.MutationObserver) {
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(m) {
                if (m.type === 'attributes' && m.attributeName === 'style') {
                    if (pageContainer.style.display !== 'none') {
                        window.refreshProgressRadarReadModel();
                    }
                }
            });
        });
        observer.observe(pageContainer, { attributes: true });
    }
})();
</script>
