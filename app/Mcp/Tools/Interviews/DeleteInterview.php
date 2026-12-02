<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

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

#[Description('Delete an interview together with all its sessions, transcripts and summaries. This cannot be undone: to stop new sessions while keeping the results, set its status to "completed" instead.')]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class DeleteInterview extends Tool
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
        $interview = Interview::query()->withCount('sessions')->whereKey($validated['interview_id'])->first();

        if ($interview === null) {
            return Response::error('Interview not found.');
        }

        $deletedSessions = $interview->getAttribute('sessions_count');
        $interview->delete();

        return Response::structured(['id' => $interview->id, 'deleted' => true, 'deleted_sessions' => $deletedSessions]);
    }
}
