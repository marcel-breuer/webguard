<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\ApiKeyAbility;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Services\ApiKeyService;
use App\Services\Availability\AvailabilityPayloadFactory;
use App\Services\MonitoringAvailabilityService;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

class PrometheusMetricsApiTest extends TestCase
{
    private const OPENMETRICS_ACCEPT = 'application/openmetrics-text; version=1.0.0';

    protected function setUp(): void
    {
        parent::setUp();
        Package::factory()->create(['monitoring_limit' => 50]);
    }

    public function test_metrics_require_a_bearer_token_with_management_read(): void
    {
        $this->getJson('/api/metrics')->assertUnauthorized();

        $user = User::factory()->create();

        foreach ([[ApiKeyAbility::MANAGEMENT_WRITE], [ApiKeyAbility::ANALYTICS_READ]] as $abilities) {
            $this->withToken($this->token($user, $abilities))->get('/api/metrics')->assertForbidden();
            $this->app['auth']->forgetGuards();
        }

        $this->withToken($this->token($user, [ApiKeyAbility::MANAGEMENT_READ]))
            ->get('/api/metrics')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8')
            ->assertHeader('X-RateLimit-Limit');
    }

    public function test_metrics_include_own_and_team_monitorings_only(): void
    {
        $user = User::factory()->create();
        $own = Monitoring::factory()->for($user)->create(['name' => 'Own service']);
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->for($team)->for($user)->admin()->create();
        $teamMonitoring = Monitoring::factory()->for($team)->create(['name' => 'Team service']);
        $foreignTeamMonitoring = Monitoring::factory()->for(Team::factory()->create())->create(['name' => 'Foreign team service']);
        $foreign = Monitoring::factory()->for(User::factory()->create())->create(['name' => 'Foreign service']);

        $content = $this->scrape($user)->assertOk()->getContent();

        $this->assertStringContainsString('webguard_monitoring_info{monitoring_id="' . $own->id . '"', $content);
        $this->assertStringContainsString('webguard_monitoring_info{monitoring_id="' . $teamMonitoring->id . '"', $content);
        $this->assertStringNotContainsString('monitoring_id="' . $foreign->id . '"', $content);
        $this->assertStringNotContainsString('monitoring_id="' . $foreignTeamMonitoring->id . '"', $content);
        $this->assertStringNotContainsString('Foreign', $content);
    }

