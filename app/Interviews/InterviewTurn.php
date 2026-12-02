<?php

declare(strict_types=1);

namespace App\Interviews;

use App\Agents\InterviewAgent;
use App\Agents\Tools\EndInterview;
use App\Enums\InterviewSessionStatus;
use App\Models\InterviewSession;
use Generator;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Runs one chat turn and yields the events the chat UI renders. A successful turn ends with `done`, or `finished` when it ends the interview.
 *
 * @phpstan-import-type SessionMessage from InterviewSession
 *
 * @phpstan-type TurnEvent array{type: 'message'|'delta', text: string}|array{type: 'done'|'finished'|'error'}
 */
final readonly class InterviewTurn
{
    public function __construct(private SummarizeInterviewSession $summarizeInterviewSession) {}

    /**
     * @return Generator<int, TurnEvent>
     */
    public function stream(InterviewSession $session, string $chatInput): Generator
    {
        $interview = $session->interview;
        $history = $session->messages;
        $welcomeMessage = (string) $interview->welcome_message;
        $shouldSendWelcome = $history === [] && $welcomeMessage !== '';

        if ($shouldSendWelcome) {
            $session->appendMessages([['type' => 'assistant', 'content' => $welcomeMessage]]);

            yield ['type' => 'message', 'text' => $welcomeMessage];
        }

        $hasUserInput = mb_trim($chatInput) !== '';
        $userTurnCount = count(array_filter($history, fn (array $message): bool => $message['type'] === 'user'));
        $turnsExhausted = $userTurnCount + 1 >= $interview->maxTurns();

        $agent = new InterviewAgent($interview, $history, $turnsExhausted);
        $response = $agent->stream(
            $hasUserInput ? $chatInput : InterviewAgent::KICKOFF_PROMPT,
            provider: config()->string('agent.provider'),
            model: config()->string('agent.model'),
        );

        try {
            foreach ($response as $event) {
                if ($event instanceof TextDelta) {
                    yield ['type' => 'delta', 'text' => $event->delta];
                }
            }
        } catch (Throwable $throwable) {
            report($throwable);

            $completedStepsUsage = $agent->completedStepsUsage();
            $hasBillableUsage = $completedStepsUsage instanceof TextUsage
                && $completedStepsUsage->inputTokens + $completedStepsUsage->outputTokens > 0;

            if ($hasBillableUsage) {
                $session->addUsage($completedStepsUsage);
            }

            yield ['type' => 'error'];

            return;
        }

        /** @var list<SessionMessage> $newMessages */
        $newMessages = [];

        if ($hasUserInput) {
            $newMessages[] = ['type' => 'user', 'content' => $chatInput];
        }

        $reply = mb_trim((string) $response->text);
        if ($reply !== '') {
            $newMessages[] = ['type' => 'assistant', 'content' => $reply];
        }

        if ($response->usage instanceof TextUsage) {
            $session->addUsage($response->usage);
        }

        $endedByAgent = $response->events
            ->whereInstanceOf(ToolCall::class)
            ->contains(fn (ToolCall $event): bool => $event->toolCall->name === EndInterview::NAME);
        $isFinished = $endedByAgent || $turnsExhausted;

        if (! $isFinished) {
            $session->appendMessages($newMessages);

            yield ['type' => 'done'];

            return;
        }

        $goodbyeMessage = (string) $interview->goodbye_message;
        $hasGoodbyeMessage = $goodbyeMessage !== '';

        if ($hasGoodbyeMessage) {
            $newMessages[] = ['type' => 'assistant', 'content' => $goodbyeMessage];
        }

        $session->appendMessages($newMessages, InterviewSessionStatus::completed);

        if ($hasGoodbyeMessage) {
            yield ['type' => 'message', 'text' => $goodbyeMessage];
        }

        yield ['type' => 'finished'];

        defer(fn () => $this->summarizeInterviewSession->handle($session));
    }
}
