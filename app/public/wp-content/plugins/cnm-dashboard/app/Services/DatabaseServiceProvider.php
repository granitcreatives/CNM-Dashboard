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

        // Bind FocusScorePolicy (server-side focus quality evaluator)
        $this->container->singleton(\CNM\Dashboard\Services\FocusScorePolicy::class, function() {
            return new \CNM\Dashboard\Services\FocusScorePolicy();
        });

        // Bind WinVaultService (server-side win entry writer)
        $this->container->singleton(\CNM\Dashboard\Services\WinVaultService::class, function($container) {
            return new \CNM\Dashboard\Services\WinVaultService(
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class)
            );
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

        // ── Win Vault server-side auto-logging hooks ───────────────────────────
        // Focus Block completed → FocusScorePolicy evaluates + WinVaultService writes entry
        add_action('cnm_focus_block_completed', function(int $studentId, array $data, int $stateId) {
            $wv          = cnm_app(\CNM\Dashboard\Services\WinVaultService::class);
            $xpPolicy    = cnm_app(\CNM\Dashboard\Services\FocusBlockXPPolicy::class);
            $scorePolicy = cnm_app(\CNM\Dashboard\Services\FocusScorePolicy::class);
            if (!$wv || !$xpPolicy || !$scorePolicy) return;

            $result = $scorePolicy->evaluate($data, $xpPolicy);
            $xp     = $result['xp'];
            $mins   = (int) round(($data['duration_seconds'] ?? 0) / 60);
            $subj   = $data['subject'] ?? '';
            $chap   = $data['chapter'] ?? '';

            // Win: Focus Session Completed
            $wv->addEntry(
                $studentId,
                "Focus Session – {$mins} min" . ($subj ? " · {$subj}" : ''),
                $subj, $chap, 'focus_session', $xp,
                'focus_block', (string) $stateId
            );

            // Win: Longest Focus Session (personal best only)
            $prevBest = 0;
            $repo = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);
            if ($repo) {
                $vault = $repo->getCurrentState($studentId, 'win_vault', 'default');
                if ($vault && isset($vault->data_decoded['wins'])) {
                    foreach ($vault->data_decoded['wins'] as $w) {
                        if (($w['category'] ?? '') === 'focus_session_best') {
                            preg_match('/(\d+)\s*min/', $w['title'] ?? '', $m);
                            $prevBest = max($prevBest, (int)($m[1] ?? 0));
                        }
                    }
                }
            }
            if ($mins > 0 && $mins > $prevBest) {
                $wv->addEntry(
                    $studentId,
                    "Longest Focus Session – {$mins} min",
                    $subj, '', 'focus_session_best', $xp,
                    'focus_block', (string) $stateId
                );
            }
        }, 10, 3);

        // Power Planner block completed → WinVaultService writes study_block + milestone entries
        add_action('cnm_power_planner_completed', function(int $studentId, array $data, int $stateId) {
            $wv = cnm_app(\CNM\Dashboard\Services\WinVaultService::class);
            if (!$wv) return;

            $completedBlock = $data['completed_block'] ?? [];
            $subject = $completedBlock['subject'] ?? ($data['subject'] ?? '');
            $chapter = $completedBlock['chapter'] ?? ($completedBlock['topic'] ?? ($data['chapter'] ?? ''));

            // Win: Study Block Completed
            if ($subject) {
                $wv->addEntry(
                    $studentId,
                    "Completed {$subject}" . ($chapter ? " – {$chapter}" : ''),
                    $subject, $chapter, 'study_block', 0,
                    'power_planner', (string) $stateId
                );
            }

            // Win: Daily Mission (all today's blocks done)
            if (!empty($data['all_today_completed'])) {
                $wv->addEntry($studentId, 'Completed Daily Mission', '', '', 'daily_mission', 0, 'power_planner', (string) $stateId);
            }

            // Win: Weekly Goal (all this week's blocks done)
            if (!empty($data['all_week_completed'])) {
                $wv->addEntry($studentId, 'Completed Weekly Goal', '', '', 'weekly_goal', 0, 'power_planner', (string) $stateId);
            }

            // Win: Longest Study Day
            $longestMins = (int) ($data['longest_study_day_mins'] ?? 0);
            if ($longestMins > 0 && $wv->isLongestStudyDay($studentId, $longestMins)) {
                $hrs = round($longestMins / 60, 1);
                $wv->addEntry($studentId, "Longest Study Day – {$hrs} hrs", '', '', 'study_day', 0, 'power_planner', (string) $stateId);
            }
        }, 10, 3);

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
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddPhase6BStudySessionNotesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddDataConfidenceAndUnlockFieldsMigration());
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
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddSprint1DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddSprint2DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddSprint3DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddBehaviourHistoryTableMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMissingSprint3DashboardSnapshotColumnsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddReviewQueueTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMockAutopsyTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddEntitlementsTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddTransactionalOutboxTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCourseAndLectureTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLearningCheckpointTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCheckpointAttemptUniquenessMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCommerceOrdersTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCommerceOrderCheckoutActionUniquenessMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddWidenLearningLedgerCorrelationIdMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddDoubtResolutionTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddDoubtLifecycleCycleAndActionFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCrmIdentityTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddParentResolutionFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddStaffActionQueueMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLiveSessionsTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLiveSessionRevisionsAndGenerationsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLectureWatchedCoverageMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLectureProgressProvenanceMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCourseTestFixtureColumnMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLessonBookmarksMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLessonBookmarkActionUniqueIndexMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddReinforcePracticeLoopMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMentorWorkflowTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddRankSnapshotTaxonomyAndActionsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddFocusBlocksV1RuntimeFieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AllowUnratedFocusSessionSelfRatingMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddMockAutopsyV1FieldsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddWeeklyReviewMentorshipV1Migration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddStrategySessionsV1Migration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddProgressWinsV1Migration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddProgrammeSpineV1TablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLessonBookmarkCanonicalResourceIdentityMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddBetaOperationsTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddGamificationArenaTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLegalDpdpAndGstInvoiceTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddCbtQuestionBankAndTestsMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddNotificationLogAndParentTablesMigration());
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddEntityMetaTableMigration());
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

        // Outbox Worker Service singleton
        $this->container->singleton(\CNM\Dashboard\Services\OutboxWorkerService::class, function() {
            return new \CNM\Dashboard\Services\OutboxWorkerService();
        });

        // Media Provider Interface (Cloudflare Stream / Bunny Stream / S3 HLS with automatic LocalFixture fallback)
        $this->container->singleton(\CNM\Dashboard\Contracts\MediaProviderInterface::class, function() {
            return \CNM\Dashboard\Services\Media\MediaProviderFactory::create();
        });

        // Entity Metadata Repository (normalized wp_cnm_entity_meta store)
        $this->container->singleton(\CNM\Dashboard\Database\EntityMetaRepository::class, function() {
            return new \CNM\Dashboard\Database\EntityMetaRepository();
        });

        // Course Repository
        $this->container->singleton(\CNM\Dashboard\Database\CourseRepository::class, function($container) {
            return new \CNM\Dashboard\Database\CourseRepository(
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class),
                null,
                $container->make(\CNM\Dashboard\Database\EntityMetaRepository::class)
            );
        });

        // Lecture Progress Repository
                // Checkpoint Repository
        
        // Doubt Repository
        $this->container->singleton(\CNM\Dashboard\Database\DoubtRepository::class, function($container) {
            return new \CNM\Dashboard\Database\DoubtRepository();
        });
        $this->container->singleton(\CNM\Dashboard\Database\CheckpointRepository::class, function($container) {
            return new \CNM\Dashboard\Database\CheckpointRepository(
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class),
                $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class)
            );
        });

        // Lecture Progress Repository
        $this->container->singleton(\CNM\Dashboard\Database\LectureProgressRepository::class, function($container) {
            return new \CNM\Dashboard\Database\LectureProgressRepository(
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class)
            );
        });

        // Lesson Bookmark Repository
        $this->container->singleton(\CNM\Dashboard\Database\LessonBookmarkRepository::class, function($container) {
            return new \CNM\Dashboard\Database\LessonBookmarkRepository();
        });

        // WhatsApp Notification Service Interface (Replaceable Boundary)
        $this->container->singleton(\CNM\Dashboard\Contracts\WhatsAppNotificationServiceInterface::class, function() {
            return new \CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService();
        });

        // Course Admin Controller
        $this->container->singleton(\CNM\Dashboard\App\Controllers\CourseAdminController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\CourseAdminController(
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\App\AssetManager::class),
                $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class)
            );
        });

        // Course Student Controller
        $this->container->singleton(\CNM\Dashboard\App\Controllers\CourseStudentController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\CourseStudentController(
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class),
                $container->make(\CNM\Dashboard\Contracts\MediaProviderInterface::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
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

        // ── Commerce & Admission Domain ──────────────────────────────────────────
        $this->container->singleton(\CNM\Dashboard\Database\CommerceOrderRepository::class, function() {
            return new \CNM\Dashboard\Database\CommerceOrderRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Commerce\Gateway\PaymentGatewayInterface::class, function() {
            $mode = defined('CNM_COMMERCE_GATEWAY_MODE') ? (string)constant('CNM_COMMERCE_GATEWAY_MODE') : (getenv('CNM_COMMERCE_GATEWAY_MODE') ?: 'actual');
            $isSimulated = ($mode === 'simulation' || $mode === 'local_simulated_harness');

            $keyId = defined('CNM_COMMERCE_KEY_ID') ? (string)constant('CNM_COMMERCE_KEY_ID') : (getenv('CNM_COMMERCE_KEY_ID') ?: null);
            $keySecret = defined('CNM_COMMERCE_KEY_SECRET') ? (string)constant('CNM_COMMERCE_KEY_SECRET') : (getenv('CNM_COMMERCE_KEY_SECRET') ?: null);
            $whSecret = defined('CNM_COMMERCE_WEBHOOK_SECRET') ? (string)constant('CNM_COMMERCE_WEBHOOK_SECRET') : (getenv('CNM_COMMERCE_WEBHOOK_SECRET') ?: null);

            if ($isSimulated) {
                return new \CNM\Dashboard\Commerce\Gateway\RazorpayTestGateway($keyId, $keySecret, $whSecret);
            }

            return new \CNM\Dashboard\Commerce\Gateway\RazorpayGateway($keyId, $keySecret, $whSecret, false);
        });

        $this->container->singleton(\CNM\Dashboard\Commerce\AdmissionService::class, function($container) {
            return new \CNM\Dashboard\Commerce\AdmissionService(
                $container->make(\CNM\Dashboard\Database\CommerceOrderRepository::class),
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\CommerceController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\CommerceController(
                $container->make(\CNM\Dashboard\Database\CommerceOrderRepository::class),
                $container->make(\CNM\Dashboard\Commerce\AdmissionService::class),
                $container->make(\CNM\Dashboard\Commerce\Gateway\PaymentGatewayInterface::class)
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
        
        // Doubt Controller
        $this->container->singleton(\CNM\Dashboard\App\Controllers\DoubtController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\DoubtController(
                $container->make(\CNM\Dashboard\Database\DoubtRepository::class),
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class),
                $container->make(\CNM\Dashboard\Database\CheckpointRepository::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class),
                $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class),
                $container->make(\CNM\Dashboard\Database\LearningLedgerRepository::class)
            );
        });
        $this->container->singleton(\CNM\Dashboard\App\Controllers\BetaAdminController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\BetaAdminController(
                $container->make(\CNM\Dashboard\Services\BetaOperationsService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });
        // CRM Identity Integration & Import Services
        $this->container->singleton(\CNM\Dashboard\App\Database\IdentityRepository::class, function($container) {
            global $wpdb;
            return new \CNM\Dashboard\App\Database\IdentityRepository($wpdb);
        });

        $this->container->singleton(\CNM\Dashboard\App\Services\CRM\CrmWorkbookParser::class, function($container) {
            return new \CNM\Dashboard\App\Services\CRM\CrmWorkbookParser();
        });

        $this->container->singleton(\CNM\Dashboard\App\Services\CRM\CrmImportMatcher::class, function($container) {
            return new \CNM\Dashboard\App\Services\CRM\CrmImportMatcher(
                $container->make(\CNM\Dashboard\App\Database\IdentityRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Services\CRM\CrmImportService::class, function($container) {
            global $wpdb;
            return new \CNM\Dashboard\App\Services\CRM\CrmImportService(
                $container->make(\CNM\Dashboard\App\Database\IdentityRepository::class),
                $container->make(\CNM\Dashboard\App\Services\CRM\CrmWorkbookParser::class),
                $container->make(\CNM\Dashboard\App\Services\CRM\CrmImportMatcher::class),
                $wpdb
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\IdentityController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\IdentityController(
                $container->make(\CNM\Dashboard\App\Database\IdentityRepository::class),
                $container->make(\CNM\Dashboard\App\Services\CRM\CrmImportService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // Mentor / Tutor Workflows
        $this->container->singleton(\CNM\Dashboard\Database\MentorWorkflowRepository::class, function() {
            return new \CNM\Dashboard\Database\MentorWorkflowRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Services\Mentoring\MentorWorkflowService::class, function($container) {
            return new \CNM\Dashboard\Services\Mentoring\MentorWorkflowService(
                $container->make(\CNM\Dashboard\Database\MentorWorkflowRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\MentorWorkflowController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\MentorWorkflowController(
                $container->make(\CNM\Dashboard\Services\Mentoring\MentorWorkflowService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // REFOCUS Rank Snapshot
        $this->container->singleton(\CNM\Dashboard\App\Services\Refocus\RankSnapshotService::class, function($container) {
            return new \CNM\Dashboard\App\Services\Refocus\RankSnapshotService(
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\RefocusRankSnapshotController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\RefocusRankSnapshotController(
                $container->make(\CNM\Dashboard\App\Services\Refocus\RankSnapshotService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // REFOCUS Weekly Review & Mentorship v1
        $this->container->singleton(\CNM\Dashboard\App\Services\Refocus\WeeklyReviewService::class, function($container) {
            return new \CNM\Dashboard\App\Services\Refocus\WeeklyReviewService(
                null,
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class),
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                $container->make(\CNM\Dashboard\Database\MentorWorkflowRepository::class),
                $container->make(\CNM\Dashboard\Services\Mentoring\MentorWorkflowService::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\RefocusWeeklyReviewController(
                $container->make(\CNM\Dashboard\App\Services\Refocus\WeeklyReviewService::class),
                null,
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // REFOCUS Strategy Sessions v1
        $this->container->singleton(\CNM\Dashboard\App\Services\Refocus\StrategySessionsService::class, function($container) {
            return new \CNM\Dashboard\App\Services\Refocus\StrategySessionsService(
                null,
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class),
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class),
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Database\LectureProgressRepository::class),
                $container->make(\CNM\Dashboard\Database\LessonBookmarkRepository::class),
                $container->make(\CNM\Dashboard\Database\DoubtRepository::class),
                $container->make(\CNM\Dashboard\Contracts\MediaProviderInterface::class),
                $container->make(\CNM\Dashboard\Services\OutboxWorkerService::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\RefocusStrategySessionsController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\RefocusStrategySessionsController(
                $container->make(\CNM\Dashboard\App\Services\Refocus\StrategySessionsService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // REFOCUS Progress & Wins v1
        $this->container->singleton(\CNM\Dashboard\App\Services\Refocus\ProgressWinsService::class, function($container) {
            return new \CNM\Dashboard\App\Services\Refocus\ProgressWinsService(
                null,
                $container->make(\CNM\Dashboard\Database\UniversalToolRepository::class),
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\RefocusProgressWinsController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\RefocusProgressWinsController(
                $container->make(\CNM\Dashboard\App\Services\Refocus\ProgressWinsService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // ── Track A: India DPDP Act 2023 Legal/Privacy & Indian GST Tax Invoice Engine ──
        $this->container->singleton(\CNM\Dashboard\Services\Privacy\DpdpComplianceService::class, function() {
            return new \CNM\Dashboard\Services\Privacy\DpdpComplianceService();
        });

        $this->container->singleton(\CNM\Dashboard\Commerce\GstInvoiceService::class, function($container) {
            return new \CNM\Dashboard\Commerce\GstInvoiceService(
                $container->make(\CNM\Dashboard\Database\CommerceOrderRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\LegalPrivacyController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\LegalPrivacyController(
                $container->make(\CNM\Dashboard\Services\Privacy\DpdpComplianceService::class)
            );
        });

        // ── Track B: DB-Backed NTA CBT Exam Engine ──
        $this->container->singleton(\CNM\Dashboard\Database\Rise\CbtExamRepository::class, function() {
            return new \CNM\Dashboard\Database\Rise\CbtExamRepository();
        });

        $this->container->singleton(\CNM\Dashboard\Services\Rise\CbtExamEngineService::class, function($container) {
            return new \CNM\Dashboard\Services\Rise\CbtExamEngineService(
                $container->make(\CNM\Dashboard\Database\Rise\CbtExamRepository::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\Database\EntitlementRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\Rise\CbtExamController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\Rise\CbtExamController(
                $container->make(\CNM\Dashboard\Services\Rise\CbtExamEngineService::class),
                $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class),
                $container->make(\CNM\Dashboard\App\View::class)
            );
        });

        // ── Track C: Bulk Curriculum Importer & Live Multi-Channel Notifications ──
        $this->container->singleton(\CNM\Dashboard\Services\Curriculum\BulkCurriculumImporterService::class, function($container) {
            return new \CNM\Dashboard\Services\Curriculum\BulkCurriculumImporterService(
                $container->make(\CNM\Dashboard\Database\CourseRepository::class),
                $container->make(\CNM\Dashboard\Database\CheckpointRepository::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\BulkImportAdminController::class, function($container) {
            return new \CNM\Dashboard\App\Controllers\BulkImportAdminController(
                $container->make(\CNM\Dashboard\Services\Curriculum\BulkCurriculumImporterService::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\Services\Notification\LiveNotificationDispatcher::class, function() {
            return new \CNM\Dashboard\Services\Notification\LiveNotificationDispatcher();
        });

        $this->container->singleton(\CNM\Dashboard\App\Controllers\NotificationController::class, function($container) {
            $svc = $container->has(\CNM\Dashboard\Contracts\NotificationServiceInterface::class)
                ? $container->make(\CNM\Dashboard\Contracts\NotificationServiceInterface::class)
                : new \CNM\Dashboard\Services\NotificationService();
            return new \CNM\Dashboard\App\Controllers\NotificationController(
                $svc instanceof \CNM\Dashboard\Services\NotificationService
                    ? $svc
                    : new \CNM\Dashboard\Services\NotificationService()
            );
        });

        $this->container->singleton(\CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService::class, function() {
            return new \CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService();
        });

        $this->container->singleton(\CNM\Dashboard\Services\Admin\AdminOverviewService::class, function($container) {
            return new \CNM\Dashboard\Services\Admin\AdminOverviewService(
                $container->make(\CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService::class)
            );
        });

        $this->container->singleton(\CNM\Dashboard\Services\Admin\AdminCrmService::class, function($container) {
            return new \CNM\Dashboard\Services\Admin\AdminCrmService(
                $container->make(\CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService::class)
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

        // Register Admin Overview KPI cache invalidation hooks
        \CNM\Dashboard\Services\Admin\AdminOverviewService::registerInvalidationHooks();

        // Ensure database schema is upgraded to current target version before worker runs
        try {
            $versionManager = $this->container->make(\CNM\Dashboard\Database\VersionManager::class);
            $targetVersion = \CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION;
            $spineMigration = new \CNM\Dashboard\Database\Migrations\AddProgrammeSpineV1TablesMigration();
            if (!$spineMigration->isInstalled()) {
                \CNM\Dashboard\Database\TableInstaller::install();
            }
            if ($versionManager->needsUpgrade($targetVersion)) {
                \CNM\Dashboard\Database\TableInstaller::install();
            }
        } catch (\Throwable $e) {
            error_log('[CNM DatabaseServiceProvider] Pre-worker schema upgrade check failed: ' . $e->getMessage());
        }

        // Register outbox processing worker hook and ensure cron schedule during plugin boot
        try {
            $worker = $this->container->make(\CNM\Dashboard\Services\OutboxWorkerService::class);
            $worker->registerScheduleHook();
            if (!$worker->isScheduled()) {
                $worker->scheduleWorker();
            }
        } catch (\Throwable $e) {
            error_log('[CNM DatabaseServiceProvider] Outbox worker boot failed: ' . $e->getMessage());
        }

        // Register Wave-2 Admin Governance Error Monitor & Immutable Audit Trail hooks
        try {
            \CNM\Dashboard\Services\Ops\ErrorReportingService::registerHooks();
            \CNM\Dashboard\Services\Ops\AdminAuditService::registerHooks();
        } catch (\Throwable $e) {
            error_log('[CNM DatabaseServiceProvider] Admin governance hook boot failed: ' . $e->getMessage());
        }

        // 3. Register Journey v2 REST API routes.
        add_action('rest_api_init', function() {
            try {
                $controller = $this->container->make(\CNM\Dashboard\Journey\JourneyController::class);
                $namespace  = 'cnm-dashboard/v2';

                $journeyPermission = function(\WP_REST_Request $request) {
                    $uid = (int) get_current_user_id();
                    if ($uid <= 0 || !is_user_logged_in()) {
                        return false;
                    }
                    if (get_user_meta($uid, 'cnm_account_disabled', true)) {
                        return new \WP_Error('cnm_account_disabled', 'Your account has been disabled.', ['status' => 403]);
                    }
                    $user = wp_get_current_user();
                    if (\CNM\Dashboard\Services\Auth\AuthorizationService::isAdminUser($user)) {
                        return true;
                    }
                    $requestedId = (int) ($request->get_param('student_id') ?: 0);
                    $isParent    = \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($user);
                    $isMentor    = \CNM\Dashboard\Services\Auth\AuthorizationService::isMentorUser($user);
                    $isStudent   = \CNM\Dashboard\Services\Auth\AuthorizationService::isStudentUser($user)
                        || in_array('subscriber', (array) ($user ? $user->roles : []), true);

                    if ($requestedId > 0 && $requestedId !== $uid) {
                        if ($isParent && \CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($uid, $requestedId)) {
                            return true;
                        }
                        if ($isMentor && (int) get_user_meta($requestedId, 'cnm_assigned_mentor_id', true) === $uid) {
                            return true;
                        }
                        return false;
                    }

                    if ($isParent && $requestedId <= 0) {
                        return !empty(\CNM\Dashboard\Services\Auth\AuthorizationService::fetchLinkedStudentIdsForParent($uid));
                    }

                    return $isStudent || $isMentor;
                };

                $studentOrAdminPermission = function(\WP_REST_Request $request) {
                    $uid = (int) get_current_user_id();
                    if ($uid <= 0 || !is_user_logged_in()) {
                        return false;
                    }
                    if (get_user_meta($uid, 'cnm_account_disabled', true)) {
                        return new \WP_Error('cnm_account_disabled', 'Your account has been disabled.', ['status' => 403]);
                    }
                    $user = wp_get_current_user();
                    if (\CNM\Dashboard\Services\Auth\AuthorizationService::isAdminUser($user)) {
                        return true;
                    }
                    $requestedId = (int) ($request->get_param('student_id') ?: 0);
                    $isParent  = \CNM\Dashboard\Services\Auth\AuthorizationService::isParentUser($user);
                    $isStudent = \CNM\Dashboard\Services\Auth\AuthorizationService::isStudentUser($user)
                        || in_array('subscriber', (array) ($user ? $user->roles : []), true);
                    $isMentor  = \CNM\Dashboard\Services\Auth\AuthorizationService::isMentorUser($user);
                    $method    = strtoupper((string) $request->get_method());
                    if ($isParent && $method !== 'GET') {
                        return false;
                    }
                    if ($requestedId > 0 && $requestedId !== $uid) {
                        if ($method === 'GET' && $isParent && \CNM\Dashboard\Services\Auth\AuthorizationService::checkParentMapping($uid, $requestedId)) {
                            return true;
                        }
                        if ($method === 'GET' && $isMentor && (int) get_user_meta($requestedId, 'cnm_assigned_mentor_id', true) === $uid) {
                            return true;
                        }
                        return false;
                    }
                    return $isStudent || $isParent || $isMentor;
                };

                register_rest_route($namespace, '/journey', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getTimeline'],
                    'permission_callback' => $journeyPermission,
                ]);

                register_rest_route($namespace, '/journey/recent', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getRecentEvents'],
                    'permission_callback' => $journeyPermission,
                ]);

                register_rest_route($namespace, '/journey/summary', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getSummary'],
                    'permission_callback' => $journeyPermission,
                ]);

                register_rest_route($namespace, '/journey/correlation/(?P<id>[a-f0-9\-]{36})', [
                    'methods'             => 'GET',
                    'callback'            => [$controller, 'getCorrelation'],
                    'permission_callback' => $journeyPermission,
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
                    'permission_callback' => $journeyPermission,
                ]);

                // Refocus Chapter Priority Engine Endpoint
                register_rest_route($namespace, '/refocus/priority', [
                    'methods'             => ['GET', 'POST'],
                    'callback'            => function(\WP_REST_Request $request) {
                        $studentId = get_current_user_id();
                        if (!$studentId) {
                            return new \WP_REST_Response(['error' => 'Unauthorized'], 401);
                        }

                        // Support Admin Switched Student Mode
                        $switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
                        if (current_user_can('manage_options') && $switchedStudentId > 0) {
                            $studentId = $switchedStudentId;
                        }

                        $targetExam   = get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE';
                        $targetExam   = strtoupper(trim($targetExam));
                        $currentClass = get_user_meta($studentId, 'cnm_class', true) ?: '12';

                        $repo = $this->container->make(\CNM\Dashboard\Database\UniversalToolRepository::class);
                        $rankState = $repo->getCurrentState($studentId, 'rank_snapshot', 'default');
                        $rankData = ($rankState && isset($rankState->data_decoded)) ? $rankState->data_decoded : [];
                        $savedGrades = \CNM\Dashboard\Services\ChapterPriorityEngine::extractEffectiveChapterGrades($rankData, $studentId);
                        if (empty($savedGrades)) {
                            $savedGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true)['grades'] ?? [];
                        }

                        // If grades sent in POST body, merge them
                        $jsonParams = $request->get_json_params();
                        if (is_array($jsonParams) && isset($jsonParams['grades']) && is_array($jsonParams['grades'])) {
                            $savedGrades = array_merge($savedGrades, $jsonParams['grades']);
                        }

                        $allPriorities = \CNM\Dashboard\Services\ChapterPriorityEngine::calculateAllPriorities(
                            $studentId, $targetExam, 'all', $savedGrades
                        );

                        $bcCandidates = array_filter($allPriorities, function($item) {
                            return in_array($item['grade'], ['B', 'C'], true) 
                                && !empty($item['weightage_available']) 
                                && ($item['priority_score'] ?? 0) > 0;
                        });

                        $recommendations = \CNM\Dashboard\Services\ChapterPriorityEngine::getWeeklyRecommendations(
                            $studentId, $targetExam, 'all', 3
                        );

                        return new \WP_REST_Response([
                            'success'           => true,
                            'exam'              => $targetExam,
                            'class'             => $currentClass,
                            'has_bc_candidates' => !empty($bcCandidates),
                            'recommendations'   => $recommendations,
                            'priorities'        => $allPriorities
                        ], 200);
                    },
                    'permission_callback' => $studentOrAdminPermission,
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
                    'permission_callback' => $studentOrAdminPermission,
                ]);

                // Beta Operations & Feedback Endpoints
                $betaCtrl = $this->container->make(\CNM\Dashboard\App\Controllers\BetaAdminController::class);

                register_rest_route($namespace, '/feedback', [
                    'methods'             => 'POST',
                    'callback'            => [$betaCtrl, 'submitFeedback'],
                    'permission_callback' => $studentOrAdminPermission,
                ]);

                register_rest_route($namespace, '/error-log', [
                    'methods'             => 'POST',
                    'callback'            => [$betaCtrl, 'logError'],
                    'permission_callback' => $studentOrAdminPermission,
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
