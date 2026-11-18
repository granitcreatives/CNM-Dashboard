<?php
/**
 * RISE Rehearsal Autopsy & Synthesis Template (Slice 9)
 * Connects completed RISE rehearsals to REFOCUS Mock Autopsy patterns.
 *
 * @var array $analyticsPayload
 * @var int $studentId
 * @var bool $is_parent_view
 */

if (!defined('ABSPATH')) {
    exit;
}

$analytics = $analyticsPayload['analytics'] ?? [];
$isParent  = !empty($is_parent_view);

$totalCompleted = (int)($analytics['total_completed_rehearsals'] ?? 0);
$totalIncorrect = (int)($analytics['total_incorrect'] ?? 0);
$totalUnattempted = (int)($analytics['total_unattempted'] ?? 0);
$totalAttempted = (int)($analytics['total_questions_attempted'] ?? 0);
$recentDebriefs = $analytics['recent_debriefs'] ?? [];

// Hydrate Marks Lost by Root Cause from wp_cnm_mock_autopsy_items (read-only)
$causeBuckets = [
    'concept' => ['label' => 'Conceptual Gap', 'color' => '#FF6B6B', 'items' => 0, 'marks' => 0.0, 'cta_label' => 'Queue Concept Revisit', 'cta_url' => site_url('/dashboard/courses/revisit')],
    'calc'    => ['label' => 'Calculation Slip', 'color' => '#F2B84B', 'items' => 0, 'marks' => 0.0, 'cta_label' => 'Schedule Speed Drill', 'cta_url' => site_url('/dashboard/reinforce/drills')],
    'misread' => ['label' => 'Misread / Trick Item', 'color' => '#4ECDC4', 'items' => 0, 'marks' => 0.0, 'cta_label' => 'Add Guardrail in Planner', 'cta_url' => site_url('/dashboard/refocus/weekly-planner')],
    'time'    => ['label' => 'Time Pressure Guess', 'color' => '#9D8DF1', 'items' => 0, 'marks' => 0.0, 'cta_label' => 'Spaced Timed Review', 'cta_url' => site_url('/dashboard/refocus/daily-missions')],
];
$autopsyItemTotal = 0;
global $wpdb;
if (isset($wpdb) && $wpdb instanceof \wpdb) {
    $autItemsTbl = $wpdb->prefix . 'cnm_mock_autopsy_items';
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $autItemsTbl)) === $autItemsTbl) {
        $causeRows = $wpdb->get_results($wpdb->prepare(
            "SELECT primary_cause, COUNT(*) AS cnt, COALESCE(SUM(marks_difference), 0) AS loss FROM {$autItemsTbl} WHERE student_id = %d GROUP BY primary_cause",
            (int)$studentId
        ), ARRAY_A) ?: [];
        foreach ($causeRows as $cr) {
            $cause = strtolower((string)($cr['primary_cause'] ?? ''));
            $cnt = (int)($cr['cnt'] ?? 0);
            $loss = (float)($cr['loss'] ?? 0);
            $autopsyItemTotal += $cnt;
            if (strpos($cause, 'calc') !== false || strpos($cause, 'slip') !== false || strpos($cause, 'silly') !== false) {
                $causeBuckets['calc']['items'] += $cnt;
                $causeBuckets['calc']['marks'] += $loss;
            } elseif (strpos($cause, 'misread') !== false || strpos($cause, 'trick') !== false || strpos($cause, 'unit') !== false) {
                $causeBuckets['misread']['items'] += $cnt;
                $causeBuckets['misread']['marks'] += $loss;
            } elseif (strpos($cause, 'time') !== false || strpos($cause, 'rush') !== false || strpos($cause, 'panic') !== false) {
                $causeBuckets['time']['items'] += $cnt;
                $causeBuckets['time']['marks'] += $loss;
            } else {
                $causeBuckets['concept']['items'] += $cnt;
                $causeBuckets['concept']['marks'] += $loss;
            }
        }
    }
}
?>

