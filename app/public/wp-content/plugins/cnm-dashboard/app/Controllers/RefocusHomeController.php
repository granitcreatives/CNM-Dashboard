<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Web and REST Controller for REFOCUS Home (Overview).
 *
 * Enforces:
 * - Server-side authentication, student ownership / parent mapping, and `refocus` entitlement.
 * - Parent privacy isolation (no private mentor feedback, reflections, or personal notes).
 * - Distinct HTTP 503 unavailable responses when core planning/assessment sources fail.
 * - Zero database mutations on GET requests.
 */
class RefocusHomeController
{
    protected RefocusHomeService $service;
    protected ?AuthorizationService $auth;
    protected ?View $view;

    public function __construct(
        ?RefocusHomeService $service = null,
        ?AuthorizationService $auth = null,
        ?View $view = null
    ) {
        $this->service = $service ?? new RefocusHomeService();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->view = $view ?? (function_exists('cnm_app') ? cnm_app(View::class) : null);
    }

    /**
     * Resolve target student ID and enforce ownership, parent delegation, and `refocus` entitlement.
     *
     * @return array{0:int,1:?WP_REST_Response,2:bool} [targetStudentId, errorResponse, isParentViewer]
     */
    protected function authorizeHomeAccess(?WP_REST_Request $request = null): array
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

        $requestedStudentId = 0;
        if ($request !== null) {
            $requestedStudentId = (int) ($request->get_param('target_student_id') ?: $request->get_param('student_id') ?: 0);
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
            $isVerifiedParent = false;
            if ($isParentRole) {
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
            // Ensure self-caller is actually a student (not an unassigned mentor/staff without student role)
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

        // Enforce authoritative REFOCUS product entitlement
        $hasRefocusAccess = $isAdmin
            || ($this->auth !== null
                ? $this->auth->hasStudentProductAccess($targetStudentId, 'refocus')
                : false);

        if (!$hasRefocusAccess) {
            return [
                $targetStudentId,
                new WP_REST_Response([
                    'status'     => 'restricted',
                    'error_code' => 'entitlement_required',
                    'error'      => 'Active REFOCUS program entitlement is required to access REFOCUS Overview.',
                ], 403),
                $isParentViewer,
            ];
        }

        return [$targetStudentId, null, $isParentViewer];
    }

    /**
     * Apply disposable fixture-only transient failure injection if armed for bounded browser testing.
     */
    protected function applyFixtureTransientFailureIfArmed(int $studentId): bool
    {
        if ($studentId <= 0 || empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))) {
            return false;
        }
        $transientKey = 'cnm_test_rh_fail_' . $studentId;
        $cfg = get_transient($transientKey);
        if (!is_array($cfg) || (int) ($cfg['remaining'] ?? 0) <= 0) {
            return false;
        }

        $remaining = (int) $cfg['remaining'] - 1;
        if ($remaining <= 0) {
            delete_transient($transientKey);
        } else {
            $cfg['remaining'] = $remaining;
            set_transient($transientKey, $cfg, 120);
        }

        $source = !empty($cfg['source']) ? (string) $cfg['source'] : 'power_planner';
        $message = !empty($cfg['message']) ? (string) $cfg['message'] : 'Simulated temporary data outage.';
        $this->service->setSimulatedFailure($source, $message);
        return true;
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/refocus/home
     */
    public function getHomeData(WP_REST_Request $request): WP_REST_Response
    {
        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeHomeAccess($request);
        if ($errResponse !== null) {
            return $errResponse;
        }

        $armed = $this->applyFixtureTransientFailureIfArmed($targetStudentId);
        try {
            $refDate = $request->get_param('date') ? sanitize_text_field((string) $request->get_param('date')) : null;
            $viewModel = $this->service->getHomeViewModel($targetStudentId, [
                'is_parent_viewer' => $isParentViewer,
                'reference_date'   => $refDate,
            ]);
            if ($armed) {
                $this->service->clearSimulatedFailures();
            }

            if (($viewModel['status'] ?? '') === 'unavailable') {
                return new WP_REST_Response($viewModel, 503);
            }

            return new WP_REST_Response($viewModel, 200);
        } catch (Throwable $e) {
            if ($armed) {
                $this->service->clearSimulatedFailures();
            }
            return new WP_REST_Response([
                'status'        => 'unavailable',
                'home_state'    => RefocusHomeService::STATE_UNAVAILABLE,
                'retryable'     => true,
                'error_code'    => 'internal_error',
                'error_message' => 'We could not load your current REFOCUS plan right now. Your saved plan and ratings are untouched.',
            ], 503);
        }
    }

