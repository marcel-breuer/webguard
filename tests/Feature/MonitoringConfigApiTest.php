<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringType;
use App\Enums\UserRole;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\Package;
use App\Models\ServerInstance;
use App\Models\Team;
use App\Models\TeamMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MonitoringConfigApiTest extends TestCase
{
    public function test_import_preview_can_be_confirmed_and_a_retry_returns_the_same_result(): void
    {
        $user = $this->user();
        $this->withToken($this->token($user));
        $preview = $this->post('/api/monitoring-imports/preview', [
            'provider' => 'uptimerobot',
            'file' => UploadedFile::fake()->createWithContent('monitors.json', json_encode([
                ['id' => 'fixture-1', 'friendly_name' => 'Imported website', 'url' => 'https://example.test', 'type' => 'http'],
            ], JSON_THROW_ON_ERROR)),
        ])->assertOk()->assertJsonPath('data.summary.create', 1);

        $payload = ['run_key' => $preview->json('data.run_key')];
        $first = $this->postJson('/api/monitoring-imports/confirm', $payload)->assertOk()->assertJsonPath('data.applied', true);
        $this->postJson('/api/monitoring-imports/confirm', $payload)->assertOk()->assertExactJson($first->json());
        $this->assertDatabaseCount('monitorings', 1);
    }

    public function test_import_preview_rejects_oversized_files(): void
    {
        $this->withToken($this->token($this->user()))
            ->post('/api/monitoring-imports/preview', ['provider' => 'uptimerobot', 'file' => UploadedFile::fake()->create('oversized.json', 1025)])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);
    }

    public function test_plan_has_no_side_effects_and_apply_is_idempotent(): void
    {
        $user = $this->user();
        $document = $this->document();
        $document['monitorings'][0]['http_headers'] = ['X-Secret' => 'header-secret-value'];
        $document['monitorings'][0]['http_body'] = 'body-secret-value';
        $this->withToken($this->token($user));

        $this->postJson('/api/config/plan', $document)->assertOk()
            ->assertJsonPath('data.summary.create', 2)
            ->assertJsonPath('data.changes.0.type', 'monitoring_group');
        $this->assertDatabaseCount('monitorings', 0);
        $this->assertDatabaseCount('monitoring_groups', 0);
        $plan = $this->postJson('/api/config/plan', $document)->assertOk();
        $this->assertStringNotContainsString('header-secret-value', $plan->getContent());
        $this->assertStringNotContainsString('body-secret-value', $plan->getContent());

        $applied = $this->postJson('/api/config/apply', $document)->assertOk()
            ->assertJsonPath('data.applied', true);
        $this->assertIsString($applied->json('data.changes.0.id'));
        $this->postJson('/api/config/apply', $document)->assertOk()
            ->assertJsonPath('data.summary.unchanged', 2)
            ->assertJsonPath('data.summary.create', 0);
    }

    public function test_plan_reports_changed_field_names_without_values(): void
    {
        $user = $this->user();
        $document = $this->document();
        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();
        $monitoring = Monitoring::query()->where('config_key', 'website')->firstOrFail();
        $monitoring->update(['name' => 'Old', 'target' => 'https://old.example.test']);
        $document['monitorings'][0]['name'] = 'New Secret Value';
        $document['monitorings'][0]['target'] = 'https://new-secret.example.test';
        $response = $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertOk()->assertJsonPath('data.changes.1.fields', ['name', 'target']);
        $this->assertStringNotContainsString('new-secret.example.test', $response->getContent());
        $this->assertSame('Old', $monitoring->fresh()->name);
    }

    public function test_prune_deletes_only_keyed_private_resources(): void
    {
        $user = $this->user();
        $keyed = Monitoring::factory()->for($user)->create(['config_key' => 'obsolete']);
        $manual = Monitoring::factory()->for($user)->create(['config_key' => null]);
        $group = $user->monitoringGroups()->create(['name' => 'Old group', 'config_key' => 'obsolete-group']);
        $document = $this->document();
        $document['prune'] = true;

        $response = $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();
        $response->assertJsonPath('data.summary.delete', 2);
        $this->assertSoftDeleted('monitorings', ['id' => $keyed->id]);
        $this->assertDatabaseHas('monitorings', ['id' => $manual->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('monitoring_groups', ['id' => $group->id]);
    }

    public function test_document_can_adopt_only_the_callers_unkeyed_private_monitoring(): void
    {
        $user = $this->user();
        $monitoring = Monitoring::factory()->for($user)->create(['config_key' => null, 'name' => 'Adopt']);
        $document = $this->document();
        $document['monitorings'][0]['id'] = $monitoring->id;

        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();
        $this->assertDatabaseHas('monitorings', ['id' => $monitoring->id, 'config_key' => 'website']);
    }

    public function test_foreign_id_is_rejected_without_disclosing_ownership(): void
    {
        $user = $this->user();
        $foreign = Monitoring::factory()->create();
        $document = $this->document();
        $document['monitorings'][0]['id'] = $foreign->id;

        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors(['monitorings.0.id']);
    }

    public function test_package_limit_is_checked_after_planned_deletes(): void
    {
        $user = $this->user(1);
        Monitoring::factory()->for($user)->create();
        $document = $this->document();

        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)
            ->assertUnprocessable();
        $this->assertDatabaseCount('monitorings', 1);

        $existing = Monitoring::query()->firstOrFail();
        $existing->update(['config_key' => 'retired']);
        $document['prune'] = true;
        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();
        $this->assertSame(1, Monitoring::query()->where('user_id', $user->id)->count());
    }

    public function test_demo_user_can_plan_but_cannot_apply_and_read_only_key_can_only_plan(): void
    {
        $demo = $this->user();
        $demo->update(['role' => UserRole::DEMO]);
        $this->withToken($this->token($demo))->postJson('/api/config/plan', $this->document())->assertOk();
        $this->withToken($this->token($demo))->postJson('/api/config/apply', $this->document())->assertForbidden();

        $user = $this->user();
        $this->withToken($this->token($user, ['management:read']))
            ->postJson('/api/config/apply', $this->document())->assertForbidden();
        $this->withToken($this->token($user, ['management:read']))
            ->postJson('/api/config/plan', $this->document())->assertOk();
    }

    public function test_validation_errors_use_document_paths_and_unmanageable_team_is_rejected(): void
    {
        $user = $this->user();
        $document = $this->document();
        $document['monitorings'][0]['name'] = '';

        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors(['monitorings.0.name']);
        $document = $this->document();
        $document['monitorings'][0]['key'] = 'Invalid Key';
        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors(['monitorings.0.key']);
        $document = $this->document();
        $document['team_id'] = 'not-supported';
        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors(['team_id']);
    }

    public function test_optional_envelope_and_monitoring_groups_default_to_empty(): void
    {
        $user = $this->user();
        $document = ['version' => 1, 'monitorings' => [$this->document()['monitorings'][0]]];
        unset($document['monitorings'][0]['groups']);

        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk()
            ->assertJsonPath('data.summary.create', 1);
    }

    public function test_group_can_be_adopted_by_id(): void
    {
        $user = $this->user();
        $group = $user->monitoringGroups()->create(['name' => 'Production']);
        $keyedGroup = $user->monitoringGroups()->create(['name' => 'Existing', 'config_key' => 'existing']);
        $document = $this->document();
        $document['groups'][0]['id'] = $group->id;
        $document['groups'][] = ['id' => $keyedGroup->id, 'key' => 'existing', 'name' => 'Existing'];

        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();
        $this->assertDatabaseHas('monitoring_groups', ['id' => $group->id, 'config_key' => 'production']);
        $this->assertDatabaseHas('monitoring_groups', ['id' => $keyedGroup->id, 'config_key' => 'existing']);
    }

    public function test_apply_then_plan_is_unchanged_for_cast_fields_and_each_monitoring_type(): void
    {
        $user = $this->user();
        $http = $this->document()['monitorings'][0];
        $http['http_headers'] = ['X-Idempotent' => 'yes'];
        $http['expected_http_statuses'] = '200-299';
        $keyword = [...$http, 'key' => 'keyword', 'name' => 'Keyword', 'type' => MonitoringType::KEYWORD->value,
            'target' => 'https://keyword.example.test', 'keyword' => 'ready'];
        $heartbeat = [...$http, 'key' => 'heartbeat', 'name' => 'Heartbeat', 'type' => MonitoringType::HEARTBEAT->value,
            'heartbeat_interval_minutes' => 5, 'heartbeat_grace_minutes' => 5];
        unset($heartbeat['timeout'], $heartbeat['http_method'], $heartbeat['expected_http_statuses'], $heartbeat['http_headers'], $heartbeat['http_body'], $heartbeat['check_interval_minutes']);
        $port = [...$http, 'key' => 'port', 'name' => 'Port', 'type' => MonitoringType::PORT->value,
            'target' => '192.0.2.10', 'port' => 443];
        unset($port['timeout'], $port['http_method'], $port['expected_http_statuses'], $port['http_headers'], $port['http_body'], $port['check_interval_minutes']);
        $http['groups'] = [];
        $keyword['groups'] = [];
        $heartbeat['groups'] = [];
        $port['groups'] = [];
        $document = ['version' => 1, 'monitorings' => [$http, $keyword, $heartbeat, $port]];
        $response = $this->withToken($this->token($user))->postJson('/api/config/apply', $document);
        $response->assertOk();

        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)->assertOk()
            ->assertJsonPath('data.summary.unchanged', 4)
            ->assertJsonPath('data.summary.update', 0);
    }

    public function test_team_scope_is_admin_only_has_no_groups_and_ignores_personal_package_limit(): void
    {
        $user = $this->user(0);
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $teamMonitoring = $this->document()['monitorings'][0];
        $teamMonitoring['groups'] = [];
        $document = ['version' => 1, 'team_id' => $team->id, 'monitorings' => [$teamMonitoring]];
        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();
        $this->assertDatabaseHas('monitorings', ['team_id' => $team->id, 'user_id' => null, 'config_key' => 'website']);
        $this->withToken($this->token($user))->getJson('/api/config/export?team_id=' . $team->id)->assertOk()
            ->assertJsonPath('data.team_id', $team->id)
            ->assertJsonPath('data.groups', [])
            ->assertJsonPath('data.monitorings.0.key', 'website');
        $this->withToken($this->token($user))->postJson('/api/config/plan', [
            ...$document, 'groups' => [['key' => 'x', 'name' => 'X']],
        ])->assertUnprocessable()->assertJsonValidationErrors(['groups']);
    }

    public function test_non_admin_cannot_plan_a_team_scope(): void
    {
        $owner = $this->user();
        $outsider = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $owner->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $owner->id]);
        $document = ['version' => 1, 'team_id' => $team->id];

        $this->withToken($this->token($outsider))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors(['team_id']);
    }

    public function test_read_only_key_can_export_configuration(): void
    {
        $user = $this->user();

        $this->withToken($this->token($user, ['management:read']))->getJson('/api/config/export')->assertOk();
    }

    public function test_export_round_trip_only_plans_config_key_adoption(): void
    {
        $user = $this->user();
        $group = $user->monitoringGroups()->create(['name' => 'Production']);
        $monitoring = Monitoring::factory()->for($user)->create([
            'type' => MonitoringType::HTTP, 'config_key' => null, 'name' => 'Website', 'target' => 'https://website.example.test',
            'preferred_location' => 'config-api',
            'preferred_locations' => ['config-api'], 'http_headers' => ['X-Config' => 'value'],
            'expected_http_statuses' => '200-299', 'dns_record_type' => null, 'dns_expected_values' => null,
            'auth_password' => 'hidden-value',
        ]);
        $monitoring->groups()->attach($group->id);
        $this->withToken($this->token($user));
        $export = $this->getJson('/api/config/export')->assertOk()->json('data');
        $this->assertArrayNotHasKey('auth_password', $export['monitorings'][0]);
        $plan = $this->postJson('/api/config/plan', $export)->assertOk();
        $this->assertSame(2, $plan->json('data.summary.update'));
        $this->assertSame(['config_key'], $plan->json('data.changes.0.fields'));
        $this->assertSame(['config_key'], $plan->json('data.changes.1.fields'));
    }

    public function test_team_config_plans_applies_and_exports_escalation_policy_references(): void
    {
        $user = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $schedule = $team->onCallSchedules()->create(['name' => 'Primary', 'timezone' => 'UTC']);
        $policy = $team->escalationPolicies()->create(['name' => 'Primary policy', 'repeat_count' => 0]);
        $policy->steps()->create([
            'position' => 1, 'delay_minutes' => 0, 'target_type' => 'on_call', 'target_schedule_id' => $schedule->id,
        ]);
        $document = $this->document();
        $document['team_id'] = $team->id;
        $document['groups'] = [];
        $document['monitorings'][0]['groups'] = [];
        $document['policies'] = [[
            'id' => $policy->id, 'key' => 'primary', 'name' => $policy->name, 'repeat_count' => 0,
            'steps' => [[
                'delay_minutes' => 0, 'target_type' => 'on_call', 'target_schedule_id' => $schedule->id,
            ]],
        ]];
        $document['default_escalation_policy_key'] = 'primary';
        $document['monitorings'][0]['groups'] = [];
        $document['monitorings'][0]['escalation_policy_key'] = 'primary';
        $this->withToken($this->token($user));

        $this->postJson('/api/config/plan', $document)->assertOk()
            ->assertJsonPath('data.summary.create', 1)
            ->assertJsonPath('data.summary.update', 2);
        $this->postJson('/api/config/apply', $document)->assertOk();

        $this->assertSame($policy->id, $team->fresh()->default_escalation_policy_id);
        $this->assertSame($policy->id, Monitoring::query()->where('team_id', $team->id)->sole()->escalation_policy_id);
        $export = $this->getJson('/api/config/export?team_id=' . $team->id)->assertOk()->json('data');
        $this->assertSame($policy->id, $export['default_escalation_policy_id']);
        $this->assertSame('primary', $export['default_escalation_policy_key']);
        $this->assertSame($policy->id, $export['monitorings'][0]['escalation_policy_id']);
        $this->assertSame('primary', $export['monitorings'][0]['escalation_policy_key']);
        $this->assertSame($schedule->id, $export['policies'][0]['steps'][0]['target_schedule_id']);
        $this->assertSame($schedule->id, $policy->fresh()->steps()->firstOrFail()->target_schedule_id);
    }

    public function test_team_config_creates_and_exports_escalation_policies_with_schedule_references(): void
    {
        $user = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $schedule = $team->onCallSchedules()->create(['name' => 'Primary', 'timezone' => 'UTC']);
        $document = $this->document();
        $document['team_id'] = $team->id;
        $document['groups'] = [];
        $document['policies'] = [[
            'key' => 'primary', 'name' => 'Primary policy', 'repeat_count' => 1,
            'steps' => [[
                'delay_minutes' => 5, 'target_type' => 'on_call', 'target_schedule_id' => $schedule->id,
            ]],
        ]];
        $document['default_escalation_policy_key'] = 'primary';
        $document['monitorings'][0]['groups'] = [];
        $document['monitorings'][0]['escalation_policy_key'] = 'primary';
        $this->withToken($this->token($user));

        $this->postJson('/api/config/plan', $document)->assertOk()
            ->assertJsonPath('data.summary.create', 2)
            ->assertJsonPath('data.changes.0.type', 'escalation_policy');
        $this->postJson('/api/config/apply', $document)->assertOk();
        $policy = $team->escalationPolicies()->with('steps')->sole();
        $this->assertSame('primary', $policy->config_key);
        $this->assertSame($policy->id, $team->fresh()->default_escalation_policy_id);
        $this->assertSame($policy->id, Monitoring::query()->where('team_id', $team->id)->sole()->escalation_policy_id);
        $this->assertSame($schedule->id, $policy->steps->sole()->target_schedule_id);

        $export = $this->getJson('/api/config/export?team_id=' . $team->id)->assertOk()->json('data');
        $this->assertSame('primary', $export['policies'][0]['key']);
        $this->assertSame($schedule->id, $export['policies'][0]['steps'][0]['target_schedule_id']);
        unset($export['policies'][0]['id']);
        $this->postJson('/api/config/plan', $export)->assertOk()
            ->assertJsonPath('data.summary.unchanged', 3);
    }

    public function test_team_config_rejects_schedule_references_from_another_team(): void
    {
        $user = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $otherTeam = Team::factory()->create();
        $schedule = $otherTeam->onCallSchedules()->create(['name' => 'Private', 'timezone' => 'UTC']);
        $document = $this->document();
        $document['team_id'] = $team->id;
        $document['groups'] = [];
        $document['monitorings'][0]['groups'] = [];
        $document['policies'] = [[
            'key' => 'primary', 'name' => 'Primary policy', 'repeat_count' => 0,
            'steps' => [[
                'delay_minutes' => 0, 'target_type' => 'on_call', 'target_schedule_id' => $schedule->id,
            ]],
        ]];

        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors('policies.0.steps.0.target_schedule_id');
    }

    public function test_team_config_does_not_change_policies_with_escalation_history(): void
    {
        $user = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $policy = $team->escalationPolicies()->create(['name' => 'Primary', 'repeat_count' => 0]);
        $step = $policy->steps()->create(['position' => 1, 'delay_minutes' => 0, 'target_type' => 'team_admins']);
        $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id, 'escalation_policy_id' => $policy->id]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
        DB::table('incident_escalations')->insert([
            'id' => (string) Str::ulid(), 'incident_id' => $incident->id, 'escalation_policy_step_id' => $step->id,
            'repeat_iteration' => 0, 'scheduled_for' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $document = $this->document();
        $document['team_id'] = $team->id;
        $document['groups'] = [];
        $document['monitorings'][0]['groups'] = [];
        $document['policies'] = [[
            'id' => $policy->id, 'key' => 'primary', 'name' => 'Renamed policy', 'repeat_count' => 0,
            'steps' => [['delay_minutes' => 0, 'target_type' => 'team_admins']],
        ]];

        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors('policies.0');
    }

    public function test_team_config_adopts_a_policy_key_without_deleting_escalation_history(): void
    {
        $user = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $policy = $team->escalationPolicies()->create(['name' => 'Primary', 'repeat_count' => 0]);
        $step = $policy->steps()->create(['position' => 1, 'delay_minutes' => 0, 'target_type' => 'team_admins']);
        $monitoring = Monitoring::factory()->create(['user_id' => null, 'team_id' => $team->id, 'escalation_policy_id' => $policy->id]);
        $incident = Incident::query()->create(['monitoring_id' => $monitoring->id, 'down_at' => now()]);
        DB::table('incident_escalations')->insert([
            'id' => (string) Str::ulid(), 'incident_id' => $incident->id, 'escalation_policy_step_id' => $step->id,
            'repeat_iteration' => 0, 'scheduled_for' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $document = $this->document();
        $document['team_id'] = $team->id;
        $document['groups'] = [];
        $document['monitorings'][0]['groups'] = [];
        $document['policies'] = [[
            'id' => $policy->id, 'key' => 'primary', 'name' => 'Primary', 'repeat_count' => 0,
            'steps' => [['delay_minutes' => 0, 'target_type' => 'team_admins']],
        ]];

        $this->withToken($this->token($user))->postJson('/api/config/apply', $document)->assertOk();

        $this->assertDatabaseHas('escalation_policies', ['id' => $policy->id, 'config_key' => 'primary']);
        $this->assertDatabaseHas('escalation_policy_steps', ['id' => $step->id]);
        $this->assertDatabaseHas('incident_escalations', ['incident_id' => $incident->id, 'escalation_policy_step_id' => $step->id]);
    }

    public function test_team_config_rejects_escalation_policy_references_from_another_team(): void
    {
        $user = $this->user();
        $team = Team::factory()->create(['created_by_user_id' => $user->id]);
        TeamMembership::factory()->admin()->create(['team_id' => $team->id, 'user_id' => $user->id]);
        $otherTeam = Team::factory()->create();
        $policy = $otherTeam->escalationPolicies()->create(['name' => 'Private policy', 'repeat_count' => 0]);
        $document = $this->document();
        $document['team_id'] = $team->id;
        $document['groups'] = [];
        $document['monitorings'][0]['groups'] = [];
        $document['monitorings'][0]['escalation_policy_id'] = $policy->id;

        $this->withToken($this->token($user))->postJson('/api/config/plan', $document)
            ->assertUnprocessable()->assertJsonValidationErrors('monitorings.0.escalation_policy_id');
    }

    private function user(int $limit = 10): User
    {
        $package = Package::factory()->create(['monitoring_limit' => $limit]);
        $user = User::factory()->create(['package_id' => $package->id]);
        ServerInstance::query()->firstOrCreate(['code' => 'config-api'], [
            'ip_address' => '192.0.2.8', 'api_key_hash' => 'config-api-test-token', 'is_active' => true,
        ]);

        return $user;
    }

    /** @param list<string> $abilities */
    private function token(User $user, array $abilities = ['management:read', 'management:write']): string
    {
        return $user->createToken('config-api-test', $abilities)->plainTextToken;
    }

    /** @return array<string, mixed> */
    private function document(): array
    {
        return [
            'version' => 1, 'team_id' => null, 'prune' => false,
            'groups' => [['key' => 'production', 'name' => 'Production']],
            'monitorings' => [[
                'key' => 'website', 'id' => null, 'groups' => ['production'],
                'name' => 'Website', 'type' => MonitoringType::HTTP->value,
                'target' => 'https://example.com', 'status' => MonitoringLifecycleStatus::ACTIVE->value,
                'timeout' => 5, 'http_method' => 'get', 'expected_http_statuses' => '200-299',
                'preferred_location' => 'config-api', 'preferred_locations' => ['config-api'],
                'notification_on_failure' => true, 'failure_confirmation_threshold' => 1,
                'ssl_expiry_warning_days' => 7,
            ]],
        ];
    }
}
