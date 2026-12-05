<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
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

    public function down(): void
    {
        Schema::dropIfExists('notification_channel_usages');
        Schema::dropIfExists('user_phone_numbers');
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropColumn(['sms_limit_per_month', 'voice_calls_limit_per_month']);
        });
    }
};
