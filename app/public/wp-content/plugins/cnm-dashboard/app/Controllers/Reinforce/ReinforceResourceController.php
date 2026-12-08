<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Reinforce;

use CNM\Dashboard\Services\Reinforce\ReinforceResourceService;
use CNM\Dashboard\Exceptions\ActionConflictException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REINFORCE Resource & Doubt Controller (Slice 5)
 *
 * Web:
 *  - GET /dashboard/reinforce/resources
 * REST (/wp-json/cnm-dashboard/v1):
 *  - GET    /reinforce/resources
 *  - GET    /reinforce/resources/{uid}
 *  - POST   /reinforce/resources/{uid}/bookmark
 *  - DELETE /reinforce/resources/bookmarks/{id}
 *  - GET    /reinforce/doubts
 *  - POST   /reinforce/doubts
 *  - GET    /reinforce/doubts/drafts
 *  - POST   /reinforce/doubts/drafts
 *  - DELETE /reinforce/doubts/drafts/{draftUid}
 *
 * Reuses ReinforceWorkspaceController::authorizeAccess (401 unauth / 403 parent write / 403 cross-student / entitlement).
 */
class ReinforceResourceController extends ReinforceWorkspaceController {
    protected ReinforceResourceService $resourceService;

    public function __construct(?ReinforceResourceService $resourceService = null) {
        parent::__construct();
        $this->resourceService = $resourceService ?? (function_exists('cnm_app') ? cnm_app(ReinforceResourceService::class) : new ReinforceResourceService());
    }

    protected function fail(Throwable $e): WP_REST_Response {
        if ($e instanceof InvalidArgumentException) {
            return new WP_REST_Response(['status' => 'error', 'message' => $e->getMessage()], 400);
        }
        if ($e instanceof ActionConflictException) {
            return new WP_REST_Response(['status' => 'error', 'error_code' => 'action_conflict', 'message' => $e->getMessage()], 409);
        }
        if ($e instanceof RuntimeException) {
            $code = $e->getCode() >= 400 && $e->getCode() <= 503 ? (int) $e->getCode() : 500;
            if ($code >= 500) {
                cnm_log_server_exception($e, __METHOD__);
                return new WP_REST_Response(['status' => 'error', 'message' => 'An unexpected server error occurred. Please try again.'], $code);
            }
            return new WP_REST_Response(['status' => 'error', 'message' => $e->getMessage()], $code);
        }
        return cnm_server_error_response($e, __METHOD__, ['status' => 'error', 'message' => 'An unexpected server error occurred. Please try again.']);
    }

    /**
     * Web page: /dashboard/reinforce/resources
     */
    public function showResourcesWeb(): void {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess(null, false, true, 'reinforce_resources_preview');
        if ($err !== null) {
            wp_die(esc_html((string) ($err->get_data()['message'] ?? 'Access denied.')), 'Unauthorized', ['response' => $err->get_status()]);
            exit;
        }

        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext((string) ($_GET['return_to'] ?? ''));

        $filters = [
            'subject' => sanitize_key($_GET['subject'] ?? 'all'),
            'chapter' => sanitize_text_field($_GET['chapter'] ?? 'all'),
            'type'    => sanitize_key($_GET['type'] ?? 'all'),
            'q'       => sanitize_text_field($_GET['q'] ?? ''),
        ];

        $includeFixtures = isset($_GET['include_fixtures']) && $_GET['include_fixtures'] === '1';

        try {
            $data = $this->resourceService->getResourcesHubData($targetStudentId, $filters, $isParentViewer, $returnKey, $includeFixtures);
        } catch (RuntimeException $e) {
            if ($e->getCode() === 503) {
                wp_die('Service Unavailable: Reinforce resources schema is not installed.', 'Service Unavailable', ['response' => 503]);
            }
            throw $e;
        }

        $viewData = array_merge($data, [
            'title'           => 'CNM REINFORCE · Reference Library & Doubts',
            'breadcrumb'      => 'Workspace / REINFORCE / Resources',
            'context'         => 'reinforce',
            'active_target'   => 'resources',
            'studentId'       => $targetStudentId,
            'return_to'       => $returnKey,
            'return_to_label' => $returnLabel,
            'return_to_url'   => $returnUrl,
        ]);

        if ($this->view !== null) {
            echo $this->view->render('reinforce/resources', $viewData, 'layouts/student-shell');
        } else {
            echo cnm_view('reinforce/resources', $viewData);
        }
    }

