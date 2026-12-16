<?php

namespace App\Livewire\Admin;

use App\Library\AccountEraser;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Accounts on this server. Admins see sizes and counts only: nobody can see
 * anyone's photos or codes, admins included.
 */
#[Layout('components.layouts.app')]
#[Title('Users')]
class Users extends Component
{
    public ?int $editing = null;

    public string $limitGb = '';

    public function editLimit(int $id): void
    {
        $user = User::findOrFail($id);
        $this->editing = $id;
        $this->limitGb = $user->storage_limit === null ? '' : (string) round($user->storage_limit / 1024 ** 3, 2);
    }

    public function saveLimit(): void
    {
        $this->validate(['limitGb' => ['nullable', 'numeric', 'min:0.1', 'max:100000']], [], ['limitGb' => __('storage limit')]);

        User::findOrFail($this->editing)->forceFill([
            'storage_limit' => $this->limitGb === '' ? null : (int) round((float) $this->limitGb * 1024 ** 3),
        ])->save();

        $this->editing = null;
    }

    public function toggleDisabled(int $id): void
    {
        $user = $this->other($id);
        $user->forceFill(['disabled_at' => $user->disabled_at ? null : now()])->save();

        if ($user->disabled_at) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill(['remember_token' => Str::random(60)])->save();
        }
    }

    public function toggleAdmin(int $id): void
    {
        $user = $this->other($id);
        $user->forceFill(['is_admin' => ! $user->is_admin])->save();
    }

    public function delete(int $id, AccountEraser $eraser): void
    {
        $eraser->erase($this->other($id));
    }

    /** Admins act on other accounts only (their own is in Settings). */
    protected function other(int $id): User
    {
        abort_if($id === auth()->id(), 403);

        return User::findOrFail($id);
    }

    public function render()
    {
        $usage = Item::query()
            ->where('status', '!=', Item::DELETED)
            ->selectRaw('owner_id, COUNT(*) as items, SUM(size + thumb_size) as bytes')
            ->groupBy('owner_id')
            ->get()
            ->keyBy('owner_id');

        return view('livewire.admin.users', [
            'users' => User::query()->orderBy('created_at')->get(),
            'usage' => $usage,
            'total' => (int) $usage->sum('bytes'),
        ]);
    }
}
