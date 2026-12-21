<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Models\User;
use App\Services\IncidentDiagnosisAccessService;
use App\Services\McpMonitoringQueryService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Mcp\Server\Exception\ToolCallException;

final class McpMonitoringTools
{
    public function __construct(
        private readonly User $user,
        private readonly McpMonitoringQueryService $mcpMonitoringQueryService,
        private readonly IncidentDiagnosisAccessService $incidentDiagnosisAccessService,
    ) {}

    /**
     * List monitorings visible to the authenticated WebGuard user.
     *
     * @return array{monitorings: list<array{id: string, name: string, type: string, status: string}>, count: int, truncated: bool, next_cursor: string|null}
     */
    public function listMonitorings(int $limit = 50, ?string $cursor = null): array
    {
        throw_if($limit < 1 || $limit > 100, ToolCallException::class, 'The limit must be between 1 and 100.');

        return $this->mcpMonitoringQueryService->listAccessible($this->user, $limit, $cursor);
    }

    /**
     * Retrieve the monitoring analytics payload used by the WebGuard monitoring API.
     *
     * @return array{monitoring: array{id: string, name: string}, days: int, analytics: array<string, mixed>}
     */
    public function getMonitoringAnalytics(string $monitoring_id, int $days = 30): array
    {
        throw_if($days < 1 || $days > 365, ToolCallException::class, 'The days value must be between 1 and 365.');

        return $this->mcpMonitoringQueryService->analytics($this->user, $monitoring_id, $days);
    }

    /**
     * List open incidents on monitorings visible to the authenticated user, each with its probable-cause diagnosis.
     *
     * @return array{incidents: list<array<string, mixed>>, count: int}
     */
    public function listOpenIncidents(int $limit = 20, ?string $cursor = null): array
    {
        throw_if($limit < 1 || $limit > 50, ToolCallException::class, 'The limit must be between 1 and 50.');

        $decodedCursor = $cursor === null ? null : base64_decode($cursor, true);
        $offset = is_string($decodedCursor) ? (int) $decodedCursor : 0;
        throw_if($cursor !== null && ($decodedCursor === false || $offset < 1), ToolCallException::class, 'The cursor is invalid.');

        $page = $this->incidentDiagnosisAccessService
            ->listOpen($this->user, $limit + 1, $offset)
            ->map(fn ($incident): array => $this->incidentDiagnosisAccessService->payload($incident))
            ->values()
            ->all();
        $truncated = count($page) > $limit;
        $incidents = array_slice($page, 0, $limit);
        while ($incidents !== [] && strlen(json_encode($incidents, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') > 15_000) {
            array_pop($incidents);
            $truncated = true;
        }

        return [
            'incidents' => $incidents,
            'count' => count($incidents),
            'truncated' => $truncated,
            'next_cursor' => $truncated ? base64_encode((string) ($offset + count($incidents))) : null,
        ];
    }

    /**
     * Return the ranked probable-cause diagnosis for one incident visible to the authenticated user.
     *
     * @return array<string, mixed>
     */
    public function diagnoseIncident(string $incident_id, bool $recompute = false): array
    {
        try {
            $incident = $this->incidentDiagnosisAccessService->findVisible($this->user, $incident_id);
        } catch (ModelNotFoundException) {
            throw new ToolCallException('Incident not found or not accessible.');
        }

        return $recompute
            ? $this->incidentDiagnosisAccessService->recompute($incident)
            : $this->incidentDiagnosisAccessService->payloadWithBackfill($incident);
    }
}
