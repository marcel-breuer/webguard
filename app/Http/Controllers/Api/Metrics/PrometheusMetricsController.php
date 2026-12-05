<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Metrics;

use App\Models\User;
use App\Services\PrometheusMetricsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Symfony\Component\HttpFoundation\Response;

final class PrometheusMetricsController
{
    private const OPENMETRICS_MEDIA_TYPE = 'application/openmetrics-text';

    public function __invoke(Request $request, PrometheusMetricsService $prometheusMetricsService): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $openMetrics = $this->prefersOpenMetrics($request);

        return response($prometheusMetricsService->render($user, $openMetrics))
            ->header('Content-Type', $openMetrics ? PrometheusMetricsService::OPENMETRICS_CONTENT_TYPE : PrometheusMetricsService::PROMETHEUS_CONTENT_TYPE)
            ->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'Accept');
    }

    /**
     * Serve OpenMetrics only when the client explicitly ranks it at least as high as the Prometheus text format.
     */
    private function prefersOpenMetrics(Request $request): bool
    {
        $qualities = [self::OPENMETRICS_MEDIA_TYPE => 0.0, 'text/plain' => 0.0];

        foreach (AcceptHeader::fromString($request->headers->get('Accept'))->all() as $item) {
            $mediaType = mb_strtolower($item->getValue());

            if (array_key_exists($mediaType, $qualities)) {
                $qualities[$mediaType] = max($qualities[$mediaType], $item->getQuality());
            }
        }

        return $qualities[self::OPENMETRICS_MEDIA_TYPE] > 0 && $qualities[self::OPENMETRICS_MEDIA_TYPE] >= $qualities['text/plain'];
    }
}
