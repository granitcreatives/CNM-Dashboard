<?php
declare(strict_types=1);

/**
 * Phase 2 - 8.12.0 -> 8.13.0 Migration Isolation Verification
 *
 * Deterministically tests the actual 8.12.0 -> 8.13.0 migration on isolated populated
 * fixtures, including incomplete and completed legacy progress records:
 * 1. Preserves original fields during migration, resume positions and completion history.
 * 2. Does not invent watched intervals from legacy fields.
 * 3. Migration rerun safety (idempotent up() execution).
 * 4. Preserves legacy progress separately when new validated coverage begins.
 * 5. Subsequent heartbeat behaviour on incomplete and completed migrated rows.
 */

require_once __DIR__ . '/../../app/public/wp-load.php';
require_once __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/app/Database/AbstractMigration.php';
require_once __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddLectureWatchedCoverageMigration.php';
require_once __DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddLectureProgressProvenanceMigration.php';

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Migrations\AddLectureWatchedCoverageMigration;
use CNM\Dashboard\Database\Migrations\AddLectureProgressProvenanceMigration;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\OutboxWorkerService;

global $wpdb;

$testsTotal = 0;
$testsPassed = 0;
$testsFailed = 0;

function check(bool $cond, string $desc, $extra = null): void {
    global $testsTotal, $testsPassed, $testsFailed;
    $testsTotal++;
    if ($cond) {
        $testsPassed++;
        echo "  [PASS #{$testsTotal}] {$desc}\n";
    } else {
        $testsFailed++;
        echo "  [FAIL #{$testsTotal}] {$desc}\n";
        if ($extra !== null) {
            echo "         Detail: " . (is_string($extra) ? $extra : json_encode($extra)) . "\n";
        }
    }
}

function approx(float $a, float $b, float $eps = 0.05): bool {
    return abs($a - $b) <= $eps;
}

echo "====================================================================\n";
echo "  PHASE 2 - 8.12.0 -> 8.13.0 MIGRATION ISOLATION TEST               \n";
echo "====================================================================\n";

// Invariants check
$rowScore = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
check($rowScore && (float) $rowScore->score_obtained === 175.00, 'Student 96 score row 167 is 175.00 before test');

$origPrefix = $wpdb->prefix;
$suffix = dechex(time()) . '_' . mt_rand(1000, 9999);
$isolatedPrefix = 'cnm_iso_' . $suffix . '_';
$wpdb->set_prefix($isolatedPrefix);
$tableName = $isolatedPrefix . 'cnm_lecture_progress';

$wpdb->query("DROP TABLE IF EXISTS `{$tableName}`");

