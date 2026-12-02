<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sessions;

use App\Mcp\Presenters\SessionPresenter;
use App\Models\InterviewSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Get a session in full: the transcript between the interviewer and the participant, the summary, the answers grouped by topic key, token usage and cost.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetSession extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'session_id' => $schema->string()->description('The session id.')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate(['session_id' => ['required', 'uuid']]);
        $session = InterviewSession::query()->with('interview:id,name')->whereKey($validated['session_id'])->first();

        if ($session === null) {
            return Response::error('Session not found.');
        }

        return Response::structured([...SessionPresenter::detail($session), 'interview_name' => $session->interview->name]);
    }
}
