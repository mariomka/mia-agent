<?php

declare(strict_types=1);

use App\Console\Commands\PruneOAuthClientsCommand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Token;

pest()->use(RefreshDatabase::class);

function publicClient(int $daysAgo): Client
{
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', ['http://localhost/callback'], confidential: false);
    $client->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

    return $client;
}

it('deletes old public clients that never got a token and keeps the rest', function (): void {
    $abandoned = publicClient(PruneOAuthClientsCommand::GRACE_DAYS + 1);
    $recent = publicClient(1);
    $connected = publicClient(PruneOAuthClientsCommand::GRACE_DAYS + 1);
    Token::query()->forceCreate([
        'id' => 'token-1',
        'user_id' => User::factory()->create()->id,
        'client_id' => $connected->id,
        'scopes' => ['mcp:use'],
        'revoked' => false,
        'expires_at' => now()->addHour(),
    ]);

    $this->artisan('oauth:prune-clients')->assertSuccessful();

    expect(Client::query()->pluck('id')->sort()->values()->all())->toBe(collect([$recent->id, $connected->id])->sort()->values()->all())
        ->and(Client::query()->whereKey($abandoned->id)->exists())->toBeFalse();
});
