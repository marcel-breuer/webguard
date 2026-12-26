<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Http\Resources\External\MobileIncidentWorkspaceResource;
use App\Models\User;
use App\Services\IncidentDiagnosisAccessService;
use App\Services\IncidentTimelineService;
use App\Support\DemoSandboxPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IncidentWorkspaceController extends Controller
{
    public function __construct(
        private readonly IncidentDiagnosisAccessService $incidentDiagnosisAccessService,
        private readonly IncidentTimelineService $incidentTimelineService,
    ) {}

    public function show(Request $request, string $incident): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $model = $this->incidentDiagnosisAccessService->findVisible($user, $incident);
        $model->load(['monitoring.team', 'updates', 'followUps.assignedUser', 'timelineEvents', 'acknowledgedBy', 'escalationPolicy.steps']);

        $data = (new MobileIncidentWorkspaceResource($model, $this->incidentTimelineService))->resolve($request);
        if ($user->isDemo()) {
            $data['acknowledgement']['can_acknowledge'] = app(DemoSandboxPolicy::class)->allows($user, 'app.incidents.acknowledge')
                && $model->monitoring->user_id === $user->id
                && $model->monitoring->team_id === null
                && $model->up_at === null
                && $model->acknowledged_at === null;
        }

        return response()->json(['data' => $data]);
    }
}
