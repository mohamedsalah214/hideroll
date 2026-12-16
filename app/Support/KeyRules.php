<?php

namespace App\Support;

/**
 * Validation for the key material the browser sends. Sizes follow libsodium:
 * a wrapped 32-byte key is 48 bytes (16-byte tag), nonces are 24 bytes.
 */
class KeyRules
{
    /** What a password sets: the salt, the KDF cost and the master key wrapped by the KEK. */
    public static function password(): array
    {
        return [
            'kek_salt' => ['required', Base64Key::bytes(16)],
            'ops_limit' => ['required', 'integer', 'between:1,10'],
            'mem_limit' => ['required', 'integer', 'between:8388608,1073741824'],
            'encrypted_master_key' => ['required', Base64Key::bytes(48)],
            'master_key_nonce' => ['required', Base64Key::bytes(24)],
        ];
    }

    /** Everything a new account sends. */
    public static function account(): array
    {
        return self::password() + [
            'public_key' => ['required', Base64Key::bytes(32)],
            'encrypted_secret_key' => ['required', Base64Key::bytes(48)],
            'secret_key_nonce' => ['required', Base64Key::bytes(24)],
            'master_key_with_recovery' => ['required', Base64Key::bytes(48)],
            'master_key_with_recovery_nonce' => ['required', Base64Key::bytes(24)],
            'recovery_key_with_master' => ['required', Base64Key::bytes(48)],
            'recovery_key_with_master_nonce' => ['required', Base64Key::bytes(24)],
        ];
    }

    /** A login key or a recovery proof: 32 random bytes from a KDF. */
    public static function secret(): array
    {
        return ['required', Base64Key::bytes(32)];
    }
}
