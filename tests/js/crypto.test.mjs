import test from 'node:test';
import assert from 'node:assert/strict';
import * as c from '../../resources/js/crypto.js';

const fast = { ops: 1, mem: 8 * 1024 * 1024 };

test('account keys unlock with the password and with the recovery phrase', async () => {
    await c.ready();
    const account = c.createAccountKeys('correct horse battery staple', fast);
    const a = account.attributes;

    const kek = c.deriveKek('correct horse battery staple', a.kek_salt, a.ops_limit, a.mem_limit);
    assert.deepEqual(c.unlockMasterKey(kek, a), account.masterKey);
    assert.equal(c.toB64(c.loginKeyFrom(kek)), account.loginKey);

    const wrong = c.deriveKek('wrong password', a.kek_salt, a.ops_limit, a.mem_limit);
    assert.throws(() => c.unlockMasterKey(wrong, a));

    const words = c.recoveryWords(account.recoveryKey);
    assert.equal(words.length, 24);
    const recovery = c.recoveryKeyFromWords(words.join('  ').toUpperCase());
    assert.deepEqual(c.masterKeyFromRecovery(recovery, a), account.masterKey);
    assert.deepEqual(c.recoveryKeyFromMaster(account.masterKey, a), account.recoveryKey);
    assert.throws(() => c.recoveryKeyFromWords(words.slice(0, 23)));
});

test('a new password keeps the same master key', async () => {
    await c.ready();
    const account = c.createAccountKeys('first password', fast);
    const changed = c.rewrapMasterKey(account.masterKey, 'second password', fast);
    const kek = c.deriveKek('second password', changed.attributes.kek_salt, fast.ops, fast.mem);

    assert.deepEqual(c.unlockMasterKey(kek, changed.attributes), account.masterKey);
    assert.notEqual(changed.loginKey, account.loginKey);
});

test('large files survive the chunked stream, small chunks included', async () => {
    await c.ready();
    const key = c.randomKey();

    for (const size of [0, 1, 1000, 4096, 10_000]) {
        const plain = crypto.getRandomValues(new Uint8Array(size));
        const { header, data } = c.encryptBytes(plain, key, 1024);
        assert.equal(data.length, c.encryptedSize(size, 1024));
        assert.deepEqual(c.decryptBytes(data, header, key, 1024), plain);
    }

    const { header, data } = c.encryptBytes(new Uint8Array(3000), key, 1024);
    assert.throws(() => c.decryptBytes(data.subarray(0, data.length - 100), header, key, 1024));
    assert.throws(() => c.decryptBytes(data, header, c.randomKey(), 1024));
});

test('JSON and text round trips', async () => {
    await c.ready();
    const key = c.randomKey();
    const meta = { name: 'IMG_0001.jpg', takenAt: 1700000000000, lat: 30.04, lng: 31.23 };
    const enc = c.encryptJson(meta, key);
    assert.deepEqual(c.decryptJson(enc.data, enc.header, key), meta);

    const name = c.sealText('Summer 2026 ☀️', key);
    assert.equal(c.openText(name.ciphertext, name.nonce, key), 'Summer 2026 ☀️');
});
