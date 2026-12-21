<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonitoringImportPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::in(['uptimerobot', 'betterstack'])],
            'file' => ['required', 'file', 'max:1024', 'mimetypes:application/json,text/plain,text/csv,application/csv'],
        ];
    }
}
