<?php
/**
 * Package Consolidated Sprint 0 Baseline Source Code
 */

$zipPath = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/Sprint_0_Consolidated_Baseline.zip';
$baseDir = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard';
$pluginDir = $baseDir . '/app/public/wp-content/plugins/cnm-dashboard';
$testsDir = $baseDir . '/tests';
$scratchDir = $baseDir . '/scratch';

echo "Packaging Sprint 0 Consolidated Baseline to: $zipPath\n";

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("ERROR: Unable to open zip archive $zipPath\n");
}

$fileCount = 0;
$totalBytes = 0;

// 1. Add all plugin files (excluding .git)
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($pluginDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $item) {
    $pathname = str_replace('\\', '/', $item->getPathname());
    
    // Skip .git directory
    if (strpos($pathname, '/.git/') !== false || substr($pathname, -5) === '/.git') {
        continue;
    }
    
    $relativePath = 'cnm-dashboard/' . ltrim(substr($pathname, strlen($pluginDir)), '/');
    
    if ($item->isDir()) {
        $zip->addEmptyDir($relativePath);
    } elseif ($item->isFile()) {
        $zip->addFile($pathname, $relativePath);
        $fileCount++;
        $totalBytes += $item->getSize();
    }
}

echo "Added plugin files: $fileCount files (" . number_format($totalBytes) . " bytes)\n";

// 2. Add test suite files
$testIterator = new DirectoryIterator($testsDir);
$testCount = 0;
foreach ($testIterator as $item) {
    if ($item->isFile() && $item->getExtension() === 'php') {
        $pathname = str_replace('\\', '/', $item->getPathname());
        $relativePath = 'tests/' . $item->getFilename();
        $zip->addFile($pathname, $relativePath);
        $testCount++;
        $fileCount++;
        $totalBytes += $item->getSize();
    }
}
echo "Added test suites: $testCount files\n";

// 3. Add key verification & test runner scripts from scratch
$keyScratchFiles = [
    'test_browser_form.js',
    'run_browser_test.php',
    'verify_final_invariants.php',
    'restore_345.php',
];

foreach ($keyScratchFiles as $sFile) {
    $fullPath = $scratchDir . '/' . $sFile;
    if (file_exists($fullPath)) {
        $relativePath = 'verification_scripts/' . $sFile;
        $zip->addFile($fullPath, $relativePath);
        $fileCount++;
        $totalBytes += filesize($fullPath);
        echo "Added verification script: $relativePath\n";
    }
}

// 4. Add Baseline Documentation to root of archive
$docsToAdd = [
    'SPRINT_0_AUDIT_SPECIFICATION.md' => $pluginDir . '/docs/SPRINT_0_AUDIT_SPECIFICATION.md',
    'STAGING_ACCEPTANCE_CHECKLIST.md' => $pluginDir . '/docs/STAGING_ACCEPTANCE_CHECKLIST.md',
];

foreach ($docsToAdd as $archiveName => $docPath) {
    if (file_exists($docPath)) {
        $zip->addFile($docPath, $archiveName);
        $fileCount++;
        echo "Added root document: $archiveName\n";
    }
}

$zip->close();

$zipSize = filesize($zipPath);
echo "\n======================================================\n";
echo "SUCCESSFULLY CREATED CONSOLIDATED BASELINE ARCHIVE\n";
echo "Archive Path: $zipPath\n";
echo "Total Entries: $fileCount\n";
echo "Uncompressed: " . number_format($totalBytes) . " bytes (" . round($totalBytes / 1024 / 1024, 2) . " MB)\n";
echo "Compressed Size: " . number_format($zipSize) . " bytes (" . round($zipSize / 1024 / 1024, 2) . " MB)\n";
echo "======================================================\n";
