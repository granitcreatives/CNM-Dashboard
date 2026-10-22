<?php
$runnerPath = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/tests/test_f8_verified_migrations_runner.php';
$content = file_get_contents($runnerPath);

// 1. Add method calls to runAll()
$runAllTarget = "            \$this->test11_IsolatedRegressions();\n        } finally {";
$runAllReplacement = "            \$this->test11_IsolatedRegressions();\n            \$this->test12_ActualProductionMigrationsOnIsolatedSchema();\n            \$this->test13_CriticalSchemaDefinitionAssertions();\n            \$this->test14_ShiftSeedDataMigrationOnIsolatedFixtures();\n            \$this->test15_AuditIndexHelperSignatures();\n        } finally {";

if (!str_contains($content, $runAllTarget)) {
    die("Could not find runAllTarget in runner\n");
}
$content = str_replace($runAllTarget, $runAllReplacement, $content);

// 2. Add imports / use statements if needed
$useTarget = "use CNM\\Dashboard\\Database\\Exceptions\\MigrationException;";
$useReplacement = "use CNM\\Dashboard\\Database\\Exceptions\\MigrationException;\nuse CNM\\Dashboard\\Database\\Migrations\\AddV5ShareTokenMigration;\nuse CNM\\Dashboard\\Database\\Migrations\\AddPhase6AManualDataEntryMigration;\nuse CNM\\Dashboard\\Database\\Migrations\\ShiftSeedDataMigration;\nuse CNM\\Dashboard\\Database\\Migrations\\AddReviewQueueTablesMigration;\nuse CNM\\Dashboard\\Database\\Migrations\\AddMockAutopsyTablesMigration;";
$content = str_replace($useTarget, $useReplacement, $content);

