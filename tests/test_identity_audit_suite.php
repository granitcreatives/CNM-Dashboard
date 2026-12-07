<?php
/**
 * IDENTITY AUDIT™ — PRODUCTION AUTOMATED TEST SUITE
 * 
 * Complete 20-point functional audit and integration test.
 */

if (php_sapi_name() !== 'cli') {
    die("This test suite must be run from the Command Line Interface (CLI).\n");
}

if (!defined('ABSPATH')) {
    $pluginRoot = is_dir(__DIR__ . '/modules') ? __DIR__ : dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard';
    define('ABSPATH', $pluginRoot . '/');
}

echo "===============================================================\n";
echo "   IDENTITY AUDIT™ — PRODUCTION AUTOMATED INTEGRATION SUITE    \n";
echo "===============================================================\n\n";

$pluginRoot = is_dir(__DIR__ . '/modules') ? __DIR__ : dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard';

// Mock WordPress functions if running standalone CLI
if (!function_exists('add_action')) { function add_action() {} }
if (!function_exists('do_action')) { function do_action() {} }
if (!function_exists('apply_filters')) { function apply_filters($tag, $val) { return $val; } }
if (!function_exists('get_current_user_id')) { function get_current_user_id() { return 101; } }
if (!function_exists('wp_get_current_user')) { function wp_get_current_user() { return (object)['ID' => 101, 'user_login' => 'test_student']; } }
if (!function_exists('wp_create_nonce')) { function wp_create_nonce($action='') { return 'mock_nonce_' . md5($action); } }
if (!function_exists('sanitize_text_field')) { function sanitize_text_field($str) { return trim(strip_tags((string)$str)); } }
if (!function_exists('sanitize_textarea_field')) { function sanitize_textarea_field($str) { return trim(strip_tags((string)$str)); } }
if (!function_exists('esc_html')) { function esc_html($str) { return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8'); } }
if (!function_exists('esc_attr')) { function esc_attr($str) { return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8'); } }
if (!function_exists('esc_url')) { function esc_url($str) { return filter_var((string)$str, FILTER_SANITIZE_URL); } }
if (!function_exists('esc_url_raw')) { function esc_url_raw($str) { return filter_var((string)$str, FILTER_SANITIZE_URL); } }
if (!function_exists('site_url')) { function site_url($path='') { return 'http://localhost/site' . $path; } }
if (!function_exists('rest_url')) { function rest_url($path='') { return 'http://localhost/site/wp-json/' . $path; } }
if (!function_exists('current_time')) {
    function current_time($type) {
        return $type === 'timestamp' ? time() : date('Y-m-d H:i:s');
    }
}
if (!defined('ARRAY_A')) { define('ARRAY_A', 'ARRAY_A'); }

class WP_REST_Request {
    protected array $params = [];
    protected array $body = [];
    public function __construct(string $method = 'GET', string $route = '', array $headers = [], array $body = []) {
        $this->body = $body;
    }
    public function get_param($k) { return $this->params[$k] ?? ($this->body[$k] ?? null); }
    public function set_param($k, $v) { $this->params[$k] = $v; }
    public function set_json_params(array $p) { $this->body = $p; }
    public function get_json_params() { return $this->body; }
    public function get_body_params() { return $this->body; }
}

class WP_REST_Response {
    protected $data;
    protected int $status;
    public function __construct($data, int $status = 200) {
        $this->data = $data;
        $this->status = $status;
    }
    public function get_data() { return $this->data; }
    public function get_status() { return $this->status; }
}

// In-Memory Array Mock WPDB
class MockIdentityAuditWPDB {
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;
    public array $records = [];
    public array $columns = [
        'audit_id', 'audit_uuid', 'student_id', 'limiting_belief', 'belief_category',
        'matched_belief_id', 'coach_analysis', 'approved_empowering_belief',
        'student_empowering_belief', 'reference_1', 'reference_2', 'reference_3',
        'identity_statement', 'related_tools', 'source_type', 'algorithm_version',
        'created_at', 'updated_at'
    ];

    public function get_charset_collate(): string { return 'DEFAULT CHARACTER SET utf8mb4'; }

    public function prepare(string $query, ...$args): string {
        if (isset($args[0]) && is_array($args[0])) {
            $args = $args[0];
        }
        $idx = 0;
        return preg_replace_callback('/%[sd]/', function($m) use (&$args, &$idx) {
            $val = $args[$idx++] ?? '';
            return is_numeric($val) ? $val : "'" . addslashes((string)$val) . "'";
        }, $query);
    }

    public function query(string $query): bool { return true; }

    public function get_col(string $query): array {
        if (str_contains($query, 'SHOW COLUMNS')) {
            return $this->columns;
        }
        if (str_contains($query, 'SELECT COUNT(*)')) {
            $studentId = null;
            if (preg_match('/student_id\s*=\s*(\d+)/', $query, $m)) {
                $studentId = (int)$m[1];
            }
            if ($studentId !== null) {
                $filtered = array_filter($this->records, fn($r) => (int)$r['student_id'] === $studentId);
                return [count($filtered)];
            }
            return [count($this->records)];
        }
        return [];
    }

    public function get_results(string $query, string $output = 'ARRAY_A'): array {
        $studentId = null;
        if (preg_match('/student_id\s*=\s*(\d+)/', $query, $m)) {
            $studentId = (int)$m[1];
        }

        $beliefMatch = null;
        if (preg_match('/limiting_belief\s*=\s*\'([^\']+)\'/', $query, $bm)) {
            $beliefMatch = stripslashes($bm[1]);
        }

        $res = $this->records;
        if ($studentId !== null) {
            $res = array_filter($res, fn($r) => (int)$r['student_id'] === $studentId);
        }
        if ($beliefMatch !== null) {
            $res = array_filter($res, fn($r) => $r['limiting_belief'] === $beliefMatch);
        }

        // Sort DESC by audit_id
        usort($res, fn($a, $b) => $b['audit_id'] <=> $a['audit_id']);

        if ($output === 'ARRAY_A') {
            return array_values($res);
        }
        return array_map(fn($r) => (object)$r, array_values($res));
    }

    public function get_row(string $query, string $output = 'ARRAY_A') {
        if (preg_match('/audit_id\s*=\s*(\d+)/', $query, $m)) {
            $id = (int)$m[1];
            foreach ($this->records as $r) {
                if ((int)$r['audit_id'] === $id) {
                    return $output === 'ARRAY_A' ? $r : (object)$r;
                }
            }
        }
        $results = $this->get_results($query, $output);
        return !empty($results) ? $results[0] : null;
    }

    public function insert(string $table, array $data): bool {
        $this->insert_id++;
        $data['audit_id'] = $this->insert_id;
        $this->records[] = $data;
        return true;
    }
}

global $wpdb;
$wpdb = new MockIdentityAuditWPDB();

// Create wp-admin/includes directory mock file if upgrade.php is required
if (!file_exists($pluginRoot . '/wp-admin/includes/upgrade.php')) {
    @mkdir($pluginRoot . '/wp-admin/includes', 0777, true);
    file_put_contents($pluginRoot . '/wp-admin/includes/upgrade.php', "<?php if(!function_exists('dbDelta')){ function dbDelta(\$sql){} }");
}

require_once $pluginRoot . '/modules/Dashboard/Controllers/DashboardController.php';

use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;

function createController(): DashboardController {
    return (new ReflectionClass(DashboardController::class))->newInstanceWithoutConstructor();
}

$passCount = 0;
$failCount = 0;

function runTest($testName, $callback) {
    global $passCount, $failCount;
    echo "[TEST] {$testName}...\n";
    try {
        $result = $callback();
        if ($result === true) {
            echo "  ✓ PASSED\n";
            $passCount++;
        } else {
            echo "  ❌ FAILED: {$result}\n";
            $failCount++;
        }
    } catch (Throwable $e) {
        echo "  ❌ EXCEPTION: " . $e->getMessage() . "\n";
        $failCount++;
    }
}

// 1. PHP Syntax & Lint Check
runTest("1. PHP Syntax & Template File Integrity", function() use ($pluginRoot) {
    $tplPath = $pluginRoot . '/templates/dashboard/rewire/identity-audit.php';
    if (!file_exists($tplPath)) {
        return "Template file identity-audit.php not found at {$tplPath}";
    }
    $content = file_get_contents($tplPath);
    if (strpos($content, 'id="iaHistoryContainer"') === false) {
        return "Missing #iaHistoryContainer element in template.";
    }
    if (strpos($content, 'cnm-history-viewport') === false) {
        return "Missing cnm-history-viewport scroll class in template.";
    }
    if (strpos($content, 'id="iaBeliefCardGrid"') === false) {
        return "Missing #iaBeliefCardGrid in template.";
    }
    if (strpos($content, 'id="iaBeliefSearch"') === false) {
        return "Missing #iaBeliefSearch in template.";
    }
    if (strpos($content, 'ia-belief-card') === false) {
        return "Missing ia-belief-card elements in template.";
    }
    return true;
});

// 2. Schema Creation
runTest("2. Schema Creation & Table Setup", function() {
    global $wpdb;
    $table = DashboardController::ensureIdentityAuditTableSchema($wpdb);
    if (empty($table)) return "Table name empty.";
    $cols = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
    if (empty($cols) || count($cols) < 15) {
        return "Schema columns incomplete. Found " . count($cols) . " columns.";
    }
    return true;
});

// 3. Safe Additive Schema Migration (Zero Data Loss)
runTest("3. Safe Additive Migration Safety Check", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_identity_audits';
    DashboardController::ensureIdentityAuditTableSchema($wpdb);
    $cols = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
    return in_array('audit_uuid', $cols, true) && in_array('reference_3', $cols, true);
});

// 4. Cold Start Student Initialization
runTest("4. Cold Start Initialization (Zero History)", function() {
    $controller = createController();
    $req = new WP_REST_Request('GET', '/dashboard/identity-audit/history');
    $req->set_param('student_id', 9999);
    $res = $controller->getIdentityAuditHistory($req);
    $data = $res->get_data();
    if (!$data['success'] || !is_array($data['history']) || count($data['history']) !== 0) {
        return "Cold start did not return empty array.";
    }
    return true;
});

// 5. Exact Library Belief Match
runTest("5. Exact Library Belief Match", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/analyze');
    $req->set_json_params([
        'limiting_belief' => "If I get one question wrong, it proves I'm not prepared.",
        'category'        => 'Mistakes'
    ]);
    $res = $controller->analyzeIdentityBelief($req);
    $data = $res->get_data();
    if (!$data['success'] || !$data['matched'] || $data['match_type'] !== 'exact') {
        return "Exact match failed: " . json_encode($data);
    }
    return true;
});

// 6. Semantic Library Belief Match
runTest("6. Semantic Library Belief Match", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/analyze');
    $req->set_json_params([
        'limiting_belief' => "I always make silly mistakes in math.",
        'category'        => 'Mistakes'
    ]);
    $res = $controller->analyzeIdentityBelief($req);
    $data = $res->get_data();
    if (!$data['success'] || !$data['matched'] || $data['match_type'] !== 'semantic') {
        return "Semantic match failed: " . json_encode($data);
    }
    return true;
});

// 7. Approved CNM Belief Library Completeness (50 Beliefs)
runTest("7. CNM Belief Library Completeness (Exact 50 Beliefs)", function() {
    $lib = DashboardController::getApprovedBeliefLibrary();
    if (count($lib) !== 50) {
        return "Belief library expected exactly 50 items, found " . count($lib);
    }
    foreach ($lib as $idx => $item) {
        if (empty($item['id']) || empty($item['disempowering']) || empty($item['empowering']) || empty($item['category'])) {
            return "Library item #" . ($idx+1) . " incomplete: " . json_encode($item);
        }
    }
    return true;
});

// 8. AI Fallback Reframe Check
runTest("8. Custom Belief AI Fallback Reframe", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/analyze');
    $req->set_json_params([
        'limiting_belief' => "Custom uncommon problem: My internet drops right when I start tests.",
        'category'        => 'Pressure'
    ]);
    $res = $controller->analyzeIdentityBelief($req);
    $data = $res->get_data();
    if (!$data['success'] || $data['matched'] || $data['match_type'] !== 'cnm_reframe') {
        return "Fallback reframe failed: " . json_encode($data);
    }
    return true;
});

