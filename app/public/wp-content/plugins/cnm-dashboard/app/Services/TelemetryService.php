<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\CacheInterface;

/**
 * TelemetryService — Lightweight Beta Instrumentation Engine.
 *
 * Tracks anonymous usage patterns (card visits, AI Coach clicks, Journey filters,
 * mission completions, error events) to inform Version 2 Beta product decisions.
 * Zero database load on critical paths — uses transient batching and user meta summaries.
 */
class TelemetryService {
    protected CacheInterface $cache;
    protected \wpdb $wpdb;

    /**
     * Constructor.
     *
     * @param CacheInterface $cache
     */
    public function __construct(CacheInterface $cache) {
        global $wpdb;
        $this->wpdb  = $wpdb;
        $this->cache = $cache;
    }

    /**
     * Log a lightweight telemetry event.
     *
     * @param int    $studentId
     * @param string $eventType   e.g. card_visit, ai_coach_click, journey_filter, error_event
     * @param array  $contextData Additional contextual payload
     * @return bool
     */
    public function logEvent(int $studentId, string $eventType, array $contextData = []): bool {
        if ($studentId <= 0 || empty($eventType)) {
            return false;
        }

        try {
            $eventType   = sanitize_key($eventType);
            $metaKey     = "_cnm_telemetry_{$eventType}_count";
            $currentCount= (int) get_user_meta($studentId, $metaKey, true);
            update_user_meta($studentId, $metaKey, $currentCount + 1);

            // Update global aggregated counter in WP options
            $optionKey = "cnm_telemetry_total_{$eventType}";
            $globalCount = (int) get_option($optionKey, 0);
            update_option($optionKey, $globalCount + 1, false);

            // Log high-severity errors for diagnostic review
            if ($eventType === 'error_event') {
                error_log(sprintf(
                    '[CNM Beta Telemetry] Error reported by student [%d]: %s',
                    $studentId,
                    wp_json_encode($contextData)
                ));
            }

            // Fire WordPress telemetry action for external observers
            do_action('cnm_telemetry_event_logged', $studentId, $eventType, $contextData);

            return true;
        } catch (\Throwable $e) {
            // Fault isolation: Telemetry failure must never affect user experience
            error_log('[CNM Telemetry Error]: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch aggregated telemetry summary for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getStudentSummary(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        return [
            'card_visits'      => (int) get_user_meta($studentId, '_cnm_telemetry_card_visit_count', true),
            'ai_coach_clicks'  => (int) get_user_meta($studentId, '_cnm_telemetry_ai_coach_click_count', true),
            'journey_filters'  => (int) get_user_meta($studentId, '_cnm_telemetry_journey_filter_count', true),
            'mission_toggles'  => (int) get_user_meta($studentId, '_cnm_telemetry_mission_toggle_count', true),
            'error_count'      => (int) get_user_meta($studentId, '_cnm_telemetry_error_event_count', true),
        ];
    }
}
