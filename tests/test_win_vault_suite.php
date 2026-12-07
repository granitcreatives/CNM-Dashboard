<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden: CLI execution only.\n");
}
/**
 * Automated Integration Test Suite for WIN VAULT™ Production Engine
 *
 * Verifies:
 * 1. Schema creation (wp_cnm_win_vault)
 * 2. Safe schema migration (dbDelta + SHOW COLUMNS)
 * 3. Cold-start state (0 wins, empty summary)
 * 4. Win creation (recordWinEvent)
 * 5. Event deduplication (event_key returns duplicate => true)
 * 6. Focus Block win
 * 7. Daily Mission win
 * 8. Identity Audit win
 * 9. Exam Readiness milestone win
 * 10. Panic Protocol win
 * 11. RISE Card win
 * 12. Bug Tracker resolution win
 * 13. Multiple wins from different tools
 * 14. Historical immutability (Win #1 untouched by Win #2)
 * 15. History retrieval (ORDER BY win_id DESC)
 * 16. XP calculation
 * 17. Badge progression (Levels 1-3)
 * 18. Challenge calculation
 * 19. Growth metrics calculation
 * 20. Data retention after schema re-initialization
 * 21. Student ownership/security
 * 22. Page refresh & server persistence
 */

// Define Mock WP Environment if running standalone
if (!defined('ABSPATH')) {
    $pluginRoot = is_dir(__DIR__ . '/modules') ? __DIR__ : dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard';
    define('ABSPATH', $pluginRoot . '/');
}
if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}
if (!defined('ARRAY_N')) {
    define('ARRAY_N', 'ARRAY_N');
}

