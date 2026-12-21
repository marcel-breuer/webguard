<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\ApiKeyAbility;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\ApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use stdClass;
use Tests\TestCase;

class McpIncidentListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create();
        config(['external_api.rate_limit_per_minute' => 500]);
    }

    public function test_list_incidents_filters_state_monitoring_and_dates_and_paginates(): void
    {
        $user = User::factory()->create();
        $firstMonitoring = Monitoring::factory()->for($user)->create();
        $secondMonitoring = Monitoring::factory()->for($user)->create();
        $old = $this->incident($firstMonitoring, '2026-01-02', null);
        $resolved = $this->incident($firstMonitoring, '2026-01-05', '2026-01-06');
        $new = $this->incident($secondMonitoring, '2026-01-08', null);
        $token = $this->key($user, ApiKeyAbility::MANAGEMENT_READ);
        $headers = $this->initialize($token);

        $this->callTool($token, $headers, ['state' => 'open'])
            ->assertJsonPath('result.structuredContent.data.total', 2)
            ->assertJsonPath('result.structuredContent.data.data.0.id', $new->id);
        $this->callTool($token, $headers, ['state' => 'resolved'])
            ->assertJsonPath('result.structuredContent.data.total', 1)
            ->assertJsonPath('result.structuredContent.data.data.0.id', $resolved->id);
        $this->callTool($token, $headers, ['state' => 'all', 'monitoring_id' => $firstMonitoring->id, 'from' => '2026-01-03', 'to' => '2026-01-07'])
            ->assertJsonPath('result.structuredContent.data.total', 1)
            ->assertJsonPath('result.structuredContent.data.data.0.id', $resolved->id);
        $paged = $this->callTool($token, $headers, ['state' => 'all', 'per_page' => 1, 'page' => 2]);
        $paged->assertJsonPath('result.structuredContent.data.total', 3)
            ->assertJsonPath('result.structuredContent.data.current_page', 2)
            ->assertJsonPath('result.structuredContent.data.data.0.id', $resolved->id);
        $this->assertNotSame($old->id, $new->id);
    }

    public function test_list_incidents_rejects_invalid_date_ranges(): void
    {
        $user = User::factory()->create();
        $token = $this->key($user, ApiKeyAbility::MANAGEMENT_READ);
        $headers = $this->initialize($token);

        $malformed = $this->callTool($token, $headers, ['from' => 'yesterday']);
        $this->assertStringContainsString('Invalid parameters', (string) $malformed->getContent());

        $reversed = $this->callTool($token, $headers, ['from' => '2026-02-02', 'to' => '2026-02-01']);
        $this->assertStringContainsString('HTTP 422', (string) $reversed->getContent());
    }

    public function test_list_incidents_exposes_only_owned_and_team_monitorings_for_read_abilities(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $team = Team::factory()->create();
        TeamMembership::factory()->create(['team_id' => $team->id, 'user_id' => $member->id]);
        $mine = $this->incident(Monitoring::factory()->for($owner)->create(['name' => 'Mine']), '2026-01-02', null);
        $shared = $this->incident(Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id, 'name' => 'Shared']), '2026-01-03', null);
        $foreign = $this->incident(Monitoring::factory()->for(User::factory()->create())->create(['name' => 'Hidden']), '2026-01-04', null);

        foreach ([ApiKeyAbility::MANAGEMENT_READ] as $ability) {
            $token = $this->key($member, $ability);
            $headers = $this->initialize($token);
            $response = $this->callTool($token, $headers, ['state' => 'all']);
            $response->assertJsonPath('result.structuredContent.data.total', 1)
                ->assertJsonPath('result.structuredContent.data.data.0.id', $shared->id);
            $this->assertStringNotContainsString('Hidden', (string) $response->getContent());
            $this->assertNotSame($mine->id, $foreign->id);
        }
    }

    private function incident(Monitoring $monitoring, string $down, ?string $up): Incident
    {
        return Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => $down,
            'up_at' => $up,
        ]);
    }

    private function key(User $user, ApiKeyAbility $ability): string
    {
        return $user->createToken(ApiKeyService::storedName('incident-list'), [$ability->value])->plainTextToken;
    }

    /** @return array<string, string> */
    private function initialize(string $token): array
    {
        $response = $this->rpc($token, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'clientInfo' => ['name' => 'test', 'version' => '1'], 'capabilities' => new stdClass()]]);
        return ['Mcp-Session-Id' => (string) $response->headers->get('Mcp-Session-Id'), 'Mcp-Protocol-Version' => '2025-11-25'];
    }

    /** @param array<string, mixed> $arguments */
    private function callTool(string $token, array $headers, array $arguments): TestResponse
    {
        return $this->rpc($token, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'list_incidents', 'arguments' => $arguments]], $headers)->assertOk();
    }

    /** @param array<string, mixed> $payload @param array<string, string> $headers */
    private function rpc(string $token, array $payload, array $headers = []): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json, text/event-stream', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . mb_strtoupper(str_replace('-', '_', $name))] = $value;
        }
        return $this->call('POST', '/api/mcp', server: $server, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
