<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Controller orchestrating the 5-step student onboarding wizard and operational checklist.
 */
class OnboardingController {
    protected View $view;
    protected AssetManager $assets;
    protected AuthenticationManager $auth;

    /**
     * Constructor.
     */
    public function __construct(View $view, AssetManager $assets, AuthenticationManager $auth) {
        $this->view = $view;
        $this->assets = $assets;
        $this->auth = $auth;
    }

    /**
     * GET/POST /onboarding
     */
    public function show(): void {
        $userId = $this->auth->id();
        $error = '';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nonce = isset($_POST['cnm_onboarding_nonce']) ? sanitize_text_field(wp_unslash($_POST['cnm_onboarding_nonce'])) : '';
            if (!wp_verify_nonce($nonce, 'cnm_onboarding_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
            } else {
                $exam = isset($_POST['target_exam']) ? sanitize_text_field($_POST['target_exam']) : 'JEE';
                $class = isset($_POST['class']) ? sanitize_text_field($_POST['class']) : '12';
                $rank = isset($_POST['target_rank']) ? (int) $_POST['target_rank'] : 1000;
                $mobile = isset($_POST['mobile']) ? sanitize_text_field($_POST['mobile']) : '';

                if (empty($mobile)) {
                    $error = 'Mobile number is required to complete profile registration.';
                } else {
                    $mobile = preg_replace('/\s+/', '', $mobile); // Strip spaces
                    if (!cnm_is_valid_indian_mobile($mobile)) {
                        $error = 'Please enter a valid 10-digit Indian mobile number (must start with 6-9, and cannot be a test/placeholder number).';
                    } else {
                        // Check duplicate phone number
                        $existing_phone = get_users([
                            'meta_key'   => 'cnm_mobile_number',
                            'meta_value' => $mobile,
                            'exclude'    => [$userId],
                            'number'     => 1,
                            'fields'     => 'ID'
                        ]);
                        if (!empty($existing_phone)) {
                            $error = 'A user is already registered with this mobile number.';
                        } else {
                            try {
                                global $wpdb;
                                $journeyService = new OnboardingJourneyService($wpdb);
                                $actionId = "onboarding_sub_{$userId}";
                                $journeyService->submitOnboarding($userId, [
                                    'exam'   => $exam,
                                    'class'  => $class,
                                    'rank'   => $rank,
                                    'mobile' => $mobile,
                                ], $actionId);

                                // Redirect to the dashboard
                                wp_redirect(home_url('/dashboard'));
                                exit;
                            } catch (\Throwable $e) {
                                error_log('[Onboarding Submission Error] ' . $e->getMessage());
                                $error = 'An unexpected error occurred while completing your profile. Please try again.';
                            }
                        }
                    }
                }
            }
        }

        // Prepopulate student name & email
        $user = $this->auth->user();
        $studentName = $user ? $user->display_name : '';
        $studentEmail = $user ? $user->user_email : '';
        $studentMobile = get_user_meta($userId, 'cnm_mobile_number', true) ?: '';

        echo $this->view->render('auth/onboarding', [
            'title' => 'Student OS - Complete Onboarding',
            'studentName' => $studentName,
            'studentEmail' => $studentEmail,
            'studentMobile' => $studentMobile,
            'error' => $error,
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * REST GET /cnm-dashboard/v1/onboarding/checklist
     *
     * Returns the 6-milestone onboarding checklist for the authenticated student or specified student (admin).
     */
    public function getChecklist(WP_REST_Request $request): WP_REST_Response {
        $currentUserId = get_current_user_id();
        if ($currentUserId <= 0) {
            return new WP_REST_Response(['error' => 'Authentication required.'], 401);
        }

        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $currentUserId;

        // Authorization check: students can only view their own checklist unless admin
        if ($studentId !== $currentUserId && !current_user_can('manage_options') && !current_user_can('manage_cnm_crm')) {
            return new WP_REST_Response(['error' => 'Unauthorized access to student checklist.'], 403);
        }

        try {
            $journeyService = new OnboardingJourneyService();
            $checklist = $journeyService->getStudentChecklist($studentId);
            return new WP_REST_Response($checklist, 200);
        } catch (\Throwable $e) {
            error_log('[Onboarding Checklist Error] ' . $e->getMessage());
            return new WP_REST_Response(['error' => 'An unexpected error occurred while loading your onboarding checklist.'], 500);
        }
    }
}