// 1. Create table matching exact 8.12.0 schema (before 8.13.0 columns existed)
$wpdb->query("CREATE TABLE `{$tableName}` (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    student_id bigint(20) unsigned NOT NULL,
    course_id bigint(20) unsigned NOT NULL,
    lesson_id bigint(20) unsigned NOT NULL,
    last_position_seconds int(11) NOT NULL DEFAULT 0,
    furthest_position_seconds int(11) NOT NULL DEFAULT 0,
    duration_seconds int(11) NOT NULL DEFAULT 0,
    progress_percent decimal(5,2) NOT NULL DEFAULT 0.00,
    is_completed tinyint(1) NOT NULL DEFAULT 0,
    completed_at datetime DEFAULT NULL,
    completion_action_id varchar(100) DEFAULT NULL,
    play_count int(11) NOT NULL DEFAULT 0,
    last_played_at datetime DEFAULT NULL,
    client_telemetry longtext DEFAULT NULL,
    created_at datetime NOT NULL,
    updated_at datetime NOT NULL,
    PRIMARY KEY (id),
    KEY student_id (student_id),
    KEY lesson_id (lesson_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// Verify columns in 8.12.0 table
$colsBefore = $wpdb->get_col("DESCRIBE `{$tableName}`", 0);
check(!in_array('watched_intervals', $colsBefore, true), '8.12.0 isolated table does NOT have watched_intervals');
check(!in_array('watched_seconds', $colsBefore, true), '8.12.0 isolated table does NOT have watched_seconds');
check(!in_array('coverage_session_id', $colsBefore, true), '8.12.0 isolated table does NOT have coverage_session_id');

// 2. Insert populated legacy fixtures
// Fixture 1: Incomplete legacy progress
$wpdb->insert($tableName, [
    'student_id'                => 99981,
    'course_id'                 => 8881,
    'lesson_id'                 => 7771,
    'last_position_seconds'     => 45,
    'furthest_position_seconds' => 45,
    'duration_seconds'          => 120,
    'progress_percent'          => 37.50,
    'is_completed'              => 0,
    'completed_at'              => null,
    'completion_action_id'      => null,
    'play_count'                => 3,
    'last_played_at'            => '2026-10-20 14:00:00',
    'client_telemetry'          => json_encode(['legacy' => 'telemetry_sample']),
    'created_at'                => '2026-10-20 13:00:00',
    'updated_at'                => '2026-10-20 14:00:00',
]);
$incompleteId = $wpdb->insert_id;

// Fixture 2: Completed legacy progress
$wpdb->insert($tableName, [
    'student_id'                => 99982,
    'course_id'                 => 8881,
    'lesson_id'                 => 7772,
    'last_position_seconds'     => 120,
    'furthest_position_seconds' => 120,
    'duration_seconds'          => 120,
    'progress_percent'          => 100.00,
    'is_completed'              => 1,
    'completed_at'              => '2026-10-18 10:30:00',
    'completion_action_id'      => 'comp_legacy_action_99982',
    'play_count'                => 7,
    'last_played_at'            => '2026-10-18 10:30:00',
    'client_telemetry'          => json_encode(['legacy' => 'completed_telemetry']),
    'created_at'                => '2026-10-18 09:00:00',
    'updated_at'                => '2026-10-18 10:30:00',
]);
$completedId = $wpdb->insert_id;

check($incompleteId > 0 && $completedId > 0, 'Populated 8.12.0 fixtures inserted');

// 3. Run 8.13.0 migration on isolated prefix using ACTUAL migration instance
$actualMigration = new AddLectureWatchedCoverageMigration($wpdb);
$actualMigration->up();

// Insert pre-existing 8.13.0 records with ambiguous provenance BEFORE running 8.14.0 migration
// Fixture 3: Completed 8.13.0 record with nonempty watched_intervals and NULL completion_origin
$wpdb->insert($tableName, [
    'student_id'                => 99983,
    'course_id'                 => 8881,
    'lesson_id'                 => 7773,
    'last_position_seconds'     => 120,
    'furthest_position_seconds' => 120,
    'duration_seconds'          => 120,
    'progress_percent'          => 100.00,
    'is_completed'              => 1,
    'completed_at'              => '2026-10-21 15:30:00',
    'completion_action_id'      => 'comp_8130_ambig_action_99983',
    'play_count'                => 4,
    'last_played_at'            => '2026-10-21 15:30:00',
    'client_telemetry'          => json_encode(['telemetry' => '8130_completed']),
    'watched_intervals'         => json_encode([[0.0, 105.0]]),
    'watched_seconds'           => 105.00,
    'created_at'                => '2026-10-21 14:00:00',
    'updated_at'                => '2026-10-21 15:30:00',
]);
$ambigCompletedId = $wpdb->insert_id;

// Fixture 4: Incomplete 8.13.0 record whose historical baseline cannot be recovered
$wpdb->insert($tableName, [
    'student_id'                => 99984,
    'course_id'                 => 8881,
    'lesson_id'                 => 7774,
    'last_position_seconds'     => 45,
    'furthest_position_seconds' => 60,
    'duration_seconds'          => 120,
    'progress_percent'          => 50.00,
    'is_completed'              => 0,
    'completed_at'              => null,
    'completion_action_id'      => null,
    'play_count'                => 2,
    'last_played_at'            => '2026-10-21 16:00:00',
    'client_telemetry'          => json_encode(['telemetry' => '8130_incomplete']),
    'watched_intervals'         => json_encode([[0.0, 12.0]]),
    'watched_seconds'           => 12.00,
    'created_at'                => '2026-10-21 14:00:00',
    'updated_at'                => '2026-10-21 16:00:00',
]);
$ambigIncompleteId = $wpdb->insert_id;
check($ambigCompletedId > 0 && $ambigIncompleteId > 0, 'Pre-existing 8.13.0 fixtures with ambiguous provenance inserted');

// Now run 8.14.0 migration:
$actualProvenanceMigration = new AddLectureProgressProvenanceMigration($wpdb);
$actualProvenanceMigration->up();

// 4. Assert all 8 new columns exist (6 from 8.13.0, 2 from 8.14.0)
$colsAfter = $wpdb->get_col("DESCRIBE {$tableName}", 0);
$required8 = [
    'watched_intervals',
    'watched_seconds',
    'coverage_session_id',
    'coverage_seq',
    'coverage_anchor_position',
    'coverage_anchor_at_ms',
    'legacy_progress_percent',
    'completion_origin',
];
$all8Present = true;
foreach ($required8 as $c) {
    if (!in_array($c, $colsAfter, true)) {
        $all8Present = false;
        break;
    }
}
check($all8Present, 'All 8 columns added by 8.13.0 and 8.14.0 migrations');

// Verify incomplete legacy record after migration
$row1 = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$incompleteId}");
check((int) $row1->last_position_seconds === 45, 'Incomplete legacy last_position_seconds preserved (45 s)');
check((int) $row1->furthest_position_seconds === 45, 'Incomplete legacy furthest_position_seconds preserved (45 s)');
check(approx((float) $row1->progress_percent, 37.50), 'Incomplete legacy progress_percent preserved (37.50%)');
check(approx((float) $row1->legacy_progress_percent, 37.50), 'Incomplete legacy legacy_progress_percent backfilled to 37.50%');
check($row1->completion_origin === null, 'Incomplete legacy completion_origin is NULL');
check((int) $row1->is_completed === 0, 'Incomplete legacy is_completed preserved (0)');
check($row1->completed_at === null, 'Incomplete legacy completed_at preserved (NULL)');
check($row1->completion_action_id === null, 'Incomplete legacy completion_action_id preserved (NULL)');
check($row1->watched_intervals === null, 'Incomplete legacy watched_intervals is NULL (no invented intervals)');
check(approx((float) $row1->watched_seconds, 0.00), 'Incomplete legacy watched_seconds is 0.00');

// Verify completed legacy record after migration
$row2 = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$completedId}");
check((int) $row2->last_position_seconds === 120, 'Completed legacy last_position_seconds preserved (120 s)');
check((int) $row2->furthest_position_seconds === 120, 'Completed legacy furthest_position_seconds preserved (120 s)');
check(approx((float) $row2->progress_percent, 100.00), 'Completed legacy progress_percent preserved (100.00%)');
check(approx((float) $row2->legacy_progress_percent, 100.00), 'Completed legacy legacy_progress_percent backfilled to 100.00%');
check($row2->completion_origin === 'legacy', 'Completed legacy completion_origin backfilled to legacy');
check((int) $row2->is_completed === 1, 'Completed legacy is_completed preserved (1)');
check($row2->completed_at === '2026-10-18 10:30:00', 'Completed legacy completed_at preserved (2026-10-18 10:30:00)');
check($row2->completion_action_id === 'comp_legacy_action_99982', 'Completed legacy completion_action_id preserved (comp_legacy_action_99982)');
check($row2->watched_intervals === null, 'Completed legacy watched_intervals is NULL (no invented intervals)');
check(approx((float) $row2->watched_seconds, 0.00), 'Completed legacy watched_seconds is 0.00');

