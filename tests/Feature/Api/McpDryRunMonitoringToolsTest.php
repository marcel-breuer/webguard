<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\ApiKeyAbility;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\Package;
use App\Models\User;
use App\Services\ApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

class McpDryRunMonitoringToolsTest extends TestCase
{
    use RefreshDatabase;

    private const PROTOCOL = '2025-11-25';

    protected function setUp(): void
    {
        parent::setUp();

        Package::factory()->create(['monitoring_limit' => 2]);
        config(['external_api.rate_limit_per_minute' => 500]);
    }

    private function writer(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $token = $this->key($user, [ApiKeyAbility::MANAGEMENT_WRITE]);

        return [$user, $token, $this->initialize($token)];
    }

    public function test_update_monitoring_dry_run_lists_only_differing_fields_and_persists_nothing(): void
    {
        [$user, $token, $session] = $this->writer();
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Before']);
        $updatedAt = $monitoring->updated_at;

        $this->callTool($token, $session, 'update_monitoring', ['monitoring_id' => (string) $monitoring->getKey(), 'name' => 'After', 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.tool', 'update_monitoring')
            ->assertJsonPath('result.structuredContent.would_execute', true)
            ->assertJsonPath('result.structuredContent.changes.0.field', 'name')
            ->assertJsonPath('result.structuredContent.changes.0.from', 'Before')
            ->assertJsonPath('result.structuredContent.changes.0.to', 'After');

        $this->callTool($token, $session, 'update_monitoring', ['monitoring_id' => (string) $monitoring->getKey(), 'name' => 'Before', 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.changes', [])
            ->assertJsonPath('result.structuredContent.warnings.0', 'no changes');

        $this->assertSame('Before', $monitoring->fresh()->name);
        $this->assertEquals($updatedAt, $monitoring->fresh()->updated_at);
    }

    public function test_delete_and_reset_dry_runs_report_impact_without_deleting(): void
    {
        [$user, $token, $session] = $this->writer();
        $monitoring = Monitoring::factory()->for($user)->create();
        $group = MonitoringGroup::factory()->for($user)->create();
        $group->monitorings()->attach($monitoring);

        foreach (['delete_monitoring', 'reset_monitoring_results'] as $tool) {
            $this->callTool($token, $session, $tool, ['monitoring_id' => (string) $monitoring->getKey(), 'dry_run' => true])
                ->assertJsonPath('result.structuredContent.tool', $tool)
                ->assertJsonPath('result.structuredContent.target.id', (string) $monitoring->getKey())
                ->assertJsonPath('result.structuredContent.impact.group_memberships', 1)
                ->assertJsonPath('result.structuredContent.impact.incidents', 0);
        }

        $this->assertNotNull(Monitoring::query()->find($monitoring->getKey()));
        $this->assertNull($monitoring->fresh()->deleted_at);
    }

    public function test_group_dry_runs_authorize_and_do_not_change_groups(): void
    {
        [$user, $token, $session] = $this->writer();
        $group = MonitoringGroup::factory()->for($user)->create(['name' => 'Mine']);
        $group->monitorings()->attach(Monitoring::factory()->for($user)->create());
        $foreign = MonitoringGroup::factory()->for(User::factory()->create())->create();

        $this->callTool($token, $session, 'delete_monitoring_group', ['group_id' => (string) $group->getKey(), 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.impact.monitorings_untouched', 1);
        $this->callTool($token, $session, 'create_monitoring_group', ['name' => 'Preview only', 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.target.id', 'new');
        $this->callTool($token, $session, 'update_monitoring_group', ['group_id' => (string) $foreign->getKey(), 'name' => 'x', 'dry_run' => true])
            ->assertJsonPath('result.isError', true);

        $this->assertDatabaseHas('monitoring_groups', ['id' => $group->getKey(), 'name' => 'Mine']);
        $this->assertDatabaseMissing('monitoring_groups', ['name' => 'Preview only']);
    }

    public function test_foreign_targets_are_rejected_like_the_real_call(): void
    {
        [, $token, $session] = $this->writer();
        $foreign = Monitoring::factory()->for(User::factory()->create())->create();

        foreach (['update_monitoring' => ['name' => 'x'], 'delete_monitoring' => [], 'reset_monitoring_results' => [], 'pause_monitoring' => [], 'cancel_one_off_maintenance' => []] as $tool => $extra) {
            $this->callTool($token, $session, $tool, ['monitoring_id' => (string) $foreign->getKey(), 'dry_run' => true] + $extra)
                ->assertJsonPath('result.isError', true);
        }
    }

    public function test_create_monitoring_dry_run_warns_when_the_package_limit_is_reached(): void
    {
        [$user, $token, $session] = $this->writer();

        $this->callTool($token, $session, 'create_monitoring', ['name' => 'New', 'type' => 'http', 'status' => 'active', 'preferred_location' => 'eu', 'preferred_locations' => ['eu'], 'target' => 'https://example.test', 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.would_execute', true);

        Monitoring::factory()->for($user)->count(2)->create();

        $this->callTool($token, $session, 'create_monitoring', ['name' => 'New', 'type' => 'http', 'status' => 'active', 'preferred_location' => 'eu', 'preferred_locations' => ['eu'], 'target' => 'https://example.test', 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.would_execute', false)
            ->assertJsonPath('result.structuredContent.warnings.0', 'monitoring limit reached');
        $this->assertDatabaseMissing('monitorings', ['name' => 'New']);
    }

    public function test_maintenance_dry_runs_preview_without_writing(): void
    {
        [$user, $token, $session] = $this->writer();
        $monitoring = Monitoring::factory()->for($user)->create();

        $this->callTool($token, $session, 'schedule_maintenance', ['mode' => 'one_off', 'scope' => 'monitoring', 'monitoring_id' => (string) $monitoring->getKey(), 'maintenance_from' => '2030-01-01T10:00:00Z', 'maintenance_until' => '2030-01-01T11:00:00Z', 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.target.type', 'monitoring')
            ->assertJsonPath('result.structuredContent.changes.0.to.maintenance_until', '2030-01-01T11:00:00Z');
        $this->assertNull($monitoring->fresh()->maintenance_from);

        $this->callTool($token, $session, 'cancel_one_off_maintenance', ['monitoring_id' => (string) $monitoring->getKey(), 'dry_run' => true])
            ->assertJsonPath('result.structuredContent.warnings.0', 'no one-off maintenance window exists');
    }

    public function test_read_only_keys_cannot_dry_run_write_tools(): void
    {
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create();
        $token = $this->key($user, [ApiKeyAbility::MANAGEMENT_READ]);
        $session = $this->initialize($token);

        $this->assertNotContains('delete_monitoring', $this->rpc($token, $session, 'tools/list')->json('result.tools.*.name'));
        $this->postMcp(['jsonrpc' => '2.0', 'id' => 900, 'method' => 'tools/call', 'params' => ['name' => 'delete_monitoring', 'arguments' => ['monitoring_id' => (string) $monitoring->getKey(), 'dry_run' => true]]], $token, $this->sessionHeaders($session))
            ->assertJsonMissingPath('result.structuredContent.impact');
    }

    /**
     * @param  list<ApiKeyAbility>  $abilities
     */
    private function key(User $user, array $abilities): string
    {
        return $user->createToken(
            ApiKeyService::storedName('mcp-test'),
            array_map(static fn (ApiKeyAbility $ability): string => $ability->value, $abilities)
        )->plainTextToken;
    }

    private function initialize(string $token): string
    {
        $response = $this->postMcp([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => [
                'protocolVersion' => self::PROTOCOL,
                'clientInfo' => ['name' => 'test-client', 'version' => '1.0.0'],
                'capabilities' => new stdClass(),
            ],
        ], $token)->assertOk();
        $session = (string) $response->headers->get('Mcp-Session-Id');
        $this->postMcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $token, $this->sessionHeaders($session))->assertAccepted();

        return $session;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function rpc(string $token, string $session, string $method, array $params = []): TestResponse
    {
        static $id = 100;
        $payload = ['jsonrpc' => '2.0', 'id' => ++$id, 'method' => $method];

        if ($params !== []) {
            $payload['params'] = $params;
        }

        return $this->postMcp($payload, $token, $this->sessionHeaders($session))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function callTool(string $token, string $session, string $name, array $arguments): TestResponse
    {
        return $this->rpc($token, $session, 'tools/call', ['name' => $name, 'arguments' => $arguments === [] ? new stdClass() : $arguments]);
    }

    /**
     * @return array<string, string>
     */
    private function sessionHeaders(string $session): array
    {
        return ['Mcp-Session-Id' => $session, 'Mcp-Protocol-Version' => self::PROTOCOL];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function postMcp(array $payload, string $token, array $headers = []): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];

        foreach ($headers as $name => $value) {
            $server['HTTP_' . mb_strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->call('POST', '/api/mcp', server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
