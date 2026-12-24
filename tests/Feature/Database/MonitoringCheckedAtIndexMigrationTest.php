<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\MonitoringResponse;
use App\Models\MonitoringResponseArchived;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MonitoringCheckedAtIndexMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_checked_at_is_indexed_for_history_and_location_lookups(): void
    {
        foreach ([
            'monitoring_response_results' => 'idx_monitoring_response_results_monitoring_checked_id',
            'monitoring_response_archived' => 'idx_monitoring_response_archived_monitoring_checked_id',
        ] as $table => $indexName) {
            $this->assertTrue(Schema::hasColumn($table, 'checked_at'));
            $index = collect(Schema::getIndexes($table))->firstWhere('name', $indexName);

            $this->assertNotNull($index);
            $this->assertSame(['monitoring_id', 'checked_at', 'id'], $index['columns']);
        }

        $locationIndex = collect(Schema::getIndexes('monitoring_response_results'))
            ->firstWhere('name', 'idx_monitoring_response_results_location_checked_id');

        $this->assertNotNull($locationIndex);
        $this->assertSame(['monitoring_id', 'location_code', 'checked_at', 'id'], $locationIndex['columns']);
    }

    public function test_checked_at_is_hidden_from_response_model_serialization(): void
    {
        $response = new MonitoringResponse;
        $response->setRawAttributes(['id' => '01J00000000000000000000000', 'checked_at' => '2026-12-23 12:00:00']);
        $archivedResponse = new MonitoringResponseArchived;
        $archivedResponse->setRawAttributes(['id' => '01J00000000000000000000001', 'checked_at' => '2026-12-23 12:00:00']);

        $this->assertArrayNotHasKey('checked_at', $response->toArray());
        $this->assertArrayNotHasKey('checked_at', $archivedResponse->toArray());
    }

    public function test_migration_finishes_live_table_indexes_after_partial_application(): void
    {
        Schema::table('monitoring_response_results', function (Blueprint $table): void {
            $table->dropIndex('idx_monitoring_response_results_monitoring_checked_id');
            $table->dropIndex('idx_monitoring_response_results_location_checked_id');
            $table->dropColumn('checked_at');
        });

        $migration = require database_path('migrations/2026_12_23_110000_add_checked_at_indexes_to_monitoring_response_tables.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('monitoring_response_results', 'checked_at'));
        $this->assertNotNull(collect(Schema::getIndexes('monitoring_response_results'))
            ->firstWhere('name', 'idx_monitoring_response_results_monitoring_checked_id'));
        $this->assertNotNull(collect(Schema::getIndexes('monitoring_response_results'))
            ->firstWhere('name', 'idx_monitoring_response_results_location_checked_id'));
    }
}
