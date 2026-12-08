<?php
/**
 * Template: REINFORCE Drills (timed sectional/speed drills)
 *
 * Route: /dashboard/reinforce/drills[?drill={uid}]
 * - Hub: resumable drills, start sectional/speed drill, history, mistake-queue summary
 * - Run: server-timed drill (reload / cross-tab safe)
 * - Results: immutable original attempt; assisted feedback is a separate, clearly labelled view
 *
 * Parent viewers are strictly read-only and see redacted summaries only.
 */

if (!defined('ABSPATH')) {
    exit;
}

$hasAccess     = !empty($has_access);
$isParentView  = !empty($is_parent_view);
$studentIdVal  = (int) ($student['id'] ?? ($studentId ?? 0));
$drill         = $drill ?? null;
$drillError    = $drill_error ?? '';
$activeDrills  = $active_drills ?? [];
$history       = $history ?? [];
$availableSets = $available_sets ?? [];
$queueSummary  = $queue_summary ?? ['pending' => 0, 'failed' => 0, 'passed' => 0, 'due_now' => 0];
$unavailable   = !empty($unavailable);
$unavailableMsg = $unavailable_message ?? 'Drills are temporarily unavailable.';
$returnTo      = $return_to ?? '';
$returnToUrl   = $return_to_url ?? '';
$returnToLabel = $return_to_label ?? '';

$pulseSnapshot = null;
if ($hasAccess && $studentIdVal > 0 && class_exists(\CNM\Dashboard\App\Services\Intelligence\StudentPulseService::class)) {
    try {
        $pulseSnapshot = (new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService())->getPulseSnapshot($studentIdVal);
    } catch (\Throwable $e) {
        $pulseSnapshot = null;
    }
}
$pulseVelocity = is_array($pulseSnapshot['solving_velocity'] ?? null) ? $pulseSnapshot['solving_velocity'] : [];
$drillTargetExam = (string) ($student['target_exam'] ?? ($pulseSnapshot['dream_target']['exam_stream'] ?? 'JEE'));
$drillBenchmarkSec = (int) ($pulseVelocity['benchmark_seconds'] ?? ((stripos($drillTargetExam, 'NEET') !== false) ? 48 : 90));
$drillActiveCombo = (int) ($pulseVelocity['active_combo_streak'] ?? 0);
$drillLessonId = is_array($drill) ? (int) ($drill['lesson_id'] ?? 0) : 0;

$extra = [];
if ($returnTo !== '') {
    $extra['return_to'] = $returnTo;
}
if ($isParentView && $studentIdVal > 0) {
    $extra['student_id'] = $studentIdVal;
}
$qs = function (array $more = []) use ($extra): string {
    $all = array_merge($extra, $more);
    return empty($all) ? '' : '?' . http_build_query($all);
};
$queueUrl = site_url('/dashboard/reinforce/reassessments') . $qs();
$hubUrl   = site_url('/dashboard/reinforce/drills') . $qs();
?>

<div class="cnm-reinforce-container cnm-drills-page" id="cnmReinforceDrills"
     data-student-id="<?php echo (int) $studentIdVal; ?>"
     data-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-lesson-id="<?php echo (int) $drillLessonId; ?>"
     data-benchmark-seconds="<?php echo (int) $drillBenchmarkSec; ?>">

    <?php if ($isParentView): ?>
        <div class="cnm-reinforce-banner cnm-parent-notice-banner" id="cnmParentNotice">
            <span class="cnm-banner-icon" aria-hidden="true">👁️</span>
            <div class="cnm-banner-text">
