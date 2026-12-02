<?php

declare(strict_types=1);

it('prices the default agent model', function (): void {
    $config = require base_path('config/agent.php');

    expect($config['pricing'])->toHaveKey($config['model']);
});

it('prices the default transcription model', function (): void {
    $config = require base_path('config/agent.php');

    expect($config['transcription_pricing'])->toHaveKey($config['transcription']['model']);
});
