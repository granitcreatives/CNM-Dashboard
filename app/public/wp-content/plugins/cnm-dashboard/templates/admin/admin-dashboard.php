<?php
/**
 * Template: CNM Administration Overview (/admin) — Admin OS v2 Command Center
 *
 * Decomposed into <= 400-line partials under `templates/admin/partials/`
 * and external JS module `assets/js/admin-dashboard.js` (zero inline script blocks).
 */

if (!defined('ABSPATH')) {
    exit;
}

$activeTab = 'overview';
include __DIR__ . '/nav-header.php';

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
$activeSegment = isset($filters['segment']) ? (string) $filters['segment'] : '';
$activeTag = isset($filters['tag']) ? (string) $filters['tag'] : '';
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
        'segment'       => $activeSegment !== '' ? $activeSegment : null,
        'tag'           => $activeTag !== '' ? $activeTag : null,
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
$shortProgramCodes = ['reconnect' => 'RC', 'reinforce' => 'RF', 'refocus' => 'FO', 'rewire' => 'RW', 'rise' => 'RS'];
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

$computedRealMappings = 0;
$computedFixtureMappings = 0;
$fallbackParentsByStudent = [];
foreach ($mappings as $mItem) {
    $mFix = !empty($mItem->is_fixture);
    $mFix ? $computedFixtureMappings++ : $computedRealMappings++;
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

$studentRows = is_array($studentRows ?? null) ? $studentRows : [];
$overviewStats = is_array($overviewStats ?? null) ? $overviewStats : [];
$realStudents = (int) ($overviewStats['real_students'] ?? $totalStudents);
$realActiveStudents = (int) ($overviewStats['real_active_students'] ?? $realStudents);
$disabledStudents = (int) ($overviewStats['disabled_students'] ?? 0);
$fixtureStudents = (int) ($overviewStats['fixture_students'] ?? 0);
$totalAllStudents = (int) ($overviewStats['total_all_students'] ?? ($realStudents + $fixtureStudents));
$activeEntitlements = (int) ($overviewStats['active_entitlements'] ?? 0);
$progCountsDefaults = ['reconnect' => 0, 'reinforce' => 0, 'refocus' => 0, 'rewire' => 0, 'rise' => 0, 'full_cnm' => 0];
$progCounts = is_array($overviewStats['program_counts'] ?? null) ? array_merge($progCountsDefaults, $overviewStats['program_counts']) : $progCountsDefaults;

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

$hasActiveFilter = ($activeSearch !== '' || $activeProgram !== 'all' || $activeExam !== 'all' || $activeStatus !== 'all' || $activeSegment !== '' || $activeTag !== '' || $showFixtures || $triageOnly);

$labsTel = is_array($systemLabsTelemetry ?? null) ? $systemLabsTelemetry : [];
$neetScholars = (int) ($labsTel['neet_scholars'] ?? 0);
$jeeScholars = (int) ($labsTel['jee_scholars'] ?? 0);
$focusBlocksTotal = (int) ($labsTel['focus_blocks_total'] ?? 0);
$focusHoursTotal = (float) ($labsTel['focus_hours_total'] ?? 0);
$lectureSessionsTotal = (int) ($labsTel['lecture_sessions_total'] ?? 0);
$checkpointRunsTotal = (int) ($labsTel['checkpoint_runs_total'] ?? 0);
$checkpointAvgAccuracy = (float) ($labsTel['checkpoint_avg_accuracy'] ?? 0);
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
    'segment'       => $activeSegment !== '' ? $activeSegment : null,
    'tag'           => $activeTag !== '' ? $activeTag : null,
    'show_fixtures' => $showFixtures ? '1' : null,
    'triage'        => $triageOnly ? '1' : null,
]);

