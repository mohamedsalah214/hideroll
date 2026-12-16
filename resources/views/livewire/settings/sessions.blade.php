<section class="panel">
    <div class="panel-header">
        <i class="bi bi-laptop text-slate-400"></i><h2 class="panel-title me-auto">{{ __('Signed-in browsers') }}</h2>
        @if ($sessions->count() > 1)
            <button type="button" class="btn btn-ghost btn-sm text-rose-600" wire:click="signOutOthers" wire:confirm="{{ __('Sign out every other browser?') }}"><i class="bi bi-box-arrow-right rtl:rotate-180"></i> {{ __('Sign out the others') }}</button>
        @endif
    </div>
    <ul class="divide-y divide-slate-100 dark:divide-white/[0.06]">
        @forelse ($sessions as $session)
            <li class="flex items-center gap-3 px-6 py-3.5">
                <span class="inline-flex size-9 items-center justify-center rounded-xl bg-slate-100 text-slate-500 dark:bg-white/[0.06] dark:text-slate-300"><i class="bi {{ $session['icon'] }}"></i></span>
                <div class="min-w-0 flex-1">
                    <div class="text-sm font-semibold text-slate-900 dark:text-white">
                        {{ __(':browser on :os', ['browser' => $session['browser'], 'os' => $session['os']]) }}
                        @if ($session['current']) <span class="chip ms-1 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300">{{ __('This browser') }}</span> @endif
                    </div>
                    <div class="text-xs text-slate-500"><span class="ltr">{{ $session['ip'] }}</span> · {{ $session['current'] ? __('Active now') : $session['active']->diffForHumans() }}</div>
                </div>
            </li>
        @empty
            <li class="px-6 py-4 text-sm text-slate-500">{{ __('Session list needs SESSION_DRIVER=database.') }}</li>
        @endforelse
    </ul>
</section>
