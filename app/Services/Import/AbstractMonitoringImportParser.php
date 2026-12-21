<?php

declare(strict_types=1);

namespace App\Services\Import;

use Illuminate\Support\Str;

abstract class AbstractMonitoringImportParser
{
    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{monitorings: list<array<string, mixed>>, unsupported: list<array{item: string, reason: string}>}
     */
    public function parse(array $rows): array
    {
        $monitorings = [];
        $unsupported = [];
        foreach ($rows as $index => $row) {
            $itemName = $this->string($row, 'name') ?: 'Item '.($index + 1);
            $monitoring = $this->convert($row);
            if ($monitoring === null) {
                $unsupported[] = ['item' => $itemName, 'reason' => $this->unsupportedReason($row)];

                continue;
            }
            $monitorings[] = $monitoring;
        }

        return ['monitorings' => $monitorings, 'unsupported' => $unsupported];
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    abstract protected function convert(array $row): ?array;

    /** @param array<string, mixed> $row */
    abstract protected function unsupportedReason(array $row): string;

    /** @param array<string, mixed> $row */
    protected function string(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @param array<string, mixed> $row */
    protected function identity(array $row, string $prefix, string $name): string
    {
        $identity = $this->string($row, 'id') ?? $name;
        $slug = Str::slug($identity);

        return substr($prefix.'-'.($slug !== '' ? $slug : 'item'), 0, 64);
    }

    protected function intervalMinutes(mixed $seconds): ?int
    {
        if (! is_numeric($seconds) || (int) $seconds < 60) {
            return null;
        }

        return max(1, (int) round(((int) $seconds) / 60));
    }
}
