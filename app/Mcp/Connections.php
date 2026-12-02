<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

/**
 * The OAuth clients a user has connected to the MCP server, as long as one of their tokens can still be used or refreshed.
 */
final class Connections
{
    /**
     * @return array<string, array{id: string, name: string, connected_at: string|null, last_active_at: string|null}>
     */
    public static function forUser(User $user): array
    {
        /** @var Collection<int, Token> $activeTokens */
        $activeTokens = $user->tokens()
            ->with('client:id,name')
            ->where('revoked', false)
            ->where(fn (Builder $query): Builder => $query
                ->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn (Builder $refreshTokens): Builder => $refreshTokens
                    ->where('revoked', false)
                    ->where('expires_at', '>', now())))
            ->latest()
            ->get();

        $connections = [];

        foreach ($activeTokens->groupBy('client_id') as $clientTokens) {
            /** @var Token $latestToken */
            $latestToken = $clientTokens->first();
            /** @var Token $firstToken */
            $firstToken = $clientTokens->last();
            $clientId = (string) $latestToken->client_id;

            $connections[$clientId] = [
                'id' => $clientId,
                'name' => (string) $latestToken->client?->name,
                'connected_at' => $firstToken->created_at?->toIso8601String(),
                'last_active_at' => $latestToken->created_at?->toIso8601String(),
            ];
        }

        return $connections;
    }

    /**
     * Revokes every access and refresh token the user granted to the client, and returns how many access tokens it revoked.
     */
    public static function revoke(User $user, string $clientId): int
    {
        $tokenIds = $user->tokens()->where('client_id', $clientId)->where('revoked', false)->pluck('id');

        DB::transaction(function () use ($tokenIds): void {
            Passport::token()->newQuery()->whereKey($tokenIds)->update(['revoked' => true]);
            Passport::refreshToken()->newQuery()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
        });

        return $tokenIds->count();
    }

    public static function serverUrl(): string
    {
        return url('/mcp');
    }
}
