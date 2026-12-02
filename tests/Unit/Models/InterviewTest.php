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
