<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Library\ObjectStore;
use App\Models\Collection;
use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared albums, for anyone with the link. The link's #fragment holds the
 * album key, so this controller serves ciphertext it cannot read either.
 */
class PublicAlbumController extends Controller
{
    public function __construct(private readonly ObjectStore $store) {}

    public function show(string $token): JsonResponse
    {
        $album = $this->album($token);

        $items = $album->items()
            ->where('status', Item::READY)
            ->whereNull('trashed_at')
            ->orderBy('items.id')
            ->get()
            ->map(fn (Item $item) => [
                'id' => $item->id,
                'size' => $item->size,
                'header' => $item->header,
                'thumb_header' => $item->thumb_header,
                'has_thumb' => $item->thumb_path !== null,
                'metadata' => $item->metadata,
                'metadata_header' => $item->metadata_header,
                'encrypted_key' => $item->pivot->encrypted_key,
                'key_nonce' => $item->pivot->key_nonce,
            ]);

        return response()->json([
            'encrypted_name' => $album->encrypted_name,
            'name_nonce' => $album->name_nonce,
            'owner' => $album->owner->name,
            'allows_download' => $album->share_allows_download,
            'expires_at' => $album->share_expires_at?->toIso8601String(),
            'items' => $items,
        ]);
    }

    public function thumbnail(string $token, int $item): StreamedResponse
    {
        $item = $this->item($token, $item);
        abort_unless($item->thumb_path, 404);

        return $this->stream($item->thumb_path, $item->thumb_size);
    }

    public function content(string $token, int $item): StreamedResponse
    {
        $item = $this->item($token, $item);

        return $this->stream($item->object_path, $item->size);
    }

    protected function album(string $token): Collection
    {
        $album = Collection::query()->where('share_token', $token)->first();
        abort_unless($album?->isShared(), 404);

        return $album;
    }

    protected function item(string $token, int $id): Item
    {
        $item = $this->album($token)->items()->whereKey($id)->where('status', Item::READY)->whereNull('trashed_at')->first();
        abort_unless($item, 404);

        return $item;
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
            'Cache-Control' => 'private, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
