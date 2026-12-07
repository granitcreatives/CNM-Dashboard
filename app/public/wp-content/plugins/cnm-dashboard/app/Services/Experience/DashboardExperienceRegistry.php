<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Experience;

/**
 * Authoritative Dual-Experience Registry (Simple Study Desk vs. Gamified Rank Arena).
 *
 * Maps every route, navigation item, page hero, tab, button, metric badge,
 * and empty state across CNM's 5R workspace onto one canonical data spine.
 *
 * Security & Copy-Safety Guarantees:
 * - Zero database writes on read.
 * - Zero demoralizing or banned strings in either mode.
 * - Zero raw OS emojis (inline SVG icons handled at component layer).
 */
class DashboardExperienceRegistry
{
    public const MODE_SIMPLE = 'simple';
    public const MODE_GAMIFIED = 'gamified';

    /**
     * Normalize mode string strictly to 'simple' or 'gamified'.
     */
    public static function normalizeMode(?string $mode): string
    {
        return strtolower(trim((string) $mode)) === self::MODE_GAMIFIED
            ? self::MODE_GAMIFIED
            : self::MODE_SIMPLE;
    }

    /**
     * Complete dual-mode lexicon keyed by semantic identifier.
     * Each key maps to ['simple' => '...', 'gamified' => '...'].
     *
     * @return array<string, array{simple: string, gamified: string}>
     */
    public static function getLexicon(): array
    {
        return [
            // --- Global Shell & Chrome ---
            'shell.workspace_label'       => ['simple' => 'STUDY DESK', 'gamified' => 'RANK ARENA · COMMAND OS'],
            'shell.reconnect_label'       => ['simple' => 'LEARN · CHAPTERS & LESSONS', 'gamified' => 'CONCEPT FORGE · SKILL TREE'],
            'shell.reinforce_label'       => ['simple' => 'PRACTICE · QUESTIONS & SETS', 'gamified' => 'TRAINING ARENA · SPEED DRILLS'],
            'shell.refocus_label'         => ['simple' => 'STUDY PLAN & TIMER', 'gamified' => 'STRATEGY HQ · COMMAND CENTER'],
            'shell.rewire_label'          => ['simple' => 'MISTAKE LOG & HABITS', 'gamified' => 'OPERATOR LAB · BUG TRACKER'],
            'shell.rise_label'            => ['simple' => 'MOCK TESTS', 'gamified' => 'BOSS ARENA · EXAM SIMULATOR'],
            'shell.arena_label'           => ['simple' => 'COHORT BENCHMARK', 'gamified' => 'RANK ARENA · WEEKLY LEAGUES'],
            'shell.search_placeholder'    => ['simple' => 'Search chapters or tools...', 'gamified' => 'Jump to quest, bug, or chapter...'],
            'shell.programs_btn'          => ['simple' => 'Study Tools', 'gamified' => 'Arsenal'],
            'shell.profile_btn'           => ['simple' => 'Profile', 'gamified' => 'Operator'],
            'shell.mentor_role'           => ['simple' => 'Your Mentor', 'gamified' => 'Strategy Coach'],
            'shell.back_dashboard'        => ['simple' => 'Back to Today', 'gamified' => 'Back to Command Center'],
            'shell.all_programs'          => ['simple' => 'All My Study Tools', 'gamified' => 'Full Arsenal & Loadout'],

            // --- Primary Sidebar Navigation ---
            'nav.today'                   => ['simple' => 'Today', 'gamified' => 'Command Center'],
            'nav.arena'                   => ['simple' => 'Cohort Benchmark', 'gamified' => 'Rank Arena & Leagues'],
            'nav.learn'                   => ['simple' => 'Learn', 'gamified' => 'Concept Forge'],
            'nav.practice'                => ['simple' => 'Practice', 'gamified' => 'Training Arena'],
            'nav.plan'                    => ['simple' => 'Study Plan & Timer', 'gamified' => 'Strategy HQ'],
            'nav.rewire'                  => ['simple' => 'Mistake Log & Habits', 'gamified' => 'Operator Lab'],
            'nav.rise'                    => ['simple' => 'Mock Tests', 'gamified' => 'Boss Arena'],
            'nav.sessions'                => ['simple' => 'Live Classes', 'gamified' => 'Live Squad Raids'],
            'nav.support'                 => ['simple' => 'Ask a Doubt', 'gamified' => 'Mentor Comms'],
            'nav.programs'                => ['simple' => 'My Study Tools', 'gamified' => 'My Arsenal'],

            // --- Mobile Bottom Nav ---
            'mob.today'                   => ['simple' => 'Today', 'gamified' => 'HQ'],
            'mob.arena'                   => ['simple' => 'Progress', 'gamified' => 'Arena'],
            'mob.concepts'                => ['simple' => 'Learn', 'gamified' => 'Forge'],
            'mob.practice'                => ['simple' => 'Practice', 'gamified' => 'Arena'],
            'mob.deepwork'                => ['simple' => 'Timer', 'gamified' => 'Reactor'],
            'mob.mindset'                 => ['simple' => 'Mistakes', 'gamified' => 'Bugs'],

            // --- RECONNECT Sub-Navigation & Headings ---
            'reconnect.nav.home'          => ['simple' => 'Learn Home', 'gamified' => 'Forge Home'],
            'reconnect.nav.chapter_map'   => ['simple' => 'Chapters', 'gamified' => 'Skill Tree'],
            'reconnect.nav.library'       => ['simple' => 'Saved Notes & Formulas', 'gamified' => 'Codex & Power Cards'],
            'reconnect.nav.revisit'       => ['simple' => 'Revise Again', 'gamified' => 'Decay Radar'],
            'reconnect.nav.doubts'        => ['simple' => 'Concept Doubts', 'gamified' => 'Concept Comms'],
            'reconnect.hero.title'        => ['simple' => 'Learn Chapters Clearly', 'gamified' => 'Concept Forge'],
            'reconnect.hero.sub'          => ['simple' => 'Pick a subject and continue right where you stopped.', 'gamified' => 'Forge concepts into Subject Power and earn +80 XP per verified mission.'],
            'reconnect.lesson.cta'        => ['simple' => 'Continue Lesson', 'gamified' => 'Launch Mission (+80 XP)'],

            // --- REINFORCE Sub-Navigation & Headings ---
            'reinforce.nav.home'          => ['simple' => 'Practice Home', 'gamified' => 'Arena Home'],
            'reinforce.nav.map'           => ['simple' => 'Topic Practice List', 'gamified' => 'Mastery Grid'],
            'reinforce.nav.drills'        => ['simple' => 'Practice Sets', 'gamified' => 'Speed Drills'],
            'reinforce.nav.reassessments' => ['simple' => 'Re-Try Wrong Questions', 'gamified' => 'Redemption Duels'],
            'reinforce.nav.resources'     => ['simple' => 'Formula Sheets', 'gamified' => 'Loadout Schematics'],
            'reinforce.nav.doubts'        => ['simple' => 'Question Doubts', 'gamified' => 'Tactical Helpdesk'],
            'reinforce.hero.title'        => ['simple' => 'Practice Questions', 'gamified' => 'Training Arena'],
            'reinforce.hero.sub'          => ['simple' => 'Build accuracy by solving questions topic by topic.', 'gamified' => 'Chain solve combos, hit benchmark speed, and clear Redemption Duels for +100 XP.'],
            'reinforce.wrong_to_log'      => ['simple' => 'Save to Mistake Log', 'gamified' => 'Capture Bug (+20 XP)'],

            // --- REFOCUS Sub-Navigation & Headings ---
            'refocus.nav.overview'        => ['simple' => 'Study Plan Home', 'gamified' => 'Command Center'],
            'refocus.nav.rank_snapshot'   => ['simple' => 'Score & Rank Check', 'gamified' => 'Rank Radar & AIR'],
            'refocus.nav.blueprint'       => ['simple' => 'Syllabus Plan', 'gamified' => 'Campaign Blueprint'],
            'refocus.nav.weekly_planner'  => ['simple' => 'Weekly Timetable', 'gamified' => 'Weekly Sprint Board'],
            'refocus.nav.daily_missions'  => ['simple' => "Today's Checklist", 'gamified' => 'Daily Quests'],
            'refocus.nav.focus_blocks'    => ['simple' => 'Study Timer', 'gamified' => 'Focus Reactor'],
            'refocus.nav.mock_autopsy'    => ['simple' => 'Test Mistake Review', 'gamified' => 'Post-Battle Autopsy'],
            'refocus.nav.weekly_review'   => ['simple' => 'Sunday Check-In', 'gamified' => 'Weekly Boss Debrief'],
            'refocus.nav.strategy'        => ['simple' => 'Mentor Calls', 'gamified' => 'War-Room Briefings'],
            'refocus.nav.progress_wins'   => ['simple' => 'My Progress & Wins', 'gamified' => 'Trophy Vault & XP'],
            'refocus.focus.cta'           => ['simple' => 'Start Study Timer', 'gamified' => 'Ignite Focus Reactor (+100 XP)'],
            'refocus.mission.sweep'       => ['simple' => 'Daily checklist progress', 'gamified' => 'Full-Sweep Combo Chest (+200 XP)'],

            // --- REWIRE Sub-Navigation & Headings (Mistake Log <-> Bug Tracker) ---
            'rewire.nav.home'             => ['simple' => 'Habits & Calm', 'gamified' => 'Operator HQ'],
            'rewire.nav.logs'             => ['simple' => 'Mistake Log & Notes', 'gamified' => 'Bug Tracker & Wins'],
            'rewire.nav.contracts'        => ['simple' => 'My Study Rules', 'gamified' => 'Discipline Oaths'],
            'rewire.nav.reset'            => ['simple' => '2-Minute Calm Break', 'gamified' => 'Bio-Reset Engine'],
            'rewire.hero.badge'           => ['simple' => 'STUDY HABITS & CALM', 'gamified' => 'REWIRE · OPERATOR HQ & MENTAL ARMOR'],
            'rewire.hero.title'           => ['simple' => 'Study Habits & Calm', 'gamified' => 'Operator HQ'],
            'rewire.hero.sub'             => ['simple' => 'Simple private tools to stay steady, handle study stress, and keep going even on tough days.', 'gamified' => 'Upgrade your mental operating system, protect your streak on low-battery days, and stay steady under pressure.'],
            'rewire.tab.mvd'              => ['simple' => 'Light-Day Plan', 'gamified' => 'Streak Shield Protocol (MVD)'],
            'rewire.tab.script'           => ['simple' => 'Study Thoughts Check', 'gamified' => 'Mindset Re-Coding'],
            'rewire.tab.identity'         => ['simple' => 'My Student Promise', 'gamified' => 'Operator Identity Card'],
            'rewire.hud.eyebrow'          => ['simple' => 'QUICK CHECK-IN', 'gamified' => 'MENTAL ARMOR STUDIO · 10-SECOND CHECK-IN'],
            'rewire.hud.title'            => ['simple' => 'How Do You Feel Today?', 'gamified' => 'Neural Battery & Launch Friction HUD'],
            'rewire.logs.badge'           => ['simple' => 'PRIVATE STUDY NOTEBOOK', 'gamified' => 'OPERATOR LAB · BUG TRACKER & VICTORY LOG'],
            'rewire.logs.title'           => ['simple' => 'Mistake & Study Notebook', 'gamified' => 'Bug Tracker & Victory Log'],
            'rewire.logs.sub'             => ['simple' => 'Write down tricky mistakes so you never repeat them, reset stressful thoughts, and note daily wins.', 'gamified' => 'Hunt down recurring score bugs, squash them for +90 XP & projected marks recovery, and collect daily wins.'],
            'rewire.logs.tab_critic'      => ['simple' => 'Negative Thought Reset', 'gamified' => 'Glitch Neutralizer'],
            'rewire.logs.tab_ledger'      => ['simple' => 'Mistake Log', 'gamified' => 'Bug Tracker'],
            'rewire.logs.tab_wins'        => ['simple' => "Today's Good Moments", 'gamified' => 'Win Vault'],
            'rewire.ledger.title'         => ['simple' => 'Mistake Log', 'gamified' => 'Bug Tracker'],
            'rewire.ledger.sub'           => ['simple' => 'Record any question you got wrong, note the right method, and revise it in 3 days.', 'gamified' => 'Every wrong answer is a collectible bug. Log root causes (+20 XP) and squash bugs after review (+90 XP + Marks Reclaimed).'],
            'rewire.ledger.add_btn'       => ['simple' => 'Save Mistake', 'gamified' => 'Log Bug (+20 XP)'],
            'rewire.ledger.resolve_btn'   => ['simple' => 'Mark as Revised', 'gamified' => 'Squash Bug (+90 XP)'],
            'rewire.ledger.status_open'   => ['simple' => 'To Revise', 'gamified' => 'Open Bug'],
            'rewire.ledger.status_done'   => ['simple' => 'Revised', 'gamified' => 'Bug Squashed'],
            'rewire.critic.title'         => ['simple' => 'Negative Thought Reset', 'gamified' => 'Glitch Neutralizer'],
            'rewire.critic.add_btn'       => ['simple' => 'Save Reset Note', 'gamified' => 'Neutralize Glitch (+20 XP)'],
            'rewire.wins.title'           => ['simple' => "Today's Good Moments", 'gamified' => 'Win Vault (Loot Log)'],
            'rewire.wins.add_btn'         => ['simple' => 'Save Good Moment', 'gamified' => 'Bank Victory (+20 XP)'],
            'rewire.reset.title'          => ['simple' => '2-Minute Calm Break', 'gamified' => 'Bio-Reset Engine'],
            'rewire.reset.sub'            => ['simple' => 'Take two quiet minutes to breathe and reset your mind before your next study session.', 'gamified' => 'Run a 90-second neural cooldown synced to ambient soundscapes and claim +25 XP.'],

            // --- RISE Sub-Navigation & Headings ---
            'rise.nav.home'               => ['simple' => 'Mock Tests', 'gamified' => 'Boss Arena'],
            'rise.nav.analytics'          => ['simple' => 'Score & Accuracy Report', 'gamified' => 'Combat Telemetry'],
            'rise.nav.autopsy'            => ['simple' => 'Test Error Analysis', 'gamified' => 'Damage Forensics'],
            'rise.nav.exam_plan'          => ['simple' => 'Exam-Day Checklist', 'gamified' => 'Final Raid Playbook'],
            'rise.hero.title'             => ['simple' => 'Mock Tests', 'gamified' => 'Boss Arena'],
            'rise.hero.sub'               => ['simple' => 'Practice timed exam papers in a calm, real-exam layout.', 'gamified' => 'Enter NTA-grade Boss Papers to earn +300 XP and calibrate your Projected Rank.'],
            'rise.start_cta'              => ['simple' => 'Start Mock Test', 'gamified' => 'Enter Boss Fight (+300 XP)'],
            'rise.results.title'          => ['simple' => 'Test Result', 'gamified' => 'Battle Report & Rank Delta'],

            // --- Overview / Today Home ---
            'today.breadcrumb'            => ['simple' => 'Study Desk / Today', 'gamified' => 'Command Center / Today'],
            'today.subtitle'              => ['simple' => 'Your calm, straightforward study plan for today.', 'gamified' => 'Complete quests, keep your streak hot, and climb your weekly league.'],
            'today.checklist_title'       => ['simple' => "Today's Study Checklist", 'gamified' => 'Daily Quests & Combo Board'],
            'today.quick_jump'            => ['simple' => 'Quick Study Actions', 'gamified' => 'Tactical Launchpad'],

            // --- Settings & Profile ---
            'settings.title'              => ['simple' => 'Settings & Preferences', 'gamified' => 'Cockpit & Audio Calibration'],
            'settings.mode_card_title'    => ['simple' => 'Dashboard Style (Simple vs. Gamified)', 'gamified' => 'Dashboard Experience Mode'],
            'profile.title'               => ['simple' => 'My Profile & Account', 'gamified' => 'Operator Dossier & Callsign'],
        ];
    }

