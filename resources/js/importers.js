/**
 * Bring 2FA codes in from other apps, and take them out again.
 *
 * In:  Google Authenticator export QR (otpauth-migration://), Aegis (plain
 *      JSON), 2FAS (.2fas), Ente Auth / Bitwarden / plain text (one
 *      otpauth:// link per line), and this app's own encrypted backup.
 * Out: plain otpauth:// text, or an encrypted backup protected by a password.
 */
import { base32Encode, parseOtpauth, toOtpauth, isValidSecret } from './totp.js';
import * as c from './crypto.js';

const blank = (fields) => ({ type: 'totp', issuer: '', account: '', secret: '', algorithm: 'SHA1', digits: 6, period: 30, counter: 0, tags: [], pinned: false, note: '', ...fields });

/* ── Google Authenticator migration (a small protobuf) ─────────────────── */

function readVarint(bytes, state) {
    let result = 0;
    let shift = 0;
    for (;;) {
        const byte = bytes[state.pos++];
        result += (byte & 0x7f) * 2 ** shift;
        if (!(byte & 0x80)) return result;
        shift += 7;
    }
}

function readMessage(bytes) {
    const state = { pos: 0 };
    const fields = [];
    while (state.pos < bytes.length) {
        const key = readVarint(bytes, state);
        const field = Math.floor(key / 8);
        const wire = key & 7;
        if (wire === 0) fields.push([field, readVarint(bytes, state)]);
        else if (wire === 2) {
            const length = readVarint(bytes, state);
            fields.push([field, bytes.subarray(state.pos, state.pos + length)]);
            state.pos += length;
        } else if (wire === 5) state.pos += 4;
        else if (wire === 1) state.pos += 8;
        else throw new Error('Unsupported data in the export');
    }
    return fields;
}

const text = (bytes) => new TextDecoder().decode(bytes);

export function fromGoogleMigration(uri) {
    const url = new URL(uri.trim());
    const data = url.searchParams.get('data');
    if (url.protocol !== 'otpauth-migration:' || !data) throw new Error('Not a Google Authenticator export');

    const raw = Uint8Array.from(atob(data.replace(/-/g, '+').replace(/_/g, '/')), (ch) => ch.charCodeAt(0));
    const algorithms = { 1: 'SHA1', 2: 'SHA256', 3: 'SHA512', 4: 'MD5' };

    return readMessage(raw).filter(([field]) => field === 1).map(([, bytes]) => {
        const entry = blank({});
        for (const [field, value] of readMessage(bytes)) {
            if (field === 1) entry.secret = base32Encode(value);
            if (field === 2) {
                const name = text(value);
                if (name.includes(':')) {
                    const [issuer, account] = name.split(/:(.*)/s);
                    entry.issuer ||= issuer.trim();
                    entry.account = account.trim();
                } else entry.account = name;
            }
            if (field === 3) entry.issuer = text(value);
            if (field === 4) entry.algorithm = algorithms[value] || 'SHA1';
            if (field === 5) entry.digits = value === 2 ? 8 : 6;
            if (field === 6) entry.type = value === 1 ? 'hotp' : 'totp';
            if (field === 7) entry.counter = value;
        }
        return entry;
    });
}

/* ── Aegis (unencrypted export) ────────────────────────────────────────── */

export function fromAegis(json) {
    if (typeof json.db === 'string') throw new Error('This Aegis export is encrypted. Export it again without encryption, import it, then delete the file.');

    const groups = Object.fromEntries((json.db?.groups || []).map((g) => [g.uuid, g.name]));

    return (json.db?.entries || []).map((e) => blank({
        type: e.type === 'steam' ? 'steam' : (e.type === 'hotp' ? 'hotp' : 'totp'),
        issuer: e.issuer || '',
        account: e.name || '',
        secret: e.info?.secret || '',
        algorithm: (e.info?.algo || 'SHA1').toUpperCase(),
        digits: e.info?.digits || 6,
        period: e.info?.period || 30,
        counter: e.info?.counter || 0,
        note: e.note || '',
        pinned: !!e.favorite,
        tags: (e.groups || []).map((uuid) => groups[uuid]).filter(Boolean),
    }));
}

