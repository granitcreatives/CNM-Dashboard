<?php
/**
 * Template: CNM Administration Overview (/admin) — Admin OS v2 Command Center
 *
 * Architecture:
 * - Shared Admin OS v2 Left Sidebar + Top Omnibar + Ctrl+K Command Palette (nav-header.php)
 * - Zone 1: Command Center Header + Active Impersonation Bar + 4-Card SparkBar Telemetry Strip
 * - Zone 2: Sleek Compact 8-Console Quick-Launch Bento Ribbon (.cnm-console-card, ~155px height)
 * - Zone 3: Full-Width Tabbed Command Workspace (Students Directory | Sponsor Linkages)
 * - Right Slide-Over Sheet 1: Student 360° Inspector (#cnm-os-student-drawer)
 * - Right Slide-Over Sheet 2: + Provision New Student (#cnm-os-provision-drawer)
 * - Destructive Action Confirmation Modal (#cnm-admin-ov-confirm-modal, z-index: 10050)
 */

if (!defined('ABSPATH')) {
    exit;
}

$activeTab = 'overview';
include __DIR__ . '/nav-header.php';

$pluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');

$resolvedOverviewCssUrl = !empty($admin_overview_css_url)
    ? $admin_overview_css_url
    : plugins_url('assets/css/admin-overview.css', $pluginMainFile);
$overviewCssDisk = dirname(__DIR__, 2) . '/assets/css/admin-overview.css';
$baseVer = !empty($version) ? (string) $version : '1.0.0';
$resolvedVersion = is_file($overviewCssDisk) ? ($baseVer . '.' . (string) filemtime($overviewCssDisk)) : $baseVer;

// Safe fallbacks for all template variables so direct/legacy render paths never emit PHP notices/fatals
$students = is_array($students ?? null) ? $students : [];
$mappings = is_array($mappings ?? null) ? $mappings : [];
$page = max(1, (int) ($page ?? 1));
$perPage = max(1, (int) ($perPage ?? 12));
$totalPages = max(1, (int) ($totalPages ?? 1));
$totalStudents = max(0, (int) ($totalStudents ?? count($students)));
$switchedStudentId = isset($switchedStudentId) ? (int) $switchedStudentId : 0;
$switchedStudentName = isset($switchedStudentName) ? (string) $switchedStudentName : '';
$switchedStudentMeta = is_array($switchedStudentMeta ?? null) ? $switchedStudentMeta : [];
$success_msg = isset($success_msg) ? (string) $success_msg : '';
$error_msg = isset($error_msg) ? (string) $error_msg : '';

$filters = is_array($filters ?? null) ? $filters : [];
$activeSearch = isset($filters['search']) ? (string) $filters['search'] : (isset($search) ? (string) $search : '');
$activeProgram = isset($filters['program']) && $filters['program'] !== '' ? (string) $filters['program'] : 'all';
$activeExam = isset($filters['exam']) && $filters['exam'] !== '' ? (string) $filters['exam'] : 'all';
$activeStatus = isset($filters['status']) && $filters['status'] !== '' ? (string) $filters['status'] : 'all';
$showFixtures = !empty($filters['show_fixtures']);
$triageOnly = !empty($filters['triage']);
$autoFixtureFallback = !empty($filters['auto_fixture_fallback']);
$updatedStudent = isset($filters['updated_student']) ? (int) $filters['updated_student'] : (isset($_GET['updated_student']) ? (int) $_GET['updated_student'] : 0);
$inspectStudent = isset($filters['inspect_student']) ? (int) $filters['inspect_student'] : (isset($_GET['inspect_student']) ? (int) $_GET['inspect_student'] : 0);
$autoOpenStudentId = $inspectStudent > 0 ? $inspectStudent : ($updatedStudent > 0 ? $updatedStudent : 0);

if (!isset($return_query) || !is_string($return_query)) {
    $return_query = http_build_query(array_filter([
        'search'        => $activeSearch !== '' ? $activeSearch : null,
        'page'          => $page > 1 ? $page : null,
        'program'       => $activeProgram !== 'all' ? $activeProgram : null,
        'exam'          => $activeExam !== 'all' ? $activeExam : null,
        'status'        => $activeStatus !== 'all' ? $activeStatus : null,
        'show_fixtures' => $showFixtures ? '1' : null,
        'triage'        => $triageOnly ? '1' : null,
    ]));
}

$canonicalPrograms = [
    'reconnect' => 'RECONNECT',
    'reinforce' => 'REINFORCE',
    'refocus'   => 'REFOCUS',
    'rewire'    => 'REWIRE',
    'rise'      => 'RISE',
];

$shortProgramCodes = [
    'reconnect' => 'RC',
    'reinforce' => 'RF',
    'refocus'   => 'FO',
    'rewire'    => 'RW',
    'rise'      => 'RS',
];

$programDescriptions = [
    'reconnect' => 'Animated concept teaching, lectures & derivations',
    'reinforce' => 'Problem-solving walkthroughs & timed drills',
    'refocus'   => 'Study strategy, weekly planner, focus blocks & mentorship',
    'rewire'    => 'Guided mindset & study-pattern stabilization',
    'rise'      => 'Exam-performance preparation & rehearsal',
];

$extractInitials = static function (string $name): string {
    $clean = trim(preg_replace('/[^a-zA-Z0-9\s]/u', ' ', $name) ?? '');
    if ($clean === '') {
        return 'ST';
    }
    $parts = preg_split('/\s+/', $clean) ?: [];
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
    }
    return strtoupper(substr($parts[0], 0, 2));
};

// Compute sponsor counts and build per-student fallback parent lookup
$computedRealMappings = 0;
$computedFixtureMappings = 0;
$fallbackParentsByStudent = [];
foreach ($mappings as $mItem) {
    $mFix = !empty($mItem->is_fixture);
    if ($mFix) {
        $computedFixtureMappings++;
    } else {
        $computedRealMappings++;
    }
    $mSid = isset($mItem->student_id) ? (int) $mItem->student_id : 0;
    if ($mSid > 0) {
        $fallbackParentsByStudent[$mSid][] = [
            'parent_id'          => isset($mItem->parent_id) ? (int) $mItem->parent_id : 0,
            'parent_name'        => isset($mItem->parent_name) ? (string) $mItem->parent_name : 'Parent',
            'parent_email'       => isset($mItem->parent_email) ? (string) $mItem->parent_email : '',
            'relationship_label' => !empty($mItem->relationship_label)
                ? (string) $mItem->relationship_label
                : ucfirst((string) ($mItem->relationship_type ?? 'Parent')),
            'is_fixture'         => $mFix,
        ];
    }
}

// Fallback builder if $studentRows was not pre-built by controller
if (!isset($studentRows) || !is_array($studentRows)) {
    $fallbackRepo = null;
    if (function_exists('cnm_app') && class_exists(\CNM\Dashboard\Database\EntitlementRepository::class)) {
        $fallbackRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();
    } elseif (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class)) {
        $fallbackRepo = new \CNM\Dashboard\Database\EntitlementRepository();
    }

    $studentRows = [];
    foreach ($students as $stObj) {
        if (!($stObj instanceof \WP_User)) {
            continue;
        }
        $sid = (int) $stObj->ID;
        $isFix = class_exists(\CNM\Dashboard\App\Controllers\AdminController::class)
            && method_exists(\CNM\Dashboard\App\Controllers\AdminController::class, 'isFixtureStudent')
            ? \CNM\Dashboard\App\Controllers\AdminController::isFixtureStudent($stObj)
            : (
                str_starts_with(strtolower($stObj->user_login), 'demo_')
                || str_starts_with(strtolower($stObj->user_login), 'test_')
                || str_contains(strtolower($stObj->user_login), 'demo')
                || str_contains(strtolower($stObj->user_login), 'test')
                || str_contains(strtolower($stObj->user_email), '@example.com')
                || str_contains(strtolower($stObj->user_email), '@test.')
                || str_contains(strtolower($stObj->user_email), '.internal')
                || str_contains(strtolower($stObj->user_email), '.local')
            );
        $rawClass = (string) (get_user_meta($sid, 'cnm_class', true) ?: get_user_meta($sid, 'class_level', true) ?: '');
        $classLabel = $rawClass !== '' ? (in_array($rawClass, ['11', '12'], true) ? 'Class ' . $rawClass : ucfirst($rawClass)) : 'Unset';
        $rawExam = (string) (get_user_meta($sid, 'cnm_dream_target', true) ?: get_user_meta($sid, 'cnm_target_exam', true) ?: get_user_meta($sid, 'target_exam', true) ?: '');
        $examLabel = $rawExam !== '' ? $rawExam : 'Unset';

        $ents = [];
        $activeCount = 0;
        foreach (array_merge(array_keys($canonicalPrograms), ['full_cnm']) as $pk) {
            $hasAcc = $fallbackRepo ? $fallbackRepo->hasAccess($sid, $pk) : ((int) get_user_meta($sid, 'cnm_access_' . $pk, true) === 1);
            if ($hasAcc && $pk !== 'full_cnm') {
                $activeCount++;
            }
            $ents[$pk] = [
                'active'        => $hasAcc,
                'is_unlimited'  => $hasAcc,
                'expires_at'    => null,
                'expires_label' => $hasAcc ? 'Unlimited' : '',
                'source'        => 'entitlement',
                'expiring_soon' => false,
                'is_expired'    => false,
            ];
        }

        $regFormatted = !empty($stObj->user_registered) ? wp_date('M j, Y', strtotime((string) $stObj->user_registered)) : '—';

        $studentRows[] = [
            'id'                   => $sid,
            'user'                 => $stObj,
            'display_name'         => (string) $stObj->display_name,
            'user_login'           => (string) $stObj->user_login,
            'user_email'           => (string) $stObj->user_email,
            'class_label'          => $classLabel,
            'exam_label'           => $examLabel,
            'exam_stream'          => stripos($examLabel, 'neet') !== false ? 'NEET' : (stripos($examLabel, 'jee') !== false ? 'JEE' : ''),
            'is_disabled'          => (bool) get_user_meta($sid, 'cnm_account_disabled', true),
            'is_fixture'           => $isFix,
            'active_program_count' => $activeCount,
            'entitlements'         => $ents,
            'pulse'                => [
                'open_doubts'   => 0,
                'total_doubts'  => 0,
                'orders_count'  => 0,
                'paid_orders'   => 0,
                'parents'       => $fallbackParentsByStudent[$sid] ?? [],
                'registered_at' => $regFormatted,
            ],
        ];
    }
}

$overviewStats = is_array($overviewStats ?? null) ? $overviewStats : [];
$realStudents = (int) ($overviewStats['real_students'] ?? $totalStudents);
$realActiveStudents = (int) ($overviewStats['real_active_students'] ?? $realStudents);
$disabledStudents = (int) ($overviewStats['disabled_students'] ?? 0);
$fixtureStudents = (int) ($overviewStats['fixture_students'] ?? 0);
$totalAllStudents = (int) ($overviewStats['total_all_students'] ?? ($realStudents + $fixtureStudents));
$activeEntitlements = (int) ($overviewStats['active_entitlements'] ?? 0);
$progCountsDefaults = ['reconnect' => 0, 'reinforce' => 0, 'refocus' => 0, 'rewire' => 0, 'rise' => 0, 'full_cnm' => 0];
$progCounts = is_array($overviewStats['program_counts'] ?? null)
    ? array_merge($progCountsDefaults, $overviewStats['program_counts'])
    : $progCountsDefaults;

$realCourses = (int) ($overviewStats['real_courses'] ?? 0);
$totalIdentities = (int) ($overviewStats['total_identities'] ?? 0);
$totalOrders = (int) ($overviewStats['total_orders'] ?? 0);
$openDoubts = (int) ($overviewStats['open_doubts'] ?? 0);
$totalDoubts = (int) ($overviewStats['total_doubts'] ?? $openDoubts);
$sharedReviews = (int) ($overviewStats['shared_reviews'] ?? 0);
$upcomingSessions = (int) ($overviewStats['upcoming_sessions'] ?? 0);
$realMappings = isset($overviewStats['real_mappings']) ? (int) $overviewStats['real_mappings'] : $computedRealMappings;
$fixtureMappings = isset($overviewStats['fixture_mappings']) ? (int) $overviewStats['fixture_mappings'] : $computedFixtureMappings;
$totalMappings = isset($overviewStats['total_mappings']) ? (int) $overviewStats['total_mappings'] : count($mappings);
$sponsorAutoFixturePreview = (!$showFixtures && $realMappings === 0 && $fixtureMappings > 0);
$sponsorShowFixturesInitial = ($showFixtures || $sponsorAutoFixturePreview);

// SparkBar percentages (0-division safe)
$cohortDenom = max(1, $realActiveStudents + $disabledStudents);
$cohortActivePct = $realStudents > 0 ? max(4, (int) round(($realActiveStudents / $cohortDenom) * 100)) : 100;
$cohortDisabledPct = $disabledStudents > 0 ? max(4, 100 - $cohortActivePct) : 0;

$progSum = max(0, (int) $progCounts['reconnect'] + (int) $progCounts['reinforce'] + (int) $progCounts['refocus'] + (int) $progCounts['rewire'] + (int) $progCounts['rise']);
$progSegPcts = [];
foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $pk) {
    $progSegPcts[$pk] = $progSum > 0 ? max(6, (int) round((((int) $progCounts[$pk]) / $progSum) * 100)) : 20;
}

$resolvedDoubts = max(0, $totalDoubts - $openDoubts);
$doubtsDenom = max(1, $openDoubts + $resolvedDoubts);
$openDoubtsPct = $openDoubts > 0 ? max(10, (int) round(($openDoubts / $doubtsDenom) * 100)) : 0;
$resolvedDoubtsPct = 100 - $openDoubtsPct;

$mappingsDenom = max(1, $realMappings + $fixtureMappings);
$realMapPct = $realMappings > 0 ? max(8, (int) round(($realMappings / $mappingsDenom) * 100)) : 0;
$fixMapPct = $fixtureMappings > 0 ? max(8, 100 - $realMapPct) : 0;

$hasActiveFilter = (
    $activeSearch !== ''
    || $activeProgram !== 'all'
    || $activeExam !== 'all'
    || $activeStatus !== 'all'
    || $showFixtures
    || $triageOnly
);

$labsTel = is_array($systemLabsTelemetry ?? null) ? $systemLabsTelemetry : [];
$neetScholars = (int) ($labsTel['neet_scholars'] ?? 0);
$jeeScholars = (int) ($labsTel['jee_scholars'] ?? 0);
$focusBlocksTotal = (int) ($labsTel['focus_blocks_total'] ?? 0);
$focusHoursTotal = (float) ($labsTel['focus_hours_total'] ?? 0);
$activeFocusNow = (int) ($labsTel['active_focus_now'] ?? 0);
$lectureSessionsTotal = (int) ($labsTel['lecture_sessions_total'] ?? 0);
$conceptHoursWatched = (float) ($labsTel['concept_hours_watched'] ?? 0);
$lecturesCompleted = (int) ($labsTel['lectures_completed'] ?? 0);
$checkpointRunsTotal = (int) ($labsTel['checkpoint_runs_total'] ?? 0);
$checkpointAvgAccuracy = (float) ($labsTel['checkpoint_avg_accuracy'] ?? 0);
$questionsSolvedTotal = (int) ($labsTel['questions_solved_total'] ?? 0);
$verifiedTestsTotal = (int) ($labsTel['verified_tests_total'] ?? 0);
$mockAutopsiesTotal = (int) ($labsTel['mock_autopsies_total'] ?? 0);
$plannerStatesTotal = (int) ($labsTel['planner_states_total'] ?? 0);
$winsVaultedTotal = (int) ($labsTel['wins_vaulted_total'] ?? 0);
$xpAwardedTotal = (int) ($labsTel['xp_awarded_total'] ?? 0);
$peakStreakDays = (int) ($labsTel['peak_streak_days'] ?? 0);
$liveLabSignals = is_array($liveLabSignals ?? null) ? $liveLabSignals : [];

