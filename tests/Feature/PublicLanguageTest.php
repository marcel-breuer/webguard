<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PublicLanguage;
use App\Enums\SupportedLanguage;
use App\Jobs\SendStatusPageAnnouncementNotifications;
use App\Mail\MonitoringAlertMail;
use App\Mail\PublicStatusPageAnnouncementMail;
use App\Mail\PublicStatusPageSubscriptionConfirmationMail;
use App\Models\Package;
use App\Models\StatusPage;
use App\Models\StatusPageAnnouncement;
use App\Models\StatusPageSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_mail_text_exists_in_every_public_language(): void
    {
        $english = Arr::dot(require lang_path('en/mail.php'));

        foreach (PublicLanguage::values() as $locale) {
            $texts = Arr::dot(require lang_path($locale . '/mail.php'));
            $this->assertSame(array_keys($english), array_keys($texts), $locale);

            foreach ($english as $key => $text) {
                $this->assertSame($this->placeholders($text), $this->placeholders($texts[$key]), $locale . ': ' . $key);
            }
        }
    }

    public function test_every_interface_text_exists_in_every_interface_language(): void
    {
        $english = array_merge(...array_values(require lang_path('en/sveltekit.php')));

        foreach (['fr', 'es', 'it', 'pt'] as $locale) {
            $texts = array_merge(...array_values(require lang_path($locale . '/sveltekit.php')));

            $this->assertSame([], array_values(array_diff(array_keys($english), array_keys($texts))), $locale);

            foreach ($english as $key => $text) {
                $this->assertSame($this->placeholders($text), $this->placeholders($texts[$key]), $locale . ': ' . $key);
            }
        }
    }

    public function test_every_status_page_text_exists_in_every_public_language(): void
    {
        $english = array_merge(...array_values(require lang_path('en/sveltekit.php')));
        $used = [];

        foreach (glob(base_path('frontend/src/routes/status/\[id\]/+page.svelte')) ?: [] as $file) {
            preg_match_all('/\b(?:text|localized)\((?:[\w.!= ]+\? )?"([^"]+)"(?: : "([^"]+)")?/', (string) file_get_contents($file), $matches);
            $used = array_filter([...$used, ...$matches[1], ...$matches[2]]);
        }

        $this->assertGreaterThan(40, count($used));

        foreach (['fr', 'es', 'it', 'pt'] as $locale) {
            $texts = (require lang_path($locale . '/sveltekit.php'))['status_page'];

            $this->assertSame([], array_values(array_diff($used, array_keys($texts))), $locale);
            $this->assertSame([], array_values(array_diff(array_keys($texts), array_keys($english))), $locale);

            foreach ($texts as $key => $text) {
                $this->assertSame($this->placeholders($key), $this->placeholders($text), $locale . ': ' . $key);
            }
        }
    }

    public function test_language_is_resolved_from_the_cookie_and_then_from_the_browser(): void
    {
        $request = Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA,fr;q=0.9,en;q=0.8']);
        $this->assertSame(PublicLanguage::FR, PublicLanguage::fromRequest($request));

        $request->cookies->set(SupportedLanguage::cookieName(), 'es');
        $this->assertSame(PublicLanguage::ES, PublicLanguage::fromRequest($request));

        $request->cookies->set(SupportedLanguage::cookieName(), 'xx');
        $this->assertSame(PublicLanguage::FR, PublicLanguage::fromRequest($request));

        $this->assertSame(PublicLanguage::PT, PublicLanguage::fromRequest(Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => 'pt-BR,pt;q=0.9,en;q=0.8'])));
        $this->assertSame(PublicLanguage::EN, PublicLanguage::fromRequest(Request::create('/', server: ['HTTP_ACCEPT_LANGUAGE' => 'nl'])));
    }

    public function test_subscriber_receives_every_email_in_the_language_of_the_subscription(): void
    {
        Mail::fake();
        $statusPage = $this->statusPage();

        $this->postJson(route('public.status.subscribers.store', $statusPage), ['email' => 'client@example.test', 'locale' => 'fr'])
            ->assertAccepted();
        $this->postJson(route('public.status.subscribers.store', $statusPage), ['email' => 'other@example.test', 'locale' => 'nl'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['locale']);

        Mail::assertSent(PublicStatusPageSubscriptionConfirmationMail::class, static fn (PublicStatusPageSubscriptionConfirmationMail $mail): bool => $mail->hasTo('client@example.test') && $mail->locale === 'fr');

        $statusPageSubscription = StatusPageSubscription::query()->sole();
        $statusPageSubscription->markVerified();
        $announcement = StatusPageAnnouncement::query()->create([
            'status_page_id' => $statusPage->id,
            'title' => 'Nouvelle région',
            'message' => 'Paris est disponible.',
            'published_at' => now(),
            'notify_subscribers' => true,
        ]);
        (new SendStatusPageAnnouncementNotifications($announcement->id))->handle();

        Mail::assertSent(PublicStatusPageAnnouncementMail::class, static fn (PublicStatusPageAnnouncementMail $mail): bool => $mail->hasTo('client@example.test') && $mail->locale === 'fr');

        $html = (new PublicStatusPageAnnouncementMail($statusPageSubscription, $announcement))->locale('fr')->render();
        $this->assertStringContainsString('<html lang="fr">', $html);
        $this->assertStringContainsString('Voir la page de statut', $html);
        $this->assertStringContainsString('Tous droits réservés.', $html);
    }

    public function test_legacy_form_subscription_uses_the_visitor_language(): void
    {
        Mail::fake();
        $statusPage = $this->statusPage();

        $this->withHeader('Accept-Language', 'es-MX,es;q=0.9')
            ->post(route('public-status-pages.subscribers.store', $statusPage), ['email' => 'client@example.test'])
            ->assertRedirect();

        $this->assertSame('es', StatusPageSubscription::query()->sole()->locale);
    }

    public function test_account_emails_use_the_email_language(): void
    {
        Package::factory()->create();
        $user = User::factory()->create(['locale' => 'en', 'mail_locale' => 'es']);
        $html = (new MonitoringAlertMail($user, [
            'event_type' => 'incident',
            'severity' => 'critical',
            'monitoring' => ['name' => 'Tienda'],
        ]))->locale($user->mailLocale())->render();

        $this->assertStringContainsString('Tu monitor', $html);
        $this->assertStringContainsString('está caído.', $html);
        $this->assertStringContainsString('Crítica', $html);
    }

    public function test_italian_and_portuguese_cover_emails_and_the_interface(): void
    {
        foreach (['it' => 'non è raggiungibile.', 'pt' => 'está fora do ar.'] as $locale => $headline) {
            $user = User::factory()->make(['locale' => 'en', 'mail_locale' => $locale]);
            $html = (new MonitoringAlertMail($user, [
                'event_type' => 'incident',
                'severity' => 'critical',
                'monitoring' => ['name' => 'Shop'],
            ]))->locale($user->mailLocale())->render();

            $this->assertStringContainsString('<html lang="' . $locale . '">', $html);
            $this->assertStringContainsString($headline, $html);
            $this->assertTrue(SupportedLanguage::isSupported($locale));

            foreach (['notifications.alert_messages', 'notifications.regional_consensus', 'notifications.performance_messages', 'admin.server_instances.health', 'app.legal.privacy_policy', 'incident_acknowledgement.confirm', 'team.mail.invitation.action'] as $key) {
                $this->assertTrue(Lang::hasForLocale($key, $locale), $locale . ': ' . $key);
            }
        }
    }

    private function statusPage(): StatusPage
    {
        Package::factory()->create();

        return StatusPage::query()->create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Acme',
            'slug' => 'acme',
            'is_public' => true,
        ]);
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[A-Za-z_]+/', $text, $matches);
        $placeholders = array_values(array_unique($matches[0]));
        sort($placeholders);

        return $placeholders;
    }
}
