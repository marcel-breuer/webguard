<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Package;
use App\Models\StatusPage;
use App\Models\StatusPageWebhook;
use App\Models\User;
use App\Jobs\DeliverStatusPageWebhook;
use App\Jobs\SendStatusPageIncidentUpdateNotifications;
use App\Models\Incident;
use App\Models\IncidentUpdate;
use App\Models\Monitoring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatusPageWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_returns_secret_once_and_list_only_exposes_url_host(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $created = $this->actingAs($user)->postJson(route('app.status-pages.webhooks.store', $page), ['url' => 'https://8.8.8.8/a-private-path', 'events' => ['incident.created']])
            ->assertCreated()->assertJsonPath('data.url_host', '8.8.8.8');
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
            StatusPageWebhook::query()->create(['status_page_id' => $page->id, 'url' => 'https://8.8.8.8/hook', 'secret' => str_repeat('s', 64), 'events' => ['incident.created']]);
        }
        $this->postJson(route('app.status-pages.webhooks.store', $page), ['url' => 'https://8.8.8.8/hook', 'events' => ['incident.created']])->assertUnprocessable();
    }

    public function test_reenabling_resets_failure_state(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true]);
        $hook = StatusPageWebhook::query()->create(['status_page_id' => $page->id, 'url' => 'https://8.8.8.8/hook', 'secret' => str_repeat('s', 64), 'events' => ['incident.created'], 'enabled' => false, 'consecutive_failures' => 10, 'disabled_at' => now()]);
        $this->actingAs($user)->patchJson(route('app.status-pages.webhooks.update', [$page, $hook]), ['enabled' => true])->assertOk();
        self::assertSame(0, $hook->fresh()->consecutive_failures);
        self::assertNull($hook->fresh()->disabled_at);
    }

    private function hook(StatusPage $page, array $attributes = []): StatusPageWebhook
    {
        return StatusPageWebhook::query()->create($attributes + ['status_page_id' => $page->id, 'url' => 'https://8.8.8.8/hook', 'secret' => str_repeat('s', 64), 'events' => ['incident.created']]);
    }

    private function publicPage(User $user): StatusPage
    {
        return StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Public', 'is_public' => true, 'auto_publish_incident_updates' => true]);
    }

    public function test_delivery_is_signed_with_a_verifiable_signature_and_keeps_its_delivery_id(): void
    {
        Http::fake(['*' => Http::response('', 204)]);
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $hook = $this->hook($this->publicPage($user));

        $job = new DeliverStatusPageWebhook($hook->id, 'incident.created', ['status' => 'major_outage']);
        $job->handle(resolve(\App\Services\PublicStatusPayloadService::class));
        $job->handle(resolve(\App\Services\PublicStatusPayloadService::class));

        $requests = Http::recorded();
        self::assertCount(2, $requests);
        [$request] = $requests[0];
        $timestamp = $request->header('X-WebGuard-Timestamp')[0];
        self::assertSame('sha256='.hash_hmac('sha256', $timestamp.'.'.$request->body(), str_repeat('s', 64)), $request->header('X-WebGuard-Signature')[0]);
        self::assertSame('incident.created', $request->header('X-WebGuard-Event')[0]);
        self::assertSame($request->header('X-WebGuard-Delivery')[0], $requests[1][0]->header('X-WebGuard-Delivery')[0]);
        self::assertSame($request->header('X-WebGuard-Delivery')[0], json_decode($request->body(), true)['id']);
        self::assertNotNull($hook->fresh()->last_delivered_at);
        self::assertSame(204, $hook->fresh()->last_status_code);
    }

    public function test_repeated_final_failures_disable_the_webhook_without_leaking_the_url(): void
    {
        Http::fake(['*' => Http::response('nope', 500)]);
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $hook = $this->hook($this->publicPage($user), ['consecutive_failures' => 9]);

        $job = new DeliverStatusPageWebhook($hook->id, 'incident.created', []);
        $job->tries = 1;
        $job->withFakeQueueInteractions();

        try {
            $job->handle(resolve(\App\Services\PublicStatusPayloadService::class));
            self::fail('Expected the delivery to fail.');
        } catch (\RuntimeException $exception) {
            self::assertStringNotContainsString('8.8.8.8', $exception->getMessage());
        }

        $fresh = $hook->fresh();
        self::assertFalse($fresh->enabled);
        self::assertNotNull($fresh->disabled_at);
        self::assertSame(10, $fresh->consecutive_failures);
        self::assertSame(500, $fresh->last_status_code);
    }

    public function test_disabled_unsubscribed_and_private_page_webhooks_receive_nothing(): void
    {
        Http::fake();
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = $this->publicPage($user);
        $disabled = $this->hook($page, ['enabled' => false]);
        $other = $this->hook($page, ['events' => ['maintenance.scheduled']]);
        $private = $this->hook(StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Private', 'is_public' => false]));

        foreach ([$disabled, $other, $private] as $hook) {
            (new DeliverStatusPageWebhook($hook->id, 'incident.created', []))->handle(resolve(\App\Services\PublicStatusPayloadService::class));
        }

        Http::assertNothingSent();
    }

    public function test_incident_fan_out_only_targets_subscribed_events_and_never_contains_private_notes(): void
    {
        Bus::fake([DeliverStatusPageWebhook::class]);
        Http::fake();
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Checkout API']);
        $page = $this->publicPage($user);
        $component = $page->components()->create(['name' => 'Checkout', 'position' => 0, 'source_type' => 'manual']);
        $component->monitorings()->attach($monitoring, ['position' => 0]);
        $subscribed = $this->hook($page, ['events' => ['incident.created']]);
        $this->hook($page, ['events' => ['incident.resolved']]);

        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'problem_description' => 'private diagnostic detail', 'down_at' => now()]);
        $update = IncidentUpdate::query()->where('incident_id', $incident->id)->firstOrFail();

        (new SendStatusPageIncidentUpdateNotifications($page->id, $update->id, 'investigating'))->handle();

        Bus::assertDispatchedTimes(DeliverStatusPageWebhook::class, 1);
        Bus::assertDispatched(DeliverStatusPageWebhook::class, function (DeliverStatusPageWebhook $job) use ($subscribed): bool {
            self::assertStringNotContainsString('private diagnostic detail', json_encode($job->data, JSON_THROW_ON_ERROR));

            return $job->webhookId === $subscribed->id && $job->event === 'incident.created';
        });
    }

    public function test_ping_is_signed_and_unreachable_endpoints_are_reported_safely(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $page = $this->publicPage($user);
        $hook = $this->hook($page);

        Http::fake(['*' => Http::response('', 200)]);
        $this->actingAs($user)->postJson(route('app.status-pages.webhooks.test', [$page, $hook]))->assertOk()->assertJsonPath('data.status_code', 200);
        Http::assertSent(fn ($request): bool => $request->header('X-WebGuard-Event')[0] === 'ping'
            && $request->header('X-WebGuard-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->header('X-WebGuard-Timestamp')[0].'.'.$request->body(), str_repeat('s', 64)));

        Http::fake(['*' => static fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error for https://8.8.8.8/hook')]);
        $response = $this->postJson(route('app.status-pages.webhooks.test', [$page, $hook]))->assertUnprocessable();
        self::assertStringNotContainsString('8.8.8.8', (string) $response->getContent());
    }

    public function test_other_users_cannot_manage_webhooks_and_demo_users_are_forbidden(): void
    {
        $package = Package::factory()->create();
        $owner = User::factory()->create(['package_id' => $package->id]);
        $page = $this->publicPage($owner);
        $hook = $this->hook($page);

        $this->actingAs(User::factory()->create(['package_id' => $package->id]))->getJson(route('app.status-pages.webhooks.index', $page))->assertNotFound();
        $this->deleteJson(route('app.status-pages.webhooks.destroy', [$page, $hook]))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'demo', 'package_id' => $package->id]))->getJson(route('app.status-pages.webhooks.index', $page))->assertForbidden();
        $this->assertModelExists($hook);
    }
}
