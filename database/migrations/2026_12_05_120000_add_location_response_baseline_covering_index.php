<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('monitoring_response_results', function (Blueprint $table): void {
            $table->index(
                ['monitoring_id', 'location_code', 'created_at', 'status', 'response_time'],
                'monitoring_response_baseline_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('monitoring_response_results', function (Blueprint $table): void {
            $table->dropIndex('monitoring_response_baseline_idx');
        });
    }
};
