<?php
/**
 * Component: REWIRE -> Operator Profile (Evidence-Based Study Style & Behavioural System V1)
 * Theme: Black / Gold Premium Dashboard (#D6AF36)
 */
include_once __DIR__ . '/_rewire-shared.php';

$studentId        = (int) ($dto->studentId ?? get_current_user_id());
$readModelService = cnm_app(\CNM\Dashboard\Services\OperatorProfileReadModelService::class);
$profile          = $readModelService->buildProfile($studentId);

$meta             = $profile['meta'];
$identity         = $profile['student_identity'];
$recordedStudy    = $profile['recorded_study'];
$hist14           = $recordedStudy['historical_14_days'];
$todayAct         = $recordedStudy['today'];
$timingAudit      = $profile['timing_audit'];
$planner          = $profile['current_planning_snapshot'];
$academic         = $profile['academic_assessments'];
$observation      = $profile['evidence_observation'];
$suggestedAction  = $profile['suggested_action'];
$evidenceMeta     = $profile['evidence_meta'];
$sourceStatus     = $profile['source_status'] ?? [];
?>

<div class="cnm-operator-v1-layout" id="rewireOperatorProfileWrapper" data-today-recorded-secs="<?php echo (int) ($todayAct['total_study_seconds'] ?? 0); ?>">

    <!-- 1. Header -->
    <div class="cnm-op-header">
        <div class="cnm-op-header-left">
            <span class="cnm-op-eyebrow">REWIRE • OPERATOR PROFILE</span>
            <h1 class="cnm-op-title">Operator Profile</h1>
            <p class="cnm-op-subtitle">
                An objective overview of your study habits, daily rhythm, and execution pace based on your recorded sessions and current planner.
            </p>
        </div>
        <div class="cnm-op-header-badges">
            <div class="cnm-op-meta-pill" id="cnmOpWindowPill">
                <span class="cnm-op-pill-label">Window:</span>
                <span class="cnm-op-pill-val" id="cnmOpWindowVal"><?php echo esc_html($meta['observation_window']['historical_start']); ?> → <?php echo esc_html($meta['observation_window']['historical_end']); ?></span>
            </div>
            <div class="cnm-op-meta-pill" id="cnmOpTzPill">
                <span class="cnm-op-pill-label">TZ:</span>
                <span class="cnm-op-pill-val" id="cnmOpTzVal"><?php echo esc_html($meta['timezone']); ?></span>
            </div>
            <div class="cnm-op-meta-pill cnm-op-pill-gold">
                <span class="cnm-op-pill-label">Exam:</span>
                <span class="cnm-op-pill-val"><?php echo esc_html($userTargetExam); ?></span>
            </div>
            <div class="cnm-op-meta-pill cnm-op-pill-stale" id="cnmOpStaleBadge" style="display: none; border-color: rgba(239, 68, 68, 0.5); background: rgba(239, 68, 68, 0.12); color: #f87171;">
                <span class="cnm-op-pill-label" style="color: #f87171;">⚠️</span>
                <span class="cnm-op-pill-val" id="cnmOpStaleVal" style="color: #fca5a5; font-weight: 600;">Data Stale (Sync Failed)</span>
            </div>
        </div>
    </div>

    <!-- 2. Student Identity Statement (Student-Written, Separate from Observations) -->
    <div class="cnm-op-card cnm-op-identity-card" id="cnmOpIdentityCard">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">🎯</span>
                <h2 class="cnm-op-card-title">Student Identity Statement</h2>
            </div>
            <span class="cnm-op-badge-subtle">Student-Authored Aspiration</span>
        </div>

        <div class="cnm-op-identity-content" id="cnmOpIdentityContent">
        <?php if (!empty($identity['statement'])): ?>
            <div class="cnm-op-identity-body">
                <blockquote class="cnm-op-identity-quote">
                    “<?php echo esc_html($identity['statement']); ?>”
                </blockquote>
                <div class="cnm-op-identity-meta">
                    <span class="cnm-op-meta-item">
                        Focus Dimension: <strong><?php echo esc_html($identity['category']); ?></strong>
                    </span>
                    <span class="cnm-op-meta-sep">•</span>
                    <span class="cnm-op-meta-item">
                        Last Affirmed: <?php echo esc_html(substr($identity['updated_at'], 0, 10)); ?>
                    </span>
                    <span class="cnm-op-meta-sep">•</span>
                    <a href="#identity-audit" class="cnm-op-link-gold" id="cnmOpUpdateIdentityLink" data-target="identity-audit" onclick="if(window.navigateTo){event.preventDefault();window.navigateTo('identity-audit');}else{window.location.hash='identity-audit';}">
                        Update in Identity Audit →
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="cnm-op-empty-state">
                <p class="cnm-op-empty-text">No personal identity statement recorded yet.</p>
                <a href="#identity-audit" class="cnm-op-btn-gold-sm" id="cnmOpEstablishIdentityBtn" data-target="identity-audit" onclick="if(window.navigateTo){event.preventDefault();window.navigateTo('identity-audit');}else{window.location.hash='identity-audit';}">
                    Establish Statement in Identity Audit →
                </a>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <!-- 3. Recorded Study Overview (14 Complete Days + Today Separately) -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">⏱️</span>
                <h2 class="cnm-op-card-title">Recorded Study Overview</h2>
            </div>
            <span class="cnm-op-badge-subtle">Previous 14 Complete Days + Today</span>
        </div>

        <!-- 4-Stat Strip -->
        <div class="cnm-op-stats-grid">
            <div class="cnm-op-stat-box" id="cnmOpStatHistTimer">
                <span class="cnm-op-stat-label">Timer-Recorded Study</span>
                <div class="cnm-op-stat-value">
                    <span id="cnmOpHistTimerVal"><?php echo esc_html(number_format($hist14['timer_hours'], 1)); ?></span><span class="cnm-op-stat-unit">hrs</span>
                </div>
                <span class="cnm-op-stat-subtext" id="cnmOpHistTimerSub">
                    <?php echo (int) $hist14['timer_sessions_count']; ?> timed focus sessions
                </span>
            </div>

            <div class="cnm-op-stat-box" id="cnmOpStatHistManual">
                <span class="cnm-op-stat-label">Manually Reported Study</span>
                <div class="cnm-op-stat-value">
                    <span id="cnmOpHistManualVal"><?php echo esc_html(number_format($hist14['manual_hours'], 1)); ?></span><span class="cnm-op-stat-unit">hrs</span>
                </div>
                <span class="cnm-op-stat-subtext" id="cnmOpHistManualSub">
                    <?php echo (int) $hist14['manual_sessions_count']; ?> self-reported study logs
                </span>
            </div>

            <div class="cnm-op-stat-box" id="cnmOpStatQualifyingDays">
                <span class="cnm-op-stat-label">Days with recorded activity</span>
                <div class="cnm-op-stat-value cnm-op-val-gold" id="cnmOpQualifyingDaysVal">
                    <?php echo (int) $hist14['qualifying_study_days_count']; ?><span class="cnm-op-stat-unit">/ 14 days</span>
                </div>
                <span class="cnm-op-stat-subtext">Days with ≥10 mins of study or assessment (resets excluded)</span>
            </div>

            <div class="cnm-op-stat-box cnm-op-stat-today" id="cnmOpStatToday">
                <div class="cnm-op-today-tag">IN-PROGRESS DAY</div>
                <span class="cnm-op-stat-label">Today's Recorded Activity</span>
                <div class="cnm-op-stat-value cnm-op-stat-split-val" id="cnmOpTodaySplitVal" data-timer-seconds="<?php echo (int) ($todayAct['timer_seconds'] ?? 0); ?>" title="<?php echo (int) ($todayAct['timer_seconds'] ?? 0); ?>s timer / <?php echo (int) ($todayAct['manual_seconds'] ?? 0); ?>s manual">
                    <span class="cnm-op-val-part"><?php echo esc_html(number_format($todayAct['timer_hours'], 1)); ?><small>h timer</small></span>
                    <span class="cnm-op-val-sep">/</span>
                    <span class="cnm-op-val-part"><?php echo esc_html(number_format($todayAct['manual_hours'], 1)); ?><small>h manual</small></span>
                </div>
                <span class="cnm-op-stat-subtext" id="cnmOpTodaySubtext">
                    <?php echo (int) $todayAct['timer_sessions_count']; ?> timer + <?php echo (int) $todayAct['manual_sessions_count']; ?> manual logs (separate)
                </span>
            </div>
        </div>

        <!-- 14-Day Activity Rhythm Strip -->
        <div class="cnm-op-rhythm-section">
            <span class="cnm-op-subheading">14-Day Activity Rhythm (Daily Recorded Time)</span>
            <div class="cnm-op-rhythm-strip" id="cnmOpRhythmStrip">
                <?php foreach ($hist14['daily_breakdown'] as $d): ?>
                    <div class="cnm-op-day-node <?php echo $d['is_qualifying'] ? 'is-active' : 'is-inactive'; ?>" title="<?php echo esc_attr($d['date']); ?>: <?php echo (int) $d['timer_minutes']; ?>m timer, <?php echo (int) $d['manual_minutes']; ?>m manual, <?php echo (int) $d['tests_count']; ?> tests, <?php echo (int) $d['resets_count']; ?> resets (separate)">
                        <span class="cnm-op-day-dot"></span>
                        <span class="cnm-op-day-date"><?php echo esc_html(substr($d['date'], 5)); ?></span>
                        <span class="cnm-op-day-val"><?php echo (int) ($d['timer_minutes'] + $d['manual_minutes']); ?>m</span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- 4. Current Planning Snapshot -->
    <div class="cnm-op-card">
        <div class="cnm-op-card-header">
            <div class="cnm-op-card-title-wrap">
                <span class="cnm-op-icon-tag">📋</span>
                <h2 class="cnm-op-card-title">Current Planning Snapshot</h2>
            </div>
            <span class="cnm-op-badge-subtle">Current Planner State</span>
        </div>

        <p class="cnm-op-card-disclaimer">
            Reflects your current Weekly Power Planner schedule. Completed and pending tasks update as you check off items in your planner.
        </p>

        <div class="cnm-op-planner-grid">
            <div class="cnm-op-planner-stat">
                <span class="cnm-op-planner-num cnm-op-val-gold"><?php echo (int) $planner['today_pending_tasks']; ?></span>
                <span class="cnm-op-planner-lbl">Pending Today</span>
                <span class="cnm-op-planner-sub"><?php echo (int) $planner['today_total_tasks']; ?> scheduled for today</span>
            </div>
            <div class="cnm-op-planner-stat">
                <span class="cnm-op-planner-num"><?php echo (int) $planner['pending_tasks']; ?></span>
                <span class="cnm-op-planner-lbl">Overall Pending</span>
                <span class="cnm-op-planner-sub">Across all scheduled dates</span>
            </div>
            <div class="cnm-op-planner-stat">
                <span class="cnm-op-planner-num"><?php echo (int) $planner['total_scheduled_tasks']; ?></span>
                <span class="cnm-op-planner-lbl">Total Scheduled</span>
                <span class="cnm-op-planner-sub">All dates in planner</span>
            </div>
            <div class="cnm-op-planner-stat">
                <span class="cnm-op-planner-num cnm-op-val-success"><?php echo (int) $planner['completed_tasks']; ?></span>
                <span class="cnm-op-planner-lbl">Completed</span>
                <span class="cnm-op-planner-sub">All dates in planner</span>
            </div>
        </div>

        <div class="cnm-op-subjects-wrap" id="cnmOpSubjectsWrap" style="<?php echo empty($planner['subjects_breakdown']) ? 'display: none;' : ''; ?>">
            <span class="cnm-op-subheading">Subject Distribution in Planner:</span>
            <div class="cnm-op-subject-pills" id="cnmOpSubjectPills">
                <?php foreach ($planner['subjects_breakdown'] ?? [] as $sName => $sData): ?>
                    <span class="cnm-op-subj-pill">
                        <strong><?php echo esc_html($sName); ?>:</strong> <?php echo (int) $sData['total']; ?> task(s) (<?php echo (int) $sData['completed']; ?> completed)
                    </span>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="cnm-op-card-actions">
            <a href="#refocus-planner" class="cnm-op-link-gold" onclick="if(window.navigateTo){window.navigateTo('refocus-planner');}else{window.location.hash='refocus-planner';}">
                Open Power Planner →
            </a>
        </div>
    </div>

    <!-- 5. Observation & Next Practical Action (2-Column Grid) -->
    <div class="cnm-op-split-grid">
        <!-- Evidence-Backed Observation -->
        <div class="cnm-op-card cnm-op-obs-card">
            <div class="cnm-op-card-header">
                <div class="cnm-op-card-title-wrap">
                    <span class="cnm-op-icon-tag">🔍</span>
                    <h3 class="cnm-op-card-title">Evidence-Backed Observation</h3>
                </div>
                <span class="cnm-op-badge-subtle"><?php echo esc_html($observation['sample_size']); ?></span>
            </div>

            <div class="cnm-op-obs-body">
                <h4 class="cnm-op-obs-title"><?php echo esc_html($observation['title']); ?></h4>
                <p class="cnm-op-obs-statement">
                    <?php echo esc_html($observation['statement']); ?>
                </p>

                <?php if (!empty($observation['evidence_citations'])): ?>
                    <div class="cnm-op-citations">
                        <span class="cnm-op-cite-label">Traceable Evidence:</span>
                        <div class="cnm-op-cite-chips">
                            <?php foreach ($observation['evidence_citations'] as $cite): ?>
                                <span class="cnm-op-cite-chip"><?php echo esc_html($cite); ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Recommended Practical Next Action -->
        <div class="cnm-op-card cnm-op-action-card">
            <div class="cnm-op-card-header">
                <div class="cnm-op-card-title-wrap">
                    <span class="cnm-op-icon-tag">⚡</span>
                    <h3 class="cnm-op-card-title">Recommended Next Step</h3>
                </div>
                <span class="cnm-op-badge-gold">Execution Priority</span>
            </div>

            <div class="cnm-op-action-body">
                <h4 class="cnm-op-action-title"><?php echo esc_html($suggestedAction['title']); ?></h4>
                <p class="cnm-op-action-desc">
                    <?php echo esc_html($suggestedAction['description']); ?>
                </p>

                <div class="cnm-op-action-btn-wrap">
                    <a href="<?php echo esc_attr($suggestedAction['action_url']); ?>" class="cnm-op-btn-gold" id="cnmOpSuggestedActionBtn" onclick="if(window.navigateTo){window.navigateTo('<?php echo esc_js(ltrim($suggestedAction['action_url'], '#')); ?>');}else{window.location.hash='<?php echo esc_js(ltrim($suggestedAction['action_url'], '#')); ?>';}">
                        ⚡ <?php echo esc_html($suggestedAction['action_label']); ?>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- 6. Recent Academic Assessments -->
    <?php if (!empty($academic['recent_tests'])): ?>
        <div class="cnm-op-card">
            <div class="cnm-op-card-header">
                <div class="cnm-op-card-title-wrap">
                    <span class="cnm-op-icon-tag">📊</span>
                    <h2 class="cnm-op-card-title">Recent Academic Assessments</h2>
                </div>
                <?php if (!empty($academic['has_comparable_cohort']) && $academic['delta_percentage_points'] !== null): ?>
                    <span class="cnm-op-badge-gold">
                        Descriptive Difference: <?php echo $academic['delta_percentage_points'] >= 0 ? '+' : ''; ?><?php echo esc_html(number_format($academic['delta_percentage_points'], 1)); ?> pp (Observational)
                    </span>
                <?php else: ?>
                    <span class="cnm-op-badge-subtle">Recent Scores Only (No Improvement Claim)</span>
                <?php endif; ?>
            </div>

            <p class="cnm-op-card-disclaimer">
                Methodology & Comparability: <?php echo esc_html($academic['note']); ?>
            </p>

            <div class="cnm-op-tests-table-wrap">
                <table class="cnm-op-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Assessment Name</th>
                            <th>Stream</th>
                            <th>Type</th>
                            <th>Scope</th>
                            <th>Max Marks</th>
                            <th>Score</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($academic['recent_tests'] as $t): ?>
                            <tr>
                                <td><?php echo esc_html($t['date']); ?></td>
                                <td><strong><?php echo esc_html($t['name']); ?></strong></td>
                                <td><?php echo esc_html($t['stream']); ?></td>
                                <td><?php echo esc_html($t['test_type']); ?></td>
                                <td><?php echo esc_html($t['test_scope']); ?></td>
                                <td><?php echo (int) $t['max_marks']; ?></td>
                                <td class="cnm-op-td-score"><?php echo esc_html(number_format($t['score_pct'], 1)); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- 7. Expandable "Why am I seeing this?" Evidence & Methodology Drawer -->
    <details class="cnm-op-evidence-drawer" id="cnmOpEvidenceDrawer">
        <summary class="cnm-op-drawer-summary" id="cnmOpEvidenceSummary">
            <span>🛡️ Why am I seeing this? (Evidence Methodology & Limitations)</span>
            <span class="cnm-op-drawer-arrow">▾</span>
        </summary>
        <div class="cnm-op-drawer-content" id="cnmOpEvidenceContent">
            <?php
            $unavailableSources = [];
            foreach ($sourceStatus as $srcKey => $srcInfo) {
                if (($srcInfo['status'] ?? '') === 'source_unavailable') {
                    $unavailableSources[] = $srcKey . (!empty($srcInfo['error']) ? " ({$srcInfo['error']})" : '');
                }
            }
            ?>
            <div class="cnm-op-source-warning" id="cnmOpSourceWarning" style="<?php echo empty($unavailableSources) ? 'display: none;' : ''; ?>">
                ⚠️ <strong>Data Source Notice:</strong> Some telemetry sources are currently unavailable: <span id="cnmOpSourceWarningList"><?php echo esc_html(implode(', ', $unavailableSources)); ?></span>. Calculations reflect accessible sources without silent omission.
            </div>

            <div class="cnm-op-drawer-grid">
                <div>
                    <h4 class="cnm-op-drawer-subtitle">Computation Parameters</h4>
                    <ul class="cnm-op-drawer-list">
                        <li><strong>Engine Version:</strong> <span id="cnmOpParamVersion"><?php echo esc_html($meta['calculation_version']); ?></span></li>
                        <li><strong>Baseline Timezone:</strong> <span id="cnmOpParamTz"><?php echo esc_html($meta['timezone']); ?></span></li>
                        <li><strong>Generated Timestamp:</strong> <span id="cnmOpGeneratedAtVal"><?php echo esc_html($meta['generated_at']); ?></span></li>
                        <li><strong>Historical Window:</strong> <span id="cnmOpParamHistWindow">14 complete days (<?php echo esc_html($meta['observation_window']['historical_start']); ?> to <?php echo esc_html($meta['observation_window']['historical_end']); ?>)</span></li>
                        <li><strong>Preceding Window:</strong> <span id="cnmOpParamPrecedingWindow">Preceding 14 complete days (<?php echo esc_html($meta['observation_window']['preceding_start'] ?? ''); ?> to <?php echo esc_html($meta['observation_window']['preceding_end'] ?? ''); ?>)</span></li>
                        <li><strong>In-Progress Window:</strong> <span id="cnmOpParamTodayWindow">Separate today bucket (<?php echo esc_html($meta['observation_window']['today']); ?>)</span></li>
                    </ul>
                </div>
                <div>
                    <h4 class="cnm-op-drawer-subtitle">Timing & Telemetry Audit</h4>
                    <ul class="cnm-op-drawer-list">
                        <li><strong>Observed Timestamps:</strong> <span id="cnmOpAuditObserved"><?php echo (int) $timingAudit['observed_timestamp_sessions']; ?> session(s) with both started_at and completed_at</span></li>
                        <li><strong>Reconstructed Intervals:</strong> <span id="cnmOpAuditReconstructed"><?php echo (int) $timingAudit['reconstructed_interval_sessions']; ?> session(s) estimated from completed_at - duration_seconds</span></li>
                        <li><strong>Invalid Timestamps:</strong> <span id="cnmOpAuditInvalid"><?php echo (int) ($timingAudit['invalid_timestamp_sessions'] ?? 0); ?> session(s) excluded due to missing/corrupted timestamps</span></li>
                        <li><strong>Active Time Accounting:</strong> Estimated active allocation (pause sub-intervals are unpersisted; combined totals carry unresolved overlap and are reported separately).</li>
                        <li><strong>Planner State Notice:</strong> Reflects current planner schedule. Individual block mutations are not historically tracked.</li>
                        <li><strong>Academic Comparability:</strong> Comparison requires verified matching cohort metadata across both 14-day windows; matching max marks alone does not prove difficulty parity.</li>
                        <li><strong>Manual/Timer Overlap:</strong> <span id="cnmOpAuditOverlap"><?php echo (int) $timingAudit['manual_timer_overlap_seconds']; ?>s potential overlap between manual logs and timer sessions</span></li>
                        <li><strong>Midnight Slicing:</strong> Sessions crossing 00:00:00 Asia/Kolkata are split proportionally across calendar days</li>
                        <li><strong>Resets Accounting:</strong> <span id="cnmOpAuditResets">Resets are tracked separately (<?php echo (int) ($timingAudit['resets_summary']['total_resets_14d'] ?? 0); ?> recorded) and excluded from study-day qualification.</span></li>
                    </ul>
                </div>
            </div>

            <div class="cnm-op-drawer-citations" id="cnmOpDrawerCitationsWrap" style="<?php echo empty($evidenceMeta['all_evidence_references']) ? 'display: none;' : ''; ?>">
                <h4 class="cnm-op-drawer-subtitle" id="cnmOpDrawerCitationsTitle">Evaluated Citation Ledger (<?php echo count($evidenceMeta['all_evidence_references'] ?? []); ?> records):</h4>
                <div class="cnm-op-cite-chips" id="cnmOpDrawerCitationsChips">
                    <?php foreach (array_slice($evidenceMeta['all_evidence_references'] ?? [], 0, 20) as $ref): ?>
                        <span class="cnm-op-cite-chip"><?php echo esc_html($ref); ?></span>
                    <?php endforeach; ?>
                    <?php if (count($evidenceMeta['all_evidence_references'] ?? []) > 20): ?>
                        <span class="cnm-op-cite-chip">+<?php echo count($evidenceMeta['all_evidence_references']) - 20; ?> more</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </details>

