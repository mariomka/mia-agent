<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Connections;

use App\Mcp\Connections;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;

#[Description('Revoke a connected MCP client: its access and refresh tokens stop working at once, and it must sign in again to reconnect. Revoking the client you are using ends this connection.')]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
final class RevokeConnection extends Tool
{
    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'client_id' => $schema->string()->description('Id of the client, from list-connections.')->required(),
        ];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
        ]);
        /** @var string $clientId */
        $clientId = $validated['client_id'];
        $user = $request->user();
        assert($user instanceof User);

        $isConnected = array_key_exists($clientId, Connections::forUser($user));

        if (! $isConnected) {
            return Response::error('No connected client with that id.');
        }

        return Response::structured([
            'client_id' => $clientId,
            'revoked_tokens' => Connections::revoke($user, $clientId),
        ]);
    }
}
