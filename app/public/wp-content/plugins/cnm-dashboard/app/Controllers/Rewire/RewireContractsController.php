<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Rewire;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Rewire\RewireContractsService;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller for REWIRE Slice 7: Circle of Control, Reset routine, Study-pattern bugs, Mentor share.
 *
 * - Private routes are student-only (403 for parents and mentors, incl. ?student_id=).
 * - Mentors can only read immutable snapshots a student explicitly shared with them.
 * - Mutations support idempotent action_id replay and expected_revision stale-tab 409s.
 */
class RewireContractsController extends RewireWorkspaceController
{
    protected RewireContractsService $contracts;

    public function __construct(
        ?RewireContractsService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->contracts = $service ?? new RewireContractsService(null, null, $auth);
        parent::__construct($this->contracts, $auth, $view);
    }

    protected function fail(Throwable $e): WP_REST_Response
    {
        $code = ($e->getCode() >= 400 && $e->getCode() <= 503) ? (int) $e->getCode() : 403;
        $res = ['success' => false, 'error' => $e->getMessage(), 'code' => $code];
        if (strpos($e->getMessage(), 'expired') !== false || strpos($e->getMessage(), 'trial') !== false) {
            $res['error_code'] = 'trial_expired_upgrade_required';
        }
        return new WP_REST_Response($res, $code);
    }

