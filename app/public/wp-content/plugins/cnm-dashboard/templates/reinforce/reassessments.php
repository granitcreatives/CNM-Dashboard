<?php
/**
 * Template: REINFORCE Mistake & Reassessment Queue
 *
 * Route: /dashboard/reinforce/reassessments
 * Student: independent reassessment of captured mistakes (drills + practice sets), wired to REFOCUS
 * without auto-completing any mission. Parent: read-only aggregate counts only.
 */

if (!defined('ABSPATH')) {
    exit;
}

$hasAccess    = !empty($has_access);
$isParentView = !empty($is_parent_view);
$queue        = $queue ?? ['counts' => [], 'items' => []];
$counts       = $queue['counts'] ?? ['pending' => 0, 'failed' => 0, 'passed' => 0, 'due_now' => 0];
$items        = $queue['items'] ?? [];
$unavailable  = !empty($unavailable);
$unavailableMsg = $unavailable_message ?? 'The mistake queue is temporarily unavailable.';
$studentIdVal = (int) ($student['id'] ?? ($studentId ?? 0));
$returnTo     = $return_to ?? '';
$returnToUrl  = $return_to_url ?? '';
$returnToLabel = $return_to_label ?? '';
$refocusUrl   = $queue['refocus_url'] ?? site_url('/dashboard/refocus');
$drillsUrl    = site_url('/dashboard/reinforce/drills') . ($isParentView && $studentIdVal ? '?student_id=' . $studentIdVal : '');
?>

<div class="cnm-reinforce-container cnm-queue-page" id="cnmReinforceQueue" data-parent-view="<?php echo $isParentView ? '1' : '0'; ?>">

    <?php if ($isParentView): ?>
        <div class="cnm-reinforce-banner cnm-parent-notice-banner" id="cnmParentNotice">
            <span class="cnm-banner-icon" aria-hidden="true">👁️</span>
            <div class="cnm-banner-text">
