<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Models\Monitoring;
use App\Models\MonitoringDomainResult;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringTypeResultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create();
    }

    public function test_http_detail_has_type_results(): void
    {
        $this->assertTypeResults(MonitoringType::HTTP, ['http_status_code' => 204]);
    }

    public function test_domain_expiration_detail_has_type_results(): void
    {
        $monitoring = $this->monitoring(MonitoringType::DOMAIN_EXPIRATION);
        MonitoringDomainResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'expires_at' => now()->addDays(142),
            'is_valid' => true,
            'registrar' => 'Example Registrar',
            'checked_at' => now(),
        ]);

        $this->detail($monitoring)->assertJsonPath('data.type_results.domain_registrar', 'Example Registrar');
    }

    public function test_keyword_detail_has_type_results(): void
    {
        $this->assertTypeResults(MonitoringType::KEYWORD, ['http_status_code' => 200, 'vital_values' => ['keyword_matched' => true]]);
    }

    public function test_heartbeat_detail_has_type_results_and_uses_the_real_signal_timestamp(): void
    {
        $monitoring = $this->monitoring(MonitoringType::HEARTBEAT, [
            'heartbeat_interval_minutes' => 10,
            'heartbeat_grace_minutes' => 2,
            'heartbeat_last_ping_at' => now()->subMinutes(3),
        ]);
        $this->response($monitoring, 'de-1', ['heartbeat_overdue' => true]);

        $this->detail($monitoring)
            ->assertJsonPath('data.type_results.heartbeat_interval_minutes', 10)
            ->assertJsonPath('data.type_results.heartbeat_last_signal_at', $monitoring->heartbeat_last_ping_at->toIso8601String())
            ->assertJsonPath('data.type_results.heartbeat_next_deadline_at', $monitoring->heartbeat_last_ping_at->copy()->addMinutes(12)->toIso8601String())
            ->assertJsonPath('data.type_results.locations', []);
    }

    public function test_port_detail_has_type_results(): void
    {
        $this->assertTypeResults(MonitoringType::PORT, ['vital_values' => ['connection_succeeded' => true]]);
    }

    public function test_dns_detail_has_type_results(): void
    {
        $monitoring = $this->monitoring(MonitoringType::DNS_RECORD, ['dns_record_type' => 'A', 'dns_expected_values' => ['192.0.2.10']]);
        $this->response($monitoring, 'de-1', ['observed_values' => ['192.0.2.10']]);

        $this->detail($monitoring)
            ->assertJsonPath('data.type_results.dns_record_type', 'A')
            ->assertJsonPath('data.type_results.locations.0.observed_values.0', '192.0.2.10');
    }

    public function test_ping_detail_has_type_results(): void
    {
        $this->assertTypeResults(MonitoringType::PING, ['vital_values' => ['connection_succeeded' => true]]);
    }

    public function test_server_health_detail_has_type_results(): void
    {
        $this->assertTypeResults(MonitoringType::SERVER_HEALTH);
    }

    public function test_failure_and_missing_evidence_are_returned_without_inventing_a_failure(): void
    {
        $dns = $this->monitoring(MonitoringType::DNS_RECORD, ['dns_expected_values' => ['192.0.2.10', '192.0.2.11']]);
        $this->response($dns, 'de-1', ['observed_values' => ['192.0.2.10']]);
        $this->detail($dns)->assertJsonPath('data.type_results.locations.0.observed_values', ['192.0.2.10']);

        $missing = $this->monitoring(MonitoringType::PORT);
        $this->detail($missing)
            ->assertJsonPath('data.type_results.locations.0.connection_succeeded', null)
            ->assertJsonPath('data.type_results.locations.0.status', null);

        $keyword = $this->monitoring(MonitoringType::KEYWORD, ['keyword' => 'healthy', 'expected_http_statuses' => '200-299']);
        $this->response($keyword, 'de-1', ['keyword_matched' => false], MonitoringStatus::DOWN, 200);
        $this->detail($keyword)->assertJsonPath('data.type_results.locations.0.keyword_matched', false);

        $port = $this->monitoring(MonitoringType::PORT, ['port' => 443]);
        $this->response($port, 'de-1', ['connection_succeeded' => false, 'failure_reason' => 'connection refused; Authorization: private-secret'], MonitoringStatus::DOWN);
        $portResult = $this->detail($port)->json('data.type_results.locations.0');
        self::assertFalse($portResult['connection_succeeded']);
        self::assertStringNotContainsString('private-secret', json_encode($portResult, JSON_THROW_ON_ERROR));
    }

    public function test_only_the_latest_result_of_a_location_is_returned(): void
    {
        $monitoring = $this->monitoring(MonitoringType::HTTP);
        $this->response($monitoring, 'de-1', [], MonitoringStatus::UP, 200);
        $this->travel(5)->minutes();
        $this->response($monitoring, 'de-1', [], MonitoringStatus::DOWN, 503);
        $this->response($monitoring, 'us-1', [], MonitoringStatus::UP, 200);

        $results = $this->detail($monitoring)->json('data.type_results.locations');
        self::assertCount(1, $results);
        self::assertSame(503, $results[0]['http_status_code']);
    }

    public function test_multiple_locations_keep_individual_latest_failures_visible(): void
    {
        $monitoring = $this->monitoring(MonitoringType::DNS_RECORD, [
            'preferred_location' => 'de-1',
            'preferred_locations' => ['de-1', 'us-1'],
            'dns_expected_values' => ['192.0.2.10'],
        ]);
        $this->response($monitoring, 'de-1', ['observed_values' => ['192.0.2.10']], MonitoringStatus::UP);
        $this->response($monitoring, 'us-1', ['observed_values' => ['192.0.2.99']], MonitoringStatus::DOWN);

        $results = $this->detail($monitoring)->json('data.type_results.locations');
        self::assertCount(2, $results);
        self::assertSame(['de-1', 'us-1'], array_column($results, 'code'));
        self::assertSame('up', $results[0]['status']);
        self::assertSame('down', $results[1]['status']);
    }

    public function test_another_user_still_cannot_read_the_internal_type_results(): void
    {
        $monitoring = $this->monitoring(MonitoringType::DNS_RECORD);

        $this->actingAs(User::factory()->create())
            ->getJson(route('app.monitorings.detail-data', $monitoring))
            ->assertNotFound();
    }

    public function test_type_specific_evidence_is_absent_from_public_payload_badge_and_feed(): void
    {
        $user = User::factory()->create();
        $monitoring = $this->monitoring(MonitoringType::DNS_RECORD, [
            'user_id' => $user->id,
            'public_label_enabled' => true,
            'dns_expected_values' => ['private-expected-dns-marker'],
        ]);
        $this->response($monitoring, 'de-1', ['observed_values' => ['private-observed-dns-marker'], 'failure_reason' => 'private-failure-marker']);
        $keyword = $this->monitoring(MonitoringType::KEYWORD, [
            'user_id' => $user->id,
            'keyword' => 'private-keyword-marker',
            'public_label_enabled' => true,
        ]);
        $this->response($keyword, 'de-1', ['keyword_matched' => false]);
        $port = $this->monitoring(MonitoringType::PORT, [
            'user_id' => $user->id,
            'public_label_enabled' => true,
        ]);
        $this->response($port, 'de-1', ['connection_succeeded' => false, 'failure_reason' => 'private-failure-marker']);
        $statusPage = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public status', 'slug' => 'public-status', 'is_public' => true]);
        $component = $statusPage->components()->create(['name' => 'DNS', 'position' => 0, 'source_type' => 'manual']);
        $component->monitorings()->attach([$monitoring->id, $keyword->id, $port->id]);

        $responses = [
            $this->getJson('/api/public/status/' . $statusPage->id)->assertOk()->getContent(),
            $this->getJson('/api/public/monitorings/' . $monitoring->id . '/badge')->assertOk()->getContent(),
            $this->getJson('/api/public/monitorings/' . $keyword->id . '/badge')->assertOk()->getContent(),
            $this->getJson('/api/public/monitorings/' . $port->id . '/badge')->assertOk()->getContent(),
            $this->get(route('public.status-pages.feed', [$statusPage->id, 'rss']))->assertOk()->getContent(),
        ];
        foreach ($responses as $content) {
            self::assertStringNotContainsString('private-expected-dns-marker', $content);
            self::assertStringNotContainsString('private-observed-dns-marker', $content);
            self::assertStringNotContainsString('private-keyword-marker', $content);
            self::assertStringNotContainsString('private-failure-marker', $content);
            self::assertStringNotContainsString('type_results', $content);
        }
    }

    /** @param array<string, mixed> $attributes */
    private function assertTypeResults(MonitoringType $type, array $attributes = []): void
    {
        $monitoring = $this->monitoring($type, array_diff_key($attributes, array_flip(['vital_values', 'http_status_code'])));
        if ($type !== MonitoringType::SERVER_HEALTH) {
            $this->response($monitoring, 'de-1', $attributes['vital_values'] ?? [], MonitoringStatus::UP, $attributes['http_status_code'] ?? null);
        }

        $this->detail($monitoring)->assertJsonPath('data.type_results.type', $type->value);
    }

    /** @param array<string, mixed> $attributes */
    private function monitoring(MonitoringType $type, array $attributes = []): Monitoring
    {
        return Monitoring::factory()->for(User::factory())->create(array_merge([
            'type' => $type,
            'preferred_location' => 'de-1',
            'preferred_locations' => ['de-1'],
            'expected_http_statuses' => in_array($type, [MonitoringType::HTTP, MonitoringType::KEYWORD], true) ? '200-299' : null,
            'heartbeat_interval_minutes' => $type === MonitoringType::HEARTBEAT ? 5 : null,
            'heartbeat_grace_minutes' => $type === MonitoringType::HEARTBEAT ? 1 : null,
        ], $attributes));
    }

    /** @param array<string, mixed> $vitalValues */
    private function response(Monitoring $monitoring, string $location, array $vitalValues, MonitoringStatus $status = MonitoringStatus::UP, ?int $httpStatusCode = null): void
    {
        MonitoringResponse::withoutEvents(fn () => MonitoringResponse::query()->create([
                'monitoring_id' => $monitoring->id,
                'location_code' => $location,
                'status' => $status,
                'http_status_code' => $httpStatusCode,
                'response_time' => null,
                'vital_values' => $vitalValues,
            ]));
    }

    private function detail(Monitoring $monitoring): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($monitoring->user)->getJson(route('app.monitorings.detail-data', $monitoring))->assertOk();
    }
}
