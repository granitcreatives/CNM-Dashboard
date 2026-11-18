<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\DashboardService;

/**
 * Dashboard Entry Controller
 * 
 * Manages loading the Student and Parent standalone layouts.
 */
class DashboardController {
    /**
     * The View Renderer.
     *
     * @var View
     */
    protected View $view;

    /**
     * The Authentication Manager.
     *
     * @var AuthenticationManager
     */
    protected AuthenticationManager $auth;

    /**
     * The Authorization Service.
     *
     * @var AuthorizationService
     */
    protected AuthorizationService $authz;

    /**
     * The Dashboard Service.
     *
     * @var DashboardService
     */
    protected DashboardService $dashboard;

    /**
     * Constructor.
     *
     * @param View                  $view
     * @param AuthenticationManager $auth
     * @param AuthorizationService  $authz
     * @param DashboardService      $dashboard
     */
    public function __construct(
        View $view,
        AuthenticationManager $auth,
        AuthorizationService $authz,
        DashboardService $dashboard
    ) {
        $this->view = $view;
        $this->auth = $auth;
        $this->authz = $authz;
        $this->dashboard = $dashboard;
    }

    /**
     * Render the student dashboard.
     *
     * @param array $params
     * @return void
     */
    public function studentIndex(array $params = []): void {
        global $wpdb;

        $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user = $this->auth->user();
        $userName = $user ? $user->display_name : 'Student';
        $userId = $user ? $user->ID : 0;

        // Retrieve DTO View Model
        $dto = $this->dashboard->getStudentDashboardDTO($userId, $userName, 'Student Member');

        // Fetch academic taxonomy — required by the Study Planner panel and any future
        // modules that need subject/topic dropdowns inside the student shell.
        $subjects  = $wpdb->get_results("SELECT subject_id, subject_name FROM {$wpdb->prefix}cnm_academic_subjects ORDER BY subject_name ASC") ?: [];
        $topics    = $wpdb->get_results("SELECT topic_id, subject_id, topic_name FROM {$wpdb->prefix}cnm_academic_topics ORDER BY topic_name ASC") ?: [];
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
     * Render the parent dashboard.
     *
     * @param array $params
     * @return void
     */
    public function parentIndex(array $params = []): void {
        $assets = cnm_app(\CNM\Dashboard\App\AssetManager::class);
        $user = $this->auth->user();
        $parentId = $user ? $user->ID : 0;

        // 1. Resolve studentId via secure share_token lookup (ISSUE-27 fix)
        $studentId = 0;

        // A. Preferred: opaque share_token — not guessable
        $shareToken = isset($_GET['share_token']) ? sanitize_text_field($_GET['share_token']) : '';
        if ($shareToken) {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT student_id FROM {$table} WHERE share_token = %s LIMIT 1",
                $shareToken
            ));
            if ($row) {
                $studentId = (int) $row->student_id;
            }
        }

        // B. Fallback: monitoring_code (supports legacy CNM-{id}-SHARE and new secure random CNM-X8K4M2Q9)
        if (!$studentId) {
            $monitoringCode = isset($_GET['monitoring_code']) ? sanitize_text_field($_GET['monitoring_code']) : '';
            if ($monitoringCode) {
                if (preg_match('/^CNM-(\d+)-SHARE$/', $monitoringCode, $matches)) {
                    $studentId = (int)$matches[1];
                } else {
                    // Try resolving new secure random code from usermeta
                    global $wpdb;
                    $studentId = (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'cnm_student_share_code' AND meta_value = %s LIMIT 1",
                        $monitoringCode
                    ));
                }

                if ($studentId > 0) {
                    // Security: verify this parent actually has a mapping to this student
                    global $wpdb;
                    $table = $wpdb->prefix . 'cnm_parent_student_mappings';
                    $mapping = $wpdb->get_row($wpdb->prepare(
                        "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                        $parentId,
                        $studentId
                    ));
                    if (!$mapping && !$this->authz->hasRole('administrator')) {
                        $studentId = 0; // Deny if no relationship found
                    }
                }
            }
        }

        // C. Last resort: first mapped student for this parent
        if (!$studentId && $parentId) {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            $studentId = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT student_id FROM {$table} WHERE parent_id = %d LIMIT 1",
                $parentId
            ));
        }

        // 2. Verify relationship for the resolved student
        if ($studentId) {
            global $wpdb;
            $table = $wpdb->prefix . 'cnm_parent_student_mappings';
            $mapping = $wpdb->get_row($wpdb->prepare(
                "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
                $parentId,
                $studentId
            ));
            if (!$mapping && !$this->authz->hasRole('administrator')) {
                wp_die('Unauthorized access to student profile.', 'Forbidden', ['response' => 403]);
            }
        } else {
            wp_die('No student associated with this parent account.', 'Forbidden', ['response' => 403]);
        }

        // 4. Retrieve student display details
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? $studentUser->display_name : 'Student';

        // 5. Retrieve DTO View Model for Parent Layout using resolved student ID and name
        $dto = $this->dashboard->getStudentDashboardDTO($studentId, $studentName, 'Parent Sponsor');

        $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
        $testHistory = $testService ? $testService->getStudentHistory($studentId) : [];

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
            'title' => 'CNM Parent OS',
            'dto' => $dto,
            'test_history' => $testHistory,
            'academic_journey' => $academicJourney,
            'app_css_url' => $assets->getStyleUrl('css/app.css'),
            'app_js_url' => $assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }
}
