<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Agents\InterviewAgent;
use App\Agents\InterviewSummarizer;
use App\Agents\Tools\EndInterview;
use App\Enums\InterviewSessionStatus;
use App\Enums\InterviewStatus;
use App\Interviews\InterviewTurn;
use App\Models\Interview;
use App\Models\InterviewSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;
use RuntimeException;

use function Pest\Laravel\postJson;

pest()->use(RefreshDatabase::class);

/**
 * @return list<array<string, mixed>>
 */
function streamedEvents(TestResponse $response): array
{
    $content = (string) $response->streamedContent();
    preg_match_all('/^data: (.+)$/m', $content, $matches);

    return array_map(fn (string $json): mixed => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
}

/**
 * @param  list<array<string, mixed>>  $events
 */
function textOf(array $events): string
{
    return implode('', array_column(array_filter($events, fn (array $event): bool => $event['type'] === 'delta'), 'text'));
}

function sessionFor(Interview $interview, array $attributes = []): InterviewSession
{
    return InterviewSession::factory()->for($interview)->create($attributes);
}

function chat(InterviewSession $session, ?string $chatInput = null): TestResponse
{
    return postJson('/chat', array_filter([
        'sessionId' => $session->id,
        'interviewId' => $session->interview_id,
        'chatInput' => $chatInput,
    ], fn (?string $value): bool => $value !== null));
}

/**
 * @param  list<array<string, mixed>>  $events
 */
function anthropicStream(array $events): string
{
    return implode('', array_map(
        fn (array $event): string => 'event: '.$event['type']."\ndata: ".json_encode($event, JSON_THROW_ON_ERROR)."\n\n",
        $events,
    ));
}

function endInterviewCall(): ToolCall
{
    return new ToolCall('call_1', EndInterview::NAME, []);
}

beforeEach(function (): void {
    $this->withoutDefer();
    InterviewSummarizer::fake([['summary' => 'Summary', 'topics' => []]]);
});

it('streams the agent reply and stores the turn', function (): void {
    InterviewAgent::fake(['Thanks! How often do you use it?']);
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Hi, how do you use the app?']],
    ]);

    $response = chat($session, 'Every day');

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/event-stream; charset=utf-8')
        ->assertHeader('X-Accel-Buffering', 'no');
    $events = streamedEvents($response);
    expect(textOf($events))->toBe('Thanks! How often do you use it?')
        ->and(end($events))->toBe(['type' => 'done'])
        ->and(array_column($events, 'type'))->not->toContain('finished')
        ->and($session->refresh()->messages)->toBe([
            ['type' => 'assistant', 'content' => 'Hi, how do you use the app?'],
            ['type' => 'user', 'content' => 'Every day'],
            ['type' => 'assistant', 'content' => 'Thanks! How often do you use it?'],
        ])
        ->and($session->status)->toBe(InterviewSessionStatus::inProgress);
    InterviewAgent::assertPrompted('Every day');
});

it('keeps both turns when two chat requests for one session overlap', function (): void {
    InterviewAgent::fake(['Reply to A', 'Reply to B']);
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Hi']],
    ]);
    $loadedByRequestA = InterviewSession::query()->findOrFail($session->id);
    $loadedByRequestB = InterviewSession::query()->findOrFail($session->id);
    $interviewTurn = resolve(InterviewTurn::class);

    iterator_to_array($interviewTurn->stream($loadedByRequestA, 'Message A'), false);
    iterator_to_array($interviewTurn->stream($loadedByRequestB, 'Message B'), false);

    expect($session->refresh()->messages)->toBe([
        ['type' => 'assistant', 'content' => 'Hi'],
        ['type' => 'user', 'content' => 'Message A'],
        ['type' => 'assistant', 'content' => 'Reply to A'],
        ['type' => 'user', 'content' => 'Message B'],
        ['type' => 'assistant', 'content' => 'Reply to B'],
    ]);
});

it('starts the interview with the kickoff prompt without storing it', function (): void {
    InterviewAgent::fake(['Hi, I am Mia.']);
    $session = sessionFor(Interview::factory()->create());

    streamedEvents(chat($session));

    expect($session->refresh()->messages)->toBe([['type' => 'assistant', 'content' => 'Hi, I am Mia.']]);
    InterviewAgent::assertPrompted(InterviewAgent::KICKOFF_PROMPT);
});

it('sends the custom welcome message before the first agent reply', function (): void {
    InterviewAgent::fake(['First question?']);
    $session = sessionFor(Interview::factory()->create(['welcome_message' => 'Welcome!']));

    $events = streamedEvents(chat($session));

    expect($events[0])->toBe(['type' => 'message', 'text' => 'Welcome!'])
        ->and($session->refresh()->messages)->toBe([
            ['type' => 'assistant', 'content' => 'Welcome!'],
            ['type' => 'assistant', 'content' => 'First question?'],
        ]);
});

