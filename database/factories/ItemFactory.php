<?php

namespace Database\Factories;

use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'size' => 1000,
            'header' => base64_encode(random_bytes(24)),
            'thumb_size' => 0,
            'metadata' => base64_encode(random_bytes(60)),
            'metadata_header' => base64_encode(random_bytes(24)),
        ];
    }

    public function ready(): static
    {
        return $this->state(fn () => ['status' => Item::READY, 'uploaded_bytes' => 1000]);
    }
}
