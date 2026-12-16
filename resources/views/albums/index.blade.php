<x-layouts.app :title="__('Albums')">
    <div x-data="albumsPage">
        <div class="mb-6 flex flex-wrap items-center gap-3">
            <div class="me-auto">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{{ __('Albums') }}</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('Album names are encrypted too.') }}</p>
            </div>
            <button type="button" class="btn btn-primary" @click="creating = true; $nextTick(() => $refs.name.focus())"><i class="bi bi-plus-lg"></i> {{ __('New album') }}</button>
        </div>

        <form x-show="creating" x-cloak @submit.prevent="create()" class="panel mb-6 flex flex-wrap gap-2 p-4">
            <input type="text" x-ref="name" class="input flex-1" x-model="name" placeholder="{{ __('Album name, e.g. Egypt 2026') }}" dir="auto" @keydown.escape="creating = false">
            <button class="btn btn-primary" :disabled="busy">{{ __('Create') }}</button>
            <button type="button" class="btn" @click="creating = false">{{ __('Cancel') }}</button>
        </form>

        <div x-show="$store.library.state === 'loading'" class="flex justify-center py-24 text-slate-400"><i class="bi bi-arrow-repeat animate-spin text-3xl"></i></div>

        <div x-show="$store.library.state === 'ready' && !albums.length" x-cloak class="panel flex flex-col items-center px-6 py-20 text-center">
            <span class="mb-4 inline-flex size-16 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500/20 to-fuchsia-500/10 text-3xl text-brand-600 dark:text-brand-400"><i class="bi bi-collection"></i></span>
            <p class="text-lg font-semibold text-slate-900 dark:text-white">{{ __('No albums yet') }}</p>
            <p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">{{ __('Group photos into albums, then share an album with a private link.') }}</p>
        </div>

        <div x-show="$store.library.state === 'ready'" class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
            <template x-for="album in albums" :key="album.id">
                <a :href="'/albums/' + album.id" class="group">
                    <div class="tile relative rounded-2xl">
                        <img alt="" class="opacity-0 group-hover:scale-105" x-init="cover($el, album)">
                        <i class="bi bi-collection absolute inset-0 m-auto size-fit text-3xl text-slate-300 dark:text-white/10"></i>
                        <span class="absolute end-2 top-2 inline-flex size-7 items-center justify-center rounded-full bg-black/45 text-white" x-show="album.share" title="{{ __('Shared') }}"><i class="bi bi-link-45deg"></i></span>
                    </div>
                    <div class="mt-2 truncate font-semibold text-slate-900 dark:text-white" dir="auto" x-text="album.name"></div>
                    <div class="text-xs text-slate-500" x-text="count(album)"></div>
                </a>
            </template>
        </div>
    </div>
</x-layouts.app>
