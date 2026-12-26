<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\DemoSandboxPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class BlockDemoWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->isDemo() && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && ! app(DemoSandboxPolicy::class)->allowsWrite($user, $request->route()?->getName())) {
            abort(403);
        }

        return $next($request);
    }
}
