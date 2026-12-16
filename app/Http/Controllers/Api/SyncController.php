<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Everything that changed since the client's last sync: albums and items,
 * deletions included. The client decrypts and sorts it locally, because only
 * it can read dates and names.
 */
class SyncController extends Controller
{
    public const PAGE = 500;

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'since' => ['nullable', 'integer', 'min:0'],
            'after_id' => ['nullable', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        $since = Carbon::createFromTimestampMs((int) $request->input('since', 0));
        $afterId = (int) $request->input('after_id', 0);

        $collections = Collection::withTrashed()
            ->where('owner_id', $user->id)
            ->where('updated_at', '>=', $since)
            ->get()
            ->map->toApi();

        $items = Item::query()
            ->where('owner_id', $user->id)
            ->where('status', '!=', Item::UPLOADING)
            ->where(fn ($q) => $q->where('updated_at', '>', $since)
                ->orWhere(fn ($q) => $q->where('updated_at', $since)->where('id', '>', $afterId)))
            ->orderBy('updated_at')
            ->orderBy('id')
            ->limit(self::PAGE + 1)
            ->with('collections')
            ->get();

        $more = $items->count() > self::PAGE;
        $items = $items->take(self::PAGE);
        $last = $items->last();

        return response()->json([
            'collections' => $collections->values(),
            'items' => $items->map->toApi()->values(),
            'has_more' => $more,
            'cursor' => [
                'since' => $last ? $last->updated_at->getTimestampMs() : $since->getTimestampMs(),
                'after_id' => $last?->id ?? $afterId,
            ],
            'storage' => ['used' => $user->storageUsed(), 'limit' => $user->storage_limit],
        ]);
    }
}
