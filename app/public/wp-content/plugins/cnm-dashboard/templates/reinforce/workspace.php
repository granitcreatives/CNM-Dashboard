<?php
/**
 * Template: REINFORCE Problem-Solving & DPP Workspace
 *
 * Route: /dashboard/reinforce/workspace/{id}
 * Displays:
 * 1. Problem-solving walkthrough (strategy, given/to-find, diagram, stepwise walkthrough, traps, alternative method, sanity checks)
 * 2. Graded DPP / exercise set (questions, choices, hint disclosure, solution reveal, answer submission)
 * 3. Return context header (back navigation)
 * 4. Read-only notice for parent observers
 */

if (!defined('ABSPATH')) {
    exit;
}

$hasAccess = !empty($has_access);
$isParentView = !empty($is_parent_view);
$lesson = $lesson ?? [];
$student = $student ?? ['name' => 'Student', 'target_exam' => 'JEE'];
$strategy = $strategy ?? [];
$givenToFind = $given_to_find ?? [];
$walkthroughSteps = $walkthrough_steps ?? [];
$traps = $traps ?? [];
$alternativeMethod = $alternative_method ?? [];
$finalChecks = $final_checks ?? [];
$exerciseOverview = $exercise_overview ?? [];
$attempt = $attempt ?? [];
$questions = $questions ?? [];
$taxonomy = $taxonomy ?? [];
$returnTo = $return_to ?? '';
$returnToUrl = $return_to_url ?? '';
$returnToLabel = $return_to_label ?? '';
$isCompleted = ($attempt['status'] ?? '') === 'completed';

$pulseStudentId = (int) ($student['id'] ?? ($student_id ?? get_current_user_id()));
$pulseSnapshot = null;
if ($hasAccess && $pulseStudentId > 0 && class_exists(\CNM\Dashboard\App\Services\Intelligence\StudentPulseService::class)) {
    try {
        $pulseSnapshot = (new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService())->getPulseSnapshot($pulseStudentId);
    } catch (\Throwable $e) {
        $pulseSnapshot = null;
    }
}
$pulseVelocity = is_array($pulseSnapshot['solving_velocity'] ?? null) ? $pulseSnapshot['solving_velocity'] : [];
$pulseTargetExam = (string) ($student['target_exam'] ?? 'JEE');
$defaultBench = (stripos($pulseTargetExam, 'NEET') !== false) ? 48 : 90;
$benchmarkSec = (int) ($pulseVelocity['benchmark_seconds'] ?? $defaultBench);
$initialCombo = (int) ($pulseVelocity['active_combo_streak'] ?? 0);
$avgPaceSec = isset($pulseVelocity['avg_seconds_per_q']) && $pulseVelocity['avg_seconds_per_q'] !== null
    ? (int) $pulseVelocity['avg_seconds_per_q']
    : null;
?>

