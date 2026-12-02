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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Responses\Data\TranscriptionUsage;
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
 * @property numeric-string $audio_seconds
 * @property numeric-string $audio_cost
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
     * Appends to the stored messages under a row lock, so overlapping chat turns never drop each other's messages.
     *
     * @param  list<SessionMessage>  $messages
     */
    public function appendMessages(array $messages, ?InterviewSessionStatus $status = null): void
    {
        $hasChanges = $messages !== [] || $status instanceof InterviewSessionStatus;

        if (! $hasChanges) {
            return;
        }

        DB::transaction(function () use ($messages, $status): void {
            $storedSession = self::query()->lockForUpdate()->findOrFail($this->id);
            $storedSession->messages = [...$storedSession->messages, ...$messages];

            if ($status instanceof InterviewSessionStatus) {
                $storedSession->status = $status;
            }

            $storedSession->save();
            $this->setRawAttributes($storedSession->getAttributes(), sync: true);
        });
    }

    /**
     * Increments in SQL so a concurrent transcription and chat turn never overwrite each other's totals.
     */
    public function addUsage(Usage $usage): void
    {
        $model = config()->string('agent.model');
        $modelPricing = config()->array('agent.pricing')[$model] ?? null;
        $inputPrice = is_array($modelPricing) ? $modelPricing['input'] ?? null : null;
        $outputPrice = is_array($modelPricing) ? $modelPricing['output'] ?? null : null;
        $hasPricing = is_numeric($inputPrice) && is_numeric($outputPrice);

        if (! $hasPricing) {
            Log::warning("No token pricing configured for model [{$model}], recording zero cost.");
        }

        $inputCost = $hasPricing ? $usage->inputTokens / 1_000_000 * (float) $inputPrice : 0.0;
        $outputCost = $hasPricing ? $usage->outputTokens / 1_000_000 * (float) $outputPrice : 0.0;

        $this->incrementEach([
            'input_tokens' => $usage->inputTokens,
            'output_tokens' => $usage->outputTokens,
            'cost' => round($inputCost + $outputCost, 6),
        ]);
    }

    public function addTranscriptionUsage(TranscriptionUsage $usage): void
    {
        $model = config()->string('agent.transcription.model');
        $pricePerMinute = config()->array('agent.transcription_pricing')[$model] ?? null;
        $audioSeconds = $usage->audioSeconds;

        if ($audioSeconds === null || ! is_numeric($pricePerMinute)) {
            Log::warning("No audio pricing or duration for transcription model [{$model}], recording zero cost.");
        }

        if ($audioSeconds === null) {
            return;
        }

        $audioCost = is_numeric($pricePerMinute) ? round($audioSeconds / 60 * (float) $pricePerMinute, 6) : 0.0;

        $this->incrementEach([
            'audio_seconds' => round($audioSeconds, 2),
            'audio_cost' => $audioCost,
            'cost' => $audioCost,
        ]);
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
            'audio_seconds' => 'decimal:2',
            'audio_cost' => 'decimal:6',
        ];
    }
}
