<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Admin;

use CNM\Dashboard\App\Controllers\AdminController;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\CanonicalCourseCurriculumProvisioner;
use CNM\Dashboard\Services\Curriculum\ContentWorkflowService;

/**
 * Curriculum admin operations, protected file uploads, and section quick-content
 * persistence extracted from CourseAdminController.
 */
class CourseAdminOperationsService
{
    /**
     * Build courses, taxonomy, real students, and aggregate curriculum stats for `/admin/courses`.
     *
     * @return array<string, mixed>
     */
    public function buildCurriculumOverviewData(CourseRepository $courseRepo): array
    {
        $allCourses = $courseRepo->getAllCoursesForAdmin();
        $taxonomy = $courseRepo->getAllAcademicTaxonomy();
        $publishedLessons = $courseRepo->getAllPublishedLessonsForSelect();

        $rawStudents = get_users([
            'role'    => 'student',
            'number'  => 500,
            'orderby' => 'display_name',
            'fields'  => ['ID', 'display_name', 'user_email', 'user_login'],
        ]);
        $students = array_values(array_filter(
            $rawStudents,
            static fn ($u): bool => !AdminController::isFixtureIdentity(
                (int) ($u->ID ?? 0),
                (string) ($u->user_login ?? ''),
                (string) ($u->user_email ?? '')
            )
        ));

        $curriculumStats = [
            'real_courses_count'         => 0,
            'fixture_courses_count'      => 0,
            'real_published_courses'     => 0,
            'real_draft_courses'         => 0,
            'real_live_degraded_courses' => 0,
            'real_live_degraded_lessons' => 0,
            'real_chapters_count'        => 0,
            'real_lessons_total'         => 0,
            'real_lessons_published'     => 0,
            'real_video_pending'         => 0,
            'real_mapping_pending'       => 0,
            'real_unsectioned_lessons'   => 0,
            'subject_counts'             => ['Physics' => 0, 'Chemistry' => 0, 'Mathematics' => 0, 'Biology' => 0, 'Unmapped' => 0],
            'program_real_counts'        => [],
            'program_all_counts'         => [],
        ];

        foreach ($allCourses as $c) {
            $isFixture = !empty($c['is_fixture_like']);
            $product = strtolower(trim((string) ($c['product_code'] ?? 'reconnect')));
            $curriculumStats['program_all_counts'][$product] = ($curriculumStats['program_all_counts'][$product] ?? 0) + 1;

            if ($isFixture) {
                $curriculumStats['fixture_courses_count']++;
                continue;
            }

            $curriculumStats['real_courses_count']++;
            $curriculumStats['program_real_counts'][$product] = ($curriculumStats['program_real_counts'][$product] ?? 0) + 1;

            $isPublished = (strtolower(trim((string) ($c['status'] ?? 'draft'))) === 'published');
            $curriculumStats[$isPublished ? 'real_published_courses' : 'real_draft_courses']++;
            if (!empty($c['is_live_degraded'])) {
                $curriculumStats['real_live_degraded_courses']++;
            }
            $curriculumStats['real_live_degraded_lessons'] += (int) ($c['published_degraded_lessons_count'] ?? 0);
            $curriculumStats['real_chapters_count'] += count($c['sections'] ?? []);
            $curriculumStats['real_unsectioned_lessons'] += count($c['unsectioned_lessons'] ?? []);
            $curriculumStats['real_video_pending'] += (int) ($c['video_pending_count'] ?? 0);
            $curriculumStats['real_mapping_pending'] += (int) ($c['mapping_pending_lessons_count'] ?? 0);
            $curriculumStats['real_lessons_total'] += (int) ($c['total_lessons'] ?? 0);
            $curriculumStats['real_lessons_published'] += (int) ($c['published_lessons'] ?? 0);

            $rawSubj = trim((string) ($c['subject_name'] ?? ''));
            $normSubj = match (true) {
                strcasecmp($rawSubj, 'Physics') === 0 => 'Physics',
                strcasecmp($rawSubj, 'Chemistry') === 0 => 'Chemistry',
                in_array(strtolower($rawSubj), ['mathematics', 'math', 'maths'], true) => 'Mathematics',
                strcasecmp($rawSubj, 'Biology') === 0 => 'Biology',
                default => 'Unmapped',
            };
            $curriculumStats['subject_counts'][$normSubj]++;
        }

        return [
            'courses'          => $allCourses,
            'students'         => $students,
            'taxonomy'         => $taxonomy,
            'publishedLessons' => $publishedLessons,
            'curriculumStats'  => $curriculumStats,
        ];
    }

    /**
     * Validate and store a protected PDF resource for a lesson.
     *
     * @param array<string, mixed> $uploaded
     * @param array<string, mixed> $params
     * @return array{status: int, body: array<string, mixed>}
     */
    public function uploadLessonResourceFile(CourseRepository $courseRepo, int $lessonId, array $uploaded, array $params): array
    {
        $tmpPath = (string) $uploaded['tmp_name'];
        $origName = (string) $uploaded['name'];
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_type', 'message' => 'Protected resources must be PDF files (.pdf). Received: ' . $ext]];
        }

        $detectedMime = $this->detectMimeType($tmpPath);
        if ($detectedMime !== 'application/pdf') {
            return ['status' => 400, 'body' => ['error' => 'invalid_mime_type', 'message' => 'Detected MIME type is not application/pdf. Received: ' . $detectedMime]];
        }
        if ($fileSize > 25 * 1024 * 1024) {
            return ['status' => 400, 'body' => ['error' => 'File size exceeds maximum allowed limit (25MB).']];
        }

        $storageDir = defined('ABSPATH')
            ? dirname(untrailingslashit(ABSPATH)) . '/protected_resources'
            : dirname(dirname(dirname(dirname(dirname(__DIR__))))) . '/app/protected_resources';
        $this->ensureProtectedDirectory($storageDir);

