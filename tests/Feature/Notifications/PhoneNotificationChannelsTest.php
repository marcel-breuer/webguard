<?php

declare(strict_types=1);

use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\NotificationChannelUsage;
use App\Models\Package;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use App\Models\UserPhoneNumber;
use App\Services\Notifications\SmsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Package::factory()->create();
});

it('verifies an encrypted phone number with a code sent by the SMS provider', function (): void {
    $package = Package::factory()->create(['sms_limit_per_month' => 2]);
    $user = User::factory()->create(['package_id' => $package->id]);
    $message = null;
    $provider = new class($message) implements SmsProvider
    {
        public function __construct(public mixed &$message) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $to, string $message): void
        {
            $this->message = $message;
        }
    };
    app()->instance(SmsProvider::class, $provider);

    $this->actingAs($user)->postJson('/api/profile/phone-number', ['phone' => '+14155552671'])->assertAccepted();

    expect($message)->toBeString();
    preg_match('/\b(\d{6})\b/', $message, $matches);
    $this->actingAs($user)->postJson('/api/profile/phone-number/confirm', ['code' => $matches[1]])->assertOk();

    $phone = UserPhoneNumber::query()->where('user_id', $user->id)->firstOrFail();
    expect($phone->verified_at)->not->toBeNull()
        ->and($phone->getRawOriginal('phone_number'))->not->toBe('+14155552671')
        ->and($phone->phone_number)->toBe('+14155552671');

    $this->actingAs($user)->getJson('/api/profile/phone-number')->assertOk()->assertJsonPath('data.last_four', '2671');
});

it('enforces the monthly SMS quota before sending a verification message', function (): void {
    $package = Package::factory()->create(['sms_limit_per_month' => 1]);
    $user = User::factory()->create(['package_id' => $package->id]);
    $sendCount = 0;
    app()->instance(SmsProvider::class, new class($sendCount) implements SmsProvider
    {
        public function __construct(public int &$sendCount) {}

        public function isConfigured(): bool
        {
            return true;
        }

        public function send(string $to, string $message): void
        {
            $this->sendCount++;
        }
    });

    $this->actingAs($user)->postJson('/api/profile/phone-number', ['phone' => '+14155552671'])->assertAccepted();
    $this->actingAs($user)->postJson('/api/profile/phone-number', ['phone' => '+14155552672'])->assertTooManyRequests();

    expect($sendCount)->toBe(1);
});

it('shows monthly phone usage alongside each package limit to admins', function (): void {
    $package = Package::factory()->create(['monitoring_limit' => 9999, 'sms_limit_per_month' => 5, 'voice_calls_limit_per_month' => 3]);
    $user = User::factory()->create(['package_id' => $package->id]);
    $admin = User::factory()->create(['role' => UserRole::ADMIN]);

    foreach (['sms', 'sms', 'voice'] as $channel) {
        NotificationChannelUsage::query()->create([
            'user_id' => $user->id,
            'package_id' => $package->id,
            'channel' => $channel,
            'period_start' => now()->startOfMonth()->toDateString(),
        ]);
    }

    $this->actingAs($admin)->getJson(route('app.admin.packages.index', ['search' => 9999]))
        ->assertOk()
        ->assertJsonPath('data.items.0.sms_limit_per_month', 5)
        ->assertJsonPath('data.items.0.sms_usage_this_month', 2)
        ->assertJsonPath('data.items.0.voice_calls_limit_per_month', 3)
        ->assertJsonPath('data.items.0.voice_usage_this_month', 1);
});

it('accepts a signed voice acknowledgement from a verified team member only', function (): void {
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $outsider = User::factory()->create();
    $team = Team::factory()->create(['created_by_user_id' => $admin->id]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $admin->id, 'role' => TeamRole::ADMIN]);
    TeamMembership::query()->create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => TeamRole::MEMBER]);
    $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id]);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
    UserPhoneNumber::query()->create([
        'user_id' => $member->id,
        'phone_number' => '+14155552671',
        'phone_hash' => hash_hmac('sha256', '+14155552671', (string) config('app.key')),
        'verified_at' => now(),
    ]);
    config(['services.twilio.auth_token' => 'auth-token']);
    $url = route('twilio.voice.acknowledge', ['incident' => $incident->id, 'user' => $member->id]);
    $parameters = ['Digits' => '1', 'To' => '+14155552671'];
    $signature = twilioSignature($url, $parameters, 'auth-token');

    $this->post($url, $parameters, ['X-Twilio-Signature' => $signature])->assertOk()->assertSee('The incident was acknowledged.');
    expect($incident->fresh()->acknowledged_by)->toBe($member->id);

    $otherIncident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
    $otherUrl = route('twilio.voice.acknowledge', ['incident' => $otherIncident->id, 'user' => $outsider->id]);
    $this->post($otherUrl, $parameters, ['X-Twilio-Signature' => twilioSignature($otherUrl, $parameters, 'auth-token')])
        ->assertForbidden();
    expect($otherIncident->fresh()->acknowledged_at)->toBeNull();
});

function twilioSignature(string $url, array $parameters, string $token): string
{
    ksort($parameters, SORT_STRING);
    foreach ($parameters as $key => $value) {
        $url .= $key . $value;
    }

    return base64_encode(hash_hmac('sha1', $url, $token, true));
}
