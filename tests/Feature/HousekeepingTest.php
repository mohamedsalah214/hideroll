<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HousekeepingTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_trash_is_deleted_for_good(): void
    {
        Storage::fake('hideroll');
        $user = User::factory()->create();
        $old = Item::factory()->ready()->create(['owner_id' => $user->id, 'trashed_at' => now()->subDays(31), 'object_path' => "items/{$user->id}/1/content.bin"]);
        $recent = Item::factory()->ready()->create(['owner_id' => $user->id, 'trashed_at' => now()->subDays(5)]);
        $kept = Item::factory()->ready()->create(['owner_id' => $user->id]);
        Storage::disk('hideroll')->put("items/{$user->id}/{$old->id}/content.bin", 'x');

        $this->artisan('hideroll:purge-trash')->assertSuccessful();

        $this->assertSame(Item::DELETED, $old->fresh()->status);
        Storage::disk('hideroll')->assertMissing("items/{$user->id}/{$old->id}/content.bin");
        $this->assertSame(Item::READY, $recent->fresh()->status);
        $this->assertSame(Item::READY, $kept->fresh()->status);
    }

    public function test_abandoned_uploads_and_old_tombstones_go(): void
    {
        $user = User::factory()->create();
        $stale = Item::factory()->create(['owner_id' => $user->id, 'status' => Item::UPLOADING]);
        Item::query()->whereKey($stale->id)->update(['updated_at' => now()->subDays(2)]);
        $fresh = Item::factory()->create(['owner_id' => $user->id, 'status' => Item::UPLOADING]);
        $tomb = Item::factory()->create(['owner_id' => $user->id, 'status' => Item::DELETED]);
        Item::query()->whereKey($tomb->id)->update(['updated_at' => now()->subYear()]);

        $this->artisan('hideroll:clean-up')->assertSuccessful();

        $this->assertModelMissing($stale);
        $this->assertModelMissing($tomb);
        $this->assertModelExists($fresh);
    }
}
