<section class="panel">
    <div class="panel-header">
        <i class="bi bi-envelope-paper text-slate-400"></i>
        <h2 class="panel-title me-auto">{{ __('Invites') }}</h2>
        <span class="chip chip-muted">{{ __('Sign-up: :mode', ['mode' => ['open' => __('open to anyone'), 'invite' => __('by invite'), 'closed' => __('closed')][$mode] ?? $mode]) }}</span>
    </div>
    <div class="space-y-5 p-6">
        @if ($mode !== 'invite')
            <p class="rounded-xl bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-300">{{ __('Invite links work only when HIDEROLL_REGISTRATION=invite.') }}</p>
        @endif

        <form wire:submit="create" class="grid gap-3 sm:grid-cols-[1fr_8rem_9rem_auto] sm:items-end">
            <div><label class="label">{{ __('E-mail (optional)') }}</label><input type="email" class="input ltr" wire:model="email" placeholder="friend@example.com">@error('email') <p class="error">{{ $message }}</p> @enderror</div>
            <div><label class="label">{{ __('Storage (GB)') }}</label><input type="number" step="0.1" class="input ltr" wire:model="limitGb" placeholder="{{ config('hideroll.default_storage_gb') ?: '∞' }}"></div>
            <div><label class="label">{{ __('Expires') }}</label>
                <select class="input" wire:model="days"><option value="1">{{ __('In 1 day') }}</option><option value="7">{{ __('In 7 days') }}</option><option value="30">{{ __('In 30 days') }}</option><option value="0">{{ __('Never') }}</option></select>
            </div>
            <button class="btn btn-primary"><i class="bi bi-plus-lg"></i> {{ __('Create link') }}</button>
        </form>

        @if ($created)
            <div class="flex gap-2" x-data="{ copied: false }">
                <input type="text" readonly class="input ltr font-mono text-xs" value="{{ $created }}" @focus="$el.select()">
                <button type="button" class="btn btn-ghost shrink-0" @click="navigator.clipboard.writeText(@js($created)); copied = true; setTimeout(() => copied = false, 1500)"><i class="bi" :class="copied ? 'bi-check2 text-emerald-500' : 'bi-copy'"></i></button>
            </div>
        @endif

        <ul class="divide-y divide-slate-100 text-sm dark:divide-white/[0.06]">
            @foreach ($invites as $invite)
                <li class="flex flex-wrap items-center gap-3 py-2.5" wire:key="invite-{{ $invite->id }}">
                    <i class="bi {{ $invite->used_at ? 'bi-check2-circle text-emerald-500' : ($invite->isUsable() ? 'bi-envelope text-brand-500' : 'bi-clock-history text-slate-400') }}"></i>
                    <span class="ltr me-auto">{{ $invite->email ?? __('Anyone with the link') }}</span>
                    <span class="text-xs text-slate-500">
                        @if ($invite->used_at)
                            {{ __('Used by :name', ['name' => $invite->user?->name ?? '—']) }}
                        @elseif ($invite->isUsable())
                            {{ $invite->expires_at ? __('Expires :time', ['time' => $invite->expires_at->diffForHumans()]) : __('Never expires') }}
                        @else
                            {{ __('Expired') }}
                        @endif
                    </span>
                    @if (! $invite->used_at)
                        <button type="button" class="text-xs font-medium text-rose-600 hover:underline" wire:click="revoke({{ $invite->id }})">{{ __('Revoke') }}</button>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
