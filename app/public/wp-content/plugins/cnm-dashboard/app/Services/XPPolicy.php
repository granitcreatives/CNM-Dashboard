<?php
namespace CNM\Dashboard\Services;

/**
 * Centralized XP Policy defining static award points and progression/validation conditions.
 */
class XPPolicy {
    public const FOCUS_SESSION = 100;
    public const DAILY_MISSION = 150;
    public const ALL_CORE_MISSIONS_BONUS = 350;
    public const STUDY_PLANNER = 50;
    public const BRAINDUMP = 20;
    public const TEST = 150;
    public const WEAKNESS_RESOLUTION = 200;
    public const STREAK_MILESTONE = 300;
    public const RISE_MORNING = 10;
    public const RISE_STUDY = 10;
    public const RISE_EVENING = 10;

    /**
     * Check if a brain dump submission is meaningful to prevent XP farming.
     *
     * @param string $content
     * @return bool
     */
    public static function isMeaningfulBrainDump(string $content): bool {
        $words = preg_split('/\s+/', trim($content));
        $wordCount = count(array_filter($words));
        return $wordCount >= 15;
    }
}
