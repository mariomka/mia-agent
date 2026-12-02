<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewSessionResource\Pages;

use App\Enums\InterviewSessionStatus;
use App\Filament\Resources\InterviewSessionResource;
use App\Models\InterviewSession;
use Carbon\CarbonInterval;
use Filament\Actions\DeleteAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Override;

final class ViewInterviewSession extends ViewRecord
{
    #[Override]
    protected static string $resource = InterviewSessionResource::class;

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(3)
                    ->columnSpanFull()
                    ->schema([
                        // Left column (wider - 75%)
                        Group::make()
                            ->schema([
                                Section::make('Summary')
                                    ->schema([
                                        TextEntry::make('summary')
                                            ->hiddenLabel()
                                            ->default('*No summary available*')
                                            ->markdown()
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Topics')
                                    ->schema([
                                        TextEntry::make('topics_markdown')
                                            ->hiddenLabel()
                                            ->state(function (InterviewSession $record): string {
                                                $topics = $record->topics ?? [];
                                                if ($topics === []) {
                                                    return '*No topics data available*';
                                                }

                                                $questionsByKey = collect($record->interview->topics ?? [])
                                                    ->pluck('question', 'key');

                                                $markdown = '';

                                                foreach ($topics as $index => $topic) {
                                                    $markdown .= '### Topic '.($index + 1)."\n\n";

                                                    $question = $questionsByKey->get($topic['key']);
                                                    $markdown .= is_string($question)
                                                        ? '**Question**: '.$question."\n\n"
                                                        : '**Key**: '.$topic['key']."\n\n";

                                                    $markdown .= "**Messages**: \n\n";
                                                    $markdown .= implode("\n\n", $topic['messages']);
                                                    $markdown .= "\n\n";
                                                }

                                                return $markdown;
                                            })
                                            ->markdown()
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Conversation')
                                    ->schema([
                                        TextEntry::make('messages_markdown')
                                            ->hiddenLabel()
                                            ->state(function (InterviewSession $record): string {
                                                if ($record->messages === []) {
                                                    return '*No messages available*';
                                                }

                                                $markdown = '';

                                                foreach ($record->messages as $message) {
                                                    $icon = $message['type'] === 'user' ? '👤' : '🤖';

                                                    $markdown .= '**'.$icon.' '.ucfirst($message['type'])."**\n\n";
                                                    $markdown .= $message['content']."\n\n";
                                                }

                                                return $markdown;
                                            })
                                            ->markdown()
                                            ->columnSpanFull(),
                                    ]),
                            ])
                            ->columnSpan(2),

                        // Right column (narrower - 25%)
                        Group::make()
                            ->schema([
                                Section::make('Interview Session Details')
                                    ->schema([
                                        TextEntry::make('interview.name')
                                            ->label('Interview')
                                            ->url(fn (InterviewSession $record): string => route('filament.admin.resources.interviews.view', $record->interview->id)),
                                        TextEntry::make('id')
                                            ->label('Session ID'),

                                        TextEntry::make('status')
                                            ->label('Status')
                                            ->badge()
                                            ->formatStateUsing(fn (InterviewSessionStatus $state): string => $state->label())
                                            ->colors([
                                                'warning' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::inProgress,
                                                'success' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::completed,
                                                'info' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::partiallyCompleted,
                                                'danger' => fn (InterviewSessionStatus $state): bool => $state === InterviewSessionStatus::canceled,
                                            ]),

                                        TextEntry::make('created_at')
                                            ->dateTime(),
                                        TextEntry::make('updated_at')
                                            ->dateTime(),
                                    ]),

                                Section::make('Usage Statistics')
                                    ->schema([
                                        TextEntry::make('input_tokens')
                                            ->label('Input Tokens'),
                                        TextEntry::make('output_tokens')
                                            ->label('Output Tokens'),
                                        TextEntry::make('audio_seconds')
                                            ->label('Dictated Audio')
                                            ->formatStateUsing(fn (string $state): string => CarbonInterval::seconds((int) round((float) $state))->cascade()->forHumans(short: true)),
                                        TextEntry::make('audio_cost')
                                            ->label('Audio Cost')
                                            ->money('USD', decimalPlaces: 4),
                                        TextEntry::make('cost')
                                            ->label('Total Cost')
                                            ->helperText('Tokens and dictated audio.')
                                            ->money('USD', decimalPlaces: 4),
                                    ]),

                                Section::make('Query Parameters')
                                    ->schema([
                                        TextEntry::make('metadata_formatted')
                                            ->hiddenLabel()
                                            ->state(function (InterviewSession $record): string {
                                                $queryParameters = $record->metadata['query_parameters'] ?? [];
                                                $hasQueryParameters = is_array($queryParameters) && $queryParameters !== [];
                                                if (! $hasQueryParameters) {
                                                    return '*No query parameters available*';
                                                }

                                                $markdown = "**Query Parameters:**\n\n";
                                                foreach ($queryParameters as $key => $value) {
                                                    $formattedValue = is_scalar($value) ? (string) $value : json_encode($value);
                                                    $markdown .= "- **{$key}**: {$formattedValue}\n";
                                                }

                                                return $markdown;
                                            })
                                            ->markdown()
                                            ->columnSpanFull(),
                                    ]),
                            ])
                            ->columnSpan(1),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
