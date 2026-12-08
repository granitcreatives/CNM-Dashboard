<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Learning\RevisionFlashcardService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for the Student Revision Scheduler, Active-Recall Flashcards,
 * Notes Vault, and Offline Study Pack manifests.
 */
class LearningFlashcardController
{
    protected RevisionFlashcardService $service;
    protected View $view;

    public function __construct(?RevisionFlashcardService $service = null, ?View $view = null)
    {
        $this->service = $service ?? new RevisionFlashcardService();
        $this->view = $view ?? (function_exists('cnm_app')
            ? cnm_app(View::class)
            : new View(defined('CNM_DASHBOARD_DIR') ? CNM_DASHBOARD_DIR . 'templates' : dirname(__DIR__, 2) . '/templates'));
    }

    /**
     * Web view: /dashboard/revision & /dashboard/flashcards
     */
    public function showRevisionWorkspace(): void
    {
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url());
            exit;
        }

        $studentId = $this->resolveWebStudentId($currentUserId);
        $user = get_userdata($studentId);
        $workspace = $this->service->getWorkspaceData($studentId);

        $viewData = [
            'active_target' => 'revision',
            'breadcrumb'    => 'Workspace / Revision & Flashcards',
            'title'         => 'Revision & Flashcards — CNM',
            'student'       => [
                'id'           => $studentId,
                'display_name' => $user ? (string) $user->display_name : 'Student',
            ],
            'stats'          => $workspace['stats'],
            'deck'           => $workspace['deck'],
            'notes'          => $workspace['notes'],
            'loop_telemetry' => $workspace['loop_telemetry'],
            'offline_packs'  => $workspace['offline_packs'],
            'overviewUrl'    => home_url('/dashboard'),
            'restNonce'      => wp_create_nonce('wp_rest'),
            'restBase'       => rest_url('cnm-dashboard/v1/learning'),
            'isObserver'     => $this->isObserverOrParent($currentUserId, $studentId),
        ];

        echo $this->view->render('dashboard/journey-page', $viewData, 'layouts/student-shell');
    }

    /**
     * Web JSON endpoint (non-wp-json so Service Worker can cache offline packs explicitly):
     * GET /dashboard/learning/offline-pack/{id}
     */
    public function serveOfflinePackBundle($params = []): void
    {
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            wp_send_json_error(['message' => 'Authentication required.'], 401);
            return;
        }
        $lessonId = is_array($params) ? (int) ($params['id'] ?? 0) : (int) $params;
        if ($lessonId <= 0) {
            $lessonId = (int) get_query_var('lesson_id', 0);
        }
        $studentId = $this->resolveWebStudentId($currentUserId);
        $bundle = $this->service->getOfflinePackBundle($studentId, $lessonId);
        if (!$bundle) {
            wp_send_json_error(['message' => 'Study pack not found or unavailable.'], 404);
            return;
        }
        header('Cache-Control: private, max-age=3600');
        wp_send_json_success($bundle, 200);
    }

    public function getWorkspace(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, false);
        if (is_wp_error($auth)) {
            return $auth;
        }
        return new WP_REST_Response([
            'success' => true,
            'data'    => $this->service->getWorkspaceData($auth['student_id']),
        ], 200);
    }

    public function createFlashcard(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, true);
        if (is_wp_error($auth)) {
            return $auth;
        }

        $params = $this->extractParams($request);
        try {
            $item = $this->service->createFlashcard($auth['student_id'], $params);
            return new WP_REST_Response([
                'success' => true,
                'item'    => $item,
                'deck'    => $this->service->getWorkspaceData($auth['student_id'])['deck'],
            ], 201);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => 422]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'Failed to create flashcard.');
        }
    }

    public function rateFlashcard(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, true);
        if (is_wp_error($auth)) {
            return $auth;
        }

        $itemUid = sanitize_text_field((string) $request->get_param('uid'));
        $params = $this->extractParams($request);
        $rating = sanitize_text_field((string) ($params['rating'] ?? ($params['recall_result'] ?? '')));
        $submissionId = sanitize_text_field((string) ($params['submission_id'] ?? ('fc_' . wp_generate_uuid4())));
        $customNextDate = !empty($params['next_review_date']) ? sanitize_text_field((string) $params['next_review_date']) : null;

        try {
            $res = $this->service->rateFlashcard($auth['student_id'], $itemUid, $rating, $submissionId, $customNextDate);
            return new WP_REST_Response($res, 200);
        } catch (InvalidArgumentException $e) {
            $argCode = (int) $e->getCode();
            $httpStatus = ($argCode >= 400 && $argCode < 500) ? $argCode : 422;
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => $httpStatus]);
        } catch (Throwable $e) {
            $errCode = (int) $e->getCode();
            if ($errCode === 403) {
                return new WP_Error('flashcard_rate_conflict', $e->getMessage(), ['status' => 403]);
            }
            if ($errCode === 409) {
                return new WP_Error('flashcard_rate_conflict', $e->getMessage(), ['status' => 409]);
            }
            return cnm_server_wp_error($e, __METHOD__, 'Failed to record flashcard rating.');
        }
    }

    public function listNotes(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, false);
        if (is_wp_error($auth)) {
            return $auth;
        }

        $subject = $request->get_param('subject');
        $search = (string) ($request->get_param('q') ?? '');

        return new WP_REST_Response([
            'success' => true,
            'notes'   => $this->service->listNotes($auth['student_id'], $subject !== null ? (string) $subject : null, $search),
        ], 200);
    }

    public function saveNote(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, true);
        if (is_wp_error($auth)) {
            return $auth;
        }

        $params = $this->extractParams($request);
        try {
            $note = $this->service->saveNote($auth['student_id'], $params);
            return new WP_REST_Response([
                'success' => true,
                'note'    => $note,
            ], empty($params['note_uid']) ? 201 : 200);
        } catch (InvalidArgumentException $e) {
            return new WP_Error('invalid_param', $e->getMessage(), ['status' => 422]);
        } catch (Throwable $e) {
            return cnm_server_wp_error($e, __METHOD__, 'Failed to save study note.');
        }
    }

    public function togglePinNote(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, true);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $uid = sanitize_text_field((string) $request->get_param('uid'));
        $note = $this->service->togglePinNote($auth['student_id'], $uid);
        if (!$note) {
            return new WP_Error('not_found', 'Study note not found.', ['status' => 404]);
        }
        return new WP_REST_Response(['success' => true, 'note' => $note], 200);
    }

    public function deleteNote(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, true);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $uid = sanitize_text_field((string) $request->get_param('uid'));
        $deleted = $this->service->deleteNote($auth['student_id'], $uid);
        if (!$deleted) {
            return new WP_Error('not_found', 'Study note not found.', ['status' => 404]);
        }
        return new WP_REST_Response(['success' => true], 200);
    }

    public function getOfflinePacks(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, false);
        if (is_wp_error($auth)) {
            return $auth;
        }
        return new WP_REST_Response([
            'success' => true,
            'packs'   => $this->service->getOfflinePacksForStudent($auth['student_id']),
        ], 200);
    }

    public function getOfflinePackBundle(WP_REST_Request $request)
    {
        $auth = $this->authenticateRequest($request, false);
        if (is_wp_error($auth)) {
            return $auth;
        }
        $lessonId = (int) $request->get_param('id');
        $bundle = $this->service->getOfflinePackBundle($auth['student_id'], $lessonId);
        if (!$bundle) {
            return new WP_Error('not_found', 'Study pack not found or unavailable.', ['status' => 404]);
        }
        return new WP_REST_Response([
            'success' => true,
            'bundle'  => $bundle,
        ], 200);
    }

    protected function resolveWebStudentId(int $currentUserId): int
    {
        if (isset($_COOKIE['cnm_admin_switched_student_id']) && is_numeric($_COOKIE['cnm_admin_switched_student_id'])) {
            $switchedId = (int) $_COOKIE['cnm_admin_switched_student_id'];
            if ($switchedId > 0 && current_user_can('manage_options')) {
                return $switchedId;
            }
        }
        return $currentUserId;
    }

    protected function isObserverOrParent(int $actorId, int $studentId): bool
    {
        $user = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        if (AuthorizationService::isParentUser($user)) {
            return true;
        }
        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return true;
        }
        return $actorId !== $studentId && !current_user_can('manage_options');
    }

    protected function authenticateRequest(WP_REST_Request $request, bool $isWrite)
    {
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($currentUserId <= 0) {
            return new WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }

        if ($isWrite) {
            $nonce = $request->get_header('x_wp_nonce') ?: $request->get_param('_wpnonce');
            if (empty($nonce) || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
                return new WP_Error('rest_forbidden_context', 'Invalid or expired security token.', ['status' => 403]);
            }
        }

        $paramStudentId = $request->get_param('student_id');
        $studentId = ($paramStudentId !== null && is_numeric($paramStudentId))
            ? (int) $paramStudentId
            : $currentUserId;

        $currentUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isParent = AuthorizationService::isParentUser($currentUser);

        if ($isWrite && ($isParent || (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($currentUserId)))) {
            return new WP_Error('rest_forbidden', 'Observer accounts have read-only access.', ['status' => 403]);
        }

        if ($studentId !== $currentUserId) {
            $isSwitched = $isAdmin
                && isset($_COOKIE['cnm_admin_switched_student_id'])
                && (int) $_COOKIE['cnm_admin_switched_student_id'] === $studentId;

            if ($isWrite) {
                if (!$isAdmin && !$isSwitched) {
                    return new WP_Error('rest_cannot_modify', 'Cannot modify another student\'s learning data.', ['status' => 403]);
                }
            } else {
                $isAuthorizedParent = $isParent && AuthorizationService::checkParentMapping($currentUserId, $studentId);
                if (!$isAdmin && !$isSwitched && !$isAuthorizedParent) {
                    return new WP_Error('rest_cannot_view', 'Cannot access another student\'s learning data.', ['status' => 403]);
                }
            }
        }

        return [
            'user_id'    => $currentUserId,
            'student_id' => $studentId,
        ];
    }

    protected function extractParams(WP_REST_Request $request): array
    {
        $json = $request->get_json_params();
        if (is_array($json) && !empty($json)) {
            return $json;
        }
        $params = $request->get_params();
        return is_array($params) ? $params : [];
    }
}
