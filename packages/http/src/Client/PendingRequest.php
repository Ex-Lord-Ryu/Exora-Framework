<?php

declare(strict_types=1);

namespace Exora\Http\Client;

/**
 * One request being prepared. Every setting returns a copy.
 */
class PendingRequest
{
    /** @var array<string, string> */
    private array $headers = [];

    private string $baseUrl = '';

    private int $timeout = 30;

    private int $redirects = 0;

    private int $attempts = 1;

    private int $wait = 0;

    private bool $repeatUnsafe = false;

    private bool $form = false;

    public function __construct(private readonly ?Fake $fake = null)
    {
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): static
    {
        $copy = clone $this;

        foreach ($headers as $name => $value) {
            // A line break would let a value add headers of its own.
            if (preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/', (string) $name) !== 1 || preg_match('/[\r\n\0]/', $value) === 1) {
                throw new \InvalidArgumentException("Invalid header [{$name}].");
            }

            $copy->headers[(string) $name] = $value;
        }

        return $copy;
    }

    public function withToken(string $token, string $type = 'Bearer'): static
    {
        return $this->withHeaders(['Authorization' => trim($type . ' ' . $token)]);
    }

    public function withBasicAuth(string $username, string $password): static
    {
        return $this->withToken(base64_encode($username . ':' . $password), 'Basic');
    }

    public function baseUrl(string $url): static
    {
        $copy = clone $this;
        $copy->baseUrl = rtrim($url, '/');

        return $copy;
    }

    public function timeout(int $seconds): static
    {
        $copy = clone $this;
        $copy->timeout = max(1, $seconds);

        return $copy;
    }

    /**
     * Try again after no connection, 429, or a 5xx. POST and PATCH are only
     * repeated when asked, since the first one may have arrived: a payment
     * could be made twice.
     */
    public function retry(int $times, int $waitMilliseconds = 200, bool $evenPost = false): static
    {
        $copy = clone $this;
        $copy->attempts = max(1, $times);
        $copy->wait = max(0, $waitMilliseconds);
        $copy->repeatUnsafe = $evenPost;

        return $copy;
    }

    /**
     * Send the fields as a form instead of JSON.
     */
    public function asForm(): static
    {
        $copy = clone $this;
        $copy->form = true;

        return $copy;
    }

    public function followRedirects(int $times = 5): static
    {
        $copy = clone $this;
        $copy->redirects = max(0, $times);

        return $copy;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function get(string $url, array $query = []): Response
    {
        return $this->send('GET', $this->withQuery($url, $query));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function head(string $url, array $query = []): Response
    {
        return $this->send('HEAD', $this->withQuery($url, $query));
    }

    /**
     * @param array<mixed>|string $data
     */
    public function post(string $url, array|string $data = []): Response
    {
        return $this->send('POST', $url, $data);
    }

    /**
     * @param array<mixed>|string $data
     */
    public function put(string $url, array|string $data = []): Response
    {
        return $this->send('PUT', $url, $data);
    }

    /**
     * @param array<mixed>|string $data
     */
    public function patch(string $url, array|string $data = []): Response
    {
        return $this->send('PATCH', $url, $data);
    }

    /**
     * @param array<mixed>|string $data
     */
    public function delete(string $url, array|string $data = []): Response
    {
        return $this->send('DELETE', $url, $data);
    }

    /**
     * @param array<mixed>|string $data an array is sent as JSON, or as a form
     */
    public function send(string $method, string $url, array|string $data = []): Response
    {
        $method = strtoupper($method);

        if ($method === '' || preg_match('/^[A-Z]+$/', $method) !== 1) {
            throw new \InvalidArgumentException("Not an HTTP method: {$method}");
        }

        if ($this->baseUrl !== '' && !str_contains($url, '://')) {
            $url = $this->baseUrl . '/' . ltrim($url, '/');
        }

        // Only the web: no file://, no other protocols.
        if ($url === '' || preg_match('#^https?://#i', $url) !== 1) {
            throw new \InvalidArgumentException("Only http and https addresses can be called: {$url}");
        }

        $headers = $this->headers;
        $body = '';

        if (is_string($data)) {
            $body = $data;
        } elseif ($data !== []) {
            $body = $this->form ? http_build_query($data) : json_encode($data, JSON_THROW_ON_ERROR);
            $headers += ['Content-Type' => $this->form ? 'application/x-www-form-urlencoded' : 'application/json'];
        }

        $headers += ['Accept' => 'application/json, */*', 'User-Agent' => 'Exora'];
        $again = $this->repeatUnsafe || !in_array($method, ['POST', 'PATCH'], true);
        $attempts = $again ? $this->attempts : 1;

        for ($attempt = 1;; $attempt++) {
            try {
                $response = $this->fake !== null
                    ? $this->fake->handle($method, $url, $headers, $body)
                    : $this->curl($method, $url, $headers, $body);
            } catch (ConnectionException $e) {
                if ($attempt >= $attempts) {
                    throw $e;
                }

                usleep($this->wait * 1000);

                continue;
            }

            if ($attempt >= $attempts || ($response->status() !== 429 && $response->status() < 500)) {
                return $response;
            }

            usleep($this->wait * 1000);
        }
    }

    /**
     * @param array<string, mixed> $query
     */
    private function withQuery(string $url, array $query): string
    {
        return $query === [] ? $url : $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    /**
     * @param non-empty-string      $method
     * @param non-empty-string      $url
     * @param array<string, string> $headers
     */
    private function curl(string $method, string $url, array $headers, string $body): Response
    {
        $handle = curl_init();
        $received = [];
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        // curl asks permission before a large body; many servers never answer.
        $lines[] = 'Expect:';

        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_FOLLOWLOCATION => $this->redirects > 0,
            CURLOPT_MAXREDIRS => $this->redirects,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $handle, string $line) use (&$received): int {
                // A new status line: forget the headers of the redirect.
                if (str_starts_with($line, 'HTTP/')) {
                    $received = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $received[strtolower(trim($name))][] = trim($value);
                }

                return strlen($line);
            },
        ]);

        if ($method === 'HEAD') {
            curl_setopt($handle, CURLOPT_NOBODY, true);
        } elseif ($body !== '' || in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($handle);

        if ($result === false) {
            throw new ConnectionException("Could not reach {$url}: " . curl_error($handle));
        }

        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), (string) $result, $received);
    }
}
