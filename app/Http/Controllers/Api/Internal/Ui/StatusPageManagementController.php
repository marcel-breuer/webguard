<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Http\Controllers\Controller;
use App\Http\Requests\StatusPages\StatusPageRequest;
use App\Http\Resources\External\MobileStatusPageResource;
use App\Models\Monitoring;
use App\Models\MonitoringGroup;
use App\Models\StatusPage;
use App\Models\User;
use App\Services\MobileStatusPageWorkspaceService;
use App\Services\StatusPageManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\StatusPageLogoService;

class StatusPageManagementController extends Controller
{
    public function __construct(
        private readonly MobileStatusPageWorkspaceService $mobileStatusPageWorkspaceService,
        private readonly StatusPageManagementService $statusPageManagementService,
    ) {}

    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => [
                'monitorings' => Monitoring::query()
                    ->visibleTo($user)
                    ->orderBy('name')
                    ->get(['id', 'name', 'target'])
                    ->map(fn (Monitoring $monitoring): array => [
                        'id' => $monitoring->id,
                        'name' => $monitoring->name,
                        'target' => $monitoring->target,
                    ])
                    ->values()
                    ->all(),
                'monitoring_groups' => MonitoringGroup::query()
                    ->where('user_id', $user->id)
                    ->withCount('monitorings')
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (MonitoringGroup $monitoringGroup): array => [
                        'id' => $monitoringGroup->id,
                        'name' => $monitoringGroup->name,
                        'monitorings_count' => (int) $monitoringGroup->monitorings_count,
                    ])
                    ->values()
                    ->all(),
            ],
        ]);
    }

    public function store(StatusPageRequest $statusPageRequest): JsonResponse
    {
        /** @var User $user */
        $user = $statusPageRequest->user();
        abort_if($user->isDemo(), 403);

        /** @var array{name: string, description?: string|null, is_public: bool, auto_publish_incident_updates?: bool, components: list<array{name: string, description?: string|null, source_type: string, monitoring_group_id?: string|null, monitoring_ids?: list<string>}>} $attributes */
        $attributes = $statusPageRequest->validated();
        $statusPage = $this->statusPageManagementService->create($user, $attributes);

        return response()->json(['data' => $this->payload($user, $statusPage)], 201);
    }

    public function update(StatusPageRequest $statusPageRequest, string $statusPage): JsonResponse
    {
        /** @var User $user */
        $user = $statusPageRequest->user();
        abort_if($user->isDemo(), 403);

        $statusPageModel = $this->statusPageFor($user, $statusPage);
        /** @var array{name: string, description?: string|null, is_public: bool, auto_publish_incident_updates?: bool, components: list<array{name: string, description?: string|null, source_type: string, monitoring_group_id?: string|null, monitoring_ids?: list<string>}>} $attributes */
        $attributes = $statusPageRequest->validated();
        $this->statusPageManagementService->update($statusPageModel, $attributes);

        return response()->json(['data' => $this->payload($user, $statusPageModel)]);
    }

    public function destroy(Request $request, string $statusPage): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);

        $statusPageModel = $this->statusPageFor($user, $statusPage);
        app(StatusPageLogoService::class)->delete($statusPageModel->logo_path);
        $statusPageModel->delete();

        return response()->json(status: 204);
    }

    public function uploadLogo(Request $request, string $statusPage, StatusPageLogoService $logos): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $page = $this->statusPageFor($user, $statusPage);
        $validated = $request->validate([
            'logo' => ['required', 'file', 'max:512'],
            'logo_alt' => ['required', 'string', 'max:160'],
        ]);
        $path = $logos->store($request->file('logo'));
        $logos->delete($page->logo_path);
        $page->forceFill(['logo_path' => $path, 'logo_alt' => $validated['logo_alt']])->save();

        return response()->json(['data' => ['logo_url' => route('public-status-pages.logo', $page), 'logo_alt' => $page->logo_alt]]);
    }

    public function deleteLogo(Request $request, string $statusPage, StatusPageLogoService $logos): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_if($user->isDemo(), 403);
        $page = $this->statusPageFor($user, $statusPage);
        $logos->delete($page->logo_path);
        $page->forceFill(['logo_path' => null, 'logo_alt' => null])->save();

        return response()->json(status: 204);
    }

    private function statusPageFor(User $user, string $statusPage): StatusPage
    {
        return $this->mobileStatusPageWorkspaceService->statusPageFor($user, $statusPage);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user, StatusPage $statusPage): array
    {
        $workspace = $this->mobileStatusPageWorkspaceService->loadWorkspace($statusPage, $user);
        $workspace->setAttribute('open_incident_count', $this->mobileStatusPageWorkspaceService->openIncidentCount($workspace, $user));

        return MobileStatusPageResource::make($workspace)->resolve();
    }
}
