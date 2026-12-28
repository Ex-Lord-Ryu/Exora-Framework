<?php

declare(strict_types=1);

namespace Exora\Console\Commands;

use Exora\Console\Command;
use Exora\Console\Input;
use Exora\Console\Output;
use Exora\Core\Support\Locale;

/**
 * Try PHP against the running application:
 *
 *   php exora tinker
 *   > User::count()
 *   php exora tinker --execute="now()->translate()"
 */
class TinkerCommand extends Command
{
    protected string $name = 'tinker';

    protected string $description = 'Run PHP inside the application (--execute="code", --force in production)';

    protected ?array $accepts = ['force', 'execute'];

    /** @var array<string, mixed> variables kept between lines */
    private array $variables = [];

    /** @var list<string> "use" lines, repeated before every line */
    private array $imports = [];

    /**
     * @param resource|null $input
     */
    public function __construct(private $input = null)
    {
    }

    public function handle(Input $input, Output $output): int
    {
        // Everything here can change live data.
        if (app()->isProduction() && !$input->hasOption('force')) {
            $output->error(Locale::choose(
                'Ini production: perubahan di tinker mengenai data asli. Tambahkan --force kalau yakin.',
                'This is production: what you do here touches real data. Add --force if you are sure.',
            ));

            return 1;
        }

        $alias = $this->shortNames();
        spl_autoload_register($alias);

        try {
            $execute = $input->option('execute');

            return is_string($execute) ? ($this->run($execute, $output) ? 0 : 1) : $this->loop($output);
        } finally {
            spl_autoload_unregister($alias);
        }
    }

    private function loop(Output $output): int
    {
        $stream = $this->input ?? STDIN;
        $output->writeln(Locale::choose('Ketik PHP, lalu Enter. "exit" untuk keluar.', 'Type PHP and press Enter. "exit" to leave.'));
        $code = '';

        while (true) {
            $output->write($code === '' ? '> ' : '. ');
            $line = fgets($stream);

            if ($line === false) {
                break;
            }

            if ($code === '' && in_array(trim($line), ['exit', 'quit', 'exit;', 'quit;'], true)) {
                break;
            }

            $code .= $line;

            if ($this->unfinished($code)) {
                continue;
            }

            if (trim($code) !== '') {
                $this->run($code, $output);
            }

            $code = '';
        }

        return 0;
    }

    /**
     * A bracket or a string is still open.
     */
    private function unfinished(string $code): bool
    {
        $depth = 0;
        $quote = false;

        foreach (\PhpToken::tokenize('<?php ' . $code) as $token) {
            if ($token->text === '"') {
                $quote = !$quote;
            } elseif (in_array($token->text, ['{', '(', '[', '${'], true) || $token->is(T_CURLY_OPEN)) {
                $depth++;
            } elseif (in_array($token->text, ['}', ')', ']'], true)) {
                $depth--;
            } elseif ($token->text === "'" || ($token->is(T_ENCAPSED_AND_WHITESPACE) && str_starts_with($token->text, "'"))) {
                return true;
            }
        }

        return $depth > 0 || $quote;
    }

    private function run(string $code, Output $output): bool
    {
        $code = rtrim(trim($code), ';');

        if (preg_match('/^use\s+[\\\\\w]+(\s+as\s+\w+)?$/', $code) === 1) {
            $this->imports[] = $code . ';';

            return true;
        }

        $imports = implode('', $this->imports);

        // An expression is shown; anything else is only run.
        try {
            \PhpToken::tokenize('<?php return ' . $code . "\n;", TOKEN_PARSE);
            $source = $imports . 'return ' . $code . "\n;";
            $shows = true;
        } catch (\ParseError) {
            $source = $imports . $code . "\n;";
            $shows = false;
        }

        ob_start();

        try {
            $result = $this->evaluate($source);
        } catch (\Throwable $e) {
            $output->write((string) ob_get_clean());
            $output->error($e::class . ': ' . $e->getMessage());

            return false;
        }

        $printed = (string) ob_get_clean();

        if ($printed !== '') {
            $output->writeln(rtrim($printed, "\r\n"));
        }

        if ($shows) {
            $output->writeln('= ' . $this->describe($result));
        }

        return true;
    }

    private function evaluate(string $__source): mixed
    {
        extract($this->variables);

        $__result = eval($__source);
        $__variables = get_defined_vars();
        unset($__variables['__source'], $__variables['__result']);
        $this->variables = $__variables;

        return $__result;
    }

    /**
     * "User" means App\Models\User here.
     */
    private function shortNames(): \Closure
    {
        return static function (string $class): void {
            $model = 'App\\Models\\' . $class;

            if (!str_contains($class, '\\') && class_exists($model)) {
                class_alias($model, $class);
            }
        };
    }

    private function describe(mixed $value): string
    {
        if (is_object($value)) {
            $data = match (true) {
                $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s P'),
                $value instanceof \JsonSerializable => $value->jsonSerialize(),
                method_exists($value, 'toArray') => $value->toArray(),
                default => get_object_vars($value),
            };

            return $value::class . ' ' . $this->json($data);
        }

        return is_resource($value) ? get_debug_type($value) : $this->json($value);
    }

    private function json(mixed $value): string
    {
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $json = $json === false ? get_debug_type($value) : $json;

        return strlen($json) > 20000 ? substr($json, 0, 20000) . "\n..." : $json;
    }
}
