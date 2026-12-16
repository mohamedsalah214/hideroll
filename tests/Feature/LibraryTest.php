<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Client;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Collection $uploads;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('hideroll');
        $this->client = new Client;
        $this->postJson('/api/auth/signup', $this->client->signup())->assertCreated();
        $this->uploads = Collection::query()->sole();
    }

    /** Encrypt a photo like the browser does and upload it. Returns the item id. */
    private function upload(string $plain, array $meta = ['name' => 'IMG_0001.jpg'], ?Collection $album = null, ?string &$fileKey = null): int
    {
        $fileKey = random_bytes(32);
        [$content, $header] = Client::encrypt($plain, $fileKey);
        [$thumb, $thumbHeader] = Client::encrypt('tiny thumbnail', $fileKey);
        [$metadata, $metadataHeader] = Client::encrypt(json_encode($meta), $fileKey);

        $keys = [];
        foreach (array_filter([$this->uploads, $album]) as $collection) {
            [$encryptedKey, $keyNonce] = Client::seal($fileKey, $this->client->collectionKey($collection->toApi()));
            $keys[] = ['collection_id' => $collection->id, 'encrypted_key' => $encryptedKey, 'key_nonce' => $keyNonce];
        }

        $id = $this->postJson('/api/items', [
            'size' => strlen($content),
            'header' => $header,
            'thumb_size' => strlen($thumb),
            'thumb_header' => $thumbHeader,
            'metadata' => base64_encode($metadata),
            'metadata_header' => $metadataHeader,
            'keys' => $keys,
        ])->assertCreated()->json('id');

        $partSize = config('hideroll.part_mb') * 1024 * 1024;
        foreach (str_split($content, $partSize) as $index => $part) {
            $this->call('PUT', "/api/items/{$id}/parts/{$index}", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $part)->assertOk();
        }

        $this->call('PUT', "/api/items/{$id}/thumbnail", [], [], [], ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'], $thumb)->assertOk();
        $this->postJson("/api/items/{$id}/finalize")->assertOk();

        return $id;
    }

    public function test_upload_sync_and_download_round_trip(): void
    {
        $photo = random_bytes(5000);
        $id = $this->upload($photo, ['name' => 'Pyramids.jpg', 'takenAt' => 1700000000000]);

        $sync = $this->getJson('/api/sync')->assertOk()->json();
        $this->assertCount(1, $sync['items']);
        $this->assertCount(1, $sync['collections']);
        $this->assertGreaterThan(5000, $sync['storage']['used']);

        // The client finds the file key through the album key, then decrypts everything.
        $item = $sync['items'][0];
        $wrapped = $item['collections'][0];
        $fileKey = Client::open($wrapped['encrypted_key'], $wrapped['key_nonce'], $this->client->collectionKey($sync['collections'][0]));
        $meta = json_decode(Client::decrypt(base64_decode($item['metadata']), $item['metadata_header'], $fileKey), true);
        $this->assertSame('Pyramids.jpg', $meta['name']);

        $content = $this->get("/api/items/{$id}/content")->assertOk()->streamedContent();
        $this->assertSame($photo, Client::decrypt($content, $item['header'], $fileKey));
        $thumb = $this->get("/api/items/{$id}/thumbnail")->assertOk()->streamedContent();
        $this->assertSame('tiny thumbnail', Client::decrypt($thumb, $item['thumb_header'], $fileKey));

        // The server only ever held ciphertext.
        $stored = Storage::disk('hideroll')->get(Item::find($id)->object_path);
        $this->assertStringNotContainsString(substr($photo, 0, 64), $stored);
    }

    public function test_large_files_arrive_in_ordered_parts(): void
    {
        config(['hideroll.part_mb' => 1]);
        $photo = random_bytes((int) (2.5 * 1024 * 1024));
        $id = $this->upload($photo, fileKey: $key);

        $item = Item::find($id);
        $this->assertSame(Item::READY, $item->status);
        $this->assertSame($photo, Client::decrypt($this->get("/api/items/{$id}/content")->streamedContent(), $item->header, $key));
    }

    public function test_parts_out_of_order_or_unfinished_uploads_are_refused(): void
    {
        $id = $this->postJson('/api/items', [
            'size' => 100, 'header' => base64_encode(random_bytes(24)), 'thumb_size' => 0,
            'metadata' => base64_encode('x'), 'metadata_header' => base64_encode(random_bytes(24)),
            'keys' => [['collection_id' => $this->uploads->id, 'encrypted_key' => base64_encode(random_bytes(48)), 'key_nonce' => base64_encode(random_bytes(24))]],
        ])->assertCreated()->json('id');

        $this->call('PUT', "/api/items/{$id}/parts/1", [], [], [], ['HTTP_ACCEPT' => 'application/json'], 'abc')->assertStatus(409);
        $this->postJson("/api/items/{$id}/finalize")->assertStatus(422);
        $this->getJson('/api/sync')->assertJsonCount(0, 'items');
    }

    public function test_every_item_needs_the_uploads_album(): void
    {
        $album = Collection::factory()->create(['owner_id' => User::query()->sole()->id]);

        $this->postJson('/api/items', [
            'size' => 100, 'header' => base64_encode(random_bytes(24)), 'thumb_size' => 0,
            'metadata' => base64_encode('x'), 'metadata_header' => base64_encode(random_bytes(24)),
            'keys' => [['collection_id' => $album->id, 'encrypted_key' => base64_encode(random_bytes(48)), 'key_nonce' => base64_encode(random_bytes(24))]],
        ])->assertStatus(422);
    }

    public function test_the_storage_limit_is_enforced(): void
    {
        User::query()->update(['storage_limit' => 3000]);
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/items', [
            'size' => 5000, 'header' => base64_encode(random_bytes(24)), 'thumb_size' => 0,
            'metadata' => base64_encode('x'), 'metadata_header' => base64_encode(random_bytes(24)),
            'keys' => [['collection_id' => $this->uploads->id, 'encrypted_key' => base64_encode(random_bytes(48)), 'key_nonce' => base64_encode(random_bytes(24))]],
        ])->assertStatus(413);
    }

    public function test_albums(): void
    {
        $data = $this->client->newCollection('Egypt 2026', $albumKey);
        $album = $this->postJson('/api/collections', $data)->assertCreated()->json('collection');

        $id = $this->upload(random_bytes(100), fileKey: $fileKey);
        [$encryptedKey, $nonce] = Client::seal($fileKey, $albumKey);
        $this->postJson("/api/collections/{$album['id']}/items", ['items' => [['id' => $id, 'encrypted_key' => $encryptedKey, 'key_nonce' => $nonce]]])
            ->assertJsonPath('added', 1);

        $item = $this->getJson('/api/sync')->json('items.0');
        $this->assertCount(2, $item['collections']);

        [$name, $nameNonce] = Client::seal('Egypt 2027', $albumKey);
        $this->patchJson("/api/collections/{$album['id']}", ['encrypted_name' => $name, 'name_nonce' => $nameNonce])->assertOk();

        $this->deleteJson("/api/collections/{$album['id']}/items", ['ids' => [$id]])->assertOk();
        $this->deleteJson("/api/collections/{$this->uploads->id}/items", ['ids' => [$id]])->assertStatus(422);
        $this->deleteJson("/api/collections/{$this->uploads->id}")->assertStatus(422);
        $this->deleteJson("/api/collections/{$album['id']}")->assertOk();

        $collections = collect($this->getJson('/api/sync')->json('collections'));
        $this->assertTrue($collections->firstWhere('id', $album['id'])['deleted']);
    }

    public function test_favourite_trash_restore_and_delete_for_good(): void
    {
        $id = $this->upload(random_bytes(100));

        $this->postJson('/api/items/favorite', ['ids' => [$id], 'value' => true])->assertJsonPath('updated', 1);
        $this->postJson('/api/items/trash', ['ids' => [$id]])->assertJsonPath('updated', 1);
        $this->assertNotNull($this->getJson('/api/sync')->json('items.0.trashed_at'));

        $this->postJson('/api/items/restore', ['ids' => [$id]])->assertJsonPath('updated', 1);
        $this->postJson('/api/items/delete', ['ids' => [$id]])->assertJsonPath('deleted', 0); // not in the trash

        $this->postJson('/api/items/trash', ['ids' => [$id]]);
        $path = Item::find($id)->object_path;
        $this->postJson('/api/trash/empty')->assertJsonPath('deleted', 1);

        Storage::disk('hideroll')->assertMissing($path);
        $tombstone = $this->getJson('/api/sync')->json('items.0');
        $this->assertSame('deleted', $tombstone['status']);
        $this->assertNull($tombstone['metadata']);
        $this->get("/api/items/{$id}/content")->assertNotFound();
        $this->assertSame(0, User::query()->sole()->storageUsed());
    }

    public function test_other_users_cannot_touch_my_items(): void
    {
        $id = $this->upload(random_bytes(100));
        $album = $this->uploads->id;

        $this->actingAs(User::factory()->create());

        $this->get("/api/items/{$id}/content")->assertNotFound();
        $this->get("/api/items/{$id}/thumbnail")->assertNotFound();
        $this->postJson('/api/items/trash', ['ids' => [$id]])->assertJsonPath('updated', 0);
        $this->deleteJson("/api/collections/{$album}")->assertNotFound();
        $this->getJson('/api/sync')->assertJsonCount(0, 'items');
    }

    public function test_sync_pages_with_a_cursor(): void
    {
        config()->set('app.debug', true);
        $ids = [$this->upload('a'), $this->upload('b'), $this->upload('c')];

        $first = $this->getJson('/api/sync')->json();
        $this->assertSame($ids, array_column($first['items'], 'id'));

        $again = $this->getJson('/api/sync?'.http_build_query($first['cursor']))->json();
        $this->assertSame([], $again['items']);
    }
}
