<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Contracts\MigrationInterface;

/**
 * Migration creating V4 Custom Roles and Capabilities.
 */
class AddV4AuthOnboardingMigration implements MigrationInterface {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '3.0.0';
    }

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        // Register Student Role
        add_role('student', 'Student Member', [
            'read' => true,
            'cnm_view_student_dashboard' => true
        ]);

        // Register Parent Role
        add_role('parent', 'Parent Sponsor', [
            'read' => true,
            'cnm_view_parent_dashboard' => true
        ]);

        // Add capabilities to Administrator
        $admin = get_role('administrator');
        if ($admin) {
            $admin->add_cap('cnm_view_student_dashboard');
            $admin->add_cap('cnm_view_parent_dashboard');
        }
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        remove_role('student');
        remove_role('parent');

        $admin = get_role('administrator');
        if ($admin) {
            $admin->remove_cap('cnm_view_student_dashboard');
            $admin->remove_cap('cnm_view_parent_dashboard');
        }
    }
}
