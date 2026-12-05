<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Incidents\AcknowledgeIncident;
use App\Models\Incident;
use App\Models\Monitoring;
use App\Models\User;
use App\Services\IncidentAcknowledgementLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class IncidentAcknowledgementController extends Controller
{
    public function show(Incident $incident, string $recipient): View
    {
        $user = User::query()->findOrFail($recipient);
        abort_unless($this->canAcknowledge($incident, $user), 403);
        app()->setLocale($user->locale ?? config('app.locale'));

        return view('incidents.acknowledge', [
            'postUrl' => URL::temporarySignedRoute(
                'incidents.acknowledge.store',
                now()->addDays(7),
                ['incident' => $incident->getRouteKey(), 'recipient' => $user->getKey()]
            ),
            'alreadyAcknowledged' => $incident->acknowledged_at !== null,
            'open' => $incident->up_at === null,
        ]);
    }

    public function store(
        Incident $incident,
        string $recipient,
        AcknowledgeIncident $acknowledgeIncident,
        IncidentAcknowledgementLink $link
    ): RedirectResponse {
        $user = User::query()->findOrFail($recipient);
        abort_unless($this->canAcknowledge($incident, $user), 403);
        abort_if($incident->up_at !== null, 410);

        $acknowledgeIncident->execute($incident, $user);

        return redirect()->to($link->for($incident, $user));
    }

    private function canAcknowledge(Incident $incident, User $user): bool
    {
        $monitoring = Monitoring::query()->withoutGlobalScopes()->find($incident->monitoring_id);

        return $monitoring?->isManageableBy($user) ?? false;
    }
}
