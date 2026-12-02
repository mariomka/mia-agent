<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

pest()->use(RefreshDatabase::class);

it('lists every tool with read-only and destructive hints for the client', function (): void {
    Passport::actingAs(User::factory()->create(), ['mcp:use'], 'api');

    $tools = collect($this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream'])
        ->assertOk()
        ->json('result.tools'))
        ->mapWithKeys(fn (array $tool): array => [$tool['name'] => $tool['annotations']['readOnlyHint'] ?? false]);

    expect($tools->all())->toBe([
        'list-interviews' => true,
        'get-interview' => true,
        'create-interview' => false,
        'update-interview' => false,
        'delete-interview' => false,
        'get-interview-url' => true,
        'search-sessions' => true,
        'get-session' => true,
        'delete-sessions' => false,
        'get-interview-report' => true,
        'list-connections' => true,
        'revoke-connection' => false,
    ]);
});

it('rejects a token without the MCP scope', function (): void {
    Passport::actingAs(User::factory()->create(), [], 'api');

    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], ['Accept' => 'application/json, text/event-stream'])
        ->assertForbidden();
});
