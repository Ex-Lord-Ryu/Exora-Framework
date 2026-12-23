<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Exora\Core\Application;
use Exora\Http\Request;
use Exora\View\View;

class HomeController
{
    public function index(Request $request): View
    {
        return view('home', [
            'name' => config('app.name', 'Exora'),
            'version' => Application::VERSION,
        ]);
    }

    public function about(): View
    {
        return view('about');
    }
}
