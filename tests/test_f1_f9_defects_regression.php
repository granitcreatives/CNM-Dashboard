<?php
/**
 * F1/F9 Defects Regression Test Suite
 *
 * Comprehensive regression verification covering the 5 source-confirmed F1/F9 defects:
 * 1. Separate grant retries from intentional reinstatement
 * 2. Make entitlement changes reliable (atomic mutations, depth handling, concurrency)
 * 3. Require explicit duration (is_unlimited=true or expires_at > starts_at, UTC normalization, product validation)
 * 4. Preserve terms during admin saves (finite purchase preservation, usermeta consistency)
 * 5. Apply field-level dashboard privacy (role-filtered DTO, sanitized actions/nextBestAction, cache key isolation)
 *
 * Safety & Isolation Guarantees:
 * - Student 95 row 24 invariant check before and after execution.
 * - Dynamic test user creation with unique run-specific hashes.
 * - Strict per-run fixture tracking and guaranteed teardown.
 * - Zero modification of pre-existing records or persistent state.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/public/wp-load.php';

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\EntitlementReconciliationService;
use CNM\Dashboard\App\Controllers\AdminController;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;

class F1F9DefectsRegressionTest {
    protected int $passCount = 0;
    protected int $failCount = 0;
    protected ?array $initialInvariant = null;

    protected array $createdUserIds = [];
    protected array $createdParentMappings = [];
    protected array $createdEntitlementIds = [];
    protected array $createdGenericFixtures = []; // ['table' => ..., 'id_col' => ..., 'id' => ...]

    public function run(): void {
        echo "\n======================================================\n";
        echo "RUNNING F1/F9 DEFECTS REGRESSION TEST SUITE\n";
        echo "======================================================\n";

        try {
            $this->recordInitialInvariant();

            $this->testDefect1_SeparateGrantRetriesFromReinstatement();
            $this->testDefect2_ReliableEntitlementChangesAndTransactions();
            $this->testDefect3_RequireExplicitDurationAndProductValidation();
            $this->testDefect4_PreserveTermsDuringAdminSaves();
            $this->testDefect5_FieldLevelDashboardPrivacy();

        } catch (\Throwable $e) {
            echo "\n[UNHANDLED EXCEPTION] " . $e->getMessage() . "\n";
            echo $e->getTraceAsString() . "\n";
            $this->failCount++;
        } finally {
            $this->tearDown();
            $this->verifyFinalInvariant();
        }

        echo "\n------------------------------------------------------\n";
        echo "REGRESSION RESULTS: Passed: {$this->passCount} | Failed: {$this->failCount}\n";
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
        $runId = substr(md5(uniqid('reg_', true)), 0, 8);
        $username = "reg_{$role}_{$runId}";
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

    // =========================================================================
    // DEFECT 1: Separate grant retries from intentional reinstatement
    // =========================================================================
    protected function testDefect1_SeparateGrantRetriesFromReinstatement(): void {
        echo "\n[Defect 1: Separate Grant Retries from Intentional Reinstatement]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');
        $adminId   = $this->createTestUser('administrator');

        // 1.1 Grant an entitlement and revoke it
        $g1 = $repo->grantEntitlement($studentId, 'refocus', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_reg_1001',
            'is_unlimited' => true,
            'notes'        => 'Initial purchase'
        ]);
        $this->createdEntitlementIds[] = $g1['id'];
        $this->assert($repo->hasAccess($studentId, 'refocus'), "1.1 Initial grant gives active access");

        $repo->revokeEntitlement($studentId, 'refocus', $adminId, 'Refund issued for order', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_reg_1001'
        ]);
        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "1.2 Access denied after revocation");

        // 1.2 Replaying identical grant identity on revoked entitlement must NOT reactivate it
        $replayBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'refocus', [
                'source'       => 'order_purchase',
                'reference_id' => 'order_reg_1001',
                'is_unlimited' => true
            ]);
        } catch (\InvalidArgumentException $e) {
            $replayBlocked = true;
        }
        $this->assert($replayBlocked, "1.3 Grant replay on revoked record throws InvalidArgumentException");
        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "1.3 Access remains denied after failed grant replay");

        // 1.3 Replaying identical grant identity on suspended entitlement must NOT reactivate it
        $g2 = $repo->grantEntitlement($studentId, 'rise', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_reg_1002',
            'is_unlimited' => true
        ]);
        $this->createdEntitlementIds[] = $g2['id'];
        $repo->suspendEntitlement($studentId, 'rise', $adminId, 'Payment pending', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_reg_1002'
        ]);
        $this->assert(!$repo->hasAccess($studentId, 'rise'), "1.4 Access denied after suspension");

        $suspendedReplayBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'rise', [
                'source'       => 'order_purchase',
                'reference_id' => 'order_reg_1002',
                'is_unlimited' => true
            ]);
        } catch (\InvalidArgumentException $e) {
            $suspendedReplayBlocked = true;
        }
        $this->assert($suspendedReplayBlocked, "1.4 Grant replay on suspended record throws InvalidArgumentException");

        // 1.4 Omitted starts_at on retry must preserve original terms
        $initialStartsAt = '2026-01-15 08:30:00';
        $g3 = $repo->grantEntitlement($studentId, 'rewire', [
            'source'       => 'admin_grant',
            'reference_id' => 'fixed_terms_1',
            'starts_at'    => $initialStartsAt,
            'is_unlimited' => true
        ]);
        $this->createdEntitlementIds[] = $g3['id'];

        // Retry with omitted starts_at
        $retryG3 = $repo->grantEntitlement($studentId, 'rewire', [
            'source'       => 'admin_grant',
            'reference_id' => 'fixed_terms_1',
            'is_unlimited' => true
        ]);
        $this->assert($retryG3['id'] === $g3['id'], "1.5 Idempotent retry returns existing record ID");
        $this->assert($retryG3['starts_at'] === $initialStartsAt, "1.5 Omitted starts_at on retry preserves original starts_at timestamp");

        // 1.5 Calling grantEntitlement with materially changed terms throws exception
        $termsChangedBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'rewire', [
                'source'       => 'admin_grant',
                'reference_id' => 'fixed_terms_1',
                'is_unlimited' => false,
                'expires_at'   => '2027-01-01 00:00:00'
            ]);
        } catch (\InvalidArgumentException $e) {
            $termsChangedBlocked = true;
        }
        $this->assert($termsChangedBlocked, "1.6 Grant replay with changed terms throws InvalidArgumentException requiring amendEntitlement");

        // 1.6 Intentional amendment requires amendEntitlement
        $amended = $repo->amendEntitlement(
            $studentId,
            'rewire',
            [
                'is_unlimited' => false,
                'expires_at'   => '2027-12-31 23:59:59',
                'notes'        => 'Amended finite access',
            ],
            $adminId,
            'Deliberate management policy change',
            [
                'source'       => 'admin_grant',
                'reference_id' => 'fixed_terms_1',
            ]
        );
        $this->assert((int)$amended['is_unlimited'] === 0, "1.7 amendEntitlement successfully updated is_unlimited to 0");
        $this->assert($amended['expires_at'] === '2027-12-31 23:59:59', "1.7 amendEntitlement successfully updated expires_at");

        // Verify audit log for amendment
        global $wpdb;
        $auditRow = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE entitlement_id = %d AND action = 'amend' ORDER BY id DESC LIMIT 1",
            $g3['id']
        ), ARRAY_A);
        $this->assert(!empty($auditRow) && (int)$auditRow['actor_id'] === $adminId, "1.7 Audit log records action='amend' with authorized actor ID");

        // 1.7 Intentional reinstatement requires reinstateEntitlement
        $reinstated = $repo->reinstateEntitlement($studentId, 'refocus', $adminId, 'Deliberate administrative reinstatement', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_reg_1001'
        ]);
        $this->assert($reinstated['status'] === 'active', "1.8 reinstateEntitlement restores status to 'active'");
        $this->assert($repo->hasAccess($studentId, 'refocus'), "1.8 Access restored after intentional reinstatement");

        $auditReinstate = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE entitlement_id = %d AND action = 'reinstate' ORDER BY id DESC LIMIT 1",
            $g1['id']
        ), ARRAY_A);
        $this->assert(!empty($auditReinstate) && (int)$auditReinstate['actor_id'] === $adminId, "1.8 Audit log records action='reinstate' with authorized actor ID");

        // 1.8 Preserve legitimate overlapping multi-source grants
        $multiSourceStudent = $this->createTestUser('student');
        $gOrder = $repo->grantEntitlement($multiSourceStudent, 'rise', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_multi_1',
            'is_unlimited' => true
        ]);
        $gAdmin = $repo->grantEntitlement($multiSourceStudent, 'rise', [
            'source'       => 'admin_grant',
            'reference_id' => 'admin_multi_1',
            'is_unlimited' => true
        ]);
        $this->createdEntitlementIds[] = $gOrder['id'];
        $this->createdEntitlementIds[] = $gAdmin['id'];

        $repo->revokeEntitlement($multiSourceStudent, 'rise', $adminId, 'Refund order', [
            'source'       => 'order_purchase',
            'reference_id' => 'order_multi_1'
        ]);
        $this->assert($repo->hasAccess($multiSourceStudent, 'rise'), "1.9 Multi-source: revoking order grant preserves active access via admin_grant");
    }

    // =========================================================================
    // DEFECT 2: Make entitlement changes reliable
    // =========================================================================
    protected function testDefect2_ReliableEntitlementChangesAndTransactions(): void {
        echo "\n[Defect 2: Reliable Entitlement Changes, Atomic Transactions & Concurrency]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');
        $adminId   = $this->createTestUser('administrator');
        global $wpdb;

        // 2.1 Persisted results: id must be > 0
        $g = $repo->grantEntitlement($studentId, 'refocus', [
            'source'       => 'admin_grant',
            'reference_id' => 'reliable_1',
            'is_unlimited' => true
        ]);
        $this->createdEntitlementIds[] = $g['id'];
        $this->assert((int)$g['id'] > 0, "2.1 grantEntitlement returns persisted record with ID > 0 (ID: {$g['id']})");

        // 2.2 Atomic mutation and audit write verification
        $auditCount = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE entitlement_id = %d AND action = 'grant'",
            $g['id']
        ));
        $this->assert($auditCount >= 1, "2.2 Audit log row was atomically committed alongside entitlement record");

        // 2.3 Transaction depth nesting handling
        // Verify that inner begin/commit do not prematurely commit outer transaction
        $nestedDepthInitial = $repo->getTransactionDepth();
        $this->assert($nestedDepthInitial === 0, "2.3 Initial transaction depth is 0");

        $repo->beginTransaction(); // depth 1
        $this->assert($repo->getTransactionDepth() === 1, "2.3 Transaction depth is 1 after outer begin");

        $repo->beginTransaction(); // depth 2
        $this->assert($repo->getTransactionDepth() === 2, "2.3 Transaction depth is 2 after inner begin");

        $repo->commitTransaction(); // depth decrements to 1, no actual DB commit
        $this->assert($repo->getTransactionDepth() === 1, "2.3 Inner commit decrements depth to 1 without committing DB transaction");

        $repo->rollbackTransaction(); // rolls back entire transaction, depth reset to 0
        $this->assert($repo->getTransactionDepth() === 0, "2.3 Rollback resets transaction depth to 0 and rolls back DB transaction");

        // 2.4 Atomicity under rollback: no orphan rows survive rollback
        $repo->beginTransaction();
        $wpdb->insert($wpdb->prefix . 'cnm_entitlements', [
            'student_id'   => $studentId,
            'product_code' => 'rewire',
            'status'       => 'active',
            'source'       => 'test_rollback',
            'reference_id' => 'orphan_check',
            'is_unlimited' => 1,
            'starts_at'    => current_time('mysql', 1),
            'created_at'   => current_time('mysql', 1),
            'updated_at'   => current_time('mysql', 1),
        ]);
        $testInsertedId = (int)$wpdb->insert_id;
        $repo->rollbackTransaction();

        $survived = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE id = %d",
            $testInsertedId
        ));
        $this->assert((int)$survived === 0, "2.4 No orphan row survived transaction rollback");

        // 2.5 Concurrency / Advisory Lock Serialization
        // Call grantEntitlement consecutively with identical key, asserting single row in DB
        $gA = $repo->grantEntitlement($studentId, 'rise', [
            'source'       => 'admin_grant',
            'reference_id' => 'concurrent_key',
            'is_unlimited' => true
        ]);
        $this->createdEntitlementIds[] = $gA['id'];

        $gB = $repo->grantEntitlement($studentId, 'rise', [
            'source'       => 'admin_grant',
            'reference_id' => 'concurrent_key',
            'is_unlimited' => true
        ]);
        $this->assert($gA['id'] === $gB['id'], "2.5 Concurrent/repeated grant returns exact same existing record");

        $countRows = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'rise' AND source = 'admin_grant' AND reference_id = 'concurrent_key'",
            $studentId
        ));
        $this->assert($countRows === 1, "2.5 Database contains exactly 1 unique entitlement row (no duplicates)");
    }

    // =========================================================================
    // DEFECT 3: Require explicit duration & product code validation
    // =========================================================================
    protected function testDefect3_RequireExplicitDurationAndProductValidation(): void {
        echo "\n[Defect 3: Require Explicit Duration & Product Code Validation]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');
        global $wpdb;

        // 3.1 Reject missing duration without is_unlimited=true
        $missingDurationBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'rewire', [
                'source' => 'test'
            ]);
        } catch (\InvalidArgumentException $e) {
            $missingDurationBlocked = true;
        }
        $this->assert($missingDurationBlocked, "3.1 Omission of is_unlimited=true without expires_at throws InvalidArgumentException");

        // 3.2 Reject invalid expiry date (expires_at <= starts_at)
        $invalidExpiryBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'rewire', [
                'source'       => 'test',
                'is_unlimited' => false,
                'starts_at'    => '2026-06-01 00:00:00',
                'expires_at'   => '2026-05-01 00:00:00' // before starts_at
            ]);
        } catch (\InvalidArgumentException $e) {
            $invalidExpiryBlocked = true;
        }
        $this->assert($invalidExpiryBlocked, "3.2 expires_at earlier than starts_at throws InvalidArgumentException");

        // 3.3 Reject unparseable date strings
        $unparseableDateBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'rewire', [
                'source'       => 'test',
                'is_unlimited' => false,
                'starts_at'    => 'not-a-valid-date',
                'expires_at'   => '2027-01-01 00:00:00'
            ]);
        } catch (\InvalidArgumentException $e) {
            $unparseableDateBlocked = true;
        }
        $this->assert($unparseableDateBlocked, "3.3 Unparseable date string throws InvalidArgumentException instead of defaulting to now");

        // 3.4 UTC timezone normalization from non-UTC DateTimeInterface
        $estTz = new \DateTimeZone('America/New_York'); // UTC-5 (or UTC-4 in summer)
        $inputDt = new \DateTime('2027-06-01 12:00:00', $estTz);
        // In UTC, 2027-06-01 12:00:00 EDT (UTC-4) is 2027-06-01 16:00:00 UTC
        $expectedUtc = clone $inputDt;
        $expectedUtc->setTimezone(new \DateTimeZone('UTC'));
        $expectedUtcStr = $expectedUtc->format('Y-m-d H:i:s');

        $gUtc = $repo->grantEntitlement($studentId, 'rewire', [
            'source'       => 'tz_test',
            'reference_id' => 'utc_check',
            'is_unlimited' => false,
            'expires_at'   => $inputDt
        ]);
        $this->createdEntitlementIds[] = $gUtc['id'];
        $this->assert($gUtc['expires_at'] === $expectedUtcStr, "3.4 DateTime with non-UTC timezone normalized to UTC in database ({$gUtc['expires_at']})");

        // 3.5 Malformed limited record with NULL expiry must be strictly denied
        $wpdb->insert($wpdb->prefix . 'cnm_entitlements', [
            'student_id'   => $studentId,
            'product_code' => 'refocus',
            'status'       => 'active',
            'source'       => 'malformed_test',
            'reference_id' => 'null_expiry',
            'is_unlimited' => 0,
            'expires_at'   => null, // malformed: limited but no expiry
            'starts_at'    => current_time('mysql', 1),
            'created_at'   => current_time('mysql', 1),
            'updated_at'   => current_time('mysql', 1),
        ]);
        $malformedId = (int)$wpdb->insert_id;
        $this->createdEntitlementIds[] = $malformedId;

        // Clear cache to evaluate directly
        $repo->clearCache($studentId);
        $this->assert(!$repo->hasAccess($studentId, 'refocus'), "3.5 hasAccess strictly DENIES access for malformed limited record with NULL expiry");

        // 3.6 Reject unrecognized product codes
        $unrecognizedBlocked = false;
        try {
            $repo->grantEntitlement($studentId, 'bogus_product', [
                'is_unlimited' => true
            ]);
        } catch (\InvalidArgumentException $e) {
            $unrecognizedBlocked = true;
        }
        $this->assert($unrecognizedBlocked, "3.6 Unrecognized product code ('bogus_product') is strictly rejected");

        // 3.7 Legacy reconciliation dry run does not silently rewrite unknown duration
        $legacyStudent = $this->createTestUser('student');
        update_user_meta($legacyStudent, 'cnm_access_rise', 1);

        $reconService = new EntitlementReconciliationService($repo);
        $report = $reconService->generateDryRunReport();
        $this->assert(isset($report['proposed_migrations']), "3.7 Reconciliation dry run produces proposed migrations report");
        // Verify report does not silently apply arbitrary duration or rewrite state
        $existingEntitlementsBefore = $repo->getStudentEntitlements($legacyStudent);
        $this->assert(empty($existingEntitlementsBefore), "3.7 Dry run does not mutate database or silently insert entitlements");
    }

    // =========================================================================
    // DEFECT 4: Preserve terms during admin saves
    // =========================================================================
    protected function testDefect4_PreserveTermsDuringAdminSaves(): void {
        echo "\n[Defect 4: Preserve Terms During Admin Saves & Usermeta Consistency]\n";

        $repo = new EntitlementRepository();
        $view = cnm_app(View::class) ?: new View();
        $assets = cnm_app(AssetManager::class) ?: new AssetManager();
        $adminCtrl = new AdminController($view, $assets);

        $studentId = $this->createTestUser('student');
        $adminId   = $this->createTestUser('administrator');
        global $wpdb;

        // 4.1 Student has finite purchase (expires in 45 days)
        $finiteExpiry = date('Y-m-d H:i:s', strtotime('+45 days'));
        $finiteGrant = $repo->grantEntitlement($studentId, 'refocus', [
            'source'       => 'order_purchase',
            'reference_id' => 'finite_order_99',
            'is_unlimited' => false,
            'expires_at'   => $finiteExpiry
        ]);
        $this->createdEntitlementIds[] = $finiteGrant['id'];
        $this->assert($repo->hasAccess($studentId, 'refocus'), "4.1 Initial finite purchase gives active access");

        // Admin saves student permissions WITHOUT changing refocus (permission stays 1)
        $adminCtrl->syncStudentPermissions($studentId, [
            'refocus'  => 1,
            'rewire'   => 0,
            'rise'     => 0,
            'full_cnm' => 0
        ], $adminId);

        // Assert: Finite grant terms preserved; no new unlimited admin grant created!
        $refocusGrants = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'refocus'",
            $studentId
        ), ARRAY_A);
        $this->assert(count($refocusGrants) === 1, "4.1 Admin save with unchanged permissions does NOT create new admin_grant (count remains 1)");
        $this->assert((int)$refocusGrants[0]['is_unlimited'] === 0, "4.1 Finite purchase is_unlimited=0 preserved (not converted to unlimited)");
        $this->assert($refocusGrants[0]['expires_at'] === $finiteExpiry, "4.1 Finite purchase expiry date preserved untouched");

        // 4.2 Unrelated account updates (e.g. password or name update) leave entitlements untouched
        wp_update_user([
            'ID'           => $studentId,
            'display_name' => 'Renamed Student Account'
        ]);
        $countAfterProfile = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d",
            $studentId
        ));
        $this->assert($countAfterProfile === 1, "4.2 Unrelated WordPress account profile update leaves entitlements untouched");

        // 4.3 Deliberate new grant toggled 0 -> 1 creates explicit duration with admin actor ID
        $adminCtrl->syncStudentPermissions($studentId, [
            'refocus'  => 1,
            'rewire'   => 1, // toggled 0 -> 1
            'rise'     => 0,
            'full_cnm' => 0
        ], $adminId, [
            'rewire' => ['is_unlimited' => true]
        ]);

        $rewireRow = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d AND product_code = 'rewire' AND status = 'active'",
            $studentId
        ), ARRAY_A);
        $this->assert(!empty($rewireRow), "4.3 Deliberate new admin grant created for rewire");
        $this->assert((int)$rewireRow['is_unlimited'] === 1, "4.3 Deliberate admin grant has explicit is_unlimited=1");
        $this->createdEntitlementIds[] = $rewireRow['id'];

        $auditGrant = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE entitlement_id = %d AND action = 'grant'",
            $rewireRow['id']
        ), ARRAY_A);
        $this->assert(!empty($auditGrant) && (int)$auditGrant['actor_id'] === $adminId, "4.3 Deliberate grant audit log records admin actor ID");

        // 4.4 Deliberate revocation toggled 1 -> 0 revokes with audited reason
        $adminCtrl->syncStudentPermissions($studentId, [
            'refocus'  => 1,
            'rewire'   => 0, // toggled 1 -> 0
            'rise'     => 0,
            'full_cnm' => 0
        ], $adminId);

        $this->assert(!$repo->hasAccess($studentId, 'rewire'), "4.4 Rewire access denied immediately after deliberate admin revocation");
        $auditRevoke = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE entitlement_id = %d AND action = 'revoke' ORDER BY id DESC LIMIT 1",
            $rewireRow['id']
        ), ARRAY_A);
        $this->assert(!empty($auditRevoke) && (int)$auditRevoke['actor_id'] === $adminId, "4.4 Deliberate revocation audit log records admin actor ID");

        // 4.5 Usermeta consistency
        $metaRewire = (int)get_user_meta($studentId, 'cnm_access_rewire', true);
        $metaRefocus = (int)get_user_meta($studentId, 'cnm_access_refocus', true);
        $this->assert($metaRewire === 0, "4.5 Usermeta cnm_access_rewire matches authoritative access (0)");
        $this->assert($metaRefocus === 1, "4.5 Usermeta cnm_access_refocus matches authoritative access (1)");
    }

    // =========================================================================
    // DEFECT 5: Apply field-level dashboard privacy
    // =========================================================================
    protected function testDefect5_FieldLevelDashboardPrivacy(): void {
        echo "\n[Defect 5: Field-Level Dashboard Privacy & Cache Key Isolation]\n";

        $repo = new EntitlementRepository();
        $studentId = $this->createTestUser('student');
        $parentId  = $this->createTestUser('parent');
        $this->linkParentStudent($parentId, $studentId);
        global $wpdb;

        // 5.1 Grant full entitlements to student so tools are active
        $g1 = $repo->grantEntitlement($studentId, 'refocus', ['source' => 'admin_grant', 'is_unlimited' => true]);
        $g2 = $repo->grantEntitlement($studentId, 'rise', ['source' => 'admin_grant', 'is_unlimited' => true]);
        $g3 = $repo->grantEntitlement($studentId, 'rewire', ['source' => 'admin_grant', 'is_unlimited' => true]);
        $this->createdEntitlementIds[] = $g1['id'];
        $this->createdEntitlementIds[] = $g2['id'];
        $this->createdEntitlementIds[] = $g3['id'];

        // Seed sensitive psychological & behavioral records
        $privIdentity = "CONFIDENTIAL_PANIC_FEAR_OF_FAILURE";
        $wpdb->insert($wpdb->prefix . 'cnm_identity_audits', [
            'student_id'         => $studentId,
            'identity_statement' => $privIdentity,
            'limiting_belief'    => 'I will fail the upcoming entrance test',
            'created_at'         => current_time('mysql'),
        ]);
        $this->createdGenericFixtures[] = ['table' => $wpdb->prefix . 'cnm_identity_audits', 'id_col' => 'audit_id', 'id' => (int)$wpdb->insert_id];

        $privTrigger = "CONFIDENTIAL_PARENTAL_EXPECTATIONS";
        $wpdb->insert($wpdb->prefix . 'cnm_panic_trigger_detector', [
            'student_id'     => $studentId,
            'panic_score'    => 95,
            'primary_trigger'=> $privTrigger,
            'created_at'     => current_time('mysql'),
        ]);
        $this->createdGenericFixtures[] = ['table' => $wpdb->prefix . 'cnm_panic_trigger_detector', 'id_col' => 'id', 'id' => (int)$wpdb->insert_id];

        $wpdb->insert($wpdb->prefix . 'cnm_fear_deconstructor', [
            'student_id'   => $studentId,
            'primary_fear' => 'Terrified of disappointing parents',
            'fear_score'   => 88,
            'created_at'   => current_time('mysql'),
        ]);
        $this->createdGenericFixtures[] = ['table' => $wpdb->prefix . 'cnm_fear_deconstructor', 'id_col' => 'id', 'id' => (int)$wpdb->insert_id];

        $wpdb->insert($wpdb->prefix . 'cnm_cognitive_bugs', [
            'student_id' => $studentId,
            'bug_title'  => 'Procrastinating on Physics problems due to anxiety',
            'status'     => 'open',
            'logged_at'  => current_time('mysql'),
        ]);
        $this->createdGenericFixtures[] = ['table' => $wpdb->prefix . 'cnm_cognitive_bugs', 'id_col' => 'id', 'id' => (int)$wpdb->insert_id];

        $privReflection = "CONFIDENTIAL_BREAKDOWN_IN_STUDY_ROOM";
        $wpdb->insert($wpdb->prefix . 'cnm_brain_dumps', [
            'student_id'      => $studentId,
            'subject'         => 'Chemistry',
            'chapter'         => 'Organic',
            'reflection_text' => $privReflection,
            'reflection'      => $privReflection,
            'stress_level'    => 'Critical',
            'logged_at'       => current_time('mysql'),
        ]);
        $this->createdGenericFixtures[] = ['table' => $wpdb->prefix . 'cnm_brain_dumps', 'id_col' => 'id', 'id' => (int)$wpdb->insert_id];

        $privWin = "CONFIDENTIAL_EMOTIONAL_WIN";
        $wpdb->insert($wpdb->prefix . 'cnm_win_vault', [
            'student_id'  => $studentId,
            'title'       => $privWin,
            'description' => 'Managed to breathe through a panic attack',
            'created_at'  => current_time('mysql'),
        ]);
        $this->createdGenericFixtures[] = ['table' => $wpdb->prefix . 'cnm_win_vault', 'id_col' => 'win_id', 'id' => (int)$wpdb->insert_id];

        $aggregator = cnm_app(DashboardAggregatorService::class);

        // 5.2 Student caller view: student sees own sensitive data
        wp_set_current_user($studentId);
        $studentDto = $aggregator->getDashboardData($studentId, $studentId);
        $this->assert($studentDto->identityStatement === $privIdentity, "5.2 Student caller receives own identityStatement");
        $this->assert($studentDto->panicPrimaryTrigger === $privTrigger, "5.2 Student caller receives own panicPrimaryTrigger");
        $this->assert($studentDto->panicScore === 95, "5.2 Student caller receives own panicScore (95)");
        $this->assert($studentDto->fearCount >= 1, "5.2 Student caller receives fearCount");
        $this->assert($studentDto->cognitiveBugsCount >= 1, "5.2 Student caller receives cognitiveBugsCount");
        $this->assert(!empty($studentDto->recentBrainDumps), "5.2 Student caller receives recentBrainDumps");
        $this->assert($studentDto->stressLevel === 'Critical', "5.2 Student caller receives actual stressLevel ('Critical')");

        // 5.3 Parent caller view: all sensitive fields strictly censored
        wp_set_current_user($parentId);
        $parentDto = $aggregator->getDashboardData($studentId, $parentId);
        $this->assert($parentDto->identityStatement === null, "5.3 Parent view: identityStatement is NULL");
        $this->assert($parentDto->panicPrimaryTrigger === null, "5.3 Parent view: panicPrimaryTrigger is NULL");
        $this->assert($parentDto->panicScore === null, "5.3 Parent view: panicScore is NULL (redacted)");
        $this->assert(($parentDto->availability['panic_score'] ?? '') === 'redacted', "5.3 Parent view: panicScore availability is 'redacted'");
        $this->assert($parentDto->fearCount === null, "5.3 Parent view: fearCount is NULL (redacted)");
        $this->assert(($parentDto->availability['fear_count'] ?? '') === 'redacted', "5.3 Parent view: fearCount availability is 'redacted'");
        $this->assert($parentDto->cognitiveBugsCount === null, "5.3 Parent view: cognitiveBugsCount is NULL (redacted)");
        $this->assert(($parentDto->availability['cognitive_bugs'] ?? '') === 'redacted', "5.3 Parent view: cognitive_bugs availability is 'redacted'");
        $this->assert(empty($parentDto->recentBrainDumps), "5.3 Parent view: recentBrainDumps is EMPTY []");
        $this->assert(empty($parentDto->recentWins), "5.3 Parent view: recentWins is EMPTY []");
        $this->assert(empty($parentDto->stressHistory), "5.3 Parent view: stressHistory is EMPTY []");
        $this->assert($parentDto->stressLevel === 'Unavailable', "5.3 Parent view: stressLevel is 'Unavailable'");

        // 5.4 Parent recommendations & actions sanitized
        if ($parentDto->nextBestAction) {
            $nbaStr = json_encode($parentDto->nextBestAction);
            $this->assert(strpos($nbaStr, $privTrigger) === false, "5.4 Parent nextBestAction does NOT contain private panic trigger");
            $this->assert(strpos($nbaStr, $privReflection) === false, "5.4 Parent nextBestAction does NOT contain private reflection");
            $this->assert(strpos($nbaStr, 'Reset Engine') === false, "5.4 Parent nextBestAction does NOT recommend psychiatric reset engine");
        }

        foreach ($parentDto->systemActions as $act) {
            $this->assert($act['id'] !== 'action_bug_tracker', "5.4 Parent systemActions excludes action_bug_tracker");
            $this->assert($act['id'] !== 'action_focus_session', "5.4 Parent systemActions excludes action_focus_session");
        }

        // 5.5 Cache Key Isolation across Student and Parent
        // Call student DTO to warm cache
        wp_set_current_user($studentId);
        $studentCached = $aggregator->getDashboardData($studentId, $studentId);
        $this->assert($studentCached->panicScore === 95, "5.5 Student view cached with panicScore 95");

        // Immediately call parent DTO - must NOT return cached student DTO!
        wp_set_current_user($parentId);
        $parentIsolated = $aggregator->getDashboardData($studentId, $parentId);
        $this->assert($parentIsolated->panicScore === null, "5.5 Cache Isolation: Parent caller receives NULL panicScore (NOT contaminated by student cache)");
        $this->assert($parentIsolated->identityStatement === null, "5.5 Cache Isolation: Parent caller receives NULL identityStatement");

        // 5.6 Unentitled student caller view
        $unentitledStudent = $this->createTestUser('student');
        wp_set_current_user($unentitledStudent);
        $unentitledDto = $aggregator->getDashboardData($unentitledStudent, $unentitledStudent);
        $this->assert($unentitledDto->predictedRankConfidence === 'Unavailable', "5.6 Unentitled student: predictedRankConfidence is 'Unavailable'");
        $this->assert($unentitledDto->predictedRankTrajectory === 'Unavailable', "5.6 Unentitled student: predictedRankTrajectory is 'Unavailable'");
        $this->assert($unentitledDto->confidenceStatus === 'Unavailable', "5.6 Unentitled student: confidenceStatus is 'Unavailable'");
        $this->assert(empty($unentitledDto->dailyMissions), "5.6 Unentitled student: dailyMissions is EMPTY []");
        $this->assert(empty($unentitledDto->subjectBreakdown), "5.6 Unentitled student: subjectBreakdown is EMPTY []");
        $this->assert($unentitledDto->cognitiveBugsCount === null, "5.6 Unentitled student: cognitiveBugsCount is NULL (unavailable)");
        $this->assert(($unentitledDto->availability['cognitive_bugs'] ?? '') === 'unavailable', "5.6 Unentitled student: cognitive_bugs availability is 'unavailable'");
    }

    // =========================================================================
    // Cleanup: Strictly isolated fixtures only
    // =========================================================================
    protected function tearDown(): void {
        echo "\n[Cleaning up isolated test fixtures...]\n";
        global $wpdb;

        // Clean generic fixtures
        if (!empty($this->createdGenericFixtures)) {
            foreach ($this->createdGenericFixtures as $f) {
                $wpdb->delete($f['table'], [$f['id_col'] => $f['id']]);
            }
        }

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
                $wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $uId]);
                wp_delete_user($uId);
            }
        }

        echo "Cleaned up " . count($this->createdUserIds) . " dynamic test users and fixtures.\n";
    }
}

// Execute the test suite
$test = new F1F9DefectsRegressionTest();
$test->run();