$displayedCount = count($studentRows);
$switchedNameDisplay = !empty($switchedStudentMeta['name']) ? (string) $switchedStudentMeta['name'] : $switchedStudentName;
$switchedClassDisplay = !empty($switchedStudentMeta['class']) && $switchedStudentMeta['class'] !== 'Unset' ? (string) $switchedStudentMeta['class'] : '';
$switchedExamDisplay = !empty($switchedStudentMeta['exam']) && $switchedStudentMeta['exam'] !== 'Unset' ? (string) $switchedStudentMeta['exam'] : '';

$paginationBaseArgs = array_filter([
    'search'        => $activeSearch !== '' ? $activeSearch : null,
    'program'       => $activeProgram !== 'all' ? $activeProgram : null,
    'exam'          => $activeExam !== 'all' ? $activeExam : null,
    'status'        => $activeStatus !== 'all' ? $activeStatus : null,
    'show_fixtures' => $showFixtures ? '1' : null,
    'triage'        => $triageOnly ? '1' : null,
]);

// Build safe JSON view-model map for Scholar 360° Deep Dossier
$jsStudentMap = [];
foreach ($studentRows as $rItem) {
    $rId = (int) ($rItem['id'] ?? 0);
    if ($rId <= 0) {
        continue;
    }
    $rName = (string) ($rItem['display_name'] ?? ('Scholar #' . $rId));
    $rPulseRaw = is_array($rItem['pulse'] ?? null) ? $rItem['pulse'] : [];
    $rParents = is_array($rPulseRaw['parents'] ?? null) ? $rPulseRaw['parents'] : ($fallbackParentsByStudent[$rId] ?? []);
    $rUserObj = ($rItem['user'] ?? null) instanceof \WP_User ? $rItem['user'] : null;
    $rRegFallback = ($rUserObj && !empty($rUserObj->user_registered))
        ? wp_date('M j, Y', strtotime((string) $rUserObj->user_registered))
        : '—';

    $jsStudentMap[(string) $rId] = [
        'id'                   => $rId,
        'display_name'         => $rName,
        'initials'             => $extractInitials($rName),
        'tone'                 => $rId % 6,
        'user_login'           => (string) ($rItem['user_login'] ?? ''),
        'user_email'           => (string) ($rItem['user_email'] ?? ''),
        'class_label'          => (string) ($rItem['class_label'] ?? 'Unset'),
        'exam_label'           => (string) ($rItem['exam_label'] ?? 'Unset'),
        'exam_stream'          => (string) ($rItem['exam_stream'] ?? ''),
        'is_disabled'          => !empty($rItem['is_disabled']),
        'is_fixture'           => !empty($rItem['is_fixture']),
        'is_switched'          => ($switchedStudentId === $rId),
        'active_program_count' => (int) ($rItem['active_program_count'] ?? 0),
        'entitlements'         => is_array($rItem['entitlements'] ?? null) ? $rItem['entitlements'] : [],
        'pulse'                => [
            'open_doubts'       => (int) ($rPulseRaw['open_doubts'] ?? 0),
            'total_doubts'      => (int) ($rPulseRaw['total_doubts'] ?? 0),
            'orders_count'      => (int) ($rPulseRaw['orders_count'] ?? 0),
            'paid_orders'       => (int) ($rPulseRaw['paid_orders'] ?? 0),
            'parents'           => array_values($rParents),
            'registered_at'     => !empty($rPulseRaw['registered_at']) ? (string) $rPulseRaw['registered_at'] : $rRegFallback,
            'focus_sessions'    => (int) ($rPulseRaw['focus_sessions'] ?? 0),
            'focus_minutes'     => (int) ($rPulseRaw['focus_minutes'] ?? 0),
            'current_streak'    => (int) ($rPulseRaw['current_streak'] ?? 0),
            'last_active_date'  => (string) ($rPulseRaw['last_active_date'] ?? ''),
            'lectures_touched'  => (int) ($rPulseRaw['lectures_touched'] ?? 0),
            'lectures_done'     => (int) ($rPulseRaw['lectures_done'] ?? 0),
            'watched_minutes'   => (int) ($rPulseRaw['watched_minutes'] ?? 0),
            'checkpoints_run'   => (int) ($rPulseRaw['checkpoints_run'] ?? 0),
            'avg_chk_pct'       => isset($rPulseRaw['avg_chk_pct']) ? $rPulseRaw['avg_chk_pct'] : null,
            'tests_count'       => (int) ($rPulseRaw['tests_count'] ?? 0),
            'best_score'        => isset($rPulseRaw['best_score']) ? $rPulseRaw['best_score'] : null,
            'best_max'          => isset($rPulseRaw['best_max']) ? $rPulseRaw['best_max'] : null,
            'total_xp'          => (int) ($rPulseRaw['total_xp'] ?? 0),
            'calibration_state' => (string) ($rPulseRaw['calibration_state'] ?? 'STANDBY'),
        ],
    ];
}
?>
<link rel="stylesheet" href="<?php echo esc_url($resolvedOverviewCssUrl); ?>?ver=<?php echo esc_attr($resolvedVersion); ?>">

