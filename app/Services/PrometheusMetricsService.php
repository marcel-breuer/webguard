<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MonitoringStatus;
use App\Enums\MonitoringType;
use App\Enums\RegionalConsensusStatus;
use App\Models\Monitoring;
use App\Models\MonitoringResponse;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * Renders the monitorings visible to a user in the Prometheus text (0.0.4) or OpenMetrics (1.0.0) format.
 *
 * Label values are limited to identifiers and the monitoring name, group and target host; credentials,
 * headers, bodies, paths, query strings and heartbeat or report URLs are never exported.
 */
final class PrometheusMetricsService
{
    public const PROMETHEUS_CONTENT_TYPE = 'text/plain; version=0.0.4; charset=utf-8';

    public const OPENMETRICS_CONTENT_TYPE = 'application/openmetrics-text; version=1.0.0; charset=utf-8';

    private const CACHE_TTL_SECONDS = 15;

    /** @var array<int, string> availability range in days => `window` label */
    private const UPTIME_WINDOWS = [1 => '24h', 7 => '7d', 30 => '30d'];

    private const STATUS_MAINTENANCE = 'maintenance';

    private const STATUS_PAUSED = 'paused';

    /**
     * Metric family => [type, help text, OpenMetrics unit].
     *
     * @var array<string, array{0: string, 1: string, 2: string|null}>
     */
    private const FAMILIES = [
        'webguard_monitoring_info' => ['info', 'Monitoring metadata; the value is always 1.', null],
        'webguard_monitoring_up' => ['gauge', 'Whether the latest fresh result for the location is up (1) or down (0).', null],
        'webguard_monitoring_status' => ['gauge', 'Derived overall monitoring status as a one-hot set over up, down, unknown, maintenance and paused.', null],
        'webguard_monitoring_response_time_seconds' => ['gauge', 'Response time of the latest fresh result for the location.', 'seconds'],
        'webguard_monitoring_last_check_timestamp_seconds' => ['gauge', 'Unix time of the latest fresh result for the location.', 'seconds'],
        'webguard_monitoring_uptime_ratio' => ['gauge', 'Share of tracked time the monitoring was up within the window (0 to 1).', null],
        'webguard_monitoring_ssl_expiry_timestamp_seconds' => ['gauge', 'Unix time at which the TLS certificate expires.', 'seconds'],
        'webguard_monitoring_domain_expiry_timestamp_seconds' => ['gauge', 'Unix time at which the domain registration expires.', 'seconds'],
        'webguard_monitoring_open_incidents' => ['gauge', 'Number of unresolved incidents.', null],
        'webguard_monitoring_regional_consensus' => ['gauge', 'Regional consensus classification as a one-hot set; only for monitorings with at least two locations.', null],
    ];

    private const RESPONSE_COLUMNS = ['id', 'monitoring_id', 'location_code', 'status', 'http_status_code', 'response_time', 'server_health_metrics', 'vital_values', 'created_at'];

    public function __construct(
        private readonly MonitoringAvailabilityService $monitoringAvailabilityService,
        private readonly MonitoringHealthEvaluator $monitoringHealthEvaluator,
        private readonly MonitoringStatsCache $monitoringStatsCache,
        private readonly MonitoringStateResolver $monitoringStateResolver,
        private readonly RegionalConsensusService $regionalConsensusService,
    ) {}