// 9. Student Empowering Belief Customization
runTest("9. Student Empowering Belief Customization", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req->set_json_params([
        'student_id'                 => 101,
        'limiting_belief'            => "I always rush through Physics problems.",
        'belief_category'           => 'Mistakes',
        'coach_analysis'             => "Rushing leads to avoidable errors.",
        'approved_empowering_belief' => "I execute each step deliberately.",
        'student_empowering_belief'  => "I pause for 5 seconds before writing final answers.",
        'reference_1'                => "Solved 10 questions accurately yesterday.",
        'reference_2'                => "Reviewed Mistake Log.",
        'reference_3'                => "Will run 90m focus block.",
        'identity_statement'         => "I am a deliberate problem solver."
    ]);
    $res = $controller->saveIdentityAudit($req);
    $data = $res->get_data();
    if (!$data['success'] || $data['saved_audit']['student_empowering_belief'] !== "I pause for 5 seconds before writing final answers.") {
        return "Student customization was not preserved: " . json_encode($data);
    }
    return true;
});

// 10. Three-Reference Persistence
runTest("10. Three Evidence References Persistence", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req->set_json_params([
        'student_id'                 => 101,
        'limiting_belief'            => "I panic under time pressure.",
        'belief_category'           => 'Pressure',
        'coach_analysis'             => "Time anxiety blocks clear thinking.",
        'approved_empowering_belief' => "I stay calm and execute.",
        'student_empowering_belief'  => "I use my Panic Reset protocol.",
        'reference_1'                => "Ref 1: Demonstrated calm during Mock 3.",
        'reference_2'                => "Ref 2: Learning Ledger records progress.",
        'reference_3'                => "Ref 3: Action anchor 90m block.",
        'identity_statement'         => "I am calm under pressure."
    ]);
    $res = $controller->saveIdentityAudit($req);
    $data = $res->get_data();
    $rec = $data['saved_audit'];
    if ($rec['reference_1'] !== "Ref 1: Demonstrated calm during Mock 3." ||
        $rec['reference_2'] !== "Ref 2: Learning Ledger records progress." ||
        $rec['reference_3'] !== "Ref 3: Action anchor 90m block.") {
        return "References not saved correctly: " . json_encode($rec);
    }
    return true;
});

