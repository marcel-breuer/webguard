<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\MonitoringDomainResult;
use App\Models\MonitoringResponse;
use App\Models\MonitoringSslResult;
use App\Services\InstanceCallbackIdempotencyService;
use App\Services\MonitoringCheckIntervalService;
use App\Services\MonitoringObservationTimeService;
use App\Support\StorageTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MonitoringController extends Controller
{
    public function storeResponse(
        Request $request,
        MonitoringCheckIntervalService $monitoringCheckIntervalService,
        InstanceCallbackIdempotencyService $instanceCallbackIdempotencyService,
        MonitoringObservationTimeService $monitoringObservationTimeService
    ): JsonResponse {
        $validated = $request->validate([
            'monitoring_id' => ['required', 'exists:monitorings,id'],
            'status' => ['nullable', Rule::enum(MonitoringStatus::class)],
            'http_status_code' => ['nullable', 'integer', 'between:100,599'],
            'response_time' => ['nullable', 'numeric', 'min:0'],
            'check_interval_seconds' => ['nullable', 'integer', 'min:60', 'max:65535'],
            'reported_at' => ['nullable', 'date'],
            'observation' => ['nullable', 'array'],
            'observation.observed_at' => ['nullable', 'date'],
            'observation.keyword_matched' => ['nullable', 'boolean'],
            'vital_values' => ['nullable', 'array'],
            'vital_values.transport_succeeded' => ['nullable', 'boolean'],
            'vital_values.connection_succeeded' => ['nullable', 'boolean'],
            'vital_values.heartbeat_received' => ['nullable', 'boolean'],
            'vital_values.heartbeat_overdue' => ['nullable', 'boolean'],
            'vital_values.observed_values' => ['nullable', 'array'],
            'vital_values.observed_values.*' => ['string', 'max:1024'],
            'vital_values.failure_reason' => ['nullable', 'string', 'max:1024'],
        ]);

        if (! $this->isMonitoringAllowedForInstance($request, $validated['monitoring_id'])) {
            return response()->json(['message' => 'Unauthorized monitoring'], 403);
        }

        /** @var Monitoring $monitoring */
        $monitoring = Monitoring::query()->findOrFail($validated['monitoring_id']);

        $keywordMatched = $validated['observation']['keyword_matched'] ?? null;

        if ($monitoring->type === MonitoringType::KEYWORD && $keywordMatched !== null) {
            $validated['vital_values']['keyword_matched'] = (bool) $keywordMatched;
        }

        if (! isset($validated['status']) && ! isset($validated['http_status_code']) && ! isset($validated['vital_values'])) {
            return response()->json([
                'message' => 'Provide raw monitoring evidence or the legacy status during the compatibility period.',
            ], 422);
        }

        $validated['location_code'] = (string) $request->attributes->get('authenticated_instance_code');
        $validated['check_interval_seconds'] ??= $monitoringCheckIntervalService->secondsFor($monitoring);
        $validated['observed_at'] = $monitoringObservationTimeService->correct($validated['reported_at'] ?? null, $validated['observation']['observed_at'] ?? null);
        unset($validated['reported_at'], $validated['observation']);

        return $instanceCallbackIdempotencyService->execute($request, 'monitoring-responses', function () use ($validated): JsonResponse {
            MonitoringResponse::query()->create($validated);

            return response()->json(['message' => 'Monitoring response stored successfully.']);
        });
    }

    public function storeIncident(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'monitoring_id' => ['required', 'exists:monitorings,id'],
            'down_at' => ['required', 'date'],
        ]);
        $validated['down_at'] = StorageTime::convert($validated['down_at']);

        if (! $this->isMonitoringAllowedForInstance($request, $validated['monitoring_id'])) {
            return response()->json(['message' => 'Unauthorized monitoring'], 403);
        }

        /** @var Monitoring $monitoring */
        $monitoring = Monitoring::query()->findOrFail($validated['monitoring_id']);

        if (count($monitoring->preferredLocationCodes()) > 1) {
            return response()->json(['message' => 'Incident state is managed by regional consensus.']);
        }

        Incident::query()->firstOrCreate(['monitoring_id' => $validated['monitoring_id'], 'up_at' => null], $validated);

        return response()->json(['message' => 'Incident stored successfully.']);
    }

    public function updateIncident(Request $request, Monitoring $monitoring): JsonResponse
    {
        if (! $this->isMonitoringAllowedForInstance($request, $monitoring->id)) {
            return response()->json(['message' => 'Unauthorized monitoring'], 403);
        }

        $validated = $request->validate([
            'up_at' => ['required', 'date'],
        ]);
        $validated['up_at'] = StorageTime::convert($validated['up_at']);

        if (count($monitoring->preferredLocationCodes()) > 1) {
            return response()->json(['message' => 'Incident state is managed by regional consensus.']);
        }

        $incident = Incident::query()->where('monitoring_id', $monitoring->id)
            ->whereNull('up_at')
            ->first();

        if (! $incident) {
            return response()->json(['message' => 'No open incident found for this monitoring.'], 404);
        }

        $incident->update($validated);

        return response()->json(['message' => 'Incident updated successfully.']);
    }

    public function storeSsl(Request $request, InstanceCallbackIdempotencyService $instanceCallbackIdempotencyService): JsonResponse
    {
        $validated = $request->validate([
            'monitoring_id' => ['required', 'exists:monitorings,id'],
            'is_valid' => ['required', 'boolean'],
            'expires_at' => ['nullable', 'date'],
            'issuer' => ['nullable', 'string'],
            'issued_at' => ['nullable', 'date'],
            'reported_at' => ['nullable', 'date'],
        ]);
        foreach (['expires_at', 'issued_at'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = StorageTime::convert($validated[$field]);
            }
        }

        if (! $this->isMonitoringAllowedForInstance($request, $validated['monitoring_id'])) {
            return response()->json(['message' => 'Unauthorized monitoring'], 403);
        }

        return $instanceCallbackIdempotencyService->execute($request, 'ssl-results', function () use ($validated): JsonResponse {
            try {
                MonitoringSslResult::query()->updateOrCreate(['monitoring_id' => $validated['monitoring_id']], $validated);
            } catch (UniqueConstraintViolationException) {
                MonitoringSslResult::query()->updateOrCreate(['monitoring_id' => $validated['monitoring_id']], $validated);
            }

            return response()->json(['message' => 'SSL result stored successfully.']);
        });
    }

    public function storeDomain(Request $request, InstanceCallbackIdempotencyService $instanceCallbackIdempotencyService): JsonResponse
    {
        $validated = $request->validate([
            'monitoring_id' => ['required', Rule::exists('monitorings', 'id')->where('type', MonitoringType::DOMAIN_EXPIRATION->value)],
            'is_valid' => ['required', 'boolean'],
            'expires_at' => ['nullable', 'date'],
            'registrar' => ['nullable', 'string', 'max:255'],
            'checked_at' => ['nullable', 'date'],
            'reported_at' => ['nullable', 'date'],
        ]);
        foreach (['expires_at', 'checked_at'] as $field) {
            if (array_key_exists($field, $validated)) {
                $validated[$field] = StorageTime::convert($validated[$field]);
            }
        }

        if (! $this->isMonitoringAllowedForInstance($request, $validated['monitoring_id'])) {
            return response()->json(['message' => 'Unauthorized monitoring'], 403);
        }

        return $instanceCallbackIdempotencyService->execute($request, 'domain-results', function () use ($validated): JsonResponse {
            MonitoringDomainResult::query()->updateOrCreate(['monitoring_id' => $validated['monitoring_id']], $validated);

            return response()->json(['message' => 'Domain expiration result stored successfully.']);
        });
    }

    private function isMonitoringAllowedForInstance(Request $request, string $monitoringId): bool
    {
        $instanceCode = (string) $request->attributes->get('authenticated_instance_code');

        if ($instanceCode === '') {
            return false;
        }

        return Monitoring::query()
            ->where('id', $monitoringId)
            ->assignedToLocation($instanceCode)
            ->exists();
    }
}
