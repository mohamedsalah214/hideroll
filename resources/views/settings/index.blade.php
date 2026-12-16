<x-layouts.app :title="__('Settings')">
    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{{ __('Settings') }}</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('Member since :date', ['date' => auth()->user()->created_at->translatedFormat('j M Y')]) }}</p>
        </div>

        <livewire:settings.profile />

        {{-- Password --}}
        <form class="panel" x-data="passwordForm" @submit.prevent="submit">
            <div class="panel-header"><i class="bi bi-key text-slate-400"></i><h2 class="panel-title">{{ __('Change password') }}</h2></div>
            <div class="space-y-5 p-6">
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Your photos stay as they are: only the key that wraps your master key changes.') }}</p>
                <div>
                    <label class="label">{{ __('Current password') }}</label>
                    <x-password-input x-model="current" autocomplete="current-password" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div><label class="label">{{ __('New password') }}</label><x-password-input x-model="password" autocomplete="new-password" /></div>
                    <div><label class="label">{{ __('Repeat the new password') }}</label><x-password-input x-model="confirm" autocomplete="new-password" /></div>
                </div>
                <p class="error" x-show="error" x-text="error" x-cloak></p>
                <p class="text-sm text-emerald-600" x-show="done" x-cloak><i class="bi bi-check2"></i> {{ __('Password changed. Other browsers were signed out.') }}</p>
            </div>
            <div class="flex justify-end border-t border-slate-100 px-6 py-4 dark:border-white/[0.06]">
                <button type="submit" class="btn btn-primary" :disabled="busy">
                    <span x-show="!busy">{{ __('Change password') }}</span><i x-show="busy" x-cloak class="bi bi-arrow-repeat animate-spin"></i>
                </button>
            </div>
        </form>

        {{-- Recovery phrase --}}
        <section class="panel" x-data="recoveryPhrase">
            <div class="panel-header"><i class="bi bi-life-preserver text-slate-400"></i><h2 class="panel-title">{{ __('Recovery phrase') }}</h2></div>
            <div class="space-y-4 p-6">
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('The 24 words that get you back in if you forget your password. Keep them offline.') }}</p>
                <template x-if="!words.length">
                    <form class="flex flex-wrap gap-2" @submit.prevent="reveal">
                        <x-password-input class="min-w-0 flex-1" x-model="password" autocomplete="current-password" placeholder="{{ __('Your password') }}" />
                        <button class="btn btn-ghost" :disabled="busy"><i class="bi bi-eye"></i> {{ __('Show the phrase') }}</button>
                    </form>
                </template>
                <template x-if="words.length">
                    <div class="space-y-3">
                        <ol class="ltr grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-4 font-mono text-sm sm:grid-cols-4 dark:bg-black/30">
                            <template x-for="(word, i) in words" :key="i"><li class="flex gap-2"><span class="w-5 text-end text-slate-400" x-text="i + 1"></span><span x-text="word"></span></li></template>
                        </ol>
                        <button type="button" class="btn btn-ghost btn-sm" @click="hide()"><i class="bi bi-eye-slash"></i> {{ __('Hide') }}</button>
                    </div>
                </template>
                <p class="error" x-show="error" x-text="error" x-cloak></p>
            </div>
        </section>

        <livewire:settings.sessions />

        {{-- Delete --}}
        <form class="panel border-rose-500/30" x-data="deleteAccount" @submit.prevent="submit">
            <div class="panel-header"><i class="bi bi-exclamation-octagon text-rose-500"></i><h2 class="panel-title">{{ __('Delete account') }}</h2></div>
            <div class="space-y-4 p-6">
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Deletes your account, every photo, album and 2FA code, at once. This cannot be undone. Export your codes first.') }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label">{{ __('Type your e-mail address') }}</label><input type="text" class="input ltr" x-model="confirmText" autocomplete="off"></div>
                    <div><label class="label">{{ __('Password') }}</label><x-password-input x-model="password" autocomplete="current-password" /></div>
                </div>
                <p class="error" x-show="error" x-text="error" x-cloak></p>
                <button class="btn btn-danger" :disabled="busy"><i class="bi bi-trash3"></i> {{ __('Delete my account') }}</button>
            </div>
        </form>
    </div>
</x-layouts.app>
