<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Exora\Http\Request;
use Exora\View\View;

class DashboardController
{
    public function index(Request $request): View
    {
        $user = $request->getAttribute('user');
        $joined = strtotime((string) $user->created_at);

        return view('dashboard', [
            'user' => $user,
            'hasPhoto' => (string) $user->avatar !== '',
            'joined' => $joined === false ? '-' : date('d/m/Y', $joined),
        ]);
    }
}
