<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Incidents\AcknowledgeIncident;
use App\Http\Controllers\Controller;
use App\Models\Incident;
use App\Models\User;
use App\Models\UserPhoneNumber;
use App\Services\Notifications\TwilioSignatureValidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TwilioVoiceAcknowledgementController extends Controller
{
    public function __invoke(
        Request $request,
        string $incident,
        string $user,
        TwilioSignatureValidator $signatureValidator,
        AcknowledgeIncident $acknowledgeIncident,
    ): Response {
        $url = route('twilio.voice.acknowledge', ['incident' => $incident, 'user' => $user]);
        $authToken = (string) config('services.twilio.auth_token');
        if (! $signatureValidator->isValid($url, $request->post(), (string) $request->header('X-Twilio-Signature'), $authToken)) {
            return response('Forbidden', 403);
        }

        $incidentModel = Incident::query()->find($incident);
        $userModel = User::query()->find($user);
        $phone = $userModel
            ? UserPhoneNumber::query()->where('user_id', $userModel->id)->whereNotNull('verified_at')->first()
            : null;
        $to = $request->input('To');
        if (! $incidentModel || ! $userModel || ! $phone || ! is_string($to) || ! hash_equals($phone->phone_number, $to)) {
            return response('Forbidden', 403);
        }

        $acknowledged = false;
        if ($request->input('Digits') === '1') {
            try {
                $acknowledged = $acknowledgeIncident->executeForNotifiedTeamMember($incidentModel, $userModel);
            } catch (AuthorizationException) {
                return response('Forbidden', 403);
            }
        }

        $locale = $userModel->locale === 'de' ? 'de' : 'en';
        $message = $acknowledged
            ? __('notifications.voice_acknowledged', [], $locale)
            : __('notifications.voice_ack_not_changed', [], $locale);
        $xml = '<Response><Say language="' . ($locale === 'de' ? 'de-DE' : 'en-US') . '">' . htmlspecialchars($message, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</Say></Response>';

        return response($xml)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
