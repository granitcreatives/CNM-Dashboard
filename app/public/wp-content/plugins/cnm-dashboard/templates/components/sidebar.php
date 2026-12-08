<?php
/**
 * Component: Unified Student Navigation Sidebar & Mobile Bottom Tab Bar
 *
 * Single navigation model across `/dashboard`, `/dashboard/courses*`, `/dashboard/reinforce*`,
 * `/dashboard/refocus*`, `/dashboard/rewire*`, `/dashboard/rise*`, and `/dashboard/arena`:
 * - At most 7 top-level items in primary <nav>, 0 #hash routes (all real SSR routes)
 * - Visible Sign Out (/logout) and Profile (/dashboard/profile)
 * - Preserves Ctrl+K Command Palette & Dual-Mode lexicon (`data-cnm-lex`)
 * - Renders shared responsive mobile bottom tab bar (`<= 768px`)
 */

if (!defined('ABSPATH')) {
    exit;
}

$authz = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class) : null;
$targetStudentId = isset($studentId) ? (int) $studentId : (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
$entitledPrograms = $dto->entitledPrograms ?? [
    'reconnect' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reconnect') : true,
    'reinforce' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reinforce') : true,
    'refocus'   => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : true,
    'rewire'    => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : true,
    'rise'      => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : true,
];
$entitledCount = $dto->entitledCount ?? count(array_filter($entitledPrograms));
$studentName = (string) ($dto->userName ?? 'Student');
$sbCleanName = trim((string) preg_replace('/\s*\([^)]*\)\s*/', ' ', $studentName));
$sbNameParts = array_values(array_filter(preg_split('/\s+/', $sbCleanName) ?: []));
$initials = !empty($studentInitials)
    ? (string) $studentInitials
    : (count($sbNameParts) >= 2
        ? strtoupper(substr($sbNameParts[0], 0, 1) . substr($sbNameParts[count($sbNameParts) - 1], 0, 1))
        : (strtoupper(substr($sbCleanName, 0, 2)) ?: 'ST'));

$sbDreamMeta = function_exists('get_user_meta') ? get_user_meta($targetStudentId, 'cnm_dream_target', true) : [];
if (is_string($sbDreamMeta) && $sbDreamMeta !== '') {
    $decodedSbDream = json_decode($sbDreamMeta, true);
    if (is_array($decodedSbDream)) {
        $sbDreamMeta = $decodedSbDream;
    }
}
$sbMetaExam = function_exists('get_user_meta') ? (string) get_user_meta($targetStudentId, 'cnm_target_exam', true) : '';
$sbDtoExam = strtoupper(trim((string) ($dto->targetExam ?? '')));
if (is_array($sbDreamMeta) && !empty($sbDreamMeta['exam_label'])) {
    $targetExam = strtoupper(trim((string) $sbDreamMeta['exam_label']));
} elseif (is_array($sbDreamMeta) && !empty($sbDreamMeta['exam_type'])) {
    $sbYr = !empty($sbDreamMeta['target_year']) ? (' ' . (int) $sbDreamMeta['target_year']) : '';
    $targetExam = strtoupper(trim((string) $sbDreamMeta['exam_type'])) . $sbYr;
} elseif ($sbDtoExam !== '') {
    $targetExam = $sbDtoExam;
} elseif ($sbMetaExam !== '') {
    $targetExam = strtoupper(trim($sbMetaExam));
} else {
    $targetExam = '';
}
if (strpos($targetExam, 'NEET') !== false && strpos($targetExam, 'JEE') !== false) {
    $targetExam = 'NEET 2027';
}
if ($targetExam === 'NEET') {
    $targetExam = 'NEET UG';
} elseif ($targetExam === 'JEE') {
    $targetExam = 'JEE ADVANCED';
}
$academicClass = (string) ($dto->academicClass ?? (get_user_meta($targetStudentId, 'cnm_academic_class', true) ?: get_user_meta($targetStudentId, 'cnm_class', true)));
$mentorName = !empty($dto->mentorName) ? (string) $dto->mentorName : (get_user_meta($targetStudentId, 'cnm_mentor_name', true) ?: null);

$curNav = !empty($active_target) ? (string) $active_target : 'today';
if ($curNav === 'dashboard') {
    $curNav = 'today';
}
$sidebarContext = (string) ($context ?? 'dashboard');
$isReconnect = ($sidebarContext === 'reconnect');
$isReinforce = ($sidebarContext === 'reinforce');
$isRewire    = ($sidebarContext === 'rewire');
$isRise      = ($sidebarContext === 'rise');
$isRefocus   = ($sidebarContext === 'refocus');

$renderSidebarSvg = static function (string $name): string {
    return match ($name) {
        'home', 'overview' => '<svg class="cnm-nav-svg cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
        'chapter_map' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
        'library', 'learn' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'revisit' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/></svg>',
        'workspace' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>',
        'today', 'focus_blocks' => '<svg class="cnm-nav-svg cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'practice' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
        'plan', 'weekly_planner' => '<svg class="cnm-nav-svg cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'progress', 'rank_snapshot', 'weekly_review' => '<svg class="cnm-nav-svg cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
        'blueprint' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 12h8"/><path d="M8 17h5"/></svg>',
        'daily_missions' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>',
        'mock_autopsy' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>',
        'strategy_sessions' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'progress_wins', 'arena' => '<svg class="cnm-nav-svg cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
        'doubts' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
        'mindset' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 2.38 1.19 4.47 3 5.74V17a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-2.26c1.81-1.27 3-3.36 3-5.74a7 7 0 0 0-7-7z"/><line x1="9" y1="21" x2="15" y2="21"/></svg>',
        'exam' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>',
        'drills' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
        'logout' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>',
        'collapse' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/><path d="m14 9-3 3 3 3"/></svg>',
        'close' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        default => '<svg class="cnm-nav-svg cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};

if ($isRefocus) {
    require __DIR__ . '/partials/sidebar-refocus-nav.php';
    return;
}

cnm_enqueue_print_style('css/cnm-student-ux.css', 'cnm-student-ux');

$sbProgramKey = $isReconnect ? 'reconnect' : ($isReinforce ? 'reinforce' : ($isRewire ? 'rewire' : ($isRise ? 'rise' : 'dashboard')));
$lex = static function (string $key, string $fallback) use ($targetStudentId): string {
    return function_exists('cnm_lex') ? cnm_lex($key, $targetStudentId, $fallback) : $fallback;
};

$primaryMapUrl = !empty($chapter_map_url)
    ? $chapter_map_url
    : (!empty($course['id']) ? site_url('/dashboard/courses/' . (int) $course['id']) : site_url('/dashboard/courses'));

$navItemsByContext = [
    'reconnect' => [
        ['url' => site_url('/dashboard/courses'), 'nav' => 'home', 'active' => in_array($curNav, ['home', 'courses'], true), 'label' => $lex('reconnect.nav.home', 'Learn Home'), 'lex' => 'reconnect.nav.home', 'svg' => 'home'],
        ['url' => $primaryMapUrl, 'nav' => 'chapter_map', 'active' => ($curNav === 'chapter_map'), 'label' => $lex('reconnect.nav.chapter_map', 'Chapters'), 'lex' => 'reconnect.nav.chapter_map', 'svg' => 'chapter_map'],
        ['url' => site_url('/dashboard/courses/library'), 'nav' => 'library', 'id' => 'cnm-reconnect-nav-library', 'active' => ($curNav === 'library'), 'label' => $lex('reconnect.nav.library', 'Saved Notes & Formulas'), 'lex' => 'reconnect.nav.library', 'svg' => 'library'],
        ['url' => site_url('/dashboard/courses/revisit'), 'nav' => 'revisit', 'id' => 'cnm-reconnect-nav-revisit', 'active' => ($curNav === 'revisit'), 'label' => $lex('reconnect.nav.revisit', 'Revise Again'), 'lex' => 'reconnect.nav.revisit', 'svg' => 'revisit'],
        ['url' => site_url('/dashboard/courses/doubts'), 'nav' => 'doubts', 'active' => ($curNav === 'doubts'), 'label' => $lex('reconnect.nav.doubts', 'Concept Doubts'), 'lex' => 'reconnect.nav.doubts', 'svg' => 'doubts'],
    ],
    'reinforce' => [
        ['url' => site_url('/dashboard/reinforce'), 'nav' => 'reinforce_home', 'active' => in_array($curNav, ['reinforce_home', 'reinforce', 'workspace'], true), 'label' => $lex('reinforce.nav.home', 'Practice Home'), 'lex' => 'reinforce.nav.home', 'svg' => 'home'],
        ['url' => site_url('/dashboard/reinforce/map'), 'nav' => 'reinforce_map', 'active' => in_array($curNav, ['reinforce_map', 'problem_workspace'], true), 'label' => $lex('reinforce.nav.map', 'Topic Practice List'), 'lex' => 'reinforce.nav.map', 'svg' => 'chapter_map'],
        ['url' => site_url('/dashboard/reinforce/drills'), 'nav' => 'drills', 'active' => ($curNav === 'drills'), 'label' => $lex('reinforce.nav.drills', 'Practice Sets'), 'lex' => 'reinforce.nav.drills', 'svg' => 'drills'],
        ['url' => site_url('/dashboard/reinforce/reassessments'), 'nav' => 'reassessments', 'active' => ($curNav === 'reassessments'), 'label' => $lex('reinforce.nav.reassessments', 'Re-Try Wrong Questions'), 'lex' => 'reinforce.nav.reassessments', 'svg' => 'practice'],
        ['url' => site_url('/dashboard/reinforce/resources'), 'nav' => 'resources', 'active' => ($curNav === 'resources'), 'label' => $lex('reinforce.nav.resources', 'Formula Sheets'), 'lex' => 'reinforce.nav.resources', 'svg' => 'library'],
        ['url' => site_url('/dashboard/reinforce/doubts'), 'nav' => 'reinforce_doubts', 'active' => ($curNav === 'reinforce_doubts'), 'label' => $lex('reinforce.nav.doubts', 'Question Doubts'), 'lex' => 'reinforce.nav.doubts', 'svg' => 'doubts'],
    ],
    'rewire' => [
        ['url' => site_url('/dashboard/rewire'), 'nav' => 'rewire_home', 'active' => in_array($curNav, ['rewire_home', 'rewire', 'workspace'], true), 'label' => $lex('rewire.nav.home', 'Habits & Calm'), 'lex' => 'rewire.nav.home', 'svg' => 'home'],
        ['url' => site_url('/dashboard/rewire/logs'), 'nav' => 'logs', 'active' => ($curNav === 'logs'), 'label' => $lex('rewire.nav.logs', 'Mistake Log & Notes'), 'lex' => 'rewire.nav.logs', 'svg' => 'mindset'],
        ['url' => site_url('/dashboard/rewire/contracts'), 'nav' => 'contracts', 'active' => ($curNav === 'contracts'), 'label' => $lex('rewire.nav.contracts', 'My Study Rules'), 'lex' => 'rewire.nav.contracts', 'svg' => 'plan'],
        ['url' => site_url('/dashboard/rewire/reset'), 'nav' => 'reset', 'active' => ($curNav === 'reset'), 'label' => $lex('rewire.nav.reset', '2-Minute Calm Break'), 'lex' => 'rewire.nav.reset', 'svg' => 'drills'],
    ],
    'rise' => [
        ['url' => site_url('/dashboard/rise'), 'nav' => 'rise_home', 'active' => in_array($curNav, ['rise_home', 'rise', 'rehearsal', 'workspace'], true), 'label' => $lex('rise.nav.home', 'Mock Tests'), 'lex' => 'rise.nav.home', 'svg' => 'home'],
        ['url' => site_url('/dashboard/rise/analytics'), 'nav' => 'analytics', 'active' => in_array($curNav, ['analytics', 'rise_analytics'], true), 'label' => $lex('rise.nav.analytics', 'Score & Accuracy Report'), 'lex' => 'rise.nav.analytics', 'svg' => 'progress'],
        ['url' => site_url('/dashboard/rise/autopsy'), 'nav' => 'autopsy', 'active' => in_array($curNav, ['autopsy', 'rise_autopsy'], true), 'label' => $lex('rise.nav.autopsy', 'Test Error Analysis'), 'lex' => 'rise.nav.autopsy', 'svg' => 'exam'],
        ['url' => site_url('/dashboard/rise/exam-plan'), 'nav' => 'exam_plan', 'active' => in_array($curNav, ['exam_plan', 'rise_plan', 'rise_exam_plan'], true), 'label' => $lex('rise.nav.exam_plan', 'Exam-Day Checklist'), 'lex' => 'rise.nav.exam_plan', 'svg' => 'plan'],
    ],
    'dashboard' => [
        ['url' => site_url('/dashboard'), 'nav' => 'today', 'active' => ($curNav === 'today'), 'label' => $lex('nav.today', 'Today'), 'lex' => 'nav.today', 'svg' => 'today'],
        ['url' => site_url('/dashboard/courses'), 'nav' => 'learn', 'active' => in_array($curNav, ['learn', 'courses'], true), 'label' => $lex('nav.learn', 'Learn'), 'lex' => 'nav.learn', 'svg' => 'learn'],
        ['url' => site_url('/dashboard/reinforce'), 'nav' => 'practice', 'active' => in_array($curNav, ['practice', 'reinforce'], true), 'label' => $lex('nav.practice', 'Practice'), 'lex' => 'nav.practice', 'svg' => 'practice'],
        ['url' => site_url('/dashboard/refocus'), 'nav' => 'plan', 'active' => in_array($curNav, ['refocus', 'plan'], true), 'label' => $lex('nav.plan', 'Study Plan & Timer'), 'lex' => 'nav.plan', 'svg' => 'plan'],
        ['url' => site_url('/dashboard/rewire'), 'nav' => 'rewire', 'active' => in_array($curNav, ['rewire', 'mindset'], true), 'label' => $lex('nav.rewire', 'Mistake Log & Habits'), 'lex' => 'nav.rewire', 'svg' => 'mindset'],
        ['url' => site_url('/dashboard/rise'), 'nav' => 'rise', 'active' => in_array($curNav, ['rise', 'exam'], true), 'label' => $lex('nav.rise', 'Mock Tests'), 'lex' => 'nav.rise', 'svg' => 'exam'],
        ['url' => site_url('/dashboard/arena'), 'nav' => 'arena', 'active' => ($curNav === 'arena'), 'label' => $lex('nav.arena', 'Rank Arena & Leagues'), 'lex' => 'nav.arena', 'svg' => 'arena', 'extraClass' => 'cnm-arena-nav-item'],
    ],
];

$wsMetaMap = [
    'reconnect' => ['shell.reconnect_label', 'LEARN · CHAPTERS & LESSONS', '/dashboard/courses', 'CNM', 'RECONNECT'],
    'reinforce' => ['shell.reinforce_label', 'PRACTICE · QUESTIONS & SETS', '/dashboard/reinforce', 'CNM', 'REINFORCE'],
    'rewire'    => ['shell.rewire_label', 'MISTAKE LOG & HABITS', '/dashboard/rewire', 'CNM', 'REWIRE'],
    'rise'      => ['shell.rise_label', 'MOCK TESTS', '/dashboard/rise', 'CNM', 'RISE'],
    'dashboard' => ['shell.workspace_label', 'STUDY DESK', '/dashboard', 'CNM', 'EXAM PREP'],
];
$wsMeta = $wsMetaMap[$sbProgramKey];
$wsLexKey = $curNav === 'arena' ? 'shell.arena_label' : $wsMeta[0];
$wsFallback = $curNav === 'arena' ? 'RANK ARENA · WEEKLY LEAGUES' : $wsMeta[1];
$items = $navItemsByContext[$sbProgramKey];

$sidebarDisplayName = trim((string) preg_replace('/\s*\((?:All\s+\d+\s+Programs|Demo|QA|Test)[^)]*\)\s*/i', ' ', $studentName));
if ($sidebarDisplayName === '') {
    $sidebarDisplayName = $studentName;
}
?>
<div class="cnm-sidebar-backdrop" id="cnmSidebarBackdrop" aria-hidden="true"></div>

<aside class="cnm-sidebar cnm-sidebar--<?php echo esc_attr($sbProgramKey); ?>" id="cnmSidebar" data-program-context="<?php echo esc_attr($sbProgramKey); ?>" aria-label="<?php echo $isReconnect ? 'RECONNECT Navigation' : 'Student Navigation'; ?>">
    <div class="cnm-sidebar-header">
        <a class="brand" href="<?php echo esc_url(site_url($wsMeta[2])); ?>" title="<?php echo esc_attr($wsMeta[3] . ' ' . $wsMeta[4]); ?>">
            <span class="monogram">C</span>
            <span class="brand-text">
                <span class="brand-name"><?php echo esc_html($wsMeta[3]); ?></span>
                <span class="brand-sub"><?php echo esc_html($wsMeta[4]); ?></span>
            </span>
        </a>
        <div class="cnm-sidebar-actions">
            <button type="button" class="cnm-sidebar-collapse-btn" id="cnmSidebarCollapseToggle" aria-label="Toggle sidebar collapse" title="Toggle sidebar collapse">
                <?php echo $renderSidebarSvg('collapse'); ?>
            </button>
            <button type="button" class="cnm-sidebar-close-btn" id="cnmSidebarCloseBtn" aria-label="Close navigation menu">
                <?php echo $renderSidebarSvg('close'); ?>
            </button>
        </div>
    </div>

    <div class="workspace-label">
        <span class="cnm-program-accent-dot" aria-hidden="true"></span>
        <span data-cnm-lex="<?php echo esc_attr($wsLexKey); ?>"><?php echo esc_html($lex($wsLexKey, $wsFallback)); ?></span>
    </div>

    <nav id="nav" class="cnm-nav-container" aria-label="<?php echo $isReconnect ? 'RECONNECT Navigation' : 'Main Navigation'; ?>">
        <?php foreach ($items as $item):
            $itemCls = 'cnm-nav-item' . (!empty($item['extraClass']) ? (' ' . $item['extraClass']) : '') . (!empty($item['active']) ? ' active' : '');
        ?>
            <a href="<?php echo esc_url($item['url']); ?>"
               <?php if (!empty($item['id'])): ?>id="<?php echo esc_attr($item['id']); ?>"<?php endif; ?>
               class="<?php echo esc_attr($itemCls); ?>"
               data-nav="<?php echo esc_attr($item['nav']); ?>"
               title="<?php echo esc_attr($item['label']); ?>"
               data-tooltip="<?php echo esc_attr($item['label']); ?>"
               <?php echo !empty($item['active']) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg($item['svg']); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="<?php echo esc_attr($item['lex']); ?>" data-cnm-lex-title="<?php echo esc_attr($item['lex']); ?>"><?php echo esc_html($item['label']); ?></span>
            </a>
        <?php endforeach; ?>

        <?php if ($sbProgramKey !== 'dashboard'): ?>
            <div class="sep" role="separator"></div>
            <a href="<?php echo esc_url(site_url('/dashboard')); ?>"
               class="cnm-nav-item"
               data-nav="workspace"
               title="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Back to dashboard') : 'Back to dashboard'; ?>"
               data-tooltip="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Back to dashboard') : 'Back to dashboard'; ?>">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('workspace'); ?></span>
                <span class="cnm-nav-label"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Back to dashboard') : 'Back to dashboard'; ?></span>
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-bottom">
        <?php if ($sbProgramKey === 'dashboard'): ?>
            <div class="cnm-sidebar-utility-links">
                <a href="<?php echo esc_url(site_url('/dashboard/live-sessions')); ?>" class="cnm-sidebar-utility-link" data-nav="sessions">
                    <?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Live Classes') : 'Live Classes'; ?>
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>" class="cnm-sidebar-utility-link" data-nav="doubts">
                    <?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Ask a Doubt') : 'Ask a Doubt'; ?>
                </a>
                <?php if ($entitledCount > 0): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>" class="cnm-sidebar-utility-link" data-nav="programs">
                        <?php echo function_exists('cnm_esc_t') ? cnm_esc_t('My programs') : 'My programs'; ?> (<?php echo esc_html((string) $entitledCount); ?>)
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($mentorName)): ?>
            <div class="mentor" title="Assigned mentor: <?php echo esc_attr($mentorName); ?>">
                <span class="avatar small"><?php echo esc_html(strtoupper(substr($mentorName, 0, 2))); ?></span>
                <div class="mentor-details">
                    <span class="mentor-role">Your mentor</span>
                    <small class="mentor-name"><?php echo esc_html($mentorName); ?></small>
                </div>
                <button type="button" data-action="mentor" aria-label="Contact mentor" class="mentor-btn">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                </button>
            </div>
        <?php endif; ?>

        <a href="<?php echo esc_url(site_url('/dashboard/profile')); ?>" class="profile cnm-no-underline cnm-text-inherit" title="<?php echo esc_attr($studentName); ?>">
            <span class="avatar"><?php echo esc_html($initials); ?></span>
            <div class="profile-details">
                <span class="profile-name"><?php echo esc_html($sidebarDisplayName); ?></span>
                <?php if (!empty($targetExam) || !empty($academicClass)): ?>
                    <small class="profile-meta" id="cnmSidebarProfileMeta" data-academic-class="<?php echo esc_attr($academicClass); ?>"><?php echo esc_html(implode(' · ', array_filter([$targetExam, $academicClass]))); ?></small>
                <?php endif; ?>
            </div>
        </a>

        <a href="<?php echo esc_url(site_url('/logout')); ?>" class="cnm-nav-item cnm-sidebar-logout-link" data-nav="logout" title="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Sign Out') : 'Sign Out'; ?>">
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('logout'); ?></span>
            <span class="cnm-nav-label"><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Sign Out') : 'Sign Out'; ?></span>
        </a>
    </div>
</aside>
<?php
require __DIR__ . '/partials/mobile-bottom-nav.php';
