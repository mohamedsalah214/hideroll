/**
 * The authenticator page: codes that tick every second, search, tags, pins,
 * add by QR (camera or image), by link or by hand, import and export.
 *
 * Codes are decrypted with a key wrapped by the master key. A copy of the
 * encrypted list is kept in this browser, so codes still show offline.
 */
import jsQR from 'jsqr';
import * as c from './crypto.js';
import { get, post, put, del, ApiError } from './api.js';
import { masterKey } from './keys.js';
import { codeFor, parseOtpauth, isValidSecret } from './totp.js';
import { fromText, parseFile, importEncrypted, exportEncrypted, exportText } from './importers.js';
import { t, tc } from './i18n.js';

const cacheKey = () => `hideroll-auth-cache-${window.Hideroll?.user?.id}`;

const emptyEntry = () => ({ type: 'totp', issuer: '', account: '', secret: '', algorithm: 'SHA1', digits: 6, period: 30, counter: 0, tags: [], pinned: false, note: '' });

function readCache() {
    try { return JSON.parse(localStorage.getItem(cacheKey()) || 'null'); } catch (e) { return null; }
}

function writeCache(data) {
    try { localStorage.setItem(cacheKey(), JSON.stringify(data)); } catch (e) { /* full or blocked */ }
}

export function codesPage() {
    let timer = null;
    let stream = null;
    let authKey = null;

    return {
        state: 'loading', // loading | locked | ready | error
        error: '',
        offline: false,
        rows: [], // { id, data, code, next, remaining, progress }
        query: '',
        tag: '',
        dialog: null, // add | edit | import | export
        tab: 'scan', // scan | link | manual
        draft: emptyEntry(),
        editingId: null,
        tagText: '',
        link: '',
        scanning: false,
        scanError: '',
        importPassword: '',
        pendingBackup: null,
        exportPassword: '',
        busy: false,
        copiedId: null,

        async init() {
            await c.ready();
            const master = await masterKey();
            if (!master) {
                this.state = 'locked';
                return;
            }

            const cached = readCache();
            if (cached?.key) {
                try {
                    authKey = c.open(cached.key.encrypted_key, cached.key.key_nonce, master);
                    this.apply(cached.entries || [], true);
                    this.state = 'ready';
                } catch (e) { /* stale cache */ }
            }

            try {
                await this.sync(master);
                this.offline = false;
            } catch (error) {
                if (this.state !== 'ready') {
                    this.state = 'error';
                    this.error = error.message;
                    return;
                }
                this.offline = true;
            }

            this.state = 'ready';
            this.tick();
            timer = setInterval(() => this.tick(), 1000);
        },

        destroy() {
            clearInterval(timer);
            this.stopScan();
        },

        async sync(master) {
            const data = await get('/api/authenticator');
            let key = data.key;

            if (!key) {
                const fresh = c.randomKey();
                const wrapped = c.seal(fresh, master);
                key = (await post('/api/authenticator/key', { encrypted_key: wrapped.ciphertext, key_nonce: wrapped.nonce })).key;
            }

            authKey = c.open(key.encrypted_key, key.key_nonce, master);
            const live = data.entries.filter((e) => !e.deleted);
            writeCache({ key, entries: live });
            this.apply(live, true);
        },

        apply(entries, replace = false) {
            const rows = replace ? [] : [...this.rows];
            for (const row of entries) {
                const index = rows.findIndex((r) => r.id === row.id);
                if (row.deleted) {
                    if (index >= 0) rows.splice(index, 1);
                    continue;
                }
                try {
                    const data = JSON.parse(c.openText(row.encrypted_data, row.nonce, authKey));
                    const value = { id: row.id, data, code: '', next: '', remaining: null, progress: 1 };
                    if (index >= 0) rows[index] = value;
                    else rows.push(value);
                } catch (e) {
                    console.warn('Could not open code', row.id);
                }
            }
            this.rows = rows;
            this.tick();
        },

        saveCache() {
            const cached = readCache();
            if (!cached) return;
            cached.entries = this.rows.map((r) => {
                const sealed = c.sealText(JSON.stringify(r.data), authKey);
                return { id: r.id, encrypted_data: sealed.ciphertext, nonce: sealed.nonce, deleted: false };
            });
            writeCache(cached);
        },

        async tick() {
            const now = Date.now();
            for (const row of this.rows) {
                try {
                    const result = await codeFor(row.data, now);
                    row.code = result.code;
                    row.next = result.next;
                    row.remaining = result.remaining;
                    row.progress = result.progress;
                } catch (e) {
                    row.code = '——';
                }
            }
        },

        /* ── List ─────────────────────────────────────────────────── */

        get tags() {
            return [...new Set(this.rows.flatMap((r) => r.data.tags || []))].sort();
        },

        get visible() {
            const q = this.query.trim().toLowerCase();
            return this.rows
                .filter((r) => !this.tag || (r.data.tags || []).includes(this.tag))
                .filter((r) => !q || `${r.data.issuer} ${r.data.account} ${(r.data.tags || []).join(' ')} ${r.data.note}`.toLowerCase().includes(q))
                .sort((a, b) => (b.data.pinned - a.data.pinned) || (a.data.issuer || a.data.account).localeCompare(b.data.issuer || b.data.account));
        },

        countLabel() {
            return tc('{0} No codes yet|{1} :count code|[2,*] :count codes', this.rows.length);
        },

        pretty(code) {
            if (!code) return '';
            if (code.length === 6) return `${code.slice(0, 3)} ${code.slice(3)}`;
            if (code.length === 8) return `${code.slice(0, 4)} ${code.slice(4)}`;
            return code;
        },

        initial(row) {
            return (row.data.issuer || row.data.account || '?').trim().charAt(0).toUpperCase();
        },

        hue(row) {
            let hash = 0;
            for (const ch of row.data.issuer || row.data.account || '') hash = (hash * 31 + ch.charCodeAt(0)) % 360;
            return hash;
        },

        async copy(row) {
            if (row.data.type === 'hotp') return;
            try {
                await navigator.clipboard.writeText(row.code);
                this.copiedId = row.id;
                setTimeout(() => this.copiedId === row.id && (this.copiedId = null), 1200);
            } catch (e) { /* clipboard blocked */ }
        },

        /* ── Changes ──────────────────────────────────────────────── */

        async store(data, id = null) {
            const sealed = c.sealText(JSON.stringify(data), authKey);
            const body = { encrypted_data: sealed.ciphertext, nonce: sealed.nonce };
            const { entry } = id ? await put(`/api/authenticator/entries/${id}`, body) : await post('/api/authenticator/entries', body);
            this.apply([entry]);
            this.saveCache();
        },

        async run(action) {
            this.busy = true;
            try {
                await action();
            } catch (error) {
                this.$store.toasts.push(error instanceof ApiError ? error.first() : error.message, 'danger');
            } finally {
                this.busy = false;
            }
        },

        togglePin(row) {
            this.run(() => this.store({ ...row.data, pinned: !row.data.pinned }, row.id));
        },

        nextHotp(row) {
            this.run(() => this.store({ ...row.data, counter: (row.data.counter || 0) + 1 }, row.id));
        },

        remove(row) {
            if (!confirm(t('Delete the code for ":name"? Make sure you can still sign in to that account.', { name: row.data.issuer || row.data.account }))) return;
            this.run(async () => {
                const { entry } = await del(`/api/authenticator/entries/${row.id}`);
                this.apply([entry]);
                this.saveCache();
            });
        },

        openAdd() {
            this.draft = emptyEntry();
            this.tagText = '';
            this.link = '';
            this.editingId = null;
            this.tab = 'scan';
            this.dialog = 'add';
        },

        openEdit(row) {
            this.draft = JSON.parse(JSON.stringify(row.data));
            this.tagText = (row.data.tags || []).join(', ');
            this.editingId = row.id;
            this.tab = 'manual';
            this.dialog = 'edit';
        },

        close() {
            this.stopScan();
            this.dialog = null;
            this.pendingBackup = null;
            this.importPassword = '';
            this.exportPassword = '';
        },

        saveDraft() {
            const data = { ...this.draft, secret: this.draft.secret.toUpperCase().replace(/\s/g, ''), tags: this.tagText.split(',').map((s) => s.trim()).filter(Boolean) };
            data.digits = Number(data.digits) || 6;
            data.period = Number(data.period) || 30;

            if (!isValidSecret(data.secret)) {
                this.$store.toasts.push(t('The secret key is not valid. It is usually 16 or 32 letters and digits.'), 'danger');
                return;
            }

            if (!data.issuer && !data.account) {
                this.$store.toasts.push(t('Give the code a name or an account.'), 'danger');
                return;
            }

            this.run(async () => {
                await this.store(data, this.editingId);
                this.close();
                this.$store.toasts.push(this.editingId ? t('Code saved') : t('Code added'));
            });
        },

        addFromLink() {
            try {
                const entries = fromText(this.link);
                if (!entries.length) throw new Error(t('Paste an otpauth:// link.'));
                this.addMany(entries);
            } catch (error) {
                this.$store.toasts.push(error.message, 'danger');
            }
        },

        addMany(entries) {
            this.run(async () => {
                const existing = new Set(this.rows.map((r) => r.data.secret));
                const fresh = entries.filter((e) => isValidSecret(e.secret) && !existing.has(e.secret));
                for (const entry of fresh) {
                    await this.store(entry);
                }
                this.close();
                this.$store.toasts.push(tc('{0} Nothing new to add|{1} Added :count code|[2,*] Added :count codes', fresh.length));
            });
        },

        /* ── QR scanning ──────────────────────────────────────────── */

        found(text) {
            this.stopScan();
            try {
                const entries = text.startsWith('otpauth-migration://') ? fromText(text) : [parseOtpauth(text)];
                if (entries.length === 1 && this.dialog === 'add') {
                    this.draft = entries[0];
                    this.tagText = '';
                    this.tab = 'manual';
                    return;
                }
                this.addMany(entries);
            } catch (error) {
                this.scanError = t('This QR code is not a 2FA code.');
            }
        },

        async startScan() {
            this.scanError = '';
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            } catch (e) {
                this.scanError = t('No camera, or camera access was refused. You can pick a screenshot of the QR code instead.');
                return;
            }

            this.scanning = true;
            await this.$nextTick();
            const video = this.$refs.video;
            video.srcObject = stream;
            await video.play();
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d', { willReadFrequently: true });

            const loop = () => {
                if (!this.scanning) return;
                if (video.readyState === video.HAVE_ENOUGH_DATA) {
                    canvas.width = video.videoWidth;
                    canvas.height = video.videoHeight;
                    context.drawImage(video, 0, 0);
                    const result = jsQR(context.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);
                    if (result?.data) return this.found(result.data);
                }
                requestAnimationFrame(loop);
            };
            requestAnimationFrame(loop);
        },

        stopScan() {
            this.scanning = false;
            stream?.getTracks().forEach((track) => track.stop());
            stream = null;
        },

        async scanImage(file) {
            this.scanError = '';
            if (!file) return;
            try {
                const bitmap = await createImageBitmap(file);
                const canvas = document.createElement('canvas');
                canvas.width = bitmap.width;
                canvas.height = bitmap.height;
                const context = canvas.getContext('2d');
                context.drawImage(bitmap, 0, 0);
                const result = jsQR(context.getImageData(0, 0, canvas.width, canvas.height).data, canvas.width, canvas.height);
                if (!result?.data) throw new Error();
                this.found(result.data);
            } catch (e) {
                this.scanError = t('No QR code found in this image.');
            }
        },

        /* ── Import / export ──────────────────────────────────────── */

        async importFile(file) {
            if (!file) return;
            try {
                const result = parseFile(await file.text());
                if (result.needsPassword) {
                    this.pendingBackup = result.needsPassword;
                    return;
                }
                this.addMany(result.entries);
            } catch (error) {
                this.$store.toasts.push(error.message, 'danger');
            }
        },

        async unlockBackup() {
            try {
                this.addMany(await importEncrypted(this.pendingBackup, this.importPassword));
            } catch (error) {
                this.$store.toasts.push(t('Wrong password for this backup'), 'danger');
            }
        },

        save(name, content, type) {
            const url = URL.createObjectURL(new Blob([content], { type }));
            Object.assign(document.createElement('a'), { href: url, download: name }).click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },

        async exportBackup() {
            if (this.exportPassword.length < 8) {
                this.$store.toasts.push(t('Use at least 8 characters for the backup password.'), 'danger');
                return;
            }
            this.busy = true;
            await new Promise((r) => setTimeout(r, 30));
            const file = await exportEncrypted(this.rows.map((r) => r.data), this.exportPassword);
            this.busy = false;
            this.save(`authenticator-backup-${new Date().toISOString().slice(0, 10)}.json`, file, 'application/json');
            this.close();
        },

        exportPlain() {
            if (!confirm(t('This file will contain your secrets in plain text. Anyone who gets it can make your codes. Continue?'))) return;
            this.save(`authenticator-${new Date().toISOString().slice(0, 10)}.txt`, exportText(this.rows.map((r) => r.data)), 'text/plain');
        },
    };
}
