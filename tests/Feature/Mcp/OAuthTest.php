<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

pest()->use(RefreshDatabase::class);

const LOOPBACK_REDIRECT_URI = 'http://localhost:33418/callback';

function registerPublicClient(string $redirectUri = LOOPBACK_REDIRECT_URI): Client
{
    return resolve(ClientRepository::class)->createAuthorizationCodeGrantClient(
        name: 'Claude Code',
        redirectUris: [$redirectUri],
        confidential: false,
    );
}

/**
 * @return array{verifier: string, challenge: string}
 */
function pkcePair(): array
{
    $verifier = Str::random(64);

    return [
        'verifier' => $verifier,
        'challenge' => mb_rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
    ];
}

/**
 * @param  array<string, string>  $overrides
 */
function authorizeUrl(Client $client, string $challenge, array $overrides = []): string
{
    return route('passport.authorizations.authorize', [
        'client_id' => $client->id,
        'redirect_uri' => LOOPBACK_REDIRECT_URI,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'state-123',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        ...$overrides,
    ]);
}

/**
 * @return array<string, string>
 */
function redirectQuery(TestResponse $response): array
{
    parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);

    /** @var array<string, string> $query */
    return $query;
}

function authTokenFrom(TestResponse $response): string
{
    $authToken = $response->inertiaProps('authToken');

    expect($authToken)->toBeString();

    /** @var string $authToken */
    return $authToken;
}

/**
 * @return array{client: Client, user: User, token: TestResponse}
 */
function connectClient(): array
{
    $client = registerPublicClient();
    $user = User::factory()->create();
    $pkce = pkcePair();

    $consent = test()->actingAs($user)->get(authorizeUrl($client, $pkce['challenge']));
    $approval = test()->post(route('passport.authorizations.approve'), ['auth_token' => authTokenFrom($consent)]);

    $token = test()->postJson(route('passport.token'), [
        'grant_type' => 'authorization_code',
        'client_id' => $client->id,
        'redirect_uri' => LOOPBACK_REDIRECT_URI,
        'code_verifier' => $pkce['verifier'],
        'code' => redirectQuery($approval)['code'],
    ])->assertOk();

    return ['client' => $client, 'user' => $user, 'token' => $token];
}

