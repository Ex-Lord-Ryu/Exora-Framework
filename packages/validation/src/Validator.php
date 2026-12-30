<?php

declare(strict_types=1);

namespace Exora\Validation;

use Closure;
use DateTimeImmutable;
use Exora\Core\Support\Arr;
use Exora\Database\Connection;
use Exora\Database\DatabaseException;
use Exora\Database\DatabaseManager;
use Exora\Http\Exception\ValidationException;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Validates arrays/requests against rule strings:
 *   'email' => 'required|email|unique:users,email'
 *
 * Rule parameters are comma separated: rule:param1,param2.
 * A field named "tags.*" validates each element of an array value.
 */
class Validator
{
    /** Content types accepted per extension. Extensions not listed are rejected. */
    protected const MIME_TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp'],
        'svg' => ['image/svg+xml'],
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'json' => ['application/json', 'text/plain'],
        'xml' => ['text/xml', 'application/xml'],
        'zip' => ['application/zip'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
        'xls' => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/CDFV2', 'application/x-ole-storage'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'mp3' => ['audio/mpeg'],
        'mp4' => ['video/mp4'],
    ];

    /** @var array<string, mixed> */
    protected array $data;

    /** @var array<string, list<mixed>> */
    protected array $rules = [];

    /** @var array<string, string> */
    protected array $messages = [];

    /** @var array<string, string> custom attribute names */
    protected array $attributes = [];

    /** @var array<string, Closure> custom rules: name => fn($attribute, $value, $params): bool */
    protected array $extensions = [];

    protected MessageBag $errors;

    protected ?DatabaseManager $db;

    protected string $locale;

    protected bool $stopOnFirstFailure = false;

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes
     */
    public function __construct(
        array $data,
        array $rules,
        array $messages = [],
        array $attributes = [],
        ?DatabaseManager $db = null,
        string $locale = 'en',
    ) {
        $this->data = $data;
        $this->messages = $messages;
        $this->attributes = $attributes;
        $this->db = $db;
        $this->locale = $locale;
        $this->errors = new MessageBag();

        foreach ($rules as $field => $ruleSet) {
            $this->rules[$field] = $this->parseRules($ruleSet);
        }
    }

    /**
     * @param array<string, mixed> $rules
     * @return list<mixed>
     */
    protected function parseRules(mixed $rules): array
    {
        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }

        if (!is_array($rules)) {
            return [$rules];
        }

        $parsed = [];

        foreach ($rules as $rule) {
            if (is_string($rule) && $rule !== '') {
                $parsed[] = $rule;
            } elseif ($rule instanceof Rule || $rule instanceof Closure) {
                $parsed[] = $rule;
            }
        }

        return $parsed;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes
     */
    public static function make(
        array $data,
        array $rules,
        array $messages = [],
        array $attributes = [],
        ?DatabaseManager $db = null,
        string $locale = 'en',
    ): self {
        return new self($data, $rules, $messages, $attributes, $db, $locale);
    }

    /**
     * @param string $name
     * @param Closure $handler fn(string $attribute, mixed $value, list<string> $parameters, Validator $validator): bool
     */
    public function extend(string $name, Closure $handler): void
    {
        $this->extensions[$name] = $handler;
    }

    public function stopOnFirstFailure(bool $value = true): static
    {
        $this->stopOnFirstFailure = $value;

        return $this;
    }

    public function fails(): bool
    {
        $this->validate();

        return $this->errors->any();
    }

    public function passes(): bool
    {
        return !$this->fails();
    }

    public function errors(): MessageBag
    {
        $this->validate();

        return $this->errors;
    }

    /**
     * @return array<string, mixed> validated data (only keys that have rules)
     */
    public function validated(): array
    {
        if ($this->fails()) {
            throw new ValidationException('The given data was invalid.', $this->errors->toArray());
        }

        $validated = [];
        $keys = array_map('strval', array_keys($this->rules));

        foreach ($keys as $key) {
            // A parent of other rules is built from them: "items" with
            // "items.*.qty" keeps no key that has no rule.
            $hasChildren = array_filter($keys, static fn (string $other): bool => str_starts_with($other, $key . '.')) !== [];

            foreach ($this->paths($this->data, explode('.', $key)) as $path) {
                $value = Arr::get($this->data, $path);

                if (!$hasChildren || !is_array($value) || $value === []) {
                    Arr::set($validated, $path, $value);
                }
            }
        }

        return $validated;
    }

