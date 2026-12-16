<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Standard base64 that decodes to exactly (or at most) a number of bytes:
 * keys, nonces, salts and small ciphertexts from the browser.
 */
class Base64Key implements ValidationRule
{
    public function __construct(private readonly int $bytes, private readonly bool $exact = true) {}

    public static function bytes(int $bytes): self
    {
        return new self($bytes);
    }

    public static function upTo(int $bytes): self
    {
        return new self($bytes, false);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $decoded = is_string($value) ? base64_decode($value, true) : false;

        if ($decoded === false || base64_encode($decoded) !== $value) {
            $fail('The :attribute must be base64.');

            return;
        }

        $length = strlen($decoded);

        if ($this->exact ? $length !== $this->bytes : ($length === 0 || $length > $this->bytes)) {
            $fail('The :attribute has the wrong length.');
        }
    }
}
