<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sessions;

use App\Interviews\QueryParameters;
use App\Mcp\Presenters\SessionPresenter;
use App\Mcp\Tools\Number;
use App\Models\InterviewSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search interview sessions, newest first. Filter by interview, status, date range, the query parameters of the link the participant opened, and text said in the transcript or written in the summary. Returns each session summary; read the full transcript with get-session. For totals and answers per topic use get-interview-report.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class SearchSessions extends Tool
{
    private const int DEFAULT_LIMIT = 25;

    private const int MAX_LIMIT = 100;

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            ...SessionFilters::schema($schema),
            'text' => $schema->string()->description('Case-insensitive text that must appear in the transcript or the summary.'),
            'limit' => $schema->integer()->min(1)->max(self::MAX_LIMIT)->description('Sessions per page. Defaults to 25.'),
            'offset' => $schema->integer()->min(0)->description('Sessions to skip, to page through results. Defaults to 0.'),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            ...SessionFilters::rules(),
            'text' => ['nullable', 'string', 'min:2', 'max:200'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'offset' => ['nullable', 'integer', 'min:0'],
        ]);

        if (QueryParameters::hasInvalidNames((array) ($validated['query_parameters'] ?? []))) {
            return Response::error('Query parameter names may only use letters, digits, "_" and "-".');
        }

        $limit = Number::toInt($validated['limit'] ?? null, self::DEFAULT_LIMIT);
        $offset = Number::toInt($validated['offset'] ?? null);
        $text = $validated['text'] ?? null;
        $hasText = is_string($text) && $text !== '';
        $query = SessionFilters::query($validated)->with('interview:id,name');

        if ($hasText) {
            // Transcripts are stored as JSON with escaped unicode, so the text filter runs on the decoded messages.
            $matches = $query->lazy()->filter(fn (InterviewSession $session): bool => $this->mentions($session, $text));
            $total = $matches->count();
            $page = $matches->skip($offset)->take($limit)->collect();
        } else {
            $total = $query->count();
            $page = $query->skip($offset)->take($limit)->get();
        }

        return Response::structured([
            'total' => $total,
            'offset' => $offset,
            'limit' => $limit,
            'sessions' => $page->map(fn (InterviewSession $session): array => [
                ...SessionPresenter::summary($session),
                'interview_name' => $session->interview->name,
            ])->values()->all(),
        ]);
    }

    private function mentions(InterviewSession $session, string $text): bool
    {
        $haystack = implode("\n", [...array_column($session->messages, 'content'), (string) $session->summary]);

        return mb_stripos($haystack, $text) !== false;
    }
}
