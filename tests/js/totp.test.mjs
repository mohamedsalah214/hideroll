import test from 'node:test';
import assert from 'node:assert/strict';
import { hotp, codeFor, base32Encode, base32Decode, parseOtpauth, toOtpauth } from '../../resources/js/totp.js';
import { fromGoogleMigration, fromAegis, fromTwoFas, fromText, parseFile, exportEncrypted, importEncrypted, exportText } from '../../resources/js/importers.js';

const ascii = (s) => base32Encode(new TextEncoder().encode(s));

test('RFC 4226 HOTP vectors', async () => {
    const secret = ascii('12345678901234567890');
    const expected = ['755224', '287082', '359152', '969429', '338314'];
    for (let i = 0; i < expected.length; i++) {
        assert.equal(await hotp(secret, i), expected[i]);
    }
});

test('RFC 6238 TOTP vectors for SHA1, SHA256 and SHA512', async () => {
    const cases = [
        ['SHA1', '12345678901234567890', 59, '94287082'],
        ['SHA256', '12345678901234567890123456789012', 59, '46119246'],
        ['SHA512', '1234567890123456789012345678901234567890123456789012345678901234', 59, '90693936'],
        ['SHA1', '12345678901234567890', 1111111109, '07081804'],
        ['SHA256', '12345678901234567890123456789012', 2000000000, '90698825'],
    ];
    for (const [algorithm, key, time, code] of cases) {
        const result = await codeFor({ secret: ascii(key), algorithm, digits: 8, period: 30 }, time * 1000);
        assert.equal(result.code, code, `${algorithm} at ${time}`);
    }
});

test('base32 round trip and Steam codes', async () => {
    const bytes = crypto.getRandomValues(new Uint8Array(20));
    assert.deepEqual(base32Decode(base32Encode(bytes)), bytes);
    const steam = await codeFor({ type: 'steam', secret: ascii('12345678901234567890') }, 59000);
    assert.match(steam.code, /^[23456789BCDFGHJKMNPQRTVWXY]{5}$/);
});

test('otpauth links parse and print back', () => {
    const entry = parseOtpauth('otpauth://totp/GitHub:mohamed%40example.com?secret=JBSWY3DPEHPK3PXP&issuer=GitHub&digits=8&period=60&algorithm=SHA256');
    assert.equal(entry.issuer, 'GitHub');
    assert.equal(entry.account, 'mohamed@example.com');
    assert.equal(entry.digits, 8);
    assert.equal(entry.period, 60);
    assert.equal(entry.algorithm, 'SHA256');
    assert.deepEqual(parseOtpauth(toOtpauth(entry)), entry);
    assert.throws(() => parseOtpauth('otpauth://totp/x?secret=!!!'));
});

test('Google Authenticator export', () => {
    // payload { otp_parameters { secret: "Hello!\xde\xad\xbe\xef", name: "Example:alice", issuer: "Example", algorithm: 1, digits: 1, type: 2 } }
    const secret = [0x48, 0x65, 0x6c, 0x6c, 0x6f, 0x21, 0xde, 0xad, 0xbe, 0xef];
    const name = [...new TextEncoder().encode('Example:alice')];
    const issuer = [...new TextEncoder().encode('Example')];
    const params = [0x0a, secret.length, ...secret, 0x12, name.length, ...name, 0x1a, issuer.length, ...issuer, 0x20, 1, 0x28, 1, 0x30, 2];
    const payload = new Uint8Array([0x0a, params.length, ...params, 0x10, 1]);
    const data = encodeURIComponent(Buffer.from(payload).toString('base64'));

    const [entry] = fromGoogleMigration(`otpauth-migration://offline?data=${data}`);
    assert.equal(entry.issuer, 'Example');
    assert.equal(entry.account, 'alice');
    assert.equal(entry.secret, 'JBSWY3DPEHPK3PXP');
    assert.equal(entry.type, 'totp');
});

test('Aegis, 2FAS and plain text files', () => {
    const aegis = { version: 1, header: { slots: null, params: null }, db: { version: 3, groups: [{ uuid: 'g1', name: 'Work' }], entries: [
        { type: 'totp', name: 'mohamed', issuer: 'Google', favorite: true, groups: ['g1'], info: { secret: 'JBSWY3DPEHPK3PXP', algo: 'SHA1', digits: 6, period: 30 } },
    ] } };
    const [a] = parseFile(JSON.stringify(aegis)).entries;
    assert.deepEqual([a.issuer, a.account, a.pinned, a.tags], ['Google', 'mohamed', true, ['Work']]);
    assert.throws(() => fromAegis({ db: 'encrypted', header: {} }));

    const twofas = { services: [{ name: 'Binance', secret: 'JBSWY3DPEHPK3PXP', otp: { account: 'me', issuer: 'Binance', digits: 6, period: 30, algorithm: 'SHA1', tokenType: 'TOTP' }, groupId: 'x' }], groups: [{ id: 'x', name: 'Money' }], schemaVersion: 4 };
    const [b] = fromTwoFas(twofas);
    assert.deepEqual([b.issuer, b.account, b.tags], ['Binance', 'me', ['Money']]);

    const lines = fromText('junk\notpauth://totp/A:one?secret=JBSWY3DPEHPK3PXP\notpauth://totp/B:two?secret=JBSWY3DPEHPK3PXP\n');
    assert.equal(lines.length, 2);
    assert.equal(parseFile(exportText(lines)).entries.length, 2);
});

test('encrypted backups need the right password', async () => {
    const entries = [parseOtpauth('otpauth://totp/A:one?secret=JBSWY3DPEHPK3PXP')];
    const fast = { ops: 1, mem: 8 * 1024 * 1024 };
    const file = await exportEncrypted(entries, 'backup pass', fast);
    const { needsPassword } = parseFile(file);
    assert.ok(needsPassword);
    assert.equal((await importEncrypted(needsPassword, 'backup pass'))[0].secret, 'JBSWY3DPEHPK3PXP');
    await assert.rejects(() => importEncrypted(needsPassword, 'nope'));
});