    public function test_prometheus_text_format_exports_escaped_labels_and_no_secrets(): void
    {
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create([
            'type' => 'http',
            'name' => "Primary \\ \"API\"\r\nnode",
            'target' => 'https://secret-user:secret-password@example.test/private-path?token=secret-token',
            'preferred_location' => 'de-1',
        ]);
        $this->response($monitoring, 'de-1', 'up', 250);
        $heartbeat = Monitoring::factory()->heartbeat()->for($user)->create(['name' => 'Nightly job']);
        Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => Date::now()->subMinutes(5)]);
        $sslExpiresAt = Date::now()->addDays(40)->startOfSecond();
        $monitoring->sslResult()->create(['expires_at' => $sslExpiresAt, 'is_valid' => true]);

        $response = $this->scrape($user)->assertOk();
        $content = $response->getContent();

        $this->assertStringContainsString('webguard_monitoring_info{monitoring_id="' . $monitoring->id . '",name="Primary \\\\ \\"API\\"\\nnode",type="http",target_host="example.test",group=""} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_info{monitoring_id="' . $heartbeat->id . '",name="Nightly job",type="heartbeat",target_host="",group=""} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_up{monitoring_id="' . $monitoring->id . '",location="de-1"} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_response_time_seconds{monitoring_id="' . $monitoring->id . '",location="de-1"} 0.25', $content);
        $this->assertStringContainsString('webguard_monitoring_status{monitoring_id="' . $monitoring->id . '",status="down"} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_status{monitoring_id="' . $monitoring->id . '",status="up"} 0', $content);
        $this->assertStringContainsString('webguard_monitoring_open_incidents{monitoring_id="' . $monitoring->id . '"} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_ssl_expiry_timestamp_seconds{monitoring_id="' . $monitoring->id . '"} ' . $sslExpiresAt->getTimestamp(), $content);
        $this->assertStringContainsString('# TYPE webguard_monitoring_info gauge', $content);
        $this->assertStringNotContainsString('# EOF', $content);
        $this->assertStringNotContainsString('# UNIT', $content);

        foreach (['secret-user', 'secret-password', 'secret-token', 'private-path', 'example-token', 'heartbeat/'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }

        $this->assertValidExposition($content, openMetrics: false);
    }

    public function test_openmetrics_is_negotiated_through_the_accept_header(): void
    {
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['preferred_location' => 'de-1', 'preferred_locations' => ['us-1', 'sg-1']]);
        foreach (['de-1', 'us-1', 'sg-1'] as $location) {
            $this->response($monitoring, $location, 'up', 100);
        }

        $openMetrics = $this->scrape($user, self::OPENMETRICS_ACCEPT)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/openmetrics-text; version=1.0.0; charset=utf-8');
        $content = $openMetrics->getContent();

        $this->assertStringEndsWith("# EOF\n", $content);
        $this->assertSame(1, mb_substr_count($content, '# EOF'));
        $this->assertStringContainsString("# TYPE webguard_monitoring info\n", $content);
        $this->assertStringContainsString('# UNIT webguard_monitoring_response_time_seconds seconds', $content);
        $this->assertStringContainsString('webguard_monitoring_regional_consensus{monitoring_id="' . $monitoring->id . '",classification="healthy"} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_status{monitoring_id="' . $monitoring->id . '",status="up"} 1', $content);
        $this->assertValidExposition($content, openMetrics: true);

        // Prometheus' default scrape header prefers OpenMetrics; a wildcard or plain-text preference keeps the 0.0.4 format.
        $this->scrape($user, 'application/openmetrics-text;version=1.0.0;q=0.5,application/openmetrics-text;version=0.0.1;q=0.4,text/plain;version=0.0.4;q=0.3,*/*;q=0.2')
            ->assertHeader('Content-Type', 'application/openmetrics-text; version=1.0.0; charset=utf-8');
        $this->scrape($user, '*/*')->assertHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8');
        $this->scrape($user, 'text/plain;q=1, application/openmetrics-text;q=0.1')->assertHeader('Content-Type', 'text/plain; version=0.0.4; charset=utf-8');
    }

    public function test_uptime_ratios_come_from_the_availability_service(): void
    {
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create();
        $payloads = resolve(AvailabilityPayloadFactory::class);
        $this->mock(MonitoringAvailabilityService::class, function (MockInterface $mock) use ($payloads): void {
            $mock->shouldReceive('getUptimeDowntimesForRanges')->andReturn([
                '1' => $payloads->build(Date::now()->subDay(), Date::now(), null, 1440, 0, 0, 1, 0, 0, 0),
                '7' => $payloads->build(Date::now()->subDays(7), Date::now(), null, 999, 1, 0, 1, 1, 0, 1),
                '30' => $payloads->empty(Date::now()->subDays(30), Date::now(), null),
            ]);
        });

        $content = $this->scrape($user)->assertOk()->getContent();

        $this->assertStringContainsString('webguard_monitoring_uptime_ratio{monitoring_id="' . $monitoring->id . '",window="24h"} 1', $content);
        $this->assertStringContainsString('webguard_monitoring_uptime_ratio{monitoring_id="' . $monitoring->id . '",window="7d"} 0.999', $content);
        $this->assertStringNotContainsString('window="30d"', $content);
    }

    public function test_stale_location_results_are_omitted(): void
    {
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['type' => 'ping', 'target' => '192.0.2.10', 'preferred_location' => 'de-1']);
        $this->response($monitoring, 'de-1', 'up', 100, Date::now()->subDay());

        $content = $this->scrape($user)->assertOk()->getContent();

        $this->assertStringContainsString('target_host="192.0.2.10"', $content);
        $this->assertStringNotContainsString('webguard_monitoring_up{', $content);
        $this->assertStringContainsString('webguard_monitoring_status{monitoring_id="' . $monitoring->id . '",status="unknown"} 1', $content);
    }

    public function test_uncached_scrape_query_count_does_not_grow_with_monitorings(): void
    {
        $this->mock(MonitoringAvailabilityService::class, function (MockInterface $mock): void {
            // Availability reuses the per-monitoring stats cache; this test bounds every other query.
            $mock->shouldReceive('getUptimeDowntimesForRanges')->andReturn([]);
        });

        // Seed everything first: the monitoring user scope follows the authenticated user once a request ran.
        $small = $this->userWithLocatedMonitorings(2);
        $large = $this->userWithLocatedMonitorings(12);

        $smallQueries = (int) $this->scrape($small)->assertOk()->headers->get('X-Query-Count');
        $largeQueries = (int) $this->scrape($large)->assertOk()->headers->get('X-Query-Count');

        $this->assertGreaterThan(0, $smallQueries);
        $this->assertSame($smallQueries, $largeQueries);
    }

    public function test_repeated_scrapes_are_served_from_a_user_scoped_snapshot(): void
    {
        $user = User::factory()->create();
        Monitoring::factory()->count(3)->for($user)->create();
        $other = User::factory()->create();
        $otherMonitoring = Monitoring::factory()->for($other)->create();

        $first = (int) $this->scrape($user)->assertOk()->headers->get('X-Query-Count');
        $second = (int) $this->scrape($user)->assertOk()->headers->get('X-Query-Count');

        $this->assertLessThan($first, $second);
        $this->assertStringContainsString('monitoring_id="' . $otherMonitoring->id . '"', $this->scrape($other)->getContent());
    }

    private function userWithLocatedMonitorings(int $monitoringCount): User
    {
        $user = User::factory()->create();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->for($team)->for($user)->admin()->create();

        foreach (range(1, $monitoringCount) as $index) {
            $monitoring = Monitoring::factory()->for($user)->create([
                'type' => 'http',
                'target' => 'https://service-' . $index . '.example.test',
                'preferred_location' => 'de-1',
                'preferred_locations' => ['us-1'],
            ]);
            $this->response($monitoring, 'de-1', 'up', 120);
            $this->response($monitoring, 'us-1', 'down', 900);
            Monitoring::factory()->for($team)->create();
        }

        return $user;
    }

    private function scrape(User $user, ?string $accept = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $request = $this->withToken($this->token($user, [ApiKeyAbility::MANAGEMENT_READ]));

        return $accept === null ? $request->get('/api/metrics') : $request->withHeader('Accept', $accept)->get('/api/metrics');
    }

    private function response(Monitoring $monitoring, string $location, string $status, int $responseTime, mixed $createdAt = null): void
    {
        $monitoringResponse = MonitoringResponse::query()->create([
            'monitoring_id' => $monitoring->id,
            'location_code' => $location,
            'status' => $status,
            'http_status_code' => $status === 'up' ? 200 : 500,
            'response_time' => $responseTime,
        ]);

        if ($createdAt !== null) {
            $monitoringResponse->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->saveQuietly();
        }
    }

    /**
     * Checks the exposition rules both formats share: metadata before samples, one contiguous block per family, valid sample syntax.
     */
    private function assertValidExposition(string $content, bool $openMetrics): void
    {
        $this->assertStringEndsWith("\n", $content);
        $lines = explode("\n", mb_rtrim($content, "\n"));
        $labelValue = '"(?:[^"\\\\\n]|\\\\[\\\\"n])*"';
        $samplePattern = '/^([a-zA-Z_:][a-zA-Z0-9_:]*)(?:\{[a-zA-Z_][a-zA-Z0-9_]*=' . $labelValue . '(?:,[a-zA-Z_][a-zA-Z0-9_]*=' . $labelValue . ')*\})? [+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)(?:[eE][+-]?[0-9]+)?$/D';
        $typed = [];
        $currentFamily = null;

        foreach ($lines as $index => $line) {
            if ($line === '# EOF') {
                $this->assertTrue($openMetrics, '# EOF is only valid in OpenMetrics.');
                $this->assertSame(count($lines) - 1, $index, '# EOF must be the last line.');

                continue;
            }

            if (preg_match('/^# (HELP|TYPE|UNIT) ([a-zA-Z_:][a-zA-Z0-9_:]*) (.+)$/', $line, $matches) === 1) {
                if ($matches[1] === 'TYPE') {
                    $this->assertArrayNotHasKey($matches[2], $typed, 'Duplicate TYPE for ' . $matches[2]);
                    $typed[$matches[2]] = $matches[3];
                }

                $currentFamily = $matches[2];

                continue;
            }

            $this->assertMatchesRegularExpression($samplePattern, $line);
            preg_match($samplePattern, $line, $matches);
            $family = array_key_exists($matches[1], $typed) ? $matches[1] : (string) preg_replace('/_info$/', '', $matches[1]);
            $this->assertArrayHasKey($family, $typed, 'Sample without TYPE: ' . $line);
            $this->assertSame($currentFamily, $family, 'Interleaved metric family: ' . $line);
        }

        if ($openMetrics) {
            $this->assertSame('# EOF', end($lines));
        }
    }

    /**
     * @param  list<ApiKeyAbility>  $abilities
     */
    private function token(User $user, array $abilities): string
    {
        return $user->createToken(
            ApiKeyService::storedName('metrics-test'),
            array_map(static fn (ApiKeyAbility $ability): string => $ability->value, $abilities),
        )->plainTextToken;
    }
}
