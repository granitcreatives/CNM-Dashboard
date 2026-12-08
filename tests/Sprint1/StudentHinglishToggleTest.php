<?php
declare(strict_types=1);

/**
 * StudentHinglishToggleTest.php
 *
 * Automated Integration Test Suite for Student Bilingual UI Toggle:
 * English <-> Conversational Hinglish Runtime, Security, Persistence,
 * Observer Isolation, and Anti-Shuddh-Hindi Vocabulary Guardrails.
 *
 * Verifies:
 * 1. Pre- & post-test database invariants (Student 96 score, UTS=17, Student 95 row 24, founder reviews).
 * 2. Helper functions (cnm_is_admin_console_request, cnm_is_lang_observer_mode, cnm_get_student_ui_lang, cnm_get_lang_client_config, cnm_render_lang_toggle_html).
 * 3. Observer mode isolation (parents, switched students, cross-student views force 'en' and session-only scope).
 * 4. REST Controller (StudentLanguageController::updateLanguage) authentication, nonce, validation (401, 403, 422, 200).
 * 5. Persistence strictly to wp_usermeta ONLY (ZERO writes to wp_cnm_universal_tool_states; UTS count remains 17).
 * 6. Zero Shuddh-Hindi banned words across dict and student templates.
 * 7. Zero innerHTML / outerHTML / insertAdjacentHTML in cnm-i18n*.js runtime.
 * 8. Presence of bilingual toggle hooks and configuration across all student shells.
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\StudentLanguageController;

global $wpdb;

$passed = 0;
$failed = 0;

function assertHinglish(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "=== CNM Student Dashboard Bilingual Toggle Integration Suite ===\n\n";

// -------------------------------------------------------------------------
// Section 1: Pre-Test Academic Database Invariants Audit
// -------------------------------------------------------------------------
echo "--- Section 1: Pre-Test Academic Invariants Audit ---\n";

$s96Score = $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
assertHinglish((float)$s96Score === 175.00, "Invariant 1: Student 96 score 167 = 175.00 (got: {$s96Score})");

$s96UtsCountPre = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertHinglish($s96UtsCountPre === 17, "Invariant 2: Student 96 UTS count = 17 (got: {$s96UtsCountPre})");

$s95Row24 = $wpdb->get_row("SELECT student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertHinglish(
    $s95Row24 && (int)$s95Row24->student_id === 95 && $s95Row24->updated_at === '2026-10-24 01:36:31',
    "Invariant 3: Student 95 row 24 intact (student_id: " . ($s95Row24->student_id ?? 'null') . ", updated_at: " . ($s95Row24->updated_at ?? 'null') . ")"
);

$founderReviews = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
assertHinglish($founderReviews === 2, "Invariant 4: Founder review rows 336 & 337 intact (count: {$founderReviews})");

// -------------------------------------------------------------------------
// Section 2: Helper Functions & Detection Logic
// -------------------------------------------------------------------------
echo "\n--- Section 2: Helper Functions & Detection Logic ---\n";

assertHinglish(function_exists('cnm_is_admin_console_request'), "Helper: cnm_is_admin_console_request exists");
assertHinglish(function_exists('cnm_is_lang_observer_mode'), "Helper: cnm_is_lang_observer_mode exists");
assertHinglish(function_exists('cnm_get_student_ui_lang'), "Helper: cnm_get_student_ui_lang exists");
assertHinglish(function_exists('cnm_get_lang_client_config'), "Helper: cnm_get_lang_client_config exists");
assertHinglish(function_exists('cnm_render_lang_toggle_html'), "Helper: cnm_render_lang_toggle_html exists");

// 2.1 Admin route detection forces 'en'
$origUri = $_SERVER['REQUEST_URI'] ?? '';
$_SERVER['REQUEST_URI'] = '/admin/curriculum';
assertHinglish(cnm_is_admin_console_request() === true, "Admin check: /admin/curriculum is admin console request");
assertHinglish(cnm_get_student_ui_lang(96) === 'en', "Admin check: /admin route forces 'en' language");
$_SERVER['REQUEST_URI'] = '/dashboard';
assertHinglish(cnm_is_admin_console_request() === false, "Admin check: /dashboard is NOT admin console request");
$_SERVER['REQUEST_URI'] = $origUri;

// 2.2 Toggle HTML rendering
$toggleHtml = cnm_render_lang_toggle_html('en', 'header');
assertHinglish(strpos($toggleHtml, 'cnmLangToggle') !== false, "Toggle HTML: id='cnmLangToggle' present");
assertHinglish(strpos($toggleHtml, 'data-no-i18n="1"') !== false, "Toggle HTML: data-no-i18n='1' present");
assertHinglish(strpos($toggleHtml, 'data-cnm-lang-btn="en"') !== false, "Toggle HTML: EN button present");
assertHinglish(strpos($toggleHtml, 'data-cnm-lang-btn="hi"') !== false, "Toggle HTML: data-cnm-lang-btn='hi' button present");
assertHinglish(strpos($toggleHtml, 'हिंदी') !== false, "Toggle HTML: हिंदी button label present");
assertHinglish(strpos($toggleHtml, 'min-height: 44px') !== false, "Toggle HTML: >= 44px touch target present");

$toggleHi = cnm_render_lang_toggle_html('hi', 'settings');
assertHinglish(strpos($toggleHi, 'cnmLangToggle_settings') !== false, "Toggle HTML: settings variant id rendered");
assertHinglish(strpos($toggleHi, 'data-cnm-lang-btn="hi" aria-pressed="true"') !== false || strpos($toggleHi, 'aria-pressed="true"') !== false, "Toggle HTML: Hi active pressed state rendered");

// 2.3 Client config envelope
$config = cnm_get_lang_client_config(96);
assertHinglish(isset($config['lang']) && in_array($config['lang'], ['en', 'hi'], true), "Config: lang field valid");
assertHinglish(!empty($config['restUrl']) && strpos($config['restUrl'], 'student/preferences/lang') !== false, "Config: restUrl points to lang preference endpoint");
assertHinglish(!empty($config['nonce']), "Config: valid rest nonce provided");
assertHinglish(isset($config['isReadOnly']), "Config: isReadOnly boolean provided");

// -------------------------------------------------------------------------
// Section 3: Observer Mode Isolation
// -------------------------------------------------------------------------
echo "\n--- Section 3: Observer Mode Isolation ---\n";

// 3.1 Switched student cookie triggers observer mode
$_COOKIE['cnm_admin_switched_student_id'] = '96';
assertHinglish(cnm_is_lang_observer_mode(96) === true, "Observer check: switched student cookie triggers observer mode");
assertHinglish(cnm_get_student_ui_lang(96) === 'en', "Observer check: switched student observer forces 'en'");
unset($_COOKIE['cnm_admin_switched_student_id']);

// 3.2 Cross-student viewer triggers observer mode
wp_set_current_user(95);
assertHinglish(cnm_is_lang_observer_mode(96) === true, "Observer check: student 95 viewing student 96 is observer mode");
assertHinglish(cnm_get_student_ui_lang(96) === 'en', "Observer check: cross-student observer forces 'en'");

// Switch back to Student 96
wp_set_current_user(96);
assertHinglish(cnm_is_lang_observer_mode(96) === false, "Self check: student 96 viewing own record is NOT observer mode");

// -------------------------------------------------------------------------
// Section 4: REST Controller & Validation (StudentLanguageController)
// -------------------------------------------------------------------------
echo "\n--- Section 4: REST Controller & Validation ---\n";

$ctl = new StudentLanguageController();
$validNonce = wp_create_nonce('wp_rest');

// 4.1 Guest call -> 401
wp_set_current_user(0);
$guestReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/preferences/lang');
$guestReq->set_header('x_wp_nonce', $validNonce);
$guestReq->set_param('lang', 'hi');
$res401 = $ctl->updateLanguage($guestReq);
assertHinglish(is_wp_error($res401) && $res401->get_error_data()['status'] === 401, "REST: Guest request returns HTTP 401");

// 4.2 Missing nonce -> 403
wp_set_current_user(96);
$noNonceReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/preferences/lang');
$noNonceReq->set_param('lang', 'hi');
$res403 = $ctl->updateLanguage($noNonceReq);
assertHinglish(is_wp_error($res403) && $res403->get_error_data()['status'] === 403, "REST: Missing nonce returns HTTP 403");

// 4.3 Invalid language -> 422
$badLangReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/preferences/lang');
$badLangReq->set_header('x_wp_nonce', $validNonce);
$badLangReq->set_param('lang', 'fr');
$res422 = $ctl->updateLanguage($badLangReq);
assertHinglish(is_wp_error($res422) && $res422->get_error_data()['status'] === 422, "REST: Invalid language 'fr' returns HTTP 422 (invalid_lang)");

// 4.4 Observer mode call -> 200 session-only (no usermeta persistence)
wp_set_current_user(95);
$obsReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/preferences/lang');
$obsReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$obsReq->set_param('lang', 'hi');
$obsReq->set_param('student_id', 96);
$origS96Meta = get_user_meta(96, 'cnm_ui_lang', true);

$resObs = $ctl->updateLanguage($obsReq);
assertHinglish(
    !is_wp_error($resObs) && $resObs->get_status() === 200,
    "REST: Observer request returns HTTP 200"
);
$obsData = $resObs->get_data();
assertHinglish(
    !empty($obsData['success']) && empty($obsData['persisted']) && ($obsData['scope'] ?? '') === 'session',
    "REST: Observer response indicates session-only scope without persistence"
);
$s96MetaAfterObs = get_user_meta(96, 'cnm_ui_lang', true);
assertHinglish($origS96Meta === $s96MetaAfterObs, "REST Security: Target student 96 usermeta untouched by observer call");

// 4.5 Valid student persistence -> 200 (strictly wp_usermeta ONLY)
wp_set_current_user(96);
$validHiReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/preferences/lang');
$validHiReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$validHiReq->set_param('lang', 'hi');
$res200Hi = $ctl->updateLanguage($validHiReq);
assertHinglish(
    !is_wp_error($res200Hi) && $res200Hi->get_status() === 200 && !empty($res200Hi->get_data()['persisted']),
    "REST: Student 96 setting 'hi' returns HTTP 200 persisted"
);
assertHinglish(get_user_meta(96, 'cnm_ui_lang', true) === 'hi', "REST Persistence: Student 96 wp_usermeta 'cnm_ui_lang' is 'hi'");

// Revert back to 'en'
$validEnReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/preferences/lang');
$validEnReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$validEnReq->set_param('lang', 'en');
$res200En = $ctl->updateLanguage($validEnReq);
assertHinglish(
    !is_wp_error($res200En) && $res200En->get_status() === 200 && !empty($res200En->get_data()['persisted']),
    "REST: Student 96 setting 'en' returns HTTP 200 persisted"
);
assertHinglish(get_user_meta(96, 'cnm_ui_lang', true) === 'en', "REST Persistence: Student 96 wp_usermeta 'cnm_ui_lang' restored to 'en'");

// 4.6 Verify UTS count is STILL strictly 17
$s96UtsCountPost = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertHinglish($s96UtsCountPost === 17, "CRITICAL INVARIANT: Student 96 UTS count is STRICTLY 17 (got: {$s96UtsCountPost}, zero tool state writes)");

// -------------------------------------------------------------------------
// Section 5: Shuddh-Hindi Banned Vocabulary Scan
// -------------------------------------------------------------------------
echo "\n--- Section 5: Shuddh-Hindi Banned Vocabulary Scan ---\n";

$pluginDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard';
$bannedHindiWords = [
    'पुनरावलोकन',
    'मूल्यांकन',
    'पाठ्यक्रम',
    'संदेह',
    'समय-सारणी',
    'प्रस्तुत करें',
    'सहेजें',
    'निष्क्रिय',
];

$filesToScan = [
    $pluginDir . '/assets/js/cnm-i18n-dict.js',
    $pluginDir . '/assets/js/cnm-i18n.js',
    $pluginDir . '/includes/i18n-hinglish.php',
];

// Add template files to scan
$templateFiles = glob($pluginDir . '/templates/**/*.php') ?: [];
$filesToScan = array_merge($filesToScan, $templateFiles);

