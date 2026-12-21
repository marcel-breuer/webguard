<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monitoring_tags', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUlid('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 64);
            $table->string('color', 7)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'name']);
            $table->unique(['team_id', 'name']);
            $table->index(['user_id', 'team_id']);
        });

        Schema::create('monitoring_tag_monitoring', function (Blueprint $table): void {
            $table->foreignUlid('monitoring_tag_id')->constrained('monitoring_tags')->cascadeOnDelete();
            $table->foreignUlid('monitoring_id')->constrained('monitorings')->cascadeOnDelete();
            $table->primary(['monitoring_tag_id', 'monitoring_id']);
            $table->index(['monitoring_id', 'monitoring_tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_tag_monitoring');
        Schema::dropIfExists('monitoring_tags');
    }
};
