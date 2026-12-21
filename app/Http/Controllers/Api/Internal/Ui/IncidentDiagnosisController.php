<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\IncidentDiagnosisAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IncidentDiagnosisController extends Controller
{
    private const int OPEN_INCIDENT_LIMIT = 50;

    public function __construct(private readonly IncidentDiagnosisAccessService $incidentDiagnosisAccessService) {}

    public function open(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $incidents = $this->incidentDiagnosisAccessService->listOpen($user, self::OPEN_INCIDENT_LIMIT);

        return response()->json([
            'data' => $incidents
                ->map(fn ($incident): array => $this->incidentDiagnosisAccessService->payload($incident))
                ->values()
                ->all(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'state' => ['sometimes', 'in:open,resolved,all'],
            'monitoring_id' => ['sometimes', 'string', 'exists:monitorings,id'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $state = $validated['state'] ?? 'open';
        $incidents = $this->incidentDiagnosisAccessService->list($user, $state, $validated);

        return response()->json(['data' => $incidents->through(fn ($incident): array => [
            'id' => $incident->id,
            'monitoring_id' => $incident->monitoring_id,
            'monitoring_name' => $incident->monitoring->name,
            'status' => $incident->up_at === null ? 'open' : 'resolved',
            'started_at' => $incident->down_at?->toIso8601String(),
            'resolved_at' => $incident->up_at?->toIso8601String(),
            'severity' => $incident->severity?->value,
            'diagnosis_summary' => $this->incidentDiagnosisAccessService->payload($incident)['diagnosis']['summary'] ?? null,
        ])]);
    }

    public function show(Request $request, string $incident): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->incidentDiagnosisAccessService->findVisible($user, $incident);

        return response()->json(['data' => $this->incidentDiagnosisAccessService->payloadWithBackfill($model)]);
    }

    public function recompute(Request $request, string $incident): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $model = $this->incidentDiagnosisAccessService->findVisible($user, $incident);

        return response()->json(['data' => $this->incidentDiagnosisAccessService->recompute($model)]);
    }
}
