<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('monitoring_response_archived', 'observed_at')) {
            return;
        }

        Schema::table('monitoring_response_archived', function (Blueprint $table): void {
            // No index: building it on a large archive outlasts the container healthcheck during deploy.
            $table->timestamp('observed_at')->nullable();
        });
    }

    public function down(): void {}
};
