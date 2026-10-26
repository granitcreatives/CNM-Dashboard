<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Exceptions\ActionConflictException;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\OutboxWorkerService;
use InvalidArgumentException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Doubt Resolution REST and Web Controller
 *
 * Handles student doubt submissions referencing video timestamps or checkpoint questions,
 * tutor/admin inbox management, threaded discussions, atomic transactions,
 * stable action identity verification, and outbox lifecycle queuing.
 *
 * Direct ledger writes have been removed: the outbox consumer solely owns ledger and notification staging.
 */
class DoubtController {
    protected DoubtRepository $doubtRepo;
    protected CourseRepository $courseRepo;
    protected EntitlementRepository $entitlementRepo;
    protected CheckpointRepository $checkpointRepo;
    protected AuthorizationService $auth;
    protected View $view;
    protected OutboxWorkerService $outboxService;
    protected ?LearningLedgerRepository $ledgerRepo;

    public function __construct(
        DoubtRepository $doubtRepo,
        CourseRepository $courseRepo,
        EntitlementRepository $entitlementRepo,
        CheckpointRepository $checkpointRepo,
        AuthorizationService $auth,
        View $view,
        OutboxWorkerService $outboxService,
        ?LearningLedgerRepository $ledgerRepo = null
    ) {
        $this->doubtRepo = $doubtRepo;
        $this->courseRepo = $courseRepo;
        $this->entitlementRepo = $entitlementRepo;
        $this->checkpointRepo = $checkpointRepo;
        $this->auth = $auth;
        $this->view = $view;
        $this->outboxService = $outboxService;
        $this->ledgerRepo = $ledgerRepo;
    }

    /**
     * Check if user is staff (admin or tutor).
     * Strictly requires explicit doubt management capabilities or administrator/tutor role.
     * Ordinary authors/editors with merely edit_posts/publish_posts are explicitly rejected.
     */
    public function isStaff(int $userId): bool {
        if ($userId <= 0) {
            return false;
        }

        // 1. Explicit capabilities
        if (user_can($userId, 'manage_cnm_doubts') || user_can($userId, 'manage_options')) {
            return true;
        }

        // 2. Explicit roles
        $user = get_userdata($userId);
        if (!$user) {
            return false;
        }

        $roles = (array) $user->roles;
        return in_array('administrator', $roles, true)
            || in_array('tutor', $roles, true)
            || in_array('cnm_tutor', $roles, true);
    }

    /**
     * Resolve target student ID safely.
     */
    protected function resolveTargetStudentId(WP_REST_Request $request, int $currentUserId): int {
        $params = $this->extractParams($request);
        $target = isset($params['student_id']) ? (int) $params['student_id'] : 0;

        if (!$target && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
            $target = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }

        if (!$target) {
            $target = $currentUserId;
        }

        return $target;
    }

    /**
     * Extract parameters safely from request.
     */
    protected function extractParams(WP_REST_Request $request): array {
        $params = $request->get_json_params();
        if (!is_array($params) || empty($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params)) {
            $params = [];
        }
        return $params;
    }

    /**
     * Submit a doubt from a RECONNECT or REINFORCE lesson.
     * Atomically persists doubt and enqueues outbox job within one coordinated transaction.
     * Failed enqueue triggers rollback. Direct-insert fallback is removed.
     */
    public function submitDoubt(WP_REST_Request $request): WP_REST_Response {
        global $wpdb;

        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);

        // Parents cannot write doubts for students
        if ($this->auth->isParentOf($currentUserId, $targetStudentId)) {
            return new WP_REST_Response(['error' => 'Parents cannot submit academic doubts.'], 403);
        }

        // Cross-student write protection
        if ($currentUserId !== $targetStudentId && !$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot submit doubt for another student.'], 403);
        }

        $params = $this->extractParams($request);
        $courseId = (int) ($params['course_id'] ?? 0);
        $lessonId = (int) ($params['lesson_id'] ?? 0);
        $title = trim(sanitize_text_field((string) ($params['title'] ?? '')));
        $content = trim(wp_kses_post((string) ($params['content'] ?? '')));
        $referenceType = sanitize_text_field((string) ($params['reference_type'] ?? 'general'));
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : null;

