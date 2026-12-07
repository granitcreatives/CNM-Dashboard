<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\Privacy\DpdpComplianceService;
use WP_REST_Request;
use WP_REST_Response;
use Throwable;

/**
 * Legal, India DPDP Act 2023 Privacy Hub, and Verifiable Parental Consent Controller.
 *
 * Serves public statutory/legal pages (/terms, /privacy-policy, /refund-policy, /contact-us),
 * parental consent verification (/parental-consent/{token}), authenticated student Privacy Hub
 * (/dashboard/privacy), and REST endpoints for self-service data export & erasure requests.
 */
class LegalPrivacyController
{
    protected DpdpComplianceService $dpdpService;

    public function __construct(?DpdpComplianceService $dpdpService = null)
    {
        $this->dpdpService = $dpdpService ?? new DpdpComplianceService();
    }

    /**
     * Common legal page context (dark/daylight light mode + Grievance Officer & supplier info).
     */
    protected function baseLegalContext(string $activeSlug): array
    {
        $uid = (int) get_current_user_id();
        $supplierName = defined('CNM_SUPPLIER_LEGAL_NAME') ? (string) constant('CNM_SUPPLIER_LEGAL_NAME') : 'CNM Learning Solutions Private Limited';
        $supplierState = defined('CNM_SUPPLIER_STATE') ? (string) constant('CNM_SUPPLIER_STATE') : 'Maharashtra';
        $supplierGstin = defined('CNM_SUPPLIER_GSTIN') ? (string) constant('CNM_SUPPLIER_GSTIN') : '27AABCC1234D1Z5';
        $supplierAddress = defined('CNM_SUPPLIER_ADDRESS') ? (string) constant('CNM_SUPPLIER_ADDRESS') : 'Suite 402, Knowledge Park, Baner Road, Pune, Maharashtra 411045, India';
        $grievanceOfficer = defined('CNM_GRIEVANCE_OFFICER_NAME') ? (string) constant('CNM_GRIEVANCE_OFFICER_NAME') : 'Data Protection & Grievance Officer, CNM Learning';
        $grievanceEmail = defined('CNM_GRIEVANCE_OFFICER_EMAIL') ? (string) constant('CNM_GRIEVANCE_OFFICER_EMAIL') : 'privacy@cnmlearning.com';
        $supportEmail = defined('CNM_SUPPORT_EMAIL') ? (string) constant('CNM_SUPPORT_EMAIL') : 'support@cnmlearning.com';

        return [
            'activeSlug'       => $activeSlug,
            'currentUserId'    => $uid,
            'isLoggedIn'       => $uid > 0,
            'policyVersion'    => DpdpComplianceService::POLICY_VERSION_PRIVACY,
            'termsVersion'     => DpdpComplianceService::POLICY_VERSION_TERMS,
            'refundVersion'    => DpdpComplianceService::POLICY_VERSION_REFUND,
            'supplierName'     => $supplierName,
            'supplierState'    => $supplierState,
            'supplierGstin'    => $supplierGstin,
            'supplierAddress'  => $supplierAddress,
            'grievanceOfficer' => $grievanceOfficer,
            'grievanceEmail'   => $grievanceEmail,
            'supportEmail'     => $supportEmail,
        ];
    }

    /**
     * GET /terms
     */
    public function showTermsWeb(array $params = []): void
    {
        echo cnm_view('legal/terms', $this->baseLegalContext('terms'));
    }

    /**
     * GET /privacy-policy
     */
    public function showPrivacyPolicyWeb(array $params = []): void
    {
        echo cnm_view('legal/privacy-policy', $this->baseLegalContext('privacy-policy'));
    }

    /**
     * GET /refund-policy
     */
    public function showRefundPolicyWeb(array $params = []): void
    {
        echo cnm_view('legal/refund-policy', $this->baseLegalContext('refund-policy'));
    }

