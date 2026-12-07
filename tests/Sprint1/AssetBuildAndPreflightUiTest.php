<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1 — esbuild Asset Pipeline, AssetManifest & Live /admin/preflight Verification Suite
 *
 * Verifies:
 * 1. All 4 protected academic DB invariants BEFORE and AFTER execution.
 * 2. `assets/dist/manifest.json` exists, is valid JSON, reports > 20% savings, and all dist bundles exist & are smaller than sources.
 * 3. Rebased CSS `url(...)` font paths resolve cleanly to existing files on disk and live HTTP 200.
 * 4. `AssetManifest::url()` & `AssetManifest::resolveEntry()` return live HTTP 200 dist URLs and fall back cleanly on unmapped or stale sources.
 * 5. Live `/plans` serves minified `assets/dist/` CSS/JS bundles.
 * 6. `/admin/preflight` enforces strict admin-only RBAC (302 guest, 403 student, 200 admin) and renders all 8 groups, remediation hints,
 *    placeholder-only missing `wp-config.php` snippet (zero real secrets), `wp cnm preflight --strict`, and crontab snippets.
 * 7. `CnmCliCommands::preflight(['strict' => true])` fails honestly in local dev (`strict_passed = false`, `exit_code = 1`) and passes when all checks pass.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}
if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\CLI\CnmCliCommands;
use CNM\Dashboard\App\Controllers\OpsHealthController;
use CNM\Dashboard\Services\Assets\AssetManifest;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;

global $wpdb;

$repoRoot  = dirname(__DIR__, 2);
$pluginDir = $repoRoot . '/app/public/wp-content/plugins/cnm-dashboard';
$siteUrl   = 'http://cnm-student-dashboard.local';

$passed = 0;
$failed = 0;

function assertCheck(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function httpGetRaw(string $url, string $cookie = ''): array
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }
    $response = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = is_string($response) ? substr($response, 0, $headerSize) : '';
    $body = is_string($response) ? substr($response, $headerSize) : '';
    curl_close($ch);
    return ['code' => $httpCode, 'headers' => $headers, 'body' => $body];
}

function auditAcademicInvariants(string $phase): void
{
    global $wpdb;

    $score167 = $wpdb->get_row(
        "SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
        ARRAY_A
    );
    assertCheck(
        !empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001,
        "{$phase}: Student 96 score row 167 = 175.00"
    );

    $uts96 = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96"
    );
    assertCheck(
        $uts96 === 17,
        "{$phase}: Student 96 universal tool states count = 17 (got {$uts96})"
    );

    $row24 = $wpdb->get_row(
        "SELECT student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24",
        ARRAY_A
    );
    assertCheck(
        !empty($row24) && (int) $row24['student_id'] === 95 && $row24['tool_type'] === 'power_planner',
        "{$phase}: Student 95 row 24 power_planner untouched"
    );

    $founderReviews = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)"
    );
    assertCheck(
        $founderReviews === 2,
        "{$phase}: Founder review_history rows 336 & 337 intact"
    );
}

$createdUsers = [];
$tempDirs = [];
$origUserId = (int) get_current_user_id();

echo "\n========================================================================\n";
echo "  CNM SPRINT 1: ESBUILD ASSET PIPELINE & /admin/preflight UI TEST SUITE \n";
echo "========================================================================\n\n";

