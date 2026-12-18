<?php

use App\Mcp\Servers\SlipboxServer;
use App\Models\User;
use Laravel\Passport\Passport;

beforeEach(function () {
    config([
        'services.mcp.user_email' => 'kevin@example.test',
        'fortify.login_allowed_emails' => 'kevin@example.test',
    ]);
});

/**
 * @return array<string, mixed>
 */
function mcpCall(string $method, array $params = [], int $id = 1): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params];
}

function mcpInitialize(): array
{
    return mcpCall('initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);
}

it('asks an agent without a token to sign in, and says where', function () {
    User::factory()->create(['email' => 'kevin@example.test']);

    $response = $this->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();

    expect($response->headers->get('WWW-Authenticate'))
        ->toContain('Bearer')
        ->toContain('resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp/slipbox').'"');
});

it('refuses a token that is not a Passport token', function () {
    User::factory()->create(['email' => 'kevin@example.test']);

    $this->withToken('another-token')->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();
});

it('refuses a token that was not approved for MCP use', function () {
    Passport::actingAs(User::factory()->create(['email' => 'kevin@example.test']), [], 'api');

    $this->postJson('/mcp/slipbox', mcpInitialize())->assertForbidden();
});

it('refuses every account but the configured owner', function () {
    config(['fortify.login_allowed_emails' => 'kevin@example.test,someone@example.test']);
    Passport::actingAs(User::factory()->create(['email' => 'someone@example.test']), ['mcp:use'], 'api');

    $this->postJson('/mcp/slipbox', mcpInitialize())->assertForbidden();
});

it('stays closed while no owner is configured', function () {
    config(['services.mcp.user_email' => '']);
    Passport::actingAs(User::factory()->create(['email' => 'kevin@example.test']), ['mcp:use'], 'api');

    $this->postJson('/mcp/slipbox', mcpInitialize())->assertForbidden();
});

it('refuses the owner once they may no longer sign in', function () {
    config(['fortify.login_allowed_emails' => 'someone-else@example.test']);
    Passport::actingAs(User::factory()->create(['email' => 'kevin@example.test']), ['mcp:use'], 'api');

    $this->postJson('/mcp/slipbox', mcpInitialize())->assertForbidden();
});

it('refuses the owner while their email is unverified', function () {
    Passport::actingAs(User::factory()->unverified()->create(['email' => 'kevin@example.test']), ['mcp:use'], 'api');

    $this->postJson('/mcp/slipbox', mcpInitialize())->assertForbidden();
});

it('initializes and lists every tool in one page for the owner', function () {
    Passport::actingAs(User::factory()->create(['email' => 'kevin@example.test']), ['mcp:use'], 'api');

    $this->postJson('/mcp/slipbox', mcpInitialize())
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-11-25')
        ->assertJsonPath('result.serverInfo.name', 'Slipbox');

    $tools = $this
        ->withHeader('MCP-Protocol-Version', '2025-11-25')
        ->postJson('/mcp/slipbox', mcpCall('tools/list', id: 2))
        ->assertOk()
        ->assertJsonMissingPath('result.nextCursor')
        ->json('result.tools');

    $registered = (new ReflectionProperty(SlipboxServer::class, 'tools'))->getDefaultValue();
    expect(array_column($tools, 'name'))->toHaveCount(count($registered))->toEqualCanonicalizing([
        'item_read', 'item_write', 'item_delete', 'highlight_write', 'highlight_delete',
        'feed_read', 'feed_write', 'feed_items_archive', 'feed_items_delete', 'feed_delete',
        'inbox_read', 'inbox_write', 'inbox_delete', 'note_read', 'note_write', 'note_delete', 'margin_ai_ask',
        'literature_read', 'literature_write', 'literature_delete',
        'keyword_index_read', 'keyword_index_write', 'keyword_index_delete',
        'project_read', 'project_write', 'project_delete',
    ]);

    foreach ($tools as $tool) {
        $annotations = $tool['annotations'];
        $kind = substr($tool['name'], strrpos($tool['name'], '_') + 1);

        expect($annotations)->toHaveKey('openWorldHint');

        if ($kind === 'read') {
            expect($annotations)->readOnlyHint->toBeTrue();
        } else {
            expect($annotations)->not->toHaveKey('readOnlyHint')->toHaveKey('destructiveHint');
        }

        if ($kind === 'delete') {
            expect($annotations['destructiveHint'])->toBeTrue()
                ->and($tool['inputSchema']['properties'])->toHaveKey('confirm');
        }
    }
});

it('acts as the owner through a tool call', function () {
    $owner = User::factory()->create(['email' => 'kevin@example.test']);
    Passport::actingAs($owner, ['mcp:use'], 'api');
    $owner->notes()->create(['type' => 'fleeting', 'body' => 'Mine']);
    User::factory()->create()->notes()->create(['type' => 'fleeting', 'body' => 'Not mine']);

    $this
        ->withHeader('MCP-Protocol-Version', '2025-11-25')
        ->postJson('/mcp/slipbox', mcpCall('tools/call', ['name' => 'inbox_read', 'arguments' => []], 3))
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.now.0.body', 'Mine')
        ->assertJsonCount(1, 'result.structuredContent.now');
});

it('refuses the owner\'s browser session cookie, so only an approved agent can call it', function () {
    $owner = User::factory()->create(['email' => 'kevin@example.test']);

    $this->actingAs($owner)->withSession(['_token' => 'session-csrf']);
    $cookie = collect($this->post('/oauth/token/refresh', ['_token' => 'session-csrf'])->assertOk()->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === 'laravel_token');
    expect($cookie)->not->toBeNull();

    auth()->forgetGuards();
    $this->call('POST', '/mcp/slipbox', [], ['laravel_token' => $cookie->getValue()], [], [
        'HTTP_X_CSRF_TOKEN' => 'session-csrf',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json, text/event-stream',
        'HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25',
    ], (string) json_encode(mcpCall('tools/list')))->assertForbidden();
});
