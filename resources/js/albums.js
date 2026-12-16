/** The albums grid: covers, counts, create, rename, share and delete. */
import { t, tc } from './i18n.js';

export function albumsPage() {
    return {
        creating: false,
        name: '',
        busy: false,

        get lib() {
            return this.$store.library;
        },

        get albums() {
            this.lib.version;
            return this.lib.albums();
        },

        count(album) {
            return tc('{0} Empty|{1} :count item|[2,*] :count items', this.lib.countIn(album.id));
        },

        cover(el, album) {
            const item = this.lib.coverOf(album.id);
            if (!item) return;
            this.lib.thumbUrl(item).then((url) => {
                if (url) {
                    el.src = url;
                    el.classList.remove('opacity-0');
                }
            });
        },

        async create() {
            const name = this.name.trim();
            if (!name || this.busy) return;
            this.busy = true;
            try {
                const album = await this.lib.createAlbum(name);
                window.location.href = `/albums/${album.id}`;
            } catch (error) {
                this.$store.toasts.push(error.message, 'danger');
                this.busy = false;
            }
        },
    };
}

/** Rename, share and delete one album (used on the album page header). */
export function albumActions(albumId) {
    return {
        renaming: false,
        newName: '',
        sharing: false,
        link: '',
        copied: false,
        expires: '',
        allowsDownload: true,

        get album() {
            this.$store.library.version;
            return this.$store.library.collections[albumId];
        },

        startRename() {
            this.newName = this.album?.name || '';
            this.renaming = true;
        },

        async rename() {
            const name = this.newName.trim();
            if (!name) return;
            await this.$store.library.renameAlbum(albumId, name);
            this.renaming = false;
        },

        async remove() {
            if (!confirm(t('Delete this album? The photos stay in your library.'))) return;
            await this.$store.library.deleteAlbum(albumId);
            window.location.href = '/albums';
        },

        openShare() {
            this.link = this.$store.library.shareLink(this.album) || '';
            this.allowsDownload = this.album?.share?.allows_download ?? true;
            this.sharing = true;
        },

        async createLink() {
            this.link = await this.$store.library.share(albumId, {
                expires_in_days: this.expires ? Number(this.expires) : null,
                allows_download: this.allowsDownload,
            });
        },

        async stopSharing() {
            await this.$store.library.unshare(albumId);
            this.link = '';
        },

        async copy() {
            try {
                await navigator.clipboard.writeText(this.link);
                this.copied = true;
                setTimeout(() => (this.copied = false), 1500);
            } catch (e) { /* clipboard blocked */ }
        },
    };
}
