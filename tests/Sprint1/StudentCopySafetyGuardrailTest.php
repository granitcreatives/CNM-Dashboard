<?php
declare(strict_types=1);

/**
 * StudentCopySafetyGuardrailTest.php
 *
 * Standalone Automated Regression & Anti-Guilt Copy Safety Test Suite
 * Validates Waves 1, 2, 3 & 4 (Phases A & B) of the Active Recovery & Psychological Safety System.
 *
 * Checks:
 * 1. Zero banned demoralizing student-facing strings across all student templates:
 *    - "Streak broken"
 *    - "You failed"
 *    - "Poor performance"
 *    - "Disappointing score"
 *    - "Behind schedule"
 * 2. Mandatory presence of all Wave 1 & Wave 2 active recovery & psychological safety anchors:
 *    - #cnmFreshSlateBanner
 *    - #cnmRevBatchCapToggle
 *    - #cnmLessonFinishBar
 *    - #cnmPeeStarterChips
 *    - #cnmAutopsyQuickTriageCard
 *    - #cnmRankSnapshotSprint3Btn
 *    - #cnmWeeklyReviewStarterChips
 *    - #cnmReassessWarmupCard
 *    - #cnmDrillDecompressionCard
 *    - #cnmRiseDecompressionCard
 *    - #cnmContractStarterChips
 * 3. Subsystem-specific micro-entry & recovery checks for Phase A.
 * 4. Phase B (Waves 3 & 4) Anchors & Subsystem Integrations:
 *    - Micro-rewards engine (assets/js/cnm-micro-rewards.js)
 *    - Closed-Loop Momentum Relays (#cnmReconnectMomentumRelay, #cnmRiseAutopsyRelay)
 *    - Calibrated Exam-Pace Adrenaline & Skip-Rule Cues (#cnmRiseSkipRuleCue, #cnmPracticePacePacer, #cnmDrillPaceBar)
 *    - Live Impact Previews (#cnmRankImpactCounter, #cnmPlannerBalanceStrip, #cnmReviewProofsStrip)
 *    - Post-Calm Academic Bridges (#cnmResetReturnTodayBtn, #cnmPaletteBreatheToToday)
 *    - Weekly Review Nudge (#cnmWeeklyReviewNudgePill)
 *    - Focus Lock-In Banner (#cnmFocusLockInBanner)
 */

$rootDir = dirname(__DIR__, 2);
$pluginTemplatesDir = $rootDir . '/app/public/wp-content/plugins/cnm-dashboard/templates';
$pluginAssetsDir = $rootDir . '/app/public/wp-content/plugins/cnm-dashboard/assets';

$passed = 0;
$failed = 0;