<div class="cnm-rise-container" id="cnm-rise-autopsy-root" data-student-id="<?php echo esc_attr((string)$studentId); ?>">

    <!-- Programme Navigation Strip -->
    <nav class="cnm-rise-nav-strip" aria-label="RISE Programme Navigation">
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-nav-tab">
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
        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-nav-tab active" aria-current="page">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Rehearsal Autopsy</span>
        </a>
    </nav>

    <!-- Header / Grounded Orientation -->
    <div class="cnm-rise-hero" style="margin-top: 20px;">
        <div class="cnm-rise-badge">RISE · Error Taxonomy &amp; Recovery</div>
        <h1 class="cnm-rise-title">Rehearsal Autopsy &amp; Synthesis</h1>
        <p class="cnm-rise-lead">
            Deconstruct incorrect choices and unattempted time-traps. Classify errors under REFOCUS autopsy
            frameworks to build permanent immunity.
        </p>

        <div class="cnm-rise-notice-strip" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span><strong>REFOCUS Synthesis:</strong> Error autopsies translate timed rehearsal losses into concrete revision loops in RECONNECT (concept mastery) and REFOCUS (deliberate practice).</span>
        </div>

        <div style="margin-top: 16px; padding: 14px 18px; background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.28); border-radius: 10px; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;">
            <div>
                <strong style="color: #F2B84B; font-size: 14.5px; display: block; margin-bottom: 2px;">🔬 Multi-Rehearsal Trend Synthesis &amp; Question Classifier</strong>
                <span style="color: #BBC7D8; font-size: 13px;">Translate lost marks into classified error DNA and feed them straight into your weekly recovery planner.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary" style="white-space: nowrap; font-weight: 700; padding: 9px 18px;">
                🔬 Classify Test Questions in Mock Autopsy &rarr;
            </a>
        </div>
    </div>

    <!-- Error Summary Strip -->
    <div class="cnm-rise-metrics-grid" style="margin-top: 24px;">
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" style="color: #FF6B6B;"><?php echo (int)$totalIncorrect; ?></span>
            <span class="cnm-rise-metric-title">Incorrect Answers</span>
            <span class="cnm-rise-metric-desc">Candidates for root-cause autopsy</span>
        </div>
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" style="color: #F2B84B;"><?php echo (int)$totalUnattempted; ?></span>
            <span class="cnm-rise-metric-title">Unattempted / Timed Out</span>
            <span class="cnm-rise-metric-desc">Potential pacing bottlenecks</span>
        </div>
        <div class="cnm-rise-metric-box">
            <span class="cnm-rise-metric-num" style="color: #4ECDC4;"><?php echo (int)$totalCompleted; ?></span>
            <span class="cnm-rise-metric-title">Analyzed Rehearsals</span>
            <span class="cnm-rise-metric-desc">Validated server attempts</span>
        </div>
    </div>

    <!-- 72-Hour Post-Mock Recovery Protocol Checklist -->
    <div class="cnm-rise-card cnm-rise-72h-card" id="cnmAutopsy72hProtocol" data-student-id="<?php echo esc_attr((string)$studentId); ?>" data-is-parent="<?php echo $isParent ? '1' : '0'; ?>">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px; border-color: rgba(16, 185, 129, 0.35); color: #34D399;">Post-Mock 72-Hour Loop</div>
                <h2 class="cnm-rise-section-title">72-Hour Post-Mock Recovery Protocol</h2>
                <span class="cnm-rise-subtle-hint">Close every mock test within 72 hours by converting mistakes into active recall &amp; scheduled sprints.</span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span class="cnm-rise-traj-pill" id="cnmAutopsy72hBadge">0 / 3 Steps Locked</span>
                <?php if (!$isParent): ?>
                    <button type="button" id="cnmAutopsy72hResetBtn" class="cnm-rise-btn cnm-rise-btn-sm" style="min-height: 44px;">
                        Reset Protocol
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="cnm-rise-72h-steps">
            <div class="cnm-rise-72h-step" data-step-wrap="blind_resolve">
                <label class="cnm-rise-72h-check-row" for="autopsy72_blind_resolve">
                    <input type="checkbox" id="autopsy72_blind_resolve" class="cnm-rise-72h-chk" data-step-id="blind_resolve" <?php disabled($isParent); ?>>
                    <span>
                        <span class="cnm-rise-72h-title">1. Untimed Blind Re-Solve of Missed Qs</span>
                        <span class="cnm-rise-72h-desc">Re-attempt wrong and guessed questions calmly without a timer before inspecting answer keys.</span>
                    </span>
                </label>
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm cnm-rise-72h-action">
                    <span>Open REINFORCE Reassessments</span>
                    <span>&rarr;</span>
                </a>
            </div>

            <div class="cnm-rise-72h-step" data-step-wrap="lock_recall">
                <label class="cnm-rise-72h-check-row" for="autopsy72_lock_recall">
                    <input type="checkbox" id="autopsy72_lock_recall" class="cnm-rise-72h-chk" data-step-id="lock_recall" <?php disabled($isParent); ?>>
                    <span>
                        <span class="cnm-rise-72h-title">2. Lock Formula/Concept Leaks into Spaced Recall</span>
                        <span class="cnm-rise-72h-desc">Turn missing formulas, exception cases, and calculation traps into spaced retrieval cards.</span>
                    </span>
                </label>
                <a href="<?php echo esc_url(site_url('/dashboard#revision')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm cnm-rise-72h-action">
                    <span>Open Spaced Recall Deck</span>
                    <span>&rarr;</span>
                </a>
            </div>

            <div class="cnm-rise-72h-step" data-step-wrap="schedule_sprint">
                <label class="cnm-rise-72h-check-row" for="autopsy72_schedule_sprint">
                    <input type="checkbox" id="autopsy72_schedule_sprint" class="cnm-rise-72h-chk" data-step-id="schedule_sprint" <?php disabled($isParent); ?>>
                    <span>
                        <span class="cnm-rise-72h-title">3. Schedule Weakest-Topic Sprint in REFOCUS Weekly Planner</span>
                        <span class="cnm-rise-72h-desc">Lock a dedicated 45-minute repair block in your weekly execution calendar before your next mock.</span>
                    </span>
                </label>
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm cnm-rise-72h-action">
                    <span>Open REFOCUS Weekly Planner</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Visual Marks Lost by Root Cause Chips + 1-Click REFOCUS Follow-Through -->
    <div class="cnm-rise-card" id="cnmAutopsyRootCauseBar" style="margin-top: 24px;">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Marks Lost by Root Cause</div>
                <h2 class="cnm-rise-section-title">Error Attribution &amp; Recovery Follow-Through</h2>
                <span class="cnm-rise-subtle-hint">
                    <?php echo $autopsyItemTotal > 0 ? esc_html($autopsyItemTotal . ' logged autopsy items categorized by primary cause') : esc_html('Log question errors inside REFOCUS Mock Autopsy to track exact marks lost per bucket'); ?>
                </span>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                    Open REFOCUS Weekly Planner &rarr;
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                    Spaced Review Queue &rarr;
                </a>
            </div>
        </div>

        <div class="cnm-rise-cause-chips-row">
            <?php foreach ($causeBuckets as $bKey => $bucket): ?>
                <div class="cnm-rise-cause-chip" style="border-top: 3px solid <?php echo esc_attr($bucket['color']); ?>;">
                    <div class="cnm-rise-cause-chip-top">
                        <span style="font-size: 13px; font-weight: 700; color: <?php echo esc_attr($bucket['color']); ?>;"><?php echo esc_html($bucket['label']); ?></span>
                        <span class="cnm-rise-type-pill"><?php echo (int)$bucket['items']; ?> items</span>
                    </div>
                    <div class="cnm-rise-cause-loss" style="color: #F4F7FC;">
                        <?php echo $bucket['marks'] > 0 ? esc_html('-' . round($bucket['marks'], 1) . ' Marks Lost') : esc_html('0 Marks Logged'); ?>
                    </div>
                    <a href="<?php echo esc_url($bucket['cta_url']); ?>" class="cnm-rise-btn cnm-rise-btn-sm" style="margin-top: 4px; width: 100%; justify-content: space-between;">
                        <span><?php echo esc_html($bucket['cta_label']); ?></span>
                        <span>&rarr;</span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 4 Autopsy Error Archetypes -->
    <div class="cnm-rise-card" style="margin-top: 24px;">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">REFOCUS Error Classification Taxonomy</h2>
            <span class="cnm-rise-subtle-hint">Classify every missed mark to target the correct recovery tool</span>
        </div>

        <div class="cnm-rise-archetype-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 16px;">
            <div class="cnm-rise-archetype-card" style="background: rgba(14, 25, 45, 0.6); padding: 16px; border-radius: 8px; border-left: 4px solid #FF6B6B; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;">
                <div>
                    <h4 style="color: #FF6B6B; margin: 0 0 6px 0;">1. Conceptual Gap</h4>
                    <p class="cnm-rise-subtle-hint" style="margin: 0 0 10px 0;">The underlying principle, formula, or reaction mechanism was unfamiliar or incorrectly recalled.</p>
                    <div style="font-size: 13px; color: #E8EEF5;">
                        <strong>Prescription:</strong> Revisit concept notes in RECONNECT; schedule targeted topic review.
                    </div>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Open RECONNECT Revisit &rarr;</a>
            </div>

            <div class="cnm-rise-archetype-card" style="background: rgba(14, 25, 45, 0.6); padding: 16px; border-radius: 8px; border-left: 4px solid #F2B84B; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;">
                <div>
                    <h4 style="color: #F2B84B; margin: 0 0 6px 0;">2. Calculation Slip</h4>
                    <p class="cnm-rise-subtle-hint" style="margin: 0 0 10px 0;">Correct approach and formula, but algebraic, sign, or decimal error occurred during execution.</p>
                    <div style="font-size: 13px; color: #E8EEF5;">
                        <strong>Prescription:</strong> Clean scratchpad discipline; box intermediate steps; avoid mental math jumps.
                    </div>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Launch Speed &amp; Accuracy Drill &rarr;</a>
            </div>

            <div class="cnm-rise-archetype-card" style="background: rgba(14, 25, 45, 0.6); padding: 16px; border-radius: 8px; border-left: 4px solid #4ECDC4; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;">
                <div>
                    <h4 style="color: #4ECDC4; margin: 0 0 6px 0;">3. Misread / Trick Item</h4>
                    <p class="cnm-rise-subtle-hint" style="margin: 0 0 10px 0;">Overlooked &ldquo;NOT correct&rdquo;, incorrect unit conversion, or missed exceptional case.</p>
                    <div style="font-size: 13px; color: #E8EEF5;">
                        <strong>Prescription:</strong> Underline stem constraints; verify unit dimensions before selecting choice.
                    </div>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Schedule in Weekly Planner &rarr;</a>
            </div>

            <div class="cnm-rise-archetype-card" style="background: rgba(14, 25, 45, 0.6); padding: 16px; border-radius: 8px; border-left: 4px solid #9D8DF1; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;">
                <div>
                    <h4 style="color: #9D8DF1; margin: 0 0 6px 0;">4. Time Pressure Guess</h4>
                    <p class="cnm-rise-subtle-hint" style="margin: 0 0 10px 0;">Ran short on time in final minutes and selected answer with insufficient verification.</p>
                    <div style="font-size: 13px; color: #E8EEF5;">
                        <strong>Prescription:</strong> Enforce strict 90-second skip threshold in section pacing strategy.
                    </div>
                </div>
                <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan#cnmRiseThreeRoundCard')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">Tune 3-Round Time Budget &rarr;</a>
            </div>
        </div>
    </div>

    <!-- Rehearsal History Links -->
    <div class="cnm-rise-card" style="margin-top: 24px;">
        <div class="cnm-rise-card-header">
            <h2 class="cnm-rise-section-title">Completed Rehearsals for Autopsy Review</h2>
            <span class="cnm-rise-subtle-hint">Select an attempt to view question-level scoring breakdown</span>
        </div>

        <?php if (!empty($recentDebriefs)): ?>
            <div class="cnm-rise-table-container">
                <table class="cnm-rise-history-table">
                    <thead>
                        <tr>
                            <th>Rehearsal</th>
                            <th>Exam</th>
                            <th>Incorrect</th>
                            <th>Unattempted</th>
                            <th>Time Used</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentDebriefs as $deb): ?>
                            <tr>
                                <td>
                                    <div class="cnm-rise-row-title"><?php echo esc_html($deb['title']); ?></div>
                                    <div class="cnm-rise-row-date"><?php echo esc_html($deb['submitted_at'] ?? '—'); ?></div>
                                </td>
                                <td>
                                    <span class="cnm-rise-exam-pill"><?php echo esc_html($deb['exam_type']); ?></span>
                                </td>
                                <td>
                                    <span style="color: #FF6B6B; font-weight: 600;"><?php echo (int)$deb['incorrect_count']; ?> questions</span>
                                </td>
                                <td>
                                    <span style="color: #F2B84B; font-weight: 600;"><?php echo (int)$deb['unattempted_count']; ?> questions</span>
                                </td>
                                <td>
                                    <?php
                                    $el = (int)$deb['elapsed_seconds'];
                                    echo sprintf('%dm %02ds', (int)floor($el / 60), $el % 60);
                                    ?>
                                </td>
                                <td>
                                    <a href="<?php echo esc_url(site_url('/dashboard/rise/rehearsal/' . urlencode($deb['attempt_uid']) . '/results')); ?>" class="cnm-rise-btn cnm-rise-btn-sm">
                                        Review Solutions &rarr;
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="cnm-rise-empty-state">
                <div class="cnm-rise-empty-icon" aria-hidden="true">🔍</div>
                <h3>No Completed Rehearsals</h3>
                <p>Complete a timed rehearsal to unlock detailed question-level error autopsies.</p>
            </div>
        <?php endif; ?>
    </div>

