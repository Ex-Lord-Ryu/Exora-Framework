<?php

declare(strict_types=1);

namespace Exora\Tests\Http;

use Exora\Http\Message\Stream;
use Exora\Http\Message\UploadedFile;
use Exora\Http\Message\Uri;
use Exora\Http\Request;
use Exora\Http\Response;
use PHPUnit\Framework\TestCase;

class HttpMessageTest extends TestCase
{
    public function test_request_capture_reads_superglobals(): void
    {
        $originalServer = $_SERVER;
        $originalGet = $_GET;
        $originalPost = $_POST;
        $originalFiles = $_FILES;
        $originalCookie = $_COOKIE;

        try {
            $_SERVER = [
                'REQUEST_METHOD' => 'POST',
                'REQUEST_URI' => '/users?page=2',
                'HTTP_HOST' => 'example.test',
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
            ];
            $_GET = ['page' => '2'];
            $_POST = ['name' => 'Exora'];
            $_FILES = [];
            $_COOKIE = ['session' => 'abc'];

            $request = Request::capture();

            $this->assertSame('POST', $request->getMethod());
            $this->assertSame('/users', $request->path());
            $this->assertSame('2', $request->query('page'));
            $this->assertSame('Exora', $request->input('name'));
            $this->assertSame('Exora', $request->input('page') === '2' ? 'Exora' : null);
            $this->assertSame('abc', $request->getCookieParams()['session']);
            $this->assertTrue($request->expectsJson());
            $this->assertSame('example.test', $request->getUri()->getHost());
        } finally {
            $_SERVER = $originalServer;
            $_GET = $originalGet;
            $_POST = $originalPost;
            $_FILES = $originalFiles;
            $_COOKIE = $originalCookie;
        }
    }

    public function test_request_create_with_json_content(): void
    {
        $request = Request::create('/api/users', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"name":"Exora","tags":["a"]}');

        $this->assertTrue($request->isJson());
        $this->assertSame('Exora', $request->input('name'));
        $this->assertSame('a', $request->input('tags.0'));
        $this->assertTrue($request->has('name'));
        $this->assertSame(['name' => 'Exora'], $request->only('name'));
        $this->assertSame(['tags' => ['a']], $request->except(['name']));
    }

    public function test_request_headers_are_case_insensitive(): void
    {
        $request = Request::create('/api', 'GET', [], [], [], ['HTTP_X_API_KEY' => 'secret', 'HTTP_AUTHORIZATION' => 'Bearer token123']);

        $this->assertTrue($request->hasHeader('x-api-key'));
        $this->assertSame('secret', $request->header('X-Api-Key'));
        $this->assertSame('token123', $request->bearerToken());
    }

    public function test_request_expects_json_detection(): void
    {
        $this->assertTrue(Request::create('/', 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json'])->expectsJson());
        $this->assertTrue(Request::create('/', 'GET', [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'])->expectsJson());
        $this->assertFalse(Request::create('/', 'GET', [], [], [], ['HTTP_ACCEPT' => 'text/html'])->expectsJson());
        $this->assertFalse(Request::create('/', 'GET')->expectsJson());
    }

    public function test_request_with_immutable_methods(): void
    {
        $request = Request::create('/old', 'GET');
        $new = $request->withMethod('put')->withUri(new Uri('https://exora.test/new?x=1'))->withHeader('X-Test', 'yes');

        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('PUT', $new->getMethod());
        $this->assertSame('/new', $new->path());
        $this->assertSame('yes', $new->header('X-Test'));
        $this->assertFalse($request->hasHeader('X-Test'));
    }

    public function test_request_file_helper(): void
    {
        $file = new UploadedFile('/tmp/phpXXXX', 'avatar.png', 'image/png', 1234, UPLOAD_ERR_OK);
        $request = Request::create('/upload', 'POST', [], [], ['avatar' => $file]);

        $this->assertSame($file, $request->file('avatar'));
        $this->assertNull($request->file('missing'));
        $this->assertSame('avatar.png', $request->file('avatar')->getClientFilename());
    }

    public function test_response_json_sets_status_and_content_type(): void
    {
        $response = Response::json(['ok' => true], 201);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('application/json; charset=UTF-8', $response->getHeaderLine('Content-Type'));
        $this->assertSame('{"ok":true}', (string) $response->getBody());
        $this->assertSame('Created', $response->getReasonPhrase());
    }

    public function test_response_make_no_content_redirect(): void
    {
        $this->assertSame('hello', (string) Response::make('hello')->getBody());
        $this->assertSame('text/html; charset=UTF-8', Response::make('hello')->getHeaderLine('Content-Type'));
        $this->assertSame(204, Response::noContent()->getStatusCode());
        $this->assertSame('/home', Response::redirect('/home')->getHeaderLine('Location'));
        $this->assertSame(302, Response::redirect('/home')->getStatusCode());
    }

    public function test_response_stream_writes_into_body(): void
    {
        $response = Response::stream(function ($out): void {
            fwrite($out, 'chunk-1');
            fwrite($out, 'chunk-2');
        });

        $this->assertSame('chunk-1chunk-2', (string) $response->getBody());
    }

    public function test_response_event_stream_keeps_chunks(): void
    {
        $chunks = (function (): \Generator {
            yield "data: 1\n\n";
            yield "data: 2\n\n";
        })();

        $response = Response::eventStream($chunks);

        $this->assertSame('text/event-stream', $response->getHeaderLine('Content-Type'));
        $this->assertSame($chunks, $response->getStreamChunks());
    }

    public function test_response_immutability(): void
    {
        $response = Response::make('a', 200);
        $changed = $response->withStatus(404)->withHeader('X-A', '1')->withoutHeader('Content-Type');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->hasHeader('Content-Type'));
        $this->assertSame(404, $changed->getStatusCode());
        $this->assertSame('1', $changed->getHeaderLine('X-A'));
        $this->assertFalse($changed->hasHeader('Content-Type'));
    }

    public function test_uri_and_stream_basics(): void
    {
        $uri = new Uri('https://user:pass@exora.test:8443/path?q=1#frag');

        $this->assertSame('https', $uri->getScheme());
        $this->assertSame('exora.test', $uri->getHost());
        $this->assertSame(8443, $uri->getPort());
        $this->assertSame('/path', $uri->getPath());
        $this->assertSame('q=1', $uri->getQuery());
        $this->assertSame('frag', $uri->getFragment());
        $this->assertSame('https://user:pass@exora.test:8443/path?q=1#frag', (string) $uri);

        $stream = Stream::fromString('abc');
        $this->assertSame('abc', (string) $stream);
        $this->assertSame(3, $stream->getSize());
        $this->assertTrue($stream->isReadable());
        $stream->write('d');
        $this->assertSame('abcd', (string) $stream);
    }
}
