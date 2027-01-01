<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('pro.dashboard');
        }

        return response()->view('pro.login')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string'],
        ]);

        $login = mb_strtolower(trim($data['login']));

        if (! Auth::attempt(['login' => $login, 'password' => $data['password'], 'status' => 'active'])) {
            return back()->withErrors(['login' => 'Неверный логин или пароль.'])->onlyInput('login');
        }

        $request->session()->regenerate();

        return redirect()->intended(route($request->boolean('standalone') ? 'pro.app' : 'pro.dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('pro.login');
    }
}
