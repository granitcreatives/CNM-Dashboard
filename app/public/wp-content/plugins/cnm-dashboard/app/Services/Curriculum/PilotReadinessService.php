<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Curriculum;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\Media\CloudHlsMediaProvider;
use CNM\Dashboard\Services\Media\MediaProviderFactory;
use wpdb;

/**
 * Honest Pilot 35-Chapter Content Readiness Audit Service (`M13` / `M20` / `M30`).
 *
 * Queries the live WordPress database and protected resource filesystem across the 4 canonical
 * RECONNECT courses (`#1907` Physics, `#1908` Chemistry, `#1909` Mathematics, `#1910` Biology)
 * and computes strictly honest per-subject and overall readiness metrics.
 *
 * Honesty Rules:
 *  - `sample_lecture.mp4` and `local_fixture` placeholders NEVER count as `real_hd_videos`.
 *  - `study_pdfs_on_disk` verifies the actual file exists on disk, is readable, exceeds 1024 bytes,
 *    and begins with a valid `%PDF-` signature.
 *  - Zero mutations on read: completely side-effect free.
 */
class PilotReadinessService
{
    public const CANONICAL_COURSES = [
        1907 => 'Physics',
        1908 => 'Chemistry',
        1909 => 'Mathematics',
        1910 => 'Biology',
    ];

    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;

    public function __construct(?wpdb $wpdb = null, ?CourseRepository $courseRepo = null)
    {
        $this->wpdb       = $wpdb ?? $GLOBALS['wpdb'];
        $this->courseRepo = $courseRepo ?? new CourseRepository();
    }

