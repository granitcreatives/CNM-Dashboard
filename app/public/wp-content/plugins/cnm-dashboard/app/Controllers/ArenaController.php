<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Gamification\BadgeService;
use CNM\Dashboard\Services\Gamification\LeaderboardService;
use CNM\Dashboard\Services\Gamification\QuestService;
use CNM\Dashboard\Services\Gamification\RetroactiveXPCalibrator;
use CNM\Dashboard\Services\Gamification\UnifiedXPEngine;
use CNM\Dashboard\Services\XPService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for the Gamified Rank Arena (/dashboard/arena) & REST endpoints.
 *
 * Security & Invariants:
 * - Strictly ZERO DB writes on GET requests.
 * - Strict observer/parent isolation (observers cannot mutate callsign, privacy, or quests).
 * - Never exposes student emails, phone numbers, real surnames, or raw mock scores in leaderboard APIs.
 */
class ArenaController
{
    protected View $view;

    public function __construct(?View $view = null)
    {
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(dirname(__DIR__, 2) . '/templates'));
    }

    /**
     * Web Route: GET /dashboard/arena
     */
    public function showArenaWeb(): void
    {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            wp_safe_redirect(site_url('/login'));
            exit;
        }

        $isReadOnly = function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId);
        $canUseGamified = function_exists('cnm_can_use_gamified_mode') ? cnm_can_use_gamified_mode($studentId) : true;

        $summary = $this->buildArenaSummary($studentId, 'weekly_xp');

        $innerContent = $this->view->render('arena/home', [
            'studentId'      => $studentId,
            'isReadOnly'     => $isReadOnly,
            'canUseGamified' => $canUseGamified,
            'summary'        => $summary,
        ]);

        echo $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'Rank Arena & Weekly Leagues — CNM',
            'breadcrumb'    => 'Rank Arena / Weekly Leagues',
            'active_target' => 'arena',
            'context'       => 'dashboard',
            'studentId'     => $studentId,
        ]);
    }

    /**
     * REST GET /cnm-dashboard/v1/arena/summary
     */
    public function getSummaryRest(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $board = sanitize_key((string) ($request->get_param('board') ?: 'weekly_xp'));
        return new WP_REST_Response([
            'success' => true,
            'data'    => $this->buildArenaSummary($studentId, $board),
        ], 200);
    }

    /**
     * REST GET /cnm-dashboard/v1/arena/leaderboard
     */
    public function getLeaderboardRest(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        $board = sanitize_key((string) ($request->get_param('board') ?: 'weekly_xp'));
        $lbSvc = new LeaderboardService();
        return new WP_REST_Response([
            'success'     => true,
            'leaderboard' => $lbSvc->getLeaderboard($studentId, $board),
        ], 200);
    }

    /**
     * REST POST /cnm-dashboard/v1/arena/callsign
     */
    public function updateCallsignRest(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Read-only observer session cannot update Arena identity.'], 403);
        }

        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $settingsSvc = new \CNM\Dashboard\App\Services\StudentSettingsService();

        $patch = [];
        if (isset($body['callsign'])) {
            $patch['arena_callsign'] = (string) $body['callsign'];
        }
        if (isset($body['crest'])) {
            $patch['arena_crest'] = (string) $body['crest'];
        }
        if (isset($body['privacy_mode']) && in_array($body['privacy_mode'], ['callsign', 'anonymous', 'hidden'], true)) {
            $patch['privacy'] = ['leaderboard_mode' => (string) $body['privacy_mode']];
            (new LeaderboardService())->syncPrivacyMode($studentId, (string) $body['privacy_mode']);
        }

        $settingsSvc->updatePreferences($studentId, $patch);

        return new WP_REST_Response([
            'success'      => true,
            'callsign'     => function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($studentId) : 'Scholar',
            'crest'        => (string) (get_user_meta($studentId, 'cnm_arena_crest', true) ?: 'nova'),
            'privacy_mode' => (string) (cnm_get_student_preferences($studentId)['privacy']['leaderboard_mode'] ?? 'callsign'),
        ], 200);
    }

    /**
     * REST POST /cnm-dashboard/v1/arena/quests/claim
     */
    public function claimQuestRest(WP_REST_Request $request): WP_REST_Response
    {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Read-only observer cannot claim quests.'], 403);
        }

        $body = (array) ($request->get_json_params() ?: $request->get_body_params());
        $scope = sanitize_key((string) ($body['scope'] ?? 'daily'));
        $questKey = sanitize_key((string) ($body['quest_key'] ?? ''));

        $res = (new QuestService())->claimQuest($studentId, $scope, $questKey);
        return new WP_REST_Response([
            'success' => !empty($res['claimed']) || !empty($res['already_claimed']),
            'result'  => $res,
        ], 200);
    }

    /**
     * REST POST /cnm-dashboard/v1/arena/calibrate
     */
    public function calibrateCareerXpRest(): WP_REST_Response
    {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized'], 401);
        }
        if (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Observer cannot calibrate XP.'], 403);
        }
        $res = (new RetroactiveXPCalibrator())->calibrate($studentId);
        return new WP_REST_Response(['success' => true, 'calibration' => $res], 200);
    }

    /**
     * Read-only aggregator for Arena UI (ZERO DB writes).
     *
     * @return array<string, mixed>
     */
    protected function buildArenaSummary(int $studentId, string $board): array
    {
        global $wpdb;

        $xpSvc = new XPService();
        $totalXp = $xpSvc->getTotalXP($studentId);
        $levelProfile = UnifiedXPEngine::computeLevelProfile($totalXp);
        $xpEngine = new UnifiedXPEngine($wpdb, $xpSvc);
        $momentum = $xpEngine->computeBalancedMomentum($studentId);

        $targetExam = strtoupper((string) get_user_meta($studentId, 'cnm_target_exam', true));
        $isNeet = str_contains($targetExam, 'NEET');
        $subjectPower = $xpEngine->computeSubjectPower($studentId, $isNeet);

        $streakDays = 0;
        $freezeTokens = 0;
        $sTable = $wpdb->prefix . 'cnm_streaks';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sTable)) === $sTable) {
            $sRow = $wpdb->get_row($wpdb->prepare(
                "SELECT current_streak, freeze_tokens FROM {$sTable} WHERE student_id = %d LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (is_array($sRow)) {
                $streakDays = max(0, (int) ($sRow['current_streak'] ?? 0));
                $freezeTokens = max(0, (int) ($sRow['freeze_tokens'] ?? 0));
            }
        }
        $mult = UnifiedXPEngine::getStreakMultiplier($streakDays);

        // Recent XP audit ledger (read-only)
        $recentXp = [];
        $txTable = $wpdb->prefix . 'cnm_xp_transactions';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $txTable)) === $txTable) {
            $recentXp = $wpdb->get_results($wpdb->prepare(
                "SELECT source_type, xp_amount, earned_at, is_reversed
                 FROM {$txTable}
                 WHERE student_id = %d
                 ORDER BY earned_at DESC, transaction_id DESC
                 LIMIT 15",
                $studentId
            ), ARRAY_A) ?: [];
        }

        $lbSvc = new LeaderboardService($wpdb);
        $questSvc = new QuestService($wpdb);
        $badgeSvc = new BadgeService($wpdb);

        return [
            'callsign'        => function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($studentId) : 'Quantum_Scholar',
            'crest'           => (string) (get_user_meta($studentId, 'cnm_arena_crest', true) ?: 'nova'),
            'level_profile'   => $levelProfile,
            'streak_days'     => $streakDays,
            'freeze_tokens'   => $freezeTokens,
            'multiplier'      => $mult,
            'momentum'        => $momentum,
            'subject_power'   => $subjectPower,
            'leaderboard'     => $lbSvc->getLeaderboard($studentId, $board),
            'quests'          => $questSvc->getStudentQuests($studentId),
            'badges'          => $badgeSvc->getShowcase($studentId),
            'recent_xp'       => $recentXp,
            'needs_calibrate' => !get_user_meta($studentId, 'cnm_retro_xp_calibrated', true),
        ];
    }
}
