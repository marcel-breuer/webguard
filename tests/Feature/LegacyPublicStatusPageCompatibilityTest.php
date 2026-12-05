<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Monitoring;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\StatusPageSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegacyPublicStatusPageCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_slug_show_and_subscriber_urls_redirect_to_the_current_status_page_routes(): void
    {
        $statusPage = $this->statusPage();
        $subscription = StatusPageSubscription::query()->create([
            'status_page_id' => $statusPage->id,
            'email' => 'subscriber@example.test',
            'confirmation_token_hash' => StatusPageSubscription::hashToken('confirm-token'),
            'unsubscribe_token' => 'unsubscribe-token',
        ]);

        $this->get('/status/acme-status')->assertMovedPermanently(route('public-status-pages.show', $statusPage));
        $this->get('/status/acme-status/subscribers/confirm/confirm-token')
            ->assertRedirect(route('public-status-pages.subscribers.confirm', ['statusPage' => $statusPage, 'token' => 'confirm-token']));
        $this->get('/status/acme-status/subscribers/unsubscribe/unsubscribe-token')
            ->assertRedirect(config('app.url') . '/status/' . $statusPage->id . '/subscribers/unsubscribe/unsubscribe-token');
        $this->delete('/status/acme-status/subscribers/unsubscribe/unsubscribe-token', [
            'email' => 'subscriber@example.test',
        ])->assertStatus(307)
            ->assertRedirect(route('public-status-pages.subscribers.destroy', ['statusPage' => $statusPage, 'token' => 'unsubscribe-token']));

        $this->get('/status/' . $statusPage->id . '/subscribers/confirm/confirm-token')
            ->assertRedirect(route('public-status-pages.show', ['statusPage' => $statusPage, 'subscription' => 'confirmed']));
        $this->assertTrue($subscription->refresh()->isVerified());

        $this->delete('/status/' . $statusPage->id . '/subscribers/unsubscribe/unsubscribe-token', [
            'email' => 'subscriber@example.test',
        ])->assertRedirect(route('public-status-pages.show', ['statusPage' => $statusPage, 'subscription' => 'unsubscribed']));
        $this->assertDatabaseMissing('status_page_subscriptions', ['id' => $subscription->id]);
    }

    public function test_monitoring_scoped_legacy_confirmation_and_unsubscribe_tokens_still_work(): void
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);
        $monitoring = Monitoring::factory()->for($user)->create(['public_label_enabled' => true]);
        $subscription = StatusPageSubscription::query()->create([
            'status_page_id' => null,
            'monitoring_id' => $monitoring->id,
            'email' => 'subscriber@example.test',
            'confirmation_token_hash' => StatusPageSubscription::hashToken('legacy-confirm-token'),
            'unsubscribe_token' => 'legacy-unsubscribe-token',
        ]);

        $this->get('/status/' . $monitoring->id . '/subscribers/confirm/legacy-confirm-token')
            ->assertRedirect(route('public-status-pages.show', ['statusPage' => $monitoring, 'subscription' => 'confirmed']));
        $this->assertTrue($subscription->refresh()->isVerified());

        config(['app.url' => 'https://status-frontend.example.test/']);
        $this->get('/status/' . $monitoring->id . '/subscribers/unsubscribe/legacy-unsubscribe-token')
            ->assertRedirect('https://status-frontend.example.test/status/' . $monitoring->id . '/subscribers/unsubscribe/legacy-unsubscribe-token');
        $this->get('/status/' . $monitoring->id . '/subscribers/unsubscribe/unknown-token')->assertNotFound();
        $this->delete('/status/' . $monitoring->id . '/subscribers/unsubscribe/legacy-unsubscribe-token', [
            'email' => 'subscriber@example.test',
        ])->assertRedirect(route('public-status-pages.show', ['statusPage' => $monitoring, 'subscription' => 'unsubscribed']));
        $this->assertDatabaseMissing('status_page_subscriptions', ['id' => $subscription->id]);
    }

    private function statusPage(): StatusPage
    {
        $user = User::factory()->create(['package_id' => Package::factory()->create()->id]);

        return StatusPage::query()->create([
            'user_id' => $user->id,
            'name' => 'Acme Status',
            'slug' => 'acme-status',
            'is_public' => true,
        ]);
    }
}
