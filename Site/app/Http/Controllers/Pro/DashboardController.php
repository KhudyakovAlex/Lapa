<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('pro.dashboard');
    }
}
