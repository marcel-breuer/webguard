<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class NotificationQuotaExceeded extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The monthly phone notification limit has been reached.');
    }
}
