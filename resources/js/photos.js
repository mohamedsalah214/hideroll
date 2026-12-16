/**
 * The timeline (all photos, favourites, trash or one album), the selection
 * bar, the full-screen viewer and search.
 */
import { t, tc } from './i18n.js';
import { formatDuration, isVideo } from './media.js';

const dayKey = (ms) => {
    const d = new Date(ms);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

export function photosPage({ view = 'all', album = null } = {}) {
    return {
        view,
        albumId: album,
        query: '',
        limit: 240,
        selected: [],
        viewer: null, // { index }
        original: null, // blob URL of the open item
        loadingOriginal: false,
        progress: 0,
        showInfo: false,
        dragging: false,
        albumPicker: false,
        newAlbumName: '',
        busy: false,

        get lib() {
            return this.$store.library;
        },

        get album() {
            return this.albumId ? this.lib.collections[this.albumId] : null;
        },

        get items() {
            const list = this.lib.list(this.view, this.albumId);
            const q = this.query.trim().toLowerCase();
            if (!q) return list;

            return list.filter((item) => {
                const m = item.meta;
                const date = new Date(m.takenAt);
                const haystack = [
                    m.name, m.camera, date.getFullYear(),
                    date.toLocaleDateString(undefined, { month: 'long' }),
                    date.toLocaleDateString(window.Hideroll?.locale, { month: 'long' }),
                    isVideo(m.type) ? 'video' : 'photo',
                ].join(' ').toLowerCase();
                return q.split(/\s+/).every((word) => haystack.includes(word));
            });
        },

        /** Items grouped by day, newest first, cut at `limit` for speed. */
        get groups() {
            const groups = [];
            let current = null;

            for (const item of this.items.slice(0, this.limit)) {
                const key = dayKey(item.meta.takenAt);
                if (!current || current.key !== key) {
                    current = { key, label: this.dayLabel(item.meta.takenAt), items: [] };
                    groups.push(current);
                }
                current.items.push(item);
            }

            return groups;
        },

        dayLabel(ms) {
            const today = dayKey(Date.now());
            const yesterday = dayKey(Date.now() - 86400000);
            const key = dayKey(ms);
            if (key === today) return t('Today');
            if (key === yesterday) return t('Yesterday');
            const date = new Date(ms);
            const sameYear = date.getFullYear() === new Date().getFullYear();
            return date.toLocaleDateString(window.Hideroll?.locale, { weekday: 'short', day: 'numeric', month: 'long', ...(sameYear ? {} : { year: 'numeric' }) });
        },

        more() {
            if (this.limit < this.items.length) this.limit += 240;
        },

        countLabel() {
            return tc('{0} No photos|{1} :count photo|[2,*] :count photos', this.items.length);
        },

        duration: formatDuration,
        isVideo,

        /* ── Thumbnails ──────────────────────────────────────────── */

        thumb(el, item) {
            this.lib.thumbUrl(item).then((url) => {
                if (url) {
                    el.src = url;
                    el.classList.remove('opacity-0');
                }
            });
        },

        /* ── Selection ───────────────────────────────────────────── */

        isSelected(id) {
            return this.selected.includes(id);
        },

        toggle(id) {
            this.selected = this.isSelected(id) ? this.selected.filter((s) => s !== id) : [...this.selected, id];
        },

        selectDay(group) {
            const ids = group.items.map((i) => i.id);
            const all = ids.every((id) => this.isSelected(id));
            this.selected = all ? this.selected.filter((id) => !ids.includes(id)) : [...new Set([...this.selected, ...ids])];
        },

        clearSelection() {
            this.selected = [];
        },

        click(item, event) {
            if (this.selected.length || event.shiftKey || event.ctrlKey || event.metaKey) {
                this.toggle(item.id);
            } else {
                this.openViewer(item);
            }
        },

        async run(action) {
            if (this.busy) return;
            this.busy = true;
            try {
                await action();
            } catch (error) {
                this.$store.toasts.push(error.message || t('Something went wrong. Please try again.'), 'danger');
            } finally {
                this.busy = false;
            }
        },

        favoriteSelected() {
            const value = !this.selected.every((id) => this.lib.items[id]?.favorite);
            this.run(async () => {
                await this.lib.favorite(this.selected, value);
                this.clearSelection();
            });
        },

        trashSelected() {
            const count = this.selected.length;
            this.run(async () => {
                await this.lib.trash(this.selected);
                this.clearSelection();
                this.$store.toasts.push(tc('{1} Moved :count item to the trash|[2,*] Moved :count items to the trash', count), 'info');
            });
        },

        restoreSelected() {
            this.run(async () => {
                await this.lib.restore(this.selected);
                this.clearSelection();
            });
        },

        deleteSelected() {
            if (!confirm(t('Delete these items for good? This cannot be undone.'))) return;
            this.run(async () => {
                await this.lib.deleteForever(this.selected);
                this.clearSelection();
            });
        },

        removeSelectedFromAlbum() {
            this.run(async () => {
                await this.lib.removeFromAlbum(this.selected, this.albumId);
                this.clearSelection();
            });
        },

        async downloadSelected() {
            for (const id of this.selected) {
                await this.lib.saveOriginal(this.lib.items[id]);
            }
        },

        addSelectedTo(albumId) {
            this.run(async () => {
                await this.lib.addToAlbum(this.selected, albumId);
                const name = this.lib.collections[albumId]?.name;
                this.$store.toasts.push(t('Added to ":name"', { name }));
                this.clearSelection();
                this.albumPicker = false;
            });
        },

        addSelectedToNew() {
            const name = this.newAlbumName.trim();
            if (!name) return;
            this.run(async () => {
                const album = await this.lib.createAlbum(name);
                await this.lib.addToAlbum(this.selected, album.id);
                this.$store.toasts.push(t('Added to ":name"', { name }));
                this.newAlbumName = '';
                this.clearSelection();
                this.albumPicker = false;
            });
        },

        emptyTrash() {
            if (!confirm(t('Delete everything in the trash for good? This cannot be undone.'))) return;
            this.run(() => this.lib.emptyTrash());
        },

        /* ── Upload ──────────────────────────────────────────────── */

        upload(files) {
            this.$store.uploads.add(files, this.view === 'album' ? this.albumId : null);
        },

        drop(event) {
            this.dragging = false;
            if (this.view === 'trash' || this.view === 'favorites') return;
            if (event.dataTransfer?.files?.length) this.upload(event.dataTransfer.files);
        },

        /* ── Viewer ──────────────────────────────────────────────── */

        get current() {
            return this.viewer ? this.items[this.viewer.index] : null;
        },

        openViewer(item) {
            const index = this.items.findIndex((i) => i.id === item.id);
            if (index < 0) return;
            this.viewer = { index };
            this.loadOriginal();
        },

        closeViewer() {
            this.viewer = null;
            this.original = null;
            this.showInfo = false;
        },

        step(delta) {
            if (!this.viewer) return;
            const next = this.viewer.index + delta;
            if (next < 0 || next >= this.items.length) return;
            this.viewer = { index: next };
            this.loadOriginal();
        },

        async loadOriginal() {
            const item = this.current;
            if (!item) return;
            this.original = null;
            this.progress = 0;
            this.loadingOriginal = true;

            try {
                const url = await this.lib.originalUrl(item, (p) => (this.progress = p));
                if (this.current?.id === item.id) this.original = url;
            } catch (error) {
                this.$store.toasts.push(error.message, 'danger');
            } finally {
                if (this.current?.id === item.id) this.loadingOriginal = false;
            }
        },

        keydown(event) {
            if (!this.viewer) {
                if (event.key === 'Escape') this.clearSelection();
                return;
            }
            const rtl = document.dir === 'rtl';
            if (event.key === 'Escape') this.closeViewer();
            if (event.key === 'ArrowRight') this.step(rtl ? -1 : 1);
            if (event.key === 'ArrowLeft') this.step(rtl ? 1 : -1);
            if (event.key === 'i') this.showInfo = !this.showInfo;
        },

        currentAction(action) {
            const item = this.current;
            if (!item) return;
            this.selected = [item.id];
            if (action === 'favorite') return this.favoriteSelected();
            if (action === 'download') {
                this.selected = [];
                return this.lib.saveOriginal(item);
            }
            if (action === 'trash' || action === 'restore') {
                const fn = action === 'trash' ? this.trashSelected : this.restoreSelected;
                fn.call(this);
                if (this.items.length <= 1) this.closeViewer();
                else this.step(this.viewer.index >= this.items.length - 1 ? -1 : 0);
            }
        },

        mapLink(meta) {
            return meta.lat !== null && meta.lat !== undefined ? `/map#${meta.lat},${meta.lng}` : null;
        },

        formatDate(ms) {
            return new Date(ms).toLocaleString(window.Hideroll?.locale, { dateStyle: 'full', timeStyle: 'short' });
        },
    };
}
