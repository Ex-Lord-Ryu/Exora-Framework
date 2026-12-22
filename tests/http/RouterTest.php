<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Http\Exception\MethodNotAllowedHttpException;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Exception\UrlGenerationException;
use Exora\Http\Request;
use Exora\Http\Router\Route;
use Exora\Http\Router\RouteCollection;
use Exora\Http\Router\Router;
use Exora\Http\Router\RouterException;
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    public function test_get_route_matches_and_returns_parameters(): void
    {
        $router = new Router();
        $router->get('/users/{user}', fn () => 'ok');

        [$route, $params] = $router->matchRequest(Request::create('/users/42'));

        $this->assertSame('/users/{user}', $route->uri());
        $this->assertSame(['user' => '42'], $params);
    }

    public function test_route_constraints_restrict_matching(): void
    {
        $router = new Router();
        $router->get('/users/{id}', fn () => 'ok')->where('id', '[0-9]+');

        $this->assertSame(['id' => '123'], $router->matchRequest(Request::create('/users/123'))[1]);

        $this->expectException(NotFoundHttpException::class);
        $router->matchRequest(Request::create('/users/abc'));
    }

    public function test_optional_parameter(): void
    {
        $router = new Router();
        $router->get('/posts/{page?}', fn () => 'ok')->where('page', '[0-9]+');

        $this->assertSame(['page' => '2'], $router->matchRequest(Request::create('/posts/2'))[1]);
        $this->assertSame([], $router->matchRequest(Request::create('/posts'))[1]);
    }

    public function test_optional_parameter_with_default(): void
    {
        $router = new Router();
        $router->get('/posts/{page?}', fn () => 'ok')->defaults(['page' => '1']);

        $this->assertSame(['page' => '1'], $router->matchRequest(Request::create('/posts'))[1]);
    }

    public function test_unknown_route_throws_not_found(): void
    {
        $router = new Router();
        $router->get('/known', fn () => 'ok');

        $this->expectException(NotFoundHttpException::class);
        $router->matchRequest(Request::create('/unknown'));
    }

    public function test_wrong_method_throws_method_not_allowed_with_allow_header(): void
    {
        $router = new Router();
        $router->get('/users', fn () => 'ok');
        $router->post('/users', fn () => 'ok');

        try {
            $router->matchRequest(Request::create('/users', 'DELETE'));
            $this->fail('Expected MethodNotAllowedHttpException');
        } catch (MethodNotAllowedHttpException $e) {
            $this->assertSame(405, $e->getStatusCode());
            $this->assertSame('GET, HEAD, POST', $e->getHeaders()['Allow']);
        }
    }

    public function test_head_request_matches_get_route(): void
    {
        $router = new Router();
        $router->get('/health', fn () => 'ok');

        [$route] = $router->matchRequest(Request::create('/health', 'HEAD'));
        $this->assertSame('/health', $route->uri());
    }

    public function test_groups_apply_prefix_name_and_middleware(): void
    {
        $router = new Router();
        $router->group(['prefix' => 'api', 'name' => 'api', 'middleware' => ['throttle']], function () use ($router): void {
            $router->group(['prefix' => 'v1', 'name' => 'v1'], function () use ($router): void {
                $router->get('/users/{id}', fn () => 'ok')->name('users.show')->middleware('auth');
            });
        });

        $route = $router->getRoutes()->getByName('api.v1.users.show');

        $this->assertSame('/api/v1/users/{id}', $route->uri());
        $this->assertSame(['throttle', 'auth'], $route->getMiddleware());
        $this->assertSame('/api/v1/users/7', $router->url('api.v1.users.show', ['id' => 7]));
    }

    public function test_named_route_url_generation(): void
    {
        $router = new Router();
        $router->get('/users/{user}/posts/{post?}', fn () => 'ok')->name('users.posts');

        $this->assertSame('/users/5/posts/9', $router->url('users.posts', ['user' => 5, 'post' => 9]));
        $this->assertSame('/users/5/posts', $router->url('users.posts', ['user' => 5]));
        $this->assertSame('/users/5/posts?tab=comments', $router->url('users.posts', ['user' => 5, 'tab' => 'comments']));
    }

    public function test_url_generation_throws_for_missing_parameter(): void
    {
        $router = new Router();
        $router->get('/users/{user}', fn () => 'ok')->name('users.show');

        $this->expectException(UrlGenerationException::class);
        $router->url('users.show');
    }

    public function test_url_generation_throws_for_unknown_name(): void
    {
        $router = new Router();

        $this->expectException(UrlGenerationException::class);
        $router->url('nope');
    }

    public function test_duplicate_route_is_rejected(): void
    {
        $router = new Router();
        $router->get('/dup', fn () => 'a');

        $this->expectException(RouterException::class);
        $router->get('/dup', fn () => 'b');
    }

    public function test_duplicate_route_name_is_rejected(): void
    {
        $router = new Router();
        $router->get('/a', fn () => 'a')->name('same');

        $this->expectException(RouterException::class);
        $router->get('/b', fn () => 'b')->name('same');
    }

    public function test_api_resource_registers_expected_routes(): void
    {
        $router = new Router();
        $router->apiResource('posts', FakePostController::class);

        $names = array_map(static fn (Route $r): ?string => $r->getName(), $router->getRoutes()->all());

        $this->assertSame(['posts.index', 'posts.store', 'posts.show', 'posts.update', 'posts.destroy'], $names);
        $this->assertSame('/posts/12', $router->url('posts.show', ['id' => 12]));
    }

    public function test_route_collection_clear(): void
    {
        $collection = new RouteCollection();
        $collection->add(new Route(['GET'], '/x', fn () => 'x'));
        $this->assertSame(1, $collection->count());
        $collection->clear();
        $this->assertSame(0, $collection->count());
    }

    public function test_x_http_method_override_is_honoured(): void
    {
        $router = new Router();
        $router->put('/posts/1', fn () => 'updated');

        $request = Request::create('/posts/1', 'POST', [], [], [], ['HTTP_X_HTTP_METHOD_OVERRIDE' => 'PUT']);

        [$route] = $router->matchRequest($request);
        $this->assertSame(['PUT'], $route->methods());
    }
}

class FakePostController
{
    /** @return array<string, mixed> */
    public function index(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function store(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function show(string $id): array
    {
        return ['id' => $id];
    }

    /** @return array<string, mixed> */
    public function update(string $id): array
    {
        return ['id' => $id];
    }

    /** @return array<string, mixed> */
    public function destroy(string $id): array
    {
        return [];
    }
}
