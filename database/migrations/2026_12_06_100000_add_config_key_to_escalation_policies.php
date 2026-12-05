<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('escalation_policies', function (Blueprint $table): void {
            $table->string('config_key', 64)->nullable();
            $table->unique(['team_id', 'config_key']);
        });
    }

    public function down(): void
    {
        Schema::table('escalation_policies', function (Blueprint $table): void {
            $table->dropUnique(['team_id', 'config_key']);
            $table->dropColumn('config_key');
        });
    }
};
