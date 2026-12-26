<?php

declare(strict_types=1);

namespace Exora\Console;

use Exora\Core\Application;
use Exora\Core\Support\Locale;

class Output
{
    /** @var resource */
    protected $stream;

    private ?int $width = null;

    /**
     * @param resource|null $stream
     */
    public function __construct($stream = null)
    {
        if ($stream === null) {
            $stdout = defined('STDOUT') ? STDOUT : null;

            if ($stdout === null) {
                $opened = fopen('php://stdout', 'wb');
                $stdout = $opened === false ? null : $opened;
            }

            $stream = $stdout;
        }

        if (!is_resource($stream)) {
            throw new \InvalidArgumentException('Output requires a writable stream.');
        }

        $this->stream = $stream;
    }

    /**
     * @return resource
     */
    public function getStream()
    {
        return $this->stream;
    }

    /**
     * Without a line break, for prompts.
     */
    public function write(string $text): void
    {
        fwrite($this->stream, $text);
    }

    public function writeln(string $line = ''): void
    {
        fwrite($this->stream, $line . PHP_EOL);
    }

    public function line(string $line = ''): void
    {
        $this->writeln($line);
    }

    /**
     * Columns of the terminal, or 80 when the output goes elsewhere.
     */
    public function width(): int
    {
        if ($this->width === null) {
            $columns = (int) getenv('COLUMNS');

            if ($columns === 0 && stream_isatty($this->stream)) {
                if (PHP_OS_FAMILY === 'Windows') {
                    // "mode con" lists lines, then columns, whatever the language.
                    preg_match_all('/:\s*(\d+)/', (string) shell_exec('mode con 2>nul'), $numbers);
                    $columns = (int) ($numbers[1][1] ?? 0);
                } else {
                    $columns = (int) substr((string) strrchr(trim((string) shell_exec('stty size 2>/dev/null')), ' '), 1);
                }
            }

            $this->width = max(40, min($columns ?: 80, 200));
        }

        return $this->width;
    }

    /**
     * A finished step: its name, a row of dots, the time it took, and a mark.
     *
     *   2026_12_23_000001_create_users_table ........... 12ms DONE
     */
    public function task(string $label, ?float $seconds = null): void
    {
        $time = match (true) {
            $seconds === null => '',
            $seconds < 1 => round($seconds * 1000) . 'ms',
            default => number_format($seconds, 1) . 's',
        };

        $this->row($label, Locale::choose('SELESAI', 'DONE'), '32;1', $time);
    }

    /**
     * A name on the left and its state on the right, dots between, as wide as
     * the terminal. A name too long for one line gets the dots below it.
     */
    public function row(string $label, string $state, string $style = '1', string $note = ''): void
    {
        $color = (string) getenv('NO_COLOR') === '' && stream_isatty($this->stream)
            && (PHP_OS_FAMILY !== 'Windows' || (function_exists('sapi_windows_vt100_support') && sapi_windows_vt100_support($this->stream, true)));
        $paint = static fn (string $text, string $with): string => $color && $text !== '' ? "\033[{$with}m{$text}\033[0m" : $text;

        $note = $note === '' ? '' : $note . ' ';
        // Two columns of margin on each side, and a space around the dots.
        $space = $this->width() - 6 - mb_strlen($note) - mb_strlen($state);
        $dots = $space - mb_strlen($label);

        if ($dots < 3) {
            $this->writeln('  ' . $label);
            $label = '';
            $dots = $space;
        }

        $this->writeln('  ' . $label . ' ' . $paint(str_repeat('.', max(3, $dots)), '2') . ' ' . $paint($note, '2') . $paint($state, $style));
    }

    public function newLine(int $count = 1): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->writeln();
        }
    }

    public function info(string $message): void
    {
        $this->writeln($message);
    }

    public function comment(string $message): void
    {
        $this->writeln($message);
    }

    /**
     * Something finished. One sentence becomes a dotted row; longer text is
     * printed as it is.
     */
    public function success(string $message): void
    {
        if (str_contains($message, "\n")) {
            $this->writeln($message);

            return;
        }

        $this->task(rtrim($this->shorten($message), '.'));
    }

    /**
     * Paths inside the project are shown from its folder, so they fit a line.
     */
    private function shorten(string $message): string
    {
        $base = Application::getInstance()?->basePath();

        return $base === null ? $message : str_replace([$base . DIRECTORY_SEPARATOR, $base . '/'], '', $message);
    }

    public function error(string $message): void
    {
        $this->writeln('Error: ' . $message);
    }

    /**
     * @param list<string> $headers
     * @param list<list<string|int|float|null>> $rows
     */
    public function table(array $headers, array $rows): void
    {
        $all = [$headers, ...$rows];
        $widths = [];

        foreach (array_keys($headers) as $column) {
            $width = 0;

            foreach ($all as $row) {
                $width = max($width, strlen((string) ($row[$column] ?? '')));
            }

            $widths[$column] = $width;
        }

        $format = static function (array $row) use ($widths): string {
            $cells = [];

            foreach ($widths as $column => $width) {
                $cells[] = str_pad((string) ($row[$column] ?? ''), $width);
            }

            return implode('  ', $cells);
        };

        $this->writeln($format($headers));
        $this->writeln(implode('  ', array_map(static fn (int $width): string => str_repeat('-', $width), $widths)));

        foreach ($rows as $row) {
            $this->writeln($format($row));
        }
    }
}
