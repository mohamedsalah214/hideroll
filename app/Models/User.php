<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** Key attributes the browser needs to unlock the master key. */
    public const KEY_ATTRIBUTES = [
        'kek_salt',
        'ops_limit',
        'mem_limit',
        'encrypted_master_key',
        'master_key_nonce',
        'public_key',
        'encrypted_secret_key',
        'secret_key_nonce',
        'master_key_with_recovery',
        'master_key_with_recovery_nonce',
        'recovery_key_with_master',
        'recovery_key_with_master_nonce',
    ];

    protected $guarded = ['id', 'is_admin', 'disabled_at'];

    protected $hidden = [
        'login_key_hash',
        'recovery_auth_hash',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'ops_limit' => 'integer',
            'mem_limit' => 'integer',
            'is_admin' => 'boolean',
            'storage_limit' => 'integer',
            'disabled_at' => 'datetime',
        ];
    }

    /** No password column: sessions are opened with the login key instead. */
    public function getAuthPasswordName(): string
    {
        return 'login_key_hash';
    }

    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class, 'owner_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'owner_id');
    }

    /** @return array<string, string|int> */
    public function keyAttributes(): array
    {
        return $this->only(self::KEY_ATTRIBUTES);
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /** Encrypted bytes stored for this user: originals plus thumbnails, trash included. */
    public function storageUsed(): int
    {
        return (int) $this->items()->where('status', '!=', Item::DELETED)->sum(DB::raw('size + thumb_size'));
    }

    public function storageLeft(): ?int
    {
        return $this->storage_limit === null ? null : max(0, $this->storage_limit - $this->storageUsed());
    }
}
