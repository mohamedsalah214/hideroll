<x-layouts.guest :title="__('Sign in')">
    <div class="panel p-6 shadow-xl shadow-slate-900/5 sm:p-8 dark:bg-ink-900/70 dark:backdrop-blur-xl" x-data="loginForm">
        <form @submit.prevent="submit" novalidate class="space-y-5">
            <div>
                <label for="email" class="label">{{ __('E-mail') }}</label>
                <input type="email" id="email" class="input ltr" x-model="email" autocomplete="username" autofocus required placeholder="you@example.com">
            </div>

            <div>
                <div class="mb-1.5 flex items-baseline justify-between">
                    <label for="password" class="label !mb-0">{{ __('Password') }}</label>
                    <a href="{{ route('recover') }}" class="text-xs font-medium text-brand-600 hover:underline dark:text-brand-400">{{ __('Forgot it?') }}</a>
                </div>
                <x-password-input id="password" x-model="password" autocomplete="current-password" required placeholder="••••••••" />
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-400">
                <input type="checkbox" x-model="persistent" class="size-4 rounded border-slate-300 accent-brand-500">
                {{ __('Keep me signed in on this device') }}
            </label>

            <p class="error" x-show="error" x-text="error" x-cloak></p>

            <button type="submit" class="btn btn-primary w-full py-3" :disabled="busy">
                <span x-show="!busy">{{ __('Sign in') }}</span>
                <span x-show="busy" x-cloak class="inline-flex items-center gap-2"><i class="bi bi-arrow-repeat animate-spin"></i> {{ __('Unlocking your keys…') }}</span>
            </button>
        </form>
    </div>

    @if ($canSignUp)
        <p class="mt-5 text-center text-sm text-slate-500 dark:text-slate-400">
            {{ __('New here?') }} <a href="{{ route('signup') }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">{{ __('Create an account') }}</a>
        </p>
    @endif
</x-layouts.guest>
