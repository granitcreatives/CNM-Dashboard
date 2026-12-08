<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Privacy;

use CNM\Dashboard\Database\Encryption;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;

/**
 * India Digital Personal Data Protection (DPDP) Act, 2023 Compliance Service
 *
 * Implements:
 * - Minor (<18 years) age determination per DPDP Act 2023 Section 2(f).
 * - Versioned consent ledger recording with salted SHA-256 IP/User-Agent hashing.
 * - Verifiable Parental Consent workflow (Section 9) using SHA-256 hashed 72-hour tokens.
 * - Right to Access Personal Data (Section 11) JSON export bundle.
 * - Right to Correction & Erasure (Section 12) self-service request tracking.
 * - WordPress Privacy Tools (Exporter & Eraser) integration.
 * - Complete 90-table `deleted_user` cleanup preserving statutory GST & order audit trails via anonymization.
 */
class DpdpComplianceService
{
    public const POLICY_VERSION_TERMS = '2026-12-v1';
    public const POLICY_VERSION_PRIVACY = '2026-12-v1';
    public const POLICY_VERSION_REFUND = '2026-12-v1';
    public const MINOR_AGE_THRESHOLD = 18;
    public const PARENTAL_TOKEN_TTL_HOURS = 72;

    /**
     * Validate and normalize a YYYY-MM-DD date of birth string.
     */
    public static function normalizeDob(?string $dob): ?string
    {
        if ($dob === null) {
            return null;
        }
        $clean = trim($dob);
        if ($clean === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $clean, new DateTimeZone('UTC'));
        if (!$dt || $dt->format('Y-m-d') !== $clean) {
            return null;
        }
        $now = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        if ($dt > $now) {
            return null;
        }
        $minYear = (int) $now->format('Y') - 110;
        if ((int) $dt->format('Y') < $minYear) {
            return null;
        }
        return $clean;
    }

    /**
     * Calculate completed age in years from a YYYY-MM-DD date of birth.
     */
    public static function getAgeYears(?string $dob, ?DateTimeInterface $asOf = null): ?int
    {
        $normalized = self::normalizeDob($dob);
        if ($normalized === null) {
            return null;
        }

        $utc = new DateTimeZone('UTC');
        $dobDt = DateTimeImmutable::createFromFormat('!Y-m-d', $normalized, $utc);
        if (!$dobDt) {
            return null;
        }

        $refDt = $asOf
            ? DateTimeImmutable::createFromInterface($asOf)->setTimezone($utc)
            : new DateTimeImmutable('today', $utc);

        if ($dobDt > $refDt) {
            return null;
        }

        return (int) $dobDt->diff($refDt)->y;
    }

    /**
     * Determine whether the data principal is a minor (<18 years) under India DPDP Act 2023.
     */
    public static function isMinor(?string $dob, ?DateTimeInterface $asOf = null): bool
    {
        $age = self::getAgeYears($dob, $asOf);
        if ($age === null) {
            return false;
        }
        return $age < self::MINOR_AGE_THRESHOLD;
    }

    /**
     * Hash a client signal (IP or User-Agent) with installation salt so raw PII is never stored.
     */
    protected static function hashClientSignal(string $value): ?string
    {
        $clean = trim($value);
        if ($clean === '') {
            return null;
        }
        $salt = defined('AUTH_SALT') && is_string(AUTH_SALT) && AUTH_SALT !== '' ? AUTH_SALT : 'cnm-dpdp-hash';
        return hash('sha256', $clean . '|' . $salt);
    }

    /**
     * Record a versioned consent event in wp_cnm_consent_ledger.
     */
    public function recordConsent(
        int $userId,
        string $consentType,
        string $policyVersion = self::POLICY_VERSION_PRIVACY,
        bool $accepted = true,
        array $metadata = []
    ): int {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Valid user ID is required to record consent.');
        }

        $cleanType = sanitize_key($consentType);
        if ($cleanType === '') {
            throw new InvalidArgumentException('Consent type is required.');
        }

