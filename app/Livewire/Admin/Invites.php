<?php

namespace App\Livewire\Admin;

use App\Models\Invite;
use Livewire\Component;

/** One-time sign-up links. */
class Invites extends Component
{
    public string $email = '';

    public string $limitGb = '';

    public string $days = '7';

    public ?string $created = null;

    public function create(): void
    {
        $data = $this->validate([
            'email' => ['nullable', 'email', 'max:255'],
            'limitGb' => ['nullable', 'numeric', 'min:0.1', 'max:100000'],
            'days' => ['required', 'in:1,7,30,0'],
        ], [], ['limitGb' => __('storage limit')]);

        $invite = new Invite([
            'email' => $data['email'] ?: null,
            'storage_limit' => $data['limitGb'] === '' || $data['limitGb'] === null ? null : (int) round((float) $data['limitGb'] * 1024 ** 3),
            'expires_at' => $data['days'] === '0' ? null : now()->addDays((int) $data['days']),
        ]);
        $invite->created_by = auth()->id();
        $invite->save();

        $this->created = $invite->url();
        $this->reset('email', 'limitGb');
    }

    public function revoke(int $id): void
    {
        Invite::query()->whereKey($id)->whereNull('used_at')->delete();
    }

    public function render()
    {
        return view('livewire.admin.invites', [
            'invites' => Invite::query()->with('user')->latest()->limit(30)->get(),
            'mode' => config('hideroll.registration'),
        ]);
    }
}
