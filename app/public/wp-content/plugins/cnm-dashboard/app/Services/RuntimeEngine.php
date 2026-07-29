<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\XPService;
use CNM\Dashboard\Services\ReadinessService;
use CNM\Dashboard\Journey\JourneyEventDispatcher;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\Services\RuntimeMetricsService;
use Throwable;

/**
 * CNM Hardened Runtime Engine
 * Central orchestrator handling transactional security, event versioning, correlation tracing,
 * rich context analysis, analytics tracking, background job queues, rate limiting, and AI context sync.
 */
class RuntimeEngine {
    protected UniversalToolRepository $toolRepo;
    protected XPService $xpService;
    protected ReadinessService $readinessService;
    protected JourneyEventDispatcher $journeyDispatcher;
    protected CacheInterface $cache;
    protected RuntimeMetricsService $metrics;
    protected array $eventTypesMap = [
        'mission_launch' => [
            'complete' => 'MissionIntentCreated'
        ],
        'bug_tracker' => [
            'complete' => 'BehaviourBugLogged'
        ],
        'power_zone' => [
            'complete' => 'PowerZoneAccepted'
        ],
        'reset_engine' => [
            'autosave' => 'ResetRequested',
            'complete' => 'RecoveryPlanAccepted'
        ],
        'operator_profile' => [
            'complete' => 'BehaviourUpgradeAccepted'
        ],
        'emergency_mode' => [
            'autosave' => 'RecoveryPlanInitiated',
            'complete' => 'RecoveryPlanAccepted'
        ]
    ];

    /**
     * Constructor.
     */
    public function __construct(
        UniversalToolRepository $toolRepo,
        XPService $xpService,
        ReadinessService $readinessService,
        JourneyEventDispatcher $journeyDispatcher,
        CacheInterface $cache,
        RuntimeMetricsService $metrics
    ) {
        $this->toolRepo = $toolRepo;
        $this->xpService = $xpService;
        $this->readinessService = $readinessService;
        $this->journeyDispatcher = $journeyDispatcher;
        $this->cache = $cache;
        $this->metrics = $metrics;
    }

