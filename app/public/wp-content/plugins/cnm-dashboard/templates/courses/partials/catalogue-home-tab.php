<?php
/**
 * Partial: RECONNECT Catalogue Home Tab
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- TAB 1: RECONNECT HOME -->
<div id="cnm-reconnect-tab-home" class="cnm-reconnect-tab-panel">
    <?php
    if (function_exists('cnm_enqueue_print_style')) {
        cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
    }
    $prReport = is_array($pilotReadiness ?? null) ? $pilotReadiness : [];
    $prPilotTarget = max(1, (int) ($prReport['pilot_chapters'] ?? 35));
    $prHdVideos = (int) ($prReport['real_hd_videos'] ?? 0);
    $prStudyPacks = (int) ($prReport['study_pdfs_on_disk'] ?? 0);
    ?>
    <?php if (!empty($prReport)) : ?>
    <aside class="cnm-coverage-banner" id="cnmChapterCoverageBanner" aria-label="Chapter Content Coverage">
        <div>
            <strong>Pilot Chapter Coverage:</strong>
            <?php echo esc_html((string) $prHdVideos . '/' . (string) $prPilotTarget); ?> HD videos ready &middot;
            <?php echo esc_html((string) $prStudyPacks . '/' . (string) $prPilotTarget); ?> Study Packs &amp; formula sheets verified on disk.
            Unfinished placeholder chapters stay hidden from active launch lists until provisioned.
        </div>
        <a href="<?php echo esc_url(home_url('/dashboard/revision')); ?>" class="cnm-learning-btn">Open Revision &amp; Flashcards</a>
    </aside>
    <?php endif; ?>
    <?php if ($activityStatus === 'unavailable' || $catalogueStatus === 'unavailable'): ?>
        <!-- Fallback View when DB activity read fails (Preserves truthful state, never fakes first visit) -->
        <div class="title-row cnm-u-mb-6">
            <div>
                <div class="eyebrow cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-mb-2">CNM RECONNECT · CONCEPT LEARNING</div>
                <h1 class="cnm-fs-4xl cnm-fw-extrabold cnm-mb-2 cnm-u-color-primary">Concept Learning Workspace</h1>
                <p class="cnm-fs-body cnm-text-secondary cnm-u-m-0">Connection to study records is currently recovering. You can continue with accessible courses below.</p>
            </div>
        </div>
        <?php if (!empty($courses)): ?>
            <div class="card cnm-p-5 cnm-bg-card cnm-border cnm-radius-md cnm-u-mb-6">
                <h2 class="cnm-fs-xl cnm-mb-3">Available Courses</h2>
                <div class="cnm-u-flex cnm-u-flex-col cnm-gap-2">
                    <?php foreach ($courses as $c): ?>
                        <a href="<?php echo esc_url(site_url('/dashboard/courses/' . (int)$c['id'])); ?>" class="btn cnm-u-justify-between cnm-u-minh-44 cnm-no-underline">
                            <span><?php echo esc_html($c['title']); ?></span>
                            <span>&rsaquo;</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    <?php elseif ($isFirstVisit): ?>
        <!-- First-Visit State (Matches Approved Board 1) -->
        <div class="title-row cnm-u-mb-6">
            <div>
                <div class="eyebrow cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-mb-2" data-cnm-lex="shell.reconnect_label"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('shell.reconnect_label', (int) ($studentId ?? 0), 'LEARN · CHAPTERS & LESSONS') : 'CNM RECONNECT · CONCEPT LEARNING'); ?></div>
                <h1 data-cnm-lex="reconnect.hero.title" class="cnm-fs-4xl cnm-fw-extrabold cnm-mb-2 cnm-u-color-primary"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.hero.title', (int) ($studentId ?? 0), 'Learn Chapters Clearly') : 'Choose where to begin'); ?></h1>
                <p data-cnm-lex="reconnect.hero.sub" class="cnm-fs-body cnm-text-secondary cnm-u-m-0"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.hero.sub', (int) ($studentId ?? 0), 'Pick a subject and continue right where you stopped.') : 'Start with one subject and one concept. You can explore before rating your topics.'); ?></p>
            </div>
        </div>

        <?php $renderConceptForgeCharts(); ?>

        <div class="card cnm-u-mb-6 cnm-p-6 cnm-bg-card cnm-border cnm-radius-lg">
            <h2 class="cnm-mb-3 cnm-fs-2xl cnm-u-font-bold">What would you like to understand?</h2>
            <p class="cnm-fs-base cnm-u-color-muted cnm-mb-4">Starting from a foundational chapter builds clean conceptual understanding before timed practice.</p>
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                <?php if (empty($subjectMap)): ?>
                    <div class="cnm-p-4 cnm-u-text-center cnm-text-secondary">
                        No subjects currently assigned to your account.
                    </div>
                <?php else: ?>
                    <?php foreach ($subjectMap as $subjKey => $subjInfo):
                        $subjName = $subjInfo['name'] ?? 'Subject';
                        $iconKey = $subjInfo['icon_key'] ?? 'physics';
                        $targetCourse = $subjInfo['primary_course'] ?? null;
                        $targetCourseId = $targetCourse ? (int) $targetCourse['id'] : 0;
                        $subjUrl = $targetCourseId > 0
                            ? site_url('/dashboard/courses/' . $targetCourseId)
                            : site_url('/dashboard/courses?subject=' . rawurlencode($subjInfo['key'] ?? ''));

                        $isPublished = !empty($subjInfo['content_published']);
                        $borderCol = match ($iconKey) {
                            'chemistry' => 'rgba(192,132,252,0.35)',
                            'mathematics', 'math' => 'rgba(96,165,250,0.35)',
                            'biology' => 'rgba(74,222,128,0.35)',
                            default => 'rgba(56,189,248,0.35)',
                        };
                        $bgTint = match ($iconKey) {
                            'chemistry' => 'rgba(192,132,252,0.08)',
                            'mathematics', 'math' => 'rgba(96,165,250,0.08)',
                            'biology' => 'rgba(74,222,128,0.08)',
                            default => 'rgba(56,189,248,0.08)',
                        };
                        $textCol = match ($iconKey) {
                            'chemistry' => '#c084fc',
                            'mathematics', 'math' => '#60a5fa',
                            'biology' => '#4ade80',
                            default => '#38bdf8',
                        };
                    ?>
                        <a href="<?php echo esc_url($subjUrl); ?>" class="cnm-subject-start-row cnm-fv-subject-card" data-rcx-subj="<?php echo esc_attr(strtolower((string) $subjName)); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; background: var(--cnm-surface-card); border: 1px solid <?php echo esc_attr($borderCol); ?>; border-radius: 10px; text-decoration: none; color: var(--cnm-ink-primary); min-height: 56px; transition: border-color 0.2s ease;">
                            <span class="cnm-u-flex cnm-u-items-center cnm-gap-3 cnm-u-font-semi cnm-fs-lg">
                                <span style="width: 36px; height: 36px; border-radius: 8px; background: <?php echo esc_attr($bgTint); ?>; color: <?php echo esc_attr($textCol); ?>; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                    <?php echo $renderReconnectSvg($iconKey); ?>
                                </span>
                                <span>
                                    <span><?php echo esc_html($subjName); ?></span>
                                    <?php if (!$isPublished): ?>
                                        <span class="cnm-u-block cnm-fs-sm cnm-u-text-warning cnm-fw-normal cnm-mt-1">Curriculum in preparation · Published lessons coming soon</span>
                                    <?php endif; ?>
                                </span>
                            </span>
                            <span class="cnm-text-secondary cnm-fs-2xl">&rsaquo;</span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($has_reconnect_entitlement) && in_array($target_exam ?? '', ['JEE', 'NEET'], true)): ?>
                <p class="mini cnm-mt-3 cnm-text-secondary cnm-fs-md">Showing subjects included in your access.</p>
            <?php elseif (!empty($has_reconnect_entitlement)): ?>
                <p class="mini cnm-mt-3 cnm-text-secondary cnm-fs-md">Target exam not configured. Showing available subjects.</p>
            <?php elseif (!empty($courses)): ?>
                <p class="mini cnm-mt-3 cnm-text-secondary cnm-fs-md">Showing subjects for your enrolled courses.</p>
            <?php else: ?>
                <p class="mini cnm-mt-3 cnm-text-secondary cnm-fs-md">No active course entitlements found.</p>
            <?php endif; ?>
        </div>

        <div class="cnm-progressive-drawer" id="cnmRcxFvExploreDrawer" data-drawer-id="rcx-fv-explore">
            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmRcxFvExploreDrawerBody">
                <span class="cnm-progressive-drawer__label">Explore Chapter Mastery Constellation &amp; Syllabus Overview</span>
                <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
            </button>
            <div class="cnm-progressive-drawer__body" id="cnmRcxFvExploreDrawerBody">
                <?php $renderMomentumStrip(); ?>

                <?php $renderConstellationSection('fv'); ?>

                <?php if (!empty($unmappedCourses)): ?>
                    <!-- Foundational Concept Modules -->
                    <div class="cnm-unmapped-courses-area cnm-u-mb-6">
                        <h3 class="cnm-fs-body cnm-u-font-bold cnm-text-secondary cnm-mb-2">Foundational Concept Modules</h3>
                        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                            <?php foreach ($unmappedCourses as $uc):
                                $ucCleanTitle = $cleanRcxLabel((string) ($uc['title'] ?? ''), 'Concept Module');
                            ?>
                                <div class="cnm-rcx-module-row cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-card-sm cnm-bg-canvas cnm-border cnm-radius-md cnm-u-gap-3 cnm-u-flex-wrap" data-rcx-search="<?php echo esc_attr(strtolower($ucCleanTitle)); ?>">
                                    <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
                                        <span class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-sm cnm-bg-info-soft cnm-u-text-info cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">
                                            <?php echo $renderReconnectSvg('unmapped'); ?>
                                        </span>
                                        <div>
                                            <strong class="cnm-u-color-primary cnm-fs-base"><?php echo esc_html($ucCleanTitle); ?></strong>
                                            <div class="cnm-fs-xs cnm-text-muted cnm-mt-1">Concept module &middot; <?php echo (int) $uc['chapters_count']; ?> chapter<?php echo (int) $uc['chapters_count'] === 1 ? '' : 's'; ?></div>
                                        </div>
                                    </div>
                                    <a href="<?php echo esc_url($uc['course_url']); ?>" class="btn cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-u-color-primary cnm-border cnm-no-underline cnm-radius-ctrl cnm-u-iflex cnm-u-items-center">
                                        Explore module &rsaquo;
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card cnm-u-mb-6 cnm-p-5 cnm-bg-card cnm-border cnm-radius-lg cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-4">
            <div>
                <h2 class="cnm-mb-2 cnm-fs-xl cnm-u-font-bold">Need help choosing?</h2>
                <p class="mini cnm-u-m-0 cnm-text-secondary cnm-fs-md">Your topic ratings and study plan can help you choose a starting point.</p>
            </div>
            <div class="cnm-u-flex cnm-gap-3 cnm-u-items-center cnm-u-flex-wrap">
                <a href="<?php echo esc_url(site_url('/dashboard/refocus/rank-snapshot')); ?>" class="btn cnm-u-minh-44 cnm-pad-btn cnm-fs-base">Open Rank Snapshot</a>
                <?php if (!empty($chapterMapUrl)): ?>
                    <a href="<?php echo esc_url($chapterMapUrl); ?>" class="cnm-u-text-info cnm-fs-md cnm-underline">Browse all available chapters</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- How a Lesson Works (Desktop Grid / Mobile Details) -->
        <div class="card cnm-mb-6 cnm-p-6 cnm-bg-card cnm-border cnm-radius-lg">
            <h2 class="cnm-mb-4 cnm-fs-xl cnm-u-font-bold">How a lesson works</h2>
            <div class="cnm-desktop-how-works cnm-u-grid cnm-grid-auto-md cnm-u-gap-4">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-bg-page cnm-p-3 cnm-radius-md cnm-border">
                    <span class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-border-gold cnm-u-text-gold cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fw-extrabold cnm-fs-base cnm-u-shrink-0">1</span>
                    <span class="cnm-u-color-primary cnm-fs-base cnm-fw-medium">Watch the animated explanation</span>
                </div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-bg-page cnm-p-3 cnm-radius-md cnm-border">
                    <span class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-border-gold cnm-u-text-gold cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fw-extrabold cnm-fs-base cnm-u-shrink-0">2</span>
                    <span class="cnm-u-color-primary cnm-fs-base cnm-fw-medium">Explore the visual</span>
                </div>
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3 cnm-bg-page cnm-p-3 cnm-radius-md cnm-border">
                    <span class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-border-gold cnm-u-text-gold cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fw-extrabold cnm-fs-base cnm-u-shrink-0">3</span>
                    <span class="cnm-u-color-primary cnm-fs-base cnm-fw-medium">Check the concept</span>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- Returning-Student State (Matches Approved Board 2) -->
        <div class="title-row cnm-u-mb-5">
            <div>
                <div class="eyebrow cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-tracking-widest cnm-uppercase cnm-mb-2">CNM RECONNECT · CONCEPT LEARNING</div>
                <h1 class="cnm-fs-4xl cnm-fw-extrabold cnm-mb-2 cnm-u-color-primary">Build a clear understanding</h1>
                <p class="cnm-fs-body cnm-text-secondary cnm-u-m-0">Animated lessons, visual explanations and checks that help ideas make sense.</p>
            </div>
        </div>

        <?php $renderConceptForgeCharts(); ?>

        <?php if (($resume_status ?? 'ok') === 'unavailable'): ?>
            <!-- Resume Selection Unavailable Banner (Honest failure state) -->
            <section class="card cnm-resume-unavailable-card cnm-u-mb-6 cnm-p-5 cnm-bg-card cnm-border-error cnm-radius-lg">
                <div class="cnm-u-flex cnm-u-items-center cnm-gap-3">
                    <span class="cnm-u-text-error cnm-u-iflex cnm-u-items-center cnm-fs-2xl"><?php echo $renderReconnectSvg('info'); ?></span>
                    <div>
                        <strong class="cnm-u-color-primary cnm-fs-body">Continue Learning is temporarily unavailable.</strong>
                        <p class="cnm-mt-1 cnm-text-secondary cnm-fs-md">Your saved learning progress is safe and will reappear shortly. You can continue exploring your subjects below.</p>
                    </div>
                </div>
            </section>
        <?php elseif ($continueLesson):
            $resumeSec = (int) ($continueLesson['resume_position_seconds'] ?? $continueLesson['last_position_seconds'] ?? 0);
            $durSec = max(1, (int) ($continueLesson['duration_seconds'] ?? 600));
            $resumePct = $durSec > 0 ? min(100, max($resumeSec > 0 ? 3 : 0, (int) round(($resumeSec / $durSec) * 100))) : 0;
            $heroLessonTitle = $cleanRcxLabel((string) ($continueLesson['title'] ?? 'Concept Lesson'), 'Concept Lesson');
            $heroSectionTitle = $cleanRcxLabel((string) ($continueLesson['section_title'] ?? ''), 'Concept Chapter', true);
            $heroSubjectRaw = trim((string) ($continueLesson['subject_name'] ?? 'Physics'));
            $heroSubjectName = ($heroSubjectRaw === '' || strcasecmp($heroSubjectRaw, 'General') === 0) ? 'Concept Module' : $heroSubjectRaw;
            $lessonUrl = site_url('/dashboard/courses/lesson/' . (int) $continueLesson['id']);
            $exactMomentUrl = $resumeSec > 0 ? add_query_arg('t', $resumeSec, $lessonUrl) : $lessonUrl;
            $focusBlockArgs = [
                'preset'    => 25,
                'lesson_id' => (int) $continueLesson['id'],
                'return_to' => 'reconnect_home',
            ];
            if (empty($isParentReadOnly)) {
                $focusBlockArgs['topic'] = function_exists('mb_substr') ? mb_substr($heroLessonTitle, 0, 80) : substr($heroLessonTitle, 0, 80);
            }
            $focusBlockUrl = add_query_arg($focusBlockArgs, site_url('/dashboard/refocus/focus-blocks'));
        ?>
            <!-- CONTINUE LEARNING Glassmorphic "Resume Exact Moment" Hero Banner (#1 Concept Step) -->
            <section class="card cnm-rcx-hero-glass cnm-u-mb-6 cnm-p-6" id="cnm-reconnect-continue-card">
                <div class="cnm-u-grid cnm-grid-auto-lg cnm-u-gap-6 cnm-u-items-center">
                    <div class="cnm-concept-stage-visual cnm-rcx-stage-preview">
                        <?php if (!empty($continueLesson['thumbnail_url'])): ?>
                            <img src="<?php echo esc_url($continueLesson['thumbnail_url']); ?>" alt="Concept stage preview" class="cnm-max-w-full cnm-radius-ctrl cnm-max-h-sm cnm-object-cover">
                        <?php else: ?>
                            <span class="cnm-rcx-stage-pill"><?php echo esc_html(strtoupper($heroSubjectName) . ' · CONCEPT STAGE'); ?></span>
                            <svg class="cnm-rcx-stage-wave" viewBox="0 0 240 64" fill="none" aria-hidden="true">
                                <ellipse cx="120" cy="32" rx="92" ry="18" stroke="rgba(56,189,248,0.22)" stroke-width="1.2" transform="rotate(-8 120 32)"/>
                                <ellipse cx="120" cy="32" rx="76" ry="14" stroke="rgba(242,184,75,0.22)" stroke-width="1.2" transform="rotate(10 120 32)"/>
                                <path d="M12 44 C 52 14, 98 54, 144 26 S 208 42, 228 20" stroke="rgba(56,189,248,0.34)" stroke-width="1.5" stroke-linecap="round"/>
                            </svg>
                            <div class="cnm-rcx-stage-play" aria-hidden="true">
                                <?php echo $renderReconnectSvg('play'); ?>
                            </div>
                            <div class="cnm-rcx-stage-eyebrow">EXACT MOMENT SAVED</div>
                            <div class="cnm-rcx-stage-sub">Deep-linked at <?php echo esc_html($formatMmSs($resumeSec)); ?> &middot; <?php echo (int) $resumePct; ?>% elapsed</div>
                            <div class="cnm-rcx-stage-timeline" aria-hidden="true">
                                <div class="cnm-rcx-stage-timeline-fill" style="width: <?php echo (int) $resumePct; ?>%;"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-mb-2">
                            <span class="tag gold cnm-u-ib cnm-fs-xs cnm-pad-badge cnm-u-font-bold cnm-tracking-wider">CONTINUE LEARNING</span>
                            <span class="cnm-rcx-roi-badge is-cyan">⚡ Resume Exact Moment · <?php echo esc_html($formatMmSs($resumeSec)); ?></span>
                        </div>
                        <h2 id="cnm-reconnect-hero-title" class="cnm-mb-2 cnm-fs-2xl cnm-fw-extrabold cnm-u-color-primary"><?php echo esc_html($heroLessonTitle); ?></h2>
                        <p class="mini cnm-mb-3 cnm-text-secondary cnm-fs-base">
                            <?php echo esc_html($heroSubjectName . ($heroSectionTitle !== '' ? (' · ' . $heroSectionTitle) : '')); ?>
                        </p>
                        <div class="cnm-fs-md cnm-u-color-primary cnm-mb-2 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-u-flex-wrap">
                            <span class="cnm-u-iflex cnm-u-items-center cnm-gap-2">
                                <span class="cnm-u-text-gold cnm-u-iflex cnm-u-items-center"><?php echo $renderReconnectSvg('play'); ?></span>
                                <span class="cnm-rcx-tabular cnm-u-font-semi">Resume at <?php echo esc_html($formatMmSs($resumeSec)); ?> of <?php echo esc_html($formatMmSs($durSec)); ?></span>
                            </span>
                            <span class="cnm-rcx-tabular cnm-fs-sm cnm-text-muted cnm-u-font-bold"><?php echo (int) $resumePct; ?>% through lecture</span>
                        </div>
                        <div class="cnm-rcx-moment-track cnm-u-mb-3" role="progressbar" aria-valuenow="<?php echo (int) $resumePct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Lecture playback progress">
                            <div class="cnm-rcx-moment-fill" style="width: <?php echo (int) $resumePct; ?>%;"></div>
                        </div>
                        <p class="cnm-fs-md cnm-u-color-muted cnm-mb-3">Saved at <?php echo esc_html($formatMmSs($resumeSec)); ?> (<?php echo (int) $resumePct; ?>% covered) &middot; complete this lesson to unlock the concept check.</p>
                        <?php if (!empty($linked_mission)): ?>
                            <div class="cnm-fs-md cnm-text-secondary cnm-mb-3 cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="cnm-u-text-info cnm-u-iflex cnm-u-items-center"><?php echo $renderReconnectSvg('calendar'); ?></span>
                                <span>Linked to today's mission</span>
                                <a href="<?php echo esc_url($linked_mission['view_url']); ?>" class="cnm-u-text-info cnm-underline cnm-ml-1">View mission</a>
                            </div>
                        <?php else: ?>
                            <div class="cnm-u-mb-3"></div>
                        <?php endif; ?>
                        <div class="cnm-rcx-hero-actions">
                            <a href="<?php echo esc_url($exactMomentUrl); ?>" id="cnm-btn-resume-exact-moment" class="btn primary cnm-rcx-primary-cta cnm-u-minh-44 cnm-pad-btn cnm-fs-base cnm-fw-extrabold cnm-u-iflex cnm-u-items-center cnm-u-gap-2">
                                ▶ <?php echo $resumeSec > 0 ? ('Open lesson · Resume ' . esc_html($formatMmSs($resumeSec))) : 'Open lesson'; ?>
                            </a>
                            <a href="<?php echo esc_url($focusBlockUrl); ?>" class="btn cnm-u-minh-44 cnm-pad-btn cnm-fs-md cnm-u-iflex cnm-u-items-center cnm-u-gap-2">
                                <?php echo $renderReconnectSvg('focus'); ?> Study in a Focus Block
                            </a>
                            <?php if ($resumeSec > 0): ?>
                                <a href="<?php echo esc_url($lessonUrl); ?>" class="cnm-rcx-restart-link">Start from 00:00</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- Quick Concept Search Bar -->
        <div class="cnm-u-mb-5">
            <div class="cnm-relative cnm-u-flex cnm-u-items-center">
                <span class="cnm-absolute cnm-left-sm cnm-top-0 cnm-transition-transform cnm-u-color-muted cnm-pointer-none">
                    <?php echo $renderReconnectSvg('search'); ?>
                </span>
                <input type="search" id="cnm-home-concept-search" placeholder="Find a concept or chapter..." aria-label="Find a concept or chapter" class="cnm-u-w-full cnm-box-border cnm-bg-card cnm-u-color-primary cnm-border cnm-radius-md cnm-pad-card-sm cnm-fs-base cnm-min-h-touch">
            </div>
            <div id="cnm-home-search-status" class="cnm-home-search-bar-status cnm-u-hidden" aria-live="polite">
                <span id="cnm-home-search-count"></span>
                <button type="button" id="cnm-home-search-open-lib" class="cnm-home-search-lib-btn">Search full Concept Library &rarr;</button>
            </div>
        </div>

        <!-- Drawer 1: Momentum, Mastery Constellation, Your Subjects & Foundational Modules -->
        <div class="cnm-progressive-drawer" id="cnmRcxExploreSubjectsDrawer" data-drawer-id="rcx-explore-subjects">
            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmRcxExploreSubjectsDrawerBody">
                <span class="cnm-progressive-drawer__label">Explore All Subjects, Chapter Mastery Constellation &amp; Momentum (<?php echo count($subjectMap); ?> subjects)</span>
                <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
            </button>
            <div class="cnm-progressive-drawer__body" id="cnmRcxExploreSubjectsDrawerBody">
                <?php $renderMomentumStrip(); ?>

                <?php $renderConstellationSection('returning'); ?>

                <!-- Your Subjects Section (Canonical Subjects) -->
        <?php
        $subjCount = count($subjectMap);
        $subjColsClass = $subjCount >= 3 ? 'is-3col' : ($subjCount === 2 ? 'is-2col' : 'is-1col');
        ?>
        <div class="section-head cnm-mb-3">
            <h2 class="cnm-fs-2xl cnm-u-font-bold">Your subjects</h2>
        </div>
        <div class="cnm-rcx-subjects-grid <?php echo esc_attr($subjColsClass); ?> cnm-mb-6">
            <?php foreach ($subjectMap as $subjKey => $subjInfo):
                $subjName = $subjInfo['name'] ?? 'Subject';
                $subjFilterKey = strtolower((string) $subjName);
                $iconKey = $subjInfo['icon_key'] ?? 'physics';
                $targetCourse = $subjInfo['primary_course'] ?? null;
                $targetCourseId = $targetCourse ? (int) $targetCourse['id'] : 0;
                $subjUrl = $targetCourseId > 0
                    ? site_url('/dashboard/courses/' . $targetCourseId)
                    : site_url('/dashboard/courses?subject=' . rawurlencode($subjInfo['key'] ?? ''));
                $isPublished = !empty($subjInfo['content_published']);
                $sTel = $subjectTelemetry[$subjFilterKey] ?? ['total_lessons' => 0, 'viewed_lessons' => 0, 'total_seconds' => 0];
                $sTotalLessons = (int) ($sTel['total_lessons'] ?? 0);
                $sViewedLessons = (int) ($sTel['viewed_lessons'] ?? 0);
                $sPct = $sTotalLessons > 0 ? min(100, (int) round(($sViewedLessons / $sTotalLessons) * 100)) : 0;
                $sEstMin = (int) ($sTel['total_seconds'] ?? 0) > 0 ? max(1, (int) ceil(((int) $sTel['total_seconds']) / 60)) : 0;
                $sRingCol = ($sPct >= 100 && $sTotalLessons > 0) ? '#34D399' : ($sPct > 0 ? '#F2B84B' : '#38BDF8');
            ?>
                <div class="card cnm-rcx-subject-card cnm-p-4 cnm-bg-card cnm-border cnm-radius-md cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-gap-3" data-rcx-subj="<?php echo esc_attr($subjFilterKey); ?>" data-rcx-search="<?php echo esc_attr($subjFilterKey); ?>">
                    <div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-gap-2">
                            <div class="cnm-min-w-0">
                                <span class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-mb-1">
                                    <span class="cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-text-info"><?php echo $renderReconnectSvg($iconKey); ?></span>
                                    <strong class="cnm-fs-lg cnm-u-color-primary"><?php echo esc_html($subjName); ?></strong>
                                </span>
                                <span class="mini cnm-rcx-tabular cnm-text-secondary cnm-u-block">
                                    <?php if ($isPublished): ?>
                                        <?php echo (int) $subjInfo['chapters_count']; ?> chapter<?php echo (int) $subjInfo['chapters_count'] === 1 ? '' : 's'; ?> &middot; <?php echo esc_html($sViewedLessons . '/' . $sTotalLessons . ' viewed'); ?>
                                    <?php else: ?>
                                        <span class="cnm-text-muted">Upcoming subject track</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <?php if ($isPublished): ?>
                                <?php echo $renderProgressRingSvg($sPct, $sRingCol); ?>
                            <?php endif; ?>
                        </div>
                        <div class="cnm-rcx-roi-row cnm-u-mt-3">
                            <?php if ($isPublished): ?>
                                <span class="cnm-rcx-roi-badge">⚡ High-Yield Core</span>
                                <span class="cnm-rcx-roi-badge is-cyan"><?php echo $sEstMin > 0 ? esc_html('~' . $sEstMin . 'm total') : 'Self-paced'; ?></span>
                            <?php else: ?>
                                <span class="cnm-rcx-roi-badge is-muted">Curriculum in preparation</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <a href="<?php echo esc_url($subjUrl); ?>" class="btn cnm-u-w-full cnm-u-justify-center cnm-u-minh-44 cnm-fs-md cnm-box-border">
                        <?php echo $isPublished ? 'Browse chapters &rsaquo;' : 'View subject status &rsaquo;'; ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($unmappedCourses)): ?>
            <!-- Foundational Concept Modules -->
            <div class="cnm-unmapped-courses-area cnm-mb-6">
                <h3 class="cnm-fs-body cnm-u-font-bold cnm-text-secondary cnm-mb-2">Foundational Concept Modules</h3>
                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                    <?php foreach ($unmappedCourses as $uc):
                        $ucCleanTitle = $cleanRcxLabel((string) ($uc['title'] ?? ''), 'Concept Module');
                    ?>
                        <div class="cnm-rcx-module-row cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-card-sm cnm-bg-canvas cnm-border cnm-radius-md cnm-u-gap-3 cnm-u-flex-wrap" data-rcx-search="<?php echo esc_attr(strtolower($ucCleanTitle)); ?>">
                            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
                                <span class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-sm cnm-bg-info-soft cnm-u-text-info cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-shrink-0">
                                    <?php echo $renderReconnectSvg('unmapped'); ?>
                                </span>
                                <div>
                                    <strong class="cnm-u-color-primary cnm-fs-base"><?php echo esc_html($ucCleanTitle); ?></strong>
                                    <div class="cnm-fs-xs cnm-text-muted cnm-mt-1">Concept module &middot; <?php echo (int) $uc['chapters_count']; ?> chapter<?php echo (int) $uc['chapters_count'] === 1 ? '' : 's'; ?></div>
                                </div>
                            </div>
                            <a href="<?php echo esc_url($uc['course_url']); ?>" class="btn cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-u-color-primary cnm-border cnm-no-underline cnm-radius-ctrl cnm-u-iflex cnm-u-items-center">
                                Explore module &rsaquo;
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
            </div>
        </div>

        <!-- Drawer 2: Revisit with a Purpose Section -->
        <div class="cnm-progressive-drawer" id="cnmRcxRevisitDrawer" data-drawer-id="rcx-revisit">
            <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" aria-controls="cnmRcxRevisitDrawerBody">
                <span class="cnm-progressive-drawer__label">Revisit with a Purpose (Saved Moments &amp; Doubts)</span>
                <span class="cnm-progressive-drawer__caret" aria-hidden="true">Expand &#9662;</span>
            </button>
            <div class="cnm-progressive-drawer__body" id="cnmRcxRevisitDrawerBody">
                <div class="section-head cnm-mb-3">
                    <h2 class="cnm-fs-2xl cnm-u-font-bold">Revisit with a purpose</h2>
                </div>
        <div class="card cnm-p-4 cnm-mb-6 cnm-bg-card cnm-border cnm-radius-lg cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <?php if ($bookmarksStatus === 'unavailable'): ?>
                <div class="cnm-pad-card-sm cnm-bg-gold-soft cnm-border-warning cnm-radius-ctrl cnm-u-text-warning cnm-fs-md">
                    Saved moments temporarily unavailable.
                </div>
            <?php elseif (!empty($recentBookmarks)): ?>
                <?php foreach (array_slice($recentBookmarks, 0, 2) as $bm):
                    $bmSec = (int) ($bm['timestamp_seconds'] ?? 0);
                    $bmUrl = site_url('/dashboard/courses/lesson/' . (int) $bm['lesson_id'] . '?t=' . $bmSec);
                    $bmDisplayTitle = trim((string) ($bm['display_title'] ?? ''));
                    if ($bmDisplayTitle === '') {
                        $bmDisplayTitle = $cleanRcxLabel((string) ($bm['title'] ?? ''), 'Saved moment');
                    }
                    $bmTimeStr = $formatMmSs($bmSec);
                    $bmTitleEndsWithTime = ($bmTimeStr !== '' && substr($bmDisplayTitle, -strlen($bmTimeStr)) === $bmTimeStr);
                    $isUpNextAbove = ($continueLesson && (int) ($bm['lesson_id'] ?? 0) === (int) ($continueLesson['id'] ?? 0) && $bmSec === ($resumeSec ?? -1));
                ?>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-card-sm cnm-bg-page cnm-border cnm-radius-ctrl cnm-u-gap-3 cnm-u-flex-wrap">
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2">
                            <span class="cnm-u-text-gold cnm-u-iflex cnm-u-items-center"><?php echo $renderReconnectSvg('play'); ?></span>
                            <strong class="cnm-u-color-primary cnm-fs-base"><?php echo esc_html($bmDisplayTitle); ?></strong>
                            <span class="mini cnm-rcx-tabular cnm-text-secondary"><?php echo $bmTitleEndsWithTime ? 'Saved video moment' : ('Saved video moment &middot; ' . esc_html($bmTimeStr)); ?></span>
                            <?php if ($isUpNextAbove): ?>
                                <span class="cnm-rcx-roi-badge is-cyan">Up next above</span>
                            <?php endif; ?>
                        </div>
                        <a href="<?php echo esc_url($bmUrl); ?>" class="btn cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-u-iflex cnm-u-items-center">Open moment &rsaquo;</a>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (empty($isParentReadOnly)): ?>
                <?php if ($doubtsStatus === 'unavailable'): ?>
                    <div class="cnm-pad-card-sm cnm-bg-gold-soft cnm-border-warning cnm-radius-ctrl cnm-u-text-warning cnm-fs-md">
                        Recent doubts temporarily unavailable.
                    </div>
                <?php elseif (!empty($recentDoubts)): ?>
                    <?php foreach (array_slice($recentDoubts, 0, 2) as $dt):
                        $dtSec = (int) ($dt['timestamp_seconds'] ?? 0);
                        $dtUrl = site_url('/dashboard/courses/lesson/' . (int) $dt['lesson_id'] . '?t=' . $dtSec . '&open_drawer=doubts');
                        $dtRawText = trim((string) ($dt['title'] ?? ''));
                        if ($dtRawText === '') {
                            $dtRawText = trim((string) ($dt['content'] ?? ''));
                        }
                        if ($dtRawText === '') {
                            $dtRawText = trim((string) ($dt['question_text'] ?? ''));
                        }
                        $dtDisplayText = $cleanRcxLabel($dtRawText, 'Concept doubt');
                        $dtStatusRaw = strtolower(trim((string) ($dt['status'] ?? 'open')));
                        if ($dtStatusRaw === 'resolved') {
                            $dtBadgeLabel = 'Resolved';
                            $dtBadgeClass = 'is-emerald';
                        } elseif ($dtStatusRaw === 'answered') {
                            $dtBadgeLabel = 'Answered';
                            $dtBadgeClass = '';
                        } else {
                            $dtBadgeLabel = 'Open';
                            $dtBadgeClass = 'is-cyan';
                        }
                    ?>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-pad-card-sm cnm-bg-page cnm-border cnm-radius-ctrl cnm-u-gap-3 cnm-u-flex-wrap">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2">
                                <span class="cnm-u-text-info cnm-u-iflex cnm-u-items-center"><?php echo $renderReconnectSvg('question'); ?></span>
                                <strong class="cnm-u-color-primary cnm-fs-base"><?php echo esc_html(wp_trim_words($dtDisplayText, 10)); ?></strong>
                                <span class="cnm-rcx-roi-badge <?php echo esc_attr($dtBadgeClass); ?>"><?php echo esc_html($dtBadgeLabel); ?></span>
                                <span class="mini cnm-rcx-tabular cnm-text-muted"><?php echo esc_html($formatMmSs($dtSec)); ?></span>
                            </div>
                            <a href="<?php echo esc_url($dtUrl); ?>" class="btn cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-u-iflex cnm-u-items-center">Revisit concept &rsaquo;</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($bookmarksStatus === 'ok' && (!empty($isParentReadOnly) || $doubtsStatus === 'ok') && empty($recentBookmarks) && (!empty($isParentReadOnly) || empty($recentDoubts))): ?>
                <p class="mini cnm-u-m-0 cnm-text-secondary">
                    <?php echo !empty($isParentReadOnly)
                        ? 'No saved moments recorded yet. Starred video moments appear here.'
                        : 'No saved moments or doubts recorded yet. Star video moments while watching lessons to save them here.'; ?>
                </p>
            <?php endif; ?>

            <div class="cnm-mt-2">
                <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" id="cnm-home-view-revisit-list-link" class="cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn-sm cnm-ml-1 cnm-radius-ctrl cnm-u-text-info cnm-fs-md cnm-u-font-semi cnm-no-underline cnm-u-iflex cnm-u-items-center cnm-u-gap-1 cnm-box-border">
                    View My Revisit List &rsaquo;
                </a>
            </div>
        </div>
            </div>
        </div>
    <?php endif; ?>
</div>