$jsStudentMap = [];
foreach ($studentRows as $rItem) {
    $rId = (int) ($rItem['id'] ?? 0);
    if ($rId <= 0) {
        continue;
    }
    $rName = (string) ($rItem['display_name'] ?? ('Scholar #' . $rId));
    $rPulseRaw = is_array($rItem['pulse'] ?? null) ? $rItem['pulse'] : [];
    $rParents = is_array($rPulseRaw['parents'] ?? null) ? $rPulseRaw['parents'] : ($fallbackParentsByStudent[$rId] ?? []);
    $jsStudentMap[(string) $rId] = [
        'id'                   => $rId,
        'display_name'         => $rName,
        'initials'             => $extractInitials($rName),
        'tone'                 => $rId % 6,
        'user_login'           => (string) ($rItem['user_login'] ?? ''),
        'user_email'           => (string) ($rItem['user_email'] ?? ''),
        'phone'                => (string) ($rItem['phone'] ?? ''),
        'class_label'          => (string) ($rItem['class_label'] ?? 'Unset'),
        'exam_label'           => (string) ($rItem['exam_label'] ?? 'Unset'),
        'exam_stream'          => (string) ($rItem['exam_stream'] ?? ''),
        'is_disabled'          => !empty($rItem['is_disabled']),
        'is_fixture'           => !empty($rItem['is_fixture']),
        'is_switched'          => ($switchedStudentId === $rId),
        'active_program_count' => (int) ($rItem['active_program_count'] ?? 0),
        'entitlements'         => is_array($rItem['entitlements'] ?? null) ? $rItem['entitlements'] : [],
        'crm_tags'             => is_array($rItem['crm_tags'] ?? null) ? $rItem['crm_tags'] : [],
        'pulse'                => [
            'open_doubts'       => (int) ($rPulseRaw['open_doubts'] ?? 0),
            'total_doubts'      => (int) ($rPulseRaw['total_doubts'] ?? 0),
            'orders_count'      => (int) ($rPulseRaw['orders_count'] ?? 0),
            'paid_orders'       => (int) ($rPulseRaw['paid_orders'] ?? 0),
            'parents'           => array_values($rParents),
            'registered_at'     => !empty($rPulseRaw['registered_at']) ? (string) $rPulseRaw['registered_at'] : '—',
            'focus_sessions'    => (int) ($rPulseRaw['focus_sessions'] ?? 0),
            'focus_minutes'     => (int) ($rPulseRaw['focus_minutes'] ?? 0),
            'current_streak'    => (int) ($rPulseRaw['current_streak'] ?? 0),
            'last_active_date'  => (string) ($rPulseRaw['last_active_date'] ?? ''),
            'lectures_touched'  => (int) ($rPulseRaw['lectures_touched'] ?? 0),
            'lectures_done'     => (int) ($rPulseRaw['lectures_done'] ?? 0),
            'watched_minutes'   => (int) ($rPulseRaw['watched_minutes'] ?? 0),
            'checkpoints_run'   => (int) ($rPulseRaw['checkpoints_run'] ?? 0),
            'avg_chk_pct'       => $rPulseRaw['avg_chk_pct'] ?? null,
            'tests_count'       => (int) ($rPulseRaw['tests_count'] ?? 0),
            'best_score'        => $rPulseRaw['best_score'] ?? null,
            'best_max'          => $rPulseRaw['best_max'] ?? null,
            'total_xp'          => (int) ($rPulseRaw['total_xp'] ?? 0),
            'calibration_state' => (string) ($rPulseRaw['calibration_state'] ?? 'STANDBY'),
        ],
    ];
}
$restNonceSafe = isset($restNonce) && is_string($restNonce) ? $restNonce : wp_create_nonce('wp_rest');
?>
<?php cnm_enqueue_print_style('css/admin-overview.css', 'cnm-admin-overview'); ?>

<div
    id="cnm-admin-flight-deck-root"
    class="cnm-adm-ov-shell"
    data-admin-base="<?php echo esc_attr(home_url('/admin')); ?>"
    data-rest-base="<?php echo esc_attr(rest_url('cnm-dashboard/v1/admin')); ?>"
    data-rest-nonce="<?php echo esc_attr($restNonceSafe); ?>"
    data-auto-open-id="<?php echo (int) $autoOpenStudentId; ?>"
    data-sponsor-show-fixtures="<?php echo $sponsorShowFixturesInitial ? '1' : '0'; ?>"
>
    <div class="cnm-adm-ov-container">
        <?php include __DIR__ . '/partials/overview-masthead.php'; ?>
        <?php include __DIR__ . '/partials/overview-pipeline-signals.php'; ?>

        <!-- ZONE 4: Full-Width Scholar Intelligence Matrix & Sponsor Graph -->
        <section class="cnm-adm-ov-panel" aria-label="Scholar Intelligence Matrix and Sponsor Graph Workspace">
            <div class="cnm-os-workspace-bar">
                <div class="cnm-os-seg-group" role="tablist" aria-label="Workspace directory tabs">
                    <button type="button" role="tab" id="cnm-tab-btn-students" aria-controls="cnm-tab-pane-students" aria-selected="true" class="cnm-os-seg-tab is-active cnm-adm-tabular" onclick="window.cnmSwitchWorkspaceTab('students')">
                        <span>Scholar Intelligence Matrix</span>
                        <span class="cnm-os-seg-count"><?php echo (int) $totalStudents; ?></span>
                    </button>
                    <button type="button" role="tab" id="cnm-tab-btn-sponsors" aria-controls="cnm-tab-pane-sponsors" aria-selected="false" class="cnm-os-seg-tab cnm-adm-tabular" onclick="window.cnmSwitchWorkspaceTab('sponsors')">
                        <span>Sponsor Graph</span>
                        <span class="cnm-os-seg-count"><?php echo (int) $totalMappings; ?></span>
                    </button>
                </div>

                <div class="cnm-os-seg-group" id="cnm-cohort-quick-switch" role="group" aria-label="Cohort scope switcher">
                    <button type="button" id="cnm-cohort-btn-real" class="cnm-os-cohort-btn cnm-adm-tabular <?php echo !$showFixtures ? 'is-active' : ''; ?>" aria-pressed="<?php echo !$showFixtures ? 'true' : 'false'; ?>" onclick="window.setFixtureCohortMode('0')">
                        Real Cohort (<?php echo (int) $realStudents; ?>)
                    </button>
                    <button type="button" id="cnm-cohort-btn-all" class="cnm-os-cohort-btn cnm-adm-tabular <?php echo $showFixtures ? 'is-active' : ''; ?>" aria-pressed="<?php echo $showFixtures ? 'true' : 'false'; ?>" onclick="window.setFixtureCohortMode('1')">
                        Fixtures Vault (<?php echo (int) $totalAllStudents; ?>)
                    </button>
                </div>
            </div>

            <?php include __DIR__ . '/partials/overview-directory.php'; ?>
            <?php include __DIR__ . '/partials/overview-sponsors.php'; ?>
        </section>
    </div>

    <?php include __DIR__ . '/partials/overview-student-360-drawer.php'; ?>
    <?php include __DIR__ . '/partials/overview-provision-drawer.php'; ?>
</div>

<script id="cnm-admin-student-rows-json" type="application/json"><?php echo wp_json_encode($jsStudentMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/admin-dashboard.js', 'cnm-admin-dashboard'); ?>
