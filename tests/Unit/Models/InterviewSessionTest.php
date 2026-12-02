<?php

declare(strict_types=1);

use App\Enums\InterviewSessionStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

pest()->use(RefreshDatabase::class);

test('it has the correct fillable attributes', function (): void {
    $fillable = [
        'interview_id',
        'messages',
        'summary',
        'topics',
        'status',
        'metadata',
        'input_tokens',
        'output_tokens',
        'cost',
    ];

    $interviewSession = new InterviewSession;
    expect($interviewSession->getFillable())->toBe($fillable);
});

test('it casts attributes correctly', function (): void {
    $interviewSession = new InterviewSession;
    $casts = $interviewSession->getCasts();
    expect($casts)->toMatchArray(['messages' => 'array', 'topics' => 'array', 'status' => InterviewSessionStatus::class]);
});

test('it belongs to an interview', function (): void {
    $interview = Interview::factory()->create();
    $sessionId = (string) Str::uuid7();
    $interviewSession = InterviewSession::query()->create([
        'id' => $sessionId,
        'interview_id' => $interview->id,
        'messages' => [],
    ]);

    expect($interviewSession->interview)->toBeInstanceOf(Interview::class)
        ->and($interviewSession->interview->id)->toBe($interview->id);
});

test('it stores and retrieves messages as array', function (): void {
    $messages = [
        ['type' => 'user', 'content' => 'Hello'],
        ['type' => 'assistant', 'content' => 'Hi there!'],
    ];

    $interview = Interview::factory()->create();
    $sessionId = (string) Str::uuid7();
    $interviewSession = InterviewSession::query()->create([
        'id' => $sessionId,
        'interview_id' => $interview->id,
        'messages' => $messages,
    ]);

    expect($interviewSession->messages)->toBeArray()
        ->toBe($messages);
});

test('it stores and retrieves topics as array', function (): void {
    $topics = [
        ['key' => 'topic1', 'messages' => ['Message 1', 'Message 2']],
        ['key' => 'topic2', 'messages' => ['Message 3']],
    ];

    $interview = Interview::factory()->create();
    $sessionId = (string) Str::uuid7();
    $interviewSession = InterviewSession::query()->create([
        'id' => $sessionId,
        'interview_id' => $interview->id,
        'messages' => [],
        'topics' => $topics,
    ]);

    expect($interviewSession->topics)->toBeArray()
        ->toBe($topics);
});

test('session belongs to interview', function (): void {
    $interview = Interview::factory()->create();
    $session = InterviewSession::factory()->create(['interview_id' => $interview->id]);

    expect($session->interview)->toBeInstanceOf(Interview::class)
        ->and($session->interview->id)->toBe($interview->id);
});

test('session attributes are properly cast', function (): void {
    $session = InterviewSession::factory()->create([
        'messages' => [['role' => 'system', 'content' => 'test']],
    ]);

    expect($session->messages)->toBeArray()
        ->and($session->messages[0]['role'])->toBe('system');
});
