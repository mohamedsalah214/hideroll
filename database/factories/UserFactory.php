<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Users with random (but well-formed) key attributes. Tests that need keys
 * that really unlock use Tests\Support\Client instead.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public function definition(): array
    {
        $b64 = fn (int $bytes) => base64_encode(random_bytes($bytes));

        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'login_key_hash' => Hash::make('login-key'),
            'recovery_auth_hash' => Hash::make('recovery-auth'),
            'kek_salt' => $b64(16),
            'ops_limit' => 3,
            'mem_limit' => 64 * 1024 * 1024,
            'encrypted_master_key' => $b64(48),
            'master_key_nonce' => $b64(24),
            'public_key' => $b64(32),
            'encrypted_secret_key' => $b64(48),
            'secret_key_nonce' => $b64(24),
            'master_key_with_recovery' => $b64(48),
            'master_key_with_recovery_nonce' => $b64(24),
            'recovery_key_with_master' => $b64(48),
            'recovery_key_with_master_nonce' => $b64(24),
        ];
    }

    public function admin(): static
    {
        return $this->afterMaking(fn (User $user) => $user->is_admin = true);
    }
}
