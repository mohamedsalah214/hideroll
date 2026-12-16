/** Settings that need the keys: change password, show the recovery phrase, delete the account. */
import * as c from './crypto.js';
import { post, ApiError } from './api.js';
import { keyAttributes, masterKey, remember, isPersistent, forget } from './keys.js';
import { t } from './i18n.js';

const nextFrame = () => new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve, 30)));
const message = (error) => (error instanceof ApiError ? error.first() : error.message);

/** The KEK and login key for the current password, checked against the stored master key. */
async function proveCurrent(password) {
    await c.ready();
    const attrs = await keyAttributes();
    const kek = c.deriveKek(password, attrs.kek_salt, attrs.ops_limit, attrs.mem_limit);
    let master;
    try {
        master = c.unlockMasterKey(kek, attrs);
    } catch (e) {
        throw new Error(t('Wrong password.'));
    }
    return { attrs, master, loginKey: c.toB64(c.loginKeyFrom(kek)) };
}

export function passwordForm() {
    return {
        current: '',
        password: '',
        confirm: '',
        busy: false,
        error: '',
        done: false,

        async submit() {
            this.error = '';
            this.done = false;
            if (this.password.length < 10) return (this.error = t('Use at least 10 characters. Your password protects every photo, and nobody can reset it for you.'));
            if (this.password !== this.confirm) return (this.error = t('The two passwords are not the same.'));

            this.busy = true;
            await nextFrame();
            try {
                const { master, loginKey } = await proveCurrent(this.current);
                const changed = c.rewrapMasterKey(master, this.password);
                await post('/api/account/password', { current_login_key: loginKey, login_key: changed.loginKey, ...changed.attributes });
                await remember(master, isPersistent());
                this.current = this.password = this.confirm = '';
                this.done = true;
            } catch (error) {
                this.error = message(error);
            } finally {
                this.busy = false;
            }
        },
    };
}

export function recoveryPhrase() {
    return {
        password: '',
        words: [],
        busy: false,
        error: '',

        async reveal() {
            this.error = '';
            this.busy = true;
            await nextFrame();
            try {
                const { attrs, master } = await proveCurrent(this.password);
                this.words = c.recoveryWords(c.recoveryKeyFromMaster(master, attrs));
                this.password = '';
            } catch (error) {
                this.error = message(error);
            } finally {
                this.busy = false;
            }
        },

        hide() {
            this.words = [];
        },
    };
}

export function deleteAccount() {
    return {
        password: '',
        confirmText: '',
        busy: false,
        error: '',

        async submit() {
            this.error = '';
            if (this.confirmText.trim().toLowerCase() !== (window.Hideroll?.user?.email || '').toLowerCase()) {
                return (this.error = t('Type your e-mail address to confirm.'));
            }
            this.busy = true;
            await nextFrame();
            try {
                const { loginKey } = await proveCurrent(this.password);
                await post('/api/account/delete', { login_key: loginKey });
                forget();
                window.location.href = window.Hideroll?.routes?.login || '/login';
            } catch (error) {
                this.error = message(error);
                this.busy = false;
            }
        },
    };
}

export async function hasKey() {
    return !!(await masterKey());
}
