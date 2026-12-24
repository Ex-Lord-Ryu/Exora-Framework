<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class MakePolicyCommand extends GeneratorCommand
{
    protected string $name = 'make:policy';

    protected string $description = 'Create a policy class (--model=Name)';

    protected string $stub = 'policy';

    protected string $suffix = 'Policy';

    protected function location(Input $input): array
    {
        return ['app/Policies', 'App\\Policies'];
    }

    protected function replacements(Input $input, string $class): array
    {
        $model = $this->modelName($input, $class);

        return ['model' => $model, 'variable' => lcfirst($model)];
    }

    protected function after(Input $input, Output $output, string $class): void
    {
        $model = $this->modelName($input, $class);
        $call = "\$gate->authorize('update', \$" . lcfirst($model) . ')';

        $output->writeln($class === $model . 'Policy'
            ? Locale::choose("Dipakai otomatis untuk App\\Models\\{$model}: {$call}", "Used automatically for App\\Models\\{$model}: {$call}")
            : Locale::choose(
                "Daftarkan di AppServiceProvider: \$gate->policy({$model}::class, {$class}::class)",
                "Register it in AppServiceProvider: \$gate->policy({$model}::class, {$class}::class)",
            ));
    }
}