    /**
     * Build the complete, honest Pilot 35-Chapter Content Readiness report.
     *
     * @return array<string, mixed>
     */
    public function getReadinessReport(): array
    {
        $p            = $this->wpdb->prefix;
        $courseIdsSql = implode(',', array_map('intval', array_keys(self::CANONICAL_COURSES)));
        $baseDir      = rtrim(str_replace('\\', '/', $this->courseRepo->getProtectedResourcesBaseDir()), '/');

        // 1. Canonical chapter (section) counts per subject across #1907-#1910
        $secRows = $this->wpdb->get_results(
            "SELECT course_id, COUNT(*) AS cnt FROM {$p}cnm_course_sections WHERE course_id IN ({$courseIdsSql}) GROUP BY course_id",
            ARRAY_A
        );
        $canonicalSectionsByCourse = [];
        $totalCanonicalChapters    = 0;
        foreach ((is_array($secRows) ? $secRows : []) as $row) {
            $cid = (int) $row['course_id'];
            $cnt = (int) $row['cnt'];
            $canonicalSectionsByCourse[$cid] = $cnt;
            $totalCanonicalChapters += $cnt;
        }

        // 2. Fetch the High-Yield Pilot chapters (canonical chapters with published vetted checkpoints)
        $pilotRows = $this->wpdb->get_results(
            "SELECT
                c.id AS course_id,
                s.id AS section_id,
                s.title AS section_title,
                s.sort_order AS section_sort,
                l.id AS lesson_id,
                l.title AS lesson_title,
                l.media_provider,
                l.media_reference,
                COUNT(DISTINCT q.id) AS checkpoint_q_count
             FROM {$p}cnm_courses c
             INNER JOIN {$p}cnm_course_sections s ON s.course_id = c.id
             INNER JOIN {$p}cnm_course_lessons l ON l.section_id = s.id
             INNER JOIN {$p}cnm_checkpoints cp ON cp.lesson_id = l.id AND cp.status = 'published'
             INNER JOIN {$p}cnm_checkpoint_questions q ON q.checkpoint_id = cp.id
             WHERE c.id IN ({$courseIdsSql})
             GROUP BY c.id, s.id, s.title, s.sort_order, l.id, l.title, l.media_provider, l.media_reference
             ORDER BY c.id ASC, s.sort_order ASC, l.sort_order ASC, l.id ASC",
            ARRAY_A
        );
        $pilotRows = is_array($pilotRows) ? $pilotRows : [];

        // Initialize per-subject buckets
        $bySubject = [];
        foreach (self::CANONICAL_COURSES as $cid => $subjectName) {
            $bySubject[$subjectName] = [
                'course_id'                => $cid,
                'subject'                  => $subjectName,
                'total_canonical_chapters' => (int) ($canonicalSectionsByCourse[$cid] ?? 0),
                'pilot_chapters'           => 0,
                'real_hd_videos'           => 0,
                'study_pdfs_on_disk'       => 0,
                'formula_sheets_ready'     => 0,
                'handbook_notes_ready'     => 0,
                'checkpoint_mcqs_ready'    => 0,
                'checkpoint_mcqs_total'    => 0,
                'pdf_bytes_on_disk'        => 0,
            ];
        }

        $pilotChaptersCount  = count($pilotRows);
        $realHdVideos        = 0;
        $studyPdfsOnDisk     = 0;
        $formulaSheetsReady  = 0;
        $handbookNotesReady  = 0;
        $checkpointChaps     = 0;
        $checkpointMcqsTotal = 0;
        $totalPdfBytes       = 0;
        $pilotLessonOptions  = [];

        foreach ($pilotRows as $row) {
            $courseId  = (int) $row['course_id'];
            $lessonId  = (int) $row['lesson_id'];
            $subject   = self::CANONICAL_COURSES[$courseId] ?? 'Science';
            $qCount    = (int) $row['checkpoint_q_count'];
            $provider  = strtolower(trim((string) ($row['media_provider'] ?? '')));
            $mediaRef  = trim((string) ($row['media_reference'] ?? ''));

            $meta = $this->readLessonMeta($lessonId);

            // Strictly honest real HD video verification (NEVER counts sample_lecture.mp4 or local_fixture!)
            $hasRealVideo = $this->isRealHdVideoReady($provider, $mediaRef, $baseDir);

            // Real study PDF on disk verification (> 1024 bytes + valid %PDF- header)
            $pdfCheck = $this->checkRealPdfOnDisk($meta, $baseDir);
            $hasRealPdf = $pdfCheck['exists'];

            // Formula sheets / formula cards check
            $hasFormulas = (!empty($meta['formula_cards']) && is_array($meta['formula_cards']))
                || (!empty($meta['formula_chart']['formulas']) && is_array($meta['formula_chart']['formulas']))
                || (!empty($meta['formula_chart']['entries']) && is_array($meta['formula_chart']['entries']));

            // Handbook sections check
            $hasHandbook = (!empty($meta['handbook']['sections']) && is_array($meta['handbook']['sections']))
                || (!empty($meta['handbook_sections']) && is_array($meta['handbook_sections']));

            $hasCheckpoint = $qCount > 0;

            if ($hasRealVideo) {
                $realHdVideos++;
                $bySubject[$subject]['real_hd_videos']++;
            }
            if ($hasRealPdf) {
                $studyPdfsOnDisk++;
                $totalPdfBytes += $pdfCheck['bytes'];
                $bySubject[$subject]['study_pdfs_on_disk']++;
                $bySubject[$subject]['pdf_bytes_on_disk'] += $pdfCheck['bytes'];
            }
            if ($hasFormulas) {
                $formulaSheetsReady++;
                $bySubject[$subject]['formula_sheets_ready']++;
            }
            if ($hasHandbook) {
                $handbookNotesReady++;
                $bySubject[$subject]['handbook_notes_ready']++;
            }
            if ($hasCheckpoint) {
                $checkpointChaps++;
                $checkpointMcqsTotal += $qCount;
                $bySubject[$subject]['checkpoint_mcqs_ready']++;
                $bySubject[$subject]['checkpoint_mcqs_total'] += $qCount;
            }
            $bySubject[$subject]['pilot_chapters']++;

            $pilotLessonOptions[] = [
                'lesson_id'          => $lessonId,
                'course_id'          => $courseId,
                'subject'            => $subject,
                'chapter'            => (string) $row['section_title'],
                'has_real_hd_video'  => $hasRealVideo,
                'has_study_pdf'      => $hasRealPdf,
                'pdf_bytes'          => $pdfCheck['bytes'],
                'has_formula_cards'  => $hasFormulas,
                'has_handbook_notes' => $hasHandbook,
                'checkpoint_mcqs'    => $qCount,
            ];
        }

        // 3. Published CBT question bank & tests count
        $cbtQuestionsReady = 0;
        $cbtTestsReady     = 0;
        $cbtQTable = $p . 'cnm_cbt_questions';
        $cbtTTable = $p . 'cnm_cbt_tests';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $cbtQTable)) === $cbtQTable) {
            $cbtQuestionsReady = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM {$cbtQTable} WHERE is_published = 1");
        }
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $cbtTTable)) === $cbtTTable) {
            $cbtTestsReady = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM {$cbtTTable} WHERE is_published = 1");
        }

        // 4. Cloud HLS Provider operational status
        $cloudStatus = MediaProviderFactory::getProviderStatus();

        $pct = static function (int $num, int $den): int {
            if ($den <= 0) {
                return 0;
            }
            return (int) round(min(100, max(0, ($num / $den) * 100)));
        };

        return [
            'success'                   => true,
            'generated_at'              => function_exists('current_time') ? (string) current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'total_canonical_chapters'  => $totalCanonicalChapters,
            'pilot_chapters'            => $pilotChaptersCount,
            'real_hd_videos'            => $realHdVideos,
            'study_pdfs_on_disk'        => $studyPdfsOnDisk,
            'formula_sheets_ready'      => $formulaSheetsReady,
            'handbook_notes_ready'      => $handbookNotesReady,
            'checkpoint_mcqs_ready'     => $checkpointChaps,
            'checkpoint_mcqs_total'     => $checkpointMcqsTotal,
            'cbt_questions_ready'       => $cbtQuestionsReady,
            'cbt_tests_ready'           => $cbtTestsReady,
            'total_pdf_bytes_on_disk'   => $totalPdfBytes,
            'total_pdf_kb_on_disk'      => round($totalPdfBytes / 1024, 2),
            'percentages'               => [
                'real_hd_videos'       => $pct($realHdVideos, $pilotChaptersCount),
                'study_pdfs_on_disk'   => $pct($studyPdfsOnDisk, $pilotChaptersCount),
                'formula_and_handbook' => $pct(min($formulaSheetsReady, $handbookNotesReady), $pilotChaptersCount),
                'checkpoint_mcqs'      => $pct($checkpointChaps, $pilotChaptersCount),
            ],
            'cloud_hls_provider_status' => $cloudStatus,
            'by_subject'                => array_values($bySubject),
            'pilot_lessons'             => $pilotLessonOptions,
            'honesty_notice'            => $realHdVideos === 0
                ? 'HD Video Lectures are honestly 0/' . $pilotChaptersCount . ' until real studio recordings are uploaded via Cloud HLS (sample_lecture.mp4 fixture is never counted as a real lecture).'
                : sprintf('%d/%d Pilot chapters have verified non-fixture HD video lectures.', $realHdVideos, $pilotChaptersCount),
        ];
    }

    /**
     * Strictly determine whether a lesson has a REAL HD video lecture (never a fixture/placeholder).
     */
    protected function isRealHdVideoReady(string $provider, string $mediaRef, string $baseDir): bool
    {
        if ($mediaRef === '') {
            return false;
        }

        $lowerRef = strtolower($mediaRef);
        // Never count fixture/sample/placeholder references
        if (
            str_contains($lowerRef, 'sample_lecture')
            || str_contains($lowerRef, 'placeholder')
            || str_contains($lowerRef, 'fixture')
        ) {
            return false;
        }

        // Cloud HLS providers (Cloudflare Stream, Bunny Stream, S3 CloudFront HLS)
        $cloudDrivers = [
            CloudHlsMediaProvider::DRIVER_CLOUDFLARE,
            CloudHlsMediaProvider::DRIVER_BUNNY,
            CloudHlsMediaProvider::DRIVER_S3_HLS,
        ];
        if (in_array($provider, $cloudDrivers, true)) {
            return true;
        }
        if (str_starts_with($lowerRef, 'https://') && (str_contains($lowerRef, '.m3u8') || str_contains($lowerRef, 'cloudflarestream') || str_contains($lowerRef, 'b-cdn.net'))) {
            return true;
        }

        // Local uploaded real video (must NOT be local_fixture provider AND must exist in protected_resources/videos > 100 KB)
        if ($provider === CloudHlsMediaProvider::DRIVER_LOCAL || $provider === 'local_fixture') {
            return false;
        }

        $clean = basename($mediaRef);
        if ($clean === '') {
            return false;
        }
        $localVideoPath = $baseDir . '/videos/' . $clean;
        return file_exists($localVideoPath) && is_readable($localVideoPath) && (int) @filesize($localVideoPath) > 102400;
    }

    /**
     * Verify the lesson's attached PDF study notes exist on disk, exceed 1024 bytes, and start with `%PDF-`.
     *
     * @param array<string, mixed> $meta
     * @return array{exists: bool, bytes: int, path: string}
     */
    protected function checkRealPdfOnDisk(array $meta, string $baseDir): array
    {
        $filename = trim((string) ($meta['resource_filename'] ?? ''));
        if ($filename === '') {
            return ['exists' => false, 'bytes' => 0, 'path' => ''];
        }

        $clean = basename($filename);
        $candidates = [
            $baseDir . '/' . $clean,
            $baseDir . '/pdfs/' . $clean,
        ];

        foreach ($candidates as $path) {
            if (!file_exists($path) || !is_readable($path)) {
                continue;
            }
            $size = (int) @filesize($path);
            if ($size <= 1024) {
                continue;
            }
            $fp = @fopen($path, 'rb');
            $header = $fp ? (string) fread($fp, 8) : '';
            if ($fp) {
                fclose($fp);
            }
            if (str_starts_with($header, '%PDF-')) {
                return ['exists' => true, 'bytes' => $size, 'path' => $path];
            }
        }

        return ['exists' => false, 'bytes' => 0, 'path' => ''];
    }

    /**
     * @return array<string, mixed>
     */
    protected function readLessonMeta(int $lessonId): array
    {
        if (class_exists('\CNM\Dashboard\Database\EntityMetaRepository') && method_exists('\CNM\Dashboard\Database\EntityMetaRepository', 'get')) {
            $meta = \CNM\Dashboard\Database\EntityMetaRepository::get('lesson', $lessonId);
            if (is_array($meta) && !empty($meta)) {
                return $meta;
            }
        }
        $meta = get_option('cnm_lesson_meta_' . $lessonId, []);
        return is_array($meta) ? $meta : [];
    }
}
