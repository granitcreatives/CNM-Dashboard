<?php
namespace CNM\Dashboard\Modules\Dashboard\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\App\AssetManager;

/**
 * Controller orchestrating permissions checks, parent mappings, and rendering the unified overview view.
 */
class DashboardController {
    protected View $view;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;
    protected DashboardAggregatorService $aggregator;
    protected \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository;

    /**
     * Constructor.
     *
     * @param View                       $view
     * @param AuthenticationManager      $auth
     * @param AuthorizationService       $authz
     * @param DashboardAggregatorService $aggregator
     * @param \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository
     */
    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardAggregatorService $aggregator,
        \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository
    ) {
        $this->view = $view;
        $this->auth = $auth;
        $this->authz = $authz;
        $this->aggregator = $aggregator;
        $this->brainDumpRepository = $brainDumpRepository;
    }

    /**
     * Web Page Route: Render the unified student dashboard overview.
     *
     * @param array $params
     * @return void
     */
    public function index(array $params = []): void {
        $user = $this->auth->user();
        if (!$user) {
            auth_redirect();
            return;
        }

      if (
    !$this->authz->can('cnm_view_student_dashboard')
    && !$this->authz->hasRole('administrator')
) {
    wp_die('Unauthorized access. Missing required dashboard capability.', 'Forbidden', ['response' => 403]);
}

        // 2. Resolve target student ID
        $userId = (int) $user->ID;
        $studentId = $userId;

        if ($this->authz->hasRole('administrator')) {
            if (isset($_COOKIE['cnm_admin_switched_student_id']) && (int) $_COOKIE['cnm_admin_switched_student_id'] > 0) {
                $studentId = (int) $_COOKIE['cnm_admin_switched_student_id'];
            } elseif (isset($_GET['student_id'])) {
                $studentId = (int) $_GET['student_id'];
            }
        } elseif ($this->authz->hasRole('parent')) {
            if (isset($_GET['student_id'])) {
                $studentId = (int) $_GET['student_id'];
            } else {
                global $wpdb;
                $studentId = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT student_id FROM {$wpdb->prefix}cnm_parent_student_mappings WHERE parent_id = %d LIMIT 1",
                    $userId
                ));
            }
        }

        // 3. Cross-profile access permissions enforcement
        if ($userId !== $studentId && !$this->checkAccess($userId, $studentId)) {
            wp_die('Unauthorized access to student profile.', 'Forbidden', ['response' => 403]);
        }

        // 4. Resolve presentation display details
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? $studentUser->display_name : 'Student';
        $studentRoleLabel = 'Student Member';
        if ($this->authz->hasRole('parent')) {
            $studentRoleLabel = 'Parent Sponsor';
        }

        // 5. Gather aggregated DTO
        $dto = $this->aggregator->getDashboardData($studentId);

        // Map local display parameters to the DTO
        $dto->userName = $studentName;
        $dto->userRoleLabel = $studentRoleLabel;

        // 6. Get asset path details
        $assets = cnm_app(AssetManager::class);

        // 7. Render overview using standard dashboard layout wrapper
        echo $this->view->render('dashboard/overview', [
            'title' => 'Student OS - Dashboard',
            'dto' => $dto,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url' => $assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Cross-access validation rules.
     *
     * @param int $userId
     * @param int $studentId
     * @return bool
     */
    protected function checkAccess(int $userId, int $studentId): bool {
        if ($this->authz->hasRole('administrator')) {
            return true;
        }
        if ($this->authz->hasRole('parent')) {
            return $this->isParentOf($userId, $studentId);
        }
        return false;
    }

    /**
     * Mappings lookup verifying parent-student relationship.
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

    /**
     * REST POST API: Submit a Brain Dump entry.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function submitBrainDump(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $content = sanitize_textarea_field($request->get_param('content'));
        $stressLevel = sanitize_text_field($request->get_param('stress_level') ?: 'Medium');

        if (empty($content)) {
            return new \WP_REST_Response(['error' => 'Content cannot be empty.'], 400);
        }

        try {
            $inserted = $this->brainDumpRepository->insert([
                'student_id' => $studentId,
                'reflection_text' => $content,
                'stress_level' => $stressLevel,
                'logged_at' => date('Y-m-d H:i:s')
            ]);

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to save brain dump.'], 500);
            }

            // Invalidate transient cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            return new \WP_REST_Response([
                'success' => true,
                'dump_id' => $inserted,
                'message' => 'Brain dump logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Log a Focus Session.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function logFocusSession(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $duration    = (int) $request->get_param('duration_minutes');
        $startedAt   = sanitize_text_field($request->get_param('started_at'));
        $completedAt = sanitize_text_field($request->get_param('completed_at') ?: date('Y-m-d H:i:s'));
        $subTopicId  = (int) $request->get_param('sub_topic_id');  // 0 if omitted

        if ($duration <= 0) {
            return new \WP_REST_Response(['error' => 'Duration must be greater than zero.'], 400);
        }

        try {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_focus_session_tracking';
            $inserted = $wpdb->insert($table, [
                'student_id'       => $studentId,
                'duration_minutes' => $duration,
                'started_at'       => $startedAt ?: date('Y-m-d H:i:s', time() - ($duration * 60)),
                'completed_at'     => $completedAt,
            ]);

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to log focus session.'], 500);
            }

            // Only insert into cnm_focus_sessions (which requires sub_topic_id) when a valid
            // sub_topic_id is provided by the caller.  Omitting it previously defaulted to 1,
            // corrupting weakness analysis and readiness calculations for all students (ISSUE-24).
            if ($subTopicId > 0) {
                $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
                $wpdb->insert($table_focus, [
                    'student_id'        => $studentId,
                    'sub_topic_id'      => $subTopicId,
                    'duration_seconds'  => $duration * 60,
                    'pause_count'       => 0,
                    'distraction_count' => 0,
                    'focus_ratio'       => 1.00,
                    'completed_at'      => $completedAt,
                ]);
            }

            // Invalidate transient cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            return new \WP_REST_Response([
                'success' => true,
                'message' => 'Focus session logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }
}
