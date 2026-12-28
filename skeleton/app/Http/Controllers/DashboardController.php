<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use Exora\Auth\TwoFactor;
use Exora\Http\Request;
use Exora\View\View;

class DashboardController
{
    public function index(Request $request, TwoFactor $twoFactor): View
    {
        $user = $request->getAttribute('user');
        $joined = strtotime((string) $user->created_at);

        $enabled = $twoFactor->enabled($user);

        return view('dashboard', [
            // null: this application does not offer it.
            'twoFactor' => $enabled || $twoFactor->available() ? $enabled : null,
            'user' => $user,
            'hasPhoto' => (string) $user->avatar !== '',
            'activities' => ActivityLog::latest($user->getAuthIdentifier()),
            'joined' => $joined === false ? '-' : date('d/m/Y', $joined),
        ]);
    }
}
