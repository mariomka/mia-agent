<?php

declare(strict_types=1);

namespace App\Mcp\Presenters;

use App\Filament\Resources\InterviewResource;
use App\Models\Interview;

final class InterviewPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Interview $interview): array
    {
        return [
            'id' => $interview->id,
            'name' => $interview->name,
            'status' => $interview->status->value,
            'interview_type' => $interview->interview_type,
            'target_name' => $interview->target_name,
            'language' => $interview->language,
            'topics_count' => count($interview->topics ?? []),
            'url' => $interview->url(),
            'admin_url' => InterviewResource::getUrl('view', ['record' => $interview], panel: 'admin'),
            'created_at' => $interview->created_at?->toIso8601String(),
            'updated_at' => $interview->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Interview $interview): array
    {
        return [
            ...self::summary($interview),
            'agent_name' => $interview->agent_name,
            'target_description' => $interview->target_description,
            'target_additional_context' => $interview->target_additional_context,
            'welcome_message' => $interview->welcome_message,
            'goodbye_message' => $interview->goodbye_message,
            'topics' => $interview->topics ?? [],
        ];
    }
}
