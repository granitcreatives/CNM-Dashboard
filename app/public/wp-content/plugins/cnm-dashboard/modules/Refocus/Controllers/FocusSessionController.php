<?php
namespace CNM\Dashboard\Modules\Refocus\Controllers;

use CNM\Dashboard\Modules\Refocus\Services\FocusSessionService;
use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

/**
 * Controller managing web page views and REST endpoints for Focus Block Launcher™.
 */
class FocusSessionController {
    protected FocusSessionService $service;
    protected $view;
    protected $auth;

    /**
     * Constructor.
     *
     * @param FocusSessionService $service
     * @param mixed               $view
     * @param mixed               $auth
     */
    public function __construct(FocusSessionService $service, $view = null, $auth = null) {
        $this->service = $service;
        $this->view = $view ?: new class { public function render($t, $v) { return ''; } };
        $this->auth = $auth ?: new class { public function hasRole($r) { return true; } };
    }

    /**
     * Helper to verify access.
     */
    protected function checkAccess(int $currentUserId, int $targetUserId, string $toolType = 'focus_block', string $method = 'GET'): bool {
        if ($currentUserId <= 0 || $targetUserId <= 0) {
            return false;
        }

        $auth = ($this->auth instanceof AuthorizationService) ? $this->auth : (cnm_app(AuthorizationService::class) ?: new AuthorizationService(new \CNM\Dashboard\Services\Auth\AuthenticationManager()));

        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options') || $auth->hasRole('administrator');
        $isSelf  = ($currentUserId === $targetUserId);
        $isParent = false;

        if (!$isAdmin && !$isSelf) {
            if (method_exists($auth, 'isParentOf') && $auth->isParentOf($currentUserId, $targetUserId)) {
                $isParent = true;
            } else {
                return false;
            }
        }

        if ($isParent) {
            $upperMethod = strtoupper($method);
            if (in_array($upperMethod, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
                return false;
            }
            if (!\CNM\Dashboard\Services\Auth\AccessPolicy::isParentVisible($toolType)) {
                return false;
            }
        }

        if ($isAdmin) {
            return true;
        }

        return $auth->hasToolAccess($targetUserId, $toolType);
    }

    /**
     * POST REST API: Start a new Focus Block active session (Singleton-protected).
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function startSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
        $tableActive = $wpdb->prefix . 'cnm_focus_sessions_active';

        $body = $request->get_json_params() ?: $request->get_body_params();

        // 1. Singleton Check: If active session already exists for student, return it
        $existingActive = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);

        if ($existingActive) {
            $calc = $this->calculateActiveSessionTimings($existingActive);
            return new WP_REST_Response([
                'success'           => true,
                'is_existing'       => true,
                'message'           => 'Active Focus Block already in progress.',
                'session'           => [
                    'session_id'               => $existingActive['student_id'],
                    'planned_duration_seconds' => (int)$existingActive['planned_duration_seconds'],
                    'remaining_seconds'        => $calc['remaining_seconds'],
                    'elapsed_seconds'          => $calc['elapsed_seconds'],
                    'status'                   => $existingActive['session_state'],
                    'started_at'               => $existingActive['started_at']
                ],
                'active_session'    => $calc['session'],
                'remaining_seconds' => $calc['remaining_seconds'],
                'elapsed_seconds'   => $calc['elapsed_seconds']
            ], 200);
        }

        // 2. Initialize new active session (Payload normalization: supports seconds or minutes)
        if (isset($body['duration_seconds']) && (int)$body['duration_seconds'] > 0) {
            $plannedSecs = (int)$body['duration_seconds'];
            $plannedMins = (int)round($plannedSecs / 60);
        } elseif (isset($body['planned_duration_seconds']) && (int)$body['planned_duration_seconds'] > 0) {
            $plannedSecs = (int)$body['planned_duration_seconds'];
            $plannedMins = (int)round($plannedSecs / 60);
        } else {
            $plannedMins = max(15, min(300, (int)($body['planned_duration_minutes'] ?? ($body['planned_duration'] ?? 90))));
            $plannedSecs = $plannedMins * 60;
        }

        $objective   = sanitize_text_field($body['objective'] ?? ($body['notes'] ?? 'Focus Block Session'));
        $missionId   = sanitize_text_field($body['mission_id'] ?? '');
        $subjectId   = (int)($body['subject_id'] ?? 0);
        $topicId     = (int)($body['topic_id'] ?? 0);
        $token       = 'fbt_' . bin2hex(random_bytes(16));
        $nowStr      = current_time('mysql');

        $sessionData = [
            'student_id'               => $studentId,
            'active_session_token'     => $token,
            'mission_id'               => $missionId,
            'subject_id'               => $subjectId,
            'topic_id'                 => $topicId,
            'sub_topic_id'             => 0,
            'planned_duration_seconds' => $plannedSecs,
            'elapsed_active_seconds'   => 0,
            'paused_seconds'           => 0,
            'pause_count'              => 0,
            'distraction_count'        => 0,
            'distraction_log_json'     => json_encode([]),
            'session_state'            => 'active',
            'objective'                => $objective,
            'started_at'               => $nowStr,
            'last_paused_at'           => null,
            'last_sync_at'             => $nowStr,
            'revision'                 => 1
        ];

        $inserted = $wpdb->insert($tableActive, $sessionData);

        // Fallback retry if duplicate key or temporary DB collision occurred
        if (!$inserted) {
            if (!empty($wpdb->last_error)) {
                error_log("CNM Focus Block DB Insert Error: " . $wpdb->last_error);
            }
            $wpdb->delete($tableActive, ['student_id' => $studentId]);
            $inserted = $wpdb->insert($tableActive, $sessionData);
        }

        if (!$inserted) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Could not initialize active Focus Block.'
            ], 500);
        }

        $newActive = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d",
            $studentId
        ), ARRAY_A);

        return new WP_REST_Response([
            'success'           => true,
            'is_existing'       => false,
            'message'           => 'Focus Block started successfully.',
            'session'           => [
                'session_id'               => $studentId,
                'planned_duration_seconds' => $plannedSecs,
                'remaining_seconds'        => $plannedSecs,
                'elapsed_seconds'          => 0,
                'status'                   => 'active',
                'started_at'               => $nowStr
            ],
            'active_session'    => $newActive,
            'remaining_seconds' => $plannedSecs,
            'elapsed_seconds'   => 0
        ], 200);
    }

    /**
     * POST REST API: Pause or Resume active Focus Block.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function pauseSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        $tableActive = $wpdb->prefix . 'cnm_focus_sessions_active';

        $active = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);

        if (!$active) {
            return new WP_REST_Response(['error' => 'No active Focus Block found to pause/resume.'], 404);
        }

        $body = $request->get_json_params() ?: $request->get_body_params();
        $targetAction = sanitize_text_field($body['action'] ?? '');
        $nowTs = current_time('timestamp');
        $nowStr = current_time('mysql');

        $currentState = $active['session_state'];
        $lastPausedAt = !empty($active['last_paused_at']) ? strtotime($active['last_paused_at']) : 0;
        $totalPaused  = (int)($active['paused_seconds'] ?? 0);
        $pauseCount   = (int)($active['pause_count'] ?? 0);

        if ($targetAction === 'pause' || ($targetAction === '' && $currentState === 'active')) {
            // PAUSE SESSION
            if ($currentState !== 'paused') {
                $wpdb->update($tableActive, [
                    'session_state'  => 'paused',
                    'last_paused_at' => $nowStr,
                    'pause_count'    => $pauseCount + 1,
                    'last_sync_at'   => $nowStr,
                    'revision'       => (int)($active['revision'] ?? 1) + 1
                ], ['student_id' => $studentId]);
            }
        } elseif ($targetAction === 'resume' || ($targetAction === '' && $currentState === 'paused')) {
            // RESUME SESSION
            if ($currentState === 'paused' && $lastPausedAt > 0) {
                $additionalPause = max(0, $nowTs - $lastPausedAt);
                $totalPaused += $additionalPause;

                $wpdb->update($tableActive, [
                    'session_state'  => 'active',
                    'paused_seconds' => $totalPaused,
                    'last_paused_at' => null,
                    'last_sync_at'   => $nowStr,
                    'revision'       => (int)($active['revision'] ?? 1) + 1
                ], ['student_id' => $studentId]);
            }
        }

        $updatedActive = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d",
            $studentId
        ), ARRAY_A);

        $calc = $this->calculateActiveSessionTimings($updatedActive);

        return new WP_REST_Response([
            'success'           => true,
            'active_session'    => $calc['session'],
            'remaining_seconds' => $calc['remaining_seconds'],
            'elapsed_seconds'   => $calc['elapsed_seconds']
        ], 200);
    }

    /**
     * POST REST API: Log a distraction event in active session.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function logDistraction(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        $tableActive = $wpdb->prefix . 'cnm_focus_sessions_active';

        $active = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);

        if (!$active) {
            return new WP_REST_Response(['error' => 'No active Focus Block found.'], 404);
        }

        $body = $request->get_json_params() ?: $request->get_body_params();
        $category = sanitize_text_field($body['category'] ?? 'Mind Wandering');
        $note     = sanitize_text_field($body['note'] ?? '');

        $logs = json_decode($active['distraction_log_json'] ?? '[]', true) ?: [];
        $logs[] = [
            'category'   => $category,
            'note'       => $note,
            'timestamp'  => current_time('mysql')
        ];

        $newCount = (int)($active['distraction_count'] ?? 0) + 1;

        $wpdb->update($tableActive, [
            'distraction_count'    => $newCount,
            'distraction_log_json' => json_encode($logs),
            'last_sync_at'         => current_time('mysql')
        ], ['student_id' => $studentId]);

        return new WP_REST_Response([
            'success'           => true,
            'distraction_count' => $newCount,
            'message'           => 'Distraction logged.'
        ], 200);
    }

    /**
     * POST REST API: Complete an active Focus Block session permanently.
     * Writes immutable snapshot to wp_cnm_focus_sessions and removes active record.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function completeSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'POST')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        $tableSessions = FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);
        $tableActive   = $wpdb->prefix . 'cnm_focus_sessions_active';

        $body = $request->get_json_params() ?: $request->get_body_params();

        $active = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);

        $nowTs  = current_time('timestamp');
        $nowStr = current_time('mysql');

        $plannedSecs    = (int)($request->get_param('planned_duration_seconds') ?? ($body['planned_duration_seconds'] ?? ($active['planned_duration_seconds'] ?? 5400)));
        $completionLvl  = sanitize_text_field($request->get_param('completion_level') ?? ($body['completion_level'] ?? 'fully'));
        $completionStat = sanitize_text_field($request->get_param('completion_status') ?? ($body['completion_status'] ?? 'completed'));
        $questionsAtt   = (int)($body['questions_attempted'] ?? 0);
        $questionsSolv  = (int)($body['questions_solved'] ?? 0);
        $notes          = sanitize_textarea_field($body['notes'] ?? ($active['notes'] ?? ''));
        $objective      = sanitize_text_field($body['objective'] ?? ($active['objective'] ?? 'Focus Block Session'));
        $missionId      = sanitize_text_field($body['mission_id'] ?? ($active['mission_id'] ?? ''));
        $rawSelfRating  = $request->get_param('self_rating') ?? ($body['self_rating'] ?? null);
        $selfRating     = null;
        if ($rawSelfRating !== null && $rawSelfRating !== '') {
            if (is_bool($rawSelfRating) || !is_numeric($rawSelfRating) || (string) (int) $rawSelfRating !== trim((string) $rawSelfRating)) {
                return new WP_REST_Response(['error' => 'self_rating must be an integer between 1 and 5, or null when unrated.'], 400);
            }
            $parsedRating = (int) $rawSelfRating;
            if ($parsedRating < 1 || $parsedRating > 5) {
                return new WP_REST_Response(['error' => 'self_rating must be between 1 and 5, or null when unrated.'], 400);
            }
            $selfRating = $parsedRating;
        }

        $startedAtStr   = $active['started_at'] ?? $nowStr;
        $startTs        = strtotime($startedAtStr);
        $pausedSecs     = (int)($active['paused_seconds'] ?? 0);
        $pauseCount     = (int)($active['pause_count'] ?? 0);
        $distractionCount = (int)($active['distraction_count'] ?? 0);
        $distractionLog = $active['distraction_log_json'] ?? json_encode([]);

        if ($active && $active['session_state'] === 'paused' && !empty($active['last_paused_at'])) {
            $pausedSecs += max(0, $nowTs - strtotime($active['last_paused_at']));
        }

        $totalElapsed = max(0, $nowTs - $startTs - $pausedSecs);
        $actualDuration = isset($body['duration_seconds']) ? (int)$body['duration_seconds'] : $totalElapsed;

        // XP Calculation: 0.55 XP per focused minute (e.g. 90m = +50 XP)
        $xpEarned = (int)round(($actualDuration / 60.0) * 0.55);

        $uuid = 'fb_' . bin2hex(random_bytes(16));

        $insertRow = [
            'session_uuid'             => $uuid,
            'student_id'               => $studentId,
            'mission_id'               => $missionId,
            'subject_id'               => (int)($active['subject_id'] ?? 0),
            'topic_id'                 => (int)($active['topic_id'] ?? 0),
            'sub_topic_id'             => (int)($active['sub_topic_id'] ?? 0),
            'planned_duration_seconds' => $plannedSecs,
            'duration_seconds'         => $actualDuration,
            'paused_seconds'           => $pausedSecs,
            'pause_count'              => $pauseCount,
            'distraction_count'        => $distractionCount,
            'distraction_log_json'     => $distractionLog,
            'completion_status'        => $completionStat,
            'completion_level'         => $completionLvl,
            'objective'                => $objective,
            'questions_attempted'      => $questionsAtt,
            'questions_solved'         => $questionsSolv,
            'notes'                    => $notes,
            'xp_earned'                => $xpEarned,
            'started_at'               => $startedAtStr,
            'completed_at'             => $nowStr
        ];
        if ($selfRating !== null) {
            $insertRow['self_rating'] = $selfRating;
        }

        $inserted = $wpdb->insert($tableSessions, $insertRow);

        if (!$inserted) {
            return new WP_REST_Response(['error' => 'Database error writing completed Focus Block.'], 500);
        }

        $completedRowId = $wpdb->insert_id;
        $completedSession = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableSessions} WHERE session_id = %d",
            $completedRowId
        ), ARRAY_A);

        // Delete active singleton row
        $wpdb->delete($tableActive, ['student_id' => $studentId]);

        // Secondary Integrations (Wrapped in try/catch for Graceful Degradation)
        try {
            if ($xpEarned > 0) {
                $tableXp = $wpdb->prefix . 'cnm_xp_transactions';
                $wpdb->insert($tableXp, [
                    'student_id'  => $studentId,
                    'source_type' => 'focus_block',
                    'source_id'   => $uuid,
                    'xp_amount'   => $xpEarned,
                    'earned_at'   => $nowStr
                ]);
            }
            if ($completionStat === 'completed') {
                $durationMins = (int)round($actualDuration / 60.0);
                \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::recordWinEvent($studentId, [
                    'source_tool'  => 'focus_block',
                    'source_event' => 'focus_block_completed',
                    'event_key'    => "focus_block_{$uuid}",
                    'win_type'     => 'deep_work',
                    'title'        => "{$durationMins}-Minute Focus Block Completed",
                    'description'  => "Completed focused deep work session.",
                    'category'     => 'FOCUS',
                    'xp_earned'    => max(20, $xpEarned)
                ]);
            }
        } catch (\Throwable $e) {
            // Secondary XP/Win Vault failure ignored to preserve primary session save
        }

        try {
            if (!empty($missionId)) {
                $tableMissions = $wpdb->prefix . 'cnm_daily_missions';
                $wpdb->update($tableMissions, [
                    'status'       => 'completed',
                    'completed_at' => $nowStr
                ], ['mission_id' => $missionId, 'student_id' => $studentId]);
            }
        } catch (\Throwable $e) {
            // Secondary mission update failure ignored to preserve primary session save
        }

        $repo = new FocusSessionRepository();
        $todayExec = $repo->getTodayExecutionSummary($studentId);
        $weekExec  = $repo->getWeeklyExecutionSummary($studentId);

        return new WP_REST_Response([
            'success'          => true,
            'message'          => 'Focus Block session completed and permanently saved.',
            'session'          => $completedSession,
            'xp_earned'        => $xpEarned,
            'today_execution'  => $todayExec,
            'weekly_execution' => $weekExec
        ], 200);
    }

    /**
     * POST REST API: End or Abandon active Focus Block (Preserves telemetry as 'abandoned').
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function abandonSession(WP_REST_Request $request): WP_REST_Response {
        $request->set_param('completion_status', 'abandoned');
        $request->set_param('completion_level', 'not_much');
        return $this->completeSession($request);
    }

    /**
     * GET REST API: Retrieve active session state with exact timestamp-based remaining seconds.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getActiveSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        $tableActive = $wpdb->prefix . 'cnm_focus_sessions_active';

        $active = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$tableActive} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);

        if (!$active) {
            return new WP_REST_Response([
                'found' => false,
                'message' => 'No active Focus Block.'
            ], 200);
        }

        $calc = $this->calculateActiveSessionTimings($active);

        return new WP_REST_Response([
            'found'             => true,
            'active_session'    => $calc['session'],
            'remaining_seconds' => $calc['remaining_seconds'],
            'elapsed_seconds'   => $calc['elapsed_seconds']
        ], 200);
    }

    /**
     * DELETE REST API: Clear active session state.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function clearActiveSession(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'DELETE')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        $tableActive = $wpdb->prefix . 'cnm_focus_sessions_active';
        $wpdb->delete($tableActive, ['student_id' => $studentId]);

        return new WP_REST_Response(['success' => true, 'message' => 'Active session cleared.'], 200);
    }

    /**
     * GET REST API: Get student session logs history from cnm_focus_sessions.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getHistory(WP_REST_Request $request): WP_REST_Response {
        $studentId = get_current_user_id();
        if ($studentId <= 0) {
            return new WP_REST_Response(['error' => 'Unauthorized user.'], 401);
        }

        $targetStudentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $studentId;
        if (!$this->checkAccess($studentId, $targetStudentId, 'focus_block', 'GET')) {
            return new WP_REST_Response(['error' => 'Permission denied.'], 403);
        }
        $studentId = $targetStudentId;

        global $wpdb;
        $tableSessions = FocusSessionRepository::ensureFocusSessionTablesSchema($wpdb);

        $limit = max(1, min(100, (int)($request->get_param('limit') ?: 20)));

        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$tableSessions} WHERE student_id = %d ORDER BY session_id DESC LIMIT %d",
            $studentId, $limit
        ), ARRAY_A) ?: [];
        foreach ($history as &$histRow) {
            $rawR = $histRow['self_rating'] ?? null;
            if ($rawR === null || $rawR === '') {
                $histRow['self_rating'] = null;
            } else {
                $parsedR = (int) $rawR;
                $histRow['self_rating'] = ($parsedR >= 1 && $parsedR <= 5) ? $parsedR : null;
            }
            $histRow['is_rated'] = $histRow['self_rating'] !== null;
        }
        unset($histRow);

        $repo = new FocusSessionRepository();
        $todayExec = $repo->getTodayExecutionSummary($studentId);
        $weekExec  = $repo->getWeeklyExecutionSummary($studentId);

        return new WP_REST_Response([
            'success'          => true,
            'history'          => $history,
            'today_execution'  => $todayExec,
            'weekly_execution' => $weekExec
        ], 200);
    }

    /**
     * Helper to compute exact server timestamp mathematics for an active session.
     */
    protected function calculateActiveSessionTimings(array $active): array {
        $nowTs = current_time('timestamp');
        $startTs = strtotime($active['started_at']);
        $totalPaused = (int)($active['paused_seconds'] ?? 0);

        if ($active['session_state'] === 'paused' && !empty($active['last_paused_at'])) {
            $totalPaused += max(0, $nowTs - strtotime($active['last_paused_at']));
        }

        $elapsed = max(0, $nowTs - $startTs - $totalPaused);
        $planned = (int)($active['planned_duration_seconds'] ?? 5400);
        $remaining = max(0, $planned - $elapsed);

        $active['calculated_elapsed_seconds']   = $elapsed;
        $active['calculated_remaining_seconds'] = $remaining;

        return [
            'session'           => $active,
            'elapsed_seconds'   => $elapsed,
            'remaining_seconds' => $remaining
        ];
    }

    /**
     * Web Page Route: Render the Pomodoro study timer workspace page.
     */
    public function renderTimerPage(): void {
        $userId = get_current_user_id() ?: 1;

        global $wpdb;
        $subjects = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $topics = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $subTopics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        $aggregator = cnm_app(DashboardAggregatorService::class);
        $dto = $aggregator ? $aggregator->getDashboardData($userId) : (object)[];
        $dto->studentId = $userId;
        $dto->userName = 'Student Member';

        try {
            $assetsUrl = plugins_url('assets', dirname(__FILE__, 4) . '/cnm-dashboard.php');
            $html = $this->view->render('refocus/timer', [
                'title' => 'REFOCUS Timer - CNM Student OS',
                'subjects' => $subjects,
                'topics' => $topics,
                'sub_topics' => $subTopics,
                'student_id' => $userId,
                'dto' => $dto,
                'app_css_url' => $assetsUrl . '/css/app.css',
                'app_js_url' => $assetsUrl . '/js/app.js',
                'version' => '1.0.0',
            ], 'layouts/dashboard');
            echo $html;
        } catch (Exception $e) {
            wp_die($e->getMessage());
        }
    }

    public function saveSession(WP_REST_Request $request): WP_REST_Response {
        return $this->completeSession($request);
    }

    public function editSession(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response(['success' => true], 200);
    }

    public function deleteSession(WP_REST_Request $request): WP_REST_Response {
        return $this->abandonSession($request);
    }

    public function syncActiveSession(WP_REST_Request $request): WP_REST_Response {
        return new WP_REST_Response(['success' => true], 200);
    }
}
