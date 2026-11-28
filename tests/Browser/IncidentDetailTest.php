<?php

declare(strict_types=1);

use App\Enums\IncidentFollowUpStatus;
use App\Models\Incident;
use App\Models\IncidentFollowUp;
use App\Models\Monitoring;
use Tests\Support\BrowserWorld;

it('shows incident history, follow-up tasks and documentation', function (): void {
    $user = BrowserWorld::user();
    $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Checkout API']);
    $incident = Incident::query()->create([
        'monitoring_id' => $monitoring->id,
        'down_at' => now()->subMinutes(20),
        'problem_description' => 'The upstream API returned errors.',
    ]);
    IncidentFollowUp::query()->create([
        'incident_id' => $incident->id,
        'title' => 'Add a provider fallback',
        'status' => IncidentFollowUpStatus::OPEN,
    ]);

    $page = BrowserWorld::signedInAt($user, '/incidents/' . $incident->id);
    BrowserWorld::waitForText($page, 'Add a provider fallback');

    $page->assertSee('Incident timeline')
        ->assertSee('Incident documentation')
        ->assertSee('The upstream API returned errors.')
        ->assertSee('Probable cause')
        ->assertNoJavaScriptErrors();

    $page->resize(390, 844);
    BrowserWorld::waitUntil($page, 'document.body.scrollWidth <= document.documentElement.clientWidth');
    $page->assertScript('document.body.scrollWidth <= document.documentElement.clientWidth', true);
});