<strong>Parent Observer Mode</strong>: drill summaries are read-only. Question text, answers and feedback stay private to the student.</div>
        </div>
    <?php endif; ?>

    <?php if (!$isParentView && (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')): ?>
        <?php echo cnm_render_pro_upgrade_gate_html(['program' => 'reinforce', 'is_readonly_banner' => true]); ?>
    <?php endif; ?>

    <?php if (!empty($returnToUrl)): ?>
        <div class="cnm-return-context-bar" id="cnm-return-context-bar">
            <a href="<?php echo esc_url($returnToUrl); ?>" class="cnm-btn cnm-btn-outline cnm-btn-back" id="cnm-btn-return-context">
                <span aria-hidden="true">←</span> <span>Back to <?php echo esc_html($returnToLabel ?: 'Previous Screen'); ?></span>
            </a>
        </div>
    <?php endif; ?>

    <?php if (!$hasAccess): ?>
        <div class="cnm-reinforce-unentitled-card" id="cnm-drills-unentitled-card">
            <div class="cnm-unentitled-badge">REINFORCE PROGRAMME</div>
            <div class="cnm-unentitled-actions" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:16px;">
                <?php $rfTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTrial['can_start_trial'])): ?>
                    <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="reinforce_gate">Start 7-Day Free Trial</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=reinforce_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REINFORCE Pro &rarr;</a>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare All Plans</a>
            </div>
            <h1 class="cnm-unentitled-title">Timed Drills &amp; Reassessment</h1>
            <p class="cnm-unentitled-desc">Timed drills and the mistake queue need an active REINFORCE entitlement.</p>
            <div class="cnm-unentitled-actions">
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-btn cnm-btn-primary">Return to REINFORCE Home</a>
            </div>
        </div>
    <?php elseif ($unavailable): ?>
        <div class="cnm-reinforce-unentitled-card" id="cnm-drills-unavailable">
            <div class="cnm-unentitled-badge">TEMPORARILY UNAVAILABLE</div>
            <h1 class="cnm-unentitled-title">Drills are not available right now</h1>
            <p class="cnm-unentitled-desc"><?php echo esc_html($unavailableMsg); ?></p>
            <div class="cnm-unentitled-actions">
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-btn cnm-btn-primary">Return to REINFORCE Home</a>
            </div>
        </div>
    <?php else: ?>

        <div class="cnm-reinforce-hero">
            <div class="cnm-hero-main">
                <div class="cnm-hero-tag"><span class="cnm-tag-pill cnm-tag-teal">REINFORCE</span><span class="cnm-tag-exam">DRILLS</span></div>
                <h1 class="cnm-hero-title">Timed Drills &amp; Problems</h1>
                <p class="cnm-hero-subtitle">The clock runs on the server, so reloading or opening another tab never resets your time. Marking: +4 correct, −1 incorrect, 0 unattempted.</p>
            </div>
            <div class="cnm-hero-actions">
                <a href="<?php echo esc_url($queueUrl); ?>" class="cnm-btn cnm-btn-outline" id="cnm-btn-open-queue">
                    <span>Mistake Queue (<?php echo (int) ($queueSummary['due_now'] ?? 0); ?> due)</span>
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>" class="cnm-btn cnm-btn-outline" id="cnm-btn-drills-doubts" style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
                    <span>Ask Execution Doubt &rarr;</span>
                </a>
            </div>
        </div>

        <?php if ($drillError !== ''): ?>
            <div class="cnm-drill-notice" id="cnm-drill-error" role="alert"><?php echo esc_html($drillError); ?></div>
        <?php endif; ?>

        <div class="cnm-drill-notice cnm-drill-hidden" id="cnm-drill-stale" role="alert">
            This drill changed in another tab or the time ended.
            <button type="button" class="cnm-btn cnm-btn-sm cnm-btn-primary" id="cnm-drill-reload">Reload latest</button>
        </div>

        <?php if (is_array($drill) && ($drill['status'] ?? '') === 'in_progress' && !$isParentView): ?>
            <!-- ===== Running drill ===== -->
            <section class="cnm-drill-run" id="cnmDrillRun"
                     data-drill-uid="<?php echo esc_attr($drill['drill_uid']); ?>"
                     data-version="<?php echo (int) $drill['version']; ?>"
                     data-remaining="<?php echo (int) $drill['remaining_seconds']; ?>">
                <div class="cnm-drill-run-head">
                    <div>
                        <h2 class="cnm-drill-title"><?php echo esc_html($drill['title']); ?></h2>
                        <span class="cnm-meta-text"><?php echo esc_html(ucfirst($drill['drill_type'])); ?> drill · <?php echo (int) $drill['question_count']; ?> questions</span>
                    </div>
                    <div class="cnm-drill-timer" id="cnm-drill-timer" role="timer" aria-live="off" data-low="0">--:--</div>
                </div>

                <?php if (!$isParentView): ?>
                    <!-- Opt-In Drill Pace Pacer & Calm Mode Bar -->
                    <?php
                    $isNeetExam = (isset($targetExam) && stripos($targetExam, 'NEET') !== false);
                    $drillTargetPace = $isNeetExam ? '48s/Q' : '90s/Q';
                    ?>
                    <div class="cnm-drill-pace-bar" id="cnmDrillPaceBar" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 12px 0 16px; padding: 12px 16px; background: rgba(22, 34, 56, 0.6); border: 1px solid rgba(78, 205, 196, 0.25); border-radius: 8px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 16px;" aria-hidden="true">⏱️</span>
                            <span style="font-size: 13px; font-weight: 600; color: #BBC7D8;">
                                Target Pace: <strong style="color: #4ECDC4;">&le; <?php echo esc_html($drillTargetPace); ?></strong>
                            </span>
                        </div>
                        <button type="button" class="cnm-btn cnm-btn-outline" id="cnmDrillCalmToggle" data-calm="0" style="min-height: 44px; padding: 0 16px; font-size: 13px; font-weight: 600;">
                            Calm Mode (Hide Pace)
                        </button>
                    </div>
                <?php endif; ?>

                <div class="cnm-speed-hud cnm-drill-speed-hud" id="cnmDrillSpeedLabHud" aria-label="Live Drill Pace and Combo Telemetry">
                    <div class="cnm-pace-gauge" id="cnmDrillPaceGauge" data-aura="emerald">
                        <div class="cnm-pace-gauge-head">
                            <span class="cnm-pace-eyebrow">⚡ LIVE Q PACE</span>
                            <span class="cnm-pace-active-q" id="cnmDrillPaceActiveQ">Q1 Active</span>
                        </div>
                        <div class="cnm-pace-gauge-body">
                            <strong class="cnm-pace-clock" id="cnmDrillPaceClock">0s</strong>
                            <span class="cnm-pace-bench">vs <?php echo (int) $drillBenchmarkSec; ?>s target</span>
                            <span class="cnm-pace-chip" id="cnmDrillPaceStatusChip">On Target</span>
                        </div>
                        <div class="cnm-pace-track" aria-hidden="true">
                            <div class="cnm-pace-fill" id="cnmDrillPaceFill" style="width: 4%;"></div>
                        </div>
                    </div>
                    <div class="cnm-combo-pill <?php echo $drillActiveCombo >= 2 ? 'is-hot' : ''; ?>" id="cnmDrillComboHud">
                        <span class="cnm-combo-flame" aria-hidden="true">🔥</span>
                        <div class="cnm-combo-meta">
                            <strong class="cnm-combo-count"><?php echo (int) $drillActiveCombo; ?>x</strong>
                            <span class="cnm-combo-label">Accuracy Combo</span>
                        </div>
                    </div>
                </div>

                <form id="cnmDrillForm" onsubmit="return false;">
                    <?php foreach ($drill['questions'] as $i => $q): ?>
                        <fieldset class="cnm-drill-q" data-question-id="<?php echo (int) $q['id']; ?>">
                            <legend><span class="cnm-drill-qno">Q<?php echo (int) ($i + 1); ?></span> <span data-no-i18n="1"><?php echo esc_html($q['question_text']); ?></span></legend>
                            <?php foreach ($q['choices'] as $c): ?>
                                <label class="cnm-drill-choice">
                                    <input type="radio" name="q_<?php echo (int) $q['id']; ?>" value="<?php echo esc_attr($c['id']); ?>"
                                        <?php checked($q['selected_choice_id'] ?? null, $c['id']); ?>>
                                    <span><strong><?php echo esc_html($c['id']); ?>.</strong> <span data-no-i18n="1"><?php echo esc_html($c['text']); ?></span></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>
                    <div class="cnm-drill-actions">
                        <span class="cnm-drill-save-state" id="cnm-drill-save-state" aria-live="polite"></span>
                        <button type="button" class="cnm-btn cnm-btn-primary" id="cnm-drill-submit">Submit Drill</button>
                    </div>
                </form>
            </section>

        <?php elseif (is_array($drill) && ($drill['status'] ?? '') !== 'in_progress'): ?>
            <!-- ===== Finished drill: immutable original attempt ===== -->
            <section class="cnm-drill-results" id="cnm-drill-results" data-drill-uid="<?php echo esc_attr($drill['drill_uid']); ?>">
                <h2 class="cnm-drill-title"><?php echo esc_html($drill['title']); ?></h2>
                <?php if (!empty($drill['timed_out'])): ?>
                    <div class="cnm-drill-notice" id="cnm-drill-timeout">Time ran out. Your saved answers were marked automatically.</div>
                <?php endif; ?>
                <div class="cnm-stats-bar-inline">
                    <div class="cnm-stat-card"><span class="cnm-stat-label">Score</span><span class="cnm-stat-val" id="cnm-drill-score"><?php echo esc_html(rtrim(rtrim(number_format((float) $drill['score_obtained'], 2), '0'), '.')); ?> / <?php echo (int) $drill['max_score']; ?></span></div>
                    <div class="cnm-stat-card"><span class="cnm-stat-label">Correct</span><span class="cnm-stat-val"><?php echo (int) $drill['correct_count']; ?></span></div>
                    <div class="cnm-stat-card"><span class="cnm-stat-label">Incorrect</span><span class="cnm-stat-val"><?php echo (int) $drill['incorrect_count']; ?></span></div>
                    <div class="cnm-stat-card"><span class="cnm-stat-label">Unattempted</span><span class="cnm-stat-val"><?php echo (int) $drill['unanswered_count']; ?></span></div>
                </div>
                <p class="cnm-drill-lock-note" id="cnm-drill-lock-note">Original attempt locked. Reviewing feedback never changes this score.</p>

                <?php if (!$isParentView): ?>
                    <?php
                    $drillCorrectCount   = (int) ($drill['correct_count'] ?? 0);
                    $drillIncorrectCount = (int) ($drill['incorrect_count'] ?? 0);
                    $drillTotalAnswered  = $drillCorrectCount + $drillIncorrectCount + (int) ($drill['unanswered_count'] ?? 0);
                    $drillAccuracyPct    = $drillTotalAnswered > 0 ? ($drillCorrectCount / $drillTotalAnswered) * 100 : 0.0;
                    $drillRecoverableMarks = $drillIncorrectCount * 4;
                    ?>
                    <?php if ($drillAccuracyPct < 50.0): ?>
                        <div class="cnm-decompression-card" id="cnmDrillDecompressionCard" style="background: #111A2B; border: 1px solid rgba(242, 184, 75, 0.3); border-radius: 12px; padding: 20px 24px; margin: 18px 0; box-shadow: 0 4px 16px rgba(0, 0, 0, 0.4);">
                            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
                                <span style="font-size: 20px;" aria-hidden="true">🛡️</span>
                                <span style="font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #F2B84B;">NEXT PRACTICE STEP</span>
                            </div>
                            <h3 style="font-size: 18px; font-weight: 700; color: #F4F7FC; margin: 0 0 8px;">
                                You completed the timed drill — and uncovered +<?php echo (int) $drillRecoverableMarks; ?> Recoverable Marks
                            </h3>
                            <p style="font-size: 14px; color: #BBC7D8; margin: 0 0 16px; line-height: 1.5;">
                                Low drill scores highlight where exam traps live before test day. Pick one calm next step:
                            </p>
                            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                                <button type="button" class="cnm-btn cnm-btn-primary" id="cnmBtnDrillReviewOne" onclick="var firstItem = document.querySelector('.cnm-drill-result-item'); if (firstItem) firstItem.scrollIntoView({behavior: 'smooth', block: 'center'});" style="min-height: 44px; font-weight: 600;">
                                    Review Just 1 Slip Below
                                </button>
                                <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-btn cnm-btn-outline" id="cnmBtnDrillReset" style="min-height: 44px; display: inline-flex; align-items: center; text-decoration: none;">
                                    Take a 60-Second Reset First →
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php
                    $drillResultQuestions = $drill['original_results']['questions'] ?? [];
                    $drillQCount = max(1, count($drillResultQuestions));
                    $drillElapsed = (int) ($drill['elapsed_seconds'] ?? 0);
                    $drillAvgPace = $drillElapsed > 0
                        ? max(1, (int) round($drillElapsed / $drillQCount))
                        : (isset($pulseVelocity['avg_seconds_per_q']) && $pulseVelocity['avg_seconds_per_q'] !== null ? (int) $pulseVelocity['avg_seconds_per_q'] : null);
                    $drillResultAura = 'emerald';
                    $drillResultChip = 'On Target';
                    if ($drillAvgPace !== null) {
                        if ($drillAvgPace > (int) round($drillBenchmarkSec * 1.35)) {
                            $drillResultAura = 'crimson';
                            $drillResultChip = 'Speed Bottleneck';
                        } elseif ($drillAvgPace > $drillBenchmarkSec) {
                            $drillResultAura = 'amber';
                            $drillResultChip = 'Pace Warning';
                        }
                    } else {
                        $drillResultChip = 'Attempt Locked';
                    }
                    $drillTrailingCombo = 0;
                    for ($cIdx = count($drillResultQuestions) - 1; $cIdx >= 0; $cIdx--) {
                        if (($drillResultQuestions[$cIdx]['status'] ?? '') === 'correct') {
                            $drillTrailingCombo++;
                        } else {
                            break;
                        }
                    }
                    $drillDisplayCombo = $drillActiveCombo > 0 ? $drillActiveCombo : $drillTrailingCombo;
                    ?>
                    <div class="cnm-speed-hud cnm-drill-speed-hud" id="cnmDrillResultSpeedHud" aria-label="Completed Drill Pace and Combo Summary">
                        <div class="cnm-pace-gauge" id="cnmDrillResultPaceGauge" data-aura="<?php echo esc_attr($drillResultAura); ?>">
                            <div class="cnm-pace-gauge-head">
                                <span class="cnm-pace-eyebrow">⚡ DRILL VELOCITY</span>
                                <span class="cnm-pace-active-q"><?php echo (int) $drillQCount; ?> Questions</span>
                            </div>
                            <div class="cnm-pace-gauge-body">
                                <strong class="cnm-pace-clock"><?php echo $drillAvgPace !== null ? esc_html((string) $drillAvgPace . 's / Q') : 'Locked'; ?></strong>
                                <span class="cnm-pace-bench">vs <?php echo (int) $drillBenchmarkSec; ?>s target</span>
                                <span class="cnm-pace-chip"><?php echo esc_html($drillResultChip); ?></span>
                            </div>
                            <div class="cnm-pace-track" aria-hidden="true">
                                <div class="cnm-pace-fill" style="width: <?php echo $drillAvgPace !== null ? min(100, max(8, (int) round(($drillAvgPace / max(1, $drillBenchmarkSec * 1.5)) * 100))) : 50; ?>%;"></div>
                            </div>
                        </div>
                        <div class="cnm-combo-pill <?php echo $drillDisplayCombo >= 2 ? 'is-hot' : ''; ?>" id="cnmDrillResultComboHud">
                            <span class="cnm-combo-flame" aria-hidden="true">🔥</span>
                            <div class="cnm-combo-meta">
                                <strong class="cnm-combo-count"><?php echo (int) $drillDisplayCombo; ?>x</strong>
                                <span class="cnm-combo-label">Accuracy Combo</span>
                            </div>
                        </div>
                    </div>

                    <?php foreach ($drillResultQuestions as $rIdx => $r): ?>
                        <?php
                        $rQid = (int) ($r['question_id'] ?? ($r['id'] ?? 0));
                        $rLessonId = (int) ($r['lesson_id'] ?? $drillLessonId);
                        $rMissed = (($r['status'] ?? '') !== 'correct');
                        ?>
                        <div class="cnm-drill-result-item" data-question-id="<?php echo (int) $rQid; ?>">
                            <div class="cnm-drill-result-row cnm-drill-<?php echo esc_attr($r['status']); ?>">
                                <span class="cnm-drill-badge"><?php echo esc_html(strtoupper($r['status'])); ?></span>
                                <span class="cnm-drill-result-text" data-no-i18n="1"><?php echo esc_html($r['question_text']); ?></span>
                                <span class="cnm-drill-marks"><?php echo (int) $r['marks'] > 0 ? '+' : ''; ?><?php echo (int) $r['marks']; ?></span>
                            </div>
                            <?php if ($rQid > 0 && $rLessonId > 0): ?>
                                <div class="cnm-dna-tagger-bar cnm-dna-tagger-compact <?php echo $rMissed ? 'is-missed' : ''; ?>"
                                     data-question-id="<?php echo (int) $rQid; ?>"
                                     data-lesson-id="<?php echo (int) $rLessonId; ?>"
                                     data-q-label="Q<?php echo (int) ($rIdx + 1); ?>">
                                    <div class="cnm-dna-tagger-head">
                                        <span class="cnm-dna-tagger-label">🧬 Tag Error DNA (Q<?php echo (int) ($rIdx + 1); ?>)</span>
                                        <span class="cnm-dna-tagger-state" aria-live="polite"><?php echo $rMissed ? '1-tap classify leak' : 'Optional speed/accuracy tag'; ?></span>
                                    </div>
                                    <div class="cnm-dna-pills-row" role="group" aria-label="Tag Error DNA for Drill Question <?php echo (int) ($rIdx + 1); ?>">
                                        <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-purple" data-dna-type="concept_gap" data-dna-label="Concept Gap" aria-pressed="false">🧠 Concept Gap</button>
                                        <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-cyan" data-dna-type="formula_slip" data-dna-label="Formula Slip" aria-pressed="false">📐 Formula Slip</button>
                                        <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-amber" data-dna-type="calc_trap" data-dna-label="Calc Trap" aria-pressed="false">🔢 Calc Trap</button>
                                        <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-rose" data-dna-type="time_panic" data-dna-label="Time Panic" aria-pressed="false">⏱️ Time Panic</button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="cnm-drill-actions">
                        <button type="button" class="cnm-btn cnm-btn-outline" id="cnm-drill-open-feedback">View assisted feedback</button>
                        <a class="cnm-btn cnm-btn-primary" id="cnm-drill-open-queue" href="<?php echo esc_url($queueUrl); ?>">Go to Mistake Queue (<?php echo is_array($drill['mistakes_queued'] ?? null) ? count($drill['mistakes_queued']) : (int) ($drill['mistakes_queued'] ?? 0); ?>)</a>
                    </div>
                    <section class="cnm-drill-feedback cnm-drill-hidden" id="cnm-drill-feedback" aria-live="polite"></section>
                <?php else: ?>
                    <p class="cnm-drill-lock-note">Mistakes queued for the student: <?php echo (int) ($drill['mistakes_queued'] ?? 0); ?>. Details are private.</p>
                <?php endif; ?>

                <p class="cnm-drill-refocus-note" id="cnm-drill-refocus-note">
                    Mistakes feed your reassessment queue. Daily missions are completed from
                    <a href="<?php echo esc_url($drill['refocus_url'] ?? site_url('/dashboard/refocus')); ?>">REFOCUS</a>, never automatically.
                </p>
            </section>

        <?php else: ?>
            <!-- ===== Hub ===== -->
            <?php if (!empty($activeDrills)): ?>
                <section class="cnm-drill-section" id="cnm-drill-active-section">
                    <h2 class="cnm-section-title">Resume your drill</h2>
                    <?php foreach ($activeDrills as $a): ?>
                        <div class="cnm-drill-card">
                            <div class="cnm-drill-card-main">
                                <strong><?php echo esc_html($a['title']); ?></strong>
                                <span class="cnm-meta-text"><?php echo esc_html(ucfirst($a['drill_type'])); ?> · <?php echo (int) floor($a['remaining_seconds'] / 60); ?> min left</span>
                            </div>
                            <?php if (!$isParentView): ?>
                                <a class="cnm-btn cnm-btn-primary cnm-drill-resume" href="<?php echo esc_url($a['resume_url']); ?>">Resume</a>
                            <?php else: ?>
                                <span class="cnm-badge-observer">In progress (observer)</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <?php if (!$isParentView): ?>
                <section class="cnm-drill-section" id="cnm-drill-sets-section">
                    <div class="cnm-drill-sets-head">
                        <h2 class="cnm-section-title">Start a drill</h2>
                        <span class="cnm-drill-preset-status" id="cnmDrillPresetStatus" aria-live="polite">
                            <?php echo (int) count($availableSets); ?> drill sets ready
                        </span>
                    </div>

                    <div class="cnm-drill-preset-bar" id="cnmDrillPresetBar" role="group" aria-label="Micro-Blitz Drill Presets">
                        <button type="button" class="cnm-drill-preset-btn is-active" data-preset="all" aria-pressed="true">All Drills</button>
                        <button type="button" class="cnm-drill-preset-btn" data-preset="quick" aria-pressed="false">⚡ Quick Sprint (&lt;=15m)</button>
                        <button type="button" class="cnm-drill-preset-btn" data-preset="accuracy" aria-pressed="false">🎯 Accuracy Builder</button>
                        <button type="button" class="cnm-drill-preset-btn" data-preset="speed" aria-pressed="false">🔥 Speed Pressure</button>
                    </div>

                    <?php if (empty($availableSets)): ?>
                        <div class="cnm-no-match-card" id="cnm-drills-empty">
                            <h3 class="cnm-no-match-title">No drill-ready practice sets yet</h3>
                            <p class="cnm-no-match-desc">Published practice sets with questions will appear here.</p>
                        </div>
                    <?php else: ?>
                        <div class="cnm-drill-cards-list" id="cnmDrillCardsList">
                            <?php foreach ($availableSets as $s): ?>
                                <?php
                                $secMins = (int) ceil(((int) ($s['sectional_seconds'] ?? 0)) / 60);
                                $spdMins = (int) ceil(((int) ($s['speed_seconds'] ?? 0)) / 60);
                                $qCnt = (int) ($s['question_count'] ?? 0);
                                ?>
                                <div class="cnm-drill-card"
                                     data-lesson-id="<?php echo (int) $s['lesson_id']; ?>"
                                     data-sectional-mins="<?php echo (int) $secMins; ?>"
                                     data-speed-mins="<?php echo (int) $spdMins; ?>"
                                     data-question-count="<?php echo (int) $qCnt; ?>">
                                    <div class="cnm-drill-card-main">
                                        <strong><?php echo esc_html($s['title']); ?></strong>
                                        <span class="cnm-meta-text"><?php echo esc_html($s['subject_name']); ?> · <?php echo esc_html($s['chapter_name']); ?> · <?php echo (int) $qCnt; ?> Qs</span>
                                    </div>
                                    <div class="cnm-drill-card-actions">
                                        <button type="button" class="cnm-btn cnm-btn-outline cnm-drill-start" data-type="sectional" data-lesson-id="<?php echo (int) $s['lesson_id']; ?>">Sectional · <?php echo (int) $secMins; ?> min</button>
                                        <button type="button" class="cnm-btn cnm-btn-primary cnm-drill-start" data-type="speed" data-lesson-id="<?php echo (int) $s['lesson_id']; ?>">Speed · <?php echo (int) $spdMins; ?> min</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="cnm-no-match-card cnm-drill-hidden" id="cnmDrillPresetEmpty">
                            <h3 class="cnm-no-match-title">No quick drills under 15 minutes</h3>
                            <p class="cnm-no-match-desc">Current published sets exceed 15 minutes. Switch back to all drills to launch a sectional or speed session.</p>
                            <button type="button" class="cnm-btn cnm-btn-outline" id="cnmDrillPresetReset">Show All Drills</button>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="cnm-drill-section" id="cnm-drill-history-section">
                <h2 class="cnm-section-title">Drill history</h2>
                <?php if (empty($history)): ?>
                    <p class="cnm-meta-text" id="cnm-drill-history-empty">No finished drills yet.</p>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                        <div class="cnm-drill-card">
                            <div class="cnm-drill-card-main">
                                <strong><?php echo esc_html($h['title']); ?></strong>
                                <span class="cnm-meta-text"><?php echo esc_html(ucfirst($h['drill_type'])); ?> · <?php echo esc_html(rtrim(rtrim(number_format((float) ($h['score_obtained'] ?? 0), 2), '0'), '.')); ?> / <?php echo (int) ($h['max_score'] ?? 0); ?><?php echo !empty($h['timed_out']) ? ' · timed out' : ''; ?></span>
                            </div>
                            <?php if (!$isParentView): ?>
                                <a class="cnm-btn cnm-btn-outline" href="<?php echo esc_url(site_url('/dashboard/reinforce/drills') . $qs(['drill' => $h['drill_uid']])); ?>">Results</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($hasAccess && !$unavailable && !$isParentView): ?>
        <div class="cnm-sl-toast" id="cnmDrillSpeedLabToast" role="status" aria-live="polite"></div>
    <?php endif; ?>
