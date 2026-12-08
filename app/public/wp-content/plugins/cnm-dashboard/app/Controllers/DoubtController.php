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
use CNM\Dashboard\Services\Doubt\DoubtSlaService;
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
        if (user_can($userId, 'manage_cnm_doubts') || user_can($userId, 'cnm_respond_doubts') || user_can($userId, 'manage_options')) {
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

        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        if (!$target && $isAdmin && isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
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
        $all = array_merge($params, $request->get_query_params(), $request->get_url_params());
        foreach ($request->get_params() as $k => $v) {
            if (!isset($all[$k])) {
                $all[$k] = $v;
            }
        }
        return $all;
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
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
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
        $doubtType = !empty($params['doubt_type']) ? sanitize_text_field((string) $params['doubt_type']) : null;
        if (!isset($params['video_timestamp_seconds']) && isset($params['timestamp_seconds'])) {
            $params['video_timestamp_seconds'] = $params['timestamp_seconds'];
        }
        $courseId = (int) ($params['course_id'] ?? 0);
        $lessonId = (int) ($params['lesson_id'] ?? 0);
        $title = trim(sanitize_text_field((string) ($params['title'] ?? '')));
        $content = trim(wp_kses_post((string) ($params['content'] ?? '')));
        $referenceType = sanitize_text_field((string) ($params['reference_type'] ?? 'general'));
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : null;
        $sourceId = isset($params['source_id']) ? sanitize_text_field((string) $params['source_id']) : '';
        $sourceTitle = isset($params['source_title']) ? sanitize_text_field((string) $params['source_title']) : '';
        $rawSourceCtx = $params['source_context'] ?? [];
        if (is_array($rawSourceCtx)) {
            $sourceContext = $rawSourceCtx;
        } elseif (is_string($rawSourceCtx) && trim($rawSourceCtx) !== '') {
            $sourceContext = ['summary' => sanitize_text_field(trim($rawSourceCtx))];
        } else {
            $sourceContext = [];
        }
        $contextNote = isset($params['context_note']) ? sanitize_textarea_field((string) $params['context_note']) : '';
        $draftUid = isset($params['draft_uid']) ? sanitize_text_field((string) $params['draft_uid']) : '';

        if ($courseId <= 0 || $lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Valid course_id and lesson_id are required.'], 400);
        }

        // 1. Verify lesson belongs to this course and check publication status
        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        if (!$lessonObj || (int) ($lessonObj->course_id ?? 0) !== $courseId) {
            return new WP_REST_Response(['error' => 'Lesson does not belong to the specified course.'], 400);
        }
        $courseObj = $this->courseRepo->getCourseById($courseId);
        if (!$courseObj) {
            return new WP_REST_Response([
                'error'   => 'unpublished',
                'state'   => 'unpublished',
                'message' => 'This course is no longer available.',
            ], 403);
        }
        if ($lessonObj->status !== 'published' || $courseObj->status !== 'published') {
            return new WP_REST_Response([
                'error'   => 'unpublished',
                'state'   => 'unpublished',
                'message' => 'This lesson or course was unpublished and cannot accept new submissions.',
            ], 403);
        }

        // 2. Verify student course entitlement
        $course = $this->courseRepo->getCourseForStudent($courseId, $targetStudentId);
        if (!$course) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Student lacks active entitlement for this course.',
            ], 403);
        }

        if (empty($actionId)) {
            return new WP_REST_Response(['error' => 'Action ID is required for idempotent doubt creation.'], 400);
        }
        if (empty($title)) {
            return new WP_REST_Response(['error' => 'Doubt title is required.'], 400);
        }
        if (empty($content)) {
            return new WP_REST_Response(['error' => 'Doubt description cannot be empty.'], 400);
        }
        $lesson = (array) $lessonObj;

        // 3. Validate reference type and eligibility
        $videoTimestamp = null;
        $checkpointId = null;
        $questionId = null;

        $refLower = strtolower(trim($referenceType));
        if ($refLower === 'visual' || $refLower === 'visuals') {
            $referenceType = 'concept_visual';
        } elseif ($refLower === 'formula' || $refLower === 'formula_chart' || $refLower === 'formulas') {
            $referenceType = 'formula_resource';
        } elseif ($refLower === 'handbook') {
            $referenceType = 'handbook_section';
        } elseif ($refLower === 'moment') {
            $referenceType = 'video_moment';
        }

        if ($referenceType === 'video_timestamp' || $referenceType === 'video_moment') {
            $videoTimestamp = isset($params['video_timestamp_seconds']) ? max(0, (int) $params['video_timestamp_seconds']) : 0;
            if ($sourceId === '') {
                $sourceId = 'video_' . $videoTimestamp;
            }
        } elseif (in_array($referenceType, ['concept_visual', 'formula_resource', 'handbook_section'], true)) {
            if ($sourceId === '') {
                return new WP_REST_Response(['error' => 'A stable source_id is required for ' . $referenceType . ' doubt references.'], 400);
            }
            if (isset($params['video_timestamp_seconds']) && $params['video_timestamp_seconds'] !== null && $params['video_timestamp_seconds'] !== '') {
                $videoTimestamp = max(0, (int) $params['video_timestamp_seconds']);
            }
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
                'source_id'               => $sourceId,
                'source_title'            => $sourceTitle,
                'source_context'          => $sourceContext,
                'context_note'            => $contextNote,
                'draft_uid'               => $draftUid,
                'doubt_type'              => $doubtType,
            ]);

            $doubt['lesson_title'] = $lesson['title'] ?? '';

            if (!empty($doubt['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return new WP_REST_Response([
                    'success'           => true,
                    'doubt_id'          => (int) ($doubt['id'] ?? 0),
                    'doubt'             => $doubt,
                    'is_replay'         => true,
                    'already_submitted' => true,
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

            try {
                $slaService = new DoubtSlaService();
                $priority = sanitize_text_field((string) ($params['priority'] ?? 'normal'));
                $slaService->onDoubtSubmitted((int) $doubt['id'], $subjectName, $priority);
                $doubt = $this->doubtRepo->getDoubtById((int) $doubt['id']) ?: $doubt;
                $doubt['lesson_title'] = $lesson['title'] ?? '';
            } catch (Throwable $slaErr) {
                error_log('CNM Doubt SLA init notice: ' . $slaErr->getMessage());
            }

            return new WP_REST_Response([
                'success'           => true,
                'doubt_id'          => (int) ($doubt['id'] ?? 0),
                'doubt'             => $doubt,
                'already_submitted' => false,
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
            return $this->internalErrorResponse('Unable to submit your question right now. Your text is preserved.', $e, 'submitDoubt');
        }
    }

    /**
     * Build a redacted 500 response while logging internal exception details server-side with a correlation ID.
     */
    protected function internalErrorResponse(string $publicMessage, Throwable $e, string $context): WP_REST_Response {
        $correlationId = 'err_' . wp_generate_uuid4();
        error_log(sprintf('[CNM DoubtController::%s][%s] %s', $context, $correlationId, $e->getMessage()));
        return new WP_REST_Response([
            'error'          => 'server_error',
            'message'        => $publicMessage,
            'correlation_id' => $correlationId,
        ], 500);
    }

    /**
     * Get doubts for a lesson (filtered by student for regular students).
     * Also returns private doubt drafts strictly when called by the student owner.
     */
    public function getDoubtsForLesson(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }

        $lessonId = (int) ($request->get_param('id') ?: ($this->extractParams($request)['id'] ?? 0));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if ($this->auth->isParentOf($currentUserId, $targetStudentId) || $this->auth->hasRole('parent', $currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Academic doubts are private to the student and authorized support.'], 403);
        }

        $isStaff = $this->isStaff($currentUserId);
        if ($currentUserId !== $targetStudentId && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Cross-student doubt access is denied.'], 403);
        }

        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        $courseObj = $lessonObj ? $this->courseRepo->getCourseById((int) $lessonObj->course_id) : null;
        if (!$isStaff) {
            if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
                return new WP_REST_Response([
                    'error'   => 'unpublished',
                    'state'   => 'unpublished',
                    'message' => 'This lesson or course is not published.',
                ], 403);
            }
            if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
                return new WP_REST_Response([
                    'error'   => 'access_removed',
                    'state'   => 'access_removed',
                    'message' => 'Active course entitlement required.',
                ], 403);
            }
        }

        try {
            $studentFilter = $isStaff ? null : $currentUserId;
            $doubts = $this->doubtRepo->getDoubtsForLesson($lessonId, $studentFilter);
            $drafts = (!$isStaff && $currentUserId === $targetStudentId)
                ? $this->doubtRepo->getDraftsForLesson($lessonId, $currentUserId)
                : [];

            return new WP_REST_Response([
                'success' => true,
                'doubts'  => $doubts,
                'drafts'  => $drafts,
            ], 200);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load lesson questions right now.', $e, 'getDoubtsForLesson');
        }
    }

    /**
     * Get private doubt drafts for a lesson (strictly student owner only).
     */
    public function getLessonDrafts(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        // Private doubt drafts belong strictly to the authoring student before submission.
        // Reject parents, cross-student callers, and staff.
        if (
            $currentUserId !== $targetStudentId
            || $this->auth->isParentOf($currentUserId, $targetStudentId)
            || $this->auth->hasRole('parent', $currentUserId)
            || $this->isStaff($currentUserId)
        ) {
            return new WP_REST_Response([
                'error'   => 'private_draft_owner_only',
                'state'   => 'forbidden_draft_access',
                'message' => 'Private doubt drafts are strictly private to the authoring student.',
            ], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        $courseObj = $lessonObj ? $this->courseRepo->getCourseById((int) $lessonObj->course_id) : null;
        if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
            return new WP_REST_Response([
                'error'   => 'unpublished',
                'state'   => 'unpublished',
                'message' => 'This lesson or course is no longer published.',
            ], 403);
        }
        if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Your access to this course is no longer active.',
            ], 403);
        }

        try {
            $drafts = $this->doubtRepo->getDraftsForLesson($lessonId, $currentUserId);
            return new WP_REST_Response([
                'success'    => true,
                'lesson_id'  => $lessonId,
                'student_id' => $currentUserId,
                'drafts'     => $drafts,
            ], 200);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load private doubt drafts right now.', $e, 'getLessonDrafts');
        }
    }

    /**
     * Save or update a private doubt draft for a lesson (strictly student owner only).
     * Rejects attempts to silently edit an already-submitted draft_uid with HTTP 409.
     */
    public function saveLessonDraft(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Your session has expired. Please sign in again.',
            ], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if (
            $currentUserId !== $targetStudentId
            || $this->auth->isParentOf($currentUserId, $targetStudentId)
            || $this->auth->hasRole('parent', $currentUserId)
            || $this->isStaff($currentUserId)
        ) {
            return new WP_REST_Response([
                'error'   => 'private_draft_owner_only',
                'state'   => 'forbidden_draft_access',
                'message' => 'Private doubt drafts can only be saved by the authoring student.',
            ], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $params['lesson_id'] ?? $request->get_param('id'));
        if ($lessonId <= 0) {
            return new WP_REST_Response(['error' => 'Invalid lesson ID.'], 400);
        }

        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        $courseObj = $lessonObj ? $this->courseRepo->getCourseById((int) $lessonObj->course_id) : null;
        if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
            return new WP_REST_Response([
                'error'   => 'unpublished',
                'state'   => 'unpublished',
                'message' => 'This lesson or course was unpublished while you were editing.',
            ], 403);
        }
        if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Your access to this course was removed while you were editing.',
            ], 403);
        }

        try {
            $params['course_id'] = (int) $lessonObj->course_id;
            $draft = $this->doubtRepo->saveDraft($currentUserId, $lessonId, $params);
            return new WP_REST_Response([
                'success' => true,
                'draft'   => $draft,
                'drafts'  => $this->doubtRepo->getDraftsForLesson($lessonId, $currentUserId),
            ], 200);
        } catch (ActionConflictException $e) {
            return new WP_REST_Response([
                'error'    => 'draft_already_submitted',
                'message'  => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'error'   => 'validation_error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Failed to save private doubt draft.', $e, 'saveLessonDraft');
        }
    }

    /**
     * Delete/discard a private doubt draft (strictly student owner only).
     */
    public function deleteLessonDraft(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if (
            $currentUserId !== $targetStudentId
            || $this->auth->isParentOf($currentUserId, $targetStudentId)
            || $this->auth->hasRole('parent', $currentUserId)
            || $this->isStaff($currentUserId)
        ) {
            return new WP_REST_Response([
                'error'   => 'private_draft_owner_only',
                'state'   => 'forbidden_draft_access',
                'message' => 'Private doubt drafts can only be deleted by the authoring student.',
            ], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['id'] ?? $params['lesson_id'] ?? $request->get_param('id'));
        $draftUid = sanitize_text_field(trim((string) ($params['draftUid'] ?? $params['draft_uid'] ?? $request->get_param('draftUid') ?? $request->get_param('draft_uid') ?? '')));

        if ($lessonId <= 0 || $draftUid === '') {
            return new WP_REST_Response(['error' => 'Invalid lesson ID or draft_uid.'], 400);
        }

        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        $courseObj = $lessonObj ? $this->courseRepo->getCourseById((int) $lessonObj->course_id) : null;
        if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
            return new WP_REST_Response([
                'error'   => 'unpublished',
                'state'   => 'unpublished',
                'message' => 'This lesson or course is not published.',
            ], 403);
        }
        if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Active course entitlement required.',
            ], 403);
        }

        try {
            $deleted = $this->doubtRepo->deleteDraft($lessonId, $currentUserId, $draftUid);
            return new WP_REST_Response([
                'success'   => $deleted,
                'draft_uid' => $draftUid,
                'drafts'    => $this->doubtRepo->getDraftsForLesson($lessonId, $currentUserId),
            ], $deleted ? 200 : 404);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to delete private doubt draft right now.', $e, 'deleteLessonDraft');
        }
    }

    /**
     * Authoritative reconciliation endpoint when a submission response was lost after possible server commit.
     * Distinguishes:
     * - 'committed' (doubt exists on server matching the operation/payload)
     * - 'not_found' (submission did not commit on server; safe to retry or keep editing as draft)
     */
    public function reconcileDoubt(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'error'   => 'session_expired',
                'state'   => 'session_expired',
                'message' => 'Authentication required.',
            ], 401);
        }

        $targetStudentId = $this->resolveTargetStudentId($request, $currentUserId);
        if (
            $currentUserId !== $targetStudentId
            || $this->auth->isParentOf($currentUserId, $targetStudentId)
            || $this->auth->hasRole('parent', $currentUserId)
        ) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot reconcile doubt for another student.'], 403);
        }

        $params = $this->extractParams($request);
        $lessonId = (int) ($params['lesson_id'] ?? $params['id'] ?? $request->get_param('lesson_id') ?? $request->get_param('id') ?? 0);
        $actionId = sanitize_text_field(trim((string) ($params['action_id'] ?? $request->get_param('action_id') ?? '')));
        $draftUid = isset($params['draft_uid']) ? sanitize_text_field(trim((string) $params['draft_uid'])) : (string) ($request->get_param('draft_uid') ?? '');

        if ($lessonId <= 0 || ($actionId === '' && $draftUid === '')) {
            return new WP_REST_Response(['error' => 'Valid lesson_id and action_id or draft_uid are required for reconciliation.'], 400);
        }

        $lessonObj = $this->courseRepo->getLessonById($lessonId);
        $courseObj = $lessonObj ? $this->courseRepo->getCourseById((int) $lessonObj->course_id) : null;
        if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
            return new WP_REST_Response([
                'error'   => 'unpublished',
                'state'   => 'unpublished',
                'message' => 'This lesson or course is no longer published.',
            ], 403);
        }
        if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
            return new WP_REST_Response([
                'error'   => 'access_removed',
                'state'   => 'access_removed',
                'message' => 'Your access to this course is no longer active.',
            ], 403);
        }

        try {
            $reconciliation = $this->doubtRepo->reconcileSubmissionStatus(
                $currentUserId,
                $lessonId,
                $actionId !== '' ? $actionId : null,
                $draftUid !== '' ? $draftUid : null
            );
            $isCommitted = !empty($reconciliation['committed']) && !empty($reconciliation['doubt']);
            $committedDoubt = $isCommitted ? $reconciliation['doubt'] : null;

            return new WP_REST_Response([
                'success'        => true,
                'reconciled'     => $isCommitted,
                'status'         => $isCommitted ? 'committed' : 'not_found',
                'doubt_id'       => $committedDoubt ? (int) ($committedDoubt['id'] ?? 0) : null,
                'doubt'          => $committedDoubt,
                'reconciliation' => $reconciliation,
                'doubts'         => $this->doubtRepo->getDoubtsForLesson($lessonId, $currentUserId),
                'drafts'         => $this->doubtRepo->getDraftsForLesson($lessonId, $currentUserId),
            ], 200);
        } catch (ActionConflictException $e) {
            return new WP_REST_Response([
                'error'    => 'action_conflict',
                'message'  => $e->getMessage(),
                'conflict' => $e->getConflictDetails(),
            ], 409);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to verify submission status right now. Your pending submission is preserved.', $e, 'reconcileDoubt');
        }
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
        if ($request->get_param('doubt_type')) {
            $filters['doubt_type'] = sanitize_text_field((string) $request->get_param('doubt_type'));
        }

        try {
            $doubts = $this->doubtRepo->getDoubtsForStudent($targetStudentId, $filters);

            return new WP_REST_Response([
                'success' => true,
                'doubts'  => $doubts,
            ], 200);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load doubts right now.', $e, 'myDoubts');
        }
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

        try {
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
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load doubt thread right now.', $e, 'getDoubt');
        }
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

        if (!$isStaff) {
            $lessonObj = $this->courseRepo->getLessonById((int) $doubt['lesson_id']);
            $courseObj = $this->courseRepo->getCourseById((int) $doubt['course_id']);
            if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
                return new WP_REST_Response([
                    'error'   => 'unpublished',
                    'state'   => 'unpublished',
                    'message' => 'This lesson or course is no longer published.',
                ], 403);
            }
            if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
                return new WP_REST_Response([
                    'error'   => 'access_removed',
                    'state'   => 'access_removed',
                    'message' => 'Your access to this course is no longer active.',
                ], 403);
            }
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
            $updatedDoubt = $this->doubtRepo->getDoubtById($doubtId);

            if (!empty($reply['is_replay'])) {
                $this->entitlementRepo->commitTransaction();
                return new WP_REST_Response([
                    'success'   => true,
                    'reply'     => $reply,
                    'doubt'     => $updatedDoubt,
                    'is_replay' => true,
                ], 200);
            }

            // If staff replied, auto-transitioned to answered: enqueue outbox job
            if ($isStaff) {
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

            if ($isStaff) {
                try {
                    (new DoubtSlaService())->recordFirstResponseIfUnset($doubtId);
                } catch (Throwable $slaErr) {
                    error_log('CNM Doubt SLA first response notice: ' . $slaErr->getMessage());
                }
            }

            return new WP_REST_Response([
                'success' => true,
                'reply'   => $reply,
                'doubt'   => $updatedDoubt,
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
            return $this->internalErrorResponse('Unable to post your reply right now. Your text is preserved.', $e, 'replyDoubt');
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
        try {
            $doubt = $this->doubtRepo->getDoubtById($doubtId);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load doubt right now.', $e, 'resolveDoubt');
        }
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        $isStaff = $this->isStaff($currentUserId);
        $isOwner = ($currentUserId === $doubt['student_id']);

        if (!$isOwner && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot resolve another student\'s doubt.'], 403);
        }

        if (!$isStaff) {
            $lessonObj = $this->courseRepo->getLessonById((int) $doubt['lesson_id']);
            $courseObj = $this->courseRepo->getCourseById((int) $doubt['course_id']);
            if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
                return new WP_REST_Response([
                    'error'   => 'unpublished',
                    'state'   => 'unpublished',
                    'message' => 'This lesson or course is no longer published.',
                ], 403);
            }
            if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
                return new WP_REST_Response([
                    'error'   => 'access_removed',
                    'state'   => 'access_removed',
                    'message' => 'Your access to this course is no longer active.',
                ], 403);
            }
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
                    'success'          => true,
                    'doubt'            => $updatedDoubt,
                    'is_replay'        => true,
                    'already_resolved' => true,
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
            return $this->internalErrorResponse('Unable to mark doubt as resolved right now.', $e, 'resolveDoubt');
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
        try {
            $doubt = $this->doubtRepo->getDoubtById($doubtId);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load doubt right now.', $e, 'reopenDoubt');
        }
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        $isStaff = $this->isStaff($currentUserId);
        $isOwner = ($currentUserId === $doubt['student_id']);

        if (!$isOwner && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot reopen another student\'s doubt.'], 403);
        }

        if (!$isStaff) {
            $lessonObj = $this->courseRepo->getLessonById((int) $doubt['lesson_id']);
            $courseObj = $this->courseRepo->getCourseById((int) $doubt['course_id']);
            if (!$lessonObj || !$courseObj || $lessonObj->status !== 'published' || $courseObj->status !== 'published') {
                return new WP_REST_Response([
                    'error'   => 'unpublished',
                    'state'   => 'unpublished',
                    'message' => 'This lesson or course is no longer published.',
                ], 403);
            }
            if (!$this->entitlementRepo->hasAccess($currentUserId, (string) $courseObj->product_code)) {
                return new WP_REST_Response([
                    'error'   => 'access_removed',
                    'state'   => 'access_removed',
                    'message' => 'Your access to this course is no longer active.',
                ], 403);
            }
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
                    'success'          => true,
                    'doubt'            => $updatedDoubt,
                    'is_replay'        => true,
                    'already_resolved' => true,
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
            return $this->internalErrorResponse('Unable to reopen doubt right now.', $e, 'reopenDoubt');
        }
    }

    /**
     * Staff/Admin inbox list with SLA stats, ageing buckets & total count.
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
        if ($request->get_param('priority')) {
            $filters['priority'] = sanitize_text_field((string) $request->get_param('priority'));
        }
        if ($request->get_param('sla_breached') !== null && $request->get_param('sla_breached') !== '') {
            $filters['sla_breached'] = (int) $request->get_param('sla_breached');
        }
        if ($request->get_param('ageing')) {
            $filters['ageing'] = sanitize_text_field((string) $request->get_param('ageing'));
        }
        if ($request->get_param('search')) {
            $filters['search'] = sanitize_text_field((string) $request->get_param('search'));
        }

        $limit = max(1, min(100, (int) ($request->get_param('limit') ?: 50)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));

        $doubts = $this->doubtRepo->getDoubtsInbox($filters, $limit, $offset);
        $total = $this->doubtRepo->countDoubtsInbox($filters);
        $slaService = new DoubtSlaService();

        return new WP_REST_Response([
            'success' => true,
            'doubts'  => $doubts,
            'total'   => $total,
            'limit'   => $limit,
            'offset'  => $offset,
            'stats'   => $slaService->getInboxSummaryStats($filters),
        ], 200);
    }

    /**
     * Staff assign tutor with assignment audit trail (`assigned_by`).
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
        $reason = sanitize_text_field((string) ($params['reason'] ?? 'Staff assignment'));

        // Validate assigned user has tutor or administrative privileges
        if ($tutorId <= 0 || !$this->isStaff($tutorId)) {
            return new WP_REST_Response([
                'error' => 'Invalid tutor ID: Assigned user must have tutor or administrative privileges.',
            ], 400);
        }

        $slaService = new DoubtSlaService();
        $assigned = $slaService->assignWithAudit($doubtId, $tutorId, $currentUserId, 'manual_assign', $reason);
        if (!$assigned) {
            return new WP_REST_Response(['error' => 'Failed to assign tutor.'], 500);
        }

        if (function_exists('do_action')) {
            do_action('cnm_admin_audit', 'doubt_assigned', [
                'doubt_id'    => $doubtId,
                'tutor_id'    => $tutorId,
                'assigned_by' => $currentUserId,
            ]);
        }

        $doubt = $this->doubtRepo->getDoubtById($doubtId);
        return new WP_REST_Response([
            'success' => true,
            'doubt'   => $doubt,
        ], 200);
    }

    /**
     * POST /courses/admin/doubts/{id}/priority
     */
    public function adminUpdatePriority(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }
        $doubtId = (int) $request->get_param('id');
        $params = $this->extractParams($request);
        $priority = sanitize_key((string) ($params['priority'] ?? 'normal'));

        $res = (new DoubtSlaService())->updatePriority($doubtId, $priority, $currentUserId);
        if (!$res) {
            return new WP_REST_Response(['error' => 'Doubt not found or invalid priority.'], 400);
        }
        return new WP_REST_Response(['success' => true, 'sla' => $res, 'doubt' => $this->doubtRepo->getDoubtById($doubtId)], 200);
    }

    /**
     * POST /courses/admin/doubts/{id}/escalate
     */
    public function adminEscalate(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }
        $doubtId = (int) $request->get_param('id');
        $params = $this->extractParams($request);
        $reason = sanitize_text_field((string) ($params['reason'] ?? 'Manual SLA escalation'));

        $escalated = (new DoubtSlaService())->escalateDoubt($doubtId, $currentUserId, $reason);
        if (!$escalated) {
            return new WP_REST_Response(['error' => 'Doubt not found.'], 404);
        }

        if (function_exists('do_action')) {
            do_action('cnm_admin_audit', 'doubt_escalated', [
                'doubt_id' => $doubtId,
                'actor_id' => $currentUserId,
                'reason'   => $reason,
            ]);
        }

        return new WP_REST_Response([
            'success' => true,
            'doubt'   => $this->doubtRepo->getDoubtById($doubtId),
        ], 200);
    }

    /**
     * POST /courses/admin/doubts/run-sla-escalation
     */
    public function adminRunSlaEscalation(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }
        $summary = (new DoubtSlaService())->runAutoEscalation($currentUserId);
        if (function_exists('do_action')) {
            do_action('cnm_admin_audit', 'doubt_sla_sweep', [
                'actor_id'        => $currentUserId,
                'escalated_count' => $summary['escalated_count'] ?? 0,
            ]);
        }
        return new WP_REST_Response(array_merge(['success' => true], $summary), 200);
    }

    /**
     * GET /courses/admin/doubts/{id}/audit
     */
    public function adminGetDoubtAudit(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }
        $doubtId = (int) $request->get_param('id');
        return new WP_REST_Response([
            'success' => true,
            'audit'   => (new DoubtSlaService())->getAuditTrail($doubtId),
        ], 200);
    }

    /**
     * GET /courses/admin/doubts/routing-rules
     */
    public function adminListRoutingRules(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }
        return new WP_REST_Response([
            'success' => true,
            'rules'   => (new DoubtSlaService())->getRoutingRules(),
        ], 200);
    }

    /**
     * POST /courses/admin/doubts/routing-rules
     */
    public function adminSaveRoutingRule(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->isStaff($currentUserId)) {
            return new WP_REST_Response(['error' => 'Forbidden: Staff access required.'], 403);
        }
        $params = $this->extractParams($request);
        $subject = sanitize_text_field((string) ($params['subject_name'] ?? ''));
        $defaultTutor = !empty($params['default_tutor_id']) ? (int) $params['default_tutor_id'] : null;
        $escTutor = !empty($params['escalation_tutor_id']) ? (int) $params['escalation_tutor_id'] : null;
        $slaHours = max(1, (int) ($params['sla_target_hours'] ?? 24));

        $res = (new DoubtSlaService())->saveRoutingRule($subject, $defaultTutor, $escTutor, $slaHours, $currentUserId);
        if (empty($res['success'])) {
            return new WP_REST_Response(['error' => 'Subject name is required.'], 400);
        }
        return new WP_REST_Response($res, 200);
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

    /**
     * GET /courses/mentor-chat/threads
     * Return student's direct mentor chat threads (strictly blocks guests, parents, observers).
     */
    public function mentorChatThreads(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $currentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        if (
            \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($currentUser)
            || (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($currentUserId))
        ) {
            return new WP_REST_Response(['error' => 'Forbidden: Mentor chat messages are confidential to the student and mentor.'], 403);
        }

        try {
            $threads = $this->doubtRepo->getMentorChatThreadsForStudent($currentUserId, 30);
            return new WP_REST_Response([
                'success' => true,
                'threads' => $threads,
            ], 200);
        } catch (Throwable $e) {
            return $this->internalErrorResponse('Unable to load mentor chat threads right now.', $e, 'mentorChatThreads');
        }
    }

    /**
     * POST /courses/mentor-chat/threads
     * Start a new Student <-> Mentor chat thread (reusing wp_cnm_doubts with reference_type = mentor_chat).
     */
    public function createMentorChatThread(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $nonce = $request->get_header('x_wp_nonce') ?: $request->get_param('_wpnonce');
        if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Invalid or expired security token.'], 403);
        }

        $currentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        if (
            \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($currentUser)
            || (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($currentUserId))
        ) {
            return new WP_REST_Response(['error' => 'Forbidden: Observer accounts cannot initiate mentor chats.'], 403);
        }

        $params = $this->extractParams($request);
        $title = trim(sanitize_text_field((string) ($params['title'] ?? '')));
        $message = trim(wp_kses_post((string) ($params['message'] ?? ($params['content'] ?? ''))));
        $subjectName = trim(sanitize_text_field((string) ($params['subject_name'] ?? 'Mentorship')));
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : ('mchat_' . wp_generate_uuid4());
        $courseId = max(0, (int) ($params['course_id'] ?? 0));
        $lessonId = max(0, (int) ($params['lesson_id'] ?? 0));

        if ($title === '' || $message === '') {
            return new WP_REST_Response(['error' => 'Thread topic and opening message are required.'], 400);
        }

        $this->entitlementRepo->beginTransaction();
        try {
            $created = $this->doubtRepo->createDoubt([
                'student_id'     => $currentUserId,
                'course_id'      => $courseId,
                'lesson_id'      => $lessonId,
                'subject_name'   => $subjectName !== '' ? $subjectName : 'Mentorship',
                'topic_name'     => 'Mentor Chat',
                'reference_type' => 'mentor_chat',
                'title'          => $title,
                'content'        => $message,
                'action_id'      => $actionId,
            ]);

            if (empty($created['is_replay'])) {
                $this->outboxService->enqueue(
                    $currentUserId,
                    'course_doubt',
                    'doubt_' . ($created['doubt_uid'] ?? $created['id']),
                    $actionId,
                    'mentor_chat_started',
                    [
                        'doubt_id'     => (int) $created['id'],
                        'doubt_uid'    => (string) ($created['doubt_uid'] ?? ''),
                        'student_id'   => $currentUserId,
                        'subject_name' => $subjectName,
                        'title'        => $title,
                        'timestamp'    => current_time('mysql'),
                    ]
                );
            }

            $this->entitlementRepo->commitTransaction();
            $threads = $this->doubtRepo->getMentorChatThreadsForStudent($currentUserId, 30);
            $matched = null;
            foreach ($threads as $t) {
                if ((int) ($t['id'] ?? 0) === (int) ($created['id'] ?? 0)) {
                    $matched = $t;
                    break;
                }
            }

            return new WP_REST_Response([
                'success' => true,
                'thread'  => $matched ?? $created,
            ], empty($created['is_replay']) ? 201 : 200);
        } catch (ActionConflictException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage(), 'conflict' => $e->getConflictDetails()], 409);
        } catch (InvalidArgumentException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            return $this->internalErrorResponse('Unable to start mentor chat right now.', $e, 'createMentorChatThread');
        }
    }

    /**
     * POST /courses/mentor-chat/threads/{id}/messages
     * Post a reply in a Student <-> Mentor chat thread (student owner or staff only).
     */
    public function postMentorChatMessage(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized: Login required.'], 401);
        }

        $nonce = $request->get_header('x_wp_nonce') ?: $request->get_param('_wpnonce');
        if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response(['error' => 'Invalid or expired security token.'], 403);
        }

        $currentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        if (
            \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($currentUser)
            || (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($currentUserId))
        ) {
            return new WP_REST_Response(['error' => 'Forbidden: Observer accounts cannot post to mentor chat.'], 403);
        }

        $threadId = (int) $request->get_param('id');
        $doubt = $threadId > 0 ? $this->doubtRepo->getDoubtById($threadId) : null;
        if (!$doubt) {
            return new WP_REST_Response(['error' => 'Mentor chat thread not found.'], 404);
        }

        $isStaff = $this->isStaff($currentUserId);
        $isOwner = ($currentUserId === (int) ($doubt['student_id'] ?? 0));
        if (!$isOwner && !$isStaff) {
            return new WP_REST_Response(['error' => 'Forbidden: Cannot access another student\'s mentor chat thread.'], 403);
        }

        $params = $this->extractParams($request);
        $message = trim(wp_kses_post((string) ($params['message'] ?? ($params['content'] ?? ''))));
        $actionId = !empty($params['action_id']) ? sanitize_text_field((string) $params['action_id']) : ('mmsg_' . wp_generate_uuid4());
        if ($message === '') {
            return new WP_REST_Response(['error' => 'Message content is required.'], 400);
        }

        $authorRole = $isStaff ? 'tutor' : 'student';
        $this->entitlementRepo->beginTransaction();
        try {
            $res = $this->doubtRepo->addReply($threadId, $currentUserId, $authorRole, $message, $actionId);
            if (empty($res['is_replay'])) {
                $this->outboxService->enqueue(
                    (int) $doubt['student_id'],
                    'course_doubt',
                    'doubt_' . ($doubt['doubt_uid'] ?? $threadId),
                    $actionId,
                    'mentor_chat_message',
                    [
                        'doubt_id'    => $threadId,
                        'reply_id'    => (int) ($res['id'] ?? ($res['reply']['id'] ?? 0)),
                        'author_id'   => $currentUserId,
                        'author_role' => $authorRole,
                        'timestamp'   => current_time('mysql'),
                    ]
                );
            }
            $this->entitlementRepo->commitTransaction();

            $replies = $this->doubtRepo->getRepliesForDoubt($threadId);
            $messages = [
                [
                    'id'          => 0,
                    'author_id'   => (int) ($doubt['student_id'] ?? 0),
                    'author_role' => 'student',
                    'content'     => (string) ($doubt['content'] ?? ''),
                    'created_at'  => (string) ($doubt['created_at'] ?? ''),
                ],
            ];
            foreach ($replies as $rep) {
                $messages[] = [
                    'id'          => (int) ($rep['id'] ?? 0),
                    'author_id'   => (int) ($rep['author_id'] ?? 0),
                    'author_role' => (string) ($rep['author_role'] ?? 'tutor'),
                    'content'     => (string) ($rep['content'] ?? ''),
                    'created_at'  => (string) ($rep['created_at'] ?? ''),
                ];
            }

            return new WP_REST_Response([
                'success'   => true,
                'is_replay' => !empty($res['is_replay']),
                'reply'     => $res['reply'] ?? $res,
                'messages'  => $messages,
            ], empty($res['is_replay']) ? 201 : 200);
        } catch (ActionConflictException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage(), 'conflict' => $e->getConflictDetails()], 409);
        } catch (InvalidArgumentException $e) {
            $this->entitlementRepo->rollbackTransaction();
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $this->entitlementRepo->rollbackTransaction();
            return $this->internalErrorResponse('Unable to send message right now.', $e, 'postMentorChatMessage');
        }
    }
}
