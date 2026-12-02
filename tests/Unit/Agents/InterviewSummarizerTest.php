<?php

declare(strict_types=1);

use App\Agents\InterviewSummarizer;
use App\Models\Interview;

it('gives the summarizer the interview context without HTML escaping', function (): void {
    $interview = Interview::factory()->make([
        'target_additional_context' => "Chefbot is Foodie's AI assistant & search engine.",
    ]);

    $instructions = new InterviewSummarizer($interview)->instructions();

    expect($instructions)->toContain("Chefbot is Foodie's AI assistant & search engine.");
});

it('leaves the context section out when there is no context', function (): void {
    $interview = Interview::factory()->make(['target_additional_context' => null]);

    expect(new InterviewSummarizer($interview)->instructions())->not->toContain('<additional-context>');
});
