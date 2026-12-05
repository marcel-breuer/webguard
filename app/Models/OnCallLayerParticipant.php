<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['on_call_layer_id', 'user_id', 'position'])]
#[Table(name: 'on_call_layer_participants', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class OnCallLayerParticipant extends Model
{
    use HasUlids;

    /** @return BelongsTo<OnCallLayer, $this> */
    public function layer(): BelongsTo
    {
        return $this->belongsTo(OnCallLayer::class, 'on_call_layer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
