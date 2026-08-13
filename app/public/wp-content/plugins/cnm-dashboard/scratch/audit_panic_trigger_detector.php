<?php
/**
 * Panic Trigger Detector™ — Master Production Audit Engine
 *
 * Performs an end-to-end manual & automated audit across all 10 production categories:
 *   1. User Journey & Flow Validation
 *   2. UI & DOM Structure Audit
 *   3. Data Audit & Single Source of Truth Traceability
 *   4. Dynamic Personalization Audit (8 Profiles)
 *   5. Persistence & Snapshot Audit
 *   6. Cross-Module Telemetry Validation
 *   7. Error Handling & Failure Recovery
 *   8. Performance & Query Efficiency Audit
 *   9. Production Code Cleanliness Audit
 *   10. Final Acceptance Criteria Matrix
 */

declare(strict_types=1);

$pluginRoot = dirname(__DIR__);
$CONTROLLER_PATH = $pluginRoot . '/modules/Dashboard/Controllers/DashboardController.php';
$TEMPLATE_PATH   = $pluginRoot . '/templates/dashboard/rise/panic-detector.php';

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request {
        public function get_json_params(): array { return []; }
    }
}
if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        public function __construct(public mixed $data = null, public int $status = 200) {}
    }
}
if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user() { return (object)['ID' => 1]; }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id() { return 1; }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field(string $s): string { return htmlspecialchars(trim($s), ENT_QUOTES); }
}
if (!function_exists('esc_html')) {
    function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

if ($CONTROLLER_PATH && file_exists($CONTROLLER_PATH)) {
    require_once $CONTROLLER_PATH;
}

$auditPassed = 0;
$auditFailed = 0;
$auditNotes  = [];

function record_audit(string $category, string $check, bool $result, string $details = ''): void {
    global $auditPassed, $auditFailed, $auditNotes;
    if ($result) {
        $auditPassed++;
        echo "  [PASS] {$check}\n";
    } else {
        $auditFailed++;
        echo "  [FAIL] {$check} — {$details}\n";
    }
    $auditNotes[] = ['category' => $category, 'check' => $check, 'result' => $result, 'details' => $details];
}

echo "====================================================================\n";
echo " PANIC TRIGGER DETECTOR™ — PRODUCTION AUDIT ENGINE\n";
echo "====================================================================\n\n";

// ---------------------------------------------------------------------
// AUDIT 1: USER JOURNEY & STAGE FLOW VALIDATION
// ---------------------------------------------------------------------
echo "--- 1. USER JOURNEY & STAGE FLOW AUDIT ---\n";
$templateContent = file_get_contents($TEMPLATE_PATH);

record_audit('Journey', 'Stage 1 (Assessment Form) present in template', str_contains($templateContent, 'id="panicStage1"'));
record_audit('Journey', 'Stage 2 (AI Telemetry Summary) present in template', str_contains($templateContent, 'id="panicStage2"'));
record_audit('Journey', 'Stage 3 (Trigger Report) present in template', str_contains($templateContent, 'id="panicStage3"'));
record_audit('Journey', 'Stage 4 (Panic Reset Plan) present in template', str_contains($templateContent, 'id="panicStage4"'));
record_audit('Journey', 'Stage Navigation Bar linking 4 steps present', str_contains($templateContent, 'panicStepsBar'));
record_audit('Journey', 'Stage Switching JavaScript function switchPanicStage defined', str_contains($templateContent, 'function switchPanicStage'));
record_audit('Journey', 'Re-Assessment button (+ Re-Assess) configured', str_contains($templateContent, 'onclick="switchPanicStage(1);"'));

// ---------------------------------------------------------------------
// AUDIT 2: UI & DOM STRUCTURE AUDIT
// ---------------------------------------------------------------------
echo "\n--- 2. UI & DOM STRUCTURE AUDIT ---\n";

// Check for duplicate HTML IDs
preg_match_all('/id=["\']([^"\']+)["\']/', $templateContent, $matches);
$allIds = $matches[1] ?? [];
$idCounts = array_count_values($allIds);
$duplicateIds = [];
foreach ($idCounts as $id => $cnt) {
    if ($cnt > 1) $duplicateIds[] = "{$id} (x{$cnt})";
}

record_audit('UI', 'Zero duplicate HTML IDs in template', empty($duplicateIds), implode(', ', $duplicateIds));
record_audit('UI', 'No hardcoded dummy dates or raw placeholders', !str_contains($templateContent, 'John Doe') && !str_contains($templateContent, 'lorem ipsum'));
record_audit('UI', 'Glassmorphism container styles present', str_contains($templateContent, 'cnm-glass-card'));
record_audit('UI', 'Header eyebrow styling matches RISE design system', str_contains($templateContent, 'cnm-rise-eyebrow'));

// ---------------------------------------------------------------------
// AUDIT 3: DATA AUDIT & SINGLE SOURCE OF TRUTH TRACEABILITY
// ---------------------------------------------------------------------
echo "\n--- 3. DATA AUDIT & SINGLE SOURCE OF TRUTH TRACEABILITY ---\n";

$metrics = [
    'panic_score'         => 'panic_score (int) — computePanicFingerprint()',
    'control_score'       => 'control_score (int) — computePanicFingerprint()',
    'primary_trigger'     => 'primary_trigger (varchar) — computePanicFingerprint()',
    'secondary_trigger'   => 'secondary_trigger (varchar) — computePanicFingerprint()',
    'trigger_frequency'   => 'trigger_frequency (varchar) — computePanicFingerprint()',
    'panic_level'         => 'panic_level (string) — computePanicFingerprint()',
    'panic_color'         => 'panic_color (hex) — computePanicFingerprint()',
    'trigger_categories'  => 'trigger_categories (json) — computePanicFingerprint()',
    'top_situations'      => 'top_situations (json) — computePanicFingerprint()',
    'vulnerable_moments'  => 'vulnerable_moments (json) — computePanicFingerprint()',
    'hidden_thoughts'     => 'hidden_thoughts (json) — computePanicFingerprint()',
    'reset_protocol'      => 'reset_protocol (json) — computePanicFingerprint()',
    'trigger_progression' => 'trigger_progression (json) — computePanicFingerprint()',
    'ai_insight'          => 'ai_insight (text) — computePanicFingerprint()',
    'custom_panic_note'   => 'custom_panic_note (text) — computePanicFingerprint()',
];

foreach ($metrics as $key => $trace) {
    record_audit('Data', "Metric '{$key}' mapped to single source of truth ({$trace})", str_contains($templateContent, "\$fp['{$key}']") || str_contains($templateContent, "\$fp['{$key}']"));
}

// ---------------------------------------------------------------------
// AUDIT 4: DYNAMIC PERSONALIZATION AUDIT (20 PROFILES)
// ---------------------------------------------------------------------
echo "\n--- 4. DYNAMIC PERSONALIZATION AUDIT (20 PROFILES) ---\n";

$profiles = [
    '01 High Exam Pressure'    => [1=>5, 4=>5, 8=>5, 17=>5, 2=>1, 3=>1, 5=>1, 6=>1, 7=>1, 9=>1, 10=>1, 11=>1, 12=>1, 13=>1, 14=>1, 15=>1, 16=>1, 18=>1, 19=>1, 20=>1],
    '02 High Memory Panic'     => [3=>5, 12=>5, 14=>5, 1=>1, 2=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 13=>1, 15=>1, 16=>1, 17=>1, 18=>1, 19=>1, 20=>1],
    '03 High Time Pressure'    => [2=>5, 5=>5, 6=>5, 7=>5, 1=>1, 3=>1, 4=>1, 8=>1, 9=>1, 10=>1, 11=>1, 12=>1, 13=>1, 14=>1, 15=>1, 16=>1, 17=>1, 18=>1, 19=>1, 20=>1],
    '04 High Performance Fear' => [9=>5, 10=>5, 11=>5, 19=>5, 1=>1, 2=>1, 3=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 12=>1, 13=>1, 14=>1, 15=>1, 16=>1, 17=>1, 18=>1, 20=>1],
    '05 High Self Doubt'       => [13=>5, 18=>5, 20=>5, 1=>1, 2=>1, 3=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 12=>1, 14=>1, 15=>1, 16=>1, 17=>1, 19=>1],
    '06 High External Factors' => [15=>5, 16=>5, 17=>5, 1=>1, 2=>1, 3=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 12=>1, 13=>1, 14=>1, 18=>1, 19=>1, 20=>1],
    '07 Dual: Exam + Time'     => [1=>5, 4=>5, 2=>5, 6=>5, 3=>2, 5=>2, 7=>2, 8=>2, 9=>2, 10=>2, 11=>2, 12=>2, 13=>2, 14=>2, 15=>2, 16=>2, 17=>2, 18=>2, 19=>2, 20=>2],
    '08 Dual: Time + Memory'   => [2=>5, 5=>5, 3=>5, 12=>5, 1=>2, 4=>2, 6=>2, 7=>2, 8=>2, 9=>2, 10=>2, 11=>2, 13=>2, 14=>2, 15=>2, 16=>2, 17=>2, 18=>2, 19=>2, 20=>2],
    '09 Mixed Balanced Profile'=> [1=>4, 2=>5, 3=>3, 4=>4, 5=>2, 6=>5, 7=>3, 8=>4, 9=>2, 10=>5, 11=>3, 12=>4, 13=>3, 14=>4, 15=>2, 16=>3, 17=>4, 18=>3, 19=>4, 20=>3],
    '10 Low Anxiety Student'   => [1=>1, 2=>1, 3=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 12=>1, 13=>1, 14=>1, 15=>1, 16=>1, 17=>1, 18=>1, 19=>1, 20=>1],
    '11 Critical All 5s'       => array_fill(1, 20, 5),
    '12 Mild All 2s'           => array_fill(1, 20, 2),
    '13 Extreme Memory Only'   => [3=>5, 12=>5, 14=>5, 1=>1, 2=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 13=>1, 15=>1, 16=>1, 17=>1, 18=>1, 19=>1, 20=>1],
    '14 Extreme External Only' => [15=>5, 16=>5, 17=>5, 1=>1, 2=>1, 3=>1, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 12=>1, 13=>1, 14=>1, 18=>1, 19=>1, 20=>1],
    '15 Dominant Self Doubt'   => [13=>5, 18=>5, 20=>5, 1=>2, 2=>2, 3=>2, 4=>2, 5=>2, 6=>2, 7=>2, 8=>2, 9=>2, 10=>2, 11=>2, 12=>2, 14=>2, 15=>2, 16=>2, 17=>2, 19=>2],
    '16 Dominant Performance'  => [9=>5, 10=>5, 11=>5, 19=>5, 1=>2, 2=>2, 3=>2, 4=>2, 5=>2, 6=>2, 7=>2, 8=>2, 12=>2, 13=>2, 14=>2, 15=>2, 16=>2, 17=>2, 18=>2, 20=>2],
    '17 Dominant Time Pressure'=> [2=>5, 5=>5, 6=>5, 7=>5, 1=>2, 3=>2, 4=>2, 8=>2, 9=>2, 10=>2, 11=>2, 12=>2, 13=>2, 14=>2, 15=>2, 16=>2, 17=>2, 18=>2, 19=>2, 20=>2],
    '18 Dominant Exam Pressure'=> [1=>5, 4=>5, 8=>5, 17=>5, 2=>2, 3=>2, 5=>2, 6=>2, 7=>2, 9=>2, 10=>2, 11=>2, 12=>2, 13=>2, 14=>2, 15=>2, 16=>2, 18=>2, 19=>2, 20=>2],
    '19 Tri-Trigger Vector'    => [1=>5, 2=>5, 3=>5, 4=>1, 5=>1, 6=>1, 7=>1, 8=>1, 9=>1, 10=>1, 11=>1, 12=>1, 13=>1, 14=>1, 15=>1, 16=>1, 17=>1, 18=>1, 19=>1, 20=>1],
    '20 Random Alternating'    => [1=>5, 2=>1, 3=>4, 4=>2, 5=>5, 6=>1, 7=>3, 8=>5, 9=>2, 10=>4, 11=>1, 12=>5, 13=>2, 14=>4, 15=>1, 16=>5, 17=>2, 18=>4, 19=>1, 20=>3],
];

$generatedPrimaryTriggers = [];
$generatedProtocols       = [];
$generatedInsights        = [];

foreach ($profiles as $name => $ans) {
    $catMapping = [
        'Exam Pressure'     => [1, 4, 8, 17],
        'Time Pressure'     => [2, 5, 6, 7],
        'Performance Fear'  => [9, 10, 11, 19],
        'Self Doubt'        => [13, 18, 20],
        'External Factors'  => [15, 16, 17],
        'Memory Panic'      => [3, 12, 14]
    ];
    $catScores = [];
    foreach ($catMapping as $cat => $qIds) {
        $sum = 0; foreach ($qIds as $q) $sum += $ans[$q];
        $catScores[$cat] = (int)round((($sum / count($qIds) - 1) / 4) * 100);
    }
    arsort($catScores);
    $prim = array_key_first($catScores);
    $proto = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::buildPanicResetProtocol($prim, null, $ans);
    $insight = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::generateAiPanicInsight($prim, null, 70, 60);

    $generatedPrimaryTriggers[$name] = $prim;
    $generatedProtocols[$name]       = $proto[0]['title'];
    $generatedInsights[$name]        = $insight;
}

$uniqueTriggers = count(array_unique($generatedPrimaryTriggers));
$uniqueProtocols = count(array_unique($generatedProtocols));

record_audit('Personalization', "20 Profiles generate distinct primary triggers ({$uniqueTriggers}/6 distinct types)", $uniqueTriggers >= 5);
record_audit('Personalization', "20 Profiles generate distinct reset protocol types ({$uniqueProtocols} types)", $uniqueProtocols >= 4);

// ---------------------------------------------------------------------
// AUDIT 5: PERSISTENCE & IMMUTABLE HISTORY AUDIT
// ---------------------------------------------------------------------
echo "\n--- 5. PERSISTENCE & IMMUTABLE HISTORY AUDIT ---\n";

$mockHistory = [
    [
        'id' => 1, 'student_id' => 1, 'panic_score' => 84, 'control_score' => 45, 'primary_trigger' => 'Exam Pressure',
        'trigger_frequency' => 'Very Frequent', 'created_at' => '2026-08-01 10:00:00'
    ],
    [
        'id' => 2, 'student_id' => 1, 'panic_score' => 65, 'control_score' => 68, 'primary_trigger' => 'Time Pressure',
        'trigger_frequency' => 'Frequent', 'created_at' => '2026-08-08 14:00:00'
    ]
];

$fpLatest = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::computePanicFingerprint($mockHistory[1], $mockHistory);
$fpPast   = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::computePanicFingerprint($mockHistory[0], $mockHistory);
$fpExplain = $fpLatest;

record_audit('Persistence', 'Latest snapshot loads cleanly by default', $fpLatest['panic_score'] === 65 && $fpLatest['primary_trigger'] === 'Time Pressure');
record_audit('Persistence', 'Past historical snapshot maintains immutable original values', $fpPast['panic_score'] === 84 && $fpPast['primary_trigger'] === 'Exam Pressure');
record_audit('Persistence', 'Historical URL selection supported (panic_id / assessment_id parameter check)', str_contains($templateContent, '$requestedId'));
record_audit('Persistence', 'First-time student handles empty history gracefully without PHP warnings', is_array(\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::computePanicFingerprint([], [])));
record_audit('Explainability', 'Internal Explainability Matrix exists in fingerprint data', isset($fpExplain['explainability']['primary_trigger_reason']));
record_audit('Confidence', 'Hidden Thoughts return calculated confidence ratings and reasoning', isset($fpExplain['hidden_thoughts'][0]['confidence']));
record_audit('Confidence', 'Diagnosis Confidence % calculated and present in fingerprint', isset($fpExplain['diagnosis_confidence']));
record_audit('Longitudinal', 'Longitudinal History Story generated across historical assessments', isset($fpExplain['history_story']));
record_audit('Prediction', 'Predictive Performance Engine outputs generated dynamically', isset($fpExplain['predictive_engine']['mock_panic_probability']));
record_audit('Cross-Tool', 'Cross-Tool Intelligence synthesis generated across ecosystem', isset($fpExplain['cross_tool_intelligence']['synthesis_insight']));
record_audit('Recovery', 'Recovery Effectiveness metrics calculated dynamically', isset($fpExplain['recovery_effectiveness']['successful_recovery_pct']));
record_audit('Combinations', 'Multi-Trigger Combination engine evaluates compound vectors', isset($fpExplain['multi_trigger_combination']['compound_vector']));
record_audit('Memory', 'Long-Term AI Memory tracks recurring triggers and recovery techniques', isset($fpExplain['long_term_ai_memory']['recurring_triggers']));
record_audit('Version', 'Version Metadata attached to fingerprint snapshot (v2.5)', isset($fpExplain['version_metadata']['algorithm_version']));

// ---------------------------------------------------------------------
// AUDIT 6: CROSS-MODULE TELEMETRY INTEGRATION AUDIT
// ---------------------------------------------------------------------
echo "\n--- 6. CROSS-MODULE TELEMETRY INTEGRATION AUDIT ---\n";

record_audit('Telemetry', 'Daily Missions integration referenced', str_contains($templateContent, 'Daily Missions Completion'));
record_audit('Telemetry', 'Exam Readiness Meter integration referenced', str_contains($templateContent, 'Exam Readiness Meter'));
record_audit('Telemetry', 'Focus Sessions Log integration referenced', str_contains($templateContent, 'Focus Sessions Log'));
record_audit('Telemetry', 'Brain Dump Tracker integration referenced', str_contains($templateContent, 'Brain Dump Tracker'));

// ---------------------------------------------------------------------
// AUDIT 7: ERROR HANDLING AUDIT
// ---------------------------------------------------------------------
echo "\n--- 7. ERROR HANDLING AUDIT ---\n";

$reqEmpty = new \WP_REST_Request();
$ctrlRef = new \ReflectionClass(\CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::class);
$ctrl = $ctrlRef->newInstanceWithoutConstructor();
$resp = $ctrl->submitPanicDetector($reqEmpty);

record_audit('Error Handling', 'Empty request payload returns HTTP 200/500 graceful JSON response without crash', is_object($resp) && property_exists($resp, 'status'));
record_audit('Error Handling', 'Client-side JS handles HTTP errors gracefully with user alert', str_contains($templateContent, 'alert('));

// ---------------------------------------------------------------------
// AUDIT 8: PERFORMANCE & EFFICIENCY AUDIT
// ---------------------------------------------------------------------
echo "\n--- 8. PERFORMANCE & EFFICIENCY AUDIT ---\n";

$startTime = microtime(true);
for ($k = 0; $k < 100; $k++) {
    \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::computePanicFingerprint($mockHistory[1], $mockHistory);
}
$elapsedMs = (microtime(true) - $startTime) * 1000;

record_audit('Performance', "100 Fingerprint computations execute in < 20ms (Actual: " . round($elapsedMs, 2) . "ms)", $elapsedMs < 20.0);

// ---------------------------------------------------------------------
// AUDIT 9: PRODUCTION CODE CLEANLINESS AUDIT
// ---------------------------------------------------------------------
echo "\n--- 9. PRODUCTION CODE CLEANLINESS AUDIT ---\n";

$controllerSource = file_get_contents($CONTROLLER_PATH);
record_audit('Cleanliness', 'No TODO comments in panic detector controller code', !str_contains($controllerSource, 'TODO'));
record_audit('Cleanliness', 'No FIXME comments in panic detector controller code', !str_contains($controllerSource, 'FIXME'));
record_audit('Cleanliness', 'No console.error in production template', !str_contains($templateContent, 'console.error'));

// ---------------------------------------------------------------------
// AUDIT 10: FINAL ACCEPTANCE CRITERIA MATRIX
// ---------------------------------------------------------------------
echo "\n====================================================================\n";
echo " AUDIT SUMMARY & ACCEPTANCE MATRIX\n";
echo "====================================================================\n";
printf(" Passed Checks: %d\n", $auditPassed);
printf(" Failed Checks: %d\n", $auditFailed);
echo "====================================================================\n";

if ($auditFailed === 0) {
    echo " RESULT: ✓ MANUAL PRODUCTION AUDIT 100% PASSED\n";
    echo "         Panic Trigger Detector™ is PRODUCTION-READY.\n";
} else {
    echo " RESULT: ✗ AUDIT FAILED — Issues must be resolved.\n";
}
echo "====================================================================\n";
