<?php

declare(strict_types=1);

namespace App\Agents;

use App\Models\Interview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

use function view;

final class InterviewSummarizer implements Agent, HasStructuredOutput
{
    use Promptable;

    public function __construct(private readonly Interview $interview) {}

    public function instructions(): string
    {
        return view('agents.interview.summary-prompt', [
            'language' => $this->interview->language,
            'interviewType' => $this->interview->interview_type,
            'targetName' => $this->interview->target_name,
            'targetDescription' => $this->interview->target_description,
            'targetAdditionalContext' => $this->interview->target_additional_context,
            'topics' => $this->interview->enabledTopics(),
        ])->render();
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'summary' => $schema->string()->description('A concise summary of the key points from the interview')->required(),
            'topics' => $schema->array()->items(
                $schema->object([
                    'key' => $schema->string()->description('The topic key from the topics list')->required(),
                    'messages' => $schema->array()
                        ->items($schema->string())
                        ->description('Every relevant piece of information collected about this topic')
                        ->required(),
                ])->withoutAdditionalProperties(),
            )->required(),
        ];
    }
}