        if (empty($actionId)) {
            return new WP_REST_Response(['error' => 'Action ID is required for idempotent doubt creation.'], 400);
        }
        if ($courseId <= 0 || $lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Valid course_id and lesson_id are required.'], 400);
        }
        if (empty($title)) {
            return new WP_REST_Response(['error' => 'Doubt title is required.'], 400);
        }
        if (empty($content)) {
            return new WP_REST_Response(['error' => 'Doubt description cannot be empty.'], 400);
        }

        // 1. Verify student course entitlement
        $course = $this->courseRepo->getCourseForStudent($courseId, $targetStudentId);
        if (!$course) {
            return new WP_REST_Response([
                'error'   => 'Access denied.',
                'message' => 'Student lacks active entitlement for this course.',
            ], 403);
        }

        // 2. Verify lesson belongs to this course
        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        if (!$lessonObj || (int) ($lessonObj->course_id ?? 0) !== $courseId) {
            return new WP_REST_Response(['error' => 'Lesson does not belong to the specified course.'], 400);
        }
        $lesson = (array) $lessonObj;

        // 3. Validate reference type and eligibility
        $videoTimestamp = null;
        $checkpointId = null;
        $questionId = null;

        if ($referenceType === 'video_timestamp') {
            $videoTimestamp = isset($params['video_timestamp_seconds']) ? max(0, (int) $params['video_timestamp_seconds']) : 0;
        } elseif ($referenceType === 'checkpoint_question') {
            $questionId = !empty($params['question_id']) ? (int) $params['question_id'] : 0;
            if ($questionId <= 0) {
                return new WP_REST_Response(['error' => 'Question ID is required for checkpoint references.'], 400);
            }

            // Verify question eligibility against the lesson's checkpoint
            $checkpoint = $this->checkpointRepo->getCheckpointByLesson($lessonId);
            if (!$checkpoint) {
                return new WP_REST_Response(['error' => 'This lesson has no associated checkpoint.'], 400);
            }
            $checkpointId = (int) $checkpoint['id'];

            $questions = $this->checkpointRepo->getQuestions($checkpointId);
            $validQuestionIds = array_map(fn($q) => (int) $q['id'], $questions);
            if (!in_array($questionId, $validQuestionIds, true)) {
                return new WP_REST_Response(['error' => 'Referenced question does not belong to this lesson\'s checkpoint.'], 400);
            }
        } else {
            $referenceType = 'general';
        }

        // 4. Resolve shared academic taxonomy
        $subjectName = $lesson['subject_name'] ?? ($course['subject_name'] ?? 'Academic');
        $topicName = $lesson['topic_name'] ?? ($lesson['title'] ?? 'General Concept');

        // 5. Coordinated atomic transaction via transaction coordinator
        $this->entitlementRepo->beginTransaction();

