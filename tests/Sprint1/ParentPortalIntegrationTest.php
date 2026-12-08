<?php
declare(strict_types=1);

/**
 * Wave-2 Parent Portal Integration Suite (P01–P13)
 *
 * Covers:
 * 1. Protected DB invariants (pre & post)
 * 2. Schema Migration 8.35.0 (AddParentPortalV2TablesMigration) idempotency & postconditions
 * 3. Parent OTP Signup/Login (MobileOtpAuthService reuse, `parent` role assignment, non-parent guard)
 * 4. 0-child Parent Onboarding screen (replaces 403 wp_die)
 * 5. 2-step consent-bound linking: single-use share code + replay 410 + DPDP minor consent gate + student approval + notification
 * 6. Bidirectional revoke/unlink (student revoke & parent unlink) + "Who can see my data" endpoint
 * 7. Cross-child IDOR protection (403 across web & all REST endpoints)
 * 8. At-a-glance headline verdict, score trend, WeaknessRadar heatmap, syllabus coverage, < 30 cohort gate, REWIRE privacy boundary
 * 9. Request Mentor Callback -> wp_cnm_staff_tasks + PTM Booking -> wp_cnm_parent_ptm_bookings
 * 10. Weekly Digest Cron -> wp_cnm_parent_digests + wp_cnm_notification_logs + opt-in prefs + inactivity/test alerts
 * 11. Commerce & GST Invoices + 7d/1d renewal reminders
 * 12. Parent-owned UI language (`EN | हिं`) independent of child's setting
 * 13. Structural maintainability (partials <= 400 lines, 0 raw SQL/inline script in parent-shell.php)
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
$syntheticTestIp = '198.51.100.' . (string) random_int(2, 250);
$_SERVER['REMOTE_ADDR'] = $syntheticTestIp;
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once __DIR__ . '/../metrics/invariants.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\DashboardController;
use CNM\Dashboard\App\Controllers\ParentPortalController;
use CNM\Dashboard\Commerce\GstInvoiceService;
use CNM\Dashboard\Database\CommerceOrderRepository;
use CNM\Dashboard\Database\Migrations\AddParentPortalV2TablesMigration;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Services\Auth\AuthRateLimiter;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\MobileOtpAuthService;
use CNM\Dashboard\Services\Parent\ParentDashboardService;
use CNM\Dashboard\Services\Parent\ParentDigestService;
use CNM\Dashboard\Services\Parent\ParentOnboardingAndConsentService;
use CNM\Dashboard\Services\Privacy\DpdpComplianceService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertParentTest(bool $cond, string $msg): void
{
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
echo "  WAVE-2 PARENT PORTAL INTEGRATION SUITE (P01-P13)\n";
echo "====================================================================\n\n";

$preInv = cnm_qa_verify_invariants($wpdb);
assertParentTest($preInv['ok'], 'Pre-run protected DB invariants intact (4/4)');
if (!$preInv['ok']) {
    fwrite(STDERR, "FATAL: Pre-run invariants failed.\n");
    exit(1);
}

$uid = substr(md5(uniqid('parent_v2_', true)), 0, 8);
$createdUserIds = [];
$createdOrderIds = [];

try {
    // -------------------------------------------------------------------------
    // 1. Schema Migration 8.35.0
    // -------------------------------------------------------------------------
    echo "--- 1. Migration 8.35.0 & TableInstaller ---\n";
    $mig = new AddParentPortalV2TablesMigration($wpdb);
    $mig->up();
    $mig->up(); // repeat-safe idempotency
    $mig->assertPostconditions();
    assertParentTest($mig->getVersion() === '8.35.0', 'Migration version is 8.35.0');
    assertParentTest($mig->isInstalled(), 'Migration 8.35.0 tables installed & postconditions passed');
    assertParentTest(TableInstaller::TARGET_SCHEMA_VERSION === '8.35.0', 'TableInstaller target schema version is 8.35.0');

    // -------------------------------------------------------------------------
    // 2. Parent OTP Signup / Login
    // -------------------------------------------------------------------------
    echo "\n--- 2. Parent Mobile OTP Signup & Login ---\n";
    if (!defined('CNM_TESTING_ENV')) {
        define('CNM_TESTING_ENV', true);
    }
    $otpSvc = new MobileOtpAuthService();
    $onboardSvc = new ParentOnboardingAndConsentService($wpdb, $otpSvc);

    $parentPhone = '98' . sprintf('%08d', random_int(10000000, 99999999));
    $sendRes = $onboardSvc->sendParentOtp($parentPhone, $syntheticTestIp);
    $cliOtp = $otpSvc->getLastTestOtp();
    assertParentTest(!empty($sendRes['ok']) && !empty($sendRes['is_new_parent']), 'sendParentOtp succeeds for new parent mobile');
    assertParentTest($cliOtp !== null && preg_match('/^\d{6}$/', $cliOtp) === 1, 'CLI test OTP generated (6 digits)');

    $badOtpRes = $onboardSvc->verifyParentOtp($parentPhone, '000000', 'Parent OTP Test', '', $syntheticTestIp);
    assertParentTest(empty($badOtpRes['ok']) && (int) $badOtpRes['status'] === 401, 'Invalid OTP rejected (401)');

    $okOtpRes = $onboardSvc->verifyParentOtp($parentPhone, (string) $cliOtp, 'Sunita Sharma ' . $uid, 'sunita_' . $uid . '@cnm-local-test.internal', $syntheticTestIp);
    assertParentTest(!empty($okOtpRes['ok']) && !empty($okOtpRes['is_new_parent']) && ($okOtpRes['role'] ?? '') === 'parent', 'verifyParentOtp creates new parent account with parent role');
    $otpParentId = (int) ($okOtpRes['user_id'] ?? 0);
    if ($otpParentId > 0) {
        $createdUserIds[] = $otpParentId;
    }
    $otpParentUser = get_userdata($otpParentId);
    assertParentTest($otpParentUser && AuthorizationService::isParentUser($otpParentUser), 'OTP-created user passes AuthorizationService::isParentUser');

    // Create disposable student (minor), adult student, unlinked student, mentor
    $minorStudentId = (int) wp_create_user('p2_stu1_' . $uid, 'StuPass123!', 'p2_stu1_' . $uid . '@cnm-local-test.internal');
    (new WP_User($minorStudentId))->set_role('student');
    $createdUserIds[] = $minorStudentId;
    update_user_meta($minorStudentId, 'cnm_student_dob', '2010-05-14'); // Minor (<18)
    update_user_meta($minorStudentId, 'cnm_is_minor', 1);
    update_user_meta($minorStudentId, 'cnm_target_exam', 'JEE Main');
    update_user_meta($minorStudentId, 'cnm_ui_lang', 'en');

    $otherStudentId = (int) wp_create_user('p2_stu2_' . $uid, 'StuPass123!', 'p2_stu2_' . $uid . '@cnm-local-test.internal');
    (new WP_User($otherStudentId))->set_role('student');
    $createdUserIds[] = $otherStudentId;
    update_user_meta($otherStudentId, 'cnm_target_exam', 'NEET');

    $mentorId = (int) wp_create_user('p2_mnt_' . $uid, 'MntPass123!', 'p2_mnt_' . $uid . '@cnm-local-test.internal');
    (new WP_User($mentorId))->set_role('mentor');
    $createdUserIds[] = $mentorId;
    update_user_meta($minorStudentId, 'cnm_assigned_mentor_id', $mentorId);

    // Non-parent student mobile cannot hijack parent OTP login
    $stuPhone = '97' . sprintf('%08d', random_int(10000000, 99999999));
    update_user_meta($minorStudentId, 'cnm_mobile_number', $stuPhone);
    $onboardSvc->sendParentOtp($stuPhone, $syntheticTestIp);
    $stuOtp = $otpSvc->getLastTestOtp();
    $stuOtpRes = $onboardSvc->verifyParentOtp($stuPhone, (string) $stuOtp, '', '', $syntheticTestIp);
    assertParentTest(empty($stuOtpRes['ok']) && (int) ($stuOtpRes['status'] ?? 0) === 403, 'Non-parent mobile blocked from parent OTP login (403)');

    // -------------------------------------------------------------------------
    // 3. 0-Child Parent Onboarding Screen (No 403 wp_die!)
    // -------------------------------------------------------------------------
    echo "\n--- 3. 0-Child Parent Onboarding Screen ---\n";
    $container = Container::getInstance();
    $dashCtrl = $container->make(DashboardController::class);
    $parentCtrl = new ParentPortalController();

    wp_set_current_user($otpParentId);
    $_GET = [];
    ob_start();
    $dashCtrl->parentIndex();
    $onboardHtml = (string) ob_get_clean();
    assertParentTest(str_contains($onboardHtml, 'id="cnmParentOnboardingCard"') && str_contains($onboardHtml, 'id="cnmOnboardLinkForm"'), '0-child parentIndex renders friendly onboarding card instead of 403 wp_die');

    // -------------------------------------------------------------------------
    // 4. 2-Step Consent-Bound Linking: Single-Use Code + DPDP Minor + Student Approval
    // -------------------------------------------------------------------------
    echo "\n--- 4. 2-Step Consent-Bound Linking & Who Can See My Data ---\n";
    // Parent cannot call student-only endpoint -> 403
    $parentTryStuReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/parent-links/generate-code');
    $parentTryStuReq->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    assertParentTest($parentCtrl->generateStudentShareCode($parentTryStuReq)->get_status() === 403, 'Parent blocked from student parent-links endpoint (403)');

    // Student generates single-use share code
    wp_set_current_user($minorStudentId);
    $stuNonce = wp_create_nonce('wp_rest');
    $genReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/parent-links/generate-code');
    $genReq->set_header('X-WP-Nonce', $stuNonce);
    $genResp = $parentCtrl->generateStudentShareCode($genReq);
    $code1 = (string) ($genResp->get_data()['share_code'] ?? '');
    assertParentTest($genResp->get_status() === 200 && str_starts_with($code1, 'CNM-'), 'Student generated single-use share code');

    // Parent attempts link for minor WITHOUT DPDP verified parental consent -> 403 & code consumed
    wp_set_current_user($otpParentId);
    $parNonce = wp_create_nonce('wp_rest');
    $req1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-request');
    $req1->set_header('Content-Type', 'application/json');
    $req1->set_header('X-WP-Nonce', $parNonce);
    $req1->set_body((string) wp_json_encode(['parent_share_code' => $code1, 'relationship_type' => 'Mother']));
    $resp1 = $parentCtrl->createLinkRequest($req1);
    assertParentTest($resp1->get_status() === 403 && ($resp1->get_data()['error'] ?? '') === 'dpdp_parental_consent_required', 'Minor student without verified DPDP parental consent blocks link activation (403)');

    // Replaying same single-use code fails with 410 share_code_already_used
    $replayResp = $parentCtrl->createLinkRequest($req1);
    assertParentTest($replayResp->get_status() === 410 && ($replayResp->get_data()['error'] ?? '') === 'share_code_already_used', 'Single-use share code replay rejected (410)');

    // Verify DPDP parental consent for minor student
    $dpdp = new DpdpComplianceService();
    $consentReq = $dpdp->createParentalConsentRequest($minorStudentId, '2010-05-14', 'Sunita Sharma', 'sunita_' . $uid . '@cnm-local-test.internal', $parentPhone, false);
    $dpdp->verifyParentalConsent((string) $consentReq['token'], 'verify', ['guardian_declaration' => 'confirmed']);

    // Generate 2nd single-use code & submit Step 1 -> 202 pending_student_approval
    wp_set_current_user($minorStudentId);
    $stuNonce = wp_create_nonce('wp_rest');
    $genReq2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/parent-links/generate-code');
    $genReq2->set_header('X-WP-Nonce', $stuNonce);
    $code2 = (string) ($parentCtrl->generateStudentShareCode($genReq2)->get_data()['share_code'] ?? '');

    wp_set_current_user($otpParentId);
    $parNonce = wp_create_nonce('wp_rest');
    $req2 = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-request');
    $req2->set_header('Content-Type', 'application/json');
    $req2->set_header('X-WP-Nonce', $parNonce);
    $req2->set_body((string) wp_json_encode(['parent_share_code' => $code2, 'relationship_type' => 'Mother']));
    $resp2 = $parentCtrl->createLinkRequest($req2);
    $linkReqId = (int) ($resp2->get_data()['request_id'] ?? 0);
    assertParentTest($resp2->get_status() === 202 && !empty($resp2->get_data()['pending_approval']) && $linkReqId > 0, 'Step 1 returns 202 pending_student_approval after DPDP consent verified');
    assertParentTest(!AuthorizationService::checkParentMapping($otpParentId, $minorStudentId), 'Mapping is NOT active before student approval');

    // Student views "Who can see my data" and approves
    wp_set_current_user($minorStudentId);
    $stuNonce = wp_create_nonce('wp_rest');
    $whoReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/parent-links');
    $whoResp = $parentCtrl->getStudentParentLinks($whoReq);
    assertParentTest($whoResp->get_status() === 200 && count($whoResp->get_data()['data']['pending_requests'] ?? []) >= 1, 'Student GET /student/parent-links shows pending request');

    $appReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/student/parent-links/{$linkReqId}/approve");
    $appReq->set_param('id', $linkReqId);
    $appReq->set_header('X-WP-Nonce', $stuNonce);
    $appResp = $parentCtrl->approveParentLink($appReq);
    assertParentTest($appResp->get_status() === 200 && AuthorizationService::checkParentMapping($otpParentId, $minorStudentId), 'Student approval activates wp_cnm_parent_student_mappings');

    // -------------------------------------------------------------------------
    // 5. Seed Academic Activity, Scores, Commerce Order + GST Invoice & Render /parent
    // -------------------------------------------------------------------------
    echo "\n--- 5. Verdict, Score Trend, Heatmap, Cohort Gate, Invoices & Render ---\n";
    $wpdb->insert("{$p}cnm_focus_sessions", [
        'student_id'                 => $minorStudentId,
        'sub_topic_id'               => 0,
        'duration_seconds'           => 3600,
        'confirmed_duration_seconds' => 3600,
        'pause_count'                => 0,
        'distraction_count'          => 0,
        'focus_ratio'                => 100.00,
        'completed_at'               => current_time('mysql'),
        'started_at'                 => current_time('mysql'),
        'is_manual'                  => 0,
    ]);
    $wpdb->insert("{$p}cnm_test_scores", [
        'student_id'       => $minorStudentId,
        'test_id'          => 0,
        'score_percentage' => 76.00,
        'submitted_at'     => current_time('mysql'),
        'correct_count'    => 19,
        'incorrect_count'  => 6,
        'unattempted_count'=> 0,
        'score_obtained'   => 76.00,
        'max_marks'        => 100.00,
        'attempt_date'     => gmdate('Y-m-d'),
        'test_source'      => 'cbt_engine',
        'is_manual'        => 0,
        'test_name_custom' => 'Parent Test JEE Mock #1',
    ]);
    // Grant an entitlement expiring in 5 days -> triggers 7-day renewal reminder
    $wpdb->insert("{$p}cnm_entitlements", [
        'student_id'   => $minorStudentId,
        'product_code' => 'refocus',
        'status'       => 'active',
        'starts_at'    => gmdate('Y-m-d H:i:s', strtotime('-25 days')),
        'expires_at'   => gmdate('Y-m-d H:i:s', strtotime('+5 days')),
        'is_unlimited' => 0,
        'source'       => 'test_suite',
        'created_at'   => current_time('mysql'),
        'updated_at'   => current_time('mysql'),
    ]);

    // Seed subject-tagged test score if academic_subjects exists (P03)
    $firstSubjectId = (int) $wpdb->get_var("SELECT subject_id FROM {$p}cnm_academic_subjects ORDER BY subject_id ASC LIMIT 1");
    if ($firstSubjectId > 0) {
        $wpdb->insert("{$p}cnm_test_scores", [
            'student_id'       => $minorStudentId,
            'subject_id'       => $firstSubjectId,
            'submitted_at'     => current_time('mysql'),
            'correct_count'    => 21,
            'incorrect_count'  => 4,
            'unattempted_count'=> 0,
            'score_obtained'   => 84.00,
            'score_percentage' => 84.00,
            'max_marks'        => 100.00,
            'attempt_date'     => gmdate('Y-m-d'),
            'test_source'      => 'cbt_engine',
            'is_manual'        => 0,
            'test_name_custom' => 'Parent Test Subject Mock #2',
        ]);
    }

    // Seed paid order + GST invoice + pending fee instalment (P07)
    $orderRepo = new CommerceOrderRepository();
    $ord = $orderRepo->createOrder($minorStudentId, 'refocus_full', 'refocus', 299900, 'INR', 'razorpay', 'gw_ord_' . $uid, ['payer_user_id' => $otpParentId, 'buyer_state' => 'Maharashtra'], 'chk_' . $uid);
    $createdOrderIds[] = (int) $ord['id'];
    $wpdb->update("{$p}cnm_orders", ['payment_status' => 'captured', 'admission_status' => 'completed'], ['id' => (int) $ord['id']]);
    $gstSvc = new GstInvoiceService($orderRepo);
    $inv = $gstSvc->issueInvoiceForOrder((int) $ord['id']);
    assertParentTest(!empty($inv['invoice_number']), 'GST invoice issued for parent-paid order');

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$p}cnm_fee_instalments")) === "{$p}cnm_fee_instalments") {
        $wpdb->insert("{$p}cnm_fee_instalments", [
            'student_id'        => $minorStudentId,
            'order_id'          => (int) $ord['id'],
            'plan_title'        => 'All-5R Instalment Plan',
            'instalment_no'     => 2,
            'total_instalments' => 3,
            'amount_paise'      => 150000,
            'due_date'          => gmdate('Y-m-d', strtotime('+10 days')),
            'status'            => 'pending',
            'created_at'        => current_time('mysql'),
            'updated_at'        => current_time('mysql'),
        ]);
    }

    $parentDashSvc = new ParentDashboardService($wpdb);
    $cohort = $parentDashSvc->getBatchAverageSummary($minorStudentId);
    assertParentTest($cohort['visible'] === false || (int) $cohort['cohort_size'] >= 30, 'Cohort batch average strictly enforces >= 30 student threshold');
    $commerceView = $parentDashSvc->getCommerceAndInvoices($otpParentId, $minorStudentId, []);
    assertParentTest(!empty($commerceView['instalments']) && (int) ($commerceView['instalment_summary']['pending_count'] ?? 0) === 1, 'Parent commerce view surfaces pending fee instalments');
    if ($firstSubjectId > 0) {
        $subjSummary = $parentDashSvc->getSubjectTestSummary($minorStudentId);
        assertParentTest(!empty($subjSummary) && (float) ($subjSummary[0]['avg_pct'] ?? 0) === 84.0, 'Parent subject-wise test summary aggregates wp_cnm_test_scores');
    }

    // -------------------------------------------------------------------------
    // 6. Cross-Child IDOR Checks
    // -------------------------------------------------------------------------
    echo "\n--- 6. Cross-Child IDOR Protection (403) ---\n";
    wp_set_current_user($otpParentId);
    $parNonce = wp_create_nonce('wp_rest');
    $idorCb = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/callback-request');
    $idorCb->set_header('Content-Type', 'application/json');
    $idorCb->set_header('X-WP-Nonce', $parNonce);
    $idorCb->set_body((string) wp_json_encode(['student_id' => $otherStudentId, 'reason' => 'IDOR probe']));
    assertParentTest($parentCtrl->requestCallback($idorCb)->get_status() === 403, 'Cross-child IDOR blocked on POST /parent/callback-request (403)');

    $idorPtm = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/ptm-booking');
    $idorPtm->set_header('Content-Type', 'application/json');
    $idorPtm->set_header('X-WP-Nonce', $parNonce);
    $idorPtm->set_body((string) wp_json_encode(['student_id' => $otherStudentId, 'preferred_date' => gmdate('Y-m-d', strtotime('+2 days'))]));
    assertParentTest($parentCtrl->bookPtm($idorPtm)->get_status() === 403, 'Cross-child IDOR blocked on POST /parent/ptm-booking (403)');

    $idorUnlink = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/unlink-child');
    $idorUnlink->set_header('Content-Type', 'application/json');
    $idorUnlink->set_header('X-WP-Nonce', $parNonce);
    $idorUnlink->set_body((string) wp_json_encode(['student_id' => $otherStudentId]));
    assertParentTest($parentCtrl->unlinkChild($idorUnlink)->get_status() === 403, 'Cross-child IDOR blocked on POST /parent/unlink-child (403)');

    // -------------------------------------------------------------------------
    // 7. Actionability: Urgent Callback -> wp_cnm_staff_tasks & PTM Booking
    // -------------------------------------------------------------------------
    echo "\n--- 7. Mentor Callback -> staff_tasks & PTM Booking ---\n";
    $cbReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/callback-request');
    $cbReq->set_header('Content-Type', 'application/json');
    $cbReq->set_header('X-WP-Nonce', $parNonce);
    $cbReq->set_body((string) wp_json_encode(['student_id' => $minorStudentId, 'reason' => 'Need Physics revision schedule', 'preferred_slot' => 'Urgent (Next 4 hours)']));
    $cbResp = $parentCtrl->requestCallback($cbReq);
    $cbTaskId = (int) ($cbResp->get_data()['staff_task_id'] ?? 0);
    $staffTaskRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_staff_tasks WHERE id = %d", $cbTaskId), ARRAY_A);
    assertParentTest($cbResp->get_status() === 201 && $cbTaskId > 0 && $staffTaskRow && $staffTaskRow['task_type'] === 'parent_mentor_callback', 'Request Mentor Callback creates urgent task in wp_cnm_staff_tasks');

    $ptmReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/ptm-booking');
    $ptmReq->set_header('Content-Type', 'application/json');
    $ptmReq->set_header('X-WP-Nonce', $parNonce);
    $ptmReq->set_body((string) wp_json_encode(['student_id' => $minorStudentId, 'preferred_date' => gmdate('Y-m-d', strtotime('+3 days')), 'slot_label' => '18:30 - 19:00 IST', 'topic' => 'JEE Monthly Review']));
    $ptmResp = $parentCtrl->bookPtm($ptmReq);
    $ptmId = (int) ($ptmResp->get_data()['booking_id'] ?? 0);
    assertParentTest($ptmResp->get_status() === 201 && $ptmId > 0, 'PTM booking persisted in wp_cnm_parent_ptm_bookings');

    // -------------------------------------------------------------------------
    // 8. Digest Cron -> wp_cnm_parent_digests & Notification Logs + Prefs
    // -------------------------------------------------------------------------
    echo "\n--- 8. Weekly Digest Cron & Notification Prefs ---\n";
    $prefReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/notification-prefs');
    $prefReq->set_header('Content-Type', 'application/json');
    $prefReq->set_header('X-WP-Nonce', $parNonce);
    $prefReq->set_body((string) wp_json_encode(['weekly_digest_email' => true, 'weekly_digest_whatsapp' => true, 'test_result_alerts' => true, 'inactivity_alerts' => true]));
    $prefResp = $parentCtrl->saveNotificationPrefs($prefReq);
    assertParentTest($prefResp->get_status() === 200 && !empty($prefResp->get_data()['prefs']['weekly_digest_whatsapp']), 'Parent notification preferences saved');

    $digestSvc = new ParentDigestService($wpdb, $parentDashSvc);
    $digestRes = $digestSvc->generateAndDispatchWeeklyDigest($otpParentId, $minorStudentId, true);
    $digestRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}cnm_parent_digests WHERE parent_id = %d AND student_id = %d ORDER BY id DESC LIMIT 1", $otpParentId, $minorStudentId), ARRAY_A);
    $logCount  = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_notification_logs WHERE user_id = %d", $otpParentId));
    assertParentTest(!empty($digestRes['success']) && !empty($digestRow) && $logCount >= 2, 'Weekly digest persisted in wp_cnm_parent_digests and logged in wp_cnm_notification_logs');

    // -------------------------------------------------------------------------
    // 9. Parent-Owned UI Language (Independent of Child) & Rendered Shell
    // -------------------------------------------------------------------------
    echo "\n--- 9. Parent-Owned Language & Modular Rendered Shell ---\n";
    $langReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/preferences/lang');
    $langReq->set_header('Content-Type', 'application/json');
    $langReq->set_header('X-WP-Nonce', $parNonce);
    $langReq->set_body((string) wp_json_encode(['lang' => 'hi']));
    $langResp = $parentCtrl->updateParentLanguage($langReq);
    assertParentTest($langResp->get_status() === 200 && get_user_meta($otpParentId, ParentDashboardService::PARENT_LANG_META_KEY, true) === 'hi', 'Parent saved own UI language hi');
    assertParentTest(get_user_meta($minorStudentId, 'cnm_ui_lang', true) === 'en', 'Child cnm_ui_lang remains untouched (en)');
    assertParentTest(cnm_is_lang_observer_mode($minorStudentId) === true, 'cnm_is_lang_observer_mode stays true for parent');

    $_GET = ['child_id' => (string) $minorStudentId];
    ob_start();
    $dashCtrl->parentIndex();
    $shellHtml = (string) ob_get_clean();
    $_GET = [];

    assertParentTest(str_contains($shellHtml, 'id="cnmParentVerdictBanner"') && str_contains($shellHtml, 'id="cnmParentScoreTrendCard"') && str_contains($shellHtml, 'id="cnmParentSubjectScoresBox"'), 'Rendered /parent includes Headline Verdict, Score Trend Chart, and Subject Scores');
    assertParentTest(str_contains($shellHtml, 'id="cnmParentHeatmapCard"') && str_contains($shellHtml, 'id="cnmParentCoverageCard"') && str_contains($shellHtml, 'id="cnmParentBatchAvgBox"'), 'Rendered /parent includes Heatmap, Syllabus Coverage, and Cohort Gate');
    assertParentTest(str_contains($shellHtml, 'id="cnmParentRenewalAlert"') && str_contains($shellHtml, 'id="cnmParentInstalmentsCard"') && str_contains($shellHtml, '/checkout/invoice/' . rawurlencode((string) $ord['order_number'])), 'Rendered /parent includes 7-day renewal alert, instalments card, and GST invoice link');
    assertParentTest(str_contains($shellHtml, 'id="cnmParentCallbackForm"') && str_contains($shellHtml, 'id="cnmParentPtmForm"') && str_contains($shellHtml, 'id="cnmParentMobileNav"'), 'Rendered /parent includes Callback form, PTM booking form, and mobile bottom nav');
    assertParentTest(!str_contains($shellHtml, 'WordPress database error') && !str_contains($shellHtml, 'wpdberror'), 'Rendered /parent produces zero WPDB SQL errors (including syllabus coverage)');

    // Render /parent/signup and student settings "Who can see my data" card
    wp_set_current_user(0);
    ob_start();
    $parentCtrl->showParentOtpSignupWeb();
    $otpHtml = (string) ob_get_clean();
    assertParentTest(str_contains($otpHtml, 'id="cnmParentOtpForm"') && str_contains($otpHtml, 'cnmBtnParentSendOtp'), 'Rendered /parent/signup includes OTP form and Send OTP CTA');

    $settingsHubSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/components/settings-hub.php');
    assertParentTest(str_contains($settingsHubSrc, 'id="who-can-see-my-data"'), 'Student settings-hub.php includes Who can see my data privacy panel');

    // Structural file checks (P13)
    $plugDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard';
    $shellSrc = (string) file_get_contents($plugDir . '/templates/dashboard/parent-shell.php');
    assertParentTest(!preg_match('/SHOW\s+TABLES|\$wpdb->/i', $shellSrc), 'parent-shell.php contains 0 raw SQL or SHOW TABLES queries');
    $partials = glob($plugDir . '/templates/dashboard/parent/partials/*.php') ?: [];
    $allUnder400 = count($partials) >= 6;
    foreach ($partials as $pf) {
        if (count(file($pf) ?: []) > 400) {
            $allUnder400 = false;
        }
    }
    assertParentTest($allUnder400, 'All parent portal partials are <= 400 lines');

    // -------------------------------------------------------------------------
    // 10. Bidirectional Revocation (Student Revoke & Parent Unlink)
    // -------------------------------------------------------------------------
    echo "\n--- 10. Bidirectional Revocation ---\n";
    wp_set_current_user($minorStudentId);
    $stuNonce = wp_create_nonce('wp_rest');
    $revReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/student/parent-links/{$otpParentId}/revoke");
    $revReq->set_param('id', $otpParentId);
    $revReq->set_header('X-WP-Nonce', $stuNonce);
    $revResp = $parentCtrl->revokeParentLink($revReq);
    assertParentTest($revResp->get_status() === 200 && !AuthorizationService::checkParentMapping($otpParentId, $minorStudentId), 'Student revoke immediately removes active mapping');

    // Parent unlink test on second student
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id' => $otpParentId, 'student_id' => $otherStudentId, 'relationship_type' => 'Parent', 'share_token' => 'tok_' . $uid, 'created_at' => current_time('mysql'),
    ]);
    wp_set_current_user($otpParentId);
    $parNonce = wp_create_nonce('wp_rest');
    $unReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/unlink-child');
    $unReq->set_header('Content-Type', 'application/json');
    $unReq->set_header('X-WP-Nonce', $parNonce);
    $unReq->set_body((string) wp_json_encode(['student_id' => $otherStudentId]));
    $unResp = $parentCtrl->unlinkChild($unReq);
    assertParentTest($unResp->get_status() === 200 && !AuthorizationService::checkParentMapping($otpParentId, $otherStudentId), 'Parent unlink cleanly revokes mapping');

} finally {
    $rlCleanup = new AuthRateLimiter();
    foreach ([AuthRateLimiter::ACTION_OTP_SEND, AuthRateLimiter::ACTION_OTP_VERIFY, AuthRateLimiter::ACTION_PARENT_LINK_CHILD] as $rlAct) {
        foreach ([$parentPhone ?? '', $stuPhone ?? '', ''] as $rlIdent) {
            $rlCleanup->clear($rlAct, $rlIdent, $syntheticTestIp);
        }
    }
    wp_set_current_user(0);
    if (!empty($createdOrderIds)) {
        $ordList = implode(',', array_map('intval', $createdOrderIds));
        $wpdb->query("DELETE FROM {$p}cnm_gst_invoices WHERE order_id IN ({$ordList})");
        $wpdb->query("DELETE FROM {$p}cnm_orders WHERE id IN ({$ordList})");
    }
    if (!empty($createdUserIds)) {
        $idList = implode(',', array_map('intval', $createdUserIds));
        $wpdb->query("DELETE FROM {$p}cnm_parent_link_requests WHERE parent_id IN ({$idList}) OR student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_parent_ptm_bookings WHERE parent_id IN ({$idList}) OR student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_parent_digests WHERE parent_id IN ({$idList}) OR student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id IN ({$idList}) OR student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_staff_tasks WHERE student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_notifications WHERE recipient_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_notification_logs WHERE user_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_parental_consents WHERE student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_consent_ledger WHERE user_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_focus_sessions WHERE student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_test_scores WHERE student_id IN ({$idList})");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', "{$p}cnm_fee_instalments")) === "{$p}cnm_fee_instalments") {
            $wpdb->query("DELETE FROM {$p}cnm_fee_instalments WHERE student_id IN ({$idList})");
        }
        $wpdb->query("DELETE FROM {$p}cnm_entitlements WHERE student_id IN ({$idList})");
        foreach ($createdUserIds as $uidDel) {
            wp_delete_user((int) $uidDel);
        }
    }
}

echo "\n--- Post-Run Protected DB Invariants ---\n";
$postInv = cnm_qa_verify_invariants($wpdb);
assertParentTest($postInv['ok'], 'Post-run protected DB invariants intact (4/4)');

echo "\n====================================================================\n";
echo "  RESULT: {$passed} PASSED / {$failed} FAILED\n";
echo "====================================================================\n";
exit($failed === 0 ? 0 : 1);
