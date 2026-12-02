<?php

declare(strict_types=1);

return [
    'provider' => env('AGENT_PROVIDER', 'openai'),
    'model' => env('AGENT_MODEL', 'gpt-4o'),
    'pricing' => [
        'input' => (float) env('AGENT_PRICING_INPUT_PRICE', 0),
        'output' => (float) env('AGENT_PRICING_OUTPUT_PRICE', 0),
    ],
];
