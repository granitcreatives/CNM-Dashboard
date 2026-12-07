<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AccessPolicy;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Rank Snapshot ("Topic readiness assessment").
 *
 * Enforces:
 * - Server-side authentication (401), student ownership / verified parent read-only delegation,
 *   strict write refusal for parents & foreign students (403), and active `refocus` entitlement (403).
 * - Per-item atomic mutations with optimistic concurrency (409) and idempotent `action_id` replay.
 * - Distinct HTTP 503 unavailable responses when core assessment/evidence/priority sources fail.
 */
class RefocusRankSnapshotController
{
    protected RankSnapshotService $service;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?RankSnapshotService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->service = $service ?? new RankSnapshotService();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
     * Authorize Rank Snapshot read or write access.
     *
     * @return array{0:int,1:?WP_REST_Response,2:bool} [targetStudentId, errorResponse, isParentViewer]
     */
    protected function authorizeAccess(?WP_REST_Request $request = null, bool $requireWrite = false): array
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'authentication_required',
                    'error'      => 'Authentication required.',
                ], 401),
                false,
            ];
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options')
            || current_user_can('manage_options')
            || ($this->auth !== null && $this->auth->hasRole('administrator'));
        $isParentRole = in_array('parent', $roles, true);

        // Parents can never mutate student topic ratings
        if ($requireWrite && $isParentRole && !$isAdmin) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'error'      => 'Parents have read-only access and cannot modify student topic ratings.',
                ], 403),
                true,
            ];
        }

        $params = $request !== null ? $this->extractParams($request) : [];
        $requestedStudentId = 0;
        if ($request !== null) {
            $requestedStudentId = (int) (
                $params['target_student_id']
                ?? ($params['student_id']
                    ?? ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0))
            );
        } else {
            if (isset($_GET['target_student_id'])) {
                $requestedStudentId = (int) $_GET['target_student_id'];
            } elseif (isset($_GET['student_id'])) {
                $requestedStudentId = (int) $_GET['student_id'];
            }
        }

        if ($requestedStudentId <= 0 && $isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            $switchedId = (int) $_COOKIE['cnm_admin_switched_student_id'];
            if ($switchedId > 0) {
                $requestedStudentId = $switchedId;
            }
        }

        if ($requestedStudentId <= 0 && $isParentRole && !$isAdmin) {
            global $wpdb;
            $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
            $mappedIds = $wpdb->get_col($wpdb->prepare(
                "SELECT student_id FROM {$mapTable} WHERE parent_id = %d",
                $currentUserId
            )) ?: [];
            if (count($mappedIds) === 1) {
                $requestedStudentId = (int) $mappedIds[0];
            } else {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'error'      => 'Access denied: valid linked student required.',
                    ], 403),
                    true,
                ];
            }
        }

        $targetStudentId = $requestedStudentId > 0 ? $requestedStudentId : $currentUserId;
        $isSelf = ($targetStudentId === $currentUserId);
        $isParentViewer = false;

        if (!$isAdmin && !$isSelf) {
            // Foreign student or parent attempting a write -> always forbidden
            if ($requireWrite) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'write_forbidden',
                        'error'      => 'Forbidden: you cannot modify another student\'s topic ratings.',
                    ], 403),
                    $isParentRole,
                ];
            }

            $isVerifiedParent = false;
            if ($isParentRole && AccessPolicy::isParentVisible('rank_snapshot')) {
                if ($this->auth !== null && method_exists($this->auth, 'isParentOf')) {
                    $isVerifiedParent = $this->auth->isParentOf($currentUserId, $targetStudentId);
                } else {
                    global $wpdb;
                    $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                    $row = $wpdb->get_var($wpdb->prepare(
                        "SELECT mapping_id FROM {$mapTable} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                        $currentUserId,
                        $targetStudentId
                    ));
                    $isVerifiedParent = !empty($row);
                }
            }

            if (!$isVerifiedParent) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'error'      => 'Access denied.',
                    ], 403),
                    false,
                ];
            }
            $isParentViewer = true;
        } elseif (!$isAdmin && $isSelf) {
            $isStudent = in_array('student', $roles, true)
                || user_can($currentUserId, 'cnm_view_student_dashboard')
                || ($this->auth !== null && $this->auth->hasRole('student'));
            if (!$isStudent) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'access_denied',
                        'error'      => 'Access denied: student workspace permissions required.',
                    ], 403),
                    false,
                ];
            }
        }

        // Enforce active REFOCUS entitlement
        $hasRefocusAccess = $isAdmin
            || ($this->auth !== null
                ? $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')
                : false);

        if (!$hasRefocusAccess) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'rank_snapshot', $requireWrite)
                : ['allowed' => false];
            if (!empty($subtoolAccess['allowed'])) {
                $hasRefocusAccess = true;
            } else {
                $errCode = $subtoolAccess['error_code'] ?? 'entitlement_required';
                $errMsg = !empty($subtoolAccess['is_read_only'])
                    ? 'Your 7-day free trial has ended. Upgrading to REFOCUS Pro unlocks editing.'
                    : 'Active REFOCUS program entitlement is required to access Rank Snapshot.';
                return [
                    $targetStudentId,
                    new WP_REST_Response([
                        'status'     => 'restricted',
                        'error_code' => $errCode,
                        'error'      => $errMsg,
                    ], 403),
                    $isParentViewer,
                ];
            }
        }

        return [$targetStudentId, null, $isParentViewer];
    }

    /**
     * Consume disposable fixture transient failure if armed for `$expectedSource`.
     */
    protected function consumeFixtureFailureIfArmed(int $studentId, string $expectedSource): ?string
    {
        if ($studentId <= 0 || empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            return null;
        }
        $transientKey = 'cnm_test_rs_fail_' . $studentId;
        $cfg = get_transient($transientKey);
        if (!is_array($cfg) || (int) ($cfg['remaining'] ?? 0) <= 0) {
            return null;
        }
        $source = !empty($cfg['source']) ? (string) $cfg['source'] : 'write';
        if ($source === 'rate') {
            $source = 'write';
        }
        if ($source !== $expectedSource && $source !== 'all') {
            return null;
        }

        $remaining = (int) $cfg['remaining'] - 1;
        if ($remaining <= 0) {
            delete_transient($transientKey);
        } else {
            $cfg['remaining'] = $remaining;
            set_transient($transientKey, $cfg, 120);
        }

        return !empty($cfg['message']) ? (string) $cfg['message'] : 'Simulated temporary service outage.';
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/rank-snapshot
     */
    public function getSnapshotData(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'rank_snapshot');
        $simEvErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'evidence_inline');
        if ($simReadErr !== null) {
            $this->service->setSimulatedFailure('rank_snapshot', $simReadErr);
        }
        if ($simEvErr !== null) {
            $this->service->setSimulatedFailure('evidence', $simEvErr);
        }

        try {
            $subj = $request->get_param('subject') ? sanitize_text_field((string) $request->get_param('subject')) : null;
            $chap = $request->get_param('chapter') ? sanitize_text_field((string) $request->get_param('chapter')) : null;
            $vm = $this->service->getViewModel($targetStudentId, $isParentViewer, $subj, $chap);

            if (($vm['status'] ?? '') === 'unavailable') {
                return new WP_REST_Response($vm, 503);
            }
            return new WP_REST_Response($vm, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'rank_snapshot_unavailable',
                'error_message' => 'We could not load Rank Snapshot right now. Your saved ratings are untouched.',
            ], 503);
        } finally {
            $this->service->clearSimulatedFailures();
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/rank-snapshot/rate
     */
    public function rateItem(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'write');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'save_temporarily_unavailable',
                'error_message' => 'Couldn’t save this rating — Retry.',
            ], 503);
        }

        try {
            $params = $this->extractParams($request);
            $result = $this->service->rateItem($targetStudentId, $params);
            if (!empty($result['conflict'])) {
                $status = (int) ($result['http_status'] ?? 409);
                return new WP_REST_Response($result, $status);
            }
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'save_failed',
                'error_message' => 'Couldn’t save this rating — Retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/rank-snapshot/clear
     */
    public function clearItem(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'clear');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'clear_temporarily_unavailable',
                'error_message' => 'Couldn’t clear this rating — Retry.',
            ], 503);
        }

        try {
            $params = $this->extractParams($request);
            $result = $this->service->clearItem($targetStudentId, $params);
            if (!empty($result['conflict'])) {
                $status = (int) ($result['http_status'] ?? 409);
                return new WP_REST_Response($result, $status);
            }
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'clear_failed',
                'error_message' => 'Couldn’t clear this rating — Retry.',
            ], 503);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/refocus/rank-snapshot/undo
     */
    public function undoClearItem(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, true);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'undo');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'undo_temporarily_unavailable',
                'error_message' => 'Couldn’t restore cleared rating — Retry Undo.',
            ], 503);
        }

        try {
            $params = $this->extractParams($request);
            $result = $this->service->undoClearItem($targetStudentId, $params);
            if (!empty($result['conflict'])) {
                $status = (int) ($result['http_status'] ?? 409);
                return new WP_REST_Response($result, $status);
            }
            return new WP_REST_Response($result, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'undo_failed',
                'error_message' => 'Couldn’t restore cleared rating — Retry Undo.',
            ], 503);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/rank-snapshot/evidence
     */
    public function getEvidenceDetail(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'evidence');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'evidence_unavailable',
                'error_message' => 'Test evidence is temporarily unavailable. Please retry.',
            ], 503);
        }

        try {
            $itemScope = sanitize_text_field((string) ($request->get_param('item_scope') ?: 'subtopic'));
            $itemId = sanitize_text_field((string) ($request->get_param('item_id') ?: ''));
            $detail = $this->service->getItemEvidenceDetail($targetStudentId, $itemScope, $itemId);
            return new WP_REST_Response($detail, 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'validation_error',
                'error'      => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'evidence_unavailable',
                'error_message' => 'Test evidence is temporarily unavailable. Please retry.',
            ], 503);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/rank-snapshot/priorities-preview
     */
    public function getPrioritiesPreview(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse] = $this->authorizeAccess($request, false);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $simErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'priorities');
        if ($simErr !== null) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'priorities_unavailable',
                'error_message' => 'Suggested priorities could not be loaded right now. Your ratings are saved.',
            ], 503);
        }

        try {
            $preview = $this->service->getPrioritiesPreview($targetStudentId);
            return new WP_REST_Response($preview, 200);
        } catch (Throwable $e) {
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'retryable'     => true,
                'error_code'    => 'priorities_unavailable',
                'error_message' => 'Suggested priorities could not be loaded right now. Your ratings are saved.',
            ], 503);
        }
    }

    /**
     * Web route: GET /dashboard/refocus/rank-snapshot
     */
    public function showRankSnapshotWeb(): void
    {
        if (get_current_user_id() <= 0) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeAccess(null, false);

        if ($errResponse !== null) {
            $errData = $errResponse->get_data();
            $statusCode = $errResponse->get_status();
            status_header($statusCode);
            nocache_headers();

            if (is_array($errData) && ($errData['error_code'] ?? '') === 'entitlement_required') {
                $restrictedModel = [
                    'status'        => 'restricted',
                    'can_edit'      => false,
                    'error_code'    => 'entitlement_required',
                    'error_message' => 'Rank Snapshot requires an active REFOCUS program entitlement on your account.',
                    'student'       => [
                        'id'           => $targetStudentId ?: get_current_user_id(),
                        'display_name' => wp_get_current_user()->display_name ?: 'Student',
                        'initials'     => 'ST',
                    ],
                    'navigation'    => [
                        'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#programs')],
                        'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => false],
                        'groups'            => [],
                        'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#programs')],
                    ],
                    'header'        => [
                        'breadcrumb_root'     => 'REFOCUS',
                        'breadcrumb_root_url' => site_url('/dashboard/refocus'),
                        'breadcrumb_leaf'     => 'Rank Snapshot',
                        'title'               => 'Rank Snapshot',
                        'subtitle'            => 'Topic readiness assessment',
                        'helper_copy'         => 'Return to your student workspace to view active programs.',
                    ],
                ];
                $this->renderTemplate($restrictedModel);
                return;
            }

            wp_die(
                esc_html((string) ($errData['error'] ?? 'Access denied.')),
                'Unauthorized Access',
                ['response' => $statusCode]
            );
        }

        $simReadErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'rank_snapshot');
        $simEvErr = $this->consumeFixtureFailureIfArmed($targetStudentId, 'evidence_inline');
        if ($simReadErr !== null) {
            $this->service->setSimulatedFailure('rank_snapshot', $simReadErr);
        }
        if ($simEvErr !== null) {
            $this->service->setSimulatedFailure('evidence', $simEvErr);
        }

        try {
            $subj = isset($_GET['subject']) ? sanitize_text_field((string) $_GET['subject']) : null;
            $chap = isset($_GET['chapter']) ? sanitize_text_field((string) $_GET['chapter']) : null;
            $vm = $this->service->getViewModel($targetStudentId, $isParentViewer, $subj, $chap);
            $subAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'rank_snapshot', false)
                : ['is_read_only' => false];
            if (!empty($subAccess['is_read_only'])) {
                $vm['is_read_only'] = true;
                $vm['can_edit'] = false;
                $vm['is_trial_expired_readonly'] = true;
            }
        } catch (Throwable $e) {
            $vm = [
                'status'        => 'unavailable',
                'can_edit'      => false,
                'error_code'    => 'rank_snapshot_unavailable',
                'error_message' => 'Your topic readiness assessment is temporarily unavailable. Your saved ratings are untouched.',
                'student'       => [
                    'id'           => $targetStudentId,
                    'display_name' => wp_get_current_user()->display_name ?: 'Student',
                    'initials'     => 'ST',
                ],
                'navigation'    => [
                    'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#today')],
                    'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => false, 'accessible' => true],
                    'groups'            => [],
                    'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')],
                ],
                'header'        => [
                    'breadcrumb_root'     => 'REFOCUS',
                    'breadcrumb_root_url' => site_url('/dashboard/refocus'),
                    'breadcrumb_leaf'     => 'Rank Snapshot',
                    'title'               => 'Rank Snapshot',
                    'subtitle'            => 'Topic readiness assessment',
                    'helper_copy'         => 'Rate one chapter at a time. Your ratings help shape your plan.',
                ],
            ];
        } finally {
            $this->service->clearSimulatedFailures();
        }

        status_header(($vm['status'] ?? '') === 'unavailable' ? 503 : 200);
        nocache_headers();
        $this->renderTemplate($vm);
    }

    /**
     * @param array<string, mixed> $snapshotModel
     */
    protected function renderTemplate(array $snapshotModel): void
    {
        $templateData = [
            'snapshot'                  => $snapshotModel,
            'is_trial_expired_readonly' => !empty($snapshotModel['is_trial_expired_readonly']),
            'can_edit'                  => !empty($snapshotModel['can_edit']),
            'rest_base_url'             => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/rank-snapshot')),
            'rest_plan_url'             => esc_url_raw(rest_url('cnm-dashboard/v1/plan/task/create')),
            'rest_nonce'                => wp_create_nonce('wp_rest'),
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/refocus/rank-snapshot-page', $templateData);
            return;
        }

        $file = dirname(__DIR__, 2) . '/templates/dashboard/refocus/rank-snapshot-page.php';
        if (file_exists($file)) {
            $snapshot = $templateData['snapshot'];
            $rest_base_url = $templateData['rest_base_url'];
            $rest_plan_url = $templateData['rest_plan_url'];
            $rest_nonce = $templateData['rest_nonce'];
            include $file;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function extractParams(WP_REST_Request $request): array
    {
        $json = $request->get_json_params();
        if (is_array($json) && !empty($json)) {
            return $json;
        }
        $body = $request->get_body_params();
        if (is_array($body) && !empty($body)) {
            return $body;
        }
        return $request->get_params();
    }
}
