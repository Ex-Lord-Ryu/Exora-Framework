<?php

declare(strict_types=1);

namespace Exora\Http\Message;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

class Stream implements StreamInterface
{
    /** @var resource|null */
    protected $resource;

    /**
     * @param resource $resource
     */
    public function __construct($resource)
    {
        if (!is_resource($resource)) {
            throw new \InvalidArgumentException('Stream requires a valid resource.');
        }

        $this->resource = $resource;
    }

    public static function fromString(string $content = ''): self
    {
        $resource = fopen('php://temp', 'r+b');

        if ($resource === false) {
            throw new RuntimeException('Unable to open temporary stream.');
        }

        if ($content !== '') {
            fwrite($resource, $content);
            rewind($resource);
        }

        return new self($resource);
    }

    public function __toString(): string
    {
        $resource = $this->resource;

        if ($resource === null) {
            return '';
        }

        if ($this->isSeekable()) {
            $this->rewind();
        }

        $content = stream_get_contents($resource);

        return $content === false ? '' : $content;
    }

    public function close(): void
    {
        if ($this->resource !== null) {
            fclose($this->resource);
            $this->resource = null;
        }
    }

    public function detach()
    {
        $resource = $this->resource;
        $this->resource = null;

        return $resource;
    }

    public function getSize(): ?int
    {
        if ($this->resource === null) {
            return null;
        }

        $stats = fstat($this->resource);

        return $stats === false ? null : (int) $stats['size'];
    }

    public function tell(): int
    {
        if ($this->resource === null) {
            throw new RuntimeException('Stream is detached.');
        }

        $position = ftell($this->resource);

        if ($position === false) {
            throw new RuntimeException('Unable to determine stream position.');
        }

        return $position;
    }

    public function eof(): bool
    {
        return $this->resource === null || feof($this->resource);
    }

    public function isSeekable(): bool
    {
        if ($this->resource === null) {
            return false;
        }

        $meta = stream_get_meta_data($this->resource);

        return $meta['seekable'];
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        if ($this->resource === null || !$this->isSeekable()) {
            throw new RuntimeException('Stream is not seekable.');
        }

        if (fseek($this->resource, $offset, $whence) !== 0) {
            throw new RuntimeException('Unable to seek in stream.');
        }
    }

    public function rewind(): void
    {
        $this->seek(0);
    }

    public function isWritable(): bool
    {
        if ($this->resource === null) {
            return false;
        }

        $mode = stream_get_meta_data($this->resource)['mode'];

        return str_contains($mode, 'w') || str_contains($mode, 'a') || str_contains($mode, 'c') || str_contains($mode, '+');
    }

    public function write(string $string): int
    {
        if ($this->resource === null || !$this->isWritable()) {
            throw new RuntimeException('Stream is not writable.');
        }

        $written = fwrite($this->resource, $string);

        if ($written === false) {
            throw new RuntimeException('Unable to write to stream.');
        }

        return $written;
    }

    public function isReadable(): bool
    {
        if ($this->resource === null) {
            return false;
        }

        $mode = stream_get_meta_data($this->resource)['mode'];

        return str_contains($mode, 'r') || str_contains($mode, '+');
    }

    public function read(int $length): string
    {
        if ($this->resource === null || !$this->isReadable()) {
            throw new RuntimeException('Stream is not readable.');
        }

        if ($length < 0) {
            throw new \InvalidArgumentException('Length must be non-negative.');
        }

        if ($length === 0) {
            return '';
        }

        $data = fread($this->resource, $length);

        return $data === false ? '' : $data;
    }

    public function getContents(): string
    {
        if ($this->resource === null) {
            throw new RuntimeException('Stream is detached.');
        }

        $contents = stream_get_contents($this->resource);

        return $contents === false ? '' : $contents;
    }

    public function getMetadata(?string $key = null): mixed
    {
        if ($this->resource === null) {
            return $key === null ? [] : null;
        }

        $meta = stream_get_meta_data($this->resource);

        return $key === null ? $meta : ($meta[$key] ?? null);
    }
}
