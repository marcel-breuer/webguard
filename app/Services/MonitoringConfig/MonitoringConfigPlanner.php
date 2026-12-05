<?php

declare(strict_types=1);

namespace App\Services\MonitoringConfig;

use App\Enums\MonitoringType;
use App\Enums\NotificationChannel;
use App\Http\Requests\MonitoringRequest;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\Team;
use App\Models\User;
use App\Services\MonitoringCheckIntervalService;
use App\Support\MonitoringPayload;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MonitoringConfigPlanner
{
    /**
     * @param  array<string, mixed>  $document
     * @return array{summary: array<string, int>, changes: list<array<string, mixed>>, operations: list<array<string, mixed>>}
     */
    public function plan(array $document, User $user): array
    {
        $document['team_id'] ??= null;
        $document['prune'] ??= false;
        $document['groups'] ??= [];
        $document['monitorings'] ??= [];
        $document['policies'] ??= [];
        $teamId = $document['team_id'] === null ? null : (string) $document['team_id'];
        /** @var Team|null $team */
        $team = null;

        if ($teamId !== null) {
            $team = Team::query()->administeredBy($user)->whereKey($teamId)->first();
            if ($team === null) {
                throw ValidationException::withMessages(['team_id' => [__('api.config.team_not_manageable')]]);
            }
            if ($document['groups'] !== []) {
                throw ValidationException::withMessages(['groups' => [__('api.config.team_groups_unsupported')]]);
            }
            foreach ($document['monitorings'] as $index => $monitoring) {
                if (($monitoring['groups'] ?? []) !== []) {
                    throw ValidationException::withMessages(["monitorings.{$index}.groups" => [__('api.config.team_groups_unsupported')]]);
                }
            }
        }

        $policyDocuments = array_values($document['policies']);
        if ($team === null && $policyDocuments !== []) {
            throw ValidationException::withMessages(['policies' => [__('api.config.invalid_escalation_policy')]]);
        }
        $teamPolicies = $team?->escalationPolicies()->with('steps')->get() ?? new \Illuminate\Database\Eloquent\Collection();
        $policyIds = $teamPolicies->modelKeys();
        $policyKeyIds = [];
        $policyKeys = [];
        $policyOperations = [];
        foreach ($policyDocuments as $index => $policyDocument) {
            $key = $policyDocument['key'];
            if (isset($policyKeys[$key])) {
                throw ValidationException::withMessages(["policies.{$index}.key" => [__('api.config.invalid_escalation_policy')]]);
            }
            $policyKeys[$key] = true;
            $existingByKey = $teamPolicies->firstWhere('config_key', $key);
            $existingById = isset($policyDocument['id']) ? $teamPolicies->firstWhere('id', $policyDocument['id']) : null;
            if (isset($policyDocument['id']) && $existingById === null) {
                throw ValidationException::withMessages(["policies.{$index}.id" => [__('api.config.invalid_escalation_policy')]]);
            }
            if ($existingByKey !== null && $existingById !== null && $existingByKey->id !== $existingById->id) {
                throw ValidationException::withMessages(["policies.{$index}.id" => [__('api.config.invalid_escalation_policy')]]);
            }
            $existing = $existingByKey ?? $existingById;
            $policyKeyIds[$key] = $existing?->id;
            $steps = array_map(static fn (array $step): array => [
                'delay_minutes' => (int) $step['delay_minutes'],
                'target_type' => $step['target_type'],
                'target_user_id' => $step['target_user_id'] ?? null,
                'target_schedule_id' => $step['target_schedule_id'] ?? null,
                'channel' => $step['channel'] ?? null,
            ], array_values($policyDocument['steps']));
            foreach ($steps as $stepIndex => $step) {
                $path = "policies.{$index}.steps.{$stepIndex}";
                if ($step['target_type'] === 'user' && blank($step['target_user_id'])) {
                    throw ValidationException::withMessages(["{$path}.target_user_id" => [__('api.config.invalid_policy_step')]]);
                }
                if ($step['target_user_id'] !== null && ! DB::table('team_memberships')->where('team_id', $team->id)->where('user_id', $step['target_user_id'])->exists()) {
                    throw ValidationException::withMessages(["{$path}.target_user_id" => [__('api.config.invalid_policy_step')]]);
                }
                if ($step['target_type'] === 'on_call' && blank($step['target_schedule_id'])) {
                    throw ValidationException::withMessages(["{$path}.target_schedule_id" => [__('api.config.invalid_policy_step')]]);
                }
                if ($step['target_schedule_id'] !== null && ! $team->onCallSchedules()->whereKey($step['target_schedule_id'])->exists()) {
                    throw ValidationException::withMessages(["{$path}.target_schedule_id" => [__('api.config.invalid_policy_step')]]);
                }
                if ($step['target_type'] === 'team_channel' && blank($step['channel'])) {
                    throw ValidationException::withMessages(["{$path}.channel" => [__('api.config.invalid_policy_step')]]);
                }
                if ($step['channel'] !== null && ! in_array($step['channel'], NotificationChannel::values(), true)) {
                    throw ValidationException::withMessages(["{$path}.channel" => [__('api.config.invalid_policy_step')]]);
                }
            }
            $currentSteps = $existing?->steps->map(static fn ($step): array => [
                'delay_minutes' => (int) $step->delay_minutes,
                'target_type' => $step->target_type,
                'target_user_id' => $step->target_user_id,
                'target_schedule_id' => $step->target_schedule_id,
                'channel' => $step->channel,
            ])->values()->all();
            $fields = $existing === null ? ['name', 'repeat_count', 'steps'] : array_values(array_filter([
                $existing->name !== $policyDocument['name'] ? 'name' : null,
                $existing->config_key !== $key ? 'config_key' : null,
                (int) $existing->repeat_count !== (int) $policyDocument['repeat_count'] ? 'repeat_count' : null,
                $currentSteps !== $steps ? 'steps' : null,
            ]));
            if ($existing !== null && array_diff($fields, ['config_key']) !== []
                && DB::table('incident_escalations')->whereIn('escalation_policy_step_id', $existing->steps()->select('id'))->exists()) {
                throw ValidationException::withMessages(["policies.{$index}" => [__('api.config.policy_has_history')]]);
            }
            $policyOperations[] = [
                'action' => $existing === null ? 'create' : ($fields === [] ? 'unchanged' : 'update'),
                'type' => 'escalation_policy', 'key' => $key, 'id' => $existing?->id, 'fields' => $fields,
                'payload' => ['name' => $policyDocument['name'], 'repeat_count' => $policyDocument['repeat_count'], 'config_key' => $key], 'steps' => $steps,
                'team_id' => $team->id,
            ];
        }
        $resolvePolicyReference = static function (array $row, string $keyField, string $idField, string $path) use ($policyKeyIds, $policyIds): array {
            $key = $row[$keyField] ?? null;
            $id = $row[$idField] ?? null;
            $keyError = $path === '' ? $keyField : "{$path}.{$keyField}";
            $idError = $path === '' ? $idField : "{$path}.{$idField}";
            if ($key !== null && ! array_key_exists($key, $policyKeyIds)) {
                throw ValidationException::withMessages([$keyError => [__('api.config.invalid_escalation_policy')]]);
            }
            if ($id !== null && ! in_array((string) $id, array_map('strval', $policyIds), true)) {
                throw ValidationException::withMessages([$idError => [__('api.config.invalid_escalation_policy')]]);
            }
            if ($key !== null && $id !== null && $policyKeyIds[$key] !== null && (string) $policyKeyIds[$key] !== (string) $id) {
                throw ValidationException::withMessages([$keyError => [__('api.config.invalid_escalation_policy')]]);
            }

            return ['key' => $key, 'id' => $key !== null ? $policyKeyIds[$key] : $id];
        };
        $defaultPolicyReference = $resolvePolicyReference($document, 'default_escalation_policy_key', 'default_escalation_policy_id', '');
        foreach ($document['monitorings'] as $index => $monitoring) {
            $resolvePolicyReference($monitoring, 'escalation_policy_key', 'escalation_policy_id', "monitorings.{$index}");
        }

        /** @var list<array{key: string, name: string, id?: string|null}> $groupDocuments */
        $groupDocuments = array_values($document['groups']);
        /** @var list<array<string, mixed>> $monitoringDocuments */
        $monitoringDocuments = array_values($document['monitorings']);
        $groupDocs = collect($groupDocuments);
        $monitoringDocs = collect($monitoringDocuments)->map(static function (array $monitoring): array {
            $monitoring['groups'] ??= [];

            return $monitoring;
        });
        $groupKeys = $groupDocs->pluck('key')->all();
        $documentGroupIds = $groupDocs->filter(fn (array $group): bool => isset($group['id']))
            ->mapWithKeys(fn (array $group): array => [$group['id'] => $group['key']]);

        foreach ($monitoringDocs as $index => $monitoring) {
            foreach ($monitoring['groups'] as $groupKey) {
                if (! in_array($groupKey, $groupKeys, true)) {
                    throw ValidationException::withMessages(["monitorings.{$index}.groups" => [__('api.config.unknown_group_key', ['key' => $groupKey])]]);
                }
            }
        }

        /** @var \Illuminate\Database\Eloquent\Collection<int, MonitoringGroup> $groups */
        $groups = $team === null ? $user->monitoringGroups()->get() : new \Illuminate\Database\Eloquent\Collection();
        /** @var \Illuminate\Database\Eloquent\Collection<int, Monitoring> $monitorings */
        $monitorings = $team === null
            ? $user->monitorings()->whereNull('team_id')->get()
            : $team->monitorings()->with('groups')->get()->filter(fn (Monitoring $monitoring): bool => $monitoring->isManageableBy($user));
        if ($team === null) {
            $monitorings->load('groups');
        }
        $operations = $policyOperations;
        if ($team !== null && (array_key_exists('default_escalation_policy_id', $document) || array_key_exists('default_escalation_policy_key', $document))) {
            $fields = $defaultPolicyReference['key'] !== null && $defaultPolicyReference['id'] === null
                || (string) $team->default_escalation_policy_id !== (string) $defaultPolicyReference['id']
                ? ['default_escalation_policy_id'] : [];
            $operations[] = [
                'action' => $fields === [] ? 'unchanged' : 'update',
                'type' => 'team', 'key' => 'team', 'id' => $team->id, 'fields' => $fields,
                'payload' => ['default_escalation_policy_id' => $defaultPolicyReference['id']], 'policy_key' => $defaultPolicyReference['key'],
            ];
        }
        $documentGroupKeys = [];
        $documentMonitoringKeys = [];

        foreach ($groupDocs->sortBy('key') as $group) {
            $key = $group['key'];
            $documentGroupKeys[] = $key;
            $existing = null;
            foreach ($groups as $groupCandidate) {
                if ($groupCandidate->config_key === $key) {
                    $existing = $groupCandidate;
                    break;
                }
            }
            if (isset($group['id'])) {
                $adopted = $groups->firstWhere('id', $group['id']);
                if (! $adopted || ($adopted->config_key !== null && $adopted->config_key !== $key)
                    || ($existing !== null && $existing->id !== $adopted->id)) {
                    throw ValidationException::withMessages(["groups.{$groupDocs->search(fn (array $item): bool => $item['key'] === $key)}.id" => [__('api.config.invalid_group')]]);
                }
                $existing = $adopted;
            }
            $fields = $existing === null ? ['name'] : ($existing->name === $group['name'] ? [] : ['name']);
            if ($existing !== null && $existing->config_key === null) {
                $fields[] = 'config_key';
            }
            $operations[] = [
                'action' => $existing === null ? 'create' : ($fields === [] ? 'unchanged' : 'update'),
                'type' => 'monitoring_group', 'key' => $key, 'id' => $existing?->id,
                'fields' => $fields, 'payload' => ['name' => $group['name'], 'config_key' => $key],
            ];
        }

        foreach ($monitoringDocs as $index => $monitoring) {
            $key = $monitoring['key'];
            $documentMonitoringKeys[] = $key;
            $data = $monitoring;
            $policyReference = $resolvePolicyReference($monitoring, 'escalation_policy_key', 'escalation_policy_id', "monitorings.{$index}");
            $escalationPolicyId = $policyReference['id'];
            unset($data['key'], $data['id'], $data['groups'], $data['escalation_policy_id'], $data['escalation_policy_key']);
            $data['group_ids'] = $groups->whereIn('config_key', $monitoring['groups'])->pluck('id')->all();

            $request = MonitoringRequest::create('/api/config/monitoring', 'POST', $data);
            $request->setContainer(app());
            $request->setUserResolver(fn (): User => $user);
            $request->merge($data);
            $inputNormalizer = new \App\Http\Requests\Monitoring\MonitoringInputNormalizer($request);
            $normalized = $inputNormalizer->normalize();
            $request->merge($normalized);
            $validator = Validator::make(array_replace($data, $normalized), $request->rules(), $request->messages());
            if ($validator->fails()) {
                $errors = [];
                foreach ($validator->errors()->messages() as $field => $messages) {
                    $errors["monitorings.{$index}.{$field}"] = $messages;
                }
                throw ValidationException::withMessages($errors);
            }

            $validated = $validator->validated();
            unset($validated['team_id'], $validated['group_ids']);
            $existing = null;
            foreach ($monitorings as $monitoringCandidate) {
                if ($monitoringCandidate->config_key === $key) {
                    $existing = $monitoringCandidate;
                    break;
                }
            }
            if (isset($monitoring['id'])) {
                /** @var Monitoring|null $adopted */
                $adopted = $monitorings->firstWhere('id', $monitoring['id']);
                if (! $adopted || ($adopted->config_key !== null && $adopted->config_key !== $key)
                    || ($existing !== null && $existing->id !== $adopted->id)) {
                    throw ValidationException::withMessages(["monitorings.{$index}.id" => [__('api.config.invalid_monitoring')]]);
                }
                $existing = $adopted;
            }

            $payload = $existing === null
                ? MonitoringPayload::prepareStore($validated)
                : MonitoringPayload::prepareUpdate($validated, $existing);
            $payload['config_key'] = $key;
            $policyReferenceChanged = false;
            if (array_key_exists('escalation_policy_id', $monitoring)) {
                $payload['escalation_policy_id'] = $escalationPolicyId;
                $policyReferenceChanged = $existing === null || ($policyReference['key'] !== null && $escalationPolicyId === null)
                    || (string) $existing->escalation_policy_id !== (string) $escalationPolicyId;
            }
            $fields = $existing === null
                ? array_values(array_diff(array_keys($validated), ['group_ids', 'team_id']))
                : $this->changedFields($payload, $existing, $validated);
            if ($policyReferenceChanged) {
                $fields[] = 'escalation_policy_id';
            }
            $currentGroupKeys = $existing?->groups->where('user_id', $user->id)->map(
                static fn (MonitoringGroup $group): string => $group->config_key ?? $documentGroupIds->get($group->id, "unkeyed:{$group->id}")
            )->all() ?? [];
            sort($currentGroupKeys);
            $targetGroupKeys = $monitoring['groups'];
            sort($targetGroupKeys);
            if ($existing !== null && $currentGroupKeys !== $targetGroupKeys) {
                $fields[] = 'groups';
            }
            if ($existing !== null && $existing->config_key === null) {
                $fields[] = 'config_key';
            }
            $operations[] = [
                'action' => $existing === null ? 'create' : ($fields === [] ? 'unchanged' : 'update'),
                'type' => 'monitoring', 'key' => $key, 'id' => $existing?->id,
                'fields' => array_values(array_unique($fields)), 'payload' => $payload,
                'group_keys' => $monitoring['groups'], 'team_id' => $teamId, 'policy_key' => $policyReference['key'],
            ];
        }

        if ($document['prune']) {
            foreach ($groups as $group) {
                $key = $group->config_key;
                if ($key !== null && $key !== '' && ! in_array($key, $documentGroupKeys, true)) {
                    $operations[] = ['action' => 'delete', 'type' => 'monitoring_group', 'key' => $key, 'id' => $group->id, 'fields' => [], 'model' => $group];
                }
            }
            foreach ($monitorings as $monitoring) {
                $key = $monitoring->config_key;
                if ($key !== null && $key !== '' && ! in_array($key, $documentMonitoringKeys, true)) {
                    $operations[] = ['action' => 'delete', 'type' => 'monitoring', 'key' => $key, 'id' => $monitoring->id, 'fields' => [], 'model' => $monitoring];
                }
            }
        }

        usort($operations, static fn (array $left, array $right): int => [
            $left['type'] === 'escalation_policy' ? 0 : ($left['type'] === 'team' ? 1 : ($left['type'] === 'monitoring_group' ? 2 : 3)),
            $left['key'],
        ] <=> [
            $right['type'] === 'escalation_policy' ? 0 : ($right['type'] === 'team' ? 1 : ($right['type'] === 'monitoring_group' ? 2 : 3)),
            $right['key'],
        ]);

        $actions = ['create', 'update', 'delete', 'unchanged'];
        $summary = array_fill_keys($actions, 0);
        foreach ($operations as $operation) {
            $summary[$operation['action']]++;
        }

        $currentCount = $team === null ? $user->monitorings()->whereNull('team_id')->count() : 0;
        $deletes = collect($operations)->where('action', 'delete')->where('type', 'monitoring')->count();
        $creates = collect($operations)->where('action', 'create')->where('type', 'monitoring')->count();
        $monitoringLimit = $team === null ? $user->package()->firstOrFail()->monitoring_limit : PHP_INT_MAX;
        if ($currentCount - $deletes + $creates > $monitoringLimit) {
            throw ValidationException::withMessages(['monitorings' => [__('monitoring.messages.limit_reached')]]);
        }

        return ['summary' => $summary, 'changes' => array_map(fn (array $op): array => array_intersect_key($op, array_flip(['action', 'type', 'key', 'id', 'fields'])), $operations), 'operations' => $operations];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $validated
     * @return list<string>
     */
    private function changedFields(array $payload, Monitoring $monitoring, array $validated): array
    {
        $fields = [];
        $fieldsToCompare = array_keys($validated);
        if ($monitoring->type !== MonitoringType::HEARTBEAT) {
            $fieldsToCompare = array_diff($fieldsToCompare, ['heartbeat_grace_minutes']);
        }
        foreach ($fieldsToCompare as $field) {
            if ($field === 'check_interval_minutes'
                && $monitoring->getAttribute($field) === null
                && ($payload[$field] ?? null) === MonitoringCheckIntervalService::DEFAULT_WEBSITE_INTERVAL_MINUTES) {
                continue;
            }
            if ($this->normalize($payload[$field] ?? null) !== $this->normalize($monitoring->getAttribute($field))) {
                if ($field === 'notification_channels'
                    && ($payload[$field] ?? []) === []
                    && $monitoring->getAttribute($field) === null) {
                    continue;
                }
                $fields[] = $field;
            }
        }

        return $fields;
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }
        if (! is_array($value)) {
            return $value;
        }
        foreach ($value as &$item) {
            $item = $this->normalize($item);
        }
        unset($item);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