    /**
     * Web page: /dashboard/reinforce/doubts
     */
    public function showDoubtsWeb(): void {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess(null, false, true);
        if ($err !== null) {
            wp_die(esc_html((string) ($err->get_data()['message'] ?? 'Access denied.')), 'Unauthorized', ['response' => $err->get_status()]);
            exit;
        }

        $statusFilter = !empty($_GET['status']) ? sanitize_key($_GET['status']) : '';

        $rawDoubts = [];
        $totalDoubtsCount = 0;
        $resolvedDoubtsCount = 0;
        $openDoubtsCount = 0;
        $answeredDoubtsCount = 0;

        if ($targetStudentId > 0) {
            $doubtRepo = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\DoubtRepository::class) : null;
            if ($doubtRepo) {
                try {
                    $allDoubts = $doubtRepo->getDoubtsForStudent($targetStudentId, ['doubt_type' => 'execution'], 100);
                    $totalDoubtsCount = count($allDoubts);
                    foreach ($allDoubts as $d) {
                        $st = strtolower((string) ($d['status'] ?? 'open'));
                        if (in_array($st, ['resolved', 'closed'], true)) {
                            $resolvedDoubtsCount++;
                        } elseif ($st === 'answered') {
                            $answeredDoubtsCount++;
                        } else {
                            $openDoubtsCount++;
                        }
                    }
                    if ($statusFilter && in_array($statusFilter, ['open', 'answered', 'resolved', 'reopened'], true)) {
                        $rawDoubts = array_values(array_filter($allDoubts, function($d) use ($statusFilter) {
                            return strtolower((string) ($d['status'] ?? '')) === $statusFilter;
                        }));
                    } else {
                        $rawDoubts = $allDoubts;
                    }
                } catch (\Throwable $e) {
                    $rawDoubts = [];
                }
            }
        }

        $studentDoubts = $isParentViewer ? [] : $rawDoubts;

        $selectableLessons = [];
        if ($targetStudentId > 0) {
            global $wpdb;
            if (!empty($wpdb)) {
                $courseFilter = \CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c');
                $reinforceLessons = $wpdb->get_results("SELECT l.id, l.title, l.course_id, c.title as course_title FROM {$wpdb->prefix}cnm_course_lessons l JOIN {$wpdb->prefix}cnm_courses c ON c.id = l.course_id WHERE c.product_code = 'reinforce' AND c.status = 'published' AND l.status = 'published'{$courseFilter} ORDER BY c.id ASC, l.sort_order ASC, l.id ASC", ARRAY_A);
                if (!empty($reinforceLessons)) {
                    foreach ($reinforceLessons as $rl) {
                        $selectableLessons[] = [
                            'course_id'    => (int) $rl['course_id'],
                            'course_title' => (string) $rl['course_title'],
                            'lesson_id'    => (int) $rl['id'],
                            'lesson_title' => (string) $rl['title'],
                        ];
                    }
                }
            }
        }

        $hasAccess = user_can($targetStudentId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->entRepo !== null && ($this->entRepo->hasAccess($targetStudentId, 'reinforce') || $this->entRepo->hasAccess($targetStudentId, 'full_cnm')));

        if (!$hasAccess && function_exists('status_header')) {
            status_header(403);
        }

        $viewData = [
            'title'               => 'Execution Doubts — CNM REINFORCE',
            'breadcrumb'          => 'Workspace / Practice / Execution Doubts',
            'context'             => 'reinforce',
            'active_target'       => 'reinforce_doubts',
            'studentId'           => $targetStudentId,
            'has_access'          => $hasAccess,
            'isParentViewer'      => $isParentViewer,
            'isParentReadOnly'    => $isParentViewer,
            'doubts'              => $studentDoubts,
            'selectableLessons'   => $selectableLessons,
            'totalDoubtsCount'    => $totalDoubtsCount,
            'openDoubtsCount'     => $openDoubtsCount,
            'answeredDoubtsCount' => $answeredDoubtsCount,
            'resolvedDoubtsCount' => $resolvedDoubtsCount,
            'activeStatusFilter'  => $statusFilter ?: 'all',
            'prefillLessonId'     => !empty($_GET['lesson_id']) ? (int) $_GET['lesson_id'] : 0,
            'prefillTopic'        => !empty($_GET['topic']) ? sanitize_text_field((string)$_GET['topic']) : '',
        ];

