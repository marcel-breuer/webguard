<?php

declare(strict_types=1);

namespace App\Console\Commands\Notifications;

use App\Mail\UnreadNotificationsReminderMail;
use App\Models\User;
use App\Services\NotificationBoardService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

#[Description('Sends email reminders to users with unread board notifications according to their profile settings.')]
#[Signature('notifications:remind-unread-weekly')]
class SendUnreadNotificationsReminderCommand extends Command
{
    public function __construct(private readonly NotificationBoardService $notificationBoardService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $unreadNotificationCountsByUser = $this->notificationBoardService->getUnreadNotificationCountsByUser();

        if ($unreadNotificationCountsByUser->isEmpty()) {
            return Command::SUCCESS;
        }

        $users = User::query()
            ->whereIn('id', $unreadNotificationCountsByUser->keys())
            ->whereNotNull('email_verified_at')
            ->whereNull('suspended_at')
            ->where('unread_notifications_reminder_enabled', true)
            ->get();

        foreach ($users as $user) {
            $frequency = $user->unread_notifications_reminder_frequency ?: 'daily';

            if (! $this->isDue($frequency)) {
                continue;
            }

            $unreadNotificationsCount = (int) ($unreadNotificationCountsByUser->get($user->id) ?? 0);
            if ($unreadNotificationsCount < 1) {
                continue;
            }
            if (blank($user->email)) {
                continue;
            }

            try {
                Mail::to($user->email)->send(
                    (new UnreadNotificationsReminderMail($unreadNotificationsCount, $user))
                        ->locale($user->mailLocale())
                );
            } catch (Throwable $throwable) {
                Log::error('Failed to send unread notifications reminder.', [
                    'user_id' => $user->id,
                    'exception' => $throwable->getMessage(),
                ]);
            }
        }

        return Command::SUCCESS;
    }

    private function isDue(string $frequency): bool
    {
        return match ($frequency) {
            'monthly' => Date::now()->day === 1,
            'weekly' => Date::now()->isMonday(),
            default => true,
        };
    }
}
