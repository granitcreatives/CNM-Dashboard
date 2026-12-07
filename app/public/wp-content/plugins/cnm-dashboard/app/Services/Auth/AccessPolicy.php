<?php
namespace CNM\Dashboard\Services\Auth;

/**
 * Access Policy
 *
 * Defines authoritative mapping between tools/resources/endpoints and the 5 core LMS programs:
 * REWIRE, REFOCUS, RISE, RECONNECT, REINFORCE (+ FULL_CNM).
 *
 * Distinguishes product-protected tools from basic account/onboarding functions and shared dashboard summaries.
 * Fails closed on unknown resources.
 */
class AccessPolicy {
    public const PRODUCT_REWIRE    = 'rewire';
    public const PRODUCT_REFOCUS   = 'refocus';
    public const PRODUCT_RISE      = 'rise';
    public const PRODUCT_RECONNECT = 'reconnect';
    public const PRODUCT_REINFORCE = 'reinforce';
    public const PRODUCT_FULL_CNM  = 'full_cnm';

    /**
     * All recognized product codes.
     */
    public const ALL_PRODUCTS = [
        self::PRODUCT_REWIRE,
        self::PRODUCT_REFOCUS,
        self::PRODUCT_RISE,
        self::PRODUCT_RECONNECT,
        self::PRODUCT_REINFORCE,
        self::PRODUCT_FULL_CNM,
    ];

    /**
     * Confirmed active products with established definitions across the 5 programs.
     * - RECONNECT: Conceptual learning through uploaded video lectures, PDFs, notes, explanations.
     * - REINFORCE: Problem-solving through solution videos, exercises, practice sets, tests, worked solutions.
     * - REWIRE: Cognitive workouts, identity audit, bug tracker, win vault, reset engine.
     * - REFOCUS: Execution, power planner, study sessions, daily missions, mock autopsy.
     * - RISE: Diagnostic intelligence, readiness meter, test scoring, weakness radar, rank predictor.
     * - FULL_CNM: Universal umbrella access across all programs.
     */
    public const CONFIRMED_PRODUCTS = [
        self::PRODUCT_RECONNECT,
        self::PRODUCT_REINFORCE,
        self::PRODUCT_REWIRE,
        self::PRODUCT_REFOCUS,
        self::PRODUCT_RISE,
        self::PRODUCT_FULL_CNM,
    ];

    /**
     * Always-free subtools available pre- and post-trial without active subscription.
     */
    public const ALWAYS_FREE_SUBTOOLS = [
        'rewire_reset',
        'today_view',
        'support_hub',
    ];

    /**
     * Subtools unlocked during the 7-day free trial.
     * Saved data remains visible in read-only mode after trial expiration.
     */
    public const TRIAL_INCLUDED_SUBTOOLS = [
        'refocus_home',
        'rank_snapshot',
        'daily_missions',
        'focus_blocks',
        'progress_wins',
        'rewire_mvd',
        'reconnect_starter',
        'reconnect_library_preview',
        'reinforce_starter',
        'reinforce_resources_preview',
        'rise_home_preview',
        'rise_exam_plan_preview',
    ];

    /**
     * Advanced subtools requiring active Pro entitlement (Individual program Pro or All-5R Pro Pass).
     */
    public const PRO_ONLY_SUBTOOLS = [
        'blueprint',
        'weekly_planner',
        'mock_autopsy',
        'weekly_review',
        'strategy_sessions',
        'rewire_logs',
        'rewire_contracts',
        'reconnect_full_course',
        'reconnect_revisit',
        'reconnect_doubts',
        'reinforce_map',
        'reinforce_drills',
        'reinforce_reassessments',
        'reinforce_doubts',
        'rise_cockpit',
        'rise_analytics',
        'rise_autopsy',
        'live_sessions_join',
    ];

    /**
     * Unconfirmed / future products without established definitions in the current codebase.
     * All five CNM core programs now have confirmed definitions.
     */
    public const UNRESOLVED_PROGRAMS = [];