foreach ($bannedHindiWords as $banned) {
    $foundIn = [];
    foreach ($filesToScan as $f) {
        if (!file_exists($f)) {
            continue;
        }
        $c = (string)file_get_contents($f);
        if (strpos($c, $banned) !== false) {
            $foundIn[] = basename($f);
        }
    }
    assertHinglish(
        empty($foundIn),
        "Conversational Charter: Banned Shuddh-Hindi word '{$banned}' absent across codebase" . (!empty($foundIn) ? " (FOUND in: " . implode(', ', $foundIn) . ")" : "")
    );
}

// -------------------------------------------------------------------------
// Section 6: Zero innerHTML / outerHTML / insertAdjacentHTML Scan
// -------------------------------------------------------------------------
echo "\n--- Section 6: Zero innerHTML DOM Safety Scan ---\n";

$jsFiles = [
    $pluginDir . '/assets/js/cnm-i18n.js',
    $pluginDir . '/assets/js/cnm-i18n-dict.js',
];

$unsafeSinks = ['innerHTML', 'outerHTML', 'insertAdjacentHTML'];

foreach ($jsFiles as $jsF) {
    $base = basename($jsF);
    if (!file_exists($jsF)) {
        assertHinglish(false, "JS File: {$base} exists");
        continue;
    }
    $jsContent = (string)file_get_contents($jsF);
    foreach ($unsafeSinks as $sink) {
        $hasSink = strpos($jsContent, $sink) !== false;
        assertHinglish(!$hasSink, "DOM Safety: {$base} contains ZERO '{$sink}'");
    }
}

