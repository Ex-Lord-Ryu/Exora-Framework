<?php

declare(strict_types=1);

return [
    'default' => env('AI_PROVIDER', 'anthropic'),

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'api_key' => env('ANTHROPIC_API_KEY', ''),
            'model' => env('ANTHROPIC_MODEL') ?: env('AI_MODEL') ?: 'claude-sonnet-5-5',
        ],

        'openai' => [
            'driver' => 'openai',
            'api_key' => env('OPENAI_API_KEY', ''),
            'model' => env('OPENAI_MODEL') ?: env('AI_MODEL') ?: 'gpt-4o-mini',
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        ],

        'fake' => [
            'driver' => 'fake',
            'model' => 'fake-model',
        ],
    ],
];
