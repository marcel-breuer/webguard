<?php

declare(strict_types=1);

use App\Models\MonitoringSavedView;
use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Package::factory()->create();
});

it('stores and lists saved monitoring views for their owner', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/api/monitoring-saved-views', [
        'name' => 'Production',
        'filters' => ['search' => 'api', 'sort' => 'name_asc', 'tag' => '', 'group' => ''],
    ])->assertCreated()->assertJsonPath('data.name', 'Production');

    $this->actingAs($user)->getJson('/api/monitoring-saved-views')->assertOk()->assertJsonCount(1, 'data');
});

it('prevents users from deleting another users saved view', function (): void {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $view = MonitoringSavedView::query()->create(['user_id' => $owner->id, 'name' => 'Private', 'filters' => ['search' => 'secret']]);

    $this->actingAs($other)->deleteJson('/api/monitoring-saved-views/'.$view->id)->assertNotFound();
    $this->assertDatabaseHas('monitoring_saved_views', ['id' => $view->id]);
});

it('limits each user to twenty saved views and validates filters', function (): void {
    $user = User::factory()->create();
    foreach (range(1, 20) as $number) {
        MonitoringSavedView::query()->create(['user_id' => $user->id, 'name' => "View {$number}", 'filters' => []]);
    }

    $this->actingAs($user)->postJson('/api/monitoring-saved-views', ['name' => 'Twenty one', 'filters' => []])->assertUnprocessable();
    $this->actingAs(User::factory()->create())->postJson('/api/monitoring-saved-views', ['name' => 'Invalid', 'filters' => 'bad'])->assertUnprocessable();
});
