<?php
/**
 * CNM Exam Prep — Unified Student Dashboard Overview
 * Modularized into <=400-line partials + external JS (`assets/js/cnm-overview.js`).
 */
if (!defined('ABSPATH')) {
    exit;
}

require __DIR__ . '/partials/overview-data.php';

$courseRepoInst = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\CourseRepository::class) : null;
$accCourses = ($courseRepoInst && !empty($dto->studentId)) ? $courseRepoInst->getAccessibleCourses((int) $dto->studentId) : [];
$coursesWithLessonsData = [];
if ($courseRepoInst && !empty($accCourses)) {
    foreach ($accCourses as $ac) {
        $outline = $courseRepoInst->getCourseForStudent((int) $ac['id'], (int) $dto->studentId);
        $lesList = [];
        foreach ((array) ($outline['sections'] ?? []) as $sec) {
            foreach ((array) ($sec['lessons'] ?? []) as $les) {
                $lesList[] = ['id' => (int) $les['id'], 'title' => $les['title']];
            }
        }
        foreach ((array) ($outline['unsectioned_lessons'] ?? []) as $les) {
            $lesList[] = ['id' => (int) $les['id'], 'title' => $les['title']];
        }
        if (!empty($lesList)) {
            $coursesWithLessonsData[] = [
                'id' => (int) $ac['id'],
                'title' => $ac['title'],
                'lessons' => $lesList,
            ];
        }
    }
}

