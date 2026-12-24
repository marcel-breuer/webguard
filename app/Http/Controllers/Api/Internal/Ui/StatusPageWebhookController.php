<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\Ui;

use App\Jobs\DeliverStatusPageWebhook;
use App\Models\StatusPage;
use App\Models\StatusPageWebhook;
use App\Models\User;
use App\Rules\PubliclyRoutableUrl as PubliclyRoutableUrlRule;
use App\Services\MobileStatusPageWorkspaceService;
use App\Services\PublicStatusPayloadService;
use App\Support\PubliclyRoutableUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StatusPageWebhookController
{
    private const array EVENTS = ['incident.created', 'incident.updated', 'incident.resolved', 'maintenance.scheduled'];

    public function __construct(private readonly MobileStatusPageWorkspaceService $workspaces) {}

    public function index(Request $request, string $statusPage): JsonResponse
    {
        $page = $this->page($request, $statusPage);
        return response()->json(['data' => $page->webhooks()->get()->map(fn (StatusPageWebhook $hook): array => $this->view($hook))->all()]);
    }

    public function store(Request $request, string $statusPage): JsonResponse
    {
        $page = $this->page($request, $statusPage);
        abort_if($page->webhooks()->count() >= 5, 422, 'A status page may have at most five webhooks.');
        $data = $request->validate(['url' => ['required', 'url', 'starts_with:https://', new PubliclyRoutableUrlRule], 'events' => ['required', 'array', 'min:1'], 'events.*' => ['required', 'string', 'distinct', 'in:'.implode(',', self::EVENTS)]]);
        $secret = Str::random(64);
        $hook = $page->webhooks()->create(['url' => $data['url'], 'secret' => $secret, 'events' => $data['events']]);
        return response()->json(['data' => [...$this->view($hook), 'secret' => $secret]], 201);
    }

    public function update(Request $request, string $statusPage, string $webhook): JsonResponse
    {
        $hook = $this->hook($request, $statusPage, $webhook);
        $data = $request->validate(['url' => ['sometimes', 'url', 'starts_with:https://', new PubliclyRoutableUrlRule], 'events' => ['sometimes', 'array', 'min:1'], 'events.*' => ['required', 'string', 'distinct', 'in:'.implode(',', self::EVENTS)], 'enabled' => ['sometimes', 'boolean']]);
        if (($data['enabled'] ?? false) === true) $data += ['consecutive_failures' => 0, 'disabled_at' => null];
        $hook->update($data);
        return response()->json(['data' => $this->view($hook->refresh())]);
    }

    public function destroy(Request $request, string $statusPage, string $webhook): JsonResponse
    {
        $this->hook($request, $statusPage, $webhook)->delete();
        return response()->json(status: 204);
    }

    public function test(Request $request, string $statusPage, string $webhook, PublicStatusPayloadService $payloads): JsonResponse
    {
        $hook = $this->hook($request, $statusPage, $webhook);
        $page = $hook->statusPage;
        abort_unless($page instanceof StatusPage, 404);
        abort_unless($page->is_public, 422);
        $id = (string) Str::ulid();
        $body = json_encode(['id' => $id, 'event' => 'ping', 'created_at' => now()->toIso8601String(), 'status_page' => ['id' => $page->id, 'name' => $page->name], 'data' => $payloads->payload($page->id)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        try {
            $response = PubliclyRoutableUrl::postSigned($hook->url, $body, [
                'X-WebGuard-Event' => 'ping',
                'X-WebGuard-Delivery' => $id,
                'X-WebGuard-Timestamp' => $timestamp,
                'X-WebGuard-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $hook->secret),
            ]);
        } catch (\Throwable) {
            abort(422, 'The webhook endpoint could not be reached.');
        }

        return response()->json(['data' => ['status_code' => $response->status()]]);
    }

    private function page(Request $request, string $id): StatusPage
    {
        /** @var User $user */ $user = $request->user();
        abort_if($user->isDemo(), 403);
        return $this->workspaces->statusPageFor($user, $id);
    }

    private function hook(Request $request, string $page, string $id): StatusPageWebhook
    {
        return $this->page($request, $page)->webhooks()->whereKey($id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function view(StatusPageWebhook $hook): array
    {
        return ['id' => $hook->id, 'url_host' => parse_url($hook->url, PHP_URL_HOST), 'events' => $hook->events, 'enabled' => $hook->enabled, 'disabled_at' => $hook->disabled_at?->toIso8601String(), 'last_delivered_at' => $hook->last_delivered_at?->toIso8601String(), 'last_status_code' => $hook->last_status_code];
    }
}
