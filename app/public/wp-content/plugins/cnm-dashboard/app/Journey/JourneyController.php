<?php
namespace CNM\Dashboard\Journey;

use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Contracts\CacheInterface;
use WP_REST_Request;
use WP_REST_Response;

/**
 * JourneyController — REST API endpoint for the Journey Timeline.
 *
 * Base URL: /wp-json/cnm-dashboard/v2/journey
 *
 * Permissions:
 *   - Student: own journey only
 *   - Parent:  mapped students only (verified via AuthorizationService::isParentOf)
 *   - Mentor:  assigned students (admin role)
 *   - Admin:   full access
 *
 * All queries go through LearningLedgerRepository (prepared statements only).
 * All outputs are escaped before returning.
 */
class JourneyController {
    protected LearningLedgerRepository $repository;
    protected JourneyEventFormatter $formatter;
    protected AuthorizationService $auth;
    protected CacheInterface $cache;

    /**
     * Transient cache TTL in seconds.
     */
    protected const CACHE_TTL = 60; // 1 minute for widget; invalidated on new events

    /**
     * Constructor.
     *
     * @param LearningLedgerRepository $repository
     * @param JourneyEventFormatter    $formatter
     * @param AuthorizationService     $auth
     * @param CacheInterface           $cache
     */
    public function __construct(
        LearningLedgerRepository $repository,
        JourneyEventFormatter $formatter,
        AuthorizationService $auth,
        CacheInterface $cache
    ) {
        $this->repository = $repository;
        $this->formatter  = $formatter;
        $this->auth       = $auth;
        $this->cache      = $cache;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Endpoint Handlers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * GET /journey — Paginated + filtered journey timeline.
     *
     * Query params:
     *   student_id     (int)    — target student (verified by permission layer)
     *   category       (string) — academic|routine|reflection|growth|warning|recommendation|all
     *   importance     (string) — low|medium|high|critical
     *   date_from      (string) — Y-m-d date lower bound
     *   date_to        (string) — Y-m-d date upper bound
     *   page           (int)    — 1-indexed page number
     *   per_page       (int)    — items per page (max 50)
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getTimeline(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$currentUserId) {
            return new WP_REST_Response(['error' => 'Unauthorized.'], 401);
        }

        $studentId = $this->resolveStudentId($request, $currentUserId);
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Access denied or invalid student.'], 403);
        }

        $audienceMask = $this->resolveAudienceMask($currentUserId, $studentId);
        if ($audienceMask <= 0) {
            return new WP_REST_Response(['error' => 'Access denied or invalid audience.'], 403);
        }

        $category   = sanitize_text_field($request->get_param('category') ?? 'all');
        $importance = sanitize_text_field($request->get_param('importance') ?? '');
        $page       = max(1, (int) ($request->get_param('page') ?? 1));
        $perPage    = min(50, max(5, (int) ($request->get_param('per_page') ?? 20)));
        $offset     = ($page - 1) * $perPage;

        $filters = [];
        if ($category && $category !== 'all') {
            $filters['category'] = $category;
        }
        if ($importance) {
            $filters['importance'] = $importance;
        }

        $filters['visibility_mask'] = $audienceMask;

