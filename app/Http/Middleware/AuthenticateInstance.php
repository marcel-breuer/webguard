<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ServerInstance;
use Closure;
use Illuminate\Http\Request;

class AuthenticateInstance
{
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

        $valid = $instance->verifyApiKey($apiKey);

        if ($valid === null) {
            // 503, not 429: the scanner retries server errors and drops client errors.
            return response()->json(['message' => 'Service Unavailable'], 503)->header('Retry-After', '1');
        }

        if (! $valid) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $instance->recordSeen();
        $request->attributes->set('authenticated_instance_code', $instance->code);

        return $next($request);
    }
}