it('records token usage and cost', function (): void {
    config(['agent.model' => 'test-model-1.5', 'agent.pricing' => ['test-model-1.5' => ['input' => 2.5, 'output' => 10.0]]]);
    InterviewAgent::fake([new TextResponse('Reply', new TextUsage(1_000, 500), new Meta)]);
    $session = sessionFor(Interview::factory()->create(), ['input_tokens' => 100, 'output_tokens' => 50, 'cost' => 1]);

    streamedEvents(chat($session, 'Hello'));

    $session->refresh();
    expect($session->input_tokens)->toBe(1_100)
        ->and($session->output_tokens)->toBe(550)
        ->and((float) $session->cost)->toBe(1.0075);
});

it('records tokens at zero cost and warns when the model has no pricing', function (): void {
    config(['agent.model' => 'unpriced-model']);
    Log::spy();
    InterviewAgent::fake([new TextResponse('Reply', new TextUsage(1_000, 500), new Meta)]);
    $session = sessionFor(Interview::factory()->create());

    streamedEvents(chat($session, 'Hello'));

    $session->refresh();
    expect($session->input_tokens)->toBe(1_000)
        ->and((float) $session->cost)->toBe(0.0);
    Log::shouldHaveReceived('warning')->with('No token pricing configured for model [unpriced-model], recording zero cost.');
});

it('finishes the interview and lets the agent say goodbye after the end tool', function (): void {
    InterviewAgent::fake([endInterviewCall(), 'Thanks for your time!']);
    InterviewSummarizer::fake([['summary' => 'Uses it daily', 'topics' => [['key' => 'usage', 'messages' => ['Daily']]]]]);
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Anything else?']],
    ]);

    $events = streamedEvents(chat($session, 'No'));

    expect(textOf($events))->toBe('Thanks for your time!')
        ->and(array_column($events, 'type'))->toContain('finished');

    $session->refresh();
    expect($session->status)->toBe(InterviewSessionStatus::completed)
        ->and($session->summary)->toBe('Uses it daily')
        ->and($session->topics)->toBe([['key' => 'usage', 'messages' => ['Daily']]]);
});

it('keeps the tools defined but disables tool use when Anthropic must write the closing message', function (): void {
    config(['agent.provider' => 'anthropic', 'ai.providers.anthropic.key' => 'test-key', 'ai.providers.anthropic.url' => 'https://anthropic.test/v1']);
    $toolOnlyStep = anthropicStream([
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-haiku-5-5', 'usage' => ['input_tokens' => 100, 'output_tokens' => 1]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => EndInterview::NAME, 'input' => []]],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{}']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 10]],
        ['type' => 'message_stop'],
    ]);
    $closingStep = anthropicStream([
        ['type' => 'message_start', 'message' => ['id' => 'msg_2', 'model' => 'claude-haiku-5-5', 'usage' => ['input_tokens' => 120, 'output_tokens' => 1]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'text', 'text' => '']],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'text_delta', 'text' => 'Thanks for your time!']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn'], 'usage' => ['output_tokens' => 6]],
        ['type' => 'message_stop'],
    ]);
    Http::preventStrayRequests();
    Http::fake(['anthropic.test/*' => Http::sequence()->push($toolOnlyStep)->push($closingStep)]);
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Anything else?']],
    ]);

    $events = streamedEvents(chat($session, 'No, that is all'));

    $closingRequest = Http::recorded()->values()[1][0]->data();
    expect(textOf($events))->toBe('Thanks for your time!')
        ->and(array_column($closingRequest['tools'], 'name'))->toBe([EndInterview::NAME])
        ->and($closingRequest['tool_choice'])->toBe(['type' => 'none'])
        ->and($session->refresh()->status)->toBe(InterviewSessionStatus::completed);
});

it('bills the steps that completed before the agent failed', function (): void {
    config(['agent.provider' => 'anthropic', 'ai.providers.anthropic.key' => 'test-key', 'ai.providers.anthropic.url' => 'https://anthropic.test/v1']);
    $toolOnlyStep = anthropicStream([
        ['type' => 'message_start', 'message' => ['id' => 'msg_1', 'model' => 'claude-haiku-5-5', 'usage' => ['input_tokens' => 100, 'output_tokens' => 1]]],
        ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => EndInterview::NAME, 'input' => []]],
        ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'input_json_delta', 'partial_json' => '{}']],
        ['type' => 'content_block_stop', 'index' => 0],
        ['type' => 'message_delta', 'delta' => ['stop_reason' => 'tool_use'], 'usage' => ['output_tokens' => 10]],
        ['type' => 'message_stop'],
    ]);
    $overloaded = ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']];
    Http::preventStrayRequests();
    Http::fake(['anthropic.test/*' => Http::sequence()->push($toolOnlyStep)->push($overloaded, 529)]);
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Anything else?']],
    ]);

    $events = streamedEvents(chat($session, 'No, that is all'));

    $session->refresh();
    expect(end($events))->toBe(['type' => 'error'])
        ->and($session->input_tokens)->toBe(100)
        ->and($session->output_tokens)->toBe(10)
        ->and($session->messages)->toBe([['type' => 'assistant', 'content' => 'Anything else?']]);
});

