<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers\Reinforce;

use CNM\Dashboard\Services\Reinforce\ReinforceDrillService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REINFORCE Drill Controller (Slice 4)
 *
 * Web:
 *  - GET /dashboard/reinforce/drills            (hub + active drill via ?drill=uid)
 *  - GET /dashboard/reinforce/reassessments     (mistake / reassessment queue)
 * REST (/wp-json/cnm-dashboard/v1):
 *  - GET  /reinforce/drills
 *  - POST /reinforce/drills/start
 *  - GET  /reinforce/drills/{uid}
 *  - POST /reinforce/drills/{uid}/answer
 *  - POST /reinforce/drills/{uid}/submit
 *  - GET  /reinforce/drills/{uid}/review
 *  - GET  /reinforce/reassessments
 *  - POST /reinforce/reassessments/{id}/answer
 *
 * Reuses ReinforceWorkspaceController::authorizeAccess (401/403 parent_write_forbidden/cross-student/entitlement).
 */
class ReinforceDrillController extends ReinforceWorkspaceController {
    protected ReinforceDrillService $drillService;

    public function __construct(?ReinforceDrillService $drillService = null) {
        parent::__construct();
        $this->drillService = $drillService ?? (function_exists('cnm_app') ? cnm_app(ReinforceDrillService::class) : new ReinforceDrillService());
    }

    protected function fail(Throwable $e): WP_REST_Response {
        if ($e instanceof InvalidArgumentException) {
            $code = 400;
        } elseif ($e instanceof RuntimeException && $e->getCode() >= 400 && $e->getCode() < 600) {
            $code = (int) $e->getCode();
        } else {
            $code = 500;
            error_log('[REINFORCE Drill Error] ' . $e->getMessage());
        }
        $msg = $code === 500 ? 'Drill service error.' : $e->getMessage();
        $slug = $code === 503 ? 'drill_unavailable' : ($code === 409 ? (strpos($msg, 'stale_drill') === 0 ? 'stale_drill' : 'drill_conflict') : 'drill_error');
        return new WP_REST_Response(['status' => 'error', 'error_code' => $slug, 'message' => $msg], $code);
    }

    protected function actionId(WP_REST_Request $request): string {
        $a = (string) ($request->get_param('action_id') ?: '');
        if ($a === '') {
            $a = (string) $request->get_header('X-Action-ID');
        }
        return trim($a);
    }

    // ------------------------------------------------------------------
    // Web
    // ------------------------------------------------------------------

    public function showDrillsWeb($request = []): void {
        $this->renderWeb('drills', 'drills', 'CNM REINFORCE · Drills & Problems', 'Workspace / REINFORCE / Drills');
    }

    public function showReassessmentsWeb($request = []): void {
        $this->renderWeb('reassessments', 'reassessments', 'CNM REINFORCE · Mistake Queue', 'Workspace / REINFORCE / Mistake Queue');
    }

    protected function renderWeb(string $template, string $activeTarget, string $title, string $breadcrumb): void {
        if (get_current_user_id() <= 0) {
            $uri = $_SERVER['REQUEST_URI'] ?? '/dashboard/reinforce';
            wp_safe_redirect(site_url('/login?redirect_to=' . urlencode($uri)));
            exit;
        }
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess(null, false, true);
        if ($err !== null) {
            wp_die(esc_html($err->get_data()['message'] ?? 'Access denied.'), 'Access Denied', ['response' => $err->get_status()]);
            exit;
        }

        [$returnKey, $returnLabel, $returnUrl] = $this->resolveReturnContext((string) ($_GET['return_to'] ?? ''));
        $hasAccess = $this->drillService->hasEntitlement($targetStudentId);

        $payload = ['has_access' => $hasAccess, 'is_parent_view' => $isParentViewer, 'student' => ['id' => $targetStudentId]];
        if ($hasAccess) {
            try {
                if ($template === 'drills') {
                    $payload = array_merge($payload, $this->drillService->getHubData($targetStudentId, $isParentViewer, $returnKey));
                    $uid = sanitize_text_field((string) ($_GET['drill'] ?? ''));
                    if ($uid !== '') {
                        try {
                            $payload['drill'] = $this->drillService->getDrill($uid, $targetStudentId, $isParentViewer);
                        } catch (RuntimeException $e) {
                            $payload['drill_error'] = $e->getMessage();
                        }
                    }
                } else {
                    $payload['queue'] = $this->drillService->queue($targetStudentId, $isParentViewer);
                }
            } catch (Throwable $e) {
                $payload['unavailable'] = true;
                $payload['unavailable_message'] = ($e instanceof RuntimeException && $e->getCode() === 503)
                    ? $e->getMessage()
                    : 'This page is temporarily unavailable. Please try again shortly.';
            }
        }

        $viewData = array_merge($payload, [
            'title'           => $title,
            'breadcrumb'      => $breadcrumb,
            'context'         => 'reinforce',
            'active_target'   => $activeTarget,
            'studentId'       => $targetStudentId,
            'return_to'       => $returnKey,
            'return_to_label' => $returnLabel,
            'return_to_url'   => $returnUrl,
        ]);

        if ($this->view !== null) {
            echo $this->view->render('reinforce/' . $template, $viewData, 'layouts/student-shell');
        } else {
            echo cnm_view('reinforce/' . $template, $viewData);
        }
    }

