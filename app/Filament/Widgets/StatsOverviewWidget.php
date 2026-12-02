<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\InterviewSessionStatus;
use App\Models\Interview;
use App\Models\InterviewSession;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Override;

final class StatsOverviewWidget extends BaseWidget
{
    #[Override]
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $totalInterviews = Interview::query()->count();
        $totalSessions = InterviewSession::query()->count();
        $completedSessions = InterviewSession::query()->where('status', [
            InterviewSessionStatus::completed,
        ])->count();

        $completionRate = $totalSessions > 0
            ? round(($completedSessions / $totalSessions) * 100, 1)
            : 0;

        return [
            Stat::make('Total Interviews', $totalInterviews),

            Stat::make('Total Sessions', $totalSessions),

            Stat::make('Completion Rate', $completionRate.'%'),
        ];
    }
}
