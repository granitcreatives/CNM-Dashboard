<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\App\ServiceProvider;
use CNM\Dashboard\Contracts\CacheInterface;
use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\App\Cache\TransientCache;
use CNM\Dashboard\App\Events\EventDispatcher;
use CNM\Dashboard\Database\VersionManager;
use CNM\Dashboard\Database\Migrator;

/**
 * Service Provider for Database, Caching, and Event Dispatcher.
 */
class DatabaseServiceProvider extends ServiceProvider {
    /**
     * Register database and telemetry foundation services.
     *
     * @return void
     */
    public function register(): void {
        // Bind Version Manager
        $this->container->singleton(VersionManager::class, function() {
            return new VersionManager();
        });

        // Bind Universal Tool Repository
        $this->container->singleton(\CNM\Dashboard\Database\UniversalToolRepository::class, function() {
            return new \CNM\Dashboard\Database\UniversalToolRepository();
        });

        // Bind Learning Ledger Repository
        $this->container->singleton(\CNM\Dashboard\Database\LearningLedgerRepository::class, function() {
            return new \CNM\Dashboard\Database\LearningLedgerRepository();
        });

        // Bind FocusBlockXPPolicy
        $this->container->singleton(\CNM\Dashboard\Services\FocusBlockXPPolicy::class, function() {
            return new \CNM\Dashboard\Services\FocusBlockXPPolicy();
        });

        // Bind MissionLaunchXPPolicy
        $this->container->singleton(\CNM\Dashboard\Services\MissionLaunchXPPolicy::class, function() {
            return new \CNM\Dashboard\Services\MissionLaunchXPPolicy();
        });

        // Bind BugTrackerXPPolicy
        $this->container->singleton(\CNM\Dashboard\Services\BugTrackerXPPolicy::class, function() {
            return new \CNM\Dashboard\Services\BugTrackerXPPolicy();
        });

        // Bind PowerZoneXPPolicy
        $this->container->singleton(\CNM\Dashboard\Services\PowerZoneXPPolicy::class, function() {
            return new \CNM\Dashboard\Services\PowerZoneXPPolicy();
        });

        // Bind ResetEngineXPPolicy
        $this->container->singleton(\CNM\Dashboard\Services\ResetEngineXPPolicy::class, function() {
            return new \CNM\Dashboard\Services\ResetEngineXPPolicy();
        });

        // Bind OperatorProfileXPPolicy
        $this->container->singleton(\CNM\Dashboard\Services\OperatorProfileXPPolicy::class, function() {
            return new \CNM\Dashboard\Services\OperatorProfileXPPolicy();
        });

        // Bind OperatorProfileService
        $this->container->singleton(\CNM\Dashboard\Services\OperatorProfileService::class, function() {
            return new \CNM\Dashboard\Services\OperatorProfileService();
        });

        // Bind ToolAnalyticsService (REWIRE history, streaks, sparklines, This Week)
        $this->container->singleton(\CNM\Dashboard\Services\ToolAnalyticsService::class, function($container) {
            return new \CNM\Dashboard\Services\ToolAnalyticsService(
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class)
            );
        });

        // Bind BehaviourInsightService (centralised AI observation generator)
        $this->container->singleton(\CNM\Dashboard\Services\BehaviourInsightService::class, function() {
            return new \CNM\Dashboard\Services\BehaviourInsightService();
        });

        // Bind Runtime Metrics Service
        $this->container->singleton(\CNM\Dashboard\Services\RuntimeMetricsService::class, function() {
            return new \CNM\Dashboard\Services\RuntimeMetricsService();
        });

