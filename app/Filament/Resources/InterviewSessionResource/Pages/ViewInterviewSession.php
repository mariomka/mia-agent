<?php

declare(strict_types=1);

namespace App\Filament\Resources\InterviewSessionResource\Pages;

use App\Enums\InterviewSessionStatus;
use App\Filament\Resources\InterviewSessionResource;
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
                    ->schema([
                        // Left column (wider - 75%)
                        Group::make()
                            ->schema([
                                Section::make('Summary')
                                    ->schema([
                                        TextEntry::make('summary')
                                            ->label('')
                                            ->default('*No summary available*')
                                            ->markdown()
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Topics')
                                    ->schema([
                                        TextEntry::make('topics_markdown')
                                            ->label('')
                                            ->state(function ($record): string {
                                                if (! $record->topics || ! is_array($record->topics)) {
                                                    return '*No topics data available*';
                                                }

                                                $markdown = '';
                                                $interviewTopics = $record->interview->topics ?? [];

                                                // Create a lookup map to quickly find interview topics by key
                                                $topicMap = [];
                                                foreach ($interviewTopics as $topic) {
                                                    if (isset($topic['key'])) {
                                                        $topicMap[$topic['key']] = $topic;
                                                    }
                                                }

                                                foreach ($record->topics as $index => $topic) {
                                                    $markdown .= '### Topic '.($index + 1)."\n\n";

                                                    $key = $topic['key'] ?? null;

                                                    if ($key && isset($topicMap[$key]) && isset($topicMap[$key]['question'])) {
                                                        // Display the question from the interview's topic
                                                        $markdown .= '**Question**: '.$topicMap[$key]['question']."\n\n";
                                                    } else {
                                                        // Fallback to key if question isn't available
                                                        $markdown .= '**Key**: '.($key ?? 'Unknown')."\n\n";
                                                    }

                                                    if (isset($topic['messages']) && is_array($topic['messages'])) {
                                                        $markdown .= "**Messages**: \n\n";
                                                        $markdown .= implode("\n\n", array_map(fn ($item): string => (string) $item, $topic['messages']));
                                                        $markdown .= "\n\n";
                                                    }
                                                }

                                                return $markdown;
                                            })
                                            ->markdown()
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('Conversation')
                                    ->schema([
                                        TextEntry::make('messages_markdown')
                                            ->label('')
                                            ->state(function ($record): string {
                                                if (! $record->messages || ! is_array($record->messages)) {
                                                    return '*No messages available*';
                                                }

                                                $markdown = '';

                                                foreach ($record->messages as $message) {
                                                    $type = is_array($message) && isset($message['type']) ? $message['type'] : 'unknown';
                                                    $content = is_array($message) && isset($message['content']) ? $message['content'] : json_encode($message);

                                                    $icon = match ($type) {
                                                        'user' => '👤',
                                                        'assistant' => '🤖',
                                                        default => '❓',
                                                    };

                                                    $markdown .= '**'.$icon.' '.ucfirst($type)."**\n\n";
                                                    $markdown .= $content."\n\n";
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
                                            ->url(fn ($record): string => route('filament.admin.resources.interviews.view', $record->interview->id)),
                                        TextEntry::make('session_id')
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
                                        TextEntry::make('cost')
                                            ->label('Total Cost')
                                            ->money('USD'),
                                    ]),

                                Section::make('Query Parameters')
                                    ->schema([
                                        TextEntry::make('metadata_formatted')
                                            ->label('')
                                            ->state(function ($record): string {
                                                if (! $record->metadata || ! is_array($record->metadata) ||
                                                    ! isset($record->metadata['query_parameters']) ||
                                                    ! is_array($record->metadata['query_parameters']) ||
                                                    count($record->metadata['query_parameters']) === 0) {
                                                    return '*No query parameters available*';
                                                }

                                                $markdown = '';

                                                // Display query parameters
                                                $markdown .= "**Query Parameters:**\n\n";
                                                foreach ($record->metadata['query_parameters'] as $key => $value) {
                                                    $markdown .= "- **{$key}**: ".(is_array($value) ? json_encode($value) : $value)."\n";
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
