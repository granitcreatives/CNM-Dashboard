<?php
/**
 * RECONNECT — Concept Doubts (Student & Parent View)
 *
 * Dedicated space for questions on theory, derivations, lecture moments,
 * formulas, and concept visuals. Scoped strictly to RECONNECT concept learning.
 *
 * @var int         $studentId
 * @var int         $currentUserId
 * @var bool        $isParentViewer
 * @var bool        $isParentReadOnly
 * @var array       $courses
 * @var array       $selectableLessons
 * @var array       $doubts
 * @var int         $totalDoubtsCount
 * @var int         $openDoubtsCount
 * @var int         $answeredDoubtsCount
 * @var int         $resolvedDoubtsCount
 * @var string      $activeStatusFilter
 * @var array|null  $parentSummary
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$isParent = !empty($isParentViewer) || !empty($isParentReadOnly);
$activeFilter = $activeStatusFilter ?? 'all';
$nonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-concept-doubts-page" id="cnmConceptDoubtsPage" data-student-id="<?php echo (int) $studentId; ?>" data-is-parent="<?php echo $isParent ? '1' : '0'; ?>">

    <!-- Top Header -->
    <header class="cnm-doubts-header cnm-u-xe6d83c cnm-u-mb-5 cnm-u-flex cnm-u-flex-wrap cnm-u-justify-between cnm-u-items-start cnm-u-gap-4">
        <div class="cnm-u-xbde631">
            <span class="cnm-doubts-eyebrow cnm-u-block cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-x7aa761 cnm-u-x4342a5 cnm-u-x4b9ce8 cnm-u-x4feedf">RECONNECT · Theory &amp; Concepts</span>
            <h1 class="cnm-doubts-title cnm-u-x41bd2e cnm-u-xe48a4a cnm-u-x6b1af0 cnm-u-x1a1048 cnm-u-xcee16d">Concept Doubts</h1>
            <p class="cnm-doubts-subtitle cnm-u-m-0 cnm-u-xdf6710 cnm-u-x648508 cnm-u-xc09af2">Questions on theory, derivations, lecture moments, formulas, and concept visuals.</p>
        </div>
        <?php if (!$isParent): ?>
        <div>
            <button type="button" class="cnm-btn-primary cnm-u-minh-44 cnm-u-x7df82d cnm-u-xdf6710 cnm-u-font-bold cnm-u-xac93c0 cnm-u-x0f094d cnm-u-x067d8a cnm-u-x420aab cnm-u-x8410c9 cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-u-x3b4257" id="cnmBtnOpenConceptDoubt">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Ask Concept Doubt
            </button>
        </div>
        <?php endif; ?>
    </header>

    <?php if ($isParent): ?>
    <!-- Parent Safe Summary View (Strict Privacy Isolation) -->
    <section class="cnm-parent-doubts-card cnm-u-x3e542b cnm-u-xa6c68f cnm-u-x41655f cnm-u-x0acd09 cnm-u-mb-6">
        <h2 class="cnm-u-x35868d cnm-u-font-bold cnm-u-x1a1048 cnm-u-xe9a583">Concept Doubts Overview</h2>
        <p class="cnm-u-xdf6710 cnm-u-x648508 cnm-u-x17ec35">Private academic questions are protected to encourage honest inquiry. Summary metrics below show academic engagement and resolution status.</p>
        <div class="cnm-doubts-metrics-grid cnm-u-grid cnm-u-xa393f4 cnm-u-x1e4e71">
            <div class="cnm-u-x6610b1 cnm-u-x4234d5 cnm-u-x420aab cnm-u-x872b66">
                <span class="cnm-u-block cnm-u-x7a4594 cnm-u-x648508 cnm-u-font-bold cnm-u-x4342a5">Total Questions Asked</span>
                <strong class="cnm-u-x7f0901 cnm-u-x1a1048 cnm-u-block cnm-u-mt-1"><?php echo (int) $totalDoubtsCount; ?></strong>
            </div>
            <div class="cnm-u-x6610b1 cnm-u-x4234d5 cnm-u-x420aab cnm-u-x872b66">
                <span class="cnm-u-block cnm-u-x7a4594 cnm-u-x4b9ce8 cnm-u-font-bold cnm-u-x4342a5">Awaiting Reply</span>
                <strong class="cnm-u-x7f0901 cnm-u-x4b9ce8 cnm-u-block cnm-u-mt-1"><?php echo (int) $openDoubtsCount; ?></strong>
            </div>
            <div class="cnm-u-x6610b1 cnm-u-x4234d5 cnm-u-x420aab cnm-u-x872b66">
                <span class="cnm-u-block cnm-u-x7a4594 cnm-u-x1b1142 cnm-u-font-bold cnm-u-x4342a5">Resolved</span>
                <strong class="cnm-u-x7f0901 cnm-u-x1b1142 cnm-u-block cnm-u-mt-1"><?php echo (int) $resolvedDoubtsCount; ?></strong>
            </div>
        </div>
    </section>
    <?php else: ?>

    <!-- Student Metric Cards (3 Count Cards) -->
    <section class="cnm-doubts-metrics-grid cnm-u-grid cnm-u-x722e9a cnm-u-x1e4e71 cnm-u-mb-6">
        <div class="cnm-metric-card cnm-u-x3e542b cnm-u-xa6c68f cnm-u-xf9fa07 cnm-u-x0af041">
            <span class="cnm-u-block cnm-u-x7a4594 cnm-u-x648508 cnm-u-font-bold cnm-u-x4342a5 cnm-u-xbe57a0">Total Questions</span>
            <strong class="cnm-u-xe48a4a cnm-u-x6b1af0 cnm-u-x1a1048 cnm-u-block cnm-u-mt-1"><?php echo (int) $totalDoubtsCount; ?></strong>
        </div>
        <div class="cnm-metric-card cnm-u-x3e542b cnm-u-xa6c68f cnm-u-xf9fa07 cnm-u-x0af041">
            <span class="cnm-u-block cnm-u-x7a4594 cnm-u-x4b9ce8 cnm-u-font-bold cnm-u-x4342a5 cnm-u-xbe57a0">Awaiting Reply</span>
            <strong class="cnm-u-xe48a4a cnm-u-x6b1af0 cnm-u-x4b9ce8 cnm-u-block cnm-u-mt-1"><?php echo (int) $openDoubtsCount; ?></strong>
        </div>
        <div class="cnm-metric-card cnm-u-x3e542b cnm-u-xa6c68f cnm-u-xf9fa07 cnm-u-x0af041">
            <span class="cnm-u-block cnm-u-x7a4594 cnm-u-x1b1142 cnm-u-font-bold cnm-u-x4342a5 cnm-u-xbe57a0">Resolved</span>
            <strong class="cnm-u-xe48a4a cnm-u-x6b1af0 cnm-u-x1b1142 cnm-u-block cnm-u-mt-1"><?php echo (int) $resolvedDoubtsCount; ?></strong>
        </div>
    </section>

    <!-- Filter Pills -->
    <div class="cnm-doubts-filters-bar cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-mb-5 cnm-u-items-center">
        <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'all' ? ' is-active' : ''; ?>">
            All (<?php echo (int) $totalDoubtsCount; ?>)
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts?status=open')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'open' ? ' is-active' : ''; ?>">
            Open (<?php echo (int) $openDoubtsCount; ?>)
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts?status=answered')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'answered' ? ' is-active' : ''; ?>">
            Answered (<?php echo (int) $answeredDoubtsCount; ?>)
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts?status=resolved')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'resolved' ? ' is-active' : ''; ?>">
            Resolved (<?php echo (int) $resolvedDoubtsCount; ?>)
        </a>
    </div>

    <!-- Doubts List -->
    <div class="cnm-doubts-list-container" id="cnmConceptDoubtsList">
        <?php if (empty($doubts)): ?>
        <div class="cnm-doubts-empty-state cnm-u-x3e542b cnm-u-x9b0a9d cnm-u-x41655f cnm-u-xa60198 cnm-u-text-center">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="cnm-u-x2bb935 cnm-u-block"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
            <h3 class="cnm-u-xb87efa cnm-u-font-bold cnm-u-x1a1048 cnm-u-x41bd2e">No Concept Doubts Found</h3>
            <p class="cnm-u-xdf6710 cnm-u-x648508 cnm-u-xf56b89 cnm-u-xef634e cnm-u-ml-auto cnm-u-x1c1322">
                <?php echo $activeFilter === 'all' ? 'When you encounter a confusing theory step or derivation, ask it here to get structured faculty guidance.' : 'No doubts match the selected status filter.'; ?>
            </p>
            <button type="button" class="cnm-btn-primary cnm-u-minh-44 cnm-u-x7df82d cnm-u-xdf6710 cnm-u-font-bold cnm-u-xac93c0 cnm-u-x0f094d cnm-u-x067d8a cnm-u-x420aab cnm-u-x8410c9" onclick="document.getElementById('cnmBtnOpenConceptDoubt').click();">
                + Ask First Concept Doubt
            </button>
        </div>
        <?php else: ?>
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
            <?php foreach ($doubts as $d):
                $dId = (int) ($d['id'] ?? 0);
                $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                $isResolved = in_array($dStatus, ['resolved', 'closed'], true);
                $cleanCourseTitle = preg_replace('/\s*\[Founder Demo\]/i', '', (string) ($d['course_title'] ?? 'RECONNECT Course'));
                $cleanLessonTitle = preg_replace('/\s*\[Founder Demo\]/i', '', (string) ($d['lesson_title'] ?? 'Concept Lesson'));
                $lessonId = (int) ($d['lesson_id'] ?? 0);
                $replies = is_array($d['replies'] ?? null) ? $d['replies'] : [];
            ?>
            <article class="cnm-doubt-card<?php echo $isResolved ? ' is-resolved' : ''; ?>" id="cnm-doubt-<?php echo (int) $dId; ?>" data-doubt-id="<?php echo (int) $dId; ?>">
                <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-justify-between cnm-u-items-start cnm-u-xa6798b cnm-u-x2d98ad">
                    <div>
                        <span class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x648508"><?php echo esc_html($cleanCourseTitle); ?> &middot; <?php echo esc_html($cleanLessonTitle); ?></span>
                        <h2 data-no-i18n="1" class="cnm-u-x364996 cnm-u-font-bold cnm-u-x1a1048 cnm-u-x6c63b4"><?php echo esc_html((string) ($d['title'] ?? '')); ?></h2>
                    </div>
                    <span class="cnm-status-pill cnm-doubt-status-pill<?php echo $isResolved ? ' is-resolved' : ($dStatus === 'answered' ? ' is-answered' : ''); ?>">
                        <?php echo esc_html((string) ($d['display_status_label'] ?? ucfirst($dStatus))); ?>
                    </span>
                </div>

                <div class="cnm-doubt-body cnm-u-xdf6710 cnm-u-x475438 cnm-u-x6dbc24 cnm-u-mb-4 cnm-u-x17d8c5" data-no-i18n="1"><?php echo esc_html((string) ($d['content'] ?? '')); ?></div>

                <!-- Academic Action Bridge -->
                <div class="cnm-doubt-actions cnm-u-flex cnm-u-flex-wrap cnm-u-xa6798b cnm-u-items-center cnm-u-x720767 cnm-u-xcd6488">
                    <?php if ($lessonId > 0): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $lessonId)); ?>" class="cnm-doubt-link-btn cnm-u-minh-44 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-x6610b1 cnm-u-x4b9ce8 cnm-u-xa6c68f cnm-u-xbc605c cnm-u-xeefff2 cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                        Open Lesson &rarr;
                    </a>
                    <?php if ($isResolved): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $lessonId . '?tab=checkpoint')); ?>" class="cnm-doubt-link-btn cnm-u-minh-44 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-xf64aa7 cnm-u-x1b1142 cnm-u-x53abad cnm-u-xbc605c cnm-u-xeefff2 cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-u-x63af93">
                        Take Concept Check &rarr;
                    </a>
                    <?php endif; ?>
                    <?php endif; ?>

                    <button type="button" class="cnm-doubt-toggle-thread-btn cnm-u-minh-44 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-x6572da cnm-u-x648508 cnm-u-xa6c68f cnm-u-xeefff2 cnm-u-font-bold cnm-u-x8410c9" data-thread-toggle="<?php echo (int) $dId; ?>">
                        Discussion (<?php echo count($replies); ?>)
                    </button>

                    <?php if ($isResolved): ?>
                    <button type="button" class="cnm-reopen-doubt-btn cnm-u-minh-44 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-x6572da cnm-u-x648508 cnm-u-xa6c68f cnm-u-xeefff2 cnm-u-font-bold cnm-u-x8410c9 cnm-u-ml-auto" data-doubt-id="<?php echo (int) $dId; ?>">
                        Reopen Question
                    </button>
                    <?php else: ?>
                    <button type="button" class="cnm-resolve-doubt-btn cnm-u-minh-44 cnm-u-x4d580a cnm-u-x76ed9a cnm-u-xf64aa7 cnm-u-x1b1142 cnm-u-x53abad cnm-u-xeefff2 cnm-u-font-bold cnm-u-x8410c9 cnm-u-ml-auto" data-doubt-id="<?php echo (int) $dId; ?>">
                        &check; Mark Resolved
                    </button>
                    <?php endif; ?>
                </div>

                <!-- Discussion & Reply Thread (Collapsible) -->
                <div class="cnm-doubt-thread-pane cnm-u-hidden cnm-u-mt-4 cnm-u-x36493d cnm-u-x720767" id="cnm-thread-<?php echo (int) $dId; ?>">
                    <div class="cnm-thread-replies-list cnm-u-flex cnm-u-flex-col cnm-u-xa6798b cnm-u-x390758" id="cnm-replies-<?php echo (int) $dId; ?>">
                        <?php if (empty($replies)): ?>
                        <p class="cnm-u-xeefff2 cnm-u-x648508 cnm-u-m-0">No replies recorded yet. A faculty mentor will respond here.</p>
                        <?php else: ?>
                        <?php foreach ($replies as $r):
                            $rRole = (string) ($r['author_role'] ?? 'student');
                            $isInst = ($rRole !== 'student');
                        ?>
                        <div class="cnm-doubt-reply<?php echo $isInst ? ' is-inst' : ''; ?>">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-x4feedf">
                                <strong class="cnm-doubt-reply-author"><?php echo $isInst ? 'Faculty Mentor' : 'You'; ?></strong>
                                <span class="cnm-u-xe9e0e4 cnm-u-x648508"><?php echo esc_html((string) ($r['created_at'] ?? '')); ?></span>
                            </div>
                            <div data-no-i18n="1" class="cnm-u-xeefff2 cnm-u-x475438 cnm-u-xc09af2 cnm-u-x17d8c5"><?php echo esc_html((string) ($r['content'] ?? '')); ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Post Reply Form -->
                    <form class="cnm-doubt-reply-form cnm-u-flex cnm-u-flex-col cnm-u-gap-2" data-doubt-id="<?php echo (int) $dId; ?>">
                        <textarea class="cnm-reply-input cnm-u-w-full cnm-u-x9da40e cnm-u-x6610b1 cnm-u-xa6c68f cnm-u-x76ed9a cnm-u-x1a1048 cnm-u-x801160 cnm-u-xc5fa07 cnm-u-xeefff2 cnm-u-x58ccd1" name="reply_content" placeholder="Write a follow-up response..." rows="2"></textarea>
                        <div class="cnm-u-flex cnm-u-justify-end">
                            <button type="submit" class="cnm-u-minh-44 cnm-u-x398bc3 cnm-u-x76ed9a cnm-u-xac93c0 cnm-u-x0f094d cnm-u-x067d8a cnm-u-xeefff2 cnm-u-font-bold cnm-u-x8410c9">
                                Send Follow-up
                            </button>
                        </div>
                    </form>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (!$isParent): ?>
    <?php
    if (function_exists('cnm_enqueue_print_style')) {
        cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
    }
    if (function_exists('cnm_enqueue_print_script')) {
        cnm_enqueue_print_script('js/mentor-chat.js', 'cnm-mentor-chat', [], true);
    }
    ?>
    <!-- Direct Student <-> Mentor Chat Thread Panel -->
    <section class="cnm-learning-card" id="cnmMentorChatPanel"
             data-api-base="<?php echo esc_url(rest_url('cnm-dashboard/v1/courses/mentor-chat')); ?>"
             data-rest-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>"
             aria-label="Direct Mentor Chat">
        <div class="cnm-learning-card__head">
            <div>
                <h2 class="cnm-learning-card__title">Student &harr; Mentor Chat Thread</h2>
                <p class="cnm-learning-header__sub">Direct 1:1 thread with your academic mentor for study strategy &amp; doubt follow-ups.</p>
            </div>
        </div>

        <form id="cnmMentorNewThreadForm" class="cnm-learning-form-grid">
            <input type="text" name="title" class="cnm-learning-input" placeholder="New mentor chat topic..." required />
            <select name="subject_name" class="cnm-learning-select" aria-label="Mentor chat subject">
                <option value="Mentorship">Mentorship / Strategy</option>
                <option value="Physics">Physics</option>
                <option value="Chemistry">Chemistry</option>
                <option value="Mathematics">Mathematics</option>
                <option value="Biology">Biology</option>
            </select>
            <input type="text" name="message" class="cnm-learning-input" placeholder="Write opening question for mentor..." required />
            <button type="submit" class="cnm-learning-btn cnm-learning-btn--primary">Start Mentor Thread</button>
        </form>

        <div class="cnm-mentor-chat-layout">
            <div class="cnm-mentor-thread-list" id="cnmMentorThreadList">
                <div class="cnm-learning-empty"><p>Loading mentor threads...</p></div>
            </div>
            <div>
                <h3 class="cnm-learning-card__title" id="cnmMentorActiveTitle">Select or start a mentor thread</h3>
                <div class="cnm-mentor-messages" id="cnmMentorMessages"></div>
                <form id="cnmMentorComposerForm" class="cnm-mentor-composer">
                    <input type="text" id="cnmMentorMessageInput" class="cnm-learning-input" placeholder="Reply to your mentor..." aria-label="Reply to mentor" required />
                    <button type="submit" class="cnm-learning-btn cnm-learning-btn--primary">Send Message</button>
                </form>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Ask Concept Doubt Modal -->
    <?php if (!$isParent): ?>
    <div id="cnmConceptDoubtModal" role="dialog" aria-modal="true" aria-labelledby="cnmModalTitle" hidden class="cnm-u-x8c08ae cnm-u-xc01d9c cnm-u-xea0732 cnm-u-x25d3ba cnm-u-x6d3863 cnm-u-hidden cnm-u-items-center cnm-u-justify-center cnm-u-x872b66">
        <div class="cnm-u-x3e542b cnm-u-xe0a50d cnm-u-x96e646 cnm-u-w-full cnm-u-x5eb543 cnm-u-xab2383 cnm-u-xdb6e0e cnm-u-x0acd09 cnm-u-xe8e946">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-xeb7e85">
                <h3 id="cnmModalTitle" class="cnm-u-m-0 cnm-u-x35868d cnm-u-x6b1af0 cnm-u-x1a1048">Ask a Concept Doubt</h3>
                <button type="button" id="cnmBtnCloseConceptModal" aria-label="Close" class="cnm-u-minh-44 cnm-u-x121dd7 cnm-u-x6572da cnm-u-x067d8a cnm-u-x648508 cnm-u-x253abc cnm-u-x8410c9 cnm-u-iflex cnm-u-items-center cnm-u-justify-center">&times;</button>
            </div>

            <form id="cnmConceptDoubtForm" class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
                <div>
                    <label for="cnmDoubtLessonSelect" class="cnm-u-block cnm-u-xeefff2 cnm-u-font-bold cnm-u-x648508 cnm-u-x4feedf">Relevant Concept Lesson</label>
                    <select id="cnmDoubtLessonSelect" required class="cnm-u-w-full cnm-u-minh-44 cnm-u-x9da40e cnm-u-x6610b1 cnm-u-xe0a50d cnm-u-x76ed9a cnm-u-x1a1048 cnm-u-x966836 cnm-u-xdf6710">
                        <?php if (empty($selectableLessons)): ?>
                        <option value="1" data-course-id="1">General Theory Question</option>
                        <?php else: ?>
                        <?php foreach ($selectableLessons as $sl): ?>
                        <option value="<?php echo (int) $sl['lesson_id']; ?>" data-course-id="<?php echo (int) $sl['course_id']; ?>">
                            <?php echo esc_html($sl['course_title'] . ' · ' . $sl['lesson_title']); ?>
                        </option>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <label for="cnmDoubtTitleInput" class="cnm-u-block cnm-u-xeefff2 cnm-u-font-bold cnm-u-x648508 cnm-u-x4feedf">Question Summary</label>
                    <input type="text" id="cnmDoubtTitleInput" required maxlength="255" placeholder="e.g. Why does acceleration remain non-zero at peak height?" class="cnm-u-w-full cnm-u-minh-44 cnm-u-x9da40e cnm-u-x6610b1 cnm-u-xe0a50d cnm-u-x76ed9a cnm-u-x1a1048 cnm-u-x8ebf6e cnm-u-xdf6710">
                </div>

                <div>
                    <label for="cnmDoubtContentInput" class="cnm-u-block cnm-u-xeefff2 cnm-u-font-bold cnm-u-x648508 cnm-u-x4feedf">Detailed Explanation of Your Doubt</label>
                    <textarea id="cnmDoubtContentInput" required rows="4" placeholder="Describe where your understanding broke down or what step in the derivation is unclear..." class="cnm-u-w-full cnm-u-x9da40e cnm-u-x6610b1 cnm-u-xe0a50d cnm-u-x76ed9a cnm-u-x1a1048 cnm-u-x3ba727 cnm-u-xc5fa07 cnm-u-xdf6710 cnm-u-x58ccd1"></textarea>
                </div>

                <div id="cnmModalStatusNotice" role="status" aria-live="polite" class="cnm-u-xeefff2 cnm-u-hidden"></div>

                <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b cnm-u-mt-2">
                    <button type="button" id="cnmBtnCancelConceptModal" class="cnm-u-minh-44 cnm-u-x3c4a19 cnm-u-x6572da cnm-u-xe0a50d cnm-u-x648508 cnm-u-x76ed9a cnm-u-font-bold cnm-u-x8410c9">Cancel</button>
                    <button type="submit" id="cnmBtnSubmitConceptDoubt" class="cnm-u-minh-44 cnm-u-x89f798 cnm-u-xac93c0 cnm-u-x067d8a cnm-u-x0f094d cnm-u-x76ed9a cnm-u-font-bold cnm-u-x8410c9">Submit Concept Doubt &rarr;</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
(function() {
    'use strict';

    var REST_NONCE = <?php echo wp_json_encode($nonce); ?>;
    var SITE_URL = <?php echo wp_json_encode(site_url()); ?>;

    // Thread Toggle
    document.addEventListener('click', function(e) {
        var toggleBtn = e.target.closest('[data-thread-toggle]');
        if (toggleBtn) {
            var doubtId = toggleBtn.getAttribute('data-thread-toggle');
            var pane = document.getElementById('cnm-thread-' + doubtId);
            if (pane) {
                var isHidden = (pane.style.display === 'none' || pane.style.display === '');
                pane.style.display = isHidden ? 'block' : 'none';
            }
        }
    });

    // Modal Handling
    var openBtn = document.getElementById('cnmBtnOpenConceptDoubt');
    var modal = document.getElementById('cnmConceptDoubtModal');
    var closeBtn = document.getElementById('cnmBtnCloseConceptModal');
    var cancelBtn = document.getElementById('cnmBtnCancelConceptModal');
    var form = document.getElementById('cnmConceptDoubtForm');
    var statusEl = document.getElementById('cnmModalStatusNotice');

    function openModal() {
        if (!modal) return;
        modal.hidden = false;
        modal.style.display = 'flex';
        var titleInp = document.getElementById('cnmDoubtTitleInput');
        if (titleInp) titleInp.focus();
    }

    function closeModal() {
        if (!modal) return;
        modal.hidden = true;
        modal.style.display = 'none';
        if (statusEl) {
            statusEl.style.display = 'none';
            statusEl.textContent = '';
        }
    }

    if (openBtn) openBtn.addEventListener('click', openModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
        });
    }

    // Submit Doubt
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var select = document.getElementById('cnmDoubtLessonSelect');
            var opt = select ? select.options[select.selectedIndex] : null;
            var lessonId = select ? parseInt(select.value, 10) : 1;
            var courseId = opt ? parseInt(opt.getAttribute('data-course-id') || '1', 10) : 1;
            var title = (document.getElementById('cnmDoubtTitleInput').value || '').trim();
            var content = (document.getElementById('cnmDoubtContentInput').value || '').trim();

            if (!title || !content) {
                if (window.CNMUI) window.CNMUI.toast('Please enter both a summary title and detailed question.', 'warning');
                return;
            }

            var subBtn = document.getElementById('cnmBtnSubmitConceptDoubt');
            if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Submitting...'; }

            var actionId = 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            var payload = {
                course_id: courseId,
                lesson_id: lessonId,
                title: title,
                content: content,
                action_id: actionId,
                doubt_type: 'conceptual',
                reference_type: 'general'
            };

            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': REST_NONCE
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.success || data.doubt_id) {
                    if (typeof window.cnmCelebrateWin === 'function') {
                        window.cnmCelebrateWin({
                            title: 'Concept Doubt Logged ✓',
                            subtext: 'Faculty mentor will review and provide a structured explanation.',
                            tone: 'gold'
                        });
                    }
                    closeModal();
                    window.location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast(data.error || data.message || 'Failed to submit doubt.', 'error');
                    if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Concept Doubt →'; }
                }
            })
            .catch(function(err) {
                if (window.CNMUI) window.CNMUI.toast('Network error submitting doubt.', 'error');
                if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Concept Doubt →'; }
            });
        });
    }

    // Submit Reply Thread
    document.addEventListener('submit', function(e) {
        var replyForm = e.target.closest('.cnm-doubt-reply-form');
        if (!replyForm) return;
        e.preventDefault();

        var doubtId = replyForm.getAttribute('data-doubt-id');
        var textarea = replyForm.querySelector('.cnm-reply-input');
        var text = (textarea ? textarea.value : '').trim();
        if (!text) return;

        var subBtn = replyForm.querySelector('button[type="submit"]');
        if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Posting...'; }

        var actionId = 'rep_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);

        fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reply', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ content: text, action_id: actionId })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success || data.reply) {
                // Safe DOM append
                var list = document.getElementById('cnm-replies-' + doubtId);
                if (list) {
                    var card = document.createElement('div');
                    card.style.background = '#0B111D';
                    card.style.border = '1px solid #1E2D42';
                    card.style.borderRadius = '10px';
                    card.style.padding = '12px 14px';

                    var header = document.createElement('div');
                    header.style.display = 'flex';
                    header.style.justifyContent = 'space-between';
                    header.style.marginBottom = '6px';

                    var author = document.createElement('strong');
                    author.style.fontSize = '12px';
                    author.style.color = '#94A3B8';
                    author.textContent = 'You';

                    var time = document.createElement('span');
                    time.style.fontSize = '11px';
                    time.style.color = '#64748B';
                    time.textContent = 'Just now';

                    header.appendChild(author);
                    header.appendChild(time);

                    var body = document.createElement('div');
                    body.style.fontSize = '13px';
                    body.style.color = '#CBD5E1';
                    body.style.lineHeight = '1.5';
                    body.style.whiteSpace = 'pre-wrap';
                    body.setAttribute('data-no-i18n', '1');
                    body.textContent = text;

                    card.appendChild(header);
                    card.appendChild(body);
                    list.appendChild(card);
                    if (typeof window.cnmRenderMath === 'function') {
                        window.cnmRenderMath(card);
                    }
                }
                if (textarea) textarea.value = '';
            } else {
                if (window.CNMUI) window.CNMUI.toast(data.error || 'Failed to post reply.', 'error');
            }
            if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
        })
        .catch(function() {
            if (window.CNMUI) window.CNMUI.toast('Network error.', 'error');
            if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
        });
    });

    // Resolve / Reopen
    document.addEventListener('click', function(e) {
        var resBtn = e.target.closest('.cnm-resolve-doubt-btn');
        if (resBtn) {
            var doubtId = resBtn.getAttribute('data-doubt-id');
            var actionId = 'res_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/resolve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ action_id: actionId })
            }).then(function() { window.location.reload(); });
            return;
        }

        var reoBtn = e.target.closest('.cnm-reopen-doubt-btn');
        if (reoBtn) {
            var doubtId = reoBtn.getAttribute('data-doubt-id');
            var actionId = 'reo_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reopen', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ action_id: actionId })
            }).then(function() { window.location.reload(); });
        }
    });
})();
</script>
