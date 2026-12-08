<?php
namespace CNM\Dashboard\Database;

use CNM\Dashboard\App\Container;

/**
 * Database Table Installer orchestrating plugin activation setup.
 */
class TableInstaller {
    public const TARGET_SCHEMA_VERSION = '8.35.0';

    public static function getTargetVersion(): string {
        return self::TARGET_SCHEMA_VERSION;
    }

    /**
     * Install / upgrade database schemas.
     *
     * @return void
     */
    public static function install(): void {
        try {
            // 1. Load WordPress upgrade utilities
            if (!function_exists('dbDelta')) {
                require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            }

            // 2. Resolve components from Container or instantiate them directly
            $container = Container::getInstance();
            
            // If Application hasn't registered dependencies yet (e.g. during activation), register them
            if (!$container->has(VersionManager::class)) {
                $container->singleton(VersionManager::class, function() {
                    return new VersionManager();
                });
            }
            if (!$container->has(Migrator::class)) {
                $container->singleton(Migrator::class, function($c) {
                    return new Migrator($c->make(VersionManager::class));
                });
            }

            $versionManager = $container->make(VersionManager::class);
            $migrator = $container->make(Migrator::class);

            // Register core migrations and updates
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
            $spineMigration = new \CNM\Dashboard\Database\Migrations\AddProgrammeSpineV1TablesMigration();
            $migrator->registerMigration($spineMigration);
            $migrator->registerMigration(new \CNM\Dashboard\Database\Migrations\AddLessonBookmarkCanonicalResourceIdentityMigration());
            $betaOpsMigration = new \CNM\Dashboard\Database\Migrations\AddBetaOperationsTablesMigration();
            $migrator->registerMigration($betaOpsMigration);
            $arenaMigration = new \CNM\Dashboard\Database\Migrations\AddGamificationArenaTablesMigration();
            $migrator->registerMigration($arenaMigration);
            $legalMigration = new \CNM\Dashboard\Database\Migrations\AddLegalDpdpAndGstInvoiceTablesMigration();
            $migrator->registerMigration($legalMigration);
            $cbtMigration = new \CNM\Dashboard\Database\Migrations\AddCbtQuestionBankAndTestsMigration();
            $migrator->registerMigration($cbtMigration);
            $commsMigration = new \CNM\Dashboard\Database\Migrations\AddNotificationLogAndParentTablesMigration();
            $migrator->registerMigration($commsMigration);
            $entityMetaMigration = new \CNM\Dashboard\Database\Migrations\AddEntityMetaTableMigration();
            $migrator->registerMigration($entityMetaMigration);
            $learningMigration = new \CNM\Dashboard\Database\Migrations\AddStudentLearningEnhancementsMigration();
            $migrator->registerMigration($learningMigration);
            $adminCoreMigration = new \CNM\Dashboard\Database\Migrations\AddAdminCoreScaleAndCrmTablesMigration();
            $migrator->registerMigration($adminCoreMigration);
            $doubtSlaMigration = new \CNM\Dashboard\Database\Migrations\AddDoubtSlaAndEscalationMigration();
            $migrator->registerMigration($doubtSlaMigration);
            $commerceCommsMigration = new \CNM\Dashboard\Database\Migrations\AddCommerceCouponsInstalmentsAndCommsMigration();
            $migrator->registerMigration($commerceCommsMigration);
            $revisionsBatchesMigration = new \CNM\Dashboard\Database\Migrations\AddContentRevisionsAndBatchesMigration();
            $migrator->registerMigration($revisionsBatchesMigration);
            $adminAuditMigration = new \CNM\Dashboard\Database\Migrations\AddAdminGovernanceAuditLogMigration();
            $migrator->registerMigration($adminAuditMigration);
            $parentV2Migration = new \CNM\Dashboard\Database\Migrations\AddParentPortalV2TablesMigration();
            $migrator->registerMigration($parentV2Migration);

            // Run migrations to target version
            $targetVersion = self::TARGET_SCHEMA_VERSION;
            if ($versionManager->needsUpgrade($targetVersion)) {
                $migrator->run($targetVersion);
            }
            if (!$betaOpsMigration->hasTable('cnm_beta_feedback') || !$betaOpsMigration->hasTable('cnm_error_logs')) {
                $betaOpsMigration->up();
            }
            if (!$spineMigration->isInstalled()) {
                $spineMigration->up();
            }
            if (!$arenaMigration->isInstalled()) {
                $arenaMigration->up();
            }
            if (!$legalMigration->isInstalled()) {
                $legalMigration->up();
            }
            if (!$cbtMigration->isInstalled()) {
                $cbtMigration->up();
            }
            if (!$commsMigration->hasTable('cnm_notification_logs') || !$commsMigration->hasTable('cnm_parent_digests')) {
                $commsMigration->up();
            }
            if (!$entityMetaMigration->isInstalled()) {
                $entityMetaMigration->up();
            }
            if (!$learningMigration->isInstalled()) {
                $learningMigration->up();
            }
            if (!$adminCoreMigration->isInstalled()) {
                $adminCoreMigration->up();
            }
            if (!$doubtSlaMigration->isInstalled()) {
                $doubtSlaMigration->up();
            }
            if (!$commerceCommsMigration->isInstalled()) {
                $commerceCommsMigration->up();
            }
            if (!$revisionsBatchesMigration->isInstalled()) {
                $revisionsBatchesMigration->up();
            }
            if (!$adminAuditMigration->isInstalled()) {
                $adminAuditMigration->up();
            }
            if (!$parentV2Migration->isInstalled()) {
                $parentV2Migration->up();
            }
        } catch (\Throwable $e) {
            error_log('CNM Database Installer Error: ' . $e->getMessage());
            throw $e;
        }
    }
}
