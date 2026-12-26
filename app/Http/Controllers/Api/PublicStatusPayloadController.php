<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StatusPage;
use App\Services\PublicStatusPayloadService;
use App\Support\PublicStatusCache;
use App\Support\PublicStatusResourceResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;

class PublicStatusPayloadController extends Controller
{
    public function feed(
        string $statusPage,
        string $format,
        PublicStatusPayloadService $service,
        PublicStatusResourceResolver $publicStatusResourceResolver,
        PublicStatusCache $publicStatusCache
    ): Response
    {
        $resource = $publicStatusResourceResolver->resolve($statusPage);
        abort_unless($resource instanceof StatusPage && $resource->is_public, 404);
        $response = $publicStatusCache->json(
            'payload',
            $resource,
            static fn (): array => ['data' => $service->payload($resource->id)]
        );
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
        $items = '';
        foreach ($payload['incidents'] as $incident) {
            $date = $incident['down_at'] ?? Date::now()->toIso8601String();
            $description = implode("\n", array_map(static fn (array $update): string => $update['message'], $incident['updates']));
            if ($format === 'rss') {
                $items .= '<item><title>'.e($incident['monitoring_name'].' incident').'</title><description>'.e($description).'</description><pubDate>'.e(Date::parse($date)->toRfc2822String()).'</pubDate></item>';
            } else {
                $items .= '<entry><title>'.e($incident['monitoring_name'].' incident').'</title><id>urn:webguard:'.e($statusPage.':'.sha1($incident['monitoring_name'].$date)).'</id><updated>'.e(Date::parse($date)->toIso8601String()).'</updated><summary>'.e($description).'</summary></entry>';
            }
        }
        $body = $format === 'rss'
            ? '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>'.e($payload['name']).'</title><link>'.e(config('app.url')).'</link><description>Public status updates</description>'.$items.'</channel></rss>'
            : '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="http://www.w3.org/2005/Atom"><title>'.e($payload['name']).'</title><author><name>'.e($payload['name']).'</name></author><id>'.e($statusPage).'</id><updated>'.e(Date::now()->toIso8601String()).'</updated>'.$items.'</feed>';

        return response($body, 200, ['Content-Type' => ($format === 'rss' ? 'application/rss+xml' : 'application/atom+xml').'; charset=UTF-8', 'Cache-Control' => 'public, max-age=60, stale-while-revalidate=300']);
    }

    public function __invoke(
        string $status,
        PublicStatusPayloadService $publicStatusPayloadService,
        PublicStatusResourceResolver $publicStatusResourceResolver,
        PublicStatusCache $publicStatusCache
    ): JsonResponse {
        $resource = $publicStatusResourceResolver->resolve($status);

        if ($resource instanceof StatusPage) {
            abort_unless($resource->is_public, 404);
            $response = $publicStatusCache->json(
                'payload',
                $resource,
                static fn (): array => ['data' => $publicStatusPayloadService->payload($resource->id)]
            );
        } else {
            $response = response()->json(['data' => $publicStatusPayloadService->payload($status)]);
        }

        return $response->header('Cache-Control', 'public, max-age=30, stale-while-revalidate=60');
    }
}
