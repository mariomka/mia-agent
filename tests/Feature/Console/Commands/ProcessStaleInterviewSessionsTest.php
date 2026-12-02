<?php

declare(strict_types=1);

use App\Agents\InterviewSummarizer;
use App\Enums\InterviewSessionStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Ai\Prompts\AgentPrompt;

pest()->use(RefreshDatabase::class);

it('processes stale sessions with user messages correctly', function (): void {
    InterviewSummarizer::fake([[
        'summary' => 'Test summary',
        'topics' => [
            [
                'key' => 'test_topic',
                'messages' => ['Test message'],
            ],
        ],
    ]]);

    // Create an interview
    $interview = Interview::factory()->create();

    // Create a stale session with user messages
    $staleSession = InterviewSession::query()->create([
        'id' => '123e4567-e89b-12d3-a456-426614174000',
        'interview_id' => $interview->id,
        'messages' => [
            ['type' => 'assistant', 'content' => 'Hello, how can I help you?'],
            ['type' => 'user', 'content' => 'I need information about your services.'],
        ],
        'status' => InterviewSessionStatus::inProgress,
        'metadata' => [],
        'input_tokens' => 0,
        'output_tokens' => 0,
        'cost' => 0,
    ]);

    // Set the updated_at timestamp to be more than 2 hours ago
    $staleSession->updated_at = Date::now()->subHours(2)->subMinute();
    $staleSession->save();

    // Run the command
    $this->artisan('interview:process-stale')
        ->assertSuccessful()
        ->expectsOutput('Found 1 stale interview sessions.');

    // Refresh the session from the database
    $staleSession->refresh();

    // Assert that the session status is now PARTIALLY_COMPLETED
    expect($staleSession->status->value)->toBe(InterviewSessionStatus::partiallyCompleted->value)
        ->and($staleSession->summary)->toBe('Test summary')
        ->and($staleSession->topics)->toBe([
            [
                'key' => 'test_topic',
                'messages' => ['Test message'],
            ],
        ]);

    InterviewSummarizer::assertPrompted(
        fn (AgentPrompt $prompt): bool => $prompt->contains('Participant: I need information about your services.'),
    );
});

it('processes stale sessions without user messages correctly', function (): void {
    // Create an interview
    $interview = Interview::factory()->create();

    // Create a stale session with user messages
    $staleSession = InterviewSession::query()->create([
        'id' => '123e4567-e89b-12d3-a456-426614174000',
        'interview_id' => $interview->id,
        'messages' => [
            ['type' => 'assistant', 'content' => 'Hello, how can I help you?'],
        ],
        'status' => InterviewSessionStatus::inProgress,
        'metadata' => [],
        'input_tokens' => 0,
        'output_tokens' => 0,
        'cost' => 0,
    ]);

    // Set the updated_at timestamp to be more than 2 hours ago
    $staleSession->updated_at = Date::now()->subHours(2)->subMinute();
    $staleSession->save();

    // Run the command
    $this->artisan('interview:process-stale')
        ->assertSuccessful()
        ->expectsOutput('Found 1 stale interview sessions.');

    // Refresh the session from the database
    $staleSession->refresh();

    // Assert that the session status is now CANCELED
    expect($staleSession->status)->toBe(InterviewSessionStatus::canceled);
});

it('does not process recent sessions', function (): void {
    // Create an interview
    $interview = Interview::factory()->create();

    // Create a non-stale session
    $session = InterviewSession::query()->create([
        'id' => '123e4567-e89b-12d3-a456-426614174002',
        'interview_id' => $interview->id,
        'messages' => [
            ['type' => 'assistant', 'content' => 'Hello, how can I help you?'],
            ['type' => 'user', 'content' => 'I need information about your services.'],
        ],
        'status' => InterviewSessionStatus::inProgress,
        'metadata' => [],
        'input_tokens' => 0,
        'output_tokens' => 0,
        'cost' => 0,
    ]);

    // Set the updated_at timestamp to be less than 2 hours ago
    $session->updated_at = Date::now()->subHours(2)->addMinute();
    $session->save();

    // Run the command
    $this->artisan('interview:process-stale')
        ->assertSuccessful()
        ->expectsOutput('Found 0 stale interview sessions.');

    // Refresh the session from the database
    $session->refresh();

    // Assert that the session status is still IN_PROGRESS
    expect($session->status)->toBe(InterviewSessionStatus::inProgress);
});

