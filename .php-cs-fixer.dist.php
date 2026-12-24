<?php

declare(strict_types=1);

$finder = PhpCsFixer\Finder::create()
    ->in([
        __DIR__ . '/packages/core/src',
        __DIR__ . '/packages/http/src',
        __DIR__ . '/packages/database/src',
        __DIR__ . '/packages/console/src',
        __DIR__ . '/packages/view/src',
        __DIR__ . '/packages/validation/src',
        __DIR__ . '/packages/session/src',
        __DIR__ . '/packages/auth/src',
        __DIR__ . '/packages/ai/src',
        __DIR__ . '/packages/cache/src',
        __DIR__ . '/packages/queue/src',
        __DIR__ . '/packages/scheduler/src',
        __DIR__ . '/packages/storage/src',
        __DIR__ . '/packages/mail/src',
        __DIR__ . '/packages/redis/src',
        __DIR__ . '/packages/notification/src',
        __DIR__ . '/packages/pdf/src',
        __DIR__ . '/packages/excel/src',
        __DIR__ . '/tests',
        __DIR__ . '/examples',
    ])
    ->name('*.php')
    ->ignoreDotFiles(true)
    ->ignoreVCS(true);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'declare_strict_types' => true,
        'array_syntax' => ['syntax' => 'short'],
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'no_unused_imports' => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays', 'arguments', 'parameters']],
        'single_quote' => true,
        'no_extra_blank_lines' => true,
    ])
    ->setFinder($finder)
    ->setCacheFile(__DIR__ . '/.php-cs-fixer.cache');
