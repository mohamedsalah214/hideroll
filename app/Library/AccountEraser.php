<?php

namespace App\Library;

use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Deletes an account: every encrypted object first, then the rows. */
class AccountEraser
{
    public function __construct(private readonly ObjectStore $store) {}

    public function erase(User $user): void
    {
        Item::query()->where('owner_id', $user->id)->each(fn (Item $item) => $this->store->delete($item));
        $this->store->disk()->deleteDirectory("items/{$user->id}");

        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });
    }
}
