<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileIncidentApiTest extends TestCase
{
    public function test_mobile_user_can_read_incident_workspace_and_acknowledge_with_an_idempotency_key(): void
    {
        Date::setTestNow('2026-12-06 09:00:00');
        Package::factory()->create();
        $user = User::factory()->create();
        $monitoring = Monitoring::factory()->for($user)->create();
        $incident = Incident::query()->create([
            'monitoring_id' => $monitoring->id,
            'down_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/mobile/incidents/open')
            ->assertOk()
            ->assertJsonPath('data.0.incident.id', $incident->id);
        $this->getJson('/api/mobile/incidents/' . $incident->id)
            ->assertOk()
            ->assertJsonPath('data.acknowledgement.can_acknowledge', true)
            ->assertJsonPath('data.lifecycle.state', 'open');

        $this->postJson('/api/mobile/incidents/' . $incident->id . '/acknowledge')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idempotency_key']);

        $this->withHeader('Idempotency-Key', 'push-notification-1')
            ->postJson('/api/mobile/incidents/' . $incident->id . '/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.acknowledged_at', now()->toIso8601String());

        $this->withHeader('Idempotency-Key', 'push-notification-1')
            ->postJson('/api/mobile/incidents/' . $incident->id . '/acknowledge')
            ->assertOk()
            ->assertJsonPath('data.acknowledged_at', now()->toIso8601String());

        $this->assertSame(1, $incident->timelineEvents()->where('source_type', 'acknowledgement')->count());
        $this->assertSame($user->id, $incident->fresh()->acknowledged_by);
    }
}
