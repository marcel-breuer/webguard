<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_clients', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $table->json('redirect_uris');
            $table->string('client_secret_hash')->nullable();
            $table->timestamp('registered_at');
            $table->timestamp('last_used_at')->nullable();
        });
        Schema::create('oauth_authorization_codes', function (Blueprint $table): void {
            $table->string('code_hash', 64)->primary();
            $table->foreignUlid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->text('redirect_uri');
            $table->string('code_challenge', 128);
            $table->json('scopes');
            $table->text('resource');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
        });
        Schema::create('oauth_grants', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->json('scopes');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('refresh_token_hash', 64)->nullable()->index();
            $table->timestamp('refresh_expires_at')->nullable();
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oauth_grants');
        Schema::dropIfExists('oauth_authorization_codes');
        Schema::dropIfExists('oauth_clients');
    }
};
