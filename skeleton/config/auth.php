<?php

declare(strict_types=1);

return [
    'default' => 'session',
    'table' => 'users',
    'login' => '/login',
    // Tujuan setelah masuk, dan tujuan halaman tamu bagi yang sudah masuk.
    'home' => '/dashboard',
    'remember_days' => 30,
    'reset_minutes' => 60,
    'policies' => [],
];
