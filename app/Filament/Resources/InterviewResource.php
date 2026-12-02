<?php

namespace App\Filament\Resources;

use Filament\Schemas\Schema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Forms\Components\Placeholder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Actions\ViewAction;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use App\Filament\Resources\InterviewResource\Pages\ListInterviews;
use App\Filament\Resources\InterviewResource\Pages\CreateInterview;
use App\Filament\Resources\InterviewResource\Pages\ViewInterview;
use App\Filament\Resources\InterviewResource\Pages\EditInterview;
use App\Enums\InterviewSessionStatus;
use App\Enums\InterviewStatus;
use App\Filament\Resources\InterviewResource\Pages;
use App\Filament\Resources\InterviewResource\RelationManagers\SessionsRelationManager;
use App\Http\Controllers\InterviewController;
use App\Models\Interview;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Support\Enums\Alignment;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class InterviewResource extends Resource
{
    protected static ?string $model = Interview::class;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-microphone';

    protected static ?string $navigationLabel = 'Interviews';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make([
                    'default' => 1,
                    'md' => 3,
                ])
                    ->schema([
                        // Left Column (wider)
                        Group::make()
                            ->schema([
                                Section::make('Interview Details')
                                    ->schema([
                                        TextInput::make('name')
                                            ->required()
                                            ->maxLength(122)
                                            ->autofocus()
                                            ->hintAction(
                                                Action::make('name_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('A descriptive name for this interview template, it isn\'t public.')
                                                    ->color('gray')
                                            ),

                                        TextInput::make('interview_type')
                                            ->required()
                                            ->maxLength(100)
                                            ->datalist([
                                                'User Interview',
                                                'Screening Interview',
                                                'Customer Feedback',
                                                'Product Feedback',
                                                'Market Research',
                                            ])
                                            ->hintAction(
                                                Action::make('interview_type_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Determines the interview purpose and AI behavior.')
                                                    ->color('gray')
                                            ),

                                        TextInput::make('target_name')
                                            ->required()
                                            ->maxLength(100)
                                            ->hintAction(
                                                Action::make('target_name_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('The name of the product, company, or subject being discussed in the interview.')
                                                    ->color('gray')
                                            ),

                                        Textarea::make('target_description')
                                            ->maxLength(300)
                                            ->rows(3)
                                            ->hintAction(
                                                Action::make('target_description_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Provide context about the target that helps the AI agent understand what is being discussed.')
                                                    ->color('gray')
                                            ),

                                        Textarea::make('target_additional_context')
                                            ->label('Additional Context')
                                            ->maxLength(1000)
                                            ->rows(6)
                                            ->hintAction(
                                                Action::make('target_additional_context_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Provide more detailed information about the target that will help the AI agent with deeper understanding during the interview.')
                                                    ->color('gray')
                                            ),
                                    ]),

                                Section::make('Custom Messages')
                                    ->schema([
                                        Textarea::make('welcome_message')
                                            ->label('Welcome Message')
                                            ->placeholder('Optional custom message to start the interview')
                                            ->maxLength(300)
                                            ->rows(3)
                                            ->hintAction(
                                                Action::make('welcome_message_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Custom message sent at the beginning of each interview. If empty, the AI will generate its own introduction.')
                                                    ->color('gray')
                                            ),

                                        Textarea::make('goodbye_message')
                                            ->label('Goodbye Message')
                                            ->placeholder('Optional custom message to end the interview')
                                            ->maxLength(300)
                                            ->rows(3)
                                            ->hintAction(
                                                Action::make('goodbye_message_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Custom message sent at the end of each interview. If empty, the AI will generate its own conclusion.')
                                                    ->color('gray')
                                            ),
                                    ]),

                                Repeater::make('topics')
                                    ->label('Topics')
                                    ->hintAction(
                                        Action::make('topics_info')
                                            ->iconButton()
                                            ->icon('heroicon-o-information-circle')
                                            ->tooltip('Topics are the main questions the AI will ask during the interview. Each topic can have multiple follow-up questions based on the interviewee\'s responses. Add up to 10 topics to thoroughly explore your subject.')
                                            ->color('gray')
                                    )
                                    ->schema([
                                        Hidden::make('key')
                                            ->default(fn () => Str::random(10)),

                                        Toggle::make('enabled')
                                            ->label('Enabled')
                                            ->default(true)
                                            ->hintAction(
                                                Action::make('enabled_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('When disabled, this topic will not be sent to the agent during interviews.')
                                                    ->color('gray')
                                            ),

                                        TextInput::make('question')
                                            ->label('Question')
                                            ->required()
                                            ->maxLength(180)
                                            ->hintAction(
                                                Action::make('question_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('The specific topic that the AI agent will ask about. Make it clear and focused.')
                                                    ->color('gray')
                                            ),

                                        Textarea::make('description')
                                            ->maxLength(300)
                                            ->rows(3)
                                            ->hintAction(
                                                Action::make('description_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Additional context for the AI about this topic\'s purpose and what information to gather')
                                                    ->color('gray')
                                            ),

                                        ToggleButtons::make('approach')
                                            ->inline()
                                            ->options([
                                                'direct' => 'Direct',
                                                'indirect' => 'Indirect',
                                            ])
                                            ->default('direct')
                                            ->hintAction(
                                                Action::make('approach_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Direct approach addresses topics straightforwardly. Indirect approach uses examples or hypothetical scenarios instead of direct questions.')
                                                    ->color('gray')
                                            ),
                                    ])
                                    ->defaultItems(1)
                                    ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                                    ->collapsible()
                                    ->cloneable()
                                    ->addActionLabel('Add a topic')
                                    ->addActionAlignment(Alignment::Start)
                                    ->minItems(1)
                                    ->maxItems(10),
                            ])
                            ->columnSpan([
                                'default' => 1,
                                'md' => 2,
                            ]),

                        // Right Column (narrower)
                        Group::make()
                            ->schema([
                                Section::make('Agent Information')
                                    ->schema([
                                        TextInput::make('agent_name')
                                            ->required()
                                            ->maxLength(40)
                                            ->default('Mia')
                                            ->hintAction(
                                                Action::make('agent_name_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('The name the AI agent.')
                                                    ->color('gray')
                                            ),

                                        TextInput::make('language')
                                            ->required()
                                            ->default('english')
                                            ->maxLength(40)
                                            ->datalist([
                                                'English',
                                                'Spanish',
                                                'French',
                                                'German',
                                                'Italian',
                                                'Portuguese',
                                            ])
                                            ->hintAction(
                                                Action::make('language_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('The language the AI agent will use throughout the conversation.')
                                                    ->color('gray')
                                            ),
                                    ]),

                                Section::make('Access')
                                    ->schema([
                                        ToggleButtons::make('status')
                                            ->inline()
                                            ->options([
                                                InterviewStatus::Draft->value => 'Draft',
                                                InterviewStatus::Published->value => 'Published',
                                                InterviewStatus::Completed->value => 'Completed',
                                            ])
                                            ->default(InterviewStatus::Draft->value)
                                            ->required()
                                            ->hintAction(
                                                Action::make('status_info')
                                                    ->iconButton()
                                                    ->icon('heroicon-o-information-circle')
                                                    ->tooltip('Draft: not publicly accessible. Published: available for interviews. Completed: no longer available for new interviews.')
                                                    ->color('gray')
                                            ),
                                    ]),

                                Section::make('Timestamps')
                                    ->schema([
                                        Placeholder::make('created_at')
                                            ->label('Created At')
                                            ->content(fn (Interview $record): string => $record?->created_at?->diffForHumans() ?? 'N/A')
                                            ->visible(fn ($record) => $record !== null),

                                        Placeholder::make('updated_at')
                                            ->label('Last Updated')
                                            ->content(fn (Interview $record): string => $record?->updated_at?->diffForHumans() ?? 'N/A')
                                            ->visible(fn ($record) => $record !== null),
                                    ])
                                    ->visible(fn ($record) => $record !== null),
                            ])
                            ->columnSpan(1),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')
                    ->badge()
                    ->colors([
                        'gray' => fn (InterviewStatus $state): bool => $state === InterviewStatus::Draft,
                        'success' => fn (InterviewStatus $state): bool => $state === InterviewStatus::Published,
                        'info' => fn (InterviewStatus $state): bool => $state === InterviewStatus::Completed,
                    ])
                    ->sortable(),

                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('interview_type')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('sessions_count')
                    ->label('Sessions')
                    ->state(function (Interview $record): string {
                        $totalSessions = $record->sessions()->count();
                        $completedSessions = $record->sessions()->whereIn('status', [
                            InterviewSessionStatus::completed,
                            InterviewSessionStatus::partiallyCompleted,
                        ])->count();
                        return "{$completedSessions} / {$totalSessions}";
                    })
                    ->sortable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('interview_type')
                    ->form([
                        TextInput::make('interview_type')
                            ->label('Interview Type')
                            ->placeholder('Search by type...'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query->when(
                            $data['interview_type'],
                            fn ($query) => $query->where('interview_type', 'like', "%{$data['interview_type']}%")
                        );
                    }),

                Filter::make('language')
                    ->form([
                        TextInput::make('language')
                            ->label('Language')
                            ->placeholder('Search by language...'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query->when(
                            $data['language'],
                            fn ($query) => $query->where('language', 'like', "%{$data['language']}%")
                        );
                    }),

                SelectFilter::make('status')
                    ->options([
                        InterviewStatus::Draft->value => 'Draft',
                        InterviewStatus::Published->value => 'Published',
                        InterviewStatus::Completed->value => 'Completed',
                    ]),
            ])
            ->recordActions([
                Action::make('open_interview')
                    ->label('')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('success')
                    ->url(fn (Interview $record) => InterviewController::generateUrl($record))
                    ->openUrlInNewTab(),
                ViewAction::make()
                    ->label(''),
                EditAction::make()
                    ->label(''),
                DeleteAction::make()
                    ->label(''),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            SessionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInterviews::route('/'),
            'create' => CreateInterview::route('/create'),
            'view' => ViewInterview::route('/{record}'),
            'edit' => EditInterview::route('/{record}/edit'),
        ];
    }
}
