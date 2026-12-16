/**
 * Uploads: read → thumbnail → encrypt → send in parts. Two files at a time.
 * Big videos are encrypted and sent piece by piece, so memory stays flat.
 */
import * as c from './crypto.js';
import { post, put, ApiError } from './api.js';
import { readMetadata, makeThumbnail } from './media.js';
import { t } from './i18n.js';

const CONCURRENCY = 2;

export function uploaderStore() {
    return {
        queue: [], // { uid, name, size, status: waiting|working|done|error, progress, error }
        open: false,
        running: 0,

        get active() {
            return this.queue.filter((u) => u.status === 'waiting' || u.status === 'working').length;
        },

        get done() {
            return this.queue.filter((u) => u.status === 'done').length;
        },

        add(fileList, albumId = null) {
            const files = Array.from(fileList).filter((f) => f.size > 0);
            for (const file of files) {
                this.queue.push({ uid: crypto.randomUUID(), file, albumId, name: file.name, size: file.size, status: 'waiting', progress: 0, error: '' });
            }
            if (files.length) this.open = true;
            this.pump();
        },

        clearFinished() {
            this.queue = this.queue.filter((u) => u.status === 'waiting' || u.status === 'working');
            if (!this.queue.length) this.open = false;
        },

        retry(upload) {
            upload.status = 'waiting';
            upload.error = '';
            upload.progress = 0;
            this.pump();
        },

        pump() {
            while (this.running < CONCURRENCY) {
                const next = this.queue.find((u) => u.status === 'waiting');
                if (!next) return;
                this.running++;
                next.status = 'working';
                this.run(next).finally(() => {
                    this.running--;
                    this.pump();
                });
            }
        },

        async run(upload) {
            const library = window.Alpine.store('library');

            try {
                await c.ready();
                const file = upload.file;
                const meta = await readMetadata(file);
                const thumb = await makeThumbnail(file, meta.type);
                if (thumb) {
                    meta.width ??= thumb.width;
                    meta.height ??= thumb.height;
                    if (thumb.duration) meta.duration = thumb.duration;
                }

                const fileKey = c.randomKey();
                const encMeta = c.encryptJson(meta, fileKey);
                const encThumb = thumb ? c.encryptBytes(new Uint8Array(await thumb.blob.arrayBuffer()), fileKey) : null;

                const uploads = library.uploadsAlbum();
                const targets = [uploads, upload.albumId ? library.collections[upload.albumId] : null].filter(Boolean);
                const keys = targets.map((album) => {
                    const wrapped = c.seal(fileKey, album.key);
                    return { collection_id: album.id, encrypted_key: wrapped.ciphertext, key_nonce: wrapped.nonce };
                });

                const encryptor = c.encryptor(fileKey);
                const size = c.encryptedSize(file.size);
                const { id, part_size: partSize } = await post('/api/items', {
                    size,
                    header: encryptor.header,
                    thumb_size: encThumb ? encThumb.data.length : 0,
                    thumb_header: encThumb ? encThumb.header : null,
                    metadata: encMeta.data,
                    metadata_header: encMeta.header,
                    keys,
                });

                // Encrypt 4 MB at a time; send whenever a full part is ready.
                let pending = [];
                let pendingBytes = 0;
                let partIndex = 0;
                let sent = 0;

                const flush = async (final) => {
                    while (pendingBytes >= partSize || (final && pendingBytes > 0)) {
                        const take = Math.min(partSize, pendingBytes);
                        const part = new Uint8Array(take);
                        let filled = 0;
                        while (filled < take) {
                            const head = pending[0];
                            const need = take - filled;
                            if (head.length <= need) {
                                part.set(head, filled);
                                filled += head.length;
                                pending.shift();
                            } else {
                                part.set(head.subarray(0, need), filled);
                                pending[0] = head.subarray(need);
                                filled += need;
                            }
                        }
                        pendingBytes -= take;
                        await put(`/api/items/${id}/parts/${partIndex++}`, part);
                        sent += take;
                        upload.progress = Math.min(0.99, sent / size);
                    }
                };

                for (let offset = 0; offset < file.size || offset === 0; offset += c.CHUNK_SIZE) {
                    const end = Math.min(offset + c.CHUNK_SIZE, file.size);
                    const plain = new Uint8Array(await file.slice(offset, end).arrayBuffer());
                    const chunk = encryptor.push(plain, end >= file.size);
                    pending.push(chunk);
                    pendingBytes += chunk.length;
                    await flush(false);
                    if (end >= file.size) break;
                }
                await flush(true);

                if (encThumb) await put(`/api/items/${id}/thumbnail`, encThumb.data);
                const { item } = await post(`/api/items/${id}/finalize`);

                library.added(item);
                library.storage.used += size + (encThumb ? encThumb.data.length : 0);
                upload.progress = 1;
                upload.status = 'done';
                upload.file = null;
            } catch (error) {
                upload.status = 'error';
                upload.error = error instanceof ApiError ? error.first() : (error.message || t('Upload failed.'));
            }
        },
    };
}
