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
            <div class="cnm-unentitled-actions cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap cnm-u-justify-center cnm-u-mt-4">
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
                               class="cnm-btn cnm-btn-outline cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-s-g-6px cnm-s-td-none"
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
                                    <span class="cnm-rough-dot cnm-s-bg-gold" aria-hidden="true"></span>
                                    <span class="cnm-rough-swatch-lbl">Gold</span>
                                </button>
                                <button type="button" class="cnm-rough-swatch-btn" data-ink-color="#38BDF8" aria-pressed="false" aria-label="Cyan neon ink" title="Cyan (#38BDF8)">
                                    <span class="cnm-rough-dot cnm-s-bg-status-info" aria-hidden="true"></span>
                                    <span class="cnm-rough-swatch-lbl">Cyan</span>
                                </button>
                                <button type="button" class="cnm-rough-swatch-btn" data-ink-color="#F4F7FC" aria-pressed="false" aria-label="White neon ink" title="White (#F4F7FC)">
                                    <span class="cnm-rough-dot cnm-s-bg-surface-card" aria-hidden="true"></span>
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
                                <div class="cnm-closed-loop-actions cnm-s-mt-14px cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2">
                                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . (int)($lesson['id'] ?? 0))); ?>" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-255-255-255-0p06 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-u-color-primary">📖 Source Lesson</a>
                                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-rgba-239-68-68-0p3 cnm-s-c-error-text">🎯 Mistake Queue</a>
                                    <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-c-amber-bright">🔬 Mock Autopsy</a>
                                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-78-205-196-0p15 cnm-s-b-1px-solid-rgba-78-205-196-0p3 cnm-s-c-teal">🗺️ Practice Map</a>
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

