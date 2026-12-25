<?php

declare(strict_types=1);

namespace App\Http\Requests\InternalUi;

use App\Enums\MonitoringLifecycleStatus;
use App\Enums\MonitoringType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonitoringIndexRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search' => ['nullable', 'string', 'max:120'],
            'lifecycle_status' => ['nullable', 'string', Rule::enum(MonitoringLifecycleStatus::class)],
            'tag_ids' => ['nullable', 'array', 'max:20'],
            'tag_ids.*' => ['string', 'ulid'],
            'quick_view' => ['nullable', 'string', Rule::in(['all', 'attention', 'paused', 'maintenance'])],
            'types' => ['nullable', 'array', 'max:8'],
            'types.*' => ['string', Rule::enum(MonitoringType::class)],
            'group' => ['nullable', 'string', 'ulid'],
            'sort' => ['nullable', 'string', Rule::in(['name_asc', 'name_desc', 'status'])],
        ];
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }

    public function search(): ?string
    {
        $search = $this->validated('search');

        return is_string($search) && $search !== '' ? $search : null;
    }

    public function lifecycleStatus(): ?MonitoringLifecycleStatus
    {
        $status = $this->validated('lifecycle_status');

        return is_string($status) ? MonitoringLifecycleStatus::from($status) : null;
    }

    /** @return list<string> */
    public function tagIds(): array
    {
        return array_values($this->validated('tag_ids') ?? []);
    }

    public function quickView(): string
    {
        return (string) ($this->validated('quick_view') ?? 'all');
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_values($this->validated('types') ?? []);
    }

    public function groupId(): ?string
    {
        $group = $this->validated('group');

        return is_string($group) && $group !== '' ? $group : null;
    }

    public function sort(): string
    {
        return (string) ($this->validated('sort') ?? 'name_asc');
    }
}
