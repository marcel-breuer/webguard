<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\Actions\Incidents\AcknowledgeIncident;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Mobile\MobileAcknowledgeIncidentRequest;
use App\Http\Resources\External\MobileIncidentWorkspaceResource;
use App\Models\User;
use App\Services\IncidentDiagnosisAccessService;
use App\Services\IncidentTimelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileIncidentController extends Controller
{
    public function __construct(
        private readonly IncidentDiagnosisAccessService $incidentDiagnosisAccessService,
        private readonly IncidentTimelineService $incidentTimelineService,
    ) {}

    public function open(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $incidents = $this->incidentDiagnosisAccessService->listOpen($user, 50);

        return response()->json([
            'data' => $incidents
                ->map(fn ($incident): array => $this->incidentDiagnosisAccessService->payload($incident))
                ->values()
                ->all(),
        ]);
    }

    public function show(Request $request, string $incident): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->incidentDiagnosisAccessService->findVisible($user, $incident);
        $model->load(['monitoring.team', 'updates', 'followUps.assignedUser', 'timelineEvents', 'acknowledgedBy', 'escalationPolicy.steps']);

        return response()->json([
            'data' => (new MobileIncidentWorkspaceResource($model, $this->incidentTimelineService))->resolve($request),
        ]);
    }

    public function acknowledge(
        MobileAcknowledgeIncidentRequest $request,
        string $incident,
        AcknowledgeIncident $acknowledgeIncident,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $model = $this->incidentDiagnosisAccessService->findVisible($user, $incident);
        $acknowledgeIncident->executeForNotifiedTeamMember($model, $user);

        return response()->json([
            'data' => [
                'acknowledged_at' => $model->refresh()->acknowledged_at?->toIso8601String(),
            ],
        ]);
    }
}
