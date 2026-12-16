<?php

namespace App\Models;

use Database\Factories\CollectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An album. "uploads" is the default album every new photo lands in.
 */
class Collection extends Model
{
    /** @use HasFactory<CollectionFactory> */
    use HasFactory, SoftDeletes;

    public const UPLOADS = 'uploads';

    public const ALBUM = 'album';

    protected $fillable = [
        'type',
        'encrypted_key',
        'key_nonce',
        'encrypted_name',
        'name_nonce',
    ];

    protected $hidden = ['share_token'];

    protected function casts(): array
    {
        return [
            'share_expires_at' => 'datetime',
            'share_allows_download' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(Item::class)->withPivot('encrypted_key', 'key_nonce')->withTimestamps();
    }

    public function isShared(): bool
    {
        return $this->share_token !== null && ($this->share_expires_at === null || $this->share_expires_at->isFuture());
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'encrypted_key' => $this->encrypted_key,
            'key_nonce' => $this->key_nonce,
            'encrypted_name' => $this->encrypted_name,
            'name_nonce' => $this->name_nonce,
            'share' => $this->share_token ? [
                'token' => $this->share_token,
                'expires_at' => $this->share_expires_at?->toIso8601String(),
                'allows_download' => $this->share_allows_download,
            ] : null,
            'updated_at' => $this->updated_at->getTimestampMs(),
            'deleted' => $this->trashed(),
        ];
    }
}
