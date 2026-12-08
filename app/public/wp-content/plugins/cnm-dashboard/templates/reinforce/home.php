<?php
/**
 * Template: REINFORCE Practice Home
 *
 * Route: /dashboard/reinforce
 * Displays student practice stats, source-backed suggested next action,
 * in-progress sets, and published practice sets by subject.
 *
 * Conforms to:
 * - Shared Navy/Inter/Gold/Teal design system
 * - >= 44x44px touch targets on all interactive controls
 * - Responsive 1440x900, 390x844, and 320px with zero horizontal scroll
 */

if (!defined('ABSPATH')) {
    exit;
}

$hasAccess = !empty($has_access);
$student = $student ?? ['name' => 'Student', 'target_exam' => 'JEE'];
$stats = $stats ?? [];
$suggestedAction = $suggested_action ?? null;
$continueSets = $continue_sets ?? [];
$publishedSets = $published_sets ?? [];
$setsBySubject = $sets_by_subject ?? [];
$isParentView = !empty($is_parent_view);
$isError = !empty($error_state);
$returnTo = $return_to ?? '';
$returnToUrl = $return_to_url ?? '';
$returnToLabel = $return_to_label ?? '';

$pulseSnapshot = null;
$pulseStudentId = (int) ($student['id'] ?? ($studentId ?? 0));
if ($hasAccess && $pulseStudentId > 0 && class_exists(\CNM\Dashboard\App\Services\Intelligence\StudentPulseService::class)) {
    try {
        $pulseSvc = function_exists('cnm_app')
            ? cnm_app(\CNM\Dashboard\App\Services\Intelligence\StudentPulseService::class)
            : new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
        $pulseSnapshot = $pulseSvc->getPulseSnapshot($pulseStudentId);
    } catch (\Throwable $e) {
        $pulseSnapshot = null;
    }
}

$buildScopeQuery = static function (array $more = []) use ($returnTo, $isParentView, $student): string {
    $params = [];
    if ($returnTo !== '') {
        $params['return_to'] = $returnTo;
    }
    if ($isParentView && !empty($student['id'])) {
        $params['student_id'] = (int) $student['id'];
    }
    $merged = array_merge($params, $more);
    return empty($merged) ? '' : '?' . http_build_query($merged);
};
?>

