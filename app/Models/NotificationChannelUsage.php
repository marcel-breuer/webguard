<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string|null $package_id
 * @property string $channel
 * @property Carbon $period_start
 */
#[Fillable(['user_id', 'package_id', 'channel', 'period_start'])]
#[Table(name: 'notification_channel_usages', key: 'id', keyType: 'string')]
#[WithoutIncrementing]
class NotificationChannelUsage extends Model
{
    use HasUlids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Package, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['period_start' => 'date'];
    }
}
