<?php

declare(strict_types=1);

namespace Exora\Http\Exception;

use Exora\Core\Application;
use Exora\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Converts any throwable into an HTTP response, in JSON or HTML form,
 * and logs unexpected exceptions.
 */
class Handler
{
    public function __construct(
        protected bool $debug = false,
        protected ?LoggerInterface $logger = null,
    ) {
    }

    public static function fromApplication(Application $app): self
    {
        $logger = null;

        if ($app->has('log')) {
            $manager = $app->make('log');

            if ($manager instanceof \Exora\Core\Log\LogManager) {
                $logger = $manager->channel();
            }
        }

        return new self($app->isDebug(), $logger);
    }

    public function report(Throwable $e): void
    {
        if ($this->logger === null) {
            return;
        }

        $this->logger->error($e->getMessage(), ['exception' => $e]);
    }

    public function render(ServerRequestInterface $request, Throwable $e): ResponseInterface
    {
        $status = 500;
        $headers = [];

        if ($e instanceof HttpException) {
            $status = $e->getStatusCode();
            $headers = $e->getHeaders();
        }

        if ($e instanceof \Exora\Session\TokenMismatchException) {
            $status = 419;
            $e = new HttpException(419, $e->getMessage(), $e);
        }

        // findOrFail() that finds nothing is "not found", not a broken server.
        if (class_exists(\Exora\Database\Orm\ModelNotFoundException::class) && $e instanceof \Exora\Database\Orm\ModelNotFoundException) {
            $status = 404;
            $e = new HttpException(404, 'Not Found', $e);
        }

        if ($status >= 500 && !$e instanceof MaintenanceException) {
            $this->report($e);
        }

        $wantsJson = $this->expectsJson($request);

        if ($e instanceof ValidationException) {
            if ($wantsJson) {
                return Response::json([
                    'message' => $e->getMessage(),
                    'errors' => $e->getErrors(),
                ], 422, $headers);
            }

            $session = $request->getAttribute('session');

            if (!$session instanceof \Exora\Session\Session) {
                $app = Application::getInstance();

                if ($app !== null && $app->has(\Exora\Session\Session::class)) {
                    $resolved = $app->make(\Exora\Session\Session::class);
                    $session = $resolved instanceof \Exora\Session\Session ? $resolved : null;
                }
            }

            if ($session instanceof \Exora\Session\Session) {
                $oldInput = $request instanceof \Exora\Http\Request ? $request->all() : [];
                // Secrets must not be written to the session store.
                unset($oldInput['_token'], $oldInput['_method']);
                $extra = Application::getInstance()?->config('app.dont_flash', []);
                $oldInput = $this->withoutSecrets($oldInput, array_values(array_map('strval', (array) $extra)));
                $session->flashErrors($e->getErrors(), $oldInput);
                $session->save();

                // The Referer is the sender's to write: only back to this site.
                $referer = $request->getHeaderLine('Referer');
                $target = \Exora\Http\Redirector::isLocal($referer, $request) ? $referer : '/';

                return Response::redirect($target, 302, ['Set-Cookie' => $session->cookieHeader()]);
            }
        }

        // Unauthenticated web requests are redirected to the login page.
        if (!$wantsJson && class_exists(\Exora\Auth\AuthenticationException::class) && $e instanceof \Exora\Auth\AuthenticationException) {
            $app = Application::getInstance();
            $login = $app !== null ? $app->config('auth.login', '/login') : '/login';

            return Response::redirect(is_string($login) ? $login : '/login', 302);
        }

        if ($wantsJson) {
            return $this->renderJson($e, $status, $headers);
        }

        return $this->renderHtml($e, $status, $headers);
    }

