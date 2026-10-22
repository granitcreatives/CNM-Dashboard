<?php
/**
 * Test Suite: F2/F3 Test Management Verification Runner
 *
 * Verifies:
 * 1. Native marking gap reporting for tests without answer keys; false server-verified claims prevented.
 * 2. Authoritative native server-side marking from submitted answers; client score & count overrides rejected.
 * 3. Native key length, marking rules, and maximum-score consistency validation.
 * 4. External results retain clear provenance and cannot masquerade as server-verified attempts.
 * 5. Valid zero scores accepted across external, manual full-syllabus, and manual subject tests.
 * 6. Valid negative scores accepted within applicable marking scheme bounds.
 * 7. Fractional question counts rejected (not cast to integers); strict bounds & numeric validation.
 * 8. Concurrency-safe attempt identity (action_id required, canonical payload fingerprint, conflict 409 on mismatch).
 * 9. Parallel submissions concurrency (independent processes serialized via advisory lock, identical retry DTO, 1 DB row, 1 outbox, 1 XP).
 * 10. Atomic attempt acceptance & failure recovery (fault injection after attempt insert rolls back; fault injection during downstream recovers without duplicates).
 * 11. Downstream compatibility & attribution (subject breakdown & weakness radar queries handle positive, zero, and negative linked scores).
 * 12. Cross-student access rejection (HTTP 403) and authoritative entitlement enforcement.
 * 13. Mock Autopsy linkage for positive, zero, and negative score test attempts.
 * 14. Student 96 and Student 95 Row 24 invariants remain 100% untouched; dynamic fixtures fully cleaned up.
 */

require_once __DIR__ . '/../app/public/wp-load.php';

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\MockAutopsyRepository;
use CNM\Dashboard\Modules\TestManagement\Database\TestRepository;
use CNM\Dashboard\Modules\TestManagement\Services\TestService;
use CNM\Dashboard\Modules\TestManagement\Controllers\TestController;
use CNM\Dashboard\Modules\TestManagement\DTOs\TestAttemptDTO;
use CNM\Dashboard\Modules\WeaknessRadar\Database\WeaknessRepository;
use CNM\Dashboard\Exceptions\ActionConflictException;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Services\RuntimeEngine;

class TestManagementF2F3Runner {
    protected int $passCount = 0;
    protected int $failCount = 0;

    protected array $createdUserIds = [];
    protected array $createdEntitlementIds = [];
    protected array $createdTestIds = [];
    protected array $createdScoreIds = [];
    protected array $createdAutopsyIds = [];

    protected ?array $initialS95Row24 = null;
    protected ?array $initialS96Score = null;
    protected int $initialS96ToolStatesCount = 0;

    public function run(): void {
        echo "======================================================\n";
        echo "Starting F2/F3 Test Management Verification Suite\n";
        echo "======================================================\n";

        $this->recordInitialInvariants();

        try {
            $this->testNativeMarkingGapReportingAndDescription();
            $this->testAuthoritativeNativeMarkingAndOverrideRejection();
            $this->testNativeKeyLengthAndMarkingRulesValidation();
            $this->testExternalProvenanceAndMasqueradeRejection();
            $this->testValidZeroScoresAcrossAllScopes();
            $this->testValidNegativeScoresAndConfiguredMarking();
            $this->testFractionalCountsAndStrictValidation();
            $this->testAttemptIdentityAndConflictingRetries();
            $this->testParallelSubmissionsConcurrency();
            $this->testAtomicAcceptanceAndFailureRecovery();
            $this->testDownstreamCompatibilityAndAttribution();
            $this->testCrossStudentAccessAndEntitlements();
            $this->testMockAutopsyLinkage();
            $this->testProcessTerminationWithoutResubmission();
            $this->testWorkerVersusRequestRaces();
            $this->testAdvisoryLockAcquisitionFailure();
            $this->testCoordinatedOuterTransactionSupport();
            $this->testForgedMarkingRulesAndAbsoluteMaximum();
            $this->testFingerprintVerificationOnChangedOmittedFields();
            $this->testSectionMaximaEnforcementAndConfiguredBounds();
            $this->testRealFrontendFormVerification();
            $this->testEventDispatcherResolutionAndConsumerFailure();
            $this->testRequiredConsumerDependenciesAndOptionalExtensions();
            $this->testOuterTransactionIsolationAndPostCommitWorkerDeferral();
            $this->testRealBrowserFormVerification();
            $this->verifyFinalInvariants();
        } catch (Throwable $e) {
            echo "\n[UNHANDLED EXCEPTION] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
            $this->failCount++;
        } finally {
            $this->tearDown();
        }

        echo "\n------------------------------------------------------\n";
        echo "RESULTS: Passed: {$this->passCount} | Failed: {$this->failCount}\n";
        echo "------------------------------------------------------\n";

        if ($this->failCount > 0) {
            exit(1);
        }
    }

    protected function assert(bool $condition, string $label, string $details = ''): void {
        if ($condition) {
            echo "  [PASS] {$label}\n";
            $this->passCount++;
        } else {
            echo "  [FAIL] {$label}" . ($details ? " - {$details}" : "") . "\n";
            $this->failCount++;
        }
    }

    protected function generateActionId(string $prefix = 'act'): string {
        return $prefix . '_' . substr(md5(uniqid('f2f3_', true)), 0, 16);
    }

