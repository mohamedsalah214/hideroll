<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** A one-time sign-up link, made by an admin. */
class Invite extends Model
{
    protected $fillable = ['email', 'storage_limit', 'expires_at'];

    protected function casts(): array
    {
        return [
            'storage_limit' => 'integer',
            'used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invite $invite) {
            $invite->token ??= Str::random(40);
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public static function findUsable(?string $token): ?self
    {
        if (! $token) {
            return null;
        }

        $invite = self::query()->where('token', $token)->first();

        return $invite?->isUsable() ? $invite : null;
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function allows(string $email): bool
    {
        return $this->email === null || Str::lower($this->email) === Str::lower($email);
    }

    public function url(): string
    {
        return route('signup', ['invite' => $this->token]);
    }
}
