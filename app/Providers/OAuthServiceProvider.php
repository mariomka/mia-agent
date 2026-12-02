<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\Scope;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

final class OAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Passport::$deviceCodeGrantEnabled = false;
        Passport::ignoreRoutes();
    }

    public function boot(): void
    {
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::defaultScopes([Registrar::OAUTH_SCOPE]);
        Passport::authorizationView($this->authorizationView(...));

        RateLimiter::for('mcp-oauth', fn (Request $request): Limit => Limit::perMinute(30)->by((string) $request->ip()));
        RateLimiter::for('oauth-token', fn (Request $request): Limit => Limit::perMinute(60)->by((string) $request->ip()));
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function authorizationView(array $parameters): Response
    {
        $client = $parameters['client'] ?? null;
        $request = $parameters['request'] ?? null;
        $scopes = $parameters['scopes'] ?? null;
        $authToken = $parameters['authToken'] ?? null;

        throw_unless(
            $client instanceof Client && $request instanceof Request && is_array($scopes) && is_string($authToken),
            LogicException::class,
            'Passport passed unexpected authorization view parameters.',
        );

        return Inertia::render('AuthorizeClient', [
            'client' => ['name' => $client->name],
            'user' => ['email' => $request->user()?->email],
            'redirectOrigin' => $this->origin($this->redirectUri($client, $request)),
            'scopes' => collect($scopes)->whereInstanceOf(Scope::class)->map(fn (Scope $scope): string => $scope->id)->values()->all(),
            'authToken' => $authToken,
            'csrfToken' => csrf_token(),
        ])->toResponse($request);
    }

    /**
     * Without a redirect_uri the authorization server falls back to the client's only registered one, so the screen does too.
     */
    private function redirectUri(Client $client, Request $request): string
    {
        $requestedRedirectUri = $request->string('redirect_uri')->toString();
        $hasRequestedRedirectUri = $requestedRedirectUri !== '';
        $registeredRedirectUris = $client->getAttribute('redirect_uris');
        $registeredRedirectUri = is_array($registeredRedirectUris) ? ($registeredRedirectUris[0] ?? null) : null;

        return $hasRequestedRedirectUri ? $requestedRedirectUri : (is_string($registeredRedirectUri) ? $registeredRedirectUri : '');
    }

    private function origin(string $url): string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT);

        return $scheme.'://'.$host.($port === null ? '' : ':'.$port);
    }
}