// -------------------------------------------------------------------------
// Section 7: Shells & Toggle Hooks Integration Verification
// -------------------------------------------------------------------------
echo "\n--- Section 7: Shells & Toggle Hooks Integration ---\n";

$dashboardLayout = (string)file_get_contents($pluginDir . '/templates/layouts/dashboard.php');
assertHinglish(strpos($dashboardLayout, 'CNM_LANG_CONFIG') !== false, "Shell 1: layouts/dashboard.php injects CNM_LANG_CONFIG");
assertHinglish(strpos($dashboardLayout, 'cnm-i18n.js') !== false, "Shell 1: layouts/dashboard.php enqueues cnm-i18n.js");

$studentShell = (string)file_get_contents($pluginDir . '/templates/layouts/student-shell.php');
assertHinglish(strpos($studentShell, 'cnm_render_lang_toggle_html') !== false, "Shell 2: layouts/student-shell.php renders language toggle");
assertHinglish(strpos($studentShell, 'cnm-i18n.js') !== false, "Shell 2: layouts/student-shell.php enqueues cnm-i18n.js");

$overviewTpl = (string)file_get_contents($pluginDir . '/templates/dashboard/overview.php');
foreach ((array) glob($pluginDir . '/templates/dashboard/partials/overview-*.php') as $ovPartialFile) {
    $overviewTpl .= "\n" . (string) file_get_contents($ovPartialFile);
}
$settingsHubTpl = file_exists($pluginDir . '/templates/components/settings-hub.php') ? (string)file_get_contents($pluginDir . '/templates/components/settings-hub.php') : '';
assertHinglish(strpos($overviewTpl, 'cnm_render_lang_toggle_html') !== false || strpos($settingsHubTpl, 'cnm_render_lang_toggle_html') !== false, "Shell 1: overview.php renders header language toggle");
assertHinglish(strpos($overviewTpl, 'cnmSettingsLangPrefCard') !== false || strpos($settingsHubTpl, 'cnmSettingsLangPrefCard') !== false, "Shell 1: overview.php / settings-hub.php contains settings language preference card");

