<?php

declare(strict_types=1);

use App\Http\Controllers\ChatController;
use Exora\Ai\Conversation\DatabaseConversationStore;
use Exora\Database\DatabaseManager;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use Exora\Session\Middleware\StartSession;

$app = require __DIR__ . '/../bootstrap/app.php';

// Use the database-backed conversation store.
$manager = $app->make(DatabaseManager::class);
$app->instance(DatabaseConversationStore::class, new DatabaseConversationStore($manager->connection()));

$router = new Router();
$app->instance(Router::class, $router);

$router->get('/', fn (): array => [
    'name' => config('app.name'),
    'provider' => config('ai.default'),
    'endpoints' => ['POST /chat', 'POST /chat/stream', 'GET /chat/{id}/history'],
]);

$router->post('/chat', [ChatController::class, 'send']);
$router->post('/chat/stream', [ChatController::class, 'stream']);
$router->get('/chat/{id}/history', [ChatController::class, 'history']);

$kernel = new HttpKernel($app, $router);
// The session cookie identifies who owns a conversation (SameSite=Lax).
$kernel->pushMiddleware(StartSession::class);

$request = Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
