<?php

declare(strict_types=1);

it('keeps decimal token prices from the environment', function (): void {
    $originalServer = $_SERVER;
    $_SERVER['AGENT_PRICING_INPUT_PRICE'] = '2.5';
    $_SERVER['AGENT_PRICING_OUTPUT_PRICE'] = '10.75';

    try {
        $config = require base_path('config/agent.php');
    } finally {
        $_SERVER = $originalServer;
    }

    expect($config['pricing'])->toBe(['input' => 2.5, 'output' => 10.75]);
});
