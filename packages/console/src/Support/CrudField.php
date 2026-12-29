<?php

declare(strict_types=1);

namespace Exora\Console\Support;

/**
 * One "name:type" of make:crud ("?" after the type: may be empty), and the code
 * each layer needs for it. Every type comes with validation.
 */
class CrudField
{
    public const TYPES = ['string', 'text', 'integer', 'decimal', 'boolean', 'date', 'datetime', 'email', 'url', 'phone', 'money', 'image', 'file'];

    private const RESERVED = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /**
     * @param list<string> $options of "choice"
     * @param string       $related model of "belongs"
     */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $nullable,
        public readonly array $options = [],
        public readonly string $related = '',
    ) {
    }

    public static function parse(string $definition): self
    {
        [$name, $type] = array_pad(explode(':', $definition, 2), 2, 'string');
        $nullable = str_ends_with($type, '?');
        $type = rtrim($type, '?');
        [$type, $extra] = array_pad(explode(':', $type, 2), 2, '');
        $options = [];
        $related = '';

        // "author:belongs" or "owner:belongs:User" is the column author_id.
        if ($type === 'belongs') {
            $name = (string) preg_replace('/_id$/', '', $name);
            $related = $extra !== '' ? $extra : str_replace('_', '', ucwords($name, '_'));
            $name .= '_id';

            if (preg_match('/^[A-Z][A-Za-z0-9]{0,50}$/', $related) !== 1) {
                throw new \InvalidArgumentException("[{$related}] is not a model name.");
            }
        } elseif ($type === 'choice') {
            $options = array_values(array_filter(array_map('trim', explode(',', $extra)), static fn (string $option): bool => $option !== ''));

            if ($options === [] || array_filter($options, static fn (string $option): bool => preg_match('/^[A-Za-z0-9_-]{1,50}$/', $option) !== 1) !== []) {
                throw new \InvalidArgumentException("Field [{$name}]: list the choices as choice:draft,paid (letters, numbers, \"_\" and \"-\").");
            }
        } elseif ($type === 'money' && $extra !== '') {
            // "price:money:USD": a currency of its own, else the application's.
            if (preg_match('/^[A-Za-z]{3}$/', $extra) !== 1) {
                throw new \InvalidArgumentException("Field [{$name}]: name the currency by its three letters, as in money:USD.");
            }

            $options = [strtoupper($extra)];
        } elseif ($extra !== '') {
            $type .= ':' . $extra;
        }

        if (preg_match('/^[a-z][a-z0-9_]{0,59}$/', $name) !== 1 || in_array($name, self::RESERVED, true)) {
            throw new \InvalidArgumentException("Field name [{$name}] is not usable. Use small letters, numbers, and \"_\"; id and the timestamps are added by themselves.");
        }

        if (!in_array($type, [...self::TYPES, 'choice', 'belongs'], true)) {
            throw new \InvalidArgumentException("Field type [{$type}] is not known. Use one of: " . implode(', ', self::TYPES) . ', choice:a,b, belongs.');
        }

        // A checkbox is always yes or no.
        return new self($name, $type, $nullable && $type !== 'boolean', $options, $related);
    }

    public function isUpload(): bool
    {
        return $this->type === 'image' || $this->type === 'file';
    }

    /**
     * The rules as PHP code: a required upload is only asked for on a new
     * record, the old one stays otherwise.
     */
    public function rulesCode(): string
    {
        if (!$this->isUpload()) {
            return "'{$this->rules()}'";
        }

        // Sizes of files are counted in bytes.
        $rest = ($this->type === 'image' ? 'image' : 'file|mimes:' . implode(',', \Exora\Http\Uploads::FILE_TYPES)) . '|max:8388608';

        return $this->nullable
            ? "'nullable|{$rest}'"
            : "(\$this->route('id') === null ? 'required' : 'nullable') . '|{$rest}'";
    }

    public function label(): string
    {
        $name = $this->type === 'belongs' ? substr($this->name, 0, -3) : $this->name;

        return ucfirst(str_replace('_', ' ', $name));
    }

    /**
     * The method of the model for a "belongs" field.
     */
    public function relation(): string
    {
        return lcfirst(str_replace('_', '', ucwords(substr($this->name, 0, -3), '_')));
    }

    /**
     * The class of the related model; accounts use the framework's User unless
     * the project has its own.
     */
    public function relatedClass(): string
    {
        $own = 'App\\Models\\' . $this->related;

        return '\\' . ($this->related === 'User' && !class_exists($own) ? 'Exora\\Auth\\User' : $own);
    }

    /**
     * The table a "belongs" field points to.
     */
    public function relatedTable(): string
    {
        return \Exora\Core\Support\Str::plural(\Exora\Core\Support\Str::snake($this->related));
    }

    public function column(): string
    {
        if ($this->type === 'belongs') {
            return "\$table->foreignId('{$this->name}')" . ($this->nullable ? '->nullable()' : '')
                . "->constrained('{$this->relatedTable()}')" . ($this->nullable ? '->nullOnDelete()' : '') . ';';
        }

        $column = match ($this->type) {
            'text' => "text('{$this->name}')",
            'integer' => "integer('{$this->name}')",
            'decimal' => "decimal('{$this->name}', 12, 2)",
            // Four places: some currencies have three, and prices can be large.
            'money' => "decimal('{$this->name}', 19, 4)",
            'image', 'file' => "string('{$this->name}')",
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
            'money' => 'numeric|between:-999999999999,999999999999',
            'date' => 'date_format:Y-m-d',
            'datetime' => 'date',
            'email' => 'email|max:255',
            'url' => 'url|max:255',
            'phone' => 'string|max:30|regex:/^[0-9+() .-]{5,30}$/',
            'choice' => 'string|in:' . implode(',', $this->options),
            'belongs' => 'integer|exists:' . $this->relatedTable() . ',id',
            default => 'string|max:255',
        };

        return ($this->nullable ? 'nullable|' : 'required|') . $type;
    }

    public function cast(): ?string
    {
        return match ($this->type) {
            'integer', 'belongs' => 'integer',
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
            'integer', 'belongs' => "(int) {$input}",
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
            'money' => (string) (1000 * (10 + $variant)),
            'boolean' => $variant === 1 ? '1' : '0',
            'date' => "2026-01-0{$variant}",
            'datetime' => "2026-01-0{$variant}T08:30",
            'email' => "sample{$variant}@example.test",
            'url' => "https://example.test/{$variant}",
            'phone' => "0812000000{$variant}",
            'choice' => $this->options[($variant - 1) % count($this->options)],
            // The test makes two related records first.
            'belongs' => (string) $variant,
            default => "Sample {$variant}",
        };
    }

    /**
     * The form control, as a piece of a view.
     */
    public function control(string $variable, string $uri = ''): string
    {
        $label = "__('" . $this->label() . "')";
        $current = "\${$variable}->{$this->name}";
        $required = $this->nullable ? '' : ' required';

        if ($this->isUpload()) {
            $accept = $this->type === 'image' ? 'image/*' : '.' . implode(',.', \Exora\Http\Uploads::FILE_TYPES);
            $resize = $this->type === 'image' ? ' data-resize="1600"' : '';
            $required = $this->nullable ? '' : " @if(!\${$variable}->exists()) required @endif";
            $remove = !$this->nullable ? '' : <<<EXO

        <label class="check">
            <input type="checkbox" name="remove_{$this->name}" value="1">
            <span>{{ __('Remove') }}</span>
        </label>
EXO;

            return <<<EXO
<div class="field @if(\$errors->has('{$this->name}')) field--invalid @endif">
    <label for="{$this->name}">{{ {$label} }}</label>
    <div class="field__control">
        <input id="{$this->name}" name="{$this->name}" type="file" accept="{$accept}"{$resize}{$required}>
    </div>
    @if({$current})
        <p class="field__hint"><a href="/{$uri}/{{ \${$variable}->id }}/file/{$this->name}">{{ __('Current file') }}</a></p>{$remove}
    @endif
    @error('{$this->name}')
        <p class="field__error">{{ \$message }}</p>
    @enderror
</div>
EXO;
        }

        if ($this->type === 'boolean') {
            return <<<EXO
<input type="hidden" name="{$this->name}" value="0">
<label class="check">
    <input type="checkbox" name="{$this->name}" value="1" @if(old('{$this->name}', {$current} ? '1' : '0') == '1') checked @endif>
    <span>{{ {$label} }}</span>
</label>
EXO;
        }

        if ($this->type === 'choice' || $this->type === 'belongs') {
            if ($this->type === 'choice') {
                $choices = implode("\n", array_map(fn (string $option): string => "            <option value=\"{$option}\" @selected((string) old('{$this->name}', {$current}) === '{$option}')>{{ __('" . self::optionLabel($option) . "') }}</option>", $this->options));
            } else {
                $class = $this->relatedClass();
                $choices = <<<EXO
            @foreach(\\Exora\\Database\\Orm\\Choices::for({$class}::class, selected: old('{$this->name}', {$current})) as \$option)
                <option value="{{ \$option['value'] }}" @selected((string) old('{$this->name}', {$current}) === \$option['value'])>{{ \$option['label'] }}</option>
            @endforeach
EXO;
            }

            // A long list gets a box that searches the table (public/js/app.js).
            $search = $this->type === 'belongs'
                ? ' data-search="{{ __(\'Search\') }}" data-source="/' . $uri . '/options/' . $this->name . '"'
                : '';

            return <<<EXO
<div class="field @if(\$errors->has('{$this->name}')) field--invalid @endif">
    <label for="{$this->name}">{{ {$label} }}</label>
    <div class="field__control">
        <select id="{$this->name}" name="{$this->name}"{$search}{$required}>
            <option value="">—</option>
{$choices}
        </select>
    </div>
    @error('{$this->name}')
        <p class="field__error">{{ \$message }}</p>
    @enderror
</div>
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

        if ($this->type === 'money') {
            $code = $this->currencyArgument();
            $label .= " . ' (' . \\Exora\\Core\\Support\\Currency::symbol({$code}) . ')'";
        }

        $input = match ($this->type) {
            'integer', 'decimal', 'money' => 'number',
            'date' => 'date',
            'datetime' => 'datetime-local',
            'email' => 'email',
            'url' => 'url',
            'phone' => 'tel',
            default => 'text',
        };
        $value = $this->type === 'datetime' ? "str_replace(' ', 'T', substr((string) {$current}, 0, 16))" : "(string) {$current}";
        $step = $this->type === 'decimal' ? ' step="0.01"' : '';

        if ($this->type === 'money') {
            $code = $this->currencyArgument();
            $value = "\\Exora\\Core\\Support\\Currency::plain({$current}" . ($code === '' ? '' : ", {$code}") . ')';
            $step = ' step="any"';
        }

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
     * The currency of a "money" field as PHP code; empty for the application's.
     */
    private function currencyArgument(): string
    {
        return $this->type === 'money' && $this->options !== [] ? "'{$this->options[0]}'" : '';
    }

    /**
     * The value of this field in an exported sheet, as PHP code.
     */
    public function export(string $variable): string
    {
        $value = "\${$variable}->{$this->name}";

        return match ($this->type) {
            'belongs' => "\${$variable}->{$this->relation()}?->name ?? \${$variable}->{$this->relation()}?->title ?? {$value}",
            'choice' => "{$value} === null ? '' : __(ucfirst(str_replace(['_', '-'], ' ', (string) {$value})))",
            'boolean' => "{$value} ? __('Yes') : __('No')",
            'integer', 'decimal', 'money' => "{$value} === null ? '' : {$value} + 0",
            default => "(string) {$value}",
        };
    }

    public static function optionLabel(string $option): string
    {
        return ucfirst(str_replace(['_', '-'], ' ', $option));
    }

    /**
     * The table cell, as a piece of a view.
     */
    public function cell(string $variable, string $uri = '', bool $full = false): string
    {
        $value = "\${$variable}->{$this->name}";

        if ($this->isUpload()) {
            $address = "/{$uri}/{{ \${$variable}->id }}/file/{$this->name}";
            $inside = $this->type === 'image'
                ? "<img class=\"thumb" . ($full ? ' thumb--large' : '') . "\" src=\"{$address}\" alt=\"{{ __('" . $this->label() . "') }}\" loading=\"lazy\">"
                : "{{ __('Download') }}";

            return "@if({$value})<a href=\"{$address}\">{$inside}</a>@endif";
        }

        if ($full && $this->type === 'text') {
            return "{{ {$value} }}";
        }

        if ($this->type === 'belongs') {
            $related = "\${$variable}->{$this->relation()}";

            return "{{ {$related}?->name ?? {$related}?->title ?? {$value} }}";
        }

        return match ($this->type) {
            'choice' => "{{ {$value} === null ? '' : __(ucfirst(str_replace(['_', '-'], ' ', (string) {$value}))) }}",
            'boolean' => "{{ {$value} ? __('Yes') : __('No') }}",
            'text' => "{{ mb_strimwidth((string) {$value}, 0, 60, '…') }}",
            // Small whole numbers stay as they are: a year is not "2.026".
            'integer' => "{{ abs((int) {$value}) < 10000 ? {$value} : \\Exora\\Core\\Support\\Format::number({$value}) }}",
            'money' => "{{ \\Exora\\Core\\Support\\Format::money({$value}" . ($this->currencyArgument() === '' ? '' : ', ' . $this->currencyArgument()) . ") }}",
            'decimal' => "{{ \\Exora\\Core\\Support\\Format::number({$value}) }}",
            'date' => "{{ \\Exora\\Core\\Support\\Format::date({$value}) }}",
            'datetime' => "{{ \\Exora\\Core\\Support\\Format::date({$value}, true) }}",
            default => "{{ {$value} }}",
        };
    }
}
