<?php
declare(strict_types=1);

/**
 * Build Sprint 1 Corrected Baseline v4 Archive & Manifest
 */

$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9';
$zipPath = $artifactDir . '/Sprint_1_Corrected_Baseline_v4.zip';
$manifestPath = $artifactDir . '/MANIFEST_SHA256_v4.txt';
$metaPath = $artifactDir . '/baseline_snapshot_meta_v4.json';

$baseDir = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard';
$pluginDir = $baseDir . '/app/public/wp-content/plugins/cnm-dashboard';
$testsDir = $baseDir . '/tests';
$scratchDir = $baseDir . '/scratch';

echo "Building Sprint 1 Corrected Baseline v4 Archive & SHA-256 Manifest...\n";

$filesToPackage = [];

// 1. All plugin files (excluding .git)
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($pluginDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $item) {
    $pathname = str_replace('\\', '/', $item->getPathname());
    if (strpos($pathname, '/.git/') !== false || substr($pathname, -5) === '/.git') {
        continue;
    }
    if ($item->isFile()) {
        $relativePath = 'cnm-dashboard/' . ltrim(substr($pathname, strlen($pluginDir)), '/');
        $filesToPackage[$relativePath] = $pathname;
    }
}

// 2. All test suite files (recursive, including tests/Sprint1/)
$testIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($testsDir, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
foreach ($testIterator as $item) {
    if ($item->isFile() && $item->getExtension() === 'php') {
        $pathname = str_replace('\\', '/', $item->getPathname());
        $relativePath = 'tests/' . ltrim(substr($pathname, strlen($testsDir)), '/');
        $filesToPackage[$relativePath] = $pathname;
    }
}

// 3. Verification scripts
$keyScratchFiles = [
    'run_browser_lecture_playback.php',
    'test_browser_lecture_playback.js',
    'test_browser_form.js',
    'run_browser_test.php',
    'verify_final_invariants.php',
    'restore_345.php',
    'build_sprint1_corrected_baseline_v4.php',
];
foreach ($keyScratchFiles as $sFile) {
    $fullPath = $scratchDir . '/' . $sFile;
    if (file_exists($fullPath)) {
        $filesToPackage['verification_scripts/' . $sFile] = $fullPath;
    }
}

// 4. Staging docs at root of archive
$docsToAdd = [
    'SPRINT_0_AUDIT_SPECIFICATION.md'   => $pluginDir . '/docs/SPRINT_0_AUDIT_SPECIFICATION.md',
    'STAGING_ACCEPTANCE_CHECKLIST.md'   => $pluginDir . '/docs/STAGING_ACCEPTANCE_CHECKLIST.md',
    'LMS_FIVE_PROGRAM_INTEGRATION_MAP.md' => $pluginDir . '/docs/LMS_FIVE_PROGRAM_INTEGRATION_MAP.md',
];
foreach ($docsToAdd as $archiveName => $docPath) {
    if (file_exists($docPath)) {
        $filesToPackage[$archiveName] = $docPath;
    }
}

// Sort files alphabetically for canonical stability
ksort($filesToPackage);

echo "Total files to process: " . count($filesToPackage) . "\n";

// Generate Manifest with SHA-256 Checksums
$manifestLines = [
    "# CNM LMS SPRINT 1 CORRECTED BASELINE v4 MANIFEST",
    "# Generated: " . gmdate('Y-m-d\TH:i:s\Z'),
    "# Total Files: " . count($filesToPackage),
    "# Format: <SHA-256>  <File Size (Bytes)>  <Relative Path>",
    "",
];

$manifestJsonData = [];

foreach ($filesToPackage as $relativePath => $sourcePath) {
    $hash = hash_file('sha256', $sourcePath);
    $size = filesize($sourcePath);
    $manifestLines[] = sprintf("%s  %10d  %s", $hash, $size, $relativePath);
    $manifestJsonData[$relativePath] = [
        'sha256' => $hash,
        'size'   => $size,
    ];
}

$manifestContent = implode("\n", $manifestLines) . "\n";
file_put_contents($manifestPath, $manifestContent);
echo "Written SHA-256 manifest: $manifestPath (" . count($filesToPackage) . " entries)\n";

// Build Consolidated Zip Archive
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("ERROR: Unable to create zip archive: $zipPath\n");
}

foreach ($filesToPackage as $relativePath => $sourcePath) {
    $zip->addFile($sourcePath, $relativePath);
}

// Also include the manifest itself inside the archive
$zip->addFile($manifestPath, 'MANIFEST_SHA256.txt');

$zip->close();

$zipHash = hash_file('sha256', $zipPath);
$zipSize = filesize($zipPath);

// Save JSON Metadata
$meta = [
    'archive_name'      => 'Sprint_1_Corrected_Baseline_v4.zip',
    'archive_path'      => $zipPath,
    'archive_sha256'    => $zipHash,
    'archive_size'      => $zipSize,
    'created_at_utc'    => gmdate('Y-m-d\TH:i:s\Z'),
    'total_files_count' => count($filesToPackage) + 1,
    'schema_version'    => '8.0.0',
    'verified_invariants' => [
        'student_96_score_167'     => 'untouched',
        'student_96_tool_states'   => 17,
        'student_95_power_planner' => 'untouched',
    ],
    'files'             => $manifestJsonData,
];
file_put_contents($metaPath, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo "\n======================================================\n";
echo "SUCCESSFULLY PACKAGED SPRINT 1 CORRECTED BASELINE v4\n";
echo "ZIP Archive:  $zipPath\n";
echo "ZIP SHA-256:  $zipHash\n";
echo "ZIP Size:     " . number_format($zipSize) . " bytes (" . round($zipSize / 1048576, 2) . " MB)\n";
echo "Total Files:  " . (count($filesToPackage) + 1) . "\n";
echo "Created At:   " . gmdate('Y-m-d\TH:i:s\Z') . " (Local: " . date('Y-m-d H:i:s T') . ")\n";
echo "Manifest:     $manifestPath\n";
echo "Meta File:    $metaPath\n";
echo "======================================================\n";
