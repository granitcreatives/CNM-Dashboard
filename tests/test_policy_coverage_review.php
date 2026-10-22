<?php
/**
 * Test Suite: F1/F9 Policy and Coverage Review Verification
 *
 * Exercises:
 * 1. Evidence-Based Program Mappings (Mission Launch -> REWIRE, Unresolved Programs Fail-Closed)
 * 2. Parent Visibility Explicit Allowlist vs Private Reflection Denials
 * 3. Authoritative Revocation Semantics (Overlapping sources, individual change with full package, repeat grant reinstatement, no repeat-migration reactivation)
 * 4. Controller Access Coverage (AbstractUniversalToolController, FocusSessionController, StudyPlannerController, TestController, DashboardAggregatorService)
 * 5. Isolation: Dynamic unique users only, guaranteed teardown, invariant checks.
 */

require_once dirname(__DIR__) . '/app/public/wp-load.php';

use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Auth\EntitlementReconciliationService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\App\Controllers\AbstractUniversalToolController;
use CNM\Dashboard\Modules\Refocus\Controllers\FocusSessionController;
use CNM\Dashboard\Modules\StudyPlanner\Controllers\StudyPlannerController;
use CNM\Dashboard\Modules\TestManagement\Controllers\TestController;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;

class PolicyCoverageReviewTest {
    protected array $createdUserIds = [];
    protected array $createdEntitlementIds = [];
    protected array $createdParentMappings = [];
    protected int $passCount = 0;
    protected int $failCount = 0;
    protected ?array $initialInvariant = null;

