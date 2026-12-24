<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnsureArchivedObservedAtMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_the_archived_observation_column_when_the_original_migration_was_already_applied(): void
    {
        $migration = '2026_12_23_100000_ensure_observed_at_on_monitoring_response_archived';
        Schema::table('monitoring_response_archived', function (Blueprint $table): void {
            $table->dropIndex('idx_monitoring_response_archived_monitoring_checked_id');
            $table->dropColumn('checked_at');
            $table->dropIndex('monitoring_response_archived_observed_at_index');
            $table->dropColumn('observed_at');
        });
        DB::table('migrations')->where('migration', $migration)->delete();

        $exitCode = Artisan::call('migrate', [
            '--path' => database_path("migrations/{$migration}.php"),
            '--realpath' => true,
            '--force' => true,
        ]);

        $this->assertSame(0, $exitCode, Artisan::output());
        $this->assertTrue(Schema::hasColumn('monitoring_response_archived', 'observed_at'));
    }
}
