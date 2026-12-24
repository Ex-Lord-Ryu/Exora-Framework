<?php

declare(strict_types=1);

namespace Exora\Storage;

use Psr\Http\Message\UploadedFileInterface;

/**
 * Where files are kept. Paths are relative to the disk and cannot leave it.
 */
interface Disk
{
    public function put(string $path, string $contents): void;

    /**
     * Store an upload under a random name. The extension comes from the file's
     * content, never from what the client sent.
     *
     * @return string the path on this disk
     */
    public function putFile(string $directory, UploadedFileInterface $file): string;

    public function get(string $path): ?string;

    public function exists(string $path): bool;

    public function delete(string $path): bool;

    public function size(string $path): ?int;

    public function mimeType(string $path): ?string;

    /**
     * The public address; private disks have none.
     */
    public function url(string $path): string;
}