</div>

<style>
/* CNM Operator Profile V1 - Black & Gold Design System */
.cnm-operator-v1-layout {
    width: 100%;
    max-width: 1200px;
    margin: 0 auto;
    padding: 24px;
    color: #FFFFFF;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    animation: cnmFadeIn 0.25s ease-in-out;
}

/* Header */
.cnm-op-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #1A1A1A;
    flex-wrap: wrap;
    gap: 16px;
}
.cnm-op-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.2px;
    color: #D6AF36;
    text-transform: uppercase;
}
.cnm-op-title {
    font-size: 28px;
    font-weight: 800;
    margin: 4px 0 6px 0;
    color: #FFFFFF;
}
.cnm-op-subtitle {
    font-size: 14px;
    color: #A1A1AA;
    margin: 0;
    max-width: 650px;
    line-height: 1.5;
}
.cnm-op-header-badges {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.cnm-op-meta-pill {
    background: #101010;
    border: 1px solid #1A1A1A;
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 12px;
    color: #A1A1AA;
}
.cnm-op-meta-pill strong, .cnm-op-pill-val {
    color: #FFFFFF;
    font-weight: 600;
}
.cnm-op-pill-gold {
    border-color: rgba(214, 175, 54, 0.4);
    background: rgba(214, 175, 54, 0.08);
}
.cnm-op-pill-gold .cnm-op-pill-val {
    color: #D6AF36;
}

/* Cards */
.cnm-op-card {
    background: #101010;
    border: 1px solid #1A1A1A;
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 24px;
}
.cnm-op-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
    flex-wrap: wrap;
    gap: 12px;
}
.cnm-op-card-title-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
}
.cnm-op-icon-tag {
    font-size: 20px;
}
.cnm-op-card-title {
    font-size: 18px;
    font-weight: 700;
    color: #FFFFFF;
    margin: 0;
}
.cnm-op-badge-subtle {
    font-size: 11px;
    color: #6B7280;
    background: rgba(255, 255, 255, 0.04);
    padding: 4px 10px;
    border-radius: 6px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.cnm-op-badge-gold {
    font-size: 11px;
    color: #D6AF36;
    background: rgba(214, 175, 54, 0.12);
    border: 1px solid rgba(214, 175, 54, 0.3);
    padding: 4px 10px;
    border-radius: 6px;
    font-weight: 700;
    text-transform: uppercase;
}
.cnm-op-card-disclaimer {
    font-size: 12px;
    color: #6B7280;
    margin: 0 0 16px 0;
    font-style: italic;
}

/* Identity Card */
.cnm-op-identity-card {
    border-left: 3px solid #D6AF36;
}
.cnm-op-identity-quote {
    font-size: 17px;
    font-weight: 600;
    color: #FFFFFF;
    line-height: 1.6;
    margin: 0 0 14px 0;
    padding: 12px 18px;
    background: rgba(214, 175, 54, 0.04);
    border-radius: 10px;
    border-left: 2px solid rgba(214, 175, 54, 0.3);
}
.cnm-op-identity-meta {
    display: flex;
    gap: 8px;
    font-size: 12px;
    color: #A1A1AA;
    align-items: center;
    flex-wrap: wrap;
}
.cnm-op-identity-meta strong {
    color: #FFFFFF;
}
.cnm-op-meta-sep {
    color: #6B7280;
}

/* Stats Grid */
.cnm-op-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.cnm-op-stat-box {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 12px;
    padding: 16px;
    display: flex;
    flex-direction: column;
}
.cnm-op-stat-today {
    border-color: rgba(214, 175, 54, 0.25);
    background: radial-gradient(circle at top right, rgba(214, 175, 54, 0.05), #090909);
    position: relative;
}
.cnm-op-today-tag {
    font-size: 9px;
    font-weight: 800;
    color: #D6AF36;
    letter-spacing: 0.8px;
    margin-bottom: 4px;
}
.cnm-op-stat-label {
    font-size: 11px;
    font-weight: 600;
    color: #A1A1AA;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 6px;
}
.cnm-op-stat-value {
    font-size: 26px;
    font-weight: 800;
    color: #FFFFFF;
    margin-bottom: 4px;
}
.cnm-op-stat-split-val {
    font-size: 20px;
    font-weight: 800;
    color: #FFFFFF;
    display: flex;
    align-items: baseline;
    gap: 4px;
    flex-wrap: wrap;
    margin-bottom: 4px;
}
.cnm-op-stat-split-val small {
    font-size: 11px;
    font-weight: 500;
    color: #A1A1AA;
}
.cnm-op-val-sep {
    color: #6B7280;
    margin: 0 2px;
}
.cnm-op-source-warning {
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid rgba(239, 68, 68, 0.3);
    color: #F87171;
    padding: 10px 14px;
    border-radius: 8px;
    font-size: 12px;
    margin-bottom: 16px;
    line-height: 1.5;
}
.cnm-op-stat-unit {
    font-size: 14px;
    font-weight: 500;
    color: #A1A1AA;
    margin-left: 4px;
}
.cnm-op-val-gold {
    color: #D6AF36 !important;
}
.cnm-op-val-success {
    color: #22C55E !important;
}
.cnm-op-stat-subtext {
    font-size: 11px;
    color: #6B7280;
    margin-top: auto;
}

/* 14-Day Rhythm Strip */
.cnm-op-rhythm-section {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #1A1A1A;
}
.cnm-op-subheading {
    font-size: 12px;
    font-weight: 700;
    color: #A1A1AA;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    display: block;
    margin-bottom: 12px;
}
.cnm-op-rhythm-strip {
    display: grid;
    grid-template-columns: repeat(14, 1fr);
    gap: 6px;
    overflow-x: auto;
    padding-bottom: 4px;
}
.cnm-op-day-node {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 8px;
    padding: 8px 4px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    min-width: 50px;
}
.cnm-op-day-node.is-active {
    border-color: rgba(214, 175, 54, 0.4);
    background: rgba(214, 175, 54, 0.05);
}
.cnm-op-day-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #1A1A1A;
}
.cnm-op-day-node.is-active .cnm-op-day-dot {
    background: #D6AF36;
    box-shadow: 0 0 6px rgba(214, 175, 54, 0.6);
}
.cnm-op-day-date {
    font-size: 10px;
    color: #6B7280;
}
.cnm-op-day-val {
    font-size: 10px;
    font-weight: 700;
    color: #A1A1AA;
}
.cnm-op-day-node.is-active .cnm-op-day-val {
    color: #FFFFFF;
}

/* Planner Grid */
.cnm-op-planner-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 14px;
    margin-bottom: 16px;
}
.cnm-op-planner-stat {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 10px;
    padding: 14px;
    text-align: center;
}
.cnm-op-planner-num {
    font-size: 22px;
    font-weight: 800;
    color: #FFFFFF;
    display: block;
    margin-bottom: 2px;
}
.cnm-op-planner-lbl {
    font-size: 11px;
    color: #A1A1AA;
    display: block;
    margin-bottom: 2px;
}
.cnm-op-planner-sub {
    font-size: 10px;
    color: #6B7280;
    display: block;
}
.cnm-op-subjects-wrap {
    margin-top: 14px;
}
.cnm-op-subject-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 6px;
}
.cnm-op-subj-pill {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 6px;
    padding: 6px 12px;
    font-size: 12px;
    color: #A1A1AA;
}
.cnm-op-subj-pill strong {
    color: #FFFFFF;
}
.cnm-op-card-actions {
    margin-top: 16px;
    text-align: right;
}

