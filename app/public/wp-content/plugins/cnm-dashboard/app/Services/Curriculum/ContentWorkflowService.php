<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Curriculum;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntityMetaRepository;
use InvalidArgumentException;
use wpdb;

/**
 * Curriculum Content Versioning, Draft -> Review -> Published Workflow,
 * Scheduled Publishing & Revision Rollback Service (A04).
 */
class ContentWorkflowService
{
    public const VALID_STATES = ['draft', 'review', 'published'];

    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected EntityMetaRepository $metaRepo;

    public function __construct(?wpdb $wpdb = null, ?CourseRepository $courseRepo = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->courseRepo = $courseRepo ?? new CourseRepository();
        $this->metaRepo = new EntityMetaRepository($this->wpdb);
    }

    public function isSchemaReady(): bool
    {
        $tRev = $this->wpdb->prefix . 'cnm_content_revisions';
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tRev)) === $tRev;
    }

    /**
     * Capture an immutable revision snapshot of a lesson or course.
     */
    public function captureSnapshot(
        string $entityType,
        int $entityId,
        string $workflowState,
        int $actorId,
        string $summary = ''
    ): ?array {
        if ($entityId <= 0 || !$this->isSchemaReady()) {
            return null;
        }
        $cleanType = in_array($entityType, ['course', 'lesson'], true) ? $entityType : 'lesson';
        $snapshot = $this->buildEntitySnapshot($cleanType, $entityId);
        if (!$snapshot) {
            return null;
        }

        $tRev = $this->wpdb->prefix . 'cnm_content_revisions';
        $maxVer = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(MAX(version_number), 0) FROM `{$tRev}` WHERE entity_type = %s AND entity_id = %d",
            $cleanType,
            $entityId
        ));
        $nextVer = $maxVer + 1;
        $now = current_time('mysql');

        $this->wpdb->insert($tRev, [
            'entity_type'    => $cleanType,
            'entity_id'      => $entityId,
            'version_number' => $nextVer,
            'workflow_state' => in_array($workflowState, self::VALID_STATES, true) ? $workflowState : 'draft',
            'snapshot_json'  => wp_json_encode($snapshot),
            'change_summary' => mb_substr(sanitize_text_field($summary ?: 'Snapshot v' . $nextVer), 0, 250),
            'created_by'     => $actorId,
            'created_at'     => $now,
        ]);

        $revId = (int) $this->wpdb->insert_id;
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tRev}` WHERE id = %d LIMIT 1", $revId), ARRAY_A) ?: null;
    }

    /**
     * Transition a lesson from draft -> review (capturing a revision snapshot).
     */
    public function submitLessonForReview(int $lessonId, int $actorId, string $summary = ''): array
    {
        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} not found.");
        }

        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $now = current_time('mysql');
        $this->wpdb->update($tLessons, [
            'workflow_state'          => 'review',
            'submitted_for_review_by' => $actorId,
            'submitted_for_review_at' => $now,
            'updated_at'              => $now,
        ], ['id' => $lessonId]);

        $rev = $this->captureSnapshot('lesson', $lessonId, 'review', $actorId, $summary ?: 'Submitted for editorial review');

        return [
            'success'        => true,
            'lesson_id'      => $lessonId,
            'workflow_state' => 'review',
            'revision'       => $rev,
        ];
    }

    /**
     * Approve and publish a lesson immediately OR schedule it for future publication.
     */
    public function approveAndPublishLesson(
        int $lessonId,
        int $actorId,
        ?string $scheduledPublishAt = null,
        string $summary = ''
    ): array {
        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} not found.");
        }

        $now = gmdate('Y-m-d H:i:s');
        $cleanScheduled = $scheduledPublishAt ? sanitize_text_field(trim($scheduledPublishAt)) : null;
        if ($cleanScheduled === '') {
            $cleanScheduled = null;
        }
        $schedTs = $cleanScheduled !== null
            ? strtotime($cleanScheduled . (preg_match('/([Zz]|[+-]\d{2}:?\d{2})$/', $cleanScheduled) ? '' : ' UTC'))
            : false;
        $isFuture = ($schedTs !== false && $schedTs > time());

        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        if ($isFuture) {
            $schedUtc = gmdate('Y-m-d H:i:s', (int) $schedTs);
            $this->wpdb->update($tLessons, [
                'workflow_state'       => 'review',
                'scheduled_publish_at' => $schedUtc,
                'approved_by'          => $actorId,
                'approved_at'          => $now,
                'updated_at'           => $now,
            ], ['id' => $lessonId]);

            $rev = $this->captureSnapshot('lesson', $lessonId, 'review', $actorId, $summary ?: 'Approved & scheduled for ' . $schedUtc);
            return [
                'success'              => true,
                'lesson_id'            => $lessonId,
                'status'               => (string) ($lesson->status ?? 'draft'),
                'workflow_state'       => 'review',
                'scheduled_publish_at' => $schedUtc,
                'revision'             => $rev,
            ];
        }

        // Immediate publish (preserves CourseRepository publication validation when applicable)
        $validation = $this->courseRepo->validateLessonForPublication($lessonId, true, []);
        if (empty($validation['valid'])) {
            return [
                'success'           => false,
                'error'             => 'publication_requirements_not_met',
                'validation_errors' => $validation['errors'] ?? ['Lesson fails publication requirements.'],
            ];
        }

        $this->courseRepo->updateLesson($lessonId, [
            'status'                           => 'published',
            'enforce_publication_requirements' => true,
        ]);

        $this->wpdb->update($tLessons, [
            'workflow_state'       => 'published',
            'scheduled_publish_at' => null,
            'approved_by'          => $actorId,
            'approved_at'          => $now,
            'updated_at'           => $now,
        ], ['id' => $lessonId]);

        $rev = $this->captureSnapshot('lesson', $lessonId, 'published', $actorId, $summary ?: 'Approved & published');

        return [
            'success'        => true,
            'lesson_id'      => $lessonId,
            'status'         => 'published',
            'workflow_state' => 'published',
            'revision'       => $rev,
        ];
    }

    /**
     * Cron/manual sweep: publish any approved lessons whose scheduled_publish_at <= now.
     */
    public function publishDueScheduledLessons(int $actorId = 0): array
    {
        $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $now = gmdate('Y-m-d H:i:s');
        $dueIds = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT id FROM `{$tLessons}` WHERE scheduled_publish_at IS NOT NULL AND scheduled_publish_at <= %s AND status != 'published' LIMIT 50",
            $now
        )) ?: [];

        $published = [];
        $skipped = [];
        foreach ($dueIds as $lid) {
            $res = $this->approveAndPublishLesson((int) $lid, $actorId, null, 'Scheduled publish triggered');
            if (!empty($res['success'])) {
                $published[] = (int) $lid;
            } else {
                $skipped[] = ['lesson_id' => (int) $lid, 'errors' => $res['validation_errors'] ?? []];
            }
        }

        return ['published_ids' => $published, 'skipped' => $skipped];
    }

    public function listRevisions(string $entityType, int $entityId, int $limit = 30): array
    {
        if (!$this->isSchemaReady() || $entityId <= 0) {
            return [];
        }
        $cleanType = in_array($entityType, ['course', 'lesson'], true) ? $entityType : 'lesson';
        $tRev = $this->wpdb->prefix . 'cnm_content_revisions';
        return $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT id, entity_type, entity_id, version_number, workflow_state, change_summary, created_by, created_at
             FROM `{$tRev}` WHERE entity_type = %s AND entity_id = %d ORDER BY version_number DESC LIMIT %d",
            $cleanType,
            $entityId,
            max(1, min(100, $limit))
        ), ARRAY_A) ?: [];
    }

    /**
     * Rollback a lesson or course to a prior revision snapshot and record an audit snapshot.
     */
    public function rollbackRevision(int $revisionId, int $actorId): array
    {
        if (!$this->isSchemaReady() || $revisionId <= 0) {
            throw new InvalidArgumentException('Invalid revision ID.');
        }

        $tRev = $this->wpdb->prefix . 'cnm_content_revisions';
        $rev = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM `{$tRev}` WHERE id = %d LIMIT 1", $revisionId), ARRAY_A);
        if (!$rev) {
            throw new InvalidArgumentException("Revision #{$revisionId} not found.");
        }

        $snapshot = json_decode((string) $rev['snapshot_json'], true);
        if (!is_array($snapshot)) {
            throw new InvalidArgumentException('Corrupt revision snapshot JSON.');
        }

        $entityType = (string) $rev['entity_type'];
        $entityId = (int) $rev['entity_id'];
        $now = current_time('mysql');

        if ($entityType === 'lesson') {
            $tLessons = $this->wpdb->prefix . 'cnm_course_lessons';
            $update = array_filter([
                'title'          => $snapshot['title'] ?? null,
                'description'    => $snapshot['description'] ?? null,
                'status'         => $snapshot['status'] ?? 'draft',
                'workflow_state' => $snapshot['workflow_state'] ?? ($snapshot['status'] ?? 'draft'),
                'duration_seconds' => isset($snapshot['duration_seconds']) ? (int) $snapshot['duration_seconds'] : null,
                'updated_at'     => $now,
            ], static fn($v) => $v !== null);
            $this->wpdb->update($tLessons, $update, ['id' => $entityId]);

            if (!empty($snapshot['meta']) && is_array($snapshot['meta'])) {
                $this->metaRepo->set('lesson', $entityId, $snapshot['meta']);
            }
        } else {
            $tCourses = $this->wpdb->prefix . 'cnm_courses';
            $update = array_filter([
                'title'          => $snapshot['title'] ?? null,
                'description'    => $snapshot['description'] ?? null,
                'status'         => $snapshot['status'] ?? 'draft',
                'workflow_state' => $snapshot['workflow_state'] ?? ($snapshot['status'] ?? 'draft'),
                'updated_at'     => $now,
            ], static fn($v) => $v !== null);
            $this->wpdb->update($tCourses, $update, ['id' => $entityId]);
        }

        $newRev = $this->captureSnapshot(
            $entityType,
            $entityId,
            (string) ($snapshot['workflow_state'] ?? 'draft'),
            $actorId,
            'Rolled back to v' . (int) $rev['version_number']
        );

        return [
            'success'      => true,
            'entity_type'  => $entityType,
            'entity_id'    => $entityId,
            'restored_ver' => (int) $rev['version_number'],
            'new_revision' => $newRev,
        ];
    }

    protected function buildEntitySnapshot(string $entityType, int $entityId): ?array
    {
        if ($entityType === 'lesson') {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM `{$this->wpdb->prefix}cnm_course_lessons` WHERE id = %d LIMIT 1",
                $entityId
            ), ARRAY_A);
            if (!$row) {
                return null;
            }
            $row['meta'] = $this->metaRepo->get('lesson', $entityId, []);
            return $row;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM `{$this->wpdb->prefix}cnm_courses` WHERE id = %d LIMIT 1",
            $entityId
        ), ARRAY_A);
        return $row ?: null;
    }
}