        // Bind Runtime Engine
        $this->container->singleton(\CNM\Dashboard\Services\RuntimeEngine::class, function($container) {
            return new \CNM\Dashboard\Services\RuntimeEngine(
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class),
                $container->make(\CNM\Dashboard\Services\XPService::class),
                $container->make(\CNM\Dashboard\Services\ReadinessService::class),
                $container->make(\CNM\Dashboard\Journey\JourneyEventDispatcher::class),
                $container->make(\CNM\Dashboard\Contracts\CacheInterface::class),
                $container->make(\CNM\Dashboard\Services\RuntimeMetricsService::class)
            );
        });

        // Bind Universal Tool Controller
        $this->container->singleton(\CNM\Dashboard\App\Controllers\UniversalToolController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\UniversalToolController(
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class),
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class)
            );
        });

        // Bind Migration Manager
        $this->container->singleton(Migrator::class, function($container) {
            $migrator = new Migrator($container->make(VersionManager::class));
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\CreateCoreTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddTestAttemptDetailsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddTestSourceColumnMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddWeaknessRadarFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMissionFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddReadinessFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPredictedRankFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPotentialRankFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddV3RealAnalyticsTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddV4AuthOnboardingMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddV5ShareTokenMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase6AManualDataEntryMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase7ManualTestFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase8RefocusTimerFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMissionTraceabilityFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddUniversalToolFrameworkTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddStudyPlannerTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\SeedBiologySubjectMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase9XpAndFocusRecoveryMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddJourneyTimelineLedgerTableMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddRuntimeAndSnapshotTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddRuntimeHardeningTablesMigration());
            return $migrator;
        });

        // Bind Cache Abstraction
        $this->container->singleton(CacheInterface::class, function() {
            return new TransientCache();
        });

        // Bind Event Dispatcher Abstraction
        $this->container->singleton(EventDispatcherInterface::class, function() {
            return new EventDispatcher();
        });

        // ── Journey Pipeline Components ─────────────────────────────────────────
        $this->container->singleton(\CNM\Dashboard\Journey\JourneyEventNormalizer::class, function() {
            return new \CNM\Dashboard\Journey\JourneyEventNormalizer();
        });

        $this->container->singleton(\CNM\Dashboard\Journey\JourneyEventFormatter::class, function() {
            return new \CNM\Dashboard\Journey\JourneyEventFormatter();
        });

        $this->container->singleton(\CNM\Dashboard\Journey\JourneyEventDispatcher::class, function($container) {
            return new \CNM\Dashboard\Journey\JourneyEventDispatcher(
                $container->make(\CNM\Dashboard\Journey\JourneyEventNormalizer::class),
                $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class)
            );
        });

        // Journey Event Hooks bridge (Universal Tool → Journey pipeline)
        $this->container->singleton(\CNM\Dashboard\Journey\JourneyEventHooks::class, function() {
            return new \CNM\Dashboard\Journey\JourneyEventHooks();
        });

        // Journey REST Controller
        $this->container->singleton(\CNM\Dashboard\Journey\JourneyController::class, function($container) {
            return new \CNM\Dashboard\Journey\JourneyController(
                $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class),
                $container->make(\CNM\Dashboard\Journey\JourneyEventFormatter::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\Contracts\CacheInterface::class)
            );
        });

        // AI Coach Service
        $this->container->singleton(\CNM\Dashboard\Services\AICoachService::class, function($container) {
            return new \CNM\Dashboard\Services\AICoachService(
                $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class),
                $container->make(\CNM\Dashboard\Contracts\CacheInterface::class)
            );
        });

        // Onboarding Journey Seeder
        $this->container->singleton(\CNM\Dashboard\Services\OnboardingJourneySeeder::class, function($container) {
            return new \CNM\Dashboard\Services\OnboardingJourneySeeder(
                $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class)
            );
        });

        // Telemetry Service (Beta Instrumentation)
        $this->container->singleton(\CNM\Dashboard\Services\TelemetryService::class, function($container) {
            return new \CNM\Dashboard\Services\TelemetryService(
                $container->make(\CNM\Dashboard\Contracts\CacheInterface::class)
            );
        });

        // Beta Operations Service
        $this->container->singleton(\CNM\Dashboard\Services\BetaOperationsService::class, function($container) {
            return new \CNM\Dashboard\Services\BetaOperationsService(
                $container->make(\CNM\Dashboard\Contracts\CacheInterface::class)
            );
        });

        // Beta Admin Controller
        $this->container->singleton(\CNM\Dashboard\App\Controllers\BetaAdminController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\BetaAdminController(
                $container->make(\CNM\Dashboard\Services\BetaOperationsService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });
    }

    /**
     * Boot hooks: start the Journey event pipeline after all providers are registered.
     *
     * @return void
     */
    public function boot(): void {
        // 1. Boot the Journey Event Dispatcher — registers V1 domain-event listeners.
        try {
            $journeyDispatcher = $this->container->make(\CNM\Dashboard\Journey\JourneyEventDispatcher::class);
            $journeyDispatcher->registerListeners();
        } catch (\Throwable $e) {
            error_log('[CNM Journey Pipeline] Dispatcher boot failed: ' . $e->getMessage());
        }

        // 2. Boot the Journey Event Hooks bridge — Brain Dump, REWIRE, RISE, Planner, Streak.
        try {
            $journeyHooks = $this->container->make(\CNM\Dashboard\Journey\JourneyEventHooks::class);
            $journeyHooks->registerHooks();
        } catch (\Throwable $e) {
            error_log('[CNM Journey Pipeline] Hooks boot failed: ' . $e->getMessage());
        }

        // 3. Register Journey v2 REST API routes.
        add_action('rest_api_init', function() {
            try {
                $controller = $this->container->make(\CNM\Dashboard\Journey\JourneyController::class);
                $namespace  = 'cnm-dashboard/v2';

                register_rest_route($namespace, '/journey', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getTimeline'],
                    'permission_callback' => 'is_user_logged_in',
                ]);

                register_rest_route($namespace, '/journey/recent', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getRecentEvents'],
                    'permission_callback' => 'is_user_logged_in',
                ]);

                register_rest_route($namespace, '/journey/summary', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getSummary'],
                    'permission_callback' => 'is_user_logged_in',
                ]);

                register_rest_route($namespace, '/journey/correlation/(?P<id>[a-f0-9\-]{36})', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getCorrelation'],
                    'permission_callback' => 'is_user_logged_in',
                ]);

                // AI Coach Intelligence Endpoint
                register_rest_route($namespace, '/ai-coach', [
                    'methods'             => 'GET',
                    'callback'            => function(\WP_REST_Request $request) {
                        $studentId = get_current_user_id();
                        if (!$studentId) {
                            return new \WP_REST_Response(['error' => 'Unauthorized'], 401);
                        }
                        $requestedId = (int) ($request->get_param('student_id') ?? $studentId);
                        $authz = $this->container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
                        
                        if ($requestedId !== $studentId && !$authz->hasRole('administrator') && !$authz->isParentOf($studentId, $requestedId)) {
                            return new \WP_REST_Response(['error' => 'Permission denied'], 403);
                        }

                        $aiCoach = $this->container->make(\CNM\Dashboard\Services\AICoachService::class);
                        $advice  = $aiCoach->getStudentCoachingAdvice($requestedId);

                        return new \WP_REST_Response(['success' => true, 'advice' => $advice], 200);
                    },
                    'permission_callback' => 'is_user_logged_in',
                ]);

                // Beta Telemetry Endpoint
                register_rest_route($namespace, '/telemetry', [
                    'methods'             => 'POST',
                    'callback'            => function(\WP_REST_Request $request) {
                        $studentId = get_current_user_id();
                        if (!$studentId) {
                            return new \WP_REST_Response(['error' => 'Unauthorized'], 401);
                        }

                        $params    = $request->get_json_params() ?: $request->get_body_params();
                        $eventType = isset($params['event_type']) ? sanitize_key($params['event_type']) : '';
                        $data      = isset($params['data']) ? (array) $params['data'] : [];

                        $telemetry = $this->container->make(\CNM\Dashboard\Services\TelemetryService::class);
                        $success   = $telemetry->logEvent($studentId, $eventType, $data);

                        return new \WP_REST_Response(['success' => $success], 200);
                    },
                    'permission_callback' => 'is_user_logged_in',
                ]);

                // Beta Operations & Feedback Endpoints
                $betaCtrl = $this->container->make(\CNM\Dashboard\App\Controllers\BetaAdminController::class);

                register_rest_route($namespace, '/feedback', [
                    'methods'             => 'POST',
                    'callback'            => [$betaCtrl, 'submitFeedback'],
                    'permission_callback' => 'is_user_logged_in',
                ]);

                register_rest_route($namespace, '/error-log', [
                    'methods'             => 'POST',
                    'callback'            => [$betaCtrl, 'logError'],
                    'permission_callback' => 'is_user_logged_in',
                ]);

                register_rest_route($namespace, '/admin/beta-stats', [
                    'methods'             => 'GET',
                    'callback'            => [$betaCtrl, 'getBetaStats'],
                    'permission_callback' => function() {
                        return current_user_can('manage_options');
                    },
                ]);

                register_rest_route($namespace, '/admin/generate-report', [
                    'methods'             => 'GET',
                    'callback'            => [$betaCtrl, 'generateReport'],
                    'permission_callback' => function() {
                        return current_user_can('manage_options');
                    },
                ]);

                register_rest_route($namespace, '/admin/diagnostics', [
                    'methods'             => 'GET',
                    'callback'            => function() {
                        $metrics = cnm_app(\CNM\Dashboard\Services\RuntimeMetricsService::class);
                        if (!$metrics) {
                            return new \WP_REST_Response(['error' => 'Metrics service not bound.'], 500);
                        }
                        
                        // Count active events
                        global $wpdb;
                        $eventsCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_events");
                        
                        return new \WP_REST_Response([
                            'success' => true,
                            'diagnostics' => $metrics->getDiagnostics(),
                            'total_events' => $eventsCount,
                            'timestamp' => current_time('mysql'),
                        ], 200);
                    },
                    'permission_callback' => function() {
                        return current_user_can('manage_options');
                    },
                ]);
            } catch (\Throwable $e) {
                error_log('[CNM Journey API] Route registration failed: ' . $e->getMessage());
            }
        });

        // 4. Invalidate journey widget cache when new events are recorded.
        add_action('cnm_journey_event_recorded', function(array $event) {
            $studentId = (int) ($event['student_id'] ?? 0);
            if ($studentId > 0) {
                try {
                    $cache = $this->container->make(\CNM\Dashboard\Contracts\CacheInterface::class);
                    // Invalidate common widget cache keys (limit 1–20)
                    for ($i = 1; $i <= 20; $i++) {
                        $cache->delete("journey_recent:{$studentId}:{$i}");
                    }
                    $cache->delete("journey_summary:{$studentId}");
                } catch (\Throwable $e) {
                    // Non-critical — cache invalidation failure is acceptable
                }
            }
        }, 10, 1);
    }
}
