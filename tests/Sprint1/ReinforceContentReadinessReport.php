<?php
declare(strict_types=1);

/**
 * REINFORCE content-readiness report (read-only).
 *
 * Distinguishes "implemented" (the loop works), "tested" (disposable fixtures pass) and "content-ready"
 * (real animated walkthrough + authored practice + hints + concept link exist for a lesson).
 * Reports each non-fixture REINFORCE lesson's gaps. Never writes.
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

global $wpdb;
$p = $wpdb->prefix;
$c = \CNM\Dashboard\App\Container::getInstance();
$provider = $c->make(\CNM\Dashboard\Contracts\MediaProviderInterface::class);
$placeholderProvider = $provider instanceof \CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;

$courses = $wpdb->get_results("SELECT id, title, status, is_test_fixture FROM {$p}cnm_courses WHERE product_code = 'reinforce' ORDER BY id ASC", ARRAY_A) ?: [];
$total = count($courses);
$fixtureCourses = count(array_filter($courses, fn($r) => !empty($r['is_test_fixture'])));
$real = array_values(array_filter($courses, fn($r) => empty($r['is_test_fixture'])));

echo "REINFORCE content readiness (read-only)\n";
echo "Media provider: " . ($placeholderProvider ? 'LocalFixtureMediaProvider (local placeholder clips only; no production stream configured)' : get_class($provider)) . "\n";
echo "REINFORCE courses: {$total} total, {$fixtureCourses} flagged test fixtures, " . count($real) . " non-fixture\n\n";

$rows = []; $ready = 0; $lessonsN = 0;
foreach ($real as $course) {
    $lessons = $wpdb->get_results($wpdb->prepare("SELECT id, title, status, media_reference, duration_seconds FROM {$p}cnm_course_lessons WHERE course_id = %d ORDER BY sort_order, id", (int) $course['id']), ARRAY_A) ?: [];
    foreach ($lessons as $l) {
        $lessonsN++;
        $lid = (int) $l['id'];
        $meta = get_option("cnm_lesson_meta_{$lid}", []);
        $meta = is_array($meta) ? $meta : [];
        $chk = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$p}cnm_checkpoints WHERE lesson_id = %d ORDER BY id DESC LIMIT 1", $lid), ARRAY_A);
        $qCount = $chk ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", (int) $chk['id'])) : 0;
        $hCount = $chk ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d AND hint IS NOT NULL AND hint <> ''", (int) $chk['id'])) : 0;
        $gaps = [];
        if (trim((string) $l['media_reference']) === '') { $gaps[] = 'no animated lecture media'; }
        elseif ($placeholderProvider) { $gaps[] = 'media is a local placeholder, not the real walkthrough'; }
        if ((int) $l['duration_seconds'] <= 0) { $gaps[] = 'duration unset'; }
        if (!$chk || $chk['status'] !== 'published') { $gaps[] = 'no published practice set'; }
        elseif ($qCount < 1) { $gaps[] = 'practice set has no questions'; }
        if ($chk && $qCount > 0 && $hCount === 0) { $gaps[] = 'no hints authored'; }
        if (empty($meta['linked_concept_lesson_id'])) { $gaps[] = 'no linked RECONNECT concept lesson'; }
        if (empty($meta['resource_filename'])) { $gaps[] = 'no supplementary PDF (optional)'; }
        $blocking = array_values(array_filter($gaps, fn($g) => strpos($g, 'optional') === false));
        $isReady = empty($blocking) && $l['status'] === 'published' && $course['status'] === 'published';
        if ($isReady) { $ready++; }
        $rows[] = ['course' => $course['title'], 'lesson' => $l['title'], 'status' => $l['status'], 'questions' => $qCount, 'hints' => $hCount, 'ready' => $isReady, 'gaps' => $gaps];
    }
}

echo "Non-fixture REINFORCE lessons: {$lessonsN}; content-ready: {$ready}\n";
foreach ($rows as $r) {
    echo sprintf("- [%s] %s / %s (%s, %d questions, %d hints)%s\n", $r['ready'] ? 'READY' : 'GAPS', $r['course'], $r['lesson'], $r['status'], $r['questions'], $r['hints'], $r['gaps'] ? ' — ' . implode('; ', $r['gaps']) : '');
}
if (!$rows) {
    echo "- No non-fixture REINFORCE lesson exists on this site. Real animated problem-solving content has not been authored or uploaded.\n";
}
echo "\nSUMMARY: reinforce_courses_total={$total}; non_fixture_lessons={$lessonsN}; content_ready_lessons={$ready}; media_provider_placeholder=" . ($placeholderProvider ? 'yes' : 'no') . "\n";
