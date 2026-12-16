<x-layouts.guest :title="__('Recover your account')" :heading="__('Recover your account')" :subheading="__('Use your 24-word recovery phrase to set a new password. Nothing is lost.')">
    <div class="panel p-6 shadow-xl shadow-slate-900/5 sm:p-8 dark:bg-ink-900/70 dark:backdrop-blur-xl" x-data="recoverForm">
        <form @submit.prevent="submit" novalidate class="space-y-5">
            <div>
                <label for="email" class="label">{{ __('E-mail') }}</label>
                <input type="email" id="email" class="input ltr" x-model="email" autocomplete="username" required autofocus placeholder="you@example.com">
            </div>
            <div>
                <label for="phrase" class="label">{{ __('Recovery phrase') }}</label>
                <textarea id="phrase" rows="4" class="input ltr font-mono" x-model="phrase" spellcheck="false" autocomplete="off" placeholder="word1 word2 word3 …"></textarea>
            </div>
            <div>
                <label for="password" class="label">{{ __('New password') }}</label>
                <x-password-input id="password" x-model="password" autocomplete="new-password" required />
            </div>
            <div>
                <label for="confirm" class="label">{{ __('Repeat the new password') }}</label>
                <x-password-input id="confirm" x-model="confirm" autocomplete="new-password" required />
            </div>

            <p class="error" x-show="error" x-text="error" x-cloak></p>

            <button type="submit" class="btn btn-primary w-full py-3" :disabled="busy">
                <span x-show="!busy">{{ __('Set the new password') }}</span>
                <span x-show="busy" x-cloak class="inline-flex items-center gap-2"><i class="bi bi-arrow-repeat animate-spin"></i> {{ __('Checking your phrase…') }}</span>
            </button>
        </form>
    </div>

    <p class="mt-5 text-center text-sm text-slate-500 dark:text-slate-400">
        <a href="{{ route('login') }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">{{ __('Back to sign in') }}</a>
    </p>
</x-layouts.guest>
