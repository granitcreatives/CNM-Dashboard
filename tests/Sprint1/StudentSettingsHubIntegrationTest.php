<?php
declare(strict_types=1);

/**
 * tests/Sprint1/StudentSettingsHubIntegrationTest.php
 *
 * Automated Integration Test Suite for Student Dashboard Settings Hub & End-to-End Preferences:
 * 1. Pre- & post-test database invariants (Student 96 score, UTS=17, Student 95 row 24, founder reviews).
 * 2. Helper functions (cnm_get_default_student_preferences, cnm_get_student_preferences, cnm_get_student_html_attrs, cnm_get_student_prefs_client_payload, cnm_get_student_settings_view_data).
 * 3. RBAC, Security & Observer Isolation (401 guest, 403 nonce, 403 cross-student, observer session-only scope).
 * 4. Strict Admission Lock on both /student/settings and /pulse/dream-target (target_exam, target_year, academic_class are immutable by student).
 * 5. All 6 Settings Categories End-to-End persistence to wp_usermeta ONLY.
 * 6. Weekly availability & MVD floor bridges.
 * 7. Password update validation, session revocation, and reset-to-defaults.
 * 8. ZERO writes to wp_cnm_universal_tool_states (UTS count remains strictly 17).
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\StudentSettingsController;
use CNM\Dashboard\App\Services\StudentSettingsService;
use CNM\Dashboard\App\Services\Intelligence\StudentPulseService;

global $wpdb;

$passed = 0;
$failed = 0;

function assertSettings(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "=== CNM Student Dashboard Settings Hub Integration Suite ===\n\n";

// -------------------------------------------------------------------------
// Section 1: Pre-Test Academic Database Invariants Audit
// -------------------------------------------------------------------------
echo "--- Section 1: Pre-Test Academic Invariants Audit ---\n";

$s96Score = $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
assertSettings((float)$s96Score === 175.00, "Invariant 1: Student 96 score 167 = 175.00 (got: {$s96Score})");

$s96UtsCountPre = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertSettings($s96UtsCountPre === 17, "Invariant 2: Student 96 UTS count = 17 (got: {$s96UtsCountPre})");

$s95Row24 = $wpdb->get_row("SELECT student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertSettings(
    $s95Row24 && (int)$s95Row24->student_id === 95 && $s95Row24->updated_at === '2026-10-24 01:36:31',
    "Invariant 3: Student 95 row 24 intact (student_id: " . ($s95Row24->student_id ?? 'null') . ", updated_at: " . ($s95Row24->updated_at ?? 'null') . ")"
);

$founderReviews = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
assertSettings($founderReviews === 2, "Invariant 4: Founder review rows 336 & 337 intact (count: {$founderReviews})");

// -------------------------------------------------------------------------
// Section 2: Helper Functions Verification
// -------------------------------------------------------------------------
echo "\n--- Section 2: Helper Functions Verification ---\n";

assertSettings(function_exists('cnm_get_default_student_preferences'), "Helper: cnm_get_default_student_preferences exists");
assertSettings(function_exists('cnm_get_student_preferences'), "Helper: cnm_get_student_preferences exists");
assertSettings(function_exists('cnm_get_student_html_attrs'), "Helper: cnm_get_student_html_attrs exists");
assertSettings(function_exists('cnm_get_student_prefs_client_payload'), "Helper: cnm_get_student_prefs_client_payload exists");
assertSettings(function_exists('cnm_get_student_settings_view_data'), "Helper: cnm_get_student_settings_view_data exists");

$defaults = cnm_get_default_student_preferences();
assertSettings(isset($defaults['appearance'], $defaults['study_rhythm'], $defaults['tools'], $defaults['notifications']), "Defaults: All 4 major preference categories exist");
assertSettings($defaults['appearance']['theme'] === 'dark', "Defaults: Default theme is 'dark'");
assertSettings($defaults['appearance']['lang'] === 'en', "Defaults: Default lang is 'en'");
assertSettings($defaults['study_rhythm']['vibe_mode'] === 'flow', "Defaults: Default vibe_mode is 'flow'");
assertSettings($defaults['tools']['playback_speed'] === 1.0, "Defaults: Default playback_speed is 1.0");

// HTML attrs
$htmlAttrs = cnm_get_student_html_attrs(96);
assertSettings(strpos($htmlAttrs, 'data-cnm-theme="dark"') !== false, "HTML Attrs: data-cnm-theme rendered");
assertSettings(strpos($htmlAttrs, 'data-cnm-font-scale="md"') !== false, "HTML Attrs: data-cnm-font-scale rendered");
assertSettings(strpos($htmlAttrs, 'data-cnm-density="comfortable"') !== false, "HTML Attrs: data-cnm-density rendered");

// Client payload
$payload = cnm_get_student_prefs_client_payload(96);
assertSettings(isset($payload['prefs'], $payload['restBase'], $payload['nonce']), "Payload: All client envelope keys present");

// -------------------------------------------------------------------------
// Section 3: Setup Disposable Test Student Account
// -------------------------------------------------------------------------
echo "\n--- Section 3: Setup Disposable Test Account ---\n";

$testUsername = 'test_settings_stu_' . wp_generate_password(6, false);
$testEmail    = $testUsername . '@cnm-test.local';
$initialPass  = 'SecureP@ssw0rd123!';
$disposableStudentId = wp_create_user($testUsername, $initialPass, $testEmail);
assertSettings($disposableStudentId > 0 && !is_wp_error($disposableStudentId), "Setup: Created disposable test student (ID: {$disposableStudentId})");

// Seed admission data (simulating completed admission)
update_user_meta($disposableStudentId, 'cnm_target_exam', 'JEE');
update_user_meta($disposableStudentId, 'cnm_target_year', '2027');
update_user_meta($disposableStudentId, 'cnm_academic_class', 'Class 11');

// -------------------------------------------------------------------------
// Section 4: RBAC & Security Validation
// -------------------------------------------------------------------------
echo "\n--- Section 4: RBAC & Security Validation ---\n";

$ctl = new StudentSettingsController();
$validNonce = wp_create_nonce('wp_rest');

// 4.1 Guest call -> 401
wp_set_current_user(0);
$guestReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$guestReq->set_header('x_wp_nonce', $validNonce);
$res401 = $ctl->updateSettings($guestReq);
assertSettings(is_wp_error($res401) && $res401->get_error_data()['status'] === 401, "RBAC: Guest request returns HTTP 401");

// 4.2 Missing nonce -> 403
wp_set_current_user($disposableStudentId);
$noNonceReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$res403 = $ctl->updateSettings($noNonceReq);
assertSettings(is_wp_error($res403) && $res403->get_error_data()['status'] === 403, "RBAC: Missing nonce returns HTTP 403");

// 4.3 Cross-student tampering without permission -> 403
wp_set_current_user($disposableStudentId);
$tamperReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$tamperReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$tamperReq->set_param('student_id', 96); // attempting to write to Student 96
$resTamper = $ctl->updateSettings($tamperReq);
assertSettings(is_wp_error($resTamper) && $resTamper->get_error_data()['status'] === 403, "Security: Cross-student write returns HTTP 403");

// 4.4 Unrelated student GET returns 403 (SEC-SET-01 IDOR fix)
wp_set_current_user(95);
$unrelatedGetReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/settings');
$unrelatedGetReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$unrelatedGetReq->set_param('student_id', 96);
$resUnrelatedGet = $ctl->getSettings($unrelatedGetReq);
assertSettings(is_wp_error($resUnrelatedGet) && $resUnrelatedGet->get_error_data()['status'] === 403, "Security: Unrelated student GET returns HTTP 403");

// 4.5 Non-admin cookie switch bypass attempt returns 403 (SEC-SET-01 cookie bypass fix)
$_COOKIE['cnm_admin_switched_student_id'] = '96';
$cookieBypassReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$cookieBypassReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$cookieBypassReq->set_param('student_id', 96);
$cookieBypassReq->set_param('appearance', ['theme' => 'light']);
$resCookieBypass = $ctl->updateSettings($cookieBypassReq);
assertSettings(is_wp_error($resCookieBypass) && $resCookieBypass->get_error_data()['status'] === 403, "Security: Non-admin cookie switch bypass attempt returns HTTP 403");

// 4.6 Non-admin cookie switch bypass on revokeMentorShare returns 403
$cookieRevokeReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings/mentor-share/revoke');
$cookieRevokeReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$cookieRevokeReq->set_param('student_id', 96);
$cookieRevokeReq->set_param('share_id', 'snap_123');
$resCookieRevoke = $ctl->revokeMentorShare($cookieRevokeReq);
assertSettings(is_wp_error($resCookieRevoke) && $resCookieRevoke->get_error_data()['status'] === 403, "Security: Non-admin cookie switch bypass on revokeMentorShare returns HTTP 403");
unset($_COOKIE['cnm_admin_switched_student_id']);

// 4.7 Observer mode: Authorized parent GET is permitted with is_read_only = true, POST mutations return 403
$parentUserId = wp_create_user('test_parent_' . time(), 'ParentPass!123', 'parent_' . time() . '@example.com');
$parentUser = get_userdata($parentUserId);
if ($parentUser) {
    $parentUser->set_role('cnm_parent');
}
global $wpdb;
$mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
$wpdb->insert($mapTable, [
    'parent_id'  => $parentUserId,
    'student_id' => $disposableStudentId,
    'created_at' => current_time('mysql'),
]);

wp_set_current_user($parentUserId);
$obsGetReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/settings');
$obsGetReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$obsGetReq->set_param('student_id', $disposableStudentId);
$resObsGet = $ctl->getSettings($obsGetReq);
assertSettings(!is_wp_error($resObsGet) && $resObsGet->get_status() === 200, "Observer: Linked parent GET returns HTTP 200");
$obsData = $resObsGet->get_data();
assertSettings(!empty($obsData['data']['is_read_only']), "Observer: Read-only flag is true for observer viewing student");
assertSettings($obsData['data']['user_email'] === '', "Observer: user_email is redacted for observer");
assertSettings($obsData['data']['mentor_shares'] === [], "Observer: mentor_shares is empty for observer");

$obsPostReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$obsPostReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$obsPostReq->set_param('student_id', $disposableStudentId);
$obsPostReq->set_param('appearance', ['theme' => 'light']);
$origMeta = get_user_meta($disposableStudentId, 'cnm_student_preferences', true);

$resObsPost = $ctl->updateSettings($obsPostReq);
assertSettings(is_wp_error($resObsPost) && $resObsPost->get_error_data()['status'] === 403, "Observer Security: Observer POST mutation blocked with HTTP 403");
$afterMeta = get_user_meta($disposableStudentId, 'cnm_student_preferences', true);
assertSettings($origMeta === $afterMeta, "Observer Security: Target student usermeta untouched by observer call");

// Cleanup parent mapping & account
$wpdb->delete($mapTable, ['parent_id' => $parentUserId, 'student_id' => $disposableStudentId]);
wp_delete_user($parentUserId);

// -------------------------------------------------------------------------
// Section 5: Strict Admission Lock Audit
// -------------------------------------------------------------------------
echo "\n--- Section 5: Strict Admission Lock Audit ---\n";

wp_set_current_user($disposableStudentId);

// 5.1 Student attempt to mutate admission fields via /student/settings
$lockReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$lockReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$lockReq->set_param('target_exam', 'NEET');
$lockReq->set_param('exam_type', 'NEET');
$lockReq->set_param('target_year', 2030);
$lockReq->set_param('academic_class', 'Dropper');
$lockReq->set_param('display_name', 'Student Champion');

$resLock = $ctl->updateSettings($lockReq);
assertSettings(!is_wp_error($resLock) && $resLock->get_status() === 200, "Admission Lock: updateSettings returns HTTP 200");

// Verify admission fields remained completely untouched
assertSettings(get_user_meta($disposableStudentId, 'cnm_target_exam', true) === 'JEE', "Admission Lock: cnm_target_exam remains 'JEE'");
assertSettings(get_user_meta($disposableStudentId, 'cnm_target_year', true) === '2027', "Admission Lock: cnm_target_year remains '2027'");
assertSettings(get_user_meta($disposableStudentId, 'cnm_academic_class', true) === 'Class 11', "Admission Lock: cnm_academic_class remains 'Class 11'");

// Verify allowed display_name updated
$updatedUser = get_userdata($disposableStudentId);
assertSettings($updatedUser && $updatedUser->display_name === 'Student Champion', "Admission Lock: Allowed display_name updated to 'Student Champion'");

// 5.2 Student attempt to mutate admission via StudentPulseService::setDreamTarget
$pulseService = new StudentPulseService();
$dreamRes = $pulseService->setDreamTarget($disposableStudentId, [
    'exam_type'     => 'NEET',
    'target_year'   => 2031,
    'dream_college' => 'IIT Bombay (CSE)',
    'target_air'    => 42,
]);
assertSettings($dreamRes['exam_type'] === 'JEE', "Pulse Lock: exam_type remains locked to 'JEE'");
assertSettings((int)$dreamRes['target_year'] === 2027, "Pulse Lock: target_year remains locked to 2027");
assertSettings($dreamRes['dream_college'] === 'IIT Bombay (CSE)', "Pulse Goal: dream_college updated to 'IIT Bombay (CSE)'");
assertSettings((int)$dreamRes['target_air'] === 42, "Pulse Goal: target_air updated to 42");

// -------------------------------------------------------------------------
// Section 6: Comprehensive 6-Category Preferences & Bridges Audit
// -------------------------------------------------------------------------
echo "\n--- Section 6: Comprehensive 6-Category Preferences & Bridges Audit ---\n";

$updateReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$updateReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$updateReq->set_param('appearance', [
    'theme'           => 'light',
    'lang'            => 'hi',
    'font_scale'      => 'lg',
    'density'         => 'compact',
    'sidebar_default' => 'collapsed',
    'start_view'      => 'daily_missions',
    'reduced_motion'  => true,
]);
$updateReq->set_param('study_rhythm', [
    'vibe_mode'             => 'beast',
    'default_focus_minutes' => 90,
    'missions_focus_view'   => 'list',
    'batch_cap'             => 3,
]);
$updateReq->set_param('tools', [
    'playback_speed'          => 1.5,
    'auto_captions'           => true,
    'cinema_dimmer'           => true,
    'calm_timers'             => true,
    'rise_pre_exam_breathing' => true,
    'sound_chimes'            => false,
    'focus_soundscape'        => 'brown',
    'focus_volume'            => 75,
]);
$updateReq->set_param('notifications', [
    'inapp_weekly_review'  => false,
    'inapp_due_recall'     => false,
    'inapp_live_banner'    => false,
    'email_digests'        => false,
    'email_live_reminders' => false,
    'email_doubt_replies'  => false,
    'sponsor_alerts'       => false,
]);
$updateReq->set_param('weekly_availability', [
    'daily_hours' => [
        'mon' => 5.0,
        'tue' => 5.0,
        'wed' => 5.0,
        'thu' => 5.0,
        'fri' => 5.0,
        'sat' => 8.0,
        'sun' => 8.0,
    ]
]);
$updateReq->set_param('mvd_floor', [
    'mvd_hours'  => 3.0,
    'hero_hours' => 7.0,
]);
$updateReq->set_param('timezone', 'Asia/Kolkata');

$resUpdate = $ctl->updateSettings($updateReq);
assertSettings(!is_wp_error($resUpdate) && $resUpdate->get_status() === 200, "Preferences: Full update returns HTTP 200");

// Check persisted values in usermeta
$savedPrefs = cnm_get_student_preferences($disposableStudentId);
assertSettings($savedPrefs['appearance']['theme'] === 'light', "Persisted: Appearance theme is 'light'");
assertSettings($savedPrefs['appearance']['lang'] === 'hi', "Persisted: Appearance lang is 'hi'");
assertSettings(get_user_meta($disposableStudentId, 'cnm_ui_lang', true) === 'hi', "Persisted: Legacy cnm_ui_lang synced to 'hi'");
assertSettings($savedPrefs['appearance']['font_scale'] === 'lg', "Persisted: Appearance font_scale is 'lg'");
assertSettings($savedPrefs['appearance']['density'] === 'compact', "Persisted: Appearance density is 'compact'");
assertSettings($savedPrefs['appearance']['reduced_motion'] === true, "Persisted: Appearance reduced_motion is true");

assertSettings($savedPrefs['study_rhythm']['vibe_mode'] === 'beast', "Persisted: Study rhythm vibe_mode is 'beast'");
assertSettings(get_user_meta($disposableStudentId, 'cnm_daily_vibe_mode', true) === 'beast', "Persisted: Legacy cnm_daily_vibe_mode synced to 'beast'");
assertSettings($savedPrefs['study_rhythm']['default_focus_minutes'] === 90, "Persisted: Default focus minutes is 90");
assertSettings($savedPrefs['study_rhythm']['batch_cap'] === 3, "Persisted: Batch cap is 3");

assertSettings($savedPrefs['tools']['playback_speed'] === 1.5, "Persisted: Tools playback speed is 1.5");
assertSettings((float)get_user_meta($disposableStudentId, 'cnm_reconnect_playback_speed', true) === 1.5, "Persisted: Legacy cnm_reconnect_playback_speed synced to 1.5");
assertSettings($savedPrefs['tools']['auto_captions'] === true, "Persisted: Auto captions is true");
assertSettings($savedPrefs['tools']['calm_timers'] === true, "Persisted: Calm timers is true");
assertSettings($savedPrefs['tools']['sound_chimes'] === false, "Persisted: Sound chimes is false");
assertSettings((int)get_user_meta($disposableStudentId, 'cnm_dopamine_sound_fx', true) === 0, "Persisted: Legacy cnm_dopamine_sound_fx synced to 0");
assertSettings($savedPrefs['tools']['focus_soundscape'] === 'brown', "Persisted: Focus soundscape is 'brown'");
assertSettings($savedPrefs['tools']['focus_volume'] === 75, "Persisted: Focus volume is 75");

assertSettings($savedPrefs['notifications']['email_digests'] === false, "Persisted: Email digests is false");
assertSettings((int)get_user_meta($disposableStudentId, 'cnm_settings_email_digests', true) === 0, "Persisted: Legacy cnm_settings_email_digests synced to 0");
assertSettings($savedPrefs['notifications']['sponsor_alerts'] === false, "Persisted: Sponsor alerts is false");

// Check weekly availability and MVD bridges
$savedAvail = get_user_meta($disposableStudentId, 'cnm_weekly_availability_daily', true);
assertSettings(is_array($savedAvail) && (float)$savedAvail['mon'] === 5.0 && (float)$savedAvail['sat'] === 8.0, "Bridge: Weekly availability saved to usermeta");
assertSettings((float)get_user_meta($disposableStudentId, 'cnm_mvd_hours', true) === 3.0, "Bridge: MVD hours saved to usermeta");
assertSettings((float)get_user_meta($disposableStudentId, 'cnm_hero_hours', true) === 7.0, "Bridge: Hero hours saved to usermeta");

// Test top-level mvd_hours save (SEC-SET-03)
$topLevelMvdReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings');
$topLevelMvdReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$topLevelMvdReq->set_param('mvd_hours', 4.5);
$resTopMvd = $ctl->updateSettings($topLevelMvdReq);
assertSettings(!is_wp_error($resTopMvd) && $resTopMvd->get_status() === 200, "Bridge: Top-level mvd_hours update returns HTTP 200");
assertSettings((float)get_user_meta($disposableStudentId, 'cnm_mvd_hours', true) === 4.5, "Bridge: Top-level mvd_hours persisted to usermeta");

// HTML Attrs with updated preferences
$updatedHtmlAttrs = cnm_get_student_html_attrs($disposableStudentId);
assertSettings(strpos($updatedHtmlAttrs, 'data-cnm-theme="light"') !== false, "HTML Attrs: Live updated data-cnm-theme='light'");
assertSettings(strpos($updatedHtmlAttrs, 'data-cnm-lang="hi"') !== false, "HTML Attrs: Live updated data-cnm-lang='hi'");
assertSettings(strpos($updatedHtmlAttrs, 'data-cnm-font-scale="lg"') !== false, "HTML Attrs: Live updated data-cnm-font-scale='lg'");
assertSettings(strpos($updatedHtmlAttrs, 'data-cnm-density="compact"') !== false, "HTML Attrs: Live updated data-cnm-density='compact'");
assertSettings(strpos($updatedHtmlAttrs, 'data-cnm-motion="reduced"') !== false, "HTML Attrs: Live updated data-cnm-motion='reduced'");

// -------------------------------------------------------------------------
// Section 7: Password Change, Session Revocation & Reset Defaults
// -------------------------------------------------------------------------
echo "\n--- Section 7: Password Change, Session Revocation & Reset Defaults ---\n";

// 7.1 Password change validation
$badPassReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings/password');
$badPassReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$badPassReq->set_param('current_password', 'WrongPassword!');
$badPassReq->set_param('new_password', 'BrandNewP@ss123');
$resBadPass = $ctl->updatePassword($badPassReq);
assertSettings(is_wp_error($resBadPass) && $resBadPass->get_error_data()['status'] === 422, "Password: Incorrect current password returns HTTP 422");

$shortPassReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings/password');
$shortPassReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$shortPassReq->set_param('current_password', $initialPass);
$shortPassReq->set_param('new_password', 'short');
$resShort = $ctl->updatePassword($shortPassReq);
assertSettings(is_wp_error($resShort) && $resShort->get_error_data()['status'] === 422, "Password: Password under 8 chars returns HTTP 422");

$goodPassReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings/password');
$goodPassReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$goodPassReq->set_param('current_password', $initialPass);
$goodPassReq->set_param('new_password', 'BrandNewValidP@ss123');
$resGoodPass = $ctl->updatePassword($goodPassReq);
assertSettings(!is_wp_error($resGoodPass) && $resGoodPass->get_status() === 200, "Password: Valid password update returns HTTP 200");

// Verify password actually updated
$verifiedUser = get_userdata($disposableStudentId);
assertSettings(wp_check_password('BrandNewValidP@ss123', $verifiedUser->user_pass, $disposableStudentId), "Password: New password verified against WordPress hash");

// 7.2 Session revocation
$sessionReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings/sessions/revoke-others');
$sessionReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$resSession = $ctl->revokeOtherSessions($sessionReq);
assertSettings(!is_wp_error($resSession) && $resSession->get_status() === 200, "Session: Revoke other sessions returns HTTP 200");

// 7.3 Reset to defaults
$resetReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/student/settings/reset');
$resetReq->set_header('x_wp_nonce', wp_create_nonce('wp_rest'));
$resReset = $ctl->resetDefaults($resetReq);
assertSettings(!is_wp_error($resReset) && $resReset->get_status() === 200, "Reset: Reset to defaults returns HTTP 200");

$resetPrefs = cnm_get_student_preferences($disposableStudentId);
assertSettings($resetPrefs['appearance']['theme'] === 'dark', "Reset: Theme restored to 'dark'");
assertSettings($resetPrefs['appearance']['lang'] === 'en', "Reset: Lang restored to 'en'");
assertSettings($resetPrefs['study_rhythm']['vibe_mode'] === 'flow', "Reset: Vibe mode restored to 'flow'");
assertSettings($resetPrefs['tools']['playback_speed'] === 1.0, "Reset: Playback speed restored to 1.0");

// -------------------------------------------------------------------------
// Section 8: Cleanup Disposable Test Account
// -------------------------------------------------------------------------
echo "\n--- Section 8: Cleanup Disposable Test Account ---\n";

wp_delete_user($disposableStudentId);
assertSettings(!get_userdata($disposableStudentId), "Cleanup: Disposable test student completely removed");

// -------------------------------------------------------------------------
// Section 9: Post-Test Academic Database Invariants Audit
// -------------------------------------------------------------------------
echo "\n--- Section 9: Post-Test Academic Invariants Audit ---\n";

$s96ScorePost = $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
assertSettings((float)$s96ScorePost === 175.00, "Post Invariant 1: Student 96 score 167 = 175.00");

$s96UtsCountFinal = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
assertSettings($s96UtsCountFinal === 17, "Post Invariant 2: Student 96 UTS count is STRICTLY 17 (got: {$s96UtsCountFinal}, zero writes to universal_tool_states)");

$s95Row24Post = $wpdb->get_row("SELECT student_id, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
assertSettings(
    $s95Row24Post && (int)$s95Row24Post->student_id === 95 && $s95Row24Post->updated_at === '2026-10-24 01:36:31',
    "Post Invariant 3: Student 95 row 24 intact"
);

$founderReviewsPost = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");
assertSettings($founderReviewsPost === 2, "Post Invariant 4: Founder review rows 336 & 337 intact");

echo "\n=======================================================\n";
echo "SETTINGS HUB SUMMARY: Passed={$passed}, Failed={$failed}\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
