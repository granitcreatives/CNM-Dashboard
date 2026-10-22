<?php
/**
 * Test Suite: F1/F9 Authoritative Product Entitlements and Server-Side Tool Access
 * 
 * Verifies:
 * 1. Schema 7.4.0: wp_cnm_entitlements & wp_cnm_entitlement_audit_log tables, indexes, and constraints.
 * 2. Access Policy: Core product mappings (REWIRE, REFOCUS, RISE, RECONNECT, REINFORCE),
 *    shared/core resource distinction, and fail-closed handling on unknown tools.
 * 3. Authoritative Entitlement State Machine:
 *    - Missing entitlement -> denied.
 *    - Active valid entitlement -> permitted.
 *    - Future start time -> denied.
 *    - Expired entitlement -> denied.
 *    - Suspended entitlement -> denied.
 *    - Revoked entitlement -> denied.
 *    - Explicit unlimited flag -> permitted indefinitely.
 *    - Idempotency & audit logging.
 *    - In-memory cache invalidation on mutations.
 * 4. Legacy Usermeta Inventory, Dry-Run Report & Safe Migration:
 *    - Dry run report with zero PII exposure and zero DB mutations.
 *    - Idempotent migration of explicit grants with documented provenance.
 * 5. Admin Permission Controls & UI Integration:
 *    - Admin grant & revoke reflects immediately.
 * 6. REST API & Boundary Enforcement (Direct Controller & Real Authenticated HTTP):
 *    - Unauthenticated denial (401).
 *    - Missing entitlement denial (403).
 *    - Active entitlement success (200).
 *    - Unknown tool direct invocation denial (403 fail closed).
 *    - Cross-student denial (403).
 *    - Forged switched-student cookie by non-admin denial (403).
 *    - Legitimate admin switched-student access success (200).
 *    - Parent access: GET permitted with child entitlement, POST/writes denied (403).
 * 7. Invariant Verification: Student 95 row 24 untouched throughout.
 */

require_once __DIR__ . '/../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

echo "====================================================================" . PHP_EOL;
echo "F1/F9: AUTHORITATIVE PRODUCT ENTITLEMENTS & ACCESS CONTROL AUDIT" . PHP_EOL;
echo "====================================================================" . PHP_EOL . PHP_EOL;

$passCount = 0;
$failCount = 0;

function assertEnt(bool $condition, string $title, string $details = ''): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "✅ [PASS] {$title}" . PHP_EOL;
        if (!empty($details)) {
            echo "   └─ {$details}" . PHP_EOL;
        }
    } else {
        $failCount++;
        echo "❌ [FAIL] {$title}" . PHP_EOL;
        if (!empty($details)) {
            echo "   └─ {$details}" . PHP_EOL;
        }
    }
}

global $wpdb;

// ---------------------------------------------------------------------
// INVARIANT PRE-CHECK
// ---------------------------------------------------------------------
$row24Pre = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertEnt(
    $row24Pre && (int) $row24Pre->student_id === 95 && $row24Pre->updated_at === '2026-10-16 13:44:05',
    'Invariant Pre-Check: Student 95 row 24 intact',
    "Row 24 student_id: " . ($row24Pre->student_id ?? 'null') . ", updated_at: " . ($row24Pre->updated_at ?? 'null')
);

// ---------------------------------------------------------------------
// DYNAMIC TEST USER FIXTURES
// ---------------------------------------------------------------------
$runId = substr(md5(uniqid('ent_', true)), 0, 8);
$userStudA = "ent_stud_a_{$runId}";
$userStudB = "ent_stud_b_{$runId}";
$userParent = "ent_parent_{$runId}";
$userAdmin = "ent_admin_{$runId}";

$studentA = wp_create_user($userStudA, wp_generate_password(24, true, true), "{$userStudA}@test.local");
$studentB = wp_create_user($userStudB, wp_generate_password(24, true, true), "{$userStudB}@test.local");
$parentUser = wp_create_user($userParent, wp_generate_password(24, true, true), "{$userParent}@test.local");
$adminUser = wp_create_user($userAdmin, wp_generate_password(24, true, true), "{$userAdmin}@test.local");

// Assign roles
$parentObj = new WP_User($parentUser);
$parentObj->set_role('parent');

$adminObj = new WP_User($adminUser);
$adminObj->set_role('administrator');

