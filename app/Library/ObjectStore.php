<?php

namespace App\Library;

use App\Models\Item;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Where encrypted bytes live. Uploads arrive in parts and are assembled in a
 * local staging file first, so any disk (S3 included, which cannot append)
 * receives each object in one piece.
 */
class ObjectStore
{
    public function disk(): Filesystem
    {
        return Storage::disk(config('hideroll.disk', 'hideroll'));
    }

    public function contentPath(Item $item): string
    {
        return "items/{$item->owner_id}/{$item->id}/content.bin";
    }

    public function thumbPath(Item $item): string
    {
        return "items/{$item->owner_id}/{$item->id}/thumb.bin";
    }

    public function stagingPath(Item $item): string
    {
        $dir = storage_path('app/staging');

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return "{$dir}/{$item->id}.part";
    }

    /** Append one part of the encrypted content. Returns the bytes written. */
    public function appendPart(Item $item, $stream): int
    {
        $out = fopen($this->stagingPath($item), $item->uploaded_bytes === 0 ? 'wb' : 'ab');
        $written = stream_copy_to_stream($stream, $out);
        fclose($out);

        return (int) $written;
    }

    public function stagedSize(Item $item): int
    {
        clearstatcache(true, $this->stagingPath($item));

        return is_file($this->stagingPath($item)) ? (int) filesize($this->stagingPath($item)) : 0;
    }

    /** Move the assembled content to the disk. */
    public function commit(Item $item): string
    {
        $path = $this->contentPath($item);
        $in = fopen($this->stagingPath($item), 'rb');
        $this->disk()->writeStream($path, $in);

        if (is_resource($in)) {
            fclose($in);
        }

        @unlink($this->stagingPath($item));

        return $path;
    }

    public function delete(Item $item): void
    {
        @unlink($this->stagingPath($item));
        $this->disk()->deleteDirectory("items/{$item->owner_id}/{$item->id}");
    }
}
