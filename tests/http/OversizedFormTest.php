<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Core\Application;
use Exora\Http\HttpKernel;
use Exora\Http\Request;
use Exora\Http\Router\Router;
use PHPUnit\Framework\TestCase;

class OversizedFormTest extends TestCase
{
    public function test_a_form_above_post_max_size_is_answered_with_413(): void
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        if ($limit <= 0) {
            $this->markTestSkipped('post_max_size is unlimited.');
        }

        $router = new Router();
        $router->post('/upload', fn (): string => 'ok');
        $kernel = new HttpKernel(new Application(sys_get_temp_dir()), $router);
        $send = static fn (int $length, string $type): int => $kernel->handle(Request::create('/upload', 'POST', [], [], [], [
            'CONTENT_LENGTH' => (string) $length,
            'CONTENT_TYPE' => $type,
        ]))->getStatusCode();

        $this->assertSame(413, $send($limit + 1, 'multipart/form-data; boundary=x'));
        $this->assertSame(200, $send($limit, 'multipart/form-data; boundary=x'));
        // PHP keeps other bodies, such as JSON, so they are not refused here.
        $this->assertSame(200, $send($limit + 1, 'application/json'));
    }
}
