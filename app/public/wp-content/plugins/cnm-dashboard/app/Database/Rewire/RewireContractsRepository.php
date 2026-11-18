<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Rewire;

use RuntimeException;

/**
 * Repository for REWIRE Slice 7: Circle of Control worksheet, pauseable reset sessions,
 * study-pattern bug tracker, and explicit opt-in immutable mentor snapshots.
 *
 * Private student data lives in the same per-student workspace state as Slice 6
 * (`wp_cnm_universal_tool_states`, tool_type = 'rewire_workspace'), so one monotonic
 * revision guards every private edit. Mentor snapshots live in
 * `wp_cnm_rewire_mentor_snapshots` and are deep copies: later private edits never touch them.
 *
 * Invariants:
 * - Zero constructor DDL; all writes fail closed when canonical schema is missing.
 * - Replay is checked (inside the per-student lock) BEFORE revision checks; the payload
 *   hash is computed from the raw normalized input BEFORE any server-side mutation.
 * - Snapshot rows are never rewritten except for the `status` column (shared -> revoked).
 */
class RewireContractsRepository extends RewireWorkspaceRepository
{
    public const MAX_WORRIES     = 30;
    public const MAX_BUGS        = 100;
    public const MAX_RESET_ITEMS = 30;

    /** Sections a student may opt in to share. Deep reflections are never shareable. */
    public const SHAREABLE_SECTIONS = ['circle_of_control', 'study_bugs', 'learning_ledger', 'daily_wins', 'mvd'];

    protected const PROTECTED_STUDENT_IDS = [95, 96, 4657];

    public function getSnapshotTable(): string
    {
        return $this->wpdb->prefix . 'cnm_rewire_mentor_snapshots';
    }

    public function assertSchemaReady(): void
    {
        parent::assertSchemaReady();
        if (!$this->tableExists($this->getSnapshotTable())) {
            throw new RuntimeException("Database table {$this->getSnapshotTable()} does not exist. Spine schema missing.", 500);
        }
    }

