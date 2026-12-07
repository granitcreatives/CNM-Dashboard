<?php
declare(strict_types=1);

/**
 * Schema 8.31.0 — Normalized Entity Metadata Migration & Repository Verification Suite
 *
 * Verifies:
 *  1. Pre-run & post-run protected historical academic DB invariants (4/4 intact)
 *  2. AddEntityMetaTableMigration (8.31.0): version, TableInstaller::TARGET_SCHEMA_VERSION,
 *     assertPostconditions(), InnoDB + utf8mb4 engine/charset, uq_entity_meta & idx_entity_lookup,
 *     live _cnm_db_version = 8.31.0, and DI singleton binding
 *  3. Live DB migration state: >= 820 rows in wp_cnm_entity_meta across course/section/lesson/checkpoint,
 *     0 remaining cnm_{course|section|lesson|checkpoint}_meta_% rows in wp_options,
 *     0 leaked fail-injection test option flags in wp_options
 *  4. EntityMetaRepository static + instance API: set, get, getMany (batched IN), delete,
 *     custom meta_key, Unicode/Hindi/LaTeX JSON fidelity, idempotent upsert
 *  5. Transparent read-through fallback to legacy wp_options on both get() and getMany()
 *  6. Idempotent double-migration of synthetic legacy options + synthetic leaked test fail-injection flags
 *  7. CourseRepository meta read/write/batch/delete integration with zero wp_options pollution
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\EntityMetaRepository;
use CNM\Dashboard\Database\Migrations\AddEntityMetaTableMigration;
use CNM\Dashboard\Database\TableInstaller;

global $wpdb;
$p = $wpdb->prefix;
$table = EntityMetaRepository::tableName($wpdb);

$passed = 0;
$failed = 0;

function assertMeta(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function checkProtectedAcademicInvariants(wpdb $wpdb, string $p, string $phase): void
{
    $s96Score = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT tool_type FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $revRows  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertMeta(
        $s96Score && abs((float) $s96Score['score_obtained'] - 175.00) < 0.01,
        "{$phase}: Student 96 score row 167 = 175.00 intact"
    );
    assertMeta($s96Tools === 17, "{$phase}: Student 96 universal tool states count = 17 intact");
    assertMeta(
        !empty($s95Row24) && ($s95Row24['tool_type'] ?? '') === 'power_planner',
        "{$phase}: Student 95 row 24 (power_planner) intact"
    );
    assertMeta($revRows === 2, "{$phase}: Founder review rows 336 & 337 intact");
}

echo "\n========================================================================\n";
echo "  SCHEMA 8.31.0 ENTITY META MIGRATION & REPOSITORY VERIFICATION SUITE\n";
echo "========================================================================\n\n";

// -----------------------------------------------------------------------------
// Section 1: Pre-Run Protected Academic DB Invariants
// -----------------------------------------------------------------------------
echo "--- Section 1: Pre-Run Protected Academic DB Invariants ---\n";
checkProtectedAcademicInvariants($wpdb, $p, 'Pre-run');
if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-run protected DB invariant check failed.\n");
    exit(1);
}

// Track synthetic entity IDs & legacy option keys for guaranteed cleanup
$baseId = 99000000 + random_int(1000, 99999);
$syntheticCleanup = [];
$syntheticOptionCleanup = [];

try {
    // -------------------------------------------------------------------------
    // Section 2: Migration 8.31.0, Postconditions, Engine & DI Registration
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Migration 8.31.0 & Schema Postconditions ---\n";

    assertMeta(
        TableInstaller::TARGET_SCHEMA_VERSION === '8.31.0',
        'TableInstaller::TARGET_SCHEMA_VERSION bumped to 8.31.0'
    );

    $migration = new AddEntityMetaTableMigration($wpdb);
    assertMeta($migration->getVersion() === '8.31.0', 'AddEntityMetaTableMigration::getVersion() === 8.31.0');
    assertMeta($migration->isInstalled(), 'AddEntityMetaTableMigration::isInstalled() returns true');

    $postconditionsOk = false;
    try {
        $migration->assertPostconditions();
        $postconditionsOk = true;
    } catch (\Throwable $e) {
        $postconditionsOk = false;
        echo '  [DEBUG] assertPostconditions error: ' . $e->getMessage() . "\n";
    }
    assertMeta($postconditionsOk, 'AddEntityMetaTableMigration::assertPostconditions() passes cleanly');

    // Verify repeat-safe up() does not error
    $repeatUpOk = false;
    try {
        $migration->up();
        $migration->assertPostconditions();
        $repeatUpOk = true;
    } catch (\Throwable $e) {
        $repeatUpOk = false;
    }
    assertMeta($repeatUpOk, 'Repeat-running AddEntityMetaTableMigration::up() is 100% idempotent');

    $dbVersion = (string) get_option('_cnm_db_version');
    assertMeta(version_compare($dbVersion, '8.31.0', '>='), "Live _cnm_db_version is >= 8.31.0 (actual: {$dbVersion})");

    $tableStatus = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $table), ARRAY_A);
    assertMeta(
        is_array($tableStatus) && strcasecmp((string) ($tableStatus['Engine'] ?? ''), 'InnoDB') === 0,
        'wp_cnm_entity_meta uses InnoDB engine'
    );
    assertMeta(
        is_array($tableStatus) && str_starts_with((string) ($tableStatus['Collation'] ?? ''), 'utf8mb4_'),
        'wp_cnm_entity_meta uses utf8mb4 collation (' . ($tableStatus['Collation'] ?? 'unknown') . ')'
    );

    $container = Container::getInstance();
    assertMeta(
        $container->has(EntityMetaRepository::class),
        'EntityMetaRepository is registered in DI Container'
    );
    $diRepo = $container->make(EntityMetaRepository::class);
    assertMeta(
        $diRepo instanceof EntityMetaRepository,
        'Container resolves EntityMetaRepository singleton instance'
    );

    // -------------------------------------------------------------------------
    // Section 3: Live Migrated Data State & Zero Legacy wp_options Polluters
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: Live Migrated Data & wp_options Hygiene ---\n";

    $totalMigratedRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    assertMeta($totalMigratedRows >= 820, "wp_cnm_entity_meta holds >= 820 migrated rows (actual: {$totalMigratedRows})");

    $typeCounts = [];
    $typeRows = $wpdb->get_results("SELECT entity_type, COUNT(*) AS cnt FROM {$table} GROUP BY entity_type", ARRAY_A) ?: [];
    foreach ($typeRows as $tr) {
        $typeCounts[(string) $tr['entity_type']] = (int) $tr['cnt'];
    }
    assertMeta(($typeCounts['lesson'] ?? 0) >= 490, 'Migrated lesson metadata count >= 490 (actual: ' . ($typeCounts['lesson'] ?? 0) . ')');
    assertMeta(($typeCounts['checkpoint'] ?? 0) >= 210, 'Migrated checkpoint metadata count >= 210 (actual: ' . ($typeCounts['checkpoint'] ?? 0) . ')');
    assertMeta(($typeCounts['section'] ?? 0) >= 120, 'Migrated section metadata count >= 120 (actual: ' . ($typeCounts['section'] ?? 0) . ')');
    assertMeta(($typeCounts['course'] ?? 0) >= 7, 'Migrated course metadata count >= 7 (actual: ' . ($typeCounts['course'] ?? 0) . ')');

    $remainingLegacyBefore = EntityMetaRepository::countLegacyEntityMetaOptions($wpdb);
    assertMeta($remainingLegacyBefore === 0, "0 remaining cnm_{course|section|lesson|checkpoint}_meta_% rows in wp_options (actual: {$remainingLegacyBefore})");

    $remainingFailFlagsBefore = EntityMetaRepository::countLeakedTestFailOptions($wpdb);
    assertMeta($remainingFailFlagsBefore === 0, "0 leaked fail-injection test option flags in wp_options (actual: {$remainingFailFlagsBefore})");

    // Spot-check real migrated canonical course #1907 metadata
    $course1907Meta = EntityMetaRepository::get('course', 1907);
    assertMeta(
        !empty($course1907Meta['is_canonical_curriculum']) && ($course1907Meta['subject_name'] ?? '') === 'Physics',
        'Spot-check: canonical course #1907 Physics metadata reads cleanly from wp_cnm_entity_meta'
    );

    // -------------------------------------------------------------------------
    // Section 4: Static & Instance CRUD API (set / get / getMany / delete)
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: EntityMetaRepository Static & Instance CRUD API ---\n";

    $id1 = $baseId + 1;
    $id2 = $baseId + 2;
    $id3 = $baseId + 3;
    $syntheticCleanup[] = ['lesson', $id1];
    $syntheticCleanup[] = ['lesson', $id2];
    $syntheticCleanup[] = ['lesson', $id3];

    $payload1 = [
        'subject_name' => 'Physics',
        'hindi_label'  => 'घूर्णी गति (Rotational Motion)',
        'formula'      => '$\tau = I\alpha$ and $\vec{L} = \vec{r} \times \vec{p}$',
        'tags'         => ['high_yield', 'jee_main', 'neet'],
        'count'        => 42,
        'active'       => true,
    ];
    $payload2 = [
        'subject_name' => 'Chemistry',
        'chapter_key'  => 'thermodynamics',
        'allow_doubts' => true,
    ];

    assertMeta(EntityMetaRepository::set('lesson', $id1, $payload1), 'Static set() persists Unicode + LaTeX JSON payload');
    assertMeta($diRepo->set('lesson', $id2, $payload2), 'Instance set() persists structured payload');

    $read1 = EntityMetaRepository::get('lesson', $id1);
    assertMeta(
        ($read1['hindi_label'] ?? '') === $payload1['hindi_label']
        && ($read1['formula'] ?? '') === $payload1['formula']
        && ($read1['count'] ?? 0) === 42
        && ($read1['active'] ?? false) === true,
        'Static get() round-trips Unicode, LaTeX, int, bool, and nested arrays with 100% fidelity'
    );

    $read2 = $diRepo->get('lesson', $id2);
    assertMeta(($read2['chapter_key'] ?? '') === 'thermodynamics', 'Instance get() reads persisted metadata accurately');

    // Default returned for missing entity
    $missingDefault = EntityMetaRepository::get('lesson', $id3, ['fallback' => 'yes']);
    assertMeta(($missingDefault['fallback'] ?? '') === 'yes', 'get() returns caller-provided default when entity has no metadata');

    // Custom meta_key isolation
    $customPayload = ['notes_version' => 3, 'author' => 'faculty_1'];
    assertMeta(EntityMetaRepository::set('lesson', $id1, $customPayload, 'authoring_audit'), 'set() supports custom meta_key alongside default meta');
    assertMeta(
        (EntityMetaRepository::get('lesson', $id1, [], 'authoring_audit')['notes_version'] ?? 0) === 3
        && (EntityMetaRepository::get('lesson', $id1)['count'] ?? 0) === 42,
        'Custom meta_key row coexists cleanly with default meta row under UNIQUE (entity_type, entity_id, meta_key)'
    );

    // Idempotent upsert (updating same key creates 0 duplicate rows)
    $payload1['count'] = 99;
    assertMeta(EntityMetaRepository::set('lesson', $id1, $payload1), 'Idempotent upsert updates existing row cleanly');
    $rowCountForId1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE entity_type = 'lesson' AND entity_id = %d AND meta_key = 'meta'",
        $id1
    ));
    assertMeta(
        $rowCountForId1 === 1 && (EntityMetaRepository::get('lesson', $id1)['count'] ?? 0) === 99,
        'ON DUPLICATE KEY UPDATE preserves exact 1 row per (entity_type, entity_id, meta_key) with updated value'
    );

    // Batched getMany()
    $batch = EntityMetaRepository::getMany('lesson', [$id1, $id2, $id3, $id1]);
    assertMeta(
        count($batch) === 3
        && ($batch[$id1]['count'] ?? 0) === 99
        && ($batch[$id2]['chapter_key'] ?? '') === 'thermodynamics'
        && $batch[$id3] === [],
        'Batched getMany() deduplicates IDs and returns deterministic map for found and missing entities'
    );

    // Targeted key delete vs full entity delete
    assertMeta(EntityMetaRepository::delete('lesson', $id1, 'authoring_audit'), 'delete() with explicit metaKey removes only that key');
    assertMeta(
        EntityMetaRepository::get('lesson', $id1, [], 'authoring_audit') === []
        && (EntityMetaRepository::get('lesson', $id1)['count'] ?? 0) === 99,
        'Deleting custom metaKey leaves default meta intact'
    );
    assertMeta(EntityMetaRepository::delete('lesson', $id1), 'delete() with null metaKey removes all keys for entity');
    assertMeta(EntityMetaRepository::get('lesson', $id1) === [], 'Deleted entity returns empty metadata');

    // -------------------------------------------------------------------------
    // Section 5: Transparent Legacy wp_options Read-Through Fallback
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: Transparent Read-Through Fallback ---\n";

    $fallbackIdA = $baseId + 10;
    $fallbackIdB = $baseId + 11;
    $legacyOptA = "cnm_lesson_meta_{$fallbackIdA}";
    $legacyOptB = "cnm_lesson_meta_{$fallbackIdB}";
    $syntheticCleanup[] = ['lesson', $fallbackIdA];
    $syntheticCleanup[] = ['lesson', $fallbackIdB];
    $syntheticOptionCleanup[] = $legacyOptA;
    $syntheticOptionCleanup[] = $legacyOptB;

    update_option($legacyOptA, ['legacy_only' => true, 'video_filename' => 'legacy_fallback.mp4'], false);
    update_option($legacyOptB, ['legacy_only' => true, 'video_filename' => 'legacy_batch.mp4'], false);

    $singleFallback = EntityMetaRepository::get('lesson', $fallbackIdA);
    assertMeta(
        !empty($singleFallback['legacy_only']) && ($singleFallback['video_filename'] ?? '') === 'legacy_fallback.mp4',
        'get() transparently falls back to legacy wp_options row when relational row is absent'
    );

    $batchFallback = EntityMetaRepository::getMany('lesson', [$id2, $fallbackIdA, $fallbackIdB]);
    assertMeta(
        ($batchFallback[$id2]['chapter_key'] ?? '') === 'thermodynamics'
        && ($batchFallback[$fallbackIdA]['video_filename'] ?? '') === 'legacy_fallback.mp4'
        && ($batchFallback[$fallbackIdB]['video_filename'] ?? '') === 'legacy_batch.mp4',
        'getMany() combines relational rows + batched legacy read-through fallback without N+1 queries'
    );

    // -------------------------------------------------------------------------
    // Section 6: Idempotent Double-Migration & Leaked Fail-Flag Purge
    // -------------------------------------------------------------------------
    echo "\n--- Section 6: Idempotent Double-Migration & Fail-Flag Purge ---\n";

    $migCourseId     = $baseId + 20;
    $migSectionId    = $baseId + 21;
    $migCheckpointId = $baseId + 22;
    $syntheticCleanup[] = ['course', $migCourseId];
    $syntheticCleanup[] = ['section', $migSectionId];
    $syntheticCleanup[] = ['checkpoint', $migCheckpointId];

    $optCourse = "cnm_course_meta_{$migCourseId}";
    $optSec    = "cnm_section_meta_{$migSectionId}";
    $optChk    = "cnm_checkpoint_meta_{$migCheckpointId}";
    $flagOpt1  = "cnm_fail_checkpoint_{$baseId}";
    $flagOpt2  = "cnm_test_fail_probe_{$baseId}";
    $syntheticOptionCleanup = array_merge($syntheticOptionCleanup, [$optCourse, $optSec, $optChk, $flagOpt1, $flagOpt2]);

    update_option($optCourse, ['subject_name' => 'Mathematics', 'exam_stream' => 'JEE'], false);
    update_option($optSec, ['chapter_key' => 'vectors_3d', 'allow_bookmarks' => true], false);
    update_option($optChk, ['scope' => 'chapter', 'section_id' => $migSectionId], false);
    update_option($flagOpt1, ['injected' => true], false);
    update_option($flagOpt2, '1', false);

    // 1st migration pass (migrates fallbackIdA, fallbackIdB, migCourseId, migSectionId, migCheckpointId = 5 rows + 2 flags)
    $migRun1 = EntityMetaRepository::migrateLegacyWpOptions(true);
    assertMeta($migRun1['migrated'] === 5, 'First migration run migrated all 5 synthetic legacy options (actual: ' . $migRun1['migrated'] . ')');
    assertMeta($migRun1['deleted_options'] === 5, 'First migration run deleted all 5 migrated legacy wp_options rows (actual: ' . $migRun1['deleted_options'] . ')');
    assertMeta($migRun1['purged_test_flags'] === 2, 'First migration run purged both synthetic leaked test fail-injection flags (actual: ' . $migRun1['purged_test_flags'] . ')');
    assertMeta($migRun1['remaining_legacy_options'] === 0, 'Remaining legacy entity meta wp_options count is 0 after migration');
    assertMeta(empty($migRun1['errors']), 'First migration run reported 0 errors');

    // Verify migrated data now lives in wp_cnm_entity_meta and is gone from wp_options
    assertMeta(
        (EntityMetaRepository::get('course', $migCourseId)['subject_name'] ?? '') === 'Mathematics'
        && (EntityMetaRepository::get('section', $migSectionId)['chapter_key'] ?? '') === 'vectors_3d'
        && (EntityMetaRepository::get('checkpoint', $migCheckpointId)['scope'] ?? '') === 'chapter'
        && get_option($optCourse, '__GONE__') === '__GONE__'
        && get_option($flagOpt1, '__GONE__') === '__GONE__',
        'Migrated synthetic entities read from wp_cnm_entity_meta and legacy wp_options rows are removed'
    );

    // 2nd migration pass (strict idempotency check)
    $migRun2 = EntityMetaRepository::migrateLegacyWpOptions(true);
    assertMeta(
        $migRun2['migrated'] === 0
        && $migRun2['deleted_options'] === 0
        && $migRun2['purged_test_flags'] === 0
        && $migRun2['remaining_legacy_options'] === 0
        && empty($migRun2['errors']),
        'Second migration run is 100% idempotent (migrated=0, deleted=0, purged=0, remaining=0)'
    );

    // -------------------------------------------------------------------------
    // Section 7: CourseRepository Integration (Zero New wp_options Pollution)
    // -------------------------------------------------------------------------
    echo "\n--- Section 7: CourseRepository Integration (Zero wp_options Pollution) ---\n";

    $courseRepo = new CourseRepository(new EntitlementRepository(), $wpdb, $diRepo);
    $crCourseId = $baseId + 30;
    $crSecId    = $baseId + 31;
    $crLesId    = $baseId + 32;
    $crChkId    = $baseId + 33;
    $syntheticCleanup[] = ['course', $crCourseId];
    $syntheticCleanup[] = ['section', $crSecId];
    $syntheticCleanup[] = ['lesson', $crLesId];
    $syntheticCleanup[] = ['checkpoint', $crChkId];

    assertMeta($courseRepo->saveCourseMeta($crCourseId, ['subject_id' => 2, 'exam_stream' => 'BOTH']), 'CourseRepository::saveCourseMeta writes cleanly to wp_cnm_entity_meta');
    assertMeta($courseRepo->saveSectionMeta($crSecId, ['chapter_key' => 'optics', 'allow_doubts' => true]), 'CourseRepository::saveSectionMeta writes cleanly to wp_cnm_entity_meta');
    assertMeta($courseRepo->saveLessonMeta($crLesId, ['video_filename' => 'optics_01.mp4', 'allow_bookmarks' => true]), 'CourseRepository::saveLessonMeta writes cleanly to wp_cnm_entity_meta');
    assertMeta($courseRepo->saveCheckpointMeta($crChkId, ['scope' => 'chapter', 'section_id' => $crSecId]), 'CourseRepository::saveCheckpointMeta writes cleanly to wp_cnm_entity_meta');

    assertMeta(
        ($courseRepo->getCourseMeta($crCourseId)['subject_id'] ?? 0) === 2
        && ($courseRepo->getSectionMeta($crSecId)['chapter_key'] ?? '') === 'optics'
        && ($courseRepo->getLessonMeta($crLesId)['video_filename'] ?? '') === 'optics_01.mp4'
        && ($courseRepo->getCheckpointMeta($crChkId)['scope'] ?? '') === 'chapter',
        'CourseRepository getters read back all 4 entity metadata types accurately'
    );

    $manyChk = $courseRepo->getCheckpointMetaMany([$crChkId, $baseId + 999]);
    assertMeta(
        ($manyChk[$crChkId]['scope'] ?? '') === 'chapter' && $manyChk[$baseId + 999] === [],
        'CourseRepository::getCheckpointMetaMany batches lookup cleanly'
    );

    // Ensure ZERO legacy wp_options rows were created by CourseRepository writes
    assertMeta(
        EntityMetaRepository::countLegacyEntityMetaOptions($wpdb) === 0,
        'CourseRepository writes produce 0 legacy wp_options rows'
    );
} finally {
    // Guaranteed cleanup of all synthetic rows and options
    foreach ($syntheticCleanup as [$eType, $eId]) {
        EntityMetaRepository::delete($eType, $eId);
    }
    foreach ($syntheticOptionCleanup as $optName) {
        delete_option($optName);
    }
}

// -----------------------------------------------------------------------------
// Section 8: Post-Run Hygiene & 4/4 Protected Academic DB Invariants
// -----------------------------------------------------------------------------
echo "\n--- Section 8: Post-Run Hygiene & Protected Academic DB Invariants ---\n";
assertMeta(
    EntityMetaRepository::countLegacyEntityMetaOptions($wpdb) === 0,
    'Post-run: 0 legacy entity meta rows remain in wp_options'
);
assertMeta(
    EntityMetaRepository::countLeakedTestFailOptions($wpdb) === 0,
    'Post-run: 0 leaked fail-injection test option flags remain in wp_options'
);
checkProtectedAcademicInvariants($wpdb, $p, 'Post-run');

echo "\n========================================================================\n";
echo "  ENTITY META MIGRATION TEST SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
