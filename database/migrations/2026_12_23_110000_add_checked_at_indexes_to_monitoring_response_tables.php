<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'monitoring_response_results' => 'idx_monitoring_response_results_monitoring_checked_id',
        'monitoring_response_archived' => 'idx_monitoring_response_archived_monitoring_checked_id',
    ];

    private const LOCATION_INDEX = 'idx_monitoring_response_results_location_checked_id';

    public function up(): void
    {
        foreach (self::TABLES as $tableName => $indexName) {
            if (! Schema::hasColumn($tableName, 'checked_at')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->timestamp('checked_at')->virtualAs('COALESCE(observed_at, created_at)');
                });
            }

            if (! $this->hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->index(['monitoring_id', 'checked_at', 'id'], $indexName);
                });
            }
        }

        if (! $this->hasIndex('monitoring_response_results', self::LOCATION_INDEX)) {
            Schema::table('monitoring_response_results', function (Blueprint $table): void {
                $table->index(['monitoring_id', 'location_code', 'checked_at', 'id'], self::LOCATION_INDEX);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName => $indexName) {
            if ($this->hasIndex($tableName, $indexName)) {
                Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                    $table->dropIndex($indexName);
                });
            }
        }

        if ($this->hasIndex('monitoring_response_results', self::LOCATION_INDEX)) {
            Schema::table('monitoring_response_results', function (Blueprint $table): void {
                $table->dropIndex(self::LOCATION_INDEX);
            });
        }

        foreach (array_keys(self::TABLES) as $tableName) {
            if (Schema::hasColumn($tableName, 'checked_at')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('checked_at');
                });
            }
        }
    }

    private function hasIndex(string $tableName, string $indexName): bool
    {
        foreach (Schema::getIndexes($tableName) as $index) {
            if ($index['name'] === $indexName) {
                return true;
            }
        }

        return false;
    }
};