    /**
     * Generic private-state mutation: replay -> revision guard -> mutate -> persist, under lock.
     *
     * @param callable $mutator function(array &$state, int $newRevision): array{result: array, sync?: array}
     */
    protected function mutate(int $studentId, string $op, array $input, array $options, callable $mutator): array
    {
        if ($studentId <= 0) {
            throw new RuntimeException('Invalid student ID', 400);
        }
        $this->assertSchemaReady();

        $actionId    = (string) ($options['action_id'] ?? $input['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => $op, 'payload' => $input]);

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);

            // 1. Replay first (never conflicts on revision), then hash mismatch -> 409.
            if ($actionId !== '' && isset($state['action_ledger'][$actionId])) {
                $existing = $state['action_ledger'][$actionId];
                if (!empty($existing['payload_hash']) && $existing['payload_hash'] !== $payloadHash) {
                    throw new RuntimeException("Conflict: Action ID '{$actionId}' was already submitted with a different payload.", 409);
                }
                $data = is_array($existing['data'] ?? null) ? $existing['data'] : [];
                $data['idempotent_replay'] = true;
                return $data;
            }

            // 2. Stale-tab guard.
            $currentRevision = (int) ($state['revision'] ?? 1);
            $expected = $this->readExpectedRevision($options, $input);
            if ($expected !== null && $expected !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expected}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            // 3. Mutate.
            $newRevision = $currentRevision + 1;
            $out    = $mutator($state, $newRevision);
            $result = $out['result'];
            $result['revision'] = $newRevision;

            $state['revision']      = $newRevision;
            $state['last_saved_at'] = current_time('mysql');

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at'  => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data'         => $result,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);

            if (!empty($out['sync']) && is_array($out['sync'])) {
                [$uid, $type, $title, $payload] = $out['sync'];
                $this->syncToRewireEntriesTable($studentId, (string) $uid, (string) $type, (string) $title, (array) $payload, $actionId);
            }

            return $result;
        } finally {
            $this->releaseLock($lock);
        }
    }

    protected function readExpectedRevision(array $options, array $input): ?int
    {
        foreach ([$options['expected_revision'] ?? null, $input['expected_revision'] ?? null] as $candidate) {
            if ($candidate !== null && $candidate !== '') {
                return (int) $candidate;
            }
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Circle of Control
    // -------------------------------------------------------------------------

    public function saveCircleOfControl(int $studentId, array $clean, array $options = []): array
    {
        return $this->mutate($studentId, 'save_circle_of_control', $clean, $options, function (array &$state) use ($clean, $studentId): array {
            $circle = [
                'worries'     => array_slice(array_values((array) ($clean['worries'] ?? [])), 0, self::MAX_WORRIES),
                'reflection'  => (string) ($clean['reflection'] ?? ''),
                'last_updated' => current_time('mysql'),
            ];
            $state['circle_of_control'] = $circle;
            return [
                'result' => ['circle_of_control' => $circle],
                'sync'   => ['circle_' . $studentId, 'circle_of_control', 'Circle of Control', $circle],
            ];
        });
    }

    // -------------------------------------------------------------------------
    // Study-pattern bug tracker
    // -------------------------------------------------------------------------

    public function addStudyBug(int $studentId, array $clean, array $options = []): array
    {
        return $this->mutate($studentId, 'add_study_bug', $clean, $options, function (array &$state) use ($clean): array {
            $bug = $clean;
            $bug['bug_id']     = 'bug_' . wp_generate_uuid4();
            $bug['status']     = 'open';
            $bug['logged_at']  = current_time('mysql');
            $bug['updated_at'] = $bug['logged_at'];

            $bugs = isset($state['study_bugs']) && is_array($state['study_bugs']) ? $state['study_bugs'] : [];
            array_unshift($bugs, $bug);
            $state['study_bugs'] = array_slice($bugs, 0, self::MAX_BUGS);

            return [
                'result' => ['bug' => $bug],
                'sync'   => [$bug['bug_id'], 'study_bug', (string) ($bug['pattern'] ?? 'Study pattern bug'), $bug],
            ];
        });
    }

    public function updateStudyBugStatus(int $studentId, string $bugId, string $status, array $options = []): array
    {
        $input = ['bug_id' => $bugId, 'status' => $status];
        return $this->mutate($studentId, 'update_study_bug_status', $input, $options, function (array &$state) use ($bugId, $status): array {
            $bugs  = isset($state['study_bugs']) && is_array($state['study_bugs']) ? $state['study_bugs'] : [];
            $found = null;
            foreach ($bugs as $idx => $bug) {
                if (($bug['bug_id'] ?? '') === $bugId) {
                    $bug['status']     = $status;
                    $bug['updated_at'] = current_time('mysql');
                    $bugs[$idx]        = $bug;
                    $found             = $bug;
                    break;
                }
            }
            if ($found === null) {
                throw new RuntimeException("Study pattern bug {$bugId} not found.", 404);
            }
            $state['study_bugs'] = $bugs;
            return [
                'result' => ['bug' => $found],
                'sync'   => [$bugId, 'study_bug', (string) ($found['pattern'] ?? 'Study pattern bug'), $found],
            ];
        });
    }

    // -------------------------------------------------------------------------
    // Reset sessions (pauseable)
    // -------------------------------------------------------------------------

    public function saveResetSession(int $studentId, array $clean, array $options = []): array
    {
        return $this->mutate($studentId, 'save_reset_session', $clean, $options, function (array &$state) use ($clean): array {
            $events = isset($state['reset_events']) && is_array($state['reset_events']) ? $state['reset_events'] : [];
            $sid    = (string) ($clean['session_id'] ?? '');
            $now    = current_time('mysql');
            $found  = null;

            if ($sid !== '') {
                foreach ($events as $idx => $ev) {
                    if (($ev['session_id'] ?? '') === $sid) {
                        $merged               = array_merge($ev, $clean);
                        $merged['updated_at'] = $now;
                        $events[$idx]         = $merged;
                        $found                = $merged;
                        break;
                    }
                }
            }
            if ($found === null) {
                $found = $clean;
                $found['session_id'] = 'reset_' . wp_generate_uuid4();
                $found['started_at'] = $now;
                $found['updated_at'] = $now;
                array_unshift($events, $found);
            }
            $state['reset_events'] = array_slice($events, 0, self::MAX_RESET_ITEMS);

            return [
                'result' => ['session' => $found],
                'sync'   => [$found['session_id'], 'reset_session', 'Reset session', $found],
            ];
        });
    }

    // -------------------------------------------------------------------------
    // Mentor snapshots (explicit opt-in, immutable content)
    // -------------------------------------------------------------------------

    /**
     * @param string[] $sections Allowed section keys (already validated by the service).
     */
    public function createMentorSnapshot(int $studentId, int $mentorId, array $sections, string $note, array $options = []): array
    {
        if ($studentId <= 0 || $mentorId <= 0) {
            throw new RuntimeException('Invalid student or mentor ID', 400);
        }
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? '');
        if ($actionId === '') {
            throw new RuntimeException('action_id is required to share a snapshot with a mentor.', 400);
        }

        sort($sections);
        $input       = ['mentor_id' => $mentorId, 'sections' => $sections, 'note' => $note];
        $payloadHash = $this->calculatePayloadHash(['op' => 'share_snapshot', 'payload' => $input]);
        $table       = $this->getSnapshotTable();

        $lock = $this->acquireLock($studentId);
        try {
            // Replay first.
            $row = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d AND action_id = %s LIMIT 1", $studentId, $actionId),
                ARRAY_A
            );
            if (is_array($row)) {
                if ((string) $row['payload_hash'] !== $payloadHash) {
                    throw new RuntimeException("Conflict: Action ID '{$actionId}' was already submitted with a different payload.", 409);
                }
                $view = $this->formatOwnerSnapshot($row);
                $view['idempotent_replay'] = true;
                return $view;
            }

            $state           = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);
            $expected        = $this->readExpectedRevision($options, []);
            if ($expected === null) {
                throw new RuntimeException('expected_revision is required to share a snapshot (confirms what you reviewed).', 400);
            }
            if ($expected !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expected}, current revision {$currentRevision}). Please refresh before sharing.",
                    409
                );
            }

            $content = [];
            foreach ($sections as $key) {
                $content[$key] = $this->copySection($state, $key);
            }

            $shareVersion = 1 + (int) $this->wpdb->get_var(
                $this->wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND mentor_id = %d", $studentId, $mentorId)
            );
            $uid = 'snap_' . wp_generate_uuid4();
            $now = current_time('mysql');

            $snapshot = [
                'source_revision' => $currentRevision,
                'sections'        => $content,
            ];

            $inserted = $this->wpdb->insert($table, [
                'snapshot_uid'           => $uid,
                'student_id'             => $studentId,
                'mentor_id'              => $mentorId,
                'share_version'          => $shareVersion,
                'included_sections_json' => wp_json_encode($sections),
                'snapshot_json'          => wp_json_encode($snapshot),
                'student_note'           => $note,
                'mentor_feedback_json'   => null,
                'status'                 => 'shared',
                'action_id'              => mb_substr($actionId, 0, 128),
                'payload_hash'           => $payloadHash,
                'is_test_fixture'        => 0,
                'shared_at'              => $now,
                'updated_at'             => $now,
            ], ['%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']);

            if ($inserted === false) {
                throw new RuntimeException('Database error persisting mentor snapshot: ' . (string) $this->wpdb->last_error, 500);
            }

            // Private state only keeps a reference (never the shared content).
            $refs   = isset($state['mentor_shares']) && is_array($state['mentor_shares']) ? $state['mentor_shares'] : [];
            $refs[] = [
                'snapshot_uid'  => $uid,
                'mentor_id'     => $mentorId,
                'share_version' => $shareVersion,
                'sections'      => $sections,
                'status'        => 'shared',
                'shared_at'     => $now,
            ];
            $state['mentor_shares'] = array_slice($refs, -50);
            $state['revision']      = $currentRevision + 1;
            $state['last_saved_at'] = $now;
            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);

            $row = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT * FROM {$table} WHERE snapshot_uid = %s LIMIT 1", $uid),
                ARRAY_A
            );
            $view = $this->formatOwnerSnapshot(is_array($row) ? $row : []);
            $view['revision'] = $currentRevision + 1;
            return $view;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /** Revoke visibility only. Snapshot content is never rewritten. */
    public function revokeMentorSnapshot(int $studentId, string $snapshotUid, array $options = []): array
    {
        $input = ['snapshot_uid' => $snapshotUid];
        return $this->mutate($studentId, 'revoke_snapshot', $input, $options, function (array &$state) use ($studentId, $snapshotUid): array {
            $table = $this->getSnapshotTable();
            $row   = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT snapshot_uid FROM {$table} WHERE snapshot_uid = %s AND student_id = %d LIMIT 1", $snapshotUid, $studentId),
                ARRAY_A
            );
            if (!is_array($row)) {
                throw new RuntimeException('Shared snapshot not found.', 404);
            }
            $res = $this->wpdb->update(
                $table,
                ['status' => 'revoked', 'updated_at' => current_time('mysql')],
                ['snapshot_uid' => $snapshotUid, 'student_id' => $studentId],
                ['%s', '%s'],
                ['%s', '%d']
            );
            if ($res === false) {
                throw new RuntimeException('Database error revoking snapshot: ' . (string) $this->wpdb->last_error, 500);
            }
            $refs = isset($state['mentor_shares']) && is_array($state['mentor_shares']) ? $state['mentor_shares'] : [];
            foreach ($refs as $i => $ref) {
                if (($ref['snapshot_uid'] ?? '') === $snapshotUid) {
                    $refs[$i]['status'] = 'revoked';
                }
            }
            $state['mentor_shares'] = $refs;
            return ['result' => ['snapshot_uid' => $snapshotUid, 'status' => 'revoked']];
        });
    }

    /** Deep copy of a shareable section with internal bookkeeping stripped. */
    protected function copySection(array $state, string $key): mixed
    {
        if (!in_array($key, self::SHAREABLE_SECTIONS, true)) {
            throw new RuntimeException("Section '{$key}' cannot be shared.", 422);
        }
        $value = $state[$key] ?? null;
        if ($key === 'mvd' && is_array($value)) {
            // Free-text MVD notes stay private.
            unset($value['notes']);
        }
        if ($key === 'learning_ledger' || $key === 'daily_wins') {
            $value = array_map(static function ($entry) {
                if (is_array($entry)) {
                    unset($entry['action_id']);
                }
                return $entry;
            }, (array) $value);
        }
        // json round-trip guarantees a detached deep copy.
        return json_decode((string) wp_json_encode($value), true);
    }

    protected function formatOwnerSnapshot(array $row): array
    {
        if ($row === []) {
            return [];
        }
        return [
            'snapshot_uid'  => (string) $row['snapshot_uid'],
            'mentor_id'     => (int) $row['mentor_id'],
            'share_version' => (int) $row['share_version'],
            'sections'      => (array) json_decode((string) $row['included_sections_json'], true),
            'student_note'  => (string) ($row['student_note'] ?? ''),
            'status'        => (string) $row['status'],
            'shared_at'     => (string) $row['shared_at'],
            'snapshot'      => json_decode((string) $row['snapshot_json'], true),
        ];
    }

    /** @return array[] Owner view of every snapshot the student created. */
    public function listSnapshotsForStudent(int $studentId): array
    {
        if (!$this->tableExists($this->getSnapshotTable())) {
            return [];
        }
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare("SELECT * FROM {$this->getSnapshotTable()} WHERE student_id = %d ORDER BY id DESC LIMIT 100", $studentId),
            ARRAY_A
        );
        return array_map(fn($r) => $this->formatOwnerSnapshot((array) $r), (array) $rows);
    }

    /**
     * Raw rows visible to a mentor (status = shared). The service re-verifies assignment per row
     * and projects a mentor-safe view (no action_id / payload_hash).
     *
     * @return array[]
     */
    public function listSnapshotRowsForMentor(int $mentorId, int $studentFilter = 0): array
    {
        if (!$this->tableExists($this->getSnapshotTable())) {
            return [];
        }
        $table = $this->getSnapshotTable();
        if ($studentFilter > 0) {
            $sql = $this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE mentor_id = %d AND student_id = %d AND status = 'shared' ORDER BY id DESC LIMIT 100",
                $mentorId,
                $studentFilter
            );
        } else {
            $sql = $this->wpdb->prepare(
                "SELECT * FROM {$table} WHERE mentor_id = %d AND status = 'shared' ORDER BY id DESC LIMIT 100",
                $mentorId
            );
        }
        return (array) $this->wpdb->get_results($sql, ARRAY_A);
    }

    // -------------------------------------------------------------------------
    // Test cleanup
    // -------------------------------------------------------------------------

    public function deleteStateForStudent(int $studentId): bool
    {
        if (in_array($studentId, self::PROTECTED_STUDENT_IDS, true)) {
            throw new RuntimeException('Security violation: Cannot delete protected historical student records.');
        }
        $ok = parent::deleteStateForStudent($studentId);

        $table = $this->getSnapshotTable();
        if ($this->tableExists($table)) {
            $this->wpdb->delete($table, ['student_id' => $studentId], ['%d']);
        }
        return $ok;
    }
}