    /**
     * Render an exception for CLI output.
     */
    public function renderForConsole(Throwable $e): string
    {
        $lines = [
            '[' . $e::class . '] ' . $e->getMessage(),
            'at ' . $e->getFile() . ':' . $e->getLine(),
        ];

        if ($this->debug) {
            $lines[] = '';
            $lines[] = $e->getTraceAsString();
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    protected function renderJson(Throwable $e, int $status, array $headers): ResponseInterface
    {
        $payload = ['message' => $this->publicMessage($e, $status)];

        if ($e instanceof ValidationException) {
            $payload['errors'] = $e->getErrors();
        }

        if ($this->debug && !$e instanceof MaintenanceException) {
            $payload['exception'] = $e::class;
            $payload['file'] = $e->getFile();
            $payload['line'] = $e->getLine();
            $payload['trace'] = explode("\n", $e->getTraceAsString());
        }

        return Response::json($payload, $status, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    protected function renderHtml(Throwable $e, int $status, array $headers): ResponseInterface
    {
        // While debugging, server errors keep the built-in page with the trace.
        $trace = $this->debug && !$e instanceof MaintenanceException;
        $page = $trace && $status >= 500 ? null : $this->errorView($status);

        if ($page !== null) {
            return Response::make($page, $status, $headers);
        }

        $title = $status . ' ' . HttpException::reasonPhrase($status);
        $message = $this->publicMessage($e, $status);

        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>'
            . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</title></head><body style="font-family: system-ui, sans-serif; margin: 3rem;">'
            . '<h1>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</h1>'
            . '<p>' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';

        if ($trace) {
            $html .= '<hr><p><strong>' . htmlspecialchars($e::class, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong><br>'
                . htmlspecialchars($e->getFile() . ':' . $e->getLine(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
                . '<pre style="overflow:auto; background:#f5f5f5; padding:1rem;">'
                . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</pre>';
        }

        $html .= '</body></html>';

        return Response::make($html, $status, $headers);
    }

    /**
     * The application's own page for a status: resources/views/errors/{status}.
     * Null when there is none, or when it fails to render.
     */
    protected function errorView(int $status): ?string
    {
        $app = Application::getInstance();

        if ($app === null || !class_exists(\Exora\View\ViewFactory::class) || !$app->has(\Exora\View\ViewFactory::class)) {
            return null;
        }

        try {
            $views = $app->make(\Exora\View\ViewFactory::class);

            if (!$views instanceof \Exora\View\ViewFactory || !$views->exists('errors.' . $status)) {
                return null;
            }

            return $views->make('errors.' . $status, ['status' => $status])->render();
        } catch (Throwable $failure) {
            $this->report($failure);

            return null;
        }
    }

    protected function publicMessage(Throwable $e, int $status): string
    {
        if ($this->debug) {
            return $e->getMessage();
        }

        if ($e instanceof HttpException) {
            return $e->getMessage() !== '' ? $e->getMessage() : HttpException::reasonPhrase($status);
        }

        return 'Server Error';
    }

    protected function expectsJson(ServerRequestInterface $request): bool
    {
        $path = $request->getUri()->getPath();

        if ($path === '/api' || str_starts_with($path, '/api/')) {
            return true;
        }

        $accept = strtolower($request->getHeaderLine('Accept'));

        if (str_contains($accept, 'application/json') || str_contains($accept, '+json')) {
            return true;
        }

        if ($request->hasHeader('X-Requested-With')) {
            return true;
        }

        $contentType = strtolower($request->getHeaderLine('Content-Type'));

        return str_contains($contentType, '/json') || str_contains($contentType, '+json');
    }

    /**
     * Old input without passwords, PINs, card numbers, and tokens, however deep.
     * "app.dont_flash" adds names of your own.
     *
     * @param array<array-key, mixed> $input
     * @param list<string>            $extra
     *
     * @return array<array-key, mixed>
     */
    private function withoutSecrets(array $input, array $extra): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            $name = strtolower((string) $key);

            if (preg_match('/passw|passwd|secret|token|sandi|card_?number|credit_?card|cvv|cvc|(^|[_-])(pin|otp)($|[_-])/', $name) === 1
                || in_array($name, array_map('strtolower', $extra), true)) {
                continue;
            }

            $clean[$key] = is_array($value) ? $this->withoutSecrets($value, $extra) : $value;
        }

        return $clean;
    }
}
