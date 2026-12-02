<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Connections;

use App\Mcp\Connections;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the MCP clients connected to your account, such as Claude or Claude Code, with when each connected and last got a token. Also returns the MCP server URL.')]
#[IsReadOnly]
#[IsOpenWorld(false)]
final class ListConnections extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        $user = $request->user();
        assert($user instanceof User);

        return Response::structured([
            'server_url' => Connections::serverUrl(),
            'connections' => array_values(Connections::forUser($user)),
        ]);
    }
}
