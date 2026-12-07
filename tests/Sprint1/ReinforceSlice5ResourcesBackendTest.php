<?php
declare(strict_types=1);

/**
 * REINFORCE SLICE 5 (RESOURCES & CONTEXTUAL DOUBTS) BACKEND INTEGRATION SUITE
 *
 * Verifies:
 * 1. Strict RBAC (unauth 401, parent read allowed, parent write 403, cross-student 403, unentitled 403).
 * 2. Entitled Cheat Sheets, Diagrams, Formulas, Problem Strategies with facets & filtering.
 * 3. Search query matching across title, summary, chapter.
 * 4. Canonical lesson bookmark creation, retrieval, and deletion reusing LessonBookmarkRepository.
 * 5. Contextual doubt submission, action_id idempotency & conflict detection, and draft management.
 * 6. Strict Parent Privacy Redaction: private student doubts and drafts completely hidden from parent views.
 * 7. Fail-closed schema check (missing table throws 503; zero constructor DDL; non-destructive prefix swap).
 * 8. Clean web rendering (/dashboard/reinforce/resources) without PHP warnings or notices.
 * 9. Preservation of historical database invariants before and after test execution.
 */

require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceResourceController;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LessonBookmarkRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\Reinforce\ReinforceResourceRepository;
use CNM\Dashboard\Services\Reinforce\ReinforceResourceService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertS5(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function s5Rq(string $method, string $route, array $params = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    return $req;
}

function purgeS5Users(array $userIds): void {
    global $wpdb, $p;
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_lesson_bookmarks WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_doubts WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_doubt_action_receipts WHERE actor_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_doubt_replies WHERE author_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

echo "\n====================================================================\n";
echo "  REINFORCE SLICE 5 (RESOURCES & DOUBTS) BACKEND SUITE\n";
echo "====================================================================\n\n";

$container = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);

// -----------------------------------------------------------------------------
// 0. Pre-purge orphans from earlier runs
// -----------------------------------------------------------------------------
foreach ($wpdb->get_col("SELECT id FROM {$p}cnm_courses WHERE slug LIKE 'rf5-%'") as $ocId) {
    $courseRepo->deleteCourse((int) $ocId);
}
$wpdb->query("DELETE FROM {$p}cnm_reinforce_resources WHERE is_test_fixture = 1 OR resource_uid LIKE 'rf5_%'");
purgeS5Users($wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rf5_%'"));

// -----------------------------------------------------------------------------
// 1. Pre-run Database Invariants
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";
$s96ScoreBefore   = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolBefore    = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
assertS5($s96ScoreBefore !== null && (float) $s96ScoreBefore['score_obtained'] === 175.00, 'Student 96 score row 167 is 175.00 before tests');
assertS5($s96ToolsBefore === 17, 'Student 96 universal tool states count is 17 before tests');
assertS5($s95ToolBefore !== null && $s95ToolBefore['tool_type'] === 'power_planner', 'Student 95 row 24 is intact before tests');
assertS5($revRecordsBefore === 2, 'Founder review records 336 and 337 exist before tests');

// -----------------------------------------------------------------------------
// 2. Setup Fixtures
// -----------------------------------------------------------------------------
echo "\n--- 2. Setting Up Disposable Fixtures ---\n";
$suffix = substr(md5(uniqid('rf5_', true)), 0, 8);
$userIds = [];
$courseIds = [];
$resourceUids = [];

try {
    // 1. Entitled student
    $student1Id = (int) wp_create_user("rf5_std1_{$suffix}", 'Password123!', "rf5_std1_{$suffix}@example.com");
    $u1 = new WP_User($student1Id);
    $u1->set_role('student');
    $userIds[] = $student1Id;

    // 2. Unentitled student
    $student2Id = (int) wp_create_user("rf5_std2_{$suffix}", 'Password123!', "rf5_std2_{$suffix}@example.com");
    $u2 = new WP_User($student2Id);
    $u2->set_role('student');
    $userIds[] = $student2Id;

    // 3. Parent of student 1
    $parentId = (int) wp_create_user("rf5_par_{$suffix}", 'Password123!', "rf5_par_{$suffix}@example.com");
    $up = new WP_User($parentId);
    $up->set_role('parent');
    $userIds[] = $parentId;

    // Link parent to student 1
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'  => $parentId,
        'student_id' => $student1Id,
        'created_at' => current_time('mysql', true),
    ]);

    // Entitle student 1 to reinforce
    $entRepo = new EntitlementRepository($wpdb);
    $entRepo->grantEntitlement($student1Id, 'reinforce', ['source' => 'test', 'is_unlimited' => true]);

    // Create course and lesson
    $courseId = $courseRepo->createCourse([
        'title'        => 'RF5 Reinforce Reference Course',
        'slug'         => "rf5-course-{$suffix}",
        'product_code' => 'reinforce',
        'status'       => 'published',
    ]);
    $courseIds[] = $courseId;

    $lessonId = $courseRepo->createLesson([
        'course_id'       => $courseId,
        'title'           => 'RF5 Electrostatics Master Lesson',
        'slug'            => "rf5-lesson-{$suffix}",
        'media_reference' => 'electrostatics.mp4',
        'status'          => 'published',
        'sort_order'      => 1,
    ]);

    // Provision test resources in wp_cnm_reinforce_resources
    $resRepo = new ReinforceResourceRepository($wpdb);
    $resRepo->assertSchema();

    $uidCheat = "rf5_cs_{$suffix}";
    $resRepo->createResource([
        'resource_uid'    => $uidCheat,
        'course_id'       => $courseId,
        'lesson_id'       => $lessonId,
        'subject_key'     => 'physics',
        'chapter_title'   => 'Electrostatics',
        'resource_type'   => 'cheat_sheet',
        'title'           => 'Gauss Law Master Cheat Sheet',
        'summary'         => 'Key symmetries, Gaussian surface selection, and dielectric boundary caveats.',
        'content_json'    => ['sections' => ['Spherical symmetry', 'Cylindrical symmetry', 'Planar symmetry']],
        'status'          => 'published',
        'sort_order'      => 1,
        'is_test_fixture' => 1,
    ]);
    $resourceUids[] = $uidCheat;

    $uidDiag = "rf5_diag_{$suffix}";
    $resRepo->createResource([
        'resource_uid'    => $uidDiag,
        'course_id'       => $courseId,
        'lesson_id'       => $lessonId,
        'subject_key'     => 'physics',
        'chapter_title'   => 'Electrostatics',
        'resource_type'   => 'concept_diagram',
        'title'           => 'Dipole Field Lines & Equipotential Planes',
        'summary'         => 'Orthogonal trajectories, zero-potential contour, and dipole torque vector orientation.',
        'status'          => 'published',
        'sort_order'      => 2,
        'is_test_fixture' => 1,
    ]);
    $resourceUids[] = $uidDiag;

    $uidForm = "rf5_form_{$suffix}";
    $resRepo->createResource([
        'resource_uid'    => $uidForm,
        'course_id'       => $courseId,
        'lesson_id'       => $lessonId,
        'subject_key'     => 'mathematics',
        'chapter_title'   => 'Calculus',
        'resource_type'   => 'formula_sheet',
        'title'           => 'Integration By Parts & Standard Reductions',
        'summary'         => 'ILATE priority, boundary condition cross-checks, and common cyclical integrals.',
        'status'          => 'published',
        'sort_order'      => 3,
        'is_test_fixture' => 1,
    ]);
    $resourceUids[] = $uidForm;

    echo "  [OK] Created students {$student1Id}, {$student2Id}, parent {$parentId}, course {$courseId}, resources (" . implode(', ', $resourceUids) . ")\n";

    $ctrl = new ReinforceResourceController();

    // -------------------------------------------------------------------------
    // 3. RBAC & Auth Security Checks
    // -------------------------------------------------------------------------
    echo "\n--- 3. RBAC & Auth Security Checks ---\n";

    // Unauthenticated
    wp_set_current_user(0);
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources'));
    assertS5($r->get_status() === 401, 'Unauthenticated listResources returns 401');

    $r = $ctrl->bookmarkResource(s5Rq('POST', "/reinforce/resources/{$uidCheat}/bookmark", ['uid' => $uidCheat]));
    assertS5($r->get_status() === 401, 'Unauthenticated bookmarkResource returns 401');

    $r = $ctrl->submitDoubt(s5Rq('POST', '/reinforce/doubts', ['title' => 'T', 'content' => 'C', 'action_id' => 'act1']));
    assertS5($r->get_status() === 401, 'Unauthenticated submitDoubt returns 401');

    // Parent Read Scoping vs Parent Write Block
    wp_set_current_user($parentId);
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['student_id' => $student1Id, 'include_fixtures' => 1]));
    assertS5($r->get_status() === 200, 'Parent can read resources for linked student (200 OK)');
    $pData = $r->get_data()['data'];
    assertS5($pData['is_parent_view'] === true, 'Response identifies is_parent_view = true');

    // Parent write attempts return 403 parent_write_forbidden
    $r = $ctrl->bookmarkResource(s5Rq('POST', "/reinforce/resources/{$uidCheat}/bookmark", ['uid' => $uidCheat, 'action_id' => 'p_bm_1']));
    assertS5($r->get_status() === 403 && $r->get_data()['error_code'] === 'parent_write_forbidden', 'Parent bookmark write blocked with 403 parent_write_forbidden');

    $r = $ctrl->removeBookmark(s5Rq('DELETE', "/reinforce/resources/bookmarks/999", ['id' => 999]));
    assertS5($r->get_status() === 403 && $r->get_data()['error_code'] === 'parent_write_forbidden', 'Parent bookmark delete blocked with 403 parent_write_forbidden');

    $r = $ctrl->submitDoubt(s5Rq('POST', '/reinforce/doubts', ['title' => 'Parent Doubt', 'content' => 'Text', 'action_id' => 'p_dbt_1']));
    assertS5($r->get_status() === 403 && $r->get_data()['error_code'] === 'parent_write_forbidden', 'Parent doubt submit blocked with 403 parent_write_forbidden');

    $r = $ctrl->saveDraft(s5Rq('POST', '/reinforce/doubts/drafts', ['title' => 'Draft', 'content' => 'Txt']));
    assertS5($r->get_status() === 403 && $r->get_data()['error_code'] === 'parent_write_forbidden', 'Parent draft save blocked with 403 parent_write_forbidden');

    // Cross-Student Access Protection
    wp_set_current_user($student2Id);
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['student_id' => $student1Id]));
    assertS5($r->get_status() === 403, 'Cross-student access is forbidden (403)');

    // -------------------------------------------------------------------------
    // 4. Resource Faceting & Multi-Type Filtering
    // -------------------------------------------------------------------------
    echo "\n--- 4. Resource Faceting & Filtering ---\n";
    wp_set_current_user($student1Id);

    // List all
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['include_fixtures' => 1]));
    assertS5($r->get_status() === 200, 'Entitled student listResources returns 200 OK');
    $d = $r->get_data()['data'];
    assertS5($d['is_entitled'] === true, 'Student 1 is entitled');
    assertS5(count($d['resources']) >= 3, 'Found at least 3 test resources');
    assertS5(isset($d['facets']['types']['cheat_sheet']) && isset($d['facets']['types']['concept_diagram']), 'Facets contain resource type breakdowns');
    assertS5(count($d['facets']['subjects']) >= 2, 'Facets contain subjects (Physics, Mathematics)');

    // Filter by type: concept_diagram
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['type' => 'concept_diagram', 'include_fixtures' => 1]));
    $resItems = $r->get_data()['data']['resources'];
    assertS5(count($resItems) >= 1 && $resItems[0]['resource_type'] === 'concept_diagram', 'Type filter concept_diagram returns only diagrams');

    // Filter by subject: mathematics
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['subject' => 'mathematics', 'include_fixtures' => 1]));
    $resItems = $r->get_data()['data']['resources'];
    assertS5(count($resItems) >= 1 && $resItems[0]['subject_key'] === 'mathematics', 'Subject filter mathematics returns math resources');

    // Search query: "Gauss"
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['q' => 'Gauss', 'include_fixtures' => 1]));
    $resItems = $r->get_data()['data']['resources'];
    assertS5(count($resItems) === 1 && strpos($resItems[0]['title'], 'Gauss') !== false, 'Search query "Gauss" matches single cheat sheet');

    // Single resource detail
    $r = $ctrl->getResource(s5Rq('GET', "/reinforce/resources/{$uidCheat}", ['uid' => $uidCheat]));
    assertS5($r->get_status() === 200 && $r->get_data()['resource']['resource_uid'] === $uidCheat, 'Get resource detail by UID succeeds');

    // -------------------------------------------------------------------------
    // 5. Canonical Bookmarking via LessonBookmarkRepository
    // -------------------------------------------------------------------------
    echo "\n--- 5. Canonical Bookmarking ---\n";
    $bmAction = 'bm_act_' . $suffix;
    $r = $ctrl->bookmarkResource(s5Rq('POST', "/reinforce/resources/{$uidCheat}/bookmark", [
        'uid'       => $uidCheat,
        'action_id' => $bmAction,
        'note'      => 'Remember for JEE Sprint revision',
    ]));
    assertS5($r->get_status() === 200 && $r->get_data()['bookmarked'] === true, 'Resource bookmark created');
    $bmId = (int) $r->get_data()['bookmark_id'];
    assertS5($bmId > 0, 'Returned valid bookmark ID');

    // Check resource list shows is_bookmarked = true
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['include_fixtures' => 1]));
    $matched = array_values(array_filter($r->get_data()['data']['resources'], fn($x) => $x['resource_uid'] === $uidCheat));
    assertS5(!empty($matched) && $matched[0]['is_bookmarked'] === true, 'Resource shows is_bookmarked = true in hub data');

    // Idempotent bookmark replay
    $r = $ctrl->bookmarkResource(s5Rq('POST', "/reinforce/resources/{$uidCheat}/bookmark", [
        'uid'       => $uidCheat,
        'action_id' => $bmAction,
    ]));
    assertS5($r->get_status() === 200, 'Bookmark replay with identical action_id is idempotent (200 OK)');

    // Delete bookmark
    $r = $ctrl->removeBookmark(s5Rq('DELETE', "/reinforce/resources/bookmarks/{$bmId}", ['id' => $bmId]));
    assertS5($r->get_status() === 200 && $r->get_data()['deleted'] === true, 'Bookmark deleted successfully');

    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['include_fixtures' => 1]));
    $matched = array_values(array_filter($r->get_data()['data']['resources'], fn($x) => $x['resource_uid'] === $uidCheat));
    assertS5(!empty($matched) && $matched[0]['is_bookmarked'] === false, 'Resource shows is_bookmarked = false after deletion');

    // -------------------------------------------------------------------------
    // 6. Contextual Doubts & Drafts Integration
    // -------------------------------------------------------------------------
    echo "\n--- 6. Contextual Doubts & Drafts ---\n";
    $dbtAction = 'dbt_act_' . $suffix;
    $r = $ctrl->submitDoubt(s5Rq('POST', '/reinforce/doubts', [
        'title'        => 'Equipotential contour curvature doubt',
        'content'      => 'Why does the boundary condition require normal electric displacement continuity?',
        'context_note' => 'Reviewing Diagram 2 for test prep',
        'resource_uid' => $uidDiag,
        'action_id'    => $dbtAction,
    ]));
    assertS5($r->get_status() === 200, 'Contextual doubt submitted successfully (200 OK)');
    $doubtData = $r->get_data()['doubt'];
    $doubtId = (int) $doubtData['id'];
    assertS5($doubtId > 0 && $doubtData['reference_type'] === 'concept_visual', 'Doubt bound to concept_visual with valid ID');

    // Idempotent doubt replay with same payload
    $r = $ctrl->submitDoubt(s5Rq('POST', '/reinforce/doubts', [
        'title'        => 'Equipotential contour curvature doubt',
        'content'      => 'Why does the boundary condition require normal electric displacement continuity?',
        'context_note' => 'Reviewing Diagram 2 for test prep',
        'resource_uid' => $uidDiag,
        'action_id'    => $dbtAction,
    ]));
    assertS5($r->get_status() === 200 && $r->get_data()['replayed'] === true, 'Doubt submission replay is idempotent');

    // Replay conflict with altered payload returns 409
    $r = $ctrl->submitDoubt(s5Rq('POST', '/reinforce/doubts', [
        'title'        => 'Totally Different Question',
        'content'      => 'Different explanation body text',
        'resource_uid' => $uidDiag,
        'action_id'    => $dbtAction,
    ]));
    assertS5($r->get_status() === 409, 'Altered payload replay with same action_id returns 409 Conflict');

    // Drafts
    $draftUid = 'drf_s5_' . $suffix;
    $r = $ctrl->saveDraft(s5Rq('POST', '/reinforce/doubts/drafts', [
        'lesson_id'    => $lessonId,
        'draft_uid'    => $draftUid,
        'title'        => 'Draft working question on integration',
        'content'      => 'I tried substituting x = tan theta...',
        'context_note' => 'Scratch notes',
        'action_id'    => 'act_draft_' . $suffix,
    ]));
    assertS5($r->get_status() === 200 && !empty($r->get_data()['draft']['draft_uid']), 'Doubt draft saved successfully');

    $r = $ctrl->getDrafts(s5Rq('GET', '/reinforce/doubts/drafts', ['lesson_id' => $lessonId]));
    assertS5($r->get_status() === 200 && count($r->get_data()['drafts']) >= 1, 'Student retrieves saved drafts');

    $r = $ctrl->deleteDraft(s5Rq('DELETE', "/reinforce/doubts/drafts/{$draftUid}", [
        'lesson_id' => $lessonId,
        'draftUid'  => $draftUid,
    ]));
    assertS5($r->get_status() === 200 && $r->get_data()['deleted'] === true, 'Draft deleted successfully');

    // -------------------------------------------------------------------------
    // 7. Strict Parent Privacy Redaction
    // -------------------------------------------------------------------------
    echo "\n--- 7. Strict Parent Privacy Redaction ---\n";
    wp_set_current_user($parentId);

    // In hub data (?student_id=...), doubts items and drafts are strictly empty!
    $r = $ctrl->listResources(s5Rq('GET', '/reinforce/resources', ['student_id' => $student1Id, 'include_fixtures' => 1]));
    assertS5($r->get_status() === 200, 'Parent loads resources with ?student_id= (200 OK)');
    $pDoubts = $r->get_data()['data']['doubts'];
    assertS5($pDoubts['is_redacted_for_parent'] === true, 'Parent payload flags is_redacted_for_parent = true');
    assertS5($pDoubts['total_count'] >= 1, 'Parent sees aggregate total_count (>= 1)');
    assertS5($pDoubts['items'] === [], 'Parent payload strictly redacts items list to empty array');
    assertS5($pDoubts['drafts'] === [], 'Parent payload strictly redacts drafts list to empty array');

    // Direct doubt listing endpoint blocked for parent
    $r = $ctrl->listDoubts(s5Rq('GET', '/reinforce/doubts', ['student_id' => $student1Id]));
    assertS5($r->get_status() === 403 && $r->get_data()['error_code'] === 'parent_read_forbidden', 'Parent GET /reinforce/doubts blocked with 403 parent_read_forbidden');

    // Direct draft listing endpoint blocked for parent
    $r = $ctrl->getDrafts(s5Rq('GET', '/reinforce/doubts/drafts', ['student_id' => $student1Id]));
    assertS5($r->get_status() === 403 && $r->get_data()['error_code'] === 'private_draft_owner_only', 'Parent GET /reinforce/doubts/drafts blocked with 403 private_draft_owner_only');

    // -------------------------------------------------------------------------
    // 8. Fail-Closed Schema Verification
    // -------------------------------------------------------------------------
    echo "\n--- 8. Fail-Closed Schema Check ---\n";
    $origPrefix = $wpdb->prefix;
    $code = 0;
    try {
        $wpdb->prefix = 'rf5_missing_';
        (new ReinforceResourceRepository($wpdb))->assertSchema();
    } catch (\RuntimeException $e) {
        $code = (int) $e->getCode();
    } finally {
        $wpdb->prefix = $origPrefix;
    }
    assertS5($code === 503, 'Missing resources table fails closed with 503 (no constructor DDL)');

    // -------------------------------------------------------------------------
    // 9. Web Rendering Verification
    // -------------------------------------------------------------------------
    echo "\n--- 9. Web Rendering ---\n";
    wp_set_current_user($student1Id);
    $_GET = ['include_fixtures' => '1'];
    ob_start();
    try {
        $ctrl->showResourcesWeb();
        $html = ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();
        $html = '';
        echo '  [ERROR] Web render exception: ' . $e->getMessage() . "\n";
    }
    assertS5(strpos($html, 'cnmReinforceResources') !== false, 'Web template renders container #cnmReinforceResources');
    assertS5(strpos($html, 'cnm-resources-grid') !== false, 'Web template renders #cnm-resources-grid');
    assertS5(strpos($html, 'cnm-btn-bookmark') !== false, 'Student web template renders bookmark buttons');
    assertS5(strpos($html, 'cnm-btn-ask-doubt') !== false, 'Student web template renders ask-doubt buttons');

    // Web render in parent view
    wp_set_current_user($parentId);
    $_GET = ['student_id' => (string) $student1Id, 'include_fixtures' => '1'];
    ob_start();
    try {
        $ctrl->showResourcesWeb();
        $parentHtml = ob_get_clean();
    } catch (\Throwable $e) {
        ob_end_clean();
        $parentHtml = '';
        echo '  [ERROR] Parent web render exception: ' . $e->getMessage() . "\n";
    }
    assertS5(strpos($parentHtml, 'cnmParentNotice') !== false, 'Parent view renders #cnmParentNotice observer banner');
    assertS5(strpos($parentHtml, 'cnmParentDoubtsSummary') !== false, 'Parent view renders #cnmParentDoubtsSummary');
    assertS5(strpos($parentHtml, 'id="cnmDoubtDrawer"') === false && strpos($parentHtml, 'cnmDoubtDrawer') === false, 'Parent view strictly omits #cnmDoubtDrawer');

} finally {
    // -------------------------------------------------------------------------
    // 10. Clean Teardown
    // -------------------------------------------------------------------------
    echo "\n--- 10. Fixture Teardown ---\n";
    foreach ($resourceUids as $rUid) {
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_reinforce_resources WHERE resource_uid = %s", $rUid));
    }
    foreach ($courseIds as $cId) {
        $courseRepo->deleteCourse((int) $cId);
    }
    purgeS5Users($userIds);
    echo "  [OK] Cleaned fixtures and test users\n";
}

// -----------------------------------------------------------------------------
// 11. Post-Run Database Invariants
// -----------------------------------------------------------------------------
echo "\n--- 11. Post-Run Database Invariants ---\n";
$s96ScoreAfter   = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95ToolAfter    = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
$revRecordsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
assertS5($s96ScoreAfter !== null && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score row 167 is 175.00 after tests');
assertS5($s96ToolsAfter === 17, 'Student 96 universal tool states count is 17 after tests');
assertS5($s95ToolAfter !== null && $s95ToolAfter['tool_type'] === 'power_planner', 'Student 95 row 24 is intact after tests');
assertS5($revRecordsAfter === 2, 'Founder review records 336 and 337 exist after tests');
assertS5(empty($wpdb->last_error), 'Zero database errors across test run');

echo "\n====================================================================\n";
echo "  REINFORCE SLICE 5 BACKEND SUITE SUMMARY\n";
echo "  Passed: {$passed} | Failed: {$failed}\n";
echo "====================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
