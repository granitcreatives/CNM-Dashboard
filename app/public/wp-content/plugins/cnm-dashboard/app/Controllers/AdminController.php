<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;

/**
 * Controller managing administrative switcher dashboards, mappings review, and search actions.
 */
class AdminController {
    protected View $view;
    protected AssetManager $assets;

    /**
     * Constructor.
     */
    public function __construct(View $view, AssetManager $assets) {
        $this->view = $view;
        $this->assets = $assets;
    }

    /**
     * GET /admin
     */
    public function index(): void {
        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to access Admin Overview.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        global $wpdb;

        // Fetch students with pagination
        $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
        $page = max(1, (int) ($_GET['paged'] ?? $_GET['page'] ?? 1));
        $perPage = 15;

        $countArgs = ['role' => 'student', 'count_total' => true, 'fields' => 'ID'];
        if (!empty($search)) {
            $countArgs['search'] = '*' . $search . '*';
            $countArgs['search_columns'] = ['user_login', 'user_nicename', 'user_email', 'display_name'];
        }
        $userQuery = new \WP_User_Query($countArgs);
        $totalStudents = (int) $userQuery->get_total();
        $totalPages = max(1, (int) ceil($totalStudents / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $query_args = [
            'role' => 'student',
            'number' => $perPage,
            'offset' => ($page - 1) * $perPage,
            'orderby' => 'ID',
            'order' => 'DESC',
        ];
        if (!empty($search)) {
            $query_args['search'] = '*' . $search . '*';
            $query_args['search_columns'] = ['user_login', 'user_nicename', 'user_email', 'display_name'];
        }
        $students = get_users($query_args);

        // Fetch parent-student mappings
        $table_mappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mappings = $wpdb->get_results(
            "SELECT m.*, u_parent.display_name as parent_name, u_student.display_name as student_name 
             FROM {$table_mappings} m
             JOIN {$wpdb->users} u_parent ON m.parent_id = u_parent.ID
             JOIN {$wpdb->users} u_student ON m.student_id = u_student.ID
             ORDER BY m.created_at DESC LIMIT 50"
        );

        // Check if currently switched
        $switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
        $switchedStudentName = '';
        if ($switchedStudentId) {
            $switchedUser = get_userdata($switchedStudentId);
            $switchedStudentName = $switchedUser ? $switchedUser->display_name : '';
        }

        echo $this->view->render('admin/admin-dashboard', [
            'title' => 'Student OS - Administration Portal',
            'students' => $students,
            'mappings' => $mappings,
            'search' => $search,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'totalStudents' => $totalStudents,
            'switchedStudentId' => $switchedStudentId,
            'switchedStudentName' => $switchedStudentName,
            'success_msg' => isset($_GET['success_msg']) ? sanitize_text_field($_GET['success_msg']) : '',
            'error_msg' => isset($_GET['error_msg']) ? sanitize_text_field($_GET['error_msg']) : '',
            'app_css_url' => $this->assets->getStyleUrl('css/app.css'),
            'app_js_url' => $this->assets->getScriptUrl('js/app.js'),
            'version' => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * POST /admin/switch
     */
    public function switchStudent(): void {
        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to switch student context.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        if (!isset($_POST['cnm_admin_switch_nonce']) || !wp_verify_nonce($_POST['cnm_admin_switch_nonce'], 'cnm_admin_switch_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;

        if ($studentId > 0) {
            $student = get_userdata($studentId);
            if ($student && in_array('student', $student->roles, true)) {
                // Set auth cookie for 4 hours
                setcookie('cnm_admin_switched_student_id', $studentId, time() + 3600 * 4, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '');
                wp_redirect(home_url('/dashboard'));
                exit;
            }
        }

        // Switch back/clear switched cookie
        setcookie('cnm_admin_switched_student_id', '', time() - 3600, COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '');
        wp_redirect(home_url('/admin'));
        exit;
    }

    /**
     * POST /admin/create-student
     */
    public function createStudent(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_redirect(home_url('/admin'));
            exit;
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to create students.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        if (!isset($_POST['cnm_admin_create_student_nonce']) || !wp_verify_nonce($_POST['cnm_admin_create_student_nonce'], 'cnm_admin_create_student_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $name = isset($_POST['name']) ? sanitize_text_field($_POST['name']) : '';
        $email = isset($_POST['email']) ? sanitize_email($_POST['email']) : '';
        $password = isset($_POST['password']) ? $_POST['password'] : '';
        $access_level = isset($_POST['access_level']) ? sanitize_text_field($_POST['access_level']) : 'rise';

        if (empty($name) || empty($email) || empty($password)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Name, email and password are required fields.')));
            exit;
        }

        if (strlen($name) < 2 || strlen($name) > 100) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Full Name must be between 2 and 100 characters.')));
            exit;
        }

        if (!preg_match('/^[a-zA-Z\s\-\'\.]+$/', $name)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.')));
            exit;
        }

        if (!is_email($email)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Please enter a valid email address.')));
            exit;
        }

        if (email_exists($email)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('User with this email already exists.')));
            exit;
        }

        if (strlen($password) < 8) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Password must be at least 8 characters long.')));
            exit;
        }

        $duration_type = isset($_POST['duration_type']) ? sanitize_text_field($_POST['duration_type']) : '';
        $expires_at = !empty($_POST['expires_at']) ? sanitize_text_field($_POST['expires_at']) : '';

        // Explicit duration choice is required; do NOT default omitted duration to lifetime!
        if (empty($duration_type)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Explicit duration choice (Lifetime/Unlimited or Finite Expiry) is required for student provisioning.')));
            exit;
        }

        if ($duration_type === 'finite') {
            if (empty($expires_at)) {
                wp_redirect(home_url('/admin?error_msg=' . urlencode('Finite access requires an explicit expiration date.')));
                exit;
            }
            $ts = strtotime($expires_at);
            if ($ts === false || $ts <= time()) {
                wp_redirect(home_url('/admin?error_msg=' . urlencode('Expiration date must be a valid future date.')));
                exit;
            }
            $is_unlimited = false;
            $normalized_expiry = gmdate('Y-m-d H:i:s', $ts);
        } elseif ($duration_type === 'unlimited') {
            $is_unlimited = true;
            $normalized_expiry = null;
        } else {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Invalid duration choice selected.')));
            exit;
        }

        $username = sanitize_user(current(explode('@', $email)));
        if (username_exists($username)) {
            $username = $username . '_' . wp_rand(10, 99);
        }

        $userId = wp_insert_user([
            'user_login' => $username,
            'user_email' => $email,
            'display_name' => $name,
            'user_pass' => $password,
            'role' => 'student'
        ]);

        if (is_wp_error($userId)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode($userId->get_error_message())));
            exit;
        }

        // Assign product access via EntitlementRepository & legacy usermeta
        $entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();
        $actorId = get_current_user_id();

        $rewire = ($access_level === 'rewire' || $access_level === 'full') ? 1 : 0;
        $refocus = ($access_level === 'refocus' || $access_level === 'full') ? 1 : 0;
        $rise = ($access_level === 'rise' || $access_level === 'full') ? 1 : 0;
        $reconnect = ($access_level === 'reconnect' || $access_level === 'full') ? 1 : 0;
        $reinforce = ($access_level === 'reinforce' || $access_level === 'full') ? 1 : 0;
        $full = ($access_level === 'full') ? 1 : 0;

        $grantOpts = [
            'source'       => 'admin_grant',
            'is_unlimited' => $is_unlimited,
            'actor_id'     => $actorId,
            'reason'       => 'Initial student provisioning',
        ];
        if (!$is_unlimited) {
            $grantOpts['expires_at'] = $normalized_expiry;
        }

        $acquiredLock = $entitlementRepo->acquireLock($userId, 5);
        $entitlementRepo->beginTransaction();
        try {
            if ($full) {
                $entitlementRepo->grantEntitlement($userId, 'full_cnm', $grantOpts);
            }
            if ($rewire) {
                $entitlementRepo->grantEntitlement($userId, 'rewire', $grantOpts);
            }
            if ($refocus) {
                $entitlementRepo->grantEntitlement($userId, 'refocus', $grantOpts);
            }
            if ($rise) {
                $entitlementRepo->grantEntitlement($userId, 'rise', $grantOpts);
            }
            if ($reconnect) {
                $entitlementRepo->grantEntitlement($userId, 'reconnect', $grantOpts);
            }
            if ($reinforce) {
                $entitlementRepo->grantEntitlement($userId, 'reinforce', $grantOpts);
            }
            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Failed to assign student entitlements: ' . $e->getMessage())));
            exit;
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        update_user_meta($userId, 'cnm_access_rewire', $rewire);
        update_user_meta($userId, 'cnm_access_refocus', $refocus);
        update_user_meta($userId, 'cnm_access_rise', $rise);
        update_user_meta($userId, 'cnm_access_reconnect', $reconnect);
        update_user_meta($userId, 'cnm_access_reinforce', $reinforce);
        update_user_meta($userId, 'cnm_access_full_cnm', $full);

        wp_redirect(home_url('/admin?success_msg=' . urlencode("Student account for {$name} successfully provisioned!")));
        exit;
    }

    /**
     * POST /admin/permissions
     */
    public function updatePermissions(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_redirect(home_url('/admin'));
            exit;
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to update student permissions.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        if (!isset($_POST['cnm_admin_permissions_nonce']) || !wp_verify_nonce($_POST['cnm_admin_permissions_nonce'], 'cnm_admin_permissions_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;
        if ($studentId <= 0) {
            wp_redirect(home_url('/admin'));
            exit;
        }

        $actorId = get_current_user_id();

        // Check for options if provided (e.g. finite expiry or unlimited)
        $options = [];
        $defaultDuration = isset($_POST['default_duration_type']) ? sanitize_text_field($_POST['default_duration_type']) : '';
        $defaultExpires  = !empty($_POST['default_expires_at']) ? sanitize_text_field($_POST['default_expires_at']) : '';

        foreach (['rewire', 'refocus', 'rise', 'reconnect', 'reinforce', 'full_cnm'] as $prod) {
            $prodDuration = isset($_POST["access_{$prod}_duration_type"]) ? sanitize_text_field($_POST["access_{$prod}_duration_type"]) : $defaultDuration;
            $prodExpires  = !empty($_POST["access_{$prod}_expires_at"]) ? sanitize_text_field($_POST["access_{$prod}_expires_at"]) : $defaultExpires;

            if ($prodDuration === 'unlimited' || (isset($_POST["access_{$prod}_is_unlimited"]) && $_POST["access_{$prod}_is_unlimited"] === '1')) {
                $options[$prod]['duration_type'] = 'unlimited';
                $options[$prod]['is_unlimited'] = true;
                $options[$prod]['expires_at'] = null;
            } elseif ($prodDuration === 'finite' || (!empty($prodExpires) && $prodDuration !== 'preserve')) {
                $options[$prod]['duration_type'] = 'finite';
                $options[$prod]['is_unlimited'] = false;
                $options[$prod]['expires_at'] = sanitize_text_field($prodExpires);
            } else {
                $options[$prod]['duration_type'] = 'preserve';
            }
        }

        try {
            $this->syncStudentPermissions($studentId, [
                'rewire'    => isset($_POST['access_rewire']) ? 1 : 0,
                'refocus'   => isset($_POST['access_refocus']) ? 1 : 0,
                'rise'      => isset($_POST['access_rise']) ? 1 : 0,
                'reconnect' => isset($_POST['access_reconnect']) ? 1 : 0,
                'reinforce' => isset($_POST['access_reinforce']) ? 1 : 0,
                'full_cnm'  => isset($_POST['access_full_cnm']) ? 1 : 0,
            ], $actorId, $options);

            // Toggle account status (active/disabled)
            $disabled = isset($_POST['account_disabled']) ? 1 : 0;
            update_user_meta($studentId, 'cnm_account_disabled', $disabled);

            // Manually reset password if field is populated
            $new_password = isset($_POST['new_password']) ? $_POST['new_password'] : '';
            if (!empty($new_password)) {
                wp_set_password($new_password, $studentId);
            }

            wp_redirect(home_url('/admin?success_msg=' . urlencode('Student permissions and details successfully updated!')));
            exit;
        } catch (\Throwable $e) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Failed to update permissions: ' . $e->getMessage())));
            exit;
        }
    }

    /**
     * Synchronize student permissions between legacy usermeta and authoritative entitlements.
     * Protects the entire multi-product synchronization with advisory locking and atomic transaction.
     *
     * @param int   $studentId
     * @param array $permissions Map of product codes ('rise', 'rewire', 'refocus', 'full_cnm') to bool/int.
     * @param int   $actorId
     * @param array $options Optional duration options per product or globally.
     * @return array
     */
    public function syncStudentPermissions(int $studentId, array $permissions, int $actorId = 0, array $options = []): array {
        if ($studentId <= 0) {
            return [];
        }

        $actorId = $actorId ?: get_current_user_id();
        if ($actorId <= 0 || !user_can($actorId, 'manage_options')) {
            throw new \InvalidArgumentException("Actor {$actorId} lacks administrative capability (manage_options).");
        }

        $entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();

        $rewire = !empty($permissions['rewire']) ? 1 : 0;
        $refocus = !empty($permissions['refocus']) ? 1 : 0;
        $rise = !empty($permissions['rise']) ? 1 : 0;
        $reconnect = !empty($permissions['reconnect']) ? 1 : 0;
        $reinforce = !empty($permissions['reinforce']) ? 1 : 0;
        $full = !empty($permissions['full_cnm']) ? 1 : 0;

        // All 5 canonical programs required for full_cnm package
        if (!$rewire || !$refocus || !$rise || !$reconnect || !$reinforce) {
            $full = 0;
        }

        $targetMap = [
            'rewire'    => $rewire,
            'refocus'   => $refocus,
            'rise'      => $rise,
            'reconnect' => $reconnect,
            'reinforce' => $reinforce,
            'full_cnm'  => $full,
        ];

        // Hold student mutation lock through the actual outer transaction commit/rollback
        $acquiredLock = $entitlementRepo->acquireLock($studentId, 5);
        $entitlementRepo->beginTransaction();
        try {
            $existingEntitlements = $entitlementRepo->getEntitlements($studentId);

            foreach ($targetMap as $product => $targetActive) {
                // Find direct entitlement records for this specific product
                $directActive = null;
                $directRevoked = null;
                foreach ($existingEntitlements as $ent) {
                    if ($ent['product_code'] === $product) {
                        if ($ent['status'] === 'active') {
                            $directActive = $ent;
                        } elseif (in_array($ent['status'], ['revoked', 'suspended'], true)) {
                            $directRevoked = $ent;
                        }
                    }
                }

                $productOpts = $options[$product] ?? $options ?? [];
                $durationType = $productOpts['duration_type'] ?? '';
                $hasDeliberateChange = ($durationType === 'unlimited' || $durationType === 'finite');
                if (!$hasDeliberateChange && (isset($productOpts['is_unlimited']) || !empty($productOpts['expires_at']))) {
                    if ($durationType !== 'preserve') {
                        $hasDeliberateChange = true;
                    }
                }

                if ($targetActive && !$directActive) {
                    if ($directRevoked) {
                        // Re-enabling revoked/suspended access must use an intentional, authorised, audited reinstatement operation
                        $entitlementRepo->reinstateEntitlement(
                            $studentId,
                            $product,
                            $actorId,
                            "Admin reinstated {$product} via switchboard",
                            ['source' => $directRevoked['source'] ?? 'admin_grant']
                        );

                        if ($hasDeliberateChange) {
                            $amendTerms = [];
                            if (isset($productOpts['is_unlimited'])) {
                                $amendTerms['is_unlimited'] = (bool)$productOpts['is_unlimited'];
                            }
                            if (!empty($productOpts['expires_at'])) {
                                $amendTerms['expires_at'] = $productOpts['expires_at'];
                            }
                            $entitlementRepo->amendEntitlement(
                                $studentId,
                                $product,
                                $amendTerms,
                                $actorId,
                                "Admin updated terms upon reinstatement"
                            );
                        }
                    } else {
                        // Require an explicit duration choice for new access! Do NOT default omitted duration to lifetime!
                        if ($durationType === 'preserve' || (!isset($productOpts['is_unlimited']) && empty($productOpts['expires_at']))) {
                            throw new \InvalidArgumentException("Explicit duration choice (finite with valid expiry or unlimited) is required when granting access to {$product}.");
                        }

                        $isUnlimited = !empty($productOpts['is_unlimited']);
                        $expiresAt = !empty($productOpts['expires_at']) ? $productOpts['expires_at'] : null;

                        if (!$isUnlimited && empty($expiresAt)) {
                            throw new \InvalidArgumentException("Finite grant for {$product} requires an explicit expires_at.");
                        }

                        $grantData = [
                            'source'       => 'admin_grant',
                            'is_unlimited' => $isUnlimited,
                            'actor_id'     => $actorId,
                            'reason'       => "Admin granted {$product} via switchboard"
                        ];
                        if (!$isUnlimited) {
                            $grantData['expires_at'] = $expiresAt;
                        }
                        if (!empty($productOpts['starts_at'])) {
                            $grantData['starts_at'] = $productOpts['starts_at'];
                        }

                        $entitlementRepo->grantEntitlement($studentId, $product, $grantData);
                    }
                } elseif (!$targetActive && $directActive) {
                    // Deliberate revocation: audited operation with explicit reason
                    $entitlementRepo->revokeEntitlement($studentId, $product, $actorId, "Admin revoked {$product} via switchboard");
                } elseif ($targetActive && $directActive) {
                    // Active direct entitlement: preserve terms by default unless deliberate duration change requested
                    if ($hasDeliberateChange) {
                        $amendTerms = [];
                        if (isset($productOpts['is_unlimited']) && $productOpts['is_unlimited']) {
                            $amendTerms['is_unlimited'] = true;
                            $amendTerms['expires_at'] = null;
                        } elseif (!empty($productOpts['expires_at'])) {
                            $amendTerms['is_unlimited'] = false;
                            $amendTerms['expires_at'] = $productOpts['expires_at'];
                        }
                        if (!empty($amendTerms)) {
                            $entitlementRepo->amendEntitlement(
                                $studentId,
                                $product,
                                $amendTerms,
                                $actorId,
                                "Admin updated terms via switchboard"
                            );
                        }
                    }
                }

                // Keep legacy metadata consistent with successfully persisted access
                update_user_meta($studentId, 'cnm_access_' . $product, $entitlementRepo->hasAccess($studentId, $product) ? 1 : 0);
            }

            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            throw $e;
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        return [
            'rewire'    => $entitlementRepo->hasAccess($studentId, 'rewire') ? 1 : 0,
            'refocus'   => $entitlementRepo->hasAccess($studentId, 'refocus') ? 1 : 0,
            'rise'      => $entitlementRepo->hasAccess($studentId, 'rise') ? 1 : 0,
            'reconnect' => $entitlementRepo->hasAccess($studentId, 'reconnect') ? 1 : 0,
            'reinforce' => $entitlementRepo->hasAccess($studentId, 'reinforce') ? 1 : 0,
            'full_cnm'  => $entitlementRepo->hasAccess($studentId, 'full_cnm') ? 1 : 0,
        ];
    }
}
