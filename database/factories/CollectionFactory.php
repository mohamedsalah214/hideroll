<?php

namespace Database\Factories;

use App\Models\Collection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Collection>
 */
class CollectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'type' => Collection::ALBUM,
            'encrypted_key' => base64_encode(random_bytes(48)),
            'key_nonce' => base64_encode(random_bytes(24)),
            'encrypted_name' => base64_encode(random_bytes(30)),
            'name_nonce' => base64_encode(random_bytes(24)),
        ];
    }

    public function uploads(): static
    {
        return $this->state(fn () => ['type' => Collection::UPLOADS]);
    }
}
