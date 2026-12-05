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

/**
 * @property string $id
 * @property string $team_id
 * @property string $name
 * @property int $repeat_count
 * @property string|null $config_key
 */
#[Fillable(['team_id', 'name', 'repeat_count', 'config_key'])]
#[Table(name: 'escalation_policies', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class EscalationPolicy extends Model
{
    use HasUlids;

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<EscalationPolicyStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(EscalationPolicyStep::class)->orderBy('position');
    }
}
