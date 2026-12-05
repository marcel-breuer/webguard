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

#[Fillable(['team_id', 'name', 'timezone', 'needs_review'])]
#[Table(name: 'on_call_schedules', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class OnCallSchedule extends Model
{
    use HasUlids;

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<OnCallLayer, $this> */
    public function layers(): HasMany
    {
        return $this->hasMany(OnCallLayer::class)->orderBy('position');
    }

    /** @return HasMany<OnCallOverride, $this> */
    public function overrides(): HasMany
    {
        return $this->hasMany(OnCallOverride::class)->orderByDesc('starts_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['needs_review' => 'boolean'];
    }
}