/* Split Grid */
.cnm-op-split-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
    margin-bottom: 24px;
}
@media (max-width: 860px) {
    .cnm-op-split-grid {
        grid-template-columns: 1fr;
    }
}
.cnm-op-obs-card {
    border-top: 3px solid #38bdf8;
}
.cnm-op-obs-title {
    font-size: 16px;
    font-weight: 700;
    color: #FFFFFF;
    margin: 0 0 10px 0;
}
.cnm-op-obs-statement {
    font-size: 14px;
    color: #A1A1AA;
    line-height: 1.6;
    margin: 0 0 16px 0;
}
.cnm-op-citations {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 8px;
    padding: 12px;
}
.cnm-op-cite-label {
    font-size: 10px;
    font-weight: 700;
    color: #6B7280;
    text-transform: uppercase;
    letter-spacing: 0.8px;
    display: block;
    margin-bottom: 6px;
}
.cnm-op-cite-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.cnm-op-cite-chip {
    font-size: 11px;
    font-family: monospace;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.08);
    color: #38bdf8;
    padding: 2px 8px;
    border-radius: 4px;
}

/* Action Card */
.cnm-op-action-card {
    border-top: 3px solid #D6AF36;
    background: radial-gradient(circle at top right, rgba(214, 175, 54, 0.06), #101010);
}
.cnm-op-action-title {
    font-size: 16px;
    font-weight: 700;
    color: #FFFFFF;
    margin: 0 0 10px 0;
}
.cnm-op-action-desc {
    font-size: 14px;
    color: #A1A1AA;
    line-height: 1.6;
    margin: 0 0 20px 0;
}
.cnm-op-action-btn-wrap {
    margin-top: auto;
}
.cnm-op-btn-gold {
    display: inline-block;
    background: #D6AF36;
    color: #050505;
    font-weight: 700;
    font-size: 14px;
    padding: 12px 22px;
    border-radius: 12px;
    text-decoration: none;
    transition: background 0.15s ease, transform 0.1s ease;
    cursor: pointer;
}
.cnm-op-btn-gold:hover {
    background: #E8C24A;
    transform: translateY(-1px);
    color: #050505;
}
.cnm-op-btn-gold-sm {
    display: inline-block;
    background: #D6AF36;
    color: #050505;
    font-weight: 700;
    font-size: 12px;
    padding: 8px 16px;
    border-radius: 8px;
    text-decoration: none;
    cursor: pointer;
}
.cnm-op-btn-gold-sm:hover {
    background: #E8C24A;
    color: #050505;
}
.cnm-op-link-gold {
    color: #D6AF36;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
}
.cnm-op-link-gold:hover {
    text-decoration: underline;
}

/* Tests Table */
.cnm-op-tests-table-wrap {
    overflow-x: auto;
}
.cnm-op-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    text-align: left;
}
.cnm-op-table th {
    color: #6B7280;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 10px;
    letter-spacing: 0.8px;
    padding: 10px 12px;
    border-bottom: 1px solid #1A1A1A;
}
.cnm-op-table td {
    padding: 12px;
    border-bottom: 1px solid #1A1A1A;
    color: #A1A1AA;
}
.cnm-op-table tr:last-child td {
    border-bottom: none;
}
.cnm-op-table strong {
    color: #FFFFFF;
}
.cnm-op-td-score {
    font-weight: 700;
    color: #D6AF36 !important;
}

