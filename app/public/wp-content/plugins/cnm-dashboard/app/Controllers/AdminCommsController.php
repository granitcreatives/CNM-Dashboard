<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Batch\BatchManagementService;
use CNM\Dashboard\Services\Notification\BroadcastCommsService;
use InvalidArgumentException;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Admin Broadcast & Comms Centre Controller (A07 — Staged Adapters Only).
 */
class AdminCommsController
{
    protected BroadcastCommsService $comms;

    public function __construct(?BroadcastCommsService $comms = null)
    {
        $this->comms = $comms ?? new BroadcastCommsService();
    }

    protected function authorize(): bool
    {
        if (method_exists(AuthorizationService::class, 'canManageComms')) {
            return AuthorizationService::canManageComms();
        }
        return current_user_can('manage_options') || current_user_can('manage_cnm_counselling');
    }

    protected function extractParams(WP_REST_Request $request): array
    {
        $json = $request->get_json_params();
        $body = $request->get_body_params();
        return array_merge(
            is_array($body) ? $body : [],
            is_array($json) ? $json : [],
            $request->get_query_params(),
            $request->get_url_params()
        );
    }

    public function showAdminCommsWeb(array $params = []): void
    {
        if (!$this->authorize()) {
            wp_die('Unauthorized: Administrator access required.', 'Forbidden', ['response' => 403]);
        }

        $campaignsData = $this->comms->listCampaigns(25, 0);
        $logsData = $this->comms->getLogsAndOutbox([], 30, 0);
        $batches = (new BatchManagementService())->listBatches();

        echo cnm_view('admin/comms-centre', [
            'title'         => 'Broadcast & Comms Centre - CNM Admin',
            'templates'     => BroadcastCommsService::getReusableTemplates(),
            'campaigns'     => $campaignsData['campaigns'],
            'logs'          => $logsData['logs'],
            'logCounts'     => $logsData['counts'],
            'outboxEvents'  => $logsData['outbox_events'],
            'batches'       => $batches,
            'restNonce'     => wp_create_nonce('wp_rest'),
        ]);
    }

    public function listCampaigns(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $limit = max(1, min(100, (int) ($request->get_param('limit') ?: 30)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));
        return new WP_REST_Response(array_merge(['success' => true], $this->comms->listCampaigns($limit, $offset)), 200);
    }

    public function previewSegment(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $params = $this->extractParams($request);
        $segmentKey = sanitize_key((string) ($params['segment_key'] ?? 'all_students'));
        $channel = sanitize_key((string) ($params['channel'] ?? 'whatsapp'));
        $filters = is_array($params['segment_filters'] ?? null) ? $params['segment_filters'] : [];
        if (!empty($params['batch_id'])) {
            $filters['batch_id'] = (int) $params['batch_id'];
        }
        if (!empty($params['product_code'])) {
            $filters['product_code'] = sanitize_key((string) $params['product_code']);
        }
        $filters['channel'] = $channel;

        $audience = $this->comms->resolveAudienceSegment($segmentKey, $filters, 500);
        $bodyTpl = sanitize_textarea_field((string) ($params['body_template'] ?? ''));
        $samplePreview = !empty($audience['recipients'][0])
            ? $this->comms->renderMessage($bodyTpl, $audience['recipients'][0])
            : $bodyTpl;

        return new WP_REST_Response([
            'success'        => true,
            'adapter_mode'   => 'staged',
            'segment_key'    => $audience['segment_key'],
            'channel'        => $audience['channel'],
            'total'          => $audience['total'],
            'eligible'       => $audience['eligible'],
            'opted_out'      => $audience['opted_out'],
            'sample_preview' => $samplePreview,
        ], 200);
    }

    public function createOrDispatchCampaign(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $params = $this->extractParams($request);
        try {
            $res = $this->comms->createCampaign($params, (int) get_current_user_id());
            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'comms_broadcast_staged', [
                    'campaign_id' => $res['campaign']['id'] ?? 0,
                    'channel'     => $res['campaign']['channel'] ?? 'whatsapp',
                    'actor_id'    => (int) get_current_user_id(),
                ]);
            }
            return new WP_REST_Response($res, 201);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function runScheduled(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $res = $this->comms->runScheduledCampaigns();
        return new WP_REST_Response(array_merge(['success' => true, 'adapter_mode' => 'staged'], $res), 200);
    }

    public function listLogs(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $filters = [
            'channel' => sanitize_key((string) ($request->get_param('channel') ?: '')),
            'status'  => sanitize_key((string) ($request->get_param('status') ?: '')),
        ];
        $limit = max(1, min(200, (int) ($request->get_param('limit') ?: 50)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));

        return new WP_REST_Response(array_merge(['success' => true], $this->comms->getLogsAndOutbox($filters, $limit, $offset)), 200);
    }

    public function retryLog(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $logId = (int) $request->get_param('id');
        $res = $this->comms->retryFailedLogStaged($logId);
        return new WP_REST_Response($res, !empty($res['success']) ? 200 : 404);
    }
}