        try {
            $doubt = $this->doubtRepo->createDoubt([
                'student_id'              => $targetStudentId,
                'course_id'               => $courseId,
                'lesson_id'               => $lessonId,
                'subject_id'              => !empty($lesson['subject_id']) ? (int) $lesson['subject_id'] : null,
                'topic_id'                => !empty($lesson['topic_id']) ? (int) $lesson['topic_id'] : null,
                'sub_topic_id'            => !empty($lesson['sub_topic_id']) ? (int) $lesson['sub_topic_id'] : null,
                'subject_name'            => $subjectName,
                'topic_name'              => $topicName,
                'reference_type'          => $referenceType,
                'video_timestamp_seconds' => $videoTimestamp,
                'checkpoint_id'           => $checkpointId,
                'question_id'             => $questionId,
                'title'                   => $title,
                'content'                 => $content,
                'action_id'               => $actionId,
            ]);

            $doubt['lesson_title'] = $lesson['title'] ?? '';

            if (!empty($doubt['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return new WP_REST_Response([
                    'success'   => true,
                    'doubt'     => $doubt,
                    'is_replay' => true,
                ], 200);
            }

            // Enqueue outbox job within transaction (throws on failure, causing rollback)
            $outboxPayload = [
                'doubt_uid'     => $doubt['doubt_uid'],
                'doubt_id'      => (int) $doubt['id'],
                'student_id'    => $targetStudentId,
                'course_id'     => $courseId,
                'lesson_id'     => $lessonId,
                'subject_name'  => $subjectName,
                'topic_name'    => $topicName,
                'lesson_title'  => $doubt['lesson_title'],
                'status'        => 'open',
                'timestamp'     => current_time('mysql'),
            ];

            $this->outboxService->enqueue(
                $targetStudentId,
                'course_doubt',
                'doubt_' . $doubt['doubt_uid'],
                $actionId,
                'doubt_submitted',
                $outboxPayload
            );

            $this->entitlementRepo->commitTransaction();

            return new WP_REST_Response([
                'success' => true,
                'doubt'   => $doubt,
            ], 201);
        } catch (ActionConflictException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response([
                'error'    => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => 'Failed to create doubt: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get doubts for a lesson (filtered by student for regular students).
     */
    public function getDoubtsForLesson(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $lessonId = (int) $request->get_param('id');
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $isStaff = $this->isStaff($currentUserId);
        $studentFilter = $isStaff ? null : $currentUserId;

        $doubts = $this->doubtRepo->getDoubtsForLesson($lessonId, $studentFilter);

        return new WP_REST_Response([
            'success' => true,
            'doubts'  => $doubts,
        ], 200);
    }

    /**
     * Get doubts for current student.
     */
    public function myDoubts(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if ($currentUserId !== $targetStudentId && !$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden.'], 403);
        }

        $filters = [];
        if ($request->get_param('status')) {
            $filters['status'] = sanitize_text_field((string) $request->get_param('status'));
        }
        if ($request->get_param('lesson_id')) {
            $filters['lesson_id'] = (int) $request->get_param('lesson_id');
        }

        $doubts = $this->doubtRepo->getDoubtsForStudent($targetStudentId, $filters);

        return new WP_REST_Response([
            'success' => true,
            'doubts'  => $doubts,
        ], 200);
    }

    /**
     * Get a single doubt thread with replies.
     * Enforces privacy: only student owner and staff can read thread.
     */
    public function getDoubt(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $doubtId = (int) $request->get_param('id');
        $doubt = $this->doubtRepo->getDoubtById($doubtId);
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        // Privacy: only student owner or authorized staff can access
        if ($currentUserId !== $doubt['student_id'] && !$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Cross-student doubt access is denied.'], 403);
        }

        $replies = $this->doubtRepo->getRepliesForDoubt($doubtId);

        return new WP_REST_Response([
            'success' => true,
            'doubt'   => $doubt,
            'replies' => $replies,
        ], 200);
    }

    /**
     * Add a reply to a doubt thread.
     * Atomic transaction: inserts reply and enqueues outbox job together.
     * Replay is scoped to author and doubt; conflicting reuse returns HTTP 409.
     */
    public function replyDoubt(WP_REST_Request $request): WP_REST_Response {
        global $wpdb;

        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $doubtId = (int) $request->get_param('id');
        $doubt = $this->doubtRepo->getDoubtById($doubtId);
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        $isStaff = $this->isStaff($currentUserId);
        $isOwner = ($currentUserId === $doubt['student_id']);

        // Only owning student or staff can reply
        if (!$isOwner && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Unauthorized to reply to this doubt.'], 403);
        }

        $params = $this->extractParams($request);
        $content = trim(wp_kses_post((string) ($params['content'] ?? '')));
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : null;

        if (empty($actionId)) {
            return new WP_REST_Response(['error' => 'Action ID is required for reply.'], 400);
        }
        if (empty($content)) {
            return new WP_REST_Response(['error' => 'Reply content cannot be empty.'], 400);
        }

        $authorRole = $isStaff ? 'tutor' : 'student';

        // Coordinated transaction via transaction coordinator
        $this->entitlementRepo->beginTransaction();

        try {
            $reply = $this->doubtRepo->addReply($doubtId, $currentUserId, $authorRole, $content, $actionId);

            if (!empty($reply['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return new WP_REST_Response([
                    'success'   => true,
                    'reply'     => $reply,
                    'is_replay' => true,
                ], 200);
            }

            // If staff replied, auto-transitioned to answered: enqueue outbox job
            if ($isStaff) {
                $updatedDoubt = $this->doubtRepo->getDoubtById($doubtId);
                $this->outboxService->enqueue(
                    $doubt['student_id'],
                    'course_doubt',
                    'doubt_' . $doubt['doubt_uid'],
                    $actionId,
                    'doubt_answered',
                    [
                        'doubt_uid'    => $doubt['doubt_uid'],
                        'doubt_id'     => $doubtId,
                        'reply_id'     => (int) $reply['id'],
                        'reply_uid'    => $reply['reply_uid'],
                        'student_id'   => $doubt['student_id'],
                        'course_id'    => (int) $doubt['course_id'],
                        'lesson_id'    => (int) $doubt['lesson_id'],
                        'subject_name' => $doubt['subject_name'],
                        'topic_name'   => $doubt['topic_name'],
                        'lesson_title' => $doubt['lesson_title'] ?? '',
                        'status'       => 'answered',
                        'timestamp'    => current_time('mysql'),
                    ]
                );
            }

            $this->entitlementRepo->commitTransaction();

            return new WP_REST_Response([
                'success' => true,
                'reply'   => $reply,
            ], 201);
        } catch (ActionConflictException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response([
                'error'    => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => 'Failed to add reply: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Mark doubt as resolved.
     * Enforces allowed transitions (open/answered/reopened -> resolved),
     * serializes via FOR UPDATE, and enqueues outbox atomically.
     */
    public function resolveDoubt(WP_REST_Request $request): WP_REST_Response {
        global $wpdb;

        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $doubtId = (int) $request->get_param('id');
        $doubt = $this->doubtRepo->getDoubtById($doubtId);
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        $isStaff = $this->isStaff($currentUserId);
        $isOwner = ($currentUserId === $doubt['student_id']);

        if (!$isOwner && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot resolve another student\'s doubt.'], 403);
        }

        $params = $this->extractParams($request);
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : null;
        if (empty($actionId)) {
            return new WP_REST_Response(['error' => 'Action ID is required for resolution.'], 400);
        }

        // Coordinated transaction via transaction coordinator
        $this->entitlementRepo->beginTransaction();

        try {
            $res = $this->doubtRepo->updateStatus($doubtId, 'resolved', $currentUserId, $actionId);
            $updatedDoubt = $res['doubt'];

            if (!empty($res['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return new WP_REST_Response([
                    'success'   => true,
                    'doubt'     => $updatedDoubt,
                    'is_replay' => true,
                ], 200);
            }

            $this->outboxService->enqueue(
                $doubt['student_id'],
                'course_doubt',
                'doubt_' . $doubt['doubt_uid'],
                $actionId,
                'doubt_resolved',
                [
                    'doubt_uid'        => $doubt['doubt_uid'],
                    'doubt_id'         => $doubtId,
                    'cycle'            => (int) $updatedDoubt['resolution_count'],
                    'resolution_count' => (int) $updatedDoubt['resolution_count'],
                    'student_id'       => $doubt['student_id'],
                    'course_id'        => (int) $doubt['course_id'],
                    'lesson_id'        => (int) $doubt['lesson_id'],
                    'subject_name'     => $doubt['subject_name'],
                    'topic_name'       => $doubt['topic_name'],
                    'lesson_title'     => $doubt['lesson_title'] ?? '',
                    'status'           => 'resolved',
                    'timestamp'        => current_time('mysql'),
                ]
            );

            $this->entitlementRepo->commitTransaction();

            return new WP_REST_Response([
                'success' => true,
                'doubt'   => $updatedDoubt,
            ], 200);
        } catch (ActionConflictException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response([
                'error'    => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => 'Failed to resolve doubt: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Reopen a resolved doubt.
     * Enforces allowed transitions (resolved -> reopened),
     * serializes via FOR UPDATE, and enqueues outbox atomically.
     */
    public function reopenDoubt(WP_REST_Request $request): WP_REST_Response {
        global $wpdb;

        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $doubtId = (int) $request->get_param('id');
        $doubt = $this->doubtRepo->getDoubtById($doubtId);
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        $isStaff = $this->isStaff($currentUserId);
        $isOwner = ($currentUserId === $doubt['student_id']);

        if (!$isOwner && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot reopen another student\'s doubt.'], 403);
        }

        $params = $this->extractParams($request);
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : null;
        if (empty($actionId)) {
            return new WP_REST_Response(['error' => 'Action ID is required for reopening.'], 400);
        }

        // Coordinated transaction via transaction coordinator
        $this->entitlementRepo->beginTransaction();

        try {
            $res = $this->doubtRepo->updateStatus($doubtId, 'reopened', $currentUserId, $actionId);
            $updatedDoubt = $res['doubt'];

            if (!empty($res['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return new WP_REST_Response([
                    'success'   => true,
                    'doubt'     => $updatedDoubt,
                    'is_replay' => true,
                ], 200);
            }

            $this->outboxService->enqueue(
                $doubt['student_id'],
                'course_doubt',
                'doubt_' . $doubt['doubt_uid'],
                $actionId,
                'doubt_reopened',
                [
                    'doubt_uid'    => $doubt['doubt_uid'],
                    'doubt_id'     => $doubtId,
                    'cycle'        => (int) $updatedDoubt['reopen_count'],
                    'reopen_count' => (int) $updatedDoubt['reopen_count'],
                    'student_id'   => $doubt['student_id'],
                    'course_id'    => (int) $doubt['course_id'],
                    'lesson_id'    => (int) $doubt['lesson_id'],
                    'subject_name' => $doubt['subject_name'],
                    'topic_name'   => $doubt['topic_name'],
                    'lesson_title' => $doubt['lesson_title'] ?? '',
                    'status'       => 'reopened',
                    'timestamp'    => current_time('mysql'),
                ]
            );

            $this->entitlementRepo->commitTransaction();

            return new WP_REST_Response([
                'success' => true,
                'doubt'   => $updatedDoubt,
            ], 200);
        } catch (ActionConflictException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response([
                'error'    => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => 'Failed to reopen doubt: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Staff/Admin inbox list.
     * Enforces explicit staff authorization.
     */
    public function adminInbox(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }

        $filters = [];
        if ($request->get_param('status')) {
            $filters['status'] = sanitize_text_field((string) $request->get_param('status'));
        }
        if ($request->get_param('assigned_tutor_id')) {
            $filters['assigned_tutor_id'] = (int) $request->get_param('assigned_tutor_id');
        }
        if ($request->get_param('subject_name')) {
            $filters['subject_name'] = sanitize_text_field((string) $request->get_param('subject_name'));
        }
        if ($request->get_param('search')) {
            $filters['search'] = sanitize_text_field((string) $request->get_param('search'));
        }

        $limit = max(1, min(100, (int) ($request->get_param('limit') ?: 50)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));

        $doubts = $this->doubtRepo->getDoubtsInbox($filters, $limit, $offset);

        return new WP_REST_Response([
            'success' => true,
            'doubts'  => $doubts,
        ], 200);
    }

    /**
     * Staff assign tutor.
     * Enforces permissions and validates assigned tutor has tutor/admin privileges.
     */
    public function adminAssign(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }

        $doubtId = (int) $request->get_param('id');
        $params = $this->extractParams($request);
        $tutorId = (int) ($params['tutor_id'] ?? $currentUserId);

        // Validate assigned user has tutor or administrative privileges
        if ($tutorId <= 0 || !$this->isStaff($tutorId)) {
            return new WP_REST_Response([
                'error' => 'Invalid tutor ID: Assigned user must have tutor or administrative privileges.',
            ], 400);
        }

        $assigned = $this->doubtRepo->assignTutor($doubtId, $tutorId);
        if (!$assigned) {
            return new WP_REST_Response(['error' => 'Failed to assign tutor.'], 500);
        }

        $doubt = $this->doubtRepo->getDoubtById($doubtId);
        return new WP_REST_Response([
            'success' => true,
            'doubt'   => $doubt,
        ], 200);
    }

    /**
     * Render the admin doubts manager web view.
     * Enforces explicit staff authorization.
     */
    public function showAdminDoubtsWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            wp_die('Unauthorized staff access.', 403);
        }

        echo $this->view->render('admin/doubts-manager', [
            'title'        => 'Doubt Resolution Inbox - CNM Staff',
            'current_user' => wp_get_current_user(),
        ]);
    }
}
