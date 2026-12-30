<?php

declare(strict_types=1);

namespace Exora\View;

use Exora\Core\Support\AtomicFile;

/**
 * Locates templates, compiles them to a cache directory when stale, and
 * creates View instances.
 */
class ViewFactory
{
    protected Compiler $compiler;

    public function __construct(
        protected string $viewPath,
        protected string $cachePath,
        ?Compiler $compiler = null,
    ) {
        $this->compiler = $compiler ?? new Compiler();
    }

    /** @var array<string, mixed> */
    protected array $shared = [];

    /**
     * Make a variable available to every view. A closure is evaluated at render time.
     */
    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function shared(): array
    {
        return array_map(static fn (mixed $value): mixed => $value instanceof \Closure ? $value() : $value, $this->shared);
    }

    public function compiler(): Compiler
    {
        return $this->compiler;
    }

    public function getViewPath(): string
    {
        return $this->viewPath;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $mergeData
     */
    public function make(string $view, array $data = [], array $mergeData = []): View
    {
        $path = $this->find($view);

        return new View($this, $view, $path, array_merge($mergeData, $data));
    }

    public function exists(string $view): bool
    {
        return $this->resolvePath($view) !== null;
    }

    /**
     * Resolve a dot-notated view name to a template file path.
     */
    public function find(string $view): string
    {
        $path = $this->resolvePath($view);

        if ($path === null) {
            throw new ViewNotFoundException("View [{$view}] not found.");
        }

        return $path;
    }

    public function resolvePath(string $view): ?string
    {
        $candidates = [
            $this->viewPath . DIRECTORY_SEPARATOR . str_replace('.', DIRECTORY_SEPARATOR, $view) . '.exo.php',
            $this->viewPath . DIRECTORY_SEPARATOR . str_replace('.', DIRECTORY_SEPARATOR, $view) . '.php',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Return the path of the compiled template, compiling it if the source
     * changed or the cache is missing.
     */
    public function compiledPath(string $path): string
    {
        $compiled = $this->compiledFile($path);

        clearstatcache(true, $compiled);
        clearstatcache(true, $path);

        if (is_file($compiled) && filemtime($compiled) >= filemtime($path)) {
            return $compiled;
        }

        $this->compile($path, $compiled);

        return $compiled;
    }

    public function compile(string $path, ?string $compiledPath = null): string
    {
        $compiledPath ??= $this->compiledFile($path);

        if (!is_dir($this->cachePath) && !@mkdir($this->cachePath, 0775, true) && !is_dir($this->cachePath)) {
            throw new ViewException("Unable to create view cache directory [{$this->cachePath}].");
        }

        $php = $this->compiler->compileFile($path);

        // Another request may be running the old one this moment.
        if (!AtomicFile::write($compiledPath, $php)) {
            throw new ViewException("Unable to write compiled view [{$compiledPath}].");
        }

        return $compiledPath;
    }

    public function clearCache(): void
    {
        foreach (glob($this->cachePath . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            @unlink($file);
        }
    }

    protected function compiledFile(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);

        return $this->cachePath . DIRECTORY_SEPARATOR . sha1($normalized) . '.php';
    }
}
