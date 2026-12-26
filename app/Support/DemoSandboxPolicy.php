<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;

final class DemoSandboxPolicy
{
    private const ALLOWED_ROUTES = [
        'app.maintenance.store',
        'app.incidents.acknowledge',
    ];

    public function allows(User $user, ?string $routeName): bool
    {
        return $user->isDemo() && in_array($routeName, self::ALLOWED_ROUTES, true);
    }
}