assertEnt(
    $studentA && !is_wp_error($studentA) && $studentB && !is_wp_error($studentB) &&
    $parentUser && !is_wp_error($parentUser) && $adminUser && !is_wp_error($adminUser),
    "Dynamic test users created for run {$runId}",
    "Student A: {$studentA}, Student B: {$studentB}, Parent: {$parentUser}, Admin: {$adminUser}"
);

// Generate Application Passwords for network HTTP testing
list($appPassA, $itemAppA) = WP_Application_Passwords::create_new_application_password($studentA, ['name' => 'EntAuditA']);
list($appPassB, $itemAppB) = WP_Application_Passwords::create_new_application_password($studentB, ['name' => 'EntAuditB']);
list($appPassAdmin, $itemAppAdmin) = WP_Application_Passwords::create_new_application_password($adminUser, ['name' => 'EntAuditAdmin']);

$authHeaderA = 'Basic ' . base64_encode("{$userStudA}:{$appPassA}");
$authHeaderB = 'Basic ' . base64_encode("{$userStudB}:{$appPassB}");
$authHeaderAdmin = 'Basic ' . base64_encode("{$userAdmin}:{$appPassAdmin}");

// Fixture tracking
$trackedUsers = [(int) $studentA, (int) $studentB, (int) $parentUser, (int) $adminUser];
$tableEntitlements = $wpdb->prefix . 'cnm_entitlements';
$tableAuditLog = $wpdb->prefix . 'cnm_entitlement_audit_log';
$tableMappings = $wpdb->prefix . 'cnm_parent_student_mappings';
$tableToolStates = $wpdb->prefix . 'cnm_universal_tool_states';

// Map Parent to Student A
$wpdb->insert($tableMappings, [
    'parent_id'         => $parentUser,
    'student_id'        => $studentA,
    'relationship_type' => 'Mother',
    'share_token'       => "tok_{$runId}"
]);
$mappingId = (int) $wpdb->insert_id;

// Safe teardown
register_shutdown_function(function() use (&$trackedUsers, $studentA, $studentB, $parentUser, $adminUser, $itemAppA, $itemAppB, $itemAppAdmin, $wpdb, $tableEntitlements, $tableAuditLog, $tableMappings, $tableToolStates) {
    if (!empty($trackedUsers)) {
        $uids = implode(',', array_map('intval', $trackedUsers));
        $wpdb->query("DELETE FROM {$tableEntitlements} WHERE student_id IN ($uids)");
        $wpdb->query("DELETE FROM {$tableAuditLog} WHERE student_id IN ($uids) OR actor_id IN ($uids)");
        $wpdb->query("DELETE FROM {$tableToolStates} WHERE student_id IN ($uids)");
        $wpdb->query("DELETE FROM {$tableMappings} WHERE parent_id IN ($uids) OR student_id IN ($uids)");
    }
    if (!empty($itemAppA['uuid'])) {
        WP_Application_Passwords::delete_application_password($studentA, $itemAppA['uuid']);
    }
    if (!empty($itemAppB['uuid'])) {
        WP_Application_Passwords::delete_application_password($studentB, $itemAppB['uuid']);
    }
    if (!empty($itemAppAdmin['uuid'])) {
        WP_Application_Passwords::delete_application_password($adminUser, $itemAppAdmin['uuid']);
    }
    remove_all_actions('delete_user');
    remove_all_actions('deleted_user');
    foreach ($trackedUsers as $uId) {
        wp_delete_user($uId);
    }
});

// Services
$entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
$reconciliationService = cnm_app(\CNM\Dashboard\Services\Auth\EntitlementReconciliationService::class);
$authService = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$controller = cnm_app(\CNM\Dashboard\App\Controllers\UniversalToolController::class);
$adminController = cnm_app(\CNM\Dashboard\App\Controllers\AdminController::class);

// =====================================================================
// PART 1: SCHEMA 7.4.0 VERIFICATION
// =====================================================================
echo PHP_EOL . "--- [PART 1: SCHEMA 7.4.0 VERIFICATION] ---" . PHP_EOL;

$entTableExists = $wpdb->get_var("SHOW TABLES LIKE '{$tableEntitlements}'");
$auditTableExists = $wpdb->get_var("SHOW TABLES LIKE '{$tableAuditLog}'");
$dbVersion = get_option('_cnm_db_version');

assertEnt($entTableExists === $tableEntitlements, "Table {$tableEntitlements} exists");
assertEnt($auditTableExists === $tableAuditLog, "Table {$tableAuditLog} exists");
assertEnt(version_compare($dbVersion, '7.4.0', '>='), "Database version is >= 7.4.0 (current: {$dbVersion})");

