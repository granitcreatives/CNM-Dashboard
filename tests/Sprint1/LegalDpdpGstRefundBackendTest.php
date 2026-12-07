<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1 — Track (a): Legal, India DPDP Act 2023, AES-256-GCM Encryption,
 * Indian GST Tax Invoice Engine, Razorpay Refunds/Disputes & Parent-Pays Checkout Backend Suite.
 *
 * Strictly preserves all 4 protected academic database invariants and cleans up all
 * disposable users, orders, invoices, and compliance records on exit.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\App\Controllers\LegalPrivacyController;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Commerce\Exceptions\CommerceConfigurationException;
use CNM\Dashboard\Commerce\Gateway\RazorpayGateway;
use CNM\Dashboard\Commerce\GstInvoiceService;
use CNM\Dashboard\Commerce\OfferCatalog;
use CNM\Dashboard\Commerce\PaymentVerificationService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\Encryption;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Migrations\AddLegalDpdpAndGstInvoiceTablesMigration;
use CNM\Dashboard\Services\Privacy\DpdpComplianceService;

global $wpdb;

$passed = 0;
$failed = 0;

function assertTrackA(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function auditProtectedInvariants(string $phase): void
{
    global $wpdb;
    $score167 = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertTrackA(!empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001, "{$phase}: Student 96 score row 167 = 175.00");

    $uts96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    assertTrackA($uts96 === 17, "{$phase}: Student 96 universal tool states count = 17 (got {$uts96})");

    $row24 = $wpdb->get_row("SELECT student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertTrackA(!empty($row24) && (int) $row24['student_id'] === 95 && $row24['tool_type'] === 'power_planner', "{$phase}: Student 95 row 24 power_planner untouched");

    $founderReviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
    assertTrackA($founderReviews === 2, "{$phase}: Founder review_history rows 336 & 337 intact");
}

$createdUserIds = [];
$createdOrderIds = [];
$createdInvoiceIds = [];
$createdOrderNumbers = [];

$prevSuppress = get_option('cnm_test_suppress_notifications', false);
update_option('cnm_test_suppress_notifications', true);

echo "\n======================================================================\n";
echo "  CNM TRACK (A): LEGAL, DPDP, AES-256-GCM, GST & REFUNDS TEST SUITE\n";
echo "======================================================================\n\n";

try {
    // ------------------------------------------------------------------
    // SECTION 1: Pre-Test Academic Invariants
    // ------------------------------------------------------------------
    echo "--- Section 1: Pre-Test Academic Invariants ---\n";
    auditProtectedInvariants('Pre-test');

    // ------------------------------------------------------------------
    // SECTION 2: Migration 8.28.0 Execution & Schema Verification
    // ------------------------------------------------------------------
    echo "\n--- Section 2: Migration 8.28.0 Verification ---\n";
    $migration = new AddLegalDpdpAndGstInvoiceTablesMigration();
    assertTrackA($migration->getVersion() === '8.28.0', 'Migration version is 8.28.0');
    $migration->up();
    $migration->assertPostconditions();
    assertTrackA($migration->isInstalled(), 'Migration 8.28.0 isInstalled() returns true');

    foreach (['cnm_consent_ledger', 'cnm_parental_consents', 'cnm_gst_invoices', 'cnm_privacy_requests'] as $tbl) {
        $full = $wpdb->prefix . $tbl;
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) === $full;
        assertTrackA($exists, "Table {$full} exists in MySQL");
    }

    // ------------------------------------------------------------------
    // SECTION 3: Authenticated Encryption (AES-256-GCM + Legacy CBC + Tamper Rejection)
    // ------------------------------------------------------------------
    echo "\n--- Section 3: AES-256-GCM Encryption & Legacy CBC Compatibility ---\n";
    $encSource = file_get_contents(CNM_DASHBOARD_DIR . 'app/Database/Encryption.php') ?: '';
    assertTrackA(!str_contains($encSource, 'cnm-fallback-default-salt-key-9812'), 'Hardcoded fallback key completely removed from Encryption.php');

    $secretText = 'Confidential REWIRE mindset reflection: overcoming JEE mock exam anxiety — 2026.';
    $ct1 = Encryption::encrypt($secretText);
    $ct2 = Encryption::encrypt($secretText);
    assertTrackA(str_starts_with($ct1, 'gcm1:'), 'Encrypted payload uses versioned gcm1: prefix');
    assertTrackA($ct1 !== $ct2, 'Random 12-byte IV produces distinct ciphertexts for identical plaintexts');
    assertTrackA(Encryption::isEncrypted($ct1), 'isEncrypted() recognizes gcm1: payload');
    assertTrackA(Encryption::decrypt($ct1) === $secretText, 'AES-256-GCM round-trip decryption succeeds');

    // Tamper rejection: flip a byte inside ciphertext/tag
    $rawGcm = base64_decode(substr($ct1, 5), true);
    $tamperedRaw = $rawGcm;
    $tamperedRaw[strlen($tamperedRaw) - 1] = chr(ord($tamperedRaw[strlen($tamperedRaw) - 1]) ^ 0xFF);
    $tamperedCt = 'gcm1:' . base64_encode($tamperedRaw);
    $tamperCaught = false;
    try {
        Encryption::decrypt($tamperedCt);
    } catch (RuntimeException $e) {
        $tamperCaught = true;
    }
    assertTrackA($tamperCaught, 'Tampered AES-256-GCM ciphertext rejected with RuntimeException');

    // Tamper rejection on GCM authentication tag byte
    $tamperedTagRaw = $rawGcm;
    $tamperedTagRaw[15] = chr(ord($tamperedTagRaw[15]) ^ 0x55);
    $tamperedTagCt = 'gcm1:' . base64_encode($tamperedTagRaw);
    $tagTamperCaught = false;
    try {
        Encryption::decrypt($tamperedTagCt);
    } catch (RuntimeException $e) {
        $tagTamperCaught = true;
    }
    assertTrackA($tagTamperCaught, 'Tampered AES-256-GCM authentication tag rejected with RuntimeException');

    // Legacy AES-256-CBC backward compatibility
    $legacyKey = hash('sha256', SECURE_AUTH_KEY);
    $legacyIv = random_bytes(16);
    $legacyPlain = 'Historical CBC row from 2025 student log';
    $legacyCipher = base64_encode($legacyIv . openssl_encrypt($legacyPlain, 'AES-256-CBC', $legacyKey, OPENSSL_RAW_DATA, $legacyIv));
    assertTrackA(!str_starts_with($legacyCipher, 'gcm1:'), 'Legacy CBC fixture does not have gcm1: prefix');
    assertTrackA(Encryption::decrypt($legacyCipher) === $legacyPlain, 'Legacy AES-256-CBC ciphertext decrypts seamlessly');

    // Fail-closed key derivation when no keys are configured
    $missingKeyCaught = false;
    try {
        Encryption::deriveKey('', '', '');
    } catch (RuntimeException $e) {
        $missingKeyCaught = true;
    }
    assertTrackA($missingKeyCaught, 'Encryption::deriveKey() fails closed with RuntimeException when keys are absent');
    assertTrackA(strlen(Encryption::deriveKey('custom-prod-secret', '', '')) === 32, 'Derived key is raw 32-byte binary key');

    // ------------------------------------------------------------------
    // SECTION 4: Create Disposable Test Accounts (Adult Student, Minor Student, Linked Parent, Unlinked Parent, Admin)
    // ------------------------------------------------------------------
    echo "\n--- Section 4: Disposable Test Actors & India DPDP Compliance ---\n";
    $suffix = substr(md5((string) microtime(true) . random_bytes(4)), 0, 8);

    $makeUser = static function (string $prefix, string $role) use ($suffix, &$createdUserIds): int {
        $login = "trka_{$prefix}_{$suffix}";
        $email = "{$login}@cnm-local-test.internal";
        $uid = wp_insert_user([
            'user_login'   => $login,
            'user_email'   => $email,
            'display_name' => 'Test ' . ucfirst($prefix),
            'user_pass'    => 'StrongPass!2026',
            'role'         => $role,
        ]);
        if (is_wp_error($uid)) {
            throw new RuntimeException('Failed creating test user: ' . $uid->get_error_message());
        }
        $createdUserIds[] = (int) $uid;
        return (int) $uid;
    };

    $minorStudentId   = $makeUser('minor', 'student');
    $adultStudentId   = $makeUser('adult', 'student');
    $linkedParentId   = $makeUser('lparent', 'parent');
    $unlinkedParentId = $makeUser('uparent', 'parent');
    $adminUserId      = $makeUser('admin', 'administrator');

    // Link $linkedParentId -> $adultStudentId
    $wpdb->insert("{$wpdb->prefix}cnm_parent_student_mappings", [
        'parent_id'         => $linkedParentId,
        'student_id'        => $adultStudentId,
        'relationship_type' => 'guardian',
        'created_at'        => current_time('mysql'),
    ]);

    $dpdp = new DpdpComplianceService();
    $minorDob = gmdate('Y-m-d', strtotime('-16 years'));
    $adultDob = gmdate('Y-m-d', strtotime('-20 years'));

    assertTrackA(DpdpComplianceService::isMinor($minorDob) === true, "DOB {$minorDob} correctly flagged as minor (<18)");
    assertTrackA(DpdpComplianceService::isMinor($adultDob) === false, "DOB {$adultDob} correctly flagged as adult (>=18)");
    assertTrackA(DpdpComplianceService::isMinor(null) === false, 'Null DOB safely returns false');
    assertTrackA(DpdpComplianceService::normalizeDob('2099-01-01') === null, 'Future DOB rejected by normalizeDob()');

    // Consent Ledger
    $consentId = $dpdp->recordConsent($minorStudentId, 'terms_and_privacy', DpdpComplianceService::POLICY_VERSION_PRIVACY, true, ['source' => 'unit_test']);
    assertTrackA($consentId > 0, 'Consent ledger record inserted');
    $consents = $dpdp->getUserConsents($minorStudentId);
    assertTrackA(count($consents) >= 1 && $consents[0]['consent_type'] === 'terms_and_privacy', 'getUserConsents() retrieves recorded consent');

    // Verifiable Parental Consent
    $pcReq = $dpdp->createParentalConsentRequest(
        $minorStudentId,
        $minorDob,
        'Suresh Sharma',
        'guardian_' . $suffix . '@cnm-local-test.internal',
        '9820198201',
        true
    );
    assertTrackA(!empty($pcReq['token']) && strlen($pcReq['token']) === 64, 'Parental consent generates 64-hex cryptographic token');
    $pcDbRow = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_parental_consents WHERE id = %d",
        (int) $pcReq['id']
    ), ARRAY_A);
    assertTrackA($pcDbRow['token_hash'] === hash('sha256', $pcReq['token']) && $pcDbRow['token_hash'] !== $pcReq['token'], 'Parental consent DB row stores SHA-256 hash only (never plaintext token)');
    assertTrackA($pcDbRow['status'] === 'pending', 'New parental consent starts in pending state');

    // Invalid token rejected
    $badVerify = $dpdp->verifyParentalConsent('nonexistent_token_0000000000000000');
    assertTrackA($badVerify['success'] === false && $badVerify['status'] === 'invalid', 'Invalid parental consent token rejected');

    // Valid token verified
    $goodVerify = $dpdp->verifyParentalConsent($pcReq['token'], 'verify');
    assertTrackA($goodVerify['success'] === true && $goodVerify['status'] === 'verified', 'Valid parental consent token verified successfully');
    assertTrackA(get_user_meta($minorStudentId, 'cnm_parental_consent_status', true) === 'verified', 'Student usermeta updated to verified');

    // Seed an encrypted REWIRE log to verify DPDP export decrypts it safely
    $wpdb->insert("{$wpdb->prefix}cnm_rewire_logs", [
        'student_id'               => $minorStudentId,
        'challenge_category'       => 'focus',
        'challenge_text_encrypted' => Encryption::encrypt('Test encrypted challenge text'),
        'fixed_thought_encrypted'  => Encryption::encrypt('Old thought'),
        'growth_reframe_encrypted' => Encryption::encrypt('Growth reframe'),
        'action_plan_encrypted'    => Encryption::encrypt('25m focus sprint'),
        'mood_before'              => 3,
    ]);

    // Self-service DPDP JSON Export & Erasure Request via LegalPrivacyController
    wp_set_current_user($minorStudentId);
    $privacyCtl = new LegalPrivacyController($dpdp);
    $exportResp = $privacyCtl->exportMyDataRest(new WP_REST_Request('GET', '/cnm-dashboard/v1/privacy/export'));
    assertTrackA($exportResp->get_status() === 200, 'GET /privacy/export returns 200 OK');
    $exportData = $exportResp->get_data()['export'] ?? [];
    assertTrackA((int) ($exportData['account']['user_id'] ?? 0) === $minorStudentId, 'Export bundle belongs to authenticated user');
    assertTrackA(!isset($exportData['account']['user_pass']), 'Export bundle never exposes password hash');
    assertTrackA(($exportData['learning_records']['rewire_logs'][0]['challenge_text_encrypted'] ?? '') === 'Test encrypted challenge text', 'Export bundle decrypts user AES-256-GCM REWIRE log');
    assertTrackA(!isset($exportData['parental_consents'][0]['token_hash']), 'Export bundle omits parental consent token_hash');

    $erasureReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/privacy/erasure-request');
    $erasureReq->set_param('request_type', 'erasure');
    $erasureReq->set_param('notes', 'Testing DPDP Section 12 erasure workflow');
    $erasureResp = $privacyCtl->requestErasureRest($erasureReq);
    assertTrackA($erasureResp->get_status() === 201 && !empty($erasureResp->get_data()['request']['id']), 'POST /privacy/erasure-request logs pending erasure request (201)');

    // WordPress native Privacy Exporter & Eraser registration check
    $wpExporters = apply_filters('wp_privacy_personal_data_exporters', []);
    $wpErasers = apply_filters('wp_privacy_personal_data_erasers', []);
    assertTrackA(isset($wpExporters['cnm-student-dashboard']), 'WP Privacy Exporter registered for cnm-student-dashboard');
    assertTrackA(isset($wpErasers['cnm-student-dashboard']), 'WP Privacy Eraser registered for cnm-student-dashboard');

    // ------------------------------------------------------------------
    // SECTION 5: Indian GST Math, GSTIN Validation & Sequential Numbering
    // ------------------------------------------------------------------
    echo "\n--- Section 5: Indian GST Engine (SAC 999293, CGST/SGST vs IGST) ---\n";
    $intra = GstInvoiceService::calculateGstBreakdown(499900, 'Maharashtra', true, 1800, 'Maharashtra');
    assertTrackA($intra['is_intra_state'] === true, 'Maharashtra -> Maharashtra classified as intra-state');
    assertTrackA($intra['cgst_paise'] > 0 && $intra['sgst_paise'] > 0 && $intra['igst_paise'] === 0, 'Intra-state splits 18% GST into CGST 9% + SGST 9% (IGST = 0)');
    assertTrackA(($intra['taxable_paise'] + $intra['cgst_paise'] + $intra['sgst_paise']) === 499900, 'Intra-state taxable + CGST + SGST === 499900 paise (0 rounding drift)');

    $inter = GstInvoiceService::calculateGstBreakdown(1499900, 'Karnataka', true, 1800, 'Maharashtra');
    assertTrackA($inter['is_intra_state'] === false, 'Maharashtra -> Karnataka classified as inter-state');
    assertTrackA($inter['cgst_paise'] === 0 && $inter['sgst_paise'] === 0 && $inter['igst_paise'] > 0, 'Inter-state charges 18% IGST (CGST = 0, SGST = 0)');
    assertTrackA(($inter['taxable_paise'] + $inter['igst_paise']) === 1499900, 'Inter-state taxable + IGST === 1499900 paise (0 rounding drift)');

    $excl = GstInvoiceService::calculateGstBreakdown(100000, 'Delhi', false, 1800, 'Maharashtra');
    assertTrackA($excl['taxable_paise'] === 100000 && $excl['igst_paise'] === 18000 && $excl['total_paise'] === 118000, 'Exclusive 18% GST math exact (100000 + 18000 = 118000)');

    assertTrackA(GstInvoiceService::isValidGstin('27AABCU9603R1ZM') === true, 'Valid 15-char Indian GSTIN accepted');
    assertTrackA(GstInvoiceService::isValidGstin('INVALID123') === false, 'Malformed GSTIN rejected');
    assertTrackA((OfferCatalog::getOffer('full_cnm_pro')['sac_code'] ?? '') === '999293', 'OfferCatalog includes SAC 999293');

    // ------------------------------------------------------------------
    // SECTION 6: Razorpay Refund Fail-Closed & Pagination Fix (skip > 20)
    // ------------------------------------------------------------------
    echo "\n--- Section 6: RazorpayGateway Refunds & Pagination Fix ---\n";
    $unconfiguredGw = new RazorpayGateway('', '', '', false);
    $refundFailClosed = false;
    try {
        $unconfiguredGw->createRefund('pay_live_123', 499900);
    } catch (CommerceConfigurationException $e) {
        $refundFailClosed = true;
    }
    assertTrackA($refundFailClosed, 'RazorpayGateway::createRefund() fails closed when unconfigured');

    // Simulate paginated /orders API response where target receipt sits on page 2 (beyond count=20)
    $pagesRequested = [];
    $mockPaginationFilter = static function ($preempt, $args, $url) use (&$pagesRequested) {
        if (!str_contains((string) $url, 'api.razorpay.com/v1/orders')) {
            return $preempt;
        }
        $query = [];
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);
        $skip = (int) ($query['skip'] ?? 0);
        $count = (int) ($query['count'] ?? 50);
        $pagesRequested[] = ['skip' => $skip, 'count' => $count];

        if ($skip === 0) {
            $items = [];
            for ($i = 1; $i <= $count; $i++) {
                $items[] = ['id' => 'order_p1_' . $i, 'amount' => 499900, 'currency' => 'INR', 'receipt' => 'CNM-OTHER-' . $i, 'status' => 'created'];
            }
        } else {
            $items = [
                ['id' => 'order_page2_target', 'amount' => 499900, 'currency' => 'INR', 'receipt' => 'CNM-TARGET-PAGE2', 'status' => 'created'],
            ];
        }

        return [
            'response' => ['code' => 200, 'message' => 'OK'],
            'body'     => wp_json_encode(['items' => $items]),
        ];
    };
    add_filter('pre_http_request', $mockPaginationFilter, 10, 3);
    $liveMockGw = new RazorpayGateway('rzp_test_key', 'rzp_test_secret', 'rzp_test_wh', false);
    $foundPage2 = $liveMockGw->findOrderByReceipt('CNM-TARGET-PAGE2', 5, 25);
    remove_filter('pre_http_request', $mockPaginationFilter, 10);

    assertTrackA(count($pagesRequested) === 2 && $pagesRequested[1]['skip'] === 25, 'findOrderByReceipt() paginates with skip offset past page 1');
    assertTrackA(($foundPage2['gateway_order_id'] ?? '') === 'order_page2_target', 'findOrderByReceipt() locates order on page 2');

    // ------------------------------------------------------------------
    // SECTION 7: Parent-Pays-for-Student Checkout (Linked 201 vs Unlinked 403)
    // ------------------------------------------------------------------
    echo "\n--- Section 7: Parent-Pays Checkout & Beneficiary Authorization ---\n";
    $orderRepo = new CommerceOrderRepository();
    $entRepo = new EntitlementRepository();
    $admissionService = new AdmissionService($orderRepo, $entRepo);
    $testKeySecret = 'trka_secret_' . $suffix;
    $testWebhookSecret = 'trka_wh_' . $suffix;
    $simGw = new RazorpayGateway('rzp_test_trka', $testKeySecret, $testWebhookSecret, true);
    $commerceCtl = new CommerceController($orderRepo, $admissionService, $simGw);

    // 7a. Unlinked parent MUST get 403 Forbidden
    wp_set_current_user($unlinkedParentId);
    $unlinkedReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
    $unlinkedReq->set_param('offer_code', OfferCatalog::OFFER_RECONNECT_FULL);
    $unlinkedReq->set_param('beneficiary_student_id', $adultStudentId);
    $unlinkedResp = $commerceCtl->createOrder($unlinkedReq);
    assertTrackA($unlinkedResp->get_status() === 403, 'Unlinked parent attempting checkout for student rejected with 403 Forbidden');

    // 7b. Linked parent succeeds (201), pays for student, entitlement goes to student (NOT parent), GST invoice records both
    wp_set_current_user($linkedParentId);
    $parentOrderReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
    $parentOrderReq->set_param('offer_code', OfferCatalog::OFFER_RECONNECT_FULL);
    $parentOrderReq->set_param('beneficiary_student_id', $adultStudentId);
    $parentOrderReq->set_param('buyer_state', 'Karnataka');
    $parentOrderReq->set_param('buyer_gstin', '29AABCU9603R1ZM');
    $parentOrderResp = $commerceCtl->createOrder($parentOrderReq);
    assertTrackA($parentOrderResp->get_status() === 201, 'Linked parent creates Parent-Pays order (201 Created)');
    $pOrdData = $parentOrderResp->get_data();
    $parentOrderId = (int) $pOrdData['order_id'];
    $parentOrderNumber = (string) $pOrdData['order_number'];
    $parentGwOrderId = (string) $pOrdData['gateway_order_id'];
    $createdOrderIds[] = $parentOrderId;
    $createdOrderNumbers[] = $parentOrderNumber;

    assertTrackA((int) $pOrdData['payer_user_id'] === $linkedParentId, 'Order records payer_user_id = parent');
    assertTrackA((int) $pOrdData['beneficiary_student_id'] === $adultStudentId && (int) $pOrdData['student_id'] === $adultStudentId, 'Order targets beneficiary student');
    assertTrackA(($pOrdData['gst_breakdown']['igst_paise'] ?? 0) > 0 && ($pOrdData['gst_breakdown']['cgst_paise'] ?? -1) === 0, 'Inter-state Karnataka parent checkout computes IGST 18%');

    // Parent completes verified callback
    $parentPayId = 'pay_parent_' . $suffix;
    $simGw->registerSimulatedPayment($parentPayId, [
        'id'       => $parentPayId,
        'order_id' => $parentGwOrderId,
        'amount'   => 499900,
        'currency' => 'INR',
        'status'   => 'captured',
        'captured' => true,
    ]);
    $parentSig = hash_hmac('sha256', $parentGwOrderId . '|' . $parentPayId, $testKeySecret);
    $verifyParentReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/orders/{$parentOrderId}/verify-browser-callback");
    $verifyParentReq->set_param('id', $parentOrderId);
    $verifyParentReq->set_param('gateway_order_id', $parentGwOrderId);
    $verifyParentReq->set_param('gateway_payment_id', $parentPayId);
    $verifyParentReq->set_param('gateway_signature', $parentSig);
    $verifyParentResp = $commerceCtl->verifyBrowserCallback($verifyParentReq);
    assertTrackA($verifyParentResp->get_status() === 200, 'Payer parent authorized to complete browser payment verification (200 OK)');
    assertTrackA($entRepo->hasAccess($adultStudentId, 'reconnect') === true, 'Beneficiary student receives RECONNECT entitlement');
    assertTrackA($entRepo->hasAccess($linkedParentId, 'reconnect') === false, 'Payer parent does NOT receive student entitlement');

    // Verify GST Tax Invoice auto-issued and idempotent
    $gstService = new GstInvoiceService($orderRepo);
    $inv1 = $gstService->issueInvoiceForOrder($parentOrderId);
    $inv2 = $gstService->issueInvoiceForOrder($parentOrderId);
    assertTrackA(!empty($inv1['invoice_number']) && preg_match('#^CNM/FY\d{2}-\d{2}/\d{5}$#', (string) $inv1['invoice_number']) === 1, "Sequential GST Tax Invoice issued ({$inv1['invoice_number']})");
    assertTrackA($inv1['invoice_number'] === $inv2['invoice_number'], 'issueInvoiceForOrder() is strictly idempotent');
    assertTrackA((int) $inv1['payer_user_id'] === $linkedParentId && (int) $inv1['beneficiary_student_id'] === $adultStudentId, 'GST invoice records both payer_user_id and beneficiary_student_id');
    assertTrackA((int) $inv1['igst_paise'] > 0 && (int) $inv1['cgst_paise'] === 0 && (int) $inv1['total_paise'] === 499900, 'GST invoice persisted exact Karnataka IGST breakdown');
    $createdInvoiceIds[] = (int) $inv1['id'];

    // ------------------------------------------------------------------
    // SECTION 8: Razorpay Refund & Dispute Webhooks + GST Credit Note + Entitlement Revocation
    // ------------------------------------------------------------------
    echo "\n--- Section 8: Refund/Dispute Webhooks, Entitlement Revocation & Credit Notes ---\n";
    foreach (['payment.captured', 'order.paid', 'refund.processed', 'payment.failed', 'payment.dispute.created'] as $evName) {
        assertTrackA(PaymentVerificationService::isSupportedWebhookEvent($evName), "SUPPORTED_WEBHOOK_EVENTS contains '{$evName}'");
    }

    // Fire signed refund.processed webhook for parentOrderId
    $refundWhPayload = [
        'event'   => 'refund.processed',
        'payload' => [
            'refund' => [
                'entity' => [
                    'id'         => 'rfnd_wh_' . $suffix,
                    'payment_id' => $parentPayId,
                    'amount'     => 499900,
                    'notes'      => ['reason' => 'Within 7-day refund policy'],
                ],
            ],
        ],
    ];
    $refundRawJson = wp_json_encode($refundWhPayload);
    $refundWhSig = hash_hmac('sha256', $refundRawJson, $testWebhookSecret);
    $refundWhReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/webhook');
    $refundWhReq->set_body($refundRawJson);
    $refundWhReq->set_header('x-razorpay-signature', $refundWhSig);
    $refundWhResp = $commerceCtl->handleWebhook($refundWhReq);
    assertTrackA($refundWhResp->get_status() === 200, 'Signed refund.processed webhook returns 200 OK');
    $refWhData = $refundWhResp->get_data();
    assertTrackA(!empty($refWhData['revoked']) && $refWhData['payment_status'] === 'refunded' && $refWhData['admission_status'] === 'revoked', 'Order transitioned to refunded + revoked');
    assertTrackA($entRepo->hasAccess($adultStudentId, 'reconnect') === false, 'Student RECONNECT entitlement atomically revoked upon refund.processed webhook');
    assertTrackA(!empty($refWhData['credit_note_number']) && preg_match('#^CNM-CN/FY\d{2}-\d{2}/\d{5}$#', (string) $refWhData['credit_note_number']) === 1, "GST Credit Note issued ({$refWhData['credit_note_number']})");

    $auditRevokeCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id = %d AND action = 'revoke'",
        $adultStudentId
    ));
    assertTrackA($auditRevokeCount >= 1, 'Entitlement revocation recorded in wp_cnm_entitlement_audit_log');

    // Test payment.dispute.created webhook + Admin Offline Admission + Admin Refund endpoint
    // 8b. Admin Offline Admission (non-admin rejected 403, admin succeeds 201)
    wp_set_current_user($adultStudentId);
    $nonAdminOffReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/admin/orders/offline-admit');
    $nonAdminOffReq->set_param('student_id', $adultStudentId);
    $nonAdminOffReq->set_param('offer_code', OfferCatalog::OFFER_REWIRE_FULL);
    $nonAdminOffReq->set_param('payment_mode', 'upi');
    $nonAdminOffReq->set_param('payment_reference', 'UTR' . $suffix);
    assertTrackA($commerceCtl->adminRecordOfflineAdmission($nonAdminOffReq)->get_status() === 403, 'Non-admin rejected from offline-admit endpoint (403)');

    wp_set_current_user($adminUserId);
    $adminOffReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/admin/orders/offline-admit');
    $adminOffReq->set_param('student_id', $adultStudentId);
    $adminOffReq->set_param('offer_code', OfferCatalog::OFFER_REWIRE_FULL);
    $adminOffReq->set_param('payment_mode', 'upi');
    $adminOffReq->set_param('payment_reference', 'UTR' . $suffix);
    $adminOffReq->set_param('buyer_state', 'Maharashtra');
    $adminOffResp = $commerceCtl->adminRecordOfflineAdmission($adminOffReq);
    assertTrackA($adminOffResp->get_status() === 201, 'Admin records verified offline UPI admission (201 Created)');
    $offData = $adminOffResp->get_data();
    $offlineOrderId = (int) $offData['order_id'];
    $createdOrderIds[] = $offlineOrderId;
    $createdOrderNumbers[] = (string) $offData['order_number'];
    assertTrackA($entRepo->hasAccess($adultStudentId, 'rewire') === true, 'Offline UPI admission grants REWIRE entitlement');
    assertTrackA(!empty($offData['invoice_number']) && (int) ($offData['gst_invoice']['cgst_paise'] ?? 0) > 0, 'Offline UPI Maharashtra admission generates intra-state CGST+SGST invoice');

    // 8c. Admin Refund & Revoke endpoint
    $adminRefundReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/commerce/admin/orders/{$offlineOrderId}/refund");
    $adminRefundReq->set_param('id', $offlineOrderId);
    $adminRefundReq->set_param('reason', 'Admin verified NEFT refund');
    $adminRefundResp = $commerceCtl->adminRefundOrder($adminRefundReq);
    assertTrackA($adminRefundResp->get_status() === 200, 'Admin refund endpoint returns 200 OK');
    assertTrackA($entRepo->hasAccess($adultStudentId, 'rewire') === false, 'Admin refund revokes REWIRE entitlement');
    assertTrackA(!empty($adminRefundResp->get_data()['credit_note_number']), 'Admin refund generates GST Credit Note');

    // 8d. Dispute webhook on a fresh captured order
    wp_set_current_user($adultStudentId);
    $dispOrdReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/orders');
    $dispOrdReq->set_param('offer_code', OfferCatalog::OFFER_RISE_FULL);
    $dispOrdData = $commerceCtl->createOrder($dispOrdReq)->get_data();
    $dispOrderId = (int) $dispOrdData['order_id'];
    $createdOrderIds[] = $dispOrderId;
    $createdOrderNumbers[] = (string) $dispOrdData['order_number'];
    $dispPayId = 'pay_disp_' . $suffix;
    $admissionService->processVerifiedAdmission($dispOrderId, $dispPayId, 'sig_disp_' . $suffix);
    assertTrackA($entRepo->hasAccess($adultStudentId, 'rise') === true, 'RISE entitlement active prior to dispute webhook');

    $dispWhPayload = [
        'event'   => 'payment.dispute.created',
        'payload' => [
            'dispute' => [
                'entity' => [
                    'id'          => 'disp_wh_' . $suffix,
                    'payment_id'  => $dispPayId,
                    'amount'      => 499900,
                    'reason_code' => 'chargeback_fraud',
                ],
            ],
        ],
    ];
    $dispRawJson = wp_json_encode($dispWhPayload);
    $dispSig = hash_hmac('sha256', $dispRawJson, $testWebhookSecret);
    $dispWhReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/commerce/webhook');
    $dispWhReq->set_body($dispRawJson);
    $dispWhReq->set_header('x-razorpay-signature', $dispSig);
    $dispWhResp = $commerceCtl->handleWebhook($dispWhReq);
    assertTrackA($dispWhResp->get_status() === 200 && ($dispWhResp->get_data()['payment_status'] ?? '') === 'disputed', 'payment.dispute.created webhook transitions order to disputed + revoked');
    assertTrackA($entRepo->hasAccess($adultStudentId, 'rise') === false, 'RISE entitlement atomically revoked upon payment.dispute.created webhook');

    // ------------------------------------------------------------------
    // SECTION 9: deleted_user 84+ Table Coverage & Statutory Financial Anonymization
    // ------------------------------------------------------------------
    echo "\n--- Section 9: deleted_user 84+ Table Cleanup & Statutory Anonymization ---\n";
    $tableMap = DpdpComplianceService::getUserScopedTablesMap();
    assertTrackA(count($tableMap) >= 84, 'DpdpComplianceService user-scoped cleanup map covers >= 84 tables (exact: ' . count($tableMap) . ')');

    // Verify all user-scoped live wp_cnm_* tables in MySQL are accounted for
    $liveTables = $wpdb->get_col("SHOW TABLES LIKE '{$wpdb->prefix}cnm_%'");
    $uncoveredStudentTables = [];
    foreach ((array) $liveTables as $lt) {
        $short = substr((string) $lt, strlen($wpdb->prefix));
        if (isset($tableMap[$short])) {
            continue;
        }
        $cols = $wpdb->get_col("SHOW COLUMNS FROM `{$lt}`");
        if (in_array('student_id', (array) $cols, true)) {
            $uncoveredStudentTables[] = $short;
        }
    }
    assertTrackA(empty($uncoveredStudentTables), 'ZERO live wp_cnm_* tables with student_id omitted from deleted_user cleanup (' . implode(',', $uncoveredStudentTables) . ')');

    // Create a disposable student with psychological rows, consent rows, order, and GST invoice, then call wp_delete_user()
    $erasureUserId = $makeUser('erase', 'student');
    $dpdp->recordConsent($erasureUserId, 'terms_and_privacy', '2026-12-v1', true);
    $dpdp->createErasureRequest($erasureUserId, 'User requested deletion');
    $wpdb->insert("{$wpdb->prefix}cnm_rewire_logs", [
        'student_id'               => $erasureUserId,
        'challenge_category'       => 'anxiety',
        'challenge_text_encrypted' => Encryption::encrypt('Must be deleted on erasure'),
    ]);
    $wpdb->insert("{$wpdb->prefix}cnm_universal_tool_states", [
        'student_id' => $erasureUserId,
        'tool_type'  => 'power_planner',
        'tool_key'   => 'default',
        'status'     => 'draft',
        'progress'   => 0,
        'data'       => '{}',
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    wp_set_current_user($adminUserId);
    $erasureOffRes = $admissionService->recordOfflineAdmission(
        $erasureUserId,
        OfferCatalog::OFFER_REFOCUS_FULL,
        'neft',
        'NEFT_ERASE_' . $suffix,
        ['buyer_name' => 'Erasable Student PII', 'buyer_state' => 'Maharashtra', 'buyer_gstin' => '27AABCU9603R1ZM'],
        $adminUserId
    );
    $erasureOrderId = (int) $erasureOffRes['order_id'];
    $erasureInvoiceId = (int) ($erasureOffRes['gst_invoice']['id'] ?? 0);
    $createdOrderIds[] = $erasureOrderId;
    $createdOrderNumbers[] = (string) $erasureOffRes['order_number'];

    // Delete user via WordPress core (fires deleted_user hook in cnm-dashboard.php)
    wp_delete_user($erasureUserId);
    $createdUserIds = array_values(array_filter($createdUserIds, static fn (int $id): bool => $id !== $erasureUserId));

    assertTrackA((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_rewire_logs WHERE student_id = %d", $erasureUserId)) === 0, 'deleted_user purged psychological cnm_rewire_logs');
    assertTrackA((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d", $erasureUserId)) === 0, 'deleted_user purged cnm_universal_tool_states');
    assertTrackA((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_consent_ledger WHERE user_id = %d", $erasureUserId)) === 0, 'deleted_user purged cnm_consent_ledger');
    assertTrackA((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_privacy_requests WHERE user_id = %d", $erasureUserId)) === 0, 'deleted_user purged cnm_privacy_requests');

    // Statutory GST Invoice & Order retained and anonymized
    $anonInvoice = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_gst_invoices WHERE id = %d", $erasureInvoiceId), ARRAY_A);
    assertTrackA(!empty($anonInvoice) && (int) $anonInvoice['total_paise'] === 499900, 'Statutory GST invoice financial amount preserved after user deletion');
    assertTrackA(($anonInvoice['buyer_name'] ?? '') === ('Deleted User #' . $erasureUserId) && empty($anonInvoice['buyer_gstin']), 'Statutory GST invoice buyer PII anonymized after user deletion');

    $anonOrder = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}cnm_orders WHERE id = %d", $erasureOrderId), ARRAY_A);
    $anonOrderMeta = !empty($anonOrder['metadata_json']) ? json_decode((string) $anonOrder['metadata_json'], true) : [];
    assertTrackA(!empty($anonOrder) && !empty($anonOrderMeta['dpdp_anonymized']) && empty($anonOrderMeta['billing']['buyer_gstin']), 'Statutory commercial order retained with billing PII anonymized');

} finally {
    // Clean up all disposable test rows & users cleanly
    foreach (array_unique($createdOrderIds) as $oid) {
        $wpdb->delete("{$wpdb->prefix}cnm_gst_invoices", ['order_id' => $oid]);
        $wpdb->delete("{$wpdb->prefix}cnm_orders", ['id' => $oid]);
    }
    foreach (array_unique($createdOrderNumbers) as $onum) {
        $wpdb->delete("{$wpdb->prefix}cnm_outbox_events", ['action_id' => 'adm_' . $onum]);
    }
    foreach (array_unique($createdUserIds) as $uid) {
        wp_delete_user($uid);
    }
    if ($prevSuppress === false) {
        delete_option('cnm_test_suppress_notifications');
    } else {
        update_option('cnm_test_suppress_notifications', $prevSuppress);
    }
}

echo "\n--- Section 10: Post-Test Academic Invariants ---\n";
auditProtectedInvariants('Post-test');

echo "\n======================================================================\n";
echo "  TRACK (A) SUMMARY: Passed={$passed}, Failed={$failed}\n";
echo "======================================================================\n\n";

exit($failed > 0 ? 1 : 0);
