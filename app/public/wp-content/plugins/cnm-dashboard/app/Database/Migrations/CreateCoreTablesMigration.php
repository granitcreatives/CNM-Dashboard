<?php
namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration creating all core custom database tables.
 */
class CreateCoreTablesMigration extends AbstractMigration {
    /**
     * Get the version this migration targets.
     *
     * @return string
     */
    public function getVersion(): string {
        return '1.0.0';
    }

    /**
     * Required tables postcondition.
     */
    protected array $requiredTables = [
        'cnm_academic_subjects',
        'cnm_academic_topics',
        'cnm_academic_sub_topics',
        'cnm_parent_student_mappings',
        'cnm_test_records',
        'cnm_test_scores',
        'cnm_focus_sessions',
        'cnm_telemetry_logs',
        'cnm_brain_dumps',
        'cnm_brain_dump_aggregates',
        'cnm_readiness_states',
        'cnm_exam_readiness',
        'cnm_fear_deconstructor',
        'cnm_rank_states',
        'cnm_weakness_nodes',
        'cnm_daily_missions',
        'cnm_streaks',
        'cnm_readiness_history',
        'cnm_rank_history',
        'cnm_weakness_history',
        'cnm_daily_missions_history',
        'cnm_goals',
        'cnm_notifications',
    ];

    /**
     * Run migrations.
     *
     * @return void
     */
    public function up(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // 1. cnm_academic_subjects
        $table_subjects = $wpdb->prefix . 'cnm_academic_subjects';
        $sql_subjects = "CREATE TABLE {$table_subjects} (
            subject_id int(11) NOT NULL AUTO_INCREMENT,
            subject_name varchar(100) NOT NULL,
            PRIMARY KEY  (subject_id),
            UNIQUE KEY uq_subject_name (subject_name)
        ) {$charset_collate};";