    /** @return array{0:int,1:array,2:array}|WP_REST_Response */
    protected function begin(WP_REST_Request $request)
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }
        $body    = (array) ($request->get_json_params() ?: $request->get_body_params());
        $options = $this->extractMutationOptions($request, $body);
        return [$currentUserId, $body, $options];
    }

    // -------------------------------------------------------------------------
    // Web
    // -------------------------------------------------------------------------

    protected function renderWeb(string $template, string $title, string $breadcrumb, string $activeTarget): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rewire'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);

        try {
            $payload = $this->contracts->getContractsPayload($currentUserId, $targetStudentId);
        } catch (Throwable $e) {
            $isCallerAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
            $user = wp_get_current_user();
            $roles = $user ? (array) $user->roles : [];
            $isParentOrMentor = in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true) || in_array('mentor', $roles, true) || in_array('tutor', $roles, true);

            if ($isParentOrMentor || ($currentUserId !== $targetStudentId && !$isCallerAdmin)) {
                wp_die(esc_html($e->getMessage()), 'Access Denied', ['response' => $e->getCode() ?: 403]);
            }

            if (function_exists('status_header')) {
                status_header(403);
            }
            $cardHtml = function_exists('cnm_render_pro_upgrade_gate_html')
                ? cnm_render_pro_upgrade_gate_html([
                    'program'              => 'rewire',
                    'subtool_title'        => 'REWIRE Study Contracts',
                    'legacy_error_message' => $e->getMessage(),
                ])
                : ('<div class="cnm-pro-gate-card">' . esc_html($e->getMessage()) . '</div>');

            $html = $this->view->render('layouts/student-shell', [
                'content'       => $cardHtml,
                'title'         => $title,
                'breadcrumb'    => $breadcrumb,
                'active_target' => $activeTarget,
                'context'       => 'rewire',
                'studentId'     => $targetStudentId,
            ]);
            echo $html;
            return $html;
        }

        $inner = $this->view->render($template, [
            'payload'   => $payload,
            'studentId' => $targetStudentId,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $inner,
            'title'         => $title,
            'breadcrumb'    => $breadcrumb,
            'active_target' => $activeTarget,
            'context'       => 'rewire',
            'studentId'     => $targetStudentId,
        ]);
        echo $html;
        return $html;
    }

    public function showContractsWeb(): string
    {
        return $this->renderWeb('rewire/contracts', 'CNM REWIRE · Study Contracts', 'REWIRE / Study Contracts', 'contracts');
    }

    public function showResetWeb(): string
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            wp_safe_redirect(wp_login_url('/dashboard/rewire/reset'));
            exit;
        }

        $targetStudentId = $this->resolveTargetStudentId(null, $currentUserId);

        // Reset Routine (1-Min Bio-Reset) is Always Free for all logged-in students
        $payload = [];
        try {
            $payload = $this->contracts->getContractsPayload($currentUserId, $targetStudentId);
        } catch (Throwable $e) {
            // Provide clean baseline payload for free reset pacer
            $payload = [
                'student_id'     => $targetStudentId,
                'reset_protocol' => $this->contracts->getResetProtocol(),
                'reset_routine'  => [
                    'last_reset_at' => null,
                    'reset_count'   => 0,
                ],
            ];
        }

        $inner = $this->view->render('rewire/reset', [
            'payload'   => $payload,
            'studentId' => $targetStudentId,
        ]);

        $html = $this->view->render('layouts/student-shell', [
            'content'       => $inner,
            'title'         => 'CNM REWIRE · Reset Routine',
            'breadcrumb'    => 'REWIRE / Reset Routine',
            'active_target' => 'reset',
            'context'       => 'rewire',
            'studentId'     => $targetStudentId,
        ]);
        echo $html;
        return $html;
    }

    // -------------------------------------------------------------------------
    // REST
    // -------------------------------------------------------------------------

    public function getContracts(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }
        $target = $this->resolveTargetStudentId($request, $currentUserId);
        try {
            return new WP_REST_Response(['success' => true, 'data' => $this->contracts->getContractsPayload($currentUserId, $target)], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function saveCircleOfControl(WP_REST_Request $request): WP_REST_Response
    {
        $ctx = $this->begin($request);
        if ($ctx instanceof WP_REST_Response) {
            return $ctx;
        }
        [$uid, $body, $options] = $ctx;
        try {
            $saved = $this->contracts->saveCircleOfControl($uid, $this->resolveTargetStudentId($request, $uid), $body, $options);
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function addStudyBug(WP_REST_Request $request): WP_REST_Response
    {
        $ctx = $this->begin($request);
        if ($ctx instanceof WP_REST_Response) {
            return $ctx;
        }
        [$uid, $body, $options] = $ctx;
        try {
            $saved = $this->contracts->addStudyBug($uid, $this->resolveTargetStudentId($request, $uid), $body, $options);
            return $this->buildMutationResponse($saved, $options, 201);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function updateStudyBugStatus(WP_REST_Request $request): WP_REST_Response
    {
        $ctx = $this->begin($request);
        if ($ctx instanceof WP_REST_Response) {
            return $ctx;
        }
        [$uid, $body, $options] = $ctx;
        try {
            $saved = $this->contracts->updateStudyBugStatus(
                $uid,
                $this->resolveTargetStudentId($request, $uid),
                (string) ($body['bug_id'] ?? ''),
                (string) ($body['status'] ?? 'open'),
                $options
            );
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function saveResetSession(WP_REST_Request $request): WP_REST_Response
    {
        $ctx = $this->begin($request);
        if ($ctx instanceof WP_REST_Response) {
            return $ctx;
        }
        [$uid, $body, $options] = $ctx;
        try {
            $saved = $this->contracts->saveResetSession($uid, $this->resolveTargetStudentId($request, $uid), $body, $options);
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function shareWithMentor(WP_REST_Request $request): WP_REST_Response
    {
        $ctx = $this->begin($request);
        if ($ctx instanceof WP_REST_Response) {
            return $ctx;
        }
        [$uid, $body, $options] = $ctx;
        try {
            $saved = $this->contracts->shareWithMentor($uid, $this->resolveTargetStudentId($request, $uid), $body, $options);
            return $this->buildMutationResponse($saved, $options, 201);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function revokeMentorShare(WP_REST_Request $request): WP_REST_Response
    {
        $ctx = $this->begin($request);
        if ($ctx instanceof WP_REST_Response) {
            return $ctx;
        }
        [$uid, $body, $options] = $ctx;
        try {
            $saved = $this->contracts->revokeMentorShare(
                $uid,
                $this->resolveTargetStudentId($request, $uid),
                (string) ($body['snapshot_uid'] ?? ''),
                $options
            );
            return $this->buildMutationResponse($saved, $options, 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getMentorShares(WP_REST_Request $request): WP_REST_Response
    {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'Unauthorized.'], 401);
        }
        $target = $this->resolveTargetStudentId($request, $currentUserId);
        $context = sanitize_text_field((string) ($request->get_param('context') ?? ''));
        try {
            $data = $this->contracts->listMentorShares($currentUserId, $target, (int) ($request->get_param('student_id') ?: 0), $context);
            return new WP_REST_Response(['success' => true, 'data' => $data], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
