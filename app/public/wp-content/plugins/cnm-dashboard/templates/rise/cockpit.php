<?php
/**
 * RISE Timed Examination Cockpit Template
 *
 * @var array $rehearsal
 * @var int $studentId
 * @var bool $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$uid         = (string)$rehearsal['attempt_uid'];
$title       = (string)$rehearsal['title'];
$examType    = (string)$rehearsal['exam_type'];
$questions   = (array)($rehearsal['questions'] ?? []);
$flags       = (array)($rehearsal['flags'] ?? []);
$durationSec = (int)$rehearsal['duration_seconds'];
$remainingSec= (int)$rehearsal['remaining_seconds'];
$version     = (int)$rehearsal['version'];
$rules       = (array)($rehearsal['marking_rules'] ?? []);
$totalQ      = count($questions);
?>

<div class="cnm-rise-container cnm-rise-cockpit-container" id="cnm-rise-cockpit-root"
     data-uid="<?php echo esc_attr($uid); ?>"
     data-version="<?php echo esc_attr((string)$version); ?>"
     data-student-id="<?php echo esc_attr((string)$studentId); ?>"
     data-remaining-seconds="<?php echo esc_attr((string)$remainingSec); ?>"
     data-duration-seconds="<?php echo esc_attr((string)$durationSec); ?>">

    <!-- Cockpit Header: Identity, Authority Timer & Submission Trigger -->
    <header class="cnm-rise-cockpit-header">
        <div class="cnm-rise-cockpit-title-group">
            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-back-link" title="Exit to RISE Home">
                &larr; Exit
            </a>
            <div>
                <span class="cnm-rise-exam-pill"><?php echo esc_html($examType); ?></span>
                <h1 class="cnm-rise-cockpit-h1"><?php echo esc_html($title); ?></h1>
            </div>
        </div>

        <div class="cnm-rise-cockpit-controls">
            <!-- Server Authoritative Countdown Clock -->
            <div class="cnm-rise-clock-box" id="cnmCockpitClockBox" aria-live="polite">
                <span class="cnm-rise-clock-label">TIME REMAINING</span>
                <span class="cnm-rise-clock-digits" id="cnmCockpitClock" data-no-i18n="1">
                    <?php
                    $m = (int)floor($remainingSec / 60);
                    $s = (int)($remainingSec % 60);
                    echo sprintf('%02d:%02d', $m, $s);
                    ?>
                </span>
            </div>

            <!-- Sync / Save Indicator -->
            <div class="cnm-rise-save-status" id="cnmSaveStatus" role="status">
                <span class="cnm-rise-status-dot" id="cnmSaveDot"></span>
                <span id="cnmSaveText">Server Synced</span>
            </div>

            <!-- Collapsible CBT Keyboard Shortcuts Pill -->
            <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" id="cnmToggleCbtKeysBtn" aria-expanded="false" aria-controls="cnmCbtKeysLegend">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M6 8h.01M10 8h.01M14 8h.01M18 8h.01M8 12h.01M12 12h.01M16 12h.01M7 16h10"/></svg>
                <span>CBT Keys</span>
            </button>

            <!-- Fullscreen Exam Lock Toggle -->
            <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" id="cnmFullscreenExamBtn" aria-pressed="false">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/></svg>
                <span>Fullscreen Hall Mode</span>
            </button>

            <!-- Finish / Submit CTA Button -->
            <button type="button" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmOpenSubmitModalBtn">
                Submit Exam &rarr;
            </button>
        </div>
    </header>

    <!-- Collapsible Keyboard Exam-Hall Shortcuts Legend -->
    <div id="cnmCbtKeysLegend" class="cnm-rise-cbt-keys-bar cnm-u-hidden" role="region" aria-label="Keyboard shortcuts">
        <span><kbd>1–4</kbd> Select Option</span>
        <span><kbd>C</kbd> or <kbd>X</kbd> Clear Response</span>
        <span><kbd>M</kbd> Mark for Review &amp; Next</span>
        <span><kbd>S</kbd> or <kbd>&rarr;</kbd> Save &amp; Next</span>
        <span><kbd>&larr;</kbd> Previous</span>
    </div>

    <!-- Disconnect / Conflict Alert Banner -->
    <div id="cnmCockpitAlert" class="cnm-rise-conflict-banner cnm-u-hidden" role="alert"></div>

    <!-- Main Examination Grid: Question Stage (Left) + Navigation Palette (Right) -->
    <div class="cnm-rise-cockpit-layout">
        
        <!-- Left: Active Question Stage -->
        <main class="cnm-rise-stage-card" id="cnmQuestionStage">
            <div class="cnm-rise-stage-header">
                <div class="cnm-rise-q-index" id="cnmCurrentQIndexText">
                    Question 1 of <?php echo (int)$totalQ; ?>
                </div>
                <div class="cnm-rise-stage-badges">
                    <span class="cnm-rise-marks-pill">+<?php echo (int)($rules['correct'] ?? 4); ?> / <?php echo (int)($rules['incorrect'] ?? -1); ?></span>
                    <button type="button" class="cnm-rise-flag-btn" id="cnmFlagCurrentBtn" aria-pressed="false">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path>
                            <line x1="4" y1="22" x2="4" y2="15"></line>
                        </svg>
                        <span id="cnmFlagBtnLabel">Flag for Review</span>
                    </button>
                </div>
            </div>

            <!-- Subtle Per-Question Time-Sink Tactical Nudge (>180s) -->
            <div id="cnmTimeSinkAlert" class="cnm-rise-timesink-banner cnm-u-hidden" role="status" aria-live="polite">
                <div class="cnm-rise-timesink-msg">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" class="cnm-align-middle cnm-mr-1"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    <span>3m+ on this Q &mdash; Mark for Review &amp; Keep Moving?</span>
                </div>
                <div class="cnm-rise-timesink-actions">
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-sm" id="cnmTimeSinkMarkNextBtn">Mark &amp; Next (M)</button>
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" id="cnmTimeSinkDismissBtn" aria-label="Dismiss time nudge">Dismiss</button>
                </div>
            </div>

            <!-- 90-Second / 48-Second Skip-Rule Visual Cue -->
            <?php
            $isNeetExam = (strtoupper($examType) === 'NEET');
            $skipRuleSeconds = $isNeetExam ? 48 : 90;
            $skipRuleLabel = "⏱ " . $skipRuleSeconds . "s Skip Rule · Mark for Round 2 & lock easy marks first";
            ?>
            <div id="cnmRiseSkipRuleCue" class="cnm-rise-skip-rule-cue cnm-u-hidden" role="status" aria-live="polite" data-threshold="<?php echo (int)$skipRuleSeconds; ?>" data-exam-type="<?php echo esc_attr($examType); ?>">
                <div class="cnm-skip-rule-text">
                    <span class="cnm-skip-rule-clock" aria-hidden="true">⏱</span>
                    <span id="cnmSkipRuleMsg"><?php echo esc_html($skipRuleLabel); ?></span>
                </div>
                <div class="cnm-skip-rule-actions">
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-sm cnm-skip-rule-btn cnm-u-minh-44 cnm-pad-btn-sm cnm-u-font-bold" id="cnmSkipRuleMarkNextBtn">
                        Mark &amp; Next (M)
                    </button>
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm cnm-u-minh-44 cnm-pad-btn-sm" id="cnmSkipRuleDismissBtn" aria-label="Dismiss skip rule">
                        Dismiss
                    </button>
                </div>
            </div>

            <!-- Question Bodies Container -->
            <div class="cnm-rise-questions-wrapper">
                <?php foreach ($questions as $qIdx => $q): ?>
                    <section class="cnm-rise-q-card <?php echo $qIdx === 0 ? 'active' : ''; ?>"
                             id="cnmQCard_<?php echo (int)$q['id']; ?>"
                             data-qid="<?php echo (int)$q['id']; ?>"
                             data-index="<?php echo (int)$qIdx + 1; ?>"
                             style="<?php echo $qIdx === 0 ? '' : 'display: none;'; ?>"
                             aria-labelledby="cnmQTitle_<?php echo (int)$q['id']; ?>">
                        
                        <div class="cnm-rise-q-text" id="cnmQTitle_<?php echo (int)$q['id']; ?>" data-no-i18n="1">
                            <?php echo esc_html($q['question_text']); ?>
                        </div>

                        <!-- Choices List (No answer keys exposed!) -->
                        <div class="cnm-rise-choices-list" role="radiogroup" aria-label="Multiple choice options">
                            <?php foreach ($q['choices'] as $c): ?>
                                <?php $isSelected = ($q['selected_choice_id'] === $c['id']); ?>
                                <label class="cnm-rise-choice-option <?php echo $isSelected ? 'selected' : ''; ?>" for="choice_<?php echo (int)$q['id']; ?>_<?php echo esc_attr($c['id']); ?>">
                                    <input type="radio"
                                           class="cnm-rise-choice-radio"
                                           name="q_<?php echo (int)$q['id']; ?>_choice"
                                           id="choice_<?php echo (int)$q['id']; ?>_<?php echo esc_attr($c['id']); ?>"
                                           value="<?php echo esc_attr($c['id']); ?>"
                                           <?php checked($isSelected, true); ?>>
                                    <span class="cnm-rise-choice-bullet"><?php echo esc_html(strtoupper($c['id'])); ?></span>
                                    <span class="cnm-rise-choice-content" data-no-i18n="1"><?php echo esc_html($c['text']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <div class="cnm-rise-choice-footer">
                            <button type="button" class="cnm-rise-btn-link cnm-rise-clear-btn" data-qid="<?php echo (int)$q['id']; ?>">
                                Clear Response
                            </button>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>

            <!-- Footer Navigation Controls -->
            <footer class="cnm-rise-stage-nav">
                <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary" id="cnmPrevQBtn" disabled>
                    &larr; Previous
                </button>
                <div class="cnm-rise-stage-nav-center">
                    <span id="cnmStageProgressSummary"></span>
                </div>
                <button type="button" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmNextQBtn">
                    Save &amp; Next &rarr;
                </button>
            </footer>
        </main>

        <!-- Right: Question Palette & Overview Drawer -->
        <aside class="cnm-rise-palette-card" aria-label="Question Navigation Palette">
            <h2 class="cnm-rise-palette-title">Question Palette</h2>
            
            <div class="cnm-rise-palette-legend" aria-label="NTA 5-State Question Palette Legend">
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample cnm-rise-pill-unanswered cnm-bg-card"></span> Not Visited
                </div>
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample cnm-bg-danger-cta cnm-radius-xs"></span> Not Answered
                </div>
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample cnm-rise-pill-answered"></span> Answered
                </div>
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample cnm-rise-pill-flagged cnm-bg-card cnm-radius-pill"></span> Marked for Review
                </div>
                <div class="cnm-rise-legend-item cnm-col-span-full">
                    <span class="cnm-rise-pill-sample cnm-bg-card cnm-radius-pill cnm-shadow-sm"></span> Answered &amp; Marked for Review (Evaluated per NTA rules)
                </div>
            </div>

            <!-- Question Grid Buttons -->
            <div class="cnm-rise-palette-grid" role="navigation" aria-label="Questions list">
                <?php foreach ($questions as $qIdx => $q): ?>
                    <?php
                    $isAns = !empty($q['selected_choice_id']);
                    $isFlg = in_array((int)$q['id'], $flags, true);
                    $cls = 'cnm-rise-q-pill';
                    if ($qIdx === 0) $cls .= ' active';
                    if ($isFlg) $cls .= ' flagged';
                    if ($isAns) $cls .= ' answered';
                    ?>
                    <button type="button"
                            class="<?php echo esc_attr($cls); ?>"
                            id="cnmQPill_<?php echo (int)$q['id']; ?>"
                            data-qid="<?php echo (int)$q['id']; ?>"
                            data-index="<?php echo (int)$qIdx; ?>"
                            aria-label="Question <?php echo (int)($qIdx + 1); ?>">
                        <?php echo (int)($qIdx + 1); ?>
                        <?php if ($isFlg): ?>
                            <span class="cnm-rise-flag-indicator" aria-hidden="true">&#9873;</span>
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="cnm-rise-palette-stats">
                <div class="cnm-rise-stat-line">
                    <span>Answered:</span>
                    <strong id="cnmCountAnswered" class="cnm-u-color-emerald"><?php echo (int)$rehearsal['answered_count']; ?></strong>
                </div>
                <div class="cnm-rise-stat-line">
                    <span>Marked for Review:</span>
                    <strong id="cnmCountFlagged" class="cnm-text-rose"><?php echo count($flags); ?></strong>
                </div>
                <div class="cnm-rise-stat-line">
                    <span>Unvisited / Unanswered:</span>
                    <strong id="cnmCountUnanswered" class="cnm-text-secondary"><?php echo $totalQ - (int)$rehearsal['answered_count']; ?></strong>
                </div>
            </div>
        </aside>

    </div>

    <!-- Final Submission Confirmation Modal -->
    <div id="cnmSubmitModal" class="cnm-rise-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnmModalTitle">
        <div class="cnm-rise-modal-dialog">
            <h2 id="cnmModalTitle" class="cnm-rise-modal-h2">Confirm Examination Submission</h2>
            
            <p class="cnm-rise-modal-p">
                Review your response tally before sealing the exam. Once submitted, your answers are permanently graded by the server.
            </p>

            <div class="cnm-rise-modal-breakdown">
                <div class="cnm-rise-modal-row">
                    <span>Total Questions:</span>
                    <strong><?php echo (int)$totalQ; ?></strong>
                </div>
                <div class="cnm-rise-modal-row">
                    <span>Answered:</span>
                    <strong id="cnmModalAnswered" class="cnm-u-color-emerald">0</strong>
                </div>
                <div class="cnm-rise-modal-row">
                    <span>Marked for Review:</span>
                    <strong id="cnmModalFlagged" class="cnm-text-rose">0</strong>
                </div>
                <div class="cnm-rise-modal-row">
                    <span>Unvisited / Unanswered:</span>
                    <strong id="cnmModalUnanswered" class="cnm-u-text-gold">0</strong>
                </div>
            </div>

            <!-- Unanswered Warning Notice -->
            <div id="cnmUnansweredWarning" class="cnm-rise-modal-warning cnm-u-hidden" role="alert">
                <strong>Attention:</strong> You have unattempted questions. Under standard exam rules, unattempted questions receive 0 marks.
            </div>

            <div class="cnm-rise-modal-actions">
                <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary" id="cnmCancelSubmitModalBtn">
                    Return to Questions
                </button>
                <button type="button" class="cnm-rise-btn cnm-rise-btn-primary" id="cnmConfirmSubmitBtn">
                    Confirm &amp; Submit Exam
                </button>
            </div>
        </div>
    </div>

</div>

<!-- Client Examination Cockpit Controller -->
<?php
$riseCockpitBoot = [
    'questions' => array_map(static fn($q) => [
        'id'                 => (int) $q['id'],
        'selected_choice_id' => $q['selected_choice_id'] ?? null,
        'is_flagged'         => !empty($q['is_flagged']),
    ], $questions ?? []),
];
?>
<script id="cnmRiseCockpitBoot" type="application/json"><?php echo wp_json_encode($riseCockpitBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rise-widgets.js', 'cnm-rise-widgets');
}
?>
