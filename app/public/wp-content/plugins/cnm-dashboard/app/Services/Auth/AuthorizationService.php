<?php
namespace CNM\Dashboard\Services\Auth;

/**
 * Authorization Service
 * 
 * Verifies capabilities and roles for authenticated users.
 */
class AuthorizationService {
    /**
     * The Authentication Manager.
     *
     * @var AuthenticationManager
     */
    protected AuthenticationManager $auth;
    protected ?\CNM\Dashboard\Database\EntitlementRepository $entitlementRepo = null;

    /**
     * Constructor.
     *
     * @param AuthenticationManager $auth
     * @param \CNM\Dashboard\Database\EntitlementRepository|null $entitlementRepo
     */
    public function __construct(AuthenticationManager $auth, ?\CNM\Dashboard\Database\EntitlementRepository $entitlementRepo = null) {
        $this->auth = $auth;
        $this->entitlementRepo = $entitlementRepo;
    }

    /**
     * Lazy-resolve EntitlementRepository.
     *
     * @return \CNM\Dashboard\Database\EntitlementRepository
     */
    public function getEntitlementRepository(): \CNM\Dashboard\Database\EntitlementRepository {
        if ($this->entitlementRepo === null) {
            $this->entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();
        }
        return $this->entitlementRepo;
    }

    /**
     * Check if current user has role membership.
     *
     * @param string $role (administrator, student, parent)
     * @return bool
     */
    public function hasRole(string $role): bool {
        $user = $this->auth->user();
        if (!$user) {
            return false;
        }

        // Administrators bypass all role restrictions to enable testing and management
        if (self::isAdminUser($user)) {
            return true;
        }

        // Students check: standard role check or view student dashboard check
        if ($role === 'student') {
            return self::isStudentUser($user);
        }

        // Parents check: unified parent / cnm_parent / cnm_view_parent_dashboard check
        if ($role === 'parent' || $role === 'cnm_parent') {
            return self::isParentUser($user);
        }

        return in_array($role, (array) $user->roles, true);
    }

    /**
     * Check whether a WordPress user holds administrator privileges.
     */
    public static function isAdminUser(?\WP_User $user = null): bool {
        if ($user === null && function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
        }
        if (!$user || !$user->exists()) {
            return function_exists('current_user_can') && current_user_can('manage_options');
        }
        $roles = (array) $user->roles;
        if (in_array('administrator', $roles, true)) {
            return true;
        }
        return function_exists('user_can') && user_can((int) $user->ID, 'manage_options');
    }

