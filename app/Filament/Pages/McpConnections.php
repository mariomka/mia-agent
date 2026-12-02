<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Mcp\Connections;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Override;

final class McpConnections extends Page implements HasTable
{
    use InteractsWithTable;

    #[Override]
    protected static bool $shouldRegisterNavigation = false;

    #[Override]
    protected static ?string $slug = 'mcp-connections';

    #[Override]
    protected static ?string $title = 'MCP Connections';

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Server URL')
                ->description('Add this URL as a custom connector in Claude, or run `claude mcp add --transport http mia <url>` in Claude Code. The client signs in with your admin account.')
                ->schema([
                    TextEntry::make('server_url')
                        ->hiddenLabel()
                        ->state(Connections::serverUrl())
                        ->fontFamily('mono')
                        ->copyable()
                        ->copyMessage('URL copied'),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Connected clients')
            ->description('Clients that can still use or refresh a token you granted. Revoking signs the client out at once.')
            ->records(fn (): array => Connections::forUser($this->currentUser()))
            ->columns([
                TextColumn::make('name')->label('Client'),
                TextColumn::make('connected_at')->label('Connected')->dateTime(),
                TextColumn::make('last_active_at')->label('Last token issued')->since()->dateTimeTooltip(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label('Revoke')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => 'Revoke '.Arr::string($record, 'name').'?')
                    ->modalDescription('The client loses access now and has to sign in again to reconnect.')
                    ->action(function (array $record): void {
                        Connections::revoke($this->currentUser(), Arr::string($record, 'id'));
                        $this->flushCachedTableRecords();

                        Notification::make()->title('Connection revoked')->success()->send();
                    }),
            ])
            ->emptyStateHeading('No connected clients')
            ->emptyStateDescription('Clients appear here after you approve them on the consent screen.')
            ->paginated(false);
    }

    private function currentUser(): User
    {
        $user = Auth::user();
        assert($user instanceof User);

        return $user;
    }
}
