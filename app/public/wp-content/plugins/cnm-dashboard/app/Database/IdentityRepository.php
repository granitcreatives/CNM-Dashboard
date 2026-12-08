<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Database;

use wpdb;
use InvalidArgumentException;
use RuntimeException;
use CNM\Dashboard\Services\RuntimeEngine;

/**
 * Repository managing CNM Unified Identities, Parent-Student Relationships,
 * and CRM Identity Mappings.
 */
class IdentityRepository {
    protected wpdb $wpdb;

    public function __construct(?wpdb $wpdb = null) {
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    public function getIdentitiesTable(): string {
        return $this->wpdb->prefix . 'cnm_identities';
    }

    public function getRelationshipsTable(): string {
        return $this->wpdb->prefix . 'cnm_identity_relationships';
    }

    public function getBatchesTable(): string {
        return $this->wpdb->prefix . 'cnm_identity_import_batches';
    }

    public function getItemsTable(): string {
        return $this->wpdb->prefix . 'cnm_identity_import_items';
    }

    /**
     * Generate a collision-resistant permanent Unified ID.
     * Generates independent unique IDs without lossy Lead ID truncation.
     */
    public function generateCollisionResistantUnifiedId(string $identityType = 'student', ?int $wpUserId = null): string {
        $prefix = ($identityType === 'parent') ? 'CNM-PAR-' : 'CNM-STD-';
        if ($wpUserId !== null && $wpUserId > 0) {
            return $prefix . str_pad((string)$wpUserId, 4, '0', STR_PAD_LEFT);
        }

        $leadPrefix = ($identityType === 'parent') ? 'CNM-PAR-' : 'CNM-UID-';
        try {
            $bytes = random_bytes(6);
        } catch (\Throwable $e) {
            $bytes = openssl_random_pseudo_bytes(6) ?: substr(md5(uniqid((string) random_int(100000, 999999), true)), 0, 6);
        }

        return $leadPrefix . strtoupper(bin2hex($bytes));
    }

    /**
     * Create an identity with permanent Unified ID.
     */
    public function createIdentity(array $data): array {
        $table = $this->getIdentitiesTable();
        $now = current_time('mysql');

        $identityType = in_array($data['identity_type'] ?? '', ['student', 'parent', 'lead', 'staff'], true)
            ? $data['identity_type']
            : 'student';

        $status = in_array($data['status'] ?? '', ['lead', 'active', 'enrolled', 'archived'], true)
            ? $data['status']
            : ($identityType === 'parent' ? 'active' : 'lead');

        $wpUserId = !empty($data['wp_user_id']) ? (int)$data['wp_user_id'] : null;

        // Permanent Unified ID format
        $unifiedId = !empty($data['unified_id']) ? sanitize_text_field((string)$data['unified_id']) : null;
        if (empty($unifiedId)) {
            $unifiedId = $this->generateCollisionResistantUnifiedId($identityType, $wpUserId);
        }

        // Normalize phone number (digits only for matching, stripped of spaces and dashes)
        $phone = !empty($data['phone']) ? $this->normalizePhone((string)$data['phone']) : null;
        $secondaryPhone = !empty($data['secondary_phone']) ? $this->normalizePhone((string)$data['secondary_phone']) : null;

        $email = !empty($data['email']) ? sanitize_email((string)$data['email']) : null;
        if ($email === '') {
            $email = null;
        }

        $metadata = isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : [];
        if (isset($data['metadata_json']) && is_string($data['metadata_json'])) {
            $decoded = json_decode($data['metadata_json'], true);
            if (is_array($decoded)) {
                $metadata = array_merge($metadata, $decoded);
            }
        }

        $insertData = [
            'unified_id'      => $unifiedId,
            'wp_user_id'      => $wpUserId,
            'identity_type'   => $identityType,
            'status'          => $status,
            'first_name'      => sanitize_text_field((string)($data['first_name'] ?? '')),
            'last_name'       => sanitize_text_field((string)($data['last_name'] ?? '')),
            'display_name'    => sanitize_text_field((string)($data['display_name'] ?? trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')))),
            'email'           => $email,
            'phone'           => $phone,
            'secondary_phone' => $secondaryPhone,
            'lead_id'         => !empty($data['lead_id']) ? sanitize_text_field((string)$data['lead_id']) : null,
            'source'          => sanitize_text_field((string)($data['source'] ?? 'crm_import')),
            'metadata_json'   => !empty($metadata) ? wp_json_encode($metadata) : null,
            'created_at'      => $now,
            'updated_at'      => $now,
        ];

        $inserted = $this->wpdb->insert($table, $insertData);
        if ($inserted === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to insert identity: " . ($this->wpdb->last_error ?: 'Unknown database error'));
        }

        $id = (int) $this->wpdb->insert_id;
        $row = $this->getIdentityById($id);
        return $row ?: $insertData;
    }

    /**
     * Get identity by primary ID with linked relationships.
     */
    public function getIdentityById(int $id): ?array {
        $table = $this->getIdentitiesTable();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id), ARRAY_A);
        if (!$row) {
            return null;
        }

        return $this->formatIdentityRow($row);
    }

    /**
     * Get identity by permanent Unified ID.
     */
    public function getIdentityByUnifiedId(string $unifiedId): ?array {
        $table = $this->getIdentitiesTable();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE unified_id = %s LIMIT 1", $unifiedId), ARRAY_A);
        return $row ? $this->formatIdentityRow($row) : null;
    }

    /**
     * Get identity linked to WordPress user ID.
     */
    public function getIdentityByWpUserId(int $wpUserId): ?array {
        $table = $this->getIdentitiesTable();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE wp_user_id = %d LIMIT 1", $wpUserId), ARRAY_A);
        return $row ? $this->formatIdentityRow($row) : null;
    }

    /**
     * Get identity by CRM Lead ID (e.g. CNM-0001).
     */
    public function getIdentityByLeadId(string $leadId): ?array {
        $table = $this->getIdentitiesTable();
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM {$table} WHERE lead_id = %s LIMIT 1", $leadId), ARRAY_A);
        return $row ? $this->formatIdentityRow($row) : null;
    }

    /**
     * Find identities by email.
     */
    public function findIdentitiesByEmail(string $email): array {
        $email = sanitize_email($email);
        if (empty($email)) {
            return [];
        }
        $table = $this->getIdentitiesTable();
        $rows = $this->wpdb->get_results($this->wpdb->prepare("SELECT * FROM {$table} WHERE email = %s ORDER BY id ASC", $email), ARRAY_A);
        return array_map([$this, 'formatIdentityRow'], $rows ?: []);
    }

    /**
     * Find identities by phone (normalized).
     */
    public function findIdentitiesByPhone(string $phone): array {
        $norm = $this->normalizePhone($phone);
        if (empty($norm)) {
            return [];
        }
        $table = $this->getIdentitiesTable();
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$table} WHERE phone = %s OR secondary_phone = %s ORDER BY id ASC",
            $norm,
            $norm
        ), ARRAY_A);
        return array_map([$this, 'formatIdentityRow'], $rows ?: []);
    }

    /**
     * Search identities by query string across unified ID, name, email, phone, lead ID, or WP User ID.
     */
    public function searchIdentities(string $query, array $filters = [], int $limit = 50, int $offset = 0): array {
        $table = $this->getIdentitiesTable();
        $where = ["1=1"];
        $params = [];

        $query = trim($query);
        if ($query !== '') {
            $like = '%' . $this->wpdb->esc_like($query) . '%';
            $numMatch = is_numeric($query) ? (int)$query : -1;
            $normPhone = $this->normalizePhone($query);

            $searchClauses = [
                "unified_id LIKE %s",
                "display_name LIKE %s",
                "email LIKE %s",
                "lead_id LIKE %s",
            ];
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;

            if ($normPhone !== '') {
                $searchClauses[] = "phone LIKE %s";
                $params[] = '%' . $this->wpdb->esc_like($normPhone) . '%';
            }
            if ($numMatch > 0) {
                $searchClauses[] = "wp_user_id = %d";
                $params[] = $numMatch;
            }

            $where[] = '(' . implode(' OR ', $searchClauses) . ')';
        }

        if (!empty($filters['identity_type'])) {
            $where[] = "identity_type = %s";
            $params[] = sanitize_text_field((string)$filters['identity_type']);
        }
        if (!empty($filters['status'])) {
            $where[] = "status = %s";
            $params[] = sanitize_text_field((string)$filters['status']);
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT * FROM {$table} WHERE {$whereSql} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        return array_map([$this, 'formatIdentityRow'], $rows ?: []);
    }

    /**
     * Link an existing identity to a WordPress User ID safely without altering WP user history.
     * Enforces:
     * - Rejection of already-linked identity reassignment
     * - Validation of identity/account types
     * - Rejection of duplicate account mappings
     * - Preservation of existing Unified IDs
     */
    public function linkWpUser(int $identityId, int $wpUserId): bool {
        if ($identityId <= 0 || $wpUserId <= 0) {
            throw new InvalidArgumentException("Invalid identity or user ID.");
        }

        // Validate target WordPress user exists
        $wpUser = get_userdata($wpUserId);
        if (!$wpUser) {
            throw new InvalidArgumentException("WordPress user #{$wpUserId} does not exist.");
        }
        $roles = (array) $wpUser->roles;

        // Coordinate inside transaction with identity locking
        $ownsTx = false;
        if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
            RuntimeEngine::beginTransaction();
            $ownsTx = true;
        }
        try {
            $table = $this->getIdentitiesTable();

            // Lock and re-read the identity row
            $identity = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $identityId),
                ARRAY_A
            );
            if (!$identity) {
                throw new InvalidArgumentException("Identity #{$identityId} not found.");
            }

            // Role / account type validation
            if ($identity['identity_type'] === 'parent') {
                if (in_array('student', $roles, true) && !in_array('parent', $roles, true) && !in_array('administrator', $roles, true)) {
                    throw new InvalidArgumentException("Account type mismatch: Cannot link parent identity to student user account #{$wpUserId}.");
                }
            } elseif ($identity['identity_type'] === 'student') {
                if (in_array('parent', $roles, true) && !in_array('student', $roles, true) && !in_array('subscriber', $roles, true) && !in_array('administrator', $roles, true)) {
                    throw new InvalidArgumentException("Account type mismatch: Cannot link student identity to parent user account #{$wpUserId}.");
                }
            }

            // 1. Reject reassignment of already-linked identity
            if (!empty($identity['wp_user_id'])) {
                if ((int)$identity['wp_user_id'] === $wpUserId) {
                    if ($ownsTx) {
                        RuntimeEngine::commit();
                    }
                    return true; // Idempotent success
                }
                throw new RuntimeException("Identity #{$identityId} is already linked to WordPress user #{$identity['wp_user_id']} and cannot be reassigned.");
            }

            // 2. Reject duplicate account mappings (WP user already linked to another identity)
            $existingForUser = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT id, unified_id FROM {$table} WHERE wp_user_id = %d FOR UPDATE", $wpUserId),
                ARRAY_A
            );
            if ($existingForUser && (int)$existingForUser['id'] !== $identityId) {
                throw new RuntimeException("WordPress user #{$wpUserId} is already linked to identity #{$existingForUser['id']} ({$existingForUser['unified_id']}). Duplicate account mappings are prohibited.");
            }

            // 3. Conditional update: only succeeds if wp_user_id IS NULL or already equals wpUserId
            $now = current_time('mysql');
            $updated = $this->wpdb->query(
                $this->wpdb->prepare(
                    "UPDATE {$table} SET wp_user_id = %d, status = 'active', updated_at = %s WHERE id = %d AND (wp_user_id IS NULL OR wp_user_id = %d)",
                    $wpUserId, $now, $identityId, $wpUserId
                )
            );

            if ($updated === false || !empty($this->wpdb->last_error)) {
                throw new RuntimeException("Failed to link WordPress user: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
            }

            if ($updated === 0) {
                $current = $this->wpdb->get_row(
                    $this->wpdb->prepare("SELECT wp_user_id FROM {$table} WHERE id = %d", $identityId),
                    ARRAY_A
                );
                if (!empty($current['wp_user_id']) && (int)$current['wp_user_id'] === $wpUserId) {
                    if ($ownsTx) {
                        RuntimeEngine::commit();
                    }
                    return true;
                }
                throw new RuntimeException("Identity #{$identityId} is already linked to WordPress user #{$current['wp_user_id']} and cannot be reassigned.");
            }

            if ($ownsTx) {
                RuntimeEngine::commit();
            }
            return true;
        } catch (\Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollback();
            }
            throw $e;
        }
    }

    /**
     * Update an identity's CRM metadata without granting LMS entitlements.
     * Unified ID and wp_user_id are strictly immutable through this method.
     */
    public function updateIdentity(int $identityId, array $data): bool {
        $table = $this->getIdentitiesTable();
        $now = current_time('mysql');

        $update = ['updated_at' => $now];

        if (isset($data['first_name'])) {
            $update['first_name'] = sanitize_text_field((string)$data['first_name']);
        }
        if (isset($data['last_name'])) {
            $update['last_name'] = sanitize_text_field((string)$data['last_name']);
        }
        if (isset($data['display_name'])) {
            $update['display_name'] = sanitize_text_field((string)$data['display_name']);
        }
        if (isset($data['email'])) {
            $update['email'] = sanitize_email((string)$data['email']);
        }
        if (isset($data['phone'])) {
            $update['phone'] = $this->normalizePhone((string)$data['phone']);
        }
        if (isset($data['lead_id'])) {
            $update['lead_id'] = sanitize_text_field((string)$data['lead_id']);
        }
        if (isset($data['status'])) {
            $update['status'] = sanitize_text_field((string)$data['status']);
        }
        if (isset($data['metadata'])) {
            $existing = $this->getIdentityById($identityId);
            $currMeta = $existing['metadata'] ?? [];
            $merged = array_merge($currMeta, (array)$data['metadata']);
            $update['metadata_json'] = wp_json_encode($merged);
        }

        $res = $this->wpdb->update($table, $update, ['id' => $identityId]);
        if ($res === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to update identity: " . ($this->wpdb->last_error ?: 'Unknown DB error'));
        }

        return true;
    }

    /**
     * Create an explicit parent-student relationship.
     */
    public function createRelationship(
        int $parentIdentityId,
        int $studentIdentityId,
        string $relationshipType = 'parent',
        array $metadata = []
    ): array {
        if ($parentIdentityId <= 0 || $studentIdentityId <= 0) {
            throw new InvalidArgumentException("Parent and student identity IDs are required.");
        }

        $table = $this->getRelationshipsTable();
        $now = current_time('mysql');

        // Check if already exists
        $existing = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$table} WHERE parent_identity_id = %d AND student_identity_id = %d LIMIT 1",
            $parentIdentityId,
            $studentIdentityId
        ), ARRAY_A);

        if ($existing) {
            return $existing;
        }

        $insertData = [
            'parent_identity_id'  => $parentIdentityId,
            'student_identity_id' => $studentIdentityId,
            'relationship_type'   => sanitize_text_field($relationshipType),
            'status'              => 'active',
            'source'              => 'crm_import',
            'metadata_json'       => !empty($metadata) ? wp_json_encode($metadata) : null,
            'created_at'          => $now,
            'updated_at'          => $now,
        ];

        $inserted = $this->wpdb->insert($table, $insertData);
        if ($inserted === false || !empty($this->wpdb->last_error)) {
            throw new RuntimeException("Failed to create relationship: " . ($this->wpdb->last_error ?: 'Unknown error'));
        }

        $insertData['id'] = (int) $this->wpdb->insert_id;
        return $insertData;
    }

    /**
     * Get parent relationships for a student.
     */
    public function getRelationshipsForStudent(int $studentIdentityId): array {
        $tableRel = $this->getRelationshipsTable();
        $tableId = $this->getIdentitiesTable();

        $sql = "SELECT r.*, p.unified_id as parent_unified_id, p.display_name as parent_name, p.phone as parent_phone, p.email as parent_email
                FROM {$tableRel} r
                JOIN {$tableId} p ON r.parent_identity_id = p.id
                WHERE r.student_identity_id = %d AND r.status = 'active'";

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $studentIdentityId), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Get student relationships for a parent.
     */
    public function getRelationshipsForParent(int $parentIdentityId): array {
        $tableRel = $this->getRelationshipsTable();
        $tableId = $this->getIdentitiesTable();

        $sql = "SELECT r.*, s.unified_id as student_unified_id, s.display_name as student_name, s.phone as student_phone, s.email as student_email, s.wp_user_id
                FROM {$tableRel} r
                JOIN {$tableId} s ON r.student_identity_id = s.id
                WHERE r.parent_identity_id = %d AND r.status = 'active'";

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $parentIdentityId), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Ensure identity exists for an existing WordPress user (idempotent).
     */
    public function ensureIdentityForWpUser(int $wpUserId): array {
        $existing = $this->getIdentityByWpUserId($wpUserId);
        if ($existing) {
            return $existing;
        }

        $user = get_userdata($wpUserId);
        if (!$user) {
            throw new InvalidArgumentException("WordPress user #{$wpUserId} does not exist.");
        }

        $roles = (array) $user->roles;
        $identityType = in_array('cnm_parent', $roles, true) ? 'parent' : 'student';

        $data = [
            'wp_user_id'    => $wpUserId,
            'identity_type' => $identityType,
            'status'        => 'active',
            'first_name'    => $user->first_name ?: '',
            'last_name'     => $user->last_name ?: '',
            'display_name'  => $user->display_name ?: $user->user_login,
            'email'         => $user->user_email,
            'phone'         => get_user_meta($wpUserId, 'phone', true) ?: get_user_meta($wpUserId, 'billing_phone', true) ?: null,
            'source'        => 'wp_user_link',
            'metadata'      => [
                'registered_at' => $user->user_registered,
                'roles'         => $roles,
            ],
        ];

        return $this->createIdentity($data);
    }

    /**
     * Synchronize identity on verified admission.
     * Enforces:
     * - Preserves existing student identity and Unified ID if already linked.
     * - Locks the student's identity before updating enrollment metadata using RuntimeEngine.
     * - Preserves every distinct order, deduplicating by authoritative order identity.
     * - Retains action_required status while unresolved actions exist.
     * - Excludes archived/merged leads from active candidate matching.
     * - Never merges automatically using phone or name alone. Phone-only matches require explicit admin resolution.
     * - Records verified payment & program enrollment in CRM metadata without overwriting commerce/entitlements.
     */
    public function syncIdentityOnAdmission(int $wpUserId, array $admissionContext): array {
        if ($wpUserId <= 0) {
            throw new InvalidArgumentException("WordPress user ID must be positive.");
        }

        $now = current_time('mysql');
        $orderId = (int)($admissionContext['order_id'] ?? 0);
        $orderNumber = (string)($admissionContext['order_number'] ?? '');
        $productCode = (string)($admissionContext['product_code'] ?? '');

        $enrollmentRecord = [
            'order_id'     => $orderId,
            'order_number' => $orderNumber,
            'product_code' => $productCode,
            'amount'       => (int)($admissionContext['amount'] ?? 0),
            'currency'     => (string)($admissionContext['currency'] ?? 'INR'),
            'payment_id'   => (string)($admissionContext['payment_id'] ?? ''),
            'starts_at'    => (string)($admissionContext['starts_at'] ?? ''),
            'expires_at'   => (string)($admissionContext['expires_at'] ?? ''),
            'admitted_at'  => (string)($admissionContext['admitted_at'] ?? $now),
        ];

        $ownsTx = false;
        if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
            RuntimeEngine::beginTransaction();
            $ownsTx = true;
        }

        try {
            $table = $this->getIdentitiesTable();

            // 1. Check if identity already exists for this WordPress student and lock it
            $existingRow = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT * FROM {$table} WHERE wp_user_id = %d FOR UPDATE", $wpUserId),
                ARRAY_A
            );

            if ($existingRow) {
                $existing = $this->formatIdentityRow($existingRow);
                $meta = $existing['metadata'] ?? [];
                $enrollments = $meta['enrollments'] ?? [];

                // Deduplicate by authoritative order identity (order_id or order_number)
                $alreadyRecorded = false;
                foreach ($enrollments as $e) {
                    $eOrderId = (int)($e['order_id'] ?? 0);
                    $eOrderNum = (string)($e['order_number'] ?? '');
                    if (($orderId > 0 && $eOrderId === $orderId) ||
                        (!empty($orderNumber) && $eOrderNum === $orderNumber)) {
                        $alreadyRecorded = true;
                        break;
                    }
                }
                if (!$alreadyRecorded) {
                    $enrollments[] = $enrollmentRecord;
                }

                $meta['enrollments'] = $enrollments;
                $meta['last_enrolled_at'] = $now;

                // Retain action_required status while unresolved actions exist!
                $hasUnresolvedActions = false;
                foreach ($meta['operational_actions'] ?? [] as $act) {
                    if (($act['status'] ?? '') === 'pending_resolution') {
                        $hasUnresolvedActions = true;
                        break;
                    }
                }

                if ($hasUnresolvedActions) {
                    $meta['crm_operational_status'] = 'action_required_ambiguous_lead';
                } else {
                    $meta['crm_operational_status'] = 'active_enrolled';
                }

                $res = $this->updateIdentity($existing['id'], [
                    'status'   => 'enrolled',
                    'metadata' => $meta,
                ]);
                if ($res === false) {
                    throw new RuntimeException("Failed to update identity #{$existing['id']} on admission.");
                }

                if ($ownsTx) {
                    RuntimeEngine::commit();
                }

                return [
                    'success'             => true,
                    'linkage_type'        => 'existing_student_preserved',
                    'identity_id'         => (int)$existing['id'],
                    'unified_id'          => $existing['unified_id'],
                    'wp_user_id'          => $wpUserId,
                    'status'              => 'enrolled',
                    'operational_actions' => $meta['operational_actions'] ?? [],
                ];
            }

            // 2. WP student is not yet linked to any identity. Look up candidate leads.
            $wpUser = get_userdata($wpUserId);
            if (!$wpUser) {
                throw new InvalidArgumentException("WordPress user #{$wpUserId} does not exist.");
            }

            $email = sanitize_email($wpUser->user_email);
            $phone = $this->normalizePhone(
                (string)(get_user_meta($wpUserId, 'cnm_mobile_number', true) ?:
                         get_user_meta($wpUserId, 'billing_phone', true) ?:
                         get_user_meta($wpUserId, 'phone', true) ?: '')
            );

            // Exclude archived/merged leads from active matching
            $candidates = [];
            if (!empty($email)) {
                $byEmail = $this->findIdentitiesByEmail($email);
                foreach ($byEmail as $c) {
                    if (empty($c['wp_user_id']) && $c['identity_type'] === 'student') {
                        if (!in_array($c['status'], ['archived', 'merged'], true) && empty($c['metadata']['merged_into_identity_id'])) {
                            $candidates[$c['id']] = $c;
                        }
                    }
                }
            }
            if (!empty($phone)) {
                $byPhone = $this->findIdentitiesByPhone($phone);
                foreach ($byPhone as $c) {
                    if (empty($c['wp_user_id']) && $c['identity_type'] === 'student') {
                        if (!in_array($c['status'], ['archived', 'merged'], true) && empty($c['metadata']['merged_into_identity_id'])) {
                            $candidates[$c['id']] = $c;
                        }
                    }
                }
            }

            $candidateList = array_values($candidates);

            // Case A: No candidates found. Create a new dedicated student identity.
            if (empty($candidateList)) {
                $newIdentity = $this->ensureIdentityForWpUser($wpUserId);
                $meta = $newIdentity['metadata'] ?? [];
                $meta['enrollments'] = [$enrollmentRecord];
                $meta['crm_operational_status'] = 'active_enrolled';
                $meta['last_enrolled_at'] = $now;

                $res = $this->updateIdentity($newIdentity['id'], [
                    'status'   => 'enrolled',
                    'metadata' => $meta,
                ]);
                if ($res === false) {
                    throw new RuntimeException("Failed to update new identity #{$newIdentity['id']}.");
                }

                if ($ownsTx) {
                    RuntimeEngine::commit();
                }

                return [
                    'success'             => true,
                    'linkage_type'        => 'new_student_created',
                    'identity_id'         => (int)$newIdentity['id'],
                    'unified_id'          => $newIdentity['unified_id'],
                    'wp_user_id'          => $wpUserId,
                    'status'              => 'enrolled',
                    'operational_actions' => [],
                ];
            }

            // Case B: Candidate leads found.
            // Never automatically link using phone/name alone.
            // A phone-only candidate or conflicting contact evidence must require explicit resolution.
            $isAmbiguous = false;
            $ambiguityReason = '';

            if (count($candidateList) > 1) {
                $isAmbiguous = true;
                $ambiguityReason = "Multiple candidate lead identities (" . count($candidateList) . ") matched contact details. Explicit admin resolution required.";
            } else {
                $cand = $candidateList[0];
                $candEmail = sanitize_email((string)($cand['email'] ?? ''));
                $candPhone = $this->normalizePhone((string)($cand['phone'] ?? ''));

                // Check 1: Phone-only candidate (matched via phone without matching verified email)
                $hasMatchingEmail = (!empty($email) && !empty($candEmail) && strtolower($email) === strtolower($candEmail));
                if (!$hasMatchingEmail) {
                    $isAmbiguous = true;
                    $ambiguityReason = "Candidate lead matched on phone/name alone without verified matching email. Policy strictly prohibits automatic linking using phone/name alone. Explicit admin resolution required.";
                }

                // Check 2: Conflicting contact evidence
                if (!empty($candEmail) && !empty($email) && strtolower($candEmail) !== strtolower($email)) {
                    $isAmbiguous = true;
                    $ambiguityReason = "Conflicting contact evidence: candidate email '{$candEmail}' does not match student email '{$email}'. Explicit admin resolution required.";
                }
                if (!empty($candPhone) && !empty($phone) && $candPhone !== $phone) {
                    $isAmbiguous = true;
                    $ambiguityReason = "Conflicting contact evidence: candidate phone '{$candPhone}' conflicts with student phone '{$phone}'. Explicit admin resolution required.";
                }

                // Check 3: Conflicting name evidence
                $candName = strtolower(trim((string)$cand['display_name']));
                $wpName = strtolower(trim((string)$wpUser->display_name));
                $wpFirst = strtolower(trim((string)$wpUser->first_name));
                $wpLast = strtolower(trim((string)$wpUser->last_name));
                $wpFull = trim($wpFirst . ' ' . $wpLast);

                if (!empty($candName) && !empty($wpName) && $candName !== $wpName && $candName !== $wpFull) {
                    if ((empty($wpFirst) || strpos($candName, $wpFirst) === false) &&
                        (empty($wpLast) || strpos($candName, $wpLast) === false)) {
                        $isAmbiguous = true;
                        $ambiguityReason = "Candidate lead name '{$cand['display_name']}' conflicts with WordPress user name '{$wpUser->display_name}'. Explicit admin resolution required.";
                    }
                }
            }

            if ($isAmbiguous) {
                // NEVER merge automatically using phone numbers or names alone!
                // Create a dedicated student identity for the WP user and flag an operational action.
                $studentIdentity = $this->ensureIdentityForWpUser($wpUserId);
                $actionId = 'act_ambig_' . wp_generate_uuid4();

                $opAction = [
                    'id'                 => $actionId,
                    'type'               => 'ambiguous_lead_match',
                    'status'             => 'pending_resolution',
                    'candidate_lead_ids' => array_column($candidateList, 'id'),
                    'candidates'         => array_values(array_map(function($c) {
                        return [
                            'id'           => (int)$c['id'],
                            'unified_id'   => (string)$c['unified_id'],
                            'display_name' => (string)$c['display_name'],
                            'email'        => (string)$c['email'],
                            'phone'        => (string)$c['phone'],
                            'lead_id'      => (string)($c['lead_id'] ?? ''),
                        ];
                    }, $candidateList)),
                    'reason'             => $ambiguityReason,
                    'created_at'         => $now,
                ];

                $meta = $studentIdentity['metadata'] ?? [];
                $meta['operational_actions'] = array_merge($meta['operational_actions'] ?? [], [$opAction]);
                $meta['enrollments'] = [$enrollmentRecord];
                $meta['crm_operational_status'] = 'action_required_ambiguous_lead';
                $meta['last_enrolled_at'] = $now;

                $res = $this->updateIdentity($studentIdentity['id'], [
                    'status'   => 'enrolled',
                    'metadata' => $meta,
                ]);
                if ($res === false) {
                    throw new RuntimeException("Failed to update student identity #{$studentIdentity['id']} on ambiguous match.");
                }

                if ($ownsTx) {
                    RuntimeEngine::commit();
                }

                return [
                    'success'             => true,
                    'linkage_type'        => 'ambiguous_lead_flagged',
                    'identity_id'         => (int)$studentIdentity['id'],
                    'unified_id'          => $studentIdentity['unified_id'],
                    'wp_user_id'          => $wpUserId,
                    'status'              => 'enrolled',
                    'operational_actions' => $meta['operational_actions'],
                    'candidate_leads'     => $opAction['candidates'],
                ];
            }

            // Case C: Unambiguous clean match. Link WP user to the lead identity.
            $leadId = (int)$candidateList[0]['id'];
            $this->linkWpUser($leadId, $wpUserId);

            $candRow = $this->wpdb->get_row(
                $this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $leadId),
                ARRAY_A
            );
            $candLead = $this->formatIdentityRow($candRow);
            $candMeta = $candLead['metadata'] ?? [];
            $candMeta['enrollments'] = array_merge($candMeta['enrollments'] ?? [], [$enrollmentRecord]);
            $candMeta['crm_operational_status'] = 'active_enrolled';
            $candMeta['last_enrolled_at'] = $now;

            $res = $this->updateIdentity($leadId, [
                'status'   => 'enrolled',
                'metadata' => $candMeta,
            ]);
            if ($res === false) {
                throw new RuntimeException("Failed to update lead identity #{$leadId} on link.");
            }

            if ($ownsTx) {
                RuntimeEngine::commit();
            }

            $updated = $this->getIdentityById($leadId);
            return [
                'success'             => true,
                'linkage_type'        => 'lead_linked',
                'identity_id'         => $leadId,
                'unified_id'          => $updated['unified_id'],
                'wp_user_id'          => $wpUserId,
                'status'              => 'enrolled',
                'operational_actions' => [],
            ];
        } catch (\Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollback();
            }
            throw $e;
        }
    }

    /**
     * Resolve an ambiguous lead match operational action.
     * Enforces:
     * - Atomic, checked writes coordinated via RuntimeEngine.
     * - Locks affected identities in deterministic numerical order.
     * - Validates selected candidate against action candidates, rejecting self-merges and invalid/already-merged targets.
     * - Decision immutability: identical replay succeeds; conflicting reuse throws RuntimeException(409).
     * - Preserves parent relationships and historical identity references when archiving a lead.
     */
    public function resolveAmbiguousLead(
        int $identityId,
        string $actionId,
        string $resolution,
        ?int $targetLeadId = null,
        string $notes = '',
        int $adminUserId = 0
    ): array {
        if ($identityId <= 0 || empty($actionId) || empty($resolution)) {
            throw new InvalidArgumentException("identityId, actionId, and resolution are required.");
        }

        if (!in_array($resolution, ['confirm_separate', 'link_to_lead'], true)) {
            throw new InvalidArgumentException("Resolution must be 'confirm_separate' or 'link_to_lead'.");
        }

        if ($resolution === 'link_to_lead') {
            if (!$targetLeadId || $targetLeadId <= 0) {
                throw new InvalidArgumentException("targetLeadId is required for 'link_to_lead' resolution.");
            }
            if ($targetLeadId === $identityId) {
                throw new InvalidArgumentException("Self-merge is prohibited: target lead cannot be the same as the student identity.");
            }
        }

        // Lock affected identities in deterministic numerical order
        $idsToLock = array_values(array_unique(array_filter([$identityId, $targetLeadId])));
        sort($idsToLock, SORT_NUMERIC);

        $ownsTx = false;
        if (!RuntimeEngine::isRawExternalTransactionActive() && RuntimeEngine::getTransactionDepth() === 0) {
            RuntimeEngine::beginTransaction();
            $ownsTx = true;
        }

        try {
            $table = $this->getIdentitiesTable();
            $lockedIdentities = [];
            foreach ($idsToLock as $lockId) {
                $row = $this->wpdb->get_row(
                    $this->wpdb->prepare("SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $lockId),
                    ARRAY_A
                );
                if (!$row) {
                    throw new InvalidArgumentException("Identity #{$lockId} not found.");
                }
                $lockedIdentities[$lockId] = $this->formatIdentityRow($row);
            }

            $identity = $lockedIdentities[$identityId];
            $meta = $identity['metadata'] ?? [];
            $actions = $meta['operational_actions'] ?? [];
            $actionFound = false;
            $now = current_time('mysql');

            foreach ($actions as &$act) {
                if (($act['id'] ?? '') === $actionId) {
                    $actionFound = true;

                    // Immutability: check if already resolved
                    if (($act['status'] ?? '') === 'resolved') {
                        $existingDecision = $act['decision'] ?? '';
                        $isIdentical = false;
                        if ($existingDecision === 'confirm_separate' && $resolution === 'confirm_separate') {
                            $isIdentical = true;
                        } elseif (($existingDecision === 'merged_lead' || $existingDecision === 'link_to_lead') &&
                                  $resolution === 'link_to_lead' &&
                                  (int)($act['target_lead_id'] ?? 0) === (int)$targetLeadId) {
                            $isIdentical = true;
                        }

                        if ($isIdentical) {
                            if ($ownsTx) {
                                RuntimeEngine::commit();
                            }
                            $res = $this->getIdentityById($identityId);
                            $res['is_replay'] = true;
                            return $res;
                        } else {
                            if ($ownsTx) {
                                RuntimeEngine::rollback();
                            }
                            throw new RuntimeException("Conflicting resolution decision: action '{$actionId}' is already resolved with decision '{$existingDecision}'.", 409);
                        }
                    }

                    if ($resolution === 'confirm_separate') {
                        $act['status'] = 'resolved';
                        $act['decision'] = 'confirm_separate';
                        $act['resolved_by'] = $adminUserId;
                        $act['resolved_at'] = $now;
                        $act['resolution_notes'] = sanitize_text_field($notes);
                    } elseif ($resolution === 'link_to_lead') {
                        // Validate selected candidate against action candidates
                        $validCandidates = array_map('intval', (array)($act['candidate_lead_ids'] ?? []));
                        if (!empty($validCandidates) && !in_array((int)$targetLeadId, $validCandidates, true)) {
                            throw new InvalidArgumentException("Target lead #{$targetLeadId} is not a valid candidate for action '{$actionId}'.");
                        }

                        $targetLead = $lockedIdentities[$targetLeadId];
                        if ($targetLead['identity_type'] !== 'student') {
                            throw new InvalidArgumentException("Target lead identity #{$targetLeadId} must be a student type.");
                        }
                        if (in_array($targetLead['status'], ['archived', 'merged'], true) || !empty($targetLead['metadata']['merged_into_identity_id'])) {
                            throw new InvalidArgumentException("Target lead identity #{$targetLeadId} is invalid or has already been merged/archived.");
                        }
                        if (!empty($targetLead['wp_user_id']) && (int)$targetLead['wp_user_id'] !== (int)$identity['wp_user_id']) {
                            throw new RuntimeException("Target lead identity #{$targetLeadId} is already linked to WordPress user #{$targetLead['wp_user_id']}.");
                        }

                        // Preserve parent relationships: migrate relationships from target lead to student identity
                        $relTable = $this->getRelationshipsTable();
                        $leadRelationships = $this->wpdb->get_results(
                            $this->wpdb->prepare("SELECT * FROM {$relTable} WHERE student_identity_id = %d", $targetLeadId),
                            ARRAY_A
                        );
                        foreach ($leadRelationships ?: [] as $leadRel) {
                            $parentId = (int)$leadRel['parent_identity_id'];
                            $relType = (string)$leadRel['relationship_type'];
                            $existingRel = $this->wpdb->get_var($this->wpdb->prepare(
                                "SELECT id FROM {$relTable} WHERE parent_identity_id = %d AND student_identity_id = %d",
                                $parentId, $identityId
                            ));
                            if (!$existingRel) {
                                $cr = $this->createRelationship($parentId, $identityId, $relType, [
                                    'migrated_from_lead_identity_id' => $targetLeadId,
                                    'migrated_at'                    => $now,
                                    'original_notes'                 => $leadRel['notes'] ?? '',
                                ]);
                                if (!$cr) {
                                    throw new RuntimeException("Failed to preserve parent relationship for parent #{$parentId} on lead merge.");
                                }
                            }
                        }

                        // Adopt lead_id if student identity has none
                        if (empty($identity['lead_id']) && !empty($targetLead['lead_id'])) {
                            $adopted = $this->wpdb->update(
                                $table,
                                ['lead_id' => $targetLead['lead_id'], 'updated_at' => $now],
                                ['id' => $identityId]
                            );
                            if ($adopted === false) {
                                throw new RuntimeException("Failed to adopt lead ID on identity #{$identityId}.");
                            }
                        }

                        // Archive target lead with provenance
                        $leadMeta = $targetLead['metadata'] ?? [];
                        $leadMeta['merged_into_identity_id'] = $identityId;
                        $leadMeta['merged_into_unified_id'] = $identity['unified_id'];
                        $leadMeta['merged_at'] = $now;
                        $leadMeta['merged_by'] = $adminUserId;
                        $archived = $this->updateIdentity($targetLeadId, [
                            'status'   => 'archived',
                            'metadata' => $leadMeta,
                        ]);
                        if ($archived === false) {
                            throw new RuntimeException("Failed to archive target lead #{$targetLeadId}.");
                        }

                        // Record merge history in student identity
                        $meta['merged_leads'] = array_merge($meta['merged_leads'] ?? [], [[
                            'lead_identity_id' => $targetLeadId,
                            'lead_id'          => $targetLead['lead_id'],
                            'unified_id'       => $targetLead['unified_id'],
                            'merged_at'        => $now,
                            'notes'            => sanitize_text_field($notes),
                        ]]);

                        $act['status'] = 'resolved';
                        $act['decision'] = 'merged_lead';
                        $act['target_lead_id'] = $targetLeadId;
                        $act['resolved_by'] = $adminUserId;
                        $act['resolved_at'] = $now;
                        $act['resolution_notes'] = sanitize_text_field($notes);
                    }
                    break;
                }
            }
            unset($act);

            if (!$actionFound) {
                throw new InvalidArgumentException("Operational action '{$actionId}' not found on identity #{$identityId}.");
            }

            // Recalculate operational status
            $hasPending = false;
            foreach ($actions as $act) {
                if (($act['status'] ?? '') === 'pending_resolution') {
                    $hasPending = true;
                    break;
                }
            }
            $meta['operational_actions'] = $actions;
            $meta['crm_operational_status'] = $hasPending ? 'action_required_ambiguous_lead' : 'active_enrolled';

            $updated = $this->updateIdentity($identityId, ['metadata' => $meta]);
            if ($updated === false) {
                throw new RuntimeException("Failed to update student identity #{$identityId} metadata on resolution.");
            }

            if ($ownsTx) {
                RuntimeEngine::commit();
            }

            return $this->getIdentityById($identityId);
        } catch (\Throwable $e) {
            if ($ownsTx) {
                RuntimeEngine::rollback();
            }
            throw $e;
        }
    }

    /**
     * Get CRM Outbox sync status for student or all commerce admission events.
     */
    public function getCrmSyncStatus(?int $studentId = null, int $limit = 50): array {
        $tableOutbox = $this->wpdb->prefix . 'cnm_outbox_events';
        $where = ["(tool_type = 'commerce' OR event_type = 'admission_completed')"];
        $params = [];

        if ($studentId !== null && $studentId > 0) {
            $where[] = "student_id = %d";
            $params[] = $studentId;
        }

        $whereSql = implode(' AND ', $where);
        $sql = "SELECT id, action_id, student_id, event_type, status, attempts, max_attempts,
                       consumer_receipts, last_error, created_at, updated_at
                FROM {$tableOutbox}
                WHERE {$whereSql}
                ORDER BY id DESC
                LIMIT %d";
        $params[] = max(1, min(100, $limit));

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $params), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Normalize a phone number to standard digits (strips country code prefix +91/91 if 10-digit Indian number).
     */
    public function normalizePhone(string $phone): string {
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits === null || $digits === '') {
            return '';
        }
        // Normalize 12-digit 91XXXXXXXXXX to 10-digit
        if (strlen($digits) === 12 && substr($digits, 0, 2) === '91') {
            $digits = substr($digits, 2);
        }
        // Normalize 11-digit 0XXXXXXXXXX to 10-digit
        if (strlen($digits) === 11 && substr($digits, 0, 1) === '0') {
            $digits = substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Format an identity database row.
     */
    protected function formatIdentityRow(array $row): array {
        $metadata = [];
        if (!empty($row['metadata_json'])) {
            $decoded = json_decode((string)$row['metadata_json'], true);
            if (is_array($decoded)) {
                $metadata = $decoded;
            }
        }

        return [
            'id'              => (int) $row['id'],
            'unified_id'      => (string) $row['unified_id'],
            'wp_user_id'      => !empty($row['wp_user_id']) ? (int) $row['wp_user_id'] : null,
            'identity_type'   => (string) $row['identity_type'],
            'status'          => (string) $row['status'],
            'first_name'      => (string) ($row['first_name'] ?? ''),
            'last_name'       => (string) ($row['last_name'] ?? ''),
            'display_name'    => (string) ($row['display_name'] ?? ''),
            'email'           => (string) ($row['email'] ?? ''),
            'phone'           => (string) ($row['phone'] ?? ''),
            'secondary_phone' => (string) ($row['secondary_phone'] ?? ''),
            'lead_id'         => (string) ($row['lead_id'] ?? ''),
            'source'          => (string) ($row['source'] ?? 'crm_import'),
            'metadata'        => $metadata,
            'created_at'      => (string) $row['created_at'],
            'updated_at'      => (string) $row['updated_at'],
        ];
    }
}