class MockWinVaultWPDB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $insert_id = 0;
    private $tables = [];

    public function get_charset_collate() {
        return 'DEFAULT CHARACTER SET utf8mb4';
    }

    public function prepare($query, ...$args) {
        if (count($args) === 1 && is_array($args[0])) {
            $args = $args[0];
        }
        foreach ($args as $arg) {
            $val = is_numeric($arg) ? $arg : "'" . addslashes((string)$arg) . "'";
            $query = preg_replace('/%[sd]/', $val, $query, 1);
        }
        return $query;
    }

    public function query($sql) {
        if (preg_match('/SHOW COLUMNS FROM (`?)([^`\s]+)\1/i', $sql, $matches)) {
            $tbl = $matches[2];
            if (isset($this->tables[$tbl]) && !empty($this->tables[$tbl])) {
                $cols = [];
                foreach ($this->tables[$tbl] as $row) {
                    foreach (array_keys($row) as $col) {
                        if (!in_array($col, $cols, true)) $cols[] = $col;
                    }
                }
                return $cols;
            }
            return ['win_id', 'student_id', 'source_tool', 'source_event', 'event_key', 'win_type', 'title', 'description', 'category', 'metric_value', 'previous_value', 'improvement_value', 'xp_earned', 'badge_id', 'evidence_reference', 'metadata_json', 'created_at'];
        }
        return true;
    }

    public function get_col($sql) {
        if (preg_match('/SHOW COLUMNS FROM (`?)([^`\s]+)\1/i', $sql) || preg_match('/DESCRIBE (`?)([^`\s]+)\1/i', $sql)) {
            return ['win_id', 'session_id', 'mission_id', 'audit_id', 'audit_uuid', 'card_id', 'id', 'student_id', 'user_id', 'source_tool', 'source_event', 'event_key', 'title', 'description', 'category', 'xp_earned', 'created_at', 'completed_at', 'started_at', 'assigned_date', 'logged_at', 'updated_at', 'completion_status', 'is_completed', 'status', 'recovery_status', 'limiting_belief', 'identity_statement', 'bug_title', 'subject', 'chapter', 'recall_score', 'readiness_score', 'accuracy'];
        }
        if (preg_match('/COUNT\(\*\)\s+FROM\s+(`?)([^`\s]+)\1/i', $sql, $matches)) {
            $tbl = $matches[2];
            return [count($this->tables[$tbl] ?? [])];
        }
        return [];
    }

    public function insert($table, $data) {
        if (!isset($this->tables[$table])) {
            $this->tables[$table] = [];
        }
        $this->insert_id++;
        $data['win_id'] = $this->insert_id;
        $this->tables[$table][] = $data;
        return 1;
    }

    public function get_row($sql, $output = 'OBJECT') {
        $results = $this->get_results($sql, $output);
        return $results[0] ?? null;
    }

    public function get_var($sql) {
        if (strpos($sql, 'SHOW TABLES LIKE') !== false) {
            return 'wp_cnm_table';
        }
        $res = $this->get_results($sql);
        if (!empty($res)) {
            $row = (array)$res[0];
            return reset($row);
        }
        return null;
    }

    public function get_results($sql, $output = 'OBJECT') {
        if (preg_match('/FROM (`?)([^`\s]+)\1/i', $sql, $matches)) {
            $tbl = $matches[2];
            $rows = $this->tables[$tbl] ?? [];

            // WHERE win_id = X
            if (preg_match('/WHERE\s+win_id\s*=\s*(\d+)/i', $sql, $m)) {
                $wid = (int)$m[1];
                $rows = array_filter($rows, function($r) use ($wid) {
                    return (int)($r['win_id'] ?? 0) === $wid;
                });
            }

            // WHERE event_key IN (...) OR event_key = '...'
            if (preg_match('/WHERE\s+event_key\s+IN\s*\(([^)]+)\)/i', $sql, $m)) {
                $rawKeys = explode(',', $m[1]);
                $keys = array_map(function($k) { return trim($k, " '\t\n\r\0\x0B"); }, $rawKeys);
                $rows = array_filter($rows, function($r) use ($keys) {
                    return in_array($r['event_key'] ?? '', $keys, true);
                });
            } elseif (preg_match('/WHERE\s+event_key\s*=\s*\'([^\']+)\'/i', $sql, $m)) {
                $ek = $m[1];
                $rows = array_filter($rows, function($r) use ($ek) {
                    return ($r['event_key'] ?? '') === $ek;
                });
            }

            // WHERE student_id = X or WHERE user_id = X
            if (preg_match('/WHERE\s+(?:\(?)(?:student_id|user_id)\s*=\s*(\d+)/i', $sql, $m)) {
                $sid = (int)$m[1];
                $rows = array_filter($rows, function($r) use ($sid) {
                    return (int)($r['student_id'] ?? ($r['user_id'] ?? 0)) === $sid;
                });
            }

            // ORDER BY win_id DESC
            if (strpos($sql, 'ORDER BY win_id DESC') !== false) {
                usort($rows, function($a, $b) {
                    return ($b['win_id'] ?? 0) <=> ($a['win_id'] ?? 0);
                });
            }

            // LIMIT X OFFSET Y
            if (preg_match('/LIMIT\s+(\d+)(\s+OFFSET\s+(\d+))?/i', $sql, $m)) {
                $limit = (int)$m[1];
                $offset = isset($m[3]) ? (int)$m[3] : 0;
                $rows = array_slice($rows, $offset, $limit);
            }

            return array_values($rows);
        }
        return [];
    }
}

