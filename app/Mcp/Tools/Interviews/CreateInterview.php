<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

use App\Enums\InterviewStatus;
use App\Interviews\InterviewRules;
use App\Mcp\Presenters\InterviewPresenter;
use App\Models\Interview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Create an interview. It starts as a draft unless another status is given, and returns its participant link.')]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
final class CreateInterview extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        $fields = InterviewSchema::fields($schema);

        foreach (['name', 'interview_type', 'target_name', 'topics'] as $requiredField) {
            $fields[$requiredField] = $fields[$requiredField]->required();
        }

        return $fields;
    }

    public function handle(Request $request): ResponseFactory
    {
        $request->merge([
            'agent_name' => $request->get('agent_name') ?? 'Mia',
            'language' => $request->get('language') ?? 'English',
            'status' => $request->get('status') ?? InterviewStatus::Draft->value,
        ]);
        $validated = $request->validate(InterviewRules::create());
        /** @var list<array<string, mixed>> $topics */
        $topics = $validated['topics'];

        $interview = Interview::query()->create([...$validated, 'topics' => InterviewRules::normalizeTopics($topics)]);

        return Response::structured(InterviewPresenter::detail($interview));
    }
}
