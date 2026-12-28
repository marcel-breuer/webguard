<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('mail_locale', 10)->nullable()->after('format_locale');
        });

        Schema::table('status_page_subscriptions', function (Blueprint $table): void {
            $table->string('locale', 10)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('mail_locale');
        });

        Schema::table('status_page_subscriptions', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};