describe('discovery', function (): void {
    it('asks unauthenticated MCP clients to discover the authorization server', function (): void {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"');
    });

    it('answers with the challenge instead of the login redirect whatever the client accepts', function (): void {
        $this->post('/mcp', [], ['Accept' => '*/*'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');
    });

    it('points the MCP endpoint at this app as its authorization server', function (): void {
        $this->getJson('/.well-known/oauth-protected-resource/mcp')
            ->assertOk()
            ->assertExactJson([
                'resource' => url('/mcp'),
                'authorization_servers' => [url('/')],
                'scopes_supported' => ['mcp:use'],
            ]);
    });

    it('describes the authorization server endpoints', function (): void {
        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJson([
                'issuer' => url('/'),
                'authorization_endpoint' => route('passport.authorizations.authorize'),
                'token_endpoint' => route('passport.token'),
                'registration_endpoint' => route('mcp.oauth.register'),
                'code_challenge_methods_supported' => ['S256'],
                'scopes_supported' => ['mcp:use'],
            ]);
    });
});

describe('cors', function (): void {
    it('answers browser preflights on the discovery, OAuth and MCP endpoints', function (string $path, string $method): void {
        $this->call('OPTIONS', $path, server: [
            'HTTP_ORIGIN' => 'http://localhost:6274',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => $method,
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization, content-type, mcp-protocol-version',
        ])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    })->with([
        ['/.well-known/oauth-protected-resource/mcp', 'GET'],
        ['/.well-known/oauth-authorization-server', 'GET'],
        ['/oauth/register', 'POST'],
        ['/oauth/token', 'POST'],
        ['/mcp', 'POST'],
    ]);

    it('lets a browser client read the MCP challenge', function (): void {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Origin' => 'http://localhost:6274'])
            ->assertUnauthorized()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Expose-Headers', 'WWW-Authenticate, Mcp-Session-Id');
    });

    it('keeps the admin and the participant chat same-origin', function (): void {
        $this->call('OPTIONS', '/chat', server: ['HTTP_ORIGIN' => 'https://evil.example', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    });
});

describe('registration', function (): void {
    it('registers a public client for an allowed redirect uri', function (string $redirectUri): void {
        $this->postJson(route('mcp.oauth.register'), ['client_name' => 'Claude', 'redirect_uris' => [$redirectUri]])
            ->assertCreated()
            ->assertJson(['redirect_uris' => [$redirectUri], 'token_endpoint_auth_method' => 'none']);

        expect(Client::query()->sole()->confidential())->toBeFalse();
    })->with([
        'claude.ai' => ['https://claude.ai/api/mcp/auth_callback'],
        'a loopback CLI' => [LOOPBACK_REDIRECT_URI],
    ]);

    it('rejects a redirect uri outside the allowlist', function (string $redirectUri): void {
        $this->postJson(route('mcp.oauth.register'), ['client_name' => 'Phisher', 'redirect_uris' => [$redirectUri]])
            ->assertBadRequest()
            ->assertJson(['error' => 'invalid_redirect_uri']);

        expect(Client::query()->count())->toBe(0);
    })->with([
        'another https origin' => ['https://evil.example/callback'],
        'an unknown scheme' => ['evil://callback'],
    ]);

    it('throttles registrations from one address', function (): void {
        $payload = ['client_name' => 'Spam', 'redirect_uris' => [LOOPBACK_REDIRECT_URI]];

        foreach (range(1, 30) as $attempt) {
            $this->postJson(route('mcp.oauth.register'), $payload)->assertCreated();
        }

        $this->postJson(route('mcp.oauth.register'), $payload)->assertTooManyRequests();
    });
});

describe('authorize', function (): void {
    it('sends guests to the admin login first', function (): void {
        $this->get(authorizeUrl(registerPublicClient(), pkcePair()['challenge']))
            ->assertRedirect(route('filament.admin.auth.login'));
    });

    it('shows the consent screen with the client, the account and where it will redirect', function (): void {
        $user = User::factory()->create(['email' => 'admin@example.com']);

        $this->actingAs($user)
            ->get(authorizeUrl(registerPublicClient('https://claude.ai/api/mcp/auth_callback'), pkcePair()['challenge'], ['redirect_uri' => 'https://claude.ai/api/mcp/auth_callback']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('AuthorizeClient')
                ->where('client', ['name' => 'Claude Code'])
                ->where('user', ['email' => 'admin@example.com'])
                ->where('redirectOrigin', 'https://claude.ai')
                ->where('scopes', ['mcp:use'])
                ->whereType('authToken', 'string')
                ->whereType('csrfToken', 'string'));
    });

    it('shows the registered redirect origin when the client omits redirect_uri', function (): void {
        $client = registerPublicClient('https://claude.ai/api/mcp/auth_callback');
        $url = authorizeUrl($client, pkcePair()['challenge']);
        $urlWithoutRedirectUri = preg_replace('/&redirect_uri=[^&]+/', '', $url);
        expect($urlWithoutRedirectUri)->not->toContain('redirect_uri');

        $this->actingAs(User::factory()->create())
            ->get($urlWithoutRedirectUri)
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('AuthorizeClient')
                ->where('redirectOrigin', 'https://claude.ai'));
    });

    it('refuses a PKCE challenge that is not S256', function (): void {
        $this->actingAs(User::factory()->create())
            ->get(authorizeUrl(registerPublicClient(), pkcePair()['challenge'], ['code_challenge_method' => 'plain']))
            ->assertBadRequest()
            ->assertJson(['error' => 'invalid_request']);
    });

    it('grants the MCP scope when the client asks for none', function (): void {
        $this->actingAs(User::factory()->create())
            ->get(authorizeUrl(registerPublicClient(), pkcePair()['challenge'], ['scope' => '']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('scopes', ['mcp:use']));
    });

    it('sends the user back to the client with an error when they deny', function (): void {
        $consent = $this->actingAs(User::factory()->create())->get(authorizeUrl(registerPublicClient(), pkcePair()['challenge']));

        $response = $this->delete(route('passport.authorizations.deny'), ['auth_token' => authTokenFrom($consent)]);

        expect($response->headers->get('Location'))->toStartWith(LOOPBACK_REDIRECT_URI)
            ->and(redirectQuery($response))->toMatchArray(['error' => 'access_denied', 'state' => 'state-123']);
    });
});

describe('token exchange', function (): void {
    it('issues a token that calls the MCP server once the user approves with PKCE', function (): void {
        ['user' => $user, 'token' => $token] = connectClient();

        expect($token->json('expires_in'))->toBe(3600)
            ->and($user->tokens()->sole()->scopes)->toBe(['mcp:use']);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
            'Authorization' => 'Bearer '.$token->json('access_token'),
            'Accept' => 'application/json, text/event-stream',
        ])
            ->assertOk()
            ->assertJsonPath('result.tools.0.name', 'list-interviews');
    });

    it('refuses to exchange a code without the matching PKCE verifier', function (): void {
        $client = registerPublicClient();
        $consent = $this->actingAs(User::factory()->create())->get(authorizeUrl($client, pkcePair()['challenge']));
        $approval = $this->post(route('passport.authorizations.approve'), ['auth_token' => authTokenFrom($consent)]);

        $this->postJson(route('passport.token'), [
            'grant_type' => 'authorization_code',
            'client_id' => $client->id,
            'redirect_uri' => LOOPBACK_REDIRECT_URI,
            'code_verifier' => pkcePair()['verifier'],
            'code' => redirectQuery($approval)['code'],
        ])->assertBadRequest()->assertJson(['error' => 'invalid_grant']);
    });

    it('refreshes the token with the refresh token it issued', function (): void {
        ['client' => $client, 'token' => $token] = connectClient();

        $refreshed = $this->postJson(route('passport.token'), [
            'grant_type' => 'refresh_token',
            'client_id' => $client->id,
            'refresh_token' => $token->json('refresh_token'),
        ])->assertOk();

        expect($refreshed->json('access_token'))->not->toBe($token->json('access_token'));
    });

    it('refuses the client credentials grant', function (): void {
        $client = resolve(ClientRepository::class)->createClientCredentialsGrantClient('Backend');

        $this->postJson(route('passport.token'), [
            'grant_type' => 'client_credentials',
            'client_id' => $client->id,
            'client_secret' => $client->plainSecret,
            'scope' => 'mcp:use',
        ])->assertBadRequest()->assertJson(['error' => 'unsupported_grant_type']);
    });
});
