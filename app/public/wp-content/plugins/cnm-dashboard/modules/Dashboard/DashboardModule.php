<?php
namespace CNM\Dashboard\Modules\Dashboard;

use CNM\Dashboard\App\Modules\AbstractModule;
use CNM\Dashboard\Modules\Dashboard\Database\DashboardRepository;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController;
use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Contracts\CacheInterface;

/**
 * Module bootstrap descriptor for the unified Student Dashboard.
 */
class DashboardModule extends AbstractModule {
    /**
     * Get unique name.
     *
     * @return string
     */
    public function getName(): string {
        return 'dashboard';
    }

    /**
     * Get list of module dependencies.
     *
     * @return array
     */
    public function getDependencies(): array {
        return ['readiness-engine', 'predicted-rank', 'potential-rank', 'mission-engine', 'weakness-radar'];
    }

    /**
     * Register module singletons.
     *
     * @return void
     */
    public function register(): void {
        // Bind Repository
        $this->container->singleton(DashboardRepository::class, function() {
            return new DashboardRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class, function() {
            return new \CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Database\RewireRepository::class, function() {
            return new \CNM\Dashboard\Database\RewireRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Database\RiseRepository::class, function() {
            return new \CNM\Dashboard\Database\RiseRepository();
        });

        // Bind Aggregator Service
        $this->container->singleton(DashboardAggregatorService::class, function($container) {
            return new DashboardAggregatorService(
                $container->make(DashboardRepository::class),
                $container->make(CacheInterface::class),
                $container->make(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class),
                $container->make(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class),
                $container->make(\CNM\Dashboard\Modules\MissionEngine\Services\MissionService::class)
            );
        });

        // Bind Controller
        $this->container->singleton(DashboardController::class, function($container) {
            return new DashboardController(
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthenticationManager::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(DashboardAggregatorService::class),
                $container->make(\CNM\Dashboard\Modules\Dashboard\Database\BrainDumpRepository::class),
                $container->make(\CNM\Dashboard\Database\RewireRepository::class),
                $container->make(\CNM\Dashboard\Database\RiseRepository::class)
            );
        });
    }

    /**
     * Boot hooks and register event listener invalidations.
     *
     * @return void
     */
    public function boot(): void {
        $dispatcher = $this->container->make(EventDispatcherInterface::class);
        $cache = $this->container->make(CacheInterface::class);

        // Core listener to delete DTO from cache on calculation updates
        $invalidateHandler = function($event) use ($cache) {
            $studentId = $event->getStudentId();
            if ($studentId > 0) {
                $cache->delete("dashboard:{$studentId}");
            }
        };

        $events = [
            'TestAttemptSubmitted',
            'ReadinessRecalculated',
            'RankPredicted',
            'PotentialRankPredicted',
            'MissionCompleted',
            'MissionGenerated',
            'WeaknessDetected',
            'WeaknessUpdated',
            'WeaknessResolved',
        ];

        foreach ($events as $eventName) {
            $dispatcher->addListener($eventName, $invalidateHandler);
        }

        // Register Brain Dump Submission API route
        $router = $this->container->make(\CNM\Dashboard\Routing\Router::class);
        $router->post('/dashboard/braindump', DashboardController::class . '@submitBrainDump');
        $router->post('/dashboard/braindump/edit', DashboardController::class . '@editBrainDump');
        $router->post('/dashboard/braindump/delete', DashboardController::class . '@deleteBrainDump');
        $router->get('/dashboard/braindump/history', DashboardController::class . '@getBrainDumpHistory');
        $router->post('/dashboard/focus', DashboardController::class . '@logFocusSession');
        $router->post('/dashboard/mission/complete', DashboardController::class . '@completeMission');
        $router->post('/dashboard/rewire', DashboardController::class . '@submitRewire');
        $router->post('/dashboard/rewire/edit', DashboardController::class . '@editRewire');
        $router->post('/dashboard/rewire/delete', DashboardController::class . '@deleteRewire');
        $router->get('/dashboard/rewire/history', DashboardController::class . '@getRewireHistory');
        $router->post('/dashboard/rise', DashboardController::class . '@submitRise');
        $router->post('/dashboard/rise/delete', DashboardController::class . '@deleteRiseLog');
        $router->get('/dashboard/rise/history', DashboardController::class . '@getRiseHistory');
        $router->post('/dashboard/readiness', DashboardController::class . '@submitExamReadiness');
        $router->post('/dashboard/fear-deconstructor', DashboardController::class . '@submitFearDeconstructor');
        $router->post('/dashboard/fear-deconstructor/recovery', DashboardController::class . '@updateFearRecovery');
        $router->post('/dashboard/fear-deconstructor/rate-task', DashboardController::class . '@rateFearIntervention');
        $router->post('/dashboard/fear-deconstructor/custom-fear', DashboardController::class . '@saveCustomFear');
        $router->post('/dashboard/panic-detector', DashboardController::class . '@submitPanicDetector');
        $router->post('/dashboard/panic-detector/step', DashboardController::class . '@togglePanicStep');
        $router->post('/dashboard/panic-detector/note', DashboardController::class . '@savePanicNote');
        $router->get('/dashboard/rise-card/data', DashboardController::class . '@getRiseCardData');
        $router->post('/dashboard/rise-card/draft', DashboardController::class . '@saveRiseCardDraft');
        $router->post('/dashboard/rise-card/finalize', DashboardController::class . '@finalizeRiseCard');
        $router->get('/dashboard/rise-card/history', DashboardController::class . '@getRiseCardHistory');
        $router->get('/dashboard/rise-card/share', DashboardController::class . '@getSharedRiseCard');
        $router->post('/dashboard/rise-card/execute', DashboardController::class . '@logCardExecution');
        $router->post('/dashboard/identity-audit/analyze', DashboardController::class . '@analyzeIdentityBelief');
        $router->post('/dashboard/identity-audit/save', DashboardController::class . '@saveIdentityAudit');
        $router->get('/dashboard/identity-audit/history', DashboardController::class . '@getIdentityAuditHistory');
        $router->get('/dashboard/win-vault/summary', DashboardController::class . '@getWinVaultSummaryApi');
        $router->get('/dashboard/win-vault/history', DashboardController::class . '@getWinVaultHistoryApi');
        $router->post('/dashboard/win-vault/record', DashboardController::class . '@recordWinEventApi');
        $router->post('/dashboard/win-vault/reconcile', DashboardController::class . '@reconcileWinVaultApi');
        $router->post('/dashboard/settings', DashboardController::class . '@submitSettings');
        $router->get('/dashboard/refresh', DashboardController::class . '@refreshWidgets');
        // Action hook for Mission Launch completed
        add_action('cnm_mission_launch_completed', function(int $studentId, array $data) {
            global $wpdb;
            
            $today = date('Y-m-d');
            $table_missions = $wpdb->prefix . 'cnm_daily_missions';
            
            // 1. Get first daily mission to retrieve config details
            $mission = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$table_missions} WHERE student_id = %d AND assigned_date = %s ORDER BY mission_slot ASC LIMIT 1",
                $studentId, $today
            ));
            
            // 2. Mark current pending daily missions as 'Intent Created'
            $wpdb->update($table_missions, ['mission_status' => 'Intent Created'], ['student_id' => $studentId, 'assigned_date' => $today, 'is_completed' => 0]);

            // 3. Preconfigure Today's Active Focus Block session
            if ($mission) {
                $duration = 90 * 60; // default 90 minutes
                if (stripos($mission->mission_title, '45') !== false) {
                    $duration = 45 * 60;
                } elseif (stripos($mission->mission_title, '120') !== false) {
                    $duration = 120 * 60;
                }
                
                $subjectId = 1;
                $topicId = 1;
                $subTopicId = 1;
                
                $subjectRow = $wpdb->get_row("SELECT subject_id FROM {$wpdb->prefix}cnm_academic_subjects LIMIT 1");
                if ($subjectRow) {
                    $subjectId = (int) $subjectRow->subject_id;
                }
                $topicRow = $wpdb->get_row($wpdb->prepare("SELECT topic_id FROM {$wpdb->prefix}cnm_academic_topics WHERE subject_id = %d LIMIT 1", $subjectId));
                if ($topicRow) {
                    $topicId = (int) $topicRow->topic_id;
                }
                $subTopicRow = $wpdb->get_row($wpdb->prepare("SELECT sub_topic_id FROM {$wpdb->prefix}cnm_academic_sub_topics WHERE topic_id = %d LIMIT 1", $topicId));
                if ($subTopicRow) {
                    $subTopicId = (int) $subTopicRow->sub_topic_id;
                }

                $activeTable = $wpdb->prefix . 'cnm_focus_sessions_active';
                $wpdb->query($wpdb->prepare("DELETE FROM {$activeTable} WHERE student_id = %d", $studentId));
                $wpdb->insert($activeTable, [
                    'student_id' => $studentId,
                    'subject_id' => $subjectId,
                    'topic_id' => $topicId,
                    'sub_topic_id' => $subTopicId,
                    'target_duration' => $duration,
                    'remaining_seconds' => $duration,
                    'actual_duration' => 0,
                    'pause_count' => 0,
                    'distraction_count' => 0,
                    'session_state' => 'setup',
                    'notes' => 'Preconfigured from Mission Launch ritual: ' . sanitize_text_field($mission->mission_title),
                    'is_break_phase' => 0,
                    'last_sync_at' => current_time('mysql')
                ]);
            }

            // 4. Insert confidence log
            $confidenceScore = (int) ($data['confidence'] ?? 3);
            $subjectId = (int) ($data['subject_id'] ?? 1);
            $wpdb->insert($wpdb->prefix . 'cnm_confidence_logs', [
                'student_id' => $studentId,
                'subject_id' => $subjectId,
                'confidence_score' => $confidenceScore,
                'logged_at' => current_time('mysql')
            ]);

            \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                'source_tool'  => 'daily_missions',
                'source_event' => 'mission_launched',
                'event_key'    => "mission_launch_{$studentId}_" . date('Y-m-d'),
                'win_type'     => 'execution',
                'title'        => 'Daily Mission Launched',
                'description'  => 'Completed Daily Mission ritual and launched intent.',
                'category'     => 'EXECUTION',
                'xp_earned'    => 50
            ]);
        }, 10, 2);

        // Action hook for Bug Tracker completed
        add_action('cnm_bug_tracker_completed', function(int $studentId, array $data) {
            global $wpdb;
            
            $behaviors = isset($data['behaviors']) && is_array($data['behaviors']) ? $data['behaviors'] : [];
            $causes = isset($data['causes']) && is_array($data['causes']) ? $data['causes'] : [];
            
            $bugTitle = "Behavior: " . implode(', ', $behaviors) . " | Cause: " . implode(', ', $causes);
            $category = !empty($behaviors) ? sanitize_text_field($behaviors[0]) : 'procrastination';
            
            $wpdb->insert($wpdb->prefix . 'cnm_cognitive_bugs', [
                'student_id' => $studentId,
                'bug_title' => $bugTitle,
                'category' => $category,
                'status' => 'open',
                'logged_at' => current_time('mysql')
            ]);

            $insertedBugId = $wpdb->insert_id;
            \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                'source_tool'  => 'bug_tracker',
                'source_event' => 'bug_logged',
                'event_key'    => "bug_tracker_{$insertedBugId}",
                'win_type'     => 'resilience',
                'title'        => 'Cognitive Bug Logged',
                'description'  => "Logged cognitive error pattern ('" . \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::safeStrimWidth($bugTitle, 40) . "').",
                'category'     => 'ACCURACY',
                'xp_earned'    => 40
            ]);
        }, 10, 2);

        // Action hook for Power Zone completed
        add_action('cnm_power_zone_completed', function(int $studentId, array $data) {
            global $wpdb;
            
            $subjectId = isset($data['subject_id']) ? (int) $data['subject_id'] : 1;
            $topicId = isset($data['topic_id']) ? (int) $data['topic_id'] : 1;
            $subTopicId = isset($data['sub_topic_id']) ? (int) $data['sub_topic_id'] : 1;
            $duration = isset($data['duration_minutes']) ? (int) $data['duration_minutes'] * 60 : 90 * 60;
            $topicName = isset($data['topic']) ? sanitize_text_field($data['topic']) : 'Power Focus Topic';

            $activeTable = $wpdb->prefix . 'cnm_focus_sessions_active';
            $wpdb->query($wpdb->prepare("DELETE FROM {$activeTable} WHERE student_id = %d", $studentId));
            $wpdb->insert($activeTable, [
                'student_id' => $studentId,
                'subject_id' => $subjectId,
                'topic_id' => $topicId,
                'sub_topic_id' => $subTopicId,
                'target_duration' => $duration,
                'remaining_seconds' => $duration,
                'actual_duration' => 0,
                'pause_count' => 0,
                'distraction_count' => 0,
                'session_state' => 'setup',
                'notes' => 'Preconfigured from Power Zone: ' . $topicName,
                'is_break_phase' => 0,
                'last_sync_at' => current_time('mysql')
            ]);

            \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                'source_tool'  => 'power_zone',
                'source_event' => 'power_zone_preconfigured',
                'event_key'    => "power_zone_{$studentId}_" . date('Y-m-d_H'),
                'win_type'     => 'planning',
                'title'        => 'Power Zone Activated',
                'description'  => "Configured high-impact Power Zone focus session for {$topicName}.",
                'category'     => 'PLANNING',
                'xp_earned'    => 30
            ]);
        }, 10, 2);

        // Action hook for Reset Engine completed
        add_action('cnm_reset_engine_completed', function(int $studentId, array $data) {
            global $wpdb;
            
            $duration = 25 * 60; // 25 minutes
            
            $subjectId = 1;
            $topicId = 1;
            $subTopicId = 1;
            
            $subjectRow = $wpdb->get_row("SELECT subject_id FROM {$wpdb->prefix}cnm_academic_subjects LIMIT 1");
            if ($subjectRow) {
                $subjectId = (int) $subjectRow->subject_id;
                $topicRow = $wpdb->get_row($wpdb->prepare("SELECT topic_id FROM {$wpdb->prefix}cnm_academic_topics WHERE subject_id = %d LIMIT 1", $subjectId));
                if ($topicRow) {
                    $topicId = (int) $topicRow->topic_id;
                }
            }

            $activeTable = $wpdb->prefix . 'cnm_focus_sessions_active';
            $wpdb->query($wpdb->prepare("DELETE FROM {$activeTable} WHERE student_id = %d", $studentId));
            $wpdb->insert($activeTable, [
                'student_id' => $studentId,
                'subject_id' => $subjectId,
                'topic_id' => $topicId,
                'sub_topic_id' => $subTopicId,
                'target_duration' => $duration,
                'remaining_seconds' => $duration,
                'actual_duration' => 0,
                'pause_count' => 0,
                'distraction_count' => 0,
                'session_state' => 'setup',
                'notes' => 'Preconfigured recovery reset Focus session.',
                'is_break_phase' => 0,
                'last_sync_at' => current_time('mysql')
            ]);

            \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                'source_tool'  => 'reset_engine',
                'source_event' => 'reset_engine_activated',
                'event_key'    => "reset_engine_{$studentId}_" . date('Y-m-d_H'),
                'win_type'     => 'resilience',
                'title'        => 'Reset Engine Activated',
                'description'  => 'Initiated state reset and recovery focus block.',
                'category'     => 'RESILIENCE',
                'xp_earned'    => 30
            ]);
        }, 10, 2);

        // Action hook for Operator Profile completed
        add_action('cnm_operator_profile_completed', function(int $studentId, array $data) {
            global $wpdb;
            
            $profileService = cnm_app(\CNM\Dashboard\Services\OperatorProfileService::class);
            $profile = $profileService->generateProfile($studentId);
            $suggested = $profile['suggested_focus_session'];

            $subjectId = isset($suggested['subject_id']) ? (int) $suggested['subject_id'] : 1;
            $topicId = isset($suggested['topic_id']) ? (int) $suggested['topic_id'] : 1;
            $subTopicId = isset($suggested['sub_topic_id']) ? (int) $suggested['sub_topic_id'] : 1;
            $duration = isset($suggested['duration_minutes']) ? (int) $suggested['duration_minutes'] * 60 : 90 * 60;
            $chapter = isset($suggested['chapter']) ? sanitize_text_field($suggested['chapter']) : 'Operator Focus Session';

            $activeTable = $wpdb->prefix . 'cnm_focus_sessions_active';
            $wpdb->query($wpdb->prepare("DELETE FROM {$activeTable} WHERE student_id = %d", $studentId));
            $wpdb->insert($activeTable, [
                'student_id' => $studentId,
                'subject_id' => $subjectId,
                'topic_id' => $topicId,
                'sub_topic_id' => $subTopicId,
                'target_duration' => $duration,
                'remaining_seconds' => $duration,
                'actual_duration' => 0,
                'pause_count' => 0,
                'distraction_count' => 0,
                'session_state' => 'setup',
                'notes' => 'Preconfigured from Operator Profile upgrade: ' . $chapter,
                'is_break_phase' => 0,
                'last_sync_at' => current_time('mysql')
            ]);
        }, 10, 2);

        // Action hook for Emergency Mode completed
        add_action('cnm_emergency_mode_completed', function(int $studentId, array $data) {
            global $wpdb;
            
            $duration = 25 * 60; // 25 minutes
            
            $subjectId = 1;
            $topicId = 1;
            $subTopicId = 1;
            
            $subjectRow = $wpdb->get_row("SELECT subject_id FROM {$wpdb->prefix}cnm_academic_subjects LIMIT 1");
            if ($subjectRow) {
                $subjectId = (int) $subjectRow->subject_id;
                $topicRow = $wpdb->get_row($wpdb->prepare("SELECT topic_id FROM {$wpdb->prefix}cnm_academic_topics WHERE subject_id = %d LIMIT 1", $subjectId));
                if ($topicRow) {
                    $topicId = (int) $topicRow->topic_id;
                }
            }

            $activeTable = $wpdb->prefix . 'cnm_focus_sessions_active';
            $wpdb->query($wpdb->prepare("DELETE FROM {$activeTable} WHERE student_id = %d", $studentId));
            $wpdb->insert($activeTable, [
                'student_id' => $studentId,
                'subject_id' => $subjectId,
                'topic_id' => $topicId,
                'sub_topic_id' => $subTopicId,
                'target_duration' => $duration,
                'remaining_seconds' => $duration,
                'actual_duration' => 0,
                'pause_count' => 0,
                'distraction_count' => 0,
                'session_state' => 'setup',
                'notes' => 'Preconfigured Emergency Mode MVD recovery Focus session.',
                'is_break_phase' => 0,
                'last_sync_at' => current_time('mysql')
            ]);

            \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                'source_tool'  => 'emergency_mode',
                'source_event' => 'emergency_protocol_deployed',
                'event_key'    => "emergency_mode_{$studentId}_" . date('Y-m-d_H'),
                'win_type'     => 'resilience',
                'title'        => 'Emergency Protocol Deployed',
                'description'  => 'Activated Minimum Viable Day (MVD) focus session.',
                'category'     => 'RESILIENCE',
                'xp_earned'    => 40
            ]);
        }, 10, 2);
    }
}
