<?php

namespace App\Livewire\Settings;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Name and e-mail. Neither is part of any key, so they can change freely. */
class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    public bool $saved = false;

    public function mount(): void
    {
        $this->name = auth()->user()->name;
        $this->email = auth()->user()->email;
    }

    public function save(): void
    {
        $user = auth()->user();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ], [], ['name' => __('name'), 'email' => __('e-mail')]);

        $user->forceFill(['name' => trim($data['name']), 'email' => Str::lower(trim($data['email']))])->save();
        $this->email = $user->email;
        $this->saved = true;
    }

    public function render()
    {
        return view('livewire.settings.profile');
    }
}