    public function run(): void {
        echo "\n======================================================\n";
        echo "RUNNING F1/F9 POLICY & COVERAGE REVIEW VERIFICATION\n";
        echo "======================================================\n";

        $this->recordInitialInvariant();

        try {
            $this->testProgramMappings();
            $this->testParentAllowlistPolicy();
            $this->testRevocationSemanticsAndMultiSource();
            $this->testRepeatMigrationNoReactivation();
            $this->testAbstractUniversalToolController();
            $this->testFocusSessionControllerCoverage();
            $this->testStudyPlannerControllerCoverage();
            $this->testTestControllerCoverage();
            $this->testDashboardShellDataLeakage();
        } catch (Throwable $e) {
            echo "\n[UNHANDLED EXCEPTION] " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
            $this->failCount++;
        } finally {
            $this->tearDown();
            $this->verifyFinalInvariant();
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

    protected function recordInitialInvariant(): void {
        global $wpdb;
        $row = $wpdb->get_row("SELECT id, student_id, tool_type, tool_key, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
        $this->initialInvariant = $row;
        $this->assert(!empty($row) && (int)$row['student_id'] === 95, "Pre-condition: Student 95 row 24 invariant exists");
    }

    protected function verifyFinalInvariant(): void {
        global $wpdb;
        $row = $wpdb->get_row("SELECT id, student_id, tool_type, tool_key, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
        $this->assert(
            $row === $this->initialInvariant,
            "Post-condition Invariant: Student 95 row 24 remained 100% unchanged",
            "Expected: " . json_encode($this->initialInvariant) . ", Got: " . json_encode($row)
        );
    }

    protected function createTestUser(string $role): int {
        $runId = substr(md5(uniqid('test_', true)), 0, 8);
        $username = "cov_{$role}_{$runId}";
        $userId = wp_create_user($username, 'Password!123', "{$username}@example.local");
        if (is_wp_error($userId)) {
            throw new RuntimeException("Failed creating dynamic test user: " . $userId->get_error_message());
        }
        $u = new WP_User($userId);
        $u->set_role($role);
        $this->createdUserIds[] = $userId;
        return $userId;
    }

    protected function linkParentStudent(int $parentId, int $studentId): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $wpdb->insert($table, [
            'parent_id'         => $parentId,
            'student_id'        => $studentId,
            'relationship_type' => 'parent',
            'share_token'       => wp_generate_password(32, false),
            'created_at'        => current_time('mysql'),
        ]);
        $mappingId = (int)$wpdb->insert_id;
        $this->createdParentMappings[] = $mappingId;
    }

    // ----------------------------------------------------
    // 1. Program Mappings & Fail-Closed Behavior
    // ----------------------------------------------------
    protected function testProgramMappings(): void {
        echo "\n[Test 1: Evidence-Based Program Mappings]\n";

        // Mission launch belongs to REWIRE
        $this->assert(AccessPolicy::mapToolToProduct('mission_launch') === AccessPolicy::PRODUCT_REWIRE, "mission_launch maps to REWIRE");
        $this->assert(AccessPolicy::mapToolToProduct('rewire_mission_launch') === AccessPolicy::PRODUCT_REWIRE, "rewire_mission_launch alias maps to REWIRE");

        // Refocus tools
        $this->assert(AccessPolicy::mapToolToProduct('daily_missions') === AccessPolicy::PRODUCT_REFOCUS, "daily_missions maps to REFOCUS");
        $this->assert(AccessPolicy::mapToolToProduct('power_planner') === AccessPolicy::PRODUCT_REFOCUS, "power_planner maps to REFOCUS");
        $this->assert(AccessPolicy::mapToolToProduct('mock_autopsy') === AccessPolicy::PRODUCT_REFOCUS, "mock_autopsy maps to REFOCUS");
        $this->assert(AccessPolicy::mapToolToProduct('review_queue') === AccessPolicy::PRODUCT_REFOCUS, "review_queue maps to REFOCUS");
        $this->assert(AccessPolicy::mapToolToProduct('focus_block') === AccessPolicy::PRODUCT_REFOCUS, "focus_block maps to REFOCUS");

        // Rise tools
        $this->assert(AccessPolicy::mapToolToProduct('brain_dump') === AccessPolicy::PRODUCT_RISE, "brain_dump maps to RISE");
        $this->assert(AccessPolicy::mapToolToProduct('readiness_meter') === AccessPolicy::PRODUCT_RISE, "readiness_meter maps to RISE");

        // Unresolved / Unconfirmed programs fail closed
        $this->assert(AccessPolicy::isUnresolvedProgram('reconnect'), "reconnect is designated unresolved");
        $this->assert(AccessPolicy::isUnresolvedProgram('reinforce'), "reinforce is designated unresolved");
        $this->assert(!AccessPolicy::isUnresolvedProgram('refocus'), "refocus is confirmed active");
        $this->assert(!AccessPolicy::isUnresolvedProgram('rewire'), "rewire is confirmed active");
        $this->assert(!AccessPolicy::isUnresolvedProgram('rise'), "rise is confirmed active");

        // Removed speculative mappings fail closed (return null)
        $this->assert(AccessPolicy::mapToolToProduct('parent_dashboard') === null, "parent_dashboard returns null (fail-closed)");
        $this->assert(AccessPolicy::mapToolToProduct('lecture_player') === null, "lecture_player returns null (fail-closed)");
        $this->assert(AccessPolicy::mapToolToProduct('video_session') === null, "video_session returns null (fail-closed)");
        $this->assert(AccessPolicy::mapToolToProduct('reinforce_checkpoint') === null, "reinforce_checkpoint returns null (fail-closed)");
        $this->assert(AccessPolicy::mapToolToProduct('spaced_lectures') === null, "spaced_lectures returns null (fail-closed)");
        $this->assert(AccessPolicy::mapToolToProduct('unknown_tool_fake') === null, "unknown tool returns null (fail-closed)");
    }

    // ----------------------------------------------------
    // 2. Parent Visibility Allowlist Policy
    // ----------------------------------------------------
    protected function testParentAllowlistPolicy(): void {
        echo "\n[Test 2: Parent Visibility Allowlist]\n";

        // Allowed summaries
        $allowed = ['overview', 'dashboard', 'progress_radar', 'rank_snapshot', 'power_planner', 'study_planner', 'mock_autopsy', 'review_queue', 'readiness_meter', 'exam_readiness', 'daily_missions'];
        foreach ($allowed as $tool) {
            $this->assert(AccessPolicy::isParentVisible($tool), "Parent allowlist includes {$tool}");
        }

        // Strictly denied private reflections and behavioural records
        $denied = ['identity_audit', 'brain_dump', 'fear_deconstructor', 'panic_detector', 'reset_engine', 'rewire_reset', 'emergency_mode', 'bug_tracker', 'operator_profile', 'focus_block', 'win_vault'];
        foreach ($denied as $tool) {
            $this->assert(!AccessPolicy::isParentVisible($tool), "Parent allowlist strictly excludes private tool {$tool}");
        }
    }

    // ----------------------------------------------------
    // 3. Revocation Semantics & Multi-Source
    // ----------------------------------------------------
    protected function testRevocationSemanticsAndMultiSource(): void {
        echo "\n[Test 3: Revocation Semantics & Multi-Source Grants]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');

        // Initial state: no access
        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "Student has no initial access to refocus");

        // 3a. Grant from two independent sources
        $grant1 = $repo->grantEntitlement($studentId, 'refocus', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_1001',
            'is_unlimited' => 1,
        ]);
        $grant2 = $repo->grantEntitlement($studentId, 'refocus', [
            'source'       => 'admin_grant',
            'reference_id' => 'admin_override',
            'is_unlimited' => 1,
        ]);
        $this->createdEntitlementIds[] = $grant1['id'];
        $this->createdEntitlementIds[] = $grant2['id'];

        $this->assert($repo->hasAccess($studentId, 'refocus'), "Student has active access with 2 grants");

        // 3b. Revoke ONLY order_purchase source
        $revokedOrder = $repo->revokeEntitlement($studentId, 'refocus', 1, 'Refunded order 1001', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_1001',
        ]);
        $this->assert($revokedOrder, "revokeEntitlement targeting order_1001 returned true");

        // Assert that student STILL has access because admin_grant remains active
        $this->assert($repo->hasAccess($studentId, 'refocus'), "Student retains refocus access through remaining admin_grant");

        // Verify row states
        $entitlements = $repo->getStudentEntitlements($studentId);
        $orderRow = null;
        $adminRow = null;
        foreach ($entitlements as $e) {
            if ($e['source'] === 'order_purchase') $orderRow = $e;
            if ($e['source'] === 'admin_grant') $adminRow = $e;
        }
        $this->assert($orderRow && $orderRow['status'] === 'revoked', "order_purchase row is marked revoked");
        $this->assert($adminRow && $adminRow['status'] === 'active', "admin_grant row remains active");

        // 3c. Revoke remaining admin_grant
        $repo->revokeEntitlement($studentId, 'refocus', 1, 'Admin revoked access');
        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "Refocus access denied after all grants revoked");

