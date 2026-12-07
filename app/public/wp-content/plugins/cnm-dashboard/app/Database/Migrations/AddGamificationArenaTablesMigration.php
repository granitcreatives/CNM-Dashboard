<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration: Add Gamification Arena Tables (Leaderboards, Weekly Seasons, Badges, Quests).
 * Strictly additive; zero mutations to existing academic tables or protected rows.
 */
class AddGamificationArenaTablesMigration extends AbstractMigration
{
    public function getVersion(): string
    {
        return '8.27.0';
    }

    public function getDescription(): string
    {
        return 'Create cohort leaderboard seasons/entries, student badges, and daily/weekly quests tables for Dual Dashboard Rank Arena.';
    }

    public function isInstalled(): bool
    {
        global $wpdb;
        $tables = [
            $wpdb->prefix . 'cnm_leaderboard_seasons',
            $wpdb->prefix . 'cnm_leaderboard_entries',
            $wpdb->prefix . 'cnm_student_badges',
            $wpdb->prefix . 'cnm_quests',
        ];
        foreach ($tables as $t) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
                return false;
            }
        }
        return true;
    }

    public function up(): void
    {
        global $wpdb;
        $charsetCollate = $wpdb->get_charset_collate();

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        $tSeasons = $wpdb->prefix . 'cnm_leaderboard_seasons';
        $tEntries = $wpdb->prefix . 'cnm_leaderboard_entries';
        $tBadges  = $wpdb->prefix . 'cnm_student_badges';
        $tQuests  = $wpdb->prefix . 'cnm_quests';

        $sqlSeasons = "CREATE TABLE {$tSeasons} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            season_key VARCHAR(24) NOT NULL,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_season_key (season_key),
            KEY idx_status (status)
        ) {$charsetCollate};";

        $sqlEntries = "CREATE TABLE {$tEntries} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            season_id BIGINT(20) UNSIGNED NOT NULL,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            exam_track VARCHAR(16) NOT NULL DEFAULT 'jee',
            league_tier VARCHAR(20) NOT NULL DEFAULT 'bronze',
            pod_id INT(11) UNSIGNED NOT NULL DEFAULT 1,
            weekly_xp INT(11) NOT NULL DEFAULT 0,
            focus_minutes INT(11) NOT NULL DEFAULT 0,
            bugs_squashed INT(11) NOT NULL DEFAULT 0,
            streak_days INT(11) NOT NULL DEFAULT 0,
            privacy_mode VARCHAR(16) NOT NULL DEFAULT 'callsign',
            final_rank INT(11) DEFAULT NULL,
            promotion_outcome VARCHAR(20) DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_season_student (season_id, student_id),
            KEY idx_pod_xp (season_id, exam_track, league_tier, pod_id, weekly_xp),
            KEY idx_pod_focus (season_id, exam_track, league_tier, pod_id, focus_minutes),
            KEY idx_pod_bugs (season_id, exam_track, league_tier, pod_id, bugs_squashed)
        ) {$charsetCollate};";

        $sqlBadges = "CREATE TABLE {$tBadges} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            badge_key VARCHAR(48) NOT NULL,
            tier VARCHAR(20) NOT NULL DEFAULT 'bronze',
            xp_bonus_awarded INT(11) NOT NULL DEFAULT 0,
            earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_badge (student_id, badge_key, tier),
            KEY idx_student (student_id)
        ) {$charsetCollate};";

        $sqlQuests = "CREATE TABLE {$tQuests} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            student_id BIGINT(20) UNSIGNED NOT NULL,
            quest_scope VARCHAR(16) NOT NULL DEFAULT 'daily',
            period_key VARCHAR(24) NOT NULL,
            quest_key VARCHAR(48) NOT NULL,
            target_count INT(11) NOT NULL DEFAULT 1,
            current_count INT(11) NOT NULL DEFAULT 0,
            reward_xp INT(11) NOT NULL DEFAULT 50,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            completed_at DATETIME DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY uq_student_quest (student_id, quest_scope, period_key, quest_key),
            KEY idx_student_period (student_id, quest_scope, period_key)
        ) {$charsetCollate};";

        dbDelta($sqlSeasons);
        dbDelta($sqlEntries);
        dbDelta($sqlBadges);
        dbDelta($sqlQuests);
    }

    public function down(): void
    {
        // Additive schema migration; preserve student progression data on rollback.
    }
}
