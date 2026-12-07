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
                'dashboard_mode'  => 'simple',          // 'simple'|'gamified'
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
                'music_enabled'           => false,
                'music_track'             => 'auto',    // 'auto'|'lofi'|'synthwave'|'kinetic'|'ambient'|'gamma40'|'alpha10'|'rain'|'forest'|'brown'
                'music_auto_match'        => true,
                'music_auto_duck'         => true,
                'sfx_enabled'             => true,
            ],
            'privacy' => [
                'leaderboard_mode'     => 'callsign',   // 'callsign'|'anonymous'|'hidden'
                'exam_month_auto_calm' => true,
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
        $rawDashMode = in_array($app['dashboard_mode'] ?? '', ['simple', 'gamified'], true)
            ? (string) $app['dashboard_mode']
            : $defaults['appearance']['dashboard_mode'];
        $canGamified = function_exists('cnm_can_use_gamified_mode') ? cnm_can_use_gamified_mode($targetStudentId) : true;
        $effectiveDashMode = ($rawDashMode === 'gamified' && $canGamified && !$isObserver) ? 'gamified' : 'simple';

        $appearance = [
            'theme'           => in_array($app['theme'] ?? '', ['dark', 'light'], true) ? $app['theme'] : $defaults['appearance']['theme'],
            'lang'            => in_array($app['lang'] ?? '', ['en', 'hi'], true) ? $app['lang'] : (function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($targetStudentId) : $defaults['appearance']['lang']),
            'font_scale'      => in_array($app['font_scale'] ?? '', ['md', 'lg', 'xl'], true) ? $app['font_scale'] : $defaults['appearance']['font_scale'],
            'density'         => in_array($app['density'] ?? '', ['comfortable', 'compact'], true) ? $app['density'] : $defaults['appearance']['density'],
            'sidebar_default' => in_array($app['sidebar_default'] ?? '', ['expanded', 'collapsed'], true) ? $app['sidebar_default'] : $defaults['appearance']['sidebar_default'],
            'start_view'      => in_array($app['start_view'] ?? '', ['today', 'daily_missions', 'reconnect', 'reinforce'], true) ? $app['start_view'] : $defaults['appearance']['start_view'],
            'reduced_motion'  => !empty($app['reduced_motion']),
            'dashboard_mode'  => $effectiveDashMode,
        ];

        if ($isObserver) {
            $appearance['lang'] = 'en';
            $appearance['dashboard_mode'] = 'simple';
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

        $allowedMusicTracks = ['auto', 'lofi', 'synthwave', 'kinetic', 'ambient', 'gamma40', 'alpha10', 'rain', 'forest', 'brown'];
        $musicTrack = in_array($tl['music_track'] ?? '', $allowedMusicTracks, true)
            ? (string) $tl['music_track']
            : $defaults['tools']['music_track'];

        $tools = [
            'playback_speed'          => $speed,
            'auto_captions'           => array_key_exists('auto_captions', $tl) ? !empty($tl['auto_captions']) : $defaults['tools']['auto_captions'],
            'cinema_dimmer'           => array_key_exists('cinema_dimmer', $tl) ? !empty($tl['cinema_dimmer']) : $defaults['tools']['cinema_dimmer'],
            'calm_timers'             => array_key_exists('calm_timers', $tl) ? !empty($tl['calm_timers']) : $defaults['tools']['calm_timers'],
            'rise_pre_exam_breathing' => array_key_exists('rise_pre_exam_breathing', $tl) ? !empty($tl['rise_pre_exam_breathing']) : $defaults['tools']['rise_pre_exam_breathing'],
            'sound_chimes'            => array_key_exists('sound_chimes', $tl) ? !empty($tl['sound_chimes']) : $defaults['tools']['sound_chimes'],
            'focus_soundscape'        => $soundscape,
            'focus_volume'            => $volume,
            'music_enabled'           => array_key_exists('music_enabled', $tl) ? !empty($tl['music_enabled']) : $defaults['tools']['music_enabled'],
            'music_track'             => $musicTrack,
            'music_auto_match'        => array_key_exists('music_auto_match', $tl) ? !empty($tl['music_auto_match']) : $defaults['tools']['music_auto_match'],
            'music_auto_duck'         => array_key_exists('music_auto_duck', $tl) ? !empty($tl['music_auto_duck']) : $defaults['tools']['music_auto_duck'],
            'sfx_enabled'             => array_key_exists('sfx_enabled', $tl) ? !empty($tl['sfx_enabled']) : $defaults['tools']['sfx_enabled'],
        ];

        // Merge privacy
        $pv = $stored['privacy'] ?? [];
        $privacy = [
            'leaderboard_mode'     => in_array($pv['leaderboard_mode'] ?? '', ['callsign', 'anonymous', 'hidden'], true)
                ? (string) $pv['leaderboard_mode']
                : $defaults['privacy']['leaderboard_mode'],
            'exam_month_auto_calm' => array_key_exists('exam_month_auto_calm', $pv)
                ? !empty($pv['exam_month_auto_calm'])
                : $defaults['privacy']['exam_month_auto_calm'],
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
            'privacy'       => $privacy,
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
            return 'lang="en" data-cnm-lang="en" data-cnm-theme="dark" data-cnm-font-scale="md" data-cnm-density="comfortable" data-cnm-motion="full" data-cnm-mode="simple"';
        }

        $uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        $isParentRoute = (bool) preg_match('#^/parent(?:/|$|\?)#i', $uriPath);

        $prefs = cnm_get_student_preferences($targetStudentId);
        $app = $prefs['appearance'] ?? [];

        $lang = esc_attr($app['lang'] ?? 'en');
        $theme = esc_attr($app['theme'] ?? 'dark');
        $fontScale = esc_attr($app['font_scale'] ?? 'md');
        $density = esc_attr($app['density'] ?? 'comfortable');
        $motion = !empty($app['reduced_motion']) ? 'reduced' : 'full';
        $mode = $isParentRoute ? 'simple' : esc_attr(($app['dashboard_mode'] ?? 'simple') === 'gamified' ? 'gamified' : 'simple');

        return sprintf(
            'lang="%s" data-cnm-lang="%s" data-cnm-theme="%s" data-cnm-font-scale="%s" data-cnm-density="%s" data-cnm-motion="%s" data-cnm-mode="%s"',
            $lang,
            $lang,
            $theme,
            $fontScale,
            $density,
            $motion,
            $mode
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
            'arena_callsign'      => function_exists('cnm_get_student_arena_callsign') ? cnm_get_student_arena_callsign($targetStudentId) : 'Scholar',
            'arena_crest'         => (string) (get_user_meta($targetStudentId, 'cnm_arena_crest', true) ?: 'nova'),
            'can_use_gamified'    => function_exists('cnm_can_use_gamified_mode') ? cnm_can_use_gamified_mode($targetStudentId) : true,
        ];
    }
}

