<?php
declare(strict_types=1);

/**
 * CNM Maintainability & Template Architecture Static Scanner (Wave 5 Gate)
 *
 * Checks and reports:
 *   (a) $wpdb occurrences in templates/ (target: 0)
 *   (b) <style tags in templates/ (target: 0)
 *   (c) Inline executable <script> blocks in templates/
 *       (excluding <script type="application/json"> data islands and <script ... src=...>; target: 0)
 *   (d) cnm_parent_student_mappings references in app/Controllers/ & modules/ (target: 0)
 *   (e) Templates > 800 lines in templates/ (target: 0)
 *   (f) cnm_t() localization call count in templates/ (target: >= 80)
 *
 * Usage:
 *   php tests/metrics/maintainability-scan.php [--root=<repo>] [--json] [--report-only]
 */

$args = $argv ?? [];
$asJson = in_array('--json', $args, true);
$reportOnly = in_array('--report-only', $args, true);
$rootDir = dirname(__DIR__, 2);
foreach ($args as $arg) {
    if (str_starts_with($arg, '--root=')) {
        $candidate = substr($arg, 7);
        if ($candidate !== '' && is_dir($candidate)) {
            $resolved = realpath($candidate);
            if ($resolved !== false) {
                $rootDir = $resolved;
            }
        }
    }
}

$pluginDir = str_replace('\\', '/', $rootDir) . '/app/public/wp-content/plugins/cnm-dashboard';
$pluginNorm = rtrim($pluginDir, '/') . '/';

/**
 * Recursively collect sorted .php files under $dir.
 *
 * @return array<int, string>
 */