    /**
     * GET /contact-us
     */
    public function showContactUsWeb(array $params = []): void
    {
        echo cnm_view('legal/contact-us', $this->baseLegalContext('contact-us'));
    }

    /**
     * GET/POST /parental-consent/{token}
     */
    public function showParentalConsentWeb(array $params = []): void
    {
        $rawToken = sanitize_text_field((string) ($params['token'] ?? ''));
        $record = $this->dpdpService->getParentalConsentByToken($rawToken);
        $studentName = '';
        if ($record && !empty($record['student_id'])) {
            $stu = get_userdata((int) $record['student_id']);
            $studentName = $stu ? (string) $stu->display_name : ('Student #' . (int) $record['student_id']);
        }

        $actionResult = null;
        $error = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!isset($_POST['cnm_parental_consent_nonce']) || !wp_verify_nonce((string) $_POST['cnm_parental_consent_nonce'], 'cnm_parental_consent_action')) {
                $error = 'Security verification failed. Please reload the page and try again.';
            } else {
                $decision = sanitize_key((string) ($_POST['decision'] ?? 'verify'));
                if (!in_array($decision, ['verify', 'revoke'], true)) {
                    $decision = 'verify';
                }
                try {
                    $actionResult = $this->dpdpService->verifyParentalConsent($rawToken, $decision, [
                        'guardian_declaration' => !empty($_POST['guardian_confirm']) ? 'confirmed' : 'submitted',
                    ]);
                    if (empty($actionResult['success'])) {
                        $error = (string) ($actionResult['error'] ?? 'Could not process parental consent decision.');
                    }
                    $record = $this->dpdpService->getParentalConsentByToken($rawToken);
                } catch (Throwable $e) {
                    $error = 'Unable to process parental consent request right now.';
                }
            }
        }

        echo cnm_view('legal/parental-consent', array_merge($this->baseLegalContext('parental-consent'), [
            'rawToken'     => $rawToken,
            'record'       => $record,
            'studentName'  => $studentName,
            'actionResult' => $actionResult,
            'error'        => $error,
        ]));
    }

    /**
     * GET /dashboard/privacy
     * Authenticated student/user DPDP Privacy Hub: Export JSON, Request Erasure, Consent History.
     */
    public function showPrivacyHubWeb(array $params = []): void
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            wp_redirect(home_url('/login?redirect_to=' . rawurlencode(home_url('/dashboard/privacy'))));
            exit;
        }

        $user = get_userdata($userId);
        $dob = (string) get_user_meta($userId, 'cnm_student_dob', true);
        $isMinor = DpdpComplianceService::isMinor($dob);
        $parentalConsent = $this->dpdpService->getLatestParentalConsentForStudent($userId);
        $consents = $this->dpdpService->getUserConsents($userId, 50);
        $requests = $this->dpdpService->getUserPrivacyRequests($userId, 30);

        echo cnm_view('legal/student-privacy-hub', array_merge($this->baseLegalContext('privacy-hub'), [
            'user'             => $user,
            'studentDob'       => $dob,
            'isMinor'          => $isMinor,
            'parentalConsent'  => $parentalConsent,
            'consents'         => $consents,
            'privacyRequests'  => $requests,
            'restNonce'        => wp_create_nonce('wp_rest'),
            'restBaseUrl'      => rest_url('cnm-dashboard/v1/privacy'),
        ]));
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/privacy/summary
     */
    public function getPrivacySummaryRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Authentication required.'], 401);
        }

        $dob = (string) get_user_meta($userId, 'cnm_student_dob', true);
        return new WP_REST_Response([
            'success'          => true,
            'user_id'          => $userId,
            'is_minor'         => DpdpComplianceService::isMinor($dob),
            'parental_consent' => $this->dpdpService->getLatestParentalConsentForStudent($userId),
            'consents'         => $this->dpdpService->getUserConsents($userId, 50),
            'privacy_requests' => $this->dpdpService->getUserPrivacyRequests($userId, 30),
        ], 200);
    }

    /**
     * GET / POST /wp-json/cnm-dashboard/v1/privacy/export
     */
    public function exportMyDataRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Authentication required.'], 401);
        }

        try {
            $bundle = $this->dpdpService->buildUserDataExport($userId, true);
            return new WP_REST_Response([
                'success' => true,
                'export'  => $bundle,
            ], 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Could not generate personal data export.',
            ], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/privacy/erasure-request
     */
    public function requestErasureRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Authentication required.'], 401);
        }

        $reqType = sanitize_key((string) ($request->get_param('request_type') ?: 'erasure'));
        if (!in_array($reqType, ['erasure', 'correction'], true)) {
            $reqType = 'erasure';
        }
        $notes = sanitize_textarea_field((string) ($request->get_param('notes') ?: $request->get_param('reason') ?: ''));

        try {
            $record = $this->dpdpService->createPrivacyRequest($userId, $reqType, $notes, 'pending');
            return new WP_REST_Response([
                'success' => true,
                'request' => $record,
                'message' => !empty($record['already_pending'])
                    ? 'An erasure request is already pending review by our Data Protection Officer.'
                    : 'Your DPDP privacy request has been logged and will be processed within 72 hours.',
            ], !empty($record['already_pending']) ? 200 : 201);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'Failed to submit privacy request.',
            ], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/privacy/consent
     */
    public function recordConsentRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Authentication required.'], 401);
        }

        $consentType = sanitize_key((string) $request->get_param('consent_type'));
        $policyVersion = sanitize_text_field((string) ($request->get_param('policy_version') ?: DpdpComplianceService::POLICY_VERSION_PRIVACY));
        $accepted = (bool) ($request->get_param('accepted') ?? true);

        if ($consentType === '') {
            return new WP_REST_Response(['success' => false, 'error' => 'consent_type is required.'], 400);
        }

        try {
            $id = $this->dpdpService->recordConsent($userId, $consentType, $policyVersion, $accepted);
            return new WP_REST_Response([
                'success'    => true,
                'consent_id' => $id,
            ], 201);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => 'Failed to record consent.'], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/privacy/parental-consent/resend
     */
    public function resendParentalConsentRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = (int) get_current_user_id();
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Authentication required.'], 401);
        }

        $dob = sanitize_text_field((string) ($request->get_param('student_dob') ?: get_user_meta($userId, 'cnm_student_dob', true)));
        $guardianName = sanitize_text_field((string) ($request->get_param('guardian_name') ?: get_user_meta($userId, 'cnm_guardian_name', true)));
        $guardianEmail = sanitize_email((string) ($request->get_param('guardian_email') ?: get_user_meta($userId, 'cnm_guardian_email', true)));
        $guardianPhone = sanitize_text_field((string) ($request->get_param('guardian_phone') ?: ''));

        if (DpdpComplianceService::normalizeDob($dob) === null) {
            return new WP_REST_Response(['success' => false, 'error' => 'A valid date of birth (YYYY-MM-DD) is required.'], 422);
        }
        if (mb_strlen($guardianName) < 2 || !is_email($guardianEmail)) {
            return new WP_REST_Response(['success' => false, 'error' => 'Valid guardian name and email address are required.'], 422);
        }

        try {
            $created = $this->dpdpService->createParentalConsentRequest($userId, $dob, $guardianName, $guardianEmail, $guardianPhone ?: null, true);
            return new WP_REST_Response([
                'success'    => true,
                'request_id' => $created['id'],
                'status'     => $created['status'],
                'expires_at' => $created['expires_at'],
                'message'    => 'A fresh 72-hour parental consent verification link has been sent to the guardian email.',
            ], 201);
        } catch (Throwable $e) {
            return new WP_REST_Response(['success' => false, 'error' => 'Could not dispatch parental consent email.'], 500);
        }
    }
}
