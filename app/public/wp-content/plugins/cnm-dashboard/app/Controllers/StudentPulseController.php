<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Intelligence\StudentPulseService;
use InvalidArgumentException;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Student Pulse & Speed-Lab REST Controller.
 *
 * Endpoints (/wp-json/cnm-dashboard/v1):
 * - GET  /pulse/telemetry
 * - POST /pulse/vibe-mode
 * - POST /pulse/dream-target
 * - POST /reinforce/quick-dna-tag
 */
class StudentPulseController {
    protected StudentPulseService $pulseService;

    public function __construct(?StudentPulseService $pulseService = null) {
        $this->pulseService = $pulseService ?? (
            function_exists('cnm_app') ? cnm_app(StudentPulseService::class) : new StudentPulseService()
        );
    }

    /**
     * Enforce WP authentication, CSRF nonce validation on browser-cookie writes,
     * student/admin ownership, and strict parent read-only isolation (403 on POST).
     *
     * @param WP_REST_Request $request
     * @param bool $requireWrite
     * @return array{0:int, 1:?WP_REST_Response, 2:bool} [targetStudentId, errorResponse, isParentViewer]
     */
    protected function authorizeAccess(WP_REST_Request $request, bool $requireWrite = false): array {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'authentication_required',
                    'message'    => 'Login required.',
                ], 401),
                false,
            ];
        }

        if ($requireWrite) {
            $nonce = $request->get_header('x-wp-nonce')
                ?: $request->get_header('x_wp_nonce')
                ?: $request->get_param('_wpnonce');

            $hasCookieAuth = defined('LOGGED_IN_COOKIE') && !empty($_COOKIE[LOGGED_IN_COOKIE]);
            if (($hasCookieAuth && empty($nonce)) || (!empty($nonce) && !wp_verify_nonce((string) $nonce, 'wp_rest'))) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'invalid_nonce',
                        'message'    => 'CSRF nonce verification failed.',
                    ], 403),
                    false,
                ];
            }
        }

        $authz = null;
        if (function_exists('cnm_app') && class_exists(\CNM\Dashboard\Services\Auth\AuthorizationService::class)) {
            try {
                $authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
            } catch (Throwable $e) {
                $authz = null;
            }
        }

        $user = wp_get_current_user();
        $roles = $user ? (array) $user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options') || current_user_can('manage_options');
        $isParentRole = !$isAdmin && (
            in_array('parent', $roles, true)
            || in_array('cnm_parent', $roles, true)
            || current_user_can('cnm_view_parent_dashboard')
            || ($authz && method_exists($authz, 'hasRole') && $authz->hasRole('parent'))
        );

        if ($requireWrite && $isParentRole) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'parent_write_forbidden',
                    'message'    => 'Parent accounts have read-only access.',
                ], 403),
                true,
            ];
        }

        $requestedStudentId = (int) ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0);

        if ($requestedStudentId <= 0 && $isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id'])) {
            $requestedStudentId = (int) $_COOKIE['cnm_admin_switched_student_id'];
        }

        if ($requestedStudentId <= 0 && $isParentRole) {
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
                        'message'    => 'Valid linked student required.',
                    ], 403),
                    true,
                ];
            }
        }

        $targetStudentId = $requestedStudentId > 0 ? $requestedStudentId : $currentUserId;
        $isSelf = ($targetStudentId === $currentUserId);
        $isParentViewer = false;

        if (!$isAdmin && $isParentRole && $isSelf) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'access_denied',
                    'message'    => 'Valid linked student required.',
                ], 403),
                true,
            ];
        }

        $hasStudentRole = in_array('student', $roles, true)
            || current_user_can('cnm_view_student_dashboard')
            || ($authz && method_exists($authz, 'hasRole') && $authz->hasRole('student'));

        if (!$isAdmin && $isSelf && !$hasStudentRole) {
            return [
                0,
                new WP_REST_Response([
                    'status'     => 'error',
                    'error_code' => 'forbidden',
                    'message'    => 'Student role required.',
                ], 403),
                false,
            ];
        }

        if (!$isAdmin && !$isSelf) {
            if ($requireWrite) {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'forbidden',
                        'message'    => 'Not authorised to modify another student\'s intelligence settings.',
                    ], 403),
                    false,
                ];
            }

            if ($isParentRole) {
                $isLinked = false;
                if ($authz && method_exists($authz, 'isParentOf')) {
                    $isLinked = (bool) $authz->isParentOf($currentUserId, $targetStudentId);
                } else {
                    global $wpdb;
                    $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                    $isLinked = ((int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM {$mapTable} WHERE parent_id = %d AND student_id = %d",
                        $currentUserId,
                        $targetStudentId
                    ))) > 0;
                }
                if ($isLinked) {
                    $isParentViewer = true;
                } else {
                    return [
                        0,
                        new WP_REST_Response([
                            'status'     => 'error',
                            'error_code' => 'access_denied',
                            'message'    => 'Not authorised to view this student.',
                        ], 403),
                        true,
                    ];
                }
            } else {
                return [
                    0,
                    new WP_REST_Response([
                        'status'     => 'error',
                        'error_code' => 'forbidden',
                        'message'    => 'Cross-student access forbidden.',
                    ], 403),
                    false,
                ];
            }
        }

        return [$targetStudentId, null, $isParentViewer];
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/pulse/telemetry
     */
    public function getTelemetry(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        try {
            $snapshot = $this->pulseService->getPulseSnapshot($targetStudentId);
            return new WP_REST_Response(array_merge([
                'status'         => 'success',
                'is_parent_view' => $isParentViewer,
            ], $snapshot), 200);
        } catch (Throwable $e) {
            error_log('[CNM Pulse Telemetry Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'pulse_telemetry_error',
                'message'    => 'Unable to load student telemetry.',
            ], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/pulse/vibe-mode
     */
    public function setVibeMode(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $mode = (string) ($request->get_param('vibe_mode') ?: $request->get_param('mode') ?: '');

        try {
            $savedMode = $this->pulseService->setVibeMode($targetStudentId, $mode);
            return new WP_REST_Response([
                'status'    => 'success',
                'vibe_mode' => $savedMode,
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_vibe_mode',
                'message'    => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            error_log('[CNM Vibe Mode Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'vibe_mode_error',
                'message'    => 'Unable to save vibe mode.',
            ], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/pulse/dream-target
     */
    public function setDreamTarget(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $input = [];
        foreach (['dream_college', 'target_air', 'exam_type', 'target_year'] as $field) {
            if ($request->has_param($field)) {
                $input[$field] = $request->get_param($field);
            }
        }

        try {
            $saved = $this->pulseService->setDreamTarget($targetStudentId, $input);
            return new WP_REST_Response([
                'status'       => 'success',
                'dream_target' => $saved,
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_dream_target',
                'message'    => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            error_log('[CNM Dream Target Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'dream_target_error',
                'message'    => 'Unable to save dream target.',
            ], 500);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/pulse/tactical-briefing
     */
    public function getTacticalBriefing(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err, $isParentViewer] = $this->authorizeAccess($request, false);
        if ($err !== null) {
            return $err;
        }

        try {
            $briefing = $this->pulseService->getTacticalBriefing($targetStudentId);
            return new WP_REST_Response(array_merge([
                'status'         => 'success',
                'student_id'     => $targetStudentId,
                'is_parent_view' => $isParentViewer,
            ], $briefing), 200);
        } catch (Throwable $e) {
            error_log('[CNM Tactical Briefing Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'tactical_briefing_error',
                'message'    => 'Unable to load tactical briefing.',
            ], 500);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/reinforce/quick-dna-tag
     */
    public function recordQuickDnaTag(WP_REST_Request $request): WP_REST_Response {
        [$targetStudentId, $err] = $this->authorizeAccess($request, true);
        if ($err !== null) {
            return $err;
        }

        $questionId = (int) ($request->get_param('question_id') ?: 0);
        $lessonId   = (int) ($request->get_param('lesson_id') ?: 0);
        $dnaType    = (string) ($request->get_param('dna_type') ?: '');

        try {
            $res = $this->pulseService->recordQuickDnaTag($targetStudentId, $questionId, $lessonId, $dnaType);
            return new WP_REST_Response([
                'status'       => 'success',
                'last_tag'     => $res['last_tag'],
                'buffer_count' => $res['buffer_count'],
                'error_dna'    => $res['error_dna'],
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'invalid_dna_tag',
                'message'    => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            error_log('[CNM Quick DNA Tag Error] ' . $e->getMessage());
            return new WP_REST_Response([
                'status'     => 'error',
                'error_code' => 'quick_dna_tag_error',
                'message'    => 'Unable to record Error DNA tag.',
            ], 500);
        }
    }
}
