<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Connected Mentoring Workflow Controller
 *
 * Exposes:
 *  - Student review sharing & deliberate suggestion-to-planner scheduling
 *  - Assignment-enforced mentor retrieval & feedback/next-action submission
 *  - Web route `/admin/mentoring` for assigned mentors and tutors
 */
class MentorWorkflowController {
    protected MentorWorkflowService $service;
    protected ?View $view;

    public function __construct(?MentorWorkflowService $service = null, ?View $view = null) {
        $this->service = $service ?: ((function_exists('cnm_app') ? cnm_app(MentorWorkflowService::class) : null) ?: new MentorWorkflowService());
        $this->view    = $view ?: (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    protected function extractParams(WP_REST_Request $request): array {
        $json = $request->get_json_params();
        $body = $request->get_body_params();
        $url  = $request->get_url_params();
        $q    = $request->get_query_params();
        return array_merge(
            is_array($q) ? $q : [],
            is_array($body) ? $body : [],
            is_array($json) ? $json : [],
            is_array($url) ? $url : []
        );
    }

    protected function fail(string $code, string $message, int $status): WP_REST_Response {
        return new WP_REST_Response([
            'success' => false,
            'error'   => $code,
            'message' => $message,
        ], $status);
    }

    protected function mapException(Throwable $ex, string $fallbackMessage): WP_REST_Response {
        if ($ex instanceof InvalidArgumentException) {
            return $this->fail('invalid_request', $ex->getMessage(), 400);
        }
        if ($ex instanceof RuntimeException) {
            $status = (int) $ex->getCode();
            $msg = $ex->getMessage();
            if (strpos($msg, MentorWorkflowService::ERR_NO_MENTOR_ASSIGNED . ':') === 0) {
                $cleanMsg = trim(substr($msg, strlen(MentorWorkflowService::ERR_NO_MENTOR_ASSIGNED . ':')));
                return $this->fail('no_mentor_assigned', $cleanMsg, 409);
            }
            if ($status === 401) {
                return $this->fail('unauthorized', $msg, 401);
            }
            if ($status === 403) {
                return $this->fail('forbidden', $msg, 403);
            }
            if ($status === 404) {
                return $this->fail('not_found', $msg, 404);
            }
            if ($status === 409) {
                return $this->fail('conflict', $msg, 409);
            }
            return $this->fail('server_error', $fallbackMessage, 500);
        }
        return $this->fail('server_error', $fallbackMessage, 500);
    }

    /**
     * Strict student-owner authorization for student mentoring actions.
     * Parents, other students, and mentor/staff accounts cannot act as another student or read their private reviews here.
     *
     * @return array{0:int,1:?WP_REST_Response}
     */
    protected function authorizeStudentOwner(WP_REST_Request $request): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [0, $this->fail('unauthorized', 'Authentication required.', 401)];
        }

        $user  = wp_get_current_user();
        $roles = (array) ($user ? $user->roles : []);

        if (in_array('parent', $roles, true)) {
            return [0, $this->fail('forbidden', 'Parent accounts do not have access to private weekly reviews or mentor feedback.', 403)];
        }

        if (OnboardingJourneyService::isEligibleMentor($user) && !in_array('student', $roles, true)) {
            return [0, $this->fail('forbidden', 'Student account required.', 403)];
        }

        $isStudent = in_array('student', $roles, true)
            || in_array('subscriber', $roles, true)
            || user_can($currentUserId, 'cnm_view_student_dashboard');
        if (!$isStudent) {
            return [0, $this->fail('forbidden', 'Student account required.', 403)];
        }

        $params = $this->extractParams($request);
        foreach (['student_id', 'target_student_id'] as $key) {
            if (isset($params[$key]) && $params[$key] !== '' && (int) $params[$key] !== $currentUserId) {
                return [0, $this->fail('forbidden', 'Access denied: cannot access another student\'s mentoring records.', 403)];
            }
        }

        return [$currentUserId, null];
    }