// Verify 8.13.0 ambiguous completed record after 8.14.0 migration: does NOT invent completion origins
$row3 = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$ambigCompletedId}");
check((int) $row3->is_completed === 1, '8.13.0 completed record: is_completed preserved (1)');
check($row3->completion_origin === null, '8.13.0 completed record: completion_origin left NULL by migration (does not invent legacy origin)');
check($row3->completion_action_id === 'comp_8130_ambig_action_99983', '8.13.0 completed record: action ID preserved');
check($row3->completed_at === '2026-10-21 15:30:00', '8.13.0 completed record: completed_at timestamp preserved');
check((int) $row3->last_position_seconds === 120, '8.13.0 completed record: last_position_seconds preserved (120 s)');
check($row3->watched_intervals !== null, '8.13.0 completed record: watched_intervals preserved');
check(approx((float) $row3->watched_seconds, 105.00), '8.13.0 completed record: watched_seconds preserved (105.00 s)');

// Verify 8.13.0 ambiguous incomplete record after 8.14.0 migration: does NOT invent historical percentage
$row4 = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$ambigIncompleteId}");
check((int) $row4->is_completed === 0, '8.13.0 incomplete record: is_completed preserved (0)');
check($row4->legacy_progress_percent === null, '8.13.0 incomplete record: legacy_progress_percent left NULL by migration (does not invent baseline percentage)');
check(approx((float) $row4->progress_percent, 50.00), '8.13.0 incomplete record: progress_percent preserved at 50.00%');
check((int) $row4->last_position_seconds === 45, '8.13.0 incomplete record: last_position_seconds preserved (45 s)');
check($row4->watched_intervals !== null, '8.13.0 incomplete record: watched_intervals preserved');
check(approx((float) $row4->watched_seconds, 12.00), '8.13.0 incomplete record: watched_seconds preserved (12.00 s)');

