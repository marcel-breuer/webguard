<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Notifications;

use App\Services\Notifications\TwilioSignatureValidator;
use PHPUnit\Framework\TestCase;

final class TwilioSignatureValidatorTest extends TestCase
{
    public function test_it_accepts_a_valid_signature_for_the_exact_url_and_parameters(): void
    {
        $url = 'https://webguard.example/api/twilio/voice/acknowledge/incident-id/user-id';
        $parameters = ['Digits' => '1', 'To' => '+14155552671'];
        $signature = $this->signature($url, $parameters, 'auth-token');

        self::assertTrue((new TwilioSignatureValidator())->isValid($url, $parameters, $signature, 'auth-token'));
    }

    public function test_it_rejects_a_signature_when_url_parameters_or_token_change(): void
    {
        $url = 'https://webguard.example/api/twilio/voice/acknowledge/incident-id/user-id';
        $parameters = ['Digits' => '1', 'To' => '+14155552671'];
        $signature = $this->signature($url, $parameters, 'auth-token');
        $validator = new TwilioSignatureValidator();

        self::assertFalse($validator->isValid($url . '/', $parameters, $signature, 'auth-token'));
        self::assertFalse($validator->isValid($url, ['Digits' => '2', 'To' => '+14155552671'], $signature, 'auth-token'));
        self::assertFalse($validator->isValid($url, $parameters, $signature, 'other-token'));
        self::assertFalse($validator->isValid($url, $parameters, '', 'auth-token'));
    }

    /** @param array<string, string> $parameters */
    private function signature(string $url, array $parameters, string $token): string
    {
        ksort($parameters, SORT_STRING);
        foreach ($parameters as $key => $value) {
            $url .= $key . $value;
        }

        return base64_encode(hash_hmac('sha1', $url, $token, true));
    }
}
