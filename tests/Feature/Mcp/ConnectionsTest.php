<?php

declare(strict_types=1);

use App\Filament\Pages\McpConnections;
use App\Mcp\Servers\MiaServer;
use App\Mcp\Tools\Connections\ListConnections;
use App\Mcp\Tools\Connections\RevokeConnection;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

pest()->use(RefreshDatabase::class);

function connectedClient(string $name): Client
{
    return resolve(ClientRepository::class)->createAuthorizationCodeGrantClient(
        name: $name,
        redirectUris: ['https://claude.ai/api/mcp/auth_callback'],
        confidential: false,
    );
}

/**
 * @param  array{expires_at?: string, refresh_expires_at?: string|null, revoked?: bool, created_at?: string}  $attributes
 */
function grantToken(User $user, Client $client, array $attributes = []): Token
{
    /** @var Token $token */
    $token = Passport::token()->newQuery()->forceCreate([
        'id' => Str::random(80),
        'user_id' => $user->id,
        'client_id' => $client->id,
        'scopes' => ['mcp:use'],
        'revoked' => $attributes['revoked'] ?? false,
        'created_at' => $attributes['created_at'] ?? now(),
        'updated_at' => now(),
        'expires_at' => $attributes['expires_at'] ?? now()->addHour(),
    ]);

    $refreshExpiresAt = array_key_exists('refresh_expires_at', $attributes) ? $attributes['refresh_expires_at'] : now()->addDays(30);

    if ($refreshExpiresAt !== null) {
        Passport::refreshToken()->newQuery()->forceCreate([
            'id' => Str::random(80),
            'access_token_id' => $token->id,
            'revoked' => false,
            'expires_at' => $refreshExpiresAt,
        ]);
    }

    return $token;
}

describe('admin page', function (): void {
    it('is linked from the user menu and shows the server url', function (): void {
        actingAs(User::factory()->create());

        $this->get(route('filament.admin.pages.dashboard'))
            ->assertOk()
            ->assertSee(McpConnections::getUrl(), escape: false);

        $this->get(McpConnections::getUrl())
            ->assertOk()
            ->assertSeeText(url('/mcp'));
    });

    it('lists only the clients that can still use or refresh one of your tokens', function (): void {
        $user = User::factory()->create();
        $claude = connectedClient('Claude');
        $refreshable = connectedClient('Claude Code');
        $expired = connectedClient('Expired CLI');
        $revoked = connectedClient('Revoked app');
        $someoneElses = connectedClient('Colleague client');
        grantToken($user, $claude);
        grantToken($user, $refreshable, ['expires_at' => now()->subDay()->toDateTimeString()]);
        grantToken($user, $expired, ['expires_at' => now()->subDay()->toDateTimeString(), 'refresh_expires_at' => now()->subHour()->toDateTimeString()]);
        grantToken($user, $revoked, ['revoked' => true]);
        grantToken(User::factory()->create(), $someoneElses);

        actingAs($user);

        Livewire::test(McpConnections::class)
            ->assertCanSeeTableRecords([(string) $claude->id, (string) $refreshable->id])
            ->assertSee('Claude Code')
            ->assertDontSee('Expired CLI')
            ->assertDontSee('Revoked app')
            ->assertDontSee('Colleague client');
    });

    it('revokes the access and refresh tokens of a client', function (): void {
        $user = User::factory()->create();
        $client = connectedClient('Claude');
        $token = grantToken($user, $client);
        $colleagueToken = grantToken(User::factory()->create(), $client);

        actingAs($user);

        Livewire::test(McpConnections::class)
            ->callAction(TestAction::make('revoke')->table((string) $client->id))
            ->assertNotified('Connection revoked')
            ->assertSee('No connected clients');

        expect($token->refresh()->revoked)->toBeTrue()
            ->and(RefreshToken::query()->where('access_token_id', $token->id)->sole()->revoked)->toBeTrue()
            ->and($colleagueToken->refresh()->revoked)->toBeFalse();
    });
});

describe('MCP tools', function (): void {
    it('lists the connections of the signed-in user with the server url', function (): void {
        $user = User::factory()->create();
        $client = connectedClient('Claude');
        grantToken($user, $client, ['created_at' => '2026-11-01 10:00:00']);
        grantToken($user, $client, ['created_at' => '2026-12-01 10:00:00']);
        grantToken(User::factory()->create(), connectedClient('Colleague client'));

        MiaServer::actingAs($user)->tool(ListConnections::class)
            ->assertOk()
            ->assertStructuredContent([
                'server_url' => url('/mcp'),
                'connections' => [[
                    'id' => (string) $client->id,
                    'name' => 'Claude',
                    'connected_at' => '2026-11-01T10:00:00+00:00',
                    'last_active_at' => '2026-12-01T10:00:00+00:00',
                ]],
            ]);
    });

    it('revokes a connected client so its token stops working', function (): void {
        $user = User::factory()->create();
        $client = connectedClient('Claude');
        $token = grantToken($user, $client);

        MiaServer::actingAs($user)->tool(RevokeConnection::class, ['client_id' => (string) $client->id])
            ->assertOk()
            ->assertStructuredContent(['client_id' => (string) $client->id, 'revoked_tokens' => 1]);

        expect($token->refresh()->revoked)->toBeTrue();
    });

    it('refuses to revoke a client that is not connected to your account', function (): void {
        $colleagueClient = connectedClient('Colleague client');
        $colleagueToken = grantToken(User::factory()->create(), $colleagueClient);

        MiaServer::actingAs(User::factory()->create())->tool(RevokeConnection::class, ['client_id' => (string) $colleagueClient->id])
            ->assertHasErrors(['No connected client with that id.']);

        expect($colleagueToken->refresh()->revoked)->toBeFalse();
    });
});
