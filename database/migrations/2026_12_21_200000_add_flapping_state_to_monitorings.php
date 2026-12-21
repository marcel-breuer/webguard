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
            $table->boolean('is_flapping')->default(false);
            $table->timestamp('flapping_stable_since')->nullable();
            $table->string('flapping_stable_status', 8)->nullable();
            $table->index(['is_flapping', 'flapping_stable_since'], 'monitorings_flapping_stability_index');
        });
    }

    public function down(): void
    {
        Schema::table('monitorings', function (Blueprint $table): void {
            $table->dropIndex('monitorings_flapping_stability_index');
            $table->dropColumn(['is_flapping', 'flapping_stable_since', 'flapping_stable_status']);
        });
    }
};
