<x-layouts.guest :title="__('Create an account')" :heading="__('Create your account')">
    <div class="panel p-6 shadow-xl shadow-slate-900/5 sm:p-8 dark:bg-ink-900/70 dark:backdrop-blur-xl" x-data="signupForm">
        @if (! $allowed)
            <div class="text-center">
                <i class="bi bi-door-closed text-3xl text-slate-400"></i>
                <p class="mt-3 font-semibold text-slate-900 dark:text-white">{{ __('Sign-up is closed on this server') }}</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('Ask the admin for an invite link.') }}</p>
                <a href="{{ route('login') }}" class="btn btn-ghost mt-5">{{ __('Sign in') }}</a>
            </div>
        @else
            {{-- Step 1: account --}}
            <form x-show="step === 'form'" @submit.prevent="submit" novalidate class="space-y-5">
                @if ($first)
                    <p class="rounded-xl bg-brand-500/10 p-3 text-sm text-brand-700 dark:text-brand-300"><i class="bi bi-stars"></i> {{ __('This is the first account on this server, so it becomes the admin.') }}</p>
                @endif
                <input type="hidden" x-init="$data.invite = @js($invite)">
                <div>
                    <label for="name" class="label">{{ __('Name') }}</label>
                    <input type="text" id="name" class="input" x-model="name" autocomplete="name" required autofocus dir="auto">
                </div>
                <div>
                    <label for="email" class="label">{{ __('E-mail') }}</label>
                    <input type="email" id="email" class="input ltr" x-model="email" autocomplete="username" required placeholder="you@example.com" @if ($inviteEmail) x-init="email = @js($inviteEmail)" readonly @endif>
                </div>
                <div>
                    <label for="password" class="label">{{ __('Password') }}</label>
                    <x-password-input id="password" x-model="password" autocomplete="new-password" required />
                    <div class="mt-2 grid grid-cols-4 gap-1" aria-hidden="true">
                        <template x-for="i in 4">
                            <span class="h-1 rounded-full transition" :class="strength >= i ? (strength >= 3 ? 'bg-emerald-500' : 'bg-amber-500') : 'bg-slate-200 dark:bg-white/10'"></span>
                        </template>
                    </div>
                </div>
                <div>
                    <label for="confirm" class="label">{{ __('Repeat the password') }}</label>
                    <x-password-input id="confirm" x-model="confirm" autocomplete="new-password" required />
                </div>
                <p class="flex gap-2 rounded-xl bg-amber-500/10 p-3 text-xs text-amber-800 dark:text-amber-300">
                    <i class="bi bi-exclamation-triangle mt-0.5"></i>
                    <span>{{ __('Your password encrypts everything. Nobody, not even the server admin, can reset it. You will get a recovery phrase in the next step.') }}</span>
                </p>
                <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400">
                    <input type="checkbox" x-model="persistent" class="size-4 rounded border-slate-300 accent-brand-500">
                    {{ __('Keep me signed in on this device') }}
                </label>

                <p class="error" x-show="error" x-text="error" x-cloak></p>

                <button type="submit" class="btn btn-primary w-full py-3" :disabled="busy">
                    <span x-show="!busy">{{ __('Create account') }}</span>
                    <span x-show="busy" x-cloak class="inline-flex items-center gap-2"><i class="bi bi-arrow-repeat animate-spin"></i> {{ __('Making your keys…') }}</span>
                </button>
            </form>

            {{-- Step 2: recovery phrase --}}
            <div x-show="step === 'phrase'" x-cloak class="space-y-5">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-white">{{ __('Your recovery phrase') }}</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('If you forget your password, these 24 words are the only way back in. Write them down or save them in a password manager. They are shown only now.') }}</p>
                </div>
                <ol class="ltr grid grid-cols-2 gap-2 rounded-xl bg-slate-50 p-4 font-mono text-sm sm:grid-cols-3 dark:bg-black/30">
                    <template x-for="(word, i) in words" :key="i">
                        <li class="flex gap-2"><span class="w-5 text-end text-slate-400" x-text="i + 1"></span><span class="text-slate-900 dark:text-slate-100" x-text="word"></span></li>
                    </template>
                </ol>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-ghost btn-sm" @click="copy"><i class="bi" :class="copied ? 'bi-check2 text-emerald-500' : 'bi-copy'"></i> {{ __('Copy') }}</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="download"><i class="bi bi-download"></i> {{ __('Download') }}</button>
                </div>
                <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" x-model="saved" class="mt-0.5 size-4 rounded border-slate-300 accent-brand-500">
                    {{ __('I saved my recovery phrase somewhere safe') }}
                </label>
                <button type="button" class="btn btn-primary w-full py-3" :disabled="!saved" @click="finish">{{ __('Open my library') }}</button>
            </div>
        @endif
    </div>

    <p class="mt-5 text-center text-sm text-slate-500 dark:text-slate-400">
        {{ __('Already have an account?') }} <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">{{ __('Sign in') }}</a>
    </p>
</x-layouts.guest>
