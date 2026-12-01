<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('monitorings', function (Blueprint $table): void {
            $table->string('config_key', 64)->nullable();
            $table->index(['user_id', 'team_id', 'config_key'], 'monitorings_user_config_key_idx');
        });

        Schema::table('monitoring_groups', function (Blueprint $table): void {
            $table->string('config_key', 64)->nullable();
            $table->index(['user_id', 'config_key'], 'monitoring_groups_user_config_key_idx');
        });
    }

    public function down(): void
    {
        Schema::table('monitorings', function (Blueprint $table): void {
            $table->dropIndex('monitorings_user_config_key_idx');
            $table->dropColumn('config_key');
        });

        Schema::table('monitoring_groups', function (Blueprint $table): void {
            $table->dropIndex('monitoring_groups_user_config_key_idx');
            $table->dropColumn('config_key');
        });
    }
};
