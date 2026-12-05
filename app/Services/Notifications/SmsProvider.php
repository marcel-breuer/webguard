<?php

declare(strict_types=1);

namespace App\Services\Notifications;

interface SmsProvider
{
    public function isConfigured(): bool;

    public function send(string $to, string $message): void;
}
