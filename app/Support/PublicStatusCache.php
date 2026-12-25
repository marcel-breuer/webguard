<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\StatusPage;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Shares the rendered JSON of a public status page between anonymous visitors.
 *
 * Callers must check that the page is public before asking, so unpublishing applies at once. Everything else
 * may lag by up to STALE_SECONDS; editing the page or its announcement changes the key and applies at once.
 */
class PublicStatusCache
{
    public const FRESH_SECONDS = 15;

    public const STALE_SECONDS = 30;

    /**
     * @param  Closure(): array<array-key, mixed>  $data
     */
    public function json(string $kind, StatusPage $statusPage, Closure $data): JsonResponse
    {
        $encode = static fn (): string => (string) response()->json($data())->getContent();

        if (! auth()->guest()) {
            return new JsonResponse($encode(), json: true);
        }

        // The root URL is part of the key: payloads contain absolute URLs built from the request host.
        $announcement = $statusPage->activeAnnouncement;
        $key = implode(':', [
            'public-status',
            $kind,
            $statusPage->id,
            $statusPage->updated_at?->getTimestamp(),
            $announcement?->id,
            $announcement?->updated_at?->getTimestamp(),
            hash('sha256', url('/')),
        ]);

        // Once stale, one request refreshes after its response while the others keep reading the old copy.
        return new JsonResponse(Cache::flexible($key, [self::FRESH_SECONDS, self::STALE_SECONDS], $encode), json: true);
    }
}
