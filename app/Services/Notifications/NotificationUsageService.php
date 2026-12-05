<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Exceptions\NotificationQuotaExceeded;
use App\Models\NotificationChannelUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class NotificationUsageService
{
    public function reserve(User $user, string $channel): void
    {
        if (! in_array($channel, ['sms', 'voice'], true)) {
            throw new InvalidArgumentException('Unsupported phone notification channel.');
        }

        DB::transaction(function () use ($user, $channel): void {
            $lockedUser = User::query()->lockForUpdate()->with('package')->findOrFail($user->id);
            $package = $lockedUser->package;
            $limit = $package === null ? 0 : (int) ($channel === 'sms'
                ? $package->sms_limit_per_month
                : $package->voice_calls_limit_per_month);
            $periodStart = now()->startOfMonth()->toDateString();
            $used = NotificationChannelUsage::query()
                ->where('user_id', $lockedUser->id)
                ->where('channel', $channel)
                ->whereDate('period_start', $periodStart)
                ->count();

            if ($used >= $limit) {
                throw new NotificationQuotaExceeded();
            }

            NotificationChannelUsage::query()->create([
                'user_id' => $lockedUser->id,
                'package_id' => $package->id,
                'channel' => $channel,
                'period_start' => $periodStart,
            ]);
        });
    }
}
