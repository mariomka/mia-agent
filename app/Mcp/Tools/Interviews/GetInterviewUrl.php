<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

use App\Enums\InterviewStatus;
use App\Interviews\QueryParameters;
use App\Models\Interview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Build the link participants open to take an interview. Query parameters, such as a user or campaign id, are stored on every session started from the link, so search-sessions can filter by them later.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetInterviewUrl extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'interview_id' => $schema->string()->description('The interview id.')->required(),
            'query_parameters' => $schema->object()->description('Values to tag the sessions with, as {"name": "value"}. Names use letters, digits, "_" and "-".'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'interview_id' => ['required', 'uuid'],
            'query_parameters' => ['nullable', 'array'],
            'query_parameters.*' => ['string', 'max:200'],
        ]);
        /** @var array<string, string> $queryParameters */
        $queryParameters = $validated['query_parameters'] ?? [];

        if (QueryParameters::hasInvalidNames($queryParameters)) {
            return Response::error('Query parameter names may only use letters, digits, "_" and "-".');
        }

        $interview = Interview::query()->whereKey($validated['interview_id'])->first();

        if ($interview === null) {
            return Response::error('Interview not found.');
        }

        return Response::structured([
            'url' => $interview->url($queryParameters),
            'status' => $interview->status->value,
            'is_open_to_participants' => $interview->status === InterviewStatus::Published,
        ]);
    }
}
