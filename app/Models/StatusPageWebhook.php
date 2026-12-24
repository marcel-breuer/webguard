<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['status_page_id', 'url', 'secret', 'events', 'enabled', 'consecutive_failures', 'disabled_at', 'last_delivered_at', 'last_status_code'])]
class StatusPageWebhook extends Model
{
    use HasUlids;
    /** @use HasFactory<Factory<self>> */ use HasFactory;

    protected function casts(): array
    {
        return ['url' => 'encrypted', 'secret' => 'encrypted', 'events' => 'array', 'enabled' => 'boolean', 'disabled_at' => 'datetime', 'last_delivered_at' => 'datetime'];
    }

    /** @return BelongsTo<StatusPage, $this> */
    public function statusPage(): BelongsTo
    {
        return $this->belongsTo(StatusPage::class);
    }
}