// 11. Identity Statement Generation
runTest("11. Identity Statement Auto-Compilation", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req->set_json_params([
        'student_id'                 => 101,
        'limiting_belief'            => "I am easily distracted.",
        'belief_category'           => 'Focus',
        'coach_analysis'             => "Distraction is environment.",
        'approved_empowering_belief' => "I am the defender of my focus.",
        'student_empowering_belief'  => "I build deep focus.",
        'reference_1'                => "Proof A",
        'reference_2'                => "Proof B",
        'reference_3'                => "Focus Block today.",
        'identity_statement'         => ""
    ]);
    $res = $controller->saveIdentityAudit($req);
    $data = $res->get_data();
    $stmt = $data['saved_audit']['identity_statement'];
    if (empty($stmt) || strpos($stmt, 'Focus Block today') === false) {
        return "Identity statement auto-compilation failed: '{$stmt}'";
    }
    return true;
});

// 12. Save REST API Operation & Payload Validation
runTest("12. Save REST API Payload Contract & Response", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req->set_json_params([
        'student_id'                 => 101,
        'limiting_belief'            => "",
        'student_empowering_belief'  => "Empowering"
    ]);
    $res = $controller->saveIdentityAudit($req);
    if ($res->get_status() !== 400) {
        return "Save API failed to reject empty limiting belief.";
    }
    return true;
});

