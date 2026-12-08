<div class="cnm-card cnm-chart-card">
    <?php echo cnm_view('components/card-header', [
        'title' => $title, 
        'badge' => $badge ?? null
    ]); ?>
    
    <div class="cnm-s-m-16px-0 cnm-u-w-full">
        <?php 
            use CNM\Dashboard\Services\Charts\ChartConfig;
            use CNM\Dashboard\Services\Charts\ChartRenderer;

            $chartType = $chart_type ?? 'line';
            $chartId = $chart_id ?? (function_exists('wp_unique_id') ? wp_unique_id('chart_') : 'chart_' . substr(bin2hex(random_bytes(3)), 0, 6));
            $labelsList = $labels ?? [];
            $datasetsList = $datasets ?? [];

            if (empty($datasetsList)) {
                echo '<p class="cnm-text-muted cnm-s-fs-12px cnm-u-text-center cnm-u-py-5 cnm-u-m-0">No performance data recorded yet.</p>';
            } else {
                $config = new ChartConfig($chartType, $labelsList, $datasetsList);
                $renderer = cnm_app(ChartRenderer::class);
                echo $renderer->renderChart($chartId, $config); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            }
        ?>
    </div>
    
    <?php if (isset($footer_text)): ?>
        <p class="cnm-text-body cnm-s-fs-13px cnm-s-c-text-secondary"><?php echo esc_html($footer_text); ?></p>
    <?php endif; ?>
</div>
