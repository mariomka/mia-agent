<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Sessions;

use App\Enums\InterviewSessionStatus;
use App\Models\InterviewSession;
use Carbon\CarbonInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;

final class SessionFilters
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'interview_id' => $schema->string()->description('Only sessions of this interview.'),
            'statuses' => $schema->array()->items($schema->string()->enum(array_column(InterviewSessionStatus::cases(), 'value')))
                ->description('Only sessions in these statuses. completed ended normally, partially_completed was abandoned and summarized later, in_progress is still open.'),
            'created_from' => $schema->string()->description('Only sessions started on or after this date or date-time (ISO 8601).'),
            'created_to' => $schema->string()->description('Only sessions started on or before this date or date-time (ISO 8601). A date includes the whole day.'),
            'query_parameters' => $schema->object()->description('Only sessions whose link carried all these values, as {"name": "value"}.'),
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'interview_id' => ['nullable', 'uuid'],
            'statuses' => ['nullable', 'array'],
            'statuses.*' => [Rule::enum(InterviewSessionStatus::class)],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date'],
            'query_parameters' => ['nullable', 'array'],
            'query_parameters.*' => ['string', 'max:200'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return Builder<InterviewSession>
     */
    public static function query(array $validated): Builder
    {
        $query = InterviewSession::query()->latest()->latest('id');
        $interviewId = $validated['interview_id'] ?? null;
        $statuses = $validated['statuses'] ?? null;
        $createdFrom = $validated['created_from'] ?? null;
        $createdTo = $validated['created_to'] ?? null;

        if (is_string($interviewId)) {
            $query->where('interview_id', $interviewId);
        }

        if (is_array($statuses) && $statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if (is_string($createdFrom)) {
            $query->where('created_at', '>=', self::instant($createdFrom));
        }

        if (is_string($createdTo)) {
            $query->where('created_at', '<=', self::endOf($createdTo));
        }

        /** @var array<string, string> $queryParameters */
        $queryParameters = $validated['query_parameters'] ?? [];

        foreach ($queryParameters as $name => $value) {
            $query->where("metadata->query_parameters->{$name}", $value);
        }

        return $query;
    }

    /**
     * Timestamps are stored in UTC and bound without an offset, so a value sent with one must be moved to UTC first.
     */
    private static function instant(string $value): CarbonInterface
    {
        return Date::parse($value)->utc();
    }

    private static function endOf(string $value): CarbonInterface
    {
        $isDateOnly = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;

        return $isDateOnly ? Date::parse($value)->endOfDay() : self::instant($value);
    }
}