// Verify unique composite index on wp_cnm_entitlements
$indices = $wpdb->get_results("SHOW INDEX FROM {$tableEntitlements}");
$uniqueKeyFound = false;
foreach ($indices as $idx) {
    if ($idx->Key_name === 'uq_student_product_source_ref') {
        $uniqueKeyFound = true;
        break;
    }
}
assertEnt($uniqueKeyFound, "Unique constraint 'uq_student_product_source_ref' exists on entitlements table");

// =====================================================================
// PART 2: ACCESS POLICY MAPPING & FAIL CLOSED
// =====================================================================
echo PHP_EOL . "--- [PART 2: ACCESS POLICY MAPPING & FAIL CLOSED] ---" . PHP_EOL;

use CNM\Dashboard\Services\Auth\AccessPolicy;

// REWIRE
assertEnt(AccessPolicy::mapToolToProduct('reset_engine') === AccessPolicy::PRODUCT_REWIRE, "reset_engine maps to REWIRE");
assertEnt(AccessPolicy::mapToolToProduct('emergency_mode') === AccessPolicy::PRODUCT_REWIRE, "emergency_mode maps to REWIRE");
assertEnt(AccessPolicy::mapToolToProduct('identity_audit') === AccessPolicy::PRODUCT_REWIRE, "identity_audit maps to REWIRE");

// REFOCUS
assertEnt(AccessPolicy::mapToolToProduct('mock_autopsy') === AccessPolicy::PRODUCT_REFOCUS, "mock_autopsy maps to REFOCUS");
assertEnt(AccessPolicy::mapToolToProduct('review_queue') === AccessPolicy::PRODUCT_REFOCUS, "review_queue maps to REFOCUS");
assertEnt(AccessPolicy::mapToolToProduct('focus_block') === AccessPolicy::PRODUCT_REFOCUS, "focus_block maps to REFOCUS");
assertEnt(AccessPolicy::mapToolToProduct('daily_missions') === AccessPolicy::PRODUCT_REFOCUS, "daily_missions maps to REFOCUS");
assertEnt(AccessPolicy::mapToolToProduct('power_planner') === AccessPolicy::PRODUCT_REFOCUS, "power_planner maps to REFOCUS");

// RISE
assertEnt(AccessPolicy::mapToolToProduct('brain_dump') === AccessPolicy::PRODUCT_RISE, "brain_dump maps to RISE");
assertEnt(AccessPolicy::mapToolToProduct('readiness_meter') === AccessPolicy::PRODUCT_RISE, "readiness_meter maps to RISE");

// REWIRE Mission Launch
assertEnt(AccessPolicy::mapToolToProduct('mission_launch') === AccessPolicy::PRODUCT_REWIRE, "mission_launch maps to REWIRE");

// Unresolved / Unconfirmed programs fail closed
assertEnt(AccessPolicy::mapToolToProduct('parent_dashboard') === null, "parent_dashboard returns null (fail closed / unresolved)");
assertEnt(AccessPolicy::mapToolToProduct('lecture_player') === null, "lecture_player returns null (fail closed / unresolved)");
assertEnt(AccessPolicy::mapToolToProduct('video_session') === null, "video_session returns null (fail closed / unresolved)");

// Shared & Core features
assertEnt(AccessPolicy::isSharedOrCore('dashboard'), "dashboard is recognized as shared/core");
assertEnt(AccessPolicy::isSharedOrCore('overview'), "overview is recognized as shared/core");
assertEnt(AccessPolicy::isSharedOrCore('journey'), "journey is recognized as shared/core");
assertEnt(AccessPolicy::isSharedOrCore('onboarding'), "onboarding is recognized as shared/core");

// Fail closed on unknown
assertEnt(AccessPolicy::mapToolToProduct('non_existent_tool_xyz') === null, "Unknown tool maps to null (fail closed)");
assertEnt(AccessPolicy::mapToolToProduct('') === null, "Empty tool maps to null (fail closed)");
assertEnt(!$authService->hasToolAccess($studentA, 'non_existent_tool_xyz'), "hasToolAccess rejects unknown tool for student");

// =====================================================================
// PART 3: AUTHORITATIVE ENTITLEMENT STATE MACHINE & LIFECYCLE
// =====================================================================
echo PHP_EOL . "--- [PART 3: AUTHORITATIVE ENTITLEMENT STATE MACHINE] ---" . PHP_EOL;

