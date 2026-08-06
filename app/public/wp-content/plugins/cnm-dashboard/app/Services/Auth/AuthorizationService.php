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

    /**
     * Constructor.
     *
     * @param AuthenticationManager $auth
     */
    public function __construct(AuthenticationManager $auth) {
        $this->auth = $auth;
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
     * Check if a specific student user has access to a target product.
     *
     * @param int    $userId
     * @param string $product
     * @return bool
     */
    public function hasStudentProductAccess(int $userId, string $product): bool {
        // Administrators bypass all product access checks
        if (user_can($userId, 'manage_options') || current_user_can('manage_options')) {
            return true;
        }

        // FULL_CNM automatically grants access to all modules
        $fullAccess = get_user_meta($userId, 'cnm_access_full_cnm', true);
        if ($fullAccess === '1' || $fullAccess === 1 || $fullAccess === '') {
            return true;
        }

        // Fallback to checking the specific module purchase meta key
        $productMetaKey = 'cnm_access_' . strtolower($product);
        $accessVal = get_user_meta($userId, $productMetaKey, true);
        return $accessVal === '' || (int)$accessVal === 1;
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
}