    /**
     * Web route: GET /dashboard/refocus
     */
    public function showHomeWeb(): void
    {
        if (get_current_user_id() <= 0) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeHomeAccess(null);

        if ($errResponse !== null) {
            $errData = $errResponse->get_data();
            $statusCode = $errResponse->get_status();
            status_header($statusCode);
            nocache_headers();

            if (is_array($errData) && ($errData['error_code'] ?? '') === 'entitlement_required') {
                $restrictedModel = [
                    'status'        => 'restricted',
                    'home_state'    => 'state_restricted',
                    'retryable'     => false,
                    'error_code'    => 'entitlement_required',
                    'error_message' => 'REFOCUS Overview requires an active REFOCUS program entitlement on your account.',
                    'student'       => [
                        'id'           => $targetStudentId ?: get_current_user_id(),
                        'display_name' => wp_get_current_user()->display_name ?: 'Student',
                        'initials'     => 'ST',
                    ],
                    'navigation'    => [
                        'back_to_workspace' => [
                            'label' => 'My workspace',
                            'url'   => site_url('/dashboard#programs'),
                        ],
                        'overview' => [
                            'key'        => 'overview',
                            'label'      => 'Overview',
                            'url'        => site_url('/dashboard/refocus'),
                            'active'     => true,
                            'accessible' => false,
                        ],
                        'groups' => [],
                        'footer_workspace' => [
                            'label' => 'Student workspace',
                            'url'   => site_url('/dashboard#programs'),
                        ],
                    ],
                    'hero' => [
                        'eyebrow'  => 'REFOCUS · OVERVIEW',
                        'heading'  => 'REFOCUS is not active on this account.',
                        'subtitle' => 'Return to your student workspace to view your active programs.',
                    ],
                ];
                $this->renderHomeTemplate($restrictedModel);
                return;
            }

            wp_die(
                esc_html((string) ($errData['error'] ?? 'Access denied.')),
                'Unauthorized Access',
                ['response' => $statusCode]
            );
        }

        $armed = $this->applyFixtureTransientFailureIfArmed($targetStudentId);
        try {
            $viewModel = $this->service->getHomeViewModel($targetStudentId, [
                'is_parent_viewer' => $isParentViewer,
            ]);
        } catch (Throwable $e) {
            $viewModel = [
                'status'        => 'unavailable',
                'home_state'    => RefocusHomeService::STATE_UNAVAILABLE,
                'retryable'     => true,
                'error_code'    => 'internal_error',
                'error_message' => 'We could not load your current REFOCUS plan right now. Your saved plan and ratings are untouched.',
                'student'       => [
                    'id'           => $targetStudentId,
                    'display_name' => wp_get_current_user()->display_name ?: 'Student',
                    'initials'     => 'ST',
                ],
                'navigation'    => [
                    'back_to_workspace' => ['label' => 'My workspace', 'url' => site_url('/dashboard#today')],
                    'overview'          => ['key' => 'overview', 'label' => 'Overview', 'url' => site_url('/dashboard/refocus'), 'active' => true, 'accessible' => true],
                    'groups'            => [],
                    'footer_workspace'  => ['label' => 'Student workspace', 'url' => site_url('/dashboard#today')],
                ],
                'hero' => [
                    'eyebrow'  => 'REFOCUS · OVERVIEW',
                    'heading'  => 'REFOCUS Overview',
                    'subtitle' => 'Your study workspace is temporarily unable to reach your saved planning records.',
                ],
            ];
        } finally {
            if ($armed) {
                $this->service->clearSimulatedFailures();
            }
        }

        if (($viewModel['status'] ?? '') === 'unavailable') {
            status_header(503);
        } else {
            status_header(200);
        }
        nocache_headers();

        $this->renderHomeTemplate($viewModel);
    }

