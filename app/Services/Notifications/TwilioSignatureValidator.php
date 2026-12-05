<?php

declare(strict_types=1);

namespace App\Services\Notifications;

final class TwilioSignatureValidator
{
    /** @param array<string, mixed> $parameters */
    public function isValid(string $url, array $parameters, string $signature, string $authToken): bool
    {
        if ($signature === '' || $authToken === '') {
            return false;
        }

        ksort($parameters, SORT_STRING);
        $signed = $url;
        foreach ($parameters as $key => $value) {
            if (! is_scalar($value)) {
                return false;
            }
            $signed .= $key . (string) $value;
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $signed, $authToken, true)), $signature);
    }
}