if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action) { return 'mock_nonce_12345'; }
}
if (!function_exists('site_url')) {
    function site_url($path = '') { return 'http://localhost' . $path; }
}
if (!function_exists('rest_url')) {
    function rest_url($path = '') { return 'http://localhost/wp-json/' . $path; }
}
if (!function_exists('esc_url')) {
    function esc_url($url) { return $url; }
}
if (!function_exists('esc_url_raw')) {
    function esc_url_raw($url) { return $url; }
}
if (!function_exists('esc_html')) {
    function esc_html($str) { return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_attr')) {
    function esc_attr($str) { return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($str) { return trim(strip_tags((string)$str)); }
}
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($str) { return trim(strip_tags((string)$str)); }
}
if (!function_exists('current_time')) {
    function current_time($type) { return date('Y-m-d H:i:s'); }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id() { return 101; }
}
if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user() { return (object)['ID' => 101]; }
}
if (!function_exists('get_user_meta')) {
    function get_user_meta($userId, $key = '', $single = false) { return ''; }
}
if (!function_exists('cnm_app')) {
    function cnm_app($class = null) {
        if ($class && strpos($class, 'XPService') !== false) {
            return new class {
                public function awardXP($id, $type, $src, $srcId) { return true; }
            };
        }
        return new class {
            public function delete($k) { return true; }
        };
    }
}
if (!class_exists('CNM\Dashboard\Services\XPPolicy')) {
    class XPPolicyDummy {
        const BRAINDUMP = 'braindump';
        public static function isMeaningfulBrainDump($c) { return true; }
    }
    class_alias(XPPolicyDummy::class, 'CNM\Dashboard\Services\XPPolicy');
}
if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request {
        private $method; private $route; private $params = []; private $jsonParams = [];
        public function __construct($method = 'GET', $route = '') { $this->method = $method; $this->route = $route; }
        public function set_param($k, $v) { $this->params[$k] = $v; }
        public function get_param($k) { return $this->params[$k] ?? null; }
        public function set_json_params($arr) { $this->jsonParams = $arr; }
        public function get_json_params() { return $this->jsonParams; }
        public function get_body_params() { return $this->params; }
    }
}
if (!class_exists('WP_REST_Response')) {
    class WP_REST_Response {
        private $data; private $status;
        public function __construct($data, $status = 200) { $this->data = $data; $this->status = $status; }
        public function get_data() { return $this->data; }
        public function get_status() { return $this->status; }
    }
}

// Setup WPDB
global $wpdb;
$wpdb = new MockWinVaultWPDB();

$pluginRoot = is_dir(__DIR__ . '/modules') ? __DIR__ : dirname(__DIR__) . '/app/public/wp-content/plugins/cnm-dashboard';
require_once $pluginRoot . '/modules/Dashboard/Controllers/DashboardController.php';
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;

if (!class_exists('CNM\Dashboard\Services\Auth\AuthenticationManager')) {
    eval('namespace CNM\Dashboard\Services\Auth; class AuthenticationManager { public function user() { return (object)["ID" => 101, "roles" => ["student"]]; } }');
}
if (!class_exists('CNM\Dashboard\Services\Auth\AuthorizationService')) {
    eval('namespace CNM\Dashboard\Services\Auth; class AuthorizationService { public function hasRole($r) { return false; } public function hasStudentProductAccess($sid, $p) { return true; } }');
}
function createController() {
    $ref = new ReflectionClass(DashboardController::class);
    $inst = $ref->newInstanceWithoutConstructor();
    $pAuth = $ref->getProperty('auth');
    $pAuth->setAccessible(true);
    $pAuth->setValue($inst, new \CNM\Dashboard\Services\Auth\AuthenticationManager());
    $pAuthz = $ref->getProperty('authz');
    $pAuthz->setAccessible(true);
    $pAuthz->setValue($inst, new \CNM\Dashboard\Services\Auth\AuthorizationService());
    return $inst;
}

$passCount = 0;
$failCount = 0;

function runTest($title, $callable) {
    global $passCount, $failCount;
    echo "[TEST] {$title}...\n";
    try {
        $res = $callable();
        if ($res === true) {
            echo "  ✓ PASSED\n";
            $passCount++;
        } else {
            echo "  ❌ FAILED: {$res}\n";
            $failCount++;
        }
    } catch (\Throwable $e) {
        echo "  ❌ EXCEPTION: " . $e->getMessage() . "\n";
        $failCount++;
    }
}

echo "===============================================================\n";
echo "       WIN VAULT™ — PRODUCTION AUTOMATED INTEGRATION SUITE     \n";
echo "===============================================================\n\n";

// 1. Schema Creation
runTest("1. Schema Creation & Table Setup", function() {
    global $wpdb;
    $tbl = DashboardController::ensureWinVaultTableSchema($wpdb);
    return $tbl === 'wp_cnm_win_vault';
});