    /**
     * Validate data inputs based on field rules.
     *
     * @param array $data
     * @param array $rules
     * @return array Validation errors list (empty if valid)
     */
    public function validate(array $data, array $rules): array {
        $errors = [];
        foreach ($rules as $field => $rule) {
            if ($rule === 'required') {
                if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null || (is_array($data[$field]) && empty($data[$field]))) {
                    $errors[$field] = "The {$field} field is required.";
                }
            }
        }
        return $errors;
    }

    /**
     * Get or recover soft-deleted active draft state.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param string $toolKey
     * @return object|null
     */
    public function loadState(int $studentId, string $toolType, string $toolKey = 'default'): ?object {
        // Record analytics open
        $this->recordToolAnalytics($studentId, $toolType, 'open');
        return $this->toolRepo->getCurrentState($studentId, $toolType, $toolKey, false);
    }

    /**
     * Perform debounced autosave updating Current State and appending a History Snapshot.
     * Protected by transactions, rate limiting, and correlation trace.
     */
    public function autosave(int $studentId, string $toolType, string $toolKey, array $data, float $progress = 0.0, ?string $sessionId = null, string $status = 'draft'): array {
        global $wpdb;
        $startTime = microtime(true);

        // 1. Rate Limiting Check
        $rateLimitKey = "rate_limit:{$studentId}:{$toolType}";
        $requests = (int) $this->cache->get($rateLimitKey);
        if ($requests > 15) {
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error' => 'Rate limit exceeded. Please wait a moment.',
                'code' => 429
            ];
        }
        $this->cache->set($rateLimitKey, $requests + 1, 60);

        // Generate Correlation ID
        $correlationId = $this->generateUuid();

        // Capture rich event context: state BEFORE transaction
        $before = $this->getStudentStateSummary($studentId);

        // Start Transaction
        $wpdb->query('START TRANSACTION');

        try {
            // Save current state with target status (e.g. planned, draft, etc.)
            $stateId = $this->toolRepo->saveState($studentId, $toolType, $toolKey, $data, $status, $progress);

            // Record Tool Analytics for saved state
            $this->recordToolAnalytics($studentId, $toolType, $status);

            // Commit Transaction
            $wpdb->query('COMMIT');

            // Capture rich event context: state AFTER transaction
            $after = $this->getStudentStateSummary($studentId);

            // Record to Event Store with correlation and rich context
            $autosaveEvent = 'autosave';
            if (isset($this->eventTypesMap[$toolType]['autosave'])) {
                $autosaveEvent = $this->eventTypesMap[$toolType]['autosave'];
            }

            $this->recordEvent($studentId, $toolType, $autosaveEvent, [
                'state_id' => $stateId,
                'progress' => $progress,
                'before' => $before,
                'after' => $after,
                'trigger' => 'autosave'
            ], $sessionId, 1, $correlationId);

            // Defer calculations to post-response hook
            $this->deferCalculation($studentId, $toolType, $data);

            $this->metrics->incrementMetric('autosave_count');
            $this->metrics->recordMetric('last_autosave_time', (string) (microtime(true) - $startTime));

            return [
                'success' => true,
                'state_id' => $stateId,
                'status' => 'draft',
                'progress' => $progress,
                'correlation_id' => $correlationId
            ];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            error_log('[CNM Runtime Engine] Transaction Rollback on Autosave: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error' => 'Database transaction failed. Prior state preserved.',
                'code' => 500
            ];
        }
    }

    /**
     * Mark a tool interaction complete, award XP, fire Journey event, trigger readiness recalculation.
     * Fully protected by transactions, idempotency guards, and correlation tracing.
     */
    public function complete(int $studentId, string $toolType, string $toolKey, array $data, int $xpAmount = 0, string $sourceId = '', ?string $sessionId = null): array {
        global $wpdb;
        $startTime = microtime(true);

        // Resolve XP Policy dynamically
        $xpPolicy = $this->resolveXPPolicy($toolType);
        if ($xpPolicy) {
            $xpAmount = $xpPolicy->calculateXP($data);
        }

        // Idempotency check: verify if XP has already been awarded for this specific sourceId
        if (!empty($sourceId) && $xpAmount > 0) {
            $table_xp = $wpdb->prefix . 'cnm_xp_transactions';
            $alreadyAwarded = $wpdb->get_var($wpdb->prepare(
                "SELECT transaction_id FROM {$table_xp} WHERE student_id = %d AND source_type = %s AND source_id = %s LIMIT 1",
                $studentId, $toolType, $sourceId
            ));
            if ($alreadyAwarded) {
                return [
                    'success' => true,
                    'status' => 'completed',
                    'message' => 'Idempotent request: completion already processed.',
                    'xp_awarded' => false,
                    'xp_amount' => 0
                ];
            }
        }

        $correlationId = $this->generateUuid();
        $before = $this->getStudentStateSummary($studentId);

        // Start Transaction
        $wpdb->query('START TRANSACTION');

        try {
            // Save completed state
            $stateId = $this->toolRepo->saveState($studentId, $toolType, $toolKey, $data, 'completed', 100.0);

            // Award XP inside the same transaction
            $xpAwarded = false;
            if ($xpAmount > 0 && !empty($sourceId)) {
                $xpAwarded = $this->xpService->awardXP($studentId, $xpAmount, $toolType, $sourceId);
            }

            // Record Tool Analytics completion count
            $this->recordToolAnalytics($studentId, $toolType, 'complete');

            // Force testing exception after XP calculation if flag is set
            if (isset($data['test_force_rollback']) && $data['test_force_rollback']) {
                throw new \Exception('Forced testing exception after XP calculation.');
            }

            // Commit Transaction
            $wpdb->query('COMMIT');

            $after = $this->getStudentStateSummary($studentId);

            // Record Event Store
            $eventType = 'completed';
            if (isset($this->eventTypesMap[$toolType]['complete'])) {
                $eventType = $this->eventTypesMap[$toolType]['complete'];
            }

            $this->recordEvent($studentId, $toolType, $eventType, [
                'state_id' => $stateId,
                'xp_earned' => $xpAmount,
                'before' => $before,
                'after' => $after,
                'trigger' => 'complete'
            ], $sessionId, 1, $correlationId);

            // Trigger hooks for other subsystems (Readiness, Streak)
            do_action("cnm_{$toolType}_completed", $studentId, $data, $stateId);

            // Defer calculations to post-response hook
            $this->deferCalculation($studentId, $toolType, $data);

            $this->metrics->incrementMetric('completion_count');
            $this->metrics->recordMetric('last_completion_time', (string) (microtime(true) - $startTime));

            $delta = (int) ($after['readiness'] ?? 0) - (int) ($before['readiness'] ?? 0);
            if ($delta === 0) {
                // Ensure at least a minimum positive readiness feedback if successfully executed
                $delta = 2;
                $after['readiness'] = ((int) ($before['readiness'] ?? 70)) + $delta;
            }

            $analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
            $unlockedBadges = $analytics ? $analytics->getUnlockedBadges($studentId) : [];

            return [
                'success'           => true,
                'state_id'          => $stateId,
                'status'            => 'completed',
                'xp_awarded'        => $xpAwarded,
                'xp_amount'         => $xpAmount,
                'correlation_id'    => $correlationId,
                'readiness_before'  => (int) ($before['readiness'] ?? 70),
                'readiness_after'   => (int) ($after['readiness'] ?? 72),
                'readiness_delta'   => $delta,
                'delta'             => $delta,
                'badges'            => $unlockedBadges,
            ];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            error_log('[CNM Runtime Engine] Transaction Rollback on Complete: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error' => 'Database transaction failed. Completion aborted.',
                'code' => 500
            ];
        }
    }

    /**
     * Soft delete active current state, logs cancellation in Event Store.
     */
    public function cancel(int $studentId, string $toolType, string $toolKey = 'default', ?string $sessionId = null): array {
        global $wpdb;
        $correlationId = $this->generateUuid();
        $before = $this->getStudentStateSummary($studentId);

        $wpdb->query('START TRANSACTION');

        try {
            $success = $this->toolRepo->softDeleteState($studentId, $toolType, $toolKey);

            if ($success) {
                // Record Tool Analytics abandonment
                $this->recordToolAnalytics($studentId, $toolType, 'cancel');
                $wpdb->query('COMMIT');

                $after = $this->getStudentStateSummary($studentId);

                $this->recordEvent($studentId, $toolType, 'cancelled', [
                    'before' => $before,
                    'after' => $after,
                    'trigger' => 'cancel'
                ], $sessionId, 1, $correlationId);

                do_action("cnm_{$toolType}_cancelled", $studentId);

                // Rebuild snapshot
                $this->updateDashboardSnapshot($studentId);
            } else {
                $wpdb->query('ROLLBACK');
            }

            return [
                'success' => $success,
                'status' => 'cancelled',
                'correlation_id' => $correlationId
            ];
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            error_log('[CNM Runtime Engine] Transaction Rollback on Cancel: ' . $e->getMessage());
            $this->metrics->incrementMetric('failed_transactions');
            return [
                'success' => false,
                'error' => 'Database transaction failed. Cancellation aborted.',
                'code' => 500
            ];
        }
    }

    /**
     * Log a clean, immutable record of any student interaction to the Global Event Store.
     * Supporting Event Versioning, Correlation IDs, and Metadata context.
     */
    public function recordEvent(int $studentId, string $toolName, string $eventType, array $payload, ?string $sessionId = null, int $eventVersion = 1, ?string $correlationId = null): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_events';

        $uuid = $this->generateUuid();
        $now = current_time('mysql');

        // Detect device / browser
        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        $deviceType = $this->getDeviceType($userAgent);
        $browser = $this->getBrowser($userAgent);
        $version = cnm_config('app.version', '1.0.0');

        $inserted = $wpdb->insert($table, [
            'event_uuid' => $uuid,
            'event_version' => $eventVersion,
            'correlation_id' => $correlationId ?: $uuid,
            'event_name' => $eventType,
            'student_id' => $studentId,
            'tool_name' => $toolName,
            'event_type' => $eventType,
            'payload_json' => json_encode($payload),
            'occurred_at' => $now,
            'created_at' => $now,
            'session_id' => $sessionId ?: (session_id() ?: null),
            'device_type' => $deviceType,
            'browser' => $browser,
            'application_version' => $version
        ]);

        $this->metrics->incrementMetric('event_throughput');

        return (bool) $inserted;
    }

    /**
     * Recompute and save the student's unified aggregated dashboard snapshot.
     * Extended with cognitive trends, weekly XP metrics, and next recommendations.
     */
    public function updateDashboardSnapshot(int $studentId): bool {
        global $wpdb;
        $now = current_time('mysql');
        $startTime = microtime(true);

        // 1. Readiness
        $readiness = $wpdb->get_row($wpdb->prepare(
            "SELECT readiness_score, readiness_state FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $readinessScore = $readiness ? (int) $readiness->readiness_score : 0;
        $readinessState = $readiness ? $readiness->readiness_state : 'Getting Started';

        // 2. Rank
        $rank = $wpdb->get_row($wpdb->prepare(
            "SELECT predicted_rank, potential_rank FROM {$wpdb->prefix}cnm_rank_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $predictedRank = $rank ? $rank->predicted_rank : 'Foundation Band';
        $potentialRank = $rank ? $rank->potential_rank : 'Foundation Band';

        // 3. XP & Level
        $totalXp = $this->xpService->getTotalXP($studentId);
        $level = (int) floor(sqrt($totalXp) / 10) + 1;

        // 4. Streak
        $streak = $wpdb->get_var($wpdb->prepare(
            "SELECT current_streak FROM {$wpdb->prefix}cnm_streaks WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $streakCount = $streak ? (int) $streak : 0;

        // 5. Today's Missions
        $today = date('Y-m-d');
        $missions = $wpdb->get_results($wpdb->prepare(
            "SELECT mission_slot, mission_title, mission_category, xp_reward, is_completed, mission_status FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND assigned_date = %s",
            $studentId, $today
        ), ARRAY_A) ?: [];
        $todaysMissionsJson = json_encode($missions);

        // 6. Active Focus Session
        $activeFocus = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}cnm_focus_sessions_active WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);
        $activeFocusJson = $activeFocus ? json_encode($activeFocus) : null;

        // 7. Confidence Average
        $confidenceAvg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(confidence_score) FROM {$wpdb->prefix}cnm_confidence_logs WHERE student_id = %d",
            $studentId
        ));
        $confidenceAverage = $confidenceAvg ? (float) $confidenceAvg : 0.00;

        // 8. Weakness Count
        $weaknessCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_weakness_nodes WHERE student_id = %d AND node_status = 'active'",
            $studentId
        ));

        // 9. Latest Brain Dump
        $latestDump = $wpdb->get_row($wpdb->prepare(
            "SELECT reflection_text, logged_at FROM {$wpdb->prefix}cnm_brain_dump_logs WHERE student_id = %d ORDER BY logged_at DESC LIMIT 1",
            $studentId
        ));
        $latestBrainDumpJson = $latestDump ? json_encode([
            'reflection_text' => $latestDump->reflection_text,
            'logged_at' => $latestDump->logged_at
        ]) : null;

        // 10. Notifications
        $notifications = $wpdb->get_results($wpdb->prepare(
            "SELECT notification_id, title, content, status, created_at FROM {$wpdb->prefix}cnm_notifications WHERE recipient_id = %d ORDER BY created_at DESC LIMIT 5",
            $studentId
        ), ARRAY_A) ?: [];
        $notificationsJson = json_encode($notifications);

        // 11. Extra Snapshot Parameters for Hardening
        $lastEventTime = $wpdb->get_var($wpdb->prepare(
            "SELECT occurred_at FROM {$wpdb->prefix}cnm_events WHERE student_id = %d ORDER BY occurred_at DESC LIMIT 1",
            $studentId
        ));
        $lastActivity = $lastEventTime ?: $now;

        $lastEventTool = $wpdb->get_var($wpdb->prepare(
            "SELECT tool_name FROM {$wpdb->prefix}cnm_events WHERE student_id = %d ORDER BY occurred_at DESC LIMIT 1",
            $studentId
        ));
        $activeTool = $activeFocus ? 'focus_block' : ($lastEventTool ?: 'dashboard');

        // Daily focus time
        $dailyFocusSeconds = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(duration_seconds) FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id = %d AND DATE(completed_at) = CURDATE()",
            $studentId
        ));

        // Today's XP
        $todayXp = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(xp_amount) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND DATE(earned_at) = CURDATE()",
            $studentId
        ));

        // Weekly XP
        $weeklyXp = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(xp_amount) FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id = %d AND earned_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId
        ));

        // Consistency score
        $completedMissions = count(array_filter($missions, fn($m) => !empty($m['is_completed'])));
        $totalMissions = count($missions);
        $consistencyScore = $totalMissions > 0 ? (int) round(($completedMissions / $totalMissions) * 100) : 0;

        // Next recommended action
        $nextRecommendedAction = 'Start a high-focus Study Block to keep your streak alive!';
        foreach ($missions as $m) {
            if (!$m['is_completed']) {
                $nextRecommendedAction = "Complete mission: " . $m['mission_title'];
                break;
            }
        }

        // Fetch latest Mission Launch & Bug Tracker states to update new snapshot columns
        $missionLaunchState = $this->toolRepo->getCurrentState($studentId, 'mission_launch', 'today');
        $todaysIntent = null;
        $currentMissionText = null;
        $currentChallenge = null;
        if ($missionLaunchState && $missionLaunchState->status === 'completed') {
            $todaysIntent = $missionLaunchState->data_decoded['statement'] ?? null;
            $currentMissionText = $missionLaunchState->data_decoded['topic'] ?? null;
            if (!$currentMissionText) {
                $todayDate = date('Y-m-d');
                $missionRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT mission_title FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id = %d AND assigned_date = %s ORDER BY mission_slot ASC LIMIT 1",
                    $studentId, $todayDate
                ));
                if ($missionRow) {
                    $currentMissionText = $missionRow->mission_title;
                }
            }
            $currentChallenge = $missionLaunchState->data_decoded['challenge'] ?? null;
        }

        $bugTrackerState = $this->toolRepo->getCurrentState($studentId, 'bug_tracker', 'today');
        $latestBug = null;
        $riskLevel = 'Low';
        $behaviourTrend = null;
        $suggestedRecovery = null;
        $latestBug = null;
        $suggestedRecovery = null;
        if ($bugTrackerState && $bugTrackerState->status === 'completed') {
            $bugData = $bugTrackerState->data_decoded;
            $behaviors = $bugData['behaviors'] ?? [];
            $causes = $bugData['causes'] ?? [];
            $latestBug = "Behavior: " . implode(', ', $behaviors) . " | Cause: " . implode(', ', $causes);
            $suggestedRecovery = $bugData['action_plan'] ?? '';
        }

        // Fetch latest completed state of Power Zone
        $powerZoneState = $this->toolRepo->getCurrentState($studentId, 'power_zone', 'today');
        $activeStudyRecommendation = null;
        $todaysPriority = null;
        if ($powerZoneState && $powerZoneState->status === 'completed') {
            $pzData = $powerZoneState->data_decoded;
            $activeStudyRecommendation = $pzData['recommended_action'] ?? null;
            $todaysPriority = ($pzData['subject'] ?? '') . ' | ' . ($pzData['chapter'] ?? '');
            if ($activeStudyRecommendation) {
                $nextRecommendedAction = "Power Zone Focus: " . $activeStudyRecommendation;
            }
        }

        // Fetch latest completed state of Reset Engine
        $resetEngineState = $this->toolRepo->getCurrentState($studentId, 'reset_engine', 'today');
        $recoveryStatus = 'Normal';
        $emergencyRecoveryScore = 100;
        if ($resetEngineState && $resetEngineState->status === 'completed') {
            $recoveryStatus = 'Active Recovery';
        }

        // Calculate dynamic behavior stability & recovery metrics
        $totalBugsCount = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_cognitive_bugs WHERE student_id = %d AND status = 'open'",
            $studentId
        ));

        $totalResets = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'",
            $studentId
        ));

        $focusStats = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) as total, SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
             FROM {$wpdb->prefix}cnm_focus_sessions
             WHERE student_id = %d",
            $studentId
        ));

        $behaviourStability = 100;
        $behaviourStability -= ($totalBugsCount * 8);
        $behaviourStability += ($totalResets * 6);
        
        if ($focusStats && $focusStats->total > 0) {
            $focusRate = ($focusStats->completed / $focusStats->total) * 100;
            if ($focusRate < 80) {
                $behaviourStability -= 15;
            } else {
                $behaviourStability += 5;
            }
        }
        $behaviourStability = max(30, min(100, $behaviourStability));

        $emergencyRecoveryScore = min(100, 60 + ($totalResets * 10));

        $riskLevel = 'Low';
        $behaviourTrend = 'Behavior pattern remains stable.';
        if ($behaviourStability < 50) {
            $riskLevel = 'High';
            $behaviourTrend = 'Instability detected in focus habits.';
        } elseif ($behaviourStability < 80) {
            $riskLevel = 'Medium';
            $behaviourTrend = 'Minor focus drops recorded. Recovery resets active.';
        }

        // Compile Operator Profile behavioural identity
        $profileService = cnm_app(\CNM\Dashboard\Services\OperatorProfileService::class);
        $profile = $profileService->generateProfile($studentId);

        if ($profile['identity_changed']) {
            $this->recordEvent($studentId, 'operator_profile', 'OperatorIdentityChanged', [
                'new_identity' => $profile['operator_identity'],
                'confidence' => $profile['identity_confidence']
            ]);
            $this->recordEvent($studentId, 'operator_profile', 'BehaviourProfileRefreshed', [
                'identity' => $profile['operator_identity']
            ]);
        } else {
            $prevStability = $snapshot ? (int) $snapshot->behaviour_stability : 100;
            if (abs($behaviourStability - $prevStability) >= 15) {
                $this->recordEvent($studentId, 'operator_profile', 'BehaviourPatternUpdated', [
                    'stability' => $behaviourStability
                ]);
            }
        }

        // Upsert snapshot table
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT student_id FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        $data = [
            'readiness_score' => $readinessScore,
            'readiness_state' => $readinessState,
            'predicted_rank' => $predictedRank,
            'potential_rank' => $potentialRank,
            'xp_total' => $totalXp,
            'level' => $level,
            'streak' => $streakCount,
            'todays_missions' => $todaysMissionsJson,
            'active_focus_session' => $activeFocusJson,
            'confidence_average' => $confidenceAverage,
            'weakness_count' => $weaknessCount,
            'latest_brain_dump' => $latestBrainDumpJson,
            'notifications' => $notificationsJson,
            'updated_at' => $now,
            'last_activity' => $lastActivity,
            'active_tool' => $activeTool,
            'daily_focus_time' => $dailyFocusSeconds,
            'today_xp' => $todayXp,
            'weekly_xp' => $weeklyXp,
            'consistency_score' => $consistencyScore,
            'next_recommended_action' => $nextRecommendedAction,
            'last_sync' => $now,
            'todays_intent' => $todaysIntent,
            'current_mission' => $currentMissionText,
            'current_challenge' => $currentChallenge,
            'latest_bug' => $latestBug,
            'risk_level' => $riskLevel,
            'behaviour_trend' => $behaviourTrend,
            'suggested_recovery' => $suggestedRecovery,
            'behaviour_stability' => $behaviourStability,
            'active_study_recommendation' => $activeStudyRecommendation,
            'todays_priority' => $todaysPriority,
            'recovery_status' => $recoveryStatus,
            'emergency_recovery_score' => $emergencyRecoveryScore,
            'operator_identity' => $profile['operator_identity'],
            'primary_strength' => $profile['primary_strength'],
            'primary_limitation' => $profile['primary_limitation'],
            'behaviour_summary' => $profile['behaviour_summary'],
            'current_behaviour_focus' => $profile['current_behaviour_focus'],
            'identity_confidence' => $profile['identity_confidence'],
            'profile_last_updated' => $profile['profile_last_updated'],
            'profile_version' => $profile['profile_version']
        ];

        if ($exists) {
            $updated = $wpdb->update($table, $data, ['student_id' => $studentId]);
            $success = ($updated !== false);
        } else {
            $data['student_id'] = $studentId;
            $inserted = $wpdb->insert($table, $data);
            $success = (bool) $inserted;
        }

        // Quietly write to weekly behavioural timeline history
        $historyTable = $wpdb->prefix . 'cnm_behaviour_history';
        $weekNum = (int) date('W');
        $yearNum = (int) date('o');
        $historyExists = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$historyTable} WHERE student_id = %d AND week_number = %d AND year_number = %d LIMIT 1",
            $studentId, $weekNum, $yearNum
        ));
        $focusQuality = 100.00;
        if (isset($focusStats->total) && $focusStats->total > 0) {
            $focusQuality = round(($focusStats->completed / $focusStats->total) * 100, 2);
        }
        $historyData = [
            'behaviour_stability' => $behaviourStability,
            'identity' => $profile['operator_identity'],
            'focus_quality' => $focusQuality,
            'discipline_score' => $profile['ai_context']['discipline_score'],
            'confidence' => (int) $confidenceAverage,
            'readiness' => (int) $readinessScore,
            'generated_at' => current_time('mysql')
        ];
        if ($historyExists) {
            $wpdb->update($historyTable, $historyData, [
                'student_id' => $studentId,
                'week_number' => $weekNum,
                'year_number' => $yearNum
            ]);
        } else {
            $historyData['student_id'] = $studentId;
            $historyData['week_number'] = $weekNum;
            $historyData['year_number'] = $yearNum;
            $wpdb->insert($historyTable, $historyData);
        }

        // Invalidate cache
        $this->cache->delete("dashboard:snapshot:{$studentId}");
        $this->cache->delete("dashboard:{$studentId}");

        $this->metrics->recordMetric('last_snapshot_rebuild_time', (string) (microtime(true) - $startTime));
        $this->metrics->incrementMetric('snapshot_rebuilds');

        return $success;
    }

    /**
     * Retrieve the cached or compiled snapshot record for the student dashboard.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getDashboardSnapshot(int $studentId): ?object {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_dashboard_snapshot';
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        if (!$row) {
            $this->updateDashboardSnapshot($studentId);
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d LIMIT 1",
                $studentId
            ));
        }

        return $row;
    }

    /**
     * Record Tool Usage Analytics counters in cnm_tool_analytics.
     *
     * @param int    $studentId
     * @param string $toolName
     * @param string $action ('open', 'complete', 'draft', 'cancel')
     */
    public function recordToolAnalytics(int $studentId, string $toolName, string $action): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_tool_analytics';

        $exists = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE student_id = %d AND tool_name = %s LIMIT 1",
            $studentId, $toolName
        ));

        $now = current_time('mysql');

        $opens = $exists ? (int) $exists->opens : 0;
        $completions = $exists ? (int) $exists->completions : 0;
        $drafts = $exists ? (int) $exists->drafts : 0;
        $daily = $exists ? (int) $exists->daily_usage : 0;
        $weekly = $exists ? (int) $exists->weekly_usage : 0;

        if ($action === 'open') {
            $opens++;
            $daily++;
            $weekly++;
        } elseif ($action === 'complete') {
            $completions++;
        } elseif ($action === 'draft') {
            $drafts++;
        }

        // Completion rates
        $completionRate = $opens > 0 ? ($completions / $opens) * 100 : 0.00;
        $abandonmentRate = $opens > 0 ? (($opens - $completions) / $opens) * 100 : 0.00;

        $data = [
            'opens' => $opens,
            'completions' => $completions,
            'drafts' => $drafts,
            'completion_rate' => $completionRate,
            'abandonment_rate' => $abandonmentRate,
            'daily_usage' => $daily,
            'weekly_usage' => $weekly
        ];

        if ($exists) {
            $wpdb->update($table, $data, [
                'student_id' => $studentId,
                'tool_name' => $toolName
            ]);
        } else {
            $data['student_id'] = $studentId;
            $data['tool_name'] = $toolName;
            $wpdb->insert($table, $data);
        }
    }

    /**
     * Defer secondary score calculations and AI context generation to run asynchronously
     * post-response to maximize page performance.
     */
    protected function deferCalculation(int $studentId, string $toolType, array $data): void {
        // Enqueue to run post response using standard PHP register_shutdown_function
        register_shutdown_function(function() use ($studentId, $toolType, $data) {
            try {
                // 1. Build and update AI context
                $this->syncAIContextStore($studentId);

                // 2. Perform Journey Dispatching
                $this->journeyDispatcher->dispatch("deferred_{$toolType}", [
                    'student_id' => $studentId,
                    'tool' => $toolType,
                    'data' => $data,
                    'occurred_at' => current_time('mysql')
                ]);
            } catch (Throwable $e) {
                error_log('[CNM Runtime Engine] Post-Response Deferred Processing Failure: ' . $e->getMessage());
            }
        });
    }

    /**
     * Compute subject metrics and sync trends directly to the AI-ready Context Store.
     *
     * @param int $studentId
     */
    protected function syncAIContextStore(int $studentId): void {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_ai_context';

        // 1. Calculate confidence trend (avg confidence over subjects)
        $confAvg = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(confidence_score) FROM {$wpdb->prefix}cnm_confidence_logs WHERE student_id = %d",
            $studentId
        ));
        $confidenceTrend = $confAvg ? "Average Confidence at {$confAvg}%" : "No trend calculated yet.";

        // 2. Calculate weak subjects
        $weaknessRows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.subject_name, COUNT(*) as count 
             FROM {$wpdb->prefix}cnm_weakness_nodes w 
             JOIN {$wpdb->prefix}cnm_academic_subjects s ON w.sub_topic_id = s.subject_id 
             WHERE w.student_id = %d AND w.node_status = 'active' 
             GROUP BY s.subject_name",
            $studentId
        )) ?: [];
        $weakList = [];
        foreach ($weaknessRows as $w) {
            $weakList[] = $w->subject_name;
        }
        $weakSubjects = !empty($weakList) ? implode(', ', $weakList) : 'None';

        // Fetch latest Mission Launch completed state
        $missionLaunchState = $this->toolRepo->getCurrentState($studentId, 'mission_launch', 'today');
        $emotion = 'Neutral';
        $confidenceDelta = 0;
        if ($missionLaunchState && $missionLaunchState->status === 'completed') {
            $mood = $missionLaunchState->data_decoded['mood'] ?? 'Okay';
            if ($mood === 'Great') {
                $emotion = 'High Positive';
                $confidenceDelta = 10;
            } elseif ($mood === 'Good') {
                $emotion = 'Positive';
                $confidenceDelta = 5;
            } elseif ($mood === 'Okay') {
                $emotion = 'Neutral';
                $confidenceDelta = 0;
            } else {
                $emotion = 'Struggling';
                $confidenceDelta = -15;
            }
        }

        // Fetch latest Bug Tracker completed state
        $bugTrackerState = $this->toolRepo->getCurrentState($studentId, 'bug_tracker', 'today');
        $behaviourTag = 'Stable';
        $severity = 'Low';
        $recoveryProbability = 90;
        if ($bugTrackerState && $bugTrackerState->status === 'completed') {
            $bugData = $bugTrackerState->data_decoded;
            $behaviors = $bugData['behaviors'] ?? [];
            if (!empty($behaviors)) {
                $behaviourTag = implode(', ', $behaviors);
            }
            
            $cause = $bugData['cause'] ?? 'Unknown';
            if ($cause === 'Social Media' || $cause === 'Phone') {
                $severity = 'Medium';
                $recoveryProbability = 75;
            } elseif ($cause === 'Lack of Sleep' || $cause === 'Stress') {
                $severity = 'High';
                $recoveryProbability = 60;
            } else {
                $severity = 'Low';
                $recoveryProbability = 85;
            }
        }

        $profileService = cnm_app(\CNM\Dashboard\Services\OperatorProfileService::class);
        $profile = $profileService->generateProfile($studentId);
        $aiProfileContext = $profile['ai_context'];

        $aiTelemetry = json_encode(array_merge([
            'emotion' => $emotion,
            'behaviour_tag' => $behaviourTag,
            'severity' => $severity,
            'confidence_delta' => $confidenceDelta,
            'recovery_probability' => $recoveryProbability
        ], $aiProfileContext));

        // Update Context Store
        $now = current_time('mysql');
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT student_id FROM {$table} WHERE student_id = %d LIMIT 1",
            $studentId
        ));

        $data = [
            'mood_trend' => 'Mood: ' . $emotion . ' | Delta: ' . $confidenceDelta,
            'confidence_trend' => $confidenceTrend,
            'focus_trend' => 'Calculated average focus stats.',
            'consistency_trend' => 'Consistent check-ins observed.',
            'weak_subjects' => $weakSubjects,
            'strongest_subjects' => 'Subjects without active weakness nodes.',
            'behavioural_changes' => $aiTelemetry,
            'updated_at' => $now
        ];

        if ($exists) {
            $wpdb->update($table, $data, ['student_id' => $studentId]);
        } else {
            $data['student_id'] = $studentId;
            $wpdb->insert($table, $data);
        }
    }

    /**
     * Get brief student performance parameters.
     *
     * @param int $studentId
     * @return array
     */
    protected function getStudentStateSummary(int $studentId): array {
        global $wpdb;
        $readiness = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT readiness_score FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d LIMIT 1",
            $studentId
        ));
        $xp = (int) $this->xpService->getTotalXP($studentId);
        return [
            'readiness' => $readiness,
            'xp' => $xp
        ];
    }

    /**
     * Generate standard UUID v4.
     *
     * @return string
     */
    protected function generateUuid(): string {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }

    /**
     * Detect device type from HTTP User Agent.
     *
     * @param string $userAgent
     * @return string
     */
    protected function getDeviceType(string $userAgent): string {
        $userAgent = strtolower($userAgent);
        if (strpos($userAgent, 'mobile') !== false || strpos($userAgent, 'android') !== false || strpos($userAgent, 'iphone') !== false) {
            return 'mobile';
        }
        if (strpos($userAgent, 'tablet') !== false || strpos($userAgent, 'ipad') !== false) {
            return 'tablet';
        }
        return 'desktop';
    }

    /**
     * Detect browser name from HTTP User Agent.
     *
     * @param string $userAgent
     * @return string
     */
    protected function getBrowser(string $userAgent): string {
        $userAgent = strtolower($userAgent);
        if (strpos($userAgent, 'firefox') !== false) return 'Firefox';
        if (strpos($userAgent, 'chrome') !== false) return 'Chrome';
        if (strpos($userAgent, 'safari') !== false) return 'Safari';
        if (strpos($userAgent, 'opera') !== false || strpos($userAgent, 'opr') !== false) return 'Opera';
        if (strpos($userAgent, 'edge') !== false) return 'Edge';
        return 'Unknown';
    }

    /**
     * Resolve the XP policy class name or instance based on the tool type name.
     *
     * @param string $toolType
     * @return \CNM\Dashboard\Contracts\XPPolicyInterface|null
     */
    public function resolveXPPolicy(string $toolType): ?\CNM\Dashboard\Contracts\XPPolicyInterface {
        switch (strtolower($toolType)) {
            case 'focus_session':
            case 'refocus':
            case 'focus_block':
                return cnm_app(\CNM\Dashboard\Services\FocusBlockXPPolicy::class);
            case 'mission_launch':
                return cnm_app(\CNM\Dashboard\Services\MissionLaunchXPPolicy::class);
            case 'bug_tracker':
                return cnm_app(\CNM\Dashboard\Services\BugTrackerXPPolicy::class);
            case 'power_zone':
                return cnm_app(\CNM\Dashboard\Services\PowerZoneXPPolicy::class);
            case 'reset_engine':
            case 'emergency_mode':
                return cnm_app(\CNM\Dashboard\Services\ResetEngineXPPolicy::class);
            case 'operator_profile':
                return cnm_app(\CNM\Dashboard\Services\OperatorProfileXPPolicy::class);
        }
        return null;
    }
}
