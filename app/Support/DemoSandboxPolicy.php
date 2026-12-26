<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PersonalAccessToken;
use App\Models\User;

/**
 * Decides which write requests the shared demo account may send.
 */
final class DemoSandboxPolicy
{
    /** Browser actions that demo:reset reverts. */
    private const array SANDBOX_ROUTES = [
        'app.maintenance.store',
        'app.incidents.acknowledge',
    ];

    /** Session and display actions that change no workspace data and send nothing. */
    private const array HARMLESS_ROUTES = [
        'app.session.destroy',
        'app.appearance.update',
        'app.locale.update',
        'app.notifications.read-all',
        'app.notifications.read',
        'app.config.plan',
        'mobile.logout',
        'mobile.notification-board.read-all',
        'mobile.notification-board.read',
    ];

    /** Sandbox actions need a browser session; API tokens of the demo account stay read-only. */
    public function allows(User $user, ?string $routeName): bool
    {
        return $user->isDemo()
            && ! $user->currentAccessToken() instanceof PersonalAccessToken
            && in_array($routeName, self::SANDBOX_ROUTES, true);
    }

    public function allowsWrite(User $user, ?string $routeName): bool
    {
        return $this->allows($user, $routeName) || in_array($routeName, self::HARMLESS_ROUTES, true);
    }
}
