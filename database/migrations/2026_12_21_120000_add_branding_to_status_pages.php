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
            $table->string('logo_url')->nullable();
            $table->string('accent_color', 7)->nullable();
            $table->text('footer_text')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('status_pages', function (Blueprint $table): void {
            $table->dropColumn(['logo_url', 'accent_color', 'footer_text']);
        });
    }
};
