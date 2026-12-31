<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ThrottleAddressMap
{
    public function handle(Request $request, Closure $next): Response
    {
        $cache = Cache::build([
            'driver' => 'file',
            'path' => sys_get_temp_dir().'/lapa-address-map-'.app()->environment(),
        ]);
        $limiter = new RateLimiter($cache);
        $key = 'address-map:'.$request->ip();
        try {
            $lock = $cache->lock($key.':lock', 3)->betweenBlockedAttemptsSleepFor(10);
            $retry = $lock->block(2, function () use ($limiter, $key) {
                if ($limiter->tooManyAttempts($key, 120)) {
                    return max(1, $limiter->availableIn($key));
                }
                $limiter->hit($key);

                return 0;
            });
        } catch (LockTimeoutException) {
            $retry = 1;
        }

        return $retry
            ? response()->json(['message' => 'Слишком много запросов. Повторите поиск позже.'], 429, ['Retry-After' => $retry])
            : $next($request);
    }
}
