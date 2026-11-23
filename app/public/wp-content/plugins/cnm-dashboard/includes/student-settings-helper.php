<?php
declare(strict_types=1);

/**
 * includes/student-settings-helper.php
 *
 * Core helper functions for Student Dashboard Settings Hub & End-to-End Preferences:
 * - cnm_get_default_student_preferences()
 * - cnm_get_student_preferences(int $targetStudentId = 0)
 * - cnm_get_student_html_attrs(int $targetStudentId = 0)
 * - cnm_get_student_prefs_client_payload(int $targetStudentId = 0)
 * - cnm_get_student_settings_view_data(int $targetStudentId = 0)
 *
 * Security & Academic Invariants:
 * - ZERO database writes on GET requests.
 * - Strict observer isolation (observers force 'en' and default read-only appearance).
 * - Single-owner boundaries: all persistence is strictly wp_usermeta ONLY.
 * - ZERO writes to wp_cnm_universal_tool_states.
 */

if (!function_exists('cnm_get_default_student_preferences')) {
    /**
     * Return canonical default student preferences array.
     *
     * @return array
     */
    function cnm_get_default_student_preferences(): array {
        return [
            'appearance' => [
                'theme'           => 'dark',            // 'dark'|'light'
                'lang'            => 'en',              // 'en'|'hi'
                'font_scale'      => 'md',              // 'md'|'lg'|'xl'
                'density'         => 'comfortable',     // 'comfortable'|'compact'
                'sidebar_default' => 'expanded',        // 'expanded'|'collapsed'
                'start_view'      => 'today',           // 'today'|'daily_missions'|'reconnect'|'reinforce'
                'reduced_motion'  => false,
            ],
            'study_rhythm' => [
                'vibe_mode'             => 'flow',      // 'beast'|'flow'|'mvd'
                'default_focus_minutes' => 50,          // 25|50|90
                'missions_focus_view'   => 'single',    // 'single'|'list'
                'batch_cap'             => 5,           // 3|5|0
            ],
            'tools' => [
                'playback_speed'          => 1.0,       // 0.75|1.0|1.25|1.5|1.75|2.0
                'auto_captions'           => false,
                'cinema_dimmer'           => false,
                'calm_timers'             => false,
                'rise_pre_exam_breathing' => true,
                'sound_chimes'            => true,
                'focus_soundscape'        => 'off',     // 'off'|'brown'|'rain'|'hum'
                'focus_volume'            => 50,        // 0..100
            ],
            'notifications' => [
                'inapp_weekly_review'  => true,
                'inapp_due_recall'     => true,
                'inapp_live_banner'    => true,
                'email_digests'        => true,
                'email_live_reminders' => true,
                'email_doubt_replies'  => true,
                'sponsor_alerts'       => true,
            ],
        ];
    }
}

