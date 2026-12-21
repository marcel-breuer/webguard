<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use App\Models\Monitoring;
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
        $toolName = (string) ($this->definition['name'] ?? 'unknown');
        if (($this->definition['access'] ?? null) === 'write') {
            $user = $this->request->user();
            if ($user !== null) {
                $token = $user->currentAccessToken();
                activity('mcp')
                    ->causedBy($user)
                    ->performedOn($user)
                    ->event('mcp_write')
                    ->withProperties([
                        'source' => 'mcp',
                        'tool' => $toolName,
                        'key_id' => $token->getKey(),
                        'dry_run' => (bool) ($arguments['dry_run'] ?? false),
                        'arguments' => $this->bridge->redact($arguments),
                    ])
                    ->log('mcp_write');
            }
        }
        $dryRun = (bool) ($arguments['dry_run'] ?? false);
        unset($arguments['dry_run']);
        if ($dryRun) {
            $this->validateSchema($arguments);

            if (in_array($toolName, ['pause_monitoring', 'resume_monitoring'], true)) {
                $monitoringId = (string) $arguments['monitoring_id'];
                $user = $this->request->user();
                $monitoring = Monitoring::query()->find($monitoringId);
                if ($monitoring === null || $user === null || $user->isDemo() || ! $monitoring->isManageableBy($user)) {
                    throw new \Mcp\Server\Exception\ToolCallException('HTTP 403: This monitoring cannot be managed.');
                }
                $fromStatus = $monitoring->status->value;

                return [
                    'dry_run' => true,
                    'executed' => false,
                    'would_change' => [
                        'monitoring_id' => $monitoringId,
                        'name' => $monitoring->name,
                        'from_status' => $fromStatus,
                        'to_status' => $toolName === 'pause_monitoring' ? 'paused' : 'active',
                    ],
                ];
            }

            return [
                'dry_run' => true,
                'executed' => false,
                'would_call' => [
                    'method' => $this->definition['method'],
                    'route' => $this->definition['route'],
                    'arguments' => $this->bridge->redact($arguments),
                ],
                'validation' => 'schema',
            ];
        }
        $hasCursor = array_key_exists('cursor', $arguments);
        $page = 0;
        if ($hasCursor) {
            $decodedCursor = base64_decode((string) $arguments['cursor'], true);
            if ($decodedCursor === false || filter_var($decodedCursor, FILTER_VALIDATE_INT) === false || (int) $decodedCursor < 1) {
                throw new \Mcp\Server\Exception\ToolCallException('The cursor is invalid.');
            }
            $page = (int) $decodedCursor;
            unset($arguments['cursor']);
        }
        $isCheckHistory = ($this->definition['name'] ?? null) === 'get_monitoring_checks';
        if ($hasCursor && $isCheckHistory) {
            $arguments['offset'] = $page;
        }
        $schema = $this->definition['schema'];
        $isPagedList = array_key_exists('page', $schema) && array_key_exists('per_page', $schema);
        if ($hasCursor && $isPagedList) {
            $arguments['page'] = max(1, $page);
        }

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

        $result = $this->bridge->call(
            $this->request,
            (string) $this->definition['method'],
            (string) $this->definition['route'],
            $routeParameters,
            $arguments,
            $headers,
        );

        if ($isCheckHistory) {
            $hasMore = (bool) ($result['has_more'] ?? false);
            $result['truncated'] = $hasMore || ($result['truncated'] ?? false) === true;
            $result['next_cursor'] = $hasMore ? base64_encode((string) ($result['next_offset'] ?? 0)) : null;

            return $result;
        }

        if (! $isPagedList) {
            return $result;
        }

        $currentPage = (int) ($result['meta']['current_page'] ?? $arguments['page'] ?? 1);
        $lastPage = (int) ($result['meta']['last_page'] ?? $currentPage);
        $result['next_cursor'] = $currentPage < $lastPage ? base64_encode((string) ($currentPage + 1)) : null;
        $result['truncated'] = $currentPage < $lastPage || ($result['truncated'] ?? false) === true;

        return $result;
    }

    /** @param array<string, mixed> $arguments */
    private function validateSchema(array $arguments): void
    {
        $schema = $this->definition['schema'];
        foreach ($this->definition['required'] as $required) {
            if (! array_key_exists($required, $arguments)) {
                throw new \Mcp\Server\Exception\ToolCallException("The {$required} field is required.");
            }
        }
        if (! ($this->definition['additional'] ?? false)) {
            foreach (array_keys($arguments) as $key) {
                if (! array_key_exists($key, $schema)) {
                    throw new \Mcp\Server\Exception\ToolCallException("The {$key} field is not supported.");
                }
            }
        }
        foreach ($schema as $key => $rule) {
            if (! array_key_exists($key, $arguments)) {
                continue;
            }
            $value = $arguments[$key];
            $types = (array) ($rule['type'] ?? '');
            $valid = $value === null && in_array('null', $types, true)
                || in_array('string', $types, true) && is_string($value)
                || in_array('integer', $types, true) && is_int($value)
                || in_array('number', $types, true) && is_numeric($value)
                || in_array('boolean', $types, true) && is_bool($value)
                || in_array('array', $types, true) && is_array($value);
            if (! $valid || isset($rule['enum']) && ! in_array($value, $rule['enum'], true)) {
                throw new \Mcp\Server\Exception\ToolCallException("The {$key} field is invalid.");
            }
        }
    }
}
