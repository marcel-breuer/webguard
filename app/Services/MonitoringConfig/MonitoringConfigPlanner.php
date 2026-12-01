<?php

declare(strict_types=1);

namespace App\Services\MonitoringConfig;

use App\Enums\MonitoringType;
use App\Http\Requests\MonitoringRequest;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\Team;
use App\Models\User;
use App\Services\MonitoringCheckIntervalService;
use App\Support\MonitoringPayload;
use BackedEnum;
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
        $operations = [];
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
            unset($data['key'], $data['id'], $data['groups']);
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
            $fields = $existing === null
                ? array_values(array_diff(array_keys($validated), ['group_ids', 'team_id']))
                : $this->changedFields($payload, $existing, $validated);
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
                'group_keys' => $monitoring['groups'], 'team_id' => $teamId,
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
            $left['type'] === 'monitoring_group' ? 0 : 1,
            $left['key'],
        ] <=> [
            $right['type'] === 'monitoring_group' ? 0 : 1,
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
