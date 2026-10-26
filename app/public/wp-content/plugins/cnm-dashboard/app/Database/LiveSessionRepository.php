<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use InvalidArgumentException;
use RuntimeException;
use wpdb;

class LiveSessionRepository {
    protected wpdb $wpdb;
    protected string $tSessions;
    protected string $tRegistrations;
    protected string $tAttendance;

    public function __construct(?wpdb $wpdb = null) {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->tSessions = $this->wpdb->prefix . 'cnm_live_sessions';
        $this->tRegistrations = $this->wpdb->prefix . 'cnm_live_session_registrations';
        $this->tAttendance = $this->wpdb->prefix . 'cnm_live_session_attendance';
    }

    public function getSessionsTable(): string {
        return $this->tSessions;
    }

    public function getRegistrationsTable(): string {
        return $this->tRegistrations;
    }

    public function getAttendanceTable(): string {
        return $this->tAttendance;
    }

    /**
     * Validate and parse a wall-clock datetime string in a given timezone into UTC SQL format.
     */
    public static function parseWallClockToUtc(string $timeString, string $timezone): string {
        $validTzs = \DateTimeZone::listIdentifiers();
        if (!in_array($timezone, $validTzs, true)) {
            throw new InvalidArgumentException("Invalid IANA timezone identifier: '{$timezone}'.");
        }

        try {
            $tz = new \DateTimeZone($timezone);
            // Remove any trailing Z or offset if mistakenly passed, treating as wall-clock in $tz
            $clean = preg_replace('/(\+|-)\d{2}:\d{2}$/', '', rtrim($timeString, 'Z'));
            $clean = str_replace('T', ' ', trim($clean));
            $dt = new \DateTime($clean, $tz);
            $dt->setTimezone(new \DateTimeZone('UTC'));
            return $dt->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            throw new InvalidArgumentException("Failed to parse wall-clock time '{$timeString}' in timezone '{$timezone}': " . $e->getMessage());
        }
    }

    /**
     * Convert stored UTC datetime string to wall-clock time string in specified timezone.
     */
    public static function convertUtcToWallClock(string $utcTimeString, string $timezone, string $format = 'Y-m-d H:i:s'): string {
        $validTzs = \DateTimeZone::listIdentifiers();
        if (!in_array($timezone, $validTzs, true)) {
            throw new InvalidArgumentException("Invalid IANA timezone identifier: '{$timezone}'.");
        }

        try {
            $dt = new \DateTime($utcTimeString . ' UTC', new \DateTimeZone('UTC'));
            $dt->setTimezone(new \DateTimeZone($timezone));
            return $dt->format($format);
        } catch (\Exception $e) {
            throw new InvalidArgumentException("Failed to convert UTC time '{$utcTimeString}' to timezone '{$timezone}': " . $e->getMessage());
        }
    }

