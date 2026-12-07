<?php
declare(strict_types=1);

/**
 * REWIRE Slice 7 Backend Integration Test Suite
 * (Circle of Control, Reset Routine, Study Pattern Bugs, Mentor Snapshot Sharing)
 *
 * Verifies:
 * 1. Pre/post protected historical invariants (Student 96/95/4657, founder review rows)
 * 2. Entitlement + role privacy (401 anon, 403 unentitled, 403 parent incl. ?student_id=, 403 mentor on private routes)
 * 3. Circle of Control worksheet (sanitization, replay-before-hash, payload-mismatch 409, stale revision 409)
 * 4. Study-pattern bug tracker (validation, status updates, 404, idempotent replay)
 * 5. Pauseable reset sessions (pause/resume/finish, no coercive copy)
 * 6. Mentor snapshot sharing (assigned mentor only, section allowlist, revision guard, immutable copy,
 *    reassignment revokes visibility, revoke, zero leakage of action ids/ledger/hashes)
 * 7. Editorial copy safety scan of all Slice 7 files
 * 8. Fixture cleanup with zero leftovers
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\Rewire\RewireContractsController;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rewire\RewireContractsRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rewire\RewireContractsService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice7(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function rw7Call(RewireContractsController $c, string $method, string $verb, string $path, array $body = [], array $params = []): array {
    $req = new \WP_REST_Request($verb, '/wp-json/cnm-dashboard/v1/rewire/' . $path);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    if ($verb === 'POST') {
        $req->set_header('Content-Type', 'application/json');
        $req->set_body((string) json_encode($body));
    }
    $res = $c->$method($req);
    return ['status' => $res->get_status(), 'body' => $res->get_data()];
}

echo "\n====================================================================\n";
echo "  REWIRE SLICE 7 (CONTRACTS, RESET, BUGS & MENTOR SHARE) BACKEND SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Pre-Run Invariants
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$s4657Before    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice7($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
assertSlice7($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
assertSlice7(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
assertSlice7($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting.\n");
    exit(1);
}

$uid        = substr(md5(uniqid('rewire_s7_', true)), 0, 8);
$entRepo    = new EntitlementRepository();
$repo       = new RewireContractsRepository();
$authz      = function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null;
$service    = new RewireContractsService($repo, $entRepo, $authz);
$controller = new RewireContractsController($service, $authz);

// Purge orphan fixtures from interrupted runs (never touches protected students).
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rw7_%'");
foreach ($orphanUsers as $orphanId) {
    $orphanId = (int) $orphanId;
    if (in_array($orphanId, [95, 96, 4657], true)) {
        continue;
    }
    $repo->deleteStateForStudent($orphanId);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $orphanId], ['%d']);
    wp_delete_user($orphanId);
}
$wpdb->query("DELETE FROM {$p}cnm_entitlements WHERE source IN ('s7_test')");
$wpdb->query("DELETE FROM {$p}cnm_entitlement_audit_log WHERE product_code = 'rewire' AND student_id NOT IN (SELECT ID FROM {$p}users)");

$createdUserIds = [];
$marker = 'SECRETMARK' . $uid;

try {
    // -------------------------------------------------------------------------
    // 2. Seed fixtures
    // -------------------------------------------------------------------------
    echo "\n--- 2. Seed Disposable Users ---\n";
    $mk = function (string $slug, string $role) use ($uid, &$createdUserIds): int {
        $id = wp_create_user("rw7_{$slug}_{$uid}", 'Pass123!@#', "rw7_{$slug}_{$uid}@test.local");
        (new \WP_User($id))->set_role($role);
        $createdUserIds[] = $id;
        return (int) $id;
    };

    $studentA = $mk('a', 'student');
    $studentB = $mk('b', 'student');
    $studentC = $mk('c', 'student'); // unentitled
    $parentP  = $mk('p', 'parent');
    $mentorM  = $mk('m', 'mentor');
    $mentorN  = $mk('n', 'mentor');

    $entRepo->grantEntitlement($studentA, 'rewire', ['source' => 's7_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentB, 'rewire', ['source' => 's7_test', 'is_unlimited' => true]);
    update_user_meta($parentP, 'cnm_parent_child_ids', [$studentA]);
    update_user_meta($studentA, 'cnm_student_parent_id', $parentP);

    assertSlice7($studentA > 0 && $parentP > 0 && $mentorM > 0 && $mentorN > 0, 'Seeded students, parent and two mentors');

    // -------------------------------------------------------------------------
    // 3. Authentication & privacy gates
    // -------------------------------------------------------------------------
    echo "\n--- 3. Authentication & Privacy Gates ---\n";

    wp_set_current_user(0);
    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    assertSlice7($r['status'] === 401, 'Anonymous GET /contracts returns 401');

    wp_set_current_user($studentC);
    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    assertSlice7($r['status'] === 403, 'Unentitled student returns 403');

    wp_set_current_user($studentB);
    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts', [], ['student_id' => $studentA]);
    assertSlice7($r['status'] === 403, 'Cross-student read returns 403');

    // Seed a marker through student A so leakage checks are meaningful.
    wp_set_current_user($studentA);
    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    assertSlice7($r['status'] === 200, 'Student A can read own contracts payload');
    $rev = (int) ($r['body']['data']['revision'] ?? 0);
    assertSlice7($rev >= 1, "Initial revision is {$rev}");

    $r = rw7Call($controller, 'saveCircleOfControl', 'POST', 'circle-of-control', [
        'action_id' => "coc1_{$uid}",
        'expected_revision' => $rev,
        'worries' => [
            ['text' => "Exam pressure {$marker}", 'bucket' => 'influence', 'next_step' => 'Do 20 minutes of past papers'],
            ['text' => 'Other people marks', 'bucket' => 'not-a-bucket', 'next_step' => ''],
            ['text' => '   ', 'bucket' => 'control'],
        ],
        'reflection' => "Focus on revision {$marker}",
    ]);
    assertSlice7($r['status'] === 200, 'Circle of Control saved (200)');
    $saved = $r['body']['data']['circle_of_control'] ?? [];
    assertSlice7(count($saved['worries'] ?? []) === 2, 'Blank worry dropped, two worries kept');
    assertSlice7(($saved['worries'][1]['bucket'] ?? '') === 'control', 'Invalid bucket coerced to control');
    assertSlice7(($saved['worries'][0]['bucket'] ?? '') === 'influence', 'Valid bucket preserved');
    $rev1 = (int) ($r['body']['data']['revision'] ?? 0);
    assertSlice7($rev1 === $rev + 1, 'Revision incremented monotonically');

    // Parent, mentor: every private route is 403 and JSON never contains the marker.
    wp_set_current_user($parentP);
    $leak = [];
    $leak[] = rw7Call($controller, 'getContracts', 'GET', 'contracts', [], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    $leak[] = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares', [], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'addStudyBug', 'POST', 'study-bugs', ['pattern' => 'x', 'action_id' => "pb_{$uid}"], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'saveCircleOfControl', 'POST', 'circle-of-control', ['worries' => [], 'action_id' => "pc_{$uid}"], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'saveResetSession', 'POST', 'reset-session', ['status' => 'paused', 'action_id' => "pr_{$uid}"], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['sections' => ['study_bugs'], 'action_id' => "ps_{$uid}", 'expected_revision' => $rev1], ['student_id' => $studentA]);
    $allParent403 = true;
    foreach ($leak as $x) {
        if ($x['status'] !== 403) {
            $allParent403 = false;
        }
    }
    assertSlice7($allParent403, 'Parent gets 403 on every Slice 7 route (read, write, share) including ?student_id=');
    $parentJson = json_encode($leak);
    assertSlice7(strpos((string) $parentJson, $marker) === false, 'Parent responses contain zero private marker text');
    assertSlice7(strpos((string) $parentJson, 'action_ledger') === false && strpos((string) $parentJson, 'action_receipts') === false, 'Parent responses contain no action ledger / receipts');

    wp_set_current_user($mentorN);
    $leak = [];
    $leak[] = rw7Call($controller, 'getContracts', 'GET', 'contracts', [], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'addStudyBug', 'POST', 'study-bugs', ['pattern' => 'x', 'action_id' => "mb_{$uid}"], ['student_id' => $studentA]);
    $leak[] = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['sections' => ['study_bugs'], 'action_id' => "ms_{$uid}", 'expected_revision' => $rev1], ['student_id' => $studentA]);
    $allMentor403 = true;
    foreach ($leak as $x) {
        if ($x['status'] !== 403) {
            $allMentor403 = false;
        }
    }
    assertSlice7($allMentor403, 'Unassigned mentor gets 403 on private routes and cannot share on behalf of a student');
    assertSlice7(strpos((string) json_encode($leak), $marker) === false, 'Mentor private-route responses contain zero marker text');

    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares', [], ['student_id' => $studentA]);
    assertSlice7($r['status'] === 200 && ($r['body']['data']['view'] ?? '') === 'mentor' && count($r['body']['data']['shares'] ?? []) === 0, 'Unshared mentor sees an empty mentor view (no data)');
    assertSlice7(strpos((string) json_encode($r), $marker) === false, 'Unshared mentor JSON has zero marker text');

    // -------------------------------------------------------------------------
    // 4. Circle of Control idempotency & conflicts
    // -------------------------------------------------------------------------
    echo "\n--- 4. Circle of Control Idempotency & Conflicts ---\n";
    wp_set_current_user($studentA);

    $samePayload = [
        'action_id' => "coc1_{$uid}",
        'expected_revision' => $rev, // stale now, but replay must win before revision check
        'worries' => [
            ['text' => "Exam pressure {$marker}", 'bucket' => 'influence', 'next_step' => 'Do 20 minutes of past papers'],
            ['text' => 'Other people marks', 'bucket' => 'not-a-bucket', 'next_step' => ''],
            ['text' => '   ', 'bucket' => 'control'],
        ],
        'reflection' => "Focus on revision {$marker}",
    ];
    $r = rw7Call($controller, 'saveCircleOfControl', 'POST', 'circle-of-control', $samePayload);
    assertSlice7($r['status'] === 200 && !empty($r['body']['idempotent_replay']), 'Replaying the same action_id returns idempotent replay (replay wins before stale revision check)');
    assertSlice7((int) ($r['body']['data']['revision'] ?? 0) === $rev1, 'Replay does not bump revision');

    $altered = $samePayload;
    $altered['reflection'] = 'A different reflection';
    $r = rw7Call($controller, 'saveCircleOfControl', 'POST', 'circle-of-control', $altered);
    assertSlice7($r['status'] === 409, 'Same action_id with different payload returns 409');

    $r = rw7Call($controller, 'saveCircleOfControl', 'POST', 'circle-of-control', [
        'action_id' => "coc2_{$uid}",
        'expected_revision' => $rev, // stale
        'worries' => [['text' => 'Stale write', 'bucket' => 'control']],
    ]);
    assertSlice7($r['status'] === 409, 'Stale expected_revision returns 409 (stale-tab conflict)');

    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    $texts = array_column($r['body']['data']['circle_of_control']['worries'] ?? [], 'text');
    assertSlice7(!in_array('Stale write', $texts, true), 'Stale write was not persisted');

    // -------------------------------------------------------------------------
    // 5. Study-pattern bug tracker
    // -------------------------------------------------------------------------
    echo "\n--- 5. Study Pattern Bug Tracker ---\n";
    $cur = (int) ($r['body']['data']['revision'] ?? 0);

    $r = rw7Call($controller, 'addStudyBug', 'POST', 'study-bugs', ['action_id' => "bug0_{$uid}", 'pattern' => '  ']);
    assertSlice7($r['status'] === 400, 'Empty pattern rejected (400)');

    $bugReq = [
        'action_id' => "bug1_{$uid}",
        'expected_revision' => $cur,
        'pattern' => 'I open my phone after a hard question',
        'trigger' => 'Stuck for 5 minutes',
        'workaround' => 'Write the next step first, then take a short walk',
    ];
    $r = rw7Call($controller, 'addStudyBug', 'POST', 'study-bugs', $bugReq);
    assertSlice7($r['status'] === 201, 'Bug added (201)');
    $bugId = (string) ($r['body']['data']['bug']['bug_id'] ?? '');
    assertSlice7($bugId !== '' && ($r['body']['data']['bug']['status'] ?? '') === 'open', 'Bug has durable bug_id and starts open');

    $r = rw7Call($controller, 'addStudyBug', 'POST', 'study-bugs', $bugReq);
    assertSlice7(!empty($r['body']['idempotent_replay']) && ($r['body']['data']['bug']['bug_id'] ?? '') === $bugId, 'Bug replay returns same bug without duplicating');

    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    assertSlice7(count($r['body']['data']['study_bugs'] ?? []) === 1, 'Exactly one bug persisted after replay');
    $cur = (int) ($r['body']['data']['revision'] ?? 0);

    $r = rw7Call($controller, 'updateStudyBugStatus', 'POST', 'study-bugs/status', ['action_id' => "bugs1_{$uid}", 'expected_revision' => $cur, 'bug_id' => $bugId, 'status' => 'watching']);
    assertSlice7($r['status'] === 200 && ($r['body']['data']['bug']['status'] ?? '') === 'watching', 'Bug status updated to watching');

    $r = rw7Call($controller, 'updateStudyBugStatus', 'POST', 'study-bugs/status', ['action_id' => "bugs1_{$uid}", 'bug_id' => $bugId, 'status' => 'watching']);
    assertSlice7(!empty($r['body']['idempotent_replay']), 'Status replay is idempotent');

    $r = rw7Call($controller, 'updateStudyBugStatus', 'POST', 'study-bugs/status', ['action_id' => "bugs2_{$uid}", 'bug_id' => 'bug_missing', 'status' => 'resolved']);
    assertSlice7($r['status'] === 404, 'Unknown bug returns 404');

    $r = rw7Call($controller, 'updateStudyBugStatus', 'POST', 'study-bugs/status', ['action_id' => "bugs3_{$uid}", 'bug_id' => $bugId, 'status' => 'bogus']);
    assertSlice7(($r['body']['data']['bug']['status'] ?? '') === 'open', 'Invalid status coerced to open');

    // -------------------------------------------------------------------------
    // 6. Pauseable reset sessions
    // -------------------------------------------------------------------------
    echo "\n--- 6. Pauseable Reset Sessions ---\n";
    $r = rw7Call($controller, 'saveResetSession', 'POST', 'reset-session', [
        'action_id' => "rs1_{$uid}",
        'status' => 'in_progress',
        'current_step' => 'r2',
        'completed_steps' => ['r1', 'bogus', 'r1'],
        'note' => 'One thing I control: my next question',
    ]);
    assertSlice7($r['status'] === 200, 'Reset session started');
    $sessionId = (string) ($r['body']['data']['session']['session_id'] ?? '');
    assertSlice7($sessionId !== '' && ($r['body']['data']['session']['completed_steps'] ?? []) === ['r1'], 'Unknown/duplicate step ids dropped');

    $r = rw7Call($controller, 'saveResetSession', 'POST', 'reset-session', [
        'action_id' => "rs2_{$uid}",
        'session_id' => $sessionId,
        'status' => 'paused',
        'current_step' => 'r3',
        'completed_steps' => ['r1', 'r2'],
    ]);
    assertSlice7(($r['body']['data']['session']['status'] ?? '') === 'paused' && ($r['body']['data']['session']['session_id'] ?? '') === $sessionId, 'Session paused in place (same session id)');

    $r = rw7Call($controller, 'saveResetSession', 'POST', 'reset-session', [
        'action_id' => "rs3_{$uid}",
        'session_id' => $sessionId,
        'status' => 'completed',
        'completed_steps' => ['r1', 'r2', 'r3', 'r4', 'r5'],
    ]);
    assertSlice7(($r['body']['data']['session']['status'] ?? '') === 'completed', 'Session finished');

    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts');
    assertSlice7(count($r['body']['data']['reset_events'] ?? []) === 1, 'Resumed session reused one event (no duplicates)');
    assertSlice7(count($r['body']['data']['reset_protocol']['steps'] ?? []) === 5, 'Protocol exposes five optional steps');
    $cur = (int) ($r['body']['data']['revision'] ?? 0);

    // -------------------------------------------------------------------------
    // 7. Mentor snapshot sharing
    // -------------------------------------------------------------------------
    echo "\n--- 7. Mentor Snapshot Sharing ---\n";

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh0_{$uid}", 'expected_revision' => $cur, 'sections' => ['study_bugs']]);
    assertSlice7($r['status'] === 422, 'Sharing with no assigned mentor returns 422');

    update_user_meta($studentA, 'cnm_assigned_mentor_id', $mentorM);

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['expected_revision' => $cur, 'sections' => ['study_bugs']]);
    assertSlice7($r['status'] === 400, 'Share without action_id returns 400');

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh1_{$uid}", 'expected_revision' => $cur, 'sections' => ['inner_script']]);
    assertSlice7($r['status'] === 422, 'Deep reflection sections (inner_script) cannot be shared (422)');
    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh1b_{$uid}", 'expected_revision' => $cur, 'sections' => ['critic_logs']]);
    assertSlice7($r['status'] === 422, 'Inner Critic Log cannot be shared (422)');

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh2_{$uid}", 'expected_revision' => $cur, 'sections' => []]);
    assertSlice7($r['status'] === 422, 'Empty section list returns 422');

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh3_{$uid}", 'sections' => ['study_bugs']]);
    assertSlice7($r['status'] === 400, 'Share without expected_revision returns 400');

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh4_{$uid}", 'expected_revision' => $cur - 1, 'sections' => ['study_bugs']]);
    assertSlice7($r['status'] === 409, 'Share with stale revision returns 409');

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', ['action_id' => "sh5_{$uid}", 'expected_revision' => $cur, 'sections' => ['study_bugs'], 'mentor_id' => $mentorN]);
    assertSlice7($r['status'] === 403, 'Cannot share with a mentor who is not assigned (403)');

    $shareReq = [
        'action_id' => "share_ok_{$uid}",
        'expected_revision' => $cur,
        'sections' => ['study_bugs', 'circle_of_control', 'mvd'],
        'student_note' => 'Please look at my patterns',
    ];
    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', $shareReq);
    assertSlice7($r['status'] === 201, 'Share created (201)');
    $snapUid = (string) ($r['body']['data']['snapshot_uid'] ?? '');
    $snap    = $r['body']['data']['snapshot'] ?? [];
    assertSlice7($snapUid !== '' && ($r['body']['data']['share_version'] ?? 0) === 1, 'Snapshot has uid and share_version 1');
    assertSlice7(!array_key_exists('notes', $snap['sections']['mvd'] ?? []), 'Private MVD notes excluded from snapshot');
    assertSlice7(count($snap['sections']['study_bugs'] ?? []) === 1, 'Snapshot contains the chosen section content');
    $shareRevision = (int) ($r['body']['data']['revision'] ?? 0);
    assertSlice7($shareRevision === $cur + 1, 'Sharing bumps workspace revision');

    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', $shareReq);
    assertSlice7($r['status'] === 200 && !empty($r['body']['idempotent_replay']) && ($r['body']['data']['snapshot_uid'] ?? '') === $snapUid, 'Share replay returns same snapshot (no duplicate)');
    $rows = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_rewire_mentor_snapshots WHERE student_id = %d", $studentA));
    assertSlice7($rows === 1, 'Exactly one snapshot row after replay');

    $mismatch = $shareReq;
    $mismatch['sections'] = ['study_bugs'];
    $r = rw7Call($controller, 'shareWithMentor', 'POST', 'mentor-share', $mismatch);
    assertSlice7($r['status'] === 409, 'Share replay with altered payload returns 409');

    // Later private edits must never mutate the frozen snapshot.
    $r = rw7Call($controller, 'addStudyBug', 'POST', 'study-bugs', ['action_id' => "bug_late_{$uid}", 'expected_revision' => $shareRevision, 'pattern' => 'LATE PRIVATE BUG ' . $marker]);
    assertSlice7($r['status'] === 201, 'Student adds a private bug after sharing');
    $r = rw7Call($controller, 'saveCircleOfControl', 'POST', 'circle-of-control', ['action_id' => "coc_late_{$uid}", 'worries' => [['text' => 'LATE EDIT ' . $marker, 'bucket' => 'control']], 'reflection' => 'changed']);
    assertSlice7($r['status'] === 200, 'Student edits worksheet after sharing');

    $rowAfter = $wpdb->get_row($wpdb->prepare("SELECT snapshot_json FROM {$p}cnm_rewire_mentor_snapshots WHERE snapshot_uid = %s", $snapUid), ARRAY_A);
    assertSlice7(strpos((string) ($rowAfter['snapshot_json'] ?? ''), 'LATE') === false, 'Stored snapshot_json is unchanged by later private edits');

    // Mentor M (assigned + shared) sees the frozen copy only.
    wp_set_current_user($mentorM);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares');
    $mShares = $r['body']['data']['shares'] ?? [];
    assertSlice7($r['status'] === 200 && ($r['body']['data']['view'] ?? '') === 'mentor' && count($mShares) === 1, 'Assigned mentor sees exactly the one shared snapshot');
    $mJson = (string) json_encode($r);
    assertSlice7(strpos($mJson, 'LATE') === false, 'Mentor view contains none of the later private edits');
    assertSlice7(strpos($mJson, 'action_id') === false && strpos($mJson, 'payload_hash') === false && strpos($mJson, 'action_ledger') === false && strpos($mJson, 'action_receipts') === false, 'Mentor view has zero action ids / hashes / ledger / receipts');
    assertSlice7(strpos($mJson, 'inner_script') === false && strpos($mJson, 'critic_logs') === false && strpos($mJson, 'self_definition') === false, 'Mentor view has no deep-reflection sections');
    assertSlice7(($mShares[0]['student_id'] ?? 0) === $studentA, 'Mentor view identifies the student');

    $r = rw7Call($controller, 'getContracts', 'GET', 'contracts', [], ['student_id' => $studentA]);
    assertSlice7($r['status'] === 403, 'Shared mentor still gets 403 on the private contracts payload');

    // Unassigned mentor N sees nothing.
    wp_set_current_user($mentorN);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares');
    assertSlice7(count($r['body']['data']['shares'] ?? []) === 0, 'Unassigned mentor sees zero shares');

    // Parent cannot read shares.
    wp_set_current_user($parentP);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares', [], ['student_id' => $studentA]);
    assertSlice7($r['status'] === 403, 'Parent cannot read mentor shares (403)');

    // Reassignment revokes mentor visibility.
    update_user_meta($studentA, 'cnm_assigned_mentor_id', $mentorN);
    wp_set_current_user($mentorM);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares');
    assertSlice7(count($r['body']['data']['shares'] ?? []) === 0, 'Reassigned-away mentor immediately loses access');
    wp_set_current_user($mentorN);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares');
    assertSlice7(count($r['body']['data']['shares'] ?? []) === 0, 'New mentor does not inherit shares made to the previous mentor');
    update_user_meta($studentA, 'cnm_assigned_mentor_id', $mentorM);

    // Student owner view + revoke.
    wp_set_current_user($studentA);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares');
    assertSlice7(($r['body']['data']['view'] ?? '') === 'student' && count($r['body']['data']['shares'] ?? []) === 1, 'Student sees own shared snapshot list');

    $cur = (int) rw7Call($controller, 'getContracts', 'GET', 'contracts')['body']['data']['revision'];
    $revokeReq = ['action_id' => "revoke1_{$uid}", 'expected_revision' => $cur, 'snapshot_uid' => $snapUid];
    $r = rw7Call($controller, 'revokeMentorShare', 'POST', 'mentor-share/revoke', $revokeReq);
    assertSlice7($r['status'] === 200 && ($r['body']['data']['status'] ?? '') === 'revoked', 'Student revokes sharing');
    $r = rw7Call($controller, 'revokeMentorShare', 'POST', 'mentor-share/revoke', $revokeReq);
    assertSlice7(!empty($r['body']['idempotent_replay']), 'Revoke replay is idempotent');
    $r = rw7Call($controller, 'revokeMentorShare', 'POST', 'mentor-share/revoke', ['action_id' => "revoke2_{$uid}", 'snapshot_uid' => 'snap_missing']);
    assertSlice7($r['status'] === 404, 'Revoking an unknown snapshot returns 404');

    wp_set_current_user($mentorM);
    $r = rw7Call($controller, 'getMentorShares', 'GET', 'mentor-shares');
    assertSlice7(count($r['body']['data']['shares'] ?? []) === 0, 'Revoked snapshot disappears from mentor view');

    $rowRevoked = $wpdb->get_row($wpdb->prepare("SELECT status, snapshot_json FROM {$p}cnm_rewire_mentor_snapshots WHERE snapshot_uid = %s", $snapUid), ARRAY_A);
    assertSlice7(($rowRevoked['status'] ?? '') === 'revoked' && strpos((string) ($rowRevoked['snapshot_json'] ?? ''), 'study_bugs') !== false, 'Revocation only changed status; snapshot content untouched');

    // -------------------------------------------------------------------------
    // 8. Editorial copy safety
    // -------------------------------------------------------------------------
    echo "\n--- 8. Editorial Copy Safety ---\n";
    $base = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/';
    $files = [
        'app/Services/Rewire/RewireContractsService.php',
        'app/Database/Rewire/RewireContractsRepository.php',
        'app/Controllers/Rewire/RewireContractsController.php',
        'templates/rewire/contracts.php',
        'templates/rewire/reset.php',
        'templates/rewire/_slice7-js.php',
    ];
    $banned = '/\b(clinical\w*|medical\w*|diagnos\w*|therap\w*|neuroscien\w*|brain cycle|90[- ]?minute|guaranteed (rank|selection)|disorder|depress\w*|streak\w*)\b/i';
    $coercive = '/\b(you failed|you must|lazy|pathetic|no excuses|don\'t break)\b/i';
    $bad = [];
    foreach ($files as $f) {
        $src = (string) file_get_contents($base . $f);
        if (preg_match($banned, $src, $m) || preg_match($coercive, $src, $m)) {
            $bad[] = $f . ' => ' . $m[0];
        }
    }
    assertSlice7($bad === [], 'No clinical, medical, therapy, 90-minute cycle, guaranteed-rank, streak or guilt language in Slice 7 files' . ($bad ? ' (found: ' . implode('; ', $bad) . ')' : ''));

    // -------------------------------------------------------------------------
    // 9. Protected record guard
    // -------------------------------------------------------------------------
    echo "\n--- 9. Protected Record Guard ---\n";
    $threw = false;
    try {
        $repo->deleteStateForStudent(4657);
    } catch (\Throwable $e) {
        $threw = true;
    }
    assertSlice7($threw, 'deleteStateForStudent refuses protected student 4657');
} catch (\Throwable $e) {
    echo "  [ERROR] Uncaught exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    wp_set_current_user(0);
    echo "\n--- 10. Clean Up Disposable Fixtures ---\n";

    foreach ($createdUserIds as $uId) {
        $repo->deleteStateForStudent($uId);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $uId], ['%d']);
        delete_user_meta($uId, 'cnm_assigned_mentor_id');
        wp_delete_user($uId);
        echo "  [CLEANUP] Deleted disposable test user {$uId}\n";
    }

    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rw7_%'");
    $remainingEnts  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE source = 's7_test'");
    assertSlice7($remainingUsers === 0, 'Zero leftover test users in wp_users');
    assertSlice7($remainingEnts === 0, 'Zero leftover test entitlements');

    if (!empty($createdUserIds)) {
        $uList = implode(',', array_map('intval', $createdUserIds));
        foreach ([
            'cnm_universal_tool_states', 'cnm_universal_tool_history', 'cnm_rewire_entries',
            'cnm_rewire_mentor_snapshots', 'cnm_entitlements', 'cnm_entitlement_audit_log',
        ] as $tbl) {
            $n = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}{$tbl} WHERE student_id IN ({$uList})");
            assertSlice7($n === 0, "Zero leftover fixture rows in {$tbl}");
        }
    }

    echo "\n--- 11. Post-Run Database Invariants ---\n";
    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $s4657After    = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 4657");
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertSlice7($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
    assertSlice7($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
    assertSlice7(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
    assertSlice7($s4657After === $s4657Before, 'Post-check: Historical student 4657 rows unchanged');
    assertSlice7($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n\n";

exit($failed > 0 ? 1 : 0);
