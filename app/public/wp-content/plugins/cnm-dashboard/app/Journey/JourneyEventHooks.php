<?php
namespace CNM\Dashboard\Journey;

/**
 * JourneyEventHooks — Fires WordPress action hooks at V1 module write points.
 *
 * This class is the ONLY integration point between V1 modules and the Journey pipeline.
 * It hooks into existing WordPress actions that V1 modules already fire.
 *
 * V1 modules are NOT modified. They already dispatch domain events through EventDispatcher,
 * which fires "cnm_event_{Name}" WordPress actions. JourneyEventDispatcher listens to those.
 *
 * This class handles the ADDITIONAL modules that use non-EventDispatcher pathways:
 *   - Universal Tool saves (Brain Dump, REWIRE, RISE)
 *   - Study Planner task completion
 *   - Streak system increments
 *
 * All hooks fired here are pure WordPress do_action() calls — no direct
 * LearningLedgerRepository access. The Journey pipeline handles persistence.
 */
class JourneyEventHooks {
    /**
     * Register all hook listeners that bridge V1 modules to the Journey pipeline.
     * Called once during boot, after all service providers are registered.
     *
     * @return void
     */
    public function registerHooks(): void {
        // Universal Tool save completion — Brain Dump, REWIRE, RISE
        add_action('cnm_tool_state_saved', [$this, 'onToolStateSaved'], 10, 3);

        // Study Planner task marked complete
        add_action('cnm_planner_task_completed', [$this, 'onPlannerTaskCompleted'], 10, 2);

        // Streak incremented
        add_action('cnm_streak_incremented', [$this, 'onStreakIncremented'], 10, 2);
    }

    /**
     * Handle Universal Tool state saves (Brain Dump, REWIRE, RISE).
     * Maps tool_type to appropriate Journey event hook.
     *
     * @param int    $studentId
     * @param string $toolType
     * @param array  $data
     * @return void
     */
    public function onToolStateSaved(int $studentId, string $toolType, array $data): void {
        $toolType = strtolower(trim($toolType));
        $data['tool_type'] = $toolType;

        if ($toolType === 'brain_dump' || $toolType === 'rise_brain_dump') {
            do_action('cnm_brain_dump_written', $studentId, $data);
            return;
        }

        if (
            strpos($toolType, 'rewire_') === 0
            || $toolType === 'rewire'
            || in_array($toolType, JourneyEventNormalizer::PRIVATE_TOOL_TYPES, true)
        ) {
            do_action('cnm_rewire_session_logged', $studentId, $data);
            return;
        }

        if (strpos($toolType, 'rise_') === 0 || $toolType === 'rise') {
            do_action('cnm_rise_routine_logged', $studentId, $data);
            return;
        }
    }

    /**
     * Handle planner task completion.
     *
     * @param int   $studentId
     * @param array $taskData
     * @return void
     */
    public function onPlannerTaskCompleted(int $studentId, array $taskData): void {
        // Already routed through cnm_planner_task_completed hook;
        // JourneyEventDispatcher must be extended to listen to this.
        // This is a passthrough to ensure the hook is publicly documented.
    }

    /**
     * Handle streak increment.
     *
     * @param int $studentId
     * @param int $streakCount
     * @return void
     */
    public function onStreakIncremented(int $studentId, int $streakCount): void {
        // Already routed through cnm_streak_incremented hook.
    }
}
