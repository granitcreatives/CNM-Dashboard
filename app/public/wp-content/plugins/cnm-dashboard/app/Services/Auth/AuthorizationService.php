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
        if (in_array('administrator', $user->roles, true) || current_user_can('manage_options')) {
            return true;
        }

        // Students check: standard role check or view student dashboard check
        if ($role === 'student') {
            return in_array('student', $user->roles, true) || current_user_can('cnm_view_student_dashboard');
        }

        // Parents check: standard role check or view parent dashboard check
        if ($role === 'parent') {
            return in_array('parent', $user->roles, true) || current_user_can('cnm_view_parent_dashboard');
        }

        return in_array($role, $user->roles, true);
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
        $isParentRole = $user && in_array('parent', (array)$user->roles, true);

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
                global $wpdb;
                $table = $wpdb->prefix . 'cnm_parent_student_mappings';
                $mappings = $wpdb->get_col($wpdb->prepare(
                    "SELECT student_id FROM {$table} WHERE parent_id = %d",
                    $userId
                ));
                if (count($mappings) === 1) {
                    $studentId = (int) $mappings[0];
                }
            }

            if ($studentId > 0) {
                return $this->hasStudentProductAccess($studentId, $product);
            }
            return false;
        }

        return $this->hasStudentProductAccess($userId, $product);
    }

    /**
     * Verify parent mapping linkage to student.
     *
     * @param int $parentId
     * @param int $studentId
     * @return bool
     */
    public function isParentOf(int $parentId, int $studentId): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mapping = $wpdb->get_row($wpdb->prepare(
            "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));
        return !empty($mapping);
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