if (!function_exists('cnm_get_student_preferences')) {
    /**
     * Get validated student preferences array with defensive fallbacks and legacy user meta sync.
     * Guaranteed ZERO database writes on GET.
     *
     * @param int $targetStudentId
     * @return array
     */
    function cnm_get_student_preferences(int $targetStudentId = 0): array {
        if ($targetStudentId <= 0 && function_exists('get_current_user_id')) {
            $targetStudentId = get_current_user_id();
        }

        $defaults = cnm_get_default_student_preferences();

        // Admin console request: force default appearance / language
        if (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request()) {
            return $defaults;
        }

        if ($targetStudentId <= 0) {
            return $defaults;
        }

        // Observer mode: force 'en' language and prevent private leakage
        $isObserver = function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($targetStudentId);

        // Fetch stored preferences from wp_usermeta
        $stored = get_user_meta($targetStudentId, 'cnm_student_preferences', true);
        if (!is_array($stored)) {
            $stored = [];
        }

        // Merge appearance
        $app = $stored['appearance'] ?? [];
        $appearance = [
            'theme'           => in_array($app['theme'] ?? '', ['dark', 'light'], true) ? $app['theme'] : $defaults['appearance']['theme'],
            'lang'            => in_array($app['lang'] ?? '', ['en', 'hi'], true) ? $app['lang'] : (function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($targetStudentId) : $defaults['appearance']['lang']),
            'font_scale'      => in_array($app['font_scale'] ?? '', ['md', 'lg', 'xl'], true) ? $app['font_scale'] : $defaults['appearance']['font_scale'],
            'density'         => in_array($app['density'] ?? '', ['comfortable', 'compact'], true) ? $app['density'] : $defaults['appearance']['density'],
            'sidebar_default' => in_array($app['sidebar_default'] ?? '', ['expanded', 'collapsed'], true) ? $app['sidebar_default'] : $defaults['appearance']['sidebar_default'],
            'start_view'      => in_array($app['start_view'] ?? '', ['today', 'daily_missions', 'reconnect', 'reinforce'], true) ? $app['start_view'] : $defaults['appearance']['start_view'],
            'reduced_motion'  => !empty($app['reduced_motion']),
        ];

        if ($isObserver) {
            $appearance['lang'] = 'en';
        }

        // Merge study_rhythm
        $sr = $stored['study_rhythm'] ?? [];
        $legacyVibe = get_user_meta($targetStudentId, 'cnm_daily_vibe_mode', true);
        $vibe = in_array($sr['vibe_mode'] ?? '', ['beast', 'flow', 'mvd'], true) ? $sr['vibe_mode'] : (in_array($legacyVibe, ['beast', 'flow', 'mvd'], true) ? $legacyVibe : $defaults['study_rhythm']['vibe_mode']);

        $focusMins = isset($sr['default_focus_minutes']) && in_array((int)$sr['default_focus_minutes'], [25, 50, 90], true)
            ? (int)$sr['default_focus_minutes']
            : $defaults['study_rhythm']['default_focus_minutes'];

        $missionsView = in_array($sr['missions_focus_view'] ?? '', ['single', 'list'], true)
            ? $sr['missions_focus_view']
            : $defaults['study_rhythm']['missions_focus_view'];

        $batchCap = isset($sr['batch_cap']) && in_array((int)$sr['batch_cap'], [3, 5, 0], true)
            ? (int)$sr['batch_cap']
            : $defaults['study_rhythm']['batch_cap'];

        $studyRhythm = [
            'vibe_mode'             => $vibe,
            'default_focus_minutes' => $focusMins,
            'missions_focus_view'   => $missionsView,
            'batch_cap'             => $batchCap,
        ];

        // Merge tools
        $tl = $stored['tools'] ?? [];
        $allowedSpeeds = [0.75, 1.0, 1.25, 1.5, 1.75, 2.0];
        $legacySpeed = get_user_meta($targetStudentId, 'cnm_reconnect_playback_speed', true);
        $speed = isset($tl['playback_speed']) && in_array((float)$tl['playback_speed'], $allowedSpeeds, true)
            ? (float)$tl['playback_speed']
            : (is_numeric($legacySpeed) && in_array((float)$legacySpeed, $allowedSpeeds, true) ? (float)$legacySpeed : $defaults['tools']['playback_speed']);

        $allowedSoundscapes = ['off', 'brown', 'rain', 'hum'];
        $soundscape = in_array($tl['focus_soundscape'] ?? '', $allowedSoundscapes, true)
            ? $tl['focus_soundscape']
            : $defaults['tools']['focus_soundscape'];

        $volume = isset($tl['focus_volume']) && is_numeric($tl['focus_volume'])
            ? max(0, min(100, (int)$tl['focus_volume']))
            : $defaults['tools']['focus_volume'];

        $tools = [
            'playback_speed'          => $speed,
            'auto_captions'           => array_key_exists('auto_captions', $tl) ? !empty($tl['auto_captions']) : $defaults['tools']['auto_captions'],
            'cinema_dimmer'           => array_key_exists('cinema_dimmer', $tl) ? !empty($tl['cinema_dimmer']) : $defaults['tools']['cinema_dimmer'],
            'calm_timers'             => array_key_exists('calm_timers', $tl) ? !empty($tl['calm_timers']) : $defaults['tools']['calm_timers'],
            'rise_pre_exam_breathing' => array_key_exists('rise_pre_exam_breathing', $tl) ? !empty($tl['rise_pre_exam_breathing']) : $defaults['tools']['rise_pre_exam_breathing'],
            'sound_chimes'            => array_key_exists('sound_chimes', $tl) ? !empty($tl['sound_chimes']) : $defaults['tools']['sound_chimes'],
            'focus_soundscape'        => $soundscape,
            'focus_volume'            => $volume,
        ];

        // Merge notifications
        $nt = $stored['notifications'] ?? [];
        $notifications = [
            'inapp_weekly_review'  => array_key_exists('inapp_weekly_review', $nt) ? !empty($nt['inapp_weekly_review']) : $defaults['notifications']['inapp_weekly_review'],
            'inapp_due_recall'     => array_key_exists('inapp_due_recall', $nt) ? !empty($nt['inapp_due_recall']) : $defaults['notifications']['inapp_due_recall'],
            'inapp_live_banner'    => array_key_exists('inapp_live_banner', $nt) ? !empty($nt['inapp_live_banner']) : $defaults['notifications']['inapp_live_banner'],
            'email_digests'        => array_key_exists('email_digests', $nt) ? !empty($nt['email_digests']) : (get_user_meta($targetStudentId, 'cnm_settings_email_digests', true) !== '' ? !empty(get_user_meta($targetStudentId, 'cnm_settings_email_digests', true)) : $defaults['notifications']['email_digests']),
            'email_live_reminders' => array_key_exists('email_live_reminders', $nt) ? !empty($nt['email_live_reminders']) : $defaults['notifications']['email_live_reminders'],
            'email_doubt_replies'  => array_key_exists('email_doubt_replies', $nt) ? !empty($nt['email_doubt_replies']) : $defaults['notifications']['email_doubt_replies'],
            'sponsor_alerts'       => array_key_exists('sponsor_alerts', $nt) ? !empty($nt['sponsor_alerts']) : (get_user_meta($targetStudentId, 'cnm_settings_sponsor_alerts', true) !== '' ? !empty(get_user_meta($targetStudentId, 'cnm_settings_sponsor_alerts', true)) : $defaults['notifications']['sponsor_alerts']),
        ];

        return [
            'appearance'    => $appearance,
            'study_rhythm'  => $studyRhythm,
            'tools'         => $tools,
            'notifications' => $notifications,
        ];
    }
}