    // ------------------------------------------------------------------
    // REST
    // ------------------------------------------------------------------

    public function listDrills(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err, $isParent] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }
        try {
            [$rk] = $this->resolveReturnContext((string) ($request->get_param('return_to') ?: ''));
            return new WP_REST_Response($this->drillService->getHubData($sid, $isParent, $rk), 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function startDrill(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }
        try {
            $data = $this->drillService->start(
                $sid,
                (int) ($request->get_param('lesson_id') ?: 0),
                strtolower((string) ($request->get_param('drill_type') ?: 'sectional')),
                $this->actionId($request)
            );
            return new WP_REST_Response(['status' => 'success', 'drill' => $data], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getDrillState(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err, $isParent] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }
        try {
            return new WP_REST_Response(['status' => 'success', 'drill' => $this->drillService->getDrill((string) $request->get_param('uid'), $sid, $isParent)], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function answerDrill(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }
        try {
            $ev = $request->get_param('expected_version');
            $data = $this->drillService->answer(
                (string) $request->get_param('uid'),
                $sid,
                (int) ($request->get_param('question_id') ?: 0),
                (string) ($request->get_param('choice_id') ?: ''),
                $this->actionId($request),
                ($ev === null || $ev === '') ? null : (int) $ev
            );
            return new WP_REST_Response(['status' => 'success', 'drill' => $data], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function submitDrill(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }
        try {
            $data = $this->drillService->submit((string) $request->get_param('uid'), $sid, $this->actionId($request));
            return new WP_REST_Response(['status' => 'success', 'drill' => $data], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function reviewDrill(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err, $isParent] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }
        if ($isParent) {
            return new WP_REST_Response(['status' => 'error', 'error_code' => 'parent_review_forbidden', 'message' => 'Question-level feedback is private to the student.'], 403);
        }
        try {
            return new WP_REST_Response(['status' => 'success', 'feedback' => $this->drillService->review((string) $request->get_param('uid'), $sid)], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function getQueue(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err, $isParent] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }
        try {
            return new WP_REST_Response(['status' => 'success', 'queue' => $this->drillService->queue($sid, $isParent)], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }

    public function answerReassessment(WP_REST_Request $request): WP_REST_Response {
        [$sid, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }
        try {
            $confidence = sanitize_text_field((string) ($request->get_param('confidence_level') ?: 'unspecified'));
            if (!in_array($confidence, ['high', 'medium', 'low', 'unspecified'], true)) {
                $confidence = 'unspecified';
            }
            $data = $this->drillService->answerReassessment(
                $sid,
                (int) ($request->get_param('id') ?: 0),
                (string) ($request->get_param('choice_id') ?: ''),
                $this->actionId($request),
                $confidence
            );
            return new WP_REST_Response(['status' => 'success', 'result' => $data, 'missions_auto_completed' => false], 200);
        } catch (Throwable $e) {
            return $this->fail($e);
        }
    }
}
