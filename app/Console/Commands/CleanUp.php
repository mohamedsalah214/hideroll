<?php

namespace App\Console\Commands;

use App\Library\ObjectStore;
use App\Models\AuthenticatorEntry;
use App\Models\Item;
use Illuminate\Console\Command;

/**
 * Housekeeping: uploads abandoned for a day, and tombstones old enough that
 * every device has synced them.
 */
class CleanUp extends Command
{
    protected $signature = 'hideroll:clean-up';

    protected $description = 'Remove abandoned uploads and old tombstones';

    public function handle(ObjectStore $store): int
    {
        $abandoned = 0;

        Item::query()
            ->where('status', Item::UPLOADING)
            ->where('updated_at', '<=', now()->subDay())
            ->lazyById(200)
            ->each(function (Item $item) use ($store, &$abandoned) {
                $store->delete($item);
                $item->collections()->detach();
                $item->delete();
                $abandoned++;
            });

        $cutoff = now()->subDays(180);
        $tombstones = Item::query()->where('status', Item::DELETED)->where('updated_at', '<=', $cutoff)->delete()
            + AuthenticatorEntry::query()->where('is_deleted', true)->where('updated_at', '<=', $cutoff)->delete();

        $this->components->info("Removed {$abandoned} abandoned upload(s) and {$tombstones} old tombstone(s).");

        return self::SUCCESS;
    }
}
