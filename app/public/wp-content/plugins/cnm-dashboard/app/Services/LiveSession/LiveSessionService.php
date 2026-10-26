<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\LiveSession;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LiveSessionRepository;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\LiveSession\Exceptions\DuplicateRegistrationException;
use CNM\Dashboard\Services\LiveSession\Exceptions\LiveSessionNotFoundException;
use CNM\Dashboard\Services\LiveSession\Exceptions\SessionCapacityExceededException;
use CNM\Dashboard\Services\LiveSession\Exceptions\UnauthorizedAudienceException;
use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Services\RuntimeEngine;
use DateTime;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

class LiveSessionService {
    protected LiveSessionRepository $repo;
    protected EntitlementRepository $entRepo;
    protected OutboxWorkerService $outboxService;

    public const JOIN_WINDOW_MINUTES_BEFORE = 15;

    /**
     * Canonical supported program slugs: 5 programs + 'all'.
     */
    public const SUPPORTED_PROGRAMS = [
        AccessPolicy::PRODUCT_REWIRE,
        AccessPolicy::PRODUCT_REFOCUS,
        AccessPolicy::PRODUCT_RECONNECT,
        AccessPolicy::PRODUCT_REINFORCE,
        AccessPolicy::PRODUCT_RISE,
        'all',
    ];

    public function __construct(
        ?LiveSessionRepository $repo = null,
        ?EntitlementRepository $entRepo = null,
        ?OutboxWorkerService $outboxService = null
    ) {
        $this->repo = $repo ?: new LiveSessionRepository();
        $this->entRepo = $entRepo ?: new EntitlementRepository();
        $this->outboxService = $outboxService ?: new OutboxWorkerService();
    }

    /**
     * Admin: Create a new live session or webinar.
     */
    public function createSession(array $data, int $adminUserId): array {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException("Admin user ID is required.");
        }

        $programSlug = !empty($data['program_slug']) ? strtolower(trim($data['program_slug'])) : 'all';
        if (!in_array($programSlug, self::SUPPORTED_PROGRAMS, true)) {
            throw new InvalidArgumentException("Invalid program_slug: [{$programSlug}]. Must be one of: " . implode(', ', self::SUPPORTED_PROGRAMS));
        }

