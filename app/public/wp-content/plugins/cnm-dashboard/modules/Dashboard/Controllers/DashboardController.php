<?php
namespace CNM\Dashboard\Modules\Dashboard\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\App\AssetManager;

use CNM\Dashboard\Database\RewireRepository;
use CNM\Dashboard\Database\RiseRepository;
use CNM\Dashboard\Database\Encryption;

/**
 * Controller orchestrating permissions checks, parent mappings, and rendering the unified overview view.
 */
class DashboardController {
    protected View $view;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;
    protected DashboardAggregatorService $aggregator;
    protected \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository;
    protected RewireRepository $rewireRepository;
    protected RiseRepository $riseRepository;

    /**
     * Constructor.
     *
     * @param View                       $view
     * @param AuthenticationManager      $auth
     * @param AuthorizationService       $authz
     * @param DashboardAggregatorService $aggregator
     * @param \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository
     * @param RewireRepository           $rewireRepository
     * @param RiseRepository             $riseRepository
     */
    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardAggregatorService $aggregator,
        \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository $brainDumpRepository,
        RewireRepository $rewireRepository,
        RiseRepository $riseRepository
    ) {
        $this->view = $view;
        $this->auth = $auth;
        $this->authz = $authz;
        $this->aggregator = $aggregator;
        $this->brainDumpRepository = $brainDumpRepository;
        $this->rewireRepository = $rewireRepository;
        $this->riseRepository = $riseRepository;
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

        // Fetch academic hierarchy for study sessions manual logging
        global $wpdb;
        $subjects = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $topics = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $subTopics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        echo $this->view->render('dashboard/overview', [
            'title' => 'Student OS - Dashboard',
            'dto' => $dto,
            'subjects' => $subjects,
            'topics' => $topics,
            'sub_topics' => $subTopics,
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
        error_log("CNM Dashboard Controller - checkAccess: userId = {$userId}, studentId = {$studentId}");
        if ($userId === $studentId) {
            return true;
        }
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
        $energyLevel = $request->get_param('energy_level') ? (int) $request->get_param('energy_level') : 3;
        $moodLevel = $request->get_param('mood_level') ? (int) $request->get_param('mood_level') : 3;

        if (empty($content)) {
            return new \WP_REST_Response(['error' => 'Content cannot be empty.'], 400);
        }

        try {
            $inserted = $this->brainDumpRepository->insert([
                'student_id' => $studentId,
                'reflection_text' => $content,
                'stress_level' => $stressLevel,
                'energy_level' => $energyLevel,
                'mood_level' => $moodLevel,
                'logged_at' => date('Y-m-d H:i:s')
            ]);

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to save brain dump.'], 500);
            }

            // Invalidate transient cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            // Trigger readiness recalculation
            $container = \CNM\Dashboard\App\Container::getInstance();
            if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
                try {
                    $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                    $readinessService->recalculateReadiness($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Dashboard Controller - Brain Dump recalculate fail: " . $e->getMessage());
                }
            }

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
        $subjectId   = (int) $request->get_param('subject_id');
        $topicId     = (int) $request->get_param('topic_id');
        $subTopicId  = (int) $request->get_param('sub_topic_id');  // 0 if omitted
        $isManual    = $request->get_param('is_manual') ? 1 : 0;
        $notes       = sanitize_textarea_field($request->get_param('notes'));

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

            // Save details to the detailed focus session table mapping subject/topic/subtopic/notes
            if ($subTopicId > 0 || $subjectId > 0 || $topicId > 0) {
                $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
                $wpdb->insert($table_focus, [
                    'student_id'        => $studentId,
                    'subject_id'        => $subjectId,
                    'topic_id'          => $topicId,
                    'sub_topic_id'      => $subTopicId,
                    'duration_seconds'  => $duration * 60,
                    'pause_count'       => 0,
                    'distraction_count' => 0,
                    'focus_ratio'       => 1.00,
                    'is_manual'         => $isManual,
                    'notes'             => $notes,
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

    /**
     * REST POST API: Submit a REWIRE cognitive workout entry.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitRewire(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $params = $request->get_params();

        // Validation checks
        $required = [
            'challenge_category', 'challenge_text', 'fixed_thought', 'growth_reframe', 'action_plan',
            'mood_before', 'mood_after', 'stress_before', 'stress_after', 'energy_before', 'energy_after'
        ];

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new \WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        try {
            $inserted = $this->rewireRepository->insert([
                'student_id' => $studentId,
                'challenge_category' => sanitize_text_field($params['challenge_category']),
                'challenge_text_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['challenge_text'])),
                'fixed_thought_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['fixed_thought'])),
                'growth_reframe_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['growth_reframe'])),
                'action_plan_encrypted' => Encryption::encrypt(sanitize_textarea_field($params['action_plan'])),
                'mood_before' => (int) $params['mood_before'],
                'mood_after' => (int) $params['mood_after'],
                'stress_before' => (int) $params['stress_before'],
                'stress_after' => (int) $params['stress_after'],
                'energy_before' => (int) $params['energy_before'],
                'energy_after' => (int) $params['energy_after'],
                'logged_at' => date('Y-m-d H:i:s')
            ]);

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to log REWIRE workout.'], 500);
            }

            // Invalidate cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            // Trigger readiness recalculation
            $container = \CNM\Dashboard\App\Container::getInstance();
            if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
                try {
                    $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                    $readinessService->recalculateReadiness($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Dashboard Controller - REWIRE recalculate fail: " . $e->getMessage());
                }
            }

            return new \WP_REST_Response([
                'success' => true,
                'log_id' => $inserted,
                'message' => 'REWIRE curriculum workout logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Submit a RISE daily prep & state tracker entry.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitRise(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $params = $request->get_params();

        // Validation checks
        $required = [
            'confidence_score', 'self_reported_readiness', 'exam_state', 'study_performance_rating',
            'focus_hours_manual', 'morning_routine_completed', 'study_routine_completed', 'evening_routine_completed'
        ];

        foreach ($required as $field) {
            if (!isset($params[$field])) {
                return new \WP_REST_Response(['error' => "Missing required field: [{$field}]."], 400);
            }
        }

        $loggedDate = sanitize_text_field($params['logged_date'] ?? date('Y-m-d'));

        $data = [
            'student_id' => $studentId,
            'confidence_score' => (int) $params['confidence_score'],
            'self_reported_readiness' => (int) $params['self_reported_readiness'],
            'exam_state' => sanitize_text_field($params['exam_state']),
            'study_performance_rating' => (int) $params['study_performance_rating'],
            'focus_hours_manual' => (float) $params['focus_hours_manual'],
            'morning_routine_completed' => (int) (!empty($params['morning_routine_completed'])),
            'study_routine_completed' => (int) (!empty($params['study_routine_completed'])),
            'evening_routine_completed' => (int) (!empty($params['evening_routine_completed'])),
            'logged_date' => $loggedDate
        ];

        try {
            $existing = $this->riseRepository->findByDate($studentId, $loggedDate);
            if ($existing) {
                $this->riseRepository->update((int) $existing['log_id'], $data);
                $insertedId = (int) $existing['log_id'];
            } else {
                $insertedId = $this->riseRepository->insert($data);
            }

            if (!$insertedId) {
                return new \WP_REST_Response(['error' => 'Failed to save RISE prep log.'], 500);
            }

            // Invalidate cache
            $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
            $cache->delete("dashboard:{$studentId}");

            // Trigger readiness recalculation cascade
            $container = \CNM\Dashboard\App\Container::getInstance();
            if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
                try {
                    $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                    $readinessService->recalculateReadiness($studentId);
                } catch (\Exception $e) {
                    error_log("CNM Dashboard Controller - RISE recalculate fail: " . $e->getMessage());
                }
            }

            return new \WP_REST_Response([
                'success' => true,
                'log_id' => $insertedId,
                'message' => 'RISE daily prep indicators logged successfully.'
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Save student dashboard settings updates.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitSettings(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $params = $request->get_params();

        // 1. Validate and update display_name
        $displayName = isset($params['display_name']) ? sanitize_text_field($params['display_name']) : '';
        if (empty($displayName)) {
            return new \WP_REST_Response(['error' => 'Display name cannot be empty.'], 400);
        }

        // 2. Perform display_name update using standard WP function
        $userUpdate = wp_update_user([
            'ID'           => $studentId,
            'display_name' => $displayName
        ]);

        if (is_wp_error($userUpdate)) {
            return new \WP_REST_Response(['error' => $userUpdate->get_error_message()], 500);
        }

        // 3. Save other notification/email report user metas
        $emailDigests = isset($params['cnm_settings_email_digests']) ? (int) (!empty($params['cnm_settings_email_digests'])) : 0;
        $sponsorAlerts = isset($params['cnm_settings_sponsor_alerts']) ? (int) (!empty($params['cnm_settings_sponsor_alerts'])) : 0;
        $radarAlerts   = isset($params['cnm_settings_radar_alerts'])   ? (int) (!empty($params['cnm_settings_radar_alerts']))   : 0;
        $missionPings  = isset($params['cnm_settings_mission_pings'])  ? (int) (!empty($params['cnm_settings_mission_pings']))  : 0;

        update_user_meta($studentId, 'cnm_settings_email_digests', $emailDigests);
        update_user_meta($studentId, 'cnm_settings_sponsor_alerts', $sponsorAlerts);
        update_user_meta($studentId, 'cnm_settings_radar_alerts', $radarAlerts);
        update_user_meta($studentId, 'cnm_settings_mission_pings', $missionPings);

        // 4. Invalidate transient cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        return new \WP_REST_Response([
            'success' => true,
            'message' => 'Settings updated successfully.'
        ], 200);
    }
}