$legacyHashRedirects = [
    'courses' => site_url('/dashboard/courses'),
    'reconnect' => site_url('/dashboard/courses'),
    'reinforce' => site_url('/dashboard/reinforce'),
    'doubts' => site_url('/dashboard/courses/doubts'),
    'my-doubts' => site_url('/dashboard/courses/doubts'),
    'live-sessions' => site_url('/dashboard/live-sessions'),
    'sessions' => site_url('/dashboard/live-sessions'),
    'profile' => site_url('/dashboard/profile'),
    'account' => site_url('/dashboard/profile'),
    'parent-dashboard' => site_url('/parent'),
    'refocus' => site_url('/dashboard/refocus'),
    'refocus-overview' => site_url('/dashboard/refocus'),
    'refocus-home' => site_url('/dashboard/refocus'),
    'rank-snapshot' => site_url('/dashboard/refocus/rank-snapshot'),
    'snapshot' => site_url('/dashboard/refocus/rank-snapshot'),
    'refocus-rank-snapshot' => site_url('/dashboard/refocus/rank-snapshot'),
    'blueprint' => site_url('/dashboard/refocus/blueprint'),
    '90-day-blueprint' => site_url('/dashboard/refocus/blueprint'),
    'refocus-blueprint' => site_url('/dashboard/refocus/blueprint'),
    'power-planner' => site_url('/dashboard/refocus/weekly-planner'),
    'planner' => site_url('/dashboard/refocus/weekly-planner'),
    'refocus-planner' => site_url('/dashboard/refocus/weekly-planner'),
    'refocus-power-planner' => site_url('/dashboard/refocus/weekly-planner'),
    'weekly-planner' => site_url('/dashboard/refocus/weekly-planner'),
    'refocus-weekly-planner' => site_url('/dashboard/refocus/weekly-planner'),
    'daily-missions' => site_url('/dashboard/refocus/daily-missions'),
    'missions' => site_url('/dashboard/refocus/daily-missions'),
    'refocus-missions' => site_url('/dashboard/refocus/daily-missions'),
    'refocus-daily-missions' => site_url('/dashboard/refocus/daily-missions'),
    'focus' => site_url('/dashboard/refocus/focus-blocks'),
    'focus-block' => site_url('/dashboard/refocus/focus-blocks'),
    'focus-blocks' => site_url('/dashboard/refocus/focus-blocks'),
    'refocus-focus-blocks' => site_url('/dashboard/refocus/focus-blocks'),
    'autopsy' => site_url('/dashboard/refocus/mock-autopsy'),
    'mock-autopsy' => site_url('/dashboard/refocus/mock-autopsy'),
    'refocus-autopsy' => site_url('/dashboard/refocus/mock-autopsy'),
    'weekly-review' => site_url('/dashboard/refocus/weekly-review'),
    'refocus-weekly-review' => site_url('/dashboard/refocus/weekly-review'),
    'strategy-sessions' => site_url('/dashboard/refocus/strategy-sessions'),
    'refocus-strategy-sessions' => site_url('/dashboard/refocus/strategy-sessions'),
    'progress' => site_url('/dashboard/refocus/progress-wins'),
    'progress-wins' => site_url('/dashboard/refocus/progress-wins'),
    'refocus-win' => site_url('/dashboard/refocus/progress-wins'),
    'refocus-win-vault' => site_url('/dashboard/refocus/progress-wins'),
    'win-vault' => site_url('/dashboard/refocus/progress-wins'),
    'victory-vault' => site_url('/dashboard/refocus/progress-wins'),
    'rewire-win' => site_url('/dashboard/refocus/progress-wins'),
    'rewire-win-vault' => site_url('/dashboard/refocus/progress-wins'),
    'refocus-streak' => site_url('/dashboard/refocus/progress-wins'),
    'streak' => site_url('/dashboard/refocus/progress-wins'),
    'streak-engine' => site_url('/dashboard/refocus/progress-wins'),
    'refocus-confidence' => site_url('/dashboard/refocus/progress-wins'),
    'confidence' => site_url('/dashboard/refocus/progress-wins'),
    'confidence-dashboard' => site_url('/dashboard/refocus/progress-wins'),
    'refocus-xp' => site_url('/dashboard/refocus/progress-wins'),
    'rank-xp' => site_url('/dashboard/refocus/progress-wins'),
    'xp' => site_url('/dashboard/refocus/progress-wins'),
    'journey' => site_url('/dashboard/refocus/progress-wins'),
    'ledger' => site_url('/dashboard/refocus/progress-wins'),
    'refocus-ledger' => site_url('/dashboard/refocus/progress-wins'),
    'rewire' => site_url('/dashboard/rewire'),
    'mission-launch' => site_url('/dashboard/rewire'),
    'mission' => site_url('/dashboard/rewire'),
    'identity' => site_url('/dashboard/rewire'),
    'identity-audit' => site_url('/dashboard/rewire'),
    'rewire-identity' => site_url('/dashboard/rewire'),
    'rewire-identity-audit' => site_url('/dashboard/rewire'),
    'operator' => site_url('/dashboard/rewire'),
    'operator-profile' => site_url('/dashboard/rewire'),
    'rewire-operator' => site_url('/dashboard/rewire'),
    'radar' => site_url('/dashboard/rewire'),
    'progress-radar' => site_url('/dashboard/rewire'),
    'rewire-radar' => site_url('/dashboard/rewire'),
    'emergency' => site_url('/dashboard/rewire'),
    'emergency-mode' => site_url('/dashboard/rewire'),
    'rewire-emergency' => site_url('/dashboard/rewire'),
    'rewire-emergency-mode' => site_url('/dashboard/rewire'),
    'bugs' => site_url('/dashboard/rewire/logs'),
    'bug-tracker' => site_url('/dashboard/rewire/logs'),
    'rewire-bugs' => site_url('/dashboard/rewire/logs'),
    'rewire-bug-tracker' => site_url('/dashboard/rewire/logs'),
    'rewire-logs' => site_url('/dashboard/rewire/logs'),
    'power-zone' => site_url('/dashboard/rewire/contracts'),
    'rewire-power' => site_url('/dashboard/rewire/contracts'),
    'rewire-power-zone' => site_url('/dashboard/rewire/contracts'),
    'rewire-contracts' => site_url('/dashboard/rewire/contracts'),
    'reset' => site_url('/dashboard/rewire/reset'),
    'reset-engine' => site_url('/dashboard/rewire/reset'),
    'rewire-reset' => site_url('/dashboard/rewire/reset'),
    'rewire-reset-engine' => site_url('/dashboard/rewire/reset'),
    'rise' => site_url('/dashboard/rise'),
    'rise-dashboard' => site_url('/dashboard/rise'),
    'rise-prep' => site_url('/dashboard/rise'),
    'exam-readiness' => site_url('/dashboard/rise/analytics'),
    'readiness-index' => site_url('/dashboard/rise/analytics'),
    'readiness' => site_url('/dashboard/rise/analytics'),
    'rise-score' => site_url('/dashboard/rise/analytics'),
    'weakness-radar' => site_url('/dashboard/rise/analytics'),
    'weakness' => site_url('/dashboard/rise/analytics'),
    'rise-autopsy' => site_url('/dashboard/rise/autopsy'),
    'rise-card' => site_url('/dashboard/rise/exam-plan'),
    'card-generator' => site_url('/dashboard/rise/exam-plan'),
    'brain-dump' => site_url('/dashboard/rise/exam-plan'),
    'fear-deconstructor' => site_url('/dashboard/rise/exam-plan'),
    'fear' => site_url('/dashboard/rise/exam-plan'),
    'rise-fear' => site_url('/dashboard/rise/exam-plan'),
    'panic-detector' => site_url('/dashboard/rise/exam-plan'),
    'panic-trigger-detector' => site_url('/dashboard/rise/exam-plan'),
    'panic' => site_url('/dashboard/rise/exam-plan'),
    'rise-panic' => site_url('/dashboard/rise/exam-plan'),
];

