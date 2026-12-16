<?php

namespace App\Models;

use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A photo or video. Everything about it the user would care about (name,
 * date, place, camera, the pixels) is encrypted in the browser.
 */
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    public const UPLOADING = 'uploading';

    public const READY = 'ready';

    /** Kept as a tombstone so other devices learn it is gone. */
    public const DELETED = 'deleted';

    protected $fillable = [
        'size',
        'header',
        'thumb_size',
        'thumb_header',
        'metadata',
        'metadata_header',
    ];

    protected $hidden = ['object_path', 'thumb_path'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'uploaded_bytes' => 'integer',
            'thumb_size' => 'integer',
            'is_favorite' => 'boolean',
            'trashed_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class)->withPivot('encrypted_key', 'key_nonce')->withTimestamps();
    }

    public function isReady(): bool
    {
        return $this->status === self::READY;
    }

    public function toApi(): array
    {
        $deleted = $this->status === self::DELETED;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'size' => $this->size,
            'header' => $deleted ? null : $this->header,
            'thumb_header' => $deleted ? null : $this->thumb_header,
            'has_thumb' => ! $deleted && $this->thumb_path !== null,
            'metadata' => $deleted ? null : $this->metadata,
            'metadata_header' => $deleted ? null : $this->metadata_header,
            'is_favorite' => $this->is_favorite,
            'trashed_at' => $this->trashed_at?->getTimestampMs(),
            'collections' => $deleted ? [] : $this->collections->map(fn (Collection $c) => [
                'id' => $c->id,
                'encrypted_key' => $c->pivot->encrypted_key,
                'key_nonce' => $c->pivot->key_nonce,
            ])->values()->all(),
            'created_at' => $this->created_at->getTimestampMs(),
            'updated_at' => $this->updated_at->getTimestampMs(),
        ];
    }
}
