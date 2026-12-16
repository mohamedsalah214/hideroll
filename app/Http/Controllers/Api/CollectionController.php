<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Models\Item;
use App\Support\Base64Key;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Albums. The server stores each album's key wrapped with the owner's master
 * key, and each item's key wrapped with the album key.
 */
class CollectionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->keyRules() + $this->nameRules());
        $collection = $request->user()->collections()->create(['type' => Collection::ALBUM] + $data);

        return response()->json(['collection' => $collection->toApi()], 201);
    }

    public function rename(Request $request, Collection $collection): JsonResponse
    {
        $this->own($request, $collection);
        $collection->update($request->validate($this->nameRules()));

        return response()->json(['collection' => $collection->toApi()]);
    }

    /** Delete an album. Its photos stay in the library (they always live in Uploads too). */
    public function destroy(Request $request, Collection $collection): JsonResponse
    {
        $this->own($request, $collection);
        abort_if($collection->type === Collection::UPLOADS, 422, __('The Uploads album cannot be deleted.'));

        DB::transaction(function () use ($collection) {
            $ids = $collection->items()->pluck('items.id');
            $collection->items()->detach();
            Item::query()->whereKey($ids)->update(['updated_at' => now()]);
            $collection->forceFill(['share_token' => null])->save();
            $collection->delete();
        });

        return response()->json(['ok' => true]);
    }

    /** Add items to an album: one wrapped file key per item, made by the browser. */
    public function addItems(Request $request, Collection $collection): JsonResponse
    {
        $this->own($request, $collection);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:500'],
            'items.*.id' => ['required', 'integer'],
            'items.*.encrypted_key' => ['required', Base64Key::bytes(48)],
            'items.*.key_nonce' => ['required', Base64Key::bytes(24)],
        ]);

        $owned = Item::query()->where('owner_id', $request->user()->id)->where('status', Item::READY)
            ->whereKey(collect($data['items'])->pluck('id'))->pluck('id')->flip();

        $attach = collect($data['items'])
            ->filter(fn ($row) => isset($owned[$row['id']]))
            ->mapWithKeys(fn ($row) => [$row['id'] => ['encrypted_key' => $row['encrypted_key'], 'key_nonce' => $row['key_nonce']]]);

        DB::transaction(function () use ($collection, $attach) {
            $collection->items()->syncWithoutDetaching($attach->all());
            Item::query()->whereKey($attach->keys())->update(['updated_at' => now()]);
            $collection->touch();
        });

        return response()->json(['added' => $attach->count()]);
    }

    public function removeItems(Request $request, Collection $collection): JsonResponse
    {
        $this->own($request, $collection);
        abort_if($collection->type === Collection::UPLOADS, 422, __('Photos cannot be removed from Uploads. Move them to the trash instead.'));
        $ids = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];

        DB::transaction(function () use ($collection, $ids) {
            $collection->items()->detach($ids);
            Item::query()->whereKey($ids)->where('owner_id', $collection->owner_id)->update(['updated_at' => now()]);
            $collection->touch();
        });

        return response()->json(['ok' => true]);
    }

    /** Turn on a public link. The album key goes in the link's #fragment, which browsers never send. */
    public function share(Request $request, Collection $collection): JsonResponse
    {
        $this->own($request, $collection);
        $data = $request->validate([
            'expires_in_days' => ['nullable', 'integer', 'between:1,365'],
            'allows_download' => ['boolean'],
        ]);

        $collection->forceFill([
            'share_token' => $collection->share_token ?? Str::random(32),
            'share_expires_at' => isset($data['expires_in_days']) ? now()->addDays($data['expires_in_days']) : null,
            'share_allows_download' => $data['allows_download'] ?? true,
        ])->save();

        return response()->json(['collection' => $collection->toApi()]);
    }

    public function unshare(Request $request, Collection $collection): JsonResponse
    {
        $this->own($request, $collection);
        $collection->forceFill(['share_token' => null, 'share_expires_at' => null])->save();

        return response()->json(['collection' => $collection->toApi()]);
    }

    protected function own(Request $request, Collection $collection): void
    {
        abort_unless($collection->owner_id === $request->user()->id, 404);
    }

    protected function keyRules(): array
    {
        return [
            'encrypted_key' => ['required', Base64Key::bytes(48)],
            'key_nonce' => ['required', Base64Key::bytes(24)],
        ];
    }

    protected function nameRules(): array
    {
        return [
            'encrypted_name' => ['required', Base64Key::upTo(600)],
            'name_nonce' => ['required', Base64Key::bytes(24)],
        ];
    }
}