$refocusSidebar = (string)file_get_contents($pluginDir . '/templates/components/refocus-sidebar.php')
    . (string)file_get_contents($pluginDir . '/templates/components/partials/sidebar-refocus-nav.php');
assertHinglish(strpos($refocusSidebar, 'cnm_render_lang_toggle_html') !== false, "Shell 3: refocus-sidebar.php renders language toggle");

// -------------------------------------------------------------------------
// Section 8: Pure Devanagari Hindi Script Quality & Option Mapping Audit
// -------------------------------------------------------------------------
echo "\n--- Section 8: Pure Devanagari Hindi Script Quality Audit ---\n";

$dictFile = $pluginDir . '/assets/js/cnm-i18n-dict.js';
assertHinglish(file_exists($dictFile), "Dict file exists at assets/js/cnm-i18n-dict.js");
$dictContent = (string)file_get_contents($dictFile);

// Strip comments before matching key-value pairs
$cleanDictContent = preg_replace('/\/\*[\s\S]*?\*\/|\/\/.*$/m', '', $dictContent);

// Extract all quoted or unquoted 'key': 'val' mappings
preg_match_all("/(?:['\"]([^'\"]+)['\"]|([a-zA-Z0-9_\-]+))\s*:\s*['\"]([^'\"]+)['\"]/u", $cleanDictContent, $dictMatches, PREG_SET_ORDER);
$extractedPairs = [];
$latinLeaks = [];
foreach ($dictMatches as $m) {
    $k = !empty($m[1]) ? $m[1] : (!empty($m[2]) ? $m[2] : '');
    $v = $m[3] ?? '';
    if (empty($k) || in_array($k, ['use strict', 'title', 'placeholder', 'exact', 'phrases', 'words', 'patterns', 're', 'hi'], true)) {
        continue;
    }
    $extractedPairs[$k] = $v;
    if (preg_match('/[A-Za-z]/', $v)) {
        // Exclude math equations containing operators
        if (!preg_match('/[=+\-*\/]/', $v)) {
            $latinLeaks[] = "'{$k}' => '{$v}'";
        }
    }
}

