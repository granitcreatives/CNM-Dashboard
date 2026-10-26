<?php
namespace CNM\Dashboard\Modules\TestManagement\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Modules\TestManagement\Services\TestService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use WP_REST_Request;
use WP_REST_Response;
use CNM\Dashboard\Exceptions\ActionConflictException;
use InvalidArgumentException;
use Exception;

/**
 * REST and Web controller handling Test Management request routing.
 */
class TestController {
    protected TestService $service;
    protected View $view;
    protected AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param TestService          $service
     * @param View                 $view
     * @param AuthorizationService $authz
     */
    public function __construct(TestService $service, View $view, AuthorizationService $authz) {
        $this->service = $service;
        $this->view = $view;
        $this->authz = $authz;
    }

    /**
     * GET REST API: Get Student test history.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getHistory(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId, 'read')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $filters = array_filter([
            'subject_id' => $request->get_param('subject_id'),
            'topic_id' => $request->get_param('topic_id'),
        ]);

        $history = $this->service->getStudentHistory($studentId, $filters);
        
        $historyData = array_map(function($dto) {
            return $dto->toArray();
        }, $history);

        return new WP_REST_Response(['history' => $historyData], 200);
    }

    /**
     * GET REST API: Get student performance summary stats.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getSummary(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId, 'read')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $summary = $this->service->getStudentSummary($studentId);
        return new WP_REST_Response($summary->toArray(), 200);
    }

    /**
     * GET REST API: Get a single test attempt details.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getAttemptDetailRest(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $scoreId = (int) $request->get_param('id');
        $attempt = $this->service->getAttemptDetail($scoreId);

        if (!$attempt) {
            return new WP_REST_Response(['error' => 'Test attempt record not found.'], 404);
        }

        if (!$this->checkAccess($userId, $attempt->studentId, 'read')) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        return new WP_REST_Response($attempt->toArray(), 200);
    }

    /**
     * POST REST API: Submit a test attempt score.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function submitAttempt(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        // Verify write capabilities
        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_body_params();
        }
        if (empty($params)) {
            $params = $request->get_params();
        }
        $testType = $params['test_type'] ?? $request->get_param('test_type');

        // General/native test attempts do NOT receive the manual onboarding diagnostic exception
        if (!$this->checkAccess($userId, $studentId, 'write', $testType, false)) {
            return new WP_REST_Response(['error' => 'Unauthorized action.'], 403);
        }

        // Require action_id / retry-stable ID
        if (empty($params['action_id']) && empty($params['idempotency_key'])) {
            return new WP_REST_Response(['error' => "Missing required field: [action_id]. Retry-stable action identity is required."], 400);
        }

        $isNative = !empty($params['is_native']) || (($params['entry_type'] ?? '') === 'native_server_marked' && isset($params['answers']));

        // Required parameters validation check
        $required = $isNative 
            ? ['test_id', 'answers'] 
            : ['test_id', 'correct_count', 'incorrect_count', 'unattempted_count', 'score_obtained'];

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $dto = $this->service->submitAttempt($studentId, $params);
            
            // Invalidate transient cache immediately
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            return new WP_REST_Response($dto->toArray(), 201);
        } catch (ActionConflictException $e) {
            return new WP_REST_Response([
                'error' => $e->getMessage(),
                'action_id' => $e->getActionId(),
                'conflict_details' => $e->getConflictDetails()
            ], 409);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * POST REST API: Submit a manual test attempt.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function submitManualAttempt(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        $params = $request->get_json_params();
        if (empty($params)) {
            $params = $request->get_body_params();
        }
        if (empty($params)) {
            $params = $request->get_params();
        }
        $testType = $params['test_type'] ?? $request->get_param('test_type');

        // Confine the onboarding baseline diagnostic exception strictly to manual/external diagnostic operations
        if (!$this->checkAccess($userId, $studentId, 'write', $testType, true)) {
            return new WP_REST_Response(['error' => 'Unauthorized action.'], 403);
        }

        // Require action_id / retry-stable ID
        if (empty($params['action_id']) && empty($params['idempotency_key'])) {
            return new WP_REST_Response(['error' => "Missing required field: [action_id]. Retry-stable action identity is required."], 400);
        }

        $testScope = $params['test_scope'] ?? 'full_syllabus';
        $required = ['test_name', 'max_marks', 'test_scope'];

        if ($testScope === 'full_syllabus') {
            $required = array_merge($required, ['physics_marks', 'chemistry_marks', 'math_bio_marks', 'subject_stream']);
        } elseif ($testScope === 'subject_test') {
            $required = array_merge($required, ['subject_id', 'score_obtained']);
        } elseif ($testScope === 'chapter_test') {
            $required = array_merge($required, ['subject_id', 'topic_id', 'sub_topic_id', 'score_obtained']);
        } else {
            return new WP_REST_Response(['error' => 'Invalid test scope.'], 400);
        }

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $dto = $this->service->submitManualAttempt($studentId, $params);

            // Invalidate transient cache immediately
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            return new WP_REST_Response($dto->toArray(), 201);
        } catch (ActionConflictException $e) {
            return new WP_REST_Response([
                'error' => $e->getMessage(),
                'action_id' => $e->getActionId(),
                'conflict_details' => $e->getConflictDetails()
            ], 409);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * POST REST API: Create a new test template record (Admin Only).
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function createTest(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        if (!$this->authz->hasRole('administrator')) {
            return new WP_REST_Response(['error' => 'Administrator capability required.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $required = ['test_name', 'test_type', 'exam_type', 'subject_id', 'topic_id', 'sub_topic_id', 'total_questions', 'total_score'];
        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $dto = $this->service->createTest($userId, $params);
            return new WP_REST_Response($dto->toArray(), 201);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Web Page Route: View list of historical attempts.
     *
     * @param array $params
     * @return void
     */
    public function renderHistoryPage(array $params = []): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        $studentId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : $userId;

