<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed> $payload */
#[Fillable(['user_id', 'channel', 'payload', 'deliver_after', 'delivered_at'])]
class DeferredNotification extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return ['payload' => 'array', 'deliver_after' => 'datetime', 'delivered_at' => 'datetime'];
    }
}
