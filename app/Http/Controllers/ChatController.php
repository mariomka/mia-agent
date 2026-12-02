<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\InterviewSessionStatus;
use App\Enums\InterviewStatus;
use App\Interviews\InterviewTurn;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ChatController
{
    public function __invoke(Request $request, InterviewTurn $interviewTurn): JsonResponse|StreamedResponse
    {
        // Validate required fields
        $validator = Validator::make($request->all(), [
            'sessionId' => ['required', 'string'],
            'interviewId' => ['required', 'exists:interviews,id'],
            'chatInput' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $sessionId = $request->string('sessionId')->toString();
        $interview = Interview::query()->findOrFail($request->string('interviewId')->toString());

        if (! Auth::check() && $interview->status === InterviewStatus::Draft) {
            return response()->json([
                'error' => 'Interview not found or not available.',
            ], 404);
        }

        if ($interview->status === InterviewStatus::Completed) {
            return response()->json([
                'error' => 'Interview not found or not available.',
            ], 404);
        }

        $session = InterviewSession::query()->where('id', $sessionId)
            ->where('interview_id', $interview->id)
            ->first();

        if ($session === null) {
            return response()->json([
                'error' => 'Interview not found or not available.',
            ], 404);
        }

        if ($session->status !== InterviewSessionStatus::inProgress) {
            return response()->json([
                'error' => 'This interview is already completed and cannot accept new messages.',
                'finished' => true,
            ], 409);
        }

        $chatInput = $request->string('chatInput')->toString();

        return response()->stream(function () use ($interviewTurn, $session, $chatInput) {
            // Finish and persist the turn even if the participant closes the tab mid-stream.
            ignore_user_abort(true);

            foreach ($interviewTurn->stream($session, $chatInput) as $event) {
                yield 'data: '.json_encode($event, JSON_THROW_ON_ERROR)."\n\n";
            }
        }, headers: [
            'Cache-Control' => 'no-cache, no-transform',
            'Content-Type' => 'text/event-stream',
        ]);
    }
}
