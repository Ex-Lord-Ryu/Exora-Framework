<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Exora\View\View;

class HomeController
{
    public function index(): View
    {
        return view('home');
    }

    public function about(): View
    {
        return view('about');
    }
}
