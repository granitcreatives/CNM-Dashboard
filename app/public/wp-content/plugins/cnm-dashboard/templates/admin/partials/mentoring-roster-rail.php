<?php
/**
 * Partial: Mentoring Workspace KPI Telemetry Strip, Scope Switcher, and Scholar Roster Rail.
 *
 * @var bool   $isAdminUser
 * @var string $kpi1Label
 * @var int    $kpi1Val
 * @var string $kpi1Sub
 * @var string $kpi2Label
 * @var int    $kpi2Val
 * @var string $kpi2Sub
 * @var string $kpi3Label
 * @var int    $kpi3Val
 * @var string $kpi3Sub
 * @var string $kpi4Label
 * @var int    $kpi4Val
 * @var string $kpi4Sub
 * @var string $defaultScope
 * @var array  $cohortStudents
 * @var array  $assignedStudents
 * @var array  $initialStudents
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- 4-Pod Telemetry Strip -->
<section class="cnm-mentor-kpi-grid" aria-label="Mentorship telemetry summary">
    <div class="cnm-mentor-kpi-card">
        <div class="cnm-mentor-kpi-head">
            <span class="cnm-mentor-kpi-coord"><?php echo esc_html($kpi1Label); ?></span>
        </div>
        <div class="cnm-mentor-kpi-val is-gold cnm-adm-tabular"><?php echo (int) $kpi1Val; ?></div>
        <div class="cnm-mentor-kpi-sub cnm-adm-tabular"><?php echo esc_html($kpi1Sub); ?></div>
    </div>

    <div class="cnm-mentor-kpi-card">
        <div class="cnm-mentor-kpi-head">
            <span class="cnm-mentor-kpi-coord"><?php echo esc_html($kpi2Label); ?></span>
        </div>
        <div class="cnm-mentor-kpi-val <?php echo $kpi2Val > 0 ? 'is-amber' : 'is-emerald'; ?> cnm-adm-tabular"><?php echo (int) $kpi2Val; ?></div>
        <div class="cnm-mentor-kpi-sub cnm-adm-tabular"><?php echo esc_html($kpi2Sub); ?></div>
    </div>

    <div class="cnm-mentor-kpi-card">
        <div class="cnm-mentor-kpi-head">
            <span class="cnm-mentor-kpi-coord"><?php echo esc_html($kpi3Label); ?></span>
        </div>
        <div class="cnm-mentor-kpi-val is-sky cnm-adm-tabular"><?php echo (int) $kpi3Val; ?></div>
        <div class="cnm-mentor-kpi-sub cnm-adm-tabular"><?php echo esc_html($kpi3Sub); ?></div>
    </div>

    <div class="cnm-mentor-kpi-card">
        <div class="cnm-mentor-kpi-head">
            <span class="cnm-mentor-kpi-coord"><?php echo esc_html($kpi4Label); ?></span>
        </div>
        <div class="cnm-mentor-kpi-val <?php echo $kpi4Val > 0 ? 'is-amber' : 'is-emerald'; ?> cnm-adm-tabular"><?php echo (int) $kpi4Val; ?></div>
        <div class="cnm-mentor-kpi-sub cnm-adm-tabular"><?php echo esc_html($kpi4Sub); ?></div>
    </div>
</section>

<?php if ($isAdminUser): ?>
    <div class="cnm-mentor-scope-bar">
        <div class="cnm-mentor-seg-group" role="group" aria-label="Mentorship roster scope">
            <button
                type="button"
                id="cnm-scope-cohort-btn"
                class="cnm-mentor-seg-btn cnm-adm-tabular <?php echo $defaultScope === 'cohort' ? 'is-active' : ''; ?>"
                aria-pressed="<?php echo $defaultScope === 'cohort' ? 'true' : 'false'; ?>"
            >
                <span>Cohort Oversight</span>
                <span class="cnm-mentor-seg-count"><?php echo count($cohortStudents); ?></span>
            </button>
            <button
                type="button"
                id="cnm-scope-assigned-btn"
                class="cnm-mentor-seg-btn cnm-adm-tabular <?php echo $defaultScope === 'assigned' ? 'is-active' : ''; ?>"
                aria-pressed="<?php echo $defaultScope === 'assigned' ? 'true' : 'false'; ?>"
            >
                <span>My Assigned Scholars</span>
                <span class="cnm-mentor-seg-count"><?php echo count($assignedStudents); ?></span>
            </button>
        </div>
        <span class="cnm-mentor-kpi-sub">
            Private unshared student drafts remain hidden across all views; Cohort Oversight is read-only for other mentors&rsquo; pairs.
        </span>
    </div>
<?php endif; ?>

<div id="mentor-global-banner" class="status-banner" role="status"></div>