<div class="cnm-reinforce-container cnm-reinforce-workspace"
     id="cnmReinforceWorkspace"
     data-lesson-id="<?php echo esc_attr((string) ($lesson['id'] ?? 0)); ?>"
     data-parent-view="<?php echo $isParentView ? '1' : '0'; ?>"
     data-benchmark-seconds="<?php echo (int) $benchmarkSec; ?>"
     data-initial-combo="<?php echo (int) $initialCombo; ?>">
    <!-- Parent Notice Banner -->
    <?php if ($isParentView): ?>
        <div class="cnm-reinforce-banner cnm-parent-notice-banner" id="cnmParentNotice">
            <span class="cnm-banner-icon" aria-hidden="true">👁️</span>
            <div class="cnm-banner-text">
                <strong>Parent Observer Mode</strong>: You are viewing this student's problem-solving workspace in read-only mode. All interactive submissions and hint unlocks are disabled.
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
            <p class="cnm-unentitled-desc">Active REINFORCE entitlement required to access this problem-solving workspace and practice set.</p>
            <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn cnm-btn-primary">View Available Programmes</a>
        </div>
    <?php else: ?>
        <!-- Workspace Header -->
        <header class="cnm-workspace-header" id="cnmWorkspaceHeader">
            <div class="cnm-workspace-taxonomy">
                <span class="cnm-badge cnm-badge-subject"><?php echo esc_html($taxonomy['subject_name'] ?? 'Physics'); ?></span>
                <span class="cnm-badge cnm-badge-chapter"><?php echo esc_html($taxonomy['chapter_name'] ?? 'Chapter Practice'); ?></span>
            </div>
            <h1 class="cnm-workspace-title"><?php echo esc_html($lesson['title'] ?? 'Problem Solving Lesson'); ?></h1>
            <div class="cnm-workspace-meta">
                <span>⏱️ <?php echo esc_html((string) ($lesson['duration_minutes'] ?? 20)); ?> mins guidance</span>
                <span>📊 Marking: +4 correct / -1 incorrect</span>
                <span>🎯 Target: <?php echo esc_html($student['target_exam'] ?? 'JEE'); ?></span>
            </div>
        </header>

        <!-- Main Workspace Grid -->
        <div class="cnm-workspace-grid">
            <!-- Left Column: Pedagogical Problem Solving Protocol -->
            <section class="cnm-card cnm-pedagogy-card" id="cnmPedagogySection">
                <h2 class="cnm-section-heading">Step-by-Step Problem Solving Protocol</h2>
                
                <!-- Strategy Setup -->
                <div class="cnm-strategy-box">
                    <h3 class="cnm-subsection-title"><?php echo esc_html($strategy['strategy_title'] ?? $strategy['title'] ?? 'Strategic Setup'); ?></h3>
                    <p class="cnm-strategy-desc"><?php echo esc_html($strategy['setup_overview'] ?? ''); ?></p>
                    <div class="cnm-system-boundary">
                        <strong>System Boundary:</strong> <?php echo esc_html($strategy['system_boundary'] ?? ''); ?>
                    </div>
                </div>

                <!-- Given & To-Find with Diagram -->
                <div class="cnm-given-find-section">
                    <h3 class="cnm-subsection-title">1. Givens &amp; Target Variables</h3>
                    <div class="cnm-diagram-container">
                        <?php 
                        $rawSvg = $givenToFind['diagram']['svg'] ?? '';
                        $allowedSvgTags = [
                            'svg'      => ['class' => true, 'id' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'xmlns' => true, 'fill' => true, 'stroke' => true],
                            'g'        => ['class' => true, 'id' => true, 'transform' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true],
                            'path'     => ['class' => true, 'id' => true, 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true],
                            'circle'   => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true],
                            'rect'     => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true],
                            'line'     => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true],
                            'polyline' => ['points' => true, 'fill' => true, 'stroke' => true],
                            'polygon'  => ['points' => true, 'fill' => true, 'stroke' => true],
                            'text'     => ['x' => true, 'y' => true, 'font-size' => true, 'font-family' => true, 'fill' => true, 'text-anchor' => true],
                            'defs'     => [],
                            'marker'   => ['id' => true, 'viewbox' => true, 'refx' => true, 'refy' => true, 'markerwidth' => true, 'markerheight' => true, 'orient' => true],
                        ];
                        echo wp_kses($rawSvg, $allowedSvgTags);
                        ?>
                        <div class="cnm-diagram-caption"><?php echo esc_html($givenToFind['diagram']['caption'] ?? ''); ?></div>
                    </div>
                    <div class="cnm-variables-row">
                        <div class="cnm-givens-col">
                            <h4>Givens</h4>
                            <ul>
                                <?php foreach (($givenToFind['givens'] ?? []) as $g): ?>
                                    <li><code><?php echo esc_html($g['symbol'] ?? ''); ?></code> = <?php echo esc_html($g['value'] ?? ''); ?> <?php echo esc_html($g['unit'] ?? ''); ?> (<?php echo esc_html($g['name'] ?? ''); ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <div class="cnm-tofind-col">
                            <h4>To Find</h4>
                            <ul>
                                <?php foreach (($givenToFind['to_find'] ?? []) as $tf): ?>
                                    <li><code><?php echo esc_html($tf['symbol'] ?? ''); ?></code> [<?php echo esc_html($tf['unit'] ?? ''); ?>] &mdash; <?php echo esc_html($tf['name'] ?? ''); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Stepwise Walkthrough -->
                <div class="cnm-walkthrough-section">
                    <h3 class="cnm-subsection-title">2. Stepwise Analytical Walkthrough</h3>
                    <ol class="cnm-steps-list">
                        <?php foreach ($walkthroughSteps as $st): ?>
                            <li class="cnm-step-item">
                                <strong class="cnm-step-title">Step <?php echo esc_html((string) ($st['step_number'] ?? '')); ?>: <?php echo esc_html($st['title'] ?? ''); ?></strong>
                                <p class="cnm-step-desc"><?php echo esc_html($st['description'] ?? ''); ?></p>
                                <?php if (!empty($st['formula_latex'])): ?>
                                    <div class="cnm-step-formula"><span class="cnm-latex-rendered">$<?php echo esc_html(trim((string)$st['formula_latex'], '$ ')); ?>$</span></div>
                                <?php endif; ?>
                                <div class="cnm-step-takeaway"><em>Key Takeaway:</em> <?php echo esc_html($st['takeaway'] ?? ''); ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>

                <!-- Common Traps -->
                <div class="cnm-traps-section">
                    <h3 class="cnm-subsection-title">3. Common Examination Pitfalls</h3>
                    <?php foreach ($traps as $tr): ?>
                        <div class="cnm-trap-item">
                            <span class="cnm-trap-badge">Trap</span>
                            <strong><?php echo esc_html($tr['trap_title'] ?? $tr['title'] ?? ''); ?></strong>
                            <p><?php echo esc_html($tr['description'] ?? ''); ?></p>
                            <div class="cnm-avoid-tip"><strong>How to avoid:</strong> <?php echo esc_html($tr['how_to_avoid'] ?? ''); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Alternative Method & Sanity Checks -->
                <div class="cnm-alternative-checks-section">
                    <h3 class="cnm-subsection-title">4. Alternative Perspective &amp; Sanity Checks</h3>
                    <div class="cnm-alt-box">
                        <strong><?php echo esc_html($alternativeMethod['name'] ?? 'Alternative Method'); ?></strong>:
                        <p><?php echo esc_html($alternativeMethod['description'] ?? ''); ?></p>
                        <small><strong>When to use:</strong> <?php echo esc_html($alternativeMethod['when_to_use'] ?? ''); ?></small>
                    </div>
                    <div class="cnm-checks-box">
                        <h4>Final Verification Criteria:</h4>
                        <ul>
                            <li><strong>Dimensional Homogeneity:</strong> <?php echo esc_html($finalChecks['dimensional_check'] ?? ''); ?></li>
                            <li><strong>Limiting Cases:</strong> <?php echo esc_html($finalChecks['limiting_cases'] ?? ''); ?></li>
                            <li><strong>Physical Reality:</strong> <?php echo esc_html($finalChecks['reality_check'] ?? ''); ?></li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- Right Column: DPP / Exercise Practice Solver -->
            <section class="cnm-card cnm-practice-card" id="cnmPracticeSection">
                <div class="cnm-practice-header">
                    <h2 class="cnm-section-heading">Daily Practice Problem Set</h2>
                    <div class="cnm-practice-header-actions">
                        <?php if (!$isParentView): ?>
                            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts?lesson_id=' . (int)($lessonId ?? 0) . '&topic=' . rawurlencode($taxonomy['topic_name'] ?? $taxonomy['subject_name'] ?? 'Practice'))); ?>"
                               class="cnm-btn cnm-btn-outline cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-no-underline"
                               id="cnmBtnWorkspaceDoubt"
                              
                               title="Ask an Execution Doubt on this problem set">
                                💬 Ask Execution Doubt &rarr;
                            </a>
                            <button type="button"
                                    class="cnm-btn cnm-btn-outline cnm-rough-pad-toggle"
                                    id="cnmRoughPadToggleBtn"
                                    aria-expanded="false"
                                    aria-controls="cnmRoughPadDrawer">
                                ✏️ Rough Pad
                            </button>
                        <?php endif; ?>
                        <span class="cnm-attempt-status-pill status-<?php echo esc_attr($attempt['status'] ?? 'not_started'); ?>">
                            Attempt #<?php echo esc_html((string) ($attempt['attempt_number'] ?? 1)); ?>: <?php echo esc_html(ucwords(str_replace('_', ' ', $attempt['status'] ?? 'Not Started'))); ?>
                        </span>
                    </div>
                </div>

                <?php if (!$isParentView): ?>
                    <section class="cnm-rough-pad-drawer" id="cnmRoughPadDrawer" aria-label="Rough-Work Calculation Scratchpad" hidden>
                        <div class="cnm-rough-pad-head">
                            <div class="cnm-rough-pad-title-wrap">
                                <span class="cnm-rough-pad-title">✏️ Rough-Work Scratchpad</span>
                                <span class="cnm-rough-pad-hint" id="cnmRoughPadSyncStatus">HiDPI grid · Synced to account</span>
                            </div>
                            <button type="button" class="cnm-rough-tool-btn cnm-rough-close-btn" id="cnmRoughPadCloseBtn" aria-label="Hide Rough Pad">✕ Hide</button>
                        </div>
                        <div class="cnm-rough-pad-toolbar" role="toolbar" aria-label="Scratchpad Drawing Tools">
                            <div class="cnm-rough-swatches" role="group" aria-label="Neon Ink Colors">
                                <button type="button" class="cnm-rough-swatch-btn is-active" data-ink-color="#F2B84B" aria-pressed="true" aria-label="Gold neon ink" title="Gold (#F2B84B)">
                                    <span class="cnm-rough-dot cnm-bg-gold" aria-hidden="true"></span>
                                    <span class="cnm-rough-swatch-lbl">Gold</span>
                                </button>
                                <button type="button" class="cnm-rough-swatch-btn" data-ink-color="#38BDF8" aria-pressed="false" aria-label="Cyan neon ink" title="Cyan (#38BDF8)">
                                    <span class="cnm-rough-dot cnm-bg-card" aria-hidden="true"></span>
                                    <span class="cnm-rough-swatch-lbl">Cyan</span>
                                </button>
                                <button type="button" class="cnm-rough-swatch-btn" data-ink-color="#F4F7FC" aria-pressed="false" aria-label="White neon ink" title="White (#F4F7FC)">
                                    <span class="cnm-rough-dot cnm-bg-card" aria-hidden="true"></span>
                                    <span class="cnm-rough-swatch-lbl">White</span>
                                </button>
                            </div>
                            <div class="cnm-rough-tools" role="group" aria-label="Scratchpad Actions">
                                <button type="button" class="cnm-rough-tool-btn" id="cnmRoughPadEraserBtn" aria-pressed="false">🧽 Eraser</button>
                                <button type="button" class="cnm-rough-tool-btn" id="cnmRoughPadUndoBtn" disabled>↩️ Undo <span id="cnmRoughUndoCount"></span></button>
                                <button type="button" class="cnm-rough-tool-btn cnm-rough-tool-danger" id="cnmRoughPadClearBtn">🗑️ Clear Pad</button>
                            </div>
                        </div>
                        <div class="cnm-rough-canvas-wrap" id="cnmRoughCanvasWrap">
                            <canvas id="cnmRoughPadCanvas" class="cnm-rough-canvas" aria-label="Interactive rough-work calculation canvas"></canvas>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if (!empty($questions)): ?>
                    <?php
                    $hudInitAura = 'emerald';
                    $hudInitText = $isCompleted
                        ? ($avgPaceSec !== null ? ($avgPaceSec . 's / Q') : 'Completed')
                        : '0s';
                    if ($isCompleted && $avgPaceSec !== null) {
                        if ($avgPaceSec > (int) round($benchmarkSec * 1.35)) {
                            $hudInitAura = 'crimson';
                        } elseif ($avgPaceSec > $benchmarkSec) {
                            $hudInitAura = 'amber';
                        }
                    }
                    ?>
                    <div class="cnm-speed-hud" id="cnmSpeedLabHud" aria-label="Live Speed-Lab Pace and Combo Telemetry">
                        <div class="cnm-pace-gauge" id="cnmPaceGauge" data-aura="<?php echo esc_attr($hudInitAura); ?>">
                            <div class="cnm-pace-gauge-head">
                                <span class="cnm-pace-eyebrow">⚡ LIVE QUESTION PACE</span>
                                <span class="cnm-pace-active-q" id="cnmPaceActiveQ">
                                    <?php echo $isParentView ? 'Observer Telemetry' : ($isCompleted ? 'Set Completed' : 'Q1 Active'); ?>
                                </span>
                            </div>
                            <div class="cnm-pace-gauge-body">
                                <strong class="cnm-pace-clock" id="cnmPaceClock"><?php echo esc_html($hudInitText); ?></strong>
                                <span class="cnm-pace-bench">vs <?php echo (int) $benchmarkSec; ?>s target</span>
                                <span class="cnm-pace-chip" id="cnmPaceStatusChip">
                                    <?php echo $isParentView ? 'Read-Only' : ($isCompleted ? 'Attempt Locked' : 'On Target'); ?>
                                </span>
                            </div>
                            <div class="cnm-pace-track" aria-hidden="true">
                                <div class="cnm-pace-fill" id="cnmPaceFill" style="width: <?php echo $isCompleted ? ($avgPaceSec !== null ? min(100, (int) round(($avgPaceSec / max(1, $benchmarkSec * 1.5)) * 100)) : 100) : 4; ?>%;"></div>
                            </div>
                        </div>

                        <div class="cnm-combo-pill <?php echo $initialCombo >= 2 ? 'is-hot' : ''; ?>" id="cnmComboHud">
                            <span class="cnm-combo-flame" aria-hidden="true">🔥</span>
                            <div class="cnm-combo-meta">
                                <strong class="cnm-combo-count" id="cnmComboCount"><?php echo (int) $initialCombo; ?>x</strong>
                                <span class="cnm-combo-label">Accuracy Combo</span>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (empty($questions)): ?>
                    <div class="cnm-empty-state">
                        <p>No practice questions are published for this lesson checkpoint yet.</p>
                    </div>
                <?php else: ?>
                    <form id="cnmPracticeForm" class="cnm-practice-form" onsubmit="return false;">
                        <div class="cnm-questions-list">
                            <?php foreach ($questions as $idx => $q): ?>
                                <div class="cnm-question-block" id="question-block-<?php echo esc_attr((string) $q['id']); ?>" data-question-id="<?php echo esc_attr((string) $q['id']); ?>" data-engagement-mode="<?php echo esc_attr($q['engagement_mode'] ?? 'unanswered'); ?>">
                                    <div class="cnm-q-header">
                                        <span class="cnm-q-num">Q<?php echo esc_html((string) ($idx + 1)); ?></span>
                                        <?php if (!$isParentView && !$isCompleted): ?>
                                            <span class="cnm-q-live-timer" data-q-timer="<?php echo (int) $q['id']; ?>">⏱ 0s</span>
                                        <?php endif; ?>
                                        <span class="cnm-mode-badge mode-<?php echo esc_attr($q['engagement_mode'] ?? 'unanswered'); ?>">
                                            <?php echo esc_html(ucwords(str_replace('_', ' ', $q['engagement_mode'] ?? 'unanswered'))); ?>
                                        </span>
                                    </div>
                                    <p class="cnm-q-text" data-no-i18n="1"><?php echo esc_html($q['question_text'] ?? ''); ?></p>
                                    
                                    <div class="cnm-choices-list">
                                        <?php foreach (($q['choices'] ?? []) as $ch): ?>
                                            <?php
                                            $isChecked = (($q['selected_choice'] ?? '') === $ch['id']);
                                            $isCorrectChoice = $isCompleted && (($q['correct_choice_id'] ?? '') === $ch['id']);
                                            $isWrongChoice = $isCompleted && $isChecked && !$isCorrectChoice;
                                            $chClass = $isCorrectChoice ? 'choice-correct' : ($isWrongChoice ? 'choice-incorrect' : '');
                                            ?>
                                            <label class="cnm-choice-option <?php echo esc_attr($chClass); ?>">
                                                <input type="radio" 
                                                       name="choice_<?php echo esc_attr((string) $q['id']); ?>" 
                                                       value="<?php echo esc_attr($ch['id']); ?>" 
                                                       <?php checked($isChecked); ?>
                                                       <?php disabled($isParentView || $isCompleted); ?>>
                                                <span class="cnm-choice-label"><?php echo esc_html($ch['id']); ?></span>
                                                <span class="cnm-choice-text" data-no-i18n="1"><?php echo esc_html($ch['text']); ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>

                                    <!-- Hint & Solution Disclosures -->
                                    <div class="cnm-q-actions">
                                        <?php if (!empty($q['has_hint'])): ?>
                                            <button type="button" 
                                                    class="cnm-btn cnm-btn-sm cnm-btn-hint" 
                                                    data-action="reveal-hint" 
                                                    data-question-id="<?php echo esc_attr((string) $q['id']); ?>"
                                                    <?php disabled($isParentView); ?>>
                                                💡 <?php echo !empty($q['is_hint_revealed']) ? 'Hint Unlocked' : 'Unlock Hint'; ?>
                                            </button>
                                        <?php endif; ?>

                                        <?php if (!empty($q['has_solution'])): ?>
                                            <button type="button" 
                                                    class="cnm-btn cnm-btn-sm cnm-btn-solution" 
                                                    data-action="reveal-solution" 
                                                    data-question-id="<?php echo esc_attr((string) $q['id']); ?>"
                                                    <?php disabled($isParentView); ?>>
                                                📖 <?php echo !empty($q['is_solution_revealed']) ? 'Solution Exposed' : 'View Worked Solution'; ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Revealed Hint Container -->
                                    <div class="cnm-revealed-hint <?php echo !empty($q['is_hint_revealed']) ? '' : 'cnm-hidden'; ?>" id="hint-<?php echo esc_attr((string) $q['id']); ?>">
                                        <div class="cnm-hint-box">
                                            <strong>Hint:</strong> <span data-no-i18n="1"><?php echo esc_html($q['hint_text'] ?? ''); ?></span>
                                        </div>
                                    </div>

                                    <!-- Revealed Solution Container -->
                                    <div class="cnm-revealed-solution <?php echo !empty($q['is_solution_revealed']) ? '' : 'cnm-hidden'; ?>" id="solution-<?php echo esc_attr((string) $q['id']); ?>">
                                        <div class="cnm-solution-box">
                                            <strong>Worked Solution:</strong>
                                            <p data-no-i18n="1"><?php echo esc_html($q['solution_text'] ?? $q['explanation'] ?? ''); ?></p>
                                        </div>
                                    </div>

                                    <?php if (!$isParentView): ?>
                                        <?php
                                        $showDnaTagger = $isCompleted || !empty($q['is_solution_revealed']);
                                        $dnaMissed = $isCompleted && (empty($q['selected_choice']) || (($q['selected_choice'] ?? '') !== ($q['correct_choice_id'] ?? '')));
                                        ?>
                                        <div class="cnm-dna-tagger-bar <?php echo $showDnaTagger ? '' : 'cnm-hidden'; ?> <?php echo $dnaMissed ? 'is-missed' : ''; ?>"
                                             id="dna-tagger-<?php echo esc_attr((string) $q['id']); ?>"
                                             data-question-id="<?php echo (int) $q['id']; ?>"
                                             data-lesson-id="<?php echo (int) ($lesson['id'] ?? 0); ?>">
                                            <div class="cnm-dna-tagger-head">
                                                <span class="cnm-dna-tagger-label">🧬 Tag Error DNA (1-Tap)</span>
                                                <span class="cnm-dna-tagger-state" aria-live="polite">Classify mistake</span>
                                            </div>
                                            <div class="cnm-dna-pills-row" role="group" aria-label="Tag Error DNA for Question <?php echo (int) ($idx + 1); ?>">
                                                <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-purple" data-dna-type="concept_gap" data-dna-label="Concept Gap" aria-pressed="false">🧠 Concept Gap</button>
                                                <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-cyan" data-dna-type="formula_slip" data-dna-label="Formula Slip" aria-pressed="false">📐 Formula Slip</button>
                                                <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-amber" data-dna-type="calc_trap" data-dna-label="Calc Trap" aria-pressed="false">🔢 Calc Trap</button>
                                                <button type="button" class="cnm-dna-pill-btn cnm-dna-tone-rose" data-dna-type="time_panic" data-dna-label="Time Panic" aria-pressed="false">⏱️ Time Panic</button>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Submission Bar -->
                        <?php if (!$isParentView && !$isCompleted): ?>
                            <div class="cnm-submit-bar" id="cnmSubmitBar">
                                <button type="button" class="cnm-btn cnm-btn-primary cnm-btn-lg" id="cnmBtnSubmitPractice">
                                    Submit DPP Practice Set
                                </button>
                                <span class="cnm-submit-hint">Marking: +4 per correct, -1 per incorrect, 0 unattempted.</span>
                            </div>
                        <?php elseif ($isCompleted): ?>
                            <div class="cnm-completed-bar" id="cnmCompletedBar">
                                <div class="cnm-score-summary">
                                    <strong>Practice Set Completed</strong>
                                    <span>Score: <?php echo esc_html((string) ($attempt['score_percentage'] ?? 0)); ?>%</span>
                                    <span>Status: <?php echo !empty($attempt['is_passed']) ? '✅ Passed' : '⚠️ Keep Practising'; ?></span>
                                </div>
                                <div class="cnm-closed-loop-actions cnm-mt-3 cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2">
                                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . (int)($lesson['id'] ?? 0))); ?>" class="cnm-btn cnm-btn-sm cnm-bg-subtle cnm-border cnm-u-color-primary">📖 Source Lesson</a>
                                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>" class="cnm-btn cnm-btn-sm cnm-bg-error-soft cnm-border-error cnm-text-error">🎯 Mistake Queue</a>
                                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>" class="cnm-btn cnm-btn-sm cnm-bg-gold-soft cnm-border-warning cnm-text-gold-strong">🔬 Mock Autopsy</a>
                                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" class="cnm-btn cnm-btn-sm cnm-bg-inset cnm-border cnm-text-teal">🗺️ Practice Map</a>
                                </div>
                            </div>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
    <?php if (!$isParentView): ?>
        <div class="cnm-sl-toast" id="cnmSpeedLabToast" role="status" aria-live="polite"></div>
    <?php endif; ?>
</div>

<script type="application/json" id="cnmReinforceWorkspaceCfgJson"><?php echo wp_json_encode([
    'nonce'    => wp_create_nonce('wp_rest'),
    'roughPad' => !$isParentView ? ($rough_pad ?? ['strokes' => [], 'base_image' => '']) : ['strokes' => [], 'base_image' => ''],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/reinforce-widgets.js', 'cnm-reinforce-widgets-js', [], false, true); ?>
