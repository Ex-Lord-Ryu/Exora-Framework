<?php

declare(strict_types=1);

namespace Exora\Console\Support;

/**
 * What "vibe:enable" puts in a project for AI coding assistants: a marked part
 * of AGENTS.md and a guide to the installed version. Being enabled is having
 * that part, so it travels with the repository and shows in its history.
 */
class Vibe
{
    public const GUIDE = 'docs/06-ai/exora-guide.md';

    private const START = '<!-- exora:vibe:start (written by "php exora vibe:enable") -->';

    private const END = '<!-- exora:vibe:end -->';

    private const INDEX = '- [Exora guide for AI assistants](06-ai/exora-guide.md)';

    /**
     * @param list<string> $commands "name — description" lines
     * @param string       $language the developer's, by name
     */
    public function __construct(
        private readonly string $base,
        private readonly array $commands = [],
        private readonly string $language = 'English',
        private readonly bool $strict = false,
    ) {
    }

    public function enabled(): bool
    {
        return str_contains($this->read('AGENTS.md'), self::START);
    }

    /**
     * Enabled, but written by another version or before something changed.
     */
    public function outdated(): bool
    {
        return $this->enabled()
            && ($this->normal($this->read(self::GUIDE)) !== $this->normal($this->render('guide.md'))
                || !str_contains($this->normal($this->read('AGENTS.md')), $this->normal($this->block())));
    }

    /**
     * Write or refresh. What else is in the files stays.
     */
    public function enable(): void
    {
        $agents = $this->read('AGENTS.md');
        $agents = $agents === '' ? "# AGENTS.md\n" : $agents;
        $rest = $this->withoutBlock($agents);
        $this->write('AGENTS.md', rtrim($rest) . "\n\n" . $this->block() . "\n", $agents);
        $this->write(self::GUIDE, $this->render('guide.md'), $this->read(self::GUIDE));

        $index = $this->read('docs/README.md');

        if ($index !== '' && !str_contains($index, '06-ai/exora-guide.md')) {
            $this->write('docs/README.md', rtrim($index) . "\n" . self::INDEX . "\n", $index);
        }
    }

    public function disable(): void
    {
        $agents = $this->read('AGENTS.md');

        if ($this->enabled()) {
            $this->write('AGENTS.md', rtrim($this->withoutBlock($agents)) . "\n", $agents);
        }

        if (is_file($this->path(self::GUIDE))) {
            unlink($this->path(self::GUIDE));
            // Only if nothing else was put there.
            @rmdir(dirname($this->path(self::GUIDE)));
        }

        $index = $this->read('docs/README.md');

        if (str_contains($index, self::INDEX)) {
            $this->write('docs/README.md', (string) preg_replace('/^' . preg_quote(self::INDEX, '/') . '\r?\n?/m', '', $index), $index);
        }
    }

    private function block(): string
    {
        return self::START . "\n" . rtrim($this->render('agents.md')) . "\n" . self::END;
    }

    private function withoutBlock(string $text): string
    {
        return (string) preg_replace('/\r?\n?' . preg_quote(self::START, '/') . '.*?' . preg_quote(self::END, '/') . '\r?\n?/s', "\n", $text);
    }

    private function render(string $template): string
    {
        $text = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/vibe/' . $template);

        return strtr($this->normal($text), [
            '{{ language }}' => $this->language,
            '{{ strict }}' => $this->strict
                ? 'PHP files here start with `declare(strict_types=1);`.'
                : 'PHP files here do not use `declare(strict_types=1)`.',
            '{{ commands }}' => implode("\n", array_map(static fn (string $line): string => '- ' . $line, $this->commands)),
            // Lets the guide show the view syntax without it being replaced.
            "{{ '{{' }}" => '{{',
        ]);
    }

    private function normal(string $text): string
    {
        return str_replace("\r\n", "\n", $text);
    }

    private function path(string $file): string
    {
        return rtrim($this->base, '/\\') . '/' . $file;
    }

    private function read(string $file): string
    {
        return is_file($this->path($file)) ? (string) file_get_contents($this->path($file)) : '';
    }

    /**
     * Keeps the line endings the file already had.
     */
    private function write(string $file, string $text, string $before): void
    {
        $text = $this->normal($text);

        if (str_contains($before, "\r\n")) {
            $text = str_replace("\n", "\r\n", $text);
        }

        $path = $this->path($file);

        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
            throw new \RuntimeException('Unable to create ' . dirname($path));
        }

        file_put_contents($path, $text);
    }
}
