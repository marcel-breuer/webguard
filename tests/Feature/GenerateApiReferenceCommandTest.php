<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Tests\TestCase;

class GenerateApiReferenceCommandTest extends TestCase
{
    private string $temporaryDirectory;

    private string $previousWorkingDirectory;

    /**
     * Redirect every output location, so a developer's generated reference is neither used nor overwritten.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->previousWorkingDirectory = (string) getcwd();
        $this->temporaryDirectory = sys_get_temp_dir() . '/webguard-api-reference-' . Str::uuid();
        $viewDirectory = $this->temporaryDirectory . '/views';
        File::ensureDirectoryExists($viewDirectory);

        // Scribe stores its intermediate files relative to the working directory.
        chdir($this->temporaryDirectory);
        $this->app->usePublicPath($this->temporaryDirectory . '/public');
        config(['view.paths' => [$viewDirectory]]);
        View::getFinder()->setPaths([$viewDirectory]);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        chdir($this->previousWorkingDirectory);
        File::deleteDirectory($this->temporaryDirectory);

        parent::tearDown();
    }

    public function test_it_generates_the_reference_without_using_application_records(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $statusPage = StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Private customer page',
            'slug' => 'reference-database-isolation',
            'is_public' => true,
        ]);
        $applicationDatabase = config('database.default');

        $this->artisan('webguard:generate-api-reference')->assertExitCode(0);

        $this->get('/api/reference')
            ->assertOk()
            ->assertSee('api/public/status-pages')
            ->assertDontSee($statusPage->id)
            ->assertDontSee($statusPage->name);
        $this->assertDatabaseHas('status_pages', ['id' => $statusPage->id]);
        $this->assertSame($applicationDatabase, config('database.default'));
    }

    public function test_it_returns_failure_when_scribe_generation_fails(): void
    {
        config(['scribe.theme' => 'invalid-theme']);

        $this->artisan('webguard:generate-api-reference')->assertExitCode(1);
    }
}
