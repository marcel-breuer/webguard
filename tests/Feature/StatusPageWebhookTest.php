<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\StatusPage;
use App\Models\StatusPageWebhook;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusPageWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_returns_secret_once_and_list_only_exposes_url_host(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $created = $this->actingAs($user)->postJson(route('app.status-pages.webhooks.store', $page), ['url' => 'https://hooks.example.com/a-private-path', 'events' => ['incident.created']])
            ->assertCreated()->assertJsonPath('data.url_host', 'hooks.example.com');
        $secret = $created->json('data.secret');
        self::assertIsString($secret);
        self::assertGreaterThanOrEqual(40, strlen($secret));
        $list = $this->getJson(route('app.status-pages.webhooks.index', $page))->assertOk()->assertJsonMissing(['secret' => $secret]);
        self::assertStringNotContainsString('/a-private-path', (string) $list->getContent());
    }

    public function test_private_urls_are_rejected_and_webhook_cap_is_enforced(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $this->actingAs($user)->postJson(route('app.status-pages.webhooks.store', $page), ['url' => 'http://example.com/hook', 'events' => ['incident.created']])->assertUnprocessable();
        $this->postJson(route('app.status-pages.webhooks.store', $page), ['url' => 'https://127.0.0.1/hook', 'events' => ['incident.created']])->assertUnprocessable();
        foreach (range(1, 5) as $_) {
            StatusPageWebhook::query()->create(['status_page_id' => $page->id, 'url' => 'https://example.com/hook', 'secret' => str_repeat('s', 64), 'events' => ['incident.created']]);
        }
        $this->postJson(route('app.status-pages.webhooks.store', $page), ['url' => 'https://example.com/hook', 'events' => ['incident.created']])->assertUnprocessable();
    }

    public function test_reenabling_resets_failure_state(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $hook = StatusPageWebhook::query()->create(['status_page_id' => $page->id, 'url' => 'https://example.com/hook', 'secret' => str_repeat('s', 64), 'events' => ['incident.created'], 'enabled' => false, 'consecutive_failures' => 10, 'disabled_at' => now()]);
        $this->actingAs($user)->patchJson(route('app.status-pages.webhooks.update', [$page, $hook]), ['enabled' => true])->assertOk();
        self::assertSame(0, $hook->fresh()->consecutive_failures);
        self::assertNull($hook->fresh()->disabled_at);
    }
}