        $existingMeta = $courseRepo->getLessonMeta($lessonId);
        $oldFilename = !empty($existingMeta['resource_filename']) ? (string) $existingMeta['resource_filename'] : null;

        $sanitizedBase = sanitize_file_name(pathinfo($origName, PATHINFO_FILENAME));
        $uniqueFilename = sprintf('res_%d_%s_%s.pdf', $lessonId, bin2hex(random_bytes(8)), $sanitizedBase);
        $targetPath = $storageDir . '/' . $uniqueFilename;

        if (!$this->storeUploadedFile($tmpPath, $targetPath)) {
            return ['status' => 500, 'body' => ['error' => 'Failed to store protected PDF.']];
        }

        $resourceTitle = !empty($params['resource_title'])
            ? sanitize_text_field((string) $params['resource_title'])
            : pathinfo($origName, PATHINFO_FILENAME);

        $attached = false;
        try {
            $attached = $courseRepo->attachLessonResource($lessonId, [
                'title'         => $resourceTitle,
                'filename'      => $uniqueFilename,
                'original_name' => $origName,
                'filesize'      => $fileSize,
            ]);
        } catch (\Throwable $e) {
            $attached = false;
        }

        if (!$attached) {
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            return ['status' => 500, 'body' => ['error' => 'resource_attachment_failed', 'message' => 'Failed to persist resource metadata. Uploaded file was removed from storage.']];
        }

        $resourcePayload = [
            'title'         => $resourceTitle,
            'filename'      => $uniqueFilename,
            'original_name' => $origName,
            'filesize'      => $fileSize,
            'url'           => site_url('/dashboard/courses/lesson/' . $lessonId . '/resource'),
        ];

        if ($oldFilename && $oldFilename !== $uniqueFilename) {
            $oldFullPath = $storageDir . '/' . basename($oldFilename);
            if (file_exists($oldFullPath)) {
                $removed = @unlink($oldFullPath);
                if (!$removed && file_exists($oldFullPath)) {
                    return [
                        'status' => 200,
                        'body'   => [
                            'success'         => true,
                            'message'         => 'New PDF attached, but removing superseded file failed.',
                            'warning'         => 'superseded_file_cleanup_failed',
                            'superseded_file' => $oldFilename,
                            'resource'        => $resourcePayload,
                        ],
                    ];
                }
            }
        }

