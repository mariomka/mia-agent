<?php

declare(strict_types=1);

use App\Http\Middleware\RequireS256CodeChallenge;
use App\Http\Middleware\RestrictOAuthGrantTypes;
use App\Mcp\Servers\MiaServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Laravel\Passport\Http\Middleware\CheckToken;

Route::middleware('throttle:mcp-oauth')->group(function (): void {
    Mcp::oauthRoutes();
});

// Passport's own routes are ignored (OAuthServiceProvider), so only the authorization code and refresh flows exist.
Route::prefix('oauth')->name('passport.')->group(function (): void {
    Route::post('token', [AccessTokenController::class, 'issueToken'])
        ->middleware(['throttle:oauth-token', RestrictOAuthGrantTypes::class])
        ->name('token');

    Route::get('authorize', [AuthorizationController::class, 'authorize'])
        ->middleware(['web', RequireS256CodeChallenge::class])
        ->name('authorizations.authorize');

    Route::middleware(['web', 'auth'])->group(function (): void {
        Route::post('authorize', [ApproveAuthorizationController::class, 'approve'])->name('authorizations.approve');
        Route::delete('authorize', [DenyAuthorizationController::class, 'deny'])->name('authorizations.deny');
    });
});

Mcp::web('mcp', MiaServer::class)
    ->middleware(['auth:api', CheckToken::using(Registrar::OAUTH_SCOPE)])
    ->name('mcp');
