<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\Mobile;

use App\Http\Requests\Api\Mobile\Concerns\RequiresMobileIdempotencyKey;
use Illuminate\Foundation\Http\FormRequest;

final class MobileAcknowledgeIncidentRequest extends FormRequest
{
    use RequiresMobileIdempotencyKey;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['idempotency_key' => $this->mobileIdempotencyKeyRules()];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareMobileIdempotencyKey();
    }
}
