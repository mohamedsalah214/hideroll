/**
 * Registers the Alpine stores and components. Alpine itself comes with
 * Livewire (@livewireScripts), so everything hooks in on `alpine:init`.
 */
import { loginForm, signupForm, recoverForm, unlockForm } from './auth.js';
import { libraryStore } from './library.js';
import { uploaderStore } from './uploader.js';
import { photosPage } from './photos.js';
import { albumsPage, albumActions } from './albums.js';
import { signOut } from './keys.js';
import { sharedAlbum } from './share.js';
import { mapPage } from './map.js';
import { t, tc, formatBytes } from './i18n.js';

window.Vault = window.Vault || {};
window.Vault.t = t;
window.Vault.tc = tc;
window.Vault.formatBytes = formatBytes;
window.Vault.signOut = signOut;

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    /* Theme: "light" | "dark" | "system", remembered per browser. */
    Alpine.store('theme', {
        mode: (() => { try { return localStorage.getItem('vault-theme') || 'system'; } catch (e) { return 'system'; } })(),
        apply() {
            const dark = this.mode === 'dark' || (this.mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        },
        toggle() {
            this.mode = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
            try { localStorage.setItem('vault-theme', this.mode); } catch (e) { /* private mode */ }
            this.apply();
        },
    });

    Alpine.store('toasts', {
        list: [],
        push(message, type = 'success') {
            const id = Math.random().toString(36).slice(2);
            this.list.push({ id, message, type });
            setTimeout(() => this.dismiss(id), 4000);
        },
        dismiss(id) {
            this.list = this.list.filter((toast) => toast.id !== id);
        },
    });

    if (window.Vault.user) {
        Alpine.store('library', libraryStore());
        Alpine.store('uploads', uploaderStore());
    }

    Alpine.data('loginForm', loginForm);
    Alpine.data('signupForm', signupForm);
    Alpine.data('recoverForm', recoverForm);
    Alpine.data('unlockForm', unlockForm);
    Alpine.data('photosPage', photosPage);
    Alpine.data('albumsPage', albumsPage);
    Alpine.data('albumActions', albumActions);
    Alpine.data('sharedAlbum', sharedAlbum);
    Alpine.data('mapPage', mapPage);
});
