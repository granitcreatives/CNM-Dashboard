<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\DashboardService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Dashboard Entry Controller
 *
 * Manages loading the Student and Parent standalone layouts, multi-child parent resolution,
 * weekly academic summary aggregation, and verified share-code child linking.
 */
class DashboardController
{
    protected View $view;
    protected AuthenticationManager $auth;
    protected AuthorizationService $authz;
    protected DashboardService $dashboard;

    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardService $dashboard
    ) {
        $this->view      = $view;
        $this->auth      = $auth;
        $this->authz     = $authz;
        $this->dashboard = $dashboard;
    }

    /**
     * Render the student dashboard.
     *
     * @param array $params
     * @return void
     */
    public function studentIndex(array $params = []): void
    {
        global $wpdb;

        $assets   = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user     = $this->auth->user();
        $userName = $user ? $user->display_name : 'Student';
        $userId   = $user ? (int) $user->ID : 0;

        $dto = $this->dashboard->getStudentDashboardDTO($userId, $userName, 'Student Member');

        $subjects   = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $topics     = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
        $sub_topics = $wpdb->get_results("SELECT sub_topic_id, topic_id, sub_topic_name FROM {$wpdb->prefix}cnm_academic_sub_topics ORDER BY sub_topic_name ASC") ?: [];

        echo $this->view->render('dashboard/student-shell', [
            'title'       => 'CNM Student OS',
            'dto'         => $dto,
            'subjects'    => $subjects,
            'topics'      => $topics,
            'sub_topics'  => $sub_topics,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url'  => $assets->getScriptUrl('js/app.js'),
            'version'     => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Fetch ALL linked children for a parent account (no LIMIT 1).
     *
     * @param int $parentId
     * @return array<int, array{mapping_id: int, student_id: int, display_name: string, target_exam: string, relationship_type: string, share_token: string}>
     */
    public function getLinkedChildrenForParent(int $parentId): array
    {
        if ($parentId <= 0) {
            return [];
        }

        $rows = $this->authz->getLinkedChildrenRowsForParent($parentId);

        $children = [];
        $seenStudentIds = [];
        foreach ($rows as $row) {
            $sid = (int) ($row['student_id'] ?? 0);
            if ($sid <= 0 || isset($seenStudentIds[$sid])) {
                continue;
            }
            $seenStudentIds[$sid] = true;
            $u = get_userdata($sid);
            $children[] = [
                'mapping_id'        => (int) ($row['mapping_id'] ?? 0),
                'student_id'        => $sid,
                'display_name'      => $u ? (string) $u->display_name : "Student #{$sid}",
                'target_exam'       => (string) (get_user_meta($sid, 'cnm_target_exam', true) ?: 'JEE / NEET Core'),
                'relationship_type' => (string) ($row['relationship_type'] ?: 'Parent'),
                'share_token'       => (string) ($row['share_token'] ?? ''),
            ];
        }

        return $children;
    }

    /**
     * Resolve the active child student ID for a parent request with strict link verification.
     * Returns ['student_id' => int, 'unauthorized' => bool].
     *
     * @param int   $parentId
     * @param array $linkedChildren
     * @param array $query
     * @param bool  $isAdmin
     * @return array{student_id: int, unauthorized: bool}
     */
    public function resolveActiveChildForParent(int $parentId, array $linkedChildren, array $query = [], bool $isAdmin = false): array
    {
        global $wpdb;
        $linkedIds = array_map(static fn(array $c): int => (int) $c['student_id'], $linkedChildren);

        // 1. Explicit child switcher param: ?child_id={id} (or ?student_id={id})
        $requestedChildId = 0;
        if (isset($query['child_id']) && is_numeric($query['child_id'])) {
            $requestedChildId = (int) $query['child_id'];
        } elseif (isset($query['student_id']) && is_numeric($query['student_id'])) {
            $requestedChildId = (int) $query['student_id'];
        }

        if ($requestedChildId > 0) {
            if (in_array($requestedChildId, $linkedIds, true) || $isAdmin) {
                return ['student_id' => $requestedChildId, 'unauthorized' => false];
            }
            return ['student_id' => 0, 'unauthorized' => true];
        }

        // 2. Opaque share_token lookup
        $shareToken = isset($query['share_token']) ? sanitize_text_field((string) $query['share_token']) : '';
        if ($shareToken !== '') {
            $row = $this->authz->findMappingByShareToken($shareToken);
            if ($row) {
                $sid = (int) $row['student_id'];
                $mappedParent = (int) $row['parent_id'];
                if ($mappedParent === $parentId || in_array($sid, $linkedIds, true) || $isAdmin) {
                    return ['student_id' => $sid, 'unauthorized' => false];
                }
                return ['student_id' => 0, 'unauthorized' => true];
            }
        }

        // 3. Monitoring / share code lookup (supports verified cnm_parent_share_code and cnm_student_share_code only)
        $monitoringCode = isset($query['monitoring_code']) ? sanitize_text_field((string) $query['monitoring_code']) : '';
        if ($monitoringCode !== '') {
            $resolvedSid = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta}
                 WHERE meta_key IN ('cnm_parent_share_code', 'cnm_student_share_code')
                   AND meta_value = %s
                 LIMIT 1",
                $monitoringCode
            ));

            if ($resolvedSid > 0) {
                if (in_array($resolvedSid, $linkedIds, true) || $isAdmin) {
                    return ['student_id' => $resolvedSid, 'unauthorized' => false];
                }
                return ['student_id' => 0, 'unauthorized' => true];
            }
        }

        // 4. Default to first linked child
        if (!empty($linkedIds)) {
            return ['student_id' => $linkedIds[0], 'unauthorized' => false];
        }

        return ['student_id' => 0, 'unauthorized' => false];
    }

    /**
     * Build live read-only weekly academic summary for the parent portal.
     *
     * @param int         $studentId
     * @param array       $testHistory
     * @param object|null $dto
     * @return array<string, mixed>
     */
    public function buildParentWeeklySummary(int $studentId, array $testHistory = [], ?object $dto = null): array
    {
        $parentDash = new \CNM\Dashboard\Services\Parent\ParentDashboardService();
        return $parentDash->buildWeeklySummary($studentId, $testHistory, $dto);
    }

    /**
     * Render the rebuilt multi-child Parent Portal dashboard (or 0-child onboarding).
     *
     * @param array $params
     * @return void
     */
    public function parentIndex(array $params = []): void
    {
        $assets       = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user         = $this->auth->user();
        $parentId     = $user ? (int) $user->ID : 0;
        $isAdmin      = $this->authz->hasRole('administrator') || ($parentId > 0 && user_can($parentId, 'manage_options'));
        $parentDash   = new \CNM\Dashboard\Services\Parent\ParentDashboardService();
        $onboarding   = new \CNM\Dashboard\Services\Parent\ParentOnboardingAndConsentService();
        $actionSvc    = new \CNM\Dashboard\Services\Parent\ParentActionService();
        $parentLang   = $parentDash->getParentUiLang($parentId);

        // 1. Fetch ALL linked children (never LIMIT 1)
        $linkedChildren = $this->getLinkedChildrenForParent($parentId);

        // 2. Resolve active child with strict link authorization
        $resolved = $this->resolveActiveChildForParent($parentId, $linkedChildren, $_GET, $isAdmin);
        if (!empty($resolved['unauthorized'])) {
            wp_die('Unauthorized access to student profile.', 'Forbidden', ['response' => 403]);
        }

        $studentId = (int) $resolved['student_id'];
        if ($studentId <= 0) {
            // Render friendly 0-child Parent Onboarding & Link-Child screen instead of 403 wp_die
            echo $this->view->render('dashboard/parent/onboarding', [
                'title'            => 'Parent Onboarding — CNM Parent OS',
                'parent_user'      => $user,
                'parent_lang'      => $parentLang,
                'pending_requests' => $onboarding->getPendingRequestsForParent($parentId),
                'rest_nonce'       => wp_create_nonce('wp_rest'),
                'isAuthPage'       => true,
                'app_css_url'      => $assets->getStyleUrl('css/app.css'),
                'app_js_url'       => $assets->getScriptUrl('js/app.js'),
                'version'          => cnm_config('app.version', '1.0.0'),
            ], 'layouts/dashboard');
            return;
        }

        // 3. Retrieve student display details
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? (string) $studentUser->display_name : 'Student';

        // 4. Retrieve DTO View Model for Parent Layout
        $dto = $this->dashboard->getStudentDashboardDTO($studentId, $studentName, 'Parent Sponsor');

        $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
        $testHistory = $testService ? $testService->getStudentHistory($studentId) : [];

        // 5. Build full read-model payload (verdict, score trend, heatmap, coverage, cohort gate, invoices, prefs/logs)
        $parentPayload = $parentDash->buildFullParentPayload($parentId, $studentId, $testHistory, $dto);
        $parentSummary = $parentPayload['summary'];
        $ptmBookings   = $actionSvc->listBookings($parentId, $studentId, $isAdmin);

        // 6. Retrieve permitted Academic Progress & Learning Ledger events (sensitive fields redacted)
        $ledgerRepo = cnm_app(\CNM\Dashboard\Database\LearningLedgerRepository::class);
        $academicJourney = [];
        if ($ledgerRepo) {
            $rawEvents = $ledgerRepo->getTimelineForStudent($studentId, [
                'category'        => 'academic',
                'visibility_mask' => \CNM\Dashboard\Journey\JourneyEventNormalizer::VIS_PARENT,
            ], 20);
            $formatter = cnm_app(\CNM\Dashboard\Journey\JourneyEventFormatter::class);
            $academicJourney = $formatter
                ? $formatter->formatMany($rawEvents, \CNM\Dashboard\Journey\JourneyEventNormalizer::VIS_PARENT, $studentId)
                : [];
        }

        echo $this->view->render('dashboard/parent-shell', [
            'title'            => 'CNM Parent OS',
            'dto'              => $dto,
            'parent_user'      => $user,
            'parent_lang'      => $parentLang,
            'linked_children'  => $linkedChildren,
            'active_child_id'  => $studentId,
            'parent_summary'   => $parentSummary,
            'parent_payload'   => $parentPayload,
            'ptm_bookings'     => $ptmBookings,
            'test_history'     => $testHistory,
            'academic_journey' => $academicJourney,
            'rest_nonce'       => wp_create_nonce('wp_rest'),
            'app_css_url'      => $assets->getStyleUrl('css/app.css'),
            'app_js_url'       => $assets->getScriptUrl('js/app.js'),
            'version'          => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * POST /parent/link-child
     *
     * Supports 2-step consent-bound linking (single-use share code + DPDP minor consent + student approval)
     * while preserving legacy direct-link compatibility for existing non-single-use test fixtures.
     */
    public function linkChild(WP_REST_Request $request): WP_REST_Response
    {
        $parentId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($parentId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized: login required.'], 401);
        }

        $parentUser = get_userdata($parentId);
        $isParentOrAdmin = ($parentUser && function_exists('cnm_user_has_parent_role') && cnm_user_has_parent_role($parentUser))
            || user_can($parentId, 'cnm_view_parent_dashboard')
            || user_can($parentId, 'manage_options');

        if (!$isParentOrAdmin) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Only parent accounts can link student children.',
            ], 403);
        }

        // Mandatory CSRF nonce check
        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');
        if (empty($nonce) || (function_exists('wp_verify_nonce') && !wp_verify_nonce((string) $nonce, 'wp_rest'))) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_nonce',
                'message' => 'CSRF nonce verification failed.',
            ], 403);
        }

        $params = $request->get_json_params();
        if (!is_array($params) || empty($params)) {
            $params = $request->get_body_params();
        }
        if (!is_array($params)) {
            $params = [];
        }

        $rawCode = trim(sanitize_text_field((string) (
            $params['parent_share_code']
            ?? $params['share_code']
            ?? $request->get_param('parent_share_code')
            ?? $request->get_param('share_code')
            ?? ''
        )));
        $relationship = sanitize_text_field((string) ($params['relationship_type'] ?? 'Parent'));
        if ($relationship === '') {
            $relationship = 'Parent';
        }
        $forceTwoStep = !empty($params['two_step']) || (($params['flow'] ?? '') === 'two_step');

        $onboarding = new \CNM\Dashboard\Services\Parent\ParentOnboardingAndConsentService();
        $res = $onboarding->initiateLinkRequest($parentId, $rawCode, $relationship, $forceTwoStep);

        $status = (int) ($res['status'] ?? 200);
        unset($res['status']);
        if (!empty($res['success'])) {
            $res['linked_children'] = $this->getLinkedChildrenForParent($parentId);
        }

        $resp = new WP_REST_Response($res, $status);
        if (!empty($res['retry_after'])) {
            $resp->header('Retry-After', (string) (int) $res['retry_after']);
        }
        return $resp;
    }
}
