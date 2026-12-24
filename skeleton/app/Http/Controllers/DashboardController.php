<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\ActivityLog;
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
            'activities' => ActivityLog::latest($user->getAuthIdentifier()),
            'joined' => $joined === false ? '-' : date('d/m/Y', $joined),
        ]);
    }
}