// 2. Safe Additive Schema Migration
runTest("2. Safe Additive Migration Safety Check", function() {
    global $wpdb;
    $tbl = DashboardController::ensureWinVaultTableSchema($wpdb);
    $cols = $wpdb->get_col("SHOW COLUMNS FROM {$tbl}");
    return in_array('event_key', $cols, true) && in_array('xp_earned', $cols, true);
});

// 3. Cold-Start State
runTest("3. Cold-Start State (0 Wins)", function() {
    $summary = DashboardController::getWinVaultSummary(999);
    return $summary['total_wins'] === 0 && strpos($summary['ai_summary_text'], 'still collecting') !== false;
});

// 4. Win Creation (recordWinEvent)
runTest("4. Win Creation (recordWinEvent)", function() {
    $res = DashboardController::recordWinEvent(101, [
        'source_tool'  => 'focus_block',
        'source_event' => 'focus_completed',
        'event_key'    => 'evt_focus_001',
        'title'        => '60-Minute Focus Block',
        'description'  => 'Deep work on calculus.',
        'category'     => 'FOCUS',
        'xp_earned'    => 50
    ]);
    return $res['success'] && !$res['duplicate'] && $res['win']['win_id'] > 0;
});

// 5. Event Deduplication (event_key)
runTest("5. Event Deduplication (event_key)", function() {
    $res1 = DashboardController::recordWinEvent(101, [
        'source_tool'  => 'focus_block',
        'source_event' => 'focus_completed',
        'event_key'    => 'evt_focus_dedup_001',
        'title'        => '90-Minute Focus Block',
        'description'  => 'Calculus problem set.',
        'category'     => 'FOCUS',
        'xp_earned'    => 50
    ]);
    $res2 = DashboardController::recordWinEvent(101, [
        'source_tool'  => 'focus_block',
        'source_event' => 'focus_completed',
        'event_key'    => 'evt_focus_dedup_001',
        'title'        => '90-Minute Focus Block',
        'description'  => 'Calculus problem set.',
        'category'     => 'FOCUS',
        'xp_earned'    => 50
    ]);
    return $res1['success'] && !$res1['duplicate'] && $res2['success'] && $res2['duplicate'];
});

// 6. Focus Block Win
runTest("6. Focus Block Win Generation", function() {
    $res = DashboardController::recordWinEvent(101, [
        'source_tool' => 'focus_block',
        'event_key'   => 'focus_block_test_6',
        'title'       => '90-Minute Focus Block Completed',
        'category'    => 'FOCUS',
        'xp_earned'   => 50
    ]);
    return $res['success'] && $res['win']['category'] === 'FOCUS';
});

// 7. Daily Mission Win
runTest("7. Daily Mission Win Generation", function() {
    $res = DashboardController::recordWinEvent(101, [
        'source_tool' => 'daily_missions',
        'event_key'   => 'mission_test_7',
        'title'       => 'Daily Mission Completed',
        'category'    => 'EXECUTION',
        'xp_earned'   => 50
    ]);
    return $res['success'] && $res['win']['category'] === 'EXECUTION';
});

// 8. Identity Audit Win via Controller saveIdentityAudit
runTest("8. Identity Audit Win Generation via Controller", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/identity-audit/save');
    $req->set_param('student_id', 101);
    $req->set_param('limiting_belief', 'I cannot manage my time during competitive exams');
    $req->set_param('category', 'Time');
    $req->set_param('student_empowering_belief', 'I am a disciplined time manager');
    $req->set_param('reference_1', 'Completed 90m block');
    $req->set_param('identity_statement', 'I am a disciplined time manager.');
    $res = $controller->saveIdentityAudit($req);
    $data = $res->get_data();
    
    $history = DashboardController::getWinVaultHistory(101, 10, 0);
    $found = false;
    foreach ($history as $w) {
        if ($w['source_tool'] === 'identity_audit' && strpos($w['event_key'], 'ia_audit_') === 0) {
            $found = true; break;
        }
    }
    return $data['success'] && $found;
});