function assertGuardrail(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "=== CNM Student Copy Safety & Anti-Guilt Guardrail Test Suite ===\n\n";

// 1. Locate student-facing templates
$templates = [
    'overview.php'                    => ['dashboard/overview.php', 'overview.php'],
    'catalogue.php'                   => ['courses/catalogue.php', 'reconnect/catalogue.php', 'catalogue.php'],
    'lesson-player.php'               => ['courses/lesson-player.php', 'lesson-player.php'],
    'reinforce/home.php'              => ['reinforce/home.php'],
    'reinforce/drills.php'            => ['reinforce/drills.php'],
    'reinforce/reassessments.php'     => ['reinforce/reassessments.php'],
    'refocus/home.php'                => ['dashboard/refocus/weekly-review-page.php', 'refocus/home.php'],
    'refocus/mock-autopsy-page.php'   => ['dashboard/refocus/mock-autopsy-page.php', 'refocus/mock-autopsy-page.php'],
    'refocus/rank-snapshot-page.php'  => ['dashboard/refocus/rank-snapshot-page.php', 'refocus/rank-snapshot-page.php'],
    'refocus/daily-missions-page.php' => ['dashboard/refocus/daily-missions-page.php', 'refocus/daily-missions-page.php'],
    'refocus/weekly-planner-page.php' => ['dashboard/refocus/weekly-planner-page.php', 'refocus/weekly-planner-page.php'],
    'refocus/weekly-review-page.php'  => ['dashboard/refocus/weekly-review-page.php', 'refocus/weekly-review-page.php'],
    'refocus/focus-blocks-page.php'   => ['dashboard/refocus/focus-blocks-page.php', 'refocus/focus-blocks-page.php'],
    'rewire/workspace.php'            => ['rewire/workspace.php'],
    'rewire/logs.php'                 => ['rewire/logs.php'],
    'rewire/contracts.php'            => ['rewire/contracts.php'],
    'rewire/reset.php'                => ['rewire/reset.php'],
    'rise/home.php'                   => ['rise/home.php'],
    'rise/results.php'                => ['rise/results.php'],
    'rise/cockpit.php'                => ['rise/cockpit.php'],
    'rise/autopsy.php'                => ['rise/autopsy.php'],
    'courses/doubts.php'              => ['courses/doubts.php'],
    'reinforce/doubts.php'            => ['reinforce/doubts.php'],
    'components/command-palette.php'  => ['components/command-palette.php'],
];

$loadedTemplates = [];
foreach ($templates as $key => $possiblePaths) {
    $foundPath = null;
    foreach ($possiblePaths as $p) {
        $full = $pluginTemplatesDir . '/' . $p;
        if (file_exists($full)) {
            $foundPath = $full;
            break;
        }
    }
    if ($foundPath !== null) {
        $loadedTemplates[$key] = file_get_contents($foundPath);
        assertGuardrail(true, "Template loaded: {$key} (" . basename($foundPath) . ")");
    } else {
        assertGuardrail(false, "Template not found: {$key}");
    }
}

// overview.php is modularized into dashboard/partials/overview-*.php (S13): scan the whole bundle.
if (isset($loadedTemplates['overview.php'])) {
    foreach ((array) glob($pluginTemplatesDir . '/dashboard/partials/overview-*.php') as $ovPartial) {
        $loadedTemplates['overview.php'] .= "\n" . file_get_contents($ovPartial);
    }
}

echo "\n--- Section 1: Demoralizing Copy Scan ---\n";
$bannedStrings = [
    'Streak broken',
    'You failed',
    'Poor performance',
    'Disappointing score',
    'Behind schedule',
    'Logical Why',
    'Emotional Why',
    'A clear next step',
    'Support & Doubts',
];

foreach ($bannedStrings as $banned) {
    $violations = [];
    foreach ($loadedTemplates as $key => $content) {
        if (stripos($content, $banned) !== false) {
            $violations[] = $key;
        }
    }
    assertGuardrail(
        empty($violations),
        "Banned phrase \"{$banned}\" must not appear in any student template" . (!empty($violations) ? " (FOUND in: " . implode(', ', $violations) . ")" : "")
    );
}

echo "\n--- Section 2: Wave 1 & Wave 2 Safety Anchors Scan ---\n";
$requiredAnchors = [
    '#cnmFreshSlateBanner'          => 'cnmFreshSlateBanner',
    '#cnmRevBatchCapToggle'         => 'cnmRevBatchCapToggle',
    '#cnmLessonFinishBar'           => 'cnmLessonFinishBar',
    '#cnmPeeStarterChips'           => 'cnmPeeStarterChips',
    '#cnmAutopsyQuickTriageCard'    => 'cnmAutopsyQuickTriageCard',
    '#cnmRankSnapshotSprint3Btn'    => 'cnmRankSnapshotSprint3Btn',
    '#cnmWeeklyReviewStarterChips'  => 'cnmWeeklyReviewStarterChips',
    '#cnmReassessWarmupCard'        => 'cnmReassessWarmupCard',
    '#cnmDrillDecompressionCard'    => 'cnmDrillDecompressionCard',
    '#cnmRiseDecompressionCard'     => 'cnmRiseDecompressionCard',
    '#cnmContractStarterChips'      => 'cnmContractStarterChips',
];

foreach ($requiredAnchors as $anchorId => $anchorPattern) {
    $foundIn = [];
    foreach ($loadedTemplates as $key => $content) {
        if (strpos($content, $anchorPattern) !== false) {
            $foundIn[] = $key;
        }
    }
    assertGuardrail(
        !empty($foundIn),
        "Safety Anchor {$anchorId} must exist in codebase (found in: " . implode(', ', $foundIn) . ")"
    );
}

echo "\n--- Section 3: Subsystem-Specific Micro-Entry & Recovery Checks ---\n";

// REINFORCE Reassessments: Warm-up redemption card + Batch cap
if (isset($loadedTemplates['reinforce/reassessments.php'])) {
    $reassess = $loadedTemplates['reinforce/reassessments.php'];
    assertGuardrail(strpos($reassess, 'cnmBtnReassessWarmup') !== false, "Reassessments: #cnmBtnReassessWarmup 1-click CTA present");
    assertGuardrail(strpos($reassess, 'cnmReassessBatchCapToggle') !== false, "Reassessments: #cnmReassessBatchCapToggle present");
    assertGuardrail(strpos($reassess, 'ready to retry') !== false, "Reassessments: Calm 'ready to retry' status copy present");
}

// RECONNECT Doubts: Conceptual Doubt Modal & Creation CTA
if (isset($loadedTemplates['courses/doubts.php'])) {
    $courseDoubts = $loadedTemplates['courses/doubts.php'];
    assertGuardrail(strpos($courseDoubts, 'cnmBtnOpenConceptDoubt') !== false, "RECONNECT Doubts: #cnmBtnOpenConceptDoubt present");
    assertGuardrail(strpos($courseDoubts, 'cnmConceptDoubtModal') !== false, "RECONNECT Doubts: #cnmConceptDoubtModal present");
    assertGuardrail(strpos($courseDoubts, 'Concept Doubts') !== false || strpos($courseDoubts, 'Conceptual Doubts') !== false, "RECONNECT Doubts: Concept doubts title copy present");
}

// REINFORCE Doubts: Execution Doubt Modal & Creation CTA
if (isset($loadedTemplates['reinforce/doubts.php'])) {
    $rfDoubts = $loadedTemplates['reinforce/doubts.php'];
    assertGuardrail(strpos($rfDoubts, 'cnmBtnOpenExecutionDoubt') !== false, "REINFORCE Doubts: #cnmBtnOpenExecutionDoubt present");
    assertGuardrail(strpos($rfDoubts, 'cnmExecutionDoubtModal') !== false, "REINFORCE Doubts: #cnmExecutionDoubtModal present");
    assertGuardrail(strpos($rfDoubts, 'Execution Doubts') !== false, "REINFORCE Doubts: Execution title copy present");
}

// REINFORCE Drills: Low-Score Decompression
if (isset($loadedTemplates['reinforce/drills.php'])) {
    $drills = $loadedTemplates['reinforce/drills.php'];
    assertGuardrail(strpos($drills, 'cnmDrillDecompressionCard') !== false, "Drills: #cnmDrillDecompressionCard present");
    assertGuardrail(strpos($drills, 'cnmBtnDrillReviewOne') !== false, "Drills: #cnmBtnDrillReviewOne CTA present");
    assertGuardrail(strpos($drills, 'cnmBtnDrillReset') !== false, "Drills: #cnmBtnDrillReset link to /dashboard/rewire/reset present");
    assertGuardrail(strpos($drills, 'Recoverable Marks') !== false, "Drills: Recoverable Marks reframing present");
}

// RISE Results: Low-Score Decompression
if (isset($loadedTemplates['rise/results.php'])) {
    $rise = $loadedTemplates['rise/results.php'];
    assertGuardrail(strpos($rise, 'cnmRiseDecompressionCard') !== false, "RISE Results: #cnmRiseDecompressionCard present");
    assertGuardrail(strpos($rise, 'cnmBtnRiseAutopsyStep') !== false, "RISE Results: #cnmBtnRiseAutopsyStep CTA present");
    assertGuardrail(strpos($rise, 'cnmBtnRiseResetStep') !== false, "RISE Results: #cnmBtnRiseResetStep CTA present");
    assertGuardrail(strpos($rise, 'diagnostic maps, never final verdicts') !== false, "RISE Results: Effort-first growth reframe present");
}

// REWIRE Contracts: 1-Tap Starter Chips
if (isset($loadedTemplates['rewire/contracts.php'])) {
    $contracts = $loadedTemplates['rewire/contracts.php'];
    assertGuardrail(strpos($contracts, 'cnmContractStarterChips') !== false, "REWIRE Contracts: #cnmContractStarterChips in Circle of Control present");
    assertGuardrail(strpos($contracts, 'cnmContractStarterChipsBugs') !== false, "REWIRE Contracts: #cnmContractStarterChipsBugs in Study Bugs present");
    assertGuardrail(strpos($contracts, 'Phone notifications breaking my Physics focus') !== false, "REWIRE Contracts: Physics distraction chip present");
    assertGuardrail(strpos($contracts, 'Comparing my mock score with classmates') !== false, "REWIRE Contracts: Social comparison chip present");
    assertGuardrail(strpos($contracts, 'Postponing tough numericals until night') !== false, "REWIRE Contracts: Numerical procrastination chip present");
}

echo "\n--- Section 4: Phase B (Waves 3 & 4) Anchors & Subsystem Integrations ---\n";

// 4.1 Micro-rewards toast engine
$microRewardsPath = $pluginAssetsDir . '/js/cnm-micro-rewards.js';
if (file_exists($microRewardsPath)) {
    assertGuardrail(true, "Assets: cnm-micro-rewards.js exists");
    $mrContent = (string) file_get_contents($microRewardsPath);
    assertGuardrail(strpos($mrContent, 'cnmCelebrateWin') !== false, "Micro-Rewards: window.cnmCelebrateWin API exported");
    assertGuardrail(strpos($mrContent, 'cnm-micro-reward-toast') !== false, "Micro-Rewards: DOM toast container defined");
    assertGuardrail(strpos($mrContent, 'aria-live') !== false, "Micro-Rewards: Accessible polite aria-live announcement configured");
    assertGuardrail(strpos($mrContent, 'emerald') !== false, "Micro-Rewards: Emerald mastery tone palette defined");
} else {
    assertGuardrail(false, "Assets: cnm-micro-rewards.js not found at {$microRewardsPath}");
}

// 4.2 Phase B Anchors Scan
$requiredPhaseBAnchors = [
    '#cnmWeeklyReviewNudgePill'    => 'cnmWeeklyReviewNudgePill',
    '#cnmReconnectMomentumRelay'   => 'cnmReconnectMomentumRelay',
    '#cnmPracticePacePacer'        => 'cnmPracticePacePacer',
    '#cnmRankImpactCounter'        => 'cnmRankImpactCounter',
    '#cnmPlannerBalanceStrip'      => 'cnmPlannerBalanceStrip',
    '#cnmReviewProofsStrip'        => 'cnmReviewProofsStrip',
    '#cnmFocusLockInBanner'        => 'cnmFocusLockInBanner',
    '#cnmRiseAutopsyRelay'         => 'cnmRiseAutopsyRelay',
    '#cnmRiseSkipRuleCue'          => 'cnmRiseSkipRuleCue',
    '#cnmDrillPaceBar'             => 'cnmDrillPaceBar',
    '#cnmResetReturnTodayBtn'      => 'cnmResetReturnTodayBtn',
    '#cnmPaletteBreatheToToday'    => 'cnmPaletteBreatheToToday',
];

foreach ($requiredPhaseBAnchors as $anchorId => $anchorPattern) {
    $foundIn = [];
    foreach ($loadedTemplates as $key => $content) {
        if (strpos($content, $anchorPattern) !== false) {
            $foundIn[] = $key;
        }
    }
    assertGuardrail(
        !empty($foundIn),
        "Phase B Anchor {$anchorId} must exist in codebase (found in: " . implode(', ', $foundIn) . ")"
    );
}

// 4.3 RISE Results: Momentum Relay & Autopsy Bridge
if (isset($loadedTemplates['rise/results.php'])) {
    $rise = $loadedTemplates['rise/results.php'];
    assertGuardrail(strpos($rise, 'cnmRiseAutopsyRelay') !== false, "RISE Results: #cnmRiseAutopsyRelay momentum relay present");
    assertGuardrail(strpos($rise, 'cnmBtnRiseAutopsyRelay') !== false, "RISE Results: #cnmBtnRiseAutopsyRelay button present");
    assertGuardrail(strpos($rise, 'cnmCelebrateWin') !== false, "RISE Results: window.cnmCelebrateWin celebration wired");
}

// 4.4 RISE Cockpit: Calibrated Exam Skip-Rule Cue
if (isset($loadedTemplates['rise/cockpit.php'])) {
    $cockpit = $loadedTemplates['rise/cockpit.php'];
    assertGuardrail(strpos($cockpit, 'cnmRiseSkipRuleCue') !== false, "RISE Cockpit: #cnmRiseSkipRuleCue present");
    assertGuardrail(strpos($cockpit, 'cnmSkipRuleMarkNextBtn') !== false, "RISE Cockpit: #cnmSkipRuleMarkNextBtn present");
    assertGuardrail(strpos($cockpit, 'cnmSkipRuleDismissBtn') !== false, "RISE Cockpit: #cnmSkipRuleDismissBtn present");
    assertGuardrail(strpos($cockpit, 'Skip Rule') !== false, "RISE Cockpit: Skip Rule adrenaline guidance present");
}

// 4.5 REINFORCE Drills: Calibrated Target Pace & Calm Mode
if (isset($loadedTemplates['reinforce/drills.php'])) {
    $drills = $loadedTemplates['reinforce/drills.php'];
    assertGuardrail(strpos($drills, 'cnmDrillPaceBar') !== false, "REINFORCE Drills: #cnmDrillPaceBar present");
    assertGuardrail(strpos($drills, 'cnmDrillCalmToggle') !== false, "REINFORCE Drills: #cnmDrillCalmToggle present");
}

// 4.6 REINFORCE Reassessments: Celebration Engine
if (isset($loadedTemplates['reinforce/reassessments.php'])) {
    $reassess = $loadedTemplates['reinforce/reassessments.php'];
    assertGuardrail(strpos($reassess, 'cnmCelebrateWin') !== false, "REINFORCE Reassessments: window.cnmCelebrateWin celebration wired");
}

// 4.7 REWIRE Reset: Post-Calm Academic Bridge to Today's #1 Step
if (isset($loadedTemplates['rewire/reset.php'])) {
    $reset = $loadedTemplates['rewire/reset.php'];
    assertGuardrail(strpos($reset, 'cnmResetReturnTodayBtn') !== false, "REWIRE Reset: #cnmResetReturnTodayBtn return bridge present");
    assertGuardrail(strpos($reset, 'cnmCelebrateWin') !== false, "REWIRE Reset: window.cnmCelebrateWin celebration wired");
    assertGuardrail(strpos($reset, 'cnm-rw-bridge-link') === false, "REWIRE Reset: ZERO banned .cnm-rw-bridge-link present");
    assertGuardrail(strpos($reset, 'cnm-rw-studio-nav') === false, "REWIRE Reset: ZERO banned .cnm-rw-studio-nav present");
    assertGuardrail(strpos($reset, 'btn-promote-to-circle') === false, "REWIRE Reset: ZERO banned #btn-promote-to-circle present");
}

// 4.8 Command Palette: Post-Calm Return Bridge to Today
if (isset($loadedTemplates['components/command-palette.php'])) {
    $palette = $loadedTemplates['components/command-palette.php'];
    assertGuardrail(strpos($palette, 'cnmPaletteBreatheToToday') !== false, "Command Palette: #cnmPaletteBreatheToToday return bridge present");
    assertGuardrail(strpos($palette, '/dashboard#today') !== false, "Command Palette: /dashboard#today link target configured");
}

echo "\n=======================================================\n";
echo "SUMMARY: Passed={$passed}, Failed={$failed}\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