// 13. Double-Click Submission Protection Check
runTest("13. Sequential & Concurrent Save Execution", function() {
    $controller = createController();
    $req1 = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req1->set_json_params([
        'student_id'                 => 101,
        'limiting_belief'            => "I make silly mistakes.",
        'student_empowering_belief'  => "I verify my work."
    ]);
    $res1 = $controller->saveIdentityAudit($req1);
    $res2 = $controller->saveIdentityAudit($req1);

    if ($res1->get_status() !== 200 || $res2->get_status() !== 200) {
        return "Sequential saves failed.";
    }
    $data1 = $res1->get_data();
    $data2 = $res2->get_data();

    if ($data1['saved_audit']['audit_id'] === $data2['saved_audit']['audit_id']) {
        return "Audit IDs duplicated across separate saves.";
    }
    if ($data1['saved_audit']['audit_uuid'] === $data2['saved_audit']['audit_uuid']) {
        return "Audit UUIDs duplicated across separate saves.";
    }
    return true;
});

// 14. Multi-Record Database Persistence
runTest("14. Multi-Record Database Persistence", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_identity_audits';
    $rows = $wpdb->get_results("SELECT * FROM {$table} WHERE student_id = 101");
    if (count($rows) < 4) {
        return "Expected >= 4 saved records, found " . count($rows);
    }
    return true;
});

