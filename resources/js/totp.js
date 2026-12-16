/**
 * One-time codes (RFC 4226 HOTP, RFC 6238 TOTP, and Steam Guard), computed
 * in the browser with WebCrypto. Works offline.
 */

const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
const STEAM = '23456789BCDFGHJKMNPQRTVWXY';

export function base32Decode(input) {
    const clean = String(input).toUpperCase().replace(/[\s-]/g, '').replace(/=+$/, '');
    let bits = 0;
    let value = 0;
    const out = [];

    for (const char of clean) {
        const index = BASE32.indexOf(char);
        if (index < 0) throw new Error(`Invalid base32 character: ${char}`);
        value = (value << 5) | index;
        bits += 5;
        if (bits >= 8) {
            out.push((value >>> (bits - 8)) & 0xff);
            bits -= 8;
        }
    }

    return new Uint8Array(out);
}

export function base32Encode(bytes) {
    let bits = 0;
    let value = 0;
    let out = '';

    for (const byte of bytes) {
        value = (value << 8) | byte;
        bits += 8;
        while (bits >= 5) {
            out += BASE32[(value >>> (bits - 5)) & 31];
            bits -= 5;
        }
    }

    if (bits > 0) out += BASE32[(value << (5 - bits)) & 31];
    return out;
}

export function isValidSecret(secret) {
    try {
        return base32Decode(secret).length >= 5;
    } catch (e) {
        return false;
    }
}

const HASH = { SHA1: 'SHA-1', SHA256: 'SHA-256', SHA512: 'SHA-512' };

async function hmac(algorithm, keyBytes, counter) {
    const key = await crypto.subtle.importKey('raw', keyBytes, { name: 'HMAC', hash: HASH[algorithm] || 'SHA-1' }, false, ['sign']);
    const message = new ArrayBuffer(8);
    const view = new DataView(message);
    view.setUint32(0, Math.floor(counter / 0x100000000));
    view.setUint32(4, counter >>> 0);
    return new Uint8Array(await crypto.subtle.sign('HMAC', key, message));
}

export async function hotp(secret, counter, { digits = 6, algorithm = 'SHA1', steam = false } = {}) {
    const mac = await hmac(algorithm, base32Decode(secret), counter);
    const offset = mac[mac.length - 1] & 0x0f;
    let code = ((mac[offset] & 0x7f) << 24) | (mac[offset + 1] << 16) | (mac[offset + 2] << 8) | mac[offset + 3];

    if (steam) {
        let out = '';
        for (let i = 0; i < 5; i++) {
            out += STEAM[code % STEAM.length];
            code = Math.floor(code / STEAM.length);
        }
        return out;
    }

    return String(code % 10 ** digits).padStart(digits, '0');
}

/** The current code and seconds left for an entry. */
export async function codeFor(entry, now = Date.now()) {
    const type = entry.type || 'totp';

    if (type === 'hotp') {
        return { code: await hotp(entry.secret, entry.counter || 0, entry), remaining: null, progress: null };
    }

    const period = entry.period || 30;
    const counter = Math.floor(now / 1000 / period);
    const remaining = period - (Math.floor(now / 1000) % period);
    const code = await hotp(entry.secret, counter, { ...entry, steam: type === 'steam' });
    const next = await hotp(entry.secret, counter + 1, { ...entry, steam: type === 'steam' });

    return { code, next, remaining, progress: remaining / period };
}

/** otpauth://totp/Issuer:account?secret=…&issuer=…&digits=6&period=30&algorithm=SHA1 */
export function parseOtpauth(uri) {
    const url = new URL(uri.trim());
    if (url.protocol !== 'otpauth:') throw new Error('Not an otpauth:// link');

    let type = url.hostname || url.pathname.replace(/^\/\//, '').split('/')[0];
    type = type.toLowerCase();
    const label = decodeURIComponent(url.pathname.replace(/^\/+/, '').replace(/^(totp|hotp)\//i, ''));
    const params = url.searchParams;
    let [issuer, account] = label.includes(':') ? label.split(/:(.*)/s).map((s) => s.trim()) : [null, label.trim()];
    issuer = params.get('issuer') || issuer || '';

    if (issuer.toLowerCase() === 'steam' || params.get('encoder') === 'steam') type = 'steam';

    const entry = {
        type: ['totp', 'hotp', 'steam'].includes(type) ? type : 'totp',
        issuer,
        account: account || '',
        secret: (params.get('secret') || '').toUpperCase().replace(/\s/g, ''),
        algorithm: (params.get('algorithm') || 'SHA1').toUpperCase().replace('-', ''),
        digits: Number(params.get('digits')) || (type === 'steam' ? 5 : 6),
        period: Number(params.get('period')) || 30,
        counter: Number(params.get('counter')) || 0,
        tags: [],
        pinned: false,
        note: '',
    };

    if (!isValidSecret(entry.secret)) throw new Error('The secret in this link is not valid');

    return entry;
}

export function toOtpauth(entry) {
    const type = entry.type === 'steam' ? 'totp' : (entry.type || 'totp');
    const label = encodeURIComponent(entry.issuer ? `${entry.issuer}:${entry.account}` : entry.account);
    const params = new URLSearchParams({ secret: entry.secret });
    if (entry.issuer) params.set('issuer', entry.issuer);
    if (entry.algorithm && entry.algorithm !== 'SHA1') params.set('algorithm', entry.algorithm);
    if (entry.digits && entry.digits !== 6) params.set('digits', String(entry.digits));
    if (type === 'totp' && entry.period && entry.period !== 30) params.set('period', String(entry.period));
    if (type === 'hotp') params.set('counter', String(entry.counter || 0));
    if (entry.type === 'steam') params.set('encoder', 'steam');
    return `otpauth://${type}/${label}?${params}`;
}
