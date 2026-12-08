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
            <div class="cnm-unentitled-actions cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-justify-center cnm-u-mt-4">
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
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts') . $buildScopeQuery()); ?>" class="cnm-btn cnm-btn-outline cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2" id="cnm-btn-view-execution-doubts">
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
        <section class="cnm-reinforce-suggested-section cnm-u-mb-6" id="cnm-reinforce-suggested-action" aria-label="Suggested Next Practice">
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

                    <p class="cnm-fs-md cnm-u-color-muted cnm-mb-3"><?php echo esc_html($effectiveSuggestedAction['reason'] ?? 'Focused practice set based on your curriculum pace.'); ?></p>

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
        <section id="cnmTrainingArenaCharts" class="cnm-gchart-grid cnm-gchart-grid--3 cnm-gamified-only cnm-u-mb-5" aria-label="Training Arena Visual Telemetry">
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
                <p class="cnm-gchart-sub cnm-mt-2 cnm-fs-sm cnm-opacity-85">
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
            <section class="cnm-reinforce-section cnm-u-mb-6" id="cnm-reinforce-continue-section" aria-label="Continue Practice">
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

        <?php include __DIR__ . '/partials/home-telemetry-matrix.php'; ?>
        <?php include __DIR__ . '/partials/home-published-sets.php'; ?>

    <?php endif; ?>
</div>

<?php cnm_enqueue_print_script('js/reinforce-widgets.js', 'cnm-reinforce-widgets-js', [], false, true); ?>
