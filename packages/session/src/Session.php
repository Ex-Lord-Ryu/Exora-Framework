<?php

declare(strict_types=1);

namespace Exora\Session;

use Exora\Core\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Session state for one request. Data is loaded lazily from the store and
 * persisted at the end of the request (or when save() is called).
 */
class Session
{
    protected bool $started = false;

    protected bool $dirty = false;

    protected bool $destroyed = false;

    protected bool $migrated = false;

    protected bool $regenerated = false;

    protected string $id = '';

    protected bool $secureRequest = false;

    /** @var array<string, mixed> */
    protected array $requestCookies = [];

    /** @var array<string, array{value: string, maxAge: int}> */
    protected array $queuedCookies = [];

    /** @var array<string, mixed> */
    protected array $data = [];

    /** @var array<string, mixed> as read at the start, to tell what changed */
    private array $loaded = [];

    /** @var array<string, mixed> */
    protected array $flashNew = [];

    /** @var list<string> */
    protected array $flashOld = [];

    public function __construct(
        protected SessionStore $store,
        protected SessionConfig $config,
    ) {
    }

    /**
     * Start the session using the cookie from the request (or a new id).
     */
    public function start(ServerRequestInterface $request): void
    {
        if ($this->started) {
            return;
        }

        $cookieName = $this->config->cookie;
        $cookies = $request->getCookieParams();
        $this->requestCookies = $cookies;
        $this->queuedCookies = [];
        $id = $cookies[$cookieName] ?? null;

        if (is_string($id) && preg_match('/^[A-Za-z0-9]{40,64}$/', $id) === 1) {
            $this->id = $id;
        } else {
            $this->id = $this->generateId();
        }

        $this->secureRequest = $request->getUri()->getScheme() === 'https'
            || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';

        $loaded = $this->store->read($this->id);

        // However busy it stays, a stolen session stops working some day.
        $limit = $this->config->absoluteLifetime * 60;

        if ($limit > 0 && isset($loaded['_born']) && time() - (int) $loaded['_born'] > $limit) {
            $this->store->destroy($this->id);
            $loaded = [];
        }

        // Never adopt an id the server does not know (expired or forged).
        if ($loaded === []) {
            $this->id = $this->generateId();
        }

        $this->data = $loaded + ['_born' => time()];
        $this->loaded = $loaded;
        $this->started = true;

        // Age flash data from the previous request.
        $this->ageFlashData();
    }

