<?php

declare(strict_types=1);

namespace Exora\Console;

class Output
{
    /** @var resource */
    protected $stream;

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

    public function success(string $message): void
    {
        $this->writeln($message);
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
