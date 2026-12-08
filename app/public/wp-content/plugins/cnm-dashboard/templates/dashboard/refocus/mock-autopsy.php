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
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; background: rgba(17, 26, 43, 0.96); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 10px; padding: 14px 18px;">
        <div>
            <strong style="color: #F8FAFC; font-size: 13.5px;">Connected REFOCUS Mock Autopsy Workspace</strong>
            <div style="color: #94A3B8; font-size: 12px; margin-top: 2px;">Analyse completed REINFORCE assessments and manual test logs with question-level classifications and planner linkage.</div>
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
                <span class="cnm-autopsy-chip-val" style="color: #D6AF36;"><?php echo esc_html($dto->userName ?? 'Student'); ?></span>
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
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; flex: 1; min-width: 0; max-width: 100%;">
            <label for="cnmAutopsyTestSelect" style="font-size: 12px; font-weight: 700; color: #94A3B8; white-space: nowrap;">Select Test Attempt:</label>
            <select id="cnmAutopsyTestSelect" class="cnm-autopsy-select" style="min-width: 0; max-width: 100%; width: 100%;">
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

        <div style="display: flex; align-items: center; gap: 10px;">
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
    <div class="cnm-autopsy-card" style="text-align: center; padding: 48px 24px;">
        <div style="font-size: 36px; margin-bottom: 12px;">📊</div>
        <h2 style="font-size: 18px; font-weight: 800; color: #FFFFFF; margin: 0 0 8px 0;">No Test Attempts Logged Yet</h2>
        <p style="font-size: 13px; color: #94A3B8; max-width: 520px; margin: 0 auto 20px auto; line-height: 1.5;">
            Mock Autopsy links to your saved test scores from the authoritative test log.
            Log your first test attempt with total marks, subject scores, and question counts to diagnose mistakes and fix score leaks.
        </p>
        <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-autopsy-btn-gold" style="font-size: 13px; padding: 10px 22px;">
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
            <span class="cnm-autopsy-badge" style="background: rgba(214,175,54,0.15); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3);">
                Saved test result
            </span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-bottom: 16px;">
            <div>
                <span class="cnm-autopsy-chip-lbl">Test Name</span>
                <div style="font-size: 15px; font-weight: 800; color: #FFFFFF; margin-top: 3px;" id="cnmTestNameVal"><?php echo esc_html($test['display_name']); ?></div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Attempt Date</span>
                <div style="font-size: 14px; font-weight: 700; color: #CBD5E1; margin-top: 3px;" id="cnmTestDateVal"><?php echo esc_html($test['attempt_date']); ?></div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Score Obtained</span>
                <div style="font-size: 18px; font-weight: 900; color: #D6AF36; margin-top: 2px;" id="cnmTestScoreVal">
                    <?php echo esc_html((string) $test['score_obtained']); ?> <span style="font-size: 12px; color: #94A3B8; font-weight: 600;">/ <?php echo esc_html((string) $test['max_marks']); ?> (<?php echo esc_html((string) $test['score_percentage']); ?>%)</span>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Total Paper Questions</span>
                <div style="font-size: 15px; font-weight: 800; color: #FFFFFF; margin-top: 3px;" id="cnmPaperQuestionsVal">
                    <?php echo $test['total_paper_questions'] > 0 ? "{$test['total_paper_questions']} Questions" : "Not specified"; ?>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Recorded Breakdown</span>
                <div style="font-size: 12.5px; color: #CBD5E1; margin-top: 4px;" id="cnmSavedBreakdownVal">
                    <span style="color: #34D399; font-weight: 700;"><?php echo (int) $test['correct_count']; ?> Correct</span> • 
                    <span style="color: #F87171; font-weight: 700;"><?php echo (int) $test['incorrect_count']; ?> Incorrect</span> • 
                    <span style="color: #FBBF24; font-weight: 700;"><?php echo (int) $test['unattempted_count']; ?> Unattempted</span>
                </div>
            </div>
            <div>
                <span class="cnm-autopsy-chip-lbl">Percentile</span>
                <div style="font-size: 13px; color: #CBD5E1; margin-top: 4px;" id="cnmPercentileVal">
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
        <div style="font-size: 20px; line-height: 1;">⚠️</div>
        <div style="flex: 1;">
            <strong style="color: #F59E0B; font-size: 13px;">Reconciliation Notice: Reviewed Counts Conflict with Saved Test Totals</strong>
            <ul id="cnmReconciliationList" style="margin: 6px 0 0 16px; padding: 0;">
                <?php foreach ($reconciliation['conflict_messages'] as $msg): ?>
                    <li><?php echo esc_html($msg); ?></li>
                <?php endforeach; ?>
            </ul>
            <div style="font-size: 11px; color: #CBD5E1; margin-top: 6px;">
                Please verify question numbers and outcome types. Partial analysis is fully supported, but reviewed counts should not exceed total paper counts.
            </div>
        </div>
    </div>

    <!-- 5. HONEST PARTIAL COVERAGE & ACCURACY METRICS GRID -->
    <div class="cnm-autopsy-grid-4">
        <!-- Card 1: Partial Coverage -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Reviewed Coverage</span>
            <div style="font-size: 24px; font-weight: 900; color: #D6AF36; margin: 6px 0 2px 0;" id="cnmCoverageVal">
                <?php 
                if ($metrics['coverage_percentage'] !== null) {
                    echo "{$metrics['coverage_percentage']}%";
                } else {
                    echo "{$metrics['reviewed_count']} Questions";
                }
                ?>
            </div>
            <div style="font-size: 11.5px; color: #94A3B8;" id="cnmCoverageSub">
                <?php 
                if ($metrics['total_paper_questions'] > 0) {
                    echo "{$metrics['reviewed_count']} of {$metrics['total_paper_questions']} paper questions reviewed";
                } else {
                    echo "Paper question count not recorded";
                }
                ?>
            </div>
            <div style="font-size: 11px; color: #94A3B8; margin-top: 6px; font-style: italic;">
                Never extrapolated: reflects reviewed questions only.
            </div>
        </div>

        <!-- Card 2: Fully Correct Rate & Credit Earned -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Fully Correct Rate</span>
            <div style="font-size: 24px; font-weight: 900; color: #34D399; margin: 6px 0 2px 0;" id="cnmAccuracyVal">
                <?php 
                if ($metrics['fully_correct_rate'] !== null) {
                    echo "{$metrics['fully_correct_rate']}%";
                } else {
                    echo "<span style='font-size: 16px; color: #94A3B8;'>Unavailable</span>";
                }
                ?>
            </div>
            <div style="font-size: 11.5px; color: #94A3B8;" id="cnmAccuracySub">
                <?php 
                if ($metrics['reviewed_attempted'] > 0) {
                    echo "{$metrics['reviewed_correct']} fully correct of {$metrics['reviewed_attempted']} attempted reviewed questions";
                } else {
                    echo "0 attempted questions reviewed (denominator unavailable)";
                }
                ?>
            </div>
            <div style="font-size: 11.5px; color: #CBD5E1; margin-top: 6px; padding-top: 6px; border-top: 1px solid rgba(255,255,255,0.06);" id="cnmCreditEarnedBox">
                Credit earned: <strong style="color: #FBBF24;" id="cnmCreditEarnedVal"><?php 
                    echo ($metrics['credit_earned_on_reviewed_attempts'] !== null) 
                        ? "{$metrics['credit_earned_on_reviewed_attempts']}%" 
                        : 'Unavailable'; 
                ?></strong>
                <span style="font-size: 11px; color: #94A3B8;" id="cnmCreditEarnedSub">
                    (<?php echo esc_html((string) $metrics['attempted_awarded_marks_sum']); ?> / <?php echo esc_html((string) $metrics['attempted_max_marks_sum']); ?> marks on marked attempts)
                </span>
            </div>
            <div style="font-size: 11px; color: #94A3B8; margin-top: 4px; font-style: italic;">
                Excludes unattempted & unknown. Credit reflects net marks after negative marking penalties.
            </div>
        </div>

        <!-- Card 3: Mistakes Reviewed -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Mistakes Reviewed</span>
            <div style="font-size: 24px; font-weight: 900; color: #F87171; margin: 6px 0 2px 0;" id="cnmMistakesCountVal">
                <?php echo (int) $metrics['mistakes_count']; ?>
            </div>
            <div style="font-size: 11.5px; color: #94A3B8;" id="cnmMistakesSub">
                <?php echo "{$metrics['reviewed_incorrect']} incorrect • {$metrics['reviewed_partially_correct']} partial • {$metrics['reviewed_unattempted']} unattempted"; ?>
            </div>
            <div style="font-size: 11.5px; color: #94A3B8; margin-top: 6px;">
                Top cause: <strong style="color: #FDE047;" id="cnmTopCauseVal"><?php echo esc_html($metrics['top_primary_cause_display'] ?? $metrics['top_primary_cause'] ?? 'None recorded'); ?></strong>
            </div>
        </div>

        <!-- Card 4: Corrective Action Status -->
        <div class="cnm-autopsy-card">
            <span class="cnm-autopsy-chip-lbl">Corrective Actions</span>
            <div style="font-size: 24px; font-weight: 900; color: #C084FC; margin: 6px 0 2px 0;" id="cnmActionsVal">
                <?php echo (int) $metrics['published_tasks_count']; ?> <span style="font-size: 14px; color: #94A3B8;">/ <?php echo (int) $metrics['mistakes_count']; ?></span>
            </div>
            <div style="font-size: 11.5px; color: #94A3B8;" id="cnmActionsSub">
                <?php echo "{$metrics['published_tasks_count']} scheduled in Planner • {$metrics['linked_review_queue_count']} in Review Queue"; ?>
            </div>
            <div style="font-size: 11.5px; color: #94A3B8; margin-top: 6px;">
                Follow-up practice entries: <strong style="color: #38BDF8;" id="cnmFollowupCountVal"><?php echo count($followups); ?></strong>
            </div>
        </div>
    </div>

    <!-- 5.1 ALL 5 OUTCOMES SEPARATELY DISPLAYED -->
    <div style="background: rgba(15, 15, 17, 0.7); border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 8px; padding: 12px 18px; margin-top: 14px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">
        <div style="font-size: 12px; font-weight: 800; color: #94A3B8; text-transform: uppercase; letter-spacing: 0.05em; display: flex; align-items: center; gap: 6px;">
            <span>📊</span> Reviewed outcomes:
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 10px; font-size: 12px;" id="cnmOutcomePillsWrap">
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
                <span style="font-size: 11.5px; color: #94A3B8;">
                    Exact arithmetic from reviewed questions — not guaranteed recoverable marks.
                </span>
            </div>
            <div style="font-size: 11.5px; color: #CBD5E1; background: rgba(255,255,255,0.04); padding: 4px 10px; border-radius: 6px; border: 1px solid rgba(255,255,255,0.08);">
                Rule: <strong>+4 / -1 Question = 5 Marks Difference</strong> (4 Unearned + 1 Penalty)
            </div>
        </div>

        <!-- 3 Score Metric Tiles -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 20px;">
            <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(214,175,54,0.25); border-radius: 8px; padding: 14px;">
                <span class="cnm-autopsy-chip-lbl">Difference from full credit</span>
                <div style="font-size: 26px; font-weight: 900; color: #D6AF36; margin-top: 4px;" id="cnmTotalDiffVal">
                    <?php echo esc_html((string) $marks['total_marks_difference']); ?> <span style="font-size: 13px; color: #94A3B8;">Marks</span>
                </div>
                <div style="font-size: 11.5px; color: #94A3B8; margin-top: 2px;" id="cnmTotalDiffSub">
                    <?php echo esc_html((string) $marks['total_unearned_marks']); ?> unearned + <?php echo esc_html((string) $marks['total_penalty_marks']); ?> penalty across <?php echo (int) $marks['entries_with_marking']; ?> marked questions
                </div>
            </div>

            <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(245,158,11,0.25); border-radius: 8px; padding: 14px;">
                <span class="cnm-autopsy-chip-lbl">Unearned Marks (Positive Credit Lost)</span>
                <div style="font-size: 26px; font-weight: 900; color: #F59E0B; margin-top: 4px;" id="cnmUnearnedVal">
                    <?php echo esc_html((string) $marks['total_unearned_marks']); ?> <span style="font-size: 13px; color: #94A3B8;">Marks</span>
                </div>
                <div style="font-size: 11.5px; color: #94A3B8; margin-top: 2px;">
                    Full credit not earned: max(0, max_marks - awarded_marks)
                </div>
            </div>

            <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(239,68,68,0.25); border-radius: 8px; padding: 14px;">
                <span class="cnm-autopsy-chip-lbl">Negative Marking Penalty</span>
                <div style="font-size: 26px; font-weight: 900; color: #EF4444; margin-top: 4px;" id="cnmPenaltyVal">
                    <?php echo esc_html((string) $marks['total_penalty_marks']); ?> <span style="font-size: 13px; color: #94A3B8;">Marks</span>
                </div>
                <div style="font-size: 11.5px; color: #94A3B8; margin-top: 2px;">
                    Deducted from earned score: max(0, -awarded_marks)
                </div>
            </div>
        </div>

        <?php if ($marks['entries_without_marking'] > 0): ?>
        <div style="font-size: 11.5px; color: #94A3B8; font-style: italic; margin-bottom: 14px; background: rgba(255,255,255,0.02); padding: 6px 12px; border-radius: 6px;">
            ℹ️ Note: <?php echo (int) $marks['entries_without_marking']; ?> question<?php echo $marks['entries_without_marking'] > 1 ? 's were' : ' was'; ?> reviewed without marking data and excluded from marks arithmetic. No figures are fabricated.
        </div>
        <?php endif; ?>

        <!-- Two Column Layout: Primary Cause Distribution & Subject Breakdown -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px;">
            <!-- Primary Cause Breakdown -->
            <div style="background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.05); border-radius: 8px; padding: 16px;">
                <h4 style="font-size: 12.5px; font-weight: 800; color: #FFFFFF; margin: 0 0 12px 0; text-transform: uppercase;">
                    Primary Cause Distribution (1 Cause Per Question)
                </h4>
                <div style="display: flex; flex-direction: column; gap: 8px;" id="cnmCauseDistributionWrap">
                    <?php 
                    $hasAnyCauseData = false;
                    foreach ($marks['cause_breakdown'] as $cName => $cInfo): 
                        if ($cInfo['count'] === 0) continue;
                        $hasAnyCauseData = true;
                        $cDiff = $cInfo['marks_difference'];
                        $cUnearned = $cInfo['marks_unearned'];
                        $cPenalty = $cInfo['marks_penalty'];
                    ?>
                    <div style="border-bottom: 1px solid rgba(255,255,255,0.04); padding-bottom: 6px;">
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 2px;">
                            <strong style="color: #FDE047;"><?php echo esc_html($cName); ?></strong>
                            <span><?php echo (int) $cInfo['count']; ?> Qs • <strong style="color: #D6AF36;"><?php echo esc_html((string) $cDiff); ?>m diff</strong></span>
                        </div>
                        <div style="font-size: 11.5px; color: #94A3B8; display: flex; justify-content: space-between;">
                            <span>Unearned: <?php echo esc_html((string) $cUnearned); ?>m</span>
                            <span>Penalty: <?php echo esc_html((string) $cPenalty); ?>m</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php if (!$hasAnyCauseData): ?>
                    <div style="font-size: 12px; color: #94A3B8; text-align: center; padding: 12px;">
                        No question causes recorded yet.
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Subject Concentration Breakdown -->
            <div style="background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.05); border-radius: 8px; padding: 16px;">
                <h4 style="font-size: 12.5px; font-weight: 800; color: #FFFFFF; margin: 0 0 12px 0; text-transform: uppercase;">
                    Subject Leakage Breakdown
                </h4>
                <div style="display: flex; flex-direction: column; gap: 10px;" id="cnmSubjectBreakdownWrap">
                    <?php 
                    $hasAnySubjectData = false;
                    foreach ($marks['subject_breakdown'] as $sName => $sInfo): 
                        $hasAnySubjectData = true;
                    ?>
                    <div style="border-bottom: 1px solid rgba(255,255,255,0.04); padding-bottom: 6px;">
                        <div style="display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 2px;">
                            <strong style="color: #60A5FA;"><?php echo esc_html($sName); ?></strong>
                            <span><?php echo (int) $sInfo['mistakes_count']; ?> Mistakes • <strong style="color: #D6AF36;"><?php echo esc_html((string) $sInfo['marks_difference']); ?>m diff</strong></span>
                        </div>
                        <div style="font-size: 11.5px; color: #94A3B8; display: flex; justify-content: space-between;">
                            <span>Top cause: <em style="color: #FDE047;"><?php echo esc_html($sInfo['top_cause']); ?></em></span>
                            <span>Unearned: <?php echo esc_html((string) $sInfo['marks_unearned']); ?>m • Penalty: <?php echo esc_html((string) $sInfo['marks_penalty']); ?>m</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php if (!$hasAnySubjectData): ?>
                    <div style="font-size: 12px; color: #94A3B8; text-align: center; padding: 12px;">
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
                <span style="font-size: 11.5px; color: #94A3B8;">
                    Deterministic observations based strictly on reviewed question evidence.
                </span>
            </div>
            <div style="font-size: 11px; color: #94A3B8;">
                Product Rule: <strong>Min. 3 reviewed mistakes with causes</strong>
            </div>
        </div>

        <div id="cnmObservationsContainer">
            <?php if ($observations['is_sample_sparse']): ?>
            <!-- Sparse Sample State -->
            <div style="background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.1); border-radius: 8px; padding: 18px 20px; text-align: center; color: #94A3B8;">
                <div style="font-size: 22px; margin-bottom: 6px;">⚖️</div>
                <strong style="color: #FBBF24; font-size: 13px; display: block; margin-bottom: 4px;">Minimum Sample Size Not Reached</strong>
                <p style="font-size: 12px; margin: 0; max-width: 480px; margin: 0 auto; line-height: 1.5;">
                    <?php echo esc_html($observations['sparse_message']); ?>
                    Recording at least 3 reviewed mistakes with causes provides sufficient evidence to display descriptive student-reported patterns.
                </p>
            </div>
            <?php else: ?>
            <!-- Observations List -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; margin-bottom: 20px;">
                <?php foreach ($observations['items'] as $obs): ?>
                <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(214,175,54,0.25); border-left: 4px solid #D6AF36; border-radius: 8px; padding: 14px 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: #D6AF36; letter-spacing: 0.04em;">
                            <?php echo esc_html($obs['category']); ?>
                        </span>
                        <span style="font-size: 11px; color: #94A3B8;">Scope: <?php echo esc_html($obs['scope']); ?></span>
                    </div>
                    <div style="font-size: 13.5px; font-weight: 800; color: #FFFFFF; line-height: 1.35; margin-bottom: 6px;">
                        <?php echo esc_html($obs['title']); ?>
                    </div>
                    <div style="font-size: 12px; color: #CBD5E1; line-height: 1.4;">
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
        <div style="margin-top: 16px; background: rgba(16,185,129,0.05); border: 1px solid rgba(16,185,129,0.25); border-radius: 8px; padding: 16px 18px;" id="cnmSuggestedActionBox">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <div style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: #34D399; margin-bottom: 2px;">
                        🎯 Recommended Corrective Plan for: <?php echo esc_html($sAction['primary_cause']); ?>
                    </div>
                    <div style="font-size: 14px; font-weight: 800; color: #FFFFFF;">
                        <?php echo esc_html($sAction['title']); ?>
                    </div>
                    <div style="font-size: 12px; color: #94A3B8; margin-top: 4px;">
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

        <div style="overflow-x: auto;">
            <table class="cnm-autopsy-table" id="cnmQuestionsTable">
                <thead>
                    <tr>
                        <th style="width: 60px;">Ref</th>
                        <th style="width: 140px;">Subject & Topic</th>
                        <th style="width: 110px;">Outcome</th>
                        <th style="width: 160px;">Primary Cause</th>
                        <th style="width: 130px;">Marks Math</th>
                        <th>Diagnosis & Corrective Action</th>
                        <th style="width: 150px; text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody id="cnmQuestionsTableBody">
                    <?php if (empty($items)): ?>
                    <tr id="cnmEmptyQuestionsRow">
                        <td colspan="7" style="text-align: center; padding: 32px 14px; color: #94A3B8;">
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
                                <strong style="color: #FFFFFF; font-size: 13px;"><?php echo esc_html($it['question_ref']); ?></strong>
                                <div style="font-size: 11px; color: #94A3B8;"><?php echo esc_html($it['question_type']); ?></div>
                            </td>
                            <td>
                                <strong style="color: #60A5FA;"><?php echo esc_html($it['subject']); ?></strong>
                                <?php if (!empty($it['chapter_link'])): ?>
                                    <div style="font-size: 11.5px; color: #94A3B8;"><?php echo esc_html($it['chapter_link']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge <?php echo esc_attr($outcomeBadgeClass); ?>">
                                    <?php echo esc_html(str_replace('_', ' ', $it['outcome'])); ?>
                                </span>
                                <?php if ($it['outcome'] === 'unattempted' && !empty($it['unattempted_reason'])): ?>
                                    <div style="font-size: 11px; color: #94A3B8; margin-top: 3px;">
                                        (<?php echo esc_html(str_replace('_', ' ', $it['unattempted_reason'])); ?>)
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-badge-cause">
                                    <?php echo esc_html($it['primary_cause']); ?>
                                </span>
                                <?php if (!empty($it['contributing_causes_list'])): ?>
                                    <div style="font-size: 11px; color: #94A3B8; margin-top: 4px;">
                                        + <?php echo esc_html(implode(', ', $it['contributing_causes_list'])); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($it['has_marking_data'])): ?>
                                    <div style="font-size: 12px; font-weight: 800; color: #D6AF36;">
                                        Diff: <?php echo esc_html((string) $it['marks_difference']); ?>m
                                    </div>
                                    <div style="font-size: 11px; color: #94A3B8;">
                                        Unearned: <?php echo esc_html((string) $it['marks_unearned']); ?>m • Pen: <?php echo esc_html((string) $it['marks_penalty']); ?>m
                                    </div>
                                    <div style="font-size: 11px; color: #CBD5E1;">
                                        (<?php echo esc_html((string) $it['awarded_marks']); ?> / <?php echo esc_html((string) $it['max_marks']); ?>)
                                    </div>
                                <?php else: ?>
                                    <span style="font-size: 11.5px; color: #94A3B8; font-style: italic;">Omitted</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($it['what_happened'])): ?>
                                    <div style="font-size: 12px; color: #CBD5E1; margin-bottom: 4px;">
                                        <strong style="color: #94A3B8;">Happened:</strong> <?php echo esc_html($it['what_happened']); ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($it['corrective_action'])): ?>
                                    <div style="font-size: 11.5px; color: #34D399;">
                                        <strong>Fix:</strong> <?php echo esc_html($it['corrective_action']); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: right;">
                                <div style="display: flex; flex-direction: column; gap: 4px; align-items: flex-end;">
                                    <?php if ($isScheduled): ?>
                                        <span class="cnm-autopsy-badge" style="background: rgba(16,185,129,0.15); color: #34D399; border: 1px solid rgba(16,185,129,0.3);" title="Corrective task scheduled in Weekly Power Planner">
                                            ✓ In Planner
                                        </span>
                                    <?php else: ?>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-schedule-task" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" style="padding: 4px 8px; font-size: 11px;" title="Preview and schedule corrective task into Power Planner">
                                            ⚡ Plan Task
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($isReviewQueue): ?>
                                        <span class="cnm-autopsy-badge" style="background: rgba(214,175,54,0.15); color: #FDE047; border: 1px solid rgba(214,175,54,0.3);" title="Concept added to Review Queue for active recall">
                                            🔁 In Review
                                        </span>
                                    <?php else: ?>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-add-review" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" style="padding: 4px 8px; font-size: 11px;" title="1-click add to Review Queue for active recall">
                                            🔁 Review Queue
                                        </button>
                                    <?php endif; ?>

                                    <div style="display: flex; gap: 4px; margin-top: 2px;">
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-log-followup" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" style="padding: 3px 6px; font-size: 10px;" title="Log follow-up practice attempt">
                                            🎯 Follow-Up
                                        </button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-edit-entry" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" style="padding: 3px 6px; font-size: 10px;" title="Edit entry">
                                            ✏️
                                        </button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-delete-entry" data-entry-uid="<?php echo esc_attr($it['entry_uid']); ?>" style="padding: 3px 6px; font-size: 10px; color: #F87171;" title="Delete entry">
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
            <span style="font-size: 11px; color: #94A3B8;">
                Separate from historical test score • Re-solve original vs new practice
            </span>
        </div>

        <div style="overflow-x: auto;">
            <table class="cnm-autopsy-table" id="cnmFollowupTable">
                <thead>
                    <tr>
                        <th style="width: 100px;">Date</th>
                        <th>Topic / Reference</th>
                        <th style="width: 140px;">Type</th>
                        <th style="width: 120px;">Attempted / Correct</th>
                        <th style="width: 100px;">Accuracy</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody id="cnmFollowupTableBody">
                    <?php if (empty($followups)): ?>
                    <tr id="cnmEmptyFollowupRow">
                        <td colspan="6" style="text-align: center; padding: 24px 14px; color: #64748B;">
                            No follow-up practice sessions logged yet. Click "Follow-Up" on any reviewed mistake to record follow-up practice.
                        </td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($followups as $fl): 
                            $pct = ($fl['questions_attempted'] > 0) ? round(($fl['questions_correct'] / $fl['questions_attempted']) * 100, 1) : 0;
                        ?>
                        <tr>
                            <td><?php echo esc_html($fl['practice_date']); ?></td>
                            <td><strong style="color: #FFFFFF;"><?php echo esc_html($fl['topic']); ?></strong></td>
                            <td>
                                <span class="cnm-autopsy-badge" style="background: rgba(59,130,246,0.15); color: #60A5FA; border: 1px solid rgba(59,130,246,0.3);">
                                    <?php echo !empty($fl['is_repeat_of_original']) ? 'Re-solved Original' : 'New Fresh Practice'; ?>
                                </span>
                            </td>
                            <td><?php echo (int) $fl['questions_correct']; ?> / <?php echo (int) $fl['questions_attempted']; ?> Qs</td>
                            <td><strong style="color: #34D399;"><?php echo (float) $pct; ?>%</strong></td>
                            <td style="color: #CBD5E1; font-size: 11.5px;"><?php echo esc_html($fl['notes']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php endif; ?>

    <!-- MODAL 1: FAST MISTAKE ENTRY / EDIT MODAL -->
    <div id="cnmMistakeModal" class="cnm-autopsy-modal-backdrop" style="display: none;">
        <div class="cnm-autopsy-modal-box">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px;">
                <h3 style="font-size: 16px; font-weight: 800; color: #D6AF36; margin: 0;" id="cnmMistakeModalTitle">
                    ⚡ Fast Mistake Entry
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCloseMistakeModal" style="padding: 4px 10px;">✕</button>
            </div>

            <form id="cnmMistakeForm">
                <input type="hidden" id="entryUidInput" name="entry_uid" value="">
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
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

                <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 12px; margin-bottom: 12px;">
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

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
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
                    <div class="cnm-autopsy-form-row" id="unattemptedReasonWrap" style="display: none;">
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

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label for="primaryCauseInput">Single Primary Cause *</label>
                    <select id="primaryCauseInput" class="cnm-autopsy-select" required>
                        <?php foreach (\CNM\Dashboard\Database\MockAutopsyRepository::PRIMARY_CAUSES as $pc): ?>
                            <option value="<?php echo esc_attr($pc); ?>"><?php echo esc_html($pc); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Marks Math Section -->
                <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.08); border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <span style="font-size: 11.5px; font-weight: 700; color: #D6AF36; text-transform: uppercase;">Marks Accounting</span>
                        <label style="font-size: 11px; color: #94A3B8; display: flex; align-items: center; gap: 4px; cursor: pointer;">
                            <input type="checkbox" id="hasMarkingDataInput" checked> Include marking data
                        </label>
                    </div>

                    <div id="markingFieldsWrap" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="cnm-autopsy-form-row">
                            <label for="maxMarksInput">Max Marks</label>
                            <input type="number" step="0.5" id="maxMarksInput" class="cnm-autopsy-input" value="4.0">
                        </div>
                        <div class="cnm-autopsy-form-row">
                            <label for="awardedMarksInput">Awarded Marks</label>
                            <input type="number" step="0.5" id="awardedMarksInput" class="cnm-autopsy-input" value="-1.0">
                        </div>
                    </div>
                    <div id="marksPreviewBox" style="font-size: 11px; color: #94A3B8; margin-top: 8px; border-top: 1px solid rgba(255,255,255,0.04); padding-top: 6px;">
                        Preview: <strong>5.0 Marks Difference</strong> = 4.0 Unearned + 1.0 Negative Penalty
                    </div>
                </div>

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label for="whatHappenedInput">What Happened? (Diagnosis / Explanation)</label>
                    <textarea id="whatHappenedInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Inverted the numerator/denominator in the rate law calculation..."></textarea>
                </div>

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label for="correctiveActionInput">What Will I Do Differently? (Corrective Action)</label>
                    <textarea id="correctiveActionInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Always write down the algebraic expression before plugging in numerical constants."></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 14px;">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelMistakeModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold" id="cnmBtnSaveMistake">
                        💾 Save Mistake Entry
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: SCHEDULE CORRECTIVE TASK IN PLANNER -->
    <div id="cnmScheduleTaskModal" class="cnm-autopsy-modal-backdrop" style="display: none;">
        <div class="cnm-autopsy-modal-box">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px;">
                <h3 style="font-size: 16px; font-weight: 800; color: #D6AF36; margin: 0;">
                    ⚡ Schedule Corrective Task in Power Planner
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCloseScheduleModal" style="padding: 4px 10px;">✕</button>
            </div>

            <form id="cnmScheduleTaskForm">
                <input type="hidden" id="schedEntryUidInput" value="">
                
                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Task Objective</label>
                    <input type="text" id="schedObjectiveInput" class="cnm-autopsy-input" required>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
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

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Duration (Minutes)</label>
                    <input type="number" id="schedDurationInput" class="cnm-autopsy-input" value="45" min="15" max="240" step="15" required>
                </div>

                <div style="background: rgba(16,185,129,0.06); border: 1px solid rgba(16,185,129,0.25); border-radius: 8px; padding: 12px; font-size: 11.5px; color: #CBD5E1; margin-bottom: 12px;">
                    📌 <strong>Workflow Rule:</strong> Publishing this task adds it to your Weekly Power Planner and Daily Missions.
                    Completing this task records <em>"Corrective task completed"</em> (not "Mistake resolved").
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelScheduleModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold">
                        🚀 Publish to Weekly Planner
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 3: 1-CLICK ADD TO REVIEW QUEUE -->
    <div id="cnmReviewQueueModal" class="cnm-autopsy-modal-backdrop" style="display: none;">
        <div class="cnm-autopsy-modal-box">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px;">
                <h3 style="font-size: 16px; font-weight: 800; color: #D6AF36; margin: 0;">
                    🔁 Add to Review Queue (Active Recall)
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCloseReviewModal" style="padding: 4px 10px;">✕</button>
            </div>

            <form id="cnmReviewQueueForm">
                <input type="hidden" id="rqEntryUidInput" value="">
                
                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Recall Prompt (Question / Challenge)</label>
                    <textarea id="rqPromptInput" rows="2" class="cnm-autopsy-textarea" required></textarea>
                </div>

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Hidden Concept Note (Revealed After Recall)</label>
                    <textarea id="rqNoteInput" rows="3" class="cnm-autopsy-textarea" required></textarea>
                </div>

                <div style="font-size: 11.5px; color: #94A3B8; margin-bottom: 12px;">
                    Default scheduled date: <strong>Tomorrow</strong> in Asia/Kolkata (Interval: 1 day).
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelReviewModal">Cancel</button>
                    <button type="submit" class="cnm-autopsy-btn-gold">
                        ➕ Add to Review Queue
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: LOG FOLLOW-UP PRACTICE -->
    <div id="cnmFollowupModal" class="cnm-autopsy-modal-backdrop" style="display: none;">
        <div class="cnm-autopsy-modal-box">
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 12px;">
                <h3 style="font-size: 16px; font-weight: 800; color: #38BDF8; margin: 0;">
                    🎯 Log Follow-Up Practice Attempt
                </h3>
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCloseFollowupModal" style="padding: 4px 10px;">✕</button>
            </div>

            <form id="cnmFollowupForm">
                <input type="hidden" id="folEntryUidInput" value="">
                
                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Practice Date</label>
                    <input type="date" id="folDateInput" class="cnm-autopsy-input" value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Topic / Concept</label>
                    <input type="text" id="folTopicInput" class="cnm-autopsy-input" required>
                </div>

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Practice Mode</label>
                    <select id="folIsRepeatInput" class="cnm-autopsy-select">
                        <option value="1">Re-solving original mistake question</option>
                        <option value="0">New fresh practice problem on same concept</option>
                    </select>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 12px;">
                    <div class="cnm-autopsy-form-row">
                        <label>Questions Attempted</label>
                        <input type="number" id="folAttemptedInput" class="cnm-autopsy-input" value="1" min="1" required>
                    </div>
                    <div class="cnm-autopsy-form-row">
                        <label>Questions Correct</label>
                        <input type="number" id="folCorrectInput" class="cnm-autopsy-input" value="1" min="0" required>
                    </div>
                </div>

                <div class="cnm-autopsy-form-row" style="margin-bottom: 12px;">
                    <label>Observations / Notes</label>
                    <textarea id="folNotesInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Re-solved cleanly in 90 seconds without algebra slips."></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px;">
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
            previewBox.innerHTML = '<em style="color: #64748B;">Marking data omitted for this question. Excluded from numerical aggregates.</em>';
            return;
        }

        markingWrap.style.display = 'grid';
        const maxM = parseFloat(document.getElementById('maxMarksInput').value) || 0;
        const awardedM = parseFloat(document.getElementById('awardedMarksInput').value) || 0;

        const unearned = Math.max(0, maxM - Math.max(0, awardedM));
        const penalty = Math.max(0, -awardedM);
        const diff = maxM - awardedM;

        previewBox.innerHTML = `Preview: <strong style="color: #D6AF36;">${diff.toFixed(1)} Marks Difference</strong> = ${unearned.toFixed(1)} Unearned + ${penalty.toFixed(1)} Penalty`;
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
            if (accEl) accEl.innerHTML = (m.fully_correct_rate !== null) ? `${m.fully_correct_rate}%` : '<span style="font-size: 16px; color: #94A3B8;">Unavailable</span>';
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
            if (actEl) actEl.innerHTML = `${m.published_tasks_count} <span style="font-size: 14px; color: #94A3B8;">/ ${m.mistakes_count}</span>`;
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
            if (diffEl) diffEl.innerHTML = `${mk.total_marks_difference} <span style="font-size: 13px; color: #94A3B8;">Marks</span>`;
            if (diffSub) diffSub.textContent = `${mk.total_unearned_marks} unearned + ${mk.total_penalty_marks} penalty across ${mk.entries_with_marking} marked questions`;
            if (unearnEl) unearnEl.innerHTML = `${mk.total_unearned_marks} <span style="font-size: 13px; color: #94A3B8;">Marks</span>`;
            if (penEl) penEl.innerHTML = `${mk.total_penalty_marks} <span style="font-size: 13px; color: #94A3B8;">Marks</span>`;

            // Update Observations Card
            const obsContainer = document.getElementById('cnmObservationsContainer');
            if (obsContainer && data.observations) {
                if (data.observations.is_sample_sparse) {
                    obsContainer.innerHTML = `
                    <div style="background: rgba(255,255,255,0.02); border: 1px dashed rgba(255,255,255,0.1); border-radius: 8px; padding: 18px 20px; text-align: center; color: #94A3B8;">
                        <div style="font-size: 22px; margin-bottom: 6px;">⚖️</div>
                        <strong style="color: #FBBF24; font-size: 13px; display: block; margin-bottom: 4px;">Minimum Sample Size Not Reached</strong>
                        <p style="font-size: 12px; margin: 0; max-width: 480px; margin: 0 auto; line-height: 1.5;">
                            ${escapeHtml(data.observations.sparse_message)}
                            Recording at least 3 reviewed mistakes with causes provides sufficient evidence to display descriptive student-reported patterns.
                        </p>
                    </div>`;
                } else {
                    obsContainer.innerHTML = `
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; margin-bottom: 20px;">
                        ${data.observations.items.map(obs => `
                            <div style="background: rgba(0,0,0,0.3); border: 1px solid rgba(214,175,54,0.25); border-left: 4px solid #D6AF36; border-radius: 8px; padding: 14px 16px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                                    <span style="font-size: 11px; font-weight: 800; text-transform: uppercase; color: #D6AF36; letter-spacing: 0.04em;">${escapeHtml(obs.category)}</span>
                                    <span style="font-size: 11px; color: #94A3B8;">Scope: ${escapeHtml(obs.scope)}</span>
                                </div>
                                <div style="font-size: 13.5px; font-weight: 800; color: #FFFFFF; line-height: 1.35; margin-bottom: 6px;">${escapeHtml(obs.title)}</div>
                                <div style="font-size: 12px; color: #CBD5E1; line-height: 1.4;">${escapeHtml(obs.detail)}</div>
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
                        <td colspan="7" style="text-align: center; padding: 32px 14px; color: #94A3B8;">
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
                                <strong style="color: #FFFFFF; font-size: 13px;">${escapeHtml(it.question_ref)}</strong>
                                <div style="font-size: 11px; color: #94A3B8;">${escapeHtml(it.question_type || 'MCQ')}</div>
                            </td>
                            <td>
                                <strong style="color: #60A5FA;">${escapeHtml(it.subject)}</strong>
                                ${it.chapter_link ? `<div style="font-size: 11.5px; color: #94A3B8;">${escapeHtml(it.chapter_link)}</div>` : ''}
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge ${badgeClass}">
                                    ${escapeHtml((it.outcome || '').replace('_', ' '))}
                                </span>
                                ${(it.outcome === 'unattempted' && it.unattempted_reason) ? `<div style="font-size: 11px; color: #94A3B8; margin-top: 3px;">(${escapeHtml(String(it.unattempted_reason).replace('_', ' '))})</div>` : ''}
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-badge-cause">
                                    ${escapeHtml(it.primary_cause)}
                                </span>
                            </td>
                            <td>
                                ${it.has_marking_data ? `
                                    <div style="font-size: 12px; font-weight: 800; color: #D6AF36;">Diff: ${escapeHtml(it.marks_difference)}m</div>
                                    <div style="font-size: 11px; color: #94A3B8;">Unearned: ${escapeHtml(it.marks_unearned)}m • Pen: ${escapeHtml(it.marks_penalty)}m</div>
                                    <div style="font-size: 11px; color: #CBD5E1;">(${escapeHtml(it.awarded_marks)} / ${escapeHtml(it.max_marks)})</div>
                                ` : `<span style="font-size: 11.5px; color: #94A3B8; font-style: italic;">Omitted</span>`}
                            </td>
                            <td>
                                ${it.what_happened ? `<div style="font-size: 12px; color: #CBD5E1; margin-bottom: 4px;"><strong style="color: #94A3B8;">Happened:</strong> ${escapeHtml(it.what_happened)}</div>` : ''}
                                ${it.corrective_action ? `<div style="font-size: 11.5px; color: #34D399;"><strong>Fix:</strong> ${escapeHtml(it.corrective_action)}</div>` : ''}
                            </td>
                            <td style="text-align: right;">
                                <div style="display: flex; flex-direction: column; gap: 4px; align-items: flex-end;">
                                    ${isScheduled 
                                        ? `<span class="cnm-autopsy-badge" style="background: rgba(16,185,129,0.15); color: #34D399; border: 1px solid rgba(16,185,129,0.3);">✓ In Planner</span>`
                                        : `<button type="button" class="cnm-autopsy-btn-secondary cnm-btn-schedule-task" data-entry-uid="${safeEntryUid}" style="padding: 4px 8px; font-size: 11px;">⚡ Plan Task</button>`}

                                    ${isReviewQueue
                                        ? `<span class="cnm-autopsy-badge" style="background: rgba(214,175,54,0.15); color: #FDE047; border: 1px solid rgba(214,175,54,0.3);">🔁 In Review</span>`
                                        : `<button type="button" class="cnm-autopsy-btn-secondary cnm-btn-add-review" data-entry-uid="${safeEntryUid}" style="padding: 4px 8px; font-size: 11px;">🔁 Review Queue</button>`}

                                    <div style="display: flex; gap: 4px; margin-top: 2px;">
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-log-followup" data-entry-uid="${safeEntryUid}" style="padding: 3px 6px; font-size: 10px;">🎯 Follow-Up</button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-edit-entry" data-entry-uid="${safeEntryUid}" style="padding: 3px 6px; font-size: 10px;">✏️</button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-delete-entry" data-entry-uid="${safeEntryUid}" style="padding: 3px 6px; font-size: 10px; color: #F87171;">🗑️</button>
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
                        <td colspan="6" style="text-align: center; padding: 24px 14px; color: #64748B;">
                            No follow-up practice sessions logged yet. Click "Follow-Up" on any reviewed mistake to record follow-up practice.
                        </td>
                    </tr>`;
                } else {
                    folBody.innerHTML = currentFollowups.map(fl => {
                        const pct = (fl.questions_attempted > 0) ? Math.round((fl.questions_correct / fl.questions_attempted) * 100) : 0;
                        return `
                        <tr>
                            <td>${escapeHtml(fl.practice_date)}</td>
                            <td><strong style="color: #FFFFFF;">${escapeHtml(fl.topic)}</strong></td>
                            <td>
                                <span class="cnm-autopsy-badge" style="background: rgba(59,130,246,0.15); color: #60A5FA; border: 1px solid rgba(59,130,246,0.3);">
                                    ${fl.is_repeat_of_original ? 'Re-solved Original' : 'New Fresh Practice'}
                                </span>
                            </td>
                            <td>${escapeHtml(fl.questions_correct)} / ${escapeHtml(fl.questions_attempted)} Qs</td>
                            <td><strong style="color: #34D399;">${pct}%</strong></td>
                            <td style="color: #CBD5E1; font-size: 11.5px;">${escapeHtml(fl.notes || '')}</td>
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