try {
    // ------------------------------------------------------------------
    // SECTION 1: Pre-Test Academic Invariants
    // ------------------------------------------------------------------
    echo "--- Section 1: Pre-Test Academic Invariants ---\n";
    auditAcademicInvariants('Pre-test');

    // ------------------------------------------------------------------
    // SECTION 2: esbuild Dist Manifest & Savings Verification
    // ------------------------------------------------------------------
    echo "\n--- Section 2: esbuild Manifest, Minified Bundles & CSS Font Rebasing ---\n";
    $manifestPath = $pluginDir . '/assets/dist/manifest.json';
    assertCheck(is_file($manifestPath), 'assets/dist/manifest.json exists on disk');

    $manifest = json_decode((string) file_get_contents($manifestPath), true);
    assertCheck(is_array($manifest) && json_last_error() === JSON_ERROR_NONE, 'manifest.json is valid JSON');
    assertCheck(!empty($manifest['built_at']), 'manifest.json includes built_at timestamp');
    assertCheck(
        isset($manifest['source_bytes'], $manifest['dist_bytes'], $manifest['savings_pct']),
        'manifest.json includes source_bytes, dist_bytes, and savings_pct'
    );

    $sourceBytes = (int) ($manifest['source_bytes'] ?? 0);
    $distBytes   = (int) ($manifest['dist_bytes'] ?? 0);
    $savingsPct  = (float) ($manifest['savings_pct'] ?? 0.0);
    assertCheck($sourceBytes > 1000000, "Total source_bytes > 1 MB ({$sourceBytes} B)");
    assertCheck($distBytes > 0 && $distBytes < $sourceBytes, "Total dist_bytes ({$distBytes} B) is strictly smaller than source_bytes ({$sourceBytes} B)");
    assertCheck($savingsPct > 20.0, "Overall minification savings_pct > 20% (got {$savingsPct}%)");

    $assetsMap = is_array($manifest['assets'] ?? null) ? $manifest['assets'] : [];
    assertCheck(count($assetsMap) >= 50, 'Manifest maps >= 50 custom JS/CSS assets (got ' . count($assetsMap) . ')');

    $allDistExist = true;
    $allSmallerOrEqual = true;
    foreach ($assetsMap as $srcRel => $distRel) {
        $srcDisk = $pluginDir . '/assets/' . $srcRel;
        $distDisk = $pluginDir . '/assets/' . $distRel;
        if (!is_file($distDisk) || filesize($distDisk) === 0) {
            $allDistExist = false;
            echo "    [DETAIL] Missing/empty dist file: {$distRel}\n";
            break;
        }
        if (is_file($srcDisk) && filesize($distDisk) > filesize($srcDisk)) {
            $allSmallerOrEqual = false;
            echo "    [DETAIL] Dist larger than source: {$srcRel}\n";
            break;
        }
    }
    assertCheck($allDistExist, 'Every manifest dist file exists on disk and is non-empty');
    assertCheck($allSmallerOrEqual, 'Every minified dist bundle is <= its source size');

    // Verify rebased CSS font URLs in cnm-design-tokens and refocus-theme
    $tokensDistRel = (string) ($assetsMap['css/cnm-design-tokens.css'] ?? '');
    $tokensDistCss = is_file($pluginDir . '/assets/' . $tokensDistRel)
        ? (string) file_get_contents($pluginDir . '/assets/' . $tokensDistRel)
        : '';
    assertCheck(
        str_contains($tokensDistCss, '../../fonts/inter/Inter-VariableFont_slnt,wght.woff2')
            && str_contains($tokensDistCss, '../../fonts/devanagari/NotoSansDevanagari-Variable.woff2'),
        'cnm-design-tokens dist CSS cleanly rebases Inter & Devanagari font URLs to ../../fonts/...'
    );
    assertCheck(
        !str_contains($tokensDistCss, 'url(../fonts/') && !str_contains($tokensDistCss, "url('../fonts/"),
        'cnm-design-tokens dist CSS contains zero broken ../fonts/ relative paths'
    );

    // ------------------------------------------------------------------
    // SECTION 3: AssetManifest::url() Resolution, Live HTTP 200 & Fallbacks
    // ------------------------------------------------------------------
    echo "\n--- Section 3: AssetManifest::url() Live HTTP 200 & Fallback Semantics ---\n";
    AssetManifest::resetCache();

    $probeAssets = [
        'css/cnm-design-tokens.css',
        'css/refocus-theme.css',
        'css/admin-os-shell.css',
        'js/cnm-ui-primitives.js',
        'js/cnm-i18n.js',
        'js/admin-os-shell.js',
    ];
    foreach ($probeAssets as $relAsset) {
        $entry = AssetManifest::resolveEntry($relAsset);
        assertCheck(
            $entry['is_dist'] === true && $entry['reason'] === 'dist_fresh' && str_contains($entry['url'], '/assets/dist/'),
            "AssetManifest resolves {$relAsset} to fresh dist URL"
        );
        $httpRes = httpGetRaw($entry['url']);
        assertCheck(
            $httpRes['code'] === 200 && strlen($httpRes['body']) > 100,
            "Live HTTP GET 200 for {$relAsset} dist URL ({$entry['relative_asset_path']})"
        );
    }

    // Verify live HTTP 200 for rebased font URL resolved from assets/dist/css/
    $fontHttp = httpGetRaw($siteUrl . '/wp-content/plugins/cnm-dashboard/assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2');
    assertCheck($fontHttp['code'] === 200 && strlen($fontHttp['body']) > 10000, 'Live HTTP GET 200 for Inter variable woff2 font');

    // Verify /plans live HTML references minified assets/dist/ URLs
    $plansRes = httpGetRaw($siteUrl . '/plans');
    assertCheck(
        $plansRes['code'] === 200
            && str_contains($plansRes['body'], '/assets/dist/css/cnm-design-tokens.')
            && str_contains($plansRes['body'], '/assets/dist/js/cnm-ui-primitives.'),
        'Live GET /plans serves HTTP 200 with minified assets/dist/ CSS and JS bundles'
    );

    // Isolated temp-dir fallback tests (unmapped + stale source + fresh dist)
    $tmpPluginDir = $repoRoot . '/scratch/asset_manifest_test_' . substr(md5(uniqid('am_', true)), 0, 8);
    $tempDirs[] = $tmpPluginDir;
    @mkdir($tmpPluginDir . '/assets/js', 0777, true);
    @mkdir($tmpPluginDir . '/assets/dist/js', 0777, true);
    file_put_contents($tmpPluginDir . '/cnm-dashboard.php', "<?php\n");

    $now = time();
    file_put_contents($tmpPluginDir . '/assets/js/fresh.js', 'console.log("fresh");');
    file_put_contents($tmpPluginDir . '/assets/dist/js/fresh.11223344.min.js', 'console.log("fresh");');
    @touch($tmpPluginDir . '/assets/js/fresh.js', $now - 60);
    @touch($tmpPluginDir . '/assets/dist/js/fresh.11223344.min.js', $now);

    file_put_contents($tmpPluginDir . '/assets/js/stale.js', 'console.log("newer source");');
    file_put_contents($tmpPluginDir . '/assets/dist/js/stale.55667788.min.js', 'console.log("old dist");');
    @touch($tmpPluginDir . '/assets/dist/js/stale.55667788.min.js', $now - 120);
    @touch($tmpPluginDir . '/assets/js/stale.js', $now);

    file_put_contents($tmpPluginDir . '/assets/js/unmapped.js', 'console.log("unmapped");');

    file_put_contents($tmpPluginDir . '/assets/dist/manifest.json', json_encode([
        'assets' => [
            'js/fresh.js'        => 'dist/js/fresh.11223344.min.js',
            'js/stale.js'        => 'dist/js/stale.55667788.min.js',
            'js/missing-dist.js' => 'dist/js/missing-dist.99999999.min.js',
        ],
    ]));

    AssetManifest::resetCache($tmpPluginDir);
    $freshRes = AssetManifest::resolveEntry('js/fresh.js');
    assertCheck($freshRes['is_dist'] === true && $freshRes['reason'] === 'dist_fresh', 'Temp test: fresh dist bundle selected when dist mtime >= source mtime');

    $staleRes = AssetManifest::resolveEntry('js/stale.js');
    assertCheck(
        $staleRes['is_dist'] === false && $staleRes['reason'] === 'stale_source' && str_contains($staleRes['url'], 'assets/js/stale.js?ver='),
        'Temp test: stale dist falls back cleanly to source ?ver={filemtime}'
    );

    $unmappedRes = AssetManifest::resolveEntry('js/unmapped.js');
    assertCheck(
        $unmappedRes['is_dist'] === false && $unmappedRes['reason'] === 'unmapped' && str_contains($unmappedRes['url'], 'assets/js/unmapped.js?ver='),
        'Temp test: unmapped asset falls back cleanly to source ?ver={filemtime}'
    );

    $missingDistRes = AssetManifest::resolveEntry('js/missing-dist.js');
    assertCheck(
        $missingDistRes['is_dist'] === false && $missingDistRes['reason'] === 'missing_dist' && str_contains($missingDistRes['url'], 'assets/js/missing-dist.js?ver='),
        'Temp test: missing dist file falls back cleanly to source ?ver='
    );

    // Restore normal AssetManifest plugin dir cache
    AssetManifest::resetCache();

    // ------------------------------------------------------------------
    // SECTION 4: Live /admin/preflight RBAC & UI Rendering
    // ------------------------------------------------------------------
    echo "\n--- Section 4: Live /admin/preflight RBAC & Console Rendering ---\n";

    $suffix = time() . '_' . mt_rand(100, 999);
    $adminId = wp_insert_user([
        'user_login'   => "pf_admin_{$suffix}",
        'user_email'   => "pf_admin_{$suffix}@test-preflight.internal",
        'user_pass'    => 'Password123!',
        'role'         => 'administrator',
        'display_name' => 'Preflight Admin Fixture',
    ]);
    $studentId = wp_insert_user([
        'user_login'   => "pf_student_{$suffix}",
        'user_email'   => "pf_student_{$suffix}@test-preflight.internal",
        'user_pass'    => 'Password123!',
        'role'         => 'student',
        'display_name' => 'Preflight Student Fixture',
    ]);
    assertCheck(!is_wp_error($adminId) && !is_wp_error($studentId), 'Created disposable admin & student test fixtures');
    $createdUsers[] = (int) $adminId;
    $createdUsers[] = (int) $studentId;
    update_user_meta((int) $studentId, 'cnm_onboarding_completed', 1);

    $adminCookie   = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie((int) $adminId, time() + 3600, 'logged_in');
    $studentCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie((int) $studentId, time() + 3600, 'logged_in');

    // Guest -> 302 redirect
    $guestPf = httpGetRaw($siteUrl . '/admin/preflight');
    assertCheck($guestPf['code'] === 302, "Guest GET /admin/preflight returns 302 Redirect (got {$guestPf['code']})");

    // Student -> 403 Forbidden
    $studentPf = httpGetRaw($siteUrl . '/admin/preflight', $studentCookie);
    assertCheck($studentPf['code'] === 403, "Student GET /admin/preflight returns 403 Forbidden (got {$studentPf['code']})");

    // Admin -> 200 OK with full 8-group interactive preflight console
    $adminPf = httpGetRaw($siteUrl . '/admin/preflight', $adminCookie);
    assertCheck($adminPf['code'] === 200, "Admin GET /admin/preflight returns 200 OK (got {$adminPf['code']})");
    assertCheck(str_contains($adminPf['body'], 'cnm-admin-shell-header'), '/admin/preflight renders shared Admin OS nav-header');
    assertCheck(str_contains($adminPf['body'], 'data-nav-tab="preflight"'), 'Admin nav-header includes Launch Preflight link');
    assertCheck(str_contains($adminPf['body'], 'id="cnmPreflightRefreshBtn"'), '/admin/preflight includes Live Refresh button');
    assertCheck(str_contains($adminPf['body'], 'id="cnmCopyWpConfigBtn"'), '/admin/preflight includes 1-click Copy Missing wp-config.php Constants button');
    assertCheck(str_contains($adminPf['body'], 'wp cnm preflight --strict'), '/admin/preflight includes copyable wp cnm preflight --strict snippet');
    assertCheck(str_contains($adminPf['body'], 'wp cnm outbox run'), '/admin/preflight includes copyable Linux crontab snippet');
    assertCheck(str_contains($adminPf['body'], '/assets/dist/css/admin-os-shell.'), '/admin/preflight loads minified admin-os-shell dist CSS');

    $requiredGroups = ['database', 'commerce', 'legal_gst', 'media', 'messaging', 'auth_crypto', 'operations', 'runtime'];
    $missingGroups = [];
    foreach ($requiredGroups as $g) {
        if (!str_contains($adminPf['body'], 'data-pf-group="' . $g . '"')) {
            $missingGroups[] = $g;
        }
    }
    assertCheck(empty($missingGroups), 'All 8 readiness groups rendered on /admin/preflight' . (empty($missingGroups) ? '' : ' (missing: ' . implode(', ', $missingGroups) . ')'));
    assertCheck(
        preg_match('/rzp_live_(?!REPLACE)[A-Za-z0-9]{10,}/', $adminPf['body']) === 0,
        '/admin/preflight HTML contains zero real live Razorpay secrets'
    );

    // Verify buildMissingWpConfigSnippet generates ONLY missing constants
    $partialSnippet = OpsHealthController::buildMissingWpConfigSnippet([
        'checks' => [
            ['id' => 'commerce_key_id', 'passed' => true],
            ['id' => 'commerce_key_secret', 'passed' => false],
            ['id' => 'crypto_encryption_key', 'passed' => false],
        ],
    ]);
    assertCheck(
        !str_contains($partialSnippet, 'CNM_COMMERCE_KEY_ID')
            && str_contains($partialSnippet, 'CNM_COMMERCE_KEY_SECRET')
            && str_contains($partialSnippet, 'CNM_ENCRYPTION_KEY'),
        'buildMissingWpConfigSnippet includes ONLY failing constants and omits passing ones'
    );

    $emptySnippet = OpsHealthController::buildMissingWpConfigSnippet([
        'checks' => [
            ['id' => 'commerce_key_id', 'passed' => true],
            ['id' => 'crypto_encryption_key', 'passed' => true],
        ],
    ]);
    assertCheck(!str_contains($emptySnippet, 'define('), 'buildMissingWpConfigSnippet emits 0 define() statements when all checks pass');

    // ------------------------------------------------------------------
    // SECTION 5: CnmCliCommands::preflight(['strict' => true]) Behavior
    // ------------------------------------------------------------------
    echo "\n--- Section 5: CnmCliCommands::preflight(--strict) ---\n";

    $liveCli = new CnmCliCommands();
    $strictLocalArg1 = $liveCli->preflight(['strict' => true]);
    assertCheck(
        $strictLocalArg1['strict'] === true
            && $strictLocalArg1['strict_passed'] === false
            && $strictLocalArg1['exit_code'] === 1
            && $strictLocalArg1['success'] === false,
        'CnmCliCommands::preflight([strict => true]) fails honestly in local dev (strict_passed=false, exit_code=1)'
    );

    $strictLocalArg2 = $liveCli->preflight([], ['strict' => true, 'format' => 'json']);
    assertCheck(
        $strictLocalArg2['strict'] === true
            && $strictLocalArg2['strict_passed'] === false
            && $strictLocalArg2['exit_code'] === 1
            && $strictLocalArg2['format'] === 'json',
        'CnmCliCommands::preflight([], [strict => true, format => json]) fails honestly with exit_code=1'
    );

    $nonStrictLocal = $liveCli->preflight([], ['format' => 'table']);
    assertCheck(
        $nonStrictLocal['strict'] === false && $nonStrictLocal['exit_code'] === 0 && $nonStrictLocal['success'] === true,
        'Non-strict preflight remains exit_code=0 for backwards compatibility'
    );

    // Mocked all-passing production environment -> strict_passed = true, exit_code = 0
    $readyService = new ProductionPreflightService(
        [
            'CNM_COMMERCE_GATEWAY_MODE'       => 'live',
            'CNM_COMMERCE_KEY_ID'             => 'rzp_live_MockedProdKeyId1234',
            'CNM_COMMERCE_KEY_SECRET'         => 'MockedProdRazorpaySecret9876543210',
            'CNM_COMMERCE_WEBHOOK_SECRET'     => 'MockedProdWebhookSecret9876543210',
            'CNM_SUPPLIER_STATE'              => 'Maharashtra',
            'CNM_SUPPLIER_GSTIN'              => '27AABCU9603R1ZM',
            'CNM_SUPPLIER_LEGAL_NAME'         => 'CNM Learning Solutions Pvt Ltd',
            'CNM_MEDIA_PROVIDER'              => 'cloudflare_stream',
            'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN' => 'customer-prod123.cloudflarestream.com',
            'CNM_CLOUDFLARE_SIGNING_KEY'      => 'MockedCfSigningPrivateKey0123456789ABCDEF',
            'CNM_WHATSAPP_PROVIDER'           => 'meta_cloud',
            'CNM_WHATSAPP_API_KEY'            => 'MockedWaApiToken0123456789',
            'CNM_WHATSAPP_PHONE_ID'           => '109876543210987',
            'CNM_OTP_PROVIDER'                => 'msg91',
            'CNM_OTP_API_KEY'                 => 'MockedOtpApiKey0123456789',
            'CNM_ENCRYPTION_KEY'              => '0123456789abcdef0123456789abcdef0123456789abcdef',
            'CNM_GOOGLE_OAUTH_CLIENT_ID'      => '1234567890-mocked.apps.googleusercontent.com',
            'CNM_GOOGLE_OAUTH_CLIENT_SECRET'  => 'MockedGoogleOAuthSecret987654321',
        ],
        [
            'wp_environment_type'           => 'production',
            'db_connected'                  => true,
            'schema_version'                => \CNM\Dashboard\Database\TableInstaller::TARGET_SCHEMA_VERSION,
            'failed_outbox_count'           => 0,
            'reconciliation_required_count' => 0,
            'extensions'                    => ['openssl' => true, 'curl' => true, 'zip' => true, 'mbstring' => true],
            'wp_debug_display'              => false,
            'disable_wp_cron'               => true,
            'is_ssl'                        => true,
        ]
    );
    $readyCli = new CnmCliCommands($readyService);
    $strictReady = $readyCli->preflight(['strict' => true]);
    assertCheck(
        $strictReady['strict'] === true
            && $strictReady['strict_passed'] === true
            && $strictReady['exit_code'] === 0
            && $strictReady['success'] === true
            && $strictReady['status'] === ProductionPreflightService::STATUS_READY,
        'CnmCliCommands::preflight([strict => true]) passes cleanly (exit_code=0) when all 28 checks pass'
    );
} catch (Throwable $e) {
    $failed++;
    echo "  [FATAL] Uncaught exception: " . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    AssetManifest::resetCache();
    wp_set_current_user($origUserId);

    foreach ($createdUsers as $uid) {
        wp_delete_user((int) $uid);
    }

    // Remove temporary scratch directories
    foreach ($tempDirs as $dir) {
        if (is_dir($dir)) {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                if ($item->isDir()) {
                    @rmdir($item->getPathname());
                } else {
                    @unlink($item->getPathname());
                }
            }
            @rmdir($dir);
        }
    }

    echo "\n--- Section 6: Post-Test Academic Invariants ---\n";
    auditAcademicInvariants('Post-test');
}

echo "\n========================================================================\n";
echo "  RESULTS: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================================\n";

exit($failed > 0 ? 1 : 0);