// 5. Test migration rerun safety (idempotence)
$errorOccurred = false;
try {
    $actualMigration->up();
    $actualProvenanceMigration->up();
} catch (\Throwable $e) {
    $errorOccurred = true;
}
check(!$errorOccurred, 'Migration rerun safe: calling actual migrations up() again executes without errors');

$colsRerun = $wpdb->get_col("DESCRIBE {$tableName}", 0);
check(count($colsAfter) === count($colsRerun), 'Migration rerun preserves exact column count (no duplication)');

$row1Rerun = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$incompleteId}");
check(
    (int) $row1Rerun->last_position_seconds === 45
    && approx((float) $row1Rerun->progress_percent, 37.50)
    && approx((float) $row1Rerun->legacy_progress_percent, 37.50)
    && (int) $row1Rerun->is_completed === 0,
    'Migration rerun preserved existing fixture data unchanged'
);

// 6. Test subsequent heartbeat and repository behavior configured for this table
$mockCourseRepo = new class($wpdb, $tableName, $origPrefix) extends CourseRepository {
    public function __construct($db, string $customProgTable, string $basePrefix) {
        $this->wpdb = $db;
        $this->tableProgress = $customProgTable;
        $this->tableLessons = $basePrefix . 'cnm_course_lessons';
        $this->tableCourses = $basePrefix . 'cnm_courses';
        $this->entitlementRepo = new class extends \CNM\Dashboard\Database\EntitlementRepository {
            public function __construct() {}
            public function hasAccess(int $studentId, string $productCode, $at = null): bool {
                return true;
            }
        };
    }
    public function getLessonById(int $lessonId): ?object {
        return (object) [
            'id'                       => $lessonId,
            'course_id'                => 8881,
            'title'                    => 'Isolated Test Lesson ' . $lessonId,
            'slug'                     => 'isolated-test-lesson-' . $lessonId,
            'status'                   => 'published',
            'duration_seconds'         => 120,
            'completion_threshold_pct' => 80,
            'product_code'             => 'RECONNECT',
        ];
    }
    public function getCourseById(int $courseId): ?object {
        return (object) [
            'id'                       => $courseId,
            'title'                    => 'Isolated Test Course',
            'slug'                     => 'isolated-test-course',
            'status'                   => 'published',
            'product_code'             => 'RECONNECT',
            'completion_threshold_pct' => 80,
        ];
    }
    public function getLessonMeta(int $lessonId): array {
        return [];
    }
    public function resolveAcademicTaxonomy(?int $subTopicId = null, ?int $topicId = null, ?int $subjectId = null): array {
        return [];
    }
};