    /**
     * Create a new Live Session.
     */
    public function createSession(array $data): array {
        if (empty($data['title'])) {
            throw new InvalidArgumentException("Session title is required.");
        }
        if (empty($data['tutor_id']) || (int)$data['tutor_id'] <= 0) {
            throw new InvalidArgumentException("A valid tutor_id is required.");
        }
        if (empty($data['meeting_link'])) {
            throw new InvalidArgumentException("Meeting link is required.");
        }
        if (empty($data['start_time']) || empty($data['end_time'])) {
            throw new InvalidArgumentException("Session start_time and end_time are required.");
        }

        $timezone = !empty($data['timezone']) ? sanitize_text_field($data['timezone']) : 'Asia/Kolkata';
        $validTzs = \DateTimeZone::listIdentifiers();
        if (!in_array($timezone, $validTzs, true)) {
            throw new InvalidArgumentException("Invalid IANA timezone identifier: '{$timezone}'.");
        }

        $now = gmdate('Y-m-d H:i:s');
        $startTime = self::parseWallClockToUtc((string)$data['start_time'], $timezone);
        $endTime = self::parseWallClockToUtc((string)$data['end_time'], $timezone);

        if ($endTime <= $startTime) {
            throw new InvalidArgumentException("Session end_time must be after start_time.");
        }

        $provider = !empty($data['meeting_provider']) ? sanitize_text_field($data['meeting_provider']) : 'external';
        $timezone = !empty($data['timezone']) ? sanitize_text_field($data['timezone']) : 'Asia/Kolkata';
        $capacity = isset($data['capacity']) ? max(0, (int)$data['capacity']) : 0;
        $programSlug = !empty($data['program_slug']) ? sanitize_text_field(strtolower($data['program_slug'])) : 'all';
        $batchId = !empty($data['batch_id']) ? sanitize_text_field($data['batch_id']) : null;
        $createdBy = !empty($data['created_by']) ? (int)$data['created_by'] : (int)$data['tutor_id'];

        $providerMetadata = isset($data['provider_metadata']) && is_array($data['provider_metadata'])
            ? json_encode($data['provider_metadata'])
            : ($data['provider_metadata'] ?? json_encode(self::getDefaultProviderMetadata($provider)));

        $resourcesJson = isset($data['resources']) && is_array($data['resources'])
            ? json_encode($data['resources'])
            : ($data['resources_json'] ?? null);

        $row = [
            'title'             => sanitize_text_field($data['title']),
            'description'       => !empty($data['description']) ? wp_kses_post($data['description']) : null,
            'program_slug'      => $programSlug,
            'batch_id'          => $batchId,
            'tutor_id'          => (int)$data['tutor_id'],
            'meeting_provider'  => $provider,
            'meeting_link'      => esc_url_raw($data['meeting_link']),
            'meeting_id'        => !empty($data['meeting_id']) ? sanitize_text_field($data['meeting_id']) : null,
            'meeting_passcode'  => !empty($data['meeting_passcode']) ? sanitize_text_field($data['meeting_passcode']) : null,
            'start_time'        => $startTime,
            'end_time'          => $endTime,
            'timezone'          => $timezone,
            'capacity'          => $capacity,
            'revision'          => isset($data['revision']) ? (int)$data['revision'] : 1,
            'status'            => 'scheduled',
            'recording_url'     => !empty($data['recording_url']) ? esc_url_raw($data['recording_url']) : null,
            'recording_passcode'=> !empty($data['recording_passcode']) ? sanitize_text_field($data['recording_passcode']) : null,
            'resources_json'    => $resourcesJson,
            'provider_metadata' => $providerMetadata,
            'created_by'        => $createdBy,
            'created_at'        => $now,
            'updated_at'        => $now,
        ];

        $this->wpdb->last_error = '';
        $res = $this->wpdb->insert($this->tSessions, $row);
        if ($res === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Database error creating live session: " . $this->wpdb->last_error);
        }

        $id = (int)$this->wpdb->insert_id;
        return $this->findSession($id);
    }

    /**
     * Find a live session by ID.
     */
    public function findSession(int $id): ?array {
        if ($id <= 0) return null;
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tSessions} WHERE id = %d LIMIT 1",
            $id
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Update an existing session.
     */
    public function updateSession(int $id, array $data): ?array {
        $existing = $this->findSession($id);
        if (!$existing) {
            return null;
        }

        $update = [];
        if (isset($data['title'])) $update['title'] = sanitize_text_field($data['title']);
        if (array_key_exists('description', $data)) $update['description'] = $data['description'] !== null ? wp_kses_post($data['description']) : null;
        if (isset($data['program_slug'])) $update['program_slug'] = sanitize_text_field(strtolower($data['program_slug']));
        if (array_key_exists('batch_id', $data)) $update['batch_id'] = $data['batch_id'] !== null ? sanitize_text_field($data['batch_id']) : null;
        if (isset($data['tutor_id'])) $update['tutor_id'] = (int)$data['tutor_id'];
        if (isset($data['meeting_provider'])) $update['meeting_provider'] = sanitize_text_field($data['meeting_provider']);
        if (isset($data['meeting_link'])) $update['meeting_link'] = esc_url_raw($data['meeting_link']);
        if (array_key_exists('meeting_id', $data)) $update['meeting_id'] = $data['meeting_id'] !== null ? sanitize_text_field($data['meeting_id']) : null;
        if (array_key_exists('meeting_passcode', $data)) $update['meeting_passcode'] = $data['meeting_passcode'] !== null ? sanitize_text_field($data['meeting_passcode']) : null;
        $targetTimezone = isset($data['timezone']) ? sanitize_text_field($data['timezone']) : ($existing['timezone'] ?? 'Asia/Kolkata');
        $validTzs = \DateTimeZone::listIdentifiers();
        if (!in_array($targetTimezone, $validTzs, true)) {
            throw new InvalidArgumentException("Invalid IANA timezone identifier: '{$targetTimezone}'.");
        }
        if (isset($data['timezone'])) {
            $update['timezone'] = $targetTimezone;
        }

        $effectiveStartTime = $existing['start_time'];
        $effectiveEndTime = $existing['end_time'];

        if (isset($data['start_time'])) {
            $effectiveStartTime = self::parseWallClockToUtc((string)$data['start_time'], $targetTimezone);
            $update['start_time'] = $effectiveStartTime;
        }

        if (isset($data['end_time'])) {
            $effectiveEndTime = self::parseWallClockToUtc((string)$data['end_time'], $targetTimezone);
            $update['end_time'] = $effectiveEndTime;
        }

        if ($effectiveEndTime <= $effectiveStartTime) {
            throw new InvalidArgumentException("Session end_time must be after start_time.");
        }
        if (isset($data['capacity'])) $update['capacity'] = max(0, (int)$data['capacity']);
        if (isset($data['revision'])) $update['revision'] = (int)$data['revision'];
        if (isset($data['status'])) $update['status'] = sanitize_text_field($data['status']);

        if (array_key_exists('recording_url', $data)) $update['recording_url'] = $data['recording_url'] !== null ? esc_url_raw($data['recording_url']) : null;
        if (array_key_exists('recording_passcode', $data)) $update['recording_passcode'] = $data['recording_passcode'] !== null ? sanitize_text_field($data['recording_passcode']) : null;
        if (array_key_exists('resources', $data)) {
            $update['resources_json'] = is_array($data['resources']) ? json_encode($data['resources']) : null;
        } elseif (array_key_exists('resources_json', $data)) {
            $update['resources_json'] = $data['resources_json'];
        }

        if (array_key_exists('provider_metadata', $data)) {
            $update['provider_metadata'] = is_array($data['provider_metadata']) ? json_encode($data['provider_metadata']) : $data['provider_metadata'];
        }

        $update['updated_at'] = gmdate('Y-m-d H:i:s');

        $this->wpdb->last_error = '';
        $res = $this->wpdb->update($this->tSessions, $update, ['id' => $id]);
        if ($res === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Database error updating live session: " . $this->wpdb->last_error);
        }

        return $this->findSession($id);
    }

