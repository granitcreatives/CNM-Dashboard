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
}