function cnm_maint_walk_php(string $dir): array
{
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
 * Replace non-newline characters with spaces so line numbers remain exact.
 */
function cnm_maint_blank_preserving_lines(string $text): string
{
    return (string) preg_replace('/[^\r\n]/', ' ', $text);
}

/**
 * Strip PHP comments (T_COMMENT, T_DOC_COMMENT) while preserving line numbers.
 */
function cnm_maint_strip_php_comments(string $code): string
{
    $tokens = token_get_all($code);
    $out = '';
    foreach ($tokens as $tok) {
        if (is_array($tok)) {
            if ($tok[0] === T_COMMENT || $tok[0] === T_DOC_COMMENT) {
                $out .= cnm_maint_blank_preserving_lines($tok[1]);
            } else {
                $out .= $tok[1];
            }
        } else {
            $out .= $tok;
        }
    }
    return $out;
}

/**
 * Strip HTML comments while preserving line numbers.
 */
function cnm_maint_strip_html_comments(string $html): string
{
    return (string) preg_replace_callback(
        '/<!--[\s\S]*?-->/',
        static fn (array $m): string => cnm_maint_blank_preserving_lines($m[0]),
        $html
    );
}

/**
 * Compute 1-based line number for byte offset $offset inside $content.
 */
function cnm_maint_line_at(string $content, int $offset): int
{
    return substr_count(substr($content, 0, $offset), "\n") + 1;
}

/**
 * Extract opening <script ...> tag starting at $startOffset, respecting PHP tags and quotes.
 */
function cnm_maint_extract_script_open_tag(string $content, int $startOffset): string
{
    $len = strlen($content);
    $i = $startOffset;
    $quote = null;

    while ($i < $len) {
        if ($content[$i] === '<' && ($content[$i + 1] ?? '') === '?') {
            $closePhp = strpos($content, '?>', $i + 2);
            if ($closePhp === false) {
                return substr($content, $startOffset);
            }
            $i = $closePhp + 2;
            continue;
        }

        $ch = $content[$i];
        if ($quote !== null) {
            if ($ch === '\\') {
                $i += 2;
                continue;
            }
            if ($ch === $quote) {
                $quote = null;
            }
            $i++;
            continue;
        }

        if ($ch === '"' || $ch === "'") {
            $quote = $ch;
            $i++;
            continue;
        }

        if ($ch === '>') {
            return substr($content, $startOffset, $i - $startOffset + 1);
        }
        $i++;
    }

    return substr($content, $startOffset);
}

/**
 * Scan PHP tokens for $wpdb variable usages and cnm_t() calls.
 *
 * @return array{wpdb: array<int, array{line:int,code:string}>, cnm_t_count: int}
 */
function cnm_maint_scan_php_tokens(string $raw, array $lines): array
{
    $tokens = token_get_all($raw);
    $wpdbHits = [];
    $cnmTCount = 0;
    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $tok = $tokens[$i];
        if (!is_array($tok)) {
            continue;
        }
        [$id, $text, $line] = $tok;

        if ($id === T_COMMENT || $id === T_DOC_COMMENT) {
            continue;
        }

        if ($id === T_VARIABLE && $text === '$wpdb') {
            $wpdbHits[] = [
                'line' => (int) $line,
                'code' => substr(trim($lines[$line - 1] ?? ''), 0, 140),
            ];
            continue;
        }

        if ($id === T_STRING && strtolower($text) === 'cnm_t') {
            // Look back to ignore `function cnm_t(` declarations
            $prevIdx = $i - 1;
            while ($prevIdx >= 0 && is_array($tokens[$prevIdx]) && in_array($tokens[$prevIdx][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $prevIdx--;
            }
            if ($prevIdx >= 0 && is_array($tokens[$prevIdx]) && $tokens[$prevIdx][0] === T_FUNCTION) {
                continue;
            }

            // Look ahead for '('
            $nextIdx = $i + 1;
            while ($nextIdx < $count && is_array($tokens[$nextIdx]) && in_array($tokens[$nextIdx][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $nextIdx++;
            }
            if ($nextIdx < $count && $tokens[$nextIdx] === '(') {
                $cnmTCount++;
            }
        }
    }

    return [
        'wpdb'        => $wpdbHits,
        'cnm_t_count' => $cnmTCount,
    ];
}

$templateFiles = cnm_maint_walk_php($pluginDir . '/templates');
$controllerFiles = array_merge(
    cnm_maint_walk_php($pluginDir . '/app/Controllers'),
    cnm_maint_walk_php($pluginDir . '/modules')
);
sort($controllerFiles);

$wpdbFindings = [];
$styleFindings = [];
$scriptFindings = [];
$largeTemplateFindings = [];
$cnmTCount = 0;
$cnmTFiles = 0;

foreach ($templateFiles as $filePath) {
    $rel = str_starts_with($filePath, $pluginNorm) ? substr($filePath, strlen($pluginNorm)) : $filePath;
    $raw = file_get_contents($filePath);
    if (!is_string($raw)) {
        continue;
    }

    $lines = @file($filePath, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        $lines = $raw === '' ? [] : preg_split('/\r\n|\r|\n/', $raw);
    }
    $lineCount = count($lines);

    // (e) Templates > 800 lines
    if ($lineCount > 800) {
        $largeTemplateFindings[] = [
            'file'  => $rel,
            'lines' => $lineCount,
        ];
    }

    // (a) $wpdb and (f) cnm_t()
    $tokScan = cnm_maint_scan_php_tokens($raw, $lines);
    foreach ($tokScan['wpdb'] as $hit) {
        $wpdbFindings[] = [
            'file' => $rel,
            'line' => $hit['line'],
            'code' => $hit['code'],
        ];
    }
    if ($tokScan['cnm_t_count'] > 0) {
        $cnmTCount += $tokScan['cnm_t_count'];
        $cnmTFiles++;
    }

    // Strip PHP & HTML comments preserving lines for <style> and <script> scans
    $cleanContent = cnm_maint_strip_html_comments(cnm_maint_strip_php_comments($raw));

    // (b) <style tags
    if (preg_match_all('/<style\b/i', $cleanContent, $styleMatches, PREG_OFFSET_CAPTURE)) {
        foreach ($styleMatches[0] as $match) {
            $lineNo = cnm_maint_line_at($cleanContent, $match[1]);
            $styleFindings[] = [
                'file' => $rel,
                'line' => $lineNo,
                'code' => substr(trim($lines[$lineNo - 1] ?? ''), 0, 140),
            ];
        }
    }

    // (c) Inline executable <script> blocks (exclude src=... and type="application/json")
    if (preg_match_all('/<script\b/i', $cleanContent, $scriptMatches, PREG_OFFSET_CAPTURE)) {
        foreach ($scriptMatches[0] as $match) {
            $offset = $match[1];
            $openTag = cnm_maint_extract_script_open_tag($cleanContent, $offset);
            $hasSrc = (bool) preg_match('/\bsrc\s*=/i', $openTag);
            $isJsonIsland = (bool) preg_match('/\btype\s*=\s*(?:"application\/json"|\'application\/json\'|application\/json\b)/i', $openTag);
            if ($hasSrc || $isJsonIsland) {
                continue;
            }
            $lineNo = cnm_maint_line_at($cleanContent, $offset);
            $scriptFindings[] = [
                'file' => $rel,
                'line' => $lineNo,
                'tag'  => substr(preg_replace('/\s+/', ' ', trim($openTag)) ?? '', 0, 140),
            ];
        }
    }
}

usort(
    $largeTemplateFindings,
    static fn (array $a, array $b): int => $b['lines'] <=> $a['lines']
);

// (d) cnm_parent_student_mappings in app/Controllers/ & modules/
$parentMappingFindings = [];
foreach ($controllerFiles as $filePath) {
    $rel = str_starts_with($filePath, $pluginNorm) ? substr($filePath, strlen($pluginNorm)) : $filePath;
    $raw = file_get_contents($filePath);
    if (!is_string($raw)) {
        continue;
    }
    $lines = @file($filePath, FILE_IGNORE_NEW_LINES) ?: [];
    $clean = cnm_maint_strip_php_comments($raw);
    if (preg_match_all('/cnm_parent_student_mappings/i', $clean, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as $match) {
            $lineNo = cnm_maint_line_at($clean, $match[1]);
            $parentMappingFindings[] = [
                'file' => $rel,
                'line' => $lineNo,
                'code' => substr(trim($lines[$lineNo - 1] ?? ''), 0, 140),
            ];
        }
    }
}

$checks = [
    'templates_wpdb' => [
        'label'    => '$wpdb occurrences in templates/',
        'count'    => count($wpdbFindings),
        'target'   => '== 0',
        'passed'   => count($wpdbFindings) === 0,
        'findings' => $wpdbFindings,
    ],
    'templates_style_tags' => [
        'label'    => '<style> tags in templates/',
        'count'    => count($styleFindings),
        'target'   => '== 0',
        'passed'   => count($styleFindings) === 0,
        'findings' => $styleFindings,
    ],
    'templates_inline_scripts' => [
        'label'    => 'Inline executable <script> blocks in templates/',
        'count'    => count($scriptFindings),
        'target'   => '== 0',
        'passed'   => count($scriptFindings) === 0,
        'findings' => $scriptFindings,
    ],
    'controllers_parent_mappings' => [
        'label'    => 'cnm_parent_student_mappings in app/Controllers/ & modules/',
        'count'    => count($parentMappingFindings),
        'target'   => '== 0',
        'passed'   => count($parentMappingFindings) === 0,
        'findings' => $parentMappingFindings,
    ],
    'templates_over_800_lines' => [
        'label'    => 'Templates > 800 lines',
        'count'    => count($largeTemplateFindings),
        'target'   => '== 0',
        'passed'   => count($largeTemplateFindings) === 0,
        'findings' => $largeTemplateFindings,
    ],
    'templates_cnm_t_calls' => [
        'label'    => 'cnm_t() calls in templates/',
        'count'    => $cnmTCount,
        'target'   => '>= 80',
        'passed'   => $cnmTCount >= 80,
        'files'    => $cnmTFiles,
    ],
];

$allPassed = true;
foreach ($checks as $c) {
    if (!$c['passed']) {
        $allPassed = false;
        break;
    }
}

$report = [
    'tool'             => 'maintainability-scan',
    'passed'           => $allPassed,
    'templates_count'  => count($templateFiles),
    'controller_files' => count($controllerFiles),
    'checks'           => $checks,
];

if ($asJson) {
    echo json_encode($report, JSON_PRETTY_PRINT) . PHP_EOL;
} else {
    echo "=== CNM Maintainability & Template Architecture Scan (Wave 5) ===\n";
    echo "Scanned " . count($templateFiles) . " template PHP files and " . count($controllerFiles) . " controller/module PHP files\n\n";

    foreach ($checks as $key => $c) {
        $tag = $c['passed'] ? 'PASS' : 'FAIL';
        $extra = $key === 'templates_cnm_t_calls' ? " across {$c['files']} file(s)" : '';
        echo sprintf("  [%s] %-56s %d%s (target %s)\n", $tag, $c['label'] . ':', $c['count'], $extra, $c['target']);
    }

    if (!$allPassed) {
        echo "\nDetailed findings:\n";
        foreach (['templates_wpdb', 'templates_style_tags', 'templates_inline_scripts', 'controllers_parent_mappings', 'templates_over_800_lines'] as $key) {
            $items = $checks[$key]['findings'];
            if (empty($items)) {
                continue;
            }
            echo "\n  -- {$checks[$key]['label']} (" . count($items) . ") --\n";
            foreach ($items as $item) {
                if ($key === 'templates_over_800_lines') {
                    echo "    {$item['lines']} lines  {$item['file']}\n";
                } elseif ($key === 'templates_inline_scripts') {
                    echo "    {$item['file']}:{$item['line']}  {$item['tag']}\n";
                } else {
                    echo "    {$item['file']}:{$item['line']}  {$item['code']}\n";
                }
            }
        }
    }

    echo "\nResult: " . ($allPassed ? 'PASS' : 'FAIL') . "\n";
}

exit(($allPassed || $reportOnly) ? 0 : 1);
