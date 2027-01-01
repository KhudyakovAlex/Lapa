<?php

namespace App\Http\Middleware;

use App\Services\ProAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ProAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->header('X-Pro-Panel') === 'mobile') {
                $request->session()->put('url.intended', route('pro.app'));

                return redirect()->route('pro.login');
            }

            return redirect()->guest(route('pro.login'));
        }

        if ($user->status !== 'active') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('pro.login')->withErrors(['login' => 'Доступ запрещён.']);
        }

        if ($request->isMethod('GET')) {
            $request->attributes->set(ProAccess::class, new ProAccess);
        }
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
