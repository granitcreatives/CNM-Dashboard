<?php
declare(strict_types=1);

$repoRoot = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard';
$stagingDir = $repoRoot . '/scratch/staging_visual_consistency_review';
$evidenceDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/evidence/visual_consistency';
$zipDest = $repoRoot . '/CNM_Student_Dashboard_Visual_Consistency_Review.zip';
$shaDest = $repoRoot . '/CNM_Student_Dashboard_Visual_Consistency_Review.zip.sha256';
$manifestDest = $repoRoot . '/MANIFEST_STUDENT_DASHBOARD_VISUAL_CONSISTENCY_SHA256.txt';

// Helper to clean directory recursively
function cleanDir(string $dir): void {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
        return;
    }
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $fileinfo) {
        $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
        $todo($fileinfo->getRealPath());
    }
}

cleanDir($stagingDir);

// Generate fresh diff
$diffFile = $repoRoot . '/scratch/student_dashboard_visual_consistency.diff';
$diffCmd = 'cd "' . $repoRoot . '" && git diff HEAD > "' . $diffFile . '"';
exec($diffCmd);

// Define file mapping: staging_rel_path => source_abs_path
$mapping = [];

// 1. docs
$mapping['docs/CNM_EXECUTION_BASELINE.md'] = $repoRoot . '/docs/CNM_EXECUTION_BASELINE.md';

// 2. evidence: all 39 screenshots strictly required
$requiredScreenshots = [
    '01_desktop_main_dashboard_today.png',
    '02_desktop_main_dashboard_learn.png',
    '03_desktop_main_dashboard_practice.png',
    '04_desktop_main_dashboard_plan.png',
    '05_desktop_main_dashboard_progress.png',
    '06_desktop_main_dashboard_support.png',
    '07_desktop_main_dashboard_doubts.png',
    '08_desktop_sidebar_collapsed_64px.png',
    '09_mobile_main_dashboard_today.png',
    '10_mobile_main_dashboard_drawer_open.png',
    '11_desktop_refocus_overview.png',
    '12_desktop_refocus_rank_snapshot.png',
    '13_desktop_refocus_blueprint.png',
    '14_desktop_refocus_weekly_planner.png',
    '15_desktop_refocus_daily_missions.png',
    '16_desktop_refocus_focus_blocks.png',
    '17_desktop_refocus_mock_autopsy.png',
    '18_desktop_refocus_weekly_review.png',
    '19_desktop_refocus_strategy_sessions.png',
    '20_desktop_refocus_progress_wins.png',
    '21_mobile_refocus_overview.png',
    '22_mobile_refocus_rank_snapshot.png',
    '23_mobile_refocus_blueprint.png',
    '24_mobile_refocus_weekly_planner.png',
    '25_mobile_refocus_daily_missions.png',
    '26_mobile_refocus_focus_blocks.png',
    '27_mobile_refocus_mock_autopsy.png',
    '28_mobile_refocus_weekly_review.png',
    '29_mobile_refocus_strategy_sessions.png',
    '30_mobile_refocus_progress_wins.png',
    '31_mobile_refocus_drawer_open.png',
    '32_tablet_1024_refocus_overview.png',
    '33_narrow_mobile_320_overflow_check.png',
    '34_desktop_zoom_200_check.png',
    '35_desktop_reconnect_courses_catalogue.png',
    '36_desktop_reconnect_lesson_player.png',
    '37_desktop_live_sessions.png',
    '38_contact_sheet_desktop.png',
    '39_contact_sheet_mobile.png',
    '40_desktop_refocus_focus_blocks_active.png',
];

foreach ($requiredScreenshots as $file) {
    $fullPath = $evidenceDir . '/' . $file;
    if (!file_exists($fullPath)) {
        die("FATAL: Required screenshot missing: {$file}\n");
    }
    $mapping['evidence/' . $file] = $fullPath;
}

$requiredHtml = [
    'contact_sheet_desktop.html',
    'contact_sheet_mobile.html',
];

foreach ($requiredHtml as $htmlFile) {
    $fullPath = $evidenceDir . '/' . $htmlFile;
    if (!file_exists($fullPath)) {
        die("FATAL: Required contact sheet HTML missing: {$htmlFile}\n");
    }
    $mapping['evidence/' . $htmlFile] = $fullPath;
}

