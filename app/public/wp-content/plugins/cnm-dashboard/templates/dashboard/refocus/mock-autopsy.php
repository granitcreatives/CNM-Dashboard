<?php
/**
 * Component: REFOCUS -> Mock Test Autopsy Engine V1
 * Theme: Black / Gold Premium Student Shell (#D6AF36)
 * 
 * Purpose: Existing test result → recorded mistakes → evidence-based observations → corrective tasks → follow-up practice.
 * 
 * Invariants & Requirements:
 * - Links to authoritative saved test attempts from wp_cnm_test_scores(score_id)
 * - Separate persistence from historical test scores
 * - Honest partial coverage metrics: never extrapolates partial mistakes to entire paper
 * - Never infers percentile or rank from raw marks; labels source clearly
 * - Exact non-double-counting marks accounting (+4 / -1 = 5 marks diff: 4 unearned + 1 penalty)
 * - Single primary cause per question so cause distributions reconcile to total difference
 * - Up to 3 deterministic observations obeying minimum sample product rule (>= 3 mistakes)
 * - Reconciliation warning banner when reviewed entries conflict with saved attempt totals
 * - Concurrency-safe corrective task publishing to Weekly Power Planner (expected_revision, lock, duplicate protection)
 * - Completion recorded as "Corrective task completed" (not "Mistake resolved")
 * - 1-click addition to Review Queue for recall/concept gaps
 * - Follow-up practice logging (distinguishing re-solving original vs new practice)
 * - Strict student ownership validation
 * 
 * Variables:
 * - $dto: DashboardDTO
 */

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$repo = cnm_app(\CNM\Dashboard\Database\MockAutopsyRepository::class);
$tests = $repo ? $repo->getStudentTests($studentId) : [];

$selectedScoreId = 0;
if (!empty($tests)) {
    // Check if score_id passed via query param, else default to latest test
    $reqScoreId = isset($_GET['score_id']) ? (int) $_GET['score_id'] : 0;
    foreach ($tests as $t) {
        if ($t['score_id'] === $reqScoreId) {
            $selectedScoreId = $reqScoreId;
            break;
        }
    }
    if (!$selectedScoreId) {
        $selectedScoreId = (int) $tests[0]['score_id'];
    }
}

$autopsyData = ($selectedScoreId > 0 && $repo) ? $repo->getAutopsyDetail($selectedScoreId, $studentId) : null;
$restNonce = wp_create_nonce('wp_rest');
cnm_enqueue_print_style('css/refocus-widgets.css', 'cnm-refocus-widgets');
?>

