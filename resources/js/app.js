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
import { codesPage } from './codes.js';
import { passwordForm, recoveryPhrase, deleteAccount } from './settings.js';
import { t, tc, formatBytes } from './i18n.js';

window.Hideroll = window.Hideroll || {};
window.Hideroll.t = t;
window.Hideroll.tc = tc;
window.Hideroll.formatBytes = formatBytes;
window.Hideroll.signOut = signOut;

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    /* Theme: "light" | "dark" | "system", remembered per browser. */
    Alpine.store('theme', {
        mode: (() => { try { return localStorage.getItem('hideroll-theme') || 'system'; } catch (e) { return 'system'; } })(),
        apply() {
            const dark = this.mode === 'dark' || (this.mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        },
        toggle() {
            this.mode = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
            try { localStorage.setItem('hideroll-theme', this.mode); } catch (e) { /* private mode */ }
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

    if (window.Hideroll.user) {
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
    Alpine.data('codesPage', codesPage);
    Alpine.data('passwordForm', passwordForm);
    Alpine.data('recoveryPhrase', recoveryPhrase);
    Alpine.data('deleteAccount', deleteAccount);
});

/* Offline support for the authenticator (installable as an app). */
if ('serviceWorker' in navigator && window.Hideroll.user) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
        navigator.serviceWorker.ready.then((registration) => {
            const urls = [
                ...[...document.scripts].map((s) => s.src).filter(Boolean),
                ...[...document.querySelectorAll('link[rel="stylesheet"]')].map((l) => l.href),
            ];
            if (location.pathname === '/codes') urls.push('/codes');
            registration.active?.postMessage({ type: 'cache', urls });
        });
    });
}
