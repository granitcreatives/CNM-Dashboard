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
            <div class="cnm-unentitled-actions cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-justify-center cnm-u-mt-4">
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
                    <p class="cnm-fs-md cnm-u-color-muted cnm-mt-2 cnm-mb-4">Solving 1 past mistake independently locks in +4 recoverable marks in ~2 minutes.</p>

                    <div class="cnm-warmup-actions">
                        <button type="button" class="cnm-btn cnm-btn-primary cnm-u-minh-44 cnm-u-font-bold" id="cnmBtnReassessWarmup" data-target-id="<?php echo (int) ($firstWarmupItem['id'] ?? 0); ?>">
                            Start 1-Question Warm-Up (+4 Marks) →
                        </button>
                    </div>
                </div>

                <?php if (count($items) > 5): ?>
                    <div class="cnm-batch-cap-container cnm-mt-3 cnm-mb-4 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-flex-wrap cnm-gap-2">
                        <div class="cnm-batch-cap-info">
                            <span class="cnm-fs-md cnm-text-muted">Backlog Shield Active: You have <?php echo count($items); ?> queued items. Avoid overwhelm with Top-5 focus.</span>
                        </div>
                        <button type="button" class="cnm-btn cnm-btn-outline cnm-u-minh-44 cnm-fs-md cnm-px-4" id="cnmReassessBatchCapToggle" data-capped="1">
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

<script type="application/json" id="cnmReinforceQueueCfgJson"><?php echo wp_json_encode([
    'disabled'    => !($hasAccess && !$unavailable && !$isParentView),
    'nonce'       => wp_create_nonce('wp_rest'),
    'passedCount' => (int) $passedCount,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/reinforce-widgets.js', 'cnm-reinforce-widgets-js', [], false, true); ?>
