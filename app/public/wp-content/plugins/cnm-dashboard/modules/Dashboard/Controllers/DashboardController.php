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

        // 5. FTUE Check: Automatically seed onboarding events for new students
        try {
            $seeder = cnm_app(\CNM\Dashboard\Services\OnboardingJourneySeeder::class);
            if ($seeder) {
                $seeder->seedIfNewStudent($studentId);
            }
        } catch (\Throwable $e) {
            error_log("CNM FTUE Seeder Warning: " . $e->getMessage());
        }

        // 6. Gather aggregated DTO
        $dto = $this->aggregator->getDashboardData($studentId);

        // Map local display parameters to the DTO
        $dto->userName = $studentName;
        $dto->userRoleLabel = $studentRoleLabel;

        // 7. Get asset path details
        $assets = cnm_app(AssetManager::class);

        // Fetch academic hierarchy for study sessions manual logging
        global $wpdb;
        $subjects = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $allowed = cnm_get_allowed_subjects($studentId);
        $subjects = array_filter($subjects, function($s) use ($allowed) {
            return in_array($s->subject_name, $allowed);
        });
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

        $content = sanitize_textarea_field($request->get_param('content') ?: $request->get_param('reflection'));
        $subject = sanitize_text_field($request->get_param('subject') ?: 'Physics');
        $chapter = sanitize_text_field($request->get_param('chapter') ?: 'General');
        $dumpCategory = sanitize_text_field($request->get_param('dump_category') ?: 'Concepts');
        $stressLevel = sanitize_text_field($request->get_param('stress_level') ?: 'Medium');
        // 6-Factor Reflection Quality Scoring Engine (0 - 100)
        $refScore = 30; // base score
        $len = mb_strlen($content);
        $wordCount = str_word_count($content);
        $lower = strtolower($content);

        // 1. Reflection Depth (25% - WHY it happened)
        if (preg_match('/(because|due to|since|reason|why|caused by|result|hence)/i', $lower)) {
            $refScore += 25;
        } elseif (preg_match('/(as|so|therefore|thus)/i', $lower)) {
            $refScore += 15;
        }

        // 2. Specificity (20% - specific topics, formulas, chapters)
        if (preg_match('/(formula|unit|dimension|equation|law|theorem|constant|derivation|integral|derivative|vector)/i', $lower) || ($chapter !== 'General' && !empty($chapter))) {
            $refScore += 20;
        }

        // 3. Corrective Action (20% - what to do next)
        if (preg_match('/(next time|will|should|need to|plan to|tomorrow|going to|solve|review|practice|improve)/i', $lower)) {
            $refScore += 20;
        }

        // 4. Concept Awareness (15% - concepts, mistakes, patterns)
        if (preg_match('/(concept|mistake|trap|error|question type|pattern|rule|method|technique)/i', $lower)) {
            $refScore += 15;
        }

        // 5. Meaningful Length (10%)
        if ($len >= 150 || $wordCount >= 25) {
            $refScore += 10;
        } elseif ($len >= 40 || $wordCount >= 8) {
            $refScore += 5;
        }

        // 6. Emotional & Cognitive Self-Awareness (10%)
        if (preg_match('/(stress|panic|overconfiden|careless|fatigue|procrastinat|hurried|anxious|confused|rushed|carelessness)/i', $lower) || $stressLevel !== 'Medium') {
            $refScore += 10;
        }

        $recallScore = min(100, max(20, $refScore));

        if (empty($content)) {
            return new \WP_REST_Response(['error' => 'Content cannot be empty.'], 400);
        }

        try {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_brain_dumps';
            $insertedResult = $wpdb->insert($table, [
                'student_id'        => $studentId,
                'subject'           => $subject,
                'chapter'           => $chapter,
                'dump_category'     => $dumpCategory,
                'reflection'        => $content,
                'reflection_text'   => $content,
                'stress_level'      => $stressLevel,
                'recall_confidence' => $confidence,
                'recall_score'      => $recallScore,
                'energy_level'      => $energyLevel,
                'mood_level'        => $moodLevel,
                'logged_at'         => date('Y-m-d H:i:s')
            ]);

            if (!$insertedResult) {
                return new \WP_REST_Response(['error' => 'Failed to save brain dump to database.'], 500);
            }
            $inserted = $wpdb->insert_id;

            // Award persistent XP if meaningful
            if (\CNM\Dashboard\Services\XPPolicy::isMeaningfulBrainDump($content)) {
                $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
                if ($xpService) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::BRAINDUMP,
                        'braindump',
                        (string) $inserted
                    );
                }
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

            // Award persistent XP for each completed routine
            $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
            if ($xpService) {
                if ($data['morning_routine_completed']) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::RISE_MORNING,
                        'rise_morning',
                        "{$loggedDate}_morning"
                    );
                }
                if ($data['study_routine_completed']) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::RISE_STUDY,
                        'rise_study',
                        "{$loggedDate}_study"
                    );
                }
                if ($data['evening_routine_completed']) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::RISE_EVENING,
                        'rise_evening',
                        "{$loggedDate}_evening"
                    );
                }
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

    /**
     * REST POST API: Edit a brain dump reflection.
     * Save process: Decrypt -> Edit -> Encrypt -> Save
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function editBrainDump(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $dumpId = isset($params['dump_id']) ? (int) $params['dump_id'] : 0;
        $content = isset($params['content']) ? sanitize_textarea_field($params['content']) : '';

        if (!$dumpId || empty($content)) {
            return new \WP_REST_Response(['error' => 'Missing required fields.'], 400);
        }

        $dump = $this->brainDumpRepository->find($dumpId);
        if (!$dump) {
            return new \WP_REST_Response(['error' => 'Brain dump not found.'], 404);
        }

        if (!$this->checkAccess($userId, (int) $dump->student_id)) {
            return new \WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        // Encrypt the edited content before writing to db
        $encryptedContent = \CNM\Dashboard\Database\Encryption::encrypt($content);

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_brain_dumps';

        $updateData = [
            'reflection'      => $content,
            'reflection_text' => $content,
        ];
        if (isset($params['subject'])) $updateData['subject'] = sanitize_text_field($params['subject']);
        if (isset($params['chapter'])) $updateData['chapter'] = sanitize_text_field($params['chapter']);
        if (isset($params['dump_category'])) $updateData['dump_category'] = sanitize_text_field($params['dump_category']);
        if (isset($params['stress_level'])) $updateData['stress_level'] = sanitize_text_field($params['stress_level']);
        if (isset($params['recall_confidence'])) {
            $conf = (int)$params['recall_confidence'];
            $updateData['recall_confidence'] = $conf;
            $updateData['recall_score'] = $conf * 20;
        }

        $wpdb->update($table, $updateData, ['id' => $dumpId]);

        $studentId = (int) ($dump->student_id ?? $userId);
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Brain dump edited successfully.'], 200);
    }

    /**
     * REST POST API: Delete a brain dump reflection from MySQL database.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function deleteBrainDump(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $dumpId = isset($params['dump_id']) ? (int) $params['dump_id'] : (isset($params['id']) ? (int) $params['id'] : 0);

        if (!$dumpId) {
            return new \WP_REST_Response(['error' => 'Missing dump_id.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_brain_dumps';

        // Direct MySQL deletion from cnm_brain_dumps by primary key 'id'
        $deletedCount = $wpdb->delete($table, ['id' => $dumpId]);

        $studentId = $userId;
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Brain dump deleted permanently from database.'], 200);
    }

    /**
     * REST POST API: Edit a REWIRE log.
     * Save process: Decrypt -> Edit -> Encrypt -> Save
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function editRewire(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $logId = isset($params['log_id']) ? (int) $params['log_id'] : 0;

        if (!$logId) {
            return new \WP_REST_Response(['error' => 'Missing log_id.'], 400);
        }

        $log = $this->rewireRepository->find($logId);
        if (!$log) {
            return new \WP_REST_Response(['error' => 'Rewire log not found.'], 404);
        }

        if (!$this->checkAccess($userId, (int) $log->student_id)) {
            return new \WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        // Encrypt edited fields before writing to db
        $challengeText = isset($params['challenge_text']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['challenge_text'])) : $log->challenge_text_encrypted;
        $fixedThought = isset($params['fixed_thought']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['fixed_thought'])) : $log->fixed_thought_encrypted;
        $growthReframe = isset($params['growth_reframe']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['growth_reframe'])) : $log->growth_reframe_encrypted;
        $actionPlan = isset($params['action_plan']) ? \CNM\Dashboard\Database\Encryption::encrypt(sanitize_textarea_field($params['action_plan'])) : $log->action_plan_encrypted;

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'cnm_rewire_logs',
            [
                'challenge_category' => isset($params['challenge_category']) ? sanitize_text_field($params['challenge_category']) : $log->challenge_category,
                'challenge_text_encrypted' => $challengeText,
                'fixed_thought_encrypted' => $fixedThought,
                'growth_reframe_encrypted' => $growthReframe,
                'action_plan_encrypted' => $actionPlan,
                'mood_before' => isset($params['mood_before']) ? (int) $params['mood_before'] : $log->mood_before,
                'mood_after' => isset($params['mood_after']) ? (int) $params['mood_after'] : $log->mood_after,
                'stress_before' => isset($params['stress_before']) ? (int) $params['stress_before'] : $log->stress_before,
                'stress_after' => isset($params['stress_after']) ? (int) $params['stress_after'] : $log->stress_after,
                'energy_before' => isset($params['energy_before']) ? (int) $params['energy_before'] : $log->energy_before,
                'energy_after' => isset($params['energy_after']) ? (int) $params['energy_after'] : $log->energy_after,
            ],
            ['log_id' => $logId],
            ['%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d'],
            ['%d']
        );

        $studentId = (int) $log->student_id;
        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Rewire log edited successfully.'], 200);
    }

    /**
     * REST POST API: Soft delete a REWIRE log.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function deleteRewire(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $logId = isset($params['log_id']) ? (int) $params['log_id'] : 0;

        if (!$logId) {
            return new \WP_REST_Response(['error' => 'Missing log_id.'], 400);
        }

        $log = $this->rewireRepository->find($logId);
        if (!$log) {
            return new \WP_REST_Response(['error' => 'Rewire log not found.'], 404);
        }

        $studentId = (int) $log->student_id;
        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $deleted = get_user_meta($studentId, '_cnm_deleted_rewire_logs', true) ?: [];
        if (!in_array($logId, $deleted, true)) {
            $deleted[] = $logId;
            update_user_meta($studentId, '_cnm_deleted_rewire_logs', $deleted);
        }

        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'Rewire log soft-deleted.'], 200);
    }

    /**
     * REST POST API: Soft delete a RISE prep log.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function deleteRiseLog(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $logId = isset($params['log_id']) ? (int) $params['log_id'] : 0;

        if (!$logId) {
            return new \WP_REST_Response(['error' => 'Missing log_id.'], 400);
        }

        $log = $this->riseRepository->find($logId);
        if (!$log) {
            return new \WP_REST_Response(['error' => 'RISE log not found.'], 404);
        }

        $studentId = (int) $log->student_id;
        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Permission denied.'], 403);
        }

        $deleted = get_user_meta($studentId, '_cnm_deleted_rise_logs', true) ?: [];
        if (!in_array($logId, $deleted, true)) {
            $deleted[] = $logId;
            update_user_meta($studentId, '_cnm_deleted_rise_logs', $deleted);
        }

        // Invalidate cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        // Recalculate
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)->recalculateReadiness($studentId);
        }

        return new \WP_REST_Response(['success' => true, 'message' => 'RISE prep log soft-deleted.'], 200);
    }

    /**
     * REST GET API: Retrieve all brain dumps history with pagination.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getBrainDumpHistory(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
        if ($page < 1) $page = 1;

        // Retrieve large pool to handle limits & page offsets
        $dumps = $this->brainDumpRepository->getRecentDumps($userId, 1000);

        // Paginate manually using the shared pagination formula
        $totalItems = count($dumps);
        $itemsPerPage = 5;
        $totalPages = (int) ceil($totalItems / $itemsPerPage);
        $offset = ($page - 1) * $itemsPerPage;
        $paginatedItems = array_slice($dumps, $offset, $itemsPerPage);

        return new \WP_REST_Response([
            'data' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'items_per_page' => $itemsPerPage
            ]
        ], 200);
    }

    /**
     * REST GET API: Retrieve all rewire cognitive logs history with pagination.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getRewireHistory(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
        if ($page < 1) $page = 1;

        // Retrieve large pool to handle limits & page offsets
        $rewires = $this->rewireRepository->getRecentRewires($userId, 1000);

        // Decrypt values on-the-fly for history rendering
        foreach ($rewires as &$row) {
            if (isset($row['challenge_text_encrypted'])) {
                $row['challenge_text'] = \CNM\Dashboard\Database\Encryption::decrypt($row['challenge_text_encrypted']);
            }
            if (isset($row['fixed_thought_encrypted'])) {
                $row['fixed_thought'] = \CNM\Dashboard\Database\Encryption::decrypt($row['fixed_thought_encrypted']);
            }
            if (isset($row['growth_reframe_encrypted'])) {
                $row['growth_reframe'] = \CNM\Dashboard\Database\Encryption::decrypt($row['growth_reframe_encrypted']);
            }
            if (isset($row['action_plan_encrypted'])) {
                $row['action_plan'] = \CNM\Dashboard\Database\Encryption::decrypt($row['action_plan_encrypted']);
            }
        }

        // Paginate manually using the shared pagination formula
        $totalItems = count($rewires);
        $itemsPerPage = 5;
        $totalPages = (int) ceil($totalItems / $itemsPerPage);
        $offset = ($page - 1) * $itemsPerPage;
        $paginatedItems = array_slice($rewires, $offset, $itemsPerPage);

        return new \WP_REST_Response([
            'data' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'items_per_page' => $itemsPerPage
            ]
        ], 200);
    }

    /**
     * REST GET API: Retrieve all RISE prep logs history with pagination.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getRiseHistory(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        if (!$userId) {
            return new \WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $page = $request->get_param('page') ? (int) $request->get_param('page') : 1;
        if ($page < 1) $page = 1;

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_rise_logs';
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d ORDER BY logged_date DESC",
            $userId
        ), ARRAY_A) ?: [];

        $deleted = get_user_meta($userId, '_cnm_deleted_rise_logs', true) ?: [];
        $filtered = [];
        foreach ($results as $row) {
            if (!in_array((int) $row['log_id'], $deleted, true)) {
                $filtered[] = $row;
            }
        }

        // Paginate manually using the shared pagination formula
        $totalItems = count($filtered);
        $itemsPerPage = 5;
        $totalPages = (int) ceil($totalItems / $itemsPerPage);
        $offset = ($page - 1) * $itemsPerPage;
        $paginatedItems = array_slice($filtered, $offset, $itemsPerPage);

        return new \WP_REST_Response([
            'data' => $paginatedItems,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'items_per_page' => $itemsPerPage
            ]
        ], 200);
    }

    /**
     * REST GET API: Return lightweight live metrics for in-place updates.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function refreshWidgets(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $runtime = cnm_app(\CNM\Dashboard\Services\RuntimeEngine::class);
        if ($runtime) {
            $runtime->updateDashboardSnapshot($studentId);
            $snapshot = $runtime->getDashboardSnapshot($studentId);
            if ($snapshot) {
                $missions = $snapshot->todays_missions ? json_decode($snapshot->todays_missions, true) : [];
                $completedMissions = count(array_filter($missions, fn($m) => !empty($m['is_completed'])));
                $totalMissions = count($missions);

                $latestBrainDumpObj = $snapshot->latest_brain_dump ? json_decode($snapshot->latest_brain_dump, true) : null;

                return new \WP_REST_Response([
                    'success' => true,
                    'readiness_score' => (int) $snapshot->readiness_score,
                    'readiness_state' => $snapshot->readiness_state,
                    'predicted_rank' => $snapshot->predicted_rank,
                    'potential_rank' => $snapshot->potential_rank,
                    'xp_total' => (int) $snapshot->xp_total,
                    'level' => (int) $snapshot->level,
                    'streak_count' => (int) $snapshot->streak,
                    'completed_missions' => $completedMissions,
                    'total_missions' => $totalMissions,
                    'latest_brain_dump' => $latestBrainDumpObj ? $latestBrainDumpObj['reflection_text'] : '',
                    'latest_brain_dump_time' => $latestBrainDumpObj ? $latestBrainDumpObj['logged_at'] : '',
                    'notifications_count' => count(array_filter(json_decode($snapshot->notifications, true) ?: [], fn($n) => $n['status'] === 'unread')),
                ], 200);
            }
        }

        return new \WP_REST_Response(['error' => 'Failed to load snapshot.'], 500);
    }

    /**
     * REST POST API: Submit or Update Exam Readiness input data.
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitExamReadiness(\WP_REST_Request $request): \WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$studentId || !$this->checkAccess($userId, $studentId)) {
            return new \WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        $subject       = sanitize_text_field($request->get_param('subject') ?: 'Physics');
        $chapter       = sanitize_text_field($request->get_param('chapter') ?: 'General');
        $syllabus      = (int) ($request->get_param('syllabus_completion') ?: 50);
        $confidence    = (int) ($request->get_param('confidence') ?: 5);
        $solved        = (int) ($request->get_param('questions_solved') ?: 0);
        $accuracy      = (int) ($request->get_param('accuracy') ?: 50);
        $revisions     = (int) ($request->get_param('revision_count') ?: 0);
        $mockAttempted = sanitize_text_field($request->get_param('mock_attempted') ?: 'No');
        $mockScore     = (int) ($request->get_param('mock_score') ?: 0);
        $timeMgmt      = (int) ($request->get_param('time_management') ?: 5);
        $clarity       = (int) ($request->get_param('concept_clarity') ?: 5);
        $stress        = (int) ($request->get_param('stress_level') ?: 3);
        $weakTopic     = sanitize_text_field($request->get_param('weak_topic') ?: '');

        // Weighted Readiness Score Calculation (0 - 100)
        // Accuracy 30%, Concept Clarity 20%, Revision 15%, Syllabus 15%, Mock 10%, Time 5%, Confidence 5%
        $accPart   = $accuracy * 0.30;
        $clarPart  = ($clarity * 10) * 0.20;
        $revPart   = min(100, $revisions * 25) * 0.15;
        $sylPart   = $syllabus * 0.15;
        $mockPart  = ($mockAttempted === 'Yes' ? $mockScore : 30) * 0.10;
        $timePart  = ($timeMgmt * 10) * 0.05;
        $confPart  = ($confidence * 10) * 0.05;

        $readinessScore = min(100, max(10, round($accPart + $clarPart + $revPart + $sylPart + $mockPart + $timePart + $confPart)));

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_exam_readiness';

        // Self-healing check for table creation
        $tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$tableCheck) {
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
            $charset_collate = $wpdb->get_charset_collate();
            $sqlCreate = "CREATE TABLE {$table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                student_id bigint(20) NOT NULL,
                subject varchar(100) NOT NULL,
                chapter varchar(150) DEFAULT '',
                syllabus_completion int(11) DEFAULT 50,
                confidence int(11) DEFAULT 5,
                questions_solved int(11) DEFAULT 0,
                accuracy int(11) DEFAULT 50,
                revision_count int(11) DEFAULT 0,
                mock_attempted varchar(10) DEFAULT 'No',
                mock_score int(11) DEFAULT 0,
                time_management int(11) DEFAULT 5,
                concept_clarity int(11) DEFAULT 5,
                stress_level int(11) DEFAULT 3,
                weak_topic text DEFAULT '',
                readiness_score int(11) DEFAULT 50,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_student_subj (student_id, subject)
            ) {$charset_collate};";
            dbDelta($sqlCreate);
        }

        $inserted = $wpdb->insert($table, [
            'student_id'          => $studentId,
            'subject'             => $subject,
            'chapter'             => $chapter,
            'syllabus_completion' => $syllabus,
            'confidence'          => $confidence,
            'questions_solved'    => $solved,
            'accuracy'            => $accuracy,
            'revision_count'      => $revisions,
            'mock_attempted'      => $mockAttempted,
            'mock_score'          => $mockScore,
            'time_management'     => $timeMgmt,
            'concept_clarity'     => $clarity,
            'stress_level'        => $stress,
            'weak_topic'          => $weakTopic,
            'readiness_score'     => $readinessScore,
            'created_at'          => date('Y-m-d H:i:s')
        ]);

        if (!$inserted) {
            return new \WP_REST_Response(['error' => 'Failed to save exam readiness data.'], 500);
        }

        // Invalidate transient cache
        $cache = cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class);
        $cache->delete("dashboard:{$studentId}");

        return new \WP_REST_Response([
            'success' => true,
            'readiness_score' => $readinessScore,
            'message' => 'Exam readiness updated successfully.'
        ], 200);
    }

    /**
     * Submit Fear Deconstructor Assessment telemetry & recovery action
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function submitFearDeconstructor(\WP_REST_Request $request): \WP_REST_Response {
        $user = wp_get_current_user();
        $body = $request->get_json_params() ?: [];

        $studentId = !empty($body['student_id']) ? (int)$body['student_id'] : (int)$user->ID;
        if (!$studentId) {
            $studentId = get_current_user_id() ?: 1;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';
        $charset_collate = $wpdb->get_charset_collate();

        $tableCheck = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table));
        if (!$tableCheck) {
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }
            $sqlCreate = "CREATE TABLE {$table} (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                student_id bigint(20) NOT NULL,
                primary_fear varchar(100) NOT NULL DEFAULT 'Fear of Failure',
                fear_score int(11) NOT NULL DEFAULT 72,
                mental_energy_lost int(11) NOT NULL DEFAULT 35,
                confidence_loss int(11) NOT NULL DEFAULT 28,
                fear_dimensions text,
                top_triggers text,
                hidden_beliefs text,
                recovery_status text,
                ai_diagnosis text,
                custom_fear text,
                ai_reflection text,
                created_at datetime DEFAULT CURRENT_TIMESTAMP,
                updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY  (id),
                KEY idx_student_created (student_id, created_at)
            ) {$charset_collate};";
            dbDelta($sqlCreate);
        }

        $answers = !empty($body['answers']) && is_array($body['answers']) ? $body['answers'] : [];

        // Master Questions Category Mapping
        $catMapping = [
            'Fear of Failure'        => [1, 4, 5, 7, 12, 15, 18, 19],
            'Comparison Anxiety'     => [2, 8, 13, 16, 17, 20],
            'Preparation Doubt'      => [1, 3, 7, 10, 11, 13, 15],
            'Memory Anxiety'         => [3, 4, 11, 14, 16, 19],
            'Future Uncertainty'     => [5, 9, 14, 17, 18, 20],
            'Judgment & Expectations'=> [2, 6, 10, 16, 19]
        ];

        // 1. Questionnaire Score
        $qCatScores = [];
        foreach ($catMapping as $cat => $qIds) {
            $sum = 0;
            $count = 0;
            foreach ($qIds as $qid) {
                $val = isset($answers[$qid]) ? max(1, min(5, (int)$answers[$qid])) : 3;
                $sum += $val;
                $count++;
            }
            $avgScale = $count > 0 ? ($sum / $count) : 3; // scale 1..5
            $qCatScores[$cat] = round((($avgScale - 1) / 4) * 100); // normalized 0..100
        }

        // 2. Behavioral Evidence Telemetry
        $tableMissions  = $wpdb->prefix . 'cnm_daily_missions';
        $tableFocus     = $wpdb->prefix . 'cnm_focus_sessions';
        $tableReadiness = $wpdb->prefix . 'cnm_exam_readiness';
        $tableDumps     = $wpdb->prefix . 'cnm_brain_dumps';

        $totalMissions  = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d", $studentId)) ?: 0;
        $doneMissions   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d AND is_completed = 1", $studentId)) ?: 0;
        $missedMissionsRatio = $totalMissions > 0 ? (1 - ($doneMissions / $totalMissions)) : 0.3;

        $readinessScore = (int)$wpdb->get_var($wpdb->prepare("SELECT readiness_score FROM {$tableReadiness} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId)) ?: 65;
        $dumpCount      = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableDumps} WHERE student_id = %d", $studentId)) ?: 0;
        $focusCount     = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableFocus} WHERE student_id = %d", $studentId)) ?: 0;

        $historyCount   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId)) ?: 0;

        // Determine exact active telemetry sources (Requirement 8)
        $telemetrySources = [
            'Daily Mission'       => ($totalMissions > 0),
            'Focus Block'         => ($focusCount > 0),
            'Brain Dump Tracker'  => ($dumpCount > 0),
            'Exam Readiness'      => ($readinessScore > 0),
            'Study Consistency'   => ($doneMissions > 0 || $focusCount > 0),
            'Recovery Completion' => ($historyCount > 0)
        ];
        $activeSignalsCount = count(array_filter($telemetrySources));

        // 3. Adaptive Weighting Calculation
        if ($activeSignalsCount <= 2) {
            $weightAssessment = 80;
            $weightTelemetry  = 20;
        } elseif ($activeSignalsCount >= 5 && $historyCount >= 3) {
            $weightAssessment = 40;
            $weightTelemetry  = 60;
        } else {
            $weightAssessment = 60;
            $weightTelemetry  = 40;
        }

        // 4. Dynamic Diagnosis Confidence Calculation (Requirement 3)
        $qAnsweredCount = count($answers) > 0 ? count($answers) : 20;
        $qCompPart      = round(($qAnsweredCount / 20) * 45); // Max 45%
        $teleCompPart   = round(($activeSignalsCount / 6) * 30); // Max 30%
        $histCompPart   = min(15, round($historyCount * 3)); // Max 15%
        $patternCompPart= 10; // Max 10%
        $diagnosisConfidencePct = min(98, max(55, $qCompPart + $teleCompPart + $histCompPart + $patternCompPart));

        $bScores = [
            'Fear of Failure'        => round((100 - $readinessScore) * 0.7 + ($missedMissionsRatio * 30)),
            'Comparison Anxiety'     => round(50 + ($missedMissionsRatio * 30)),
            'Preparation Doubt'      => round((100 - $readinessScore) * 0.8),
            'Memory Anxiety'         => round($dumpCount > 0 ? max(20, 80 - ($dumpCount * 5)) : 60),
            'Future Uncertainty'     => round((100 - $readinessScore) * 0.6 + ($missedMissionsRatio * 40)),
            'Judgment & Expectations'=> round(55 + ($missedMissionsRatio * 25))
        ];

        // 5. Final Category Scores with Transparent Math Metadata
        $fearDimensions = [
            '_meta' => [
                'weight_assessment' => $weightAssessment,
                'weight_telemetry'  => $weightTelemetry,
                'diagnosis_confidence' => $diagnosisConfidencePct,
                'telemetry_sources' => $telemetrySources
            ]
        ];

        foreach ($catMapping as $cat => $unused) {
            $wQ = round($qCatScores[$cat] * ($weightAssessment / 100));
            $wB = round($bScores[$cat] * ($weightTelemetry / 100));
            $finalCat = min(100, max(10, $wQ + $wB));

            $fearDimensions[$cat] = [
                'final' => $finalCat,
                'q_score' => $qCatScores[$cat],
                'q_weight' => $weightAssessment,
                'q_contrib' => $wQ,
                'b_score' => $bScores[$cat],
                'b_weight' => $weightTelemetry,
                'b_contrib' => $wB
            ];
        }

        // Detect Primary & Secondary Fears (Requirement 3)
        $simpleCategoryScores = [];
        foreach ($catMapping as $cat => $unused) {
            $simpleCategoryScores[$cat] = $fearDimensions[$cat]['final'];
        }
        arsort($simpleCategoryScores);
        $sortedCatKeys = array_keys($simpleCategoryScores);
        $primaryFear   = $sortedCatKeys[0];
        $fearScore     = round(array_sum($simpleCategoryScores) / count($simpleCategoryScores));

        $secondaryFear = null;
        if (isset($sortedCatKeys[1]) && $simpleCategoryScores[$sortedCatKeys[1]] >= 50) {
            $secondaryFear = $sortedCatKeys[1];
        }

        $mentalEnergyLost = min(90, max(15, round($fearScore * 0.45 + ($missedMissionsRatio * 30))));
        $confidenceLoss   = min(85, max(10, round((100 - $readinessScore) * 0.4 + ($fearScore * 0.3))));

        // Protocol generation happens after triggers/beliefs are inferred (see below)

        // Top Triggers dynamically mapped to primary fear
        $triggersListMap = [
            'Comparison Anxiety' => [
                ['trigger' => 'Comparing Marks with Class Toppers', 'impact' => 'Very High'],
                ['trigger' => 'Post-Test Peer Discussions', 'impact' => 'High'],
                ['trigger' => 'Rank Percentile Fluctuations', 'impact' => 'High']
            ],
            'Memory Anxiety' => [
                ['trigger' => 'Pre-Exam Formula Amnesia Panic', 'impact' => 'Very High'],
                ['trigger' => 'Complex Multi-Step Equations', 'impact' => 'High'],
                ['trigger' => 'Time-Pressured Recall Sprints', 'impact' => 'High']
            ],
            'Fear of Failure' => [
                ['trigger' => 'Difficult Mock Tests', 'impact' => 'Very High'],
                ['trigger' => 'Low Accuracy on First 3 Questions', 'impact' => 'High'],
                ['trigger' => 'Negative Score Penalties', 'impact' => 'High']
            ],
            'Preparation Doubt' => [
                ['trigger' => 'Unfinished Syllabus Chapters', 'impact' => 'Very High'],
                ['trigger' => 'Solving Unfamiliar Question Patterns', 'impact' => 'High'],
                ['trigger' => 'Revision Backlog Stress', 'impact' => 'High']
            ],
            'Future Uncertainty' => [
                ['trigger' => 'Cutoff Rank Overthinking', 'impact' => 'Very High'],
                ['trigger' => 'Countdown Timer Distraction', 'impact' => 'High'],
                ['trigger' => 'Parent & College Expectations', 'impact' => 'High']
            ],
            'Judgment & Expectations' => [
                ['trigger' => 'Parent Score Inquiries', 'impact' => 'Very High'],
                ['trigger' => 'Peer Performance Comparison', 'impact' => 'High'],
                ['trigger' => 'Public Rank List Display', 'impact' => 'High']
            ]
        ];
        $triggersList = $triggersListMap[$primaryFear] ?? $triggersListMap['Fear of Failure'];

        // Hidden Beliefs Inference (Dynamic 20-Question Answer Scoring)
        $inferredBeliefs = self::inferHiddenBeliefs($answers, $primaryFear);

        // Protocol Generation Algorithm (v6.4 Fingerprint-Driven Engine)
        // Gather history count and telemetry flags for fingerprint
        $historyCount = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId)) ?: 0;
        $telemetryFlags = [
            'Daily Mission'      => $missedMissionsRatio < 0.5,
            'Focus Block'        => $activeFocusCount > 0,
            'Brain Dump Tracker' => $dumpCount > 0,
            'Exam Readiness'     => $readinessScore > 0,
            'Emergency Mode'     => false,
            'Confidence Dashboard' => false,
        ];
        $fingerprintContext = [
            'fear_score'      => $fearScore,
            'triggers'        => $triggersList,
            'beliefs'         => $inferredBeliefs,
            'custom_fear'     => '',
            'telemetry_flags' => $telemetryFlags,
            'history_ratings' => [],
            'recovery_stage'  => 'Acute Reset',
            'history_count'   => (int)$historyCount,
        ];
        $recoveryStatus = self::buildDynamicProtocol($primaryFear, $secondaryFear, $fingerprintContext);

        $treatmentConf = $recoveryStatus['_protocol_meta']['treatment_confidence'] ?? $diagnosisConfidencePct;
        $aiDiagnosis = "Based on {$weightAssessment}% assessment responses and {$weightTelemetry}% dashboard study telemetry, your primary blocker is {$primaryFear} (Score: {$fearScore}/100)" . ($secondaryFear ? " with secondary stress in {$secondaryFear}." : ".") . " Treatment Confidence: {$treatmentConf}%. Execute your personalized 5-task recovery protocol to begin your improvement trajectory.";

        $inserted = $wpdb->insert($table, [

            'student_id'         => $studentId,
            'primary_fear'       => $primaryFear,
            'fear_score'         => $fearScore,
            'mental_energy_lost' => $mentalEnergyLost,
            'confidence_loss'    => $confidenceLoss,
            'fear_dimensions'    => json_encode($fearDimensions),
            'top_triggers'       => json_encode($triggersList),
            'hidden_beliefs'     => json_encode($inferredBeliefs),
            'recovery_status'    => json_encode($recoveryStatus),
            'ai_diagnosis'       => $aiDiagnosis,
            'created_at'         => date('Y-m-d H:i:s')
        ]);

        if (!$inserted) {
            return new \WP_REST_Response(['error' => 'Failed to save assessment snapshot.'], 500);
        }

        return new \WP_REST_Response([
            'success'       => true,
            'assessment_id' => $wpdb->insert_id,
            'primary_fear'  => $primaryFear,
            'secondary_fear'=> $secondaryFear,
            'fear_score'    => $fearScore,
            'confidence'    => $diagnosisConfidencePct,
            'protocol_title'=> $recoveryStatus['_protocol_meta']['title'],
            'message'       => 'Fear Deconstructor assessment & dynamic protocol generated successfully.'
        ], 200);
    }

    /**
     * REST POST API: Update Recovery Task status (v4.1 Weighted Formula)
     */
    public function updateFearRecovery(\WP_REST_Request $request): \WP_REST_Response {
        $user = wp_get_current_user();
        $body = $request->get_json_params() ?: [];

        $studentId    = !empty($body['student_id']) ? (int)$body['student_id'] : (int)$user->ID;
        $assessmentId = !empty($body['assessment_id']) ? (int)$body['assessment_id'] : 0;
        $taskKey      = !empty($body['task_key']) ? sanitize_text_field($body['task_key']) : '';
        $newStatus    = !empty($body['status']) ? sanitize_text_field($body['status']) : 'Completed';

        if (!$studentId || empty($taskKey)) {
            return new \WP_REST_Response(['error' => 'Invalid parameters.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        if ($assessmentId > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND student_id = %d", $assessmentId, $studentId), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
        }

        if (!$row) {
            return new \WP_REST_Response(['error' => 'Assessment not found.'], 404);
        }

        $recovery = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
        if (!isset($recovery[$taskKey])) {
            return new \WP_REST_Response(['error' => "Task '{$taskKey}' not found in active protocol."], 400);
        }

        $recovery[$taskKey]['status'] = $newStatus;

        $totalTasks = 0;
        $doneTasks  = 0;
        foreach ($recovery as $k => $t) {
            if (strpos($k, 'task') === 0) {
                $totalTasks++;
                if (($t['status'] ?? '') === 'Completed') {
                    $doneTasks++;
                }
            }
        }

        // Unlock the next sequential task when one is completed
        if ($newStatus === 'Completed') {
            $taskNums = [];
            foreach ($recovery as $k => $t) {
                if (strpos($k, 'task') === 0 && is_array($t)) {
                    $num = (int)substr($k, 4);
                    if ($num > 0) $taskNums[] = $num;
                }
            }
            sort($taskNums);
            foreach ($taskNums as $tn) {
                $tk = 'task' . $tn;
                if (isset($recovery[$tk]) && ($recovery[$tk]['is_locked'] ?? false)) {
                    $prereq = $recovery[$tk]['prerequisite_id'] ?? '';
                    if (empty($prereq) || (isset($recovery[$prereq]) && ($recovery[$prereq]['status'] ?? '') === 'Completed')) {
                        $recovery[$tk]['is_locked'] = false;
                        break;
                    }
                }
            }
        }

        // Pure Intervention Completion Ratio Formula
        $overallPct = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100) : 0;
        $protocolStatus = ($overallPct === 100) ? 'Completed' : ($overallPct > 0 ? 'In Progress' : 'Not Started');

        // Generate completion report when hitting 100%
        $completionReport = null;
        if ($overallPct === 100) {
            $completionReport = self::generateProtocolCompletionReport($row, $recovery, $doneTasks, $totalTasks);
            if (!empty($completionReport)) {
                $recovery['_completion_report'] = $completionReport;
            }
        }

        $wpdb->update($table, [
            'recovery_status' => json_encode($recovery),
            'updated_at'      => date('Y-m-d H:i:s')
        ], ['id' => $row['id']]);

        return new \WP_REST_Response([
            'success'              => true,
            'task_key'             => $taskKey,
            'status'               => $newStatus,
            'overall_progress_pct' => $overallPct,
            'done_tasks'           => $doneTasks,
            'total_tasks'          => $totalTasks,
            'protocol_status'      => $protocolStatus,
            'recovery_status'      => $recovery,
            'completion_report'    => $completionReport
        ], 200);
    }


    /**
     * REST POST API: Save custom fear text and return personalized AI recommendation
     */
    public function saveCustomFear(\WP_REST_Request $request): \WP_REST_Response {
        $user = wp_get_current_user();
        $body = $request->get_json_params() ?: [];

        $studentId    = !empty($body['student_id']) ? (int)$body['student_id'] : (int)$user->ID;
        if (!$studentId) {
            $studentId = get_current_user_id() ?: 1;
        }

        $assessmentId = !empty($body['assessment_id']) ? (int)$body['assessment_id'] : 0;
        $customFear   = !empty($body['custom_fear']) ? sanitize_text_field(substr($body['custom_fear'], 0, 250)) : '';

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        // Ensure table exists and has custom_fear & ai_reflection columns
        $columns = $wpdb->get_results("SHOW COLUMNS FROM {$table}", ARRAY_A);
        if ($columns) {
            $columnNames = array_column($columns, 'Field');
            if (!in_array('custom_fear', $columnNames)) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN custom_fear text NULL");
            }
            if (!in_array('ai_reflection', $columnNames)) {
                $wpdb->query("ALTER TABLE {$table} ADD COLUMN ai_reflection text NULL");
            }
        }

        if ($assessmentId > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND student_id = %d", $assessmentId, $studentId), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
        }

        if (!$row) {
            $inserted = $wpdb->insert($table, [
                'student_id'   => $studentId,
                'primary_fear' => 'Fear of Failure',
                'fear_score'   => 50,
                'custom_fear'  => $customFear,
                'created_at'   => date('Y-m-d H:i:s')
            ]);
            if ($inserted === false) {
                error_log('[FearDeconstructor] INSERT Error: ' . $wpdb->last_error);
                return new \WP_REST_Response(['success' => false, 'error' => 'Database error inserting fear: ' . $wpdb->last_error], 500);
            }
            $assessmentId = $wpdb->insert_id;
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $assessmentId), ARRAY_A);
        }

        $primaryFear     = $row['primary_fear'] ?? 'Fear of Failure';
        $primaryToolMap = [
            'Comparison Anxiety'     => 'Victory Vault',
            'Memory Anxiety'         => 'Brain Dump Tracker',
            'Fear of Failure'        => 'Emergency Mode',
            'Preparation Doubt'      => 'Mock Autopsy',
            'Future Uncertainty'     => 'Focus Block',
            'Judgment & Expectations'=> 'Confidence Dashboard'
        ];
        $recommendedTool = $primaryToolMap[$primaryFear] ?? 'Brain Dump Tracker';
        $lowerFear       = strtolower($customFear);

        if (strpos($lowerFear, 'memory') !== false || strpos($lowerFear, 'formula') !== false || strpos($lowerFear, 'blank') !== false) {
            $recommendedTool  = 'Brain Dump Tracker';
            $aiRecommendation = "Fear of memory blankness occurs when information is stored passively. Perform a 5-minute pre-study Active Recall Formula Dump from memory before opening notes to strengthen retrieval pathways.";
        } elseif (strpos($lowerFear, 'comparison') !== false || strpos($lowerFear, 'peer') !== false || strpos($lowerFear, 'topper') !== false || strpos($lowerFear, 'pressure') !== false) {
            $recommendedTool  = 'Victory Vault';
            $aiRecommendation = "Peer comparison creates artificial urgency and shifts your attention away from your own progress. For the next seven days, avoid comparing your preparation with classmates after tests. Instead, review only your own mistakes and measure improvement against your previous performance. Small daily improvements build confidence far more effectively than external comparisons.";
        } elseif (strpos($lowerFear, 'focus') !== false || strpos($lowerFear, 'distraction') !== false || strpos($lowerFear, 'break') !== false || strpos($lowerFear, 'time') !== false) {
            $recommendedTool  = 'Focus Block';
            $aiRecommendation = "Focus exhaustion is caused by cognitive context-switching and over-monitoring time. Lock in 2 uninterrupted 25-minute Focus Blocks with zero phone notifications to restore deep study flow.";
        } elseif (strpos($lowerFear, 'burnout') !== false || strpos($lowerFear, 'exhaustion') !== false || strpos($lowerFear, 'fatigue') !== false || strpos($lowerFear, 'tired') !== false) {
            $recommendedTool  = 'Rest Engine';
            $aiRecommendation = "Academic burnout happens when cognitive load exceeds recovery capacity. Schedule one dedicated 30-minute cognitive reset window today without study screens or exam overthinking.";
        } elseif (strpos($lowerFear, 'failure') !== false || strpos($lowerFear, 'panic') !== false || strpos($lowerFear, 'ruin') !== false) {
            $recommendedTool  = 'Emergency Mode';
            $aiRecommendation = "Failure panic is a high-cortisol survival response triggered by overwhelming exam expectations. Break your study load into micro-missions to reset your nervous system and regain momentum.";
        } elseif (strpos($lowerFear, 'mock') !== false || strpos($lowerFear, 'test') !== false || strpos($lowerFear, 'score') !== false || strpos($lowerFear, 'preparation') !== false) {
            $recommendedTool  = 'Mock Autopsy';
            $aiRecommendation = "Preparation doubt and test score panic stem from focusing on marks instead of error patterns. Classify every mistake into conceptual vs silly errors. Fixing 3 conceptual bugs guarantees a score increase on your next test.";
        } elseif (strpos($lowerFear, 'confidence') !== false || strpos($lowerFear, 'doubt') !== false || strpos($lowerFear, 'low') !== false) {
            $recommendedTool  = 'Confidence Dashboard';
            $aiRecommendation = "Low confidence stems from tracking recent test outcomes instead of cumulative solved question accuracy. Focus on tracking daily execution velocity to rebuild internal self-efficacy.";
        } elseif (strpos($lowerFear, 'readiness') !== false || strpos($lowerFear, 'syllabus') !== false || strpos($lowerFear, 'completion') !== false) {
            $recommendedTool  = 'Exam Readiness Meter';
            $aiRecommendation = "Uncertainty about syllabus completion triggers pre-exam panic. Track your actual completed chapter count against exam requirements to anchor on objective preparation metrics.";
        } else {
            $aiRecommendation = "Your written fear highlights a specific execution barrier related to {$primaryFear}. Engage in active recall sessions to convert anxiety into structured daily progress.";
        }

        if (empty($customFear)) {
            $aiRecommendation = "Write your biggest fear above and press Save Fear.";
        }

        $now = date('Y-m-d H:i:s');
        $updated = $wpdb->update($table, [
            'custom_fear'  => $customFear,
            'ai_reflection'=> $aiRecommendation,
            'updated_at'   => $now
        ], ['id' => $row['id']]);

        if ($updated === false) {
            error_log('[FearDeconstructor] UPDATE Error: ' . $wpdb->last_error);
            return new \WP_REST_Response(['success' => false, 'error' => 'Database error updating fear: ' . $wpdb->last_error], 500);
        }

        return new \WP_REST_Response([
            'success'          => true,
            'assessment_id'    => $row['id'],
            'fear'             => $customFear,
            'custom_fear'      => $customFear,
            'ai_recommendation'=> $aiRecommendation,
            'recommended_tool' => $recommendedTool,
            'saved_at'         => date('h:i A'),
            'autosave_time'    => date('h:i A')
        ], 200);
    }



    /**
     * REST POST API: Rate a Fear Intervention (1-5 stars, v6.4)
     */
    public function rateFearIntervention(\WP_REST_Request $request): \WP_REST_Response {
        $user = wp_get_current_user();
        $body = $request->get_json_params() ?: [];

        $studentId    = !empty($body['student_id'])    ? (int)$body['student_id']    : (int)$user->ID;
        $assessmentId = !empty($body['assessment_id']) ? (int)$body['assessment_id'] : 0;
        $taskKey      = !empty($body['task_key'])      ? sanitize_text_field($body['task_key']) : '';
        $rating       = isset($body['rating'])         ? max(1, min(5, (int)$body['rating'])) : 3;

        if (!$studentId || empty($taskKey)) {
            return new \WP_REST_Response(['error' => 'Invalid parameters.'], 400);
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        if ($assessmentId > 0) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d AND student_id = %d", $assessmentId, $studentId), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
        }

        if (!$row) {
            return new \WP_REST_Response(['error' => 'Assessment not found.'], 404);
        }

        $recovery = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
        if (isset($recovery[$taskKey])) {
            $recovery[$taskKey]['rating']          = $rating;
            $recovery[$taskKey]['rated_at']        = date('Y-m-d H:i:s');
            $baseCooldown = (int)($recovery[$taskKey]['cooldown_days'] ?? 7);
            if ($rating >= 4) {
                $recovery[$taskKey]['adaptive_cooldown_days'] = max(3, $baseCooldown - 2);
            } elseif ($rating <= 2) {
                $recovery[$taskKey]['adaptive_cooldown_days'] = $baseCooldown + 3;
            } else {
                $recovery[$taskKey]['adaptive_cooldown_days'] = $baseCooldown;
            }
        }

        $wpdb->update($table, [
            'recovery_status' => json_encode($recovery),
            'updated_at'      => date('Y-m-d H:i:s')
        ], ['id' => $row['id']]);

        return new \WP_REST_Response(['success' => true, 'task_key' => $taskKey, 'rating' => $rating], 200);
    }

    /**
     * Ensures Panic Trigger Detector DB schema is up to date with all columns.
     */
    public static function ensurePanicDetectorTableSchema($wpdb): string {
        $table = $wpdb->prefix . 'cnm_panic_trigger_detector';
        $charset_collate = $wpdb->get_charset_collate();

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $sqlCreate = "CREATE TABLE {$table} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            assessment_answers text,
            panic_score int(11) NOT NULL DEFAULT 72,
            control_score int(11) NOT NULL DEFAULT 64,
            primary_trigger varchar(100) NOT NULL DEFAULT 'Exam Pressure',
            secondary_trigger varchar(100) DEFAULT NULL,
            trigger_frequency varchar(50) NOT NULL DEFAULT 'Frequent',
            trigger_categories text,
            top_situations text,
            vulnerable_moments text,
            hidden_thoughts text,
            reset_protocol text,
            trigger_progression text,
            ai_insight text,
            custom_panic_note text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_created (student_id, created_at)
        ) {$charset_collate};";

        dbDelta($sqlCreate);

        // Explicit column migration check for existing tables
        if (method_exists($wpdb, 'get_col')) {
            $existingColumns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
            if (is_array($existingColumns) && !empty($existingColumns)) {
                $requiredColumns = [
                    'assessment_answers'  => "ALTER TABLE {$table} ADD COLUMN assessment_answers text AFTER student_id",
                    'secondary_trigger'   => "ALTER TABLE {$table} ADD COLUMN secondary_trigger varchar(100) DEFAULT NULL AFTER primary_trigger",
                    'trigger_categories'  => "ALTER TABLE {$table} ADD COLUMN trigger_categories text AFTER trigger_frequency",
                    'top_situations'      => "ALTER TABLE {$table} ADD COLUMN top_situations text AFTER trigger_categories",
                    'vulnerable_moments'  => "ALTER TABLE {$table} ADD COLUMN vulnerable_moments text AFTER top_situations",
                    'hidden_thoughts'     => "ALTER TABLE {$table} ADD COLUMN hidden_thoughts text AFTER vulnerable_moments",
                    'reset_protocol'      => "ALTER TABLE {$table} ADD COLUMN reset_protocol text AFTER hidden_thoughts",
                    'trigger_progression' => "ALTER TABLE {$table} ADD COLUMN trigger_progression text AFTER reset_protocol",
                    'ai_insight'          => "ALTER TABLE {$table} ADD COLUMN ai_insight text AFTER trigger_progression",
                    'custom_panic_note'   => "ALTER TABLE {$table} ADD COLUMN custom_panic_note text AFTER ai_insight",
                ];

                foreach ($requiredColumns as $col => $alterSql) {
                    if (!in_array($col, $existingColumns, true)) {
                        $wpdb->query($alterSql);
                    }
                }
            }
        }

        return $table;
    }

    /**
     * REST POST API: Submit Panic Trigger Detector 20-Question Assessment
     */
    public function submitPanicDetector(\WP_REST_Request $request): \WP_REST_Response {
        ob_start();
        try {
            $user = wp_get_current_user();
            $body = $request->get_json_params() ?: [];

            $studentId = !empty($body['student_id']) ? (int)$body['student_id'] : (int)($user->ID ?? 0);
            if (!$studentId) {
                $studentId = get_current_user_id() ?: 1;
            }

            global $wpdb;
            $table = self::ensurePanicDetectorTableSchema($wpdb);

            $answers = !empty($body['answers']) && is_array($body['answers']) ? $body['answers'] : [];

            // 1. Calculate Category Scores & Panic Score
            $catMapping = [
                'Exam Pressure'     => [1, 4, 8, 17],
                'Time Pressure'     => [2, 5, 6, 7],
                'Performance Fear'  => [9, 10, 11, 19],
                'Self Doubt'        => [13, 18, 20],
                'External Factors'  => [15, 16, 17],
                'Memory Panic'      => [3, 12, 14]
            ];

            $catScores = [];
            foreach ($catMapping as $cat => $qIds) {
                $sum = 0;
                $cnt = 0;
                foreach ($qIds as $qid) {
                    $val = isset($answers[$qid]) ? max(1, min(5, (int)$answers[$qid])) : 3;
                    $sum += $val;
                    $cnt++;
                }
                $avgScale = $cnt > 0 ? ($sum / $cnt) : 3;
                $catScores[$cat] = (int)round((($avgScale - 1) / 4) * 100);
            }

            arsort($catScores);
            $sortedCatKeys   = array_keys($catScores);
            $primaryTrigger   = $sortedCatKeys[0] ?? 'Exam Pressure';
            $secondaryTrigger = (isset($sortedCatKeys[1]) && $catScores[$sortedCatKeys[1]] >= 40) ? $sortedCatKeys[1] : null;

            $qPanicScore = (int)round(array_sum($catScores) / count($catScores));

            // Telemetry Integration & Gradual Weighting (Safely guarded against missing tables)
            $tableMissions  = $wpdb->prefix . 'cnm_daily_missions';
            $tableFocus     = $wpdb->prefix . 'cnm_focus_sessions';
            $tableReadiness = $wpdb->prefix . 'cnm_exam_readiness';

            $totalMissions = 0;
            $doneMissions  = 0;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableMissions))) {
                $totalMissions  = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d", $studentId)) ?: 0;
                $doneMissions   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableMissions} WHERE student_id = %d AND is_completed = 1", $studentId)) ?: 0;
            }
            $missedRatio    = $totalMissions > 0 ? (1 - ($doneMissions / $totalMissions)) : 0.3;

            $readinessScore = 65;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableReadiness))) {
                $readinessScore = (int)$wpdb->get_var($wpdb->prepare("SELECT readiness_score FROM {$tableReadiness} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId)) ?: 65;
            }

            $focusCount = 0;
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tableFocus))) {
                $focusCount     = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$tableFocus} WHERE student_id = %d", $studentId)) ?: 0;
            }

            $historyCount   = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d", $studentId)) ?: 0;

            // Gradual Telemetry Weighting Adaptation
            $activeSignalsCount = 0;
            if ($totalMissions > 0) $activeSignalsCount++;
            if ($readinessScore > 0) $activeSignalsCount++;
            if ($focusCount > 0) $activeSignalsCount++;
            if ($historyCount > 0) $activeSignalsCount++;

            if ($activeSignalsCount >= 4) {
                $qWeight = 0.60; $tWeight = 0.40;
            } elseif ($activeSignalsCount >= 2) {
                $qWeight = 0.75; $tWeight = 0.25;
            } else {
                $qWeight = 0.90; $tWeight = 0.10;
            }

            $telemetryPenalty = (int)round(($missedRatio * 35) + ((100 - $readinessScore) * 0.45));
            $rawPanicScore = min(98, max(12, (int)round(($qPanicScore * $qWeight) + ($telemetryPenalty * $tWeight))));

            // Temporal Smoothing for PRI (Panic Response Index) (§3)
            $prevRow = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);
            if (!empty($prevRow['panic_score'])) {
                $prevPRI = (int)$prevRow['panic_score'];
                $panicScore = min(98, max(12, (int)round((0.70 * $rawPanicScore) + (0.30 * $prevPRI))));
            } else {
                $panicScore = $rawPanicScore;
            }

            $controlScore = min(95, max(15, (int)round(40 + ($readinessScore * 0.25) + ((1 - $missedRatio) * 25) - ($panicScore * 0.25) + min(10, $historyCount * 2))));

            if ($panicScore >= 75) $triggerFrequency = 'Very Frequent';
            elseif ($panicScore >= 55) $triggerFrequency = 'Frequent';
            elseif ($panicScore >= 35) $triggerFrequency = 'Occasional';
            else $triggerFrequency = 'Rare';

            $hiddenThoughts = self::inferHiddenPanicThoughts($answers);
            $topSituations = self::rankTopTriggerSituations($answers, $primaryTrigger);
            $vulnerableMoments = self::computeVulnerableMoments($answers);

            // Evolving Trigger Categories & Category Deltas (§5)
            $prevCategories = !empty($prevRow['trigger_categories']) ? json_decode($prevRow['trigger_categories'], true) : [];
            $prevCatMap = [];
            if (is_array($prevCategories)) {
                foreach ($prevCategories as $pCat) {
                    if (isset($pCat['name'], $pCat['pct'])) {
                        $prevCatMap[$pCat['name']] = (int)$pCat['pct'];
                    }
                }
            }

            $totalScoreSum = max(1, array_sum($catScores));
            $triggerCategories = [];
            foreach ($catScores as $cName => $cVal) {
                $pct = (int)round(($cVal / $totalScoreSum) * 100);
                $prevPct = $prevCatMap[$cName] ?? null;
                $trendLabel = '';
                if ($prevPct !== null) {
                    $diff = $pct - $prevPct;
                    if ($diff < 0) {
                        $trendLabel = "Improved ↓" . abs($diff) . "%";
                    } elseif ($diff > 0) {
                        $trendLabel = "Increasing ↑" . $diff . "%";
                    } else {
                        $trendLabel = "Stable";
                    }
                }
                $triggerCategories[] = [
                    'name'        => $cName,
                    'score'       => $cVal,
                    'pct'         => $pct,
                    'count'       => (int)round($cVal / 12),
                    'trend_label' => $trendLabel,
                ];
            }

            // Adaptive Reset Protocol Generation (§8)
            $resetProtocol = self::buildPanicResetProtocol($primaryTrigger, $secondaryTrigger, $answers);

            // Re-order steps if student previously completed specific step types
            if (!empty($prevRow['reset_protocol'])) {
                $prevProto = json_decode($prevRow['reset_protocol'], true);
                if (is_array($prevProto)) {
                    $completedTitles = [];
                    foreach ($prevProto as $pStep) {
                        if (($pStep['status'] ?? '') === 'Completed') {
                            $completedTitles[] = $pStep['title'] ?? '';
                        }
                    }
                    if (!empty($completedTitles)) {
                        usort($resetProtocol, function($a, $b) use ($completedTitles) {
                            $aComp = in_array($a['title'] ?? '', $completedTitles, true) ? 1 : 0;
                            $bComp = in_array($b['title'] ?? '', $completedTitles, true) ? 1 : 0;
                            return $bComp <=> $aComp;
                        });
                        // Re-index step numbers
                        foreach ($resetProtocol as $idx => &$rStep) {
                            $rStep['step_num'] = $idx + 1;
                        }
                    }
                }
            }

            // Trigger Progression Sequence Model
            $triggerProgression = self::generateTriggerProgression($primaryTrigger, $answers);

            // AI Insight with Active Reflection Learning (§9)
            $historyRows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 10", $studentId), ARRAY_A) ?: [];
            $aiInsight = self::generateAiPanicInsight($primaryTrigger, $secondaryTrigger, $panicScore, $controlScore, count($historyRows), $answers, $historyRows);

            $inserted = $wpdb->insert($table, [
                'student_id'          => $studentId,
                'assessment_answers'  => json_encode($answers),
                'panic_score'         => $panicScore,
                'control_score'       => $controlScore,
                'primary_trigger'     => $primaryTrigger,
                'secondary_trigger'   => $secondaryTrigger,
                'trigger_frequency'   => $triggerFrequency,
                'trigger_categories'  => json_encode($triggerCategories),
                'top_situations'      => json_encode($topSituations),
                'vulnerable_moments'  => json_encode($vulnerableMoments),
                'hidden_thoughts'     => json_encode($hiddenThoughts),
                'reset_protocol'      => json_encode($resetProtocol),
                'trigger_progression' => json_encode($triggerProgression),
                'ai_insight'          => $aiInsight,
                'custom_panic_note'   => '',
                'created_at'          => date('Y-m-d H:i:s')
            ]);

            ob_end_clean();

            if (!$inserted) {
                return new \WP_REST_Response(['error' => 'Failed to save panic assessment snapshot: ' . ($wpdb->last_error ?: 'DB insert failed.')], 500);
            }

            return new \WP_REST_Response([
                'success'           => true,
                'assessment_id'     => $wpdb->insert_id,
                'panic_score'       => $panicScore,
                'control_score'     => $controlScore,
                'primary_trigger'   => $primaryTrigger,
                'trigger_frequency' => $triggerFrequency,
                'message'           => 'Panic Trigger Detector assessment snapshot saved successfully.'
            ], 200);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            return new \WP_REST_Response(['error' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Toggle Panic Reset Protocol step status
     */
    public function togglePanicStep(\WP_REST_Request $request): \WP_REST_Response {
        ob_start();
        try {
            $user = wp_get_current_user();
            $body = $request->get_json_params() ?: [];

            $studentId = !empty($body['student_id']) ? (int)$body['student_id'] : (int)($user->ID ?? 0);
            $stepNum   = !empty($body['step_num']) ? (int)$body['step_num'] : 0;
            $status    = !empty($body['status']) ? sanitize_text_field($body['status']) : 'Completed';

            if (!$studentId || !$stepNum) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'Invalid parameters.'], 400);
            }

            global $wpdb;
            $table = $wpdb->prefix . 'cnm_panic_trigger_detector';
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);

            if (!$row) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'No panic snapshot found.'], 404);
            }

            $protocol = !empty($row['reset_protocol']) ? json_decode($row['reset_protocol'], true) : [];
            if (is_array($protocol)) {
                foreach ($protocol as &$step) {
                    if (($step['step_num'] ?? 0) === $stepNum) {
                        $step['status'] = $status;
                        break;
                    }
                }
            }

            $wpdb->update($table, ['reset_protocol' => json_encode($protocol)], ['id' => $row['id']]);
            ob_end_clean();

            return new \WP_REST_Response([
                'success' => true,
                'message' => "Step {$stepNum} updated to {$status}."
            ], 200);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            return new \WP_REST_Response(['error' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * REST POST API: Save Custom Panic Note
     */
    public function savePanicNote(\WP_REST_Request $request): \WP_REST_Response {
        ob_start();
        try {
            $user = wp_get_current_user();
            $body = $request->get_json_params() ?: [];

            $studentId = !empty($body['student_id']) ? (int)$body['student_id'] : (int)($user->ID ?? 0);
            $note      = !empty($body['note']) ? sanitize_text_field($body['note']) : '';

            if (!$studentId) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'Invalid student ID.'], 400);
            }

            global $wpdb;
            $table = $wpdb->prefix . 'cnm_panic_trigger_detector';
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT 1", $studentId), ARRAY_A);

            if (!$row) {
                ob_end_clean();
                return new \WP_REST_Response(['error' => 'No panic snapshot found.'], 404);
            }

            $wpdb->update($table, ['custom_panic_note' => $note], ['id' => $row['id']]);
            ob_end_clean();

            return new \WP_REST_Response(['success' => true, 'message' => 'Panic note saved successfully.'], 200);
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) ob_end_clean();
            return new \WP_REST_Response(['error' => 'Server Error: ' . $e->getMessage()], 500);
        }
    }

    public static function inferHiddenPanicThoughts(array $answers): array {
        $candidates = [
            [
                'thought'   => 'Trigger: Countdown timer reaching 30 mins → Reaction: Checks clock repeatedly',
                'evidence'  => 'Questions 2, 5, 6',
                'q'         => [2, 5, 6],
                'reasoning' => 'Performance Cost: Wastes 2.5 mins | Immediate Reset: Execute 90-second skip rule immediately.',
            ],
            [
                'thought'   => 'Trigger: Encountering 2 consecutive tough Qs → Reaction: Heart rate increases',
                'evidence'  => 'Questions 1, 4, 12',
                'q'         => [1, 4, 12],
                'reasoning' => 'Performance Cost: Confidence drops | Immediate Reset: Solve easiest warm-up question immediately.',
            ],
            [
                'thought'   => 'Trigger: Calculated answer does not match options → Reaction: Erases rough work',
                'evidence'  => 'Questions 10, 13, 18',
                'q'         => [10, 13, 18],
                'reasoning' => 'Performance Cost: Repetitive 3-min re-solving loop | Immediate Reset: Verify step 1 logic once & lock choice.',
            ],
            [
                'thought'   => 'Trigger: Hearing peers turning exam pages rapidly → Reaction: Glances around hall',
                'evidence'  => 'Questions 15, 16, 17',
                'q'         => [15, 16, 17],
                'reasoning' => 'Performance Cost: Loses solo focus rhythm | Immediate Reset: Visual tunnel grounding strictly inside rough paper.',
            ],
            [
                'thought'   => 'Trigger: Sudden formula recall blackout → Reaction: Stares at question blankly',
                'evidence'  => 'Questions 3, 12, 14',
                'q'         => [3, 12, 14],
                'reasoning' => 'Performance Cost: Retrieval paralysis | Immediate Reset: 30-second eye shift & keyword free-association.',
            ],
        ];

        $scored = [];
        foreach ($candidates as $c) {
            $sum = 0;
            foreach ($c['q'] as $qid) {
                $sum += (int)($answers[$qid] ?? 3);
            }
            $avgRating = count($c['q']) > 0 ? ($sum / count($c['q'])) : 3.0;
            $confidence = min(98, max(55, (int)round(($avgRating / 5.0) * 100)));

            $scored[] = [
                'thought'    => $c['thought'],
                'confidence' => "{$confidence}%",
                'evidence'   => $c['evidence'],
                'reasoning'  => $c['reasoning'],
                'score'      => $sum,
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, 3);
    }

    public static function rankTopTriggerSituations(array $answers, string $primaryTrigger): array {
        $questionLibrary = [
            1  => ['title' => 'First 5 minutes of opening high-stakes exam paper', 'sub' => 'Triggers initial adrenaline spike and mental freezing.', 'impact' => 'red'],
            2  => ['title' => 'Last 30 minutes countdown timer during mock tests', 'sub' => 'Causes calculation errors due to panic-driven rushing.', 'impact' => 'gold'],
            3  => ['title' => 'Encountering long multi-step numerical problems', 'sub' => 'Triggers working memory overload and problem avoidance.', 'impact' => 'red'],
            4  => ['title' => 'Encountering 2 consecutive difficult questions', 'sub' => 'Triggers sudden urge to rush and heart rate spike.', 'impact' => 'red'],
            5  => ['title' => 'Constantly checking the clock during problem solving', 'sub' => 'Disrupts cognitive focus and creates time anxiety.', 'impact' => 'gold'],
            6  => ['title' => 'Feeling slower than target pace per question', 'sub' => 'Triggers speed panic and option skipping errors.', 'impact' => 'gold'],
            7  => ['title' => 'Time-limited section changes during full mock tests', 'sub' => 'Creates fear of leaving high-weight questions unattempted.', 'impact' => 'purple'],
            8  => ['title' => 'Receiving lower mock test score than expected', 'sub' => 'Causes post-test distress and self-doubt loops.', 'impact' => 'purple'],
            9  => ['title' => 'Deciding between two close choices under penalty risk', 'sub' => 'Creates negative mark anxiety and selection paralysis.', 'impact' => 'gold'],
            10 => ['title' => 'Calculated numerical option not matching choice A–D', 'sub' => 'Creates self-doubt and repetitive re-solving loops.', 'impact' => 'gold'],
            11 => ['title' => 'Checking mock test answer key after completion', 'sub' => 'Triggers intense score anxiety and rank speculation.', 'impact' => 'purple'],
            12 => ['title' => 'Sudden formula blackout on core revised topics', 'sub' => 'Triggers pre-exam panic and retrieval paralysis.', 'impact' => 'red'],
            13 => ['title' => 'Re-solving questions repeatedly due to self-doubt', 'sub' => 'Wastes critical exam minutes on already solved problems.', 'impact' => 'gold'],
            14 => ['title' => 'Memory blackout on topics revised yesterday', 'sub' => 'Disrupts long-term retrieval confidence.', 'impact' => 'red'],
            15 => ['title' => 'Noticing peers turning exam pages rapidly', 'sub' => 'Creates social anxiety and comparison pressure.', 'impact' => 'purple'],
            16 => ['title' => 'Invigilator announcements or exam hall noise', 'sub' => 'Disrupts concentration and increases physiological stress.', 'impact' => 'purple'],
            17 => ['title' => 'Parental expectations & rank cutoff anxiety', 'sub' => 'Creates high-stakes pressure before exam start.', 'impact' => 'purple'],
            18 => ['title' => 'Difficulty regaining focus after panic spike', 'sub' => 'Prolongs stress impact across remaining paper.', 'impact' => 'gold'],
            19 => ['title' => 'Postponing scheduled mock tests due to dread', 'sub' => 'Creates practice avoidance and test anxiety buildup.', 'impact' => 'purple'],
            20 => ['title' => 'Lacking structured 30s calm-down technique', 'sub' => 'Leaves physiological arousal un-managed.', 'impact' => 'gold'],
        ];

        $scored = [];
        foreach ($questionLibrary as $qid => $sit) {
            $qVal = (int)($answers[$qid] ?? 3);
            $freqMocks = min(9, max(3, (int)round($qVal * 1.8)));
            $scored[] = [
                'title'     => $sit['title'],
                'sub'       => "Question {$qid} ({$qVal}/5 Rating): " . $sit['sub'],
                'impact'    => $sit['impact'],
                'frequency' => "Frequency: {$freqMocks}/10 Mocks",
                'score'     => $qVal * 10 + ($qid % 3),
            ];
        }

        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($scored, 0, 4);
    }

    public static function computeVulnerableMoments(array $answers): array {
        $moments = [
            ['text' => '🚨 During Mock Test Starts (First 5 Mins)', 'prob' => min(95, max(45, (int)($answers[1] ?? 3) * 19))],
            ['text' => '⚠️ Final 30 Mins Countdown Timer', 'prob' => min(98, max(45, (int)($answers[2] ?? 3) * 19))],
            ['text' => '⚡ Stuck on Complex Numerical Calculation', 'prob' => min(92, max(45, (int)($answers[10] ?? 3) * 18))],
            ['text' => '📉 Immediately After Mock Test Score Reveal', 'prob' => min(89, max(45, (int)($answers[8] ?? 3) * 17))],
            ['text' => '🔄 Re-solving Questions Mid-Test', 'prob' => min(87, max(45, (int)($answers[13] ?? 3) * 17))],
            ['text' => '👥 Observing Peer Page Turning Speed', 'prob' => min(86, max(45, (int)($answers[15] ?? 3) * 17))],
        ];

        usort($moments, fn($a, $b) => $b['prob'] <=> $a['prob']);
        $selected = array_slice($moments, 0, 3);
        $result = [];
        foreach ($selected as $m) {
            $result[] = "{$m['text']} ({$m['prob']}% Probability)";
        }
        return $result;
    }

    /**
     * Context-Specific Performance Reset Protocol Builder (v2.0)
     */
    public static function buildPanicResetProtocol(string $primaryTrigger, ?string $secondaryTrigger = null, array $answers = []): array {
        switch ($primaryTrigger) {
            case 'Time Pressure':
                return [
                    ['step_num' => 1, 'title' => 'Ignore Timer for Next 3 Questions', 'desc' => 'Cover or stop checking the countdown clock for the next 3 questions to break timer rush urgency.', 'icon' => '⏸️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Strict 90-Second Skip Rule', 'desc' => 'If a question blocks you for over 90 seconds, mark it for review and skip immediately.', 'icon' => '⏩', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Solve Easiest Available Question', 'desc' => 'Jump to a high-confidence, simple question to re-anchor solving rhythm and accuracy.', 'icon' => '🎯', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Resume Timing After Rhythm Returns', 'desc' => 'Re-check clock pace only after completing 3 questions smoothly without calculation errors.', 'icon' => '⏱️', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Grounding Anchor Sentence on Rough Paper', 'desc' => 'Write on rough paper: "Target accuracy over speed — one question at a time."', 'icon' => '📝', 'status' => 'Pending'],
                ];

            case 'Memory Panic':
                return [
                    ['step_num' => 1, 'title' => 'Stop Rereading Question Immediately', 'desc' => 'Lift your pen and stop re-reading the blocked question to halt working memory overload.', 'icon' => '👁️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Write Keyword on Rough Sheet', 'desc' => 'Write down 3 core formulas or keywords related to the chapter on rough paper without pressure.', 'icon' => '🧠', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Move to Next Question Cleanly', 'desc' => 'Skip immediately to an adjacent easy question to unblock long-term memory retrieval pathways.', 'icon' => '⏩', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Return After Confidence Rebuilds', 'desc' => 'Re-visit the skipped problem after securing 2 positive question outcomes.', 'icon' => '🔄', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Execute Step-1 Formula Verification', 'desc' => 'Apply the recalled formula structure and solve step 1 with steady focus.', 'icon' => '🎯', 'status' => 'Pending'],
                ];

            case 'External Factors':
                return [
                    ['step_num' => 1, 'title' => 'Look Only at Your Own Rough Paper', 'desc' => 'Shift your visual field strictly inside the borders of your rough work sheet.', 'icon' => '🛡️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Ignore Peer Page Turning Speed', 'desc' => 'Remind yourself: "Peer page turning speed has zero correlation with answer correctness."', 'icon' => '🧘', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => '4-7-8 Anchor Breathing (2 Cycles)', 'desc' => 'Inhale 4s, hold 7s, exhale 8s to deactivate social comparison adrenaline spikes.', 'icon' => '🫁', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Resume Solo Solving Sprint', 'desc' => 'Execute your solving plan for 5 uninterrupted minutes without looking around hall.', 'icon' => '⚡', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Lock Solo Focus Velocity', 'desc' => 'Maintain steady, independent solving momentum through the section.', 'icon' => '🎯', 'status' => 'Pending'],
                ];

            case 'Self Doubt':
                return [
                    ['step_num' => 1, 'title' => 'Stop Re-Solving Loop Immediately', 'desc' => 'Lift pen immediately when catching yourself re-checking an already solved numerical step.', 'icon' => '🚫', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => 'Physical Posture Reset', 'desc' => 'Sit upright, roll shoulders back, and un-clench jaw to release physical doubt tension.', 'icon' => '🧘', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Binary Option Elimination', 'desc' => 'Cross out 2 clearly impossible choices on rough paper to narrow focus with certainty.', 'icon' => '❌', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Verify Step 1 Logic Once', 'desc' => 'Check step 1 calculation logic once. If logic holds, trust your execution completely.', 'icon' => '✅', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Lock Answer & Advance Cleanly', 'desc' => 'Mark choice and move to next question without lingering or second-guessing.', 'icon' => '🎯', 'status' => 'Pending'],
                ];

            case 'Performance Fear':
            case 'Exam Pressure':
            default:
                return [
                    ['step_num' => 1, 'title' => 'Pause & Put Pen Down (30 Seconds)', 'desc' => 'Rest pen for 30 seconds upon detecting pre-test adrenaline or paper freeze urges.', 'icon' => '⏸️', 'status' => 'Pending'],
                    ['step_num' => 2, 'title' => '4-4-4 Box Breathing Reset', 'desc' => 'Inhale 4s, hold 4s, exhale 4s (3 cycles) to deactivate sympathetic nervous arousal.', 'icon' => '🫁', 'status' => 'Pending'],
                    ['step_num' => 3, 'title' => 'Easy Section Warm-Up Sprint', 'desc' => 'Solve 3 easy, high-confidence questions first to build early positive momentum.', 'icon' => '🚀', 'status' => 'Pending'],
                    ['step_num' => 4, 'title' => 'Write Grounding Anchor Sentence', 'desc' => 'Write on rough sheet: "Process over outcome — focus strictly on current question."', 'icon' => '📝', 'status' => 'Pending'],
                    ['step_num' => 5, 'title' => 'Controlled Solving Velocity', 'desc' => 'Re-enter solving plan at a steady, rhythmic pace with full execution composure.', 'icon' => '🎯', 'status' => 'Pending'],
                ];
        }
    }

    /**
     * Generate Performance Sequence Model (6-Stage v2.0)
     */
    public static function generateTriggerProgression(string $primaryTrigger, array $answers): array {
        $sequences = [
            'Time Pressure' => [
                'trigger'    => 'Trigger Event: Countdown timer entering final 20 minutes',
                'thought'    => 'Immediate Physical Response: Acute Urgency & Adrenaline Surge (Cortisol Spike)',
                'emotion'    => 'Performance Error: Rushing calculations, skipping option verification',
                'behaviour'  => 'Score Impact: Est. -8 marks lost to preventable calculation errors',
                'action'     => 'Recovery Action: Ignore timer for 3 Qs & Strict 90-Second Skip Rule',
                'outcome'    => 'Expected Outcome: Restored solving pace, eliminated silly errors'
            ],
            'Memory Panic' => [
                'trigger'    => 'Trigger Event: Encountering a complex formula question on revised topic',
                'thought'    => 'Immediate Physical Response: Working Memory Overload & Cognitive Paralysis',
                'emotion'    => 'Performance Error: Staring at question blankly, re-reading 4 times',
                'behaviour'  => 'Score Impact: Est. 4.5 minutes wasted with zero question progress',
                'action'     => 'Recovery Action: 30-Second Physical Stop & Keyword Free-Association',
                'outcome'    => 'Expected Outcome: Unblocked retrieval pathway & recalled formula structure'
            ],
            'External Factors' => [
                'trigger'    => 'Trigger Event: Noticing peers turning exam pages rapidly',
                'thought'    => 'Immediate Physical Response: Comparison Anxiety & Heart Rate Spike',
                'emotion'    => 'Performance Error: Glancing around hall, rushing current problem',
                'behaviour'  => 'Score Impact: Est. -5 marks due to loss of solo focus rhythm',
                'action'     => 'Recovery Action: Visual Tunnel Grounding strictly inside rough paper',
                'outcome'    => 'Expected Outcome: Re-anchored focus strictly to own problem solving'
            ],
            'Self Doubt' => [
                'trigger'    => 'Trigger Event: Calculated numerical answer does not match choice A–D',
                'thought'    => 'Immediate Physical Response: Hesitation & Confidence Drop',
                'emotion'    => 'Performance Error: Erasing correct rough work & re-solving from start',
                'behaviour'  => 'Score Impact: Est. 3.5 minutes wasted re-solving solved questions',
                'action'     => 'Recovery Action: Binary Option Elimination & Step-1 Verification Once',
                'outcome'    => 'Expected Outcome: Saved 3 minutes by trusting step-1 execution logic'
            ],
            'Exam Pressure' => [
                'trigger'    => 'Trigger Event: Encountering 2 consecutive difficult questions at test start',
                'thought'    => 'Immediate Physical Response: Pre-Exam Freeze & Tense Posture',
                'emotion'    => 'Performance Error: Rushed decision making & outcome speculation',
                'behaviour'  => 'Score Impact: Est. -10 marks due to early test momentum loss',
                'action'     => 'Recovery Action: 30-Second Pen Down Pause & Easy Warm-Up Sprint',
                'outcome'    => 'Expected Outcome: Restored emotional composure and steady solving velocity'
            ]
        ];

        return $sequences[$primaryTrigger] ?? $sequences['Exam Pressure'];
    }

    public static function generateAiPanicInsight(string $primaryTrigger, ?string $secondaryTrigger = null, int $panicScore = 72, int $controlScore = 64, int $historyCount = 0, array $answers = [], array $history = []): string {
        $topQs = [];
        if (!empty($answers)) {
            for ($i = 1; $i <= 20; $i++) {
                $v = (int)($answers[$i] ?? 3);
                if ($v >= 4) {
                    $topQs[] = "Question {$i} ({$v}/5 Rating)";
                }
            }
        }
        $topStr = !empty($topQs) ? implode(', ', array_slice($topQs, 0, 3)) : 'Question 2 (5/5 Rating)';

        // 1. Biggest Execution Leak
        $leak = "YOUR BIGGEST PERFORMANCE LEAK: Peak execution panic concentrations detected on {$topStr}. ";

        // 2. Why It Happens & Exam Impact
        $cause = "WHY IT HAPPENS: Under high-stakes test conditions, high ratings on these questions trigger automatic clock-checking and calculation rushing. ";
        $impact = "EXAM IMPACT: During exams, this causes speed anxiety, repetitive re-reading, and option erasure loops, risking up to 8–14 preventable marks. ";

        // 3. What Changed Since Last Assessment (Longitudinal Active Reflection Learning)
        $longitudinal = "";
        if (!empty($history[1])) {
            $prevRow = $history[1];
            $prevScore = (int)($prevRow['panic_score'] ?? $panicScore);
            $diff = $panicScore - $prevScore;
            $trendStr = $diff <= 0 ? "improved by " . abs($diff) . " points" : "increased by +" . $diff . " points";
            $pastNote = !empty($prevRow['custom_panic_note']) ? esc_html($prevRow['custom_panic_note']) : null;

            $longitudinal = "WHAT CHANGED SINCE YOUR LAST ASSESSMENT: Your Panic Response Index has {$trendStr} compared to your previous assessment. ";
            if ($pastNote) {
                $longitudinal .= "Your previous saved reflection noted: \"{$pastNote}\". The AI Performance Coach has adapted today's recovery plan to directly target this recurring pattern. ";
            }
        }

        // 4. Highest ROI Action & Expected Benefit
        switch ($primaryTrigger) {
            case 'Time Pressure':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Ignore the countdown timer for the next 3 questions and execute a strict 90-second skip rule. EXPECTED BENEFIT: Restores solving flow and eliminates calculation errors.";
                break;
            case 'Memory Panic':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Execute a 30-second physical stop, shift your gaze, and write down 3 chapter keywords on rough paper. EXPECTED BENEFIT: Unblocks long-term formula retrieval pathways.";
                break;
            case 'Self Doubt':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Eliminate 2 impossible options on rough paper and verify step-1 logic ONCE before locking choice. EXPECTED BENEFIT: Saves 3.5 minutes wasted on re-solving solved questions.";
                break;
            case 'External Factors':
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Restrict your visual gaze strictly inside the borders of your rough work paper. EXPECTED BENEFIT: Prevents social comparison adrenaline spikes from peer page turning.";
                break;
            default:
                $roi = "HIGHEST ROI ACTION TO CHANGE FIRST: Rest your pen for 30 seconds at test start, take 3 box breaths, and solve 3 easy warm-up questions first. EXPECTED BENEFIT: Re-establishes steady solving velocity.";
                break;
        }

        return $leak . $cause . $impact . $longitudinal . $roi;
    }

    /**
     * Single Source of Truth helper for Panic Trigger Detector Fingerprint
     */
    public static function computePanicFingerprint(array $row, array $history = []): array {
        $panicScore       = (int)($row['panic_score'] ?? 72);
        $controlScore     = (int)($row['control_score'] ?? 64);
        $primaryTrigger   = $row['primary_trigger'] ?? 'Exam Pressure';
        $secondaryTrigger = $row['secondary_trigger'] ?? null;
        $frequency        = $row['trigger_frequency'] ?? 'Frequent';

        $answers = !empty($row['assessment_answers']) ? json_decode($row['assessment_answers'], true) : [];
        if (!is_array($answers)) $answers = [];

        if ($panicScore <= 35) {
            $panicLevel = 'Low Panic Risk';
            $panicColor = '#10B981';
        } elseif ($panicScore <= 60) {
            $panicLevel = 'Moderate Panic Risk';
            $panicColor = '#F59E0B';
        } elseif ($panicScore <= 80) {
            $panicLevel = 'High Panic Risk';
            $panicColor = '#F97316';
        } else {
            $panicLevel = 'Critical Panic Risk';
            $panicColor = '#EF4444';
        }

        $categories = !empty($row['trigger_categories']) ? json_decode($row['trigger_categories'], true) : [];
        if (!is_array($categories)) $categories = [];

        $topSituations = !empty($row['top_situations']) ? json_decode($row['top_situations'], true) : [];
        if (!is_array($topSituations)) {
            $topSituations = self::rankTopTriggerSituations($answers, $primaryTrigger);
        }

        $vulnerableMoments = !empty($row['vulnerable_moments']) ? json_decode($row['vulnerable_moments'], true) : [];
        if (!is_array($vulnerableMoments)) {
            $vulnerableMoments = self::computeVulnerableMoments($answers);
        }

        $hiddenThoughts = !empty($row['hidden_thoughts']) ? json_decode($row['hidden_thoughts'], true) : [];
        if (!is_array($hiddenThoughts)) {
            $hiddenThoughts = self::inferHiddenPanicThoughts($answers);
        }

        $resetProtocol = !empty($row['reset_protocol']) ? json_decode($row['reset_protocol'], true) : [];
        if (!is_array($resetProtocol)) {
            $resetProtocol = self::buildPanicResetProtocol($primaryTrigger, $secondaryTrigger, $answers);
        }

        $triggerProgression = !empty($row['trigger_progression']) ? json_decode($row['trigger_progression'], true) : [];
        if (!is_array($triggerProgression)) {
            $triggerProgression = self::generateTriggerProgression($primaryTrigger, $answers);
        }

        $aiInsight = !empty($row['ai_insight']) ? $row['ai_insight'] : self::generateAiPanicInsight($primaryTrigger, $secondaryTrigger, $panicScore, $controlScore, count($history), $answers, $history);

        // Performance Psychology Metrics (v2.4 - Final Architectural Refinement)
        $speedCategory = $controlScore >= 75 ? 'Fast Recovery (AI Est. ~30–45s)' : ($controlScore >= 55 ? 'Moderate Recovery (AI Est. ~45–75s)' : 'Slow Recovery (AI Est. ~75–120s)');
        $execStab = max(40, min(95, (int)round(30 + ($controlScore * 0.6) - ($panicScore * 0.15))));
        $timeLostVal = max(1.5, min(12.0, ($panicScore / 100) * 10));
        $timeLost = sprintf("%.1f minutes (AI Est.)", $timeLostVal);
        $marksAtRisk = max(4, (int)round(($panicScore / 100) * 16));

        // Diagnosis Confidence (§11)
        $answeredCount = count($answers);
        $qualityScore = ($answeredCount / 20.0) * 80;
        if (!empty($history)) $qualityScore += 12;
        else $qualityScore += 8;
        $diagnosisConfidence = min(99, max(65, (int)round($qualityScore)));

        // Longitudinal History Story (§4 & §8)
        $historyCount = count($history);
        $historyStory = "Initial assessment benchmark established.";
        if ($historyCount >= 2 && !empty($history[1])) {
            $prevScore = (int)($history[1]['panic_score'] ?? $panicScore);
            $diff = $panicScore - $prevScore;
            $prevTrig = $history[1]['primary_trigger'] ?? '';
            if ($prevTrig && $prevTrig !== $primaryTrigger) {
                $historyStory = "Trigger shifted from '{$prevTrig}' to '{$primaryTrigger}'. Overall PRI " . ($diff <= 0 ? "improved by " . abs($diff) . " pts." : "increased by +" . $diff . " pts.");
            } else {
                $historyStory = "Primary trigger '{$primaryTrigger}' remains consistent across last {$historyCount} assessments. PRI " . ($diff <= 0 ? "improved by " . abs($diff) . " pts." : "increased by +" . $diff . " pts.");
            }
        }

        // 1. Predictive Performance Engine (§1)
        $predictiveEngine = [
            'mock_panic_probability'     => "{$panicScore}% (AI Prediction)",
            'next_mock_primary_trigger'   => $primaryTrigger,
            'highest_risk_exam_phase'    => ($primaryTrigger === 'Time Pressure' ? 'Final 30 Minutes of Test' : ($primaryTrigger === 'Exam Pressure' ? 'First 5 Minutes of Exam' : 'Mid-Test Numerical Section')),
            'vulnerable_subject_types'   => ($primaryTrigger === 'Time Pressure' ? 'High-Speed Numerical Math & Physics' : ($primaryTrigger === 'Memory Panic' ? 'Formula & Reaction Mechanism Chemistry' : 'Complex Multi-Concept Problems')),
            'estimated_marks_at_risk'   => "Est. -{$marksAtRisk} Marks (AI Estimate)",
            'estimated_time_loss'        => "Est. ~{$timeLostVal} minutes lost per mock (AI Estimate)",
            'execution_breakdown_prob'   => max(20, min(95, $panicScore + 5)) . "% (AI Estimate)"
        ];

        // 2. Cross-Tool Intelligence (§2)
        $crossToolIntelligence = [
            'fear_deconstructor_status'  => "Root-cause fear deconstruction active",
            'readiness_meter_status'     => "Exam Readiness score integrated into resilience weighting",
            'focus_blocks_status'        => "Focus session telemetry integrated into execution stability",
            'synthesis_insight'          => "Cross-tool synthesis: Execution stability index is {$execStab}%. Active focus sessions reduce memory-retrieval panic by strengthening retrieval pathways."
        ];

        // 3. Recovery Effectiveness Measurement (§3)
        $recoveryEffectiveness = [
            'recovery_speed_trend'       => $speedCategory,
            'protocol_completion_rate'   => min(95, max(50, 60 + ($historyCount * 5))) . "% Adherence Rate",
            'successful_recovery_pct'    => min(92, max(45, 55 + ($controlScore * 0.4))) . "% Recovery Rate",
            'avg_time_to_regain_focus'   => "~" . max(30, (int)round(90 - ($controlScore * 0.5))) . " seconds"
        ];

        // 4. Multi-Trigger Combination Engine (§4)
        $multiTriggerCombination = [
            'primary'   => $primaryTrigger,
            'secondary' => $secondaryTrigger ?: 'None',
            'compound_vector' => $secondaryTrigger ? "{$primaryTrigger} + {$secondaryTrigger}" : $primaryTrigger,
            'risk_explanation' => $secondaryTrigger ? "Combining {$primaryTrigger} with {$secondaryTrigger} creates a compound execution risk loop where timer stress accelerates self-doubt." : "Single primary vector active."
        ];

        // 5. Long-Term AI Memory (§7)
        $longTermMemory = [
            'recurring_triggers'            => [$primaryTrigger],
            'recurring_execution_mistakes'  => [($hiddenThoughts[0]['thought'] ?? 'Clock-checking impulse')],
            'successful_recovery_techniques'=> [$resetProtocol[0]['title'] ?? '90-Second Skip Rule'],
            'reflection_history_count'      => $historyCount
        ];

        $riskForecast = [
            'panic_probability'           => "{$panicScore}% (AI Estimate)",
            'most_likely_trigger'         => $primaryTrigger,
            'highest_risk_phase'          => ($primaryTrigger === 'Time Pressure' ? 'Final 30 Minutes of Test' : ($primaryTrigger === 'Exam Pressure' ? 'First 5 Minutes of Exam' : 'Mid-Test Numerical Section')),
            'estimated_marks_at_risk'     => "Est. -{$marksAtRisk} Marks (AI Estimate)",
            'performance_stability_trend' => "Execution Stability {$execStab}% (Control Score: {$controlScore}%)",
            'actionable_consequence'      => "If unchanged, you are most likely to lose marks during " . ($primaryTrigger === 'Time Pressure' ? 'the final 30 minutes countdown timer.' : 'the initial test start phase.') . " Executing your 5-step reset protocol reduces this risk by up to 65%."
        ];

        $explainability = [
            'diagnosis_confidence'      => "{$diagnosisConfidence}% Confidence",
            'pri_formula'               => "Panic Response Index (PRI) {$panicScore}/100 derived from 20-question profile and active telemetry.",
            'primary_trigger_reason'    => "Primary trigger '{$primaryTrigger}' selected with highest dimension score. Secondary trigger: " . ($secondaryTrigger ?: 'None'),
            'top_scoring_questions'     => array_keys(array_filter($answers, fn($v) => $v >= 4)),
            'recommendation_rationale'  => "Recommended because Questions " . implode(', ', array_slice(array_keys(array_filter($answers, fn($v) => $v >= 4)), 0, 3)) . " scored high intensity.",
            'marks_at_risk_derivation'  => "Derived from PRI ({$panicScore}) multiplied by average question error rate under stress.",
            'recovery_speed_derivation' => "Derived from Control Score ({$controlScore}%) and active focus session telemetry.",
            'reflection_ai_learning'    => !empty($history[1]['custom_panic_note']) ? "Active AI learning incorporated past reflection note from previous assessment." : "Baseline AI insight generated."
        ];

        $versionMetadata = [
            'algorithm_version'     => 'v2.5',
            'formula_version'       => '2.5.0',
            'weight_profile'        => '2026-A',
            'prediction_engine'     => '2.5',
            'recommendation_engine' => '2.5'
        ];

        return [
            'panic_score'             => $panicScore,
            'panic_response_index'    => $panicScore,
            'control_score'           => $controlScore,
            'primary_trigger'         => $primaryTrigger,
            'secondary_trigger'       => $secondaryTrigger,
            'trigger_frequency'       => $frequency,
            'panic_level'             => $panicLevel,
            'panic_color'             => $panicColor,
            'trigger_categories'      => $categories,
            'top_situations'          => $topSituations,
            'vulnerable_moments'      => $vulnerableMoments,
            'hidden_thoughts'         => $hiddenThoughts,
            'reset_protocol'          => $resetProtocol,
            'trigger_progression'     => $triggerProgression,
            'ai_insight'              => $aiInsight,
            'custom_panic_note'       => $row['custom_panic_note'] ?? '',
            'history_count'           => $historyCount,
            'history_story'           => $historyStory,
            'diagnosis_confidence'    => "{$diagnosisConfidence}%",
            'predictive_engine'       => $predictiveEngine,
            'cross_tool_intelligence' => $crossToolIntelligence,
            'recovery_effectiveness'  => $recoveryEffectiveness,
            'multi_trigger_combination'=> $multiTriggerCombination,
            'long_term_ai_memory'     => $longTermMemory,
            'risk_forecast'           => $riskForecast,
            'explainability'          => $explainability,
            'version_metadata'        => $versionMetadata,
        ];
    }

    /**
     * Generate Protocol Completion Report when 100% reached (v6.4)
     */
    public static function generateProtocolCompletionReport(array $row, array $recovery, int $doneTasks, int $totalTasks): array {
        $protocolMeta   = $recovery['_protocol_meta'] ?? [];
        $startingScore  = (int)($row['fear_score'] ?? 0);
        $primaryFear    = $row['primary_fear'] ?? 'Fear of Failure';

        // Calculate most/least effective from ratings
        $rated = [];
        foreach ($recovery as $k => $t) {
            if (strpos($k, 'task') === 0 && is_array($t) && isset($t['rating'])) {
                $rated[$k] = ['title' => $t['title'] ?? $k, 'rating' => (int)$t['rating']];
            }
        }

        $mostEffective  = '-';
        $leastEffective = '-';
        $avgRating      = 0;

        if (!empty($rated)) {
            uasort($rated, fn($a, $b) => $b['rating'] <=> $a['rating']);
            $ratings = array_column(array_values($rated), 'rating');
            $avgRating = round(array_sum($ratings) / count($ratings), 1);
            $mostEffective  = array_values($rated)[0]['title'] ?? '-';
            $leastEffective = array_values($rated)[count($rated) - 1]['title'] ?? '-';
        }

        // Estimate ending score: scale down by expected_reduction sum
        $totalExpected = 0;
        foreach ($recovery as $k => $t) {
            if (strpos($k, 'task') === 0 && is_array($t) && ($t['status'] ?? '') === 'Completed') {
                $totalExpected += (int)($t['expected_reduction'] ?? 3);
            }
        }
        $endingScore   = max(0, $startingScore - $totalExpected);
        $fearReduction = $startingScore - $endingScore;

        return [
            'protocol_title'      => $protocolMeta['title'] ?? "Recovery Protocol: {$primaryFear}",
            'primary_fear'        => $primaryFear,
            'starting_score'      => $startingScore,
            'ending_score'        => $endingScore,
            'fear_reduction'      => $fearReduction,
            'completed_tasks'     => $doneTasks,
            'total_tasks'         => $totalTasks,
            'most_effective'      => $mostEffective,
            'least_effective'     => $leastEffective,
            'avg_student_rating'  => $avgRating,
            'recommended_next'    => $fearReduction >= 10 ? 'Proceed to your next Fear Assessment.' : 'Continue with the next Recovery Protocol to deepen your improvement.',
            'completion_date'     => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Master Intervention Library & Protocol Generator (v6.4 True AI Personalization)
     *
     * @param string      $primaryFear
     * @param string|null $secondaryFear
     * @param array       $context  Full fingerprint context: fear_score, triggers, beliefs, custom_fear,
     *                              telemetry_flags, history_ratings, recovery_stage
     */
    /**
     * Dynamic Hidden Belief Inference Engine with Intelligent Rotation & Confidence (Requirement 4)
     * Maps 20 assessment question answers to scored hidden belief evidence clusters and rotates variations.
     */
    public static function inferHiddenBeliefs(array $answers, string $primaryFear, int $historyCount = 0): array {
        $candidateBeliefs = [
            [
                'variations' => [
                    '"I compare myself constantly with toppers."',
                    '"Comparing my scores to top rankers causes severe anxiety."',
                    '"I feel overwhelmed when evaluating my progress against peer toppers."'
                ],
                'evidence'   => 'Questions 2, 8, 17',
                'q'          => [2, 8, 17],
            ],
            [
                'variations' => [
                    '"I keep revising notes because I feel unprepared."',
                    '"I repeatedly reread notes due to a persistent fear of knowledge gaps."',
                    '"Over-revising notes is my psychological defense against feeling unready."'
                ],
                'evidence'   => 'Questions 3, 12, 18',
                'q'          => [3, 12, 18],
            ],
            [
                'variations' => [
                    '"I fear disappointing my parents."',
                    '"Parental expectations create intense pressure during test preparation."',
                    '"I worry my final cutoff score will fail to meet family expectations."'
                ],
                'evidence'   => 'Questions 6, 15, 20',
                'q'          => [6, 15, 20],
            ],
            [
                'variations' => [
                    '"I postpone tests because I fear low scores."',
                    '"Delaying mock tests is my way of avoiding negative score feedback."',
                    '"Test avoidance stems from my fear of receiving a low percentile."'
                ],
                'evidence'   => 'Questions 1, 4, 14',
                'q'          => [1, 4, 14],
            ],
            [
                'variations' => [
                    '"I fear my mind will go blank in the exam."',
                    '"Exam panic makes me worry I will experience a sudden memory blackout."',
                    '"I dread freezing up during time-pressured exam questions."'
                ],
                'evidence'   => 'Questions 4, 11, 19',
                'q'          => [4, 11, 19],
            ],
            [
                'variations' => [
                    '"One mistake ruins my entire exam trajectory."',
                    '"I feel a single negative mark invalidates all my preparation."',
                    '"Minor early mistakes trigger catastrophic thinking about the whole test."'
                ],
                'evidence'   => 'Questions 5, 7, 12',
                'q'          => [5, 7, 12],
            ],
            [
                'variations' => [
                    '"If I fail once, I will never recover."',
                    '"A low mock score feels like permanent evidence of incompetence."',
                    '"I treat temporary score drops as unrecoverable failures."'
                ],
                'evidence'   => 'Questions 5, 9, 15',
                'q'          => [5, 9, 15],
            ],
            [
                'variations' => [
                    '"Everyone else is studying more efficiently than me."',
                    '"I constantly assume peers are covering syllabus material faster."',
                    '"I worry my study methodology is inherently inferior to others."'
                ],
                'evidence'   => 'Questions 8, 13, 16',
                'q'          => [8, 13, 16],
            ],
            [
                'variations' => [
                    '"I will run out of time before finishing the paper."',
                    '"Timer pressure makes me rush and commit unforced silly errors."',
                    '"Clock anxiety prevents me from attempting solvable questions calmly."'
                ],
                'evidence'   => 'Questions 10, 14, 18',
                'q'          => [10, 14, 18],
            ],
            [
                'variations' => [
                    '"My hard work won\'t reflect in the final cutoff rank."',
                    '"I doubt my effort will translate into a high-percentile outcome."',
                    '"Syllabus coverage effort feels disconnected from my exam day rank."'
                ],
                'evidence'   => 'Questions 9, 17, 20',
                'q'          => [9, 17, 20],
            ],
        ];

        $scored = [];
        foreach ($candidateBeliefs as $cIdx => $cb) {
            $sum = 0;
            foreach ($cb['q'] as $qid) {
                $sum += (int)($answers[$qid] ?? 3);
            }
            $varCount = count($cb['variations']);
            $varIdx   = ($historyCount + $cIdx) % $varCount;
            $text     = $cb['variations'][$varIdx];
            $confidence = min(98, max(60, (int)round(($sum / 15) * 100)));

            $scored[] = [
                'text'       => $text,
                'evidence'   => $cb['evidence'],
                'confidence' => $confidence,
                'score'      => $sum,
            ];
        }

        usort($scored, function($a, $b) {
            return $b['score'] <=> $a['score'];
        });

        // Select top 3 highest-scoring beliefs
        $selected = array_slice($scored, 0, 3);
        $result = [];
        foreach ($selected as $item) {
            $result[] = $item['text'];
        }

        return $result;
    }

    /**
     * Requirement 6 & 9: Dynamic Historical Trend Detection & Longitudinal Fear Tracking
     */
    public static function analyzeHistoricalTrends(array $history): array {
        if (empty($history)) {
            return [
                'trend' => 'Stable',
                'overall_delta' => 0,
                'recent_delta' => 0,
                'insight' => 'Initial baseline established. Complete follow-up assessments to track recovery trends.',
                'session_count' => 1,
            ];
        }

        $chrono = array_values($history);
        if (isset($chrono[0]['created_at'], $chrono[count($chrono)-1]['created_at'])) {
            if (strtotime($chrono[0]['created_at']) > strtotime($chrono[count($chrono)-1]['created_at'])) {
                $chrono = array_reverse($chrono);
            }
        }

        $count = count($chrono);
        $oldest = (int)($chrono[0]['fear_score'] ?? 50);
        $latest = (int)($chrono[$count - 1]['fear_score'] ?? 50);
        $overallDelta = $latest - $oldest;

        $recentDelta = 0;
        if ($count >= 2) {
            $prev = (int)($chrono[$count - 2]['fear_score'] ?? 50);
            $recentDelta = $latest - $prev;
        }

        if ($overallDelta <= -15 || $recentDelta <= -12) {
            $trendStatus = 'Rapid Recovery';
            $insight = "Significant recovery observed! Fear score decreased by " . abs($overallDelta) . " points since initial baseline.";
        } elseif ($overallDelta <= -5 || $recentDelta <= -4) {
            $trendStatus = 'Improving';
            $insight = "Consistent positive trajectory. Fear score reduced by " . abs($overallDelta) . " points overall.";
        } elseif (abs($recentDelta) <= 3 && $count >= 3) {
            $trendStatus = 'Plateau';
            $insight = "Recovery trajectory has stabilized. Focus on executing targeted daily reflection to break through plateau.";
        } elseif ($recentDelta >= 5) {
            $trendStatus = 'Worsening';
            $insight = "Recent stress spike detected (+" . $recentDelta . " pts). Execute an immediate acute protocol reset.";
        } else {
            $trendStatus = 'Stable';
            $insight = "Fear levels remain stable at " . $latest . "/100. Regular reflection maintains psychological resilience.";
        }

        return [
            'trend' => $trendStatus,
            'overall_delta' => $overallDelta,
            'recent_delta' => $recentDelta,
            'insight' => $insight,
            'session_count' => $count,
        ];
    }

    /**
     * Single Source of Truth for Psychological Fingerprint & Derived Metrics (Requirement 7)
     */
    public static function buildPsychologicalFingerprint(array $row, array $history = []): array {
        $primaryFear   = $row['primary_fear'] ?? 'Fear of Failure';
        $fearScore     = (int)($row['fear_score'] ?? 50);
        $mentalEnergy  = (int)($row['mental_energy_lost'] ?? 35);
        $confidenceLoss= (int)($row['confidence_loss'] ?? 28);

        $historyCount  = max(1, count($history));
        $oldestRow     = !empty($history) ? $history[count($history) - 1] : $row;
        $startingScore = (int)($oldestRow['fear_score'] ?? $fearScore);

        // Requirement 1: Multi-Signal Unified Recovery Progress Engine
        // 1. Reassessment fear reduction progress (40%)
        $reassessProg = 0;
        if ($startingScore > 0 && $historyCount > 1) {
            $diff = $startingScore - $fearScore;
            $reassessProg = max(0, min(100, (int)round(($diff / $startingScore) * 100)));
        }

        // 2. Protocol task execution progress (20%)
        $recStatus = !empty($row['recovery_status']) ? json_decode($row['recovery_status'], true) : [];
        $meta = is_array($recStatus) ? ($recStatus['_protocol_meta'] ?? []) : [];
        $doneTasks = 0;
        $totalTasks = 0;
        if (is_array($recStatus)) {
            foreach ($recStatus as $k => $t) {
                if (strpos($k, 'task') === 0 && is_array($t)) {
                    $totalTasks++;
                    if (($t['status'] ?? '') === 'Completed') $doneTasks++;
                }
            }
        }
        $protoProg = ($totalTasks > 0) ? (int)round(($doneTasks / $totalTasks) * 100) : 0;

        // 3. Telemetry activity progress (40%)
        $teleProg = min(100, max(0, ($historyCount > 1 ? 40 : 20) + ($doneTasks > 0 ? 30 : 10) + 30));

        // Unified Formula across module: 40% Reassessment + 40% Telemetry + 20% Protocol
        $recoveryProgressPct = max(0, min(100, (int)round(($reassessProg * 0.40) + ($teleProg * 0.40) + ($protoProg * 0.20))));

        // Requirement 5 & 8: Dynamic Confidence Indicators for Inferred Metrics
        $treatmentConf = (int)($meta['treatment_confidence'] ?? min(97, max(55, 45 + ($historyCount * 3) + 20)));
        $mentalEnergyConf = min(98, max(60, (int)round(60 + min(20, $historyCount * 3) + ($fearScore > 0 ? 15 : 0))));
        $confidenceLossConf = min(98, max(60, (int)round(60 + min(20, $historyCount * 3) + ($fearScore > 0 ? 15 : 0))));

        // Requirement 6 & 9: Longitudinal Trend Analysis
        $trendAnalysis = self::analyzeHistoricalTrends($history);

        $hiddenBeliefs = !empty($row['hidden_beliefs']) ? json_decode($row['hidden_beliefs'], true) : [];
        if (!is_array($hiddenBeliefs)) $hiddenBeliefs = [];

        $topTriggers = !empty($row['top_triggers']) ? json_decode($row['top_triggers'], true) : [];
        if (!is_array($topTriggers)) $topTriggers = [];

        $fearDimensions = !empty($row['fear_dimensions']) ? json_decode($row['fear_dimensions'], true) : [];
        if (!is_array($fearDimensions)) $fearDimensions = [];

        return [
            'primary_fear'               => $primaryFear,
            'fear_score'                 => $fearScore,
            'mental_energy_lost'         => $mentalEnergy,
            'mental_energy_confidence'   => $mentalEnergyConf,
            'confidence_loss'            => $confidenceLoss,
            'confidence_loss_confidence' => $confidenceLossConf,
            'history_count'              => $historyCount,
            'starting_score'             => $startingScore,
            'recovery_progress_pct'      => $recoveryProgressPct,
            'reassessment_progress'      => $reassessProg,
            'protocol_progress'          => $protoProg,
            'telemetry_progress'         => $teleProg,
            'treatment_confidence'        => $treatmentConf,
            'longitudinal_trend'         => $trendAnalysis['trend'],
            'trend_insight'              => $trendAnalysis['insight'],
            'hidden_beliefs'             => $hiddenBeliefs,
            'top_triggers'               => $topTriggers,
            'fear_dimensions'            => $fearDimensions,
            'ai_diagnosis'               => $row['ai_diagnosis'] ?? '',
            'custom_fear'                => $row['custom_fear'] ?? '',
            'ai_reflection'              => $row['ai_reflection'] ?? '',
        ];
    }

    /**
     * Build Dynamic Recovery Protocol Engine v6.4
     */
    public static function buildDynamicProtocol(string $primaryFear, ?string $secondaryFear = null, array $context = []): array {

        // ─── MASTER INTERVENTION LIBRARY ─────────────────────────────────
        // Schema per intervention:
        //   id, title, desc, methodology, difficulty, duration, psychological_goal,
        //   primary_fear, secondary_fear (optional), trigger_tags, belief_tags,
        //   min_score, max_score, telemetry_req (optional flag), cooldown_days,
        //   can_repeat, expected_reduction, expected_confidence_gain
        $library = [

            // ── COMPARISON ANXIETY ──
            ['id'=>'comp_vel','title'=>'Self-Velocity Tracker Update','desc'=>'Compare today\'s solved question count against your own previous 7-day average instead of comparing yourself with other students. Write two observations about your personal growth.','methodology'=>'Execution','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Shift comparison frame from peers to personal growth trajectory','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['rank_check','peer_comparison'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'comp_detox','title'=>'Topper Detox Session','desc'=>'Spend one complete study session without checking rank lists, topper discussions, or peer Telegram groups. At the end, write what you accomplished independently.','methodology'=>'Behavioral Exposure','difficulty'=>'Medium','duration'=>'60 min','psychological_goal'=>'Reduce environmental comparison triggers for one full session','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['peer_comparison','social_anxiety'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'comp_journal','title'=>'Mistake Pattern Journal','desc'=>'Review your last mock test and classify every mistake into Concept Error, Silly Error, or Time Error strictly against your own baseline — not peer averages.','methodology'=>'Reflection','difficulty'=>'Hard','duration'=>'30 min','psychological_goal'=>'Anchor post-test analysis to internal metrics only','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['mock_test_panic','rank_check'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>50,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>6,'expected_confidence_gain'=>7],
            ['id'=>'comp_vault','title'=>'Victory Vault Reflection Log','desc'=>'Document 3 past academic breakthroughs and difficult questions you solved independently to anchor self-efficacy. Spend 5 minutes re-reading past wins before your next session.','methodology'=>'Cognitive Reframing','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Build internal evidence base of competence independent of external comparison','primary_fear'=>'Comparison Anxiety','secondary_fear'=>'Judgment & Expectations','trigger_tags'=>['peer_comparison'],'belief_tags'=>['I compare myself constantly with toppers.','I fear disappointing my parents.'],'min_score'=>40,'max_score'=>90,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>8],
            ['id'=>'comp_sprint','title'=>'Solo Focus Velocity Sprint','desc'=>'Execute 2 uninterrupted 25-minute Focus Blocks with zero phone checks, peer comparison updates, or rank notifications. Log your output at the end of each block.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'50 min','psychological_goal'=>'Build independence from external validation via focused solo execution','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['social_anxiety','focus_loss'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'comp_reframe','title'=>'Personal Best Challenge','desc'=>'Set today\'s goal as solving 10% more questions than you did yesterday — not matching anyone else\'s count. Track the delta and write whether you beat your own record.','methodology'=>'Cognitive Reframing','difficulty'=>'Medium','duration'=>'25 min','psychological_goal'=>'Replace external benchmark with a personal-improvement competitive loop','primary_fear'=>'Comparison Anxiety','trigger_tags'=>['peer_comparison','rank_check'],'belief_tags'=>['I compare myself constantly with toppers.'],'min_score'=>55,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'comp_identity','title'=>'Identity Decoupling Journal','desc'=>'Write a 150-word reflection separating your personal self-worth from your exam percentile. Describe what qualities define you beyond test scores.','methodology'=>'Reflection','difficulty'=>'Hard','duration'=>'20 min','psychological_goal'=>'Decouple academic identity from rank-based self-evaluation','primary_fear'=>'Comparison Anxiety','secondary_fear'=>'Judgment & Expectations','trigger_tags'=>['social_anxiety','peer_comparison'],'belief_tags'=>['I compare myself constantly with toppers.','I fear disappointing my parents.'],'min_score'=>60,'max_score'=>100,'cooldown_days'=>10,'can_repeat'=>false,'expected_reduction'=>7,'expected_confidence_gain'=>9],

            // ── MEMORY ANXIETY ──
            ['id'=>'mem_offload','title'=>'Pre-Study Active Recall Offload','desc'=>'Write down all core formulas and key reactions for one chapter completely from memory on a blank sheet before opening notes. Circle gaps and review only those.','methodology'=>'Recall','difficulty'=>'Medium','duration'=>'20 min','psychological_goal'=>'Build trust in retrieval pathways by proving memory access before studying','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic','exam_blank'],'belief_tags'=>['I fear my mind will go blank in the exam.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'mem_quiz','title'=>'Spaced Formula Sheet Self-Quiz','desc'=>'Quiz yourself on 15 core formulas without looking at reference notes. Mark each as Recalled / Shaky / Blank. Only review the Shaky and Blank ones.','methodology'=>'Recall','difficulty'=>'Hard','duration'=>'25 min','psychological_goal'=>'Strengthen long-term memory retrieval and identify specific gaps','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic','time_pressure'],'belief_tags'=>['I fear my mind will go blank in the exam.','I keep revising because I feel unprepared.'],'min_score'=>50,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>6,'expected_confidence_gain'=>8],
            ['id'=>'mem_bd','title'=>'Brain Dump Tracker Reset','desc'=>'Perform a 5-minute cognitive offload in the Brain Dump Tracker before starting your practice session to clear working memory fatigue and free cognitive space.','methodology'=>'Execution','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Reduce cognitive overload before study session to improve memory encoding','primary_fear'=>'Memory Anxiety','trigger_tags'=>['study_fatigue','exam_blank'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'telemetry_req'=>'Brain Dump Tracker','cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>4],
            ['id'=>'mem_auto','title'=>'Misconception Autopsy Sprint','desc'=>'Identify and re-solve 5 conceptual memory bugs from your recent practice tests to eliminate formula confusion at the root.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'30 min','psychological_goal'=>'Fix specific conceptual gaps causing memory blanks under pressure','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic'],'belief_tags'=>['I fear my mind will go blank in the exam.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'mem_flash','title'=>'Rapid Retrieval Flashcard Challenge','desc'=>'Execute 10 rapid formula and definition recall checks using spaced retrieval cards. Time yourself: under 5 seconds per card is the target.','methodology'=>'Recall','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Build automatic retrieval speed to combat exam-time memory panic','primary_fear'=>'Memory Anxiety','trigger_tags'=>['time_pressure','formula_panic'],'belief_tags'=>[],'min_score'=>40,'max_score'=>85,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>5],
            ['id'=>'mem_anchor','title'=>'Memory Anchor Technique Practice','desc'=>'Take 3 formulas you frequently forget and create a personal mnemonic or visual anchor for each. Test recall after 30 minutes without notes.','methodology'=>'Habit','difficulty'=>'Medium','duration'=>'20 min','psychological_goal'=>'Build memorable encoding structures for high-anxiety recall items','primary_fear'=>'Memory Anxiety','trigger_tags'=>['formula_panic','exam_blank'],'belief_tags'=>['I fear my mind will go blank in the exam.'],'min_score'=>50,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],

            // ── FEAR OF FAILURE ──
            ['id'=>'fail_timed','title'=>'Low-Stakes Timed Solving (10 Qs)','desc'=>'Solve 10 practice questions under a timer without calculating marks or percentiles. Focus only on the problem-solving process, not the outcome.','methodology'=>'Behavioral Exposure','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Desensitize to timed conditions by decoupling performance evaluation from execution','primary_fear'=>'Fear of Failure','trigger_tags'=>['mock_test_panic','score_anxiety'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'fail_fact','title'=>'Post-Test Reality Check Journal','desc'=>'Write down 3 objective evidence-based facts proving your academic capability regardless of today\'s mock test marks. Facts only — no emotions.','methodology'=>'Cognitive Reframing','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Counter failure narrative with concrete evidence of prior competence','primary_fear'=>'Fear of Failure','trigger_tags'=>['score_anxiety','mock_test_panic'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>40,'max_score'=>90,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>7],
            ['id'=>'fail_emrg','title'=>'Emergency Mode Micro-Missions','desc'=>'Break your heaviest study chapter into 3 micro-missions of 15 minutes each using Emergency Mode. Complete one micro-mission and note your energy after finishing.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'45 min','psychological_goal'=>'Overcome paralysis by making overwhelming tasks atomically small','primary_fear'=>'Fear of Failure','trigger_tags'=>['overwhelm','score_anxiety'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>45,'max_score'=>100,'telemetry_req'=>'Emergency Mode','cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'fail_review','title'=>'Mistake Exposure Resiliency Review','desc'=>'Analyze 5 incorrect test answers and write a one-sentence diagnosis for each: What went wrong and what will you do differently. Treat errors as diagnostic data, not failure.','methodology'=>'Reflection','difficulty'=>'Hard','duration'=>'30 min','psychological_goal'=>'Convert failure aversion into analytical curiosity about error patterns','primary_fear'=>'Fear of Failure','secondary_fear'=>'Preparation Doubt','trigger_tags'=>['mock_test_panic','score_anxiety'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>55,'max_score'=>100,'cooldown_days'=>6,'can_repeat'=>true,'expected_reduction'=>6,'expected_confidence_gain'=>8],
            ['id'=>'fail_breath','title'=>'Cortisol Reset Box Breathing','desc'=>'Execute 5 minutes of 4-7-8 box breathing: inhale 4 counts, hold 7, exhale 8. Do this immediately before starting a practice set to lower physiological stress.','methodology'=>'Habit','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Reduce cortisol spike that triggers failure-avoidance behavior','primary_fear'=>'Fear of Failure','trigger_tags'=>['score_anxiety','overwhelm'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>5],
            ['id'=>'fail_exposure','title'=>'Deliberate Difficult Question Exposure','desc'=>'Intentionally attempt 5 questions rated above your current accuracy level. Do not check answers until all 5 are complete. Practice sitting with uncertainty.','methodology'=>'Behavioral Exposure','difficulty'=>'Hard','duration'=>'35 min','psychological_goal'=>'Systematic desensitization to failure stimuli through graded exposure','primary_fear'=>'Fear of Failure','trigger_tags'=>['mock_test_panic','overwhelm'],'belief_tags'=>['I postpone tests because I fear low scores.'],'min_score'=>60,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>7,'expected_confidence_gain'=>8],

            // ── PREPARATION DOUBT ──
            ['id'=>'prep_rule','title'=>'50/50 Concept-to-Practice Rule','desc'=>'Spend exactly 50% of today\'s study time solving practice questions for every 50% spent reading or revising notes. Track the ratio and log your output.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'60 min','psychological_goal'=>'Balance passive revision with active application to build competence evidence','primary_fear'=>'Preparation Doubt','trigger_tags'=>['syllabus_panic','revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'prep_sprint','title'=>'15-Minute Timer-Bound Sprint','desc'=>'Solve 8 target questions under a strict 15-minute countdown. No pause, no looking at answers mid-sprint. Record how many you completed.','methodology'=>'Execution','difficulty'=>'Hard','duration'=>'15 min','psychological_goal'=>'Build problem-solving confidence under real exam-speed conditions','primary_fear'=>'Preparation Doubt','trigger_tags'=>['time_pressure','syllabus_panic'],'belief_tags'=>[],'min_score'=>50,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'prep_weak','title'=>'Weak Topic Targeted Practice','desc'=>'Solve 10 targeted questions in your lowest-accuracy sub-topic using Mock Autopsy data to eliminate the specific syllabus gap causing your doubt.','methodology'=>'Execution','difficulty'=>'Hard','duration'=>'40 min','psychological_goal'=>'Remove the specific content gap that fuels persistent preparation doubt','primary_fear'=>'Preparation Doubt','secondary_fear'=>'Fear of Failure','trigger_tags'=>['syllabus_panic','revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>55,'max_score'=>100,'telemetry_req'=>'Mock Autopsy','cooldown_days'=>6,'can_repeat'=>true,'expected_reduction'=>7,'expected_confidence_gain'=>7],
            ['id'=>'prep_auto','title'=>'Mock Autopsy Error Classification','desc'=>'Classify every mistake from your latest test into Conceptual vs Silly vs Time errors. Focus next study session only on the Conceptual errors you identified.','methodology'=>'Reflection','difficulty'=>'Medium','duration'=>'25 min','psychological_goal'=>'Transform vague unpreparedness into specific, fixable error categories','primary_fear'=>'Preparation Doubt','trigger_tags'=>['revision_loop','syllabus_panic'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>6,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'prep_test','title'=>'Active Recall Self-Test','desc'=>'Before opening any reference material today, write everything you can recall about the first chapter from memory. Then open the notes and check only gaps.','methodology'=>'Recall','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Build objective evidence that knowledge is stored and retrievable','primary_fear'=>'Preparation Doubt','trigger_tags'=>['revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>40,'max_score'=>90,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'prep_planning','title'=>'Micro-Syllabus Completion Map','desc'=>'List exactly which topics remain uncovered. Cross off 3 topics you already know. This converts vague dread into a concrete, shrinkable list.','methodology'=>'Planning','difficulty'=>'Easy','duration'=>'20 min','psychological_goal'=>'Anchor preparation anxiety to an objective, trackable completion metric','primary_fear'=>'Preparation Doubt','trigger_tags'=>['syllabus_panic','revision_loop'],'belief_tags'=>['I keep revising because I feel unprepared.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],

            // ── FUTURE UNCERTAINTY ──
            ['id'=>'fut_goal','title'=>'1-Day Micro Goal Focus','desc'=>'Focus 100% of your mental energy strictly on completing today\'s 3 Daily Missions without rank overthinking. Write tomorrow\'s missions before sleeping.','methodology'=>'Planning','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Compress cognitive horizon to 24 hours to reduce future-state anxiety','primary_fear'=>'Future Uncertainty','trigger_tags'=>['exam_countdown','rank_worry'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>4],
            ['id'=>'fut_anchor','title'=>'Process Anchor Journaling','desc'=>'Document 3 controllable daily actions for today\'s study window rather than worrying about final exam ranks. Review the list after each completed session.','methodology'=>'Reflection','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Shift locus of control from uncertain outcomes to controllable processes','primary_fear'=>'Future Uncertainty','trigger_tags'=>['rank_worry','exam_countdown'],'belief_tags'=>[],'min_score'=>40,'max_score'=>90,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>5],
            ['id'=>'fut_log','title'=>'Nightly Execution Velocity Log','desc'=>'Log 3 concrete study tasks completed today before sleeping to build objective daily progress momentum and evidence that you are advancing.','methodology'=>'Habit','difficulty'=>'Easy','duration'=>'5 min','psychological_goal'=>'Build factual daily evidence of progress that counters future-state catastrophizing','primary_fear'=>'Future Uncertainty','trigger_tags'=>['rank_worry'],'belief_tags'=>[],'min_score'=>40,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>4],
            ['id'=>'fut_sprint','title'=>'Daily Mission Focus Sprint','desc'=>'Execute 2 uninterrupted Focus Blocks without checking exam countdown timers or college cutoff stats. Log only what you solved, nothing external.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'50 min','psychological_goal'=>'Reduce environmental uncertainty stimuli by blocking future-state signals during execution','primary_fear'=>'Future Uncertainty','trigger_tags'=>['exam_countdown','focus_loss'],'belief_tags'=>[],'min_score'=>45,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'fut_reset','title'=>'Cutoff Rank Overthinking Reset','desc'=>'Write down your current preparation strengths, then write 3 things within your control today. Cross out everything about cutoff ranks and college speculation.','methodology'=>'Cognitive Reframing','difficulty'=>'Hard','duration'=>'20 min','psychological_goal'=>'Replace catastrophic rank speculation with evidence-based present-state confidence','primary_fear'=>'Future Uncertainty','trigger_tags'=>['rank_worry','exam_countdown'],'belief_tags'=>[],'min_score'=>55,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>6],
            ['id'=>'fut_readiness','title'=>'Exam Readiness Meter Calibration','desc'=>'Review your Exam Readiness Meter scores from the past 7 days. Write one sentence about what the trend tells you objectively about your preparation trajectory.','methodology'=>'Reflection','difficulty'=>'Medium','duration'=>'15 min','psychological_goal'=>'Ground future uncertainty in actual readiness data rather than speculation','primary_fear'=>'Future Uncertainty','trigger_tags'=>['exam_countdown','rank_worry'],'belief_tags'=>[],'min_score'=>40,'max_score'=>85,'telemetry_req'=>'Exam Readiness','cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],

            // ── JUDGMENT & EXPECTATIONS ──
            ['id'=>'judg_eval','title'=>'Effort-Based Self Review','desc'=>'Evaluate your study session strictly based on focus hours and question velocity logged, independent of test marks or others\' opinions.','methodology'=>'Reflection','difficulty'=>'Easy','duration'=>'10 min','psychological_goal'=>'Train self-evaluation to use internal metrics rather than external judgment','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['parent_pressure','social_anxiety'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>40,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>5],
            ['id'=>'judg_parent','title'=>'Parent Expectation Reframe Journal','desc'=>'Write your personal academic goals independent of external opinions. Then write what success would look like if no one else could see your score.','methodology'=>'Reflection','difficulty'=>'Medium','duration'=>'20 min','psychological_goal'=>'Separate internal academic motivation from parental approval loops','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['parent_pressure'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>45,'max_score'=>100,'cooldown_days'=>7,'can_repeat'=>true,'expected_reduction'=>5,'expected_confidence_gain'=>7],
            ['id'=>'judg_align','title'=>'Personal Goal Alignment Audit','desc'=>'Review your personal study consistency from the past 7 days. Write whether your actions are aligned with what YOU want, not what others expect.','methodology'=>'Planning','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Reconnect daily actions with personal academic purpose and intrinsic motivation','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['social_anxiety','parent_pressure'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>40,'max_score'=>85,'cooldown_days'=>5,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>6],
            ['id'=>'judg_decouple','title'=>'Identity Decoupling Exercise','desc'=>'Write a 150-word reflection explicitly separating your personal self-worth from mock test percentile fluctuations. What is true about you that scores cannot change?','methodology'=>'Cognitive Reframing','difficulty'=>'Hard','duration'=>'20 min','psychological_goal'=>'Build identity resilience that does not collapse under external judgment','primary_fear'=>'Judgment & Expectations','secondary_fear'=>'Comparison Anxiety','trigger_tags'=>['social_anxiety','parent_pressure'],'belief_tags'=>['I fear disappointing my parents.','I compare myself constantly with toppers.'],'min_score'=>55,'max_score'=>100,'cooldown_days'=>10,'can_repeat'=>false,'expected_reduction'=>7,'expected_confidence_gain'=>9],
            ['id'=>'judg_dash','title'=>'Confidence Dashboard Velocity Log','desc'=>'Log solved question accuracy in the Confidence Dashboard to replace external validation with hard data you own. Review last 3 days of entries.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'15 min','psychological_goal'=>'Create an internal performance record that reduces need for external validation','primary_fear'=>'Judgment & Expectations','trigger_tags'=>['social_anxiety'],'belief_tags'=>[],'min_score'=>40,'max_score'=>90,'telemetry_req'=>'Confidence Dashboard','cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>4,'expected_confidence_gain'=>6],
            ['id'=>'judg_detach','title'=>'Score Detachment Practice','desc'=>'Take a timed mock test without looking at the score immediately. Seal results for 30 minutes, spend that time solving 5 fresh questions, then review.','methodology'=>'Behavioral Exposure','difficulty'=>'Hard','duration'=>'90 min','psychological_goal'=>'Reduce the emotional charge of score reveal through controlled delay and exposure','primary_fear'=>'Judgment & Expectations','secondary_fear'=>'Fear of Failure','trigger_tags'=>['score_anxiety','social_anxiety'],'belief_tags'=>['I fear disappointing my parents.'],'min_score'=>60,'max_score'=>100,'cooldown_days'=>10,'can_repeat'=>true,'expected_reduction'=>7,'expected_confidence_gain'=>8],
        ];

        // ─── FINGERPRINT ────────────────────────────────────────────────
        $fearScore      = (int)($context['fear_score'] ?? 65);
        $triggers       = (array)($context['triggers'] ?? []);
        $beliefs        = (array)($context['beliefs'] ?? []);
        $customFear     = strtolower((string)($context['custom_fear'] ?? ''));
        $telemetry      = (array)($context['telemetry_flags'] ?? []);
        $historyRatings = (array)($context['history_ratings'] ?? []);  // ['intervention_id' => avg_rating]
        $recoveryStage  = (string)($context['recovery_stage'] ?? 'Acute Reset');
        $historyCount   = (int)($context['history_count'] ?? 0);
        $telemetryCount = count(array_filter($telemetry));

        // Extract trigger slugs
        $triggerSlugs = [];
        foreach ($triggers as $t) {
            $slug = strtolower(str_replace([' ', '&', "'"], ['_', 'and', ''], is_array($t) ? ($t['trigger'] ?? '') : $t));
            $triggerSlugs[] = $slug;
        }

        // Extract belief texts
        $beliefTexts = [];
        foreach ($beliefs as $b) {
            $beliefTexts[] = is_array($b) ? ($b['text'] ?? $b[0] ?? '') : (string)$b;
        }

        // Methodology used in prior protocols (for diversity)
        $lastMethodologies = (array)($context['last_methodologies'] ?? []);
        $methodologyCounts = array_count_values($lastMethodologies);

        // ─── FILTER & SCORE PIPELINE ────────────────────────────────────
        $scored = [];
        foreach ($library as $iv) {
            // Stage 1: Fear category match
            if ($iv['primary_fear'] !== $primaryFear) {
                if (!($secondaryFear && ($iv['primary_fear'] === $secondaryFear || ($iv['secondary_fear'] ?? '') === $secondaryFear))) {
                    continue;
                }
            }

            // Stage 2: Score window filter
            if ($fearScore < ($iv['min_score'] ?? 0) || $fearScore > ($iv['max_score'] ?? 100)) {
                continue;
            }

            // Stage 3: Adaptive cooldown — check history ratings
            $histRating = $historyRatings[$iv['id']] ?? null;
            $effectiveCooldown = (int)($iv['cooldown_days'] ?? 5);
            if ($histRating !== null) {
                if ($histRating >= 4) $effectiveCooldown = max(2, $effectiveCooldown - 2);
                elseif ($histRating <= 2) $effectiveCooldown += 3;
            }

            // Base score: primary fear match = 10 pts, secondary = 6 pts
            $score = ($iv['primary_fear'] === $primaryFear) ? 10 : 6;

            // Trigger tag overlap
            foreach (($iv['trigger_tags'] ?? []) as $tag) {
                if (in_array($tag, $triggerSlugs, true)) $score += 3;
            }

            // Belief tag overlap
            foreach (($iv['belief_tags'] ?? []) as $btag) {
                foreach ($beliefTexts as $bt) {
                    if (stripos($bt, substr($btag, 1, -1)) !== false) { $score += 2; break; }
                }
            }

            // Custom fear keyword match
            if (!empty($customFear)) {
                $words = explode(' ', preg_replace('/[^a-z ]/', '', $customFear));
                foreach ($words as $w) {
                    if (strlen($w) >= 4 && stripos($iv['desc'], $w) !== false) { $score += 2; break; }
                }
            }

            // Telemetry flag match
            $tReq = $iv['telemetry_req'] ?? null;
            if ($tReq && isset($telemetry[$tReq]) && $telemetry[$tReq]) $score += 3;

            // Historical effectiveness boost
            if ($histRating !== null) {
                if ($histRating >= 4) $score += 3;
                elseif ($histRating <= 2) $score -= 2;
            }

            // Methodology diversity penalty (avoid repeating same style)
            $method = $iv['methodology'] ?? 'Execution';
            $methodUseCount = $methodologyCounts[$method] ?? 0;
            if ($methodUseCount >= 2) $score -= ($methodUseCount * 2);

            // Recovery stage preference
            $stageBoosts = [
                'Acute Reset'   => ['Habit', 'Execution'],
                'Stabilization' => ['Behavioral Exposure', 'Cognitive Reframing'],
                'Execution'     => ['Execution', 'Recall'],
                'Maintenance'   => ['Reflection', 'Planning'],
                'Resilience'    => ['Behavioral Exposure', 'Cognitive Reframing'],
            ];
            if (in_array($method, $stageBoosts[$recoveryStage] ?? [], true)) $score += 2;

            $scored[] = [
                'iv'         => $iv,
                'score'      => $score,
                'effective_cooldown' => $effectiveCooldown,
            ];
        }

        // Sort by score descending
        usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);

        // Pick top 5, ensuring methodology diversity
        $selected  = [];
        $usedMethodologies = [];
        foreach ($scored as $entry) {
            if (count($selected) >= 5) break;
            $method = $entry['iv']['methodology'] ?? 'Execution';
            // Allow max 2 of same methodology in a protocol
            if (($usedMethodologies[$method] ?? 0) >= 2) continue;
            $selected[] = $entry;
            $usedMethodologies[$method] = ($usedMethodologies[$method] ?? 0) + 1;
        }

        // If we still don't have 5, fill from remaining
        foreach ($scored as $entry) {
            if (count($selected) >= 5) break;
            $alreadyIn = false;
            foreach ($selected as $s) {
                if ($s['iv']['id'] === $entry['iv']['id']) { $alreadyIn = true; break; }
            }
            if (!$alreadyIn) $selected[] = $entry;
        }

        // Fallback: if library didn't yield enough, add generic tasks
        $fallbackTasks = [
            ['id'=>'fallback_1','title'=>'Focused Study Block','desc'=>'Complete one uninterrupted 25-minute focused study session on your weakest topic.','methodology'=>'Execution','difficulty'=>'Medium','duration'=>'25 min','psychological_goal'=>'Build study momentum','primary_fear'=>$primaryFear,'trigger_tags'=>[],'belief_tags'=>[],'min_score'=>0,'max_score'=>100,'cooldown_days'=>3,'can_repeat'=>true,'expected_reduction'=>3,'expected_confidence_gain'=>3],
            ['id'=>'fallback_2','title'=>'Progress Reflection Entry','desc'=>'Write 3 things that went well in your preparation this week, with specific examples.','methodology'=>'Reflection','difficulty'=>'Easy','duration'=>'15 min','psychological_goal'=>'Anchor progress in objective evidence','primary_fear'=>$primaryFear,'trigger_tags'=>[],'belief_tags'=>[],'min_score'=>0,'max_score'=>100,'cooldown_days'=>4,'can_repeat'=>true,'expected_reduction'=>2,'expected_confidence_gain'=>3],
        ];
        $fIdx = 0;
        while (count($selected) < 5 && $fIdx < count($fallbackTasks)) {
            $selected[] = ['iv' => $fallbackTasks[$fIdx], 'score' => 0, 'effective_cooldown' => 5];
            $fIdx++;
        }

        // ─── BUILD PROTOCOL META ────────────────────────────────────────
        // Dynamic title generation
        $titleMap = [
            'Comparison Anxiety'     => ['Comparison Reset Protocol', 'Personal Velocity Protocol', 'Self-Benchmark Protocol'],
            'Memory Anxiety'         => ['Memory Resilience Protocol', 'Active Recall Protocol', 'Retrieval Confidence Protocol'],
            'Fear of Failure'        => ['Failure Exposure Protocol', 'Resilience Building Protocol', 'Desensitization Protocol'],
            'Preparation Doubt'      => ['Preparation Anchoring Protocol', 'Competence Evidence Protocol', 'Execution Confidence Protocol'],
            'Future Uncertainty'     => ['Present-Focus Protocol', 'Process Anchor Protocol', 'Uncertainty Reset Protocol'],
            'Judgment & Expectations'=> ['Identity Recovery Protocol', 'Internal Validation Protocol', 'Autonomy Protocol'],
        ];
        $titleOptions = $titleMap[$primaryFear] ?? ['Targeted Recovery Protocol'];
        // Vary title by history count to prevent repetition
        $titleIndex  = $historyCount % count($titleOptions);
        $baseTitle   = $titleOptions[$titleIndex];
        $protocolTitle = $secondaryFear ? "{$baseTitle} ({$primaryFear} + {$secondaryFear})" : $baseTitle;

        // Target score: reduce by sum of expected_reduction from selected
        $totalExpectedReduction = 0;
        foreach ($selected as $s) $totalExpectedReduction += (int)($s['iv']['expected_reduction'] ?? 3);
        $targetScore = max(0, $fearScore - $totalExpectedReduction);

        // Treatment confidence
        $qCompletePart  = min(45, count($beliefs) * 5 + (empty($customFear) ? 0 : 10));
        $telemetryPart  = min(25, $telemetryCount * 4);
        $historyPart    = min(15, $historyCount * 3);
        $consistencyPart= min(15, count($selected) === 5 ? 15 : count($selected) * 3);
        $treatmentConfidence = min(97, max(55, $qCompletePart + $telemetryPart + $historyPart + $consistencyPart));

        $protocol = [
            '_protocol_meta' => [
                'primary'             => $primaryFear,
                'secondary'           => $secondaryFear,
                'title'               => $protocolTitle,
                'desc'                => $secondaryFear
                    ? "Personalized dual-blocker protocol targeting {$primaryFear} (primary) and {$secondaryFear} (secondary) based on your psychological fingerprint."
                    : "Personalized protocol targeting {$primaryFear} based on your assessment responses, telemetry signals, and recovery history.",
                'recovery_stage'      => $recoveryStage,
                'treatment_confidence'=> $treatmentConfidence,
                'target_score'        => $targetScore,
                'current_score'       => $fearScore,
                'required_reduction'  => $fearScore - $targetScore,
                'generated_at'        => date('Y-m-d H:i:s'),
                'methodologies_used'  => array_keys($usedMethodologies),
            ]
        ];

        // ─── BUILD TASKS WITH DEPENDENCY GRAPH ─────────────────────────
        $prevKey = '';
        foreach ($selected as $idx => $entry) {
            $iv   = $entry['iv'];
            $tKey = 'task' . ($idx + 1);
            $isLocked = ($idx >= 2); // Tasks 1 & 2 unlocked immediately; 3-5 locked sequentially

            // Build why_selected rationale
            $whyParts = [];
            if ($iv['primary_fear'] === $primaryFear) {
                $whyParts[] = "Directly targets your primary fear: {$primaryFear}";
            } elseif ($secondaryFear && $iv['primary_fear'] === $secondaryFear) {
                $whyParts[] = "Addresses secondary fear: {$secondaryFear}";
            }
            foreach (($iv['trigger_tags'] ?? []) as $tag) {
                if (in_array($tag, $triggerSlugs, true)) {
                    $whyParts[] = "Matches your detected trigger pattern";
                    break;
                }
            }
            foreach (($iv['belief_tags'] ?? []) as $btag) {
                foreach ($beliefTexts as $bt) {
                    if (stripos($bt, substr($btag, 1, -1)) !== false) {
                        $whyParts[] = "Addresses hidden belief: {$btag}";
                        break 2;
                    }
                }
            }
            $whyParts[] = "Methodology ({$iv['methodology']}) matches {$recoveryStage} recovery stage";
            if ($fearScore >= ($iv['min_score'] ?? 0) && $fearScore <= ($iv['max_score'] ?? 100)) {
                $whyParts[] = "Score {$fearScore}/100 is within optimal range ({$iv['min_score']}–{$iv['max_score']})";
            }
            $whySummary = implode(' • ', array_unique($whyParts));

            $protocol[$tKey] = [
                'id'                    => $iv['id'],
                'title'                 => $iv['title'],
                'desc'                  => $iv['desc'],
                'methodology'           => $iv['methodology'],
                'difficulty'            => $iv['difficulty'],
                'duration'              => $iv['duration'],
                'psychological_goal'    => $iv['psychological_goal'],
                'fear_category'         => $iv['primary_fear'],
                'expected_reduction'    => $iv['expected_reduction'],
                'expected_confidence_gain' => $iv['expected_confidence_gain'],
                'why_selected'          => $whySummary,
                'is_locked'             => $isLocked,
                'prerequisite_id'       => $isLocked ? $prevKey : '',
                'cooldown_days'         => $entry['effective_cooldown'],
                'status'                => 'Pending',
            ];
            $prevKey = $tKey;
        }

        return $protocol;
    }
}