    protected function recordInitialInvariants(): void {
        global $wpdb;

        // Student 95 Row 24
        $row24 = $wpdb->get_row("SELECT id, student_id, tool_type, tool_key, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
        $this->initialS95Row24 = $row24;
        $this->assert(!empty($row24) && (int)$row24['student_id'] === 95, "Pre-condition: Student 95 row 24 invariant exists");

        // Student 96 Test Score
        $s96Score = $wpdb->get_row("SELECT score_id, student_id, score_obtained, is_manual FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 ORDER BY score_id DESC LIMIT 1", ARRAY_A);
        $this->initialS96Score = $s96Score;
        $this->assert(!empty($s96Score) && (int)$s96Score['score_id'] === 167, "Pre-condition: Student 96 score row 167 exists");

        // Student 96 Tool States Count
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
        $this->initialS96ToolStatesCount = $count;
        $this->assert($count === 17, "Pre-condition: Student 96 has exactly 17 tool states");
    }

    protected function verifyFinalInvariants(): void {
        echo "\n[Test Invariant Verification]\n";
        global $wpdb;

        $row24 = $wpdb->get_row("SELECT id, student_id, tool_type, tool_key, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
        $this->assert($row24 === $this->initialS95Row24, "Invariant: Student 95 row 24 remained 100% untouched");

        $s96Score = $wpdb->get_row("SELECT score_id, student_id, score_obtained, is_manual FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 ORDER BY score_id DESC LIMIT 1", ARRAY_A);
        $this->assert($s96Score === $this->initialS96Score, "Invariant: Student 96 score row 167 remained 100% untouched");

        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
        $this->assert($count === $this->initialS96ToolStatesCount, "Invariant: Student 96 tool states count remained exactly {$this->initialS96ToolStatesCount}");
    }

    protected function createTestUser(string $role): int {
        $runId = substr(md5(uniqid('test_f2f3_', true)), 0, 8);
        $username = "f2f3_{$role}_{$runId}";
        $userId = wp_create_user($username, 'Password!123', "{$username}@example.local");
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed creating test user: " . $userId->get_error_message());
        }
        $u = new WP_User($userId);
        $u->set_role($role);
        $this->createdUserIds[] = $userId;
        return $userId;
    }

    protected function grantTool(int $userId, string $package): void {
        $repo = new EntitlementRepository();
        $g = $repo->grantEntitlement($userId, $package, ['source' => 'test_f2f3', 'is_unlimited' => 1]);
        $this->createdEntitlementIds[] = $g['id'];
    }

    protected function createTestDefinition(string $name, int $questions = 5, int $totalScore = 20, int $subjectId = 1, int $topicId = 1, int $subTopicId = 1): int {
        $repo = new TestRepository();
        $id = $repo->insert([
            'test_name' => $name,
            'test_type' => 'Practice Test',
            'exam_type' => 'NEET',
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'sub_topic_id' => $subTopicId,
            'total_questions' => $questions,
            'total_score' => $totalScore
        ]);
        $this->createdTestIds[] = (int) $id;
        return (int) $id;
    }

    // =========================================================================
    // Test 1: Native Marking Gap Reporting
    // =========================================================================
    protected function testNativeMarkingGapReportingAndDescription(): void {
        echo "\n[Test 1: Native Marking Gap Reporting & Description]\n";
        $service = cnm_app(TestService::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');

        $testId = $this->createTestDefinition('Unconfigured Native Test', 5, 20);

        // 1a. Submitting native attempt when no marking scheme exists throws InvalidArgumentException
        $caughtGap = false;
        try {
            $service->submitNativeAttempt($studentId, [
                'action_id' => $this->generateActionId('gap_direct'),
                'test_id' => $testId,
                'answers' => [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A']
            ]);
        } catch (InvalidArgumentException $e) {
            $caughtGap = true;
            $this->assert(str_contains($e->getMessage(), 'Native server-side marking is unavailable'), "Native marking gap reported: " . $e->getMessage());
        }
        $this->assert($caughtGap, "submitNativeAttempt throws InvalidArgumentException when answer key missing");

        // 1b. REST route POST /cnm-dashboard/v1/tests with is_native=true returns HTTP 400
        $controller = cnm_app(TestController::class);
        wp_set_current_user($studentId);
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req->set_header('content-type', 'application/json');
        $req->set_body(json_encode([
            'action_id' => $this->generateActionId('gap_rest'),
            'test_id' => $testId,
            'is_native' => true,
            'answers' => [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A']
        ]));
        $resp = $controller->submitAttempt($req);
        $this->assert($resp->get_status() === 400, "REST submission for unconfigured native test returns HTTP 400");
        $data = $resp->get_data();
        $this->assert(str_contains($data['error'] ?? '', 'Native server-side marking is unavailable'), "REST error message conveys native marking gap");
    }

    // =========================================================================
    // Test 2: Authoritative Native Server-Side Marking & Rejection of Overrides
    // =========================================================================
    protected function testAuthoritativeNativeMarkingAndOverrideRejection(): void {
        echo "\n[Test 2: Authoritative Native Marking & Rejection of Overrides]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Authoritative Server Marked Test', 5, 20);

        // Register authoritative answer key (+4 correct, -1 incorrect, 0 unattempted)
        TestService::registerTestMarkingScheme($testId, [
            1 => 'A',
            2 => 'B',
            3 => 'C',
            4 => 'D',
            5 => 'A',
        ], [
            'correct_marks' => 4.0,
            'negative_marks' => 1.0,
            'unattempted_marks' => 0.0,
        ]);

        // Student submits answers through REST: 3 correct (1, 2, 5), 1 incorrect (3), 1 unattempted (4)
        // Authoritative score must be (3 * 4) - (1 * 1) = 11.0 marks (55.0%).
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req->set_header('content-type', 'application/json');
        $actionId = $this->generateActionId('native_valid');
        $req->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testId,
            'is_native' => true,
            'answers' => [
                1 => 'A',
                2 => 'B',
                3 => 'X', // incorrect
                4 => '',  // unattempted
                5 => 'A',
            ],
            'time_taken_seconds' => 180,
            'attempt_date' => '2026-10-20',
        ]));
        $resp = $controller->submitAttempt($req);
        $this->assert($resp->get_status() === 201, "Valid native submission via REST returns HTTP 201");
        $data = $resp->get_data();
        $this->createdScoreIds[] = (int) $data['score_id'];

        $this->assert($data['correct_count'] === 3, "Authoritative correct count is 3");
        $this->assert($data['incorrect_count'] === 1, "Authoritative incorrect count is 1");
        $this->assert($data['unattempted_count'] === 1, "Authoritative unattempted count is 1");
        $this->assert(abs((float)$data['score_obtained'] - 11.0) < 0.001, "Authoritative score obtained is exactly 11.0");
        $this->assert((float)$data['score_percentage'] === 55.0, "Authoritative percentage is 55.0%");
        $this->assert($data['entry_type'] === 'native_server_marked', "Entry type is native_server_marked");
        $this->assert($data['is_verified'] === true, "Attempt is verified (is_verified=true)");
        $this->assert($data['provenance'] === 'native:server_marked', "Provenance is native:server_marked");
        $this->assert($data['is_manual'] === false, "is_manual is false for native server-marked attempt");

        // Attempt client score override: student submits calculated answers but claims score 20.0
        $reqOverrideScore = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqOverrideScore->set_header('content-type', 'application/json');
        $reqOverrideScore->set_body(json_encode([
            'action_id' => $this->generateActionId('override_score'),
            'test_id' => $testId,
            'is_native' => true,
            'answers' => [1 => 'A', 2 => 'B', 3 => 'X', 4 => '', 5 => 'A'],
            'score_obtained' => 20.0, // Forged score!
        ]));
        $respOverrideScore = $controller->submitAttempt($reqOverrideScore);
        $this->assert($respOverrideScore->get_status() === 400, "REST submission with client score override returns HTTP 400");
        $this->assert(str_contains($respOverrideScore->get_data()['error'] ?? '', 'Client score override rejected'), "Error message identifies score override rejection");

        // Attempt client correct count override: claims 5 correct
        $reqOverrideCount = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqOverrideCount->set_header('content-type', 'application/json');
        $reqOverrideCount->set_body(json_encode([
            'action_id' => $this->generateActionId('override_count'),
            'test_id' => $testId,
            'is_native' => true,
            'answers' => [1 => 'A', 2 => 'B', 3 => 'X', 4 => '', 5 => 'A'],
            'correct_count' => 5, // Forged count!
        ]));
        $respOverrideCount = $controller->submitAttempt($reqOverrideCount);
        $this->assert($respOverrideCount->get_status() === 400, "REST submission with client correct count override returns HTTP 400");
        $this->assert(str_contains($respOverrideCount->get_data()['error'] ?? '', 'Client correct count override rejected'), "Error message identifies count override rejection");
    }

    // =========================================================================
    // Test 3: Native Key Length, Marking Rules, & Max-Score Consistency
    // =========================================================================
    protected function testNativeKeyLengthAndMarkingRulesValidation(): void {
        echo "\n[Test 3: Native Key Length & Marking Rules Validation]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        // 3a. Answer key length mismatch: 5 questions test definition, but scheme has 4 keys
        $testId1 = $this->createTestDefinition('Length Mismatch Test', 5, 20);
        TestService::registerTestMarkingScheme($testId1, [
            1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D' // Missing question 5
        ], ['correct_marks' => 4.0, 'negative_marks' => 1.0]);

        $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req1->set_header('content-type', 'application/json');
        $req1->set_body(json_encode([
            'action_id' => $this->generateActionId('key_len'),
            'test_id' => $testId1,
            'is_native' => true,
            'answers' => [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D']
        ]));
        $resp1 = $controller->submitAttempt($req1);
        $this->assert($resp1->get_status() === 400, "Answer key length mismatch returns HTTP 400");
        $this->assert(str_contains($resp1->get_data()['error'] ?? '', 'does not match test total questions'), "Error specifies answer key length mismatch");

        // 3b. Invalid marking rules: negative correct_marks or negative penalty rule < 0
        $testId2 = $this->createTestDefinition('Invalid Rules Test', 5, 20);
        TestService::registerTestMarkingScheme($testId2, [
            1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A'
        ], ['correct_marks' => -4.0, 'negative_marks' => 1.0]);

        $req2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req2->set_header('content-type', 'application/json');
        $req2->set_body(json_encode([
            'action_id' => $this->generateActionId('inv_rule'),
            'test_id' => $testId2,
            'is_native' => true,
            'answers' => [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A']
        ]));
        $resp2 = $controller->submitAttempt($req2);
        $this->assert($resp2->get_status() === 400, "Negative correct_marks rule returns HTTP 400");
        $this->assert(str_contains($resp2->get_data()['error'] ?? '', 'must be greater than zero'), "Error specifies correct_marks must be positive");

        // 3c. Maximum-score inconsistency: total_score in definition (20) != 5 questions * 3 marks (15)
        $testId3 = $this->createTestDefinition('Max Score Inconsistency Test', 5, 20);
        TestService::registerTestMarkingScheme($testId3, [
            1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A'
        ], ['correct_marks' => 3.0, 'negative_marks' => 0.0]); // 5 * 3 = 15 != 20

        $req3 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req3->set_header('content-type', 'application/json');
        $req3->set_body(json_encode([
            'action_id' => $this->generateActionId('score_incon'),
            'test_id' => $testId3,
            'is_native' => true,
            'answers' => [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A']
        ]));
        $resp3 = $controller->submitAttempt($req3);
        $this->assert($resp3->get_status() === 400, "Total score inconsistency returns HTTP 400");
        $this->assert(str_contains($resp3->get_data()['error'] ?? '', 'inconsistent with marking rules maximum achievable score'), "Error specifies score inconsistency");
    }

    // =========================================================================
    // Test 4: External Provenance & Masquerading Rejection
    // =========================================================================
    protected function testExternalProvenanceAndMasqueradeRejection(): void {
        echo "\n[Test 4: External Provenance & Masquerade Rejection]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('External Standard Test', 10, 40);

        // 4a. Normal external logged test against test definition via REST
        $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req1->set_header('content-type', 'application/json');
        $req1->set_body(json_encode([
            'action_id' => $this->generateActionId('ext_std'),
            'test_id' => $testId,
            'correct_count' => 7,
            'incorrect_count' => 2,
            'unattempted_count' => 1,
            'score_obtained' => 26.0,
            'test_source' => 'Custom',
            'time_taken_seconds' => 600,
        ]));
        $resp1 = $controller->submitAttempt($req1);
        $this->assert($resp1->get_status() === 201, "Normal external attempt submission returns HTTP 201");
        $dto1 = $resp1->get_data();
        $this->createdScoreIds[] = (int) $dto1['score_id'];

        $this->assert($dto1['entry_type'] === 'external_logged', "Logged test has entryType 'external_logged'");
        $this->assert($dto1['is_verified'] === false, "Logged test has isVerified false");
        $this->assert(str_starts_with($dto1['provenance'], 'external:'), "Logged test provenance retains external prefix: " . $dto1['provenance']);
        $this->assert($dto1['is_manual'] === true, "Logged test is marked isManual=true");

        // 4b. Masquerading prevention in submitAttempt: client claims is_verified=true
        $req2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req2->set_header('content-type', 'application/json');
        $req2->set_body(json_encode([
            'action_id' => $this->generateActionId('masq_ver'),
            'test_id' => $testId,
            'correct_count' => 7,
            'incorrect_count' => 2,
            'unattempted_count' => 1,
            'score_obtained' => 26.0,
            'is_verified' => true, // Masquerade attempt!
        ]));
        $resp2 = $controller->submitAttempt($req2);
        $this->assert($resp2->get_status() === 400, "submitAttempt rejects external result claiming is_verified=true with HTTP 400");
        $this->assert(str_contains($resp2->get_data()['error'] ?? '', 'cannot claim server verification'), "Error message identifies verification masquerade rejection");

        // 4c. Masquerading prevention in submitAttempt: client claims entry_type='native_server_marked' without answers
        $req3 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req3->set_header('content-type', 'application/json');
        $req3->set_body(json_encode([
            'action_id' => $this->generateActionId('masq_entry'),
            'test_id' => $testId,
            'correct_count' => 7,
            'incorrect_count' => 2,
            'unattempted_count' => 1,
            'score_obtained' => 26.0,
            'entry_type' => 'native_server_marked', // Masquerade attempt!
        ]));
        $resp3 = $controller->submitAttempt($req3);
        $this->assert($resp3->get_status() === 400, "submitAttempt rejects external result claiming native_server_marked entry_type with HTTP 400");

        // 4d. Masquerading prevention in submitManualAttempt
        $req4 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req4->set_header('content-type', 'application/json');
        $req4->set_body(json_encode([
            'action_id' => $this->generateActionId('masq_man'),
            'test_name' => 'Scorecard Fraud Attempt',
            'max_marks' => 300,
            'test_scope' => 'full_syllabus',
            'physics_marks' => 80,
            'chemistry_marks' => 80,
            'math_bio_marks' => 80,
            'subject_stream' => 'JEE',
            'is_verified' => true, // Masquerade attempt!
        ]));
        $resp4 = $controller->submitManualAttempt($req4);
        $this->assert($resp4->get_status() === 400, "submitManualAttempt rejects client claiming is_verified=true with HTTP 400");
        $this->assert(str_contains($resp4->get_data()['error'] ?? '', 'cannot claim server verification'), "Error message identifies manual masquerade rejection");
    }

    // =========================================================================
    // Test 5: Valid Zero Scores Accepted
    // =========================================================================
    protected function testValidZeroScoresAcrossAllScopes(): void {
        echo "\n[Test 5: Valid Zero Scores Across All Scopes]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Zero Score Candidate Test', 5, 20);

        // 5a. External test submission with valid 0.0 score (0 correct, 0 incorrect, 5 unattempted)
        $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req1->set_header('content-type', 'application/json');
        $req1->set_body(json_encode([
            'action_id' => $this->generateActionId('zero_ext'),
            'test_id' => $testId,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'unattempted_count' => 5,
            'score_obtained' => 0.0,
            'time_taken_seconds' => 30,
        ]));
        $resp1 = $controller->submitAttempt($req1);
        $this->assert($resp1->get_status() === 201, "External test with 0.0 score accepted with HTTP 201");
        $dto1 = $resp1->get_data();
        $this->createdScoreIds[] = (int) $dto1['score_id'];
        $this->assert((float)$dto1['score_obtained'] === 0.0, "Score obtained is exactly 0.0");
        $this->assert((float)$dto1['score_percentage'] === 0.0, "Percentage is 0.0%");

        // 5b. Manual full syllabus with 0.0 across all subjects
        $req2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req2->set_header('content-type', 'application/json');
        $req2->set_body(json_encode([
            'action_id' => $this->generateActionId('zero_man_full'),
            'test_name' => 'Zero Score Full Syllabus Mock',
            'max_marks' => 300,
            'test_scope' => 'full_syllabus',
            'physics_marks' => 0.0,
            'chemistry_marks' => 0.0,
            'math_bio_marks' => 0.0,
            'subject_stream' => 'JEE',
            'test_source' => 'Allen',
        ]));
        $resp2 = $controller->submitManualAttempt($req2);
        $this->assert($resp2->get_status() === 201, "Manual full syllabus with 0.0 marks accepted with HTTP 201");
        $dto2 = $resp2->get_data();
        $this->createdScoreIds[] = (int) $dto2['score_id'];
        $this->assert((float)$dto2['score_obtained'] === 0.0, "Manual full syllabus net score is 0.0");
        $this->assert((float)$dto2['score_percentage'] === 0.0, "Percentage is 0.0%");

        // 5c. Manual subject test with 0.0 score
        $req3 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req3->set_header('content-type', 'application/json');
        $req3->set_body(json_encode([
            'action_id' => $this->generateActionId('zero_man_sub'),
            'test_name' => 'Zero Score Subject Test',
            'max_marks' => 100,
            'test_scope' => 'subject_test',
            'subject_id' => 1,
            'score_obtained' => 0.0,
            'test_source' => 'PW',
        ]));
        $resp3 = $controller->submitManualAttempt($req3);
        $this->assert($resp3->get_status() === 201, "Manual subject test with 0.0 score accepted with HTTP 201");
        $dto3 = $resp3->get_data();
        $this->createdScoreIds[] = (int) $dto3['score_id'];
        $this->assert((float)$dto3['score_obtained'] === 0.0, "Manual subject test score is 0.0");
    }

    // =========================================================================
    // Test 6: Valid Negative Scores Accepted Within Scheme Bounds
    // =========================================================================
    protected function testValidNegativeScoresAndConfiguredMarking(): void {
        echo "\n[Test 6: Valid Negative Scores & Configured Marking]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Competitive Negative Marking Test', 5, 20);

        // 6a. External test: 0 correct, 2 incorrect (-1 mark each = -2.0), 3 unattempted
        $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req1->set_header('content-type', 'application/json');
        $req1->set_body(json_encode([
            'action_id' => $this->generateActionId('neg_ext'),
            'test_id' => $testId,
            'correct_count' => 0,
            'incorrect_count' => 2,
            'unattempted_count' => 3,
            'score_obtained' => -2.0, // Valid negative score!
            'time_taken_seconds' => 120,
        ]));
        $resp1 = $controller->submitAttempt($req1);
        $this->assert($resp1->get_status() === 201, "External test with -2.0 score accepted with HTTP 201");
        $dto1 = $resp1->get_data();
        $this->createdScoreIds[] = (int) $dto1['score_id'];
        $this->assert((float)$dto1['score_obtained'] === -2.0, "Score obtained is -2.0");
        $this->assert((float)$dto1['score_percentage'] === -10.0, "Percentage is -10.0% (-2/20 * 100)");

        // 6b. Manual full syllabus with negative subject mark (physics=-5.0, chemistry=15.0, math=0.0, total=10.0)
        $req2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req2->set_header('content-type', 'application/json');
        $req2->set_body(json_encode([
            'action_id' => $this->generateActionId('neg_man_submark'),
            'test_name' => 'JEE Mock with Negative Physics',
            'max_marks' => 300,
            'test_scope' => 'full_syllabus',
            'physics_marks' => -5.0,
            'chemistry_marks' => 15.0,
            'math_bio_marks' => 0.0,
            'subject_stream' => 'JEE',
            'test_source' => 'Aakash',
        ]));
        $resp2 = $controller->submitManualAttempt($req2);
        $this->assert($resp2->get_status() === 201, "Manual mock with negative subject mark accepted with HTTP 201");
        $dto2 = $resp2->get_data();
        $this->createdScoreIds[] = (int) $dto2['score_id'];
        $this->assert((float)$dto2['physics_marks'] === -5.0, "Negative physics mark (-5.0) preserved");
        $this->assert((float)$dto2['score_obtained'] === 10.0, "Net score obtained is 10.0 (-5 + 15 + 0)");

        // 6c. Manual full syllabus with net negative score (physics=-5, chem=-5, math=-5, total=-15)
        $req3 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req3->set_header('content-type', 'application/json');
        $req3->set_body(json_encode([
            'action_id' => $this->generateActionId('neg_man_netneg'),
            'test_name' => 'All Negative Full Syllabus Mock',
            'max_marks' => 300,
            'test_scope' => 'full_syllabus',
            'physics_marks' => -5.0,
            'chemistry_marks' => -5.0,
            'math_bio_marks' => -5.0,
            'subject_stream' => 'JEE',
            'test_source' => 'Other',
        ]));
        $resp3 = $controller->submitManualAttempt($req3);
        $this->assert($resp3->get_status() === 201, "Net negative full syllabus mock accepted with HTTP 201");
        $dto3 = $resp3->get_data();
        $this->createdScoreIds[] = (int) $dto3['score_id'];
        $this->assert((float)$dto3['score_obtained'] === -15.0, "Net negative score is -15.0");
        $this->assert((float)$dto3['score_percentage'] === -5.0, "Percentage is -5.0%");

        // 6d. Manual subject test with negative score (-8.0 on a 100 mark test)
        $req4 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req4->set_header('content-type', 'application/json');
        $req4->set_body(json_encode([
            'action_id' => $this->generateActionId('neg_man_subtest'),
            'test_name' => 'Negative Subject Test',
            'max_marks' => 100,
            'test_scope' => 'subject_test',
            'subject_id' => 1,
            'score_obtained' => -8.0,
            'test_source' => 'Self Practice',
        ]));
        $resp4 = $controller->submitManualAttempt($req4);
        $this->assert($resp4->get_status() === 201, "Manual subject test with -8.0 score accepted with HTTP 201");
        $dto4 = $resp4->get_data();
        $this->createdScoreIds[] = (int) $dto4['score_id'];
        $this->assert((float)$dto4['score_obtained'] === -8.0, "Manual subject test score is -8.0");
    }

    // =========================================================================
    // Test 7: Fractional Question Counts Rejection & Strict Bounds
    // =========================================================================
    protected function testFractionalCountsAndStrictValidation(): void {
        echo "\n[Test 7: Fractional Counts & Strict Validation]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Strict Bounds Test', 5, 20);

        // 7a. Fractional correct_count = 2.5 rejected (not cast to 2)
        $reqFrac1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqFrac1->set_header('content-type', 'application/json');
        $reqFrac1->set_body(json_encode([
            'action_id' => $this->generateActionId('frac_float'),
            'test_id' => $testId,
            'correct_count' => 2.5,
            'incorrect_count' => 2.5,
            'unattempted_count' => 0,
            'score_obtained' => 8.0,
        ]));
        $respFrac1 = $controller->submitAttempt($reqFrac1);
        $this->assert($respFrac1->get_status() === 400, "Fractional float count (2.5) rejected with HTTP 400");
        $this->assert(str_contains($respFrac1->get_data()['error'] ?? '', 'cannot be fractional'), "Error identifies fractional count rejection");

        // 7b. Fractional string correct_count = '3.5' rejected
        $reqFrac2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqFrac2->set_header('content-type', 'application/json');
        $reqFrac2->set_body(json_encode([
            'action_id' => $this->generateActionId('frac_str'),
            'test_id' => $testId,
            'correct_count' => '3.5',
            'incorrect_count' => 1,
            'unattempted_count' => 0.5,
            'score_obtained' => 10.0,
        ]));
        $respFrac2 = $controller->submitAttempt($reqFrac2);
        $this->assert($respFrac2->get_status() === 400, "Fractional string count ('3.5') rejected with HTTP 400");

        // 7c. Non-numeric score obtained
        $reqNonNum = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqNonNum->set_header('content-type', 'application/json');
        $reqNonNum->set_body(json_encode([
            'action_id' => $this->generateActionId('non_num'),
            'test_id' => $testId,
            'correct_count' => 3,
            'incorrect_count' => 2,
            'unattempted_count' => 0,
            'score_obtained' => 'not_a_number',
        ]));
        $respNonNum = $controller->submitAttempt($reqNonNum);
        $this->assert($respNonNum->get_status() === 400, "Non-numeric score rejected with HTTP 400");

        // 7d. Negative question count
        $reqNeg = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqNeg->set_header('content-type', 'application/json');
        $reqNeg->set_body(json_encode([
            'action_id' => $this->generateActionId('neg_cnt'),
            'test_id' => $testId,
            'correct_count' => -1,
            'incorrect_count' => 2,
            'unattempted_count' => 4,
            'score_obtained' => 4.0,
        ]));
        $respNeg = $controller->submitAttempt($reqNeg);
        $this->assert($respNeg->get_status() === 400, "Negative question count rejected with HTTP 400");

        // 7e. Count sum mismatch (3+1+0 = 4 != 5)
        $reqSum = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqSum->set_header('content-type', 'application/json');
        $reqSum->set_body(json_encode([
            'action_id' => $this->generateActionId('sum_mis'),
            'test_id' => $testId,
            'correct_count' => 3,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 11.0,
        ]));
        $respSum = $controller->submitAttempt($reqSum);
        $this->assert($respSum->get_status() === 400, "Count sum mismatch rejected with HTTP 400");

        // 7f. Score exceeding paper total score (25 on a 20 mark paper)
        $reqExceed = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqExceed->set_header('content-type', 'application/json');
        $reqExceed->set_body(json_encode([
            'action_id' => $this->generateActionId('exceed_tot'),
            'test_id' => $testId,
            'correct_count' => 5,
            'incorrect_count' => 0,
            'unattempted_count' => 0,
            'score_obtained' => 25.0,
        ]));
        $respExceed = $controller->submitAttempt($reqExceed);
        $this->assert($respExceed->get_status() === 400, "Score exceeding paper total rejected with HTTP 400");

        // 7g. Configured marking rule bounds:
        // When marking_rules are configured (+4, -1), student with 1 correct, 1 incorrect, 3 unattempted
        // cannot achieve 10 marks (max achievable is 1 * 4 = 4.0).
        $reqIncompat = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqIncompat->set_header('content-type', 'application/json');
        $reqIncompat->set_body(json_encode([
            'action_id' => $this->generateActionId('incompat_score'),
            'test_id' => $testId,
            'correct_count' => 1,
            'incorrect_count' => 1,
            'unattempted_count' => 3,
            'score_obtained' => 10.0,
            'marking_rules' => ['correct_marks' => 4.0, 'negative_marks' => 1.0],
        ]));
        $respIncompat = $controller->submitAttempt($reqIncompat);
        $this->assert($respIncompat->get_status() === 400, "Score exceeding scheme maximum achievable marks rejected with HTTP 400");

        // 7h. Full syllabus subject sum mismatch
        $reqSubSum = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqSubSum->set_header('content-type', 'application/json');
        $reqSubSum->set_body(json_encode([
            'action_id' => $this->generateActionId('sub_sum_mis'),
            'test_name' => 'Sum Mismatch Test',
            'max_marks' => 300,
            'test_scope' => 'full_syllabus',
            'physics_marks' => 50,
            'chemistry_marks' => 50,
            'math_bio_marks' => 50, // Sum = 150
            'score_obtained' => 200, // Client claims 200!
            'subject_stream' => 'JEE',
        ]));
        $respSubSum = $controller->submitManualAttempt($reqSubSum);
        $this->assert($respSubSum->get_status() === 400, "Full syllabus subject sum mismatch rejected with HTTP 400");
    }

    // =========================================================================
    // Test 8: Concurrency-Safe Attempt Identity & Conflicting Retries
    // =========================================================================
    protected function testAttemptIdentityAndConflictingRetries(): void {
        echo "\n[Test 8: Concurrency-Safe Attempt Identity & Conflicting Retries]\n";
        $controller = cnm_app(TestController::class);
        $studentA = $this->createTestUser('student');
        $studentB = $this->createTestUser('student');
        $this->grantTool($studentA, 'rise');
        $this->grantTool($studentB, 'rise');
        wp_set_current_user($studentA);

        $testId = $this->createTestDefinition('Identity Test', 5, 20);
        $actionId = $this->generateActionId('stable_act');

        global $wpdb;

        // 8a. Missing action_id rejected with HTTP 400
        $reqMissingAct = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqMissingAct->set_header('content-type', 'application/json');
        $reqMissingAct->set_body(json_encode([
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respMissingAct = $controller->submitAttempt($reqMissingAct);
        $this->assert($respMissingAct->get_status() === 400, "Missing action_id rejected with HTTP 400");
        $this->assert(str_contains($respMissingAct->get_data()['error'] ?? '', 'Missing required field: [action_id]'), "Error indicates missing action_id");

        // 8b. Initial valid submission with action_id
        $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req1->set_header('content-type', 'application/json');
        $payload1 = [
            'action_id' => $actionId,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'test_source' => 'Custom',
        ];
        $req1->set_body(json_encode($payload1));
        $resp1 = $controller->submitAttempt($req1);
        $this->assert($resp1->get_status() === 201, "Initial attempt submitted successfully (HTTP 201)");
        $dto1 = $resp1->get_data();
        $this->createdScoreIds[] = (int) $dto1['score_id'];

        // 8c. Conflicting retry: student mismatch (Student B tries to use Student A's action_id)
        wp_set_current_user($studentB);
        $reqCrossStudent = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqCrossStudent->set_header('content-type', 'application/json');
        $reqCrossStudent->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respCrossStudent = $controller->submitAttempt($reqCrossStudent);
        $this->assert($respCrossStudent->get_status() === 409, "Cross-student reuse of action_id returns HTTP 409 Conflict");
        $this->assert(str_contains($respCrossStudent->get_data()['error'] ?? '', 'cannot be reused across different students'), "Conflict error details student mismatch");

        // 8d. Conflicting retry: test ID mismatch on same action_id
        wp_set_current_user($studentA);
        $testIdOther = $this->createTestDefinition('Other Test Definition', 5, 20);
        $reqDiffTest = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqDiffTest->set_header('content-type', 'application/json');
        $reqDiffTest->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testIdOther,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respDiffTest = $controller->submitAttempt($reqDiffTest);
        $this->assert($respDiffTest->get_status() === 409, "Different test_id on same action_id returns HTTP 409 Conflict");
        $this->assert(str_contains($respDiffTest->get_data()['error'] ?? '', 'cannot be reused across different tests'), "Conflict error details test mismatch");

        // 8e. Conflicting retry: changed payload (different score / answers) on same action_id
        $reqDiffPayload = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqDiffPayload->set_header('content-type', 'application/json');
        $reqDiffPayload->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testId,
            'correct_count' => 5, // Changed from 4 to 5!
            'incorrect_count' => 0,
            'unattempted_count' => 0,
            'score_obtained' => 20.0,
        ]));
        $respDiffPayload = $controller->submitAttempt($reqDiffPayload);
        $this->assert($respDiffPayload->get_status() === 409, "Changed payload on same action_id returns HTTP 409 Conflict");
        $this->assert(str_contains($respDiffPayload->get_data()['error'] ?? '', 'Conflicting payload'), "Conflict error details payload mismatch");

        // 8f. Identical retry on same action_id returns original attempt without duplicating rows or XP
        $reqRetry = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqRetry->set_header('content-type', 'application/json');
        $reqRetry->set_body(json_encode($payload1));
        $respRetry = $controller->submitAttempt($reqRetry);
        $this->assert($respRetry->get_status() === 201, "Identical retry returns HTTP 201");
        $dtoRetry = $respRetry->get_data();
        $this->assert((int)$dtoRetry['score_id'] === (int)$dto1['score_id'], "Identical retry returns identical score_id ({$dto1['score_id']})");

        // Verify database counts
        $dbScoreCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentA));
        $this->assert($dbScoreCount === 1, "Exactly 1 attempt row in database after retry (no duplicate rows)");

        $outboxCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentA, $actionId));
        $this->assert($outboxCount === 1, "Exactly 1 outbox event in database after retry (no duplicate outbox)");

        $xpCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentA));
        $this->assert($xpCount === 1, "Exactly 1 XP transaction recorded after retry (no duplicate XP)");
    }

    // =========================================================================
    // Test 9: Parallel Submissions Concurrency
    // =========================================================================
    protected function testParallelSubmissionsConcurrency(): void {
        echo "\n[Test 9: Parallel Submissions Concurrency]\n";
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');

        $testId = $this->createTestDefinition('Parallel Submission Test', 5, 20);
        $parallelActionId = $this->generateActionId('parallel_act');

        $workerScript = __DIR__ . '/test_concurrency_worker.php';
        $phpBinary = PHP_BINARY ?: 'php';
        $loadedIni = php_ini_loaded_file();
        $iniFlag = ($loadedIni && file_exists($loadedIni)) ? ' -c "' . $loadedIni . '"' : '';

        $runUid = substr(md5(uniqid('par_', true)), 0, 8);
        $readyFile1 = sys_get_temp_dir() . "/f2f3_ready1_{$runUid}.tmp";
        $readyFile2 = sys_get_temp_dir() . "/f2f3_ready2_{$runUid}.tmp";
        $barrierFile = sys_get_temp_dir() . "/f2f3_barrier_{$runUid}.tmp";
        $outFile1 = sys_get_temp_dir() . "/f2f3_out1_{$runUid}.json";
        $outFile2 = sys_get_temp_dir() . "/f2f3_out2_{$runUid}.json";

        $payloadArray = [
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'action_id' => $parallelActionId
        ];
        $payloadB64 = base64_encode(json_encode($payloadArray));

        $cmd1 = sprintf(
            '"%s"%s "%s" --action=submit_test_attempt --student_id=%d --action_id=%s --payload_base64="%s" --ready_file="%s" --barrier_file="%s" --out_file="%s"',
            $phpBinary, $iniFlag, $workerScript, $studentId, $parallelActionId, $payloadB64, $readyFile1, $barrierFile, $outFile1
        );
        $cmd2 = sprintf(
            '"%s"%s "%s" --action=submit_test_attempt --student_id=%d --action_id=%s --payload_base64="%s" --ready_file="%s" --barrier_file="%s" --out_file="%s"',
            $phpBinary, $iniFlag, $workerScript, $studentId, $parallelActionId, $payloadB64, $readyFile2, $barrierFile, $outFile2
        );

        $p1 = proc_open($cmd1, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes1);
        $p2 = proc_open($cmd2, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes2);

        // Wait for both worker processes to reach the barrier
        $waitStart = microtime(true);
        while ((!file_exists($readyFile1) || !file_exists($readyFile2)) && (microtime(true) - $waitStart < 6.0)) {
            usleep(1000);
        }

        // Release barrier: both workers strike at identical sub-millisecond instant
        touch($barrierFile);

        proc_close($p1);
        proc_close($p2);

        $res1 = file_exists($outFile1) ? json_decode(file_get_contents($outFile1), true) : null;
        $res2 = file_exists($outFile2) ? json_decode(file_get_contents($outFile2), true) : null;

        @unlink($barrierFile);
        @unlink($readyFile1);
        @unlink($readyFile2);
        @unlink($outFile1);
        @unlink($outFile2);

        $this->assert($res1 !== null && $res2 !== null, "Both parallel worker output files were generated");
        $this->assert(($res1['success'] ?? false) === true && ($res2['success'] ?? false) === true, "Both parallel submissions succeeded cleanly", "res1: " . json_encode($res1) . " | res2: " . json_encode($res2));

        $scoreId1 = (int) ($res1['data']['score_id'] ?? 0);
        $scoreId2 = (int) ($res2['data']['score_id'] ?? 0);
        $this->assert($scoreId1 > 0 && $scoreId1 === $scoreId2, "Both workers returned identical score_id ({$scoreId1})");
        $this->createdScoreIds[] = $scoreId1;

        // Verify database counts
        global $wpdb;
        $dbScoreCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $this->assert($dbScoreCount === 1, "Exactly 1 attempt row in database after parallel execution");

        $outboxCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $parallelActionId));
        $this->assert($outboxCount === 1, "Exactly 1 outbox event in database after parallel execution");

        $xpCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentId));
        $this->assert($xpCount === 1, "Exactly 1 XP transaction awarded after parallel execution");
    }

    // =========================================================================
    // Test 10: Atomic Attempt Acceptance & Failure Recovery
    // =========================================================================
    protected function testAtomicAcceptanceAndFailureRecovery(): void {
        echo "\n[Test 10: Atomic Attempt Acceptance & Failure Recovery]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Atomicity Recovery Test', 5, 20);
        global $wpdb;

        // 10a. Fault Injection Point 1: Crash after attempt insertion before commit
        $actionCrash1 = $this->generateActionId('crash_insert');
        $reqCrash1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqCrash1->set_header('content-type', 'application/json');
        $reqCrash1->set_body(json_encode([
            'action_id' => $actionCrash1,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'test_inject_after_attempt_insert' => true, // Trigger rollback!
        ]));
        $respCrash1 = $controller->submitAttempt($reqCrash1);
        $this->assert($respCrash1->get_status() === 400, "Injected crash before commit returns error status");

        // Verify transaction was rolled back: 0 rows in test_scores, 0 in outbox
        $scoreCountRollback = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $outboxCountRollback = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionCrash1));
        $this->assert($scoreCountRollback === 0, "Zero test score rows in database after rolled back insert");
        $this->assert($outboxCountRollback === 0, "Zero outbox event rows in database after rolled back insert");

        // 10b. Fault Injection Point 2: Crash during downstream processing (after attempt & outbox committed)
        $actionCrash2 = $this->generateActionId('crash_downstream');
        $reqCrash2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqCrash2->set_header('content-type', 'application/json');
        $reqCrash2->set_body(json_encode([
            'action_id' => $actionCrash2,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'test_inject_during_downstream' => true, // Injected crash during downstream!
        ]));
        $respCrash2 = $controller->submitAttempt($reqCrash2);
        $this->assert($respCrash2->get_status() === 400, "Injected downstream crash returns error status");

        // Verify attempt and outbox WERE persisted atomically before downstream crash
        $outboxRow = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s",
            $studentId, $actionCrash2
        ), ARRAY_A);
        $this->assert(!empty($outboxRow), "Outbox event persisted atomically before downstream crash");
        $this->assert(in_array($outboxRow['status'], ['pending', 'retryable'], true), "Outbox status is pending/retryable due to incomplete downstream work");

        $scoreIdCommitted = (int) $wpdb->get_var($wpdb->prepare("SELECT score_id FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d ORDER BY score_id DESC LIMIT 1", $studentId));
        $this->assert($scoreIdCommitted > 0, "Test score row persisted atomically ({$scoreIdCommitted})");
        $this->createdScoreIds[] = $scoreIdCommitted;

        $xpCountBeforeRetry = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentId));
        $this->assert($xpCountBeforeRetry === 1, "Exactly 1 XP transaction recorded before crash");

        // 10c. Retry recovery: identical retry with same actionId recovers downstream work without duplicate score or XP
        $reqRecover = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqRecover->set_header('content-type', 'application/json');
        $reqRecover->set_body(json_encode([
            'action_id' => $actionCrash2,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            // no injection flags
        ]));
        $respRecover = $controller->submitAttempt($reqRecover);
        $this->assert($respRecover->get_status() === 201, "Retry recovery succeeds with HTTP 201");
        $dtoRecovered = $respRecover->get_data();
        $this->assert((int)$dtoRecovered['score_id'] === $scoreIdCommitted, "Retry returns original score_id ({$scoreIdCommitted})");

        // Outbox event is now 'completed'
        $outboxUpdated = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
            $outboxRow['id']
        ), ARRAY_A);
        $this->assert($outboxUpdated['status'] === 'completed', "Outbox status recovered to 'completed'");
        $receipts = json_decode((string)$outboxUpdated['consumer_receipts'], true) ?: [];
        $this->assert(in_array('awardXP', $receipts, true), "Consumer receipts include awardXP");
        $this->assert(in_array('analysis', $receipts, true), "Consumer receipts include analysis");
        $this->assert(in_array('dispatchDomainEvent', $receipts, true), "Consumer receipts include dispatchDomainEvent");

        // Zero duplicate DB scores and zero duplicate XP
        $finalScoreCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $finalXpCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentId));
        $this->assert($finalScoreCount === 1, "Test score count remains strictly 1 (no duplicate attempt)");
        $this->assert($finalXpCount === 1, "XP transaction count remains strictly 1 (no duplicate XP)");
    }

    // =========================================================================
    // Test 11: Downstream Compatibility & Attribution
    // =========================================================================
    protected function testDownstreamCompatibilityAndAttribution(): void {
        echo "\n[Test 11: Downstream Compatibility & Attribution]\n";
        $controller = cnm_app(TestController::class);
        $weaknessRepo = cnm_app(WeaknessRepository::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        // Create test definition with subject_id=2 (Physics), topic_id=1, sub_topic_id=1
        $testId = $this->createTestDefinition('Linked Academic Practice Test', 5, 20, 2, 1, 1);

        // Submit 3 externally logged attempts linked to this test definition:
        // 1) Positive score: 5 correct, 0 incorrect, 0 unattempted, score 20.0 (100.0%)
        $reqPos = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqPos->set_header('content-type', 'application/json');
        $reqPos->set_body(json_encode([
            'action_id' => $this->generateActionId('attrib_pos'),
            'test_id' => $testId,
            'correct_count' => 5,
            'incorrect_count' => 0,
            'unattempted_count' => 0,
            'score_obtained' => 20.0,
        ]));
        $respPos = $controller->submitAttempt($reqPos);
        $this->assert($respPos->get_status() === 201, "Linked positive attempt submitted successfully");
        $dtoPos = $respPos->get_data();
        $this->createdScoreIds[] = (int) $dtoPos['score_id'];

        // 2) Zero score: 0 correct, 0 incorrect, 5 unattempted, score 0.0 (0.0%)
        $reqZero = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqZero->set_header('content-type', 'application/json');
        $reqZero->set_body(json_encode([
            'action_id' => $this->generateActionId('attrib_zero'),
            'test_id' => $testId,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'unattempted_count' => 5,
            'score_obtained' => 0.0,
        ]));
        $respZero = $controller->submitAttempt($reqZero);
        $this->assert($respZero->get_status() === 201, "Linked zero attempt submitted successfully");
        $dtoZero = $respZero->get_data();
        $this->createdScoreIds[] = (int) $dtoZero['score_id'];

        // 3) Negative score: 0 correct, 1 incorrect, 4 unattempted, score -4.0 (-20.0%)
        $reqNeg = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqNeg->set_header('content-type', 'application/json');
        $reqNeg->set_body(json_encode([
            'action_id' => $this->generateActionId('attrib_neg'),
            'test_id' => $testId,
            'correct_count' => 0,
            'incorrect_count' => 1,
            'unattempted_count' => 4,
            'score_obtained' => -4.0,
        ]));
        $respNeg = $controller->submitAttempt($reqNeg);
        $this->assert($respNeg->get_status() === 201, "Linked negative attempt submitted successfully");
        $dtoNeg = $respNeg->get_data();
        $this->createdScoreIds[] = (int) $dtoNeg['score_id'];

        // 11a. Verify definition metadata was populated on score rows
        global $wpdb;
        $scoreRow = $wpdb->get_row($wpdb->prepare(
            "SELECT subject_id, topic_id, sub_topic_id, test_name_custom, test_scope, test_type FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = %d",
            $dtoPos['score_id']
        ), ARRAY_A);
        $this->assert((int)$scoreRow['subject_id'] === 2, "Attempt has subject_id = 2 (Physics)");
        $this->assert((int)$scoreRow['sub_topic_id'] === 1, "Attempt has sub_topic_id = 1");
        $this->assert($scoreRow['test_name_custom'] === 'Linked Academic Practice Test', "Attempt has test_name_custom populated");

        // 11b. Verify TestRepository::getStatsSummary / REST GET /cnm-dashboard/v1/tests/summary
        $reqSummary = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/summary');
        $respSummary = $controller->getSummary($reqSummary);
        $this->assert($respSummary->get_status() === 200, "REST getSummary returns HTTP 200");
        $summaryData = $respSummary->get_data();
        $totalTestsTaken = $summaryData['total_tests_taken'] ?? ($summaryData['total_tests'] ?? 0);
        $this->assert((int)$totalTestsTaken === 3, "Total tests count is 3");

        // Check subject breakdown for Physics
        $performanceBySubject = $summaryData['performance_by_subject'] ?? ($summaryData['subject_breakdown'] ?? []);
        $physicsFound = false;
        foreach ($performanceBySubject as $sb) {
            if (strtolower($sb['subject_name']) === 'physics') {
                $physicsFound = true;
                $this->assert((int)$sb['test_count'] === 3, "Physics subject breakdown has 3 tests");
                // Average percentage = (100.0 + 0.0 + (-20.0)) / 3 = 80.0 / 3 = 26.67%
                $expectedAvg = (100.0 + 0.0 - 20.0) / 3.0;
                $this->assert(abs((float)$sb['avg_percentage'] - $expectedAvg) < 0.1, "Physics avg percentage accurately reflects positive, zero, and negative scores ({$sb['avg_percentage']}%)");
            }
        }
        $this->assert($physicsFound, "Physics subject present in summary breakdown");

        // 11c. Verify WeaknessRepository::getSubTopicAttempts returns positive, zero, and negative linked results
        $subTopicAttempts = $weaknessRepo->getSubTopicAttempts($studentId, 1, 5);
        $this->assert(count($subTopicAttempts) === 3, "WeaknessRepository::getSubTopicAttempts returns all 3 linked attempts");

        $percentages = array_map(function($a) { return (float) $a->score_percentage; }, $subTopicAttempts);
        $this->assert(in_array(100.0, $percentages, true), "Positive percentage (100.0%) in subtopic attempts");
        $this->assert(in_array(0.0, $percentages, true), "Zero percentage (0.0%) in subtopic attempts");
        $this->assert(in_array(-20.0, $percentages, true), "Negative percentage (-20.0%) in subtopic attempts");
    }

    // =========================================================================
    // Test 12: Cross-Student Access & Entitlements
    // =========================================================================
    protected function testCrossStudentAccessAndEntitlements(): void {
        echo "\n[Test 12: Cross-Student Access & Entitlements]\n";
        $controller = cnm_app(TestController::class);

        $studentA = $this->createTestUser('student');
        $studentB = $this->createTestUser('student');
        $unentitledStudent = $this->createTestUser('student');

        $this->grantTool($studentA, 'rise');
        $this->grantTool($studentB, 'rise');
        // $unentitledStudent has NO tool access

        $testId = $this->createTestDefinition('Access Control Test', 5, 20);

        // Student A logs an attempt
        wp_set_current_user($studentA);
        $reqA = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqA->set_header('content-type', 'application/json');
        $reqA->set_body(json_encode([
            'action_id' => $this->generateActionId('access_sub'),
            'test_id' => $testId,
            'correct_count' => 3,
            'incorrect_count' => 2,
            'unattempted_count' => 0,
            'score_obtained' => 10.0,
        ]));
        $respA = $controller->submitAttempt($reqA);
        $dtoA = $respA->get_data();
        $this->createdScoreIds[] = (int) $dtoA['score_id'];

        // 12a. Cross-student Read: Student B attempts to read Student A's history
        wp_set_current_user($studentB);
        $reqHistory = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/history');
        $reqHistory->set_param('student_id', $studentA);
        $respHistory = $controller->getHistory($reqHistory);
        $this->assert($respHistory->get_status() === 403, "Cross-student getHistory returns HTTP 403");

        // 12b. Cross-student Read: Student B attempts to read Student A's attempt details
        $reqDetail = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/' . $dtoA['score_id']);
        $reqDetail->set_param('id', $dtoA['score_id']);
        $respDetail = $controller->getAttemptDetailRest($reqDetail);
        $this->assert($respDetail->get_status() === 403, "Cross-student getAttemptDetailRest returns HTTP 403");

        // 12c. Cross-student Write: Student B attempts to submit attempt for Student A
        $reqWrite = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqWrite->set_param('student_id', $studentA);
        $reqWrite->set_body(json_encode([
            'action_id' => $this->generateActionId('cross_wr'),
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respWrite = $controller->submitAttempt($reqWrite);
        $this->assert($respWrite->get_status() === 403, "Cross-student submitAttempt returns HTTP 403");

        // 12d. Unentitled student cannot read their own summary or submit
        wp_set_current_user($unentitledStudent);
        $reqSummary = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/summary');
        $respSummary = $controller->getSummary($reqSummary);
        $this->assert($respSummary->get_status() === 403, "Unentitled student getSummary returns HTTP 403");

        $reqUnentitledSubmit = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqUnentitledSubmit->set_body(json_encode([
            'action_id' => $this->generateActionId('unent_sub'),
            'test_id' => $testId,
            'correct_count' => 5,
            'incorrect_count' => 0,
            'unattempted_count' => 0,
            'score_obtained' => 20.0,
        ]));
        $respUnentitledSubmit = $controller->submitAttempt($reqUnentitledSubmit);
        $this->assert($respUnentitledSubmit->get_status() === 403, "Unentitled student submitAttempt returns HTTP 403");

        // 12e. Parent mapped to student can read, but cannot submit
        $parentId = $this->createTestUser('parent');
        global $wpdb;
        $wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
            'parent_id' => $parentId,
            'student_id' => $studentA,
            'created_at' => current_time('mysql'),
        ]);

        wp_set_current_user($parentId);
        $reqParentRead = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/' . $dtoA['score_id']);
        $reqParentRead->set_param('id', $dtoA['score_id']);
        $respParentRead = $controller->getAttemptDetailRest($reqParentRead);
        $this->assert($respParentRead->get_status() === 200, "Mapped parent can read student attempt (HTTP 200)");

        $reqParentWrite = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqParentWrite->set_param('student_id', $studentA);
        $reqParentWrite->set_body(json_encode([
            'action_id' => $this->generateActionId('parent_wr'),
            'test_id' => $testId,
            'correct_count' => 5,
            'incorrect_count' => 0,
            'unattempted_count' => 0,
            'score_obtained' => 20.0,
        ]));
        $respParentWrite = $controller->submitAttempt($reqParentWrite);
        $this->assert($respParentWrite->get_status() === 403, "Mapped parent cannot submit test for student (HTTP 403)");
    }

    // =========================================================================
    // Test 13: Mock Autopsy Linkage
    // =========================================================================
    protected function testMockAutopsyLinkage(): void {
        echo "\n[Test 13: Mock Autopsy Linkage]\n";
        $controller = cnm_app(TestController::class);
        $autopsyRepo = cnm_app(MockAutopsyRepository::class);

        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'refocus');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Mock Autopsy Linked Test', 10, 40);

        // 13a. Create 3 test attempts: positive (20.0), zero (0.0), and negative (-4.0) via REST
        $reqPos = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqPos->set_header('content-type', 'application/json');
        $reqPos->set_body(json_encode([
            'action_id' => $this->generateActionId('autopsy_pos'),
            'test_id' => $testId,
            'correct_count' => 6,
            'incorrect_count' => 4,
            'unattempted_count' => 0,
            'score_obtained' => 20.0,
        ]));
        $respPos = $controller->submitAttempt($reqPos);
        $dtoPos = $respPos->get_data();
        $this->createdScoreIds[] = (int) $dtoPos['score_id'];

        $reqZero = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqZero->set_header('content-type', 'application/json');
        $reqZero->set_body(json_encode([
            'action_id' => $this->generateActionId('autopsy_zero'),
            'test_id' => $testId,
            'correct_count' => 0,
            'incorrect_count' => 0,
            'unattempted_count' => 10,
            'score_obtained' => 0.0,
        ]));
        $respZero = $controller->submitAttempt($reqZero);
        $dtoZero = $respZero->get_data();
        $this->createdScoreIds[] = (int) $dtoZero['score_id'];

        $reqNeg = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqNeg->set_header('content-type', 'application/json');
        $reqNeg->set_body(json_encode([
            'action_id' => $this->generateActionId('autopsy_neg'),
            'test_id' => $testId,
            'correct_count' => 0,
            'incorrect_count' => 1,
            'unattempted_count' => 9,
            'score_obtained' => -4.0,
        ]));
        $respNeg = $controller->submitAttempt($reqNeg);
        $dtoNeg = $respNeg->get_data();
        $this->createdScoreIds[] = (int) $dtoNeg['score_id'];

        // 13b. MockAutopsyRepository::getStudentTests returns all 3 attempts
        $tests = $autopsyRepo->getStudentTests($studentId);
        $this->assert(count($tests) === 3, "Mock Autopsy getStudentTests returns exactly 3 attempts");

        $scoreIds = array_column($tests, 'score_id');
        $this->assert(in_array((int)$dtoPos['score_id'], $scoreIds, true), "Positive score attempt in autopsy test list");
        $this->assert(in_array((int)$dtoZero['score_id'], $scoreIds, true), "Zero score attempt in autopsy test list");
        $this->assert(in_array((int)$dtoNeg['score_id'], $scoreIds, true), "Negative score attempt in autopsy test list");

        // 13c. MockAutopsyRepository::getTestScore returns exact scores
        $scoreZero = $autopsyRepo->getTestScore((int)$dtoZero['score_id'], $studentId);
        $this->assert($scoreZero !== null && (float)$scoreZero['score_obtained'] === 0.0, "Autopsy getTestScore accurately reflects zero score (0.0)");

        $scoreNeg = $autopsyRepo->getTestScore((int)$dtoNeg['score_id'], $studentId);
        $this->assert($scoreNeg !== null && (float)$scoreNeg['score_obtained'] === -4.0, "Autopsy getTestScore accurately reflects negative score (-4.0)");

        // 13d. Create autopsy records linked to zero-score and negative-score tests
        $autopsyZero = $autopsyRepo->getOrCreateAutopsy((int)$dtoZero['score_id'], $studentId);
        $this->assert(!empty($autopsyZero['autopsy_uid']), "Autopsy successfully created for zero-score test attempt");
        $this->createdAutopsyIds[] = (int) $autopsyZero['id'];

        $autopsyNeg = $autopsyRepo->getOrCreateAutopsy((int)$dtoNeg['score_id'], $studentId);
        $this->assert(!empty($autopsyNeg['autopsy_uid']), "Autopsy successfully created for negative-score test attempt");
        $this->createdAutopsyIds[] = (int) $autopsyNeg['id'];

        // Ownership enforcement: another student cannot create/get autopsy for these score IDs
        $otherStudent = $this->createTestUser('student');
        $this->grantTool($otherStudent, 'refocus');

        $caughtCrossAutopsy = false;
        try {
            $autopsyRepo->getOrCreateAutopsy((int)$dtoZero['score_id'], $otherStudent);
        } catch (Exception $e) {
            $caughtCrossAutopsy = true;
            $this->assert($e->getCode() === 403, "Cross-student autopsy creation throws HTTP 403 Exception");
        }
        $this->assert($caughtCrossAutopsy, "MockAutopsyRepository prevents cross-student autopsy creation");
    }

    // =========================================================================
    // Test 14: Process Termination Without Resubmission
    // =========================================================================
    protected function testProcessTerminationWithoutResubmission(): void {
        echo "\n[Test 14: Process Termination Without Resubmission]\n";
        global $wpdb;
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Termination Recovery Test', 5, 20);
        $actionId = $this->generateActionId('term_rec');

        // Simulate request that persisted attempt & outbox atomically, but process terminated before completing downstream
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req->set_header('content-type', 'application/json');
        $req->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'test_inject_during_downstream' => true,
        ]));
        $resp = $controller->submitAttempt($req);
        $this->assert($resp->get_status() === 400, "Initial request simulated crash during downstream");

        $outboxRow = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s",
            $studentId, $actionId
        ), ARRAY_A);
        $this->assert(!empty($outboxRow), "Outbox event persisted before termination");
        $this->assert($outboxRow['status'] !== 'completed', "Outbox event unfinished after termination");

        $scoreIdCommitted = (int) $wpdb->get_var($wpdb->prepare("SELECT score_id FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d ORDER BY score_id DESC LIMIT 1", $studentId));
        $this->assert($scoreIdCommitted > 0, "Attempt persisted atomically before process termination");
        $this->createdScoreIds[] = $scoreIdCommitted;

        // The student NEVER resubmits!
        // Instead, the scheduled background worker runs independently
        $outboxWorker = cnm_app(OutboxWorkerService::class);
        
        // Remove the test crash hook from the stored payload to simulate real worker processing in new process
        $payload = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT payload FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d", $outboxRow['id'])), true);
        unset($payload['test_inject_during_downstream']);
        $wpdb->update("{$wpdb->prefix}cnm_outbox_events", ['payload' => json_encode($payload)], ['id' => $outboxRow['id']]);

        $batchResult = $outboxWorker->runScheduledWorker(10, 300, ['student_id' => $studentId, 'job_ids' => [(int)$outboxRow['id']]]);
        $this->assert($batchResult['succeeded'] >= 1, "Scheduled worker successfully recovered unfinished job without resubmission");

        $outboxUpdated = $wpdb->get_row($wpdb->prepare(
            "SELECT status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d",
            $outboxRow['id']
        ), ARRAY_A);
        $this->assert($outboxUpdated['status'] === 'completed', "Outbox status recovered to completed by scheduled worker");
        $receipts = json_decode((string)$outboxUpdated['consumer_receipts'], true) ?: [];
        $this->assert(in_array('awardXP', $receipts, true), "Receipts contain awardXP");
        $this->assert(in_array('analysis', $receipts, true), "Receipts contain analysis");
        $this->assert(in_array('dispatchDomainEvent', $receipts, true), "Receipts contain dispatchDomainEvent");

        // Verify exactly 1 XP transaction recorded and 1 attempt row
        $scoreCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $xpCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentId));
        $this->assert($scoreCount === 1, "Exactly 1 attempt row exists");
        $this->assert($xpCount === 1, "Exactly 1 XP transaction recorded");

        // Idempotent re-run of worker
        $outboxWorker->runScheduledWorker(10, 300, ['student_id' => $studentId, 'job_ids' => [(int)$outboxRow['id']]]);
        $xpCountAfter = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentId));
        $this->assert($xpCountAfter === 1, "Worker re-run does not duplicate XP");
    }

    // =========================================================================
    // Test 15: Worker-Versus-Request Races
    // =========================================================================
    protected function testWorkerVersusRequestRaces(): void {
        echo "\n[Test 15: Worker-Versus-Request Races & Stale Claim Prevention]\n";
        global $wpdb;
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');

        $outboxWorker = cnm_app(OutboxWorkerService::class);
        $actionId = $this->generateActionId('race_test');
        $now = current_time('mysql');
        $leaseExpiry = date('Y-m-d H:i:s', current_time('timestamp') + 300);
        $legitToken = wp_generate_uuid4();

        // Simulate job claimed by Worker A
        $wpdb->insert("{$wpdb->prefix}cnm_outbox_events", [
            'event_uuid' => wp_generate_uuid4(),
            'action_id' => $actionId,
            'student_id' => $studentId,
            'tool_type' => 'test_attempt',
            'tool_key' => '1',
            'event_type' => 'test_attempt_submitted',
            'payload' => json_encode(['score_id' => 99999, 'student_id' => $studentId]),
            'payload_hash' => hash('sha256', 'race_payload'),
            'status' => 'claimed',
            'claimed_by' => 'worker_A',
            'claim_token' => $legitToken,
            'claimed_at' => $now,
            'lease_expires_at' => $leaseExpiry,
            'consumer_receipts' => json_encode([]),
            'scheduled_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $jobId = (int) $wpdb->insert_id;

        // Concurrent Worker B attempts to process the job with stale/forged token
        $forgedToken = wp_generate_uuid4();
        $fakeJob = (object) [
            'id' => $jobId,
            'student_id' => $studentId,
            'tool_type' => 'test_attempt',
            'event_type' => 'test_attempt_submitted',
            'payload' => json_encode(['score_id' => 99999, 'student_id' => $studentId]),
            'claim_token' => $forgedToken,
            'status' => 'claimed',
        ];

        $caughtStale = false;
        try {
            $outboxWorker->processJob($fakeJob, $forgedToken);
        } catch (Exception $e) {
            $caughtStale = true;
            $this->assert(str_contains($e->getMessage(), 'stale worker or invalid claim token'), "processJob rejects worker with forged claim token");
        }
        $this->assert($caughtStale, "Stale worker processing was rejected");

        // Verify unauthorized receipt cannot be recorded with forged token
        $receiptWritten = $outboxWorker->recordConsumerReceipt($jobId, $forgedToken, 'awardXP');
        $this->assert($receiptWritten === false, "recordConsumerReceipt returns false for invalid claim token");

        // Verify job cannot be completed with forged token
        $completed = $outboxWorker->markJobCompleted($jobId, $forgedToken);
        $this->assert($completed === false, "markJobCompleted returns false for invalid claim token");

        // Verify job remains claimed by Worker A with empty receipts
        $checkRow = $wpdb->get_row($wpdb->prepare("SELECT status, claim_token, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE id = %d", $jobId), ARRAY_A);
        $this->assert($checkRow['status'] === 'claimed', "Job remains claimed by Worker A");
        $this->assert($checkRow['claim_token'] === $legitToken, "Job claim token remains intact");
        $receipts = json_decode((string)$checkRow['consumer_receipts'], true) ?: [];
        $this->assert(empty($receipts), "No unauthorized consumer receipts written");
    }

    // =========================================================================
    // Test 16: Advisory Lock Acquisition Failure
    // =========================================================================
    protected function testAdvisoryLockAcquisitionFailure(): void {
        echo "\n[Test 16: Advisory Lock Acquisition Failure]\n";
        global $wpdb;
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Lock Failure Test', 5, 20);
        $actionId = $this->generateActionId('lock_fail');
        $lockName = "test_attempt_action_{$studentId}_" . md5($actionId);

        // Pre-acquire the lock on an independent connection (Connection A)
        $connA = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $lockResA = (int) $connA->get_var($connA->prepare("SELECT GET_LOCK(%s, 0)", $lockName));
        $this->assert($lockResA === 1, "Connection A successfully acquired lock '{$lockName}'");

        // Now submit attempt on Connection B (main request) with lock_timeout=0
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req->set_header('content-type', 'application/json');
        $req->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'lock_timeout' => 0, // Immediately fail on lock contention!
        ]));
        $resp = $controller->submitAttempt($req);
        $this->assert($resp->get_status() === 400, "Lock contention returns HTTP 400 error status");
        $this->assert(str_contains($resp->get_data()['error'], 'Failed to acquire attempt lock'), "Error explains lock acquisition failure");

        // Release lock from Connection A
        $relRes = (int) $connA->get_var($connA->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        $this->assert($relRes === 1, "Connection A released advisory lock");

        // Verify zero attempts or outbox rows were inserted on failed lock
        $scoreCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $outboxCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionId));
        $this->assert($scoreCount === 0, "Zero attempt rows inserted after failed lock acquisition");
        $this->assert($outboxCount === 0, "Zero outbox event rows inserted after failed lock acquisition");
    }

    // =========================================================================
    // Test 17: Coordinated Outer Transaction Support
    // =========================================================================
    protected function testCoordinatedOuterTransactionSupport(): void {
        echo "\n[Test 17: Coordinated Outer Transaction Support]\n";
        global $wpdb;
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Outer Tx Test', 5, 20);
        $entRepo = new EntitlementRepository();

        // 17a. Outer Transaction Rollback
        $entRepo->beginTransaction(); // Outer transaction owner = EntitlementRepository
        $actionRollback = $this->generateActionId('outer_rb');
        $reqRollback = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqRollback->set_header('content-type', 'application/json');
        $reqRollback->set_body(json_encode([
            'action_id' => $actionRollback,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respRollback = $controller->submitAttempt($reqRollback);
        $this->assert($respRollback->get_status() === 201, "Attempt accepted inside outer transaction");

        // Roll back the outer transaction!
        $entRepo->rollbackTransaction();

        // Verify attempt and outbox were rolled back with outer transaction
        $scoreCountRb = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $outboxCountRb = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionRollback));
        $this->assert($scoreCountRb === 0, "Attempt score rolled back by outer transaction rollback");
        $this->assert($outboxCountRb === 0, "Outbox event rolled back by outer transaction rollback");

        // 17b. Outer Transaction Commit
        $entRepo->beginTransaction();
        $actionCommit = $this->generateActionId('outer_cm');
        $reqCommit = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqCommit->set_header('content-type', 'application/json');
        $reqCommit->set_body(json_encode([
            'action_id' => $actionCommit,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respCommit = $controller->submitAttempt($reqCommit);
        $this->assert($respCommit->get_status() === 201, "Second attempt accepted inside outer transaction");
        $scoreIdCommit = (int) $respCommit->get_data()['score_id'];
        $this->createdScoreIds[] = $scoreIdCommit;

        // Commit outer transaction
        $entRepo->commitTransaction();

        $scoreCountCm = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $outboxCountCm = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionCommit));
        $this->assert($scoreCountCm === 1, "Attempt score durably committed with outer transaction commit");
        $this->assert($outboxCountCm === 1, "Outbox event durably committed with outer transaction commit");
    }

    // =========================================================================
    // Test 18: Forged Marking Rules & Absolute Maximum Enforcement
    // =========================================================================
    protected function testForgedMarkingRulesAndAbsoluteMaximum(): void {
        echo "\n[Test 18: Forged Marking Rules & Absolute Maximum Enforcement]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Scheme Marking Test', 5, 20);

        // Register authoritative scheme rules for testId
        TestService::registerMarkingScheme($testId, [1=>'A', 2=>'B', 3=>'C', 4=>'D', 5=>'A'], [
            'correct_marks' => 4.0,
            'negative_marks' => 1.0,
            'unattempted_marks' => 0.0,
        ]);

        // 18a. Attacker supplies forged marking rules (correct_marks = 10.0 instead of 4.0)
        $actionForge = $this->generateActionId('forge_rules');
        $reqForge = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqForge->set_header('content-type', 'application/json');
        $reqForge->set_body(json_encode([
            'action_id' => $actionForge,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 39.0, // 4 * 10 - 1 = 39
            'marking_rules' => [
                'correct_marks' => 10.0,
                'negative_marks' => 1.0,
            ],
        ]));
        $respForge = $controller->submitAttempt($reqForge);
        $this->assert($respForge->get_status() === 400, "Forged marking rules override rejected with HTTP 400");
        $this->assert(str_contains($respForge->get_data()['error'], 'Request-supplied marking rules cannot override authoritative marking rules') || str_contains($respForge->get_data()['error'], 'cannot exceed total score'), "Error explains forged rules rejection");

        // 18b. Score exceeds paper's absolute maximum (total_score = 20, submitted = 25)
        $actionOverMax = $this->generateActionId('over_max');
        $reqOverMax = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqOverMax->set_header('content-type', 'application/json');
        $reqOverMax->set_body(json_encode([
            'action_id' => $actionOverMax,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 25.0,
        ]));
        $respOverMax = $controller->submitAttempt($reqOverMax);
        $this->assert($respOverMax->get_status() === 400, "Score exceeding paper total rejected with HTTP 400");
        $this->assert(str_contains($respOverMax->get_data()['error'], 'cannot exceed total score'), "Error explains absolute maximum enforcement");

        // 18c. Known uniform scheme score calculation validation: correct=4, incorrect=1, scheme gives 4*4 - 1*1 = 15.0
        $actionFormulaMismatch = $this->generateActionId('mismatch_formula');
        $reqMismatch = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqMismatch->set_header('content-type', 'application/json');
        $reqMismatch->set_body(json_encode([
            'action_id' => $actionFormulaMismatch,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 14.0, // Scheme calculates 15.0!
        ]));
        $respMismatch = $controller->submitAttempt($reqMismatch);
        $this->assert($respMismatch->get_status() === 400, "Score not matching scheme calculation rejected with HTTP 400");
        $this->assert(str_contains($respMismatch->get_data()['error'], 'does not match authoritative scheme calculation'), "Error explains scheme calculation mismatch");

        // 18d. Authoritative valid score = 15.0 accepted with trusted_scheme
        $actionValid = $this->generateActionId('valid_scheme');
        $reqValid = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqValid->set_header('content-type', 'application/json');
        $reqValid->set_body(json_encode([
            'action_id' => $actionValid,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respValid = $controller->submitAttempt($reqValid);
        $this->assert($respValid->get_status() === 201, "[Controller REST Request] Valid authoritative scheme score accepted with HTTP 201");
        $this->assert($respValid->get_data()['validation_mode'] === 'trusted_scheme', "Authoritative scheme sets validation_mode = 'trusted_scheme'");
        $this->createdScoreIds[] = (int) $respValid->get_data()['score_id'];

        // 18e. Client-supplied marking rules must NEVER produce trusted_scheme
        $testExternalId = $this->createTestDefinition('Client Rules External Test', 5, 20);
        $actionClientRules = $this->generateActionId('client_rules');
        $reqClientRules = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqClientRules->set_header('content-type', 'application/json');
        $reqClientRules->set_body(json_encode([
            'action_id' => $actionClientRules,
            'test_id' => $testExternalId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'marking_rules' => [
                'correct_marks' => 4.0,
                'negative_marks' => 1.0,
            ],
        ]));
        $respClientRules = $controller->submitAttempt($reqClientRules);
        $this->assert($respClientRules->get_status() === 201, "[Controller REST Request] Client-reported marking rules accepted with HTTP 201");
        $this->assert($respClientRules->get_data()['validation_mode'] === 'unverified_client_rules', "Client-reported rules produce validation_mode = 'unverified_client_rules'");
        $this->assert($respClientRules->get_data()['validation_mode'] !== 'trusted_scheme', "Client-reported rules are NEVER labeled trusted_scheme");
        $this->createdScoreIds[] = (int) $respClientRules->get_data()['score_id'];

        // 18f. Client-supplied section bounds produce unverified_section_bounds (never trusted_scheme)
        $actionSectionBounds = $this->generateActionId('sec_bounds');
        $reqSectionBounds = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqSectionBounds->set_header('content-type', 'application/json');
        $reqSectionBounds->set_body(json_encode([
            'action_id' => $actionSectionBounds,
            'test_name' => 'Section Bounds Test',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => 50.0,
            'chemistry_marks' => 50.0,
            'math_bio_marks' => 50.0,
            'score_obtained' => 150.0,
            'section_maxima' => [
                'physics' => 100.0,
                'chemistry' => 100.0,
                'math_bio' => 100.0,
            ],
            'incorrect_sub_topics' => [],
            'student_id' => $studentId,
        ]));
        $respSectionBounds = $controller->submitManualAttempt($reqSectionBounds);
        $this->assert($respSectionBounds->get_status() === 201, "[Controller REST Request] Section bounds manual attempt accepted with HTTP 201");
        $this->assert($respSectionBounds->get_data()['validation_mode'] === 'unverified_section_bounds', "Client section bounds produce validation_mode = 'unverified_section_bounds'");
        $this->assert($respSectionBounds->get_data()['validation_mode'] !== 'trusted_scheme', "Client section bounds are NEVER labeled trusted_scheme");
        $this->createdScoreIds[] = (int) $respSectionBounds->get_data()['score_id'];

        // 18g. Basic bounds produces basic_bounds (never trusted_scheme)
        $actionBasic = $this->generateActionId('basic_bnd');
        $reqBasic = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqBasic->set_header('content-type', 'application/json');
        $reqBasic->set_body(json_encode([
            'action_id' => $actionBasic,
            'test_name' => 'Basic Bounds Test',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => 40.0,
            'chemistry_marks' => 40.0,
            'math_bio_marks' => 40.0,
            'score_obtained' => 120.0,
            'incorrect_sub_topics' => [],
            'student_id' => $studentId,
        ]));
        $respBasic = $controller->submitManualAttempt($reqBasic);
        $this->assert($respBasic->get_status() === 201, "[Controller REST Request] Basic bounds attempt accepted with HTTP 201");
        $this->assert($respBasic->get_data()['validation_mode'] === 'basic_bounds', "Basic bounds attempt produces validation_mode = 'basic_bounds'");
        $this->assert($respBasic->get_data()['validation_mode'] !== 'trusted_scheme', "Basic bounds attempt is NEVER labeled trusted_scheme");
        $this->createdScoreIds[] = (int) $respBasic->get_data()['score_id'];
    }

    // =========================================================================
    // Test 19: Fingerprint Verification On Changed Omitted Fields
    // =========================================================================
    protected function testFingerprintVerificationOnChangedOmittedFields(): void {
        echo "\n[Test 19: Fingerprint Verification On Changed Omitted Fields]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $actionId = $this->generateActionId('fp_omitted');
        $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $req1->set_header('content-type', 'application/json');
        $req1->set_body(json_encode([
            'action_id' => $actionId,
            'test_name' => 'FP Omitted Test',
            'test_scope' => 'chapter_test',
            'subject_id' => 1,
            'topic_id' => 1,
            'sub_topic_id' => 1,
            'max_marks' => 100,
            'score_obtained' => 75.0,
            'attempt_date' => '2026-10-20',
            'time_taken_seconds' => 1800,
            'subject_stream' => 'JEE',
            'incorrect_sub_topics' => [1],
        ]));
        $resp1 = $controller->submitManualAttempt($req1);
        $this->assert($resp1->get_status() === 201, "Initial manual attempt accepted with HTTP 201");
        $this->createdScoreIds[] = (int) $resp1->get_data()['score_id'];

        // 19a. Resubmit with same action_id but changed attempt_date
        $reqDateChange = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqDateChange->set_header('content-type', 'application/json');
        $reqDateChange->set_body(json_encode([
            'action_id' => $actionId,
            'test_name' => 'FP Omitted Test',
            'test_scope' => 'chapter_test',
            'subject_id' => 1,
            'topic_id' => 1,
            'sub_topic_id' => 1,
            'max_marks' => 100,
            'score_obtained' => 75.0,
            'attempt_date' => '2026-10-21', // CHANGED DATE!
            'time_taken_seconds' => 1800,
            'subject_stream' => 'JEE',
            'incorrect_sub_topics' => [1],
        ]));
        $respDateChange = $controller->submitManualAttempt($reqDateChange);
        $this->assert($respDateChange->get_status() === 409, "Changed attempt_date on same action_id returns HTTP 409 Conflict");
        $this->assert($respDateChange->get_data()['conflict_details']['conflict_type'] === 'payload_mismatch', "Conflict details identifies payload_mismatch");

        // 19b. Resubmit with changed time_taken_seconds
        $reqTimeChange = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqTimeChange->set_header('content-type', 'application/json');
        $reqTimeChange->set_body(json_encode([
            'action_id' => $actionId,
            'test_name' => 'FP Omitted Test',
            'test_scope' => 'chapter_test',
            'subject_id' => 1,
            'topic_id' => 1,
            'sub_topic_id' => 1,
            'max_marks' => 100,
            'score_obtained' => 75.0,
            'attempt_date' => '2026-10-20',
            'time_taken_seconds' => 3600, // CHANGED TIME!
            'subject_stream' => 'JEE',
            'incorrect_sub_topics' => [1],
        ]));
        $respTimeChange = $controller->submitManualAttempt($reqTimeChange);
        $this->assert($respTimeChange->get_status() === 409, "Changed time_taken_seconds returns HTTP 409 Conflict");

        // 19c. Resubmit with changed incorrect_sub_topics
        $reqSubtopicsChange = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqSubtopicsChange->set_header('content-type', 'application/json');
        $reqSubtopicsChange->set_body(json_encode([
            'action_id' => $actionId,
            'test_name' => 'FP Omitted Test',
            'test_scope' => 'chapter_test',
            'subject_id' => 1,
            'topic_id' => 1,
            'sub_topic_id' => 1,
            'max_marks' => 100,
            'score_obtained' => 75.0,
            'attempt_date' => '2026-10-20',
            'time_taken_seconds' => 1800,
            'subject_stream' => 'JEE',
            'incorrect_sub_topics' => [1, 2], // CHANGED SUBTOPICS!
        ]));
        $respSubtopicsChange = $controller->submitManualAttempt($reqSubtopicsChange);
        $this->assert($respSubtopicsChange->get_status() === 409, "Changed incorrect_sub_topics returns HTTP 409 Conflict");

        // 19d. Resubmit with exact identical payload -> HTTP 201 idempotent replay
        $reqIdentical = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqIdentical->set_header('content-type', 'application/json');
        $reqIdentical->set_body(json_encode([
            'action_id' => $actionId,
            'test_name' => 'FP Omitted Test',
            'test_scope' => 'chapter_test',
            'subject_id' => 1,
            'topic_id' => 1,
            'sub_topic_id' => 1,
            'max_marks' => 100,
            'score_obtained' => 75.0,
            'attempt_date' => '2026-10-20',
            'time_taken_seconds' => 1800,
            'subject_stream' => 'JEE',
            'incorrect_sub_topics' => [1],
        ]));
        $respIdentical = $controller->submitManualAttempt($reqIdentical);
        $this->assert($respIdentical->get_status() === 201, "Identical replay returns HTTP 201");
        $this->assert((int)$respIdentical->get_data()['score_id'] === (int)$resp1->get_data()['score_id'], "Identical replay returns exact original score_id");
    }

    // =========================================================================
    // Test 20: Section Maxima Enforcement & Configured Bounds
    // =========================================================================
    protected function testSectionMaximaEnforcementAndConfiguredBounds(): void {
        echo "\n[Test 20: Section Maxima Enforcement & Configured Bounds]\n";
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        // 20a. Physics marks exceed section maximum
        $actionSecFail = $this->generateActionId('sec_fail_p');
        $reqSecFail = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqSecFail->set_header('content-type', 'application/json');
        $reqSecFail->set_body(json_encode([
            'action_id' => $actionSecFail,
            'test_name' => 'Section Max Mock',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => 110.0, // Section max is 100!
            'chemistry_marks' => 80.0,
            'math_bio_marks' => 70.0,
            'section_maxima' => [
                'physics' => 100.0,
                'chemistry' => 100.0,
                'math_bio' => 100.0,
            ],
        ]));
        $respSecFail = $controller->submitManualAttempt($reqSecFail);
        $this->assert($respSecFail->get_status() === 400, "Physics marks exceeding section maximum rejected with HTTP 400");
        $this->assert(str_contains($respSecFail->get_data()['error'], 'Physics marks (110) exceed configured section maximum (100)'), "Error details physics section maximum violation");

        // 20b. Uniform section_max scalar check
        $actionScalarFail = $this->generateActionId('sec_fail_scalar');
        $reqScalarFail = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqScalarFail->set_header('content-type', 'application/json');
        $reqScalarFail->set_body(json_encode([
            'action_id' => $actionScalarFail,
            'test_name' => 'Scalar Section Max Mock',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => 90.0,
            'chemistry_marks' => 105.0, // Exceeds section_max 100!
            'math_bio_marks' => 70.0,
            'section_max' => 100.0,
        ]));
        $respScalarFail = $controller->submitManualAttempt($reqScalarFail);
        $this->assert($respScalarFail->get_status() === 400, "Chemistry marks exceeding scalar section_max rejected with HTTP 400");
        $this->assert(str_contains($respScalarFail->get_data()['error'], 'Chemistry marks (105) exceed configured section maximum (100)'), "Error details chemistry section maximum violation");

        // 20c. Valid marks within section maxima
        $actionSecOk = $this->generateActionId('sec_ok');
        $reqSecOk = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqSecOk->set_header('content-type', 'application/json');
        $reqSecOk->set_body(json_encode([
            'action_id' => $actionSecOk,
            'test_name' => 'Valid Section Max Mock',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => 95.0,
            'chemistry_marks' => 85.0,
            'math_bio_marks' => 70.0,
            'section_maxima' => [
                'physics' => 100.0,
                'chemistry' => 100.0,
                'math_bio' => 100.0,
            ],
        ]));
        $respSecOk = $controller->submitManualAttempt($reqSecOk);
        $this->assert($respSecOk->get_status() === 201, "Valid marks within section maxima accepted with HTTP 201");
        $dataOk = $respSecOk->get_data();
        $this->assert((float)$dataOk['score_obtained'] === 250.0, "Total score obtained is exactly 250.0 (95+85+70)");
        $this->createdScoreIds[] = (int) $dataOk['score_id'];
    }

    // =========================================================================
    // Test 21: Real Frontend Template Form Verification
    // =========================================================================
    protected function testRealFrontendFormVerification(): void {
        echo "\n[Test 21: Real Frontend Template Form Verification]\n";
        $templatePath = WP_PLUGIN_DIR . '/cnm-dashboard/templates/test-management/add-test.php';
        $this->assert(file_exists($templatePath), "Real frontend template add-test.php exists");

        $templateContent = file_get_contents($templatePath);

        // 21a. Verify min="0" is removed from marks inputs
        $this->assert(!preg_match('/id="offline_physics_marks"[^>]*min="0"/', $templateContent), "offline_physics_marks does not contain min='0'");
        $this->assert(!preg_match('/id="offline_chemistry_marks"[^>]*min="0"/', $templateContent), "offline_chemistry_marks does not contain min='0'");
        $this->assert(!preg_match('/id="offline_math_bio_marks"[^>]*min="0"/', $templateContent), "offline_math_bio_marks does not contain min='0'");
        $this->assert(!preg_match('/id="offline_score_obtained"[^>]*min="0"/', $templateContent), "offline_score_obtained does not contain min='0'");

        // 21b. Verify JS action ID lifecycle methods exist
        $this->assert(str_contains($templateContent, 'getOrCreateActionId'), "Template contains getOrCreateActionId function");
        $this->assert(str_contains($templateContent, 'resetActionId'), "Template contains resetActionId function");
        $this->assert(str_contains($templateContent, 'action_id: actionId'), "Template passes action_id in POST payload");

        // 21c. Verify zero/negative submission through the real form endpoint (/tests/manual)
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        // Real zero score submission
        $actionZero = $this->generateActionId('real_form_zero');
        $reqZero = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqZero->set_header('content-type', 'application/json');
        $reqZero->set_body(json_encode([
            'action_id' => $actionZero,
            'test_name' => 'Real Form Zero Mock',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => 0.0,
            'chemistry_marks' => 0.0,
            'math_bio_marks' => 0.0,
            'score_obtained' => 0.0,
            'incorrect_sub_topics' => [],
            'student_id' => $studentId,
        ]));
        $respZero = $controller->submitManualAttempt($reqZero);
        $this->assert($respZero->get_status() === 201, "Real form zero-score submission accepted with HTTP 201");
        $this->assert((float)$respZero->get_data()['score_obtained'] === 0.0, "Score is exactly 0.0");
        $this->createdScoreIds[] = (int) $respZero->get_data()['score_id'];

        // Real negative score submission
        $actionNeg = $this->generateActionId('real_form_neg');
        $reqNeg = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqNeg->set_header('content-type', 'application/json');
        $reqNeg->set_body(json_encode([
            'action_id' => $actionNeg,
            'test_name' => 'Real Form Negative Mock',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => -5.0,
            'chemistry_marks' => 10.0,
            'math_bio_marks' => -10.0,
            'score_obtained' => -5.0,
            'incorrect_sub_topics' => [1, 2],
            'student_id' => $studentId,
        ]));
        $respNeg = $controller->submitManualAttempt($reqNeg);
        $this->assert($respNeg->get_status() === 201, "Real form negative-score submission accepted with HTTP 201");
        $this->assert((float)$respNeg->get_data()['score_obtained'] === -5.0, "Score is exactly -5.0");
        $this->createdScoreIds[] = (int) $respNeg->get_data()['score_id'];

        // Action ID retained across retry on error
        $reqRetry = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests/manual');
        $reqRetry->set_header('content-type', 'application/json');
        $reqRetry->set_body(json_encode([
            'action_id' => $actionNeg,
            'test_name' => 'Real Form Negative Mock',
            'test_scope' => 'full_syllabus',
            'subject_stream' => 'JEE',
            'max_marks' => 300,
            'physics_marks' => -5.0,
            'chemistry_marks' => 10.0,
            'math_bio_marks' => -10.0,
            'score_obtained' => -5.0,
            'incorrect_sub_topics' => [1, 2],
            'student_id' => $studentId,
        ]));
        $respRetry = $controller->submitManualAttempt($reqRetry);
        $this->assert($respRetry->get_status() === 201, "[Controller REST Request] Retried real form submission returns HTTP 201 idempotent replay");
        $this->assert((int)$respRetry->get_data()['score_id'] === (int)$respNeg->get_data()['score_id'], "Retried submission returns same score_id");
    }

    // =========================================================================
    // Test 22: EventDispatcherInterface Resolution & Consumer Failure Propagation
    // =========================================================================
    protected function testEventDispatcherResolutionAndConsumerFailure(): void {
        echo "\n[Test 22: EventDispatcherInterface Resolution & Consumer Failure Propagation]\n";
        global $wpdb;
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $container = \CNM\Dashboard\App\Container::getInstance();
        $dispatcher = $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class);

        // Verify initial state is not throwing (legacy safe)
        $this->assert($dispatcher->getThrowOnError() === false, "EventDispatcher initial throwOnError is false (legacy safe)");

        // 22a. Actual TestAttemptSubmitted listener receives attempt and provenance payload
        $eventReceived = null;
        $listener = function(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted $event) use (&$eventReceived) {
            $eventReceived = $event;
        };
        $dispatcher->listen(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted::class, $listener);

        $testId = $this->createTestDefinition('Event Dispatcher Test', 5, 20);
        $actionId = $this->generateActionId('event_disp');
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $req->set_header('content-type', 'application/json');
        $req->set_body(json_encode([
            'action_id' => $actionId,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'test_source' => 'Coaching Test',
        ]));
        $controller = cnm_app(TestController::class);
        $resp = $controller->submitAttempt($req);
        $this->assert($resp->get_status() === 201, "[Controller REST Request] Attempt submitted successfully");
        $scoreId = (int) $resp->get_data()['score_id'];
        $this->createdScoreIds[] = $scoreId;

        // Verify outbox worker ran and listener received the event
        $this->assert($eventReceived !== null, "TestAttemptSubmitted listener received dispatched event");
        $this->assert($eventReceived->getStudentId() === $studentId, "Event studentId matches ({$studentId})");
        $eventPayload = $eventReceived->getPayload();
        $this->assert(isset($eventPayload['score_id']), "Event payload contains score_id");
        $this->assert((int)$eventPayload['score_id'] === $scoreId, "Event score_id matches ({$scoreId})");
        $this->assert($eventPayload['provenance'] === 'external:Coaching Test', "Event payload preserves external provenance (external:Coaching Test)");
        $this->assert($eventPayload['entry_type'] === 'external_logged', "Event payload preserves entry_type (external_logged)");
        $this->assert($dispatcher->getThrowOnError() === false, "Dispatcher throwOnError restored to false in finally after successful dispatch");

        // 22b. Inject listener failure: consumer transaction MUST roll back and record NO success receipt
        if (method_exists($dispatcher, 'clearListeners')) {
            $dispatcher->clearListeners(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted::class);
        }

        $failingListener = function(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted $event) {
            throw new \RuntimeException("Simulated required event consumer listener crash!");
        };
        $dispatcher->listen(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted::class, $failingListener);

        // Create an uncompleted outbox job to test consumer failure isolation
        $actionFail = $this->generateActionId('event_fail');
        $outboxTable = $wpdb->prefix . 'cnm_outbox_events';
        $wpdb->insert($outboxTable, [
            'event_uuid' => wp_generate_uuid4(),
            'action_id' => $actionFail,
            'student_id' => $studentId,
            'tool_type' => 'test_attempt',
            'tool_key' => (string) $testId,
            'event_type' => 'test_attempt_submitted',
            'payload' => json_encode([
                'score_id' => $scoreId,
                'test_id' => $testId,
                'submission_type' => 'external_logged',
                'action_id' => $actionFail,
                'provenance' => 'external:Coaching Test',
                'attempt_data' => [
                    'score_id' => $scoreId,
                    'student_id' => $studentId,
                    'provenance' => 'external:Coaching Test',
                    'entry_type' => 'external_logged',
                ]
            ]),
            'payload_hash' => md5($actionFail),
            'consumer_receipts' => json_encode(['awardXP', 'analysis']),
            'status' => 'pending',
            'scheduled_at' => current_time('mysql'),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $failJobId = (int) $wpdb->insert_id;

        $outboxWorker = new \CNM\Dashboard\Services\OutboxWorkerService();
        $thrown = false;
        try {
            $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$failJobId]]);
        } catch (\Throwable $e) {
            $thrown = true;
        }

        // Check consumer_receipts in DB: dispatchDomainEvent must NOT be present!
        $receiptsAfterFail = json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT consumer_receipts FROM {$outboxTable} WHERE id = %d", $failJobId)), true) ?: [];
        $this->assert(!in_array('dispatchDomainEvent', $receiptsAfterFail, true), "Failed consumer dispatchDomainEvent received NO success receipt in DB");
        $statusAfterFail = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$outboxTable} WHERE id = %d", $failJobId));
        $this->assert($statusAfterFail !== 'completed', "Job status is NOT marked completed after consumer failure");
        $this->assert($dispatcher->getThrowOnError() === false, "Dispatcher throwOnError restored to false in finally after failed dispatch");

        // 22c. Retry after fixing listener succeeds and records receipt
        if (method_exists($dispatcher, 'clearListeners')) {
            $dispatcher->clearListeners(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted::class);
        }
        $recoveredEvent = null;
        $dispatcher->listen(\CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted::class, function($e) use (&$recoveredEvent) {
            $recoveredEvent = $e;
        });

        // Retry processing
        $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$failJobId]]);
        $receiptsAfterRecover = json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT consumer_receipts FROM {$outboxTable} WHERE id = %d", $failJobId)), true) ?: [];
        $this->assert(in_array('dispatchDomainEvent', $receiptsAfterRecover, true), "Retried job durably recorded dispatchDomainEvent success receipt");
        $this->assert($recoveredEvent !== null, "Recovered listener received event on retry");
        $this->assert($dispatcher->getThrowOnError() === false, "Dispatcher throwOnError remains false after recovered dispatch");

        // 22d. Test that later legacy dispatches retain their original non-throwing behavior
        $legacyCalled = false;
        $legacyFailed = false;
        $dispatcher->listen('legacy.test.event', function(\CNM\Dashboard\Contracts\EventInterface $event) use (&$legacyCalled) {
            $legacyCalled = true;
            throw new \RuntimeException("Legacy listener failed intentionally!");
        });

        $legacyEvent = new class implements \CNM\Dashboard\Contracts\EventInterface {
            public function getName(): string { return 'legacy.test.event'; }
            public function getStudentId(): int { return 1; }
            public function getPayload(): array { return ['legacy' => true]; }
            public function getTimestamp(): int { return time(); }
        };

        try {
            $dispatcher->dispatch($legacyEvent);
        } catch (\Throwable $e) {
            $legacyFailed = true;
        }

        $this->assert($legacyCalled, "Legacy listener executed on legacy dispatch");
        $this->assert(!$legacyFailed, "Later legacy dispatch with failing listener did not throw (swallowed and logged as expected)");
        $this->assert($dispatcher->getThrowOnError() === false, "Dispatcher throwOnError strictly preserved as false for legacy callers");

        // Clean up listeners
        if (method_exists($dispatcher, 'clearListeners')) {
            $dispatcher->clearListeners();
        }
    }

    // =========================================================================
    // Test 23: Required Dependencies (XPService, WeaknessService) & Optional Extensions
    // =========================================================================
    protected function testRequiredConsumerDependenciesAndOptionalExtensions(): void {
        echo "\n[Test 23: Required Dependencies (XPService, WeaknessService) & Optional Extensions]\n";
        global $wpdb;
        $container = \CNM\Dashboard\App\Container::getInstance();
        $outboxWorker = new \CNM\Dashboard\Services\OutboxWorkerService();
        $outboxTable = $wpdb->prefix . 'cnm_outbox_events';

        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Dependency Check Test', 5, 20);

        // ---------------------------------------------------------------------
        // 23a. Missing Required XPService
        // ---------------------------------------------------------------------
        $actionXp = $this->generateActionId('missing_xp');
        $reqXp = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqXp->set_header('content-type', 'application/json');
        $reqXp->set_body(json_encode([
            'action_id' => $actionXp,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
            'test_source' => 'Coaching Test',
        ]));

        // Temporarily unbind XPService from container BEFORE submission
        $origXpService = $container->has(\CNM\Dashboard\Services\XPService::class)
            ? $container->make(\CNM\Dashboard\Services\XPService::class)
            : null;
        $container->unbind(\CNM\Dashboard\Services\XPService::class);

        // Direct call to awardTestXP must throw RuntimeException
        $directXpThrown = false;
        try {
            $outboxWorker->awardTestXP($studentId, 99999);
        } catch (\RuntimeException $e) {
            $directXpThrown = str_contains($e->getMessage(), 'XPService');
        }
        $this->assert($directXpThrown, "awardTestXP throws RuntimeException when required XPService is unavailable");

        // Submit attempt: attempt commits, outbox event commits, but worker fails on awardXP
        $controller = cnm_app(TestController::class);
        $respXp = $controller->submitAttempt($reqXp);
        $this->assert($respXp->get_status() === 201, "[Controller REST Request] Attempt accepted even when downstream worker fails");
        $scoreIdXp = (int) $respXp->get_data()['score_id'];
        $this->createdScoreIds[] = $scoreIdXp;

        $xpJobRow = $wpdb->get_row($wpdb->prepare("SELECT id, status, consumer_receipts FROM {$outboxTable} WHERE action_id = %s", $actionXp), ARRAY_A);
        $xpJobId = (int) ($xpJobRow['id'] ?? 0);
        $receiptsXpFail = json_decode((string)($xpJobRow['consumer_receipts'] ?? '[]'), true) ?: [];
        $this->assert(!in_array('awardXP', $receiptsXpFail, true), "Missing XPService: awardXP consumer received NO success receipt in DB");
        $this->assert($xpJobRow['status'] !== 'completed', "Missing XPService: job remains uncompleted (status={$xpJobRow['status']})");

        // Restore XPService to container
        if ($origXpService) {
            $container->instance(\CNM\Dashboard\Services\XPService::class, $origXpService);
        }

        // Re-run worker: job should now succeed for awardXP and complete
        $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$xpJobId]]);
        $receiptsXpOk = json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT consumer_receipts FROM {$outboxTable} WHERE id = %d", $xpJobId)), true) ?: [];
        $statusXpOk = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$outboxTable} WHERE id = %d", $xpJobId));
        $this->assert(in_array('awardXP', $receiptsXpOk, true), "Restored XPService: awardXP consumer durably recorded success receipt");
        $this->assert($statusXpOk === 'completed', "Restored XPService: job successfully completed");

        // ---------------------------------------------------------------------
        // 23b. Missing Required WeaknessService
        // ---------------------------------------------------------------------
        $origWeaknessService = $container->has(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)
            ? $container->make(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)
            : null;
        $container->unbind(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class);

        // Direct call to processTestAnalysis must throw RuntimeException
        $directWkThrown = false;
        try {
            $outboxWorker->processTestAnalysis($scoreIdXp, $studentId, [1]);
        } catch (\RuntimeException $e) {
            $directWkThrown = str_contains($e->getMessage(), 'WeaknessService');
        }
        $this->assert($directWkThrown, "processTestAnalysis throws RuntimeException when required WeaknessService is unavailable");

        // Create an uncompleted job with awardXP already acknowledged
        $actionWk = $this->generateActionId('missing_wk');
        $wpdb->insert($outboxTable, [
            'event_uuid' => wp_generate_uuid4(),
            'action_id' => $actionWk,
            'student_id' => $studentId,
            'tool_type' => 'test_attempt',
            'tool_key' => (string) $testId,
            'event_type' => 'test_attempt_submitted',
            'payload' => json_encode([
                'score_id' => $scoreIdXp,
                'test_id' => $testId,
                'submission_type' => 'manual',
                'action_id' => $actionWk,
                'incorrect_sub_topics' => [1],
            ]),
            'payload_hash' => md5($actionWk),
            'consumer_receipts' => json_encode(['awardXP']),
            'status' => 'pending',
            'scheduled_at' => current_time('mysql'),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $wkJobId = (int) $wpdb->insert_id;

        // Process batch: worker must fail consumer transaction, write NO receipt, and not mark completed
        $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$wkJobId]]);
        $receiptsWkFail = json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT consumer_receipts FROM {$outboxTable} WHERE id = %d", $wkJobId)), true) ?: [];
        $statusWkFail = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$outboxTable} WHERE id = %d", $wkJobId));
        $this->assert(!in_array('analysis', $receiptsWkFail, true), "Missing WeaknessService: analysis consumer received NO success receipt in DB");
        $this->assert($statusWkFail !== 'completed', "Missing WeaknessService: job remains uncompleted (status={$statusWkFail})");

        // Restore WeaknessService to container
        if ($origWeaknessService) {
            $container->instance(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class, $origWeaknessService);
        }

        // Re-run worker: job should now succeed for analysis
        $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$wkJobId]]);
        $receiptsWkOk = json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT consumer_receipts FROM {$outboxTable} WHERE id = %d", $wkJobId)), true) ?: [];
        $this->assert(in_array('analysis', $receiptsWkOk, true), "Restored WeaknessService: analysis consumer durably recorded success receipt");

        // ---------------------------------------------------------------------
        // 23c. Genuinely Optional Extension: QuestionAnalysisInterface
        // ---------------------------------------------------------------------
        $origQA = $container->has(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class)
            ? $container->make(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class)
            : null;
        $container->unbind(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class);

        $qaOptionalThrown = false;
        try {
            // Should succeed without throwing because QuestionAnalysisInterface is genuinely optional
            $outboxWorker->processTestAnalysis($scoreIdXp, $studentId, [1]);
        } catch (\Throwable $e) {
            $qaOptionalThrown = true;
        }
        $this->assert(!$qaOptionalThrown, "processTestAnalysis succeeds when optional QuestionAnalysisInterface is absent");

        // Restore QuestionAnalysisInterface
        if ($origQA) {
            $container->instance(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class, $origQA);
        }
    }

    // =========================================================================
    // Test 24: Coordinated Outer Transaction Isolation & Post-Commit Worker Deferral
    // =========================================================================
    protected function testOuterTransactionIsolationAndPostCommitWorkerDeferral(): void {
        echo "\n[Test 24: Coordinated Outer Transaction Isolation & Post-Commit Worker Deferral]\n";
        global $wpdb;
        $controller = cnm_app(TestController::class);
        $studentId = $this->createTestUser('student');
        $this->grantTool($studentId, 'rise');
        wp_set_current_user($studentId);

        $testId = $this->createTestDefinition('Outer Tx Deferral Test', 5, 20);

        // Secondary isolated database connection to verify cross-connection transactional isolation
        $connB = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);

        // ---------------------------------------------------------------------
        // 23a. RuntimeEngine-owned Outer Transaction with ROLLBACK
        // ---------------------------------------------------------------------
        RuntimeEngine::clearCallbacks();
        RuntimeEngine::beginTransaction();
        $this->assert(RuntimeEngine::getTransactionDepth() === 1, "RuntimeEngine root transaction active (depth = 1)");

        $actionRb = $this->generateActionId('rt_outer_rb');
        $reqRb = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqRb->set_header('content-type', 'application/json');
        $reqRb->set_body(json_encode([
            'action_id' => $actionRb,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respRb = $controller->submitAttempt($reqRb);
        $this->assert($respRb->get_status() === 201, "[Controller REST Request] Attempt accepted inside Runtime-owned outer transaction");

        // Verify isolation using Connection B: before commit, Connection B must see 0 scores and 0 outbox events
        $scoresConnB = (int) $connB->get_var($connB->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $outboxConnB = (int) $connB->get_var($connB->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionRb));
        $this->assert($scoresConnB === 0, "Connection B sees 0 test scores before commit (uncommitted data isolated)");
        $this->assert($outboxConnB === 0, "Connection B sees 0 outbox events before commit (uncommitted data isolated)");

        // Roll back the root transaction
        RuntimeEngine::rollback();
        $this->assert(RuntimeEngine::getTransactionDepth() === 0, "RuntimeEngine transaction depth returned to 0 after rollback");

        // Verify complete rollback: zero attempt rows, zero outbox rows, zero XP rows
        $scoreCountRb = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $outboxCountRb = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionRb));
        $xpCountRb = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d", $studentId));
        $this->assert($scoreCountRb === 0, "Rollback leaves 0 test score rows in database");
        $this->assert($outboxCountRb === 0, "Rollback leaves 0 outbox event rows in database");
        $this->assert($xpCountRb === 0, "Rollback leaves 0 XP transactions in database");

        // ---------------------------------------------------------------------
        // 23b. RuntimeEngine-owned Outer Transaction with COMMIT
        // ---------------------------------------------------------------------
        RuntimeEngine::clearCallbacks();
        RuntimeEngine::beginTransaction();

        $actionCm = $this->generateActionId('rt_outer_cm');
        $reqCm = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqCm->set_header('content-type', 'application/json');
        $reqCm->set_body(json_encode([
            'action_id' => $actionCm,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respCm = $controller->submitAttempt($reqCm);
        $this->assert($respCm->get_status() === 201, "[Controller REST Request] Attempt accepted inside Runtime-owned outer transaction");
        $scoreIdCm = (int) $respCm->get_data()['score_id'];
        $this->createdScoreIds[] = $scoreIdCm;

        // Verify isolation using Connection B: before root commit, worker has NOT run and Connection B sees 0 rows
        $this->assert((int)$connB->get_var($connB->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId)) === 0, "Connection B sees 0 test scores before root commit");

        // Now commit the outer root transaction
        RuntimeEngine::commit();
        $this->assert(RuntimeEngine::getTransactionDepth() === 0, "RuntimeEngine transaction depth returned to 0 after commit");

        // Verify root commit: post-commit callback kicked the worker, attempt committed, outbox completed, XP awarded
        $scoreCountCm = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
        $this->assert($scoreCountCm === 1, "Attempt score durably committed to database");
        $outboxRow = $wpdb->get_row($wpdb->prepare("SELECT id, status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionCm), ARRAY_A);
        $this->assert(!empty($outboxRow), "Outbox event durably committed");
        $this->assert($outboxRow['status'] === 'completed', "Post-commit deferred worker ran and marked job completed");
        $xpCountCm = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'", $studentId));
        $this->assert($xpCountCm === 1, "XP transaction durably awarded strictly post-commit");

        // ---------------------------------------------------------------------
        // 23c. EntitlementRepository-owned Outer Transaction with ROLLBACK & COMMIT
        // ---------------------------------------------------------------------
        $entRepo = new EntitlementRepository();
        $entRepo->beginTransaction();

        $actionEntRb = $this->generateActionId('ent_outer_rb');
        $reqEntRb = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
        $reqEntRb->set_header('content-type', 'application/json');
        $reqEntRb->set_body(json_encode([
            'action_id' => $actionEntRb,
            'test_id' => $testId,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'unattempted_count' => 0,
            'score_obtained' => 15.0,
        ]));
        $respEntRb = $controller->submitAttempt($reqEntRb);
        $this->assert($respEntRb->get_status() === 201, "[Controller REST Request] Attempt accepted inside EntitlementRepository-owned outer transaction");

        // Roll back Entitlement outer transaction
        $entRepo->rollbackTransaction();
        $this->assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d AND test_id = %d", $studentId, $testId)) === 1, "Entitlement rollback discarded uncommitted attempt (only committed one from 23b remains)");
        $this->assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d AND action_id = %s", $studentId, $actionEntRb)) === 0, "Entitlement rollback left 0 outbox rows for rolled back action");
    }

    // =========================================================================
    // Test 25: Real Browser Form Verification in Headless Chrome
    // =========================================================================
    protected function testRealBrowserFormVerification(): void {
        echo "\n[Test 25: Real Browser Form Verification in Headless Chrome]\n";
        global $wpdb;

        $chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
        if (!file_exists($chromePath)) {
            echo "  [INFO] Headless Chrome unavailable in environment; skipping browser automation.\n";
            return;
        }

        $studentId = $this->createTestUser('student');
        update_user_meta($studentId, 'cnm_onboarding_completed', 1);
        $this->grantTool($studentId, 'rise');
        $this->grantTool($studentId, 'refocus');

        $cookie = wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
        $cookieHeader = LOGGED_IN_COOKIE . '=' . $cookie;

        $scriptPath = dirname(__DIR__) . '/scratch/test_browser_form.js';
        $cmd = 'node "' . $scriptPath . '" --cookie "' . $cookieHeader . '" --student-id ' . $studentId . ' 2>&1';
        $output = shell_exec($cmd);

        $this->assert(str_contains($output, 'BROWSER_TEST_COMPLETE'), "Browser automation completed full execution cycle");
        $this->assert(str_contains($output, '"zeroSuccess":true'), "Zero-score submission succeeded in real browser");
        $this->assert(str_contains($output, '"negSuccess":true'), "Negative-score submission succeeded in real browser");
        $this->assert(str_contains($output, '"retrySuccess":true'), "Lost-response retry succeeded in real browser");
        $this->assert(str_contains($output, '"sameActionId":true'), "Lost-response retry submitted identical action_id through unchanged form");
        $this->assert(str_contains($output, '"jsErrorsCount":0'), "Zero JavaScript errors encountered during browser tests");

        // Database assertions
        $scores = $wpdb->get_results($wpdb->prepare(
            "SELECT score_id, test_name_custom, score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d ORDER BY score_id ASC",
            $studentId
        ), ARRAY_A);
        $this->assert(count($scores) === 3, "Database contains exactly 3 scores (zero, negative, retry - no retry duplicate)");

        foreach ($scores as $s) {
            $this->createdScoreIds[] = (int) $s['score_id'];
        }

        $outbox = $wpdb->get_results($wpdb->prepare(
            "SELECT id, status, consumer_receipts FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d ORDER BY id ASC",
            $studentId
        ), ARRAY_A);
        $this->assert(count($outbox) === 3, "Database contains exactly 3 outbox events");

        $allDone = true;
        foreach ($outbox as $job) {
            if ($job['status'] !== 'completed') {
                $allDone = false;
            }
        }
        $this->assert($allDone, "All browser outbox events completed by worker");

        $xpCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND source_type = 'test'",
            $studentId
        ));
        $this->assert($xpCount === 3, "Database contains exactly 3 XP transactions");
    }

    // =========================================================================
    // TearDown & Isolated Fixtures Cleanup
    // =========================================================================
    protected function tearDown(): void {
        echo "\n[Cleaning up isolated test fixtures...]\n";
        global $wpdb;

        // Clear registered marking schemes
        TestService::clearMarkingSchemes();

        // 1. Delete created autopsies & items
        if (!empty($this->createdAutopsyIds)) {
            $ids = implode(',', array_map('intval', $this->createdAutopsyIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_mock_autopsies WHERE id IN ({$ids})");
        }
        if (!empty($this->createdScoreIds)) {
            $scoreIds = implode(',', array_map('intval', $this->createdScoreIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_mock_autopsies WHERE score_id IN ({$scoreIds})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_mock_autopsy_items WHERE score_id IN ({$scoreIds})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_test_scores WHERE score_id IN ({$scoreIds})");
        }

        // 2. Delete created test records
        if (!empty($this->createdTestIds)) {
            $testIds = implode(',', array_map('intval', $this->createdTestIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_test_records WHERE test_id IN ({$testIds})");
        }

        // 3. Delete parent-student mappings, entitlements, XP, outbox events, and users
        if (!empty($this->createdUserIds)) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            $userIds = implode(',', array_map('intval', $this->createdUserIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_parent_student_mappings WHERE parent_id IN ({$userIds}) OR student_id IN ({$userIds})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id IN ({$userIds})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id IN ({$userIds})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id IN ({$userIds})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id IN ({$userIds})");

            foreach ($this->createdUserIds as $uId) {
                wp_delete_user($uId);
            }
        }

        echo "Cleaned up " . count($this->createdUserIds) . " users, " . count($this->createdScoreIds) . " test scores, " . count($this->createdTestIds) . " test records, and " . count($this->createdAutopsyIds) . " autopsies.\n";
    }
}

$suite = new TestManagementF2F3Runner();
$suite->run();
