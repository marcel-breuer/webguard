<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GenerateApiReferenceCommandTest extends TestCase
{
    public function test_it_generates_the_reference_without_using_application_records(): void
    {
        $marker = 'application-database-only-reference-record';
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => $marker,
            'slug' => 'reference-database-isolation',
            'description' => $marker,
            'is_public' => true,
        ]);
        $applicationDatabase = config('database.default');
        $temporaryDirectory = storage_path('framework/cache/webguard-scribe-' . Str::uuid());
        $relativeOutputPath = Str::after($temporaryDirectory, base_path() . '/') . '/public/docs';
        $previousPublicPath = $this->app->publicPath();
        $previousStoragePath = $this->app->storagePath();
        $previousViewPaths = config('view.paths');
        $previousLocalStorageRoot = config('filesystems.disks.local.root');

        try {
            $this->app->usePublicPath($temporaryDirectory . '/public');
            $this->app->useStoragePath($temporaryDirectory . '/storage');
            config([
                'view.paths' => [$temporaryDirectory . '/resources/views'],
                'filesystems.disks.local.root' => $temporaryDirectory . '/storage/app/private',
            ]);
            Storage::forgetDisk('local');

            $this->artisan('webguard:generate-api-reference', [
                '--scribe-dir' => $temporaryDirectory . '/.scribe',
                '--output-path' => $relativeOutputPath,
            ])->assertExitCode(0);

            $response = $this->get('/api/reference')->assertOk();

            $this->assertStringNotContainsString($marker, $response->getContent());
            $this->assertDatabaseHas('status_pages', ['id' => $statusPage->id, 'name' => $marker]);
            $this->assertSame($applicationDatabase, config('database.default'));
        } finally {
            $this->app->usePublicPath($previousPublicPath);
            $this->app->useStoragePath($previousStoragePath);
            config([
                'view.paths' => $previousViewPaths,
                'filesystems.disks.local.root' => $previousLocalStorageRoot,
            ]);
            Storage::forgetDisk('local');
            File::deleteDirectory($temporaryDirectory);
        }
    }

    public function test_it_returns_failure_when_scribe_generation_fails(): void
    {
        $previousTheme = config('scribe.theme');
        $temporaryDirectory = sys_get_temp_dir() . '/webguard-scribe-failure-' . Str::uuid();

        try {
            config(['scribe.theme' => 'invalid-theme']);

            $this->artisan('webguard:generate-api-reference', [
                '--scribe-dir' => $temporaryDirectory . '/.scribe',
                '--output-path' => $temporaryDirectory . '/public/docs',
            ])->assertExitCode(1);
        } finally {
            config(['scribe.theme' => $previousTheme]);
            File::deleteDirectory($temporaryDirectory);
        }
    }
}
