<?php

declare(strict_types=1);

namespace Exora\Console\Mcp;

/**
 * Takes secrets out of what is shown to an AI assistant. It errs on the side of
 * hiding too much. It cannot recognise every piece of personal data.
 */
class Redactor
{
    public const HIDDEN = '(hidden)';

    private const SECRET_KEY = '/pass|secret|key|token|credential|dsn|salt|auth|cookie|user(name)?$|private|webhook|header|sandi|(^|[_-])(pin|otp|api)($|[_-])/i';

    /** @var list<string> */
    private array $values = [];

    /**
     * @param array<string, mixed> $env the parsed .env
     */
    public function __construct(array $env = [])
    {
        foreach ($env as $name => $value) {
            // Short ones would blank out ordinary words.
            if (is_string($value) && strlen($value) >= 6 && preg_match(self::SECRET_KEY, (string) $name) === 1) {
                $this->values[] = $value;

                if (str_starts_with($value, 'base64:')) {
                    $this->values[] = substr($value, 7);
                }
            }
        }
    }

    /**
     * Only the values of .env: for source code, which must otherwise stay as it
     * is.
     */
    public function secrets(string $text): string
    {
        return str_replace($this->values, self::HIDDEN, $text);
    }

    public function text(string $text): string
    {
        $text = $this->secrets($text);

        return (string) preg_replace([
            // Addresses with a password in them, e-mail addresses, long tokens.
            '#(\w+://)[^/@\s:]+:[^/@\s]+@#',
            '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
            '/\b(?:[A-Fa-f0-9]{32,}|eyJ[\w-]+\.[\w-]+\.[\w-]+|(?:sk|pk|ghp|xox[bp])[-_][\w-]{16,})\b/',
            // Database errors repeat the value that broke a rule.
            '/(Duplicate entry )\'.*?\'( for key)/',
            '/(Key \([^)]*\)=)\([^)]*\)/',
            // "password=..." in a log line, long numbers (identity, card), phones.
            '/\b((?:password|passwd|pwd|pin|otp|sandi|secret|token|api_?key)["\']?\s*[=:]\s*)["\']?[^\s,;&"\']+["\']?/i',
            '/(?<!\d)\d{12,19}(?!\d)/',
            '/(?<![\d.])(?:\+62|62|0)8\d{7,11}(?!\d)/',
        ], ['$1' . self::HIDDEN . '@', self::HIDDEN, self::HIDDEN, "$1'" . self::HIDDEN . "'$2", '$1' . self::HIDDEN, '$1' . self::HIDDEN, self::HIDDEN, self::HIDDEN], $text);
    }

    /**
     * A config tree: whatever sits under a name that sounds secret is hidden.
     *
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    public function config(array $values, bool $top = true, bool $hideText = false): array
    {
        $safe = [];

        foreach ($values as $key => $value) {
            // The top level holds file names: "auth" is one, not a secret.
            $secret = !$top && is_string($key) && preg_match(self::SECRET_KEY, $key) === 1;

            if (is_array($value)) {
                // Outside services name their secrets as they like: hide all their text.
                $safe[$key] = $secret ? self::HIDDEN : $this->config($value, false, $hideText || ($top && $key === 'services'));
            } elseif ($value === null || is_bool($value) || $value === '') {
                $safe[$key] = $value;
            } elseif ($secret || $hideText) {
                $safe[$key] = self::HIDDEN;
            } else {
                $safe[$key] = is_string($value) ? $this->text($value) : (is_scalar($value) ? $value : get_debug_type($value));
            }
        }

        return $safe;
    }
}
