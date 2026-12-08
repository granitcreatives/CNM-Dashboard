<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\LiveSession\Exceptions\DuplicateRegistrationException;
use CNM\Dashboard\Services\LiveSession\Exceptions\LiveSessionNotFoundException;
use CNM\Dashboard\Services\LiveSession\Exceptions\SessionCapacityExceededException;
use CNM\Dashboard\Services\LiveSession\Exceptions\UnauthorizedAudienceException;
use CNM\Dashboard\Services\LiveSession\LiveSessionService;
use Exception;
use InvalidArgumentException;
use RuntimeException;
use WP_REST_Request;
use WP_REST_Response;

class LiveSessionStudentController {
    protected LiveSessionService $service;

    public function __construct(?LiveSessionService $service = null) {
        $this->service = $service ?: new LiveSessionService();
    }

    protected function getAuthenticatedStudentId(): int {
        $userId = get_current_user_id();
        return $userId > 0 ? $userId : 0;
    }

    public function listUpcoming(WP_REST_Request $request): WP_REST_Response {
        $studentId = $this->getAuthenticatedStudentId();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $filters = $request->get_params();
        $sessions = $this->service->getUpcomingSessionsForStudent($studentId, $filters);
        return new WP_REST_Response(['sessions' => $sessions, 'count' => count($sessions)], 200);
    }

    public function getSessionDetail(WP_REST_Request $request): WP_REST_Response {
        $studentId = $this->getAuthenticatedStudentId();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $id = (int) $request->get_param('id');
        try {
            $session = $this->service->getSessionDetailForStudent($id, $studentId);
            return new WP_REST_Response($session, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (UnauthorizedAudienceException $e) {
            return new WP_REST_Response([
                'error'  => $e->getMessage(),
                'reason' => $e->getReason(),
            ], 403);
        }
    }

    public function register(WP_REST_Request $request): WP_REST_Response {
        $studentId = $this->getAuthenticatedStudentId();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $sessionId = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();

        // Enforce stable action identity for retry/idempotency safety
        $actionId = !empty($params['action_id'])
            ? sanitize_text_field((string)$params['action_id'])
            : "reg_sess_{$sessionId}_{$studentId}";

        try {
            $registration = $this->service->registerStudent($sessionId, $studentId, $actionId, $params);
            return new WP_REST_Response($registration, 201);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (UnauthorizedAudienceException $e) {
            return new WP_REST_Response([
                'error'  => $e->getMessage(),
                'reason' => $e->getReason(),
            ], 403);
        } catch (SessionCapacityExceededException $e) {
            return new WP_REST_Response([
                'error'    => $e->getMessage(),
                'capacity' => $e->getCapacity(),
            ], 409);
        } catch (DuplicateRegistrationException $e) {
            return new WP_REST_Response([
                'error' => $e->getMessage(),
            ], 409);
        } catch (RuntimeException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred while registering for the live session. Please try again.']);
        }
    }

    public function cancelRegistration(WP_REST_Request $request): WP_REST_Response {
        $studentId = $this->getAuthenticatedStudentId();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $sessionId = (int) $request->get_param('id');
        try {
            $cancelled = $this->service->cancelStudentRegistration($sessionId, $studentId);
            return new WP_REST_Response(['success' => $cancelled], 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (UnauthorizedAudienceException $e) {
            return new WP_REST_Response([
                'error'  => $e->getMessage(),
                'reason' => $e->getReason(),
            ], 403);
        }
    }

    public function getJoinLink(WP_REST_Request $request): WP_REST_Response {
        $studentId = $this->getAuthenticatedStudentId();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $sessionId = (int) $request->get_param('id');
        try {
            $access = $this->service->getJoinLinkForStudent($sessionId, $studentId);
            return new WP_REST_Response($access, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (UnauthorizedAudienceException $e) {
            return new WP_REST_Response([
                'error'  => $e->getMessage(),
                'reason' => $e->getReason(),
            ], 403);
        }
    }

    public function getRecording(WP_REST_Request $request): WP_REST_Response {
        $studentId = $this->getAuthenticatedStudentId();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $sessionId = (int) $request->get_param('id');
        try {
            $access = $this->service->getRecordingAndResourcesForStudent($sessionId, $studentId);
            return new WP_REST_Response($access, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (UnauthorizedAudienceException $e) {
            return new WP_REST_Response([
                'error'  => $e->getMessage(),
                'reason' => $e->getReason(),
            ], 403);
        }
    }

    public function showStudentLiveSessionsWeb(): void {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        $assets = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\AssetManager::class) : null;
        $view = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\App\View::class) : null;

        if ($view) {
            echo $view->render('dashboard/live-sessions', [
                'title'         => 'Live Sessions & Masterclasses - CNM Student OS',
                'breadcrumb'    => 'Workspace / Live Sessions',
                'active_target' => 'sessions',
                'studentId'     => $userId,
                'app_css_url'   => $assets ? $assets->getStyleUrl('css/app.css') : '',
                'app_js_url'    => $assets ? $assets->getScriptUrl('js/app.js') : '',
            ], 'layouts/student-shell');
        } else {
            $templatePath = dirname(__DIR__, 2) . '/templates/dashboard/live-sessions.php';
            if (file_exists($templatePath)) {
                require $templatePath;
            } else {
                echo "<h2>Live Sessions Student template not found.</h2>";
            }
        }
    }
}
