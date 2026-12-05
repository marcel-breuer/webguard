<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::create('on_call_schedules', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('team_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('timezone', 64)->default('UTC');
            $table->boolean('needs_review')->default(false);
            $table->timestamps();
            $table->index(['team_id', 'name']);
        });

        Schema::create('on_call_layers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('on_call_schedule_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('position');
            $table->enum('rotation_type', ['daily', 'weekly', 'custom']);
            $table->unsignedSmallInteger('rotation_days')->nullable();
            $table->time('handoff_time');
            $table->date('start_date');
            $table->json('weekdays')->nullable();
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['on_call_schedule_id', 'position'], 'on_call_layers_schedule_position_unique');
        });

        Schema::create('on_call_layer_participants', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('on_call_layer_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['on_call_layer_id', 'user_id'], 'on_call_layer_participants_user_unique');
            $table->unique(['on_call_layer_id', 'position'], 'on_call_layer_participants_position_unique');
        });

        Schema::create('on_call_overrides', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('on_call_schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();
            $table->index(['on_call_schedule_id', 'starts_at', 'ends_at'], 'on_call_overrides_schedule_range_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('on_call_overrides');
        Schema::dropIfExists('on_call_layer_participants');
        Schema::dropIfExists('on_call_layers');
        Schema::dropIfExists('on_call_schedules');
    }
};
