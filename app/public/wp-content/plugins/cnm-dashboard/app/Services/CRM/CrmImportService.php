<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\CRM;

use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Exceptions\ConflictResolutionRequiredException;
use CNM\Dashboard\Services\RuntimeEngine;
use wpdb;
use RuntimeException;
use InvalidArgumentException;

/**
 * Service managing CRM workbook import lifecycle:
 * Preview -> Ambiguous Conflict Resolution (Student & Parent) -> Idempotent Import -> Provenance Tracking.
 */
class CrmImportService {
    protected wpdb $wpdb;
    protected IdentityRepository $identityRepo;
    protected CrmWorkbookParser $parser;
    protected CrmImportMatcher $matcher;

    public function __construct(
        IdentityRepository $identityRepo,
        ?CrmWorkbookParser $parser = null,
        ?CrmImportMatcher $matcher = null,
        ?wpdb $wpdb = null
    ) {
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->identityRepo = $identityRepo;
        $this->parser = $parser ?? new CrmWorkbookParser();
        $this->matcher = $matcher ?? new CrmImportMatcher($this->identityRepo);
    }

    /**
     * Create an import preview from a workbook file or row array.
     */
    public function createPreview($source, int $adminUserId, ?string $filename = null, ?string $validatedFormat = null): array {
        if ($adminUserId <= 0) {
            throw new InvalidArgumentException("Admin user ID is required for import preview.");
        }

        $isPath = is_string($source) && file_exists($source);
        $filename = $filename ?: ($isPath ? basename($source) : 'crm_import_' . date('Ymd_His') . '.json');
        $fileHash = $isPath ? hash_file('sha256', $source) : hash('sha256', wp_json_encode($source));

        // Parse rows
        if ($isPath && !empty($validatedFormat)) {
            $rows = $this->parser->parseUploadedFile($source, $validatedFormat);
        } else {
            $rows = $this->parser->parse($source);
        }

        $now = current_time('mysql');
        $batchUid = 'imp_' . wp_generate_uuid4();

        $batchesTable = $this->identityRepo->getBatchesTable();
        $itemsTable = $this->identityRepo->getItemsTable();

        $batchInserted = $this->wpdb->insert($batchesTable, [
            'batch_uid'                => $batchUid,
            'filename'                 => sanitize_text_field($filename),
            'file_hash'                => $fileHash,
            'status'                   => 'preview',
            'total_rows'               => count($rows),
            'new_leads_count'          => 0,
            'confirmed_matches_count'  => 0,
            'duplicates_count'         => 0,
            'conflicts_count'          => 0,
            'ignored_count'            => 0,
            'imported_count'           => 0,
            'created_by'               => $adminUserId,
            'created_at'               => $now,
            'updated_at'               => $now,
        ]);

        if ($batchInserted === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to create import batch: " . ($this->wpdb->last_error ?: 'Unknown database error'));
        }

        $batchId = (int) $this->wpdb->insert_id;

        $counts = [
            'new_lead'         => 0,
            'confirmed_match'  => 0,
            'duplicate'        => 0,
            'conflict'         => 0,
            'ignored_blank'    => 0,
            'ignored_sample'   => 0,
        ];

        $classifiedItems = [];
        $seenInBatch = ['lead_id' => [], 'other' => []];

        foreach ($rows as $r) {
            $studentClassResult = $this->matcher->classifyRow($r, $seenInBatch);
            $classification = $studentClassResult['classification'];
            $counts[$classification] = ($counts[$classification] ?? 0) + 1;

            if ($classification === 'duplicate' && !empty($studentClassResult['authoritative_row_index'])) {
                $parentClassResult = [
                    'classification' => 'duplicate',
                    'reason'         => "Duplicate parent entry identical to authoritative row {$studentClassResult['authoritative_row_index']}.",
                    'candidates'     => [],
                ];
                $parentClassification = 'duplicate';
                $parentResolutionStatus = 'none';
            } else {
                $matchedStudent = !empty($studentClassResult['candidates']) ? $studentClassResult['candidates'][0] : null;
                $parentClassResult = $this->matcher->classifyParent($r, $matchedStudent);
                $parentClassification = $parentClassResult['classification'];
                $parentResolutionStatus = ($parentClassification === 'conflict') ? 'pending' : 'none';
            }

            $resolutionStatus = ($classification === 'conflict') ? 'pending' : 'none';

            // Pre-fill target resolution IDs for confirmed student/parent matches
            $resTargetIdentityId = null;
            $resTargetUserId = null;
            if ($classification === 'confirmed_match' && $matchedStudent) {
                $resTargetIdentityId = !empty($matchedStudent['id']) ? (int)$matchedStudent['id'] : null;
                $resTargetUserId = !empty($matchedStudent['wp_user_id']) ? (int)$matchedStudent['wp_user_id'] : null;
            }

            $parentTargetIdentityId = null;
            if ($parentClassification === 'confirmed_match' && !empty($parentClassResult['candidates'])) {
                $parentTargetIdentityId = (int)$parentClassResult['candidates'][0]['id'];
            }

            $itemInsert = [
                'batch_id'                             => $batchId,
                'row_index'                            => (int) $r['row_index'],
                'sheet_name'                           => 'CRM',
                'external_lead_id'                     => !empty($r['lead_id']) ? sanitize_text_field((string)$r['lead_id']) : null,
                'student_name'                         => !empty($r['student_name']) ? sanitize_text_field((string)$r['student_name']) : null,
                'student_phone'                        => !empty($r['student_phone']) ? $this->identityRepo->normalizePhone((string)$r['student_phone']) : null,
                'parent_name'                          => !empty($r['parent_name']) ? sanitize_text_field((string)$r['parent_name']) : null,
                'parent_phone'                         => !empty($r['parent_phone']) ? $this->identityRepo->normalizePhone((string)$r['parent_phone']) : null,
                'raw_data_json'                        => wp_json_encode($r),
                'match_classification'                 => $classification,
                'conflict_reason'                      => $studentClassResult['reason'] ?? null,
                'conflict_candidates_json'             => !empty($studentClassResult['candidates']) ? wp_json_encode($studentClassResult['candidates']) : null,
                'parent_match_classification'          => $parentClassification,
                'parent_conflict_reason'               => $parentClassResult['reason'] ?? null,
                'parent_conflict_candidates_json'      => !empty($parentClassResult['candidates']) ? wp_json_encode($parentClassResult['candidates']) : null,
                'resolution_status'                    => $resolutionStatus,
                'resolution_action'                    => ($classification === 'confirmed_match') ? 'link_existing' : null,
                'resolution_target_identity_id'        => $resTargetIdentityId,
                'resolution_target_user_id'            => $resTargetUserId,
                'parent_resolution_status'             => $parentResolutionStatus,
                'parent_resolution_action'             => ($parentClassification === 'confirmed_match') ? 'link_existing' : null,
                'parent_resolution_target_identity_id' => $parentTargetIdentityId,
                'parent_resolution_relationship_type'  => 'parent',
                'authoritative_source_row_index'       => !empty($studentClassResult['authoritative_row_index']) ? (int)$studentClassResult['authoritative_row_index'] : null,
                'authoritative_item_id'                => null,
                'created_at'                           => $now,
                'updated_at'                           => $now,
            ];

            $itemInserted = $this->wpdb->insert($itemsTable, $itemInsert);
            if ($itemInserted === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Failed to insert import item: " . ($this->wpdb->last_error ?: 'Unknown database error'));
            }

            $itemId = (int) $this->wpdb->insert_id;
            $itemInsert['id'] = $itemId;
            $itemInsert['candidates'] = $studentClassResult['candidates'] ?? [];
            $itemInsert['parent_candidates'] = $parentClassResult['candidates'] ?? [];
            $classifiedItems[] = $itemInsert;
        }

        // Update counts on batch
        $ignoredTotal = ($counts['ignored_blank'] ?? 0) + ($counts['ignored_sample'] ?? 0);
        $this->wpdb->update($batchesTable, [
            'new_leads_count'         => $counts['new_lead'] ?? 0,
            'confirmed_matches_count' => $counts['confirmed_match'] ?? 0,
            'duplicates_count'        => $counts['duplicate'] ?? 0,
            'conflicts_count'         => $counts['conflict'] ?? 0,
            'ignored_count'           => $ignoredTotal,
            'updated_at'              => current_time('mysql'),
        ], ['id' => $batchId]);

        return [
            'batch_id'   => $batchId,
            'batch_uid'  => $batchUid,
            'filename'   => $filename,
            'file_hash'  => $fileHash,
            'status'     => 'preview',
            'summary'    => [
                'total_rows'        => count($rows),
                'new_leads'         => $counts['new_lead'] ?? 0,
                'confirmed_matches' => $counts['confirmed_match'] ?? 0,
                'duplicates'        => $counts['duplicate'] ?? 0,
                'conflicts'         => $counts['conflict'] ?? 0,
                'ignored_blank'     => $counts['ignored_blank'] ?? 0,
                'ignored_sample'    => $counts['ignored_sample'] ?? 0,
                'ignored_total'     => $ignoredTotal,
            ],
            'items'      => $classifiedItems,
        ];
    }