</div>

<script>
(function() {
    'use strict';
    const card = document.getElementById('cnmAutopsy72hProtocol');
    if (!card) return;
    const studentId = parseInt(card.getAttribute('data-student-id') || '0', 10);
    const isParent = card.getAttribute('data-is-parent') === '1';
    const storageKey = 'cnm_rise_autopsy_72h_v1_' + studentId;
    const checks = Array.from(card.querySelectorAll('.cnm-rise-72h-chk'));
    const badgeEl = document.getElementById('cnmAutopsy72hBadge');
    const resetBtn = document.getElementById('cnmAutopsy72hResetBtn');

    function loadState() {
        try {
            const raw = localStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : {};
        } catch (e) {
            return {};
        }
    }

    function saveState(st) {
        try {
            localStorage.setItem(storageKey, JSON.stringify(st));
        } catch (e) {}
    }

    function renderState() {
        let done = 0;
        const total = checks.length || 3;
        checks.forEach(chk => {
            const wrap = chk.closest('.cnm-rise-72h-step');
            if (chk.checked) {
                done++;
                if (wrap) wrap.classList.add('is-done');
            } else if (wrap) {
                wrap.classList.remove('is-done');
            }
        });
        if (badgeEl) {
            badgeEl.textContent = done === total
                ? (total + ' / ' + total + ' Protocol Complete')
                : (done + ' / ' + total + ' Steps Locked');
            badgeEl.className = 'cnm-rise-traj-pill' + (done === total ? ' is-up' : '');
        }
    }

    const initial = loadState();
    checks.forEach(chk => {
        const sid = chk.getAttribute('data-step-id');
        if (sid && initial && initial[sid] === true) {
            chk.checked = true;
        }
        chk.addEventListener('change', function() {
            if (isParent) {
                chk.checked = !!(initial && initial[sid]);
                return;
            }
            const next = {};
            checks.forEach(c => {
                const cid = c.getAttribute('data-step-id');
                if (cid) next[cid] = !!c.checked;
            });
            saveState(next);
            renderState();
        });
    });

    if (resetBtn && !isParent) {
        resetBtn.addEventListener('click', function() {
            checks.forEach(c => { c.checked = false; });
            saveState({});
            renderState();
        });
    }

    renderState();
})();
</script>
