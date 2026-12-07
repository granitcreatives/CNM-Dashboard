<?php
declare(strict_types=1);

/**
 * CNM Student Account & Profile Helper
 *
 * Provides data aggregation, entitlement checks, observer PII redaction,
 * and header dropdown rendering for the Student Profile & Account Hub.
 * Strictly ZERO database writes on GET.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('cnm_get_student_account_view_data')) {
    /**
     * Gather comprehensive view data for the Student Profile & Account Hub.
     * Strictly ZERO database writes on GET.
     *
     * @param int $studentId
     * @return array
     */
    function cnm_get_student_account_view_data(int $studentId = 0): array {
        global $wpdb;

        if ($studentId <= 0 && function_exists('get_current_user_id')) {
            $studentId = get_current_user_id();
        }

        $currentUserId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        $isAdmin = function_exists('current_user_can') && current_user_can('manage_options');
        $isReadOnly = (!$isAdmin && $currentUserId !== $studentId) || (function_exists('cnm_is_lang_observer_mode') && cnm_is_lang_observer_mode($studentId));

        $user = ($studentId > 0 && function_exists('get_userdata')) ? get_userdata($studentId) : null;
        $displayName = $user ? (string) $user->display_name : '';
        $userEmail = $user ? (string) $user->user_email : '';
        $userRegistered = $user ? (string) $user->user_registered : '';

        // Clean parentheticals like "(All 5 Programs)" for initials and badge
        $cleanName = trim((string) preg_replace('/\s*\([^)]*\)/', '', $displayName));
        if ($cleanName === '') {
            $cleanName = $displayName !== '' ? $displayName : 'Student';
        }

        $parts = preg_split('/\s+/', $cleanName);
        $initials = '';
        if (!empty($parts[0])) {
            $initials .= mb_strtoupper(mb_substr($parts[0], 0, 1));
            if (isset($parts[1]) && !empty($parts[1])) {
                $initials .= mb_strtoupper(mb_substr($parts[1], 0, 1));
            }
        }
        if ($initials === '') {
            $initials = 'ST';
        }

        // Roll Number: query cnm_identities safely without writing
        $rollNumber = sprintf('CNM-STD-%04d', $studentId);
        try {
            $identTable = $wpdb->prefix . 'cnm_identities';
            $tableExists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $identTable));
            if ($tableExists) {
                $identRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$identTable} WHERE wp_user_id = %d OR email = %s LIMIT 1",
                    $studentId,
                    $userEmail
                ), ARRAY_A);
                if ($identRow && !empty($identRow['unified_id'])) {
                    $rollNumber = (string) $identRow['unified_id'];
                } elseif ($identRow && !empty($identRow['roll_number'])) {
                    $rollNumber = (string) $identRow['roll_number'];
                } elseif ($identRow && !empty($identRow['student_id'])) {
                    $rollNumber = (string) $identRow['student_id'];
                }
            }
        } catch (\Throwable $e) {
            // fallback preserved
        }

        // Profile meta
        $nickname = (string) (get_user_meta($studentId, 'cnm_nickname', true) ?: get_user_meta($studentId, 'nickname', true) ?: '');
        $rawAvatarTheme = (string) get_user_meta($studentId, 'cnm_avatar_theme', true);
        $avatarTheme = in_array($rawAvatarTheme, ['gold', 'cyan', 'emerald', 'violet', 'rose'], true) ? $rawAvatarTheme : 'gold';
        $bioMotto = (string) get_user_meta($studentId, 'cnm_bio_motto', true);
        $cityState = (string) get_user_meta($studentId, 'cnm_city_state', true);
        $mobile = (string) get_user_meta($studentId, 'cnm_mobile_number', true);
        $firstLoginAt = (string) get_user_meta($studentId, 'cnm_first_login_at', true);
        $lastLogin = (string) get_user_meta($studentId, 'cnm_last_login', true);
        $onboardingCompleted = (bool) get_user_meta($studentId, 'cnm_onboarding_completed', true);
        $onboardingCompletedAt = (string) get_user_meta($studentId, 'cnm_onboarding_completed_at', true);

        // Admission verification data (Strictly locked from student mutation)
        $metaTargetExam = (string) get_user_meta($studentId, 'cnm_target_exam', true);
        $metaTargetYear = (string) get_user_meta($studentId, 'cnm_target_year', true);
        $metaClass = (string) (get_user_meta($studentId, 'cnm_academic_class', true) ?: get_user_meta($studentId, 'cnm_class', true));

        $targetExam = !empty($metaTargetExam) ? $metaTargetExam : 'JEE';
        $targetYear = !empty($metaTargetYear) ? (int) $metaTargetYear : ((int) date('Y') + 1);
        $academicClass = !empty($metaClass) ? $metaClass : 'Class 12';

        // Dream Target
        $dreamCollege = (string) (get_user_meta($studentId, 'cnm_dream_college', true) ?: '');
        $targetAir = get_user_meta($studentId, 'cnm_target_air', true);
        $targetAir = is_numeric($targetAir) ? (int) $targetAir : 500;
        if ($dreamCollege === '') {
            $isNeet = (stripos($targetExam, 'NEET') !== false);
            $dreamCollege = $isNeet ? 'AIIMS New Delhi (MBBS)' : 'IIT Bombay (CSE)';
        }

        // Entitlements: 5R Programs
        $programDefs = [
            'reconnect' => [
                'code'      => 'reconnect',
                'name'      => 'RECONNECT',
                'subtitle'  => 'Learn',
                'url'       => site_url('/dashboard/courses'),
            ],
            'reinforce' => [
                'code'      => 'reinforce',
                'name'      => 'REINFORCE',
                'subtitle'  => 'Practice',
                'url'       => site_url('/dashboard/reinforce'),
            ],
            'refocus'   => [
                'code'      => 'refocus',
                'name'      => 'REFOCUS',
                'subtitle'  => 'Strategy',
                'url'       => site_url('/dashboard/refocus'),
            ],
            'rewire'    => [
                'code'      => 'rewire',
                'name'      => 'REWIRE',
                'subtitle'  => 'Mindset',
                'url'       => site_url('/dashboard/rewire'),
            ],
            'rise'      => [
                'code'      => 'rise',
                'name'      => 'RISE',
                'subtitle'  => 'Exam Testing',
                'url'       => site_url('/dashboard/rise'),
            ],
        ];

        $rawEntitlements = [];
        try {
            $entTable = $wpdb->prefix . 'cnm_entitlements';
            $entExists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $entTable));
            if ($entExists) {
                $rawEntitlements = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM {$entTable} WHERE student_id = %d ORDER BY id ASC",
                    $studentId
                ), ARRAY_A) ?: [];
            }
        } catch (\Throwable $e) {
            $rawEntitlements = [];
        }

        $entByProduct = [];
        $hasFullCnm = false;
        foreach ($rawEntitlements as $row) {
            $pCode = strtolower((string) ($row['product_code'] ?? ''));
            if ($pCode === 'full_cnm' || $pCode === 'all' || $pCode === 'cnm_all') {
                $hasFullCnm = true;
            }
            $entByProduct[$pCode] = $row;
        }

        $authService = null;
        if (class_exists('\\CNM\\Dashboard\\Services\\Auth\\AuthorizationService')) {
            try {
                $authService = new \CNM\Dashboard\Services\Auth\AuthorizationService();
            } catch (\Throwable $e) {
                $authService = null;
            }
        }

        $nowTs = current_time('timestamp');
        $programs = [];
        foreach ($programDefs as $code => $def) {
            $isActive = false;
            if ($authService && method_exists($authService, 'hasStudentProductAccess')) {
                try {
                    $isActive = (bool) $authService->hasStudentProductAccess($studentId, $code);
                } catch (\Throwable $e) {
                    $isActive = false;
                }
            }

            $matchingRow = $entByProduct[$code] ?? null;
            if (!$isActive && $matchingRow) {
                $st = (string) ($matchingRow['status'] ?? '');
                $isActive = ($st === 'active' || $st === 'lifetime');
            }
            if (!$isActive && $hasFullCnm) {
                $isActive = true;
            }

            $startsAt = $matchingRow['starts_at'] ?? null;
            $expiresAt = $matchingRow['expires_at'] ?? null;
            $isUnlimited = empty($expiresAt) || $expiresAt === '0000-00-00 00:00:00';
            $daysRemaining = null;
            $status = $isActive ? 'active' : 'not_enrolled';

            if ($matchingRow && !empty($matchingRow['expires_at']) && !$isUnlimited) {
                $expTs = strtotime((string) $matchingRow['expires_at']);
                if ($expTs > 0) {
                    $diffSec = $expTs - $nowTs;
                    $daysRemaining = max(0, (int) ceil($diffSec / 86400));
                    if ($diffSec < 0) {
                        $status = 'expired';
                        $isActive = false;
                    }
                }
            }

            $sourceLabel = '';
            if ($isActive) {
                if ($hasFullCnm) {
                    $sourceLabel = 'Full 5R Access';
                } elseif (!empty($matchingRow['source_order_id'])) {
                    $sourceLabel = 'Order Purchase';
                } else {
                    $sourceLabel = 'Admission Grant';
                }
            }

            $programs[] = [
                'code'           => $code,
                'name'           => $def['name'],
                'subtitle'       => $def['subtitle'],
                'url'            => $def['url'],
                'is_active'      => $isActive,
                'status'         => $status,
                'is_unlimited'   => $isUnlimited,
                'starts_at'      => $startsAt,
                'expires_at'     => $expiresAt,
                'days_remaining' => $daysRemaining,
                'source_label'   => $sourceLabel,
            ];
        }

        // Orders: safely query cnm_orders / cnm_commerce_orders if table exists
        $orders = [];
        try {
            $ordersTable = $wpdb->prefix . 'cnm_orders';
            $ordersTableExists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $ordersTable));
            if (!$ordersTableExists) {
                $ordersTable = $wpdb->prefix . 'cnm_commerce_orders';
                $ordersTableExists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $ordersTable));
            }
            if ($ordersTableExists) {
                $cols = $wpdb->get_col("SHOW COLUMNS FROM {$ordersTable}");
                $hasStudentId = in_array('student_id', $cols, true);
                $hasUserId = in_array('user_id', $cols, true);

                $whereCol = $hasStudentId ? 'student_id' : ($hasUserId ? 'user_id' : '');
                if ($whereCol !== '') {
                    $rawOrders = $wpdb->get_results($wpdb->prepare(
                        "SELECT * FROM {$ordersTable} WHERE {$whereCol} = %d ORDER BY id DESC LIMIT 20",
                        $studentId
                    ), ARRAY_A) ?: [];

                    foreach ($rawOrders as $ord) {
                        $ordNo = (string) ($ord['order_number'] ?? $ord['id'] ?? '');
                        $progSummary = (string) ($ord['product_code'] ?? $ord['program_summary'] ?? $ord['programs_json'] ?? $ord['item_name'] ?? 'CNM Enrollment');
                        $rawAmt = isset($ord['amount']) ? (float)$ord['amount'] : (isset($ord['total']) ? (float)$ord['total'] : 0.0);
                        // Convert paise to rupees when stored as integer amount >= 1000
                        $amountRupees = ($rawAmt >= 1000 && !isset($ord['total'])) ? ($rawAmt / 100) : $rawAmt;
                        $currency = (string) ($ord['currency'] ?? 'INR');
                        $amtFormatted = ($currency === 'INR' ? '₹' : $currency . ' ') . number_format($amountRupees, 2);
                        $st = (string) ($ord['payment_status'] ?? $ord['status'] ?? 'completed');

                        $orders[] = [
                            'order_number'     => $ordNo,
                            'program_summary'  => strtoupper($progSummary),
                            'amount_formatted' => $amtFormatted,
                            'status'           => $st,
                            'admission_status'  => (string) ($ord['admission_status'] ?? 'granted'),
                            'created_at'       => (string) ($ord['created_at'] ?? ''),
                            'receipt_url'      => site_url('/checkout/result/' . rawurlencode($ordNo)),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            $orders = [];
        }

        // Onboarding checklist: query OnboardingJourneyService
        $checklist = [];
        if (class_exists('\\CNM\\Dashboard\\Services\\Onboarding\\OnboardingJourneyService')) {
            try {
                $journey = new \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService();
                $checklist = $journey->getStudentChecklist($studentId);
            } catch (\Throwable $e) {
                $checklist = [];
            }
        }

        // Connections: mentor & linked parents
        $mentorName = (string) get_user_meta($studentId, 'cnm_mentor_name', true);
        if ($mentorName === '') {
            $assignedMentorId = (int) get_user_meta($studentId, 'cnm_assigned_mentor_id', true);
            if ($assignedMentorId > 0) {
                $mUser = get_userdata($assignedMentorId);
                if ($mUser) {
                    $mentorName = (string) $mUser->display_name;
                }
            }
        }

        // Count active mentor shared snapshots
        $mentorSharesCount = 0;
        if (function_exists('cnm_get_student_settings_view_data')) {
            try {
                $sData = cnm_get_student_settings_view_data($studentId);
                $mentorSharesCount = count($sData['mentor_shares'] ?? []);
            } catch (\Throwable $e) {
                $mentorSharesCount = 0;
            }
        }

        // Linked parents
        $linkedParents = [];
        try {
            $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
            $mapTableExists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $mapTable));
            if ($mapTableExists) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT m.*, u.display_name, u.user_email 
                     FROM {$mapTable} m 
                     LEFT JOIN {$wpdb->users} u ON u.ID = m.parent_id 
                     WHERE m.student_id = %d",
                    $studentId
                ), ARRAY_A) ?: [];

                foreach ($rows as $r) {
                    $linkedParents[] = [
                        'parent_id'    => (int) ($r['parent_id'] ?? 0),
                        'display_name' => (string) ($r['display_name'] ?? 'Parent Observer'),
                        'linked_at'    => (string) ($r['created_at'] ?? ''),
                    ];
                }
            }
        } catch (\Throwable $e) {
            $linkedParents = [];
        }

        $parentShareCode = (string) get_user_meta($studentId, 'cnm_student_share_code', true);

        // Security: active sessions count
        $activeSessionsCount = 1;
        if (class_exists('WP_Session_Tokens') && $studentId > 0) {
            try {
                $manager = \WP_Session_Tokens::get_instance($studentId);
                $sessions = $manager->get_all();
                $activeSessionsCount = max(1, count($sessions));
            } catch (\Throwable $e) {
                $activeSessionsCount = 1;
            }
        }

        // Observer PII Redaction
        if ($isReadOnly && !$isAdmin) {
            $userEmail = '';
            $mobile = '';
            $parentShareCode = '';
            $orders = [];
        }

        return [
            'student_id'             => $studentId,
            'roll_number'            => $rollNumber,
            'display_name'           => $displayName,
            'clean_name'             => $cleanName,
            'initials'               => $initials,
            'nickname'               => $nickname,
            'avatar_theme'           => $avatarTheme,
            'bio_motto'              => $bioMotto,
            'city_state'             => $cityState,
            'user_email'             => $userEmail,
            'mobile'                 => $mobile,
            'member_since'           => $userRegistered,
            'first_login_at'         => $firstLoginAt,
            'last_login'             => $lastLogin,
            'onboarding_completed'   => $onboardingCompleted,
            'onboarding_completed_at'=> $onboardingCompletedAt,
            'admission'              => [
                'target_exam'    => $targetExam,
                'target_year'    => $targetYear,
                'academic_class' => $academicClass,
                'is_locked'      => true,
            ],
            'dream_target'           => [
                'dream_college' => $dreamCollege,
                'target_air'    => $targetAir,
            ],
            'trial_status'           => function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status($studentId) : [],
            'programs'               => $programs,
            'orders'                 => $orders,
            'onboarding_checklist'   => $checklist,
            'connections'            => [
                'mentor_name'         => $mentorName,
                'mentor_shares_count' => $mentorSharesCount,
                'linked_parents'      => $linkedParents,
                'parent_share_code'   => $parentShareCode,
            ],
            'security'               => [
                'active_sessions_count' => $activeSessionsCount,
                'is_read_only'          => $isReadOnly,
            ],
            'is_read_only'           => $isReadOnly,
        ];
    }
}