if (!function_exists('cnm_get_student_html_attrs')) {
    /**
     * Output escaped root <html> attributes for student preferences:
     * lang="..." data-cnm-lang="..." data-cnm-theme="..." data-cnm-font-scale="..." data-cnm-density="..." data-cnm-motion="..."
     * Always forces 'en', 'dark', 'md', 'comfortable', 'full' on /admin/* console.
     *
     * @param int $targetStudentId
     * @return string
     */
    function cnm_get_student_html_attrs(int $targetStudentId = 0): string {
        if (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request()) {
            return 'lang="en" data-cnm-lang="en" data-cnm-theme="dark" data-cnm-font-scale="md" data-cnm-density="comfortable" data-cnm-motion="full"';
        }

        $prefs = cnm_get_student_preferences($targetStudentId);
        $app = $prefs['appearance'] ?? [];

        $lang = esc_attr($app['lang'] ?? 'en');
        $theme = esc_attr($app['theme'] ?? 'dark');
        $fontScale = esc_attr($app['font_scale'] ?? 'md');
        $density = esc_attr($app['density'] ?? 'comfortable');
        $motion = !empty($app['reduced_motion']) ? 'reduced' : 'full';

        return sprintf(
            'lang="%s" data-cnm-lang="%s" data-cnm-theme="%s" data-cnm-font-scale="%s" data-cnm-density="%s" data-cnm-motion="%s"',
            $lang,
            $lang,
            $theme,
            $fontScale,
            $density,
            $motion
        );
    }
}

if (!function_exists('cnm_get_student_prefs_client_payload')) {
    /**
     * Get JSON client configuration payload for CNM_STUDENT_PREFS.
     *
     * @param int $targetStudentId
     * @return array
     */
    function cnm_get_student_prefs_client_payload(int $targetStudentId = 0): array {
        if ($targetStudentId <= 0 && function_exists('get_current_user_id')) {
            $targetStudentId = get_current_user_id();
        }

        $isReadOnly = function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($targetStudentId);

        return [
            'prefs'      => cnm_get_student_preferences($targetStudentId),
            'restBase'   => function_exists('rest_url') ? esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')) : '/wp-json/cnm-dashboard/v1/student/settings',
            'nonce'      => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
            'isReadOnly' => $isReadOnly,
            'studentId'  => $targetStudentId,
        ];
    }
}

