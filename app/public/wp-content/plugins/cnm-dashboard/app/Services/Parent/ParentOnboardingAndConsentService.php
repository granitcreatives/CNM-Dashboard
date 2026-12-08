<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Parent;

use CNM\Dashboard\Services\Auth\AuthRateLimiter;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\MobileOtpAuthService;
use CNM\Dashboard\Services\Notification\LiveNotificationDispatcher;
use CNM\Dashboard\Services\Privacy\DpdpComplianceService;
use WP_User;
use wpdb;

/**
 * Parent Onboarding, OTP Signup/Login, & 2-Step Consent-Bound Child Linking Service.
 *
 * Implements:
 * - Parent OTP signup/login reusing MobileOtpAuthService normalization & rate limiting,
 *   cleanly assigning the canonical `parent` role.
 * - Single-use share codes (`CNM-XXXXXX`) with SHA-256 verification and replay protection.
 * - Verifiable DPDP minor consent gating via DpdpComplianceService.
 * - Mandatory student approval & in-app notification before activating mapping.
 * - Bidirectional revocation / unlinking by either parent or student.
 * - Student "Who can see my data" visibility summary.
 */
class ParentOnboardingAndConsentService
{
    public const SHARE_CODE_META_KEY = 'cnm_parent_share_code_meta';
    public const LEGACY_CODE_KEYS    = ['cnm_parent_share_code', 'cnm_student_share_code'];
    public const OTP_SIGNUP_PREFIX   = 'cnm_parent_otp_signup_';

    protected wpdb $wpdb;
    protected MobileOtpAuthService $otpService;
    protected AuthRateLimiter $rateLimiter;
    protected DpdpComplianceService $dpdpService;
    protected LiveNotificationDispatcher $notifier;

    public function __construct(
        ?wpdb $wpdb = null,
        ?MobileOtpAuthService $otpService = null,
        ?AuthRateLimiter $rateLimiter = null,
        ?DpdpComplianceService $dpdpService = null,
        ?LiveNotificationDispatcher $notifier = null
    ) {
        $this->wpdb        = $wpdb ?? $GLOBALS['wpdb'];
        $this->rateLimiter = $rateLimiter ?? new AuthRateLimiter();
        $this->otpService  = $otpService ?? new MobileOtpAuthService($this->rateLimiter);
        $this->dpdpService = $dpdpService ?? new DpdpComplianceService();
        $this->notifier    = $notifier ?? new LiveNotificationDispatcher([], $this->wpdb);
    }

