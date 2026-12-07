<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Commerce\OfferCatalog;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Commerce\StudentTrialService;
use CNM\Dashboard\Services\Commerce\StudentUpgradePersuasionService;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Student Free Trial & Pro Upgrade Hub Controller
 *
 * Handles:
 * - Web route: GET /dashboard/upgrade
 * - REST route: GET /wp-json/cnm-dashboard/v1/student/trial/status
 * - REST route: POST /wp-json/cnm-dashboard/v1/student/trial/start
 *
 * Enforces strict authentication, nonce verification, cross-student IDOR checks,
 * and read-only observer protection.
 */
class StudentTrialController {
    protected ?AuthorizationService $auth;
    protected ?EntitlementRepository $entitlementRepo;
    protected View $view;

    public function __construct(
        ?AuthorizationService $auth = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?View $view = null
    ) {
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : new View(CNM_DASHBOARD_DIR . 'templates'));
    }

    /**
     * Web Route: GET /dashboard/upgrade
     */
    public function showUpgradeWeb(): string {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/upgrade'));
            exit;
        }

        $targetStudentId = $currentUserId;
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        if ($isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            $switched = (int) $_COOKIE['cnm_admin_switched_student_id'];
            if ($switched > 0) {
                $targetStudentId = $switched;
            }
        }

        $trialStatus = cnm_get_student_trial_status($targetStudentId);
        $activeOffers = OfferCatalog::getActiveOffers();

        // Entitlements summary
        $programs = [
            'reconnect' => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_RECONNECT),
            'reinforce' => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REINFORCE),
            'refocus'   => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REFOCUS),
            'rewire'    => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REWIRE),
            'rise'      => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_RISE),
            'full_cnm'  => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_FULL_CNM),
        ];

        $momentum = StudentUpgradePersuasionService::getStudentMomentumSummary($targetStudentId);
        $examCode = (string) ($momentum['exam'] ?? 'JEE');
        $bottlenecks = StudentUpgradePersuasionService::getBottleneckMatcherDefinitions($examCode);
        $deepDives = StudentUpgradePersuasionService::getProgramDeepDiveCatalog($examCode);
        $timelineFaqs = StudentUpgradePersuasionService::getTrialTimelineAndFaqs($examCode);

        $viewData = [
            'studentId'     => $targetStudentId,
            'trialStatus'   => $trialStatus,
            'offers'        => $activeOffers,
            'programs'      => $programs,
            'momentum'      => $momentum,
            'bottlenecks'   => $bottlenecks,
            'deepDives'     => $deepDives,
            'timelineFaqs'  => $timelineFaqs,
            'rest_nonce'    => wp_create_nonce('wp_rest'),
        ];

        $innerContent = $this->view->render('dashboard/upgrade', $viewData);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM Pro Plans & 7-Day Free Trial',
            'breadcrumb'    => 'Student Workspace / Plans & Upgrade',
            'active_target' => 'upgrade',
            'context'       => 'upgrade',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Web Route: GET /dashboard/upgrade/{program}
     * Renders dedicated per-program / All-5R persuasion & deep-dive showcase.
     *
     * @param array<string, mixed>|string $params
     */
    public function showProgramUpgradeWeb($params = []): string {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/upgrade'));
            exit;
        }

        $rawSlug = is_array($params) ? (string) ($params['program'] ?? '') : (string) $params;
        $slug = strtolower(trim($rawSlug));
        if ($slug === 'full_cnm' || $slug === 'full_cnm_pro' || $slug === 'bundle') {
            $slug = 'all-5r';
        }
        if (!in_array($slug, StudentUpgradePersuasionService::VALID_DEEP_DIVE_SLUGS, true)) {
            wp_safe_redirect(site_url('/dashboard/upgrade'));
            exit;
        }

        $targetStudentId = $currentUserId;
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        if ($isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            $switched = (int) $_COOKIE['cnm_admin_switched_student_id'];
            if ($switched > 0) {
                $targetStudentId = $switched;
            }
        }

        $trialStatus = cnm_get_student_trial_status($targetStudentId);
        $momentum = StudentUpgradePersuasionService::getStudentMomentumSummary($targetStudentId);
        $examCode = (string) ($momentum['exam'] ?? 'JEE');
        $deepDives = StudentUpgradePersuasionService::getProgramDeepDiveCatalog($examCode);
        $timelineFaqs = StudentUpgradePersuasionService::getTrialTimelineAndFaqs($examCode);
        $activeSpec = $deepDives[$slug] ?? $deepDives['all-5r'];

        $programs = [
            'reconnect' => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_RECONNECT),
            'reinforce' => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REINFORCE),
            'refocus'   => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REFOCUS),
            'rewire'    => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REWIRE),
            'rise'      => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_RISE),
            'full_cnm'  => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_FULL_CNM),
        ];

        $innerContent = $this->view->render('dashboard/upgrade-program', [
            'studentId'    => $targetStudentId,
            'slug'         => $slug,
            'spec'         => $activeSpec,
            'deepDives'    => $deepDives,
            'trialStatus'  => $trialStatus,
            'programs'     => $programs,
            'momentum'     => $momentum,
            'timelineFaqs' => $timelineFaqs,
        ]);

        $labelUpper = ($slug === 'all-5r') ? 'All-5R Pro Pass' : (strtoupper($slug) . ' Pro');
        $html = $this->view->render('layouts/student-shell', [
            'content'       => $innerContent,
            'title'         => 'CNM ' . $labelUpper . ' — Plan Breakdown',
            'breadcrumb'    => 'Student Workspace / Plans & Upgrade / ' . $labelUpper,
            'active_target' => 'upgrade',
            'context'       => 'upgrade',
            'studentId'     => $targetStudentId,
        ]);

        echo $html;
        return $html;
    }

    /**
     * Public Web Route: GET /plans & GET /free-trial
     * Open to both prospective guests/parents and authenticated students.
     */
    public function showPublicPlansWeb(): string {
        $currentUserId = get_current_user_id();
        $rawExam = isset($_GET['exam']) ? sanitize_text_field(wp_unslash((string) $_GET['exam'])) : '';
        if ($rawExam === '' && $currentUserId > 0) {
            $rawExam = (string) get_user_meta($currentUserId, 'cnm_target_exam', true);
        }
        $examCode = StudentUpgradePersuasionService::normalizeExam($rawExam);

        $trialStatus = ($currentUserId > 0)
            ? cnm_get_student_trial_status($currentUserId)
            : ['state' => 'eligible', 'can_start_trial' => false, 'days_remaining' => 7];

        $bottlenecks = StudentUpgradePersuasionService::getBottleneckMatcherDefinitions($examCode);
        $deepDives = StudentUpgradePersuasionService::getProgramDeepDiveCatalog($examCode);
        $timelineFaqs = StudentUpgradePersuasionService::getTrialTimelineAndFaqs($examCode);

        $html = $this->view->render('commerce/plans-public', [
            'isLoggedIn'   => ($currentUserId > 0),
            'studentId'    => $currentUserId,
            'examCode'     => $examCode,
            'trialStatus'  => $trialStatus,
            'bottlenecks'  => $bottlenecks,
            'deepDives'    => $deepDives,
            'timelineFaqs' => $timelineFaqs,
            'offers'       => OfferCatalog::getActiveOffers(),
        ]);

        echo $html;
        return $html;
    }

    /**
     * REST Route: GET /student/trial/status
     */
    public function getTrialStatusRest(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'authentication_required',
                'message'    => 'Authentication required.',
            ], 401);
        }

        $nonce = $request->get_header('x-wp-nonce');
        if (empty($nonce) || !wp_verify_nonce((string)$nonce, 'wp_rest')) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'forbidden',
                'message'    => 'Invalid or missing CSRF token.',
            ], 403);
        }

        $targetStudentId = (int) ($request->get_param('student_id') ?: $request->get_param('target_student_id') ?: $currentUserId);
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');

        if ($targetStudentId !== $currentUserId && !$isAdmin) {
            // Check linked parent
            $isLinkedParent = false;
            if ($this->auth !== null && method_exists($this->auth, 'isParentOf')) {
                $isLinkedParent = $this->auth->isParentOf($currentUserId, $targetStudentId);
            }
            if (!$isLinkedParent) {
                return new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'forbidden',
                    'message'    => 'You are not authorized to view another student\'s trial status.',
                ], 403);
            }
        }

        $trialStatus = StudentTrialService::getTrialStatus($targetStudentId);
        $programs = [
            'reconnect' => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_RECONNECT),
            'reinforce' => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REINFORCE),
            'refocus'   => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REFOCUS),
            'rewire'    => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_REWIRE),
            'rise'      => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_RISE),
            'full_cnm'  => $this->entitlementRepo->hasAccess($targetStudentId, AccessPolicy::PRODUCT_FULL_CNM),
        ];

        return new WP_REST_Response([
            'status'       => 'success',
            'student_id'   => $targetStudentId,
            'trial_status' => $trialStatus,
            'programs'     => $programs,
            'offers'       => OfferCatalog::getActiveOffers(),
        ], 200);
    }

    /**
     * REST Route: POST /student/trial/start
     */
    public function startTrialRest(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'authentication_required',
                'message'    => 'Authentication required.',
            ], 401);
        }

        $nonce = $request->get_header('x-wp-nonce');
        if (empty($nonce) || !wp_verify_nonce((string)$nonce, 'wp_rest')) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'forbidden',
                'message'    => 'Invalid or missing CSRF token.',
            ], 403);
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        $isParentRole = in_array('parent', $roles, true);

        // Parents and observers are strictly forbidden from starting or modifying trials
        if ($isParentRole && !$isAdmin) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'parent_write_forbidden',
                'message'    => 'Parents have read-only access and cannot activate student trials.',
            ], 403);
        }

        $targetStudentId = (int) ($request->get_param('student_id') ?: $request->get_param('target_student_id') ?: $currentUserId);
        if ($targetStudentId !== $currentUserId && !$isAdmin) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'forbidden',
                'message'    => 'You cannot activate a trial on another student\'s account.',
            ], 403);
        }

        $sourceSurface = sanitize_key((string) ($request->get_param('source_surface') ?: 'upgrade_hub'));

        try {
            $newTrialStatus = StudentTrialService::startSevenDayTrial($targetStudentId, $sourceSurface);
            return new WP_REST_Response([
                'status'       => 'success',
                'message'      => '7-Day Free Trial activated successfully.',
                'trial_status' => $newTrialStatus,
            ], 200);
        } catch (RuntimeException $e) {
            $statusCode = ($e->getCode() === 409) ? 409 : 400;
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => ($statusCode === 409) ? 'trial_already_used' : 'activation_failed',
                'message'    => $e->getMessage(),
            ], $statusCode);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'internal_error',
                'message'    => 'Failed to activate free trial. Please try again.',
            ], 500);
        }
    }
}
