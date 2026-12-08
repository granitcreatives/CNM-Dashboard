<?php
declare(strict_types=1);

/**
 * Disposable Test Account Helper for CNM QA & Browser Verification Suites.
 *
 * Provisions & cleans up tagged disposable accounts (strictly preserving protected
 * Student 95/96 rows and wp_cnm_review_history rows 336/337):
 *   - student      : onboarded JEE student with active entitlements
 *   - parent_0     : parent with 0 linked children
 *   - parent_2     : parent with 2 linked disposable children (JEE + NEET)
 *   - staff_admin  : administrator
 *   - staff_mentor : mentor role + cnm_mentor capability
 *   - staff_tutor  : cnm_tutor role + manage_cnm_doubts capability
 *   - staff_crm    : editor + manage_cnm_crm capability
 *   - staff_doubt  : editor + manage_cnm_doubts capability
 *
 * CLI usage:
 *   php tests/metrics/test-accounts.php --create [--json] [--run-id=abc123]
 *   php tests/metrics/test-accounts.php --cleanup [--run-id=abc123] [--json]
 */

require_once __DIR__ . '/invariants.php';
if (!defined('ABSPATH')) {
    define('WP_USE_THEMES', false);
    $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'cnm-student-dashboard.local';
    require_once cnm_qa_resolve_wp_load();
}
require_once ABSPATH . 'wp-admin/includes/user.php';

if (!function_exists('cnm_qa_make_cookie')) {
    function cnm_qa_make_cookie(int $userId): string {
        $expiration = time() + 7200;
        return LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($userId, $expiration, 'logged_in');
    }
}

if (!function_exists('cnm_qa_create_disposable_accounts')) {
    /**
     * @return array<string,mixed>
     */
    function cnm_qa_create_disposable_accounts(?string $runId = null): array {
        global $wpdb;
        $p = $wpdb->prefix;

        $inv = cnm_qa_verify_invariants($wpdb);
        if (!$inv['ok']) {
            throw new RuntimeException('Pre-create protected DB invariants check failed.');
        }

        $runId = $runId ?: substr(bin2hex(random_bytes(4)), 0, 8);
        $pass = 'QaTestPass!2026#';
        $createdIds = [];

        $createUser = static function (string $login, string $role, array $caps = []) use ($pass, $runId, &$createdIds): int {
            $email = $login . '@qa-test.cnm.local';
            $uid = wp_create_user($login, $pass, $email);
            if (is_wp_error($uid) || (int) $uid <= 0) {
                throw new RuntimeException('Failed creating disposable user ' . $login . ': ' . (is_wp_error($uid) ? $uid->get_error_message() : 'unknown'));
            }
            $uid = (int) $uid;
            $u = new WP_User($uid);
            $u->set_role($role);
            foreach ($caps as $cap) {
                $u->add_cap($cap, true);
            }
            update_user_meta($uid, 'cnm_qa_disposable_run', $runId);
            update_user_meta($uid, 'cnm_qa_disposable', '1');
            $createdIds[] = $uid;
            return $uid;
        };

        // 1. Primary Student (onboarded JEE + all 5R entitlements)
        $studentId = $createUser("cnm_qa_{$runId}_stu", 'student');
        update_user_meta($studentId, 'cnm_onboarding_completed', 1);
        update_user_meta($studentId, 'cnm_target_exam', 'JEE');
        update_user_meta($studentId, 'cnm_student_class', '12');

        if (class_exists('\\CNM\\Dashboard\\Database\\EntitlementRepository')) {
            $entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
            foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $prod) {
                $entRepo->grantEntitlement($studentId, $prod, ['source' => 'qa_disposable', 'is_unlimited' => true]);
            }
        }

        // 2. Parent with 0 children
        $parent0Id = $createUser("cnm_qa_{$runId}_par0", 'parent');

        // 3. Parent with 2 linked disposable children (1 JEE, 1 NEET)
        $parent2Id = $createUser("cnm_qa_{$runId}_par2", 'parent');
        $child1Id = $createUser("cnm_qa_{$runId}_ch1", 'student');
        update_user_meta($child1Id, 'cnm_onboarding_completed', 1);
        update_user_meta($child1Id, 'cnm_target_exam', 'JEE');
        $child2Id = $createUser("cnm_qa_{$runId}_ch2", 'student');
        update_user_meta($child2Id, 'cnm_onboarding_completed', 1);
        update_user_meta($child2Id, 'cnm_target_exam', 'NEET');

        $mapTable = $p . 'cnm_parent_student_mappings';
        $now = gmdate('Y-m-d H:i:s');
        foreach ([$child1Id, $child2Id] as $idx => $cid) {
            $wpdb->insert(
                $mapTable,
                [
                    'parent_id'         => $parent2Id,
                    'student_id'        => $cid,
                    'relationship_type' => 'parent',
                    'created_at'        => $now,
                    'share_token'       => 'qa_' . $runId . '_' . ($idx + 1) . '_' . bin2hex(random_bytes(8)),
                ],
                ['%d', '%d', '%s', '%s', '%s']
            );
        }

        // 4. Staff accounts per role
        $adminId      = $createUser("cnm_qa_{$runId}_admin", 'administrator');
        $mentorId     = $createUser("cnm_qa_{$runId}_mentor", 'mentor', ['cnm_mentor', 'manage_cnm_mentoring']);
        $tutorId      = $createUser("cnm_qa_{$runId}_tutor", 'cnm_tutor', ['manage_cnm_doubts', 'cnm_respond_doubts']);
        $crmStaffId   = $createUser("cnm_qa_{$runId}_crm", 'editor', ['manage_cnm_crm']);
        $doubtStaffId = $createUser("cnm_qa_{$runId}_doubt", 'editor', ['manage_cnm_doubts']);

        return [
            'run_id'  => $runId,
            'user_ids' => $createdIds,
            'accounts' => [
                'student' => [
                    'user_id'  => $studentId,
                    'username' => "cnm_qa_{$runId}_stu",
                    'role'     => 'student',
                    'cookie'   => cnm_qa_make_cookie($studentId),
                ],
                'parent_0' => [
                    'user_id'      => $parent0Id,
                    'username'     => "cnm_qa_{$runId}_par0",
                    'role'         => 'parent',
                    'children_ids' => [],
                    'cookie'       => cnm_qa_make_cookie($parent0Id),
                ],
                'parent_2' => [
                    'user_id'      => $parent2Id,
                    'username'     => "cnm_qa_{$runId}_par2",
                    'role'         => 'parent',
                    'children_ids' => [$child1Id, $child2Id],
                    'cookie'       => cnm_qa_make_cookie($parent2Id),
                ],
                'staff' => [
                    'admin' => [
                        'user_id'  => $adminId,
                        'username' => "cnm_qa_{$runId}_admin",
                        'role'     => 'administrator',
                        'cookie'   => cnm_qa_make_cookie($adminId),
                    ],
                    'mentor' => [
                        'user_id'  => $mentorId,
                        'username' => "cnm_qa_{$runId}_mentor",
                        'role'     => 'mentor',
                        'cookie'   => cnm_qa_make_cookie($mentorId),
                    ],
                    'tutor' => [
                        'user_id'  => $tutorId,
                        'username' => "cnm_qa_{$runId}_tutor",
                        'role'     => 'cnm_tutor',
                        'cookie'   => cnm_qa_make_cookie($tutorId),
                    ],
                    'crm_staff' => [
                        'user_id'  => $crmStaffId,
                        'username' => "cnm_qa_{$runId}_crm",
                        'role'     => 'editor+manage_cnm_crm',
                        'cookie'   => cnm_qa_make_cookie($crmStaffId),
                    ],
                    'doubt_staff' => [
                        'user_id'  => $doubtStaffId,
                        'username' => "cnm_qa_{$runId}_doubt",
                        'role'     => 'editor+manage_cnm_doubts',
                        'cookie'   => cnm_qa_make_cookie($doubtStaffId),
                    ],
                ],
            ],
        ];
    }
}

