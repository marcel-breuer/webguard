<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table): void {
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignUlid('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('monitorings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('incident_repeat_interval_minutes')->nullable();
        });

        Schema::create('incident_repeat_alerts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('incident_id')->constrained('incidents')->cascadeOnDelete();
            $table->foreignUlid('monitoring_notification_id')->nullable()->constrained('monitoring_notifications')->nullOnDelete();
            $table->unsignedTinyInteger('attempt');
            $table->timestamp('scheduled_for');
            $table->timestamps();
            $table->unique(['incident_id', 'attempt'], 'incident_repeat_alerts_incident_attempt_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_repeat_alerts');

        Schema::table('monitorings', function (Blueprint $table): void {
            $table->dropColumn('incident_repeat_interval_minutes');
        });

        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('acknowledged_by');
            $table->dropColumn('acknowledged_at');
        });
    }
};
