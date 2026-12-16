<div class="mx-auto max-w-5xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{{ __('Users') }}</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
            {{ trans_choice('{1} :count account|[2,*] :count accounts', $users->count()) }} · <span class="ltr">{{ \App\Support\Bytes::format($total) }}</span> {{ __('stored') }} ·
            {{ __('Admins see sizes only. Nobody can open anyone else\'s photos or codes.') }}
        </p>
    </div>

    <div class="panel overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="border-b border-slate-100 text-start text-xs text-slate-500 dark:border-white/[0.06]">
                <tr>
                    <th class="px-5 py-3 text-start font-medium">{{ __('Account') }}</th>
                    <th class="px-5 py-3 text-start font-medium">{{ __('Items') }}</th>
                    <th class="px-5 py-3 text-start font-medium">{{ __('Storage') }}</th>
                    <th class="px-5 py-3 text-start font-medium">{{ __('Joined') }}</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                @foreach ($users as $user)
                    @php $used = (int) ($usage[$user->id]->bytes ?? 0); @endphp
                    <tr wire:key="user-{{ $user->id }}" @class(['opacity-60' => $user->disabled_at])>
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2 font-semibold text-slate-900 dark:text-white">
                                <span dir="auto">{{ $user->name }}</span>
                                @if ($user->is_admin) <span class="chip bg-brand-500/10 text-brand-700 dark:text-brand-300">{{ __('Admin') }}</span> @endif
                                @if ($user->disabled_at) <span class="chip bg-rose-500/10 text-rose-700 dark:text-rose-300">{{ __('Disabled') }}</span> @endif
                                @if ($user->id === auth()->id()) <span class="chip chip-muted">{{ __('You') }}</span> @endif
                            </div>
                            <div class="ltr text-xs text-slate-500">{{ $user->email }}</div>
                        </td>
                        <td class="px-5 py-3 tabular-nums">{{ number_format($usage[$user->id]->items ?? 0) }}</td>
                        <td class="px-5 py-3">
                            @if ($editing === $user->id)
                                <form wire:submit="saveLimit" class="flex items-center gap-1">
                                    <input type="number" step="0.1" class="input ltr w-24 py-1.5" wire:model="limitGb" placeholder="∞" autofocus>
                                    <span class="text-xs text-slate-500">GB</span>
                                    <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                                </form>
                                @error('limitGb') <p class="error">{{ $message }}</p> @enderror
                            @else
                                <button type="button" class="text-start" wire:click="editLimit({{ $user->id }})" title="{{ __('Change the limit') }}">
                                    <span class="ltr tabular-nums">{{ \App\Support\Bytes::format($used) }} / {{ $user->storage_limit === null ? '∞' : \App\Support\Bytes::format($user->storage_limit) }}</span>
                                    @if ($user->storage_limit)
                                        <span class="mt-1 block h-1.5 w-28 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10"><span class="block h-full rounded-full bg-gradient-to-r from-brand-500 to-fuchsia-500" style="width: {{ min(100, $used / $user->storage_limit * 100) }}%"></span></span>
                                    @endif
                                </button>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-slate-500">{{ $user->created_at->translatedFormat('j M Y') }}</td>
                        <td class="px-5 py-3 text-end">
                            @if ($user->id !== auth()->id())
                                <div class="relative inline-block" x-data="{ open: false }" @click.outside="open = false">
                                    <button type="button" class="btn btn-ghost btn-sm btn-icon" @click="open = !open"><i class="bi bi-three-dots"></i></button>
                                    <div class="menu" x-show="open" x-cloak @click="open = false">
                                        <button type="button" class="menu-item" wire:click="toggleAdmin({{ $user->id }})"><i class="bi bi-person-badge"></i> {{ $user->is_admin ? __('Remove admin') : __('Make admin') }}</button>
                                        <button type="button" class="menu-item" wire:click="toggleDisabled({{ $user->id }})"><i class="bi {{ $user->disabled_at ? 'bi-person-check' : 'bi-person-slash' }}"></i> {{ $user->disabled_at ? __('Enable') : __('Disable') }}</button>
                                        <button type="button" class="menu-item text-rose-600" wire:click="delete({{ $user->id }})" wire:confirm="{{ __('Delete :name and everything they stored? This cannot be undone.', ['name' => $user->name]) }}"><i class="bi bi-trash3"></i> {{ __('Delete') }}</button>
                                    </div>
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <livewire:admin.invites />
</div>
