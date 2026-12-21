<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MonitoringImportConfirmRequest;
use App\Http\Requests\MonitoringImportPreviewRequest;
use App\Models\User;
use App\Services\Import\BetterStackImportParser;
use App\Services\Import\UptimeRobotImportParser;
use App\Services\MonitoringConfig\MonitoringConfigApplier;
use App\Services\MonitoringConfig\MonitoringConfigPlanner;
use App\Services\Monitorings\MonitoringGroupAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MonitoringImportController extends Controller
{
    public function preview(
        MonitoringImportPreviewRequest $request,
        UptimeRobotImportParser $uptimeRobot,
        BetterStackImportParser $betterStack,
        MonitoringConfigPlanner $planner,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $file = $request->file('file');
        $contents = $file->get();
        if (! is_string($contents) || strlen($contents) > 1024 * 1024) {
            throw ValidationException::withMessages(['file' => ['The import file is invalid or exceeds 1 MiB.']]);
        }
        $rows = $this->decode($contents, strtolower($file->getClientOriginalExtension()));
        $parsed = $request->string('provider')->toString() === 'uptimerobot'
            ? $uptimeRobot->parse($rows)
            : $betterStack->parse($rows);
        $document = ['version' => 1, 'team_id' => null, 'prune' => false, 'groups' => [], 'monitorings' => $parsed['monitorings']];
        $plan = $planner->plan($document, $user);
        $runKey = (string) Str::uuid();
        Cache::put($this->cacheKey($user, $runKey), ['document' => $document, 'unsupported' => $parsed['unsupported']], now()->addMinutes(30));

        return response()->json(['data' => [
            'run_key' => $runKey, 'summary' => $plan['summary'], 'changes' => $plan['changes'],
            'unsupported' => $parsed['unsupported'],
        ]]);
    }

    public function confirm(
        MonitoringImportConfirmRequest $request,
        MonitoringConfigApplier $applier,
        MonitoringGroupAssignmentService $assignmentService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $key = $this->cacheKey($user, $request->string('run_key')->toString());
        $resultKey = $key.':result';
        if (Cache::has($resultKey)) {
            return response()->json(['data' => Cache::get($resultKey)]);
        }
        $pending = Cache::get($key);
        if (! is_array($pending) || ! is_array($pending['document'] ?? null)) {
            throw ValidationException::withMessages(['run_key' => ['This import preview has expired. Upload the file again.']]);
        }
        $result = $applier->apply($pending['document'], $user, $assignmentService);
        $response = [
            'run_key' => $request->string('run_key')->toString(), 'applied' => true,
            'results' => array_map(static fn (array $change): array => [
                'key' => $change['key'] ?? null,
                'status' => in_array($change['action'] ?? null, ['create', 'update'], true) ? 'applied' : ($change['action'] ?? 'unchanged'),
                'id' => $change['id'] ?? null,
            ], $result['changes']),
            'unsupported' => $pending['unsupported'],
        ];
        Cache::put($resultKey, $response, now()->addDay());
        Cache::forget($key);

        return response()->json(['data' => $response]);
    }

    /** @return list<array<string, mixed>> */
    private function decode(string $contents, string $extension): array
    {
        if ($extension === 'json' || str_starts_with(ltrim($contents), '[') || str_starts_with(ltrim($contents), '{')) {
            try {
                $decoded = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages(['file' => ['The JSON import file is invalid.']]);
            }
            $rows = is_array($decoded) && array_is_list($decoded) ? $decoded : (is_array($decoded) ? ($decoded['monitors'] ?? $decoded['data'] ?? null) : null);
        } else {
            $stream = fopen('php://temp', 'r+');
            if ($stream === false) {
                throw ValidationException::withMessages(['file' => ['The import file could not be read.']]);
            }
            fwrite($stream, $contents);
            rewind($stream);
            $headers = fgetcsv($stream);
            $rows = [];
            while (($values = fgetcsv($stream)) !== false) {
                if (is_array($headers) && count($headers) === count($values)) {
                    $normalizedHeaders = array_map(static fn (?string $header): string => trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '_', trim((string) $header))), '_'), $headers);
                    $rows[] = array_combine($normalizedHeaders, $values);
                }
            }
            fclose($stream);
        }
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > 500) {
            throw ValidationException::withMessages(['file' => ['The import must contain a list of at most 500 monitorings.']]);
        }
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages(['file' => ['Every imported item must be an object or CSV row.']]);
            }
        }

        return $rows;
    }

    private function cacheKey(User $user, string $runKey): string
    {
        return 'monitoring-import:'.$user->id.':'.$runKey;
    }
}
