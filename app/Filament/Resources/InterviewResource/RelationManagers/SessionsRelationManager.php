<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewResource\RelationManagers;

use App\Enums\InterviewSessionStatus;
use App\Filament\Filters\CreatedAtFilter;
use App\Filament\Resources\InterviewSessionResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Override;

final class SessionsRelationManager extends RelationManager
{
    #[Override]
    protected static string $relationship = 'sessions';

    #[Override]
    protected static ?string $recordTitleAttribute = 'id';

    public function table(Table $table): Table
    {
        return $table
            ->recordUrl(
                fn (Model $record): string => InterviewSessionResource::getUrl('view', ['record' => $record])
            )
            ->columns([
                TextColumn::make('id')
                    ->searchable(),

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

                TextColumn::make('summary')
                    ->limit(50)
                    ->searchable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(InterviewSessionStatus::toArray())
                    ->multiple(),

                CreatedAtFilter::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
