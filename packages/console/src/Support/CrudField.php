<?php

declare(strict_types=1);

namespace Exora\Console\Support;

/**
 * One "name:type" of make:crud ("?" after the type: may be empty), and the code
 * each layer needs for it. Every type comes with validation.
 */
class CrudField
{
    public const TYPES = ['string', 'text', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'email'];

    private const RESERVED = ['id', 'created_at', 'updated_at', 'deleted_at'];

    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $nullable,
    ) {
    }

    public static function parse(string $definition): self
    {
        [$name, $type] = array_pad(explode(':', $definition, 2), 2, 'string');
        $nullable = str_ends_with($type, '?');
        $type = rtrim($type, '?');

        if (preg_match('/^[a-z][a-z0-9_]{0,59}$/', $name) !== 1 || in_array($name, self::RESERVED, true)) {
            throw new \InvalidArgumentException("Field name [{$name}] is not usable. Use small letters, numbers, and \"_\"; id and the timestamps are added by themselves.");
        }

        if (!in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Field type [{$type}] is not known. Use one of: " . implode(', ', self::TYPES) . '.');
        }

        // A checkbox is always yes or no.
        return new self($name, $type, $nullable && $type !== 'boolean');
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->name));
    }

    public function column(): string
    {
        $column = match ($this->type) {
            'text' => "text('{$this->name}')",
            'integer' => "integer('{$this->name}')",
            'decimal' => "decimal('{$this->name}', 12, 2)",
            'boolean' => "boolean('{$this->name}')->default(false)",
            'date' => "date('{$this->name}')",
            'datetime' => "datetime('{$this->name}')",
            default => "string('{$this->name}')",
        };

        return "\$table->{$column}" . ($this->nullable ? '->nullable()' : '') . ';';
    }

    public function rules(): string
    {
        $type = match ($this->type) {
            'text' => 'string|max:65535',
            'integer' => 'integer|between:-2147483648,2147483647',
            'decimal' => 'numeric|between:-9999999999.99,9999999999.99',
            'boolean' => 'boolean',
            'date' => 'date_format:Y-m-d',
            'datetime' => 'date',
            'email' => 'email|max:255',
            default => 'string|max:255',
        };

        return ($this->nullable ? 'nullable|' : 'required|') . $type;
    }

    public function cast(): ?string
    {
        return match ($this->type) {
            'integer' => 'integer',
            'boolean' => 'boolean',
            default => null,
        };
    }

    /**
     * The line of the controller that turns valid input into the stored value.
     */
    public function value(): string
    {
        $input = "\$data['{$this->name}']";
        $value = match ($this->type) {
            'integer' => "(int) {$input}",
            'boolean' => "(bool) {$input}",
            'datetime' => "date('Y-m-d H:i:s', (int) strtotime((string) {$input}))",
            default => $input,
        };

        if ($this->nullable) {
            $value = "(\$data['{$this->name}'] ?? '') === '' ? null : " . $value;
        }

        return "'{$this->name}' => {$value},";
    }

    /**
     * A valid value for the generated test.
     */
    public function sample(int $variant): string
    {
        return match ($this->type) {
            'integer' => (string) (10 + $variant),
            'decimal' => (10 + $variant) . '.50',
            'boolean' => $variant === 1 ? '1' : '0',
            'date' => "2026-01-0{$variant}",
            'datetime' => "2026-01-0{$variant}T08:30",
            'email' => "sample{$variant}@example.test",
            default => "Sample {$variant}",
        };
    }

    /**
     * The form control, as a piece of a view.
     */
    public function control(string $variable): string
    {
        $label = "__('" . $this->label() . "')";
        $current = "\${$variable}->{$this->name}";
        $required = $this->nullable ? '' : ' required';

        if ($this->type === 'boolean') {
            return <<<EXO
<input type="hidden" name="{$this->name}" value="0">
<label class="check">
    <input type="checkbox" name="{$this->name}" value="1" @if(old('{$this->name}', {$current} ? '1' : '0') == '1') checked @endif>
    <span>{{ {$label} }}</span>
</label>
EXO;
        }

        if ($this->type === 'text') {
            return <<<EXO
<div class="field @if(\$errors->has('{$this->name}')) field--invalid @endif">
    <label for="{$this->name}">{{ {$label} }}</label>
    <div class="field__control">
        <textarea id="{$this->name}" name="{$this->name}" rows="5"{$required}>{{ old('{$this->name}', {$current}) }}</textarea>
    </div>
    @error('{$this->name}')
        <p class="field__error">{{ \$message }}</p>
    @enderror
</div>
EXO;
        }

        $input = match ($this->type) {
            'integer', 'decimal' => 'number',
            'date' => 'date',
            'datetime' => 'datetime-local',
            'email' => 'email',
            default => 'text',
        };
        $value = $this->type === 'datetime' ? "str_replace(' ', 'T', substr((string) {$current}, 0, 16))" : "(string) {$current}";
        $step = $this->type === 'decimal' ? ' step="0.01"' : '';

        return <<<EXO
<div class="field @if(\$errors->has('{$this->name}')) field--invalid @endif">
    <label for="{$this->name}">{{ {$label} }}</label>
    <div class="field__control">
        <input id="{$this->name}" name="{$this->name}" type="{$input}"{$step} value="{{ old('{$this->name}', {$value}) }}"{$required}>
    </div>
    @error('{$this->name}')
        <p class="field__error">{{ \$message }}</p>
    @enderror
</div>
EXO;
    }

    /**
     * The table cell, as a piece of a view.
     */
    public function cell(string $variable): string
    {
        $value = "\${$variable}->{$this->name}";

        return match ($this->type) {
            'boolean' => "{{ {$value} ? __('Yes') : __('No') }}",
            'text' => "{{ mb_strimwidth((string) {$value}, 0, 60, '…') }}",
            default => "{{ {$value} }}",
        };
    }
}