    /**
     * The keys of the data that a rule key names; "*" stands for any of them.
     *
     * @param list<string> $segments
     *
     * @return list<string>
     */
    private function paths(mixed $data, array $segments, string $prefix = ''): array
    {
        if ($segments === []) {
            return [$prefix];
        }

        $segment = array_shift($segments);

        if (!is_array($data)) {
            return [];
        }

        $paths = [];

        foreach ($segment === '*' ? array_keys($data) : [$segment] as $key) {
            if (array_key_exists($key, $data)) {
                array_push($paths, ...$this->paths($data[$key], $segments, $prefix === '' ? (string) $key : "{$prefix}.{$key}"));
            }
        }

        return $paths;
    }

    /**
     * Throw a ValidationException when validation fails.
     */
    public function validate(): void
    {
        if ($this->errors->any()) {
            return;
        }

        $this->run();
    }

    protected function run(): void
    {
        foreach ($this->rules as $field => $rules) {
            if (str_contains($field, '*')) {
                $this->validateWildcard($field, $rules);
                continue;
            }

            $this->validateField($field, $rules, Arr::has($this->data, $field), Arr::get($this->data, $field));
        }
    }

    /**
     * @param list<mixed> $rules
     */
    protected function validateWildcard(string $pattern, array $rules): void
    {
        foreach ($this->fields($this->data, explode('.', $pattern)) as $field) {
            $this->validateField($field, $rules, Arr::has($this->data, $field), Arr::get($this->data, $field));
        }
    }

    /**
     * The fields a wildcard rule is about, also those that are missing: unlike
     * paths(), a name after the last "*" need not exist, so it can be required.
     *
     * @param list<string> $segments
     *
     * @return list<string>
     */
    private function fields(mixed $data, array $segments, string $prefix = ''): array
    {
        if (!in_array('*', $segments, true)) {
            $rest = implode('.', $segments);

            return [$prefix === '' ? $rest : ($rest === '' ? $prefix : "{$prefix}.{$rest}")];
        }

        $segment = array_shift($segments);
        $fields = [];

        if (!is_array($data)) {
            return [];
        }

        foreach ($segment === '*' ? array_keys($data) : [$segment] as $key) {
            array_push($fields, ...$this->fields($data[$key] ?? null, $segments, $prefix === '' ? (string) $key : "{$prefix}.{$key}"));
        }

        return $fields;
    }

    /**
     * @param list<mixed> $rules
     */
    protected function validateField(string $field, array $rules, bool $present, mixed $value): void
    {
        $nullable = in_array('nullable', $this->ruleNames($rules), true);
        $hasValue = $present && $value !== null && $value !== '';

        // "sometimes": skip unless field is present
        if (in_array('sometimes', $this->ruleNames($rules), true) && !$present) {
            return;
        }

        if ($nullable && ($value === null || $value === '')) {
            return;
        }

        foreach ($rules as $rule) {
            if ($rule === 'nullable' || $rule === 'sometimes' || $rule === 'bail') {
                continue;
            }

            $failed = false;
            $message = null;

            if ($rule instanceof Rule) {
                $failed = !$rule->passes($field, $value, [], $this);
                $message = $rule->message();
            } elseif ($rule instanceof Closure) {
                $result = $rule($field, $value, $this);
                $failed = $result === false || is_string($result);
                $message = is_string($result) ? $result : null;
            } else {
                [$name, $parameters] = $this->parseRule((string) $rule);

                // Do not ask the database about a value that is already wrong.
                if (($name === 'unique' || $name === 'exists') && $this->errors->has($field)) {
                    continue;
                }

                $failed = !$this->checkRule($name, $field, $value, $parameters, $present);
                $message = $this->makeMessage($name, $field, $parameters);
            }

            if ($failed) {
                $this->errors->add($field, $message ?? $this->makeMessage('invalid', $field, []));

                // "bail": the first failure of this field is enough.
                if ($this->stopOnFirstFailure || in_array('bail', $this->ruleNames($rules), true)) {
                    return;
                }

                // Do not run further rules for this field after "required" fails.
                if ($rule === 'required') {
                    return;
                }
            }
        }
    }

