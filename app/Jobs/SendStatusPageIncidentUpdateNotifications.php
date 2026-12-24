<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\PublicStatusPageIncidentUpdateMail;
use App\Jobs\DeliverStatusPageWebhook;
use App\Models\IncidentUpdate;
use App\Models\StatusPage;
use App\Models\StatusPageSubscription;
use App\Services\PublicStatusPayloadService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;

class SendStatusPageIncidentUpdateNotifications implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct(public string $statusPageId, public string $incidentUpdateId, public string $status)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return implode(':', [$this->statusPageId, $this->incidentUpdateId, $this->status]);
    }

    public function handle(): void
    {
        $statusPage = StatusPage::query()->find($this->statusPageId);
        $incidentUpdate = IncidentUpdate::query()->with('incident.monitoring')->find($this->incidentUpdateId);

        if (! $statusPage instanceof StatusPage
            || ! $statusPage->is_public
            || ! $statusPage->auto_publish_incident_updates
            || ! $incidentUpdate instanceof IncidentUpdate
            || $incidentUpdate->suppressed_at !== null
            || $incidentUpdate->incident === null
            || $incidentUpdate->incident->monitoring === null) {
            return;
        }

        if ($incidentUpdate->status->value !== $this->status) {
            return;
        }

        if ($incidentUpdate->notified_at !== null) {
            return;
        }

        $statusPage->subscriptions()->verified()->orderBy('id')->each(
            function (StatusPageSubscription $statusPageSubscription) use ($statusPage, $incidentUpdate): void {
                Mail::to($statusPageSubscription->email)->send(
                    new PublicStatusPageIncidentUpdateMail($statusPageSubscription, $statusPage, $incidentUpdate, $this->status),
                );
            },
        );

        $event = $this->status === 'resolved' ? 'incident.resolved' : ($incidentUpdate->created_at?->getTimestamp() === $incidentUpdate->updated_at?->getTimestamp() ? 'incident.created' : 'incident.updated');
        $payload = app(PublicStatusPayloadService::class)->payload($statusPage->id);
        $statusPage->webhooks()->where('enabled', true)->whereJsonContains('events', $event)->each(
            fn ($webhook) => dispatch(new DeliverStatusPageWebhook($webhook->id, $event, $payload))->afterCommit(),
        );

        $incidentUpdate->forceFill(['notified_at' => Date::now()])->save();
    }
}
