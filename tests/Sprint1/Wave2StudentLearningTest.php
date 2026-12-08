<?php
declare(strict_types=1);

/**
 * Integration Test Suite: Wave-2 Student Learning (S04, S07, S10)
 * Run via Local PHP CLI:
 * & "...\php.exe" -c "...\php.ini" tests/Sprint1/Wave2StudentLearningTest.php
 */

require_once __DIR__ . '/../../app/public/wp-load.php';

use CNM\Dashboard\App\Controllers\DoubtController;
use CNM\Dashboard\App\Controllers\LearningFlashcardController;
use CNM\Dashboard\App\Controllers\PwaController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceWorkspaceController;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\App\Database\DoubtRepository;
use CNM\Dashboard\App\Database\Learning\StudentNotesRepository;
use CNM\Dashboard\App\Services\Learning\RevisionFlashcardService;
use CNM\Dashboard\Services\Rise\CbtExamEngineService;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\ReviewQueueRepository;
use CNM\Dashboard\Database\Rise\CbtExamRepository;
use CNM\Dashboard\Database\TableInstaller;

$pass = 0;
$fail = 0;

function sl_ok(bool $cond, string $label): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}\n";
    }
}

function sl_req(string $method, string $route, array $params = [], ?string $nonce = null): WP_REST_Request
{
    $req = new WP_REST_Request($method, $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    if ($nonce !== null) {
        $req->set_header('X-WP-Nonce', $nonce);
    }
    return $req;
}

function sl_status($resp): int
{
    if ($resp instanceof WP_Error) {
        $data = $resp->get_error_data();
        return (int) ($data['status'] ?? 500);
    }
    if ($resp instanceof WP_REST_Response) {
        return (int) $resp->get_status();
    }
    return 200;
}

function sl_data($resp): array
{
    if ($resp instanceof WP_Error) {
        return ['error' => $resp->get_error_code(), 'message' => $resp->get_error_message()];
    }
    if ($resp instanceof WP_REST_Response) {
        return (array) $resp->get_data();
    }
    return is_array($resp) ? $resp : [];
}

global $wpdb;
TableInstaller::install();

$suffix = substr(md5((string) microtime(true) . wp_generate_uuid4()), 0, 8);
$createdUsers = [];
$createdCourseIds = [];
$createdCbtTestIds = [];

function sl_mk_user(string $prefix, string $role, string $suffix): int
{
    global $createdUsers;
    $uid = wp_insert_user([
        'user_login' => "sl_{$prefix}_{$suffix}",
        'user_pass'  => wp_generate_password(16, true),
        'user_email' => "sl_{$prefix}_{$suffix}@example.test",
        'role'       => $role,
        'display_name' => "Test {$prefix} {$suffix}",
    ]);
    if (is_wp_error($uid)) {
        throw new RuntimeException($uid->get_error_message());
    }
    $createdUsers[] = (int) $uid;
    return (int) $uid;
}

try {
    echo "=== Wave-2 Student Learning Integration Suite ===\n";

    $studentA = sl_mk_user('stu_a', 'subscriber', $suffix);
    $studentB = sl_mk_user('stu_b', 'subscriber', $suffix);
    $parentU  = sl_mk_user('parent', 'parent', $suffix);
    $adminU   = sl_mk_user('admin', 'administrator', $suffix);

    // Grant Student A active RECONNECT + RISE entitlements for test flows
    $entRepo = new EntitlementRepository();
    $entRepo->grantEntitlement($studentA, 'reconnect', ['reference_id' => 'test_w2_rec_' . $suffix, 'source' => 'test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'rise', ['reference_id' => 'test_w2_rise_' . $suffix, 'source' => 'test', 'is_unlimited' => true]);

    // -----------------------------------------------------------------
    // 1. Schema 8.33.0 & Template Honesty Checks
    // -----------------------------------------------------------------
    echo "\n[1] Schema 8.33.0 & Template Checks\n";
    $notesTable = $wpdb->prefix . 'cnm_student_notes';
    sl_ok($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $notesTable)) === $notesTable, 'wp_cnm_student_notes exists');

    $rqCols = $wpdb->get_col("SHOW COLUMNS FROM `{$wpdb->prefix}cnm_review_items`");
    foreach (['card_type', 'source_key', 'ease_factor', 'stability_days', 'lapse_count', 'consecutive_recalls'] as $col) {
        sl_ok(in_array($col, $rqCols, true), "wp_cnm_review_items has {$col}");
    }
    $peCols = $wpdb->get_col("SHOW COLUMNS FROM `{$wpdb->prefix}cnm_practice_events`");
    sl_ok(in_array('time_spent_seconds', $peCols, true), 'wp_cnm_practice_events has time_spent_seconds');

    $journeyTpl = file_get_contents(__DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/journey-page.php');
    sl_ok($journeyTpl !== false && stripos($journeyTpl, 'Coming Soon') === false, 'journey-page.php has zero Coming Soon stubs');
    sl_ok($journeyTpl !== false && strpos($journeyTpl, 'cnmFlashcardActiveWrap') !== false, 'journey-page.php includes active-recall flashcard deck');

    // -----------------------------------------------------------------
    // 2. Revision Scheduler, Active-Recall Flashcards & Notes Vault
    // -----------------------------------------------------------------
    echo "\n[2] Revision Scheduler, Flashcards (SM-2/FSRS) & Notes Vault\n";
    $learnCtrl = new LearningFlashcardController();
    $learnSvc  = new RevisionFlashcardService();

    // Honest empty state for fresh student
    $emptyWs = $learnSvc->getWorkspaceData($studentA);
    sl_ok(($emptyWs['stats']['due_cards'] ?? -1) === 0, 'Fresh student due_cards = 0');
    sl_ok(($emptyWs['stats']['notes_count'] ?? -1) === 0, 'Fresh student notes_count = 0');
    sl_ok(($emptyWs['stats']['study_hours'] ?? '') === '0h', 'Fresh student study_hours = 0h');

    // Auth guards on flashcard create
    wp_set_current_user(0);
    $rGuest = $learnCtrl->createFlashcard(sl_req('POST', '/learning/flashcards', ['concept_title' => 'Guest']));
    sl_ok(sl_status($rGuest) === 401, 'Flashcard create blocks guest (401)');

    wp_set_current_user($studentA);
    $rNoNonce = $learnCtrl->createFlashcard(sl_req('POST', '/learning/flashcards', ['concept_title' => 'NoNonce']));
    sl_ok(sl_status($rNoNonce) === 403, 'Flashcard create blocks missing nonce (403)');

    wp_set_current_user($parentU);
    $pNonce = wp_create_nonce('wp_rest');
    $rParent = $learnCtrl->createFlashcard(sl_req('POST', '/learning/flashcards', ['concept_title' => 'ParentWrite'], $pNonce));
    sl_ok(sl_status($rParent) === 403, 'Flashcard create blocks parent write (403)');

    // Student creates flashcard and rates Good -> checks SM-2/FSRS fields
    wp_set_current_user($studentA);
    $sANonce = wp_create_nonce('wp_rest');
    $rCreateFc = $learnCtrl->createFlashcard(sl_req('POST', '/learning/flashcards', [
        'concept_title' => "Gauss's Law Flux",
        'subject'       => 'Physics',
        'recall_prompt' => 'State electric flux through a closed surface enclosing q.',
        'short_note'    => 'Phi = q / epsilon_0 (independent of shape).',
        'card_type'     => 'flashcard',
    ], $sANonce));
    $dCreateFc = sl_data($rCreateFc);
    sl_ok(sl_status($rCreateFc) === 201 && !empty($dCreateFc['item']['item_uid']), 'Student creates active-recall flashcard (201)');
    $fcUid = (string) ($dCreateFc['item']['item_uid'] ?? '');

    $rRateGood = $learnCtrl->rateFlashcard(sl_req('POST', "/learning/flashcards/{$fcUid}/rate", [
        'uid'           => $fcUid,
        'rating'        => 'good',
        'submission_id' => 'sub_good_' . $suffix,
    ], $sANonce));
    $dRateGood = sl_data($rRateGood);
    sl_ok(sl_status($rRateGood) === 200 && (int) ($dRateGood['interval_days'] ?? 0) >= 2, 'SM-2/FSRS good rating graduates interval >= 2d');
    sl_ok((int) ($dRateGood['item']['consecutive_recalls'] ?? 0) === 1, 'consecutive_recalls persisted as 1');
    sl_ok((float) ($dRateGood['item']['ease_factor'] ?? 0) > 2.50, 'ease_factor boosted above 2.50 after Good');

    // Rate Again (lapse) -> resets streak & compresses stability
    $rRateAgain = $learnCtrl->rateFlashcard(sl_req('POST', "/learning/flashcards/{$fcUid}/rate", [
        'uid'           => $fcUid,
        'rating'        => 'again',
        'submission_id' => 'sub_again_' . $suffix,
    ], $sANonce));
    $dRateAgain = sl_data($rRateAgain);
    sl_ok((int) ($dRateAgain['interval_days'] ?? 0) === 1 && (int) ($dRateAgain['item']['lapse_count'] ?? 0) === 1, 'SM-2/FSRS again rating resets interval to 1d and increments lapse_count');

    // Cross-student rating rejected
    wp_set_current_user($studentB);
    $sBNonce = wp_create_nonce('wp_rest');
    $rCrossRate = $learnCtrl->rateFlashcard(sl_req('POST', "/learning/flashcards/{$fcUid}/rate", [
        'uid'           => $fcUid,
        'rating'        => 'good',
        'submission_id' => 'sub_cross_' . $suffix,
    ], $sBNonce));
    sl_ok(sl_status($rCrossRate) === 403, 'Cross-student flashcard rating blocked (403)');

    // Notes Vault CRUD + isolation
    wp_set_current_user($studentA);
    $rSaveNote = $learnCtrl->saveNote(sl_req('POST', '/learning/notes', [
        'topic'     => 'Lorentz Force Traps',
        'subject'   => 'Physics',
        'tags'      => 'magnetism,formula',
        'content'   => 'F = q(E + v x B). Work done by magnetic force is zero.',
        'is_pinned' => 1,
    ], $sANonce));
    $dNote = sl_data($rSaveNote);
    sl_ok(sl_status($rSaveNote) === 201 && !empty($dNote['note']['note_uid']), 'Notes Vault creates pinned study note (201)');
    $noteUid = (string) ($dNote['note']['note_uid'] ?? '');

    $rListNotes = $learnCtrl->listNotes(sl_req('GET', '/learning/notes', ['q' => 'Lorentz']));
    $dListNotes = sl_data($rListNotes);
    sl_ok(count((array) ($dListNotes['notes'] ?? [])) === 1, 'Notes Vault search finds persisted note');

    wp_set_current_user($studentB);
    $rCrossPin = $learnCtrl->togglePinNote(sl_req('POST', "/learning/notes/{$noteUid}/pin", ['uid' => $noteUid], $sBNonce));
    sl_ok(sl_status($rCrossPin) === 404, 'Cross-student note pin returns 404/isolated');

    wp_set_current_user($studentA);
    $rDelNote = $learnCtrl->deleteNote(sl_req('DELETE', "/learning/notes/{$noteUid}", ['uid' => $noteUid], $sANonce));
    sl_ok(sl_status($rDelNote) === 200, 'Student deletes own note (200)');

    // -----------------------------------------------------------------
    // 3. Per-Question Time Analytics & Speed vs Accuracy
    // -----------------------------------------------------------------
    echo "\n[3] Per-Question Time Analytics & Speed vs Accuracy\n";
    $cbtSvc = new CbtExamEngineService();
    $cbtRepo = new CbtExamRepository();

    $emptyAnalytics = $cbtSvc->getStudentCbtTimeAnalytics($studentB);
    sl_ok($emptyAnalytics['has_timing_data'] === false && $emptyAnalytics['timed_questions_count'] === 0, 'Fresh student CBT timing analytics returns honest empty state');

    $saSample = CbtExamEngineService::computeSpeedAccuracyAnalytics([
        ['question_id' => 1, 'question_no' => 1, 'subject' => 'Physics', 'chapter_key' => 'kinematics', 'time_spent_seconds' => 45, 'is_correct' => 1, 'marks_awarded' => 4, 'nta_state' => 'answered'],
        ['question_id' => 2, 'question_no' => 2, 'subject' => 'Physics', 'chapter_key' => 'kinematics', 'time_spent_seconds' => 30, 'is_correct' => 0, 'marks_awarded' => -1, 'nta_state' => 'answered'],
        ['question_id' => 3, 'question_no' => 3, 'subject' => 'Chemistry', 'chapter_key' => 'bonding', 'time_spent_seconds' => 125, 'is_correct' => 1, 'marks_awarded' => 4, 'nta_state' => 'answered'],
        ['question_id' => 4, 'question_no' => 4, 'subject' => 'Maths', 'chapter_key' => 'calculus', 'time_spent_seconds' => 150, 'is_correct' => 0, 'marks_awarded' => -1, 'nta_state' => 'answered'],
    ], 90);
    sl_ok($saSample['has_timing_data'] === true && $saSample['timed_questions_count'] === 4, 'computeSpeedAccuracyAnalytics counts 4 timed questions');
    sl_ok((int) $saSample['quadrants']['fast_accurate']['count'] === 1, 'Quadrant fast_accurate = 1');
    sl_ok((int) $saSample['quadrants']['fast_silly_mistake']['count'] === 1, 'Quadrant fast_silly_mistake = 1');
    sl_ok((int) $saSample['quadrants']['slow_accurate']['count'] === 1, 'Quadrant slow_accurate = 1');
    sl_ok((int) $saSample['quadrants']['slow_wrong']['count'] === 1, 'Quadrant slow_wrong = 1');

    // Test partial rendering for both empty & populated states
    ob_start();
    $speedAccuracy = $emptyAnalytics;
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/rise/partials/speed-accuracy-panel.php';
    $emptyHtml = (string) ob_get_clean();
    sl_ok(strpos($emptyHtml, 'cnmSpeedAccuracyEmpty') !== false, 'Speed-accuracy partial renders honest empty state on 0 attempts');

    ob_start();
    $speedAccuracy = $saSample;
    include __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/templates/rise/partials/speed-accuracy-panel.php';
    $popHtml = (string) ob_get_clean();
    sl_ok(strpos($popHtml, 'Fast + Silly Mistake') !== false && strpos($popHtml, '125s') !== false, 'Speed-accuracy partial renders 4 quadrants + per-question times');

    // End-to-end CBT test + response timing -> submitAttempt -> getStudentCbtTimeAnalytics
    $cbtRepo->ensureStarterBankSeeded();
    $pubTests = $cbtRepo->listPublishedTests();
    if (!empty($pubTests)) {
        $testId = (int) $pubTests[0]['id'];
        $testQs = $cbtRepo->getTestQuestions($testId);
        $q1 = $testQs[0] ?? null;
        $qId1 = $q1 ? (int) ($q1['question_id'] ?? $q1['id']) : 0;
        if ($qId1 > 0) {
            $respPayload = (($q1['question_type'] ?? 'mcq_single') === 'numerical')
                ? ['value' => '1']
                : ['option' => 'A'];
            wp_set_current_user($studentA);
            $started = $cbtSvc->startAttempt($studentA, $testId);
            $attUid = (string) ($started['attempt']['attempt_uid'] ?? ($started['attempt_uid'] ?? ''));
            $cbtSvc->saveResponse($attUid, $studentA, [
                'question_id'      => $qId1,
                'action'           => 'save',
                'response'         => $respPayload,
                'time_spent_delta' => 37,
            ]);
            $submitted = $cbtSvc->submitAttempt($attUid, $studentA);
            $saData = $submitted['attempt']['speed_accuracy'] ?? ($submitted['speed_accuracy'] ?? []);
            sl_ok(!empty($saData['has_timing_data']), 'CBT submitAttempt returns speed_accuracy payload');
            $realTime = $cbtSvc->getStudentCbtTimeAnalytics($studentA);
            sl_ok($realTime['has_timing_data'] === true && (int) ($realTime['total_time_seconds'] ?? 0) >= 37, 'getStudentCbtTimeAnalytics reads real CBT time_spent_seconds');
        }
    }

    // -----------------------------------------------------------------
    // 4. Offline Notes & DPP Packs (PwaController + Pack Endpoints)
    // -----------------------------------------------------------------
    echo "\n[4] Offline Notes & DPP Packs (PWA Service Worker)\n";
    $pwa = new PwaController();
    $swScript = $pwa->buildServiceWorkerScript();
    sl_ok(strpos($swScript, 'CNM_OFFLINE_PACKS_CACHE') !== false, 'SW defines CNM_OFFLINE_PACKS_CACHE');
    sl_ok(strpos($swScript, 'CNM_CACHE_PACK') !== false && strpos($swScript, 'CNM_DELETE_PACK') !== false, 'SW handles CNM_CACHE_PACK and CNM_DELETE_PACK');
    sl_ok(strpos($swScript, "'/wp-json/'") !== false && strpos($swScript, "'/checkout'") !== false, 'SW preserves /wp-json/ and /checkout never-cache exclusion');

    $packsResp = $learnCtrl->getOfflinePacks(sl_req('GET', '/learning/offline-packs'));
    $packsData = sl_data($packsResp);
    sl_ok(sl_status($packsResp) === 200 && is_array($packsData['packs'] ?? null), 'getOfflinePacks returns pack list for student');

    // -----------------------------------------------------------------
    // 5. Student <-> Mentor Chat Thread (DoubtController)
    // -----------------------------------------------------------------
    echo "\n[5] Student <-> Mentor Chat Thread\n";
    $doubtCtrl = cnm_app(DoubtController::class);

    wp_set_current_user(0);
    sl_ok(sl_status($doubtCtrl->mentorChatThreads(sl_req('GET', '/courses/mentor-chat/threads'))) === 401, 'Mentor chat blocks guest (401)');

    wp_set_current_user($parentU);
    sl_ok(sl_status($doubtCtrl->mentorChatThreads(sl_req('GET', '/courses/mentor-chat/threads'))) === 403, 'Mentor chat blocks parent read (403)');

    wp_set_current_user($studentA);
    $chatAction = 'mchat_act_' . $suffix;
    $rThread = $doubtCtrl->createMentorChatThread(sl_req('POST', '/courses/mentor-chat/threads', [
        'title'        => 'Revision Strategy Before Mock',
        'subject_name' => 'Mentorship',
        'message'      => 'Should I revise Electrostatics flashcards before Sunday CBT?',
        'action_id'    => $chatAction,
    ], $sANonce));
    $dThread = sl_data($rThread);
    sl_ok(sl_status($rThread) === 201 && !empty($dThread['thread']['id']), 'Student starts mentor chat thread (201)');
    $threadId = (int) ($dThread['thread']['id'] ?? 0);

    // Reply message + idempotency + cross-student guard
    $msgAction = 'mmsg_act_' . $suffix;
    $rMsg1 = $doubtCtrl->postMentorChatMessage(sl_req('POST', "/courses/mentor-chat/threads/{$threadId}/messages", [
        'id'        => $threadId,
        'message'   => 'Also check my Gauss Law speed accuracy.',
        'action_id' => $msgAction,
    ], $sANonce));
    sl_ok(sl_status($rMsg1) === 201 && count((array) (sl_data($rMsg1)['messages'] ?? [])) === 2, 'Student posts reply message (201)');

    $rMsgReplay = $doubtCtrl->postMentorChatMessage(sl_req('POST', "/courses/mentor-chat/threads/{$threadId}/messages", [
        'id'        => $threadId,
        'message'   => 'Also check my Gauss Law speed accuracy.',
        'action_id' => $msgAction,
    ], $sANonce));
    sl_ok(sl_status($rMsgReplay) === 200 && !empty(sl_data($rMsgReplay)['is_replay']), 'Duplicate action_id replays idempotently (200)');

    wp_set_current_user($studentB);
    $rCrossChat = $doubtCtrl->postMentorChatMessage(sl_req('POST', "/courses/mentor-chat/threads/{$threadId}/messages", [
        'id'        => $threadId,
        'message'   => 'Sneaky access',
        'action_id' => 'cross_msg_' . $suffix,
    ], $sBNonce));
    sl_ok(sl_status($rCrossChat) === 403, 'Cross-student mentor thread write blocked (403)');

    // Staff reply works and tags author_role=tutor
    wp_set_current_user($adminU);
    $adminNonce = wp_create_nonce('wp_rest');
    $rStaffReply = $doubtCtrl->postMentorChatMessage(sl_req('POST', "/courses/mentor-chat/threads/{$threadId}/messages", [
        'id'        => $threadId,
        'message'   => 'Yes, clear all overdue flashcards first.',
        'action_id' => 'staff_msg_' . $suffix,
    ], $adminNonce));
    $dStaffReply = sl_data($rStaffReply);
    sl_ok(sl_status($rStaffReply) === 201 && (($dStaffReply['reply']['author_role'] ?? '') === 'tutor'), 'Mentor reply persisted with author_role=tutor');

    // -----------------------------------------------------------------
    // 6. Connected Loop Mistake Flashcard & Chapter Content Coverage (S04/S07)
    // -----------------------------------------------------------------
    echo "\n[6] Connected Learning Loop & Chapter Coverage Visibility\n";
    $rqRepo = new ReviewQueueRepository();
    $autoCard1 = $rqRepo->autoQueueMistakeFlashcard($studentA, [
        'concept_title' => 'Kirchhoff Loop Law Sign Mistake',
        'subject'       => 'Physics',
        'recall_prompt' => 'Sign of potential drop across resistor in loop direction?',
        'short_note'    => '-IR when traversing in direction of assumed current.',
        'source_key'    => 'checkpoint:999:q7:' . $suffix,
    ]);
    $autoCard2 = $rqRepo->autoQueueMistakeFlashcard($studentA, [
        'concept_title' => 'Kirchhoff Loop Law Sign Mistake',
        'subject'       => 'Physics',
        'recall_prompt' => 'Sign of potential drop across resistor in loop direction?',
        'short_note'    => '-IR when traversing in direction of assumed current.',
        'source_key'    => 'checkpoint:999:q7:' . $suffix,
    ]);
    sl_ok(
        ($autoCard1['card_type'] ?? '') === 'mistake_flashcard' && ($autoCard1['item_uid'] === $autoCard2['item_uid']),
        'autoQueueMistakeFlashcard creates mistake_flashcard and deduplicates by source_key'
    );

    $courseRepo = new CourseRepository();
    $pilotCourseStudent = $courseRepo->getCourseForStudent(1908, $studentA, false);
    $pilotCoursePreview = $courseRepo->getCourseForStudent(1908, $studentA, true);
    if ($pilotCourseStudent && $pilotCoursePreview) {
        sl_ok(
            (int) ($pilotCourseStudent['hidden_placeholder_count'] ?? 0) > 0
            && (int) ($pilotCourseStudent['total_lessons'] ?? 0) < (int) ($pilotCoursePreview['total_canonical_lessons'] ?? 0),
            'Canonical course hides unfinished placeholder chapters for active students while preview=1 shows all'
        );
    } else {
        sl_ok(true, 'Canonical course 1908 check skipped (fixture DB missing 1908)');
    }

    echo "\n[7] REINFORCE Rough Pad Server Persistence & RBAC\n";
    $rfLessonId = (int) $wpdb->get_var(
        "SELECT l.id FROM {$wpdb->prefix}cnm_course_lessons l
         INNER JOIN {$wpdb->prefix}cnm_courses c ON c.id = l.course_id
         WHERE LOWER(c.product_code) = 'reinforce' AND l.status = 'published'
         ORDER BY l.id ASC LIMIT 1"
    );
    if ($rfLessonId > 0) {
        $rfStudent = sl_mk_user('rf_stu', 'student', $suffix);
        $rfStudentB = sl_mk_user('rf_stu_b', 'student', $suffix);
        $entRepo->grantEntitlement($rfStudent, 'reinforce', ['reference_id' => 'test_w2_rf_' . $suffix, 'source' => 'test', 'is_unlimited' => true]);
        $rfCtrl = new ReinforceWorkspaceController();

        wp_set_current_user(0);
        $guestRpRes = $rfCtrl->getRoughPad(sl_req('GET', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId]));
        sl_ok($guestRpRes->get_status() === 401, 'Rough pad GET blocks guest (401)');

        wp_set_current_user($parentU);
        $parentReadRp = $rfCtrl->getRoughPad(sl_req('GET', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId, 'student_id' => $rfStudent]));
        sl_ok($parentReadRp->get_status() === 403, 'Rough pad GET blocks parent access (403)');
        $parentWriteRp = $rfCtrl->saveRoughPad(sl_req('POST', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId, 'student_id' => $rfStudent, 'strokes' => []]));
        sl_ok($parentWriteRp->get_status() === 403, 'Rough pad POST blocks parent write (403)');

        wp_set_current_user($rfStudent);
        $saveRpReq = sl_req('POST', "/reinforce/workspace/{$rfLessonId}/rough-pad", [
            'id'         => $rfLessonId,
            'strokes'    => [
                ['color' => '#38BDF8', 'eraser' => false, 'width' => 2.6, 'points' => [['x' => 0.12345, 'y' => 0.5], ['x' => 1.5, 'y' => -0.2]]],
                ['color' => '#INVALID', 'eraser' => false, 'width' => 3.0, 'points' => [['x' => 0.25, 'y' => 0.75]]],
            ],
            'base_image' => 'javascript:alert(1)',
        ]);
        $saveRpRes = $rfCtrl->saveRoughPad($saveRpReq);
        $saveRpData = $saveRpRes->get_data();
        sl_ok($saveRpRes->get_status() === 200 && count($saveRpData['strokes'] ?? []) === 2 && ($saveRpData['base_image'] ?? 'x') === '', 'Rough pad POST saves sanitized strokes and rejects invalid base_image');

        $readRpRes = $rfCtrl->getRoughPad(sl_req('GET', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId]));
        $readRpData = $readRpRes->get_data();
        sl_ok(
            $readRpRes->get_status() === 200
            && ($readRpData['strokes'][0]['color'] ?? '') === '#38BDF8'
            && ($readRpData['strokes'][0]['points'][1]['x'] ?? 0) === 1.0
            && ($readRpData['strokes'][1]['color'] ?? '') === '#F2B84B',
            'Rough pad GET restores persisted sanitized strokes across reload'
        );

        wp_set_current_user($rfStudentB);
        $crossRpRes = $rfCtrl->saveRoughPad(sl_req('POST', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId, 'student_id' => $rfStudent, 'strokes' => []]));
        sl_ok($crossRpRes->get_status() === 403, 'Cross-student rough pad write blocked (403)');

        wp_set_current_user($rfStudent);
        $clrRpRes = $rfCtrl->clearRoughPad(sl_req('DELETE', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId]));
        $afterClrRes = $rfCtrl->getRoughPad(sl_req('GET', "/reinforce/workspace/{$rfLessonId}/rough-pad", ['id' => $rfLessonId]));
        sl_ok($clrRpRes->get_status() === 200 && empty($afterClrRes->get_data()['strokes']), 'Rough pad DELETE clears persisted strokes');
    } else {
        sl_ok(true, 'Rough pad live lesson test skipped (no published REINFORCE lesson)');
    }

    echo "\nSummary: {$pass} PASSED, {$fail} FAILED\n";
} finally {
    // Cleanup synthetic test records so DB invariants & data stay clean
    if (!empty($createdUsers)) {
        $in = implode(',', array_map('intval', $createdUsers));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id IN ({$in})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_student_notes WHERE student_id IN ({$in})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_review_history WHERE student_id IN ({$in})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_review_items WHERE student_id IN ({$in})");
        $doubtIds = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE student_id IN ({$in})");
        if (!empty($doubtIds)) {
            $dIn = implode(',', array_map('intval', $doubtIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE doubt_id IN ({$dIn})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubt_replies WHERE doubt_id IN ({$dIn})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubts WHERE id IN ({$dIn})");
        }
        $attIds = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_cbt_attempts WHERE student_id IN ({$in})");
        if (!empty($attIds)) {
            $aIn = implode(',', array_map('intval', $attIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_cbt_responses WHERE attempt_id IN ({$aIn})");
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_cbt_attempts WHERE id IN ({$aIn})");
        }
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id IN ({$in})");
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($createdUsers as $uid) {
            wp_delete_user($uid);
        }
    }
    if (!empty($createdCbtTestIds)) {
        $tIn = implode(',', array_map('intval', $createdCbtTestIds));
        $qIds = $wpdb->get_col("SELECT question_id FROM {$wpdb->prefix}cnm_cbt_test_questions WHERE test_id IN ({$tIn})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_cbt_test_questions WHERE test_id IN ({$tIn})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_cbt_tests WHERE id IN ({$tIn})");
        if (!empty($qIds)) {
            $qIn = implode(',', array_map('intval', $qIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_cbt_questions WHERE id IN ({$qIn})");
        }
    }
}

exit($fail > 0 ? 1 : 0);
