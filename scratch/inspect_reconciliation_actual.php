<?php
require_once __DIR__ . '/../app/public/wp-load.php';

global $wpdb;

$tableEntitlements = $wpdb->prefix . 'cnm_entitlements';
$tableUsers = $wpdb->prefix . 'users';
$tableUsermeta = $wpdb->prefix . 'usermeta';

$reconciler = cnm_app(\CNM\Dashboard\Services\Auth\EntitlementReconciliationService::class);
$dryRun = $reconciler->generateDryRunReport();

echo "========================================================" . PHP_EOL;
echo "ACTUAL LOCAL DATABASE RECONCILIATION DRY-RUN AUDIT" . PHP_EOL;
echo "========================================================" . PHP_EOL;

echo "Total Students Inspected: " . $dryRun['total_students_inspected'] . PHP_EOL . PHP_EOL;

echo "Explicit Grants by Program:" . PHP_EOL;
foreach ($dryRun['explicit_grants'] as $prod => $cnt) {
    echo "  - {$prod}: {$cnt}" . PHP_EOL;
}
echo "  Total Explicit Grants: " . $dryRun['totals']['explicit_grants_count'] . PHP_EOL . PHP_EOL;

echo "Explicit Denials by Program:" . PHP_EOL;
foreach ($dryRun['explicit_denials'] as $prod => $cnt) {
    echo "  - {$prod}: {$cnt}" . PHP_EOL;
}
echo "  Total Explicit Denials: " . $dryRun['totals']['explicit_denials_count'] . PHP_EOL . PHP_EOL;

echo "Ambiguous or Missing Records by Program:" . PHP_EOL;
foreach ($dryRun['ambiguous_or_missing'] as $prod => $cnt) {
    echo "  - {$prod}: {$cnt}" . PHP_EOL;
}
echo "  Total Ambiguous/Missing: " . $dryRun['totals']['ambiguous_missing_count'] . PHP_EOL . PHP_EOL;

$existingEnts = $wpdb->get_results("SELECT id, student_id, product_code, status, is_unlimited, expires_at, source, reference_id FROM {$tableEntitlements}");
echo "Existing Entitlements in wp_cnm_entitlements: " . count($existingEnts) . PHP_EOL;
foreach ($existingEnts as $e) {
    echo "  - ID {$e->id}: Student {$e->student_id} | Product: {$e->product_code} | Status: {$e->status} | Source: {$e->source} | Unlimited: {$e->is_unlimited}" . PHP_EOL;
}
echo PHP_EOL;

echo "Proposed Imports in Dry Run: " . $dryRun['totals']['proposed_migrations_count'] . PHP_EOL;
foreach ($dryRun['proposed_migrations'] as $p) {
    echo "  - Student {$p['student_id']}: {$p['product_code']} (Starts: {$p['starts_at']}, Source: {$p['source']})" . PHP_EOL;
}
echo PHP_EOL;

echo "Already Migrated in Dry Run: " . $dryRun['totals']['already_migrated_count'] . PHP_EOL;
foreach ($dryRun['already_migrated'] as $a) {
    echo "  - Student {$a['student_id']}: {$a['product_code']} ({$a['status']})" . PHP_EOL;
}
echo PHP_EOL;

// Accounts whose access would change:
// In the legacy permissive system, ANY student with empty/missing meta got full access.
// In the authoritative system, ONLY accounts with explicit active entitlements get access.
// Therefore, students with NO explicit grant (or explicit denial) who previously had unrestricted access will now be denied!
$allStudents = $wpdb->get_results("
    SELECT DISTINCT u.ID, u.user_login
    FROM {$tableUsers} u
    INNER JOIN {$tableUsermeta} um ON u.ID = um.user_id AND um.meta_key = '{$wpdb->prefix}capabilities'
    WHERE um.meta_value LIKE '%student%'
    ORDER BY u.ID ASC
");

$changingAccounts = [];
$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);

foreach ($allStudents as $st) {
    $sId = (int)$st->ID;
    $hasAnyEntitlement = false;
    foreach (['rewire', 'refocus', 'rise', 'full_cnm'] as $prod) {
        if ($entRepo->hasAccess($sId, $prod)) {
            $hasAnyEntitlement = true;
            break;
        }
    }
    // Check legacy usermeta
    $hasLegacyGrant = false;
    foreach (['cnm_access_rewire', 'cnm_access_refocus', 'cnm_access_rise', 'cnm_access_full_cnm'] as $metaKey) {
        $val = get_user_meta($sId, $metaKey, true);
        if ($val === '1' || $val === 1) {
            $hasLegacyGrant = true;
            break;
        }
    }
    if (!$hasLegacyGrant && !$hasAnyEntitlement) {
        $changingAccounts[] = [
            'id'    => $sId,
            'login' => $st->user_login,
            'reason' => 'Previously defaulted to full access via permissive fallback; now strictly denied until purchased/granted.'
        ];
    }
}

echo "Accounts Whose Access Would Change (Permissive Fallback Eliminated): " . count($changingAccounts) . PHP_EOL;
foreach ($changingAccounts as $chg) {
    echo "  - Student ID {$chg['id']} ({$chg['login']}): {$chg['reason']}" . PHP_EOL;
}
