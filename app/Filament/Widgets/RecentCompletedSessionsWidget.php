<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\InterviewSessionStatus;
use App\Filament\Resources\InterviewSessionResource;
use App\Models\InterviewSession;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Model;
use Override;

final class RecentCompletedSessionsWidget extends BaseWidget
{
    #[Override]
    protected static ?int $sort = 3;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                InterviewSession::query()
                    ->with('interview')
                    ->whereIn('status', [
                        InterviewSessionStatus::completed,
                        InterviewSessionStatus::partiallyCompleted,
                    ])
                    ->latest()
                    ->limit(15)
            )
            ->recordUrl(
                fn (Model $record): string => InterviewSessionResource::getUrl('view', ['record' => $record])
            )
            ->columns([
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (InterviewSessionStatus $state): string => $state->label())
                    ->colors([
                        'warning' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::inProgress,
                        'success' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::completed,
                        'info' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::partiallyCompleted,
                        'danger' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::canceled,
                    ]),

                TextColumn::make('interview.name')
                    ->label('Interview')
                    ->sortable(),

                TextColumn::make('summary')
                    ->limit(50)
                    ->default('n/a'),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->heading('Recent Completed Interview Sessions')
            ->paginated(false);
    }
}
