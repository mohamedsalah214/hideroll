/**
 * End-to-end encryption, done in the browser with libsodium.
 *
 *   password ──Argon2id──▶ key-encryption key (KEK)
 *   KEK ──KDF──▶ login key        (the only thing the server ever checks)
 *   KEK ──secretbox──▶ master key (random, never leaves the device unencrypted)
 *   master key ──▶ album keys ──▶ file keys ──▶ photos, thumbnails, metadata
 *
 * A 24-word recovery phrase encrypts a second copy of the master key, so a
 * forgotten password does not lose the photos. The server stores only
 * ciphertext, nonces, salts and a hash of the login key.
 */
import _sodium from 'libsodium-wrappers-sumo';
import { entropyToMnemonic, mnemonicToEntropy, validateMnemonic } from '@scure/bip39';
import { wordlist } from '@scure/bip39/wordlists/english';

let sodium = null;

export async function ready() {
    if (!sodium) {
        await _sodium.ready;
        sodium = _sodium;
    }

    return sodium;
}

function s() {
    if (!sodium) throw new Error('Call ready() first');
    return sodium;
}

/* ── Encoding ─────────────────────────────────────────────────────────── */

export const toB64 = (bytes) => s().to_base64(bytes, s().base64_variants.ORIGINAL);
export const fromB64 = (text) => s().from_base64(text, s().base64_variants.ORIGINAL);
export const toUrlB64 = (bytes) => s().to_base64(bytes, s().base64_variants.URLSAFE_NO_PADDING);
export const fromUrlB64 = (text) => s().from_base64(text, s().base64_variants.URLSAFE_NO_PADDING);
export const utf8 = (text) => new TextEncoder().encode(text);
export const fromUtf8 = (bytes) => new TextDecoder().decode(bytes);

/* ── Keys ─────────────────────────────────────────────────────────────── */

export const KEY_BYTES = 32;

/** Argon2id cost: fast enough for a phone browser, slow enough to hurt guessing. */
export const DEFAULT_KDF = { ops: 3, mem: 64 * 1024 * 1024 };

export function randomKey() {
    return s().randombytes_buf(KEY_BYTES);
}

export function randomSalt() {
    return s().randombytes_buf(s().crypto_pwhash_SALTBYTES);
}

export function deriveKek(password, salt, ops = DEFAULT_KDF.ops, mem = DEFAULT_KDF.mem) {
    return s().crypto_pwhash(
        KEY_BYTES,
        utf8(password.normalize('NFKC')),
        typeof salt === 'string' ? fromB64(salt) : salt,
        ops,
        mem,
        s().crypto_pwhash_ALG_ARGON2ID13,
    );
}

/** A separate key derived from `key`, e.g. the login key from the KEK. */
export function deriveSubkey(key, id, context) {
    return s().crypto_kdf_derive_from_key(KEY_BYTES, id, context, key);
}

export const loginKeyFrom = (kek) => deriveSubkey(kek, 1, 'vlt-auth');
export const recoveryAuthFrom = (recoveryKey) => deriveSubkey(recoveryKey, 2, 'vlt-rcvr');

/* ── Small payloads: keys and names (XSalsa20-Poly1305) ───────────────── */

export function seal(bytes, key) {
    const nonce = s().randombytes_buf(s().crypto_secretbox_NONCEBYTES);

    return { ciphertext: toB64(s().crypto_secretbox_easy(bytes, nonce, key)), nonce: toB64(nonce) };
}

export function open(ciphertext, nonce, key) {
    return s().crypto_secretbox_open_easy(fromB64(ciphertext), fromB64(nonce), key);
}

export const sealText = (text, key) => seal(utf8(text), key);
export const openText = (ciphertext, nonce, key) => fromUtf8(open(ciphertext, nonce, key));

/* ── Large payloads: photos and videos (XChaCha20-Poly1305 stream) ────── */

export const CHUNK_SIZE = 4 * 1024 * 1024;

export function encryptedSize(plainSize, chunkSize = CHUNK_SIZE) {
    const chunks = Math.max(1, Math.ceil(plainSize / chunkSize));

    return plainSize + chunks * s().crypto_secretstream_xchacha20poly1305_ABYTES;
}

export function encryptBytes(bytes, key, chunkSize = CHUNK_SIZE) {
    const { state, header } = s().crypto_secretstream_xchacha20poly1305_init_push(key);
    const tagFinal = s().crypto_secretstream_xchacha20poly1305_TAG_FINAL;
    const tagMessage = s().crypto_secretstream_xchacha20poly1305_TAG_MESSAGE;
    const out = new Uint8Array(encryptedSize(bytes.length, chunkSize));

    let offset = 0;
    let written = 0;

    do {
        const end = Math.min(offset + chunkSize, bytes.length);
        const last = end >= bytes.length;
        const chunk = s().crypto_secretstream_xchacha20poly1305_push(state, bytes.subarray(offset, end), null, last ? tagFinal : tagMessage);

        out.set(chunk, written);
        written += chunk.length;
        offset = end;
    } while (offset < bytes.length);

    return { header: toB64(header), data: out.subarray(0, written) };
}

