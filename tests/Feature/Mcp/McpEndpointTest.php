<?php

use App\Mcp\Servers\SlipboxServer;
use App\Models\User;

beforeEach(function () {
    config([
        'services.mcp.bearer_token' => 'private-mcp-token',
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

it('refuses a request without a bearer token', function () {
    User::factory()->create(['email' => 'kevin@example.test']);

    $this->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized()->assertExactJson(['message' => 'Unauthorized.']);
});

it('refuses a wrong bearer token', function () {
    User::factory()->create(['email' => 'kevin@example.test']);

    $this->withToken('another-token')->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();
});

it('stays closed while no token is configured', function () {
    config(['services.mcp.bearer_token' => '']);
    User::factory()->create(['email' => 'kevin@example.test']);

    $this->withToken('')->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();
});

it('refuses the right token when the user may not sign in', function () {
    config(['fortify.login_allowed_emails' => 'someone-else@example.test']);
    User::factory()->create(['email' => 'kevin@example.test']);

    $this->withToken('private-mcp-token')->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();
});

it('refuses the right token when the user has not verified their email', function () {
    User::factory()->unverified()->create(['email' => 'kevin@example.test']);

    $this->withToken('private-mcp-token')->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();
});

it('refuses the right token when the user does not exist', function () {
    $this->withToken('private-mcp-token')->postJson('/mcp/slipbox', mcpInitialize())->assertUnauthorized();
});

it('initializes and lists every tool in one page with the right token', function () {
    User::factory()->create(['email' => 'kevin@example.test']);

    $this->withToken('private-mcp-token')->postJson('/mcp/slipbox', mcpInitialize())
        ->assertOk()
        ->assertJsonPath('result.protocolVersion', '2025-11-25')
        ->assertJsonPath('result.serverInfo.name', 'Slipbox');

    $tools = $this->withToken('private-mcp-token')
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

it('acts as the configured user through a tool call', function () {
    $owner = User::factory()->create(['email' => 'kevin@example.test']);
    $owner->notes()->create(['type' => 'fleeting', 'body' => 'Mine']);
    User::factory()->create()->notes()->create(['type' => 'fleeting', 'body' => 'Not mine']);

    $this->withToken('private-mcp-token')
        ->withHeader('MCP-Protocol-Version', '2025-11-25')
        ->postJson('/mcp/slipbox', mcpCall('tools/call', ['name' => 'inbox_read', 'arguments' => []], 3))
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.now.0.body', 'Mine')
        ->assertJsonCount(1, 'result.structuredContent.now');
});
