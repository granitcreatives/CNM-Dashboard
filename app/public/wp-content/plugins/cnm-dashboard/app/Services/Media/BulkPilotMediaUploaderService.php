<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Media;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\Curriculum\PilotReadinessService;
use InvalidArgumentException;
use wpdb;

/**
 * Bulk Pilot Video Uploader Service (`wp cnm media upload-pilot-folder <dir>`).
 *
 * Scans a local directory of recorded HD lecture videos (or attaches an explicit single file),
 * deterministically matches each video to one of the 35 High-Yield canonical pilot chapters
 * (`#1907`–`#1910`), validates media file headers & rejects placeholders, and attaches them via:
 *  - `cloud`: Direct-to-cloud upload (`CloudHlsMediaProvider` — Cloudflare Stream, Bunny Stream, or S3 HLS).
 *             Fails cleanly if cloud keys are missing (never fabricates fake cloud GUIDs/URLs).
 *  - `local`: Copies into `app/protected_resources/videos/` with sanitized slug name and sets
 *             `media_provider = 'local_uploaded'`, `media_reference = 'pilot_{id}_{slug}.{ext}'`,
 *             updating `duration_seconds` from MP4 `mvhd` probe when available.
 *  - `auto`:  Uses `cloud` when `CloudHlsMediaProvider::isCloudConfigured()` is true, otherwise `local`.
 */
class BulkPilotMediaUploaderService
{
    public const ALLOWED_EXTENSIONS = ['mp4', 'mov', 'mkv', 'webm'];
    public const MIN_VIDEO_BYTES    = 102400; // 100 KB minimum to reject stubs

    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected PilotReadinessService $readinessService;

    public function __construct(
        ?wpdb $wpdb = null,
        ?CourseRepository $courseRepo = null,
        ?PilotReadinessService $readinessService = null
    ) {
        $this->wpdb             = $wpdb ?? $GLOBALS['wpdb'];
        $this->courseRepo       = $courseRepo ?? new CourseRepository();
        $this->readinessService = $readinessService ?? new PilotReadinessService($this->wpdb, $this->courseRepo);
    }

    /**
     * Load the canonical list of 35 High-Yield pilot chapters.
     *
     * @return array<int, array<string, mixed>> Indexed by lesson_id
     */
    public function getPilotChaptersById(): array
    {
        $report = $this->readinessService->getReadinessReport();
        $byId   = [];
        foreach (($report['pilot_lessons'] ?? []) as $row) {
            $lid = (int) ($row['lesson_id'] ?? 0);
            if ($lid > 0) {
                $byId[$lid] = $row;
            }
        }
        return $byId;
    }

