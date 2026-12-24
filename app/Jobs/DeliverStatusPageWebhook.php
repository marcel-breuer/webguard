<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\StatusPage;
use App\Models\StatusPageWebhook;
use App\Services\PublicStatusPayloadService;
use App\Support\PubliclyRoutableUrl;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Throwable;

class DeliverStatusPageWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;
    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    /** @param array<string, mixed> $data */
    public function __construct(public string $webhookId, public string $event, public array $data, public string $deliveryId = '')
    {
        // Stable across retries so receivers can deduplicate deliveries.
        $this->deliveryId = $deliveryId !== '' ? $deliveryId : (string) \Illuminate\Support\Str::ulid();
        $this->onQueue('default');
    }

    public function handle(PublicStatusPayloadService $payloads): void
    {
        $webhook = StatusPageWebhook::query()->with('statusPage')->find($this->webhookId);
        if (! $webhook instanceof StatusPageWebhook || ! $webhook->enabled || ! $webhook->statusPage?->is_public || ! in_array($this->event, $webhook->events, true)) {
            return;
        }

        $page = $webhook->statusPage;
        $createdAt = Date::now()->toIso8601String();
        $body = json_encode(['id' => $this->deliveryId, 'event' => $this->event, 'created_at' => $createdAt, 'status_page' => ['id' => $page->id, 'name' => $page->name], 'data' => $this->data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) Date::now()->timestamp;
        try {
            $response = PubliclyRoutableUrl::postSigned($webhook->url, $body, [
                'X-WebGuard-Event' => $this->event,
                'X-WebGuard-Delivery' => $this->deliveryId,
                'X-WebGuard-Timestamp' => $timestamp,
                'X-WebGuard-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $webhook->secret),
            ]);
            if ($response->successful()) {
                $webhook->forceFill(['consecutive_failures' => 0, 'last_delivered_at' => Date::now(), 'last_status_code' => $response->status()])->save();
                return;
            }
            throw new \RuntimeException('Webhook returned a non-success status.');
        } catch (Throwable $exception) {
            // Transport errors can embed the destination URL; never let that reach logs or failed_jobs.
            $failure = new \RuntimeException('Webhook delivery failed ('.class_basename($exception).').');
            if ($this->attempts() >= $this->tries) {
                $failures = $webhook->consecutive_failures + 1;
                $webhook->forceFill(['consecutive_failures' => $failures, 'last_status_code' => isset($response) ? $response->status() : null, 'enabled' => $failures < 10, 'disabled_at' => $failures >= 10 ? Date::now() : null])->save();
            }
            throw $failure;
        }
    }
}
