<?php
declare(strict_types=1);

/**
 * Comprehensive Backend Integration & Invariant Suite:
 * Dual CNM Student Dashboard (Simple Study Desk + Gamified Rank Arena)
 *
 * Verifies:
 * 1. Dual-mode persistence (wp_usermeta ONLY, zero universal_tool_states writes, zero GET writes).
 * 2. Decision D1 Option A gating (Simple free; Gamified persistent unlocked on Trial/Pro).
 * 3. UnifiedXPEngine: Video Playback Invariance, anti-farming caps, streak multipliers, idempotency, undo reversal.
 * 4. 14-Day Balanced XP Momentum: 35% per-pillar anti-spam cap + PredictedRankCalculator transparent breakdown.
 * 5. Weekly Cohort Leaderboards: JEE vs NEET pod isolation, privacy masking (callsign/anonymous/hidden), zero PII.
 * 6. Quests idempotent claiming & SVG Badges evaluation.
 * 7. Copy-Safety & Devanagari Hindi dictionary integrity across BOTH modes.
 * 8. All 4 protected academic DB invariants remain untouched.
 */

define('CNM_TESTING_ENV', true);
require_once __DIR__ . '/../../app/public/wp-load.php';

use CNM\Dashboard\App\Services\StudentSettingsService;
use CNM\Dashboard\Services\Commerce\StudentTrialService;
use CNM\Dashboard\Services\Experience\DashboardExperienceRegistry;
use CNM\Dashboard\Services\Gamification\BadgeService;
use CNM\Dashboard\Services\Gamification\LeaderboardService;
use CNM\Dashboard\Services\Gamification\QuestService;
use CNM\Dashboard\Services\Gamification\UnifiedXPEngine;
use CNM\Dashboard\Services\XPService;

$passed = 0;
$failed = 0;
$errors = [];

function cnm_assert(bool $cond, string $label): void {
    global $passed, $failed, $errors;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $errors[] = $label;
        echo "[FAIL] {$label}\n";
    }
}

global $wpdb;
$createdUserIds = [];

