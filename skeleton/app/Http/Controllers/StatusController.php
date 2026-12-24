<?php

namespace App\Http\Controllers;

class StatusController
{
    /**
     * @return array<string, string>
     */
    public function index(): array
    {
        return ['name' => (string) config('app.name')];
    }

    /**
     * For uptime monitors.
     *
     * @return array<string, string>
     */
    public function health(): array
    {
        return ['status' => 'ok'];
    }
}
