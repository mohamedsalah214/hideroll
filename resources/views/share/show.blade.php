<!DOCTYPE html>
<html @include('partials.html-attributes')>
<head>
    @include('partials.head')
    <meta name="referrer" content="no-referrer">
    @livewireStyles
</head>
<body class="min-h-screen" x-data="sharedAlbum(@js($token))" @keydown.window="keydown($event)">
    <header class="sticky top-0 z-30 border-b border-slate-200/70 bg-white/80 backdrop-blur dark:border-white/[0.06] dark:bg-ink-950/80">
        <div class="mx-auto flex max-w-[1600px] items-center gap-3 px-4 py-3 sm:px-6">
            <x-logo size="size-8" />
            <div class="min-w-0 flex-1">
                <h1 class="truncate font-bold text-slate-900 dark:text-white" dir="auto" x-text="name || @js(__('Shared album'))"></h1>
                <p class="truncate text-xs text-slate-500" x-show="state === 'ready'" x-text="Hideroll.t('Shared by :name', { name: owner }) + ' · ' + countLabel()"></p>
            </div>
            <x-locale-switch />
            <x-theme-toggle />
        </div>
    </header>

    <main class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6">
        <div x-show="state === 'loading'" class="flex flex-col items-center py-24 text-slate-400">
            <i class="bi bi-arrow-repeat animate-spin text-3xl"></i>
            <p class="mt-3 text-sm">{{ __('Decrypting the album…') }}</p>
        </div>

        <div x-show="state === 'error'" x-cloak class="panel mx-auto mt-10 max-w-md p-8 text-center">
            <i class="bi bi-link-45deg text-3xl text-slate-400"></i>
            <p class="mt-3 font-semibold text-slate-900 dark:text-white" x-text="error"></p>
        </div>

        <div x-show="state === 'ready'" x-cloak class="grid grid-cols-3 gap-1 sm:grid-cols-4 md:grid-cols-6 xl:grid-cols-8">
            <template x-for="(item, index) in items" :key="item.id">
                <button type="button" class="tile rounded-md" @click="open(index)">
                    <img alt="" class="opacity-0" x-intersect.once="thumb($el, item)">
                    <span class="absolute bottom-1 end-1 rounded-md bg-black/55 px-1.5 py-0.5 text-[11px] text-white" x-show="isVideo(item.meta.type)"><i class="bi bi-play-fill"></i> <span x-text="duration(item.meta.duration)"></span></span>
                </button>
            </template>
        </div>

        <p class="mt-10 flex items-center justify-center gap-1.5 text-center text-xs text-slate-500">
            <i class="bi bi-shield-lock"></i> {{ __('End-to-end encrypted. The key is in your link, not on the server.') }}
        </p>
    </main>

    <template x-if="current">
        <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black text-white" @click.self="viewer = null">
            <div class="absolute inset-x-0 top-0 flex items-center gap-2 bg-gradient-to-b from-black/70 to-transparent p-3">
                <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="viewer = null"><i class="bi bi-x-lg"></i></button>
                <span class="flex-1 truncate text-sm font-semibold" dir="auto" x-text="current.meta.name"></span>
                <button type="button" class="btn btn-icon text-white hover:bg-white/10" x-show="allowsDownload && original" @click="download()" title="{{ __('Download') }}"><i class="bi bi-download"></i></button>
            </div>
            <template x-if="original && !isVideo(current.meta.type)"><img :src="original" class="max-h-dvh max-w-full object-contain" alt=""></template>
            <template x-if="original && isVideo(current.meta.type)"><video :src="original" controls autoplay playsinline class="max-h-dvh max-w-full"></video></template>
            <i x-show="!original" class="bi bi-arrow-repeat animate-spin text-3xl text-white/60"></i>
            <button type="button" class="absolute start-3 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 hover:bg-white/20" @click="step(-1)" x-show="viewer.index > 0"><i class="bi bi-chevron-left rtl:rotate-180"></i></button>
            <button type="button" class="absolute end-3 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 hover:bg-white/20" @click="step(1)" x-show="viewer.index < items.length - 1"><i class="bi bi-chevron-right rtl:rotate-180"></i></button>
        </div>
    </template>

    @include('partials.scripts')
    @livewireScripts
</body>
</html>