/* ── 2FAS (.2fas) ──────────────────────────────────────────────────────── */

export function fromTwoFas(json) {
    if (json.servicesEncrypted) throw new Error('This 2FAS backup is encrypted. Export it again without a password.');

    const groups = Object.fromEntries((json.groups || []).map((g) => [g.id, g.name]));

    return (json.services || []).map((s) => blank({
        type: (s.otp?.tokenType || 'TOTP').toLowerCase() === 'hotp' ? 'hotp' : ((s.otp?.tokenType || '').toLowerCase() === 'steam' ? 'steam' : 'totp'),
        issuer: s.otp?.issuer || s.name || '',
        account: s.otp?.account || '',
        secret: s.secret || '',
        algorithm: (s.otp?.algorithm || 'SHA1').toUpperCase(),
        digits: s.otp?.digits || 6,
        period: s.otp?.period || 30,
        counter: s.otp?.counter || 0,
        tags: s.groupId && groups[s.groupId] ? [groups[s.groupId]] : [],
    }));
}

/* ── Plain otpauth:// lines (Ente Auth, Bitwarden, Proton, our own text export) ── */

export function fromText(content) {
    const entries = [];
    for (const line of content.split(/\r?\n/)) {
        const trimmed = line.trim();
        if (trimmed.startsWith('otpauth-migration://')) entries.push(...fromGoogleMigration(trimmed));
        else if (trimmed.startsWith('otpauth://')) {
            try {
                entries.push(parseOtpauth(trimmed));
            } catch (e) { /* skip bad lines */ }
        }
    }
    return entries;
}

/* ── Our encrypted backup ──────────────────────────────────────────────── */

export const BACKUP_FORMAT = 'hideroll-authenticator-backup';

export async function exportEncrypted(entries, password, kdf = c.DEFAULT_KDF) {
    await c.ready();
    const salt = c.randomSalt();
    const key = c.deriveKek(password, salt, kdf.ops, kdf.mem);
    const sealed = c.sealText(JSON.stringify(entries.map(clean)), key);

    return JSON.stringify({ format: BACKUP_FORMAT, version: 1, kdf: { salt: c.toB64(salt), ops: kdf.ops, mem: kdf.mem }, data: sealed.ciphertext, nonce: sealed.nonce }, null, 2);
}

export async function importEncrypted(json, password) {
    await c.ready();
    const key = c.deriveKek(password, json.kdf.salt, json.kdf.ops, json.kdf.mem);
    try {
        return JSON.parse(c.openText(json.data, json.nonce, key)).map((e) => blank(e));
    } catch (e) {
        throw new Error('Wrong password for this backup');
    }
}

export function exportText(entries) {
    return entries.map((e) => toOtpauth(e)).join('\n') + '\n';
}

function clean(entry) {
    const { type, issuer, account, secret, algorithm, digits, period, counter, tags, pinned, note } = entry;
    return { type, issuer, account, secret, algorithm, digits, period, counter, tags, pinned, note };
}

/**
 * Read any supported file. Returns { entries } or { needsPassword: json }
 * for our encrypted backup.
 */
export function parseFile(content) {
    const trimmed = content.trim();

    if (trimmed.startsWith('{')) {
        const json = JSON.parse(trimmed);
        if (json.format === BACKUP_FORMAT) return { needsPassword: json };
        if (json.db !== undefined && json.header !== undefined) return { entries: fromAegis(json) };
        if (Array.isArray(json.services)) return { entries: fromTwoFas(json) };
        throw new Error('This file is not a format we know');
    }

    const entries = fromText(trimmed);
    if (!entries.length) throw new Error('No codes found in this file');
    return { entries };
}

export const validEntry = (entry) => isValidSecret(entry.secret);
