<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Services\CRM\CrmImportService;
use CNM\Dashboard\App\Services\CRM\CrmWorkbookParser;
use CNM\Dashboard\App\Exceptions\ConflictResolutionRequiredException;
use CNM\Dashboard\App\View;
use WP_REST_Request;
use WP_REST_Response;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use CNM\Dashboard\Services\RuntimeEngine;

/**
 * Controller for CRM Unified Identity, Parent-Student Relationships,
 * and Workbook Import Management.
 */
class IdentityController {
    public const CRM_CAPABILITY = 'manage_cnm_crm';

    protected IdentityRepository $identityRepo;
    protected CrmImportService $importService;
    protected View $view;

    public function __construct(
        IdentityRepository $identityRepo,
        CrmImportService $importService,
        View $view
    ) {
        $this->identityRepo = $identityRepo;
        $this->importService = $importService;
        $this->view = $view;
    }

    /**
     * Check if user is authorized to manage CRM identities.
     * Enforces: Require manage_cnm_crm capability.
     * Ordinary editors/tutors are denied unless explicitly granted it.
     */
    public function canManageCrm(int $userId): bool {
        if ($userId <= 0) {
            return false;
        }

        if (user_can($userId, self::CRM_CAPABILITY)) {
            return true;
        }

        $user = get_userdata($userId);
        if (!$user) {
            return false;
        }

        $roles = (array) $user->roles;
        // Administrators are granted management authority
        if (in_array('administrator', $roles, true)) {
            return true;
        }

        // Editors / Tutors without explicit manage_cnm_crm capability are denied!
        return false;
    }

    /**
     * List / Search identities.
     */
    public function adminListIdentities(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $query = (string) $request->get_param('q');
        $filters = [];
        if ($request->get_param('identity_type')) {
            $filters['identity_type'] = sanitize_text_field((string)$request->get_param('identity_type'));
        }
        if ($request->get_param('status')) {
            $filters['status'] = sanitize_text_field((string)$request->get_param('status'));
        }

        $limit = max(1, min(100, (int)($request->get_param('limit') ?: 50)));
        $offset = max(0, (int)($request->get_param('offset') ?: 0));

        $identities = $this->identityRepo->searchIdentities($query, $filters, $limit, $offset);

        // Attach relationship summaries
        foreach ($identities as &$id) {
            if ($id['identity_type'] === 'student') {
                $id['relationships'] = $this->identityRepo->getRelationshipsForStudent($id['id']);
            } elseif ($id['identity_type'] === 'parent') {
                $id['relationships'] = $this->identityRepo->getRelationshipsForParent($id['id']);
            } else {
                $id['relationships'] = [];
            }
        }
        unset($id);

        return new WP_REST_Response([
            'success'    => true,
            'identities' => $identities,
            'count'      => count($identities),
        ], 200);
    }

