<?php

declare(strict_types=1);

return [

    /*
     * Redirect URIs a dynamically registered OAuth client may use: Claude (web, desktop and Code),
     * ChatGPT, and loopback ports for CLIs and the MCP Inspector.
     */
    'redirect_domains' => [
        'https://claude.ai',
        'https://claude.com',
        'https://chatgpt.com',
        'http://localhost',
        'http://127.0.0.1',
    ],

    'custom_schemes' => [
        'cursor',
        'vscode',
    ],

];
