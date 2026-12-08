<?php
declare(strict_types=1);

/**
 * CNM Student Honesty Static Scanner (Metric S05, S06, S14)
 *
 * Fails (exit 1) when any template or student-facing service/controller contains:
 *   1. Executable rand() / mt_rand() / array_rand() (excluding explicit RFC4122 UUIDv4
 *      bit-formatting fallback helpers inside non-template PHP classes).
 *   2. Hard-coded fallback scores/metrics/fake history arrays in templates or dashboard
 *      controllers (e.g. `?? 75`, `?? 82`, `?? 68`, `?? 18`, `?? 185`, `?? 2360`,
 *      `$defaultHistory`, `$sampleDoneTasks`, `max(1200,`, `+8% this month`, etc.).
 *   3. Unstripped `[Founder Demo]` or `(Demo/QA/Test)` literals outside `preg_replace`
 *      sanitizers and migration/provisioner docblocks.
 *
 * Usage:
 *   php tests/metrics/honesty-scan.php [--json] [--report-only]
 */

$args = $argv ?? [];
$asJson = in_array('--json', $args, true);
$reportOnly = in_array('--report-only', $args, true);

$rootDir = dirname(__DIR__, 2);
$pluginDir = $rootDir . '/app/public/wp-content/plugins/cnm-dashboard';

$scanRoots = [
    'templates' => $pluginDir . '/templates',
    'app'       => $pluginDir . '/app',
    'modules'   => $pluginDir . '/modules',
];

/**
 * Recursively gather .php files under $dir.
 *
 * @return array<int,string>
 */
function cnm_honesty_walk_php(string $dir): array {
    if (!is_dir($dir)) {
        return [];
    }
    $out = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        /** @var SplFileInfo $file */
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $out[] = str_replace('\\', '/', $file->getPathname());
        }
    }
    sort($out);
    return $out;
}

/**
 * Check whether a PHP line is purely a comment or docblock line.
 */
function cnm_honesty_is_comment_line(string $trimmed): bool {
    return $trimmed === ''
        || str_starts_with($trimmed, '//')
        || str_starts_with($trimmed, '#')
        || str_starts_with($trimmed, '/*')
        || str_starts_with($trimmed, '*');
}

$findings = [];
$scannedFiles = 0;

$fallbackMetricPatterns = [
    ['id' => 'hardcoded_subject_readiness_fallback', 'regex' => '/subjectReadiness\[[^\]]+\]\s*\?\?\s*(?:75|82|68)\b/', 'scope' => 'templates', 'desc' => 'Hard-coded subject readiness fallback (75/82/68)'],
    ['id' => 'hardcoded_null_coalesce_metric',       'regex' => '/\?\?\s*(?:185|2360|450)\b/', 'scope' => 'all', 'desc' => 'Hard-coded fallback metric number via ??'],
    ['id' => 'hardcoded_streak_18_fallback',         'regex' => '/(?:\$streak|\[\s*[\'"]streak[\'"]\s*\]|\$calcStreak\s*>\s*0\s*\?\s*\$calcStreak\s*:)\s*(?:\?\?|:)\s*18\b/', 'scope' => 'all', 'desc' => 'Hard-coded fallback streak 18'],
    ['id' => 'hardcoded_consistency_82',             'regex' => '/\$consistency\s*=.*\?\?\s*82\b/', 'scope' => 'all', 'desc' => 'Hard-coded fallback consistency 82'],
    ['id' => 'hardcoded_weekly_xp_floor',            'regex' => '/max\(\s*1200\s*,\s*\$weeklyXp\s*\)/', 'scope' => 'all', 'desc' => 'Artificial 1200 XP floor'],
    ['id' => 'fabricated_sample_done_tasks',         'regex' => '/\$sampleDoneTasks\s*=/', 'scope' => 'templates', 'desc' => 'Fabricated DONE task history array'],
    ['id' => 'fabricated_default_history',           'regex' => '/\$defaultHistory\s*=/', 'scope' => 'templates', 'desc' => 'Fabricated default history array'],
    ['id' => 'fabricated_chart_sample',              'regex' => '/[\'"]data[\'"]\s*=>\s*\[\s*65\s*,\s*72\s*,\s*68/', 'scope' => 'templates', 'desc' => 'Fabricated fallback chart series [65, 72, 68...]'],
    ['id' => 'fabricated_delta_copy',                'regex' => '/(?:\+8%\s*this\s*month|\+5%\s*verified\s*accuracy|\+150\s*Qs\s*solved|\+12%\s*Confidence\s*Gain|Wednesday\s*\(\+500\s*XP\)|Wednesday\s*\(4\.5\s*hrs\)|[\'"]132\s*\/\s*300[\'"]|[\'"]\+24\s*Marks[\'"])/i', 'scope' => 'all', 'desc' => 'Fabricated progress/metric copy literal'],
];