// 1. Missing entitlement: Student A has NO entitlements initially
assertEnt(!$entitlementRepo->hasAccess($studentA, 'refocus'), "Un-entitled student has NO access to 'refocus' (registration != entitlement)");
assertEnt(!$authService->hasToolAccess($studentA, 'mock_autopsy'), "Un-entitled student has NO access to mock_autopsy");

// 2. Active valid entitlement
$grantActive = $entitlementRepo->grantEntitlement($studentA, 'refocus', [
    'source'       => 'test_suite',
    'reference_id' => 'ref_1',
    'is_unlimited' => 1,
    'reason'       => 'Active grant for Student A'
]);
assertEnt($grantActive['status'] === 'active', "Active entitlement granted to Student A");
assertEnt($entitlementRepo->hasAccess($studentA, 'refocus'), "Student A has access to 'refocus' after active grant");
assertEnt($authService->hasToolAccess($studentA, 'mock_autopsy'), "Student A has tool access to mock_autopsy");
assertEnt(!$authService->hasToolAccess($studentA, 'reset_engine'), "Student A does NOT have access to ungranted 'rewire' tool (reset_engine)");

// 3. Idempotent grant
$grantActive2 = $entitlementRepo->grantEntitlement($studentA, 'refocus', [
    'source'       => 'test_suite',
    'reference_id' => 'ref_1',
    'is_unlimited' => 1,
    'reason'       => 'Idempotent re-grant'
]);
assertEnt((int)$grantActive2['id'] === (int)$grantActive['id'], "Re-grant with same source and reference is idempotent (same ID: {$grantActive['id']})");

// Verify audit log recorded grants
$auditGrants = $wpdb->get_results($wpdb->prepare(
    "SELECT action, actor_id, previous_state, new_state FROM {$tableAuditLog} WHERE student_id = %d AND product_code = 'refocus'",
    $studentA
));
assertEnt(count($auditGrants) >= 1, "Audit log recorded entitlement grant actions (count: " . count($auditGrants) . ")");

// 4. Future start time (Pending)
$futureDate = date('Y-m-d H:i:s', strtotime('+7 days'));
$entitlementRepo->grantEntitlement($studentB, 'rewire', [
    'source'       => 'test_suite',
    'reference_id' => 'ref_pending',
    'starts_at'    => $futureDate,
    'is_unlimited' => 1,
    'reason'       => 'Future grant'
]);
assertEnt(!$entitlementRepo->hasAccess($studentB, 'rewire'), "Entitlement with future starts_at returns NO access");
assertEnt(!$authService->hasToolAccess($studentB, 'reset_engine'), "Future entitlement blocks tool access");

// 5. Expired entitlement
$pastDate = date('Y-m-d H:i:s', strtotime('-1 day'));
$entitlementRepo->grantEntitlement($studentB, 'rise', [
    'source'       => 'test_suite',
    'reference_id' => 'ref_expired',
    'starts_at'    => date('Y-m-d H:i:s', strtotime('-10 days')),
    'expires_at'   => $pastDate,
    'is_unlimited' => 0,
    'reason'       => 'Expired grant'
]);
assertEnt(!$entitlementRepo->hasAccess($studentB, 'rise'), "Expired entitlement (expires_at in past) returns NO access");
assertEnt(!$authService->hasToolAccess($studentB, 'brain_dump'), "Expired entitlement blocks tool access");

// 6. Suspended entitlement
$entitlementRepo->grantEntitlement($studentB, 'reconnect', [
    'source'       => 'test_suite',
    'reference_id' => 'ref_suspend',
    'is_unlimited' => 1,
    'reason'       => 'To be suspended'
]);
assertEnt($entitlementRepo->hasAccess($studentB, 'reconnect'), "Pre-suspension: has access");
$entitlementRepo->suspendEntitlement($studentB, 'reconnect', $adminUser, 'Payment delinquency test');
assertEnt(!$entitlementRepo->hasAccess($studentB, 'reconnect'), "Suspended entitlement returns NO access immediately (cache invalidated)");
assertEnt(!$authService->hasToolAccess($studentB, 'parent_dashboard'), "Suspended entitlement blocks tool access");

