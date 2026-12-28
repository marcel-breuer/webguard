<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PublicLanguage;
use App\Mail\PublicStatusPageSubscriptionConfirmationMail;
use App\Models\Monitoring;
use App\Models\StatusPage;
use App\Models\StatusPageSubscription;
use App\Support\PublicStatusResourceResolver;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class PublicStatusSubscriptionService
{
    public function __construct(private readonly PublicStatusResourceResolver $publicStatusResourceResolver) {}

    public function subscribe(string $identifier, string $email, ?PublicLanguage $publicLanguage = null): void
    {
        $resource = $this->publicStatusResourceResolver->resolve($identifier);

        if ($resource instanceof StatusPage) {
            $this->subscribeToStatusPage($resource, $email, $publicLanguage);

            return;
        }

        $this->subscribeToMonitoring($resource, $email, $publicLanguage);
    }

    public function unsubscribe(string $identifier, string $email, string $token): bool
    {
        $statusPage = StatusPage::query()->find($identifier);

        if ($statusPage instanceof StatusPage) {
            $statusPage->subscriptions()
                ->where('email', Str::lower($email))
                ->where('unsubscribe_token', $token)
                ->firstOrFail()
                ->delete();

            return $statusPage->is_public;
        }

        $monitoring = Monitoring::query()->findOrFail($identifier);

        $monitoring->statusPageSubscriptions()
            ->where('email', Str::lower($email))
            ->where('unsubscribe_token', $token)
            ->firstOrFail()
            ->delete();

        return $monitoring->public_label_enabled;
    }

    public function confirm(string $identifier, string $token): bool
    {
        $resource = $this->publicStatusResourceResolver->resolve($identifier);

        if ($resource instanceof StatusPage) {
            abort_unless($resource->is_public, 404);

            $resource->subscriptions()
                ->where('confirmation_token_hash', StatusPageSubscription::hashToken($token))
                ->firstOrFail()
                ->markVerified();

            return true;
        }

        abort_unless($resource->public_label_enabled, 404);

        $resource->statusPageSubscriptions()
            ->where('confirmation_token_hash', StatusPageSubscription::hashToken($token))
            ->firstOrFail()
            ->markVerified();

        return true;
    }

    private function subscribeToStatusPage(StatusPage $statusPage, string $email, ?PublicLanguage $publicLanguage): void
    {
        abort_unless($statusPage->is_public, 404);
        $statusPageSubscription = StatusPageSubscription::query()->firstOrNew([
            'status_page_id' => $statusPage->id,
            'email' => Str::lower($email),
        ]);

        if ($statusPageSubscription->exists && $statusPageSubscription->isVerified()) {
            return;
        }

        $confirmationToken = Str::random(48);
        $statusPageSubscription->forceFill([
            'confirmation_token_hash' => StatusPageSubscription::hashToken($confirmationToken),
            'unsubscribe_token' => Str::random(48),
            'verified_at' => null,
            'locale' => $publicLanguage?->value,
        ])->save();

        Mail::to($statusPageSubscription)->send(new PublicStatusPageSubscriptionConfirmationMail($statusPageSubscription, $confirmationToken));
    }

    private function subscribeToMonitoring(Monitoring $monitoring, string $email, ?PublicLanguage $publicLanguage): void
    {
        abort_unless($monitoring->public_label_enabled, 404);
        $statusPageSubscription = StatusPageSubscription::query()->firstOrNew([
            'monitoring_id' => $monitoring->id,
            'email' => Str::lower($email),
        ]);

        if ($statusPageSubscription->exists && $statusPageSubscription->isVerified()) {
            return;
        }

        $confirmationToken = Str::random(48);
        $statusPageSubscription->forceFill([
            'confirmation_token_hash' => StatusPageSubscription::hashToken($confirmationToken),
            'unsubscribe_token' => Str::random(48),
            'verified_at' => null,
            'locale' => $publicLanguage?->value,
        ])->save();

        Mail::to($statusPageSubscription)->send(new PublicStatusPageSubscriptionConfirmationMail($statusPageSubscription, $confirmationToken));
    }
}
