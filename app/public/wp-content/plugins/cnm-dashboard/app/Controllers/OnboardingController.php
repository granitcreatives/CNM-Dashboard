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

        // Existing cohort/admission data
        $existingExam = (string) get_user_meta($userId, 'cnm_target_exam', true);
        $existingClass = (string) (get_user_meta($userId, 'cnm_academic_class', true) ?: get_user_meta($userId, 'cnm_class', true));
        $existingYear = (string) (get_user_meta($userId, 'cnm_target_year', true) ?: ((int) date('Y') + 1));
        $existingRank = (int) (get_user_meta($userId, 'cnm_target_rank', true) ?: 1000);
        $isReviewMode = (bool) get_user_meta($userId, 'cnm_onboarding_completed', true);

        // Admission locked check
        $hasActiveEntitlement = false;
        if (class_exists('\\CNM\\Dashboard\\Services\\Auth\\AuthorizationService')) {
            try {
                $authService = new \CNM\Dashboard\Services\Auth\AuthorizationService();
                foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $prg) {
                    if ($authService->hasStudentProductAccess($userId, $prg)) {
                        $hasActiveEntitlement = true;
                        break;
                    }
                }
            } catch (\Throwable $e) {
                $hasActiveEntitlement = false;
            }
        }
        $isAdmissionLocked = $isReviewMode || (!empty($existingExam) && $hasActiveEntitlement) || (bool) get_user_meta($userId, 'cnm_admission_locked', true);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $nonce = isset($_POST['cnm_onboarding_nonce']) ? sanitize_text_field(wp_unslash($_POST['cnm_onboarding_nonce'])) : '';
            if (!wp_verify_nonce($nonce, 'cnm_onboarding_action')) {
                $error = 'Security check failed. Please refresh the page and try again.';
            } else {
                // If admission is locked, preserve existing cohort fields
                if ($isAdmissionLocked) {
                    $exam = !empty($existingExam) ? $existingExam : 'JEE';
                    $class = !empty($existingClass) ? $existingClass : '12';
                    $targetYear = !empty($existingYear) ? $existingYear : (string) ((int) date('Y') + 1);
                } else {
                    $exam = isset($_POST['target_exam']) ? sanitize_text_field($_POST['target_exam']) : (!empty($existingExam) ? $existingExam : 'JEE');
                    $class = isset($_POST['class']) ? sanitize_text_field($_POST['class']) : (!empty($existingClass) ? $existingClass : '12');
                    $targetYear = isset($_POST['target_year']) ? sanitize_text_field($_POST['target_year']) : (!empty($existingYear) ? $existingYear : (string) ((int) date('Y') + 1));
                }

                $rank = isset($_POST['target_rank']) ? (int) $_POST['target_rank'] : $existingRank;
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

                                // Day-1 Planning & Comfort fields
                                if (isset($_POST['nickname'])) {
                                    $nick = sanitize_text_field(trim((string) $_POST['nickname']));
                                    update_user_meta($userId, 'cnm_nickname', $nick);
                                    update_user_meta($userId, 'nickname', $nick);
                                }
                                if (isset($_POST['ui_lang'])) {
                                    $lang = sanitize_text_field($_POST['ui_lang']);
                                    if (in_array($lang, ['en', 'hi'], true)) {
                                        update_user_meta($userId, 'cnm_ui_lang', $lang);
                                    }
                                }
                                if (isset($_POST['theme'])) {
                                    $theme = sanitize_text_field($_POST['theme']);
                                    if (in_array($theme, ['dark', 'light'], true) && function_exists('cnm_get_student_preferences')) {
                                        $prefs = cnm_get_student_preferences($userId);
                                        $prefs['appearance']['theme'] = $theme;
                                        update_user_meta($userId, 'cnm_student_preferences', $prefs);
                                    }
                                }
                                if (isset($_POST['dream_college'])) {
                                    update_user_meta($userId, 'cnm_dream_college', sanitize_text_field($_POST['dream_college']));
                                }
                                if (isset($_POST['daily_study_hours']) && is_numeric($_POST['daily_study_hours'])) {
                                    $dHours = max(1.0, min(14.0, (float) $_POST['daily_study_hours']));
                                    update_user_meta($userId, 'cnm_daily_study_hours', $dHours);
                                    $wkHours = min(14.0, $dHours + 2.0);
                                    update_user_meta($userId, 'cnm_weekly_availability_daily', [
                                        'mon' => $dHours,
                                        'tue' => $dHours,
                                        'wed' => $dHours,
                                        'thu' => $dHours,
                                        'fri' => $dHours,
                                        'sat' => $wkHours,
                                        'sun' => $wkHours,
                                    ]);
                                }
                                if (isset($_POST['mvd_hours']) && is_numeric($_POST['mvd_hours'])) {
                                    update_user_meta($userId, 'cnm_mvd_hours', max(0.5, min(12.0, (float) $_POST['mvd_hours'])));
                                }
                                if (isset($_POST['focus_sprint_minutes']) && is_numeric($_POST['focus_sprint_minutes'])) {
                                    $fMins = (int) $_POST['focus_sprint_minutes'];
                                    update_user_meta($userId, 'cnm_focus_sprint_minutes', $fMins);
                                    if (function_exists('cnm_get_student_preferences')) {
                                        $prefs = cnm_get_student_preferences($userId);
                                        $prefs['study_rhythm']['default_focus_minutes'] = $fMins;
                                        update_user_meta($userId, 'cnm_student_preferences', $prefs);
                                    }
                                }
                                if (isset($_POST['peak_energy_window'])) {
                                    update_user_meta($userId, 'cnm_peak_energy_window', sanitize_text_field($_POST['peak_energy_window']));
                                }

                                if (!$isReviewMode) {
                                    $journeyService = new OnboardingJourneyService($wpdb);
                                    $actionId = "onboarding_sub_{$userId}";
                                    $journeyService->submitOnboarding($userId, [
                                        'exam'        => $exam,
                                        'class'       => $class,
                                        'target_year' => $targetYear,
                                        'rank'        => $rank,
                                        'mobile'      => $mobile,
                                    ], $actionId);
                                }

                                // Optional 1-click 7-day free trial activation from Step 5
                                if (!empty($_POST['activate_free_trial']) || !empty($_POST['activate_trial'])) {
                                    try {
                                        if (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class)) {
                                            \CNM\Dashboard\Services\Commerce\StudentTrialService::startSevenDayTrial($userId, 'onboarding_step5');
                                        }
                                    } catch (\Throwable $te) {
                                        // Non-fatal if already active or used
                                    }
                                }

                                // Persist chosen dashboard style (Simple Desk vs Gamified Rank Arena)
                                if (isset($_POST['dashboard_mode']) && in_array($_POST['dashboard_mode'], ['simple', 'gamified'], true)) {
                                    if (function_exists('cnm_get_student_preferences')) {
                                        $prefs = cnm_get_student_preferences($userId);
                                        $canGamified = function_exists('cnm_can_use_gamified_mode') ? cnm_can_use_gamified_mode($userId) : true;
                                        $prefs['appearance']['dashboard_mode'] = ($_POST['dashboard_mode'] === 'gamified' && $canGamified) ? 'gamified' : 'simple';
                                        update_user_meta($userId, 'cnm_student_preferences', $prefs);
                                    }
                                }

                                // Route to launch destination
                                $destChoice = isset($_POST['launch_destination']) ? sanitize_text_field($_POST['launch_destination']) : 'today';
                                if ($destChoice === 'reconnect') {
                                    $destUrl = site_url('/dashboard/courses');
                                } elseif ($destChoice === 'rank_snapshot') {
                                    $destUrl = site_url('/dashboard/refocus/rank-snapshot');
                                } else {
                                    $savedRedirect = (string) get_user_meta($userId, 'cnm_post_onboarding_redirect', true);
                                    if (!empty($savedRedirect)) {
                                        delete_user_meta($userId, 'cnm_post_onboarding_redirect');
                                        $destUrl = $savedRedirect;
                                    } else {
                                        $destUrl = home_url('/dashboard');
                                    }
                                }

                                if (!defined('CNM_TESTING_ENV')) {
                                    wp_redirect($destUrl);
                                    exit;
                                }
                                return;
                            } catch (\Throwable $e) {
                                error_log('[Onboarding Submission Error] ' . $e->getMessage());
                                $error = 'An unexpected error occurred while completing your profile. Please try again.';
                            }
                        }
                    }
                }
            }
        }

        // Prepopulate student data
        $user = $this->auth->user();
        $studentName = $user ? $user->display_name : '';
        $studentEmail = $user ? $user->user_email : '';
        $studentMobile = get_user_meta($userId, 'cnm_mobile_number', true) ?: '';
        $studentNickname = get_user_meta($userId, 'cnm_nickname', true) ?: '';
        $studentPrefs = function_exists('cnm_get_student_preferences') ? cnm_get_student_preferences($userId) : [];
        $savedDreamCol = (string) get_user_meta($userId, 'cnm_dream_college', true);
        if ($savedDreamCol !== '') {
            $studentPrefs['dream_college'] = $savedDreamCol;
        }
        $savedDailyHrs = get_user_meta($userId, 'cnm_daily_study_hours', true);
        if (is_numeric($savedDailyHrs)) {
            $studentPrefs['daily_study_hours'] = (int) $savedDailyHrs;
        }
        $savedMvdHrs = get_user_meta($userId, 'cnm_mvd_hours', true);
        if (is_numeric($savedMvdHrs)) {
            $studentPrefs['mvd_hours'] = (float) $savedMvdHrs;
        }
        $savedPeakWin = (string) get_user_meta($userId, 'cnm_peak_energy_window', true);
        if ($savedPeakWin !== '') {
            $studentPrefs['peak_energy_window'] = $savedPeakWin;
        }
        $accountData = function_exists('cnm_get_student_account_view_data') ? cnm_get_student_account_view_data($userId) : [];
        $enrolledPrograms = $accountData['programs'] ?? [];
        $trialStatus = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status($userId) : [];

        echo $this->view->render('auth/onboarding', [
            'title'             => 'Complete Onboarding — CNM Student Portal',
            'studentName'       => $studentName,
            'studentEmail'      => $studentEmail,
            'studentMobile'     => $studentMobile,
            'studentNickname'   => $studentNickname,
            'studentPrefs'      => $studentPrefs,
            'enrolledPrograms'  => $enrolledPrograms,
            'trialStatus'       => $trialStatus,
            'selectedExam'      => !empty($existingExam) ? $existingExam : 'JEE',
            'selectedClass'     => !empty($existingClass) ? $existingClass : '12',
            'selectedYear'      => $existingYear,
            'selectedRank'      => $existingRank,
            'isAdmissionLocked' => $isAdmissionLocked,
            'isReviewMode'      => $isReviewMode,
            'error'             => $error,
            'app_css_url'       => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url'        => $this->assets->getScriptUrl('js/app.js'),
            'version'           => cnm_config('app.version', '1.0.0'),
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
