<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicAlbumTest extends TestCase
{
    use RefreshDatabase;

    private function sharedAlbum(): array
    {
        Storage::fake('hideroll');
        $owner = User::factory()->create(['name' => 'Mohamed']);
        $album = Collection::factory()->create(['owner_id' => $owner->id]);
        $item = Item::factory()->ready()->create(['owner_id' => $owner->id, 'object_path' => 'items/x/content.bin', 'size' => 9]);
        Storage::disk('hideroll')->put('items/x/content.bin', 'encrypted');
        $album->items()->attach($item, ['encrypted_key' => base64_encode(random_bytes(48)), 'key_nonce' => base64_encode(random_bytes(24))]);

        $this->actingAs($owner)->postJson("/api/collections/{$album->id}/share", ['allows_download' => false])->assertOk();
        auth()->logout();

        return [$album->fresh(), $item];
    }

    public function test_anyone_with_the_token_gets_ciphertext_only(): void
    {
        [$album, $item] = $this->sharedAlbum();

        $this->get("/s/{$album->share_token}")->assertOk();
        $this->getJson("/api/public/{$album->share_token}")
            ->assertOk()
            ->assertJsonPath('owner', 'Mohamed')
            ->assertJsonPath('allows_download', false)
            ->assertJsonPath('encrypted_name', $album->encrypted_name)
            ->assertJsonCount(1, 'items')
            ->assertJsonMissingPath('items.0.object_path');

        $this->assertSame('encrypted', $this->get("/api/public/{$album->share_token}/items/{$item->id}/content")->assertOk()->streamedContent());
    }

    public function test_links_stop_working_when_turned_off_or_expired(): void
    {
        [$album, $item] = $this->sharedAlbum();
        $token = $album->share_token;

        $album->forceFill(['share_expires_at' => now()->subMinute()])->save();
        $this->getJson("/api/public/{$token}")->assertNotFound();

        $album->forceFill(['share_expires_at' => null])->save();
        $this->actingAs($album->owner)->deleteJson("/api/collections/{$album->id}/share")->assertOk();
        $this->getJson("/api/public/{$token}")->assertNotFound();
        $this->get("/api/public/{$token}/items/{$item->id}/content")->assertNotFound();
    }

    public function test_items_outside_the_album_or_in_the_trash_are_not_served(): void
    {
        [$album, $item] = $this->sharedAlbum();
        $other = Item::factory()->ready()->create(['owner_id' => $album->owner_id]);

        $this->get("/api/public/{$album->share_token}/items/{$other->id}/content")->assertNotFound();

        $item->forceFill(['trashed_at' => now()])->save();
        $this->getJson("/api/public/{$album->share_token}")->assertJsonCount(0, 'items');
    }
}
