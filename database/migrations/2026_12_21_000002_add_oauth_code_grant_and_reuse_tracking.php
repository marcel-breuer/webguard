<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_authorization_codes', function (Blueprint $table): void {
            $table->string('grant_id', 26)->nullable();
        });
        Schema::table('oauth_grants', function (Blueprint $table): void {
            $table->string('previous_refresh_token_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('oauth_grants', function (Blueprint $table): void {
            $table->dropColumn('previous_refresh_token_hash');
        });
        Schema::table('oauth_authorization_codes', function (Blueprint $table): void {
            $table->dropColumn('grant_id');
        });
    }
};