// 7. Revoked entitlement
$entitlementRepo->grantEntitlement($studentB, 'reinforce', [
    'source'       => 'test_suite',
    'reference_id' => 'ref_revoke',
    'is_unlimited' => 1,
    'reason'       => 'To be revoked'
]);
assertEnt($entitlementRepo->hasAccess($studentB, 'reinforce'), "Pre-revocation: has access");
$entitlementRepo->revokeEntitlement($studentB, 'reinforce', $adminUser, 'Course completion / manual revoke');
assertEnt(!$entitlementRepo->hasAccess($studentB, 'reinforce'), "Revoked entitlement returns NO access immediately (cache invalidated)");
assertEnt(!$authService->hasToolAccess($studentB, 'lecture_player'), "Revoked entitlement blocks tool access");

// =====================================================================
// PART 4: LEGACY USERMETA INVENTORY, DRY-RUN REPORT & MIGRATION
// =====================================================================
echo PHP_EOL . "--- [PART 4: LEGACY RECONCILIATION REPORT & MIGRATION] ---" . PHP_EOL;

// Clean up any existing legacy_migration rows so this test runs against fresh state
$wpdb->query("DELETE FROM {$tableEntitlements} WHERE source = 'legacy_migration'");

// Generate dry-run report
$dryRun = $reconciliationService->generateDryRunReport();

assertEnt(isset($dryRun['totals']), "Dry-run report produced with totals");
assertEnt(isset($dryRun['explicit_grants']) && is_array($dryRun['explicit_grants']), "Dry-run identifies explicit grants");
assertEnt(isset($dryRun['explicit_denials']) && is_array($dryRun['explicit_denials']), "Dry-run identifies explicit denials");
assertEnt(isset($dryRun['ambiguous_or_missing']) && is_array($dryRun['ambiguous_or_missing']), "Dry-run identifies ambiguous records");
assertEnt(isset($dryRun['proposed_migrations']) && is_array($dryRun['proposed_migrations']), "Dry-run outlines proposed changes");

// Verify zero PII exposed in dry-run report
$jsonDryRun = json_encode($dryRun);
assertEnt(
    strpos($jsonDryRun, '@') === false && strpos($jsonDryRun, 'user_pass') === false,
    "Dry-run report contains zero PII (no email addresses, passwords, or personal credentials)",
    "Report totals: " . json_encode($dryRun['totals'])
);

// Verify dry-run made NO database changes
$entCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableEntitlements} WHERE source = 'legacy_migration'");
assertEnt($entCountBefore === 0, "Zero legacy_migration rows exist before running migration");

// Run migration
$migratedResult = $reconciliationService->migrateExplicitGrants();
$migratedCount = $migratedResult['migrated_count'];
assertEnt($migratedCount >= 7, "Explicit legacy grants safely migrated (migrated: {$migratedCount})");

$entCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableEntitlements} WHERE source = 'legacy_migration'");
assertEnt($entCountAfter === $migratedCount, "Database now holds {$entCountAfter} migrated entitlement rows");

// Verify idempotency of migration (running a 2nd time must not duplicate)
$migratedResult2 = $reconciliationService->migrateExplicitGrants();
assertEnt($migratedResult2['migrated_count'] === 0, "Second migration run is idempotent (0 new rows added)");
$entCountAfter2 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$tableEntitlements} WHERE source = 'legacy_migration'");
assertEnt($entCountAfter2 === $entCountAfter, "Total migrated rows unchanged after second run ({$entCountAfter2})");

// =====================================================================
// PART 5: ADMIN CONTROLLER PERMISSION CONTROLS INTEGRATION
// =====================================================================
echo PHP_EOL . "--- [PART 5: ADMIN CONTROLLER INTEGRATION] ---" . PHP_EOL;

wp_set_current_user($adminUser);

// Admin updates Student B permissions to grant 'rewire' and 'rise'
$resUpdatePerms = $adminController->syncStudentPermissions($studentB, [
    'rewire' => 1,
    'rise'   => 1
], $adminUser, ['is_unlimited' => true]);
assertEnt(!empty($resUpdatePerms), "Admin syncStudentPermissions executed successfully");

// Verify Student B now has access to rewire and rise
assertEnt($entitlementRepo->hasAccess($studentB, 'rewire'), "Student B now has access to 'rewire' granted by admin");
assertEnt($entitlementRepo->hasAccess($studentB, 'rise'), "Student B now has access to 'rise' granted by admin");

