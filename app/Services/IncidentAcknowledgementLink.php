<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Incident;
use App\Models\User;
use Illuminate\Support\Facades\URL;

class IncidentAcknowledgementLink
{
    public function for(Incident $incident, User $recipient): string
    {
        return URL::temporarySignedRoute('incidents.acknowledge.show', now()->addDays(7), [
            'incident' => $incident->getRouteKey(),
            'recipient' => $recipient->getKey(),
        ]);
    }
}
