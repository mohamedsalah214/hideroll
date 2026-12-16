<?php

namespace Tests\Support;

/**
 * Does in PHP what resources/js/crypto.js does in the browser, so feature
 * tests can sign up, sign in and encrypt like the real client. Uses the
 * same libsodium primitives through ext-sodium, with a cheap KDF cost.
 */
class Client
{
    public const OPS = 1;

    public const MEM = 8 * 1024 * 1024;

    public string $masterKey;

    public string $recoveryKey;

    public string $kek;

    public array $attributes = [];

    public function __construct(public string $email = 'owner@hideroll.test', public string $password = 'correct horse battery staple') {}

    public static function b64(string $bytes): string
    {
        return base64_encode($bytes);
    }

    public static function kek(string $password, string $salt, int $ops = self::OPS, int $mem = self::MEM): string
    {
        return sodium_crypto_pwhash(32, $password, $salt, $ops, $mem, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
    }

    public static function loginKey(string $kek): string
    {
        return self::b64(sodium_crypto_kdf_derive_from_key(32, 1, 'vlt-auth', $kek));
    }

    public static function recoveryAuth(string $recoveryKey): string
    {
        return self::b64(sodium_crypto_kdf_derive_from_key(32, 2, 'vlt-rcvr', $recoveryKey));
    }

    /** @return array{0: string, 1: string} ciphertext and nonce, base64 */
    public static function seal(string $bytes, string $key): array
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return [self::b64(sodium_crypto_secretbox($bytes, $nonce, $key)), self::b64($nonce)];
    }

    public static function open(string $ciphertext, string $nonce, string $key): string|false
    {
        return sodium_crypto_secretbox_open(base64_decode($ciphertext), base64_decode($nonce), $key);
    }

    /** One-chunk secretstream, like encryptBytes() for small payloads. @return array{0: string, 1: string} data and header */
    public static function encrypt(string $bytes, string $key): array
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $data = sodium_crypto_secretstream_xchacha20poly1305_push($state, $bytes, '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);

        return [$data, self::b64($header)];
    }

    public static function decrypt(string $data, string $header, string $key): string|false
    {
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(base64_decode($header), $key);
        $result = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $data);

        return $result === false ? false : $result[0];
    }

    /** The sign-up request body. */
    public function signup(string $name = 'Mohamed'): array
    {
        $this->masterKey = random_bytes(32);
        $this->recoveryKey = random_bytes(32);
        $salt = random_bytes(16);
        $this->kek = self::kek($this->password, $salt);
        $keyPair = sodium_crypto_box_keypair();

        [$master, $masterNonce] = self::seal($this->masterKey, $this->kek);
        [$secret, $secretNonce] = self::seal(sodium_crypto_box_secretkey($keyPair), $this->masterKey);
        [$withRecovery, $withRecoveryNonce] = self::seal($this->masterKey, $this->recoveryKey);
        [$recoveryWithMaster, $recoveryWithMasterNonce] = self::seal($this->recoveryKey, $this->masterKey);

        $this->attributes = [
            'kek_salt' => self::b64($salt),
            'ops_limit' => self::OPS,
            'mem_limit' => self::MEM,
            'encrypted_master_key' => $master,
            'master_key_nonce' => $masterNonce,
            'public_key' => self::b64(sodium_crypto_box_publickey($keyPair)),
            'encrypted_secret_key' => $secret,
            'secret_key_nonce' => $secretNonce,
            'master_key_with_recovery' => $withRecovery,
            'master_key_with_recovery_nonce' => $withRecoveryNonce,
            'recovery_key_with_master' => $recoveryWithMaster,
            'recovery_key_with_master_nonce' => $recoveryWithMasterNonce,
        ];

        return [
            'name' => $name,
            'email' => $this->email,
            'login_key' => self::loginKey($this->kek),
            'recovery_auth' => self::recoveryAuth($this->recoveryKey),
            'uploads_collection' => $this->newCollection('Uploads'),
        ] + $this->attributes;
    }

    /** An album: a random key wrapped with the master key, and its name. */
    public function newCollection(string $name, ?string &$key = null): array
    {
        $key = random_bytes(32);
        [$encryptedKey, $keyNonce] = self::seal($key, $this->masterKey);
        [$encryptedName, $nameNonce] = self::seal($name, $key);

        return ['encrypted_key' => $encryptedKey, 'key_nonce' => $keyNonce, 'encrypted_name' => $encryptedName, 'name_nonce' => $nameNonce];
    }

    public function collectionKey(array $collection): string|false
    {
        return self::open($collection['encrypted_key'], $collection['key_nonce'], $this->masterKey);
    }

    /** Sign-in body for a password, given the salt and cost the server returned. */
    public function login(array $params, ?string $password = null): array
    {
        $kek = self::kek($password ?? $this->password, base64_decode($params['kek_salt']), $params['ops_limit'], $params['mem_limit']);

        return ['email' => $this->email, 'login_key' => self::loginKey($kek)];
    }

    /** New password fields (for a change or a recovery), wrapping the same master key. */
    public function rewrap(string $newPassword): array
    {
        $salt = random_bytes(16);
        $kek = self::kek($newPassword, $salt);
        [$master, $nonce] = self::seal($this->masterKey, $kek);
        $this->password = $newPassword;

        return [
            'kek_salt' => self::b64($salt),
            'ops_limit' => self::OPS,
            'mem_limit' => self::MEM,
            'encrypted_master_key' => $master,
            'master_key_nonce' => $nonce,
            'login_key' => self::loginKey($kek),
        ];
    }
}
