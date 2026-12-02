<?php

namespace App\Filament\Resources\InterviewResource\Pages;

use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Infolists\Components\TextEntry;
use App\Enums\InterviewStatus;
use App\Filament\Resources\InterviewResource;
use App\Http\Controllers\InterviewController;
use Filament\Actions;
use Filament\Forms;
use Filament\Infolists;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\HtmlString;

class ViewInterview extends ViewRecord
{
    protected static string $resource = InterviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_url')
                ->label('Generate URL')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->slideOver()
                ->modalWidth(Width::Large)
                ->modalSubmitAction(false)
                ->modalCancelAction(false)
                ->schema([
                    Placeholder::make('generated_url')
                        ->label('Interview URL')
                        ->key('generated_url')
                        ->hintAction(
                            Action::make('open_url')
                                ->iconButton()
                                ->icon('heroicon-o-arrow-top-right-on-square')
                                ->tooltip('Open')
                                ->color('gray')
                                ->url(fn(Get $get) => $this->generateUrl($get('query_params') ?? []))
                                ->openUrlInNewTab()
                        )
                        ->content(function (Get $get): HtmlString {
                            $url = $this->generateUrl($get('query_params') ?? []);

                            return new HtmlString(<<<HTML
                                <div class="p-2 bg-gray-100 dark:bg-gray-800 rounded overflow-x-auto cursor-pointer">
                                    <code class="text-xs break-all" x-on:click="navigator.clipboard.writeText('$url'); new FilamentNotification().title('URL copied to clipboard').duration(1500).send()">$url</code>
                                </div>
                            HTML
                            );
                        }),

                    Repeater::make('query_params')
                        ->label('Query Parameters')
                        ->schema([
                            TextInput::make('key')
                                ->label('Parameter Name')
                                ->required()
                                ->live(true),
                            TextInput::make('value')
                                ->label('Parameter Value')
                                ->live(true),
                        ])
                        ->collapsible()
                        ->collapsed(false)
                        ->addActionLabel('Add Parameter')
                        ->defaultItems(0)
                        ->afterStateUpdated(function (Get $get, Set $set) {
                            $set('generated_url', $this->generateUrl($get('query_params')));
                        })
                        ->hintAction(
                            Action::make('target_name_info')
                                ->iconButton()
                                ->icon('heroicon-o-information-circle')
                                ->tooltip('Add custom query parameters to the interview URL.')
                                ->color('gray')
                        ),
                ]),
            Action::make('open_interview')
                ->label('Open Interview')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('success')
                ->url(fn() => InterviewController::generateUrl($this->record))
                ->openUrlInNewTab(),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }

    private function generateUrl(?array $params): string
    {
        $queryParams = [];
        foreach ($params as $param) {
            if (!empty($param['key'])) {
                $queryParams[$param['key']] = $param['value'] ?? '';
            }
        }

        return InterviewController::generateUrl($this->record, $queryParams);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(3)
                    ->schema([
                        // Left column (wider - 75%)
                        Group::make()
                            ->schema([
                                Section::make('Interview Details')
                                    ->schema([
                                        TextEntry::make('name')
                                            ->label('Name'),
                                        TextEntry::make('interview_type')
                                            ->label('Interview Type'),
                                        TextEntry::make('target_name')
                                            ->label('Target Name'),
                                        TextEntry::make('target_description')
                                            ->label('Target Description')
                                            ->markdown(),
                                    ]),

                                Section::make('Custom Messages')
                                    ->schema([
                                        TextEntry::make('welcome_message')
                                            ->label('Welcome Message')
                                            ->placeholder('No custom welcome message defined'),

                                        TextEntry::make('goodbye_message')
                                            ->label('Goodbye Message')
                                            ->placeholder('No custom goodbye message defined'),
                                    ]),

                                Section::make('Topics')
                                    ->schema([
                                        TextEntry::make('topics_formatted')
                                            ->label('')
                                            ->state(function ($record) {
                                                if (!$record->topics || !is_array($record->topics)) {
                                                    return '*No topics available*';
                                                }

                                                $markdown = '';

                                                foreach ($record->topics as $index => $topic) {
                                                    $status = isset($topic['enabled']) && $topic['enabled'] === true ? '' : ' (disabled)';
                                                    $markdown .= "### Topic " . ($index + 1) . $status . "\n\n";

                                                    if (isset($topic['question'])) {
                                                        $markdown .= "**Question**: " . $topic['question'] . "\n\n";
                                                    }

                                                    if (isset($topic['description'])) {
                                                        $markdown .= "**Description**: " . $topic['description'] . "\n\n";
                                                    }

                                                    if (isset($topic['approach'])) {
                                                        $markdown .= "**Approach**: " . ucfirst($topic['approach']) . "\n\n";
                                                    }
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
                                Section::make('Agent Information')
                                    ->schema([
                                        TextEntry::make('agent_name')
                                            ->label('Agent Name'),
                                        TextEntry::make('language')
                                            ->label('Language')
                                            ->formatStateUsing(fn(string $state): string => ucfirst($state)),
                                    ]),

                                Section::make('Access')
                                    ->schema([
                                        TextEntry::make('status')
                                            ->label('Status')
                                            ->badge()
                                            ->color(function (InterviewStatus $state): string {
                                                return match ($state) {
                                                    InterviewStatus::Draft => 'gray',
                                                    InterviewStatus::Published => 'success',
                                                    InterviewStatus::Completed => 'info',
                                                };
                                            }),
                                    ]),

                                Section::make('Statistics')
                                    ->schema([
                                        TextEntry::make('sessions_count')
                                            ->label('Total Sessions')
                                            ->state(fn($record) => $record->sessions->count()),

                                        TextEntry::make('total_cost')
                                            ->label('Total Cost')
                                            ->state(function ($record) {
                                                return $record->sessions->sum('cost');
                                            })
                                            ->money('USD'),
                                    ]),

                                Section::make('Timestamps')
                                    ->schema([
                                        TextEntry::make('created_at')
                                            ->label('Created At')
                                            ->dateTime(),
                                        TextEntry::make('updated_at')
                                            ->label('Updated At')
                                            ->dateTime(),
                                    ]),
                            ])
                            ->columnSpan(1),
                    ]),
            ]);
    }
}
