<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (str_starts_with($permission, 'panel.')) {
            $parts = explode('.', $permission);
            $allowed = count($parts) === 4
                && $parts[0] === 'panel'
                && $user?->hasPanel($parts[2], $parts[1], $parts[3]);
        } else {
            [$type, $action] = array_pad(explode('.', $permission, 2), 2, null);
            $allowed = $type && $action && $user?->hasPermission($type, $action);
        }

        if (! $allowed) {
            abort(403);
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
