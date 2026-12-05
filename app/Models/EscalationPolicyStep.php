<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $escalation_policy_id
 * @property int $position
 * @property int $delay_minutes
 * @property string $target_type
 * @property string|null $target_user_id
 * @property string|null $target_schedule_id
 * @property string|null $channel
 */
#[Fillable(['escalation_policy_id', 'position', 'delay_minutes', 'target_type', 'target_user_id', 'target_schedule_id', 'channel'])]
#[Table(name: 'escalation_policy_steps', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class EscalationPolicyStep extends Model
{
    use HasUlids;

    /** @return BelongsTo<EscalationPolicy, $this> */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(EscalationPolicy::class, 'escalation_policy_id');
    }

    /** @return BelongsTo<User, $this> */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return BelongsTo<OnCallSchedule, $this> */
    public function targetSchedule(): BelongsTo
    {
        return $this->belongsTo(OnCallSchedule::class, 'target_schedule_id');
    }
}