<strong>Parent Observer Mode</strong>: only aggregate counts are shown. Question content stays private.</div>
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
        <div class="cnm-reinforce-unentitled-card" id="cnm-queue-unentitled-card">
            <div class="cnm-unentitled-badge">REINFORCE PROGRAMME</div>
            <div class="cnm-unentitled-actions" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:16px;">
                <?php $rfTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTrial['can_start_trial'])): ?>
                    <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="reinforce_gate">Start 7-Day Free Trial</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=reinforce_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REINFORCE Pro &rarr;</a>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare All Plans</a>
            </div>
            <h1 class="cnm-unentitled-title">Mistake Queue</h1>
            <p class="cnm-unentitled-desc">The reassessment queue needs an active REINFORCE entitlement.</p>
            <div class="cnm-unentitled-actions"><a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-btn cnm-btn-primary">Return to REINFORCE Home</a></div>
        </div>
    <?php elseif ($unavailable): ?>
        <div class="cnm-reinforce-unentitled-card" id="cnm-queue-unavailable">
            <div class="cnm-unentitled-badge">TEMPORARILY UNAVAILABLE</div>
            <h1 class="cnm-unentitled-title">The mistake queue is not available right now</h1>
            <p class="cnm-unentitled-desc"><?php echo esc_html($unavailableMsg); ?></p>
        </div>
    <?php else: ?>
        <div class="cnm-reinforce-hero">
            <div class="cnm-hero-main">
                <div class="cnm-hero-tag"><span class="cnm-tag-pill cnm-tag-teal">REINFORCE</span><span class="cnm-tag-exam">REASSESSMENT</span></div>
                <h1 class="cnm-hero-title">Mistake Queue</h1>
                <p class="cnm-hero-subtitle">Re-solve captured mistakes on your own. A wrong answer shows feedback and re-opens the question after revision; passing records evidence only.</p>
            </div>
            <div class="cnm-hero-actions">
                <a class="cnm-btn cnm-btn-outline" id="cnm-btn-open-drills" href="<?php echo esc_url($drillsUrl); ?>">Timed Drills</a>
            </div>
        </div>

        <?php
        $dueCount     = (int) ($counts['due_now'] ?? 0);
        $pendingCount = (int) ($counts['pending'] ?? 0);
        $failedCount  = (int) ($counts['failed'] ?? 0);
        $passedCount  = (int) ($counts['passed'] ?? 0);
        $totalTracked = $pendingCount + $failedCount + $passedCount;
        $retentionPct = $totalTracked > 0 ? (int) round(($passedCount / $totalTracked) * 100) : 100;
        $upcomingCount = max(0, $pendingCount + $failedCount - $dueCount);
        $shieldState  = ($dueCount === 0 && $failedCount === 0) ? 'shield-intact' : ($dueCount > 0 ? 'due-urgent' : 'scheduled');
        $shieldLabel  = ($shieldState === 'shield-intact') ? '🛡️ Shield Intact' : ($shieldState === 'due-urgent' ? '⚡ Redemption Ready' : '⏳ Scheduled Recall');
        ?>
        <section class="cnm-reinforce-stats-bar" aria-label="Queue summary">
            <div class="cnm-stat-card"><span class="cnm-stat-label">Due now</span><span class="cnm-stat-val" id="cnm-queue-due"><?php echo (int) $dueCount; ?></span></div>
            <div class="cnm-stat-card"><span class="cnm-stat-label">Pending</span><span class="cnm-stat-val"><?php echo (int) $pendingCount; ?></span></div>
            <div class="cnm-stat-card"><span class="cnm-stat-label">Needs revision</span><span class="cnm-stat-val"><?php echo (int) $failedCount; ?></span></div>
            <div class="cnm-stat-card"><span class="cnm-stat-label">Passed</span><span class="cnm-stat-val" id="cnm-queue-passed"><?php echo (int) $passedCount; ?></span></div>
        </section>

        <!-- Forgetting-Curve Shield & Redemption HUD -->
        <section class="cnm-reassess-arena-hud" id="cnmReassessArenaHud" aria-label="Spaced-Recall Shield Telemetry">
            <div class="cnm-arena-hud-top">
                <div class="cnm-arena-hud-metrics">
                    <span class="cnm-arena-shield-badge <?php echo esc_attr($shieldState); ?>" id="cnmArenaShieldBadge"><?php echo esc_html($shieldLabel); ?></span>
                    <div class="cnm-arena-kpi">
                        <span class="cnm-arena-kpi-label">Memory Retention</span>
                        <strong class="cnm-arena-kpi-val" id="cnmArenaRetentionPct"><?php echo (int) $retentionPct; ?>%</strong>
                    </div>
                    <div class="cnm-arena-kpi">
                        <span class="cnm-arena-kpi-label">Independent Streak</span>
                        <strong class="cnm-arena-kpi-val" id="cnmArenaStreak">🔥 <?php echo (int) $passedCount; ?> Redeemed</strong>
                    </div>
                </div>
                <?php if (!$isParentView && $dueCount > 0): ?>
                    <span class="cnm-arena-kbd-hint">⌨️ Keys 1–4 or A–D to highlight · Enter to submit</span>
                <?php endif; ?>
            </div>
            <div class="cnm-arena-retention-track" aria-hidden="true">
                <div class="cnm-arena-retention-fill" style="width: <?php echo (int) $retentionPct; ?>%;"></div>
            </div>
            <?php if (!$isParentView && !empty($items)): ?>
                <div class="cnm-arena-filter-row" id="cnmReassessFilters" role="group" aria-label="Priority filters">
                    <button type="button" class="cnm-arena-filter-pill is-active" data-filter="all" aria-pressed="true">All (<?php echo count($items); ?>)</button>
                    <button type="button" class="cnm-arena-filter-pill" data-filter="due" aria-pressed="false">🔥 Due Now (<?php echo (int) $dueCount; ?>)</button>
                    <button type="button" class="cnm-arena-filter-pill" data-filter="failed" aria-pressed="false">⚠️ Ready to Retry (<?php echo (int) $failedCount; ?>)</button>
                    <button type="button" class="cnm-arena-filter-pill" data-filter="upcoming" aria-pressed="false">⏳ Upcoming (<?php echo (int) $upcomingCount; ?>)</button>
                    <button type="button" class="cnm-arena-filter-pill" data-filter="passed" aria-pressed="false">✅ Redeemed (<?php echo (int) $passedCount; ?>)</button>
                </div>
            <?php endif; ?>
        </section>

        <p class="cnm-drill-refocus-note" id="cnm-queue-refocus-note">
            Daily missions are completed from <a href="<?php echo esc_url($refocusUrl); ?>" id="cnm-queue-refocus-link">REFOCUS</a>. Passing a reassessment never completes a mission automatically.
        </p>

        <div class="cnm-drill-notice cnm-drill-hidden" id="cnm-queue-message" role="status" aria-live="polite"></div>

        <?php if (!$isParentView): ?>
            <section class="cnm-reassess-confidence-bar" id="cnmReassessConfidenceBar" data-student-id="<?php echo (int) $studentIdVal; ?>" aria-label="Metacognitive Confidence Calibration">
                <div class="cnm-conf-head">
                    <div class="cnm-conf-title-wrap">
                        <span class="cnm-conf-eyebrow">🧠 METACOGNITIVE CONFIDENCE CALIBRATION</span>
                        <span class="cnm-conf-sub">Lock how sure you feel before submitting to expose lucky hits &amp; blind spots.</span>
                    </div>
                </div>
                <div class="cnm-conf-pills-row" role="group" aria-label="Confidence Level">
                    <button type="button" class="cnm-conf-pill" data-confidence="high" aria-pressed="false">🎯 High Confidence</button>
                    <button type="button" class="cnm-conf-pill" data-confidence="medium" aria-pressed="false">🤔 50-50 Educated</button>
                    <button type="button" class="cnm-conf-pill" data-confidence="low" aria-pressed="false">🎲 Unsure</button>
                </div>
                <div class="cnm-calibration-insight" id="cnmReassessCalibrationInsight" role="status" aria-live="polite">
                    <span class="cnm-cal-badge is-neutral" id="cnmCalBadge">Calibration Insight</span>
                    <span class="cnm-cal-detail" id="cnmCalDetail">Pick a confidence level above, then submit a due reassessment to audit calibration.</span>
                </div>
            </section>

            <?php if (empty($items)): ?>
                <div class="cnm-no-match-card" id="cnm-queue-empty">
                    <div class="cnm-no-match-icon" aria-hidden="true">✅</div>
                    <h2 class="cnm-no-match-title">No captured mistakes yet</h2>
                    <p class="cnm-no-match-desc">Incorrect answers from drills and practice sets will be queued here for reassessment.</p>
                </div>
            <?php else: ?>
                <?php
                $firstWarmupItem = null;
                foreach ($items as $itemCandidate) {
                    if (!empty($itemCandidate['is_due']) && $itemCandidate['status'] !== 'passed') {
                        $firstWarmupItem = $itemCandidate;
                        break;
                    }
                }
                if (!$firstWarmupItem) {
                    foreach ($items as $itemCandidate) {
                        if ($itemCandidate['status'] !== 'passed') {
                            $firstWarmupItem = $itemCandidate;
                            break;
                        }
                    }
                }
                if (!$firstWarmupItem && !empty($items[0])) {
                    $firstWarmupItem = $items[0];
                }
                ?>
                <div class="cnm-reassess-warmup-card" id="cnmReassessWarmupCard">
                    <div class="cnm-warmup-header">
                        <span class="cnm-warmup-badge">⚡ 1-QUESTION WARM-UP REDEMPTION</span>
                        <span class="cnm-warmup-marks">+4 Recoverable Marks</span>
                    </div>
                    <h3 class="cnm-warmup-title">Redeem Your First Concept in 2 Minutes</h3>
                    <p class="cnm-warmup-context">Target: <strong><?php echo esc_html($firstWarmupItem['lesson_title'] ?? 'Queued Mistake'); ?></strong> &middot; <?php echo esc_html($firstWarmupItem['source'] ?? 'Drill'); ?></p>
                    <p style="font-size: 13.5px; color: #94A3B8; margin: 8px 0 16px;">Solving 1 past mistake independently locks in +4 recoverable marks in ~2 minutes.</p>

                    <div class="cnm-warmup-actions">
                        <button type="button" class="cnm-btn cnm-btn-primary" id="cnmBtnReassessWarmup" data-target-id="<?php echo (int) ($firstWarmupItem['id'] ?? 0); ?>" style="min-height: 44px; font-weight: 700;">
                            Start 1-Question Warm-Up (+4 Marks) →
                        </button>
                    </div>
                </div>

                <?php if (count($items) > 5): ?>
                    <div class="cnm-batch-cap-container" style="margin: 14px 0 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                        <div class="cnm-batch-cap-info">
                            <span style="font-size: 13px; color: var(--text-muted, #94A3B8);">Backlog Shield Active: You have <?php echo count($items); ?> queued items. Avoid overwhelm with Top-5 focus.</span>
                        </div>
                        <button type="button" class="cnm-btn cnm-btn-outline" id="cnmReassessBatchCapToggle" data-capped="1" style="min-height: 44px; font-size: 13px; padding: 0 16px;">
                            Focus on Top 5 Today (Calm Mode)
                        </button>
                    </div>
                <?php endif; ?>

                <section class="cnm-drill-section" id="cnm-queue-list">
                    <?php foreach ($items as $it): ?>
                        <article class="cnm-drill-card cnm-queue-item"
                                 data-reassessment-id="<?php echo (int) $it['id']; ?>"
                                 data-lesson-id="<?php echo (int) ($it['lesson_id'] ?? 0); ?>"
                                 data-status="<?php echo esc_attr($it['status']); ?>"
                                 data-due="<?php echo !empty($it['is_due']) ? '1' : '0'; ?>">
                            <div class="cnm-drill-card-main">
                                <span class="cnm-meta-text"><?php echo esc_html($it['lesson_title']); ?> · from <?php echo esc_html($it['source']); ?> · due <?php echo esc_html($it['due_date']); ?></span>
                                <strong class="cnm-queue-q" data-no-i18n="1"><?php echo esc_html($it['question_text']); ?></strong>
                                <span class="cnm-drill-badge cnm-queue-status-<?php echo esc_attr($it['status']); ?>"><?php echo esc_html(strtoupper($it['status'] === 'failed' ? 'ready to retry' : $it['status'])); ?></span>
                            </div>
                            <?php if ($it['status'] === 'passed'): ?>
                                <span class="cnm-status-text cnm-status-completed">✓ Passed independently</span>
                            <?php elseif ($it['is_due']): ?>
                                <div class="cnm-queue-choices" role="group" aria-label="Choices">
                                    <?php foreach ($it['choices'] as $c): ?>
                                        <button type="button" class="cnm-btn cnm-btn-outline cnm-queue-choice" data-choice-id="<?php echo esc_attr($c['id']); ?>">
                                            <strong><?php echo esc_html($c['id']); ?>.</strong> <span data-no-i18n="1"><?php echo esc_html($c['text']); ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <span class="cnm-meta-text cnm-queue-not-due">Opens on <?php echo esc_html($it['due_date']); ?></span>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </section>
                <div class="cnm-no-match-card cnm-drill-hidden" id="cnm-queue-filter-empty">
                    <h2 class="cnm-no-match-title">No mistakes match this filter</h2>
                    <p class="cnm-no-match-desc">Switch back to All to inspect every queued reassessment.</p>
                    <button type="button" class="cnm-arena-filter-pill" id="cnm-queue-filter-reset">Show All</button>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <p class="cnm-meta-text" id="cnm-queue-parent-note">Question-level details are private to the student.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if ($hasAccess && !$unavailable && !$isParentView): ?>
