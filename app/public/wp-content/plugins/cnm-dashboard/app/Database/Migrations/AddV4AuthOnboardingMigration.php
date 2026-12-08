<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationPostconditionException;

/**
 * Migration creating V4 Custom Roles and Capabilities.
 */
class AddV4AuthOnboardingMigration extends AbstractMigration {
    public function getVersion(): string {
        return '3.0.0';
    }

    public function up(): void {
        // Register Student Role
        add_role('student', 'Student Member', [
            'read'                       => true,
            'cnm_view_student_dashboard' => true
        ]);

        // Register Parent Roles (canonical 'parent' + alias 'cnm_parent')
        add_role('parent', 'Parent Sponsor', [
            'read'                      => true,
            'cnm_view_parent_dashboard' => true
        ]);
        add_role('cnm_parent', 'CNM Parent Sponsor', [
            'read'                      => true,
            'cnm_view_parent_dashboard' => true
        ]);

        // Add capabilities to Administrator
        $admin = get_role('administrator');
        if ($admin) {
            $admin->add_cap('cnm_view_student_dashboard');
            $admin->add_cap('cnm_view_parent_dashboard');
        }
    }

    public function down(): void {
        remove_role('student');
        remove_role('parent');

        $admin = get_role('administrator');
        if ($admin) {
            $admin->remove_cap('cnm_view_student_dashboard');
            $admin->remove_cap('cnm_view_parent_dashboard');
        }
    }

    public function assertPostconditions(): void {
        $studentRole = get_role('student');
        if (!$studentRole || empty($studentRole->capabilities['cnm_view_student_dashboard'])) {
            throw MigrationPostconditionException::forGeneralFailure(
                "Role 'student' missing or lacks 'cnm_view_student_dashboard' capability."
            );
        }

        $parentRole = get_role('parent');
        if (!$parentRole || empty($parentRole->capabilities['cnm_view_parent_dashboard'])) {
            throw MigrationPostconditionException::forGeneralFailure(
                "Role 'parent' missing or lacks 'cnm_view_parent_dashboard' capability."
            );
        }
    }
}
