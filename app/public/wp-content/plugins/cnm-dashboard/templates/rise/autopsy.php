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
    'concept' => [
        'num'          => '1',
        'label'        => 'Conceptual Gap',
        'color'        => '#FF6B6B',
        'items'        => 0,
        'marks'        => 0.0,
        'desc'         => 'The underlying principle, formula, or reaction mechanism was unfamiliar or incorrectly recalled.',
        'prescription' => 'Revisit concept notes in RECONNECT; schedule targeted topic review.',
        'cta_label'    => 'Open RECONNECT Revisit',
        'cta_url'      => site_url('/dashboard/courses/revisit'),
    ],
    'calc'    => [
        'num'          => '2',
        'label'        => 'Calculation Slip',
        'color'        => '#F2B84B',
        'items'        => 0,
        'marks'        => 0.0,
        'desc'         => 'Correct approach and formula, but algebraic, sign, or decimal error occurred during execution.',
        'prescription' => 'Clean scratchpad discipline; box intermediate steps; avoid mental math jumps.',
        'cta_label'    => 'Launch Speed Drill',
        'cta_url'      => site_url('/dashboard/reinforce/drills'),
    ],
    'misread' => [
        'num'          => '3',
        'label'        => 'Misread / Trick Item',
        'color'        => '#4ECDC4',
        'items'        => 0,
        'marks'        => 0.0,
        'desc'         => 'Overlooked "NOT correct", incorrect unit conversion, or missed exceptional case.',
        'prescription' => 'Underline stem constraints; verify unit dimensions before selecting choice.',
        'cta_label'    => 'Add Guardrail in Planner',
        'cta_url'      => site_url('/dashboard/refocus/weekly-planner'),
    ],
    'time'    => [
        'num'          => '4',
        'label'        => 'Time Pressure Guess',
        'color'        => '#9D8DF1',
        'items'        => 0,
        'marks'        => 0.0,
        'desc'         => 'Ran short on time in final minutes and selected answer with insufficient verification.',
        'prescription' => 'Enforce strict 90-second skip threshold in section pacing strategy.',
        'cta_label'    => 'Tune 3-Round Time Budget',
        'cta_url'      => site_url('/dashboard/rise/exam-plan#cnmRiseThreeRoundCard'),
    ],
];
$autopsyItemTotal = 0;
$causeRows = is_array($cause_breakdown ?? null) ? $cause_breakdown : [];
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
?>