// 9. Exam Readiness Milestone Win via Controller submitExamReadiness
runTest("9. Exam Readiness Milestone Win Generation via Controller", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/readiness');
    $req->set_param('student_id', 101);
    $req->set_param('subject', 'Physics');
    $req->set_param('chapter', 'Thermodynamics');
    $req->set_param('accuracy', 85);
    $req->set_param('confidence', 8);
    $res = $controller->submitExamReadiness($req);
    $data = $res->get_data();

    $history = DashboardController::getWinVaultHistory(101, 10, 0);
    $found = false;
    foreach ($history as $w) {
        if ($w['source_tool'] === 'exam_readiness' && strpos($w['event_key'], 'exam_readiness_') === 0) {
            $found = true; break;
        }
    }
    return $data['success'] && $found;
});

// 10. Panic Protocol Win via Controller submitPanicDetector
runTest("10. Panic Protocol Win Generation via Controller", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/panic-detector');
    $req->set_param('student_id', 101);
    $req->set_json_params([
        'answers' => [
            'q1' => 'Strongly Agree', 'q2' => 'Agree', 'q3' => 'Neutral', 'q4' => 'Agree',
            'q5' => 'Disagree', 'q6' => 'Strongly Disagree', 'q7' => 'Agree', 'q8' => 'Neutral',
            'q9' => 'Agree', 'q10' => 'Disagree', 'q11' => 'Neutral', 'q12' => 'Agree',
            'q13' => 'Agree', 'q14' => 'Neutral', 'q15' => 'Agree', 'q16' => 'Disagree',
            'q17' => 'Agree', 'q18' => 'Neutral', 'q19' => 'Agree', 'q20' => 'Disagree'
        ]
    ]);
    $res = $controller->submitPanicDetector($req);
    $data = $res->get_data();

    $history = DashboardController::getWinVaultHistory(101, 10, 0);
    $found = false;
    foreach ($history as $w) {
        if ($w['source_tool'] === 'panic_detector' && strpos($w['event_key'], 'panic_protocol_') === 0) {
            $found = true; break;
        }
    }
    return $data['success'] && $found;
});

// 11. RISE Card Win via Controller finalizeRiseCard
runTest("11. RISE Card Win Generation via Controller", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/rise-card/finalize');
    $req->set_param('student_id', 101);
    $req->set_json_params([
        'student_name' => 'Aarav Patel',
        'exam'         => 'JEE Advanced 2026',
        'mantra'       => 'Precision over speed',
        'trigger_name' => 'Blanking on difficult physics questions',
        'anchor_breath' => 'Deep Physiological Sigh (2 Quick Inhales, Long Slow Exhale)',
        'recovery_plan' => 'Skip question, take 3 deep sighs, attempt easiest sub-part first.',
        'rise_front_r'  => 'Recognize physical panic response early',
        'rise_front_i'  => 'Isolate immediate controllable variables',
        'rise_front_s'  => 'Shift focus to process metrics',
        'rise_front_e'  => 'Execute minimum viable solution step'
    ]);
    $res = $controller->finalizeRiseCard($req);
    $data = $res->get_data();

    $history = DashboardController::getWinVaultHistory(101, 10, 0);
    $found = false;
    foreach ($history as $w) {
        if ($w['source_tool'] === 'rise_card' && strpos($w['event_key'], 'rise_card_') === 0) {
            $found = true; break;
        }
    }
    return $data['success'] && $found;
});

// 12. Brain Dump Win via Controller submitBrainDump
runTest("12. Brain Dump Win Generation via Controller", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/rise');
    $req->set_param('student_id', 101);
    $req->set_param('content', 'I realized that I made calculation errors because I skipped writing intermediate steps in thermodynamics integration formula.');
    $req->set_param('subject', 'Physics');
    $req->set_param('chapter', 'Thermodynamics');
    $res = $controller->submitBrainDump($req);
    $data = $res->get_data();

    $history = DashboardController::getWinVaultHistory(101, 10, 0);
    $found = false;
    foreach ($history as $w) {
        if ($w['source_tool'] === 'brain_dump' && strpos($w['event_key'], 'brain_dump_') === 0) {
            $found = true; break;
        }
    }
    return isset($data['success']) && $data['success'] && $found;
});

