<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemoveSmsAndVoiceChannelsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require base_path('database/migrations/2026_12_22_000000_remove_sms_and_voice_channels.php');
    }

    public function test_legacy_sms_and_voice_references_are_cleaned_up(): void
    {
        Package::factory()->create();
        $user = User::factory()->create([
            'notification_channels' => [
                'email' => ['enabled' => true],
                'sms' => ['enabled' => true],
                'voice' => ['enabled' => true],
            ],
        ]);
        $team = Team::factory()->create();

        // Bring the schema back to the state before the migration.
        $this->migration()->down();

        $policyId = (string) Str::ulid();
        DB::table('escalation_policies')->insert(['id' => $policyId, 'team_id' => $team->id, 'name' => 'Policy', 'repeat_count' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['sms' => 1, 'voice' => 2, 'email' => 3] as $channel => $position) {
            DB::table('escalation_policy_steps')->insert(['id' => (string) Str::ulid(), 'escalation_policy_id' => $policyId, 'position' => $position, 'delay_minutes' => 5, 'target_type' => 'team_admins', 'channel' => $channel, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['sms', 'email'] as $channel) {
            DB::table('deferred_notifications')->insert(['id' => (string) Str::ulid(), 'user_id' => $user->id, 'channel' => $channel, 'payload' => '{}', 'deliver_after' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->migration()->up();

        $this->assertSame(['email'], array_keys($user->fresh()->notification_channels));
        $this->assertSame(
            [null, null, 'email'],
            DB::table('escalation_policy_steps')->orderBy('position')->pluck('channel')->all(),
        );
        $this->assertSame(['email'], DB::table('deferred_notifications')->pluck('channel')->all());
        $this->assertFalse(Schema::hasTable('user_phone_numbers'));
        $this->assertFalse(Schema::hasTable('notification_channel_usages'));
        $this->assertFalse(Schema::hasColumn('packages', 'sms_limit_per_month'));
        $this->assertFalse(Schema::hasColumn('packages', 'voice_calls_limit_per_month'));
    }

    public function test_migration_is_reversible(): void
    {
        $this->migration()->down();

        $this->assertTrue(Schema::hasTable('user_phone_numbers'));
        $this->assertTrue(Schema::hasTable('notification_channel_usages'));
        $this->assertTrue(Schema::hasColumn('packages', 'sms_limit_per_month'));

        $this->migration()->up();

        $this->assertFalse(Schema::hasTable('user_phone_numbers'));
    }
}
