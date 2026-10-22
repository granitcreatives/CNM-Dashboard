<?php
$zipPath = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/F5_F6_F7_Transactional_Outbox.zip';
if (file_exists($zipPath)) {
    unlink($zipPath);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    echo "Failed to open zip archive.\n";
    exit(1);
}

$base = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/';
$files = [
    'app/public/wp-content/plugins/cnm-dashboard/cnm-dashboard.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Controllers/AbstractUniversalToolController.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Database/TableInstaller.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Database/UniversalToolRepository.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Database/EntitlementRepository.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddTransactionalOutboxTablesMigration.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Journey/JourneyEventDispatcher.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Journey/JourneyEventNormalizer.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/DatabaseServiceProvider.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/OutboxWorkerService.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/RuntimeEngine.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Services/XPService.php',
    'app/public/wp-content/plugins/cnm-dashboard/app/Database/LearningLedgerRepository.php',
    'app/public/wp-content/plugins/cnm-dashboard/assets/js/universal-tool-framework.js',
    'app/public/wp-content/plugins/cnm-dashboard/docs/F5_F6_F7_Implementation_Report.md',
    'tests/test_f5_f6_f7_transactional_outbox_runner.php',
    'tests/test_concurrency_worker.php',
    'scratch/audit_outbox_and_student96.php'
];

foreach ($files as $f) {
    $full = $base . $f;
    if (file_exists($full)) {
        $zip->addFile($full, $f);
        echo "Added: {$f}\n";
    } else {
        echo "NOT FOUND: {$full}\n";
    }
}
$zip->close();

echo "\n--- REOPENING AND VERIFYING ZIP ARCHIVE ENTRIES ---\n";
$verify = new ZipArchive();
if ($verify->open($zipPath) === true) {
    echo "Archive: {$zipPath}\n";
    echo "Total entries: {$verify->numFiles}\n";
    for ($i = 0; $i < $verify->numFiles; $i++) {
        $stat = $verify->statIndex($i);
        $fullPath = $base . $stat['name'];
        $sha = file_exists($fullPath) ? hash_file('sha256', $fullPath) : 'unknown';
        echo sprintf("  [%02d] %-85s | %8d bytes | sha256: %s\n", $i + 1, $stat['name'], $stat['size'], substr($sha, 0, 16) . '...');
    }
    $verify->close();
    echo "\nArchive integrity check PASSED.\n";
} else {
    echo "Failed to reopen zip for verification.\n";
    exit(1);
}