<div class="cnm-rise-container" id="cnm-rise-autopsy-root" data-student-id="<?php echo esc_attr((string)$studentId); ?>">

    <!-- Programme Navigation Strip (1:1 Order & Labels with Left Sidebar) -->
    <nav class="cnm-rise-nav-strip" aria-label="RISE Programme Navigation">
        <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polyline points="12 6 12 12 16 14"></polyline>
            </svg>
            <span>Exam Cockpit</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <line x1="18" y1="20" x2="18" y2="10"></line>
                <line x1="12" y1="20" x2="12" y2="4"></line>
                <line x1="6" y1="20" x2="6" y2="14"></line>
            </svg>
            <span>Debrief &amp; Analytics</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>" class="cnm-rise-nav-tab active" aria-current="page">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <span>Autopsy &amp; Synthesis</span>
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>" class="cnm-rise-nav-tab">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <span>Exam-Day Plan</span>
        </a>
    </nav>

    <!-- Header / Grounded Orientation -->
    <div class="cnm-rise-hero" style="margin-top: 20px;">
        <div class="cnm-rise-badge">RISE · Error Taxonomy &amp; Recovery</div>
        <h1 class="cnm-rise-title">Rehearsal Autopsy &amp; Synthesis</h1>
        <p class="cnm-rise-lead">
            Deconstruct incorrect choices and unattempted time-traps. Classify errors under REFOCUS autopsy
            frameworks and lock hourly mistake rules in the REWIRE Learning Ledger.
        </p>

        <div class="cnm-rise-notice-strip" role="note">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
            </svg>
            <span><strong>5R Recovery Loop:</strong> Error autopsies translate timed rehearsal losses into concrete revision loops in RECONNECT (concept mastery), REINFORCE (speed drills), REWIRE (Learning Ledger), and REFOCUS (weekly planner).</span>
        </div>

        <div class="cnm-rise-synthesis-bar">
            <div class="cnm-rise-synthesis-copy">
                <strong class="cnm-rise-synthesis-title">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M6 18h8"></path>
                        <path d="M3 22h18"></path>
                        <path d="M14 22a7 7 0 1 0 0-14h-1"></path>
                        <path d="M9 14h2"></path>
                        <path d="M9 12a2 2 0 0 1-2-2V6h6v4a2 2 0 0 1-2 2Z"></path>
                        <path d="M12 6V3a1 1 0 0 0-1-1H9a1 1 0 0 0-1 1v3"></path>
                    </svg>
                    <span>Multi-Rehearsal Trend Synthesis &amp; Error DNA Classifier</span>
                </strong>
                <span class="cnm-rise-synthesis-sub">Translate lost marks into classified error DNA or log a quick mistake directly into your hourly Learning Ledger.</span>
            </div>
            <div class="cnm-rise-synthesis-actions">
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>" class="cnm-rise-btn cnm-rise-btn-primary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <span>Classify in Mock Autopsy &rarr;</span>
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs?tab=ledger')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                    <span>Log Mistake in Learning Ledger &rarr;</span>
                </a>
            </div>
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

    <!-- Unified 4-Archetype Error Attribution, Classification & Recovery Matrix -->
    <div class="cnm-rise-card" id="cnmAutopsyRootCauseBar" style="margin-top: 24px;">
        <div class="cnm-rise-card-header">
            <div>
                <div class="cnm-rise-badge" style="margin-bottom: 6px;">Marks Lost by Root Cause &middot; 4-Archetype Taxonomy</div>
                <h2 class="cnm-rise-section-title">Error Attribution, Classification &amp; Recovery Follow-Through</h2>
                <span class="cnm-rise-subtle-hint">
                    <?php echo $autopsyItemTotal > 0 ? esc_html($autopsyItemTotal . ' logged autopsy items categorized by primary cause') : esc_html('Classify every missed mark across the 4 REFOCUS error archetypes to target the exact recovery tool'); ?>
                </span>
            </div>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="cnm-rise-btn cnm-rise-btn-primary cnm-rise-btn-sm">
                    Open REFOCUS Weekly Planner &rarr;
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs?tab=ledger')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                    REWIRE Learning Ledger &rarr;
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/daily-missions')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm">
                    Spaced Review Queue &rarr;
                </a>
            </div>
        </div>

        <div class="cnm-rise-cause-chips-row cnm-rise-archetype-grid">
            <?php foreach ($causeBuckets as $bKey => $bucket): ?>
                <div class="cnm-rise-cause-chip cnm-rise-archetype-card" style="border-top: 3px solid <?php echo esc_attr($bucket['color']); ?>;">
                    <div>
                        <div class="cnm-rise-cause-chip-top">
                            <h4 class="cnm-rise-archetype-heading" style="color: <?php echo esc_attr($bucket['color']); ?>;">
                                <?php echo esc_html($bucket['num'] . '. ' . $bucket['label']); ?>
                            </h4>
                            <span class="cnm-rise-type-pill"><?php echo (int)$bucket['items']; ?> items</span>
                        </div>
                        <div class="cnm-rise-cause-loss">
                            <?php echo $bucket['marks'] > 0 ? esc_html('-' . round($bucket['marks'], 1) . ' Marks Lost') : esc_html('0 Marks Logged'); ?>
                        </div>
                        <p class="cnm-rise-subtle-hint cnm-rise-archetype-desc"><?php echo esc_html($bucket['desc']); ?></p>
                        <div class="cnm-rise-archetype-rx">
                            <strong>Prescription:</strong> <?php echo esc_html($bucket['prescription']); ?>
                        </div>
                    </div>
                    <a href="<?php echo esc_url($bucket['cta_url']); ?>" class="cnm-rise-btn cnm-rise-btn-secondary cnm-rise-btn-sm cnm-rise-archetype-cta">
                        <span><?php echo esc_html($bucket['cta_label']); ?></span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            <?php endforeach; ?>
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
                                    <div class="cnm-rise-row-title" data-no-i18n="1"><?php echo esc_html($deb['title']); ?></div>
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
                <div class="cnm-rise-empty-icon" aria-hidden="true">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#4ECDC4" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        <line x1="11" y1="8" x2="11" y2="14"></line>
                        <line x1="8" y1="11" x2="14" y2="11"></line>
                    </svg>
                </div>
                <h3>No Completed Rehearsals Yet</h3>
                <p>Complete a server-timed rehearsal to unlock question-level error autopsies, or log a practice mistake right now in your Learning Ledger.</p>
                <div class="cnm-rise-empty-actions">
                    <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-rise-btn cnm-rise-btn-primary">
                        Launch Timed Rehearsal &rarr;
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs?tab=ledger')); ?>" class="cnm-rise-btn cnm-rise-btn-secondary">
                        Log Mistake in Learning Ledger &rarr;
                    </a>
                </div>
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
