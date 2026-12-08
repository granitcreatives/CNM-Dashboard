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
?>

<div class="cnm-autopsy-wrapper" id="refocusAutopsyWrapper"
     data-student-id="<?php echo esc_attr($studentId); ?>"
     data-score-id="<?php echo esc_attr($selectedScoreId); ?>">

    <style>
        .cnm-autopsy-wrapper {
            display: flex;
            flex-direction: column;
            gap: 20px;
            color: #F8FAFC;
            font-family: inherit;
            padding-bottom: 96px;
        }
        .cnm-autopsy-header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, rgba(20,20,22,0.95) 0%, rgba(12,12,14,0.98) 100%);
            border: 1px solid rgba(214, 175, 54, 0.25);
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.5);
            flex-wrap: wrap;
            gap: 16px;
        }
        .cnm-autopsy-title-block {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .cnm-autopsy-icon-badge {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            background: rgba(214, 175, 54, 0.12);
            border: 1px solid rgba(214, 175, 54, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: #D6AF36;
            flex-shrink: 0;
        }
        .cnm-autopsy-main-title {
            font-size: 20px;
            font-weight: 800;
            color: #FFFFFF;
            margin: 0 0 4px 0;
            letter-spacing: -0.02em;
        }
        .cnm-autopsy-sub-title {
            font-size: 13px;
            color: #94A3B8;
            margin: 0;
        }
        .cnm-autopsy-chips {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
        }
        .cnm-autopsy-chip {
            background: rgba(255,255,255,0.03);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 8px;
            padding: 8px 14px;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .cnm-autopsy-chip-lbl {
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #94A3B8;
            font-weight: 700;
        }
        .cnm-autopsy-chip-val {
            font-size: 13px;
            font-weight: 800;
            color: #F8FAFC;
        }
        .cnm-autopsy-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: rgba(18, 18, 20, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 10px;
            padding: 14px 18px;
            flex-wrap: wrap;
            gap: 12px;
            box-sizing: border-box;
            max-width: 100%;
        }
        .cnm-autopsy-btn-gold {
            background: linear-gradient(135deg, #D6AF36 0%, #B89228 100%);
            color: #0F172A;
            border: 1px solid #E5C358;
            font-weight: 800;
            font-size: 12px;
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .cnm-autopsy-btn-gold:hover {
            filter: brightness(1.1);
            transform: translateY(-1px);
        }
        .cnm-autopsy-btn-secondary {
            background: rgba(255, 255, 255, 0.04);
            color: #E2E8F0;
            border: 1px solid rgba(255, 255, 255, 0.12);
            font-weight: 700;
            font-size: 12px;
            padding: 8px 14px;
            border-radius: 6px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.2s ease;
        }
        .cnm-autopsy-btn-secondary:hover {
            background: rgba(255, 255, 255, 0.08);
            border-color: rgba(255, 255, 255, 0.2);
        }
        /* Balanced Summary Grid: 4 columns desktop, 2 columns tablet, 1 column mobile */
        .cnm-autopsy-grid-4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
        }
        @media (max-width: 1024px) {
            .cnm-autopsy-grid-4 {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        @media (max-width: 640px) {
            .cnm-autopsy-grid-4 {
                grid-template-columns: 1fr;
            }
        }
        .cnm-autopsy-card {
            background: rgba(15, 15, 17, 0.9);
            border: 1px solid rgba(255, 255, 255, 0.07);
            border-radius: 10px;
            padding: 18px 20px;
            position: relative;
        }
        .cnm-autopsy-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            padding-bottom: 8px;
        }
        .cnm-autopsy-section-title {
            font-size: 13px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #D6AF36;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .cnm-autopsy-reconciliation-alert {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.35);
            border-left: 4px solid #F59E0B;
            border-radius: 8px;
            padding: 14px 18px;
            display: flex;
            align-items: flex-start;
            gap: 12px;
            color: #FEF3C7;
            font-size: 12.5px;
            line-height: 1.5;
        }
        .cnm-autopsy-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            margin-top: 8px;
        }
        .cnm-autopsy-table th {
            text-align: left;
            padding: 10px 12px;
            color: #94A3B8;
            font-weight: 700;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 11.5px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .cnm-autopsy-table td {
            padding: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.04);
            color: #E2E8F0;
            vertical-align: top;
        }
        .cnm-autopsy-table tr:hover td {
            background: rgba(255, 255, 255, 0.015);
        }
        .cnm-autopsy-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }
        .cnm-badge-incorrect {
            background: rgba(239, 68, 68, 0.15);
            color: #F87171;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        .cnm-badge-unattempted {
            background: rgba(245, 158, 11, 0.15);
            color: #FBBF24;
            border: 1px solid rgba(245, 158, 11, 0.3);
        }
        .cnm-badge-correct {
            background: rgba(16, 185, 129, 0.15);
            color: #34D399;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        .cnm-badge-partial {
            background: rgba(168, 85, 247, 0.15);
            color: #C084FC;
            border: 1px solid rgba(168, 85, 247, 0.3);
        }
        .cnm-badge-unknown {
            background: rgba(148, 163, 184, 0.15);
            color: #94A3B8;
            border: 1px solid rgba(148, 163, 184, 0.3);
        }
        .cnm-badge-cause {
            background: rgba(214, 175, 54, 0.12);
            color: #FDE047;
            border: 1px solid rgba(214, 175, 54, 0.28);
        }
        .cnm-autopsy-modal-backdrop {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.75);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 99999;
            padding: 20px;
        }
        .cnm-autopsy-modal-box {
            background: #141417;
            border: 1px solid rgba(214, 175, 54, 0.3);
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.8);
            width: 100%;
            max-width: 620px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 24px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .cnm-autopsy-form-row {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .cnm-autopsy-form-row label {
            font-size: 11.5px;
            font-weight: 700;
            color: #94A3B8;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .cnm-autopsy-input, .cnm-autopsy-select, .cnm-autopsy-textarea {
            background: rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 6px;
            padding: 8px 12px;
            color: #FFFFFF;
            font-size: 13px;
            font-family: inherit;
        }
        .cnm-autopsy-input:focus, .cnm-autopsy-select:focus, .cnm-autopsy-textarea:focus {
            border-color: #D6AF36;
            outline: none;
            box-shadow: 0 0 0 2px rgba(214, 175, 54, 0.2);
        }
        #cnmAutopsyTestSelect {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            box-sizing: border-box;
            text-overflow: ellipsis;
            white-space: nowrap;
            overflow: hidden;
        }
        @media (max-width: 640px) {
            .cnm-autopsy-toolbar {
                flex-direction: column;
                align-items: stretch;
                padding: 12px;
            }
            .cnm-autopsy-toolbar > div {
                width: 100% !important;
                min-width: 0 !important;
                box-sizing: border-box;
            }
            #cnmAutopsyTestSelect {
                min-width: 0 !important;
                max-width: 100% !important;
                width: 100% !important;
            }
        }
    </style>

    <!-- Connected REFOCUS Mock Autopsy v1 Workspace Banner -->
    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3 cnm-s-bg-rgba-17-26-43-0p96 cnm-s-b-1px-solid-rgba-242-184-75-0p35 cnm-s-rad-10px cnm-s-p-14px-18px">
        <div>
            <strong class="cnm-s-c-ink-bright cnm-s-fs-13p5px">Connected REFOCUS Mock Autopsy Workspace</strong>
            <div class="cnm-u-color-muted cnm-s-fs-12px cnm-s-mt-2px">Analyse completed REINFORCE assessments and manual test logs with question-level classifications and planner linkage.</div>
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
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap cnm-s-fx-1 cnm-s-minw-0 cnm-s-maxw-100pct">
            <label for="cnmAutopsyTestSelect" class="cnm-s-fs-12px cnm-u-font-bold cnm-u-color-muted cnm-s-ws-nowrap">Select Test Attempt:</label>
            <select id="cnmAutopsyTestSelect" class="cnm-autopsy-select cnm-s-minw-0 cnm-s-maxw-100pct cnm-u-w-full">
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

        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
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
    <div class="cnm-autopsy-card cnm-u-text-center cnm-s-p-48px-24px">
        <div class="cnm-s-fs-36px cnm-u-mb-3">📊</div>
        <h2 class="cnm-s-fs-18px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-8px-0">No Test Attempts Logged Yet</h2>
        <p class="cnm-s-fs-13px cnm-u-color-muted cnm-s-maxw-520px cnm-s-m-0-auto-20px-auto cnm-s-lh-1p5">
            Mock Autopsy links to your saved test scores from the authoritative test log.
            Log your first test attempt with total marks, subject scores, and question counts to diagnose mistakes and fix score leaks.
        </p>
        <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-autopsy-btn-gold cnm-s-fs-13px cnm-s-p-10px-22px">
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
            <span class="cnm-autopsy-badge cnm-s-bg-rgba-214-175-54-0p15 cnm-u-text-gold cnm-s-b-1px-solid-rgba-214-175-54-0p3">
                Saved test result
            </span>
        </div>

        <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-180px-1fr cnm-s-g-14px cnm-u-mb-4">
            <div>
                <span class="cnm-autopsy-chip-lbl">Test Name</span>
                <div id="cnmTestNameVal" class="cnm-s-fs-15px cnm-s-fw-800 cnm-s-c-white cnm-s-mt-3px"><?php echo esc_html($test['display_name']); ?></div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Attempt Date</span>
                <div id="cnmTestDateVal" class="cnm-s-fs-14px cnm-u-font-bold cnm-u-color-secondary cnm-s-mt-3px"><?php echo esc_html($test['attempt_date']); ?></div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Score Obtained</span>
                <div id="cnmTestScoreVal" class="cnm-s-fs-18px cnm-s-fw-900 cnm-u-text-gold cnm-s-mt-2px">
                    <?php echo esc_html((string) $test['score_obtained']); ?> <span class="cnm-s-fs-12px cnm-u-color-muted cnm-u-font-semi">/ <?php echo esc_html((string) $test['max_marks']); ?> (<?php echo esc_html((string) $test['score_percentage']); ?>%)</span>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Total Paper Questions</span>
                <div id="cnmPaperQuestionsVal" class="cnm-s-fs-15px cnm-s-fw-800 cnm-s-c-white cnm-s-mt-3px">
                    <?php echo $test['total_paper_questions'] > 0 ? "{$test['total_paper_questions']} Questions" : "Not specified"; ?>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Recorded Breakdown</span>
                <div id="cnmSavedBreakdownVal" class="cnm-s-fs-12p5px cnm-u-color-secondary cnm-u-mt-1">
                    <span class="cnm-u-text-success cnm-u-font-bold"><?php echo (int) $test['correct_count']; ?> Correct</span> • 
                    <span class="cnm-u-text-error cnm-u-font-bold"><?php echo (int) $test['incorrect_count']; ?> Incorrect</span> • 
                    <span class="cnm-u-text-warning cnm-u-font-bold"><?php echo (int) $test['unattempted_count']; ?> Unattempted</span>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Percentile</span>
                <div id="cnmPercentileVal" class="cnm-s-fs-13px cnm-u-color-secondary cnm-u-mt-1">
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
        <div class="cnm-s-fs-20px cnm-s-lh-1">⚠️</div>
        <div class="cnm-s-fx-1">
            <strong class="cnm-s-c-amber cnm-s-fs-13px">Reconciliation Notice: Reviewed Counts Conflict with Saved Test Totals</strong>
            <ul id="cnmReconciliationList" class="cnm-s-m-6px-0-0-16px cnm-s-p-0">
                <?php foreach ($reconciliation['conflict_messages'] as $msg): ?>
                    <li><?php echo esc_html($msg); ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="cnm-s-fs-11px cnm-u-color-secondary cnm-s-mt-6px">
                Please verify question numbers and outcome types. Partial analysis is fully supported, but reviewed counts should not exceed total paper counts.
            </div>
        </div>
    </div>

    <!-- 5. HONEST PARTIAL COVERAGE & ACCURACY METRICS GRID -->
    <div class="cnm-autopsy-grid-4">
        <!-- Card 1: Partial Coverage -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Reviewed Coverage</span>
            <div id="cnmCoverageVal" class="cnm-s-fs-24px cnm-s-fw-900 cnm-u-text-gold cnm-s-m-6px-0-2px-0">
                <?php 
                if ($metrics['coverage_percentage'] !== null) {
                    echo "{$metrics['coverage_percentage']}%";
                } else {
                    echo "{$metrics['reviewed_count']} Questions";
                }
                ?>
            </div>
            <div id="cnmCoverageSub" class="cnm-s-fs-11p5px cnm-u-color-muted">
                <?php 
                if ($metrics['total_paper_questions'] > 0) {
                    echo "{$metrics['reviewed_count']} of {$metrics['total_paper_questions']} paper questions reviewed";
                } else {
                    echo "Paper question count not recorded";
                }
                ?>
            </div>
            <div class="cnm-s-fs-11px cnm-u-color-muted cnm-s-mt-6px cnm-s-fst-italic">
                Never extrapolated: reflects reviewed questions only.
            </div>
        </div>

        <!-- Card 2: Fully Correct Rate & Credit Earned -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Fully Correct Rate</span>
            <div id="cnmAccuracyVal" class="cnm-s-fs-24px cnm-s-fw-900 cnm-u-text-success cnm-s-m-6px-0-2px-0">
                <?php 
                if ($metrics['fully_correct_rate'] !== null) {
                    echo "{$metrics['fully_correct_rate']}%";
                } else {
                    echo "<span class='cnm-s-fs-14px cnm-u-color-muted'>Unavailable</span>";
                }
                ?>
            </div>
            <div id="cnmAccuracySub" class="cnm-s-fs-11p5px cnm-u-color-muted">
                <?php 
                if ($metrics['reviewed_attempted'] > 0) {
                    echo "{$metrics['reviewed_correct']} fully correct of {$metrics['reviewed_attempted']} attempted reviewed questions";
                } else {
                    echo "0 attempted questions reviewed (denominator unavailable)";
                }
                ?>
            </div>
            <div id="cnmCreditEarnedBox" class="cnm-s-fs-11p5px cnm-u-color-secondary cnm-s-mt-6px cnm-s-pt-6px cnm-s-bt-1px-solid-rgba-255-255-255-0p06">
                Credit earned: <strong id="cnmCreditEarnedVal" class="cnm-u-text-warning"><?php 
                    echo ($metrics['credit_earned_on_reviewed_attempts'] !== null) 
                        ? "{$metrics['credit_earned_on_reviewed_attempts']}%" 
                        : 'Unavailable'; 
                ?></strong>
                <span id="cnmCreditEarnedSub" class="cnm-s-fs-11px cnm-u-color-muted">
                    (<?php echo esc_html((string) $metrics['attempted_awarded_marks_sum']); ?> / <?php echo esc_html((string) $metrics['attempted_max_marks_sum']); ?> marks on marked attempts)
                </span>
            </div>
            <div class="cnm-s-fs-11px cnm-u-color-muted cnm-u-mt-1 cnm-s-fst-italic">
                Excludes unattempted & unknown. Credit reflects net marks after negative marking penalties.
            </div>
        </div>

        <!-- Card 3: Mistakes Reviewed -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Mistakes Reviewed</span>
            <div id="cnmMistakesCountVal" class="cnm-s-fs-24px cnm-s-fw-900 cnm-u-text-error cnm-s-m-6px-0-2px-0">
                <?php echo (int) $metrics['mistakes_count']; ?>
            </div>
            <div id="cnmMistakesSub" class="cnm-s-fs-11p5px cnm-u-color-muted">
                <?php echo "{$metrics['reviewed_incorrect']} incorrect • {$metrics['reviewed_partially_correct']} partial • {$metrics['reviewed_unattempted']} unattempted"; ?>
            </div>
            <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-mt-6px">
                Top cause: <strong id="cnmTopCauseVal" class="cnm-s-c-amber-bright"><?php echo esc_html($metrics['top_primary_cause_display'] ?? $metrics['top_primary_cause'] ?? 'None recorded'); ?></strong>
            </div>
        </div>

        <!-- Card 4: Corrective Action Status -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Corrective Actions</span>
            <div id="cnmActionsVal" class="cnm-s-fs-24px cnm-s-fw-900 cnm-s-c-purple-text cnm-s-m-6px-0-2px-0">
                <?php echo (int) $metrics['published_tasks_count']; ?> <span class="cnm-s-fs-14px cnm-u-color-muted">/ <?php echo (int) $metrics['mistakes_count']; ?></span>
            </div>
            <div id="cnmActionsSub" class="cnm-s-fs-11p5px cnm-u-color-muted">
                <?php echo "{$metrics['published_tasks_count']} scheduled in Planner • {$metrics['linked_review_queue_count']} in Review Queue"; ?>
            </div>
            <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-mt-6px">
                Follow-up practice entries: <strong id="cnmFollowupCountVal" class="cnm-u-text-info"><?php echo count($followups); ?></strong>
            </div>
        </div>
    </div>

    <!-- 5.1 ALL 5 OUTCOMES SEPARATELY DISPLAYED -->
    <div class="cnm-s-bg-rgba-15-15-17-0p7 cnm-s-b-1px-solid-rgba-255-255-255-0p08 cnm-s-rad-8px cnm-s-p-12px-18px cnm-s-mt-14px cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-u-gap-3">
        <div class="cnm-s-fs-12px cnm-s-fw-800 cnm-u-color-muted cnm-s-tt-uppercase cnm-s-ls-0p05em cnm-u-flex cnm-u-items-center cnm-s-g-6px">
            <span>📊</span> Reviewed outcomes:
        </div>
        <div id="cnmOutcomePillsWrap" class="cnm-u-flex cnm-u-flex-wrap cnm-s-g-10px cnm-s-fs-12px">
            <span class="cnm-autopsy-badge cnm-badge-correct" id="pillCorrect">✓ Correct: <?php echo (int) $metrics['reviewed_correct']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-partial" id="pillPartial">🌓 Partial Credit: <?php echo (int) $metrics['reviewed_partially_correct']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-incorrect" id="pillIncorrect">✗ Incorrect: <?php echo (int) $metrics['reviewed_incorrect']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-unattempted" id="pillUnattempted">⏳ Unattempted: <?php echo (int) $metrics['reviewed_unattempted']; ?></span>
            <span class="cnm-autopsy-badge cnm-badge-unknown" id="pillUnknown">❓ Unknown: <?php echo (int) $metrics['reviewed_unknown']; ?></span>
        </div>
    </div>

    <!-- 6. MARKS ACCOUNTING & REVIEWED SCORE BREAKDOWN -->
    <div class="cnm-autopsy-card">
        <div class="cnm-autopsy-card-header">
            <div>
                <h3 class="cnm-autopsy-section-title">
                    <span>🧮</span> Reviewed Score Breakdown (Marks Accounting)
                </h3>
                <span class="cnm-s-fs-11p5px cnm-u-color-muted">
                    Exact arithmetic from reviewed questions — not guaranteed recoverable marks.
                </span>
            </div>
            <div class="cnm-s-fs-11p5px cnm-u-color-secondary cnm-s-bg-rgba-255-255-255-0p04 cnm-s-p-4px-10px cnm-s-rad-6px cnm-s-b-1px-solid-rgba-255-255-255-0p08">
                Rule: <strong>+4 / -1 Question = 5 Marks Difference</strong> (4 Unearned + 1 Penalty)
            </div>
        </div>

        <!-- 3 Score Metric Tiles -->
        <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-200px-1fr cnm-s-g-14px cnm-u-mb-5">
            <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-214-175-54-0p25 cnm-s-rad-8px cnm-s-p-14px">
                <span class="cnm-autopsy-chip-lbl">Difference from full credit</span>
                <div id="cnmTotalDiffVal" class="cnm-s-fs-26px cnm-s-fw-900 cnm-u-text-gold cnm-u-mt-1">
                    <?php echo esc_html((string) $marks['total_marks_difference']); ?> <span class="cnm-s-fs-13px cnm-u-color-muted">Marks</span>
                </div>
                <div id="cnmTotalDiffSub" class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-mt-2px">
                    <?php echo esc_html((string) $marks['total_unearned_marks']); ?> unearned + <?php echo esc_html((string) $marks['total_penalty_marks']); ?> penalty across <?php echo (int) $marks['entries_with_marking']; ?> marked questions
                </div>
            </div>

            <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-245-158-11-0p25 cnm-s-rad-8px cnm-s-p-14px">
                <span class="cnm-autopsy-chip-lbl">Unearned Marks (Positive Credit Lost)</span>
                <div id="cnmUnearnedVal" class="cnm-s-fs-26px cnm-s-fw-900 cnm-s-c-amber cnm-u-mt-1">
                    <?php echo esc_html((string) $marks['total_unearned_marks']); ?> <span class="cnm-s-fs-13px cnm-u-color-muted">Marks</span>
                </div>
                <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-mt-2px">
                    Full credit not earned: max(0, max_marks - awarded_marks)
                </div>
            </div>

            <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-239-68-68-0p25 cnm-s-rad-8px cnm-s-p-14px">
                <span class="cnm-autopsy-chip-lbl">Negative Marking Penalty</span>
                <div id="cnmPenaltyVal" class="cnm-s-fs-26px cnm-s-fw-900 cnm-s-c-error-text cnm-u-mt-1">
                    <?php echo esc_html((string) $marks['total_penalty_marks']); ?> <span class="cnm-s-fs-13px cnm-u-color-muted">Marks</span>
                </div>
                <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-mt-2px">
                    Deducted from earned score: max(0, -awarded_marks)
                </div>
            </div>
        </div>

        <?php if ($marks['entries_without_marking'] > 0): ?>
        <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-fst-italic cnm-s-mb-14px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-p-6px-12px cnm-s-rad-6px">
            ℹ️ Note: <?php echo (int) $marks['entries_without_marking']; ?> question<?php echo $marks['entries_without_marking'] > 1 ? 's were' : ' was'; ?> reviewed without marking data and excluded from marks arithmetic. No figures are fabricated.
        </div>
        <?php endif; ?>

        <!-- Two Column Layout: Primary Cause Distribution & Subject Breakdown -->
        <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-320px-1fr cnm-u-gap-5">
            <!-- Primary Cause Breakdown -->
            <div class="cnm-s-bg-rgba-0-0-0-0p25 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-rad-8px cnm-s-p-16px">
                <h4 class="cnm-s-fs-12p5px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-12px-0 cnm-s-tt-uppercase">
                    Primary Cause Distribution (1 Cause Per Question)
                </h4>
                <div id="cnmCauseDistributionWrap" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                    <?php 
                    $hasAnyCauseData = false;
                    foreach ($marks['cause_breakdown'] as $cName => $cInfo): 
                        if ($cInfo['count'] === 0) continue;
                        $hasAnyCauseData = true;
                        $cDiff = $cInfo['marks_difference'];
                        $cUnearned = $cInfo['marks_unearned'];
                        $cPenalty = $cInfo['marks_penalty'];
                    ?>
                    <div class="cnm-s-bb-1px-solid-rgba-255-255-255-0p04 cnm-s-pb-6px">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-s-fs-12px cnm-s-mb-2px">
                            <strong class="cnm-s-c-amber-bright"><?php echo esc_html($cName); ?></strong>
                            <span><?php echo (int) $cInfo['count']; ?> Qs • <strong class="cnm-u-text-gold"><?php echo esc_html((string) $cDiff); ?>m diff</strong></span>
                        </div>
                        <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-u-flex cnm-u-justify-between">
                            <span>Unearned: <?php echo esc_html((string) $cUnearned); ?>m</span>
                            <span>Penalty: <?php echo esc_html((string) $cPenalty); ?>m</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php if (!$hasAnyCauseData): ?>
                    <div class="cnm-s-fs-12px cnm-u-color-muted cnm-u-text-center cnm-s-p-12px">
                        No question causes recorded yet.
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Subject Concentration Breakdown -->
            <div class="cnm-s-bg-rgba-0-0-0-0p25 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-rad-8px cnm-s-p-16px">
                <h4 class="cnm-s-fs-12p5px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-12px-0 cnm-s-tt-uppercase">
                    Subject Leakage Breakdown
                </h4>
                <div id="cnmSubjectBreakdownWrap" class="cnm-u-flex cnm-u-flex-col cnm-s-g-10px">
                    <?php 
                    $hasAnySubjectData = false;
                    foreach ($marks['subject_breakdown'] as $sName => $sInfo): 
                        $hasAnySubjectData = true;
                    ?>
                    <div class="cnm-s-bb-1px-solid-rgba-255-255-255-0p04 cnm-s-pb-6px">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-s-fs-12px cnm-s-mb-2px">
                            <strong class="cnm-s-c-blue-bright"><?php echo esc_html($sName); ?></strong>
                            <span><?php echo (int) $sInfo['mistakes_count']; ?> Mistakes • <strong class="cnm-u-text-gold"><?php echo esc_html((string) $sInfo['marks_difference']); ?>m diff</strong></span>
                        </div>
                        <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-u-flex cnm-u-justify-between">
                            <span>Top cause: <em class="cnm-s-c-amber-bright"><?php echo esc_html($sInfo['top_cause']); ?></em></span>
                            <span>Unearned: <?php echo esc_html((string) $sInfo['marks_unearned']); ?>m • Penalty: <?php echo esc_html((string) $sInfo['marks_penalty']); ?>m</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php if (!$hasAnySubjectData): ?>
                    <div class="cnm-s-fs-12px cnm-u-color-muted cnm-u-text-center cnm-s-p-12px">
                        No subject mistake entries recorded yet.
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 7. EVIDENCE-BASED OBSERVATIONS & SUGGESTED ACTION PLAN -->
    <div class="cnm-autopsy-card">
        <div class="cnm-autopsy-card-header">
            <div>
                <h3 class="cnm-autopsy-section-title">
                    <span>💡</span> Evidence-Based Observations & Action Plan
                </h3>
                <span class="cnm-s-fs-11p5px cnm-u-color-muted">
                    Deterministic observations based strictly on reviewed question evidence.
                </span>
            </div>
            <div class="cnm-s-fs-11px cnm-u-color-muted">
                Product Rule: <strong>Min. 3 reviewed mistakes with causes</strong>
            </div>
        </div>

        <div id="cnmObservationsContainer">
            <?php if ($observations['is_sample_sparse']): ?>
            <!-- Sparse Sample State -->
            <div class="cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-dashed-rgba-255-255-255-0p1 cnm-s-rad-8px cnm-s-p-18px-20px cnm-u-text-center cnm-u-color-muted">
                <div class="cnm-s-fs-22px cnm-s-mb-6px">⚖️</div>
                <strong class="cnm-u-text-warning cnm-s-fs-13px cnm-u-block cnm-u-mb-1">Minimum Sample Size Not Reached</strong>
                <p class="cnm-s-fs-12px cnm-u-m-0 cnm-s-maxw-480px cnm-s-m-0-auto cnm-s-lh-1p5">
                    <?php echo esc_html($observations['sparse_message']); ?>
                    Recording at least 3 reviewed mistakes with causes provides sufficient evidence to display descriptive student-reported patterns.
                </p>
            </div>
            <?php else: ?>
            <!-- Observations List -->
            <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-280px-1fr cnm-s-g-14px cnm-u-mb-5">
                <?php foreach ($observations['items'] as $obs): ?>
                <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-214-175-54-0p25 cnm-s-bl-4px-solid-gold-text cnm-s-rad-8px cnm-s-p-14px-16px">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                        <span class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-tt-uppercase cnm-u-text-gold cnm-s-ls-0p04em">
                            <?php echo esc_html($obs['category']); ?>
                        </span>
                        <span class="cnm-s-fs-11px cnm-u-color-muted">Scope: <?php echo esc_html($obs['scope']); ?></span>
                    </div>
                    <div class="cnm-s-fs-13p5px cnm-s-fw-800 cnm-s-c-white cnm-s-lh-1p35 cnm-s-mb-6px">
                        <?php echo esc_html($obs['title']); ?>
                    </div>
                    <div class="cnm-s-fs-12px cnm-u-color-secondary cnm-u-leading-14">
                        <?php echo esc_html($obs['detail']); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Suggested Corrective Action -->
        <?php if (!empty($suggested)): 
            $sAction = $suggested[0];
        ?>
        <div id="cnmSuggestedActionBox" class="cnm-u-mt-4 cnm-s-bg-rgba-16-185-129-0p05 cnm-s-b-1px-solid-rgba-16-185-129-0p25 cnm-s-rad-8px cnm-s-p-16px-18px">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-3">
                <div>
                    <div class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-tt-uppercase cnm-u-text-success cnm-s-mb-2px">
                        🎯 Recommended Corrective Plan for: <?php echo esc_html($sAction['primary_cause']); ?>
                    </div>
                    <div class="cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-white">
                        <?php echo esc_html($sAction['title']); ?>
                    </div>
                    <div class="cnm-s-fs-12px cnm-u-color-muted cnm-u-mt-1">
                        ⏱️ Duration: <strong><?php echo (int) $sAction['duration']; ?> mins</strong> • Slot: <strong><?php echo esc_html((string) $sAction['slot']); ?></strong> • Criterion: <?php echo esc_html($sAction['criterion']); ?>
                    </div>
                </div>
                <div>
                    <button type="button" class="cnm-autopsy-btn-gold" id="cnmBtnApplySuggestedAction"
                            data-cause="<?php echo esc_attr($sAction['primary_cause']); ?>"
                            data-title="<?php echo esc_attr($sAction['title']); ?>"
                            data-duration="<?php echo esc_attr($sAction['duration']); ?>"
                            data-slot="<?php echo esc_attr($sAction['slot']); ?>"
                            data-criterion="<?php echo esc_attr($sAction['criterion']); ?>">
                        ⚡ Schedule in Power Planner
                    </button>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- 8. QUESTION REVIEW & MISTAKE ENTRY TABLE -->
    <div class="cnm-autopsy-card">
        <div class="cnm-autopsy-card-header">
            <h3 class="cnm-autopsy-section-title">
                <span>📝</span> Reviewed Questions & Mistakes (<span id="cnmReviewedCountHeader"><?php echo count($items); ?></span>)
            </h3>
            <button type="button" class="cnm-autopsy-btn-gold" id="cnmBtnAddMistakeSecondary">
                <span>➕</span> Fast Mistake Entry
            </button>
        </div>

        <div class="cnm-s-ovx-auto">
            <table class="cnm-autopsy-table" id="cnmQuestionsTable">
                <thead>
                    <tr>
                        <th class="cnm-s-w-60px">Ref</th>
                        <th class="cnm-s-w-140px">Subject & Topic</th>
                        <th class="cnm-s-w-110px">Outcome</th>
                        <th class="cnm-s-w-160px">Primary Cause</th>
                        <th class="cnm-s-w-130px">Marks Math</th>
                        <th>Diagnosis & Corrective Action</th>
                        <th class="cnm-s-w-150px cnm-u-text-right">Actions</th>
                    </tr>
                </thead>
                <tbody id="cnmQuestionsTableBody">
                    <?php if (empty($items)): ?>
                    <tr id="cnmEmptyQuestionsRow">
                        <td colspan="7" class="cnm-u-text-center cnm-s-p-32px-14px cnm-u-color-muted">
                            No questions reviewed yet for this test. Click <strong>"Fast Mistake Entry"</strong> to record reviewed questions.
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($items as $it): 
                            $outcomeBadgeClass = 'cnm-badge-incorrect';
                            if ($it['outcome'] === 'unattempted') $outcomeBadgeClass = 'cnm-badge-unattempted';
                            if ($it['outcome'] === 'correct') $outcomeBadgeClass = 'cnm-badge-correct';
                            if ($it['outcome'] === 'partially_correct') $outcomeBadgeClass = 'cnm-badge-partial';
                            if ($it['outcome'] === 'unknown') $outcomeBadgeClass = 'cnm-badge-unknown';

                            $isScheduled = !empty($it['action_task_published']);
                            $isReviewQueue = !empty($it['review_item_uid']);
                        ?>
                        <tr data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>">
                            <td>
                                <strong class="cnm-s-c-white cnm-s-fs-13px"><?php echo esc_html($it['question_ref']); ?></strong>
                                <div class="cnm-s-fs-11px cnm-u-color-muted"><?php echo esc_html($it['question_type']); ?></div>
                            </td>
                            <td>
                                <strong class="cnm-s-c-blue-bright"><?php echo esc_html($it['subject']); ?></strong>
                                <?php if (!empty($it['chapter_link'])): ?>
                                    <div class="cnm-s-fs-11p5px cnm-u-color-muted"><?php echo esc_html($it['chapter_link']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge <?php echo esc_attr($outcomeBadgeClass); ?>">
                                    <?php echo esc_html(str_replace('_', ' ', $it['outcome'])); ?>
                                </span>
                                <?php if ($it['outcome'] === 'unattempted' && !empty($it['unattempted_reason'])): ?>
                                    <div class="cnm-s-fs-11px cnm-u-color-muted cnm-s-mt-3px">
                                        (<?php echo esc_html(str_replace('_', ' ', $it['unattempted_reason'])); ?>)
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-badge-cause">
                                    <?php echo esc_html($it['primary_cause']); ?>
                                </span>
                                <?php if (!empty($it['contributing_causes_list'])): ?>
                                    <div class="cnm-s-fs-11px cnm-u-color-muted cnm-u-mt-1">
                                        + <?php echo esc_html(implode(', ', $it['contributing_causes_list'])); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($it['has_marking_data'])): ?>
                                    <div class="cnm-s-fs-12px cnm-s-fw-800 cnm-u-text-gold">
                                        Diff: <?php echo esc_html((string) $it['marks_difference']); ?>m
                                    </div>
                                    <div class="cnm-s-fs-11px cnm-u-color-muted">
                                        Unearned: <?php echo esc_html((string) $it['marks_unearned']); ?>m • Pen: <?php echo esc_html((string) $it['marks_penalty']); ?>m
                                    </div>
                                    <div class="cnm-s-fs-11px cnm-u-color-secondary">
                                        (<?php echo esc_html((string) $it['awarded_marks']); ?> / <?php echo esc_html((string) $it['max_marks']); ?>)
                                    </div>
                                <?php else: ?>
                                    <span class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-fst-italic">Omitted</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($it['what_happened'])): ?>
                                    <div class="cnm-s-fs-12px cnm-u-color-secondary cnm-u-mb-1">
                                        <strong class="cnm-u-color-muted">Happened:</strong> <?php echo esc_html($it['what_happened']); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($it['corrective_action'])): ?>
                                    <div class="cnm-s-fs-11p5px cnm-u-text-success">
                                        <strong>Fix:</strong> <?php echo esc_html($it['corrective_action']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="cnm-u-text-right">
                                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-1 cnm-s-ai-flex-end">
                                    <?php if ($isScheduled): ?>
                                        <span class="cnm-autopsy-badge cnm-s-bg-rgba-16-185-129-0p15 cnm-u-text-success cnm-s-b-1px-solid-rgba-16-185-129-0p3" title="Corrective task scheduled in Weekly Power Planner">
                                            ✓ In Planner
                                        </span>
                                    <?php else: ?>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-schedule-task cnm-s-p-4px-8px cnm-s-fs-11px" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Preview and schedule corrective task into Power Planner">
                                            ⚡ Plan Task
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($isReviewQueue): ?>
                                        <span class="cnm-autopsy-badge cnm-s-bg-rgba-214-175-54-0p15 cnm-s-c-amber-bright cnm-s-b-1px-solid-rgba-214-175-54-0p3" title="Concept added to Review Queue for active recall">
                                            🔁 In Review
                                        </span>
                                    <?php else: ?>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-add-review cnm-s-p-4px-8px cnm-s-fs-11px" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="1-click add to Review Queue for active recall">
                                            🔁 Review Queue
                                        </button>
                                    <?php endif; ?>

                                    <div class="cnm-u-flex cnm-u-gap-1 cnm-s-mt-2px">
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-log-followup cnm-s-p-3px-6px cnm-u-text-10" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Log follow-up practice attempt">
                                            🎯 Follow-Up
                                        </button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-edit-entry cnm-s-p-3px-6px cnm-u-text-10" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Edit entry">
                                            ✏️
                                        </button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-delete-entry cnm-s-p-3px-6px cnm-u-text-10 cnm-u-text-error" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" title="Delete entry">
                                            🗑️
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 9. FOLLOW-UP PRACTICE LOG -->
    <div class="cnm-autopsy-card">
        <div class="cnm-autopsy-card-header">
            <h3 class="cnm-autopsy-section-title">
                <span>🎯</span> Follow-Up Practice Log (<span id="cnmFollowupCountHeader"><?php echo count($followups); ?></span>)
            </h3>
            <span class="cnm-s-fs-11px cnm-u-color-muted">
                Separate from historical test score • Re-solve original vs new practice
            </span>
        </div>

        <div class="cnm-s-ovx-auto">
            <table class="cnm-autopsy-table" id="cnmFollowupTable">
                <thead>
                    <tr>
                        <th class="cnm-s-w-100px">Date</th>
                        <th>Topic / Reference</th>
                        <th class="cnm-s-w-140px">Type</th>
                        <th class="cnm-s-w-120px">Attempted / Correct</th>
                        <th class="cnm-s-w-100px">Accuracy</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody id="cnmFollowupTableBody">
                    <?php if (empty($followups)): ?>
                    <tr id="cnmEmptyFollowupRow">
                        <td colspan="6" class="cnm-u-text-center cnm-s-p-24px-14px cnm-u-color-muted">
                            No follow-up practice sessions logged yet. Click "Follow-Up" on any reviewed mistake to record follow-up practice.
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($followups as $fl): 
                            $pct = ($fl['questions_attempted'] > 0) ? round(($fl['questions_correct'] / $fl['questions_attempted']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><?php echo esc_html($fl['practice_date']); ?></td>
                            <td><strong class="cnm-s-c-white"><?php echo esc_html($fl['topic']); ?></strong></td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-s-bg-rgba-59-130-246-0p15 cnm-s-c-blue-bright cnm-s-b-1px-solid-rgba-59-130-246-0p3">
                                    <?php echo !empty($fl['is_repeat_of_original']) ? 'Re-solved Original' : 'New Fresh Practice'; ?>
                                </span>
                            </td>
                            <td><?php echo (int) $fl['questions_correct']; ?> / <?php echo (int) $fl['questions_attempted']; ?> Qs</td>
                            <td><strong class="cnm-u-text-success"><?php echo (float) $pct; ?>%</strong></td>
                            <td class="cnm-u-color-secondary cnm-s-fs-11p5px"><?php echo esc_html($fl['notes']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php endif; ?>

    <!-- MODAL 1: FAST MISTAKE ENTRY / EDIT MODAL -->
    <div id="cnmMistakeModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
        <div class="cnm-autopsy-modal-box">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-rgba-255-255-255-0p08 cnm-s-pb-12px">
                <h3 id="cnmMistakeModalTitle" class="cnm-s-fs-16px cnm-s-fw-800 cnm-u-text-gold cnm-u-m-0">
                    ⚡ Fast Mistake Entry
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary cnm-s-p-4px-10px" id="cnmBtnCloseMistakeModal">✕</button>
            </div>

            <form id="cnmMistakeForm">
                <input type="hidden" id="entryUidInput" name="entry_uid" value="">
                
                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3 cnm-u-mb-3">
                    <div class="cnm-autopsy-form-row">
                        <label for="questionRefInput">Question Ref / Number *</label>
                        <input type="text" id="questionRefInput" class="cnm-autopsy-input" placeholder="e.g. Q14" required>
                    </div>
                    <div class="cnm-autopsy-form-row">
                        <label for="subjectInput">Subject *</label>
                        <select id="subjectInput" class="cnm-autopsy-select" required>
                            <option value="Physics">Physics</option>
                            <option value="Chemistry">Chemistry</option>
                            <option value="Mathematics">Mathematics</option>
                            <option value="Biology">Biology</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-u-grid cnm-s-gtc-2fr-1fr cnm-u-gap-3 cnm-u-mb-3">
                    <div class="cnm-autopsy-form-row">
                        <label for="chapterLinkInput">Canonical Chapter / Topic (Optional)</label>
                        <input type="text" id="chapterLinkInput" class="cnm-autopsy-input" placeholder="e.g. 04 Chemical Kinetics">
                    </div>
                    <div class="cnm-autopsy-form-row">
                        <label for="questionTypeInput">Question Type</label>
                        <select id="questionTypeInput" class="cnm-autopsy-select">
                            <option value="MCQ Single">MCQ Single</option>
                            <option value="MCQ Multi">MCQ Multi</option>
                            <option value="Numerical">Numerical</option>
                            <option value="Subjective">Subjective</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3 cnm-u-mb-3">
                    <div class="cnm-autopsy-form-row">
                        <label for="outcomeInput">Outcome *</label>
                        <select id="outcomeInput" class="cnm-autopsy-select" required>
                            <option value="incorrect">Incorrect</option>
                            <option value="unattempted">Unattempted</option>
                            <option value="partially_correct">Partially Correct</option>
                            <option value="correct">Correct</option>
                            <option value="unknown">Unknown</option>
                        </select>
                    </div>
                    <div class="cnm-autopsy-form-row cnm-u-hidden" id="unattemptedReasonWrap">
                        <label for="unattemptedReasonInput">Unattempted Reason</label>
                        <select id="unattemptedReasonInput" class="cnm-autopsy-select">
                            <option value="skipped">Skipped (Intentional Selection)</option>
                            <option value="not_reached">Not Reached (Ran out of time)</option>
                            <option value="attempted_incorrect">Attempted Incorrect / Abandoned</option>
                            <option value="time_out">Time Out on Question</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label for="primaryCauseInput">Single Primary Cause *</label>
                    <select id="primaryCauseInput" class="cnm-autopsy-select" required>
                        <?php foreach (\CNM\Dashboard\Database\MockAutopsyRepository::PRIMARY_CAUSES as $pc): ?>
                            <option value="<?php echo esc_attr($pc); ?>"><?php echo esc_html($pc); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Marks Math Section -->
                <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p08 cnm-s-rad-8px cnm-s-p-12px cnm-u-mb-3">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                        <span class="cnm-s-fs-11p5px cnm-u-font-bold cnm-u-text-gold cnm-s-tt-uppercase">Marks Accounting</span>
                        <label class="cnm-s-fs-11px cnm-u-color-muted cnm-u-flex cnm-u-items-center cnm-u-gap-1 cnm-u-cursor-pointer">
                            <input type="checkbox" id="hasMarkingDataInput" checked> Include marking data
                        </label>
                    </div>

                    <div id="markingFieldsWrap" class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3">
                        <div class="cnm-autopsy-form-row">
                            <label for="maxMarksInput">Max Marks</label>
                            <input type="number" step="0.5" id="maxMarksInput" class="cnm-autopsy-input" value="4.0">
                        </div>
                        <div class="cnm-autopsy-form-row">
                            <label for="awardedMarksInput">Awarded Marks</label>
                            <input type="number" step="0.5" id="awardedMarksInput" class="cnm-autopsy-input" value="-1.0">
                        </div>
                    </div>
                    <div id="marksPreviewBox" class="cnm-s-fs-11px cnm-u-color-muted cnm-u-mt-2 cnm-s-bt-1px-solid-rgba-255-255-255-0p04 cnm-s-pt-6px">
                        Preview: <strong>5.0 Marks Difference</strong> = 4.0 Unearned + 1.0 Negative Penalty
                    </div>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label for="whatHappenedInput">What Happened? (Diagnosis / Explanation)</label>
                    <textarea id="whatHappenedInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Inverted the numerator/denominator in the rate law calculation..."></textarea>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label for="correctiveActionInput">What Will I Do Differently? (Corrective Action)</label>
                    <textarea id="correctiveActionInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Always write down the algebraic expression before plugging in numerical constants."></textarea>
                </div>

                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-u-mt-4 cnm-s-bt-1px-solid-rgba-255-255-255-0p08 cnm-s-pt-14px">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelMistakeModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold" id="cnmBtnSaveMistake">
                        💾 Save Mistake Entry
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: SCHEDULE CORRECTIVE TASK IN PLANNER -->
    <div id="cnmScheduleTaskModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
        <div class="cnm-autopsy-modal-box">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-rgba-255-255-255-0p08 cnm-s-pb-12px">
                <h3 class="cnm-s-fs-16px cnm-s-fw-800 cnm-u-text-gold cnm-u-m-0">
                    ⚡ Schedule Corrective Task in Power Planner
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary cnm-s-p-4px-10px" id="cnmBtnCloseScheduleModal">✕</button>
            </div>

            <form id="cnmScheduleTaskForm">
                <input type="hidden" id="schedEntryUidInput" value="">
                
                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Task Objective</label>
                    <input type="text" id="schedObjectiveInput" class="cnm-autopsy-input" required>
                </div>

                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3 cnm-u-mb-3">
                    <div class="cnm-autopsy-form-row">
                        <label>Target Date</label>
                        <input type="date" id="schedDateInput" class="cnm-autopsy-input" required>
                    </div>
                    <div class="cnm-autopsy-form-row">
                        <label>Study Slot</label>
                        <select id="schedSlotInput" class="cnm-autopsy-select">
                            <option value="Morning">Morning</option>
                            <option value="Late Morning">Late Morning</option>
                            <option value="Afternoon">Afternoon</option>
                            <option value="Evening">Evening</option>
                            <option value="Night">Night</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Duration (Minutes)</label>
                    <input type="number" id="schedDurationInput" class="cnm-autopsy-input" value="45" min="15" max="240" step="15" required>
                </div>

                <div class="cnm-s-bg-rgba-16-185-129-0p06 cnm-s-b-1px-solid-rgba-16-185-129-0p25 cnm-s-rad-8px cnm-s-p-12px cnm-s-fs-11p5px cnm-u-color-secondary cnm-u-mb-3">
                    📌 <strong>Workflow Rule:</strong> Publishing this task adds it to your Weekly Power Planner and Daily Missions.
                    Completing this task records <em>"Corrective task completed"</em> (not "Mistake resolved").
                </div>

                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelScheduleModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold">
                        🚀 Publish to Weekly Planner
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 3: 1-CLICK ADD TO REVIEW QUEUE -->
    <div id="cnmReviewQueueModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
        <div class="cnm-autopsy-modal-box">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-rgba-255-255-255-0p08 cnm-s-pb-12px">
                <h3 class="cnm-s-fs-16px cnm-s-fw-800 cnm-u-text-gold cnm-u-m-0">
                    🔁 Add to Review Queue (Active Recall)
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary cnm-s-p-4px-10px" id="cnmBtnCloseReviewModal">✕</button>
            </div>

            <form id="cnmReviewQueueForm">
                <input type="hidden" id="rqEntryUidInput" value="">
                
                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Recall Prompt (Question / Challenge)</label>
                    <textarea id="rqPromptInput" rows="2" class="cnm-autopsy-textarea" required></textarea>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Hidden Concept Note (Revealed After Recall)</label>
                    <textarea id="rqNoteInput" rows="3" class="cnm-autopsy-textarea" required></textarea>
                </div>

                <div class="cnm-s-fs-11p5px cnm-u-color-muted cnm-u-mb-3">
                    Default scheduled date: <strong>Tomorrow</strong> in Asia/Kolkata (Interval: 1 day).
                </div>

                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelReviewModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold">
                        ➕ Add to Review Queue
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: LOG FOLLOW-UP PRACTICE -->
    <div id="cnmFollowupModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
        <div class="cnm-autopsy-modal-box">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-bb-1px-solid-rgba-255-255-255-0p08 cnm-s-pb-12px">
                <h3 class="cnm-s-fs-16px cnm-s-fw-800 cnm-u-text-info cnm-u-m-0">
                    🎯 Log Follow-Up Practice Attempt
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary cnm-s-p-4px-10px" id="cnmBtnCloseFollowupModal">✕</button>
            </div>

            <form id="cnmFollowupForm">
                <input type="hidden" id="folEntryUidInput" value="">
                
                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Practice Date</label>
                    <input type="date" id="folDateInput" class="cnm-autopsy-input" value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Topic / Concept</label>
                    <input type="text" id="folTopicInput" class="cnm-autopsy-input" required>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Practice Mode</label>
                    <select id="folIsRepeatInput" class="cnm-autopsy-select">
                        <option value="1">Re-solving original mistake question</option>
                        <option value="0">New fresh practice problem on same concept</option>
                    </select>
                </div>

                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3 cnm-u-mb-3">
                    <div class="cnm-autopsy-form-row">
                        <label>Questions Attempted</label>
                        <input type="number" id="folAttemptedInput" class="cnm-autopsy-input" value="1" min="1" required>
                    </div>
                    <div class="cnm-autopsy-form-row">
                        <label>Questions Correct</label>
                        <input type="number" id="folCorrectInput" class="cnm-autopsy-input" value="1" min="0" required>
                    </div>
                </div>

                <div class="cnm-autopsy-form-row cnm-u-mb-3">
                    <label>Observations / Notes</label>
                    <textarea id="folNotesInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Re-solved cleanly in 90 seconds without algebra slips."></textarea>
                </div>

                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelFollowupModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold">
                        💾 Record Practice Session
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- JAVASCRIPT CONTROLLER FOR MOCK AUTOPSY ENGINE V1 -->
<script>
(function() {
    const wrapper = document.getElementById('refocusAutopsyWrapper');
    if (!wrapper) return;

    const studentId = parseInt(wrapper.getAttribute('data-student-id'), 10) || 0;
    let currentScoreId = parseInt(wrapper.getAttribute('data-score-id'), 10) || 0;
    const restNonce = '<?php echo esc_js($restNonce); ?>';

    // Store state in memory
    let currentItems = <?php echo wp_json_encode($items ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    let currentFollowups = <?php echo wp_json_encode($followups ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Helper: REST API caller with nonce
    async function apiCall(endpoint, method = 'GET', data = null) {
        const url = '/wp-json/cnm-dashboard/v1' + endpoint;
        const options = {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            }
        };
        if (data && method !== 'GET') {
            options.body = JSON.stringify(data);
        }
        const res = await fetch(url, options);
        if (res.status === 403) {
            throw new Error('Unauthorized student operation (HTTP 403).');
        }
        const json = await res.json();
        if (!res.ok) {
            throw new Error(json.error || json.message || ('Server error ' + res.status));
        }
        return json;
    }

    // Dynamic Marks Math Preview in Entry Modal
    function updateMarksPreview() {
        const hasMarking = document.getElementById('hasMarkingDataInput').checked;
        const markingWrap = document.getElementById('markingFieldsWrap');
        const previewBox = document.getElementById('marksPreviewBox');

        if (!hasMarking) {
            markingWrap.style.display = 'none';
            previewBox.innerHTML = '<em class="cnm-u-color-muted">Marking data omitted for this question. Excluded from numerical aggregates.</em>';
            return;
        }

        markingWrap.style.display = 'grid';
        const maxM = parseFloat(document.getElementById('maxMarksInput').value) || 0;
        const awardedM = parseFloat(document.getElementById('awardedMarksInput').value) || 0;

        const unearned = Math.max(0, maxM - Math.max(0, awardedM));
        const penalty = Math.max(0, -awardedM);
        const diff = maxM - awardedM;

        previewBox.innerHTML = `Preview: <strong class="cnm-u-text-gold">${diff.toFixed(1)} Marks Difference</strong> = ${unearned.toFixed(1)} Unearned + ${penalty.toFixed(1)} Penalty`;
    }

    const maxMInput = document.getElementById('maxMarksInput');
    const awardedMInput = document.getElementById('awardedMarksInput');
    const hasMarkingInput = document.getElementById('hasMarkingDataInput');
    const outcomeInput = document.getElementById('outcomeInput');

    if (maxMInput) maxMInput.addEventListener('input', updateMarksPreview);
    if (awardedMInput) awardedMInput.addEventListener('input', updateMarksPreview);
    if (hasMarkingInput) hasMarkingInput.addEventListener('change', updateMarksPreview);

    if (outcomeInput) {
        outcomeInput.addEventListener('change', () => {
            const val = outcomeInput.value;
            const unattemptedWrap = document.getElementById('unattemptedReasonWrap');
            if (unattemptedWrap) {
                unattemptedWrap.style.display = (val === 'unattempted') ? 'flex' : 'none';
            }
            // Auto preset realistic defaults
            if (val === 'incorrect') {
                if (awardedMInput) awardedMInput.value = '-1.0';
            } else if (val === 'unattempted') {
                if (awardedMInput) awardedMInput.value = '0.0';
            } else if (val === 'correct') {
                if (awardedMInput && maxMInput) awardedMInput.value = maxMInput.value;
            } else if (val === 'partially_correct') {
                if (awardedMInput) awardedMInput.value = '1.0';
            }
            updateMarksPreview();
        });
    }

    // Test Selector Dropdown change
    const testSelect = document.getElementById('cnmAutopsyTestSelect');
    if (testSelect) {
        testSelect.addEventListener('change', async () => {
            const newScoreId = parseInt(testSelect.value, 10);
            if (!newScoreId) return;
            currentScoreId = newScoreId;
            wrapper.setAttribute('data-score-id', newScoreId);
            await reloadAutopsyData(newScoreId);
        });
    }

    // Modal Control: Fast Mistake Entry
    const mistakeModal = document.getElementById('cnmMistakeModal');
    const btnOpenFast = document.getElementById('cnmBtnOpenFastEntry');
    const btnOpenSecondary = document.getElementById('cnmBtnAddMistakeSecondary');
    const btnCloseMistake = document.getElementById('cnmBtnCloseMistakeModal');
    const btnCancelMistake = document.getElementById('cnmBtnCancelMistakeModal');
    const mistakeForm = document.getElementById('cnmMistakeForm');

    function openMistakeModal(entry = null) {
        if (!mistakeModal) return;
        const titleEl = document.getElementById('cnmMistakeModalTitle');
        const entryUidInput = document.getElementById('entryUidInput');
        const refInput = document.getElementById('questionRefInput');
        const subjInput = document.getElementById('subjectInput');
        const chapInput = document.getElementById('chapterLinkInput');
        const typeInput = document.getElementById('questionTypeInput');
        const causeInput = document.getElementById('primaryCauseInput');
        const whatInput = document.getElementById('whatHappenedInput');
        const corrInput = document.getElementById('correctiveActionInput');

        if (entry) {
            titleEl.textContent = '✏️ Edit Reviewed Question';
            entryUidInput.value = entry.entry_uid;
            refInput.value = entry.question_ref;
            subjInput.value = entry.subject;
            chapInput.value = entry.chapter_link || '';
            typeInput.value = entry.question_type || 'MCQ Single';
            outcomeInput.value = entry.outcome;
            causeInput.value = entry.primary_cause;
            whatInput.value = entry.what_happened || '';
            corrInput.value = entry.corrective_action || '';
            if (maxMInput) maxMInput.value = entry.max_marks;
            if (awardedMInput) awardedMInput.value = entry.awarded_marks;
            if (hasMarkingInput) hasMarkingInput.checked = !!entry.has_marking_data;
        } else {
            titleEl.textContent = '⚡ Fast Mistake Entry';
            entryUidInput.value = '';
            refInput.value = 'Q' + (currentItems.length + 1);
            chapInput.value = '';
            outcomeInput.value = 'incorrect';
            causeInput.value = 'Concept gap';
            whatInput.value = '';
            corrInput.value = '';
            if (maxMInput) maxMInput.value = '4.0';
            if (awardedMInput) awardedMInput.value = '-1.0';
            if (hasMarkingInput) hasMarkingInput.checked = true;
        }
        outcomeInput.dispatchEvent(new Event('change'));
        mistakeModal.style.display = 'flex';
    }

    function closeMistakeModal() {
        if (mistakeModal) mistakeModal.style.display = 'none';
    }

    if (btnOpenFast) btnOpenFast.addEventListener('click', () => openMistakeModal());
    if (btnOpenSecondary) btnOpenSecondary.addEventListener('click', () => openMistakeModal());
    if (btnCloseMistake) btnCloseMistake.addEventListener('click', closeMistakeModal);
    if (btnCancelMistake) btnCancelMistake.addEventListener('click', closeMistakeModal);

    // Save Mistake Entry Submit
    if (mistakeForm) {
        mistakeForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btnSave = document.getElementById('cnmBtnSaveMistake');
            if (btnSave) {
                btnSave.disabled = true;
                btnSave.textContent = 'Saving...';
            }

            const payload = {
                student_id: studentId,
                score_id: currentScoreId,
                entry_uid: document.getElementById('entryUidInput').value || null,
                question_ref: document.getElementById('questionRefInput').value,
                subject: document.getElementById('subjectInput').value,
                chapter_link: document.getElementById('chapterLinkInput').value,
                question_type: document.getElementById('questionTypeInput').value,
                outcome: outcomeInput.value,
                unattempted_reason: (outcomeInput.value === 'unattempted') ? document.getElementById('unattemptedReasonInput').value : null,
                primary_cause: document.getElementById('primaryCauseInput').value,
                what_happened: document.getElementById('whatHappenedInput').value,
                corrective_action: document.getElementById('correctiveActionInput').value,
                has_marking_data: hasMarkingInput.checked ? 1 : 0,
                max_marks: parseFloat(maxMInput.value) || 4.0,
                awarded_marks: parseFloat(awardedMInput.value) || 0.0
            };

            try {
                const res = await apiCall('/mock-autopsy/entry', 'POST', payload);
                closeMistakeModal();
                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Error saving mistake entry: ' + (err.message || 'Please try again.'), 'error');
            } finally {
                if (btnSave) {
                    btnSave.disabled = false;
                    btnSave.textContent = '💾 Save Mistake Entry';
                }
            }
        });
    }

    // Modal Control: Schedule Task
    const schedModal = document.getElementById('cnmScheduleTaskModal');
    const schedForm = document.getElementById('cnmScheduleTaskForm');
    const btnCloseSched = document.getElementById('cnmBtnCloseScheduleModal');
    const btnCancelSched = document.getElementById('cnmBtnCancelScheduleModal');

    function openScheduleModal(entryUid, defaultObjective = '', defaultDuration = 45) {
        if (!schedModal) return;
        document.getElementById('schedEntryUidInput').value = entryUid;
        document.getElementById('schedObjectiveInput').value = defaultObjective;
        document.getElementById('schedDurationInput').value = defaultDuration;

        // Default date tomorrow
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const yyyy = tomorrow.getFullYear();
        const mm = String(tomorrow.getMonth() + 1).padStart(2, '0');
        const dd = String(tomorrow.getDate()).padStart(2, '0');
        document.getElementById('schedDateInput').value = `${yyyy}-${mm}-${dd}`;

        schedModal.style.display = 'flex';
    }

    function closeScheduleModal() {
        if (schedModal) schedModal.style.display = 'none';
    }

    if (btnCloseSched) btnCloseSched.addEventListener('click', closeScheduleModal);
    if (btnCancelSched) btnCancelSched.addEventListener('click', closeScheduleModal);

    if (schedForm) {
        schedForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const entryUid = document.getElementById('schedEntryUidInput').value;
            const payload = {
                student_id: studentId,
                entry_uid: entryUid,
                objective: document.getElementById('schedObjectiveInput').value,
                date: document.getElementById('schedDateInput').value,
                slot: document.getElementById('schedSlotInput').value,
                duration: parseInt(document.getElementById('schedDurationInput').value, 10) || 45
            };

            try {
                const res = await apiCall('/mock-autopsy/schedule-task', 'POST', payload);
                closeScheduleModal();
                if (window.CNMUI) window.CNMUI.toast('✓ ' + (res.message || 'Scheduled task successfully.'), 'success');
                
                // Dispatch event so Planner and Daily Missions update dynamically
                window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                    detail: { revision: res.revision, scheduled_task: res.task }
                }));

                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Schedule error: ' + (err.message || 'Please try again.'), 'error');
            }
        });
    }

    // Modal Control: Review Queue
    const reviewModal = document.getElementById('cnmReviewQueueModal');
    const reviewForm = document.getElementById('cnmReviewQueueForm');
    const btnCloseReview = document.getElementById('cnmBtnCloseReviewModal');
    const btnCancelReview = document.getElementById('cnmBtnCancelReviewModal');

    function openReviewModal(entry) {
        if (!reviewModal) return;
        document.getElementById('rqEntryUidInput').value = entry.entry_uid;
        document.getElementById('rqPromptInput').value = 
            `What is the core principle tested in Q${entry.question_ref} (${entry.primary_cause}) and how to solve it correctly?`;
        document.getElementById('rqNoteInput').value = 
            `Question: Q${entry.question_ref} • ${entry.subject}${entry.chapter_link ? ' (' + entry.chapter_link + ')' : ''}\n` +
            `Error: ${entry.what_happened || 'Mistake recorded during mock autopsy.'}\n` +
            `Correction: ${entry.corrective_action || 'Review derivation and re-solve.'}`;

        reviewModal.style.display = 'flex';
    }

    function closeReviewModal() {
        if (reviewModal) reviewModal.style.display = 'none';
    }

    if (btnCloseReview) btnCloseReview.addEventListener('click', closeReviewModal);
    if (btnCancelReview) btnCancelReview.addEventListener('click', closeReviewModal);

    if (reviewForm) {
        reviewForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const entryUid = document.getElementById('rqEntryUidInput').value;
            const payload = {
                student_id: studentId,
                entry_uid: entryUid,
                custom_prompt: document.getElementById('rqPromptInput').value,
                custom_note: document.getElementById('rqNoteInput').value
            };

            try {
                const res = await apiCall('/mock-autopsy/add-to-review-queue', 'POST', payload);
                closeReviewModal();
                if (window.CNMUI) window.CNMUI.toast('✓ ' + (res.message || 'Added to review queue.'), 'success');
                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Review Queue error: ' + (err.message || 'Please try again.'), 'error');
            }
        });
    }

    // Modal Control: Follow-Up Practice
    const folModal = document.getElementById('cnmFollowupModal');
    const folForm = document.getElementById('cnmFollowupForm');
    const btnCloseFol = document.getElementById('cnmBtnCloseFollowupModal');
    const btnCancelFol = document.getElementById('cnmBtnCancelFollowupModal');

    function openFollowupModal(entry) {
        if (!folModal) return;
        document.getElementById('folEntryUidInput').value = entry.entry_uid;
        document.getElementById('folTopicInput').value = entry.chapter_link || (entry.subject + ' - Q' + entry.question_ref);
        document.getElementById('folAttemptedInput').value = 1;
        document.getElementById('folCorrectInput').value = 1;
        document.getElementById('folNotesInput').value = '';
        folModal.style.display = 'flex';
    }

    function closeFollowupModal() {
        if (folModal) folModal.style.display = 'none';
    }

    if (btnCloseFol) btnCloseFol.addEventListener('click', closeFollowupModal);
    if (btnCancelFol) btnCancelFol.addEventListener('click', closeFollowupModal);

    if (folForm) {
        folForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = {
                student_id: studentId,
                entry_uid: document.getElementById('folEntryUidInput').value,
                practice_date: document.getElementById('folDateInput').value,
                topic: document.getElementById('folTopicInput').value,
                is_repeat_of_original: parseInt(document.getElementById('folIsRepeatInput').value, 10),
                questions_attempted: parseInt(document.getElementById('folAttemptedInput').value, 10) || 1,
                questions_correct: parseInt(document.getElementById('folCorrectInput').value, 10) || 0,
                notes: document.getElementById('folNotesInput').value
            };

            try {
                const res = await apiCall('/mock-autopsy/followup', 'POST', payload);
                closeFollowupModal();
                if (window.CNMUI) window.CNMUI.toast('✓ Follow-up practice recorded successfully.', 'success');
                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Follow-up error: ' + (err.message || 'Please try again.'), 'error');
            }
        });
    }

    // Suggested Action button click
    const btnSuggested = document.getElementById('cnmBtnApplySuggestedAction');
    if (btnSuggested) {
        btnSuggested.addEventListener('click', () => {
            const title = btnSuggested.getAttribute('data-title');
            const dur = parseInt(btnSuggested.getAttribute('data-duration'), 10) || 45;
            // Target first mistake entry with this primary cause
            const cause = btnSuggested.getAttribute('data-cause');
            const targetEntry = currentItems.find(i => i.primary_cause === cause);
            const entryUid = targetEntry ? targetEntry.entry_uid : (currentItems[0] ? currentItems[0].entry_uid : '');
            if (!entryUid) {
                if (window.CNMUI) window.CNMUI.toast('Please record at least one question entry first.', 'warning');
                return;
            }
            openScheduleModal(entryUid, title, dur);
        });
    }

    // Question Table Actions Delegation
    const qTable = document.getElementById('cnmQuestionsTable');
    if (qTable) {
        qTable.addEventListener('click', async (e) => {
            const tr = e.target.closest('tr');
            if (!tr) return;
            const entryUid = tr.getAttribute('data-entry-uid');
            if (!entryUid) return;
            const entry = currentItems.find(i => i.entry_uid === entryUid);

            // Schedule Task
            if (e.target.closest('.cnm-btn-schedule-task')) {
                const defaultObj = `Corrective Task: Q${entry.question_ref} (${entry.primary_cause}) — ${entry.corrective_action || 'Review and re-solve'}`;
                openScheduleModal(entryUid, defaultObj, 45);
            }
            // Review Queue
            else if (e.target.closest('.cnm-btn-add-review')) {
                openReviewModal(entry);
            }
            // Follow-Up
            else if (e.target.closest('.cnm-btn-log-followup')) {
                openFollowupModal(entry);
            }
            // Edit
            else if (e.target.closest('.cnm-btn-edit-entry')) {
                openMistakeModal(entry);
            }
            // Delete
            else if (e.target.closest('.cnm-btn-delete-entry')) {
                const ok = window.CNMUI
                    ? await window.CNMUI.confirm(`Delete mistake diagnosis for ${entry.question_ref}?`, {
                        title: 'Delete Mistake Diagnosis',
                        confirmText: 'Delete',
                        cancelText: 'Cancel',
                        danger: true
                    })
                    : false;
                if (ok) {
                    try {
                        await apiCall('/mock-autopsy/entry', 'DELETE', {
                            student_id: studentId,
                            entry_uid: entryUid
                        });
                        await reloadAutopsyData(currentScoreId);
                    } catch (err) {
                        if (window.CNMUI) window.CNMUI.toast('Delete error: ' + (err.message || 'Please try again.'), 'error');
                    }
                }
            }
        });
    }

    // In-Place Data Reloader (Zero Page Refresh)
    async function reloadAutopsyData(scoreId) {
        try {
            const data = await apiCall(`/mock-autopsy/detail?score_id=${scoreId}&student_id=${studentId}`, 'GET');
            currentItems = data.items || [];
            currentFollowups = data.followups || [];

            // Update Reconciliation Banner
            const banner = document.getElementById('cnmReconciliationBanner');
            const rList = document.getElementById('cnmReconciliationList');
            if (banner && rList) {
                if (data.reconciliation && data.reconciliation.has_conflict) {
                    banner.style.display = 'flex';
                    rList.innerHTML = data.reconciliation.conflict_messages.map(m => `<li>${escapeHtml(m)}</li>`).join('');
                } else {
                    banner.style.display = 'none';
                    rList.innerHTML = '';
                }
            }

            // Update Metrics
            const m = data.metrics;
            const covEl = document.getElementById('cnmCoverageVal');
            const covSub = document.getElementById('cnmCoverageSub');
            if (covEl) covEl.textContent = (m.coverage_percentage !== null) ? `${m.coverage_percentage}%` : `${m.reviewed_count} Qs`;
            if (covSub) covSub.textContent = (m.total_paper_questions > 0) ? `${m.reviewed_count} of ${m.total_paper_questions} paper questions reviewed` : 'Paper total not recorded';

            const accEl = document.getElementById('cnmAccuracyVal');
            const accSub = document.getElementById('cnmAccuracySub');
            if (accEl) accEl.innerHTML = (m.fully_correct_rate !== null) ? `${m.fully_correct_rate}%` : '<span class="cnm-s-fs-16px cnm-u-color-muted">Unavailable</span>';
            if (accSub) accSub.textContent = (m.reviewed_attempted > 0) ? `${m.reviewed_correct} fully correct of ${m.reviewed_attempted} attempted reviewed questions` : '0 attempted questions reviewed (denominator unavailable)';

            const creditVal = document.getElementById('cnmCreditEarnedVal');
            const creditSub = document.getElementById('cnmCreditEarnedSub');
            if (creditVal) creditVal.textContent = (m.credit_earned_on_reviewed_attempts !== null) ? `${m.credit_earned_on_reviewed_attempts}%` : 'Unavailable';
            if (creditSub) creditSub.textContent = `(${m.attempted_awarded_marks_sum || 0} / ${m.attempted_max_marks_sum || 0} marks on marked attempts)`;

            const misEl = document.getElementById('cnmMistakesCountVal');
            const misSub = document.getElementById('cnmMistakesSub');
            const topCEl = document.getElementById('cnmTopCauseVal');
            if (misEl) misEl.textContent = m.mistakes_count;
            if (misSub) misSub.textContent = `${m.reviewed_incorrect} incorrect • ${m.reviewed_partially_correct || 0} partial • ${m.reviewed_unattempted} unattempted`;
            if (topCEl) topCEl.textContent = m.top_primary_cause_display || m.top_primary_cause || 'None recorded';

            const actEl = document.getElementById('cnmActionsVal');
            const actSub = document.getElementById('cnmActionsSub');
            if (actEl) actEl.innerHTML = `${m.published_tasks_count} <span class="cnm-s-fs-14px cnm-u-color-muted">/ ${m.mistakes_count}</span>`;
            if (actSub) actSub.textContent = `${m.published_tasks_count} scheduled in Planner • ${m.linked_review_queue_count} in Review Queue`;

            // Update Outcome Pills
            const pillC = document.getElementById('pillCorrect');
            const pillP = document.getElementById('pillPartial');
            const pillI = document.getElementById('pillIncorrect');
            const pillU = document.getElementById('pillUnattempted');
            const pillK = document.getElementById('pillUnknown');
            if (pillC) pillC.textContent = `✓ Correct: ${m.reviewed_correct}`;
            if (pillP) pillP.textContent = `🌓 Partial Credit: ${m.reviewed_partially_correct}`;
            if (pillI) pillI.textContent = `✗ Incorrect: ${m.reviewed_incorrect}`;
            if (pillU) pillU.textContent = `⏳ Unattempted: ${m.reviewed_unattempted}`;
            if (pillK) pillK.textContent = `❓ Unknown: ${m.reviewed_unknown}`;

            // Update Marks Tiles
            const mk = data.marks;
            const diffEl = document.getElementById('cnmTotalDiffVal');
            const diffSub = document.getElementById('cnmTotalDiffSub');
            const unearnEl = document.getElementById('cnmUnearnedVal');
            const penEl = document.getElementById('cnmPenaltyVal');
            if (diffEl) diffEl.innerHTML = `${mk.total_marks_difference} <span class="cnm-s-fs-13px cnm-u-color-muted">Marks</span>`;
            if (diffSub) diffSub.textContent = `${mk.total_unearned_marks} unearned + ${mk.total_penalty_marks} penalty across ${mk.entries_with_marking} marked questions`;
            if (unearnEl) unearnEl.innerHTML = `${mk.total_unearned_marks} <span class="cnm-s-fs-13px cnm-u-color-muted">Marks</span>`;
            if (penEl) penEl.innerHTML = `${mk.total_penalty_marks} <span class="cnm-s-fs-13px cnm-u-color-muted">Marks</span>`;

            // Update Observations Card
            const obsContainer = document.getElementById('cnmObservationsContainer');
            if (obsContainer && data.observations) {
                if (data.observations.is_sample_sparse) {
                    obsContainer.innerHTML = `
                    <div class="cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-dashed-rgba-255-255-255-0p1 cnm-s-rad-8px cnm-s-p-18px-20px cnm-u-text-center cnm-u-color-muted">
                        <div class="cnm-s-fs-22px cnm-s-mb-6px">⚖️</div>
                        <strong class="cnm-u-text-warning cnm-s-fs-13px cnm-u-block cnm-u-mb-1">Minimum Sample Size Not Reached</strong>
                        <p class="cnm-s-fs-12px cnm-u-m-0 cnm-s-maxw-480px cnm-s-m-0-auto cnm-s-lh-1p5">
                            ${escapeHtml(data.observations.sparse_message)}
                            Recording at least 3 reviewed mistakes with causes provides sufficient evidence to display descriptive student-reported patterns.
                        </p>
                    </div>`;
                } else {
                    obsContainer.innerHTML = `
                    <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-280px-1fr cnm-s-g-14px cnm-u-mb-5">
                        ${data.observations.items.map(obs => `
                            <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-214-175-54-0p25 cnm-s-bl-4px-solid-gold-text cnm-s-rad-8px cnm-s-p-14px-16px">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-6px">
                                    <span class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-tt-uppercase cnm-u-text-gold cnm-s-ls-0p04em">${escapeHtml(obs.category)}</span>
                                    <span class="cnm-s-fs-11px cnm-u-color-muted">Scope: ${escapeHtml(obs.scope)}</span>
                                </div>
                                <div class="cnm-s-fs-13p5px cnm-s-fw-800 cnm-s-c-white cnm-s-lh-1p35 cnm-s-mb-6px">${escapeHtml(obs.title)}</div>
                                <div class="cnm-s-fs-12px cnm-u-color-secondary cnm-u-leading-14">${escapeHtml(obs.detail)}</div>
                            </div>
                        `).join('')}
                    </div>`;
                }
            }

            // Update Questions Table
            const tbody = document.getElementById('cnmQuestionsTableBody');
            const qHeader = document.getElementById('cnmReviewedCountHeader');
            if (qHeader) qHeader.textContent = currentItems.length;

            if (tbody) {
                if (currentItems.length === 0) {
                    tbody.innerHTML = `
                    <tr id="cnmEmptyQuestionsRow">
                        <td colspan="7" class="cnm-u-text-center cnm-s-p-32px-14px cnm-u-color-muted">
                            No questions reviewed yet for this test. Click <strong>"Fast Mistake Entry"</strong> to record reviewed questions.
                        </td>
                    </tr>`;
                } else {
                    tbody.innerHTML = currentItems.map(it => {
                        let badgeClass = 'cnm-badge-incorrect';
                        if (it.outcome === 'unattempted') badgeClass = 'cnm-badge-unattempted';
                        if (it.outcome === 'correct') badgeClass = 'cnm-badge-correct';
                        if (it.outcome === 'partially_correct') badgeClass = 'cnm-badge-partial';
                        if (it.outcome === 'unknown') badgeClass = 'cnm-badge-unknown';

                        const isScheduled = !!it.action_task_published;
                        const isReviewQueue = !!it.review_item_uid;
                        const safeEntryUid = escapeHtml(it.entry_uid);

                        return `
                        <tr data-entry-uid="${safeEntryUid}">
                            <td>
                                <strong class="cnm-s-c-white cnm-s-fs-13px">${escapeHtml(it.question_ref)}</strong>
                                <div class="cnm-s-fs-11px cnm-u-color-muted">${escapeHtml(it.question_type || 'MCQ')}</div>
                            </td>
                            <td>
                                <strong class="cnm-s-c-blue-bright">${escapeHtml(it.subject)}</strong>
                                ${it.chapter_link ? `<div class="cnm-s-fs-11p5px cnm-u-color-muted">${escapeHtml(it.chapter_link)}</div>` : ''}
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge ${badgeClass}">
                                    ${escapeHtml((it.outcome || '').replace('_', ' '))}
                                </span>
                                ${(it.outcome === 'unattempted' && it.unattempted_reason) ? `<div class="cnm-s-fs-11px cnm-u-color-muted cnm-s-mt-3px">(${escapeHtml(String(it.unattempted_reason).replace('_', ' '))})</div>` : ''}
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-badge-cause">
                                    ${escapeHtml(it.primary_cause)}
                                </span>
                            </td>
                            <td>
                                ${it.has_marking_data ? `
                                    <div class="cnm-s-fs-12px cnm-s-fw-800 cnm-u-text-gold">Diff: ${escapeHtml(it.marks_difference)}m</div>
                                    <div class="cnm-s-fs-11px cnm-u-color-muted">Unearned: ${escapeHtml(it.marks_unearned)}m • Pen: ${escapeHtml(it.marks_penalty)}m</div>
                                    <div class="cnm-s-fs-11px cnm-u-color-secondary">(${escapeHtml(it.awarded_marks)} / ${escapeHtml(it.max_marks)})</div>
                                ` : `<span class="cnm-s-fs-11p5px cnm-u-color-muted cnm-s-fst-italic">Omitted</span>`}
                            </td>
                            <td>
                                ${it.what_happened ? `<div class="cnm-s-fs-12px cnm-u-color-secondary cnm-u-mb-1"><strong class="cnm-u-color-muted">Happened:</strong> ${escapeHtml(it.what_happened)}</div>` : ''}
                                ${it.corrective_action ? `<div class="cnm-s-fs-11p5px cnm-u-text-success"><strong>Fix:</strong> ${escapeHtml(it.corrective_action)}</div>` : ''}
                            </td>
                            <td class="cnm-u-text-right">
                                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-1 cnm-s-ai-flex-end">
                                    ${isScheduled 
                                        ? `<span class="cnm-autopsy-badge cnm-s-bg-rgba-16-185-129-0p15 cnm-u-text-success cnm-s-b-1px-solid-rgba-16-185-129-0p3">✓ In Planner</span>`
                                        : `<button type="button" class="cnm-autopsy-btn-secondary cnm-btn-schedule-task cnm-s-p-4px-8px cnm-s-fs-11px" data-entry-uid="${safeEntryUid}">⚡ Plan Task</button>`}

                                    ${isReviewQueue
                                        ? `<span class="cnm-autopsy-badge cnm-s-bg-rgba-214-175-54-0p15 cnm-s-c-amber-bright cnm-s-b-1px-solid-rgba-214-175-54-0p3">🔁 In Review</span>`
                                        : `<button type="button" class="cnm-autopsy-btn-secondary cnm-btn-add-review cnm-s-p-4px-8px cnm-s-fs-11px" data-entry-uid="${safeEntryUid}">🔁 Review Queue</button>`}

                                    <div class="cnm-u-flex cnm-u-gap-1 cnm-s-mt-2px">
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-log-followup cnm-s-p-3px-6px cnm-u-text-10" data-entry-uid="${safeEntryUid}">🎯 Follow-Up</button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-edit-entry cnm-s-p-3px-6px cnm-u-text-10" data-entry-uid="${safeEntryUid}">✏️</button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-delete-entry cnm-s-p-3px-6px cnm-u-text-10 cnm-u-text-error" data-entry-uid="${safeEntryUid}">🗑️</button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        `;
                    }).join('');
                }
            }

            // Update Followup Table
            const folBody = document.getElementById('cnmFollowupTableBody');
            const folHeader = document.getElementById('cnmFollowupCountHeader');
            if (folHeader) folHeader.textContent = currentFollowups.length;
            if (folBody) {
                if (currentFollowups.length === 0) {
                    folBody.innerHTML = `
                    <tr id="cnmEmptyFollowupRow">
                        <td colspan="6" class="cnm-u-text-center cnm-s-p-24px-14px cnm-u-color-muted">
                            No follow-up practice sessions logged yet. Click "Follow-Up" on any reviewed mistake to record follow-up practice.
                        </td>
                    </tr>`;
                } else {
                    folBody.innerHTML = currentFollowups.map(fl => {
                        const pct = (fl.questions_attempted > 0) ? Math.round((fl.questions_correct / fl.questions_attempted) * 100) : 0;
                        return `
                        <tr>
                            <td>${escapeHtml(fl.practice_date)}</td>
                            <td><strong class="cnm-s-c-white">${escapeHtml(fl.topic)}</strong></td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-s-bg-rgba-59-130-246-0p15 cnm-s-c-blue-bright cnm-s-b-1px-solid-rgba-59-130-246-0p3">
                                    ${fl.is_repeat_of_original ? 'Re-solved Original' : 'New Fresh Practice'}
                                </span>
                            </td>
                            <td>${escapeHtml(fl.questions_correct)} / ${escapeHtml(fl.questions_attempted)} Qs</td>
                            <td><strong class="cnm-u-text-success">${pct}%</strong></td>
                            <td class="cnm-u-color-secondary cnm-s-fs-11p5px">${escapeHtml(fl.notes || '')}</td>
                        </tr>`;
                    }).join('');
                }
            }

        } catch (err) {
            console.error('[Mock Autopsy Reload Error]', err);
        }
    }

    // Listen to planner updates (e.g. from Daily Missions or Power Planner)
    window.addEventListener('cnm:planner-updated', () => {
        if (currentScoreId) {
            reloadAutopsyData(currentScoreId);
        }
    });

})();
</script>