if (!function_exists('cnm_render_header_profile_dropdown_html')) {
    /**
     * Render the accessible Profile ▾ header dropdown markup.
     *
     * @param int $studentId
     * @return string
     */
    function cnm_render_header_profile_dropdown_html(int $studentId = 0): string {
        if ($studentId <= 0 && function_exists('get_current_user_id')) {
            $studentId = get_current_user_id();
        }

        $user = ($studentId > 0 && function_exists('get_userdata')) ? get_userdata($studentId) : null;
        $displayName = $user ? (string) $user->display_name : 'Student';
        $cleanName = trim((string) preg_replace('/\s*\([^)]*\)/', '', $displayName));
        if ($cleanName === '') {
            $cleanName = 'Student';
        }

        $parts = preg_split('/\s+/', $cleanName);
        $initials = '';
        if (!empty($parts[0])) {
            $initials .= mb_strtoupper(mb_substr($parts[0], 0, 1));
            if (isset($parts[1]) && !empty($parts[1])) {
                $initials .= mb_strtoupper(mb_substr($parts[1], 0, 1));
            }
        }
        if ($initials === '') {
            $initials = 'ST';
        }

        $avatarTheme = (string) (get_user_meta($studentId, 'cnm_avatar_theme', true) ?: 'gold');
        $roll = sprintf('CNM-STD-%04d', $studentId);

        $profileUrl = esc_url(site_url('/dashboard/profile'));
        $programsUrl = esc_url(site_url('/dashboard/profile?tab=programs'));
        $onboardingUrl = esc_url(site_url('/dashboard/profile?tab=overview#cnmAccountOnboardingCard'));
        $settingsUrl = esc_url(site_url('/dashboard/settings'));
        $logoutUrl = esc_url(wp_logout_url(site_url('/login')));

        ob_start();
        ?>
        <div class="cnm-header-account-wrap" id="cnmHeaderAccountWrap" style="position: relative; display: inline-block;">
            <button type="button" 
                    class="cnm-header-account-btn" 
                    id="cnmHeaderAccountBtn" 
                    aria-expanded="false" 
                    aria-haspopup="true" 
                    aria-controls="cnmHeaderAccountMenu"
                    title="<?php echo esc_attr($cleanName); ?> (Profile & Account)">
                <span class="cnm-header-avatar cnm-avatar-<?php echo esc_attr($avatarTheme); ?>" aria-hidden="true"><?php echo esc_html($initials); ?></span>
                <span class="cnm-header-account-label"><?php echo esc_html($cleanName); ?></span>
                <svg class="cnm-header-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="6 9 12 15 18 9"></polyline>
                </svg>
            </button>
            <div class="cnm-header-account-menu" id="cnmHeaderAccountMenu" role="menu" aria-labelledby="cnmHeaderAccountBtn" hidden>
                <div class="cnm-menu-header">
                    <strong class="cnm-menu-name"><?php echo esc_html($cleanName); ?></strong>
                    <span class="cnm-menu-roll"><?php echo esc_html($roll); ?></span>
                </div>
                <div class="cnm-menu-divider" role="separator"></div>
                <a href="<?php echo $profileUrl; ?>" class="cnm-menu-item" role="menuitem">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                    <span>My Profile & Account</span>
                </a>
                <a href="<?php echo $programsUrl; ?>" class="cnm-menu-item" role="menuitem">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                    <span>My 5R Programs & Receipts</span>
                </a>
                <a href="<?php echo $onboardingUrl; ?>" class="cnm-menu-item" role="menuitem">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 11 12 14 22 4"></polyline><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                    <span>6-Step Onboarding Progress</span>
                </a>
                <a href="<?php echo $settingsUrl; ?>" class="cnm-menu-item" role="menuitem">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                    <span>Settings & Preferences</span>
                </a>
                <div class="cnm-menu-divider" role="separator"></div>
                <a href="<?php echo $logoutUrl; ?>" class="cnm-menu-item cnm-menu-item-danger cnm-header-signout-btn" role="menuitem">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    <span>Sign Out</span>
                </a>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
