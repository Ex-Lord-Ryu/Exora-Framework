<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Exora\Http\Request;
use Exora\View\View;

class DashboardController
{
    public function index(Request $request): View
    {
        return view('dashboard', ['user' => $request->getAttribute('user')]);
    }
}
