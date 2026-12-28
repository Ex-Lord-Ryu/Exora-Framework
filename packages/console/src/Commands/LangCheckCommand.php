<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

class LangCheckCommand extends LangCommand
{
    protected string $name = 'lang:check';

    protected string $description = 'Report texts that are not translated, or no longer used';

    protected ?array $accepts = [];

    public function handle(Input $input, Output $output): int
    {
        $catalog = $this->catalog();
        $locales = $input->argument(0) !== null ? [(string) $input->argument(0)] : $catalog->locales();
        $result = 0;

        foreach ($locales as $locale) {
            if (!Locale::isValid($locale) || !is_file($catalog->path($locale))) {
                $output->error(Locale::choose("lang/{$locale}.php tidak ada.", "lang/{$locale}.php does not exist."));
                $result = 1;

                continue;
            }

            $keys = $catalog->keys($locale);
            $lines = $catalog->read($locale);
            $missing = array_values(array_filter($keys, static fn (string $key): bool => ($lines[$key] ?? '') === ''));
            $unused = array_values(array_diff(array_map('strval', array_keys($lines)), $keys));
            $result = $missing === [] ? $result : 1;

            $output->writeln(sprintf(
                '%s: %s',
                $locale,
                Locale::choose(
                    count($missing) . ' belum diterjemahkan, ' . count($unused) . ' tidak dipakai',
                    count($missing) . ' missing, ' . count($unused) . ' unused',
                ),
            ));

            foreach ($missing as $key) {
                $output->writeln('  - ' . $key);
            }

            foreach ($unused as $key) {
                $output->writeln('  ~ ' . $key);
            }
        }

        return $result;
    }
}
