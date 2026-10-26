<?php
/**
 * Student Course Catalogue Template
 *
 * Implements approved shared visual system for course catalogue.
 *
 * @var array $courses List of accessible published courses.
 * @var array $summary Student overall learning summary.
 * @var int   $studentId Target student identifier.
 */

$titleCounts = array_count_values(array_map(fn($c) => trim($c['title'] ?? ''), $courses));
?>
<div class="cnm-lms-catalogue-container">
    <div class="title-row">
        <div>
            <div class="eyebrow">RECONNECT</div>
            <h1>Understand the idea.</h1>
            <p>Pick up where you left off, or explore a chapter.</p>
        </div>
    </div>

    <?php if (empty($courses)): ?>
        <div class="card" style="text-align: center; padding: 48px 24px;">
            <h2>No accessible courses available</h2>
            <p class="mini" style="max-width: 480px; margin: 12px auto 0;">Your active product entitlements currently do not include published courses, or upcoming courses are currently in preparation.</p>
        </div>
    <?php else: ?>
        <div class="courses">
            <?php foreach ($courses as $course): 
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

                $progressNote = ($completedCount > 0)
                    ? "{$completedCount} of {$totalCount} lessons explored"
                    : "Ready when you are";

                $hasResume = !empty($course['last_accessed_lesson_id']);
                $resumeUrl = $hasResume 
                    ? site_url('/dashboard/courses/lesson/' . $course['last_accessed_lesson_id'])
                    : site_url('/dashboard/courses/' . $courseId);
            ?>
                <article class="card course" data-course-id="<?php echo esc_attr($courseId); ?>">
                    <div class="course-art"><?php echo esc_html($artSymbol); ?></div>
                    <small style="text-transform: uppercase; letter-spacing: 0.5px;"><?php echo esc_html($productCode); ?><?php if (!empty($course['slug'])): ?> · <?php echo esc_html($course['slug']); ?><?php endif; ?></small>
                    <h3><?php echo esc_html($displayTitle); ?></h3>
                    <p class="mini"><?php echo esc_html($progressNote); ?></p>
                    <div class="bar"><i style="width: <?php echo esc_attr(min(100, max(0, $pct))); ?>%;"></i></div>
                    <a class="btn primary" href="<?php echo esc_url($resumeUrl); ?>" style="width: 100%;">
                        <?php echo $hasResume ? 'Continue course →' : 'Explore outline →'; ?>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