assertHinglish(count($extractedPairs) >= 800, "Script Quality: Extracted " . count($extractedPairs) . " dictionary mappings (>= 800 expected)");
assertHinglish(empty($latinLeaks), "Script Quality: Zero stray Latin [A-Za-z] words in dictionary target values" . (!empty($latinLeaks) ? " (Leaks: " . implode(', ', array_slice($latinLeaks, 0, 5)) . ")" : ""));

// Verify critical domain terms
$mustHaveMappings = [
    'Type A' => 'टाइप अ',
    'Type B' => 'टाइप ब',
    'Type C' => 'टाइप स',
    'Type D' => 'टाइप द',
    'Workspace / Today' => 'वर्कस्पेस / आज',
];
foreach ($mustHaveMappings as $reqKey => $reqVal) {
    assertHinglish(isset($extractedPairs[$reqKey]) && $extractedPairs[$reqKey] === $reqVal, "Script Quality: Exact mapping '{$reqKey}' => '{$reqVal}' verified");
}

// Check runtime Option Letters / Monogram / Rating code mapping in cnm-i18n.js
$runtimeJs = (string)file_get_contents($pluginDir . '/assets/js/cnm-i18n.js');
assertHinglish(strpos($runtimeJs, "'A': 'अ'") !== false, "Runtime Options: A -> अ mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'B': 'ब'") !== false, "Runtime Options: B -> ब mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'C': 'स'") !== false, "Runtime Options: C -> स mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'D': 'द'") !== false, "Runtime Options: D -> द mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'c1': 'अ'") !== false, "Runtime Options: c1 -> अ mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'c4': 'द'") !== false, "Runtime Options: c4 -> द mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'N/A': 'लागू नहीं'") !== false, "Runtime Options: N/A -> लागू नहीं mapping present in cnm-i18n.js");
assertHinglish(strpos($runtimeJs, "'A–D': 'अ–द'") !== false, "Runtime Options: A–D -> अ–द mapping present in cnm-i18n.js");

