<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StatusPageLogoUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_replace_delete_and_serve_a_logo(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $response = $this->actingAs($user)->post(route('app.status-pages.logo.store', $page), [
            'logo' => UploadedFile::fake()->image('logo.png', 10, 10), 'logo_alt' => 'Company mark',
        ])->assertOk()->assertJsonPath('data.logo_alt', 'Company mark');
        $page->refresh();
        Storage::disk('local')->assertExists($page->logo_path);
        $this->get(route('public-status-pages.logo', $page))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('ETag');
        self::assertSame('max-age=3600, public', $this->get(route('public-status-pages.logo', $page))->headers->get('Cache-Control'));
        $oldPath = $page->logo_path;
        $this->actingAs($user)->post(route('app.status-pages.logo.store', $page), [
            'logo' => UploadedFile::fake()->image('logo.jpg', 10, 10, 'jpeg'), 'logo_alt' => 'New mark',
        ])->assertOk();
        Storage::disk('local')->assertMissing($oldPath);
        $newPath = $page->fresh()->logo_path;
        $this->actingAs($user)->delete(route('app.status-pages.logo.destroy', $page))->assertNoContent();
        Storage::disk('local')->assertMissing($newPath);
    }

    public function test_logo_serving_requires_a_public_page_and_a_logo(): void
    {
        Storage::fake('local');
        $package = Package::factory()->create();
        $page = StatusPage::query()->create(['user_id' => User::factory()->create(['package_id' => $package->id])->id, 'name' => 'Private', 'is_public' => false]);
        $this->get(route('public-status-pages.logo', $page))->assertNotFound();
        $page->forceFill(['is_public' => true])->save();
        $this->get(route('public-status-pages.logo', $page))->assertNotFound();
    }

    public function test_non_owner_and_demo_user_cannot_upload_logo(): void
    {
        $owner = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $other = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $owner->id, 'name' => 'Public', 'is_public' => true]);
        $this->actingAs($other)->post(route('app.status-pages.logo.store', $page), [
            'logo' => UploadedFile::fake()->image('logo.png'), 'logo_alt' => 'Mark',
        ])->assertNotFound();
        $demo = User::factory()->create(['role' => 'demo', 'package_id' => Package::factory()->create()->id]);
        $this->actingAs($demo)->post(route('app.status-pages.logo.store', $page), [
            'logo' => UploadedFile::fake()->image('logo.png'), 'logo_alt' => 'Mark',
        ])->assertForbidden();
    }
}
