<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;
use CNM\Dashboard\Database\Exceptions\MigrationSqlException;

/**
 * Migration upgrading schema to 8.11.0:
 * Introduces Live Sessions & Webinars tables:
 * - cnm_live_sessions: Session scheduling, provider config, capacity, status, recordings & resources
 * - cnm_live_session_registrations: Student registrations with capacity management and idempotency
 * - cnm_live_session_attendance: Verified attendance roster recorded separately from registration
 */
class AddLiveSessionsTablesMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.11.0';
    }

    protected array $requiredTables = [
        'cnm_live_sessions',
        'cnm_live_session_registrations',
        'cnm_live_session_attendance',
    ];

    protected array $requiredColumns = [
        'cnm_live_sessions' => [
            'id',
            'title',
            'description',
            'program_slug',
            'batch_id',
            'tutor_id',
            'meeting_provider',
            'meeting_link',
            'meeting_id',
            'meeting_passcode',
            'start_time',
            'end_time',
            'timezone',
            'capacity',
            'status',
            'recording_url',
            'recording_passcode',
            'resources_json',
            'cancellation_reason',
            'cancelled_at',
            'cancelled_by',
            'provider_metadata',
            'created_by',
            'created_at',
            'updated_at',
        ],
        'cnm_live_session_registrations' => [
            'id',
            'session_id',
            'student_id',
            'registered_at',
            'status',
            'action_id',
            'cancelled_at',
            'metadata_json',
            'created_at',
            'updated_at',
        ],
        'cnm_live_session_attendance' => [
            'id',
            'session_id',
            'student_id',
            'attended',
            'joined_at',
            'left_at',
            'duration_minutes',
            'marked_by',
            'marked_at',
            'notes',
            'created_at',
            'updated_at',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_live_sessions' => [
            'PRIMARY',
            'idx_status_start',
            'idx_program_batch',
            'idx_tutor',
        ],
        'cnm_live_session_registrations' => [
            'PRIMARY',
            'idx_session_status',
            'idx_student_status',
            'uniq_session_student',
            'uniq_action',
        ],
        'cnm_live_session_attendance' => [
            'PRIMARY',
            'idx_session_student',
            'idx_session_attended',
            'uniq_session_student_att',
        ],
    ];

    public function up(): void {
        global $wpdb;
        $charsetCollate = $wpdb->get_charset_collate();

        $tSessions = $this->prefix('cnm_live_sessions');
        $tRegistrations = $this->prefix('cnm_live_session_registrations');
        $tAttendance = $this->prefix('cnm_live_session_attendance');

        // 1. cnm_live_sessions
        $sqlSessions = "CREATE TABLE IF NOT EXISTS {$tSessions} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            description text DEFAULT NULL,
            program_slug varchar(50) NOT NULL DEFAULT 'all',
            batch_id varchar(100) DEFAULT NULL,
            tutor_id bigint(20) unsigned NOT NULL,
            meeting_provider varchar(50) NOT NULL DEFAULT 'external',
            meeting_link text NOT NULL,
            meeting_id varchar(100) DEFAULT NULL,
            meeting_passcode varchar(100) DEFAULT NULL,
            start_time datetime NOT NULL,
            end_time datetime NOT NULL,
            timezone varchar(50) NOT NULL DEFAULT 'Asia/Kolkata',
            capacity int(10) unsigned NOT NULL DEFAULT 0,
            status varchar(30) NOT NULL DEFAULT 'scheduled',
            recording_url text DEFAULT NULL,
            recording_passcode varchar(100) DEFAULT NULL,
            resources_json longtext DEFAULT NULL,
            cancellation_reason text DEFAULT NULL,
            cancelled_at datetime DEFAULT NULL,
            cancelled_by bigint(20) unsigned DEFAULT NULL,
            provider_metadata longtext DEFAULT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_status_start (status, start_time),
            KEY idx_program_batch (program_slug, batch_id),
            KEY idx_tutor (tutor_id)
        ) {$charsetCollate};";

        if ($this->executeSql($sqlSessions) === false) {
            throw new MigrationSqlException("Failed to create `{$tSessions}`: " . $this->wpdb->last_error);
        }

        // 2. cnm_live_session_registrations
        $sqlRegistrations = "CREATE TABLE IF NOT EXISTS {$tRegistrations} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            session_id bigint(20) unsigned NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            registered_at datetime NOT NULL,
            status varchar(30) NOT NULL DEFAULT 'registered',
            action_id varchar(100) NOT NULL,
            cancelled_at datetime DEFAULT NULL,
            metadata_json longtext DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_session_status (session_id, status),
            KEY idx_student_status (student_id, status),
            UNIQUE KEY uniq_session_student (session_id, student_id),
            UNIQUE KEY uniq_action (action_id)
        ) {$charsetCollate};";

        if ($this->executeSql($sqlRegistrations) === false) {
            throw new MigrationSqlException("Failed to create `{$tRegistrations}`: " . $this->wpdb->last_error);
        }

        // 3. cnm_live_session_attendance
        $sqlAttendance = "CREATE TABLE IF NOT EXISTS {$tAttendance} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            session_id bigint(20) unsigned NOT NULL,
            student_id bigint(20) unsigned NOT NULL,
            attended tinyint(1) NOT NULL DEFAULT 1,
            joined_at datetime DEFAULT NULL,
            left_at datetime DEFAULT NULL,
            duration_minutes int(10) unsigned DEFAULT NULL,
            marked_by bigint(20) unsigned NOT NULL,
            marked_at datetime NOT NULL,
            notes text DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_session_student (session_id, student_id),
            KEY idx_session_attended (session_id, attended),
            UNIQUE KEY uniq_session_student_att (session_id, student_id)
        ) {$charsetCollate};";

        if ($this->executeSql($sqlAttendance) === false) {
            throw new MigrationSqlException("Failed to create `{$tAttendance}`: " . $this->wpdb->last_error);
        }
    }

    public function down(): void {
        global $wpdb;
        $wpdb->query("DROP TABLE IF EXISTS " . $this->prefix('cnm_live_session_attendance'));
        $wpdb->query("DROP TABLE IF EXISTS " . $this->prefix('cnm_live_session_registrations'));
        $wpdb->query("DROP TABLE IF EXISTS " . $this->prefix('cnm_live_sessions'));
    }
}
