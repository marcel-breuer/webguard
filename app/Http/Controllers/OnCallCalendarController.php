<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Services\Teams\OnCallScheduleResolver;
use Illuminate\Http\Response;

final class OnCallCalendarController extends Controller
{
    public function __invoke(Team $team, User $user, OnCallScheduleResolver $resolver): Response
    {
        abort_unless($team->isMember($user), 404);
        $events = $team->onCallSchedules()->with('layers.participants.user')->get()
            ->flatMap(fn ($schedule) => collect($resolver->nextShifts($schedule, limit: 50))
                ->filter(fn (array $shift): bool => $shift['user']->id === $user->id)
                ->map(fn (array $shift): array => [...$shift, 'schedule_id' => $schedule->id, 'schedule_name' => $schedule->name]))
            ->values();

        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//WebGuard//On-call schedule//EN', 'CALSCALE:GREGORIAN'];
        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $event['schedule_id'] . '-' . $event['user']->id . '-' . $event['starts_at']->getTimestamp() . '@webguard';
            $lines[] = 'DTSTAMP:' . now()->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTSTART:' . $event['starts_at']->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:' . $event['ends_at']->utc()->format('Ymd\THis\Z');
            $lines[] = 'SUMMARY:' . $this->escape($event['schedule_name']);
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $value);
    }
}
