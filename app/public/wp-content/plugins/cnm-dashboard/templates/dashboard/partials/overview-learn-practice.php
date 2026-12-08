<?php
/**
 * Partial: Overview Learn, Practice, Plan, Embedded Test/Planner & Settings Sub-Panes
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- 3. LEARN SCREEN (RECONNECT Hub) -->
<div class="cnm-content-page" id="page-learn">
    <div class="title-row">
        <div><div class="eyebrow">RECONNECT</div><h1>Understand the idea.</h1><p>Pick up where you left off, or explore a chapter.</p></div>
        <div class="date cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap cnm-u-items-center">
            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>">Formula Library &nearr;</a>
            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>">Revisit Queue &nearr;</a>
            <a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>">Browse full catalogue →</a>
        </div>
    </div>
    <div class="cnm-subpane-telemetry-strip" id="cnmLearnQuickStrip" role="region" aria-label="RECONNECT Concept Learning Telemetry">
        <div class="cnm-subpane-stat-pill"><span class="cnm-subpane-stat-kicker">ENROLLED COURSES</span><strong><?php echo count($dto->accessibleCourses ?? []); ?> Active Tracks</strong></div>
        <div class="cnm-subpane-stat-pill"><span class="cnm-subpane-stat-kicker">SYLLABUS PROGRESS</span><strong><?php echo count($dto->courseProgress ?? []); ?> Topics Logged</strong></div>
        <div class="cnm-subpane-stat-pill"><span class="cnm-subpane-stat-kicker">NEXT LESSON</span><strong><?php echo !empty($dto->savedLessonProgress['lesson_title']) ? esc_html($dto->savedLessonProgress['lesson_title']) : 'Ready to Launch'; ?></strong></div>
    </div>
    <?php if (!empty($dto->savedLessonProgress)): $slp = $dto->savedLessonProgress; $lPct = min(100, max(0, (float) ($slp['progress_percent'] ?? 0))); ?>
        <section class="card hero cnm-u-mb-6"><div class="eyebrow">CONTINUE LEARNING</div><h2><?php echo esc_html($slp['lesson_title'] ?? 'Resume Lesson'); ?></h2><p><?php echo esc_html($slp['course_title'] ?? 'Course'); ?> · Lesson <?php echo (int) ($slp['lesson_index'] ?? 1); ?> of <?php echo (int) ($slp['total_lessons'] ?? 1); ?> · <?php echo round($lPct); ?>% completed</p><div class="bar cnm-s-maxw-400px cnm-s-m-12px-0"><i style="width: <?php echo esc_attr($lPct); ?>%"></i></div><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . (int) $slp['lesson_id'])); ?>">Resume lesson →</a></section>
    <?php elseif (!empty($dto->startingLesson)): $stl = $dto->startingLesson; ?>
        <section class="card hero cnm-u-mb-6"><div class="eyebrow">START LEARNING</div><h2><?php echo esc_html($stl['lesson_title'] ?? 'First Lesson'); ?></h2><p><?php echo esc_html($stl['course_title'] ?? 'Course'); ?> · Lesson <?php echo (int) ($stl['lesson_index'] ?? 1); ?> of <?php echo (int) ($stl['total_lessons'] ?? 1); ?></p><p class="mini cnm-s-m-8px-0-12px-0">Begin your curriculum with your first entitled lesson.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . (int) $stl['lesson_id'])); ?>">Start lesson →</a></section>
    <?php endif; ?>
    <div class="title-row cnm-u-mt-4 cnm-u-mb-3"><div><h2 class="cnm-s-fs-16px cnm-u-font-bold cnm-u-m-0">Enrolled Courses</h2><p class="mini cnm-s-m-2px-0-0-0">Browse modules and explore course outlines.</p></div></div>
    <div class="courses">
        <?php if (!empty($dto->accessibleCourses)):
            $visibleAccessibleCourses = array_values(array_filter($dto->accessibleCourses, static fn($c): bool => !\CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow((array) $c)));
            $titleCounts = array_count_values(array_map(fn($c) => trim(is_array($c) ? ($c['title'] ?? '') : ($c->title ?? '')), $visibleAccessibleCourses));
            foreach (array_slice($visibleAccessibleCourses, 0, 6) as $crs):
                $crsId = is_array($crs) ? (int) ($crs['id'] ?? 0) : (int) ($crs->id ?? 0);
                $rawTitle = trim((string) (is_array($crs) ? ($crs['title'] ?? 'Course') : ($crs->title ?? 'Course')));
                $hasCollision = ($titleCounts[$rawTitle] ?? 0) > 1;
                $crsTitle = $hasCollision ? "{$rawTitle} (#{$crsId})" : $rawTitle;
                $prodCode = is_array($crs) ? ($crs['product_code'] ?? 'RECONNECT') : ($crs->product_code ?? 'RECONNECT');
                $subjName = is_array($crs) ? ($crs['subject_name'] ?? null) : ($crs->subject_name ?? null);
                $subj = !empty($subjName) ? $subjName : strtoupper($prodCode);
                $clsLvl = is_array($crs) ? ($crs['class_level'] ?? null) : ($crs->class_level ?? null);
                $subText = !empty($clsLvl) ? "{$subj} · Class {$clsLvl}" : $subj;
                $slug = is_array($crs) ? ($crs['slug'] ?? '') : ($crs->slug ?? '');
                if ($hasCollision && !empty($slug)) { $subText .= ' · ' . esc_html($slug); }
                $prog = min(100, max(0, (float) (is_array($crs) ? ($crs['progress_percent'] ?? 0) : ($crs->progress_percent ?? 0))));
                $initialsCrs = mb_substr($rawTitle, 0, 3);
        ?>
            <article class="card course">
                <div class="course-art"><?php echo esc_html($initialsCrs); ?></div><small><?php echo esc_html($subText); ?></small><h3><?php echo esc_html($crsTitle); ?></h3>
                <p class="mini"><?php echo $prog > 0 ? esc_html(round($prog) . '% completed') : 'Ready when you are'; ?></p>
                <div class="bar"><i style="width: <?php echo esc_attr($prog); ?>%"></i></div>
                <a class="btn <?php echo $prog > 0 ? 'primary' : ''; ?>" href="<?php echo esc_url(site_url('/dashboard/courses/' . $crsId)); ?>"><?php echo $prog > 0 ? 'Continue course →' : 'Explore outline →'; ?></a>
            </article>
        <?php endforeach; else: ?>
            <div class="card empty cnm-s-gc-1-1 cnm-s-p-32px cnm-u-text-center"><div class="eyebrow cnm-u-mb-2">COURSE CATALOGUE</div><h3>No courses are currently assigned or published for your enrolled programs.</h3><p class="mini cnm-s-maxw-500px cnm-s-m-8px-auto-20px-auto">When courses are published in RECONNECT, they will appear here with your real lesson progress.</p><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>">Browse full catalogue →</a></div>
        <?php endif; ?>
    </div>
</div>

<!-- 4. PRACTICE & TESTS SCREEN (REINFORCE Hub) -->
<div class="cnm-content-page" id="page-practice">
    <div class="title-row">
        <div><div class="eyebrow">REINFORCE</div><h1>Practise. Notice. Improve.</h1><p>Your results are useful when they lead to a better next attempt.</p></div>
        <div class="date cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap cnm-u-items-center"><a class="btn" id="cnmBtnPracticeHistoryTop" href="#test-history" data-target="test-history">Test History</a><a class="btn primary" id="cnmBtnPracticeAddTest" href="#add-test" data-target="add-test">+ Log test result</a></div>
    </div>
    <div class="tabs">
        <button type="button" class="active" onclick="window.cnmNavigateTo('practice')">Overview</button>
        <a class="btn text cnm-s-c-teal-2 cnm-u-font-semi" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">REINFORCE Practice Hub &nearr;</a>
        <a class="btn text cnm-s-c-teal-2 cnm-u-font-semi" href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>">Topic Map &nearr;</a>
        <button type="button" id="cnmBtnPracticeTestAnalysis" data-target="test-history" onclick="window.cnmNavigateTo('test-analysis')">Test Analysis</button>
        <a class="btn text cnm-s-c-rose-bright cnm-u-font-semi" href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>">4-Quadrant Analytics &nearr;</a>
        <a class="btn text cnm-s-c-primary-gold-gold-text cnm-u-font-semi" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>">RISE Rehearsals &nearr;</a>
        <a class="btn text cnm-u-ml-auto" id="cnmBtnPracticeTestHistory" href="#test-history" data-target="test-history">Test History ↗</a>
    </div>
    <div class="grid">
        <section class="card hero"><div class="eyebrow">REINFORCE · DELIBERATE PRACTICE</div><h2>Independent problem solving &amp; mastery.</h2><p><?php echo (int) $dto->testsCount; ?> tests recorded · Animated walkthroughs, graded practice sets, and mistake reassessments.</p><div class="cnm-u-flex cnm-s-g-10px cnm-s-mt-14px cnm-u-flex-wrap"><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">Open REINFORCE Practice →</a><a class="btn" href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>">Explore Topic Map ↗</a><a class="btn" href="#add-test" data-target="add-test">+ Log Offline Test</a></div><div class="orbit"></div></section>
        <section class="card"><div class="eyebrow">QUESTION LAB &amp; PRACTICE SETS</div><h2 class="cnm-s-mt-14px">Curated Problem Sets</h2><p class="mini">Targeted practice across Physics, Chemistry, and <?php echo $isNeet ? 'Biology' : 'Mathematics'; ?> with step-by-step method walkthroughs.</p><div class="cnm-u-flex cnm-u-gap-2 cnm-s-mt-14px cnm-u-flex-wrap"><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>">Start Practice Set →</a><a class="btn text" href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>">Speed Drills ↗</a></div></section>
        <section class="card"><div class="eyebrow">RISE · EXAM REHEARSALS</div><h2 class="cnm-s-mt-14px">Timed Testing &amp; Execution</h2><p class="mini">Full-length timed exam rehearsals, tactical execution plans, and error classification autopsies.</p><div class="cnm-u-flex cnm-s-g-10px cnm-s-mt-14px cnm-u-flex-wrap"><a class="btn primary" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>">Enter RISE Hub →</a><a class="btn text" href="#test-history" data-target="test-history">View Score History →</a></div></section>
    </div>
</div>

<!-- 5. PLAN & REVISE SCREEN (Connected REFOCUS Planning Journey) -->
<div class="cnm-content-page" id="page-plan"><?php echo cnm_view('dashboard/refocus/connected-plan', ['dto' => $dto]); ?></div>

<!-- Hoisted Study Flex Card Modal -->
<div class="cnm-flex-card-modal" id="cnmFlexCardModal" role="dialog" aria-modal="true" aria-labelledby="cnmFlexCardModalTitle" aria-hidden="true" hidden>
    <div class="cnm-flex-card-dialog">
        <div class="cnm-flex-card-head"><div><span class="cnm-rh-card-eyebrow cnm-u-text-gold cnm-s-mb-2px">SHAREABLE OPERATOR TELEMETRY &middot; ZERO PRIVATE NOTES</span><h3 id="cnmFlexCardModalTitle" class="cnm-u-m-0 cnm-s-fs-17px cnm-s-fw-800 cnm-u-color-primary">Operator Study Flex Card (1080&times;1350 Story PNG)</h3></div><button type="button" class="cnm-target-close-btn" id="cnmCloseFlexCardModal" aria-label="Close Study Flex Card Modal">&times;</button></div>
        <div class="cnm-flex-canvas-stage"><canvas id="cnmFlexCanvas" width="1080" height="1350" class="cnm-flex-canvas" aria-label="Operator Study Flex Card Preview"></canvas></div>
        <div class="cnm-flex-card-footer"><span class="cnm-flex-copy-status" id="cnmFlexCopyStatus" role="status" aria-live="polite">Ready to export crisp 1080&times;1350 PNG or copy telemetry summary.</span><div class="cnm-flex-card-actions"><button type="button" class="cnm-rh-btn cnm-rh-btn-secondary" id="cnmCopyFlexSummaryBtn">Copy Summary</button><button type="button" class="cnm-rh-btn cnm-rh-btn-primary" id="cnmDownloadFlexPngBtn">Download PNG</button></div></div>
    </div>
</div>

<div class="cnm-content-page cnm-u-hidden" id="page-study-planner"><?php echo cnm_view('study-planner/index', ['dto' => $dto, 'subjects' => $subjects ?? [], 'topics' => $topics ?? [], 'sub_topics' => $sub_topics ?? []]); ?></div>
<div class="cnm-content-page cnm-u-hidden" id="page-add-test"><?php echo cnm_view('test-management/add-test', ['dto' => $dto, 'student_id' => $dto->studentId, 'subjects' => $subjects ?? [], 'topics' => $topics ?? [], 'sub_topics' => $sub_topics ?? [], 'is_embedded' => true]); ?></div>
<div class="cnm-content-page cnm-u-hidden" id="page-test-history">
    <?php
    $testRepo = cnm_app(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class);
    $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
    $historyList = $testService ? $testService->getStudentHistory($dto->studentId) : ($testRepo ? $testRepo->getHistory($dto->studentId) : []);
    $testSummary = $testService ? $testService->getStudentSummary($dto->studentId) : (object) ['totalTestsTaken' => 0, 'averagePercentage' => 0, 'highestScore' => 0, 'latestTestDate' => 'N/A'];
    echo cnm_view('test-management/history', ['dto' => $dto, 'history' => $historyList, 'summary' => $testSummary, 'is_embedded' => true]);
    ?>
</div>
<div class="cnm-content-page cnm-u-hidden" id="page-settings"><?php echo cnm_view('components/settings-hub', ['dto' => $dto, 'studentId' => (int) ($targetStudentId ?? 0)]); ?></div>
