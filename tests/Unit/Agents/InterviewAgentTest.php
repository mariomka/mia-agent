<?php

declare(strict_types=1);

use App\Agents\InterviewAgent;
use App\Agents\Tools\EndInterview;
use App\Models\Interview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\ToolChoice;

pest()->use(RefreshDatabase::class);

function topic(string $key, bool $enabled): array
{
    return ['key' => $key, 'enabled' => $enabled, 'question' => "Question {$key}", 'description' => "Description {$key}", 'approach' => 'direct'];
}

it('only includes enabled topics in the instructions', function (): void {
    $interview = Interview::factory()->make(['topics' => [topic('enabled_one', true), topic('disabled_one', false)]]);

    $instructions = new InterviewAgent($interview, [], false)->instructions();

    expect($instructions)->toContain('enabled_one')->not->toContain('disabled_one');
});

it('tells the model about custom welcome and goodbye messages', function (): void {
    $interview = Interview::factory()->make(['welcome_message' => 'Hi', 'goodbye_message' => 'Bye']);

    $instructions = new InterviewAgent($interview, [], false)->instructions();

    expect($instructions)
        ->toContain('A custom welcome message has been defined')
        ->toContain('A custom goodbye message has been defined');
});

it('warns the model when turns are exhausted', function (bool $turnsExhausted): void {
    $instructions = new InterviewAgent(Interview::factory()->make(), [], $turnsExhausted)->instructions();

    expect(str_contains($instructions, 'The maximum number of turns has been reached'))->toBe($turnsExhausted);
})->with([true, false]);

it('replays the history after the kickoff prompt', function (): void {
    $agent = new InterviewAgent(Interview::factory()->make(), [
        ['type' => 'assistant', 'content' => 'Hi'],
        ['type' => 'user', 'content' => 'Hello'],
    ], false);

    $messages = array_map(fn (Message $message): array => [$message->role, $message->content], $agent->messages());

    expect($messages)->toBe([
        [MessageRole::User, InterviewAgent::KICKOFF_PROMPT],
        [MessageRole::Assistant, 'Hi'],
        [MessageRole::User, 'Hello'],
    ]);
});

it('sends no history on the first turn', function (): void {
    expect(new InterviewAgent(Interview::factory()->make(), [], false)->messages())->toBeEmpty();
});

it('offers the end interview tool', function (): void {
    $tools = new InterviewAgent(Interview::factory()->make(), [], false)->tools();

    expect($tools)->toHaveCount(1)
        ->and($tools[0]->name())->toBe(EndInterview::NAME);
});

it('counts only enabled topics for the turn limit', function (): void {
    $interview = Interview::factory()->make(['topics' => [topic('a', true), topic('b', false), topic('c', true)]]);

    expect($interview->maxTurns())->toBe(10);
});

function stepAfter(Step ...$steps): PendingStep
{
    return new PendingStep(1, false, 'openai', 'gpt', null, [], [new EndInterview], null, null, $steps);
}

function previousStep(string $text, bool $endsInterview): Step
{
    $toolCalls = $endsInterview ? [new ToolCall('call_1', EndInterview::NAME, [])] : [];

    return new Step($text, $toolCalls, [], FinishReason::ToolCalls, new TextUsage, new Meta, '', []);
}

/**
 * @return 'continued'|'continued without tools'|'continued with tool use disabled'|'stopped'
 */
function runMiddleware(Interview $interview, PendingStep $step): string
{
    $middleware = new InterviewAgent($interview, [], false)->middleware()[0];

    $result = $middleware($step, fn (PendingStep $nextStep): StepResult => new StepResult(
        new StepResponse(match (true) {
            $nextStep->tools === [] => 'continued without tools',
            $nextStep->options?->toolChoice?->mode === ToolChoice::none => 'continued with tool use disabled',
            default => 'continued',
        }, [], FinishReason::Stop, new TextUsage, new Meta),
    ));

    return $result->stopped() ? 'stopped' : $result->response()->text;
}

it('lets the run continue while the interview has not ended', function (): void {
    expect(runMiddleware(Interview::factory()->make(), stepAfter(previousStep('Question?', false))))->toBe('continued');
});

it('stops the run when the agent said goodbye before ending the interview', function (): void {
    expect(runMiddleware(Interview::factory()->make(), stepAfter(previousStep('Bye!', true))))->toBe('stopped');
});

it('stops the run when a custom goodbye message will be sent', function (): void {
    $interview = Interview::factory()->make(['goodbye_message' => 'Custom bye']);

    expect(runMiddleware($interview, stepAfter(previousStep('', true))))->toBe('stopped');
});

it('asks for a closing message with tool use disabled but tools still defined when the agent ended silently', function (): void {
    expect(runMiddleware(Interview::factory()->make(), stepAfter(previousStep('', true))))->toBe('continued with tool use disabled');
});

it('gives the agent the interview context without HTML escaping', function (): void {
    $interview = Interview::factory()->make([
        'target_name' => 'Foodie & Co',
        'target_additional_context' => "Chefbot is Foodie's AI assistant for diners.",
    ]);

    $instructions = new InterviewAgent($interview, [], false)->instructions();

    expect($instructions)
        ->toContain("Chefbot is Foodie's AI assistant for diners.")
        ->toContain('Foodie & Co')
        ->not->toContain('&amp;')
        ->not->toContain('&#039;');
});
