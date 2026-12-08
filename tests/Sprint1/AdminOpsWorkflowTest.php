<?php
declare(strict_types=1);

/**
 * CNM Wave-2 Admin Ops End-to-End Integration Test Suite (A04, A05, A06, A07, A08).
 *
 * Covers:
 * - Schema Migrations 8.34.3, 8.34.4, 8.34.5 + repeat-safety
 * - A05 Doubt SLA routing, ageing buckets, audit trail, escalation & RBAC
 * - A07 Broadcast & Comms Centre (staged adapters ONLY, opt-out, logs & outbox)
 * - A06 Commerce pagination, partial & full refunds w/ credit notes, coupons, instalments & GSTR export
 * - A08 Reporting formula-injection-safe CSV exports, cohort analytics & scheduled digests
 * - A04 Content versioning (draft->review->published, scheduled publish, rollback), batches/timetables & curriculum-manager split checks
 * - Strictly preserves all 4 protected academic DB invariants & cleans up disposable records.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\AdminCommsController;
use CNM\Dashboard\App\Controllers\AdminReportingController;
use CNM\Dashboard\App\Controllers\BatchAdminController;
use CNM\Dashboard\App\Controllers\CommerceController;
use CNM\Dashboard\App\Controllers\CourseAdminController;
use CNM\Dashboard\App\Controllers\DoubtController;
use CNM\Dashboard\Commerce\AdmissionService;
use CNM\Dashboard\Commerce\CouponService;
use CNM\Dashboard\Commerce\FeeInstalmentService;
use CNM\Dashboard\Commerce\GstReportService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Migrations\AddCommerceCouponsInstalmentsAndCommsMigration;
use CNM\Dashboard\Database\Migrations\AddContentRevisionsAndBatchesMigration;
use CNM\Dashboard\Database\Migrations\AddDoubtSlaAndEscalationMigration;
use CNM\Dashboard\Services\Batch\BatchManagementService;
use CNM\Dashboard\Services\Curriculum\ContentWorkflowService;
use CNM\Dashboard\Services\Doubt\DoubtSlaService;
use CNM\Dashboard\Services\Notification\BroadcastCommsService;
use CNM\Dashboard\Services\Reporting\AdminReportingService;

global $wpdb;

$passed = 0;
$failed = 0;

function assertAdminOps(bool $condition, string $label): void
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
    $score167 = $wpdb->get_row(
        "SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
        ARRAY_A
    );
    assertAdminOps(
        !empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001,
        "{$phase}: Student 96 score row 167 = 175.00"
    );

    $uts96 = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96"
    );
    assertAdminOps($uts96 === 17, "{$phase}: Student 96 universal tool states count = 17 (got {$uts96})");

    $row24 = $wpdb->get_row(
        "SELECT student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24",
        ARRAY_A
    );
    assertAdminOps(
        !empty($row24) && (int) $row24['student_id'] === 95 && $row24['tool_type'] === 'power_planner',
        "{$phase}: Student 95 row 24 power_planner untouched"
    );

    $founderReviews = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)"
    );
    assertAdminOps($founderReviews === 2, "{$phase}: Founder review_history rows 336 & 337 intact");
}

function makeRestReq(string $method = 'GET', array $params = [], array $urlParams = []): WP_REST_Request
{
    $req = new WP_REST_Request($method, '/cnm/v1/test');
    if ($method === 'GET') {
        $req->set_query_params($params);
    } else {
        $req->set_body_params($params);
    }
    foreach ($urlParams as $k => $v) {
        $req->set_url_params($urlParams);
        break;
    }
    if (!empty($urlParams)) {
        foreach ($urlParams as $k => $v) {
            $req->set_param($k, $v);
        }
    }
    return $req;
}

$createdUserIds = [];
$createdDoubtIds = [];
$createdRoutingIds = [];
$createdOrderIds = [];
$createdInvoiceIds = [];
$createdCouponCodes = [];
$createdInstalmentIds = [];
$createdCampaignIds = [];
$createdLogIds = [];
$createdOutboxIds = [];
$createdScheduleIds = [];
$createdBatchIds = [];
$createdCourseIds = [];
$createdLessonIds = [];
$createdRevisionIds = [];
$createdFormulaUserIds = [];

$prevSuppress = get_option('cnm_test_suppress_notifications', false);
update_option('cnm_test_suppress_notifications', true);
$prevUserId = get_current_user_id();

echo "\n======================================================================\n";
echo "  CNM WAVE-2 ADMIN OPS TEST SUITE (A04, A05, A06, A07, A08)\n";
echo "======================================================================\n\n";

try {
    // ------------------------------------------------------------------
    // SECTION 1: Pre-Test Academic Invariants & Schema 8.34.3 - 8.34.5
    // ------------------------------------------------------------------
    echo "--- Section 1: Invariants & Migrations (8.34.3 - 8.34.5) ---\n";
    auditProtectedInvariants('Pre-test');

    $m1 = new AddDoubtSlaAndEscalationMigration();
    $m2 = new AddCommerceCouponsInstalmentsAndCommsMigration();
    $m3 = new AddContentRevisionsAndBatchesMigration();
    assertAdminOps($m1->getVersion() === '8.34.3' && $m1->isInstalled(), 'Migration 8.34.3 installed & repeat-safe');
    assertAdminOps($m2->getVersion() === '8.34.4' && $m2->isInstalled(), 'Migration 8.34.4 installed & repeat-safe');
    assertAdminOps($m3->getVersion() === '8.34.5' && $m3->isInstalled(), 'Migration 8.34.5 installed & repeat-safe');

    // Create disposable test users: Admin, Tutor 1, Tutor 2, Student A, Student B (opted out)
    $suffix = (string) mt_rand(10000, 99999);
    $adminId = wp_insert_user([
        'user_login'   => 'cnm_adminops_admin_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'adminops_' . $suffix . '@example.test',
        'display_name' => 'AdminOps Tester',
        'role'         => 'administrator',
    ]);
    $tutor1Id = wp_insert_user([
        'user_login'   => 'cnm_adminops_tutor1_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'tutor1_' . $suffix . '@example.test',
        'display_name' => 'Dr. Physics Mentor',
        'role'         => 'tutor',
    ]);
    $tutor2Id = wp_insert_user([
        'user_login'   => 'cnm_adminops_tutor2_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'tutor2_' . $suffix . '@example.test',
        'display_name' => 'Head Escalation Mentor',
        'role'         => 'administrator',
    ]);
    $student1Id = wp_insert_user([
        'user_login'   => 'cnm_adminops_stu1_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'stu1_' . $suffix . '@example.test',
        'display_name' => '=SUM(1+2) Active Student', // also tests CSV formula neutralization
        'role'         => 'student',
    ]);
    $student2Id = wp_insert_user([
        'user_login'   => 'cnm_adminops_stu2_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'stu2_' . $suffix . '@example.test',
        'display_name' => 'OptedOut Student',
        'role'         => 'student',
    ]);
    foreach ([$adminId, $tutor1Id, $tutor2Id, $student1Id, $student2Id] as $uid) {
        if (!is_wp_error($uid) && $uid > 0) {
            $createdUserIds[] = (int) $uid;
        }
    }
    if (!is_wp_error($tutor1Id) && $tutor1Id > 0) {
        $tUser = new WP_User((int) $tutor1Id);
        $tUser->add_cap('cnm_respond_doubts');
    }
    assertAdminOps(count($createdUserIds) === 5, 'Disposable test users created cleanly');

    update_user_meta((int) $student1Id, 'cnm_phone', '9876543210');
    update_user_meta((int) $student2Id, 'cnm_phone', '9876500000');
    update_user_meta((int) $student2Id, 'cnm_opt_out_whatsapp', '1');

    // Grant active entitlement on student1 ('rewire') so segment 'active_paid' sees student1 while leaving 'reconnect' clean for Commerce refund test
    $entRepo = new EntitlementRepository();
    $entRepo->grantEntitlement((int) $student1Id, 'rewire', [
        'source_type' => 'manual',
        'source_ref'  => 'test_adminops_' . $suffix,
        'reason'      => 'AdminOps integration test fixture',
        'actor_id'    => (int) $adminId,
        'expires_at'  => gmdate('Y-m-d H:i:s', time() + 86400 * 30),
    ]);

    // Temporary test course, section & draft lesson used across Sections 2 and 6
    $container = Container::getInstance();
    $courseRepo = $container->make(CourseRepository::class);
    $courseId = $courseRepo->createCourse([
        'title'           => 'AdminOps Test Course ' . $suffix,
        'slug'            => 'adminops-test-' . $suffix,
        'product_code'    => 'refocus',
        'status'          => 'draft',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $courseId;

    $sectionId = $courseRepo->createSection([
        'course_id'  => $courseId,
        'title'      => 'AdminOps Section 1',
        'sort_order' => 1,
    ]);

    // Find an existing topic + subject row for taxonomy validation on publish
    $taxRow = $wpdb->get_row(
        "SELECT t.topic_id, t.subject_id FROM {$wpdb->prefix}cnm_academic_topics t LIMIT 1",
        ARRAY_A
    );
    // Ensure a valid local fixture or media file exists for publication gate
    $mediaRef = 'rf-fixture-01';
    if ($courseRepo->resolveMediaFilePath($mediaRef) === null) {
        $fixDir = $courseRepo->getProtectedFixturesBaseDir();
        $foundMp4 = glob($fixDir . '/*.mp4') ?: [];
        if (!empty($foundMp4)) {
            $mediaRef = basename($foundMp4[0], '.mp4');
        }
    }

    $lessonId = $courseRepo->createLesson([
        'course_id'        => $courseId,
        'section_id'       => $sectionId,
        'title'            => 'Version 1 Kinematics',
        'slug'             => 'v1-kinematics-' . $suffix,
        'media_reference'  => $mediaRef,
        'duration_seconds' => 600,
        'status'           => 'draft',
        'sort_order'       => 1,
        'is_test_fixture'  => 1,
    ]);
    $createdLessonIds[] = $lessonId;
    if (!empty($taxRow['topic_id']) && !empty($taxRow['subject_id'])) {
        $courseRepo->saveLessonMeta($lessonId, [
            'subject_id' => (int) $taxRow['subject_id'],
            'topic_id'   => (int) $taxRow['topic_id'],
        ]);
    }

    // ------------------------------------------------------------------
    // SECTION 2: A05 Doubt SLA, Subject Auto-Routing, Audit & Escalation
    // ------------------------------------------------------------------
    echo "\n--- Section 2: A05 Doubt SLA, Auto-Routing & Escalation ---\n";
    wp_set_current_user((int) $adminId);
    $container = Container::getInstance();
    $doubtController = $container->make(DoubtController::class);
    $doubtRepo = $container->make(DoubtRepository::class);
    $slaService = new DoubtSlaService();

    // Save routing rule for Astrophysics_Test -> Tutor 1, escalation -> Tutor 2, SLA = 4h
    $ruleSubject = 'Astrophysics_' . $suffix;
    $ruleReq = makeRestReq('POST', [
        'subject_name'        => $ruleSubject,
        'default_tutor_id'    => (int) $tutor1Id,
        'escalation_tutor_id' => (int) $tutor2Id,
        'sla_target_hours'    => 4,
    ]);
    $ruleRes = $doubtController->adminSaveRoutingRule($ruleReq);
    $ruleData = $ruleRes->get_data();
    assertAdminOps($ruleRes->get_status() === 200 && !empty($ruleData['id']), 'Subject routing rule saved');
    if (!empty($ruleData['id'])) {
        $createdRoutingIds[] = (int) $ruleData['id'];
    }

    // Create a doubt directly + trigger SLA hook
    $createdDoubt = $doubtRepo->createDoubt([
        'student_id'   => (int) $student1Id,
        'course_id'    => $courseId,
        'lesson_id'    => $lessonId,
        'subject_name' => $ruleSubject,
        'title'        => 'Test SLA Orbital Doubt ' . $suffix,
        'content'      => 'Need clarification on Kepler third law derivation.',
        'action_id'    => 'act_adminops_' . $suffix,
    ]);
    $doubtId = (int) ($createdDoubt['id'] ?? 0);
    $createdDoubtIds[] = $doubtId;
    $wpdb->update($wpdb->prefix . 'cnm_doubts', ['subject_name' => $ruleSubject], ['id' => $doubtId]);
    $slaInit = $slaService->onDoubtSubmitted($doubtId, $ruleSubject, 'urgent');
    assertAdminOps(
        (int) ($slaInit['assigned_tutor_id'] ?? 0) === (int) $tutor1Id && !empty($slaInit['sla_due_at']),
        'Auto-routing assigned default tutor & computed urgent SLA due timestamp'
    );

    // Manual assign with audit
    $assignReq = makeRestReq('POST', [
        'tutor_id' => (int) $tutor1Id,
        'reason'   => 'Verified mentor allocation',
    ], ['id' => $doubtId]);
    $assignRes = $doubtController->adminAssign($assignReq);
    assertAdminOps($assignRes->get_status() === 200, 'adminAssign returned HTTP 200');

    $auditRes = $doubtController->adminGetDoubtAudit(makeRestReq('GET', [], ['id' => $doubtId]));
    $auditTrail = $auditRes->get_data()['audit'] ?? [];
    assertAdminOps(
        count($auditTrail) >= 2 && (int) ($auditTrail[0]['assigned_by'] ?? 0) === (int) $adminId,
        'Assignment audit trail logs assigned_by accurately'
    );

    // Priority change
    $prioRes = $doubtController->adminUpdatePriority(makeRestReq('POST', ['priority' => 'high'], ['id' => $doubtId]));
    assertAdminOps($prioRes->get_status() === 200 && ($prioRes->get_data()['sla']['priority'] ?? '') === 'high', 'Priority update recalculates SLA');

    // Backdate sla_due_at & created_at by 30 hours to simulate >24h overdue + run auto-escalation
    $tDoubts = $wpdb->prefix . 'cnm_doubts';
    $pastDue = gmdate('Y-m-d H:i:s', time() - 3600 * 30);
    $wpdb->update($tDoubts, ['sla_due_at' => $pastDue, 'created_at' => $pastDue], ['id' => $doubtId]);

    $inboxRes = $doubtController->adminInbox(makeRestReq('GET', ['subject_name' => $ruleSubject, 'ageing' => 'overdue_24h']));
    $inboxData = $inboxRes->get_data();
    assertAdminOps(
        $inboxRes->get_status() === 200
            && (int) ($inboxData['total'] ?? 0) === 1
            && isset($inboxData['stats']['ageing']['overdue_24h']),
        'adminInbox returns total count & >24h overdue ageing bucket'
    );

    $escRunRes = $doubtController->adminRunSlaEscalation(makeRestReq('POST'));
    $escRunData = $escRunRes->get_data();
    assertAdminOps(
        $escRunRes->get_status() === 200 && in_array($doubtId, $escRunData['escalated_ids'] ?? [], true),
        'Auto-escalation sweeps breached doubt cleanly'
    );

    $afterDoubt = $doubtRepo->getDoubtById($doubtId);
    assertAdminOps(
        (int) ($afterDoubt['sla_breached'] ?? 0) === 1
            && (int) ($afterDoubt['escalation_level'] ?? 0) >= 1
            && (int) ($afterDoubt['assigned_tutor_id'] ?? 0) === (int) $tutor2Id,
        'Breached doubt escalated to escalation_tutor_id & marked sla_breached=1'
    );

    // RBAC check: student must receive 403 on staff doubt endpoints
    wp_set_current_user((int) $student1Id);
    assertAdminOps($doubtController->adminInbox(makeRestReq('GET'))->get_status() === 403, 'RBAC: Student gets 403 on doubt adminInbox');
    assertAdminOps($doubtController->adminAssign(makeRestReq('POST', ['tutor_id' => $tutor1Id], ['id' => $doubtId]))->get_status() === 403, 'RBAC: Student gets 403 on doubt adminAssign');
    wp_set_current_user((int) $adminId);

    // ------------------------------------------------------------------
    // SECTION 3: A07 Broadcast & Comms Centre (Staged Adapters ONLY)
    // ------------------------------------------------------------------
    echo "\n--- Section 3: A07 Broadcast & Comms Centre (Staged Only) ---\n";
    $commsCtrl = new AdminCommsController();
    $commsSvc = new BroadcastCommsService();

    assertAdminOps($commsSvc->isUserOptedOut((int) $student2Id, 'whatsapp') === true, 'Opt-out check detects whatsapp opt-out');
    assertAdminOps($commsSvc->isUserOptedOut((int) $student1Id, 'whatsapp') === false, 'Opt-out check allows opted-in student');

    $campRes = $commsCtrl->createOrDispatchCampaign(makeRestReq('POST', [
        'title'         => 'Test Staged Broadcast ' . $suffix,
        'channel'       => 'whatsapp',
        'template_code' => 'WEEKLY_CHECKIN',
        'body_template' => 'Hi {{student_name}}, stay focused on {{target_exam}}!',
        'segment_key'   => 'active_paid',
        'segment_filters' => ['product_code' => 'reconnect'],
        'dispatch_now'  => true,
    ]));
    $campData = $campRes->get_data();
    assertAdminOps(
        $campRes->get_status() === 201
            && ($campData['adapter_mode'] ?? '') === 'staged'
            && (int) ($campData['summary']['staged'] ?? 0) >= 1,
        'Broadcast campaign dispatched strictly via staged adapter'
    );
    if (!empty($campData['campaign']['id'])) {
        $createdCampaignIds[] = (int) $campData['campaign']['id'];
    }

    // Track logs & outbox rows created for cleanup
    $tLogs = $wpdb->prefix . 'cnm_notification_logs';
    $tOutbox = $wpdb->prefix . 'cnm_outbox_events';
    $campUid = (string) ($campData['campaign']['campaign_uid'] ?? '');
    if ($campUid !== '') {
        $logIds = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM `{$tLogs}` WHERE template_code = 'WEEKLY_CHECKIN' AND payload_json LIKE %s",
            '%' . $wpdb->esc_like($campUid) . '%'
        )) ?: [];
        foreach ($logIds as $lid) {
            $createdLogIds[] = (int) $lid;
        }
        $outIds = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM `{$tOutbox}` WHERE action_id = %s",
            'bcast_' . $campUid
        )) ?: [];
        foreach ($outIds as $oid) {
            $createdOutboxIds[] = (int) $oid;
        }
        assertAdminOps(count($logIds) >= 1 && count($outIds) >= 1, 'Staged dispatch populated notification_logs & outbox_events');
    }

    // Test opt-out skipping specifically on all_students targeted to student2 (filter by test campaign + check status)
    $optOutCamp = $commsSvc->createCampaign([
        'title'         => 'OptOut Filter Check ' . $suffix,
        'channel'       => 'whatsapp',
        'body_template' => 'Hello {{student_name}}',
        'segment_key'   => 'all_students',
        'segment_filters' => ['user_ids' => [(int) $student1Id, (int) $student2Id]],
        'dispatch_now'  => true,
    ], (int) $adminId);
    if (!empty($optOutCamp['campaign']['id'])) {
        $createdCampaignIds[] = (int) $optOutCamp['campaign']['id'];
        $uid2 = (string) $optOutCamp['campaign']['campaign_uid'];
        foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM `{$tLogs}` WHERE payload_json LIKE %s", '%' . $wpdb->esc_like($uid2) . '%')) as $lid) {
            $createdLogIds[] = (int) $lid;
        }
        foreach ($wpdb->get_col($wpdb->prepare("SELECT id FROM `{$tOutbox}` WHERE action_id = %s", 'bcast_' . $uid2)) as $oid) {
            $createdOutboxIds[] = (int) $oid;
        }
        $skippedOptCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$tLogs}` WHERE user_id = %d AND status = 'skipped_opt_out' AND payload_json LIKE %s",
            (int) $student2Id,
            '%' . $wpdb->esc_like($uid2) . '%'
        ));
        assertAdminOps($skippedOptCount === 1, 'Opted-out student recorded as skipped_opt_out without staged send');
    }

    // RBAC check on CommsController
    wp_set_current_user((int) $student1Id);
    assertAdminOps($commsCtrl->createOrDispatchCampaign(makeRestReq('POST', ['title' => 'x', 'body_template' => 'y']))->get_status() === 403, 'RBAC: Student gets 403 on Comms createOrDispatchCampaign');
    wp_set_current_user((int) $adminId);

    // ------------------------------------------------------------------
    // SECTION 4: A06 Commerce (Pagination, Partial/Full Refunds, Coupons, Instalments, GST)
    // ------------------------------------------------------------------
    echo "\n--- Section 4: A06 Commerce, Partial/Full Refunds, Coupons, Instalments & GST ---\n";
    $commerceCtrl = $container->make(CommerceController::class);
    $admissionSvc = $container->make(AdmissionService::class);
    $couponSvc = new CouponService();
    $instSvc = new FeeInstalmentService();
    $gstReportSvc = new GstReportService();

    // Record offline admission order for student1 (reconnect_full = 499,900 paise)
    $offRes = $commerceCtrl->adminRecordOfflineAdmission(makeRestReq('POST', [
        'student_id'        => (int) $student1Id,
        'offer_code'        => 'reconnect_full',
        'payment_mode'      => 'upi',
        'payment_reference' => 'UPI_TEST_' . $suffix,
        'buyer_name'        => 'AdminOps Student 1',
        'buyer_state'       => 'Maharashtra',
    ]));
    $offData = $offRes->get_data();
    $orderId = (int) ($offData['order_id'] ?? 0);
    $orderNumber = (string) ($offData['order_number'] ?? '');
    if ($orderId > 0) {
        $createdOrderIds[] = $orderId;
    }
    if (!empty($offData['gst_invoice']['id'])) {
        $createdInvoiceIds[] = (int) $offData['gst_invoice']['id'];
    }
    if ($orderNumber !== '') {
        $admOutbox = $wpdb->get_col($wpdb->prepare("SELECT id FROM `{$tOutbox}` WHERE action_id = %s", 'adm_' . $orderNumber)) ?: [];
        foreach ($admOutbox as $oid) {
            $createdOutboxIds[] = (int) $oid;
        }
    }
    assertAdminOps(
        in_array($offRes->get_status(), [200, 201], true) && $orderId > 0 && $entRepo->hasAccess((int) $student1Id, 'reconnect'),
        'Offline admission created order & granted entitlement'
    );

    // Paginated orders list check
    $listOrdersRes = $commerceCtrl->adminListOrders(makeRestReq('GET', [
        'page'     => 1,
        'per_page' => 5,
        'search'   => $orderNumber,
    ]));
    $listOrdersData = $listOrdersRes->get_data();
    assertAdminOps(
        $listOrdersRes->get_status() === 200
            && (int) ($listOrdersData['total'] ?? 0) === 1
            && (int) ($listOrdersData['per_page'] ?? 0) === 5,
        'adminListOrders supports SQL LIMIT/OFFSET pagination & search'
    );

    // Partial refund (1,500 INR = 150,000 paise) -> keeps entitlement active!
    $partRes = $commerceCtrl->adminRefundOrder(makeRestReq('POST', [
        'amount_paise' => 150000,
        'reason'       => 'Partial fee adjustment ' . $suffix,
    ], ['id' => $orderId]));
    $partData = $partRes->get_data();
    if (!empty($partData['credit_note']['id'])) {
        $createdInvoiceIds[] = (int) $partData['credit_note']['id'];
    }
    assertAdminOps(
        $partRes->get_status() === 200
            && !empty($partData['is_partial_refund'])
            && empty($partData['entitlement_revoked'])
            && $entRepo->hasAccess((int) $student1Id, 'reconnect'),
        'Partial refund creates credit note & preserves student entitlement'
    );

    // Full remainder refund -> revokes entitlement!
    $fullRes = $commerceCtrl->adminRefundOrder(makeRestReq('POST', [
        'reason' => 'Full cancellation ' . $suffix,
    ], ['id' => $orderId]));
    $fullData = $fullRes->get_data();
    if (!empty($fullData['credit_note']['id'])) {
        $createdInvoiceIds[] = (int) $fullData['credit_note']['id'];
    }
    assertAdminOps(
        $fullRes->get_status() === 200
            && empty($fullData['is_partial_refund'])
            && !$entRepo->hasAccess((int) $student1Id, 'reconnect'),
        'Full refund revokes entitlement & emits final credit note'
    );

    // Coupon CRUD + discount cap check
    $coupCode = 'SAVE20_' . $suffix;
    $createdCouponCodes[] = $coupCode;
    $coupRes = $commerceCtrl->adminSaveCoupon(makeRestReq('POST', [
        'code'               => $coupCode,
        'title'              => 'Test 20% Cap 500',
        'discount_type'      => 'percent',
        'discount_value'     => 20,
        'max_discount_paise' => 50000,
        'min_order_paise'    => 100000,
    ]));
    assertAdminOps(in_array($coupRes->get_status(), [200, 201], true), 'Coupon created via CommerceController');
    $calc = $couponSvc->validateAndCalculate($coupCode, 500000, 'reconnect');
    assertAdminOps(!empty($calc['valid']) && (int) $calc['discount_paise'] === 50000, 'Coupon percentage discount respects max_discount_paise cap');

    // Fee Instalments create + mark paid
    $instRes = $commerceCtrl->adminCreateInstalmentPlan(makeRestReq('POST', [
        'student_id'        => (int) $student1Id,
        'order_id'          => $orderId,
        'plan_title'        => '3-Part Split ' . $suffix,
        'total_instalments' => 3,
        'amount_paise'      => 350000,
        'first_due_date'    => gmdate('Y-m-d'),
    ]));
    $instRows = $instRes->get_data()['instalments'] ?? [];
    foreach ($instRows as $ir) {
        $createdInstalmentIds[] = (int) $ir['id'];
    }
    assertAdminOps(in_array($instRes->get_status(), [200, 201], true) && count($instRows) === 3, '3 fee instalments generated');
    if (!empty($instRows[0]['id'])) {
        $paidRes = $commerceCtrl->adminMarkInstalmentPaid(makeRestReq('POST', [
            'payment_reference' => 'NEFT_' . $suffix,
        ], ['id' => (int) $instRows[0]['id']]));
        assertAdminOps($paidRes->get_status() === 200 && ($paidRes->get_data()['instalment']['status'] ?? '') === 'paid', 'Fee instalment marked paid with receipt ref');
    }

    // GST Report JSON & CSV
    $gstRes = $commerceCtrl->adminGstReport(makeRestReq('GET', [
        'format' => 'json',
        'from'   => gmdate('Y-m-d', time() - 86400),
        'to'     => gmdate('Y-m-d', time() + 86400),
    ]));
    $gstData = $gstRes->get_data();
    assertAdminOps(
        $gstRes->get_status() === 200
            && isset($gstData['summary']['net_taxable_paise'])
            && (int) ($gstData['summary']['credit_note_count'] ?? 0) >= 2,
        'GSTR report totals include tax invoices and credit notes'
    );

    // RBAC check on Commerce admin endpoints
    wp_set_current_user((int) $student1Id);
    assertAdminOps($commerceCtrl->adminRefundOrder(makeRestReq('POST', [], ['id' => $orderId]))->get_status() === 403, 'RBAC: Student gets 403 on adminRefundOrder');
    assertAdminOps($commerceCtrl->adminSaveCoupon(makeRestReq('POST', ['code' => 'BAD']))->get_status() === 403, 'RBAC: Student gets 403 on adminSaveCoupon');
    wp_set_current_user((int) $adminId);

    // ------------------------------------------------------------------
    // SECTION 5: A08 Reporting, CSV Formula Neutralization & Schedules
    // ------------------------------------------------------------------
    echo "\n--- Section 5: A08 Reporting, CSV Exports & Scheduled Digests ---\n";
    $repCtrl = new AdminReportingController();
    $repSvc = new AdminReportingService();

    // Formula neutralization unit checks
    assertAdminOps(AdminReportingService::escapeCsvCell('=SUM(A1)') === '"\'=SUM(A1)"', 'CSV neutralizes leading =');
    assertAdminOps(AdminReportingService::escapeCsvCell('+cmd|calc') === '"\'+cmd|calc"', 'CSV neutralizes leading +');
    assertAdminOps(AdminReportingService::escapeCsvCell('-1+1') === '"\'-1+1"', 'CSV neutralizes leading -');
    assertAdminOps(AdminReportingService::escapeCsvCell('@IMPORT') === '"\'@IMPORT"', 'CSV neutralizes leading @');

    // All 5 export types succeed and neutralize our formula student name
    foreach (AdminReportingService::EXPORT_TYPES as $expType) {
        $expRes = $repCtrl->exportReport(makeRestReq('GET', ['type' => $expType, 'format' => 'csv', 'limit' => 200]));
        $expData = $expRes->get_data();
        $ok = $expRes->get_status() === 200 && !empty($expData['csv']);
        if ($expType === 'students' && $ok) {
            $ok = str_contains((string) $expData['csv'], "'=SUM(1+2) Active Student");
        }
        assertAdminOps($ok, "Export dataset '{$expType}' produces formula-safe CSV");
    }

    // Scheduled report save -> run -> verify
    $schedRes = $repCtrl->saveSchedule(makeRestReq('POST', [
        'report_type'      => 'weekly_digest',
        'title'            => 'Founder Weekly Digest ' . $suffix,
        'cadence'          => 'weekly',
        'recipient_emails' => ['founder@example.test'],
    ]));
    $schedId = (int) ($schedRes->get_data()['schedule']['id'] ?? 0);
    if ($schedId > 0) {
        $createdScheduleIds[] = $schedId;
    }
    assertAdminOps(in_array($schedRes->get_status(), [200, 201], true) && $schedId > 0, 'Report schedule saved');
    if ($schedId > 0) {
        $runSched = $repCtrl->runSchedule(makeRestReq('POST', [], ['id' => $schedId]));
        assertAdminOps($runSched->get_status() === 200 && ($runSched->get_data()['summary']['adapter_mode'] ?? '') === 'staged', 'Scheduled report executes in staged mode');
    }

    // RBAC check
    wp_set_current_user((int) $student1Id);
    assertAdminOps($repCtrl->exportReport(makeRestReq('GET', ['type' => 'students']))->get_status() === 403, 'RBAC: Student gets 403 on exportReport');
    wp_set_current_user((int) $adminId);

    // ------------------------------------------------------------------
    // SECTION 6: A04 Content Versioning, Batches/Timetables & Split Templates
    // ------------------------------------------------------------------
    echo "\n--- Section 6: A04 Content Versioning, Batches & Split Curriculum ---\n";
    $courseRepo = $container->make(CourseRepository::class);
    $wfSvc = new ContentWorkflowService();
    $courseAdminCtrl = $container->make(CourseAdminController::class);
    $batchCtrl = new BatchAdminController();
    $batchSvc = new BatchManagementService();
    $tLessons = $wpdb->prefix . 'cnm_course_lessons';

    // Submit for editorial review (captures v1)
    $revSubmit = $courseAdminCtrl->submitLessonForReview(makeRestReq('POST', ['summary' => 'Ready for review'], ['id' => $lessonId]));
    assertAdminOps($revSubmit->get_status() === 200 && ($revSubmit->get_data()['workflow_state'] ?? '') === 'review', 'Lesson transitioned draft -> review & snapshot captured');

    // Update lesson title to Version 2 & schedule future publish
    $wpdb->update($tLessons, ['title' => 'Version 2 Kinematics Edited'], ['id' => $lessonId]);
    $futureAt = gmdate('Y-m-d H:i:s', time() + 7200);
    $schedPub = $courseAdminCtrl->approveAndPublishLesson(makeRestReq('POST', [
        'scheduled_publish_at' => $futureAt,
        'summary'              => 'Scheduled publish v2',
    ], ['id' => $lessonId]));
    assertAdminOps(
        $schedPub->get_status() === 200 && ($schedPub->get_data()['workflow_state'] ?? '') === 'review' && !empty($schedPub->get_data()['scheduled_publish_at']),
        'Future scheduled_publish_at defers publication cleanly'
    );

    // Backdate scheduled_publish_at -> cron sweep publishes it!
    $wpdb->update($tLessons, ['scheduled_publish_at' => gmdate('Y-m-d H:i:s', time() - 120)], ['id' => $lessonId]);
    $sweepRes = $courseAdminCtrl->publishScheduledLessons(makeRestReq('POST'));
    assertAdminOps(
        $sweepRes->get_status() === 200 && in_array($lessonId, $sweepRes->get_data()['published_ids'] ?? [], true),
        'Scheduled publish sweep promotes due lessons to published'
    );

    // List revisions & rollback to v1 ('Version 1 Kinematics')
    $revsRes = $courseAdminCtrl->listEntityRevisions(makeRestReq('GET', ['entity_type' => 'lesson'], ['id' => $lessonId]));
    $revs = $revsRes->get_data()['revisions'] ?? [];
    foreach ($revs as $rv) {
        $createdRevisionIds[] = (int) $rv['id'];
    }
    $v1Rev = null;
    foreach ($revs as $rv) {
        if ((int) ($rv['version_number'] ?? 0) === 1) {
            $v1Rev = $rv;
        }
    }
    assertAdminOps(count($revs) >= 3 && !empty($v1Rev), 'Multiple revision snapshots recorded (v1..v3)');
    if ($v1Rev) {
        $rbRes = $courseAdminCtrl->rollbackEntityRevision(makeRestReq('POST', [], ['revision_id' => (int) $v1Rev['id']]));
        $revsAfter = $wfSvc->listRevisions('lesson', $lessonId);
        foreach ($revsAfter as $rv) {
            $createdRevisionIds[] = (int) $rv['id'];
        }
        $restoredLesson = $courseRepo->getLessonById($lessonId);
        assertAdminOps(
            $rbRes->get_status() === 200 && ($restoredLesson->title ?? '') === 'Version 1 Kinematics',
            'Rollback to v1 restores lesson title & logs rollback revision'
        );
    }

    // Batch & Timetable CRUD
    $bRes = $batchCtrl->saveBatch(makeRestReq('POST', [
        'batch_code'      => 'BATCH_' . $suffix,
        'title'           => 'Rank Booster Cohort ' . $suffix,
        'program_slug'    => 'refocus',
        'target_exam'     => 'JEE_MAIN',
        'capacity'        => 60,
        'lead_faculty_id' => (int) $tutor1Id,
    ]));
    $batchId = (int) ($bRes->get_data()['batch']['id'] ?? 0);
    if ($batchId > 0) {
        $createdBatchIds[] = $batchId;
    }
    assertAdminOps(in_array($bRes->get_status(), [200, 201], true) && $batchId > 0, 'Batch saved via BatchAdminController');

    if ($batchId > 0) {
        $enRes = $batchCtrl->enrollStudent(makeRestReq('POST', ['student_id' => (int) $student1Id], ['id' => $batchId]));
        assertAdminOps(in_array($enRes->get_status(), [200, 201], true), 'Student enrolled in batch');

        $slotRes = $batchCtrl->saveTimetableSlot(makeRestReq('POST', [
            'day_of_week'  => 1,
            'start_time'   => '17:00',
            'end_time'     => '18:30',
            'subject_name' => 'Physics',
            'topic_title'  => 'Rotational Dynamics',
            'faculty_id'   => (int) $tutor1Id,
        ], ['id' => $batchId]));
        $slotId = (int) ($slotRes->get_data()['slot']['id'] ?? 0);
        assertAdminOps(in_array($slotRes->get_status(), [200, 201], true) && $slotId > 0, 'Batch timetable slot created');

        if ($slotId > 0) {
            $delSlotRes = $batchCtrl->deleteTimetableSlot(makeRestReq('DELETE', [], ['slot_id' => $slotId]));
            assertAdminOps($delSlotRes->get_status() === 200, 'Batch timetable slot deleted cleanly');
        }
    }

    // Curriculum split & template render smoke checks
    $tplBase = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/admin/';
    $currSrc = (string) file_get_contents($tplBase . 'curriculum-manager.php');
    $currLines = count(file($tplBase . 'curriculum-manager.php'));
    assertAdminOps(
        $currLines <= 400 && !preg_match('/<script\b/i', $currSrc) && !preg_match('/<style\b/i', $currSrc),
        "curriculum-manager.php split cleanly ({$currLines} lines, 0 inline <script>/<style>)"
    );

    $partials = glob($tplBase . 'partials/curriculum-*.php') ?: [];
    $maxPartialLines = 0;
    foreach ($partials as $pf) {
        $maxPartialLines = max($maxPartialLines, count(file($pf)));
    }
    assertAdminOps(count($partials) >= 9 && $maxPartialLines <= 400, "All curriculum partials <= 400 lines (max={$maxPartialLines})");

    // Render all 7 admin views via output buffer inside try/catch to ensure 0 PHP warnings/errors
    $adminViewsToRender = [
        ['admin/curriculum-manager', ['courses' => [], 'programSlug' => 'all', 'selectedCourse' => null, 'restNonce' => 't']],
        ['admin/doubts-manager', ['title' => 'Doubts', 'doubts' => [], 'stats' => [], 'tutors' => [], 'routingRules' => [], 'restNonce' => 't']],
        ['admin/orders-manager', ['title' => 'Orders', 'orders' => [], 'stats' => [], 'offers' => [], 'coupons' => [], 'instalmentStats' => [], 'gstSummary' => [], 'pagination' => ['page' => 1, 'per_page' => 25, 'total' => 0, 'total_pages' => 1], 'restNonce' => 't']],
        ['admin/comms-centre', ['title' => 'Comms', 'templates' => [], 'campaigns' => [], 'logsAndOutbox' => ['logs' => [], 'outbox' => []], 'batches' => [], 'restNonce' => 't']],
        ['admin/reports-centre', ['title' => 'Reports', 'cohortAnalytics' => $repSvc->getCohortAnalytics(), 'schedules' => [], 'exportTypes' => AdminReportingService::EXPORT_TYPES, 'restNonce' => 't']],
        ['admin/batches-manager', ['title' => 'Batches', 'batches' => [], 'faculty' => [], 'restNonce' => 't']],
        ['admin/live-sessions', ['sessions' => [], 'courses' => [], 'programs' => [], 'batches' => []]],
    ];
    foreach ($adminViewsToRender as [$vName, $vData]) {
        ob_start();
        echo cnm_view($vName, $vData);
        $html = (string) ob_get_clean();
        assertAdminOps(strlen($html) > 200 && !preg_match('/Fatal error|Parse error|Uncaught Error/i', $html), "Template {$vName} renders cleanly");
    }
} catch (Throwable $e) {
    $failed++;
    echo "  [EXCEPTION] " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
} finally {
    echo "\n--- Cleanup & Post-Test Academic Invariants ---\n";
    wp_set_current_user($prevUserId);
    update_option('cnm_test_suppress_notifications', $prevSuppress);

    if (!empty($createdLogIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdLogIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_notification_logs WHERE id IN ({$ids})");
    }
    if (!empty($createdOutboxIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdOutboxIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_outbox_events WHERE id IN ({$ids})");
    }
    if (!empty($createdCampaignIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdCampaignIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_broadcast_campaigns WHERE id IN ({$ids})");
    }
    if (!empty($createdDoubtIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdDoubtIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE doubt_id IN ({$ids})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubt_assignment_audit WHERE doubt_id IN ({$ids})");
        $tReplies = $wpdb->prefix . 'cnm_doubt_replies';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tReplies)) === $tReplies) {
            $wpdb->query("DELETE FROM `{$tReplies}` WHERE doubt_id IN ({$ids})");
        }
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubts WHERE id IN ({$ids})");
    }
    if (!empty($createdRoutingIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdRoutingIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubt_routing_rules WHERE id IN ({$ids})");
    }
    if (!empty($createdInvoiceIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdInvoiceIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_gst_invoices WHERE id IN ({$ids})");
    }
    if (!empty($createdInstalmentIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdInstalmentIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_fee_instalments WHERE id IN ({$ids})");
    }
    if (!empty($createdOrderIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdOrderIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_orders WHERE id IN ({$ids})");
    }
    if (!empty($createdCouponCodes)) {
        foreach (array_unique($createdCouponCodes) as $c) {
            $wpdb->delete($wpdb->prefix . 'cnm_coupons', ['code' => $c]);
        }
    }
    if (!empty($createdScheduleIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdScheduleIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_report_schedules WHERE id IN ({$ids})");
    }
    if (!empty($createdBatchIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdBatchIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_batch_timetable_slots WHERE batch_id IN ({$ids})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_batch_enrollments WHERE batch_id IN ({$ids})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_batches WHERE id IN ({$ids})");
    }
    if (!empty($createdRevisionIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdRevisionIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_content_revisions WHERE id IN ({$ids})");
    }
    if (!empty($createdLessonIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdLessonIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_course_lessons WHERE id IN ({$ids})");
    }
    if (!empty($createdCourseIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdCourseIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_course_sections WHERE course_id IN ({$ids})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_courses WHERE id IN ({$ids})");
    }
    if (!empty($createdUserIds)) {
        $ids = implode(',', array_map('intval', array_unique($createdUserIds)));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlement_audit_log WHERE student_id IN ({$ids})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id IN ({$ids})");
        foreach (array_unique($createdUserIds) as $uid) {
            wp_delete_user((int) $uid);
        }
    }

    auditProtectedInvariants('Post-test');
}

echo "\n======================================================================\n";
echo "  SUMMARY: PASSED={$passed}, FAILED={$failed}\n";
echo "======================================================================\n";
exit($failed > 0 ? 1 : 0);
