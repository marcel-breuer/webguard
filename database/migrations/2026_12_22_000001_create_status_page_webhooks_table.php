<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_page_webhooks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('status_page_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->text('secret');
            $table->json('events');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('last_delivered_at')->nullable();
            $table->unsignedSmallInteger('last_status_code')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_page_webhooks');
    }
};
