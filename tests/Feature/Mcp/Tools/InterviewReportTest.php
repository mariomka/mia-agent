<?php

declare(strict_types=1);

use App\Enums\InterviewSessionStatus;
use App\Mcp\Servers\MiaServer;
use App\Mcp\Tools\Reports\GetInterviewReport;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->use(RefreshDatabase::class);

function reportInterview(): Interview
{
    return Interview::factory()->create(['topics' => [
        ['key' => 'payment', 'question' => 'How do you pay?', 'description' => null, 'approach' => 'direct', 'enabled' => true],
        ['key' => 'support', 'question' => 'How was support?', 'description' => null, 'approach' => 'direct', 'enabled' => false],
    ]]);
}

it('aggregates counts, cost, topic answers and summaries across sessions', function (): void {
    $interview = reportInterview();
    $card = InterviewSession::factory()->for($interview)->create([
        'status' => InterviewSessionStatus::completed,
        'summary' => 'Pays by card.',
        'topics' => [['key' => 'payment', 'messages' => ['By card']], ['key' => 'support', 'messages' => []]],
        'cost' => '0.25',
        'input_tokens' => 100,
        'output_tokens' => 10,
        'audio_seconds' => '20',
        'audio_cost' => '0.0015',
        'metadata' => ['query_parameters' => ['user_id' => '42']],
        'created_at' => now()->subHour(),
    ]);
    $cash = InterviewSession::factory()->for($interview)->create([
        'status' => InterviewSessionStatus::partiallyCompleted,
        'summary' => 'Pays in cash.',
        'topics' => [['key' => 'payment', 'messages' => ['Cash', 'Never card']], ['key' => 'removed-topic', 'messages' => ['Old answer']]],
        'cost' => '0.75',
        'input_tokens' => 300,
        'output_tokens' => 30,
    ]);
    InterviewSession::factory()->for($interview)->create(['status' => InterviewSessionStatus::inProgress]);
    InterviewSession::factory()->create(['cost' => '9']);

    MiaServer::actingAs(User::factory()->create())->tool(GetInterviewReport::class, ['interview_id' => $interview->id])
        ->assertOk()
        ->assertStructuredContentPaths([
            'sessions.total' => 3,
            'sessions.by_status' => ['in_progress' => 1, 'completed' => 1, 'partially_completed' => 1, 'canceled' => 0],
            'sessions.is_truncated' => false,
            'cost' => ['total' => 1, 'average_per_session' => 0.333333, 'input_tokens' => 400, 'output_tokens' => 40, 'audio_seconds' => 20, 'audio_cost' => 0.0015],
            'topics' => [
                ['key' => 'payment', 'question' => 'How do you pay?', 'enabled' => true, 'answered_sessions' => 2, 'answers' => [
                    ['session_id' => $cash->id, 'messages' => ['Cash', 'Never card']],
                    ['session_id' => $card->id, 'messages' => ['By card']],
                ]],
                ['key' => 'support', 'question' => 'How was support?', 'enabled' => false, 'answered_sessions' => 0, 'answers' => []],
                ['key' => 'removed-topic', 'question' => null, 'enabled' => false, 'answered_sessions' => 1, 'answers' => [
                    ['session_id' => $cash->id, 'messages' => ['Old answer']],
                ]],
            ],
            'summaries.0.summary' => 'Pays in cash.',
            'summaries.1.query_parameters' => ['user_id' => '42'],
        ]);
});

it('counts a session once and merges its answers when its summary repeats a topic', function (): void {
    $interview = reportInterview();
    $session = InterviewSession::factory()->for($interview)->create([
        'topics' => [['key' => 'payment', 'messages' => ['By card']], ['key' => 'payment', 'messages' => ['Sometimes cash']]],
    ]);

    MiaServer::actingAs(User::factory()->create())->tool(GetInterviewReport::class, ['interview_id' => $interview->id])
        ->assertOk()
        ->assertStructuredContentPaths([
            'topics.0.answered_sessions' => 1,
            'topics.0.answers' => [['session_id' => $session->id, 'messages' => ['By card', 'Sometimes cash']]],
        ]);
});

it('narrows the report to the sessions of a link and a date range', function (): void {
    $interview = reportInterview();
    InterviewSession::factory()->for($interview)->create(['metadata' => ['query_parameters' => ['campaign' => 'spring']], 'cost' => '1', 'created_at' => '2026-11-10 10:00:00']);
    InterviewSession::factory()->for($interview)->create(['metadata' => ['query_parameters' => ['campaign' => 'spring']], 'cost' => '1', 'created_at' => '2026-10-10 10:00:00']);
    InterviewSession::factory()->for($interview)->create(['metadata' => ['query_parameters' => ['campaign' => 'autumn']], 'cost' => '1', 'created_at' => '2026-11-10 10:00:00']);

    MiaServer::actingAs(User::factory()->create())
        ->tool(GetInterviewReport::class, ['interview_id' => $interview->id, 'query_parameters' => ['campaign' => 'spring'], 'created_from' => '2026-11-01'])
        ->assertOk()
        ->assertStructuredContentPaths(['sessions.total' => 1, 'cost.total' => 1]);
});

it('honors the UTC offset of a date-time filter', function (): void {
    $interview = reportInterview();
    InterviewSession::factory()->for($interview)->create(['created_at' => '2026-12-02 09:00:00']);

    MiaServer::actingAs(User::factory()->create())
        ->tool(GetInterviewReport::class, ['interview_id' => $interview->id, 'created_to' => '2026-12-02T10:30:00+02:00'])
        ->assertOk()
        ->assertStructuredContentPath('sessions.total', 0);

    MiaServer::actingAs(User::factory()->create())
        ->tool(GetInterviewReport::class, ['interview_id' => $interview->id, 'created_from' => '2026-12-02T10:30:00+02:00'])
        ->assertOk()
        ->assertStructuredContentPath('sessions.total', 1);
});

it('flags a report that leaves out older sessions', function (): void {
    $interview = reportInterview();
    InterviewSession::factory()->for($interview)->count(GetInterviewReport::MAX_SESSIONS + 1)->create();

    MiaServer::actingAs(User::factory()->create())->tool(GetInterviewReport::class, ['interview_id' => $interview->id])
        ->assertStructuredContentPaths([
            'sessions.total' => GetInterviewReport::MAX_SESSIONS + 1,
            'sessions.included_in_report' => GetInterviewReport::MAX_SESSIONS,
            'sessions.is_truncated' => true,
        ]);
});
