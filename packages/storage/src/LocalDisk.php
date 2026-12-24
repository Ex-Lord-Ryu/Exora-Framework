<?php

declare(strict_types=1);

namespace Exora\Storage;

use Psr\Http\Message\UploadedFileInterface;

/**
 * Files under one directory. Paths are relative to it and cannot leave it.
 */
class LocalDisk implements Disk
{
    /** Extensions for uploads, by the type detected in their content. */
    protected const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'application/zip' => 'zip',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    public function __construct(protected string $root, protected ?string $url = null)
    {
    }

    public function put(string $path, string $contents): void
    {
        $target = $this->path($path);
        $this->ensureDirectory(dirname($target));

        if (file_put_contents($target, $contents, LOCK_EX) === false) {
            throw new StorageException("Unable to write [{$path}].");
        }
    }

    /**
     * Store an upload under a random name. The extension comes from the file's
     * content, never from what the client sent.
     *
     * @return string the path on this disk
     */
    public function putFile(string $directory, UploadedFileInterface $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new StorageException("The upload failed (error {$file->getError()}).");
        }

        $contents = (string) $file->getStream();
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        $name = bin2hex(random_bytes(20)) . '.' . (self::EXTENSIONS[(string) $type] ?? 'bin');
        $path = trim($directory, '/') === '' ? $name : trim($directory, '/') . '/' . $name;

        $this->put($path, $contents);

        return $path;
    }

    public function get(string $path): ?string
    {
        if (!$this->exists($path)) {
            return null;
        }

        $contents = file_get_contents($this->path($path));

        return $contents === false ? null : $contents;
    }

    public function exists(string $path): bool
    {
        return is_file($this->path($path));
    }

    public function delete(string $path): bool
    {
        return $this->exists($path) && unlink($this->path($path));
    }

    public function size(string $path): ?int
    {
        $size = $this->exists($path) ? filesize($this->path($path)) : false;

        return $size === false ? null : $size;
    }

    public function mimeType(string $path): ?string
    {
        $type = $this->exists($path) ? (new \finfo(FILEINFO_MIME_TYPE))->file($this->path($path)) : false;

        return $type === false ? null : $type;
    }

    /**
     * Absolute path on the server.
     */
    public function path(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);

        if (
            $normalized === '' || $normalized === '.' || str_starts_with($normalized, '/')
            || str_contains($normalized, "\0") || str_contains($normalized, ':')
            || in_array('..', explode('/', $normalized), true)
        ) {
            throw new StorageException('Invalid storage path.');
        }

        return rtrim($this->root, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    }

    public function url(string $path): string
    {
        if ($this->url === null) {
            throw new StorageException('This disk is private and has no URLs.');
        }

        $this->path($path);

        return rtrim($this->url, '/') . '/' . implode('/', array_map('rawurlencode', explode('/', str_replace('\\', '/', $path))));
    }

    protected function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new StorageException("Unable to create directory [{$directory}].");
        }
    }
}
