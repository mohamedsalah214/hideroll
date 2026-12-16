<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Library\ObjectStore;
use App\Models\Collection;
use App\Models\Item;
use App\Support\Base64Key;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photos and videos: upload in parts, download, favourite, trash.
 * Every byte that passes through here is already encrypted.
 */
class ItemController extends Controller
{
    /** Largest thumbnail, encrypted. */
    public const MAX_THUMB = 2 * 1024 * 1024;

    public function __construct(private readonly ObjectStore $store) {}

    /** Start an upload: the encrypted sizes, headers, metadata and file keys. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $max = config('hideroll.max_item_mb') * 1024 * 1024;

        $data = $request->validate([
            'size' => ['required', 'integer', 'min:17', "max:{$max}"],
            'header' => ['required', Base64Key::bytes(24)],
            'thumb_size' => ['required', 'integer', 'min:0', 'max:'.self::MAX_THUMB],
            'thumb_header' => ['nullable', 'required_unless:thumb_size,0', Base64Key::bytes(24)],
            'metadata' => ['required', Base64Key::upTo(16384)],
            'metadata_header' => ['required', Base64Key::bytes(24)],
            'keys' => ['required', 'array', 'min:1', 'max:2'],
            'keys.*.collection_id' => ['required', 'integer'],
            'keys.*.encrypted_key' => ['required', Base64Key::bytes(48)],
            'keys.*.key_nonce' => ['required', Base64Key::bytes(24)],
        ]);

        $collections = Collection::query()->where('owner_id', $user->id)
            ->whereKey(collect($data['keys'])->pluck('collection_id'))->get()->keyBy('id');

        abort_unless(
            $collections->count() === count($data['keys']) && $collections->contains('type', Collection::UPLOADS),
            422,
            __('Every photo goes to Uploads, plus at most one album of yours.'),
        );

        $left = $user->storageLeft();
        abort_if($left !== null && $data['size'] + $data['thumb_size'] > $left, 413, __('Not enough storage left.'));

        $item = DB::transaction(function () use ($user, $data) {
            $item = new Item(collect($data)->only(['size', 'header', 'thumb_size', 'thumb_header', 'metadata', 'metadata_header'])->all());
            $item->owner_id = $user->id;
            $item->status = Item::UPLOADING;
            $item->save();

            foreach ($data['keys'] as $key) {
                $item->collections()->attach($key['collection_id'], ['encrypted_key' => $key['encrypted_key'], 'key_nonce' => $key['key_nonce']]);
            }

            return $item;
        });

        return response()->json(['id' => $item->id, 'part_size' => config('hideroll.part_mb') * 1024 * 1024], 201);
    }

    /** One part of the encrypted content, in order, as the raw request body. */
    public function part(Request $request, Item $item, int $index): JsonResponse
    {
        $this->uploading($request, $item);
        $partSize = config('hideroll.part_mb') * 1024 * 1024;

        abort_unless($item->uploaded_bytes === $index * $partSize, 409, __('Parts must be sent in order.'));
        abort_if((int) $request->header('Content-Length') > $partSize, 413, __('The part is too large.'));

        $written = $this->store->appendPart($item, $request->getContent(true));
        $total = $this->store->stagedSize($item);

        abort_if($total > $item->size, 413, __('More data than announced.'));

        $item->forceFill(['uploaded_bytes' => $total])->save();

        return response()->json(['received' => $written, 'uploaded_bytes' => $total]);
    }

    public function thumbnail(Request $request, Item $item): JsonResponse
    {
        $this->uploading($request, $item);
        $body = $request->getContent();

        abort_unless($item->thumb_size > 0 && strlen($body) === $item->thumb_size, 422, __('The thumbnail size does not match.'));

        $path = $this->store->thumbPath($item);
        $this->store->disk()->put($path, $body);
        $item->forceFill(['thumb_path' => $path])->save();

        return response()->json(['ok' => true]);
    }

    public function finalize(Request $request, Item $item): JsonResponse
    {
        $this->uploading($request, $item);

        abort_unless($this->store->stagedSize($item) === $item->size, 422, __('The upload is incomplete.'));
        abort_if($item->thumb_size > 0 && ! $item->thumb_path, 422, __('The thumbnail is missing.'));

        $item->forceFill(['object_path' => $this->store->commit($item), 'status' => Item::READY])->save();

        return response()->json(['item' => $item->load('collections')->toApi()]);
    }

    public function content(Request $request, Item $item): StreamedResponse
    {
        $this->readable($request, $item);

        return $this->stream($item->object_path, $item->size);
    }

    public function thumb(Request $request, Item $item): StreamedResponse
    {
        $this->readable($request, $item);
        abort_unless($item->thumb_path, 404);

        return $this->stream($item->thumb_path, $item->thumb_size);
    }

    public function favorite(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer'], 'value' => ['required', 'boolean']]);

        $count = $this->mine($request, $data['ids'])->update(['is_favorite' => $data['value'], 'updated_at' => now()]);

        return response()->json(['updated' => $count]);
    }

    public function trash(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $count = $this->mine($request, $ids)->whereNull('trashed_at')->update(['trashed_at' => now(), 'updated_at' => now()]);

        return response()->json(['updated' => $count]);
    }

    public function restore(Request $request): JsonResponse
    {
        $ids = $this->ids($request);
        $count = $this->mine($request, $ids)->whereNotNull('trashed_at')->update(['trashed_at' => null, 'updated_at' => now()]);

        return response()->json(['updated' => $count]);
    }

    /** Delete for good. Only items already in the trash. */
    public function destroy(Request $request): JsonResponse
    {
        $items = $this->mine($request, $this->ids($request))->whereNotNull('trashed_at')->get();

        $items->each(fn (Item $item) => self::purge($item, $this->store));

        return response()->json(['deleted' => $items->count()]);
    }

    public function emptyTrash(Request $request): JsonResponse
    {
        $items = Item::query()->where('owner_id', $request->user()->id)->where('status', Item::READY)->whereNotNull('trashed_at')->get();

        $items->each(fn (Item $item) => self::purge($item, $this->store));

        return response()->json(['deleted' => $items->count()]);
    }

    /** Remove the bytes and keys; keep a tombstone so other devices drop it too. */
    public static function purge(Item $item, ObjectStore $store): void
    {
        $store->delete($item);
        $item->collections()->detach();
        $item->forceFill([
            'status' => Item::DELETED,
            'object_path' => null,
            'thumb_path' => null,
            'size' => 0,
            'thumb_size' => 0,
            'metadata' => '',
            'is_favorite' => false,
        ])->save();
    }

    protected function stream(string $path, int $size): StreamedResponse
    {
        $disk = $this->store->disk();

        return response()->stream(function () use ($disk, $path) {
            $in = $disk->readStream($path);
            fpassthru($in);
            fclose($in);
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $size,
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }

    protected function ids(Request $request): array
    {
        return $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];
    }

    protected function mine(Request $request, array $ids)
    {
        return Item::query()->where('owner_id', $request->user()->id)->where('status', Item::READY)->whereKey($ids);
    }

    protected function uploading(Request $request, Item $item): void
    {
        abort_unless($item->owner_id === $request->user()->id, 404);
        abort_unless($item->status === Item::UPLOADING, 409, __('This upload is already finished.'));
    }

    protected function readable(Request $request, Item $item): void
    {
        abort_unless($item->owner_id === $request->user()->id && $item->isReady(), 404);
    }
}
