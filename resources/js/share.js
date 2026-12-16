/** A shared album, opened with the key from the link's #fragment. */
import * as c from './crypto.js';
import { t, tc } from './i18n.js';
import { isVideo, formatDuration } from './media.js';

export function sharedAlbum(token) {
    return {
        state: 'loading', // loading | ready | error
        error: '',
        name: '',
        owner: '',
        allowsDownload: true,
        items: [],
        viewer: null,
        original: null,
        isVideo,
        duration: formatDuration,

        async init() {
            try {
                await c.ready();
                const fragment = location.hash.slice(1);
                if (!fragment) throw new Error(t('This link is missing its key. Ask for the full link, including everything after #.'));
                const albumKey = c.fromUrlB64(fragment);

                const response = await fetch(`/api/public/${token}`, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error(t('This link does not work any more.'));
                const data = await response.json();

                try {
                    this.name = c.openText(data.encrypted_name, data.name_nonce, albumKey);
                } catch (e) {
                    throw new Error(t('This link is missing its key. Ask for the full link, including everything after #.'));
                }

                this.owner = data.owner;
                this.allowsDownload = data.allows_download;
                this.items = data.items.map((row) => {
                    const key = c.open(row.encrypted_key, row.key_nonce, albumKey);
                    return { ...row, key, meta: c.decryptJson(row.metadata, row.metadata_header, key) };
                }).sort((a, b) => (b.meta.takenAt || 0) - (a.meta.takenAt || 0));

                document.title = `${this.name} · ${window.Hideroll?.name || ''}`;
                this.state = 'ready';
            } catch (error) {
                this.error = error.message;
                this.state = 'error';
            }
        },

        countLabel() {
            return tc('{0} No photos|{1} :count photo|[2,*] :count photos', this.items.length);
        },

        async fetchBytes(url) {
            const response = await fetch(url);
            if (!response.ok) throw new Error(t('Could not download this file.'));
            return new Uint8Array(await response.arrayBuffer());
        },

        thumb(el, item) {
            if (!item.has_thumb) return;
            this.fetchBytes(`/api/public/${token}/items/${item.id}/thumbnail`).then((data) => {
                el.src = URL.createObjectURL(new Blob([c.decryptBytes(data, item.thumb_header, item.key)], { type: 'image/webp' }));
                el.classList.remove('opacity-0');
            }).catch(() => {});
        },

        async open(index) {
            this.viewer = { index };
            this.original = null;
            const item = this.items[index];
            item.url ??= URL.createObjectURL(new Blob([c.decryptBytes(await this.fetchBytes(`/api/public/${token}/items/${item.id}/content`), item.header, item.key)], { type: item.meta.type }));
            if (this.viewer?.index === index) this.original = item.url;
        },

        get current() {
            return this.viewer ? this.items[this.viewer.index] : null;
        },

        step(delta) {
            const next = (this.viewer?.index ?? 0) + delta;
            if (next >= 0 && next < this.items.length) this.open(next);
        },

        keydown(event) {
            if (!this.viewer) return;
            const rtl = document.dir === 'rtl';
            if (event.key === 'Escape') this.viewer = null;
            if (event.key === 'ArrowRight') this.step(rtl ? -1 : 1);
            if (event.key === 'ArrowLeft') this.step(rtl ? 1 : -1);
        },

        download() {
            const item = this.current;
            if (!item?.url) return;
            Object.assign(document.createElement('a'), { href: item.url, download: item.meta.name }).click();
        },
    };
}
