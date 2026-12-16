<form wire:submit="save" class="panel">
    <div class="panel-header"><i class="bi bi-person text-slate-400"></i><h2 class="panel-title">{{ __('Profile') }}</h2></div>
    <div class="grid gap-5 p-6 sm:grid-cols-2">
        <div>
            <label class="label" for="name">{{ __('Name') }}</label>
            <input type="text" id="name" @class(['input', 'input-invalid' => $errors->has('name')]) wire:model="name" dir="auto">
            @error('name') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="label" for="email">{{ __('E-mail') }}</label>
            <input type="email" id="email" @class(['input ltr', 'input-invalid' => $errors->has('email')]) wire:model="email">
            @error('email') <p class="error">{{ $message }}</p> @enderror
        </div>
    </div>
    <div class="flex items-center justify-end gap-3 border-t border-slate-100 px-6 py-4 dark:border-white/[0.06]">
        @if ($saved) <span class="text-sm text-emerald-600"><i class="bi bi-check2"></i> {{ __('Saved') }}</span> @endif
        <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
    </div>
</form>
