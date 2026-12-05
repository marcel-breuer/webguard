<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('escalation_policies', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('repeat_count')->default(0);
            $table->timestamps();
            $table->index(['team_id', 'name']);
        });

        Schema::create('escalation_policy_steps', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('escalation_policy_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedSmallInteger('delay_minutes');
            $table->enum('target_type', ['on_call', 'user', 'team_admins', 'team_channel']);
            $table->foreignUlid('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('target_schedule_id')->nullable()->constrained('on_call_schedules')->nullOnDelete();
            $table->string('channel', 32)->nullable();
            $table->timestamps();
            $table->unique(['escalation_policy_id', 'position'], 'escalation_steps_policy_position_unique');
        });

        Schema::table('teams', function (Blueprint $table): void {
            $table->foreignUlid('default_escalation_policy_id')->nullable()->constrained('escalation_policies')->nullOnDelete();
        });

        Schema::table('monitorings', function (Blueprint $table): void {
            $table->foreignUlid('escalation_policy_id')->nullable()->constrained('escalation_policies')->nullOnDelete();
        });

        Schema::table('monitoring_groups', function (Blueprint $table): void {
            $table->foreignUlid('escalation_policy_id')->nullable()->constrained('escalation_policies')->nullOnDelete();
        });

        Schema::table('incidents', function (Blueprint $table): void {
            $table->ulid('escalation_policy_id')->nullable()->index();
            $table->unsignedSmallInteger('escalation_step')->default(0);
            $table->unsignedSmallInteger('escalation_iteration')->default(0);
            $table->timestamp('next_escalation_at')->nullable()->index();
            $table->timestamp('escalation_stopped_at')->nullable();
        });

        Schema::create('incident_escalations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('escalation_policy_step_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('monitoring_notification_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('repeat_iteration')->default(0);
            $table->timestamp('scheduled_for');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();
            $table->unique(['incident_id', 'escalation_policy_step_id', 'repeat_iteration'], 'incident_escalations_step_iteration_unique');
            $table->index(['dispatched_at', 'scheduled_for'], 'incident_escalations_dispatch_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_escalations');
        Schema::table('incidents', function (Blueprint $table): void {
            $table->dropColumn(['escalation_policy_id', 'escalation_step', 'escalation_iteration', 'next_escalation_at', 'escalation_stopped_at']);
        });
        Schema::table('monitorings', fn (Blueprint $table) => $table->dropConstrainedForeignId('escalation_policy_id'));
        Schema::table('monitoring_groups', fn (Blueprint $table) => $table->dropConstrainedForeignId('escalation_policy_id'));
        Schema::table('teams', fn (Blueprint $table) => $table->dropConstrainedForeignId('default_escalation_policy_id'));
        Schema::dropIfExists('escalation_policy_steps');
        Schema::dropIfExists('escalation_policies');
    }
};
