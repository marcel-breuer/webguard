<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use App\Services\MonitoringHealthEvaluator;
use Tests\TestCase;

class MonitoringHealthEvaluatorTest extends TestCase
{
    public function test_keyword_availability_uses_the_keyword_result_and_preserves_http_rules(): void
    {
        Package::factory()->create();
        $monitoring = Monitoring::factory()->for(User::factory())->create([
            'type' => MonitoringType::KEYWORD,
            'expected_http_statuses' => '200-299',
        ]);
        $evaluator = resolve(MonitoringHealthEvaluator::class);

        $this->assertSame(MonitoringStatus::DOWN, $evaluator->availabilityFromValues($monitoring, MonitoringStatus::DOWN, 200, null, ['keyword_matched' => false]));
        $this->assertSame(MonitoringStatus::UP, $evaluator->availabilityFromValues($monitoring, MonitoringStatus::UP, 200, null, ['keyword_matched' => true]));
        $this->assertSame(MonitoringStatus::DOWN, $evaluator->availabilityFromValues($monitoring, MonitoringStatus::DOWN, 200, null, []));
        $this->assertSame(MonitoringStatus::UP, $evaluator->availabilityFromValues($monitoring, MonitoringStatus::UP, 200, null, []));
        $this->assertSame(MonitoringStatus::DOWN, $evaluator->availabilityFromValues($monitoring, MonitoringStatus::UP, 503, null, ['keyword_matched' => true]));

        $this->assertNotSame(
            $evaluator->memoKey($monitoring, MonitoringStatus::UP, 200, null, ['keyword_matched' => true]),
            $evaluator->memoKey($monitoring, MonitoringStatus::UP, 200, null, ['keyword_matched' => false]),
        );

        $http = Monitoring::factory()->for(User::factory())->create([
            'type' => MonitoringType::HTTP,
            'expected_http_statuses' => '200-299',
        ]);
        $this->assertSame(MonitoringStatus::UP, $evaluator->availabilityFromValues($http, MonitoringStatus::DOWN, 200, null, ['transport_succeeded' => true]));
    }

    public function test_memo_key_tracks_evaluator_inputs_and_ignores_irrelevant_vital_values(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $evaluator = resolve(MonitoringHealthEvaluator::class);
        $response = [MonitoringStatus::UP, 503, null, ['transport_succeeded' => false]];
        $http = Monitoring::factory()->for($user)->create([
            'type' => MonitoringType::HTTP,
            'expected_http_statuses' => '200-299',
        ]);
        $ping = Monitoring::factory()->for($user)->create(['type' => MonitoringType::PING]);
        $dns = Monitoring::factory()->for($user)->create(['type' => MonitoringType::DNS_RECORD]);
        $heartbeat = Monitoring::factory()->for($user)->create(['type' => MonitoringType::HEARTBEAT]);
        $server = Monitoring::factory()->for($user)->create(['type' => MonitoringType::SERVER_HEALTH]);

        $httpKey = $evaluator->memoKey($http, ...$response);

        $this->assertSame($httpKey, $evaluator->memoKey($http, ...$response));
        $this->assertNotSame($httpKey, $evaluator->memoKey($ping, ...$response));
        $this->assertNotSame($httpKey, $evaluator->memoKey($http, MonitoringStatus::UP, 200, null, ['transport_succeeded' => false]));
        $this->assertSame(
            $evaluator->memoKey($http, MonitoringStatus::UP, 503, null, ['transport_succeeded' => false, 'attempt' => 1]),
            $evaluator->memoKey($http, MonitoringStatus::UP, 503, null, ['transport_succeeded' => false, 'attempt' => 2]),
        );
        $this->assertNotSame(
            $evaluator->memoKey($ping, MonitoringStatus::UP, null, null, ['connection_succeeded' => true]),
            $evaluator->memoKey($ping, MonitoringStatus::UP, null, null, ['connection_succeeded' => false]),
        );
        $this->assertSame(
            $evaluator->memoKey($dns, MonitoringStatus::UP, null, null, ['observed_values' => [' A ']]),
            $evaluator->memoKey($dns, MonitoringStatus::UP, null, null, ['observed_values' => ['a']]),
        );
        $this->assertNotSame(
            $evaluator->memoKey($dns, MonitoringStatus::UP, null, null, ['observed_values' => ['a']]),
            $evaluator->memoKey($dns, MonitoringStatus::UP, null, null, ['observed_values' => ['b']]),
        );
        $this->assertNotSame(
            $evaluator->memoKey($heartbeat, MonitoringStatus::UP, null, null, ['heartbeat_received' => true]),
            $evaluator->memoKey($heartbeat, MonitoringStatus::UP, null, null, ['heartbeat_overdue' => true]),
        );
        $this->assertNotSame(
            $evaluator->memoKey($server, MonitoringStatus::UP, null, ['cpu_usage_percent' => 10], null),
            $evaluator->memoKey($server, MonitoringStatus::UP, null, ['cpu_usage_percent' => 95], null),
        );
        $this->assertNotSame(
            $httpKey,
            $evaluator->memoKey($http, MonitoringStatus::UP, 503, null, ['transport_succeeded' => true]),
        );
    }

