<?php

declare(strict_types=1);

use App\Enums\MonitoringType;
use App\Models\Monitoring;
use App\Models\User;
use Database\Seeders\DemoScreenshotSeeder;
use Database\Seeders\PackageSeeder;
use Illuminate\Support\Facades\DB;

it('refuses to seed screenshot data in production', function (): void {
    $this->app['env'] = 'production';

    $this->artisan('webguard:seed-screenshot-demo')
        ->expectsOutput('Screenshot demo data cannot be seeded in production.')
        ->assertExitCode(1);

    expect(User::query()->where('email', 'demo.operator@example.test')->exists())->toBeFalse();
});

it('resets the deterministic demo dataset without deleting unrelated rows', function (): void {
    $this->seed(PackageSeeder::class);
    $unrelatedUser = User::factory()->create();
    $unrelatedMonitoring = Monitoring::factory()->create(['user_id' => $unrelatedUser->id]);

    $this->artisan('webguard:seed-screenshot-demo')->assertSuccessful();
    $firstSnapshot = screenshotDemoSnapshot();

    $this->artisan('webguard:seed-screenshot-demo')->assertSuccessful();
    $secondSnapshot = screenshotDemoSnapshot();

    expect($secondSnapshot)->toBe($firstSnapshot);
    $this->assertDatabaseHas('users', ['id' => $unrelatedUser->id, 'email' => $unrelatedUser->email]);
    $this->assertDatabaseHas('monitorings', ['id' => $unrelatedMonitoring->id, 'user_id' => $unrelatedUser->id]);
    $this->assertDatabaseHas('teams', ['id' => DB::table('teams')->where('name', 'Operations Team')->value('id'), 'name' => 'Operations Team']);
});

it('seeds every monitoring type with a 90 day history and a fresh check', function (): void {
    app(DemoScreenshotSeeder::class)->run();

    $seededMonitoringIds = DB::table('monitorings')
        ->where('created_by_user_id', DB::table('users')->where('email', 'demo.operator@example.test')->value('id'))
        ->pluck('id');

    $types = DB::table('monitorings')
        ->whereIn('id', $seededMonitoringIds)
        ->distinct()
        ->orderBy('type')
        ->pluck('type')
        ->all();

    $expectedTypes = MonitoringType::values();
    sort($expectedTypes);

    expect($types)->toBe($expectedTypes);
    expect($seededMonitoringIds)->toHaveCount(count(MonitoringType::cases()) + 1);
    expect(DB::table('monitoring_response_results')->whereIn('monitoring_id', $seededMonitoringIds)->min('created_at'))
        ->toBeLessThan(now()->subDays(90)->toDateTimeString());
    expect(DB::table('monitoring_response_results')->whereIn('monitoring_id', $seededMonitoringIds)->max('created_at'))
        ->toBeGreaterThan(now()->subMinute()->toDateTimeString());
    expect(DB::table('monitoring_response_results')->whereIn('monitoring_id', $seededMonitoringIds)->distinct('location_code')->count('location_code'))
        ->toBe(4);
    expect(DB::table('monitorings')->whereIn('id', $seededMonitoringIds)->where('expected_http_statuses', '200-399')->exists())
        ->toBeTrue();
    expect(DB::table('monitorings')->whereIn('id', $seededMonitoringIds)->where('user_id', DB::table('users')->where('email', 'demo.operator@example.test')->value('id'))->count())
        ->toBe(count($seededMonitoringIds));
    expect(DB::table('monitoring_group_monitoring')->whereIn('monitoring_id', $seededMonitoringIds)->count())
        ->toBe(count($seededMonitoringIds));
    expect(DB::table('monitorings')->whereIn('id', $seededMonitoringIds)->whereNotNull('maintenance_from')->where('maintenance_from', '<=', now())->where('maintenance_until', '>', now())->exists())
        ->toBeTrue();
});

it('seeds a check for every hour of the last day', function (): void {
    $this->travelTo('2026-08-10 12:30:00');
    app(DemoScreenshotSeeder::class)->run();

    $checks = DB::table('monitoring_response_results')
        ->where('monitoring_id', DB::table('monitorings')->where('name', 'Identity Gateway')->value('id'))
        ->where('created_at', '>', now()->subHours(24));

    expect((clone $checks)->distinct()->count('created_at'))->toBe(24)
        ->and((clone $checks)->where('status', 'down')->count())->toBe(1);
});

it('seeds complete regional consensus evidence for demo incidents', function (): void {
    app(DemoScreenshotSeeder::class)->run();

    $snapshot = DB::table('incidents')
        ->where('monitoring_id', DB::table('monitorings')->where('name', 'Campaign Hub')->value('id'))
        ->value('consensus_snapshot');
    $snapshot = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);

    expect($snapshot['status'])->toBe('regional')
        ->and($snapshot['total_locations'])->toBe(4)
        ->and($snapshot['reporting_locations'])->toBe(4)
        ->and($snapshot['required_failures'])->toBe(3)
        ->and($snapshot['affected_locations'])->toHaveCount(3)
        ->and($snapshot['locations'])->toHaveCount(4);
});

/** @return array<string, mixed> */
function screenshotDemoSnapshot(): array
{
    $userId = DB::table('users')->where('email', 'demo.operator@example.test')->value('id');
    $teamId = DB::table('teams')->where('name', 'Operations Team')->value('id');
    $monitoringIds = DB::table('monitorings')->where('created_by_user_id', $userId)->orderBy('id')->pluck('id');

    return [
        'user' => [$userId],
        'team' => [$teamId],
        'monitorings' => $monitoringIds->all(),
        'responses' => [DB::table('monitoring_response_results')->whereIn('monitoring_id', $monitoringIds)->count()],
        'incidents' => DB::table('incidents')->whereIn('monitoring_id', $monitoringIds)->orderBy('id')->pluck('id')->all(),
        'status_pages' => DB::table('status_pages')->where('user_id', $userId)->orderBy('id')->pluck('id')->all(),
    ];
}