<script>
(function() {
    'use strict';

    var container = document.getElementById('cnmReinforceWorkspace');
    if (!container) return;

    var lessonId = parseInt(container.getAttribute('data-lesson-id'), 10);
    if (!lessonId) return;

    var isParentView = container.getAttribute('data-parent-view') === '1';
    var benchmarkSec = parseInt(container.getAttribute('data-benchmark-seconds') || '90', 10) || 90;
    var initialCombo = parseInt(container.getAttribute('data-initial-combo') || '0', 10) || 0;

    function syncCalmTimers(isCalm) {
        var hud = document.getElementById('cnmSpeedLabHud');
        if (hud) hud.style.display = isCalm ? 'none' : '';
        var timers = document.querySelectorAll('.cnm-q-live-timer');
        timers.forEach(function(t) { t.style.display = isCalm ? 'none' : ''; });
    }
    if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.calm_timers) {
        syncCalmTimers(true);
    }
    window.addEventListener('cnm:prefs-changed', function(ev) {
        var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
        if (p && p.tools && typeof p.tools.calm_timers !== 'undefined') {
            syncCalmTimers(!!p.tools.calm_timers);
        }
    });

    var restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ?
        window.wpApiSettings.nonce :
        '<?php echo wp_create_nonce("wp_rest"); ?>';

    var slToastEl = document.getElementById('cnmSpeedLabToast');
    var slToastTimer = null;
    function showSlToast(msg) {
        if (!slToastEl || !msg) return;
        slToastEl.textContent = msg;
        slToastEl.classList.add('is-visible');
        if (slToastTimer) clearTimeout(slToastTimer);
        slToastTimer = setTimeout(function() {
            slToastEl.classList.remove('is-visible');
        }, 3200);
    }

    var qBlocks = Array.prototype.slice.call(container.querySelectorAll('.cnm-question-block[data-question-id]'));
    var qIndexById = {};
    var elapsedByQ = {};
    var activeQId = 0;
    qBlocks.forEach(function(blk, i) {
        var qid = parseInt(blk.getAttribute('data-question-id'), 10);
        if (qid > 0) {
            qIndexById[qid] = i + 1;
            elapsedByQ[qid] = 0;
            if (!activeQId) activeQId = qid;
        }
    });

    var isSetLocked = !!document.getElementById('cnmCompletedBar');
    var paceGaugeEl = document.getElementById('cnmPaceGauge');
    var paceActiveQEl = document.getElementById('cnmPaceActiveQ');
    var paceClockEl = document.getElementById('cnmPaceClock');
    var paceChipEl = document.getElementById('cnmPaceStatusChip');
    var paceFillEl = document.getElementById('cnmPaceFill');
    var comboHudEl = document.getElementById('cnmComboHud');
    var comboCountEl = document.getElementById('cnmComboCount');
    var paceInterval = null;

    function getPaceAura(sec) {
        if (sec > Math.round(benchmarkSec * 1.35)) return 'crimson';
        if (sec > benchmarkSec) return 'amber';
        return 'emerald';
    }

    function renderPaceHud() {
        if (isParentView || isSetLocked || !activeQId || !paceGaugeEl) return;
        var sec = elapsedByQ[activeQId] || 0;
        var aura = getPaceAura(sec);
        paceGaugeEl.setAttribute('data-aura', aura);
        if (paceActiveQEl) {
            paceActiveQEl.textContent = 'Q' + (qIndexById[activeQId] || 1) + ' Active';
        }
        if (paceClockEl) {
            paceClockEl.textContent = sec + 's';
        }
        if (paceChipEl) {
            paceChipEl.textContent = aura === 'crimson' ? 'Time Trap Risk' : (aura === 'amber' ? 'Pace Warning' : 'On Target');
        }
        if (paceFillEl) {
            var pct = Math.min(100, Math.max(4, Math.round((sec / (benchmarkSec * 1.5)) * 100)));
            paceFillEl.style.width = pct + '%';
        }
        var qTimerEl = container.querySelector('[data-q-timer="' + activeQId + '"]');
        if (qTimerEl) {
            qTimerEl.textContent = '⏱ ' + sec + 's';
        }
    }

    function setActiveQuestion(qid) {
        if (isParentView || isSetLocked || !qid || !elapsedByQ.hasOwnProperty(qid)) return;
        if (activeQId !== qid) {
            activeQId = qid;
            renderPaceHud();
        }
    }

    if (!isParentView && !isSetLocked && activeQId) {
        renderPaceHud();
        paceInterval = setInterval(function() {
            if (document.hidden || isSetLocked || !activeQId) return;
            elapsedByQ[activeQId] = (elapsedByQ[activeQId] || 0) + 1;
            renderPaceHud();
        }, 1000);

        container.addEventListener('focusin', function(e) {
            var blk = e.target && e.target.closest ? e.target.closest('.cnm-question-block[data-question-id]') : null;
            if (blk) {
                setActiveQuestion(parseInt(blk.getAttribute('data-question-id'), 10));
            }
        });

        container.addEventListener('pointerdown', function(e) {
            var blk = e.target && e.target.closest ? e.target.closest('.cnm-question-block[data-question-id]') : null;
            if (blk) {
                setActiveQuestion(parseInt(blk.getAttribute('data-question-id'), 10));
            }
        });
    }

    function slRevealDnaTagger(qid, isMissed) {
        var bar = document.getElementById('dna-tagger-' + qid);
        if (!bar) return;
        bar.classList.remove('cnm-hidden');
        if (isMissed) {
            bar.classList.add('is-missed');
        }
    }

    function slOnWorkspaceSubmitted(breakdown) {
        isSetLocked = true;
        if (paceInterval) {
            clearInterval(paceInterval);
            paceInterval = null;
        }
        var liveCombo = initialCombo;
        var totalSec = 0;
        var counted = 0;
        qBlocks.forEach(function(blk) {
            var qid = parseInt(blk.getAttribute('data-question-id'), 10);
            if (!qid) return;
            totalSec += (elapsedByQ[qid] || 0);
            counted++;
            var bInfo = breakdown ? breakdown[String(qid)] : null;
            if (bInfo) {
                if (bInfo.is_correct) {
                    liveCombo++;
                    slRevealDnaTagger(qid, false);
                } else {
                    liveCombo = 0;
                    slRevealDnaTagger(qid, true);
                }
            } else {
                slRevealDnaTagger(qid, false);
            }
        });
        if (comboCountEl) {
            comboCountEl.textContent = liveCombo + 'x';
        }
        if (comboHudEl) {
            comboHudEl.classList.toggle('is-hot', liveCombo >= 2);
        }
        if (paceGaugeEl) {
            var avgSec = counted > 0 ? Math.max(1, Math.round(totalSec / counted)) : 0;
            if (avgSec > 0) {
                paceGaugeEl.setAttribute('data-aura', getPaceAura(avgSec));
                if (paceClockEl) paceClockEl.textContent = avgSec + 's / Q';
                if (paceFillEl) paceFillEl.style.width = Math.min(100, Math.max(6, Math.round((avgSec / (benchmarkSec * 1.5)) * 100))) + '%';
            } else if (paceClockEl) {
                paceClockEl.textContent = 'Completed';
            }
            if (paceActiveQEl) paceActiveQEl.textContent = 'Set Completed';
            if (paceChipEl) paceChipEl.textContent = 'Submitted';
        }
    }

    if (!isParentView) {
        container.addEventListener('click', function(e) {
            var pill = e.target && e.target.closest ? e.target.closest('.cnm-dna-pill-btn') : null;
            if (!pill) return;
            var bar = pill.closest('.cnm-dna-tagger-bar');
            if (!bar) return;
            var qid = parseInt(bar.getAttribute('data-question-id'), 10);
            var barLessonId = parseInt(bar.getAttribute('data-lesson-id'), 10) || lessonId;
            var dnaType = pill.getAttribute('data-dna-type') || '';
            var dnaLabel = pill.getAttribute('data-dna-label') || dnaType;
            if (!qid || !barLessonId || !dnaType) return;

            var siblingPills = bar.querySelectorAll('.cnm-dna-pill-btn');
            Array.prototype.forEach.call(siblingPills, function(btn) { btn.disabled = true; });
            var stateEl = bar.querySelector('.cnm-dna-tagger-state');
            if (stateEl) stateEl.textContent = 'Saving Error DNA...';

            fetch('/wp-json/cnm-dashboard/v1/reinforce/quick-dna-tag', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({
                    question_id: qid,
                    lesson_id: barLessonId,
                    dna_type: dnaType
                })
            }).then(function(r) {
                return r.json().then(function(d) {
                    return { ok: r.ok, data: d };
                });
            }).then(function(res) {
                Array.prototype.forEach.call(siblingPills, function(btn) { btn.disabled = false; });
                if (res.ok && res.data && res.data.status === 'success') {
                    Array.prototype.forEach.call(siblingPills, function(btn) {
                        var active = (btn === pill);
                        btn.classList.toggle('is-selected', active);
                        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                    if (stateEl) stateEl.textContent = 'Logged: ' + dnaLabel + ' ✓';
                    showSlToast('🧬 Tagged ' + dnaLabel + ' for Q' + (qIndexById[qid] || qid) + ' — Error DNA updated');
                } else {
                    if (stateEl) stateEl.textContent = (res.data && res.data.message) ? res.data.message : 'Tag failed — tap to retry';
                }
            }).catch(function() {
                Array.prototype.forEach.call(siblingPills, function(btn) { btn.disabled = false; });
                if (stateEl) stateEl.textContent = 'Network hiccup — tap to retry';
            });
        });
    }

    function genActionId(prefix) {
        return prefix + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    function postRest(endpoint, payload) {
        return fetch('/wp-json/cnm-dashboard/v1/reinforce/workspace/' + lessonId + '/' + endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            },
            body: JSON.stringify(payload)
        }).then(function(res) {
            return res.json().then(function(data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        });
    }

    // Handle choice selection (Answer submission)
    var form = document.getElementById('cnmPracticeForm');
    if (form) {
        form.addEventListener('change', function(e) {
            var target = e.target;
            if (target && target.matches('input[type="radio"]')) {
                var qBlock = target.closest('.cnm-question-block');
                if (!qBlock) return;
                var qId = parseInt(qBlock.getAttribute('data-question-id'), 10);
                var choiceId = target.value;
                var actionId = genActionId('ans_' + qId);

                postRest('answer', {
                    question_id: qId,
                    choice_id: choiceId,
                    action_id: actionId
                }).then(function(res) {
                    if (res.ok && res.data && res.data.success) {
                        var mode = res.data.engagement_mode || 'independent';
                        qBlock.setAttribute('data-engagement-mode', mode);
                        var badge = qBlock.querySelector('.cnm-mode-badge');
                        if (badge) {
                            badge.className = 'cnm-mode-badge mode-' + mode;
                            badge.textContent = mode.replace('_', ' ').toUpperCase();
                        }
                    }
                }).catch(function(err) {
                    console.error('Failed to record answer:', err);
                });
            }
        });
    }

    // Handle Hint & Solution Reveal
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('[data-action="reveal-hint"]');
        if (btn) {
            var qId = parseInt(btn.getAttribute('data-question-id'), 10);
            var qBlock = document.getElementById('question-block-' + qId);
            btn.disabled = true;

            postRest('hint', {
                question_id: qId,
                action_id: genActionId('hint_' + qId)
            }).then(function(res) {
                if (res.ok && res.data && res.data.success) {
                    btn.textContent = '💡 Hint Unlocked';
                    var hintEl = document.getElementById('hint-' + qId);
                    if (hintEl) {
                        var span = hintEl.querySelector('span');
                        if (span) span.textContent = res.data.hint_text || '';
                        hintEl.classList.remove('cnm-hidden');
                    }
                    if (qBlock) {
                        qBlock.setAttribute('data-engagement-mode', 'assisted');
                        var badge = qBlock.querySelector('.cnm-mode-badge');
                        if (badge) {
                            badge.className = 'cnm-mode-badge mode-assisted';
                            badge.textContent = 'ASSISTED';
                        }
                    }
                } else {
                    btn.disabled = false;
                }
            }).catch(function() {
                btn.disabled = false;
            });
            return;
        }

        var solBtn = e.target.closest('[data-action="reveal-solution"]');
        if (solBtn) {
            var sQId = parseInt(solBtn.getAttribute('data-question-id'), 10);
            var sBlock = document.getElementById('question-block-' + sQId);
            solBtn.disabled = true;

            postRest('solution', {
                question_id: sQId,
                action_id: genActionId('sol_' + sQId)
            }).then(function(res) {
                if (res.ok && res.data && res.data.success) {
                    solBtn.textContent = '📖 Solution Exposed';
                    var solEl = document.getElementById('solution-' + sQId);
                    if (solEl) {
                        var p = solEl.querySelector('p');
                        if (p) p.textContent = res.data.solution_text || '';
                        solEl.classList.remove('cnm-hidden');
                    }
                    slRevealDnaTagger(sQId, false);
                    if (sBlock) {
                        sBlock.setAttribute('data-engagement-mode', 'solution_viewed');
                        var badge = sBlock.querySelector('.cnm-mode-badge');
                        if (badge) {
                            badge.className = 'cnm-mode-badge mode-solution_viewed';
                            badge.textContent = 'SOLUTION VIEWED';
                        }
                    }
                } else {
                    solBtn.disabled = false;
                }
            }).catch(function() {
                solBtn.disabled = false;
            });
            return;
        }

        var submitBtn = e.target.closest('#cnmBtnSubmitPractice');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Evaluating Practice Set...';

            // Gather all checked choices
            var answers = {};
            var radios = form ? form.querySelectorAll('input[type="radio"]:checked') : [];
            for (var i = 0; i < radios.length; i++) {
                var name = radios[i].getAttribute('name');
                if (name && name.indexOf('choice_') === 0) {
                    var qid = name.replace('choice_', '');
                    answers[qid] = radios[i].value;
                }
            }

            postRest('submit', {
                action_id: genActionId('sub'),
                answers: answers,
                timing_by_q: elapsedByQ
            }).then(function(res) {
                if (res.ok && res.data && res.data.success) {
                    // Disable all radios
                    var allRadios = form ? form.querySelectorAll('input[type="radio"]') : [];
                    for (var j = 0; j < allRadios.length; j++) {
                        allRadios[j].disabled = true;
                    }

                    // Replace submit bar with completed summary
                    var submitBar = document.getElementById('cnmSubmitBar');
                    if (submitBar) {
                        var scorePct = res.data.score_percentage || 0;
                        var isPassed = !!res.data.is_passed;
                        var lessonUrl = '/dashboard/courses/lesson/' + lessonId;
                        var completedHtml = '<div class="cnm-completed-bar" id="cnmCompletedBar">' +
                            '<div class="cnm-score-summary">' +
                                '<strong>Practice Set Completed</strong>' +
                                '<span>Score: ' + scorePct + '%</span>' +
                                '<span>Status: ' + (isPassed ? '✅ Passed' : '⚠️ Keep Practising') + '</span>' +
                            '</div>' +
                            '<div class="cnm-closed-loop-actions cnm-s-mt-14px cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2">' +
                                '<a href="' + lessonUrl + '" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-255-255-255-0p06 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-u-color-primary">📖 Source Lesson</a>' +
                                '<a href="/dashboard/reinforce/reassessments" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-rgba-239-68-68-0p3 cnm-s-c-error-text">🎯 Mistake Queue</a>' +
                                '<a href="/dashboard/refocus/mock-autopsy" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-c-amber-bright">🔬 Mock Autopsy</a>' +
                                '<a href="/dashboard/reinforce/map" class="cnm-btn cnm-btn-sm cnm-s-bg-rgba-78-205-196-0p15 cnm-s-b-1px-solid-rgba-78-205-196-0p3 cnm-s-c-teal">🗺️ Practice Map</a>' +
                            '</div>' +
                        '</div>';
                        submitBar.outerHTML = completedHtml;
                    }

                    // Update status pill
                    var statusPill = document.querySelector('.cnm-attempt-status-pill');
                    if (statusPill) {
                        statusPill.className = 'cnm-attempt-status-pill status-completed';
                        statusPill.textContent = 'Attempt #' + (res.data.attempt_number || 1) + ': Completed';
                    }

                    slOnWorkspaceSubmitted(res.data.breakdown || null);

                    // Decorate correct/incorrect
                    if (res.data.breakdown) {
                        for (var qKey in res.data.breakdown) {
                            var bInfo = res.data.breakdown[qKey];
                            var block = document.getElementById('question-block-' + qKey);
                            if (block && bInfo.correct_choice_id) {
                                var correctRadio = block.querySelector('input[value="' + bInfo.correct_choice_id + '"]');
                                if (correctRadio) {
                                    var correctOpt = correctRadio.closest('.cnm-choice-option');
                                    if (correctOpt) correctOpt.classList.add('choice-correct');
                                }
                                if (!bInfo.is_correct && bInfo.selected_choice) {
                                    var wrongRadio = block.querySelector('input[value="' + bInfo.selected_choice + '"]');
                                    if (wrongRadio) {
                                        var wrongOpt = wrongRadio.closest('.cnm-choice-option');
                                        if (wrongOpt) wrongOpt.classList.add('choice-incorrect');
                                    }
                                }
                            }
                        }
                    }
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit DPP Practice Set';
                    if (window.CNMUI) window.CNMUI.toast(res.data && res.data.message ? res.data.message : 'Error submitting practice set. Please try again.', 'error');
                }
            }).catch(function(err) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit DPP Practice Set';
                console.error('Submission error:', err);
            });
        }
    });

    // ---- Server-Persisted Rough-Work / Calculation Scratchpad Canvas ----
    if (!isParentView) {
        var rpToggleBtn = document.getElementById('cnmRoughPadToggleBtn');
        var rpCloseBtn = document.getElementById('cnmRoughPadCloseBtn');
        var rpDrawer = document.getElementById('cnmRoughPadDrawer');
        var rpWrap = document.getElementById('cnmRoughCanvasWrap');
        var rpCanvas = document.getElementById('cnmRoughPadCanvas');
        var rpEraserBtn = document.getElementById('cnmRoughPadEraserBtn');
        var rpUndoBtn = document.getElementById('cnmRoughPadUndoBtn');
        var rpUndoCount = document.getElementById('cnmRoughUndoCount');
        var rpClearBtn = document.getElementById('cnmRoughPadClearBtn');
        var rpSyncStatusEl = document.getElementById('cnmRoughPadSyncStatus');
        var rpSwatchBtns = rpDrawer ? Array.prototype.slice.call(rpDrawer.querySelectorAll('.cnm-rough-swatch-btn[data-ink-color]')) : [];
        var rpInitialData = <?php echo wp_json_encode(!$isParentView ? ($rough_pad ?? ['strokes' => [], 'base_image' => '']) : ['strokes' => [], 'base_image' => '']); ?>;

        if (rpToggleBtn && rpDrawer && rpWrap && rpCanvas && rpCanvas.getContext) {
            var rpCtx = rpCanvas.getContext('2d');
            var MAX_UNDO_STROKES = 10;
            var rpInkColor = '#F2B84B';
            var rpIsEraser = false;
            var rpIsDrawing = false;
            var rpActivePointerId = null;
            var rpUndoStrokes = Array.isArray(rpInitialData && rpInitialData.strokes) ? rpInitialData.strokes.slice() : [];
            var rpCurrentStroke = null;
            var rpCssWidth = 0;
            var rpCssHeight = 0;
            var rpBaseCanvas = document.createElement('canvas');
            var rpBaseCtx = rpBaseCanvas.getContext('2d');
            var rpHasBase = false;
            var rpPendingBaseUrl = (rpInitialData && typeof rpInitialData.base_image === 'string' && rpInitialData.base_image.indexOf('data:image/png;base64,') === 0) ? rpInitialData.base_image : '';
            var rpSaveTimer = null;
            var rpIsDirty = false;
            var rpSaveSeq = 0;

            function setRoughSyncStatus(label) {
                if (rpSyncStatusEl) {
                    rpSyncStatusEl.textContent = 'HiDPI grid · ' + label;
                }
            }

            function buildRoughPadPayload() {
                var baseImg = '';
                if (rpPendingBaseUrl) {
                    baseImg = rpPendingBaseUrl;
                } else if (rpHasBase && rpBaseCanvas.width > 0 && rpBaseCanvas.height > 0) {
                    try {
                        baseImg = rpBaseCanvas.toDataURL('image/png');
                    } catch (_) {
                        baseImg = '';
                    }
                }
                return {
                    strokes: rpUndoStrokes.slice(),
                    base_image: baseImg
                };
            }

            function saveRoughPadToServer(keepAlive) {
                if (!rpIsDirty && !keepAlive) return;
                rpSaveSeq++;
                var mySeq = rpSaveSeq;
                rpIsDirty = false;
                setRoughSyncStatus('Saving…');
                var payload = buildRoughPadPayload();
                fetch('/wp-json/cnm-dashboard/v1/reinforce/workspace/' + lessonId + '/rough-pad', {
                    method: 'POST',
                    credentials: 'same-origin',
                    keepalive: !!keepAlive,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify(payload)
                }).then(function(r) {
                    if (mySeq !== rpSaveSeq) return;
                    if (r.ok) {
                        setRoughSyncStatus('Saved to account');
                    } else {
                        rpIsDirty = true;
                        setRoughSyncStatus('Save failed — local draft kept');
                    }
                }).catch(function() {
                    if (mySeq !== rpSaveSeq) return;
                    rpIsDirty = true;
                    setRoughSyncStatus('Offline — local draft kept');
                });
            }

            function scheduleRoughPadSave() {
                rpIsDirty = true;
                setRoughSyncStatus('Unsaved…');
                if (rpSaveTimer) clearTimeout(rpSaveTimer);
                rpSaveTimer = setTimeout(function() {
                    rpSaveTimer = null;
                    saveRoughPadToServer(false);
                }, 450);
            }

            function clearRoughPadOnServer() {
                if (rpSaveTimer) {
                    clearTimeout(rpSaveTimer);
                    rpSaveTimer = null;
                }
                rpSaveSeq++;
                var mySeq = rpSaveSeq;
                rpIsDirty = false;
                setRoughSyncStatus('Clearing…');
                fetch('/wp-json/cnm-dashboard/v1/reinforce/workspace/' + lessonId + '/rough-pad', {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        'X-WP-Nonce': restNonce
                    }
                }).then(function(r) {
                    if (mySeq !== rpSaveSeq) return;
                    setRoughSyncStatus(r.ok ? 'Cleared' : 'Clear failed');
                }).catch(function() {
                    if (mySeq !== rpSaveSeq) return;
                    setRoughSyncStatus('Offline — clear pending');
                });
            }

            function hydratePendingBaseImage() {
                if (!rpPendingBaseUrl || !rpBaseCtx || !rpCssWidth || !rpCssHeight) return;
                var url = rpPendingBaseUrl;
                var img = new Image();
                img.onload = function() {
                    if (!rpBaseCtx || !rpCssWidth || !rpCssHeight) return;
                    rpBaseCtx.save();
                    rpBaseCtx.globalCompositeOperation = 'source-over';
                    rpBaseCtx.clearRect(0, 0, rpCssWidth, rpCssHeight);
                    rpBaseCtx.drawImage(img, 0, 0, rpCssWidth, rpCssHeight);
                    rpBaseCtx.restore();
                    rpHasBase = true;
                    rpPendingBaseUrl = '';
                    redrawRoughCanvas();
                };
                img.src = url;
            }

            window.addEventListener('pagehide', function() {
                if (rpIsDirty) {
                    saveRoughPadToServer(true);
                }
            });

            function syncUndoState() {
                if (rpUndoBtn) {
                    rpUndoBtn.disabled = rpUndoStrokes.length === 0;
                }
                if (rpUndoCount) {
                    rpUndoCount.textContent = rpUndoStrokes.length > 0 ? '(' + rpUndoStrokes.length + ')' : '';
                }
            }

            function drawStrokeSegment(ctx, stroke, w, h) {
                if (!ctx || !stroke || !stroke.points || stroke.points.length === 0) return;
                ctx.save();
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                if (stroke.eraser) {
                    ctx.globalCompositeOperation = 'destination-out';
                    ctx.strokeStyle = 'rgba(0,0,0,1)';
                    ctx.fillStyle = 'rgba(0,0,0,1)';
                    ctx.lineWidth = stroke.width || 18;
                } else {
                    ctx.globalCompositeOperation = 'source-over';
                    ctx.strokeStyle = stroke.color || '#F2B84B';
                    ctx.fillStyle = stroke.color || '#F2B84B';
                    ctx.lineWidth = stroke.width || 2.6;
                }
                var pts = stroke.points;
                if (pts.length === 1) {
                    ctx.beginPath();
                    ctx.arc(pts[0].x * w, pts[0].y * h, (ctx.lineWidth * 0.5), 0, Math.PI * 2);
                    ctx.fill();
                } else {
                    ctx.beginPath();
                    ctx.moveTo(pts[0].x * w, pts[0].y * h);
                    for (var i = 1; i < pts.length; i++) {
                        ctx.lineTo(pts[i].x * w, pts[i].y * h);
                    }
                    ctx.stroke();
                }
                ctx.restore();
            }

            function redrawRoughCanvas() {
                if (!rpCtx || !rpCssWidth || !rpCssHeight) return;
                var dpr = Math.max(1, window.devicePixelRatio || 1);
                rpCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
                rpCtx.clearRect(0, 0, rpCssWidth, rpCssHeight);
                if (rpHasBase && rpBaseCanvas.width > 0 && rpBaseCanvas.height > 0) {
                    rpCtx.save();
                    rpCtx.globalCompositeOperation = 'source-over';
                    rpCtx.drawImage(rpBaseCanvas, 0, 0, rpCssWidth, rpCssHeight);
                    rpCtx.restore();
                }
                for (var i = 0; i < rpUndoStrokes.length; i++) {
                    drawStrokeSegment(rpCtx, rpUndoStrokes[i], rpCssWidth, rpCssHeight);
                }
                if (rpCurrentStroke) {
                    drawStrokeSegment(rpCtx, rpCurrentStroke, rpCssWidth, rpCssHeight);
                }
            }

            function sizeRoughCanvas() {
                if (rpDrawer.hidden) return;
                var rect = rpWrap.getBoundingClientRect();
                var targetW = Math.max(120, Math.round(rect.width || rpWrap.clientWidth || 280));
                var targetH = window.innerWidth <= 420 ? 220 : 270;
                var dpr = Math.max(1, window.devicePixelRatio || 1);
                var nextPxW = Math.round(targetW * dpr);
                var nextPxH = Math.round(targetH * dpr);
                if (rpCssWidth === targetW && rpCssHeight === targetH && rpCanvas.width === nextPxW && rpCanvas.height === nextPxH) {
                    return;
                }
                var prevBase = null;
                if (rpHasBase && rpBaseCanvas.width > 0 && rpBaseCanvas.height > 0) {
                    prevBase = document.createElement('canvas');
                    prevBase.width = rpBaseCanvas.width;
                    prevBase.height = rpBaseCanvas.height;
                    var prevCtx = prevBase.getContext('2d');
                    if (prevCtx) prevCtx.drawImage(rpBaseCanvas, 0, 0);
                }
                rpCssWidth = targetW;
                rpCssHeight = targetH;
                rpCanvas.width = nextPxW;
                rpCanvas.height = nextPxH;
                rpCanvas.style.width = '100%';
                rpCanvas.style.height = targetH + 'px';

                rpBaseCanvas.width = rpCanvas.width;
                rpBaseCanvas.height = rpCanvas.height;
                if (rpBaseCtx) {
                    rpBaseCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    rpBaseCtx.clearRect(0, 0, targetW, targetH);
                    if (prevBase) {
                        rpBaseCtx.drawImage(prevBase, 0, 0, targetW, targetH);
                    }
                }
                redrawRoughCanvas();
                hydratePendingBaseImage();
            }

            function bakeOldestStrokeIfNeeded() {
                if (rpUndoStrokes.length <= MAX_UNDO_STROKES) return;
                var oldest = rpUndoStrokes.shift();
                if (oldest && rpBaseCtx && rpCssWidth && rpCssHeight) {
                    drawStrokeSegment(rpBaseCtx, oldest, rpCssWidth, rpCssHeight);
                    rpHasBase = true;
                }
            }

            function pointFromPointerEvent(e) {
                var rect = rpCanvas.getBoundingClientRect();
                var w = Math.max(1, rect.width || rpCssWidth || 1);
                var h = Math.max(1, rect.height || rpCssHeight || 1);
                return {
                    x: Math.max(0, Math.min(1, (e.clientX - rect.left) / w)),
                    y: Math.max(0, Math.min(1, (e.clientY - rect.top) / h))
                };
            }

            function setRoughPadOpen(open) {
                rpDrawer.hidden = !open;
                rpDrawer.classList.toggle('is-open', open);
                rpToggleBtn.classList.toggle('is-active', open);
                rpToggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
                rpCanvas.style.touchAction = open ? 'none' : '';
                if (open) {
                    sizeRoughCanvas();
                    syncUndoState();
                }
            }

            rpToggleBtn.addEventListener('click', function() {
                setRoughPadOpen(rpDrawer.hidden);
            });
            if (rpCloseBtn) {
                rpCloseBtn.addEventListener('click', function() {
                    setRoughPadOpen(false);
                });
            }

            rpSwatchBtns.forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var nextColor = btn.getAttribute('data-ink-color') || '#F2B84B';
                    rpInkColor = nextColor;
                    rpIsEraser = false;
                    rpSwatchBtns.forEach(function(s) {
                        var active = (s === btn);
                        s.classList.toggle('is-active', active);
                        s.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                    if (rpEraserBtn) {
                        rpEraserBtn.classList.remove('is-active');
                        rpEraserBtn.setAttribute('aria-pressed', 'false');
                    }
                });
            });

            if (rpEraserBtn) {
                rpEraserBtn.addEventListener('click', function() {
                    rpIsEraser = !rpIsEraser;
                    rpEraserBtn.classList.toggle('is-active', rpIsEraser);
                    rpEraserBtn.setAttribute('aria-pressed', rpIsEraser ? 'true' : 'false');
                    if (!rpIsEraser) {
                        rpSwatchBtns.forEach(function(s) {
                            var match = (s.getAttribute('data-ink-color') === rpInkColor);
                            s.classList.toggle('is-active', match);
                            s.setAttribute('aria-pressed', match ? 'true' : 'false');
                        });
                    } else {
                        rpSwatchBtns.forEach(function(s) {
                            s.classList.remove('is-active');
                            s.setAttribute('aria-pressed', 'false');
                        });
                    }
                });
            }

            if (rpUndoBtn) {
                rpUndoBtn.addEventListener('click', function() {
                    if (rpUndoStrokes.length === 0) return;
                    rpUndoStrokes.pop();
                    syncUndoState();
                    redrawRoughCanvas();
                    scheduleRoughPadSave();
                });
            }

            if (rpClearBtn) {
                rpClearBtn.addEventListener('click', function() {
                    rpUndoStrokes = [];
                    rpCurrentStroke = null;
                    rpHasBase = false;
                    rpPendingBaseUrl = '';
                    if (rpBaseCtx && rpCssWidth && rpCssHeight) {
                        rpBaseCtx.clearRect(0, 0, rpCssWidth, rpCssHeight);
                    }
                    syncUndoState();
                    redrawRoughCanvas();
                    clearRoughPadOnServer();
                });
            }

            rpCanvas.addEventListener('pointerdown', function(e) {
                if (rpDrawer.hidden) return;
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                e.preventDefault();
                sizeRoughCanvas();
                rpIsDrawing = true;
                rpActivePointerId = e.pointerId;
                try {
                    if (rpCanvas.setPointerCapture) rpCanvas.setPointerCapture(e.pointerId);
                } catch (_) {}
                rpCurrentStroke = {
                    color: rpInkColor,
                    eraser: rpIsEraser,
                    width: rpIsEraser ? 18 : 2.6,
                    points: [pointFromPointerEvent(e)]
                };
                redrawRoughCanvas();
            });

            rpCanvas.addEventListener('pointermove', function(e) {
                if (!rpIsDrawing || !rpCurrentStroke) return;
                if (rpActivePointerId !== null && e.pointerId !== rpActivePointerId) return;
                e.preventDefault();
                rpCurrentStroke.points.push(pointFromPointerEvent(e));
                redrawRoughCanvas();
            });

            function finishRoughStroke(e) {
                if (!rpIsDrawing) return;
                if (e && rpActivePointerId !== null && e.pointerId !== undefined && e.pointerId !== rpActivePointerId) return;
                var hadStroke = !!(rpCurrentStroke && rpCurrentStroke.points.length > 0);
                if (hadStroke) {
                    rpUndoStrokes.push(rpCurrentStroke);
                    bakeOldestStrokeIfNeeded();
                }
                rpCurrentStroke = null;
                rpIsDrawing = false;
                rpActivePointerId = null;
                syncUndoState();
                redrawRoughCanvas();
                if (hadStroke) {
                    scheduleRoughPadSave();
                }
            }

            rpCanvas.addEventListener('pointerup', finishRoughStroke);
            rpCanvas.addEventListener('pointercancel', finishRoughStroke);
            window.addEventListener('pointerup', finishRoughStroke);
            window.addEventListener('resize', function() {
                if (!rpDrawer.hidden) sizeRoughCanvas();
            });
            if (window.ResizeObserver) {
                var rpResizeObs = new ResizeObserver(function() {
                    if (!rpDrawer.hidden) sizeRoughCanvas();
                });
                rpResizeObs.observe(rpWrap);
            }
        }
    }

    if (typeof window.cnmRenderMath === 'function') {
        window.cnmRenderMath();
    }
})();
</script>
