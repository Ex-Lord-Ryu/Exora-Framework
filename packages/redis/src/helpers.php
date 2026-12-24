<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Redis\Client;

if (!function_exists('redis')) {
    function redis(): Client
    {
        $client = Application::getInstance()?->make(Client::class);

        return $client instanceof Client ? $client : throw new \RuntimeException('Redis is not available.');
    }
}
