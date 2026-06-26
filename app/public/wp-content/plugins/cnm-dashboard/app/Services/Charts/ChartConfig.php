<?php
namespace CNM\Dashboard\Services\Charts;

/**
 * Chart Configuration abstraction.
 * Enforces design palette limits (Gold, White, Grey only).
 */
class ChartConfig {
    public string $type;
    public array $labels;
    public array $datasets;
    public array $palette = [
        'gold'  => '#D6AF36',
        'white' => '#FFFFFF',
        'grey'  => '#6B7280'
    ];

    public function __construct(string $type, array $labels, array $datasets) {
        $this->type = $type;
        $this->labels = $labels;
        $this->datasets = $this->sanitizeColors($datasets);
    }

    /**
     * Helper to verify datasets conform strictly to approved colors.
     */
    protected function sanitizeColors(array $datasets): array {
        foreach ($datasets as &$dataset) {
            // Assign palette rules
            $dataset['borderColor'] = $this->palette['gold'];
            $dataset['backgroundColor'] = 'transparent';
            $dataset['pointColor'] = $this->palette['white'];
        }
        return $datasets;
    }

    public function toArray(): array {
        return [
            'type' => $this->type,
            'labels' => $this->labels,
            'datasets' => $this->datasets,
            'colors' => $this->palette
        ];
    }
}
