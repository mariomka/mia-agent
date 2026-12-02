<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InterviewSessionStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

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
     * Get the interview that owns the session.
     */
    public function interview(): BelongsTo
    {
        return $this->belongsTo(Interview::class);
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
