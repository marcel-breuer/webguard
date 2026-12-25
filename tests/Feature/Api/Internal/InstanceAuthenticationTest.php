<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Internal;

use App\Models\ServerInstance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class InstanceAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const string KEY = 'first-instance-key-123456';

    private ServerInstance $serverInstance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->serverInstance = ServerInstance::query()->create([
            'code' => 'eu-9',
            'api_key_hash' => self::KEY,
            'is_active' => true,
        ]);
    }

    public function test_bcrypt_runs_only_for_the_first_call_with_a_valid_key(): void
    {
        $spy = Hash::spy();
        $spy->shouldReceive('check')->once()->andReturnTrue();

        $this->poll(self::KEY)->assertOk();
        $this->poll(self::KEY)->assertOk();
    }

    public function test_wrong_key_is_rejected_after_a_valid_key_was_cached(): void
    {
        $this->poll(self::KEY)->assertOk();

        $this->poll('wrong-instance-key-123456')->assertUnauthorized();
        $this->poll(self::KEY)->assertOk();
    }

    public function test_rotated_key_takes_effect_on_the_next_request(): void
    {
        $this->poll(self::KEY)->assertOk();

        $this->serverInstance->update(['api_key_hash' => 'second-instance-key-654321']);

        $this->poll(self::KEY)->assertUnauthorized();
        $this->poll('second-instance-key-654321')->assertOk();
    }

    public function test_deactivated_or_deleted_instance_is_rejected_despite_the_cache(): void
    {
        $this->poll(self::KEY)->assertOk();

        $this->serverInstance->update(['is_active' => false]);
        $this->poll(self::KEY)->assertUnauthorized();

        $this->serverInstance->delete();
        $this->poll(self::KEY)->assertUnauthorized();
    }

    public function test_stored_hash_stays_bcrypt_and_cache_never_holds_the_key(): void
    {
        $this->poll(self::KEY)->assertOk();

        $storedHash = (string) $this->serverInstance->fresh()?->api_key_hash;
        $cached = (string) Cache::get('instance-auth:' . $this->serverInstance->id);

        $this->assertTrue(Hash::isHashed($storedHash));
        $this->assertNotSame('', $cached);
        $this->assertNotSame(hash('sha256', self::KEY), $cached);
        $this->assertStringNotContainsString(self::KEY, $cached);
    }

    public function test_cache_outage_falls_back_to_the_password_hash(): void
    {
        Cache::shouldReceive('get')->andThrow(new RuntimeException('cache down'));
        Cache::shouldReceive('put', 'forever', 'has', 'funnel')->andThrow(new RuntimeException('cache down'));

        $this->assertTrue($this->serverInstance->verifyApiKey(self::KEY));
        $this->assertFalse($this->serverInstance->verifyApiKey('wrong-instance-key-123456'));
    }

    public function test_a_repeated_wrong_key_is_hashed_only_once(): void
    {
        $spy = Hash::spy();
        $spy->shouldReceive('check')->once()->andReturnFalse();

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->poll('wrong-instance-key-123456')->assertUnauthorized();
        }
    }

    public function test_failures_by_others_never_refuse_the_correct_key(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->poll('wrong-instance-key-' . $attempt)->assertUnauthorized();
        }

        $this->poll(self::KEY)->assertOk();
    }

    public function test_busy_hash_slots_delay_only_unseen_keys_and_answer_retryably(): void
    {
        $this->poll(self::KEY)->assertOk();
        Sleep::fake(syncWithCarbon: true);
        $this->freezeTime();

        foreach ([1, 2] as $slot) {
            $this->assertTrue(Cache::lock('instance-auth-slot:' . $this->serverInstance->id . $slot, 60)->get());
        }

        $this->poll(self::KEY)->assertOk();
        $this->poll('wrong-instance-key-123456')->assertServiceUnavailable()->assertHeader('Retry-After');
    }

    public function test_a_key_rejected_before_rotation_works_right_after_it(): void
    {
        $this->poll('second-instance-key-654321')->assertUnauthorized();

        $this->serverInstance->update(['api_key_hash' => 'second-instance-key-654321']);

        $this->poll('second-instance-key-654321')->assertOk();
    }

    private function poll(string $apiKey): TestResponse
    {
        return $this->getJson('/api/instances/monitorings?location=eu-9', [
            'X-INSTANCE-CODE' => 'eu-9',
            'X-API-KEY' => $apiKey,
        ]);
    }
}