$repo = new class($mockCourseRepo, cnm_app(OutboxWorkerService::class), $wpdb, null, $tableName) extends LectureProgressRepository {
    public function __construct($cRepo, $outbox, $db, $ledger, string $customTable) {
        parent::__construct($cRepo, $outbox, $db, $ledger);
        $this->tableProgress = $customTable;
    }
    public function formatProgressPublic(int $studentId, int $courseId, int $lessonId, object $row, array $coverage = []): array {
        return $this->formatProgress($studentId, $courseId, $lessonId, $row, $coverage);
    }
};

$t = 1700000000000;
$repo->setClockForTesting(function () use (&$t) { return $t; });

// 6A. Heartbeat 1 on incomplete record (resuming playback at saved position 45s)
$sessIncomp = 'sess_incomp_mig_test';
$hb1 = $repo->recordHeartbeat(99981, 7771, 45, 120, ['event' => 'play', 'session_id' => $sessIncomp, 'seq' => 1]);
$row1Hb1 = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$incompleteId}");
check((int) $row1Hb1->last_position_seconds === 45, 'Resume position 45 preserved after play start');
check(approx((float) $row1Hb1->progress_percent, 37.50), 'Legacy progress_percent 37.50% preserved after play start');
check((int) $row1Hb1->is_completed === 0, 'Incomplete status preserved');
check($row1Hb1->watched_intervals === '[]', 'No fake intervals invented on play start');
check(approx((float) $row1Hb1->watched_seconds, 0.00), 'Watched seconds remains 0.00 on play start');

// 6B. Heartbeat 2 on incomplete record: 4 s of real playback (45s -> 49s over 4s)
$t += 4000;
$hb2 = $repo->recordHeartbeat(99981, 7771, 49, 120, ['event' => 'playback', 'session_id' => $sessIncomp, 'seq' => 2]);
$row1Hb2 = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$incompleteId}");
check($hb2['coverage']['credited_segment'] === [45.0, 49.0], 'New playback accurately credits [45.0, 49.0]');
check(approx((float) $row1Hb2->watched_seconds, 4.00), 'Validated watched_seconds is 4.00 s');
$decodedIntervals = json_decode($row1Hb2->watched_intervals, true);
$intervalsValid = is_array($decodedIntervals) && count($decodedIntervals) === 1 && approx((float) $decodedIntervals[0][0], 45.0) && approx((float) $decodedIntervals[0][1], 49.0);
check($intervalsValid, 'Validated intervals contains only actual newly watched segment');
check((int) $row1Hb2->last_position_seconds === 49, 'Resume position updated to 49 s');
check((int) $row1Hb2->furthest_position_seconds === 49, 'Furthest position updated to 49 s');
check(approx((float) $row1Hb2->progress_percent, 37.50), 'Legacy progress_percent preserved (does not regress to 4/120 = 3.33%)');
check(approx((float) $row1Hb2->legacy_progress_percent, 37.50), 'Immutable legacy_progress_percent remains 37.50% after new coverage added');
check($hb2['provenance'] === 'migrated_validated', 'Provenance becomes migrated_validated as new coverage is added');

// 6C. Heartbeat on completed record: student reopens completed lesson at position 10s
$sessComp = 'sess_comp_mig_test';
$hbComp = $repo->recordHeartbeat(99982, 7772, 10, 120, ['event' => 'play', 'session_id' => $sessComp, 'seq' => 1]);
$row2Hb = $wpdb->get_row("SELECT * FROM {$tableName} WHERE id = {$completedId}");
check((int) $row2Hb->last_position_seconds === 10, 'Completed lesson allows resuming at position 10 s');
check((int) $row2Hb->is_completed === 1, 'Completed lesson remains is_completed = 1');
check($row2Hb->completed_at === '2026-10-18 10:30:00', 'Original completed_at timestamp preserved intact');
check($row2Hb->completion_action_id === 'comp_legacy_action_99982', 'Original completion_action_id preserved intact');
check(approx((float) $row2Hb->progress_percent, 100.00), 'Completed lesson keeps 100% progress');
check($row2Hb->completion_origin === 'legacy', 'Legacy completion origin preserved after resuming/replaying');
check($hbComp['provenance'] === 'legacy_completed', 'Provenance remains legacy_completed after resuming/replaying');

