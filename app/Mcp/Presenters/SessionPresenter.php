<?php

declare(strict_types=1);

namespace App\Mcp\Presenters;

use App\Filament\Resources\InterviewSessionResource;
use App\Models\InterviewSession;

final class SessionPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(InterviewSession $session): array
    {
        $userMessages = array_filter($session->messages, fn (array $message): bool => $message['type'] === 'user');

        return [
            'id' => $session->id,
            'interview_id' => $session->interview_id,
            'status' => $session->status->value,
            'participant_messages' => count($userMessages),
            'query_parameters' => $session->metadata['query_parameters'] ?? [],
            'summary' => $session->summary,
            'cost' => (float) $session->cost,
            'admin_url' => InterviewSessionResource::getUrl('view', ['record' => $session], panel: 'admin'),
            'created_at' => $session->created_at?->toIso8601String(),
            'updated_at' => $session->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(InterviewSession $session): array
    {
        return [
            ...self::summary($session),
            'transcript' => array_map(
                fn (array $message): array => ['role' => $message['type'] === 'user' ? 'participant' : 'interviewer', 'content' => $message['content']],
                $session->messages,
            ),
            'topics' => $session->topics ?? [],
            'input_tokens' => $session->input_tokens,
            'output_tokens' => $session->output_tokens,
            'audio_seconds' => (float) $session->audio_seconds,
            'audio_cost' => (float) $session->audio_cost,
        ];
    }
}