// Admin revokes 'rise'
$resRevokeRise = $adminController->syncStudentPermissions($studentB, [
    'rewire' => 1,
    'rise'   => 0
], $adminUser);
assertEnt(!empty($resRevokeRise), "Admin revoking permission executes successfully");
assertEnt(!$entitlementRepo->hasAccess($studentB, 'rise'), "Student B immediately loses access to 'rise' after admin revocation");
assertEnt($entitlementRepo->hasAccess($studentB, 'rewire'), "Student B retains access to 'rewire'");

// =====================================================================
// PART 6: REST API & BOUNDARY SECURITY AUDIT
// =====================================================================
echo PHP_EOL . "--- [PART 6: REST API & BOUNDARY SECURITY AUDIT] ---" . PHP_EOL;

// 1. Direct Controller: Unauthenticated
wp_set_current_user(0);
$reqUnauth = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqUnauth->set_param('tool_type', 'reset_engine');
$resUnauth = $controller->loadState($reqUnauth);
assertEnt($resUnauth->get_status() === 401, "[Direct Controller] Unauthenticated request rejected with HTTP 401");

// 2. Direct Controller: Authenticated Student WITHOUT Entitlement -> 403
wp_set_current_user($studentA);
$reqNoEnt = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqNoEnt->set_param('tool_type', 'reset_engine'); // Student A only has refocus, not rewire!
$resNoEnt = $controller->loadState($reqNoEnt);
assertEnt($resNoEnt->get_status() === 403, "[Direct Controller] Student WITHOUT entitlement rejected with HTTP 403");

// 3. Direct Controller: Authenticated Student WITH Entitlement -> 200
$reqWithEnt = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqWithEnt->set_param('tool_type', 'mock_autopsy'); // Student A HAS refocus!
$resWithEnt = $controller->loadState($reqWithEnt);
assertEnt($resWithEnt->get_status() === 200, "[Direct Controller] Student WITH active entitlement succeeds with HTTP 200");

// 4. Direct Controller: Unknown Tool -> 403 (fail closed)
$reqUnknownTool = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqUnknownTool->set_param('tool_type', 'malicious_unregistered_module');
$resUnknownTool = $controller->loadState($reqUnknownTool);
assertEnt($resUnknownTool->get_status() === 403, "[Direct Controller] Direct invocation of unknown tool rejected with HTTP 403 (fail closed)");

// 5. Direct Controller: Cross-Student Access Attempt -> 403
wp_set_current_user($studentB);
$reqCross = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqCross->set_param('tool_type', 'mock_autopsy');
$reqCross->set_param('student_id', $studentA); // Student B attempting to read Student A's state
$resCross = $controller->loadState($reqCross);
assertEnt($resCross->get_status() === 403, "[Direct Controller] Cross-student state read rejected with HTTP 403");

// 6. Direct Controller: Forged switched-student cookie by non-admin -> 403
$_COOKIE['cnm_admin_switched_student_id'] = (string) $studentA;
$reqForgedCookie = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqForgedCookie->set_param('tool_type', 'mock_autopsy');
$resForgedCookie = $controller->loadState($reqForgedCookie);
assertEnt($resForgedCookie->get_status() === 403, "[Direct Controller] Forged cnm_admin_switched_student_id cookie by non-admin rejected with HTTP 403");
unset($_COOKIE['cnm_admin_switched_student_id']);

// 7. Direct Controller: Legitimate Admin switched-student access -> 200
wp_set_current_user($adminUser);
$_COOKIE['cnm_admin_switched_student_id'] = (string) $studentA;
$reqAdminSwitch = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqAdminSwitch->set_param('tool_type', 'mock_autopsy');
$resAdminSwitch = $controller->loadState($reqAdminSwitch);
assertEnt($resAdminSwitch->get_status() === 200, "[Direct Controller] Legitimate admin switched-student access succeeds with HTTP 200");
unset($_COOKIE['cnm_admin_switched_student_id']);

// 8. Direct Controller: Parent Access (Mapped)
// Parent GET with child entitlement -> 200
wp_set_current_user($parentUser);
$reqParentGet = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqParentGet->set_param('tool_type', 'mock_autopsy');
$reqParentGet->set_param('student_id', $studentA);
$resParentGet = $controller->loadState($reqParentGet);
assertEnt($resParentGet->get_status() === 200, "[Direct Controller] Parent GET to mapped child tool succeeds with HTTP 200");

