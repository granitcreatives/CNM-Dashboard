<?php
namespace CNM\Dashboard\Services\Charts;

/**
 * Chart HTML layout container builder.
 */
class ChartContainer {
    public string $id;
    public ChartConfig $config;

    public function __construct(string $id, ChartConfig $config) {
        $this->id = $id;
        $this->config = $config;
    }

    /**
     * Compile HTML hooks.
     */
    public function render(): string {
        $configJson = esc_attr(json_encode($this->config->toArray()));
        return '<div class="cnm-chart-wrapper-container" id="chart-container-' . esc_attr($this->id) . '">' .
               '<canvas id="cnm-chart-canvas-' . esc_attr($this->id) . '" data-chart-config="' . $configJson . '"></canvas>' .
               '<div class="cnm-chart-placeholder">[ Chart: ' . esc_html(strtoupper($this->config->type)) . ' - Gold / White / Grey Only ]</div>' .
               '</div>';
    }
}