        $data['created_by'] = $adminUserId;
        $session = $this->repo->createSession($data);
        return $this->formatSessionPayload($session);
    }

    /**
     * Execute a callback synchronized with session-level distributed lock and RuntimeEngine transaction.
     * Coordinates lock release with the authoritative outermost transaction (including outer transactions).
     *
     * @param int $sessionId
     * @param callable $callback fn(array $freshSession): mixed
     * @return mixed
     */
    public function withSessionLock(int $sessionId, callable $callback): mixed {
        if ($sessionId <= 0) {
            throw new InvalidArgumentException("Session ID must be a positive integer.");
        }

        global $wpdb;
        $lockKey = "cnm_live_session_{$sessionId}";

        // Acquire lock with 15-second timeout
        $lockAcquired = (int)$wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, 15)", $lockKey));
        if ($lockAcquired !== 1) {
            throw new RuntimeException("Could not acquire lock for live session #{$sessionId}: concurrency timeout.");
        }

        $ownsTx = false;
        try {
            if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
                RuntimeEngine::beginTransaction();
                $ownsTx = true;
            }

            // Coordinate lock release with authoritative transaction
            RuntimeEngine::registerPostCommitCallback(function() use ($wpdb, $lockKey) {
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
            });
            RuntimeEngine::registerPostRollbackCallback(function() use ($wpdb, $lockKey) {
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
            });

            // Authoritative fresh DB read inside the locked & transactional boundary
            $session = $this->repo->findSession($sessionId);
            if (!$session) {
                throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
            }

            $result = $callback($session);

            if ($ownsTx) {
                RuntimeEngine::commitTransaction();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollbackTransaction();
            }
            throw $e;
        } finally {
            // Safety release if no transaction is active
            if (RuntimeEngine::getTransactionDepth() === 0) {
                $wpdb->query($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
            }
        }
    }

    /**
     * Admin: Update an existing live session.
     * Committed atomically with outbox intent through RuntimeEngine coordinator.
     */
    public function updateSession(int $sessionId, array $data, int $adminUserId): array {
        return $this->withSessionLock($sessionId, function(array $existing) use ($sessionId, $data, $adminUserId) {
            if (($existing['status'] ?? '') === 'cancelled') {
                throw new RuntimeException("Cannot reschedule or update cancelled live session #{$sessionId}.");
            }

            $oldStartTime = $existing['start_time'];
            $targetTz = !empty($data['timezone']) ? $data['timezone'] : ($existing['timezone'] ?? 'Asia/Kolkata');
            $newStartTime = !empty($data['start_time'])
                ? LiveSessionRepository::parseWallClockToUtc((string)$data['start_time'], $targetTz)
                : null;
            $isRescheduled = ($newStartTime !== null && $newStartTime !== $oldStartTime);

            if ($isRescheduled) {
                $newRevision = ((int)($existing['revision'] ?? 1)) + 1;
                $data['revision'] = $newRevision;
            }

            $updated = $this->repo->updateSession($sessionId, $data);
            if (!$updated) {
                throw new RuntimeException("Failed to update live session #{$sessionId}.");
            }

            if ($isRescheduled) {
                $forceFailure = !empty($data['test_force_suppression_failure']);
                $this->handleSessionRescheduled($updated, $oldStartTime, $forceFailure);
            }

            return $this->formatSessionPayload($updated);
        });
    }

    /**
     * Admin: Cancel a live session with explicit reason.
     * Committed atomically with outbox intent through RuntimeEngine coordinator.
     */
    public function cancelSession(int $sessionId, string $reason, int $adminUserId): array {
        return $this->withSessionLock($sessionId, function(array $existing) use ($sessionId, $reason, $adminUserId) {
            // Duplicate cancellation is idempotent: returns existing payload without duplicate revision or events
            if (($existing['status'] ?? '') === 'cancelled') {
                return $this->formatSessionPayload($existing);
            }

            $newRevision = ((int)($existing['revision'] ?? 1)) + 1;
            $cancelled = $this->repo->cancelSession($sessionId, $reason, $adminUserId, $newRevision);
            if (!$cancelled) {
                throw new RuntimeException("Failed to cancel live session #{$sessionId}.");
            }

            $forceFailure = str_contains($reason, 'test_force_suppression_failure');
            $this->handleSessionCancelled($cancelled, $reason, $forceFailure);

            return $this->formatSessionPayload($cancelled);
        });
    }

    /**
     * Admin: Publish recording and learning resources after session.
     */
    public function updateRecordingAndResources(int $sessionId, ?string $recordingUrl, ?string $recordingPasscode, ?array $resources, int $adminUserId): array {
        $existing = $this->repo->findSession($sessionId);
        if (!$existing) {
            throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
        }

        $data = [
            'recording_url'      => $recordingUrl,
            'recording_passcode' => $recordingPasscode,
            'resources'          => $resources,
        ];
        if (!empty($recordingUrl) && $existing['status'] === 'scheduled') {
            $data['status'] = 'completed';
        }

        $updated = $this->repo->updateSession($sessionId, $data);
        return $this->formatSessionPayload($updated);
    }

    /**
     * Admin: Get session detail with full registration and attendance counts.
     */
    public function getSessionDetailForAdmin(int $sessionId): array {
        $session = $this->repo->findSession($sessionId);
        if (!$session) {
            throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
        }

        $registrations = $this->repo->listRegistrations($sessionId);
        $attendance = $this->repo->listAttendance($sessionId);

        $payload = $this->formatSessionPayload($session);
        $payload['registration_count'] = count($registrations);
        $payload['attendance_count'] = count(array_filter($attendance, fn($a) => !empty($a['attended'])));
        $payload['registrations'] = $registrations;
        $payload['attendance'] = $attendance;

        return $payload;
    }

    /**
     * Admin: List sessions with filters.
     */
    public function listSessionsForAdmin(array $filters = []): array {
        $sessions = $this->repo->listSessions($filters);
        return array_map([$this, 'formatSessionPayload'], $sessions);
    }

    /**
     * Admin: Mark verified attendance for a student (separate from registration).
     */
    public function markAttendance(int $sessionId, int $studentId, int $adminUserId, array $data = []): array {
        $session = $this->repo->findSession($sessionId);
        if (!$session) {
            throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
        }

        return $this->repo->markAttendance($sessionId, $studentId, $adminUserId, $data);
    }

    /**
     * Student: List upcoming sessions with strict allowlist.
     * Never exposes meeting credentials, recording URLs, passcodes, or resources.
     */
    public function getUpcomingSessionsForStudent(int $studentId, array $filters = []): array {
        $filters['upcoming_only'] = true;
        if (!isset($filters['status'])) {
            $filters['status'] = ['scheduled', 'live', 'completed'];
        }

        $sessions = $this->repo->listSessions($filters);
        $result = [];

        foreach ($sessions as $session) {
            $isEntitled = $this->isStudentEntitled($studentId, $session);
            $reg = $this->repo->getRegistration((int)$session['id'], $studentId);
            $isRegistered = ($reg && $reg['status'] === 'registered');

            $result[] = $this->formatStudentListingPayload(
                $session,
                $isEntitled,
                $isRegistered,
                $reg ? (int)$reg['id'] : null
            );
        }

        return $result;
    }

    /**
     * Explicit student listing allowlist.
     * Prevents leakage of credentials, join links, recording links, passcodes, and resource payloads.
     */
    public function formatStudentListingPayload(array $session, bool $isEntitled, bool $isRegistered, ?int $regId): array {
        $full = $this->formatSessionPayload($session);
        return [
            'id'                     => (int)$session['id'],
            'title'                  => (string)$session['title'],
            'description'            => $session['description'],
            'program_slug'           => (string)$session['program_slug'],
            'batch_id'               => $session['batch_id'],
            'tutor_name'             => (string)$full['tutor_name'],
            'meeting_provider'       => (string)$session['meeting_provider'],
            'start_time_utc'         => (string)$full['start_time_utc'],
            'end_time_utc'           => (string)$full['end_time_utc'],
            'timezone'               => (string)$full['timezone'],
            'formatted_session_time' => (string)$full['formatted_session_time'],
            'capacity'               => (int)$session['capacity'],
            'registered_count'       => (int)$full['registered_count'],
            'spots_left'             => $full['spots_left'],
            'is_full'                => (bool)$full['is_full'],
            'status'                 => (string)$session['status'],
            'is_entitled'            => $isEntitled,
            'is_registered'          => $isRegistered,
            'registration_id'        => $regId,
            'has_recording'          => !empty($session['recording_url']),
            'has_resources'          => !empty($session['resources_json']),
        ];
    }

    /**
     * Student: Get session detail with explicit allowlist and audience check.
     * Rejects unentitled and wrong-batch students with UnauthorizedAudienceException.
     * Masks meeting credentials unless student is registered and within active join window.
     */
    public function getSessionDetailForStudent(int $sessionId, int $studentId): array {
        $session = $this->repo->findSession($sessionId);
        if (!$session) {
            throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
        }

        // Server-side audience check FIRST - unentitled/wrong-batch students rejected with 403
        $this->validateStudentAudience($studentId, $session);

        $reg = $this->repo->getRegistration($sessionId, $studentId);
        $isRegistered = ($reg && $reg['status'] === 'registered');

        $full = $this->formatSessionPayload($session, $studentId);
        $joinAccess = $this->evaluateJoinLinkAccess($session, $studentId, true, $isRegistered);

        $detail = [
            'id'                     => (int)$session['id'],
            'title'                  => (string)$session['title'],
            'description'            => $session['description'],
            'program_slug'           => (string)$session['program_slug'],
            'batch_id'               => $session['batch_id'],
            'tutor_name'             => (string)$full['tutor_name'],
            'meeting_provider'       => (string)$session['meeting_provider'],
            'start_time_utc'         => (string)$full['start_time_utc'],
            'end_time_utc'           => (string)$full['end_time_utc'],
            'timezone'               => (string)$full['timezone'],
            'formatted_session_time' => (string)$full['formatted_session_time'],
            'capacity'               => (int)$session['capacity'],
            'registered_count'       => (int)$full['registered_count'],
            'spots_left'             => $full['spots_left'],
            'is_full'                => (bool)$full['is_full'],
            'status'                 => (string)$session['status'],
            'is_entitled'            => true,
            'is_registered'          => $isRegistered,
            'registration'           => $reg,
            'join_access'            => $joinAccess,
            'has_recording'          => !empty($session['recording_url']),
            'has_resources'          => !empty($session['resources_json']),
        ];

        // Reveal meeting credentials ONLY if authorized and within active join window
        if ($joinAccess['can_join']) {
            $detail['meeting_link']     = $session['meeting_link'];
            $detail['meeting_id']       = $session['meeting_id'];
            $detail['meeting_passcode'] = $session['meeting_passcode'];
        }

        // Recording and resources: revealed only if published
        if (!empty($session['recording_url'])) {
            $detail['recording_url'] = $session['recording_url'];
            $detail['recording_passcode'] = $session['recording_passcode'];
        }
        if (!empty($session['resources_json'])) {
            $detail['resources'] = json_decode($session['resources_json'], true) ?: [];
        }

        return $detail;
    }

    /**
     * Student: Register for a session with capacity protection, idempotency, and atomic coordination.
     * Both database registration and durable outbox events are committed together through RuntimeEngine.
     */
    public function registerStudent(int $sessionId, int $studentId, string $actionId, array $metadata = []): array {
        if ($sessionId <= 0 || $studentId <= 0) {
            throw new InvalidArgumentException("Valid sessionId and studentId are required.");
        }
        if (empty($actionId)) {
            throw new InvalidArgumentException("Action identity ('action_id') is required for registration.");
        }

        return $this->withSessionLock($sessionId, function(array $session) use ($sessionId, $studentId, $actionId, $metadata) {
            if (($session['status'] ?? '') === 'cancelled') {
                throw new RuntimeException("Cannot register for cancelled live session #{$sessionId}.");
            }

            // Server-side audience and entitlement validation
            $this->validateStudentAudience($studentId, $session);

            // Check existing registration
            $existing = $this->repo->getRegistration($sessionId, $studentId);
            if ($existing) {
                if ($existing['action_id'] === $actionId && $existing['status'] === 'registered') {
                    // Idempotent return of active registration with identical action_id
                    return $existing;
                }
                if ($existing['status'] === 'registered') {
                    throw new DuplicateRegistrationException(
                        "Student #{$studentId} is already registered for live session #{$sessionId}.",
                        $sessionId,
                        $studentId
                    );
                }
            }

            // Check capacity
            $capacity = (int)$session['capacity'];
            if ($capacity > 0) {
                global $wpdb;
                $regTable = $this->repo->getRegistrationsTable();
                $regCount = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$regTable} WHERE session_id = %d AND status = 'registered'",
                    $sessionId
                ));
                if ($regCount >= $capacity) {
                    throw new SessionCapacityExceededException(
                        "Live session has reached maximum capacity of {$capacity} attendees.",
                        $sessionId,
                        $capacity
                    );
                }
            }

            global $wpdb;
            $now = gmdate('Y-m-d H:i:s');
            $metaJson = !empty($metadata) ? json_encode($metadata) : null;

            if ($existing && $existing['status'] === 'cancelled') {
                // Reactivate cancelled registration with incremented generation
                $newGen = ((int)($existing['generation'] ?? 1)) + 1;
                $wpdb->last_error = '';
                $res = $wpdb->update(
                    $this->repo->getRegistrationsTable(),
                    [
                        'status'        => 'registered',
                        'generation'    => $newGen,
                        'action_id'     => $actionId,
                        'registered_at' => $now,
                        'cancelled_at'  => null,
                        'metadata_json' => $metaJson,
                        'updated_at'    => $now,
                    ],
                    ['id' => (int)$existing['id']]
                );
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new RuntimeException("Failed to update registration: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                $reg = $this->repo->getRegistration($sessionId, $studentId);
            } else {
                $wpdb->last_error = '';
                $res = $wpdb->insert($this->repo->getRegistrationsTable(), [
                    'session_id'    => $sessionId,
                    'student_id'    => $studentId,
                    'registered_at' => $now,
                    'status'        => 'registered',
                    'generation'    => 1,
                    'action_id'     => $actionId,
                    'cancelled_at'  => null,
                    'metadata_json' => $metaJson,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                if ($res === false || !empty($wpdb->last_error)) {
                    throw new RuntimeException("Failed to insert registration: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
                $reg = $this->repo->getRegistration($sessionId, $studentId);
            }

            // Test hook for transaction rollback atomicity
            if (!empty($metadata['test_force_outbox_failure'])) {
                throw new RuntimeException("Simulated outbox event insertion failure.");
            }

            // Enqueue transactional outbox events (registration confirmation & scheduled reminder)
            $this->enqueueRegistrationEvents($session, $studentId, $actionId, $reg);

            return $reg;
        });
    }

    /**
     * Student: Cancel registration.
     * Rechecks audience and invalidates reminders atomically.
     */
    public function cancelStudentRegistration(int $sessionId, int $studentId): bool {
        return $this->withSessionLock($sessionId, function(array $session) use ($sessionId, $studentId) {
            // Validate audience: unentitled/wrong-batch students cannot access registration controls
            $this->validateStudentAudience($studentId, $session);

            $existing = $this->repo->getRegistration($sessionId, $studentId);
            if (!$existing || $existing['status'] === 'cancelled') {
                return true; // Idempotent
            }

            $cancelled = $this->repo->cancelRegistration($sessionId, $studentId);
            if ($cancelled) {
                $this->suppressRemindersForStudent($sessionId, $studentId);
            }

            return $cancelled;
        });
    }

    /**
     * Reveal joining link if entitled, registered, and within valid window.
     */
    public function getJoinLinkForStudent(int $sessionId, int $studentId): array {
        $session = $this->repo->findSession($sessionId);
        if (!$session) {
            throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
        }

        // Audience check
        $this->validateStudentAudience($studentId, $session);

        // Registration check
        $reg = $this->repo->getRegistration($sessionId, $studentId);
        if (!$reg || $reg['status'] !== 'registered') {
            throw new UnauthorizedAudienceException("Student #{$studentId} is not registered for session #{$sessionId}.", $studentId, $sessionId, 'not_registered');
        }

        $access = $this->evaluateJoinLinkAccess($session, $studentId, true, true);
        if (!$access['can_join']) {
            return $access;
        }

        return [
            'can_join'         => true,
            'meeting_provider' => $session['meeting_provider'],
            'meeting_link'     => $session['meeting_link'],
            'meeting_id'       => $session['meeting_id'],
            'meeting_passcode' => $session['meeting_passcode'],
            'message'          => 'Joining link is active. You will be redirected to the external conferencing provider.',
        ];
    }

    /**
     * Access protected session recordings and resources.
     */
    public function getRecordingAndResourcesForStudent(int $sessionId, int $studentId): array {
        $session = $this->repo->findSession($sessionId);
        if (!$session) {
            throw new LiveSessionNotFoundException("Live session #{$sessionId} not found.", $sessionId);
        }

        $this->validateStudentAudience($studentId, $session);

        // Recording available only if published or session completed
        if (empty($session['recording_url']) && empty($session['resources_json'])) {
            return [
                'available' => false,
                'message'   => 'Session recording and resources have not yet been published by the instructor.',
            ];
        }

        $resources = !empty($session['resources_json']) ? json_decode($session['resources_json'], true) : [];

        return [
            'available'          => true,
            'session_id'         => $sessionId,
            'title'              => $session['title'],
            'recording_url'      => $session['recording_url'],
            'recording_passcode' => $session['recording_passcode'],
            'resources'          => $resources,
        ];
    }

    /**
     * Validate student program entitlement and cohort/batch match across 5 canonical programs.
     */
    public function validateStudentAudience(int $studentId, array $session): bool {
        if ($studentId <= 0) {
            throw new UnauthorizedAudienceException("Valid student ID is required.", $studentId, (int)($session['id'] ?? 0));
        }

        $programSlug = strtolower(trim((string)($session['program_slug'] ?? 'all')));

        // Canonical Program Entitlement Check
        if ($programSlug === 'all') {
            $hasAny = false;
            foreach (AccessPolicy::CONFIRMED_PRODUCTS as $p) {
                if ($this->entRepo->hasAccess($studentId, $p)) {
                    $hasAny = true;
                    break;
                }
            }
            if (!$hasAny) {
                throw new UnauthorizedAudienceException(
                    "Student #{$studentId} does not hold active entitlement for any canonical CNM program.",
                    $studentId,
                    (int)($session['id'] ?? 0),
                    'no_program_entitlement'
                );
            }
        } else {
            if (!$this->entRepo->hasAccess($studentId, $programSlug)) {
                throw new UnauthorizedAudienceException(
                    "Student #{$studentId} does not hold active entitlement for program [{$programSlug}].",
                    $studentId,
                    (int)($session['id'] ?? 0),
                    'program_unentitled'
                );
            }
        }

        // Cohort / Batch Restriction Check
        $batchId = $session['batch_id'] ?? null;
        if (!empty($batchId)) {
            $studentBatch = get_user_meta($studentId, 'cnm_batch_id', true)
                ?: get_user_meta($studentId, 'cnm_cohort', true)
                ?: get_user_meta($studentId, 'batch_id', true);

            if (empty($studentBatch) || strtolower((string)$studentBatch) !== strtolower((string)$batchId)) {
                throw new UnauthorizedAudienceException(
                    "Student #{$studentId} is in batch [{$studentBatch}], not targeted batch [{$batchId}].",
                    $studentId,
                    (int)($session['id'] ?? 0),
                    'batch_mismatch'
                );
            }
        }

        return true;
    }

    public function isStudentEntitled(int $studentId, array $session): bool {
        try {
            return $this->validateStudentAudience($studentId, $session);
        } catch (UnauthorizedAudienceException $e) {
            return false;
        }
    }

    /**
     * Evaluate whether a student can currently join the session.
     */
    protected function evaluateJoinLinkAccess(array $session, int $studentId, bool $isEntitled, bool $isRegistered): array {
        if (!$isEntitled) {
            return [
                'can_join' => false,
                'status'   => 'unentitled',
                'message'  => 'Active program entitlement is required to join this session.',
            ];
        }

        if (!$isRegistered) {
            return [
                'can_join' => false,
                'status'   => 'not_registered',
                'message'  => 'Registration is required to access the meeting link.',
            ];
        }

        if ($session['status'] === 'cancelled') {
            return [
                'can_join' => false,
                'status'   => 'cancelled',
                'message'  => 'This session has been cancelled: ' . ($session['cancellation_reason'] ?? 'No reason provided.'),
            ];
        }

        $nowUtc = time();
        $startUtc = strtotime($session['start_time'] . ' UTC');
        $endUtc = strtotime($session['end_time'] . ' UTC');
        $windowStartUtc = $startUtc - (self::JOIN_WINDOW_MINUTES_BEFORE * 60);

        if ($nowUtc < $windowStartUtc) {
            $minutesLeft = ceil(($startUtc - $nowUtc) / 60);
            return [
                'can_join'     => false,
                'status'       => 'too_early',
                'message'      => "Joining link will open 15 minutes before session starts (in {$minutesLeft} minutes).",
                'opens_at_utc' => gmdate('Y-m-d H:i:s', $windowStartUtc),
            ];
        }

        if ($nowUtc > $endUtc) {
            return [
                'can_join' => false,
                'status'   => 'session_ended',
                'message'  => 'This session has ended. Check recordings and resources for archive access.',
            ];
        }

        return [
            'can_join' => true,
            'status'   => 'open',
            'message'  => 'Joining link is active.',
        ];
    }

    /**
    /**
     * Enqueue transactional outbox events for registration and reminders.
     * Identities derived from session revision and registration generation.
     */
    protected function enqueueRegistrationEvents(array $session, int $studentId, string $actionId, array $reg): void {
        $sessionId = (int)$session['id'];
        $sessionRevision = (int)($session['revision'] ?? 1);
        $regGen = (int)($reg['generation'] ?? 1);

        $title = (string)$session['title'];
        $startTime = (string)$session['start_time'];
        $startTs = strtotime($startTime . ' UTC');
        $startUtc = gmdate('Y-m-d H:i:s', $startTs);

        $payload = [
            'session_id'              => $sessionId,
            'student_id'              => $studentId,
            'session_revision'        => $sessionRevision,
            'registration_generation' => $regGen,
            'action_id'               => $actionId,
            'title'                   => $title,
            'start_time'              => $startTime,
            'start_time_utc'          => $startUtc,
            'timezone'                => $session['timezone'],
            'meeting_provider'        => $session['meeting_provider'],
        ];

        // 1. Registration Confirmation Event
        $this->outboxService->enqueue(
            $studentId,
            'live_sessions',
            (string)$sessionId,
            $actionId,
            'live_session_registered',
            $payload
        );

        // 2. Scheduled Reminder Event at correct UTC deadline (1 hour prior to start)
        $reminderDeadlineTs = max(time(), $startTs - 3600);
        $reminderScheduledAt = gmdate('Y-m-d H:i:s', $reminderDeadlineTs);
        $reminderActionId = "rem_sess_{$sessionId}_{$studentId}_rev{$sessionRevision}_gen{$regGen}";

        $this->outboxService->enqueue(
            $studentId,
            'live_sessions',
            (string)$sessionId,
            $reminderActionId,
            'live_session_reminder',
            array_merge($payload, [
                'action_id'        => $reminderActionId,
                'reminder_type'    => '1_hour_prior',
                'session_start_ts' => $startTs,
            ]),
            ['scheduled_at' => $reminderScheduledAt]
        );
    }

    /**
     * Handle rescheduling: invalidate obsolete reminders and safely create replacements.
     * Strictly checks every invalidation write and rolls back on failure.
     */
    protected function handleSessionRescheduled(array $session, string $oldStartTime, bool $forceFailure = false): void {
        $sessionId = (int)$session['id'];
        $sessionRevision = (int)($session['revision'] ?? 1);

        if ($forceFailure) {
            throw new RuntimeException("Simulated reminder suppression SQL failure during rescheduling.");
        }

        // Invalidate obsolete reminders (pending or retryable) with checked write
        $this->suppressRemindersForSession($sessionId);

        $registrations = $this->repo->listRegistrations($sessionId, ['status' => 'registered']);
        $newStartTs = strtotime($session['start_time'] . ' UTC');
        $reminderDeadlineTs = max(time(), $newStartTs - 3600);
        $reminderScheduledAt = gmdate('Y-m-d H:i:s', $reminderDeadlineTs);

        foreach ($registrations as $reg) {
            $studentId = (int)$reg['student_id'];
            $regGen = (int)($reg['generation'] ?? 1);

            $reschedActionId = "resched_sess_{$sessionId}_{$studentId}_rev{$sessionRevision}";
            $this->outboxService->enqueue(
                $studentId,
                'live_sessions',
                (string)$sessionId,
                $reschedActionId,
                'live_session_rescheduled',
                [
                    'session_id'       => $sessionId,
                    'student_id'       => $studentId,
                    'session_revision' => $sessionRevision,
                    'title'            => $session['title'],
                    'old_start_time'   => $oldStartTime,
                    'new_start_time'   => $session['start_time'],
                    'timezone'         => $session['timezone'],
                ]
            );

            // Enqueue replacement reminder safely with revision and generation identity
            $newReminderActionId = "rem_sess_{$sessionId}_{$studentId}_rev{$sessionRevision}_gen{$regGen}";
            $this->outboxService->enqueue(
                $studentId,
                'live_sessions',
                (string)$sessionId,
                $newReminderActionId,
                'live_session_reminder',
                [
                    'session_id'              => $sessionId,
                    'student_id'              => $studentId,
                    'session_revision'        => $sessionRevision,
                    'registration_generation' => $regGen,
                    'action_id'               => $newReminderActionId,
                    'title'                   => $session['title'],
                    'start_time'              => $session['start_time'],
                    'start_time_utc'          => gmdate('Y-m-d H:i:s', $newStartTs),
                    'timezone'                => $session['timezone'],
                    'meeting_provider'        => $session['meeting_provider'],
                    'reminder_type'           => '1_hour_prior',
                    'session_start_ts'        => $newStartTs,
                ],
                ['scheduled_at' => $reminderScheduledAt]
            );
        }
    }

    /**
     * Handle cancellation: notify registered students and cancel pending reminders.
     * Strictly checks every invalidation write and rolls back on failure.
     */
    protected function handleSessionCancelled(array $session, string $reason, bool $forceFailure = false): void {
        $sessionId = (int)$session['id'];
        $sessionRevision = (int)($session['revision'] ?? 1);

        if ($forceFailure) {
            throw new RuntimeException("Simulated reminder suppression SQL failure during session cancellation.");
        }

        // Cancel any pending or retryable scheduled reminders in outbox with checked write
        $this->suppressRemindersForSession($sessionId);

        $registrations = $this->repo->listRegistrations($sessionId, ['status' => 'registered']);

        foreach ($registrations as $reg) {
            $studentId = (int)$reg['student_id'];
            $cancelActionId = "sess_cancel_{$sessionId}_{$studentId}_rev{$sessionRevision}";

            $this->outboxService->enqueue(
                $studentId,
                'live_sessions',
                (string)$sessionId,
                $cancelActionId,
                'live_session_cancelled',
                [
                    'session_id'          => $sessionId,
                    'student_id'          => $studentId,
                    'session_revision'    => $sessionRevision,
                    'title'               => $session['title'],
                    'cancellation_reason' => $reason,
                    'cancelled_at'        => $session['cancelled_at'] ?? gmdate('Y-m-d H:i:s'),
                ]
            );
        }
    }

    protected function suppressRemindersForStudent(int $sessionId, int $studentId): void {
        global $wpdb;
        $tOutbox = $this->outboxService->getTableName();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->last_error = '';
        $res = $wpdb->query($wpdb->prepare(
            "UPDATE {$tOutbox} SET status = 'cancelled', updated_at = %s
             WHERE student_id = %d AND tool_type = 'live_sessions' AND tool_key = %s AND event_type = 'live_session_reminder' AND status IN ('pending', 'retryable')",
            $now,
            $studentId,
            (string)$sessionId
        ));
        if ($res === false || !empty($wpdb->last_error)) {
            throw new RuntimeException("Failed to suppress student reminder outbox events: " . ($wpdb->last_error ?: 'Unknown DB error'));
        }
    }

    protected function suppressRemindersForSession(int $sessionId): void {
        global $wpdb;
        $tOutbox = $this->outboxService->getTableName();
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->last_error = '';
        $res = $wpdb->query($wpdb->prepare(
            "UPDATE {$tOutbox} SET status = 'cancelled', updated_at = %s
             WHERE tool_type = 'live_sessions' AND tool_key = %s AND event_type = 'live_session_reminder' AND status IN ('pending', 'retryable')",
            $now,
            (string)$sessionId
        ));
        if ($res === false || !empty($wpdb->last_error)) {
            throw new RuntimeException("Failed to suppress session reminder outbox events: " . ($wpdb->last_error ?: 'Unknown DB error'));
        }
    }
    /**
     * Standardize session output formatting with robust timezone handling.
     */
    public function formatSessionPayload(array $session, ?int $studentId = null): array {
        $tzSource = !empty($session['timezone']) ? $session['timezone'] : 'Asia/Kolkata';

        $startUtc = new DateTime($session['start_time'] . ' UTC', new DateTimeZone('UTC'));
        $endUtc = new DateTime($session['end_time'] . ' UTC', new DateTimeZone('UTC'));

        // Target timezone for session display
        try {
            $sessionTz = new DateTimeZone($tzSource);
        } catch (\Exception $e) {
            $sessionTz = new DateTimeZone('Asia/Kolkata');
        }

        $startSessionTz = clone $startUtc;
        $startSessionTz->setTimezone($sessionTz);
        $endSessionTz = clone $endUtc;
        $endSessionTz->setTimezone($sessionTz);

        $tutorId = (int)$session['tutor_id'];
        $tutorUser = get_userdata($tutorId);
        $tutorName = $tutorUser ? $tutorUser->display_name : "Tutor #{$tutorId}";

        $providerMeta = !empty($session['provider_metadata'])
            ? (is_array($session['provider_metadata']) ? $session['provider_metadata'] : json_decode($session['provider_metadata'], true))
            : LiveSessionRepository::getDefaultProviderMetadata($session['meeting_provider'] ?? 'external');

        $resources = !empty($session['resources_json'])
            ? (is_array($session['resources_json']) ? $session['resources_json'] : json_decode($session['resources_json'], true))
            : [];

        // Capacity & spots left
        $capacity = (int)$session['capacity'];
        global $wpdb;
        $regTable = $this->repo->getRegistrationsTable();
        $regCount = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$regTable} WHERE session_id = %d AND status = 'registered'",
            (int)$session['id']
        ));
        $spotsLeft = $capacity > 0 ? max(0, $capacity - $regCount) : null;

        return [
            'id'                     => (int)$session['id'],
            'title'                  => $session['title'],
            'description'            => $session['description'],
            'program_slug'           => $session['program_slug'],
            'batch_id'               => $session['batch_id'],
            'tutor_id'               => $tutorId,
            'tutor_name'             => $tutorName,
            'meeting_provider'       => $session['meeting_provider'],
            'meeting_link'           => $session['meeting_link'],
            'meeting_id'             => $session['meeting_id'],
            'meeting_passcode'       => $session['meeting_passcode'],
            'start_time_utc'         => $startUtc->format('Y-m-d\TH:i:s\Z'),
            'end_time_utc'           => $endUtc->format('Y-m-d\TH:i:s\Z'),
            'start_time_wall'        => $startSessionTz->format('Y-m-d\TH:i:s'),
            'end_time_wall'          => $endSessionTz->format('Y-m-d\TH:i:s'),
            'timezone'               => $tzSource,
            'formatted_session_time' => $startSessionTz->format('d M Y, h:i A') . ' - ' . $endSessionTz->format('h:i A T'),
            'capacity'               => $capacity,
            'revision'               => (int)($session['revision'] ?? 1),
            'registered_count'       => $regCount,
            'spots_left'             => $spotsLeft,
            'is_full'                => ($capacity > 0 && $regCount >= $capacity),
            'status'                 => $session['status'],
            'recording_url'          => $session['recording_url'],
            'recording_passcode'     => $session['recording_passcode'],
            'resources'              => $resources,
            'cancellation_reason'    => $session['cancellation_reason'],
            'cancelled_at'           => $session['cancelled_at'],
            'provider_metadata'      => $providerMeta,
            'created_at'             => $session['created_at'],
            'updated_at'             => $session['updated_at'],
        ];
    }
}