</div>

<?php if ($hasAccess && !$unavailable && !$isParentView): ?>
<script>
(function () {
    'use strict';
    var root = document.getElementById('cnmReinforceDrills');
    if (!root) return;
    var API = '/wp-json/cnm-dashboard/v1/reinforce/drills';
    var restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>';
    var hubUrl = <?php echo wp_json_encode($hubUrl); ?>;
    var extraQs = <?php echo wp_json_encode(ltrim($qs(), '?')); ?>;
    var drillLessonId = parseInt(root.getAttribute('data-lesson-id') || '0', 10) || 0;
    var drillBenchSec = parseInt(root.getAttribute('data-benchmark-seconds') || '90', 10) || 90;

    function aid(p) { return p + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9); }
    function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
    function call(method, url, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); });
    }
    function show(id) { var e = document.getElementById(id); if (e) e.classList.remove('cnm-drill-hidden'); }

    var drillToastEl = document.getElementById('cnmDrillSpeedLabToast');
    var drillToastTimer = null;
    function showDrillToast(msg) {
        if (!drillToastEl || !msg) return;
        drillToastEl.textContent = msg;
        drillToastEl.classList.add('is-visible');
        if (drillToastTimer) clearTimeout(drillToastTimer);
        drillToastTimer = setTimeout(function () {
            drillToastEl.classList.remove('is-visible');
        }, 3200);
    }

    function renderDnaTaggerHtml(qid, qLabel) {
        var idNum = parseInt(qid, 10) || 0;
        if (!idNum || !drillLessonId) return '';
        return '<div class="cnm-dna-tagger-bar cnm-dna-tagger-compact" data-question-id="' + idNum + '" data-lesson-id="' + drillLessonId + '" data-q-label="' + esc(qLabel) + '">' +
            '<div class="cnm-dna-tagger-head">' +
                '<span class="cnm-dna-tagger-label">🧬 Tag Error DNA</span>' +
                '<span class="cnm-dna-tagger-state" aria-live="polite">1-tap classify</span>' +
            '</div>' +
            '<div class="cnm-dna-pills-row" role="group" aria-label="Tag Error DNA">' +
                '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-purple" data-dna-type="concept_gap" data-dna-label="Concept Gap" aria-pressed="false">🧠 Concept Gap</button>' +
                '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-cyan" data-dna-type="formula_slip" data-dna-label="Formula Slip" aria-pressed="false">📐 Formula Slip</button>' +
                '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-amber" data-dna-type="calc_trap" data-dna-label="Calc Trap" aria-pressed="false">🔢 Calc Trap</button>' +
                '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-rose" data-dna-type="time_panic" data-dna-label="Time Panic" aria-pressed="false">⏱️ Time Panic</button>' +
            '</div>' +
        '</div>';
    }

    root.addEventListener('click', function (e) {
        var pill = e.target && e.target.closest ? e.target.closest('.cnm-dna-pill-btn') : null;
        if (!pill) return;
        var bar = pill.closest('.cnm-dna-tagger-bar');
        if (!bar) return;
        var qid = parseInt(bar.getAttribute('data-question-id') || '0', 10);
        var lsnId = parseInt(bar.getAttribute('data-lesson-id') || '0', 10) || drillLessonId;
        var dnaType = pill.getAttribute('data-dna-type') || '';
        var dnaLabel = pill.getAttribute('data-dna-label') || dnaType;
        var qLabel = bar.getAttribute('data-q-label') || ('Q' + qid);
        if (!qid || !lsnId || !dnaType) return;

        var siblingPills = bar.querySelectorAll('.cnm-dna-pill-btn');
        Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = true; });
        var stateEl = bar.querySelector('.cnm-dna-tagger-state');
        if (stateEl) stateEl.textContent = 'Saving Error DNA...';

        call('POST', '/wp-json/cnm-dashboard/v1/reinforce/quick-dna-tag', {
            question_id: qid,
            lesson_id: lsnId,
            dna_type: dnaType
        }).then(function (res) {
            Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = false; });
            if (res.ok && res.data && res.data.status === 'success') {
                Array.prototype.forEach.call(siblingPills, function (btn) {
                    var active = (btn === pill);
                    btn.classList.toggle('is-selected', active);
                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                if (stateEl) stateEl.textContent = 'Logged: ' + dnaLabel + ' ✓';
                showDrillToast('🧬 Tagged ' + dnaLabel + ' for ' + qLabel + ' — Error DNA updated');
            } else {
                if (stateEl) stateEl.textContent = (res.data && res.data.message) ? res.data.message : 'Tag failed — retry';
            }
        }).catch(function () {
            Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = false; });
            if (stateEl) stateEl.textContent = 'Offline — tap to retry';
        });
    });

    // ---- Start (hub) ----
    var startBtns = document.querySelectorAll('.cnm-drill-start');
    Array.prototype.forEach.call(startBtns, function (btn) {
        btn.addEventListener('click', function () {
            btn.disabled = true;
            call('POST', API + '/start', {
                lesson_id: parseInt(btn.getAttribute('data-lesson-id'), 10),
                drill_type: btn.getAttribute('data-type'),
                action_id: aid('start')
            }).then(function (res) {
                if (res.ok && res.data && res.data.drill) {
                    window.location.href = '/dashboard/reinforce/drills?drill=' + encodeURIComponent(res.data.drill.drill_uid) + (extraQs ? '&' + extraQs : '');
                } else {
                    btn.disabled = false;
                    var n = document.getElementById('cnm-drill-error');
                    if (n) { n.textContent = (res.data && res.data.message) || 'Could not start drill.'; }
                }
            }).catch(function () { btn.disabled = false; });
        });
    });

    // ---- Running drill ----
    var run = document.getElementById('cnmDrillRun');
    if (run) {
        var uid = run.getAttribute('data-drill-uid');
        var version = parseInt(run.getAttribute('data-version'), 10);
        var remaining = parseInt(run.getAttribute('data-remaining'), 10);
        var timerEl = document.getElementById('cnm-drill-timer');
        var saveEl = document.getElementById('cnm-drill-save-state');
        var anchor = performance.now();
        var anchorRemaining = remaining;
        var finished = false;
        var chain = Promise.resolve();

        function fmt(s) { s = Math.max(0, s); var m = Math.floor(s / 60), x = s % 60; return (m < 10 ? '0' : '') + m + ':' + (x < 10 ? '0' : '') + x; }
        function tick() {
            if (finished) return;
            var left = Math.max(0, Math.ceil(anchorRemaining - (performance.now() - anchor) / 1000));
            timerEl.textContent = fmt(left);
            timerEl.setAttribute('data-low', left <= 60 ? '1' : '0');
            if (left <= 0) { finished = true; settle(); }
        }
        function resync() {
            call('GET', API + '/' + encodeURIComponent(uid)).then(function (res) {
                if (!res.ok || !res.data || !res.data.drill) return;
                var d = res.data.drill;
                if (d.status !== 'in_progress') { finished = true; settle(); return; }
                anchor = performance.now();
                anchorRemaining = d.remaining_seconds;
                version = d.version;
            });
        }
        function settle() {
            call('GET', API + '/' + encodeURIComponent(uid)).then(function () {
                window.location.href = '/dashboard/reinforce/drills?drill=' + encodeURIComponent(uid) + (extraQs ? '&' + extraQs : '');
            });
        }
        tick();
        setInterval(tick, 500);
        setInterval(resync, 20000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) resync(); });

        // Live Per-Question Pace Gauge for active drill
        var drillFields = Array.prototype.slice.call(run.querySelectorAll('.cnm-drill-q[data-question-id]'));
        var drillQIdxById = {};
        var drillElapsedByQ = {};
        var drillActiveQ = 0;
        drillFields.forEach(function (fs, idx) {
            var qid = parseInt(fs.getAttribute('data-question-id') || '0', 10);
            if (qid > 0) {
                drillQIdxById[qid] = idx + 1;
                drillElapsedByQ[qid] = 0;
                if (!drillActiveQ) drillActiveQ = qid;
            }
        });
        var dGauge = document.getElementById('cnmDrillPaceGauge');
        var dActiveQEl = document.getElementById('cnmDrillPaceActiveQ');
        var dClockEl = document.getElementById('cnmDrillPaceClock');
        var dChipEl = document.getElementById('cnmDrillPaceStatusChip');
        var dFillEl = document.getElementById('cnmDrillPaceFill');

        function renderDrillPace() {
            if (finished || !drillActiveQ || !dGauge) return;
            var sec = drillElapsedByQ[drillActiveQ] || 0;
            var aura = sec > Math.round(drillBenchSec * 1.35) ? 'crimson' : (sec > drillBenchSec ? 'amber' : 'emerald');
            dGauge.setAttribute('data-aura', aura);
            if (dActiveQEl) dActiveQEl.textContent = 'Q' + (drillQIdxById[drillActiveQ] || 1) + ' Active';
            if (dClockEl) dClockEl.textContent = sec + 's';
            if (dChipEl) dChipEl.textContent = aura === 'crimson' ? 'Time Trap Risk' : (aura === 'amber' ? 'Pace Warning' : 'On Target');
            if (dFillEl) dFillEl.style.width = Math.min(100, Math.max(4, Math.round((sec / (drillBenchSec * 1.5)) * 100))) + '%';
        }

        var calmToggle = document.getElementById('cnmDrillCalmToggle');
        var speedHud = document.getElementById('cnmDrillSpeedLabHud');
        if (calmToggle && speedHud) {
            if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.calm_timers) {
                calmToggle.setAttribute('data-calm', '1');
                calmToggle.textContent = 'Show Live Pace';
                speedHud.style.display = 'none';
            }
            calmToggle.addEventListener('click', function () {
                var isCalm = calmToggle.getAttribute('data-calm') === '1';
                isCalm = !isCalm;
                calmToggle.setAttribute('data-calm', isCalm ? '1' : '0');
                calmToggle.textContent = isCalm ? 'Show Live Pace' : 'Calm Mode (Hide Pace)';
                speedHud.style.display = isCalm ? 'none' : 'flex';
            });
            window.addEventListener('cnm:prefs-changed', function (ev) {
                var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
                if (!p || !p.tools) return;
                if (typeof p.tools.calm_timers !== 'undefined') {
                    var isCalm = !!p.tools.calm_timers;
                    calmToggle.setAttribute('data-calm', isCalm ? '1' : '0');
                    calmToggle.textContent = isCalm ? 'Show Live Pace' : 'Calm Mode (Hide Pace)';
                    speedHud.style.display = isCalm ? 'none' : 'flex';
                }
            });
        }
        if (drillActiveQ && dGauge) {
            renderDrillPace();
            setInterval(function () {
                if (finished || document.hidden || !drillActiveQ) return;
                drillElapsedByQ[drillActiveQ] = (drillElapsedByQ[drillActiveQ] || 0) + 1;
                renderDrillPace();
            }, 1000);
            run.addEventListener('focusin', function (e) {
                var qFs = e.target && e.target.closest ? e.target.closest('.cnm-drill-q[data-question-id]') : null;
                if (qFs) {
                    drillActiveQ = parseInt(qFs.getAttribute('data-question-id') || '0', 10) || drillActiveQ;
                    renderDrillPace();
                }
            });
            run.addEventListener('pointerdown', function (e) {
                var qFs = e.target && e.target.closest ? e.target.closest('.cnm-drill-q[data-question-id]') : null;
                if (qFs) {
                    drillActiveQ = parseInt(qFs.getAttribute('data-question-id') || '0', 10) || drillActiveQ;
                    renderDrillPace();
                }
            });
        }

        document.getElementById('cnmDrillForm').addEventListener('change', function (e) {
            var t = e.target;
            if (!t || t.type !== 'radio') return;
            var q = t.closest('.cnm-drill-q');
            var qid = parseInt(q.getAttribute('data-question-id'), 10);
            var choice = t.value;
            saveEl.textContent = 'Saving…';
            chain = chain.then(function () {
                return call('POST', API + '/' + encodeURIComponent(uid) + '/answer', {
                    question_id: qid, choice_id: choice, action_id: aid('ans_' + qid), expected_version: version
                }).then(function (res) {
                    if (res.ok && res.data && res.data.drill) {
                        version = res.data.drill.version;
                        saveEl.textContent = 'Saved';
                    } else if (res.status === 409) {
                        saveEl.textContent = '';
                        show('cnm-drill-stale');
                    } else {
                        saveEl.textContent = (res.data && res.data.message) || 'Could not save';
                    }
                }).catch(function () { saveEl.textContent = 'Offline — retry'; });
            });
        });

        document.getElementById('cnm-drill-submit').addEventListener('click', function (e) {
            e.target.disabled = true;
            chain.then(function () {
                return call('POST', API + '/' + encodeURIComponent(uid) + '/submit', { action_id: aid('submit') });
            }).then(function (res) {
                if (res.ok) { finished = true; settle(); }
                else if (res.status === 409) { show('cnm-drill-stale'); e.target.disabled = false; }
                else { e.target.disabled = false; saveEl.textContent = (res.data && res.data.message) || 'Could not submit'; }
            });
        });
    }

    var reload = document.getElementById('cnm-drill-reload');
    if (reload) reload.addEventListener('click', function () { window.location.reload(); });

    // ---- Assisted feedback (separate from original attempt) ----
    var fbBtn = document.getElementById('cnm-drill-open-feedback');
    if (fbBtn) {
        var resultsEl = document.getElementById('cnm-drill-results');
        var fbUid = resultsEl.getAttribute('data-drill-uid');
        fbBtn.addEventListener('click', function () {
            fbBtn.disabled = true;
            call('GET', API + '/' + encodeURIComponent(fbUid) + '/review').then(function (res) {
                var box = document.getElementById('cnm-drill-feedback');
                if (!res.ok) { box.textContent = (res.data && res.data.message) || 'Feedback unavailable.'; box.classList.remove('cnm-drill-hidden'); fbBtn.disabled = false; return; }
                var f = res.data.feedback;
                var html = '<h3 class="cnm-drill-fb-title">Assisted feedback <span class="cnm-drill-badge cnm-drill-assisted">NOT COUNTED AS INDEPENDENT</span></h3>';
                f.items.forEach(function (it, idx) {
                    html += '<div class="cnm-drill-fb-item"><p class="cnm-drill-fb-q" data-no-i18n="1">' + esc(it.question_text) + '</p>';
                    html += '<p class="cnm-meta-text">Your answer: ' + esc(it.selected_choice_id || 'unanswered') + ' · Correct: <strong>' + esc(it.correct_choice_id) + '</strong></p>';
                    if (it.explanation) html += '<p class="cnm-drill-fb-exp" data-no-i18n="1">' + esc(it.explanation) + '</p>';
                    html += renderDnaTaggerHtml(it.question_id || it.id || 0, 'Q' + (idx + 1));
                    html += '</div>';
                });
                box.innerHTML = html;
                box.classList.remove('cnm-drill-hidden');
                if (typeof window.cnmRenderMath === 'function') {
                    window.cnmRenderMath(box);
                }
            });
        });
    }

    // ---- Mobile Micro-Blitz Preset Bar (Hub) ----
    var presetBar = document.getElementById('cnmDrillPresetBar');
    if (presetBar) {
        var presetBtns = Array.prototype.slice.call(presetBar.querySelectorAll('.cnm-drill-preset-btn[data-preset]'));
        var presetStatus = document.getElementById('cnmDrillPresetStatus');
        var presetEmpty = document.getElementById('cnmDrillPresetEmpty');
        var presetReset = document.getElementById('cnmDrillPresetReset');
        var cardsList = document.getElementById('cnmDrillCardsList');
        var drillCards = cardsList ? Array.prototype.slice.call(cardsList.querySelectorAll('.cnm-drill-card[data-lesson-id]')) : [];

        function applyDrillPreset(preset) {
            presetBtns.forEach(function (btn) {
                var active = btn.getAttribute('data-preset') === preset;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            var visible = 0;
            drillCards.forEach(function (card) {
                var secM = parseInt(card.getAttribute('data-sectional-mins') || '0', 10) || 0;
                var spdM = parseInt(card.getAttribute('data-speed-mins') || '0', 10) || 0;
                var secBtn = card.querySelector('.cnm-drill-start[data-type="sectional"]');
                var spdBtn = card.querySelector('.cnm-drill-start[data-type="speed"]');

                card.classList.remove('is-preset-highlight', 'is-preset-quick', 'is-preset-accuracy', 'is-preset-speed', 'cnm-drill-hidden');
                if (secBtn) secBtn.classList.remove('is-preset-recommended', 'is-preset-dim');
                if (spdBtn) spdBtn.classList.remove('is-preset-recommended', 'is-preset-dim');

                if (preset === 'quick') {
                    var fitsQuick = (spdM > 0 && spdM <= 15) || (secM > 0 && secM <= 15);
                    if (!fitsQuick) {
                        card.classList.add('cnm-drill-hidden');
                        return;
                    }
                    card.classList.add('is-preset-highlight', 'is-preset-quick');
                    if (spdM > 0 && spdM <= 15 && spdBtn) spdBtn.classList.add('is-preset-recommended');
                    if (secM > 0 && secM <= 15 && secBtn) secBtn.classList.add('is-preset-recommended');
                } else if (preset === 'accuracy') {
                    card.classList.add('is-preset-highlight', 'is-preset-accuracy');
                    if (secBtn) secBtn.classList.add('is-preset-recommended');
                    if (spdBtn) spdBtn.classList.add('is-preset-dim');
                } else if (preset === 'speed') {
                    card.classList.add('is-preset-highlight', 'is-preset-speed');
                    if (spdBtn) spdBtn.classList.add('is-preset-recommended');
                    if (secBtn) secBtn.classList.add('is-preset-dim');
                }
                visible++;
            });

            if (presetEmpty) {
                presetEmpty.classList.toggle('cnm-drill-hidden', visible > 0 || drillCards.length === 0);
            }
            if (presetStatus) {
                if (preset === 'quick') {
                    presetStatus.textContent = visible + ' quick drill' + (visible === 1 ? '' : 's') + ' (<=15m)';
                } else if (preset === 'accuracy') {
                    presetStatus.textContent = visible + ' set' + (visible === 1 ? '' : 's') + ' · Sectional Accuracy focus';
                } else if (preset === 'speed') {
                    presetStatus.textContent = visible + ' set' + (visible === 1 ? '' : 's') + ' · 45s/Q Speed Pressure focus';
                } else {
                    presetStatus.textContent = visible + ' drill set' + (visible === 1 ? '' : 's') + ' ready';
                }
            }
        }

        presetBar.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest ? e.target.closest('.cnm-drill-preset-btn[data-preset]') : null;
            if (!btn) return;
            applyDrillPreset(btn.getAttribute('data-preset') || 'all');
        });

        if (presetReset) {
            presetReset.addEventListener('click', function () {
                applyDrillPreset('all');
            });
        }
    }
})();
</script>
<?php endif; ?>
