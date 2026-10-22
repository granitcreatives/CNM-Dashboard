<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/Dashboard/Services/DashboardAggregatorService.php';
$content = file_get_contents($file);

$target = "'course_progress' => function_exists('cnm_app') && cnm_app()->has(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class) ? cnm_app(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class)->getStudentSummary(\$studentId) : [],";
$replacement = "'course_progress' => (class_exists(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class) && \\CNM\\Dashboard\\App\\Container::getInstance()->has(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class)) ? cnm_app(\\CNM\\Dashboard\\Database\\LectureProgressRepository::class)->getStudentSummary(\$studentId) : [],";

$content = str_replace($target, $replacement, $content);
file_put_contents($file, $content);
echo "Successfully fixed DashboardAggregatorService.php container call\n";
