<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Lang\Catalog;
use Exora\Console\Output;
use Exora\Core\Application;
use Exora\Core\Support\Locale;

abstract class LangCommand extends Command
{
    protected function app(): Application
    {
        return Application::getInstance() ?? throw new \RuntimeException('Application is not booted.');
    }

    protected function catalog(): Catalog
    {
        return new Catalog($this->app()->basePath());
    }

    /**
     * The language code argument, or null after explaining what is expected.
     */
    protected function code(Input $input, Output $output): ?string
    {
        $code = (string) $input->argument(0, '');

        if (Locale::isValid($code)) {
            return $code;
        }

        $output->error(Locale::choose(
            "Beri kode bahasa, misalnya: php exora {$this->name} ja",
            "Give a language code, for example: php exora {$this->name} ja",
        ));

        return null;
    }
}
