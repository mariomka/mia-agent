<?php

declare(strict_types=1);

return [

    /*
     * Browser MCP clients, such as the MCP Inspector, discover, register, exchange tokens and call the
     * server from their own origin. They authenticate with bearer tokens, never cookies.
     */
    'paths' => [
        '.well-known/oauth-*',
        'oauth/register',
        'oauth/token',
        'mcp',
    ],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['WWW-Authenticate', 'Mcp-Session-Id'],

    'max_age' => 0,

    'supports_credentials' => false,

];