    public function test_equal_memo_keys_are_equivalent_for_each_monitoring_type(): void
    {
        Package::factory()->create();
        $user = User::factory()->create();
        $evaluator = resolve(MonitoringHealthEvaluator::class);
        $cases = [
            [MonitoringType::HTTP, [MonitoringStatus::UP, 200, null, ['transport_succeeded' => false]], [MonitoringStatus::UP, 200, ['ignored' => true], ['transport_succeeded' => false, 'duration_ms' => 17]], [MonitoringStatus::UP, 200, null, ['transport_succeeded' => true]]],
            [MonitoringType::KEYWORD, [MonitoringStatus::UP, 200, null, ['transport_succeeded' => false]], [MonitoringStatus::UP, 200, ['ignored' => true], ['transport_succeeded' => false, 'duration_ms' => 17]], [MonitoringStatus::UP, 200, null, ['transport_succeeded' => true]]],
            [MonitoringType::PING, [MonitoringStatus::UP, null, null, ['connection_succeeded' => true]], [MonitoringStatus::UP, 503, ['ignored' => true], ['connection_succeeded' => true, 'duration_ms' => 17]], [MonitoringStatus::UP, null, null, ['connection_succeeded' => false]]],
            [MonitoringType::PORT, [MonitoringStatus::UP, null, null, ['connection_succeeded' => true]], [MonitoringStatus::UP, 503, ['ignored' => true], ['connection_succeeded' => true, 'duration_ms' => 17]], [MonitoringStatus::UP, null, null, ['connection_succeeded' => false]]],
            [MonitoringType::DNS_RECORD, [MonitoringStatus::UP, null, null, ['observed_values' => ['a']]], [MonitoringStatus::UP, 503, ['ignored' => true], ['observed_values' => ['a'], 'duration_ms' => 17]], [MonitoringStatus::UP, null, null, ['observed_values' => ['b']]]],
            [MonitoringType::HEARTBEAT, [MonitoringStatus::UNKNOWN, null, null, []], [MonitoringStatus::UNKNOWN, 503, ['ignored' => true], ['irrelevant' => true]], [MonitoringStatus::UNKNOWN, null, null, ['heartbeat_overdue' => true]]],
            [MonitoringType::SERVER_HEALTH, [MonitoringStatus::UP, null, ['cpu_usage_percent' => 10], null], [MonitoringStatus::UP, 503, ['cpu_usage_percent' => 10], ['duration_ms' => 17]], [MonitoringStatus::UP, null, ['cpu_usage_percent' => 95], null]],
            [MonitoringType::DOMAIN_EXPIRATION, [MonitoringStatus::UP, null, null, null], [MonitoringStatus::UP, 503, ['ignored' => true], ['ignored' => true]], [MonitoringStatus::DOWN, null, null, null]],
        ];

        foreach ($cases as [$type, $input, $irrelevantChange, $relevantChange]) {
            $monitoring = Monitoring::factory()->for($user)->create([
                'type' => $type,
                'dns_expected_values' => $type === MonitoringType::DNS_RECORD ? ['a'] : null,
            ]);
            $key = $evaluator->memoKey($monitoring, ...$input);

            $this->assertSame($key, $evaluator->memoKey($monitoring, ...$irrelevantChange), $type->value);
            $this->assertSame(
                $evaluator->availabilityFromValues($monitoring, ...$input),
                $evaluator->availabilityFromValues($monitoring, ...$irrelevantChange),
                $type->value,
            );
            $this->assertNotSame($key, $evaluator->memoKey($monitoring, ...$relevantChange), $type->value);
            $this->assertNotSame(
                $evaluator->availabilityFromValues($monitoring, ...$input),
                $evaluator->availabilityFromValues($monitoring, ...$relevantChange),
                $type->value,
            );
        }
    }
}
