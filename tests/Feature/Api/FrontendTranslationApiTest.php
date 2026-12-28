<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Tests\TestCase;

class FrontendTranslationApiTest extends TestCase
{
    public function test_sveltekit_language_files_have_matching_clustered_keys(): void
    {
        $english = require base_path('resources/lang/en/sveltekit.php');
        $german = require base_path('resources/lang/de/sveltekit.php');

        $this->assertSame(array_keys($english), array_keys($german));

        foreach ($english as $cluster => $messages) {
            $this->assertIsArray($messages, $cluster);
            $this->assertIsArray($german[$cluster] ?? null, $cluster);
            $this->assertSame(array_keys($messages), array_keys($german[$cluster]), $cluster);

            foreach ($messages as $key => $value) {
                $this->assertIsString($key);
                $this->assertIsString($value);
                $this->assertIsString($german[$cluster][$key]);
            }
        }
    }

    public function test_guest_can_load_the_requested_sveltekit_translation_catalog(): void
    {
        $this->getJson(route('translations.index', ['locale' => 'de']))
            ->assertOk()
            ->assertJsonPath('data.locale', 'de')
            ->assertJsonPath('data.fallback_locale', 'en')
            ->assertJsonPath('data.messages.Service operations', 'Betrieb')
            ->assertJsonPath('data.messages.Incident history', 'Vorfallsverlauf')
            ->assertJsonFragment(['No open incidents.' => 'Keine offenen Vorfälle.'])
            ->assertJsonPath('data.messages.Response', 'Antwortzeit')
            ->assertJsonPath('data.messages.Availability', 'Verfügbarkeit')
            ->assertJsonPath('data.messages.Medium', 'Mittel')
            ->assertJsonPath('data.messages.High', 'Hoch')
            ->assertJsonPath('data.messages.Degraded', 'Beeinträchtigt')
            ->assertJsonPath('data.messages.Outage', 'Ausfall')
            ->assertJsonPath('data.messages.Issue detected', 'Problem erkannt')
            ->assertJsonPath('data.messages.Service recovered', 'Dienst wiederhergestellt')
            ->assertJsonPath('data.messages.Checked every :value minutes', 'Alle :value Minuten geprüft')
            ->assertJsonPath('data.messages.Upcoming', 'Bevorstehend')
            ->assertJsonPath('data.messages.weekly', 'wöchentlich')
            ->assertJsonPath('data.messages.No policy', 'Keine Richtlinie')
            ->assertJsonPath('data.messages.:count verified subscribers', ':count bestätigte Abonnenten')
            ->assertJsonFragment(['Team updated.' => 'Team aktualisiert.'])
            ->assertJsonPath('data.messages.Permanently delete team', 'Team endgültig löschen')
            ->assertJsonPath('data.messages.Heartbeat', 'Heartbeat')
            ->assertJsonMissingPath('data.messages.dynamic');
    }

    public function test_public_status_page_catalog_is_available_in_french_and_spanish(): void
    {
        foreach (['fr' => 'Tous les systèmes sont opérationnels', 'es' => 'Todos los sistemas funcionan'] as $locale => $headline) {
            $this->getJson(route('translations.index', ['locale' => $locale]))
                ->assertOk()
                ->assertJsonPath('data.locale', $locale)
                ->assertJsonPath('data.messages.All systems operational', $headline)
                // The management interface is not translated and stays in English.
                ->assertJsonPath('data.messages.Create monitoring', 'Create monitoring');
        }
    }

    public function test_unsupported_locale_falls_back_to_the_english_catalog(): void
    {
        $this->getJson(route('translations.index', ['locale' => 'it']))
            ->assertOk()
            ->assertJsonPath('data.locale', 'en')
            ->assertJsonPath('data.messages.Service operations', 'Service operations')
            ->assertJsonPath('data.messages.Create monitoring', 'Create monitoring');
    }
}
