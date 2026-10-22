<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating Course Catalogue, Section, Lesson, and Lecture Progress tables:
 * - wp_cnm_courses: Course catalogue linked to product entitlements
 * - wp_cnm_course_sections: Course section groupings
 * - wp_cnm_course_lessons: Individual lectures with media references and publication statuses
 * - wp_cnm_lecture_progress: Student lecture playback progress, resume positions, and idempotent completion state
 */
class AddCourseAndLectureTablesMigration extends AbstractMigration {
    /**
     * Target database schema version.
     *
     * @return string
     */
    public function getVersion(): string {
        return '8.0.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_courses',
        'cnm_course_sections',
        'cnm_course_lessons',
        'cnm_lecture_progress',
    ];

    /**
     * Required columns postcondition.
     */
    protected array $requiredColumns = [
        'cnm_courses' => [
            'id',
            'slug',
            'title',
            'description',
            'product_code',
            'status',
            'sort_order',
            'completion_threshold_pct',
            'created_by',
            'created_at',
            'updated_at',
        ],
        'cnm_course_sections' => [
            'id',
            'course_id',
            'title',
            'description',
            'sort_order',
            'created_at',
            'updated_at',
        ],
        'cnm_course_lessons' => [
            'id',
            'course_id',
            'section_id',
            'slug',
            'title',
            'description',
            'media_provider',
            'media_reference',
            'duration_seconds',
            'sort_order',
            'status',
            'completion_threshold_pct',
            'created_at',
            'updated_at',
        ],
        'cnm_lecture_progress' => [
            'id',
            'student_id',
            'course_id',
            'lesson_id',
            'last_position_seconds',
            'furthest_position_seconds',
            'duration_seconds',
            'progress_percent',
            'is_completed',
            'completed_at',
            'completion_action_id',
            'play_count',
            'last_played_at',
            'client_telemetry',
            'created_at',
            'updated_at',
        ],
    ];

    /**
     * Explicit column definitions postcondition covering type, nullability, and defaults.
     */
    protected array $requiredColumnDefinitions = [
        'cnm_courses' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'slug' => ['type' => 'varchar(100)', 'nullable' => false],
            'title' => ['type' => 'varchar(255)', 'nullable' => false],
            'description' => ['type' => 'text', 'nullable' => true],
            'product_code' => ['type' => 'varchar(50)', 'nullable' => false],
            'status' => ['type' => 'varchar(20)', 'nullable' => false, 'default' => 'draft'],
            'sort_order' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'completion_threshold_pct' => ['type' => 'int', 'nullable' => false, 'default' => '85'],
            'created_by' => ['type' => 'bigint unsigned', 'nullable' => false, 'default' => '0'],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_course_sections' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'course_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'title' => ['type' => 'varchar(255)', 'nullable' => false],
            'description' => ['type' => 'text', 'nullable' => true],
            'sort_order' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_course_lessons' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'course_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'section_id' => ['type' => 'bigint unsigned', 'nullable' => false, 'default' => '0'],
            'slug' => ['type' => 'varchar(100)', 'nullable' => false],
            'title' => ['type' => 'varchar(255)', 'nullable' => false],
            'description' => ['type' => 'text', 'nullable' => true],
            'media_provider' => ['type' => 'varchar(50)', 'nullable' => false, 'default' => 'local_fixture'],
            'media_reference' => ['type' => 'varchar(255)', 'nullable' => false],
            'duration_seconds' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'sort_order' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'status' => ['type' => 'varchar(20)', 'nullable' => false, 'default' => 'draft'],
            'completion_threshold_pct' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
        'cnm_lecture_progress' => [
            'id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'student_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'course_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'lesson_id' => ['type' => 'bigint unsigned', 'nullable' => false],
            'last_position_seconds' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'furthest_position_seconds' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'duration_seconds' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'progress_percent' => ['type' => 'decimal(5,2)', 'nullable' => false, 'default' => '0.00'],
            'is_completed' => ['type' => 'tinyint(1)', 'nullable' => false, 'default' => '0'],
            'completed_at' => ['type' => 'datetime', 'nullable' => true],
            'completion_action_id' => ['type' => 'varchar(100)', 'nullable' => true],
            'play_count' => ['type' => 'int', 'nullable' => false, 'default' => '0'],
            'last_played_at' => ['type' => 'datetime', 'nullable' => true],
            'client_telemetry' => ['type' => 'longtext', 'nullable' => true],
            'created_at' => ['type' => 'datetime', 'nullable' => false],
            'updated_at' => ['type' => 'datetime', 'nullable' => false],
        ],
    ];

