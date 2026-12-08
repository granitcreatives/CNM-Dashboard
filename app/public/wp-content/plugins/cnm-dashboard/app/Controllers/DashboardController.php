<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\DashboardService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Dashboard Entry Controller
 *
 * Manages loading the Student and Parent standalone layouts, multi-child parent resolution,
 * weekly academic summary aggregation, and verified share-code child linking.
 */
class DashboardController
{
    protected View $view;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;
    protected DashboardService $dashboard;

    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardService $dashboard
    ) {
        $this->view      = $view;
        $this->auth      = $auth;
        $this->authz     = $authz;
        $this->dashboard = $dashboard;
    }

    /**
     * Render the student dashboard.
     *
     * @param array $params
     * @return void
     */
    public function studentIndex(array $params = []): void
    {
        global $wpdb;

        $assets   = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user     = $this->auth->user();
        $userName = $user ? $user->display_name : 'Student';
        $userId   = $user ? (int) $user->ID : 0;

        $dto = $this->dashboard->getStudentDashboardDTO($userId, $userName, 'Student Member');

        $subjects   = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $topics     = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $sub_topics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        echo $this->view->render('dashboard/student-shell', [
            'title'       => 'CNM Student OS',
            'dto'         => $dto,
            'subjects'    => $subjects,
            'topics'      => $topics,
            'sub_topics'  => $sub_topics,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $assets->getScriptUrl('js/app.js'),
            'version'     => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Fetch ALL linked children for a parent account (no LIMIT 1).
     *
     * @param int $parentId
     * @return array<int, array{mapping_id: int, student_id: int, display_name: string, target_exam: string, relationship_type: string, share_token: string}>
     */
    public function getLinkedChildrenForParent(int $parentId): array
    {
        if ($parentId <= 0) {
            return [];
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT mapping_id, student_id, relationship_type, share_token
             FROM {$table}
             WHERE parent_id = %d
             ORDER BY mapping_id ASC",
            $parentId
        ), ARRAY_A) ?: [];

        $children = [];
        $seenStudentIds = [];
        foreach ($rows as $row) {
            $sid = (int) ($row['student_id'] ?? 0);
            if ($sid <= 0 || isset($seenStudentIds[$sid])) {
                continue;
            }
            $seenStudentIds[$sid] = true;
            $u = get_userdata($sid);
            $children[] = [
                'mapping_id'        => (int) ($row['mapping_id'] ?? 0),
                'student_id'        => $sid,
                'display_name'      => $u ? (string) $u->display_name : "Student #{$sid}",
                'target_exam'       => (string) (get_user_meta($sid, 'cnm_target_exam', true) ?: 'JEE / NEET Core'),
                'relationship_type' => (string) ($row['relationship_type'] ?: 'Parent'),
                'share_token'       => (string) ($row['share_token'] ?? ''),
            ];
        }

        return $children;
    }

    /**
     * Resolve the active child student ID for a parent request with strict link verification.
     * Returns ['student_id' => int, 'unauthorized' => bool].
     *
     * @param int   $parentId
     * @param array $linkedChildren
     * @param array $query
     * @param bool  $isAdmin
     * @return array{student_id: int, unauthorized: bool}
     */
    public function resolveActiveChildForParent(int $parentId, array $linkedChildren, array $query = [], bool $isAdmin = false): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $linkedIds = array_map(static fn(array $c): int => (int) $c['student_id'], $linkedChildren);

        // 1. Explicit child switcher param: ?child_id={id} (or ?student_id={id})
        $requestedChildId = 0;
        if (isset($query['child_id']) && is_numeric($query['child_id'])) {
            $requestedChildId = (int) $query['child_id'];
        } elseif (isset($query['student_id']) && is_numeric($query['student_id'])) {
            $requestedChildId = (int) $query['student_id'];
        }

        if ($requestedChildId > 0) {
            if (in_array($requestedChildId, $linkedIds, true) || $isAdmin) {
                return ['student_id' => $requestedChildId, 'unauthorized' => false];
            }
            return ['student_id' => 0, 'unauthorized' => true];
        }

        // 2. Opaque share_token lookup
        $shareToken = isset($query['share_token']) ? sanitize_text_field((string) $query['share_token']) : '';
        if ($shareToken !== '') {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT parent_id, student_id FROM {$table} WHERE share_token = %s LIMIT 1",
                $shareToken
            ));
            if ($row) {
                $sid = (int) $row->student_id;
                $mappedParent = (int) $row->parent_id;
                if ($mappedParent === $parentId || in_array($sid, $linkedIds, true) || $isAdmin) {
                    return ['student_id' => $sid, 'unauthorized' => false];
                }
                return ['student_id' => 0, 'unauthorized' => true];
            }
        }

        // 3. Monitoring / share code lookup (supports verified cnm_parent_share_code and cnm_student_share_code only)
        $monitoringCode = isset($query['monitoring_code']) ? sanitize_text_field((string) $query['monitoring_code']) : '';
        if ($monitoringCode !== '') {
            $resolvedSid = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta}
                 WHERE meta_key IN ('cnm_parent_share_code', 'cnm_student_share_code')
                   AND meta_value = %s
                 LIMIT 1",
                $monitoringCode
            ));

            if ($resolvedSid > 0) {
                if (in_array($resolvedSid, $linkedIds, true) || $isAdmin) {
                    return ['student_id' => $resolvedSid, 'unauthorized' => false];
                }
                return ['student_id' => 0, 'unauthorized' => true];
            }
        }

        // 4. Default to first linked child
        if (!empty($linkedIds)) {
            return ['student_id' => $linkedIds[0], 'unauthorized' => false];
        }

        return ['student_id' => 0, 'unauthorized' => false];
    }

    /**
     * Build live read-only weekly academic summary for the parent portal.
     *
     * @param int         $studentId
     * @param array       $testHistory
     * @param object|null $dto
     * @return array<string, mixed>
     */
    public function buildParentWeeklySummary(int $studentId, array $testHistory = [], ?object $dto = null): array
    {
        global $wpdb;
        $p = $wpdb->prefix;
        $weekStartDate = date('Y-m-d', strtotime('monday this week'));
        $sevenDaysAgo  = date('Y-m-d 00:00:00', strtotime('-6 days'));

        // 1. Live weekly focus minutes from wp_cnm_focus_sessions
        $weeklyFocusSeconds = 0;
        $weeklyFocusSessions = 0;
        $tFocus = $p . 'cnm_focus_sessions';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tFocus)) === $tFocus) {
            $focusRow = $wpdb->get_row($wpdb->prepare(
                "SELECT
                    COUNT(*) AS session_cnt,
                    COALESCE(SUM(CASE
                        WHEN confirmed_duration_seconds IS NOT NULL AND confirmed_duration_seconds > 0 THEN confirmed_duration_seconds
                        ELSE COALESCE(duration_seconds, 0)
                    END), 0) AS total_sec
                 FROM {$tFocus}
                 WHERE student_id = %d
                   AND COALESCE(completed_at, started_at) >= %s",
                $studentId,
                $sevenDaysAgo
            ), ARRAY_A);
            if (is_array($focusRow)) {
                $weeklyFocusSessions = (int) ($focusRow['session_cnt'] ?? 0);
                $weeklyFocusSeconds  = (int) ($focusRow['total_sec'] ?? 0);
            }
        }
        $weeklyFocusMinutes = (int) round($weeklyFocusSeconds / 60);

        // 2. Live completed missions in past 7 days
        $completedMissionsDb = 0;
        $tMissions = $p . 'cnm_daily_missions_history';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tMissions)) === $tMissions) {
            $completedMissionsDb = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tMissions}
                 WHERE student_id = %d AND is_completed = 1 AND completed_at >= %s",
                $studentId,
                $sevenDaysAgo
            ));
        }
        $dtoMissionSum = 0;
        if ($dto && isset($dto->weeklyMissionsHistory) && is_array($dto->weeklyMissionsHistory)) {
            foreach ($dto->weeklyMissionsHistory as $cnt) {
                $dtoMissionSum += (int) $cnt;
            }
        }
        $completedMissionsWeek = max($completedMissionsDb, $dtoMissionSum);

        // 3. Recent verified test scores
        $recentTestsCount = count($testHistory);
        $latestTest = null;
        if (!empty($testHistory)) {
            $first = $testHistory[0];
            $latestTest = [
                'name'       => (string) ($first->testName ?? 'Recent Assessment'),
                'score'      => (string) (($first->scoreObtained ?? '0') . ' / ' . ($first->maxScoreDisplay ?? '100')),
                'percentage' => round((float) ($first->scorePercentage ?? 0), 1),
                'date'       => (string) ($first->attemptDate ?? ''),
                'is_manual'  => !empty($first->isManual),
            ];
        }

        // 4. Active entitlements & trial expiry
        $activeProducts = [];
        $earliestExpiry = null;
        $isUnlimited = false;
        $tEnt = $p . 'cnm_entitlements';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $tEnt)) === $tEnt) {
            $entRows = $wpdb->get_results($wpdb->prepare(
                "SELECT product_code, expires_at, is_unlimited
                 FROM {$tEnt}
                 WHERE student_id = %d
                   AND status = 'active'
                   AND (is_unlimited = 1 OR expires_at IS NULL OR expires_at > NOW())",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($entRows as $er) {
                $code = strtoupper((string) ($er['product_code'] ?? ''));
                if ($code !== '') {
                    $activeProducts[$code] = $code;
                }
                if (!empty($er['is_unlimited'])) {
                    $isUnlimited = true;
                } elseif (!empty($er['expires_at'])) {
                    $expStr = (string) $er['expires_at'];
                    if ($earliestExpiry === null || strtotime($expStr) < strtotime($earliestExpiry)) {
                        $earliestExpiry = $expStr;
                    }
                }
            }
        }

        $trialStatus = function_exists('cnm_get_student_trial_status')
            ? cnm_get_student_trial_status($studentId)
            : ['state' => 'eligible', 'days_remaining' => 0, 'expires_at_utc' => null];

        $activeProductList = array_values($activeProducts);
        $trialState = (string) ($trialStatus['state'] ?? 'eligible');
        $trialDaysRemaining = (int) ($trialStatus['days_remaining'] ?? 0);

        if (count($activeProductList) >= 5) {
            $planTierLabel = 'All-5R Pro Complete';
            $needsUpgrade  = ($earliestExpiry !== null && strtotime($earliestExpiry) < strtotime('+14 days'));
        } elseif (!empty($activeProductList)) {
            $planTierLabel = count($activeProductList) . ' Active Program' . (count($activeProductList) === 1 ? '' : 's');
            $needsUpgrade  = true;
        } elseif ($trialState === 'active') {
            $planTierLabel = '7-Day Free Trial (' . max(0, $trialDaysRemaining) . 'd left)';
            $needsUpgrade  = true;
        } elseif ($trialState === 'expired') {
            $planTierLabel = 'Trial Ended · Upgrade Ready';
            $needsUpgrade  = true;
        } else {
            $planTierLabel = 'Starter (Free Access)';
            $needsUpgrade  = true;
        }

        $expiryDisplay = null;
        if ($isUnlimited && $earliestExpiry === null && !empty($activeProductList)) {
            $expiryDisplay = 'Active · No Expiry';
        } elseif ($earliestExpiry !== null) {
            $expiryDisplay = 'Valid until ' . date('d M Y', strtotime($earliestExpiry));
        } elseif ($trialState === 'active' && !empty($trialStatus['expires_at_utc'])) {
            $expiryDisplay = 'Trial ends ' . date('d M Y', strtotime((string) $trialStatus['expires_at_utc']));
        }

        return [
            'week_start_date'         => $weekStartDate,
            'weekly_focus_minutes'    => $weeklyFocusMinutes,
            'weekly_focus_sessions'   => $weeklyFocusSessions,
            'completed_missions_week' => $completedMissionsWeek,
            'recent_tests_count'      => $recentTestsCount,
            'latest_test'             => $latestTest,
            'plan_status'             => [
                'tier_label'           => $planTierLabel,
                'active_products'      => $activeProductList,
                'expires_at'           => $earliestExpiry ?: ($trialStatus['expires_at_utc'] ?? null),
                'expiry_display'       => $expiryDisplay ?: 'Upgrade anytime to unlock all 5R tools',
                'trial_state'          => $trialState,
                'trial_days_remaining' => $trialDaysRemaining,
                'needs_upgrade'        => $needsUpgrade,
            ],
        ];
    }

    /**
     * Render the rebuilt multi-child Parent Portal dashboard.
     *
     * @param array $params
     * @return void
     */
    public function parentIndex(array $params = []): void
    {
        $assets   = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user     = $this->auth->user();
        $parentId = $user ? (int) $user->ID : 0;
        $isAdmin  = $this->authz->hasRole('administrator') || ($parentId > 0 && user_can($parentId, 'manage_options'));

        // 1. Fetch ALL linked children (never LIMIT 1)
        $linkedChildren = $this->getLinkedChildrenForParent($parentId);

        // 2. Resolve active child with strict link authorization
        $resolved = $this->resolveActiveChildForParent($parentId, $linkedChildren, $_GET, $isAdmin);
        if (!empty($resolved['unauthorized'])) {
            wp_die('Unauthorized access to student profile.', 'Forbidden', ['response' => 403]);
        }

        $studentId = (int) $resolved['student_id'];
        if ($studentId <= 0) {
            wp_die('No student associated with this parent account.', 'Forbidden', ['response' => 403]);
        }

        // 3. Retrieve student display details
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? (string) $studentUser->display_name : 'Student';

        // 4. Retrieve DTO View Model for Parent Layout
        $dto = $this->dashboard->getStudentDashboardDTO($studentId, $studentName, 'Parent Sponsor');

        $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
        $testHistory = $testService ? $testService->getStudentHistory($studentId) : [];

        // 5. Build live weekly academic summary (focus minutes, missions, tests, plan/trial status)
        $parentSummary = $this->buildParentWeeklySummary($studentId, $testHistory, $dto);

        // 6. Retrieve permitted Academic Progress & Learning Ledger events (sensitive fields redacted)
        $ledgerRepo = cnm_app(\CNM\Dashboard\Database\LearningLedgerRepository::class);
        $academicJourney = [];
        if ($ledgerRepo) {
            $rawEvents = $ledgerRepo->getTimelineForStudent($studentId, [
                'category'        => 'academic',
                'visibility_mask' => \CNM\Dashboard\Journey\JourneyEventNormalizer::VIS_PARENT,
            ], 20);
            $formatter = cnm_app(\CNM\Dashboard\Journey\JourneyEventFormatter::class);
            $academicJourney = $formatter
                ? $formatter->formatMany($rawEvents, \CNM\Dashboard\Journey\JourneyEventNormalizer::VIS_PARENT, $studentId)
                : [];
        }

        echo $this->view->render('dashboard/parent-shell', [
            'title'            => 'CNM Parent OS',
            'dto'              => $dto,
            'parent_user'      => $user,
            'linked_children'  => $linkedChildren,
            'active_child_id'  => $studentId,
            'parent_summary'   => $parentSummary,
            'test_history'     => $testHistory,
            'academic_journey' => $academicJourney,
            'rest_nonce'       => wp_create_nonce('wp_rest'),
            'app_css_url'      => $assets->getStyleUrl('css/app.css'),
            'app_js_url'       => $assets->getScriptUrl('js/app.js'),
            'version'          => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * POST /parent/link-child
     *
     * Links the logged-in parent to a student via their verified `cnm_parent_share_code`
     * (also compatible with `cnm_student_share_code`).
     */
    public function linkChild(WP_REST_Request $request): WP_REST_Response
    {
        $parentId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($parentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $parentUser = get_userdata($parentId);
        $isParentOrAdmin = ($parentUser && function_exists('cnm_user_has_parent_role') && cnm_user_has_parent_role($parentUser))
            || user_can($parentId, 'cnm_view_parent_dashboard')
            || user_can($parentId, 'manage_options');

        if (!$isParentOrAdmin) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Only parent accounts can link student children.',
            ], 403);
        }

        // Mandatory CSRF nonce check
        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');
        if (empty($nonce) || (function_exists('wp_verify_nonce') && !wp_verify_nonce((string) $nonce, 'wp_rest'))) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_nonce',
                'message' => 'CSRF nonce verification failed.',
            ], 403);
        }

        // Sliding-window rate limit on share-code linking attempts
        $rateLimiter = new \CNM\Dashboard\Services\Auth\AuthRateLimiter();
        $rl = $rateLimiter->checkAndRecord(
            \CNM\Dashboard\Services\Auth\AuthRateLimiter::ACTION_PARENT_LINK_CHILD,
            'parent_' . $parentId
        );
        if (empty($rl['allowed'])) {
            $retryAfter = max(1, (int) ($rl['retry_after'] ?? 60));
            $resp = new WP_REST_Response([
                'success'     => false,
                'error'       => 'rate_limited',
                'retry_after' => $retryAfter,
                'message'     => sprintf('Too many share-code attempts. Please try again in %d seconds.', $retryAfter),
            ], 429);
            $resp->header('Retry-After', (string) $retryAfter);
            return $resp;
        }

        $params = $request->get_json_params();
        if (!is_array($params) || empty($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params)) {
            $params = [];
        }

        $rawCode = trim(sanitize_text_field((string) (
            $params['parent_share_code']
            ?? $params['share_code']
            ?? $request->get_param('parent_share_code')
            ?? $request->get_param('share_code')
            ?? ''
        )));
        $shareCode = strtoupper($rawCode);

        if ($shareCode === '' || strlen($shareCode) < 4 || strlen($shareCode) > 64) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_share_code',
                'message' => 'Please enter a valid student parent share code (e.g., CNM-X8K4M2).',
            ], 400);
        }

        global $wpdb;
        $studentId = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM {$wpdb->usermeta}
             WHERE meta_key IN ('cnm_parent_share_code', 'cnm_student_share_code')
               AND UPPER(meta_value) = %s
             LIMIT 1",
            $shareCode
        ));

        if ($studentId <= 0) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'share_code_not_found',
                'message' => 'No student found matching that parent share code. Ask your child to check their Profile & Account Hub.',
            ], 404);
        }

        if ($studentId === $parentId) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'self_link_forbidden',
                'message' => 'You cannot link your own account as a child.',
            ], 400);
        }

        $studentUser = get_userdata($studentId);
        if (!$studentUser || user_can($studentId, 'manage_options')) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_target_account',
                'message' => 'Share code does not belong to an eligible student account.',
            ], 403);
        }

        $relationship = sanitize_text_field((string) ($params['relationship_type'] ?? 'Parent'));
        if ($relationship === '') {
            $relationship = 'Parent';
        }

        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT mapping_id, share_token FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ), ARRAY_A);

        if ($existing) {
            $children = $this->getLinkedChildrenForParent($parentId);
            return new WP_REST_Response([
                'success'         => true,
                'already_linked'  => true,
                'student_id'      => $studentId,
                'student_name'    => (string) $studentUser->display_name,
                'linked_children' => $children,
                'message'         => sprintf('%s is already linked to your Parent Portal.', $studentUser->display_name),
            ], 200);
        }

        $newShareToken = bin2hex(random_bytes(24));
        $inserted = $wpdb->insert($table, [
            'parent_id'         => $parentId,
            'student_id'        => $studentId,
            'relationship_type' => substr($relationship, 0, 50),
            'share_token'       => $newShareToken,
            'created_at'        => current_time('mysql'),
        ], ['%d', '%d', '%s', '%s', '%s']);

        if (!$inserted) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'link_failed',
                'message' => 'Could not save child link. Please try again.',
            ], 500);
        }

        $children = $this->getLinkedChildrenForParent($parentId);

        return new WP_REST_Response([
            'success'         => true,
            'already_linked'  => false,
            'mapping_id'      => (int) $wpdb->insert_id,
            'student_id'      => $studentId,
            'student_name'    => (string) $studentUser->display_name,
            'linked_children' => $children,
            'redirect_url'    => function_exists('home_url') ? home_url('/parent?child_id=' . $studentId) : ('/parent?child_id=' . $studentId),
            'message'         => sprintf('%s has been linked to your Parent Portal!', $studentUser->display_name),
        ], 201);
    }
}
