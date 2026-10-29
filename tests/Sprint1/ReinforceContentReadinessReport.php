<?php
declare(strict_types=1);

/**
 * REINFORCE content-readiness & provenance report (strictly read-only).
 *
 * Distinguishes:
 *   - "implemented"   : the REINFORCE academic loop code & schema work end-to-end
 *   - "tested"        : automated backend & real browser suites pass on disposable fixtures
 *   - "content-ready" : real animated problem-solving walkthrough media + published practice set
 *                       with authored questions & worked solutions + linked RECONNECT concept lesson exist
 *
 * Rules:
 *   - Never writes or deletes anything (courses/lessons with test-like names and is_test_fixture=0
 *     have their provenance reported and are preserved untouched).
 *   - Optional hints (nullable `hint` column) and supplementary PDFs remain optional and are NEVER
 *     counted as blocking readiness gaps.
 *   - Imposes no arbitrary question-count threshold and no third-party CDN vendor requirement.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

global $wpdb;
$p = $wpdb->prefix;
$c = \CNM\Dashboard\App\Container::getInstance();
$provider = $c->make(\CNM\Dashboard\Contracts\MediaProviderInterface::class);
$placeholderProvider = $provider instanceof \CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;

$courses = $wpdb->get_results(
    "SELECT id, title, slug, status, is_test_fixture, created_by, created_at
     FROM {$p}cnm_courses
     WHERE product_code = 'reinforce'
     ORDER BY id ASC",
    ARRAY_A
) ?: [];

$total = count($courses);
$fixtureCourses = count(array_filter($courses, fn($r) => !empty($r['is_test_fixture'])));
$nonFixtureCourses = array_values(array_filter($courses, fn($r) => empty($r['is_test_fixture'])));

echo "REINFORCE content readiness & provenance (read-only)\n";
echo 'Media provider: ' . ($placeholderProvider
    ? 'LocalFixtureMediaProvider (local placeholder clips; real animated lecture media not yet uploaded/configured)'
    : get_class($provider)) . "\n";
echo "REINFORCE courses: {$total} total, {$fixtureCourses} flagged test fixtures (is_test_fixture=1), " . count($nonFixtureCourses) . " non-fixture (is_test_fixture=0)\n\n";

$rows = [];
$ready = 0;
$lessonsN = 0;

foreach ($nonFixtureCourses as $course) {
    $cid = (int) $course['id'];
    $lessons = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, title, slug, status, media_provider, media_reference, duration_seconds, created_at
             FROM {$p}cnm_course_lessons
             WHERE course_id = %d
             ORDER BY sort_order, id",
            $cid
        ),
        ARRAY_A
    ) ?: [];

    foreach ($lessons as $l) {
        $lessonsN++;
        $lid = (int) $l['id'];
        $meta = get_option("cnm_lesson_meta_{$lid}", []);
        $meta = is_array($meta) ? $meta : [];

        $chk = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT id, title, status, created_by FROM {$p}cnm_checkpoints WHERE lesson_id = %d ORDER BY id DESC LIMIT 1",
                $lid
            ),
            ARRAY_A
        );
        $chkId = $chk ? (int) $chk['id'] : 0;
        $qCount = $chkId ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d",
            $chkId
        )) : 0;
        $solCount = $chkId ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d AND explanation IS NOT NULL AND TRIM(explanation) <> ''",
            $chkId
        )) : 0;
        $hCount = $chkId ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d AND hint IS NOT NULL AND TRIM(hint) <> ''",
            $chkId
        )) : 0;

        $blockingGaps = [];
        $optionalNotes = [];

        if ($course['status'] !== 'published') {
            $blockingGaps[] = "course status is '{$course['status']}' (not published)";
        }
        if ($l['status'] !== 'published') {
            $blockingGaps[] = "lesson status is '{$l['status']}' (not published)";
        }
        if (trim((string) $l['media_reference']) === '') {
            $blockingGaps[] = 'no animated lecture media reference';
        } elseif ($placeholderProvider || ($l['media_provider'] ?? '') === 'local_fixture') {
            $blockingGaps[] = "media uses local fixture placeholder ('{$l['media_reference']}'), not real animated lecture media";
        }
        if ((int) $l['duration_seconds'] <= 0) {
            $blockingGaps[] = 'duration unset';
        }
        if (!$chk || $chk['status'] !== 'published') {
            $blockingGaps[] = 'no published practice set';
        } elseif ($qCount < 1) {
            $blockingGaps[] = 'practice set has no authored questions';
        } elseif ($solCount < $qCount) {
            $missingSol = $qCount - $solCount;
            $blockingGaps[] = "missing worked solution explanation on {$missingSol} of {$qCount} question(s)";
        }
        if (empty($meta['linked_concept_lesson_id'])) {
            $blockingGaps[] = 'no linked RECONNECT concept lesson';
        }

        if ($chk && $qCount > 0 && $hCount === 0) {
            $optionalNotes[] = '0 hints authored (optional)';
        }
        if (empty($meta['resource_filename'])) {
            $optionalNotes[] = 'no supplementary PDF (optional)';
        }

        $isReady = empty($blockingGaps);
        if ($isReady) {
            $ready++;
        }

        $rows[] = [
            'course_id'         => $cid,
            'course_title'      => (string) $course['title'],
            'course_status'     => (string) $course['status'],
            'course_created_by' => (int) $course['created_by'],
            'course_created_at' => (string) $course['created_at'],
            'lesson_id'         => $lid,
            'lesson_title'      => (string) $l['title'],
            'lesson_status'     => (string) $l['status'],
            'checkpoint_id'     => $chkId,
            'questions'         => $qCount,
            'solutions'         => $solCount,
            'hints'             => $hCount,
            'ready'             => $isReady,
            'blocking_gaps'     => $blockingGaps,
            'optional_notes'    => $optionalNotes,
        ];
    }
}

echo "Non-fixture REINFORCE lessons: {$lessonsN}; content-ready: {$ready}\n";
foreach ($rows as $r) {
    $allNotes = array_merge($r['blocking_gaps'], $r['optional_notes']);
    echo sprintf(
        "- [%s] Course #%d (%s, status=%s, created_by=%d, created_at=%s) / Lesson #%d (%s, status=%s, checkpoint=%s, %d questions, %d worked solutions, %d optional hints)%s\n",
        $r['ready'] ? 'READY' : 'GAPS',
        $r['course_id'],
        $r['course_title'],
        $r['course_status'],
        $r['course_created_by'],
        $r['course_created_at'],
        $r['lesson_id'],
        $r['lesson_title'],
        $r['lesson_status'],
        $r['checkpoint_id'] > 0 ? '#' . $r['checkpoint_id'] : 'none',
        $r['questions'],
        $r['solutions'],
        $r['hints'],
        $allNotes ? ' — ' . implode('; ', $allNotes) : ''
    );
}
if (!$rows) {
    echo "- No non-fixture REINFORCE lesson exists on this site. Real animated problem-solving content has not been authored or uploaded.\n";
}

echo "\nSUMMARY: reinforce_courses_total={$total}; flagged_fixture_courses={$fixtureCourses}; non_fixture_courses=" . count($nonFixtureCourses) . "; non_fixture_lessons={$lessonsN}; content_ready_lessons={$ready}; media_provider_placeholder=" . ($placeholderProvider ? 'yes' : 'no') . "\n";
