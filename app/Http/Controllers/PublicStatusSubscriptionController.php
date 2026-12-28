<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PublicLanguage;
use App\Models\Monitoring;
use App\Models\StatusPage;
use App\Services\PublicStatusSubscriptionService;
use App\Support\PublicStatusResourceResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PublicStatusSubscriptionController extends Controller
{
    public function __construct(
        private readonly PublicStatusResourceResolver $publicStatusResourceResolver,
        private readonly PublicStatusSubscriptionService $publicStatusSubscriptionService
    ) {}

    public function store(string $statusPage, Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $resource = $this->publicStatusResourceResolver->resolve($statusPage);
        $this->publicStatusSubscriptionService->subscribe($statusPage, $validated['email'], PublicLanguage::fromRequest($request));

        return to_route('public-status-pages.show', [
            'statusPage' => $resource,
            'subscription' => 'confirmation-sent',
        ]);
    }

    public function confirm(string $statusPage, string $token): RedirectResponse
    {
        $resource = $this->publicStatusResourceResolver->resolve($statusPage);
        $this->publicStatusSubscriptionService->confirm($statusPage, $token);

        return to_route('public-status-pages.show', ['statusPage' => $resource, 'subscription' => 'confirmed']);
    }

    public function unsubscribe(string $statusPage, string $token): RedirectResponse
    {
        $resource = $this->publicStatusResourceResolver->resolve($statusPage);
        $exists = $resource instanceof StatusPage
            ? $resource->subscriptions()->where('unsubscribe_token', $token)->exists()
            : $resource->statusPageSubscriptions()->where('unsubscribe_token', $token)->exists();
        abort_unless($exists, 404);

        return redirect()->away($this->frontendUnsubscribeUrl($resource, $token));
    }

    public function destroy(string $statusPage, string $token, Request $request): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $isPublic = $this->publicStatusSubscriptionService->unsubscribe($statusPage, $validated['email'], $token);
        $resource = $this->publicStatusResourceResolver->resolve($statusPage);

        return $isPublic
            ? to_route('public-status-pages.show', ['statusPage' => $resource, 'subscription' => 'unsubscribed'])
            : redirect('/');
    }

    /**
     * The unsubscribe form is rendered by the frontend, which is served from the canonical application URL.
     */
    private function frontendUnsubscribeUrl(Monitoring|StatusPage $resource, string $token): string
    {
        return mb_rtrim((string) config('app.url'), '/')
            . '/status/' . rawurlencode((string) $resource->getRouteKey())
            . '/subscribers/unsubscribe/' . rawurlencode($token);
    }
}