    /**
     * Ensure the session is started even outside an HTTP request (e.g. console/tests).
     */
    public function startNew(): void
    {
        if ($this->started) {
            return;
        }

        $this->id = $this->generateId();
        $this->data = [];
        $this->started = true;
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function getId(): string
    {
        $this->startNew();

        return $this->id;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->startNew();

        return Arr::get($this->data, $key, $default);
    }

    public function has(string $key): bool
    {
        $this->startNew();

        return Arr::has($this->data, $key);
    }

    public function put(string $key, mixed $value = null): void
    {
        $this->startNew();
        Arr::set($this->data, $key, $value);
        $this->dirty = true;
    }

    /**
     * Store a value only if it does not exist.
     */
    public function add(string $key, mixed $value): void
    {
        if (!$this->has($key)) {
            $this->put($key, $value);
        }
    }

    /**
     * @param array<string, mixed> $values
     */
    public function merge(array $values): void
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value);
        }
    }

    public function forget(string ...$keys): void
    {
        $this->startNew();

        foreach ($keys as $key) {
            Arr::forget($this->data, $key);
        }

        $this->dirty = true;
    }

    public function flush(): void
    {
        $this->startNew();
        $this->data = [];
        $this->dirty = true;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $this->startNew();

        return $this->data;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    // ---------------------------------------------------------------------
    // Flash data (available for the next request only)
    // ---------------------------------------------------------------------

    /**
     * @param array<string, mixed>|string $key
     */
    public function flash(string|array $key, mixed $value = null): void
    {
        $this->startNew();

        $items = is_array($key) ? $key : [$key => $value];

        foreach ($items as $k => $v) {
            $this->put($k, $v);
            $this->flashNew[$k] = true;
        }
    }

    /**
     * Reflash all current flash data so it survives one more request.
     */
    public function reflash(): void
    {
        foreach ($this->flashOld as $key) {
            $this->flashNew[$key] = true;
        }
    }

    public function keep(string ...$keys): void
    {
        foreach ($keys as $key) {
            if (in_array($key, $this->flashOld, true)) {
                $this->flashNew[$key] = true;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getFlashData(): array
    {
        $result = [];

        foreach ($this->flashOld as $key) {
            $result[$key] = $this->get($key);
        }

        return $result;
    }

    /**
     * Flash validation errors and old input for the next request (web redirects).
     *
     * @param array<string, list<string>> $errors
     * @param array<string, mixed> $oldInput
     */
    public function flashErrors(array $errors, array $oldInput = []): void
    {
        $this->flash('_errors', $errors);

        if ($oldInput !== []) {
            $this->flash('_old_input', $oldInput);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function getErrors(): array
    {
        $errors = $this->get('_errors', []);

        return is_array($errors) ? $errors : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getOldInput(): array
    {
        $old = $this->get('_old_input', []);

        return is_array($old) ? $old : [];
    }

    protected function ageFlashData(): void
    {
        // Storage layout from the previous request:
        //   _flash_new = keys flashed in the previous request (readable now, expire after this request)
        //   _flash_old = keys that were already readable in the previous request (expire now)
        $storedNew = $this->data['_flash_new'] ?? [];
        $storedOld = $this->data['_flash_old'] ?? [];

        unset($this->data['_flash_new'], $this->data['_flash_old']);

        if ($storedNew !== [] || $storedOld !== []) {
            $this->dirty = true;
        }

        if (is_array($storedOld)) {
            foreach ($storedOld as $key) {
                if (is_string($key)) {
                    Arr::forget($this->data, $key);
                    $this->dirty = true;
                }
            }
        }

        $this->flashNew = [];
        $this->flashOld = [];

        if (is_array($storedNew)) {
            foreach ($storedNew as $key) {
                if (is_string($key)) {
                    $this->flashOld[] = $key;
                }
            }
        }
    }

    // ---------------------------------------------------------------------
    // Lifecycle
    // ---------------------------------------------------------------------

    /**
     * Regenerate the session id (call after login/logout).
     */
    public function regenerate(bool $destroyOld = true): void
    {
        $this->startNew();

        $oldId = $this->id;

        if ($destroyOld) {
            $this->store->destroy($oldId);
        }

        $this->id = $this->generateId();
        $this->data['_born'] = time();
        $this->regenerated = true;
        $this->dirty = true;
    }

    /**
     * Destroy the session and start a fresh one (logout).
     */
    public function invalidate(): void
    {
        $this->startNew();

        $this->store->destroy($this->id);
        $this->data = [];
        $this->flashNew = [];
        $this->flashOld = [];
        $this->id = $this->generateId();
        $this->destroyed = true;
        $this->dirty = true;
    }

    /**
     * Remove expired sessions from the store.
     */
    public function collectGarbage(): void
    {
        $this->store->gc($this->config->lifetime * 60);
    }

    /**
     * What this request changed, on top of what is stored now.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>|null null when the session no longer exists
     */
    private function mergeWithStored(array $data): ?array
    {
        $current = $this->store->read($this->id);

        if ($current === []) {
            return null;
        }

        foreach (array_keys($this->loaded + $data) as $key) {
            if (!array_key_exists($key, $data)) {
                unset($current[$key]);
            } elseif (!array_key_exists($key, $this->loaded) || $this->loaded[$key] !== $data[$key]) {
                $current[$key] = $data[$key];
            }
        }

        return $current;
    }

    /**
     * Persist the session at the end of the request.
     */
    public function save(): void
    {
        if (!$this->started) {
            return;
        }

        if (!$this->dirty && !$this->regenerated) {
            return;
        }

        $data = $this->data;

        // Flash keys read during this request expire now unless they were re-flashed.
        foreach (array_diff($this->flashOld, array_keys($this->flashNew)) as $expired) {
            Arr::forget($data, $expired);
        }

        $data['_flash_new'] = array_keys($this->flashNew);
        $data['_flash_old'] = array_values(array_diff($this->flashOld, array_keys($this->flashNew)));

        if ($this->destroyed) {
            $this->store->destroy($this->id);
            $this->destroyed = false;
            $this->loaded = [];
        }

        if ($this->loaded !== [] && !$this->regenerated) {
            $data = $this->mergeWithStored($data);

            // Ended by another request (logout): do not bring it back.
            if ($data === null) {
                return;
            }
        }

        $this->store->write($this->id, $data, $this->config->lifetime);
        $this->loaded = $data;
        $this->dirty = false;
    }

    /**
     * Build the Set-Cookie header value for the current session id.
     */
    public function cookieHeader(): string
    {
        return $this->buildCookie($this->config->cookie, $this->getId(), $this->config->lifetime * 60);
    }

    /**
     * A cookie the client sent, or the value queued for it during this request.
     */
    public function cookie(string $name): ?string
    {
        $value = $this->queuedCookies[$name]['value'] ?? $this->requestCookies[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Send a cookie with the response, with the same protections as the session
     * cookie. A max age of 0 removes it.
     */
    public function queueCookie(string $name, string $value, int $maxAge): void
    {
        $this->queuedCookies[$name] = ['value' => $value, 'maxAge' => $maxAge];
    }

    /**
     * @return list<string>
     */
    public function queuedCookieHeaders(): array
    {
        $headers = [];

        foreach ($this->queuedCookies as $name => $cookie) {
            $headers[] = $this->buildCookie($name, $cookie['value'], $cookie['maxAge']);
        }

        return $headers;
    }

    protected function buildCookie(string $name, string $value, int $maxAge): string
    {
        $parts = [
            $name . '=' . $value,
            'Expires=' . gmdate('D, d M Y H:i:s', time() + $maxAge) . ' GMT',
            'Max-Age=' . $maxAge,
            'Path=' . $this->config->path,
            'HttpOnly',
            'SameSite=' . $this->config->sameSite,
        ];

        if (preg_match('/^\.?[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*$/', $this->config->domain) === 1) {
            $parts[] = 'Domain=' . $this->config->domain;
        }

        if ($this->config->secure ?? $this->secureRequest) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }

    protected function generateId(): string
    {
        return bin2hex(random_bytes(20));
    }
}
