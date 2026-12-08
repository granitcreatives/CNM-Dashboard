<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\Curriculum\BulkCurriculumImporterService;
use CNM\Dashboard\Services\Curriculum\PilotReadinessService;
use CNM\Dashboard\Services\Curriculum\PilotStudyPackProvisioner;
use CNM\Dashboard\Services\Curriculum\StarterPyqSeederService;
use CNM\Dashboard\Services\Media\CloudHlsMediaProvider;
use CNM\Dashboard\Services\Media\MediaProviderFactory;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Bulk Curriculum Import, Pilot Content Readiness & Direct Cloud Upload Admin REST Controller
 *
 * Strictly restricted to administrators (`manage_options`).
 * Endpoints (wired in routes/media-parent-ops.php & routes/starter-pyq.php):
 * - POST /courses/admin/bulk-import/preview
 * - POST /courses/admin/bulk-import/commit
 * - GET  /courses/admin/bulk-import/template
 * - POST /courses/admin/bulk-import/seed-starter-pyq-pack
 * - GET  /courses/admin/pilot-readiness
 * - POST /courses/admin/provision-pilot-study-packs
 * - POST /courses/admin/media/presigned-upload
 */
class BulkImportAdminController
{
    protected BulkCurriculumImporterService $importer;
    protected StarterPyqSeederService $starterPyqSeeder;
    protected PilotReadinessService $pilotReadiness;
    protected PilotStudyPackProvisioner $pilotProvisioner;

    public function __construct(
        ?BulkCurriculumImporterService $importer = null,
        ?StarterPyqSeederService $starterPyqSeeder = null,
        ?PilotReadinessService $pilotReadiness = null,
        ?PilotStudyPackProvisioner $pilotProvisioner = null
    ) {
        $this->importer         = $importer ?? new BulkCurriculumImporterService();
        $this->starterPyqSeeder = $starterPyqSeeder ?? new StarterPyqSeederService();
        $this->pilotReadiness   = $pilotReadiness ?? new PilotReadinessService();
        $this->pilotProvisioner = $pilotProvisioner ?? new PilotStudyPackProvisioner();
    }

    /**
     * Enforce curriculum authoring access (`manage_options` or `manage_cnm_curriculum`).
     */
    protected function authorizeAdmin(): bool
    {
        $userId = get_current_user_id();
        if ($userId <= 0) {
            return false;
        }
        return \CNM\Dashboard\Services\Auth\AuthorizationService::canManageCurriculum();
    }

