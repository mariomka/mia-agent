<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

use App\Mcp\Presenters\InterviewPresenter;
use App\Models\Interview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get the full definition of an interview: target, context, custom messages, agent, language, status and topics with their keys.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetInterview extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'interview_id' => $schema->string()->description('The interview id.')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate(['interview_id' => ['required', 'uuid']]);
        $interview = Interview::query()->whereKey($validated['interview_id'])->first();

        if ($interview === null) {
            return Response::error('Interview not found.');
        }

        return Response::structured(InterviewPresenter::detail($interview));
    }
}
