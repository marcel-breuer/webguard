<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('status_pages', function (Blueprint $table): void {
            $table->string('logo_path')->nullable();
            $table->string('logo_alt', 160)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('status_pages', function (Blueprint $table): void {
            $table->dropColumn(['logo_path', 'logo_alt']);
        });
    }
};
