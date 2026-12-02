<?php

declare(strict_types=1);

use App\Filament\Resources\InterviewResource\Pages\ListInterviews;
use App\Filament\Resources\InterviewSessionResource\Pages\ListInterviewSessions;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

pest()->use(RefreshDatabase::class);

beforeEach(function (): void {
    actingAs(User::factory()->create());
});

it('filters interviews by partial language', function (): void {
    $spanish = Interview::factory()->create(['language' => 'spanish']);
    $english = Interview::factory()->create(['language' => 'english']);

    Livewire::test(ListInterviews::class)
        ->filterTable('language', ['language' => 'span'])
        ->assertCanSeeTableRecords([$spanish])
        ->assertCanNotSeeTableRecords([$english]);
});

it('filters interviews by partial interview type', function (): void {
    $feedback = Interview::factory()->create(['interview_type' => 'Product feedback']);
    $research = Interview::factory()->create(['interview_type' => 'User research']);

    Livewire::test(ListInterviews::class)
        ->filterTable('interview_type', ['interview_type' => 'feedback'])
        ->assertCanSeeTableRecords([$feedback])
        ->assertCanNotSeeTableRecords([$research]);
});

it('matches percent and underscore literally in the text filters', function (): void {
    $underscored = Interview::factory()->create(['interview_type' => 'user_id survey']);
    $lookalike = Interview::factory()->create(['interview_type' => 'userXid survey']);
    $percent = Interview::factory()->create(['interview_type' => '100% feedback']);

    Livewire::test(ListInterviews::class)
        ->filterTable('interview_type', ['interview_type' => 'user_id'])
        ->assertCanSeeTableRecords([$underscored])
        ->assertCanNotSeeTableRecords([$lookalike, $percent])
        ->filterTable('interview_type', ['interview_type' => '%'])
        ->assertCanSeeTableRecords([$percent])
        ->assertCanNotSeeTableRecords([$underscored, $lookalike]);
});

it('filters sessions by creation date range', function (): void {
    $old = InterviewSession::factory()->create(['created_at' => '2026-01-05 10:00:00']);
    $inRange = InterviewSession::factory()->create(['created_at' => '2026-02-10 10:00:00']);
    $recent = InterviewSession::factory()->create(['created_at' => '2026-03-20 10:00:00']);

    Livewire::test(ListInterviewSessions::class)
        ->filterTable('created_at', ['created_from' => '2026-02-01', 'created_until' => '2026-02-28'])
        ->assertCanSeeTableRecords([$inRange])
        ->assertCanNotSeeTableRecords([$old, $recent]);
});