        if ($this->view !== null) {
            echo $this->view->render('reinforce/doubts', $viewData, 'layouts/student-shell');
        } else {
            echo cnm_view('reinforce/doubts', $viewData);
        }
    }

    /**
     * REST: GET /reinforce/resources
     */
    public function listResources(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err, $isParentViewer] = $this->authorizeAccess($request, false, false, 'reinforce_resources_preview');
        if ($err !== null) {
            return $err;
        }

        $filters = [
            'subject' => sanitize_key((string) ($request->get_param('subject') ?: 'all')),
            'chapter' => sanitize_text_field((string) ($request->get_param('chapter') ?: 'all')),
            'type'    => sanitize_key((string) ($request->get_param('type') ?: 'all')),
            'q'       => sanitize_text_field((string) ($request->get_param('q') ?: '')),
        ];

        $returnTo = $request->get_param('return_to') ? sanitize_text_field((string) $request->get_param('return_to')) : null;
        $includeFixtures = (bool) $request->get_param('include_fixtures');

        try {
            $data = $this->resourceService->getResourcesHubData($studentId, $filters, $isParentViewer, $returnTo, $includeFixtures);
            return new WP_REST_Response(['status' => 'ok', 'data' => $data], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: GET /reinforce/resources/{uid}
     */
    public function getResource(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err, $isParentViewer] = $this->authorizeAccess($request, false, false, 'reinforce_resources_preview');
        if ($err !== null) {
            return $err;
        }

        $uid = sanitize_text_field((string) $request->get_param('uid'));
        try {
            $res = $this->resourceService->getResourceDetail($studentId, $uid, $isParentViewer);
            if (!$res) {
                return new WP_REST_Response(['status' => 'error', 'message' => 'Resource not found.'], 404);
            }
            return new WP_REST_Response(['status' => 'ok', 'resource' => $res], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /reinforce/resources/{uid}/bookmark
     */
    public function bookmarkResource(WP_REST_Request $request): WP_REST_Response {
        // Enforce strict student write (parents get 403)
        [$studentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $uid = sanitize_text_field((string) $request->get_param('uid'));
        $note = $request->get_param('note') !== null ? sanitize_textarea_field((string) $request->get_param('note')) : null;
        $actionId = sanitize_text_field((string) ($request->get_param('action_id') ?: ('bm_' . wp_generate_uuid4())));

        try {
            $res = $this->resourceService->bookmarkResource($studentId, $uid, $note, $actionId);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: DELETE /reinforce/resources/bookmarks/{id}
     */
    public function removeBookmark(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $bId = (int) $request->get_param('id');
        try {
            $ok = $this->resourceService->removeBookmark($studentId, $bId);
            return new WP_REST_Response(['status' => 'ok', 'deleted' => $ok], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: DELETE /reinforce/resources/{uid}/bookmark
     */
    public function unbookmarkResource(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $uid = sanitize_text_field((string) $request->get_param('uid'));
        try {
            $ok = $this->resourceService->removeBookmarkByResourceUid($studentId, $uid);
            return new WP_REST_Response(['status' => 'ok', 'unbookmarked' => true, 'deleted' => $ok], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: GET /reinforce/doubts
     */
    public function listDoubts(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        // Parent privacy guard: parents cannot read student doubt contents
        if ($isParentViewer) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'parent_read_forbidden',
                'message'    => 'Academic doubts are private to the student and authorized support.',
            ], 403);
        }

        try {
            $doubts = $this->resourceService->getResourcesHubData($studentId, [], false);
            return new WP_REST_Response(['status' => 'ok', 'doubts' => $doubts['doubts']], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /reinforce/doubts
     */
    public function submitDoubt(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $params = $request->get_json_params() ?: $request->get_params();
        try {
            $res = $this->resourceService->submitContextualDoubt($studentId, $params);
            return new WP_REST_Response($res, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: GET /reinforce/doubts/drafts
     */
    public function getDrafts(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        if ($isParentViewer) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'private_draft_owner_only',
                'message'    => 'Drafts are private to the student.',
            ], 403);
        }

        $lessonId = (int) ($request->get_param('lesson_id') ?: 1);
        try {
            $drafts = $this->resourceService->getDrafts($studentId, $lessonId);
            return new WP_REST_Response(['status' => 'ok', 'drafts' => $drafts], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: POST /reinforce/doubts/drafts
     */
    public function saveDraft(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('lesson_id') ?: 1);
        $params = $request->get_json_params() ?: $request->get_params();

        try {
            $res = $this->resourceService->saveDraft($studentId, $lessonId, $params);
            return new WP_REST_Response(['status' => 'ok', 'draft' => $res], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    /**
     * REST: DELETE /reinforce/doubts/drafts/{draftUid}
     */
    public function deleteDraft(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $lessonId = (int) ($request->get_param('lesson_id') ?: 1);
        $draftUid = sanitize_text_field((string) $request->get_param('draftUid'));

        try {
            $ok = $this->resourceService->deleteDraft($studentId, $lessonId, $draftUid);
            return new WP_REST_Response(['status' => 'ok', 'deleted' => $ok], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