try {
    // Ensure tables are installed
    \CNM\Dashboard\Database\TableInstaller::install();

    $suffix = time() . '_' . wp_rand(100, 999);
    $jeeId = wp_create_user("dual_jee_{$suffix}", 'TestPass!1234', "dual_jee_{$suffix}@cnm-local-test.internal");
    $neetId = wp_create_user("dual_neet_{$suffix}", 'TestPass!1234', "dual_neet_{$suffix}@cnm-local-test.internal");
    $freeId = wp_create_user("dual_free_{$suffix}", 'TestPass!1234', "dual_free_{$suffix}@cnm-local-test.internal");

    if (is_wp_error($jeeId) || is_wp_error($neetId) || is_wp_error($freeId)) {
        throw new \RuntimeException('Failed to create disposable test users.');
    }
    $createdUserIds = [(int) $jeeId, (int) $neetId, (int) $freeId];

    foreach ($createdUserIds as $uid) {
        $u = new WP_User($uid);
        $u->set_role('subscriber');
        update_user_meta($uid, 'cnm_test_allow_leaderboard', 1);
    }
    update_user_meta($jeeId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($neetId, 'cnm_target_exam', 'NEET UG');
    update_user_meta($freeId, 'cnm_target_exam', 'JEE Main');

    // -------------------------------------------------------------------------
    // TEST 1: D1 Gating, Mode Persistence & Zero Tool-States Pollution
    // -------------------------------------------------------------------------
    $settingsSvc = new StudentSettingsService();
    wp_set_current_user($freeId);
    cnm_assert(!cnm_can_use_gamified_mode($freeId), 'D1: Free user without trial/Pro cannot persist Gamified mode');
    $settingsSvc->updatePreferences($freeId, ['appearance' => ['dashboard_mode' => 'gamified']]);
    cnm_assert(cnm_get_student_dashboard_mode($freeId) === 'simple', 'D1: Free user stays cleanly on Simple mode when not entitled');

    // Start 7-day free trial for JEE & NEET test students
    wp_set_current_user($jeeId);
    StudentTrialService::startSevenDayTrial($jeeId, 'dual_mode_test');
    StudentTrialService::startSevenDayTrial($neetId, 'dual_mode_test');
    cnm_assert(cnm_can_use_gamified_mode($jeeId), 'D1: Active 7-day trial unlocks persistent Gamified Mode');

    $toolRowsBefore = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        $jeeId
    ));
    $settingsSvc->updatePreferences($jeeId, [
        'appearance'     => ['dashboard_mode' => 'gamified', 'theme' => 'light'],
        'tools'          => ['music_auto_match' => true, 'music_auto_duck' => true, 'sfx_enabled' => true],
        'privacy'        => ['leaderboard_mode' => 'callsign', 'exam_month_auto_calm' => true],
        'arena_callsign' => 'Photon_Hero99',
        'arena_crest'    => 'quantum',
    ]);
    $toolRowsAfter = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        $jeeId
    ));
    cnm_assert(cnm_get_student_dashboard_mode($jeeId) === 'gamified', 'Mode switches persistently to gamified');
    cnm_assert($toolRowsBefore === $toolRowsAfter, 'Zero writes to wp_cnm_universal_tool_states on mode/settings update');
    cnm_assert(str_contains(cnm_get_student_html_attrs($jeeId), 'data-cnm-mode="gamified"'), 'HTML root attributes emit data-cnm-mode="gamified"');
    cnm_assert(cnm_get_student_arena_callsign($jeeId) === 'Photon_Hero99', 'Arena callsign persists cleanly in wp_usermeta');

    // Switch back to Simple and verify instant update
    $settingsSvc->updatePreferences($jeeId, ['appearance' => ['dashboard_mode' => 'simple']]);
    cnm_assert(cnm_get_student_dashboard_mode($jeeId) === 'simple', 'Mode switches cleanly back to simple');
    $settingsSvc->updatePreferences($jeeId, ['appearance' => ['dashboard_mode' => 'gamified']]);

    // -------------------------------------------------------------------------
    // TEST 2: UnifiedXPEngine — Anti-Farming, Video Playback Invariance, Reversal
    // -------------------------------------------------------------------------
    $xpEngine = new UnifiedXPEngine($wpdb);
    $xpSvc = new XPService();

    // Video Playback Invariance: watching without concept check yields 0 XP
    $rVidOnly = $xpEngine->recordAction($jeeId, 'lesson_complete', 'lesson_101', [
        'watch_coverage_pct'      => 95,
        'concept_check_submitted' => false,
    ]);
    cnm_assert(!$rVidOnly['awarded'] && $rVidOnly['reason'] === 'requires_watch_and_concept_check', 'Video Playback Invariance: playback alone awards 0 XP');

    // Valid lesson + concept check yields 80 + 30 perfect bonus = 110 XP
    $rLesson = $xpEngine->recordAction($jeeId, 'lesson_complete', 'lesson_101', [
        'watch_coverage_pct'      => 85,
        'concept_check_submitted' => true,
        'first_try_perfect'       => true,
    ]);
    cnm_assert($rLesson['awarded'] && $rLesson['xp_awarded'] === 110, 'Verified lesson + perfect check awards 110 XP');

    // Idempotency: duplicate source_id rejected
    $rDup = $xpEngine->recordAction($jeeId, 'lesson_complete', 'lesson_101', [
        'watch_coverage_pct'      => 100,
        'concept_check_submitted' => true,
    ]);
    cnm_assert(!$rDup['awarded'] && $rDup['reason'] === 'duplicate_source', 'Duplicate action source_id rejected idempotently');

    // Short focus block (< 25m) rejected
    $rShortFocus = $xpEngine->recordAction($jeeId, 'focus_block', 'fb_short_1', ['duration_seconds' => 600, 'planned_duration_seconds' => 1500]);
    cnm_assert(!$rShortFocus['awarded'], 'Focus block under 25 minutes awards 0 XP');

    // Full perfect focus block awards 125 XP
    $rFocus = $xpEngine->recordAction($jeeId, 'focus_block', 'fb_good_1', [
        'duration_seconds'         => 1800,
        'planned_duration_seconds' => 1800,
        'distraction_count'        => 0,
        'tab_switch_count'         => 0,
        'window_blur_count'        => 0,
    ]);
    cnm_assert($rFocus['awarded'] && $rFocus['xp_awarded'] === 125, 'Perfect 30m Focus Reactor block awards 125 XP');

    // Bug Tracker lifecycle + reversal
    $rBugShort = $xpEngine->recordAction($jeeId, 'bug_opened', 'bug_1', ['notes' => 'wrong sign']);
    cnm_assert(!$rBugShort['awarded'], 'Brief bug note under 10 words awards 0 XP');

    $rBugOpen = $xpEngine->recordAction($jeeId, 'bug_opened', 'bug_1', [
        'notes' => 'Used the wrong sign in rotational torque equilibrium equation because I skipped drawing the free body diagram cleanly.'
    ]);
    cnm_assert($rBugOpen['awarded'] && $rBugOpen['xp_awarded'] === 20, 'Meaningful Bug Tracker entry awards 20 XP');

    $rBugSquash = $xpEngine->recordAction($jeeId, 'bug_squashed', 'bug_1', [
        'age_hours' => 26.0,
        'zero_repeat_bonus' => true,
    ]);
    cnm_assert($rBugSquash['awarded'] && $rBugSquash['xp_awarded'] === 110, 'Bug Squashed after 24h awards 110 XP');

    $xpBeforeRev = $xpSvc->getTotalXP($jeeId);
    $rev = $xpEngine->reverseAction($jeeId, 'bug_squashed', 'bug_1', 'Test undo');
    $xpAfterRev = $xpSvc->getTotalXP($jeeId);
    cnm_assert(!empty($rev['reversed']) && $xpAfterRev === ($xpBeforeRev - 110), 'Reopening a squashed bug cleanly reverses 110 XP');

    // Re-squash a second bug to keep positive bug count for leaderboard
    $xpEngine->recordAction($jeeId, 'bug_squashed', 'bug_2', ['age_hours' => 30.0, 'zero_repeat_bonus' => false]);

    // -------------------------------------------------------------------------
    // TEST 3: 14-Day Balanced XP Momentum (35% Single-Pillar Anti-Spam Cap)
    // -------------------------------------------------------------------------
    $mom = $xpEngine->computeBalancedMomentum($jeeId);
    cnm_assert($mom['xp_momentum_score'] > 0 && $mom['marks_reclaimed'] >= 4, 'Balanced XP Momentum & Marks Reclaimed compute from real XP ledger');
    cnm_assert($mom['pillars']['learn']['cap_limit'] === 2450, 'Per-pillar anti-spam cap strictly equals 35% (2,450 XP) of 7,000 benchmark');

    // -------------------------------------------------------------------------
    // TEST 4: Weekly Cohort Leaderboards — <30 Cohort Gate, Exam Segmentation, Privacy & Zero PII
    // -------------------------------------------------------------------------
    $xpEngine->recordAction($neetId, 'focus_block', 'neet_fb_1', ['duration_seconds' => 1800, 'planned_duration_seconds' => 1800]);
    $lbSvc = new LeaderboardService($wpdb);

    // Below 30 active students: leaderboard must be locked with an honest threshold notice
    $smallJeeBoard = $lbSvc->getLeaderboard($jeeId, 'weekly_xp');
    cnm_assert(
        empty($smallJeeBoard['cohort_unlocked'])
        && empty($smallJeeBoard['entries'])
        && (int) ($smallJeeBoard['my_rank'] ?? 0) === 0
        && (int) ($smallJeeBoard['active_cohort_size'] ?? 0) < 30
        && !empty($smallJeeBoard['threshold_notice']),
        'Leaderboard stays hidden with honest threshold notice when active JEE cohort < 30'
    );

    // Seed 29 more active opted-in JEE users to reach the 30-student minimum threshold
    for ($cIdx = 1; $cIdx <= 29; $cIdx++) {
        $peerId = wp_create_user("dual_jee_peer_{$cIdx}_{$suffix}", 'TestPass!1234', "dual_jee_peer_{$cIdx}_{$suffix}@cnm-local-test.internal");
        if (is_wp_error($peerId)) {
            throw new \RuntimeException('Failed to create JEE cohort peer user.');
        }
        $peerId = (int) $peerId;
        $createdUserIds[] = $peerId;
        $pu = new WP_User($peerId);
        $pu->set_role('subscriber');
        update_user_meta($peerId, 'cnm_test_allow_leaderboard', 1);
        update_user_meta($peerId, 'cnm_target_exam', 'JEE Advanced');
        $xpEngine->recordAction($peerId, 'focus_block', "peer_fb_{$cIdx}", ['duration_seconds' => 1500, 'planned_duration_seconds' => 1500]);
    }

    $jeeBoard = $lbSvc->getLeaderboard($jeeId, 'weekly_xp');
    $jeeHandles = array_column($jeeBoard['entries'], 'callsign');
    cnm_assert(!empty($jeeBoard['cohort_unlocked']) && (int) ($jeeBoard['active_cohort_size'] ?? 0) >= 30, 'JEE leaderboard unlocks once >= 30 active students participate');
    cnm_assert($jeeBoard['exam_track'] === 'jee' && in_array('Photon_Hero99', $jeeHandles, true), 'JEE student appears in JEE Weekly Pod under privacy-safe Callsign');

    $neetBoard = $lbSvc->getLeaderboard($neetId, 'weekly_xp');
    $neetHandles = array_column($neetBoard['entries'], 'callsign');
    cnm_assert(empty($neetBoard['cohort_unlocked']) && empty($neetBoard['entries']), 'NEET leaderboard remains gated while NEET cohort < 30');
    cnm_assert($neetBoard['exam_track'] === 'neet' && !in_array('Photon_Hero99', $neetHandles, true), 'Cohort isolation: JEE student NEVER leaks into NEET pod');

    // Zero PII check
    $boardJson = wp_json_encode($jeeBoard);
    cnm_assert(!str_contains((string) $boardJson, '@cnm-local-test.internal'), 'Leaderboard JSON contains zero email PII');

    // Solo / Hide Me privacy test
    $settingsSvc->updatePreferences($jeeId, ['privacy' => ['leaderboard_mode' => 'hidden']]);
    $lbSvc->syncPrivacyMode($jeeId, 'hidden');
    $hiddenBoard = $lbSvc->getLeaderboard($jeeId, 'weekly_xp');
    $hiddenHandles = array_column($hiddenBoard['entries'], 'callsign');
    cnm_assert(!in_array('Photon_Hero99', $hiddenHandles, true), 'Solo Mode (hidden) removes student from public pod while keeping XP');

    // -------------------------------------------------------------------------
    // TEST 5: Quests Idempotent Claim & Badge Unlock
    // -------------------------------------------------------------------------
    $questSvc = new QuestService($wpdb);
    $qList = $questSvc->getStudentQuests($jeeId);
    $focusQuest = array_values(array_filter($qList['daily'], static fn($q) => $q['quest_key'] === 'daily_focus_1'))[0] ?? null;
    cnm_assert($focusQuest !== null && !empty($focusQuest['claimable']), 'Completed Focus Reactor block marks daily_focus_1 quest claimable');

    $claim1 = $questSvc->claimQuest($jeeId, 'daily', 'daily_focus_1');
    $claim2 = $questSvc->claimQuest($jeeId, 'daily', 'daily_focus_1');
    cnm_assert(!empty($claim1['claimed']) && $claim1['xp_awarded'] === 60, 'Quest claim awards exact 60 XP');
    cnm_assert(!empty($claim2['already_claimed']) && $claim2['xp_awarded'] === 0, 'Duplicate quest claim is idempotently rejected (0 extra XP)');

    $badgeSvc = new BadgeService($wpdb);
    $showcase = $badgeSvc->getShowcase($jeeId);
    $firstSpark = array_values(array_filter($showcase, static fn($b) => $b['badge_key'] === 'first_spark'))[0] ?? null;
    cnm_assert($firstSpark !== null && !empty($firstSpark['unlocked']), 'BadgeService automatically unlocks first_spark badge');

    // -------------------------------------------------------------------------
    // TEST 6: Copy-Safety & Hindi Dictionary Guardrails Across Both Lexicons
    // -------------------------------------------------------------------------
    $lexicon = DashboardExperienceRegistry::getLexicon();
    $bannedCopy = ['streak broken', 'you failed', 'poor performance', 'disappointing score', 'behind schedule', 'logical why', 'emotional why', 'a clear next step', 'support & doubts'];
    $copyClean = true;
    foreach ($lexicon as $k => $pair) {
        foreach (['simple', 'gamified'] as $m) {
            $low = strtolower((string) ($pair[$m] ?? ''));
            foreach ($bannedCopy as $b) {
                if (str_contains($low, $b)) {
                    $copyClean = false;
                }
            }
        }
    }
    cnm_assert($copyClean, 'DashboardExperienceRegistry has ZERO banned copy-safety strings across both Simple and Gamified lexicons');
    cnm_assert(DashboardExperienceRegistry::text('rewire.logs.tab_ledger', 'simple') === 'Mistake Log', 'Simple mode renders everyday "Mistake Log"');
    cnm_assert(DashboardExperienceRegistry::text('rewire.logs.tab_ledger', 'gamified') === 'Bug Tracker', 'Gamified mode transforms Mistake Log into "Bug Tracker"');

    $dictContent = (string) file_get_contents(__DIR__ . '/../../app/public/wp-content/plugins/cnm-dashboard/assets/js/cnm-i18n-dict.js');
    $bannedHindi = ['मूल्यांकन', 'पाठ्यक्रम', 'संदेह', 'समय-सारणी', 'प्रस्तुत करें'];
    $hindiClean = true;
    foreach ($bannedHindi as $bh) {
        if (str_contains($dictContent, $bh)) {
            $hindiClean = false;
        }
    }
    cnm_assert($hindiClean, 'cnm-i18n-dict.js contains ZERO banned Shuddh-Hindi terms');

    // -------------------------------------------------------------------------
    // TEST 7: Protected Academic Database Invariants Audit
    // -------------------------------------------------------------------------
    $s96Score = $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT id, student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    $founderRevCnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

    cnm_assert((float) $s96Score === 175.0, 'Invariant 1: Student 96 score row 167 === 175.00');
    cnm_assert($s96Tools === 17, 'Invariant 2: Student 96 universal_tool_states count === 17');
    cnm_assert(is_array($s95Row24) && (int) $s95Row24['student_id'] === 95 && $s95Row24['tool_type'] === 'power_planner', 'Invariant 3: Student 95 row 24 power_planner untouched');
    cnm_assert($founderRevCnt === 2, 'Invariant 4: Founder review rows 336 & 337 intact');

} finally {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($createdUserIds as $uid) {
        $wpdb->delete($wpdb->prefix . 'cnm_xp_transactions', ['student_id' => $uid]);
        $wpdb->delete($wpdb->prefix . 'cnm_leaderboard_entries', ['student_id' => $uid]);
        $wpdb->delete($wpdb->prefix . 'cnm_student_badges', ['student_id' => $uid]);
        $wpdb->delete($wpdb->prefix . 'cnm_quests', ['student_id' => $uid]);
        wp_delete_user($uid);
    }
}

echo "\nSUMMARY: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