    /**
     * Cancel a session.
     */
    public function cancelSession(int $id, string $reason, int $cancelledBy, ?int $newRevision = null): ?array {
        $existing = $this->findSession($id);
        if (!$existing) {
            return null;
        }

        $now = gmdate('Y-m-d H:i:s');
        $revision = $newRevision !== null ? $newRevision : (((int)($existing['revision'] ?? 1)) + 1);
        $res = $this->wpdb->update(
            $this->tSessions,
            [
                'status'              => 'cancelled',
                'cancellation_reason' => sanitize_text_field($reason),
                'cancelled_at'        => $now,
                'cancelled_by'        => $cancelledBy,
                'revision'            => $revision,
                'updated_at'          => $now,
            ],
            ['id' => $id]
        );

        if ($res === false) {
            throw new RuntimeException("Database error cancelling session: " . $this->wpdb->last_error);
        }

        return $this->findSession($id);
    }

    /**
     * List sessions with optional filters.
     */
    public function listSessions(array $filters = []): array {
        $where = ["1=1"];
        $params = [];

        if (!empty($filters['status'])) {
            if (is_array($filters['status'])) {
                $placeholders = implode(',', array_fill(0, count($filters['status']), '%s'));
                $where[] = "status IN ($placeholders)";
                foreach ($filters['status'] as $s) {
                    $params[] = $s;
                }
            } else {
                $where[] = "status = %s";
                $params[] = $filters['status'];
            }
        }

        if (!empty($filters['program_slug']) && $filters['program_slug'] !== 'all') {
            $where[] = "(program_slug = %s OR program_slug = 'all')";
            $params[] = $filters['program_slug'];
        }

        if (!empty($filters['batch_id'])) {
            $where[] = "(batch_id = %s OR batch_id IS NULL)";
            $params[] = $filters['batch_id'];
        }

        if (!empty($filters['tutor_id'])) {
            $where[] = "tutor_id = %d";
            $params[] = (int)$filters['tutor_id'];
        }

        if (!empty($filters['upcoming_only'])) {
            $where[] = "(end_time >= %s OR recording_url IS NOT NULL OR resources_json IS NOT NULL)";
            $params[] = gmdate('Y-m-d H:i:s');
        }

        if (!empty($filters['from_time'])) {
            $where[] = "start_time >= %s";
            $params[] = gmdate('Y-m-d H:i:s', strtotime($filters['from_time']));
        }

        if (!empty($filters['to_time'])) {
            $where[] = "end_time <= %s";
            $params[] = gmdate('Y-m-d H:i:s', strtotime($filters['to_time']));
        }

        $order = !empty($filters['order']) && strtoupper($filters['order']) === 'DESC' ? 'DESC' : 'ASC';
        $sql = "SELECT * FROM {$this->tSessions} WHERE " . implode(' AND ', $where) . " ORDER BY start_time {$order}";

        if (!empty($filters['limit'])) {
            $sql .= " LIMIT " . (int)$filters['limit'];
        }

        if (!empty($params)) {
            $sql = $this->wpdb->prepare($sql, $params);
        }

        $rows = $this->wpdb->get_results($sql, ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Atomically register a student for a session with capacity protection and idempotency.
     */
    public function registerStudent(int $sessionId, int $studentId, string $actionId, array $metadata = []): array {
        if ($sessionId <= 0 || $studentId <= 0) {
            throw new InvalidArgumentException("Valid sessionId and studentId are required.");
        }
        if (empty($actionId)) {
            throw new InvalidArgumentException("Action identity ('action_id') is required for registration.");
        }

        $lockKey = "cnm_live_cap_{$sessionId}";
        $lockAcquired = (int)$this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 10)", $lockKey));
        if ($lockAcquired !== 1) {
            throw new RuntimeException("Failed to acquire capacity lock for live session #{$sessionId}.");
        }

        try {
            $session = $this->findSession($sessionId);
            if (!$session) {
                throw new InvalidArgumentException("Live session #{$sessionId} not found.");
            }

            if ($session['status'] === 'cancelled') {
                throw new InvalidArgumentException("Cannot register for a cancelled session.");
            }

            // Check existing registration
            $existing = $this->getRegistration($sessionId, $studentId);
            if ($existing) {
                // If identical action_id, idempotent return
                if ($existing['action_id'] === $actionId && $existing['status'] === 'registered') {
                    return $existing;
                }
                if ($existing['status'] === 'registered') {
                    // Conflicting attempt or already registered
                    throw new RuntimeException("Student #{$studentId} is already registered for session #{$sessionId}.");
                }
            }

            // Check capacity
            $capacity = (int)$session['capacity'];
            if ($capacity > 0) {
                $registeredCount = (int)$this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM {$this->tRegistrations} WHERE session_id = %d AND status = 'registered'",
                    $sessionId
                ));

                if ($registeredCount >= $capacity) {
                    throw new RuntimeException("Live session has reached maximum capacity of {$capacity} attendees.");
                }
            }

            $now = gmdate('Y-m-d H:i:s');
            $metaJson = !empty($metadata) ? json_encode($metadata) : null;

            if ($existing) {
                // Reactivate previously cancelled registration with incremented generation
                $newGen = ((int)($existing['generation'] ?? 1)) + 1;
                $this->wpdb->last_error = '';
                $res = $this->wpdb->update(
                    $this->tRegistrations,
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
                if ($res === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Database error reactivating registration: " . $this->wpdb->last_error);
                }
                return $this->getRegistration($sessionId, $studentId);
            }

            $this->wpdb->last_error = '';
            $res = $this->wpdb->insert($this->tRegistrations, [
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

            if ($res === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Database error registering student: " . $this->wpdb->last_error);
            }

            return $this->getRegistration($sessionId, $studentId);
        } finally {
            $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        }
    }

    /**
     * Cancel a student's registration.
     */
    public function cancelRegistration(int $sessionId, int $studentId): bool {
        $now = gmdate('Y-m-d H:i:s');
        $this->wpdb->last_error = '';
        $res = $this->wpdb->update(
            $this->tRegistrations,
            [
                'status'       => 'cancelled',
                'cancelled_at' => $now,
                'updated_at'   => $now,
            ],
            [
                'session_id' => $sessionId,
                'student_id' => $studentId,
            ]
        );
        if ($res === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Database error cancelling registration: " . $this->wpdb->last_error);
        }
        return true;
    }

    /**
     * Get a student's registration for a session.
     */
    public function getRegistration(int $sessionId, int $studentId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tRegistrations} WHERE session_id = %d AND student_id = %d LIMIT 1",
            $sessionId,
            $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * List registrations for a session with student user details.
     */
    public function listRegistrations(int $sessionId, array $filters = []): array {
        $where = ["r.session_id = %d"];
        $params = [$sessionId];

        if (!empty($filters['status'])) {
            $where[] = "r.status = %s";
            $params[] = $filters['status'];
        }

        $sql = "SELECT r.*, u.user_email, u.display_name,
                       m.meta_value as phone_number,
                       att.attended, att.joined_at, att.duration_minutes
                FROM {$this->tRegistrations} r
                JOIN {$this->wpdb->users} u ON u.ID = r.student_id
                LEFT JOIN {$this->wpdb->usermeta} m ON m.user_id = r.student_id AND m.meta_key = 'phone_number'
                LEFT JOIN {$this->tAttendance} att ON att.session_id = r.session_id AND att.student_id = r.student_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY r.registered_at ASC";

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Mark or update attendance for a student (separate from registration).
     */
    public function markAttendance(int $sessionId, int $studentId, int $markedBy, array $data = []): array {
        if ($sessionId <= 0 || $studentId <= 0 || $markedBy <= 0) {
            throw new InvalidArgumentException("Valid sessionId, studentId and markedBy are required.");
        }

        $now = gmdate('Y-m-d H:i:s');
        $attended = isset($data['attended']) ? (int)(bool)$data['attended'] : 1;

        // Separate attendance marking time from actual joining/leaving times.
        // Unknown attendance timestamps remain null. Never fabricate $now.
        $joinedAt = (!empty($data['joined_at']) && trim((string)$data['joined_at']) !== '')
            ? gmdate('Y-m-d H:i:s', strtotime((string)$data['joined_at']))
            : null;

        $leftAt = (!empty($data['left_at']) && trim((string)$data['left_at']) !== '')
            ? gmdate('Y-m-d H:i:s', strtotime((string)$data['left_at']))
            : null;

        $duration = isset($data['duration_minutes']) ? max(0, (int)$data['duration_minutes']) : null;
        $notes = !empty($data['notes']) ? sanitize_textarea_field($data['notes']) : null;

        $existing = $this->getAttendance($sessionId, $studentId);
        if ($existing) {
            $res = $this->wpdb->update(
                $this->tAttendance,
                [
                    'attended'         => $attended,
                    'joined_at'        => $joinedAt,
                    'left_at'          => $leftAt,
                    'duration_minutes' => $duration,
                    'marked_by'        => $markedBy,
                    'marked_at'        => $now,
                    'notes'            => $notes,
                    'updated_at'       => $now,
                ],
                ['id' => (int)$existing['id']]
            );
            if ($res === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Database error updating attendance: " . ($this->wpdb->last_error ?: 'Unknown database error'));
            }
        } else {
            $res = $this->wpdb->insert($this->tAttendance, [
                'session_id'       => $sessionId,
                'student_id'       => $studentId,
                'attended'         => $attended,
                'joined_at'        => $joinedAt,
                'left_at'          => $leftAt,
                'duration_minutes' => $duration,
                'marked_by'        => $markedBy,
                'marked_at'        => $now,
                'notes'            => $notes,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            if ($res === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Database error saving attendance: " . ($this->wpdb->last_error ?: 'Unknown database error'));
            }
        }

        return $this->getAttendance($sessionId, $studentId);
    }

    /**
     * Get attendance record for a student in a session.
     */
    public function getAttendance(int $sessionId, int $studentId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tAttendance} WHERE session_id = %d AND student_id = %d LIMIT 1",
            $sessionId,
            $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * List all attendance records for a session.
     */
    public function listAttendance(int $sessionId): array {
        $sql = "SELECT a.*, u.user_email, u.display_name,
                       m.meta_value as phone_number,
                       r.registered_at
                FROM {$this->tAttendance} a
                JOIN {$this->wpdb->users} u ON u.ID = a.student_id
                LEFT JOIN {$this->wpdb->usermeta} m ON m.user_id = a.student_id AND m.meta_key = 'phone_number'
                LEFT JOIN {$this->tRegistrations} r ON r.session_id = a.session_id AND r.student_id = a.student_id
                WHERE a.session_id = %d
                ORDER BY a.marked_at DESC";

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $sessionId), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Default provider metadata explicitly outlining unavailable features.
     */
    public static function getDefaultProviderMetadata(string $provider): array {
        return [
            'provider'                  => $provider,
            'supports_direct_join_url'  => true,
            'supports_custom_passcode'  => true,
            'unavailable_capabilities'  => [
                'native_in_browser_audio_video' => 'Not implemented. Direct external conferencing redirection is used.',
                'automated_cloud_recording_sync' => 'Not implemented. Cloud recordings must be manually published via admin console.',
                'automated_attendance_webhooks'  => 'Not implemented. Attendance must be marked explicitly via admin attendance roster.',
                'host_meeting_lifecycle_control' => 'Not implemented. Meeting lifecycle (start/end) is managed within the external conferencing provider.'
            ],
            'requires_manual_attendance'       => true,
            'requires_manual_recording_upload' => true,
        ];
    }
}