<div class="cnm-reinforce-container" id="cnmReinforceHome">
    <!-- Top Announcement / Parent Notice -->
    <?php if ($isParentView): ?>
        <div class="cnm-reinforce-banner cnm-parent-notice-banner" id="cnmParentNotice">
            <span class="cnm-banner-icon" aria-hidden="true">👁️</span>
            <div class="cnm-banner-text">
                <strong>Parent Observer Mode</strong>: You are viewing this student's practice summary and curriculum progress in read-only mode.
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isParentView && (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')): ?>
        <?php echo cnm_render_pro_upgrade_gate_html(['program' => 'reinforce', 'is_readonly_banner' => true]); ?>
    <?php endif; ?>

    <!-- Return Context Navigation Bar -->
    <?php if (!empty($returnToUrl)): ?>
        <div class="cnm-return-context-bar" id="cnm-return-context-bar">
            <a href="<?php echo esc_url($returnToUrl); ?>" class="cnm-btn cnm-btn-outline cnm-btn-back" id="cnm-btn-return-context">
                <span aria-hidden="true">←</span>
                <span>Back to <?php echo esc_html($returnToLabel ?: 'Previous Screen'); ?></span>
            </a>
        </div>
    <?php endif; ?>

    <?php if (!$hasAccess): ?>
        <!-- Unentitled State -->
        <div class="cnm-reinforce-unentitled-card" id="cnm-reinforce-unentitled-card">
            <div class="cnm-unentitled-badge">REINFORCE PROGRAMME</div>
            <div class="cnm-unentitled-actions" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:16px;">
                <?php $rfTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTrial['can_start_trial'])): ?>
                    <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="reinforce_gate">Start 7-Day Free Trial</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=reinforce_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REINFORCE Pro &rarr;</a>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare All Plans</a>
            </div>
            <h1 class="cnm-unentitled-title">Problem Solving Dexterity &amp; Practice</h1>
            <p class="cnm-unentitled-desc">
                REINFORCE provides animated problem-solving walkthroughs, graded practice sets, timed drills, and mistake reassessments designed to build competitive examination dexterity.
            </p>
            <div class="cnm-unentitled-notice">
                <span class="cnm-notice-icon">🔒</span>
                <span>Your account currently does not have an active REINFORCE entitlement. Please contact your mentor or admissions advisor to activate problem-solving practice access.</span>
            </div>
            <div class="cnm-unentitled-actions">
                <a href="<?php echo esc_url(site_url('/dashboard#programs')); ?>" class="cnm-btn cnm-btn-primary" id="cnm-btn-view-programs">
                    View Enrolled Programmes
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn cnm-btn-secondary" id="cnm-btn-return-reconnect">
                    Return to RECONNECT Concepts
                </a>
            </div>
        </div>
    <?php else: ?>

        <!-- Hero Header -->
        <div class="cnm-reinforce-hero">
            <div class="cnm-hero-main">
                <div class="cnm-hero-tag">
                    <span class="cnm-tag-pill cnm-tag-teal">REINFORCE</span>
                    <span class="cnm-tag-exam"><?php echo esc_html($student['target_exam'] ?? 'JEE'); ?> SPRINT</span>
                </div>
                <h1 class="cnm-hero-title" data-cnm-lex="reinforce.hero.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.hero.title', (int) $pulseStudentId, 'Practice Questions') : 'Practice & Problem Solving'); ?></h1>
                <p class="cnm-hero-subtitle" data-cnm-lex="reinforce.hero.sub">
                    <?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.hero.sub', (int) $pulseStudentId, 'Build accuracy by solving questions topic by topic.') : 'Move from passive study to active mastery through structured method, deliberate practice, and accuracy techniques.'); ?>
                </p>
            </div>
            <div class="cnm-hero-actions">
                <?php
                $mapUrlParams = [];
                if (!empty($returnTo)) {
                    $mapUrlParams['return_to'] = $returnTo;
                }
                if ($isParentView && !empty($student['id'])) {
                    $mapUrlParams['student_id'] = (int) $student['id'];
                }
                $mapUrl = site_url('/dashboard/reinforce/map') . (!empty($mapUrlParams) ? '?' . http_build_query($mapUrlParams) : '');
                ?>
                <a href="<?php echo esc_url($mapUrl); ?>" class="cnm-btn cnm-btn-outline" id="cnm-btn-view-topic-map">
                    <span class="cnm-btn-icon" aria-hidden="true">🗺️</span>
                    <span>Topic &amp; Practice Map</span>
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts') . $buildScopeQuery()); ?>" class="cnm-btn cnm-btn-outline" id="cnm-btn-view-execution-doubts" style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
                    <span>Ask Execution Doubt &rarr;</span>
                </a>
            </div>
        </div>

        <?php
        $effectiveSuggestedAction = $suggestedAction ?: [
            'title' => 'Diagnostic Practice & Calibration',
            'subject_name' => 'Curriculum Practice',
            'chapter_name' => 'High-Yield Reassessment',
            'reason_badge' => 'Recommended',
            'reason' => 'Highest mark-recovery ROI based on your curriculum & reassessment queue.',
            'total_questions' => 10,
            'url' => site_url('/dashboard/reinforce/drills') . $buildScopeQuery(),
            'cta_label' => 'Start Practice Set',
        ];
        ?>

        <!-- 1. Suggested Next Action (#1 Next Step Hero Card with Dual Justification Strip) -->
        <section class="cnm-reinforce-suggested-section" id="cnm-reinforce-suggested-action" aria-label="Suggested Next Practice" style="margin-bottom: 24px;">
            <div class="cnm-suggested-card" id="cnmSuggestedActionCard">
                <div class="cnm-suggested-header">
                    <div class="cnm-suggested-badge">
                        <span class="cnm-spark-icon" aria-hidden="true">⚡</span>
                        <span>YOUR #1 PRACTICE STEP RIGHT NOW</span>
                    </div>
                    <span class="cnm-suggested-reason-pill">
                        <?php echo esc_html($effectiveSuggestedAction['reason_badge'] ?? 'Recommended'); ?>
                    </span>
                </div>

                <div class="cnm-suggested-body">
                    <div class="cnm-suggested-info">
                        <span class="cnm-suggested-sub"><?php echo esc_html($effectiveSuggestedAction['subject_name'] ?? ''); ?> · <?php echo esc_html($effectiveSuggestedAction['chapter_name'] ?? ''); ?></span>
                        <h2 class="cnm-suggested-title"><?php echo esc_html($effectiveSuggestedAction['title'] ?? ''); ?></h2>
                        <p class="cnm-suggested-rationale">
                            <?php echo esc_html($effectiveSuggestedAction['reason'] ?? 'Recommended next practice set based on your curriculum pace.'); ?>
                        </p>
                        <div class="cnm-suggested-meta">
                            <span class="cnm-meta-item">📝 <?php echo (int) ($effectiveSuggestedAction['total_questions'] ?? 0); ?> Questions</span>
                            <span class="cnm-meta-item">⏱️ ~<?php echo max(10, (int) ($effectiveSuggestedAction['total_questions'] ?? 5) * 2); ?> mins</span>
                        </div>
                    </div>

                    <p style="font-size: 13.5px; color: #94A3B8; margin: 0 0 14px;"><?php echo esc_html($effectiveSuggestedAction['reason'] ?? 'Focused practice set based on your curriculum pace.'); ?></p>

                    <div class="cnm-suggested-cta">
                        <?php if ($isParentView): ?>
                            <span class="cnm-badge-observer" id="cnm-observer-suggested">Observer Mode (Read-Only)</span>
                        <?php else: ?>
                            <a href="<?php echo esc_url($effectiveSuggestedAction['url'] ?? '#'); ?>" class="cnm-btn cnm-btn-primary cnm-btn-lg" id="cnm-btn-start-suggested-action">
                                <span><?php echo esc_html($effectiveSuggestedAction['cta_label'] ?? 'Start Practice Set'); ?></span>
                                <span class="cnm-cta-arrow" aria-hidden="true">→</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <?php
        $rfSetsCompleted = max(0, (int) ($stats['sets_completed'] ?? 0));
        $rfTotalSets = max(0, (int) ($stats['total_sets_available'] ?? 0));
        $rfSetsRemaining = max(0, $rfTotalSets - $rfSetsCompleted);
        $rfReassessDue = max(0, (int) ($stats['reassessments_pending'] ?? 0));
        $rfQuestionsAttempted = max(0, (int) ($stats['questions_attempted'] ?? 0));
        $rfAccuracyPct = round(max(0.0, min(100.0, (float) ($stats['accuracy_percentage'] ?? 0.0))), 1);
        $rfCompletionPct = $rfTotalSets > 0 ? min(100, (int) round(($rfSetsCompleted / $rfTotalSets) * 100)) : 0;

        $rfAccSublabel = $rfQuestionsAttempted === 0
            ? 'Ready to calibrate'
            : ($rfAccuracyPct >= 80.0 ? 'Sharp Precision' : ($rfAccuracyPct >= 60.0 ? 'Steady Climbing' : 'Calibrating Accuracy'));
        $rfAccAccent = $rfAccuracyPct >= 75.0 ? 'emerald' : ($rfAccuracyPct >= 50.0 ? 'gold' : 'cyan');

        $rfGaugePayload = [
            'value'    => $rfAccuracyPct,
            'max'      => 100,
            'label'    => 'First-Try Accuracy',
            'sublabel' => $rfAccSublabel,
            'unit'     => '%',
            'accent'   => $rfAccAccent,
        ];
        $rfGaugeJson = wp_json_encode($rfGaugePayload);
        if (!is_string($rfGaugeJson) || $rfGaugeJson === '') {
            $rfGaugeJson = '{"value":0,"max":100,"label":"First-Try Accuracy","sublabel":"Ready to calibrate","unit":"%","accent":"cyan"}';
        }

        $rfDonutSlices = ($rfSetsCompleted + $rfSetsRemaining + $rfReassessDue) > 0
            ? [
                ['label' => 'Solved', 'value' => $rfSetsCompleted, 'color' => '#34D399'],
                ['label' => 'Remaining', 'value' => $rfSetsRemaining, 'color' => '#38BDF8'],
                ['label' => 'Reassess Due', 'value' => $rfReassessDue, 'color' => '#F59E0B'],
            ]
            : [
                ['label' => 'Solved', 'value' => 0, 'color' => '#34D399'],
                ['label' => 'Queued Sets', 'value' => 1, 'color' => '#38BDF8'],
            ];
        $rfDonutPayload = [
            'centerValue' => $rfTotalSets > 0 ? ($rfSetsCompleted . '/' . $rfTotalSets) : (string) $rfSetsCompleted,
            'centerLabel' => 'Sets Solved',
            'slices'      => $rfDonutSlices,
        ];
        $rfDonutJson = wp_json_encode($rfDonutPayload);
        if (!is_string($rfDonutJson) || $rfDonutJson === '') {
            $rfDonutJson = '{"centerValue":"0","centerLabel":"Sets Solved","slices":[{"label":"Queued Sets","value":1,"color":"#38BDF8"}]}';
        }

        $rfEnergyPayload = [
            'value'    => $rfCompletionPct,
            'max'      => 100,
            'segments' => 12,
            'label'    => 'Arena Execution Charge',
            'unit'     => '%',
            'accent'   => $rfCompletionPct >= 75 ? 'emerald' : 'gold',
        ];
        $rfEnergyJson = wp_json_encode($rfEnergyPayload);
        if (!is_string($rfEnergyJson) || $rfEnergyJson === '') {
            $rfEnergyJson = '{"value":0,"max":100,"segments":12,"label":"Arena Execution Charge","unit":"%","accent":"gold"}';
        }
        ?>

        <!-- Training Arena Gamified Visual Deck (Strictly Gamified Mode Only) -->
        <section id="cnmTrainingArenaCharts" class="cnm-gchart-grid cnm-gchart-grid--3 cnm-gamified-only" aria-label="Training Arena Visual Telemetry" style="margin-bottom: 20px;">
            <div class="cnm-gchart-card">
                <div class="cnm-gchart-head">
                    <span class="cnm-gchart-eyebrow">ACCURACY SPEEDOMETER</span>
                    <span class="cnm-gchart-badge"><?php echo esc_html($rfQuestionsAttempted . ' Qs Attempted'); ?></span>
                </div>
                <div class="cnm-gchart-mount"
                     data-cnm-chart="radial-gauge"
                     data-cnm-chart-data="<?php echo esc_attr($rfGaugeJson); ?>">
                </div>
            </div>
            <div class="cnm-gchart-card">
                <div class="cnm-gchart-head">
                    <span class="cnm-gchart-eyebrow">PRACTICE MASTERY DONUT</span>
                    <span class="cnm-gchart-badge"><?php echo esc_html($rfReassessDue > 0 ? ($rfReassessDue . ' Reassess Due') : ($rfSetsRemaining . ' Remaining')); ?></span>
                </div>
                <div class="cnm-gchart-mount"
                     data-cnm-chart="donut-ring"
                     data-cnm-chart-data="<?php echo esc_attr($rfDonutJson); ?>">
                </div>
            </div>
            <div class="cnm-gchart-card">
                <div class="cnm-gchart-head">
                    <span class="cnm-gchart-eyebrow">ARENA EXECUTION ENERGY</span>
                    <span class="cnm-gchart-badge"><?php echo esc_html($rfSetsCompleted . ' / ' . $rfTotalSets . ' Sets'); ?></span>
                </div>
                <div class="cnm-gchart-mount"
                     data-cnm-chart="segmented-xp-bar"
                     data-cnm-chart-data="<?php echo esc_attr($rfEnergyJson); ?>">
                </div>
                <p class="cnm-gchart-sub" style="margin: 8px 0 0; font-size: 12px; opacity: 0.82;">
                    <?php echo esc_html($rfReassessDue > 0 ? ('Clear ' . $rfReassessDue . ' reassessment ' . ($rfReassessDue === 1 ? 'item' : 'items') . ' for bonus mastery XP.') : 'Solve graded sets to charge your arena execution meter.'); ?>
                </p>
            </div>
        </section>

        <!-- Stats Overview Bar -->
        <section class="cnm-reinforce-stats-bar" aria-label="Practice Statistics">
            <div class="cnm-stat-card">
                <span class="cnm-stat-label">Practice Sets Solved</span>
                <span class="cnm-stat-val" id="cnm-stat-sets-completed">
                    <?php echo (int) ($stats['sets_completed'] ?? 0); ?>
                    <span class="cnm-stat-denom">/ <?php echo (int) ($stats['total_sets_available'] ?? 0); ?></span>
                </span>
            </div>
            <div class="cnm-stat-card">
                <span class="cnm-stat-label">Questions Attempted</span>
                <span class="cnm-stat-val" id="cnm-stat-questions-attempted">
                    <?php echo (int) ($stats['questions_attempted'] ?? 0); ?>
                </span>
            </div>
            <div class="cnm-stat-card">
                <span class="cnm-stat-label">First-Attempt Accuracy</span>
                <span class="cnm-stat-val cnm-stat-accuracy" id="cnm-stat-accuracy">
                    <?php echo esc_html(number_format((float) ($stats['accuracy_percentage'] ?? 0.0), 1)); ?>%
                </span>
            </div>
            <div class="cnm-stat-card <?php echo !empty($stats['reassessments_pending']) ? 'cnm-stat-card-alert' : ''; ?>">
                <span class="cnm-stat-label">Mistakes in Reassessment</span>
                <span class="cnm-stat-val" id="cnm-stat-reassessments">
                    <?php echo (int) ($stats['reassessments_pending'] ?? 0); ?>
                </span>
            </div>
        </section>

        <?php
        $drillsUrl = site_url('/dashboard/reinforce/drills') . $buildScopeQuery();
        $recoverUrl = site_url(((int) ($stats['reassessments_pending'] ?? 0) > 0) ? '/dashboard/reinforce/reassessments' : '/dashboard/refocus/mock-autopsy') . $buildScopeQuery();
        $resourcesUrl = site_url('/dashboard/reinforce/resources') . $buildScopeQuery();
        ?>

        <!-- 2. Continue In-Progress Practice (rendered even if pulseSnapshot is unavailable) -->
        <?php if (!empty($continueSets)): ?>
            <section class="cnm-reinforce-section" id="cnm-reinforce-continue-section" aria-label="Continue Practice" style="margin-bottom: 24px;">
                <div class="cnm-section-header">
                    <h2 class="cnm-section-title">Continue Practice</h2>
                    <span class="cnm-section-count"><?php echo count($continueSets); ?> In Progress</span>
                </div>
                <div class="cnm-practice-grid">
                    <?php foreach ($continueSets as $cs): ?>
                        <div class="cnm-practice-card cnm-card-in-progress" id="cnm-continue-card-<?php echo (int) $cs['lesson_id']; ?>">
                            <div class="cnm-card-top">
                                <span class="cnm-card-subject"><?php echo esc_html($cs['subject_name']); ?></span>
                                <span class="cnm-card-status-pill cnm-status-progress">Attempt #<?php echo (int) $cs['attempt_number']; ?></span>
                            </div>
                            <h3 class="cnm-card-title"><?php echo esc_html($cs['title']); ?></h3>
                            <div class="cnm-card-sub"><?php echo esc_html($cs['chapter_name']); ?></div>
                            <div class="cnm-card-meta">
                                <span>📝 <?php echo (int) $cs['total_questions']; ?> Questions</span>
                                <span>⭐ Current: <?php echo (int) $cs['score']; ?> correct</span>
                            </div>
                            <div class="cnm-card-action">
                                <?php if ($isParentView): ?>
                                    <span class="cnm-badge-observer">In Progress (Observer)</span>
                                <?php else: ?>
                                    <a href="<?php echo esc_url($cs['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-primary" id="cnm-btn-continue-<?php echo (int) $cs['lesson_id']; ?>">
                                        Resume Set →
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Progressive Disclosure Drawer 1: Telemetry, Speed-Lab & Battle Matrix -->
        <div class="cnm-progressive-drawer" id="cnmReinforceTelemetryDrawer" data-drawer-id="cnmReinforceTelemetryDrawer">
            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmReinforceTelemetryDrawer">
                <span class="cnm-progressive-drawer__toggle-label">⚡ Speed-Lab Telemetry, Error DNA &amp; 3-Subject Readiness Matrix</span>
                <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
            </button>
            <div class="cnm-progressive-drawer__body">

                <!-- Quick Program Jump Navigation -->
                <div class="cnm-reinforce-quick-nav" style="display: flex; gap: 10px; margin-bottom: 20px; flex-wrap: wrap;">
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm" style="display: inline-flex; align-items: center; gap: 6px;">
                        🗺️ Topic &amp; Practice Map
                    </a>
                    <a href="<?php echo esc_url($drillsUrl); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm" style="display: inline-flex; align-items: center; gap: 6px;">
                        ⚡ Timed Sectional Drills
                    </a>
                    <a href="<?php echo esc_url($resourcesUrl); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm" style="display: inline-flex; align-items: center; gap: 6px;">
                        📖 Cheat-Sheet &amp; Formula Vault
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts') . $buildScopeQuery()); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm" style="display: inline-flex; align-items: center; gap: 6px;">
                        💬 Execution Doubts
                    </a>
                    <a href="<?php echo esc_url($recoverUrl); ?>" class="cnm-btn cnm-btn-secondary cnm-btn-sm" style="display: inline-flex; align-items: center; gap: 6px;">
                        🎯 Mistake Redemption Arena
                    </a>
                </div>

        <?php if (is_array($pulseSnapshot)): ?>
            <?php
            $sv = $pulseSnapshot['solving_velocity'] ?? [];
            $dna = $pulseSnapshot['error_dna'] ?? [];
            $dnaItems = is_array($dna['items'] ?? null) ? $dna['items'] : [];
            $chapters = is_array($pulseSnapshot['chapter_mastery'] ?? null) ? $pulseSnapshot['chapter_mastery'] : [];
            $weakLink = $pulseSnapshot['weakest_link'] ?? null;
            $xpBoost = $pulseSnapshot['xp_boost'] ?? [];
            $unlockMarks = (int) ($pulseSnapshot['unlockable_marks'] ?? 0);
            $benchSec = (int) ($sv['benchmark_seconds'] ?? 90);
            $avgSec = $sv['avg_seconds_per_q'] ?? null;
            $hasTiming = !empty($sv['has_timing_data']) && $avgSec !== null;
            $velAccuracy = (float) ($sv['accuracy_pct'] ?? ($stats['accuracy_percentage'] ?? 0.0));
            $velPctBar = $hasTiming ? min(100, max(12, (int) round(($benchSec / max(1, (int) $avgSec)) * 75))) : 0;
            $paceStatus = (string) ($sv['pace_status'] ?? 'calibrating');
            $comboStreak = (int) ($sv['active_combo_streak'] ?? 0);
            $blitzTarget = $weakLink ?: ($pulseSnapshot['smart_next_move'] ?? null);
            $scopeSuffix = $buildScopeQuery();
            $scopeTrimmed = ltrim($scopeSuffix, '?');
            $blitzUrl = '';
            if (is_array($blitzTarget) && !empty($blitzTarget['url'])) {
                $rawUrl = (string) $blitzTarget['url'];
                if ($scopeTrimmed !== '') {
                    $blitzUrl = $rawUrl . (strpos($rawUrl, '?') === false ? '?' : '&') . $scopeTrimmed;
                } else {
                    $blitzUrl = $rawUrl;
                }
            }
            ?>

            <!-- 3. Futuristic Speed-Lab Intelligence Deck -->
            <section class="cnm-speed-lab-deck" id="cnmSpeedLabDeck" aria-label="REINFORCE Speed-Lab Telemetry">
                <div class="cnm-speed-lab-top">
                    <div class="cnm-speed-lab-title-group">
                        <span class="cnm-sl-badge">⚡ PRACTICE SPEED &amp; ACCURACY</span>
                        <h2 class="cnm-sl-heading">Velocity, Error DNA &amp; Weakest-Link Radar</h2>
                    </div>
                    <div class="cnm-sl-hud-pills">
                        <span class="cnm-sl-pill cnm-sl-pill-combo" id="cnmHomeComboPill">
                            🔥 <strong><?php echo (int) $comboStreak; ?>x</strong> Combo
                        </span>
                        <a href="<?php echo esc_url($recoverUrl); ?>" class="cnm-sl-pill cnm-sl-pill-marks" id="cnmHomeRecoverPill">
                            💎 +<?php echo (int) $unlockMarks; ?> Marks Recoverable
                        </a>
                        <span class="cnm-sl-pill cnm-sl-pill-xp">
                            ⚡ LVL <?php echo (int) ($xpBoost['current_level'] ?? 1); ?> · <?php echo esc_html((string) ($xpBoost['multiplier_label'] ?? '1.0x')); ?>
                        </span>
                    </div>
                </div>

                <!-- 1. Speed-vs-Accuracy Telemetry Bar -->
                <div class="cnm-sl-telemetry-bar" id="cnmSpeedAccuracyBar">
                    <div class="cnm-sl-metric-block">
                        <div class="cnm-sl-metric-head">
                            <span class="cnm-sl-metric-label">Solving Velocity</span>
                            <span class="cnm-sl-status-chip cnm-sl-pace-<?php echo esc_attr($paceStatus); ?>">
                                <?php echo esc_html((string) ($sv['pace_label'] ?? 'Calibrating Pace')); ?>
                            </span>
                        </div>
                        <div class="cnm-sl-metric-val-row">
                            <strong><?php echo $hasTiming ? esc_html((string) $avgSec . 's / Q') : 'Calibrating'; ?></strong>
                            <span class="cnm-sl-target-note">Target ≤ <?php echo (int) $benchSec; ?>s / Q</span>
                        </div>
                        <div class="cnm-sl-track" aria-hidden="true">
                            <div class="cnm-sl-fill cnm-sl-fill-speed cnm-sl-pace-<?php echo esc_attr($paceStatus); ?>" style="width: <?php echo (int) $velPctBar; ?>%;"></div>
                        </div>
                    </div>

                    <div class="cnm-sl-metric-block">
                        <div class="cnm-sl-metric-head">
                            <span class="cnm-sl-metric-label">Independent Accuracy</span>
                            <span class="cnm-sl-target-note">
                                <?php echo (int) ($sv['questions_correct'] ?? 0); ?> / <?php echo (int) ($sv['questions_solved'] ?? 0); ?> Qs
                            </span>
                        </div>
                        <div class="cnm-sl-metric-val-row">
                            <strong><?php echo esc_html(number_format($velAccuracy, 1)); ?>%</strong>
                            <span class="cnm-sl-target-note"><?php echo !empty($sv['has_accuracy_data']) ? 'First-attempt verified' : 'Solve 1 set to calibrate'; ?></span>
                        </div>
                        <div class="cnm-sl-track" aria-hidden="true">
                            <div class="cnm-sl-fill cnm-sl-fill-acc" style="width: <?php echo min(100, max(0, (int) round($velAccuracy))); ?>%;"></div>
                        </div>
                    </div>
                </div>

                <!-- 2. Error DNA Breakdown Pills -->
                <div class="cnm-sl-dna-panel" id="cnmErrorDnaPills">
                    <div class="cnm-sl-panel-head">
                        <span class="cnm-sl-metric-label">Error DNA Breakdown</span>
                        <span class="cnm-sl-target-note">
                            <?php if (!empty($dna['dominant_label']) && (int) ($dna['total'] ?? 0) > 0): ?>
                                Dominant Leak: <strong><?php echo esc_html((string) $dna['dominant_label']); ?></strong> (<?php echo (int) ($dna['total'] ?? 0); ?> logged)
                            <?php else: ?>
                                Tap Error DNA pills on practice feedback to calibrate your mistake profile
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="cnm-sl-dna-grid">
                        <?php foreach ($dnaItems as $dItem): ?>
                            <?php $isDom = !empty($dna['dominant']) && $dna['dominant'] === ($dItem['key'] ?? ''); ?>
                            <div class="cnm-sl-dna-pill cnm-dna-tone-<?php echo esc_attr((string) ($dItem['tone'] ?? 'purple')); ?> <?php echo $isDom ? 'is-dominant' : ''; ?>"
                                 data-dna-key="<?php echo esc_attr((string) ($dItem['key'] ?? '')); ?>">
                                <div class="cnm-sl-dna-pill-top">
                                    <span class="cnm-sl-dna-name"><?php echo esc_html((string) ($dItem['icon'] ?? '') . ' ' . (string) ($dItem['label'] ?? '')); ?></span>
                                    <span class="cnm-sl-dna-count"><?php echo (int) ($dItem['count'] ?? 0); ?></span>
                                </div>
                                <div class="cnm-sl-dna-mini-bar" aria-hidden="true">
                                    <span style="width: <?php echo min(100, max(0, (int) round((float) ($dItem['pct'] ?? 0)))); ?>%;"></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- 3. Chapter Mastery Heatmap + 1-Click Weakest-Link Blitz -->
                <div class="cnm-sl-split-grid">
                    <div class="cnm-sl-heatmap-panel" id="cnmChapterMasteryHeatmap">
                        <div class="cnm-sl-panel-head">
                            <span class="cnm-sl-metric-label">Chapter Mastery Heatmap</span>
                            <span class="cnm-sl-legend-row">
                                <span class="cnm-hm-dot cnm-hm-mastered"></span>≥75%
                                <span class="cnm-hm-dot cnm-hm-building"></span>45–74%
                                <span class="cnm-hm-dot cnm-hm-weak"></span>&lt;45%
                                <span class="cnm-hm-dot cnm-hm-untested"></span>New
                            </span>
                        </div>
                        <?php if (empty($chapters)): ?>
                            <p class="cnm-sl-empty-note">Chapter heatmap populates as REINFORCE practice modules become active.</p>
                        <?php else: ?>
                            <div class="cnm-sl-chapter-grid">
                                <?php foreach (array_slice($chapters, 0, 12) as $chNode): ?>
                                    <?php
                                    $chStatus = (string) ($chNode['status'] ?? 'untested');
                                    $chAcc = $chNode['accuracy_pct'];
                                    $chHref = (string) ($chNode['url'] ?? '') . $buildScopeQuery();
                                    $chAria = sprintf(
                                        '%s (%s): %s',
                                        (string) ($chNode['title'] ?? ''),
                                        (string) ($chNode['subject_name'] ?? ''),
                                        $chAcc !== null ? ($chAcc . '% mastery') : ucwords(str_replace('_', ' ', $chStatus))
                                    );
                                    ?>
                                    <?php if ($isParentView): ?>
                                        <button type="button"
                                                class="cnm-sl-chapter-tile cnm-hm-<?php echo esc_attr($chStatus); ?>"
                                                data-ch-title="<?php echo esc_attr((string) ($chNode['title'] ?? '')); ?>"
                                                data-ch-meta="<?php echo esc_attr($chAria); ?>"
                                                aria-label="<?php echo esc_attr($chAria); ?>">
                                            <span class="cnm-sl-ch-subj"><?php echo esc_html((string) ($chNode['subject_name'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-name"><?php echo esc_html((string) ($chNode['chapter_name'] ?? $chNode['title'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-score"><?php echo $chAcc !== null ? esc_html((string) $chAcc . '%') : esc_html(ucwords(str_replace('_', ' ', $chStatus))); ?></span>
                                        </button>
                                    <?php else: ?>
                                        <a href="<?php echo esc_url($chHref); ?>"
                                           class="cnm-sl-chapter-tile cnm-hm-<?php echo esc_attr($chStatus); ?>"
                                           data-ch-title="<?php echo esc_attr((string) ($chNode['title'] ?? '')); ?>"
                                           data-ch-meta="<?php echo esc_attr($chAria); ?>"
                                           aria-label="<?php echo esc_attr($chAria); ?>">
                                            <span class="cnm-sl-ch-subj"><?php echo esc_html((string) ($chNode['subject_name'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-name"><?php echo esc_html((string) ($chNode['chapter_name'] ?? $chNode['title'] ?? '')); ?></span>
                                            <span class="cnm-sl-ch-score"><?php echo $chAcc !== null ? esc_html((string) $chAcc . '%') : esc_html(ucwords(str_replace('_', ' ', $chStatus))); ?></span>
                                        </a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                            <div class="cnm-sl-heatmap-focus" id="cnmHomeHeatmapFocus">Hover or tap any chapter tile to inspect mastery &amp; jump directly into practice.</div>
                        <?php endif; ?>
                    </div>

                    <div class="cnm-sl-blitz-card" id="cnmWeakestLinkBlitz">
                        <span class="cnm-sl-blitz-eyebrow">🎯 1-CLICK WEAKEST-LINK BLITZ</span>
                        <h3 class="cnm-sl-blitz-title">
                            <?php echo esc_html((string) ($blitzTarget['title'] ?? 'Target Weakest Chapter')); ?>
                        </h3>
                        <p class="cnm-sl-blitz-reason">
                            <?php echo esc_html((string) ($blitzTarget['reason'] ?? 'Eliminate your highest-leak topic with focused timed practice.')); ?>
                        </p>
                        <div class="cnm-sl-blitz-actions">
                            <?php if ($isParentView): ?>
                                <span class="cnm-badge-observer">Observer Mode (Read-Only)</span>
                            <?php else: ?>
                                <?php if ($blitzUrl !== ''): ?>
                                    <a href="<?php echo esc_url($blitzUrl); ?>" class="cnm-btn cnm-btn-primary" id="cnmBtnWeakestBlitz">
                                        ⚡ Launch Weakest-Link Blitz →
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url($drillsUrl); ?>" class="cnm-btn cnm-btn-outline" id="cnmBtnOpenSpeedDrills">
                                    ⏱️ Timed Speed Drills
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php
        // 3-Subject Battle-Readiness Comparison Matrix
        $battleNormalizeSubject = static function (?string $raw): string {
            $val = strtolower(trim((string) $raw));
            if ($val === '') {
                return '';
            }
            if (strpos($val, 'phys') !== false) {
                return 'physics';
            }
            if (strpos($val, 'chem') !== false) {
                return 'chemistry';
            }
            if (strpos($val, 'bio') !== false || strpos($val, 'botan') !== false || strpos($val, 'zoolog') !== false) {
                return 'biology';
            }
            if (strpos($val, 'math') !== false) {
                return 'mathematics';
            }
            return '';
        };

        $battleExamRaw = strtoupper(trim((string) ($student['target_exam'] ?? ($pulseSnapshot['dream_target']['exam_stream'] ?? 'JEE'))));
        $battleIsNeet = stripos($battleExamRaw, 'NEET') !== false;
        $battleLessonSubject = [];
        $battleSetsCount = ['physics' => 0, 'chemistry' => 0, 'mathematics' => 0, 'biology' => 0];
        foreach ($publishedSets as $bSet) {
            $bLid = (int) ($bSet['lesson_id'] ?? 0);
            $bSk = $battleNormalizeSubject((string) ($bSet['subject_key'] ?? '') ?: (string) ($bSet['subject_name'] ?? ''));
            if ($bSk === '') {
                $bSk = $battleNormalizeSubject((string) ($bSet['course_title'] ?? ''));
            }
            if ($bSk !== '') {
                if ($bLid > 0) {
                    $battleLessonSubject[$bLid] = $bSk;
                }
                if (isset($battleSetsCount[$bSk])) {
                    $battleSetsCount[$bSk]++;
                }
            }
        }

        if (!$battleIsNeet && $battleSetsCount['biology'] > 0 && $battleSetsCount['mathematics'] === 0) {
            $battleIsNeet = true;
        }
        $battleThirdKey = $battleIsNeet ? 'biology' : 'mathematics';
        $battleThirdLabel = $battleIsNeet ? 'Biology' : 'Mathematics';
        $battleThirdIcon = $battleIsNeet ? '🧬' : '📐';
        $battleBenchSec = $battleIsNeet ? 48 : 90;

        $battleMatrix = [
            'physics' => [
                'key' => 'physics',
                'name' => 'Physics',
                'icon' => '⚛️',
                'attempts' => 0,
                'correct' => 0,
                'answered' => 0,
                'timed_sec' => 0,
                'timed_q' => 0,
                'due_reassessments' => 0,
                'sets_available' => $battleSetsCount['physics'],
            ],
            'chemistry' => [
                'key' => 'chemistry',
                'name' => 'Chemistry',
                'icon' => '🧪',
                'attempts' => 0,
                'correct' => 0,
                'answered' => 0,
                'timed_sec' => 0,
                'timed_q' => 0,
                'due_reassessments' => 0,
                'sets_available' => $battleSetsCount['chemistry'],
            ],
            $battleThirdKey => [
                'key' => $battleThirdKey,
                'name' => $battleThirdLabel,
                'icon' => $battleThirdIcon,
                'attempts' => 0,
                'correct' => 0,
                'answered' => 0,
                'timed_sec' => 0,
                'timed_q' => 0,
                'due_reassessments' => 0,
                'sets_available' => $battleSetsCount[$battleThirdKey],
            ],
        ];

        // Hydrate Subject Battleground Matrix purely from precomputed controller/service view-model data (zero SQL in template)
        $bgPayload = is_array($battleground ?? null)
            ? $battleground
            : (is_array($data['battleground'] ?? null) ? $data['battleground'] : []);
        $bgSubjects = is_array($bgPayload['subjects'] ?? null) ? $bgPayload['subjects'] : [];
        foreach ($bgSubjects as $bgSubj) {
            $sk = $battleNormalizeSubject((string) ($bgSubj['subject_key'] ?? $bgSubj['subject_name'] ?? ''));
            if ($sk === '' || !isset($battleMatrix[$sk])) {
                continue;
            }
            $setsList = is_array($bgSubj['sets'] ?? null) ? $bgSubj['sets'] : [];
            $battleMatrix[$sk]['sets_available'] = max($battleMatrix[$sk]['sets_available'], count($setsList));
            foreach ($setsList as $setRow) {
                $att = is_array($setRow['attempt'] ?? null) ? $setRow['attempt'] : null;
                if ($att && (($att['status'] ?? '') === 'completed')) {
                    $qCorrect = max(0, (int) ($att['score'] ?? $att['correct_count'] ?? 0));
                    $qTotal = max($qCorrect, (int) ($att['total_questions'] ?? $setRow['total_questions'] ?? 0));
                    $battleMatrix[$sk]['attempts']++;
                    $battleMatrix[$sk]['correct'] += $qCorrect;
                    $battleMatrix[$sk]['answered'] += $qTotal;
                    $durSec = (int) ($att['time_spent_seconds'] ?? $att['elapsed_seconds'] ?? 0);
                    if ($durSec > 0 && $qTotal > 0) {
                        $battleMatrix[$sk]['timed_sec'] += $durSec;
                        $battleMatrix[$sk]['timed_q'] += $qTotal;
                    }
                }
            }
        }
        if (is_array($pulseSnapshot ?? null) && is_array($pulseSnapshot['chapter_mastery'] ?? null)) {
            foreach ($pulseSnapshot['chapter_mastery'] as $cmRow) {
                $sk = $battleNormalizeSubject((string) ($cmRow['subject'] ?? $cmRow['subject_key'] ?? ''));
                if ($sk !== '' && isset($battleMatrix[$sk]) && $battleMatrix[$sk]['attempts'] === 0) {
                    $cmTotal = max(0, (int) ($cmRow['total_attempts'] ?? $cmRow['questions_answered'] ?? 0));
                    $cmAcc = (float) ($cmRow['accuracy_pct'] ?? 0.0);
                    if ($cmTotal > 0) {
                        $battleMatrix[$sk]['attempts'] += 1;
                        $battleMatrix[$sk]['answered'] += $cmTotal;
                        $battleMatrix[$sk]['correct'] += (int) round(($cmAcc / 100.0) * $cmTotal);
                    }
                }
            }
        }
        ?>

        <!-- 3-Subject Battle-Readiness Comparison Matrix -->
        <section class="cnm-reinforce-section cnm-battle-matrix-section" id="cnmSubjectBattleMatrix" aria-label="3-Subject Battle-Readiness Comparison Matrix">
            <div class="cnm-section-header">
                <div>
                    <h2 class="cnm-section-title">⚔️ 3-Subject Battle-Readiness Matrix</h2>
                    <p class="cnm-section-sub">Side-by-side independent accuracy, solving pace, and due mistake recalls for <?php echo esc_html($battleIsNeet ? 'NEET (PCB)' : 'JEE (PCM)'); ?>.</p>
                </div>
            </div>
            <div class="cnm-battle-matrix-grid">
                <?php foreach ($battleMatrix as $bm): ?>
                    <?php
                    $hasAttempts = ((int) $bm['attempts'] > 0 && (int) $bm['answered'] > 0);
                    $accPct = $hasAttempts ? round(((int) $bm['correct'] / max(1, (int) $bm['answered'])) * 100, 1) : null;
                    $avgPace = ((int) $bm['timed_q'] > 0 && (int) $bm['timed_sec'] > 0)
                        ? max(1, (int) round((int) $bm['timed_sec'] / (int) $bm['timed_q']))
                        : null;
                    $dueCount = (int) $bm['due_reassessments'];
                    $badgeText = 'Calibrating';
                    $badgeTone = 'is-calibrating';
                    if ($hasAttempts && $accPct !== null) {
                        if ($accPct >= 75.0) {
                            $badgeText = 'Battle Ready';
                            $badgeTone = 'is-ready';
                        } elseif ($accPct >= 45.0) {
                            $badgeText = 'Building';
                            $badgeTone = 'is-building';
                        } else {
                            $badgeText = 'Priority Fix';
                            $badgeTone = 'is-focus';
                        }
                    }
                    $subjMapHref = site_url('/dashboard/reinforce/map') . $buildScopeQuery(['subject' => $bm['key']]);
                    ?>
                    <article class="cnm-bm-card <?php echo $hasAttempts ? '' : 'is-calibrating'; ?>" data-battle-subject="<?php echo esc_attr($bm['key']); ?>">
                        <div class="cnm-bm-card-head">
                            <div class="cnm-bm-subj-title">
                                <span class="cnm-bm-icon" aria-hidden="true"><?php echo esc_html($bm['icon']); ?></span>
                                <h3><?php echo esc_html($bm['name']); ?></h3>
                            </div>
                            <span class="cnm-bm-badge <?php echo esc_attr($badgeTone); ?>">
                                <?php echo esc_html($badgeText); ?>
                            </span>
                        </div>

                        <div class="cnm-bm-metrics">
                            <div class="cnm-bm-metric">
                                <span class="cnm-bm-metric-lbl">Indep. Accuracy</span>
                                <strong class="cnm-bm-metric-val">
                                    <?php echo $accPct !== null ? esc_html(number_format($accPct, 1) . '%') : 'Calibrating'; ?>
                                </strong>
                            </div>
                            <div class="cnm-bm-metric">
                                <span class="cnm-bm-metric-lbl">Avg Pace</span>
                                <strong class="cnm-bm-metric-val">
                                    <?php echo $avgPace !== null ? esc_html((string) $avgPace . 's / Q') : 'Calibrating'; ?>
                                </strong>
                            </div>
                            <div class="cnm-bm-metric">
                                <span class="cnm-bm-metric-lbl">Due Reassess</span>
                                <strong class="cnm-bm-metric-val <?php echo $dueCount > 0 ? 'is-due-alert' : ''; ?>">
                                    <?php echo (int) $dueCount; ?> due
                                </strong>
                            </div>
                        </div>

                        <div class="cnm-bm-bar-track" aria-hidden="true">
                            <div class="cnm-bm-bar-fill <?php echo esc_attr($badgeTone); ?>" style="width: <?php echo $accPct !== null ? min(100, max(6, (int) round($accPct))) : 0; ?>%;"></div>
                        </div>

                        <div class="cnm-bm-card-foot">
                            <span class="cnm-bm-foot-meta">
                                <?php
                                if ($hasAttempts) {
                                    echo esc_html((int) $bm['correct'] . '/' . (int) $bm['answered'] . ' Qs · Target ≤ ' . $battleBenchSec . 's/Q');
                                } else {
                                    echo esc_html((int) $bm['sets_available'] . ' sets on map · 0 attempts yet');
                                }
                                ?>
                            </span>
                            <a href="<?php echo esc_url($subjMapHref); ?>" class="cnm-btn cnm-btn-outline cnm-bm-link" id="cnm-bm-map-<?php echo esc_attr($bm['key']); ?>">
                                Map <?php echo esc_html($bm['name']); ?> →
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
        </div><!-- /.cnm-progressive-drawer__body -->
    </div><!-- /#cnmReinforceTelemetryDrawer -->

    <!-- Progressive Disclosure Drawer 2: All Published Sets & DPPs -->
    <div class="cnm-progressive-drawer" id="cnmReinforceAllSetsDrawer" data-drawer-id="cnmReinforceAllSetsDrawer">
        <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmReinforceAllSetsDrawer">
            <span class="cnm-progressive-drawer__toggle-label">📚 Browse All Published Practice Sets &amp; DPPs (<?php echo count($publishedSets); ?>)</span>
            <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
        </button>
        <div class="cnm-progressive-drawer__body">
            <!-- Published Practice Sets by Subject -->
            <section class="cnm-reinforce-section" id="cnm-reinforce-sets-section" aria-label="Published Practice Sets">
                <div class="cnm-section-header">
                    <div>
                        <h2 class="cnm-section-title">Published Practice Sets &amp; DPPs</h2>
                        <p class="cnm-section-sub">Systematic problem sets with stepwise strategy, hints, and mistake tracking.</p>
                    </div>
                    <div class="cnm-filter-tabs" role="tablist" aria-label="Subject Filter">
                        <button type="button" class="cnm-tab-btn active" data-subject-filter="all" id="cnm-tab-all">All</button>
                        <?php foreach ($setsBySubject as $sGroup): ?>
                            <button type="button" class="cnm-tab-btn" data-subject-filter="<?php echo esc_attr($sGroup['subject_key']); ?>" id="cnm-tab-<?php echo esc_attr($sGroup['subject_key']); ?>">
                                <?php echo esc_html($sGroup['subject_name']); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if (empty($publishedSets)): ?>
                    <div class="cnm-empty-state-card" id="cnm-reinforce-empty-state">
                        <div class="cnm-empty-icon" aria-hidden="true">📚</div>
                        <h3 class="cnm-empty-title">Curriculum Sets In Preparation</h3>
                        <p class="cnm-empty-desc">Published practice sets will appear here once authoring and problem validations are completed.</p>
                        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn cnm-btn-secondary" id="cnm-btn-empty-return-reconnect">
                            Study RECONNECT Concepts
                        </a>
                    </div>
                <?php else: ?>
                    <div class="cnm-practice-grid" id="cnm-published-sets-grid">
                        <?php foreach ($publishedSets as $set): ?>
                            <?php
                            $attempt = $set['attempt'];
                            $isCompleted = ($attempt['status'] === 'completed');
                            $isInProgress = ($attempt['status'] === 'in_progress');
                            $linkedConc = $set['linked_concept'];
                            ?>
                            <div class="cnm-practice-card" data-subject="<?php echo esc_attr($set['subject_key']); ?>" id="cnm-set-card-<?php echo (int) $set['id']; ?>">
                                <div class="cnm-card-top">
                                    <span class="cnm-card-subject"><?php echo esc_html($set['subject_name']); ?></span>
                                    <span class="cnm-card-skill-pill cnm-skill-<?php echo esc_attr($set['skill_tag']); ?>">
                                        <?php echo esc_html(strtoupper($set['skill_tag'])); ?>
                                    </span>
                                </div>

                                <h3 class="cnm-card-title"><?php echo esc_html($set['title']); ?></h3>
                                <div class="cnm-card-sub"><?php echo esc_html($set['chapter_name']); ?></div>

                                <!-- Concept Prerequisite Badge -->
                                <div class="cnm-card-prereq">
                                    <?php if (!empty($linkedConc['has_concept'])): ?>
                                        <?php if ($linkedConc['is_ready']): ?>
                                            <span class="cnm-prereq-badge cnm-prereq-ready" title="Concept lecture completed">
                                                ✓ Concept Ready
                                            </span>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url($linkedConc['url']); ?>" class="cnm-prereq-badge cnm-prereq-needed" title="Recommended: Watch concept first">
                                                📖 Watch Concept First
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-card-meta">
                                    <span>📝 <?php echo (int) $set['question_count']; ?> Questions</span>
                                    <span>⏱️ ~<?php echo (int) $set['duration_minutes']; ?> mins</span>
                                </div>

                                <div class="cnm-card-action">
                                    <?php if ($isParentView): ?>
                                        <?php if ($isCompleted): ?>
                                            <span class="cnm-card-completed-indicator">
                                                <span class="cnm-check-icon">✓</span> Solved (<?php echo (int) $attempt['score']; ?>/<?php echo (int) $attempt['total_questions']; ?>)
                                            </span>
                                            <span class="cnm-badge-observer">Solved (Observer)</span>
                                        <?php elseif ($isInProgress): ?>
                                            <span class="cnm-badge-observer">In Progress (Observer)</span>
                                        <?php else: ?>
                                            <span class="cnm-badge-observer">Unattempted (Observer)</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($isCompleted): ?>
                                            <span class="cnm-card-completed-indicator">
                                                <span class="cnm-check-icon">✓</span> Solved (<?php echo (int) $attempt['score']; ?>/<?php echo (int) $attempt['total_questions']; ?>)
                                            </span>
                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-outline" id="cnm-btn-review-<?php echo (int) $set['id']; ?>">
                                                Review Set
                                            </a>
                                        <?php elseif ($isInProgress): ?>
                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-primary" id="cnm-btn-launch-<?php echo (int) $set['id']; ?>">
                                                Resume (Attempt #<?php echo (int) $attempt['attempt_number']; ?>) →
                                            </a>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-primary" id="cnm-btn-launch-<?php echo (int) $set['id']; ?>">
                                                Start Practice →
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div><!-- /.cnm-progressive-drawer__body -->
    </div><!-- /#cnmReinforceAllSetsDrawer -->

    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Subject filter tabs
    const tabs = document.querySelectorAll('.cnm-tab-btn');
    const cards = document.querySelectorAll('#cnm-published-sets-grid .cnm-practice-card');

    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            tabs.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            const targetSubject = this.getAttribute('data-subject-filter');

            cards.forEach(card => {
                if (targetSubject === 'all' || card.getAttribute('data-subject') === targetSubject) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        });
    });

    // Chapter mastery tile hover/focus readout
    const hmTiles = document.querySelectorAll('#cnmChapterMasteryHeatmap .cnm-sl-chapter-tile');
    const hmFocus = document.getElementById('cnmHomeHeatmapFocus');
    if (hmTiles.length && hmFocus) {
        hmTiles.forEach(tile => {
            const updateReadout = () => {
                const meta = tile.getAttribute('data-ch-meta');
                if (meta) hmFocus.textContent = meta;
            };
            tile.addEventListener('mouseenter', updateReadout);
            tile.addEventListener('focus', updateReadout);
            tile.addEventListener('click', updateReadout);
        });
    }

    // Progressive Disclosure Drawers Toggle Handler
    document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(btn => {
        btn.addEventListener('click', function() {
            const drawer = this.closest('.cnm-progressive-drawer');
            if (!drawer) return;
            const isOpen = drawer.classList.toggle('is-open');
            this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const icon = this.querySelector('.cnm-progressive-drawer__toggle-icon');
            if (icon) {
                icon.textContent = isOpen ? '▴' : '▾';
            }
        });
    });

    // Dismiss mobile drawer / menu on Escape
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const sidebar = document.querySelector('.cnm-sidebar');
            if (sidebar && (sidebar.classList.contains('sidebar-open') || sidebar.classList.contains('is-open'))) {
                sidebar.classList.remove('sidebar-open', 'is-open');
                document.body.classList.remove('menu-open');
                const backdrop = document.querySelector('.cnm-sidebar-backdrop');
                if (backdrop) backdrop.classList.remove('is-open');
            }
        }
    });
});
</script>
