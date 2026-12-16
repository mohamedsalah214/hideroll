@props(['title' => null])

<!DOCTYPE html>
<html @include('partials.html-attributes')>
<head>
    @include('partials.head')
    @livewireStyles
</head>
<body class="min-h-screen" x-data="{ menu: false }">
    {{-- Mobile top bar --}}
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200/70 bg-white/80 px-4 py-3 backdrop-blur lg:hidden dark:border-white/[0.06] dark:bg-ink-950/80">
        <button type="button" class="btn btn-ghost btn-icon" @click="menu = true" aria-label="{{ __('Menu') }}"><i class="bi bi-list text-lg"></i></button>
        <a href="{{ route('photos') }}" class="flex items-center gap-2 font-bold"><x-logo size="size-7" /> {{ config('app.name') }}</a>
    </header>

    <div x-show="menu" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-slate-900/40 backdrop-blur-sm lg:hidden" @click="menu = false"></div>

    <aside class="fixed inset-y-0 start-0 z-50 flex w-72 flex-col border-e border-slate-200/70 bg-white/90 backdrop-blur-xl transition-transform duration-300 ltr:-translate-x-full rtl:translate-x-full lg:z-20 lg:w-64 lg:ltr:translate-x-0 lg:rtl:translate-x-0 dark:border-white/[0.06] dark:bg-ink-900/80"
           :class="menu && '!translate-x-0'">
        <div class="flex items-center gap-3 px-5 pb-4 pt-6">
            <a href="{{ route('photos') }}" class="group flex min-w-0 items-center gap-3">
                <x-logo class="transition group-hover:scale-105" />
                <div>
                    <div class="text-lg font-bold leading-5 text-slate-900 dark:text-white">{{ config('app.name') }}</div>
                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ __('Private photos & codes') }}</div>
                </div>
            </a>
            <button type="button" class="ms-auto text-slate-400 lg:hidden" @click="menu = false" aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-2">
            <a href="{{ route('photos') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('photos')])><i class="bi bi-images"></i> {{ __('Photos') }}</a>
            <a href="{{ route('albums') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('albums', 'albums.*')])><i class="bi bi-collection"></i> {{ __('Albums') }}</a>
            <a href="{{ route('favorites') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('favorites')])><i class="bi bi-heart"></i> {{ __('Favorites') }}</a>
            @if (Route::has('map'))
                <a href="{{ route('map') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('map')])><i class="bi bi-geo-alt"></i> {{ __('Map') }}</a>
            @endif
            <a href="{{ route('trash') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('trash')])><i class="bi bi-trash3"></i> {{ __('Trash') }}</a>

            @if (Route::has('codes'))
                <div class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">{{ __('Authenticator') }}</div>
                <a href="{{ route('codes') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('codes')])><i class="bi bi-shield-lock"></i> {{ __('2FA codes') }}</a>
            @endif

            <div class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">{{ __('Account') }}</div>
            @if (Route::has('settings'))
                <a href="{{ route('settings') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('settings*')])><i class="bi bi-person-gear"></i> {{ __('Settings') }}</a>
            @endif
            @if (auth()->user()->is_admin && Route::has('admin.users'))
                <a href="{{ route('admin.users') }}" @class(['nav-link', 'nav-link-active' => request()->routeIs('admin.*')])><i class="bi bi-people"></i> {{ __('Users') }}</a>
            @endif
        </nav>

        <div class="space-y-3 p-4">
            {{-- Storage --}}
            <div x-data class="rounded-xl bg-slate-100/80 px-3 py-2.5 text-xs text-slate-600 dark:bg-white/[0.04] dark:text-slate-400" x-show="$store.library" x-cloak>
                <div class="mb-1.5 flex justify-between gap-2">
                    <span><i class="bi bi-hdd"></i> {{ __('Storage') }}</span>
                    <span class="ltr tabular-nums" x-text="$store.library.storage.limit ? Hideroll.formatBytes($store.library.storage.used) + ' / ' + Hideroll.formatBytes($store.library.storage.limit) : Hideroll.formatBytes($store.library.storage.used)"></span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10" x-show="$store.library.storage.limit">
                    <div class="h-full rounded-full bg-gradient-to-r from-brand-500 to-fuchsia-500" :style="`width: ${Math.min(100, $store.library.storage.used / ($store.library.storage.limit || 1) * 100)}%`"></div>
                </div>
            </div>

            <div class="flex items-center gap-3 rounded-xl border border-slate-200/80 p-2.5 dark:border-white/[0.06]">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-500/80 to-fuchsia-500/80 text-sm font-bold text-white">
                    {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                </span>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-sm font-semibold text-slate-900 dark:text-white" dir="auto">{{ auth()->user()->name }}</div>
                    <div class="ltr truncate text-xs text-slate-500">{{ auth()->user()->email }}</div>
                </div>
                <button type="button" class="inline-flex size-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-rose-600 dark:hover:bg-white/[0.06]"
                        @click="Hideroll.signOut()" title="{{ __('Sign out') }}" aria-label="{{ __('Sign out') }}">
                    <i class="bi bi-box-arrow-right rtl:rotate-180"></i>
                </button>
            </div>

            <div class="flex gap-2">
                <x-theme-toggle class="flex-1" />
                <x-locale-switch class="flex-1" />
            </div>
        </div>
    </aside>

    <main class="lg:ps-64">
        {{-- Locked: signed in, but the key is not in this tab yet --}}
        <template x-data x-if="$store.library && $store.library.state === 'locked'">
            <div class="flex min-h-[80vh] items-center justify-center px-4">
                <div class="w-full max-w-sm">
                    <div class="mb-6 text-center">
                        <span class="inline-flex size-14 items-center justify-center rounded-2xl bg-brand-500/10 text-2xl text-brand-600 dark:text-brand-400"><i class="bi bi-lock"></i></span>
                        <h1 class="mt-4 text-xl font-bold text-slate-900 dark:text-white">{{ __('Unlock your library') }}</h1>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('Your password decrypts your keys on this device.') }}</p>
                    </div>
                    <form class="panel space-y-4 p-6" x-data="unlockForm" @submit.prevent="submit" @hideroll:unlocked.window="$store.library.unlocked()">
                        <x-password-input x-model="password" autocomplete="current-password" autofocus placeholder="{{ __('Password') }}" />
                        <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400">
                            <input type="checkbox" x-model="persistent" class="size-4 rounded border-slate-300 accent-brand-500"> {{ __('Keep me signed in on this device') }}
                        </label>
                        <p class="error" x-show="error" x-text="error" x-cloak></p>
                        <button type="submit" class="btn btn-primary w-full" :disabled="busy">
                            <span x-show="!busy">{{ __('Unlock') }}</span>
                            <i x-show="busy" x-cloak class="bi bi-arrow-repeat animate-spin"></i>
                        </button>
                        <button type="button" class="btn w-full text-slate-500" @click="Hideroll.signOut()">{{ __('Sign out') }}</button>
                    </form>
                </div>
            </div>
        </template>

        <div x-data x-show="!$store.library || $store.library.state !== 'locked'" class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-10 lg:py-8">
            {{ $slot }}
        </div>
    </main>

    @include('partials.uploads')
    @include('partials.toasts')
    @include('partials.scripts')
    @livewireScripts
</body>
</html>
