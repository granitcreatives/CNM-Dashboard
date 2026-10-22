<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/Dashboard/DTOs/DashboardDTO.php';
$content = file_get_contents($file);

$targetProp = "    public \\CNM\\Dashboard\\DTOs\\CalibrationStatusDTO \$calibrationStatus;";
$replacementProp = "    public \\CNM\\Dashboard\\DTOs\\CalibrationStatusDTO \$calibrationStatus;\r\n    public array \$courseProgress = [];";

if (strpos($content, "\r\n") === false) {
    $replacementProp = str_replace("\r\n", "\n", $replacementProp);
}

$content = str_replace($targetProp, $replacementProp, $content);

$targetAssign = "        \$this->readinessScore = array_key_exists('readiness_score', \$data)";
$replacementAssign = "        \$this->courseProgress = (array) (\$data['course_progress'] ?? []);\r\n        \$this->readinessScore = array_key_exists('readiness_score', \$data)";

if (strpos($content, "\r\n") === false) {
    $replacementAssign = str_replace("\r\n", "\n", $replacementAssign);
}

$content = str_replace($targetAssign, $replacementAssign, $content);

file_put_contents($file, $content);
echo "Successfully updated DashboardDTO.php\n";
