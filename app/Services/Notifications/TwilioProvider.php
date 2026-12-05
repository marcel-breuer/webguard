<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class TwilioProvider implements SmsProvider, VoiceProvider
{
    public function isConfigured(): bool
    {
        return filled(config('services.twilio.account_sid'))
            && filled(config('services.twilio.auth_token'))
            && filled(config('services.twilio.from'));
    }

    public function send(string $to, string $message): void
    {
        $response = $this->request('Messages.json', ['To' => $to, 'Body' => $message]);

        if (! $response->successful()) {
            throw new RuntimeException('SMS provider request failed.');
        }
    }

    public function call(string $to, string $twiml): void
    {
        $response = $this->request('Calls.json', ['To' => $to, 'Twiml' => $twiml]);

        if (! $response->successful()) {
            throw new RuntimeException('Voice provider request failed.');
        }
    }

    /** @param array<string, string> $data */
    private function request(string $resource, array $data): \Illuminate\Http\Client\Response
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Phone notification provider is not configured.');
        }

        $accountSid = (string) config('services.twilio.account_sid');

        return Http::asForm()
            ->withBasicAuth($accountSid, (string) config('services.twilio.auth_token'))
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/{$resource}", [
                'From' => (string) config('services.twilio.from'),
                ...$data,
            ]);
    }
}
