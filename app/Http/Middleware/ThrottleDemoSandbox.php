<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class ThrottleDemoSandbox
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isDemo()) {
            $key = 'demo-sandbox:' . $user->id;
            if (RateLimiter::tooManyAttempts($key, 30)) {
                return response()->json(['message' => __('Too Many Attempts.')], 429);
            }
            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }
}
