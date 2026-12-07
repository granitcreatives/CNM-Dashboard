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
    <div id="cnmCbtKeysLegend" class="cnm-rise-cbt-keys-bar" style="display: none;" role="region" aria-label="Keyboard shortcuts">
        <span><kbd>1–4</kbd> Select Option</span>
        <span><kbd>C</kbd> or <kbd>X</kbd> Clear Response</span>
        <span><kbd>M</kbd> Mark for Review &amp; Next</span>
        <span><kbd>S</kbd> or <kbd>&rarr;</kbd> Save &amp; Next</span>
        <span><kbd>&larr;</kbd> Previous</span>
    </div>

    <!-- Disconnect / Conflict Alert Banner -->
    <div id="cnmCockpitAlert" class="cnm-rise-conflict-banner" role="alert" style="display: none;"></div>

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
            <div id="cnmTimeSinkAlert" class="cnm-rise-timesink-banner" style="display: none;" role="status" aria-live="polite">
                <div class="cnm-rise-timesink-msg">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="vertical-align: -2px; margin-right: 4px;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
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
            <div id="cnmRiseSkipRuleCue" class="cnm-rise-skip-rule-cue" style="display: none;" role="status" aria-live="polite" data-threshold="<?php echo (int)$skipRuleSeconds; ?>" data-exam-type="<?php echo esc_attr($examType); ?>">
                <div class="cnm-skip-rule-text">
                    <span class="cnm-skip-rule-clock" aria-hidden="true">⏱</span>
                    <span id="cnmSkipRuleMsg"><?php echo esc_html($skipRuleLabel); ?></span>
                </div>
                <div class="cnm-skip-rule-actions">
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-sm cnm-skip-rule-btn" id="cnmSkipRuleMarkNextBtn" style="min-height: 44px; padding: 6px 14px; font-weight: 700;">
                        Mark &amp; Next (M)
                    </button>
                    <button type="button" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm" id="cnmSkipRuleDismissBtn" style="min-height: 44px; padding: 6px 12px;" aria-label="Dismiss skip rule">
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
                    <span class="cnm-rise-pill-sample cnm-rise-pill-unanswered" style="background: #475569;"></span> Not Visited
                </div>
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample" style="background: #DC2626; border-radius: 4px;"></span> Not Answered
                </div>
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample cnm-rise-pill-answered"></span> Answered
                </div>
                <div class="cnm-rise-legend-item">
                    <span class="cnm-rise-pill-sample cnm-rise-pill-flagged" style="background: #7C3AED; border-radius: 999px;"></span> Marked for Review
                </div>
                <div class="cnm-rise-legend-item" style="grid-column: 1 / -1;">
                    <span class="cnm-rise-pill-sample" style="background: #7C3AED; border-radius: 999px; box-shadow: inset 0 0 0 2px #10B981;"></span> Answered &amp; Marked for Review (Evaluated per NTA rules)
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
                    <strong id="cnmCountAnswered" style="color: #10B981;"><?php echo (int)$rehearsal['answered_count']; ?></strong>
                </div>
                <div class="cnm-rise-stat-line">
                    <span>Marked for Review:</span>
                    <strong id="cnmCountFlagged" style="color: #F43F5E;"><?php echo count($flags); ?></strong>
                </div>
                <div class="cnm-rise-stat-line">
                    <span>Unvisited / Unanswered:</span>
                    <strong id="cnmCountUnanswered" style="color: #BBC7D8;"><?php echo $totalQ - (int)$rehearsal['answered_count']; ?></strong>
                </div>
            </div>
        </aside>

    </div>

    <!-- Final Submission Confirmation Modal -->
    <div id="cnmSubmitModal" class="cnm-rise-modal-backdrop" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="cnmModalTitle">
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
                    <strong id="cnmModalAnswered" style="color: #10B981;">0</strong>
                </div>
                <div class="cnm-rise-modal-row">
                    <span>Marked for Review:</span>
                    <strong id="cnmModalFlagged" style="color: #F43F5E;">0</strong>
                </div>
                <div class="cnm-rise-modal-row">
                    <span>Unvisited / Unanswered:</span>
                    <strong id="cnmModalUnanswered" style="color: #F2B84B;">0</strong>
                </div>
            </div>

            <!-- Unanswered Warning Notice -->
            <div id="cnmUnansweredWarning" class="cnm-rise-modal-warning" style="display: none;" role="alert">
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
<script>
(function() {
    'use strict';
    const root = document.getElementById('cnm-rise-cockpit-root');
    if (!root) return;

    const uid = root.dataset.uid;
    let version = parseInt(root.dataset.version || '1', 10);
    const studentId = parseInt(root.dataset.studentId || '0', 10);
    let remainingSeconds = parseInt(root.dataset.remainingSeconds || '0', 10);

    const questions = <?php echo wp_json_encode(array_map(fn($q) => [
        'id' => (int)$q['id'],
        'selected_choice_id' => $q['selected_choice_id'] ?? null,
        'is_flagged' => !empty($q['is_flagged']),
    ], $questions)); ?>;

    let currentIndex = 0;
    const totalCount = questions.length;

    // DOM Elements
    const clockEl = document.getElementById('cnmCockpitClock');
    const clockBox = document.getElementById('cnmCockpitClockBox');
    const saveDot = document.getElementById('cnmSaveDot');
    const saveText = document.getElementById('cnmSaveText');
    const alertBox = document.getElementById('cnmCockpitAlert');
    const prevBtn = document.getElementById('cnmPrevQBtn');
    const nextBtn = document.getElementById('cnmNextQBtn');
    const flagBtn = document.getElementById('cnmFlagCurrentBtn');
    const flagBtnLabel = document.getElementById('cnmFlagBtnLabel');
    const currentQIndexText = document.getElementById('cnmCurrentQIndexText');
    const countAnswered = document.getElementById('cnmCountAnswered');
    const countFlagged = document.getElementById('cnmCountFlagged');
    const countUnanswered = document.getElementById('cnmCountUnanswered');

    const submitModal = document.getElementById('cnmSubmitModal');
    const openSubmitBtn = document.getElementById('cnmOpenSubmitModalBtn');
    const cancelSubmitBtn = document.getElementById('cnmCancelSubmitModalBtn');
    const confirmSubmitBtn = document.getElementById('cnmConfirmSubmitBtn');
    const modalAnswered = document.getElementById('cnmModalAnswered');
    const modalFlagged = document.getElementById('cnmModalFlagged');
    const modalUnanswered = document.getElementById('cnmModalUnanswered');
    const unansweredWarning = document.getElementById('cnmUnansweredWarning');

    function getApiUrl(endpoint) {
        const base = (window.wpApiSettings && window.wpApiSettings.root) ?
            window.wpApiSettings.root + 'cnm-dashboard/v1/rise/' :
            '/wp-json/cnm-dashboard/v1/rise/';
        return base + endpoint;
    }

    function getHeaders(actionId) {
        const h = { 'Content-Type': 'application/json' };
        if (actionId) {
            h['X-Action-ID'] = actionId;
            h['Idempotency-Key'] = actionId;
        }
        if (version) {
            h['X-Expected-Revision'] = String(version);
        }
        if (window.wpApiSettings && window.wpApiSettings.nonce) {
            h['X-WP-Nonce'] = window.wpApiSettings.nonce;
        }
        return h;
    }

    function setSaveState(status, text) {
        if (!saveDot || !saveText) return;
        saveDot.className = 'cnm-rise-status-dot';
        if (status === 'saving') {
            saveDot.classList.add('saving');
            saveText.textContent = text || 'Saving...';
        } else if (status === 'error') {
            saveDot.classList.add('error');
            saveText.textContent = text || 'Sync Error';
        } else {
            saveDot.classList.add('synced');
            saveText.textContent = text || 'Server Synced';
        }
    }

    function updateStats() {
        let ans = 0;
        let flg = 0;
        questions.forEach(q => {
            if (q.selected_choice_id) ans++;
            if (q.is_flagged) flg++;
        });
        if (countAnswered) countAnswered.textContent = String(ans);
        if (countFlagged) countFlagged.textContent = String(flg);
        if (countUnanswered) countUnanswered.textContent = String(totalCount - ans);
    }

    const questionTimeMap = {};
    const dismissedTimeSink = {};
    const timeSinkAlert = document.getElementById('cnmTimeSinkAlert');

    let activeQElapsedSeconds = 0;
    const dismissedSkipCue = {};
    const skipRuleCue = document.getElementById('cnmRiseSkipRuleCue');
    const skipRuleThreshold = skipRuleCue ? parseInt(skipRuleCue.getAttribute('data-threshold') || '90', 10) : 90;

    function refreshSkipRuleCue() {
        if (!skipRuleCue) return;
        const curQ = questions[currentIndex];
        if (!curQ) {
            skipRuleCue.style.display = 'none';
            return;
        }
        if (activeQElapsedSeconds >= skipRuleThreshold && !dismissedSkipCue[curQ.id]) {
            skipRuleCue.style.display = 'flex';
        } else {
            skipRuleCue.style.display = 'none';
        }
    }

    function refreshTimeSinkBanner() {
        if (!timeSinkAlert) return;
        const curQ = questions[currentIndex];
        if (!curQ) {
            timeSinkAlert.style.display = 'none';
            return;
        }
        const elapsedOnQ = questionTimeMap[curQ.id] || 0;
        if (elapsedOnQ > 180 && !dismissedTimeSink[curQ.id]) {
            timeSinkAlert.style.display = 'flex';
        } else {
            timeSinkAlert.style.display = 'none';
        }
    }

    function showQuestion(index) {
        if (index < 0 || index >= totalCount) return;
        currentIndex = index;

        // Hide all cards, show active
        document.querySelectorAll('.cnm-rise-q-card').forEach((card, idx) => {
            card.style.display = (idx === currentIndex) ? 'block' : 'none';
        });

        // Update active palette pill
        document.querySelectorAll('.cnm-rise-q-pill').forEach((pill, idx) => {
            if (idx === currentIndex) {
                pill.classList.add('active');
            } else {
                pill.classList.remove('active');
            }
        });

        const curQ = questions[currentIndex];
        if (currentQIndexText) {
            currentQIndexText.textContent = 'Question ' + (currentIndex + 1) + ' of ' + totalCount;
        }

        // Update Flag button state
        if (flagBtn && flagBtnLabel) {
            if (curQ.is_flagged) {
                flagBtn.classList.add('active');
                flagBtn.setAttribute('aria-pressed', 'true');
                flagBtnLabel.textContent = 'Flagged';
            } else {
                flagBtn.classList.remove('active');
                flagBtn.setAttribute('aria-pressed', 'false');
                flagBtnLabel.textContent = 'Flag for Review';
            }
        }

        // Nav buttons
        if (prevBtn) prevBtn.disabled = (currentIndex === 0);
        if (nextBtn) nextBtn.disabled = (currentIndex === totalCount - 1);
        activeQElapsedSeconds = 0;
        refreshSkipRuleCue();
        refreshTimeSinkBanner();
    }

    // Palette jump
    document.querySelectorAll('.cnm-rise-q-pill').forEach(pill => {
        pill.addEventListener('click', function() {
            const idx = parseInt(this.dataset.index, 10);
            showQuestion(idx);
        });
    });

    if (prevBtn) {
        prevBtn.addEventListener('click', () => showQuestion(currentIndex - 1));
    }
    if (nextBtn) {
        nextBtn.addEventListener('click', () => showQuestion(currentIndex + 1));
    }

    // Choice selection
    document.querySelectorAll('.cnm-rise-choice-radio').forEach(radio => {
        radio.addEventListener('change', async function() {
            const card = this.closest('.cnm-rise-q-card');
            const qid = parseInt(card.dataset.qid, 10);
            const choiceId = this.value;

            // Highlight choice option
            card.querySelectorAll('.cnm-rise-choice-option').forEach(opt => opt.classList.remove('selected'));
            this.closest('.cnm-rise-choice-option').classList.add('selected');

            // Update local state
            const targetQ = questions.find(q => q.id === qid);
            if (targetQ) targetQ.selected_choice_id = choiceId;

            const pill = document.getElementById('cnmQPill_' + qid);
            if (pill) pill.classList.add('answered');
            updateStats();

            // Save to server
            await persistAnswer(qid, choiceId);
        });
    });

    // Clear response
    document.querySelectorAll('.cnm-rise-clear-btn').forEach(btn => {
        btn.addEventListener('click', async function() {
            const qid = parseInt(this.dataset.qid, 10);
            const card = document.getElementById('cnmQCard_' + qid);
            if (!card) return;

            card.querySelectorAll('.cnm-rise-choice-radio').forEach(r => r.checked = false);
            card.querySelectorAll('.cnm-rise-choice-option').forEach(opt => opt.classList.remove('selected'));

            const targetQ = questions.find(q => q.id === qid);
            if (targetQ) targetQ.selected_choice_id = null;

            const pill = document.getElementById('cnmQPill_' + qid);
            if (pill) pill.classList.remove('answered');
            updateStats();

            await persistAnswer(qid, '');
        });
    });

    async function persistAnswer(questionId, choiceId) {
        setSaveState('saving');
        const actionId = 'act_ans_' + uid + '_' + questionId + '_' + Date.now();
        try {
            const res = await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/answer'), {
                method: 'POST',
                headers: getHeaders(actionId),
                body: JSON.stringify({
                    question_id: questionId,
                    choice_id: choiceId,
                    action_id: actionId,
                    expected_revision: version
                })
            });

            const data = await res.json();
            if (!res.ok) {
                if (res.status === 409) {
                    showConflict('Sync conflict detected: another tab may have updated the exam. Reloading state...');
                    setTimeout(() => window.location.reload(), 1500);
                    return;
                }
                throw new Error(data.message || 'Failed to save answer');
            }

            if (data.data && data.data.rehearsal && data.data.rehearsal.version) {
                version = data.data.rehearsal.version;
            }
            setSaveState('synced');
            hideConflict();
        } catch (err) {
            setSaveState('error', 'Sync Failed');
            showConflict('Network connection error: answer saved locally. Reconnecting...');
        }
    }

    // Flag toggle
    if (flagBtn) {
        flagBtn.addEventListener('click', async function() {
            const curQ = questions[currentIndex];
            const nextFlag = !curQ.is_flagged;
            curQ.is_flagged = nextFlag;

            const pill = document.getElementById('cnmQPill_' + curQ.id);
            if (pill) {
                if (nextFlag) {
                    pill.classList.add('flagged');
                } else {
                    pill.classList.remove('flagged');
                }
            }

            showQuestion(currentIndex);
            updateStats();

            // Persist flag to server
            const actionId = 'act_flg_' + uid + '_' + curQ.id + '_' + Date.now();
            try {
                const res = await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/flag'), {
                    method: 'POST',
                    headers: getHeaders(actionId),
                    body: JSON.stringify({
                        question_id: curQ.id,
                        flagged: nextFlag,
                        action_id: actionId,
                        expected_revision: version
                    })
                });
                const data = await res.json();
                if (res.ok && data.data && data.data.rehearsal && data.data.rehearsal.version) {
                    version = data.data.rehearsal.version;
                }
            } catch (e) {
                // Non-blocking
            }
        });
    }

    function showConflict(msg) {
        if (!alertBox) return;
        alertBox.textContent = msg;
        alertBox.style.display = 'block';
    }

    function hideConflict() {
        if (!alertBox) return;
        alertBox.style.display = 'none';
    }

    // Submission Modal Trigger
    if (openSubmitBtn && submitModal) {
        openSubmitBtn.addEventListener('click', function() {
            let ans = 0;
            let flg = 0;
            questions.forEach(q => {
                if (q.selected_choice_id) ans++;
                if (q.is_flagged) flg++;
            });
            const unans = totalCount - ans;

            if (modalAnswered) modalAnswered.textContent = String(ans);
            if (modalFlagged) modalFlagged.textContent = String(flg);
            if (modalUnanswered) modalUnanswered.textContent = String(unans);

            if (unansweredWarning) {
                unansweredWarning.style.display = (unans > 0) ? 'block' : 'none';
            }

            submitModal.style.display = 'flex';
        });
    }

    if (cancelSubmitBtn && submitModal) {
        cancelSubmitBtn.addEventListener('click', function() {
            submitModal.style.display = 'none';
        });
    }

    // Confirm Submission
    if (confirmSubmitBtn) {
        confirmSubmitBtn.addEventListener('click', async function() {
            confirmSubmitBtn.disabled = true;
            confirmSubmitBtn.textContent = 'Submitting & Grading...';

            const actionId = 'act_sub_' + uid + '_' + Date.now();
            try {
                const res = await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/submit'), {
                    method: 'POST',
                    headers: getHeaders(actionId),
                    body: JSON.stringify({
                        action_id: actionId,
                        expected_revision: version
                    })
                });

                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Submission failed.');
                }

                window.location.href = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid) + '/results';
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Submission error: ' + (err.message || 'Unknown error'), 'error');
                confirmSubmitBtn.disabled = false;
                confirmSubmitBtn.textContent = 'Confirm & Submit Exam';
            }
        });
    }

    // Countdown Clock Authority
    const timerInterval = setInterval(async () => {
        if (remainingSeconds > 0) {
            remainingSeconds--;
            const m = Math.floor(remainingSeconds / 60);
            const s = remainingSeconds % 60;
            if (clockEl) {
                clockEl.textContent = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            }

            // Visual urgency classes
            if (clockBox) {
                if (remainingSeconds <= 60) {
                    clockBox.classList.add('urgent');
                    clockBox.classList.remove('warning');
                } else if (remainingSeconds <= 300) {
                    clockBox.classList.add('warning');
                    clockBox.classList.remove('urgent');
                }
            }

            // Per-question time-sink tracking (> 180s nudge)
            const curQ = questions[currentIndex];
            if (curQ) {
                questionTimeMap[curQ.id] = (questionTimeMap[curQ.id] || 0) + 1;
                if (questionTimeMap[curQ.id] === 181) {
                    refreshTimeSinkBanner();
                }

                activeQElapsedSeconds++;
                if (activeQElapsedSeconds === skipRuleThreshold) {
                    refreshSkipRuleCue();
                }
            }
        } else {
            clearInterval(timerInterval);
            if (clockEl) clockEl.textContent = '00:00';
            // Auto-submit immediately when time runs out (non-blocking notification)
            if (cockpitAlert) {
                cockpitAlert.textContent = 'Rehearsal time has expired. Submitting examination now...';
                cockpitAlert.style.display = 'block';
            }
            try {
                const actionId = 'act_exp_' + uid + '_' + Date.now();
                await fetch(getApiUrl('rehearsal/' + encodeURIComponent(uid) + '/submit'), {
                    method: 'POST',
                    headers: getHeaders(actionId),
                    body: JSON.stringify({ action_id: actionId })
                });
            } catch (e) {}
            window.location.href = '/dashboard/rise/rehearsal/' + encodeURIComponent(uid) + '/results';
        }
    }, 1000);

    // Collapsible CBT Keyboard Legend
    const toggleKeysBtn = document.getElementById('cnmToggleCbtKeysBtn');
    const keysLegend = document.getElementById('cnmCbtKeysLegend');
    if (toggleKeysBtn && keysLegend) {
        toggleKeysBtn.addEventListener('click', function() {
            const isOpen = keysLegend.style.display !== 'none';
            keysLegend.style.display = isOpen ? 'none' : 'flex';
            toggleKeysBtn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        });
    }

    // Fullscreen Distraction-Free Exam Hall Mode Toggle
    const fullscreenBtn = document.getElementById('cnmFullscreenExamBtn');
    if (fullscreenBtn) {
        function syncFullscreenState() {
            const isFs = !!document.fullscreenElement;
            fullscreenBtn.setAttribute('aria-pressed', isFs ? 'true' : 'false');
            fullscreenBtn.textContent = isFs ? '⛶ Exit Fullscreen' : '⛶ Fullscreen Hall Mode';
            root.classList.toggle('is-fullscreen-hall', isFs);
        }
        fullscreenBtn.addEventListener('click', async function() {
            try {
                if (!document.fullscreenElement) {
                    const targetEl = document.documentElement;
                    if (targetEl.requestFullscreen) {
                        await targetEl.requestFullscreen();
                    } else {
                        root.classList.toggle('is-fullscreen-hall');
                    }
                } else if (document.exitFullscreen) {
                    await document.exitFullscreen();
                }
            } catch (err) {
                root.classList.toggle('is-fullscreen-hall');
            }
            syncFullscreenState();
        });
        document.addEventListener('fullscreenchange', syncFullscreenState);
    }

    // Per-Question Time-Sink Nudge Actions
    const timeSinkMarkNextBtn = document.getElementById('cnmTimeSinkMarkNextBtn');
    const timeSinkDismissBtn = document.getElementById('cnmTimeSinkDismissBtn');
    async function markForReviewAndNext() {
        const curQ = questions[currentIndex];
        if (!curQ) return;
        if (!curQ.is_flagged && flagBtn) {
            flagBtn.click();
        }
        if (currentIndex < totalCount - 1) {
            showQuestion(currentIndex + 1);
        }
    }
    if (timeSinkMarkNextBtn) {
        timeSinkMarkNextBtn.addEventListener('click', markForReviewAndNext);
    }
    if (timeSinkDismissBtn) {
        timeSinkDismissBtn.addEventListener('click', function() {
            const curQ = questions[currentIndex];
            if (curQ) dismissedTimeSink[curQ.id] = true;
            refreshTimeSinkBanner();
        });
    }

    // 90s / 48s Skip-Rule Visual Cue Actions
    const skipRuleMarkNextBtn = document.getElementById('cnmSkipRuleMarkNextBtn');
    const skipRuleDismissBtn = document.getElementById('cnmSkipRuleDismissBtn');
    if (skipRuleMarkNextBtn) {
        skipRuleMarkNextBtn.addEventListener('click', function() {
            if (skipRuleCue) skipRuleCue.style.display = 'none';
            markForReviewAndNext();
        });
    }
    if (skipRuleDismissBtn) {
        skipRuleDismissBtn.addEventListener('click', function() {
            const curQ = questions[currentIndex];
            if (curQ) dismissedSkipCue[curQ.id] = true;
            if (skipRuleCue) skipRuleCue.style.display = 'none';
        });
    }

    // NTA/JEE Pro Keyboard Shortcuts (strictly disabled inside text inputs/textareas/selects)
    document.addEventListener('keydown', function(e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const activeEl = document.activeElement;
        if (activeEl) {
            const tag = activeEl.tagName;
            if (tag === 'TEXTAREA' || tag === 'SELECT' || activeEl.isContentEditable) return;
            if (tag === 'INPUT' && (activeEl.type || '').toLowerCase() !== 'radio') return;
        }
        if (submitModal && submitModal.style.display === 'flex') return;

        const key = e.key;
        const upper = key.toUpperCase();
        const curQ = questions[currentIndex];
        if (!curQ) return;

        // Decouple Option selection from 'C': 1-4 for options A-D.
        // 'C' is reserved strictly for Clear Response to prevent negative marking penalties.
        const choiceIdxMap = { '1': 0, '2': 1, '3': 2, '4': 3 };
        if (Object.prototype.hasOwnProperty.call(choiceIdxMap, upper)) {
            const card = document.getElementById('cnmQCard_' + curQ.id);
            if (card) {
                const radios = card.querySelectorAll('.cnm-rise-choice-radio');
                const targetRadio = radios[choiceIdxMap[upper]];
                if (targetRadio) {
                    e.preventDefault();
                    targetRadio.checked = true;
                    targetRadio.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
            return;
        }

        if (upper === 'M') {
            e.preventDefault();
            markForReviewAndNext();
        } else if (upper === 'C' || upper === 'X' || key === 'Backspace' || key === 'Delete') {
            e.preventDefault();
            const card = document.getElementById('cnmQCard_' + curQ.id);
            const clrBtn = card ? card.querySelector('.cnm-rise-clear-btn') : null;
            if (clrBtn) clrBtn.click();
        } else if (upper === 'S' || key === 'ArrowRight') {
            if (currentIndex < totalCount - 1) {
                e.preventDefault();
                showQuestion(currentIndex + 1);
            }
        } else if (key === 'ArrowLeft') {
            if (currentIndex > 0) {
                e.preventDefault();
                showQuestion(currentIndex - 1);
            }
        }
    });

    // Initial render
    showQuestion(0);
    updateStats();
})();
</script>
