<?php
declare(strict_types=1);

/** Collects field errors and throws one 422 response. */
final class Validator
{
    private array $errors = [];

    public function str(array $in, string $key, int $min, int $max, bool $required = true): ?string
    {
        $v = $in[$key] ?? null;
        if ($v === null || $v === '') {
            if ($required) { $this->errors[$key] = "$key is required."; }
            return null;
        }
        if (!is_string($v)) { $this->errors[$key] = "$key must be text."; return null; }
        $v = trim($v);
        $len = mb_strlen($v);
        if ($len < $min || $len > $max) {
            $this->errors[$key] = "$key must be between $min and $max characters.";
            return null;
        }
        return $v;
    }

    public function sku(array $in): ?string
    {
        $v = $this->str($in, 'sku', 2, 40);
        if ($v !== null && !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $v)) {
            $this->errors['sku'] = 'sku may only contain letters, digits, dot, dash and underscore.';
            return null;
        }
        return $v === null ? null : strtoupper($v);
    }

    public function int(array $in, string $key, int $min, int $max = 1_000_000): ?int
    {
        $v = $in[$key] ?? null;
        if ($v === null || $v === '') { $this->errors[$key] = "$key is required."; return null; }
        if (is_string($v) && preg_match('/^-?\d+$/', $v)) { $v = (int)$v; }
        if (!is_int($v)) { $this->errors[$key] = "$key must be a whole number."; return null; }
        if ($v < $min || $v > $max) { $this->errors[$key] = "$key must be between $min and $max."; return null; }
        return $v;
    }

    public function money(array $in, string $key): ?string
    {
        $v = $in[$key] ?? null;
        if ($v === null || $v === '') { $this->errors[$key] = "$key is required."; return null; }
        if (!is_int($v) && !is_float($v) && !(is_string($v) && is_numeric($v))) {
            $this->errors[$key] = "$key must be a number."; return null;
        }
        $n = (float)$v;
        if ($n < 0 || $n > 9_999_999.99) { $this->errors[$key] = "$key must be between 0 and 9999999.99."; return null; }
        return number_format($n, 2, '.', '');
    }

    public function enum(array $in, string $key, array $allowed): ?string
    {
        $v = $in[$key] ?? null;
        if (!is_string($v) || !in_array(strtoupper($v), $allowed, true)) {
            $this->errors[$key] = "$key must be one of: " . implode(', ', $allowed) . '.';
            return null;
        }
        return strtoupper($v);
    }

    public function fail(string $key, string $msg): void { $this->errors[$key] = $msg; }

    public function check(): void
    {
        if ($this->errors) {
            throw new ApiException(422, 'VALIDATION_ERROR', 'Some fields are invalid.', $this->errors);
        }
    }
}