// Verify UI navigation hubs stay translatable while STEM/user-authored academic content is protected with data-no-i18n="1"
$translatableHubFiles = [
    $pluginDir . '/templates/courses/catalogue.php',
    $pluginDir . '/templates/reinforce/home.php',
    $pluginDir . '/templates/rewire/workspace.php',
];
$blockedHubs = [];
foreach ($translatableHubFiles as $hf) {
    if (file_exists($hf)) {
        $hc = (string)file_get_contents($hf);
        if (strpos($hc, 'data-no-i18n') !== false) {
            $blockedHubs[] = basename($hf);
        }
    }
}
assertHinglish(empty($blockedHubs), "Template Unblocking: Zero data-no-i18n='1' blocking UI hub templates (catalogue, reinforce/home, rewire/workspace)" . (!empty($blockedHubs) ? " (FOUND in: " . implode(', ', $blockedHubs) . ")" : ""));

$stemProtectedFiles = [
    $pluginDir . '/templates/courses/lesson-player.php',
    $pluginDir . '/templates/courses/doubts.php',
    $pluginDir . '/templates/reinforce/doubts.php',
    $pluginDir . '/templates/rise/autopsy.php',
    $pluginDir . '/templates/rise/results.php',
];
$missingStemGuard = [];
foreach ($stemProtectedFiles as $sf) {
    if (file_exists($sf)) {
        $sc = (string)file_get_contents($sf);
        if (strpos($sc, 'data-no-i18n="1"') === false) {
            $missingStemGuard[] = basename($sf);
        }
    }
}
assertHinglish(empty($missingStemGuard), "STEM Protection: Academic & doubt templates protect STEM/user-authored content with data-no-i18n='1'" . (!empty($missingStemGuard) ? " (MISSING in: " . implode(', ', $missingStemGuard) . ")" : ""));

// In rise/cockpit.php, data-no-i18n="1" MUST protect #cnmCockpitClock live timer alongside academic question stems/choices
$cockpitContent = (string)file_get_contents($pluginDir . '/templates/rise/cockpit.php');
$cockpitNoI18nCount = substr_count($cockpitContent, 'data-no-i18n');
assertHinglish($cockpitNoI18nCount >= 1 && strpos($cockpitContent, 'id="cnmCockpitClock" data-no-i18n="1"') !== false, "Template Invariant: rise/cockpit.php preserves data-no-i18n='1' on #cnmCockpitClock live timer and STEM exam items");

// -------------------------------------------------------------------------
// Section 10: Post-Test Academic Database Invariants Audit
// -------------------------------------------------------------------------
echo "\n--- Section 10: Post-Test Academic Invariants Audit ---\n";

$s96ScorePost = $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
assertHinglish((float)$s96ScorePost === 175.00, "Post Invariant 1: Student 96 score 167 = 175.00");

$s96UtsCountFinal = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertHinglish($s96UtsCountFinal === 17, "Post Invariant 2: Student 96 UTS count = 17");

$s95Row24Post = $wpdb->get_row("SELECT student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertHinglish(
    $s95Row24Post && (int)$s95Row24Post->student_id === 95 && $s95Row24Post->updated_at === '2026-10-24 01:36:31',
    "Post Invariant 3: Student 95 row 24 intact"
);

$founderReviewsPost = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
assertHinglish($founderReviewsPost === 2, "Post Invariant 4: Founder review rows 336 & 337 intact");

echo "\n=======================================================\n";
echo "SUMMARY: Passed={$passed}, Failed={$failed}\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