export function decryptBytes(data, header, key, chunkSize = CHUNK_SIZE) {
    const abytes = s().crypto_secretstream_xchacha20poly1305_ABYTES;
    const state = s().crypto_secretstream_xchacha20poly1305_init_pull(typeof header === 'string' ? fromB64(header) : header, key);
    const parts = [];
    let offset = 0;
    let total = 0;
    let finished = false;

    while (offset < data.length) {
        const end = Math.min(offset + chunkSize + abytes, data.length);
        const result = s().crypto_secretstream_xchacha20poly1305_pull(state, data.subarray(offset, end));

        if (!result) throw new Error('Decryption failed: the file is damaged or the key is wrong');

        parts.push(result.message);
        total += result.message.length;
        offset = end;
        finished = result.tag === s().crypto_secretstream_xchacha20poly1305_TAG_FINAL;
    }

    if (!finished) throw new Error('Decryption failed: the file is incomplete');

    const out = new Uint8Array(total);
    let at = 0;
    for (const part of parts) {
        out.set(part, at);
        at += part.length;
    }

    return out;
}

export function encryptJson(value, key) {
    const { header, data } = encryptBytes(utf8(JSON.stringify(value)), key);

    return { data: toB64(data), header };
}

export function decryptJson(data, header, key) {
    return JSON.parse(fromUtf8(decryptBytes(fromB64(data), header, key)));
}

/* ── Account keys ─────────────────────────────────────────────────────── */

export const recoveryWords = (recoveryKey) => entropyToMnemonic(recoveryKey, wordlist).split(' ');

export function recoveryKeyFromWords(words) {
    const phrase = (Array.isArray(words) ? words.join(' ') : words).trim().toLowerCase().split(/\s+/).join(' ');

    if (!validateMnemonic(phrase, wordlist)) throw new Error('The recovery phrase is not valid');

    return mnemonicToEntropy(phrase, wordlist);
}

/**
 * Everything a new account needs. `attributes` go to the server as they are;
 * the master key stays in the browser.
 */
export function createAccountKeys(password, kdf = DEFAULT_KDF) {
    const masterKey = randomKey();
    const recoveryKey = randomKey();
    const salt = randomSalt();
    const kek = deriveKek(password, salt, kdf.ops, kdf.mem);
    const keyPair = s().crypto_box_keypair();

    const master = seal(masterKey, kek);
    const secret = seal(keyPair.privateKey, masterKey);
    const masterWithRecovery = seal(masterKey, recoveryKey);
    const recoveryWithMaster = seal(recoveryKey, masterKey);

    return {
        masterKey,
        recoveryKey,
        loginKey: toB64(loginKeyFrom(kek)),
        recoveryAuth: toB64(recoveryAuthFrom(recoveryKey)),
        attributes: {
            kek_salt: toB64(salt),
            ops_limit: kdf.ops,
            mem_limit: kdf.mem,
            encrypted_master_key: master.ciphertext,
            master_key_nonce: master.nonce,
            public_key: toB64(keyPair.publicKey),
            encrypted_secret_key: secret.ciphertext,
            secret_key_nonce: secret.nonce,
            master_key_with_recovery: masterWithRecovery.ciphertext,
            master_key_with_recovery_nonce: masterWithRecovery.nonce,
            recovery_key_with_master: recoveryWithMaster.ciphertext,
            recovery_key_with_master_nonce: recoveryWithMaster.nonce,
        },
    };
}

/** New password, same master key: what a password change or a recovery sends. */
export function rewrapMasterKey(masterKey, password, kdf = DEFAULT_KDF) {
    const salt = randomSalt();
    const kek = deriveKek(password, salt, kdf.ops, kdf.mem);
    const master = seal(masterKey, kek);

    return {
        loginKey: toB64(loginKeyFrom(kek)),
        attributes: {
            kek_salt: toB64(salt),
            ops_limit: kdf.ops,
            mem_limit: kdf.mem,
            encrypted_master_key: master.ciphertext,
            master_key_nonce: master.nonce,
        },
    };
}

export function unlockMasterKey(kek, attributes) {
    return open(attributes.encrypted_master_key, attributes.master_key_nonce, kek);
}

export function masterKeyFromRecovery(recoveryKey, attributes) {
    return open(attributes.master_key_with_recovery, attributes.master_key_with_recovery_nonce, recoveryKey);
}

export function recoveryKeyFromMaster(masterKey, attributes) {
    return open(attributes.recovery_key_with_master, attributes.recovery_key_with_master_nonce, masterKey);
}

/* ── Streaming, for files too big to hold twice in memory ─────────────── */

/** Push plain chunks of exactly CHUNK_SIZE (the last may be shorter). */
export function encryptor(key) {
    const { state, header } = s().crypto_secretstream_xchacha20poly1305_init_push(key);

    return {
        header: toB64(header),
        push(chunk, last) {
            const tag = last ? s().crypto_secretstream_xchacha20poly1305_TAG_FINAL : s().crypto_secretstream_xchacha20poly1305_TAG_MESSAGE;
            return s().crypto_secretstream_xchacha20poly1305_push(state, chunk, null, tag);
        },
    };
}

/** Pull encrypted chunks of CHUNK_SIZE + 17 bytes (the last may be shorter). */
export function decryptor(header, key) {
    const state = s().crypto_secretstream_xchacha20poly1305_init_pull(typeof header === 'string' ? fromB64(header) : header, key);

    return {
        pull(chunk) {
            const result = s().crypto_secretstream_xchacha20poly1305_pull(state, chunk);
            if (!result) throw new Error('Decryption failed: the file is damaged or the key is wrong');
            return { message: result.message, last: result.tag === s().crypto_secretstream_xchacha20poly1305_TAG_FINAL };
        },
    };
}