    /**
     * Verify wp_rest CSRF nonce when provided.
     */
    protected function verifyRestCsrfIfPresent(WP_REST_Request $request): ?WP_REST_Response
    {
        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');

        if (!empty($nonce) && function_exists('wp_verify_nonce') && !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_nonce',
                'message' => 'CSRF nonce verification failed.',
            ], 403);
        }
        return null;
    }

    /**
     * Extract JSON + body + query params cleanly.
     */
    protected function extractParams(WP_REST_Request $request): array
    {
        $params = $request->get_json_params();
        if (!is_array($params) || empty($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params)) {
            $params = [];
        }
        return array_merge($params, $request->get_query_params(), $request->get_url_params());
    }

    /**
     * POST /courses/admin/bulk-import/preview
     */
    public function preview(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        $params     = $this->extractParams($request);
        $importType = sanitize_key((string) ($params['import_type'] ?? 'mcq'));
        $format     = sanitize_key((string) ($params['format'] ?? 'auto'));
        $payload    = $params['payload'] ?? ($params['rows'] ?? '');

        $context = [
            'course_id'   => isset($params['course_id']) ? (int) $params['course_id'] : 0,
            'section_id'  => isset($params['section_id']) ? (int) $params['section_id'] : 0,
            'lesson_id'   => isset($params['lesson_id']) ? (int) $params['lesson_id'] : 0,
            'chapter_key' => sanitize_text_field((string) ($params['chapter_key'] ?? '')),
        ];

        try {
            $report = $this->importer->previewImport($importType, $payload, $format, $context);
            return new WP_REST_Response($report, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'preview_failed',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * POST /courses/admin/bulk-import/commit
     */
    public function commit(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        $params     = $this->extractParams($request);
        $importType = sanitize_key((string) ($params['import_type'] ?? 'mcq'));
        $format     = sanitize_key((string) ($params['format'] ?? 'auto'));
        $payload    = $params['payload'] ?? ($params['rows'] ?? '');

        $context = [
            'course_id'    => isset($params['course_id']) ? (int) $params['course_id'] : 0,
            'section_id'   => isset($params['section_id']) ? (int) $params['section_id'] : 0,
            'lesson_id'    => isset($params['lesson_id']) ? (int) $params['lesson_id'] : 0,
            'chapter_key'  => sanitize_text_field((string) ($params['chapter_key'] ?? '')),
            'skip_invalid' => !empty($params['skip_invalid']),
            'user_id'      => get_current_user_id(),
        ];

        try {
            $result = $this->importer->commitImport($importType, $payload, $format, $context);
            $statusCode = !empty($result['committed']) ? 200 : 422;
            return new WP_REST_Response($result, $statusCode);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'commit_failed',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * GET /courses/admin/bulk-import/template
     */
    public function template(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }

        $importType = sanitize_key((string) ($request->get_param('import_type') ?: 'mcq'));
        $format     = sanitize_key((string) ($request->get_param('format') ?: 'csv'));

        $tpl = $this->importer->getSampleTemplate($importType, $format);
        return new WP_REST_Response([
            'success'     => true,
            'import_type' => $tpl['import_type'],
            'format'      => $tpl['format'],
            'filename'    => $tpl['filename'],
            'mime_type'   => $tpl['mime_type'],
            'content'     => $tpl['content'],
        ], 200);
    }

    /**
     * POST /courses/admin/media/presigned-upload
     */
    public function presignedUpload(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden: Administrator privileges required.'], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        $params   = $this->extractParams($request);
        $lessonId = (int) ($params['lesson_id'] ?? 0);
        if ($lessonId <= 0) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_lesson_id',
                'message' => 'A positive lesson_id is required.',
            ], 400);
        }

        $providerOverride = !empty($params['provider']) ? sanitize_key((string) $params['provider']) : null;
        $meta = [
            'filename'             => sanitize_file_name((string) ($params['filename'] ?? "lesson-{$lessonId}.mp4")),
            'content_type'         => sanitize_text_field((string) ($params['content_type'] ?? 'video/mp4')),
            'max_duration_seconds' => isset($params['max_duration_seconds']) ? (int) $params['max_duration_seconds'] : 14400,
            'expires_in'           => isset($params['expires_in']) ? (int) $params['expires_in'] : 1800,
        ];

        try {
            $providerKey = MediaProviderFactory::getConfiguredProviderKey($providerOverride);
            $cloudProvider = new CloudHlsMediaProvider($providerKey);
            $target = $cloudProvider->createDirectUploadTarget($lessonId, $meta);

            return new WP_REST_Response([
                'success' => true,
                'target'  => $target,
                'status'  => $cloudProvider->getStatusSummary(),
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'presigned_upload_failed',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * POST /courses/admin/bulk-import/seed-starter-pyq-pack
     *
     * Idempotently seeds the vetted 64-question High-Yield JEE/NEET PYQ Starter Pack into
     * `wp_cnm_cbt_questions` (+ 2 NTA mock blueprints) and `wp_cnm_checkpoint_questions`
     * across canonical RECONNECT courses (#1907-#1910).
     */
    public function seedStarterPyqPack(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Forbidden: Administrator privileges required.',
            ], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        try {
            $result = $this->starterPyqSeeder->seedStarterPack((int) get_current_user_id());
            return new WP_REST_Response($result, 200);
        } catch (Throwable $e) {
            error_log('CNM Starter PYQ Pack Seeder Error: ' . $e->getMessage());
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'starter_pyq_seed_failed',
                'message' => 'Unable to seed the starter PYQ pack. Please check server logs.',
            ], 500);
        }
    }

    /**
     * GET /courses/admin/pilot-readiness
     *
     * Returns strictly honest Pilot 35-Chapter Content Readiness metrics across canonical
     * RECONNECT courses (#1907-#1910), live disk PDF verification, formula/handbook coverage,
     * checkpoint/CBT counts, and Cloud HLS provider status (`manage_options` + CSRF guarded).
     */
    public function pilotReadiness(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Forbidden: Administrator privileges required.',
            ], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        try {
            $report = $this->pilotReadiness->getReadinessReport();
            return new WP_REST_Response($report, 200);
        } catch (Throwable $e) {
            error_log('CNM Pilot Readiness Error: ' . $e->getMessage());
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'pilot_readiness_failed',
                'message' => 'Unable to compute pilot readiness metrics. Please check server logs.',
            ], 500);
        }
    }

    /**
     * POST /courses/admin/provision-pilot-study-packs
     *
     * Idempotently generates real downloadable `%PDF-1.4` Theory & Formula Study Notes,
     * structured `formula_cards` / `formula_chart`, and `handbook` / `handbook_sections`
     * across the 35 High-Yield pilot chapters without touching video/media references
     * (`manage_options` + CSRF guarded).
     */
    public function provisionPilotStudyPacks(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorizeAdmin()) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Forbidden: Administrator privileges required.',
            ], 403);
        }
        $csrfErr = $this->verifyRestCsrfIfPresent($request);
        if ($csrfErr !== null) {
            return $csrfErr;
        }

        try {
            $provisionResult = $this->pilotProvisioner->runProvisionAll((int) get_current_user_id());
            $readinessReport = $this->pilotReadiness->getReadinessReport();

            return new WP_REST_Response([
                'success'      => true,
                'provisioning' => $provisionResult,
                'readiness'    => $readinessReport,
                'message'      => $provisionResult['message'] ?? 'Pilot study packs provisioned.',
            ], 200);
        } catch (Throwable $e) {
            error_log('CNM Pilot Study Pack Provisioner Error: ' . $e->getMessage());
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'pilot_provision_failed',
                'message' => 'Unable to provision pilot study packs. Please check server logs.',
            ], 500);
        }
    }
}