// 6D. Verify ambiguous 8.13.0 records across BOTH repositories (LectureProgressRepository & CourseRepository)
// Ambiguous Completed Record (Fixture 3: Student 99983, Lesson 7773)
$rawLp3 = $repo->getProgress(99983, 7773);
$rowLp3 = $repo->formatProgressPublic(99983, 8881, 7773, $rawLp3);
check($rowLp3['completion_origin'] === 'unknown', 'LectureProgressRepo: missing completion_origin represented explicitly as unknown (not defaulted to validated)');
check($rowLp3['provenance'] === 'unknown', 'LectureProgressRepo: completed with missing origin has provenance = unknown');
check($rowLp3['is_completed'] === true, 'LectureProgressRepo: is_completed = true preserved');
check($rowLp3['completion_action_id'] === 'comp_8130_ambig_action_99983', 'LectureProgressRepo: action ID preserved');
check($rowLp3['completed_at'] === '2026-10-21 15:30:00', 'LectureProgressRepo: completed_at timestamp preserved');
check((int) $rowLp3['last_position_seconds'] === 120, 'LectureProgressRepo: resume position preserved (120 s)');

$rowCr3 = $mockCourseRepo->getLessonForStudent(7773, 99983);
check($rowCr3 !== null, 'CourseRepo: entitled student 99983 can access lesson 7773');
check($rowCr3['progress']['completion_origin'] === 'unknown', 'CourseRepo: missing completion_origin represented explicitly as unknown');
check($rowCr3['progress']['provenance'] === 'unknown', 'CourseRepo: completed with missing origin has provenance = unknown');
check($rowCr3['progress']['is_completed'] === true, 'CourseRepo: is_completed = true preserved');
check($rowCr3['progress']['completion_action_id'] === 'comp_8130_ambig_action_99983', 'CourseRepo: action ID preserved');
check($rowCr3['progress']['completed_at'] === '2026-10-21 15:30:00', 'CourseRepo: completed_at timestamp preserved');
check((int) $rowCr3['progress']['last_position_seconds'] === 120, 'CourseRepo: resume position preserved (120 s)');

// Ambiguous Incomplete Record with unrecoverable baseline (Fixture 4: Student 99984, Lesson 7774)
$rawLp4 = $repo->getProgress(99984, 7774);
$rowLp4 = $repo->formatProgressPublic(99984, 8881, 7774, $rawLp4);
check($rowLp4['legacy_progress_percent'] === 'unknown', 'LectureProgressRepo: unrecoverable baseline represented explicitly as unknown (does not invent historical percentage)');
check($rowLp4['provenance'] === 'unknown', 'LectureProgressRepo: incomplete with unrecoverable baseline has provenance = unknown');
check($rowLp4['is_completed'] === false, 'LectureProgressRepo: incomplete status preserved (is_completed = false)');
check((int) $rowLp4['last_position_seconds'] === 45, 'LectureProgressRepo: resume position preserved (45 s)');
check(approx((float) $rowLp4['coverage_percent'], 10.00), 'LectureProgressRepo: coverage_percent computed from validated intervals (12/120 = 10%)');

$rowCr4 = $mockCourseRepo->getLessonForStudent(7774, 99984);
check($rowCr4 !== null, 'CourseRepo: entitled student 99984 can access lesson 7774');
check($rowCr4['progress']['legacy_progress_percent'] === 'unknown', 'CourseRepo: unrecoverable baseline represented explicitly as unknown');
check($rowCr4['progress']['provenance'] === 'unknown', 'CourseRepo: incomplete with unrecoverable baseline has provenance = unknown');
check($rowCr4['progress']['is_completed'] === false, 'CourseRepo: incomplete status preserved');
check((int) $rowCr4['progress']['last_position_seconds'] === 45, 'CourseRepo: resume position preserved (45 s)');
check(approx((float) $rowCr4['progress']['coverage_percent'], 10.00), 'CourseRepo: coverage_percent is 10.00%');