$pluginNorm = str_replace('\\', '/', $pluginDir) . '/';

foreach ($scanRoots as $area => $dir) {
    $files = cnm_honesty_walk_php($dir);
    foreach ($files as $filePath) {
        $scannedFiles++;
        $rel = str_starts_with($filePath, $pluginNorm) ? substr($filePath, strlen($pluginNorm)) : $filePath;
        $lines = @file($filePath, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            continue;
        }

        // Skip migration / provisioner / seeder / CLI fixture metadata files for demo-title checks
        $isBackendProvisioner = (bool) preg_match('#^(?:app/Database/Migrations/|app/Services/CanonicalCourseCurriculumProvisioner\.php|app/Services/OnboardingJourneySeeder\.php|app/Services/StarterHighYieldPyqPack\.php)#', $rel);

        foreach ($lines as $idx => $line) {
            $lineNo = $idx + 1;
            $trimmed = ltrim($line);
            if (cnm_honesty_is_comment_line($trimmed)) {
                continue;
            }

            // 1. Check rand() / mt_rand() / array_rand()
            if (preg_match('/\b(?:mt_rand|rand|array_rand)\s*\(/', $line)) {
                // Allow strict RFC4122 UUIDv4 fallback lines inside non-template PHP classes
                $isUuidFallback = ($area !== 'templates') && (
                    str_contains($line, '0xffff')
                    || str_contains($line, '0x0fff')
                    || str_contains($line, '0x3fff')
                    || str_contains($line, 'openssl_random_pseudo_bytes')
                    || (isset($lines[$idx - 1]) && str_contains($lines[$idx - 1], '0xffff'))
                    || (isset($lines[$idx - 2]) && str_contains($lines[$idx - 2], 'sprintf') && str_contains($lines[$idx - 2], '%04x'))
                );
                if (!$isUuidFallback) {
                    $findings[] = [
                        'rule' => 'no_rand_metrics',
                        'file' => $rel,
                        'line' => $lineNo,
                        'code' => trim($trimmed),
                        'desc' => 'rand()/mt_rand()/array_rand() prohibited in templates and metric calculations',
                    ];
                }
            }

            // 2. Check hard-coded fallback numbers & fabricated arrays
            foreach ($fallbackMetricPatterns as $pat) {
                if ($pat['scope'] === 'templates' && $area !== 'templates') {
                    continue;
                }
                if (preg_match($pat['regex'], $line)) {
                    $findings[] = [
                        'rule' => $pat['id'],
                        'file' => $rel,
                        'line' => $lineNo,
                        'code' => substr(trim($trimmed), 0, 140),
                        'desc' => $pat['desc'],
                    ];
                }
            }

            // 3. Check raw [Founder Demo] or (Demo/QA/Test) literals outside preg_replace / backend provisioners
            if (!$isBackendProvisioner && !str_contains($line, 'preg_replace')) {
                if (preg_match('/\[Founder Demo\]|\(Demo\/QA\/Test\)/i', $line)) {
                    $findings[] = [
                        'rule' => 'no_demo_marker_leak',
                        'file' => $rel,
                        'line' => $lineNo,
                        'code' => substr(trim($trimmed), 0, 140),
                        'desc' => 'Demo/QA marker literal found outside sanitizer',
                    ];
                }
            }
        }
    }
}

$passed = count($findings) === 0;
$output = [
    'tool'          => 'honesty-scan',
    'passed'        => $passed,
    'scanned_files' => $scannedFiles,
    'finding_count' => count($findings),
    'findings'      => $findings,
];

if ($asJson) {
    echo json_encode($output, JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo "=== CNM Honesty Scan (S05/S06/S14) ===\n";
    echo "Scanned {$scannedFiles} PHP files across templates/, app/, modules/\n";
    if ($passed) {
        echo "PASS: 0 rand()/mt_rand() or fabricated fallback metric violations found.\n";
    } else {
        echo "FAIL: " . count($findings) . " honesty violation(s) detected:\n";
        foreach ($findings as $f) {
            echo "  - [{$f['rule']}] {$f['file']}:{$f['line']} — {$f['desc']}\n";
            echo "      {$f['code']}\n";
        }
    }
}

exit(($passed || $reportOnly) ? 0 : 1);
