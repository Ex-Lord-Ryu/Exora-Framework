<?php

declare(strict_types=1);

namespace Exora\Http;

use Psr\Http\Message\UploadedFileInterface;

/**
 * Uploads of the pages make:crud writes: kept outside public/, under a name the
 * sender cannot choose, and served only through a route of the application.
 */
class Uploads
{
    /** The kinds a "file" field takes. */
    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip'];

    public static function given(mixed $file): bool
    {
        return $file instanceof UploadedFileInterface && $file->getError() === UPLOAD_ERR_OK;
    }

    /**
     * A picture, at most 1600 pixels wide or high and without its hidden data
     * when GD is there to redraw it.
     */
    public static function image(UploadedFileInterface $file, string $directory): string
    {
        if (class_exists(\Exora\Image\Image::class)) {
            return \Exora\Image\Image::from($file)->fit(1600, 1600)->store($directory, storage());
        }

        return storage()->putFile($directory, $file);
    }

    /**
     * Any of FILE_TYPES; check the upload with "mimes" first.
     */
    public static function file(UploadedFileInterface $file, string $directory): string
    {
        $extension = strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION));
        $extension = in_array($extension, self::FILE_TYPES, true) ? $extension : 'bin';
        $path = trim($directory, '/') . '/' . bin2hex(random_bytes(20)) . '.' . $extension;
        storage()->put($path, (string) $file->getStream());

        return $path;
    }

    public static function forget(mixed ...$paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                storage()->delete($path);
            }
        }
    }

    /**
     * Pictures are shown; everything else is saved as a download.
     */
    public static function response(mixed $path, string $name): Response
    {
        $body = null;
        $type = '';

        if (is_string($path) && $path !== '') {
            $disk = storage();

            if ($disk instanceof \Exora\Storage\LocalDisk) {
                // Read while it is sent, not loaded whole first.
                $resource = $disk->exists($path) ? fopen($disk->path($path), 'rb') : false;
                $body = $resource === false ? null : new Message\Stream($resource);
                $type = (string) $disk->mimeType($path);
            } elseif (($contents = $disk->get($path)) !== null) {
                $body = Message\Stream::fromString($contents);
                $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
            }
        }

        if ($body === null) {
            return Response::make('', 404);
        }

        $extension = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));
        $picture = in_array($type, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', $name) . ($extension === '' ? '' : ".{$extension}");

        return Response::make('', 200, [
            'Content-Type' => $picture ? $type : 'application/octet-stream',
            'Content-Disposition' => ($picture ? 'inline' : 'attachment') . '; filename="' . $name . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, no-cache',
        ])->withBody($body);
    }
}
