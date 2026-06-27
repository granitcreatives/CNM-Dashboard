<?php
/**
 * Predicted Rank and Preparation Tier threshold configuration.
 */
return [
    'weights' => [
        'readiness' => 0.60,
        'test_strength' => 0.25,
        'trajectory' => 0.15,
    ],
    'thresholds' => [
        [
            'min' => 95,
            'max' => 100,
            'rank' => 'Elite Band (Top 1%)',
            'tier' => 'Diamond',
        ],
        [
            'min' => 90,
            'max' => 94,
            'rank' => 'Advanced Band (Top 3%)',
            'tier' => 'Platinum',
        ],
        [
            'min' => 80,
            'max' => 89,
            'rank' => 'Strong Band (Top 5%)',
            'tier' => 'Gold',
        ],
        [
            'min' => 70,
            'max' => 79,
            'rank' => 'Competitive Band (Top 10%)',
            'tier' => 'Gold',
        ],
        [
            'min' => 60,
            'max' => 69,
            'rank' => 'Progressing Band (Top 20%)',
            'tier' => 'Silver',
        ],
        [
            'min' => 50,
            'max' => 59,
            'rank' => 'Developing Band (Top 35%)',
            'tier' => 'Silver',
        ],
        [
            'min' => 40,
            'max' => 49,
            'rank' => 'Building Band (Top 50%)',
            'tier' => 'Bronze',
        ],
        [
            'min' => 0,
            'max' => 39,
            'rank' => 'Foundation Band (Top 50%+)',
            'tier' => 'Bronze',
        ],
    ],
];