<div class="cnm-adm-ov-shell">
    <div class="cnm-adm-ov-container">

        <!-- ZONE 1: Flight Deck Masthead (No duplicate Sign Out — nav-header.php owns sole Sign Out) -->
        <div class="cnm-adm-ov-page-header">
            <div class="cnm-adm-ov-title-group">
                <div class="cnm-lab-eyebrow">
                    <span class="cnm-lab-live-dot" aria-hidden="true"></span>
                    <span>CNM SYSTEM LABS // FOUNDER &amp; 5R RANK ENGINEERING FLIGHT DECK</span>
                </div>
                <h1 class="cnm-adm-ov-title">Scholar &amp; 5R Engine Command</h1>
                <p class="cnm-adm-ov-subtitle">Real-time cognitive telemetry, authoritative 5R engine entitlements, 360&deg; scholar dossiers, and intake governance.</p>
            </div>
            <div class="cnm-adm-ov-header-actions">
                <?php if ($switchedStudentId > 0): ?>
                    <a href="<?php echo esc_url(home_url('/dashboard')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Open Scholar Lab &#8599;</a>
                <?php endif; ?>
                <button
                    type="button"
                    class="cnm-adm-btn cnm-adm-btn-ghost"
                    onclick="document.getElementById('cnm-os-cmdk-trigger')?.click()"
                >
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <span>Command Palette</span>
                    <kbd class="cnm-ov-kbd">Ctrl+K</kbd>
                </button>
                <button
                    type="button"
                    id="cnm-btn-open-provision-drawer"
                    class="cnm-adm-btn cnm-adm-btn-primary"
                    onclick="window.cnmOpenProvisionDrawer(this)"
                >+ Enroll Scholar</button>
            </div>
        </div>

        <!-- Feedback Banners & Active Impersonation Governance Bar -->
        <?php if ($success_msg !== ''): ?>
            <div class="cnm-adm-ov-alert is-success" role="status">
                <span>&#10003; <?php echo esc_html($success_msg); ?></span>
            </div>
        <?php endif; ?>
        <?php if ($error_msg !== ''): ?>
            <div class="cnm-adm-ov-alert is-error" role="alert">
                <span>&#10007; <?php echo esc_html($error_msg); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($switchedStudentId > 0): ?>
            <div class="cnm-adm-ov-impersonation-bar" role="region" aria-label="Active student impersonation session">
                <div class="cnm-adm-ov-impersonation-info">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <span>
                        Viewing as Student:
                        <strong><?php echo esc_html($switchedNameDisplay !== '' ? $switchedNameDisplay : ('Student #' . $switchedStudentId)); ?></strong>
                        <span class="cnm-student-id-pill cnm-adm-tabular">#<?php echo (int) $switchedStudentId; ?></span>
                        <?php if ($switchedClassDisplay !== '' || $switchedExamDisplay !== ''): ?>
                            <span class="cnm-badge is-exam">
                                <?php echo esc_html(trim($switchedClassDisplay . ($switchedClassDisplay !== '' && $switchedExamDisplay !== '' ? ' · ' : '') . $switchedExamDisplay)); ?>
                            </span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="cnm-adm-ov-header-actions">
                    <a href="<?php echo esc_url(home_url('/dashboard')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Open Student Dashboard &#8599;</a>
                    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-inline-form">
                        <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                        <input type="hidden" name="student_id" value="0">
                        <button type="submit" class="cnm-adm-btn cnm-adm-btn-primary">Exit Switched View</button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <!-- ZONE 2: Asymmetric System Labs Telemetry Deck -->
        <section class="cnm-lab-deck-grid" aria-label="CNM System Labs 5R Telemetry Deck">
            <div class="cnm-lab-deck-left">
                <!-- 3 Precision Instrumentation Pods -->
                <div class="cnm-lab-pod-grid">
                    <!-- Pod 1: SYS // COHORT MATRIX -->
                    <div class="cnm-adm-ov-kpi-card">
                        <span class="cnm-adm-ov-kpi-eyebrow">
                            <span class="cnm-lab-coord">SYS // COHORT MATRIX</span>
                            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo (int) $cohortActivePct; ?>% Active</span>
                        </span>
                        <div class="cnm-adm-ov-kpi-val is-gold cnm-adm-tabular">
                            <?php echo (int) $realStudents; ?>
                            <span class="cnm-adm-ov-kpi-sub"><?php echo $realStudents === 1 ? 'Real Scholar' : 'Real Scholars'; ?></span>
                        </div>
                        <div class="cnm-kpi-sparkbar" aria-hidden="true">
                            <span class="cnm-kpi-spark-seg is-emerald" style="width: <?php echo (int) $cohortActivePct; ?>%;"></span>
                            <?php if ($cohortDisabledPct > 0): ?>
                                <span class="cnm-kpi-spark-seg is-rose" style="width: <?php echo (int) $cohortDisabledPct; ?>%;"></span>
                            <?php endif; ?>
                        </div>
                        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
                            NEET <?php echo (int) $neetScholars; ?> &middot; JEE <?php echo (int) $jeeScholars; ?> &middot; <?php echo (int) $fixtureStudents; ?> Vaulted
                        </div>
                    </div>

                    <!-- Pod 2: SYS // COGNITIVE EXECUTION -->
                    <div class="cnm-adm-ov-kpi-card">
                        <span class="cnm-adm-ov-kpi-eyebrow">
                            <span class="cnm-lab-coord">SYS // COGNITIVE EXEC</span>
                            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo esc_html(number_format_i18n($focusHoursTotal, 1)); ?>h Deep</span>
                        </span>
                        <div class="cnm-adm-ov-kpi-val is-emerald cnm-adm-tabular">
                            <?php echo esc_html(number_format_i18n($focusBlocksTotal)); ?>
                            <span class="cnm-adm-ov-kpi-sub">Focus Blocks</span>
                        </div>
                        <div class="cnm-kpi-sparkbar" aria-hidden="true">
                            <span class="cnm-kpi-spark-seg is-sky" style="width: <?php echo (int) $progSegPcts['reconnect']; ?>%;" title="RECONNECT"></span>
                            <span class="cnm-kpi-spark-seg is-indigo" style="width: <?php echo (int) $progSegPcts['reinforce']; ?>%;" title="REINFORCE"></span>
                            <span class="cnm-kpi-spark-seg is-amber" style="width: <?php echo (int) $progSegPcts['refocus']; ?>%;" title="REFOCUS"></span>
                            <span class="cnm-kpi-spark-seg is-emerald" style="width: <?php echo (int) $progSegPcts['rewire']; ?>%;" title="REWIRE"></span>
                            <span class="cnm-kpi-spark-seg is-rose" style="width: <?php echo (int) $progSegPcts['rise']; ?>%;" title="RISE"></span>
                        </div>
                        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
                            <?php echo esc_html(number_format_i18n($plannerStatesTotal)); ?> Plans &middot; <?php echo esc_html(number_format_i18n($winsVaultedTotal)); ?> Wins &middot; <?php echo esc_html(number_format_i18n($xpAwardedTotal)); ?> XP
                        </div>
                    </div>

                    <!-- Pod 3: SYS // ASSESSMENT & TRIAGE -->
                    <div class="cnm-adm-ov-kpi-card">
                        <span class="cnm-adm-ov-kpi-eyebrow">
                            <span class="cnm-lab-coord">SYS // EXAM &amp; TRIAGE</span>
                            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo esc_html(number_format_i18n($checkpointAvgAccuracy, 1)); ?>% Acc</span>
                        </span>
                        <div class="cnm-adm-ov-kpi-val cnm-adm-tabular <?php echo $openDoubts > 0 ? 'is-gold' : 'is-emerald'; ?>">
                            <?php echo esc_html(number_format_i18n($verifiedTestsTotal)); ?>
                            <span class="cnm-adm-ov-kpi-sub">Verified Scores</span>
                        </div>
                        <div class="cnm-kpi-sparkbar" aria-hidden="true">
                            <?php if ($openDoubtsPct > 0): ?>
                                <span class="cnm-kpi-spark-seg is-amber" style="width: <?php echo (int) $openDoubtsPct; ?>%;"></span>
                            <?php endif; ?>
                            <span class="cnm-kpi-spark-seg is-emerald" style="width: <?php echo (int) max(6, $resolvedDoubtsPct); ?>%;"></span>
                        </div>
                        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
                            <?php echo (int) $checkpointRunsTotal; ?> Drills &middot; <?php echo (int) $mockAutopsiesTotal; ?> Autopsies &middot; <?php echo (int) $openDoubts; ?> Open Doubts
                        </div>
                    </div>
                </div>

                <!-- Interactive 5R Interlocking Engine Pipeline -->
                <div class="cnm-5r-pipeline-card" aria-label="5R Interlocking Engine Pipeline">
                    <div class="cnm-5r-pipeline-head">
                        <span class="cnm-lab-coord">PIPELINE // 5R INTERLOCKING ENGINE ARCHITECTURE</span>
                        <span class="cnm-adm-ov-section-meta cnm-adm-tabular">
                            <?php echo esc_html(number_format_i18n($activeEntitlements)); ?> Active DB Grants &middot; FULL 5R: <?php echo (int) $progCounts['full_cnm']; ?>
                            <?php if ($activeProgram !== 'all'): ?>
                                &middot; Filtered: <strong><?php echo esc_html(strtoupper($activeProgram)); ?></strong>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="cnm-5r-pipeline-nodes">
                        <?php
                        $pipelineEngines = [
                            'reconnect' => ['idx' => '01', 'name' => 'RECONNECT', 'sub' => (int) $progCounts['reconnect'] . ' Scholars · ' . (int) $lectureSessionsTotal . ' Watch'],
                            'reinforce' => ['idx' => '02', 'name' => 'REINFORCE', 'sub' => (int) $progCounts['reinforce'] . ' Scholars · ' . (int) $checkpointRunsTotal . ' Drills'],
                            'refocus'   => ['idx' => '03', 'name' => 'REFOCUS',   'sub' => (int) $progCounts['refocus'] . ' Scholars · ' . (int) $focusBlocksTotal . ' Blocks'],
                            'rewire'    => ['idx' => '04', 'name' => 'REWIRE',    'sub' => (int) $progCounts['rewire'] . ' Scholars · ' . (int) $peakStreakDays . 'd Peak'],
                            'rise'      => ['idx' => '05', 'name' => 'RISE',      'sub' => (int) $progCounts['rise'] . ' Scholars · ' . (int) $verifiedTestsTotal . ' Tests'],
                        ];
                        foreach ($pipelineEngines as $engKey => $engMeta):
                            $isNodeActive = ($activeProgram === $engKey);
                            $nodeUrlArgs = $paginationBaseArgs;
                            if ($isNodeActive) {
                                unset($nodeUrlArgs['program']);
                            } else {
                                $nodeUrlArgs['program'] = $engKey;
                            }
                            $nodeUrl = add_query_arg($nodeUrlArgs, home_url('/admin'));
                        ?>
                            <a href="<?php echo esc_url($nodeUrl); ?>"
                               class="cnm-5r-node <?php echo $isNodeActive ? 'is-active' : ''; ?>"
                               data-engine="<?php echo esc_attr($engKey); ?>"
                               title="Filter Scholar Matrix by <?php echo esc_attr($engMeta['name']); ?>">
                                <span class="cnm-5r-node-top">
                                    <span class="cnm-5r-node-idx cnm-adm-tabular"><?php echo esc_html($engMeta['idx']); ?></span>
                                    <span class="cnm-5r-node-dot" aria-hidden="true"></span>
                                </span>
                                <span class="cnm-5r-node-title"><?php echo esc_html($engMeta['name']); ?></span>
                                <span class="cnm-5r-node-sub cnm-adm-tabular"><?php echo esc_html($engMeta['sub']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Right Zone: Live Lab Signal Stream (uses div[role=complementary] to avoid app.css fixed aside rule) -->
            <div class="cnm-lab-signal-panel" role="complementary" aria-label="Live Lab Signal Stream">
                <div class="cnm-5r-pipeline-head">
                    <span class="cnm-lab-coord">SIGNAL // LIVE 5R TELEMETRY</span>
                    <span class="cnm-kpi-eyebrow-pill">REAL-TIME DB TRUTH</span>
                </div>
                <div class="cnm-lab-signal-list" id="cnm-lab-signal-list">
                    <?php if (empty($liveLabSignals)): ?>
                        <div class="cnm-lab-signal-row">
                            <div class="cnm-lab-signal-copy">
                                <div class="cnm-lab-signal-title">Awaiting live telemetry signals</div>
                                <div class="cnm-lab-signal-meta">Focus blocks, checkpoints, and score logs appear here</div>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($liveLabSignals as $sig): ?>
                            <?php
                            $sigEng = strtoupper((string) ($sig['engine'] ?? 'REFOCUS'));
                            $sigClass = 'is-refocus';
                            if ($sigEng === 'RISE') {
                                $sigClass = 'is-rise';
                            } elseif ($sigEng === 'REINFORCE') {
                                $sigClass = 'is-reinforce';
                            } elseif ($sigEng === 'TRIAGE') {
                                $sigClass = 'is-triage';
                            }
                            ?>
                            <div class="cnm-lab-signal-row">
                                <div class="cnm-lab-signal-left">
                                    <span class="cnm-lab-signal-engine <?php echo esc_attr($sigClass); ?>"><?php echo esc_html($sigEng); ?></span>
                                    <div class="cnm-lab-signal-copy">
                                        <div class="cnm-lab-signal-title"><?php echo esc_html((string) ($sig['event_label'] ?? 'Telemetry Event')); ?></div>
                                        <div class="cnm-lab-signal-meta cnm-adm-tabular">
                                            <?php echo esc_html((string) ($sig['student_name'] ?? 'Scholar')); ?> #<?php echo (int) ($sig['student_id'] ?? 0); ?>
                                            <?php if (!empty($sig['is_fixture'])): ?> &middot; FIXTURE<?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="cnm-lab-signal-right">
                                    <span class="cnm-lab-signal-metric cnm-adm-tabular"><?php echo esc_html((string) ($sig['metric'] ?? '')); ?></span>
                                    <span class="cnm-lab-signal-time cnm-adm-tabular"><?php echo esc_html((string) ($sig['time_ago'] ?? '')); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- ZONE 3: Ultra-Sleek Lab Subsystems Ribbon (Preserves all 8 .cnm-console-card IDs) -->
        <section aria-label="CNM System Labs Subsystems">
            <div class="cnm-adm-ov-section-head">
                <h2 class="cnm-adm-ov-section-title">Lab Subsystems</h2>
                <span class="cnm-adm-ov-section-meta cnm-adm-tabular">8 Active Consoles &middot; Direct Switchboard</span>
            </div>
            <div class="cnm-adm-ov-console-grid">
                <a href="<?php echo esc_url(home_url('/admin/courses')); ?>" class="cnm-console-card" id="adminCardCurriculum">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                            <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Curriculum Matrix</strong>
                            <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $realCourses; ?></span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/reconnect-authoring')); ?>" class="cnm-console-card" id="adminCardAuthoring">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="12 2 2 7 12 12 22 7 12 2"></polygon>
                            <polyline points="2 17 12 22 22 17"></polyline>
                            <polyline points="2 12 12 17 22 12"></polyline>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">7-Tab Studio</strong>
                            <span class="cnm-console-metric is-emerald cnm-adm-tabular">7-Tab</span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/identities')); ?>" class="cnm-console-card" id="adminCardIdentities">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Identity Graph</strong>
                            <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $totalIdentities; ?></span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/orders')); ?>" class="cnm-console-card" id="adminCardOrders">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                            <line x1="1" y1="10" x2="23" y2="10"></line>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Admission Ledger</strong>
                            <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $totalOrders; ?></span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="cnm-console-card" id="adminCardDoubts">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Doubt Triage</strong>
                            <span class="cnm-console-metric cnm-adm-tabular <?php echo $openDoubts > 0 ? 'is-warn' : 'is-emerald'; ?>"><?php echo (int) $openDoubts; ?> Open</span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/mentoring')); ?>" class="cnm-console-card" id="adminCardMentoring">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 20h9"></path>
                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Mentorship Loop</strong>
                            <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $sharedReviews; ?> Shared</span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/live-sessions')); ?>" class="cnm-console-card" id="adminCardLiveSessions">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="23 7 16 12 23 17 23 7"></polygon>
                            <rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Live Broadcasts</strong>
                            <span class="cnm-console-metric cnm-adm-tabular"><?php echo (int) $upcomingSessions; ?></span>
                        </div>
                    </div>
                </a>

                <a href="<?php echo esc_url(home_url('/admin/beta')); ?>" class="cnm-console-card" id="adminCardBeta">
                    <span class="cnm-console-icon" aria-hidden="true">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                    </span>
                    <div class="cnm-console-body">
                        <div class="cnm-console-title-row">
                            <strong class="cnm-console-title">Lab Diagnostics</strong>
                            <span class="cnm-console-metric is-emerald cnm-adm-tabular">Nominal</span>
                        </div>
                    </div>
                </a>
            </div>
        </section>

        <!-- ZONE 4: Full-Width Scholar Intelligence Matrix & Sponsor Graph -->
        <section class="cnm-adm-ov-panel" aria-label="Scholar Intelligence Matrix and Sponsor Graph Workspace">

            <!-- Top Workspace Segmented Bar -->
            <div class="cnm-os-workspace-bar">
                <div class="cnm-os-seg-group" role="tablist" aria-label="Workspace directory tabs">
                    <button
                        type="button"
                        role="tab"
                        id="cnm-tab-btn-students"
                        aria-controls="cnm-tab-pane-students"
                        aria-selected="true"
                        class="cnm-os-seg-tab is-active cnm-adm-tabular"
                        onclick="window.cnmSwitchWorkspaceTab('students')"
                    >
                        <span>Scholar Intelligence Matrix</span>
                        <span class="cnm-os-seg-count"><?php echo (int) $totalStudents; ?></span>
                    </button>
                    <button
                        type="button"
                        role="tab"
                        id="cnm-tab-btn-sponsors"
                        aria-controls="cnm-tab-pane-sponsors"
                        aria-selected="false"
                        class="cnm-os-seg-tab cnm-adm-tabular"
                        onclick="window.cnmSwitchWorkspaceTab('sponsors')"
                    >
                        <span>Sponsor Graph</span>
                        <span class="cnm-os-seg-count"><?php echo (int) $totalMappings; ?></span>
                    </button>
                </div>

                <div class="cnm-os-seg-group" id="cnm-cohort-quick-switch" role="group" aria-label="Cohort scope switcher">
                    <button
                        type="button"
                        id="cnm-cohort-btn-real"
                        class="cnm-os-cohort-btn cnm-adm-tabular <?php echo !$showFixtures ? 'is-active' : ''; ?>"
                        aria-pressed="<?php echo !$showFixtures ? 'true' : 'false'; ?>"
                        onclick="window.setFixtureCohortMode('0')"
                    >
                        Real Cohort (<?php echo (int) $realStudents; ?>)
                    </button>
                    <button
                        type="button"
                        id="cnm-cohort-btn-all"
                        class="cnm-os-cohort-btn cnm-adm-tabular <?php echo $showFixtures ? 'is-active' : ''; ?>"
                        aria-pressed="<?php echo $showFixtures ? 'true' : 'false'; ?>"
                        onclick="window.setFixtureCohortMode('1')"
                    >
                        Fixtures Vault (<?php echo (int) $totalAllStudents; ?>)
                    </button>
                </div>
            </div>

            <!-- PANE 1: Sticky Filter Bar + Quick Stream Pills + Scholar Intelligence Table -->
            <div id="cnm-tab-pane-students" role="tabpanel" aria-labelledby="cnm-tab-btn-students">
                <form method="GET" action="<?php echo esc_url(home_url('/admin')); ?>" class="cnm-adm-ov-toolbar" id="cnm-admin-dir-filter-form">
                    <input type="hidden" name="show_fixtures" id="cnm-show-fixtures-input" value="<?php echo $showFixtures ? '1' : '0'; ?>">
                    <input type="hidden" name="triage" id="cnm-triage-input" value="<?php echo $triageOnly ? '1' : '0'; ?>">

                    <div class="cnm-adm-ov-search-wrap">
                        <label for="cnm-admin-student-search" class="screen-reader-text">Search scholars</label>
                        <input
                            id="cnm-admin-student-search"
                            type="text"
                            name="search"
                            class="cnm-adm-ov-input"
                            placeholder="Search scholar by name, email, @login, or #ID..."
                            value="<?php echo esc_attr($activeSearch); ?>"
                        >
                    </div>

                    <div class="cnm-adm-ov-filter-selects">
                        <select name="program" class="cnm-adm-ov-select" aria-label="Filter by program" onchange="this.form.submit()">
                            <option value="all" <?php selected($activeProgram, 'all'); ?>>All Programs</option>
                            <option value="reconnect" <?php selected($activeProgram, 'reconnect'); ?>>RECONNECT</option>
                            <option value="reinforce" <?php selected($activeProgram, 'reinforce'); ?>>REINFORCE</option>
                            <option value="refocus" <?php selected($activeProgram, 'refocus'); ?>>REFOCUS</option>
                            <option value="rewire" <?php selected($activeProgram, 'rewire'); ?>>REWIRE</option>
                            <option value="rise" <?php selected($activeProgram, 'rise'); ?>>RISE</option>
                            <option value="full_cnm" <?php selected($activeProgram, 'full_cnm'); ?>>Full CNM (All 5)</option>
                            <option value="unentitled" <?php selected($activeProgram, 'unentitled'); ?>>Unentitled (0 Programs)</option>
                        </select>

                        <select name="exam" class="cnm-adm-ov-select" aria-label="Filter by target exam" onchange="this.form.submit()">
                            <option value="all" <?php selected($activeExam, 'all'); ?>>All Exams</option>
                            <option value="NEET" <?php selected($activeExam, 'NEET'); ?>>NEET</option>
                            <option value="JEE" <?php selected($activeExam, 'JEE'); ?>>JEE</option>
                        </select>

                        <select name="status" class="cnm-adm-ov-select" aria-label="Filter by account status" onchange="this.form.submit()">
                            <option value="all" <?php selected($activeStatus, 'all'); ?>>All Status</option>
                            <option value="active" <?php selected($activeStatus, 'active'); ?>>Active Only</option>
                            <option value="disabled" <?php selected($activeStatus, 'disabled'); ?>>Disabled Only</option>
                        </select>
                    </div>

                    <div class="cnm-adm-ov-toolbar-actions">
                        <button type="submit" class="cnm-adm-btn cnm-adm-btn-primary">Search</button>
                        <?php if ($hasActiveFilter): ?>
                            <a href="<?php echo esc_url(home_url('/admin')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php
                $quickBaseArgs = array_filter([
                    'show_fixtures' => $showFixtures ? '1' : null,
                ]);
                $isAllQuick = ($activeExam === 'all' && $activeProgram === 'all' && !$triageOnly && $activeStatus === 'all' && $activeSearch === '');
                ?>
                <div class="cnm-lab-quick-pills" role="navigation" aria-label="Quick cohort stream filters">
                    <a href="<?php echo esc_url(add_query_arg($quickBaseArgs, home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $isAllQuick ? 'is-active' : ''; ?>">All Scholars (<?php echo (int) ($showFixtures ? $totalAllStudents : $realStudents); ?>)</a>
                    <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeExam === 'NEET' ? [] : ['exam' => 'NEET']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeExam === 'NEET' ? 'is-active' : ''; ?>">NEET Stream (<?php echo (int) $neetScholars; ?>)</a>
                    <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeExam === 'JEE' ? [] : ['exam' => 'JEE']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeExam === 'JEE' ? 'is-active' : ''; ?>">JEE Stream (<?php echo (int) $jeeScholars; ?>)</a>
                    <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $activeProgram === 'full_cnm' ? [] : ['program' => 'full_cnm']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $activeProgram === 'full_cnm' ? 'is-active' : ''; ?>">Full 5R Engine (<?php echo (int) ($progCounts['full_cnm'] ?? 0); ?>)</a>
                    <a href="<?php echo esc_url(add_query_arg(array_merge($quickBaseArgs, $triageOnly ? [] : ['triage' => '1']), home_url('/admin'))); ?>" class="cnm-lab-quick-pill cnm-adm-tabular <?php echo $triageOnly ? 'is-active' : ''; ?>">Triage Alert (<?php echo (int) $openDoubts; ?> Open)</a>
                </div>

                <?php if ($autoFixtureFallback): ?>
                    <div class="cnm-adm-ov-alert is-info" role="status">
                        <span>No real scholar profiles matched &ldquo;<?php echo esc_html($activeSearch); ?>&rdquo; &mdash; automatically showing matching test fixture accounts.</span>
                    </div>
                <?php endif; ?>

                <div class="cnm-os-table-meta-bar cnm-adm-tabular">
                    <span>
                        Showing <strong><?php echo (int) $displayedCount; ?></strong> of <strong><?php echo (int) $totalStudents; ?></strong>
                        <?php echo ($showFixtures || $autoFixtureFallback) ? 'scholar profiles (including isolated fixtures)' : 'real scholar profiles'; ?>
                    </span>
                    <span>Source: Authoritative <code>wp_cnm_entitlements</code> + Live 5R Lab Telemetry</span>
                </div>

                <?php if (empty($studentRows)): ?>
                    <div class="cnm-adm-ov-alert is-info" role="status">
                        <span>No scholar profiles matched the active filter criteria. Reset filters or switch to Fixtures Vault to broaden search.</span>
                    </div>
                <?php else: ?>
                    <div class="cnm-os-table-wrap">
                        <table class="cnm-os-table" id="cnm-os-students-table">
                            <thead>
                                <tr>
                                    <th scope="col">Scholar</th>
                                    <th scope="col">Stream &amp; Cohort</th>
                                    <th scope="col">5R Engine Access</th>
                                    <th scope="col">Cognitive &amp; Lab Telemetry</th>
                                    <th scope="col" class="is-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($studentRows as $row): ?>
                                    <?php
                                    $sid = (int) ($row['id'] ?? 0);
                                    $dispName = (string) ($row['display_name'] ?? ('Student #' . $sid));
                                    $initials = $extractInitials($dispName);
                                    $tone = $sid % 6;
                                    $userLogin = (string) ($row['user_login'] ?? '');
                                    $userEmail = (string) ($row['user_email'] ?? '');
                                    $classLabel = (string) ($row['class_label'] ?? 'Unset');
                                    $examLabel = (string) ($row['exam_label'] ?? 'Unset');
                                    $isDisabled = !empty($row['is_disabled']);
                                    $isFixture = !empty($row['is_fixture']);
                                    $isSwitched = ($switchedStudentId === $sid);
                                    $ents = is_array($row['entitlements'] ?? null) ? $row['entitlements'] : [];
                                    $pulse = isset($jsStudentMap[(string) $sid]['pulse'])
                                        ? $jsStudentMap[(string) $sid]['pulse']
                                        : [
                                            'open_doubts'  => 0,
                                            'total_doubts' => 0,
                                            'orders_count' => 0,
                                            'paid_orders'  => 0,
                                            'parents'      => [],
                                        ];

                                    $rowClasses = ['cnm-os-student-row'];
                                    if ($isSwitched) {
                                        $rowClasses[] = 'is-switched';
                                    }
                                    if ($isDisabled) {
                                        $rowClasses[] = 'is-disabled';
                                    }

                                    $activeProgCount = 0;
                                    foreach ($canonicalPrograms as $pKey => $pLabel) {
                                        if (!empty($ents[$pKey]['active'])) {
                                            $activeProgCount++;
                                        }
                                    }
                                    $hasFullBadge = (!empty($ents['full_cnm']['active']) || $activeProgCount === 5);
                                    $hasAnyActiveEnt = ($activeProgCount > 0 || $hasFullBadge);

                                    $parentCount = count($pulse['parents'] ?? []);
                                    $ordersCount = (int) ($pulse['orders_count'] ?? 0);
                                    $openDoubtsRow = (int) ($pulse['open_doubts'] ?? 0);
                                    ?>
                                    <tr class="<?php echo esc_attr(implode(' ', $rowClasses)); ?>" id="student-row-<?php echo (int) $sid; ?>" data-student-id="<?php echo (int) $sid; ?>">
                                        <td data-label="Scholar">
                                            <div class="cnm-os-student-cell">
                                                <span class="cnm-os-avatar" data-tone="<?php echo (int) $tone; ?>" aria-hidden="true">
                                                    <?php echo esc_html($initials); ?>
                                                </span>
                                                <div class="cnm-student-identity">
                                                    <div class="cnm-student-name-row">
                                                        <span class="cnm-student-name"><?php echo esc_html($dispName); ?></span>
                                                        <span class="cnm-student-id-pill cnm-adm-tabular">#<?php echo (int) $sid; ?></span>
                                                        <?php if ($isFixture): ?>
                                                            <span class="cnm-badge is-fixture">TEST FIXTURE</span>
                                                        <?php else: ?>
                                                            <span class="cnm-badge is-student">STUDENT</span>
                                                        <?php endif; ?>
                                                        <?php if ($isDisabled): ?>
                                                            <span class="cnm-badge is-disabled">DISABLED</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="cnm-student-meta-line">
                                                        <?php echo esc_html($userEmail); ?> &middot; @<?php echo esc_html($userLogin); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <td data-label="Stream &amp; Cohort">
                                            <?php if ($examLabel !== 'Unset' || $classLabel !== 'Unset'): ?>
                                                <span class="cnm-badge is-exam">
                                                    <?php
                                                    $academicParts = [];
                                                    if ($examLabel !== 'Unset') {
                                                        $academicParts[] = $examLabel;
                                                    }
                                                    if ($classLabel !== 'Unset') {
                                                        $academicParts[] = $classLabel;
                                                    }
                                                    echo esc_html(implode(' · ', $academicParts));
                                                    ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="cnm-badge is-none">Profile Unset</span>
                                            <?php endif; ?>
                                        </td>

                                        <td data-label="5R Engine Access">
                                            <div class="cnm-os-ent-pills">
                                                <?php if (!$hasAnyActiveEnt): ?>
                                                    <span class="cnm-ent-pill is-none">No active grants</span>
                                                <?php else: ?>
                                                    <?php if ($hasFullBadge): ?>
                                                        <span class="cnm-ent-pill is-full cnm-adm-tabular" title="All 5 CNM Programs Active">FULL CNM</span>
                                                    <?php endif; ?>
                                                    <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                                                        <?php
                                                        $pEnt = $ents[$pKey] ?? [];
                                                        if (empty($pEnt['active'])) {
                                                            continue;
                                                        }
                                                        $shortCode = $shortProgramCodes[$pKey] ?? strtoupper(substr($pKey, 0, 2));
                                                        $isUnlim = !empty($pEnt['is_unlimited']);
                                                        $expLabel = !empty($pEnt['expires_label']) ? (string) $pEnt['expires_label'] : '';
                                                        $pSource = !empty($pEnt['source']) ? (string) $pEnt['source'] : 'entitlement';
                                                        $suffix = $isUnlim ? ' · ∞' : ($expLabel !== '' && strtolower($expLabel) !== 'unlimited' ? (' · ' . $expLabel) : '');
                                                        $pillClass = 'cnm-ent-pill cnm-adm-tabular ' . (!empty($pEnt['expiring_soon']) ? 'is-expiring' : 'is-active');
                                                        $tooltip = $pLabel . ($expLabel !== '' ? (' · ' . $expLabel) : ($isUnlim ? ' · Unlimited' : '')) . ' · Source: ' . $pSource;
                                                        ?>
                                                        <span class="<?php echo esc_attr($pillClass); ?>" data-prog="<?php echo esc_attr($pKey); ?>" title="<?php echo esc_attr($tooltip); ?>">
                                                            <?php echo esc_html($shortCode . $suffix); ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <?php
                                        $calibState = (string) ($pulse['calibration_state'] ?? 'STANDBY');
                                        $focusMinsRow = (int) ($pulse['focus_minutes'] ?? 0);
                                        $streakRow = (int) ($pulse['current_streak'] ?? 0);
                                        $chkRunsRow = (int) ($pulse['checkpoints_run'] ?? 0);
                                        $bestScoreRow = $pulse['best_score'] ?? null;
                                        $bestMaxRow = $pulse['best_max'] ?? null;
                                        ?>
                                        <td data-label="Cognitive &amp; Lab Telemetry">
                                            <div class="cnm-os-pulse-pills">
                                                <?php if ($calibState === 'TRIAGE_ALERT'): ?>
                                                    <span class="cnm-calib-badge is-triage cnm-adm-tabular">&#9679; Triage (<?php echo (int) $openDoubtsRow; ?>)</span>
                                                <?php elseif ($calibState === 'ACTIVE_FLOW'): ?>
                                                    <span class="cnm-calib-badge is-flow cnm-adm-tabular">&#9679; Active Flow</span>
                                                <?php elseif ($calibState === 'CALIBRATING'): ?>
                                                    <span class="cnm-calib-badge is-calibrating cnm-adm-tabular">&#9676; Calibrating</span>
                                                <?php else: ?>
                                                    <span class="cnm-calib-badge is-standby cnm-adm-tabular">&#9675; Standby</span>
                                                <?php endif; ?>

                                                <?php if ($focusMinsRow > 0): ?>
                                                    <span class="cnm-pulse-pill is-sky cnm-adm-tabular"><?php echo (int) $focusMinsRow; ?>m Focus</span>
                                                <?php endif; ?>

                                                <?php if ($streakRow > 0): ?>
                                                    <span class="cnm-pulse-pill is-linked cnm-adm-tabular"><?php echo (int) $streakRow; ?>d Streak</span>
                                                <?php endif; ?>

                                                <?php if ($bestScoreRow !== null): ?>
                                                    <span class="cnm-pulse-pill is-sky cnm-adm-tabular">Best <?php echo esc_html((string) round((float) $bestScoreRow)); ?><?php echo $bestMaxRow ? '/' . (int) round((float) $bestMaxRow) : ''; ?></span>
                                                <?php elseif ($chkRunsRow > 0): ?>
                                                    <span class="cnm-pulse-pill cnm-adm-tabular"><?php echo (int) $chkRunsRow . ' ' . ($chkRunsRow === 1 ? 'Drill' : 'Drills'); ?></span>
                                                <?php endif; ?>

                                                <?php if ($parentCount > 0): ?>
                                                    <span class="cnm-pulse-pill is-linked cnm-adm-tabular"><?php echo (int) $parentCount . ' ' . ($parentCount === 1 ? 'Sponsor' : 'Sponsors'); ?></span>
                                                <?php endif; ?>

                                                <?php if ($focusMinsRow === 0 && $streakRow === 0 && $bestScoreRow === null && $chkRunsRow === 0 && $openDoubtsRow === 0 && $parentCount === 0): ?>
                                                    <span class="cnm-pulse-pill is-muted cnm-adm-tabular">0 sessions &middot; Ready</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <td data-label="Actions" class="is-right">
                                            <div class="cnm-os-row-actions">
                                                <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-inline-form">
                                                    <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                                                    <input type="hidden" name="student_id" value="<?php echo (int) $sid; ?>">
                                                    <button type="submit" class="cnm-adm-btn <?php echo $isSwitched ? 'cnm-adm-btn-emerald' : 'cnm-adm-btn-outline-gold'; ?>">
                                                        <?php echo $isSwitched ? 'In Lab' : 'Enter Lab &#8599;'; ?>
                                                    </button>
                                                </form>
                                                <button
                                                    type="button"
                                                    class="cnm-adm-btn cnm-adm-btn-ghost cnm-btn-inspect-360"
                                                    data-student-id="<?php echo (int) $sid; ?>"
                                                    onclick="window.cnmOpenStudent360(<?php echo (int) $sid; ?>, this)"
                                                >360&deg; Dossier &rsaquo;</button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- State-Preserving Pagination Footer -->
                <?php if ($totalPages > 1): ?>
                    <nav class="cnm-adm-ov-pagination" aria-label="Student directory pagination">
                        <span class="cnm-adm-ov-panel-sub cnm-adm-tabular">
                            Page <?php echo (int) $page; ?> of <?php echo (int) $totalPages; ?> &middot; <?php echo (int) $totalStudents; ?> matching <?php echo $totalStudents === 1 ? 'account' : 'accounts'; ?>
                        </span>
                        <div class="cnm-adm-ov-header-actions">
                            <?php if ($page > 1): ?>
                                <a
                                    href="<?php echo esc_url(add_query_arg(array_merge($paginationBaseArgs, ['page' => $page - 1]), home_url('/admin'))); ?>"
                                    class="cnm-adm-btn cnm-adm-btn-ghost"
                                >&larr; Previous</a>
                            <?php endif; ?>
                            <?php if ($page < $totalPages): ?>
                                <a
                                    href="<?php echo esc_url(add_query_arg(array_merge($paginationBaseArgs, ['page' => $page + 1]), home_url('/admin'))); ?>"
                                    class="cnm-adm-btn cnm-adm-btn-ghost"
                                >Next &rarr;</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </div>

            <!-- PANE 2: Full-Width Searchable Sponsor & Parent Linkages Table -->
            <div id="cnm-tab-pane-sponsors" role="tabpanel" aria-labelledby="cnm-tab-btn-sponsors" hidden>
                <div class="cnm-sponsor-toolbar">
                    <div class="cnm-sponsor-toolbar-left">
                        <label for="cnm-sponsor-search" class="screen-reader-text">Search sponsor links</label>
                        <input
                            type="search"
                            id="cnm-sponsor-search"
                            class="cnm-adm-ov-input"
                            placeholder="Search parent, student, email, or relationship..."
                            oninput="filterSponsorMappings()"
                        >
                        <?php if ($fixtureMappings > 0): ?>
                            <button
                                type="button"
                                id="cnm-sponsor-fixture-toggle"
                                class="cnm-adm-ov-toggle-pill cnm-adm-tabular <?php echo $sponsorShowFixturesInitial ? 'is-active' : ''; ?>"
                                aria-pressed="<?php echo $sponsorShowFixturesInitial ? 'true' : 'false'; ?>"
                                onclick="toggleSponsorFixtures(this)"
                            >
                                Show Fixtures (<?php echo (int) $fixtureMappings; ?>)
                            </button>
                        <?php endif; ?>
                    </div>
                    <div id="cnm-sponsor-count-live" class="cnm-adm-tabular" aria-live="polite">
                        <?php
                        $initialVisibleSponsors = $sponsorShowFixturesInitial ? $totalMappings : $realMappings;
                        echo 'Showing ' . (int) $initialVisibleSponsors . ' of ' . (int) $totalMappings . ' parent-student ' . ($totalMappings === 1 ? 'link' : 'links');
                        ?>
                    </div>
                </div>

                <?php if ($sponsorAutoFixturePreview): ?>
                    <div id="cnm-sponsor-fallback-note">
                        0 verified real links yet &mdash; previewing <?php echo (int) $fixtureMappings; ?> isolated fixture <?php echo $fixtureMappings === 1 ? 'link' : 'links'; ?>.
                    </div>
                <?php endif; ?>

                <div id="cnm-sponsor-list">
                    <?php if (empty($mappings)): ?>
                        <div class="cnm-adm-ov-alert is-info" id="cnm-sponsor-empty-static">
                            <span>No active parent-student linkages found.</span>
                        </div>
                    <?php else: ?>
                        <div class="cnm-os-table-wrap">
                            <table class="cnm-os-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Parent Sponsor</th>
                                        <th scope="col">Relationship</th>
                                        <th scope="col">Linked Student</th>
                                        <th scope="col">Linked Date</th>
                                        <th scope="col" class="is-right">Privacy Scope</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($mappings as $map): ?>
                                        <?php
                                        $mapParentId = isset($map->parent_id) ? (int) $map->parent_id : 0;
                                        $mapParentName = isset($map->parent_name) ? (string) $map->parent_name : 'Parent';
                                        $mapParentEmail = isset($map->parent_email) ? (string) $map->parent_email : '';
                                        $mapStudentName = isset($map->student_name) ? (string) $map->student_name : 'Student';
                                        $mapStudentEmail = isset($map->student_email) ? (string) $map->student_email : '';
                                        $mapStudentId = isset($map->student_id) ? (int) $map->student_id : 0;
                                        $mapRel = !empty($map->relationship_label)
                                            ? (string) $map->relationship_label
                                            : ucfirst((string) ($map->relationship_type ?? 'Parent'));
                                        $mapIsFixture = !empty($map->is_fixture);
                                        $rawCreated = !empty($map->created_at) ? strtotime((string) $map->created_at) : false;
                                        $linkedDateLabel = $rawCreated ? wp_date('M j, Y', $rawCreated) : 'Recorded';
                                        $searchHaystack = strtolower(
                                            $mapParentName . ' ' . $mapParentEmail . ' ' . $mapStudentName . ' ' . $mapStudentEmail . ' ' . $mapRel . ' #' . $mapStudentId
                                        );
                                        ?>
                                        <tr
                                            class="cnm-sponsor-item"
                                            data-is-fixture="<?php echo $mapIsFixture ? '1' : '0'; ?>"
                                            data-search="<?php echo esc_attr($searchHaystack); ?>"
                                            <?php echo ($mapIsFixture && !$sponsorShowFixturesInitial) ? 'hidden' : ''; ?>
                                        >
                                            <td data-label="Parent Sponsor">
                                                <div class="cnm-os-student-cell">
                                                    <span class="cnm-os-avatar" data-tone="<?php echo (int) ($mapParentId % 6); ?>" aria-hidden="true">
                                                        <?php echo esc_html($extractInitials($mapParentName)); ?>
                                                    </span>
                                                    <div class="cnm-student-identity">
                                                        <div class="cnm-student-name-row">
                                                            <strong class="cnm-student-name"><?php echo esc_html($mapParentName); ?></strong>
                                                            <?php if ($mapIsFixture): ?>
                                                                <span class="cnm-badge is-fixture">FIXTURE</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <?php if ($mapParentEmail !== ''): ?>
                                                            <div class="cnm-student-meta-line"><?php echo esc_html($mapParentEmail); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td data-label="Relationship">
                                                <span class="cnm-sponsor-rel-pill"><?php echo esc_html($mapRel); ?></span>
                                            </td>
                                            <td data-label="Linked Student">
                                                <div class="cnm-student-name-row">
                                                    <strong class="cnm-student-name"><?php echo esc_html($mapStudentName); ?></strong>
                                                    <?php if ($mapStudentId > 0): ?>
                                                        <span class="cnm-student-id-pill cnm-adm-tabular">#<?php echo (int) $mapStudentId; ?></span>
                                                        <button
                                                            type="button"
                                                            class="cnm-adm-btn cnm-adm-btn-ghost"
                                                            onclick="window.cnmInspectOrNavigateStudent(<?php echo (int) $mapStudentId; ?>, this)"
                                                        >Inspect &rsaquo;</button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td data-label="Linked Date" class="cnm-adm-tabular">
                                                <?php echo esc_html($linkedDateLabel); ?>
                                            </td>
                                            <td data-label="Privacy Scope" class="is-right">
                                                <span class="cnm-badge is-student">Read-Only Enforced</span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="cnm-adm-ov-alert is-info" id="cnm-sponsor-empty-filtered" <?php echo $initialVisibleSponsors > 0 ? 'hidden' : ''; ?> style="margin-top: 12px;">
                            <span><?php echo $initialVisibleSponsors > 0 ? 'No sponsor links matched your search.' : '0 verified real parent links yet. Enable Show Fixtures to inspect isolated test links.'; ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </section>
    </div>

    <!-- ========================================================================
         SLIDE-OVER SHEET 1: Student 360° Inspector (#cnm-os-student-drawer)
         ======================================================================== -->
    <div id="cnm-os-student-drawer-backdrop" class="cnm-os-drawer-backdrop" hidden>
        <aside
            id="cnm-os-student-drawer"
            class="cnm-os-drawer"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cnm-360-student-name"
            tabindex="-1"
            hidden
        >
            <!-- Sticky Drawer Header -->
            <div class="cnm-os-drawer-head">
                <div class="cnm-os-drawer-identity">
                    <span id="cnm-360-avatar" class="cnm-os-avatar" data-tone="0" aria-hidden="true">ST</span>
                    <div class="cnm-student-identity">
                        <div class="cnm-student-name-row">
                            <h2 id="cnm-360-student-name" class="cnm-os-drawer-title">Scholar 360&deg; Dossier</h2>
                            <span id="cnm-360-student-id" class="cnm-student-id-pill cnm-adm-tabular">#0</span>
                        </div>
                        <div id="cnm-360-badges" class="cnm-student-name-row" style="margin-top: 5px;"></div>
                        <div id="cnm-360-meta" class="cnm-os-drawer-sub"></div>
                    </div>
                </div>
                <div class="cnm-os-drawer-head-actions">
                    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" class="cnm-inline-form">
                        <?php wp_nonce_field('cnm_admin_switch_action', 'cnm_admin_switch_nonce'); ?>
                        <input type="hidden" name="student_id" id="cnm-360-switch-student-id" value="">
                        <button type="submit" id="cnm-360-switch-btn" class="cnm-adm-btn cnm-adm-btn-outline-gold">Enter Scholar Lab &#8599;</button>
                    </form>
                    <button
                        type="button"
                        id="cnm-360-close-btn"
                        class="cnm-adm-icon-btn"
                        aria-label="Close Scholar 360 Dossier"
                        onclick="window.cnmCloseStudent360()"
                    >&#10005;</button>
                </div>
            </div>

            <!-- 3 Sub-Tabs Bar (>= 44px buttons) -->
            <div class="cnm-os-drawer-tabs" role="tablist" aria-label="Scholar 360 dossier sections">
                <button
                    type="button"
                    role="tab"
                    id="cnm-360-tab-btn-entitlements"
                    aria-controls="cnm-360-pane-entitlements"
                    aria-selected="true"
                    class="cnm-os-drawer-tab is-active"
                    onclick="window.cnmSwitch360Tab('entitlements')"
                >5R Engine Access</button>
                <button
                    type="button"
                    role="tab"
                    id="cnm-360-tab-btn-pulse"
                    aria-controls="cnm-360-pane-pulse"
                    aria-selected="false"
                    class="cnm-os-drawer-tab"
                    onclick="window.cnmSwitch360Tab('pulse')"
                >360&deg; Lab Telemetry</button>
                <button
                    type="button"
                    role="tab"
                    id="cnm-360-tab-btn-security"
                    aria-controls="cnm-360-pane-security"
                    aria-selected="false"
                    class="cnm-os-drawer-tab"
                    onclick="window.cnmSwitch360Tab('security')"
                >Security &amp; Status</button>
            </div>

            <!-- Single Authoritative POST /admin/permissions Form across Tab A + Tab C -->
            <form
                id="cnm-360-perm-form"
                class="cnm-os-drawer-form"
                method="POST"
                action="<?php echo esc_url(home_url('/admin/permissions')); ?>"
                data-student-name=""
                data-student-id=""
                onsubmit="return handleStudentPermSubmit(event, this);"
            >
                <?php wp_nonce_field('cnm_admin_permissions_action', 'cnm_admin_permissions_nonce'); ?>
                <input type="hidden" name="student_id" id="cnm-360-form-student-id" value="">
                <input type="hidden" name="return_query" value="<?php echo esc_attr($return_query); ?>">

                <div class="cnm-os-drawer-body">

                    <!-- SUB-TAB A: 5R Entitlements & Terms -->
                    <div id="cnm-360-pane-entitlements" role="tabpanel" aria-labelledby="cnm-360-tab-btn-entitlements">
                        <span class="cnm-360-section-label">Canonical 5R Program Matrix</span>
                        <div class="cnm-5r-matrix-list" role="group" aria-label="5R program entitlements">
                            <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                                <label class="cnm-access-check-pill">
                                    <span class="cnm-access-check-left">
                                        <input
                                            type="checkbox"
                                            name="access_<?php echo esc_attr($pKey); ?>"
                                            id="cnm-360-chk-<?php echo esc_attr($pKey); ?>"
                                            value="1"
                                            data-initial-active="0"
                                            data-prod-key="<?php echo esc_attr($pKey); ?>"
                                            data-prod-label="<?php echo esc_attr($pLabel); ?>"
                                            onchange="syncFullCnmMatrix(this.form, this)"
                                        >
                                        <span>
                                            <strong><?php echo esc_html($pLabel); ?></strong>
                                            <span class="cnm-student-meta-line" style="display: block; font-weight: 500;"><?php echo esc_html($programDescriptions[$pKey] ?? ''); ?></span>
                                        </span>
                                    </span>
                                    <span id="cnm-360-term-<?php echo esc_attr($pKey); ?>" class="cnm-ent-pill is-none cnm-adm-tabular">Not granted</span>
                                </label>
                            <?php endforeach; ?>

                            <label class="cnm-access-check-pill is-full">
                                <span class="cnm-access-check-left">
                                    <input
                                        type="checkbox"
                                        name="access_full_cnm"
                                        id="cnm-360-chk-full_cnm"
                                        value="1"
                                        data-initial-active="0"
                                        data-prod-key="full_cnm"
                                        data-prod-label="FULL CNM (All 5)"
                                        onchange="syncFullCnmMatrix(this.form, this)"
                                    >
                                    <span>
                                        <strong>FULL CNM (All 5 Programs)</strong>
                                        <span class="cnm-student-meta-line" style="display: block; font-weight: 500;">Two-way sync across all 5 canonical programs</span>
                                    </span>
                                </span>
                                <span id="cnm-360-term-full_cnm" class="cnm-ent-pill is-none cnm-adm-tabular">Bundle</span>
                            </label>
                        </div>

                        <div class="cnm-grant-terms-bar" style="margin-top: 14px;">
                            <label for="cnm-360-duration-type">Grant Terms (for newly enabled programs):</label>
                            <select
                                id="cnm-360-duration-type"
                                name="default_duration_type"
                                class="cnm-adm-ov-select duration-type-select"
                                onchange="toggleStudentExpiry(this)"
                            >
                                <option value="" selected>Preserve existing terms / choose for new access</option>
                                <option value="unlimited">Lifetime / Unlimited Access</option>
                                <option value="finite">Finite Expiry Date</option>
                            </select>
                            <div class="student-expiry-container" hidden>
                                <label for="cnm-360-expires-at">Expiration Date:</label>
                                <input
                                    type="date"
                                    id="cnm-360-expires-at"
                                    name="default_expires_at"
                                    class="cnm-adm-ov-input"
                                >
                            </div>
                        </div>
                        <div class="cnm-inline-error student-term-error" role="alert" hidden style="margin-top: 10px;"></div>
                    </div>

                    <!-- SUB-TAB B: 360° Cognitive & Lab Telemetry -->
                    <div id="cnm-360-pane-pulse" role="tabpanel" aria-labelledby="cnm-360-tab-btn-pulse" hidden>
                        <span class="cnm-360-section-label">Enrollment &amp; Engine Posture</span>
                        <div class="cnm-360-pulse-grid">
                            <div class="cnm-360-stat-card">
                                <span class="cnm-adm-ov-kpi-eyebrow">Enrolled</span>
                                <div id="cnm-360-pulse-registered" class="cnm-360-stat-val cnm-adm-tabular">&mdash;</div>
                            </div>
                            <div class="cnm-360-stat-card">
                                <span class="cnm-adm-ov-kpi-eyebrow">Active 5R Engines</span>
                                <div id="cnm-360-pulse-ent-count" class="cnm-360-stat-val cnm-adm-tabular">0 / 5 Active</div>
                            </div>
                        </div>

                        <span class="cnm-360-section-label" style="margin-top: 14px; display: block;">360&deg; Cognitive &amp; Lab Telemetry (6-Pod Matrix)</span>
                        <div class="cnm-360-pulse-grid" id="cnm-360-telemetry-grid">
                            <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                                <span class="cnm-adm-ov-kpi-eyebrow">Deep-Work Focus &middot; REFOCUS</span>
                                <div id="cnm-360-pulse-focus" class="cnm-360-stat-val cnm-adm-tabular">0 Blocks &middot; 0m</div>
                            </div>
                            <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                                <span class="cnm-adm-ov-kpi-eyebrow">Consistency &amp; XP &middot; REWIRE</span>
                                <div id="cnm-360-pulse-streak" class="cnm-360-stat-val cnm-adm-tabular">0d Streak &middot; 0 XP</div>
                            </div>
                            <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                                <span class="cnm-adm-ov-kpi-eyebrow">Concept Coverage &middot; RECONNECT</span>
                                <div id="cnm-360-pulse-concepts" class="cnm-360-stat-val cnm-adm-tabular">0/0 Done &middot; 0m</div>
                            </div>
                            <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                                <span class="cnm-adm-ov-kpi-eyebrow">Practice Drills &middot; REINFORCE</span>
                                <div id="cnm-360-pulse-checkpoints" class="cnm-360-stat-val cnm-adm-tabular">0 Runs</div>
                            </div>
                            <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                                <span class="cnm-adm-ov-kpi-eyebrow">Verified Scores &middot; RISE</span>
                                <div id="cnm-360-pulse-scores" class="cnm-360-stat-val cnm-adm-tabular">0 Verified Tests</div>
                            </div>
                            <div class="cnm-360-stat-card cnm-360-telemetry-pod">
                                <span class="cnm-adm-ov-kpi-eyebrow">Triage &amp; Intake</span>
                                <div id="cnm-360-pulse-triage" class="cnm-360-stat-val cnm-adm-tabular">0 Open &middot; 0/0 Paid</div>
                            </div>
                        </div>

                        <div class="cnm-360-pulse-actions">
                            <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Doubt Triage &#8599;</a>
                            <a href="<?php echo esc_url(home_url('/admin/orders')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Admission Ledger &#8599;</a>
                            <a href="<?php echo esc_url(home_url('/admin/reviews')); ?>" class="cnm-adm-btn cnm-adm-btn-ghost">Mentorship Loop &#8599;</a>
                        </div>

                        <div style="margin-top: 16px;">
                            <span class="cnm-360-section-label">Linked Parent Sponsors</span>
                            <div id="cnm-360-pulse-parents" class="cnm-360-parent-list"></div>
                        </div>
                    </div>

                    <!-- SUB-TAB C: Security & Status -->
                    <div id="cnm-360-pane-security" role="tabpanel" aria-labelledby="cnm-360-tab-btn-security" hidden>
                        <div class="cnm-grant-terms-bar">
                            <label for="cnm-360-new-pwd">Reset Student Password (Optional)</label>
                            <p class="cnm-adm-ov-panel-sub">Leave blank to keep existing credentials unchanged. Minimum 8 characters.</p>
                            <div class="cnm-prov-pwd-group">
                                <input
                                    type="password"
                                    id="cnm-360-new-pwd"
                                    name="new_password"
                                    autocomplete="new-password"
                                    minlength="8"
                                    class="cnm-adm-ov-input"
                                    placeholder="New password (min 8 chars)"
                                >
                                <button
                                    type="button"
                                    id="cnm-360-pwd-toggle-btn"
                                    class="cnm-adm-icon-btn"
                                    aria-label="Show or hide new password"
                                    onclick="togglePasswordVisibility('cnm-360-new-pwd', this)"
                                >
                                    <svg class="eye-icon-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                    <svg class="eye-icon-closed" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
                                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                        <line x1="1" y1="1" x2="23" y2="23"></line>
                                    </svg>
                                    <span>Show</span>
                                </button>
                                <button
                                    type="button"
                                    class="cnm-adm-icon-btn"
                                    onclick="generateFieldPassword('cnm-360-new-pwd', this)"
                                >Generate</button>
                                <button
                                    type="button"
                                    class="cnm-adm-icon-btn"
                                    onclick="copyFieldPassword('cnm-360-new-pwd', this)"
                                >Copy</button>
                            </div>
                            <div class="cnm-inline-error student-pwd-error" role="alert" hidden></div>
                        </div>

                        <div class="cnm-grant-terms-bar" style="margin-top: 14px;">
                            <span class="cnm-360-section-label" style="margin-bottom: 0;">Account Login Status</span>
                            <label class="cnm-access-check-pill is-danger-soft">
                                <span class="cnm-access-check-left">
                                    <input
                                        type="checkbox"
                                        id="cnm-360-account-disabled"
                                        name="account_disabled"
                                        value="1"
                                        data-initial-disabled="0"
                                    >
                                    <span>
                                        <strong>Disable Account</strong>
                                        <span class="cnm-student-meta-line" style="display: block; font-weight: 500;">Blocks student dashboard login while preserving academic data</span>
                                    </span>
                                </span>
                            </label>
                        </div>
                    </div>

                </div>

                <!-- Sticky Drawer Footer -->
                <div class="cnm-os-drawer-foot">
                    <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCloseStudent360()">Cancel</button>
                    <button type="submit" id="cnm-360-save-btn" class="cnm-adm-btn cnm-adm-btn-primary">Save Entitlements &amp; Security</button>
                </div>
            </form>
        </aside>
    </div>

    <!-- ========================================================================
         SLIDE-OVER SHEET 2: + Provision New Student (#cnm-os-provision-drawer)
         ======================================================================== -->
    <div id="cnm-os-provision-drawer-backdrop" class="cnm-os-drawer-backdrop" hidden>
        <aside
            id="cnm-os-provision-drawer"
            class="cnm-os-drawer"
            role="dialog"
            aria-modal="true"
            aria-labelledby="cnm-prov-heading"
            tabindex="-1"
            hidden
        >
            <div class="cnm-os-drawer-head">
                <div class="cnm-student-identity">
                    <h2 id="cnm-prov-heading" class="cnm-os-drawer-title">Enroll New Scholar</h2>
                    <p class="cnm-os-drawer-sub">Provision a verified scholar identity with multi-engine 5R entitlements, target stream, and duration terms.</p>
                </div>
                <div class="cnm-os-drawer-head-actions">
                    <button
                        type="button"
                        id="cnm-prov-close-btn"
                        class="cnm-adm-icon-btn"
                        aria-label="Close Provision Student Drawer"
                        onclick="window.cnmCloseProvisionDrawer()"
                    >&#10005;</button>
                </div>
            </div>

            <form
                method="POST"
                action="<?php echo esc_url(home_url('/admin/create-student')); ?>"
                class="cnm-os-drawer-form"
                id="cnm-provision-form"
                onsubmit="return validateProvisionForm(this);"
                novalidate
            >
                <?php wp_nonce_field('cnm_admin_create_student_action', 'cnm_admin_create_student_nonce'); ?>
                <input type="hidden" name="access_level" id="prov-legacy-access-level" value="reconnect">

                <div class="cnm-os-drawer-body">
                    <div class="cnm-prov-field">
                        <label for="prov-name" class="cnm-prov-label">Full Name</label>
                        <input type="text" id="prov-name" name="name" class="cnm-adm-ov-input" placeholder="e.g. Aarav Kulkarni" required>
                        <div class="cnm-inline-error" id="error-prov-name" role="alert" hidden></div>
                    </div>

                    <div class="cnm-prov-field">
                        <label for="prov-email" class="cnm-prov-label">Email Address</label>
                        <input type="email" id="prov-email" name="email" class="cnm-adm-ov-input" placeholder="student@domain.com" required>
                        <div class="cnm-inline-error" id="error-prov-email" role="alert" hidden></div>
                    </div>

                    <div class="cnm-prov-field">
                        <label for="prov-pwd" class="cnm-prov-label">Generated Password</label>
                        <div class="cnm-prov-pwd-group">
                            <input
                                type="password"
                                name="password"
                                id="prov-pwd"
                                class="cnm-adm-ov-input"
                                value="<?php echo esc_attr(wp_generate_password(12, false)); ?>"
                                autocomplete="new-password"
                                required
                            >
                            <button
                                type="button"
                                class="cnm-adm-icon-btn"
                                aria-label="Show or hide generated password"
                                onclick="togglePasswordVisibility('prov-pwd', this)"
                            >
                                <svg class="eye-icon-open" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                <svg class="eye-icon-closed" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden>
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                    <line x1="1" y1="1" x2="23" y2="23"></line>
                                </svg>
                                <span>Show</span>
                            </button>
                            <button type="button" id="btn-copy-prov-pwd" class="cnm-adm-icon-btn" onclick="copyProvisionPassword(this)">Copy</button>
                            <button type="button" id="btn-regen-prov-pwd" class="cnm-adm-icon-btn" onclick="regenerateProvisionPassword(this)">Regenerate</button>
                        </div>
                        <div class="cnm-inline-error" id="error-prov-pwd" role="alert" hidden></div>
                    </div>

                    <div class="cnm-prov-row-2col">
                        <div class="cnm-prov-field">
                            <label for="prov-exam" class="cnm-prov-label">Target Exam</label>
                            <select id="prov-exam" name="target_exam" class="cnm-adm-ov-select">
                                <option value="">Unset</option>
                                <option value="NEET UG">NEET UG</option>
                                <option value="JEE Main &amp; Advanced">JEE Main &amp; Advanced</option>
                            </select>
                        </div>
                        <div class="cnm-prov-field">
                            <label for="prov-class" class="cnm-prov-label">Class / Cohort</label>
                            <select id="prov-class" name="class_level" class="cnm-adm-ov-select">
                                <option value="">Unset</option>
                                <option value="11">Class 11</option>
                                <option value="12">Class 12</option>
                                <option value="Dropper">Dropper</option>
                            </select>
                        </div>
                    </div>

                    <div class="cnm-prov-field">
                        <span class="cnm-prov-label" id="prov-programs-label">Program Entitlements</span>
                        <div class="cnm-prov-presets">
                            <button type="button" class="cnm-adm-btn cnm-adm-btn-outline-gold" onclick="applyProvisionPreset('full')">Full CNM (All 5)</button>
                            <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="applyProvisionPreset('core')">Academic Core (RC + RF)</button>
                        </div>
                        <div class="cnm-prov-prog-grid" role="group" aria-labelledby="prov-programs-label">
                            <?php foreach ($canonicalPrograms as $pKey => $pLabel): ?>
                                <label class="cnm-access-check-pill">
                                    <span class="cnm-access-check-left">
                                        <input
                                            type="checkbox"
                                            name="access_programs[]"
                                            value="<?php echo esc_attr($pKey); ?>"
                                            onchange="syncProvisionLegacyLevel(this.form)"
                                            <?php checked($pKey === 'reconnect'); ?>
                                        >
                                        <span><?php echo esc_html($pLabel); ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="cnm-inline-error" id="error-prov-programs" role="alert" hidden></div>
                    </div>

                    <div class="cnm-prov-field">
                        <label for="prov-duration-type" class="cnm-prov-label">Duration Term</label>
                        <select name="duration_type" id="prov-duration-type" class="cnm-adm-ov-select" onchange="toggleProvExpiry(this.value);" required>
                            <option value="">-- Select Duration Term --</option>
                            <option value="unlimited">Lifetime / Unlimited Access</option>
                            <option value="finite">Finite Expiry Date</option>
                        </select>
                        <div class="cnm-inline-error" id="error-prov-duration" role="alert" hidden></div>
                    </div>

                    <div class="cnm-prov-field" id="prov-expiry-container" hidden>
                        <label for="prov-expires-at" class="cnm-prov-label">Expiration Date</label>
                        <input type="date" name="expires_at" id="prov-expires-at" class="cnm-adm-ov-input">
                        <div class="cnm-inline-error" id="error-prov-expiry" role="alert" hidden></div>
                    </div>
                </div>

                <div class="cnm-os-drawer-foot">
                    <button type="button" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="window.cnmCloseProvisionDrawer()">Cancel</button>
                    <button type="submit" id="cnm-prov-submit-btn" class="cnm-adm-btn cnm-adm-btn-primary">Create &amp; Enroll Scholar</button>
                </div>
            </form>
        </aside>
    </div>

    <!-- ========================================================================
         Accessible Destructive Action Confirmation Modal (z-index: 10050)
         ======================================================================== -->
    <div
        id="cnm-admin-ov-confirm-modal"
        class="cnm-adm-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cnm-ov-modal-title"
        aria-describedby="cnm-ov-modal-desc"
        hidden
    >
        <div class="cnm-adm-modal-dialog">
            <h3 id="cnm-ov-modal-title" class="cnm-adm-modal-title">Confirm Access / Account Change</h3>
            <div id="cnm-ov-modal-desc" class="cnm-adm-modal-body"></div>
            <div class="cnm-adm-modal-actions">
                <button type="button" id="cnm-ov-modal-cancel" class="cnm-adm-btn cnm-adm-btn-ghost" onclick="closeAdminConfirmModal()">Cancel</button>
                <button type="button" id="cnm-ov-modal-confirm" class="cnm-adm-btn cnm-adm-btn-primary" onclick="confirmPendingPermSubmit()">Confirm &amp; Update</button>
            </div>
        </div>
    </div>
</div>

<script id="cnm-admin-student-rows-json" type="application/json"><?php echo wp_json_encode($jsStudentMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

<script>
(function () {
    'use strict';

    const CANONICAL_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'];
    const CANONICAL_PERM_NAMES = CANONICAL_KEYS.map(function (k) { return 'access_' + k; });
    const ADMIN_BASE_URL = <?php echo wp_json_encode(home_url('/admin'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const AUTO_OPEN_STUDENT_ID = <?php echo (int) $autoOpenStudentId; ?>;

    let studentRowsMap = {};
    try {
        const jsonEl = document.getElementById('cnm-admin-student-rows-json');
        if (jsonEl && jsonEl.textContent) {
            studentRowsMap = JSON.parse(jsonEl.textContent) || {};
        }
    } catch (err) {
        studentRowsMap = {};
    }
    window.cnmAdminOverviewRows = studentRowsMap;

    let pendingPermForm = null;
    let lastModalTrigger = null;
    let last360Trigger = null;
    let lastProvTrigger = null;

    // Strip transient feedback banners from browser URL history
    if (window.history && typeof window.history.replaceState === 'function') {
        try {
            const urlObj = new URL(window.location.href);
            let mutated = false;
            ['success_msg', 'error_msg'].forEach(function (param) {
                if (urlObj.searchParams.has(param)) {
                    urlObj.searchParams.delete(param);
                    mutated = true;
                }
            });
            if (mutated) {
                window.history.replaceState({}, document.title, urlObj.pathname + urlObj.search + urlObj.hash);
            }
        } catch (err) {
            // Ignore malformed URL edge cases
        }
    }

    // Workspace Segmented Tab Switcher (Students Directory <-> Sponsor Linkages)
    window.cnmSwitchWorkspaceTab = function (tabName) {
        const isSponsors = (tabName === 'sponsors');
        const btnStudents = document.getElementById('cnm-tab-btn-students');
        const btnSponsors = document.getElementById('cnm-tab-btn-sponsors');
        const paneStudents = document.getElementById('cnm-tab-pane-students');
        const paneSponsors = document.getElementById('cnm-tab-pane-sponsors');
        const cohortSwitch = document.getElementById('cnm-cohort-quick-switch');

        if (btnStudents) {
            btnStudents.classList.toggle('is-active', !isSponsors);
            btnStudents.setAttribute('aria-selected', !isSponsors ? 'true' : 'false');
        }
        if (btnSponsors) {
            btnSponsors.classList.toggle('is-active', isSponsors);
            btnSponsors.setAttribute('aria-selected', isSponsors ? 'true' : 'false');
        }
        if (paneStudents) paneStudents.hidden = isSponsors;
        if (paneSponsors) paneSponsors.hidden = !isSponsors;
        if (cohortSwitch) cohortSwitch.hidden = isSponsors;
    };

    // Cohort Fixture Quick-Switch (Real Cohort vs All w/ Fixtures)
    window.setFixtureCohortMode = function (val) {
        const hiddenInput = document.getElementById('cnm-show-fixtures-input');
        const form = document.getElementById('cnm-admin-dir-filter-form');
        if (!hiddenInput || !form) return;
        hiddenInput.value = val === '1' ? '1' : '0';
        form.submit();
    };

    window.toggleFixtureFilter = function (btn) {
        const hiddenInput = document.getElementById('cnm-show-fixtures-input');
        const nextVal = (hiddenInput && hiddenInput.value === '1') ? '0' : '1';
        if (btn) {
            btn.setAttribute('aria-pressed', nextVal === '1' ? 'true' : 'false');
            btn.classList.toggle('is-active', nextVal === '1');
        }
        window.setFixtureCohortMode(nextVal);
    };

    // Helper from Sponsor Linkages table: open 360° if student row is loaded on current page, else navigate
    window.cnmInspectOrNavigateStudent = function (studentId, triggerEl) {
        const key = String(studentId || '');
        if (key && studentRowsMap[key]) {
            window.cnmOpenStudent360(studentId, triggerEl);
            return;
        }
        if (studentId > 0) {
            window.location.href = ADMIN_BASE_URL + '?inspect_student=' + encodeURIComponent(String(studentId));
        }
    };

    // Student 360° Slide-Over Drawer Sub-Tabs
    window.cnmSwitch360Tab = function (subTab) {
        ['entitlements', 'pulse', 'security'].forEach(function (name) {
            const btn = document.getElementById('cnm-360-tab-btn-' + name);
            const pane = document.getElementById('cnm-360-pane-' + name);
            const active = (name === subTab);
            if (btn) {
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            }
            if (pane) {
                pane.hidden = !active;
            }
        });
    };

    function createBadgeEl(text, extraClass) {
        const span = document.createElement('span');
        span.className = 'cnm-badge' + (extraClass ? ' ' + extraClass : '');
        span.textContent = text;
        return span;
    }

    // Open Student 360° Slide-Over Sheet
    window.cnmOpenStudent360 = function (studentId, triggerEl) {
        const key = String(studentId || '');
        const row = studentRowsMap[key];
        if (!row) {
            if (studentId > 0) {
                window.location.href = ADMIN_BASE_URL + '?inspect_student=' + encodeURIComponent(key);
            }
            return false;
        }

        // Close provision drawer if open
        const provBackdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        if (provBackdrop && !provBackdrop.hidden) {
            window.cnmCloseProvisionDrawer(true);
        }

        last360Trigger = triggerEl || document.activeElement;

        const backdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-student-drawer');
        const form = document.getElementById('cnm-360-perm-form');
        if (!backdrop || !drawer || !form) return false;

        // 1. Header Identity
        const avatar = document.getElementById('cnm-360-avatar');
        const nameEl = document.getElementById('cnm-360-student-name');
        const idEl = document.getElementById('cnm-360-student-id');
        const badgesWrap = document.getElementById('cnm-360-badges');
        const metaEl = document.getElementById('cnm-360-meta');
        const switchInput = document.getElementById('cnm-360-switch-student-id');
        const switchBtn = document.getElementById('cnm-360-switch-btn');

        if (avatar) {
            avatar.textContent = row.initials || 'ST';
            avatar.setAttribute('data-tone', String(row.tone || 0));
        }
        if (nameEl) nameEl.textContent = row.display_name || ('Student #' + row.id);
        if (idEl) idEl.textContent = '#' + row.id;
        if (metaEl) metaEl.textContent = (row.user_email || '') + ' · @' + (row.user_login || '');

        if (badgesWrap) {
            badgesWrap.textContent = '';
            badgesWrap.appendChild(createBadgeEl(row.is_fixture ? 'TEST FIXTURE' : 'SCHOLAR', row.is_fixture ? 'is-fixture' : 'is-student'));
            if (row.is_disabled) {
                badgesWrap.appendChild(createBadgeEl('DISABLED', 'is-disabled'));
            }
            const streamParts = [];
            if (row.exam_label && row.exam_label !== 'Unset') streamParts.push(row.exam_label);
            if (row.class_label && row.class_label !== 'Unset') streamParts.push(row.class_label);
            if (streamParts.length > 0) {
                badgesWrap.appendChild(createBadgeEl(streamParts.join(' · '), 'is-exam'));
            } else {
                badgesWrap.appendChild(createBadgeEl('Profile Unset', 'is-none'));
            }
        }

        if (switchInput) switchInput.value = String(row.id);
        if (switchBtn) {
            switchBtn.textContent = row.is_switched ? 'In Scholar Lab' : 'Enter Scholar Lab ↗';
            switchBtn.className = 'cnm-adm-btn ' + (row.is_switched ? 'cnm-adm-btn-emerald' : 'cnm-adm-btn-outline-gold');
        }

        // 2. Form Hidden Fields & Reset Transient Controls
        delete form.dataset.confirmed;
        form.dataset.studentId = String(row.id);
        form.dataset.studentName = row.display_name || ('Student #' + row.id);
        const formStudentId = document.getElementById('cnm-360-form-student-id');
        if (formStudentId) formStudentId.value = String(row.id);

        const durSelect = document.getElementById('cnm-360-duration-type');
        const expContainer = form.querySelector('.student-expiry-container');
        const expInput = document.getElementById('cnm-360-expires-at');
        if (durSelect) durSelect.value = '';
        if (expContainer) expContainer.hidden = true;
        if (expInput) { expInput.required = false; expInput.value = ''; }

        const termErr = form.querySelector('.student-term-error');
        const pwdErr = form.querySelector('.student-pwd-error');
        if (termErr) { termErr.hidden = true; termErr.textContent = ''; }
        if (pwdErr) { pwdErr.hidden = true; pwdErr.textContent = ''; }

        const pwdInput = document.getElementById('cnm-360-new-pwd');
        const pwdToggleBtn = document.getElementById('cnm-360-pwd-toggle-btn');
        if (pwdInput) {
            pwdInput.value = '';
            pwdInput.type = 'password';
        }
        if (pwdToggleBtn) {
            const openIcon = pwdToggleBtn.querySelector('.eye-icon-open');
            const closedIcon = pwdToggleBtn.querySelector('.eye-icon-closed');
            const spanLbl = pwdToggleBtn.querySelector('span');
            if (openIcon) openIcon.hidden = false;
            if (closedIcon) closedIcon.hidden = true;
            if (spanLbl) spanLbl.textContent = 'Show';
        }

        // 3. Hydrate Canonical 5R Checkboxes & Term Pills
        const ents = row.entitlements || {};
        let activeCount = 0;
        CANONICAL_KEYS.forEach(function (pKey) {
            const ent = ents[pKey] || {};
            const isActive = Boolean(ent.active);
            if (isActive) activeCount++;

            const chk = document.getElementById('cnm-360-chk-' + pKey);
            if (chk) {
                chk.checked = isActive;
                chk.dataset.initialActive = isActive ? '1' : '0';
            }

            const termEl = document.getElementById('cnm-360-term-' + pKey);
            if (termEl) {
                if (isActive) {
                    const label = ent.is_unlimited ? 'Unlimited' : (ent.expires_label || 'Active');
                    termEl.textContent = label;
                    termEl.className = 'cnm-ent-pill cnm-adm-tabular ' + (ent.expiring_soon ? 'is-expiring' : 'is-active');
                } else if (ent.is_expired) {
                    termEl.textContent = 'Expired';
                    termEl.className = 'cnm-ent-pill is-expired cnm-adm-tabular';
                } else {
                    termEl.textContent = 'Not granted';
                    termEl.className = 'cnm-ent-pill is-none cnm-adm-tabular';
                }
            }
        });

        const fullEnt = ents.full_cnm || {};
        const fullInitialActive = Boolean(fullEnt.active);
        const fullChecked = (fullInitialActive || activeCount === 5);
        const fullChk = document.getElementById('cnm-360-chk-full_cnm');
        const fullTerm = document.getElementById('cnm-360-term-full_cnm');
        if (fullChk) {
            fullChk.checked = fullChecked;
            fullChk.dataset.initialActive = fullInitialActive ? '1' : '0';
        }
        if (fullTerm) {
            fullTerm.textContent = fullChecked ? 'All 5 Active' : 'Bundle';
            fullTerm.className = 'cnm-ent-pill cnm-adm-tabular ' + (fullChecked ? 'is-full' : 'is-none');
        }

        // 4. Hydrate Sub-Tab B: 360° Cognitive & Lab Telemetry
        const pulse = row.pulse || {};
        const regEl = document.getElementById('cnm-360-pulse-registered');
        const entCountEl = document.getElementById('cnm-360-pulse-ent-count');
        const focusEl = document.getElementById('cnm-360-pulse-focus');
        const streakEl = document.getElementById('cnm-360-pulse-streak');
        const conceptsEl = document.getElementById('cnm-360-pulse-concepts');
        const chkEl = document.getElementById('cnm-360-pulse-checkpoints');
        const scoresEl = document.getElementById('cnm-360-pulse-scores');
        const triageEl = document.getElementById('cnm-360-pulse-triage');
        const parentsWrap = document.getElementById('cnm-360-pulse-parents');

        if (regEl) regEl.textContent = pulse.registered_at || '—';
        if (entCountEl) entCountEl.textContent = activeCount + ' / 5 Active';
        if (focusEl) focusEl.textContent = (pulse.focus_sessions || 0) + ' Blocks · ' + (pulse.focus_minutes || 0) + 'm';
        if (streakEl) streakEl.textContent = (pulse.current_streak || 0) + 'd Streak · ' + (pulse.total_xp || 0) + ' XP';
        if (conceptsEl) conceptsEl.textContent = (pulse.lectures_done || 0) + '/' + (pulse.lectures_touched || 0) + ' Done · ' + (pulse.watched_minutes || 0) + 'm';
        if (chkEl) {
            const hasAcc = pulse.avg_chk_pct !== null && pulse.avg_chk_pct !== undefined && (pulse.checkpoints_run || 0) > 0;
            chkEl.textContent = (pulse.checkpoints_run || 0) + ' Runs' + (hasAcc ? (' · ' + Math.round(Number(pulse.avg_chk_pct)) + '% Acc') : '');
        }
        if (scoresEl) {
            if ((pulse.tests_count || 0) > 0 && pulse.best_score !== null && pulse.best_score !== undefined) {
                const maxPart = pulse.best_max ? ('/' + Math.round(Number(pulse.best_max))) : '';
                scoresEl.textContent = 'Best ' + Math.round(Number(pulse.best_score)) + maxPart + ' (' + pulse.tests_count + ')';
            } else {
                scoresEl.textContent = '0 Verified Tests';
            }
        }
        if (triageEl) {
            triageEl.textContent = (pulse.open_doubts || 0) + ' Open · ' + (pulse.paid_orders || 0) + '/' + (pulse.orders_count || 0) + ' Paid';
        }

        if (parentsWrap) {
            parentsWrap.textContent = '';
            const parents = Array.isArray(pulse.parents) ? pulse.parents : [];
            if (parents.length === 0) {
                const emptyP = document.createElement('p');
                emptyP.className = 'cnm-adm-ov-panel-sub';
                emptyP.textContent = 'No parent sponsor linked to this student yet.';
                parentsWrap.appendChild(emptyP);
            } else {
                parents.forEach(function (par) {
                    const card = document.createElement('div');
                    card.className = 'cnm-360-parent-item';

                    const topRow = document.createElement('div');
                    topRow.className = 'cnm-student-name-row';

                    const pName = document.createElement('strong');
                    pName.className = 'cnm-student-name';
                    pName.textContent = par.parent_name || 'Parent';
                    topRow.appendChild(pName);

                    const relPill = document.createElement('span');
                    relPill.className = 'cnm-sponsor-rel-pill';
                    relPill.textContent = par.relationship_label || 'Parent';
                    topRow.appendChild(relPill);

                    topRow.appendChild(createBadgeEl('Read-Only Scoped', 'is-student'));
                    card.appendChild(topRow);

                    if (par.parent_email) {
                        const emailLine = document.createElement('div');
                        emailLine.className = 'cnm-student-meta-line';
                        emailLine.textContent = par.parent_email;
                        card.appendChild(emailLine);
                    }
                    parentsWrap.appendChild(card);
                });
            }
        }

        // 5. Hydrate Sub-Tab C: Security & Status
        const disableChk = document.getElementById('cnm-360-account-disabled');
        if (disableChk) {
            const isDis = Boolean(row.is_disabled);
            disableChk.checked = isDis;
            disableChk.dataset.initialDisabled = isDis ? '1' : '0';
        }

        window.cnmSwitch360Tab('entitlements');
        backdrop.hidden = false;
        drawer.hidden = false;
        backdrop.classList.add('is-open');
        drawer.classList.add('is-open');

        const closeBtn = document.getElementById('cnm-360-close-btn');
        if (closeBtn) closeBtn.focus();
        return true;
    };

    window.cnmCloseStudent360 = function (skipFocusRestore) {
        const backdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-student-drawer');
        if (drawer) {
            drawer.classList.remove('is-open');
            drawer.hidden = true;
        }
        if (backdrop) {
            backdrop.classList.remove('is-open');
            backdrop.hidden = true;
        }
        if (!skipFocusRestore && last360Trigger && typeof last360Trigger.focus === 'function') {
            last360Trigger.focus();
        }
        last360Trigger = null;
    };

    // Open & Close + Provision Student Slide-Over Sheet
    window.cnmOpenProvisionDrawer = function (triggerEl) {
        const stuBackdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        if (stuBackdrop && !stuBackdrop.hidden) {
            window.cnmCloseStudent360(true);
        }

        lastProvTrigger = triggerEl || document.activeElement;
        const backdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-provision-drawer');
        if (!backdrop || !drawer) return;

        backdrop.hidden = false;
        drawer.hidden = false;
        backdrop.classList.add('is-open');
        drawer.classList.add('is-open');

        const nameInput = document.getElementById('prov-name');
        if (nameInput) nameInput.focus();
    };

    window.cnmCloseProvisionDrawer = function (skipFocusRestore) {
        const backdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        const drawer = document.getElementById('cnm-os-provision-drawer');
        if (drawer) {
            drawer.classList.remove('is-open');
            drawer.hidden = true;
        }
        if (backdrop) {
            backdrop.classList.remove('is-open');
            backdrop.hidden = true;
        }
        if (!skipFocusRestore && lastProvTrigger && typeof lastProvTrigger.focus === 'function') {
            lastProvTrigger.focus();
        }
        lastProvTrigger = null;
    };

    window.focusProvisionStudentForm = window.cnmOpenProvisionDrawer;

    // Password & Clipboard Utilities
    window.togglePasswordVisibility = function (fieldId, button) {
        const input = document.getElementById(fieldId);
        if (!input || !button) return;
        const openIcon = button.querySelector('.eye-icon-open');
        const closedIcon = button.querySelector('.eye-icon-closed');
        const labelSpan = button.querySelector('span');
        const showing = input.type === 'password';
        input.type = showing ? 'text' : 'password';
        if (openIcon) openIcon.hidden = showing;
        if (closedIcon) closedIcon.hidden = !showing;
        if (labelSpan) labelSpan.textContent = showing ? 'Hide' : 'Show';
    };

    function createCryptoPassword(len) {
        const charset = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        const length = len || 12;
        const values = new Uint32Array(length);
        if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
            window.crypto.getRandomValues(values);
        } else {
            for (let i = 0; i < length; i++) {
                values[i] = Math.floor(Math.random() * charset.length);
            }
        }
        let out = '';
        for (let i = 0; i < length; i++) {
            out += charset[values[i] % charset.length];
        }
        return out;
    }

    window.generateFieldPassword = function (fieldId, btn) {
        const input = document.getElementById(fieldId);
        if (!input) return;
        input.value = createCryptoPassword(12);
        input.type = 'text';
        const group = input.closest('.cnm-prov-pwd-group');
        if (group) {
            const toggleBtn = group.querySelector('button[aria-label*="password"]');
            if (toggleBtn) {
                const openIcon = toggleBtn.querySelector('.eye-icon-open');
                const closedIcon = toggleBtn.querySelector('.eye-icon-closed');
                const labelSpan = toggleBtn.querySelector('span');
                if (openIcon) openIcon.hidden = true;
                if (closedIcon) closedIcon.hidden = false;
                if (labelSpan) labelSpan.textContent = 'Hide';
            }
        }
        if (btn) {
            const orig = btn.textContent;
            btn.textContent = 'Generated!';
            setTimeout(function () { btn.textContent = orig; }, 1400);
        }
    };

    window.copyFieldPassword = function (fieldId, btn) {
        const input = document.getElementById(fieldId);
        if (!input || !input.value) return;
        const markCopied = function () {
            if (!btn) return;
            const orig = btn.textContent;
            btn.textContent = 'Copied!';
            setTimeout(function () { btn.textContent = orig; }, 1600);
        };
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            navigator.clipboard.writeText(input.value).then(markCopied).catch(function () {
                fallbackCopyText(input.value, markCopied);
            });
        } else {
            fallbackCopyText(input.value, markCopied);
        }
    };

    window.regenerateProvisionPassword = function (btn) {
        const input = document.getElementById('prov-pwd');
        if (!input) return;
        input.value = createCryptoPassword(12);
        if (btn) {
            const orig = btn.textContent;
            btn.textContent = 'Updated!';
            setTimeout(function () { btn.textContent = orig; }, 1400);
        }
    };

    window.copyProvisionPassword = function (btn) {
        window.copyFieldPassword('prov-pwd', btn);
    };

    function fallbackCopyText(val, cb) {
        const temp = document.createElement('textarea');
        temp.value = val;
        temp.setAttribute('readonly', '');
        temp.style.position = 'fixed';
        temp.style.opacity = '0';
        document.body.appendChild(temp);
        temp.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(temp);
        if (typeof cb === 'function') cb();
    }

    // Two-way FULL CNM (All 5) <-> 5R individual checkboxes sync
    window.syncFullCnmMatrix = function (form, changedInput) {
        if (!form || !changedInput) return;
        const fullBox = form.querySelector('input[name="access_full_cnm"]');
        const fullTerm = document.getElementById('cnm-360-term-full_cnm');
        const progBoxes = CANONICAL_PERM_NAMES.map(function (n) {
            return form.querySelector('input[name="' + n + '"]');
        }).filter(Boolean);

        if (changedInput.name === 'access_full_cnm') {
            progBoxes.forEach(function (box) {
                box.checked = changedInput.checked;
            });
        } else if (fullBox) {
            const allChecked = progBoxes.length === 5 && progBoxes.every(function (box) { return box.checked; });
            fullBox.checked = allChecked;
        }

        if (fullBox && fullTerm) {
            fullTerm.textContent = fullBox.checked ? 'All 5 Active' : 'Bundle';
            fullTerm.className = 'cnm-ent-pill cnm-adm-tabular ' + (fullBox.checked ? 'is-full' : 'is-none');
        }

        const termErr = form.querySelector('.student-term-error');
        if (termErr) {
            termErr.hidden = true;
            termErr.textContent = '';
        }
    };

    window.toggleStudentExpiry = function (selectEl) {
        if (!selectEl) return;
        const bar = selectEl.closest('.cnm-grant-terms-bar');
        const form = selectEl.form;
        if (bar) {
            const container = bar.querySelector('.student-expiry-container');
            const dateInput = container ? container.querySelector('input[name="default_expires_at"]') : null;
            const isFinite = selectEl.value === 'finite';
            if (container) container.hidden = !isFinite;
            if (dateInput) {
                dateInput.required = isFinite;
                if (!isFinite) dateInput.value = '';
            }
        }
        if (form) {
            const termErr = form.querySelector('.student-term-error');
            if (termErr && selectEl.value !== '') {
                termErr.hidden = true;
                termErr.textContent = '';
            }
        }
    };

    window.handleStudentPermSubmit = function (event, form) {
        if (!form) return true;
        if (form.dataset.confirmed === '1') {
            return true;
        }

        const termErr = form.querySelector('.student-term-error');
        const pwdErr = form.querySelector('.student-pwd-error');
        if (termErr) { termErr.hidden = true; termErr.textContent = ''; }
        if (pwdErr) { pwdErr.hidden = true; pwdErr.textContent = ''; }

        // 1. Validate optional new password length (>= 8 chars)
        const pwdInput = form.querySelector('input[name="new_password"]');
        if (pwdInput && pwdInput.value.length > 0 && pwdInput.value.length < 8) {
            if (event) event.preventDefault();
            window.cnmSwitch360Tab('security');
            if (pwdErr) {
                pwdErr.textContent = 'New password must be at least 8 characters long.';
                pwdErr.hidden = false;
            }
            pwdInput.focus();
            return false;
        }

        // 2. Validate Grant Terms when any program transitions 0 -> 1
        const allBoxes = Array.from(form.querySelectorAll('input[type="checkbox"][data-initial-active]'));
        const newlyGranted = allBoxes.filter(function (box) {
            return box.name !== 'access_full_cnm' && box.dataset.initialActive === '0' && box.checked;
        });

        if (newlyGranted.length > 0) {
            const durSelect = form.querySelector('select[name="default_duration_type"]');
            const expInput = form.querySelector('input[name="default_expires_at"]');
            const durVal = durSelect ? durSelect.value : '';

            if (!durVal) {
                if (event) event.preventDefault();
                window.cnmSwitch360Tab('entitlements');
                if (termErr) {
                    const labels = newlyGranted.map(function (b) { return b.dataset.prodLabel || b.name; }).join(', ');
                    termErr.textContent = 'Select Unlimited or Finite Expiry Date for newly granted program(s): ' + labels + '.';
                    termErr.hidden = false;
                }
                if (durSelect) durSelect.focus();
                return false;
            }

            if (durVal === 'finite') {
                const expVal = expInput ? expInput.value : '';
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                const parsedExp = expVal ? new Date(expVal + 'T00:00:00') : null;
                if (!expVal || !parsedExp || parsedExp <= today) {
                    if (event) event.preventDefault();
                    window.cnmSwitch360Tab('entitlements');
                    if (termErr) {
                        termErr.textContent = 'Select a valid future expiration date for finite entitlement terms.';
                        termErr.hidden = false;
                    }
                    if (expInput) expInput.focus();
                    return false;
                }
            }
        }

        // 3. Guard destructive revocations (1 -> 0) and account disable transitions (0 -> 1)
        const revokedLabels = allBoxes
            .filter(function (box) {
                return box.name !== 'access_full_cnm' && box.dataset.initialActive === '1' && !box.checked;
            })
            .map(function (box) {
                return box.dataset.prodLabel || box.name;
            });

        const disableBox = form.querySelector('input[name="account_disabled"]');
        const newlyDisabled = Boolean(disableBox && disableBox.dataset.initialDisabled === '0' && disableBox.checked);

        if (revokedLabels.length > 0 || newlyDisabled) {
            if (event) event.preventDefault();
            openAdminConfirmModal(form, revokedLabels, newlyDisabled);
            return false;
        }

        return true;
    };

    function openAdminConfirmModal(form, revokedLabels, newlyDisabled) {
        const modal = document.getElementById('cnm-admin-ov-confirm-modal');
        const desc = document.getElementById('cnm-ov-modal-desc');
        const confirmBtn = document.getElementById('cnm-ov-modal-confirm');
        if (!modal || !desc) {
            form.dataset.confirmed = '1';
            form.submit();
            return;
        }

        pendingPermForm = form;
        lastModalTrigger = document.activeElement;

        const studentName = form.dataset.studentName || 'this student';
        const studentId = form.dataset.studentId || '';
        desc.textContent = '';

        const intro = document.createElement('p');
        intro.textContent = 'Please confirm the following governance changes for ' + studentName + (studentId ? ' (#' + studentId + ')' : '') + ':';
        desc.appendChild(intro);

        const list = document.createElement('ul');
        if (revokedLabels.length > 0) {
            const liRevoke = document.createElement('li');
            liRevoke.textContent = 'Revoke active program entitlement(s): ' + revokedLabels.join(', ');
            list.appendChild(liRevoke);
        }
        if (newlyDisabled) {
            const liDisable = document.createElement('li');
            liDisable.textContent = 'Disable student account login immediately';
            list.appendChild(liDisable);
        }
        desc.appendChild(list);

        modal.removeAttribute('hidden');
        modal.classList.add('is-open');
        if (confirmBtn) confirmBtn.focus();
    }

    window.closeAdminConfirmModal = function () {
        const modal = document.getElementById('cnm-admin-ov-confirm-modal');
        if (modal) {
            modal.classList.remove('is-open');
            modal.setAttribute('hidden', '');
        }
        pendingPermForm = null;
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
        }
        lastModalTrigger = null;
    };

    window.confirmPendingPermSubmit = function () {
        if (!pendingPermForm) {
            window.closeAdminConfirmModal();
            return;
        }
        const formToSubmit = pendingPermForm;
        pendingPermForm = null;
        formToSubmit.dataset.confirmed = '1';
        formToSubmit.submit();
    };

    // Layered Escape key handling: Confirm Modal (10050) -> 360° Drawer (10020) -> Provision Drawer (10020)
    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;

        const modal = document.getElementById('cnm-admin-ov-confirm-modal');
        if (modal && !modal.hasAttribute('hidden')) {
            ev.preventDefault();
            window.closeAdminConfirmModal();
            return;
        }

        const stuBackdrop = document.getElementById('cnm-os-student-drawer-backdrop');
        if (stuBackdrop && !stuBackdrop.hidden) {
            ev.preventDefault();
            window.cnmCloseStudent360();
            return;
        }

        const provBackdrop = document.getElementById('cnm-os-provision-drawer-backdrop');
        if (provBackdrop && !provBackdrop.hidden) {
            ev.preventDefault();
            window.cnmCloseProvisionDrawer();
        }
    });

    // Backdrop click dismissal
    const modalBackdrop = document.getElementById('cnm-admin-ov-confirm-modal');
    if (modalBackdrop) {
        modalBackdrop.addEventListener('click', function (ev) {
            if (ev.target === modalBackdrop) {
                window.closeAdminConfirmModal();
            }
        });
    }

    const stuBackdropEl = document.getElementById('cnm-os-student-drawer-backdrop');
    if (stuBackdropEl) {
        stuBackdropEl.addEventListener('click', function (ev) {
            if (ev.target === stuBackdropEl) {
                window.cnmCloseStudent360();
            }
        });
    }

    const provBackdropEl = document.getElementById('cnm-os-provision-drawer-backdrop');
    if (provBackdropEl) {
        provBackdropEl.addEventListener('click', function (ev) {
            if (ev.target === provBackdropEl) {
                window.cnmCloseProvisionDrawer();
            }
        });
    }

    // Provisioning Form Helpers
    window.applyProvisionPreset = function (preset) {
        const form = document.getElementById('cnm-provision-form');
        if (!form) return;
        const boxes = Array.from(form.querySelectorAll('input[name="access_programs[]"]'));
        boxes.forEach(function (box) {
            if (preset === 'full') {
                box.checked = true;
            } else if (preset === 'core') {
                box.checked = (box.value === 'reconnect' || box.value === 'reinforce');
            }
        });
        window.syncProvisionLegacyLevel(form);
    };

    window.syncProvisionLegacyLevel = function (form) {
        if (!form) return;
        const checked = Array.from(form.querySelectorAll('input[name="access_programs[]"]:checked')).map(function (b) {
            return b.value;
        });
        const legacyInput = document.getElementById('prov-legacy-access-level');
        if (legacyInput) {
            legacyInput.value = checked.length === 5 ? 'full' : (checked[0] || 'reconnect');
        }
        const errProgs = document.getElementById('error-prov-programs');
        if (errProgs && checked.length > 0) {
            errProgs.hidden = true;
            errProgs.textContent = '';
        }
    };

    window.toggleProvExpiry = function (val) {
        const container = document.getElementById('prov-expiry-container');
        const input = document.getElementById('prov-expires-at');
        const isFinite = (val === 'finite');
        if (container) container.hidden = !isFinite;
        if (input) {
            input.required = isFinite;
            if (!isFinite) input.value = '';
        }
    };

    window.validateProvisionForm = function (form) {
        let isValid = true;
        const errorName = document.getElementById('error-prov-name');
        const errorEmail = document.getElementById('error-prov-email');
        const errorPwd = document.getElementById('error-prov-pwd');
        const errorProgs = document.getElementById('error-prov-programs');
        const errorDuration = document.getElementById('error-prov-duration');
        const errorExpiry = document.getElementById('error-prov-expiry');

        [errorName, errorEmail, errorPwd, errorProgs, errorDuration, errorExpiry].forEach(function (el) {
            if (el) {
                el.hidden = true;
                el.textContent = '';
            }
        });

        const name = form.name.value.trim();
        const email = form.email.value.trim();
        const password = form.password.value;
        const checkedProgs = form.querySelectorAll('input[name="access_programs[]"]:checked');
        const durationType = form.duration_type.value;
        const expiresAt = form.expires_at.value;

        const nameRegex = /^[a-zA-Z\s\-\'\.]+$/;
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

        if (!name) {
            if (errorName) { errorName.textContent = 'Student name is required.'; errorName.hidden = false; }
            isValid = false;
        } else if (name.length < 2 || name.length > 100) {
            if (errorName) { errorName.textContent = 'Student name must be between 2 and 100 characters.'; errorName.hidden = false; }
            isValid = false;
        } else if (!nameRegex.test(name)) {
            if (errorName) { errorName.textContent = 'Student name can only contain letters, spaces, hyphens, periods, and apostrophes.'; errorName.hidden = false; }
            isValid = false;
        }

        if (!email) {
            if (errorEmail) { errorEmail.textContent = 'Email address is required.'; errorEmail.hidden = false; }
            isValid = false;
        } else if (!emailRegex.test(email)) {
            if (errorEmail) { errorEmail.textContent = 'Please enter a valid email address.'; errorEmail.hidden = false; }
            isValid = false;
        }

        if (!password) {
            if (errorPwd) { errorPwd.textContent = 'Password is required.'; errorPwd.hidden = false; }
            isValid = false;
        } else if (password.length < 8) {
            if (errorPwd) { errorPwd.textContent = 'Password must be at least 8 characters long.'; errorPwd.hidden = false; }
            isValid = false;
        }

        if (!checkedProgs || checkedProgs.length === 0) {
            if (errorProgs) { errorProgs.textContent = 'Select at least one CNM program entitlement.'; errorProgs.hidden = false; }
            isValid = false;
        }

        if (!durationType) {
            if (errorDuration) { errorDuration.textContent = 'Explicit duration choice is required.'; errorDuration.hidden = false; }
            isValid = false;
        } else if (durationType === 'finite') {
            if (!expiresAt) {
                if (errorExpiry) { errorExpiry.textContent = 'Expiration date is required for finite duration.'; errorExpiry.hidden = false; }
                isValid = false;
            } else {
                const expDate = new Date(expiresAt + 'T00:00:00');
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                if (expDate <= today) {
                    if (errorExpiry) { errorExpiry.textContent = 'Expiration date must be a future date.'; errorExpiry.hidden = false; }
                    isValid = false;
                }
            }
        }

        return isValid;
    };

    // Sponsor Connections Live Search & Fixture Toggle
    window.toggleSponsorFixtures = function (btn) {
        if (!btn) return;
        const nextPressed = btn.getAttribute('aria-pressed') !== 'true';
        btn.setAttribute('aria-pressed', nextPressed ? 'true' : 'false');
        btn.classList.toggle('is-active', nextPressed);
        window.filterSponsorMappings();
    };

    window.filterSponsorMappings = function () {
        const searchInput = document.getElementById('cnm-sponsor-search');
        const fixtureToggle = document.getElementById('cnm-sponsor-fixture-toggle');
        const fallbackNote = document.getElementById('cnm-sponsor-fallback-note');
        const liveCount = document.getElementById('cnm-sponsor-count-live');
        const emptyFiltered = document.getElementById('cnm-sponsor-empty-filtered');
        const items = Array.from(document.querySelectorAll('#cnm-sponsor-list .cnm-sponsor-item'));

        if (!items.length) return;

        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const showFixturesInSponsors = fixtureToggle
            ? fixtureToggle.getAttribute('aria-pressed') === 'true'
            : <?php echo $sponsorShowFixturesInitial ? 'true' : 'false'; ?>;

        if (fallbackNote) {
            fallbackNote.hidden = !showFixturesInSponsors;
        }

        let visibleCount = 0;
        items.forEach(function (item) {
            const isFix = item.getAttribute('data-is-fixture') === '1';
            const haystack = item.getAttribute('data-search') || '';
            const fixtureAllowed = !isFix || showFixturesInSponsors;
            const matchesQuery = query === '' || haystack.indexOf(query) !== -1;
            const show = fixtureAllowed && matchesQuery;
            item.hidden = !show;
            if (show) visibleCount++;
        });

        if (emptyFiltered) {
            emptyFiltered.hidden = visibleCount > 0;
            const msgSpan = emptyFiltered.querySelector('span') || emptyFiltered;
            if (visibleCount === 0) {
                msgSpan.textContent = query !== ''
                    ? 'No sponsor links matched your search.'
                    : '0 verified real parent links yet. Enable Show Fixtures to inspect isolated test links.';
            }
        }
        if (liveCount) {
            const total = items.length;
            liveCount.textContent = 'Showing ' + visibleCount + ' of ' + total + ' parent-student ' + (total === 1 ? 'link' : 'links');
        }
    };

    // Deep-Link Auto-Open Triggers on Page Load (?open_provision=1 | ?inspect_student=ID | ?updated_student=ID | ?tab=sponsors)
    (function initDeepLinks() {
        const searchStr = window.location.search || '';
        if (searchStr.indexOf('tab=sponsors') !== -1 || window.location.hash === '#sponsors') {
            window.cnmSwitchWorkspaceTab('sponsors');
        }
        if (searchStr.indexOf('open_provision=1') !== -1) {
            window.cnmOpenProvisionDrawer(document.getElementById('cnm-btn-open-provision-drawer'));
        } else if (AUTO_OPEN_STUDENT_ID > 0 && studentRowsMap[String(AUTO_OPEN_STUDENT_ID)]) {
            const triggerBtn = document.querySelector('.cnm-btn-inspect-360[data-student-id="' + AUTO_OPEN_STUDENT_ID + '"]');
            window.cnmOpenStudent360(AUTO_OPEN_STUDENT_ID, triggerBtn);
        }
    })();
})();
</script>