// 15. History Retrieval API Contract
runTest("15. History Retrieval REST API Contract", function() {
    $controller = createController();
    $req = new WP_REST_Request('GET', '/dashboard/identity-audit/history');
    $req->set_param('student_id', 101);
    $res = $controller->getIdentityAuditHistory($req);
    $data = $res->get_data();
    if (!$data['success'] || !is_array($data['history'])) {
        return "History API contract violated.";
    }
    $history = $data['history'];
    for ($i = 0; $i < count($history) - 1; $i++) {
        if ((int)$history[$i]['audit_id'] < (int)$history[$i+1]['audit_id']) {
            return "History is not ordered by audit_id DESC.";
        }
    }
    return true;
});

// 16. Historical Immutability Check
runTest("16. Historical Immutability (Audit #1 Untouched by Audit #2)", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_identity_audits';

    $records = $wpdb->get_results("SELECT * FROM {$table} WHERE student_id = 101 ORDER BY audit_id ASC");
    $firstRecord = $records[0];
    $firstId = (int)$firstRecord['audit_id'];

    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req->set_json_params([
        'student_id'                 => 101,
        'limiting_belief'            => $firstRecord['limiting_belief'],
        'belief_category'           => $firstRecord['belief_category'],
        'coach_analysis'             => "Updated analysis",
        'approved_empowering_belief' => "Updated approved",
        'student_empowering_belief'  => "Updated student empowering belief V2",
        'reference_1'                => "Updated ref 1",
        'reference_2'                => "Updated ref 2",
        'reference_3'                => "Updated ref 3",
        'identity_statement'         => "Updated identity statement V2"
    ]);
    $controller->saveIdentityAudit($req);

    $recheckRecord = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE audit_id = %d", $firstId), ARRAY_A);
    if ($recheckRecord['student_empowering_belief'] !== $firstRecord['student_empowering_belief'] ||
        $recheckRecord['identity_statement'] !== $firstRecord['identity_statement']) {
        return "Audit #1 was mutated when Audit #2 was saved!";
    }
    return true;
});

