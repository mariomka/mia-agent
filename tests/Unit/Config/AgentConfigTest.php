<?php

declare(strict_types=1);

use Illuminate\Support\Env;

it('keeps decimal token prices from the environment', function (): void {
    Env::getRepository()->set('AGENT_PRICING_INPUT_PRICE', '2.5');
    Env::getRepository()->set('AGENT_PRICING_OUTPUT_PRICE', '10.75');

    $config = require base_path('config/agent.php');

    expect($config['pricing'])->toBe(['input' => 2.5, 'output' => 10.75]);
})->after(function (): void {
    Env::getRepository()->clear('AGENT_PRICING_INPUT_PRICE');
    Env::getRepository()->clear('AGENT_PRICING_OUTPUT_PRICE');
});