    /**
     * Authenticate eligible mentor/tutor account (student-level assignment is enforced inside MentorWorkflowService).
     *
     * @return array{0:int,1:?WP_REST_Response}
     */
    protected function authorizeMentorCaller(): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [0, $this->fail('unauthorized', 'Authentication required.', 401)];
        }

        $user  = wp_get_current_user();
        $roles = (array) ($user ? $user->roles : []);
        if (in_array('parent', $roles, true) || (in_array('student', $roles, true) && !OnboardingJourneyService::isEligibleMentor($user))) {
            return [0, $this->fail('forbidden', 'Access denied: mentor or tutor permissions required.', 403)];
        }

        if (!OnboardingJourneyService::isEligibleMentor($user)) {
            return [0, $this->fail('forbidden', 'Access denied: mentor or tutor permissions required.', 403)];
        }

        return [$currentUserId, null];
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/mentoring/reviews/share
     */
    public function shareReview(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeStudentOwner($request);
        if ($err !== null) {
            return $err;
        }

        $params   = $this->extractParams($request);
        $weekKey  = (string) ($params['week_key'] ?? wp_date('o-\WW'));
        $actionId = (string) ($params['action_id'] ?? '');

        try {
            $result = $this->service->shareWeeklyReview($studentId, $weekKey, $params, $actionId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $ex) {
            return $this->mapException($ex, 'Unable to share weekly review right now.');
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/mentoring/suggestions/{id}/add-to-plan
     */
    public function addSuggestionToPlan(WP_REST_Request $request): WP_REST_Response {
        [$studentId, $err] = $this->authorizeStudentOwner($request);
        if ($err !== null) {
            return $err;
        }

        $params     = $this->extractParams($request);
        $feedbackId = (int) ($params['id'] ?? $params['feedback_id'] ?? 0);
        $actionId   = (string) ($params['action_id'] ?? '');
        $targetDate = isset($params['target_date']) ? (string) $params['target_date'] : null;

        try {
            $result = $this->service->addSuggestionToPlanner($studentId, $feedbackId, $actionId, $targetDate);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $ex) {
            return $this->mapException($ex, 'Unable to schedule suggested action into your study plan.');
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/mentoring/mentor/students
     */
    public function listAssignedStudents(WP_REST_Request $request): WP_REST_Response {
        [$mentorId, $err] = $this->authorizeMentorCaller();
        if ($err !== null) {
            return $err;
        }

        $scope = trim((string) ($request->get_param('scope') ?? ''));
        if ($scope === 'cohort') {
            if (!current_user_can('manage_options')) {
                return $this->fail('forbidden', 'Administrator privileges required for cohort mentorship oversight.', 403);
            }
            try {
                $overview = $this->service->getCohortMentorshipOverview();
                return new WP_REST_Response([
                    'success'  => true,
                    'mentor_id'=> $mentorId,
                    'scope'    => 'cohort',
                    'overview' => $overview,
                    'students' => $overview['cohort_students'] ?? [],
                ], 200);
            } catch (Throwable $ex) {
                return $this->mapException($ex, 'Unable to load cohort mentorship overview.');
            }
        }

        try {
            $students = $this->service->listAssignedStudentsForMentor($mentorId);
            return new WP_REST_Response([
                'success'  => true,
                'mentor_id'=> $mentorId,
                'scope'    => 'assigned',
                'students' => $students,
            ], 200);
        } catch (Throwable $ex) {
            return $this->mapException($ex, 'Unable to load assigned students.');
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/mentoring/mentor/students/{id}
     */
    public function getAssignedStudentDetail(WP_REST_Request $request): WP_REST_Response {
        [$mentorId, $err] = $this->authorizeMentorCaller();
        if ($err !== null) {
            return $err;
        }

        $params    = $this->extractParams($request);
        $studentId = (int) ($params['id'] ?? $params['student_id'] ?? 0);
        $weekKey   = isset($params['week_key']) && $params['week_key'] !== '' ? (string) $params['week_key'] : null;
        $scope     = trim((string) ($params['scope'] ?? ''));

        if ($scope === 'cohort' && !current_user_can('manage_options')) {
            return $this->fail('forbidden', 'Administrator privileges required for cohort mentorship oversight.', 403);
        }
        $allowAdminOversight = ($scope === 'cohort' && current_user_can('manage_options'));

        try {
            $detail = $this->service->getStudentWorkspaceForMentor($mentorId, $studentId, $weekKey, $allowAdminOversight);
            return new WP_REST_Response($detail, 200);
        } catch (Throwable $ex) {
            return $this->mapException($ex, 'Unable to load student mentoring evidence.');
        }
    }

    public function getMentorWorkspace(WP_REST_Request $request): WP_REST_Response {
        return $this->getAssignedStudentDetail($request);
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/mentoring/mentor/reviews/{id}/feedback
     */
    public function submitFeedback(WP_REST_Request $request): WP_REST_Response {
        [$mentorId, $err] = $this->authorizeMentorCaller();
        if ($err !== null) {
            return $err;
        }

        $params         = $this->extractParams($request);
        $sharedReviewId = (int) ($params['id'] ?? $params['shared_review_id'] ?? 0);
        $actionId       = (string) ($params['action_id'] ?? '');

        try {
            $result = $this->service->submitFeedback($mentorId, $sharedReviewId, $params, $actionId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $ex) {
            return $this->mapException($ex, 'Unable to save mentor feedback.');
        }
    }

    public function submitReviewFeedback(WP_REST_Request $request): WP_REST_Response {
        return $this->submitFeedback($request);
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/mentoring/mentor/reviews/{id}/discussion
     */
    public function postMentorDiscussion(WP_REST_Request $request): WP_REST_Response {
        [$mentorId, $err] = $this->authorizeMentorCaller();
        if ($err !== null) {
            return $err;
        }

        $params         = $this->extractParams($request);
        $sharedReviewId = (int) ($params['id'] ?? $params['shared_review_id'] ?? 0);
        $actionId       = (string) ($params['action_id'] ?? '');

        try {
            $result = $this->service->postMentorDiscussionMessage($mentorId, $sharedReviewId, $params, $actionId);
            return new WP_REST_Response($result, 200);
        } catch (Throwable $ex) {
            return $this->mapException($ex, 'Unable to update mentor discussion.');
        }
    }

    /**
     * GET /admin/mentoring (Web Workspace for Assigned Mentors & Tutors)
     */
    public function showMentorWorkspaceWeb(array $params = []): void {
        $mentorId = get_current_user_id();
        $user     = wp_get_current_user();
        if ($mentorId <= 0 || !OnboardingJourneyService::isEligibleMentor($user)) {
            wp_die('Access Denied.', 'Unauthorized Access', ['response' => 403]);
        }

        $restNonce        = wp_create_nonce('wp_rest');
        $assignedStudents = $this->service->listAssignedStudentsForMentor($mentorId);
        $isAdmin          = current_user_can('manage_options');
        $cohortOverview   = $isAdmin ? $this->service->getCohortMentorshipOverview() : null;

        $pluginMainFile = defined('CNM_DASHBOARD_DIR')
            ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
            : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
        $cssUrl  = plugins_url('assets/css/admin-mentoring.css', $pluginMainFile);
        $cssDisk = dirname(__DIR__, 2) . '/assets/css/admin-mentoring.css';
        $baseVer = defined('CNM_DASHBOARD_VERSION') ? (string) CNM_DASHBOARD_VERSION : '2.0.0';
        $ver     = is_file($cssDisk) ? ($baseVer . '.' . (string) filemtime($cssDisk)) : $baseVer;

        $viewData = [
            'restNonce'             => $restNonce,
            'mentorUser'            => $user,
            'assignedStudents'      => $assignedStudents,
            'isAdmin'               => $isAdmin,
            'cohortOverview'        => $cohortOverview,
            'admin_mentoring_css_url' => $cssUrl,
            'version'               => $ver,
        ];

        if ($this->view) {
            echo $this->view->render('admin/mentoring-workspace', $viewData);
            return;
        }

        extract($viewData, EXTR_SKIP);
        $templatePath = dirname(__DIR__, 2) . '/templates/admin/mentoring-workspace.php';
        include $templatePath;
    }
}
