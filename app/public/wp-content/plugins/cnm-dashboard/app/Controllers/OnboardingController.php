<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\Services\Auth\AuthenticationManager;

/**
 * Controller orchestrating the 5-step student onboarding wizard.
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
            $exam = isset($_POST['target_exam']) ? sanitize_text_field($_POST['target_exam']) : 'JEE';
            $class = isset($_POST['class']) ? sanitize_text_field($_POST['class']) : '12';
            $rank = isset($_POST['target_rank']) ? (int) $_POST['target_rank'] : 1000;
            $mobile = isset($_POST['mobile']) ? sanitize_text_field($_POST['mobile']) : '';

            if (empty($mobile)) {
                $error = 'Mobile number is required to complete profile registration.';
            } else {
                // Update student user metas
                update_user_meta($userId, 'cnm_mobile_number', $mobile);
                update_user_meta($userId, 'cnm_target_exam', $exam);
                update_user_meta($userId, 'cnm_class', $class);
                update_user_meta($userId, 'cnm_target_rank', $rank);

                // Initialize readiness score dynamically
                // Formula: baseline of 70, higher target rank subtracts from score, class modifications
                $rankFactor = max(1, log10($rank));
                $score = (int) round(85 - ($rankFactor * 5));
                if ($class === 'Dropper') {
                    $score += 5;
                } elseif ($class === '11') {
                    $score -= 5;
                }
                $score = max(10, min(70, $score));

                global $wpdb;
                $today = date('Y-m-d');
                $now = current_time('mysql');

                // Write to cnm_readiness_snapshots
                $wpdb->replace($wpdb->prefix . 'cnm_readiness_snapshots', [
                    'student_id' => $userId,
                    'readiness_score' => $score,
                    'snapshot_date' => $today
                ]);

                // Write to cnm_readiness_states (initial current state)
                $wpdb->replace($wpdb->prefix . 'cnm_readiness_states', [
                    'student_id' => $userId,
                    'readiness_score' => $score,
                    'readiness_state' => $score >= 85 ? 'Exam Ready' : ($score >= 70 ? 'Ready' : ($score >= 50 ? 'Building' : 'Critical')),
                    'last_calculated_at' => $now
                ]);

                // Also initialize a baseline streak record
                $wpdb->replace($wpdb->prefix . 'cnm_streaks', [
                    'student_id' => $userId,
                    'current_streak' => 0,
                    'freeze_tokens' => 2,
                    'is_frozen' => 0,
                    'last_active_date' => '1970-01-01'
                ]);

                // Mark onboarding as completed
                update_user_meta($userId, 'cnm_onboarding_completed', 1);

                // Redirect to the dashboard
                wp_redirect(home_url('/dashboard'));
                exit;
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
}
