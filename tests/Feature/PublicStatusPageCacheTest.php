<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use App\Support\PublicStatusCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicStatusPageCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
    }

    public function test_the_payload_is_shared_and_lags_by_a_bounded_time(): void
    {
        $page = $this->page();
        $url = route('public.status.show', $page->id);
        $first = $this->getJson($url)->assertOk();

        // A raw update leaves updated_at, and so the cache key, as it was. Component and check changes do too.
        StatusPage::query()->whereKey($page->id)->toBase()->update(['name' => 'Changed underneath']);

        $cached = $this->getJson($url)->assertOk();
        self::assertSame($first->getContent(), $cached->getContent());
        self::assertSame($first->headers->get('Content-Type'), $cached->headers->get('Content-Type'));
        self::assertSame($first->headers->get('Cache-Control'), $cached->headers->get('Cache-Control'));

        $this->travel(PublicStatusCache::STALE_SECONDS + 1)->seconds();

        $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'Changed underneath');
    }

    public function test_editing_the_page_applies_at_once(): void
    {
        $page = $this->page();
        $url = route('public.status.show', $page->id);
        $this->getJson($url)->assertOk();

        $this->travel(1)->seconds();
        $page->update(['name' => 'Renamed']);

        $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'Renamed');
    }

    public function test_publishing_and_dismissing_an_announcement_applies_at_once(): void
    {
        $page = $this->page();
        $url = route('public.status.show', $page->id);
        $this->getJson($url)->assertOk();

        $announcement = $page->announcements()->create(['title' => 'Outage', 'message' => 'Investigating']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.announcement.title', 'Outage');

        $announcement->update(['dismissed_at' => now()]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.announcement', null);
    }

    public function test_unpublishing_applies_at_once_to_every_cached_route(): void
    {
        $page = $this->page();
        $urls = [route('public.status.show', $page->id), route('public.status-pages.uptime-calendar', $page)];
        foreach ($urls as $url) {
            $this->getJson($url)->assertOk();
        }

        // A raw update leaves updated_at, and so the cache key, as it was.
        StatusPage::query()->whereKey($page->id)->toBase()->update(['is_public' => false]);

        foreach ($urls as $url) {
            $this->getJson($url)->assertNotFound();
        }
    }

    public function test_one_host_never_receives_urls_built_for_another(): void
    {
        $page = $this->page(['logo_path' => 'status-page-logos/logo.png']);
        $path = route('public.status.show', $page->id, false);

        $this->getJson('http://evil.test' . $path)->assertOk();

        self::assertStringStartsWith('http://localhost', (string) $this->getJson('http://localhost' . $path)->json('data.logo_url'));
    }

    /** @param  array<string, mixed>  $attributes */
    private function page(array $attributes = []): StatusPage
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);

        return StatusPage::query()->create(array_merge(['user_id' => $user->id, 'name' => 'Acme', 'is_public' => true], $attributes));
    }
}
