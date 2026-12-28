<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Console\Support\FileWriter;
use Exora\Console\Support\Stub;
use Exora\Console\Support\Stubs;
use Exora\Core\Support\Locale;

/**
 * A "make:" command that writes one class. "Sales/Invoice" goes into a
 * subfolder with a matching namespace.
 */
abstract class GeneratorCommand extends Command
{
    protected ?array $accepts = ['model'];

    protected string $stub = '';

    /** Added to the class name when it is not there, such as "Policy". */
    protected string $suffix = '';

    public function handle(Input $input, Output $output): int
    {
        $name = $input->argument(0);
        $segments = is_string($name) ? explode('/', trim(str_replace('\\', '/', $name), '/')) : [''];

        foreach ($segments as $segment) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $segment) !== 1) {
                $output->error("Usage: php exora {$this->name} <Name>");

                return 1;
            }
        }

        $class = (string) array_pop($segments);

        if (!str_ends_with($class, $this->suffix)) {
            $class .= $this->suffix;
        }

        [$directory, $namespace] = $this->location($input);
        $path = app()->basePath(implode('/', [$directory, ...$segments, $class . '.php']));

        if (is_file($path)) {
            $output->error(Locale::choose("Sudah ada: {$path}", "Already exists: {$path}"));

            return 1;
        }

        FileWriter::write($path, Stub::render(Stubs::get($this->stubName($input)), [
            'namespace' => implode('\\', [$namespace, ...$segments]),
            'class' => $class,
        ] + $this->replacements($input, $class)));

        $output->success(Locale::choose("Dibuat: {$path}", "Created: {$path}"));
        $this->after($input, $output, $class);

        return 0;
    }

    /**
     * The folder, from the project's root, and its namespace.
     *
     * @return array{string, string}
     */
    abstract protected function location(Input $input): array;

    protected function stubName(Input $input): string
    {
        return $this->stub;
    }

    /**
     * @return array<string, string>
     */
    protected function replacements(Input $input, string $class): array
    {
        return [];
    }

    protected function after(Input $input, Output $output, string $class): void
    {
    }

    /**
     * --model, or the class name without its suffix.
     */
    protected function modelName(Input $input, string $class): string
    {
        $model = $input->option('model');

        if (is_string($model) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $model) === 1) {
            return $model;
        }

        $model = substr($class, 0, strlen($class) - strlen($this->suffix));

        return $model !== '' ? $model : 'Model';
    }
}