<div class="cnm-autopsy-wrapper" id="refocusAutopsyWrapper"
     data-student-id="<?php echo esc_attr($studentId); ?>"
     data-score-id="<?php echo esc_attr($selectedScoreId); ?>">


    <!-- Connected REFOCUS Mock Autopsy v1 Workspace Banner -->
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3 cnm-bg-backdrop cnm-border-gold cnm-radius-md cnm-pad-card-sm">
        <div>
            <strong class="cnm-text-bright cnm-fs-md">Connected REFOCUS Mock Autopsy Workspace</strong>
            <div class="cnm-u-color-muted cnm-fs-sm cnm-mt-1">Analyse completed REINFORCE assessments and manual test logs with question-level classifications and planner linkage.</div>
        </div>
        <a href="<?php echo esc_url($selectedScoreId > 0 ? add_query_arg('score_id', $selectedScoreId, site_url('/dashboard/refocus/mock-autopsy')) : site_url('/dashboard/refocus/mock-autopsy')); ?>"
           class="cnm-autopsy-btn-gold">
            Open Mock Autopsy Workspace &rarr;
        </a>
    </div>

    <!-- 1. HERO HEADER BAR -->
    <div class="cnm-autopsy-header-bar">
        <div class="cnm-autopsy-title-block">
            <div class="cnm-autopsy-icon-badge">🔍</div>
            <div>
                <h1 class="cnm-autopsy-main-title">Mock Test Autopsy Engine</h1>
                <p class="cnm-autopsy-sub-title">Understand every mistake. Fix the leaks. Gain the marks.</p>
            </div>
        </div>

        <div class="cnm-autopsy-chips">
            <div class="cnm-autopsy-chip">
                <span class="cnm-autopsy-chip-lbl">Aspirant</span>
                <span class="cnm-autopsy-chip-val cnm-u-text-gold"><?php echo esc_html($dto->userName ?? 'Student'); ?></span>
            </div>
            <div class="cnm-autopsy-chip">
                <span class="cnm-autopsy-chip-lbl">Saved Tests</span>
                <span class="cnm-autopsy-chip-val"><?php echo count($tests); ?> Attempt<?php echo count($tests) === 1 ? '' : 's'; ?></span>
            </div>
            <div class="cnm-autopsy-chip">
                <span class="cnm-autopsy-chip-lbl">Scope</span>
                <?php
                $scopeRaw = $autopsyData['test']['test_scope'] ?? 'Full syllabus';
                $formattedScope = ucfirst(str_replace('_', ' ', strtolower($scopeRaw)));
                if (empty($formattedScope) || $formattedScope === 'Full syllabus') {
                    $formattedScope = 'Full syllabus';
                }
                ?>
                <span class="cnm-autopsy-chip-val" id="cnmHeaderScopeVal"><?php echo esc_html($formattedScope); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. TOOLBAR: TEST SELECTOR & SHORTCUTS -->
    <div class="cnm-autopsy-toolbar">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap cnm-flex-1 cnm-min-w-0 cnm-max-w-full">
            <label for="cnmAutopsyTestSelect" class="cnm-fs-sm cnm-u-font-bold cnm-u-color-muted cnm-nowrap">Select Test Attempt:</label>
            <select id="cnmAutopsyTestSelect" class="cnm-autopsy-select cnm-min-w-0 cnm-max-w-full cnm-u-w-full">
                <?php if (empty($tests)): ?>
                    <option value="">No tests logged yet</option>
                <?php else: ?>
                    <?php foreach ($tests as $t): 
                        $isSelected = ($t['score_id'] === $selectedScoreId);
                        $dispName = esc_html($t['display_name']);
                        $scoreTxt = "Score: " . $t['score_obtained'] . " / " . $t['max_marks'];
                        $dateTxt = esc_html($t['attempt_date']);
                    ?>
                        <option value="<?php echo (int) $t['score_id']; ?>" <?php echo $isSelected ? 'selected' : ''; ?>>
                            <?php echo "{$dateTxt} • {$dispName} ({$scoreTxt})"; ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
        </div>

        <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
            <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-autopsy-btn-secondary" title="Record a new test score in the authoritative test log">
                <span>➕</span> Log Test Result
            </a>
            <?php if (!empty($autopsyData)): ?>
            <button type="button" class="cnm-autopsy-btn-gold" id="cnmBtnOpenFastEntry">
                <span>⚡</span> Fast Mistake Entry
            </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($tests)): ?>
    <!-- EMPTY STATE: NO TESTS IN DB -->
    <div class="cnm-autopsy-card cnm-u-text-center cnm-pad-card-lg">
        <div class="cnm-fs-hero cnm-u-mb-3">📊</div>
        <h2 class="cnm-fs-xl cnm-fw-extrabold cnm-text-white cnm-mb-2">No Test Attempts Logged Yet</h2>
        <p class="cnm-fs-md cnm-u-color-muted cnm-max-w-sm cnm-mx-auto cnm-mb-5 cnm-leading-normal">
            Mock Autopsy links to your saved test scores from the authoritative test log.
            Log your first test attempt with total marks, subject scores, and question counts to diagnose mistakes and fix score leaks.
        </p>
        <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-autopsy-btn-gold cnm-fs-md cnm-pad-btn-lg">
            ➕ Log Your First Test Result
        </a>
    </div>
    <?php else: 
        $test = $autopsyData['test'];
        $metrics = $autopsyData['metrics'];
        $marks = $autopsyData['marks'];
        $reconciliation = $autopsyData['reconciliation'];
        $observations = $autopsyData['observations'];
        $suggested = $autopsyData['suggested'];
        $items = $autopsyData['items'];
        $followups = $autopsyData['followups'];
    ?>

    <!-- 3. TEST OVERVIEW CARD -->
    <div class="cnm-autopsy-card">
        <div class="cnm-autopsy-card-header">
            <h3 class="cnm-autopsy-section-title">
                <span>📋</span> Saved Test Result Overview
            </h3>
            <span class="cnm-autopsy-badge cnm-bg-gold-soft cnm-u-text-gold cnm-border">
                Saved test result
            </span>
        </div>

        <div class="cnm-u-grid cnm-grid-auto-sm cnm-gap-3 cnm-u-mb-4">
            <div>
                <span class="cnm-autopsy-chip-lbl">Test Name</span>
                <div id="cnmTestNameVal" class="cnm-fs-body cnm-fw-extrabold cnm-text-white cnm-mt-1"><?php echo esc_html($test['display_name']); ?></div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Attempt Date</span>
                <div id="cnmTestDateVal" class="cnm-fs-base cnm-u-font-bold cnm-u-color-secondary cnm-mt-1"><?php echo esc_html($test['attempt_date']); ?></div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Score Obtained</span>
                <div id="cnmTestScoreVal" class="cnm-fs-xl cnm-fw-black cnm-u-text-gold cnm-mt-1">
                    <?php echo esc_html((string) $test['score_obtained']); ?> <span class="cnm-fs-sm cnm-u-color-muted cnm-u-font-semi">/ <?php echo esc_html((string) $test['max_marks']); ?> (<?php echo esc_html((string) $test['score_percentage']); ?>%)</span>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Total Paper Questions</span>
                <div id="cnmPaperQuestionsVal" class="cnm-fs-body cnm-fw-extrabold cnm-text-white cnm-mt-1">
                    <?php echo $test['total_paper_questions'] > 0 ? "{$test['total_paper_questions']} Questions" : "Not specified"; ?>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Recorded Breakdown</span>
                <div id="cnmSavedBreakdownVal" class="cnm-fs-sm cnm-u-color-secondary cnm-u-mt-1">
                    <span class="cnm-u-text-success cnm-u-font-bold"><?php echo (int) $test['correct_count']; ?> Correct</span> • 
                    <span class="cnm-u-text-error cnm-u-font-bold"><?php echo (int) $test['incorrect_count']; ?> Incorrect</span> • 
                    <span class="cnm-u-text-warning cnm-u-font-bold"><?php echo (int) $test['unattempted_count']; ?> Unattempted</span>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Percentile</span>
                <div id="cnmPercentileVal" class="cnm-fs-md cnm-u-color-secondary cnm-u-mt-1">
                    <?php 
                    // Honest percentile labeling: only display if verified in record; NEVER infer from raw marks!
                    if (!empty($test['percentile_recorded'])) {
                        echo '<strong style="color: #34D399;">' . esc_html($test['percentile_recorded']) . 'th</strong> <span style="font-size: 11.5px; color: #94A3B8;">(Source: Saved Test Result)</span>';
                    } else {
                        echo '<span>Percentile not recorded</span> <span title="Percentile is only displayed when officially recorded on the test score. Inferring percentile from raw marks is disabled for accuracy." style="cursor: help; color: #94A3B8; margin-left: 4px; font-size: 13px;">ℹ️</span>';
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. RECONCILIATION WARNING BANNER (CONDITIONAL) -->
    <div id="cnmReconciliationBanner" class="cnm-autopsy-reconciliation-alert" style="<?php echo $reconciliation['has_conflict'] ? '' : 'display: none;'; ?>">
        <div class="cnm-fs-2xl cnm-leading-none">⚠️</div>
        <div class="cnm-flex-1">
            <strong class="cnm-text-gold cnm-fs-md">Reconciliation Notice: Reviewed Counts Conflict with Saved Test Totals</strong>
            <ul id="cnmReconciliationList" class="cnm-mt-2 cnm-p-0">
                <?php foreach ($reconciliation['conflict_messages'] as $msg): ?>
                    <li><?php echo esc_html($msg); ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="cnm-fs-xs cnm-u-color-secondary cnm-mt-2">
                Please verify question numbers and outcome types. Partial analysis is fully supported, but reviewed counts should not exceed total paper counts.
            </div>
        </div>
    </div>

    <!-- 5. HONEST PARTIAL COVERAGE & ACCURACY METRICS GRID -->
    <div class="cnm-autopsy-grid-4">
        <!-- Card 1: Partial Coverage -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Reviewed Coverage</span>
            <div id="cnmCoverageVal" class="cnm-fs-3xl cnm-fw-black cnm-u-text-gold cnm-mt-2 cnm-mb-1">
                <?php 
                if ($metrics['coverage_percentage'] !== null) {
                    echo "{$metrics['coverage_percentage']}%";
                } else {
                    echo "{$metrics['reviewed_count']} Questions";
                }
                ?>
            </div>
            <div id="cnmCoverageSub" class="cnm-fs-xs cnm-u-color-muted">
                <?php 
                if ($metrics['total_paper_questions'] > 0) {
                    echo "{$metrics['reviewed_count']} of {$metrics['total_paper_questions']} paper questions reviewed";
                } else {
                    echo "Paper question count not recorded";
                }
                ?>
            </div>
            <div class="cnm-fs-xs cnm-u-color-muted cnm-mt-2 cnm-italic">
                Never extrapolated: reflects reviewed questions only.
            </div>
        </div>

        <!-- Card 2: Fully Correct Rate & Credit Earned -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Fully Correct Rate</span>
            <div id="cnmAccuracyVal" class="cnm-fs-3xl cnm-fw-black cnm-u-text-success cnm-mt-2 cnm-mb-1">
                <?php 
                if ($metrics['fully_correct_rate'] !== null) {
                    echo "{$metrics['fully_correct_rate']}%";
                } else {
                    echo "<span class='cnm-fs-base cnm-u-color-muted'>Unavailable</span>";
                }
                ?>
            </div>
            <div id="cnmAccuracySub" class="cnm-fs-xs cnm-u-color-muted">
                <?php 
                if ($metrics['reviewed_attempted'] > 0) {
                    echo "{$metrics['reviewed_correct']} fully correct of {$metrics['reviewed_attempted']} attempted reviewed questions";
                } else {
                    echo "0 attempted questions reviewed (denominator unavailable)";
                }
                ?>
            </div>
            <div id="cnmCreditEarnedBox" class="cnm-fs-xs cnm-u-color-secondary cnm-mt-2 cnm-pt-2 cnm-border-t">
                Credit earned: <strong id="cnmCreditEarnedVal" class="cnm-u-text-warning"><?php 
                    echo ($metrics['credit_earned_on_reviewed_attempts'] !== null) 
                        ? "{$metrics['credit_earned_on_reviewed_attempts']}%" 
                        : 'Unavailable'; 
                ?></strong>
                <span id="cnmCreditEarnedSub" class="cnm-fs-xs cnm-u-color-muted">
                    (<?php echo esc_html((string) $metrics['attempted_awarded_marks_sum']); ?> / <?php echo esc_html((string) $metrics['attempted_max_marks_sum']); ?> marks on marked attempts)
                </span>
            </div>
            <div class="cnm-fs-xs cnm-u-color-muted cnm-u-mt-1 cnm-italic">
                Excludes unattempted & unknown. Credit reflects net marks after negative marking penalties.
            </div>
        </div>

        <!-- Card 3: Mistakes Reviewed -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Mistakes Reviewed</span>
            <div id="cnmMistakesCountVal" class="cnm-fs-3xl cnm-fw-black cnm-u-text-error cnm-mt-2 cnm-mb-1">
                <?php echo (int) $metrics['mistakes_count']; ?>
            </div>
            <div id="cnmMistakesSub" class="cnm-fs-xs cnm-u-color-muted">
                <?php echo "{$metrics['reviewed_incorrect']} incorrect • {$metrics['reviewed_partially_correct']} partial • {$metrics['reviewed_unattempted']} unattempted"; ?>
            </div>
            <div class="cnm-fs-xs cnm-u-color-muted cnm-mt-2">
                Top cause: <strong id="cnmTopCauseVal" class="cnm-text-gold-strong"><?php echo esc_html($metrics['top_primary_cause_display'] ?? $metrics['top_primary_cause'] ?? 'None recorded'); ?></strong>
            </div>
        </div>

        <!-- Card 4: Corrective Action Status -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Corrective Actions</span>
            <div id="cnmActionsVal" class="cnm-fs-3xl cnm-fw-black cnm-text-purple cnm-mt-2 cnm-mb-1">
                <?php echo (int) $metrics['published_tasks_count']; ?> <span class="cnm-fs-base cnm-u-color-muted">/ <?php echo (int) $metrics['mistakes_count']; ?></span>
            </div>
            <div id="cnmActionsSub" class="cnm-fs-xs cnm-u-color-muted">
                <?php echo "{$metrics['published_tasks_count']} scheduled in Planner • {$metrics['linked_review_queue_count']} in Review Queue"; ?>
            </div>
            <div class="cnm-fs-xs cnm-u-color-muted cnm-mt-2">
                Follow-up practice entries: <strong id="cnmFollowupCountVal" class="cnm-u-text-info"><?php echo count($followups); ?></strong>
            </div>
        </div>
    </div>

    <!-- 5.1 ALL 5 OUTCOMES SEPARATELY DISPLAYED -->
    <div class="cnm-bg-backdrop cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-mt-3 cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
        <div class="cnm-fs-sm cnm-fw-extrabold cnm-u-color-muted cnm-uppercase cnm-tracking-wider cnm-u-flex cnm-u-items-center cnm-gap-2">
            <span>📊</span> Reviewed outcomes:
        </div>
        <div id="cnmOutcomePillsWrap" class="cnm-u-flex cnm-u-flex-wrap cnm-gap-2 cnm-fs-sm">
            <span class="cnm-autopsy-badge cnm-badge-correct" id="pillCorrect">✓ Correct: <?php echo (int) $metrics['reviewed_correct']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-partial" id="pillPartial">🌓 Partial Credit: <?php echo (int) $metrics['reviewed_partially_correct']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-incorrect" id="pillIncorrect">✗ Incorrect: <?php echo (int) $metrics['reviewed_incorrect']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-unattempted" id="pillUnattempted">⏳ Unattempted: <?php echo (int) $metrics['reviewed_unattempted']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-unknown" id="pillUnknown">❓ Unknown: <?php echo (int) $metrics['reviewed_unknown']; ?></span>
        </div>
    </div>

    <?php require __DIR__ . '/partials/mock-autopsy-analysis.php'; ?>

    <?php require __DIR__ . '/partials/mock-autopsy-questions.php'; ?>

    <?php endif; ?>

    <?php require __DIR__ . '/partials/mock-autopsy-modals.php'; ?>

</div>

<!-- JAVASCRIPT CONTROLLER FOR MOCK AUTOPSY ENGINE V1 -->
<script type="application/json" id="cnmMaWidgetBootData"><?php echo wp_json_encode([
    'restNonce' => (string) ($restNonce ?? ''),
    'items'     => $items ?? [],
    'followups' => $followups ?? [],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/refocus-widgets.js', 'cnm-refocus-widgets', [], true); ?>