/* Evidence Drawer */
.cnm-op-evidence-drawer {
    background: #090909;
    border: 1px solid #1A1A1A;
    border-radius: 12px;
    padding: 16px 20px;
    margin-top: 16px;
}
.cnm-op-drawer-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    color: #A1A1AA;
    user-select: none;
}
.cnm-op-drawer-summary:hover {
    color: #FFFFFF;
}
.cnm-op-drawer-arrow {
    font-size: 14px;
    transition: transform 0.2s ease;
}
details[open] .cnm-op-drawer-arrow {
    transform: rotate(180deg);
}
.cnm-op-drawer-content {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid #1A1A1A;
    font-size: 12px;
    color: #A1A1AA;
}
.cnm-op-drawer-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 16px;
}
@media (max-width: 768px) {
    .cnm-op-drawer-grid {
        grid-template-columns: 1fr;
    }
}
.cnm-op-drawer-subtitle {
    font-size: 12px;
    font-weight: 700;
    color: #FFFFFF;
    margin: 0 0 8px 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.cnm-op-drawer-list {
    margin: 0;
    padding-left: 18px;
    line-height: 1.7;
}
.cnm-op-drawer-list strong {
    color: #FFFFFF;
}
.cnm-op-drawer-citations {
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #1A1A1A;
}

/* Empty States */
.cnm-op-empty-state {
    text-align: center;
    padding: 16px 0;
}
.cnm-op-empty-text {
    font-size: 13px;
    color: #6B7280;
    margin: 0 0 10px 0;
}
</style>
<script>
(function() {
    let isRefreshing = false;
    let refreshQueued = false;

    window.refreshOperatorProfileReadModel = async function() {
        if (isRefreshing) {
            refreshQueued = true;
            return;
        }
        isRefreshing = true;

        const wrapper = document.getElementById('rewireOperatorProfileWrapper');
        const staleBadge = document.getElementById('cnmOpStaleBadge');
        if (!wrapper) { isRefreshing = false; return; }

        try {
            do {
                refreshQueued = false;

                const studentId = <?php echo (int) $studentId; ?>;
                const nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
                const res = await fetch('/wp-json/cnm-dashboard/v1/operator/profile?student_id=' + studentId, {
                    headers: {
                        'X-WP-Nonce': nonce
                    }
                });

                if (!res.ok) {
                    console.warn('[OperatorProfile] Backend read model refresh returned HTTP', res.status);
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                const json = await res.json();
                if (!json || !json.success || !json.profile) {
                    console.warn('[OperatorProfile] Invalid profile response payload');
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                // Successfully received authoritative profile: hide stale badge
                if (staleBadge) staleBadge.style.display = 'none';

                const profile = json.profile;
                const meta = profile.meta || {};
                const studentIdent = profile.student_identity;
                const recordedStudy = profile.recorded_study || {};
                const hist14 = recordedStudy.historical_14_days || {};
                const todayAct = recordedStudy.today || {};
                const planner = profile.current_planning_snapshot || {};
                const obs = profile.evidence_observation || {};
                const action = profile.suggested_action || {};
                const timing = profile.timing_audit || {};
                const evMeta = profile.evidence_meta || {};
                const sources = profile.source_status || {};

                // 1. Header & Computation Parameters: Generated Timestamp & Window/TZ
                const genAtEl = document.getElementById('cnmOpGeneratedAtVal');
                if (genAtEl && meta.generated_at) genAtEl.textContent = meta.generated_at;

                const windowEl = document.getElementById('cnmOpWindowVal');
                if (windowEl && meta.observation_window) {
                    windowEl.textContent = `${meta.observation_window.historical_start} → ${meta.observation_window.historical_end}`;
                }
                const tzEl = document.getElementById('cnmOpTzVal');
                if (tzEl && meta.timezone) tzEl.textContent = meta.timezone;

                // 2. Personal Student Identity Statement Card
                const identContent = document.getElementById('cnmOpIdentityContent');
                if (identContent) {
                    identContent.innerHTML = '';
                    if (studentIdent && studentIdent.statement && studentIdent.statement.trim() !== '') {
                        const bodyDiv = document.createElement('div');
                        bodyDiv.className = 'cnm-op-identity-body';

                        const quote = document.createElement('blockquote');
                        quote.className = 'cnm-op-identity-quote';
                        quote.textContent = '“' + studentIdent.statement.trim() + '”';
                        bodyDiv.appendChild(quote);

                        const metaDiv = document.createElement('div');
                        metaDiv.className = 'cnm-op-identity-meta';

                        const catItem = document.createElement('span');
                        catItem.className = 'cnm-op-meta-item';
                        catItem.appendChild(document.createTextNode('Focus Dimension: '));
                        const catStrong = document.createElement('strong');
                        catStrong.textContent = studentIdent.category || 'General';
                        catItem.appendChild(catStrong);
                        metaDiv.appendChild(catItem);

                        const sep1 = document.createElement('span');
                        sep1.className = 'cnm-op-meta-sep';
                        sep1.textContent = '•';
                        metaDiv.appendChild(sep1);

                        const dateItem = document.createElement('span');
                        dateItem.className = 'cnm-op-meta-item';
                        const dateStr = (studentIdent.updated_at || '').substring(0, 10);
                        dateItem.textContent = 'Last Affirmed: ' + (dateStr || 'Today');
                        metaDiv.appendChild(dateItem);

                        const sep2 = document.createElement('span');
                        sep2.className = 'cnm-op-meta-sep';
                        sep2.textContent = '•';
                        metaDiv.appendChild(sep2);

                        const editLink = document.createElement('a');
                        editLink.href = '#identity-audit';
                        editLink.className = 'cnm-op-link-gold';
                        editLink.id = 'cnmOpUpdateIdentityLink';
                        editLink.setAttribute('data-target', 'identity-audit');
                        editLink.textContent = 'Update in Identity Audit →';
                        editLink.onclick = function(e) {
                            if (window.navigateTo) {
                                e.preventDefault();
                                window.navigateTo('identity-audit');
                            } else {
                                window.location.hash = 'identity-audit';
                            }
                        };
                        metaDiv.appendChild(editLink);

                        bodyDiv.appendChild(metaDiv);
                        identContent.appendChild(bodyDiv);
                    } else {
                        const emptyDiv = document.createElement('div');
                        emptyDiv.className = 'cnm-op-empty-state';

                        const emptyP = document.createElement('p');
                        emptyP.className = 'cnm-op-empty-text';
                        emptyP.textContent = 'No personal identity statement recorded yet.';
                        emptyDiv.appendChild(emptyP);

                        const estBtn = document.createElement('a');
                        estBtn.href = '#identity-audit';
                        estBtn.className = 'cnm-op-btn-gold-sm';
                        estBtn.id = 'cnmOpEstablishIdentityBtn';
                        estBtn.setAttribute('data-target', 'identity-audit');
                        estBtn.textContent = 'Establish Statement in Identity Audit →';
                        estBtn.onclick = function(e) {
                            if (window.navigateTo) {
                                e.preventDefault();
                                window.navigateTo('identity-audit');
                            } else {
                                window.location.hash = 'identity-audit';
                            }
                        };
                        emptyDiv.appendChild(estBtn);

                        identContent.appendChild(emptyDiv);
                    }
                }

                // 3. Recorded Study Overview (Top Stats Grid: 14 complete days + today)
                const histTimerVal = document.getElementById('cnmOpHistTimerVal');
                const histTimerSub = document.getElementById('cnmOpHistTimerSub');
                if (histTimerVal) histTimerVal.textContent = Number(hist14.timer_hours || 0).toFixed(1);
                if (histTimerSub) histTimerSub.textContent = `${hist14.timer_sessions_count || 0} timed focus sessions`;

            const histManualVal = document.getElementById('cnmOpHistManualVal');
            const histManualSub = document.getElementById('cnmOpHistManualSub');
            if (histManualVal) histManualVal.textContent = Number(hist14.manual_hours || 0).toFixed(1);
            if (histManualSub) histManualSub.textContent = `${hist14.manual_sessions_count || 0} self-reported study logs`;

            const qDaysVal = document.getElementById('cnmOpQualifyingDaysVal');
            if (qDaysVal) {
                const qCount = (hist14.qualifying_study_days_count !== undefined) ? hist14.qualifying_study_days_count : (hist14.qualifying_study_days || 0);
                qDaysVal.innerHTML = '';
                qDaysVal.appendChild(document.createTextNode(qCount));
                const unitSpan = document.createElement('span');
                unitSpan.className = 'cnm-op-stat-unit';
                unitSpan.textContent = '/ 14 days';
                qDaysVal.appendChild(unitSpan);
            }

            const splitEl = document.getElementById('cnmOpTodaySplitVal') || wrapper.querySelector('.cnm-op-stat-split-val');
            if (splitEl) {
                const timerH = Number(todayAct.timer_hours || 0).toFixed(1);
                const manualH = Number(todayAct.manual_hours || 0).toFixed(1);
                const timerSecs = parseInt(todayAct.timer_seconds || 0, 10);
                const manualSecs = parseInt(todayAct.manual_seconds || 0, 10);

                splitEl.setAttribute('data-timer-seconds', timerSecs);
                splitEl.setAttribute('title', `${timerSecs}s timer / ${manualSecs}s manual`);

                splitEl.innerHTML = '';
                const part1 = document.createElement('span');
                part1.className = 'cnm-op-val-part';
                part1.textContent = timerH;
                const sm1 = document.createElement('small');
                sm1.textContent = 'h timer';
                part1.appendChild(sm1);

                const sep = document.createElement('span');
                sep.className = 'cnm-op-val-sep';
                sep.textContent = ' / ';

                const part2 = document.createElement('span');
                part2.className = 'cnm-op-val-part';
                part2.textContent = manualH;
                const sm2 = document.createElement('small');
                sm2.textContent = 'h manual';
                part2.appendChild(sm2);

                splitEl.appendChild(part1);
                splitEl.appendChild(sep);
                splitEl.appendChild(part2);
            }
            const todaySubEl = document.getElementById('cnmOpTodaySubtext') || wrapper.querySelector('.cnm-op-stat-today .cnm-op-stat-subtext');
            if (todaySubEl) {
                const tCount = todayAct.timer_sessions_count || 0;
                const mCount = todayAct.manual_sessions_count || 0;
                todaySubEl.textContent = `${tCount} timer + ${mCount} manual logs (separate)`;
            }

            // 3. 14-Day Activity Rhythm Strip
            const rhythmStrip = document.getElementById('cnmOpRhythmStrip');
            if (rhythmStrip && Array.isArray(hist14.daily_breakdown)) {
                rhythmStrip.innerHTML = '';
                hist14.daily_breakdown.forEach(d => {
                    const node = document.createElement('div');
                    node.className = 'cnm-op-day-node ' + (d.is_qualifying ? 'is-active' : 'is-inactive');
                    const tMins = parseInt(d.timer_minutes || 0, 10);
                    const mMins = parseInt(d.manual_minutes || 0, 10);
                    const tests = parseInt(d.tests_count || 0, 10);
                    const resets = parseInt(d.resets_count || 0, 10);
                    node.title = `${d.date}: ${tMins}m timer, ${mMins}m manual, ${tests} tests, ${resets} resets (separate)`;

                    const dot = document.createElement('span');
                    dot.className = 'cnm-op-day-dot';

                    const dateSpan = document.createElement('span');
                    dateSpan.className = 'cnm-op-day-date';
                    dateSpan.textContent = d.date ? d.date.substring(5) : '';

                    const valSpan = document.createElement('span');
                    valSpan.className = 'cnm-op-day-val';
                    valSpan.textContent = `${tMins + mMins}m`;

                    node.appendChild(dot);
                    node.appendChild(dateSpan);
                    node.appendChild(valSpan);
                    rhythmStrip.appendChild(node);
                });
            }

            // 4. Current Planning Snapshot Stats
            const statEls = wrapper.querySelectorAll('.cnm-op-planner-stat');
            if (statEls.length >= 4) {
                const pTodayNum = statEls[0].querySelector('.cnm-op-planner-num');
                const pTodaySub = statEls[0].querySelector('.cnm-op-planner-sub');
                if (pTodayNum) pTodayNum.textContent = (planner.today_pending_tasks !== undefined) ? planner.today_pending_tasks : 0;
                if (pTodaySub) pTodaySub.textContent = (planner.today_total_tasks || 0) + ' scheduled for today';

                const pOverallNum = statEls[1].querySelector('.cnm-op-planner-num');
                if (pOverallNum) pOverallNum.textContent = (planner.pending_tasks !== undefined) ? planner.pending_tasks : 0;

                const pTotalNum = statEls[2].querySelector('.cnm-op-planner-num');
                if (pTotalNum) pTotalNum.textContent = (planner.total_scheduled_tasks !== undefined) ? planner.total_scheduled_tasks : 0;

                const pCompNum = statEls[3].querySelector('.cnm-op-planner-num');
                if (pCompNum) pCompNum.textContent = (planner.completed_tasks !== undefined) ? planner.completed_tasks : 0;
            }

            // 5. Subject Breakdown in Planner
            const subjectsWrap = document.getElementById('cnmOpSubjectsWrap');
            const subjectPills = document.getElementById('cnmOpSubjectPills');
            const sb = planner.subjects_breakdown || {};
            const sbKeys = Object.keys(sb);

            if (subjectsWrap && subjectPills) {
                if (sbKeys.length > 0) {
                    subjectsWrap.style.display = 'block';
                    subjectPills.innerHTML = '';
                    sbKeys.forEach(sName => {
                        const sData = sb[sName];
                        const pill = document.createElement('span');
                        pill.className = 'cnm-op-subj-pill';
                        const b = document.createElement('strong');
                        b.textContent = sName + ':';
                        pill.appendChild(b);
                        pill.appendChild(document.createTextNode(` ${sData.total || 0} task(s) (${sData.completed || 0} completed)`));
                        subjectPills.appendChild(pill);
                    });
                } else {
                    subjectsWrap.style.display = 'none';
                    subjectPills.innerHTML = '';
                }
            }

            // 6. Evidence-Backed Observation
            const obsTitleEl = wrapper.querySelector('.cnm-op-obs-title');
            const obsStmtEl = wrapper.querySelector('.cnm-op-obs-statement');
            const obsBadgeEl = wrapper.querySelector('.cnm-op-obs-card .cnm-op-badge-subtle');
            if (obsTitleEl && obs.title) obsTitleEl.textContent = obs.title;
            if (obsStmtEl && obs.statement) obsStmtEl.textContent = obs.statement;
            if (obsBadgeEl && obs.sample_size) obsBadgeEl.textContent = obs.sample_size;

            const citationsWrap = wrapper.querySelector('.cnm-op-obs-card .cnm-op-cite-chips');
            if (citationsWrap && Array.isArray(obs.evidence_citations)) {
                citationsWrap.innerHTML = '';
                obs.evidence_citations.forEach(c => {
                    const chip = document.createElement('span');
                    chip.className = 'cnm-op-cite-chip';
                    chip.textContent = c;
                    citationsWrap.appendChild(chip);
                });
            }

            // 7. Recommended Next Action
            const actionTitleEl = wrapper.querySelector('.cnm-op-action-title');
            const actionDescEl = wrapper.querySelector('.cnm-op-action-desc');
            const actionBtnEl = document.getElementById('cnmOpSuggestedActionBtn');

            if (actionTitleEl && action.title) actionTitleEl.textContent = action.title;
            if (actionDescEl && action.description) actionDescEl.textContent = action.description;
            if (actionBtnEl && action.action_label && action.action_url) {
                actionBtnEl.textContent = '⚡ ' + action.action_label;
                actionBtnEl.setAttribute('href', action.action_url);
                actionBtnEl.onclick = function() {
                    const target = action.action_url.replace(/^#/, '');
                    if (window.navigateTo) window.navigateTo(target);
                    else window.location.hash = target;
                };
            }

            // 8. Source Availability
            const srcWarning = document.getElementById('cnmOpSourceWarning');
            const srcList = document.getElementById('cnmOpSourceWarningList');
            const unavailable = [];
            Object.keys(sources).forEach(k => {
                if (sources[k] && sources[k].status === 'source_unavailable') {
                    unavailable.push(k + (sources[k].error ? ` (${sources[k].error})` : ''));
                }
            });
            if (srcWarning && srcList) {
                if (unavailable.length > 0) {
                    srcList.textContent = unavailable.join(', ');
                    srcWarning.style.display = 'block';
                } else {
                    srcWarning.style.display = 'none';
                }
            }

            // 9. Evidence Drawer Audit Items & Citation Ledger
            const obsTimeEl = document.getElementById('cnmOpAuditObserved');
            if (obsTimeEl) obsTimeEl.textContent = `${timing.observed_timestamp_sessions || 0} session(s) with both started_at and completed_at`;

            const reconTimeEl = document.getElementById('cnmOpAuditReconstructed');
            if (reconTimeEl) reconTimeEl.textContent = `${timing.reconstructed_interval_sessions || 0} session(s) estimated from completed_at - duration_seconds`;

            const invalidTimeEl = document.getElementById('cnmOpAuditInvalid');
            if (invalidTimeEl) invalidTimeEl.textContent = `${timing.invalid_timestamp_sessions || 0} session(s) excluded due to missing/corrupted timestamps`;

            const overlapEl = document.getElementById('cnmOpAuditOverlap');
            if (overlapEl) overlapEl.textContent = `${timing.manual_timer_overlap_seconds || 0}s potential overlap between manual logs and timer sessions`;

            const resetsEl = document.getElementById('cnmOpAuditResets');
            if (resetsEl) {
                const rCount = (timing.resets_summary && timing.resets_summary.total_resets_14d) || 0;
                resetsEl.textContent = `Resets are tracked separately (${rCount} recorded) and excluded from study-day qualification.`;
            }

            const drawerCitesWrap = document.getElementById('cnmOpDrawerCitationsWrap');
            const drawerCitesTitle = document.getElementById('cnmOpDrawerCitationsTitle');
            const drawerCitesChips = document.getElementById('cnmOpDrawerCitationsChips');
            const allRefs = evMeta.all_evidence_references || [];

            if (drawerCitesWrap && drawerCitesChips) {
                if (allRefs.length > 0) {
                    drawerCitesWrap.style.display = 'block';
                    if (drawerCitesTitle) {
                        drawerCitesTitle.textContent = `Evaluated Citation Ledger (${allRefs.length} records):`;
                    }
                    drawerCitesChips.innerHTML = '';
                    const displayRefs = allRefs.slice(0, 20);
                    displayRefs.forEach(ref => {
                        const chip = document.createElement('span');
                        chip.className = 'cnm-op-cite-chip';
                        chip.textContent = ref;
                        drawerCitesChips.appendChild(chip);
                    });
                    if (allRefs.length > 20) {
                        const moreChip = document.createElement('span');
                        moreChip.className = 'cnm-op-cite-chip';
                        moreChip.textContent = `+${allRefs.length - 20} more`;
                        drawerCitesChips.appendChild(moreChip);
                    }
                } else {
                    drawerCitesWrap.style.display = 'none';
                    drawerCitesChips.innerHTML = '';
                }
            }

            } while (refreshQueued);

        } catch (err) {
            console.error('[OperatorProfile] Refresh error:', err);
            if (staleBadge) staleBadge.style.display = 'inline-flex';
        } finally {
            isRefreshing = false;
        }
    };

    // Refresh when planner updates
    window.addEventListener('cnm:planner-updated', function() {
        window.refreshOperatorProfileReadModel();
    });

    // Refresh when focus block completes
    window.addEventListener('cnm:focus-block-completed', function() {
        window.refreshOperatorProfileReadModel();
    });

    // Refresh when identity audit is saved
    window.addEventListener('cnm:identity-audit-saved', function() {
        window.refreshOperatorProfileReadModel();
    });

    // Refresh when entering Operator Profile through existing cnm:page:changed navigation event
    window.addEventListener('cnm:page:changed', function(e) {
        const targetId = (e && e.detail && e.detail.targetId) ? e.detail.targetId : '';
        if (targetId === 'rewire-operator' || targetId === 'operator-profile') {
            window.refreshOperatorProfileReadModel();
        }
    });

    // Refresh when navigating into operator profile
    function checkAndRefreshRoute() {
        if (window.location.hash === '#rewire-operator' || window.location.hash === '#operator-profile') {
            window.refreshOperatorProfileReadModel();
        }
    }
    window.addEventListener('hashchange', checkAndRefreshRoute);
    window.addEventListener('popstate', checkAndRefreshRoute);

    // Watch for display change on #page-rewire-operator via MutationObserver
    const pageContainer = document.getElementById('page-rewire-operator');
    if (pageContainer && window.MutationObserver) {
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(m) {
                if (m.type === 'attributes' && m.attributeName === 'style') {
                    if (pageContainer.style.display !== 'none') {
                        window.refreshOperatorProfileReadModel();
                    }
                }
            });
        });
        observer.observe(pageContainer, { attributes: true });
    }
})();
</script>

