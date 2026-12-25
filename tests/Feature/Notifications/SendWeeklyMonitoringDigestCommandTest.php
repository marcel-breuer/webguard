<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringType;
use App\Enums\UserRole;
use App\Mail\WeeklyMonitoringDigestMail;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\MonitoringDomainResult;
use App\Models\MonitoringSslResult;
use App\Models\Package;
use App\Models\User;
use App\Services\WeeklyMonitoringDigestService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendWeeklyMonitoringDigestCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_sends_weekly_digest_with_uptime_incidents_downtime_and_expiry_warnings(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => 'weekly',
        ]);
        $monitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Storefront',
            'target' => 'https://example.com',
            'type' => MonitoringType::HTTP,
        ]);
        $domainMonitoring = Monitoring::factory()->domainExpiration()->for($user)->create([
            'name' => 'Primary domain',
            'target' => 'example.com',
        ]);

        for ($day = 13; $day <= 19; $day++) {
            MonitoringDailyResult::query()->create([
                'monitoring_id' => $monitoring->id,
                'date' => '2026-04-' . $day,
                'uptime_total' => 286,
                'downtime_total' => 2,
                'unknown_total' => 0,
                'uptime_percentage' => 99.31,
                'downtime_percentage' => 0.69,
                'unknown_percentage' => 0,
                'uptime_minutes' => 1430,
                'downtime_minutes' => 10,
                'unknown_minutes' => 0,
                'avg_response_time' => 120,
                'min_response_time' => 80,
                'max_response_time' => 250,
                'incidents_count' => 1,
            ]);
        }

        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-15 10:00:00',
            'up_at' => '2026-04-15 10:30:00',
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-16 11:00:00',
            'up_at' => '2026-04-16 12:15:00',
        ]);

        MonitoringSslResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'expires_at' => '2026-05-01 00:00:00',
            'is_valid' => true,
            'issuer' => 'Example CA',
            'issued_at' => '2026-02-01 00:00:00',
        ]);
        MonitoringDomainResult::query()->create([
            'monitoring_id' => $domainMonitoring->id,
            'expires_at' => '2026-05-10 00:00:00',
            'is_valid' => true,
            'registrar' => 'Example Registrar',
            'checked_at' => '2026-04-20 00:00:00',
        ]);

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-19',
        ]);

        Mail::assertSent(WeeklyMonitoringDigestMail::class, function (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail) use ($user): bool {
            $rendered = $weeklyMonitoringDigestMail->render();

            return $weeklyMonitoringDigestMail->hasTo($user->email)
                && $weeklyMonitoringDigestMail->digest['period_start']->toDateString() === '2026-04-13'
                && $weeklyMonitoringDigestMail->digest['period_end']->toDateString() === '2026-04-19'
                && round($weeklyMonitoringDigestMail->digest['overview']['uptime_percentage'], 2) === 99.31
                && $weeklyMonitoringDigestMail->digest['overview']['incidents_count'] === 2
                && $weeklyMonitoringDigestMail->digest['overview']['longest_downtime_minutes'] === 75
                && count($weeklyMonitoringDigestMail->digest['ssl_warnings']) === 1
                && count($weeklyMonitoringDigestMail->digest['domain_warnings']) === 1
                && str_contains($rendered, 'Storefront')
                && str_contains($rendered, '99.31%')
                && str_contains($rendered, 'SSL certificates')
                && str_contains($rendered, 'Domains')
                && str_contains($rendered, 'class="mail-button"')
                && ! str_contains($rendered, 'class="button"');
        });
    }

    public function test_weekly_digest_monitoring_table_uses_mobile_responsive_markup(): void
    {
        $user = User::factory()->make([
            'name' => 'Mobile User',
        ]);

        $weeklyMonitoringDigestMail = new WeeklyMonitoringDigestMail([
            'period_start' => Date::parse('2026-04-13'),
            'period_end' => Date::parse('2026-04-19'),
            'frequency' => 'weekly',
            'overview' => [
                'uptime_percentage' => 99.12,
                'incidents_count' => 2,
                'longest_downtime_minutes' => 12,
                'monitorings_count' => 1,
            ],
            'monitorings' => [
                [
                    'name' => 'Very long storefront monitor name',
                    'target' => 'https://very-long-subdomain.example.com/status/with/a/path/that/needs/to-wrap-on-mobile',
                    'uptime_percentage' => 99.12,
                    'incidents_count' => 2,
                    'downtime_minutes' => 12,
                    'longest_downtime_minutes' => 12,
                ],
            ],
            'ssl_warnings' => [],
            'domain_warnings' => [],
        ], $user);

        $rendered = $weeklyMonitoringDigestMail->render();

        $this->assertStringContainsString('class="digest-table digest-monitorings-table"', $rendered);
        $this->assertStringContainsString('class="digest-monitoring-row"', $rendered);
        $this->assertStringContainsString('class="digest-mobile-label"', $rendered);
        $this->assertStringContainsString('class="digest-monitoring-target"', $rendered);
    }

    public function test_weekly_digest_uses_localized_absolute_dates(): void
    {
        app()->setLocale('de');

        $user = User::factory()->make([
            'locale' => 'de',
        ]);
        $weeklyMonitoringDigestMail = new WeeklyMonitoringDigestMail([
            'period_start' => Date::parse('2026-04-13'),
            'period_end' => Date::parse('2026-04-19'),
            'frequency' => 'weekly',
            'overview' => [
                'uptime_percentage' => 99.12,
                'incidents_count' => 0,
                'longest_downtime_minutes' => 0,
                'monitorings_count' => 1,
            ],
            'monitorings' => [],
            'ssl_warnings' => [[
                'name' => 'Storefront',
                'target' => 'https://example.com',
                'is_valid' => true,
                'expires_at' => Date::parse('2027-01-01'),
            ]],
            'domain_warnings' => [],
        ], $user);

        $rendered = $weeklyMonitoringDigestMail->render();

        $this->assertStringContainsString('13.04.2026', $rendered);
        $this->assertStringContainsString('19.04.2026', $rendered);
        $this->assertStringContainsString('läuft am 01.01.2027 ab', $rendered);
        $this->assertStringNotContainsString('2026-04-13', $rendered);
    }

    public function test_weekly_digest_builds_monitoring_summaries_with_constant_query_count(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => 'weekly',
        ]);

        for ($monitoringIndex = 1; $monitoringIndex <= 8; $monitoringIndex++) {
            $monitoring = Monitoring::factory()->for($user)->create([
                'name' => sprintf('Storefront %02d', $monitoringIndex),
                'type' => MonitoringType::HTTP,
            ]);

            for ($day = 13; $day <= 19; $day++) {
                MonitoringDailyResult::query()->create([
                    'monitoring_id' => $monitoring->id,
                    'date' => '2026-04-' . $day,
                    'uptime_total' => 286,
                    'downtime_total' => 2,
                    'unknown_total' => 0,
                    'uptime_percentage' => 99.31,
                    'downtime_percentage' => 0.69,
                    'unknown_percentage' => 0,
                    'uptime_minutes' => 1430,
                    'downtime_minutes' => 10,
                    'unknown_minutes' => 0,
                    'avg_response_time' => 120,
                    'min_response_time' => 80,
                    'max_response_time' => 250,
                    'incidents_count' => 1,
                ]);
            }

            Incident::query()->create([
                'monitoring_id' => $monitoring->id,
                'down_at' => '2026-04-15 10:00:00',
                'up_at' => '2026-04-15 10:30:00',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $digest = resolve(WeeklyMonitoringDigestService::class)->buildForUser(
            $user,
            Date::parse('2026-04-19'),
            'weekly'
        );

        $selectQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_starts_with(mb_strtolower($query['query']), 'select'))
            ->values();

        $this->assertSame(8, $digest['overview']['monitorings_count']);
        $this->assertSame(8, $digest['overview']['incidents_count']);
        $this->assertLessThanOrEqual(5, $selectQueries->count(), (string) $selectQueries->pluck('query')->implode(PHP_EOL));
    }

    public function test_sends_weekly_digest_to_demo_users_when_profile_setting_is_enabled(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $demoUser = User::factory()->create([
            'role' => UserRole::DEMO,
            'monitoring_digest_enabled' => true,
        ]);
        Monitoring::factory()->for($demoUser)->create();

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-19',
        ]);

        Mail::assertSent(WeeklyMonitoringDigestMail::class, function (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail) use ($demoUser): bool {
            return $weeklyMonitoringDigestMail->hasTo($demoUser->email)
                && $weeklyMonitoringDigestMail->digest['overview']['monitorings_count'] === 1;
        });
    }

    public function test_weekly_digest_respects_daily_and_monthly_due_dates(): void
    {
        Date::setTestNow('2026-06-01 09:00:00');

        try {
            Package::factory()->create();
            $dailyUser = User::factory()->create([
                'monitoring_digest_enabled' => true,
                'monitoring_digest_frequency' => 'daily',
            ]);
            $monthlyUser = User::factory()->create([
                'monitoring_digest_enabled' => true,
                'monitoring_digest_frequency' => 'monthly',
            ]);
            $weeklyDefaultUser = User::factory()->create([
                'monitoring_digest_enabled' => true,
                'monitoring_digest_frequency' => '',
            ]);

            foreach ([$dailyUser, $monthlyUser, $weeklyDefaultUser] as $user) {
                Monitoring::factory()->for($user)->create();
            }

            Mail::fake();

            Artisan::call('notifications:send-weekly-monitoring-digest');

            Mail::assertSent(WeeklyMonitoringDigestMail::class, fn (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail): bool => $weeklyMonitoringDigestMail->hasTo($dailyUser->email));
            Mail::assertSent(WeeklyMonitoringDigestMail::class, fn (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail): bool => $weeklyMonitoringDigestMail->hasTo($monthlyUser->email));
            Mail::assertSent(WeeklyMonitoringDigestMail::class, fn (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail): bool => $weeklyMonitoringDigestMail->hasTo($weeklyDefaultUser->email));
        } finally {
            Date::setTestNow();
        }
    }

    public function test_weekly_digest_skips_monthly_frequency_when_not_first_day(): void
    {
        Date::setTestNow('2026-06-02 09:00:00');

        try {
            Package::factory()->create();
            $monthlyUser = User::factory()->create([
                'monitoring_digest_enabled' => true,
                'monitoring_digest_frequency' => 'monthly',
            ]);
            Monitoring::factory()->for($monthlyUser)->create();

            Mail::fake();

            Artisan::call('notifications:send-weekly-monitoring-digest');

            Mail::assertNothingSent();
        } finally {
            Date::setTestNow();
        }
    }

    public function test_does_not_send_weekly_digest_to_users_without_active_monitorings(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $pausedUser = User::factory()->create([
            'monitoring_digest_enabled' => true,
        ]);
        Monitoring::factory()->for($pausedUser)->create([
            'status' => MonitoringLifecycleStatus::PAUSED,
        ]);

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-19',
        ]);

        Mail::assertNothingSent();
    }

    public function test_does_not_send_weekly_digest_when_user_email_is_unverified(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $user = User::factory()->unverified()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => 'weekly',
        ]);
        Monitoring::factory()->for($user)->create();

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-19',
        ]);

        Mail::assertNothingSent();
    }

    public function test_digest_respects_user_frequency_settings(): void
    {
        Date::setTestNow('2026-04-21 09:00:00');
        Package::factory()->create();

        $dailyUser = User::factory()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => 'daily',
        ]);
        Monitoring::factory()->for($dailyUser)->create();

        $weeklyUser = User::factory()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => 'weekly',
        ]);
        Monitoring::factory()->for($weeklyUser)->create();

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-20',
        ]);

        Mail::assertSent(WeeklyMonitoringDigestMail::class, fn (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail): bool => $weeklyMonitoringDigestMail->hasTo($dailyUser->email)
            && $weeklyMonitoringDigestMail->digest['frequency'] === 'daily'
            && $weeklyMonitoringDigestMail->digest['period_start']->toDateString() === '2026-04-20'
            && $weeklyMonitoringDigestMail->digest['period_end']->toDateString() === '2026-04-20');
        Mail::assertNotSent(WeeklyMonitoringDigestMail::class, fn (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail): bool => $weeklyMonitoringDigestMail->hasTo($weeklyUser->email));
    }

    public function test_blank_digest_frequency_defaults_to_weekly(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => '',
        ]);
        Monitoring::factory()->for($user)->create();

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-19',
        ]);

        Mail::assertSent(WeeklyMonitoringDigestMail::class, fn (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail): bool => $weeklyMonitoringDigestMail->hasTo($user->email)
            && $weeklyMonitoringDigestMail->digest['frequency'] === 'weekly'
            && $weeklyMonitoringDigestMail->digest['period_start']->toDateString() === '2026-04-13'
            && $weeklyMonitoringDigestMail->digest['period_end']->toDateString() === '2026-04-19');
    }

    public function test_period_end_option_scopes_expiry_warnings_to_the_digest_window(): void
    {
        Date::setTestNow('2026-05-20 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create([
            'monitoring_digest_enabled' => true,
            'monitoring_digest_frequency' => 'daily',
        ]);
        $monitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Storefront',
            'target' => 'https://example.com',
            'type' => MonitoringType::HTTP,
        ]);

        MonitoringSslResult::query()->create([
            'monitoring_id' => $monitoring->id,
            'expires_at' => '2026-05-25 00:00:00',
            'is_valid' => true,
            'issuer' => 'Example CA',
            'issued_at' => '2026-02-01 00:00:00',
        ]);

        Mail::fake();

        Artisan::call('notifications:send-weekly-monitoring-digest', [
            '--period-end' => '2026-04-19',
        ]);

        Mail::assertSent(WeeklyMonitoringDigestMail::class, function (WeeklyMonitoringDigestMail $weeklyMonitoringDigestMail) use ($user): bool {
            return $weeklyMonitoringDigestMail->hasTo($user->email)
                && $weeklyMonitoringDigestMail->digest['period_end']->toDateString() === '2026-04-19'
                && count($weeklyMonitoringDigestMail->digest['ssl_warnings']) === 0;
        });
    }

    public function test_weekly_digest_clips_incidents_to_the_requested_period(): void
    {
        Date::setTestNow('2026-04-20 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Boundary Monitor',
            'target' => 'https://example.com',
            'type' => MonitoringType::HTTP,
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-01 00:00:00',
            'up_at' => '2026-04-13 00:30:00',
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-19 22:00:00',
            'up_at' => '2026-04-25 00:00:00',
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-19 23:00:00',
            'up_at' => null,
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-12 22:00:00',
            'up_at' => '2026-04-12 23:00:00',
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-04-20 00:00:00',
            'up_at' => null,
        ]);

        $digest = resolve(WeeklyMonitoringDigestService::class)->buildForUser($user, Date::parse('2026-04-19'));

        $this->assertSame(3, $digest['overview']['incidents_count']);
        $this->assertSame(119, $digest['overview']['longest_downtime_minutes']);
        $this->assertSame(3, $digest['monitorings'][0]['incidents_count']);
        $this->assertSame(119, $digest['monitorings'][0]['longest_downtime_minutes']);
    }

    public function test_weekly_digest_excludes_maintenance_windows_from_availability(): void
    {
        Date::setTestNow('2026-05-11 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create();
        $availableMonitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Available monitor',
            'target' => 'https://available.example.com',
            'type' => MonitoringType::HTTP,
        ]);
        $maintenanceMonitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Maintenance monitor',
            'target' => 'https://maintenance.example.com',
            'type' => MonitoringType::HTTP,
            'maintenance_from' => Date::parse('2026-05-04 00:00:00'),
            'maintenance_until' => Date::parse('2026-05-10 23:59:59'),
        ]);

        for ($day = 4; $day <= 10; $day++) {
            MonitoringDailyResult::query()->create([
                'monitoring_id' => $availableMonitoring->id,
                'date' => '2026-05-' . mb_str_pad((string) $day, 2, '0', STR_PAD_LEFT),
                'uptime_total' => 288,
                'downtime_total' => 0,
                'unknown_total' => 0,
                'uptime_percentage' => 100,
                'downtime_percentage' => 0,
                'unknown_percentage' => 0,
                'uptime_minutes' => 1440,
                'downtime_minutes' => 0,
                'unknown_minutes' => 0,
                'avg_response_time' => 120,
                'min_response_time' => 80,
                'max_response_time' => 250,
                'incidents_count' => 0,
            ]);
            MonitoringDailyResult::query()->create([
                'monitoring_id' => $maintenanceMonitoring->id,
                'date' => '2026-05-' . mb_str_pad((string) $day, 2, '0', STR_PAD_LEFT),
                'uptime_total' => 0,
                'downtime_total' => 0,
                'unknown_total' => 288,
                'uptime_percentage' => 0,
                'downtime_percentage' => 0,
                'unknown_percentage' => 100,
                'uptime_minutes' => 0,
                'downtime_minutes' => 0,
                'unknown_minutes' => 1440,
                'avg_response_time' => 0,
                'min_response_time' => 0,
                'max_response_time' => 0,
                'incidents_count' => 0,
            ]);
        }

        $digest = resolve(WeeklyMonitoringDigestService::class)->buildForUser($user, Date::parse('2026-05-10'));
        $maintenanceRow = collect($digest['monitorings'])->firstWhere('name', 'Maintenance monitor');

        $this->assertSame(100.0, round($digest['overview']['uptime_percentage'], 2));
        $this->assertNull($maintenanceRow['uptime_percentage']);
        $this->assertSame(0, $maintenanceRow['downtime_minutes']);
    }

    public function test_weekly_digest_excludes_maintenance_overlap_from_incident_downtime(): void
    {
        Date::setTestNow('2026-05-11 09:00:00');
        Package::factory()->create();

        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create([
            'name' => 'Maintenance incident monitor',
            'target' => 'https://maintenance.example.com',
            'type' => MonitoringType::HTTP,
            'maintenance_from' => Date::parse('2026-05-06 10:00:00'),
            'maintenance_until' => Date::parse('2026-05-06 11:00:00'),
        ]);

        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-05-06 09:30:00',
            'up_at' => '2026-05-06 11:30:00',
        ]);
        Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => '2026-05-06 10:15:00',
            'up_at' => '2026-05-06 10:45:00',
        ]);

        $digest = resolve(WeeklyMonitoringDigestService::class)->buildForUser($user, Date::parse('2026-05-10'));

        $this->assertSame(1, $digest['overview']['incidents_count']);
        $this->assertSame(60, $digest['overview']['longest_downtime_minutes']);
        $this->assertSame(1, $digest['monitorings'][0]['incidents_count']);
        $this->assertSame(60, $digest['monitorings'][0]['longest_downtime_minutes']);
    }
}
