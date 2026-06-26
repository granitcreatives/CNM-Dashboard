<?php
namespace CNM\Dashboard\Services\Charts;

/**
 * Chart Renderer utility.
 * Renders chart containers and registers canvas hooks.
 */
class ChartRenderer {
    /**
     * Renders a chart configuration inside a container.
     *
     * @param string      $id
     * @param ChartConfig $config
     * @return string
     */
    public function renderChart(string $id, ChartConfig $config): string {
        $container = new ChartContainer($id, $config);
        return $container->render();
    }
}