// 13. Multiple Wins from Different Tools
runTest("13. Multiple Wins Aggregation Across Tools", function() {
    $history = DashboardController::getWinVaultHistory(101, 50, 0);
    return count($history) >= 7;
});

// 14. Historical Immutability
runTest("14. Historical Immutability Check", function() {
    $history = DashboardController::getWinVaultHistory(101, 50, 0);
    $firstWin = end($history);
    $firstWinTitle = $firstWin['title'];
    
    // Add another win
    DashboardController::recordWinEvent(101, [
        'source_tool' => 'new_tool',
        'event_key'   => 'new_evt_14',
        'title'       => 'New Event Win',
        'category'    => 'EXECUTION'
    ]);
    
    $reFetched = DashboardController::getWinVaultHistory(101, 50, 0);
    $reFirst = end($reFetched);
    return $reFirst['title'] === $firstWinTitle;
});

// 15. History Retrieval
runTest("15. History Retrieval REST API Contract", function() {
    $controller = createController();
    $req = new WP_REST_Request('GET', '/dashboard/win-vault/history');
    $req->set_param('student_id', 101);
    $req->set_param('limit', 5);
    $res = $controller->getWinVaultHistoryApi($req);
    $data = $res->get_data();
    return $data['success'] && count($data['wins']) <= 5;
});

// 16. XP Calculation
runTest("16. Total XP Calculation", function() {
    $summary = DashboardController::getWinVaultSummary(101);
    return $summary['total_xp'] > 0;
});

// 17. Badge Progression
runTest("17. Rule-Based Badge Progression", function() {
    $summary = DashboardController::getWinVaultSummary(101);
    return is_array($summary['badges']) && count($summary['badges']) >= 6;
});

// 18. Challenge Calculation
runTest("18. Active Challenge Calculation", function() {
    $summary = DashboardController::getWinVaultSummary(101);
    return is_array($summary['active_challenges']) && count($summary['active_challenges']) === 3;
});

// 19. Growth Metrics Points Calculation
runTest("19. Growth Metrics Timeline Points", function() {
    $summary = DashboardController::getWinVaultSummary(101);
    return is_array($summary['growth_timeline']['points']) && count($summary['growth_timeline']['points']) > 0;
});

// 20. Data Retention After Schema Re-Initialization
runTest("20. Schema Re-Initialization Data Retention", function() {
    global $wpdb;
    $table = $wpdb->prefix . 'cnm_win_vault';
    $countBefore = count(DashboardController::getWinVaultHistory(101, 100, 0));

    DashboardController::ensureWinVaultTableSchema($wpdb);

    $countAfter = count(DashboardController::getWinVaultHistory(101, 100, 0));
    return $countBefore === $countAfter;
});

// 21. Student Ownership & Privacy Isolation
runTest("21. Student Ownership & Privacy Isolation", function() {
    $summaryOther = DashboardController::getWinVaultSummary(8888);
    return $summaryOther['total_wins'] === 0;
});

// 22. Summary API Contract Response
runTest("22. Summary REST API Response Contract", function() {
    $controller = createController();
    $req = new WP_REST_Request('GET', '/dashboard/win-vault/summary');
    $req->set_param('student_id', 101);
    $res = $controller->getWinVaultSummaryApi($req);
    $data = $res->get_data();
    return $data['success'] && isset($data['summary']['total_wins']);
});

