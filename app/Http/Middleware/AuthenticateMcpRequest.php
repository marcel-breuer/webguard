<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AuthenticateMcpRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        auth()->shouldUse('sanctum');

        if (! auth('sanctum')->check()) {
            $metadata = rtrim((string) config('app.url'), '/') . '/.well-known/oauth-protected-resource';
            return response('', 401)->header('WWW-Authenticate', 'Bearer resource_metadata="' . $metadata . '"');
        }
        return $next($request);
    }
}
