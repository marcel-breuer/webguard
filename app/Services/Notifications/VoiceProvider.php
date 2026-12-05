<?php

declare(strict_types=1);

namespace App\Services\Notifications;

interface VoiceProvider
{
    public function isConfigured(): bool;

    public function call(string $to, string $twiml): void;
}