        // 3d. Repeat grant cannot reinstate previously revoked record; requires reinstateEntitlement
        $replayBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'refocus', [
                'source'       => 'admin_grant',
                'reference_id' => 'admin_override',
                'is_unlimited' => 1,
            ]);
        } catch (\InvalidArgumentException $e) {
            $replayBlocked = true;
        }
        $this->assert($replayBlocked, "Re-grant of revoked record is rejected (prevent accidental reactivation)");

        $reinstated = $repo->reinstateEntitlement($studentId, 'refocus', 1, 'Intentional admin reinstatement', [
            'source'       => 'admin_grant',
            'reference_id' => 'admin_override',
        ]);
        $this->assert($reinstated['status'] === 'active', "reinstateEntitlement reinstates existing record to active");
        $this->assert($repo->hasAccess($studentId, 'refocus'), "Access restored after reinstatement");

        // 3e. Changing individual access while full-package exists
        $view = cnm_app(\CNM\Dashboard\App\View::class) ?: new \CNM\Dashboard\App\View();
        $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class) ?: new \CNM\Dashboard\App\AssetManager();
        $adminCtrl = cnm_app(\CNM\Dashboard\App\Controllers\AdminController::class) ?: new \CNM\Dashboard\App\Controllers\AdminController($view, $assets);
        // Give full package via sync
        $adminCtrl->syncStudentPermissions($studentId, [
            'rise'     => 1,
            'rewire'   => 1,
            'refocus'  => 1,
            'full_cnm' => 1,
        ], 1, ['is_unlimited' => true]);

        $this->assert($repo->hasAccess($studentId, 'refocus'), "Full package gives access to refocus");
        $this->assert($repo->hasAccess($studentId, 'rise'), "Full package gives access to rise");
        $this->assert($repo->hasAccess($studentId, 'rewire'), "Full package gives access to rewire");

        // Admin deselects refocus while full_cnm was passed
        $adminCtrl->syncStudentPermissions($studentId, [
            'rise'     => 1,
            'rewire'   => 1,
            'refocus'  => 0,
            'full_cnm' => 1, // Full CNM should be automatically cleared because refocus=0
        ], 1, ['is_unlimited' => true]);

        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "Individual removal of refocus strictly denies refocus access");
        $this->assert($repo->hasAccess($studentId, 'rise'), "Rise remains active when refocus is removed");
        $this->assert($repo->hasAccess($studentId, 'rewire'), "Rewire remains active when refocus is removed");

        // Remove all products
        $repo->revokeEntitlement($studentId, '*', 1, 'Revoke all products');
        $this->assert(!$repo->hasAccess($studentId, 'rise'), "Rise revoked after wildcard revocation");
        $this->assert(!$repo->hasAccess($studentId, 'rewire'), "Rewire revoked after wildcard revocation");
        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "Refocus revoked after wildcard revocation");
    }

    // ----------------------------------------------------
    // 4. Repeat Migration Does NOT Reactivate Revoked Grants
    // ----------------------------------------------------
    protected function testRepeatMigrationNoReactivation(): void {
        echo "\n[Test 4: Repeat Migration Protection Against Silent Reactivation]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');

        // Set explicit legacy usermeta = 1
        update_user_meta($studentId, 'cnm_access_rewire', 1);

        // Grant entitlement via legacy_migration
        $grant = $repo->grantEntitlement($studentId, 'rewire', [
            'source'       => 'legacy_migration',
            'reference_id' => 'legacy_usermeta',
            'is_unlimited' => 1,
        ]);
        $this->createdEntitlementIds[] = $grant['id'];
        $this->assert($repo->hasAccess($studentId, 'rewire'), "Initially granted rewire access");

        // An administrator intentionally revokes rewire
        $repo->revokeEntitlement($studentId, 'rewire', 1, 'Revoked by admin decision');
        $this->assert(!$repo->hasAccess($studentId, 'rewire'), "Rewire access is now revoked");

        // Now run migration dry-run and actual migration
        $reconciliationService = new EntitlementReconciliationService($repo);
        $report = $reconciliationService->generateDryRunReport();

        $proposedForStudent = array_filter($report['proposed_migrations'], fn($p) => (int)$p['student_id'] === $studentId && $p['product_code'] === 'rewire');
        $this->assert(empty($proposedForStudent), "Dry run does NOT propose re-migrating explicitly revoked entitlement");

        $revokedSkippedForStudent = array_filter($report['revoked_skipped'], fn($r) => (int)$r['student_id'] === $studentId && $r['product_code'] === 'rewire');
        $this->assert(!empty($revokedSkippedForStudent), "Dry run logs revoked entitlement in revoked_skipped list");

        // Run migration
        $reconciliationService->migrateExplicitGrants(1);

        // Assert student is STILL revoked and NOT reactivated!
        $this->assert(!$repo->hasAccess($studentId, 'rewire'), "Authoritative state remains REVOKED after migration run (no silent reactivation)");
    }

    // ----------------------------------------------------
    // 5. AbstractUniversalToolController Coverage
    // ----------------------------------------------------
    protected function testAbstractUniversalToolController(): void {
        echo "\n[Test 5: AbstractUniversalToolController Coverage Matrix]\n";

        $repo = new EntitlementRepository();
        $auth = cnm_app(AuthorizationService::class) ?: new AuthorizationService(new AuthenticationManager(), $repo);
        $toolRepo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
        $view = cnm_app(\CNM\Dashboard\App\View::class);

        $controller = new class($toolRepo, $view, $auth) extends AbstractUniversalToolController {
            public function testCheckAccess(int $cId, int $tId, string $tool, string $method): bool {
                return $this->checkAccess($cId, $tId, $tool, $method);
            }
        };

        $studentId = $this->createTestUser('student');
        $parentId  = $this->createTestUser('parent');
        $adminId   = $this->createTestUser('administrator');
        $strangerId = $this->createTestUser('student');

        $this->linkParentStudent($parentId, $studentId);

        // Give student rewire and refocus entitlements
        $g1 = $repo->grantEntitlement($studentId, 'rewire', ['source' => 'test', 'is_unlimited' => 1]);
        $g2 = $repo->grantEntitlement($studentId, 'refocus', ['source' => 'test', 'is_unlimited' => 1]);
        $this->createdEntitlementIds[] = $g1['id'];
        $this->createdEntitlementIds[] = $g2['id'];

        // 5a. Student self-access
        $this->assert($controller->testCheckAccess($studentId, $studentId, 'mission_launch', 'GET'), "Student has access to rewire mission_launch");
        $this->assert($controller->testCheckAccess($studentId, $studentId, 'mock_autopsy', 'GET'), "Student has access to refocus mock_autopsy");
        $this->assert(!$controller->testCheckAccess($studentId, $studentId, 'brain_dump', 'GET'), "Student lacks access to unentitled rise brain_dump");
        $this->assert(!$controller->testCheckAccess($studentId, $studentId, 'unknown_tool', 'GET'), "Unknown tool fails closed for student");

        // 5b. Parent access to student records
        $this->assert($controller->testCheckAccess($parentId, $studentId, 'mock_autopsy', 'GET'), "Parent can GET allowlisted mock_autopsy for entitled student");
        $this->assert($controller->testCheckAccess($parentId, $studentId, 'progress_radar', 'GET'), "Parent can GET allowlisted progress_radar for entitled student");
        $this->assert(!$controller->testCheckAccess($parentId, $studentId, 'mock_autopsy', 'POST'), "Parent CANNOT POST to mock_autopsy (read-only enforced)");
        $this->assert(!$controller->testCheckAccess($parentId, $studentId, 'identity_audit', 'GET'), "Parent CANNOT GET private identity_audit (excluded from allowlist)");
        $this->assert(!$controller->testCheckAccess($parentId, $studentId, 'operator_profile', 'GET'), "Parent CANNOT GET private operator_profile (excluded from allowlist)");
        $this->assert(!$controller->testCheckAccess($parentId, $studentId, 'brain_dump', 'GET'), "Parent CANNOT GET private brain_dump (excluded from allowlist and student unentitled)");

        // 5c. Stranger / Cross-student access
        $this->assert(!$controller->testCheckAccess($strangerId, $studentId, 'mock_autopsy', 'GET'), "Stranger student denied access to other student data");

        // 5d. Administrator bypass
        $this->assert($controller->testCheckAccess($adminId, $studentId, 'identity_audit', 'GET'), "Administrator bypasses tool restrictions for testing");
        $this->assert($controller->testCheckAccess($adminId, $studentId, 'brain_dump', 'GET'), "Administrator bypasses entitlement checks for unentitled student");
    }

    // ----------------------------------------------------
    // 6. FocusSessionController Coverage
    // ----------------------------------------------------
    protected function testFocusSessionControllerCoverage(): void {
        echo "\n[Test 6: FocusSessionController Coverage Matrix]\n";

        $repo = new EntitlementRepository();
        $auth = cnm_app(AuthorizationService::class) ?: new AuthorizationService(new AuthenticationManager(), $repo);
        $service = cnm_app(\CNM\Dashboard\Modules\Refocus\Services\FocusSessionService::class);
        $view = cnm_app(\CNM\Dashboard\App\View::class);

        $controller = new class($service, $view, $auth) extends FocusSessionController {
            public function testCheckAccess(int $cId, int $tId, string $tool, string $method): bool {
                return $this->checkAccess($cId, $tId, $tool, $method);
            }
        };

        $studentUnentitled = $this->createTestUser('student');
        $studentEntitled   = $this->createTestUser('student');
        $parentId          = $this->createTestUser('parent');
        $adminId           = $this->createTestUser('administrator');

        $this->linkParentStudent($parentId, $studentEntitled);

        $g = $repo->grantEntitlement($studentEntitled, 'refocus', ['source' => 'test', 'is_unlimited' => 1]);
        $this->createdEntitlementIds[] = $g['id'];

        $this->assert(!$controller->testCheckAccess($studentUnentitled, $studentUnentitled, 'focus_block', 'POST'), "Unentitled student denied focus_block access");
        $this->assert($controller->testCheckAccess($studentEntitled, $studentEntitled, 'focus_block', 'POST'), "Entitled student granted focus_block access");
        $this->assert(!$controller->testCheckAccess($parentId, $studentEntitled, 'focus_block', 'GET'), "Parent denied focus_block access (private behavioral tool)");
        $this->assert($controller->testCheckAccess($adminId, $studentUnentitled, 'focus_block', 'POST'), "Admin bypasses focus_block access check");

        // REST Execution with unauthenticated user
        wp_set_current_user(0);
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/refocus/session/start');
        $resp = $controller->startSession($req);
        $this->assert($resp->get_status() === 401, "Unauthenticated request to FocusSessionController returns 401");

        // REST Execution with unentitled user
        wp_set_current_user($studentUnentitled);
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/refocus/session/start');
        $resp = $controller->startSession($req);
        $this->assert($resp->get_status() === 403, "Unentitled student request to FocusSessionController returns 403");

        // REST Execution with entitled user
        wp_set_current_user($studentEntitled);
        $req = new WP_REST_Request('POST', '/cnm-dashboard/v1/refocus/session/start');
        $req->set_body_params(['planned_duration_seconds' => 1800]);
        $resp = $controller->startSession($req);
        $this->assert($resp->get_status() === 200, "Entitled student request to startSession returns 200 OK");

        // Clean up active session
        $controller->clearActiveSession(new WP_REST_Request('DELETE', '/cnm-dashboard/v1/refocus/session/active'));
    }

    // ----------------------------------------------------
    // 7. StudyPlannerController Coverage
    // ----------------------------------------------------
    protected function testStudyPlannerControllerCoverage(): void {
        echo "\n[Test 7: StudyPlannerController Coverage Matrix]\n";

        $repo = new EntitlementRepository();
        $auth = cnm_app(AuthorizationService::class) ?: new AuthorizationService(new AuthenticationManager(), $repo);
        $service = cnm_app(\CNM\Dashboard\Modules\StudyPlanner\Services\StudyPlannerService::class);
        $plannerRepo = cnm_app(\CNM\Dashboard\Modules\StudyPlanner\Database\StudyPlannerRepository::class);
        $view = cnm_app(\CNM\Dashboard\App\View::class);

        $controller = new class($service, $plannerRepo, $view, $auth) extends StudyPlannerController {
            public function testCheckAccess(int $cId, int $tId): bool {
                return $this->checkAccess($cId, $tId);
            }
        };

        $studentUnentitled = $this->createTestUser('student');
        $studentEntitled   = $this->createTestUser('student');
        $parentId          = $this->createTestUser('parent');

        $this->linkParentStudent($parentId, $studentEntitled);

        $g = $repo->grantEntitlement($studentEntitled, 'refocus', ['source' => 'test', 'is_unlimited' => 1]);
        $this->createdEntitlementIds[] = $g['id'];

        $this->assert(!$controller->testCheckAccess($studentUnentitled, $studentUnentitled), "Unentitled student denied study_planner access");
        $this->assert($controller->testCheckAccess($studentEntitled, $studentEntitled), "Entitled student granted study_planner access");

        // Parent GET access
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->assert($controller->testCheckAccess($parentId, $studentEntitled), "Parent granted GET access to entitled student's study planner");

        // Parent POST/PUT access
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->assert(!$controller->testCheckAccess($parentId, $studentEntitled), "Parent denied POST access to student's study planner");

        // REST request unauthenticated
        wp_set_current_user(0);
        $req = new WP_REST_Request('GET', '/cnm-dashboard/v1/planner/tasks');
        $resp = $controller->getTasks($req);
        $this->assert($resp->get_status() === 401, "Unauthenticated request to StudyPlannerController returns 401");

        // REST request unentitled
        wp_set_current_user($studentUnentitled);
        $req = new WP_REST_Request('GET', '/cnm-dashboard/v1/planner/tasks');
        $resp = $controller->getTasks($req);
        $this->assert($resp->get_status() === 403, "Unentitled student request to StudyPlannerController returns 403");

        // REST request entitled
        wp_set_current_user($studentEntitled);
        $req = new WP_REST_Request('GET', '/cnm-dashboard/v1/planner/tasks');
        $resp = $controller->getTasks($req);
        $this->assert($resp->get_status() === 200, "Entitled student request to getTasks returns 200 OK");
    }

    // ----------------------------------------------------
    // 8. TestController Coverage
    // ----------------------------------------------------
    protected function testTestControllerCoverage(): void {
        echo "\n[Test 8: TestController Coverage Matrix]\n";

        $repo = new EntitlementRepository();
        $auth = cnm_app(AuthorizationService::class) ?: new AuthorizationService(new AuthenticationManager(), $repo);
        $service = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
        $view = cnm_app(\CNM\Dashboard\App\View::class);

        $controller = new class($service, $view, $auth) extends TestController {
            public function testCheckAccess(int $uId, int $sId, string $action): bool {
                return $this->checkAccess($uId, $sId, $action);
            }
        };

        $studentUnentitled = $this->createTestUser('student');
        $studentEntitled   = $this->createTestUser('student');
        $parentId          = $this->createTestUser('parent');

        $this->linkParentStudent($parentId, $studentEntitled);

        // Grant RISE entitlement (contains readiness_meter)
        $g = $repo->grantEntitlement($studentEntitled, 'rise', ['source' => 'test', 'is_unlimited' => 1]);
        $this->createdEntitlementIds[] = $g['id'];

        $this->assert(!$controller->testCheckAccess($studentUnentitled, $studentUnentitled, 'read'), "Unentitled student denied TestController read");
        $this->assert($controller->testCheckAccess($studentEntitled, $studentEntitled, 'read'), "Entitled student granted TestController read");
        $this->assert($controller->testCheckAccess($studentEntitled, $studentEntitled, 'write'), "Entitled student granted TestController write");

        $this->assert($controller->testCheckAccess($parentId, $studentEntitled, 'read'), "Parent granted TestController read for mapped entitled student");
        $this->assert(!$controller->testCheckAccess($parentId, $studentEntitled, 'write'), "Parent denied TestController write");

        // REST request unentitled
        wp_set_current_user($studentUnentitled);
        $req = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/summary');
        $resp = $controller->getSummary($req);
        $this->assert($resp->get_status() === 403, "Unentitled student request to TestController returns 403");

        // REST request entitled
        wp_set_current_user($studentEntitled);
        $req = new WP_REST_Request('GET', '/cnm-dashboard/v1/tests/summary');
        $resp = $controller->getSummary($req);
        $this->assert($resp->get_status() === 200, "Entitled student request to getSummary returns 200 OK");
    }

    // ----------------------------------------------------
    // 9. Dashboard Shell Data Leakage Protection
    // ----------------------------------------------------
    protected function testDashboardShellDataLeakage(): void {
        echo "\n[Test 9: Dashboard Shell Data Leakage Protection]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');
        $parentId  = $this->createTestUser('parent');
        $this->linkParentStudent($parentId, $studentId);

        // Insert a dummy brain dump row for student
        $brainDumpRepo = cnm_app(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class) ?: new \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository();
        $dumpId = $brainDumpRepo->insert([
            'student_id'      => $studentId,
            'subject'         => 'Physics',
            'chapter'         => 'Thermodynamics',
            'reflection_text' => 'Deep private anxiety about exam pressure and parental expectations',
            'reflection'      => 'Deep private anxiety about exam pressure and parental expectations',
            'stress_level'    => 'High',
            'logged_at'       => current_time('mysql'),
        ]);

        $aggregator = cnm_app(DashboardAggregatorService::class);

        // 9a. Student WITHOUT rise entitlement: brain dumps filtered out
        wp_set_current_user($studentId);
        $dto1 = $aggregator->getDashboardData($studentId);
        $this->assert(empty($dto1->recentBrainDumps), "Unentitled student receives empty recentBrainDumps in DTO");
        $this->assert($dto1->latestBrainDump === null, "Unentitled student receives null latestBrainDump in DTO");

        // 9b. Student WITH rise entitlement: brain dumps included
        $g = $repo->grantEntitlement($studentId, 'rise', ['source' => 'test', 'is_unlimited' => 1]);
        $this->createdEntitlementIds[] = $g['id'];

        $dto2 = $aggregator->getDashboardData($studentId);
        $this->assert(!empty($dto2->recentBrainDumps), "Entitled student receives recentBrainDumps in DTO");

        // 9c. Parent viewing dashboard DTO: brain dumps filtered out even though student has rise!
        wp_set_current_user($parentId);
        $dto3 = $aggregator->getDashboardData($studentId);
        $this->assert(empty($dto3->recentBrainDumps), "Parent viewing student dashboard receives EMPTY recentBrainDumps (strictly protected)");
        $this->assert($dto3->latestBrainDump === null, "Parent viewing student dashboard receives NULL latestBrainDump");

        // Clean up dummy brain dump
        global $wpdb;
        $wpdb->delete($wpdb->prefix . 'cnm_brain_dumps', ['id' => $dumpId]);
    }

    // ----------------------------------------------------
    // Cleanup: Strictly isolated fixtures only
    // ----------------------------------------------------
    protected function tearDown(): void {
        echo "\n[Cleaning up isolated test fixtures...]\n";
        global $wpdb;

        // Clean parent mappings
        if (!empty($this->createdParentMappings)) {
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            foreach ($this->createdParentMappings as $mId) {
                $wpdb->delete($table, ['mapping_id' => $mId]);
            }
        }

        // Clean entitlements
        if (!empty($this->createdEntitlementIds)) {
            $table = $wpdb->prefix . 'cnm_entitlements';
            $auditTable = $wpdb->prefix . 'cnm_entitlement_audit_log';
            foreach ($this->createdEntitlementIds as $eId) {
                $wpdb->delete($table, ['id' => $eId]);
                $wpdb->delete($auditTable, ['entitlement_id' => $eId]);
            }
        }

        // Clean dynamic users
        if (!empty($this->createdUserIds)) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            foreach ($this->createdUserIds as $uId) {
                // Delete user's entitlements
                $table = $wpdb->prefix . 'cnm_entitlements';
                $wpdb->delete($table, ['student_id' => $uId]);
                // Delete user
                wp_delete_user($uId);
            }
        }

        echo "Cleaned up " . count($this->createdUserIds) . " test users and fixtures.\n";
    }
}

$suite = new PolicyCoverageReviewTest();
$suite->run();
