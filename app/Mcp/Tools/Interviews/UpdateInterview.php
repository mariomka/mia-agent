<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Change an interview. Only the fields sent change. Sending topics replaces the whole list: read the interview first and keep each topic key you want to preserve. Publish it with status "published" and close it with "completed".')]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class UpdateInterview extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'interview_id' => $schema->string()->description('The interview id.')->required(),
            ...InterviewSchema::fields($schema),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate(['interview_id' => ['required', 'uuid'], ...InterviewRules::update()]);
        $interview = Interview::query()->whereKey($validated['interview_id'])->first();

        if ($interview === null) {
            return Response::error('Interview not found.');
        }

        $attributes = array_diff_key($validated, ['interview_id' => true]);
        $hasTopics = isset($attributes['topics']) && is_array($attributes['topics']);

        if ($hasTopics) {
            /** @var list<array<string, mixed>> $topics */
            $topics = $attributes['topics'];
            $attributes['topics'] = InterviewRules::normalizeTopics($topics);
        }

        $interview->update($attributes);

        return Response::structured(InterviewPresenter::detail($interview));
    }
}
