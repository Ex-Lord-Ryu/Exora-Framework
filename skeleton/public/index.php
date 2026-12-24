<?php

declare(strict_types=1);

use Exora\Http\Request;

$app = require __DIR__ . '/../bootstrap/app.php';
$kernel = (require __DIR__ . '/../bootstrap/http.php')($app);

$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