if (!function_exists('cnm_qa_cleanup_disposable_accounts')) {
    /**
     * @return array<string,mixed>
     */
    function cnm_qa_cleanup_disposable_accounts(?string $runId = null): array {
        global $wpdb;
        $p = $wpdb->prefix;

        if ($runId !== null && $runId !== '') {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_qa_disposable_run' AND meta_value = %s",
                $runId
            ));
        } else {
            $ids = $wpdb->get_col(
                "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_qa_disposable' AND meta_value = '1'"
            );
        }

        // Strict guard: never touch protected student IDs (< 200 or 95/96)
        $cleanIds = [];
        foreach ($ids as $rawId) {
            $uid = (int) $rawId;
            if ($uid > 200 && $uid !== 95 && $uid !== 96) {
                $cleanIds[] = $uid;
            }
        }
        $cleanIds = array_values(array_unique($cleanIds));

        if (!empty($cleanIds)) {
            $inList = implode(',', array_map('intval', $cleanIds));
            $wpdb->query("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id IN ({$inList}) OR student_id IN ({$inList})");
            $wpdb->query("DELETE FROM {$p}cnm_entitlements WHERE student_id IN ({$inList})");
            $wpdb->query("DELETE FROM {$p}cnm_universal_tool_states WHERE student_id IN ({$inList})");
            foreach ($cleanIds as $uid) {
                wp_delete_user($uid);
            }
        }

        $inv = cnm_qa_verify_invariants($wpdb);
        return [
            'cleaned_user_count' => count($cleanIds),
            'cleaned_user_ids'   => $cleanIds,
            'invariants_ok'      => $inv['ok'],
            'invariants'         => $inv['checks'],
        ];
    }
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $args = $argv ?? [];
    $asJson = in_array('--json', $args, true);
    $doCleanup = in_array('--cleanup', $args, true);
    $runId = null;
    foreach ($args as $a) {
        if (str_starts_with($a, '--run-id=')) {
            $runId = substr($a, 9);
        }
    }

    if ($doCleanup) {
        $res = cnm_qa_cleanup_disposable_accounts($runId);
        if ($asJson) {
            echo json_encode($res, JSON_PRETTY_PRINT) . PHP_EOL;
        } else {
            echo "Cleaned {$res['cleaned_user_count']} disposable QA account(s). Invariants OK: " . ($res['invariants_ok'] ? 'YES' : 'NO') . PHP_EOL;
        }
        exit($res['invariants_ok'] ? 0 : 1);
    }

    $res = cnm_qa_create_disposable_accounts($runId);
    if ($asJson) {
        echo json_encode($res, JSON_PRETTY_PRINT) . PHP_EOL;
    } else {
        echo "Created disposable QA accounts (run_id={$res['run_id']}): " . count($res['user_ids']) . " users\n";
        echo "  student   : ID #{$res['accounts']['student']['user_id']}\n";
        echo "  parent_0  : ID #{$res['accounts']['parent_0']['user_id']}\n";
        echo "  parent_2  : ID #{$res['accounts']['parent_2']['user_id']} (children: " . implode(',', $res['accounts']['parent_2']['children_ids']) . ")\n";
        foreach ($res['accounts']['staff'] as $k => $s) {
            echo "  staff_{$k} : ID #{$s['user_id']} ({$s['role']})\n";
        }
    }
    exit(0);
}