it('appends the custom goodbye message when the interview finishes', function (): void {
    InterviewAgent::fake([endInterviewCall(), 'Written after the tool call']);
    $session = sessionFor(Interview::factory()->create(['goodbye_message' => 'Bye!']), [
        'messages' => [['type' => 'assistant', 'content' => 'Anything else?']],
    ]);

    $events = streamedEvents(chat($session, 'No'));

    expect(array_slice($events, -2))->toBe([
        ['type' => 'message', 'text' => 'Bye!'],
        ['type' => 'finished'],
    ])
        ->and($session->refresh()->messages)->toBe([
            ['type' => 'assistant', 'content' => 'Anything else?'],
            ['type' => 'user', 'content' => 'No'],
            ['type' => 'assistant', 'content' => 'Bye!'],
        ]);
});

it('finishes the interview when the turn limit is reached even without the end tool', function (): void {
    InterviewAgent::fake(['Last words']);
    $interview = Interview::factory()->create();
    $userMessages = array_fill(0, $interview->maxTurns() - 1, ['type' => 'user', 'content' => 'Answer']);
    $session = sessionFor($interview, ['messages' => [['type' => 'assistant', 'content' => 'Hi'], ...$userMessages]]);

    $events = streamedEvents(chat($session, 'Final answer'));

    expect(array_column($events, 'type'))->toContain('finished')
        ->and($session->refresh()->status)->toBe(InterviewSessionStatus::completed);
    InterviewAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains((string) $prompt->agent->instructions(), 'The maximum number of turns has been reached'));
});

it('streams an error event and keeps the session untouched when the agent fails', function (): void {
    InterviewAgent::fake(fn (): never => throw new RuntimeException('Provider down'));
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Hi']],
    ]);

    $events = streamedEvents(chat($session, 'Hello'));

    expect(end($events))->toBe(['type' => 'error'])
        ->and($session->refresh()->messages)->toBe([['type' => 'assistant', 'content' => 'Hi']]);
});

it('ends the stream with an error event when storing the turn fails after the reply streamed', function (): void {
    Exceptions::fake();
    InterviewAgent::fake(['How often do you use it?']);
    $session = sessionFor(Interview::factory()->create(), [
        'messages' => [['type' => 'assistant', 'content' => 'Hi']],
    ]);
    InterviewSession::saving(fn (): never => throw new RuntimeException('disk I/O error'));

    $events = streamedEvents(chat($session, 'Hello'));

    expect(textOf($events))->toBe('How often do you use it?')
        ->and(end($events))->toBe(['type' => 'error']);
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'disk I/O error');
});

it('validates the request', function (): void {
    postJson('/chat', [])->assertUnprocessable()->assertJsonStructure(['errors' => ['sessionId', 'interviewId']]);

    $session = sessionFor(Interview::factory()->create());
    chat($session, str_repeat('a', 5001))->assertUnprocessable()->assertJsonPath(
        'errors.chatInput.0',
        'The chat input field must not be greater than 5000 characters.',
    );
});

it('rejects messages for finished sessions', function (): void {
    InterviewAgent::fake()->preventStrayPrompts();
    $session = sessionFor(Interview::factory()->create(), ['status' => InterviewSessionStatus::completed]);

    chat($session, 'Hello')->assertConflict()->assertJson(['finished' => true]);
});

it('returns 404 for sessions of another interview', function (): void {
    $session = sessionFor(Interview::factory()->create());
    $otherInterview = Interview::factory()->create();

    postJson('/chat', ['sessionId' => $session->id, 'interviewId' => $otherInterview->id, 'chatInput' => 'Hi'])
        ->assertNotFound();
});

it('returns 404 for draft interviews when user is not authenticated', function (): void {
    $session = sessionFor(Interview::factory()->create(['status' => InterviewStatus::Draft->value]));

    chat($session, 'Hello')->assertNotFound();
});

it('allows access to draft interviews for authenticated users', function (): void {
    InterviewAgent::fake(['Reply']);
    $this->actingAs(User::factory()->create());
    $session = sessionFor(Interview::factory()->create(['status' => InterviewStatus::Draft->value]));

    expect(textOf(streamedEvents(chat($session, 'Hello'))))->toBe('Reply');
});

it('returns 404 for completed interviews', function (): void {
    $session = sessionFor(Interview::factory()->create(['status' => InterviewStatus::Completed->value]));

    chat($session, 'Hello')->assertNotFound();
});

it('rejects ids that are not uuid strings', function (): void {
    $session = sessionFor(Interview::factory()->create());

    postJson('/chat', ['sessionId' => [$session->id], 'interviewId' => [$session->interview_id]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sessionId', 'interviewId']);
    postJson('/chat', ['sessionId' => 'not-a-uuid', 'interviewId' => 'not-a-uuid'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sessionId', 'interviewId']);
});
