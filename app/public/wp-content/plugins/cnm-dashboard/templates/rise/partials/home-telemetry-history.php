<?php
/**
 * Partial: RISE Home — Rank-Jump Simulator, Score Trajectory & Past Rehearsal History.
 */
if (!defined('ABSPATH')) {
    exit;
}
?>

    <!-- Progressive Disclosure Drawer: Telemetry, What-If Simulator & History -->
    <div class="cnm-progressive-drawer cnm-u-mt-6" id="cnmRiseTelemetryHistoryDrawer" data-drawer-id="cnmRiseTelemetryHistoryDrawer">
        <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmRiseTelemetryHistoryDrawer">
            <span class="cnm-progressive-drawer__toggle-label">📊 Explore What-If Rank Simulator, Score Trajectory &amp; Past Rehearsal History</span>
            <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
        </button>
        <div class="cnm-progressive-drawer__body">

            <!-- Section 2.5: Interactive "Marks Left on the Table" & What-If Rank-Jump Simulator -->
    <div class="cnm-rise-card cnm-rise-sim-card" id="cnmRiseRankSimulator"
         data-base-score="<?php echo esc_attr((string)$simBaseScore); ?>"
         data-max-score="<?php echo esc_attr((string)$simMaxScore); ?>"
         data-slip-pool="<?php echo esc_attr((string)$simSlipPoolMarks); ?>"
         data-exam-type="<?php echo esc_attr($simExamType); ?>"
         data-sample-size="<?php echo esc_attr((string)$simSampleSize); ?>"
         data-confidence="<?php echo esc_attr($simConfidenceLabel); ?>">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge cnm-mb-2">Projected Rehearsal Impact · What-If Simulator</div>
                <h2 class="cnm-rise-section-title">Marks Left on the Table &amp; Rank-Jump Simulator</h2>
                <span class="cnm-rise-subtle-hint">Model how cutting avoidable errors and converting skipped mediums shifts your heuristic rank band.</span>
            </div>
            <span class="cnm-rise-telemetry-pill <?php echo $simIsCalibration ? 'is-calibration' : ''; ?>">
                <?php if ($simIsCalibration): ?>
                    <?php echo esc_html('Awaiting First Mock · ' . $simExamType); ?>
                <?php else: ?>
                    <?php echo esc_html(sprintf('Estimate · based on %d %s · %s (%s)', $simSampleSize, $simSampleSize === 1 ? 'mock' : 'mocks', $simConfidenceLabel, $simExamType)); ?>
                <?php endif; ?>
            </span>
        </div>

        <?php if ($simIsCalibration): ?>
            <div class="cnm-rise-empty-state cnm-p-5 cnm-border-dashed cnm-radius-md cnm-u-text-center">
                <div class="cnm-fs-base cnm-u-font-bold cnm-u-color-primary cnm-mb-2">No recorded mock score yet</div>
                <p class="cnm-mx-auto cnm-mb-3 cnm-max-w-sm cnm-fs-md cnm-u-color-muted cnm-leading-normal">
                    Complete your first timed CBT rehearsal or log a mock test score to unlock a real baseline, avoidable slip pool, and heuristic rank-band estimate.
                </p>
                <div class="cnm-rise-sim-ctas cnm-u-justify-center">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/cbt')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                        Launch First Timed CBT Mock &rarr;
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                        Log a Mock Test Score &rarr;
                    </a>
                </div>
            </div>
        <?php else: ?>
        <div class="cnm-rise-sim-kpis">
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Current Baseline</span>
                <span class="cnm-rise-sim-kpi-val"><?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?> <small class="cnm-fs-sm cnm-text-teal">(<?php echo esc_html((string)$simBasePct); ?>%)</small></span>
            </div>
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Avoidable Slip Pool</span>
                <span class="cnm-rise-sim-kpi-val cnm-text-rose">-<?php echo (int)$simSlipPoolMarks; ?> Marks <small class="cnm-fs-sm cnm-u-color-muted">(<?php echo (int)$simIncorrectCount; ?> err)</small></span>
            </div>
            <div class="cnm-rise-sim-kpi">
                <span class="cnm-rise-sim-kpi-label">Skipped Candidates</span>
                <span class="cnm-rise-sim-kpi-val cnm-u-text-gold"><?php echo (int)$simUnattemptedCount; ?> Qs <small class="cnm-fs-sm cnm-u-color-muted">(+4/Q upside)</small></span>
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
                        <div id="cnmSimProjectedScore" class="cnm-fs-4xl cnm-fw-black cnm-u-color-primary cnm-leading-none cnm-u-mt-1">
                            <?php echo esc_html(sprintf('%.0f / %.0f', $simBaseScore, $simMaxScore)); ?>
                        </div>
                    </div>
                    <span class="cnm-rise-sim-gain-badge" id="cnmSimGainBadge">+0 Marks</span>
                </div>

                <div class="cnm-rise-dual-bar-wrap">
                    <div class="cnm-rise-dual-bar-track" role="img" aria-label="Baseline versus Unlocked Potential progress bar">
                        <div class="cnm-rise-dual-bar-potential" id="cnmSimBarPotential" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                        <div class="cnm-rise-dual-bar-base" id="cnmSimBarBase" style="width: <?php echo esc_attr((string)$simBasePct); ?>%;"></div>
                    </div>
                    <div class="cnm-rise-dual-bar-legend">
                        <span><strong class="cnm-text-teal">&#9632;</strong> Current Baseline (<span id="cnmSimBasePctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                        <span><strong class="cnm-u-text-gold">&#9632;</strong> Unlocked Potential (<span id="cnmSimPotPctText"><?php echo esc_html((string)$simBasePct); ?>%</span>)</span>
                    </div>
                </div>

                <div class="cnm-rise-rank-shift-box">
                    <div class="cnm-rise-sim-kpi-label">Heuristic Percentile &amp; Rank Band Shift</div>
                    <div id="cnmSimRankShiftText" class="cnm-fs-body cnm-fw-extrabold cnm-u-color-primary cnm-u-mt-1">
                        Calibrating shift...
                    </div>
                    <div class="cnm-rise-subtle-hint cnm-fs-xs cnm-u-mt-1">
                        <?php echo esc_html(sprintf('Estimate · based on %d %s · %s — uncalibrated heuristic bracket model, not an official NTA rank guarantee.', $simSampleSize, $simSampleSize === 1 ? 'mock' : 'mocks', $simConfidenceLabel)); ?>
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
        <?php endif; ?>
    </div>

    <!-- Section 2.8: RISE Rehearsal Score Trajectory Sparkline -->
    <div class="cnm-rise-card cnm-rise-traj-card" id="cnmRiseTrajectoryCard">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge cnm-mb-2">Score Trend</div>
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
                <div class="cnm-rise-empty-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                </div>
                <h3>No Rehearsals Recorded Yet</h3>
                <p>Complete your first timed rehearsal above to establish baseline exam performance metrics and pacing evidence.</p>
            </div>
        <?php endif; ?>
    </div>

        </div><!-- /.cnm-progressive-drawer__body -->
    </div><!-- /#cnmRiseTelemetryHistoryDrawer -->