    public function render(User $user, bool $openMetrics): string
    {
        // The key carries the consumer, the visibility boundary (user) and the format.
        $cacheKey = sprintf('metrics:prometheus:user:%s:%s', $user->getKey(), $openMetrics ? 'openmetrics' : 'text');

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, fn (): string => $this->renderFresh($user, $openMetrics));
    }

    private function renderFresh(User $user, bool $openMetrics): string
    {
        $now = Date::now();
        $monitorings = $this->monitorings($user);
        $latestResponses = $this->latestResponsesByLocation($monitorings, $now);
        $uptimeRatios = $this->uptimeRatios($monitorings, $now);

        /** @var array<string, list<string>> $samples */
        $samples = array_fill_keys(array_keys(self::FAMILIES), []);

        foreach ($monitorings as $monitoring) {
            $id = (string) $monitoring->id;
            /** @var Collection<string, MonitoringResponse> $monitoringResponses */
            $monitoringResponses = $latestResponses->get((string) $monitoring->id, collect());

            $samples['webguard_monitoring_info'][] = $this->sample('webguard_monitoring_info', [
                'monitoring_id' => $id,
                'name' => (string) $monitoring->name,
                'type' => $monitoring->type->value,
                'target_host' => $this->targetHost($monitoring),
                'group' => (string) $monitoring->groups->sortBy('name')->first()?->name,
            ], 1);

            $regionalConsensus = count($this->locationCodes($monitoring)) > 1
                ? $this->regionalConsensusService->snapshotFromLatestResponses($monitoring, $monitoringResponses)['status']
                : null;

            $status = $this->overallStatus($monitoring, $regionalConsensus);
            foreach ([MonitoringStatus::UP->value, MonitoringStatus::DOWN->value, MonitoringStatus::UNKNOWN->value, self::STATUS_MAINTENANCE, self::STATUS_PAUSED] as $candidate) {
                $samples['webguard_monitoring_status'][] = $this->sample('webguard_monitoring_status', ['monitoring_id' => $id, 'status' => $candidate], $status === $candidate ? 1 : 0);
            }

            foreach ($this->locationResults($monitoring, $monitoringResponses, $now) as $location => $response) {
                $labels = $location === '' ? ['monitoring_id' => $id] : ['monitoring_id' => $id, 'location' => (string) $location];
                $availability = $this->monitoringHealthEvaluator->availabilityFor($monitoring, $response);

                if ($availability !== MonitoringStatus::UNKNOWN) {
                    $samples['webguard_monitoring_up'][] = $this->sample('webguard_monitoring_up', $labels, $availability === MonitoringStatus::UP ? 1 : 0);
                }

                // The column is nullable (heartbeat and server health results carry no response time).
                if ($response->getAttribute('response_time') !== null) {
                    $samples['webguard_monitoring_response_time_seconds'][] = $this->sample('webguard_monitoring_response_time_seconds', $labels, max(0.0, $response->response_time) / 1000);
                }

                $samples['webguard_monitoring_last_check_timestamp_seconds'][] = $this->sample('webguard_monitoring_last_check_timestamp_seconds', $labels, $response->created_at->getTimestamp());
            }

            foreach ($uptimeRatios[$id] as $window => $ratio) {
                $samples['webguard_monitoring_uptime_ratio'][] = $this->sample('webguard_monitoring_uptime_ratio', ['monitoring_id' => $id, 'window' => $window], $ratio);
            }

            $sslExpiresAt = $monitoring->sslResult?->expires_at;
            if ($sslExpiresAt !== null) {
                $samples['webguard_monitoring_ssl_expiry_timestamp_seconds'][] = $this->sample('webguard_monitoring_ssl_expiry_timestamp_seconds', ['monitoring_id' => $id], $sslExpiresAt->getTimestamp());
            }

            $domainExpiresAt = $monitoring->domainResult?->expires_at;
            if ($domainExpiresAt !== null) {
                $samples['webguard_monitoring_domain_expiry_timestamp_seconds'][] = $this->sample('webguard_monitoring_domain_expiry_timestamp_seconds', ['monitoring_id' => $id], $domainExpiresAt->getTimestamp());
            }

            $samples['webguard_monitoring_open_incidents'][] = $this->sample('webguard_monitoring_open_incidents', ['monitoring_id' => $id], (int) $monitoring->getAttribute('open_incidents_count'));

            if ($regionalConsensus !== null) {
                foreach (RegionalConsensusStatus::cases() as $candidate) {
                    $samples['webguard_monitoring_regional_consensus'][] = $this->sample('webguard_monitoring_regional_consensus', ['monitoring_id' => $id, 'classification' => $candidate->value], $regionalConsensus === $candidate ? 1 : 0);
                }
            }
        }

        return $this->exposition($samples, $openMetrics);
    }

    /**
     * @return Collection<int, Monitoring>
     */
    private function monitorings(User $user): Collection
    {
        return Monitoring::query()
            ->select([
                'id', 'user_id', 'team_id', 'name', 'type', 'target', 'status', 'preferred_location', 'preferred_locations',
                'created_at', 'maintenance_from', 'maintenance_until', 'check_interval_minutes', 'heartbeat_interval_minutes',
                'heartbeat_grace_minutes', 'response_time_degradation_percent', 'expected_http_statuses', 'dns_expected_values',
                'server_health_cpu_threshold_percent', 'server_health_ram_threshold_percent',
                'server_health_storage_threshold_percent', 'server_health_load_threshold_per_cpu',
            ])
            ->visibleTo($user)
            ->withMaintenanceWindowState()
            ->with([
                'domainResult:monitoring_id,expires_at',
                'groups:id,name',
                'latestIncident:id,monitoring_id,down_at,up_at',
                'latestResponseResult:id,monitoring_id,status,http_status_code,server_health_metrics,vital_values,response_time,created_at,updated_at',
                'sslResult:monitoring_id,expires_at',
            ])
            ->withCount(['incidents as open_incidents_count' => static fn (Builder $builder): Builder => $builder->whereNull('up_at')])
            ->orderBy('id')
            ->get();
    }

    private function overallStatus(Monitoring $monitoring, ?RegionalConsensusStatus $regionalConsensus): string
    {
        $status = $this->monitoringStateResolver->status($monitoring);
        $hasOpenIncident = $monitoring->latestIncident !== null && $monitoring->latestIncident->up_at === null;

        // Multi-location monitorings follow the consensus like the REST status payload, unless paused, in maintenance or in an open incident.
        if ($regionalConsensus !== null && ! $hasOpenIncident && ! in_array($status, [self::STATUS_MAINTENANCE, self::STATUS_PAUSED], true)) {
            return $regionalConsensus->monitoringStatus()->value;
        }

        return $status;
    }

    /**
     * Latest fresh result per checked location; monitorings without locations (heartbeat, server health) use their latest result.
     *
     * @param  Collection<string, MonitoringResponse>  $monitoringResponses
     * @return array<string, MonitoringResponse> keyed by location code, '' when the monitoring has no location
     */
    private function locationResults(Monitoring $monitoring, Collection $monitoringResponses, CarbonInterface $now): array
    {
        $locations = $this->locationCodes($monitoring);

        if ($locations !== []) {
            return $monitoringResponses->toBase()->only($locations)->all();
        }

        $latest = $monitoring->latestResponseResult;

        return $latest !== null && $latest->created_at->gte($this->freshAfter($monitoring, $now)) ? ['' => $latest] : [];
    }

    /**
     * @param  Collection<int, Monitoring>  $monitorings
     * @return array<string, array<string, float>> monitoring ID => `window` label => ratio
     */
    private function uptimeRatios(Collection $monitorings, CarbonInterface $now): array
    {
        $days = collect(array_keys(self::UPTIME_WINDOWS));
        $endDate = Date::instance($now)->endOfDay();
        $availability = [];
        $missing = [];

        // Shares the per-monitoring cache entry with the REST uptime summary endpoint.
        foreach ($monitorings as $monitoring) {
            $key = $this->monitoringStatsCache->uptimeSummaryKey($monitoring, $days, $endDate);
            $cached = $this->monitoringStatsCache->get($monitoring, $key);

            if ($cached === null) {
                $missing[$key] = $monitoring;
            } else {
                $availability[(string) $monitoring->id] = $cached;
            }
        }

        // Stored chunk by chunk, so a result arriving meanwhile can only be overwritten by a briefly older entry.
        foreach (array_chunk($missing, 100, true) as $chunk) {
            $computed = $this->monitoringAvailabilityService->getUptimeDowntimesForRangesMany(collect(array_values($chunk)), $days->all());

            foreach ($chunk as $key => $monitoring) {
                $availability[(string) $monitoring->id] = $computed[(string) $monitoring->id] ?? [];
                $this->monitoringStatsCache->put($monitoring, $key, $availability[(string) $monitoring->id]);
            }
        }

        return array_map(static function (array $payloads): array {
            $ratios = [];
            foreach (self::UPTIME_WINDOWS as $day => $window) {
                $percentage = isset($payloads[$day]) ? $payloads[$day]->uptime->percentage : null;

                if ($percentage !== null) {
                    $ratios[$window] = $percentage / 100;
                }
            }

            return $ratios;
        }, $availability);
    }

    /**
     * Loads the latest fresh result per monitoring and location in one query, bounded by each monitoring's freshness window.
     *
     * @param  Collection<int, Monitoring>  $monitorings
     * @return Collection<string, Collection<string, MonitoringResponse>> keyed by monitoring ID
     */
    private function latestResponsesByLocation(Collection $monitorings, CarbonInterface $now): Collection
    {
        $located = $monitorings->filter(fn (Monitoring $monitoring): bool => $this->locationCodes($monitoring) !== []);

        if ($located->isEmpty()) {
            return collect();
        }

        $locations = $located->flatMap(fn (Monitoring $monitoring): array => $this->locationCodes($monitoring))->unique()->values()->all();
        $monitoringIdsByCutoff = $located
            ->groupBy(fn (Monitoring $monitoring): string => $this->freshAfter($monitoring, $now)->toDateTimeString())
            ->map(static fn (Collection $group): array => $group->pluck('id')->all());

        $rankedResponses = MonitoringResponse::query()
            ->select(self::RESPONSE_COLUMNS)
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY monitoring_id, location_code ORDER BY created_at DESC, id DESC) as location_rank')
            ->whereIn('location_code', $locations)
            ->where(static function (Builder $builder) use ($monitoringIdsByCutoff): void {
                foreach ($monitoringIdsByCutoff as $cutoff => $monitoringIds) {
                    $builder->orWhere(static fn (Builder $builder): Builder => $builder->whereIn('monitoring_id', $monitoringIds)->where('created_at', '>=', $cutoff));
                }
            });

        return MonitoringResponse::query()
            ->fromSub($rankedResponses, 'ranked_monitoring_responses')
            ->where('location_rank', 1)
            ->get(self::RESPONSE_COLUMNS)
            ->toBase()
            ->groupBy('monitoring_id')
            ->map(static fn (Collection $responses): Collection => $responses->keyBy(static fn (MonitoringResponse $response): string => (string) $response->location_code));
    }

    /**
     * Heartbeat and server health results are pushed to WebGuard and carry no checking location.
     *
     * @return list<string>
     */
    private function locationCodes(Monitoring $monitoring): array
    {
        return $this->isPushMonitoring($monitoring) ? [] : $monitoring->preferredLocationCodes();
    }

    private function isPushMonitoring(Monitoring $monitoring): bool
    {
        return in_array($monitoring->type, [MonitoringType::HEARTBEAT, MonitoringType::SERVER_HEALTH], true);
    }

    private function freshAfter(Monitoring $monitoring, CarbonInterface $now): CarbonInterface
    {
        $minutes = max(
            $this->monitoringStateResolver->freshnessMinutes($monitoring),
            (int) config('monitoring.regional_consensus_freshness_minutes', 10),
        );

        return Date::instance($now)->subMinutes($minutes);
    }

    private function targetHost(Monitoring $monitoring): string
    {
        // Heartbeat and server health targets are free text and may contain report URLs or tokens.
        if ($this->isPushMonitoring($monitoring)) {
            return '';
        }

        $target = mb_trim((string) $monitoring->target);
        if (filter_var($target, FILTER_VALIDATE_IP) !== false) {
            return $target;
        }

        $host = parse_url(str_contains($target, '://') ? $target : '//' . $target, PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    /**
     * @param  array<string, string>  $labels
     */
    private function sample(string $name, array $labels, int|float $value): string
    {
        $formattedLabels = [];
        foreach ($labels as $key => $label) {
            $formattedLabels[] = $key . '="' . $this->escapeLabelValue($label) . '"';
        }

        $formattedValue = is_float($value) ? sprintf('%.10g', $value) : (string) $value;

        return $name . '{' . implode(',', $formattedLabels) . '} ' . $formattedValue;
    }

    /**
     * Both formats only define escapes for backslash, double quote and line feed; carriage returns are folded into line feeds.
     */
    private function escapeLabelValue(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);

        return str_replace(['\\', '"', "\n"], ['\\\\', '\\"', '\\n'], $value);
    }

    /**
     * Emits every metric family as one contiguous block, as both formats require.
     *
     * @param  array<string, list<string>>  $samples
     */
    private function exposition(array $samples, bool $openMetrics): string
    {
        $lines = [];

        foreach (self::FAMILIES as $name => $family) {
            $metadataName = $name;
            $type = $family[0];

            if ($type === 'info') {
                // OpenMetrics names an info family without the `_info` sample suffix; the 0.0.4 format has no info type.
                $metadataName = $openMetrics ? mb_substr($name, 0, -mb_strlen('_info')) : $name;
                $type = $openMetrics ? 'info' : 'gauge';
            }

            $lines[] = '# HELP ' . $metadataName . ' ' . $family[1];
            $lines[] = '# TYPE ' . $metadataName . ' ' . $type;

            if ($openMetrics && is_string($family[2])) {
                $lines[] = '# UNIT ' . $metadataName . ' ' . $family[2];
            }

            array_push($lines, ...$samples[$name]);
        }

        if ($openMetrics) {
            $lines[] = '# EOF';
        }

        return implode("\n", $lines) . "\n";
    }
}
