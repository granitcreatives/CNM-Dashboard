<?php
/**
 * Component: Shared Student Shell Sidebar Navigation
 * Unifies the Student Dashboard sidebar with the canonical REFOCUS design system.
 *
 * Conforms to:
 * - Desktop expanded width: 248px
 * - Collapse control to 64px icon-only rail with accessible tooltips
 * - Exactly one active item with subtle gold tint and gold edge indicator
 * - Uniform typography and row height (>= 44px touch targets)
 * - Clean SVG outline icons replacing Unicode characters
 * - Mobile navigation drawer with modal focus, backdrop, and close control
 *
 * Variables:
 * - $dto: DashboardDTO (optional)
 * - $active_target: string (optional, defaults to 'today')
 * - $context: string (optional, 'dashboard' | 'refocus')
 * - $navigation: array (optional, program navigation hierarchy for Context B)
 */

$authz = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class) : null;
$targetStudentId = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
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
$initials = count($sbNameParts) >= 2
    ? strtoupper(substr($sbNameParts[0], 0, 1) . substr($sbNameParts[count($sbNameParts) - 1], 0, 1))
    : (strtoupper(substr($sbCleanName, 0, 2)) ?: 'ST');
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
if ($targetExam === 'NEET') { $targetExam = 'NEET UG'; }
elseif ($targetExam === 'JEE') { $targetExam = 'JEE ADVANCED'; }
$academicClass = (string) ($dto->academicClass ?: (get_user_meta($targetStudentId, 'cnm_academic_class', true) ?: get_user_meta($targetStudentId, 'cnm_class', true)));
$mentorName = !empty($dto->mentorName) ? (string) $dto->mentorName : (get_user_meta($targetStudentId, 'cnm_mentor_name', true) ?: null);

$curNav = !empty($active_target) ? $active_target : 'today';
if ($curNav === 'dashboard') {
    $curNav = 'today';
}
$isReconnect = (isset($context) && $context === 'reconnect');
$isReinforce = (isset($context) && $context === 'reinforce');
$isRewire    = (isset($context) && $context === 'rewire');
$isRise      = (isset($context) && $context === 'rise');

