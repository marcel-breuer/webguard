<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Description('Generate the public API reference using an isolated SQLite database')]
#[Signature('webguard:generate-api-reference')]
final class GenerateApiReferenceCommand extends Command
{
    private const string CONNECTION = 'scribe_generation';

    public function handle(): int
    {
        $previousConnection = config('database.default');
        $previousCacheStore = config('cache.default');
        $previousTransactedConnections = config('scribe.database_connections_to_transact');
        $previousCacheDriver = Cache::getDefaultDriver();

        config([
            'database.connections.' . self::CONNECTION => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => self::CONNECTION,
            'cache.default' => 'array',
            'scribe.database_connections_to_transact' => [self::CONNECTION],
        ]);
        DB::purge(self::CONNECTION);
        DB::setDefaultConnection(self::CONNECTION);
        Cache::setDefaultDriver('array');

        try {
            if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== self::SUCCESS) {
                $this->error('Could not prepare the isolated database for /api/reference.');
                $this->line(Artisan::output());

                return self::FAILURE;
            }

            if (Artisan::call('scribe:generate', ['--force' => true]) !== self::SUCCESS) {
                $this->error('Could not generate /api/reference.');
                $this->line(Artisan::output());

                return self::FAILURE;
            }

            $this->info('Generated /api/reference.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Could not generate /api/reference: ' . $exception->getMessage());

            return self::FAILURE;
        } finally {
            DB::purge(self::CONNECTION);
            DB::setDefaultConnection($previousConnection);
            config([
                'database.default' => $previousConnection,
                'cache.default' => $previousCacheStore,
                'scribe.database_connections_to_transact' => $previousTransactedConnections,
            ]);
            Cache::setDefaultDriver($previousCacheDriver);
        }
    }
}