// 6E. Verify completion replay on 8.13.0 completed record with NULL completion_origin
// MUST NOT default to legacy in replay! Must preserve completion_origin = 'unknown' and provenance = 'unknown'
$cReplayAmbig = $repo->recordCompletion(99983, 7773, 'replay_action_99983', 120, 120);
check(!empty($cReplayAmbig['success']), 'Completion replay on ambiguous completed record succeeds');
check(!empty($cReplayAmbig['idempotent']), 'Completion replay on ambiguous completed record is idempotent');
check($cReplayAmbig['completion_origin'] === 'unknown', 'Completion replay: missing completion_origin remains unknown (does NOT default to legacy in replay)');
check($cReplayAmbig['provenance'] === 'unknown', 'Completion replay: provenance remains unknown (does NOT default to legacy_completed)');
check($cReplayAmbig['is_completed'] === true, 'Completion replay: completion status preserved');
check($cReplayAmbig['completed_at'] === '2026-10-21 15:30:00', 'Completion replay: original completed_at timestamp preserved');
check($cReplayAmbig['completion_action_id'] === 'comp_8130_ambig_action_99983', 'Completion replay: original completion_action_id preserved');
check((int) $cReplayAmbig['last_position_seconds'] === 120, 'Completion replay: resume position preserved (120 s)');

// 6F. Verify reload after replay: CourseRepository returns consistent state matching replay and initial read
$rowCr3Reload = $mockCourseRepo->getLessonForStudent(7773, 99983);
check($rowCr3Reload['progress']['completion_origin'] === 'unknown', 'Reload after replay: completion_origin remains unknown');
check($rowCr3Reload['progress']['provenance'] === 'unknown', 'Reload after replay: provenance remains unknown');
check($rowCr3Reload['progress']['is_completed'] === true, 'Reload after replay: is_completed remains true');
check($rowCr3Reload['progress']['completion_action_id'] === 'comp_8130_ambig_action_99983', 'Reload after replay: original action ID preserved');
check($rowCr3Reload['progress']['completed_at'] === '2026-10-21 15:30:00', 'Reload after replay: original completed_at timestamp preserved');
check((int) $rowCr3Reload['progress']['last_position_seconds'] === 120, 'Reload after replay: resume position preserved');

$rowCr4Reload = $mockCourseRepo->getLessonForStudent(7774, 99984);
check($rowCr4Reload['progress']['legacy_progress_percent'] === 'unknown', 'Reload: unrecoverable baseline remains unknown');
check($rowCr4Reload['progress']['provenance'] === 'unknown', 'Reload: provenance remains unknown');
check($rowCr4Reload['progress']['is_completed'] === false, 'Reload: incomplete status preserved');
check((int) $rowCr4Reload['progress']['last_position_seconds'] === 45, 'Reload: resume position preserved');

// 7. Teardown isolated test table
$wpdb->query("DROP TABLE IF EXISTS `{$tableName}`");
check($wpdb->get_var("SHOW TABLES LIKE '{$tableName}'") === null, 'Isolated test table cleaned up');

// Restore original table prefix
$wpdb->set_prefix($origPrefix);
check($wpdb->prefix === $origPrefix, 'Global database prefix restored to original (' . $origPrefix . ')');

// Post-test invariants
$rowScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
check($rowScoreAfter && (float) $rowScoreAfter->score_obtained === 175.00, 'Student 96 score row 167 remains 175.00 after test');

echo "\n====================================================================\n";
echo "  TOTAL: {$testsTotal}  PASSED: {$testsPassed}  FAILED: {$testsFailed}\n";
echo "====================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
