<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal;

use App\Enums\MonitoringType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Instance\MonitoringResource;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Services\MaintenanceWindowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class MonitoringListController extends Controller
{
    public function __construct(private readonly MaintenanceWindowService $maintenanceWindowService) {}

    public function __invoke(Request $request): JsonResponse|AnonymousResourceCollection
    {
        $authenticatedInstanceCode = (string) $request->attributes->get('authenticated_instance_code');
        $requestedLocation = (string) $request->query('location', '');

        if ($requestedLocation !== '' && $authenticatedInstanceCode !== '' && $requestedLocation !== $authenticatedInstanceCode) {
            return response()->json(['message' => 'Unauthorized location'], 403);
        }

        $validated = $request->validate([
            'location' => ['required', 'string', Rule::exists('server_instances', 'code')->where('is_active', true)],
            'type' => ['nullable', 'string', Rule::in(array_column(MonitoringType::cases(), 'value'))],
        ]);

        $location = $validated['location'];
        $type = $validated['type'] ?? null;

        $builder = Monitoring::query()
            ->where('status', 'active')
            ->assignedToLocation($location)
            ->with([
                'domainResult',
                'latestResponseResult',
            ]);

        if ($type) {
            $builder->where('type', $type);
        } else {
            $builder->whereNotIn('type', [
                MonitoringType::HEARTBEAT->value,
                MonitoringType::SERVER_HEALTH->value,
            ]);
        }

        $monitorings = $builder->get();

        // One grouped query instead of withMax(): the correlated subquery read every result row of every monitoring.
        $latestResponseAt = MonitoringResponse::query()
            ->whereIn('monitoring_id', $monitorings->modelKeys())
            ->where('location_code', $location)
            ->groupBy('monitoring_id')
            ->selectRaw('monitoring_id, max(created_at) as latest_at')
            ->toBase()
            ->pluck('latest_at', 'monitoring_id');

        foreach ($monitorings as $monitoring) {
            $monitoring->setAttribute('latest_response_at_for_location', $latestResponseAt->get($monitoring->id));
        }

        $this->maintenanceWindowService->loadForMonitorings($monitorings);

        return MonitoringResource::collection($monitorings);
    }
}
