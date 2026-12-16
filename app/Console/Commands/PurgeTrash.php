<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\ItemController;
use App\Library\ObjectStore;
use App\Models\Item;
use Illuminate\Console\Command;

/** Deletes items that have been in the trash longer than HIDEROLL_TRASH_DAYS. */
class PurgeTrash extends Command
{
    protected $signature = 'hideroll:purge-trash';

    protected $description = 'Delete items that have been in the trash for too long';

    public function handle(ObjectStore $store): int
    {
        $count = 0;

        Item::query()
            ->where('status', Item::READY)
            ->where('trashed_at', '<=', now()->subDays(config('hideroll.trash_days')))
            ->lazyById(200)
            ->each(function (Item $item) use ($store, &$count) {
                ItemController::purge($item, $store);
                $count++;
            });

        $this->components->info("Deleted {$count} item(s) from the trash.");

        return self::SUCCESS;
    }
}
