<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InterviewStatus;
use Database\Factories\InterviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * @phpstan-type InterviewTopic array{key: string, enabled: bool, question: string, description: string, approach: string}
 *
 * @property string $id
 * @property InterviewStatus $status
 * @property string $name
 * @property string|null $interview_type
 * @property string $agent_name
 * @property string $language
 * @property string|null $target_name
 * @property string|null $target_description
 * @property string|null $target_additional_context
 * @property string|null $welcome_message
 * @property string|null $goodbye_message
 * @property list<InterviewTopic>|null $topics
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'status',
    'name',
    'agent_name',
    'language',
    'target_name',
    'target_description',
    'target_additional_context',
    'topics',
    'interview_type',
    'welcome_message',
    'goodbye_message',
])]
final class Interview extends Model
{
    /** @use HasFactory<InterviewFactory> */
    use HasFactory, HasUuids;

    /**
     * @param  array<string, mixed>  $queryParams
     */
    public function url(array $queryParams = []): string
    {
        $pageUrl = route('interview', $this);
        $hasQueryParams = $queryParams !== [];

        return $hasQueryParams ? $pageUrl.'?'.Arr::query($queryParams) : $pageUrl;
    }

    /**
     * @return HasMany<InterviewSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(InterviewSession::class);
    }

    /**
     * @return list<InterviewTopic>
     */
    public function enabledTopics(): array
    {
        return array_values(array_filter($this->topics ?? [], fn (array $topic): bool => $topic['enabled']));
    }

    public function maxTurns(): int
    {
        return count($this->enabledTopics()) * 5;
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InterviewStatus::class,
            'topics' => 'array',
        ];
    }
}
