<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\RuntimeEngine;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Repository for Mentor / Tutor Workflows (schema 8.19.0).
 *
 * Persists:
 *  - Immutable shared weekly review snapshots (`wp_cnm_mentor_shared_reviews`), strictly isolated
 *    from private student working drafts (`power_planner` in `wp_cnm_universal_tool_states`).
 *  - Assigned mentor feedback and concrete suggested next actions (`wp_cnm_mentor_review_feedback`),
 *    including idempotent linkage to scheduled canonical planner tasks.
 */
class MentorWorkflowRepository {
    protected wpdb $wpdb;
    protected string $tableShares;
    protected string $tableFeedback;

    public function __construct(?wpdb $wpdb = null) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->tableShares   = $this->wpdb->prefix . 'cnm_mentor_shared_reviews';
        $this->tableFeedback = $this->wpdb->prefix . 'cnm_mentor_review_feedback';
    }

    public function getSharesTable(): string {
        return $this->tableShares;
    }

    public function getFeedbackTable(): string {
        return $this->tableFeedback;
    }

    public function withLock(string $key, callable $callback, int $timeout = 5) {
        $acquired = $this->wpdb->get_var($this->wpdb->prepare('SELECT GET_LOCK(%s, %d)', $key, $timeout));
        if ((int) $acquired !== 1) {
            throw new RuntimeException('Mentoring workflow is busy processing another request. Please retry.', 409);
        }
        try {
            return $callback();
        } finally {
            $this->wpdb->query($this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key));
        }
    }

    public function findShareByStudentAction(int $studentId, string $actionId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableShares} WHERE student_id = %d AND action_id = %s LIMIT 1",
            $studentId,
            $actionId
        ), ARRAY_A);
        return $row ? $this->hydrateShareRow($row) : null;
    }

    /**
     * Create an immutable shared review snapshot atomically under lock + transaction.
     *
     * - Identical `action_id` + `payload_hash` replays idempotently (`replayed = true`).
     * - Reusing `action_id` with a changed payload throws 409 conflict without mutating state.
     *
     * @return array{replayed:bool,share:array}
     */
    public function createSharedSnapshot(
        int $studentId,
        int $mentorId,
        string $weekKey,
        array $snapshot,
        string $actionId,
        string $payloadHash,
        bool $isTestFixture = false
    ): array {
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        return $this->withLock("cnm_mentor_share_{$studentId}_{$weekKey}", function () use (
            $studentId, $mentorId, $weekKey, $snapshot, $actionId, $payloadHash, $isTestFixture
        ) {
            $existingByAction = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableShares} WHERE student_id = %d AND action_id = %s LIMIT 1",
                $studentId,
                $actionId
            ), ARRAY_A);

            if ($existingByAction) {
                if ((string) $existingByAction['payload_hash'] !== $payloadHash
                    || (string) $existingByAction['week_key'] !== $weekKey
                    || (int) $existingByAction['mentor_id'] !== $mentorId
                ) {
                    throw new RuntimeException(
                        'Replay conflict: action_id was already used for a different weekly review share payload.',
                        409
                    );
                }
                return [
                    'replayed' => true,
                    'share'    => $this->hydrateShareRow($existingByAction),
                ];
            }

            RuntimeEngine::beginTransaction();
            try {
                $maxVer = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COALESCE(MAX(share_version), 0) FROM {$this->tableShares}
                     WHERE student_id = %d AND week_key = %s FOR UPDATE",
                    $studentId,
                    $weekKey
                ));
                $nextVer = $maxVer + 1;
                $now = current_time('mysql');

                $this->wpdb->last_error = '';
                $ok = $this->wpdb->insert($this->tableShares, [
                    'student_id'      => $studentId,
                    'mentor_id'       => $mentorId,
                    'week_key'        => $weekKey,
                    'share_version'   => $nextVer,
                    'snapshot_json'   => wp_json_encode($snapshot),
                    'action_id'       => $actionId,
                    'payload_hash'    => $payloadHash,
                    'is_test_fixture' => $isTestFixture ? 1 : 0,
                    'shared_at'       => $now,
                ], ['%d', '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%s']);

                $insertId = (int) $this->wpdb->insert_id;
                if ($ok === false || $insertId <= 0 || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to persist shared weekly review snapshot.', 500);
                }

                $row = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableShares} WHERE id = %d LIMIT 1",
                    $insertId
                ), ARRAY_A);
                if (!$row) {
                    throw new RuntimeException('Failed to read back persisted weekly review snapshot.', 500);
                }

                RuntimeEngine::commit();
                return [
                    'replayed' => false,
                    'share'    => $this->hydrateShareRow($row),
                ];
            } catch (Throwable $e) {
                RuntimeEngine::rollback();
                throw $e;
            }
        });
    }

    /**
     * Retrieve a specific shared review row scoped to an assigned student.
     */
    public function getShareById(int $shareId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableShares} WHERE id = %d LIMIT 1",
            $shareId
        ), ARRAY_A);
        return $row ? $this->hydrateShareRow($row) : null;
    }

    /**
     * Authoritative post-persistence retrievability check for the student's assigned mentor.
     */
    public function getShareForAssignedMentor(int $shareId, int $assignedMentorId, int $studentId): ?array {
        $metaMentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        if ($assignedMentorId <= 0 || $metaMentorId !== $assignedMentorId) {
            return null;
        }
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableShares}
             WHERE id = %d AND student_id = %d LIMIT 1",
            $shareId,
            $studentId
        ), ARRAY_A);
        return $row ? $this->hydrateShareRow($row) : null;
    }

    /**
     * Latest shared review snapshot for a student and week_key.
     */
    public function getLatestShareForStudentWeek(int $studentId, string $weekKey): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableShares}
             WHERE student_id = %d AND week_key = %s
             ORDER BY share_version DESC, id DESC LIMIT 1",
            $studentId,
            $weekKey
        ), ARRAY_A);
        return $row ? $this->hydrateShareRow($row) : null;
    }

    /**
     * List recent shared review snapshots for a student (latest version per week or full history).
     */
    public function listSharesForStudent(int $studentId, int $limit = 20): array {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableShares}
             WHERE student_id = %d
             ORDER BY shared_at DESC, id DESC LIMIT %d",
            $studentId,
            $limit
        ), ARRAY_A) ?: [];
        return array_map([$this, 'hydrateShareRow'], $rows);
    }

    /**
     * Persist mentor feedback + concrete suggested next action atomically with action_id replay protection.
     *
     * @return array{replayed:bool,feedback:array}
     */
    public function createFeedback(
        int $sharedReviewId,
        int $studentId,
        int $mentorId,
        string $weekKey,
        string $feedbackText,
        array $suggestedAction,
        string $actionId,
        string $payloadHash,
        bool $isTestFixture = false
    ): array {
        $actionId = trim($actionId);
        if ($actionId === '' || strlen($actionId) > 128) {
            throw new InvalidArgumentException('A valid action_id is required.');
        }

        return $this->withLock("cnm_mentor_fb_{$sharedReviewId}", function () use (
            $sharedReviewId, $studentId, $mentorId, $weekKey, $feedbackText, $suggestedAction, $actionId, $payloadHash, $isTestFixture
        ) {
            $existingByAction = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableFeedback} WHERE mentor_id = %d AND action_id = %s LIMIT 1",
                $mentorId,
                $actionId
            ), ARRAY_A);

            if ($existingByAction) {
                if ((string) $existingByAction['payload_hash'] !== $payloadHash
                    || (int) $existingByAction['shared_review_id'] !== $sharedReviewId
                    || (int) $existingByAction['student_id'] !== $studentId
                ) {
                    throw new RuntimeException(
                        'Replay conflict: action_id was already used for different mentor feedback.',
                        409
                    );
                }
                return [
                    'replayed' => true,
                    'feedback' => $this->hydrateFeedbackRow($existingByAction),
                ];
            }

            RuntimeEngine::beginTransaction();
            try {
                $now = current_time('mysql');
                $this->wpdb->last_error = '';
                $ok = $this->wpdb->insert($this->tableFeedback, [
                    'shared_review_id'      => $sharedReviewId,
                    'student_id'            => $studentId,
                    'mentor_id'             => $mentorId,
                    'week_key'              => $weekKey,
                    'feedback_text'         => $feedbackText,
                    'suggested_action_json' => wp_json_encode($suggestedAction),
                    'action_id'             => $actionId,
                    'payload_hash'          => $payloadHash,
                    'added_task_id'         => null,
                    'added_action_id'       => null,
                    'added_at'              => null,
                    'is_test_fixture'       => $isTestFixture ? 1 : 0,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ], ['%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']);

                $insertId = (int) $this->wpdb->insert_id;
                if ($ok === false || $insertId <= 0 || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException('Failed to persist mentor feedback.', 500);
                }

                $row = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT * FROM {$this->tableFeedback} WHERE id = %d LIMIT 1",
                    $insertId
                ), ARRAY_A);
                if (!$row) {
                    throw new RuntimeException('Failed to read back persisted mentor feedback.', 500);
                }

                RuntimeEngine::commit();
                return [
                    'replayed' => false,
                    'feedback' => $this->hydrateFeedbackRow($row),
                ];
            } catch (Throwable $e) {
                RuntimeEngine::rollback();
                throw $e;
            }
        });
    }

    public function getFeedbackById(int $feedbackId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableFeedback} WHERE id = %d LIMIT 1",
            $feedbackId
        ), ARRAY_A);
        return $row ? $this->hydrateFeedbackRow($row) : null;
    }

    public function findFeedbackByStudentAddedAction(int $studentId, string $addedActionId): ?array {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableFeedback} WHERE student_id = %d AND added_action_id = %s LIMIT 1",
            $studentId,
            $addedActionId
        ), ARRAY_A);
        return $row ? $this->hydrateFeedbackRow($row) : null;
    }

    public function listFeedbackForShare(int $sharedReviewId): array {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableFeedback}
             WHERE shared_review_id = %d
             ORDER BY id DESC",
            $sharedReviewId
        ), ARRAY_A) ?: [];
        return array_map([$this, 'hydrateFeedbackRow'], $rows);
    }

    public function listFeedbackForStudentWeek(int $studentId, string $weekKey): array {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableFeedback}
             WHERE student_id = %d AND week_key = %s
             ORDER BY id DESC",
            $studentId,
            $weekKey
        ), ARRAY_A) ?: [];
        return array_map([$this, 'hydrateFeedbackRow'], $rows);
    }

    public function markFeedbackAddedToPlanner(int $feedbackId, string $taskId, string $addedActionId): void {
        $now = current_time('mysql');
        $this->wpdb->last_error = '';
        $updated = $this->wpdb->update(
            $this->tableFeedback,
            [
                'added_task_id'   => $taskId,
                'added_action_id' => $addedActionId,
                'added_at'        => $now,
                'updated_at'      => $now,
            ],
            ['id' => $feedbackId],
            ['%s', '%s', '%s', '%s'],
            ['%d']
        );
        if ($updated === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException('Failed to record planner linkage on mentor feedback.', 500);
        }
    }

    protected function hydrateShareRow(array $row): array {
        $snapshot = json_decode((string) ($row['snapshot_json'] ?? '{}'), true);
        if (!is_array($snapshot)) {
            $snapshot = [];
        }
        $mentorUser = get_userdata((int) ($row['mentor_id'] ?? 0));
        return [
            'id'              => (int) $row['id'],
            'student_id'      => (int) $row['student_id'],
            'mentor_id'       => (int) $row['mentor_id'],
            'mentor_name'     => $mentorUser ? (string) $mentorUser->display_name : 'Assigned Mentor',
            'week_key'        => (string) $row['week_key'],
            'share_version'   => (int) $row['share_version'],
            'snapshot'        => [
                'what_worked'     => (string) ($snapshot['what_worked'] ?? ''),
                'what_got_in_way' => (string) ($snapshot['what_got_in_way'] ?? ''),
                'adjustments'     => array_values(is_array($snapshot['adjustments'] ?? null) ? $snapshot['adjustments'] : []),
                'mentor_question' => (string) ($snapshot['mentor_question'] ?? ''),
                'auto_summary'    => is_array($snapshot['auto_summary'] ?? null) ? $snapshot['auto_summary'] : [],
            ],
            'action_id'       => (string) $row['action_id'],
            'payload_hash'    => (string) $row['payload_hash'],
            'is_test_fixture' => !empty($row['is_test_fixture']),
            'shared_at'       => (string) $row['shared_at'],
        ];
    }

    protected function hydrateFeedbackRow(array $row): array {
        $suggested = json_decode((string) ($row['suggested_action_json'] ?? '{}'), true);
        if (!is_array($suggested)) {
            $suggested = [];
        }
        $mentorUser = get_userdata((int) ($row['mentor_id'] ?? 0));
        return [
            'id'               => (int) $row['id'],
            'shared_review_id' => (int) $row['shared_review_id'],
            'student_id'       => (int) $row['student_id'],
            'mentor_id'        => (int) $row['mentor_id'],
            'mentor_name'      => $mentorUser ? (string) $mentorUser->display_name : 'Assigned Mentor',
            'week_key'         => (string) $row['week_key'],
            'feedback_text'    => (string) $row['feedback_text'],
            'suggested_action' => [
                'title'                => (string) ($suggested['title'] ?? ''),
                'subject'              => (string) ($suggested['subject'] ?? 'General'),
                'task_type'            => (string) ($suggested['task_type'] ?? 'Practice'),
                'duration_minutes'     => (int) ($suggested['duration_minutes'] ?? 30),
                'completion_criterion' => (string) ($suggested['completion_criterion'] ?? ''),
                'target_date'          => !empty($suggested['target_date']) ? (string) $suggested['target_date'] : null,
                'lesson_id'            => !empty($suggested['lesson_id']) ? (int) $suggested['lesson_id'] : null,
            ],
            'action_id'        => (string) $row['action_id'],
            'payload_hash'     => (string) $row['payload_hash'],
            'added_task_id'    => !empty($row['added_task_id']) ? (string) $row['added_task_id'] : null,
            'added_action_id'  => !empty($row['added_action_id']) ? (string) $row['added_action_id'] : null,
            'added_at'         => !empty($row['added_at']) ? (string) $row['added_at'] : null,
            'created_at'       => (string) $row['created_at'],
            'updated_at'       => (string) $row['updated_at'],
        ];
    }
}
