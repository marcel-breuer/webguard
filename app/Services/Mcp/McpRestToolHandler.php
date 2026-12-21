<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ToolHandlerInterface;

/**
 * Runs one catalogue entry against its REST route.
 */
final readonly class McpRestToolHandler implements ToolHandlerInterface
{
    /**
     * @param  array<string, mixed>  $definition
     */
    public function __construct(
        private array $definition,
        private McpRestBridge $bridge,
        private Request $request,
    ) {}

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function execute(array $arguments, ClientGateway $gateway): mixed
    {
        $toolName = $this->definition['name'] ?? null;
        if (in_array($toolName, ['update_monitoring', 'pause_monitoring', 'resume_monitoring'], true)) {
            if (array_key_exists('type', $arguments)) {
                throw new \Mcp\Server\Exception\ToolCallException('The monitoring type cannot be changed.');
            }

            $monitoringId = (string) ($arguments['monitoring_id'] ?? '');
            unset($arguments['monitoring_id']);
            if ($toolName === 'pause_monitoring' || $toolName === 'resume_monitoring') {
                $arguments = ['status' => $toolName === 'pause_monitoring' ? 'paused' : 'active'];
            } elseif ($arguments === []) {
                throw new \Mcp\Server\Exception\ToolCallException('Provide at least one monitoring field to update.');
            }

            $current = $this->bridge->call($this->request, 'GET', 'app.monitorings.form-options.edit', ['monitoring' => $monitoringId]);
            $current = $current['data']['monitoring'] ?? [];
            unset($current['id'], $current['group_ids'], $current['can_assign_groups'], $current['ownership'], $current['notification_channels']);
            $current['preferred_location'] = $current['preferred_locations'][0] ?? null;
            unset($current['incident_repeat_interval_minutes']);
            $typeFields = [
                'http' => ['target', 'timeout', 'check_interval_minutes', 'http_method', 'expected_http_statuses', 'response_time_degradation_percent'],
                'keyword' => ['target', 'keyword', 'timeout', 'check_interval_minutes', 'http_method', 'expected_http_statuses', 'response_time_degradation_percent'],
                'ping' => ['target'], 'domain_expiration' => ['target'], 'port' => ['target', 'port'],
                'dns_record' => ['target', 'dns_record_type', 'dns_expected_values'],
                'heartbeat' => ['heartbeat_interval_minutes', 'heartbeat_grace_minutes'],
                'server_health' => ['server_health_cpu_threshold_percent', 'server_health_ram_threshold_percent', 'server_health_storage_threshold_percent', 'server_health_report_interval_minutes', 'server_health_grace_minutes'],
            ];
            $allTypeFields = array_merge(...array_values($typeFields));
            foreach (array_diff($allTypeFields, $typeFields[$current['type'] ?? ''] ?? []) as $field) {
                unset($current[$field]);
            }
            foreach ($current as $key => $value) {
                if ($value === '[redacted]') {
                    unset($current[$key]);
                }
            }
            $arguments = array_replace($current, $arguments);
            $arguments['monitoring_id'] = $monitoringId;
        }

        $routeParameters = [];

        /** @var array<string, string> $pathMap */
        $pathMap = $this->definition['path'] ?? [];

        foreach ($pathMap as $routeParameter => $inputKey) {
            $routeParameters[$routeParameter] = (string) ($arguments[$inputKey] ?? '');
            unset($arguments[$inputKey]);
        }

        $headers = [];

        if ($this->definition['idempotencyKey'] ?? false) {
            $key = $arguments['idempotency_key'] ?? null;
            $headers['Idempotency-Key'] = is_string($key) && $key !== '' ? $key : (string) Str::uuid();
            unset($arguments['idempotency_key']);
        }

        return $this->bridge->call(
            $this->request,
            (string) $this->definition['method'],
            (string) $this->definition['route'],
            $routeParameters,
            $arguments,
            $headers,
        );
    }
}