    /**
     * Validate that a source video file is real, readable, non-placeholder, and > MIN_VIDEO_BYTES.
     *
     * @return array{valid: bool, reason: string, ext: string, bytes: int, clean_path: string}
     */
    public function validateVideoFile(string $filePath): array
    {
        $normalized = str_replace('\\', '/', trim($filePath));
        if ($normalized === '' || !file_exists($normalized) || !is_file($normalized) || !is_readable($normalized)) {
            return ['valid' => false, 'reason' => 'File does not exist or is not readable.', 'ext' => '', 'bytes' => 0, 'clean_path' => $normalized];
        }

        $baseLower = strtolower(basename($normalized));
        if (
            str_contains($baseLower, 'sample_lecture')
            || str_contains($baseLower, 'placeholder')
            || str_contains($baseLower, 'fixture')
        ) {
            return ['valid' => false, 'reason' => 'Rejected fixture/placeholder filename.', 'ext' => '', 'bytes' => 0, 'clean_path' => $normalized];
        }

        $ext = strtolower((string) pathinfo($baseLower, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return ['valid' => false, 'reason' => 'Unsupported extension (expected mp4, mov, mkv, or webm).', 'ext' => $ext, 'bytes' => 0, 'clean_path' => $normalized];
        }

        $size = (int) @filesize($normalized);
        if ($size <= self::MIN_VIDEO_BYTES) {
            return ['valid' => false, 'reason' => sprintf('Video file too small (%d bytes <= %d min bytes).', $size, self::MIN_VIDEO_BYTES), 'ext' => $ext, 'bytes' => $size, 'clean_path' => $normalized];
        }

        // Verify ISO BMFF / WebM / Matroska magic bytes so non-video files renamed to .mp4 are rejected
        $fh = @fopen($normalized, 'rb');
        $head = $fh ? (string) fread($fh, 32) : '';
        if ($fh) {
            fclose($fh);
        }
        if (in_array($ext, ['mp4', 'mov'], true)) {
            $hasFtyp = (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp');
            if (!$hasFtyp) {
                return ['valid' => false, 'reason' => 'Invalid MP4/MOV container header (missing ftyp box).', 'ext' => $ext, 'bytes' => $size, 'clean_path' => $normalized];
            }
        } elseif (in_array($ext, ['mkv', 'webm'], true)) {
            $ebmlMagic = "\x1A\x45\xDF\xA3";
            if (!str_starts_with($head, $ebmlMagic)) {
                return ['valid' => false, 'reason' => 'Invalid MKV/WebM EBML container header.', 'ext' => $ext, 'bytes' => $size, 'clean_path' => $normalized];
            }
        }

        return ['valid' => true, 'reason' => 'ok', 'ext' => $ext, 'bytes' => $size, 'clean_path' => $normalized];
    }

    /**
     * Resolve effective upload mode (`cloud` vs `local`) & check Cloud HLS readiness if `cloud` is requested.
     *
     * @return array{ok: bool, resolved_mode: string, driver: string, cloud_configured: bool, missing_constants: array<int, string>, error: string}
     */
    public function resolveUploadMode(string $requestedMode = 'auto', ?CloudHlsMediaProvider $cloudProvider = null): array
    {
        $req = strtolower(trim($requestedMode));
        if (!in_array($req, ['auto', 'cloud', 'local'], true)) {
            throw new InvalidArgumentException("Unsupported upload mode '{$requestedMode}'. Expected auto, cloud, or local.");
        }

        $driver = MediaProviderFactory::getConfiguredProviderKey();
        $cloud  = $cloudProvider ?? new CloudHlsMediaProvider($driver);
        $isCloudReady = ($driver !== CloudHlsMediaProvider::DRIVER_LOCAL) && $cloud->isCloudConfigured($driver);

        $missing = [];
        if ($driver === CloudHlsMediaProvider::DRIVER_LOCAL) {
            $missing[] = 'CNM_MEDIA_PROVIDER (set to cloudflare_stream, bunny_stream, or s3_hls)';
        } elseif ($driver === CloudHlsMediaProvider::DRIVER_CLOUDFLARE && !$isCloudReady) {
            $missing[] = 'CNM_CLOUDFLARE_SIGNING_KEY';
            $missing[] = 'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN';
            $missing[] = 'CNM_CLOUDFLARE_ACCOUNT_ID';
        } elseif ($driver === CloudHlsMediaProvider::DRIVER_BUNNY && !$isCloudReady) {
            $missing[] = 'CNM_BUNNY_TOKEN_KEY';
            $missing[] = 'CNM_BUNNY_CDN_HOST';
            $missing[] = 'CNM_BUNNY_LIBRARY_ID';
        } elseif ($driver === CloudHlsMediaProvider::DRIVER_S3_HLS && !$isCloudReady) {
            $missing[] = 'CNM_CLOUDFRONT_DOMAIN';
            $missing[] = 'CNM_CLOUDFRONT_PRIVATE_KEY';
        }

        if ($req === 'cloud' && !$isCloudReady) {
            return [
                'ok'                => false,
                'resolved_mode'     => 'cloud',
                'driver'            => $driver,
                'cloud_configured'  => false,
                'missing_constants' => $missing,
                'error'             => 'Cloud HLS mode requested but provider credentials are not configured. Missing: ' . implode(', ', $missing),
            ];
        }

        $resolved = ($req === 'auto') ? ($isCloudReady ? 'cloud' : 'local') : $req;

        return [
            'ok'                => true,
            'resolved_mode'     => $resolved,
            'driver'            => $driver,
            'cloud_configured'  => $isCloudReady,
            'missing_constants' => $missing,
            'error'             => '',
        ];
    }

    /**
     * Attach one explicit video file to a known pilot lesson ID.
     *
     * @return array<string, mixed>
     */
    public function attachSingleFile(
        string $filePath,
        int $lessonId,
        string $mode = 'auto',
        bool $dryRun = true,
        bool $overwrite = false,
        ?CloudHlsMediaProvider $cloudProvider = null
    ): array {
        $pilots = $this->getPilotChaptersById();
        if ($lessonId <= 0 || !isset($pilots[$lessonId])) {
            return [
                'success'   => false,
                'lesson_id' => $lessonId,
                'action'    => 'rejected',
                'reason'    => "Lesson #{$lessonId} is not one of the 35 canonical High-Yield pilot chapters.",
            ];
        }

        $pilotRow = $pilots[$lessonId];
        $fileCheck = $this->validateVideoFile($filePath);
        if (!$fileCheck['valid']) {
            return [
                'success'   => false,
                'lesson_id' => $lessonId,
                'chapter'   => $pilotRow['chapter'] ?? '',
                'action'    => 'rejected',
                'reason'    => $fileCheck['reason'],
            ];
        }

        $modeInfo = $this->resolveUploadMode($mode, $cloudProvider);
        if (!$modeInfo['ok']) {
            return [
                'success'           => false,
                'lesson_id'         => $lessonId,
                'chapter'           => $pilotRow['chapter'] ?? '',
                'action'            => 'cloud_unconfigured',
                'missing_constants' => $modeInfo['missing_constants'],
                'reason'            => $modeInfo['error'],
            ];
        }

        if (!empty($pilotRow['has_real_hd_video']) && !$overwrite) {
            return [
                'success'   => true,
                'lesson_id' => $lessonId,
                'chapter'   => $pilotRow['chapter'] ?? '',
                'action'    => 'skipped_existing',
                'reason'    => 'Lesson already has a real HD video attached (pass --overwrite to replace).',
                'bytes'     => $fileCheck['bytes'],
            ];
        }

        $resolvedMode = $modeInfo['resolved_mode'];
        $chapterTitle = (string) ($pilotRow['chapter'] ?? "lesson-{$lessonId}");
        $slug = $this->slugifyChapter($chapterTitle);

        if ($resolvedMode === 'local') {
            $targetFilename = sprintf('pilot_%d_%s.%s', $lessonId, $slug, $fileCheck['ext']);
            $videosDir = rtrim(str_replace('\\', '/', $this->courseRepo->getProtectedResourcesBaseDir()), '/') . '/videos';
            $destPath  = $videosDir . '/' . $targetFilename;

            if ($dryRun) {
                return [
                    'success'         => true,
                    'dry_run'         => true,
                    'mode'            => 'local',
                    'action'          => 'would_attach_local',
                    'lesson_id'       => $lessonId,
                    'chapter'         => $chapterTitle,
                    'subject'         => $pilotRow['subject'] ?? '',
                    'source_file'     => $fileCheck['clean_path'],
                    'bytes'           => $fileCheck['bytes'],
                    'media_provider'  => 'local_uploaded',
                    'media_reference' => $targetFilename,
                    'dest_path'       => $destPath,
                ];
            }

            if (!is_dir($videosDir) && !@mkdir($videosDir, 0755, true) && !is_dir($videosDir)) {
                return [
                    'success'   => false,
                    'lesson_id' => $lessonId,
                    'action'    => 'error',
                    'reason'    => "Failed to create protected videos directory: {$videosDir}",
                ];
            }

            if (realpath($fileCheck['clean_path']) !== (file_exists($destPath) ? realpath($destPath) : false)) {
                if (!@copy($fileCheck['clean_path'], $destPath)) {
                    return [
                        'success'   => false,
                        'lesson_id' => $lessonId,
                        'action'    => 'error',
                        'reason'    => "Failed to copy video into protected directory: {$destPath}",
                    ];
                }
            }

            $durationSec = $this->probeAndPersistLessonMedia($lessonId, 'local_uploaded', $targetFilename);

            return [
                'success'          => true,
                'dry_run'          => false,
                'mode'             => 'local',
                'action'           => 'attached_local',
                'lesson_id'        => $lessonId,
                'chapter'          => $chapterTitle,
                'subject'          => $pilotRow['subject'] ?? '',
                'source_file'      => $fileCheck['clean_path'],
                'bytes'            => $fileCheck['bytes'],
                'duration_seconds' => $durationSec,
                'media_provider'   => 'local_uploaded',
                'media_reference'  => $targetFilename,
                'dest_path'        => $destPath,
            ];
        }

        // Cloud HLS Direct Upload Mode
        $cloud = $cloudProvider ?? new CloudHlsMediaProvider($modeInfo['driver']);
        $target = $cloud->createDirectUploadTarget($lessonId, [
            'filename'      => sprintf('pilot-%d-%s.%s', $lessonId, $slug, $fileCheck['ext']),
            'content_type'  => $this->mimeTypeForExt($fileCheck['ext']),
            'course_id'     => (int) ($pilotRow['course_id'] ?? 0),
            'chapter_title' => $chapterTitle,
        ]);

        if ($dryRun) {
            return [
                'success'         => true,
                'dry_run'         => true,
                'mode'            => 'cloud',
                'driver'          => $modeInfo['driver'],
                'action'          => 'would_upload_cloud_hls',
                'lesson_id'       => $lessonId,
                'chapter'         => $chapterTitle,
                'subject'         => $pilotRow['subject'] ?? '',
                'source_file'     => $fileCheck['clean_path'],
                'bytes'           => $fileCheck['bytes'],
                'upload_url'      => $target['upload_url'] ?? '',
                'media_provider'  => $modeInfo['driver'],
                'media_reference' => $target['video_reference'] ?? '',
            ];
        }

        $uploadResult = $this->executeDirectCloudUpload($fileCheck['clean_path'], $target);
        if (!$uploadResult['ok']) {
            return [
                'success'   => false,
                'dry_run'   => false,
                'mode'      => 'cloud',
                'driver'    => $modeInfo['driver'],
                'action'    => 'cloud_upload_failed',
                'lesson_id' => $lessonId,
                'chapter'   => $chapterTitle,
                'reason'    => $uploadResult['error'],
            ];
        }

        $cloudRef = (string) ($target['video_reference'] ?? '');
        $this->probeAndPersistLessonMedia($lessonId, $modeInfo['driver'], $cloudRef, $fileCheck['clean_path']);

        return [
            'success'         => true,
            'dry_run'         => false,
            'mode'            => 'cloud',
            'driver'          => $modeInfo['driver'],
            'action'          => 'uploaded_cloud_hls',
            'lesson_id'       => $lessonId,
            'chapter'         => $chapterTitle,
            'subject'         => $pilotRow['subject'] ?? '',
            'source_file'     => $fileCheck['clean_path'],
            'bytes'           => $fileCheck['bytes'],
            'media_provider'  => $modeInfo['driver'],
            'media_reference' => $cloudRef,
            'http_status'     => $uploadResult['status'] ?? 200,
        ];
    }

    /**
     * Scan a folder of lecture videos, deterministically match against the 35 pilot chapters,
     * and attach or preview them cleanly.
     *
     * @param array<string, mixed> $options {mode?: string, dry_run?: bool, overwrite?: bool}
     * @return array<string, mixed>
     */
    public function processFolder(string $dir, array $options = [], ?CloudHlsMediaProvider $cloudProvider = null): array
    {
        $cleanDir = rtrim(str_replace('\\', '/', trim($dir)), '/');
        if ($cleanDir === '' || !is_dir($cleanDir)) {
            return [
                'success' => false,
                'dir'     => $dir,
                'error'   => "Source folder does not exist: {$dir}",
            ];
        }

        $mode      = (string) ($options['mode'] ?? 'auto');
        $dryRun    = array_key_exists('dry_run', $options) ? (bool) $options['dry_run'] : true;
        $overwrite = !empty($options['overwrite']);

        $modeInfo = $this->resolveUploadMode($mode, $cloudProvider);
        if (!$modeInfo['ok']) {
            return [
                'success'           => false,
                'dir'               => $cleanDir,
                'mode'              => $mode,
                'dry_run'           => $dryRun,
                'missing_constants' => $modeInfo['missing_constants'],
                'error'             => $modeInfo['error'],
            ];
        }

        $pilots   = $this->getPilotChaptersById();
        $manifest = $this->loadFolderManifest($cleanDir);
        $files    = $this->discoverVideoFiles($cleanDir);

        $matched   = [];
        $processed = [];
        $unmatched = [];
        $ambiguous = [];
        $rejected  = [];
        $claimedLessons = [];

        foreach ($files as $filePath) {
            $check = $this->validateVideoFile($filePath);
            $base  = basename($filePath);
            if (!$check['valid']) {
                $rejected[] = [
                    'file'   => $base,
                    'path'   => $filePath,
                    'reason' => $check['reason'],
                ];
                continue;
            }

            $match = $this->matchFileToPilotLesson($base, $pilots, $manifest);
            if ($match['status'] === 'ambiguous') {
                $ambiguous[] = [
                    'file'       => $base,
                    'path'       => $filePath,
                    'candidates' => $match['candidates'],
                ];
                continue;
            }
            if ($match['status'] === 'unmatched') {
                $unmatched[] = [
                    'file' => $base,
                    'path' => $filePath,
                ];
                continue;
            }

            $lessonId = (int) $match['lesson_id'];
            if (isset($claimedLessons[$lessonId])) {
                $ambiguous[] = [
                    'file'       => $base,
                    'path'       => $filePath,
                    'candidates' => [$lessonId],
                    'reason'     => "Lesson #{$lessonId} already matched by {$claimedLessons[$lessonId]}.",
                ];
                continue;
            }

            $claimedLessons[$lessonId] = $base;
            $res = $this->attachSingleFile($filePath, $lessonId, $modeInfo['resolved_mode'], $dryRun, $overwrite, $cloudProvider);
            $res['match_strategy'] = $match['strategy'];
            $res['file'] = $base;
            $matched[] = [
                'file'      => $base,
                'lesson_id' => $lessonId,
                'chapter'   => $pilots[$lessonId]['chapter'] ?? '',
                'strategy'  => $match['strategy'],
                'action'    => $res['action'] ?? 'unknown',
            ];
            $processed[] = $res;
        }

        $attachedCount = 0;
        $skippedCount  = 0;
        $errorCount    = 0;
        foreach ($processed as $item) {
            $act = (string) ($item['action'] ?? '');
            if (in_array($act, ['attached_local', 'uploaded_cloud_hls', 'would_attach_local', 'would_upload_cloud_hls'], true)) {
                $attachedCount++;
            } elseif ($act === 'skipped_existing') {
                $skippedCount++;
            } else {
                $errorCount++;
            }
        }

        return [
            'success'         => ($errorCount === 0),
            'dir'             => $cleanDir,
            'mode'            => $modeInfo['resolved_mode'],
            'driver'          => $modeInfo['driver'],
            'dry_run'         => $dryRun,
            'overwrite'       => $overwrite,
            'scanned_files'   => count($files),
            'matched_count'   => count($matched),
            'attached_count'  => $attachedCount,
            'skipped_count'   => $skippedCount,
            'error_count'     => $errorCount,
            'unmatched_count' => count($unmatched),
            'ambiguous_count' => count($ambiguous),
            'rejected_count'  => count($rejected),
            'matched'         => $matched,
            'results'         => $processed,
            'unmatched'       => $unmatched,
            'ambiguous'       => $ambiguous,
            'rejected'        => $rejected,
            'message'         => sprintf(
                'Pilot media %s (%s): scanned=%d, matched=%d, %s=%d, skipped=%d, unmatched=%d, ambiguous=%d, rejected=%d',
                $dryRun ? 'dry-run' : 'execute',
                $modeInfo['resolved_mode'],
                count($files),
                count($matched),
                $dryRun ? 'would_attach' : 'attached',
                $attachedCount,
                $skippedCount,
                count($unmatched),
                count($ambiguous),
                count($rejected)
            ),
        ];
    }

    /**
     * Deterministically match a video filename against the 35 pilot chapters.
     *
     * Priority:
     *  1. Explicit `manifest.json` mapping
     *  2. Explicit pilot `lesson_id` in filename (e.g. `3061_solutions.mp4` or `lesson-3061.mp4`)
     *  3. Normalized chapter title token matching (resolves unambiguous highest score)
     *
     * @param array<int, array<string, mixed>> $pilots
     * @param array<string, int>               $manifest
     * @return array{status: string, lesson_id?: int, strategy?: string, candidates?: array<int, int>}
     */
    public function matchFileToPilotLesson(string $filename, array $pilots, array $manifest = []): array
    {
        $base = basename($filename);
        $lowerBase = strtolower($base);

        // 1. Optional manifest.json mapping
        if (isset($manifest[$base]) && isset($pilots[$manifest[$base]])) {
            return ['status' => 'matched', 'lesson_id' => $manifest[$base], 'strategy' => 'manifest'];
        }
        if (isset($manifest[$lowerBase]) && isset($pilots[$manifest[$lowerBase]])) {
            return ['status' => 'matched', 'lesson_id' => $manifest[$lowerBase], 'strategy' => 'manifest'];
        }

        // 2. Explicit pilot lesson ID embedded in filename
        $stem = (string) pathinfo($base, PATHINFO_FILENAME);
        if (preg_match_all('/(?:^|[_\-\s])(?:lesson|pilot|ch|id)?[_\-]?(\d{3,6})(?:[_\-\s]|$)/i', $stem, $idMatches)) {
            $explicitHits = [];
            foreach ($idMatches[1] as $rawId) {
                $candId = (int) $rawId;
                if (isset($pilots[$candId])) {
                    $explicitHits[$candId] = true;
                }
            }
            $ids = array_keys($explicitHits);
            if (count($ids) === 1) {
                return ['status' => 'matched', 'lesson_id' => $ids[0], 'strategy' => 'explicit_id'];
            }
            if (count($ids) > 1) {
                return ['status' => 'ambiguous', 'candidates' => $ids];
            }
        }

        // 3. Normalized chapter title token matching
        $fileNorm   = $this->normalizeChapterTokens($stem);
        $fileStr    = implode(' ', $fileNorm);
        if (empty($fileNorm)) {
            return ['status' => 'unmatched'];
        }

        $exactMatches = [];
        $scored       = [];

        foreach ($pilots as $lid => $row) {
            $chapTokens = $this->normalizeChapterTokens((string) ($row['chapter'] ?? ''));
            if (empty($chapTokens)) {
                continue;
            }
            $chapStr = implode(' ', $chapTokens);
            if ($fileStr === $chapStr) {
                $exactMatches[] = (int) $lid;
                continue;
            }

            // Compute token coverage ratio relative to chapter title tokens & filename tokens
            $common = array_values(array_intersect($fileNorm, $chapTokens));
            if (empty($common)) {
                continue;
            }
            $chapCov = count($common) / count($chapTokens);
            $fileCov = count($common) / count($fileNorm);
            $score   = ($chapCov * 0.65) + ($fileCov * 0.35);

            // Require strong overlap (either full chapter phrase or >= 0.70 combined similarity)
            if ($score >= 0.70 || ($fileCov === 1.0 && count($fileNorm) >= 1 && $chapCov >= 0.5)) {
                $scored[(int) $lid] = $score;
            }
        }

        if (count($exactMatches) === 1) {
            return ['status' => 'matched', 'lesson_id' => $exactMatches[0], 'strategy' => 'normalized_exact'];
        }
        if (count($exactMatches) > 1) {
            return ['status' => 'ambiguous', 'candidates' => $exactMatches];
        }

        if (empty($scored)) {
            return ['status' => 'unmatched'];
        }

        arsort($scored, SORT_NUMERIC);
        $topIds   = array_keys($scored);
        $topScore = $scored[$topIds[0]];

        // Detect near-ties as ambiguous so wrong chapter attachment never silently happens
        if (count($topIds) > 1 && ($topScore - $scored[$topIds[1]]) < 0.08) {
            return ['status' => 'ambiguous', 'candidates' => [$topIds[0], $topIds[1]]];
        }

        return ['status' => 'matched', 'lesson_id' => $topIds[0], 'strategy' => 'normalized_tokens'];
    }

    /**
     * Normalize filename / chapter title into meaningful lowercase comparison tokens,
     * stripping resolution tags (`4k`, `1080p`, `hd`), noise words (`video`, `lecture`, `part`),
     * and trailing Roman numerals (`i`, `ii`, `iii`, `iv`).
     *
     * @return array<int, string>
     */
    protected function normalizeChapterTokens(string $text): array
    {
        $clean = strtolower($text);
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $clean) ?? '';
        $stop  = [
            '4k', '2k', '1080p', '720p', '480p', 'hd', 'uhd', 'fhd',
            'video', 'videos', 'lecture', 'lectures', 'lec', 'part', 'pt',
            'chapter', 'chap', 'ch', 'class', 'session', 'final', 'v1', 'v2', 'v3',
            'i', 'ii', 'iii', 'iv', 'v', 'and', 'of', 'the', 'in', 'to', 'for', 'a', 'an', 'with',
        ];
        $tokens = [];
        foreach (preg_split('/\s+/', trim($clean)) ?: [] as $tok) {
            if ($tok === '' || in_array($tok, $stop, true)) {
                continue;
            }
            $tokens[] = $tok;
        }
        return array_values(array_unique($tokens));
    }

    /**
     * @return array<string, int>
     */
    protected function loadFolderManifest(string $dir): array
    {
        $manifestPath = $dir . '/manifest.json';
        if (!file_exists($manifestPath) || !is_readable($manifestPath)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($manifestPath), true);
        if (!is_array($decoded)) {
            return [];
        }

        $map = [];
        foreach ($decoded as $k => $v) {
            if (is_string($k) && is_numeric($v)) {
                $map[basename($k)] = (int) $v;
                $map[strtolower(basename($k))] = (int) $v;
            } elseif (is_array($v) && !empty($v['file']) && !empty($v['lesson_id'])) {
                $f = basename((string) $v['file']);
                $map[$f] = (int) $v['lesson_id'];
                $map[strtolower($f)] = (int) $v['lesson_id'];
            }
        }
        return $map;
    }

    /**
     * @return array<int, string>
     */
    protected function discoverVideoFiles(string $dir): array
    {
        $entries = @scandir($dir);
        $files   = [];
        if (is_array($entries)) {
            foreach ($entries as $name) {
                if ($name === '.' || $name === '..' || strtolower($name) === 'manifest.json') {
                    continue;
                }
                $full = $dir . '/' . $name;
                if (!is_file($full)) {
                    continue;
                }
                $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    $files[] = $full;
                }
            }
        } else {
            foreach (@glob($dir . '/*') ?: [] as $full) {
                $name = basename($full);
                if (strtolower($name) === 'manifest.json' || !is_file($full)) {
                    continue;
                }
                $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                    $files[] = str_replace('\\', '/', $full);
                }
            }
        }
        sort($files, SORT_STRING);
        return $files;
    }

    /**
     * Execute HTTP multipart / PUT / POST upload to a direct cloud presigned URL when configured.
     *
     * @param array<string, mixed> $target
     * @return array{ok: bool, status?: int, error: string}
     */
    protected function executeDirectCloudUpload(string $localFilePath, array $target): array
    {
        if (!function_exists('wp_remote_request')) {
            return ['ok' => false, 'error' => 'WordPress HTTP client unavailable.'];
        }

        $uploadUrl = (string) ($target['upload_url'] ?? '');
        $method    = strtoupper((string) ($target['method'] ?? 'PUT'));
        $headers   = is_array($target['headers'] ?? null) ? $target['headers'] : [];
        if ($uploadUrl === '') {
            return ['ok' => false, 'error' => 'Direct upload target URL missing.'];
        }

        $body = @file_get_contents($localFilePath);
        if (!is_string($body)) {
            return ['ok' => false, 'error' => "Failed to read local file for cloud upload: {$localFilePath}"];
        }

        $res = wp_remote_request($uploadUrl, [
            'method'  => $method,
            'headers' => $headers,
            'body'    => $body,
            'timeout' => 300,
        ]);

        if (is_wp_error($res)) {
            return ['ok' => false, 'error' => $res->get_error_message()];
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'status' => $code, 'error' => "Cloud upload returned HTTP {$code}."];
        }

        return ['ok' => true, 'status' => $code, 'error' => ''];
    }

    /**
     * Persist `media_provider`, `media_reference`, and MP4 `duration_seconds` on `wp_cnm_course_lessons`.
     */
    protected function probeAndPersistLessonMedia(int $lessonId, string $provider, string $mediaRef, ?string $localProbePath = null): int
    {
        $durationSec = 0;
        if ($provider === 'local_uploaded') {
            $probed = $this->courseRepo->probeLocalMediaDurationSeconds($mediaRef);
            if ($probed !== null && $probed > 0) {
                $durationSec = (int) round($probed);
            }
        } elseif ($localProbePath !== null && file_exists($localProbePath)) {
            $probed = $this->probeMp4MvhdSeconds($localProbePath);
            if ($probed !== null && $probed > 0) {
                $durationSec = (int) round($probed);
            }
        }

        $table = $this->wpdb->prefix . 'cnm_course_lessons';
        $data  = [
            'media_provider'  => $provider,
            'media_reference' => $mediaRef,
            'updated_at'      => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
        ];
        $fmt = ['%s', '%s', '%s'];
        if ($durationSec > 0) {
            $data['duration_seconds'] = $durationSec;
            $fmt[] = '%d';
        }

        $this->wpdb->update($table, $data, ['id' => $lessonId], $fmt, ['%d']);
        return $durationSec;
    }

    /**
     * Minimal safe MP4 mvhd atom duration parser for cloud pre-upload probing.
     */
    protected function probeMp4MvhdSeconds(string $filePath): ?float
    {
        $fh = @fopen($filePath, 'rb');
        if (!$fh) {
            return null;
        }
        $chunk = (string) fread($fh, 262144);
        fclose($fh);
        $pos = strpos($chunk, 'mvhd');
        if ($pos === false || $pos + 24 > strlen($chunk)) {
            return null;
        }
        $ver = ord($chunk[$pos + 4]);
        if ($ver === 0) {
            $timescale = unpack('N', substr($chunk, $pos + 16, 4))[1] ?? 0;
            $duration  = unpack('N', substr($chunk, $pos + 20, 4))[1] ?? 0;
            return ($timescale > 0 && $duration > 0) ? ($duration / $timescale) : null;
        }
        return null;
    }

    protected function slugifyChapter(string $title): string
    {
        $slug = strtolower(trim($title));
        $slug = preg_replace('/[^a-z0-9]+/', '_', $slug) ?? 'chapter';
        $slug = trim($slug, '_');
        return $slug !== '' ? substr($slug, 0, 48) : 'chapter';
    }

    protected function mimeTypeForExt(string $ext): string
    {
        return match ($ext) {
            'mov'   => 'video/quicktime',
            'mkv'   => 'video/x-matroska',
            'webm'  => 'video/webm',
            default => 'video/mp4',
        };
    }
}
