<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/Dashboard/Services/DashboardAggregatorService.php';
$content = file_get_contents($file);

$target = "'lastSync' => \$row->last_sync ?? null,";
$replacement = "'lastSync' => \$row->last_sync ?? null,\r\n            'course_progress' => function_exists('cnm_app') && cnm_app()->has(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class) ? cnm_app(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class)->getStudentSummary(\$studentId) : [],";

if (strpos($content, "\r\n") === false) {
    $replacement = str_replace("\r\n", "\n", $replacement);
}

$content = str_replace($target, $replacement, $content);
file_put_contents($file, $content);
echo "Successfully updated DashboardAggregatorService.php\n";
