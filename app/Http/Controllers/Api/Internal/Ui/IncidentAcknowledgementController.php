<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Actions\Incidents\AcknowledgeIncident;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\IncidentDiagnosisAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IncidentAcknowledgementController extends Controller
{
    public function __invoke(
        Request $request,
        string $incident,
        IncidentDiagnosisAccessService $access,
        AcknowledgeIncident $acknowledgeIncident,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $model = $access->findVisible($user, $incident);
        $acknowledgeIncident->executeForNotifiedTeamMember($model, $user);

        return response()->json(['data' => ['acknowledged_at' => $model->refresh()->acknowledged_at?->toIso8601String()]]);
    }
}
