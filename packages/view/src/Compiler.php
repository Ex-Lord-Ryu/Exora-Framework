<?php

declare(strict_types=1);

namespace Exora\View;

use Throwable;

/**
 * Compiles .exo.php templates (Blade-like syntax) into plain PHP.
 *
 * Supported:
 *  - Echoes: {{ $var }} (escaped), {!! $var !!} (raw), @{{ literal }}
 *  - Conditionals: @if/@elseif/@else/@endif, @unless/@endunless,
 *    @isset/@endisset, @empty ... @endempty
 *  - Loops: @foreach/@endforeach, @forelse/@empty/@endforelse,
 *    @for/@endfor, @while/@endwhile, @break, @continue
 *  - Layouts: @extends, @section/@endsection/@show, @yield, @parent
 *  - Partials & components: @include, @component/@endcomponent (with $slot)
 *  - Stacks: @push/@endpush, @stack
 *  - Validation: @error('field') ... @enderror, with $errors in every view
 *  - Raw PHP: @php ... @endphp, @json($x), @verbatim ... @endverbatim
 *  - Comments: {{-- ... --}}
 */
class Compiler
{
    /** @var array<string, callable(string): string> */
    protected array $directives = [];

    /** @var array<string, string> */
    protected array $placeholders = [];

    protected int $placeholderCounter = 0;

    protected ?string $extends = null;

    /** @var list<string> */
    protected array $forelseStack = [];

    protected int $forelseCounter = 0;

    protected int $onceCounter = 0;

    private ?string $path = null;

    /** @var (callable(string, ?string): void)|null */
    private $unknownHandler = null;

    /**
     * Told about "@words" that look like a mistyped or unsupported directive and
     * would be printed as they are. Set while debugging.
     *
     * @param callable(string $name, ?string $path): void $handler
     */
    public function onUnknownDirective(callable $handler): void
    {
        $this->unknownHandler = $handler;
    }

    public function compile(string $template, ?string $path = null): string
    {
        $this->placeholders = [];
        $this->placeholderCounter = 0;
        $this->extends = null;
        $this->forelseStack = [];
        $this->forelseCounter = 0;
        $this->onceCounter = 0;
        $this->path = $path ?? md5($template);

        $template = $this->storeVerbatim($template);
        $template = $this->stripComments($template);
        $template = $this->storePhpBlocks($template);
        $template = $this->storeRawPhp($template);
        $this->reportUnknownDirectives($template, $path);
        $template = $this->compileComponentTags($template);
        $template = $this->compileStatements($template);
        $template = $this->compileEchoes($template);

        if ($this->extends !== null) {
            $layout = $this->extends;
            $this->extends = null;
            $template .= "\n<?php echo \$__env->make({$layout})->with(\$__view->getData())->withContext(\$__ctx)->render(); ?>";
        }

        return $this->restorePlaceholders($template);
    }

    protected function storeVerbatim(string $template): string
    {
        return (string) preg_replace_callback(
            '/@verbatim(.*?)@endverbatim/s',
            function (array $m): string {
                return $this->placeholder($m[1]);
            },
            $template,
        );
    }

    private function reportUnknownDirectives(string $template, ?string $path): void
    {
        if ($this->unknownHandler === null) {
            return;
        }

        // "@" means other things inside scripts and styles.
        $text = (string) preg_replace('#<(script|style)\b.*?</\1>#si', '', $template);
        preg_match_all('/(?<![\w@.])@([A-Za-z]{2,})\b(?![.-])/', $text, $matches);

        foreach (array_unique($matches[1]) as $name) {
            if (!$this->isDirective($name) && $this->looksLikeDirective($name)) {
                ($this->unknownHandler)($name, $path);
            }
        }
    }

