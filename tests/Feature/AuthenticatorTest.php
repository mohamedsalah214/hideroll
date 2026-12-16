<?php

namespace Tests\Feature;

use App\Models\AuthenticatorEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Client;
use Tests\TestCase;

class AuthenticatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_codes_sync_encrypted_between_devices(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup())->assertCreated();

        $this->getJson('/api/authenticator')->assertOk()->assertJsonPath('key', null)->assertJsonCount(0, 'entries');

        // Device A makes the key and adds a code.
        $authKey = random_bytes(32);
        [$wrapped, $nonce] = Client::seal($authKey, $client->masterKey);
        $this->postJson('/api/authenticator/key', ['encrypted_key' => $wrapped, 'key_nonce' => $nonce])->assertCreated();
        $this->postJson('/api/authenticator/key', ['encrypted_key' => $wrapped, 'key_nonce' => $nonce])->assertStatus(409);

        $secret = ['issuer' => 'GitHub', 'account' => 'mohamed', 'secret' => 'JBSWY3DPEHPK3PXP', 'digits' => 6, 'period' => 30];
        [$data, $dataNonce] = Client::seal(json_encode($secret), $authKey);
        $id = $this->postJson('/api/authenticator/entries', ['encrypted_data' => $data, 'nonce' => $dataNonce])->assertCreated()->json('entry.id');

        $stored = AuthenticatorEntry::find($id);
        $this->assertStringNotContainsString('GitHub', base64_decode($stored->encrypted_data));

        // Device B opens it with the master key only.
        $sync = $this->getJson('/api/authenticator')->json();
        $key = Client::open($sync['key']['encrypted_key'], $sync['key']['key_nonce'], $client->masterKey);
        $entry = json_decode(Client::open($sync['entries'][0]['encrypted_data'], $sync['entries'][0]['nonce'], $key), true);
        $this->assertSame('JBSWY3DPEHPK3PXP', $entry['secret']);

        // Edit, then delete: the tombstone syncs too.
        [$data2, $nonce2] = Client::seal(json_encode([...$secret, 'pinned' => true]), $authKey);
        $this->putJson("/api/authenticator/entries/{$id}", ['encrypted_data' => $data2, 'nonce' => $nonce2])->assertOk();
        $this->deleteJson("/api/authenticator/entries/{$id}")->assertOk()->assertJsonPath('entry.deleted', true);
        $this->getJson('/api/authenticator')->assertJsonPath('entries.0.deleted', true)->assertJsonPath('entries.0.encrypted_data', null);
        $this->putJson("/api/authenticator/entries/{$id}", ['encrypted_data' => $data2, 'nonce' => $nonce2])->assertNotFound();
    }

    public function test_codes_are_private(): void
    {
        $owner = User::factory()->create();
        $entry = AuthenticatorEntry::query()->forceCreate(['user_id' => $owner->id, 'encrypted_data' => base64_encode('x'), 'nonce' => base64_encode(random_bytes(24))]);

        $this->actingAs(User::factory()->create());
        $this->getJson('/api/authenticator')->assertJsonCount(0, 'entries');
        $this->deleteJson("/api/authenticator/entries/{$entry->id}")->assertNotFound();
    }
}