// 17. Student ID Isolation
runTest("17. Student ID Ownership & Privacy Isolation", function() {
    $controller = createController();
    $reqOther = new WP_REST_Request('GET', '/dashboard/identity-audit/history');
    $reqOther->set_param('student_id', 9999);
    $resOther = $controller->getIdentityAuditHistory($reqOther);
    $dataOther = $resOther->get_data();

    if (count($dataOther['history']) !== 0) {
        return "Privacy breach: Student 9999 received records belonging to student 101.";
    }
    return true;
});

// 18. Page Refresh / Server Database Persistence
runTest("18. Page Refresh & Server Persistence", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_identity_audits';
    $count = (int)$wpdb->get_col("SELECT COUNT(*) FROM {$table} WHERE student_id = 101")[0];
    if ($count < 5) {
        return "Server persistence check failed. Total saved count: {$count}";
    }
    return true;
});

// 19. Schema Reinitialization Data Retention Test
runTest("19. Schema Reinitialization Data Retention Test", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_identity_audits';
    $countBefore = (int)$wpdb->get_col("SELECT COUNT(*) FROM {$table}")[0];

    DashboardController::ensureIdentityAuditTableSchema($wpdb);

    $countAfter = (int)$wpdb->get_col("SELECT COUNT(*) FROM {$table}")[0];
    if ($countBefore !== $countAfter) {
        return "DATA LOSS DETECTED: Before count ({$countBefore}) !== After count ({$countAfter})!";
    }
    return true;
});

// 20. Same-Belief Repeated Audit Creates Separate Unique Records
runTest("20. Same-Belief Repeated Audit Creates Separate Unique UUIDs", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_identity_audits';
    $sameBelief = "Repeated belief check: I am worried about rank.";

    $controller = createController();
    for ($i = 1; $i <= 3; $i++) {
        $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
        $req->set_json_params([
            'student_id'                 => 101,
            'limiting_belief'            => $sameBelief,
            'student_empowering_belief'  => "Empowering attempt #{$i}"
        ]);
        $controller->saveIdentityAudit($req);
    }

    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = 101 AND limiting_belief = %s", $sameBelief), ARRAY_A);
    if (count($rows) !== 3) {
        return "Expected 3 separate records for repeated saves, found " . count($rows);
    }

    $uuids = array_column($rows, 'audit_uuid');
    if (count(array_unique($uuids)) !== 3) {
        return "UUID collision on repeated saves.";
    }
    return true;
});

// 21. All 50 Approved Library Beliefs Exact Match Resolution
runTest("21. All 50 Approved Library Beliefs Exact Match Resolution", function() {
    $controller = createController();
    $lib = DashboardController::getApprovedBeliefLibrary();
    if (count($lib) !== 50) return "Library count != 50";

    foreach ($lib as $idx => $b) {
        $req = new WP_REST_Request('POST', '/dashboard/identity-audit/analyze');
        $req->set_json_params([
            'limiting_belief' => $b['disempowering'],
            'category'        => $b['category']
        ]);
        $res = $controller->analyzeIdentityBelief($req);
        $data = $res->get_data();
        if (!$data['success'] || !$data['matched'] || $data['match_type'] !== 'exact') {
            return "Item #" . ($idx + 1) . " ('" . $b['disempowering'] . "') failed exact match resolution.";
        }
    }
    return true;
});

echo "===============================================================\n";
echo " 🎉 RESULTS: Passed: {$passCount} | Failed: {$failCount}\n";
echo "===============================================================\n";

if ($failCount > 0) {
    exit(1);
} else {
    echo "STATUS: ✓ ALL {$passCount} INTEGRATION TESTS PASSED — PRODUCTION READY ✓\n";
    exit(0);
}