$renderSidebarSvg = static function (string $name): string {
    return match ($name) {
        'home' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>',
        'chapter_map' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
        'library' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'revisit' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/></svg>',
        'workspace' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>',
        'today' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'learn' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'practice' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
        'plan' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'progress' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
        'support' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><line x1="4.93" y1="4.93" x2="9.17" y2="9.17"/><line x1="14.83" y1="14.83" x2="19.07" y2="19.07"/><line x1="14.83" y1="9.17" x2="19.07" y2="4.93"/><line x1="4.93" y1="19.07" x2="9.17" y2="14.83"/></svg>',
        'sessions' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>',
        'doubts' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
        'programs' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
        'mindset' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 2.38 1.19 4.47 3 5.74V17a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-2.26c1.81-1.27 3-3.36 3-5.74a7 7 0 0 0-7-7z"/><line x1="9" y1="21" x2="15" y2="21"/></svg>',
        'exam' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>',
        'drills' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
        'collapse' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/><path d="m14 9-3 3 3 3"/></svg>',
        'close' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        default => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};
?>
<?php
// Active-program accent token (presentation only; links, labels, and structure unchanged)
$sbProgramKey = $isReconnect ? 'reconnect' : ($isReinforce ? 'reinforce' : ($isRewire ? 'rewire' : ($isRise ? 'rise' : ((isset($context) && $context === 'refocus') ? 'refocus' : 'dashboard'))));
$sbProgramAccent = match ($sbProgramKey) {
    'reinforce' => '#4ECDC4',
    'rewire'    => '#A78BFA',
    'rise'      => '#F43F5E',
    'refocus'   => '#F2B84B',
    'reconnect' => '#38BDF8',
    default     => '#F2B84B',
};
?>
<div class="cnm-sidebar-backdrop" id="cnmSidebarBackdrop" aria-hidden="true"></div>

<aside class="cnm-sidebar cnm-sidebar--<?php echo esc_attr($sbProgramKey); ?>" id="cnmSidebar" data-program-context="<?php echo esc_attr($sbProgramKey); ?>" style="--cnm-program-accent: <?php echo esc_attr($sbProgramAccent); ?>;" aria-label="<?php echo $isReconnect ? 'RECONNECT Navigation' : 'Student Navigation'; ?>">
    <div class="cnm-sidebar-header">
        <?php if ($isReconnect): ?>
            <a class="brand" href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" title="CNM RECONNECT">
                <span class="monogram" style="border-color: #F2B84B; color: #F2B84B;">C</span>
                <span class="brand-text">
                    <span class="brand-name" style="color: #F4F7FC;">CNM</span>
                    <span class="brand-sub" style="color: #F2B84B; font-weight: 700; letter-spacing: 0.1em;">RECONNECT</span>
                </span>
            </a>
        <?php elseif ($isReinforce): ?>
            <a class="brand" href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" title="CNM REINFORCE">
                <span class="monogram" style="border-color: #4ECDC4; color: #4ECDC4;">C</span>
                <span class="brand-text">
                    <span class="brand-name" style="color: #F4F7FC;">CNM</span>
                    <span class="brand-sub" style="color: #4ECDC4; font-weight: 700; letter-spacing: 0.1em;">REINFORCE</span>
                </span>
            </a>
        <?php elseif ($isRewire): ?>
            <a class="brand" href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" title="CNM REWIRE">
                <span class="monogram" style="border-color: #A78BFA; color: #A78BFA;">C</span>
                <span class="brand-text">
                    <span class="brand-name" style="color: #F4F7FC;">CNM</span>
                    <span class="brand-sub" style="color: #A78BFA; font-weight: 700; letter-spacing: 0.1em;">REWIRE</span>
                </span>
            </a>
        <?php elseif ($isRise): ?>
            <a class="brand" href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" title="CNM RISE">
                <span class="monogram" style="border-color: #F43F5E; color: #F43F5E;">C</span>
                <span class="brand-text">
                    <span class="brand-name" style="color: #F4F7FC;">CNM</span>
                    <span class="brand-sub" style="color: #F43F5E; font-weight: 700; letter-spacing: 0.1em;">RISE</span>
                </span>
            </a>
        <?php else: ?>
            <a class="brand" href="/dashboard#today" title="CNM Exam Prep">
                <span class="monogram">C</span>
                <span class="brand-text">
                    <span class="brand-name">CNM</span>
                    <span class="brand-sub">EXAM PREP</span>
                </span>
            </a>
        <?php endif; ?>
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
        <?php
        $wsLexKey = 'shell.workspace_label';
        $wsFallback = 'STUDY DESK';
        if ($isReconnect) { $wsLexKey = 'shell.reconnect_label'; $wsFallback = 'LEARN · CHAPTERS & LESSONS'; }
        elseif ($isReinforce) { $wsLexKey = 'shell.reinforce_label'; $wsFallback = 'PRACTICE · QUESTIONS & SETS'; }
        elseif ($isRewire) { $wsLexKey = 'shell.rewire_label'; $wsFallback = 'MISTAKE LOG & HABITS'; }
        elseif ($isRise) { $wsLexKey = 'shell.rise_label'; $wsFallback = 'MOCK TESTS'; }
        elseif ($curNav === 'arena') { $wsLexKey = 'shell.arena_label'; $wsFallback = 'RANK ARENA · WEEKLY LEAGUES'; }
        $wsLabelText = function_exists('cnm_lex') ? cnm_lex($wsLexKey, $targetStudentId, $wsFallback) : $wsFallback;
        ?>
        <span data-cnm-lex="<?php echo esc_attr($wsLexKey); ?>"><?php echo esc_html($wsLabelText); ?></span>
    </div>
    
    <nav id="nav" class="cnm-nav-container" aria-label="<?php echo $isReconnect ? 'RECONNECT Navigation' : 'Main Navigation'; ?>">
        <?php if ($isReconnect): ?>
            <!-- RECONNECT Program Navigation (Authoritative v1 Scope) -->
            <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['home', 'courses'], true) ? 'active' : ''; ?>"
               data-nav="home"
               title="Home"
               data-tooltip="Home"
               <?php echo in_array($curNav, ['home', 'courses'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('home'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reconnect.nav.home"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.nav.home', $targetStudentId, 'Learn Home') : 'Home'); ?></span>
            </a>

            <?php
            $primaryMapUrl = !empty($chapter_map_url)
                ? $chapter_map_url
                : (!empty($course['id']) ? site_url('/dashboard/courses/' . (int)$course['id']) : site_url('/dashboard/courses'));
            ?>
            <a href="<?php echo esc_url($primaryMapUrl); ?>"
               class="cnm-nav-item <?php echo $curNav === 'chapter_map' ? 'active' : ''; ?>"
               data-nav="chapter_map"
               title="Subject & Chapter Map"
               data-tooltip="Subject & Chapter Map"
               <?php echo $curNav === 'chapter_map' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('chapter_map'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reconnect.nav.chapter_map"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.nav.chapter_map', $targetStudentId, 'Chapters') : 'Subject & Chapter Map'); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>"
               id="cnm-reconnect-nav-library"
               class="cnm-nav-item <?php echo $curNav === 'library' ? 'active' : ''; ?>"
               data-nav="library"
               title="Concept Library"
               data-tooltip="Concept Library"
               <?php echo $curNav === 'library' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('library'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reconnect.nav.library"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.nav.library', $targetStudentId, 'Saved Notes & Formulas') : 'Concept Library'); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>"
               id="cnm-reconnect-nav-revisit"
               class="cnm-nav-item <?php echo $curNav === 'revisit' ? 'active' : ''; ?>"
               data-nav="revisit"
               title="My Revisit List"
               data-tooltip="My Revisit List"
               <?php echo $curNav === 'revisit' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('revisit'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reconnect.nav.revisit"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.nav.revisit', $targetStudentId, 'Revise Again') : 'My Revisit List'); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/courses/doubts')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'doubts' ? 'active' : ''; ?>"
               data-nav="doubts"
               title="Concept Doubts"
               data-tooltip="Concept Doubts"
               <?php echo $curNav === 'doubts' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('doubts'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reconnect.nav.doubts"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reconnect.nav.doubts', $targetStudentId, 'Concept Doubts') : 'Concept Doubts'); ?></span>
            </a>

            <div class="sep" role="separator"></div>

            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>"
               class="cnm-nav-item"
               data-nav="workspace"
               title="Back to dashboard"
               data-tooltip="Back to dashboard">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('workspace'); ?></span>
                <span class="cnm-nav-label">Back to dashboard</span>
            </a>
        <?php elseif ($isReinforce): ?>
            <!-- REINFORCE Programme Navigation -->
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['reinforce_home', 'reinforce', 'workspace'], true) ? 'active' : ''; ?>"
               data-nav="reinforce_home"
               title="Practice Home"
               data-tooltip="Practice Home"
               <?php echo in_array($curNav, ['reinforce_home', 'reinforce', 'workspace'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('home'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reinforce.nav.home"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.nav.home', $targetStudentId, 'Practice Home') : 'Practice Home'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/map')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['reinforce_map', 'problem_workspace'], true) ? 'active' : ''; ?>"
               data-nav="reinforce_map"
               title="Topic &amp; Practice Map"
               data-tooltip="Topic &amp; Practice Map"
               <?php echo in_array($curNav, ['reinforce_map', 'problem_workspace'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('chapter_map'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reinforce.nav.map"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.nav.map', $targetStudentId, 'Topic Practice List') : 'Topic & Practice Map'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/drills')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'drills' ? 'active' : ''; ?>"
               data-nav="drills"
               title="Drills &amp; Problems"
               data-tooltip="Drills &amp; Problems"
               <?php echo $curNav === 'drills' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('drills'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reinforce.nav.drills"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.nav.drills', $targetStudentId, 'Practice Sets') : 'Drills & Problems'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/reassessments')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'reassessments' ? 'active' : ''; ?>"
               data-nav="reassessments"
               title="Reassessments Queue"
               data-tooltip="Reassessments Queue"
               <?php echo $curNav === 'reassessments' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('practice'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reinforce.nav.reassessments"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.nav.reassessments', $targetStudentId, 'Re-Try Wrong Questions') : 'Reassessments'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/resources')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'resources' ? 'active' : ''; ?>"
               data-nav="resources"
               title="Resources &amp; Cheatsheets"
               data-tooltip="Resources &amp; Cheatsheets"
               <?php echo $curNav === 'resources' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('library'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reinforce.nav.resources"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.nav.resources', $targetStudentId, 'Formula Sheets') : 'Resources'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'reinforce_doubts' ? 'active' : ''; ?>"
               data-nav="reinforce_doubts"
               title="Execution Doubts"
               data-tooltip="Execution Doubts"
               <?php echo $curNav === 'reinforce_doubts' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('doubts'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="reinforce.nav.doubts"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('reinforce.nav.doubts', $targetStudentId, 'Question Doubts') : 'Execution Doubts'); ?></span>
            </a>
            <div class="sep" role="separator"></div>
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>"
               class="cnm-nav-item"
               data-nav="workspace"
               title="Back to dashboard"
               data-tooltip="Back to dashboard">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('workspace'); ?></span>
                <span class="cnm-nav-label">Back to dashboard</span>
            </a>
        <?php elseif ($isRewire): ?>
            <!-- REWIRE Programme Navigation -->
            <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['rewire_home', 'rewire', 'workspace'], true) ? 'active' : ''; ?>"
               data-nav="rewire_home"
               title="Mindset Home"
               data-tooltip="Mindset Home"
               <?php echo in_array($curNav, ['rewire_home', 'rewire', 'workspace'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('home'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rewire.nav.home"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.nav.home', $targetStudentId, 'Habits & Calm') : 'Mindset Home'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'logs' ? 'active' : ''; ?>"
               data-nav="logs"
               title="Mistake Log / Bug Tracker"
               data-tooltip="Mistake Log / Bug Tracker"
               <?php echo $curNav === 'logs' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('mindset'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rewire.nav.logs"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.nav.logs', $targetStudentId, 'Mistake Log & Notes') : 'Reflective Logs'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'contracts' ? 'active' : ''; ?>"
               data-nav="contracts"
               title="Study Rules"
               data-tooltip="Study Rules"
               <?php echo $curNav === 'contracts' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('plan'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rewire.nav.contracts"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.nav.contracts', $targetStudentId, 'My Study Rules') : 'Study Contracts'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>"
               class="cnm-nav-item <?php echo $curNav === 'reset' ? 'active' : ''; ?>"
               data-nav="reset"
               title="Calm Break / Bio-Reset"
               data-tooltip="Calm Break / Bio-Reset"
               <?php echo $curNav === 'reset' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('support'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rewire.nav.reset"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.nav.reset', $targetStudentId, '2-Minute Calm Break') : 'Reset Tool'); ?></span>
            </a>
            <div class="sep" role="separator"></div>
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>"
               class="cnm-nav-item"
               data-nav="workspace"
               title="Back to dashboard"
               data-tooltip="Back to dashboard">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('workspace'); ?></span>
                <span class="cnm-nav-label">Back to dashboard</span>
            </a>
        <?php elseif ($isRise): ?>
            <!-- RISE Programme Navigation -->
            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['rise_home', 'rise', 'rehearsal', 'workspace'], true) ? 'active' : ''; ?>"
               data-nav="rise_home"
               title="Exam Cockpit"
               data-tooltip="Exam Cockpit"
               <?php echo in_array($curNav, ['rise_home', 'rise', 'rehearsal', 'workspace'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('home'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rise.nav.home"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.home', $targetStudentId, 'Mock Tests') : 'Exam Cockpit'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['analytics', 'rise_analytics'], true) ? 'active' : ''; ?>"
               data-nav="analytics"
               title="Performance Debrief &amp; Analytics"
               data-tooltip="Performance Debrief &amp; Analytics"
               <?php echo in_array($curNav, ['analytics', 'rise_analytics'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('progress'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rise.nav.analytics"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.analytics', $targetStudentId, 'Score & Accuracy Report') : 'Debrief & Analytics'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rise/autopsy')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['autopsy', 'rise_autopsy'], true) ? 'active' : ''; ?>"
               data-nav="autopsy"
               title="Autopsy &amp; Synthesis"
               data-tooltip="Autopsy &amp; Synthesis"
               <?php echo in_array($curNav, ['autopsy', 'rise_autopsy'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('exam'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rise.nav.autopsy"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.autopsy', $targetStudentId, 'Test Error Analysis') : 'Autopsy & Synthesis'); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/rise/exam-plan')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['exam_plan', 'rise_plan', 'rise_exam_plan'], true) ? 'active' : ''; ?>"
               data-nav="exam_plan"
               title="Exam-Day Plan &amp; Calm Protocol"
               data-tooltip="Exam-Day Plan &amp; Calm Protocol"
               <?php echo in_array($curNav, ['exam_plan', 'rise_plan', 'rise_exam_plan'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('plan'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="rise.nav.exam_plan"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rise.nav.exam_plan', $targetStudentId, 'Exam-Day Checklist') : 'Exam-Day Plan'); ?></span>
            </a>
            <div class="sep" role="separator"></div>
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>"
               class="cnm-nav-item"
               data-nav="workspace"
               title="Back to dashboard"
               data-tooltip="Back to dashboard">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('workspace'); ?></span>
                <span class="cnm-nav-label">Back to dashboard</span>
            </a>
        <?php else: ?>
            <!-- Primary Navigation (Main Student Dashboard — Dual-Mode Lexicon) -->
            <?php
            $lex = static function (string $key, string $fallback) use ($targetStudentId): string {
                return function_exists('cnm_lex') ? cnm_lex($key, $targetStudentId, $fallback) : $fallback;
            };
            ?>
            <a href="/dashboard#today"
               class="cnm-nav-item <?php echo $curNav === 'today' ? 'active' : ''; ?>"
               data-nav="today"
               title="<?php echo esc_attr($lex('nav.today', 'Today')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.today', 'Today')); ?>"
               <?php echo $curNav === 'today' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('today'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.today" data-cnm-lex-title="nav.today"><?php echo esc_html($lex('nav.today', 'Today')); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/arena')); ?>"
               class="cnm-nav-item cnm-arena-nav-item <?php echo $curNav === 'arena' ? 'active' : ''; ?>"
               data-nav="arena"
               title="<?php echo esc_attr($lex('nav.arena', 'Rank Arena & Leagues')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.arena', 'Rank Arena & Leagues')); ?>"
               <?php echo $curNav === 'arena' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.arena" data-cnm-lex-title="nav.arena"><?php echo esc_html($lex('nav.arena', 'Rank Arena & Leagues')); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['learn', 'courses'], true) ? 'active' : ''; ?>"
               data-nav="learn"
               title="<?php echo esc_attr($lex('nav.learn', 'Learn')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.learn', 'Learn')); ?>"
               <?php echo in_array($curNav, ['learn', 'courses'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('learn'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.learn" data-cnm-lex-title="nav.learn"><?php echo esc_html($lex('nav.learn', 'Learn')); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['practice', 'reinforce'], true) ? 'active' : ''; ?>"
               data-nav="practice"
               title="<?php echo esc_attr($lex('nav.practice', 'Practice')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.practice', 'Practice')); ?>"
               <?php echo in_array($curNav, ['practice', 'reinforce'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('practice'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.practice" data-cnm-lex-title="nav.practice"><?php echo esc_html($lex('nav.practice', 'Practice')); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['refocus', 'plan'], true) ? 'active' : ''; ?>"
               data-nav="plan"
               title="<?php echo esc_attr($lex('nav.plan', 'Study Plan & Timer')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.plan', 'Study Plan & Timer')); ?>"
               <?php echo in_array($curNav, ['refocus', 'plan'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('plan'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.plan" data-cnm-lex-title="nav.plan"><?php echo esc_html($lex('nav.plan', 'Study Plan & Timer')); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['rewire', 'mindset'], true) ? 'active' : ''; ?>"
               data-nav="rewire"
               title="<?php echo esc_attr($lex('nav.rewire', 'Mistake Log & Habits')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.rewire', 'Mistake Log & Habits')); ?>"
               <?php echo in_array($curNav, ['rewire', 'mindset'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('mindset'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.rewire" data-cnm-lex-title="nav.rewire"><?php echo esc_html($lex('nav.rewire', 'Mistake Log & Habits')); ?></span>
            </a>

            <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>"
               class="cnm-nav-item <?php echo in_array($curNav, ['rise', 'exam'], true) ? 'active' : ''; ?>"
               data-nav="rise"
               title="<?php echo esc_attr($lex('nav.rise', 'Mock Tests')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.rise', 'Mock Tests')); ?>"
               <?php echo in_array($curNav, ['rise', 'exam'], true) ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('exam'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.rise" data-cnm-lex-title="nav.rise"><?php echo esc_html($lex('nav.rise', 'Mock Tests')); ?></span>
            </a>

            <div class="sep" role="separator"></div>
            
            <!-- Secondary Navigation -->
            <a href="/dashboard/live-sessions"
               class="cnm-nav-item <?php echo $curNav === 'sessions' ? 'active' : ''; ?>"
               data-nav="sessions"
               title="<?php echo esc_attr($lex('nav.sessions', 'Live Classes')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.sessions', 'Live Classes')); ?>"
               <?php echo $curNav === 'sessions' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('sessions'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.sessions" data-cnm-lex-title="nav.sessions"><?php echo esc_html($lex('nav.sessions', 'Live Classes')); ?></span>
            </a>

            <a href="/dashboard#support"
               class="cnm-nav-item <?php echo $curNav === 'support' ? 'active' : ''; ?>"
               data-nav="support"
               title="<?php echo esc_attr($lex('nav.support', 'Ask a Doubt')); ?>"
               data-tooltip="<?php echo esc_attr($lex('nav.support', 'Ask a Doubt')); ?>"
               <?php echo $curNav === 'support' ? 'aria-current="page"' : ''; ?>>
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('support'); ?></span>
                <span class="cnm-nav-label" data-cnm-lex="nav.support" data-cnm-lex-title="nav.support"><?php echo esc_html($lex('nav.support', 'Ask a Doubt')); ?></span>
            </a>
        <?php endif; ?>
    </nav>
    
    <div class="sidebar-bottom">
        <?php if ($entitledCount > 0): ?>
            <a href="/dashboard#programs"
               class="cnm-nav-item cnm-programs-nav-item <?php echo $curNav === 'programs' ? 'active' : ''; ?>"
               data-nav="programs"
               title="My programs (<?php echo esc_attr((string) $entitledCount); ?>)"
               data-tooltip="My programs (<?php echo esc_attr((string) $entitledCount); ?>)">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('programs'); ?></span>
                <span class="cnm-nav-label">My programs</span>
                <span class="cnm-programs-count"><?php echo esc_html((string) $entitledCount); ?></span>
            </a>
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

        <?php
        $sidebarDisplayName = trim((string) preg_replace('/\s*\((?:All\s+\d+\s+Programs|Demo|QA|Test)[^)]*\)\s*/i', ' ', $studentName));
        if ($sidebarDisplayName === '') {
            $sidebarDisplayName = $studentName;
        }
        ?>
        <a href="<?php echo esc_url(site_url('/dashboard/profile')); ?>" class="profile" title="<?php echo esc_attr($studentName); ?>" style="text-decoration: none; color: inherit;">
            <span class="avatar"><?php echo esc_html($initials); ?></span>
            <div class="profile-details">
                <span class="profile-name"><?php echo esc_html($sidebarDisplayName); ?></span>
                <?php if (!empty($targetExam) || !empty($academicClass)): ?>
                    <small class="profile-meta" id="cnmSidebarProfileMeta" data-academic-class="<?php echo esc_attr($academicClass); ?>"><?php echo esc_html(implode(' · ', array_filter([$targetExam, $academicClass]))); ?></small>
                <?php endif; ?>
            </div>
        </a>
    </div>
</aside>