    /**
     * Resolve an ambiguous conflict row (student and/or parent) before import.
     */
    public function resolveConflict(
        int $batchId,
        int $itemId,
        string $action,
        ?int $targetIdentityId = null,
        ?int $targetUserId = null,
        ?string $notes = null,
        int $adminUserId = 0,
        ?string $parentAction = null,
        ?int $parentTargetIdentityId = null,
        ?string $parentRelationshipType = 'parent',
        ?string $parentNotes = null
    ): array {
        if (!in_array($action, ['create_new', 'link_existing', 'ignore'], true)) {
            throw new InvalidArgumentException("Invalid conflict resolution action: '{$action}'. Must be 'create_new', 'link_existing', or 'ignore'.");
        }

        $batchesTable = $this->identityRepo->getBatchesTable();
        $itemsTable = $this->identityRepo->getItemsTable();

        RuntimeEngine::beginTransaction();
        try {
            // 1. Lock batch record first
            $batch = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$batchesTable} WHERE id = %d FOR UPDATE",
                $batchId
            ), ARRAY_A);

            if (!$batch) {
                throw new RuntimeException("Import batch #{$batchId} not found.");
            }

            if ($batch['status'] === 'committed') {
                throw new RuntimeException("Cannot resolve conflict: Batch #{$batchId} is already committed.");
            }

            // 2. Lock item row next
            $item = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$itemsTable} WHERE id = %d AND batch_id = %d FOR UPDATE",
                $itemId,
                $batchId
            ), ARRAY_A);

            if (!$item) {
                throw new RuntimeException("Import item #{$itemId} not found in batch #{$batchId}.");
            }

            // 3. Revalidate target student identity / WP user if linking
            if ($action === 'link_existing') {
                if (empty($targetIdentityId) && empty($targetUserId)) {
                    throw new InvalidArgumentException("A valid target identity ID or WordPress user ID is required when action is 'link_existing'.");
                }
                if (!empty($targetUserId) && empty($targetIdentityId)) {
                    $targetIdentity = $this->identityRepo->ensureIdentityForWpUser((int)$targetUserId);
                    $targetIdentityId = (int)$targetIdentity['id'];
                }
                if ($targetIdentityId > 0) {
                    $targetCheck = $this->identityRepo->getIdentityById($targetIdentityId);
                    if (!$targetCheck) {
                        throw new InvalidArgumentException("Target identity #{$targetIdentityId} does not exist.");
                    }
                    if ($targetCheck['identity_type'] !== 'student') {
                        throw new InvalidArgumentException("Target identity #{$targetIdentityId} is of type '{$targetCheck['identity_type']}', expected 'student'.");
                    }
                }
            }

            $now = current_time('mysql');
            $updateFields = [
                'resolution_status'             => 'resolved_' . $action,
                'resolution_action'             => $action,
                'resolution_target_identity_id' => $targetIdentityId,
                'resolution_target_user_id'     => $targetUserId,
                'resolution_notes'              => sanitize_text_field((string)$notes),
                'resolved_by'                   => $adminUserId > 0 ? $adminUserId : get_current_user_id(),
                'resolved_at'                   => $now,
                'updated_at'                    => $now,
            ];

            // 4. Revalidate parent resolution if provided
            if (!empty($parentAction)) {
                if (!in_array($parentAction, ['create_new', 'link_existing', 'no_parent', 'ignore'], true)) {
                    throw new InvalidArgumentException("Invalid parent resolution action: '{$parentAction}'. Must be 'create_new', 'link_existing', 'no_parent', or 'ignore'.");
                }

                if ($parentAction === 'link_existing') {
                    if (empty($parentTargetIdentityId) || $parentTargetIdentityId <= 0) {
                        throw new InvalidArgumentException("A valid parent_target_identity_id is required when parentAction is 'link_existing'.");
                    }
                    $parentCheck = $this->identityRepo->getIdentityById($parentTargetIdentityId);
                    if (!$parentCheck) {
                        throw new InvalidArgumentException("Target parent identity #{$parentTargetIdentityId} does not exist.");
                    }
                    if (($parentCheck['identity_type'] ?? '') !== 'parent') {
                        throw new InvalidArgumentException("Target parent identity #{$parentTargetIdentityId} is of type '{$parentCheck['identity_type']}', expected 'parent'.");
                    }
                }

                $updateFields['parent_resolution_status'] = 'resolved_' . $parentAction;
                $updateFields['parent_resolution_action'] = $parentAction;
                $updateFields['parent_resolution_target_identity_id'] = $parentTargetIdentityId;
                $updateFields['parent_resolution_relationship_type'] = sanitize_text_field($parentRelationshipType ?: 'parent');
                if ($parentNotes !== null) {
                    $updateFields['parent_resolution_notes'] = sanitize_text_field($parentNotes);
                }
            }

            $res = $this->wpdb->update($itemsTable, $updateFields, ['id' => $itemId]);
            if ($res === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Failed to update resolution: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
            }

            RuntimeEngine::commit();

            $updated = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$itemsTable} WHERE id = %d LIMIT 1", $itemId), ARRAY_A);
            return $updated ?: [];
        } catch (\Throwable $e) {
            RuntimeEngine::rollback();
            throw $e;
        }
    }

    /**
     * Atomically commit import for a batch after all conflicts have been explicitly resolved.
     * Uses RuntimeEngine transaction coordination, locks batch and item records in batch-first order,
     * revalidates targets at commit, reuses authoritative rows for identical duplicates,
     * and ensures idempotency through replay without mutations.
     */
    public function commitImport(int $batchId, int $adminUserId): array {
        $batchesTable = $this->identityRepo->getBatchesTable();
        $itemsTable = $this->identityRepo->getItemsTable();

        // Coordinate Transaction via RuntimeEngine
        RuntimeEngine::beginTransaction();

        try {
            // 1. Lock batch record FOR UPDATE first
            $batch = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$batchesTable} WHERE id = %d FOR UPDATE",
                $batchId
            ), ARRAY_A);

            if (!$batch) {
                throw new RuntimeException("Import batch #{$batchId} not found.");
            }

            if ($batch['status'] === 'committed') {
                RuntimeEngine::commit();
                return [
                    'success'             => true,
                    'batch_id'            => $batchId,
                    'batch_uid'           => $batch['batch_uid'],
                    'status'              => 'committed',
                    'imported_count'      => (int)$batch['imported_count'],
                    'created_student_ids' => [],
                    'created_parent_ids'  => [],
                    'linked_student_ids'  => [],
                    'replayed'            => true,
                ];
            }

            // 2. Lock all items in batch FOR UPDATE
            $items = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$itemsTable} WHERE batch_id = %d ORDER BY row_index ASC FOR UPDATE",
                $batchId
            ), ARRAY_A);

            // 3. Recheck for ANY unresolved conflicts (student or parent) AFTER acquiring locks!
            $unresolved = [];
            foreach ($items as $itm) {
                $isStudentConflict = ($itm['match_classification'] === 'conflict' && $itm['resolution_status'] === 'pending');
                $isParentConflict = ($itm['parent_match_classification'] === 'conflict' && $itm['parent_resolution_status'] === 'pending');
                if ($isStudentConflict || $isParentConflict) {
                    $unresolved[] = [
                        'id'                     => (int)$itm['id'],
                        'row_index'              => (int)$itm['row_index'],
                        'external_lead_id'       => $itm['external_lead_id'],
                        'student_name'           => $itm['student_name'],
                        'student_phone'          => $itm['student_phone'],
                        'parent_name'            => $itm['parent_name'],
                        'parent_phone'           => $itm['parent_phone'],
                        'conflict_reason'        => $itm['conflict_reason'],
                        'parent_conflict_reason' => $itm['parent_conflict_reason'],
                    ];
                }
            }

            if (!empty($unresolved)) {
                throw new ConflictResolutionRequiredException(
                    "Cannot commit import: " . count($unresolved) . " ambiguous conflict(s) require explicit resolution before importing.",
                    $unresolved,
                    409
                );
            }

            // 4. Recheck target existence and valid identity types for all items with link_existing or confirmed_match
            foreach ($items as $itm) {
                if (in_array($itm['match_classification'], ['ignored_blank', 'ignored_sample'], true) || ($itm['resolution_action'] ?? '') === 'ignore') {
                    continue;
                }

                $sTargetId = (int)($itm['resolution_target_identity_id'] ?? 0);
                if ($sTargetId > 0 && in_array($itm['resolution_action'] ?? $itm['match_classification'], ['link_existing', 'confirmed_match'], true)) {
                    $sCheck = $this->identityRepo->getIdentityById($sTargetId);
                    if (!$sCheck) {
                        throw new RuntimeException("Target student identity #{$sTargetId} for row {$itm['row_index']} no longer exists or was deleted.");
                    }
                    if ($sCheck['identity_type'] !== 'student') {
                        throw new RuntimeException("Target identity #{$sTargetId} for row {$itm['row_index']} is of type '{$sCheck['identity_type']}', expected 'student'.");
                    }
                }

                $pTargetId = (int)($itm['parent_resolution_target_identity_id'] ?? 0);
                if ($pTargetId > 0 && in_array($itm['parent_resolution_action'] ?? $itm['parent_match_classification'], ['link_existing', 'confirmed_match'], true)) {
                    $pCheck = $this->identityRepo->getIdentityById($pTargetId);
                    if (!$pCheck) {
                        throw new RuntimeException("Target parent identity #{$pTargetId} for row {$itm['row_index']} no longer exists or was deleted.");
                    }
                    if (($pCheck['identity_type'] ?? '') !== 'parent') {
                        throw new RuntimeException("Target parent identity #{$pTargetId} for row {$itm['row_index']} is of type '{$pCheck['identity_type']}', expected 'parent'.");
                    }
                }
            }

            $now = current_time('mysql');
            $importedCount = 0;
            $createdStudentIds = [];
            $createdParentIds = [];
            $linkedStudentIds = [];

            // Map of processed authoritative rows by row_index:
            // row_index => ['item_id' => int, 'student_identity_id' => int, 'parent_identity_id' => ?int, 'parent_decision' => string]
            $processedAuthoritativeRows = [];

            foreach ($items as $item) {
                $classification = $item['match_classification'];
                $resolutionAction = $item['resolution_action'] ?? '';
                $parentResolutionAction = $item['parent_resolution_action'] ?? '';
                $rawData = json_decode((string)$item['raw_data_json'], true) ?: [];
                $rowIndex = (int)$item['row_index'];

                // Skip ignored rows
                if (in_array($classification, ['ignored_blank', 'ignored_sample'], true) || $resolutionAction === 'ignore') {
                    $uRes = $this->wpdb->update($itemsTable, [
                        'resolution_status' => 'ignored',
                        'updated_at'        => $now,
                    ], ['id' => $item['id']]);
                    if ($uRes === false || !empty($this->wpdb->last_error)) {
                        throw new RuntimeException("Failed to update ignored item: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                    }
                    continue;
                }

                $authSourceRowIndex = (int)($item['authoritative_source_row_index'] ?? 0);

                // REQUIREMENT 4: Check if this is an identical duplicate row referencing an earlier authoritative source row
                if ($classification === 'duplicate' && $authSourceRowIndex > 0 && isset($processedAuthoritativeRows[$authSourceRowIndex])) {
                    $authSource = $processedAuthoritativeRows[$authSourceRowIndex];
                    $studentIdentityId = $authSource['student_identity_id'];
                    $parentIdentityId = $authSource['parent_identity_id'];

                    // Do NOT run identity or relationship creation again!
                    // Just update item record with authoritative references and imported status
                    $this->wpdb->update($itemsTable, [
                        'resolution_status'          => 'imported',
                        'created_identity_id'        => $studentIdentityId,
                        'created_parent_identity_id' => $parentIdentityId,
                        'authoritative_item_id'      => $authSource['item_id'],
                        'updated_at'                 => $now,
                    ], ['id' => $item['id']]);

                    // Register this row index as well so chained duplicates also resolve
                    $processedAuthoritativeRows[$rowIndex] = $authSource;
                    continue;
                }

                $studentIdentityId = null;
                $parentIdentityId = null;

                // Academic & CRM metadata (NEVER granting entitlements or marking payments verified)
                $metadata = [
                    'class'             => $rawData['class'] ?? '',
                    'exam'              => $rawData['exam'] ?? '',
                    'lead_source'       => $rawData['lead_source'] ?? '',
                    'lead_state'        => $rawData['lead_state'] ?? '',
                    'notes'             => $rawData['notes'] ?? '',
                    'crm_payment_notes' => $rawData['payment_notes'] ?? [],
                    'crm_access_notes'  => $rawData['access_notes'] ?? [],
                    'import_provenance' => [
                        'batch_id'    => $batchId,
                        'batch_uid'   => $batch['batch_uid'],
                        'row_index'   => (int)$item['row_index'],
                        'imported_at' => $now,
                    ],
                ];

                // STUDENT MUTATION
                // Case A: New Lead OR Explicitly Resolved as Create New
                if ($classification === 'new_lead' || $resolutionAction === 'create_new') {
                    $studentData = [
                        'identity_type'   => 'student',
                        'status'          => 'lead',
                        'first_name'      => $this->extractFirstName((string)($rawData['student_name'] ?? '')),
                        'last_name'       => $this->extractLastName((string)($rawData['student_name'] ?? '')),
                        'display_name'    => (string)($rawData['student_name'] ?? ''),
                        'email'           => $rawData['student_email'] ?? null,
                        'phone'           => $rawData['student_phone'] ?? null,
                        'lead_id'         => $rawData['lead_id'] ?? null,
                        'source'          => 'crm_import',
                        'metadata'        => $metadata,
                    ];

                    $createdStudent = $this->identityRepo->createIdentity($studentData);
                    $studentIdentityId = (int)$createdStudent['id'];
                    $createdStudentIds[] = $studentIdentityId;
                    $importedCount++;
                }
                // Case B: Confirmed Match OR Duplicate
                elseif ($classification === 'confirmed_match' || $classification === 'duplicate') {
                    $targetIdentityId = (int)($item['resolution_target_identity_id'] ?? 0);
                    $targetUserId = (int)($item['resolution_target_user_id'] ?? 0);

                    // Revalidate target or commit confirmed WP-account match even when account has no identity yet
                    if ($targetIdentityId <= 0 && $targetUserId > 0) {
                        $ensured = $this->identityRepo->ensureIdentityForWpUser($targetUserId);
                        $targetIdentityId = (int)$ensured['id'];
                    }

                    if ($targetIdentityId <= 0 && !empty($rawData['lead_id'])) {
                        $existingLead = $this->identityRepo->getIdentityByLeadId((string)$rawData['lead_id']);
                        if ($existingLead) {
                            $targetIdentityId = (int)$existingLead['id'];
                        }
                    }

                    if ($targetIdentityId <= 0 && !empty($rawData['student_email'])) {
                        $matches = $this->identityRepo->findIdentitiesByEmail((string)$rawData['student_email']);
                        if (!empty($matches)) {
                            $targetIdentityId = (int)$matches[0]['id'];
                        }
                    }

                    if ($targetIdentityId > 0) {
                        $existing = $this->identityRepo->getIdentityById($targetIdentityId);
                        if (!$existing) {
                            throw new RuntimeException("Target identity #{$targetIdentityId} no longer exists.");
                        }

                        $studentIdentityId = $targetIdentityId;
                        $this->identityRepo->updateIdentity($studentIdentityId, [
                            'metadata' => $metadata,
                        ]);
                        $linkedStudentIds[] = $studentIdentityId;
                        $importedCount++;
                    }
                }
                // Case C: Explicitly Resolved to Link Existing Student
                elseif ($resolutionAction === 'link_existing') {
                    $targetIdentityId = (int)($item['resolution_target_identity_id'] ?? 0);
                    if ($targetIdentityId <= 0 && !empty($item['resolution_target_user_id'])) {
                        $ensured = $this->identityRepo->ensureIdentityForWpUser((int)$item['resolution_target_user_id']);
                        $targetIdentityId = (int)$ensured['id'];
                    }

                    if ($targetIdentityId > 0) {
                        $targetIdentity = $this->identityRepo->getIdentityById($targetIdentityId);
                        if (!$targetIdentity) {
                            throw new RuntimeException("Target student identity #{$targetIdentityId} no longer exists.");
                        }

                        $studentIdentityId = $targetIdentityId;
                        $updateData = ['metadata' => $metadata];
                        if (!empty($rawData['lead_id'])) {
                            $updateData['lead_id'] = $rawData['lead_id'];
                        }
                        $this->identityRepo->updateIdentity($studentIdentityId, $updateData);
                        $linkedStudentIds[] = $studentIdentityId;
                        $importedCount++;
                    }
                }

                // PARENT MUTATION
                // Policy: Never reuse a parent solely by phone, name, or student's first relationship!
                if ($studentIdentityId > 0) {
                    $hasParentInfo = !empty($rawData['parent_name']) || !empty($rawData['parent_phone']);

                    if ($hasParentInfo) {
                        // 1. Explicit link to existing parent
                        if ($parentResolutionAction === 'link_existing' && !empty($item['parent_resolution_target_identity_id'])) {
                            $pId = (int)$item['parent_resolution_target_identity_id'];
                            $parentCheck = $this->identityRepo->getIdentityById($pId);
                            if (!$parentCheck || ($parentCheck['identity_type'] ?? '') !== 'parent') {
                                throw new RuntimeException("Target parent identity #{$pId} does not exist or is not a parent.");
                            }
                            $parentIdentityId = $pId;
                            $relType = $item['parent_resolution_relationship_type'] ?: 'parent';
                            $this->identityRepo->createRelationship($parentIdentityId, $studentIdentityId, $relType);
                        }
                        // 2. Confirmed match (established relationship already verified)
                        elseif ($item['parent_match_classification'] === 'confirmed_match' && !empty($item['parent_resolution_target_identity_id'])) {
                            $parentIdentityId = (int)$item['parent_resolution_target_identity_id'];
                            $relType = $item['parent_resolution_relationship_type'] ?: 'parent';
                            $this->identityRepo->createRelationship($parentIdentityId, $studentIdentityId, $relType);
                        }
                        // 3. Create distinct new parent identity
                        elseif (
                            $parentResolutionAction === 'create_new' ||
                            ($item['parent_match_classification'] === 'new_parent' && $parentResolutionAction !== 'no_parent' && $parentResolutionAction !== 'ignore')
                        ) {
                            $parentData = [
                                'identity_type'   => 'parent',
                                'status'          => 'active',
                                'first_name'      => $this->extractFirstName((string)($rawData['parent_name'] ?? '')),
                                'last_name'       => $this->extractLastName((string)($rawData['parent_name'] ?? '')),
                                'display_name'    => (string)($rawData['parent_name'] ?? 'Parent of ' . ($rawData['student_name'] ?? '')),
                                'phone'           => $rawData['parent_phone'] ?? null,
                                'source'          => 'crm_import',
                                'metadata'        => [
                                    'student_lead_id'   => $rawData['lead_id'] ?? null,
                                    'import_provenance' => [
                                        'batch_id'  => $batchId,
                                        'row_index' => (int)$item['row_index'],
                                    ],
                                ],
                            ];
                            $createdParent = $this->identityRepo->createIdentity($parentData);
                            $parentIdentityId = (int)$createdParent['id'];
                            $createdParentIds[] = $parentIdentityId;

                            $relType = $item['parent_resolution_relationship_type'] ?: 'parent';
                            $this->identityRepo->createRelationship($parentIdentityId, $studentIdentityId, $relType);
                        }
                        // If parentAction is 'no_parent' or 'ignore', no parent is created or linked.
                    }
                }

                // Record authoritative row result for any identical duplicates in this batch
                $processedAuthoritativeRows[$rowIndex] = [
                    'item_id'             => (int)$item['id'],
                    'student_identity_id' => $studentIdentityId,
                    'parent_identity_id'  => $parentIdentityId,
                    'parent_decision'     => $parentResolutionAction ?: $item['parent_match_classification'],
                ];

                // Update item status in batch
                $itemUpdateRes = $this->wpdb->update($itemsTable, [
                    'resolution_status'          => 'imported',
                    'created_identity_id'        => $studentIdentityId,
                    'created_parent_identity_id' => $parentIdentityId,
                    'updated_at'                 => $now,
                ], ['id' => $item['id']]);

                if ($itemUpdateRes === false || !empty($this->wpdb->last_error)) {
                    throw new RuntimeException("Failed to update item status: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
                }
            }

            // Mark batch committed
            $batchUpdateRes = $this->wpdb->update($batchesTable, [
                'status'         => 'committed',
                'imported_count' => $importedCount,
                'updated_at'     => current_time('mysql'),
            ], ['id' => $batchId]);

            if ($batchUpdateRes === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Failed to update batch status: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
            }

            RuntimeEngine::commit();
        } catch (\Throwable $e) {
            RuntimeEngine::rollback();
            throw $e;
        }

        return [
            'success'             => true,
            'batch_id'            => $batchId,
            'batch_uid'           => $batch['batch_uid'],
            'status'              => 'committed',
            'imported_count'      => $importedCount,
            'created_student_ids' => $createdStudentIds,
            'created_parent_ids'  => $createdParentIds,
            'linked_student_ids'  => $linkedStudentIds,
        ];
    }

    /**
     * Get batch details by ID.
     */
    public function getBatch(int $batchId): ?array {
        $batchesTable = $this->identityRepo->getBatchesTable();
        $itemsTable = $this->identityRepo->getItemsTable();

        $batch = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$batchesTable} WHERE id = %d LIMIT 1", $batchId), ARRAY_A);
        if (!$batch) {
            return null;
        }

        $items = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$itemsTable} WHERE batch_id = %d ORDER BY row_index ASC",
            $batchId
        ), ARRAY_A);

        $batch['items'] = array_map(function($i) {
            $i['candidates'] = !empty($i['conflict_candidates_json']) ? json_decode($i['conflict_candidates_json'], true) : [];
            $i['parent_candidates'] = !empty($i['parent_conflict_candidates_json']) ? json_decode($i['parent_conflict_candidates_json'], true) : [];
            return $i;
        }, $items ?: []);

        return $batch;
    }

    /**
     * List import batches.
     */
    public function listBatches(int $limit = 20, int $offset = 0): array {
        $batchesTable = $this->identityRepo->getBatchesTable();
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$batchesTable} ORDER BY id DESC LIMIT %d OFFSET %d",
            $limit,
            $offset
        ), ARRAY_A);
        return $rows ?: [];
    }

    protected function extractFirstName(string $name): string {
        $parts = explode(' ', trim($name));
        return $parts[0] ?? '';
    }

    protected function extractLastName(string $name): string {
        $parts = explode(' ', trim($name));
        if (count($parts) > 1) {
            array_shift($parts);
            return implode(' ', $parts);
        }
        return '';
    }
}
