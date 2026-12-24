<?php

declare(strict_types=1);

namespace Exora\Storage;

use Exora\Http\Client\Http;
use Exora\Http\Client\Response;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Files in an S3 bucket: Amazon, or anything that speaks the same API (R2,
 * Spaces, MinIO, ...). Needs no package. A file is held in memory while it is
 * sent or received.
 */
class S3Disk implements Disk
{
    /** Types by extension. Anything else is downloaded, never shown in a page. */
    private const TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
        'txt' => 'text/plain',
        'csv' => 'text/csv',
        'json' => 'application/json',
        'zip' => 'application/zip',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    private readonly SignatureV4 $signer;

    /** Address of the bucket, without a trailing slash. */
    private readonly string $base;

    public function __construct(
        string $key,
        #[\SensitiveParameter]
        string $secret,
        string $bucket,
        string $region = 'us-east-1',
        string $endpoint = '',
        ?bool $pathStyle = null,
        private readonly ?string $url = null,
        private readonly string $prefix = '',
    ) {
        if ($key === '' || $secret === '' || $bucket === '') {
            throw new StorageException('An S3 disk needs a key, a secret, and a bucket.');
        }

        $this->signer = new SignatureV4($key, $secret, $region);
        // Other services mostly expect the bucket in the path; Amazon in the host name.
        $pathStyle ??= $endpoint !== '';
        $endpoint = rtrim($endpoint !== '' ? $endpoint : "https://s3.{$region}.amazonaws.com", '/');
        $this->base = $pathStyle
            ? $endpoint . '/' . rawurlencode($bucket)
            : (string) preg_replace('#^(https?://)#i', '${1}' . $bucket . '.', $endpoint);
    }

    public function put(string $path, string $contents): void
    {
        $type = self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        $this->write($path, $contents, $type);
    }

    public function putFile(string $directory, UploadedFileInterface $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new StorageException("The upload failed (error {$file->getError()}).");
        }

        $contents = (string) $file->getStream();
        $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        $extension = array_search($type, self::TYPES, true);
        $name = bin2hex(random_bytes(20)) . '.' . ($extension === false ? 'bin' : $extension);
        $path = trim($directory, '/') === '' ? $name : trim($directory, '/') . '/' . $name;

        $this->put($path, $contents);

        return $path;
    }

    public function get(string $path): ?string
    {
        $response = $this->request('GET', $path);

        return $response === null ? null : $response->body();
    }

    public function exists(string $path): bool
    {
        return $this->request('HEAD', $path) !== null;
    }

    public function delete(string $path): bool
    {
        // S3 answers success even for a file that was never there.
        if (!$this->exists($path)) {
            return false;
        }

        $this->request('DELETE', $path);

        return true;
    }

    public function size(string $path): ?int
    {
        $response = $this->request('HEAD', $path);

        return $response === null ? null : (int) $response->header('content-length');
    }

    public function mimeType(string $path): ?string
    {
        $type = $this->request('HEAD', $path)?->header('content-type');

        return $type === null || $type === '' ? null : $type;
    }

    public function url(string $path): string
    {
        if ($this->url === null || $this->url === '') {
            throw new StorageException('This disk is private and has no URLs. Use temporaryUrl().');
        }

        return rtrim($this->url, '/') . '/' . $this->encode($path);
    }

    /**
     * A link to a private file that works for a limited time (a week at most).
     */
    public function temporaryUrl(string $path, int $seconds = 300): string
    {
        return $this->signer->presign($this->base . '/' . $this->encode($path), max(1, min($seconds, 604800)));
    }

    private function write(string $path, string $contents, string $type): void
    {
        $this->request('PUT', $path, $contents, ['content-type' => $type]);
    }

    /**
     * Null when there is no such file.
     *
     * @param array<string, string> $headers
     */
    private function request(string $method, string $path, string $body = '', array $headers = []): ?Response
    {
        $url = $this->base . '/' . $this->encode($path);
        $response = Http::timeout(120)->retry(3, 300)
            ->withHeaders($this->signer->sign($method, $url, $body, $headers))
            ->send($method, $url, $body);

        if ($response->status() === 404 && $method !== 'PUT') {
            return null;
        }

        if (!$response->successful()) {
            // Only the error code: the rest of the answer can echo the request.
            $code = preg_match('#<Code>(\w+)</Code>#', $response->body(), $match) === 1 ? ' ' . $match[1] : '';

            throw new StorageException("S3 refused {$method} [{$path}]: HTTP {$response->status()}{$code}.");
        }

        return $response;
    }

    private function encode(string $path): string
    {
        $path = Path::clean($this->prefix === '' ? $path : trim($this->prefix, '/') . '/' . Path::clean($path));

        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
