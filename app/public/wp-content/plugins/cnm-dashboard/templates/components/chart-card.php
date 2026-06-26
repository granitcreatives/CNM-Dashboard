<div class="cnm-card cnm-chart-card">
    <?php echo cnm_view('components/card-header', [
        'title' => $title, 
        'badge' => $badge ?? null
    ]); ?>
    
    <div style="margin: 16px 0; width: 100%;">
        <?php 
            use CNM\Dashboard\Services\Charts\ChartConfig;
            use CNM\Dashboard\Services\Charts\ChartRenderer;

            $chartType = $chart_type ?? 'line';
            $chartId = $chart_id ?? 'chart_' . rand(100, 999);
            $labelsList = $labels ?? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
            $datasetsList = $datasets ?? [
                ['label' => 'Performance', 'data' => [65, 72, 68, 74, 82, 80, 85]]
            ];

            $config = new ChartConfig($chartType, $labelsList, $datasetsList);
            $renderer = cnm_app(ChartRenderer::class);
            
            echo $renderer->renderChart($chartId, $config); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        ?>
    </div>
    
    <?php if (isset($footer_text)): ?>
        <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary);"><?php echo esc_html($footer_text); ?></p>
    <?php endif; ?>
</div>
