<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Actions\Incidents\AcknowledgeIncident;
use App\Http\Controllers\Controller;
use App\Models\MobileMaintenanceOperation;
use App\Models\User;
use App\Services\IncidentDiagnosisAccessService;
use App\Support\DemoSandboxPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
        abort_if($user->isDemo() && ! app(DemoSandboxPolicy::class)->allows($user, $request->route()?->getName()), 403);
        $model = $access->findVisible($user, $incident);
        abort_if($user->isDemo() && ($model->monitoring->user_id !== $user->id || $model->monitoring->team_id !== null), 403);
        $previous = [
            'next_escalation_at' => $model->next_escalation_at?->toIso8601String(),
            'escalation_stopped_at' => $model->escalation_stopped_at?->toIso8601String(),
        ];
        DB::transaction(function () use ($model, $user, $acknowledgeIncident, $previous): void {
            $changed = $acknowledgeIncident->executeForNotifiedTeamMember($model, $user);
            if ($user->isDemo() && $changed) {
                $key = 'demo-ack-' . (string) Str::ulid();
                MobileMaintenanceOperation::query()->create([
                    'user_id' => $user->id,
                    'idempotency_key' => $key,
                    'fingerprint' => hash('sha256', $key),
                    'operation' => 'acknowledge',
                    'result' => ['incident_id' => $model->id, ...$previous],
                ]);
            }
        });

        return response()->json(['data' => ['acknowledged_at' => $model->refresh()->acknowledged_at?->toIso8601String()]]);
    }
}
