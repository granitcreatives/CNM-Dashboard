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
            <div class="cnm-op-meta-pill cnm-op-pill-stale cnm-u-hidden cnm-bc-error cnm-bg-error-soft cnm-u-text-error" id="cnmOpStaleBadge">
                <span class="cnm-op-pill-label cnm-u-text-error">⚠️</span>
                <span class="cnm-op-pill-val cnm-text-error cnm-u-font-semi" id="cnmOpStaleVal">Data Stale (Sync Failed)</span>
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
<?php
$legacyOperatorProfileBoot = [
    'studentId' => (int) ($studentId ?? 0),
];
?>
<script id="cnmLegacyOperatorProfileBoot" type="application/json"><?php echo wp_json_encode($legacyOperatorProfileBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
