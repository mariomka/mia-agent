<?php

declare(strict_types=1);

return [
    'provider' => env('AGENT_PROVIDER', 'anthropic'),
    'model' => env('AGENT_MODEL', 'claude-haiku-5-5'),

    /*
     * Speech to text for the chat microphone. Anthropic has no transcription API, so it runs on OpenAI.
     */
    'transcription' => [
        'provider' => env('AGENT_TRANSCRIPTION_PROVIDER', 'openai'),
        'model' => env('AGENT_TRANSCRIPTION_MODEL', 'gpt-transcribe'),
    ],

    /*
     * USD per million tokens, keyed by model. Anthropic bills Haiku 5.5 prompts over 100K tokens at
     * $0.50 / $2.50; interview prompts stay far below that, so only the base tier is listed.
     */
    'pricing' => [
        'claude-haiku-5-5' => ['input' => 0.10, 'output' => 0.50],
        'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
    ],

    /*
     * USD per minute of audio, keyed by transcription model.
     */
    'transcription_pricing' => [
        'gpt-transcribe' => 0.0045,
    ],
];
