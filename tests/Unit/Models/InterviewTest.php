<?php

declare(strict_types=1);

use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->use(RefreshDatabase::class);

test('interview has many sessions', function (): void {
    $interview = Interview::factory()->create();
    InterviewSession::factory()->count(3)->create(['interview_id' => $interview->id]);

    expect($interview->sessions)->toHaveCount(3)
        ->and($interview->sessions->first())->toBeInstanceOf(InterviewSession::class);
});

test('url points to the public interview page with query params', function (): void {
    $interview = Interview::factory()->create();

    expect($interview->url())->toBe(route('interview', $interview))
        ->and($interview->url(['name' => 'Ana']))->toBe(route('interview', ['interview' => $interview, 'name' => 'Ana']));
});

test('url keeps the interview id when a query param is named like a route param or is only digits', function (): void {
    $interview = Interview::factory()->create();

    expect($interview->url(['interview' => 'round-2']))->toBe(url("/interviews/{$interview->id}?interview=round-2"))
        ->and($interview->url(['campaign' => 'x', '2026' => 'spring']))->toBe(url("/interviews/{$interview->id}?campaign=x&2026=spring"));
});
