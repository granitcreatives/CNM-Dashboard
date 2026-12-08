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
$outlineUser = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
$outlineRoles = ($outlineUser && isset($outlineUser->roles)) ? (array) $outlineUser->roles : [];
$isParentReadOnly = !empty($isParentReadOnly)
    || !empty($is_parent_read_only)
    || !empty($isParentView)
    || (!current_user_can('manage_options') && (
        in_array('parent', $outlineRoles, true)
        || in_array('cnm_parent', $outlineRoles, true)
        || current_user_can('cnm_view_parent_dashboard')
    ));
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

    <?php
    $hiddenPlaceholders = (int) ($course['hidden_placeholder_count'] ?? 0);
    $readyChapters = (int) ($course['ready_lessons_count'] ?? $totalLessons);
    $realHdCount = (int) ($course['real_hd_videos_count'] ?? 0);
    if ($hiddenPlaceholders > 0) :
        if (function_exists('cnm_enqueue_print_style')) {
            cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
        }
    ?>
    <aside class="cnm-coverage-banner" id="cnmOutlineCoverageNotice">
        <div>
            <strong>Chapter Readiness:</strong>
            Showing <?php echo esc_html((string) $readyChapters); ?> provisioned chapters
            (<?php echo esc_html((string) $realHdCount); ?> HD videos ready).
            <?php echo esc_html((string) $hiddenPlaceholders); ?> upcoming placeholder chapters are hidden until their study packs are published.
        </div>
        <?php if (current_user_can('manage_options') && empty($course['is_admin_preview'])) : ?>
            <a href="<?php echo esc_url(add_query_arg('preview', '1')); ?>" class="cnm-learning-btn">Preview All Chapters</a>
        <?php endif; ?>
    </aside>
    <?php endif; ?>

    <div class="grid">
        <!-- Left: Syllabus Sections & Lessons -->
        <div class="stack">
            <?php if (empty($sections) && empty($unsectioned)): ?>
                <div class="card empty cnm-u-text-center cnm-s-p-48px-24px">
                    <div class="eyebrow cnm-u-mb-2">CURRICULUM IN PREPARATION</div>
                    <h2>No published lessons yet</h2>
                    <p class="mini cnm-s-maxw-440px cnm-s-m-12px-auto-0">This course syllabus does not contain published lessons yet. Check back soon as new learning modules become available.</p>
                </div>
            <?php else: ?>
                <?php
                $lessonGlobalIndex = 1;

                $renderLessonRow = function(array $lesson, int $index) use ($course, $isParentReadOnly) {
                    $isCompleted = !empty($lesson['is_completed']);
                    $pos = (int) ($lesson['last_position_seconds'] ?? 0);
                    $dur = (int) ($lesson['duration_seconds'] ?? 0);
                    $pct = (float) ($lesson['progress_percent'] ?? 0.0);
                    $lessonUrl = site_url('/dashboard/courses/lesson/' . $lesson['id']);
                    ?>
                    <div class="task cnm-s-p-14px-0">
                        <span class="check <?php echo $isCompleted ? 'done' : ''; ?> cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-s-fs-11px cnm-u-font-bold">
                            <?php if ($isCompleted): ?>✓<?php else: ?><?php echo esc_html($index); ?><?php endif; ?>
                        </span>
                        <div class="detail cnm-s-minw-0">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                <a href="<?php echo esc_url($lessonUrl); ?>" class="cnm-u-font-semi cnm-s-c-text">
                                    <?php echo esc_html($lesson['title']); ?>
                                </a>
                                <?php if (!empty($lesson['has_resource'])): ?>
                                    <span class="tag blue cnm-s-fs-9px cnm-s-p-2px-6px">PDF Notes</span>
                                <?php endif; ?>
                            </div>
                            <small>
                                <?php if ($dur > 0): ?>
                                    <?php echo esc_html(gmdate('i:s', $dur)); ?> min · 
                                <?php endif; ?>
                                <?php if ($isCompleted): ?>
                                    <span class="cnm-s-c-green-2">Completed</span>
                                <?php elseif ($pos > 0): ?>
                                    <span class="cnm-s-c-gold">In Progress (<?php echo esc_html(round($pct)); ?>%)</span>
                                <?php else: ?>
                                    <span>Not Started</span>
                                <?php endif; ?>
                            </small>
                        </div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                            <a class="btn <?php echo (!$isCompleted && $pos > 0) ? 'primary' : ''; ?> cnm-s-p-7px-14px cnm-s-fs-12px cnm-s-ws-nowrap" href="<?php echo esc_url($lessonUrl); ?>">
                                <?php if ($isCompleted): ?>Review →<?php elseif ($pos > 0): ?>Resume →<?php else: ?>Start →<?php endif; ?>
                            </a>
                            <?php if (empty($isParentReadOnly)): ?>
                            <button type="button" class="btn sm cnm-add-to-plan-btn cnm-u-minh-44 cnm-s-p-6px-12px cnm-s-fs-12px cnm-s-ws-nowrap cnm-s-bg-transparent cnm-s-b-1px-solid-border cnm-s-c-muted cnm-u-cursor-pointer"
                                    data-task-title="<?php echo esc_attr('Study: ' . ($lesson['title'] ?? 'Lesson')); ?>"
                                    data-task-subject="<?php echo esc_attr(strtolower($course['subject'] ?? 'physics')); ?>"
                                    data-task-duration="<?php echo max(15, (int) round(($lesson['duration_seconds'] ?? 900) / 60)); ?>"
                                    data-source-id="<?php echo esc_attr('lesson_' . (int) ($lesson['id'] ?? 0)); ?>"
                                    data-source-url="<?php echo esc_url($lessonUrl); ?>"
                                    data-completion-criterion="<?php echo esc_attr('Complete lesson: ' . ($lesson['title'] ?? 'Lesson')); ?>"
                                   
                                    title="Add to Weekly Plan">
                                + Plan
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php
                };
                ?>

                <!-- Render Sections -->
                <?php foreach ($sections as $section): ?>
                    <div class="card">
                        <div class="section-head cnm-u-mb-3 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2">
                            <div>
                                <h2><?php echo esc_html($section['title']); ?></h2>
                                <?php if (!empty($section['description'])): ?>
                                    <p class="mini cnm-s-m-4px-0-0"><?php echo esc_html(wp_strip_all_tags($section['description'])); ?></p>
                                <?php endif; ?>
                            </div>
                            <?php if (empty($isParentReadOnly)): ?>
                            <button type="button" class="btn sm cnm-add-to-plan-btn cnm-u-minh-44 cnm-s-p-6px-12px cnm-s-fs-12px cnm-s-ws-nowrap cnm-s-bg-transparent cnm-s-b-1px-solid-border cnm-s-c-muted cnm-u-cursor-pointer"
                                    data-task-title="<?php echo esc_attr('Chapter Study: ' . ($section['title'] ?? 'Chapter')); ?>"
                                    data-task-subject="<?php echo esc_attr(strtolower($course['subject'] ?? 'physics')); ?>"
                                    data-task-duration="45"
                                    data-source-id="<?php echo esc_attr('course_' . (int) ($course['id'] ?? 0) . '_section_' . (int) ($section['id'] ?? 0)); ?>"
                                    data-source-url="<?php echo esc_url(site_url('/dashboard/courses/' . (int) ($course['id'] ?? 0))); ?>"
                                    data-completion-criterion="<?php echo esc_attr('Complete chapter: ' . ($section['title'] ?? 'Chapter')); ?>"
                                   
                                    title="Add chapter to Weekly Plan">
                                + Plan Chapter
                            </button>
                            <?php endif; ?>
                        </div>
                        <div>
                            <?php if (empty($section['lessons'])): ?>
                                <p class="mini cnm-s-fst-italic">No lessons in this section.</p>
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
                            <div class="section-head cnm-u-mb-3">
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

        <!-- Right: Progress Summary & Offline Study Packs -->
        <div class="stack">
            <div class="card">
                <div class="section-head">
                    <h3>Course Progress</h3>
                </div>
                <div class="metric"><?php echo esc_html($completedLessons); ?> <span>of <?php echo esc_html($totalLessons); ?> lessons completed</span></div>
                <div class="bar"><i style="width: <?php echo esc_attr(min(100, max(0, $progressPct))); ?>%;"></i></div>
                <p class="mini"><?php echo round($progressPct); ?>% curriculum completed. Your progress stays across devices.</p>
            </div>

            <?php
            $packLessons = [];
            foreach ($sections as $sec) {
                foreach (($sec['lessons'] ?? []) as $secLesson) {
                    if (!empty($secLesson['resource_path']) || !empty($secLesson['resource_url'])) {
                        $packLessons[] = $secLesson;
                    }
                }
            }
            foreach ($unsectioned as $uLesson) {
                if (!empty($uLesson['resource_path']) || !empty($uLesson['resource_url'])) {
                    $packLessons[] = $uLesson;
                }
            }
            if (!empty($packLessons)) :
                if (function_exists('cnm_enqueue_print_style')) {
                    cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
                }
                if (function_exists('cnm_enqueue_print_script')) {
                    cnm_enqueue_print_script('js/cnm-offline-pwa.js', 'cnm-offline-pwa', [], true);
                }
            ?>
                <div class="card">
                    <div class="section-head">
                        <h3>Offline Notes &amp; DPP Packs</h3>
                    </div>
                    <div class="cnm-learning-list">
                        <?php foreach (array_slice($packLessons, 0, 8) as $pLesson) : ?>
                            <?php
                            $pLid = (int) ($pLesson['id'] ?? 0);
                            $pPdfUrl = !empty($pLesson['resource_url'])
                                ? (string) $pLesson['resource_url']
                                : home_url('/dashboard/courses/lesson/' . $pLid . '/resource');
                            $pPackUrls = [$pPdfUrl, home_url('/dashboard/learning/offline-pack/' . $pLid)];
                            ?>
                            <div class="cnm-offline-pack-bar"
                                 data-cnm-offline-pack="<?php echo esc_attr('lesson_' . $pLid); ?>"
                                 data-cnm-pack-urls="<?php echo esc_attr(wp_json_encode($pPackUrls) ?: '[]'); ?>">
                                <span data-no-i18n="1"><?php echo esc_html((string) ($pLesson['title'] ?? '')); ?></span>
                                <div class="cnm-learning-actions">
                                    <span class="cnm-offline-badge" data-cnm-pack-badge>Online only</span>
                                    <button type="button" class="cnm-learning-btn" data-cnm-pack-save>Save Offline</button>
                                    <button type="button" class="cnm-learning-btn cnm-learning-btn--danger is-hidden" data-cnm-pack-delete>Remove</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.cnm-add-to-plan-btn').forEach(function(btn) {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (btn.disabled || btn.dataset.added === '1') return;
            var title = btn.getAttribute('data-task-title') || 'Study Session';
            var subject = btn.getAttribute('data-task-subject') || 'physics';
            var duration = Math.max(10, parseInt(btn.getAttribute('data-task-duration'), 10) || 30);
            var sourceId = btn.getAttribute('data-source-id') || '';
            var sourceUrl = btn.getAttribute('data-source-url') || '';
            var completionCriterion = btn.getAttribute('data-completion-criterion') || ('Complete ' + title);
            if (!btn.dataset.actionId) {
                btn.dataset.actionId = 'plan_lesson_' + (sourceId || subject) + '_' + duration;
            }
            var actionId = btn.dataset.actionId;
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
                        duration: duration,
                        action_id: actionId,
                        source: 'lesson',
                        source_id: sourceId,
                        source_url: sourceUrl,
                        completion_criterion: completionCriterion
                    })
                });
                if (res.ok) {
                    btn.dataset.added = '1';
                    btn.textContent = '✓ Added to Plan';
                    btn.style.color = '#34d399';
                    btn.style.borderColor = 'rgba(52, 211, 153, 0.4)';
                    btn.disabled = true;
                } else {
                    btn.textContent = originalText;
                    btn.disabled = false;
                    window.location.href = '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                }
            } catch (err) {
                btn.textContent = originalText;
                btn.disabled = false;
                window.location.href = '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
            }
        });
    });
});
</script>
