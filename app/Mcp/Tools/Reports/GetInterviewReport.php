<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Reports;

use App\Enums\InterviewSessionStatus;
use App\Interviews\QueryParameters;
use App\Mcp\Tools\Number;
use App\Mcp\Tools\Sessions\SessionFilters;
use App\Models\Interview;
use App\Models\InterviewSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Build a report of an interview from its sessions: counts per status, cost, and for each topic every answer participants gave, plus each session summary. Narrow it by date range or link query parameters. Use it to analyze results across participants; read single transcripts with get-session.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class GetInterviewReport extends Tool
{
    /**
     * Keeps the report within what a model can read in one go; the newest sessions win.
     */
    public const int MAX_SESSIONS = 300;

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        $filters = SessionFilters::schema($schema);

        return [
            'interview_id' => $schema->string()->description('The interview id.')->required(),
            'created_from' => $filters['created_from'],
            'created_to' => $filters['created_to'],
            'query_parameters' => $filters['query_parameters'],
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $filterRules = SessionFilters::rules();
        $validated = $request->validate([
            'interview_id' => ['required', 'uuid'],
            'created_from' => $filterRules['created_from'],
            'created_to' => $filterRules['created_to'],
            'query_parameters' => $filterRules['query_parameters'],
            'query_parameters.*' => $filterRules['query_parameters.*'],
        ]);

        if (QueryParameters::hasInvalidNames((array) ($validated['query_parameters'] ?? []))) {
            return Response::error('Query parameter names may only use letters, digits, "_" and "-".');
        }

        $interview = Interview::query()->whereKey($validated['interview_id'])->first();

        if ($interview === null) {
            return Response::error('Interview not found.');
        }

        $query = SessionFilters::query($validated);
        $statusCounts = (clone $query)->reorder()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $totals = (clone $query)->reorder()->toBase()->selectRaw('count(*) as sessions, coalesce(sum(cost), 0) as cost, coalesce(sum(input_tokens), 0) as input_tokens, coalesce(sum(output_tokens), 0) as output_tokens, coalesce(sum(audio_seconds), 0) as audio_seconds, coalesce(sum(audio_cost), 0) as audio_cost')->first();
        $sessions = $query->limit(self::MAX_SESSIONS)->get();
        $sessionCount = Number::toInt($totals->sessions ?? null);
        $totalCost = Number::toFloat($totals->cost ?? null);

        return Response::structured([
            'interview' => ['id' => $interview->id, 'name' => $interview->name, 'status' => $interview->status->value],
            'sessions' => [
                'total' => $sessionCount,
                'by_status' => collect(InterviewSessionStatus::cases())
                    ->mapWithKeys(fn (InterviewSessionStatus $status): array => [$status->value => Number::toInt($statusCounts[$status->value] ?? null)])
                    ->all(),
                'included_in_report' => $sessions->count(),
                'is_truncated' => $sessionCount > $sessions->count(),
            ],
            'cost' => [
                'total' => round($totalCost, 6),
                'average_per_session' => $sessionCount > 0 ? round($totalCost / $sessionCount, 6) : 0.0,
                'input_tokens' => Number::toInt($totals->input_tokens ?? null),
                'output_tokens' => Number::toInt($totals->output_tokens ?? null),
                'audio_seconds' => round(Number::toFloat($totals->audio_seconds ?? null), 2),
                'audio_cost' => round(Number::toFloat($totals->audio_cost ?? null), 6),
            ],
            'topics' => $this->topics($interview, $sessions),
            'summaries' => $sessions
                ->filter(fn (InterviewSession $session): bool => filled($session->summary))
                ->map(fn (InterviewSession $session): array => [
                    'session_id' => $session->id,
                    'status' => $session->status->value,
                    'created_at' => $session->created_at?->toIso8601String(),
                    'query_parameters' => $session->metadata['query_parameters'] ?? [],
                    'summary' => $session->summary,
                ])->values()->all(),
        ]);
    }

    /**
     * Groups every session's answers under the interview's topics, and answers to topics no longer defined under their key.
     *
     * @param  Collection<int, InterviewSession>  $sessions
     * @return list<array<string, mixed>>
     */
    private function topics(Interview $interview, Collection $sessions): array
    {
        /** @var array<string, array<string, array{session_id: string, messages: list<string>}>> $answersByKeyAndSession */
        $answersByKeyAndSession = [];

        foreach ($sessions as $session) {
            foreach ($session->topics ?? [] as $topic) {
                $hasAnswers = $topic['messages'] !== [];

                if ($hasAnswers) {
                    $previousMessages = $answersByKeyAndSession[$topic['key']][$session->id]['messages'] ?? [];
                    $answersByKeyAndSession[$topic['key']][$session->id] = ['session_id' => $session->id, 'messages' => [...$previousMessages, ...$topic['messages']]];
                }
            }
        }

        $answersByKey = array_map(array_values(...), $answersByKeyAndSession);

        $defined = array_map(fn (array $topic): array => [
            'key' => $topic['key'],
            'question' => $topic['question'],
            'enabled' => $topic['enabled'],
            'answered_sessions' => count($answersByKey[$topic['key']] ?? []),
            'answers' => $answersByKey[$topic['key']] ?? [],
        ], $interview->topics ?? []);

        $definedKeys = array_column($interview->topics ?? [], 'key');
        $removed = array_map(fn (string $key): array => [
            'key' => $key,
            'question' => null,
            'enabled' => false,
            'answered_sessions' => count($answersByKey[$key]),
            'answers' => $answersByKey[$key],
        ], array_values(array_diff(array_keys($answersByKey), $definedKeys)));

        return [...$defined, ...$removed];
    }
}