// 3. logs
$logPath = $repoRoot . '/logs/StudentDashboardVisualConsistencyBrowserTest.log';
if (!file_exists($logPath)) {
    die("FATAL: Required verification log missing: {$logPath}\n");
}
$logMtime = filemtime($logPath);
if ((time() - $logMtime) > 7200) {
    die("FATAL: Log file {$logPath} is stale (mtime=" . date('Y-m-d H:i:s', $logMtime) . "). Run StudentDashboardVisualConsistencyRunner.php first.\n");
}
$logContent = (string) file_get_contents($logPath);
if (!str_contains($logContent, 'SUMMARY: 4 passed, 0 failed')) {
    die("FATAL: Log file does not contain 'SUMMARY: 4 passed, 0 failed'. Current log indicates test failure or mismatch.\n");
}
if (!str_contains($logContent, 'Equivalent 200% viewport reflow emulation')) {
    die("FATAL: Log file lacks Equivalent 200% viewport reflow emulation evidence.\n");
}
if (!str_contains($logContent, 'CDP CSS.getPlatformFontsForNode proves')) {
    die("FATAL: Log file lacks CDP CSS.getPlatformFontsForNode font rendering evidence.\n");
}
if (!str_contains($logContent, 'contains loaded Inter FontFace')) {
    die("FATAL: Log file lacks loaded Inter FontFace evidence.\n");
}
if (!str_contains($logContent, 'Focus Blocks populated active mode')) {
    die("FATAL: Log file lacks Focus Blocks active mode populated state evidence.\n");
}
if (!str_contains($logContent, 'card border radius is canonical 14px')) {
    die("FATAL: Log file lacks canonical 14px card radius assertions.\n");
}
if (!str_contains($logContent, 'button radius conforms to canonical 8px control standard')) {
    die("FATAL: Log file lacks canonical 8px button radius assertions.\n");
}
if (str_contains($logContent, '[FAIL]') || str_contains($logContent, '[BROWSER_FAIL]')) {
    die("FATAL: Log file contains failed assertions.\n");
}
$mapping['logs/StudentDashboardVisualConsistencyBrowserTest.log'] = $logPath;

// 4. diff
$mapping['student_dashboard_visual_consistency.diff'] = $diffFile;

// 5. source
$sourceFiles = [
    'app/Services/Refocus/ProgressWinsService.php' => 'app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/ProgressWinsService.php',
    'app/Services/Refocus/RefocusHomeService.php' => 'app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php',
    'app/Services/Refocus/StrategySessionsService.php' => 'app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/StrategySessionsService.php',
    'assets/css/app.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/app.css',
    'assets/css/refocus-daily-missions.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-daily-missions.css',
    'assets/css/refocus-focus-blocks.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-focus-blocks.css',
    'assets/css/refocus-mock-autopsy.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-mock-autopsy.css',
    'assets/css/refocus-progress-wins.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-progress-wins.css',
    'assets/css/refocus-strategy-sessions.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-strategy-sessions.css',
    'assets/css/refocus-theme.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-theme.css',
    'assets/css/refocus-weekly-planner.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-weekly-planner.css',
    'assets/css/refocus-weekly-review.css' => 'app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-weekly-review.css',
    'assets/js/app.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js',
    'assets/js/refocus-blueprint.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-blueprint.js',
    'assets/js/refocus-daily-missions.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-daily-missions.js',
    'assets/js/refocus-focus-blocks.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-focus-blocks.js',
    'assets/js/refocus-mock-autopsy.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-mock-autopsy.js',
    'assets/js/refocus-progress-wins.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-progress-wins.js',
    'assets/js/refocus-rank-snapshot.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-rank-snapshot.js',
    'assets/js/refocus-strategy-sessions.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-strategy-sessions.js',
    'assets/js/refocus-weekly-planner.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-weekly-planner.js',
    'assets/js/refocus-weekly-review.js' => 'app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-weekly-review.js',
    'templates/components/refocus-sidebar.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/components/refocus-sidebar.php',
    'templates/components/sidebar.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/components/sidebar.php',
    'templates/dashboard/refocus/blueprint-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/blueprint-page.php',
    'templates/dashboard/refocus/daily-missions-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions-page.php',
    'templates/dashboard/refocus/focus-blocks-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-blocks-page.php',
    'templates/dashboard/refocus/home.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/home.php',
    'templates/dashboard/refocus/mock-autopsy-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/mock-autopsy-page.php',
    'templates/dashboard/refocus/progress-wins-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/progress-wins-page.php',
    'templates/dashboard/refocus/rank-snapshot-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot-page.php',
    'templates/dashboard/refocus/strategy-sessions-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/strategy-sessions-page.php',
    'templates/dashboard/refocus/weekly-planner-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-planner-page.php',
    'templates/dashboard/refocus/weekly-review-page.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-review-page.php',
    'templates/layouts/dashboard.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/layouts/dashboard.php',
    'templates/layouts/student-shell.php' => 'app/public/wp-content/plugins/cnm-dashboard/templates/layouts/student-shell.php',
];

