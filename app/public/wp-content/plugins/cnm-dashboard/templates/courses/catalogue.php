<?php
/**
 * Student Enrolled Courses Template
 *
 * Implements approved shared visual system for enrolled courses.
 * All courses displayed are authoritatively entitled/enrolled courses.
 * Started vs Not Started are represented as learning progress states.
 *
 * @var array $courses List of accessible published courses.
 * @var array $summary Student overall learning summary.
 * @var int   $studentId Target student identifier.
 */

$titleCounts = array_count_values(array_map(fn($c) => trim($c['title'] ?? ''), $courses));

// Group authoritative enrolled courses by learning progress state
$startedCourses = [];
$notStartedCourses = [];

foreach ($courses as $c) {
    $cCompleted = (int)($c['completed_lessons'] ?? 0);
    $cResume = !empty($c['last_accessed_lesson_id']);
    $cPct = (float)($c['progress_percent'] ?? 0.0);

    if ($cResume || $cCompleted > 0 || $cPct > 0) {
        $startedCourses[] = $c;
    } else {
        $notStartedCourses[] = $c;
    }
}
?>
<div class="cnm-lms-catalogue-container">
    <div class="title-row">
        <div>
            <div class="eyebrow">ENROLLED CURRICULUM</div>
            <h1>Your Learning</h1>
            <p>Your entitled courses, active study modules, and curriculum syllabi.</p>
        </div>
        <div class="date">
            <span class="tag gold"><?php echo count($courses); ?> Enrolled Course<?php echo count($courses) !== 1 ? 's' : ''; ?></span>
        </div>
    </div>

    <?php if (empty($courses)): ?>
        <div class="card" style="text-align: center; padding: 48px 24px;">
            <h2>No enrolled courses available</h2>
            <p class="mini" style="max-width: 480px; margin: 12px auto 0;">Your active program entitlements currently do not include published courses, or upcoming courses are currently in preparation.</p>
        </div>
    <?php else: ?>
        <?php
        $renderCourseCard = function(array $course, bool $isStarted) use ($titleCounts) {
            $courseId = (int)$course['id'];
            $rawTitle = trim($course['title'] ?? 'Course');
            $hasCollision = ($titleCounts[$rawTitle] ?? 0) > 1;
            $displayTitle = $hasCollision ? "{$rawTitle} (#{$courseId})" : $rawTitle;
            $productCode = strtoupper((string)($course['product_code'] ?? 'RECONNECT'));

            // Art symbol derived from content
            $lowerTitle = strtolower($rawTitle);
            $artSymbol = '◈';
            if (str_contains($lowerTitle, 'mechanic') || str_contains($lowerTitle, 'newton')) {
                $artSymbol = 'F = ma';
            } elseif (str_contains($lowerTitle, 'electric') || str_contains($lowerTitle, 'potential')) {
                $artSymbol = 'V = kQ / r';
            } elseif (str_contains($lowerTitle, 'thermo') || str_contains($lowerTitle, 'gas')) {
                $artSymbol = 'PV = nRT';
            } elseif (str_contains($lowerTitle, 'bond') || str_contains($lowerTitle, 'chem')) {
                $artSymbol = 's + p';
            } elseif (str_contains($lowerTitle, 'calculus') || str_contains($lowerTitle, 'integrat')) {
                $artSymbol = '∫ f(x) dx';
            }

            $completedCount = (int)($course['completed_lessons'] ?? 0);
            $totalCount = (int)($course['total_lessons'] ?? 0);
            $pct = (float)($course['progress_percent'] ?? 0.0);

            if ($totalCount === 0) {
                $progressNote = "0 published lessons · Syllabus in preparation";
                $actionLabel = "View syllabus →";
            } elseif ($completedCount > 0) {
                $progressNote = "{$completedCount} of {$totalCount} lessons completed (" . round($pct) . "%)";
                $actionLabel = "Continue course →";
            } elseif ($isStarted) {
                $progressNote = "In progress · " . round($pct) . "% watched";
                $actionLabel = "Continue course →";
            } else {
                $progressNote = "{$totalCount} published lesson" . ($totalCount > 1 ? 's' : '') . " · Not started";
                $actionLabel = "Start course →";
            }

            $hasResume = !empty($course['last_accessed_lesson_id']);
            $targetUrl = ($hasResume && $totalCount > 0)
                ? site_url('/dashboard/courses/lesson/' . $course['last_accessed_lesson_id'])
                : site_url('/dashboard/courses/' . $courseId);
            ?>
            <article class="card course" data-course-id="<?php echo esc_attr($courseId); ?>" data-learning-state="<?php echo $isStarted ? 'in_progress' : 'not_started'; ?>">
                <div class="course-art"><?php echo esc_html($artSymbol); ?></div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                    <small style="text-transform: uppercase; letter-spacing: 0.5px;"><?php echo esc_html($productCode); ?><?php if (!empty($course['slug'])): ?> · <?php echo esc_html($course['slug']); ?><?php endif; ?></small>
                    <span class="tag <?php echo $isStarted ? 'gold' : ''; ?>" style="font-size: 10px; padding: 2px 6px;">
                        <?php echo $totalCount === 0 ? 'In Preparation' : ($isStarted ? 'In Progress' : 'Not Started'); ?>
                    </span>
                </div>
                <h3><?php echo esc_html($displayTitle); ?></h3>
                <p class="mini"><?php echo esc_html($progressNote); ?></p>
                <div class="bar"><i style="width: <?php echo esc_attr(min(100, max(0, $pct))); ?>%;"></i></div>
                <a class="btn <?php echo ($isStarted && $hasResume) ? 'primary' : ''; ?>" href="<?php echo esc_url($targetUrl); ?>" style="width: 100%;">
                    <?php echo esc_html($actionLabel); ?>
                </a>
            </article>
            <?php
        };
        ?>

        <?php if (!empty($startedCourses)): ?>
            <div class="section-head" style="margin-bottom: 16px;">
                <h2>In Progress</h2>
                <span class="tag gold"><?php echo count($startedCourses); ?> active</span>
            </div>
            <div class="courses" style="margin-bottom: 40px;">
                <?php foreach ($startedCourses as $course): ?>
                    <?php $renderCourseCard($course, true); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($notStartedCourses)): ?>
            <div class="section-head" style="margin-bottom: 16px;">
                <h2><?php echo !empty($startedCourses) ? 'Not Started' : 'Enrolled Courses'; ?></h2>
                <span class="sample"><?php echo count($notStartedCourses); ?> ENROLLED</span>
            </div>
            <div class="courses">
                <?php foreach ($notStartedCourses as $course): ?>
                    <?php $renderCourseCard($course, false); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
