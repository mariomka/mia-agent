<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InterviewSessionStatus;
use Database\Factories\InterviewSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Ai\Responses\Data\Usage;
use Override;

/**
 * @phpstan-type SessionMessage array{type: 'user'|'assistant', content: string}
 * @phpstan-type SessionTopic array{key: string, messages: list<string>}
 *
 * @property string $id
 * @property string $interview_id
 * @property list<SessionMessage> $messages
 * @property string|null $summary
 * @property list<SessionTopic>|null $topics
 * @property array<string, mixed>|null $metadata
 * @property InterviewSessionStatus $status
 * @property int $input_tokens
 * @property int $output_tokens
 * @property numeric-string $cost
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Interview $interview
 */
#[Fillable([
    'interview_id',
    'messages',
    'summary',
    'topics',
    'status',
    'metadata',
    'input_tokens',
    'output_tokens',
    'cost',
])]
final class InterviewSession extends Model
{
    /** @use HasFactory<InterviewSessionFactory> */
    use HasFactory;

    use HasUuids;

    /**
     * Indicates if the model should be timestamped.
     *
     * @var bool
     */
    #[Override]
    public $timestamps = true;

    /**
     * @return BelongsTo<Interview, $this>
     */
    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
    }

    /**
     * @param  'user'|'assistant'  $type
     */
    public function appendMessage(string $type, string $content): void
    {
        $this->messages = [...$this->messages, ['type' => $type, 'content' => $content]];
    }

    public function addUsage(Usage $usage): void
    {
        $inputCost = $usage->inputTokens / 1_000_000 * config()->float('agent.pricing.input');
        $outputCost = $usage->outputTokens / 1_000_000 * config()->float('agent.pricing.output');

        $this->input_tokens += $usage->inputTokens;
        $this->output_tokens += $usage->outputTokens;
        $this->cost = number_format((float) $this->cost + $inputCost + $outputCost, 6, '.', '');
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'messages' => 'array',
            'topics' => 'array',
            'metadata' => 'array',
            'status' => InterviewSessionStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost' => 'decimal:6',
        ];
    }
}