// 3. Append test methods before class closing brace
$methods = <<<'METHODS'

    public function test12_ActualProductionMigrationsOnIsolatedSchema(): void {
        echo "\n[Test 12: Actual Production Migration Execution on Isolated Schemas]\n";
        global $wpdb;

        $isoPrefix = 'wp_test_iso_' . $this->runId . '_';

        // 1. AddV5ShareTokenMigration (4.0.0)
        $parentStudentTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_parent_student_mappings');
        $wpdb->query("DROP TABLE IF EXISTS `{$parentStudentTable}`");
        $wpdb->query("CREATE TABLE `{$parentStudentTable}` (
            mapping_id bigint unsigned auto_increment primary key,
            student_id bigint unsigned not null,
            parent_id bigint unsigned not null,
            relationship_type varchar(50) not null default 'parent'
        )");
        $wpdb->query("INSERT INTO `{$parentStudentTable}` (student_id, parent_id, relationship_type) VALUES (101, 201, 'father'), (102, 202, 'mother')");

        $origPrefix = $wpdb->prefix;
        $wpdb->prefix = $isoPrefix;

        try {
            $v5Migration = new AddV5ShareTokenMigration($wpdb);

            // Fresh execution
            $v5Migration->up();

            // Verify using SHOW INDEX
            $idxRows = $wpdb->get_results("SHOW INDEX FROM `{$parentStudentTable}` WHERE Key_name = 'uq_share_token'", ARRAY_A);
            $this->assert(
                !empty($idxRows),
                '12.1a AddV5ShareTokenMigration up() created uq_share_token index on isolated table'
            );
            $this->assert(
                !empty($idxRows) && (int)$idxRows[0]['Non_unique'] === 0,
                '12.1b uq_share_token has Non_unique=0 (strictly UNIQUE)',
                $idxRows ? "Non_unique: {$idxRows[0]['Non_unique']}" : ''
            );
            $this->assert(
                !empty($idxRows) && $idxRows[0]['Column_name'] === 'share_token',
                '12.1c uq_share_token indexes column `share_token`',
                $idxRows ? "Column_name: {$idxRows[0]['Column_name']}" : ''
            );

            // Verify backfilled tokens
            $tokens = $wpdb->get_results("SELECT mapping_id, share_token FROM `{$parentStudentTable}`", ARRAY_A);
            $this->assert(
                count($tokens) === 2 && !empty($tokens[0]['share_token']) && !empty($tokens[1]['share_token']),
                '12.1d share_token values backfilled for existing rows'
            );
            $this->assert(
                $tokens[0]['share_token'] !== $tokens[1]['share_token'] && strlen($tokens[0]['share_token']) === 48,
                '12.1e Generated tokens are distinct 48-char random hex values'
            );

            // Verify postconditions pass
            $postPassed = false;
            try {
                $v5Migration->assertPostconditions();
                $postPassed = true;
            } catch (Throwable $e) {
                $postPassed = false;
            }
            $this->assert($postPassed, '12.1f AddV5ShareTokenMigration postconditions verified on isolated table');

            // Retry after partial completion
            $v5Migration->up();
            $retryIdx = $wpdb->get_results("SHOW INDEX FROM `{$parentStudentTable}` WHERE Key_name = 'uq_share_token'", ARRAY_A);
            $this->assert(
                !empty($retryIdx) && (int)$retryIdx[0]['Non_unique'] === 0,
                '12.1g Safe retry: second up() invocation completed idempotently without duplicate key error'
            );
        } finally {
            $wpdb->prefix = $origPrefix;
        }

        // 2. AddPhase6AManualDataEntryMigration (5.0.0)
        $scoresTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_test_scores');
        $focusTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_focus_sessions');
        $dumpsTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_brain_dump_logs');
        $rewireTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_rewire_logs');
        $riseTable = $this->trackTable('test_iso_' . $this->runId . '_cnm_rise_logs');

        $wpdb->query("DROP TABLE IF EXISTS `{$scoresTable}`, `{$focusTable}`, `{$dumpsTable}`, `{$rewireTable}`, `{$riseTable}`");
        $wpdb->query("CREATE TABLE `{$scoresTable}` (
            score_id int auto_increment primary key,
            student_id bigint not null,
            marks decimal(5,2) null
        )");
        $wpdb->query("CREATE TABLE `{$focusTable}` (
            session_id int auto_increment primary key,
            student_id bigint not null
        )");
        $wpdb->query("CREATE TABLE `{$dumpsTable}` (
            log_id int auto_increment primary key,
            student_id bigint not null
        )");

        $wpdb->prefix = $isoPrefix;
        try {
            $p6Migration = new AddPhase6AManualDataEntryMigration($wpdb);

            // Fresh execution
            $p6Migration->up();

            // Verify using SHOW INDEX
            $scoreIdx = $wpdb->get_results("SHOW INDEX FROM `{$scoresTable}` WHERE Key_name = 'idx_is_manual'", ARRAY_A);
            $this->assert(
                !empty($scoreIdx),
                '12.2a AddPhase6AManualDataEntryMigration up() created idx_is_manual index on test scores table'
            );
            $this->assert(
                !empty($scoreIdx) && (int)$scoreIdx[0]['Non_unique'] === 1,
                '12.2b idx_is_manual has Non_unique=1 (standard INDEX)',
                $scoreIdx ? "Non_unique: {$scoreIdx[0]['Non_unique']}" : ''
            );
            $this->assert(
                !empty($scoreIdx) && $scoreIdx[0]['Column_name'] === 'is_manual',
                '12.2c idx_is_manual indexes column `is_manual`',
                $scoreIdx ? "Column_name: {$scoreIdx[0]['Column_name']}" : ''
            );

            // Verify created tables
            $this->assert(
                $wpdb->get_var("SHOW TABLES LIKE '{$rewireTable}'") === $rewireTable,
                '12.2d cnm_rewire_logs created successfully by executeDelta'
            );
            $this->assert(
                $wpdb->get_var("SHOW TABLES LIKE '{$riseTable}'") === $riseTable,
                '12.2e cnm_rise_logs created successfully by executeDelta'
            );

            // Verify postconditions
            $p6PostPassed = false;
            try {
                $p6Migration->assertPostconditions();
                $p6PostPassed = true;
            } catch (Throwable $e) {
                $p6PostPassed = false;
            }
            $this->assert($p6PostPassed, '12.2f AddPhase6AManualDataEntryMigration postconditions verified on isolated schema');

            // Retry after partial completion
            $p6Migration->up();
            $retryScoreIdx = $wpdb->get_results("SHOW INDEX FROM `{$scoresTable}` WHERE Key_name = 'idx_is_manual'", ARRAY_A);
            $this->assert(
                !empty($retryScoreIdx) && (int)$retryScoreIdx[0]['Non_unique'] === 1,
                '12.2g Safe retry: second up() invocation completed idempotently without duplicate column or key error'
            );
        } finally {
            $wpdb->prefix = $origPrefix;
        }
    }

    public function test13_CriticalSchemaDefinitionAssertions(): void {
        echo "\n[Test 13: Critical Production Schema Definition Assertions]\n";
        global $wpdb;

        $inspector = new SchemaInspector($wpdb);

        // 1. Review Queue Item uniqueness constraint failure
        $tblItemBad = $this->trackTable('test_f8_rq_item_nonunique');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblItemBad}`");
        $wpdb->query("CREATE TABLE `{$tblItemBad}` (
            id bigint unsigned auto_increment primary key,
            item_uid varchar(64) not null,
            KEY uq_item_uid (item_uid)
        )");
        $itemCaught = null;
        try {
            $inspector->assertIndexDefinition($tblItemBad, 'uq_item_uid', [
                'unique' => true,
                'columns' => ['item_uid']
            ]);
        } catch (MigrationPostconditionException $e) {
            $itemCaught = $e;
        }
        $this->assert(
            $itemCaught instanceof MigrationPostconditionException,
            '13.1 Non-unique uq_item_uid index on review items fails postcondition verification',
            $itemCaught ? $itemCaught->getMessage() : ''
        );

        // 2. Review Queue Submission uniqueness constraint failure
        $tblSubBad = $this->trackTable('test_f8_rq_sub_wrongcol');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblSubBad}`");
        $wpdb->query("CREATE TABLE `{$tblSubBad}` (
            id bigint unsigned auto_increment primary key,
            submission_id varchar(64) not null,
            student_id bigint unsigned not null,
            UNIQUE KEY uq_submission_id (student_id)
        )");
        $subCaught = null;
        try {
            $inspector->assertIndexDefinition($tblSubBad, 'uq_submission_id', [
                'unique' => true,
                'columns' => ['submission_id']
            ]);
        } catch (MigrationPostconditionException $e) {
            $subCaught = $e;
        }
        $this->assert(
            $subCaught instanceof MigrationPostconditionException,
            '13.2 Wrong-column uq_submission_id index on review history fails postcondition verification',
            $subCaught ? $subCaught->getMessage() : ''
        );

        // 3. Review Queue required write column definition failure
        $tblColBad = $this->trackTable('test_f8_rq_interval_bad');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblColBad}`");
        $wpdb->query("CREATE TABLE `{$tblColBad}` (
            id bigint unsigned auto_increment primary key,
            interval_index varchar(32) null
        )");
        $rqColCaught = null;
        try {
            $inspector->assertColumnDefinition($tblColBad, 'interval_index', [
                'type' => 'int',
                'nullable' => false,
                'default' => '0'
            ]);
        } catch (MigrationPostconditionException $e) {
            $rqColCaught = $e;
        }
        $this->assert(
            $rqColCaught instanceof MigrationPostconditionException,
            '13.3 Incompatible interval_index column definition on review items fails verification',
            $rqColCaught ? $rqColCaught->getMessage() : ''
        );

        // 4. Mock Autopsy autopsy_uid uniqueness constraint failure
        $tblAutoBad = $this->trackTable('test_f8_ma_uid_nonunique');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblAutoBad}`");
        $wpdb->query("CREATE TABLE `{$tblAutoBad}` (
            id bigint unsigned auto_increment primary key,
            autopsy_uid varchar(64) not null,
            KEY uq_autopsy_uid (autopsy_uid)
        )");
        $autoCaught = null;
        try {
            $inspector->assertIndexDefinition($tblAutoBad, 'uq_autopsy_uid', [
                'unique' => true,
                'columns' => ['autopsy_uid']
            ]);
        } catch (MigrationPostconditionException $e) {
            $autoCaught = $e;
        }
        $this->assert(
            $autoCaught instanceof MigrationPostconditionException,
            '13.4 Non-unique uq_autopsy_uid index on mock autopsies fails postcondition verification',
            $autoCaught ? $autoCaught->getMessage() : ''
        );

        // 5. Mock Autopsy composite student_score uniqueness failure
        $tblScoreBad = $this->trackTable('test_f8_ma_score_wrongcols');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblScoreBad}`");
        $wpdb->query("CREATE TABLE `{$tblScoreBad}` (
            id bigint unsigned auto_increment primary key,
            student_id bigint unsigned not null,
            score_id int not null,
            UNIQUE KEY uq_student_score (student_id)
        )");
        $scoreCaught = null;
        try {
            $inspector->assertIndexDefinition($tblScoreBad, 'uq_student_score', [
                'unique' => true,
                'columns' => ['student_id', 'score_id']
            ]);
        } catch (MigrationPostconditionException $e) {
            $scoreCaught = $e;
        }
        $this->assert(
            $scoreCaught instanceof MigrationPostconditionException,
            '13.5 Truncated columns on uq_student_score index fails postcondition verification',
            $scoreCaught ? $scoreCaught->getMessage() : ''
        );

        // 6. Mock Autopsy write column definition failure
        $tblOutBad = $this->trackTable('test_f8_ma_outcome_bad');
        $wpdb->query("DROP TABLE IF EXISTS `{$tblOutBad}`");
        $wpdb->query("CREATE TABLE `{$tblOutBad}` (
            id bigint unsigned auto_increment primary key,
            outcome varchar(10) null default 'incorrect'
        )");
        $outCaught = null;
        try {
            $inspector->assertColumnDefinition($tblOutBad, 'outcome', [
                'type' => 'varchar(32)',
                'nullable' => false,
                'default' => 'incorrect'
            ]);
        } catch (MigrationPostconditionException $e) {
            $outCaught = $e;
        }
        $this->assert(
            $outCaught instanceof MigrationPostconditionException,
            '13.6 Incompatible outcome column definition on mock autopsy items fails verification',
            $outCaught ? $outCaught->getMessage() : ''
        );
    }

    public function test14_ShiftSeedDataMigrationOnIsolatedFixtures(): void {
        echo "\n[Test 14: ShiftSeedDataMigration Meaningful Data Verification & Safe Retry]\n";
        global $wpdb;

        $shiftPrefix = 'wp_test_shift_' . $this->runId . '_';

        $tblScores = $this->trackTable('test_shift_' . $this->runId . '_cnm_test_scores');
        $tblFocus = $this->trackTable('test_shift_' . $this->runId . '_cnm_focus_sessions');
        $tblMissions = $this->trackTable('test_shift_' . $this->runId . '_cnm_daily_missions');

        $wpdb->query("DROP TABLE IF EXISTS `{$tblScores}`, `{$tblFocus}`, `{$tblMissions}`");
        $wpdb->query("CREATE TABLE `{$tblScores}` (score_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblFocus}` (session_id int auto_increment primary key, student_id bigint not null)");
        $wpdb->query("CREATE TABLE `{$tblMissions}` (mission_id int auto_increment primary key, student_id bigint not null)");

        // Insert unshifted seed records: student_id = 10, student_id = 20 (< 1000)
        $wpdb->query("INSERT INTO `{$tblScores}` (student_id) VALUES (10), (20)");
        $wpdb->query("INSERT INTO `{$tblFocus}` (student_id) VALUES (10), (20)");
        $wpdb->query("INSERT INTO `{$tblMissions}` (student_id) VALUES (10), (20)");

        $origPrefix = $wpdb->prefix;
        $wpdb->prefix = $shiftPrefix;

        try {
            $shiftMigration = new ShiftSeedDataMigration($wpdb);

            // 1. Postcondition assertion BEFORE up() MUST fail because no records exist in 999000-999999
            $preCaught = null;
            try {
                $shiftMigration->assertPostconditions();
            } catch (MigrationPostconditionException $e) {
                $preCaught = $e;
            }
            $this->assert(
                $preCaught instanceof MigrationPostconditionException,
                '14.1 Unshifted data fails meaningful data postcondition (empty 999000-999999 partition)',
                $preCaught ? $preCaught->getMessage() : 'Superficial check falsely passed!'
            );

            // 2. Run up() on isolated schema
            $shiftMigration->up();

            // Verify data shift
            $scoresShifted = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tblScores}` WHERE student_id >= 999000 AND student_id < 1000000");
            $scoresUnshifted = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tblScores}` WHERE student_id < 1000");
            $this->assert(
                $scoresShifted === 2 && $scoresUnshifted === 0,
                '14.2 Isolated test scores successfully shifted to target partition (2 shifted, 0 remaining < 1000)'
            );

            $focusShifted = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tblFocus}` WHERE student_id >= 999000 AND student_id < 1000000");
            $this->assert(
                $focusShifted === 2,
                '14.3 Isolated focus sessions successfully shifted to target partition'
            );

            $missionsShifted = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$tblMissions}` WHERE student_id >= 999000 AND student_id < 1000000");
            $this->assert(
                $missionsShifted === 2,
                '14.4 Isolated daily missions successfully shifted to target partition'
            );

            // 3. Postcondition assertion AFTER up() MUST pass
            $postPassed = false;
            try {
                $shiftMigration->assertPostconditions();
                $postPassed = true;
            } catch (Throwable $e) {
                $postPassed = false;
            }
            $this->assert(
                $postPassed,
                '14.5 Data postcondition verified: all core target tables have confirmed shifted records in partition'
            );

            // 4. Safe retry / partial-execution test:
            // Simulate an interrupted state: insert a fresh unshifted student_id = 30 only into cnm_daily_missions
            $wpdb->query("INSERT INTO `{$tblMissions}` (student_id) VALUES (30)");

            // Re-run up()
            $shiftMigration->up();

            // Assert already-shifted records were NOT double-shifted
            $scoresIds = $wpdb->get_col("SELECT student_id FROM `{$tblScores}` ORDER BY student_id ASC");
            $this->assert(
                $scoresIds === ['999010', '999020'],
                '14.6 Safe retry: existing shifted records (999010, 999020) were not double-shifted on retry',
                'Found IDs: ' . implode(', ', $scoresIds)
            );

            // Assert newly added student_id = 30 was shifted to 999030
            $missionIds = $wpdb->get_col("SELECT student_id FROM `{$tblMissions}` ORDER BY student_id ASC");
            $this->assert(
                in_array('999030', $missionIds, true) && count($missionIds) === 3,
                '14.7 Safe retry: partially remaining unshifted record was safely shifted to 999030',
                'Found IDs: ' . implode(', ', $missionIds)
            );

            // Verify postconditions pass after retry
            $retryPassed = false;
            try {
                $shiftMigration->assertPostconditions();
                $retryPassed = true;
            } catch (Throwable $e) {
                $retryPassed = false;
            }
            $this->assert($retryPassed, '14.8 Data postcondition verified after partial execution retry');
        } finally {
            $wpdb->prefix = $origPrefix;
        }
    }

    public function test15_AuditIndexHelperSignatures(): void {
        echo "\n[Test 15: Index Helper Signature Audit & Parameter Verification]\n";

        // Audit AddV5ShareTokenMigration.php
        $v5File = CNM_DASHBOARD_PLUGIN_DIR . 'app/Database/Migrations/AddV5ShareTokenMigration.php';
        $v5Content = file_get_contents($v5File);
        $v5Matches = [];
        preg_match('/addIndexIfNotExists\s*\((.*?)\);/s', $v5Content, $v5Matches);
        $v5Args = isset($v5Matches[1]) ? array_map('trim', explode(',', $v5Matches[1])) : [];
        $this->assert(
            count($v5Args) === 4,
            '15.1 AddV5ShareTokenMigration calls addIndexIfNotExists with exactly 4 parameters'
        );
        $this->assert(
            isset($v5Args[2]) && trim($v5Args[2], "'\" ") === 'UNIQUE',
            '15.2 AddV5ShareTokenMigration passes indexType "UNIQUE" as 3rd argument',
            $v5Args[2] ?? ''
        );
        $this->assert(
            isset($v5Args[3]) && trim($v5Args[3], "'\" ") === 'share_token',
            '15.3 AddV5ShareTokenMigration passes columns "share_token" as 4th argument',
            $v5Args[3] ?? ''
        );

        // Audit AddPhase6AManualDataEntryMigration.php
        $p6File = CNM_DASHBOARD_PLUGIN_DIR . 'app/Database/Migrations/AddPhase6AManualDataEntryMigration.php';
        $p6Content = file_get_contents($p6File);
        $p6Matches = [];
        preg_match('/addIndexIfNotExists\s*\((.*?)\);/s', $p6Content, $p6Matches);
        $p6Args = isset($p6Matches[1]) ? array_map('trim', explode(',', $p6Matches[1])) : [];
        $this->assert(
            count($p6Args) === 4,
            '15.4 AddPhase6AManualDataEntryMigration calls addIndexIfNotExists with exactly 4 parameters'
        );
        $this->assert(
            isset($p6Args[2]) && trim($p6Args[2], "'\" ") === 'INDEX',
            '15.5 AddPhase6AManualDataEntryMigration passes indexType "INDEX" as 3rd argument',
            $p6Args[2] ?? ''
        );
        $this->assert(
            isset($p6Args[3]) && trim($p6Args[3], "'\" ") === 'is_manual',
            '15.6 AddPhase6AManualDataEntryMigration passes columns "is_manual" as 4th argument',
            $p6Args[3] ?? ''
        );

        // Test AbstractMigration helper logic directly
        global $wpdb;
        $testTbl = $this->trackTable('test_f8_idx_sig_check');
        $wpdb->query("DROP TABLE IF EXISTS `{$testTbl}`");
        $wpdb->query("CREATE TABLE `{$testTbl}` (id bigint unsigned auto_increment primary key, col_a varchar(50) null, col_b int not null)");

        $dummyMig = new class($wpdb) extends AbstractMigration {
            public function getVersion(): string { return '9.9.9'; }
            public function up(): void {}
            public function down(): void {}
            public function assertPostconditions(): void {}
        };

        // Add UNIQUE index with bare column
        $dummyMig->addIndexIfNotExists($testTbl, 'uq_col_a', 'UNIQUE', 'col_a');
        $idxA = $wpdb->get_results("SHOW INDEX FROM `{$testTbl}` WHERE Key_name = 'uq_col_a'", ARRAY_A);
        $this->assert(
            !empty($idxA) && (int)$idxA[0]['Non_unique'] === 0 && $idxA[0]['Column_name'] === 'col_a',
            '15.7 addIndexIfNotExists produces UNIQUE index for type="UNIQUE" with column="col_a"'
        );

        // Add regular INDEX with bare column
        $dummyMig->addIndexIfNotExists($testTbl, 'idx_col_b', 'INDEX', 'col_b');
        $idxB = $wpdb->get_results("SHOW INDEX FROM `{$testTbl}` WHERE Key_name = 'idx_col_b'", ARRAY_A);
        $this->assert(
            !empty($idxB) && (int)$idxB[0]['Non_unique'] === 1 && $idxB[0]['Column_name'] === 'col_b',
            '15.8 addIndexIfNotExists produces non-unique INDEX for type="INDEX" with column="col_b"'
        );

        // Re-adding existing index returns false safely (no-op)
        $reAddA = $dummyMig->addIndexIfNotExists($testTbl, 'uq_col_a', 'UNIQUE', 'col_a');
        $this->assert(
            $reAddA === false,
            '15.9 addIndexIfNotExists returns false on existing index (safe idempotent no-op)'
        );
    }
}
METHODS;

$closingBraceTarget = "\n}\n\n// Execute the test suite";
if (!str_contains($content, $closingBraceTarget)) {
    die("Could not find closingBraceTarget\n");
}
$content = str_replace($closingBraceTarget, $methods . "\n\n// Execute the test suite", $content);

file_put_contents($runnerPath, $content);
echo "Updated $runnerPath successfully!\n";