<script>
(function () {
    'use strict';
    var root = document.getElementById('cnmReinforceQueue');
    if (!root) return;
    var restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>';
    var msg = document.getElementById('cnm-queue-message');
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
    function getCardActionId(item, choiceId) {
        if (!item) return 'reassess_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
        var key = String(choiceId || '');
        if (item.dataset.pendingChoiceId !== key || !item.dataset.pendingActionId) {
            item.dataset.pendingChoiceId = key;
            item.dataset.pendingActionId = 'reassess_' + (item.getAttribute('data-reassessment-id') || '0') + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
        }
        return item.dataset.pendingActionId;
    }
    function say(t, redeemed) {
        if (!msg) return;
        msg.textContent = t;
        msg.classList.toggle('is-redeemed', !!redeemed);
        msg.classList.remove('cnm-drill-hidden');
    }

    // Priority Filters & Batch Capping
    var filterPills = root.querySelectorAll('#cnmReassessFilters .cnm-arena-filter-pill');
    var queueItems = Array.prototype.slice.call(root.querySelectorAll('.cnm-queue-item'));
    var filterEmpty = document.getElementById('cnm-queue-filter-empty');
    var filterReset = document.getElementById('cnm-queue-filter-reset');
    var batchCapBtn = document.getElementById('cnmReassessBatchCapToggle');
    var capLimit = 5;
    var isBatchCapped = (batchCapBtn && queueItems.length > 5);
    if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.study_rhythm) {
        var prefCap = window.CNM_STUDENT_PREFS.prefs.study_rhythm.batch_cap;
        if (typeof prefCap !== 'undefined') {
            capLimit = parseInt(prefCap, 10);
            isBatchCapped = (capLimit > 0 && queueItems.length > capLimit);
        }
    }
    var activeFilterKey = 'all';

    function applyQueueFilter(filterKey) {
        activeFilterKey = filterKey || 'all';
        var visible = 0;
        var matchCount = 0;
        Array.prototype.forEach.call(filterPills, function (p) {
            var active = (p.getAttribute('data-filter') === activeFilterKey);
            p.classList.toggle('is-active', active);
            p.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        queueItems.forEach(function (card) {
            var st = card.getAttribute('data-status') || '';
            var isDue = card.getAttribute('data-due') === '1';
            var match = true;
            if (activeFilterKey === 'due') match = (st !== 'passed' && isDue);
            else if (activeFilterKey === 'failed') match = (st === 'failed');
            else if (activeFilterKey === 'upcoming') match = (st !== 'passed' && !isDue);
            else if (activeFilterKey === 'passed') match = (st === 'passed');

            if (match) {
                matchCount++;
                if (isBatchCapped && capLimit > 0 && matchCount > capLimit) {
                    card.style.display = 'none';
                } else {
                    card.style.display = '';
                    visible++;
                }
            } else {
                card.style.display = 'none';
            }
        });
        if (filterEmpty) {
            filterEmpty.classList.toggle('cnm-drill-hidden', visible > 0 || queueItems.length === 0);
        }
    }

    if (batchCapBtn) {
        batchCapBtn.addEventListener('click', function () {
            isBatchCapped = !isBatchCapped;
            batchCapBtn.setAttribute('data-capped', isBatchCapped ? '1' : '0');
            batchCapBtn.textContent = isBatchCapped ? ('Focus on Top ' + capLimit + ' Today (Calm Mode)') : 'Show All Due Mistakes';
            applyQueueFilter(activeFilterKey);
        });
        window.addEventListener('cnm:prefs-changed', function(ev) {
            var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
            if (!p || !p.study_rhythm) return;
            if (typeof p.study_rhythm.batch_cap !== 'undefined') {
                capLimit = parseInt(p.study_rhythm.batch_cap, 10);
                isBatchCapped = (capLimit > 0 && queueItems.length > capLimit);
                batchCapBtn.setAttribute('data-capped', isBatchCapped ? '1' : '0');
                batchCapBtn.textContent = isBatchCapped ? ('Focus on Top ' + capLimit + ' Today (Calm Mode)') : 'Show All Due Mistakes';
                applyQueueFilter(activeFilterKey);
            }
        });
    }

    var warmupBtn = document.getElementById('cnmBtnReassessWarmup');
    if (warmupBtn) {
        warmupBtn.addEventListener('click', function () {
            var targetId = warmupBtn.getAttribute('data-target-id');
            var targetEl = root.querySelector('.cnm-queue-item[data-reassessment-id="' + targetId + '"]');
            if (targetEl) {
                targetEl.style.display = '';
                targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                targetEl.classList.add('cnm-card-pulse');
                var firstChoice = targetEl.querySelector('.cnm-queue-choice:not(:disabled)');
                if (firstChoice) firstChoice.focus();
            }
        });
    }

    Array.prototype.forEach.call(filterPills, function (pill) {
        pill.addEventListener('click', function () {
            applyQueueFilter(pill.getAttribute('data-filter') || 'all');
        });
    });
    if (filterReset) {
        filterReset.addEventListener('click', function () { applyQueueFilter('all'); });
    }

    // Session streak hydration (honest independent pass tracker)
    var streakEl = document.getElementById('cnmArenaStreak');
    var basePassed = <?php echo (int) $passedCount; ?>;
    var sessionStreak = 0;
    try {
        sessionStreak = parseInt(window.sessionStorage.getItem('cnm_reassess_streak') || '0', 10) || 0;
    } catch (e) { sessionStreak = 0; }
    if (streakEl && sessionStreak > 0) {
        streakEl.textContent = '🔥 ' + basePassed + ' Redeemed · ' + sessionStreak + 'x Session Streak';
    }

    // Track focused/active card for keyboard 1-4 / A-D rapid select
    var activeCard = null;
    root.addEventListener('focusin', function (e) {
        var card = e.target && e.target.closest ? e.target.closest('.cnm-queue-item') : null;
        if (card) activeCard = card;
    });

    document.addEventListener('keydown', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        var ae = document.activeElement;
        if (ae) {
            var tag = (ae.tagName || '').toUpperCase();
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || ae.isContentEditable) return;
            if (ae.closest && ae.closest('.cnm-cmdk-backdrop.is-active')) return;
        }
        var key = String(e.key || '').toLowerCase();
        var mapIdx = { '1': 0, '2': 1, '3': 2, '4': 3, 'a': 0, 'b': 1, 'c': 2, 'd': 3 };
        if (!mapIdx.hasOwnProperty(key)) return;
        var idx = mapIdx[key];

        var targetCard = (activeCard && activeCard.style.display !== 'none' && activeCard.querySelector('.cnm-queue-choice:not(:disabled)')) ? activeCard : null;
        if (!targetCard) {
            for (var i = 0; i < queueItems.length; i++) {
                if (queueItems[i].style.display !== 'none' && queueItems[i].querySelector('.cnm-queue-choice:not(:disabled)')) {
                    targetCard = queueItems[i];
                    break;
                }
            }
        }
        if (!targetCard) return;
        var choices = targetCard.querySelectorAll('.cnm-queue-choice:not(:disabled)');
        if (!choices || !choices[idx]) return;
        e.preventDefault();
        Array.prototype.forEach.call(root.querySelectorAll('.cnm-queue-choice.is-kbd-selected'), function (el) {
            el.classList.remove('is-kbd-selected');
        });
        choices[idx].classList.add('is-kbd-selected');
        choices[idx].focus();
    });

    // Metacognitive Confidence Calibration (sessionStorage, student-only)
    var confBar = document.getElementById('cnmReassessConfidenceBar');
    var confPills = confBar ? Array.prototype.slice.call(confBar.querySelectorAll('.cnm-conf-pill[data-confidence]')) : [];
    var calInsightBox = document.getElementById('cnmReassessCalibrationInsight');
    var calBadgeEl = document.getElementById('cnmCalBadge');
    var calDetailEl = document.getElementById('cnmCalDetail');
    var confSid = confBar ? (confBar.getAttribute('data-student-id') || '0') : '0';
    var CONF_KEY = 'cnm_reassess_conf_' + confSid;
    var CAL_KEY = 'cnm_reassess_cal_' + confSid;
    var activeConfidence = '';
    var confLabels = {
        high: '🎯 High Confidence',
        medium: '🤔 50-50 Educated',
        low: '🎲 Unsure'
    };

    function renderCalibrationInsight(verdict) {
        if (!calInsightBox || !calBadgeEl || !calDetailEl || !verdict) return;
        calInsightBox.classList.remove('is-confirmed', 'is-lucky', 'is-blindspot');
        if (verdict.tone) calInsightBox.classList.add('is-' + verdict.tone);
        calBadgeEl.className = 'cnm-cal-badge is-' + (verdict.tone || 'neutral');
        calBadgeEl.textContent = verdict.label || 'Calibration Insight';
        calDetailEl.textContent = verdict.detail || '';
    }

    function setActiveConfidence(level, updateNote) {
        activeConfidence = (level === 'high' || level === 'medium' || level === 'low') ? level : '';
        confPills.forEach(function (pill) {
            var match = pill.getAttribute('data-confidence') === activeConfidence;
            pill.classList.toggle('is-active', match);
            pill.setAttribute('aria-pressed', match ? 'true' : 'false');
        });
        try {
            if (activeConfidence) window.sessionStorage.setItem(CONF_KEY, activeConfidence);
            else window.sessionStorage.removeItem(CONF_KEY);
        } catch (e) {}
        if (updateNote && activeConfidence && calBadgeEl && calDetailEl) {
            renderCalibrationInsight({
                tone: 'neutral',
                label: 'Confidence Set: ' + (confLabels[activeConfidence] || activeConfidence),
                detail: 'Submit a due reassessment answer to measure your live calibration accuracy.'
            });
        }
    }

    if (confBar) {
        try {
            var savedConf = window.sessionStorage.getItem(CONF_KEY) || '';
            if (savedConf) setActiveConfidence(savedConf, false);
            var savedVerdictRaw = window.sessionStorage.getItem(CAL_KEY);
            if (savedVerdictRaw) {
                var savedVerdict = JSON.parse(savedVerdictRaw);
                if (savedVerdict && savedVerdict.label) {
                    renderCalibrationInsight(savedVerdict);
                }
            }
        } catch (e) {}

        confPills.forEach(function (pill) {
            pill.addEventListener('click', function () {
                setActiveConfidence(pill.getAttribute('data-confidence') || '', true);
            });
        });
    }

    function buildCalibrationVerdict(conf, passed) {
        if (passed) {
            if (conf === 'low' || conf === 'medium') {
                return {
                    tone: 'lucky',
                    label: 'Lucky Hit — Review Formula',
                    detail: (conf === 'low' ? 'Unsure guess' : '50-50 educated choice') + ' passed — quickly review the underlying formula so you own it under exam pressure.'
                };
            }
            return {
                tone: 'confirmed',
                label: 'Confirmed Mastery',
                detail: conf === 'high'
                    ? 'High confidence matched an independent pass — genuine retrieval mastery confirmed.'
                    : 'Independent pass recorded — tag confidence before submitting to sharpen calibration.'
            };
        }
        return {
            tone: 'blindspot',
            label: 'Blind Spot Caught',
            detail: conf === 'high'
                ? 'High confidence missed — dangerous illusion of competence caught safely before exam day.'
                : 'Blind spot surfaced — revise the concept & formula before this question reopens.'
        };
    }

    Array.prototype.forEach.call(document.querySelectorAll('.cnm-queue-choice'), function (btn) {
        btn.addEventListener('click', function () {
            var item = btn.closest('.cnm-queue-item');
            var id = item.getAttribute('data-reassessment-id');
            var lessonId = parseInt(item.getAttribute('data-lesson-id'), 10) || 0;
            var group = item.querySelectorAll('.cnm-queue-choice');
            var choiceId = btn.getAttribute('data-choice-id');
            var actionId = getCardActionId(item, choiceId);
            Array.prototype.forEach.call(group, function (b) { b.disabled = true; });
            fetch('/wp-json/cnm-dashboard/v1/reinforce/reassessments/' + encodeURIComponent(id) + '/answer', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    choice_id: choiceId,
                    action_id: actionId,
                    confidence_level: activeConfidence || 'unspecified'
                })
            }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
              .then(function (res) {
                  if (!res.ok) {
                      say((res.data && res.data.message) || 'Could not record your answer.', false);
                      Array.prototype.forEach.call(group, function (b) { b.disabled = false; });
                      return;
                  }
                  delete item.dataset.pendingActionId;
                  delete item.dataset.pendingChoiceId;
                  var passed = !!(res.data.result && (res.data.result.is_correct || res.data.result.status === 'passed'));
                  var verdict = buildCalibrationVerdict(activeConfidence, passed);
                  renderCalibrationInsight(verdict);
                  try { window.sessionStorage.setItem(CAL_KEY, JSON.stringify(verdict)); } catch (e) {}

                  // In-place resolution: update item state without reloading
                  item.setAttribute('data-status', passed ? 'passed' : 'failed');
                  item.setAttribute('data-due', '0');

                  var badge = item.querySelector('.cnm-drill-badge');
                  if (badge) {
                      badge.className = 'cnm-drill-badge ' + (passed ? 'cnm-queue-status-passed' : 'cnm-queue-status-failed');
                      badge.textContent = passed ? 'PASSED' : 'NEEDS REVISION';
                  }

                  var choicesWrap = item.querySelector('.cnm-queue-choices');
                  if (choicesWrap) {
                      choicesWrap.style.display = 'none';
                  }

                  var feedbackWrap = item.querySelector('.cnm-queue-inline-feedback');
                  if (!feedbackWrap) {
                      feedbackWrap = document.createElement('div');
                      feedbackWrap.className = 'cnm-queue-inline-feedback';
                      item.appendChild(feedbackWrap);
                  }

                  var explanationText = (res.data.result && res.data.result.explanation) ? String(res.data.result.explanation) : '';
                  var safeExplanationHtml = explanationText ? escapeHtml(explanationText) : '';
                  if (passed) {
                      item.classList.add('is-redeemed-flash');
                      basePassed = basePassed + 1;
                      try {
                          sessionStreak = sessionStreak + 1;
                          window.sessionStorage.setItem('cnm_reassess_streak', String(sessionStreak));
                      } catch (e) {}
                      if (streakEl) {
                          streakEl.textContent = '🔥 ' + basePassed + ' Redeemed · ' + sessionStreak + 'x Session Streak';
                      }
                      say('🏆 Mistake Redeemed! ' + verdict.label + ' — Passed independently; no mission was auto-completed.', true);

                      if (typeof window.cnmCelebrateWin === 'function') {
                          window.cnmCelebrateWin({
                              title: '+4 Marks Redeemed ✓',
                              subtext: 'Past mistake solved independently — loop closed!',
                              badge: 'REINFORCE',
                              tone: 'emerald'
                          });
                      }

                      feedbackWrap.innerHTML = '<div style="margin-top: 12px; padding: 12px; border-radius: 8px; background: rgba(52,211,153,0.12); border: 1px solid rgba(52,211,153,0.3); color: #34D399;">' +
                          '<strong>✓ Passed Independently!</strong>' +
                          (safeExplanationHtml ? '<div data-no-i18n="1" style="font-size: 13px; color: #F4F7FC; margin-top: 4px;">' + safeExplanationHtml + '</div>' : '') +
                      '</div>';
                  } else {
                      sessionStreak = 0;
                      try { window.sessionStorage.setItem('cnm_reassess_streak', '0'); } catch (e) {}
                      say('⚠️ ' + verdict.label + ' — Review the idea and try again when the question reopens.', false);

                      var lessonLinkHtml = lessonId > 0
                          ? '<div style="margin-top: 8px;"><a href="/dashboard/courses/lesson/' + lessonId + '" class="cnm-btn cnm-btn-sm" style="background: rgba(245,158,11,0.15); border: 1px solid rgba(245,158,11,0.3); color: #FCD34D;">📖 Revise Source Lesson →</a></div>'
                          : '';

                      feedbackWrap.innerHTML = '<div style="margin-top: 12px; padding: 12px; border-radius: 8px; background: rgba(239,68,68,0.12); border: 1px solid rgba(239,68,68,0.3); color: #F87171;">' +
                          '<strong>⚠️ Needs Revision</strong>' +
                          '<div data-no-i18n="1" style="font-size: 13px; color: #F4F7FC; margin-top: 4px;">' +
                              (safeExplanationHtml || 'Blind spot captured. Review the concept and formula before this question re-opens for your next spaced attempt.') +
                          '</div>' +
                          lessonLinkHtml +
                      '</div>';
                  }
                  if (typeof window.cnmRenderMath === 'function') {
                      window.cnmRenderMath(feedbackWrap);
                  }

                  // Link to next visible due question if available
                  var nextItem = null;
                  for (var k = 0; k < queueItems.length; k++) {
                      if (queueItems[k] !== item && queueItems[k].style.display !== 'none' && queueItems[k].querySelector('.cnm-queue-choice:not(:disabled)')) {
                          nextItem = queueItems[k];
                          break;
                      }
                  }
                  if (nextItem) {
                      var nextBtn = document.createElement('button');
                      nextBtn.type = 'button';
                      nextBtn.className = 'cnm-btn cnm-btn-primary cnm-btn-sm';
                      nextBtn.style.marginTop = '10px';
                      nextBtn.textContent = 'Next Question →';
                      nextBtn.addEventListener('click', function () {
                          nextItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                          var fc = nextItem.querySelector('.cnm-queue-choice:not(:disabled)');
                          if (fc) fc.focus();
                      });
                      feedbackWrap.appendChild(nextBtn);
                  }

                  // Update counts
                  var dueEl = document.getElementById('cnm-queue-due');
                  if (dueEl) {
                      var dVal = parseInt(dueEl.textContent, 10) || 0;
                      dueEl.textContent = String(Math.max(0, dVal - 1));
                  }
                  if (passed) {
                      var passedEl = document.getElementById('cnm-queue-passed');
                      if (passedEl) {
                          var pVal = parseInt(passedEl.textContent, 10) || 0;
                          passedEl.textContent = String(pVal + 1);
                      }
                  }
              })
              .catch(function () {
                  say('Network error. Please retry.', false);
                  Array.prototype.forEach.call(group, function (b) { b.disabled = false; });
              });
        });
    });
})();
</script>
<?php endif; ?>
