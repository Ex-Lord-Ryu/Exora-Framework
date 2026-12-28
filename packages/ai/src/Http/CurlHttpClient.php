<?php

declare(strict_types=1);

namespace Exora\Ai\Http;

/**
 * ext-curl based HTTP client with SSE streaming support.
 */
class CurlHttpClient implements HttpClient
{
    public function postJson(string $url, array $payload, array $headers = [], int $timeout = 60): array
    {
        // A busy provider (429, 503, 529) is asked again, twice at most.
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->send($url, $payload, $headers, $timeout);
            } catch (HttpException $e) {
                if ($attempt === 3 || !in_array($e->getCode(), [429, 503, 529], true)) {
                    throw $e;
                }

                sleep($attempt * 2);
            }
        }
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    protected function send(string $url, array $payload, array $headers, int $timeout): array
    {
        $ch = $this->handle($url, $payload, $headers, $timeout);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $body = curl_exec($ch);

        if ($body === false) {
            $error = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);

            throw new HttpException("HTTP request failed ({$errno}): {$error}", 0);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = "HTTP {$status}";

            if (is_array($decoded)) {
                if (isset($decoded['error']['message'])) {
                    $message = (string) $decoded['error']['message'];
                } elseif (isset($decoded['error']) && is_string($decoded['error'])) {
                    $message = $decoded['error'];
                }
            }

            throw new HttpException($message, $status, is_array($decoded) ? $decoded : []);
        }

        if (!is_array($decoded)) {
            throw new HttpException('Invalid JSON response from provider.', $status);
        }

        return $decoded;
    }

    public function postJsonStream(string $url, array $payload, array $headers = [], int $timeout = 120): iterable
    {
        $ch = $this->handle($url, $payload, $headers, $timeout);

        $buffer = '';
        $status = 0;

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use (&$buffer, &$status): int {
            $buffer .= $chunk;
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

            return strlen($chunk);
        });

        $mh = curl_multi_init();
        curl_multi_add_handle($mh, $ch);

        try {
            do {
                $mrc = curl_multi_exec($mh, $active);

                // Yield every complete SSE line that has arrived so far.
                // An error answer is one document, read whole below.
                while ($status < 400 && ($pos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $pos));
                    $buffer = substr($buffer, $pos + 1);

                    $event = $this->parseSseLine($line);

                    if ($event === null) {
                        continue;
                    }

                    yield $event;
                }

                if ($active) {
                    curl_multi_select($mh, 0.5);
                }
            } while ($active && $mrc === CURLM_OK);

            if ($status >= 400) {
                $body = json_decode(trim((string) preg_replace('/^data:/', '', trim($buffer))), true);
                $error = is_array($body) ? ($body['error'] ?? null) : null;
                $message = is_array($error) ? ($error['message'] ?? null) : $error;

                throw new HttpException(is_string($message) ? $message : "HTTP {$status}", $status, is_array($body) ? $body : []);
            }

            $errno = curl_errno($ch);

            if ($errno !== 0) {
                throw new HttpException('HTTP stream failed: ' . curl_error($ch), $errno);
            }
        } finally {
            curl_multi_remove_handle($mh, $ch);
            curl_multi_close($mh);
            curl_close($ch);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function parseSseLine(string $line): ?array
    {
        if ($line === '' || str_starts_with($line, ':') || str_starts_with($line, 'event:')) {
            return null;
        }

        if (!str_starts_with($line, 'data:')) {
            return null;
        }

        $data = trim(substr($line, 5));

        if ($data === '' || $data === '[DONE]') {
            return null;
        }

        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     * @return \CurlHandle
     */
    protected function handle(string $url, array $payload, array $headers, int $timeout)
    {
        $ch = curl_init($url);

        if ($ch === false) {
            throw new HttpException('Unable to initialise curl.');
        }

        $headerList = ['Content-Type: application/json', 'Accept: application/json'];

        foreach ($headers as $name => $value) {
            $headerList[] = $name . ': ' . $value;
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => $headerList,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(15, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        return $ch;
    }
}
