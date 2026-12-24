<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring_response_results', function (Blueprint $table): void {
            $table->timestamp('observed_at')->nullable();
        });
        Schema::table('monitoring_response_archived', function (Blueprint $table): void {
            $table->timestamp('observed_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('monitoring_response_results', function (Blueprint $table): void {
            $table->dropColumn('observed_at');
        });
        Schema::table('monitoring_response_archived', function (Blueprint $table): void {
            $table->dropColumn('observed_at');
        });
    }
};
