<?php
/**
 * CNM System Labs — Mentorship Loop & Cohort Oversight Console (/admin/mentoring)
 *
 * Decomposed into partials under `templates/admin/partials/` with externalized
 * `assets/js/admin-modules.js` and `assets/css/admin-modules.css`.
 *
 * @var string $restNonce
 * @var \WP_User $mentorUser
 * @var array $assignedStudents
 * @var bool|null $isAdmin
 * @var array|null $cohortOverview
 * @var string|null $admin_mentoring_css_url
 * @var string|null $version
 */

if (!defined('ABSPATH')) {
    exit;
}

$restNonce        = $restNonce ?? wp_create_nonce('wp_rest');
$mentorUser       = $mentorUser ?? wp_get_current_user();
$assignedStudents = is_array($assignedStudents ?? null) ? $assignedStudents : [];
$isAdminUser      = isset($isAdmin) ? (bool) $isAdmin : current_user_can('manage_options');
$cohortOverview   = is_array($cohortOverview ?? null) ? $cohortOverview : null;
$cohortStudents   = ($isAdminUser && $cohortOverview && is_array($cohortOverview['cohort_students'] ?? null))
    ? $cohortOverview['cohort_students']
    : [];
$defaultScope     = ($isAdminUser && empty($assignedStudents) && !empty($cohortStudents)) ? 'cohort' : 'assigned';
$initialStudents  = ($defaultScope === 'cohort') ? $cohortStudents : $assignedStudents;
$todayStr         = wp_date('Y-m-d');
$baseVer          = !empty($version) ? (string) $version : '2.0.0';

if ($isAdminUser && $cohortOverview !== null) {
    $kpi1Label = 'SYS // ASSIGNED PAIRS';
    $kpi1Val   = (int) ($cohortOverview['assigned_pairs_count'] ?? 0);
    $kpi1Sub   = (int) ($cohortOverview['real_assigned_count'] ?? 0) . ' Real Scholars Assigned';
    $kpi2Label = 'QUEUE // PENDING FEEDBACK';
    $kpi2Val   = (int) ($cohortOverview['pending_feedback_count'] ?? 0);
    $kpi2Sub   = 'Shared snapshots awaiting reply';
    $kpi3Label = 'SNAPSHOTS // SHARED REVIEWS';
    $kpi3Val   = (int) ($cohortOverview['total_shared_reviews'] ?? 0);
    $kpi3Sub   = 'Deliberately shared by scholars';
    $kpi4Label = 'INTAKE // UNASSIGNED REAL';
    $kpi4Val   = (int) ($cohortOverview['unassigned_real_count'] ?? 0);
    $kpi4Sub   = 'Of ' . (int) ($cohortOverview['real_students_count'] ?? 0) . ' real scholars';
} else {
    $myNeedsFb = 0;
    $myShared  = 0;
    $myDoubts  = 0;
    foreach ($assignedStudents as $stItem) {
        if (!empty($stItem['has_shared_review'])) {
            $myShared++;
        }
        if (!empty($stItem['needs_feedback'])) {
            $myNeedsFb++;
        }
        $myDoubts += (int) ($stItem['open_doubts_count'] ?? 0);
    }
    $kpi1Label = 'SYS // ASSIGNED SCHOLARS';
    $kpi1Val   = count($assignedStudents);
    $kpi1Sub   = 'Active mentor roster';
    $kpi2Label = 'QUEUE // NEEDS FEEDBACK';
    $kpi2Val   = $myNeedsFb;
    $kpi2Sub   = 'Shared reviews awaiting response';
    $kpi3Label = 'SNAPSHOTS // SHARED REVIEWS';
    $kpi3Val   = $myShared;
    $kpi3Sub   = 'Scholars with shared snapshots';
    $kpi4Label = 'TRIAGE // OPEN DOUBTS';
    $kpi4Val   = $myDoubts;
    $kpi4Sub   = 'Across your assigned scholars';
}

$mentoringBootJson = wp_json_encode(
    [
        'nonce'           => $restNonce,
        'mentorId'        => (int) ($mentorUser->ID ?? 0),
        'isAdmin'         => $isAdminUser,
        'defaultScope'    => $defaultScope,
        'adminBaseUrl'    => home_url('/admin'),
        'today'           => $todayStr,
        'initialStudents' => $initialStudents,
    ],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '{}';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM // SYSTEM LABS &mdash; Mentorship Loop</title>
</head>
<body>
<?php
$activeTab = 'mentoring';
include __DIR__ . '/nav-header.php';
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/admin-mentoring.css', 'cnm-admin-mentoring');
    cnm_enqueue_print_style('css/admin-modules.css', 'cnm-admin-modules');
}
?>

<div class="cnm-adm-ov-shell cnm-mentor-shell">
<main class="mentor-container" id="cnm-mentoring-workspace" data-mentor-id="<?php echo (int) ($mentorUser->ID ?? 0); ?>">
    <div class="mentor-header">
        <div>
            <div class="cnm-lab-eyebrow">
                <span class="cnm-lab-live-dot" aria-hidden="true"></span>
                <span>CNM SYSTEM LABS // CONNECTED REFOCUS &amp; REINFORCE MENTORSHIP</span>
            </div>
            <h1 class="mentor-title">Mentorship Loop &amp; Cohort Oversight</h1>
            <p class="mentor-sub">
                Inspect deliberately shared weekly reviews, compare independent vs assisted practice and self-reported planner execution, and send concrete next actions.
            </p>
        </div>
        <div class="mentor-header-actions">
            <?php if ($isAdminUser): ?>
                <a href="<?php echo esc_url(home_url('/admin/identities')); ?>" class="btn" id="btn-open-identity-graph">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
                    <span>Identity Graph &#8599;</span>
                </a>
            <?php endif; ?>
            <a href="<?php echo esc_url(home_url('/admin/doubts')); ?>" class="btn" id="btn-open-doubt-desk">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                <span>Doubt Triage &#8599;</span>
            </a>
            <button type="button" class="btn btn-gold" id="btn-refresh-mentoring">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                <span>Refresh Roster</span>
            </button>
        </div>
    </div>

    <?php
    include __DIR__ . '/partials/mentoring-roster-rail.php';
    include __DIR__ . '/partials/mentoring-student-workspace.php';
    ?>
</main>
</div>

<script id="cnm-mentoring-boot" type="application/json"><?php echo $mentoringBootJson; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hex-escaped JSON ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/admin-modules.js', 'cnm-admin-modules');
}
?>
</body>
</html>
