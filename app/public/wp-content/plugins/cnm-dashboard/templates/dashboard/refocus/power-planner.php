<?php
/**
 * Component: REFOCUS -> Weekly Power Planner Visual Execution Dashboard
 * Modularized into <=400-line partials + external CSS (`assets/css/power-planner.css`) + external JS (`assets/js/power-planner.js`).
 */
if (!defined('ABSPATH')) {
    exit;
}

require __DIR__ . '/partials/power-planner-data.php';

cnm_enqueue_print_style('css/power-planner.css', 'cnm-power-planner-css');

$powerPlannerBoot = [
    'allPlannerMap'          => $allPlannerMap,
    'currentPlannerRevision' => (int) ($savedData['revision'] ?? 0),
    'rankSnapshotGrades'     => $rankSnapshotGrades,
    'masterChapters'         => $chaptersMaster,
    'timeBlocks'             => $timeBlocks,
    'restNonce'              => wp_create_nonce('wp_rest'),
    'defaultReviewDate'      => $defaultReviewDate,
];
?>
<div class="cnm-planner-wrapper" id="refocusPlannerWrapper"
     data-student-id="<?php echo esc_attr($studentId); ?>"
     data-exam-type="<?php echo esc_attr($targetExam); ?>"
     data-class="<?php echo esc_attr($currentClass); ?>"
     data-today-date="<?php echo esc_attr($todayDateKolkata); ?>"
     data-today-kolkata="<?php echo esc_attr($todayDateKolkata); ?>"
     data-default-review-date="<?php echo esc_attr($defaultReviewDate); ?>">

    <?php require __DIR__ . '/partials/power-planner-grid.php'; ?>
    <?php require __DIR__ . '/partials/power-planner-modals-task.php'; ?>
    <?php require __DIR__ . '/partials/power-planner-modals-review.php'; ?>
</div>

<script type="application/json" id="cnmPowerPlannerBootJson"><?php echo wp_json_encode($powerPlannerBoot); ?></script>
<?php
cnm_enqueue_print_script('js/power-planner.js', 'cnm-power-planner-js', [], true);
