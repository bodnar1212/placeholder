<?php

return [
    // Redis configuration
    'redis' => [
        'host' => getenv('REDIS_HOST') ?: 'localhost',
        'port' => (int)(getenv('REDIS_PORT') ?: 6379),
        'timeout' => 2.0,
    ],

    // Cache settings
    'cache' => [
        'ttl' => 60, // seconds
        'enabled' => true,
    ],

    // Placeholder resolution settings
    'resolution' => [
        'max_nesting_depth' => 10,
        'cycle_detection' => true,
        'progressive_mode' => true, // Enable progressive loading for slow placeholders
        'progressive_timeout_ms' => 500, // Timeout for fast/medium placeholders
    ],

    // Placeholder definitions with delays and values
    'placeholders' => [
        // Fast placeholders (≤100ms)
        'fast_1' => [
            'delay_ms' => 50,
            'value' => 'Fast Value 1',
            'source' => 'db',
        ],
        'fast_2' => [
            'delay_ms' => 75,
            'value' => 'Fast Value 2',
            'source' => 'db',
        ],
        'fast_3' => [
            'delay_ms' => 100,
            'value' => 'Fast Value 3',
            'source' => 'api',
        ],
        'fast_4' => [
            'delay_ms' => 80,
            'value' => 'Fast Value 4',
            'source' => 'db',
        ],
        'fast_5' => [
            'delay_ms' => 90,
            'value' => 'Fast Value 5',
            'source' => 'api',
        ],

        // Medium placeholders (~500ms)
        'medium_1' => [
            'delay_ms' => 500,
            'value' => 'Medium Value 1',
            'source' => 'api',
        ],
        'medium_2' => [
            'delay_ms' => 450,
            'value' => 'Medium Value 2',
            'source' => 'db',
        ],
        'medium_3' => [
            'delay_ms' => 550,
            'value' => 'Medium Value 3',
            'source' => 'api',
        ],
        'medium_4' => [
            'delay_ms' => 480,
            'value' => 'Medium Value 4',
            'source' => 'db',
        ],
        'medium_5' => [
            'delay_ms' => 520,
            'value' => 'Medium Value 5',
            'source' => 'api',
        ],

        // Slow placeholders (2-3s)
        'slow_1' => [
            'delay_ms' => 2000,
            'value' => 'Slow Value 1',
            'source' => 'api',
        ],
        'slow_2' => [
            'delay_ms' => 2500,
            'value' => 'Slow Value 2',
            'source' => 'api',
        ],
        'slow_3' => [
            'delay_ms' => 3000,
            'value' => 'Slow Value 3',
            'source' => 'api',
        ],
        'slow_4' => [
            'delay_ms' => 2200,
            'value' => 'Slow Value 4',
            'source' => 'api',
        ],
        'slow_5' => [
            'delay_ms' => 2800,
            'value' => 'Slow Value 5',
            'source' => 'api',
        ],

        // Nested placeholders
        'hero_title' => [
            'delay_ms' => 100,
            'value' => 'Welcome {{user_name}}',
            'source' => 'db',
        ],
        'user_name' => [
            'delay_ms' => 150,
            'value' => 'John',
            'source' => 'db',
        ],
        'greeting' => [
            'delay_ms' => 200,
            'value' => '{{fast_1}} {{medium_1}}',
            'source' => 'db',
        ],
        'nested_deep' => [
            'delay_ms' => 100,
            'value' => 'Level 1: {{nested_level2}}',
            'source' => 'db',
        ],
        'nested_level2' => [
            'delay_ms' => 100,
            'value' => 'Level 2: {{nested_level3}}',
            'source' => 'db',
        ],
        'nested_level3' => [
            'delay_ms' => 100,
            'value' => 'Level 3: Final',
            'source' => 'db',
        ],

        // Cyclic placeholders (for cycle detection testing)
        'cycle_a' => [
            'delay_ms' => 100,
            'value' => 'A depends on {{cycle_b}}',
            'source' => 'db',
        ],
        'cycle_b' => [
            'delay_ms' => 100,
            'value' => 'B depends on {{cycle_a}}',
            'source' => 'db',
        ],
    ],
];