foreach ($sourceFiles as $subRel => $pluginRel) {
    $mapping['source/' . $subRel] = $repoRoot . '/' . $pluginRel;
}

// 6. tests
$mapping['tests/Sprint1/RefocusHomeTest.php'] = $repoRoot . '/tests/Sprint1/RefocusHomeTest.php';
$mapping['tests/Sprint1/RefocusMockAutopsyTest.php'] = $repoRoot . '/tests/Sprint1/RefocusMockAutopsyTest.php';
$mapping['tests/Sprint1/RefocusStrategySessionsTest.php'] = $repoRoot . '/tests/Sprint1/RefocusStrategySessionsTest.php';
$mapping['tests/Sprint1/RefocusProgressWinsTest.php'] = $repoRoot . '/tests/Sprint1/RefocusProgressWinsTest.php';
$mapping['tests/Sprint1/RefocusPrivacyScopingTest.php'] = $repoRoot . '/tests/Sprint1/RefocusPrivacyScopingTest.php';
$mapping['tests/Sprint1/StudentDashboardVisualConsistencyRunner.php'] = $repoRoot . '/tests/Sprint1/StudentDashboardVisualConsistencyRunner.php';
$mapping['tests/Sprint1/StudentDashboardVisualConsistencyBrowserTest.js'] = $repoRoot . '/tests/Sprint1/StudentDashboardVisualConsistencyBrowserTest.js';

// Copy each file to staging
echo "Copying " . count($mapping) . " files to staging directory...\n";
foreach ($mapping as $relDest => $srcPath) {
    if (!file_exists($srcPath)) {
        die("FATAL: Source file does not exist: {$srcPath}\n");
    }
    $targetPath = $stagingDir . '/' . $relDest;
    $targetDir = dirname($targetPath);
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }
    copy($srcPath, $targetPath);
}

// Compute SHA-256 for all staged files
$manifestLines = [];
$stagedFiles = [];

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($stagingDir, RecursiveDirectoryIterator::SKIP_DOTS)
);

foreach ($it as $file) {
    if ($file->isFile()) {
        $realPath = $file->getRealPath();
        $relPath = str_replace('\\', '/', substr($realPath, strlen(realpath($stagingDir)) + 1));
        if ($relPath === 'MANIFEST_SHA256.txt') {
            continue;
        }
        $stagedFiles[$relPath] = $realPath;
    }
}

ksort($stagedFiles);

foreach ($stagedFiles as $relPath => $absPath) {
    $hash = hash_file('sha256', $absPath);
    $manifestLines[] = "{$hash}  {$relPath}";
}

$manifestContent = implode("\n", $manifestLines) . "\n";
file_put_contents($stagingDir . '/MANIFEST_SHA256.txt', $manifestContent);
file_put_contents($manifestDest, $manifestContent);
echo "Generated MANIFEST_SHA256.txt with " . count($manifestLines) . " entries.\n";

// Create zip archive
if (file_exists($zipDest)) {
    unlink($zipDest);
}

$zip = new ZipArchive();
if ($zip->open($zipDest, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    die("FATAL: Failed to open zip archive: {$zipDest}\n");
}

// Add MANIFEST_SHA256.txt first
$zip->addFile($stagingDir . '/MANIFEST_SHA256.txt', 'MANIFEST_SHA256.txt');

foreach ($stagedFiles as $relPath => $absPath) {
    $zip->addFile($absPath, $relPath);
}

$zip->close();
echo "Created zip archive: {$zipDest} (" . filesize($zipDest) . " bytes)\n";

$zipHash = hash_file('sha256', $zipDest);
$shaContent = "{$zipHash}  " . basename($zipDest) . "\n";
file_put_contents($shaDest, $shaContent);
echo "Archive SHA-256: {$zipHash}\n";
