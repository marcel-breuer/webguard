<?php

declare(strict_types=1);

use App\Services\Import\BetterStackImportParser;
use App\Services\Import\UptimeRobotImportParser;

it('converts supported UptimeRobot rows and reports unsupported monitors', function (): void {
    $result = (new UptimeRobotImportParser())->parse([
        ['id' => '42', 'friendly_name' => 'Public site', 'url' => 'https://example.test', 'type' => 'http', 'interval' => 300, 'status' => 'Up'],
        ['id' => '43', 'friendly_name' => 'Unknown check', 'url' => 'opaque value', 'type' => 'keyword'],
    ]);

    expect($result['monitorings'])->toHaveCount(1)
        ->and($result['monitorings'][0])->toMatchArray([
            'key' => 'uptimerobot-42', 'name' => 'Public site', 'type' => 'http', 'target' => 'https://example.test',
            'status' => 'active', 'check_interval_minutes' => 5,
        ])
        ->and($result['unsupported'])->toHaveCount(1)
        ->and($result['unsupported'][0]['reason'])->toBeString();
});

it('converts supported Better Stack heartbeat rows and reports invalid rows', function (): void {
    $result = (new BetterStackImportParser())->parse([
        ['id' => 'hb-7', 'name' => 'Nightly backup', 'monitor_type' => 'heartbeat', 'heartbeat_interval' => 86400],
        ['id' => 'x', 'name' => 'Missing URL', 'monitor_type' => 'status'],
    ]);

    expect($result['monitorings'])->toHaveCount(1)
        ->and($result['monitorings'][0])->toMatchArray([
            'key' => 'betterstack-hb-7', 'type' => 'heartbeat', 'heartbeat_interval_minutes' => 1440,
        ])
        ->and($result['unsupported'])->toHaveCount(1);
});
