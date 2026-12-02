<?php

declare(strict_types=1);

use App\Enums\InterviewSessionStatus;
use App\Mcp\Servers\MiaServer;
use App\Mcp\Tools\Sessions\DeleteSessions;
use App\Mcp\Tools\Sessions\GetSession;
use App\Mcp\Tools\Sessions\SearchSessions;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Laravel\Mcp\Server\Testing\TestResponse;

pest()->use(RefreshDatabase::class);

function searchSessions(array $arguments): TestResponse
{
    return MiaServer::actingAs(User::factory()->create())->tool(SearchSessions::class, $arguments);
}

/**
 * @return list<string>
 */
function foundIds(TestResponse $response): array
{
    $ids = [];
    $response->assertStructuredContent(function (AssertableJson $json) use (&$ids): void {
        $ids = array_column($json->toArray()['sessions'], 'id');
        $json->etc();
    });

    return $ids;
}

describe('search-sessions', function (): void {
    it('filters by interview, status and date range, newest first', function (): void {
        $interview = Interview::factory()->create();
        $older = InterviewSession::factory()->for($interview)->create(['status' => InterviewSessionStatus::completed, 'created_at' => '2026-11-10 09:00:00']);
        $newer = InterviewSession::factory()->for($interview)->create(['status' => InterviewSessionStatus::completed, 'created_at' => '2026-11-20 23:30:00']);
        InterviewSession::factory()->for($interview)->create(['status' => InterviewSessionStatus::inProgress, 'created_at' => '2026-11-15 09:00:00']);
        InterviewSession::factory()->for($interview)->create(['status' => InterviewSessionStatus::completed, 'created_at' => '2026-11-21 09:00:00']);
        InterviewSession::factory()->create(['status' => InterviewSessionStatus::completed, 'created_at' => '2026-11-15 09:00:00']);

        $response = searchSessions([
            'interview_id' => $interview->id,
            'statuses' => ['completed'],
            'created_from' => '2026-11-01',
            'created_to' => '2026-11-20',
        ])->assertOk()->assertStructuredContentPath('total', 2);

        expect(foundIds($response))->toBe([$newer->id, $older->id]);
    });

    it('honors the UTC offset of a date-time filter', function (): void {
        $session = InterviewSession::factory()->create(['created_at' => '2026-12-02 09:00:00']);

        $fromBeforeIt = searchSessions(['created_from' => '2026-12-02T10:00:00+02:00'])->assertStructuredContentPath('total', 1);
        searchSessions(['created_from' => '2026-12-02T11:30:00+02:00'])->assertStructuredContentPath('total', 0);
        searchSessions(['created_to' => '2026-12-02T10:30:00+02:00'])->assertStructuredContentPath('total', 0);
        searchSessions(['created_to' => '2026-12-02T09:30:00Z'])->assertStructuredContentPath('total', 1);

        expect(foundIds($fromBeforeIt))->toBe([$session->id]);
    });

    it('filters by the query parameters of the link', function (): void {
        $tagged = InterviewSession::factory()->create(['metadata' => ['query_parameters' => ['user_id' => '42', 'campaign' => 'spring']]]);
        InterviewSession::factory()->create(['metadata' => ['query_parameters' => ['user_id' => '7', 'campaign' => 'spring']]]);
        InterviewSession::factory()->create(['metadata' => null]);

        expect(foundIds(searchSessions(['query_parameters' => ['user_id' => '42']])))->toBe([$tagged->id]);
    });

    it('finds text in the transcript or the summary regardless of case and accents in storage', function (): void {
        $inTranscript = InterviewSession::factory()->create(['messages' => [['type' => 'user', 'content' => 'El pago con tarjeta falló']], 'created_at' => now()->subMinute()]);
        $inSummary = InterviewSession::factory()->create(['summary' => 'Complains that the PAGO CON TARJETA flow is slow.']);
        InterviewSession::factory()->create(['messages' => [['type' => 'user', 'content' => 'Todo bien']]]);

        $response = searchSessions(['text' => 'pago con tarjeta'])->assertStructuredContentPath('total', 2);

        expect(foundIds($response))->toBe([$inSummary->id, $inTranscript->id])
            ->and(foundIds(searchSessions(['text' => 'falló'])))->toBe([$inTranscript->id]);
    });

    it('pages through the results', function (): void {
        $sessions = collect(range(1, 3))->map(fn (int $day): InterviewSession => InterviewSession::factory()->create(['created_at' => "2026-11-0{$day} 10:00:00"]));

        $response = searchSessions(['limit' => 1, 'offset' => 1])->assertStructuredContentPaths(['total' => 3, 'limit' => 1, 'offset' => 1]);

        expect(foundIds($response))->toBe([$sessions[1]->id]);
    });
});

describe('get-session', function (): void {
    it('returns the transcript, summary and topic answers', function (): void {
        $session = InterviewSession::factory()->create([
            'messages' => [['type' => 'assistant', 'content' => 'How do you pay?'], ['type' => 'user', 'content' => 'By card']],
            'summary' => 'Pays by card.',
            'topics' => [['key' => 'payment', 'messages' => ['By card']]],
            'metadata' => ['query_parameters' => ['user_id' => '42']],
        ]);

        MiaServer::actingAs(User::factory()->create())->tool(GetSession::class, ['session_id' => $session->id])
            ->assertOk()
            ->assertStructuredContentPaths([
                'transcript' => [['role' => 'interviewer', 'content' => 'How do you pay?'], ['role' => 'participant', 'content' => 'By card']],
                'summary' => 'Pays by card.',
                'topics' => [['key' => 'payment', 'messages' => ['By card']]],
                'query_parameters' => ['user_id' => '42'],
                'participant_messages' => 1,
                'interview_name' => $session->interview->name,
            ]);
    });

    it('reports a missing session', function (): void {
        MiaServer::actingAs(User::factory()->create())->tool(GetSession::class, ['session_id' => (string) Str::uuid()])
            ->assertHasErrors(['Session not found.']);
    });
});

describe('delete-sessions', function (): void {
    it('deletes the given sessions and reports the ids it could not find', function (): void {
        [$first, $second, $kept] = InterviewSession::factory()->count(3)->create();
        $missingId = (string) Str::uuid();

        MiaServer::actingAs(User::factory()->create())->tool(DeleteSessions::class, ['session_ids' => [$first->id, $second->id, $missingId]])
            ->assertOk()
            ->assertStructuredContent(['deleted_ids' => [$first->id, $second->id], 'not_found_ids' => [$missingId]]);

        expect(InterviewSession::query()->pluck('id')->all())->toBe([$kept->id]);
    });
});
