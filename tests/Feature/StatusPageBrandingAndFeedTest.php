<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\IncidentUpdate;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusPageBrandingAndFeedTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['package_id' => Package::factory()->create()->id]);
    }

    /** @return array<string, mixed> */
    private function payload(array $branding, ?User $owner = null): array
    {
        $monitoring = Monitoring::factory()->for($owner ?? $this->user())->create();

        return array_merge([
            'name' => 'Acme Status',
            'is_public' => true,
            'components' => [['name' => 'Web', 'source_type' => 'manual', 'monitoring_ids' => [$monitoring->id]]],
        ], $branding);
    }

    public function test_branding_is_validated_and_exposed_on_the_public_payload(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson(route('app.status-pages.store'), $this->payload(['accent_color' => '#777777'], $user))
            ->assertUnprocessable()->assertJsonValidationErrors('accent_color');
        $this->actingAs($user)->postJson(route('app.status-pages.store'), $this->payload(['logo_url' => 'http://example.test/logo.png'], $user))
            ->assertUnprocessable()->assertJsonValidationErrors('logo_url');

        $id = $this->actingAs($user)->postJson(route('app.status-pages.store'), $this->payload([
            'accent_color' => '#0B5FFF', 'logo_url' => 'https://example.test/logo.png', 'footer_text' => 'Contact ops',
        ], $user))->assertCreated()->json('data.id');

        $this->getJson(route('public.status.show', $id))
            ->assertOk()
            ->assertJsonPath('data.accent_color', '#0B5FFF')
            ->assertJsonPath('data.logo_url', 'https://example.test/logo.png')
            ->assertJsonPath('data.footer_text', 'Contact ops');
    }

    public function test_feeds_use_the_right_content_type_escape_content_and_hide_private_pages(): void
    {
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Checkout <API> & "Payments"']);
        $id = $this->actingAs($user)->postJson(route('app.status-pages.store'), $this->payload([
            'components' => [['name' => 'Web', 'source_type' => 'manual', 'monitoring_ids' => [$monitoring->id]]],
        ], $user))->assertCreated()->json('data.id');
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(5)]);
        IncidentUpdate::query()->create([
            'incident_id' => $incident->id,
            'status' => 'investigating',
            'message' => 'Investigating <backend> & "queue"',
        ]);

        $rss = $this->get(route('public.status-pages.feed', [$id, 'rss']))->assertOk();
        self::assertStringStartsWith('application/rss+xml', (string) $rss->headers->get('Content-Type'));
        self::assertSame('max-age=60, public, stale-while-revalidate=300', $rss->headers->get('Cache-Control'));
        self::assertStringContainsString('Checkout &lt;API&gt; &amp; &quot;Payments&quot; incident', $rss->getContent());
        self::assertStringContainsString('Investigating &lt;backend&gt; &amp; &quot;queue&quot;', $rss->getContent());
        self::assertNotFalse(simplexml_load_string($rss->getContent()));

        $atom = $this->get(route('public.status-pages.feed', [$id, 'atom']))->assertOk();
        self::assertStringStartsWith('application/atom+xml', (string) $atom->headers->get('Content-Type'));
        self::assertSame('max-age=60, public, stale-while-revalidate=300', $atom->headers->get('Cache-Control'));
        self::assertStringContainsString('Checkout &lt;API&gt; &amp; &quot;Payments&quot; incident', $atom->getContent());
        self::assertStringContainsString('Investigating &lt;backend&gt; &amp; &quot;queue&quot;', $atom->getContent());
        self::assertNotFalse(simplexml_load_string($atom->getContent()));

        $this->get('/api/public/status-pages/'.$id.'/feed/json')->assertNotFound();

        $private = StatusPage::query()->create(['user_id' => $user->id, 'name' => 'Private', 'is_public' => false]);
        $this->get(route('public.status-pages.feed', [$private->id, 'rss']))->assertNotFound();
    }
}