if (!function_exists('cnm_can_use_gamified_mode')) {
    /**
     * Determine whether a student has persistent access to Gamified Rank Arena Mode (Decision D1 Option A).
     * Active 7-Day Free Trial, any Pro program entitlement, or admin preview unlocks full Gamified Mode.
     * Strictly ZERO DB writes on GET.
     */
    function cnm_can_use_gamified_mode(int $targetStudentId = 0): bool {
        if ($targetStudentId <= 0 && function_exists('get_current_user_id')) {
            $targetStudentId = (int) get_current_user_id();
        }
        if ($targetStudentId <= 0) {
            return false;
        }
        if (function_exists('user_can') && user_can($targetStudentId, 'manage_options')) {
            return true;
        }
        if (function_exists('cnm_get_student_trial_status')) {
            $trial = cnm_get_student_trial_status($targetStudentId);
            $state = (string) ($trial['state'] ?? 'eligible');
            if (in_array($state, ['active', 'pro_full', 'converted'], true)) {
                return true;
            }
        }
        if (function_exists('cnm_app') && class_exists(\CNM\Dashboard\Services\Auth\AuthorizationService::class)) {
            try {
                $authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
                if ($authz) {
                    foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $prog) {
                        if ($authz->hasStudentProductAccess($targetStudentId, $prog)) {
                            return true;
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Fall through safely
            }
        }
        return false;
    }
}

if (!function_exists('cnm_get_student_dashboard_mode')) {
    /**
     * Return active dashboard experience mode: 'simple' or 'gamified'.
     * Guaranteed ZERO DB writes on GET and strict observer/admin/parent isolation.
     */
    function cnm_get_student_dashboard_mode(int $targetStudentId = 0): string {
        if (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request()) {
            return 'simple';
        }
        $uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        if (preg_match('#^/parent(?:/|$|\?)#i', $uriPath)) {
            return 'simple';
        }
        $prefs = cnm_get_student_preferences($targetStudentId);
        return (($prefs['appearance']['dashboard_mode'] ?? 'simple') === 'gamified') ? 'gamified' : 'simple';
    }
}

if (!function_exists('cnm_get_student_arena_callsign')) {
    /**
     * Return student's privacy-safe Arena Callsign without writing to DB on GET.
     */
    function cnm_get_student_arena_callsign(int $targetStudentId = 0): string {
        if ($targetStudentId <= 0 && function_exists('get_current_user_id')) {
            $targetStudentId = (int) get_current_user_id();
        }
        if ($targetStudentId <= 0) {
            return 'Quantum_Scholar';
        }
        $saved = trim((string) get_user_meta($targetStudentId, 'cnm_arena_callsign', true));
        if ($saved !== '') {
            return $saved;
        }
        $prefixes = ['Quantum', 'Photon', 'Apex', 'Vector', 'Nova', 'Sigma', 'Kinetics', 'Orbit', 'Helix', 'Pulse'];
        $prefix = $prefixes[$targetStudentId % count($prefixes)];
        $user = function_exists('get_userdata') ? get_userdata($targetStudentId) : null;
        $rawFirst = $user ? trim((string) explode(' ', trim((string) preg_replace('/\([^)]*\)/', '', (string) $user->display_name)))[0]) : '';
        $cleanFirst = preg_replace('/[^A-Za-z0-9]/', '', $rawFirst);
        if ($cleanFirst !== '' && strlen($cleanFirst) >= 3) {
            return $prefix . '_' . substr($cleanFirst, 0, 10);
        }
        return $prefix . '_' . (100 + ($targetStudentId % 899));
    }
}

if (!function_exists('cnm_lex')) {
    /**
     * Resolve a dual-mode lexicon label for server-side rendering.
     */
    function cnm_lex(string $key, int $targetStudentId = 0, ?string $fallback = null): string {
        $mode = cnm_get_student_dashboard_mode($targetStudentId);
        if (class_exists(\CNM\Dashboard\Services\Experience\DashboardExperienceRegistry::class)) {
            return \CNM\Dashboard\Services\Experience\DashboardExperienceRegistry::text($key, $mode, $fallback);
        }
        return $fallback ?? $key;
    }
}

if (!function_exists('cnm_render_mode_switcher_html')) {
    /**
     * Render the accessible 1-click Simple <-> Gamified Mode Switcher pill.
     * Uses inline SVGs (zero raw OS emojis) and >= 44px touch target height.
     */
    function cnm_render_mode_switcher_html(int $targetStudentId = 0, string $variant = 'header'): string {
        if (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request()) {
            return '';
        }
        $uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        if (preg_match('#^/parent(?:/|$|\?)#i', $uriPath)) {
            return '';
        }

        $mode = cnm_get_student_dashboard_mode($targetStudentId);
        $canGamified = cnm_can_use_gamified_mode($targetStudentId);
        $safeVariant = preg_replace('/[^a-zA-Z0-9_-]/', '', $variant) ?: 'header';
        $switcherId = ($safeVariant === 'header') ? 'cnmModeSwitcher' : ('cnmModeSwitcher_' . $safeVariant);

        $simpleActive = ($mode === 'simple') ? ' is-active' : '';
        $gamifiedActive = ($mode === 'gamified') ? ' is-active' : '';
        $simpleChecked = ($mode === 'simple') ? 'true' : 'false';
        $gamifiedChecked = ($mode === 'gamified') ? 'true' : 'false';

        $simpleSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="8" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="13" y2="14"/></svg>';
        $gamifiedSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>';
        $lockPill = !$canGamified ? '<span class="cnm-mode-switcher__lock">Trial</span>' : '';

        return sprintf(
            '<div class="cnm-mode-switcher cnm-mode-switcher--%s" id="%s" role="radiogroup" aria-label="Dashboard Mode">'
            . '<button type="button" class="cnm-mode-switcher__btn%s" role="radio" data-cnm-mode-btn="simple" aria-checked="%s" title="Simple Study Desk">%s<span class="cnm-mode-switcher__label">Simple</span></button>'
            . '<button type="button" class="cnm-mode-switcher__btn%s" role="radio" data-cnm-mode-btn="gamified" aria-checked="%s" title="Gamified Rank Arena">%s<span class="cnm-mode-switcher__label">Gamified</span>%s</button>'
            . '</div>',
            esc_attr($safeVariant),
            esc_attr($switcherId),
            $simpleActive,
            $simpleChecked,
            $simpleSvg,
            $gamifiedActive,
            $gamifiedChecked,
            $gamifiedSvg,
            $lockPill
        );
    }
}

if (!function_exists('cnm_render_dual_mode_head_assets')) {
    /**
     * Output dual-mode stylesheets and window.CNM_EXPERIENCE_CONFIG once per request.
     */
    function cnm_render_dual_mode_head_assets(int $targetStudentId = 0, string $version = '1.0.0'): string {
        if (defined('CNM_DUAL_MODE_HEAD_RENDERED')) {
            return '';
        }
        define('CNM_DUAL_MODE_HEAD_RENDERED', true);

        if (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request()) {
            return '';
        }
        $uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        if (preg_match('#^/parent(?:/|$|\?)#i', $uriPath)) {
            return '';
        }

        $pluginDir = defined('CNM_DASHBOARD_DIR') ? CNM_DASHBOARD_DIR : (dirname(__DIR__) . '/');
        $pluginMainFile = $pluginDir . 'cnm-dashboard.php';

        $simpleCssDisk = $pluginDir . 'assets/css/cnm-mode-simple.css';
        $gamifiedCssDisk = $pluginDir . 'assets/css/cnm-mode-gamified.css';
        $chartsCssDisk = $pluginDir . 'assets/css/cnm-gamified-charts.css';
        $simpleVer = is_file($simpleCssDisk) ? (string) filemtime($simpleCssDisk) : $version;
        $gamifiedVer = is_file($gamifiedCssDisk) ? (string) filemtime($gamifiedCssDisk) : $version;
        $chartsCssVer = is_file($chartsCssDisk) ? (string) filemtime($chartsCssDisk) : $version;

        $simpleCssUrl = plugins_url('assets/css/cnm-mode-simple.css', $pluginMainFile);
        $gamifiedCssUrl = plugins_url('assets/css/cnm-mode-gamified.css', $pluginMainFile);
        $chartsCssUrl = plugins_url('assets/css/cnm-gamified-charts.css', $pluginMainFile);

        $mode = cnm_get_student_dashboard_mode($targetStudentId);
        $canGamified = cnm_can_use_gamified_mode($targetStudentId);
        $isReadOnly = function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($targetStudentId);

        $expConfig = class_exists(\CNM\Dashboard\Services\Experience\DashboardExperienceRegistry::class)
            ? \CNM\Dashboard\Services\Experience\DashboardExperienceRegistry::buildClientConfig($targetStudentId, $mode, $canGamified, $isReadOnly)
            : ['mode' => $mode, 'canUseGamified' => $canGamified, 'isReadOnly' => $isReadOnly, 'studentId' => $targetStudentId, 'lexicon' => []];

        $out = sprintf(
            '<link rel="stylesheet" href="%s?ver=%s">' . "\n"
            . '<link rel="stylesheet" href="%s?ver=%s">' . "\n",
            esc_url($simpleCssUrl),
            esc_attr($simpleVer),
            esc_url($gamifiedCssUrl),
            esc_attr($gamifiedVer)
        );
        if (is_file($chartsCssDisk)) {
            $out .= sprintf('<link rel="stylesheet" href="%s?ver=%s">' . "\n", esc_url($chartsCssUrl), esc_attr($chartsCssVer));
        }
        $out .= sprintf('<script>window.CNM_EXPERIENCE_CONFIG = %s;</script>' . "\n", wp_json_encode($expConfig));

        return $out;
    }
}

if (!function_exists('cnm_render_dual_mode_footer_assets')) {
    /**
     * Output dual-mode lexicon JS, adaptive audio engine, gamified SVG chart engine, and persistent Gamified Audio Mini-Deck once per request.
     */
    function cnm_render_dual_mode_footer_assets(int $targetStudentId = 0, string $version = '1.0.0'): string {
        if (defined('CNM_DUAL_MODE_FOOTER_RENDERED')) {
            return '';
        }
        define('CNM_DUAL_MODE_FOOTER_RENDERED', true);

        if (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request()) {
            return '';
        }
        $uriPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        if (preg_match('#^/parent(?:/|$|\?)#i', $uriPath)) {
            return '';
        }

        $pluginDir = defined('CNM_DASHBOARD_DIR') ? CNM_DASHBOARD_DIR : (dirname(__DIR__) . '/');
        $pluginMainFile = $pluginDir . 'cnm-dashboard.php';

        $lexJsDisk = $pluginDir . 'assets/js/cnm-mode-lexicon.js';
        $audioJsDisk = $pluginDir . 'assets/js/cnm-audio-engine.js';
        $chartsJsDisk = $pluginDir . 'assets/js/cnm-gamified-charts.js';
        $lexVer = is_file($lexJsDisk) ? (string) filemtime($lexJsDisk) : $version;
        $audioVer = is_file($audioJsDisk) ? (string) filemtime($audioJsDisk) : $version;
        $chartsJsVer = is_file($chartsJsDisk) ? (string) filemtime($chartsJsDisk) : $version;

        $lexJsUrl = plugins_url('assets/js/cnm-mode-lexicon.js', $pluginMainFile);
        $audioJsUrl = plugins_url('assets/js/cnm-audio-engine.js', $pluginMainFile);
        $chartsJsUrl = plugins_url('assets/js/cnm-gamified-charts.js', $pluginMainFile);

        $out = '';
        $deckPartial = $pluginDir . 'templates/components/audio-mini-deck.php';
        if (is_file($deckPartial)) {
            ob_start();
            $studentId = $targetStudentId;
            include $deckPartial;
            $out .= (string) ob_get_clean();
        }

        $out .= sprintf('<script src="%s?ver=%s" defer></script>' . "\n", esc_url($lexJsUrl), esc_attr($lexVer));
        if (is_file($audioJsDisk)) {
            $out .= sprintf('<script src="%s?ver=%s" defer></script>' . "\n", esc_url($audioJsUrl), esc_attr($audioVer));
        }
        if (is_file($chartsJsDisk)) {
            $out .= sprintf('<script src="%s?ver=%s" defer></script>' . "\n", esc_url($chartsJsUrl), esc_attr($chartsJsVer));
        }

        return $out;
    }
}
