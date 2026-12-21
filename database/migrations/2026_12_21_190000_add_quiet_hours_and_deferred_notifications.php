<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('quiet_hours')->nullable();
        });

        Schema::create('deferred_notifications', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 32);
            $table->json('payload');
            $table->timestamp('deliver_after');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['delivered_at', 'deliver_after']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deferred_notifications');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('quiet_hours');
        });
    }
};
