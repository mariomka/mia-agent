<?php

declare(strict_types=1);

namespace App\Agents;

use App\Agents\Tools\EndInterview;
use App\Models\Interview;
use App\Models\InterviewSession;
use Closure;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\Data\Step;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\ToolChoice;

use function view;

/**
 * @phpstan-import-type SessionMessage from InterviewSession
 */
#[MaxSteps(3)]
final class InterviewAgent implements Agent, Conversational, HasMiddleware, HasTools
{
    use Promptable;

    /**
     * Stands in for the participant opening the chat, so the model always sees a user turn first.
     */
    public const string KICKOFF_PROMPT = '(The participant has opened the chat and is ready to start the interview.)';

    /**
     * The usage of the steps that finished before the current one, so a run that fails midway can still be billed.
     */
    private ?TextUsage $completedStepsUsage = null;

    /**
     * @param  list<SessionMessage>  $history
     */
    public function __construct(
        private readonly Interview $interview,
        private readonly array $history,
        private readonly bool $turnsExhausted,
    ) {}

    public function completedStepsUsage(): ?TextUsage
    {
        return $this->completedStepsUsage;
    }

    public function instructions(): string
    {
        return view('agents.interview.system-prompt', [
            'language' => $this->interview->language,
            'agentName' => $this->interview->agent_name,
            'interviewType' => $this->interview->interview_type,
            'targetName' => $this->interview->target_name,
            'targetDescription' => $this->interview->target_description,
            'targetAdditionalContext' => $this->interview->target_additional_context,
            'topics' => $this->interview->enabledTopics(),
            'hasCustomWelcomeMessage' => filled($this->interview->welcome_message),
            'hasCustomGoodbyeMessage' => filled($this->interview->goodbye_message),
            'turnsExhausted' => $this->turnsExhausted,
        ])->render();
    }

    /**
     * @return list<Message>
     */
    public function messages(): array
    {
        $messages = array_map(
            fn (array $message): Message => new Message($message['type'], $message['content']),
            $this->history,
        );

        $startsWithAssistant = ($this->history[0]['type'] ?? null) === 'assistant';

        return $startsWithAssistant ? [new Message('user', self::KICKOFF_PROMPT), ...$messages] : $messages;
    }

    /**
     * @return list<EndInterview>
     */
    public function tools(): array
    {
        return [new EndInterview];
    }

    /**
     * Records the usage so far and, once the interview is ended, stops the run unless the participant still needs a closing message.
     *
     * @return list<Closure(PendingStep, Closure(PendingStep): StepResult): StepResult>
     */
    public function middleware(): array
    {
        return [
            function (PendingStep $step, Closure $next): StepResult {
                $this->completedStepsUsage = $step->usage;

                $endingStep = array_find(
                    $step->steps,
                    fn (Step $previousStep): bool => array_any(
                        $previousStep->toolCalls,
                        fn (ToolCall $toolCall): bool => $toolCall->name === EndInterview::NAME,
                    ),
                );

                if ($endingStep === null) {
                    return $next($step);
                }

                $hasClosingMessage = filled($this->interview->goodbye_message) || mb_trim($endingStep->text) !== '';

                // Anthropic rejects a history with tool_use blocks unless the request still defines the tools.
                return $hasClosingMessage ? StepResult::stop() : $next($step->withToolChoice(ToolChoice::none));
            },
        ];
    }
}
