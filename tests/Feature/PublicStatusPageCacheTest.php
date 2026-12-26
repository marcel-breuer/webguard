<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\Monitoring;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\PublicStatusPayloadService;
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

    public function test_repeated_feed_requests_reuse_the_status_page_payload(): void
    {
        $page = $this->page();
        $service = \Mockery::mock(PublicStatusPayloadService::class);
        $service->shouldReceive('payload')->once()->with($page->id)->andReturn([
            'kind' => 'status_page',
            'name' => 'Acme',
            'incidents' => [],
        ]);
        $this->app->instance(PublicStatusPayloadService::class, $service);
        $url = route('public.status-pages.feed', [$page->id, 'rss']);

        $this->get($url)->assertOk();
        $this->get($url)->assertOk();
    }

    public function test_page_and_feed_requests_share_the_same_payload_computation(): void
    {
        $page = $this->page();
        $service = \Mockery::mock(PublicStatusPayloadService::class);
        $service->shouldReceive('payload')->once()->with($page->id)->andReturn([
            'kind' => 'status_page',
            'name' => 'Acme',
            'incidents' => [],
        ]);
        $this->app->instance(PublicStatusPayloadService::class, $service);

        $this->getJson(route('public.status.show', $page->id))->assertOk();
        $this->get(route('public.status-pages.feed', [$page->id, 'atom']))->assertOk();
    }

    public function test_signed_in_feed_requests_bypass_the_public_payload_cache(): void
    {
        $page = $this->page();
        $service = \Mockery::mock(PublicStatusPayloadService::class);
        $service->shouldReceive('payload')->twice()->with($page->id)->andReturn([
            'kind' => 'status_page',
            'name' => 'Acme',
            'incidents' => [],
        ]);
        $this->app->instance(PublicStatusPayloadService::class, $service);

        $this->actingAs($this->owner());
        $url = route('public.status-pages.feed', [$page->id, 'rss']);
        $this->get($url)->assertOk();
        $this->get($url)->assertOk();
    }

    public function test_feed_returns_404_after_unpublishing_without_using_the_cached_payload(): void
    {
        $page = $this->page();
        $url = route('public.status-pages.feed', [$page->id, 'rss']);
        $this->get($url)->assertOk();

        StatusPage::query()->whereKey($page->id)->toBase()->update(['is_public' => false]);

        $this->get($url)->assertNotFound();
    }

    public function test_a_monitoring_identifier_does_not_build_a_feed_payload(): void
    {
        $monitoring = Monitoring::factory()->for($this->owner())->create();
        $service = \Mockery::mock(PublicStatusPayloadService::class);
        $service->shouldNotReceive('payload');
        $this->app->instance(PublicStatusPayloadService::class, $service);

        $this->get(route('public.status-pages.feed', [$monitoring->id, 'rss']))->assertNotFound();
    }

    public function test_feed_and_page_share_the_guest_rate_limit_counter(): void
    {
        $page = $this->page();
        $feedUrl = route('public.status-pages.feed', [$page->id, 'rss']);
        $pageUrl = route('public.status.show', $page->id);

        for ($request = 0; $request < 60; $request++) {
            ($request % 2 === 0 ? $this->get($feedUrl) : $this->getJson($pageUrl))->assertOk();
        }

        $this->get($feedUrl)->assertTooManyRequests();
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
        $user = $this->owner();

        return StatusPage::query()->create(array_merge(['user_id' => $user->id, 'name' => 'Acme', 'is_public' => true], $attributes));
    }

    private function owner(): User
    {
        return User::factory()->create(['package_id' => Package::factory()->create()->id]);
    }
}
