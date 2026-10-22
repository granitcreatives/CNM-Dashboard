<?php
$zipFile = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/F2_F3_Test_Management.zip';
$baseDir = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard';
$pluginDir = $baseDir . '/app/public/wp-content/plugins/cnm-dashboard';

$files = [
    'app/Events/EventDispatcher.php' => $pluginDir . '/app/Events/EventDispatcher.php',
    'app/Container.php' => $pluginDir . '/app/Container.php',
    'app/Services/OutboxWorkerService.php' => $pluginDir . '/app/Services/OutboxWorkerService.php',
    'app/Services/RuntimeEngine.php' => $pluginDir . '/app/Services/RuntimeEngine.php',
    'modules/TestManagement/DTOs/TestAttemptDTO.php' => $pluginDir . '/modules/TestManagement/DTOs/TestAttemptDTO.php',
    'modules/TestManagement/Services/TestService.php' => $pluginDir . '/modules/TestManagement/Services/TestService.php',
    'modules/TestManagement/Controllers/TestController.php' => $pluginDir . '/modules/TestManagement/Controllers/TestController.php',
    'modules/TestManagement/Database/TestRepository.php' => $pluginDir . '/modules/TestManagement/Database/TestRepository.php',
    'modules/TestManagement/TestManagementModule.php' => $pluginDir . '/modules/TestManagement/TestManagementModule.php',
    'modules/WeaknessRadar/Database/WeaknessRepository.php' => $pluginDir . '/modules/WeaknessRadar/Database/WeaknessRepository.php',
    'templates/test-management/add-test.php' => $pluginDir . '/templates/test-management/add-test.php',
    'docs/F2_F3_Test_Management_Report.md' => $pluginDir . '/docs/F2_F3_Test_Management_Report.md',
    'tests/test_f2_f3_test_management_runner.php' => $baseDir . '/tests/test_f2_f3_test_management_runner.php',
    'scratch/test_browser_form.js' => $baseDir . '/scratch/test_browser_form.js',
    'scratch/run_browser_test.php' => $baseDir . '/scratch/run_browser_test.php',
];

$zip = new ZipArchive();
if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    die("Cannot create zip: $zipFile\n");
}

foreach ($files as $localName => $fullPath) {
    if (!file_exists($fullPath)) {
        echo "WARNING: File missing: $fullPath\n";
        continue;
    }
    $zip->addFile($fullPath, $localName);
    echo "Added: $localName (" . filesize($fullPath) . " bytes)\n";
}

$zip->close();
echo "Successfully packaged $zipFile (" . filesize($zipFile) . " bytes)\n";