    /**
     * Render the standalone scoped REFOCUS Home template.
     *
     * @param array<string, mixed> $homeModel
     */
    protected function renderHomeTemplate(array $homeModel): void
    {
        $templateData = [
            'home'          => $homeModel,
            'rest_home_url' => esc_url_raw(rest_url('cnm-dashboard/v1/refocus/home')),
            'rest_nonce'    => wp_create_nonce('wp_rest'),
        ];

        if ($this->view !== null) {
            echo $this->view->render('dashboard/refocus/home', $templateData);
            return;
        }

        $file = dirname(__DIR__, 2) . '/templates/dashboard/refocus/home.php';
        if (file_exists($file)) {
            $home = $templateData['home'];
            $rest_home_url = $templateData['rest_home_url'];
            $rest_nonce = $templateData['rest_nonce'];
            include $file;
        }
    }

    /**
     * Web route: GET /dashboard/refocus/blueprint
     *
     * Standalone REFOCUS 90-Day Blueprint route supporting both entitled students
     * and verified linked parents (read-only) without exposing student-only tabs in /dashboard.
     */
    public function showBlueprintWeb(): void
    {
        if (get_current_user_id() <= 0) {
            wp_safe_redirect(home_url('/login'));
            exit;
        }

        [$targetStudentId, $errResponse, $isParentViewer] = $this->authorizeHomeAccess(null);
        if ($errResponse !== null) {
            $errData = $errResponse->get_data();
            $statusCode = $errResponse->get_status();
            status_header($statusCode);
            nocache_headers();
            wp_die(
                esc_html((string) ($errData['error'] ?? 'Access denied.')),
                'Unauthorized Access',
                ['response' => $statusCode]
            );
        }

        status_header(200);
        nocache_headers();

        $pluginRootUrl = plugin_dir_url(dirname(__DIR__, 2) . '/cnm-dashboard.php');
        $appCssUrl     = $pluginRootUrl . 'assets/css/app.css';
        $themeCssUrl   = $pluginRootUrl . 'assets/css/refocus-theme.css';
        $restBaseUrl   = esc_url_raw(rest_url('cnm-dashboard/v1'));
        $restNonce     = wp_create_nonce('wp_rest');
        $dto           = (object) [
            'studentId'      => $targetStudentId,
            'isParentViewer' => $isParentViewer,
        ];

        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>REFOCUS &middot; 90-Day Blueprint &mdash; CNM Workspace</title>
    <link rel="stylesheet" href="<?php echo esc_url($appCssUrl); ?>">
    <link rel="stylesheet" href="<?php echo esc_url($themeCssUrl); ?>">
    <script>
        window.CNM_DASHBOARD_CONFIG = {
            restUrl: <?php echo wp_json_encode($restBaseUrl); ?>,
            nonce: <?php echo wp_json_encode($restNonce); ?>,
            studentId: <?php echo (int) $targetStudentId; ?>,
            isParentViewer: <?php echo $isParentViewer ? 'true' : 'false'; ?>
        };
    </script>
</head>
<body class="cnm-refocus-theme" style="margin: 0; background: #070E1B; color: #F4F7FC; min-height: 100vh;">
    <main style="max-width: 1380px; margin: 0 auto; padding: 20px 18px 48px;">
        <?php include dirname(__DIR__, 2) . '/templates/dashboard/refocus/blueprint.php'; ?>
    </main>
</body>
</html>
        <?php
    }
}