it('reports a failing session, keeps processing the rest and exits with a failure', function (): void {
    Exceptions::fake();
    InterviewSummarizer::fake(fn (string $prompt): array => str_contains($prompt, 'Fail me')
        ? throw new RuntimeException('overloaded_error')
        : ['summary' => 'Summary', 'topics' => []]);
    $failing = InterviewSession::factory()->create(['messages' => [['type' => 'user', 'content' => 'Fail me']]]);
    $summarized = InterviewSession::factory()->create(['messages' => [['type' => 'user', 'content' => 'Daily']]]);
    $withoutUserMessages = InterviewSession::factory()->create(['messages' => [['type' => 'assistant', 'content' => 'Hi']]]);
    $this->travel(3)->hours();

    $this->artisan('interview:process-stale')
        ->assertFailed()
        ->expectsOutput('Failed to process 1 interview sessions.');

    expect($failing->refresh()->status)->toBe(InterviewSessionStatus::inProgress)
        ->and($summarized->refresh()->status)->toBe(InterviewSessionStatus::partiallyCompleted)
        ->and($withoutUserMessages->refresh()->status)->toBe(InterviewSessionStatus::canceled);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'overloaded_error');
});

it('summarizes a finished session whose deferred summary failed and keeps its status', function (InterviewSessionStatus $status): void {
    InterviewSummarizer::fake([['summary' => 'Retried summary', 'topics' => []]]);
    $session = InterviewSession::factory()->create([
        'messages' => [
            ['type' => 'assistant', 'content' => 'How do you use it?'],
            ['type' => 'user', 'content' => 'Daily, at work'],
        ],
        'status' => $status,
    ]);
    $this->travel(11)->minutes();

    $this->artisan('interview:process-stale')
        ->assertSuccessful()
        ->expectsOutput('Found 1 finished interview sessions without a summary.');

    $session->refresh();
    expect($session->status)->toBe($status)
        ->and($session->summary)->toBe('Retried summary');
})->with([InterviewSessionStatus::completed, InterviewSessionStatus::partiallyCompleted]);

it('leaves a just finished session to its deferred summary', function (): void {
    InterviewSummarizer::fake();
    $session = InterviewSession::factory()->create([
        'messages' => [['type' => 'user', 'content' => 'Daily, at work']],
        'status' => InterviewSessionStatus::completed,
    ]);
    $this->travel(9)->minutes();

    $this->artisan('interview:process-stale')
        ->assertSuccessful()
        ->expectsOutput('Found 0 finished interview sessions without a summary.');

    expect($session->refresh()->summary)->toBeNull();
    InterviewSummarizer::assertNeverPrompted();
});

it('does not summarize finished sessions that have a summary or no participant messages', function (): void {
    InterviewSummarizer::fake();
    InterviewSession::factory()->create([
        'messages' => [['type' => 'user', 'content' => 'Daily, at work']],
        'status' => InterviewSessionStatus::completed,
        'summary' => 'Existing summary',
    ]);
    InterviewSession::factory()->create([
        'messages' => [['type' => 'assistant', 'content' => 'How do you use it?']],
        'status' => InterviewSessionStatus::completed,
    ]);
    $this->travel(3)->hours();

    $this->artisan('interview:process-stale')
        ->assertSuccessful()
        ->expectsOutput('Found 0 finished interview sessions without a summary.');

    InterviewSummarizer::assertNeverPrompted();
});