    /**
     * Required indexes postcondition.
     */
    protected array $requiredIndexes = [
        'cnm_courses' => [
            'PRIMARY',
            'uq_course_slug',
            'idx_product_code',
            'idx_status_order',
        ],
        'cnm_course_sections' => [
            'PRIMARY',
            'idx_course_sort',
        ],
        'cnm_course_lessons' => [
            'PRIMARY',
            'uq_course_lesson_slug',
            'idx_section_sort',
            'idx_course_status_sort',
        ],
        'cnm_lecture_progress' => [
            'PRIMARY',
            'uq_student_lesson',
            'idx_student_course',
            'idx_completion_action',
        ],
    ];

    /**
     * Explicit index definitions postcondition asserting uniqueness and ordered columns.
     */
    protected array $requiredIndexDefinitions = [
        'cnm_courses' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'uq_course_slug' => [
                'unique' => true,
                'columns' => ['slug'],
            ],
            'idx_product_code' => [
                'unique' => false,
                'columns' => ['product_code'],
            ],
            'idx_status_order' => [
                'unique' => false,
                'columns' => ['status', 'sort_order'],
            ],
        ],
        'cnm_course_sections' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'idx_course_sort' => [
                'unique' => false,
                'columns' => ['course_id', 'sort_order'],
            ],
        ],
        'cnm_course_lessons' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'uq_course_lesson_slug' => [
                'unique' => true,
                'columns' => ['course_id', 'slug'],
            ],
            'idx_section_sort' => [
                'unique' => false,
                'columns' => ['section_id', 'sort_order'],
            ],
            'idx_course_status_sort' => [
                'unique' => false,
                'columns' => ['course_id', 'status', 'sort_order'],
            ],
        ],
        'cnm_lecture_progress' => [
            'PRIMARY' => [
                'unique' => true,
                'columns' => ['id'],
            ],
            'uq_student_lesson' => [
                'unique' => true,
                'columns' => ['student_id', 'lesson_id'],
            ],
            'idx_student_course' => [
                'unique' => false,
                'columns' => ['student_id', 'course_id'],
            ],
            'idx_completion_action' => [
                'unique' => false,
                'columns' => ['completion_action_id'],
            ],
        ],
    ];

    /**
     * Run migration forward updates with checked execution.
     *
     * @return void
     */
    public function up(): void {
        $charset_collate = $this->wpdb->get_charset_collate();

        $table_courses = $this->wpdb->prefix . 'cnm_courses';
        $sql_courses = "CREATE TABLE {$table_courses} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            slug VARCHAR(100) NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            product_code VARCHAR(50) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            sort_order INT NOT NULL DEFAULT 0,
            completion_threshold_pct INT NOT NULL DEFAULT 85,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_course_slug (slug),
            KEY idx_product_code (product_code),
            KEY idx_status_order (status, sort_order)
        ) {$charset_collate};";
        $this->executeDelta($sql_courses);

        $table_sections = $this->wpdb->prefix . 'cnm_course_sections';
        $sql_sections = "CREATE TABLE {$table_sections} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            course_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_course_sort (course_id, sort_order)
        ) {$charset_collate};";
        $this->executeDelta($sql_sections);

        $table_lessons = $this->wpdb->prefix . 'cnm_course_lessons';
        $sql_lessons = "CREATE TABLE {$table_lessons} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            course_id BIGINT UNSIGNED NOT NULL,
            section_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            slug VARCHAR(100) NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            media_provider VARCHAR(50) NOT NULL DEFAULT 'local_fixture',
            media_reference VARCHAR(255) NOT NULL,
            duration_seconds INT NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            completion_threshold_pct INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_course_lesson_slug (course_id, slug),
            KEY idx_section_sort (section_id, sort_order),
            KEY idx_course_status_sort (course_id, status, sort_order)
        ) {$charset_collate};";
        $this->executeDelta($sql_lessons);

        $table_progress = $this->wpdb->prefix . 'cnm_lecture_progress';
        $sql_progress = "CREATE TABLE {$table_progress} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT UNSIGNED NOT NULL,
            course_id BIGINT UNSIGNED NOT NULL,
            lesson_id BIGINT UNSIGNED NOT NULL,
            last_position_seconds INT NOT NULL DEFAULT 0,
            furthest_position_seconds INT NOT NULL DEFAULT 0,
            duration_seconds INT NOT NULL DEFAULT 0,
            progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            is_completed TINYINT(1) NOT NULL DEFAULT 0,
            completed_at DATETIME NULL,
            completion_action_id VARCHAR(100) NULL,
            play_count INT NOT NULL DEFAULT 0,
            last_played_at DATETIME NULL,
            client_telemetry LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_student_lesson (student_id, lesson_id),
            KEY idx_student_course (student_id, course_id),
            KEY idx_completion_action (completion_action_id)
        ) {$charset_collate};";
        $this->executeDelta($sql_progress);
    }

    /**
     * Rollback migration.
     *
     * @return void
     */
    public function down(): void {
        $prefix = $this->wpdb->prefix;
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_lecture_progress;");
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_course_lessons;");
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_course_sections;");
        $this->executeSql("DROP TABLE IF EXISTS {$prefix}cnm_courses;");
    }
}