        // 2. cnm_academic_topics
        $table_topics = $wpdb->prefix . 'cnm_academic_topics';
        $sql_topics = "CREATE TABLE {$table_topics} (
            topic_id int(11) NOT NULL AUTO_INCREMENT,
            subject_id int(11) NOT NULL,
            topic_name varchar(100) NOT NULL,
            PRIMARY KEY  (topic_id)
        ) {$charset_collate};";

        // 3. cnm_academic_sub_topics
        $table_sub_topics = $wpdb->prefix . 'cnm_academic_sub_topics';
        $sql_sub_topics = "CREATE TABLE {$table_sub_topics} (
            sub_topic_id int(11) NOT NULL AUTO_INCREMENT,
            topic_id int(11) NOT NULL,
            sub_topic_name varchar(100) NOT NULL,
            PRIMARY KEY  (sub_topic_id)
        ) {$charset_collate};";

        // 4. cnm_parent_student_mappings
        $table_mappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        $sql_mappings = "CREATE TABLE {$table_mappings} (
            mapping_id int(11) NOT NULL AUTO_INCREMENT,
            parent_id bigint(20) NOT NULL,
            student_id bigint(20) NOT NULL,
            relationship_type varchar(50) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (mapping_id),
            UNIQUE KEY uq_parent_student (parent_id, student_id)
        ) {$charset_collate};";

        // 5. cnm_test_records
        $table_test_records = $wpdb->prefix . 'cnm_test_records';
        $sql_test_records = "CREATE TABLE {$table_test_records} (
            test_id int(11) NOT NULL AUTO_INCREMENT,
            test_name varchar(255) NOT NULL,
            sub_topic_id int(11) NOT NULL,
            total_score int(11) NOT NULL,
            PRIMARY KEY  (test_id)
        ) {$charset_collate};";

        // 6. cnm_test_scores
        $table_test_scores = $wpdb->prefix . 'cnm_test_scores';
        $sql_test_scores = "CREATE TABLE {$table_test_scores} (
            score_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            test_id int(11) NOT NULL,
            score_percentage decimal(5,2) NOT NULL,
            incorrect_sub_topics text DEFAULT NULL,
            submitted_at datetime NOT NULL,
            PRIMARY KEY  (score_id)
        ) {$charset_collate};";

        // 7. cnm_focus_sessions
        $table_focus_sessions = $wpdb->prefix . 'cnm_focus_sessions';
        $sql_focus_sessions = "CREATE TABLE {$table_focus_sessions} (
            session_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            sub_topic_id int(11) NOT NULL,
            duration_seconds int(11) NOT NULL,
            pause_count int(11) NOT NULL,
            distraction_count int(11) NOT NULL,
            focus_ratio decimal(5,2) NOT NULL,
            completed_at datetime NOT NULL,
            PRIMARY KEY  (session_id),
            KEY idx_student_completion (student_id, completed_at)
        ) {$charset_collate};";

        // 8. cnm_telemetry_logs
        $table_telemetry = $wpdb->prefix . 'cnm_telemetry_logs';
        $sql_telemetry = "CREATE TABLE {$table_telemetry} (
            log_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            event_type varchar(100) NOT NULL,
            event_payload text NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (log_id),
            KEY idx_student_event (student_id, event_type(20), created_at)
        ) {$charset_collate};";

        // 9. cnm_brain_dumps
        $table_dump_logs = $wpdb->prefix . 'cnm_brain_dumps';
        $sql_dump_logs = "CREATE TABLE {$table_dump_logs} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            subject varchar(100) DEFAULT '',
            chapter varchar(150) DEFAULT '',
            dump_category varchar(100) DEFAULT 'Concepts',
            reflection text NOT NULL,
            reflection_text text NOT NULL,
            stress_level varchar(50) DEFAULT 'Medium',
            recall_confidence int(11) DEFAULT 4,
            recall_score int(11) DEFAULT 70,
            energy_level int(11) DEFAULT 3,
            mood_level int(11) DEFAULT 3,
            logged_at datetime NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_dump (student_id, logged_at)
        ) {$charset_collate};";

        // 10. cnm_brain_dump_aggregates
        $table_dump_aggregates = $wpdb->prefix . 'cnm_brain_dump_aggregates';
        $sql_dump_aggregates = "CREATE TABLE {$table_dump_aggregates} (
            aggregate_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            stress_level varchar(50) NOT NULL,
            motivation_trend varchar(50) NOT NULL,
            emotional_health_status varchar(50) NOT NULL,
            analyzed_at datetime NOT NULL,
            PRIMARY KEY  (aggregate_id)
        ) {$charset_collate};";

        // 11. cnm_readiness_states
        $table_readiness = $wpdb->prefix . 'cnm_readiness_states';
        $sql_readiness = "CREATE TABLE {$table_readiness} (
            student_id bigint(20) NOT NULL,
            readiness_score int(11) NOT NULL,
            readiness_state varchar(50) NOT NULL,
            driving_factors text NOT NULL,
            last_calculated_at datetime NOT NULL,
            PRIMARY KEY  (student_id)
        ) {$charset_collate};";

        // 11b. cnm_exam_readiness
        $table_exam_readiness = $wpdb->prefix . 'cnm_exam_readiness';
        $sql_exam_readiness = "CREATE TABLE {$table_exam_readiness} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            subject varchar(100) NOT NULL,
            chapter varchar(150) DEFAULT '',
            syllabus_completion int(11) DEFAULT 50,
            confidence int(11) DEFAULT 5,
            questions_solved int(11) DEFAULT 0,
            accuracy int(11) DEFAULT 50,
            revision_count int(11) DEFAULT 0,
            mock_attempted varchar(10) DEFAULT 'No',
            mock_score int(11) DEFAULT 0,
            time_management int(11) DEFAULT 5,
            concept_clarity int(11) DEFAULT 5,
            stress_level int(11) DEFAULT 3,
            weak_topic text DEFAULT '',
            readiness_score int(11) DEFAULT 50,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_subj (student_id, subject)
        ) {$charset_collate};";

        // 11c. cnm_fear_deconstructor
        $table_fear_deconstructor = $wpdb->prefix . 'cnm_fear_deconstructor';
        $sql_fear_deconstructor = "CREATE TABLE {$table_fear_deconstructor} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            primary_fear varchar(100) NOT NULL DEFAULT 'Fear of Failure',
            fear_score int(11) NOT NULL DEFAULT 72,
            mental_energy_lost int(11) NOT NULL DEFAULT 35,
            confidence_loss int(11) NOT NULL DEFAULT 28,
            fear_dimensions text,
            top_triggers text,
            hidden_beliefs text,
            recovery_status text,
            ai_diagnosis text,
            custom_fear text,
            ai_reflection text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_created (student_id, created_at)
        ) {$charset_collate};";

        // 12. cnm_rank_states
        $table_ranks = $wpdb->prefix . 'cnm_rank_states';
        $sql_ranks = "CREATE TABLE {$table_ranks} (
            student_id bigint(20) NOT NULL,
            predicted_rank varchar(50) NOT NULL,
            preparation_tier varchar(50) NOT NULL,
            potential_rank varchar(50) NOT NULL,
            potential_tier varchar(50) NOT NULL,
            progress_percentage int(11) NOT NULL,
            trajectory varchar(50) NOT NULL,
            last_calculated_at datetime NOT NULL,
            PRIMARY KEY  (student_id)
        ) {$charset_collate};";

        // 13. cnm_weakness_nodes
        $table_weaknesses = $wpdb->prefix . 'cnm_weakness_nodes';
        $sql_weaknesses = "CREATE TABLE {$table_weaknesses} (
            node_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            sub_topic_id int(11) NOT NULL,
            gravity int(11) NOT NULL,
            node_status varchar(50) NOT NULL,
            last_incorrect_at datetime NOT NULL,
            PRIMARY KEY  (node_id),
            KEY idx_student_status_subtopic (student_id, node_status(15), sub_topic_id)
        ) {$charset_collate};";

        // 14. cnm_daily_missions
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $sql_missions = "CREATE TABLE {$table_missions} (
            student_id bigint(20) NOT NULL,
            mission_slot int(11) NOT NULL,
            mission_title varchar(255) NOT NULL,
            mission_category varchar(50) NOT NULL,
            xp_reward int(11) NOT NULL,
            is_completed tinyint(1) NOT NULL,
            assigned_date date NOT NULL,
            PRIMARY KEY  (student_id, mission_slot, assigned_date),
            KEY idx_student_date (student_id, assigned_date)
        ) {$charset_collate};";

        // 15. cnm_streaks
        $table_streaks = $wpdb->prefix . 'cnm_streaks';
        $sql_streaks = "CREATE TABLE {$table_streaks} (
            student_id bigint(20) NOT NULL,
            current_streak int(11) NOT NULL,
            freeze_tokens int(11) NOT NULL,
            is_frozen tinyint(1) NOT NULL,
            last_active_date date NOT NULL,
            PRIMARY KEY  (student_id)
        ) {$charset_collate};";

        // 16. cnm_readiness_history
        $table_readiness_history = $wpdb->prefix . 'cnm_readiness_history';
        $sql_readiness_history = "CREATE TABLE {$table_readiness_history} (
            history_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            readiness_score int(11) NOT NULL,
            logged_at datetime NOT NULL,
            PRIMARY KEY  (history_id),
            KEY idx_student_log_date (student_id, logged_at)
        ) {$charset_collate};";

        // 17. cnm_rank_history
        $table_rank_history = $wpdb->prefix . 'cnm_rank_history';
        $sql_rank_history = "CREATE TABLE {$table_rank_history} (
            history_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            predicted_rank varchar(50) NOT NULL,
            preparation_tier varchar(50) NOT NULL,
            logged_at datetime NOT NULL,
            PRIMARY KEY  (history_id),
            KEY idx_student_rank_date (student_id, logged_at)
        ) {$charset_collate};";

        // 18. cnm_weakness_history
        $table_weakness_history = $wpdb->prefix . 'cnm_weakness_history';
        $sql_weakness_history = "CREATE TABLE {$table_weakness_history} (
            history_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            sub_topic_id int(11) NOT NULL,
            duration_days_to_resolve int(11) NOT NULL,
            resolved_at datetime NOT NULL,
            PRIMARY KEY  (history_id)
        ) {$charset_collate};";

        // 19. cnm_daily_missions_history
        $table_missions_history = $wpdb->prefix . 'cnm_daily_missions_history';
        $sql_missions_history = "CREATE TABLE {$table_missions_history} (
            archive_id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            mission_title varchar(255) NOT NULL,
            mission_category varchar(50) NOT NULL,
            is_completed tinyint(1) NOT NULL,
            xp_reward int(11) NOT NULL,
            completed_at datetime NOT NULL,
            PRIMARY KEY  (archive_id)
        ) {$charset_collate};";

        // 20. cnm_goals
        $table_goals = $wpdb->prefix . 'cnm_goals';
        $sql_goals = "CREATE TABLE {$table_goals} (
            goal_id int(11) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            goal_title varchar(255) NOT NULL,
            target_value varchar(255) NOT NULL,
            goal_status varchar(50) NOT NULL,
            deadline date NOT NULL,
            PRIMARY KEY  (goal_id)
        ) {$charset_collate};";

        // 21. cnm_notifications
        $table_notifications = $wpdb->prefix . 'cnm_notifications';
        $sql_notifications = "CREATE TABLE {$table_notifications} (
            notification_id int(11) NOT NULL AUTO_INCREMENT,
            recipient_id bigint(20) NOT NULL,
            title varchar(255) NOT NULL,
            content text NOT NULL,
            status varchar(50) NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (notification_id)
        ) {$charset_collate};";

        // 22. cnm_fear_deconstructor
        $table_fear_deconstructor = $wpdb->prefix . 'cnm_fear_deconstructor';
        $sql_fear_deconstructor = "CREATE TABLE {$table_fear_deconstructor} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            student_id bigint(20) NOT NULL,
            primary_fear varchar(100) NOT NULL DEFAULT 'Fear of Failure',
            fear_score int(11) NOT NULL DEFAULT 72,
            mental_energy_lost int(11) NOT NULL DEFAULT 35,
            confidence_loss int(11) NOT NULL DEFAULT 28,
            fear_dimensions text,
            top_triggers text,
            hidden_beliefs text,
            recovery_status text,
            ai_diagnosis text,
            custom_fear text,
            ai_reflection text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY idx_student_created (student_id, created_at)
        ) {$charset_collate};";

        $this->executeDelta(
            $sql_subjects,
            $sql_topics,
            $sql_sub_topics,
            $sql_mappings,
            $sql_test_records,
            $sql_test_scores,
            $sql_focus_sessions,
            $sql_telemetry,
            $sql_dump_logs,
            $sql_dump_aggregates,
            $sql_readiness,
            $sql_ranks,
            $sql_weaknesses,
            $sql_missions,
            $sql_streaks,
            $sql_readiness_history,
            $sql_rank_history,
            $sql_weakness_history,
            $sql_missions_history,
            $sql_goals,
            $sql_notifications,
            $sql_fear_deconstructor
        );
    }

    /**
     * Rollback migrations.
     *
     * @return void
     */
    public function down(): void {
        $tables = [
            'cnm_notifications',
            'cnm_goals',
            'cnm_daily_missions_history',
            'cnm_weakness_history',
            'cnm_rank_history',
            'cnm_readiness_history',
            'cnm_streaks',
            'cnm_daily_missions',
            'cnm_weakness_nodes',
            'cnm_rank_states',
            'cnm_readiness_states',
            'cnm_brain_dump_aggregates',
            'cnm_brain_dump_logs',
            'cnm_telemetry_logs',
            'cnm_focus_sessions',
            'cnm_test_scores',
            'cnm_test_records',
            'cnm_parent_student_mappings',
            'cnm_academic_sub_topics',
            'cnm_academic_topics',
            'cnm_academic_subjects'
        ];

        foreach ($tables as $table) {
            $prefixed_table = $this->wpdb->prefix . $table;
            $this->executeSql("DROP TABLE IF EXISTS `{$prefixed_table}`;");
        }
    }
}