    private function looksLikeDirective(string $name): bool
    {
        // Known from other template engines, and not supported here.
        if (in_array($name, ['env', 'production', 'class', 'style', 'session', 'includeWhen', 'includeUnless', 'includeFirst', 'each', 'prepend', 'endprepend', 'pushOnce', 'use', 'inject', 'dd', 'dump', 'lang', 'choice', 'fragment', 'aware', 'props'], true)) {
            return true;
        }

        $lower = strtolower($name);

        foreach ([...self::BUILTIN_DIRECTIVES, ...array_keys($this->directives)] as $known) {
            $known = (string) $known;

            // A difference in capitals, or one letter in a word long enough to tell.
            if ($lower === strtolower($known) || (strlen($name) >= 4 && levenshtein($lower, strtolower($known)) === 1)) {
                return true;
            }
        }

        return false;
    }

    protected function stripComments(string $template): string
    {
        return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $template);
    }

    protected function storePhpBlocks(string $template): string
    {
        $template = (string) preg_replace_callback(
            '/@php(?![ \t]*\()\s*(.*?)@endphp/s',
            function (array $m): string {
                return $this->placeholder('<?php ' . $m[1] . ' ?>');
            },
            $template,
        );

        return $template;
    }

    protected function storeRawPhp(string $template): string
    {
        return (string) preg_replace_callback(
            '/<\?(?:php|=)(.*?)(?:\?>|$)/s',
            function (array $m): string {
                return $this->placeholder($m[0]);
            },
            $template,
        );
    }

    /**
     * <x-alert type="ok" :count="$n">text</x-alert> is the view
     * components/alert with $type, $count, and $slot.
     */
    protected function compileComponentTags(string $template): string
    {
        $attributes = '((?:\s+:?[A-Za-z_][\w-]*(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'))?)*)\s*';

        return (string) preg_replace_callback(
            '/<x-([a-z0-9][a-z0-9._-]*)' . $attributes . '(\/?)>|<\/x-[a-z0-9][a-z0-9._-]*\s*>/i',
            function (array $m): string {
                if (!isset($m[1])) {
                    return $this->placeholder('<?php $__ctx->renderComponent(); ?>');
                }

                preg_match_all('/(:?)([A-Za-z_][\w-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'))?/', $m[2], $found, PREG_SET_ORDER);
                $data = [];

                foreach ($found as $attribute) {
                    $name = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $attribute[2]))));
                    $value = ($attribute[3] ?? '') !== '' ? $attribute[3] : ($attribute[4] ?? '');

                    if ($attribute[1] === '' && (str_contains($value, '{{') || str_contains($value, '{!!'))) {
                        throw new ViewException("<x-{$m[1]}>: write :{$attribute[2]}=\"\$value\" instead of {{ }} inside an attribute.");
                    }

                    $data[] = var_export($name, true) . ' => ' . match (true) {
                        $attribute[1] === ':' => $value,
                        !str_contains($attribute[0], '=') => 'true',
                        default => var_export($value, true),
                    };
                }

                $open = '<?php $__ctx->startComponent(' . var_export('components.' . $m[1], true) . ', [' . implode(', ', $data) . ']); ?>';

                return $this->placeholder($m[3] === '/' ? $open . '<?php $__ctx->renderComponent(); ?>' : $open);
            },
            $template,
        );
    }

    protected function placeholder(string $content): string
    {
        // Not a letter at either end: "@endif" right before one stays "@endif".
        $key = "\x1A" . 'EXORA_' . $this->placeholderCounter++ . "\x1A";
        $this->placeholders[$key] = $content;

        return $key;
    }

    protected function restorePlaceholders(string $template): string
    {
        // Restore in reverse order so nested placeholders resolve.
        do {
            $previous = $template;
            $template = strtr($template, $this->placeholders);
        } while ($template !== $previous && $this->placeholders !== []);

        return $template;
    }

    /**
     * Compile Blade-like directives (@if(...), @foreach(...), ...).
     */
    protected function compileStatements(string $template): string
    {
        $result = '';
        $length = strlen($template);
        $offset = 0;

        while ($offset < $length) {
            $pos = strpos($template, '@', $offset);

            if ($pos === false) {
                $result .= substr($template, $offset);
                break;
            }

            if (($template[$pos + 1] ?? '') === '@') {
                // Escaped @@directive renders as a literal @directive.
                $result .= substr($template, $offset, $pos - $offset) . '@';
                $offset = $pos + 2;
                continue;
            }

            if (preg_match('/\G@([A-Za-z_][A-Za-z0-9_]*)/', $template, $match, 0, $pos) !== 1) {
                $result .= substr($template, $offset, $pos - $offset + 1);
                $offset = $pos + 1;
                continue;
            }

            $name = $match[1];

            // Leave e-mail addresses (word@domain.tld) untouched unless the token is a known directive.
            if ($pos > 0 && preg_match('/[A-Za-z0-9_]/', $template[$pos - 1]) === 1 && (!$this->isDirective($name) || $this->isDomain($template, $name, $pos + strlen($match[0])))) {
                $result .= substr($template, $offset, $pos - $offset + 1);
                $offset = $pos + 1;
                continue;
            }
            $afterName = $pos + strlen($match[0]);
            $expression = null;
            $end = $afterName;

            if ($afterName < $length && $template[$afterName] === '(') {
                [$expression, $end] = $this->parseExpression($template, $afterName);
            }

            $compiled = $this->compileDirective($name, $expression);

            if ($compiled === null) {
                // Unknown directive: keep the text verbatim.
                $result .= substr($template, $offset, $afterName - $offset);
                $offset = $afterName;
                continue;
            }

            $result .= substr($template, $offset, $pos - $offset) . $compiled;
            $offset = $end;
        }

        return $result;
    }

    /**
     * @var list<string>
     */
    protected const BUILTIN_DIRECTIVES = [
        'if', 'elseif', 'else', 'endif', 'unless', 'endunless', 'isset', 'endisset', 'empty', 'endempty',
        'foreach', 'endforeach', 'forelse', 'endforelse', 'for', 'endfor', 'while', 'endwhile', 'break', 'continue',
        'extends', 'section', 'show', 'endsection', 'stop', 'yield', 'parent', 'include', 'includeIf',
        'component', 'endcomponent', 'checked', 'selected', 'disabled', 'readonly', 'required', 'once', 'endonce', 'push', 'endpush', 'stack', 'json', 'php', 'method', 'error', 'enderror',
        ...self::ACCESS_DIRECTIVES,
    ];

    /**
     * @var list<string>
     */
    protected const ACCESS_DIRECTIVES = [
        'auth', 'endauth', 'guest', 'endguest', 'can', 'endcan', 'cannot', 'endcannot', 'csrf', 'switch', 'endswitch',
    ];

    protected function isDirective(string $name): bool
    {
        return in_array($name, self::BUILTIN_DIRECTIVES, true) || isset($this->directives[$name]);
    }

    /**
     * "info@auth.com" is an address, not the @auth directive.
     */
    private function isDomain(string $template, string $name, int $after): bool
    {
        return in_array($name, [...self::ACCESS_DIRECTIVES, 'once', 'endonce'], true) && substr($template, $after, 1) === '.';
    }

    protected function compileDirective(string $name, ?string $expression): ?string
    {
        $expr = $expression ?? '';

        switch ($name) {
            // Conditionals
            case 'if':
                return "<?php if({$expr}): ?>";
            case 'elseif':
                return "<?php elseif({$expr}): ?>";
            case 'else':
                return '<?php else: ?>';
            case 'endif':
                return '<?php endif; ?>';
            case 'unless':
                return "<?php if(!({$expr})): ?>";
            case 'endunless':
                return '<?php endif; ?>';
            case 'isset':
                return "<?php if(isset({$expr})): ?>";
            case 'endisset':
                return '<?php endif; ?>';
            case 'empty':
                if ($expression === null && $this->forelseStack !== []) {
                    return '<?php endforeach; if ($__empty_' . end($this->forelseStack) . '): ?>';
                }

                return "<?php if(empty({$expr})): ?>";
            case 'endempty':
                return '<?php endif; ?>';

                // Loops
            case 'foreach':
                return "<?php foreach({$expr}): ?>";
            case 'endforeach':
                return '<?php endforeach; ?>';
            case 'forelse':
                $id = ++$this->forelseCounter;
                $this->forelseStack[] = (string) $id;

                return "<?php \$__empty_{$id} = true; foreach({$expr}): \$__empty_{$id} = false; ?>";
            case 'endforelse':
                array_pop($this->forelseStack);

                return '<?php endif; ?>';
            case 'for':
                return "<?php for({$expr}): ?>";
            case 'endfor':
                return '<?php endfor; ?>';
            case 'while':
                return "<?php while({$expr}): ?>";
            case 'endwhile':
                return '<?php endwhile; ?>';
            case 'break':
                return $expression !== null ? "<?php break {$expr}; ?>" : '<?php break; ?>';
            case 'continue':
                return $expression !== null ? "<?php continue {$expr}; ?>" : '<?php continue; ?>';

                // Layouts
            case 'extends':
                $this->extends = $expr;

                return '';
            case 'section':
                return "<?php \$__ctx->startSection({$expr}); ?>";
            case 'show':
                return '<?php $__ctx->stopSectionAndShow(); ?>';
            case 'endsection':
            case 'stop':
                return '<?php $__ctx->stopSection(); ?>';
            case 'yield':
                return "<?php echo \$__ctx->yieldContent({$expr}); ?>";
            case 'parent':
                return "<?php echo '@parent'; ?>";

                // Includes & components
            case 'include':
                return "<?php echo \$__env->make({$expr})->inherit(get_defined_vars())->withContext(\$__ctx)->render(); ?>";
            case 'includeIf':
                return "<?php if (\$__env->exists({$this->firstArgument($expr)})): echo \$__env->make({$expr})->inherit(get_defined_vars())->withContext(\$__ctx)->render(); endif; ?>";
            case 'component':
                return "<?php \$__ctx->startComponent({$expr}); ?>";
            case 'endcomponent':
                return '<?php $__ctx->renderComponent(); ?>';

                // Form attributes: <option @selected($id === $old)>
            case 'checked':
            case 'selected':
            case 'disabled':
            case 'readonly':
            case 'required':
                if ($expression === null) {
                    return null;
                }

                return "<?php if({$expr}): echo '{$name}'; endif; ?>";

                // Only the first time on a page, however often the file is included.
            case 'once':
                $key = var_export(md5(($this->path ?? '') . '#' . ++$this->onceCounter), true);

                return "<?php if (\$__ctx->once({$key})): ?>";
            case 'endonce':
                return '<?php endif; ?>';

                // Stacks
            case 'push':
                return "<?php \$__ctx->startPush({$expr}); ?>";
            case 'endpush':
                return '<?php $__ctx->stopPush(); ?>';
            case 'stack':
                return "<?php echo \$__ctx->yieldPushContent({$expr}); ?>";

                // Validation errors: $message is available inside the block.
            case 'error':
                return "<?php if (\$errors->has({$expr})): \$__message = \$message ?? null; \$message = \$errors->first({$expr}); ?>";
            case 'enderror':
                return '<?php $message = $__message; endif; ?>';

                // Misc
            case 'json':
                return "<?php echo json_encode({$expr}, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>";
            case 'method':
                return "<?php echo '<input type=\"hidden\" name=\"_method\" value=\"' . e({$expr}) . '\">'; ?>";
            case 'php':
                if ($expression !== null) {
                    return "<?php {$expr}; ?>";
                }

                return null;
        }

        // A directive of your own with one of these names comes first.
        if (isset($this->directives[$name])) {
            return ($this->directives[$name])($expr);
        }

        $guard = $expr !== '' ? $expr : "'session'";

        return match ($name) {
            'auth' => "<?php if (auth({$guard})->check()): ?>",
            'guest' => "<?php if (!auth({$guard})->check()): ?>",
            'can' => "<?php if (can({$expr})): ?>",
            'cannot' => "<?php if (!can({$expr})): ?>",
            'endauth', 'endguest', 'endcan', 'endcannot' => '<?php endif; ?>',
            'csrf' => '<?php echo csrf_field(); ?>',
            // Left as text, every case would be shown to everyone.
            'switch', 'endswitch' => throw new ViewException('@switch is not supported; use @if and @elseif.'),
            default => null,
        };
    }

    /**
     * Compile {{ }} and {!! !!} echoes.
     */
    protected function compileEchoes(string $template): string
    {
        // Protect @{{ ... }} so JS frameworks can use mustache syntax literally.
        $template = (string) preg_replace_callback(
            '/@(\{\{.*?\}\})/s',
            fn (array $m): string => $this->placeholder($m[1]),
            $template,
        );

        // Raw echo: {!! $var !!}
        $template = (string) preg_replace_callback(
            '/\{!!\s*(.+?)\s*!!\}/s',
            fn (array $m): string => '<?php echo ' . $m[1] . '; ?>',
            $template,
        );

        // Escaped echo: {{ $var }}
        $template = (string) preg_replace_callback(
            '/\{\{\s*(.+?)\s*\}\}/s',
            fn (array $m): string => '<?php echo e(' . $m[1] . '); ?>',
            $template,
        );

        return $template;
    }

    /**
     * Parse a balanced parenthesised expression starting at $start (which must be "(").
     *
     * @return array{0: string, 1: int} [expression without outer parens, offset after ")"]
     */
    protected function parseExpression(string $template, int $start): array
    {
        $length = strlen($template);
        $depth = 0;
        $inString = null;
        $escaped = false;

        for ($i = $start; $i < $length; $i++) {
            $char = $template[$i];

            if ($inString !== null) {
                if ($escaped) {
                    $escaped = false;
                    continue;
                }

                if ($char === '\\') {
                    $escaped = true;
                    continue;
                }

                if ($char === $inString) {
                    $inString = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $inString = $char;
                continue;
            }

            if ($char === '(') {
                $depth++;
                continue;
            }

            if ($char === ')') {
                $depth--;

                if ($depth === 0) {
                    return [substr($template, $start + 1, $i - $start - 1), $i + 1];
                }
            }
        }

        throw new ViewException('Unclosed directive expression: missing closing parenthesis.');
    }

    protected function firstArgument(string $expression): string
    {
        // Extract the first argument of a compiled expression like "'name', [...]".
        $depth = 0;
        $inString = null;
        $escaped = false;
        $length = strlen($expression);

        for ($i = 0; $i < $length; $i++) {
            $char = $expression[$i];

            if ($inString !== null) {
                if ($escaped) {
                    $escaped = false;
                    continue;
                }

                if ($char === '\\') {
                    $escaped = true;
                    continue;
                }

                if ($char === $inString) {
                    $inString = null;
                }

                continue;
            }

            if ($char === "'" || $char === '"') {
                $inString = $char;
                continue;
            }

            if ($char === '(' || $char === '[') {
                $depth++;
                continue;
            }

            if ($char === ')' || $char === ']') {
                $depth--;
                continue;
            }

            if ($char === ',' && $depth === 0) {
                return trim(substr($expression, 0, $i));
            }
        }

        return trim($expression);
    }

    /**
     * Register a custom directive. The handler receives the raw expression and
     * returns compiled PHP.
     *
     * @param callable(string): string $handler
     */
    public function directive(string $name, callable $handler): void
    {
        $this->directives[$name] = $handler;
    }

    /**
     * Compile a template file into PHP source.
     */
    public function compileFile(string $path): string
    {
        $content = file_get_contents($path);

        if ($content === false) {
            throw new ViewException("Unable to read template [{$path}].");
        }

        try {
            return $this->compile($content, $path);
        } catch (Throwable $e) {
            throw new ViewException("Error compiling template [{$path}]: {$e->getMessage()}", 0, $e);
        }
    }
}