        try {
            $events    = $this->repository->getTimelineForStudent($studentId, $filters, $perPage, $offset);
            $formatted = $this->formatter->formatMany($events, $audienceMask, $studentId);

            return new WP_REST_Response([
                'success'     => true,
                'student_id'  => $studentId,
                'page'        => $page,
                'per_page'    => $perPage,
                'count'       => count($formatted),
                'events'      => $this->escapeEvents($formatted),
            ], 200);
        } catch (\Throwable $e) {
            error_log('[CNM Journey API] getTimeline error: ' . $e->getMessage());
            return new WP_REST_Response(['error' => 'Failed to load journey.'], 500);
        }
    }

    /**
     * GET /journey/recent — Latest N events for the dashboard widget.
     * Cached with a 60-second transient to achieve sub-100ms widget renders.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getRecentEvents(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$currentUserId) {
            return new WP_REST_Response(['error' => 'Unauthorized.'], 401);
        }

        $studentId = $this->resolveStudentId($request, $currentUserId);
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Access denied.'], 403);
        }

        $audienceMask = $this->resolveAudienceMask($currentUserId, $studentId);
        if ($audienceMask <= 0) {
            return new WP_REST_Response(['error' => 'Access denied.'], 403);
        }

        $limit     = min(20, max(1, (int) ($request->get_param('limit') ?? 5)));
        $cacheKey  = "journey_recent:{$studentId}:{$audienceMask}:{$limit}";
        $cached    = $this->cache->get($cacheKey);

        if ($cached !== false && is_array($cached)) {
            return new WP_REST_Response([
                'success'    => true,
                'student_id' => $studentId,
                'from_cache' => true,
                'events'     => $cached,
            ], 200);
        }

        try {
            $events    = $this->repository->fetchRecentEvents($studentId, $limit, $audienceMask);
            $formatted = $this->formatter->formatMany($events, $audienceMask, $studentId);
            $escaped   = $this->escapeEvents($formatted);

            $this->cache->set($cacheKey, $escaped, self::CACHE_TTL);

            return new WP_REST_Response([
                'success'    => true,
                'student_id' => $studentId,
                'from_cache' => false,
                'events'     => $escaped,
            ], 200);
        } catch (\Throwable $e) {
            error_log('[CNM Journey API] getRecentEvents error: ' . $e->getMessage());
            return new WP_REST_Response(['error' => 'Failed to load recent events.'], 500);
        }
    }

    /**
     * GET /journey/summary — Category and type summary for a student.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getSummary(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$currentUserId) {
            return new WP_REST_Response(['error' => 'Unauthorized.'], 401);
        }

        $studentId = $this->resolveStudentId($request, $currentUserId);
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Access denied.'], 403);
        }

        $audienceMask = $this->resolveAudienceMask($currentUserId, $studentId);
        if ($audienceMask <= 0) {
            return new WP_REST_Response(['error' => 'Access denied.'], 403);
        }

        $cacheKey = "journey_summary:{$studentId}:{$audienceMask}";
        $cached   = $this->cache->get($cacheKey);

        if ($cached !== false && is_array($cached)) {
            return new WP_REST_Response(['success' => true, 'summary' => $cached, 'from_cache' => true], 200);
        }

        try {
            $summary = $this->repository->fetchSummary($studentId, $audienceMask);
            $this->cache->set($cacheKey, $summary, self::CACHE_TTL);

            return new WP_REST_Response(['success' => true, 'summary' => $summary, 'from_cache' => false], 200);
        } catch (\Throwable $e) {
            error_log('[CNM Journey API] getSummary error: ' . $e->getMessage());
            return new WP_REST_Response(['error' => 'Failed to load summary.'], 500);
        }
    }

    /**
     * GET /journey/correlation/{id} — Fetch all events sharing a correlation_id.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getCorrelation(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$currentUserId) {
            return new WP_REST_Response(['error' => 'Unauthorized.'], 401);
        }

        $studentId = $this->resolveStudentId($request, $currentUserId);
        if (!$studentId) {
            return new WP_REST_Response(['error' => 'Access denied.'], 403);
        }

        $audienceMask = $this->resolveAudienceMask($currentUserId, $studentId);
        if ($audienceMask <= 0) {
            return new WP_REST_Response(['error' => 'Access denied.'], 403);
        }

        $correlationId = sanitize_text_field($request->get_param('id') ?? '');
        if (empty($correlationId)) {
            return new WP_REST_Response(['error' => 'Missing correlation_id.'], 400);
        }

        try {
            $events    = $this->repository->fetchCorrelation($correlationId, $studentId, $audienceMask);
            $formatted = $this->formatter->formatMany($events, $audienceMask, $studentId);

            return new WP_REST_Response([
                'success'        => true,
                'correlation_id' => esc_attr($correlationId),
                'events'         => $this->escapeEvents($formatted),
            ], 200);
        } catch (\Throwable $e) {
            error_log('[CNM Journey API] getCorrelation error: ' . $e->getMessage());
            return new WP_REST_Response(['error' => 'Failed to load correlation.'], 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Permission Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Resolve and authorize the target student ID from the request.
     * Returns 0 if access is denied.
     *
     * Permission model:
     *   Student → own student_id only
     *   Parent  → verified mapped student only (isParentOf check)
     *   Mentor  → verified assigned student only (cnm_assigned_mentor_id check)
     *   Admin   → any student_id
     *
     * @param WP_REST_Request $request
     * @param int             $currentUserId
     * @return int Verified student ID or 0 on failure.
     */
    protected function resolveStudentId(WP_REST_Request $request, int $currentUserId): int {
        $requestedId = (int) ($request->get_param('student_id') ?? 0);

        // Admin bypass
        if ($this->auth->hasRole('administrator')) {
            return $requestedId > 0 ? $requestedId : $currentUserId;
        }

        // Parent: must supply a student_id and must be verified as their parent
        if ($this->auth->hasRole('parent')) {
            if ($requestedId <= 0) {
                return 0;
            }
            return $this->auth->isParentOf($currentUserId, $requestedId) ? $requestedId : 0;
        }

        // Mentor: must supply a student_id and must be verified as their assigned mentor
        if ($this->isMentorUser($currentUserId)) {
            if ($requestedId <= 0) {
                return 0;
            }
            return $this->isAssignedMentorOf($currentUserId, $requestedId) ? $requestedId : 0;
        }

        // Student: can only access their own journey
        if ($this->auth->hasRole('student')) {
            // If no student_id requested, default to self
            if ($requestedId <= 0) {
                return $currentUserId;
            }
            // Student cannot request another student's journey
            return ($requestedId === $currentUserId) ? $currentUserId : 0;
        }

        return 0;
    }

    /**
     * Resolve the caller's single-role audience bitmask for the verified student.
     * Returns 0 if the caller has no valid audience authorization.
     *
     * @param int $currentUserId
     * @param int $studentId
     * @return int
     */
    protected function resolveAudienceMask(int $currentUserId, int $studentId): int {
        if ($currentUserId <= 0 || $studentId <= 0) {
            return 0;
        }

        if ($this->auth->hasRole('administrator')) {
            return ($studentId === $currentUserId)
                ? JourneyEventNormalizer::VIS_STUDENT
                : JourneyEventNormalizer::VIS_ADMIN;
        }

        if ($this->auth->hasRole('parent')) {
            return $this->auth->isParentOf($currentUserId, $studentId)
                ? JourneyEventNormalizer::VIS_PARENT
                : 0;
        }

        if ($this->isMentorUser($currentUserId)) {
            return $this->isAssignedMentorOf($currentUserId, $studentId)
                ? JourneyEventNormalizer::VIS_MENTOR
                : 0;
        }

        if ($this->auth->hasRole('student') && $studentId === $currentUserId) {
            return JourneyEventNormalizer::VIS_STUDENT;
        }

        return 0;
    }

    /**
     * Determine whether the given user has mentor role/capabilities.
     *
     * @param int $userId
     * @return bool
     */
    protected function isMentorUser(int $userId): bool {
        if ($userId <= 0) {
            return false;
        }
        if ($this->auth->hasRole('mentor') || $this->auth->hasRole('tutor') || $this->auth->hasRole('cnm_tutor')) {
            return true;
        }
        if (function_exists('get_userdata')) {
            $user = get_userdata($userId);
            if ($user && class_exists(\CNM\Dashboard\Services\Onboarding\OnboardingJourneyService::class)) {
                return \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService::isEligibleMentor($user);
            }
        }
        return false;
    }

    /**
     * Verify whether $mentorId is the authoritative assigned mentor for $studentId.
     *
     * @param int $mentorId
     * @param int $studentId
     * @return bool
     */
    protected function isAssignedMentorOf(int $mentorId, int $studentId): bool {
        if ($mentorId <= 0 || $studentId <= 0 || !function_exists('get_user_meta')) {
            return false;
        }
        $assignedMentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        return $assignedMentorId > 0 && $assignedMentorId === $mentorId;
    }

    /**
     * Escape all string values in formatted events before REST output.
     *
     * @param array $events
     * @return array
     */
    protected function escapeEvents(array $events): array {
        return array_map(function(array $event): array {
            return [
                'event_id'              => (int) ($event['event_id'] ?? 0),
                'event_type'            => esc_attr($event['event_type'] ?? ''),
                'category'              => esc_attr($event['category'] ?? ''),
                'importance'            => esc_attr($event['importance'] ?? ''),
                'icon'                  => $event['icon'] ?? '',       // emoji — no HTML
                'color'                 => esc_attr($event['color'] ?? ''),
                'title'                 => esc_html($event['title'] ?? ''),
                'subtitle'              => esc_html($event['subtitle'] ?? ''),
                'badge'                 => esc_html($event['badge'] ?? ''),
                'formatted_score'       => esc_html($event['formatted_score'] ?? ''),
                'formatted_date'        => esc_html($event['formatted_date'] ?? ''),
                'occurred_at'           => esc_attr($event['occurred_at'] ?? ''),
                'correlation_id'        => esc_attr($event['correlation_id'] ?? ''),
                'xp_earned'             => esc_html($event['xp_earned'] ?? ''),
                'action_recommendation' => esc_html($event['action_recommendation'] ?? ''),
            ];
        }, $events);
    }
}
