<?php
/**
 * RISE Performance Home & Rehearsal Setup Template
 *
 * @var array $payload
 * @var int $studentId
 * @var bool $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$active     = $payload['active_rehearsal'] ?? null;
$history    = $payload['history'] ?? [];
$templates  = $payload['available_templates'] ?? [];
$summary    = $payload['evidence_summary'] ?? [];
$isParent   = !empty($is_parent_view);

// Hydrate Rank-Jump Simulator from completed RISE rehearsals, wp_cnm_test_scores, and autopsy error buckets
$simExamType = strtoupper((string)(get_user_meta((int)$studentId, 'cnm_target_exam', true) ?: ($history[0]['exam_type'] ?? 'JEE')));
if (!in_array($simExamType, ['JEE', 'NEET'], true)) {
    $simExamType = 'JEE';
}
$simDefaultMax = ($simExamType === 'NEET') ? 720.0 : 300.0;
$simCompletedCount = (int)($summary['total_completed_rehearsals'] ?? 0);
$simBaseScore = (float)($summary['total_score_obtained'] ?? 0);
$simMaxScore  = (float)($summary['total_max_score'] ?? 0);
$simIncorrectCount = 0;
$simUnattemptedCount = 0;
foreach ($history as $hItem) {
    if (in_array($hItem['status'] ?? '', ['submitted', 'expired'], true)) {
        $scSum = $hItem['score_summary'] ?? [];
        $simIncorrectCount += (int)($scSum['incorrect_count'] ?? 0);
        $simUnattemptedCount += (int)($scSum['unattempted_count'] ?? 0);
    }
}

global $wpdb;
$simTestScoreCount = 0;
$simAutopsySlipMarks = 0.0;
$simAutopsySlipCount = 0;
if (isset($wpdb) && $wpdb instanceof \wpdb) {
    $scoresTbl = $wpdb->prefix . 'cnm_test_scores';
    $autItemsTbl = $wpdb->prefix . 'cnm_mock_autopsy_items';
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $scoresTbl)) === $scoresTbl) {
        $latestScore = $wpdb->get_row($wpdb->prepare(
            "SELECT score_obtained, max_marks, incorrect_count, unattempted_count FROM {$scoresTbl} WHERE student_id = %d ORDER BY attempt_date DESC, score_id DESC LIMIT 1",
            (int)$studentId
        ), ARRAY_A);
        if ($latestScore && (float)$latestScore['max_marks'] > 0) {
            $simTestScoreCount = 1;
            if ($simCompletedCount === 0 || (float)$latestScore['max_marks'] >= $simMaxScore) {
                $simBaseScore = (float)$latestScore['score_obtained'];
                $simMaxScore  = (float)$latestScore['max_marks'];
                $simIncorrectCount = max($simIncorrectCount, (int)($latestScore['incorrect_count'] ?? 0));
                $simUnattemptedCount = max($simUnattemptedCount, (int)($latestScore['unattempted_count'] ?? 0));
            }
        }
    }
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $autItemsTbl)) === $autItemsTbl) {
        $slipRow = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(marks_difference), 0) AS total_loss FROM {$autItemsTbl} WHERE student_id = %d AND (primary_cause LIKE %s OR primary_cause LIKE %s OR primary_cause LIKE %s)",
            (int)$studentId,
            '%Slip%',
            '%Calc%',
            '%Misread%'
        ), ARRAY_A);
        if ($slipRow && (int)$slipRow['cnt'] > 0) {
            $simAutopsySlipCount = (int)$slipRow['cnt'];
            $simAutopsySlipMarks = (float)$slipRow['total_loss'];
        }
    }
}

$simIsCalibration = ($simCompletedCount === 0 && $simTestScoreCount === 0 && $simAutopsySlipCount === 0);
if ($simIsCalibration || $simMaxScore <= 0) {
    $simMaxScore = $simDefaultMax;
    $simBaseScore = ($simExamType === 'NEET') ? 480.0 : 148.0;
    $simIncorrectCount = ($simExamType === 'NEET') ? 14 : 9;
    $simUnattemptedCount = ($simExamType === 'NEET') ? 22 : 16;
}
$simBaseScore = max(0.0, min($simMaxScore, $simBaseScore));
$simSlipPoolMarks = $simAutopsySlipMarks > 0 ? (int)round($simAutopsySlipMarks) : max(15, (int)($simIncorrectCount * 5));
$simSlipPoolMarks = (int)min(max(10, $simMaxScore - $simBaseScore), max(15, $simSlipPoolMarks));
$simBasePct = $simMaxScore > 0 ? round(($simBaseScore / $simMaxScore) * 100, 1) : 0.0;

// Hydrate chronological score trajectory from completed rehearsals + wp_cnm_test_scores
$trajPoints = [];
foreach ($history as $hItem) {
    if (in_array($hItem['status'] ?? '', ['submitted', 'expired'], true) && (float)($hItem['max_score'] ?? 0) > 0) {
        $obt = (float)($hItem['score_obtained'] ?? 0);
        $mx  = (float)$hItem['max_score'];
        $rawDt = (string)($hItem['submitted_at'] ?? ($hItem['started_at'] ?? ''));
        $trajPoints[] = [
            'ts'       => $rawDt !== '' ? (strtotime($rawDt) ?: 0) : 0,
            'label'    => (string)($hItem['title'] ?? 'Timed Rehearsal'),
            'date'     => $rawDt !== '' ? substr($rawDt, 0, 10) : 'Rehearsal',
            'obtained' => $obt,
            'max'      => $mx,
            'pct'      => round(max(0.0, min(100.0, ($obt / $mx) * 100.0)), 1),
        ];
    }
}
if (isset($wpdb) && $wpdb instanceof \wpdb) {
    $scoresTbl = $wpdb->prefix . 'cnm_test_scores';
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $scoresTbl)) === $scoresTbl) {
        $scoreRows = $wpdb->get_results($wpdb->prepare(
            "SELECT score_id, test_name_custom, attempt_date, score_obtained, max_marks FROM {$scoresTbl} WHERE student_id = %d AND max_marks > 0 ORDER BY attempt_date ASC, score_id ASC LIMIT 12",
            (int)$studentId
        ), ARRAY_A);
        if (is_array($scoreRows)) {
            foreach ($scoreRows as $sr) {
                $obt = (float)($sr['score_obtained'] ?? 0);
                $mx  = (float)($sr['max_marks'] ?? 0);
                if ($mx > 0) {
                    $dt = (string)($sr['attempt_date'] ?? '');
                    $trajPoints[] = [
                        'ts'       => $dt !== '' ? (strtotime($dt) ?: 0) : 0,
                        'label'    => (!empty($sr['test_name_custom']) ? (string)$sr['test_name_custom'] : ('Test Attempt #' . (int)($sr['score_id'] ?? 0))),
                        'date'     => $dt !== '' ? substr($dt, 0, 10) : 'Mock',
                        'obtained' => $obt,
                        'max'      => $mx,
                        'pct'      => round(max(0.0, min(100.0, ($obt / $mx) * 100.0)), 1),
                    ];
                }
            }
        }
    }
}
usort($trajPoints, static function ($a, $b) {
    return ($a['ts'] <=> $b['ts']);
});
$trajPoints = array_slice($trajPoints, -10);
$trajCount  = count($trajPoints);
$trajBestPt = null;
foreach ($trajPoints as $pt) {
    if ($trajBestPt === null || $pt['pct'] > $trajBestPt['pct']) {
        $trajBestPt = $pt;
    }
}
$trajDelta = ($trajCount >= 2) ? round($trajPoints[$trajCount - 1]['pct'] - $trajPoints[$trajCount - 2]['pct'], 1) : null;
?>

<div class="cnm-rise-container" id="cnm-rise-home-root" data-student-id="<?php echo esc_attr((string)$studentId); ?>">

    <!-- Programme Navigation Strip -->
    <nav class="cnm-rise-nav-strip" aria-label="RISE Programme Navigation">
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-nav-tab active" aria-current="page">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
            <span>Timed Rehearsals</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
            <span>Performance Debrief</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span>Exam-Day Tactical Plan</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Rehearsal Autopsy</span>
        </a>
    </nav>

    <!-- Top Hero / Honest Orientation -->
    <div class="cnm-rise-hero" style="margin-top: 20px;">
        <div class="cnm-rise-badge">RISE · Exam Performance Lab</div>
        <h1 class="cnm-rise-title">Timed Exam Rehearsals</h1>
        <p class="cnm-rise-lead">
            Server-timed sectional and full-length exam rehearsals with authentic JEE/NEET marking.
            Build pacing, pressure tolerance, and stamina under authentic constraints.
        </p>

        <div class="cnm-rise-notice-strip" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span><strong>Student Performance Lab:</strong> Rehearsals provide simulated exam practice with strict server-authoritative timings. All metrics reflect actual completed attempts with explicit denominators without unsupported diagnostic claims.</span>
        </div>

        <?php if ($isParent): ?>
            <div class="cnm-rise-notice-strip cnm-rise-notice-parent" role="note" style="margin-top: 12px; background: rgba(78, 205, 196, 0.1); border-color: rgba(78, 205, 196, 0.3);">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="2" aria-hidden="true">
                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
                <span><strong>Parent / Observer Mode:</strong> You are viewing historical scores and debrief summaries in read-only mode. Live exam taking is reserved strictly for the student.</span>
            </div>
        <?php endif; ?>
    </div>

    <!-- Active Rehearsal Alert (if in progress) -->
    <?php if ($active && in_array($active['status'], ['setup', 'in_progress'], true)): ?>
        <div class="cnm-rise-card cnm-rise-active-card" id="cnmActiveRehearsalBanner">
            <div class="cnm-rise-active-header">
                <div class="cnm-rise-pulsing-dot" aria-hidden="true"></div>
                <div>
                    <span class="cnm-rise-active-tag">Rehearsal In Progress</span>
                    <h2 class="cnm-rise-active-title"><?php echo esc_html($active['title']); ?></h2>
                </div>
            </div>
            <div class="cnm-rise-active-meta">
                <div class="cnm-rise-meta-item">
                    <span class="cnm-rise-meta-label">Exam Type</span>
                    <span class="cnm-rise-meta-val"><?php echo esc_html($active['exam_type']); ?></span>
                </div>
                <div class="cnm-rise-meta-item">
                    <span class="cnm-rise-meta-label">Questions</span>
                    <span class="cnm-rise-meta-val"><?php echo (int)$active['question_count']; ?> questions</span>
                </div>
                <div class="cnm-rise-meta-item">
                    <span class="cnm-rise-meta-label">Time Remaining</span>
                    <span class="cnm-rise-meta-val cnm-rise-timer-display" id="cnmHomeActiveTimer" data-remaining="<?php echo (int)$active['remaining_seconds']; ?>">
                        <?php
                        $m = (int)floor($active['remaining_seconds'] / 60);
                        $s = (int)($active['remaining_seconds'] % 60);
                        echo sprintf('%02d:%02d', $m, $s);
                        ?>
                    </span>
                </div>
            </div>
            <?php if (!$isParent): ?>
                <div class="cnm-rise-active-actions">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($active['attempt_uid']))); ?>" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmResumeRehearsalBtn">
                        Resume Examination Cockpit &rarr;
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Rehearsal Setup / Launchpad (Students only) -->
    <?php if (!$isParent): ?>
        <div class="cnm-rise-card cnm-rise-setup-card" id="cnmRehearsalSetupCard">
            <div class="cnm-rise-card-header">
                <h2 class="cnm-rise-section-title">Configure New Timed Rehearsal</h2>
                <span class="cnm-rise-subtle-hint">Choose a sectional syllabus or rapid sprint to begin</span>
            </div>

            <form id="cnmRehearsalSetupForm" class="cnm-rise-setup-form" onsubmit="return false;">
                <!-- Template Selection Grid -->
                <div class="cnm-rise-form-group">
                    <label class="cnm-rise-label">Select Rehearsal Blueprint</label>
                    <div class="cnm-rise-template-grid" role="radiogroup" aria-label="Rehearsal blueprint templates">
                        <?php foreach ($templates as $idx => $t): ?>
                            <label class="cnm-rise-template-option <?php echo $idx === 0 ? 'selected' : ''; ?>" for="tmpl_<?php echo esc_attr($t['template_id']); ?>">
                                <input type="radio" name="rehearsal_template" id="tmpl_<?php echo esc_attr($t['template_id']); ?>" value="<?php echo esc_attr($t['template_id']); ?>" <?php checked($idx, 0); ?> class="cnm-rise-template-radio">
                                <div class="cnm-rise-template-body">
                                    <div class="cnm-rise-template-top">
                                        <span class="cnm-rise-exam-pill"><?php echo esc_html($t['exam_type']); ?></span>
                                        <span class="cnm-rise-subject-pill"><?php echo esc_html($t['subject']); ?></span>
                                        <span class="cnm-rise-duration-pill"><?php echo (int)($t['duration_seconds'] / 60); ?>m</span>
                                    </div>
                                    <h3 class="cnm-rise-template-heading"><?php echo esc_html($t['title']); ?></h3>
                                    <div class="cnm-rise-template-syllabus">
                                        <strong>Syllabus Coverage:</strong>
                                        <ul class="cnm-rise-syllabus-list">
                                            <?php foreach ($t['syllabus_topics'] as $topic): ?>
                                                <li><?php echo esc_html($topic); ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                    <div class="cnm-rise-template-marking">
                                        Marking: <strong>+<?php echo (int)$t['marking_rules']['correct']; ?></strong> correct / <strong><?php echo (int)$t['marking_rules']['incorrect']; ?></strong> incorrect / <strong>0</strong> unattempted
                                    </div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Duration Adjustment Option -->
                <div class="cnm-rise-form-row">
                    <div class="cnm-rise-form-group cnm-rise-col-half">
                        <label for="cnmRehearsalDurationSelect" class="cnm-rise-label">Rehearsal Duration</label>
                        <select id="cnmRehearsalDurationSelect" name="duration_seconds" class="cnm-rise-select">
                            <option value="900">15 minutes (Rapid Drill)</option>
                            <option value="1200">20 minutes (Speed Sprint)</option>
                            <option value="1800" selected>30 minutes (Standard Sectional)</option>
                            <option value="2700">45 minutes (In-Depth Sectional)</option>
                            <option value="3600">60 minutes (Comprehensive Mock)</option>
                        </select>
                    </div>
                    <div class="cnm-rise-form-group cnm-rise-col-half">
                        <label for="cnmRehearsalExamTypeSelect" class="cnm-rise-label">Target Examination</label>
                        <select id="cnmRehearsalExamTypeSelect" name="exam_type" class="cnm-rise-select">
                            <option value="JEE" selected>JEE (Main &amp; Advanced)</option>
                            <option value="NEET">NEET</option>
                        </select>
                    </div>
                </div>

                <!-- Pre-Exam Readiness Environment Checklist -->
                <div class="cnm-rise-form-group">
                    <label class="cnm-rise-label">Pre-Rehearsal Environment &amp; Focus Checklist</label>
                    <div class="cnm-rise-checklist-group">
                        <label class="cnm-rise-checkbox-label">
                            <input type="checkbox" id="chk_desk" name="setup_checklist[]" value="desk_cleared" checked class="cnm-rise-checkbox">
                            <span>Desk cleared of reference textbooks, notes, and secondary devices</span>
                        </label>
                        <label class="cnm-rise-checkbox-label">
                            <input type="checkbox" id="chk_phone" name="setup_checklist[]" value="phone_silenced" checked class="cnm-rise-checkbox">
                            <span>Phone silenced and browser notifications muted</span>
                        </label>
                        <label class="cnm-rise-checkbox-label">
                            <input type="checkbox" id="chk_scratchpad" name="setup_checklist[]" value="scratchpad_ready" checked class="cnm-rise-checkbox">
                            <span>Rough work scratchpad and working pen ready</span>
                        </label>
                        <label class="cnm-rise-checkbox-label">
                            <input type="checkbox" id="chk_timer" name="setup_checklist[]" value="timer_acknowledged" checked class="cnm-rise-checkbox">
                            <span>I acknowledge server-authoritative timer countdown cannot be paused</span>
                        </label>
                    </div>
                </div>

                <!-- Action Button -->
                <div class="cnm-rise-form-actions">
                    <button type="button" id="cnmStartRehearsalBtn" class="cnm-rise-btn cnm-rise-btn-primary" style="font-size: 15px; padding: 12px 28px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <polygon points="5 3 19 12 5 21 5 3"></polygon>
                        </svg>
                        <span>Start Timed Rehearsal</span>
                    </button>
                    <span id="cnmStartFeedback" class="cnm-rise-status-feedback" role="status" aria-live="polite"></span>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Section 2.5: Interactive "Marks Left on the Table" & What-If Rank-Jump Simulator -->
    <div class="cnm-rise-card cnm-rise-sim-card" id="cnmRiseRankSimulator"
         data-base-score="<?php echo esc_attr((string)$simBaseScore); ?>"
         data-max-score="<?php echo esc_attr((string)$simMaxScore); ?>"
         data-slip-pool="<?php echo esc_attr((string)$simSlipPoolMarks); ?>"
         data-exam-type="<?php echo esc_attr($simExamType); ?>">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Projected Rehearsal Impact · What-If Simulator</div>
                <h2 class="cnm-rise-section-title">Marks Left on the Table &amp; Rank-Jump Simulator</h2>
                <span class="cnm-rise-subtle-hint">Model how cutting avoidable errors and converting skipped mediums shifts your simulated score band.</span>
            </div>
            <span class="cnm-rise-telemetry-pill <?php echo $simIsCalibration ? 'is-calibration' : ''; ?>">
                <?php echo $simIsCalibration ? esc_html('Calibration Baseline · Complete 1 Rehearsal') : esc_html('Live Telemetry Hydrated · ' . $simExamType); ?>
            </span>
        </div>

        <div class="cnm-rise-sim-kpis">
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Current Baseline</span>
                <span class="cnm-rise-sim-kpi-val"><?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?> <small style="font-size:12px;color:#4ECDC4;">(<?php echo esc_html((string)$simBasePct); ?>%)</small></span>
            </div>
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Avoidable Slip Pool</span>
                <span class="cnm-rise-sim-kpi-val" style="color: #F43F5E;">-<?php echo (int)$simSlipPoolMarks; ?> Marks <small style="font-size:12px;color:#8E9CAE;">(<?php echo (int)$simIncorrectCount; ?> err)</small></span>
            </div>
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Skipped Candidates</span>
                <span class="cnm-rise-sim-kpi-val" style="color: #F2B84B;"><?php echo (int)$simUnattemptedCount; ?> Qs <small style="font-size:12px;color:#8E9CAE;">(+4/Q upside)</small></span>
            </div>
        </div>

        <div class="cnm-rise-sim-grid">
            <div class="cnm-rise-sim-controls">
                <div class="cnm-rise-slider-block">
                    <div class="cnm-rise-slider-head">
                        <label for="cnmSimSlipSlider" class="cnm-rise-slider-title">Cut Avoidable / Silly Slips (0%–100%)</label>
                        <span class="cnm-rise-slider-readout" id="cnmSimSlipReadout">50% (+0)</span>
                    </div>
                    <input type="range" id="cnmSimSlipSlider" class="cnm-rise-range" min="0" max="100" step="5" value="50" aria-label="Cut Avoidable Slips Percentage">
                    <span class="cnm-rise-subtle-hint">Eliminating calculation slips &amp; misreads prevents negative marks and recovers +4 per question.</span>
                </div>

                <div class="cnm-rise-slider-block">
                    <div class="cnm-rise-slider-head">
                        <label for="cnmSimSkipSlider" class="cnm-rise-slider-title">Convert Skipped Medium Questions (0–10 Qs)</label>
                        <span class="cnm-rise-slider-readout" id="cnmSimSkipReadout">4 Qs (+16)</span>
                    </div>
                    <input type="range" id="cnmSimSkipSlider" class="cnm-rise-range" min="0" max="10" step="1" value="4" aria-label="Convert Skipped Medium Questions">
                    <span class="cnm-rise-subtle-hint">Speeding up easy passes unlocks extra Round-2 buffer for solvable medium problems.</span>
                </div>
            </div>

            <div class="cnm-rise-sim-output">
                <div class="cnm-rise-sim-score-hero">
                    <div>
                        <span class="cnm-rise-sim-kpi-label">Simulated Rehearsal Score</span>
                        <div style="font-size: 30px; font-weight: 900; color: #F4F7FC; line-height: 1.1; margin-top: 4px;" id="cnmSimProjectedScore">
                            <?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?>
                        </div>
                    </div>
                    <span class="cnm-rise-sim-gain-badge" id="cnmSimGainBadge">+0 Marks</span>
                </div>

                <div class="cnm-rise-dual-bar-wrap">
                    <div class="cnm-rise-dual-bar-track" aria-label="Baseline versus Unlocked Potential progress bar">
                        <div class="cnm-rise-dual-bar-potential" id="cnmSimBarPotential" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                        <div class="cnm-rise-dual-bar-base" id="cnmSimBarBase" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                    </div>
                    <div class="cnm-rise-dual-bar-legend">
                        <span><strong style="color:#4ECDC4;">&#9632;</strong> Current Baseline (<span id="cnmSimBasePctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                        <span><strong style="color:#F2B84B;">&#9632;</strong> Unlocked Potential (<span id="cnmSimPotPctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                    </div>
                </div>

                <div class="cnm-rise-rank-shift-box">
                    <div class="cnm-rise-sim-kpi-label">Simulated Percentile &amp; Rank Band Shift</div>
                    <div style="font-size: 15px; font-weight: 800; color: #F4F7FC; margin-top: 4px;" id="cnmSimRankShiftText">
                        Calibrating shift...
                    </div>
                    <div class="cnm-rise-subtle-hint" style="font-size: 11.5px; margin-top: 4px;">
                        Projected Rehearsal Impact only — models historical score-to-percentile brackets, not an official rank guarantee.
                    </div>
                </div>

                <div class="cnm-rise-sim-ctas">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                        Fix Top Leak in Mock Autopsy &rarr;
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                        Launch Timed Speed Drill &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 2.8: RISE Rehearsal Score Trajectory Sparkline -->
    <div class="cnm-rise-card cnm-rise-traj-card" id="cnmRiseTrajectoryCard">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Score Progression Telemetry</div>
                <h2 class="cnm-rise-section-title">Rehearsal Score Trajectory &amp; Personal Best</h2>
                <span class="cnm-rise-subtle-hint">Chronological score rate (%) across completed RISE rehearsals &amp; logged mock tests</span>
            </div>
            <div class="cnm-rise-traj-head-badges">
                <?php if ($trajBestPt !== null): ?>
                    <span class="cnm-rise-traj-pill is-best" id="cnmRisePersonalBestBadge">
                        Personal Best: <?php echo esc_html(sprintf('%.1f%%', $trajBestPt['pct'])); ?>
                        (<?php echo esc_html(sprintf('%.0f/%.0f', $trajBestPt['obtained'], $trajBestPt['max'])); ?>)
                    </span>
                <?php endif; ?>
                <?php if ($trajDelta !== null): ?>
                    <?php
                    $deltaCls = $trajDelta > 0 ? 'is-up' : ($trajDelta < 0 ? 'is-down' : '');
                    $deltaTxt = ($trajDelta >= 0 ? '+' : '') . sprintf('%.1f%% vs prior', $trajDelta);
                    ?>
                    <span class="cnm-rise-traj-pill <?php echo esc_attr($deltaCls); ?>" id="cnmRiseTrendDeltaBadge">
                        <?php echo esc_html($deltaTxt); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($trajCount < 2): ?>
            <div class="cnm-rise-traj-empty" id="cnmRiseTrajectoryEmpty">
                <p class="cnm-rise-traj-empty-msg">
                    Complete 2+ rehearsals to unlock your live trajectory curve
                </p>
                <span class="cnm-rise-subtle-hint">
                    <?php echo $trajCount === 1
                        ? esc_html(sprintf('1 baseline logged (%s: %.1f%%). Complete 1 more timed rehearsal or mock log to plot your trend.', $trajPoints[0]['label'], $trajPoints[0]['pct']))
                        : 'Your personal-best badge and trend slope will activate automatically once two verified attempts are recorded.'; ?>
                </span>
            </div>
        <?php else:
            $svgW = 640;
            $svgH = 156;
            $padX = 28;
            $padTop = 18;
            $padBot = 24;
            $usableW = $svgW - (2 * $padX);
            $usableH = $svgH - $padTop - $padBot;
            $coords = [];
            foreach ($trajPoints as $idx => $pt) {
                $x = round($padX + ($idx / max(1, $trajCount - 1)) * $usableW, 1);
                $y = round($padTop + (1.0 - ($pt['pct'] / 100.0)) * $usableH, 1);
                $coords[] = ['x' => $x, 'y' => $y, 'pt' => $pt];
            }
            $linePts = implode(' ', array_map(static function ($c) {
                return $c['x'] . ',' . $c['y'];
            }, $coords));
            $baseY = $svgH - $padBot;
            $areaPts = $coords[0]['x'] . ',' . $baseY . ' ' . $linePts . ' ' . $coords[$trajCount - 1]['x'] . ',' . $baseY;
            ?>
            <div class="cnm-rise-spark-wrap">
                <svg viewBox="0 0 640 156" class="cnm-rise-spark-svg" role="img" aria-label="Rehearsal score percentage trajectory chart">
                    <defs>
                        <linearGradient id="cnmRiseSparkGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#F2B84B" stop-opacity="0.34"></stop>
                            <stop offset="100%" stop-color="#F2B84B" stop-opacity="0.02"></stop>
                        </linearGradient>
                    </defs>
                    <line x1="28" y1="18" x2="612" y2="18" stroke="rgba(148,163,184,0.14)" stroke-dasharray="4 4"></line>
                    <line x1="28" y1="75" x2="612" y2="75" stroke="rgba(148,163,184,0.14)" stroke-dasharray="4 4"></line>
                    <line x1="28" y1="132" x2="612" y2="132" stroke="rgba(148,163,184,0.22)"></line>
                    <polygon points="<?php echo esc_attr($areaPts); ?>" fill="url(#cnmRiseSparkGrad)"></polygon>
                    <polyline points="<?php echo esc_attr($linePts); ?>" fill="none" stroke="#F2B84B" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"></polyline>
                    <?php foreach ($coords as $idx => $c):
                        $pt = $c['pt'];
                        $isBest = ($trajBestPt !== null && $pt['pct'] === $trajBestPt['pct']);
                        $tip = sprintf('%s (%s): %.1f%% (%.1f/%.1f)', $pt['label'], $pt['date'], $pt['pct'], $pt['obtained'], $pt['max']);
                        ?>
                        <circle cx="<?php echo esc_attr((string)$c['x']); ?>"
                                cy="<?php echo esc_attr((string)$c['y']); ?>"
                                r="<?php echo $isBest ? '5.5' : '4'; ?>"
                                fill="<?php echo $isBest ? '#4ECDC4' : '#F2B84B'; ?>"
                                stroke="#080F1D"
                                stroke-width="2">
                            <title><?php echo esc_html($tip); ?></title>
                        </circle>
                    <?php endforeach; ?>
                </svg>
                <div class="cnm-rise-spark-axis">
                    <span>Earliest: <?php echo esc_html($trajPoints[0]['date'] . ' · ' . sprintf('%.1f%%', $trajPoints[0]['pct'])); ?></span>
                    <span><?php echo (int)$trajCount; ?> recorded checkpoints</span>
                    <span>Latest: <?php echo esc_html($trajPoints[$trajCount - 1]['date'] . ' · ' . sprintf('%.1f%%', $trajPoints[$trajCount - 1]['pct'])); ?></span>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Section 3: Performance Evidence Summary & Past Rehearsal History -->
    <div class="cnm-rise-card cnm-rise-history-card">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Rehearsal History &amp; Evidence</h2>
            <span class="cnm-rise-subtle-hint">Recorded performance evidence from server-timed attempts</span>
        </div>

        <!-- Evidence Summary Metrics Strip -->
        <div class="cnm-rise-metrics-grid">
            <div class="cnm-rise-metric-box">
                <span class="cnm-rise-metric-num"><?php echo (int)($summary['total_completed_rehearsals'] ?? 0); ?></span>
                <span class="cnm-rise-metric-title">Completed Rehearsals</span>
                <span class="cnm-rise-metric-desc">Validated submitted exams</span>
            </div>
            <div class="cnm-rise-metric-box">
                <span class="cnm-rise-metric-num"><?php echo esc_html($summary['total_time_formatted'] ?? '0m'); ?></span>
                <span class="cnm-rise-metric-title">Total Timed Practice</span>
                <span class="cnm-rise-metric-desc">Actual elapsed exam time</span>
            </div>
            <div class="cnm-rise-metric-box">
                <span class="cnm-rise-metric-num"><?php echo esc_html((string)($summary['overall_score_percentage'] ?? 0)); ?>%</span>
                <span class="cnm-rise-metric-title">Overall Score Rate</span>
                <span class="cnm-rise-metric-desc">
                    <?php echo sprintf('%.1f / %.1f pts', (float)($summary['total_score_obtained'] ?? 0), (float)($summary['total_max_score'] ?? 0)); ?>
                </span>
            </div>
        </div>

        <!-- History Table / Feed -->
        <?php if (!empty($history)): ?>
            <div class="cnm-rise-table-container">
                <table class="cnm-rise-history-table">
                    <thead>
                        <tr>
                            <th>Date / Rehearsal</th>
                            <th>Exam / Type</th>
                            <th>Score Obtained</th>
                            <th>Accuracy</th>
                            <th>Time Elapsed</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td>
                                    <div class="cnm-rise-row-title"><?php echo esc_html($h['title']); ?></div>
                                    <div class="cnm-rise-row-date"><?php echo esc_html($h['started_at'] ?? '—'); ?></div>
                                </td>
                                <td>
                                    <span class="cnm-rise-exam-pill"><?php echo esc_html($h['exam_type']); ?></span>
                                    <span class="cnm-rise-type-pill"><?php echo esc_html($h['rehearsal_type']); ?></span>
                                </td>
                                <td>
                                    <?php if ($h['status'] === 'submitted' || $h['status'] === 'expired'): ?>
                                        <strong><?php echo sprintf('%.2f / %.2f', (float)$h['score_obtained'], (float)$h['max_score']); ?></strong>
                                    <?php else: ?>
                                        <span class="cnm-rise-dim">In Progress</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $sc = $h['score_summary'];
                                    if ($sc && isset($sc['accuracy_pct'])) {
                                        echo sprintf('%.1f%% (%d of %d)', (float)$sc['accuracy_pct'], (int)$sc['correct_count'], (int)$sc['attempted_count']);
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php
                                    $el = (int)$h['elapsed_seconds'];
                                    echo sprintf('%dm %02ds', (int)floor($el / 60), $el % 60);
                                    ?>
                                </td>
                                <td>
                                    <span class="cnm-rise-status-badge cnm-rise-status-<?php echo esc_attr($h['status']); ?>">
                                        <?php echo esc_html(ucfirst(str_replace('_', ' ', $h['status']))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($h['status'] === 'submitted' || $h['status'] === 'expired'): ?>
                                        <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($h['attempt_uid']) . '/results')); ?>" class="cnm-rise-btn cnm-rise-btn-sm">
                                            View Results &amp; Debrief
                                        </a>
                                    <?php else: ?>
                                        <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($h['attempt_uid']))); ?>" class="cnm-rise-btn cnm-rise-btn-sm cnm-rise-btn-primary">
                                            Resume Cockpit
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="cnm-rise-empty-state">
                <div class="cnm-rise-empty-icon" aria-hidden="true">⏱️</div>
                <h3>No Rehearsals Recorded Yet</h3>
                <p>Complete your first timed rehearsal above to establish baseline exam performance metrics and pacing evidence.</p>
            </div>
        <?php endif; ?>
    </div>

</div>

<!-- Client Controller Script -->
<script>
(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-home-root');
    if (!root) return;

    const studentId = parseInt(root.dataset.studentId || '0', 10);
    const startBtn = document.getElementById('cnmStartRehearsalBtn');
    const feedback = document.getElementById('cnmStartFeedback');
    const form = document.getElementById('cnmRehearsalSetupForm');

    // Handle template card selection highlight
    const templateCards = document.querySelectorAll('.cnm-rise-template-option');
    templateCards.forEach(card => {
        card.addEventListener('click', function() {
            templateCards.forEach(c => c.classList.remove('selected'));
            this.classList.add('selected');
        });
    });

    if (startBtn && form) {
        startBtn.addEventListener('click', async function() {
            startBtn.disabled = true;
            feedback.textContent = 'Initializing server exam clock...';
            feedback.style.color = '#F2B84B';

            const selectedTemplateInput = form.querySelector('input[name="rehearsal_template"]:checked');
            const templateId = selectedTemplateInput ? selectedTemplateInput.value : '';
            const duration = parseInt(document.getElementById('cnmRehearsalDurationSelect').value, 10);
            const examType = document.getElementById('cnmRehearsalExamTypeSelect').value;

            const checklist = [];
            form.querySelectorAll('input[name="setup_checklist[]"]:checked').forEach(cb => {
                checklist.push(cb.value);
            });

            const actionId = 'act_start_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            const payload = {
                template_id: templateId,
                duration_seconds: duration,
                exam_type: examType,
                setup_checklist: checklist,
                action_id: actionId
            };

            try {
                const restUrl = (window.wpApiSettings && window.wpApiSettings.root) ?
                    window.wpApiSettings.root + 'cnm-dashboard/v1/rise/rehearsal/start' :
                    '/wp-json/cnm-dashboard/v1/rise/rehearsal/start';

                const headers = {
                    'Content-Type': 'application/json',
                    'X-Action-ID': actionId
                };
                if (window.wpApiSettings && window.wpApiSettings.nonce) {
                    headers['X-WP-Nonce'] = window.wpApiSettings.nonce;
                }

                const res = await fetch(restUrl, {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify(payload)
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Failed to start rehearsal.');
                }

                const rehearsal = data.data && data.data.rehearsal ? data.data.rehearsal : data.data;
                const uid = rehearsal.attempt_uid;
                feedback.textContent = 'Rehearsal started! Navigating to examination cockpit...';
                feedback.style.color = '#10B981';

                setTimeout(() => {
                    window.location.href = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid);
                }, 300);
            } catch (err) {
                feedback.textContent = err.message || 'Error starting rehearsal.';
                feedback.style.color = '#F43F5E';
                startBtn.disabled = false;
            }
        });
    }

    // Live countdown timer for active rehearsal banner
    const activeTimer = document.getElementById('cnmHomeActiveTimer');
    if (activeTimer) {
        let remaining = parseInt(activeTimer.dataset.remaining || '0', 10);
        setInterval(() => {
            if (remaining > 0) {
                remaining--;
                const m = Math.floor(remaining / 60);
                const s = remaining % 60;
                activeTimer.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            } else {
                activeTimer.textContent = '00:00';
            }
        }, 1000);
    }

    // What-If Rank-Jump Simulator controller
    const simRoot = document.getElementById('cnmRiseRankSimulator');
    const slipSlider = document.getElementById('cnmSimSlipSlider');
    const skipSlider = document.getElementById('cnmSimSkipSlider');
    if (simRoot && slipSlider && skipSlider) {
        const baseScore = parseFloat(simRoot.dataset.baseScore || '0');
        const maxScore  = Math.max(1, parseFloat(simRoot.dataset.maxScore || '300'));
        const slipPool  = parseFloat(simRoot.dataset.slipPool || '0');
        const examType  = (simRoot.dataset.examType || 'JEE').toUpperCase();

        const slipReadout = document.getElementById('cnmSimSlipReadout');
        const skipReadout = document.getElementById('cnmSimSkipReadout');
        const projScoreEl = document.getElementById('cnmSimProjectedScore');
        const gainBadgeEl = document.getElementById('cnmSimGainBadge');
        const barBaseEl   = document.getElementById('cnmSimBarBase');
        const barPotEl    = document.getElementById('cnmSimBarPotential');
        const basePctTxt  = document.getElementById('cnmSimBasePctText');
        const potPctTxt   = document.getElementById('cnmSimPotPctText');
        const rankShiftEl = document.getElementById('cnmSimRankShiftText');

        function estimateBracket(pct, ex) {
            const p = Math.max(0, Math.min(100, pct));
            let percentile = 50.0;
            if (p >= 85) percentile = 99.85;
            else if (p >= 70) percentile = 99.1 + ((p - 70) / 15) * 0.75;
            else if (p >= 50) percentile = 96.2 + ((p - 50) / 20) * 2.9;
            else if (p >= 33) percentile = 90.0 + ((p - 33) / 17) * 6.2;
            else percentile = Math.max(25, (p / 33) * 90.0);

            const poolSize = ex === 'NEET' ? 2200000 : 1200000;
            const estRank = Math.max(10, Math.round(((100 - percentile) / 100) * poolSize));
            const bandTxt = estRank < 1000 ? 'Top 1K Band' :
                (estRank < 5000 ? '~AIR 1K–5K' :
                (estRank < 15000 ? '~AIR 5K–15K' :
                (estRank < 40000 ? '~AIR 15K–40K' : '~AIR ' + Math.round(estRank / 1000) + 'K')));
            return { percentile: percentile.toFixed(1), band: bandTxt };
        }

        function recalcSim() {
            const slipPct = parseInt(slipSlider.value, 10) || 0;
            const skipQs  = parseInt(skipSlider.value, 10) || 0;
            const slipGain = Math.round((slipPool * slipPct) / 100);
            const skipGain = skipQs * 4;
            const rawGain = slipGain + skipGain;
            const simScore = Math.min(maxScore, baseScore + rawGain);
            const actualGain = Math.max(0, Math.round(simScore - baseScore));

            if (slipReadout) slipReadout.textContent = slipPct + '% (+' + slipGain + ')';
            if (skipReadout) skipReadout.textContent = skipQs + ' Qs (+' + skipGain + ')';
            if (projScoreEl) projScoreEl.textContent = Math.round(simScore) + ' / ' + Math.round(maxScore);
            if (gainBadgeEl) gainBadgeEl.textContent = '+' + actualGain + ' Marks';

            const basePct = Math.min(100, (baseScore / maxScore) * 100);
            const potPct  = Math.min(100, (simScore / maxScore) * 100);
            if (barBaseEl) barBaseEl.style.width = basePct.toFixed(1) + '%';
            if (barPotEl)  barPotEl.style.width = potPct.toFixed(1) + '%';
            if (basePctTxt) basePctTxt.textContent = basePct.toFixed(1) + '%';
            if (potPctTxt)  potPctTxt.textContent = potPct.toFixed(1) + '%';

            if (rankShiftEl) {
                const curB = estimateBracket(basePct, examType);
                const newB = estimateBracket(potPct, examType);
                rankShiftEl.textContent = curB.percentile + '%ile (' + curB.band + ') → ' + newB.percentile + '%ile (' + newB.band + ')';
            }
        }

        slipSlider.addEventListener('input', recalcSim);
        skipSlider.addEventListener('input', recalcSim);
        recalcSim();
    }
})();
</script>
