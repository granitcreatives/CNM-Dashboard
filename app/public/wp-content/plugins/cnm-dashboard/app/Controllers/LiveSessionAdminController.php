<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\LiveSession\Exceptions\LiveSessionNotFoundException;
use CNM\Dashboard\Services\LiveSession\LiveSessionService;
use Exception;
use InvalidArgumentException;
use WP_REST_Request;
use WP_REST_Response;

class LiveSessionAdminController {
    protected LiveSessionService $service;

    public function __construct(?LiveSessionService $service = null) {
        $this->service = $service ?: new LiveSessionService();
    }

    protected function checkAdminAuthorization(): ?WP_REST_Response {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }
        if (!\CNM\Dashboard\Services\Auth\AuthorizationService::canManageBatches()) {
            return new WP_REST_Response(['error' => 'Batch management capability (manage_cnm_batches) required.'], 403);
        }
        return null;
    }

    public function createSession(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $params = $request->get_json_params() ?: $request->get_body_params();
        $adminUserId = get_current_user_id();

        try {
            $session = $this->service->createSession($params, $adminUserId);
            return new WP_REST_Response($session, 201);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred while managing live sessions. Please try again.']);
        }
    }

    public function listSessions(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $filters = $request->get_params();
        $sessions = $this->service->listSessionsForAdmin($filters);
        return new WP_REST_Response(['sessions' => $sessions, 'count' => count($sessions)], 200);
    }

    public function getSession(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $id = (int) $request->get_param('id');
        try {
            $session = $this->service->getSessionDetailForAdmin($id);
            return new WP_REST_Response($session, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        }
    }

    public function updateSession(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $id = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $adminUserId = get_current_user_id();

        try {
            $session = $this->service->updateSession($id, $params, $adminUserId);
            return new WP_REST_Response($session, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred while managing live sessions. Please try again.']);
        }
    }

    public function cancelSession(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $id = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $reason = !empty($params['reason']) ? (string)$params['reason'] : 'Cancelled by administrator.';
        $adminUserId = get_current_user_id();

        try {
            $session = $this->service->cancelSession($id, $reason, $adminUserId);
            return new WP_REST_Response($session, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred while managing live sessions. Please try again.']);
        }
    }

    public function listRegistrations(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $id = (int) $request->get_param('id');
        $repo = new \CNM\Dashboard\Database\LiveSessionRepository();
        $registrations = $repo->listRegistrations($id);
        return new WP_REST_Response(['registrations' => $registrations, 'count' => count($registrations)], 200);
    }

    public function markAttendance(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $sessionId = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $studentId = (int) ($params['student_id'] ?? 0);
        $adminUserId = get_current_user_id();

        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'A valid student_id is required.'], 400);
        }

        try {
            $record = $this->service->markAttendance($sessionId, $studentId, $adminUserId, $params);
            return new WP_REST_Response($record, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred while managing live sessions. Please try again.']);
        }
    }

    public function listAttendance(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $sessionId = (int) $request->get_param('id');
        $repo = new \CNM\Dashboard\Database\LiveSessionRepository();
        $attendance = $repo->listAttendance($sessionId);
        return new WP_REST_Response(['attendance' => $attendance, 'count' => count($attendance)], 200);
    }

    public function updateRecording(WP_REST_Request $request): WP_REST_Response {
        $authError = $this->checkAdminAuthorization();
        if ($authError) return $authError;

        $sessionId = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $recordingUrl = !empty($params['recording_url']) ? (string)$params['recording_url'] : null;
        $recordingPasscode = !empty($params['recording_passcode']) ? (string)$params['recording_passcode'] : null;
        $resources = isset($params['resources']) && is_array($params['resources']) ? $params['resources'] : null;
        $adminUserId = get_current_user_id();

        try {
            $session = $this->service->updateRecordingAndResources($sessionId, $recordingUrl, $recordingPasscode, $resources, $adminUserId);
            return new WP_REST_Response($session, 200);
        } catch (LiveSessionNotFoundException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 404);
        } catch (Exception $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred while managing live sessions. Please try again.']);
        }
    }

    public function showAdminLiveSessionsWeb(): void {
        if (!\CNM\Dashboard\Services\Auth\AuthorizationService::canManageBatches()) {
            wp_die('Access Denied. You do not have permissions to view this Administration page.', 'Forbidden', ['response' => 403]);
        }

        $templatePath = dirname(__DIR__, 2) . '/templates/admin/live-sessions.php';
        if (file_exists($templatePath)) {
            require $templatePath;
        } else {
            echo "<h2>Live Sessions Admin template not found.</h2>";
        }
    }
}