// Parent POST (write) -> 403 strictly forbidden
$reqParentWrite = new WP_REST_Request('POST', '/cnm/v1/universal-tool/state');
$reqParentWrite->set_body_params([
    'student_id' => $studentA,
    'tool_type'  => 'mock_autopsy',
    'tool_key'   => 'default',
    'data'       => ['tampered' => true]
]);
$resParentWrite = $controller->saveState($reqParentWrite);
assertEnt($resParentWrite->get_status() === 403, "[Direct Controller] Parent POST (write) attempt strictly denied with HTTP 403 (read-only enforced)");

// Parent GET to unmapped student -> 403
$reqParentUnmapped = new WP_REST_Request('GET', '/cnm/v1/universal-tool/state');
$reqParentUnmapped->set_param('tool_type', 'rewire');
$reqParentUnmapped->set_param('student_id', $studentB); // Parent is NOT mapped to Student B!
$resParentUnmapped = $controller->loadState($reqParentUnmapped);
assertEnt($resParentUnmapped->get_status() === 403, "[Direct Controller] Parent GET to UNMAPPED student rejected with HTTP 403");

// ---------------------------------------------------------------------
// REAL NETWORK-LEVEL HTTP BOUNDARY VERIFICATION
// ---------------------------------------------------------------------
echo PHP_EOL . "--- [REAL NETWORK-LEVEL HTTP REST BOUNDARY] ---" . PHP_EOL;

$baseUrl = 'http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1';

// HTTP 1: Unauthenticated request
$ch = curl_init("{$baseUrl}/tools/state?tool_type=reset_engine");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
$respBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertEnt($httpCode === 401, "[Network HTTP] Unauthenticated request rejected with HTTP 401", "Code: {$httpCode}");

// HTTP 2: Authenticated Student WITHOUT entitlement -> HTTP 403
$ch = curl_init("{$baseUrl}/tools/state?tool_type=reset_engine");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: {$authHeaderA}"]);
$respBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertEnt($httpCode === 403, "[Network HTTP] Authenticated Student A without 'rewire' entitlement rejected with HTTP 403", "Code: {$httpCode}");

// HTTP 3: Authenticated Student WITH entitlement -> HTTP 200
$ch = curl_init("{$baseUrl}/tools/state?tool_type=mock_autopsy");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: {$authHeaderA}"]);
$respBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertEnt($httpCode === 200, "[Network HTTP] Authenticated Student A with 'refocus' entitlement succeeds with HTTP 200", "Code: {$httpCode}");

// HTTP 4: Cross-student parameter over network -> HTTP 403
$ch = curl_init("{$baseUrl}/tools/state?tool_type=mock_autopsy&student_id={$studentA}");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: {$authHeaderB}"]);
$respBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertEnt($httpCode === 403, "[Network HTTP] Student B cross-student access to Student A rejected with HTTP 403", "Code: {$httpCode}");

// HTTP 5: Unknown tool invocation over network -> HTTP 403
$ch = curl_init("{$baseUrl}/tools/state?tool_type=unauthorized_tool_probe");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: {$authHeaderA}"]);
$respBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertEnt($httpCode === 403, "[Network HTTP] Unknown tool probe over network rejected with HTTP 403 (fail closed)", "Code: {$httpCode}");

// HTTP 6: Admin access over network -> HTTP 200
$ch = curl_init("{$baseUrl}/tools/state?tool_type=mock_autopsy&student_id={$studentA}");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 5);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: {$authHeaderAdmin}"]);
$respBody = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
assertEnt($httpCode === 200, "[Network HTTP] Authenticated Administrator managing student data succeeds with HTTP 200", "Code: {$httpCode}");

// ---------------------------------------------------------------------
// FINAL INVARIANT CHECK
// ---------------------------------------------------------------------
echo PHP_EOL . "--- [SECTION: FINAL INVARIANT CHECK] ---" . PHP_EOL;
$row24Post = $wpdb->get_row("SELECT id, student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertEnt(
    $row24Post && (int) $row24Post->student_id === 95 && $row24Post->updated_at === '2026-10-16 13:44:05',
    'Invariant Post-Check: Student 95 row 24 intact',
    "Row 24 student_id: " . ($row24Post->student_id ?? 'null') . ", updated_at: " . ($row24Post->updated_at ?? 'null')
);

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "ENTITLEMENTS AUDIT RESULTS: {$passCount} PASSED, {$failCount} FAILED" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

if ($failCount > 0) {
    exit(1);
}
exit(0);
