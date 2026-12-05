<?php

declare(strict_types=1);

use App\Models\EscalationPolicyStep;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\OnCallSchedule;
use App\Models\Team;
use App\Models\TeamMembership;
use Tests\Support\BrowserWorld;

it('creates an on-call rotation from the team workspace', function (): void {
    $admin = BrowserWorld::user();
    $team = Team::factory()->create(['name' => 'Operations', 'created_by_user_id' => $admin->id]);
    TeamMembership::factory()->for($team)->for($admin)->admin()->create();

    $page = BrowserWorld::signedInAt($admin, '/teams/' . $team->id);
    fwrite(STDERR, "oncall: team page ready\n");
    $inner = $page->page();
    $inner->getByRole('button', ['name' => 'Create schedule'])->first()->click();
    fwrite(STDERR, "oncall: create dialog opened\n");
    $dialog = $inner->locator('[role="dialog"]');
    $dialog->getByLabel('Schedule name')->fill('Primary rotation');
    fwrite(STDERR, "oncall: name filled\n");
    $dialog->getByLabel('Timezone')->fill('UTC');
    fwrite(STDERR, "oncall: timezone filled\n");
    $dialog->getByLabel('Layer name')->fill('Primary layer');
    fwrite(STDERR, "oncall: layer filled\n");
    $dialog->getByLabel('Handoff time')->fill('09:00');
    fwrite(STDERR, "oncall: handoff filled\n");
    $dialog->getByLabel('Rotation starts')->fill(now()->toDateString());
    fwrite(STDERR, "oncall: start date filled\n");
    $dialog->getByLabel('Participants')->click();
    fwrite(STDERR, "oncall: participants opened\n");
    $inner->getByRole('option', ['name' => $admin->name])->click();
    fwrite(STDERR, "oncall: participant selected\n");
    $invalidControls = $page->script('function() { return Array.from(document.querySelector("[role=dialog] form").elements).filter((element) => element.willValidate && !element.checkValidity()).map((element) => ({ name: element.name, type: element.type, message: element.validationMessage })); }');
    fwrite(STDERR, "oncall: checked form validity\n");
    expect($invalidControls)->toBeEmpty();
    $dialog->getByRole('button', ['name' => 'Create schedule'])->click(['noWaitAfter' => true]);

    BrowserWorld::waitForText($page, 'Primary rotation');
    expect(OnCallSchedule::query()->where('team_id', $team->id)->where('name', 'Primary rotation')->exists())->toBeTrue();
    $page->assertNoJavaScriptErrors();
});

it('assigns a team escalation policy from the monitoring form', function (): void {
    $admin = BrowserWorld::user();
    $team = Team::factory()->create(['name' => 'Platform', 'created_by_user_id' => $admin->id]);
    TeamMembership::factory()->for($team)->for($admin)->admin()->create();
    $policy = $team->escalationPolicies()->create(['name' => 'Primary policy', 'repeat_count' => 0]);
    EscalationPolicyStep::query()->create([
        'escalation_policy_id' => $policy->id,
        'position' => 1,
        'delay_minutes' => 5,
        'target_type' => 'team_admins',
    ]);

    $page = BrowserWorld::signedInAt($admin, '/monitorings');
    $inner = $page->page();
    $inner->getByRole('button', ['name' => 'Create'])->first()->click();
    $dialog = $inner->locator('[role="dialog"]');
    $dialog->locator('input[name="name"]')->fill('Platform API');
    $dialog->locator('input[name="target"]')->fill('https://platform.example.test');
    $dialog->locator('select[name="team_id"]')->selectOption($team->id);
    $dialog->locator('select[name="escalation_policy_id"]')->selectOption($policy->id);
    $dialog->locator('form button[type="submit"]')->click();

    BrowserWorld::waitForText($page, 'Platform API');
    $monitoring = Monitoring::query()->where('name', 'Platform API')->firstOrFail();
    expect($monitoring->team_id)->toBe($team->id)
        ->and($monitoring->escalation_policy_id)->toBe($policy->id);
    $page->assertNoJavaScriptErrors();
});

it('acknowledges an incident from its workspace', function (): void {
    $user = BrowserWorld::user();
    $monitoring = Monitoring::factory()->for($user)->create(['name' => 'Checkout API']);
    $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()->subMinutes(5)]);

    $page = BrowserWorld::signedInAt($user, '/incidents/' . $incident->id);
    $inner = $page->page();
    $inner->getByRole('button', ['name' => 'Acknowledge incident'])->click();

    BrowserWorld::waitForText($page, 'Acknowledged by ' . $user->name);
    expect($incident->fresh()->acknowledged_by)->toBe($user->id);
    $page->assertNoJavaScriptErrors();
});
