<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reinforce;

use CNM\Dashboard\Database\Reinforce\ReinforceResourceRepository;
use CNM\Dashboard\Database\LessonBookmarkRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * REINFORCE Resource & Doubt Service (Slice 5)
 *
 * Coordinates:
 * 1. Entitled cheat sheets, concept diagrams, formulas, problem strategies.
 * 2. Multi-faceted filtering (subject, chapter, type, search).
 * 3. Canonical lesson bookmark creation / deletion / state checking.
 * 4. Contextual academic doubts and drafts via DoubtRepository.
 * 5. Strict parent privacy redaction (private student doubts & drafts hidden from parent observers).
 */
class ReinforceResourceService {
    protected ReinforceResourceRepository $resourceRepo;
    protected LessonBookmarkRepository $bookmarkRepo;
    protected DoubtRepository $doubtRepo;
    protected CourseRepository $courseRepo;
    protected EntitlementRepository $entitlementRepo;
    protected wpdb $wpdb;

    public function __construct(
        ?ReinforceResourceRepository $resourceRepo = null,
        ?LessonBookmarkRepository $bookmarkRepo = null,
        ?DoubtRepository $doubtRepo = null,
        ?CourseRepository $courseRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?wpdb $wpdb = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->resourceRepo = $resourceRepo ?? (function_exists('cnm_app') ? cnm_app(ReinforceResourceRepository::class) : new ReinforceResourceRepository($this->wpdb));
        $this->bookmarkRepo = $bookmarkRepo ?? (function_exists('cnm_app') ? cnm_app(LessonBookmarkRepository::class) : new LessonBookmarkRepository($this->wpdb));
        $this->doubtRepo = $doubtRepo ?? (function_exists('cnm_app') ? cnm_app(DoubtRepository::class) : new DoubtRepository($this->wpdb));
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository($this->wpdb));
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : new CourseRepository($this->entitlementRepo, $this->wpdb));
    }

    /**
     * Check if student has entitlement to REINFORCE.
     */
    public function hasEntitlement(int $studentId): bool {
        if ($studentId <= 0) {
            return false;
        }

        if (function_exists('user_can') && user_can($studentId, 'manage_options')) {
            return true;
        }

        return $this->entitlementRepo->hasAccess($studentId, 'reinforce')
            || $this->entitlementRepo->hasAccess($studentId, 'full_cnm');
    }

    /**
     * Assemble hub data for REINFORCE Reference & Doubts Library.
     *
     * @param int $studentId
     * @param array $filters (subject, chapter, type, q)
     * @param bool $isParentView
     * @param string|null $returnTo
     * @param bool $includeFixtures
     * @return array
     */
    public function getResourcesHubData(
        int $studentId,
        array $filters = [],
        bool $isParentView = false,
        ?string $returnTo = null,
        bool $includeFixtures = false
    ): array {
        $this->resourceRepo->assertSchema();

        $isEntitled = $this->hasEntitlement($studentId) || (function_exists('cnm_evaluate_subtool_access') && !empty(cnm_evaluate_subtool_access($studentId, 'reinforce', 'reinforce_resources_preview', false)['allowed']));

        // Fetch all unfiltered published resources to calculate facets
        $allPublished = $this->resourceRepo->getResources($studentId, [], $includeFixtures, $isParentView);
        $filteredRaw = $this->resourceRepo->getResources($studentId, $filters, $includeFixtures, $isParentView);
        $filtered = array_map([$this, 'sanitizeResource'], $filteredRaw);

        // Compute facets
        $subjectsFacet = [];
        $chaptersFacet = [];
        $typeCounts = [
            'all'              => count($allPublished),
            'cheat_sheet'      => 0,
            'concept_diagram'  => 0,
            'formula_sheet'    => 0,
            'problem_strategy' => 0,
        ];

        foreach ($allPublished as $res) {
            $sKey = $res['subject_key'] ?? 'physics';
            $sLabel = $res['subject_label'] ?? ucfirst($sKey);
            $chap = $res['chapter_title'] ?? 'General';
            $t = $res['resource_type'] ?? 'cheat_sheet';

            $subjectsFacet[$sKey] = [
                'key'   => $sKey,
                'label' => $sLabel,
                'count' => ($subjectsFacet[$sKey]['count'] ?? 0) + 1,
            ];

            $chaptersFacet[$chap] = [
                'title' => $chap,
                'count' => ($chaptersFacet[$chap]['count'] ?? 0) + 1,
            ];

            if (isset($typeCounts[$t])) {
                $typeCounts[$t]++;
            } else {
                $typeCounts[$t] = 1;
            }
        }

        // Student bookmarks count
        $bookmarkedCount = 0;
        if ($studentId > 0 && !$isParentView) {
            $bUids = $this->resourceRepo->getBookmarkedResourceUids($studentId);
            $bookmarkedCount = count($bUids);
        }

        // Student Doubts
        $studentDoubts = [];
        $doubtDrafts = [];
        $totalDoubtsCount = 0;
        $resolvedDoubtsCount = 0;

        if ($studentId > 0) {
            // Retrieve doubts for this student
            $rawDoubts = $this->doubtRepo->getDoubtsForStudent($studentId, ['doubt_type' => 'execution'], 100);
            $totalDoubtsCount = count($rawDoubts);
            foreach ($rawDoubts as $d) {
                if (in_array($d['status'] ?? '', ['resolved', 'closed'], true)) {
                    $resolvedDoubtsCount++;
                }
            }

            if ($isParentView) {
                // STRICT PARENT PRIVACY REDACTION:
                // Hide private questions, notes, and drafts completely from parent JSON & view!
                $studentDoubts = [];
                $doubtDrafts = [];
            } else {
                $studentDoubts = $rawDoubts;
                // Retrieve drafts for this student from tool state or lessons
                $studentDoubtsFormatted = [];
                foreach ($rawDoubts as $d) {
                    $studentDoubtsFormatted[] = [
                        'id'             => (int) $d['id'],
                        'doubt_uid'      => (string) ($d['doubt_uid'] ?? ('d_' . $d['id'])),
                        'title'          => (string) $d['title'],
                        'status'         => (string) $d['status'],
                        'reference_type' => (string) ($d['reference_type'] ?? 'general'),
                        'source_title'   => (string) ($d['source_title'] ?? ''),
                        'created_at'     => (string) ($d['created_at'] ?? ''),
                        'replies_count'  => (int) ($d['replies_count'] ?? 0),
                    ];
                }
                $studentDoubts = $studentDoubtsFormatted;
            }
        }

        return [
            'is_entitled'        => $isEntitled,
            'is_parent_view'     => $isParentView,
            'student_id'         => $studentId,
            'return_to'          => $returnTo,
            'filters'            => [
                'subject' => $filters['subject'] ?? 'all',
                'chapter' => $filters['chapter'] ?? 'all',
                'type'    => $filters['type'] ?? 'all',
                'q'       => $filters['q'] ?? '',
            ],
            'facets'             => [
                'subjects' => array_values($subjectsFacet),
                'chapters' => array_values($chaptersFacet),
                'types'    => $typeCounts,
            ],
            'resources'          => $isEntitled ? $filtered : [],
            'total_resources'    => count($allPublished),
            'matched_resources'  => $isEntitled ? count($filtered) : 0,
            'bookmarked_count'   => $bookmarkedCount,
            'doubts'             => [
                'is_redacted_for_parent' => $isParentView,
                'total_count'            => $totalDoubtsCount,
                'resolved_count'         => $resolvedDoubtsCount,
                'items'                  => $studentDoubts,
                'drafts'                 => $doubtDrafts,
            ],
        ];
    }

    /**
     * Get a single resource detail.
     */
    public function getResourceDetail(int $studentId, string $uid, bool $isParentView = false): ?array {
        $this->resourceRepo->assertSchema();

        $resource = $this->resourceRepo->getResourceByUid($uid);
        if (!$resource) {
            return null;
        }

        $resource['is_bookmarked'] = false;
        if ($studentId > 0 && !$isParentView) {
            $bookmarkedUids = $this->resourceRepo->getBookmarkedResourceUids($studentId);
            $resource['is_bookmarked'] = in_array($uid, $bookmarkedUids, true);
        }

        return $this->sanitizeResource($resource);
    }

    /**
     * Bookmark or toggle a resource for a student.
     * Reuses LessonBookmarkRepository::createBookmark.
     *
     * @param int $studentId
     * @param string $resourceUid
     * @param string|null $note
     * @param string $actionId
     * @return array
     */
    public function bookmarkResource(
        int $studentId,
        string $resourceUid,
        ?string $note = null,
        string $actionId = ''
    ): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID is required.', 400);
        }
        if (trim($resourceUid) === '') {
            throw new InvalidArgumentException('Resource UID is required.', 400);
        }
        if (trim($actionId) === '') {
            throw new InvalidArgumentException('Action ID is required for idempotent bookmarking.', 400);
        }

        $resource = $this->resourceRepo->getResourceByUid($resourceUid);
        if (!$resource) {
            throw new RuntimeException('Resource not found.', 404);
        }

        $lessonId = max(1, (int) ($resource['lesson_id'] ?? 1));
        $courseId = (int) ($resource['course_id'] ?? 0);

        // Map resource type to bookmark canonical reference_type
        $resType = $resource['resource_type'] ?? 'cheat_sheet';
        $refType = LessonBookmarkRepository::REF_HANDBOOK_SECTION;
        if ($resType === 'formula_sheet') {
            $refType = LessonBookmarkRepository::REF_FORMULA_RESOURCE;
        } elseif ($resType === 'concept_diagram') {
            $refType = LessonBookmarkRepository::REF_CONCEPT_VISUAL;
        }

        // Pack reference note
        $packedNote = LessonBookmarkRepository::packReferenceNote(
            $refType,
            $resourceUid,
            0,
            $note,
            [
                'resource_title' => $resource['title'],
                'chapter_title'  => $resource['chapter_title'],
                'subject_key'    => $resource['subject_key'],
            ]
        );

        $syntheticTs = LessonBookmarkRepository::SYNTHETIC_TS_BASE + abs(crc32($resourceUid) % 1000000);

        $bookmark = $this->bookmarkRepo->createBookmark(
            $studentId,
            $lessonId,
            $syntheticTs,
            $resource['title'],
            $packedNote,
            $actionId,
            $courseId
        );

        return [
            'status'       => 'ok',
            'bookmarked'   => true,
            'bookmark_id'  => (int) ($bookmark['id'] ?? 0),
            'resource_uid' => $resourceUid,
        ];
    }

    /**
     * Remove bookmark for a resource.
     *
     * @param int $studentId
     * @param int $bookmarkId
     * @return bool
     */
    public function removeBookmark(int $studentId, int $bookmarkId): bool {
        if ($studentId <= 0 || $bookmarkId <= 0) {
            throw new InvalidArgumentException('Student ID and bookmark ID are required.', 400);
        }

        return $this->bookmarkRepo->deleteBookmark($studentId, $bookmarkId);
    }

    /**
     * Remove bookmark by resource UID directly.
     *
     * @param int $studentId
     * @param string $resourceUid
     * @return bool
     */
    public function removeBookmarkByResourceUid(int $studentId, string $resourceUid): bool {
        if ($studentId <= 0 || trim($resourceUid) === '') {
            throw new InvalidArgumentException('Student ID and resource UID are required.', 400);
        }

        $p = $this->wpdb->prefix;
        $deleted = $this->wpdb->query($this->wpdb->prepare(
            "DELETE FROM {$p}cnm_lesson_bookmarks WHERE student_id = %d AND source_id = %s AND reference_type IN ('formula_resource', 'concept_visual', 'handbook_section')",
            $studentId,
            $resourceUid
        ));

        return $deleted !== false && $deleted > 0;
    }

    /**
     * Sanitize resource HTML content using wp_kses_post when top-level content is a string.
     * When content is a structured array, preserve structured values (such as LaTeX formulas containing '<')
     * without running wp_kses_post recursively, as templates escape them safely.
     */
    public function sanitizeResourceContent(mixed $content): mixed {
        if (is_string($content)) {
            return wp_kses_post($content);
        }
        return $content;
    }

    /**
     * Validate file_url scheme (only http://, https://, or relative / allowed).
     */
    public function validateFileUrl(?string $fileUrl): ?string {
        if ($fileUrl === null || trim($fileUrl) === '') {
            return null;
        }
        $fileUrl = trim($fileUrl);
        // Valid schemes: relative / or http/https
        if (str_starts_with($fileUrl, '/') && !str_starts_with($fileUrl, '//')) {
            return esc_url_raw($fileUrl);
        }
        $scheme = parse_url($fileUrl, PHP_URL_SCHEME);
        if ($scheme === 'http' || $scheme === 'https') {
            return esc_url_raw($fileUrl);
        }
        return null;
    }

    /**
     * Sanitize resource payload (both content and file_url).
     */
    public function sanitizeResource(array $res): array {
        if (isset($res['content'])) {
            $res['content'] = $this->sanitizeResourceContent($res['content']);
        }
        if (isset($res['file_url'])) {
            $res['file_url'] = $this->validateFileUrl($res['file_url']);
        }
        return $res;
    }

    /**
     * Submit a contextual academic doubt tied to a REINFORCE resource or lesson.
     * Reuses DoubtRepository::createDoubt.
     *
     * @param int $studentId
     * @param array $payload
     * @return array
     */
    public function submitContextualDoubt(int $studentId, array $payload): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID is required.', 400);
        }

        $resourceUid = !empty($payload['resource_uid']) ? sanitize_text_field((string) $payload['resource_uid']) : null;
        $title = trim(sanitize_text_field((string) ($payload['title'] ?? '')));
        $content = trim(wp_kses_post((string) ($payload['content'] ?? '')));
        $actionId = trim(sanitize_text_field((string) ($payload['action_id'] ?? '')));
        $contextNote = isset($payload['context_note']) ? sanitize_textarea_field((string) $payload['context_note']) : null;
        $draftUid = isset($payload['draft_uid']) ? sanitize_text_field((string) $payload['draft_uid']) : null;

        if ($title === '') {
            throw new InvalidArgumentException('Doubt question title is required.', 400);
        }
        if ($content === '') {
            throw new InvalidArgumentException('Doubt explanation / question body is required.', 400);
        }
        if ($actionId === '') {
            throw new InvalidArgumentException('Action ID is required for idempotent submission.', 400);
        }

        global $wpdb;
        $defaultCourseId = 1;
        $defaultLessonId = 1;
        if (!empty($wpdb)) {
            $courseFilter = \CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c');
            $reinforceCourse = $wpdb->get_row("SELECT c.id as course_id, l.id as lesson_id FROM {$wpdb->prefix}cnm_courses c JOIN {$wpdb->prefix}cnm_course_lessons l ON l.course_id = c.id WHERE c.product_code = 'reinforce' AND c.status = 'published' AND l.status = 'published'{$courseFilter} ORDER BY c.id ASC, l.id ASC LIMIT 1", ARRAY_A);
            if ($reinforceCourse) {
                $defaultCourseId = (int) $reinforceCourse['course_id'];
                $defaultLessonId = (int) $reinforceCourse['lesson_id'];
            }
        }

        $lessonId = $defaultLessonId;
        $courseId = $defaultCourseId;
        $sourceTitle = 'General REINFORCE';
        $refType = 'general';

        if ($resourceUid) {
            $res = $this->resourceRepo->getResourceByUid($resourceUid);
            if ($res) {
                $lessonId = max(1, (int) ($res['lesson_id'] ?? $defaultLessonId));
                $courseId = max(1, (int) ($res['course_id'] ?? $defaultCourseId));
                $sourceTitle = $res['title'];
                $resType = $res['resource_type'] ?? 'cheat_sheet';
                if ($resType === 'formula_sheet') {
                    $refType = 'formula_resource';
                } elseif ($resType === 'concept_diagram') {
                    $refType = 'concept_visual';
                } else {
                    $refType = 'handbook_section';
                }
            }
        } elseif (!empty($payload['lesson_id'])) {
            $lessonId = max(1, (int) $payload['lesson_id']);
            $courseId = max(1, (int) ($payload['course_id'] ?? $defaultCourseId));
        }

        $doubtData = [
            'student_id'     => $studentId,
            'course_id'      => $courseId,
            'lesson_id'      => $lessonId,
            'title'          => $title,
            'content'        => $content,
            'action_id'      => $actionId,
            'reference_type' => $refType,
            'source_id'      => $resourceUid ?? ('lesson_' . $lessonId),
            'source_title'   => $sourceTitle,
            'context_note'   => $contextNote,
            'draft_uid'      => $draftUid,
            'doubt_type'     => 'execution',
            'programme'      => 'reinforce',
            'source_context' => [
                'resource_uid' => $resourceUid,
                'programme'    => 'reinforce',
            ],
        ];

        $creationResult = $this->doubtRepo->createDoubt($doubtData);
        $doubt = $creationResult;
        $replayed = !empty($creationResult['is_replay']);

        return [
            'status'   => 'ok',
            'doubt'    => $doubt,
            'replayed' => $replayed,
        ];
    }

    /**
     * Get doubt drafts for a student and lesson/resource.
     */
    public function getDrafts(int $studentId, int $lessonId = 1): array {
        if ($studentId <= 0) {
            return [];
        }
        return $this->doubtRepo->getDraftsForLesson($lessonId, $studentId);
    }

    /**
     * Save a doubt draft.
     */
    public function saveDraft(int $studentId, int $lessonId, array $data): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Student ID is required.', 400);
        }
        return $this->doubtRepo->saveDraft($studentId, max(1, $lessonId), $data);
    }

    /**
     * Delete a doubt draft.
     */
    public function deleteDraft(int $studentId, int $lessonId, string $draftUid): bool {
        if ($studentId <= 0 || trim($draftUid) === '') {
            return false;
        }
        return $this->doubtRepo->deleteDraft(max(1, $lessonId), $studentId, $draftUid);
    }
}
