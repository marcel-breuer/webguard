<?php

declare(strict_types=1);

namespace App\Actions\Incidents;

use App\Models\Incident;
use App\Models\IncidentTimelineEvent;
use App\Models\Monitoring;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class AcknowledgeIncident
{
    public function execute(Incident $incident, User $user): bool
    {
        return $this->setAcknowledged($incident, $user, true);
    }

    public function executeForNotifiedTeamMember(Incident $incident, User $user): bool
    {
        return $this->setAcknowledged($incident, $user, true, allowTeamMember: true);
    }

    public function unacknowledge(Incident $incident, User $user): bool
    {
        return $this->setAcknowledged($incident, $user, false);
    }

    private function setAcknowledged(Incident $incident, User $user, bool $acknowledge, bool $allowTeamMember = false): bool
    {
        return DB::transaction(function () use ($incident, $user, $acknowledge, $allowTeamMember): bool {
            $incident = Incident::query()
                ->whereKey((string) $incident->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $monitoring = Monitoring::query()
                ->withoutGlobalScopes()
                ->findOrFail($incident->monitoring_id);

            $isNotifiedTeamMember = $allowTeamMember && $monitoring->team_id !== null
                && $monitoring->team()->whereHas('memberships', fn ($query) => $query->where('user_id', $user->id))->exists();
            if (! $monitoring->isManageableBy($user) && ! $isNotifiedTeamMember) {
                throw new AuthorizationException();
            }

            if ($incident->up_at !== null || ($acknowledge === ($incident->acknowledged_at !== null))) {
                return false;
            }

            $occurredAt = now();
            $incident->forceFill($acknowledge ? [
                'acknowledged_at' => $occurredAt,
                'acknowledged_by' => $user->getKey(),
                'next_escalation_at' => null,
                'escalation_stopped_at' => $occurredAt,
            ] : [
                'acknowledged_at' => null,
                'acknowledged_by' => null,
            ])->save();

            IncidentTimelineEvent::query()->create([
                'incident_id' => $incident->getKey(),
                'title' => $acknowledge ? 'Incident acknowledged' : 'Incident unacknowledged',
                'occurred_at' => $occurredAt,
                'source_type' => 'acknowledgement',
                'actor_user_id' => $user->getKey(),
            ]);

            return true;
        });
    }
}
