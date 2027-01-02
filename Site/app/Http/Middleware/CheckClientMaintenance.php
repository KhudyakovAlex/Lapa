<?php

namespace App\Http\Middleware;

use App\Services\ClientMaintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckClientMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (ClientMaintenance::enabled()) {
            $response = response()->view('client.maintenance', [], 503, [
                'Cache-Control' => 'no-store',
                'Retry-After' => '3600',
            ]);
        } else {
            $response = $next($request);
        }

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
