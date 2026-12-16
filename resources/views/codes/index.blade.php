<x-layouts.app :title="__('2FA codes')">
    <div x-data="codesPage" @hideroll:unlocked.window="init()" class="mx-auto max-w-5xl">
        <div class="mb-6 flex flex-wrap items-center gap-3">
            <div class="me-auto">
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{{ __('2FA codes') }}</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    <span x-text="countLabel()"></span> · {{ __('Encrypted and synced between your devices.') }}
                    <span x-show="offline" x-cloak class="chip ms-1 bg-amber-500/10 text-amber-700 dark:text-amber-300"><i class="bi bi-wifi-off"></i> {{ __('Offline') }}</span>
                </p>
            </div>
            <div class="relative w-full sm:w-64">
                <i class="bi bi-search pointer-events-none absolute start-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i>
                <input type="search" class="input ps-10" x-model="query" placeholder="{{ __('Search') }}">
            </div>
            <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                <button type="button" class="btn btn-ghost btn-icon" @click="open = !open" aria-label="{{ __('More') }}"><i class="bi bi-three-dots"></i></button>
                <div class="menu" x-show="open" x-cloak x-transition @click="open = false">
                    <button type="button" class="menu-item" @click="dialog = 'import'"><i class="bi bi-box-arrow-in-down"></i> {{ __('Import codes') }}</button>
                    <button type="button" class="menu-item" @click="dialog = 'export'"><i class="bi bi-box-arrow-up"></i> {{ __('Export codes') }}</button>
                </div>
            </div>
            <button type="button" class="btn btn-primary" @click="openAdd()"><i class="bi bi-plus-lg"></i> {{ __('Add code') }}</button>
        </div>

        {{-- Tags --}}
        <div class="mb-5 flex flex-wrap gap-2" x-show="tags.length" x-cloak>
            <button type="button" class="chip" :class="!tag ? 'bg-brand-500 text-white' : 'chip-muted'" @click="tag = ''">{{ __('All') }}</button>
            <template x-for="name in tags" :key="name">
                <button type="button" class="chip" :class="tag === name ? 'bg-brand-500 text-white' : 'chip-muted'" @click="tag = tag === name ? '' : name" x-text="name"></button>
            </template>
        </div>

        <div x-show="state === 'loading'" class="flex justify-center py-24 text-slate-400"><i class="bi bi-arrow-repeat animate-spin text-3xl"></i></div>
        <p x-show="state === 'error'" x-cloak class="panel p-6 text-sm text-rose-600" x-text="error"></p>

        <template x-if="state === 'locked'">
            <div class="panel p-8 text-center">
                <i class="bi bi-lock text-3xl text-slate-400"></i>
                <p class="mt-3 font-semibold text-slate-900 dark:text-white">{{ __('Unlock first') }}</p>
                <a href="{{ route('photos') }}?next=/codes" class="btn btn-primary mt-4">{{ __('Unlock') }}</a>
            </div>
        </template>

        <div x-show="state === 'ready' && !rows.length" x-cloak class="panel flex flex-col items-center px-6 py-20 text-center">
            <span class="mb-4 inline-flex size-16 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500/20 to-fuchsia-500/10 text-3xl text-brand-600 dark:text-brand-400"><i class="bi bi-shield-lock"></i></span>
            <p class="text-lg font-semibold text-slate-900 dark:text-white">{{ __('No 2FA codes yet') }}</p>
            <p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">{{ __('Scan the QR code a site shows when you turn on two-factor sign-in, or import your codes from Google Authenticator, Aegis or 2FAS.') }}</p>
            <div class="mt-6 flex gap-2">
                <button type="button" class="btn btn-primary" @click="openAdd()"><i class="bi bi-qr-code-scan"></i> {{ __('Add code') }}</button>
                <button type="button" class="btn btn-ghost" @click="dialog = 'import'"><i class="bi bi-box-arrow-in-down"></i> {{ __('Import') }}</button>
            </div>
        </div>

        {{-- Codes --}}
        <div x-show="state === 'ready'" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <template x-for="row in visible" :key="row.id">
                <div class="panel group relative flex flex-col p-4 transition hover:shadow-lg hover:shadow-slate-900/5">
                    <div class="flex items-start gap-3">
                        <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-xl text-lg font-bold text-white" :style="`background: hsl(${hue(row)} 65% 55%)`" x-text="initial(row)"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5">
                                <span class="truncate font-semibold text-slate-900 dark:text-white" dir="auto" x-text="row.data.issuer || row.data.account"></span>
                                <i class="bi bi-pin-angle-fill text-xs text-brand-500" x-show="row.data.pinned"></i>
                            </div>
                            <div class="truncate text-xs text-slate-500 dark:text-slate-400" dir="auto" x-text="row.data.issuer ? row.data.account : ''"></div>
                        </div>
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" class="inline-flex size-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-white/[0.06]" @click="open = !open"><i class="bi bi-three-dots-vertical"></i></button>
                            <div class="menu" x-show="open" x-cloak x-transition @click="open = false">
                                <button type="button" class="menu-item" @click="togglePin(row)"><i class="bi bi-pin-angle"></i> <span x-text="row.data.pinned ? Hideroll.t('Unpin') : Hideroll.t('Pin to top')"></span></button>
                                <button type="button" class="menu-item" @click="openEdit(row)"><i class="bi bi-pencil"></i> {{ __('Edit') }}</button>
                                <button type="button" class="menu-item text-rose-600" @click="remove(row)"><i class="bi bi-trash3"></i> {{ __('Delete') }}</button>
                            </div>
                        </div>
                    </div>

                    <button type="button" class="mt-3 flex items-end justify-between gap-3 text-start" @click="row.data.type === 'hotp' ? nextHotp(row) : copy(row)" :title="row.data.type === 'hotp' ? Hideroll.t('Next code') : Hideroll.t('Copy')">
                        <span class="ltr font-mono text-3xl font-semibold tracking-wider text-slate-900 tabular-nums dark:text-white" x-text="copiedId === row.id ? Hideroll.t('Copied') : pretty(row.code)"></span>
                        <span class="ltr flex items-center gap-2 text-xs text-slate-400" x-show="row.remaining !== null">
                            <span class="hidden tabular-nums sm:inline" x-text="pretty(row.next)"></span>
                            <svg viewBox="0 0 36 36" class="size-7 -rotate-90"><circle cx="18" cy="18" r="15" fill="none" stroke="currentColor" stroke-opacity=".15" stroke-width="4"/><circle cx="18" cy="18" r="15" fill="none" stroke-width="4" stroke-linecap="round" :stroke="row.remaining <= 5 ? '#f43f5e' : '#8b5cf6'" stroke-dasharray="94.25" :stroke-dashoffset="94.25 * (1 - row.progress)" class="transition-[stroke-dashoffset] duration-1000 ease-linear"/></svg>
                        </span>
                        <i class="bi bi-arrow-clockwise text-lg text-slate-400" x-show="row.data.type === 'hotp'"></i>
                    </button>

                    <div class="mt-2 flex flex-wrap gap-1" x-show="(row.data.tags || []).length">
                        <template x-for="name in row.data.tags" :key="name"><span class="chip chip-muted" x-text="name"></span></template>
                    </div>
                </div>
            </template>
        </div>

        {{-- Add / edit --}}
        <div x-show="dialog === 'add' || dialog === 'edit'" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm" @click.self="close()" @keydown.escape.window="close()">
            <div class="panel w-full max-w-lg p-6 animate-pop dark:bg-ink-900">
                <div class="mb-4 flex items-center gap-3">
                    <h2 class="me-auto font-semibold text-slate-900 dark:text-white" x-text="dialog === 'edit' ? Hideroll.t('Edit code') : Hideroll.t('Add code')"></h2>
                    <button type="button" class="text-slate-400 hover:text-slate-700" @click="close()"><i class="bi bi-x-lg"></i></button>
                </div>

                <div class="mb-4 inline-flex rounded-lg bg-slate-100 p-0.5 dark:bg-white/[0.05]" x-show="dialog === 'add'">
                    @foreach (['scan' => ['bi-qr-code-scan', __('Scan QR')], 'link' => ['bi-link-45deg', __('Paste link')], 'manual' => ['bi-keyboard', __('Enter key')]] as $key => [$icon, $label])
                        <button type="button" class="rounded-md px-3 py-1.5 text-xs font-semibold transition" @click="stopScan(); tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-white text-slate-900 shadow-sm dark:bg-white/15 dark:text-white' : 'text-slate-500 dark:text-slate-400'"><i class="bi {{ $icon }}"></i> {{ $label }}</button>
                    @endforeach
                </div>

                <div x-show="tab === 'scan'" class="space-y-3">
                    <div class="overflow-hidden rounded-xl bg-black" x-show="scanning"><video x-ref="video" playsinline muted class="aspect-square w-full object-cover"></video></div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn btn-primary" @click="startScan()" x-show="!scanning"><i class="bi bi-camera"></i> {{ __('Use the camera') }}</button>
                        <button type="button" class="btn btn-ghost" @click="stopScan()" x-show="scanning">{{ __('Stop') }}</button>
                        <label class="btn btn-ghost cursor-pointer"><i class="bi bi-image"></i> {{ __('Pick a screenshot') }}<input type="file" accept="image/*" class="sr-only" @change="scanImage($event.target.files[0]); $event.target.value = ''"></label>
                    </div>
                    <p class="error" x-show="scanError" x-text="scanError"></p>
                    <p class="hint">{{ __('Google Authenticator export QR codes work too: all their codes are added at once.') }}</p>
                </div>

                <div x-show="tab === 'link'" class="space-y-3">
                    <textarea rows="4" class="input ltr font-mono text-xs" x-model="link" placeholder="otpauth://totp/GitHub:you?secret=…"></textarea>
                    <button type="button" class="btn btn-primary" @click="addFromLink()" :disabled="busy">{{ __('Add') }}</button>
                </div>

                <form x-show="tab === 'manual'" @submit.prevent="saveDraft()" class="space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label class="label">{{ __('Service') }}</label><input type="text" class="input" x-model="draft.issuer" placeholder="GitHub" dir="auto"></div>
                        <div><label class="label">{{ __('Account') }}</label><input type="text" class="input" x-model="draft.account" placeholder="you@example.com" dir="auto"></div>
                    </div>
                    <div><label class="label">{{ __('Secret key') }}</label><input type="text" class="input ltr font-mono uppercase" x-model="draft.secret" autocomplete="off" spellcheck="false" placeholder="JBSW Y3DP EHPK 3PXP"></div>
                    <details class="rounded-xl border border-slate-200 p-3 text-sm dark:border-white/10">
                        <summary class="cursor-pointer font-medium text-slate-600 dark:text-slate-300">{{ __('Advanced') }}</summary>
                        <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                            <div><label class="label">{{ __('Type') }}</label><select class="input" x-model="draft.type"><option value="totp">TOTP</option><option value="hotp">HOTP</option><option value="steam">Steam</option></select></div>
                            <div><label class="label">{{ __('Algorithm') }}</label><select class="input" x-model="draft.algorithm"><option>SHA1</option><option>SHA256</option><option>SHA512</option></select></div>
                            <div><label class="label">{{ __('Digits') }}</label><input type="number" min="5" max="8" class="input ltr" x-model="draft.digits"></div>
                            <div><label class="label">{{ __('Period') }}</label><input type="number" min="10" max="120" class="input ltr" x-model="draft.period"></div>
                        </div>
                    </details>
                    <div><label class="label">{{ __('Tags') }}</label><input type="text" class="input" x-model="tagText" placeholder="{{ __('Work, Banks') }}" dir="auto"></div>
                    <button type="submit" class="btn btn-primary w-full" :disabled="busy">{{ __('Save') }}</button>
                </form>
            </div>
        </div>

        {{-- Import --}}
        <div x-show="dialog === 'import'" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm" @click.self="close()">
            <div class="panel w-full max-w-md space-y-4 p-6 animate-pop dark:bg-ink-900">
                <div class="flex items-center"><h2 class="me-auto font-semibold text-slate-900 dark:text-white">{{ __('Import codes') }}</h2><button type="button" class="text-slate-400" @click="close()"><i class="bi bi-x-lg"></i></button></div>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Supported: Aegis (.json, unencrypted), 2FAS (.2fas), Ente Auth or Bitwarden text exports, a list of otpauth:// links, or a backup made here.') }}</p>
                <template x-if="!pendingBackup">
                    <label class="btn btn-primary w-full cursor-pointer"><i class="bi bi-file-earmark-arrow-up"></i> {{ __('Choose a file') }}<input type="file" class="sr-only" accept=".json,.2fas,.txt,text/plain,application/json" @change="importFile($event.target.files[0]); $event.target.value = ''"></label>
                </template>
                <template x-if="pendingBackup">
                    <form class="space-y-3" @submit.prevent="unlockBackup()">
                        <label class="label">{{ __('Backup password') }}</label>
                        <x-password-input x-model="importPassword" autofocus />
                        <button class="btn btn-primary w-full" :disabled="busy">{{ __('Import') }}</button>
                    </form>
                </template>
                <p class="hint">{{ __('For Google Authenticator, use "Transfer accounts", then scan its QR code with "Add code".') }}</p>
            </div>
        </div>

        {{-- Export --}}
        <div x-show="dialog === 'export'" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm" @click.self="close()">
            <div class="panel w-full max-w-md space-y-4 p-6 animate-pop dark:bg-ink-900">
                <div class="flex items-center"><h2 class="me-auto font-semibold text-slate-900 dark:text-white">{{ __('Export codes') }}</h2><button type="button" class="text-slate-400" @click="close()"><i class="bi bi-x-lg"></i></button></div>
                <form class="space-y-3" @submit.prevent="exportBackup()">
                    <label class="label">{{ __('Encrypted backup (recommended)') }}</label>
                    <x-password-input x-model="exportPassword" placeholder="{{ __('A password for this file') }}" autocomplete="new-password" />
                    <button class="btn btn-primary w-full" :disabled="busy"><i class="bi bi-shield-lock"></i> {{ __('Download encrypted backup') }}</button>
                </form>
                <div class="border-t border-slate-100 pt-4 dark:border-white/[0.06]">
                    <button type="button" class="btn btn-ghost w-full" @click="exportPlain()"><i class="bi bi-file-earmark-text"></i> {{ __('Download a plain list (otpauth links)') }}</button>
                    <p class="hint">{{ __('Works with most authenticator apps. Delete the file once imported.') }}</p>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
