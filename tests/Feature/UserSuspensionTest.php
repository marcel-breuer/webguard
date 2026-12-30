<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ApiKeyAbility;
use App\Enums\MonitoringType;
use App\Enums\NotificationType;
use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Mail\AccountSuspendedMail;
use App\Mail\MonitoringAlertMail;
use App\Mail\MonitoringGroupSlaReportMail;
use App\Mail\UnreadNotificationsReminderMail;
use App\Mail\WeeklyMonitoringDigestMail;
use App\Models\Monitoring;
use App\Models\MonitoringDailyResult;
use App\Models\MonitoringGroup;
use App\Models\MonitoringNotification;
use App\Models\OAuthAuthorizationCode;
use App\Models\OAuthClient;
use App\Models\OAuthGrant;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\ApiKeyService;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use stdClass;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

final class UserSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private const REDIRECT = 'https://client.example.test/callback';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    protected function setUp(): void
    {
        parent::setUp();

        Package::factory()->create();
    }

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function mailLocales(): array
    {
        return ['de' => ['de'], 'en' => ['en'], 'es' => ['es'], 'fr' => ['fr'], 'it' => ['it'], 'pt' => ['pt']];
    }

    public function test_admin_suspends_and_reactivates_a_user(): void
    {
        Mail::fake();
        Date::setTestNow('2026-12-30 10:00:00');
        $suspendedAt = now()->toIso8601String();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $user = User::factory()->create(['locale' => 'en', 'mail_locale' => 'de']);
        $user->createToken('ios-app:Phone');
        $password = $user->password;

        $this->actingAs($admin)->postJson(route('app.admin.users.suspend', $user))
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.suspended_at', $suspendedAt);

        $this->assertTrue($user->refresh()->isSuspended());
        $this->assertSame($password, $user->password);
        $this->assertSame(1, $user->tokens()->count());
        Mail::assertSentCount(1);
        Mail::assertSent(AccountSuspendedMail::class, static fn (AccountSuspendedMail $mail): bool => $mail->hasTo($user->email) && $mail->locale === 'de');
        $this->assertSuspensionLogged($admin, $user, suspended: true);

        $this->actingAs($admin)->getJson(route('app.admin.users.index'))
            ->assertOk()
            ->assertJsonFragment(['id' => $user->id, 'suspended_at' => $suspendedAt])
            ->assertJsonFragment(['id' => $admin->id, 'suspended_at' => null]);

        $this->actingAs($admin)->postJson(route('app.admin.users.unsuspend', $user))
            ->assertOk()
            ->assertJsonPath('data.suspended_at', null);

        $this->assertFalse($user->refresh()->isSuspended());
        $this->assertSame($password, $user->password);
        $this->assertSame(1, $user->tokens()->count());
        Mail::assertSentCount(1);
        $this->assertSuspensionLogged($admin, $user, suspended: false);
    }

    public function test_suspending_twice_keeps_the_timestamp_and_sends_one_email(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $user = User::factory()->create();

        Date::setTestNow('2026-12-30 10:00:00');
        $suspendedAt = now()->toIso8601String();
        $this->actingAs($admin)->postJson(route('app.admin.users.suspend', $user))->assertOk();
        Date::setTestNow('2026-12-30 11:00:00');
        $this->actingAs($admin)->postJson(route('app.admin.users.suspend', $user))
            ->assertOk()
            ->assertJsonPath('data.suspended_at', $suspendedAt);

        Mail::assertSentCount(1);
    }

    public function test_a_failing_mail_transport_does_not_prevent_the_suspension(): void
    {
        Exceptions::fake();
        Mail::shouldReceive('to->send')->once()->andThrow(new TransportException('550 mailbox unavailable'));
        $user = User::factory()->create();

        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))
            ->postJson(route('app.admin.users.suspend', $user))
            ->assertOk();

        $this->assertTrue($user->refresh()->isSuspended());
        Exceptions::assertReported(TransportException::class);
    }

    public function test_own_and_demo_accounts_cannot_be_suspended_but_other_admins_can(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $demo = User::factory()->create(['role' => UserRole::DEMO]);
        $otherAdmin = User::factory()->create(['role' => UserRole::ADMIN]);

        foreach ([$admin, $demo] as $user) {
            $this->actingAs($admin)->postJson(route('app.admin.users.suspend', $user))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user');
            $this->assertFalse($user->refresh()->isSuspended());
        }
        Mail::assertNothingSent();

        $this->actingAs($admin)->postJson(route('app.admin.users.suspend', $otherAdmin))->assertOk();
        $this->assertTrue($otherAdmin->refresh()->isSuspended());
    }

    public function test_only_admins_can_change_a_suspension(): void
    {
        $member = User::factory()->create();
        $user = User::factory()->create();
        $suspended = User::factory()->suspended()->create();

        $this->actingAs($member)->postJson(route('app.admin.users.suspend', $user))->assertForbidden();
        $this->actingAs($member)->postJson(route('app.admin.users.unsuspend', $suspended))->assertForbidden();

        $this->assertFalse($user->refresh()->isSuspended());
        $this->assertTrue($suspended->refresh()->isSuspended());
    }

    #[DataProvider('mailLocales')]
    public function test_the_email_is_translated(string $locale): void
    {
        $user = User::factory()->create(['name' => 'Alex']);
        app()->setLocale($locale);
        $mail = new AccountSuspendedMail($user);

        foreach (['subject', 'greeting', 'intro', 'login', 'monitoring', 'support'] as $key) {
            $this->assertTrue(trans()->hasForLocale("mail.account_suspended.{$key}", $locale));
        }
        foreach (['suspended', 'suspend_self', 'suspend_demo'] as $key) {
            $this->assertTrue(trans()->hasForLocale("auth.{$key}", $locale));
        }
        $mail->assertHasSubject(__('mail.account_suspended.subject'));
        $mail->assertSeeInHtml(__('mail.account_suspended.intro'));
        $mail->assertSeeInHtml('Alex');
        $mail->assertDontSeeInHtml('mail-button"', false);
    }

    public function test_web_login_discloses_the_suspension_only_with_the_correct_password(): void
    {
        Event::fake([Login::class]);
        $user = User::factory()->suspended()->create(['email' => 'suspended@example.test']);

        $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', __('auth.suspended'));
        $this->assertGuest();
        $this->assertSame(0, RateLimiter::attempts('suspended@example.test|127.0.0.1'));

        $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', __('auth.failed'));
        $this->assertGuest();
        $this->assertSame(1, RateLimiter::attempts('suspended@example.test|127.0.0.1'));
        Event::assertNotDispatched(Login::class);
    }

    public function test_mobile_login_discloses_the_suspension_only_with_the_correct_password(): void
    {
        $user = User::factory()->suspended()->create();

        foreach (['password' => 'auth.suspended', 'wrong' => 'auth.failed'] as $password => $message) {
            $this->postJson('/api/mobile/login', ['email' => $user->email, 'password' => $password])
                ->assertUnprocessable()
                ->assertJsonPath('errors.email.0', __($message));
        }

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_an_existing_session_ends_after_the_suspension(): void
    {
        $user = User::factory()->create();
        $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => 'password', 'remember' => true])->assertOk();
        $this->getJson('/api/session')->assertOk();

        $this->setSuspended($user, true);
        $this->getJson('/api/session')
            ->assertUnauthorized()
            ->assertJsonPath('message', __('auth.suspended'));
        $this->assertGuest('web');

        // The session itself is gone, so a reactivation does not revive it.
        $this->setSuspended($user, false);
        $this->getJson('/api/session')->assertUnauthorized();
    }

    public function test_a_remember_cookie_does_not_sign_a_suspended_user_in_again(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $user = User::factory()->create(['remember_token' => 'remembered']);
        $recaller = Auth::guard('web')->getRecallerName();
        $cookie = $user->id . '|remembered|' . Auth::guard('web')->hashPasswordForCookie($user->password);

        $this->withCookie($recaller, $cookie)->withCredentials()->getJson('/api/session')->assertOk();

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin)->postJson(route('app.admin.users.suspend', $user))->assertOk();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withCookie($recaller, $cookie)->withCredentials()->getJson('/api/session')->assertUnauthorized();
        $this->withCookie($recaller, $cookie)->withCredentials()->getJson(route('auth.options'))->assertOk();
    }

    public function test_the_authenticated_guest_area_routes_reject_a_suspended_session(): void
    {
        $user = User::factory()->unverified()->suspended()->create();

        $this->actingAs($user)->postJson(route('auth.password.confirm'), ['password' => 'password'])->assertUnauthorized();
        $this->actingAs($user)->postJson(route('auth.verification.send'))->assertUnauthorized();
        $this->actingAs($user)->get(url()->temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ], absolute: false))->assertRedirect(route('login'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_api_keys_and_mobile_tokens_pause_during_the_suspension(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $apiKey = $user->createToken(ApiKeyService::storedName('Automation'), [ApiKeyAbility::MANAGEMENT_READ->value])->plainTextToken;
        $legacyKey = $user->createToken(ApiKeyService::LEGACY_TOKEN_NAME)->plainTextToken;
        $mobileToken = $user->createToken('ios-app:Phone')->plainTextToken;
        $requests = [
            [$apiKey, '/api/monitorings'],
            [$legacyKey, '/api/api-keys'],
            [$mobileToken, '/api/mobile/me'],
        ];

        foreach ([[false, 200], [true, 401], [false, 200]] as [$suspended, $status]) {
            $this->setSuspended($user, $suspended);

            foreach ($requests as [$token, $uri]) {
                $this->forgetAuth();
                $this->withToken($token)->getJson($uri)->assertStatus($status);
            }
            $this->mcp($apiKey)->assertStatus($status);
        }
    }

    public function test_the_suspension_is_checked_before_api_usage_is_counted(): void
    {
        Queue::fake();
        $user = User::factory()->suspended()->create();
        $apiKey = $user->createToken(ApiKeyService::storedName('Automation'), [ApiKeyAbility::MANAGEMENT_READ->value])->plainTextToken;

        $this->withToken($apiKey)->getJson('/api/monitorings')->assertUnauthorized();

        $this->assertSame(0, RateLimiter::attempts('api:' . $user->id));
        Queue::assertNothingPushed();
    }

    public function test_every_route_with_user_authentication_checks_the_suspension(): void
    {
        $unprotected = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn ($route): bool => array_intersect(['auth', 'auth:sanctum', \App\Http\Middleware\AuthenticateMcpRequest::class], $route->gatherMiddleware()) !== [])
            ->reject(static fn ($route): bool => in_array('not-suspended', $route->gatherMiddleware(), true))
            ->map(static fn ($route): ?string => $route->getName())
            ->values()
            ->all();

        $this->assertSame(['server-health.bearer.store', 'server-health.bearer.legacy.store'], $unprotected);
        $this->assertSame(EnsureUserIsNotSuspended::class, Route::getMiddleware()['not-suspended']);
    }

    public function test_server_health_reports_of_a_suspended_owner_still_succeed(): void
    {
        $user = User::factory()->suspended()->create();
        $monitoring = Monitoring::factory()->for($user)->create(['type' => MonitoringType::SERVER_HEALTH]);
        $token = $user->createToken(ApiKeyService::storedName('Agent'), [ApiKeyAbility::SERVER_HEALTH_WRITE->value])->plainTextToken;

        $this->withToken($token)
            ->postJson(route('server-health.bearer.store', $monitoring), ['cpu_usage_percent' => 42.5])
            ->assertOk();
    }

    public function test_an_authorization_code_of_a_suspended_user_is_refused(): void
    {
        $user = User::factory()->suspended()->create();
        $client = OAuthClient::factory()->create(['redirect_uris' => [self::REDIRECT]]);
        (new OAuthAuthorizationCode)->forceFill([
            'code_hash' => hash('sha256', 'the-code'),
            'user_id' => $user->id,
            'client_id' => $client->id,
            'scopes' => ['analytics:read'],
            'redirect_uri' => self::REDIRECT,
            'resource' => url('/api/mcp'),
            'code_challenge' => mb_rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
            'expires_at' => now()->addMinute(),
        ])->save();

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client->id, 'code' => 'the-code',
            'redirect_uri' => self::REDIRECT, 'code_verifier' => self::VERIFIER,
        ])->assertBadRequest()->assertJsonPath('error', 'invalid_grant');

        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(0, OAuthGrant::query()->count());
    }

    public function test_an_oauth_refresh_token_survives_the_suspension(): void
    {
        $user = User::factory()->suspended()->create();
        $client = OAuthClient::factory()->create();
        OAuthGrant::query()->create(['user_id' => $user->id, 'client_id' => $client->id, 'scopes' => ['analytics:read']])
            ->forceFill(['refresh_token_hash' => hash('sha256', 'the-refresh-token'), 'refresh_expires_at' => now()->addDay()])
            ->save();
        $payload = ['grant_type' => 'refresh_token', 'client_id' => $client->id, 'refresh_token' => 'the-refresh-token'];

        $this->postJson('/oauth/token', $payload)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');

        $this->setSuspended($user, false);
        $this->postJson('/oauth/token', $payload)->assertOk()->assertJsonStructure(['access_token', 'refresh_token']);
    }

    public function test_a_suspended_session_cannot_accept_a_team_invitation(): void
    {
        $user = User::factory()->suspended()->create();
        $inviter = User::factory()->create();
        $team = Team::factory()->create(['created_by_user_id' => $inviter->id]);
        TeamInvitation::query()->create([
            'team_id' => $team->id,
            'email' => $user->email,
            'role' => TeamRole::MEMBER,
            'token_hash' => hash('sha256', 'invite-token'),
            'invited_by_user_id' => $inviter->id,
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($user)->get(route('team-invitations.accept', 'invite-token'))->assertRedirect(route('login'));

        $this->assertGuest('web');
        $this->assertDatabaseMissing('team_memberships', ['user_id' => $user->id]);
    }

    public function test_summary_emails_skip_suspended_users(): void
    {
        Mail::fake();
        Date::setTestNow('2026-06-01 09:00:00'); // A Monday and the first day of a month.
        $active = $this->userWithSummaryData(User::factory()->create());
        $this->userWithSummaryData(User::factory()->suspended()->create());

        foreach ([
            'notifications:remind-unread-weekly' => UnreadNotificationsReminderMail::class,
            'notifications:send-weekly-monitoring-digest' => WeeklyMonitoringDigestMail::class,
            'monitoring:send-sla-reports' => MonitoringGroupSlaReportMail::class,
        ] as $command => $mailable) {
            $this->artisan($command)->assertSuccessful();

            Mail::assertSent($mailable, 1);
            Mail::assertSent($mailable, static fn ($mail): bool => $mail->hasTo($active->email));
        }
    }

    public function test_monitoring_alerts_still_reach_a_suspended_user(): void
    {
        Mail::fake();
        Http::fake();
        $user = User::factory()->suspended()->create(['notification_channels' => ['email' => ['enabled' => true]]]);
        $monitoring = Monitoring::factory()->for($user)->create([
            'notification_on_failure' => true,
            'notification_channels' => ['email'],
        ]);
        MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id,
            'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN',
            'read' => false,
            'sent' => false,
        ]);

        $this->artisan('notifications:dispatch-status-changes')->assertSuccessful();

        Mail::assertQueued(MonitoringAlertMail::class, static fn (MonitoringAlertMail $mail): bool => $mail->hasTo($user->email));
    }

    private function assertSuspensionLogged(User $admin, User $user, bool $suspended): void
    {
        $activity = Activity::query()->whereMorphedTo('subject', $user)->latest('id')->firstOrFail();
        $changes = collect($activity->attribute_changes)->toArray();

        $this->assertTrue($activity->causer?->is($admin));
        $this->assertSame('user_updated', $activity->description);
        $this->assertArrayHasKey('suspended_at', $changes['attributes']);
        $this->assertSame($suspended, $changes['attributes']['suspended_at'] !== null);
        $this->assertSame($suspended, $changes['old']['suspended_at'] === null);
        $this->assertArrayNotHasKey('password', $changes['attributes']);
        $this->assertArrayNotHasKey('remember_token', $changes['attributes']);
    }

    private function setSuspended(User $user, bool $suspended): void
    {
        $user->forceFill(['suspended_at' => $suspended ? now() : null])->save();
        $this->forgetAuth();
    }

    private function forgetAuth(): void
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
    }

    private function mcp(string $token): TestResponse
    {
        $this->forgetAuth();

        return $this->postJson('/api/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-11-25', 'clientInfo' => ['name' => 'test', 'version' => '1'], 'capabilities' => new stdClass],
        ], ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json, text/event-stream']);
    }

    private function userWithSummaryData(User $user): User
    {
        $user->update([
            'monitoring_digest_enabled' => true,
            'unread_notifications_reminder_enabled' => true,
        ]);
        $monitoring = Monitoring::factory()->for($user)->create();
        MonitoringGroup::factory()->for($user)->create(['sla_target_percentage' => 99.9, 'sla_report_enabled' => true])
            ->monitorings()->attach($monitoring);
        MonitoringDailyResult::query()->create([
            'monitoring_id' => $monitoring->id, 'date' => '2026-05-15',
            'uptime_total' => 1, 'downtime_total' => 0, 'unknown_total' => 0,
            'uptime_percentage' => 100, 'downtime_percentage' => 0, 'unknown_percentage' => 0,
            'uptime_minutes' => 1440, 'downtime_minutes' => 0, 'unknown_minutes' => 0, 'incidents_count' => 0,
        ]);
        MonitoringNotification::query()->create([
            'monitoring_id' => $monitoring->id, 'type' => NotificationType::STATUS_CHANGE,
            'message' => 'DOWN', 'read' => false, 'sent' => true,
        ]);

        return $user;
    }
}
