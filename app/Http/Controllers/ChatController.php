<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ChatRequest;
use App\Interviews\InterviewTurn;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class ChatController
{
    public function __invoke(ChatRequest $request, InterviewTurn $interviewTurn): StreamedResponse
    {
        $session = $request->interviewSession();
        $chatInput = $request->string('chatInput')->toString();

        return response()->stream(function () use ($interviewTurn, $session, $chatInput) {
            // Finish and persist the turn even if the participant closes the tab mid-stream.
            ignore_user_abort(true);

            // The 200 status is already sent, so a failure can only reach the client as an error event.
            try {
                foreach ($interviewTurn->stream($session, $chatInput) as $event) {
                    yield 'data: '.json_encode($event, JSON_THROW_ON_ERROR)."\n\n";
                }
            } catch (Throwable $throwable) {
                report($throwable);

                yield 'data: '.json_encode(['type' => 'error'], JSON_THROW_ON_ERROR)."\n\n";
            }
        }, headers: [
            'Cache-Control' => 'no-cache, no-transform',
            'Content-Type' => 'text/event-stream',
            // Stops nginx reverse proxies, such as Plesk's, from buffering the stream until the turn ends.
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
