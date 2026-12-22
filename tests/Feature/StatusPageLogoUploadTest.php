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

    /** @return array<string, array{0: UploadedFile}> */
    public static function invalidLogos(): array
    {
        return [
            'svg' => [UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'php disguised as png' => [UploadedFile::fake()->createWithContent('logo.png', '<?php echo "x";')],
            'too many bytes' => [UploadedFile::fake()->create('logo.png', 600, 'image/png')],
            'too many pixels' => [UploadedFile::fake()->image('logo.png', 1025, 10)],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidLogos')]
    public function test_invalid_logos_are_rejected_and_nothing_is_stored(UploadedFile $file): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);

        $this->actingAs($user)->postJson(route('app.status-pages.logo.store', $page), ['logo' => $file, 'logo_alt' => 'Mark'])
            ->assertUnprocessable()->assertJsonValidationErrors('logo');

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull($page->fresh()->logo_path);
    }

    public function test_logo_requires_alt_text_and_transparency_is_preserved(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);

        $this->actingAs($user)->postJson(route('app.status-pages.logo.store', $page), ['logo' => UploadedFile::fake()->image('logo.png', 10, 10)])
            ->assertUnprocessable()->assertJsonValidationErrors('logo_alt');

        $source = imagecreatetruecolor(4, 4);
        imagealphablending($source, false);
        imagesavealpha($source, true);
        imagefill($source, 0, 0, imagecolorallocatealpha($source, 255, 0, 0, 127));
        $path = tempnam(sys_get_temp_dir(), 'logo');
        imagepng($source, $path);
        $this->actingAs($user)->postJson(route('app.status-pages.logo.store', $page), ['logo' => new UploadedFile($path, 'logo.png', 'image/png', null, true), 'logo_alt' => 'Mark'])->assertOk();

        $stored = imagecreatefromstring((string) Storage::disk('local')->get((string) $page->fresh()->logo_path));
        $this->assertSame(127, (imagecolorat($stored, 0, 0) >> 24) & 0x7F);
    }

    public function test_logo_answers_not_modified_for_a_matching_etag(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $this->actingAs($user)->post(route('app.status-pages.logo.store', $page), ['logo' => UploadedFile::fake()->image('logo.png', 10, 10), 'logo_alt' => 'Mark'])->assertOk();

        $etag = (string) $this->get(route('public-status-pages.logo', $page))->headers->get('ETag');
        $this->get(route('public-status-pages.logo', $page), ['If-None-Match' => $etag])->assertStatus(304);
    }
}
