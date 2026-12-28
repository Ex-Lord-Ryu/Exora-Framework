<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class LangAddCommand extends LangCommand
{
    protected string $name = 'lang:add';

    protected string $description = 'Create or complete lang/{code}.php with every text of the application';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $code = $this->code($input, $output);

        if ($code === null) {
            return 1;
        }

        $added = $this->catalog()->sync($code);
        $output->success(Locale::choose(
            "lang/{$code}.php: {$added} kalimat ditambahkan.",
            "lang/{$code}.php: {$added} line(s) added.",
        ));

        if (!in_array($code, Locale::available(), true)) {
            $output->writeln(Locale::choose(
                "Agar bisa dipilih pengunjung, tambahkan \"{$code}\" ke APP_LOCALES di .env.",
                "To let visitors pick it, add \"{$code}\" to APP_LOCALES in .env.",
            ));
        }

        return 0;
    }
}