        if (!$this->checkAccess($userId, $studentId, 'read')) {
            wp_die('Unauthorized access.', 'Forbidden', ['response' => 403]);
        }

        $history = $this->service->getStudentHistory($studentId);
        $summary = $this->service->getStudentSummary($studentId);

        // Fetch Dashboard DTO for App Shell integration
        $aggregator = cnm_app(DashboardAggregatorService::class);
        $dto = $aggregator->getDashboardData($studentId);
        $studentUser = get_userdata($studentId);
        $dto->userName = $studentUser ? $studentUser->display_name : 'Student';
        $dto->userRoleLabel = 'Student Member';

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('test-management/history', [
                'title' => 'Test History - CNM Student OS',
                'history' => $history,
                'summary' => $summary,
                'student_id' => $studentId,
                'dto' => $dto,
                'app_css_url' => $assetsUrl . '/css/app.css',
                'app_js_url' => $assetsUrl . '/js/app.js',
                'version' => '1.0.0',
            ], 'layouts/dashboard');
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } catch (Exception $e) {
            wp_die($e->getMessage());
        }
    }

    /**
     * Web Page Route: View form to submit quiz details.
     *
     * @param array $params
     * @return void
     */
    public function renderAddTestPage(array $params = []): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        if (!$this->checkAccess($userId, $userId, 'write')) {
            wp_die('Only students can record attempt scores.', 'Forbidden', ['response' => 403]);
        }

        global $wpdb;
        $subjects = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $allowed = cnm_get_allowed_subjects($userId);
        $subjects = array_filter($subjects, function($s) use ($allowed) {
            return in_array($s->subject_name, $allowed);
        });
        $topics = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $subTopics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        // Fetch Dashboard DTO for App Shell integration
        $aggregator = cnm_app(DashboardAggregatorService::class);
        $dto = $aggregator->getDashboardData($userId);
        $studentUser = get_userdata($userId);
        $dto->userName = $studentUser ? $studentUser->display_name : 'Student';
        $dto->userRoleLabel = 'Student Member';

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('test-management/add-test', [
                'title' => 'Log Test Result - CNM Student OS',
                'subjects' => $subjects,
                'topics' => $topics,
                'sub_topics' => $subTopics,
                'student_id' => $userId,
                'dto' => $dto,
                'app_css_url' => $assetsUrl . '/css/app.css',
                'app_js_url' => $assetsUrl . '/js/app.js',
                'version' => '1.0.0',
            ], 'layouts/dashboard');
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } catch (Exception $e) {
            wp_die($e->getMessage());
        }
    }

    /**
     * Web Page Route: View score details for specific attempt.
     *
     * @param array $params
     * @return void
     */
    public function renderDetailsPage(array $params = []): void {
        $userId = get_current_user_id();
        if (!$userId) {
            auth_redirect();
        }

        $scoreId = isset($params['id']) ? (int) $params['id'] : 0;
        $attempt = $this->service->getAttemptDetail($scoreId);

        if (!$attempt) {
            wp_die('Test attempt record not found.', 'Not Found', ['response' => 404]);
        }

        if (!$this->checkAccess($userId, $attempt->studentId, 'read')) {
            wp_die('Unauthorized access.', 'Forbidden', ['response' => 403]);
        }

        // Fetch Dashboard DTO for App Shell integration
        $aggregator = cnm_app(DashboardAggregatorService::class);
        $dto = $aggregator->getDashboardData($attempt->studentId);
        $studentUser = get_userdata($attempt->studentId);
        $dto->userName = $studentUser ? $studentUser->display_name : 'Student';
        $dto->userRoleLabel = 'Student Member';

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('test-management/details', [
                'title' => 'Test Scorecard - CNM Student OS',
                'attempt' => $attempt,
                'dto' => $dto,
                'student_id' => $attempt->studentId,
                'app_css_url' => $assetsUrl . '/css/app.css',
                'app_js_url' => $assetsUrl . '/js/app.js',
                'version' => '1.0.0',
            ], 'layouts/dashboard');
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        } catch (Exception $e) {
            wp_die($e->getMessage());
        }
    }

    /**
     * Check if user is authorized to perform action on student's behalf.
     *
     * @param int    $userId
     * @param int    $studentId
     * @param string $action 'read' or 'write'
     * @return bool
     */
    /**
     * Check if user is authorized to perform action on student's behalf.
     * Enforces authoritative student entitlement to readiness_meter or mock_autopsy.
     *
     * @param int    $userId
     * @param int    $studentId
     * @param string $action 'read' or 'write'
     * @return bool
     */
    protected function checkAccess(int $userId, int $studentId, string $action, ?string $testType = null, bool $isManualDiagnostic = false): bool {
        if ($userId <= 0 || $studentId <= 0) {
            return false;
        }

        // Administrators have full access
        if (user_can($userId, 'manage_options') || current_user_can('manage_options') || $this->authz->hasRole('administrator')) {
            return true;
        }

        $isSelf = ($userId === $studentId);
        $isParent = false;

        if (!$isSelf) {
            if ($action === 'read' && ($this->authz->hasRole('parent') || current_user_can('cnm_view_parent_dashboard') || user_can($userId, 'parent'))) {
                $isParent = $this->isParentOf($userId, $studentId);
            }
            if (!$isParent) {
                return false;
            }
        }

        if ($isParent) {
            if ($action !== 'read' || !\CNM\Dashboard\Services\Auth\AccessPolicy::isParentVisible('readiness_meter')) {
                return false;
            }
        }

        // Target student must be entitled to readiness_meter (RISE) or mock_autopsy (REFOCUS)
        if ($this->authz->hasToolAccess($studentId, 'readiness_meter') || $this->authz->hasToolAccess($studentId, 'mock_autopsy')) {
            return true;
        }

        // Restrict onboarding baseline exception strictly to manual/external diagnostic operation.
        // General or native test attempts, ordinary restricted tests, and cross-student writes
        // are strictly prohibited from this exception and require readiness_meter or mock_autopsy.
        if ($isSelf && $action === 'write' && $isManualDiagnostic && $testType === 'diagnostic') {
            $entRepo = $this->authz->getEntitlementRepository();
            $canonicalPrograms = ['reconnect', 'reinforce', 'rewire', 'refocus', 'rise'];
            foreach ($canonicalPrograms as $prog) {
                if ($entRepo->hasAccess($studentId, $prog)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Checks if parent user is authorized for target student.
     *
     * @param int $parentId
     * @param int $studentId
     * @return bool
     */
    protected function isParentOf(int $parentId, int $studentId): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mapping = $wpdb->get_row($wpdb->prepare(
            "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));
        return !empty($mapping);
    }
}
