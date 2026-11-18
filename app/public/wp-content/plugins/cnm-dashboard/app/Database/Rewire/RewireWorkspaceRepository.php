<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Rewire;

use CNM\Dashboard\Database\UniversalToolRepository;
use Exception;
use RuntimeException;
use wpdb;

/**
 * Repository for REWIRE Mindset Workspace & Logs (Slices 6-7).
 *
 * Persists mindset reflections, logs, contracts, and reset events in
 * `wp_cnm_universal_tool_states` (tool_type = 'rewire_workspace', tool_key = 'default').
 * Dual-syncs entries to `wp_cnm_rewire_entries`.
 *
 * Security & Data Invariants:
 * - Isolated per student (`student_id`).
 * - Per-student concurrency locking via MySQL GET_LOCK.
 * - Strict parent/mentor privacy isolation (private reflection records never leak).
 * - Monotonic revisions with stale-tab conflict detection (409 Conflict).
 * - Full idempotent action_id replay tracking with payload_hash verification (409 on hash mismatch).
 * - Fail-closed writes if canonical schema tables are missing.
 * - ZERO constructor DDL (all schema changes reserved exclusively for migration classes).
 * - Historical invariants preserved (Student 96, Student 95 untouched).
 */
class RewireWorkspaceRepository
{
    public const TOOL_TYPE = 'rewire_workspace';
    public const TOOL_KEY  = 'default';

    protected UniversalToolRepository $universalToolRepo;
    protected wpdb $wpdb;
    protected static array $tableExistsCache = [];

    public function __construct(?UniversalToolRepository $universalToolRepo = null)
    {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->universalToolRepo = $universalToolRepo ?? new UniversalToolRepository();
        // ZERO constructor DDL: No CREATE TABLE or ALTER TABLE operations here.
    }

    /**
     * Check if a table exists in the current database without modifying schema.
     *
     * @param string $tableName
     * @return bool
     */
    public function tableExists(string $tableName): bool
    {
        if (isset(self::$tableExistsCache[$tableName])) {
            return self::$tableExistsCache[$tableName];
        }

        $found = $this->wpdb->get_var(
            $this->wpdb->prepare('SHOW TABLES LIKE %s', $tableName)
        );

        $exists = is_string($found) && $found === $tableName;
        self::$tableExistsCache[$tableName] = $exists;
        return $exists;
    }

    /**
     * Ensure database schema is ready for writes (fail-closed if missing).
     *
     * @return void
     * @throws RuntimeException
     */
    public function assertSchemaReady(): void
    {
        $statesTable = $this->wpdb->prefix . 'cnm_universal_tool_states';
        if (!$this->tableExists($statesTable)) {
            throw new RuntimeException("Database table {$statesTable} does not exist. Cannot persist rewire state.", 500);
        }

        $entriesTable = $this->wpdb->prefix . 'cnm_rewire_entries';
        if (!$this->tableExists($entriesTable)) {
            throw new RuntimeException("Database table {$entriesTable} does not exist. Spine schema missing.", 500);
        }
    }

    /**
     * Acquire a per-student concurrency advisory lock.
     *
     * @param int $studentId
     * @return string Lock name
     * @throws RuntimeException
     */
    protected function acquireLock(int $studentId): string
    {
        $lockName = "cnm_rewire_lock_{$studentId}";
        $acquired = (int) $this->wpdb->get_var(
            $this->wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lockName)
        );

        if ($acquired !== 1) {
            throw new RuntimeException("Could not acquire concurrency lock for student {$studentId}. Please retry.", 503);
        }

