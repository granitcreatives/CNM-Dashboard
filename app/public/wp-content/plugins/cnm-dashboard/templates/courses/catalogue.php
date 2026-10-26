<?php
/**
 * Student Course Catalogue Template
 *
 * @var array $courses List of accessible published courses.
 * @var array $summary Student overall learning summary.
 * @var int   $studentId Target student identifier.
 */
?>
<div class="cnm-lms-catalogue-container">
    <div class="cnm-page-header">
        <div class="cnm-page-header-content">
            <h1 class="cnm-page-title">Course Catalogue</h1>
            <p class="cnm-page-subtitle">Access your enrolled courses, monitor your lecture progress, and resume learning.</p>
        </div>
        <div class="cnm-page-header-stats">
            <div class="cnm-stat-pill">
                <span class="cnm-stat-label">Enrolled Courses:</span>
                <span class="cnm-stat-value"><?php echo esc_html($summary['enrolled_courses_count'] ?? count($courses)); ?></span>
            </div>
            <div class="cnm-stat-pill">
                <span class="cnm-stat-label">Completed Lectures:</span>
                <span class="cnm-stat-value"><?php echo esc_html($summary['completed_lectures_count'] ?? 0); ?></span>
            </div>
        </div>
    </div>

    <?php if (!empty($summary['recent_lesson'])): ?>
        <div class="cnm-card cnm-resume-hero-card">
            <div class="cnm-resume-icon">▶</div>
            <div class="cnm-resume-details">
                <span class="cnm-badge cnm-badge-accent">Pick Up Where You Left Off</span>
                <h3 class="cnm-resume-title"><?php echo esc_html($summary['recent_lesson']['lesson_title']); ?></h3>
                <p class="cnm-resume-meta"><?php echo esc_html($summary['recent_lesson']['course_title']); ?> &bull; Last Position: <?php echo esc_html(gmdate('i:s', $summary['recent_lesson']['last_position_seconds'])); ?></p>
            </div>
            <div class="cnm-resume-action">
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $summary['recent_lesson']['lesson_id'])); ?>" class="cnm-btn cnm-btn-primary">
                    Resume Lecture
                </a>
            </div>
        </div>
    <?php endif; ?>

    <div class="cnm-courses-grid">
        <?php if (empty($courses)): ?>
            <div class="cnm-empty-state">
                <p class="cnm-empty-title">No accessible courses available</p>
                <p class="cnm-empty-desc">Your active product entitlements currently do not include published courses, or upcoming courses are currently in preparation.</p>
            </div>
        <?php else: ?>
            <?php 
            $titleCounts = array_count_values(array_map(fn($c) => trim($c['title'] ?? ''), $courses));
            foreach ($courses as $course): 
                $courseId = (int)$course['id'];
                $rawTitle = trim($course['title'] ?? 'Course');
                $hasCollision = ($titleCounts[$rawTitle] ?? 0) > 1;
                $displayTitle = $hasCollision ? "{$rawTitle} (#{$courseId})" : $rawTitle;
            ?>
                <div class="cnm-card cnm-course-card" data-course-id="<?php echo esc_attr($courseId); ?>">
                    <div class="cnm-course-card-header">
                        <span class="cnm-badge cnm-badge-product cnm-badge-<?php echo esc_attr(strtolower($course['product_code'])); ?>">
                            <?php echo esc_html(strtoupper($course['product_code'])); ?>
                        </span>
                        <span class="cnm-course-lessons-count">
                            <?php echo esc_html($course['completed_lessons']); ?> / <?php echo esc_html($course['total_lessons']); ?> Lessons
                        </span>
                    </div>

                    <h2 class="cnm-course-title"><?php echo esc_html($displayTitle); ?></h2>
                    <?php if ($hasCollision && !empty($course['slug'])): ?>
                        <p style="font-size: 11.5px; color: #94a3b8; margin: -4px 0 8px 0; font-family: monospace;">Slug: <?php echo esc_html($course['slug']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($course['description'])): ?>
                        <p class="cnm-course-description"><?php echo esc_html(wp_strip_all_tags($course['description'])); ?></p>
                    <?php endif; ?>

                    <div class="cnm-course-progress-bar">
                        <div class="cnm-progress-track">
                            <div class="cnm-progress-fill" style="width: <?php echo esc_attr($course['progress_percent']); ?>%;"></div>
                        </div>
                        <span class="cnm-progress-text"><?php echo esc_html($course['progress_percent']); ?>% Completed</span>
                    </div>

                    <div class="cnm-course-card-footer" style="display: flex; gap: 8px;">
                        <a href="<?php echo esc_url(site_url('/dashboard/courses/' . $course['id'])); ?>" class="cnm-btn cnm-btn-secondary" style="flex: 1; text-align: center;">
                            View Outline
                        </a>
                        <?php if (!empty($course['last_accessed_lesson_id'])): ?>
                            <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $course['last_accessed_lesson_id'])); ?>" class="cnm-btn cnm-btn-primary" style="flex: 1; text-align: center;">
                                Resume
                            </a>
                        <?php else: ?>
                            <a href="<?php echo esc_url(site_url('/dashboard/courses/' . $course['id'])); ?>" class="cnm-btn cnm-btn-primary" style="flex: 1; text-align: center;">
                                Start
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
