/**
 * Sign-up, sign-in, recovery and unlock forms. All key work happens here, in
 * the browser; the server only receives what crypto.js produces.
 */
import * as c from './crypto.js';
import { post, ApiError } from './api.js';
import { remember, keyAttributes } from './keys.js';
import { t } from './i18n.js';

/** Let the spinner paint before Argon2id blocks the main thread for a moment. */
const nextFrame = () => new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 30)));

function afterSignIn() {
    const next = new URLSearchParams(location.search).get('next');
    window.location.href = next && next.startsWith('/') && !next.startsWith('//') ? next : (window.Hideroll?.routes?.photos || '/');
}

function message(error) {
    return error instanceof ApiError ? error.first() : (error?.message || t('Something went wrong. Please try again.'));
}

export function loginForm() {
    return {
        email: '',
        password: '',
        persistent: false,
        busy: false,
        error: '',

        async submit() {
            this.error = '';
            this.busy = true;
            await nextFrame();

            try {
                await c.ready();
                const params = await post('/api/auth/params', { email: this.email }, { allowGuest: true });
                const kek = c.deriveKek(this.password, params.kek_salt, params.ops_limit, params.mem_limit);
                const { user, keys } = await post('/api/auth/login', { email: this.email, login_key: c.toB64(c.loginKeyFrom(kek)), remember: this.persistent }, { allowGuest: true });

                window.Hideroll.user = user;
                await remember(c.unlockMasterKey(kek, keys), this.persistent);
                afterSignIn();
            } catch (error) {
                this.error = message(error);
                this.busy = false;
            }
        },
    };
}

export function signupForm() {
    return {
        step: 'form', // form | phrase
        invite: null,
        name: '',
        email: '',
        password: '',
        confirm: '',
        persistent: false,
        busy: false,
        error: '',
        words: [],
        saved: false,
        copied: false,

        get strength() {
            const p = this.password;
            let score = 0;
            if (p.length >= 10) score++;
            if (p.length >= 14) score++;
            if (/[a-z]/.test(p) && /[A-Z]/.test(p)) score++;
            if (/\d/.test(p)) score++;
            if (/[^A-Za-z0-9]/.test(p)) score++;
            return Math.min(4, score);
        },

        async submit() {
            this.error = '';

            if (this.password.length < 10) {
                this.error = t('Use at least 10 characters. Your password protects every photo, and nobody can reset it for you.');
                return;
            }

            if (this.password !== this.confirm) {
                this.error = t('The two passwords are not the same.');
                return;
            }

            this.busy = true;
            await nextFrame();

            try {
                await c.ready();
                const account = c.createAccountKeys(this.password);
                const uploadsKey = c.randomKey();
                const wrapped = c.seal(uploadsKey, account.masterKey);
                const name = c.sealText('Uploads', uploadsKey);

                const { user } = await post('/api/auth/signup', {
                    name: this.name,
                    email: this.email,
                    invite: this.invite || undefined,
                    remember: this.persistent,
                    login_key: account.loginKey,
                    recovery_auth: account.recoveryAuth,
                    uploads_collection: { encrypted_key: wrapped.ciphertext, key_nonce: wrapped.nonce, encrypted_name: name.ciphertext, name_nonce: name.nonce },
                    ...account.attributes,
                }, { allowGuest: true });

                window.Hideroll.user = user;
                await remember(account.masterKey, this.persistent);
                this.words = c.recoveryWords(account.recoveryKey);
                this.step = 'phrase';
            } catch (error) {
                this.error = message(error);
            } finally {
                this.busy = false;
            }
        },

        async copy() {
            try {
                await navigator.clipboard.writeText(this.words.join(' '));
                this.copied = true;
                setTimeout(() => (this.copied = false), 1500);
            } catch (e) { /* clipboard blocked */ }
        },

        download() {
            const text = `${window.Hideroll?.name || 'Hideroll'} recovery phrase for ${this.email}\n\n${this.words.join(' ')}\n\nKeep it offline. Anyone with these words and your e-mail can read your photos.\n`;
            const url = URL.createObjectURL(new Blob([text], { type: 'text/plain' }));
            const a = Object.assign(document.createElement('a'), { href: url, download: 'recovery-phrase.txt' });
            a.click();
            URL.revokeObjectURL(url);
        },

        finish() {
            afterSignIn();
        },
    };
}

export function recoverForm() {
    return {
        email: '',
        phrase: '',
        password: '',
        confirm: '',
        busy: false,
        error: '',

        async submit() {
            this.error = '';

            if (this.password.length < 10) {
                this.error = t('Use at least 10 characters. Your password protects every photo, and nobody can reset it for you.');
                return;
            }

            if (this.password !== this.confirm) {
                this.error = t('The two passwords are not the same.');
                return;
            }

            this.busy = true;
            await nextFrame();

            try {
                await c.ready();
                let recoveryKey;
                try {
                    recoveryKey = c.recoveryKeyFromWords(this.phrase);
                } catch (e) {
                    throw new Error(t('That recovery phrase is not valid. Check that all 24 words are there, in order.'));
                }

                const wrapped = await post('/api/auth/recovery-params', { email: this.email }, { allowGuest: true });
                let masterKey;
                try {
                    masterKey = c.masterKeyFromRecovery(recoveryKey, wrapped);
                } catch (e) {
                    throw new Error(t('That recovery phrase does not match this account.'));
                }

                const changed = c.rewrapMasterKey(masterKey, this.password);
                const { user } = await post('/api/auth/recover', {
                    email: this.email,
                    recovery_auth: c.toB64(c.recoveryAuthFrom(recoveryKey)),
                    login_key: changed.loginKey,
                    ...changed.attributes,
                }, { allowGuest: true });

                window.Hideroll.user = user;
                await remember(masterKey, false);
                afterSignIn();
            } catch (error) {
                this.error = message(error);
                this.busy = false;
            }
        },
    };
}

/** Signed in (cookie) but the key is not in this tab: ask for the password again. */
export function unlockForm() {
    return {
        password: '',
        persistent: false,
        busy: false,
        error: '',

        async submit() {
            this.error = '';
            this.busy = true;
            await nextFrame();

            try {
                await c.ready();
                const attrs = await keyAttributes();
                const kek = c.deriveKek(this.password, attrs.kek_salt, attrs.ops_limit, attrs.mem_limit);
                let key;
                try {
                    key = c.unlockMasterKey(kek, attrs);
                } catch (e) {
                    throw new Error(t('Wrong password.'));
                }
                await remember(key, this.persistent);
                window.dispatchEvent(new CustomEvent('hideroll:unlocked'));
            } catch (error) {
                this.error = message(error);
            } finally {
                this.busy = false;
            }
        },
    };
}
