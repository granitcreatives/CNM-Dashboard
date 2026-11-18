<?php
/**
 * Student Course Outline / Syllabus Template
 *
 * Implements approved shared visual system for course outline.
 *
 * @var array $course    Course detail with sections, lessons, and student progress.
 * @var int   $studentId Target student identifier.
 */

$productCode = strtoupper((string) ($course['product_code'] ?? 'RECONNECT'));
$totalLessons = (int) ($course['total_lessons'] ?? 0);
$completedLessons = (int) ($course['completed_lessons'] ?? 0);
$progressPct = (float) ($course['overall_progress_percent'] ?? 0.0);
$sections = $course['sections'] ?? [];
$unsectioned = $course['unsectioned_lessons'] ?? [];
?>
<div class="cnm-lms-outline-container">
    <div class="title-row">
        <div>
            <div class="eyebrow"><?php echo esc_html($productCode); ?> · COURSE OUTLINE</div>
            <h1><?php echo esc_html($course['title']); ?></h1>
            <?php if (!empty($course['description'])): ?>
                <p><?php echo esc_html(wp_strip_all_tags($course['description'])); ?></p>
            <?php endif; ?>
        </div>
        <div class="date">
            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>">← Back to Catalogue</a>
        </div>
    </div>

    <div class="grid">
        <!-- Left: Syllabus Sections & Lessons -->
        <div class="stack">
            <?php if (empty($sections) && empty($unsectioned)): ?>
                <div class="card empty" style="text-align: center; padding: 48px 24px;">
                    <div class="eyebrow" style="margin-bottom: 8px;">CURRICULUM IN PREPARATION</div>
                    <h2>No published lessons yet</h2>
                    <p class="mini" style="max-width: 440px; margin: 12px auto 0;">This course syllabus does not contain published lessons yet. Check back soon as new learning modules become available.</p>
                </div>
            <?php else: ?>
                <?php
                $lessonGlobalIndex = 1;

                $renderLessonRow = function(array $lesson, int $index) {
                    $isCompleted = !empty($lesson['is_completed']);
                    $pos = (int) ($lesson['last_position_seconds'] ?? 0);
                    $dur = (int) ($lesson['duration_seconds'] ?? 0);
                    $pct = (float) ($lesson['progress_percent'] ?? 0.0);
                    $lessonUrl = site_url('/dashboard/courses/lesson/' . $lesson['id']);
                    ?>
                    <div class="task" style="padding: 14px 0;">
                        <span class="check <?php echo $isCompleted ? 'done' : ''; ?>" style="display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700;">
                            <?php if ($isCompleted): ?>✓<?php else: ?><?php echo esc_html($index); ?><?php endif; ?>
                        </span>
                        <div class="detail" style="min-width: 0;">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <a href="<?php echo esc_url($lessonUrl); ?>" style="font-weight: 600; color: var(--text);">
                                    <?php echo esc_html($lesson['title']); ?>
                                </a>
                                <?php if (!empty($lesson['has_resource'])): ?>
                                    <span class="tag blue" style="font-size: 9px; padding: 2px 6px;">PDF Notes</span>
                                <?php endif; ?>
                            </div>
                            <small>
                                <?php if ($dur > 0): ?>
                                    <?php echo esc_html(gmdate('i:s', $dur)); ?> min · 
                                <?php endif; ?>
                                <?php if ($isCompleted): ?>
                                    <span style="color: var(--green);">Completed</span>
                                <?php elseif ($pos > 0): ?>
                                    <span style="color: var(--gold);">In Progress (<?php echo esc_html(round($pct)); ?>%)</span>
                                <?php else: ?>
                                    <span>Not Started</span>
                                <?php endif; ?>
                            </small>
                        </div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <a class="btn <?php echo (!$isCompleted && $pos > 0) ? 'primary' : ''; ?>" href="<?php echo esc_url($lessonUrl); ?>" style="padding: 7px 14px; font-size: 12px; white-space: nowrap;">
                                <?php if ($isCompleted): ?>Review →<?php elseif ($pos > 0): ?>Resume →<?php else: ?>Start →<?php endif; ?>
                            </a>
                            <button type="button" class="btn sm cnm-add-to-plan-btn"
                                    data-task-title="<?php echo esc_attr('Study: ' . ($lesson['title'] ?? 'Lesson')); ?>"
                                    data-task-subject="<?php echo esc_attr(strtolower($course['subject'] ?? 'physics')); ?>"
                                    data-task-duration="<?php echo max(15, (int) round(($lesson['duration_seconds'] ?? 900) / 60)); ?>"
                                    style="padding: 6px 10px; font-size: 11px; white-space: nowrap; background: transparent; border: 1px solid var(--border); color: var(--muted); cursor: pointer;"
                                    title="Add to Weekly Plan">
                                + Plan
                            </button>
                        </div>
                    </div>
                    <?php
                };
                ?>

                <!-- Render Sections -->
                <?php foreach ($sections as $section): ?>
                    <div class="card">
                        <div class="section-head" style="margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <div>
                                <h2><?php echo esc_html($section['title']); ?></h2>
                                <?php if (!empty($section['description'])): ?>
                                    <p class="mini" style="margin: 4px 0 0;"><?php echo esc_html(wp_strip_all_tags($section['description'])); ?></p>
                                <?php endif; ?>
                            </div>
                            <button type="button" class="btn sm cnm-add-to-plan-btn"
                                    data-task-title="<?php echo esc_attr('Chapter Study: ' . ($section['title'] ?? 'Chapter')); ?>"
                                    data-task-subject="<?php echo esc_attr(strtolower($course['subject'] ?? 'physics')); ?>"
                                    data-task-duration="45"
                                    style="padding: 6px 12px; font-size: 11px; white-space: nowrap; background: transparent; border: 1px solid var(--border); color: var(--muted); cursor: pointer;"
                                    title="Add chapter to Weekly Plan">
                                + Plan Chapter
                            </button>
                        </div>
                        <div>
                            <?php if (empty($section['lessons'])): ?>
                                <p class="mini" style="font-style: italic;">No lessons in this section.</p>
                            <?php else: ?>
                                <?php foreach ($section['lessons'] as $sLesson): ?>
                                    <?php $renderLessonRow($sLesson, $lessonGlobalIndex++); ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <!-- Render Unsectioned Lessons (if any) -->
                <?php if (!empty($unsectioned)): ?>
                    <div class="card">
                        <?php if (!empty($sections)): ?>
                            <div class="section-head" style="margin-bottom: 12px;">
                                <h2>Additional Lessons</h2>
                            </div>
                        <?php endif; ?>
                        <div>
                            <?php foreach ($unsectioned as $uLesson): ?>
                                <?php $renderLessonRow($uLesson, $lessonGlobalIndex++); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Right: Progress Summary & Actions -->
        <div class="stack">
            <div class="card">
                <div class="section-head">
                    <h3>Course Progress</h3>
                </div>
                <div class="metric"><?php echo esc_html($completedLessons); ?> <span>of <?php echo esc_html($totalLessons); ?> lessons completed</span></div>
                <div class="bar"><i style="width: <?php echo esc_attr(min(100, max(0, $progressPct))); ?>%;"></i></div>
                <p class="mini"><?php echo round($progressPct); ?>% curriculum completed. Your progress stays across devices.</p>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.cnm-add-to-plan-btn').forEach(function(btn) {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            e.stopPropagation();
            var title = btn.getAttribute('data-task-title') || 'Study Session';
            var subject = btn.getAttribute('data-task-subject') || 'physics';
            var duration = parseInt(btn.getAttribute('data-task-duration'), 10) || 30;
            var originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Adding...';

            var root = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root : '/wp-json/';
            var nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

            try {
                var res = await fetch(root + 'cnm-dashboard/v1/plan/task/create', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': nonce
                    },
                    body: JSON.stringify({
                        title: title,
                        subject: subject,
                        duration_minutes: duration
                    })
                });
                if (res.ok) {
                    btn.textContent = '✓ Added';
                    btn.style.color = '#34d399';
                    btn.style.borderColor = 'rgba(52, 211, 153, 0.4)';
                    setTimeout(function() {
                        btn.textContent = originalText;
                        btn.disabled = false;
                        btn.style.color = 'var(--muted)';
                        btn.style.borderColor = 'var(--border)';
                    }, 2500);
                } else {
                    window.location.href = '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                }
            } catch (err) {
                window.location.href = '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
            }
        });
    });
});
</script>