$overviewBoot = [
    'pulseConfig' => [
        'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1')),
        'nonce' => wp_create_nonce('wp_rest'),
        'isReadOnly' => (bool) ($isParentObserver ?? false),
        'targetStudentId' => (int) ($targetStudentId ?? 0),
        'currentUserId' => (int) get_current_user_id(),
    ],
    'coursesWithLessons' => $coursesWithLessonsData,
    'dueReviewItems' => array_values($dto->dueReviewItems ?? []),
    'legacyRedirects' => $legacyHashRedirects,
];
?>
<div class="cnm-app-wrapper">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <?php if (current_user_can('manage_options') && $switchedStudentId): ?>
        <div class="cnm-u-xf74d0d cnm-u-xf3cabf cnm-u-x7df82d cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-w-full cnm-u-x9eb582 cnm-u-x6ff034 cnm-u-x818d7f cnm-u-x938eab cnm-u-xea0732 cnm-u-xd6493f">
            <p class="cnm-u-m-0 cnm-u-x38ae72 cnm-u-x7a4594 cnm-u-font-bold cnm-u-xa93517">ADMIN VIEWING: <?php echo esc_html($dto->userName); ?>'S STUDENT PROFILE</p>
            <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-u-m-0">
                <input type="hidden" name="student_id" value="0">
                <button type="submit" class="cnm-btn cnm-u-x8eb967 cnm-u-x2de22f cnm-u-xcdc34a cnm-u-x25d848 cnm-u-x0f094d cnm-u-x067d8a cnm-u-font-bold cnm-u-x903ce3 cnm-u-x8410c9">Exit Switched View</button>
            </form>
        </div>
    <?php endif; ?>

    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'dashboard']); ?>

    <div class="cnm-workspace">
        <?php require __DIR__ . '/partials/overview-header.php'; ?>

        <main id="main-content" class="cnm-main-content" tabindex="-1">
            <div class="cnm-content-page active" id="page-today" data-active-vibe="<?php echo esc_attr($activeVibeMode); ?>" data-calibrating="<?php echo $isCalibrating ? '1' : '0'; ?>">
                <?php require __DIR__ . '/partials/overview-today-hero.php'; ?>
                <?php require __DIR__ . '/partials/overview-today-queue.php'; ?>
            </div>
            <?php require __DIR__ . '/partials/overview-revision.php'; ?>
            <?php require __DIR__ . '/partials/overview-learn-practice.php'; ?>
            <?php require __DIR__ . '/partials/overview-support.php'; ?>
            <?php require __DIR__ . '/partials/overview-programs.php'; ?>
        </main>

        <dialog id="dialog"></dialog>
        <div id="toast" role="status" aria-live="polite"></div>
        <footer class="cnm-student-footer"><span>CNM EXAM PREP</span><span>JEE &amp; NEET Preparation</span></footer>
    </div>
</div>

<?php echo cnm_view('components/command-palette', ['dto' => $dto]); ?>
<?php echo cnm_view('components/feedback-modal', ['dto' => $dto]); ?>

<script type="application/json" id="cnmOverviewBootJson"><?php echo wp_json_encode($overviewBoot); ?></script>
<?php
cnm_enqueue_print_script('js/cnm-overview.js', 'cnm-overview', [], true);
cnm_enqueue_print_script('js/dopamine-hud.js', 'cnm-dopamine-hud', [], true);
