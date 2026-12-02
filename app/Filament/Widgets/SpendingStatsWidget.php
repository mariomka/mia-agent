<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\InterviewSession;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Number;
use Override;

final class SpendingStatsWidget extends BaseWidget
{
    #[Override]
    protected static ?int $sort = 2;

    protected function getStats(): array
    {
        $totalSpend = InterviewSession::query()->sum('cost');

        $last30Days = InterviewSession::query()->where('created_at', '>=', Date::now()->subDays(30))
            ->sum('cost');

        return [
            Stat::make('Total Spend', Number::currency((float) $totalSpend, 'USD', precision: 4)),

            Stat::make('Last 30 Days Spend', Number::currency((float) $last30Days, 'USD', precision: 4)),
        ];
    }
}
