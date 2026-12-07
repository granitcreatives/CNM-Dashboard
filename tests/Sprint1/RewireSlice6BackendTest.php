<?php
declare(strict_types=1);

/**
 * REWIRE Slice 6 Backend Integration Test Suite
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants (Student 96, Student 95, Founder rows)
 * 2. Entitlement verification (401 unauthenticated, 403 unentitled student)
 * 3. Cross-student access prohibition (403 forbidden)
 * 4. Strict parent privacy isolation (403 on writes, private reflections blocked for parents)
 * 5. Unshared mentor privacy isolation (403 forbidden on private reflections)
 * 6. Stale-tab conflict detection (409 Conflict on mismatched expected_revision)
 * 7. Idempotent action_id replay (cached receipts returned without duplicate record creation)
 * 8. Zero-leakage defense-in-depth redaction helper
 * 9. Minimum Viable Day (MVD) configuration, toggle, and component tracking (no coercive streaks/guilt)
 * 10. Inner Study Script (EN / Hinglish) reflection saving and retrieval
 * 11. Self-Definition Statement (Old Script lie, 3 Pillars, Winner's Mantra)
 * 12. Inner Critic Externalization Log (naming, triggers, phrases, reframes, empty phrase rejection)
 * 13. Learning Ledger (error types A/B/C/D, root cause, corrective action, review status)
 * 14. Daily Win Log (effort, discipline, learning, persistence proof)
 * 15. Zero leftover disposable test fixtures
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\Rewire\RewireWorkspaceController;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rewire\RewireWorkspaceRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rewire\RewireWorkspaceService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSlice6(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "\n====================================================================\n";
echo "  REWIRE SLICE 6 (MINDSET WORKSPACE & LOGS) BACKEND SUITE\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Pre-Run Database Invariants Check
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";

$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertSlice6($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
assertSlice6($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
assertSlice6(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
assertSlice6($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting.\n");
    exit(1);
}

$uid = substr(md5(uniqid('rewire_s6_', true)), 0, 8);
$entRepo    = new EntitlementRepository();
$repo       = new RewireWorkspaceRepository();
$authz      = function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null;
$service    = new RewireWorkspaceService($repo, $entRepo, $authz);
$controller = new RewireWorkspaceController($service, $authz);

// Purge any orphan test fixtures from previous interrupted runs
$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'rw_%'");
foreach ($orphanUsers as $orphanId) {
    $orphanId = (int) $orphanId;
    $repo->deleteStateForStudent($orphanId);
    $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $orphanId], ['%d']);
    $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $orphanId], ['%d']);
    wp_delete_user($orphanId);
}
$wpdb->query("DELETE FROM {$p}cnm_entitlements WHERE source IN ('slice6_test', 's6_test', 'slice6_browser_test')");
$wpdb->query("DELETE FROM {$p}cnm_entitlement_audit_log WHERE product_code = 'rewire' AND student_id NOT IN (SELECT ID FROM {$p}users)");

$createdUserIds = [];

try {
    // -------------------------------------------------------------------------
    // 2. Seed Disposable Users & Entitlements
    // -------------------------------------------------------------------------
    echo "\n--- 2. Seed Disposable Users & Entitlements ---\n";

    // Student A: Active REWIRE entitlement
    $studentA = wp_create_user("rw_stu_a_{$uid}", 'Pass123!@#', "rw_stu_a_{$uid}@test.local");
    $uA = new \WP_User($studentA);
    $uA->set_role('student');
    $createdUserIds[] = $studentA;
    $entRepo->grantEntitlement($studentA, 'rewire', ['source' => 's6_test', 'is_unlimited' => true]);

    // Student B: Unentitled student (no rewire entitlement)
    $studentB = wp_create_user("rw_stu_b_{$uid}", 'Pass123!@#', "rw_stu_b_{$uid}@test.local");
    $uB = new \WP_User($studentB);
    $uB->set_role('student');
    $createdUserIds[] = $studentB;

    // Parent P: Parent of Student A
    $parentP = wp_create_user("rw_par_p_{$uid}", 'Pass123!@#', "rw_par_p_{$uid}@test.local");
    $uP = new \WP_User($parentP);
    $uP->set_role('parent');
    $createdUserIds[] = $parentP;
    update_user_meta($parentP, 'cnm_parent_child_ids', [$studentA]);
    update_user_meta($studentA, 'cnm_student_parent_id', $parentP);

    // Mentor M: Unshared mentor
    $mentorM = wp_create_user("rw_men_m_{$uid}", 'Pass123!@#', "rw_men_m_{$uid}@test.local");
    $uM = new \WP_User($mentorM);
    $uM->set_role('mentor');
    $createdUserIds[] = $mentorM;

    assertSlice6($studentA > 0, "Created disposable Student A (ID: {$studentA}) with REWIRE access");
    assertSlice6($studentB > 0, "Created disposable Student B (ID: {$studentB}) without REWIRE access");
    assertSlice6($parentP > 0, "Created disposable Parent P (ID: {$parentP}) mapped to Student A");
    assertSlice6($mentorM > 0, "Created disposable Mentor M (ID: {$mentorM})");

    // -------------------------------------------------------------------------
    // 3. Entitlement & Authentication Gates
    // -------------------------------------------------------------------------
    echo "\n--- 3. Entitlement & Authentication Gates ---\n";

    // Unauthenticated request
    wp_set_current_user(0);
    $reqUnauth = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $resUnauth = $controller->getWorkspace($reqUnauth);
    assertSlice6($resUnauth->get_status() === 401, 'Unauthenticated request returns 401');

    // Unentitled student request
    wp_set_current_user($studentB);
    $reqUnent = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $resUnent = $controller->getWorkspace($reqUnent);
    assertSlice6($resUnent->get_status() === 403, 'Unentitled student B returns 403');

    // Cross-student access (Student B trying to access Student A's workspace)
    $reqCross = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $reqCross->set_param('student_id', $studentA);
    $resCross = $controller->getWorkspace($reqCross);
    assertSlice6($resCross->get_status() === 403, 'Cross-student access attempt returns 403');

    // -------------------------------------------------------------------------
    // 4. Strict Parent & Mentor Privacy Isolation
    // -------------------------------------------------------------------------
    echo "\n--- 4. Strict Parent & Mentor Privacy Isolation ---\n";

    // Parent attempting to read private reflections
    wp_set_current_user($parentP);
    $reqParentRead = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $reqParentRead->set_param('student_id', $studentA);
    $resParentRead = $controller->getWorkspace($reqParentRead);
    assertSlice6($resParentRead->get_status() === 403, 'Parent reading private REWIRE reflections is blocked (403)');

    // Parent attempting to write
    $reqParentWrite = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/critic-log');
    $reqParentWrite->set_param('student_id', $studentA);
    $reqParentWrite->set_header('Content-Type', 'application/json');
    $reqParentWrite->set_body(json_encode(['phrase' => 'Testing parent block']));
    $resParentWrite = $controller->saveCriticLog($reqParentWrite);
    assertSlice6($resParentWrite->get_status() === 403, 'Parent writing to student REWIRE records is blocked (403)');

    // Mentor attempting to read unshared private reflections
    wp_set_current_user($mentorM);
    $reqMentorRead = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $reqMentorRead->set_param('student_id', $studentA);
    $resMentorRead = $controller->getWorkspace($reqMentorRead);
    assertSlice6($resMentorRead->get_status() === 403, 'Unshared mentor reading private REWIRE reflections is blocked (403)');

    // Parent attempting to read private reflections directly as self (without student_id)
    wp_set_current_user($parentP);
    $reqParentSelf = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $resParentSelf = $controller->getWorkspace($reqParentSelf);
    assertSlice6($resParentSelf->get_status() === 403, 'Parent role accessing private REWIRE reflections directly is blocked (403)');

    // Mentor attempting to read private reflections directly as self (without student_id)
    wp_set_current_user($mentorM);
    $reqMentorSelf = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $resMentorSelf = $controller->getWorkspace($reqMentorSelf);
    assertSlice6($resMentorSelf->get_status() === 403, 'Mentor role accessing private REWIRE reflections directly is blocked (403)');

    // Zero-leakage defense-in-depth redaction helper verification
    $mockPayload = [
        'student_id' => $studentA,
        'workspace' => [
            'inner_script' => ['childhood_conditioning' => 'Secret note'],
            'critic_logs' => [['phrase' => 'Private critic']],
            'daily_wins' => [['win_effort' => 'Private effort']],
            'mvd' => ['notes' => 'Very private reflection'],
        ],
    ];
    $redacted = $service->redactPrivatePayload($mockPayload, $parentP, $studentA);
    assertSlice6(!isset($redacted['workspace']['inner_script']), 'Defense-in-depth: inner_script redacted for non-owner');
    assertSlice6(!isset($redacted['workspace']['critic_logs']), 'Defense-in-depth: critic_logs redacted for non-owner');
    assertSlice6($redacted['workspace']['mvd']['notes'] === '[Redacted - Private reflection]', 'Defense-in-depth: mvd notes redacted for non-owner');

    // -------------------------------------------------------------------------
    // 5. Stale-Tab Conflict Detection (409 Conflict)
    // -------------------------------------------------------------------------
    echo "\n--- 5. Stale-Tab Conflict Detection (409 Conflict) ---\n";

    wp_set_current_user($studentA);

    $currentState = $repo->getWorkspaceState($studentA);
    $currentRev = (int) ($currentState['revision'] ?? 1);

    // Send mismatched expected_revision (simulating outdated tab)
    $reqStale = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/mvd-settings');
    $reqStale->set_header('Content-Type', 'application/json');
    $reqStale->set_body(json_encode([
        'expected_revision' => $currentRev + 99,
        'mvd_hours' => 3.0,
    ]));
    $resStale = $controller->saveMvdSettings($reqStale);
    assertSlice6($resStale->get_status() === 409, 'Stale-tab write with mismatched expected_revision returns 409 Conflict');

    // -------------------------------------------------------------------------
    // 6. Idempotent action_id Replay
    // -------------------------------------------------------------------------
    echo "\n--- 6. Idempotent action_id Replay ---\n";

    $actionIdTest = 'act_test_replay_' . $uid;
    $criticPayload = [
        'action_id' => $actionIdTest,
        'critic_name' => 'Ghas Phus',
        'trigger' => 'Starting electrostatics numericals',
        'phrase' => 'This problem has too many steps.',
        'reframe' => 'Taking it step by step, one equation at a time.',
    ];

    $reqIdemp1 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/critic-log');
    $reqIdemp1->set_header('Content-Type', 'application/json');
    $reqIdemp1->set_body(json_encode($criticPayload));
    $resIdemp1 = $controller->saveCriticLog($reqIdemp1);
    assertSlice6($resIdemp1->get_status() === 201, 'First submission with action_id returns 201 Created');
    $dataIdemp1 = $resIdemp1->get_data();
    assertSlice6(!empty($dataIdemp1['action_receipt']['action_id']) && $dataIdemp1['action_receipt']['status'] === 'applied', 'Action receipt recorded as applied');

    // Replay with identical action_id
    $reqIdemp2 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/critic-log');
    $reqIdemp2->set_header('Content-Type', 'application/json');
    $reqIdemp2->set_body(json_encode($criticPayload));
    $resIdemp2 = $controller->saveCriticLog($reqIdemp2);
    assertSlice6($resIdemp2->get_status() === 200, 'Replay with identical action_id returns 200 OK');
    $dataIdemp2 = $resIdemp2->get_data();
    assertSlice6(!empty($dataIdemp2['idempotent_replay']), 'Response indicates idempotent_replay = true');
    assertSlice6(($dataIdemp2['action_receipt']['status'] ?? '') === 'replayed', 'Action receipt recorded as replayed');

    // Replay with identical action_id but DIFFERENT payload returns 409 Conflict
    $conflictingPayload = $criticPayload;
    $conflictingPayload['phrase'] = 'Completely different phrase with same action ID.';
    $reqConflictHash = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/critic-log');
    $reqConflictHash->set_header('Content-Type', 'application/json');
    $reqConflictHash->set_body(json_encode($conflictingPayload));
    $resConflictHash = $controller->saveCriticLog($reqConflictHash);
    assertSlice6($resConflictHash->get_status() === 409, 'Replay with same action_id but differing payload hash returns 409 Conflict');

    // Verify duplicate entry was NOT appended
    $logsAfterReplay = $repo->getWorkspaceState($studentA)['critic_logs'];
    $matchingActions = array_filter($logsAfterReplay, fn($l) => ($l['action_id'] ?? '') === $actionIdTest);
    assertSlice6(count($matchingActions) === 1, 'Action ledger prevented duplicate critic log creation');

    // Idempotent replay for saveInnerScript
    $scriptActionId = 'act_test_script_' . $uid;
    $scriptTestPayload = [
        'action_id' => $scriptActionId,
        'language' => 'en',
        'childhood_conditioning' => 'Test childhood note for replay.',
    ];
    $reqScript1 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/script-reflection');
    $reqScript1->set_header('Content-Type', 'application/json');
    $reqScript1->set_body(json_encode($scriptTestPayload));
    $resScript1 = $controller->saveScriptReflection($reqScript1);
    assertSlice6($resScript1->get_status() === 200, 'First saveInnerScript returns 200 OK');

    $reqScript2 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/script-reflection');
    $reqScript2->set_header('Content-Type', 'application/json');
    $reqScript2->set_body(json_encode($scriptTestPayload));
    $resScript2 = $controller->saveScriptReflection($reqScript2);
    assertSlice6($resScript2->get_status() === 200, 'Replay saveInnerScript returns 200 OK');
    assertSlice6(!empty($resScript2->get_data()['data']['idempotent_replay']), 'saveInnerScript replay indicates idempotent_replay');

    // Idempotent replay for saveLearningLedger
    $ledgerActionId = 'act_test_ledger_' . $uid;
    $ledgerTestPayload = [
        'action_id' => $ledgerActionId,
        'subject' => 'Physics',
        'topic' => 'Optics',
        'error_type' => 'B',
        'root_cause' => 'Sign convention error',
        'corrective_action' => 'Draw ray diagram first',
    ];
    $reqLedgerReplay1 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/learning-ledger');
    $reqLedgerReplay1->set_header('Content-Type', 'application/json');
    $reqLedgerReplay1->set_body(json_encode($ledgerTestPayload));
    $resLedgerReplay1 = $controller->saveLearningLedger($reqLedgerReplay1);
    assertSlice6($resLedgerReplay1->get_status() === 201, 'First saveLearningLedger returns 201 Created');

    $reqLedgerReplay2 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/learning-ledger');
    $reqLedgerReplay2->set_header('Content-Type', 'application/json');
    $reqLedgerReplay2->set_body(json_encode($ledgerTestPayload));
    $resLedgerReplay2 = $controller->saveLearningLedger($reqLedgerReplay2);
    assertSlice6($resLedgerReplay2->get_status() === 200, 'Replay saveLearningLedger returns 200 OK');
    assertSlice6(!empty($resLedgerReplay2->get_data()['data']['idempotent_replay']), 'saveLearningLedger replay indicates idempotent_replay');

    // -------------------------------------------------------------------------
    // 7. Minimum Viable Day (MVD) Verification
    // -------------------------------------------------------------------------
    echo "\n--- 7. Minimum Viable Day (MVD) Verification ---\n";

    $reqMvdGet = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/workspace');
    $resMvdGet = $controller->getWorkspace($reqMvdGet);
    assertSlice6($resMvdGet->get_status() === 200, 'Student A loads initial workspace (200)');
    $initialData = $resMvdGet->get_data()['data']['workspace'] ?? [];
    assertSlice6(isset($initialData['mvd']['components']) && count($initialData['mvd']['components']) === 4, 'Initial state contains 4 non-negotiable MVD components');

    // Update MVD settings: activate MVD for today and adjust hours
    $reqMvdSave = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/mvd-settings');
    $reqMvdSave->set_header('Content-Type', 'application/json');
    $reqMvdSave->set_body(json_encode([
        'is_active_today' => true,
        'hero_hours' => 9.0,
        'mvd_hours' => 2.0,
        'notes' => 'Executing MVD floor today with zero guilt.',
    ]));
    $resMvdSave = $controller->saveMvdSettings($reqMvdSave);
    assertSlice6($resMvdSave->get_status() === 200, 'Save MVD settings returns 200');
    $savedMvd = $resMvdSave->get_data()['data']['mvd'] ?? [];
    assertSlice6($savedMvd['is_active_today'] === true, 'MVD active toggle updated to true');
    assertSlice6(abs((float)$savedMvd['mvd_hours'] - 2.0) < 0.01, 'MVD floor hours updated to 2.0');
    assertSlice6(abs((float)$savedMvd['hero_hours'] - 9.0) < 0.01, 'Hero hours updated to 9.0');

    // -------------------------------------------------------------------------
    // 8. Inner Study Script Verification
    // -------------------------------------------------------------------------
    echo "\n--- 8. Inner Study Script Verification ---\n";

    $scriptPayload = [
        'language' => 'en',
        'childhood_conditioning' => 'Conversations at home attached extreme pressure to marks. Toppers were viewed as superhuman.',
        'inherited_beliefs' => 'Associated high ranks with losing friends and being arrogant. Fear being seen as too competitive.',
        'effort_value_judgments' => 'Sometimes assumed calculus is too hard and gave up prematurely.',
        'test_session_energy' => 'Felt anxious and personal failure on low mock scores.',
        'patterns_avoidances' => 'Avoided difficult numericals in electrostatics.',
    ];

    $reqScript = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/script-reflection');
    $reqScript->set_header('Content-Type', 'application/json');
    $reqScript->set_body(json_encode($scriptPayload));
    $resScript = $controller->saveScriptReflection($reqScript);

    assertSlice6($resScript->get_status() === 200, 'Save Inner Study Script returns 200');
    $savedScript = $resScript->get_data()['data']['inner_script'] ?? [];
    assertSlice6($savedScript['childhood_conditioning'] === $scriptPayload['childhood_conditioning'], 'Childhood conditioning reflection matches exactly');
    assertSlice6(!empty($savedScript['last_updated']), 'Inner script last_updated timestamp populated');

    // -------------------------------------------------------------------------
    // 9. Self-Definition Statement Verification
    // -------------------------------------------------------------------------
    echo "\n--- 9. Self-Definition Statement Verification ---\n";

    $selfDefPayload = [
        'old_script' => 'I am a slow student who panics when math problems get complex.',
        'painful_result' => 'Staring at the timer, avoiding mock tests.',
        'pillar_1' => [
            'name' => 'Discipline',
            'trait' => 'I am consistent and show up every single day.',
            'proof' => 'I execute my Minimum Viable Day without pressure.',
        ],
        'pillar_2' => [
            'name' => 'Focus',
            'trait' => 'I am present and unwavering during my focused blocks.',
            'proof' => 'I complete study blocks without distraction.',
        ],
        'pillar_3' => [
            'name' => 'Resilience',
            'trait' => 'I am a learner who turns mistakes into fuel.',
            'proof' => 'I update the Learning Ledger immediately after tests.',
        ],
        'winner_mantra' => 'I am a persistent, disciplined student who prioritizes effort over outcome. I run my own race.',
    ];

    $reqSelfDef = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/self-definition');
    $reqSelfDef->set_header('Content-Type', 'application/json');
    $reqSelfDef->set_body(json_encode($selfDefPayload));
    $resSelfDef = $controller->saveSelfDefinition($reqSelfDef);

    assertSlice6($resSelfDef->get_status() === 200, 'Save Self-Definition Statement returns 200');
    $savedSelfDef = $resSelfDef->get_data()['data']['self_definition'] ?? [];
    assertSlice6($savedSelfDef['old_script'] === $selfDefPayload['old_script'], 'Old script correctly persisted');
    assertSlice6($savedSelfDef['winner_mantra'] === $selfDefPayload['winner_mantra'], 'Winner mantra correctly persisted');
    assertSlice6($savedSelfDef['pillar_1']['name'] === 'Discipline', 'Pillar 1 Discipline preserved');

    // -------------------------------------------------------------------------
    // 10. Inner Critic Externalization Log Verification
    // -------------------------------------------------------------------------
    echo "\n--- 10. Inner Critic Externalization Log Verification ---\n";

    $criticEntry1 = [
        'critic_name' => 'Pappu',
        'trigger' => 'Right before starting Mock Test 3',
        'phrase' => 'You are going to run out of time and fail.',
        'reframe' => 'Thanks for the noise, Pappu, but I am focusing on Question 1 right now.',
    ];
    $reqCrit1 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/critic-log');
    $reqCrit1->set_header('Content-Type', 'application/json');
    $reqCrit1->set_body(json_encode($criticEntry1));
    $resCrit1 = $controller->saveCriticLog($reqCrit1);
    assertSlice6($resCrit1->get_status() === 201, 'Add critic entry 1 returns 201 Created');
    $critData1 = $resCrit1->get_data()['data'] ?? [];
    assertSlice6($critData1['critic_name'] === 'Pappu', 'Critic name is Pappu');
    assertSlice6(!empty($critData1['id']) && !empty($critData1['logged_at']), 'Generated ID and logged_at present');

    // Reject empty phrase
    $reqCritEmpty = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/critic-log');
    $reqCritEmpty->set_header('Content-Type', 'application/json');
    $reqCritEmpty->set_body(json_encode(['phrase' => '']));
    $resCritEmpty = $controller->saveCriticLog($reqCritEmpty);
    assertSlice6($resCritEmpty->get_status() === 400 || $resCritEmpty->get_status() === 403, 'Empty phrase is rejected');

    // -------------------------------------------------------------------------
    // 11. The Learning Ledger Verification
    // -------------------------------------------------------------------------
    echo "\n--- 11. Learning Ledger Verification ---\n";

    $ledgerEntry1 = [
        'date' => '2026-11-12',
        'subject' => 'Physics',
        'topic' => 'Rotational Dynamics',
        'source_name' => 'Mock 4, Q.12',
        'error_type' => 'A', // Silly/Calculation
        'root_cause' => 'Did not square radius r in I = 1/2 m r^2.',
        'corrective_action' => 'Write formula with powers highlighted before substituting values.',
        'review_date' => '2026-11-15',
    ];
    $reqLedger1 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/learning-ledger');
    $reqLedger1->set_header('Content-Type', 'application/json');
    $reqLedger1->set_body(json_encode($ledgerEntry1));
    $resLedger1 = $controller->saveLearningLedger($reqLedger1);
    assertSlice6($resLedger1->get_status() === 201, 'Add Learning Ledger mistake returns 201 Created');
    $entry1Data = $resLedger1->get_data()['data'] ?? [];
    assertSlice6($entry1Data['error_type'] === 'A', 'Error type A preserved');
    assertSlice6($entry1Data['status'] === 'pending_review', 'Initial status is pending_review');

    // Update status to 'reviewed'
    $reqStatus = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/learning-ledger/status');
    $reqStatus->set_header('Content-Type', 'application/json');
    $reqStatus->set_body(json_encode([
        'entry_id' => $entry1Data['id'],
        'status' => 'reviewed',
    ]));
    $resStatus = $controller->updateLearningLedgerStatus($reqStatus);
    assertSlice6($resStatus->get_status() === 200, 'Update mistake status to reviewed returns 200');
    assertSlice6(($resStatus->get_data()['data']['status'] ?? '') === 'reviewed', 'Mistake entry marked reviewed');

    // -------------------------------------------------------------------------
    // 12. The Daily Win Log Verification
    // -------------------------------------------------------------------------
    echo "\n--- 12. Daily Win Log Verification ---\n";

    $winEntry1 = [
        'date' => '2026-11-12',
        'day' => 'Thursday',
        'win_effort' => 'Completed full study block for Chemistry without phone checks.',
        'win_discipline' => 'Woke up on time and started study session promptly.',
        'win_learning' => 'Fixed electrochemistry calculation error in Learning Ledger.',
        'proof_persistence' => 'Showed up and completed my chosen MVD with patience.',
    ];
    $reqWin1 = new \WP_REST_Request('POST', '/wp-json/cnm-dashboard/v1/rewire/win-log');
    $reqWin1->set_header('Content-Type', 'application/json');
    $reqWin1->set_body(json_encode($winEntry1));
    $resWin1 = $controller->saveWinLog($reqWin1);
    assertSlice6($resWin1->get_status() === 201, 'Add Daily Win returns 201 Created');
    $winData1 = $resWin1->get_data()['data'] ?? [];
    assertSlice6(!empty($winData1['id']) && $winData1['proof_persistence'] === $winEntry1['proof_persistence'], 'Daily win persisted with persistence proof');

    // -------------------------------------------------------------------------
    // 13. Retrieve All Logs Verification
    // -------------------------------------------------------------------------
    echo "\n--- 13. Retrieve All Logs Verification ---\n";

    $reqAllLogs = new \WP_REST_Request('GET', '/wp-json/cnm-dashboard/v1/rewire/logs');
    $resAllLogs = $controller->getLogs($reqAllLogs);
    assertSlice6($resAllLogs->get_status() === 200, 'GET /rewire/logs returns 200');
    $logsPayload = $resAllLogs->get_data()['data'] ?? [];
    assertSlice6(count($logsPayload['critic_logs'] ?? []) >= 1, 'Critic logs list contains at least 1 entry');
    assertSlice6(count($logsPayload['learning_ledger'] ?? []) >= 1, 'Learning ledger list contains at least 1 entry');
    assertSlice6(count($logsPayload['daily_wins'] ?? []) >= 1, 'Daily wins list contains at least 1 entry');

} catch (\Throwable $e) {
    echo "  [ERROR] Uncaught exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $failed++;
} finally {
    // -------------------------------------------------------------------------
    // 14. Cleanup Disposable Fixtures
    // -------------------------------------------------------------------------
    echo "\n--- 14. Clean Up Disposable Fixtures ---\n";

    foreach ($createdUserIds as $uId) {
        $repo->deleteStateForStudent($uId);
        $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uId], ['%d']);
        $wpdb->delete("{$p}cnm_entitlement_audit_log", ['student_id' => $uId], ['%d']);
        wp_delete_user($uId);
        echo "  [CLEANUP] Deleted disposable test user {$uId}\n";
    }

    // Assert zero leftover test rows remain in all affected tables
    $remainingUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'rw_%'");
    $remainingEnts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE source IN ('s6_test', 'slice6_test', 'slice6_browser_test')");
    $remainingStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id NOT IN (95, 96, 4657) AND tool_type = 'rewire_workspace'");
    $remainingEntries = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rewire_entries WHERE student_id NOT IN (95, 96, 4657)");

    assertSlice6($remainingUsers === 0, 'Zero leftover test users in wp_users');
    assertSlice6($remainingEnts === 0, 'Zero leftover test entitlements in wp_cnm_entitlements');
    assertSlice6($remainingStates === 0, 'Zero leftover test states in wp_cnm_universal_tool_states');
    assertSlice6($remainingEntries === 0, 'Zero leftover test entries in wp_cnm_rewire_entries');

    if (!empty($createdUserIds)) {
        $uList = implode(',', array_map('intval', $createdUserIds));
        $resUserStates = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id IN ({$uList})");
        $resUserHistory = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_history WHERE student_id IN ({$uList})");
        $resUserEntries = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_rewire_entries WHERE student_id IN ({$uList})");
        $resUserEnts = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlements WHERE student_id IN ({$uList})");
        $resUserAudit = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_entitlement_audit_log WHERE student_id IN ({$uList})");

        assertSlice6($resUserStates === 0, 'Zero leftover test user states in cnm_universal_tool_states');
        assertSlice6($resUserHistory === 0, 'Zero leftover test user history in cnm_universal_tool_history');
        assertSlice6($resUserEntries === 0, 'Zero leftover test user entries in cnm_rewire_entries');
        assertSlice6($resUserEnts === 0, 'Zero leftover test user entitlements in cnm_entitlements');
        assertSlice6($resUserAudit === 0, 'Zero leftover test user audit logs in cnm_entitlement_audit_log');
    }

    // -------------------------------------------------------------------------
    // 15. Post-Run Database Invariants Check
    // -------------------------------------------------------------------------
    echo "\n--- 15. Post-Run Database Invariants ---\n";

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertSlice6($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
    assertSlice6($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
    assertSlice6(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
    assertSlice6($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
