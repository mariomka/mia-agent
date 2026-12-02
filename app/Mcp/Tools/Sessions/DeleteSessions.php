<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sessions;

use App\Models\InterviewSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Delete sessions with their transcripts and summaries, for example tests or spam. This cannot be undone.')]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class DeleteSessions extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'session_ids' => $schema->array()->min(1)->max(100)->items($schema->string())->description('Ids of the sessions to delete, at most 100.')->required(),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'session_ids' => ['required', 'array', 'min:1', 'max:100'],
            'session_ids.*' => ['uuid', 'distinct'],
        ]);
        /** @var list<string> $sessionIds */
        $sessionIds = $validated['session_ids'];

        $deletedIds = InterviewSession::query()->whereKey($sessionIds)->get(['id'])->map(fn (InterviewSession $session): string => $session->id)->all();
        InterviewSession::query()->whereKey($deletedIds)->delete();

        return Response::structured([
            'deleted_ids' => $deletedIds,
            'not_found_ids' => array_values(array_diff($sessionIds, $deletedIds)),
        ]);
    }
}
