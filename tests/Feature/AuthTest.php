<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Client;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_account_is_the_admin_and_gets_an_uploads_album(): void
    {
        $client = new Client;

        $this->postJson('/api/auth/signup', $client->signup())
            ->assertCreated()
            ->assertJsonPath('user.is_admin', true)
            ->assertJsonPath('user.storage_limit', null);

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('owner@hideroll.test', $user->email);
        $this->assertSame(Collection::UPLOADS, $user->collections()->sole()->type);

        // Nothing readable is stored: the uploads album name opens only with keys the server never had.
        $album = $user->collections()->sole();
        $key = $client->collectionKey($album->toArray());
        $this->assertSame('Uploads', Client::open($album->encrypted_name, $album->name_nonce, $key));
    }

    public function test_sign_up_is_closed_after_the_first_account_unless_open(): void
    {
        User::factory()->create();

        $this->postJson('/api/auth/signup', (new Client('second@hideroll.test'))->signup())->assertForbidden();

        config(['hideroll.registration' => 'open', 'hideroll.default_storage_gb' => 5]);
        $this->postJson('/api/auth/signup', (new Client('second@hideroll.test'))->signup())
            ->assertCreated()
            ->assertJsonPath('user.is_admin', false)
            ->assertJsonPath('user.storage_limit', 5 * 1024 ** 3);
    }

    public function test_bad_key_material_is_rejected(): void
    {
        $body = (new Client)->signup();
        $body['encrypted_master_key'] = base64_encode('too short');
        $body['public_key'] = 'not base64!';

        $this->postJson('/api/auth/signup', $body)->assertJsonValidationErrors(['encrypted_master_key', 'public_key']);
    }

    public function test_sign_in_with_the_password_and_unlock_the_master_key(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup());
        $this->postJson('/api/auth/logout')->assertOk();
        $this->assertGuest();

        $params = $this->postJson('/api/auth/params', ['email' => 'OWNER@hideroll.test'])->assertOk()->json();
        $this->assertSame($client->attributes['kek_salt'], $params['kek_salt']);

        $wrong = $this->postJson('/api/auth/login', $client->login($params, 'wrong password'));
        $wrong->assertJsonValidationErrors('email');
        $this->assertGuest();

        $keys = $this->postJson('/api/auth/login', $client->login($params))->assertOk()->json('keys');
        $this->assertAuthenticated();

        $kek = Client::kek($client->password, base64_decode($keys['kek_salt']), $keys['ops_limit'], $keys['mem_limit']);
        $this->assertSame($client->masterKey, Client::open($keys['encrypted_master_key'], $keys['master_key_nonce'], $kek));
    }

    public function test_unknown_emails_get_a_stable_fake_salt(): void
    {
        $first = $this->postJson('/api/auth/params', ['email' => 'nobody@hideroll.test'])->json();
        $second = $this->postJson('/api/auth/params', ['email' => 'nobody@hideroll.test'])->json();
        $other = $this->postJson('/api/auth/params', ['email' => 'someone@hideroll.test'])->json();

        $this->assertSame($first, $second);
        $this->assertNotSame($first['kek_salt'], $other['kek_salt']);
        $this->assertSame(16, strlen(base64_decode($first['kek_salt'])));
    }

    public function test_too_many_wrong_passwords_are_throttled(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup());
        $this->postJson('/api/auth/logout');
        $params = $this->postJson('/api/auth/params', ['email' => $client->email])->json();
        $wrong = $client->login($params, 'nope');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', $wrong);
        }

        $this->postJson('/api/auth/login', $client->login($params))
            ->assertJsonValidationErrors('email')
            ->assertJsonFragment(['email' => [__('Too many attempts. Try again in :seconds seconds.', ['seconds' => 60])]]);
    }

    public function test_disabled_accounts_cannot_sign_in(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup());
        $this->postJson('/api/auth/logout');
        User::query()->update(['disabled_at' => now()]);

        $params = $this->postJson('/api/auth/params', ['email' => $client->email])->json();
        $this->postJson('/api/auth/login', $client->login($params))->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_change_password_keeps_the_master_key(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup());
        $current = Client::loginKey($client->kek);

        $this->postJson('/api/account/password', ['current_login_key' => base64_encode(random_bytes(32))] + $client->rewrap('new password 2'))
            ->assertJsonValidationErrors('current_password');

        $client->password = 'correct horse battery staple';
        $this->postJson('/api/account/password', ['current_login_key' => $current] + $client->rewrap('new password 2'))->assertOk();

        $this->postJson('/api/auth/logout');
        $params = $this->postJson('/api/auth/params', ['email' => $client->email])->json();
        $keys = $this->postJson('/api/auth/login', $client->login($params, 'new password 2'))->assertOk()->json('keys');

        $kek = Client::kek('new password 2', base64_decode($keys['kek_salt']));
        $this->assertSame($client->masterKey, Client::open($keys['encrypted_master_key'], $keys['master_key_nonce'], $kek));
    }

    public function test_recover_with_the_recovery_phrase(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup());
        $this->postJson('/api/auth/logout');

        $wrapped = $this->postJson('/api/auth/recovery-params', ['email' => $client->email])->assertOk()->json();
        $masterKey = Client::open($wrapped['master_key_with_recovery'], $wrapped['master_key_with_recovery_nonce'], $client->recoveryKey);
        $this->assertSame($client->masterKey, $masterKey);

        $this->postJson('/api/auth/recover', ['email' => $client->email, 'recovery_auth' => Client::recoveryAuth(random_bytes(32))] + $client->rewrap('after recovery'))
            ->assertJsonValidationErrors('recovery');
        $this->assertGuest();

        $this->postJson('/api/auth/recover', ['email' => $client->email, 'recovery_auth' => Client::recoveryAuth($client->recoveryKey)] + $client->rewrap('after recovery'))
            ->assertOk();
        $this->assertAuthenticated();

        $this->postJson('/api/auth/logout');
        $params = $this->postJson('/api/auth/params', ['email' => $client->email])->json();
        $this->postJson('/api/auth/login', $client->login($params, 'after recovery'))->assertOk();
    }

    public function test_keys_need_a_session(): void
    {
        $this->getJson('/api/account/keys')->assertUnauthorized();

        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup());
        $this->getJson('/api/account/keys')->assertOk()->assertJsonPath('keys.public_key', $client->attributes['public_key']);
    }

    public function test_sign_up_remembers_the_browser_only_when_asked(): void
    {
        $this->postJson('/api/auth/signup', (new Client)->signup())->assertCreated()->assertCookieMissing($this->rememberCookie());
        $this->postJson('/api/auth/logout');

        config(['hideroll.registration' => 'open']);
        $this->postJson('/api/auth/signup', (new Client('second@hideroll.test'))->signup() + ['remember' => true])
            ->assertCreated()->assertCookie($this->rememberCookie(), null, false);
    }

    private function rememberCookie(): string
    {
        return auth()->guard()->getRecallerName();
    }
}
