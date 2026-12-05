<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['on_call_schedule_id', 'name', 'position', 'rotation_type', 'rotation_days', 'handoff_time', 'start_date', 'weekdays', 'starts_at', 'ends_at'])]
#[Table(name: 'on_call_layers', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class OnCallLayer extends Model
{
    use HasUlids;

    /** @return BelongsTo<OnCallSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(OnCallSchedule::class, 'on_call_schedule_id');
    }

    /** @return HasMany<OnCallLayerParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(OnCallLayerParticipant::class)->orderBy('position');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['weekdays' => 'array', 'start_date' => 'date'];
    }
}
