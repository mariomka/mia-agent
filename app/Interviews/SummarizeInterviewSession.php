<?php

declare(strict_types=1);

namespace App\Interviews;

use App\Agents\InterviewSummarizer;
use App\Enums\InterviewSessionStatus;
use App\Models\InterviewSession;

/**
 * @phpstan-import-type SessionTopic from InterviewSession
 */
final readonly class SummarizeInterviewSession
{
    public function handle(InterviewSession $session, ?InterviewSessionStatus $status = null): void
    {
        $transcript = implode("\n\n", array_map(
            fn (array $message): string => ($message['type'] === 'user' ? 'Participant' : 'Interviewer').': '.$message['content'],
            $session->messages,
        ));

        $response = new InterviewSummarizer($session->interview)->prompt(
            $transcript,
            provider: config()->string('agent.provider'),
            model: config()->string('agent.model'),
        );

        $structured = $response->toArray();
        $summary = $structured['summary'] ?? null;
        $topics = $structured['topics'] ?? null;

        $session->summary = is_string($summary) ? $summary : null;
        $session->topics = is_array($topics) ? $this->parseTopics($topics) : [];
        $session->addUsage($response->usage);

        if ($status instanceof InterviewSessionStatus) {
            $session->status = $status;
        }

        $session->save();
    }

    /**
     * @param  array<array-key, mixed>  $topics
     * @return list<SessionTopic>
     */
    private function parseTopics(array $topics): array
    {
        $parsedTopics = [];

        foreach ($topics as $topic) {
            $isValidTopic = is_array($topic) && is_string($topic['key'] ?? null) && is_array($topic['messages'] ?? null);
            if (! $isValidTopic) {
                continue;
            }

            $parsedTopics[] = [
                'key' => $topic['key'],
                'messages' => array_values(array_filter($topic['messages'], is_string(...))),
            ];
        }

        return $parsedTopics;
    }
}
