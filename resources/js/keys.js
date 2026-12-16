/**
 * Where the unlocked master key lives in this browser.
 *
 * By default it is kept in sessionStorage, so closing the tab locks the
 * library again. "Keep me signed in" keeps it in localStorage instead (needed
 * for the authenticator to work offline). Signing out always removes it.
 */
import { fromB64, toB64, ready } from './crypto.js';
import { get, post } from './api.js';

const KEY = 'hideroll-master-key';
const OWNER = 'hideroll-master-key-owner';

function stores() {
    const list = [];
    try { list.push(sessionStorage); } catch (e) { /* blocked */ }
    try { list.push(localStorage); } catch (e) { /* blocked */ }
    return list;
}

export async function masterKey() {
    await ready();
    const userId = String(window.Hideroll?.user?.id ?? '');

    for (const store of stores()) {
        const value = store.getItem(KEY);
        if (value && store.getItem(OWNER) === userId) {
            return fromB64(value);
        }
    }

    return null;
}

export async function remember(key, persistent = false) {
    await ready();
    forget();
    const userId = String(window.Hideroll?.user?.id ?? '');
    const store = persistent ? localStorage : sessionStorage;
    store.setItem(KEY, toB64(key));
    store.setItem(OWNER, userId);
}

export function forget() {
    for (const store of stores()) {
        store.removeItem(KEY);
        store.removeItem(OWNER);
    }
}

export function isPersistent() {
    try { return !!localStorage.getItem(KEY); } catch (e) { return false; }
}

/** The account's key attributes (salt, wrapped keys) from the server. */
export async function keyAttributes() {
    return (await get('/api/account/keys')).keys;
}

export async function signOut() {
    forget();
    try { await post('/api/auth/logout', {}, { allowGuest: true }); } catch (e) { /* already out */ }
    window.location.href = window.Hideroll?.routes?.login || '/login';
}
