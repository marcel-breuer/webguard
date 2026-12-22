<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    private const REMOVED_CHANNELS = ['sms', 'voice'];

    public function up(): void
    {
        // Steps without a channel use the recipient's own channel settings.
        DB::table('escalation_policy_steps')->whereIn('channel', self::REMOVED_CHANNELS)->update(['channel' => null]);
        // Undelivered replays for a removed channel can never be sent.
        DB::table('deferred_notifications')->whereIn('channel', self::REMOVED_CHANNELS)->delete();

        foreach (['users', 'monitorings', 'monitoring_notification_preferences'] as $table) {
            $this->stripChannelSettings($table);
        }

        // notification_channel_deliveries is history and keeps its plain string values.

        Schema::dropIfExists('notification_channel_usages');
        Schema::dropIfExists('user_phone_numbers');
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropColumn(['sms_limit_per_month', 'voice_calls_limit_per_month']);
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->unsignedInteger('sms_limit_per_month')->default(0);
            $table->unsignedInteger('voice_calls_limit_per_month')->default(0);
        });

        Schema::create('user_phone_numbers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('phone_number');
            $table->char('phone_hash', 64)->unique();
            $table->string('verification_code_hash')->nullable();
            $table->timestamp('verification_expires_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_channel_usages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 16);
            $table->date('period_start');
            $table->timestamps();
            $table->index(['user_id', 'channel', 'period_start'], 'notification_usage_user_channel_period_idx');
            $table->index(['package_id', 'channel', 'period_start'], 'notification_usage_package_channel_period_idx');
        });
    }

    private function stripChannelSettings(string $table): void
    {
        DB::table($table)->whereNotNull('notification_channels')->orderBy('id')->each(function (object $row) use ($table): void {
            $channels = json_decode((string) $row->notification_channels, true);

            if (! is_array($channels)) {
                return;
            }

            $cleaned = array_diff_key($channels, array_flip(self::REMOVED_CHANNELS));
            $cleaned = array_is_list($channels) ? array_values(array_diff($channels, self::REMOVED_CHANNELS)) : $cleaned;

            if ($cleaned !== $channels) {
                DB::table($table)->where('id', $row->id)->update(['notification_channels' => json_encode($cleaned)]);
            }
        });
    }
};