        return $lockName;
    }

    /**
     * Release a per-student concurrency advisory lock.
     *
     * @param string $lockName
     * @return void
     */
    protected function releaseLock(string $lockName): void
    {
        try {
            $this->wpdb->get_var(
                $this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName)
            );
        } catch (\Throwable $e) {
            // Suppress release exceptions
        }
    }

    /**
     * Calculate canonical SHA-256 payload hash for idempotency verification.
     * Recursively normalizes and ksorts data while stripping transient/server-generated keys.
     *
     * @param mixed $payload
     * @return string
     */
    public function calculatePayloadHash(mixed $payload): string
    {
        $normalized = $this->normalizeForHash($payload);
        return hash('sha256', (string) wp_json_encode($normalized));
    }

    /**
     * Recursively normalize payload for hashing (strip server-generated/transient fields and ksort).
     *
     * @param mixed $data
     * @return mixed
     */
    protected function normalizeForHash(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        $copy = $data;
        unset(
            $copy['action_id'],
            $copy['idempotency_key'],
            $copy['expected_revision'],
            $copy['revision'],
            $copy['id'],
            $copy['logged_at'],
            $copy['created_at'],
            $copy['last_updated'],
            $copy['updated_at'],
            $copy['occurred_at']
        );

        ksort($copy);
        foreach ($copy as $k => $v) {
            if (is_array($v)) {
                $copy[$k] = $this->normalizeForHash($v);
            }
        }
        return $copy;
    }

    /**
     * Get default initial state for a student.
     *
     * @return array
     */
    public function getDefaultState(): array
    {
        return [
            'version' => 1,
            'revision' => 1,
            'action_ledger' => [],
            'mvd' => [
                'is_active_today' => false,
                'hero_hours' => 8.0,
                'mvd_hours' => 2.5,
                'components' => [
                    [
                        'id' => 'c1',
                        'title' => 'Core Subject Revision',
                        'description' => 'Review formulas and key concepts for one weak chapter',
                        'duration_minutes' => 45,
                        'completed' => false,
                    ],
                    [
                        'id' => 'c2',
                        'title' => 'Mistake Correction',
                        'description' => 'Implement corrective action for 2-3 errors from Learning Ledger',
                        'duration_minutes' => 30,
                        'completed' => false,
                    ],
                    [
                        'id' => 'c3',
                        'title' => 'High-Value Input',
                        'description' => 'Solve 5 foundational questions to stay in touch with concepts (no time pressure)',
                        'duration_minutes' => 30,
                        'completed' => false,
                    ],
                    [
                        'id' => 'c4',
                        'title' => 'Mindset Maintenance',
                        'description' => 'Take 5 slow, unhurried breaths to reset and clear your desk',
                        'duration_minutes' => 15,
                        'completed' => false,
                    ],
                ],
                'notes' => '',
            ],
            'inner_script' => [
                'language' => 'en',
                'childhood_conditioning' => '',
                'inherited_beliefs' => '',
                'effort_value_judgments' => '',
                'test_session_energy' => '',
                'patterns_avoidances' => '',
                'last_updated' => null,
            ],
            'self_definition' => [
                'old_script' => 'I am a slow student who panics under pressure.',
                'painful_result' => 'Avoiding hard problems, checking the clock constantly.',
                'pillar_1' => [
                    'name' => 'Discipline',
                    'trait' => 'I am consistent and show up every day.',
                    'proof' => 'I execute my Minimum Viable Day (MVD) without pressure.',
                ],
                'pillar_2' => [
                    'name' => 'Focus',
                    'trait' => 'I am present and steady in my work.',
                    'proof' => 'I complete my focused study blocks without distractions.',
                ],
                'pillar_3' => [
                    'name' => 'Resilience',
                    'trait' => 'I am a learner who adapts calmly to setbacks.',
                    'proof' => 'I use every mistake to update my Learning Ledger.',
                ],
                'winner_mantra' => 'I am a persistent, disciplined student who prioritizes effort over outcome. I learn calmly from every mistake and remain focused when challenged. I am running my own race.',
                'last_updated' => null,
            ],
            'critic_logs' => [],
            'learning_ledger' => [],
            'daily_wins' => [],
            'contracts' => [],
            'worst_case_audit' => null,
            'circle_of_control' => null,
            'personal_race_track' => null,
            'mentor_shares' => [],
        ];
    }

    /**
     * Get active current workspace state for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getWorkspaceState(int $studentId): array
    {
        if ($studentId <= 0) {
            throw new RuntimeException('Invalid student ID', 400);
        }

        $row = $this->universalToolRepo->getCurrentState($studentId, self::TOOL_TYPE, self::TOOL_KEY);
        if (!$row) {
            return $this->getDefaultState();
        }

        $decoded = $row->data_decoded ?? (json_decode($row->data, true) ?: []);
        $defaults = $this->getDefaultState();

        // Merge associative structures while cleanly keeping list arrays intact
        $merged = array_replace($defaults, $decoded);
        if (isset($decoded['mvd']) && is_array($decoded['mvd'])) {
            $merged['mvd'] = array_replace($defaults['mvd'], $decoded['mvd']);
            if (isset($decoded['mvd']['components']) && is_array($decoded['mvd']['components'])) {
                $merged['mvd']['components'] = $decoded['mvd']['components'];
            }
        }
        if (isset($decoded['inner_script']) && is_array($decoded['inner_script'])) {
            $merged['inner_script'] = array_replace($defaults['inner_script'], $decoded['inner_script']);
        }
        if (isset($decoded['self_definition']) && is_array($decoded['self_definition'])) {
            $merged['self_definition'] = array_replace($defaults['self_definition'], $decoded['self_definition']);
        }
        if (isset($decoded['action_ledger']) && is_array($decoded['action_ledger'])) {
            $merged['action_ledger'] = $decoded['action_ledger'];
        }

        return $merged;
    }

    /**
     * Check if an action_id was already executed (Idempotency).
     *
     * @param int $studentId
     * @param string $actionId
     * @return array|null Returns cached receipt or null
     */
    public function findActionReceipt(int $studentId, string $actionId): ?array
    {
        if (empty($actionId)) {
            return null;
        }

        $state = $this->getWorkspaceState($studentId);
        $ledger = $state['action_ledger'] ?? [];

        if (isset($ledger[$actionId])) {
            return [
                'action_id' => $actionId,
                'status' => 'replayed',
                'payload_hash' => $ledger[$actionId]['payload_hash'] ?? '',
                'data' => $ledger[$actionId]['data'] ?? null,
                'occurred_at' => $ledger[$actionId]['occurred_at'] ?? current_time('mysql'),
            ];
        }

        return null;
    }

    /**
     * Verify action idempotency with pre-computed hash: return cached receipt or detect payload hash mismatch.
     *
     * @param int $studentId
     * @param string $actionId
     * @param string $newHash
     * @return array|null
     * @throws RuntimeException (409 on hash mismatch)
     */
    public function checkActionReplayWithHash(int $studentId, string $actionId, string $newHash): ?array
    {
        if (empty($actionId)) {
            return null;
        }

        $existing = $this->findActionReceipt($studentId, $actionId);
        if ($existing === null) {
            return null;
        }

        if (!empty($existing['payload_hash']) && $existing['payload_hash'] !== $newHash) {
            throw new RuntimeException("Conflict: Action ID '{$actionId}' was already submitted with a different payload.", 409);
        }

        $receiptData = $existing['data'] ?? [];
        if (is_array($receiptData)) {
            $receiptData['idempotent_replay'] = true;
        }
        return $receiptData;
    }

    /**
     * Verify action idempotency: return cached receipt or detect payload hash mismatch.
     *
     * @param int $studentId
     * @param string $actionId
     * @param mixed $currentPayload
     * @return array|null
     * @throws RuntimeException (409 on hash mismatch)
     */
    protected function checkActionReplay(int $studentId, string $actionId, mixed $currentPayload): ?array
    {
        $newHash = $this->calculatePayloadHash($currentPayload);
        return $this->checkActionReplayWithHash($studentId, $actionId, $newHash);
    }

    /**
     * Dual-sync entry to wp_cnm_rewire_entries (fails closed if insert fails).
     *
     * @param int $studentId
     * @param string $entryUid
     * @param string $entryType
     * @param string $title
     * @param array $payload
     * @param string $actionId
     * @return void
     * @throws RuntimeException
     */
    protected function syncToRewireEntriesTable(int $studentId, string $entryUid, string $entryType, string $title, array $payload, string $actionId = ''): void
    {
        $table = $this->wpdb->prefix . 'cnm_rewire_entries';
        $res = $this->wpdb->replace($table, [
            'entry_uid' => $entryUid,
            'student_id' => $studentId,
            'entry_type' => $entryType,
            'title' => mb_substr($title, 0, 255),
            'status' => 'active',
            'payload_json' => wp_json_encode($payload),
            'is_private' => 1,
            'version' => 1,
            'action_id' => mb_substr($actionId, 0, 128),
            'occurred_date' => current_time('Y-m-d'),
            'is_test_fixture' => 0,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ], ['%s', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s']);

        if ($res === false) {
            $err = (string)$this->wpdb->last_error;
            throw new RuntimeException("Database error persisting to {$table}: {$err}", 500);
        }
    }

    /**
     * Save workspace state for a student with monotonic revision and stale-tab conflict check.
     * Wrapped in per-student concurrency lock.
     *
     * @param int $studentId
     * @param array $data
     * @param array $options
     * @return array
     * @throws RuntimeException
     */
    public function saveWorkspaceState(int $studentId, array $data, array $options = []): array
    {
        if ($studentId <= 0) {
            throw new RuntimeException('Invalid student ID', 400);
        }

        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $data['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'save_workspace', 'payload' => $data]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $currentState = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($currentState['revision'] ?? 1);

            // Stale-tab conflict detection (409 Conflict)
            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($data['expected_revision']) && $data['expected_revision'] !== null && $data['expected_revision'] !== '') {
                $expectedRevision = (int) $data['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab or session (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh to reconcile.",
                    409
                );
            }

            $merged = array_replace($currentState, $data);

            // Preserve and replace associative sub-structures cleanly
            if (isset($data['mvd']) && is_array($data['mvd'])) {
                $merged['mvd'] = array_replace($currentState['mvd'], $data['mvd']);
                if (isset($data['mvd']['components']) && is_array($data['mvd']['components'])) {
                    $merged['mvd']['components'] = $data['mvd']['components'];
                }
            }
            if (isset($data['inner_script']) && is_array($data['inner_script'])) {
                $merged['inner_script'] = array_replace($currentState['inner_script'], $data['inner_script']);
                $merged['inner_script']['last_updated'] = current_time('mysql');
            }
            if (isset($data['self_definition']) && is_array($data['self_definition'])) {
                $merged['self_definition'] = array_replace($currentState['self_definition'], $data['self_definition']);
                $merged['self_definition']['last_updated'] = current_time('mysql');
            }

            // Monotonic revision bump
            $merged['revision'] = $currentRevision + 1;
            $merged['last_saved_at'] = current_time('mysql');

            // Idempotent action ledger recording (store compact safe receipt, NEVER full raw reflections)
            if ($actionId !== '') {
                if (!isset($merged['action_ledger']) || !is_array($merged['action_ledger'])) {
                    $merged['action_ledger'] = [];
                }
                $merged['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => [
                        'status' => 'applied',
                        'revision' => $merged['revision'],
                        'last_saved_at' => $merged['last_saved_at'],
                    ],
                ];
                if (count($merged['action_ledger']) > 50) {
                    $merged['action_ledger'] = array_slice($merged['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState(
                $studentId,
                self::TOOL_TYPE,
                self::TOOL_KEY,
                $merged,
                'active',
                0.0,
                $options
            );

            return $merged;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Update MVD settings and/or active status.
     *
     * @param int $studentId
     * @param array $mvdData
     * @param array $options
     * @return array
     */
    public function updateMvd(int $studentId, array $mvdData, array $options = []): array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $mvdData['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'update_mvd', 'payload' => $mvdData]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);

            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($mvdData['expected_revision']) && $mvdData['expected_revision'] !== null && $mvdData['expected_revision'] !== '') {
                $expectedRevision = (int) $mvdData['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            $state['mvd'] = array_replace($state['mvd'], $mvdData);
            if (isset($mvdData['components']) && is_array($mvdData['components'])) {
                $state['mvd']['components'] = $mvdData['components'];
            }
            $state['mvd']['updated_at'] = current_time('mysql');
            $state['revision'] = $currentRevision + 1;
            $state['last_saved_at'] = current_time('mysql');

            $resultData = [
                'mvd' => $state['mvd'],
                'revision' => $state['revision'],
            ];

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => $resultData,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
            $this->syncToRewireEntriesTable($studentId, 'mvd_' . $studentId, 'mvd_settings', 'Minimum Viable Day Settings', $state['mvd'], $actionId);

            return $resultData;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Save Inner Study Script reflection.
     *
     * @param int $studentId
     * @param array $scriptData
     * @param array $options
     * @return array
     */
    public function saveInnerScript(int $studentId, array $scriptData, array $options = []): array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $scriptData['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'save_inner_script', 'payload' => $scriptData]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);

            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($scriptData['expected_revision']) && $scriptData['expected_revision'] !== null && $scriptData['expected_revision'] !== '') {
                $expectedRevision = (int) $scriptData['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            $state['inner_script'] = array_replace($state['inner_script'], $scriptData);
            $state['inner_script']['last_updated'] = current_time('mysql');
            $state['revision'] = $currentRevision + 1;
            $state['last_saved_at'] = current_time('mysql');

            $resultData = [
                'inner_script' => $state['inner_script'],
                'revision' => $state['revision'],
            ];

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => $resultData,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
            $this->syncToRewireEntriesTable($studentId, 'script_' . $studentId, 'inner_script', 'Inner Study Script Reflection', $state['inner_script'], $actionId);

            return $resultData;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Save Self-Definition statement.
     *
     * @param int $studentId
     * @param array $selfDefData
     * @param array $options
     * @return array
     */
    public function saveSelfDefinition(int $studentId, array $selfDefData, array $options = []): array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $selfDefData['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'save_self_def', 'payload' => $selfDefData]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);

            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($selfDefData['expected_revision']) && $selfDefData['expected_revision'] !== null && $selfDefData['expected_revision'] !== '') {
                $expectedRevision = (int) $selfDefData['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            $selfDefData['last_updated'] = current_time('mysql');
            $state['self_definition'] = array_replace($state['self_definition'], $selfDefData);
            $state['revision'] = $currentRevision + 1;
            $state['last_saved_at'] = current_time('mysql');

            $resultData = [
                'self_definition' => $state['self_definition'],
                'revision' => $state['revision'],
            ];

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => $resultData,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
            $this->syncToRewireEntriesTable($studentId, 'selfdef_' . $studentId, 'self_definition', 'Self-Definition Statement', $state['self_definition'], $actionId);

            return $resultData;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Add an Inner Critic Externalization log entry.
     *
     * @param int $studentId
     * @param array $entry
     * @param array $options
     * @return array
     */
    public function addCriticLog(int $studentId, array $entry, array $options = []): array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $entry['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'add_critic', 'payload' => $entry]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);
            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($entry['expected_revision']) && $entry['expected_revision'] !== null && $entry['expected_revision'] !== '') {
                $expectedRevision = (int) $entry['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            if (!isset($entry['id']) || empty($entry['id'])) {
                $entry['id'] = 'crit_' . wp_generate_uuid4();
            }
            $entry['logged_at'] = current_time('mysql');
            if ($actionId !== '') {
                $entry['action_id'] = $actionId;
            }

            $state['revision'] = $currentRevision + 1;
            $state['last_saved_at'] = current_time('mysql');
            $entry['revision'] = $state['revision'];

            array_unshift($state['critic_logs'], $entry);

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => $entry,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
            $this->syncToRewireEntriesTable($studentId, $entry['id'], 'critic_log', (string) ($entry['phrase'] ?? 'Critic Moment'), $entry, $actionId);

            return $entry;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Add an entry to the Learning Ledger (mistake log).
     *
     * @param int $studentId
     * @param array $entry
     * @param array $options
     * @return array
     */
    public function addLearningLedgerEntry(int $studentId, array $entry, array $options = []): array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $entry['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'add_learning_ledger', 'payload' => $entry]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);
            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($entry['expected_revision']) && $entry['expected_revision'] !== null && $entry['expected_revision'] !== '') {
                $expectedRevision = (int) $entry['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            if (!isset($entry['id']) || empty($entry['id'])) {
                $entry['id'] = 'err_' . wp_generate_uuid4();
            }
            $entry['logged_at'] = current_time('mysql');
            $entry['status'] = $entry['status'] ?? 'pending_review';
            if ($actionId !== '') {
                $entry['action_id'] = $actionId;
            }

            $state['revision'] = $currentRevision + 1;
            $state['last_saved_at'] = current_time('mysql');
            $entry['revision'] = $state['revision'];

            array_unshift($state['learning_ledger'], $entry);

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => $entry,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
            $this->syncToRewireEntriesTable($studentId, $entry['id'], 'learning_ledger', (string) (($entry['subject'] ?? '') . ' - ' . ($entry['topic'] ?? '')), $entry, $actionId);

            return $entry;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Update an entry in the Learning Ledger.
     *
     * @param int $studentId
     * @param string $entryId
     * @param array $updates
     * @param array $options
     * @return array|null
     */
    public function updateLearningLedgerEntry(int $studentId, string $entryId, array $updates, array $options = []): ?array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $updates['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'update_learning_ledger', 'entry_id' => $entryId, 'payload' => $updates]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);
            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($updates['expected_revision']) && $updates['expected_revision'] !== null && $updates['expected_revision'] !== '') {
                $expectedRevision = (int) $updates['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            $found = null;
            foreach ($state['learning_ledger'] as $idx => $entry) {
                if ($entry['id'] === $entryId) {
                    $updatedEntry = array_merge($entry, $updates);
                    $updatedEntry['updated_at'] = current_time('mysql');
                    $state['learning_ledger'][$idx] = $updatedEntry;
                    $found = $updatedEntry;
                    break;
                }
            }

            if ($found !== null) {
                $state['revision'] = $currentRevision + 1;
                $state['last_saved_at'] = current_time('mysql');
                $found['revision'] = $state['revision'];

                if ($actionId !== '') {
                    if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                        $state['action_ledger'] = [];
                    }
                    $state['action_ledger'][$actionId] = [
                        'occurred_at' => current_time('mysql'),
                        'payload_hash' => $payloadHash,
                        'data' => $found,
                    ];
                    if (count($state['action_ledger']) > 50) {
                        $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                    }
                }

                $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
                $this->syncToRewireEntriesTable($studentId, $found['id'], 'learning_ledger', (string) (($found['subject'] ?? '') . ' - ' . ($found['topic'] ?? '')), $found, $actionId);
            }

            return $found;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Add an entry to the Daily Win Log.
     *
     * @param int $studentId
     * @param array $entry
     * @param array $options
     * @return array
     */
    public function addDailyWin(int $studentId, array $entry, array $options = []): array
    {
        $this->assertSchemaReady();

        $actionId = (string) ($options['action_id'] ?? $entry['action_id'] ?? '');
        $payloadHash = $this->calculatePayloadHash(['op' => 'add_daily_win', 'payload' => $entry]);
        $replayed = $this->checkActionReplayWithHash($studentId, $actionId, $payloadHash);
        if ($replayed !== null) {
            return $replayed;
        }

        $lock = $this->acquireLock($studentId);
        try {
            $state = $this->getWorkspaceState($studentId);
            $currentRevision = (int) ($state['revision'] ?? 1);
            $expectedRevision = null;
            if (isset($options['expected_revision']) && $options['expected_revision'] !== null && $options['expected_revision'] !== '') {
                $expectedRevision = (int) $options['expected_revision'];
            } elseif (isset($entry['expected_revision']) && $entry['expected_revision'] !== null && $entry['expected_revision'] !== '') {
                $expectedRevision = (int) $entry['expected_revision'];
            }

            if ($expectedRevision !== null && $expectedRevision !== $currentRevision) {
                throw new RuntimeException(
                    "Conflict: Workspace state was modified in another tab (expected revision {$expectedRevision}, current revision {$currentRevision}). Please refresh.",
                    409
                );
            }

            if (!isset($entry['id']) || empty($entry['id'])) {
                $entry['id'] = 'win_' . wp_generate_uuid4();
            }
            $entry['logged_at'] = current_time('mysql');
            if ($actionId !== '') {
                $entry['action_id'] = $actionId;
            }

            $state['revision'] = $currentRevision + 1;
            $state['last_saved_at'] = current_time('mysql');
            $entry['revision'] = $state['revision'];

            array_unshift($state['daily_wins'], $entry);

            if ($actionId !== '') {
                if (!isset($state['action_ledger']) || !is_array($state['action_ledger'])) {
                    $state['action_ledger'] = [];
                }
                $state['action_ledger'][$actionId] = [
                    'occurred_at' => current_time('mysql'),
                    'payload_hash' => $payloadHash,
                    'data' => $entry,
                ];
                if (count($state['action_ledger']) > 50) {
                    $state['action_ledger'] = array_slice($state['action_ledger'], -50, null, true);
                }
            }

            $this->universalToolRepo->saveState($studentId, self::TOOL_TYPE, self::TOOL_KEY, $state, 'active', 0.0, $options);
            $this->syncToRewireEntriesTable($studentId, $entry['id'], 'daily_win', (string) ($entry['win_effort'] ?? 'Daily Win'), $entry, $actionId);

            return $entry;
        } finally {
            $this->releaseLock($lock);
        }
    }

    /**
     * Delete all rewire states for a given student (Strictly for disposable test cleanup).
     *
     * @param int $studentId
     * @return bool
     */
    public function deleteStateForStudent(int $studentId): bool
    {
        if ($studentId === 95 || $studentId === 96) {
            throw new RuntimeException('Security violation: Cannot delete protected historical student records.');
        }

        $table = $this->wpdb->prefix . 'cnm_universal_tool_states';
        if ($this->tableExists($table)) {
            $this->wpdb->delete($table, [
                'student_id' => $studentId,
                'tool_type' => self::TOOL_TYPE,
            ], ['%d', '%s']);
        }

        $tableHistory = $this->wpdb->prefix . 'cnm_universal_tool_history';
        if ($this->tableExists($tableHistory)) {
            $this->wpdb->delete($tableHistory, [
                'student_id' => $studentId,
                'tool_type' => self::TOOL_TYPE,
            ], ['%d', '%s']);
        }

        $rewireEntries = $this->wpdb->prefix . 'cnm_rewire_entries';
        if ($this->tableExists($rewireEntries)) {
            $this->wpdb->delete($rewireEntries, ['student_id' => $studentId], ['%d']);
        }

        return true;
    }
}
