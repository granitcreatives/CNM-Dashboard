<?php
declare(strict_types=1);

/**
 * Shared Protected Academic Database Invariants Verifier.
 *
 * Usage:
 *   php tests/metrics/invariants.php [--json]
 *
 * Protected invariants (CNM_EXECUTION_BASELINE.md Section 3.1):
 *   1. Student 96 score row 167 in wp_cnm_test_scores has score_obtained = 175.00
 *   2. Student 96 wp_cnm_universal_tool_states exact count = 17
 *   3. Student 95 row 24 in wp_cnm_universal_tool_states (power_planner) untouched
 *      (updated_at = 2026-10-24 01:36:31)
 *   4. wp_cnm_review_history rows 336 and 337 exist untouched
 */

if (!function_exists('cnm_qa_verify_invariants')) {
    /**
     * @param \wpdb $wpdb
     * @return array{ok:bool,checks:array<int,array{name:string,ok:bool,detail:string}>}
     */
    function cnm_qa_verify_invariants($wpdb): array {
        $p = $wpdb->prefix;
        $checks = [];

        $s96Score = $wpdb->get_row(
            "SELECT score_id, student_id, score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
            ARRAY_A
        );
        $s96ScoreOk = is_array($s96Score) && abs((float) ($s96Score['score_obtained'] ?? -1) - 175.00) < 0.001;
        $checks[] = [
            'name'   => 'student_96_score_167',
            'ok'     => $s96ScoreOk,
            'detail' => $s96Score ? ('score_obtained=' . $s96Score['score_obtained']) : 'row missing',
        ];

        $s96ToolsCount = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96"
        );
        $checks[] = [
            'name'   => 'student_96_universal_tool_states_count',
            'ok'     => ($s96ToolsCount === 17),
            'detail' => "count={$s96ToolsCount} (expected 17)",
        ];

        $s95Row24 = $wpdb->get_row(
            "SELECT id, student_id, tool_type, updated_at FROM {$p}cnm_universal_tool_states WHERE id = 24",
            ARRAY_A
        );
        $s95Ok = is_array($s95Row24)
            && (int) ($s95Row24['student_id'] ?? 0) === 95
            && (string) ($s95Row24['tool_type'] ?? '') === 'power_planner'
            && (string) ($s95Row24['updated_at'] ?? '') === '2026-10-24 01:36:31';
        $checks[] = [
            'name'   => 'student_95_row_24_power_planner',
            'ok'     => $s95Ok,
            'detail' => $s95Row24
                ? ("student={$s95Row24['student_id']},type={$s95Row24['tool_type']},updated_at={$s95Row24['updated_at']}")
                : 'row missing',
        ];

        $revCount = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)"
        );
        $checks[] = [
            'name'   => 'review_history_336_337',
            'ok'     => ($revCount === 2),
            'detail' => "count={$revCount} (expected 2)",
        ];

        $allOk = true;
        foreach ($checks as $chk) {
            if (!$chk['ok']) {
                $allOk = false;
                break;
            }
        }

        return [
            'ok'     => $allOk,
            'checks' => $checks,
        ];
    }
}

if (!function_exists('cnm_qa_resolve_wp_load')) {
    function cnm_qa_resolve_wp_load(): string {
        $envPath = getenv('CNM_WP_LOAD');
        if (is_string($envPath) && $envPath !== '' && file_exists($envPath)) {
            return $envPath;
        }
        $localRoot = dirname(__DIR__, 2);
        $localWpLoad = $localRoot . '/app/public/wp-load.php';
        // In a git worktree (.agents/worktrees/<name>), third-party gitignored vendor/ dirs
        // live only in the main repo root (5 levels up from tests/metrics), so resolve main repo wp-load.php if present.
        $normDir = str_replace('\\', '/', __DIR__);
        if (str_contains($normDir, '/.agents/worktrees/')) {
            $mainRoot = dirname(__DIR__, 5);
            $mainWpLoad = $mainRoot . '/app/public/wp-load.php';
            if (file_exists($mainWpLoad)) {
                return $mainWpLoad;
            }
        }
        return $localWpLoad;
    }
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $asJson = in_array('--json', $argv ?? [], true);

    if (!defined('ABSPATH')) {
        define('WP_USE_THEMES', false);
        $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'cnm-student-dashboard.local';
        require_once cnm_qa_resolve_wp_load();
    }

    global $wpdb;
    $result = cnm_qa_verify_invariants($wpdb);

    if ($asJson) {
        echo json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        echo "=== CNM Protected Academic Invariants Audit ===\n";
        foreach ($result['checks'] as $chk) {
            $tag = $chk['ok'] ? 'PASS' : 'FAIL';
            echo "  [{$tag}] {$chk['name']}: {$chk['detail']}\n";
        }
        echo ($result['ok'] ? "PASS: All 4 protected invariants intact.\n" : "FAIL: One or more protected invariants violated!\n");
    }

    exit($result['ok'] ? 0 : 1);
}