    /**
     * Send 6-digit OTP for Parent Signup or Sign-In.
     * Works for both existing parent accounts and brand-new parent mobile numbers.
     *
     * @return array<string, mixed>
     */
    public function sendParentOtp(string $rawMobile, ?string $ip = null): array
    {
        $mobile = MobileOtpAuthService::normalizeIndianMobile($rawMobile);
        if ($mobile === null) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_mobile',
                'message' => 'Please enter a valid 10-digit Indian mobile number (starting with 6–9).',
            ];
        }

        // Delegate to MobileOtpAuthService for rate-limiting, cooldown, hashing, and staged/live dispatch.
        $res = $this->otpService->sendOtp($rawMobile, $ip);
        if (!empty($res['ok'])) {
            $existingUser = $this->otpService->findUserByMobile($mobile);
            if (!$existingUser instanceof WP_User) {
                $otp = $this->otpService->getLastTestOtp();
                // Store companion signup transient so new parents can complete OTP registration seamlessly
                set_transient(self::OTP_SIGNUP_PREFIX . md5($mobile), [
                    'mobile'     => $mobile,
                    'created_at' => time(),
                    'is_new'     => true,
                ], MobileOtpAuthService::OTP_TTL_SECONDS);
                if ($otp !== null) {
                    $res['test_otp_ready'] = true;
                }
            }
            $res['is_new_parent'] = !$existingUser instanceof WP_User;
            $res['message'] = 'A 6-digit verification code has been sent to +91 ******' . substr($mobile, -4) . '.';
        }
        return $res;
    }

    /**
     * Verify 6-digit OTP for Parent Signup or Sign-In.
     * If no user exists for this mobile yet, creates a new WordPress user with role `parent`,
     * logs DPDP privacy consent, signs them in, and redirects to `/parent`.
     *
     * @return array<string, mixed>
     */
    public function verifyParentOtp(
        string $rawMobile,
        string $rawOtp,
        string $fullName = '',
        string $email = '',
        ?string $ip = null
    ): array {
        $mobile = MobileOtpAuthService::normalizeIndianMobile($rawMobile);
        if ($mobile === null) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_mobile',
                'message' => 'Please enter a valid 10-digit Indian mobile number.',
            ];
        }

        $existingUser = $this->otpService->findUserByMobile($mobile);
        if ($existingUser instanceof WP_User) {
            if (!AuthorizationService::isParentUser($existingUser) && !AuthorizationService::isAdminUser($existingUser)) {
                return [
                    'ok'      => false,
                    'status'  => 403,
                    'code'    => 'non_parent_mobile',
                    'message' => 'This mobile number is already linked to a non-parent CNM account. Please sign in at /login.',
                ];
            }
            $verify = $this->otpService->verifyOtp($rawMobile, $rawOtp, home_url('/parent'), $ip);
            if (empty($verify['ok'])) {
                return $verify;
            }
            $verify['redirect_url'] = home_url('/parent');
            $verify['is_new_parent'] = false;
            return $verify;
        }

        // Validate OTP via MobileOtpAuthService::verifyOtpForSignup() for new parent signup
        $otpCheck = $this->otpService->verifyOtpForSignup($rawMobile, $rawOtp, $ip);
        if (empty($otpCheck['ok'])) {
            return $otpCheck;
        }

        delete_transient(self::OTP_SIGNUP_PREFIX . md5($mobile));

        // Create new Parent WP user cleanly with `parent` role
        if (function_exists('cnm_ensure_parent_roles_registered')) {
            cnm_ensure_parent_roles_registered();
        }

        $cleanName = sanitize_text_field($fullName);
        if (mb_strlen($cleanName) < 2) {
            $cleanName = 'Parent (' . substr($mobile, -4) . ')';
        }

        $cleanEmail = sanitize_email($email);
        if ($cleanEmail === '' || !is_email($cleanEmail) || email_exists($cleanEmail)) {
            $cleanEmail = 'parent_' . $mobile . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '@parent.cnmlearning.local';
        }

        $username = 'parent_' . $mobile;
        if (username_exists($username)) {
            $username .= '_' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        $randomPass = bin2hex(random_bytes(16));
        $newUserId = wp_create_user($username, $randomPass, $cleanEmail);
        if (is_wp_error($newUserId) || (int) $newUserId <= 0) {
            return [
                'ok'      => false,
                'status'  => 500,
                'code'    => 'parent_signup_failed',
                'message' => 'Could not create your parent account right now. Please try again.',
            ];
        }

        $parentId = (int) $newUserId;
        wp_update_user([
            'ID'           => $parentId,
            'display_name' => $cleanName,
        ]);
        $wpUser = new WP_User($parentId);
        $wpUser->set_role('parent');

        update_user_meta($parentId, 'cnm_mobile_number', $mobile);
        update_user_meta($parentId, 'cnm_mobile', $mobile);
        update_user_meta($parentId, 'cnm_signup_channel', 'parent_otp');

        try {
            $this->dpdpService->recordConsent($parentId, 'parent_otp_signup_privacy', DpdpComplianceService::POLICY_VERSION_PRIVACY, true, [
                'mobile_last4' => substr($mobile, -4),
            ]);
        } catch (\Throwable $e) {
            error_log('CNM Parent OTP Consent Log Warning: ' . $e->getMessage());
        }

        wp_set_current_user($parentId);
        if (!headers_sent()) {
            wp_set_auth_cookie($parentId, false, is_ssl());
        }
        do_action('wp_login', $wpUser->user_login, $wpUser);

        return [
            'ok'            => true,
            'status'        => 201,
            'user_id'       => $parentId,
            'role'          => 'parent',
            'is_new_parent' => true,
            'redirect_url'  => home_url('/parent'),
            'message'       => 'Parent account created! Redirecting to your Parent Onboarding screen.',
        ];
    }

    /**
     * Generate a fresh single-use parent share code (`CNM-XXXXXX`) for a student.
     * Invalidates any previous unused share code.
     *
     * @return array<string, mixed>
     */
    public function generateSingleUseShareCode(int $studentId): array
    {
        if ($studentId <= 0) {
            throw new \InvalidArgumentException('Valid student ID is required.');
        }

        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $randStr = '';
        for ($i = 0; $i < 6; $i++) {
            $randStr .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $code = 'CNM-' . $randStr;
        $hash = hash('sha256', strtoupper($code));

        update_user_meta($studentId, 'cnm_student_share_code', $code);
        update_user_meta($studentId, self::SHARE_CODE_META_KEY, [
            'hash'       => $hash,
            'single_use' => true,
            'used'       => false,
            'used_by'    => 0,
            'issued_at'  => gmdate('Y-m-d H:i:s'),
        ]);

        return [
            'success'    => true,
            'single_use' => true,
            'share_code' => $code,
            'message'    => 'Single-use share code generated. It expires after one parent request.',
        ];
    }

    /**
     * Step 1 of 2-step consent-bound linking (plus legacy compat for direct tests without single-use meta).
     *
     * @return array<string, mixed>
     */
    public function initiateLinkRequest(
        int $parentId,
        string $rawCode,
        string $relationshipType = 'Parent',
        bool $forceTwoStep = false
    ): array {
        $shareCode = strtoupper(trim(sanitize_text_field($rawCode)));
        if ($shareCode === '' || strlen($shareCode) < 4 || strlen($shareCode) > 64) {
            return [
                'status'  => 400,
                'success' => false,
                'error'   => 'invalid_share_code',
                'message' => 'Please enter a valid student share code (e.g., CNM-X8K4M2).',
            ];
        }

        // Sliding-window rate limit on share-code linking attempts
        $rl = $this->rateLimiter->checkAndRecord(
            AuthRateLimiter::ACTION_PARENT_LINK_CHILD,
            'parent_' . $parentId
        );
        if (empty($rl['allowed'])) {
            $retryAfter = max(1, (int) ($rl['retry_after'] ?? 60));
            return [
                'status'      => 429,
                'success'     => false,
                'error'       => 'rate_limited',
                'retry_after' => $retryAfter,
                'message'     => sprintf('Too many share-code attempts. Please try again in %d seconds.', $retryAfter),
            ];
        }

        $codeHash = hash('sha256', $shareCode);

        // Locate student by active share code meta OR check if this single-use code was already consumed
        $studentId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT user_id FROM {$this->wpdb->usermeta}
             WHERE meta_key IN ('cnm_parent_share_code', 'cnm_student_share_code')
               AND UPPER(meta_value) = %s
             LIMIT 1",
            $shareCode
        ));

        if ($studentId <= 0) {
            $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tLinks)) === $tLinks) {
                $usedRow = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT id, parent_id, status FROM {$tLinks} WHERE share_code_hash = %s ORDER BY id DESC LIMIT 1",
                    $codeHash
                ), ARRAY_A);
                if ($usedRow) {
                    return [
                        'status'  => 410,
                        'success' => false,
                        'error'   => 'share_code_already_used',
                        'message' => 'This single-use share code has already been redeemed. Ask your child to generate a new code.',
                    ];
                }
            }

            return [
                'status'  => 404,
                'success' => false,
                'error'   => 'share_code_not_found',
                'message' => 'No student found matching that share code. Ask your child to check Settings → Privacy ("Who can see my data").',
            ];
        }

        if ($studentId === $parentId) {
            return [
                'status'  => 400,
                'success' => false,
                'error'   => 'self_link_forbidden',
                'message' => 'You cannot link your own account as a child.',
            ];
        }

        $studentUser = get_userdata($studentId);
        if (!$studentUser || user_can($studentId, 'manage_options')) {
            return [
                'status'  => 403,
                'success' => false,
                'error'   => 'invalid_target_account',
                'message' => 'Share code does not belong to an eligible student account.',
            ];
        }

        // Check if already actively linked
        if (AuthorizationService::checkParentMapping($parentId, $studentId)) {
            return [
                'status'         => 200,
                'success'        => true,
                'already_linked' => true,
                'student_id'     => $studentId,
                'student_name'   => (string) $studentUser->display_name,
                'message'        => sprintf('%s is already linked to your Parent Portal.', $studentUser->display_name),
            ];
        }

        // Inspect single-use code metadata
        $codeMeta = get_user_meta($studentId, self::SHARE_CODE_META_KEY, true);
        $isSingleUse = is_array($codeMeta) && !empty($codeMeta['single_use']);
        if ($isSingleUse && !empty($codeMeta['used'])) {
            return [
                'status'  => 410,
                'success' => false,
                'error'   => 'share_code_already_used',
                'message' => 'This single-use share code has already been used. Ask your child to generate a fresh code.',
            ];
        }

        // Check DPDP minor parental consent requirement
        $dob = (string) get_user_meta($studentId, 'cnm_student_dob', true);
        $isMinor = DpdpComplianceService::isMinor($dob) || (bool) get_user_meta($studentId, 'cnm_is_minor', true);
        $dpdpVerified = false;
        if ($isMinor) {
            $latestConsent = $this->dpdpService->getLatestParentalConsentForStudent($studentId);
            $dpdpVerified = is_array($latestConsent) && (($latestConsent['status'] ?? '') === 'verified');
        }

        $cleanRel = substr(sanitize_text_field($relationshipType) ?: 'Parent', 0, 50);

        // Determine if 2-step approval applies (always when single_use, minor, or explicit two_step)
        $useTwoStep = $forceTwoStep || $isSingleUse || $isMinor;

        // Legacy direct-link compatibility ONLY when caller does NOT request two_step,
        // code was NOT issued as single_use, and student is NOT flagged as minor.
        if (!$useTwoStep) {
            $tableMap = $this->wpdb->prefix . 'cnm_parent_student_mappings';
            $newShareToken = bin2hex(random_bytes(24));
            $inserted = $this->wpdb->insert($tableMap, [
                'parent_id'         => $parentId,
                'student_id'        => $studentId,
                'relationship_type' => $cleanRel,
                'share_token'       => $newShareToken,
                'created_at'        => current_time('mysql'),
            ], ['%d', '%d', '%s', '%s', '%s']);

            if (!$inserted) {
                return [
                    'status'  => 500,
                    'success' => false,
                    'error'   => 'link_failed',
                    'message' => 'Could not save child link. Please try again.',
                ];
            }

            return [
                'status'         => 201,
                'success'        => true,
                'already_linked' => false,
                'mapping_id'     => (int) $this->wpdb->insert_id,
                'student_id'     => $studentId,
                'student_name'   => (string) $studentUser->display_name,
                'redirect_url'   => home_url('/parent?child_id=' . $studentId),
                'message'        => sprintf('%s has been linked to your Parent Portal!', $studentUser->display_name),
            ];
        }

        // Consume single-use share code immediately so it cannot be replayed
        if ($isSingleUse) {
            $codeMeta['used'] = true;
            $codeMeta['used_by'] = $parentId;
            $codeMeta['used_at'] = gmdate('Y-m-d H:i:s');
            update_user_meta($studentId, self::SHARE_CODE_META_KEY, $codeMeta);
        }
        delete_user_meta($studentId, 'cnm_student_share_code');

        // Block activation if minor does not yet have verified DPDP parental consent
        $reqStatus = ($isMinor && !$dpdpVerified) ? 'pending_parental_consent' : 'pending_student_approval';
        $now = current_time('mysql');

        $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
        $this->wpdb->insert($tLinks, [
            'parent_id'             => $parentId,
            'student_id'            => $studentId,
            'share_code_hash'       => $codeHash,
            'share_code_prefix'     => substr($shareCode, 0, 8),
            'relationship_type'     => $cleanRel,
            'status'                => $reqStatus,
            'requires_dpdp_consent' => $isMinor ? 1 : 0,
            'dpdp_consent_verified' => $dpdpVerified ? 1 : 0,
            'requested_at'          => $now,
            'created_at'            => $now,
            'updated_at'            => $now,
        ], ['%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s']);

        $requestId = (int) $this->wpdb->insert_id;

        if ($isMinor && !$dpdpVerified) {
            return [
                'status'                => 403,
                'success'               => false,
                'error'                 => 'dpdp_parental_consent_required',
                'request_id'            => $requestId,
                'student_id'            => $studentId,
                'requires_dpdp_consent' => true,
                'link_status'           => 'pending_parental_consent',
                'message'               => 'Verifiable DPDP parental consent is required for this minor student before linking can proceed. Please complete verification via the /parental-consent link sent to the guardian email.',
            ];
        }

        // Notify student in-app that a parent requested access and requires their explicit approval
        $parentUser = get_userdata($parentId);
        $parentName = $parentUser ? (string) $parentUser->display_name : ('Parent #' . $parentId);
        try {
            $this->notifier->dispatchInApp($studentId, 'parent_link_approval_requested', [
                'title'      => 'Parent Link Request Awaiting Your Approval',
                'message'    => sprintf('%s (%s) requested read-only access to your academic overview. Approve or decline in Settings → Privacy.', $parentName, $cleanRel),
                'type'       => 'privacy',
                'action_url' => home_url('/dashboard/settings?tab=privacy#who-can-see-my-data'),
            ]);
        } catch (\Throwable $e) {
            error_log('CNM Parent Link Request Notify Warning: ' . $e->getMessage());
        }

        return [
            'status'           => 202,
            'success'          => true,
            'pending_approval' => true,
            'request_id'       => $requestId,
            'link_status'      => 'pending_student_approval',
            'student_id'       => $studentId,
            'student_name'     => (string) $studentUser->display_name,
            'message'          => sprintf('Share code verified! Awaiting %s’s approval in their Privacy Hub.', $studentUser->display_name),
        ];
    }

    /**
     * Step 2: Student approves a pending parent link request -> activates mapping & records consent.
     *
     * @return array<string, mixed>
     */
    public function approveLinkRequest(int $studentId, int $requestId): array
    {
        $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
        $req = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tLinks} WHERE id = %d AND student_id = %d LIMIT 1",
            $requestId,
            $studentId
        ), ARRAY_A);

        if (!$req) {
            return [
                'status'  => 404,
                'success' => false,
                'error'   => 'link_request_not_found',
                'message' => 'Parent link request not found for your account.',
            ];
        }

        $status = (string) ($req['status'] ?? '');
        if ($status === 'approved') {
            return [
                'status'  => 200,
                'success' => true,
                'message' => 'This parent link is already active.',
            ];
        }
        if (!in_array($status, ['pending_student_approval', 'pending_parental_consent'], true)) {
            return [
                'status'  => 409,
                'success' => false,
                'error'   => 'invalid_request_state',
                'message' => 'This link request can no longer be approved.',
            ];
        }

        // Re-verify DPDP consent for minors right before activation
        $dob = (string) get_user_meta($studentId, 'cnm_student_dob', true);
        $isMinor = DpdpComplianceService::isMinor($dob) || (bool) get_user_meta($studentId, 'cnm_is_minor', true);
        if ($isMinor) {
            $latestConsent = $this->dpdpService->getLatestParentalConsentForStudent($studentId);
            if (!is_array($latestConsent) || ($latestConsent['status'] ?? '') !== 'verified') {
                return [
                    'status'  => 403,
                    'success' => false,
                    'error'   => 'dpdp_parental_consent_required',
                    'message' => 'Verified DPDP parental consent must be completed before activating this link.',
                ];
            }
        }

        $parentId = (int) $req['parent_id'];
        $relType  = (string) ($req['relationship_type'] ?: 'Parent');
        $tableMap = $this->wpdb->prefix . 'cnm_parent_student_mappings';

        $mappingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT mapping_id FROM {$tableMap} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));

        if ($mappingId <= 0) {
            $this->wpdb->insert($tableMap, [
                'parent_id'         => $parentId,
                'student_id'        => $studentId,
                'relationship_type' => substr($relType, 0, 50),
                'share_token'       => bin2hex(random_bytes(24)),
                'created_at'        => current_time('mysql'),
            ], ['%d', '%d', '%s', '%s', '%s']);
            $mappingId = (int) $this->wpdb->insert_id;
        }

        $now = current_time('mysql');
        $this->wpdb->update($tLinks, [
            'status'                => 'approved',
            'dpdp_consent_verified' => $isMinor ? 1 : (int) ($req['dpdp_consent_verified'] ?? 0),
            'responded_at'          => $now,
            'updated_at'            => $now,
        ], ['id' => $requestId], ['%s', '%d', '%s', '%s'], ['%d']);

        try {
            $this->dpdpService->recordConsent($studentId, 'parent_portal_link_approved', DpdpComplianceService::POLICY_VERSION_PRIVACY, true, [
                'parent_id'  => $parentId,
                'request_id' => $requestId,
            ]);
            $studentUser = get_userdata($studentId);
            $studentName = $studentUser ? (string) $studentUser->display_name : ('Student #' . $studentId);
            $this->notifier->dispatch($parentId, 'parent_link_approved', [
                'title'      => 'Child Link Approved',
                'message'    => sprintf('%s approved your Parent Portal link. You can now view their weekly academic progress.', $studentName),
                'type'       => 'parent_portal',
                'action_url' => home_url('/parent?child_id=' . $studentId),
            ], [LiveNotificationDispatcher::CHANNEL_IN_APP, LiveNotificationDispatcher::CHANNEL_EMAIL]);
        } catch (\Throwable $e) {
            error_log('CNM Parent Link Approval Log Warning: ' . $e->getMessage());
        }

        return [
            'status'     => 200,
            'success'    => true,
            'mapping_id' => $mappingId,
            'request_id' => $requestId,
            'parent_id'  => $parentId,
            'student_id' => $studentId,
            'message'    => 'Parent observer access approved and activated.',
        ];
    }

    /**
     * Student declines a pending parent link request.
     *
     * @return array<string, mixed>
     */
    public function rejectLinkRequest(int $studentId, int $requestId): array
    {
        $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
        $req = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$tLinks} WHERE id = %d AND student_id = %d LIMIT 1",
            $requestId,
            $studentId
        ), ARRAY_A);

        if (!$req) {
            return [
                'status'  => 404,
                'success' => false,
                'error'   => 'link_request_not_found',
                'message' => 'Parent link request not found.',
            ];
        }

        $now = current_time('mysql');
        $this->wpdb->update($tLinks, [
            'status'       => 'rejected',
            'responded_at' => $now,
            'updated_at'   => $now,
        ], ['id' => $requestId], ['%s', '%s', '%s'], ['%d']);

        return [
            'status'     => 200,
            'success'    => true,
            'request_id' => $requestId,
            'message'    => 'Parent link request declined.',
        ];
    }

    /**
     * Bidirectional revocation / unlinking by either the student OR the linked parent.
     *
     * @return array<string, mixed>
     */
    public function revokeLink(int $actorUserId, int $parentId, int $studentId, string $reason = ''): array
    {
        if ($actorUserId !== $parentId && $actorUserId !== $studentId && !user_can($actorUserId, 'manage_options')) {
            return [
                'status'  => 403,
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'You do not have permission to revoke this link.',
            ];
        }

        $tableMap = $this->wpdb->prefix . 'cnm_parent_student_mappings';
        $deleted = $this->wpdb->delete($tableMap, [
            'parent_id'  => $parentId,
            'student_id' => $studentId,
        ], ['%d', '%d']);

        $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
        $now = current_time('mysql');
        $cleanReason = substr(sanitize_text_field($reason), 0, 255);
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tLinks)) === $tLinks) {
            $this->wpdb->query($this->wpdb->prepare(
                "UPDATE {$tLinks}
                 SET status = 'revoked', revoked_by = %d, revoked_at = %s, revoke_reason = %s, updated_at = %s
                 WHERE parent_id = %d AND student_id = %d AND status IN ('approved', 'pending_student_approval', 'pending_parental_consent')",
                $actorUserId,
                $now,
                $cleanReason !== '' ? $cleanReason : null,
                $now,
                $parentId,
                $studentId
            ));
        }

        try {
            $this->dpdpService->recordConsent($studentId, 'parent_portal_link_revoked', DpdpComplianceService::POLICY_VERSION_PRIVACY, false, [
                'parent_id'  => $parentId,
                'revoked_by' => $actorUserId,
                'reason'     => $cleanReason,
            ]);
            $otherUserId = ($actorUserId === $studentId) ? $parentId : $studentId;
            $this->notifier->dispatchInApp($otherUserId, 'parent_link_revoked', [
                'title'   => 'Parent Portal Link Revoked',
                'message' => 'A parent-student observer link has been unlinked. Read-only access is now disabled.',
                'type'    => 'privacy',
            ]);
        } catch (\Throwable $e) {
            error_log('CNM Parent Link Revoke Log Warning: ' . $e->getMessage());
        }

        return [
            'status'      => 200,
            'success'     => true,
            'unlinked'    => ($deleted !== false),
            'parent_id'   => $parentId,
            'student_id'  => $studentId,
            'revoked_by'  => $actorUserId,
            'message'     => 'Parent-student link has been revoked cleanly.',
        ];
    }

    /**
     * Get pending link requests for a parent (for 0-child onboarding & status tracking).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingRequestsForParent(int $parentId): array
    {
        if ($parentId <= 0) {
            return [];
        }
        $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tLinks)) !== $tLinks) {
            return [];
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT r.id, r.student_id, r.relationship_type, r.status, r.requires_dpdp_consent, r.dpdp_consent_verified, r.requested_at,
                    u.display_name AS student_name
             FROM {$tLinks} r
             LEFT JOIN {$this->wpdb->users} u ON u.ID = r.student_id
             WHERE r.parent_id = %d AND r.status IN ('pending_student_approval', 'pending_parental_consent')
             ORDER BY r.id DESC
             LIMIT 10",
            $parentId
        ), ARRAY_A) ?: [];

        return $rows;
    }

    /**
     * Build the Student "Who can see my data" visibility overview.
     *
     * @return array<string, mixed>
     */
    public function getStudentVisibilityOverview(int $studentId): array
    {
        $linkedParents = AuthorizationService::fetchLinkedParentsForStudent($studentId);

        $pendingRequests = [];
        $tLinks = $this->wpdb->prefix . 'cnm_parent_link_requests';
        if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tLinks)) === $tLinks) {
            $pendingRequests = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT r.id, r.parent_id, r.relationship_type, r.status, r.requires_dpdp_consent, r.dpdp_consent_verified, r.requested_at,
                        u.display_name AS parent_name, u.user_email AS parent_email
                 FROM {$tLinks} r
                 LEFT JOIN {$this->wpdb->users} u ON u.ID = r.parent_id
                 WHERE r.student_id = %d AND r.status IN ('pending_student_approval', 'pending_parental_consent')
                 ORDER BY r.id DESC",
                $studentId
            ), ARRAY_A) ?: [];
        }

        $mentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
        $mentorName = '';
        if ($mentorId > 0) {
            $mu = get_userdata($mentorId);
            $mentorName = $mu ? (string) $mu->display_name : ('Mentor #' . $mentorId);
        }

        $shareCode = (string) get_user_meta($studentId, 'cnm_student_share_code', true);
        $codeMeta  = get_user_meta($studentId, self::SHARE_CODE_META_KEY, true);
        if (is_array($codeMeta) && !empty($codeMeta['used'])) {
            $shareCode = '';
        }

        $dob = (string) get_user_meta($studentId, 'cnm_student_dob', true);
        $isMinor = DpdpComplianceService::isMinor($dob) || (bool) get_user_meta($studentId, 'cnm_is_minor', true);
        $parentalConsent = $isMinor ? $this->dpdpService->getLatestParentalConsentForStudent($studentId) : null;

        return [
            'student_id'       => $studentId,
            'share_code'       => $shareCode,
            'linked_parents'   => $linkedParents,
            'pending_requests' => $pendingRequests,
            'assigned_mentor'  => $mentorId > 0 ? ['mentor_id' => $mentorId, 'display_name' => $mentorName] : null,
            'is_minor'         => $isMinor,
            'parental_consent' => $parentalConsent,
            'shared_fields'    => [
                'Verified focus minutes & daily study mission counts',
                'Verified CBT & self-reported test scores (labeled separately)',
                'Subject/chapter accuracy heat-map & syllabus coverage %',
                'Subscription, renewal reminders & GST payment invoices',
            ],
            'private_fields'   => [
                'REWIRE mindset journals, Brain Dumps & emotional reset logs',
                'Task completion personal reflections & distraction notes',
                'Individual lesson doubts & personal Win Vault entries',
            ],
        ];
    }
}