if (!function_exists('cnm_get_student_settings_view_data')) {
    /**
     * Gather comprehensive view data for the 6-tab Student Settings Hub.
     * Guaranteed ZERO database writes on GET.
     *
     * @param int $targetStudentId
     * @return array
     */
    function cnm_get_student_settings_view_data(int $targetStudentId = 0): array {
        if ($targetStudentId <= 0 && function_exists('get_current_user_id')) {
            $targetStudentId = get_current_user_id();
        }

        $user = function_exists('get_userdata') && $targetStudentId > 0 ? get_userdata($targetStudentId) : null;
        $displayName = $user ? (string)$user->display_name : '';
        $isReadOnly = function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($targetStudentId);
        $userEmail = $isReadOnly ? '' : ($user ? (string)$user->user_email : '');

        // Admission verification data (Strictly locked from student mutation)
        $metaTargetExam = (string) get_user_meta($targetStudentId, 'cnm_target_exam', true);
        $metaTargetYear = (string) get_user_meta($targetStudentId, 'cnm_target_year', true);
        $metaClass      = (string) (get_user_meta($targetStudentId, 'cnm_academic_class', true) ?: get_user_meta($targetStudentId, 'cnm_class', true));

        // Read Pulse dream target for goal defaults
        $pulseTarget = [];
        if (class_exists('\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService')) {
            try {
                $pulse = new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
                $pulseTarget = $pulse->getDreamTarget($targetStudentId);
            } catch (\Throwable $e) {
                $pulseTarget = [];
            }
        }

        $targetExam = !empty($metaTargetExam) ? $metaTargetExam : ($pulseTarget['exam_type'] ?? 'JEE');
        $targetYear = !empty($metaTargetYear) ? (int)$metaTargetYear : (int)($pulseTarget['target_year'] ?? 2027);
        $academicClass = !empty($metaClass) ? $metaClass : 'Class 11';

        $isNeet = (stripos($targetExam, 'NEET') !== false);
        $dreamCollege = $pulseTarget['dream_college'] ?? ($isNeet ? 'AIIMS New Delhi (MBBS)' : 'IIT Bombay (CSE)');
        $targetAir = isset($pulseTarget['target_air']) ? (int)$pulseTarget['target_air'] : 500;
        $timezone = (string) (get_user_meta($targetStudentId, 'cnm_timezone', true) ?: 'Asia/Kolkata');

        // Weekly Availability (Mon-Sun hours)
        $dailyHours = [
            'mon' => 4.0,
            'tue' => 4.0,
            'wed' => 4.0,
            'thu' => 4.0,
            'fri' => 4.0,
            'sat' => 6.0,
            'sun' => 6.0,
        ];
        $savedDailyHours = get_user_meta($targetStudentId, 'cnm_weekly_availability_daily', true);
        if (is_array($savedDailyHours)) {
            foreach ($dailyHours as $day => $defVal) {
                if (isset($savedDailyHours[$day]) && is_numeric($savedDailyHours[$day])) {
                    $dailyHours[$day] = max(0.0, min(16.0, (float)$savedDailyHours[$day]));
                }
            }
        }
        $weeklyTotal = array_sum($dailyHours);

        // MVD Floor Hours
        $mvdHours = (float) (get_user_meta($targetStudentId, 'cnm_mvd_hours', true) ?: 2.0);
        $heroHours = (float) (get_user_meta($targetStudentId, 'cnm_hero_hours', true) ?: 6.0);

        // Mentor Shares: strictly [] for observers to prevent private REWIRE share leakage
        $mentorShares = [];
        $currentUserId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        if (!$isReadOnly && $targetStudentId > 0 && $currentUserId === $targetStudentId) {
            if (class_exists('\\CNM\\Dashboard\\Services\\Rewire\\RewireContractsService')) {
                try {
                    $contractsService = new \CNM\Dashboard\Services\Rewire\RewireContractsService();
                    $sharesData = $contractsService->listMentorShares($currentUserId, $targetStudentId);
                    $rawShares = $sharesData['shares'] ?? [];
                    foreach ($rawShares as $sh) {
                        $uid = (string)($sh['snapshot_uid'] ?? $sh['id'] ?? $sh['share_id'] ?? '');
                        if ($uid !== '') {
                            $mentorShares[] = [
                                'id'           => $uid,
                                'share_id'     => $uid,
                                'snapshot_uid' => $uid,
                                'title'        => (string)($sh['title'] ?? 'Shared Study Snapshot'),
                                'shared_at'    => (string)($sh['shared_at'] ?? 'Active share'),
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    $mentorShares = [];
                }
            }
        }

        // Active Sessions Count
        $activeSessionsCount = 1;
        if (class_exists('WP_Session_Tokens') && $targetStudentId > 0) {
            try {
                $manager = \WP_Session_Tokens::get_instance($targetStudentId);
                $sessions = $manager->get_all();
                $activeSessionsCount = max(1, count($sessions));
            } catch (\Throwable $e) {
                $activeSessionsCount = 1;
            }
        }

        return [
            'student_id'          => $targetStudentId,
            'is_read_only'        => $isReadOnly,
            'display_name'        => $displayName,
            'user_email'          => $userEmail,
            'admission'           => [
                'target_exam'    => $targetExam,
                'target_year'    => $targetYear,
                'academic_class' => $academicClass,
                'locked'         => true,
            ],
            'goal'                => [
                'dream_college' => $dreamCollege,
                'target_air'    => $targetAir,
                'timezone'      => $timezone,
            ],
            'prefs'               => cnm_get_student_preferences($targetStudentId),
            'weekly_availability' => [
                'daily_hours'  => $dailyHours,
                'weekly_total' => $weeklyTotal,
            ],
            'mvd_floor'           => [
                'mvd_hours'  => $mvdHours,
                'hero_hours' => $heroHours,
            ],
            'mentor_shares'       => $mentorShares,
            'active_sessions_count' => $activeSessionsCount,
        ];
    }
}