    /**
     * Check whether a WordPress user holds a parent role or capability
     * (unifies legacy `parent`, canonical `cnm_parent`, and `cnm_view_parent_dashboard`).
     */
    public static function isParentUser(?\WP_User $user = null): bool {
        if ($user === null && function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
        }
        if (!$user || !$user->exists()) {
            return false;
        }
        if (function_exists('cnm_user_has_parent_role')) {
            return cnm_user_has_parent_role($user);
        }
        $roles = (array) $user->roles;
        if (in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true)) {
            return true;
        }
        return function_exists('user_can') && user_can((int) $user->ID, 'cnm_view_parent_dashboard');
    }

    /**
     * Check whether a WordPress user holds a student role or capability.
     */
    public static function isStudentUser(?\WP_User $user = null): bool {
        if ($user === null && function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
        }
        if (!$user || !$user->exists()) {
            return false;
        }
        $roles = (array) $user->roles;
        if (in_array('student', $roles, true)) {
            return true;
        }
        return function_exists('user_can') && user_can((int) $user->ID, 'cnm_view_student_dashboard');
    }

    /**
     * Check whether a WordPress user holds an eligible mentor/tutor/staff role.
     */
    public static function isMentorUser(?\WP_User $user = null): bool {
        $user = self::resolveUser($user);
        if (!$user) {
            return false;
        }
        if (class_exists(\CNM\Dashboard\Services\Onboarding\OnboardingJourneyService::class)) {
            return \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService::isEligibleMentor($user);
        }
        $roles = (array) $user->roles;
        return !empty(array_intersect($roles, ['mentor', 'tutor', 'cnm_tutor', 'instructor', 'administrator']));
    }

    /**
     * Resolve a non-empty WP_User from an optional argument or current WordPress session.
     */
    protected static function resolveUser(?\WP_User $user = null): ?\WP_User {
        if ($user === null && function_exists('wp_get_current_user')) {
            $user = wp_get_current_user();
        }
        if (!$user || !$user->exists()) {
            return null;
        }
        return $user;
    }

    /**
     * Check whether a user holds administrator authority or any of the given capabilities/roles.
     *
     * @param \WP_User|null      $user
     * @param array<int, string> $capabilities
     * @param array<int, string> $roles
     */
    protected static function hasAnyStaffPrivilege(?\WP_User $user, array $capabilities, array $roles = []): bool {
        $resolved = self::resolveUser($user);
        if (!$resolved) {
            return false;
        }
        if (self::isAdminUser($resolved)) {
            return true;
        }
        $uid = (int) $resolved->ID;
        if (function_exists('user_can')) {
            foreach ($capabilities as $cap) {
                if ($cap !== '' && user_can($uid, $cap)) {
                    return true;
                }
            }
        }
        if (!empty($roles)) {
            $userRoles = (array) $resolved->roles;
            if (!empty(array_intersect($userRoles, $roles))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Content Editor (`cnm_content_editor` / `manage_cnm_curriculum`).
     */
    public static function canManageCurriculum(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_curriculum'], ['cnm_content_editor']);
    }

    /**
     * Finance (`cnm_finance` / `manage_cnm_commerce`).
     */
    public static function canManageCommerce(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_commerce'], ['cnm_finance']);
    }

    /**
     * Counsellor (`cnm_counsellor` / `manage_cnm_counselling`).
     */
    public static function canManageCounselling(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_counselling'], ['cnm_counsellor']);
    }

    /**
     * Batch Manager (`cnm_batch_manager` / `manage_cnm_batches`).
     */
    public static function canManageBatches(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_batches'], ['cnm_batch_manager']);
    }

    /**
     * CRM / Identity management (`manage_cnm_crm` or Counsellor).
     */
    public static function canManageCrm(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_crm', 'manage_cnm_counselling'], ['cnm_counsellor']);
    }

    /**
     * Doubt Desk (`manage_cnm_doubts` / `cnm_respond_doubts` / `tutor` / `cnm_tutor`).
     */
    public static function canManageDoubts(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_doubts', 'cnm_respond_doubts'], ['tutor', 'cnm_tutor']);
    }

    /**
     * Broadcast & Communications Centre (`manage_cnm_comms` / `manage_cnm_counselling`).
     */
    public static function canManageComms(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_comms', 'manage_cnm_counselling'], ['cnm_counsellor']);
    }

    /**
     * Analytics & Scheduled Reports (`manage_cnm_reports` / `manage_cnm_commerce`).
     */
    public static function canManageReports(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_reports', 'manage_cnm_commerce'], ['cnm_finance']);
    }

    /**
     * Admin Audit Trail (`manage_options` or `manage_cnm_audit`).
     */
    public static function canViewAuditLog(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_audit']);
    }

    /**
     * Outbox/Cron Queue Monitor & Ops (`manage_options` or `manage_cnm_ops`).
     */
    public static function canManageQueues(?\WP_User $user = null): bool {
        return self::hasAnyStaffPrivilege($user, ['manage_cnm_ops']);
    }

    /**
     * Determine whether a user holds any CNM operational staff/mentor/admin role.
     */
    public static function isAnyStaffUser(?\WP_User $user = null): bool {
        $resolved = self::resolveUser($user);
        if (!$resolved) {
            return false;
        }
        return self::isAdminUser($resolved)
            || self::canManageCurriculum($resolved)
            || self::canManageCommerce($resolved)
            || self::canManageCounselling($resolved)
            || self::canManageBatches($resolved)
            || self::canManageCrm($resolved)
            || self::canManageDoubts($resolved)
            || self::isMentorUser($resolved)
            || self::canManageComms($resolved)
            || self::canManageReports($resolved)
            || self::canViewAuditLog($resolved)
            || self::canManageQueues($resolved);
    }

    /**
     * Human-readable operator role badge for Admin OS shell.
     */
    public static function getStaffRoleBadge(?\WP_User $user = null): string {
        $resolved = self::resolveUser($user);
        if (!$resolved) {
            return 'STAFF';
        }
        if (self::isAdminUser($resolved)) {
            return 'ADMINISTRATOR';
        }
        if (self::canManageFinanceOnly($resolved)) {
            return 'FINANCE';
        }
        if (self::canManageCurriculum($resolved)) {
            return 'CONTENT EDITOR';
        }
        if (self::canManageCounselling($resolved)) {
            return 'COUNSELLOR';
        }
        if (self::canManageBatches($resolved)) {
            return 'BATCH MANAGER';
        }
        if (self::canManageDoubts($resolved) || self::isMentorUser($resolved)) {
            return 'TUTOR / MENTOR';
        }
        if (self::canManageCrm($resolved)) {
            return 'CRM OPERATOR';
        }
        return 'STAFF';
    }

    /**
     * Helper to distinguish Finance role badge accurately.
     */
    protected static function canManageFinanceOnly(\WP_User $user): bool {
        $roles = (array) $user->roles;
        return in_array('cnm_finance', $roles, true)
            || (function_exists('user_can') && user_can((int) $user->ID, 'manage_cnm_commerce'));
    }

    /**
     * Resolve the default landing Admin console URL for a given staff/admin user.
     */
    public static function getStaffPrimaryAdminUrl(?\WP_User $user = null): string {
        $resolved = self::resolveUser($user);
        if (!$resolved || self::isAdminUser($resolved)) {
            return home_url('/admin');
        }
        if (self::canManageCurriculum($resolved)) {
            return home_url('/admin/courses');
        }
        if (self::canManageCommerce($resolved)) {
            return home_url('/admin/orders');
        }
        if (self::canManageBatches($resolved)) {
            return home_url('/admin/live-sessions');
        }
        if (self::canManageCounselling($resolved) || self::canManageCrm($resolved)) {
            return home_url('/admin/identities');
        }
        if (self::canManageDoubts($resolved)) {
            return home_url('/admin/doubts');
        }
        if (self::isMentorUser($resolved)) {
            return home_url('/admin/mentoring');
        }
        if (self::canViewAuditLog($resolved)) {
            return home_url('/admin/audit');
        }
        if (self::canManageQueues($resolved)) {
            return home_url('/admin/queues');
        }
        return home_url('/admin');
    }

    /**
     * Checks if current user has specific capabilities.
     *
     * @param string $capability
     * @return bool
     */
    public function can(string $capability): bool {
        return current_user_can($capability);
    }

    /**
     * Check if a specific student user has authoritative access to a target product.
     * Registration or empty metadata never implies access (fails closed).
     *
     * @param int    $userId
     * @param string $product
     * @return bool
     */
    public function hasStudentProductAccess(int $userId, string $product): bool {
        if ($userId <= 0) {
            return false;
        }

        // Administrators bypass all product access checks
        if (user_can($userId, 'manage_options') || current_user_can('manage_options')) {
            return true;
        }

        // Check authoritative database entitlement (active, valid time window, unrevoked)
        return $this->getEntitlementRepository()->hasAccess($userId, $product);
    }

    /**
     * Check if a target student has access to a specific tool or resource.
     * Maps the tool to its product policy. Unknown tools fail closed.
     *
     * @param int    $userId
     * @param string $toolType
     * @return bool
     */
    public function hasToolAccess(int $userId, string $toolType): bool {
        if ($userId <= 0) {
            return false;
        }

        // Administrators bypass all tool access restrictions
        if (user_can($userId, 'manage_options') || current_user_can('manage_options')) {
            return true;
        }

        // Core shared resources (overview dashboard shell, recommendation read-model)
        if (AccessPolicy::isSharedOrCore($toolType)) {
            return true;
        }

        // Map tool to product entitlement
        $product = AccessPolicy::mapToolToProduct($toolType);
        if ($product === null) {
            // Unmapped / unknown tool: fail closed
            return false;
        }

        return $this->hasStudentProductAccess($userId, $product);
    }

    /**
     * Check if current logged in user has access to a target product.
     *
     * @param string $product
     * @return bool
     */
    public function hasProductAccess(string $product): bool {
        $userId = get_current_user_id();
        if (!$userId) {
            return false;
        }

        // Administrators bypass all product access checks immediately
        if (current_user_can('manage_options') || user_can($userId, 'manage_options')) {
            return true;
        }

        $user = $this->auth->user();
        $isParentRole = self::isParentUser($user);

        // Handle parent role access delegation securely
        if ($isParentRole) {
            $studentId = 0;
            $requestedStudent = isset($_REQUEST['student_id']) ? (int) $_REQUEST['student_id'] : 0;

            if ($requestedStudent > 0) {
                // Verify relationship before trusting requested ID
                if ($this->isParentOf($userId, $requestedStudent)) {
                    $studentId = $requestedStudent;
                } else {
                    // Mapping verification failed: deny access immediately
                    return false;
                }
            } else {
                // Fallback to parent's default student if exactly one mapping exists
                $studentId = $this->resolveSingleLinkedStudentId($userId);
            }

            if ($studentId > 0) {
                return $this->hasStudentProductAccess($studentId, $product);
            }
            return false;
        }

        return $this->hasStudentProductAccess($userId, $product);
    }

    /**
     * Static parent-student mapping check against `wp_cnm_parent_student_mappings`.
     */
    public static function checkParentMapping(int $parentId, int $studentId): bool {
        if ($parentId <= 0 || $studentId <= 0 || $parentId === $studentId) {
            return false;
        }
        global $wpdb;
        if (!$wpdb) {
            return false;
        }
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mapping = $wpdb->get_var($wpdb->prepare(
            "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));
        return !empty($mapping);
    }

    /**
     * Verify parent mapping linkage to student.
     *
     * @param int $parentId
     * @param int $studentId
     * @return bool
     */
    public function isParentOf(int $parentId, int $studentId): bool {
        return self::checkParentMapping($parentId, $studentId);
    }

    /**
     * Fetch all deduplicated linked student IDs for a parent account in mapping order.
     *
     * @param int $parentId
     * @return int[]
     */
    public static function fetchLinkedStudentIdsForParent(int $parentId): array {
        if ($parentId <= 0) {
            return [];
        }
        global $wpdb;
        if (!$wpdb) {
            return [];
        }
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $cols = $wpdb->get_col($wpdb->prepare(
            "SELECT student_id FROM {$table} WHERE parent_id = %d ORDER BY mapping_id ASC",
            $parentId
        )) ?: [];

        $ids = [];
        foreach ($cols as $sid) {
            $id = (int) $sid;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * Instance wrapper for fetchLinkedStudentIdsForParent.
     *
     * @return int[]
     */
    public function getLinkedStudentIdsForParent(int $parentId): array {
        return self::fetchLinkedStudentIdsForParent($parentId);
    }

    /**
     * Return the sole linked student ID for a parent when exactly one mapping exists, else 0.
     */
    public function resolveSingleLinkedStudentId(int $parentId): int {
        $ids = $this->getLinkedStudentIdsForParent($parentId);
        return count($ids) === 1 ? (int) $ids[0] : 0;
    }

    /**
     * Fetch full mapping rows for a parent account (`mapping_id`, `student_id`, `relationship_type`, `share_token`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLinkedChildrenRowsForParent(int $parentId): array {
        if ($parentId <= 0) {
            return [];
        }
        global $wpdb;
        if (!$wpdb) {
            return [];
        }
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        return $wpdb->get_results($wpdb->prepare(
            "SELECT mapping_id, student_id, relationship_type, share_token
             FROM {$table}
             WHERE parent_id = %d
             ORDER BY mapping_id ASC",
            $parentId
        ), ARRAY_A) ?: [];
    }

    /**
     * Look up a parent-student mapping row by opaque `share_token`.
     *
     * @return array{parent_id: int, student_id: int}|null
     */
    public function findMappingByShareToken(string $shareToken): ?array {
        $shareToken = sanitize_text_field($shareToken);
        if ($shareToken === '') {
            return null;
        }
        global $wpdb;
        if (!$wpdb) {
            return null;
        }
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT parent_id, student_id FROM {$table} WHERE share_token = %s LIMIT 1",
            $shareToken
        ), ARRAY_A);
        if (!$row) {
            return null;
        }
        return [
            'parent_id'  => (int) ($row['parent_id'] ?? 0),
            'student_id' => (int) ($row['student_id'] ?? 0),
        ];
    }

    /**
     * Fetch linked parent summaries for a given student account.
     *
     * @return array<int, array{parent_id: int, display_name: string, linked_at: string}>
     */
    public static function fetchLinkedParentsForStudent(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }
        global $wpdb;
        if (!$wpdb) {
            return [];
        }
        $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $mapTable));
        if (!$exists) {
            return [];
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.parent_id, m.created_at, u.display_name
             FROM {$mapTable} m
             LEFT JOIN {$wpdb->users} u ON u.ID = m.parent_id
             WHERE m.student_id = %d",
            $studentId
        ), ARRAY_A) ?: [];

        $parents = [];
        foreach ($rows as $r) {
            $parents[] = [
                'parent_id'    => (int) ($r['parent_id'] ?? 0),
                'display_name' => (string) ($r['display_name'] ?? 'Parent Observer'),
                'linked_at'    => (string) ($r['created_at'] ?? ''),
            ];
        }
        return $parents;
    }

    /**
     * Evaluate subtool access considering free trial, post-trial read-only, and Pro entitlements.
     *
     * @param int $studentId
     * @param string $programCode
     * @param string $subtoolKey
     * @param bool $isWrite
     * @return array
     */
    public function evaluateSubtoolAccess(int $studentId, string $programCode, string $subtoolKey, bool $isWrite = false): array {
        if (class_exists(\CNM\Dashboard\Services\Commerce\StudentTrialService::class)) {
            return \CNM\Dashboard\Services\Commerce\StudentTrialService::evaluateSubtoolAccess($studentId, $programCode, $subtoolKey, $isWrite);
        }
        return [
            'allowed'                => false,
            'tier'                   => 'pro_locked',
            'is_read_only'           => false,
            'can_start_trial'        => true,
            'trial_days_remaining'   => 0,
            'recommended_offer_code' => strtolower($programCode) . '_full',
            'bundle_offer_code'      => 'full_cnm_pro',
            'error_code'             => 'entitlement_required',
        ];
    }
}

