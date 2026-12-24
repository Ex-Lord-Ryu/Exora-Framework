<?php

declare(strict_types=1);

namespace Exora\Console\Support;

class Stub
{
    /**
     * @param array<string, string> $replacements
     */
    public static function render(string $template, array $replacements): string
    {
        $search = [];
        $replace = [];

        foreach ($replacements as $key => $value) {
            $search[] = '{{ ' . $key . ' }}';
            $replace[] = $value;
        }

        return StrictTypes::apply(str_replace($search, $replace, $template));
    }
}
