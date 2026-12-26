<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\MonitoringSslResult;
use App\Models\Package;
use App\Models\ServerInstance;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

class InternalMonitoringCallbackTest extends TestCase
{
    private string $originalTimezone;

    private string $originalPhpTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalTimezone = (string) config('app.timezone');
        $this->originalPhpTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        config(['app.timezone' => $this->originalTimezone]);
        date_default_timezone_set($this->originalPhpTimezone);

        parent::tearDown();
    }

    public function test_submitted_monitoring_timestamps_keep_their_instants_in_berlin(): void
    {
        config(['app.timezone' => 'Europe/Berlin']);
        date_default_timezone_set('Europe/Berlin');
        Package::factory()->create();
        $user = User::factory()->create();
        $instance = $this->serverInstance('berlin-callback-timezone');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $instance->code,
            'preferred_locations' => [$instance->code],
        ]);
        $domain = Monitoring::factory()->domainExpiration()->for($user)->create([
            'preferred_location' => $instance->code,
            'preferred_locations' => [$instance->code],
            'target' => 'timezone.example.test',
        ]);

        foreach ([
            ['down' => '2026-01-15T17:00:00Z', 'up' => '2026-01-15T17:30:00Z', 'issued' => '2026-01-01T10:00:00Z', 'expires' => '2026-02-01T10:00:00Z', 'checked' => '2026-01-15T17:10:00Z'],
            ['down' => '2026-07-15T17:00:00Z', 'up' => '2026-07-15T17:30:00Z', 'issued' => '2026-07-01T10:00:00Z', 'expires' => '2026-08-01T10:00:00Z', 'checked' => '2026-07-15T17:10:00Z'],
        ] as $dates) {
            $this->withHeaders($this->instanceHeaders($instance))
                ->postJson(route('instances.incidents.store'), ['monitoring_id' => $monitoring->id, 'down_at' => $dates['down']])
                ->assertOk();
            $incident = Incident::query()->where('monitoring_id', $monitoring->id)->whereNull('up_at')->firstOrFail();
            $this->assertSame(strtotime($dates['down']), $incident->fresh()->down_at->getTimestamp());

            $this->withHeaders($this->instanceHeaders($instance))
                ->putJson(route('instances.incidents.update', $monitoring), ['up_at' => $dates['up']])
                ->assertOk();
            $this->assertSame(strtotime($dates['up']), $incident->fresh()->up_at->getTimestamp());

            $this->withHeaders($this->instanceHeaders($instance))
                ->postJson(route('instances.ssl-results.store'), [
                    'monitoring_id' => $monitoring->id,
                    'is_valid' => true,
                    'issued_at' => $dates['issued'],
                    'expires_at' => $dates['expires'],
                ])->assertOk();
            $ssl = MonitoringSslResult::query()->where('monitoring_id', $monitoring->id)->firstOrFail()->fresh();
            $this->assertSame(strtotime($dates['issued']), $ssl->issued_at->getTimestamp());
            $this->assertSame(strtotime($dates['expires']), $ssl->expires_at->getTimestamp());

            $this->withHeaders($this->instanceHeaders($instance))
                ->postJson(route('instances.domain-results.store'), [
                    'monitoring_id' => $domain->id,
                    'is_valid' => true,
                    'expires_at' => $dates['expires'],
                    'checked_at' => $dates['checked'],
                ])->assertOk();
            $domainResult = $domain->fresh()->domainResult;
            $this->assertSame(strtotime($dates['expires']), $domainResult->expires_at->getTimestamp());
            $this->assertSame(strtotime($dates['checked']), $domainResult->checked_at->getTimestamp());
        }
    }

    public function test_instance_can_store_and_close_incidents_for_assigned_monitoring(): void
    {
        Date::setTestNow('2026-06-27 09:00:00');
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-1');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);

        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->postJson(route('instances.incidents.store'), [
                'monitoring_id' => $monitoring->id,
                'down_at' => Date::now()->subMinutes(10)->toDateTimeString(),
            ])->assertOk()
            ->assertJsonPath('message', 'Incident stored successfully.');

        $this->assertDatabaseHas('incidents', [
            'monitoring_id' => $monitoring->id,
            'up_at' => null,
        ]);

        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->putJson(route('instances.incidents.update', $monitoring), [
                'up_at' => Date::now()->toDateTimeString(),
            ])->assertOk()
            ->assertJsonPath('message', 'Incident updated successfully.');

        $this->assertNotNull(Incident::query()->where('monitoring_id', $monitoring->id)->firstOrFail()->up_at);
    }

    public function test_instance_update_incident_returns_not_found_without_open_incident(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-2');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);

        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->putJson(route('instances.incidents.update', $monitoring), [
                'up_at' => now()->toDateTimeString(),
            ])->assertNotFound()
            ->assertJsonPath('message', 'No open incident found for this monitoring.');
    }

    public function test_instance_can_store_ssl_and_domain_results_for_assigned_monitoring(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-3');
        $httpMonitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);
        $domainMonitoring = Monitoring::factory()->domainExpiration()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
            'type' => MonitoringType::DOMAIN_EXPIRATION,
            'target' => 'example.test',
        ]);

        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->postJson(route('instances.ssl-results.store'), [
                'monitoring_id' => $httpMonitoring->id,
                'is_valid' => true,
                'expires_at' => '2026-12-01 00:00:00',
                'issuer' => 'Example CA',
                'issued_at' => '2026-01-01 00:00:00',
            ])->assertOk()
            ->assertJsonPath('message', 'SSL result stored successfully.');

        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->postJson(route('instances.domain-results.store'), [
                'monitoring_id' => $domainMonitoring->id,
                'is_valid' => true,
                'expires_at' => '2027-01-01 00:00:00',
                'registrar' => 'Example Registrar',
                'checked_at' => '2026-06-27 08:00:00',
            ])->assertOk()
            ->assertJsonPath('message', 'Domain expiration result stored successfully.');

        $this->assertDatabaseHas('monitoring_ssl_results', ['monitoring_id' => $httpMonitoring->id, 'issuer' => 'Example CA']);
        $this->assertDatabaseHas('monitoring_domain_results', ['monitoring_id' => $domainMonitoring->id, 'registrar' => 'Example Registrar']);
    }

    public function test_ssl_results_allow_only_one_current_result_per_monitoring(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-ssl-unique');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);

        $payload = [
            'monitoring_id' => $monitoring->id,
            'is_valid' => true,
            'expires_at' => '2026-12-01 00:00:00',
            'issuer' => 'Example CA',
            'issued_at' => '2026-01-01 00:00:00',
        ];

        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->postJson(route('instances.ssl-results.store'), $payload)
            ->assertOk();
        $this->withHeaders($this->instanceHeaders($serverInstance))
            ->postJson(route('instances.ssl-results.store'), $payload)
            ->assertOk();

        $this->assertDatabaseCount('monitoring_ssl_results', 1);
        $this->assertSame(1, MonitoringSslResult::query()->where('monitoring_id', $monitoring->id)->count());
    }

    public function test_monitoring_response_callback_replays_a_duplicate_idempotency_key_without_repeating_the_write(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-idempotent');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);
        $payload = [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP->value,
            'response_time' => 100,
        ];
        $headers = [...$this->instanceHeaders($serverInstance), 'Idempotency-Key' => '6f3a8bb2-8a66-4c84-91db-5166c9c291c5'];

        $testResponse = $this->withHeaders($headers)
            ->postJson(route('instances.monitoring-responses.store'), $payload)
            ->assertOk();
        $this->withHeaders($headers)
            ->postJson(route('instances.monitoring-responses.store'), $payload)
            ->assertOk()
            ->assertExactJson($testResponse->json());

        $this->assertDatabaseCount('monitoring_response_results', 1);
    }

    public function test_callback_idempotency_keys_are_scoped_to_the_authenticated_instance(): void
    {
        Package::factory()->create();
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-tenant-one');
        $secondInstance = $this->serverInstance('internal-callback-tenant-two');
        $firstMonitoring = Monitoring::factory()->for($firstUser)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);
        $secondMonitoring = Monitoring::factory()->for($secondUser)->create([
            'preferred_location' => $secondInstance->code,
            'preferred_locations' => [$secondInstance->code],
        ]);
        $idempotencyKey = '82a41f81-4a68-478f-a910-d4723c9f0dd2';

        $this->withHeaders([
            ...$this->instanceHeaders($serverInstance),
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson(route('instances.monitoring-responses.store'), [
            'monitoring_id' => $firstMonitoring->id,
            'status' => MonitoringStatus::UP->value,
            'response_time' => 100,
        ])->assertOk();

        $this->withHeaders([
            ...$this->instanceHeaders($secondInstance),
            'Idempotency-Key' => $idempotencyKey,
        ])->postJson(route('instances.monitoring-responses.store'), [
            'monitoring_id' => $secondMonitoring->id,
            'status' => MonitoringStatus::DOWN->value,
            'response_time' => 200,
        ])->assertOk();

        $this->assertDatabaseCount('monitoring_response_results', 2);
        $this->assertDatabaseHas('monitoring_response_results', [
            'monitoring_id' => $firstMonitoring->id,
            'status' => MonitoringStatus::UP->value,
        ]);
        $this->assertDatabaseHas('monitoring_response_results', [
            'monitoring_id' => $secondMonitoring->id,
            'status' => MonitoringStatus::DOWN->value,
        ]);
    }

    public function test_reusing_an_idempotency_key_with_a_different_payload_returns_conflict(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-idempotent-conflict');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);
        $headers = [
            ...$this->instanceHeaders($serverInstance),
            'Idempotency-Key' => '39d4e4b3-2b2e-446c-9f79-58f6c7e35099',
        ];

        $this->withHeaders($headers)
            ->postJson(route('instances.monitoring-responses.store'), [
                'monitoring_id' => $monitoring->id,
                'status' => MonitoringStatus::UP->value,
                'response_time' => 100,
            ])->assertOk();

        $this->withHeaders($headers)
            ->postJson(route('instances.monitoring-responses.store'), [
                'monitoring_id' => $monitoring->id,
                'status' => MonitoringStatus::DOWN->value,
                'response_time' => 250,
            ])->assertConflict()
            ->assertJsonPath('message', 'Idempotency key was already used with a different request.');

        $this->assertSame(1, MonitoringResponse::query()->where('monitoring_id', $monitoring->id)->count());
    }

    public function test_invalid_instance_callback_idempotency_key_is_rejected(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-invalid-key');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);

        $this->withHeaders([
            ...$this->instanceHeaders($serverInstance),
            'Idempotency-Key' => 'not-a-uuid',
        ])->postJson(route('instances.monitoring-responses.store'), [
            'monitoring_id' => $monitoring->id,
            'status' => MonitoringStatus::UP->value,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['Idempotency-Key']);
    }

    public function test_unassigned_instance_cannot_store_callback_payloads(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $serverInstance = $this->serverInstance('internal-callback-assigned');
        $otherInstance = $this->serverInstance('internal-callback-other');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $serverInstance->code,
            'preferred_locations' => [$serverInstance->code],
        ]);

        $this->withHeaders($this->instanceHeaders($otherInstance))
            ->postJson(route('instances.monitoring-responses.store'), [
                'monitoring_id' => $monitoring->id,
                'status' => MonitoringStatus::UP->value,
                'response_time' => 100,
            ])->assertForbidden()
            ->assertJsonPath('message', 'Unauthorized monitoring');
    }

    public function test_observation_timestamps_are_optional_validated_and_idempotent(): void
    {
        Date::setTestNow('2026-12-22 12:00:00 UTC');
        Package::factory()->create();
        $user = User::factory()->create();
        $instance = $this->serverInstance('observed-time-test');
        $monitoring = Monitoring::factory()->for($user)->create([
            'preferred_location' => $instance->code,
            'preferred_locations' => [$instance->code],
        ]);
        $headers = [...$this->instanceHeaders($instance), 'Idempotency-Key' => 'f9c63177-4629-47ca-a3fd-0c1a8b34e2a8'];
        $payload = ['monitoring_id' => $monitoring->id, 'status' => MonitoringStatus::UP->value];

        $this->withHeaders($headers)->postJson(route('instances.monitoring-responses.store'), $payload)->assertOk();
        $this->assertDatabaseHas('monitoring_response_results', ['monitoring_id' => $monitoring->id, 'observed_at' => null]);

        $payload['observation'] = ['observed_at' => '2026-12-22T11:49:00Z', 'ignored' => 'value'];
        $payload['reported_at'] = '2026-12-22T11:50:00Z';
        $headers['Idempotency-Key'] = 'f9c63177-4629-47ca-a3fd-0c1a8b34e2a9';
        $this->withHeaders($headers)->postJson(route('instances.monitoring-responses.store'), $payload)->assertOk();
        $stored = MonitoringResponse::query()->whereNotNull('observed_at')->sole();
        // 10 minutes of clock skew shifts the observation time by the same amount.
        $this->assertSame('2026-12-22T11:59:00+00:00', $stored->observed_at->utc()->toIso8601String());
        $this->withHeaders($headers)->postJson(route('instances.monitoring-responses.store'), $payload)->assertOk();
        $this->assertDatabaseCount('monitoring_response_results', 2);

        $headers['Idempotency-Key'] = 'f9c63177-4629-47ca-a3fd-0c1a8b34e2b0';
        $payload['reported_at'] = 'not-a-date';
        $this->withHeaders($headers)->postJson(route('instances.monitoring-responses.store'), $payload)->assertUnprocessable();
    }

    public function test_ssl_and_domain_callbacks_accept_but_do_not_persist_reported_at(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $instance = $this->serverInstance('reported-at-results');
        $http = Monitoring::factory()->for($user)->create(['preferred_location' => $instance->code, 'preferred_locations' => [$instance->code]]);
        $domain = Monitoring::factory()->domainExpiration()->for($user)->create(['preferred_location' => $instance->code, 'preferred_locations' => [$instance->code], 'target' => 'example.test']);

        $this->withHeaders($this->instanceHeaders($instance))->postJson(route('instances.ssl-results.store'), ['monitoring_id' => $http->id, 'is_valid' => true, 'reported_at' => '2026-12-22T12:00:00Z'])->assertOk();
        $this->withHeaders($this->instanceHeaders($instance))->postJson(route('instances.domain-results.store'), ['monitoring_id' => $domain->id, 'is_valid' => true, 'reported_at' => '2026-12-22T12:00:00Z'])->assertOk();
        $this->assertDatabaseHas('monitoring_ssl_results', ['monitoring_id' => $http->id]);
        $this->assertDatabaseHas('monitoring_domain_results', ['monitoring_id' => $domain->id]);
    }

    private function serverInstance(string $code): ServerInstance
    {
        return ServerInstance::query()->create([
            'code' => $code,
            'ip_address' => '192.0.2.56',
            'api_key_hash' => 'test-token-1234567890',
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function instanceHeaders(ServerInstance $serverInstance): array
    {
        return [
            'X-INSTANCE-CODE' => $serverInstance->code,
            'X-API-KEY' => 'test-token-1234567890',
        ];
    }
}
