/**
 * The decrypted library, kept in memory for this tab.
 *
 * Sync pulls ciphertext from the server, then every key, name and metadata
 * record is opened here with the master key. Thumbnails and originals are
 * fetched and decrypted on demand, then cached as blob: URLs.
 */
import * as c from './crypto.js';
import { get, post, patch, del, bytes } from './api.js';
import { masterKey } from './keys.js';
import { t } from './i18n.js';

const blobUrls = new Map(); // `${kind}:${id}` → Promise<string>

export function libraryStore() {
    return {
        state: 'loading', // loading | locked | ready | error
        error: '',
        master: null,
        collections: {}, // id → { id, type, key, name, share, deleted }
        items: {}, // id → decrypted item
        cursor: { since: 0, after_id: 0 },
        storage: { used: 0, limit: null },
        syncing: false,
        version: 0, // bumps on every change, so views recompute

        async init() {
            await c.ready();
            this.master = await masterKey();

            if (!this.master) {
                this.state = 'locked';
                return;
            }

            try {
                await this.sync();
                this.state = 'ready';
            } catch (error) {
                this.state = 'error';
                this.error = error.message;
            }

            setInterval(() => document.visibilityState === 'visible' && this.sync().catch(() => {}), 30000);
            window.addEventListener('focus', () => this.sync().catch(() => {}));
        },

        async unlocked() {
            this.state = 'loading';
            await this.init();
        },

        async sync() {
            if (this.syncing || !this.master) return;
            this.syncing = true;

            try {
                let more = true;
                while (more) {
                    const page = await get(`/api/sync?since=${this.cursor.since}&after_id=${this.cursor.after_id}`);
                    page.collections.forEach((row) => this.applyCollection(row));
                    page.items.forEach((row) => this.applyItem(row));
                    this.cursor = page.cursor;
                    this.storage = page.storage;
                    more = page.has_more;
                }
                this.version++;
            } finally {
                this.syncing = false;
            }
        },

        applyCollection(row) {
            if (row.deleted) {
                delete this.collections[row.id];
                return;
            }

            try {
                const key = c.open(row.encrypted_key, row.key_nonce, this.master);
                const name = c.openText(row.encrypted_name, row.name_nonce, key);
                this.collections[row.id] = { id: row.id, type: row.type, key, name: row.type === 'uploads' ? t('Uploads') : name, share: row.share, updatedAt: row.updated_at };
            } catch (e) {
                console.warn('Could not open album', row.id);
            }
        },

        applyItem(row) {
            if (row.status === 'deleted') {
                delete this.items[row.id];
                return;
            }

            let key = null;
            for (const wrapped of row.collections) {
                const album = this.collections[wrapped.id];
                if (!album) continue;
                try {
                    key = c.open(wrapped.encrypted_key, wrapped.key_nonce, album.key);
                    break;
                } catch (e) { /* try the next album */ }
            }

            if (!key) return;

            try {
                const meta = c.decryptJson(row.metadata, row.metadata_header, key);
                this.items[row.id] = {
                    id: row.id,
                    key,
                    meta,
                    header: row.header,
                    thumbHeader: row.thumb_header,
                    hasThumb: row.has_thumb,
                    size: row.size,
                    favorite: row.is_favorite,
                    trashedAt: row.trashed_at,
                    albums: row.collections.map((w) => w.id),
                    createdAt: row.created_at,
                };
            } catch (e) {
                console.warn('Could not open item', row.id);
            }
        },

        /* ── Views ─────────────────────────────────────────────────── */

        uploadsAlbum() {
            return Object.values(this.collections).find((a) => a.type === 'uploads');
        },

        albums() {
            return Object.values(this.collections)
                .filter((a) => a.type === 'album')
                .sort((a, b) => a.name.localeCompare(b.name));
        },

        list(view = 'all', albumId = null) {
            this.version; // dependency for Alpine
            const all = Object.values(this.items);
            const filtered = all.filter((item) => {
                if (view === 'trash') return item.trashedAt;
                if (item.trashedAt) return false;
                if (view === 'favorites') return item.favorite;
                if (view === 'album') return item.albums.includes(Number(albumId));
                return true;
            });

            return filtered.sort((a, b) => (b.meta.takenAt || 0) - (a.meta.takenAt || 0) || b.id - a.id);
        },

        coverOf(albumId) {
            return this.list('album', albumId)[0] || null;
        },

        countIn(albumId) {
            return this.list('album', albumId).length;
        },

        /* ── Bytes ─────────────────────────────────────────────────── */

        thumbUrl(item) {
            if (!item?.hasThumb) return Promise.resolve(null);
            const cacheKey = `thumb:${item.id}`;

            if (!blobUrls.has(cacheKey)) {
                blobUrls.set(cacheKey, bytes(`/api/items/${item.id}/thumbnail`)
                    .then((data) => URL.createObjectURL(new Blob([c.decryptBytes(data, item.thumbHeader, item.key)], { type: 'image/webp' })))
                    .catch(() => {
                        blobUrls.delete(cacheKey);
                        return null;
                    }));
            }

            return blobUrls.get(cacheKey);
        },

        /** The decrypted original, as a blob: URL. */
        originalUrl(item, onProgress = null) {
            const cacheKey = `original:${item.id}`;

            if (!blobUrls.has(cacheKey)) {
                blobUrls.set(cacheKey, this.download(item, onProgress)
                    .then((blob) => URL.createObjectURL(blob))
                    .catch((error) => {
                        blobUrls.delete(cacheKey);
                        throw error;
                    }));
            }

            return blobUrls.get(cacheKey);
        },

        /** Stream the encrypted content and decrypt it chunk by chunk. */
        async download(item, onProgress = null) {
            const response = await fetch(`/api/items/${item.id}/content`, { credentials: 'same-origin' });
            if (!response.ok) throw new Error(t('Could not download this file.'));

            const reader = response.body.getReader();
            const decryptor = c.decryptor(item.header, item.key);
            const chunkSize = c.CHUNK_SIZE + 17;
            const parts = [];
            let buffer = new Uint8Array(0);
            let received = 0;

            for (;;) {
                const { done, value } = await reader.read();
                if (value) {
                    received += value.length;
                    onProgress?.(received / item.size);
                    const merged = new Uint8Array(buffer.length + value.length);
                    merged.set(buffer);
                    merged.set(value, buffer.length);
                    buffer = merged;

                    while (buffer.length > chunkSize) {
                        parts.push(decryptor.pull(buffer.subarray(0, chunkSize)).message);
                        buffer = buffer.slice(chunkSize);
                    }
                }
                if (done) break;
            }

            if (buffer.length) parts.push(decryptor.pull(buffer).message);

            return new Blob(parts, { type: item.meta.type || 'application/octet-stream' });
        },

        async saveOriginal(item) {
            const url = await this.originalUrl(item);
            const a = Object.assign(document.createElement('a'), { href: url, download: item.meta.name || `photo-${item.id}` });
            document.body.appendChild(a);
            a.click();
            a.remove();
        },

        /* ── Changes ───────────────────────────────────────────────── */

        async favorite(ids, value) {
            await post('/api/items/favorite', { ids, value });
            ids.forEach((id) => this.items[id] && (this.items[id].favorite = value));
            this.version++;
        },

        async trash(ids) {
            await post('/api/items/trash', { ids });
            ids.forEach((id) => this.items[id] && (this.items[id].trashedAt = Date.now()));
            this.version++;
            await this.sync();
        },

        async restore(ids) {
            await post('/api/items/restore', { ids });
            ids.forEach((id) => this.items[id] && (this.items[id].trashedAt = null));
            this.version++;
        },

        async deleteForever(ids) {
            await post('/api/items/delete', { ids });
            ids.forEach((id) => delete this.items[id]);
            this.version++;
            await this.sync();
        },

        async emptyTrash() {
            await post('/api/trash/empty');
            Object.values(this.items).filter((i) => i.trashedAt).forEach((i) => delete this.items[i.id]);
            this.version++;
            await this.sync();
        },

        async createAlbum(name) {
            const key = c.randomKey();
            const wrapped = c.seal(key, this.master);
            const sealedName = c.sealText(name, key);
            const { collection } = await post('/api/collections', {
                encrypted_key: wrapped.ciphertext, key_nonce: wrapped.nonce,
                encrypted_name: sealedName.ciphertext, name_nonce: sealedName.nonce,
            });
            this.applyCollection(collection);
            this.version++;
            return this.collections[collection.id];
        },

        async renameAlbum(albumId, name) {
            const album = this.collections[albumId];
            const sealedName = c.sealText(name, album.key);
            const { collection } = await patch(`/api/collections/${albumId}`, { encrypted_name: sealedName.ciphertext, name_nonce: sealedName.nonce });
            this.applyCollection(collection);
            this.version++;
        },

        async deleteAlbum(albumId) {
            await del(`/api/collections/${albumId}`);
            delete this.collections[albumId];
            Object.values(this.items).forEach((i) => (i.albums = i.albums.filter((id) => id !== Number(albumId))));
            this.version++;
        },

        async addToAlbum(ids, albumId) {
            const album = this.collections[albumId];
            const rows = ids.map((id) => this.items[id]).filter(Boolean).map((item) => {
                const wrapped = c.seal(item.key, album.key);
                return { id: item.id, encrypted_key: wrapped.ciphertext, key_nonce: wrapped.nonce };
            });

            for (let i = 0; i < rows.length; i += 500) {
                await post(`/api/collections/${albumId}/items`, { items: rows.slice(i, i + 500) });
            }

            rows.forEach((row) => !this.items[row.id].albums.includes(album.id) && this.items[row.id].albums.push(album.id));
            this.version++;
        },

        async removeFromAlbum(ids, albumId) {
            await del(`/api/collections/${albumId}/items`, { ids });
            ids.forEach((id) => this.items[id] && (this.items[id].albums = this.items[id].albums.filter((a) => a !== Number(albumId))));
            this.version++;
        },

        /** A public link. The album key rides in the #fragment, which browsers never send to the server. */
        shareLink(album) {
            return album.share ? `${location.origin}/s/${album.share.token}#${c.toUrlB64(album.key)}` : null;
        },

        async share(albumId, options = {}) {
            const { collection } = await post(`/api/collections/${albumId}/share`, options);
            this.applyCollection(collection);
            this.version++;
            return this.shareLink(this.collections[albumId]);
        },

        async unshare(albumId) {
            const { collection } = await del(`/api/collections/${albumId}/share`);
            this.applyCollection(collection);
            this.version++;
        },

        /** Called by the uploader when an item is stored. */
        added(row) {
            this.applyItem(row);
            this.version++;
        },
    };
}