        return ['status' => 201, 'body' => ['success' => true, 'message' => 'Protected PDF uploaded successfully.', 'resource' => $resourcePayload]];
    }

    /**
     * Validate and store an MP4 lecture video for a lesson.
     *
     * @param array<string, mixed> $uploaded
     * @param array<string, mixed> $params
     * @return array{status: int, body: array<string, mixed>}
     */
    public function uploadLessonVideoFile(CourseRepository $courseRepo, object $lesson, array $uploaded, array $params): array
    {
        $lessonId = (int) $lesson->id;
        $tmpPath = (string) $uploaded['tmp_name'];
        $origName = (string) ($params['original_name'] ?? $uploaded['name']);
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'mp4') {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_type', 'message' => 'Lecture videos must be MP4 (.mp4) files. Received: .' . $ext]];
        }
        if ($fileSize <= 0 || $fileSize > 300 * 1024 * 1024) {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_size', 'message' => 'Video file size must be between 1 byte and 300MB.']];
        }

        $detectedMime = $this->detectMimeType($tmpPath);
        $headerBytes = @file_get_contents($tmpPath, false, null, 0, 32);
        $hasFtypBox = ($headerBytes !== false && strpos($headerBytes, 'ftyp') !== false);
        if (!in_array($detectedMime, ['video/mp4', 'application/mp4', 'application/octet-stream'], true) || !$hasFtypBox) {
            return ['status' => 400, 'body' => ['error' => 'invalid_mime_type', 'message' => 'Uploaded file is not a valid MP4 container (missing ISO ftyp box or invalid MIME: ' . $detectedMime . ').']];
        }

        $videosDir = $courseRepo->getProtectedResourcesBaseDir() . '/videos';
        $this->ensureProtectedDirectory($videosDir);

        $sanitizedBase = preg_replace('/[^a-zA-Z0-9_\-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
        if ($sanitizedBase === '') {
            $sanitizedBase = 'lecture';
        }
        $mediaReference = sprintf('lecture_%d_%s_%s', $lessonId, substr(bin2hex(random_bytes(4)), 0, 8), substr((string) $sanitizedBase, 0, 40));
        $uniqueFilename = $mediaReference . '.mp4';
        $targetPath = $videosDir . '/' . $uniqueFilename;

        if (!$this->storeUploadedFile($tmpPath, $targetPath)) {
            return ['status' => 500, 'body' => ['error' => 'storage_write_failed', 'message' => 'Failed to write lecture video to protected storage.']];
        }

        $durationSeconds = isset($params['duration_seconds']) ? max(0, (int) $params['duration_seconds']) : (int) $lesson->duration_seconds;
        $storedSize = (int) filesize($targetPath);
        $attached = $courseRepo->attachLessonVideo($lessonId, [
            'media_reference'  => $mediaReference,
            'filename'         => $uniqueFilename,
            'original_name'    => $origName,
            'filesize'         => $storedSize,
            'duration_seconds' => $durationSeconds,
        ]);

        if (!$attached) {
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            return ['status' => 500, 'body' => ['error' => 'video_attachment_failed', 'message' => 'Failed to persist lecture video metadata.']];
        }

        return [
            'status' => 201,
            'body'   => [
                'success' => true,
                'message' => 'Lecture video uploaded and verified for protected Range streaming.',
                'video'   => [
                    'lesson_id'         => $lessonId,
                    'media_reference'   => $mediaReference,
                    'filename'          => $uniqueFilename,
                    'original_name'     => $origName,
                    'filesize'          => $storedSize,
                    'duration_seconds'  => $durationSeconds > 0 ? $durationSeconds : (int) $lesson->duration_seconds,
                    'processing_status' => 'ready',
                ],
            ],
        ];
    }

    /**
     * Validate and store WebVTT (.vtt) captions for a lesson.
     *
     * @param array<string, mixed> $uploaded
     * @param array<string, mixed> $params
     * @return array{status: int, body: array<string, mixed>}
     */
    public function uploadLessonCaptionsFile(CourseRepository $courseRepo, int $lessonId, array $uploaded, array $params): array
    {
        $tmpPath = (string) $uploaded['tmp_name'];
        $origName = (string) $uploaded['name'];
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($ext !== 'vtt') {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_type', 'message' => 'Captions must be WebVTT (.vtt) files. Received: .' . $ext]];
        }
        if ($fileSize <= 0 || $fileSize > 5 * 1024 * 1024) {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_size', 'message' => 'Captions file must be under 5MB.']];
        }

        $contentSample = (string) @file_get_contents($tmpPath, false, null, 0, 64);
        $cleanSample = preg_replace('/^\xEF\xBB\xBF/', '', ltrim($contentSample));
        if (stripos((string) $cleanSample, 'WEBVTT') !== 0) {
            return ['status' => 400, 'body' => ['error' => 'invalid_vtt_header', 'message' => 'Captions file must begin with a valid WEBVTT header.']];
        }

        $captionsDir = $courseRepo->getProtectedResourcesBaseDir() . '/captions';
        $this->ensureProtectedDirectory($captionsDir);

        $uniqueFilename = sprintf('cap_%d_%s.vtt', $lessonId, substr(bin2hex(random_bytes(6)), 0, 12));
        $targetPath = $captionsDir . '/' . $uniqueFilename;
        if (!$this->storeUploadedFile($tmpPath, $targetPath)) {
            return ['status' => 500, 'body' => ['error' => 'Failed to store captions file.']];
        }

        $label = !empty($params['label']) ? sanitize_text_field((string) $params['label']) : 'English';
        $srclang = !empty($params['srclang']) ? sanitize_text_field((string) $params['srclang']) : 'en';

        $attached = $courseRepo->attachLessonCaptions($lessonId, [
            'filename'      => $uniqueFilename,
            'original_name' => $origName,
            'filesize'      => $fileSize,
            'label'         => $label,
            'srclang'       => $srclang,
        ]);

        if (!$attached) {
            if (file_exists($targetPath)) {
                @unlink($targetPath);
            }
            return ['status' => 500, 'body' => ['error' => 'Failed to save captions metadata.']];
        }

        return [
            'status' => 201,
            'body'   => [
                'success'  => true,
                'message'  => 'WebVTT captions attached successfully.',
                'captions' => [
                    'filename'      => $uniqueFilename,
                    'original_name' => $origName,
                    'filesize'      => $fileSize,
                    'label'         => $label,
                    'srclang'       => $srclang,
                    'url'           => site_url('/dashboard/courses/lesson/' . $lessonId . '/captions.vtt'),
                ],
            ],
        ];
    }

    /**
     * Validate, sanitize (SVG), and store a concept visual file for a lesson.
     *
     * @param array<string, mixed> $uploaded
     * @param array<string, mixed> $params
     * @return array{status: int, body: array<string, mixed>}
     */
    public function uploadLessonVisualFile(CourseRepository $courseRepo, int $lessonId, array $uploaded, array $params): array
    {
        $tmpPath = (string) $uploaded['tmp_name'];
        $origName = (string) $uploaded['name'];
        $fileSize = (int) $uploaded['size'];

        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExts = [
            'svg'  => ['image/svg+xml', 'text/xml', 'application/xml', 'text/plain', 'text/html'],
            'png'  => ['image/png'],
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'webp' => ['image/webp'],
        ];
        if (!isset($allowedExts[$ext])) {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_type', 'message' => 'Concept visuals must be SVG, PNG, JPG, or WebP. Received: .' . $ext]];
        }
        if ($fileSize <= 0 || $fileSize > 10 * 1024 * 1024) {
            return ['status' => 400, 'body' => ['error' => 'invalid_file_size', 'message' => 'Concept visual file must be under 10MB.']];
        }

        $detectedMime = $this->detectMimeType($tmpPath);
        if (!in_array($detectedMime, $allowedExts[$ext], true)) {
            return ['status' => 400, 'body' => ['error' => 'invalid_mime_type', 'message' => 'Detected MIME type (' . $detectedMime . ') does not match .' . $ext . '.']];
        }

        $canonicalMime = ($ext === 'svg') ? 'image/svg+xml' : $detectedMime;
        $sanitizedSvg = null;
        if ($ext === 'svg') {
            $svgRaw = (string) @file_get_contents($tmpPath);
            $sanitizedSvg = $courseRepo->sanitizeAndValidateSvg($svgRaw);
            if ($sanitizedSvg === null) {
                return ['status' => 400, 'body' => ['error' => 'invalid_svg_content', 'message' => 'SVG file must contain a valid <svg> element and must not contain executable scripts, event handlers, or external references.']];
            }
        }

        $visualsDir = $courseRepo->getProtectedResourcesBaseDir() . '/visuals';
        $this->ensureProtectedDirectory($visualsDir);

        $visualId = 'vis_' . substr(bin2hex(random_bytes(5)), 0, 10);
        $uniqueFilename = sprintf('vis_%d_%s.%s', $lessonId, $visualId, $ext);
        $targetPath = $visualsDir . '/' . $uniqueFilename;

        if ($ext === 'svg' && $sanitizedSvg !== null) {
            if (@file_put_contents($targetPath, $sanitizedSvg) === false) {
                return ['status' => 500, 'body' => ['error' => 'Failed to store concept visual file.']];
            }
        } elseif (!$this->storeUploadedFile($tmpPath, $targetPath)) {
            return ['status' => 500, 'body' => ['error' => 'Failed to store concept visual file.']];
        }

        $labels = [];
        if (!empty($params['labels'])) {
            if (is_string($params['labels'])) {
                $decoded = json_decode($params['labels'], true);
                if (is_array($decoded)) {
                    $labels = $decoded;
                }
            } elseif (is_array($params['labels'])) {
                $labels = $params['labels'];
            }
        }

        $entry = $courseRepo->addLessonVisual($lessonId, [
            'id'            => $visualId,
            'title'         => $params['title'] ?? pathinfo($origName, PATHINFO_FILENAME),
            'caption'       => $params['caption'] ?? '',
            'alt_text'      => $params['alt_text'] ?? ($params['title'] ?? pathinfo($origName, PATHINFO_FILENAME)),
            'labels'        => $labels,
            'filename'      => $uniqueFilename,
            'original_name' => $origName,
            'filesize'      => $fileSize,
            'mime'          => $canonicalMime,
        ]);
        $entry['url'] = site_url('/dashboard/courses/lesson/' . $lessonId . '/visual/' . rawurlencode($visualId));

        return ['status' => 201, 'body' => ['success' => true, 'message' => 'Concept visual uploaded and attached.', 'visual' => $entry]];
    }

    /**
     * Save or update a chapter section's primary lesson, supplements, formula card, exercises, and MCQ checkpoint.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function saveSectionQuickContent(
        CourseRepository $courseRepo,
        CheckpointRepository $checkpointRepo,
        object $section,
        object $course,
        array $params,
        int $actorId
    ): array {
        global $wpdb;
        $tLessons = $wpdb->prefix . 'cnm_course_lessons';
        $now = current_time('mysql');
        $sectionId = (int) $section->id;
        $courseId = (int) $section->course_id;

        $secMeta = $courseRepo->getSectionMeta($sectionId);
        $courseMeta = $courseRepo->getCourseMeta($courseId);

        $sortOrder = isset($params['sort_order']) ? max(1, (int) $params['sort_order']) : max(1, (int) $section->sort_order);
        if ($sortOrder !== (int) $section->sort_order) {
            $courseRepo->updateSection($sectionId, ['sort_order' => $sortOrder]);
        }

        $allowBookmarks = array_key_exists('allow_bookmarks', $params) ? (bool) $params['allow_bookmarks'] : (bool) ($secMeta['allow_bookmarks'] ?? true);
        $allowDoubts = array_key_exists('allow_doubts', $params) ? (bool) $params['allow_doubts'] : (bool) ($secMeta['allow_doubts'] ?? true);
        $secMeta['allow_bookmarks'] = $allowBookmarks;
        $secMeta['allow_doubts'] = $allowDoubts;

        $slot = $this->resolveOrCreatePrimaryLesson($wpdb, $tLessons, $courseRepo, $section, $params, $sortOrder, $now);
        $lessonId = $slot['lesson_id'];
        $videoRef = $slot['video_ref'];

        $lesMeta = $courseRepo->getLessonMeta($lessonId);
        if (!empty($secMeta['subject_id']) && empty($lesMeta['subject_id'])) {
            $lesMeta['subject_id'] = (int) $secMeta['subject_id'];
        } elseif (!empty($courseMeta['subject_id']) && empty($lesMeta['subject_id'])) {
            $lesMeta['subject_id'] = (int) $courseMeta['subject_id'];
        }
        if (!empty($secMeta['topic_id']) && empty($lesMeta['topic_id'])) {
            $lesMeta['topic_id'] = (int) $secMeta['topic_id'];
        }
        if (!empty($secMeta['sub_topic_id']) && empty($lesMeta['sub_topic_id'])) {
            $lesMeta['sub_topic_id'] = (int) $secMeta['sub_topic_id'];
        }
        $lesMeta['allow_bookmarks'] = $allowBookmarks;
        $lesMeta['allow_doubts'] = $allowDoubts;

        $this->applyQuickMediaAndDocsMeta($lesMeta, $secMeta, $section, $params, $videoRef, $now);
        $this->mergeQuickFormulaCard($lesMeta, $secMeta, $section, $params, $now);
        $this->mergeQuickExercise($lesMeta, $secMeta, $section, $params, $lessonId, $now);

        $checkpointData = $this->upsertQuickMcq($checkpointRepo, $section, $params, $lesMeta, $lessonId, $actorId);
        $qCount = ($checkpointData && !empty($checkpointData['questions']) && is_array($checkpointData['questions']))
            ? count($checkpointData['questions'])
            : 0;
        $lesMeta['checkpoint_questions_count'] = $qCount;

        $courseRepo->saveLessonMeta($lessonId, $lesMeta);
        $courseRepo->saveSectionMeta($sectionId, $secMeta);

        return $this->buildQuickContentResponse($courseRepo, $course, $section, $lesMeta, $checkpointData, $lessonId, $sortOrder, $videoRef, $qCount, $allowBookmarks, $allowDoubts, $actorId);
    }

    private function detectMimeType(string $tmpPath): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = (string) finfo_file($finfo, $tmpPath);
        finfo_close($finfo);
        return $detectedMime;
    }

    private function ensureProtectedDirectory(string $dir): void
    {
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
            file_put_contents($dir . '/.htaccess', "Deny from all\n");
            file_put_contents($dir . '/index.php', "<?php // Silence is golden.\n");
        }
    }

    private function storeUploadedFile(string $tmpPath, string $targetPath): bool
    {
        if (move_uploaded_file($tmpPath, $targetPath)) {
            return true;
        }
        return @copy($tmpPath, $targetPath);
    }

    /**
     * @param array<string, mixed> $params
     * @return array{lesson_id: int, video_ref: string}
     */
    private function resolveOrCreatePrimaryLesson(
        \wpdb $wpdb,
        string $tLessons,
        CourseRepository $courseRepo,
        object $section,
        array $params,
        int $sortOrder,
        string $now
    ): array {
        $sectionId = (int) $section->id;
        $courseId = (int) $section->course_id;
        $requestedLessonId = !empty($params['lesson_id']) ? (int) $params['lesson_id'] : 0;
        $primaryLessonRow = null;
        if ($requestedLessonId > 0) {
            $candidate = $courseRepo->getLessonById($requestedLessonId);
            if ($candidate && (int) $candidate->section_id === $sectionId) {
                $primaryLessonRow = $candidate;
            }
        }
        if (!$primaryLessonRow) {
            $secLessons = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tLessons} WHERE section_id = %d ORDER BY sort_order ASC, id ASC",
                $sectionId
            ));
            if (!empty($secLessons)) {
                $primaryLessonRow = $secLessons[0];
            }
        }

        $targetStatus = (isset($params['status']) && in_array($params['status'], ['published', 'draft'], true))
            ? (string) $params['status']
            : ($primaryLessonRow ? (string) $primaryLessonRow->status : 'published');

        $existingMediaRef = $primaryLessonRow ? trim((string) $primaryLessonRow->media_reference) : '';
        $hasExistingRealVideo = ($existingMediaRef !== '' && basename($existingMediaRef) !== 'sample_lecture.mp4');
        $incomingVideoRef = array_key_exists('video_reference', $params)
            ? sanitize_text_field(trim((string) $params['video_reference']))
            : '';

        if ($incomingVideoRef !== '') {
            $videoRef = ($hasExistingRealVideo && basename($incomingVideoRef) === 'sample_lecture.mp4') ? $existingMediaRef : $incomingVideoRef;
        } elseif ($existingMediaRef !== '') {
            $videoRef = $existingMediaRef;
        } else {
            $videoRef = (!$primaryLessonRow && $targetStatus === 'published') ? 'sample_lecture.mp4' : '';
        }

        $durationSeconds = isset($params['duration_seconds']) && (int) $params['duration_seconds'] > 0
            ? (int) $params['duration_seconds']
            : ($primaryLessonRow && (int) $primaryLessonRow->duration_seconds > 0 ? (int) $primaryLessonRow->duration_seconds : 900);

        if (!$primaryLessonRow) {
            $cleanTitle = CanonicalCourseCurriculumProvisioner::cleanChapterTitle((string) $section->title);
            $baseSlug = sanitize_title($cleanTitle) ?: ('chapter-' . $sectionId);
            $wpdb->insert($tLessons, [
                'course_id'                => $courseId,
                'section_id'               => $sectionId,
                'slug'                     => sprintf('ch-%02d-%s-%d', $sortOrder, $baseSlug, $sectionId),
                'title'                    => $cleanTitle,
                'description'              => !empty($params['handbook_summary'])
                    ? wp_kses_post((string) $params['handbook_summary'])
                    : sprintf('Core concept lecture and study materials for %s.', $cleanTitle),
                'media_provider'           => 'local_fixture',
                'media_reference'          => $videoRef,
                'duration_seconds'         => $durationSeconds,
                'sort_order'               => 1,
                'status'                   => $targetStatus,
                'completion_threshold_pct' => 85,
                'created_at'               => $now,
                'updated_at'               => $now,
            ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']);
            return ['lesson_id' => (int) $wpdb->insert_id, 'video_ref' => $videoRef];
        }

        $lessonId = (int) $primaryLessonRow->id;
        $updateLessonCols = ['duration_seconds' => $durationSeconds, 'status' => $targetStatus, 'updated_at' => $now];
        $updateLessonFmts = ['%d', '%s', '%s'];
        if ($videoRef !== '' && !($hasExistingRealVideo && basename($videoRef) === 'sample_lecture.mp4')) {
            $updateLessonCols['media_reference'] = $videoRef;
            $updateLessonFmts[] = '%s';
        }
        if (!empty($params['handbook_summary'])) {
            $updateLessonCols['description'] = wp_kses_post((string) $params['handbook_summary']);
            $updateLessonFmts[] = '%s';
        }
        $wpdb->update($tLessons, $updateLessonCols, ['id' => $lessonId], $updateLessonFmts, ['%d']);

        return ['lesson_id' => $lessonId, 'video_ref' => $videoRef];
    }

    /**
     * @param array<string, mixed> $lesMeta
     * @param array<string, mixed> $secMeta
     * @param array<string, mixed> $params
     */
    private function applyQuickMediaAndDocsMeta(array &$lesMeta, array &$secMeta, object $section, array $params, string $videoRef, string $now): void
    {
        if ($videoRef !== '') {
            $lesMeta['video_url'] = $videoRef;
            $lesMeta['video_filename'] = basename($videoRef);
            $secMeta['video_reference'] = $videoRef;
        }
        if (array_key_exists('captions_url', $params)) {
            $capUrl = sanitize_text_field(trim((string) $params['captions_url']));
            if ($capUrl !== '') {
                $lesMeta['captions_url'] = $capUrl;
                $lesMeta['captions_filename'] = basename($capUrl);
                $lesMeta['captions_original_name'] = basename($capUrl);
                $lesMeta['captions_label'] = 'English';
                $lesMeta['captions_srclang'] = 'en';
                $secMeta['captions_url'] = $capUrl;
            }
        }

        $pdfUrl = array_key_exists('pdf_url', $params) ? sanitize_text_field(trim((string) $params['pdf_url'])) : '';
        $pdfTitle = array_key_exists('pdf_title', $params) ? sanitize_text_field(trim((string) $params['pdf_title'])) : '';
        if ($pdfUrl !== '') {
            $lesMeta['pdf_url'] = $pdfUrl;
            $lesMeta['resource_filename'] = basename($pdfUrl);
            $lesMeta['resource_original_name'] = basename($pdfUrl);
            $lesMeta['resource_title'] = $pdfTitle !== '' ? $pdfTitle : ($section->title . ' Study Notes');
            $lesMeta['resource_mime'] = 'application/pdf';
            $secMeta['pdf_url'] = $pdfUrl;
            $secMeta['pdf_title'] = $lesMeta['resource_title'];
        } elseif ($pdfTitle !== '') {
            $lesMeta['resource_title'] = $pdfTitle;
            $secMeta['pdf_title'] = $pdfTitle;
        }

        $handbookSummary = array_key_exists('handbook_summary', $params) ? sanitize_textarea_field(trim((string) $params['handbook_summary'])) : '';
        if ($handbookSummary !== '') {
            $secMeta['handbook_summary'] = $handbookSummary;
            $existingHb = isset($lesMeta['handbook']) && is_array($lesMeta['handbook']) ? $lesMeta['handbook'] : [];
            $hbSections = !empty($existingHb['sections']) && is_array($existingHb['sections']) ? $existingHb['sections'] : [];
            if (empty($hbSections)) {
                $hbSections = [[
                    'id'           => 'sec-1',
                    'heading'      => $section->title . ' — Core Concept Summary',
                    'title'        => $section->title . ' — Core Concept Summary',
                    'body'         => '<p>' . esc_html($handbookSummary) . '</p>',
                    'content'      => '<p>' . esc_html($handbookSummary) . '</p>',
                    'key_takeaway' => $handbookSummary,
                    'formula_note' => sanitize_text_field((string) ($params['formula_expression'] ?? '')),
                ]];
            } else {
                $hbSections[0]['key_takeaway'] = $handbookSummary;
                $hbSections[0]['body'] = '<p>' . esc_html($handbookSummary) . '</p>';
                $hbSections[0]['content'] = '<p>' . esc_html($handbookSummary) . '</p>';
            }
            $lesMeta['handbook'] = [
                'title'      => $pdfTitle !== '' ? $pdfTitle : ($section->title . ' — Concept Handbook'),
                'subtitle'   => $handbookSummary,
                'summary'    => $handbookSummary,
                'sections'   => $hbSections,
                'updated_at' => $now,
            ];
        }
    }

    /**
     * @param array<string, mixed> $lesMeta
     * @param array<string, mixed> $secMeta
     * @param array<string, mixed> $params
     */
    private function mergeQuickFormulaCard(array &$lesMeta, array &$secMeta, object $section, array $params, string $now): void
    {
        $formulaExpr = array_key_exists('formula_expression', $params) ? sanitize_text_field(trim((string) $params['formula_expression'])) : '';
        if ($formulaExpr === '') {
            return;
        }
        $formulaCond = array_key_exists('formula_conditions', $params) ? sanitize_textarea_field(trim((string) $params['formula_conditions'])) : '';
        $resolvedCond = $formulaCond !== '' ? $formulaCond : 'Valid under standard SI frame and equilibrium boundary conditions.';
        $secMeta['formula_expression'] = $formulaExpr;
        $secMeta['formula_conditions'] = $resolvedCond;

        $existingFormulaCards = [];
        if (isset($lesMeta['formula_cards']) && is_array($lesMeta['formula_cards'])) {
            $existingFormulaCards = array_values(array_filter($lesMeta['formula_cards'], 'is_array'));
        } elseif (isset($lesMeta['formula_chart']['entries']) && is_array($lesMeta['formula_chart']['entries'])) {
            $existingFormulaCards = array_values(array_filter($lesMeta['formula_chart']['entries'], 'is_array'));
        } elseif (isset($lesMeta['formula_chart']['formulas']) && is_array($lesMeta['formula_chart']['formulas'])) {
            $existingFormulaCards = array_values(array_filter($lesMeta['formula_chart']['formulas'], 'is_array'));
        }

        $requestedFormulaId = isset($params['formula_id']) ? sanitize_key((string) $params['formula_id']) : '';
        $formulaLabel = isset($params['formula_label']) && trim((string) $params['formula_label']) !== ''
            ? sanitize_text_field(trim((string) $params['formula_label']))
            : ($section->title . ' Key Relation');

        $matchedIdx = null;
        $usedIds = [];
        foreach ($existingFormulaCards as $fIdx => $fCard) {
            $cid = (string) ($fCard['id'] ?? '');
            if ($cid !== '') {
                $usedIds[$cid] = true;
            }
            if ($requestedFormulaId !== '' && $cid === $requestedFormulaId) {
                $matchedIdx = $fIdx;
            } elseif ($matchedIdx === null && strcasecmp(trim((string) ($fCard['expression'] ?? '')), $formulaExpr) === 0) {
                $matchedIdx = $fIdx;
            }
        }

        if ($matchedIdx !== null) {
            $existingFormulaCards[$matchedIdx]['expression'] = $formulaExpr;
            $existingFormulaCards[$matchedIdx]['conditions'] = $resolvedCond;
            if (empty($existingFormulaCards[$matchedIdx]['label'])) {
                $existingFormulaCards[$matchedIdx]['label'] = $formulaLabel;
            }
            if (empty($existingFormulaCards[$matchedIdx]['name'])) {
                $existingFormulaCards[$matchedIdx]['name'] = $existingFormulaCards[$matchedIdx]['label'];
            }
        } else {
            $nextNum = count($existingFormulaCards) + 1;
            $newId = $requestedFormulaId !== '' ? $requestedFormulaId : ('formula_' . $nextNum);
            while (isset($usedIds[$newId])) {
                $nextNum++;
                $newId = 'formula_' . $nextNum;
            }
            $existingFormulaCards[] = [
                'id'         => $newId,
                'label'      => $formulaLabel,
                'name'       => $formulaLabel,
                'expression' => $formulaExpr,
                'units'      => 'SI Units',
                'conditions' => $resolvedCond,
                'symbols'    => [],
            ];
        }

        $mergedCards = array_values($existingFormulaCards);
        $existingChart = (isset($lesMeta['formula_chart']) && is_array($lesMeta['formula_chart'])) ? $lesMeta['formula_chart'] : [];
        $lesMeta['formula_cards'] = $mergedCards;
        $lesMeta['formula_chart'] = [
            'title'      => !empty($existingChart['title']) ? $existingChart['title'] : ($section->title . ' — Formula Chart'),
            'summary'    => !empty($existingChart['summary']) ? $existingChart['summary'] : $resolvedCond,
            'overview'   => !empty($existingChart['overview']) ? $existingChart['overview'] : $resolvedCond,
            'formulas'   => $mergedCards,
            'entries'    => $mergedCards,
            'updated_at' => $now,
        ];
    }

    /**
     * @param array<string, mixed> $lesMeta
     * @param array<string, mixed> $secMeta
     * @param array<string, mixed> $params
     */
    private function mergeQuickExercise(array &$lesMeta, array &$secMeta, object $section, array $params, int $lessonId, string $now): void
    {
        $exTitle = array_key_exists('exercise_title', $params) ? sanitize_text_field(trim((string) $params['exercise_title'])) : '';
        $exPrompt = array_key_exists('exercise_prompt', $params) ? sanitize_textarea_field(trim((string) $params['exercise_prompt'])) : '';
        if ($exTitle === '' && $exPrompt === '') {
            return;
        }
        $exSol = array_key_exists('exercise_solution', $params) ? sanitize_textarea_field(trim((string) $params['exercise_solution'])) : '';
        $existingExercises = isset($lesMeta['chapter_exercises']) && is_array($lesMeta['chapter_exercises']) ? $lesMeta['chapter_exercises'] : [];

        $newExercise = [
            'id'                => 'ex_' . $lessonId . '_' . (count($existingExercises) + 1),
            'title'             => $exTitle !== '' ? $exTitle : ($section->title . ' Practice Drill'),
            'prompt'            => $exPrompt !== '' ? $exPrompt : ('Solve the core application problem for ' . $section->title . '.'),
            'problem_statement' => $exPrompt !== '' ? $exPrompt : ('Solve the core application problem for ' . $section->title . '.'),
            'solution'          => $exSol,
            'hint'              => $exSol,
            'updated_at'        => $now,
        ];
        $replaced = false;
        foreach ($existingExercises as $eIdx => $exItem) {
            if (strcasecmp((string) ($exItem['title'] ?? ''), $newExercise['title']) === 0) {
                $existingExercises[$eIdx] = $newExercise;
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $existingExercises[] = $newExercise;
        }
        $lesMeta['chapter_exercises'] = array_values($existingExercises);
        $secMeta['chapter_exercises'] = $lesMeta['chapter_exercises'];
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $lesMeta
     * @return array<string, mixed>|null
     */
    private function upsertQuickMcq(
        CheckpointRepository $checkpointRepo,
        object $section,
        array $params,
        array $lesMeta,
        int $lessonId,
        int $actorId
    ): ?array {
        $checkpointData = $checkpointRepo->getCheckpointByLesson($lessonId, false);
        if (empty($params['mcq_question']) || !is_array($params['mcq_question'])) {
            return $checkpointData;
        }

        $mcq = $params['mcq_question'];
        $qText = sanitize_textarea_field(trim((string) ($mcq['question_text'] ?? '')));
        if ($qText === '') {
            return $checkpointData;
        }

        $rawChoices = is_array($mcq['choices'] ?? null) ? $mcq['choices'] : [];
        $normChoices = [];
        if (isset($rawChoices['A']) || isset($rawChoices['B'])) {
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                $cText = sanitize_text_field(trim((string) ($rawChoices[$letter] ?? ('Option ' . $letter))));
                $normChoices[] = ['id' => $letter, 'text' => $cText !== '' ? $cText : ('Option ' . $letter)];
            }
        } else {
            foreach (['A', 'B', 'C', 'D'] as $idx => $letter) {
                $item = $rawChoices[$idx] ?? [];
                $cid = is_array($item) && !empty($item['id']) ? sanitize_text_field((string) $item['id']) : $letter;
                $ctxt = is_array($item) ? sanitize_text_field(trim((string) ($item['text'] ?? ''))) : sanitize_text_field(trim((string) $item));
                $normChoices[] = ['id' => $cid, 'text' => $ctxt !== '' ? $ctxt : ('Option ' . $cid)];
            }
        }

        $correctChoice = strtoupper(sanitize_text_field(trim((string) ($mcq['correct_choice'] ?? $mcq['correct_choice_id'] ?? 'A'))));
        if (!in_array($correctChoice, array_column($normChoices, 'id'), true)) {
            $correctChoice = $normChoices[0]['id'] ?? 'A';
        }
        $explanation = sanitize_textarea_field(trim((string) ($mcq['explanation'] ?? 'Verified chapter solution.')));
        if ($explanation === '') {
            $explanation = 'Verified chapter solution.';
        }

        $existingQuestions = ($checkpointData && !empty($checkpointData['questions']) && is_array($checkpointData['questions']))
            ? $checkpointData['questions']
            : [];

        $newQuestionEntry = [
            'question_text'     => $qText,
            'choices'           => $normChoices,
            'correct_choice_id' => $correctChoice,
            'explanation'       => $explanation,
            'sort_order'        => count($existingQuestions) + 1,
            'subject_id'        => !empty($lesMeta['subject_id']) ? (int) $lesMeta['subject_id'] : null,
            'topic_id'          => !empty($lesMeta['topic_id']) ? (int) $lesMeta['topic_id'] : null,
            'sub_topic_id'      => !empty($lesMeta['sub_topic_id']) ? (int) $lesMeta['sub_topic_id'] : null,
        ];

        $updatedQuestions = [];
        $matchedExistingQ = false;
        foreach ($existingQuestions as $eq) {
            if (strcasecmp(trim((string) ($eq['question_text'] ?? '')), $qText) === 0) {
                $newQuestionEntry['id'] = (int) $eq['id'];
                $newQuestionEntry['sort_order'] = (int) ($eq['sort_order'] ?? 1);
                $updatedQuestions[] = $newQuestionEntry;
                $matchedExistingQ = true;
            } else {
                $updatedQuestions[] = [
                    'id'                => (int) $eq['id'],
                    'question_text'     => (string) $eq['question_text'],
                    'choices'           => $eq['choices'],
                    'correct_choice_id' => (string) $eq['correct_choice_id'],
                    'explanation'       => (string) $eq['explanation'],
                    'sort_order'        => (int) ($eq['sort_order'] ?? 1),
                    'subject_id'        => $eq['subject_id'] ?? null,
                    'topic_id'          => $eq['topic_id'] ?? null,
                    'sub_topic_id'      => $eq['sub_topic_id'] ?? null,
                ];
            }
        }
        if (!$matchedExistingQ) {
            $updatedQuestions[] = $newQuestionEntry;
        }

        $checkpointData = $checkpointRepo->createOrUpdateCheckpoint($lessonId, [
            'title'              => 'Checkpoint: ' . $section->title,
            'passing_percentage' => 70.0,
            'status'             => 'published',
            'section_id'         => (int) $section->id,
            'questions'          => $updatedQuestions,
        ], $actorId ?: 1);

        if (!empty($checkpointData['id']) && ($checkpointData['status'] ?? '') !== 'published') {
            $checkpointData = $checkpointRepo->publishCheckpoint((int) $checkpointData['id']);
        }

        return $checkpointData;
    }

    /**
     * @param array<string, mixed>      $lesMeta
     * @param array<string, mixed>|null $checkpointData
     * @return array<string, mixed>
     */
    private function buildQuickContentResponse(
        CourseRepository $courseRepo,
        object $course,
        object $section,
        array $lesMeta,
        ?array $checkpointData,
        int $lessonId,
        int $sortOrder,
        string $videoRef,
        int $qCount,
        bool $allowBookmarks,
        bool $allowDoubts,
        int $actorId
    ): array {
        $courseId = (int) $course->id;
        $sectionId = (int) $section->id;
        $updatedTree = $courseRepo->getCourseTreeForAdmin($courseId);
        $updatedSection = null;
        $updatedLesson = null;
        if ($updatedTree && !empty($updatedTree['sections'])) {
            foreach ($updatedTree['sections'] as $tSec) {
                if ((int) ($tSec['id'] ?? 0) === $sectionId) {
                    $updatedSection = $tSec;
                    foreach ($tSec['lessons'] ?? [] as $tLes) {
                        if ((int) ($tLes['id'] ?? 0) === $lessonId) {
                            $updatedLesson = $tLes;
                            break;
                        }
                    }
                    if (!$updatedLesson && !empty($tSec['lessons'])) {
                        $updatedLesson = $tSec['lessons'][0];
                    }
                    break;
                }
            }
        }

        $pdfNotesCount = 0;
        if (!empty($lesMeta['resource_filename']) || !empty($lesMeta['pdf_url'])) {
            $pdfNotesCount++;
        }
        if (!empty($lesMeta['handbook']['sections']) && is_array($lesMeta['handbook']['sections'])) {
            $pdfNotesCount += count($lesMeta['handbook']['sections']);
        }
        if (!empty($lesMeta['formula_chart']['entries']) && is_array($lesMeta['formula_chart']['entries'])) {
            $pdfNotesCount += count($lesMeta['formula_chart']['entries']);
        }

        $exercisesList = $lesMeta['chapter_exercises'] ?? [];
        $inventory = [
            'seq_num'           => $sortOrder,
            'seq_label'         => sprintf('Ch %02d', $sortOrder),
            'primary_lesson_id' => $lessonId,
            'has_video'         => $videoRef !== '',
            'video_reference'   => $videoRef,
            'pdf_notes_count'   => $pdfNotesCount,
            'mcq_count'         => $qCount,
            'exercise_count'    => is_array($exercisesList) ? count($exercisesList) : 0,
            'allow_bookmarks'   => $allowBookmarks,
            'allow_doubts'      => $allowDoubts,
        ];

        if (is_array($updatedSection)) {
            $updatedSection['primary_lesson_id'] = $lessonId;
            $updatedSection['chapter_inventory'] = $inventory;
        }

        try {
            (new ContentWorkflowService(null, $courseRepo))
                ->captureSnapshot('lesson', $lessonId, (string) ($updatedLesson['workflow_state'] ?? ($updatedLesson['status'] ?? 'draft')), $actorId, 'Quick chapter content saved');
        } catch (\Throwable $we) {
            error_log('CNM content snapshot notice: ' . $we->getMessage());
        }

        return [
            'success'              => true,
            'status'               => 'ok',
            'message'              => sprintf('Chapter "%s" content saved and updated.', (string) $section->title),
            'course_id'            => $courseId,
            'section_id'           => $sectionId,
            'lesson_id'            => $lessonId,
            'section'              => $updatedSection,
            'lesson'               => $updatedLesson,
            'inventory'            => $inventory,
            'supplements'          => [
                'handbook'      => $lesMeta['handbook'] ?? null,
                'formula_chart' => $lesMeta['formula_chart'] ?? null,
                'pdf_url'       => $lesMeta['pdf_url'] ?? ($lesMeta['resource_filename'] ?? null),
                'pdf_title'     => $lesMeta['resource_title'] ?? null,
                'captions_url'  => $lesMeta['captions_url'] ?? ($lesMeta['captions_filename'] ?? null),
            ],
            'checkpoint'           => $checkpointData,
            'checkpoint_questions' => $checkpointData['questions'] ?? [],
            'exercises'            => $exercisesList,
            'course_summary'       => [
                'id'             => $courseId,
                'title'          => (string) $course->title,
                'status'         => (string) $course->status,
                'total_sections' => count($updatedTree['sections'] ?? []),
            ],
        ];
    }
}