    /**
     * @param list<mixed> $rules
     * @return list<string>
     */
    protected function ruleNames(array $rules): array
    {
        $names = [];

        foreach ($rules as $rule) {
            if (is_string($rule)) {
                $names[] = explode(':', $rule, 2)[0];
            }
        }

        return $names;
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    protected function parseRule(string $rule): array
    {
        $parts = explode(':', $rule, 2);
        $name = $parts[0];
        $parameters = isset($parts[1]) && $parts[1] !== '' ? array_map('trim', explode(',', $parts[1])) : [];

        // A pattern is one parameter, commas and all: "regex:/^.{2,5}$/".
        if (str_contains($parts[0], 'regex') && isset($parts[1])) {
            $parameters = [$parts[1]];
        }

        return [$name, $parameters];
    }

    /**
     * @param list<string> $parameters
     */
    protected function checkRule(string $name, string $field, mixed $value, array $parameters, bool $present): bool
    {
        if (isset($this->extensions[$name])) {
            return (bool) ($this->extensions[$name])($field, $value, $parameters, $this);
        }

        // Spaces alone are not an answer.
        $isEmpty = $value === null || $value === [] || (is_string($value) && trim($value) === '');

        return match ($name) {
            'required' => !$isEmpty,
            'filled' => $present && !$isEmpty,
            'present' => $present,
            'required_if' => $this->requiredIf($value, $parameters),
            'required_unless' => $this->requiredUnless($value, $parameters),
            'required_with' => $this->requiredWith($value, $parameters),
            'required_without' => $this->requiredWithout($value, $parameters),
            'string' => is_string($value),
            'numeric' => is_numeric($value),
            'integer', 'int' => is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1
                // Larger than PHP can hold is not an integer.
                && filter_var(preg_replace('/^(-?)0+(?=\d)/', '$1', $value), FILTER_VALIDATE_INT) !== false),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1'], true),
            'array' => is_array($value),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            'url' => $this->isWebUrl($value, $parameters),
            'uncommon_password' => is_string($value) && !CommonPasswords::has($value),
            'ip' => is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false,
            'json' => $this->isJsonString($value),
            'date' => $this->isDate($value),
            'date_format' => $this->matchesDateFormat($value, $parameters[0] ?? 'Y-m-d'),
            'regex' => is_string($value) && @preg_match($this->normalizeRegex($parameters[0] ?? ''), $value) === 1,
            'alpha' => is_string($value) && preg_match('/^[\pL]+$/u', $value) === 1,
            'alpha_num' => is_string($value) && preg_match('/^[\pL\pN]+$/u', $value) === 1,
            'alpha_dash' => is_string($value) && preg_match('/^[\pL\pN_-]+$/u', $value) === 1,
            'digits' => is_string($value) || is_int($value) ? preg_match('/^\d{' . (int) ($parameters[0] ?? 0) . '}$/', (string) $value) === 1 : false,
            'digits_between' => $this->digitsBetween($value, $parameters),
            'min' => $this->sizeAtLeast($value, $parameters, $field),
            'max' => $this->sizeAtMost($value, $parameters, $field),
            'between' => $this->sizeBetween($value, $parameters, $field),
            'size' => $this->sizeEquals($value, $parameters, $field),
            'in' => $this->in($value, $parameters),
            'not_in' => !$this->in($value, $parameters),
            'same' => $value === Arr::get($this->data, $parameters[0] ?? ''),
            'different' => $value !== Arr::get($this->data, $parameters[0] ?? ''),
            'confirmed' => $value === Arr::get($this->data, $field . '_confirmation'),
            'current_password' => $this->currentPassword($value, $parameters[0] ?? null),
            'gt' => $this->compare($value, $parameters[0] ?? '0', $field, '>'),
            'gte' => $this->compare($value, $parameters[0] ?? '0', $field, '>='),
            'lt' => $this->compare($value, $parameters[0] ?? '0', $field, '<'),
            'lte' => $this->compare($value, $parameters[0] ?? '0', $field, '<='),
            'unique' => $this->unique($field, $value, $parameters),
            'exists' => $this->exists($value, $parameters),
            'distinct' => $this->distinct($field, $value),
            'file' => $value instanceof UploadedFileInterface,
            'image' => $this->isImage($value),
            'mimes' => $this->mimes($value, $parameters),
            'uploaded' => $value instanceof UploadedFileInterface && $value->getError() === UPLOAD_ERR_OK,
            'accepted' => in_array($value, ['yes', 'on', '1', 1, true, 'true'], true),
            'after' => $this->compareDates($field, $value, $parameters, static fn (int $a, int $b): bool => $a > $b),
            'before' => $this->compareDates($field, $value, $parameters, static fn (int $a, int $b): bool => $a < $b),
            'after_or_equal' => $this->compareDates($field, $value, $parameters, static fn (int $a, int $b): bool => $a >= $b),
            'before_or_equal' => $this->compareDates($field, $value, $parameters, static fn (int $a, int $b): bool => $a <= $b),
            'date_equals' => $this->compareDates($field, $value, $parameters, static fn (int $a, int $b): bool => $a === $b),
            'uuid' => is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $value) === 1,
            'starts_with' => is_string($value) && $this->affix($value, $parameters, 'str_starts_with'),
            'ends_with' => is_string($value) && $this->affix($value, $parameters, 'str_ends_with'),
            'lowercase' => is_string($value) && mb_strtolower($value) === $value,
            'uppercase' => is_string($value) && mb_strtoupper($value) === $value,
            'decimal' => $this->hasDecimals($value, $parameters),
            'enum' => $this->inEnum($value, $parameters[0] ?? ''),
            'prohibited' => $isEmpty,
            'timezone' => is_string($value) && in_array($value, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true),
            'mimetypes' => in_array($this->detectType($value), $parameters, true),
            'dimensions' => $this->hasDimensions($value, $parameters),
            default => throw new \InvalidArgumentException("Validation rule [{$name}] does not exist."),
        };
    }

    // ---------------------------------------------------------------------
    // Complex rules
    // ---------------------------------------------------------------------

    /**
     * @param list<string> $parameters
     */
    protected function requiredIf(mixed $value, array $parameters): bool
    {
        $other = Arr::get($this->data, $parameters[0] ?? '');
        $expected = $parameters[1] ?? null;

        if ($other == $expected) {
            return $value !== null && $value !== [] && !(is_string($value) && trim($value) === '');
        }

        return true;
    }

    /**
     * @param list<string> $parameters
     */
    protected function requiredUnless(mixed $value, array $parameters): bool
    {
        $other = Arr::get($this->data, $parameters[0] ?? '');
        $values = array_slice($parameters, 1);

        if (($other !== null && !is_scalar($other)) || !in_array((string) $other, $values, true)) {
            return $value !== null && $value !== '' && $value !== [];
        }

        return true;
    }

    /**
     * @param list<string> $parameters
     */
    protected function requiredWith(mixed $value, array $parameters): bool
    {
        foreach ($parameters as $other) {
            $otherValue = Arr::get($this->data, $other);

            if ($otherValue !== null && $otherValue !== '') {
                return $value !== null && $value !== '' && $value !== [];
            }
        }

        return true;
    }

    /**
     * @param list<string> $parameters
     */
    protected function requiredWithout(mixed $value, array $parameters): bool
    {
        foreach ($parameters as $other) {
            $otherValue = Arr::get($this->data, $other);

            if ($otherValue === null || $otherValue === '') {
                return $value !== null && $value !== '' && $value !== [];
            }
        }

        return true;
    }

    /**
     * http and https, unless the rule names others: "url:ftp,https". A
     * "javascript:" address in a link would run as script.
     *
     * @param list<string> $schemes
     */
    private function isWebUrl(mixed $value, array $schemes): bool
    {
        return is_string($value)
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), $schemes === [] ? ['http', 'https'] : $schemes, true);
    }

    protected function isJsonString(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        json_decode($value);

        return json_last_error() === JSON_ERROR_NONE;
    }

    protected function isDate(mixed $value): bool
    {
        if ($value instanceof \DateTimeInterface) {
            return true;
        }

        if (!is_string($value) || trim($value) === '' || str_contains($value, "\0")) {
            return false;
        }

        // A real calendar date: not "next friday", not 31 February.
        $parts = date_parse($value);

        return $parts['error_count'] === 0 && $parts['warning_count'] === 0
            && is_int($parts['year']) && is_int($parts['month']) && is_int($parts['day'])
            && checkdate($parts['month'], $parts['day'], $parts['year']);
    }

    /**
     * The other side is a field of the input, or a date such as "today".
     *
     * @param list<string>             $parameters
     * @param Closure(int, int): bool $holds
     */
    protected function compareDates(string $field, mixed $value, array $parameters, Closure $holds): bool
    {
        $other = $parameters[0] ?? '';

        // Under a wildcard, "after:items.*.start" means the same row.
        if (str_contains($other, '*')) {
            foreach (explode('.', $field) as $segment) {
                if (ctype_digit($segment)) {
                    $other = (string) preg_replace('/\*/', $segment, $other, 1);
                }
            }
        }

        $left = $this->timestamp($value);
        $right = $this->timestamp(Arr::has($this->data, $other) ? Arr::get($this->data, $other) : $other);

        return $left !== null && $right !== null && $holds($left, $right);
    }

    private function timestamp(mixed $value): ?int
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->getTimestamp();
        }

        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $time = strtotime($value);

        return $time === false ? null : $time;
    }

    /**
     * @param list<string>                  $parameters
     * @param callable(string, string): bool $matches
     */
    private function affix(string $value, array $parameters, callable $matches): bool
    {
        foreach ($parameters as $affix) {
            if ($matches($value, $affix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * "decimal:2" needs two places, "decimal:0,2" at most two.
     *
     * @param list<string> $parameters
     */
    private function hasDecimals(mixed $value, array $parameters): bool
    {
        if (!is_numeric($value) || preg_match('/^[+-]?\d*(?:\.(\d*))?$/', (string) $value, $match) !== 1) {
            return false;
        }

        $places = strlen($match[1] ?? '');
        $min = (int) ($parameters[0] ?? 0);

        return $places >= $min && $places <= (int) ($parameters[1] ?? $min);
    }

    private function inEnum(mixed $value, string $class): bool
    {
        if (!is_subclass_of($class, \BackedEnum::class)) {
            throw new \InvalidArgumentException("Rule [enum] needs a backed enum, got [{$class}].");
        }

        if (!is_string($value) && !is_int($value)) {
            return false;
        }

        foreach ($class::cases() as $case) {
            if ((string) $case->value === (string) $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the content of an upload is, whatever the client called it.
     */
    private function detectType(mixed $value, int $bytes = 65536): ?string
    {
        $content = $this->readUpload($value, $bytes);

        return $content === null ? null : (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
    }

    private function readUpload(mixed $value, int $bytes): ?string
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return null;
        }

        set_error_handler(static fn (): bool => true);

        try {
            $stream = $value->getStream();
            $content = $stream->read($bytes);
            $stream->close();

            return $content;
        } catch (\RuntimeException) {
            return null;
        } finally {
            restore_error_handler();
        }
    }

    /**
     * "dimensions:min_width=100,max_height=2000".
     *
     * @param list<string> $parameters
     */
    private function hasDimensions(mixed $value, array $parameters): bool
    {
        // The size of an image is in its header.
        $content = $this->readUpload($value, 1048576);
        $size = $content === null ? false : @getimagesizefromstring($content);

        if ($size === false) {
            return false;
        }

        foreach ($parameters as $parameter) {
            [$name, $limit] = array_pad(explode('=', $parameter, 2), 2, '');
            $actual = str_ends_with($name, 'height') ? $size[1] : $size[0];

            $holds = match (true) {
                $name === 'width', $name === 'height' => $actual === (int) $limit,
                str_starts_with($name, 'min_') => $actual >= (int) $limit,
                str_starts_with($name, 'max_') => $actual <= (int) $limit,
                default => throw new \InvalidArgumentException("Unknown dimension [{$name}]."),
            };

            if (!$holds) {
                return false;
            }
        }

        return true;
    }

    protected function matchesDateFormat(mixed $value, string $format): bool
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format($format) === $value->format($format);
        }

        if (!is_string($value) || str_contains($value, "\0")) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat($format, $value);

        return $date !== false && $date->format($format) === $value;
    }

    protected function normalizeRegex(string $pattern): string
    {
        if ($pattern === '') {
            return '/(?!) /';
        }

        if ($pattern[0] === '/' || $pattern[0] === '#') {
            return $pattern;
        }

        return '/' . str_replace('/', '\/', $pattern) . '/';
    }

    /**
     * @param list<string> $parameters
     */
    protected function digitsBetween(mixed $value, array $parameters): bool
    {
        if (!is_string($value) && !is_int($value)) {
            return false;
        }

        $length = strlen((string) $value);
        $min = (int) ($parameters[0] ?? 0);
        $max = (int) ($parameters[1] ?? PHP_INT_MAX);

        return ctype_digit((string) $value) && $length >= $min && $length <= $max;
    }

    /**
     * @param list<string> $parameters
     */
    protected function sizeAtLeast(mixed $value, array $parameters, string $field): bool
    {
        $min = (float) ($parameters[0] ?? 0);

        if (is_numeric($value) && $this->isNumericRuleField($field)) {
            return (float) $value >= $min;
        }

        return $this->measure($value) >= $min;
    }

    /**
     * @param list<string> $parameters
     */
    protected function sizeAtMost(mixed $value, array $parameters, string $field): bool
    {
        $max = (float) ($parameters[0] ?? 0);

        if (is_numeric($value) && $this->isNumericRuleField($field)) {
            return (float) $value <= $max;
        }

        return $this->measure($value) <= $max;
    }

    /**
     * @param list<string> $parameters
     */
    protected function sizeBetween(mixed $value, array $parameters, string $field): bool
    {
        return $this->sizeAtLeast($value, [$parameters[0] ?? '0'], $field)
            && $this->sizeAtMost($value, [$parameters[1] ?? '0'], $field);
    }

    /**
     * @param list<string> $parameters
     */
    protected function sizeEquals(mixed $value, array $parameters, string $field): bool
    {
        $size = (float) ($parameters[0] ?? 0);

        if (is_numeric($value) && $this->isNumericRuleField($field)) {
            return (float) $value === $size;
        }

        return $this->measure($value) === $size;
    }

    /**
     * Whether "min/max/between/size" should compare numeric value instead of length.
     */
    protected function isNumericRuleField(string $field): bool
    {
        $rules = $this->rules[$field] ?? [];

        foreach ($this->ruleNames($rules) as $ruleName) {
            if (in_array($ruleName, ['numeric', 'integer', 'int'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function measure(mixed $value): float
    {
        if ($value instanceof UploadedFileInterface) {
            return (float) ($value->getSize() ?? 0);
        }

        if (is_array($value)) {
            return (float) count($value);
        }

        if (is_string($value)) {
            return (float) mb_strlen($value);
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        return 0.0;
    }

    /**
     * @param list<string> $parameters
     */
    protected function in(mixed $value, array $parameters): bool
    {
        if (is_array($value)) {
            return false;
        }

        return in_array((string) $value, $parameters, true);
    }

    protected function compare(mixed $value, string $other, string $field, string $operator): bool
    {
        $otherValue = Arr::has($this->data, $other) ? Arr::get($this->data, $other) : $other;

        if (is_numeric($value) && is_numeric($otherValue)) {
            $a = (float) $value;
            $b = (float) $otherValue;
        } else {
            $a = $this->measure($value);
            $b = is_string($otherValue) && !is_numeric($otherValue) ? $this->measure($otherValue) : (float) $otherValue;
        }

        return match ($operator) {
            '>' => $a > $b,
            '>=' => $a >= $b,
            '<' => $a < $b,
            '<=' => $a <= $b,
            default => false,
        };
    }

    /**
     * @param list<string> $parameters [table, column?, ignoreId?, idColumn?]
     */
    protected function unique(string $field, mixed $value, array $parameters): bool
    {
        $connection = $this->connection();

        if ($connection === null) {
            throw new DatabaseException('Database connection is required for the [unique] rule.');
        }

        $table = $parameters[0] ?? '';
        $fieldSegments = explode('.', $field);
        $column = $parameters[1] ?? $fieldSegments[count($fieldSegments) - 1];
        $ignoreId = $parameters[2] ?? null;
        $idColumn = $parameters[3] ?? 'id';

        if (!is_scalar($value)) {
            return $value === null;
        }

        $query = $connection->table($table)->where($column, '=', $value);

        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where($idColumn, '!=', $ignoreId);
        }

        return $this->countMatches($query) === 0;
    }

    protected function countMatches(\Exora\Database\Query\Builder $query): int
    {
        try {
            return $query->count();
        } catch (\PDOException $e) {
            // 22P02 invalid text representation, 22003 number out of range.
            if (in_array((string) $e->getCode(), ['22P02', '22003'], true)) {
                return 0;
            }

            throw $e;
        }
    }

    /**
     * @param list<string> $parameters [table, column?]
     */
    protected function exists(mixed $value, array $parameters): bool
    {
        $connection = $this->connection();

        if ($connection === null) {
            throw new DatabaseException('Database connection is required for the [exists] rule.');
        }

        $table = $parameters[0] ?? '';
        $column = $parameters[1] ?? 'id';

        return is_scalar($value) && $this->countMatches($connection->table($table)->where($column, '=', $value)) > 0;
    }

    protected function distinct(string $field, mixed $value): bool
    {
        foreach (array_keys($this->rules) as $pattern) {
            if (!str_contains($pattern, '*')) {
                continue;
            }

            $regex = '/^' . str_replace(['\.', '\*'], ['\.', '([^.]+)'], preg_quote($pattern, '/')) . '$/';

            if (preg_match($regex, $field, $matches) !== 1) {
                continue;
            }

            $starIndex = strpos($pattern, '*');
            $prefix = rtrim(substr($pattern, 0, (int) $starIndex), '.');
            $values = Arr::get($this->data, $prefix);

            if (!is_array($values)) {
                return true;
            }

            $currentKey = (string) $matches[1];
            $seen = [];

            foreach ($values as $index => $item) {
                $key = is_array($item) ? (string) json_encode($item) : (string) $item;

                if ((string) $index === $currentKey) {
                    return !isset($seen[$key]);
                }

                $seen[$key] = true;
            }

            return true;
        }

        return true;
    }

    /**
     * The signed-in user's password. Fails for guests.
     */
    protected function currentPassword(mixed $value, ?string $guard): bool
    {
        $app = \Exora\Core\Application::getInstance();

        if ($app === null || !class_exists(\Exora\Auth\AuthManager::class) || !$app->has(\Exora\Auth\AuthManager::class)) {
            throw new \RuntimeException('The [current_password] rule needs AuthServiceProvider.');
        }

        $manager = $app->make(\Exora\Auth\AuthManager::class);
        $user = $manager instanceof \Exora\Auth\AuthManager ? $manager->guard($guard)->user() : null;

        return $user !== null && is_string($value) && \Exora\Auth\Hash::check($value, $user->getAuthPassword());
    }

    protected function isImage(mixed $value): bool
    {
        return $this->mimes($value, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp']);
    }

    /**
     * The extension must be allowed and the file content must match it.
     * The client's filename and media type alone prove nothing.
     *
     * @param list<string> $parameters
     */
    protected function mimes(mixed $value, array $parameters): bool
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return false;
        }

        $extension = strtolower((string) pathinfo((string) $value->getClientFilename(), PATHINFO_EXTENSION));
        $allowed = array_map(static fn (string $p): string => strtolower($p), $parameters);

        if (!in_array($extension, $allowed, true) || !isset(self::MIME_TYPES[$extension])) {
            return false;
        }

        // fopen() warns before UploadedFile throws; the failed rule is report enough.
        set_error_handler(static fn (): bool => true);

        try {
            $stream = $value->getStream();
            $head = $stream->read(65536);
            $stream->close();
        } catch (\RuntimeException) {
            return false;
        } finally {
            restore_error_handler();
        }

        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($head);

        return in_array($type, self::MIME_TYPES[$extension], true);
    }

    protected function connection(): ?Connection
    {
        if ($this->db !== null) {
            return $this->db->connection();
        }

        $app = \Exora\Core\Application::getInstance();

        if ($app !== null && $app->has(DatabaseManager::class)) {
            $manager = $app->make(DatabaseManager::class);

            if ($manager instanceof DatabaseManager) {
                return $manager->connection();
            }
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Messages
    // ---------------------------------------------------------------------

    /**
     * @param list<string> $parameters
     */
    public function makeMessage(string $rule, string $field, array $parameters): string
    {
        $attribute = $this->attributes[$field] ?? str_replace('_', ' ', $field);
        $key = $field . '.' . $rule;

        if (isset($this->messages[$key])) {
            $template = $this->messages[$key];
        } elseif (isset($this->messages[$rule])) {
            $template = $this->messages[$rule];
        } else {
            $template = $this->getDefaultMessage($rule);
        }

        $replace = [':attribute' => $attribute];

        if ($rule === 'required_if' || $rule === 'required_unless') {
            $replace[':other'] = $this->attributes[$parameters[0] ?? ''] ?? str_replace('_', ' ', $parameters[0] ?? '');
            $replace[':value'] = $parameters[1] ?? '';
            $replace[':values'] = implode(', ', array_slice($parameters, 1));
        } elseif ($rule === 'required_with' || $rule === 'required_without') {
            $replace[':values'] = implode(', ', array_map(fn (string $p): string => $this->attributes[$p] ?? $p, $parameters));
        } elseif (in_array($rule, ['min', 'max', 'between', 'size', 'gt', 'gte', 'lt', 'lte', 'digits', 'digits_between'], true)) {
            $replace[':min'] = $parameters[0] ?? '';
            $replace[':max'] = $parameters[1] ?? ($parameters[0] ?? '');
            $replace[':size'] = $parameters[0] ?? '';
            $replace[':value'] = $parameters[0] ?? '';
            $replace[':digits'] = $parameters[0] ?? '';
        } elseif ($rule === 'same' || $rule === 'different') {
            $replace[':other'] = $this->attributes[$parameters[0] ?? ''] ?? str_replace('_', ' ', $parameters[0] ?? '');
        } elseif (in_array($rule, ['in', 'not_in', 'mimes'], true)) {
            $replace[':values'] = implode(', ', $parameters);
        } elseif (in_array($rule, ['after', 'before', 'after_or_equal', 'before_or_equal', 'date_equals'], true)) {
            $other = $parameters[0] ?? '';
            $replace[':date'] = $this->attributes[$other] ?? str_replace('_', ' ', $other);
        } elseif (in_array($rule, ['starts_with', 'ends_with', 'mimetypes'], true)) {
            $replace[':values'] = implode(', ', $parameters);
        } elseif ($rule === 'decimal') {
            $replace[':decimal'] = implode('-', $parameters);
        } elseif ($rule === 'date_format') {
            $replace[':format'] = $parameters[0] ?? '';
        }

        return strtr($template, $replace);
    }

    protected function getDefaultMessage(string $rule): string
    {
        $messages = self::loadLanguage($this->locale);

        $message = $messages[$rule] ?? 'The :attribute field is invalid.';

        // A language the framework does not ship is translated by the
        // application's own lang file, keyed by the English message.
        if (!self::ships($this->locale) && function_exists('__')) {
            return __($message);
        }

        return $message;
    }

    /**
     * Whether the framework has its own messages for this language.
     */
    public static function ships(string $locale): bool
    {
        return preg_match('/^[A-Za-z_-]+$/', $locale) === 1 && is_file(__DIR__ . '/lang/' . $locale . '.php');
    }

    /**
     * @return array<string, string>
     */
    public static function loadLanguage(string $locale): array
    {
        $file = __DIR__ . '/lang/' . $locale . '.php';

        if (!is_file($file)) {
            $file = __DIR__ . '/lang/en.php';
        }

        /** @var array<string, string> $messages */
        $messages = require $file;

        return $messages;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return $this->data;
    }
}
