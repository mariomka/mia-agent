<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\InterviewSessionStatus;
use App\Enums\InterviewStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class InterviewController
{
    public function __invoke(Request $request, Interview $interview): Response
    {
        abort_if(! Auth::check() && $interview->status === InterviewStatus::Draft, 404);

        abort_if($interview->status === InterviewStatus::Completed, 404);

        $interviewSessionKey = "interview_{$interview->id}_session_id";

        $sessionId = $request->session()->get($interviewSessionKey);
        $session = is_string($sessionId) ? InterviewSession::query()->find($sessionId) : null;

        $session ??= InterviewSession::query()->create([
            'interview_id' => $interview->id,
            'messages' => [],
            'metadata' => ['query_parameters' => $request->query()],
            'status' => InterviewSessionStatus::inProgress,
        ]);

        $request->session()->put($interviewSessionKey, $session->id);

        $messages = [];
        foreach ($session->messages as $index => $message) {
            $messages[] = [
                'id' => "{$session->id}_{$index}", // Use session->id for consistency
                'sender' => $message['type'] === 'assistant' ? 'ai' : $message['type'],
                'text' => $message['content'],
                'status' => 'sent',
            ];
        }

        // Send data to frontend
        return Inertia::render('Chat', [
            'interview' => [
                'id' => $interview->id,
                'name' => $interview->name,
                'agent_name' => $interview->agent_name,
                'language' => $interview->language,
            ],
            'sessionId' => $session->id, // Use the definitive session ID
            'messages' => $messages,
            'is_finished' => $session->status !== InterviewSessionStatus::inProgress,
        ]);
    }
}