    /**
     * Get single identity with full relationship details and linked WP account.
     */
    public function adminGetIdentity(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $idParam = $request->get_param('id');
        $identity = null;

        if (is_numeric($idParam)) {
            $identity = $this->identityRepo->getIdentityById((int)$idParam);
        }
        if (!$identity && is_string($idParam)) {
            $identity = $this->identityRepo->getIdentityByUnifiedId($idParam);
        }

        if (!$identity) {
            return new WP_REST_Response(['error' => 'Identity not found.'], 404);
        }

        // Attach WP user details if linked
        $wpUser = null;
        $orders = [];
        $entitlements = [];
        $onboardingStatus = null;
        $operationalActions = $identity['metadata']['operational_actions'] ?? [];

        global $wpdb;

        if (!empty($identity['wp_user_id'])) {
            $wpUserId = (int)$identity['wp_user_id'];
            $u = get_userdata($wpUserId);
            if ($u) {
                $wpUser = [
                    'id'           => $u->ID,
                    'user_login'   => $u->user_login,
                    'user_email'   => $u->user_email,
                    'display_name' => $u->display_name,
                    'roles'        => (array)$u->roles,
                    'registered'   => $u->user_registered,
                ];
            }

            // Orders: Commerce is authoritative for payments
            $orderRepo = new \CNM\Dashboard\Database\CommerceOrderRepository();
            $orders = $orderRepo->listOrders(['student_id' => $wpUserId], 100);

            // Entitlements: Entitlements repository is authoritative for access
            $entRepo = new \CNM\Dashboard\Database\EntitlementRepository();
            $entitlements = $entRepo->getStudentEntitlements($wpUserId);

            // Onboarding Progress
            $onboardingCompleted = (bool) get_user_meta($wpUserId, 'cnm_onboarding_completed', true);
            $exam = get_user_meta($wpUserId, 'cnm_target_exam', true) ?: 'N/A';
            $class = get_user_meta($wpUserId, 'cnm_class', true) ?: 'N/A';
            $toolCount = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
                $wpUserId
            ));
            $scoreCount = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d",
                $wpUserId
            ));
            $readiness = $wpdb->get_row($wpdb->prepare(
                "SELECT readiness_score, readiness_state FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id = %d",
                $wpUserId
            ), ARRAY_A);

            $onboardingStatus = [
                'completed'       => $onboardingCompleted,
                'target_exam'     => $exam,
                'class'           => $class,
                'tool_states'     => $toolCount,
                'test_scores'     => $scoreCount,
                'readiness_score' => isset($readiness['readiness_score']) ? (float)$readiness['readiness_score'] : 0,
                'readiness_state' => $readiness['readiness_state'] ?? 'Collecting Data',
            ];

            // Check pending / failed outbox jobs
            $outboxRows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, action_id, event_type, status, attempts, last_error, created_at, updated_at
                 FROM {$wpdb->prefix}cnm_outbox_events
                 WHERE student_id = %d AND status IN ('pending', 'failed', 'retryable')
                 ORDER BY id DESC",
                $wpUserId
            ), ARRAY_A);

            foreach ($outboxRows as $ob) {
                $operationalActions[] = [
                    'id'          => 'ob_' . $ob['id'],
                    'type'        => 'crm_outbox_sync_' . $ob['status'],
                    'status'      => $ob['status'],
                    'job_id'      => (int)$ob['id'],
                    'action_id'   => $ob['action_id'],
                    'event_type'  => $ob['event_type'],
                    'attempts'    => (int)$ob['attempts'],
                    'last_error'  => $ob['last_error'],
                    'created_at'  => $ob['created_at'],
                    'reason'      => "Durable outbox job #{$ob['id']} ({$ob['action_id']}) is {$ob['status']}.",
                ];
            }
            // Onboarding Checklist & Staff Tasks
            $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
            $onboardingChecklist = $journeyService->getStudentChecklist($wpUserId);
            $staffTasks = $journeyService->syncStaffTasks($wpUserId);

            foreach ($staffTasks as $st) {
                if ($st['status'] !== 'completed') {
                    $operationalActions[] = [
                        'id'          => 'st_' . $st['id'],
                        'type'        => 'staff_task_' . $st['task_type'],
                        'task_type'   => $st['task_type'],
                        'task_id'     => $st['id'],
                        'status'      => $st['status'],
                        'due_date'    => $st['due_date'],
                        'reason'      => "Staff action required: " . ucwords(str_replace('_', ' ', $st['task_type'])) . " (Due: {$st['due_date']})",
                        'evidence'    => $st['evidence'],
                    ];
                }
            }
        }

        // Attach explicit relationships
        $studentRelationships = [];
        $parentRelationships = [];
        if ($identity['identity_type'] === 'student' || !empty($identity['wp_user_id'])) {
            $parentRelationships = $this->identityRepo->getRelationshipsForStudent($identity['id']);
        }
        if ($identity['identity_type'] === 'parent') {
            $studentRelationships = $this->identityRepo->getRelationshipsForParent($identity['id']);
        }

        return new WP_REST_Response([
            'success'               => true,
            'identity'              => $identity,
            'wp_user'               => $wpUser,
            'orders'                => $orders,
            'entitlements'          => $entitlements,
            'onboarding_status'     => $onboardingStatus,
            'onboarding_checklist'  => $onboardingChecklist ?? null,
            'staff_tasks'           => $staffTasks ?? [],
            'operational_actions'   => $operationalActions,
            'crm_status'            => $identity['metadata']['crm_operational_status'] ?? ($identity['status'] === 'enrolled' ? 'active_enrolled' : $identity['status']),
            'parent_relationships'  => $parentRelationships,
            'student_relationships' => $studentRelationships,
        ], 200);
    }

    /**
     * Link an existing identity to a WordPress User ID safely without altering WP user history.
     */
    public function adminLinkStudent(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $identityId = (int)($params['identity_id'] ?? 0);
        $wpUserId = (int)($params['wp_user_id'] ?? 0);

        if ($identityId <= 0 || $wpUserId <= 0) {
            return new WP_REST_Response(['error' => 'identity_id and wp_user_id are required.'], 400);
        }

        $wpUser = get_userdata($wpUserId);
        if (!$wpUser) {
            return new WP_REST_Response(['error' => "WordPress user #{$wpUserId} does not exist."], 404);
        }

        try {
            $success = $this->identityRepo->linkWpUser($identityId, $wpUserId);
            if (!$success) {
                return new WP_REST_Response(['error' => 'Failed to link WordPress user.'], 500);
            }

            $updated = $this->identityRepo->getIdentityById($identityId);
            return new WP_REST_Response([
                'success'  => true,
                'identity' => $updated,
            ], 200);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $status = 400;
            if (strpos($msg, 'already linked') !== false || strpos($msg, 'Duplicate account') !== false || strpos($msg, 'reassigned') !== false || strpos($msg, 'conflict') !== false) {
                $status = 409;
            }
            return new WP_REST_Response([
                'error' => $msg,
                'code'  => ($status === 409) ? 'conflict' : 'bad_request',
            ], $status);
        }
    }

    /**
     * Generate an import preview for a CRM workbook.
     * Requires real multipart XLSX/CSV upload or programmatic rows.
     * Arbitrary server file_path parameters are strictly rejected.
     */
    public function adminImportPreview(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $source = null;
        $filename = null;
        $validatedFormat = null;

        // Check real multipart file upload
        $fileInfo = $_FILES['file'] ?? $_FILES['workbook'] ?? null;
        if (!empty($fileInfo['tmp_name']) && file_exists($fileInfo['tmp_name'])) {
            $tmpPath = $fileInfo['tmp_name'];
            $origName = sanitize_file_name($fileInfo['name']);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

            if (!in_array($ext, ['xlsx', 'csv'], true)) {
                return new WP_REST_Response(['error' => "Unsupported file type '.{$ext}'. Only .xlsx and .csv files are supported."], 400);
            }

            // Validate format content
            if ($ext === 'xlsx') {
                $fh = fopen($tmpPath, 'rb');
                $header = $fh ? fread($fh, 4) : '';
                if ($fh) fclose($fh);
                if ($header !== "PK\x03\x04") {
                    return new WP_REST_Response(['error' => "Uploaded file has invalid XLSX magic bytes."], 400);
                }
            } elseif ($ext === 'csv') {
                $fh = fopen($tmpPath, 'r');
                $firstLine = $fh ? fgets($fh) : false;
                if ($fh) fclose($fh);
                if ($firstLine === false || trim($firstLine) === '') {
                    return new WP_REST_Response(['error' => "Uploaded CSV file is empty."], 400);
                }
            }

            $source = $tmpPath;
            $filename = $origName;
            $validatedFormat = $ext;
        } elseif (!empty($params['rows']) && is_array($params['rows'])) {
            $source = $params['rows'];
            $filename = 'crm_payload_' . date('Ymd_His') . '.json';
        }

        if (!$source) {
            return new WP_REST_Response(['error' => 'No valid multipart CRM workbook file (.xlsx, .csv) or rows provided.'], 400);
        }

        try {
            $preview = $this->importService->createPreview($source, $currentUserId, $filename, $validatedFormat);
            return new WP_REST_Response([
                'success' => true,
                'preview' => $preview,
            ], 200);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'Failed to generate preview due to a server error.']);
        }
    }

    /**
     * Resolve an ambiguous conflict row (student and/or parent).
     */
    public function adminImportResolve(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $batchId = (int)($params['batch_id'] ?? $request->get_param('id') ?? $request->get_param('batch_id') ?? 0);
        $itemId = (int)($params['item_id'] ?? $request->get_param('item_id') ?? 0);
        $action = (string)($params['action'] ?? $request->get_param('action') ?? 'create_new');
        $targetIdentityId = !empty($params['target_identity_id']) ? (int)$params['target_identity_id'] : null;
        $targetUserId = !empty($params['target_user_id']) ? (int)$params['target_user_id'] : null;
        $notes = (string)($params['notes'] ?? '');

        // Optional parent resolution parameters
        $parentAction = !empty($params['parent_action']) ? (string)$params['parent_action'] : null;
        $parentTargetIdentityId = !empty($params['parent_target_identity_id']) ? (int)$params['parent_target_identity_id'] : null;
        $parentRelationshipType = !empty($params['parent_relationship_type']) ? (string)$params['parent_relationship_type'] : 'parent';
        $parentNotes = isset($params['parent_notes']) ? (string)$params['parent_notes'] : null;

        if ($batchId <= 0 || $itemId <= 0 || empty($action)) {
            return new WP_REST_Response(['error' => 'batch_id, item_id, and action are required.'], 400);
        }

        try {
            $resolved = $this->importService->resolveConflict(
                $batchId,
                $itemId,
                $action,
                $targetIdentityId,
                $targetUserId,
                $notes,
                $currentUserId,
                $parentAction,
                $parentTargetIdentityId,
                $parentRelationshipType,
                $parentNotes
            );

            return new WP_REST_Response([
                'success' => true,
                'item'    => $resolved,
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $status = 500;
            if (strpos($msg, 'already committed') !== false || strpos($msg, 'committed') !== false) {
                $status = 409;
            }
            if ($status >= 500) {
                return cnm_server_error_response($e, __METHOD__, [
                    'error' => 'Resolution failed due to a server error.',
                    'code'  => 'server_error',
                ]);
            }
            return new WP_REST_Response([
                'error' => 'Resolution failed: ' . $msg,
                'code'  => 'batch_already_committed',
            ], $status);
        }
    }

    /**
     * Commit an import batch atomically.
     */
    public function adminImportCommit(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $batchId = (int)($params['batch_id'] ?? 0);
        if ($batchId <= 0) {
            return new WP_REST_Response(['error' => 'batch_id is required.'], 400);
        }

        try {
            $result = $this->importService->commitImport($batchId, $currentUserId);
            return new WP_REST_Response([
                'success' => true,
                'result'  => $result,
            ], 200);
        } catch (ConflictResolutionRequiredException $e) {
            return new WP_REST_Response([
                'error'            => $e->getMessage(),
                'code'             => 'conflict_resolution_required',
                'unresolved_items' => $e->getUnresolvedItems(),
            ], 409);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'Import commit failed due to a server error.']);
        }
    }

    /**
     * List recent import batches.
     */
    public function adminListImportBatches(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $limit = max(1, min(50, (int)($request->get_param('limit') ?: 20)));
        $offset = max(0, (int)($request->get_param('offset') ?: 0));

        $batches = $this->importService->listBatches($limit, $offset);
        return new WP_REST_Response([
            'success' => true,
            'batches' => $batches,
        ], 200);
    }

    /**
     * Get specific import batch with items.
     */
    public function adminGetImportBatch(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $batchId = (int) $request->get_param('id');
        $batch = $this->importService->getBatch($batchId);
        if (!$batch) {
            return new WP_REST_Response(['error' => 'Import batch not found.'], 404);
        }

        return new WP_REST_Response([
            'success' => true,
            'batch'   => $batch,
        ], 200);
    }

    /**
     * Resolve an ambiguous lead match operational action for a student identity.
     */
    public function adminResolveAmbiguousLead(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $identityId = (int) $request->get_param('id');
        $params = $request->get_json_params() ?: $request->get_body_params();
        $actionId = sanitize_text_field((string)($params['action_id'] ?? ''));
        $resolution = sanitize_text_field((string)($params['resolution'] ?? ''));
        $targetLeadId = !empty($params['target_lead_id']) ? (int)$params['target_lead_id'] : null;
        $notes = sanitize_text_field((string)($params['notes'] ?? ''));

        if ($identityId <= 0 || empty($actionId) || empty($resolution)) {
            return new WP_REST_Response(['error' => 'id, action_id, and resolution are required.'], 400);
        }

        try {
            $updatedIdentity = $this->identityRepo->resolveAmbiguousLead(
                $identityId,
                $actionId,
                $resolution,
                $targetLeadId,
                $notes,
                $currentUserId
            );

            return new WP_REST_Response([
                'success'   => true,
                'identity'  => $updatedIdentity,
                'is_replay' => !empty($updatedIdentity['is_replay']),
                'message'   => 'Ambiguous lead action resolved successfully.',
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 400);
        } catch (RuntimeException $e) {
            $status = $e->getCode() === 409 ? 409 : 500;
            if ($status >= 500) {
                return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred.', 'conflict' => false]);
            }
            return new WP_REST_Response(['error' => $e->getMessage(), 'conflict' => true], $status);
        } catch (Throwable $e) {
            return cnm_server_error_response($e, __METHOD__, ['error' => 'Resolution failed due to a server error.']);
        }
    }

    /**
     * GET /courses/admin/identities/crm/sync-status
     * Inspect CRM and commerce outbox processing status.
     */
    public function adminGetCrmSyncStatus(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $studentId = $request->get_param('student_id') ? (int)$request->get_param('student_id') : null;
        $limit = max(1, min(100, (int)($request->get_param('limit') ?: 50)));

        $statusList = $this->identityRepo->getCrmSyncStatus($studentId, $limit);
        return new WP_REST_Response([
            'success'   => true,
            'sync_jobs' => $statusList,
            'count'     => count($statusList),
        ], 200);
    }

    /**
     * POST /courses/admin/identities/crm/retry-sync
     * Safe retry controls for failed CRM outbox jobs.
     * Enforces:
     * - Scopes every selector to admission jobs requiring CRM processing (event_type = 'admission_completed').
     * - Rejects active worker leases (HTTP 409) and unrelated jobs (HTTP 400).
     * - Uses transactional conditional updates and checks write results.
     * - Preserves completed consumer receipts and does not reset arbitrary completed/claimed jobs.
     */
    public function adminRetryCrmSync(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $params = $request->get_json_params() ?: $request->get_body_params();
        $jobId = !empty($params['job_id']) ? (int)$params['job_id'] : 0;
        $orderId = !empty($params['order_id']) ? (int)$params['order_id'] : 0;
        $studentId = !empty($params['student_id']) ? (int)$params['student_id'] : 0;

        global $wpdb;
        $tableOutbox = $wpdb->prefix . 'cnm_outbox_events';

        // 1. Selector scoping: strictly admission jobs requiring CRM processing
        if ($jobId > 0) {
            $job = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tableOutbox} WHERE id = %d", $jobId), ARRAY_A);
            if (!$job) {
                return new WP_REST_Response(['error' => "Outbox job #{$jobId} not found."], 404);
            }
            if ($job['event_type'] !== 'admission_completed') {
                return new WP_REST_Response([
                    'error'         => "Job #{$jobId} is not an admission job requiring CRM processing (event_type: {$job['event_type']}).",
                    'unrelated_job' => true
                ], 400);
            }
            $targetJobs = [$job];
        } elseif ($orderId > 0) {
            $orderRepo = new \CNM\Dashboard\Database\CommerceOrderRepository();
            $order = $orderRepo->findById($orderId);
            if (!$order) {
                return new WP_REST_Response(['error' => "Order #{$orderId} not found."], 404);
            }
            $actionId = 'adm_' . $order['order_number'];
            $targetJobs = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableOutbox} WHERE action_id = %s AND event_type = 'admission_completed'",
                $actionId
            ), ARRAY_A);
            if (empty($targetJobs)) {
                return new WP_REST_Response(['error' => "No admission outbox jobs found for order #{$orderId}."], 404);
            }
        } elseif ($studentId > 0) {
            $targetJobs = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableOutbox} WHERE student_id = %d AND event_type = 'admission_completed'",
                $studentId
            ), ARRAY_A);
            if (empty($targetJobs)) {
                return new WP_REST_Response(['error' => "No admission outbox jobs found for student #{$studentId}."], 404);
            }
        } else {
            return new WP_REST_Response(['error' => 'job_id, order_id, or student_id is required.'], 400);
        }

        // 2. Reject active worker leases and completed jobs; conditional update inside transaction
        $nowTime = current_time('mysql');
        $nowTimestamp = time();
        $retriedJobIds = [];

        $ownsTx = false;
        if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
            RuntimeEngine::beginTransaction();
            $ownsTx = true;
        }

        try {
            foreach ($targetJobs as $j) {
                $jId = (int)$j['id'];

                // Pessimistic lock
                $lockedJob = $wpdb->get_row(
                    $wpdb->prepare("SELECT * FROM {$tableOutbox} WHERE id = %d FOR UPDATE", $jId),
                    ARRAY_A
                );
                if (!$lockedJob) {
                    continue;
                }

                // Check active lease: reject if lease is currently active
                if ($lockedJob['status'] === 'claimed') {
                    $expires = !empty($lockedJob['lease_expires_at']) ? strtotime($lockedJob['lease_expires_at']) : 0;
                    if ($expires > $nowTimestamp) {
                        if ($ownsTx) {
                            RuntimeEngine::rollback();
                        }
                        return new WP_REST_Response([
                            'error'               => "Cannot retry job #{$jId}: active worker lease in progress until {$lockedJob['lease_expires_at']}.",
                            'active_worker_lease' => true
                        ], 409);
                    }
                }

                // Do not reset arbitrary completed jobs if CRM consumer already succeeded
                $receipts = json_decode($lockedJob['consumer_receipts'] ?: '[]', true) ?: [];
                if ($lockedJob['status'] === 'completed' || in_array('syncCrmIdentity', $receipts, true)) {
                    if (count($targetJobs) === 1) {
                        if ($ownsTx) {
                            RuntimeEngine::rollback();
                        }
                        return new WP_REST_Response([
                            'error'             => "Job #{$jId} has already completed CRM processing successfully.",
                            'already_completed' => true
                        ], 400);
                    }
                    continue;
                }

                // Conditional update: preserve completed receipts, only reset status & schedule
                $updated = $wpdb->query($wpdb->prepare(
                    "UPDATE {$tableOutbox}
                     SET status = 'pending',
                         attempts = 0,
                         lease_expires_at = NULL,
                         claim_token = NULL,
                         scheduled_at = %s,
                         updated_at = %s
                     WHERE id = %d
                       AND status IN ('failed', 'retryable')
                       AND (lease_expires_at IS NULL OR lease_expires_at <= %s)",
                    $nowTime, $nowTime, $jId, $nowTime
                ));

                if ($updated === false) {
                    throw new RuntimeException("Failed to reset outbox job #{$jId} for retry.");
                }

                if ($updated > 0) {
                    $retriedJobIds[] = $jId;
                }
            }

            if (empty($retriedJobIds)) {
                if ($ownsTx) {
                    RuntimeEngine::rollback();
                }
                return new WP_REST_Response(['error' => 'No failed or retryable admission jobs were eligible for retry.'], 400);
            }

            if ($ownsTx) {
                RuntimeEngine::commit();
            }

            // Immediately dispatch the retried jobs
            $worker = new \CNM\Dashboard\Services\OutboxWorkerService($wpdb);
            $workerResult = $worker->processBatch(count($retriedJobIds), 300, null, [
                'ignore_schedule' => true,
                'job_ids'         => $retriedJobIds,
            ]);

            return new WP_REST_Response([
                'success'         => true,
                'retried_job_ids' => $retriedJobIds,
                'worker_result'   => $workerResult,
                'message'         => 'CRM sync job retried and processed successfully.',
            ], 200);
        } catch (Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollback();
            }
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Admin REST POST: Assign mentor to student identity.
     */
    public function adminAssignMentor(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $idParam = $request->get_param('id');
        $identity = is_numeric($idParam) ? $this->identityRepo->getIdentityById((int)$idParam) : $this->identityRepo->getIdentityByUnifiedId((string)$idParam);
        if (!$identity) {
            return new WP_REST_Response(['error' => 'Identity not found.'], 404);
        }

        $studentWpUserId = (int)($identity['wp_user_id'] ?? 0);
        if ($studentWpUserId <= 0) {
            return new WP_REST_Response(['error' => 'Identity is not linked to a WordPress student account.'], 422);
        }

        $mentorId = (int)$request->get_param('mentor_id');
        if ($mentorId <= 0) {
            return new WP_REST_Response(['error' => 'Valid mentor_id is required.'], 422);
        }

        $mentorUser = get_userdata($mentorId);
        if (!$mentorUser) {
            return new WP_REST_Response(['error' => "Mentor user #{$mentorId} does not exist."], 404);
        }

        $notes = $request->get_param('notes') ? sanitize_text_field((string)$request->get_param('notes')) : null;

        try {
            $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
            $result = $journeyService->assignMentor($studentWpUserId, $mentorId, $currentUserId, $notes);
            return new WP_REST_Response($result, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            $status = $e->getCode() === 409 ? 409 : 500;
            if ($status >= 500) {
                return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred.', 'conflict' => false]);
            }
            return new WP_REST_Response(['error' => $e->getMessage(), 'conflict' => true], $status);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Admin REST POST: Safely complete a staff task with evidence.
     */
    public function adminCompleteStaffTask(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $taskId = (int)$request->get_param('id');
        if ($taskId <= 0) {
            return new WP_REST_Response(['error' => 'Valid task ID is required.'], 422);
        }

        $evidence = (array)($request->get_param('evidence') ?: []);
        $mentorId = (int)$request->get_param('mentor_id');
        if ($mentorId > 0) {
            $evidence['mentor_id'] = $mentorId;
        }
        $notes = $request->get_param('notes') ? sanitize_text_field((string)$request->get_param('notes')) : null;

        try {
            $journeyService = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
            $result = $journeyService->completeStaffTask($taskId, $currentUserId, $evidence, $notes);
            return new WP_REST_Response($result, 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            $status = $e->getCode() === 409 ? 409 : 500;
            if ($status >= 500) {
                return cnm_server_error_response($e, __METHOD__, ['error' => 'An unexpected server error occurred.', 'conflict' => false]);
            }
            return new WP_REST_Response(['error' => $e->getMessage(), 'conflict' => true], $status);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Admin REST POST: Assign an owner to a staff task.
     */
    public function adminAssignTaskOwner(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $taskId = (int)$request->get_param('id');
        $ownerId = (int)$request->get_param('owner_id');

        if ($taskId <= 0 || $ownerId <= 0) {
            return new WP_REST_Response(['error' => 'Valid task ID and owner_id are required.'], 422);
        }

        try {
            $taskRepo = new \CNM\Dashboard\Database\StaffTaskRepository();
            $taskRepo->assignOwner($taskId, $ownerId);
            return new WP_REST_Response([
                'success' => true,
                'task'    => $taskRepo->findTask($taskId),
                'message' => "Task #{$taskId} successfully assigned to staff owner #{$ownerId}."
            ], 200);
        } catch (\InvalidArgumentException $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Admin REST GET: List staff action queue tasks.
     */
    public function adminListStaffTasks(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            return new WP_REST_Response(['error' => 'Unauthorized: manage_cnm_crm capability required.'], 403);
        }

        $filter = [];
        if ($request->get_param('student_id')) {
            $filter['student_id'] = (int)$request->get_param('student_id');
        }
        if ($request->get_param('status')) {
            $filter['status'] = sanitize_text_field((string)$request->get_param('status'));
        }
        if ($request->get_param('task_type')) {
            $filter['task_type'] = sanitize_text_field((string)$request->get_param('task_type'));
        }
        if ($request->get_param('owner_id') !== null && $request->get_param('owner_id') !== '') {
            $filter['owner_id'] = (int)$request->get_param('owner_id');
        }

        $limit = (int)($request->get_param('limit') ?: 50);
        $offset = (int)($request->get_param('offset') ?: 0);

        try {
            $taskRepo = new \CNM\Dashboard\Database\StaffTaskRepository();
            $tasks = $taskRepo->listTasks($filter, $limit, $offset);
            $totalCount = $taskRepo->countTasks($filter);
            return new WP_REST_Response([
                'success'     => true,
                'tasks'       => $tasks,
                'total_count' => $totalCount,
            ], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * Render the admin identity management and CRM import web page.
     */
    public function showAdminIdentitiesWeb(array $params = []): void {
        $currentUserId = get_current_user_id();
        if (!$this->canManageCrm($currentUserId)) {
            wp_die('Unauthorized: manage_cnm_crm capability required.', 403);
        }

        global $wpdb;
        $tableIdentities = $wpdb->prefix . 'cnm_identities';
        $tableBatches = $wpdb->prefix . 'cnm_identity_import_batches';
        $tableTasks = $wpdb->prefix . 'cnm_staff_tasks';

        $identStats = $wpdb->get_row("SELECT 
            COUNT(*) AS identities_total,
            COUNT(CASE WHEN identity_type = 'student' THEN 1 END) AS identities_students,
            COUNT(CASE WHEN identity_type = 'parent' THEN 1 END) AS identities_parents,
            COUNT(CASE WHEN identity_type = 'lead' THEN 1 END) AS identities_leads
        FROM {$tableIdentities}", ARRAY_A);

        $batchStats = $wpdb->get_row("SELECT 
            COUNT(*) AS batches_total,
            COUNT(CASE WHEN status = 'committed' THEN 1 END) AS batches_committed,
            COUNT(CASE WHEN status = 'preview' THEN 1 END) AS batches_preview
        FROM {$tableBatches}", ARRAY_A);

        $taskStats = $wpdb->get_row("SELECT 
            COUNT(CASE WHEN status = 'pending' THEN 1 END) AS queue_pending_count,
            COUNT(CASE WHEN status = 'pending' AND (owner_id IS NULL OR owner_id = 0) THEN 1 END) AS queue_unassigned_count
        FROM {$tableTasks}", ARRAY_A);

        $overviewStats = [
            'identities_total'       => (int)($identStats['identities_total'] ?? 0),
            'identities_students'    => (int)($identStats['identities_students'] ?? 0),
            'identities_parents'     => (int)($identStats['identities_parents'] ?? 0),
            'identities_leads'       => (int)($identStats['identities_leads'] ?? 0),
            'batches_total'          => (int)($batchStats['batches_total'] ?? 0),
            'batches_committed'      => (int)($batchStats['batches_committed'] ?? 0),
            'batches_preview'        => (int)($batchStats['batches_preview'] ?? 0),
            'queue_pending_count'    => (int)($taskStats['queue_pending_count'] ?? 0),
            'queue_unassigned_count' => (int)($taskStats['queue_unassigned_count'] ?? 0),
        ];

        $staffUsers = get_users([
            'role__in' => ['administrator', 'tutor', 'cnm_tutor', 'mentor', 'editor', 'author'],
            'orderby'  => 'display_name',
            'number'   => 100,
            'fields'   => ['ID', 'display_name', 'user_email'],
        ]);
        $staffMentors = [];
        foreach ($staffUsers as $su) {
            $staffMentors[] = [
                'ID'           => (int)$su->ID,
                'display_name' => (string)$su->display_name,
                'user_email'   => (string)$su->user_email,
            ];
        }

        echo $this->view->render('admin/identity-manager', [
            'title'          => 'CRM Identity Integration & Workbook Import - CNM Staff',
            'current_user'   => wp_get_current_user(),
            'rest_nonce'     => wp_create_nonce('wp_rest'),
            'overviewStats'  => $overviewStats,
            'overview_stats' => $overviewStats,
            'staffMentors'   => $staffMentors,
            'staff_mentors'  => $staffMentors,
        ]);
    }
}