    /**
     * Explicit map of tool identifiers to product codes.
     * Evidence-based:
     * - REWIRE: Identity Audit, Win Vault (rewire), Bug Tracker, Power Zone, Reset Engine, Emergency Mode, Operator Profile, Progress Radar, Mission Launch.
     * - REFOCUS: Rank Snapshot, Power Planner, Study Planner, Daily Missions, Focus Block, Focus Session, Win Vault (refocus), 90 Day Blueprint, Mock Autopsy, Review Queue, Streak Engine, Confidence Dashboard, Rank XP.
     * - RISE: Brain Dump, RISE Score, Readiness Meter, Exam Readiness, Fear Deconstructor, Panic Detector, RISE Card.
     *
     * Note: RECONNECT and REINFORCE have no confirmed tool implementations and are unresolved (fail closed).
     * Unknown tool keys are NOT in this map and will fail closed (return null).
     */
    protected static array $toolMap = [
        // --- REWIRE ---
        'identity_audit'        => self::PRODUCT_REWIRE,
        'win_vault_rewire'      => self::PRODUCT_REWIRE,
        'bug_tracker'           => self::PRODUCT_REWIRE,
        'power_zone'            => self::PRODUCT_REWIRE,
        'reset_engine'          => self::PRODUCT_REWIRE,
        'rewire_reset'          => self::PRODUCT_REWIRE,
        'emergency_mode'        => self::PRODUCT_REWIRE,
        'rewire_emergency'      => self::PRODUCT_REWIRE,
        'operator_profile'      => self::PRODUCT_REWIRE,
        'progress_radar'        => self::PRODUCT_REWIRE,
        'mission_launch'        => self::PRODUCT_REWIRE,
        'rewire_mission_launch' => self::PRODUCT_REWIRE,
        'rewire'                => self::PRODUCT_REWIRE,

        // --- REFOCUS ---
        'rank_snapshot'        => self::PRODUCT_REFOCUS,
        'power_planner'        => self::PRODUCT_REFOCUS,
        'study_planner'        => self::PRODUCT_REFOCUS,
        'daily_missions'       => self::PRODUCT_REFOCUS,
        'focus_blocks'         => self::PRODUCT_REFOCUS,
        'focus_block'          => self::PRODUCT_REFOCUS,
        'refocus'              => self::PRODUCT_REFOCUS,
        'focus_session'        => self::PRODUCT_REFOCUS,
        'win_vault'            => self::PRODUCT_REFOCUS,
        'win_vault_refocus'    => self::PRODUCT_REFOCUS,
        '90_day_blueprint'     => self::PRODUCT_REFOCUS,
        'blueprint'            => self::PRODUCT_REFOCUS,
        'mock_autopsy'         => self::PRODUCT_REFOCUS,
        'weekly_review'        => self::PRODUCT_REFOCUS,
        'strategy_sessions'    => self::PRODUCT_REFOCUS,
        'strategy_session'     => self::PRODUCT_REFOCUS,
        'progress_wins'        => self::PRODUCT_REFOCUS,
        'review_queue'         => self::PRODUCT_REFOCUS,
        'streak_engine'        => self::PRODUCT_REFOCUS,
        'confidence_dashboard' => self::PRODUCT_REFOCUS,
        'rank_xp'              => self::PRODUCT_REFOCUS,

        // --- RISE ---
        'brain_dump'         => self::PRODUCT_RISE,
        'rise_brain_dump'    => self::PRODUCT_RISE,
        'rise_score'         => self::PRODUCT_RISE,
        'readiness_meter'    => self::PRODUCT_RISE,
        'exam_readiness'     => self::PRODUCT_RISE,
        'fear_deconstructor' => self::PRODUCT_RISE,
        'rise_fear'          => self::PRODUCT_RISE,
        'panic_detector'     => self::PRODUCT_RISE,
        'rise_panic'         => self::PRODUCT_RISE,
        'rise_card'          => self::PRODUCT_RISE,
        'rise'               => self::PRODUCT_RISE,
    ];

    /**
     * Explicit allowlist of tool identifiers visible to verified parents.
     * Strictly excludes private reflections and sensitive behavioural records:
     * - Excluded: identity_audit, brain_dump, fear_deconstructor, panic_detector, reset_engine, bug_tracker, operator_profile.
     */
    protected static array $parentVisibleAllowlist = [
        'overview',
        'dashboard',
        'progress_radar',
        'rank_snapshot',
        'blueprint',
        '90_day_blueprint',
        'power_planner',
        'study_planner',
        'mock_autopsy',
        'review_queue',
        'readiness_meter',
        'exam_readiness',
        'daily_missions',
        'focus_blocks',
        'weekly_review',
        'strategy_sessions',
        'progress_wins',
    ];

    /**
     * Map a tool type identifier to its required product entitlement code.
     *
     * @param string $toolType
     * @return string|null Returns the product code, or null if unmapped (fail-closed).
     */
    public static function mapToolToProduct(string $toolType): ?string {
        $normalized = strtolower(trim($toolType));
        if (isset(self::$toolMap[$normalized])) {
            return self::$toolMap[$normalized];
        }

        return null;
    }

    /**
     * Check if a program is unconfirmed / unresolved.
     *
     * @param string $program
     * @return bool
     */
    public static function isUnresolvedProgram(string $program): bool {
        return in_array(strtolower(trim($program)), self::UNRESOLVED_PROGRAMS, true);
    }

    /**
     * Check if a program code is recognized and confirmed active.
     *
     * @param string $program
     * @return bool
     */
    public static function isConfirmedProduct(string $program): bool {
        return in_array(strtolower(trim($program)), self::CONFIRMED_PRODUCTS, true);
    }

    /**
     * Check if a product code is a recognized LMS product code.
     *
     * @param string $program
     * @return bool
     */
    public static function isRecognizedProduct(string $program): bool {
        return in_array(strtolower(trim($program)), self::ALL_PRODUCTS, true);
    }

    /**
     * Check if a tool is explicitly permitted for parent visibility.
     *
     * @param string $toolType
     * @return bool
     */
    public static function isParentVisible(string $toolType): bool {
        return in_array(strtolower(trim($toolType)), self::$parentVisibleAllowlist, true);
    }

    /**
     * Get the full parent-visible allowlist.
     *
     * @return array
     */
    public static function getParentVisibleAllowlist(): array {
        return self::$parentVisibleAllowlist;
    }

    /**
     * Check if a resource/action is part of the basic account/onboarding/shared shell.
     * Shared summaries do not require a single specific product entitlement, but their sub-cards
     * must still filter content based on active entitlements.
     *
     * @param string $identifier
     * @return bool
     */
    public static function isSharedOrCore(string $identifier): bool {
        $core = [
            'dashboard',
            'overview',
            'journey',
            'recommendation',
            'onboarding',
            'login',
            'register',
            'forgot-password',
            'logout',
        ];

        return in_array(strtolower(trim($identifier)), $core, true);
    }

    /**
     * Get all mapped tools for a specific product.
     *
     * @param string $product
     * @return array
     */
    public static function getToolsForProduct(string $product): array {
        $normalized = strtolower(trim($product));
        $tools = [];
        foreach (self::$toolMap as $tool => $p) {
            if ($p === $normalized) {
                $tools[] = $tool;
            }
        }
        return $tools;
    }
}