        $cleanVersion = sanitize_text_field($policyVersion) ?: self::POLICY_VERSION_PRIVACY;
        $ipRaw = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $uaRaw = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_consent_ledger';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return 0;
        }

        $inserted = $wpdb->insert($table, [
            'user_id'         => $userId,
            'consent_type'    => $cleanType,
            'policy_version'  => $cleanVersion,
            'accepted'        => $accepted ? 1 : 0,
            'ip_hash'         => self::hashClientSignal($ipRaw),
            'user_agent_hash' => self::hashClientSignal($uaRaw),
            'metadata_json'   => !empty($metadata) ? wp_json_encode($metadata) : null,
            'created_at'      => gmdate('Y-m-d H:i:s'),
        ]);

        if ($inserted === false) {
            throw new RuntimeException('Failed to persist consent ledger record: ' . $wpdb->last_error);
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Retrieve consent history for a user (newest first).
     */
    public function getUserConsents(int $userId, int $limit = 50): array
    {
        if ($userId <= 0) {
            return [];
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_consent_ledger';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, user_id, consent_type, policy_version, accepted, metadata_json, created_at
             FROM `{$table}`
             WHERE user_id = %d
             ORDER BY id DESC
             LIMIT %d",
            $userId,
            $limit
        ), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Create a verifiable parental consent request (DPDP Act 2023 Section 9) with 72h expiry.
     * Stores only SHA-256 hash of token in the database; returns raw token once for link dispatch.
     */
    public function createParentalConsentRequest(
        int $studentId,
        string $studentDob,
        string $guardianName,
        string $guardianEmail,
        ?string $guardianPhone = null,
        bool $sendEmail = true
    ): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID is required.');
        }

        $normalizedDob = self::normalizeDob($studentDob);
        if ($normalizedDob === null) {
            throw new InvalidArgumentException('Valid student date of birth (YYYY-MM-DD) is required.');
        }

        $cleanGuardianName = sanitize_text_field($guardianName);
        if (mb_strlen($cleanGuardianName) < 2) {
            throw new InvalidArgumentException('Guardian name is required.');
        }

        $cleanGuardianEmail = sanitize_email($guardianEmail);
        if (!is_email($cleanGuardianEmail)) {
            throw new InvalidArgumentException('Valid guardian email address is required.');
        }

        $cleanPhone = $guardianPhone !== null ? sanitize_text_field($guardianPhone) : null;
        if ($cleanPhone === '') {
            $cleanPhone = null;
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $nowUtc = gmdate('Y-m-d H:i:s');
        $expiresAtUtc = gmdate('Y-m-d H:i:s', time() + (self::PARENTAL_TOKEN_TTL_HOURS * 3600));

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parental_consents';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            throw new RuntimeException('Parental consent table is not installed.');
        }

        // Expire previous pending tokens for this student so only latest link is valid
        $wpdb->update(
            $table,
            ['status' => 'expired'],
            ['student_id' => $studentId, 'status' => 'pending']
        );

        $inserted = $wpdb->insert($table, [
            'student_id'     => $studentId,
            'student_dob'    => $normalizedDob,
            'guardian_name'  => $cleanGuardianName,
            'guardian_email' => $cleanGuardianEmail,
            'guardian_phone' => $cleanPhone,
            'token_hash'     => $tokenHash,
            'status'         => 'pending',
            'verified_at'    => null,
            'expires_at'     => $expiresAtUtc,
            'created_at'     => $nowUtc,
        ]);

        if ($inserted === false) {
            throw new RuntimeException('Failed to create parental consent request: ' . $wpdb->last_error);
        }

        $requestId = (int) $wpdb->insert_id;

        update_user_meta($studentId, 'cnm_student_dob', $normalizedDob);
        update_user_meta($studentId, 'cnm_is_minor', self::isMinor($normalizedDob) ? 1 : 0);
        update_user_meta($studentId, 'cnm_parental_consent_status', 'pending');
        update_user_meta($studentId, 'cnm_guardian_name', $cleanGuardianName);
        update_user_meta($studentId, 'cnm_guardian_email', $cleanGuardianEmail);

        $verifyUrl = home_url('/parental-consent/' . rawurlencode($rawToken));

        if ($sendEmail) {
            $studentUser = get_userdata($studentId);
            $studentName = $studentUser ? $studentUser->display_name : ('Student #' . $studentId);
            $subject = 'Action Required: Verify Parental Consent for CNM Student Portal (DPDP Act 2023)';
            $body = "Dear {$cleanGuardianName},\n\n"
                . "{$studentName} has registered for the CNM Student Dashboard.\n\n"
                . "Under Section 9 of India's Digital Personal Data Protection (DPDP) Act, 2023, verifiable parental or lawful guardian consent is required for learners under 18 years of age.\n\n"
                . "Please review and confirm or decline consent within 72 hours using the secure link below:\n"
                . "{$verifyUrl}\n\n"
                . "Link expires (UTC): {$expiresAtUtc}\n\n"
                . "Privacy Policy: " . home_url('/privacy-policy') . "\n"
                . "Grievance Officer & Support: " . home_url('/contact-us') . "\n\n"
                . "Regards,\nCNM Learning Privacy & Compliance Team";

            wp_mail($cleanGuardianEmail, $subject, $body);
        }

        $this->recordConsent($studentId, 'parental_consent_requested', self::POLICY_VERSION_PRIVACY, true, [
            'parental_consent_id' => $requestId,
            'guardian_email_hash' => hash('sha256', strtolower($cleanGuardianEmail)),
            'expires_at_utc'      => $expiresAtUtc,
        ]);

        return [
            'id'         => $requestId,
            'student_id' => $studentId,
            'token'      => $rawToken,
            'token_hash' => $tokenHash,
            'verify_url' => $verifyUrl,
            'status'     => 'pending',
            'expires_at' => $expiresAtUtc,
        ];
    }

    /**
     * Look up a parental consent request by raw token (SHA-256 hashed before DB lookup).
     */
    public function getParentalConsentByToken(string $rawToken): ?array
    {
        $clean = trim($rawToken);
        if ($clean === '' || strlen($clean) < 16) {
            return null;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parental_consents';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }

        $tokenHash = hash('sha256', $clean);
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM `{$table}` WHERE token_hash = %s LIMIT 1",
            $tokenHash
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        if ($row['status'] === 'pending' && !empty($row['expires_at']) && $row['expires_at'] < $nowUtc) {
            $wpdb->update($table, ['status' => 'expired'], ['id' => (int) $row['id']]);
            $row['status'] = 'expired';
        }

        return $row;
    }

    /**
     * Verify or revoke a parental consent request using the raw verification token.
     */
    public function verifyParentalConsent(string $rawToken, string $action = 'verify', array $metadata = []): array
    {
        $action = strtolower(trim($action));
        if (!in_array($action, ['verify', 'revoke'], true)) {
            throw new InvalidArgumentException("Unsupported parental consent action: '{$action}'.");
        }

        $row = $this->getParentalConsentByToken($rawToken);
        if (!$row) {
            return [
                'success' => false,
                'status'  => 'invalid',
                'error'   => 'This parental consent verification link is invalid or unrecognized.',
            ];
        }

        $studentId = (int) $row['student_id'];
        $recordId = (int) $row['id'];
        $currentStatus = (string) $row['status'];

        if ($currentStatus === 'expired') {
            return [
                'success'    => false,
                'status'     => 'expired',
                'student_id' => $studentId,
                'error'      => 'This parental consent link has expired (72-hour validity window). Please request a new link from the student Privacy Hub.',
            ];
        }

        if ($currentStatus === 'verified' && $action === 'verify') {
            return [
                'success'          => true,
                'already_verified' => true,
                'status'           => 'verified',
                'student_id'       => $studentId,
                'verified_at'      => $row['verified_at'],
            ];
        }

        if ($currentStatus === 'revoked' && $action === 'verify') {
            return [
                'success'    => false,
                'status'     => 'revoked',
                'student_id' => $studentId,
                'error'      => 'Consent for this link was previously declined or revoked. A new consent request is required.',
            ];
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parental_consents';
        $nowUtc = gmdate('Y-m-d H:i:s');

        if ($action === 'verify') {
            $updated = $wpdb->update(
                $table,
                [
                    'status'      => 'verified',
                    'verified_at' => $nowUtc,
                ],
                ['id' => $recordId]
            );
            if ($updated === false) {
                throw new RuntimeException('Failed updating parental consent verification status: ' . $wpdb->last_error);
            }

            update_user_meta($studentId, 'cnm_parental_consent_status', 'verified');
            update_user_meta($studentId, 'cnm_parental_consent_verified_at', $nowUtc);

            $this->recordConsent($studentId, 'parental_consent_verified', self::POLICY_VERSION_PRIVACY, true, array_merge($metadata, [
                'parental_consent_id' => $recordId,
                'guardian_name'       => $row['guardian_name'],
                'verified_at_utc'     => $nowUtc,
            ]));

            return [
                'success'          => true,
                'already_verified' => false,
                'status'           => 'verified',
                'student_id'       => $studentId,
                'verified_at'      => $nowUtc,
            ];
        }

        // Revoke / decline
        $updated = $wpdb->update(
            $table,
            ['status' => 'revoked'],
            ['id' => $recordId]
        );
        if ($updated === false) {
            throw new RuntimeException('Failed revoking parental consent status: ' . $wpdb->last_error);
        }

        update_user_meta($studentId, 'cnm_parental_consent_status', 'revoked');

        $this->recordConsent($studentId, 'parental_consent_revoked', self::POLICY_VERSION_PRIVACY, false, array_merge($metadata, [
            'parental_consent_id' => $recordId,
            'guardian_name'       => $row['guardian_name'],
            'revoked_at_utc'      => $nowUtc,
        ]));

        return [
            'success'    => true,
            'status'     => 'revoked',
            'student_id' => $studentId,
        ];
    }

    /**
     * Fetch the latest parental consent record for a student (sanitized — omits token_hash).
     */
    public function getLatestParentalConsentForStudent(int $studentId): ?array
    {
        if ($studentId <= 0) {
            return null;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parental_consents';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return null;
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, student_id, student_dob, guardian_name, guardian_email, guardian_phone, status, verified_at, expires_at, created_at
             FROM `{$table}`
             WHERE student_id = %d
             ORDER BY id DESC
             LIMIT 1",
            $studentId
        ), ARRAY_A);

        return $row ?: null;
    }

    /**
     * Create a privacy request (export | erasure | correction) in wp_cnm_privacy_requests.
     */
    public function createPrivacyRequest(int $userId, string $requestType, string $notes = '', string $status = 'pending'): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Valid user ID is required.');
        }

        $cleanType = strtolower(trim($requestType));
        if (!in_array($cleanType, ['export', 'erasure', 'correction'], true)) {
            throw new InvalidArgumentException("Invalid privacy request type: '{$cleanType}'.");
        }

        $cleanStatus = strtolower(trim($status));
        if (!in_array($cleanStatus, ['pending', 'completed', 'rejected'], true)) {
            $cleanStatus = 'pending';
        }

        $cleanNotes = sanitize_textarea_field($notes);
        $nowUtc = gmdate('Y-m-d H:i:s');

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_privacy_requests';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            throw new RuntimeException('Privacy requests table is not installed.');
        }

        // Deduplicate open erasure requests
        if ($cleanType === 'erasure' && $cleanStatus === 'pending') {
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM `{$table}` WHERE user_id = %d AND request_type = 'erasure' AND status = 'pending' ORDER BY id DESC LIMIT 1",
                $userId
            ), ARRAY_A);
            if ($existing) {
                $existing['already_pending'] = true;
                return $existing;
            }
        }

        $processedAt = ($cleanStatus === 'completed') ? $nowUtc : null;

        $inserted = $wpdb->insert($table, [
            'user_id'      => $userId,
            'request_type' => $cleanType,
            'status'       => $cleanStatus,
            'notes'        => $cleanNotes !== '' ? $cleanNotes : null,
            'processed_at' => $processedAt,
            'created_at'   => $nowUtc,
        ]);

        if ($inserted === false) {
            throw new RuntimeException('Failed to create privacy request: ' . $wpdb->last_error);
        }

        return [
            'id'              => (int) $wpdb->insert_id,
            'user_id'         => $userId,
            'request_type'    => $cleanType,
            'status'          => $cleanStatus,
            'notes'           => $cleanNotes,
            'processed_at'    => $processedAt,
            'created_at'      => $nowUtc,
            'already_pending' => false,
        ];
    }

    /**
     * Convenience helper for self-service erasure requests (DPDP Act 2023 Section 12).
     */
    public function createErasureRequest(int $userId, string $reason = ''): array
    {
        return $this->createPrivacyRequest($userId, 'erasure', $reason, 'pending');
    }

    /**
     * List privacy requests for a user.
     */
    public function getUserPrivacyRequests(int $userId, int $limit = 30): array
    {
        if ($userId <= 0) {
            return [];
        }

        global $wpdb;
        $table = $wpdb->prefix . 'cnm_privacy_requests';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, user_id, request_type, status, notes, processed_at, created_at
             FROM `{$table}`
             WHERE user_id = %d
             ORDER BY id DESC
             LIMIT %d",
            $userId,
            $limit
        ), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Build a complete personal data export bundle for a user (DPDP Act 2023 Section 11).
     */
    public function buildUserDataExport(int $userId, bool $recordAudit = true): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Valid user ID is required for data export.');
        }

        $user = get_userdata($userId);
        if (!$user) {
            throw new RuntimeException("User #{$userId} not found.");
        }

        global $wpdb;

        $metaKeys = [
            'cnm_mobile_number',
            'cnm_class',
            'cnm_academic_class',
            'cnm_target_exam',
            'cnm_target_year',
            'cnm_target_rank',
            'cnm_student_dob',
            'cnm_is_minor',
            'cnm_parental_consent_status',
            'cnm_parental_consent_verified_at',
            'cnm_guardian_name',
            'cnm_guardian_email',
            'cnm_nickname',
            'cnm_city_state',
            'cnm_bio_motto',
            'cnm_ui_lang',
            'cnm_ui_theme',
            'cnm_daily_study_hours',
            'cnm_mvd_hours',
            'cnm_focus_sprint_minutes',
            'cnm_peak_energy_window',
            'cnm_onboarding_completed',
            'cnm_first_login_at',
            'cnm_last_login',
            'cnm_free_trial_state',
        ];
        $profileMeta = [];
        foreach ($metaKeys as $mk) {
            $val = get_user_meta($userId, $mk, true);
            if ($val !== '' && $val !== null && $val !== []) {
                $profileMeta[$mk] = $val;
            }
        }

        $queryTable = static function (string $shortTable, string $column, int $uid, int $limit = 500) use ($wpdb): array {
            $full = $wpdb->prefix . $shortTable;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) !== $full) {
                return [];
            }
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM `{$full}` WHERE `{$column}` = %d LIMIT %d",
                $uid,
                $limit
            ), ARRAY_A);
            return is_array($rows) ? $rows : [];
        };

        // Safely decrypt encrypted REWIRE log fields for the user's own personal data export
        $rewireLogs = $queryTable('cnm_rewire_logs', 'student_id', $userId, 500);
        foreach ($rewireLogs as &$rLog) {
            foreach (['challenge_text_encrypted', 'fixed_thought_encrypted', 'growth_reframe_encrypted', 'action_plan_encrypted'] as $encCol) {
                if (!empty($rLog[$encCol]) && is_string($rLog[$encCol])) {
                    try {
                        $rLog[$encCol] = Encryption::decrypt($rLog[$encCol]);
                    } catch (\Throwable $e) {
                        $rLog[$encCol] = '[encrypted]';
                    }
                }
            }
        }
        unset($rLog);

        // Invoices where user is either payer or beneficiary
        $gstInvoices = [];
        $invTable = $wpdb->prefix . 'cnm_gst_invoices';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $invTable)) === $invTable) {
            $invRows = $wpdb->get_results($wpdb->prepare(
                "SELECT invoice_number, document_type, order_id, order_number, payer_user_id, beneficiary_student_id, buyer_name, buyer_state, buyer_gstin, sac_code, taxable_paise, cgst_paise, sgst_paise, igst_paise, total_paise, currency, gst_rate_bps, issued_at, reference_invoice_number
                 FROM `{$invTable}`
                 WHERE payer_user_id = %d OR beneficiary_student_id = %d
                 ORDER BY id DESC LIMIT 200",
                $userId,
                $userId
            ), ARRAY_A);
            $gstInvoices = is_array($invRows) ? $invRows : [];
        }

        // Parental consent records without token_hash
        $parentalConsents = [];
        $pcTable = $wpdb->prefix . 'cnm_parental_consents';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pcTable)) === $pcTable) {
            $pcRows = $wpdb->get_results($wpdb->prepare(
                "SELECT id, student_id, student_dob, guardian_name, guardian_email, guardian_phone, status, verified_at, expires_at, created_at
                 FROM `{$pcTable}`
                 WHERE student_id = %d
                 ORDER BY id DESC LIMIT 50",
                $userId
            ), ARRAY_A);
            $parentalConsents = is_array($pcRows) ? $pcRows : [];
        }

        if ($recordAudit) {
            try {
                $this->createPrivacyRequest($userId, 'export', 'Self-service JSON data export downloaded.', 'completed');
            } catch (\Throwable $e) {
                // Non-fatal if table not installed yet
            }
        }

        return [
            'exported_at_utc'   => gmdate('Y-m-d\TH:i:s\Z'),
            'schema_version'    => '1.0',
            'legal_basis'       => 'India Digital Personal Data Protection Act, 2023 (Section 11 — Right to Access Personal Data)',
            'account'           => [
                'user_id'         => (int) $user->ID,
                'user_login'      => (string) $user->user_login,
                'display_name'    => (string) $user->display_name,
                'user_email'      => (string) $user->user_email,
                'user_registered' => (string) $user->user_registered,
                'roles'           => array_values((array) $user->roles),
            ],
            'profile_meta'      => $profileMeta,
            'consents'          => $this->getUserConsents($userId, 200),
            'parental_consents' => $parentalConsents,
            'privacy_requests'  => $this->getUserPrivacyRequests($userId, 100),
            'commerce'          => [
                'entitlements' => $queryTable('cnm_entitlements', 'student_id', $userId, 200),
                'orders'       => $queryTable('cnm_orders', 'student_id', $userId, 200),
                'gst_invoices' => $gstInvoices,
            ],
            'learning_records'  => [
                'test_scores'            => $queryTable('cnm_test_scores', 'student_id', $userId, 500),
                'focus_sessions'         => $queryTable('cnm_focus_sessions', 'student_id', $userId, 500),
                'weekly_reviews'         => $queryTable('cnm_weekly_reviews', 'student_id', $userId, 200),
                'mock_autopsies'         => $queryTable('cnm_mock_autopsies', 'student_id', $userId, 200),
                'doubts'                 => $queryTable('cnm_doubts', 'student_id', $userId, 200),
                'lecture_progress'       => $queryTable('cnm_lecture_progress', 'student_id', $userId, 500),
                'lesson_bookmarks'       => $queryTable('cnm_lesson_bookmarks', 'student_id', $userId, 500),
                'universal_tool_states'  => $queryTable('cnm_universal_tool_states', 'student_id', $userId, 200),
                'streaks'                => $queryTable('cnm_streaks', 'student_id', $userId, 20),
                'win_vault'              => $queryTable('cnm_win_vault', 'student_id', $userId, 500),
                'xp_transactions'        => $queryTable('cnm_xp_transactions', 'student_id', $userId, 500),
                'rewire_logs'            => $rewireLogs,
                'rewire_entries'         => $queryTable('cnm_rewire_entries', 'student_id', $userId, 500),
                'rise_logs'              => $queryTable('cnm_rise_logs', 'student_id', $userId, 500),
                'brain_dumps'            => $queryTable('cnm_brain_dumps', 'student_id', $userId, 500),
                'parent_student_links'   => array_merge(
                    $queryTable('cnm_parent_student_mappings', 'student_id', $userId, 50),
                    $queryTable('cnm_parent_student_mappings', 'parent_id', $userId, 50)
                ),
            ],
        ];
    }

    /**
     * Authoritative map of ALL student/user-scoped wp_cnm_* tables for DPDP erasure & `deleted_user` cleanup.
     *
     * Every table maps to ['mode' => 'delete'|'anonymize'|'nullify'|'identity_rel', 'columns' => [...]].
     * Financial/statutory GST records (`cnm_orders`, `cnm_gst_invoices`) are anonymized rather than
     * deleted to comply with statutory 6-year tax retention under Section 36 of the CGST Act, 2017.
     *
     * @return array<string, array{mode: string, columns: array<int, string>}>
     */
    public static function getUserScopedTablesMap(): array
    {
        return [
            // Psychological, behavioral & mindset PII tables (DELETE)
            'cnm_ai_context'                    => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_behaviour_history'             => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_beta_feedback'                 => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_brain_dump_aggregates'         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_brain_dump_logs'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_brain_dumps'                   => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_cognitive_bugs'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_confidence_logs'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_fear_deconstructor'            => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_identity_audits'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_panic_trigger_detector'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rewire_contracts'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rewire_entries'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rewire_logs'                   => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rewire_mentor_snapshots'       => ['mode' => 'delete', 'columns' => ['student_id', 'mentor_id']],
            'cnm_rise_card'                     => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rise_card_execution'           => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rise_exam_plans'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rise_logs'                     => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rise_rehearsal_attempts'       => ['mode' => 'delete', 'columns' => ['student_id']],

            // Learning, curriculum, practice, assessments & planning tables (DELETE)
            'cnm_batch_enrollments'             => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_cbt_responses'                 => ['mode' => 'cbt_responses', 'columns' => ['attempt_id']],
            'cnm_cbt_attempts'                  => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_checkpoint_attempts'           => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_daily_missions'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_daily_missions_history'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_dashboard_snapshot'            => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_doubt_action_receipts'         => ['mode' => 'delete', 'columns' => ['actor_id']],
            'cnm_doubt_replies'                 => ['mode' => 'delete', 'columns' => ['author_id']],
            'cnm_doubts'                        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_entitlement_audit_log'         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_entitlements'                  => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_error_logs'                    => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_events'                        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_exam_readiness'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_fee_instalments'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_focus_session_tracking'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_focus_sessions'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_focus_sessions_active'         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_goals'                         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_leaderboard_entries'           => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_learning_ledger'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_lecture_progress'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_lesson_bookmarks'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_live_session_attendance'       => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_live_session_registrations'    => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_mentor_review_feedback'        => ['mode' => 'delete', 'columns' => ['student_id', 'mentor_id']],
            'cnm_mentor_shared_reviews'         => ['mode' => 'delete', 'columns' => ['student_id', 'mentor_id']],
            'cnm_mission_completions'           => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_mock_autopsies'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_mock_autopsy_followups'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_mock_autopsy_items'            => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_notifications'                 => ['mode' => 'delete', 'columns' => ['recipient_id']],
            'cnm_notification_logs'             => ['mode' => 'delete', 'columns' => ['user_id']],
            'cnm_operator_profiles'             => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_outbox_events'                 => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_parent_digests'                => ['mode' => 'delete', 'columns' => ['student_id', 'parent_id']],
            'cnm_parent_link_requests'          => ['mode' => 'delete', 'columns' => ['student_id', 'parent_id']],
            'cnm_parent_ptm_bookings'           => ['mode' => 'delete', 'columns' => ['student_id', 'parent_id']],
            'cnm_parent_student_mappings'       => ['mode' => 'delete', 'columns' => ['student_id', 'parent_id']],
            'cnm_potential_rank_history'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_practice_events'               => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_practice_reassessment_attempts'=> ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_practice_reassessments'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_progress_wins_state'           => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_quests'                        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rank_history'                  => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rank_snapshot_actions'         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_rank_states'                   => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_readiness_history'             => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_readiness_snapshots'           => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_readiness_states'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_reinforce_drills'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_review_history'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_review_items'                  => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_staff_tasks'                   => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_strategy_applications'         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_streaks'                       => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_student_badges'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_student_crm_notes'             => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_student_crm_tags'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_student_notes'                 => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_study_planners'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_telemetry_logs'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_test_scores'                   => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_tool_analytics'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_universal_tool_history'        => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_universal_tool_states'         => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_weakness_history'              => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_weakness_nodes'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_weekly_reviews'                => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_win_vault'                     => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_xp_transactions'               => ['mode' => 'delete', 'columns' => ['student_id']],

            // CRM Identity & Import linkage (DELETE identity & relationships; scrub import target PII)
            'cnm_identity_relationships'        => ['mode' => 'identity_rel', 'columns' => ['parent_identity_id', 'student_identity_id']],
            'cnm_identities'                    => ['mode' => 'delete', 'columns' => ['wp_user_id']],
            'cnm_identity_import_items'         => ['mode' => 'anonymize_import', 'columns' => ['resolution_target_user_id']],

            // DPDP Consent & Privacy Request tables (DELETE PII on erasure)
            'cnm_consent_ledger'                => ['mode' => 'delete', 'columns' => ['user_id']],
            'cnm_parental_consents'             => ['mode' => 'delete', 'columns' => ['student_id']],
            'cnm_privacy_requests'              => ['mode' => 'delete', 'columns' => ['user_id']],

            // Statutory Financial & Indian GST Tax Audit Trails (ANONYMIZE PII, RETAIN TAX LEDGER)
            'cnm_orders'                        => ['mode' => 'anonymize_orders', 'columns' => ['student_id']],
            'cnm_gst_invoices'                  => ['mode' => 'anonymize_invoices', 'columns' => ['payer_user_id', 'beneficiary_student_id']],
        ];
    }

    /**
     * Execute full DPDP user data cleanup upon `deleted_user` or WordPress Eraser execution.
     * Deletes all student/user PII, psychological, and progress rows across all 84+ tables while
     * anonymizing statutory financial/GST records (`cnm_orders`, `cnm_gst_invoices`).
     */
    public function cleanupUserDataOnDeletion(int $userId): array
    {
        if ($userId <= 0) {
            return ['tables_checked' => 0, 'rows_deleted' => 0, 'rows_anonymized' => 0];
        }

        global $wpdb;
        $map = self::getUserScopedTablesMap();
        $rowsDeleted = 0;
        $rowsAnonymized = 0;
        $tablesProcessed = 0;

        // Resolve CRM identity IDs BEFORE deleting cnm_identities so cnm_identity_relationships can be cleaned first
        $identityIds = [];
        $identTable = $wpdb->prefix . 'cnm_identities';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $identTable)) === $identTable) {
            $foundIds = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM `{$identTable}` WHERE wp_user_id = %d",
                $userId
            ));
            if (is_array($foundIds)) {
                $identityIds = array_map('intval', $foundIds);
            }
        }

        // Resolve CBT attempt IDs BEFORE deleting cnm_cbt_attempts so child cnm_cbt_responses cascade cleanly
        $cbtAttemptIds = [];
        $cbtAttemptsTable = $wpdb->prefix . 'cnm_cbt_attempts';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $cbtAttemptsTable)) === $cbtAttemptsTable) {
            $foundAttemptIds = $wpdb->get_col($wpdb->prepare(
                "SELECT id FROM `{$cbtAttemptsTable}` WHERE student_id = %d",
                $userId
            ));
            if (is_array($foundAttemptIds)) {
                $cbtAttemptIds = array_map('intval', $foundAttemptIds);
            }
        }

        $nowUtc = gmdate('Y-m-d H:i:s');

        foreach ($map as $shortTable => $spec) {
            $fullTable = $wpdb->prefix . $shortTable;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTable)) !== $fullTable) {
                continue;
            }
            $tablesProcessed++;
            $mode = $spec['mode'];

            if ($mode === 'delete') {
                foreach ($spec['columns'] as $col) {
                    $deleted = $wpdb->delete($fullTable, [$col => $userId], ['%d']);
                    if (is_int($deleted) && $deleted > 0) {
                        $rowsDeleted += $deleted;
                    }
                }
            } elseif ($mode === 'cbt_responses') {
                foreach ($cbtAttemptIds as $attemptId) {
                    if ($attemptId <= 0) {
                        continue;
                    }
                    $deleted = $wpdb->delete($fullTable, ['attempt_id' => $attemptId], ['%d']);
                    if (is_int($deleted) && $deleted > 0) {
                        $rowsDeleted += $deleted;
                    }
                }
            } elseif ($mode === 'identity_rel') {
                foreach ($identityIds as $identId) {
                    if ($identId <= 0) {
                        continue;
                    }
                    $d1 = $wpdb->delete($fullTable, ['student_identity_id' => $identId], ['%d']);
                    $d2 = $wpdb->delete($fullTable, ['parent_identity_id' => $identId], ['%d']);
                    $rowsDeleted += max(0, (int) $d1) + max(0, (int) $d2);
                }
            } elseif ($mode === 'anonymize_import') {
                $updated = $wpdb->query($wpdb->prepare(
                    "UPDATE `{$fullTable}`
                     SET student_name = '[Anonymized]',
                         student_phone = NULL,
                         parent_name = NULL,
                         parent_phone = NULL,
                         resolution_target_user_id = NULL
                     WHERE resolution_target_user_id = %d",
                    $userId
                ));
                if (is_int($updated) && $updated > 0) {
                    $rowsAnonymized += $updated;
                }
            } elseif ($mode === 'anonymize_orders') {
                $orders = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, metadata_json FROM `{$fullTable}` WHERE student_id = %d",
                    $userId
                ), ARRAY_A);
                foreach ((array) $orders as $ord) {
                    $meta = !empty($ord['metadata_json']) ? json_decode((string) $ord['metadata_json'], true) : [];
                    if (!is_array($meta)) {
                        $meta = [];
                    }
                    unset(
                        $meta['buyer_name'],
                        $meta['buyer_email'],
                        $meta['buyer_phone'],
                        $meta['buyer_gstin'],
                        $meta['student_email'],
                        $meta['payer_email'],
                        $meta['payer_name']
                    );
                    if (isset($meta['billing']) && is_array($meta['billing'])) {
                        $meta['billing']['buyer_name'] = 'Deleted User #' . $userId;
                        $meta['billing']['buyer_gstin'] = null;
                        unset($meta['billing']['buyer_email'], $meta['billing']['buyer_phone']);
                    }
                    $meta['dpdp_anonymized'] = true;
                    $meta['dpdp_anonymized_at_utc'] = $nowUtc;

                    $upd = $wpdb->update(
                        $fullTable,
                        [
                            'metadata_json' => wp_json_encode($meta),
                            'updated_at'    => $nowUtc,
                        ],
                        ['id' => (int) $ord['id']]
                    );
                    if (is_int($upd) && $upd > 0) {
                        $rowsAnonymized += $upd;
                    }
                }
            } elseif ($mode === 'anonymize_invoices') {
                $invoices = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, payload_json FROM `{$fullTable}` WHERE payer_user_id = %d OR beneficiary_student_id = %d",
                    $userId,
                    $userId
                ), ARRAY_A);
                foreach ((array) $invoices as $inv) {
                    $payload = !empty($inv['payload_json']) ? json_decode((string) $inv['payload_json'], true) : [];
                    if (!is_array($payload)) {
                        $payload = [];
                    }
                    $payload['buyer_name'] = 'Deleted User #' . $userId;
                    $payload['buyer_gstin'] = null;
                    unset($payload['buyer_email'], $payload['buyer_phone'], $payload['beneficiary_name'], $payload['beneficiary_email']);
                    $payload['dpdp_anonymized'] = true;
                    $payload['dpdp_anonymized_at_utc'] = $nowUtc;

                    $upd = $wpdb->update(
                        $fullTable,
                        [
                            'buyer_name'   => 'Deleted User #' . $userId,
                            'buyer_gstin'  => null,
                            'payload_json' => wp_json_encode($payload),
                        ],
                        ['id' => (int) $inv['id']]
                    );
                    if (is_int($upd) && $upd > 0) {
                        $rowsAnonymized += $upd;
                    }
                }
            }
        }

        // Dynamic safety sweep: purge any future user-scoped wp_cnm_* tables added outside the static map
        $liveTables = $wpdb->get_col("SHOW TABLES LIKE '{$wpdb->prefix}cnm_%'");
        foreach ((array) $liveTables as $liveTable) {
            $short = substr((string) $liveTable, strlen($wpdb->prefix));
            if (isset($map[$short])) {
                continue;
            }
            $cols = $wpdb->get_col("SHOW COLUMNS FROM `{$liveTable}`");
            if (!is_array($cols)) {
                continue;
            }
            foreach (['student_id', 'user_id', 'parent_id', 'recipient_id'] as $dynCol) {
                if (in_array($dynCol, $cols, true)) {
                    $deleted = $wpdb->delete($liveTable, [$dynCol => $userId], ['%d']);
                    if (is_int($deleted) && $deleted > 0) {
                        $rowsDeleted += $deleted;
                    }
                    $tablesProcessed++;
                }
            }
        }

        return [
            'tables_defined'  => count($map),
            'tables_checked'  => $tablesProcessed,
            'rows_deleted'    => $rowsDeleted,
            'rows_anonymized' => $rowsAnonymized,
        ];
    }

    /**
     * Register WordPress native Privacy Exporter & Eraser callbacks.
     */
    public static function registerWpPrivacyHooks(): void
    {
        add_filter('wp_privacy_personal_data_exporters', static function (array $exporters): array {
            $exporters['cnm-student-dashboard'] = [
                'exporter_friendly_name' => __('CNM Student Dashboard (DPDP Data Export)', 'cnm-dashboard'),
                'callback'               => [self::class, 'wpPrivacyExporter'],
            ];
            return $exporters;
        });

        add_filter('wp_privacy_personal_data_erasers', static function (array $erasers): array {
            $erasers['cnm-student-dashboard'] = [
                'eraser_friendly_name' => __('CNM Student Dashboard (DPDP Data Eraser)', 'cnm-dashboard'),
                'callback'             => [self::class, 'wpPrivacyEraser'],
            ];
            return $erasers;
        });
    }

    /**
     * WordPress Privacy Personal Data Exporter callback.
     */
    public static function wpPrivacyExporter(string $emailAddress, int $page = 1): array
    {
        $user = get_user_by('email', sanitize_email($emailAddress));
        if (!$user) {
            return ['data' => [], 'done' => true];
        }

        $service = new self();
        $bundle = $service->buildUserDataExport((int) $user->ID, false);

        $exportItems = [
            [
                'group_id'    => 'cnm-account-profile',
                'group_label' => __('CNM Student Profile & DPDP Consents', 'cnm-dashboard'),
                'item_id'     => 'cnm-user-' . (int) $user->ID,
                'data'        => [
                    ['name' => 'Account Profile', 'value' => wp_json_encode($bundle['account'])],
                    ['name' => 'Profile Metadata', 'value' => wp_json_encode($bundle['profile_meta'])],
                    ['name' => 'Consent Ledger', 'value' => wp_json_encode($bundle['consents'])],
                    ['name' => 'Parental Consents', 'value' => wp_json_encode($bundle['parental_consents'])],
                    ['name' => 'Commerce & GST Invoices', 'value' => wp_json_encode($bundle['commerce'])],
                    ['name' => 'Learning & Study Records', 'value' => wp_json_encode($bundle['learning_records'])],
                ],
            ],
        ];

        return [
            'data' => $exportItems,
            'done' => true,
        ];
    }

    /**
     * WordPress Privacy Personal Data Eraser callback.
     */
    public static function wpPrivacyEraser(string $emailAddress, int $page = 1): array
    {
        $user = get_user_by('email', sanitize_email($emailAddress));
        if (!$user) {
            return [
                'items_removed'  => false,
                'items_retained' => false,
                'messages'       => [],
                'done'           => true,
            ];
        }

        $userId = (int) $user->ID;
        $service = new self();
        $result = $service->cleanupUserDataOnDeletion($userId);

        // Scrub CNM personal usermeta
        $metaToDelete = [
            'cnm_mobile_number',
            'cnm_student_dob',
            'cnm_guardian_name',
            'cnm_guardian_email',
            'cnm_nickname',
            'cnm_city_state',
            'cnm_bio_motto',
            'cnm_student_share_code',
        ];
        foreach ($metaToDelete as $mk) {
            delete_user_meta($userId, $mk);
        }

        $messages = [];
        if ($result['rows_anonymized'] > 0) {
            $messages[] = sprintf(
                'Retained %d anonymized financial/GST tax ledger record(s) without personal identifiers to comply with statutory Indian GST retention rules (Section 36, CGST Act 2017).',
                $result['rows_anonymized']
            );
        }

        return [
            'items_removed'  => $result['rows_deleted'] > 0 || $result['rows_anonymized'] > 0,
            'items_retained' => $result['rows_anonymized'] > 0,
            'messages'       => $messages,
            'done'           => true,
        ];
    }
}
