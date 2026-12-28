<?php

return [
    // 'database' saves what ai_conversation() is told; 'array' forgets it after
    // the request. For the tables: php exora ai:table && php exora migrate
    'conversations' => env('AI_CONVERSATIONS', 'array'),

    'default' => env('AI_PROVIDER', 'anthropic'),

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'api_key' => env('ANTHROPIC_API_KEY', ''),
            'model' => env('ANTHROPIC_MODEL') ?: env('AI_MODEL') ?: 'claude-sonnet-5-5',
            // For a compatible service: its address without /v1.
            'base_url' => env('ANTHROPIC_BASE_URL') ?: 'https://api.anthropic.com',
            // "bearer" if it wants "Authorization: Bearer" for the key.
            'auth' => env('ANTHROPIC_AUTH') ?: 'x-api-key',
        ],

        'openai' => [
            'driver' => 'openai',
            'api_key' => env('OPENAI_API_KEY', ''),
            'model' => env('OPENAI_MODEL') ?: env('AI_MODEL') ?: 'gpt-4o-mini',
            'base_url' => env('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1',
        ],

        'fake' => [
            'driver' => 'fake',
            'model' => 'fake-model',
        ],
    ],
];
