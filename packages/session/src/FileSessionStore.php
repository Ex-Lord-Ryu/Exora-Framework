<?php

declare(strict_types=1);

namespace Exora\Session;

use Exora\Core\Support\AtomicFile;

/**
 * File-based session storage: one JSON file per session id in the storage path.
 */
class FileSessionStore implements SessionStore
{
    /**
     * @param int $lifetime minutes a session stays valid without activity
     */
    public function __construct(protected string $path, protected int $lifetime = 120)
    {
    }

    public function read(string $id): array
    {
        $file = $this->file($id);

        if (!is_file($file)) {
            return [];
        }

        clearstatcache(true, $file);
        $mtime = @filemtime($file);

        if ($mtime === false || $mtime < time() - $this->lifetime * 60) {
            @unlink($file);

            return [];
        }

        $content = AtomicFile::read($file);

        if ($content === null || $content === '') {
            return [];
        }

        $data = json_decode($content, true);

        if (!is_array($data)) {
            return [];
        }

        // Sliding expiry: activity keeps the session alive.
        @touch($file);

        return $data;
    }

    public function write(string $id, array $data, int $lifetime): void
    {
        if (!is_dir($this->path) && !@mkdir($this->path, 0775, true) && !is_dir($this->path)) {
            throw new SessionException("Unable to create session directory [{$this->path}].");
        }

        $file = $this->file($id);
        if (!AtomicFile::write($file, json_encode($data, JSON_THROW_ON_ERROR), 0600)) {
            throw new SessionException("Unable to save session file [{$file}].");
        }
    }

    public function destroy(string $id): void
    {
        $file = $this->file($id);

        if (is_file($file)) {
            @unlink($file);
        }
    }

    public function gc(int $lifetime): void
    {
        $files = glob(rtrim($this->path, '/\\') . DIRECTORY_SEPARATOR . 'sess_*') ?: [];
        $cutoff = time() - $lifetime;

        foreach ($files as $file) {
            $mtime = @filemtime($file);

            if ($mtime !== false && $mtime < $cutoff) {
                @unlink($file);
            }
        }
    }

    protected function file(string $id): string
    {
        return rtrim($this->path, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . hash('sha256', $id);
    }
}