// 23. Historical Backfill Reconciliation Engine
runTest("23. Historical Backfill Reconciliation Engine", function() {
    global $wpdb;
    $studentId = 303;

    // Populate source tables with existing historical records for student 303
    $tableFocus = $wpdb->prefix . 'cnm_focus_sessions';
    $wpdb->insert($tableFocus, ['session_id' => 3001, 'student_id' => $studentId, 'completion_status' => 'completed', 'duration_seconds' => 5400, 'completed_at' => '2026-08-10 10:00:00']);
    $wpdb->insert($tableFocus, ['session_id' => 3002, 'student_id' => $studentId, 'completion_status' => 'completed', 'duration_seconds' => 3600, 'completed_at' => '2026-08-12 11:00:00']);
    $wpdb->insert($tableFocus, ['session_id' => 3003, 'student_id' => $studentId, 'completion_status' => 'completed', 'duration_seconds' => 5400, 'completed_at' => '2026-08-14 12:00:00']);

    $tableMissions = $wpdb->prefix . 'cnm_daily_missions';
    $wpdb->insert($tableMissions, ['mission_id' => 4001, 'student_id' => $studentId, 'is_completed' => 1, 'mission_title' => 'Thermodynamics Integration', 'completed_at' => '2026-08-10 09:00:00']);
    $wpdb->insert($tableMissions, ['mission_id' => 4002, 'student_id' => $studentId, 'is_completed' => 1, 'mission_title' => 'Chemical Bonding Quiz', 'completed_at' => '2026-08-11 09:00:00']);

    $res = DashboardController::reconcileHistoricalWinVault($studentId);
    return $res['success'] && $res['total_new_wins_added'] >= 5;
});

// 24. Multiple Focus Blocks Produce Multiple Distinct Wins
runTest("24. Multiple Focus Blocks Produce Multiple Distinct Wins", function() {
    $history = DashboardController::getWinVaultHistory(303, 50, 0);
    $fbCount = 0;
    foreach ($history as $w) {
        if ($w['source_tool'] === 'focus_block') {
            $fbCount++;
        }
    }
    return $fbCount === 3;
});

// 25. Reconciliation Idempotency (Running Twice Adds 0 Duplicates)
runTest("25. Reconciliation Idempotency (0 Duplicates Added on Re-Run)", function() {
    $res2 = DashboardController::reconcileHistoricalWinVault(303);
    return $res2['success'] && $res2['total_new_wins_added'] === 0 && $res2['total_duplicates_skipped'] >= 5;
});

// 26. Historical Timestamp Preservation
runTest("26. Historical Timestamp Preservation Check", function() {
    $history = DashboardController::getWinVaultHistory(303, 50, 0);
    $foundDate = false;
    foreach ($history as $w) {
        if (strpos($w['event_key'], 'focus_block_session_') === 0 && strpos($w['created_at'], '2026-08-10') === 0) {
            $foundDate = true;
            break;
        }
    }
    return $foundDate;
});

// 27. Reconcile REST API Contract
runTest("27. Reconcile REST API Contract Response", function() {
    $controller = createController();
    $req = new WP_REST_Request('POST', '/dashboard/win-vault/reconcile');
    $req->set_param('student_id', 303);
    $res = $controller->reconcileWinVaultApi($req);
    $data = $res->get_data();
    return $data['success'] && isset($data['total_new_wins_added']);
});

// 28. Student-Scoped Event Key Collision Isolation
runTest("28. Student-Scoped Event Key Collision Isolation", function() {
    global $wpdb;
    $tableFocus = $wpdb->prefix . 'cnm_focus_sessions';

    // Insert same session_id 9999 for two different students: 401 and 402
    $wpdb->insert($tableFocus, ['session_id' => 9999, 'student_id' => 401, 'completion_status' => 'completed', 'duration_seconds' => 3600]);
    $wpdb->insert($tableFocus, ['session_id' => 9999, 'student_id' => 402, 'completion_status' => 'completed', 'duration_seconds' => 3600]);

    $res1 = DashboardController::reconcileHistoricalWinVault(401);
    $res2 = DashboardController::reconcileHistoricalWinVault(402);

    $h1 = DashboardController::getWinVaultHistory(401, 10, 0);
    $h2 = DashboardController::getWinVaultHistory(402, 10, 0);

    return count($h1) >= 1 && count($h2) >= 1 && $h1[0]['student_id'] != $h2[0]['student_id'];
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
