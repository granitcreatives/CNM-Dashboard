<?php
namespace CNM\Dashboard\Services;

/**
 * CNM Runtime Metrics Service
 * Manages tracking of executions, response times, failed transactions, and diagnostics reporting.
 */
class RuntimeMetricsService {
    /**
     * Increment a metric counter or update a time series value in the database.
     *
     * @param string $key
     * @param string $value
     * @return bool
     */
    public function recordMetric(string $key, string $value): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_runtime_metrics';
        $now = current_time('mysql');

        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT metric_key FROM {$table} WHERE metric_key = %s LIMIT 1",
            $key
        ));

        if ($exists) {
            $updated = $wpdb->update($table, [
                'metric_value' => $value,
                'updated_at' => $now
            ], ['metric_key' => $key]);
            return ($updated !== false);
        } else {
            $inserted = $wpdb->insert($table, [
                'metric_key' => $key,
                'metric_value' => $value,
                'updated_at' => $now
            ]);
            return (bool) $inserted;
        }
    }

    /**
     * Increment a numeric metric counter.
     *
     * @param string $key
     * @param int    $amount
     * @return bool
     */
    public function incrementMetric(string $key, int $amount = 1): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_runtime_metrics';
        
        $current = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT metric_value FROM {$table} WHERE metric_key = %s LIMIT 1",
            $key
        ));

        return $this->recordMetric($key, (string) ($current + $amount));
    }

    /**
     * Get all recorded metrics for admin diagnostics.
     *
     * @return array
     */
    public function getDiagnostics(): array {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_runtime_metrics';
        
        $rows = $wpdb->get_results("SELECT * FROM {$table}", ARRAY_A) ?: [];
        $metrics = [];
        foreach ($rows as $row) {
            $metrics[$row['metric_key']] = [
                'value' => $row['metric_value'],
                'updated_at' => $row['updated_at']
            ];
        }
        return $metrics;
    }
}
