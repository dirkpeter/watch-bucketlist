<?php

declare(strict_types=1);

namespace Flimmer;

/**
 * Validates and cleans input fields. Each method returns the cleaned value
 * (or null for a missing optional field) and records a German message per
 * failing field; check() then throws one 422 error with all of them.
 *
 *   $v = new Validator($request->json());
 *   $date = $v->date('date', required: true);
 *   $weight = $v->decimal('weight', scale: 2, min: 0, max: 999.99);
 *   $v->check();
 *
 * Missing, null and empty-string values all count as "not given". Numbers use a
 * decimal point (the comma only exists in the UI); decimals come back as
 * normalised strings so they reach DECIMAL columns without float rounding.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /** @param array<string, mixed> $input */
    public function __construct(private readonly array $input)
    {
    }

    /** True if the field is present in the input (also when null), for partial updates. */
    public function has(string $field): bool
    {
        return array_key_exists($field, $this->input);
    }

    public function text(string $field, int $max = 255, bool $required = false, bool $multiline = false): ?string
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            return $this->fail($field, 'Bitte einen Text angeben.');
        }

        $value = trim(str_replace("\r\n", "\n", $value));
        if ($value === '') {
            return $required ? $this->fail($field, 'Pflichtfeld.') : null;
        }
        $forbidden = $multiline ? '/[\x00-\x08\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (preg_match($forbidden, $value)) {
            return $this->fail($field, $multiline ? 'Enthält ungültige Zeichen.' : 'Enthält ungültige Zeichen oder Zeilenumbrüche.');
        }
        if (mb_strlen($value) > $max) {
            return $this->fail($field, "Höchstens $max Zeichen.");
        }

        return $value;
    }

    /** Password: taken exactly as typed (no trimming), only checked for type and length. */
    public function password(string $field, int $max = 200, bool $required = true): ?string
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            return $this->fail($field, 'Bitte ein Passwort angeben.');
        }
        if (mb_strlen($value) > $max) {
            return $this->fail($field, "Höchstens $max Zeichen.");
        }

        return $value;
    }

    /** Calendar date as YYYY-MM-DD, optionally within [min, max] (also YYYY-MM-DD). */
    public function date(string $field, bool $required = false, ?string $min = null, ?string $max = null): ?string
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !self::isDate($value)) {
            return $this->fail($field, 'Kein gültiges Datum.');
        }
        if ($min !== null && $value < $min) {
            return $this->fail($field, 'Frühestens am ' . self::germanDate($min) . '.');
        }
        if ($max !== null && $value > $max) {
            return $this->fail($field, 'Spätestens am ' . self::germanDate($max) . '.');
        }

        return $value;
    }

    /** Decimal number with at most $scale decimal places, returned as a normalised string ("24.3"). */
    public function decimal(string $field, int $scale = 2, ?float $min = null, ?float $max = null, bool $required = false): ?string
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }

        $string = match (true) {
            is_int($value) => (string) $value,
            is_float($value) => is_finite($value) ? (string) $value : '',
            is_string($value) => trim($value),
            default => '',
        };
        if (is_string($value) && str_contains($string, ',')) {
            return $this->fail($field, 'Bitte einen Dezimalpunkt statt eines Kommas verwenden.');
        }
        if (!preg_match('/^-?(0|[1-9][0-9]*)(\.[0-9]+)?$/', $string, $m)) {
            return $this->fail($field, 'Bitte eine Zahl angeben.');
        }
        $decimals = isset($m[2]) ? strlen($m[2]) - 1 : 0;
        if ($decimals > $scale) {
            return $this->fail($field, $scale === 0 ? 'Bitte eine ganze Zahl angeben.' : "Höchstens $scale Nachkommastellen.");
        }

        $number = (float) $string;
        if ($error = self::rangeError($number, $min, $max)) {
            return $this->fail($field, $error);
        }

        // Normalise "-0" and trailing zeros: "24.30" → "24.3", "5.0" → "5".
        if (str_contains($string, '.')) {
            $string = rtrim(rtrim($string, '0'), '.');
        }

        return $string === '-0' ? '0' : $string;
    }

    /** Whole number; JSON integers and digit strings (query parameters) are accepted. */
    public function integer(string $field, ?int $min = null, ?int $max = null, bool $required = false): ?int
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if (is_string($value) && preg_match('/^-?(0|[1-9][0-9]{0,17})$/', trim($value))) {
            $value = (int) trim($value);
        }
        if (!is_int($value)) {
            return $this->fail($field, 'Bitte eine ganze Zahl angeben.');
        }
        if ($error = self::rangeError($value, $min, $max)) {
            return $this->fail($field, $error);
        }

        return $value;
    }

    /** Amount in whole cents (e.g. 8550 for 85,50 €). */
    public function cents(string $field, bool $required = false, int $max = 100_000_000): ?int
    {
        return $this->integer($field, 0, $max, $required);
    }

    /** Positive database id. */
    public function id(string $field, bool $required = false): ?int
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if ((is_int($value) && $value > 0) || (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/', $value))) {
            return (int) $value;
        }

        return $this->fail($field, 'Ungültige Auswahl.');
    }

    /** @param list<string> $allowed */
    public function enum(string $field, array $allowed, bool $required = false): ?string
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            return $this->fail($field, 'Ungültiger Wert.');
        }

        return $value;
    }

    public function boolean(string $field, bool $required = false): ?bool
    {
        $value = $this->raw($field, $required);
        if ($value === null) {
            return null;
        }
        if (!is_bool($value)) {
            return $this->fail($field, 'Bitte ja oder nein angeben.');
        }

        return $value;
    }

    /** Records an error for a rule the methods above do not cover. Keeps the first error per field. */
    public function fail(string $field, string $message): null
    {
        $this->errors[$field] ??= $message;

        return null;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** @throws ApiError 422 with all field errors */
    public function check(): void
    {
        if ($this->errors !== []) {
            throw ApiError::validation($this->errors);
        }
    }

    public static function isDate(string $value): bool
    {
        return preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function raw(string $field, bool $required): mixed
    {
        $value = $this->input[$field] ?? null;
        if ($value === null || $value === '') {
            if ($required) {
                $this->fail($field, 'Pflichtfeld.');
            }

            return null;
        }

        return $value;
    }

    private static function rangeError(int|float $number, int|float|null $min, int|float|null $max): ?string
    {
        if ($min !== null && $number < $min) {
            return (float) $min === 0.0 ? 'Darf nicht negativ sein.' : 'Mindestens ' . self::germanNumber($min) . '.';
        }
        if ($max !== null && $number > $max) {
            return 'Höchstens ' . self::germanNumber($max) . '.';
        }

        return null;
    }

    private static function germanNumber(int|float $number): string
    {
        return str_replace('.', ',', (string) $number);
    }

    private static function germanDate(string $date): string
    {
        [$y, $m, $d] = explode('-', $date);

        return "$d.$m.$y";
    }
}
