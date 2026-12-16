<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One 2FA code, encrypted in the browser. Deleted ones stay as tombstones for sync. */
class AuthenticatorEntry extends Model
{
    protected $fillable = ['encrypted_data', 'nonce'];

    protected function casts(): array
    {
        return ['is_deleted' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'encrypted_data' => $this->is_deleted ? null : $this->encrypted_data,
            'nonce' => $this->is_deleted ? null : $this->nonce,
            'deleted' => $this->is_deleted,
            'updated_at' => $this->updated_at->getTimestampMs(),
        ];
    }
}
