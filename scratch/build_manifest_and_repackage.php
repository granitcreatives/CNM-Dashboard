<?php
/**
 * Repackage Sprint_0_Consolidated_Baseline.zip and Generate Exact Per-File SHA-256 Manifest
 */

$artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9';
$zipPath = $artifactDir . '/Sprint_0_Consolidated_Baseline.zip';
$manifestPath = $artifactDir . '/MANIFEST_SHA256.txt';
$baseDir = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard';
$pluginDir = $baseDir . '/app/public/wp-content/plugins/cnm-dashboard';
$testsDir = $baseDir . '/tests';
$scratchDir = $baseDir . '/scratch';

echo "Building Consolidated Archive & SHA-256 Manifest...\n";

// Map of relative path in archive => absolute source path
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

// 2. All test suite files
$testIterator = new DirectoryIterator($testsDir);
foreach ($testIterator as $item) {
    if ($item->isFile() && $item->getExtension() === 'php') {
        $pathname = str_replace('\\', '/', $item->getPathname());
        $relativePath = 'tests/' . $item->getFilename();
        $filesToPackage[$relativePath] = $pathname;
    }
}

// 3. Verification scripts
$keyScratchFiles = [
    'test_browser_form.js',
    'run_browser_test.php',
    'verify_final_invariants.php',
    'restore_345.php',
];
foreach ($keyScratchFiles as $sFile) {
    $fullPath = $scratchDir . '/' . $sFile;
    if (file_exists($fullPath)) {
        $filesToPackage['verification_scripts/' . $sFile] = $fullPath;
    }
}

// 4. Staging docs at root of archive
$filesToPackage['SPRINT_0_AUDIT_SPECIFICATION.md'] = $pluginDir . '/docs/SPRINT_0_AUDIT_SPECIFICATION.md';
$filesToPackage['STAGING_ACCEPTANCE_CHECKLIST.md'] = $pluginDir . '/docs/STAGING_ACCEPTANCE_CHECKLIST.md';

// Sort keys alphabetically
ksort($filesToPackage);

// Generate per-file SHA-256
$manifestLines = [];
$manifestLines[] = "# SPRINT 0 CONSOLIDATED BASELINE - PER-FILE SHA-256 MANIFEST";
$manifestLines[] = "# Generated: " . date('Y-m-d H:i:s T');
$manifestLines[] = "# Total Files: " . count($filesToPackage);
$manifestLines[] = "# Format: <SHA-256>  <archive_relative_path>";
$manifestLines[] = "";

$fileHashMap = [];

foreach ($filesToPackage as $relPath => $absPath) {
    $hash = hash_file('sha256', $absPath);
    $manifestLines[] = "{$hash}  {$relPath}";
    $fileHashMap[$relPath] = $hash;
}

$manifestContent = implode("\n", $manifestLines) . "\n";
file_put_contents($manifestPath, $manifestContent);
$manifestHash = hash_file('sha256', $manifestPath);
echo "Generated manifest: $manifestPath (" . count($filesToPackage) . " files)\n";
echo "Manifest SHA-256: $manifestHash\n";

// Create Zip
$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("ERROR: Unable to open $zipPath\n");
}

foreach ($filesToPackage as $relPath => $absPath) {
    $zip->addFile($absPath, $relPath);
}

// Also add the manifest file itself to the archive root
$zip->addFile($manifestPath, 'MANIFEST_SHA256.txt');

$zip->close();

$archiveHash = hash_file('sha256', $zipPath);
$archiveSize = filesize($zipPath);

echo "\n======================================================\n";
echo "ARCHIVE PACKAGED SUCCESSFULLY\n";
echo "Path: $zipPath\n";
echo "Size: " . number_format($archiveSize) . " bytes (" . round($archiveSize / 1024 / 1024, 2) . " MB)\n";
echo "Archive SHA-256: $archiveHash\n";
echo "Manifest SHA-256: $manifestHash\n";
echo "======================================================\n";

// Save summary metadata json
$meta = [
    'base_commit' => '6951bcd949bd3eeaaec7c1d8c15875cd15dfa762',
    'schema_version' => '7.5.0',
    'evidence_dates' => '2026-10-19 to 2026-10-21',
    'archive_path' => $zipPath,
    'archive_size_bytes' => $archiveSize,
    'archive_sha256' => $archiveHash,
    'manifest_path' => $manifestPath,
    'manifest_sha256' => $manifestHash,
    'file_count' => count($filesToPackage) + 1, // including manifest
];

file_put_contents($artifactDir . '/baseline_snapshot_meta.json', json_encode($meta, JSON_PRETTY_PRINT));
echo "Metadata written to baseline_snapshot_meta.json\n";
