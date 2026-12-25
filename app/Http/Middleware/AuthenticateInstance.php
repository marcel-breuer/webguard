<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ServerInstance;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthenticateInstance
{
    private const int MAX_FAILED_ATTEMPTS = 10;

    private const int FAILED_ATTEMPT_DECAY_SECONDS = 60;

    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $instanceCode = (string) $request->header('X-INSTANCE-CODE', '');
        $apiKey = (string) $request->header('X-API-KEY', '');

        if ($instanceCode === '' || $apiKey === '') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $instance = ServerInstance::query()
            ->active()
            ->where('code', $instanceCode)
            ->first();

        if (! $instance) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        // The limit guards only the bcrypt path: an already verified key is never blocked by someone else's failures.
        if (! $instance->wasRecentlyVerified($apiKey)) {
            $throttleKey = 'instance-auth-failed:' . $instance->code . '|' . $request->ip();

            if (rescue(static fn (): bool => RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILED_ATTEMPTS), false)) {
                return response()->json(['message' => 'Too Many Attempts.'], 429)
                    ->header('Retry-After', (string) RateLimiter::availableIn($throttleKey));
            }

            if (! $instance->verifyApiKey($apiKey)) {
                rescue(static fn (): int => RateLimiter::hit($throttleKey, self::FAILED_ATTEMPT_DECAY_SECONDS));

                return response()->json(['message' => 'Unauthorized'], 401);
            }
        }

        $instance->recordSeen();
        $request->attributes->set('authenticated_instance_code', $instance->code);

        return $next($request);
    }
}
