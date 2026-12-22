<?php

declare(strict_types=1);

namespace Exora\Http\Message;

use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

class UploadedFile implements UploadedFileInterface
{
    protected bool $moved = false;

    public function __construct(
        protected ?string $path,
        protected string $clientFilename = '',
        protected string $clientMediaType = '',
        protected int $size = 0,
        protected int $error = UPLOAD_ERR_OK,
    ) {
    }

    public function getStream(): \Psr\Http\Message\StreamInterface
    {
        if ($this->moved) {
            throw new RuntimeException('Uploaded file has already been moved.');
        }

        if ($this->error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Uploaded file is not available due to an upload error.');
        }

        if ($this->path === null) {
            throw new RuntimeException('Uploaded file has no temporary path.');
        }

        $resource = fopen($this->path, 'rb');

        if ($resource === false) {
            throw new RuntimeException('Unable to open uploaded file stream.');
        }

        return new Stream($resource);
    }

    public function moveTo(string $targetPath): void
    {
        if ($this->moved) {
            throw new RuntimeException('Uploaded file has already been moved.');
        }

        if ($this->error !== UPLOAD_ERR_OK || $this->path === null) {
            throw new RuntimeException('Uploaded file is not available due to an upload error.');
        }

        $this->moved = is_uploaded_file($this->path)
            ? move_uploaded_file($this->path, $targetPath)
            : rename($this->path, $targetPath);

        if (!$this->moved) {
            throw new RuntimeException("Unable to move uploaded file to [{$targetPath}].");
        }
    }

    public function getSize(): ?int
    {
        return $this->size > 0 ? $this->size : null;
    }

    public function getError(): int
    {
        return $this->error;
    }

    public function getClientFilename(): ?string
    {
        return $this->clientFilename !== '' ? $this->clientFilename : null;
    }

    public function getClientMediaType(): ?string
    {
        return $this->clientMediaType !== '' ? $this->clientMediaType : null;
    }
}