    /**
     * Resolve a single lexicon string for the active mode.
     */
    public static function text(string $key, string $mode = self::MODE_SIMPLE, ?string $fallback = null): string
    {
        $normalized = self::normalizeMode($mode);
        $lexicon = self::getLexicon();
        if (isset($lexicon[$key][$normalized])) {
            return $lexicon[$key][$normalized];
        }
        if ($fallback !== null) {
            return $fallback;
        }
        return $lexicon[$key][self::MODE_SIMPLE] ?? $key;
    }

    /**
     * Resolve adaptive audio context key for a given URL path.
     * Used by cnm-audio-engine.js to match room soundtracks automatically.
     */
    public static function inferAudioContext(?string $requestUri = null): string
    {
        $uri = (string) ($requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/dashboard'));
        $path = strtolower((string) (parse_url($uri, PHP_URL_PATH) ?: '/dashboard'));

        if (preg_match('#^/dashboard/rise/rehearsal/[^/]+/?$#', $path)) {
            return 'exam_lock';
        }
        if (strpos($path, '/dashboard/courses/lesson/') === 0) {
            return 'video_lesson';
        }
        if (strpos($path, '/dashboard/live-sessions') === 0 || strpos($path, '/dashboard/refocus/strategy-sessions') === 0) {
            return 'live_call';
        }
        if (strpos($path, '/dashboard/refocus/focus-blocks') === 0) {
            return 'focus_reactor';
        }
        if (strpos($path, '/dashboard/rewire/reset') === 0) {
            return 'bio_reset';
        }
        if (strpos($path, '/dashboard/rewire/logs') === 0 || strpos($path, '/dashboard/refocus/mock-autopsy') === 0 || strpos($path, '/dashboard/rise/autopsy') === 0) {
            return 'bug_forensics';
        }
        if (strpos($path, '/dashboard/reinforce') === 0) {
            return 'combat_practice';
        }
        if (strpos($path, '/dashboard/arena') === 0) {
            return 'rank_arena';
        }
        return 'command_home';
    }

    /**
     * Compact client payload for window.CNM_EXPERIENCE_CONFIG.
     *
     * @return array<string, mixed>
     */
    public static function buildClientConfig(int $studentId, string $activeMode, bool $canUseGamified, bool $isReadOnly): array
    {
        $pluginMainFile = defined('CNM_DASHBOARD_DIR')
            ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
            : (dirname(__DIR__, 3) . '/cnm-dashboard.php');

        $audioBaseUrl = function_exists('plugins_url')
            ? trailingslashit(plugins_url('assets/audio', $pluginMainFile))
            : '/wp-content/plugins/cnm-dashboard/assets/audio/';

        return [
            'mode'           => self::normalizeMode($activeMode),
            'canUseGamified' => $canUseGamified,
            'isReadOnly'     => $isReadOnly,
            'studentId'      => $studentId,
            'audioContext'   => self::inferAudioContext(),
            'audioBaseUrl'   => $audioBaseUrl,
            'upgradeUrl'     => function_exists('site_url') ? esc_url_raw(site_url('/dashboard/upgrade?source=gamified_mode')) : '/dashboard/upgrade',
            'arenaUrl'       => function_exists('site_url') ? esc_url_raw(site_url('/dashboard/arena')) : '/dashboard/arena',
            'lexicon'        => self::getLexicon(),
        ];
    }
}
