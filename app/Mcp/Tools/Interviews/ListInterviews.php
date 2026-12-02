<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Interviews;

use App\Enums\InterviewStatus;
use App\Mcp\Presenters\InterviewPresenter;
use App\Mcp\Tools\Number;
use App\Models\Interview;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List interviews, newest first, with how many sessions each has and what they cost. Filter by status or by a text in the name, type or target.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListInterviews extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_column(InterviewStatus::cases(), 'value'))->description('Only interviews with this status.'),
            'search' => $schema->string()->description('Text to find in the interview name, type or target name.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(InterviewStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $validated['status'] ?? null;
        $search = $validated['search'] ?? null;
        $hasStatus = is_string($status);
        $hasSearch = is_string($search) && $search !== '';
        $query = Interview::query()->withCount('sessions')->withSum('sessions', 'cost')->latest();

        if ($hasStatus) {
            $query->where('status', $status);
        }

        if ($hasSearch) {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn (Builder $query): Builder => $query
                ->whereRaw("name like ? escape '!'", [$pattern])
                ->orWhereRaw("interview_type like ? escape '!'", [$pattern])
                ->orWhereRaw("target_name like ? escape '!'", [$pattern]));
        }

        $interviews = $query->get();

        return Response::structured([
            'interviews' => $interviews->map(fn (Interview $interview): array => [
                ...InterviewPresenter::summary($interview),
                'sessions_count' => $interview->getAttribute('sessions_count'),
                'total_cost' => round(Number::toFloat($interview->getAttribute('sessions_sum_cost')), 6),
            ])->all(),
        ]);
    }
}
