<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InterviewStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
    use HasFactory, HasUuids;

    /**
     * Get the sessions for the interview.
     */
    /**
     * @param  array<string, mixed>  $queryParams
     */
    public function url(array $queryParams = []): string
    {
        return route('interview', [
            'interview' => $this,
            ...$queryParams,
        ]);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(InterviewSession::class);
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
